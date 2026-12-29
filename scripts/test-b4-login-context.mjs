import assert from "node:assert/strict";
import { mkdirSync, writeFileSync, statfsSync } from "node:fs";
import { resolve } from "node:path";
import { randomUUID, createHash } from "node:crypto";
import { execFileSync } from "node:child_process";
import {
  supervision,
  assertSupervised,
  supervisionEnvironment,
} from "./lib/b4-supervision.mjs";

const root = resolve(import.meta.dirname, ".."),
  id = randomUUID();
const directory = resolve(root, `.runtime/b4-login-${id}`),
  base = resolve(root, ".runtime/b4-final-20261226/supervision");
mkdirSync(directory);
const fs = statfsSync(root),
  file = resolve(base, `cloud-login-${id}.json`);
const c = {
  version: 2,
  authorization: "cloud-login-96-6ccbcb0",
  cumulative_maximum: 2684354560,
  id,
  attempt: "cloud-login",
  purpose: "cloud-auth-only",
  maximum_bytes: 100663296,
  historical_floor: 1845706752,
  anchor_free: fs.bavail * fs.bsize,
  directory,
  stop_file: resolve(base, `cloud-login-${id}.stop.json`),
};
const bytes = JSON.stringify(c),
  env = {
    ...process.env,
    NEXORA_B4_DIAGNOSTIC: "cloud-login",
    NEXORA_B4_ATTEMPT: "cloud-login",
    NEXORA_B4_INTEGRATED: "",
    NEXORA_OFFLINE_FINANCIAL_TEST: "",
    NEXORA_B4_SUPERVISION_ID: id,
    NEXORA_B4_SUPERVISION_FILE: file,
    NEXORA_B4_SUPERVISION_SHA256: createHash("sha256")
      .update(bytes)
      .digest("hex"),
  };
writeFileSync(file, bytes, { flag: "wx" });
let passed = 0;
try {
  assert.equal(supervision(env).id, id);
  assert.equal(assertSupervised("cloud-https", env).id, id);
  passed++;
  const php = resolve(directory, "context-check.php");
  writeFileSync(
    php,
    `<?php require $argv[1].'/scripts/lib/B4Supervision.php'; $c=B4Supervision::assertRunning('login-diagnostic'); echo $c['id'];`,
  );
  assert.equal(
    execFileSync("C:/xampp/php/php.exe", [php, root], {
      env,
      encoding: "utf8",
      windowsHide: true,
    }),
    id,
  );
  passed++;
  assert.throws(() => assertSupervised("financial-storage", env));
  passed++;
  assert.throws(() => supervision({ ...env, NEXORA_B4_INTEGRATED: "6-B4" }));
  assert.throws(() =>
    supervision({ ...env, NEXORA_OFFLINE_FINANCIAL_TEST: "6-B4-D" }),
  );
  passed++;
  assert.throws(() =>
    supervision({ ...env, NEXORA_B4_SUPERVISION_SHA256: "0".repeat(64) }),
  );
  assert.throws(() => supervision({ ...env, NEXORA_B4_ATTEMPT: "9" }));
  passed++;
  writeFileSync(c.stop_file, JSON.stringify({ id, reason: "unit-complete" }), {
    flag: "wx",
  });
  assert.throws(() => assertSupervised("cloud-https", env));
  passed++;
} finally {
  writeFileSync(
    resolve(directory, "context-result.json"),
    JSON.stringify({ passed, sql_connections: 0, fixtures: 0, closed: true }),
  );
}
console.log(
  JSON.stringify({
    passed,
    sql_connections: 0,
    fixtures: 0,
    context_closed: true,
  }),
);
