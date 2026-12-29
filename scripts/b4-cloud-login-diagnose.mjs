import {
  readFileSync,
  writeFileSync,
  mkdirSync,
  existsSync,
  statfsSync,
  appendFileSync,
} from "node:fs";
import { resolve } from "node:path";
import { randomUUID, randomBytes, createHash } from "node:crypto";
import { execFileSync, spawn } from "node:child_process";
import { createServer } from "node:net";
import { provisionTLS } from "../local-server/tls.mjs";
import { loginBudget } from "./lib/b4-login-supervision.mjs";
import { recordFirstStorageFault } from "./lib/b4-storage-measurement.mjs";

const root = resolve(import.meta.dirname, ".."),
  base = resolve(root, ".runtime/b4-final-20261226/supervision");
if (
  process.argv.length !== 3 ||
  !["--check", "--run"].includes(process.argv[2])
)
  throw Error("Use --check or the single authorized --run");
const fs = statfsSync(root),
  free = fs.bavail * fs.bsize;
if (
  free < 9 * 1024 ** 3 ||
  free - 100663296 < 8 * 1024 ** 3 ||
  1890545664 + 100663296 > 2684354560
)
  throw Error("Diagnostic forecast exceeds storage limits");
const prerequisites = JSON.parse(
  readFileSync(
    resolve(base, "monitor-third-ff02c04-prerequisites.json"),
    "utf8",
  ),
);
if (
  !prerequisites.passed ||
  prerequisites.native_monitor_cases !== 8 ||
  prerequisites.context_cases !== 3 ||
  prerequisites.historical_floor !== 1890545664 ||
  prerequisites.maximum_additional !== 100663296 ||
  prerequisites.cumulative_maximum !== 2684354560
)
  throw Error("Unapproved96MiB diagnostic prerequisites");
for (const [path, sha] of Object.entries(prerequisites.source_sha256))
  if (
    createHash("sha256")
      .update(readFileSync(resolve(root, path)))
      .digest("hex") !== sha
  )
    throw Error("Changed diagnostic prerequisite source");
const transportTemplate = JSON.parse(
  readFileSync(
    resolve(root, ".runtime/b4-exchange-083de2d25cdbc93e/transport.json"),
    "utf8",
  ),
);
if (
  transportTemplate.php !==
    resolve(root, ".runtime/php-official-8.3.38/php.exe") ||
  typeof transportTemplate.ini !== "string" ||
  !existsSync(transportTemplate.php)
)
  throw Error("Unexpected native PHP transport");
const once = resolve(base, "cloud-login-third-ff02c04-consumed.json");
if (existsSync(once))
  throw Error("Authorized diagnostic consumed; no automatic real retry");
const available = createServer();
await new Promise((yes, no) => {
  available.once("error", no);
  available.listen(5470, "127.0.0.1", yes);
});
await new Promise((yes) => available.close(yes));
if (process.argv[2] === "--check") {
  console.log(
    JSON.stringify({
      prepared: true,
      sql_started: false,
      fixture_created: false,
      port5470_free: true,
      free,
      maximum_additional: 100663296,
      historical_floor: 1890545664,
      requires_operator_confirmed_safe_3322_identity: true,
    }),
  );
  process.exit(0);
}
// Operator must first obtain a successful identity from evaluation-database.ps1
// in an elevated terminal. This command never starts/stops a SQL engine.
const identity = execFileSync(
  "C:/xampp/php/php.exe",
  ["scripts/evaluation-database.php", "status"],
  { cwd: root, encoding: "utf8", windowsHide: true, timeout: 20000 },
);
const row = JSON.parse(identity);
if (
  Number(row.port) !== 3322 ||
  row.version !== "11.4.14-MariaDB" ||
  Number(row.recovery) !== 0
)
  throw Error("Unexpected authenticated SQL identity");
const id = randomUUID(),
  directory = resolve(root, `.runtime/b4-login-${id}`);
mkdirSync(directory, { recursive: false });
const sid = execFileSync(
  "C:/Windows/System32/whoami.exe",
  ["/user", "/fo", "csv", "/nh"],
  { encoding: "utf8", windowsHide: true },
).match(/S-1-5-[0-9-]+/)[0];
execFileSync(
  "C:/Windows/System32/icacls.exe",
  [
    directory,
    "/inheritance:r",
    "/grant:r",
    `*${sid}:(OI)(CI)F`,
    "*S-1-5-18:(OI)(CI)F",
  ],
  { stdio: "pipe", windowsHide: true },
);
const c = {
  version: 3,
  authorization: "cloud-login-third-ff02c04",
  cumulative_maximum: 2684354560,
  id,
  attempt: "cloud-login",
  purpose: "cloud-auth-only",
  maximum_bytes: 100663296,
  historical_floor: 1890545664,
  anchor_free: free,
  directory,
  stop_file: resolve(base, `cloud-login-${id}.stop.json`),
};
const file = resolve(base, `cloud-login-${id}.json`),
  bytes = JSON.stringify(c, null, 2);
