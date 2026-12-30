import {
  readFileSync,
  writeFileSync,
  mkdirSync,
  existsSync,
  statfsSync,
} from "node:fs";
import { resolve } from "node:path";
import { randomUUID, createHash } from "node:crypto";
import { execFileSync } from "node:child_process";
import assert from "node:assert/strict";
import { runPreparationFlow } from "./lib/b4-preparation-flow.mjs";
import { checkInstallerInput } from "./lib/b4-preparation-contracts.mjs";
import { conservativeStorageSample } from "./lib/b4-storage-measurement.mjs";
import { PHP, INSTALLS } from "../local-server/contract.mjs";

const root = resolve(".runtime", "b4-flow-simulation-" + randomUUID());
mkdirSync(root);
const fs = statfsSync(root),
  free = fs.bavail * fs.bsize;
if (free < 9663676416) throw Error("Initial9GiB required");
const marker = ".runtime/b4-final-20261226/attempt10-execution.private.json",
  markerBefore = existsSync(marker);
const names = JSON.parse(
  execFileSync(
    "C:/xampp/php/php.exe",
    [
      "-r",
      "require 'backend/vendor/autoload.php';require 'scripts/lib/B4Attempt10Fixtures.php';echo json_encode([B4Attempt10Fixtures::identifiers(),B4Attempt10Fixtures::identifiers()]);",
    ],
    { encoding: "utf8", windowsHide: true },
  ),
);
const results = [];
function harness(options = {}) {
  const state = {
    trace: [],
    records: {},
    resources: [],
    revoke: 0,
    close: 0,
    secondary: [],
    seal: null,
  };
  const installation = randomUUID(),
    ownerSid = "S-1-5-21-123456",
    token = "a".repeat(64);
  const inputs = {},
    manifests = {},
    coverage = {};
  for (const [index, slot] of ["local", "cloud"].entries()) {
    const pair = names[index];
    inputs[slot] = {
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
        database: pair.database,
      },
      environment: {
        DB_CONNECTION: "mysql",
        DB_HOST: "127.0.0.1",
        DB_PORT: "3322",
        DB_DATABASE: pair.database,
        DB_USERNAME: pair.user,
        DB_PASSWORD: "FICTITIOUS_ONLY",
        APP_KEY: "base64:" + Buffer.alloc(32, index + 1).toString("base64"),
        NEXORA_EVAL_RUN_TOKEN: token,
      },
    };
    manifests[slot] = {
      database: pair.database,
      filter:
        slot === "local"
          ? "LocalCommercialRuntimeTest"
          : "CloudCommercialExchangeTest",
      phase: "ready",
      account_revoked: false,
      local_commercial: true,
      local_identity: true,
      local_network: true,
      token,
    };
    const workers = [
      { id: randomUUID(), kind: "provider" },
      { id: randomUUID(), kind: "migrator" },
      { id: randomUUID(), kind: "provider" },
    ];
    coverage[slot] = {
      workers,
      checkpoints: [
        { worker_id: workers[0].id, unit: "provider:create", approved: true },
        {
          worker_id: workers[1].id,
          unit: "repository:install",
          approved: true,
        },
        ...Array.from({ length: 125 }, (_, n) => ({
          worker_id: workers[1].id,
          unit: "migration:" + n,
          approved: true,
        })),
        { worker_id: workers[2].id, unit: "provider:finalize", approved: true },
      ],
    };
  }
  const primary = Object.assign(Error("SIMULATED_PRIMARY"), {
    code: "SIMULATED_PRIMARY",
  });
  if (options.missingRepo) coverage.local.checkpoints.splice(1, 1);
  if (options.duplicate)
    coverage.local.checkpoints[3].unit = coverage.local.checkpoints[2].unit;
  if (options.badCloud) manifests.cloud.filter = "LocalCommercialRuntimeTest";
  if (options.revokedCloud) manifests.cloud.account_revoked = true;
  if (options.badSql)
    inputs.local.environment.DB_USERNAME = "nx_eval10_" + "1".repeat(16);
  const a = {
    executionKind: "simulation",
    guard: (name) => {
      state.trace.push(name);
      if (options.stopAt === name) throw primary;
      conservativeStorageSample({
        free: options.budget && name === "prepare-local" ? 0 : free,
        anchorFree: free,
        owned: 4096,
        previousAdditional: 0,
        reserve: 20971520,
        maximum: 209715200,
        floor: 2123702272,
        cumulativeMaximum: 2684354560,
      });
    },
    begin: () => {},
    prepareSlot: (slot) => {
      if (options.failAt === "prepare-" + slot) throw primary;
      state.resources.push("fixture-" + slot);
    },
    checkpoints: (slot) => coverage[slot],
    verifySlot: (slot) => {
      if (options.failAt === "verify-" + slot) throw primary;
    },
    slotInput: (slot) => ({
      input: inputs[slot],
      manifest: manifests[slot],
      installation,
      ownerSid,
    }),
    recordSlot: (slot, proof) => {
      state.records[slot] = proof;
    },
    endDdl: () => {},
    verifyFixtures: () => {
      assert.notEqual(inputs.local.sql.database, inputs.cloud.sql.database);
      assert.notEqual(
        inputs.local.environment.APP_KEY,
        inputs.cloud.environment.APP_KEY,
      );
    },
    prepareOwner: () => {
      if (options.failAt === "owner") throw primary;
    },
    installInput: () => inputs.local,
    interfaces: () =>
      options.noLoop ? [] : [{ name: "FICTITIOUS_LOOPBACK", internal: true }],
    localLease: () => ({ manifest: manifests.local, installation, ownerSid }),
    persistInput: () => {},
    pauseCopyWatch: () => {},
    package: () => {
      if (options.failAt === "package") throw primary;
      state.resources.push("package");
      return { installation: resolve(INSTALLS, installation) };
    },
    resumeCopyWatch: () => {},
    profile: () => {
      const input = inputs.local;
      return {
        profile: {
          schema: 1,
          installation,
          ownerSid,
          tenant: input.tenant,
          branch: input.branch,
          mode: input.mode,
          bind: "127.0.0.1",
          http: input.http,
          backend: input.backend,
          control: input.control,
          php: PHP,
          sql: input.sql,
          network: input.network,
          identityExperiment: true,
          commercialExperiment: true,
        },
        environment: {
          ...input.environment,
          APP_KEY: options.badKey ? "bad" : input.environment.APP_KEY,
          NEXORA_LOCAL_INSTALLATION: installation,
          NEXORA_LOCAL_TENANT: "1",
          NEXORA_LOCAL_BRANCH: "1",
          NEXORA_LOCAL_IDENTITY: "6-B3",
          NEXORA_IDENTITY_LOCAL_SANDBOX: "6-B3",
          NEXORA_COMMERCIAL_LOCAL_SANDBOX: "6-B4",
          NEXORA_LOCAL_COMMERCIAL_ROOT: resolve(INSTALLS, installation),
          NEXORA_BLOCK_EXTERNAL_HTTP: "1",
        },
        profileSha: "b".repeat(64),
      };
    },
    recordPackage: () => {},
    tls: () => {
      if (options.failAt === "tls") throw primary;
      return options.missingTls
        ? {}
        : {
            key: "SIMULATED_NO_PRIVATE_KEY",
            cert: "SIMULATED_NOT_A_CERTIFICATE",
          };
    },
    persistTls: () => {},
    firefox: (profile) => {
      if (options.failAt === "firefox-" + profile) throw primary;
      return {
        firefox_explicit_ca_verified: true,
        windows_trust_changed: false,
        tls_validation_disabled: options.badTls === true,
      };
    },
    filters: () => {
      if (options.failAt === "filters") throw primary;
    },
    seal: (receipt) => {
      assert.equal(receipt.ready, false);
      assert.equal(receipt.execution_kind, "simulation");
      state.seal = receipt;
    },
    revoke: () => {
      state.revoke++;
      if (options.cleanupFailure) throw Error("SECONDARY_REVOKE");
    },
    close: () => {
      state.close++;
      if (options.cleanupFailure) throw Error("SECONDARY_CLOSE");
    },
    secondary: (kind) => {
      state.secondary.push(kind);
    },
  };
  return { a, state, primary, inputs, manifests, installation, ownerSid };
}
try {
  const good = harness();
  const result = await runPreparationFlow(good.a, "simulation");
  assert.equal(result.ready, false);
  assert.equal(good.state.close, 1);
  assert.equal(good.state.revoke, 0);
  assert.equal(
    good.state.records.cloud.installer_contract,
    "not_applicable_cloud",
  );
  assert.deepEqual(good.state.resources, [
    "fixture-local",
    "fixture-cloud",
    "package",
  ]);
  assert(
    good.state.trace.indexOf("record-local") <
      good.state.trace.indexOf("prepare-cloud"),
  );
  assert(
    good.state.trace.indexOf("owner") < good.state.trace.indexOf("package"),
  );
  assert.throws(() =>
    checkInstallerInput(
      good.inputs.cloud,
      good.manifests.cloud,
      good.installation,
      good.ownerSid,
    ),
  );
  results.push({
    name: "whole_shared_flow",
    passed: true,
    steps: good.state.trace,
    simulation_only: true,
  });
  const negative = [
    { name: "missing_repository", missingRepo: true },
    { name: "duplicate_migration", duplicate: true },
    { name: "wrong_cloud_lease", badCloud: true },
    { name: "revoked_cloud", revokedCloud: true },
    { name: "bad_sql_name", badSql: true },
    { name: "budget_limit", budget: true },
    { name: "no_loopback", noLoop: true },
    { name: "bad_app_key", badKey: true },
    { name: "missing_tls", missingTls: true },
    { name: "unsafe_tls", badTls: true },
    ...[
      "prepare-local",
      "verify-local",
      "prepare-cloud",
      "verify-cloud",
      "owner",
      "package",
      "tls",
      "firefox-local",
      "firefox-cloud",
      "filters",
    ].map((failAt) => ({ name: "failure_" + failAt, failAt })),
    ...["prepare-local", "prepare-cloud", "package", "seal"].map((stopAt) => ({
      name: "stop_" + stopAt,
      stopAt,
    })),
    {
      name: "cleanup_preserves_primary",
      failAt: "package",
      cleanupFailure: true,
    },
  ];
  for (const options of negative) {
    const h = harness(options);
    let failure;
    try {
      await runPreparationFlow(h.a, "simulation");
    } catch (error) {
      failure = error;
    }
    assert(failure, options.name);
    assert.equal(h.state.seal, null);
    assert.equal(h.state.close, 1);
    assert.equal(h.state.revoke, 1);
    if (options.failAt || options.stopAt) assert.equal(failure, h.primary);
    if (options.cleanupFailure)
      assert.deepEqual(h.state.secondary, ["revoke", "close"]);
    if (options.missingRepo || options.duplicate || options.badSql)
      assert(!h.state.trace.includes("prepare-cloud"));
    results.push({ name: options.name, passed: true, simulated_failure: true });
  }
  assert.equal(existsSync(marker), markerBefore);
  const paths = [
    "scripts/b4-attempt10-prepare.mjs",
    "scripts/b4-attempt10-runner.mjs",
    "scripts/lib/b4-preparation-flow.mjs",
    "scripts/lib/b4-preparation-contracts.mjs",
    "scripts/lib/b4-attempt10.mjs",
    "scripts/lib/B4Attempt10.php",
    "scripts/lib/B4DdlClient.php",
    "scripts/lib/B4Attempt10Fixtures.php",
    "scripts/lib/B4MigrationPreparation.php",
    "scripts/evaluate-sql.php",
    "local-server/contract.mjs",
    "local-server/install.mjs",
    "local-server/lab-tls-check.mjs",
  ];
  const report = {
    passed: true,
    scenarios: results.length,
    sql_fixtures: 0,
    packages: 0,
    https_servers: 0,
    integral_marker_consumed: false,
    simulation_receipt_valid_for_real: false,
    root,
    results,
    source_sha256: Object.fromEntries(
      paths.map((p) => [
        p,
        createHash("sha256").update(readFileSync(p)).digest("hex"),
      ]),
    ),
  };
  writeFileSync(resolve(root, "result.json"), JSON.stringify(report, null, 2));
  writeFileSync(
    process.argv.includes("--7b2-final")
      ? ".runtime/b4-final-20261226/flow-approved-7b2-final.json"
      : process.argv.includes("--7b2")
        ? ".runtime/b4-final-20261226/flow-approved-7b2.json"
        : process.argv.includes("--cb9-final")
          ? ".runtime/b4-final-20261226/flow-approved-cb9-final.json"
          : process.argv.includes("--cb9")
            ? ".runtime/b4-final-20261226/flow-approved-cb9.json"
            : ".runtime/b4-final-20261226/flow-approved-fa3e.json",
    JSON.stringify(report, null, 2),
    { flag: "wx" },
  );
  console.log(
    JSON.stringify({
      passed: true,
      scenarios: results.length,
      sql_fixtures: 0,
      root,
    }),
  );
} catch (error) {
  writeFileSync(
    resolve(root, "result.json"),
    JSON.stringify({
      passed: false,
      error_class: error.name,
      message: error.message,
      results,
    }),
  );
  console.log(JSON.stringify({ passed: false, root, error: error.message }));
  process.exitCode = 1;
}
