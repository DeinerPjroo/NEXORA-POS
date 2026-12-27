import { readFileSync, writeFileSync, existsSync } from "node:fs";
import { resolve } from "node:path";
import { execFileSync } from "node:child_process";
import assert from "node:assert/strict";
import { b4Budget } from "./lib/b4-stabilization-budget.mjs";
const root = resolve(import.meta.dirname, ".."),
  lab = resolve(root, ".runtime/b4-final-20261226");
const source = (path) => readFileSync(resolve(root, path), "utf8");
const csrf = JSON.parse(
  readFileSync(resolve(lab, "csrf-directed-result.json"), "utf8"),
);
const tls = JSON.parse(
  readFileSync(resolve(lab, "tls-directed-result.json"), "utf8"),
);
assert(csrf.passed && csrf.cases.length === 4 && tls.passed);
const routes = source("backend/routes/api.php");
for (const endpoint of [
  "auth/mfa/setup",
  "auth/mfa/enable",
  "auth/mfa/challenge",
])
  assert(routes.includes(endpoint));
assert(
  source("local-server/lab-http.mjs").includes(
    "delete childEnv.NEXORA_OFFLINE_FINANCIAL_TEST",
  ),
);
assert(
  source("backend/app/Domains/Cloud/OfflineOperationalContext.php").includes(
    "forEmployee(self::$actor)",
  ),
);
assert(
  source("local-server/lab-financial.mjs").includes("newly packaged fixture"),
);
assert(
  source("backend/tests/Feature/CloudCommercialExchangeTest.php").includes(
    "'../.runtime/'.basename($dir)",
  ),
);
const csrfSource = execFileSync(
  "git",
  ["show", "7fea80b:backend/app/Http/Middleware/CloudRequestForgery.php"],
  { cwd: root, encoding: "utf8" },
);
assert.equal(
  csrfSource.replaceAll("\r\n", "\n"),
  source("backend/app/Http/Middleware/CloudRequestForgery.php").replaceAll(
    "\r\n",
    "\n",
  ),
);
const php = String.raw`require $argv[1].'/backend/vendor/autoload.php';$g=new \PragmaRX\Google2FA\Google2FA;$s=$g->generateSecretKey(32);$c=$g->getCurrentOtp($s);$v=$g->verifyKeyNewer($s,$c,-1,1,intdiv(time(),30));if(!is_int($v)||$g->verifyKeyNewer($s,$c,$v,1,intdiv(time(),30))!==false)exit(1);echo 'passed';`;
assert.equal(
  execFileSync("C:/xampp/php/php.exe", ["-r", php, root], {
    encoding: "utf8",
    windowsHide: true,
    timeout: 20000,
  }),
  "passed",
);
assert(existsSync(resolve(lab, "profile-tls-check")));
b4Budget("attempt5-light-prerequisites", 168 * 1024 ** 2);
const result = {
  passed: true,
  scope: "light prerequisites, not integrated acceptance",
  previous_ca_and_csrf_evidence_reused: true,
  csrf_source_unchanged: true,
  existing_totp_library_and_replay_check: true,
  local_mfa_routes_present: true,
  financial_http_scope_removed: true,
  live_runtime_snapshot_required: true,
  relative_cache_paths: true,
  requires_fresh_packaged_guards: true,
  at: new Date().toISOString(),
};
writeFileSync(
  resolve(lab, "attempt5-prerequisites.json"),
  JSON.stringify(result, null, 2),
);
console.log(JSON.stringify(result));
