import {
  readFileSync,
  writeFileSync,
  mkdirSync,
  existsSync,
  statfsSync,
} from "node:fs";
import { resolve } from "node:path";
import { randomUUID, createHash, X509Certificate } from "node:crypto";
import { execFileSync } from "node:child_process";
import assert from "node:assert/strict";
import { checkInstallerInput } from "./lib/b4-preparation-contracts.mjs";
import {
  validateEnvironment,
  validateProfile,
  validateLease,
  PHP,
} from "../local-server/contract.mjs";
import { attempt10Context, attempt10Running } from "./lib/b4-attempt10.mjs";
const root = resolve(".runtime", "b4-contracts-0878-" + randomUUID());
mkdirSync(root, { recursive: true });
const fs = statfsSync(root);
assert(fs.bavail * fs.bsize >= 9663676416);
const php = JSON.parse(
  execFileSync(
    "C:/xampp/php/php.exe",
    ["scripts/test-b4-preparation-contracts.php"],
    { encoding: "utf8", windowsHide: true, timeout: 20000 },
  ),
);
assert(php.passed);
let cases = php.cases;
const test = (label, f) => {
  f();
  cases++;
};
const pair = php.names[0],
  id = randomUUID(),
  sid = "S-1-5-21-123456",
  token = "a".repeat(64);
const input = {
  tenant: 1,
  branch: 1,
  mode: "isolated-test",
  http: 5218,
  backend: 8038,
  control: 5297,
  network: {
    version: 1,
    interfaces: ["loopback"],
    port: 5468,
    discovery: false,
  },
  sql: {
    host: "127.0.0.1",
    port: 3322,
    recovery: 0,
    version: "11.4.14-MariaDB",
    datadir: resolve(".runtime/sql-eval6a2-11.4.14-3322/data"),
    database: pair.database,
  },
  environment: {
    DB_CONNECTION: "mysql",
    DB_HOST: "127.0.0.1",
    DB_PORT: "3322",
    DB_DATABASE: pair.database,
    DB_USERNAME: pair.user,
    DB_PASSWORD: "FICTITIOUS_NOT_A_CREDENTIAL",
    NEXORA_EVAL_RUN_TOKEN: token,
  },
};
const manifest = {
  database: pair.database,
  phase: "ready",
  filter: "LocalCommercialRuntimeTest",
  local_commercial: true,
  local_identity: true,
  local_network: true,
  account_revoked: false,
  token,
};
test("actual installer validators accept generated names", () =>
  checkInstallerInput(input, manifest, id, sid));
for (const [field, value] of [
  ["DB_USERNAME", "nx_eval10_" + "a".repeat(16)],
  ["DB_USERNAME", "root"],
  ["DB_DATABASE", "nexora_pos"],
  ["DB_HOST", "localhost"],
  ["DB_PORT", "3323"],
  ["DB_CONNECTION", "sqlite"],
  ["DB_PASSWORD", ""],
  ["DB_URL", "mysql://forbidden"],
  ["DB_SOCKET", "forbidden"],
])
  test("reject " + field, () =>
    assert.throws(() =>
      checkInstallerInput(
        { ...input, environment: { ...input.environment, [field]: value } },
        manifest,
        id,
        sid,
      ),
    ),
  );
test("revoked lease", () =>
  assert.throws(() =>
    checkInstallerInput(input, { ...manifest, account_revoked: true }, id, sid),
  ));
test("wrong token", () =>
  assert.throws(() =>
    checkInstallerInput(input, { ...manifest, token: "b".repeat(64) }, id, sid),
  ));
test("not ready", () =>
  assert.throws(() =>
    checkInstallerInput(input, { ...manifest, phase: "migrating" }, id, sid),
  ));
test("protected SQL", () =>
  assert.throws(() =>
    checkInstallerInput(
      { ...input, sql: { ...input.sql, port: 3323 } },
      manifest,
      id,
      sid,
    ),
  ));
test("protected listener", () =>
  assert.throws(() =>
    checkInstallerInput({ ...input, http: 5174 }, manifest, id, sid),
  ));
test("commercial scope", () =>
  assert.throws(() =>
    validateEnvironment({ commercialExperiment: true, installation: id }, {}),
  ));
test("identity scope", () =>
  assert.throws(() =>
    validateEnvironment({ identityExperiment: true, network: {} }, {}),
  ));
const source = (p) => readFileSync(p, "utf8");
for (const p of [
  "scripts/b4-attempt10-prepare.mjs",
  "scripts/b4-attempt10-runner.mjs",
])
  test("same ready pointer " + p, () =>
    assert(source(p).includes("attempt10-prepared-0878.json")),
  );
test("new scope Node", () =>
  assert(
    source("scripts/lib/b4-attempt10.mjs").includes("0878cfbd-integral10"),
  ));
test("new scope PHP", () =>
  assert(
    source("scripts/lib/B4Attempt10.php").includes("0878cfbd-integral10"),
  ));
test("new DDL scope", () =>
  assert(
    source("scripts/lib/B4DdlClient.php").includes("0878cfbd-integral10"),
  ));
test("repository explicit, not nested event", () => {
  const s = source("scripts/evaluate-sql.php");
  assert(s.includes("B4MigrationPreparation::repository"));
  assert(!s.includes("CommandFinished"));
});
test("repository gate before second", () =>
  assert(
    source("scripts/b4-attempt10-prepare.mjs").includes(
      "Repository and125 migration checkpoints required before next fixture",
    ),
  ));
