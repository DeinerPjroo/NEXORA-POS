import {
  readFileSync,
  writeFileSync,
  mkdirSync,
  existsSync,
  statfsSync,
  readdirSync,
} from "node:fs";
import { resolve } from "node:path";
import { randomUUID, createHash } from "node:crypto";
import { execFileSync, spawn } from "node:child_process";
import { createServer } from "node:net";
import {
  attempt10Budget,
  attempt10Context,
  attempt10StorageFailure,
} from "./lib/b4-attempt10.mjs";
import {
  DdlCoordinator,
  initializeDdlControl,
} from "./lib/b4-ddl-coordinator.mjs";
import { checkSlotInstallerInput } from "./lib/b4-preparation-contracts.mjs";
import { loadTLS } from "../local-server/tls.mjs";

const ROOT = resolve(import.meta.dirname, ".."),
  BASE = resolve(ROOT, ".runtime/b4-final-20261226"),
  SUP = resolve(BASE, "supervision"),
  prepared = resolve(BASE, "attempt10-prepared-0878.json");
if (
  !["--check", "--prepare"].includes(process.argv[2]) ||
  process.argv.length !== 3
)
  throw Error("Use --check or --prepare");
if (
  existsSync(prepared) ||
  existsSync(resolve(BASE, "attempt10-preparation-0878-consumed.json"))
)
  throw Error("Attempt10 preparation already registered");
const fs = statfsSync(ROOT),
  free = fs.bavail * fs.bsize;
if (
  free < 9 * 1024 ** 3 ||
  free - 209715200 < 8 * 1024 ** 3 ||
  2051854336 + 209715200 > 2684354560
)
  throw Error("Attempt10 forecast rejected");
for (const port of [5470, 5468, 5218, 8038, 5297]) {
  const s = createServer();
  await new Promise((yes, no) => {
    s.once("error", no);
    s.listen(port, "127.0.0.1", yes);
  });
  await new Promise((yes) => s.close(yes));
}
const sql = JSON.parse(
  execFileSync(
    "C:/xampp/php/php.exe",
    ["scripts/evaluation-database.php", "status"],
    { cwd: ROOT, encoding: "utf8", windowsHide: true, timeout: 20000 },
  ),
);
if (
  sql.port !== 3322 ||
  sql.version !== "11.4.14-MariaDB" ||
  Number(sql.recovery) !== 0
)
  throw Error("Unexpected3322 identity");
const directed = JSON.parse(
  readFileSync(resolve(BASE, "attempt10-directed.json"), "utf8"),
);
if (!directed.passed || directed.cases !== 12 || directed.sql_fixtures !== 0)
  throw Error("Attempt10 directed prerequisites missing");
// Reuse the real minimal run and native monitor evidence, verifying their core sources.
const min = JSON.parse(
  readFileSync(
    resolve(
      ROOT,
      ".runtime/b4-login-91d6ed5f-4398-494c-a932-318d3398bdef/diagnosis.json",
    ),
    "utf8",
  ),
);
if (!min.client_success || min.http_requests.length !== 7)
  throw Error("Missing accepted minimal Cloud evidence");
const native = JSON.parse(
  readFileSync(
    resolve(
      ROOT,
      ".runtime/b4-monitor-bff151fd-dd60-44ac-8abd-cd4a95dfb04e/result.json",
    ),
    "utf8",
  ),
);
if (!native.passed || native.cases !== 8)
  throw Error("Missing monitor evidence");
const coordination = JSON.parse(
  readFileSync(resolve(BASE, "contracts-approved-0878.json"), "utf8"),
);
if (
  !coordination.passed ||
  coordination.sql_fixtures !== 0 ||
  coordination.contract_cases < 20
)
  throw Error("Preparation contract prerequisites missing");
for (const [path, sha] of Object.entries(coordination.source_sha256))
  if (
    createHash("sha256")
      .update(readFileSync(resolve(ROOT, path)))
      .digest("hex") !== sha
  )
    throw Error("Contract evidence source changed");
if (process.argv[2] === "--check") {
  console.log(
    JSON.stringify({
      passed: true,
      sql_port: 3322,
      free,
      forecast: 209715200,
      new_fixtures: 0,
      integral_marker_consumed: false,
    }),
  );
  process.exit(0);
}
const id = randomUUID(),
  run_root = resolve(ROOT, `.runtime/b4-attempt10-${id}`);
