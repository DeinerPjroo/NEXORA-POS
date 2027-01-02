import {infrastructurePolicySha} from './lib/b4-infrastructure-time.mjs';
import {admitInfrastructureTime} from './lib/b4-continuity-lease.mjs';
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

import {TaskBudget} from './lib/b4-task-budget.mjs';
import {requirePowerOnline} from './lib/b4-power-preflight.mjs';
import {codeReuseApproval} from '../local-server/activate-code.mjs';
import {registerNewPrivateDirectory,markNewDirectoryCreated,verifyNewPrivateDirectory} from '../local-server/new-private-directory.mjs';
const temporal=['--check-final-acceptance-d203cdd','--prepare-final-acceptance-d203cdd'].includes(process.argv[2]);
const current=temporal||['--check-final-f74bee37','--prepare-final-f74bee37'].includes(process.argv[2]);
const fresh=current||['--check-final-83547469','--prepare-final-83547469'].includes(process.argv[2]);
const final=fresh||['--check-acl-final','--prepare-acl-final'].includes(process.argv[2]);
const suffix=temporal?'acceptance-d203cdd':current?'f74bee37':fresh?'83547469':final?'acl-final':'2c8';
const lease=temporal?'integration-acceptance-d203cdd':current?'integration-f74bee37':fresh?'integration-83547469':'integration-final';
const HISTORY=temporal?6016172032:current?4504125440:fresh?3604447232:final?3179102208:2546208768, CAP=temporal?461373440:current?461373440:fresh?419430400:final?262144000:335544320, GLOBAL=temporal?6494322688:current?5368709120:fresh?4026531840:final?3758096384:3221225472;
const ROOT = resolve(import.meta.dirname, ".."),
  BASE = resolve(ROOT, ".runtime/b4-final-20261226"),
  SUP = resolve(BASE, "supervision"),
  prepared = resolve(BASE, "attempt10-prepared-"+suffix+".json");
if (
  !["--check", "--prepare","--check-acl-final","--prepare-acl-final","--check-final-83547469","--prepare-final-83547469","--check-final-f74bee37","--prepare-final-f74bee37","--check-final-acceptance-d203cdd","--prepare-final-acceptance-d203cdd"].includes(process.argv[2]) ||
  process.argv.length !== 3
)
  throw Error("Use --check or --prepare");
if (
  existsSync(prepared) ||
  existsSync(resolve(BASE, "attempt10-preparation-"+suffix+"-consumed.json"))
)
  throw Error("Attempt10 preparation already registered");
const fs = statfsSync(ROOT),
  free = fs.bavail * fs.bsize;
const monitor = JSON.parse(
  readFileSync(resolve(BASE, "monitor-approved-2c8.json")),
);
let task=null,ledger=null;
let freshProof=null;
if(final){
 requirePowerOnline();codeReuseApproval();task=JSON.parse(readFileSync(resolve(BASE,temporal?'acceptance-d203cdd-budget.private.json':current?'final-integration-budget-f74bee37.private.json':fresh?'final-integration-budget-83547469.private.json':'f4-budget.private.json')));ledger=new TaskBudget(task.root,task.header_sha256);ledger.admit(lease,ledger.read().leases[lease].observed,CAP-ledger.read().leases[lease].observed);
 if(fresh){
  const proof=JSON.parse(readFileSync(resolve(task.root,temporal?'prerequisites-acceptance-d203cdd.json':current?'prerequisites-f74bee37.json':'prerequisites-83547469-revision2.json')));
  freshProof=proof;
  if(!proof.passed||proof.authorization!==(temporal?'acceptance-d203cdd':current?'f74bee37':'83547469')||proof.new_profile_cases<10||proof.sql_fixtures!==0||proof.cap!==CAP||proof.floor!==HISTORY||proof.global!==GLOBAL||proof.artifact_sha!==codeReuseApproval().artifact)throw Error('Fresh authorized prerequisites missing');
  for(const [path,hash]of Object.entries(proof.source_sha256))if(createHash('sha256').update(readFileSync(resolve(ROOT,path))).digest('hex')!==hash)throw Error('Fresh source prerequisite changed: '+path);
 }else{
 const ddlProof=JSON.parse(readFileSync(resolve(task.root,'ddl-authorization-prerequisites-275db048.json')));
 if(!ddlProof.passed||ddlProof.cases!==6||ddlProof.source_sha256!==createHash('sha256').update(readFileSync(resolve(ROOT,'scripts/lib/B4DdlClient.php'))).digest('hex'))throw Error('DDL authorization prerequisites missing');
 const proof=JSON.parse(readFileSync(resolve(task.root,'code-state-prerequisites-275db048.json')));
 if(!proof.passed||proof.sql_connections!==0||proof.php_accounting_cases!==9||proof.path_cases!==3)throw Error('Code/state prerequisites missing');
 for(const [path,hash]of Object.entries(proof.source_sha256))if(createHash('sha256').update(readFileSync(resolve(ROOT,path))).digest('hex')!==hash)throw Error('Code/state prerequisite changed: '+path);
 }
}else if (
  !monitor.passed ||
  monitor.authorization !== "2c8c6a75" ||
  monitor.history !== 2546208768 ||
  monitor.forecast > 335544320
)
  throw Error("Complete monitor prerequisites required");
