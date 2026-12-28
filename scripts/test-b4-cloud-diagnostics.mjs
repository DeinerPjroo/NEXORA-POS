import assert from "node:assert/strict";
import { randomUUID } from "node:crypto";
import { spawnSync } from "node:child_process";
import { resolve } from "node:path";
import { writeFileSync } from "node:fs";
import {
  phpDiagnostic,
  cloudRoute,
  assertCloudMfaLogin,
} from "../local-server/lab-diagnostics.mjs";

const root = resolve(import.meta.dirname, "..");
const php = "C:/xampp/php/php.exe";
const secret = "SIMULADO_PASSWORD_COOKIE_SQL_SHOULD_NEVER_BE_LOGGED";
const checks = [];
const test = (name, fn) => {
  fn();
  checks.push({ name, passed: true });
};
const line = (x) => "NEXORA_B4_DIAG " + JSON.stringify(x) + "\n";
function native(body) {
  const code = `<?php require $argv[1].'/local-server/lab-diagnostics.php'; B4HttpDiagnostic::install(); ${body}`;
  const file = resolve(
    root,
    ".runtime/b4-final-20261226/login-directed-native-" + randomUUID() + ".php",
  );
  writeFileSync(file, code, { flag: "wx" });
  return spawnSync(php, [file, root, secret], {
    encoding: "utf8",
    windowsHide: true,
    timeout: 10000,
    env: { SystemRoot: process.env.SystemRoot, WINDIR: process.env.WINDIR },
  });
}
test("unmarked_and_malformed_stderr_are_not_persisted", () => {
  const r = phpDiagnostic(secret + "\nNEXORA_B4_DIAG {invalid\n");
  assert.equal(r.php_exception, null);
  assert.ok(!JSON.stringify(r).includes(secret));
});
test("parser_has_closed_field_allowlist", () => {
  const r = phpDiagnostic(
    line({
      version: 1,
      event: "exception",
      stage: "kernel_handle",
      exception_class: "PDOException",
      sqlstate: "42S02",
      elapsed_ms: 12,
      message: secret,
      cookie: secret,
      password: secret,
      query: secret,
    }),
  );
  assert.equal(r.php_exception.exception_class, "PDOException");
  assert.equal(r.php_exception.sqlstate, "42S02");
  assert.ok(!JSON.stringify(r).includes(secret));
});
test("primary_exception_survives_secondary_termination_error", () => {
  const r = phpDiagnostic(
    line({
      version: 1,
      event: "exception",
      stage: "kernel_handle",
      exception_class: "PDOException",
    }) +
      line({
        version: 1,
        event: "exception",
        stage: "terminate",
        exception_class: "RuntimeException",
      }),
  );
  assert.equal(r.php_exception.exception_class, "PDOException");
  assert.equal(r.last_php_event.stage, "terminate");
});
test("native_php_uncaught_exception_is_sanitized_without_sql", () => {
  const r = native(
    `B4HttpDiagnostic::stage('kernel_handle'); $e=new PDOException($argv[2]); $e->errorInfo=['42S02',1146,$argv[2]]; throw $e;`,
  );
  assert.equal(r.status, 1, r.stderr);
  assert.equal(r.stdout, "");
  assert.ok(!r.stderr.includes(secret));
  const parsed = phpDiagnostic(r.stderr);
  assert.equal(parsed.php_exception.exception_class, "PDOException");
  assert.equal(parsed.php_exception.sqlstate, "42S02");
  assert.ok(parsed.php_exception.elapsed_ms >= 0);
});
test("native_php_success_keeps_protocol_stdout_clean", () => {
  const r = native(
    `B4HttpDiagnostic::response(200); echo json_encode(['status'=>200,'headers'=>[],'body'=>base64_encode('{}')]); B4HttpDiagnostic::stage('terminate');`,
  );
  assert.equal(r.status, 0, r.stderr);
  assert.equal(JSON.parse(r.stdout).status, 200);
  assert.equal(phpDiagnostic(r.stderr).php_response_status, 200);
});
test("response_then_termination_failure_remains_distinguishable", () => {
  const r = native(
    `B4HttpDiagnostic::response(200); echo json_encode(['status'=>200]); B4HttpDiagnostic::stage('terminate'); throw new RuntimeException($argv[2]);`,
  );
  assert.equal(r.status, 1, r.stderr);
  const result = phpDiagnostic(r.stderr);
  assert.equal(result.php_response_status, 200);
  assert.equal(result.php_exception.stage, "terminate");
  assert.ok(!r.stderr.includes(secret));
});
test("cloud_mfa_contract_is_http200_not_local202", () => {
  assert.doesNotThrow(() => assertCloudMfaLogin(200, { mfa_required: true }));
  assert.throws(() => assertCloudMfaLogin(202, { mfa_required: true }));
  assert.throws(() => assertCloudMfaLogin(503, null));
  assert.throws(() => assertCloudMfaLogin(200, { mfa_required: false }));
});
test("route_classification_drops_queries_ids_and_unknown_paths", () => {
  assert.equal(
    cloudRoute("/api/v1/cloud/login?secret=" + secret),
    "cloud.login",
  );
  assert.equal(
    cloudRoute("/api/v1/cloud/companies/123/offline?token=" + secret),
    "cloud.offline",
  );
  assert.equal(cloudRoute("/api/" + secret), "other");
});
const result = {
  passed: true,
  checks,
  sql_connections: 0,
  sql_fixtures: 0,
  real_login_reproduced: false,
  historical_failure_http_status_recovered: false,
};
const file = resolve(
  root,
  ".runtime/b4-final-20261226/cloud-diagnostics-directed-" +
    Date.now() +
    ".json",
);
writeFileSync(file, JSON.stringify(result, null, 2), { flag: "wx" });
console.log(JSON.stringify(result));
