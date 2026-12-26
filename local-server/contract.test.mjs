import { test } from "node:test";
import assert from "node:assert/strict";
import { resolve } from "node:path";
import {
  validateProfile,
  ROOT,
  PHP,
  contained,
  validateLease,
  validateEnvironment,
} from "./contract.mjs";
const base = {
  schema: 1,
  installation: "11111111-1111-4111-8111-111111111111",
  tenant: 1,
  branch: 1,
  mode: "isolated-test",
  bind: "127.0.0.1",
  http: 5205,
  backend: 8025,
  control: 5295,
  php: PHP,
  ownerSid: "S-1-5-21-1",
  sql: {
    host: "127.0.0.1",
    port: 3322,
    datadir: resolve(ROOT, ".runtime/sql-eval6a2-11.4.14-3322/data"),
    database: "nexora_test_0123456789abcdef",
    version: "11.4.14-MariaDB",
    recovery: 0,
  },
};

test("commercial runtime requires explicit commercial/identity/network lease", () => {
  const token = "b".repeat(64),
    m = {
      database: base.sql.database,
      phase: "ready",
      filter: "LocalCommercialRuntimeTest",
      local_identity: true,
      local_network: true,
      local_commercial: true,
      token,
    };
  assert.doesNotThrow(() => validateLease(m, m.database, token));
  for (const field of ["local_commercial", "local_identity", "local_network"])
    assert.throws(() =>
      validateLease({ ...m, [field]: false }, m.database, token),
    );
  assert.throws(() => validateProfile({ ...base, commercialExperiment: true }));
});

test("identity experiment requires registered fixture and exact environment scope", () => {
  const token = "a".repeat(64),
    m = {
      database: base.sql.database,
      phase: "ready",
      filter: "LocalIdentityRuntimeTest",
      token,
      local_network: true,
      local_identity: true,
    };
  assert.doesNotThrow(() => validateLease(m, m.database, token));
  assert.throws(() =>
    validateLease({ ...m, local_identity: false }, m.database, token),
  );
  const p = {
    ...base,
    identityExperiment: true,
    network: {
      version: 1,
      interfaces: ["Loopback"],
      port: 5448,
      discovery: false,
    },
  };
  assert.doesNotThrow(() => validateProfile(p));
  assert.throws(() => validateProfile({ ...p, network: undefined }));
  const env = {
    DB_CONNECTION: "mysql",
    DB_HOST: "127.0.0.1",
    DB_PORT: "3322",
    DB_DATABASE: base.sql.database,
    DB_USERNAME: "nx_eval_0123456789abcdef",
    DB_PASSWORD: "synthetic",
    NEXORA_LOCAL_IDENTITY: "6-B3",
    NEXORA_IDENTITY_LOCAL_SANDBOX: "6-B3",
    NEXORA_LOCAL_INSTALLATION: p.installation,
    NEXORA_LOCAL_TENANT: "1",
    NEXORA_LOCAL_BRANCH: "1",
  };
  assert.doesNotThrow(() => validateEnvironment(p, env));
  for (const change of [
    { NEXORA_LOCAL_TENANT: "2" },
    { NEXORA_LOCAL_IDENTITY: "" },
    { NEXORA_LOCAL_INSTALLATION: crypto.randomUUID() },
  ])
    assert.throws(() => validateEnvironment(p, { ...env, ...change }));
});
test("fixed test instance and loopback ports only", () => {
  assert.equal(validateProfile(base), base);
  for (const sql of [
    { port: 3323 },
    { database: "nexora_pos" },
    { datadir: "C:/xampp/mysql/data" },
    { host: "localhost" },
    { recovery: 1 },
    { version: "10.4.32" },
  ])
    assert.throws(() =>
      validateProfile({ ...base, sql: { ...base.sql, ...sql } }),
    );
  for (const changed of [
    { php: "C:/xampp/php/php.exe" },
    { mode: "local-development" },
    { bind: "0.0.0.0" },
    { http: 5174 },
    { control: 8025 },
    { branch: 0 },
    { ownerSid: "SYSTEM" },
  ])
    assert.throws(() => validateProfile({ ...base, ...changed }));
});
test("no protected or duplicate ports and no filesystem escapes", () => {
  for (const port of [
    3306, 3308, 3318, 3320, 3321, 3322, 3323, 5174, 5198, 8001,
  ])
    assert.throws(() => validateProfile({ ...base, http: port }));
  assert.throws(() => contained(ROOT, "../another-project"));
  assert.throws(() => contained(ROOT, ROOT));
});
test("only current registered B1 fixture, never historical copies or closed leases", () => {
  const token = "a".repeat(64),
    m = {
      database: base.sql.database,
      phase: "ready",
      filter: "LocalServerRuntimeTest",
      token,
    };
  assert.doesNotThrow(() => validateLease(m, m.database, token));
  for (const change of [
    { database: "nexora_pos" },
    { phase: "migrating" },
    { filter: "IdentitySandboxTest" },
    { account_revoked: true },
    { expires_at: "2020-01-01T00:00:00Z" },
    { expires_at: "invalid" },
    { identity_sandbox: true },
    { token: "b".repeat(64) },
  ])
    assert.throws(() => validateLease({ ...m, ...change }, m.database, token));
  assert.throws(() => validateLease(m, m.database, undefined));
});
test("no SQLite fallback, administrator account or SQL URL override", () => {
  const e = {
    DB_CONNECTION: "mysql",
    DB_HOST: base.sql.host,
    DB_PORT: "3322",
    DB_DATABASE: base.sql.database,
    DB_USERNAME: "nx_eval_0123456789abcdef",
    DB_PASSWORD: "synthetic-not-a-credential",
  };
  assert.doesNotThrow(() => validateEnvironment(base, e));
  for (const change of [
    { DB_CONNECTION: "sqlite" },
    { DB_USERNAME: "root" },
    { DB_PORT: "3323" },
    { DB_DATABASE: "nexora_pos" },
    { DB_URL: "mysql://another-server" },
    { DB_SOCKET: "some-pipe" },
    { DB_HOST: "localhost" },
  ])
    assert.throws(() => validateEnvironment(base, { ...e, ...change }));
});
