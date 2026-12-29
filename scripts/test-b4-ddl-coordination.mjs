import {
  readFileSync,
  writeFileSync,
  mkdirSync,
  existsSync,
  renameSync,
  statfsSync,
} from "node:fs";
import { resolve } from "node:path";
import { randomUUID, createHash } from "node:crypto";
import { spawn } from "node:child_process";
import assert from "node:assert/strict";
import {
  authenticatedFrame,
  decodeFrame,
  atomicJson,
  initializeDdlControl,
  issueDdlChannel,
  DdlCoordinator,
} from "./lib/b4-ddl-coordinator.mjs";
import { consistentAllocatedBytes } from "./lib/b4-storage-measurement.mjs";

const wait = (ms) => new Promise((r) => setTimeout(r, ms));
if (process.argv[2] === "--worker") {
  const input = JSON.parse(readFileSync(process.argv[3]));
  const { cfg, dir, mode, data } = input;
  let seq = 0;
  async function exchange(phase, extra = {}) {
    const request = {
      context_id: cfg.context_id,
      context_sha: cfg.context_sha,
      worker_id: cfg.id,
      pid: process.pid,
      binary: process.execPath,
      seq: ++seq,
      phase,
      ...extra,
    };
    if (mode === "identity") request.context_id = randomUUID();
    const frame = authenticatedFrame(request, cfg.secret);
    atomicJson(resolve(dir, "requests", `${seq}.json`), frame);
    const until = performance.now() + 5000;
    const f = resolve(dir, "responses", `${seq}.json`);
    while (!existsSync(f)) {
      if (performance.now() > until) throw Error("Bounded worker timeout");
      await wait(10);
    }
    const { value } = decodeFrame(JSON.parse(readFileSync(f)), cfg.secret);
    const digest = createHash("sha256")
      .update(Buffer.from(frame.payload, "base64"))
      .digest("hex");
    assert.equal(value.request_sha256, digest);
    assert.equal(value.pid, process.pid);
    assert.equal(value.seq, seq);
    return value;
  }
  try {
    if ((await exchange("hello")).action === "stop") process.exit(3);
    const a = await exchange("before", {
      unit: "unit",
      source_sha256: "a".repeat(64),
    });
    if (a.action !== "permit") process.exit(3);
    writeFileSync(resolve(dir, "permitted.json"), "{}");
    if (mode === "lost") process.exit(0);
    // Real creation, modification, rename and disappearance of owned files.
    for (let i = 0; i < 8; i++) {
      const f = resolve(data, "moving.tmp");
      writeFileSync(f, Buffer.alloc(4096 + i));
      renameSync(f, resolve(data, "moving.bin"));
      await wait(15);
    }
    if (mode === "growth")
      writeFileSync(resolve(data, "growth.bin"), Buffer.alloc(262144));
    await wait(mode === "concurrent" ? 650 : 250);
    const done = await exchange("after", { unit: "unit", success: true });
    // Deliberately request the successor even after STOP; it must be denied.
    if (["stop", "next"].includes(mode)) {
      const next = await exchange("before", {
        unit: "unit",
        source_sha256: "a".repeat(64),
      });
      assert.equal(next.action, "stop");
      writeFileSync(resolve(dir, "next-refused.json"), "{}");
    }
    if (done.action === "stop") process.exit(3);
    assert.equal(done.checkpoint_approved, true);
    assert.equal((await exchange("finished")).action, "finished");
    process.exit(0);
  } catch {
    process.exit(4);
  }
}

