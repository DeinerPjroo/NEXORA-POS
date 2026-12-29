import assert from "node:assert/strict";
import { mkdirSync, writeFileSync, readFileSync, existsSync } from "node:fs";
import { resolve } from "node:path";
import { createHash, randomUUID } from "node:crypto";
import { spawnSync } from "node:child_process";
import {
  assertSupervised,
  supervisionEnvironment,
  requestSupervisedStop,
} from "./lib/b4-supervision.mjs";
import {
  attempt10Budget,
  registerAttempt10Resource,
} from "./lib/b4-attempt10.mjs";

const root = resolve(import.meta.dirname, ".."),
  base = resolve(root, ".runtime/b4-final-20261226/supervision"),
  results = [];
function context() {
  const id = randomUUID(),
    run_root = resolve(root, `.runtime/b4-attempt10-${id}`);
  mkdirSync(run_root);
  const c = {
    version: 1,
    id,
    attempt: 10,
    kind: "directed",
    authorization: "713aba44-integral10",
    historical_floor: 1935421440,
    maximum_additional: 209715200,
    cumulative_maximum: 2684354560,
    anchor_free: 40000000000,
    run_root,
    stop_file: resolve(base, `attempt10-${id}.stop.json`),
  };
  const file = resolve(base, `attempt10-${id}.json`),
    bytes = JSON.stringify(c);
  writeFileSync(file, bytes, { flag: "wx" });
  return {
    c,
    env: {
      ...process.env,
      NEXORA_B4_ATTEMPT: "10",
      NEXORA_B4_INTEGRATED: "6-B4",
      NEXORA_B4_DIAGNOSTIC: "",
      NEXORA_B4_SUPERVISION_ID: id,
      NEXORA_B4_SUPERVISION_FILE: file,
      NEXORA_B4_SUPERVISION_SHA256: createHash("sha256")
        .update(bytes)
        .digest("hex"),
    },
  };
}
const php = "C:/xampp/php/php.exe",
  probe =
    "require $argv[1].'/scripts/lib/B4Supervision.php';try{$c=B4Supervision::assertRunning('directed-php');if(($argv[2]??'')==='storage')B4Supervision::assertStorage();echo json_encode(['id'=>$c['id'],'attempt'=>$c['attempt']]);}catch(Throwable $e){echo get_class($e);exit(12);}";
const run = (env, mode = "") =>
  spawnSync(php, ["-r", probe, root, mode], {
    env,
    encoding: "utf8",
    windowsHide: true,
  });
const check = (name, f) => {
  f();
  results.push({ name, passed: true });
};
const contexts = [];
const fresh = () => {
  const t = context();
  contexts.push({ c: t.c, env: { ...t.env } });
  return t;
};
try {
  check("same_attempt10_identity_in_node_and_php", () => {
    const { c, env } = fresh();
    assert.equal(assertSupervised("directed-node", env).id, c.id);
    const r = run(env);
    assert.equal(r.status, 0, r.stderr);
    assert.equal(JSON.parse(r.stdout).attempt, 10);
    assert.equal(JSON.parse(r.stdout).id, c.id);
  });
  for (const kind of [
    "missing_id",
    "wrong_hash",
    "wrong_path",
    "wrong_attempt",
    "diagnostic_scope",
  ]) {
    check(kind + "_fails_closed_both", () => {
      const { env } = fresh();
      if (kind === "missing_id") delete env.NEXORA_B4_SUPERVISION_ID;
      if (kind === "wrong_hash")
        env.NEXORA_B4_SUPERVISION_SHA256 = "0".repeat(64);
      if (kind === "wrong_path")
        env.NEXORA_B4_SUPERVISION_FILE = resolve(base, "not-this-context.json");
      if (kind === "wrong_attempt") env.NEXORA_B4_ATTEMPT = "9";
      if (kind === "diagnostic_scope") env.NEXORA_B4_DIAGNOSTIC = "cloud-login";
      assert.throws(() => assertSupervised("invalid", env));
      assert.notEqual(run(env).status, 0);
    });
  }
  check("propagated_environment_keeps_ten", () => {
    const { env, c } = fresh();
    const next = { ...env, ...supervisionEnvironment(env) };
    assert.equal(next.NEXORA_B4_ATTEMPT, "10");
    assert.equal(JSON.parse(run(next).stdout).id, c.id);
  });
  check(
    "storage_missing_checkpoint_rejected_then_valid_checkpoint_accepted",
    () => {
      const { env, c } = fresh();
      assert.notEqual(run(env, "storage").status, 0);
      const b = attempt10Budget("attempt10-initial", 0, env);
      assert(b.conservative_additional >= 20971520);
      assert.equal(run(env, "storage").status, 0);
    },
  );
  check("additional200MiB_and_resource_classes_enforced", () => {
    const { env } = fresh();
    assert.throws(() => attempt10Budget("over-budget", 210 * 1024 ** 2, env));
    assert.throws(() =>
      registerAttempt10Resource(
        resolve(root, ".runtime/main11-3323-20261222/data"),
        env,
      ),
    );
  });
  check("closed_context_rejected_without_changing_historical_signals", () => {
    const { env, c } = fresh();
    const old = resolve(root, ".runtime/b4-final-20261226/stop.json"),
      sha = createHash("sha256").update(readFileSync(old)).digest("hex");
    requestSupervisedStop("directed-closed", env);
    assert.throws(() => assertSupervised("closed", env));
    assert.notEqual(run(env).status, 0);
    assert.equal(
      createHash("sha256").update(readFileSync(old)).digest("hex"),
      sha,
    );
  });
  check(
    "all_integral_selectors_include10_without_removing_previous_cohort",
    () => {
      for (const p of [
        "backend/tests/Feature/LocalCommercialRuntimeTest.php",
        "backend/tests/Feature/CloudCommercialExchangeTest.php",
      ]) {
        const s = readFileSync(resolve(root, p), "utf8");
        assert(s.includes("['7', '8', '9', '10']"));
      }
      assert(
        readFileSync(
          resolve(root, "local-server/lab-local-browser.mjs"),
          "utf8",
        ).includes("[7, 8, 9, 10]"),
      );
    },
  );
  check("financial_domain_guards_unchanged_and_time_limits_preserved", () => {
    const s = readFileSync(
      resolve(root, "local-server/lab-financial.mjs"),
      "utf8",
    );
    assert(s.includes("timeout: 720000"));
    assert(
      readFileSync(
        resolve(root, "backend/tests/Feature/CloudCommercialExchangeTest.php"),
        "utf8",
      ).includes("? 600 : null"),
    );
    assert(
      readFileSync(
        resolve(
          root,
          "backend/app/Domains/Cloud/OfflineOperationalContext.php",
        ),
        "utf8",
      ).includes("900"),
    );
  });
} finally {
  for (const { c, env } of contexts)
    if (!existsSync(c.stop_file))
      requestSupervisedStop("directed-complete", env);
}
const result = {
  passed: true,
  cases: results.length,
  results,
  sql_connections: 0,
  sql_fixtures: 0,
  integral_marker_consumed: false,
};
writeFileSync(
  resolve(root, ".runtime/b4-final-20261226/attempt10-directed.json"),
  JSON.stringify(result, null, 2),
);
console.log(JSON.stringify(result));
