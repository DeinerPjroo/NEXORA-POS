import {
  readFileSync,
  writeFileSync,
  mkdirSync,
  existsSync,
  statfsSync,
  readdirSync,
  renameSync,
  openSync,
  closeSync,
  appendFileSync,
  statSync,
} from "node:fs";
import { resolve, relative } from "node:path";
import { randomUUID, createHash } from "node:crypto";
import { spawn, execFileSync } from "node:child_process";
import assert from "node:assert/strict";
import {
  DdlCoordinator,
  initializeDdlControl,
  atomicJson,
} from "./lib/b4-ddl-coordinator.mjs";
import {
  consistentAllocatedBytes,
  conservativeStorageSample,
} from "./lib/b4-storage-measurement.mjs";
import { persistStorageJournal } from "./lib/b4-storage-journal.mjs";
const pause = (ms) => new Promise((r) => setTimeout(r, ms));
const digest = (b) => createHash("sha256").update(b).digest("hex");

if (process.argv[2] === "--node-reader") {
  const c = JSON.parse(readFileSync(process.argv[3]));
  let count = 0,
    last = -1,
    fd;
  try {
    for (let i = 0; i < c.iterations; i++) {
      if (existsSync(c.stop)) break;
      fd = c.hold_ms ? openSync(c.latest, "r") : undefined;
      const j = JSON.parse(readFileSync(fd ?? c.latest, "utf8"));
      assert.equal(j.id, c.id);
      assert.equal(j.payload_sha256, digest(j.payload));
      assert(j.sequence >= last);
      last = j.sequence;
      count++;
      if (c.hold_ms) {
        writeFileSync(c.opened, JSON.stringify({ pid: process.pid }));
        await pause(c.hold_ms);
        closeSync(fd);
        fd = undefined;
      }
      await pause(c.interval_ms);
    }
    writeFileSync(
      c.result,
      JSON.stringify({
        pid: process.pid,
        valid_records: count,
        errors: 0,
        last_sequence: last,
      }),
    );
  } catch (error) {
    if (fd !== undefined) closeSync(fd);
    writeFileSync(
      c.result,
      JSON.stringify({
        pid: process.pid,
        valid_records: count,
        errors: 1,
        error_code: error.code ?? null,
      }),
    );
    process.exitCode = 1;
  }
} else {
  const mode = process.argv[2];
  if (!["--baseline", "--validation"].includes(mode))
    throw Error("Use --baseline or --validation");
  const workspace = resolve("."),
    root = resolve(".runtime", "b4-io-native-" + randomUUID());
  mkdirSync(root);
  const sid = execFileSync(
    "C:/Windows/System32/whoami.exe",
    ["/user", "/fo", "csv", "/nh"],
    { encoding: "utf8", windowsHide: true },
  ).match(/S-1-5-[0-9-]+/)[0];
  execFileSync(
    "C:/Windows/System32/icacls.exe",
    [
      root,
      "/inheritance:r",
      "/grant:r",
      `*${sid}:(OI)(CI)F`,
      "*S-1-5-18:(OI)(CI)F",
    ],
    { windowsHide: true, stdio: "pipe" },
  );
  const stat = () => {
    const s = statfsSync(root);
    return s.bavail * s.bsize;
  };
  const anchor = stat();
  if (anchor < 9663676416) throw Error("Initial9GiB required");
  const floor = 2170376192,
    cap = 16777216,
    cumulative = 2684354560,
    reserve = 2097152;
  const ledgerFile = resolve(".runtime/b4-native-io-ledger-be1a35a7.json");
  const ledger = existsSync(ledgerFile)
    ? JSON.parse(readFileSync(ledgerFile))
    : {
        authorization: "be1a35a7-io-only",
        floor,
        cap,
        cumulative_cap: cumulative,
        reserve,
        anchor_free: anchor,
        roots: [],
        high_water: 0,
      };
  if (ledger.floor !== floor || ledger.cap !== cap)
    throw Error("Diagnostic ledger mismatch");
  ledger.roots.push(root);
  writeFileSync(ledgerFile, JSON.stringify(ledger, null, 2));
  let high = ledger.high_water;
  const results = [];
  function overall() {
    let owned = 0;
    for (const p of ledger.roots) owned += consistentAllocatedBytes(p).bytes;
    const sourcePaths = [
      "scripts/lib/b4-storage-journal.mjs",
      "scripts/lib/b4-attempt10.mjs",
      "scripts/diagnose-b4-native-io.mjs",
      "scripts/b4-native-io-reader.php",
    ];
    for (const p of sourcePaths)
      owned += Math.ceil(readFileSync(p).length / 4096) * 4096;
    high = Math.max(
      high,
      owned + reserve,
      Math.max(0, ledger.anchor_free - stat()),
    );
    if (high > cap || floor + high > cumulative || stat() < 8589934592)
      throw Error("Native diagnostic budget rejected");
    ledger.high_water = high;
    writeFileSync(ledgerFile, JSON.stringify(ledger, null, 2));
    return { owned, additional: high, free: stat() };
  }
  function config(label) {
    overall();
    const run_root = resolve(root, label);
    mkdirSync(run_root);
    const c = {
      id: randomUUID(),
      kind: "directed",
      authorization: "be1a35a7-io-only",
      run_root,
      stop_file: resolve(run_root, "stop.json"),
      anchor_free: stat(),
      maximum_additional: cap,
      historical_floor: floor,
      cumulative_maximum: cumulative,
    };
    const bytes = JSON.stringify(c);
    writeFileSync(resolve(run_root, "identity.json"), bytes, { flag: "wx" });
    c.sha = digest(bytes);
    initializeDdlControl(c, {});
    const assertLive = () => {
      if (digest(readFileSync(resolve(run_root, "identity.json"))) !== c.sha)
        throw Object.assign(Error("Native context changed"), {
          code: "IO_CONTEXT_HASH",
        });
      if (existsSync(c.stop_file))
        throw Object.assign(Error("Native context closed"), {
          code: "IO_CONTEXT_STOPPED",
        });
    };
    return { c, assertLive };
  }
  async function run(
    label,
    {
      reader = "php",
      hold = 0,
      stopInHold = false,
      duration = 1200,
      permanent = false,
      closed = false,
      wrong = false,
    } = {},
  ) {
    const { c, assertLive } = config(label),
      r = c.run_root;
    let sequence = 0,
      previous = 0,
      coord,
      primary,
      beforeTrigger = null;
    const markStop = (error) => {
      if (!existsSync(c.stop_file))
        writeFileSync(
          c.stop_file,
          JSON.stringify({ id: c.id, reason: error?.code ?? "diagnostic_end" }),
          { flag: "wx" },
        );
    };
    const physical = () => {
      const free = stat();
      if (free < 8589934592) throw Error("Physical8GiB required");
    };
    const measure = () => {
      assertLive();
      overall();
      const s = consistentAllocatedBytes(r),
        free = stat(),
        b = conservativeStorageSample({
          free,
          anchorFree: c.anchor_free,
          owned: s.bytes,
          previousAdditional: previous,
          reserve,
          maximum: cap,
          floor,
          cumulativeMaximum: cumulative,
        });
      previous = b.conservative_additional;
      const payload = "FICTITIOUS:" + c.id + ":" + sequence;
      const record = {
        at: new Date().toISOString(),
        id: c.id,
        stage: "attempt10-monitor",
        sequence: sequence++,
        ...b,
        measurement_complete: s.complete,
        measurement_scans: s.scans,
        payload,
        payload_sha256: digest(payload),
      };
      persistStorageJournal(r, "attempt10-monitor", record, {
        id: c.id,
        latest: true,
        assertLive,
        assertPhysical: physical,
      });
      return record;
    };
    coord = new DdlCoordinator(
      c,
      {},
      {
        checkContext: assertLive,
        measure,
        onStop: markStop,
        reservation: 2097152,
      },
    );
    let child, done, readerConfig;
    try {
      coord.start();
      atomicJson(resolve(r, "manifest-local.json"), {
        id: c.id,
        state: "local_prepared",
      });
      mkdirSync(resolve(r, "resources"));
      atomicJson(resolve(r, "resources", "local.json"), {
        id: c.id,
        path: "manifest-local.json",
      });
      if (closed) markStop({ code: "IO_CONTEXT_STOPPED" });
      if (wrong) c.sha = "0".repeat(64);
      if (permanent) {
        renameSync(
          resolve(r, "storage-latest.json"),
          resolve(r, "storage-latest.retained.json"),
        );
        mkdirSync(resolve(r, "storage-latest.json"));
      }
      if (reader) {
        const cfg = {
          id: c.id,
          latest: resolve(r, "storage-latest.json"),
          stop: c.stop_file,
          publication: resolve(r, "checkpoint-publication.jsonl"),
          hold_ms: hold,
          stop_in_hold: stopInHold,
          iterations: hold ? 1 : Math.ceil(duration / 10),
          interval_ms: 10,
          events: resolve(root, label + "-reader-events.jsonl"),
          opened: resolve(root, label + "-opened.json"),
          result: resolve(root, label + "-reader-result.json"),
        };
        readerConfig = cfg;
        const f = resolve(root, label + "-reader.private.json");
        writeFileSync(f, JSON.stringify(cfg));
        child = spawn(
          reader === "php" ? "C:/xampp/php/php.exe" : process.execPath,
          reader === "php"
            ? ["scripts/b4-native-io-reader.php", f]
            : [import.meta.filename, "--node-reader", f],
          {
            cwd: workspace,
            windowsHide: true,
            stdio: ["ignore", "pipe", "pipe"],
          },
        );
        const chunks = [];
        child.stdout.on("data", (b) => chunks.push(b));
        child.stderr.on("data", (b) => chunks.push(b));
        done = new Promise((yes, no) => {
          child.once("error", no);
          child.once("close", (code) => {
            writeFileSync(
              resolve(root, label + "-reader.private.log"),
              Buffer.concat(chunks),
            );
            yes(code);
          });
        });
        if (hold) {
          const until = performance.now() + 4000;
          while (!existsSync(cfg.opened)) {
            if (performance.now() > until) throw Error("Reader did not open");
            await pause(2);
          }
        }
      }
      if (hold || permanent || closed || wrong) {
        beforeTrigger = JSON.parse(
          readFileSync(
            resolve(
              r,
              permanent
                ? "storage-latest.retained.json"
                : "storage-latest.json",
            ),
          ),
        ).sequence;
        coord.lastIdle = -Infinity;
        coord.tick();
      } else {
        const end = performance.now() + duration;
        let transition = false;
        while (performance.now() < end && !coord.firstFailure) {
          if (!transition && performance.now() > end - duration / 2) {
            atomicJson(resolve(r, "manifest-cloud.json"), {
              id: c.id,
              state: "cloud_pending",
            });
            atomicJson(resolve(r, "resources", "cloud.json"), {
              id: c.id,
              path: "manifest-cloud.json",
            });
            transition = true;
          }
          await pause(50);
        }
      }
      primary = coord.firstFailure;
    } catch (error) {
      primary ??= {
        error_class: error.name,
        error_code: error.code ?? null,
        syscall: error.syscall ?? null,
      };
      markStop(error);
    } finally {
      coord.close();
      markStop();
      if (done) await done;
    }
    const latest = JSON.parse(
      readFileSync(
        resolve(
          r,
          permanent ? "storage-latest.retained.json" : "storage-latest.json",
        ),
      ),
    );
    assert.equal(latest.id, c.id);
    assert.equal(latest.payload_sha256, digest(latest.payload));
    const readerResult =
      readerConfig && existsSync(readerConfig.result)
        ? JSON.parse(readFileSync(readerConfig.result))
        : null;
    if (readerResult) assert.equal(readerResult.errors, 0);
    assert.throws(assertLive);
    const result = {
      label,
      reader,
      hold_ms: hold,
      node_pid: process.pid,
      reader_pid: readerResult?.pid ?? null,
      reader_valid_records: readerResult?.valid_records ?? 0,
      last_valid_sequence: coord.lastApproved?.sequence ?? null,
      before_trigger_sequence: beforeTrigger,
      published_sequence: latest.sequence,
      primary,
      publication_recovery_file: existsSync(
        resolve(r, "checkpoint-publication.jsonl"),
      ),
      closed: true,
      files: readdirSync(r),
    };
    writeFileSync(
      resolve(r, "case-result.json"),
      JSON.stringify(result, null, 2),
    );
    results.push(result);
    overall();
    return result;
  }
  try {
    const normal = await run("native-concurrent", { duration: 8000 });
    const php = await run("php-open-handle", { hold: 80 });
    const node = await run("node-open-handle", { reader: "node", hold: 80 });
    if (mode === "--baseline") {
      if (php.primary) {
        assert.equal(php.primary.error_code, "EPERM");
        assert.equal(php.primary.syscall, "rename");
        assert.equal(php.primary.destination_path?.role, "storage-latest.json");
      }
      if (node.primary) {
        assert.equal(node.primary.error_code, "EPERM");
        assert.equal(node.primary.syscall, "rename");
      }
    } else {
      assert.equal(normal.primary, null);
      assert.equal(php.primary, null);
      assert.equal(node.primary, null);
      assert(php.publication_recovery_file);
      const permanent = await run("permanent-open-handle", { hold: 600 });
      assert.equal(permanent.primary?.error_code, "EPERM");
      assert.equal(
        permanent.published_sequence,
        permanent.before_trigger_sequence,
      );
      const stop = await run("stop-during-open-handle", {
        hold: 200,
        stopInHold: true,
      });
      assert.equal(stop.primary?.error_code, "EPERM");
      assert.equal(stop.published_sequence, stop.before_trigger_sequence);
      const io = await run("permanent-pending-directory", {
        reader: null,
        permanent: true,
      });
      assert(io.primary);
      assert.equal(io.published_sequence, io.before_trigger_sequence);
      const closed = await run("closed-context", {
        reader: null,
        closed: true,
      });
      assert.equal(closed.published_sequence, 0);
      const wrong = await run("wrong-context", { reader: null, wrong: true });
      assert.equal(wrong.primary?.error_code, "IO_CONTEXT_HASH");
      assert.equal(wrong.published_sequence, 0);
    }
    const budget = overall();
    const report = {
      passed: true,
      mode,
      root,
      sql_connections: 0,
      sql_schemas: 0,
      sql_accounts: 0,
      new_preparations: 0,
      results,
      budget,
      cumulative_conservative: floor + budget.additional,
      remaining_global: cumulative - floor - budget.additional,
      additional_cap: cap,
    };
    writeFileSync(
      resolve(root, "result.json"),
      JSON.stringify(report, null, 2),
    );
    console.log(
      JSON.stringify({
        passed: true,
        mode,
        root,
        cases: results.length,
        budget,
      }),
    );
  } catch (error) {
    const budget = overall();
    writeFileSync(
      resolve(root, "result.json"),
      JSON.stringify(
        {
          passed: false,
          mode,
          results,
          error_class: error.name,
          error_code: error.code ?? null,
          message: error.message,
          budget,
        },
        null,
        2,
      ),
    );
    console.log(
      JSON.stringify({ passed: false, root, error: error.message, budget }),
    );
    process.exitCode = 1;
  }
}