mkdirSync(run_root);
const sid = execFileSync(
  "C:/Windows/System32/whoami.exe",
  ["/user", "/fo", "csv", "/nh"],
  { encoding: "utf8", windowsHide: true },
).match(/S-1-5-[0-9-]+/)[0];
execFileSync(
  "C:/Windows/System32/icacls.exe",
  [
    run_root,
    "/inheritance:r",
    "/grant:r",
    `*${sid}:(OI)(CI)F`,
    "*S-1-5-18:(OI)(CI)F",
  ],
  { stdio: "pipe", windowsHide: true },
);
const c = {
  version: 1,
  id,
  attempt: 10,
  kind: "integrated",
  authorization: "0878cfbd-integral10",
  historical_floor: 2051854336,
  coordination_version: 2,
  maximum_additional: 209715200,
  cumulative_maximum: 2684354560,
  anchor_free: free,
  run_root,
  stop_file: resolve(SUP, `attempt10-${id}.stop.json`),
};
const file = resolve(SUP, `attempt10-${id}.json`),
  bytes = JSON.stringify(c, null, 2),
  sha = createHash("sha256").update(bytes).digest("hex");
writeFileSync(file, bytes, { flag: "wx" });
const env = {
  ...process.env,
  APP_ENV: "testing",
  NEXORA_B4_ATTEMPT: "10",
  NEXORA_B4_INTEGRATED: "6-B4",
  NEXORA_B4_DIAGNOSTIC: "",
  NEXORA_B4_SUPERVISION_ID: id,
  NEXORA_B4_SUPERVISION_FILE: file,
  NEXORA_B4_SUPERVISION_SHA256: sha,
  NEXORA_KEEP_TEST_RUN: "1",
};
Object.assign(process.env, env);
const pointer = {
  id,
  file,
  sha,
  run_root,
  env: Object.fromEntries(
    Object.entries(env).filter(([k]) => k.startsWith("NEXORA_B4_")),
  ),
};
writeFileSync(
  resolve(BASE, "attempt10-preparation-0878-consumed.json"),
  JSON.stringify(pointer),
  { flag: "wx" },
);
let timer = null,
  last = null,
  primary = null;
let ddl = null;
function stopPreparation(error) {
  if (!primary) primary = error;
  attempt10StorageFailure(error, c, last);
  if (!existsSync(c.stop_file))
    writeFileSync(
      c.stop_file,
      JSON.stringify({
        id,
        attempt: 10,
        reason: "coordinated_preparation_guard",
      }),
      { flag: "wx" },
    );
}
function watch() {
  timer = setInterval(() => {
    try {
      last = attempt10Budget("attempt10-monitor");
    } catch (e) {
      stopPreparation(e);
    }
  }, 500);
}

