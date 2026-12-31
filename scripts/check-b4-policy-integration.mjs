import {
  readFileSync,
  writeFileSync,
  readdirSync,
  statfsSync,
  existsSync,
} from "node:fs";
import { resolve } from "node:path";
import { createHash } from "node:crypto";
import { fullInventory } from "./lib/b4-safe-point-inventory.mjs";
const root = resolve("."),
  base = resolve(".runtime/b4-final-20261226");
const hash = (p) => createHash("sha256").update(readFileSync(p)).digest("hex");
const copy=process.argv.includes("--2c8");
const current = copy || process.argv.includes("--bd11");
const next = current || process.argv.includes("--7b2");
const globalCap=copy?3221225472:2684354560;
const history = copy ? 2546208768 : current ? 2372235264 : next ? 2347565056 : 2199375872;
const cap = copy ? 335544320 : current ? 272629760 : 209715200;
const evidence = {
  inventory:
    ".runtime/b4-inventory-check-5de55780-50a7-4d0e-bf18-47acd739a382/result.json",
  supervisor:
    ".runtime/b4-supervisor-check-4989086f-9c2d-4a22-9578-48338c28a630/result.json",
  ddl: ".runtime/b4-safe-ddl-1cdd4054-87dc-4e07-ba86-39558e2ae565/result.json",
  flow: ".runtime/b4-final-20261226/flow-approved-cb9-final.json",
  coverage:
    ".runtime/b4-coverage-0616d43e-8165-40d1-b1d5-b2ff64ccd53b/result.json",
  eperm:
    ".runtime/b4-io-native-eac45a26-a9f9-41c8-9325-764fbe281205/result.json",
  publication:
    ".runtime/b4-io-native-e5d0a040-e694-4f99-be43-19e2e65ea0ab/result.json",
};
if (next)
  Object.assign(evidence, {
    inventory:
      ".runtime/b4-inventory-check-3d318adb-4374-49b7-b6b2-6ae612c4635c/result.json",
    supervisor:
      ".runtime/b4-supervisor-check-53c55a34-4a6e-44f4-8516-be54dc8524b5/result.json",
    ddl: ".runtime/b4-safe-ddl-ddb706a5-8de9-407a-914e-1918c36a0529/result.json",
    flow: ".runtime/b4-final-20261226/flow-approved-7b2-final.json",
    continuity:
      ".runtime/b4-continuity-native-81ac2aae-cd75-42c4-bb92-a5fd822fda8b/result.json",
    contracts:
      ".runtime/b4-attempt10-510e3f02-c515-48b0-8499-6a8d48c52944/continuity-contract-result.json",
    observability:
      ".runtime/b4-observability-0ebf994e-8ce2-4f77-93fd-7be252d55390/result.json",
    owner_exit:
      ".runtime/b4-owner-exit-11cc8278-e649-4006-be93-68e992a7ee3a/result.json",
  });
if (current)
  evidence.flow = ".runtime/b4-final-20261226/flow-approved-bd11.json";
if(copy){
 evidence.flow=".runtime/b4-final-20261226/flow-approved-2c8.json";
 evidence.copy=".runtime/b4-final-20261226/copy-approved-2c8.json";
 evidence.ddl=".runtime/b4-final-20261226/ddl-approved-2c8.json";
}
for (const [name, p] of Object.entries(evidence))
  if (JSON.parse(readFileSync(p)).passed !== true)
    throw Error("Unapproved evidence: " + name);