const root = resolve(".runtime", `b4-ddl-directed-${randomUUID()}`);
mkdirSync(root, { recursive: true });
const free = () => {
  const s = statfsSync(root);
  return s.bavail * s.bsize;
};
if (free() < 9663676416) throw Error("Directed physical guard");
const results = [];
async function run(name, mode, expected) {
  const folder = resolve(root, name),
    data = resolve(folder, "data");
  mkdirSync(data, { recursive: true });
  const c = {
    id: randomUUID(),
    sha: "b".repeat(64),
    kind: "directed",
    run_root: folder,
    stop_file: resolve(folder, "stop.json"),
    anchor_free: free(),
    maximum_additional: 209715200,
    cumulative_maximum: 2684354560,
    historical_floor: 1979215872,
  };
  const control = initializeDdlControl(c, {});
  let scans = 0,
    activeScans = 0;
  let coord;
  coord = new DdlCoordinator(c, control, {
    reservation: 65536,
    leaseMilliseconds: 1500,
    checkContext: () => {
      if (existsSync(c.stop_file))
        throw Object.assign(Error("Closed"), { code: "DDL_CLOSED" });
    },
    measure: () => {
      if (coord?.active) activeScans++;
      const owned = consistentAllocatedBytes(data).bytes;
      scans++;
      return { owned, free: free(), conservative_additional: owned + 20971520 };
    },
    onStop: () => {
      if (!existsSync(c.stop_file)) writeFileSync(c.stop_file, "{}");
    },
  });
  function worker(workerMode) {
    const channel = issueDdlChannel(c, control, {
      units: { unit: "a".repeat(64) },
    });
    const input = resolve(channel.dir, "input.private.json");
    writeFileSync(
      input,
      JSON.stringify({ ...channel, mode: workerMode, data }),
    );
    const p = spawn(
      process.execPath,
      [import.meta.filename, "--worker", input],
      { windowsHide: true, stdio: "ignore" },
    );
    return {
      p,
      channel,
      done: new Promise((yes, no) => {
        p.once("error", no);
        p.once("exit", (code) => yes(code));
      }),
    };
  }
  coord.start();
  if (mode === "closed") writeFileSync(c.stop_file, "{}");
  const w = worker(mode);
  let second = null,
    intervene = setInterval(() => {
      if (!coord.active) return;
      if (mode === "concurrent" && !second) second = worker("normal");
      if (["stop", "next"].includes(mode) && !existsSync(c.stop_file))
        writeFileSync(c.stop_file, "{}");
    }, 20);
  const code = await w.done;
  if (second) await second.done;
  clearInterval(intervene);
  coord.tick();
  coord.close();
  if (expected === "pass") {
    assert.equal(code, 0);
    coord.requireHealthyIdle();
    assert(scans >= 3);
  } else if (expected === "closed") assert.equal(code, 3);
  else if (expected === "stop") {
    assert.equal(code, 3);
    assert(existsSync(resolve(w.channel.dir, "next-refused.json")));
  } else assert.equal(coord.firstFailure?.error_code, expected);
  // Complete measurement is allowed AFTER the DDL returns, while ownership is
  // retained until the checkpoint is acknowledged; never during the writer.
  const first = coord.firstFailure;
  if (first) {
    coord.fail(Object.assign(Error("Secondary"), { code: "SECONDARY" }));
    assert.equal(coord.firstFailure, first);
  }
  writeFileSync(c.stop_file, JSON.stringify({ closed: true }));
  results.push({
    name,
    passed: true,
    worker_exit: code,
    error_code: first?.error_code ?? null,
    complete_scans: scans,
    checkpoint_scans: activeScans,
  });
}
try {
  await run("real-files-safe-checkpoint", "normal", "pass");
  await run("concurrent-admission-refused", "concurrent", "DDL_CONCURRENCY");
  await run("growth-reservation-exceeded", "growth", "DDL_RESERVATION");
  await run("communication-loss", "lost", "DDL_COMMUNICATION");
  await run("stop-current-drains", "stop", "stop");
  await run("successor-after-stop-refused", "next", "stop");
  await run("foreign-context-refused", "identity", "DDL_IDENTITY");
  await run("closed-context-refused", "closed", "closed");
  writeFileSync(
    resolve(root, "result.json"),
    JSON.stringify(
      { passed: true, cases: results.length, sql_fixtures: 0, results },
      null,
      2,
    ),
  );
  console.log(
    JSON.stringify({
      passed: true,
      cases: results.length,
      root,
      sql_fixtures: 0,
    }),
  );
} catch (error) {
  writeFileSync(
    resolve(root, "result.json"),
    JSON.stringify(
      {
        passed: false,
        results,
        error_class: error.name,
        error_code: error.code ?? null,
        message: error.message,
      },
      null,
      2,
    ),
  );
  console.log(JSON.stringify({ passed: false, root, error: error.message }));
  process.exitCode = 1;
}
