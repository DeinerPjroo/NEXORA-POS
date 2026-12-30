import { mkdirSync, readFileSync, existsSync, writeFileSync } from "node:fs";
import { resolve } from "node:path";
import { randomUUID } from "node:crypto";
import { execFile } from "node:child_process";
import { promisify } from "node:util";
import assert from "node:assert/strict";
import { readContinuityFrame } from "./lib/b4-continuity-lease.mjs";
const root = resolve(".runtime/b4-owner-exit-" + randomUUID());
mkdirSync(root);
await promisify(execFile)(
  process.execPath,
  [
    "scripts/test-b4-supervisor-continuity.mjs",
    "--abandon-owner",
    resolve(root, "owner"),
  ],
  { windowsHide: true, timeout: 10000 },
);
const ctx = JSON.parse(readFileSync(resolve(root, "owner/context.json")));
const key = readFileSync(resolve(root, "owner/continuity-key.private"), "utf8");
const deadline = performance.now() + 5000;
while (!existsSync(ctx.stop_file) && performance.now() < deadline)
  await new Promise((r) => setTimeout(r, 100));
assert(existsSync(ctx.stop_file));
await new Promise((r) => setTimeout(r, 200));
const b = readContinuityFrame(
  resolve(root, "owner/continuity-directed.worker.json"),
  key,
);
assert.equal(b.reason, "SUPERVISOR_OWNER_EXITED");
assert(b.released && !b.power_request);
const report = {
  passed: true,
  reason: b.reason,
  released: b.released,
  sql_connections: 0,
  root,
};
writeFileSync(resolve(root, "result.json"), JSON.stringify(report, null, 2));
console.log(JSON.stringify(report));
