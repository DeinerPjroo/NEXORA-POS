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
if (existsSync(lock)) {
  const previous = JSON.parse(readFileSync(lock, "utf8"));
  const tls = JSON.parse(
    readFileSync(resolve(dir, "tls-directed-result.json"), "utf8"),
  );
  if (
    !retry ||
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
  copyFileSync(lock, resolve(dir, "coordinator-attempt1.private.json"), 1);
}
b4Budget("two-schema-runtime-preflight", (retry ? 240 : 450) * 1024 ** 2);
writeFileSync(
  lock,
  JSON.stringify({
    pid: process.pid,
    started: new Date().toISOString(),
    state: "running",
    phase: "integrated",
    sql_port: 3322,
  }),
  { flag: retry ? "w" : "wx" },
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
    },
  },
);
const output = resolve(
  dir,
  retry ? "integrated-attempt2.private.log" : "integrated.private.log",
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
