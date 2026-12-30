import {
  SafePointSupervisor,
  SAFE_HISTORY,
  SAFE_RESERVE,
} from "./lib/b4-safe-point-supervisor.mjs";
import { SafePointDdlCoordinator } from "./lib/b4-safe-point-ddl.mjs";
import {
  initializeDdlControl,
  issueDdlChannel,
} from "./lib/b4-ddl-coordinator.mjs";
import {
  mkdirSync,
  writeFileSync,
  readFileSync,
  existsSync,
  statfsSync,
} from "node:fs";
import { resolve } from "node:path";
import { randomUUID, createHash } from "node:crypto";
import { spawn } from "node:child_process";
import assert from "node:assert/strict";
const root = resolve(".runtime/b4-safe-ddl-" + randomUUID());
mkdirSync(root);
const results = [];
for (const mode of ["normal", "stop", "lost"]) {
  const folder = resolve(root, mode);
  mkdirSync(folder);
  mkdirSync(resolve(folder, "baseline"));
  mkdirSync(resolve(folder, "data"));
  const c = {
    id: randomUUID(),
    sha: "b".repeat(64),
    kind: "directed",
    authorization: "cb9db8bf-integral10",
    storage_policy_version: 2,
    historical_floor: SAFE_HISTORY,
    maximum_additional: 209715200,
    cumulative_maximum: 2684354560,
    anchor_free: statfsSync(root).bavail * statfsSync(root).bsize,
    run_root: folder,
    stop_file: resolve(folder, "stop.json"),
  };
  const file = resolve(folder, "descriptor.json"),
    bytes = JSON.stringify({
      version: 2,
      id: c.id,
      history: SAFE_HISTORY,
      reserve: SAFE_RESERVE,
      preparation_allowance: 1048576,
      baseline_groups: [
        { name: "source", roots: [resolve(folder, "baseline")] },
      ],
      extra_roots: [],
      watched_parents: [],
    });
  writeFileSync(file, bytes);
  let failure = null;
  const stop = (e) => {
    failure ??= e;
    if (!existsSync(c.stop_file))
      writeFileSync(c.stop_file, JSON.stringify({ id: c.id }));
  };
  const live = () => {
    if (existsSync(c.stop_file)) throw Error("STOP");
  };
  const inventory = new SafePointSupervisor(c, {
    root: resolve("."),
    descriptor: file,
    descriptorSha: createHash("sha256").update(bytes).digest("hex"),
    checkContext: live,
    fail: stop,
  });
  let ddl = null;
  try {
    await inventory.baseline();
    inventory.start();
    const control = initializeDdlControl(c, {});
    ddl = await new SafePointDdlCoordinator(c, control, {
      checkContext: live,
      inventory,
      onStop: stop,
    }).start();
    const { cfg, dir } = issueDdlChannel(c, control, {
      units: { unit: "a".repeat(64) },
    });
    const input = resolve(folder, "worker.private.json");
    writeFileSync(
      input,
      JSON.stringify({ cfg, dir, mode, data: resolve(folder, "data") }),
    );
    const child = spawn(
      process.execPath,
      ["scripts/test-b4-ddl-coordination.mjs", "--worker", input],
      { windowsHide: true, stdio: "pipe" },
    );
    const t =
      mode === "stop"
        ? setInterval(() => {
            if (existsSync(resolve(dir, "permitted.json")))
              stop(Error("STOP requested"));
          }, 25)
        : null;
    let output = "";
    child.stderr.on("data", (b) => (output += b));
    const code = await new Promise((yes, no) => {
      child.once("error", no);
      child.once("close", yes);
    });
    clearInterval(t);
    if (mode === "normal") {
      assert.equal(code, 0, output);
      await ddl.requireHealthyIdle();
      assert.equal(failure, null);
      const high = inventory.high,
        seal = await inventory.save();
      inventory.close();
      const resumed = new SafePointSupervisor(c, {
        root: resolve("."),
        descriptor: file,
        descriptorSha: createHash("sha256").update(bytes).digest("hex"),
        checkContext: live,
        fail: stop,
      });
      await resumed.resume(seal);
      assert(resumed.high >= high);
      resumed.close();
    } else if (mode === "stop") {
      assert.notEqual(code, 0);
      assert(existsSync(resolve(dir, "next-refused.json")));
    } else {
      await new Promise((r) => setTimeout(r, 200));
      assert.equal(ddl.firstFailure?.error_code, "DDL_COMMUNICATION");
    }
    results.push({ mode, passed: true, code });
  } catch (e) {
    results.push({
      mode,
      passed: false,
      error: e.message,
      code: e.code,
      stack: e.stack,
    });
    process.exitCode = 1;
  } finally {
    ddl?.close();
    inventory.close();
  }
  if (process.exitCode) break;
}
const report = { passed: !process.exitCode, results, sql_connections: 0, root };
writeFileSync(resolve(root, "result.json"), JSON.stringify(report, null, 2));
console.log(JSON.stringify(report));
