import {
  mkdirSync,
  readFileSync,
  writeFileSync,
  existsSync,
  openSync,
  closeSync,
  statfsSync,
} from "node:fs";
import { resolve } from "node:path";
import { randomUUID, createHash } from "node:crypto";
import { spawn, execFileSync } from "node:child_process";
import assert from "node:assert/strict";
import {
  ContinuityLease,
  createContinuityKey,
  assertContinuityLease,
} from "./lib/b4-continuity-lease.mjs";
import { SupervisorTelemetry } from "./lib/b4-supervisor-telemetry.mjs";
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
function context(dir) {
  mkdirSync(dir, { recursive: true });
  const id = randomUUID(),
    file = resolve(dir, "context.json");
  const c = {
    id,
    kind: "directed",
    authorization: "7b2e09e8-integral10",
    continuity_required: true,
    run_root: dir,
    stop_file: resolve(dir, "STOP"),
    continuity_key_sha256: createContinuityKey(dir),
  };
  writeFileSync(file, JSON.stringify(c));
  return {
    ...c,
    file,
    sha: createHash("sha256").update(readFileSync(file)).digest("hex"),
  };
}
function fail(c, e) {
  if (!existsSync(c.stop_file))
    writeFileSync(
      c.stop_file,
      JSON.stringify({
        id: c.id,
        attempt: 10,
        reason: e.code ?? "SUPERVISOR_COMMUNICATION",
      }),
    );
}
if (["--independent-owner", "--abandon-owner"].includes(process.argv[2])) {
  const dir = resolve(process.argv[3]),
    c = context(dir);
  let lease;
  try {
    lease = await new ContinuityLease(c, "directed", {
      fail: (e) => fail(c, e),
    }).start();
    writeFileSync(
      resolve(dir, "owner-ready.json"),
      JSON.stringify({ pid: process.pid, parent: process.ppid }),
    );
    if (process.argv[2] === "--abandon-owner") process.exit(0);
    await wait(1500);
    assertContinuityLease(c);
    const closed = await lease.close();
    writeFileSync(
      resolve(dir, "independent-result.json"),
      JSON.stringify({
        passed: true,
        released: closed.released,
        context: c.id,
      }),
    );
  } catch (e) {
    await lease?.close().catch(() => {});
    writeFileSync(
      resolve(dir, "independent-result.json"),
      JSON.stringify({ passed: false, error: e.message }),
    );
    process.exitCode = 1;
  }
} else if (process.argv[2] === "--starter") {
  const dir = resolve(process.argv[3]);
  mkdirSync(dir, { recursive: true });
  const fd = openSync(resolve(dir, "owner.log"), "a");
  const child = spawn(
    process.execPath,
    [resolve(import.meta.filename), "--independent-owner", dir],
    { windowsHide: true, detached: true, stdio: ["ignore", fd, fd] },
  );
  closeSync(fd);
  writeFileSync(
    resolve(dir, "starter.json"),
    JSON.stringify({ starter_pid: process.pid, child_pid: child.pid }),
  );
  child.unref();
} else {
  const root = resolve(".runtime/b4-continuity-native-" + randomUUID());
  mkdirSync(root);
  const s = statfsSync(root);
  if (s.bavail * s.bsize < 9663676416) throw Error("Physical initial floor");
  const results = [];
  for (const mode of [
    "normal",
    "short-block",
    "heartbeat-loss",
    "long-block",
    "stop",
    "closed",
    "tamper",
  ]) {
    const dir = resolve(root, mode),
      c = context(dir);
    let lease;
    let telemetry;
    try {
      if (mode === "closed") {
        writeFileSync(c.stop_file, "closed");
        await assert.rejects(new ContinuityLease(c, "directed").start());
        results.push({ mode, passed: true });
        continue;
      }
      lease = await new ContinuityLease(c, "directed", {
        fail: (e) => fail(c, e),
      }).start();
      const initial = assertContinuityLease(c);
      assert(initial.power_request);
      if (mode === "normal") {
        await wait(250);
        assertContinuityLease(c);
      }
      if (mode === "short-block") {
        telemetry = new SupervisorTelemetry(dir, c.id, (e) =>
          fail(c, e),
        ).start();
        Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, 250);
        await wait(100);
        assertContinuityLease(c);
        assert(!existsSync(c.stop_file));
      }
      if (mode === "heartbeat-loss") {
        clearInterval(lease.timer);
        await wait(5500);
        assert(existsSync(c.stop_file));
        assert.throws(() => assertContinuityLease(c));
      }
      if (mode === "long-block") {
        telemetry = new SupervisorTelemetry(dir, c.id, (e) =>
          fail(c, e),
        ).start();
        Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, 5500);
        assert(existsSync(c.stop_file));
        assert.throws(() => telemetry.assertContinuity(), {
          code: "SUPERVISOR_CONTINUITY_LOST",
        });
        assert.throws(() => assertContinuityLease(c));
      }
      if (mode === "stop") {
        writeFileSync(
          c.stop_file,
          JSON.stringify({ id: c.id, attempt: 10, reason: "requested" }),
        );
        await wait(250);
        assert.throws(() => assertContinuityLease(c));
      }
      if (mode === "tamper") {
        const b = JSON.parse(
          readFileSync(lease.cfg.worker_file, "utf8").trim().split("\n").at(-1),
        );
        b.mac = "0".repeat(64);
        writeFileSync(lease.cfg.worker_file, JSON.stringify(b) + "\n");
        assert.throws(() => assertContinuityLease(c));
        fail(c, Object.assign(Error(), { code: "SUPERVISOR_COMMUNICATION" }));
      }
      telemetry?.close();
      const final = await lease.close();
      assert(final.released && !final.power_request);
      results.push({ mode, passed: true, reason: final.reason });
    } catch (e) {
      telemetry?.close();
      await lease?.close().catch(() => {});
      results.push({ mode, passed: false, error: e.message, stack: e.stack });
      process.exitCode = 1;
      break;
    }
  }
  if (!process.exitCode) {
    const dir = resolve(root, "independent");
    execFileSync(
      process.execPath,
      [resolve(import.meta.filename), "--starter", dir],
      { windowsHide: true, stdio: "ignore" },
    );
    const deadline = performance.now() + 10000;
    while (
      !existsSync(resolve(dir, "independent-result.json")) &&
      performance.now() < deadline
    )
      await wait(100);
    const result = JSON.parse(
      readFileSync(resolve(dir, "independent-result.json")),
    );
    assert(result.passed && result.released);
    const starter = JSON.parse(readFileSync(resolve(dir, "starter.json")));
    assert.throws(() => process.kill(starter.starter_pid, 0));
    results.push({ mode: "starter-exited-independent-owner", passed: true });
  }
  const report = {
    passed: !process.exitCode,
    results,
    sql_connections: 0,
    root,
  };
  writeFileSync(resolve(root, "result.json"), JSON.stringify(report, null, 2));
  console.log(JSON.stringify(report));
}
