import {
  readFileSync,
  writeFileSync,
  mkdirSync,
  existsSync,
  statfsSync,
  readdirSync,
  appendFileSync,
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
  issueDdlChannel,
} from "./lib/b4-ddl-coordinator.mjs";
import {
  runPreparationFlow,
  preferredPreparationError,
} from "./lib/b4-preparation-flow.mjs";
import { loadTLS } from "../local-server/tls.mjs";
import {
  SafePointSupervisor,
  safePointDescriptor,
} from "./lib/b4-safe-point-supervisor.mjs";
import { SafePointDdlCoordinator } from "./lib/b4-safe-point-ddl.mjs";
import {
  ContinuityLease,
  createContinuityKey,
} from "./lib/b4-continuity-lease.mjs";

const ROOT = resolve(import.meta.dirname, ".."),
  BASE = resolve(ROOT, ".runtime/b4-final-20261226"),
  SUP = resolve(BASE, "supervision"),
  prepared = resolve(BASE, "attempt10-prepared-2c8.json");
if (
  !["--check", "--prepare"].includes(process.argv[2]) ||
  process.argv.length !== 3
)
  throw Error("Use --check or --prepare");
if (
  existsSync(prepared) ||
  existsSync(resolve(BASE, "attempt10-preparation-2c8-consumed.json"))
)
  throw Error("Attempt10 preparation already registered");
const fs = statfsSync(ROOT),
  free = fs.bavail * fs.bsize;
const monitor = JSON.parse(
  readFileSync(resolve(BASE, "monitor-approved-2c8.json")),
);
if (
  !monitor.passed ||
  monitor.authorization !== "2c8c6a75" ||
  monitor.history !== 2546208768 ||
  monitor.forecast > 335544320
)
  throw Error("Complete monitor prerequisites required");
for (const [path, digest] of Object.entries(monitor.source_sha256))
  if (
    createHash("sha256")
      .update(readFileSync(resolve(ROOT, path)))
      .digest("hex") !== digest
  )
    throw Error("Monitor prerequisite source changed");
if (
  free < 9 * 1024 ** 3 ||
  free - 335544320 < 8 * 1024 ** 3 ||
  2546208768 + 335544320 > 3221225472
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
  readFileSync(resolve(BASE, "flow-approved-2c8.json"), "utf8"),
);
if (
  !coordination.passed ||
  coordination.sql_fixtures !== 0 ||
  coordination.scenarios < 12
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
      forecast: 335544320,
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
  authorization: "2c8c6a75-integral10",
  historical_floor: 2546208768,
  coordination_version: 5,
  continuity_required: true,
  continuity_key_sha256: createContinuityKey(run_root),
  storage_policy_version: 2,
  owned_inventory_complete: true,
  maximum_additional: 335544320,
  cumulative_maximum: 3221225472,
  anchor_free: free,
  run_root,
  stop_file: resolve(SUP, `attempt10-${id}.stop.json`),
};
const descriptorFile = resolve(run_root, "inventory-descriptor.json");
const descriptor = safePointDescriptor(ROOT, c, monitor.artifact_roots);
writeFileSync(descriptorFile, JSON.stringify(descriptor), { flag: "wx" });
c.inventory_descriptor_sha256 = createHash("sha256")
  .update(readFileSync(descriptorFile))
  .digest("hex");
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
  resolve(BASE, "attempt10-preparation-2c8-consumed.json"),
  JSON.stringify(pointer),
  { flag: "wx" },
);
let timer = null,
  last = null,
  primary = null;