for (const [path, digest] of Object.entries(final?{}:monitor.source_sha256))
  if (
    createHash("sha256")
      .update(readFileSync(resolve(ROOT, path)))
      .digest("hex") !== digest
  )
    throw Error("Monitor prerequisite source changed");
if (
  free < 9 * 1024 ** 3 ||
  free - CAP < 8 * 1024 ** 3 ||
  HISTORY + CAP > GLOBAL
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
let sql = final?null:JSON.parse(
  execFileSync(
    "C:/xampp/php/php.exe",
    ["scripts/evaluation-database.php", "status"],
    { cwd: ROOT, encoding: "utf8", windowsHide: true, timeout: 20000 },
  ),
);
if (!final && (
  sql.port !== 3322 ||
  sql.version !== "11.4.14-MariaDB" ||
  Number(sql.recovery) !== 0
))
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
for (const [path, sha] of Object.entries(coordination.source_sha256).filter(([path])=>!final||['scripts/lib/b4-preparation-flow.mjs','scripts/lib/b4-preparation-contracts.mjs','scripts/lib/B4Attempt10Fixtures.php','scripts/lib/B4MigrationPreparation.php','scripts/evaluate-sql.php','local-server/contract.mjs','local-server/lab-tls-check.mjs'].includes(path)))
  if (
    createHash("sha256")
      .update(readFileSync(resolve(ROOT, path)))
      .digest("hex") !== (temporal && path==='scripts/lib/B4Attempt10Fixtures.php' ? freshProof.source_sha256[path] : sha)
  )
    throw Error("Contract evidence source changed");
if (["--check","--check-acl-final","--check-final-83547469","--check-final-f74bee37","--check-final-acceptance-d203cdd"].includes(process.argv[2])) {
  console.log(
    JSON.stringify({
      passed: true,
      sql_port: 3322,
      free,
      forecast: CAP,
      new_fixtures: 0,
      integral_marker_consumed: false,
    }),
  );
  process.exit(0);
}
const id = randomUUID(),
  run_root = resolve(ROOT, `.runtime/b4-attempt10-${id}`);
const aclPlan=current?registerNewPrivateDirectory('context',id,run_root,{id,approval:temporal?'acceptance-d203cdd':'f74bee37',task_budget_root:task.root,task_budget_sha256:task.header_sha256,task_budget_lease:lease}):null;
mkdirSync(run_root);
if(aclPlan)markNewDirectoryCreated(aclPlan);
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
if(aclPlan)verifyNewPrivateDirectory(aclPlan);
const c = {
  version: 1,
  id,
  attempt: 10,
  kind: "integrated",
  authorization: temporal?'acceptance-d203cdd-integral10':current?'f74bee37-integral10':fresh?'83547469-integral10':final?'275db048-integral10':'2c8c6a75-integral10',
  ...(final?{approval:temporal?'acceptance-d203cdd':current?'f74bee37':fresh?'83547469':'275db048',task_budget_root:task.root,task_budget_sha256:task.header_sha256,task_budget_lease:lease}:{}),
  historical_floor: HISTORY,
  coordination_version: temporal?13:current?11:fresh?10:final?9:5,
  ...(temporal?{infrastructure_time_sha256:infrastructurePolicySha}:{}),
  continuity_required: true,
  continuity_key_sha256: createContinuityKey(run_root),
  storage_policy_version: 2,
  owned_inventory_complete: true,
  maximum_additional: CAP,
  cumulative_maximum: GLOBAL,
  anchor_free: free,
  run_root,
  stop_file: resolve(SUP, `attempt10-${id}.stop.json`),
};
const descriptorFile = resolve(run_root, "inventory-descriptor.json");
const descriptor = safePointDescriptor(ROOT, c, monitor.artifact_roots);
if(final){descriptor.baseline_groups.push({name:'task-ledger',roots:[task.root]});descriptor.continuity_phases=['prepare','integral'];}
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
  resolve(BASE, "attempt10-preparation-"+suffix+"-consumed.json"),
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
  const componentStarted=performance.now();
  const limit=temporal?(name.startsWith('prepare-')&&['prepare-local','prepare-cloud'].includes(name)?555000:name==='package'?180000:name.startsWith('firefox-ca-')?180000:name==='prepare-owner'?40000:20000):null;
  if(temporal&&!primary)admitInfrastructureTime({...c,file,sha},limit+90000,name);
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
    temporal ? setTimeout(()=>stopPreparation(Object.assign(Error('Infrastructure component deadline: '+name),{code:'INFRA_TIME_EXPIRED'})),limit) : name === "filters" ? setTimeout(() => p.kill(), 20000) : null;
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
  if(temporal)appendFileSync(resolve(run_root,'component-timing.jsonl'),JSON.stringify({name,duration_ms:performance.now()-componentStarted,code})+'\n');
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
  attempt10Budget("complete-run-forecast", (fresh?353:166) * 1024 ** 2);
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
      guard: async (name) => {
        if (primary) throw primary;
        attempt10Context();
        if (existsSync(c.stop_file)) throw Error("Attempt10 stopped");
        await inventory.refresh(Date.now());
        attempt10Budget("preparation-admission");
        if(temporal){
          const minimum={begin:1770000,'prepare-local':1740000,'prepare-cloud':1185000,package:660000,'firefox-local':480000,'firefox-cloud':300000,filters:120000,seal:90000}[name]??90000;
          const proof=admitInfrastructureTime({...c,file,sha},minimum,name);
          appendFileSync(resolve(run_root,'time-admissions.jsonl'),JSON.stringify(proof)+'\n');
        }
      },
      begin: async () => {
        if(final){
          await command('php-budget-admission',['C:/xampp/php/php.exe','-r',"require getcwd().'/scripts/lib/B4Attempt10.php';B4Attempt10::assertStorage();echo 'admitted';"]);
          sql=JSON.parse(await command('sql-identity',['C:/xampp/php/php.exe','scripts/evaluation-database.php','status']));
          if(sql.port!==3322||sql.version!=='11.4.14-MariaDB'||Number(sql.recovery)!==0)throw Error('Unexpected3322 identity');
        }
      },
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
        attempt10Budget("package-reservation", (final?8:72) * 1024 ** 2);
        packageBeforeOwned = before.owned;

        inventory.telemetry.record("operation_reserved", {
          kind: "package",
          reservation_bytes: (final?8:72) * 1024 ** 2,
        });
        clearInterval(timer);
        timer = null;
      },
      package: async () => {
        if(final)return JSON.parse(await command('package',[process.execPath,'local-server/install.mjs',resolve(run_root,'local-install.private.json')]));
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
        const after = await inventory.refresh(Date.now());
        if (
          packageBeforeOwned === null ||
          after.owned - packageBeforeOwned > (final?8:72) * 1024 ** 2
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
        return inventory.withCapacityReservation({
          name:'firefox-'+profile,bytes:48*1024**2,
          admit:()=>attempt10Budget('firefox-reservation',48*1024**2),
        },async()=>JSON.parse(
          await command("firefox-ca-" + profile, [
            process.execPath,
            "local-server/lab-tls-check.mjs",
            run_root,
            ...(profile === "cloud" ? ["--cloud-profile"] : []),
          ]),
        ));
      },
      filters: async () => {
        const php = `require $argv[1].'/backend/vendor/autoload.php'; Tests\\Support\\B4FilterEvidence::verify($argv[1],json_decode(file_get_contents($argv[1].'/.runtime/b4-final-20261226/derived-filter-evidence-attempt6.json'),true,32,JSON_THROW_ON_ERROR));echo 'verified';`;
        await command("filters", ["C:/xampp/php/php.exe", "-r", php, ROOT]);
      },
      seal: async (receipt) => {
        const sources = [
          "local-server/new-private-directory.mjs",
          "local-server/application.php","local-server/code-artifact.mjs","local-server/activate-code.mjs","local-server/install.mjs","local-server/supervisor.mjs","local-server/identity-entry.php","local-server/lab-http.php","scripts/lib/b4-task-budget.mjs","scripts/lib/B4TaskBudget.php",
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
          "scripts/lib/b4-infrastructure-time.json",
          "scripts/lib/b4-infrastructure-time.mjs",
          "scripts/lib/B4InfrastructureTime.php",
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
      revoke: () => final&&!['local','cloud'].some(slot=>existsSync(resolve(run_root,'slot-'+slot+'.private.json')))?Promise.resolve():phpStep("revoke", "revoke"),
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
        try{await inventory?.drain();}finally{await continuity?.close();}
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
  if(final&&primary)ledger.retain(lease);
}