async function command(name, args, input = null) {
  const p = spawn(args[0], args.slice(1), {
    cwd: ROOT,
    env,
    windowsHide: true,
    stdio: ["pipe", "pipe", "pipe"],
  });
  const out = [],
    err = [];
  p.stdout.on("data", (b) => out.push(b));
  p.stderr.on("data", (b) => err.push(b));
  if (input) p.stdin.end(JSON.stringify(input));
  else p.stdin.end();
  const code = await new Promise((yes, no) => {
    p.once("error", no);
    p.once("close", yes);
  });
  writeFileSync(
    resolve(run_root, name + ".private.log"),
    Buffer.concat([...out, ...err]),
  );
  if (code !== 0) throw Error("Preparation step failed: " + name);
  return Buffer.concat(out).toString("utf8");
}
try {
  last = attempt10Budget("attempt10-initial");
  const sourceMap = {},
    sourcePaths = {};
  const admit = (unit, path) => {
    sourcePaths[unit] = resolve(ROOT, path);
    sourceMap[unit] = createHash("sha256")
      .update(readFileSync(sourcePaths[unit]))
      .digest("hex");
  };
  for (const unit of ["provider:create", "provider:finalize"])
    admit(unit, "scripts/lib/B4Attempt10Fixtures.php");
  admit("repository:install", "scripts/lib/B4MigrationPreparation.php");
  for (const dir of [
    "backend/database/migrations",
    "backend/database/sandbox/network",
    "backend/database/sandbox/identity",
    "backend/database/sandbox/commercial",
  ])
    for (const f of readdirSync(resolve(ROOT, dir)).filter((f) =>
      f.endsWith(".php"),
    ))
      admit("migration:" + f.slice(0, -4), dir + "/" + f);
  const control = initializeDdlControl({ ...c, sha }, sourceMap, sourcePaths);
  ddl = new DdlCoordinator({ ...c, sha }, control, {
    checkContext: () => {
      attempt10Context();
      if (existsSync(c.stop_file)) throw Error("Attempt10 stopped");
    },
    measure: (forecast) =>
      (last = attempt10Budget("attempt10-monitor", forecast)),
    onStop: stopPreparation,
  }).start();
  for (const slot of ["local", "cloud"]) {
    await command("prepare-" + slot, [
      "C:/xampp/php/php.exe",
      "-d",
      "extension=sodium",
      "scripts/b4-attempt10-prepare.php",
      slot,
    ]);
    ddl.requireHealthyIdle();
    const descriptorFiles = readdirSync(resolve(run_root, "ddl/channels"));
    const workerIds = descriptorFiles.filter((id) => {
      const cfg = JSON.parse(
        Buffer.from(
          JSON.parse(
            readFileSync(
              resolve(run_root, "ddl/channels", id, "descriptor.private.json"),
            ),
          ).payload,
          "base64",
        ),
      );
      return cfg.slot === slot && cfg.kind === "migrator";
    });
    const checkpoints = readFileSync(
      resolve(run_root, "ddl/checkpoints.jsonl"),
      "utf8",
    )
      .trim()
      .split("\n")
      .map(JSON.parse)
      .filter((x) => workerIds.includes(x.worker_id) && x.approved);
    if (
      workerIds.length !== 1 ||
      checkpoints.filter((x) => x.unit === "repository:install").length !== 1 ||
      checkpoints.filter((x) => x.unit.startsWith("migration:")).length !== 125
    )
      throw Error(
        "Repository and125 migration checkpoints required before next fixture",
      );
    await command("verify-" + slot, [
      "C:/xampp/php/php.exe",
      "scripts/b4-attempt10-prepare.php",
      "verify-" + slot,
    ]);
    const s = JSON.parse(
        readFileSync(resolve(run_root, "slot-" + slot + ".private.json")),
      ),
      m = JSON.parse(readFileSync(s.manifest));
    checkSlotInstallerInput(
      slot,
      {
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
          ...sql,
          database: s.database,
          host: "127.0.0.1",
          recovery: Number(sql.recovery),
        },
        environment: s.environment,
      },
      m,
      randomUUID(),
      sid,
    );
    writeFileSync(
      resolve(run_root, "slot-" + slot + "-prerequisites.json"),
      JSON.stringify({
        repository_checkpoints: 1,
        migration_checkpoints: 125,
        dml_verified: true,
        installer_contract:
          slot === "local" ? "verified" : "not_applicable_cloud",
      }),
    );
  }
  ddl.close();
  ddl = null;
  watch();
  await command("verify-fixtures", [
    "C:/xampp/php/php.exe",
    "scripts/b4-attempt10-prepare.php",
    "verify",
  ]);
  await command("prepare-owner", [
    "C:/xampp/php/php.exe",
    "-d",
    "extension=sodium",
    "scripts/b4-attempt10-prepare.php",
    "owner",
  ]);
  const input = JSON.parse(
    readFileSync(resolve(run_root, "local-install.private.json"), "utf8"),
  );
  const nics = JSON.parse(
    execFileSync(
      process.execPath,
      ["local-server/network.mjs", "--interfaces"],
      { cwd: ROOT, env, encoding: "utf8", windowsHide: true },
    ),
  );
  const loop = nics.find((n) => n.internal);
  if (!loop) throw Error("Loopback interface required");
  input.network.interfaces = [loop.name];
  writeFileSync(
    resolve(run_root, "local-install.private.json"),
    JSON.stringify(input),
  );
  // The installer pauses copying and invokes the same complete monitor every64
  // files. Avoid an independent traversal racing that continuous producer.
  clearInterval(timer);
  timer = null;
  const pack = JSON.parse(
    await command("package", [
      process.execPath,
      "local-server/install.mjs",
      resolve(run_root, "local-install.private.json"),
    ]),
  );
  last = attempt10Budget("attempt10-monitor");
  watch();
  const profileFile = resolve(pack.installation, "profile.private.json"),
    profile = JSON.parse(readFileSync(profileFile, "utf8"));
  writeFileSync(
    resolve(run_root, "package-ready.private.json"),
    JSON.stringify({
      installation: pack.installation,
      database: profile.sql.database,
      profile_sha256: createHash("sha256")
        .update(readFileSync(profileFile))
        .digest("hex"),
    }),
  );
  const tls = loadTLS(pack.installation);
  writeFileSync(
    resolve(run_root, "cloud-http.private.json"),
    JSON.stringify({
      tls: { key: tls.key.toString(), cert: tls.cert.toString() },
    }),
  );
  writeFileSync(
    resolve(run_root, "transport.json"),
    JSON.stringify({ ca: resolve(pack.installation, "tls/ca.pem") }),
  );
  await command("firefox-ca", [
    process.execPath,
    "local-server/lab-tls-check.mjs",
    run_root,
  ]);
  await command("firefox-ca-cloud", [
    process.execPath,
    "local-server/lab-tls-check.mjs",
    run_root,
    "--cloud-profile",
  ]);
  // Filter results are reused only through the existing strict hash verifier.
  const php = `require $argv[1].'/backend/vendor/autoload.php'; Tests\\Support\\B4FilterEvidence::verify($argv[1],json_decode(file_get_contents($argv[1].'/.runtime/b4-final-20261226/derived-filter-evidence-attempt6.json'),true,32,JSON_THROW_ON_ERROR));echo 'verified';`;
  execFileSync("C:/xampp/php/php.exe", ["-r", php, ROOT], {
    cwd: ROOT,
    env,
    encoding: "utf8",
    windowsHide: true,
    timeout: 20000,
  });
  const sources = [
    "scripts/b4-final-stabilize.mjs",
    "scripts/b4-attempt10-runner.mjs",
    "scripts/b4-attempt10-prepare.mjs",
    "scripts/lib/b4-supervision.mjs",
    "scripts/lib/B4Supervision.php",
    "scripts/lib/b4-attempt10.mjs",
    "scripts/lib/B4Attempt10.php",
    "scripts/lib/B4Attempt10Fixtures.php",
    "scripts/lib/B4DdlClient.php",
    "scripts/lib/B4MigrationPreparation.php",
    "scripts/lib/b4-preparation-contracts.mjs",
    "scripts/lib/b4-ddl-coordinator.mjs",
    "scripts/lib/b4-stabilization-budget.mjs",
    "scripts/lib/b4-storage-measurement.mjs",
    "scripts/evaluate-sql.php",
    "backend/tests/Feature/LocalCommercialRuntimeTest.php",
    "backend/tests/Feature/CloudCommercialExchangeTest.php",
    "local-server/lab-local-browser.mjs",
    "local-server/lab-browser.mjs",
    "local-server/lab-financial.php",
    "local-server/lab-financial.mjs",
    "local-server/lab-cloud-http.php",
    "local-server/lab-cloud-server.mjs",
  ];
  const ready = {
    ...pointer,
    ready: true,
    attempt: 10,
    prepared_fixture_count: 2,
    package_ready: true,
    firefox_ca_verified: true,
    filters_reused: true,
    source_sha256: Object.fromEntries(
      sources.map((p) => [
        p,
        createHash("sha256")
          .update(readFileSync(resolve(ROOT, p)))
          .digest("hex"),
      ]),
    ),
  };
  last = attempt10Budget("attempt10-monitor");
  writeFileSync(prepared, JSON.stringify(ready, null, 2), { flag: "wx" });
  console.log(
    JSON.stringify({
      prepared: true,
      id,
      run_root,
      integral_marker_consumed: false,
      budget: last,
    }),
  );
} catch (e) {
  primary ??= e;
  writeFileSync(
    resolve(run_root, "preparation-failure.json"),
    JSON.stringify({ error_class: e.name, message: e.message }),
  );
  await command("revoke", [
    "C:/xampp/php/php.exe",
    "scripts/b4-attempt10-prepare.php",
    "revoke",
  ]).catch(() => {});
  if (!existsSync(c.stop_file))
    writeFileSync(
      c.stop_file,
      JSON.stringify({ id, attempt: 10, reason: "preparation_failed" }),
    );
  console.log(JSON.stringify({ prepared: false, id, error: e.message }));
  process.exitCode = 1;
} finally {
  ddl?.close();
  clearInterval(timer);
}
