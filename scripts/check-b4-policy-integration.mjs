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
const flow = JSON.parse(readFileSync(evidence.flow));
for (const [p, sha] of Object.entries(flow.source_sha256))
  if (hash(p) !== sha) throw Error("Flow source changed: " + p);
if (
  hash("docs/PHASE6_B2_LOCAL_NETWORK.md") !==
  "9bbb679adf77a25711aac9e2b9bc913697a6939c46cf4914d075aab6217f7e86"
)
  throw Error("Protected B2 changed");
if (existsSync(resolve(base, "attempt10-execution.private.json")))
  throw Error("Integral marker consumed");
const artifacts = readdirSync(".runtime")
  .filter(
    (n) =>
      /^b4-(?:inventory-check|supervisor-check|safe-ddl|coverage)-[a-f0-9-]{36}$/.test(
        n,
      ) ||
      n === "b4-flow-simulation-cd740f6b-2ce2-49da-b54d-ec14c111dd7b" ||
      n === "b4-flow-simulation-69471d3a-b030-4809-b173-3d6ac300d78d" ||
      resolve(".runtime", n) === resolve(flow.root),
  )
  .map((n) => resolve(".runtime", n));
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
const forecast = 174 * 1024 ** 2 + 20971520 + allowance + sample.peak_bytes;
if (forecast > 209715200 || 2199375872 + forecast > 2684354560)
  throw Error("Complete forecast exceeded");
const fs = statfsSync(root),
  free = fs.bavail * fs.bsize;
if (free < 9663676416 || free - forecast < 8589934592)
  throw Error("Physical forecast exceeded");
const report = {
  passed: true,
  authorization: "cb9db8bf",
  history: 2199375872,
  cap: 209715200,
  global_cap: 2684354560,
  source_bytes_upper: sourceBytes,
  preparation_allowance: allowance,
  artifact_bytes: sample.peak_bytes,
  forecast,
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
  resolve(base, "monitor-approved-cb9.json"),
  JSON.stringify(report, null, 2),
  { flag: "wx" },
);
console.log(
  JSON.stringify({
    passed: true,
    forecast,
    free,
    artifact_bytes: sample.peak_bytes,
    source_bytes_upper: sourceBytes,
    additional_cap: 209715200,
  }),
);