for (const p of [
  "backend/tests/Feature/LocalCommercialRuntimeTest.php",
  "backend/tests/Feature/CloudCommercialExchangeTest.php",
  "local-server/lab-local-browser.mjs",
])
  test("selector10 " + p, () =>
    assert(source(p).includes("'10'") || source(p).includes('"10"')),
  );
test("helper720", () =>
  assert(source("local-server/lab-financial.mjs").includes("720000")));
test("helper600", () =>
  assert(source("local-server/lab-financial.php").includes("600")));
test("authority900", () =>
  assert(
    source("backend/app/Domains/Cloud/OfflineOperationalContext.php").includes(
      "900",
    ),
  ));
test("drain preserves errors", () =>
  assert(
    source("backend/tests/Feature/LocalCommercialRuntimeTest.php").includes(
      "MonotonicProcessDrain::cleanup",
    ),
  ));
test("private PHP hash", () =>
  assert.equal(
    createHash("sha256").update(readFileSync(PHP)).digest("hex"),
    JSON.parse(source("local-server/toolchain-lock.json")).php_exe_sha256,
  ));
test("frontend build exists", () =>
  assert(existsSync("frontend/dist/index.html")));
test("Firefox available", () =>
  assert(existsSync(".runtime/b4-final-20261226/browser/firefox/firefox.exe")));
test("CA verification retained", () =>
  assert(
    source("local-server/lab-tls-check.mjs").includes(
      "ignoreHTTPSErrors: false",
    ),
  ));
test("financial source pin", () =>
  assert(
    source("local-server/lab-financial.mjs").includes(
      "Current guards require a newly packaged fixture",
    ),
  ));
const contextId = randomUUID(),
  runRoot = resolve(".runtime", "b4-attempt10-" + contextId),
  base = resolve(".runtime/b4-final-20261226/supervision"),
  contextFile = resolve(base, "attempt10-" + contextId + ".json");
mkdirSync(runRoot);
const c = {
  version: 1,
  id: contextId,
  attempt: 10,
  kind: "directed",
  authorization: "0878cfbd-integral10",
  historical_floor: 2051854336,
  coordination_version: 2,
  maximum_additional: 209715200,
  cumulative_maximum: 2684354560,
  anchor_free: fs.bavail * fs.bsize,
  run_root: runRoot,
  stop_file: resolve(base, "attempt10-" + contextId + ".stop.json"),
};
const bytes = JSON.stringify(c),
  sha = createHash("sha256").update(bytes).digest("hex");
writeFileSync(contextFile, bytes, { flag: "wx" });
const env = {
  ...process.env,
  APP_ENV: "testing",
  NEXORA_B4_ATTEMPT: "10",
  NEXORA_B4_INTEGRATED: "6-B4",
  NEXORA_B4_DIAGNOSTIC: "",
  NEXORA_B4_SUPERVISION_ID: contextId,
  NEXORA_B4_SUPERVISION_FILE: contextFile,
  NEXORA_B4_SUPERVISION_SHA256: sha,
};
try {
  test("actual Node context", () =>
    assert.equal(attempt10Context(env).id, contextId));
  test("actual PHP context", () =>
    assert.equal(
      execFileSync(
        "C:/xampp/php/php.exe",
        [
          "-r",
          "require 'scripts/lib/B4Attempt10.php';echo B4Attempt10::context()['id'];",
        ],
        { env, encoding: "utf8", windowsHide: true },
      ),
      contextId,
    ));
  test("bad context hash", () =>
    assert.throws(() =>
      attempt10Context({
        ...env,
        NEXORA_B4_SUPERVISION_SHA256: "0".repeat(64),
      }),
    ));
  writeFileSync(
    c.stop_file,
    JSON.stringify({ id: contextId, reason: "directed_complete" }),
    { flag: "wx" },
  );
  test("closed context rejected", () =>
    assert.throws(() => attempt10Running("directed", env)));
} finally {
  if (!existsSync(c.stop_file))
    writeFileSync(
      c.stop_file,
      JSON.stringify({ id: contextId, reason: "directed_failed" }),
      { flag: "wx" },
    );
}
const paths = [
  "scripts/b4-attempt10-prepare.mjs",
  "scripts/b4-attempt10-runner.mjs",
  "scripts/lib/B4Attempt10Fixtures.php",
  "scripts/lib/B4Attempt10.php",
  "scripts/lib/b4-attempt10.mjs",
  "scripts/lib/B4DdlClient.php",
  "scripts/lib/B4MigrationPreparation.php",
  "scripts/lib/b4-preparation-contracts.mjs",
  "scripts/evaluate-sql.php",
  "local-server/contract.mjs",
  "local-server/install.mjs",
  "scripts/lib/b4-ddl-coordinator.mjs",
];
const report = {
  passed: true,
  contract_cases: cases,
  sql_fixtures: 0,
  root,
  source_sha256: Object.fromEntries(
    paths.map((p) => [
      p,
      createHash("sha256").update(readFileSync(p)).digest("hex"),
    ]),
  ),
};
writeFileSync(resolve(root, "result.json"), JSON.stringify(report, null, 2));
writeFileSync(
  ".runtime/b4-final-20261226/contracts-approved-0878.json",
  JSON.stringify(report, null, 2),
  { flag: "wx" },
);
console.log(JSON.stringify({ passed: true, cases, sql_fixtures: 0, root }));
