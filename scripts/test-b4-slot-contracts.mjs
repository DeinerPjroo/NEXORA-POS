import { mkdirSync, writeFileSync } from "node:fs";
import { resolve } from "node:path";
import { randomUUID } from "node:crypto";
import assert from "node:assert/strict";
import {
  checkSlotInstallerInput,
  checkInstallerInput,
} from "./lib/b4-preparation-contracts.mjs";

const db = "nexora_test_" + "a".repeat(16),
  token = "b".repeat(64),
  id = randomUUID();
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
    database: db,
  },
  environment: {
    DB_CONNECTION: "mysql",
    DB_HOST: "127.0.0.1",
    DB_PORT: "3322",
    DB_DATABASE: db,
    DB_USERNAME: "nx_eval_" + "c".repeat(16),
    DB_PASSWORD: "FICTITIOUS",
    NEXORA_EVAL_RUN_TOKEN: token,
  },
};
const local = {
  database: db,
  token,
  filter: "LocalCommercialRuntimeTest",
  phase: "ready",
  local_commercial: true,
  local_identity: true,
  local_network: true,
  account_revoked: false,
};
const cloud = { ...local, filter: "CloudCommercialExchangeTest" };
const args = [input, local, id, "S-1-5-21-123456"];
assert.deepEqual(checkSlotInstallerInput("local", ...args), { required: true });
assert.deepEqual(checkSlotInstallerInput("cloud", input, cloud, id, args[3]), {
  required: false,
});
assert.throws(() => checkSlotInstallerInput("unknown", ...args));
assert.throws(
  () => checkInstallerInput(input, cloud, id, args[3]),
  /live registered/,
);
const root = resolve(".runtime", "b4-slot-contracts-" + randomUUID());
mkdirSync(root);
writeFileSync(
  resolve(root, "result.json"),
  JSON.stringify({
    passed: true,
    cases: 4,
    sql_fixtures: 0,
    local_guard_preserved: true,
    cloud_installation_not_applicable: true,
  }),
);
console.log(JSON.stringify({ passed: true, cases: 4, sql_fixtures: 0, root }));
