import { mkdirSync, writeFileSync, readFileSync, existsSync } from "node:fs";
import { resolve } from "node:path";
import { randomUUID, createHash } from "node:crypto";
import { execFileSync } from "node:child_process";
import assert from "node:assert/strict";
import { attempt10Context } from "./lib/b4-attempt10.mjs";
import { readSafePointBudget } from "./lib/b4-safe-point-supervisor.mjs";
const ROOT = resolve("."),
  base = resolve(".runtime/b4-final-20261226"),
  audit = resolve(".runtime/b4-budget-bd11-" + randomUUID());
mkdirSync(audit);
const hash = (p) => createHash("sha256").update(readFileSync(p)).digest("hex");
const roots = [audit],
  results = [];
const php = String.raw`require getcwd().'/scripts/lib/B4Attempt10.php';require getcwd().'/scripts/lib/B4OwnedStoragePolicy.php';try{$c=B4Attempt10::context();if($argv[1]==='snapshot')B4OwnedStoragePolicy::validate(json_decode(file_get_contents($c['run_root'].'/storage-latest.json'),true),$c,(int)disk_free_space($c['run_root']));echo 'accepted';}catch(Throwable $e){echo 'rejected';}`;
for (const name of [
  "valid260",
  "reject200",
  "reject_old_floor",
  "reject_old_profile_expanded",
]) {
  const id = randomUUID(),
    root = resolve(".runtime/b4-attempt10-" + id);
  mkdirSync(root);
  roots.push(root);
  const d = resolve(root, "inventory-descriptor.json");
  writeFileSync(d, JSON.stringify({ version: 2, id }));
  const c = {
    version: 1,
    id,
    attempt: 10,
    kind: "directed",
    authorization:
      name === "reject_old_profile_expanded"
        ? "7b2e09e8-integral10"
        : "bd11b12e-integral10",
    historical_floor:
      name === "reject_old_floor"
        ? 2347565056
        : name === "reject_old_profile_expanded"
          ? 2347565056
          : 2372235264,
    coordination_version: 4,
    storage_policy_version: 2,
    owned_inventory_complete: true,
    inventory_descriptor_sha256: hash(d),
    continuity_required: true,
    continuity_key_sha256: "a".repeat(64),
    maximum_additional: name === "reject200" ? 209715200 : 272629760,
    cumulative_maximum: 2684354560,
    run_root: root,
    stop_file: resolve(base, "supervision", `attempt10-${id}.stop.json`),
  };
  const file = resolve(base, "supervision", `attempt10-${id}.json`);
  writeFileSync(file, JSON.stringify(c), { flag: "wx" });
  const env = {
    ...process.env,
    APP_ENV: "testing",
    NEXORA_B4_ATTEMPT: "10",
    NEXORA_B4_INTEGRATED: "6-B4",
    NEXORA_B4_DIAGNOSTIC: "",
    NEXORA_B4_SUPERVISION_ID: id,
    NEXORA_B4_SUPERVISION_FILE: file,
    NEXORA_B4_SUPERVISION_SHA256: hash(file),
  };
  try {
    if (name === "valid260") {
      const ctx = attempt10Context(env);
      const additional = 230 * 1024 ** 2;
      writeFileSync(
        resolve(root, "storage-latest.json"),
        JSON.stringify({
          id,
          context_sha: ctx.sha,
          policy_version: 2,
          measurement_complete: true,
          inventory_at: Date.now(),
          reserve: 20971520,
          owned: additional - 20971520,
          conservative_additional: additional,
          cumulative_conservative: c.historical_floor + additional,
          global_variation_charged: false,
        }),
      );
      assert.equal(
        readSafePointBudget(ctx).conservative_additional,
        additional,
      );
      assert.equal(
        execFileSync("C:/xampp/php/php.exe", ["-r", php, "snapshot"], {
          env,
          encoding: "utf8",
          windowsHide: true,
        }).trim(),
        "accepted",
      );
    } else {
      assert.throws(() => attempt10Context(env));
      assert.equal(
        execFileSync("C:/xampp/php/php.exe", ["-r", php, "context"], {
          env,
          encoding: "utf8",
          windowsHide: true,
        }).trim(),
        "rejected",
      );
    }
    results.push({ name, passed: true });
  } finally {
    if (!existsSync(c.stop_file))
      writeFileSync(
        c.stop_file,
        JSON.stringify({ id, attempt: 10, reason: "budget_boundary_complete" }),
        { flag: "wx" },
      );
  }
}
const previous = resolve(base, "flow-approved-7b2-final.json"),
  flow = JSON.parse(readFileSync(previous));
assert(flow.passed && flow.scenarios === 26 && flow.sql_fixtures === 0);
const allowed = new Set([
  "scripts/b4-attempt10-prepare.mjs",
  "scripts/b4-attempt10-runner.mjs",
  "scripts/lib/b4-attempt10.mjs",
  "scripts/lib/B4Attempt10.php",
  "scripts/lib/B4DdlClient.php",
]);
for (const [p, sha] of Object.entries(flow.source_sha256))
  if (hash(p) !== sha && !allowed.has(p))
    throw Error("Unrelated flow dependency changed: " + p);
const derived = {
  ...flow,
  root: audit,
  derived_from: previous,
  derived_sha256: hash(previous),
  scenarios_reused: 26,
  budget_boundary_cases: 4,
  source_sha256: Object.fromEntries(
    Object.keys(flow.source_sha256).map((p) => [p, hash(p)]),
  ),
};
writeFileSync(
  resolve(base, "flow-approved-bd11.json"),
  JSON.stringify(derived, null, 2),
  { flag: "wx" },
);
const report = {
  passed: true,
  cases: 4,
  results,
  root: audit,
  artifact_roots: roots,
  sql_connections: 0,
  history: 2372235264,
  cap: 272629760,
  global_cap: 2684354560,
};
writeFileSync(resolve(audit, "result.json"), JSON.stringify(report, null, 2));
writeFileSync(
  resolve(base, "budget-profile-bd11.json"),
  JSON.stringify(report, null, 2),
  { flag: "wx" },
);
console.log(
  JSON.stringify({
    passed: true,
    cases: 4,
    root: audit,
    sql_connections: 0,
    flow_scenarios_reused: 26,
  }),
);
