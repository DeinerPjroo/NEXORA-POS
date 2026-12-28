import { spawn } from "node:child_process";
import { resolve } from "node:path";
import {
  writeFileSync,
  appendFileSync,
  existsSync,
  readFileSync,
  copyFileSync,
} from "node:fs";
import { b4Budget } from "./lib/b4-stabilization-budget.mjs";
const root = resolve(import.meta.dirname, "..");
const dir = resolve(root, ".runtime/b4-final-20261226");
const lock = resolve(dir, "coordinator.private.json");
const retry = process.argv.includes("--after-tls-fix");
const authorizedContinuation =
  process.argv.includes("--attempt=3") ||
  process.argv.includes("--attempt=4") ||
  process.argv.includes("--attempt=5") ||
  process.argv.includes("--attempt=6") ||
  process.argv.includes("--attempt=7");
const attempt = process.argv.includes("--attempt=7")
  ? 7
  : process.argv.includes("--attempt=6")
    ? 6
    : process.argv.includes("--attempt=5")
      ? 5
      : process.argv.includes("--attempt=4")
        ? 4
        : authorizedContinuation
          ? 3
          : retry
            ? 2
            : 1;
if (existsSync(lock)) {
  const previous = JSON.parse(readFileSync(lock, "utf8"));
  const tls = JSON.parse(
    readFileSync(resolve(dir, "tls-directed-result.json"), "utf8"),
  );
  if (
    !(retry || authorizedContinuation) ||
    previous.state !== "failed" ||
    previous.exit_code !== 2 ||
    !tls.passed
  )
    throw Error("Previous evidence must be inspected first");
  try {
    process.kill(previous.pid, 0);
    throw Error("Previous PID still exists; do not duplicate or stop it");
  } catch (e) {
    if (e.code !== "ESRCH") throw e;
  }
  copyFileSync(
    lock,
    resolve(dir, `coordinator-attempt${attempt - 1}.private.json`),
    1,
  );
}
if (
  authorizedContinuation &&
  JSON.parse(readFileSync(resolve(dir, "budget-and-browser.json"), "utf8"))
    .maximum_additional_bytes <
    1.125 * 1024 ** 3
)
  throw Error("Updated storage authorization required");
if (attempt === 4) {
  const p = JSON.parse(
    readFileSync(resolve(dir, "attempt4-budget-proposal.json"), "utf8"),
  );
  if (
    !p.can_continue ||
    p.reuse_browser_profile !== "profile-tls-check" ||
    p.forecast_bytes !== 168 * 1024 ** 2
  )
    throw Error("Directed continuation budget not verified");
}
if (attempt === 5) {
  const budget = JSON.parse(
    readFileSync(resolve(dir, "budget-and-browser.json"), "utf8"),
  );
  const check = JSON.parse(
    readFileSync(resolve(dir, "attempt5-prerequisites.json"), "utf8"),
  );
  if (budget.maximum_additional_bytes !== 1.375 * 1024 ** 3 || !check.passed)
    throw Error("Attempt5 authorization and prerequisites required");
}
if (attempt === 6) {
  const budget = JSON.parse(
    readFileSync(resolve(dir, "budget-and-browser.json"), "utf8"),
  );
  const check = JSON.parse(
    readFileSync(resolve(dir, "attempt6-prerequisites.json"), "utf8"),
  );
  if (
    budget.maximum_additional_bytes !== 1.5 * 1024 ** 3 ||
    !check.passed ||
    check.attempt !== 6
  )
    throw Error("Attempt6 authorization and prerequisites required");
}
if (attempt === 7) {
  const budget = JSON.parse(
    readFileSync(resolve(dir, "budget-and-browser.json"), "utf8"),
  );
  const check = JSON.parse(
    readFileSync(resolve(dir, "attempt7-prerequisites.json"), "utf8"),
  );
  if (
    budget.maximum_additional_bytes !== 1.5 * 1024 ** 3 ||
    !check.passed ||
    check.attempt !== 7 ||
    check.sql_executed !== false
  )
    throw Error("Attempt7 authorization and directed prerequisites required");
}
b4Budget(
  "two-schema-runtime-preflight",
  (attempt >= 4 ? 168 : attempt > 1 ? 240 : 450) * 1024 ** 2,
);
writeFileSync(
  lock,
  JSON.stringify({
    pid: process.pid,
    attempt,
    started: new Date().toISOString(),
    state: "running",
    phase: "integrated",
    sql_port: 3322,
  }),
  { flag: attempt > 1 ? "w" : "wx" },
);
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
      NEXORA_B4_INTEGRATED: "6-B4",
      NEXORA_B4_HTTP: "6-B4",
      NEXORA_KEEP_TEST_RUN: "1",
      NEXORA_B4_REUSE_APPROVED_FILTERS: authorizedContinuation ? "1" : "",
      NEXORA_B4_ATTEMPT: String(attempt),
    },
  },
);
const output = resolve(
  dir,
  attempt > 1
    ? `integrated-attempt${attempt}.private.log`
    : "integrated.private.log",
);
for (const stream of [child.stdout, child.stderr])
  stream.on("data", (b) => appendFileSync(output, b));
let stopping = false;
const watch = setInterval(() => {
  try {
    b4Budget("integrated-monitor");
  } catch {
    if (!stopping)
      writeFileSync(
        resolve(dir, "stop.json"),
        JSON.stringify({
          reason: "storage_budget",
          at: new Date().toISOString(),
        }),
      );
    stopping = true;
  }
}, 2000);
child.on("error", (e) => {
  clearInterval(watch);
  writeFileSync(
    lock,
    JSON.stringify({ pid: process.pid, state: "spawn_failed", code: e.code }),
  );
});
child.on("close", (code) => {
  clearInterval(watch);
  const state = {
    pid: process.pid,
    finished: new Date().toISOString(),
    state: stopping
      ? "storage_stopped"
      : code === 0
        ? "segment_passed"
        : "failed",
    exit_code: code,
    sql_port: 3322,
  };
  writeFileSync(lock, JSON.stringify(state, null, 2));
  process.stdout.write(JSON.stringify(state) + "\n");
  process.exitCode = code ?? 1;
});
