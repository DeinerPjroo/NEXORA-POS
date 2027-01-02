import { spawn } from "node:child_process";
import { resolve } from "node:path";
import {
  readFileSync,
  writeFileSync,
  appendFileSync,
  copyFileSync,
  existsSync,
  statfsSync,
} from "node:fs";
import { b4Budget } from "./lib/b4-stabilization-budget.mjs";
import {
  assertSupervised,
  supervisionEnvironment,
  requestSupervisedStop,
} from "./lib/b4-supervision.mjs";
if (process.argv.length === 3 && ["--attempt=10","--attempt=10-acl-final","--attempt=10-final-83547469","--attempt=10-final-f74bee37","--attempt=10-final-acceptance-d203cdd"].includes(process.argv[2])) {
  const { runAttempt10 } = await import("./b4-attempt10-runner.mjs");
  await runAttempt10({final:process.argv[2]!=="--attempt=10",fresh:["--attempt=10-final-83547469","--attempt=10-final-f74bee37","--attempt=10-final-acceptance-d203cdd"].includes(process.argv[2]),current:process.argv[2]==="--attempt=10-final-f74bee37"||process.argv[2]==="--attempt=10-final-acceptance-d203cdd",temporal:process.argv[2]==="--attempt=10-final-acceptance-d203cdd"});
  process.exit(process.exitCode ?? 0);
}
const root = resolve(import.meta.dirname, "..");
const dir = resolve(root, ".runtime/b4-final-20261226");
if (process.argv.length !== 3 || process.argv[2] !== "--attempt=9")
  throw Error("Only the explicitly authorized ninth attempt is accepted");
const active = assertSupervised("coordinator");
if (active.kind !== "integrated")
  throw Error("Registered integrated supervision required");
const check = JSON.parse(
  readFileSync(resolve(dir, "attempt9-prerequisites.json"), "utf8"),
);
const budget = JSON.parse(
  readFileSync(resolve(dir, "budget-and-browser.json"), "utf8"),
);
const fs = statfsSync(root);
if (
  !check.passed ||
  check.attempt !== 9 ||
  check.sql_executed !== false ||
  budget.maximum_additional_bytes !== 2147483648 ||
  budget.minimum_free_bytes !== 8589934592 ||
  fs.bavail * fs.bsize < 9663676416
)
  throw Error("Ninth-attempt prerequisites/storage rejected");
const lock = resolve(dir, "coordinator.private.json");
const previous = JSON.parse(readFileSync(lock, "utf8"));
if (previous.state !== "failed" || previous.exit_code !== 2)
  throw Error("Inspect previous attempt before continuing");
try {
  process.kill(previous.pid, 0);
  throw Error("Previous PID still exists; do not duplicate or stop it");
} catch (e) {
  if (e.code !== "ESRCH") throw e;
}
b4Budget("attempt9-final-start", 168 * 1024 ** 2);
const once = resolve(dir, "attempt9-execution.private.json");
if (existsSync(once)) throw Error("Ninth attempt already consumed; no retry");
writeFileSync(
  once,
  JSON.stringify({ attempt: 9, id: active.id, at: new Date().toISOString() }),
  { flag: "wx" },
);
copyFileSync(lock, resolve(dir, "coordinator-attempt8.private.json"), 1);
writeFileSync(
  lock,
  JSON.stringify({
    pid: process.pid,
    attempt: 9,
    supervision_id: active.id,
    started: new Date().toISOString(),
    state: "running",
    sql_port: 3322,
  }),
);
const output = resolve(dir, "integrated-attempt9.private.log");
const child = spawn(
  "C:/xampp/php/php.exe",
  [
    "-d",
    "extension=sodium",
    "scripts/evaluate-sql.php",
    "--filter=LocalCommercialRuntimeTest",
    "--local-financial",
  ],
  {
    cwd: root,
    windowsHide: true,
    stdio: ["ignore", "pipe", "pipe"],
    env: {
      ...process.env,
      ...supervisionEnvironment(),
      NEXORA_B4_HTTP: "6-B4",
      NEXORA_KEEP_TEST_RUN: "1",
      NEXORA_B4_REUSE_APPROVED_FILTERS: "1",
    },
  },
);
for (const stream of [child.stdout, child.stderr])
  stream.on("data", (b) => appendFileSync(output, b));
let reason = null;
const watch = setInterval(() => {
  try {
    b4Budget("attempt9-monitor");
  } catch (e) {
    reason ??= e.message;
    try {
      requestSupervisedStop(reason);
    } catch (error) {
      appendFileSync(output, "Supervision stop error: " + error.message + "\n");
    }
  }
}, 2000);
child.on("error", (e) => {
  reason ??= "spawn:" + e.code;
});
child.on("close", (code) => {
  clearInterval(watch);
  const state = {
    pid: process.pid,
    attempt: 9,
    supervision_id: active.id,
    finished: new Date().toISOString(),
    state: reason ? "stopped" : code === 0 ? "segment_passed" : "failed",
    stop_reason: reason,
    exit_code: code,
    sql_port: 3322,
  };
  writeFileSync(lock, JSON.stringify(state, null, 2));
  process.stdout.write(JSON.stringify(state) + "\n");
  process.exitCode = code ?? 1;
});
