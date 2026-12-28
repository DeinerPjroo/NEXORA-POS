import { appendFileSync } from "node:fs";
import assert from "node:assert/strict";

const stages = new Set([
  "startup",
  "config",
  "supervision",
  "bootstrap",
  "input",
  "kernel_bootstrap",
  "sandbox",
  "kernel_handle",
  "response",
  "terminate",
]);
export function phpDiagnostic(stderr) {
  let last = null,
    exception = null,
    responseStatus = null;
  for (const line of stderr.split(/\r?\n/)) {
    if (!line.startsWith("NEXORA_B4_DIAG ")) continue;
    try {
      const raw = JSON.parse(line.slice(15));
      if (
        raw.version !== 1 ||
        !stages.has(raw.stage) ||
        !["stage", "exception", "response", "fatal"].includes(raw.event)
      )
        continue;
      const safe = { event: raw.event, stage: raw.stage };
      if (Number.isSafeInteger(raw.elapsed_ms) && raw.elapsed_ms >= 0)
        safe.elapsed_ms = raw.elapsed_ms;
      if (
        typeof raw.exception_class === "string" &&
        /^[A-Za-z_][A-Za-z0-9_\\]{0,159}$/.test(raw.exception_class)
      )
        safe.exception_class = raw.exception_class;
      if (
        typeof raw.exception_code === "string" &&
        /^[A-Z0-9_]{1,12}$/.test(raw.exception_code)
      )
        safe.exception_code = raw.exception_code;
      if (
        typeof raw.sqlstate === "string" &&
        /^[A-Z0-9]{5}$/.test(raw.sqlstate)
      )
        safe.sqlstate = raw.sqlstate;
      if (
        Number.isInteger(raw.http_status) &&
        raw.http_status >= 100 &&
        raw.http_status <= 599
      )
        safe.http_status = raw.http_status;
      if (Number.isInteger(raw.php_error_type))
        safe.php_error_type = raw.php_error_type;
      if (safe.http_status !== undefined) responseStatus = safe.http_status;
      last = safe;
      if (raw.event === "exception" || raw.event === "fatal")
        exception ??= safe;
    } catch {
      /* Unclassified stderr is never persisted. */
    }
  }
  return {
    last_php_event: last,
    php_exception: exception,
    php_response_status: responseStatus,
  };
}
export function cloudRoute(url) {
  const p = url.split("?")[0];
  const fixed = {
    "/api/v1/cloud/me": "cloud.me",
    "/api/v1/cloud/csrf": "cloud.csrf",
    "/api/v1/cloud/login": "cloud.login",
    "/api/v1/cloud/mfa/challenge": "cloud.mfa.challenge",
  };
  return (
    fixed[p] ??
    (/^\/api\/v1\/cloud\/companies\/\d+\/offline(?:\/|$)/.test(p)
      ? "cloud.offline"
      : "other")
  );
}
export function writeLabDiagnostic(file, record) {
  try {
    appendFileSync(file, JSON.stringify(record) + "\n");
  } catch {
    process.stderr.write("B4 diagnostic evidence write failed\n");
  }
}
export function assertCloudMfaLogin(status, body) {
  assert.equal(status, 200, "Cloud login must return HTTP200 before MFA");
  assert.equal(body?.mfa_required, true, "Cloud MFA challenge was not issued");
}