let ddl = null;
let inventory = null;
let continuity = null;
let packageBeforeOwned = null;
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
  let stoppedAt = null;
  // Preserve the original read-only filter check's 20-second bound while
  // yielding the event loop to continuity supervision.
  const deadline =
    name === "filters" ? setTimeout(() => p.kill(), 20000) : null;
  const drain = setInterval(() => {
    if (primary) {
      stoppedAt ??= performance.now();
      if (performance.now() - stoppedAt > 25000 && p.exitCode === null)
        p.kill();
    }
  }, 100);
  let code;
  try {
    code = await new Promise((yes, no) => {
      p.once("error", no);
      p.once("close", yes);
    });
  } finally {
    clearInterval(drain);
    clearTimeout(deadline);
  }
  writeFileSync(
    resolve(run_root, name + ".private.log"),
    Buffer.concat([...out, ...err]),
  );
  if (code !== 0)
    throw preferredPreparationError(
      primary,
      Error("Preparation step failed: " + name),
    );
  return Buffer.concat(out).toString("utf8");
}
try {
  continuity = new ContinuityLease({ ...c, file, sha }, "prepare", {
    fail: stopPreparation,
    requireAC: true,
  });
  await continuity.start();
  inventory = new SafePointSupervisor(
    { ...c, sha },
    {
      root: ROOT,
      checkContext: () => attempt10Context(),
      fail: stopPreparation,
      descriptor: descriptorFile,
      descriptorSha: c.inventory_descriptor_sha256,
    },
  );
  inventory.start();
  await inventory.baseline();
  last = attempt10Budget("attempt10-initial");
  // Full run forecast: 48 MiB SQL, 72 MiB package, 36 MiB browser/logs,
  // 10 MiB code/checkpoints plus the existing 20 MiB reservation.
  attempt10Budget("complete-run-forecast", 166 * 1024 ** 2);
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
  admit("package:batch", "local-server/package-copy.mjs");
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
  ddl = await new SafePointDdlCoordinator({ ...c, sha }, control, {
    checkContext: () => {
      attempt10Context();
      if (existsSync(c.stop_file)) throw Error("Attempt10 stopped");
    },
    measure: (forecast) =>
      (last = attempt10Budget("attempt10-monitor", forecast)),
    onStop: stopPreparation,
    inventory,
  }).start();
  const phpStep = (name, action, sodium = false) =>
    command(name, [
      "C:/xampp/php/php.exe",
      ...(sodium ? ["-d", "extension=sodium"] : []),
      "scripts/b4-attempt10-prepare.php",
      action,
    ]);
  const slotData = (slot) => {
    const s = JSON.parse(
        readFileSync(resolve(run_root, "slot-" + slot + ".private.json")),
      ),
      manifest = JSON.parse(readFileSync(s.manifest));
    return {
      input: {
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
      manifest,
      installation: randomUUID(),
      ownerSid: sid,
    };
  };
  await runPreparationFlow(
    {
      executionKind: "real",
      guard: async () => {
        if (primary) throw primary;
        attempt10Context();
        if (existsSync(c.stop_file)) throw Error("Attempt10 stopped");
        await inventory.refresh(Date.now());
        attempt10Budget("preparation-admission");
      },
      begin: async () => {},
      prepareSlot: (slot) => phpStep("prepare-" + slot, slot, true),
      checkpoints: async (slot) => {
        await ddl.requireHealthyIdle();
        const workers = readdirSync(resolve(run_root, "ddl/channels"))
          .map((id) =>
            JSON.parse(
              Buffer.from(
                JSON.parse(
                  readFileSync(
                    resolve(
                      run_root,
                      "ddl/channels",
                      id,
                      "descriptor.private.json",
                    ),
                  ),
                ).payload,
                "base64",
              ),
            ),
          )
          .filter((x) => x.slot === slot)
          .map((x) => ({ id: x.id, kind: x.kind }));
        const checkpoints = readFileSync(
          resolve(run_root, "ddl/checkpoints.jsonl"),
          "utf8",
        )
          .trim()
          .split("\n")
          .map(JSON.parse);
        return { workers, checkpoints };
      },
      verifySlot: (slot) => phpStep("verify-" + slot, "verify-" + slot),
      slotInput: (slot) => slotData(slot),
      recordSlot: (slot, proof) =>
        writeFileSync(
          resolve(run_root, "slot-" + slot + "-prerequisites.json"),
          JSON.stringify(proof),
        ),
      endDdl: async () => {
        await ddl.requireHealthyIdle();
        watch();
      },
      verifyFixtures: () => phpStep("verify-fixtures", "verify"),
      prepareOwner: () => phpStep("prepare-owner", "owner", true),
      installInput: () =>
        JSON.parse(
          readFileSync(resolve(run_root, "local-install.private.json")),
        ),
      interfaces: async () =>
        JSON.parse(
          await command("interfaces", [
            process.execPath,
            "local-server/network.mjs",
            "--interfaces",
          ]),
        ),
      localLease: () => slotData("local"),
      persistInput: (input) =>
        writeFileSync(
          resolve(run_root, "local-install.private.json"),
          JSON.stringify(input),
        ),
      pauseCopyWatch: async () => {
        const before = await inventory.refresh(Date.now());
        attempt10Budget("package-reservation", 72 * 1024 ** 2);
        packageBeforeOwned = before.owned;

        inventory.telemetry.record("operation_reserved", {
          kind: "package",
          reservation_bytes: 72 * 1024 ** 2,
        });
        clearInterval(timer);
        timer = null;
      },
      package: async () => {
        const {cfg}=issueDdlChannel({...c,sha},control,{
          kind:"package",slot:"package",binary:process.execPath,
          units:{"package:batch":sourceMap["package:batch"]},
        });
        env.NEXORA_B4_COPY_CHANNEL=cfg.id;
        try {
          const result=JSON.parse(await command("package",[
            process.execPath,"local-server/install.mjs",
            resolve(run_root,"local-install.private.json"),
          ]));
          await ddl.requireHealthyIdle();
          return result;
        } finally { delete env.NEXORA_B4_COPY_CHANNEL; }
      },
      resumeCopyWatch: async () => {
        inventory.reserved = false;
        const after = await inventory.refresh(Date.now());
        if (
          packageBeforeOwned === null ||
          after.owned - packageBeforeOwned > 72 * 1024 ** 2
        )
          throw Object.assign(Error("Package reservation exceeded"), {
            code: "OWNED_LIMIT",
          });
        packageBeforeOwned = null;
        last = attempt10Budget("attempt10-monitor");
        watch();
      },
      profile: (pack) => {
        const f = resolve(pack.installation, "profile.private.json");
        return {
          profile: JSON.parse(readFileSync(f)),
          environment: JSON.parse(
            readFileSync(
              resolve(pack.installation, "environment.private.json"),
            ),
          ),
          profileSha: createHash("sha256")
            .update(readFileSync(f))
            .digest("hex"),
        };
      },
      recordPackage: (pack, profile, profileSha) =>
        writeFileSync(
          resolve(run_root, "package-ready.private.json"),
          JSON.stringify({
            installation: pack.installation,
            database: profile.sql.database,
            profile_sha256: profileSha,
          }),
        ),
      tls: (pack) => loadTLS(pack.installation),
      persistTls: (pack, tls) => {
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
      },
      firefox: async (profile) => {
        const before=await inventory.refresh(Date.now());
        attempt10Budget('firefox-reservation',48*1024**2);
        inventory.reserved=true;
        try{return JSON.parse(
          await command("firefox-ca-" + profile, [
            process.execPath,
            "local-server/lab-tls-check.mjs",
            run_root,
            ...(profile === "cloud" ? ["--cloud-profile"] : []),
          ]),
        );} finally {
          inventory.reserved=false;
          const after=await inventory.refresh(Date.now());
          if(after.owned-before.owned>48*1024**2)throw Object.assign(Error('Firefox reservation exceeded'),{code:'OWNED_LIMIT'});
        }
      },
      filters: async () => {
        const php = `require $argv[1].'/backend/vendor/autoload.php'; Tests\\Support\\B4FilterEvidence::verify($argv[1],json_decode(file_get_contents($argv[1].'/.runtime/b4-final-20261226/derived-filter-evidence-attempt6.json'),true,32,JSON_THROW_ON_ERROR));echo 'verified';`;
        await command("filters", ["C:/xampp/php/php.exe", "-r", php, ROOT]);
      },
      seal: async (receipt) => {
        const sources = [
          "scripts/b4-final-stabilize.mjs",
          "scripts/b4-attempt10-runner.mjs",
          "scripts/b4-attempt10-prepare.mjs",
          "local-server/package-copy.mjs",
          "scripts/lib/b4-supervision.mjs",
          "scripts/lib/B4Supervision.php",
          "scripts/lib/b4-attempt10.mjs",
          "scripts/lib/B4Attempt10.php",
          "scripts/lib/B4Attempt10Fixtures.php",
          "scripts/lib/B4DdlClient.php",
          "scripts/lib/B4MigrationPreparation.php",
          "scripts/lib/b4-preparation-contracts.mjs",
          "scripts/lib/b4-preparation-flow.mjs",
          "scripts/lib/b4-ddl-coordinator.mjs",
          "scripts/lib/b4-stabilization-budget.mjs",
          "scripts/lib/b4-storage-measurement.mjs",
          "scripts/lib/b4-safe-point-inventory.mjs",
          "scripts/lib/b4-safe-point-supervisor.mjs",
          "scripts/lib/b4-safe-point-ddl.mjs",
          "scripts/lib/B4OwnedStoragePolicy.php",
          "scripts/lib/b4-continuity-lease.mjs",
          "scripts/b4-continuity-lease.ps1",
          "scripts/b4-continuity-launch.ps1",
          "scripts/lib/B4ContinuityLease.php",
          "scripts/lib/b4-supervisor-telemetry.mjs",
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
          ...receipt,
          inventory_resume_sha256: await inventory.save(),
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
      },
      revoke: () => phpStep("revoke", "revoke"),
      secondary: (component, error) =>
        appendFileSync(
          resolve(run_root, "preparation-secondary.jsonl"),
          JSON.stringify({ component, error_class: error.name }) + "\n",
        ),
      close: async () => {
        ddl?.close();
        ddl = null;
        clearInterval(timer);
        timer = null;
        await inventory?.drain();
        await continuity?.close();
      },
    },
    "real",
  );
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

  if (!existsSync(c.stop_file))
    writeFileSync(
      c.stop_file,
      JSON.stringify({ id, attempt: 10, reason: "preparation_failed" }),
    );
  console.log(JSON.stringify({ prepared: false, id, error: e.message }));
  process.exitCode = 1;
} finally {
  try {
    await inventory?.drain();
  } catch {}
  try {
    await continuity?.close();
  } catch (e) {
    if (!primary) throw e;
  }
  ddl?.close();
  clearInterval(timer);
}