writeFileSync(file, bytes, { flag: "wx" });
writeFileSync(
  once,
  JSON.stringify({
    id,
    directory,
    authorized_by: "user single third96MiB reproduction afterff02c04",
    at: new Date().toISOString(),
  }),
  { flag: "wx" },
);
const env = {
  ...process.env,
  NEXORA_B4_ATTEMPT: "cloud-login",
  NEXORA_B4_DIAGNOSTIC: "cloud-login",
  NEXORA_B4_INTEGRATED: "",
  NEXORA_B4_SUPERVISION_FILE: file,
  NEXORA_B4_SUPERVISION_ID: id,
  NEXORA_B4_SUPERVISION_SHA256: createHash("sha256")
    .update(bytes)
    .digest("hex"),
  NEXORA_OFFLINE_FINANCIAL_TEST: "",
  NEXORA_KEEP_TEST_RUN: "1",
  APP_KEY: "base64:" + randomBytes(32).toString("base64"),
  LOG_CHANNEL: "null",
};
let child,
  monitor,
  status = 1,
  highest = 0,
  failure = null;
let lastBudget = null;
function recordStorageFailure(error) {
  const detail = recordFirstStorageFault(
    resolve(directory, "storage-failure.json"),
    error,
    lastBudget,
  );
  failure ??= detail.reason;
  return detail;
}
try {
  const tls = await provisionTLS(directory, { installation: id }, [
    "127.0.0.1",
  ]);
  // Use the same native PHP/ini version already exercised by the Cloud transport.
  const old = transportTemplate;
  const ini = resolve(directory, "cloud.private.ini");
  writeFileSync(
    ini,
    old.ini.replace(
      /^error_log=.*$/m,
      `error_log="${directory.replaceAll("\\", "/")}/php-sanitized.private.log"`,
    ),
  );
  writeFileSync(
    resolve(directory, "transport.private.json"),
    JSON.stringify({
      php: old.php,
      ini,
      ca: resolve(directory, "tls/ca.pem"),
      tls: { key: tls.key.toString(), cert: tls.cert.toString() },
    }),
  );
  lastBudget = loginBudget(c, true);
  child = spawn(
    "C:/xampp/php/php.exe",
    [
      "-d",
      "extension=sodium",
      "scripts/evaluate-sql.php",
      "--filter=CloudCommercialExchangeTest",
      "--local-commercial",
    ],
    { cwd: root, env, windowsHide: true, stdio: ["ignore", "pipe", "pipe"] },
  );
  const output = [];
  child.stdout.on("data", (b) => output.push(b));
  child.stderr.on("data", (b) => output.push(b));
  monitor = setInterval(() => {
    try {
      const b = loginBudget(c);
      lastBudget = b;
      if (b.first_measurement_error) {
        const first = resolve(directory, "first-measurement-exception.json");
        if (!existsSync(first))
          writeFileSync(first, JSON.stringify(b.first_measurement_error), {
            flag: "wx",
          });
      }
      highest = Math.max(highest, b.conservative_additional);
      appendFileSync(
        resolve(directory, "storage-observations.jsonl"),
        JSON.stringify({ at: new Date().toISOString(), ...b }) + "\n",
      );
    } catch (error) {
      const detail = recordStorageFailure(error);
      if (!existsSync(c.stop_file))
        writeFileSync(
          c.stop_file,
          JSON.stringify({ id, reason: detail.reason }),
          { flag: "wx" },
        );
    }
  }, 500);
  status = await new Promise((yes, no) => {
    child.once("error", no);
    child.once("close", (code) => yes(code ?? 1));
  });
  // PHPUnit output is private; public report never includes command environments.
  writeFileSync(
    resolve(directory, "evaluation.private.log"),
    Buffer.concat(output),
  );
} catch (e) {
  failure = e.name ?? "Error";
} finally {
  clearInterval(monitor);
  if (!existsSync(c.stop_file))
    writeFileSync(
      c.stop_file,
      JSON.stringify({
        id,
        reason: "diagnostic_complete",
        at: new Date().toISOString(),
      }),
      { flag: "wx" },
    );
  let budget = lastBudget;
  let budgetError = null;
  try {
    budget = loginBudget(c);
  } catch (error) {
    budgetError = recordStorageFailure(error);
  }
  writeFileSync(
    resolve(directory, "outcome.json"),
    JSON.stringify(
      {
        id,
        status,
        failure,
        budget,
        budget_error: budgetError,
        highest_observed_additional: highest,
        finished_at: new Date().toISOString(),
      },
      null,
      2,
    ),
  );
  console.log(JSON.stringify({ id, directory, status, failure, budget }));
}
process.exitCode = status;
