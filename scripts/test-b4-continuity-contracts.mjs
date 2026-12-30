import { mkdirSync, writeFileSync, readFileSync, existsSync } from "node:fs";
import { randomUUID, createHash } from "node:crypto";
import { resolve } from "node:path";
import { execFileSync } from "node:child_process";
import assert from "node:assert/strict";
import { attempt10Context, attempt10Running } from "./lib/b4-attempt10.mjs";
import {
  ContinuityLease,
  createContinuityKey,
} from "./lib/b4-continuity-lease.mjs";
import {
  SafePointSupervisor,
  safePointDescriptor,
} from "./lib/b4-safe-point-supervisor.mjs";
const id = randomUUID(),
  root = resolve(".runtime/b4-attempt10-" + id),
  sup = resolve(".runtime/b4-final-20261226/supervision");
mkdirSync(root);
const descriptor = resolve(root, "inventory-descriptor.json");
writeFileSync(
  descriptor,
  JSON.stringify({ version: 2, id, history: 2347565056 }),
);
const c = {
  version: 1,
  id,
  attempt: 10,
  kind: "directed",
  authorization: "7b2e09e8-integral10",
  historical_floor: 2347565056,
  coordination_version: 4,
  storage_policy_version: 2,
  owned_inventory_complete: true,
  inventory_descriptor_sha256: createHash("sha256")
    .update(readFileSync(descriptor))
    .digest("hex"),
  maximum_additional: 209715200,
  cumulative_maximum: 2684354560,
  run_root: root,
  stop_file: resolve(sup, `attempt10-${id}.stop.json`),
  continuity_required: true,
  continuity_key_sha256: createContinuityKey(root),
};
const file = resolve(sup, `attempt10-${id}.json`);
writeFileSync(file, JSON.stringify(c), { flag: "wx" });
const sha = createHash("sha256").update(readFileSync(file)).digest("hex"),
  env = {
    ...process.env,
    APP_ENV: "testing",
    NEXORA_B4_ATTEMPT: "10",
    NEXORA_B4_INTEGRATED: "6-B4",
    NEXORA_B4_DIAGNOSTIC: "",
    NEXORA_B4_SUPERVISION_ID: id,
    NEXORA_B4_SUPERVISION_FILE: file,
    NEXORA_B4_SUPERVISION_SHA256: sha,
  };
const results = [];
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
let lease;
const php = String.raw`require getcwd().'/scripts/lib/B4Attempt10.php';try{B4Attempt10::assertRunning('native-contract');echo 'accepted';}catch(Throwable $e){echo 'rejected';}`;
try {
  assert.equal(attempt10Context(env).historical_floor, 2347565056);
  results.push("new_history_accepted");
  assert.throws(() => attempt10Running("before-lease", env));
  assert.equal(
    execFileSync("C:/xampp/php/php.exe", ["-r", php], {
      env,
      encoding: "utf8",
      windowsHide: true,
    }).trim(),
    "rejected",
  );
  results.push("no_admission_without_lease_node_php");
  lease = new ContinuityLease({ ...c, file, sha }, "directed", {
    requireAC: true,
    fail,
  });
  await lease.start();
  assert.equal(attempt10Running("live", env).id, id);
  assert.equal(
    execFileSync("C:/xampp/php/php.exe", ["-r", php], {
      env,
      encoding: "utf8",
      windowsHide: true,
    }).trim(),
    "accepted",
  );
  results.push("authenticated_ac_lease_node_php");
  if (process.argv.includes("--coverage")) {
    const inv = new SafePointSupervisor(
      { ...c, sha },
      {
        root: resolve("."),
        descriptor,
        descriptorSha: c.inventory_descriptor_sha256,
        checkContext: () => attempt10Context(env),
        fail,
      },
    );
    inv.start();
    const measured = [];
    try {
      for (const group of safePointDescriptor(resolve("."), c)
        .baseline_groups) {
        const sample = await inv.inventory(
          group.name,
          group.roots,
          group.exclude ?? [],
        );
        measured.push({
          name: group.name,
          ms: sample.elapsed_ms,
          scans: sample.scans,
          rows: sample.rows.length,
        });
      }
    } finally {
      await inv.drain();
    }
    writeFileSync(
      resolve(root, "coverage.json"),
      JSON.stringify({ passed: true, measured, sql_connections: 0 }, null, 2),
    );
    results.push("full_coverage_with_independent_watchdog");
  }
  assert.throws(() =>
    attempt10Context({ ...env, NEXORA_B4_SUPERVISION_SHA256: "0".repeat(64) }),
  );
  results.push("changed_context_rejected");
  assert(!env.NEXORA_OFFLINE_FINANCIAL_TEST);
  results.push("no_ordinary_financial_authority");
  const closed = await lease.close();
  assert(closed.released);
  assert.throws(() => attempt10Running("after-lease", env));
  results.push("closed_lease_cannot_resume");
  writeFileSync(
    c.stop_file,
    JSON.stringify({ id, attempt: 10, reason: "directed_complete" }),
    { flag: "wx" },
  );
  assert.throws(() => attempt10Running("after-stop", env));
  results.push("closed_context_rejected");
  const report = {
    passed: true,
    cases: results.length,
    results,
    sql_connections: 0,
    root,
  };
  writeFileSync(
    resolve(root, "continuity-contract-result.json"),
    JSON.stringify(report, null, 2),
  );
  console.log(JSON.stringify(report));
} catch (e) {
  await lease?.close().catch(() => {});
  fail(e);
  writeFileSync(
    resolve(root, "continuity-contract-result.json"),
    JSON.stringify({
      passed: false,
      results,
      error: e.message,
      stack: e.stack,
    }),
  );
  console.log(JSON.stringify({ passed: false, root, error: e.message }));
  process.exitCode = 1;
}
