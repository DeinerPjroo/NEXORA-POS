import { mkdirSync, writeFileSync, readFileSync, existsSync } from "node:fs";
import { readFile } from "node:fs/promises";
import { randomUUID, pbkdf2, createHash } from "node:crypto";
import { resolve } from "node:path";
import { promisify } from "node:util";
import { execFileSync } from "node:child_process";
import assert from "node:assert/strict";
import { fullInventory } from "./lib/b4-safe-point-inventory.mjs";
import { SupervisorTelemetry } from "./lib/b4-supervisor-telemetry.mjs";
import { recordFirstStorageFault } from "./lib/b4-storage-measurement.mjs";
import {
  ContinuityLease,
  createContinuityKey,
  assertContinuityLease,
} from "./lib/b4-continuity-lease.mjs";
const root = resolve(".runtime/b4-observability-" + randomUUID());
mkdirSync(root);
mkdirSync(resolve(root, "data"));
const id = randomUUID(),
  c = {
    id,
    run_root: root,
    continuity_required: true,
    stop_file: resolve(root, "STOP"),
    continuity_key_sha256: createContinuityKey(root),
  },
  file = resolve(root, "context.json");
writeFileSync(file, JSON.stringify(c));
c.file = file;
c.sha = createHash("sha256").update(readFileSync(file)).digest("hex");
const fail = (e) => {
  if (!existsSync(c.stop_file))
    writeFileSync(
      c.stop_file,
      JSON.stringify({
        id,
        attempt: 10,
        reason: e.code ?? "SUPERVISOR_COMMUNICATION",
      }),
    );
};
const telemetry = new SupervisorTelemetry(root, id, fail).start();
let lease;
const results = [];
try {
  lease = await new ContinuityLease(c, "directed", { fail }).start();
  const php = String.raw`require $argv[1]; B4ContinuityLease::assertRunning(json_decode($argv[2],true)); echo 'accepted';`;
  assert.equal(
    execFileSync(
      "C:/xampp/php/php.exe",
      [
        "-r",
        php,
        resolve("scripts/lib/B4ContinuityLease.php"),
        JSON.stringify(c),
      ],
      { encoding: "utf8", windowsHide: true },
    ).trim(),
    "accepted",
  );
  results.push({ name: "node_php_monotonic_lease", passed: true });
  for (let i = 0; i < 24; i++)
    writeFileSync(resolve(root, "data", i + ".txt"), "fictitious");
  const work = promisify(pbkdf2),
    jobs = Array.from({ length: 12 }, () =>
      work("fictitious", "lab", 300000, 16, "sha256"),
    );
  telemetry.begin("io-probe", "full_inventory");
  const slow = await fullInventory([resolve(root, "data")], {
    assertLive: () => {
      telemetry.assertContinuity();
      assertContinuityLease(c);
    },
    onOperation: (op, n) => telemetry.io(op, n),
  });
  telemetry.end();
  await Promise.all(jobs);
  results.push({
    name: "real_metadata_wait_with_busy_workers",
    passed: true,
    elapsed_ms: slow.elapsed_ms,
  });
  telemetry.begin("bounded-await", "full_inventory");
  let failure;
  try {
    await fullInventory([resolve(root, "data")], {
      deadlineMs: 50,
      assertLive: () => telemetry.assertContinuity(),
      onScan: async () => {
        await readFile(resolve(root, "data/0.txt"));
        await new Promise((r) => setTimeout(r, 80));
      },
    });
  } catch (e) {
    failure = e;
    telemetry.end(e);
  }
  assert.equal(failure.code, "INVENTORY_DEADLINE");
  assert(failure.diagnostic.elapsed_ms >= 50);
  results.push({
    name: "inventory_deadline_diagnostic",
    passed: true,
    diagnostic: failure.diagnostic,
  });
  const last = {
    id,
    sequence: 199,
    measurement_complete: true,
    conservative_additional: 12345,
  };
  writeFileSync(resolve(root, "storage-latest.json"), JSON.stringify(last));
  recordFirstStorageFault(resolve(root, "storage-failure.json"), failure, {
    ...last,
    sequence: 1,
  });
  const saved = JSON.parse(readFileSync(resolve(root, "storage-failure.json")));
  assert.equal(saved.last_successful_budget.sequence, 199);
  assert(saved.supervisor_diagnostic);
  results.push({ name: "latest_real_checkpoint_preserved", passed: true });
  telemetry.begin("stop-probe", "full_inventory");
  let stopped = false;
  await assert.rejects(
    fullInventory([resolve(root, "data")], {
      assertLive: () => {
        if (stopped)
          throw Object.assign(Error("STOP"), { code: "REQUESTED_STOP" });
      },
      onOperation: () => {
        stopped = true;
      },
    }),
    { code: "REQUESTED_STOP" },
  );
  telemetry.end();
  results.push({ name: "stop_before_next_inventory_batch", passed: true });
  telemetry.close();
  const final = await lease.close();
  assert(final.released);
  const result = { passed: true, results, sql_connections: 0, root };
  writeFileSync(resolve(root, "result.json"), JSON.stringify(result, null, 2));
  console.log(JSON.stringify(result));
} catch (e) {
  telemetry.close();
  await lease?.close().catch(() => {});
  writeFileSync(
    resolve(root, "result.json"),
    JSON.stringify({
      passed: false,
      results,
      message: e.message,
      stack: e.stack,
    }),
  );
  console.log(JSON.stringify({ passed: false, root, error: e.message }));
  process.exitCode = 1;
}
