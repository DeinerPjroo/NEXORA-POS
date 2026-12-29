import { request } from "node:https";
import { readFileSync, writeFileSync } from "node:fs";
import { resolve } from "node:path";
import assert from "node:assert/strict";
import { assertCloudMfaLogin } from "./lab-diagnostics.mjs";
import {
  loginGuard,
  loginBudget,
} from "../scripts/lib/b4-login-supervision.mjs";

const c = loginGuard("login-diagnostic");
const chunks = [];
for await (const chunk of process.stdin) chunks.push(chunk);
const input = JSON.parse(Buffer.concat(chunks));
assert.equal(resolve(input.directory), resolve(c.directory));
assert.equal(input.origin, "https://127.0.0.1:5470");
const jar = new Map(),
  results = [];
const began = performance.now();
async function call(stage, method, path, payload, csrf = true) {
  loginBudget(c);
  const body = payload ? JSON.stringify(payload) : "";
  const headers = {
    Accept: "application/json",
    Origin: input.origin,
    Referer: input.origin + "/cloud/ingresar",
  };
  if (jar.size)
    headers.Cookie = [...jar].map(([k, v]) => `${k}=${v}`).join("; ");
  if (body) {
    headers["Content-Type"] = "application/json";
    headers["Content-Length"] = Buffer.byteLength(body);
  }
  if (csrf && jar.has("NEXORA-CLOUD-XSRF"))
    headers["X-XSRF-TOKEN"] = decodeURIComponent(jar.get("NEXORA-CLOUD-XSRF"));
  const start = performance.now();
  return await new Promise((yes, no) => {
    const q = request(
      input.origin + path,
      {
        method,
        headers,
        ca: readFileSync(input.ca),
        rejectUnauthorized: true,
        minVersion: "TLSv1.2",
      },
      (r) => {
        assert.equal(r.socket.authorized, true);
        for (const cookie of r.headers["set-cookie"] ?? []) {
          const pair = cookie.split(";", 1)[0],
            at = pair.indexOf("=");
          jar.set(pair.slice(0, at), pair.slice(at + 1));
        }
        const buffers = [];
        let size = 0;
        r.on("data", (b) => {
          size += b.length;
          if (size > 65536) r.destroy();
          else buffers.push(b);
        });
        r.on("error", no);
        r.on("end", () => {
          results.push({
            stage,
            http_status: r.statusCode,
            elapsed_ms: Math.round(performance.now() - start),
            tls_authorized: true,
          });
          let data = null;
          try {
            data = JSON.parse(Buffer.concat(buffers));
          } catch {}
          yes({ status: r.statusCode, data });
        });
      },
    );
    q.setTimeout(50000, () =>
      q.destroy(
        Object.assign(new Error("Request deadline"), {
          code: "DIAGNOSTIC_TIMEOUT",
        }),
      ),
    );
    q.on("error", no);
    q.end(body);
  });
}
let success = false,
  errorClass = null;
try {
  assert.equal(
    (await call("anonymous_me", "GET", "/api/v1/cloud/me")).status,
    401,
  );
  assert.equal((await call("csrf", "GET", "/api/v1/cloud/csrf")).status, 204);
  const login = await call("login", "POST", "/api/v1/cloud/login", {
    email: input.email,
    password: input.password,
  });
  assertCloudMfaLogin(login.status, login.data);
  assert.equal(
    (await call("csrf_after_login", "GET", "/api/v1/cloud/csrf")).status,
    204,
  );
  const mfa = await call(
    "mfa_challenge",
    "POST",
    "/api/v1/cloud/mfa/challenge",
    { method: "recovery", credential: input.credential },
  );
  assert.equal(mfa.status, 200);
  assert.equal(typeof mfa.data?.data?.id, "number");
  assert.equal(
    (await call("authenticated_me", "GET", "/api/v1/cloud/me")).status,
    200,
  );
  assert.equal(
    (
      await call(
        "csrf_negative",
        "POST",
        "/api/v1/cloud/mfa/challenge",
        { method: "recovery", credential: "SIMULADO-INVALID" },
        false,
      )
    ).status,
    419,
  );
  success = true;
} catch (e) {
  errorClass = /^[A-Za-z]+$/.test(e.name ?? "") ? e.name : "Error";
} finally {
  writeFileSync(
    resolve(c.directory, "client-result.json"),
    JSON.stringify(
      {
        success,
        results,
        elapsed_ms: Math.round(performance.now() - began),
        error_class: errorClass,
        no_browser: true,
        no_financial_authority: true,
      },
      null,
      2,
    ),
  );
  jar.clear();
}
process.exitCode = success ? 0 : 1;