const sources = [
  "scripts/lib/b4-safe-point-inventory.mjs",
  "scripts/lib/b4-safe-point-supervisor.mjs",
  "scripts/lib/b4-safe-point-ddl.mjs",
  "scripts/lib/b4-attempt10.mjs",
  "scripts/lib/B4Attempt10.php",
  "scripts/lib/B4OwnedStoragePolicy.php",
  "scripts/lib/B4DdlClient.php",
  "scripts/lib/B4Attempt10Fixtures.php",
  "scripts/b4-attempt10-prepare.mjs",
  "scripts/b4-attempt10-runner.mjs",
  "local-server/install.mjs",
  "backend/tests/Feature/LocalCommercialRuntimeTest.php",
];
if (next)
  sources.push(
    "scripts/lib/b4-supervisor-telemetry.mjs",
    "scripts/lib/b4-continuity-lease.mjs",
    "scripts/lib/B4ContinuityLease.php",
    "scripts/b4-continuity-lease.ps1",
    "scripts/b4-continuity-launch.ps1",
    "scripts/lib/b4-storage-measurement.mjs",
    "scripts/lib/b4-ddl-coordinator.mjs",
  );
if(copy)sources.push("local-server/package-copy.mjs","scripts/test-b4-package-copy.mjs","scripts/test-b4-copy-budget.mjs");
const flow = JSON.parse(readFileSync(evidence.flow));
if (next) {
  const dir =
    ".runtime/b4-supervisor-diagnosis-7b2-e902713e-e26a-454a-aec9-99e81d8b83dd";
  const diagnosis = JSON.parse(readFileSync(resolve(dir, "diagnosis.json"))),
    events = JSON.parse(readFileSync(resolve(dir, "power-events.json")));
  if (
    hash(resolve(dir, "power-events.json")) !== diagnosis.evidence_sha256 ||
    diagnosis.context !== "78e3d6ea-5efd-4a2e-bcaf-0b110f21d3a9"
  )
    throw Error("Historical diagnosis integrity rejected");
  const enter = events.find((e) => e.id === 506),
    exit = events.find((e) => e.id === 507);
  if (
    !enter ||
    !exit ||
    enter.scenario !== exit.scenario ||
    enter.boot !== exit.boot ||
    exit.sleep_entered !== "true" ||
    Number(exit.sleep_us) !== 105506356
  )
    throw Error("Power episode evidence rejected");
}
for (const [p, sha] of Object.entries(flow.source_sha256))
  if (hash(p) !== sha) throw Error("Flow source changed: " + p);
if (
  hash("docs/PHASE6_B2_LOCAL_NETWORK.md") !==
  "9bbb679adf77a25711aac9e2b9bc913697a6939c46cf4914d075aab6217f7e86"
)
  throw Error("Protected B2 changed");
if (existsSync(resolve(base, "attempt10-execution.private.json")))
  throw Error("Integral marker consumed");
const artifacts = current
  ? JSON.parse(readFileSync(resolve(base, copy?"budget-profile-2c8.json":"budget-profile-bd11.json")))
      .artifact_roots
  : readdirSync(".runtime")
      .filter((n) =>
        next
          ? /^b4-(?:continuity-native|owner-exit|observability|supervisor-diagnosis-7b2)-[a-f0-9-]{36}$/.test(
              n,
            ) ||
            [
              "b4-attempt10-3bae7ef2-4fb9-400b-a98f-943405e08237",
              "b4-attempt10-828c6ae4-e985-4bd9-af07-7b4fc6dfd472",
              "b4-attempt10-a5883f85-d7ec-4224-ac13-c7d8e18d5cc0",
              "b4-attempt10-510e3f02-c515-48b0-8499-6a8d48c52944",
              "b4-inventory-check-3d318adb-4374-49b7-b6b2-6ae612c4635c",
              "b4-supervisor-check-53c55a34-4a6e-44f4-8516-be54dc8524b5",
              "b4-safe-ddl-ddb706a5-8de9-407a-914e-1918c36a0529",
            ].includes(n) ||
            resolve(".runtime", n) === resolve(flow.root)
          : /^b4-(?:inventory-check|supervisor-check|safe-ddl|coverage)-[a-f0-9-]{36}$/.test(
              n,
            ) ||
            n === "b4-flow-simulation-cd740f6b-2ce2-49da-b54d-ec14c111dd7b" ||
            n === "b4-flow-simulation-69471d3a-b030-4809-b173-3d6ac300d78d" ||
            resolve(".runtime", n) === resolve(flow.root),
      )
      .map((n) => resolve(".runtime", n));
if(copy){
 const result=JSON.parse(readFileSync(evidence.copy));
 if(result.cases!==10||result.sql_connections!==0)throw Error("Real copy prerequisites missing");
 for(const [p,sha] of Object.entries(result.source_sha256))if(hash(p)!==sha)throw Error("Copy evidence source changed: "+p);
 artifacts.push(result.root);
 artifacts.push(JSON.parse(readFileSync(evidence.ddl)).root);
}
let guardAt = 0;
const guard = () => {
  if (performance.now() - guardAt < 25) return;
  guardAt = performance.now();
  const s = statfsSync(root);
  if (s.bavail * s.bsize < 9663676416) throw Error("Physical initial floor");
};
const sample = await fullInventory(artifacts, { assertLive: guard });
const sourceBytes = sources.reduce(
  (n, p) => n + Math.ceil(readFileSync(p).length / 4096) * 4096,
  0,
);
const allowance = 2097152;
if (sourceBytes > allowance) throw Error("Preparation code allowance exceeded");
const maximumSamples = next
  ? Math.ceil(900000 / 500) + Math.ceil(1500000 / 500) + 2 * 2 * 128 + 64
  : 0;
const copyCheckpointUpper=copy?20*1024**2:0;
const checkpointUpper = maximumSamples * 8192 + copyCheckpointUpper;
const controlUpper = next ? 8 * 1024 ** 2 : 0;
const forecast =
  (next
    ? (174 - 10) * 1024 ** 2 + checkpointUpper + controlUpper
    : 174 * 1024 ** 2) +
  20971520 +
  allowance +
  sample.peak_bytes;
if (!next && (forecast > cap || history + forecast > globalCap))
  throw Error("Complete forecast exceeded");
const fs = statfsSync(root),
  free = fs.bavail * fs.bsize;
if (free < 9663676416 || free - forecast < 8589934592)
  throw Error("Physical forecast exceeded");
const report = {
  passed: forecast <= cap && history + forecast <= globalCap,
  authorization: copy ? "2c8c6a75" : current ? "bd11b12e" : next ? "7b2e09e8" : "cb9db8bf",
  history,
  cap,
  global_cap: globalCap,
  source_bytes_upper: sourceBytes,
  preparation_allowance: allowance,
  artifact_bytes: sample.peak_bytes,
  forecast,
  checkpoint_publications_upper: maximumSamples,
  checkpoint_identity_growth_upper: checkpointUpper,
  new_control_logs_upper: controlUpper,
  reason: forecast > cap ? "TASK_FORECAST_EXCEEDED" : null,
  blocked_before_sql: forecast > cap,
  free,
  artifact_roots: artifacts,
  evidence: Object.fromEntries(
    Object.entries(evidence).map(([n, p]) => [n, { path: p, sha256: hash(p) }]),
  ),
  source_sha256: Object.fromEntries(sources.map((p) => [p, hash(p)])),
  sql_connections: 0,
  integral_marker_consumed: false,
};
writeFileSync(
  resolve(
    base,
    copy ? (report.passed?"monitor-approved-2c8.json":"monitor-blocked-2c8.json") : current
      ? report.passed
        ? "monitor-approved-bd11.json"
        : "monitor-blocked-bd11.json"
      : next
        ? report.passed
          ? "monitor-approved-7b2.json"
          : process.argv.includes("--final")
            ? "monitor-blocked-7b2-final.json"
            : "monitor-blocked-7b2.json"
        : "monitor-approved-cb9.json",
  ),
  JSON.stringify(report, null, 2),
  { flag: "wx" },
);
console.log(
  JSON.stringify({
    passed: report.passed,
    forecast,
    free,
    artifact_bytes: sample.peak_bytes,
    source_bytes_upper: sourceBytes,
    additional_cap: cap,
    reason: report.reason,
  }),
);
if (!report.passed) process.exitCode = 1;
