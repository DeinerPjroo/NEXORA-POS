// Directed native test client. Secrets come from a private input file, never arguments.
import { readFileSync } from "node:fs";
import assert from "node:assert/strict";
import { request } from "node:http";
const input = JSON.parse(readFileSync(process.argv[2], "utf8")),
  base = `http://127.0.0.1:${input.http}`;
let cookies = {};
async function call(path, options = {}) {
  const response = await fetch(base + path, {
    ...options,
    headers: {
      Accept: "application/json",
      Origin: base,
      Cookie: Object.entries(cookies)
        .map(([k, v]) => k + "=" + v)
        .join("; "),
      ...options.headers,
    },
    signal: AbortSignal.timeout(30000),
  });
  for (const item of response.headers.getSetCookie()) {
    const [kv] = item.split(";");
    const n = kv.indexOf("=");
    cookies[kv.slice(0, n)] = kv.slice(n + 1);
  }
  return response;
}
assert.equal((await call("/")).status, 200);
assert.equal((await call("/api/v1/auth/me")).status, 401);
assert.equal(
  (
    await call("/api/v1/auth/login", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(input.login),
    })
  ).status,
  419,
);
assert.equal((await call("/sanctum/csrf-cookie")).status, 204);
const login = await call("/api/v1/auth/login", {
  method: "POST",
  headers: {
    "Content-Type": "application/json",
    "X-XSRF-TOKEN": decodeURIComponent(cookies["XSRF-TOKEN"]),
  },
  body: JSON.stringify(input.login),
});
assert.equal(login.status, 200);
const me = await call("/api/v1/auth/me");
assert.equal(me.status, 200);
assert.equal((await me.json()).company.id, input.tenant);
const privateFile = await call("/environment.private.json");
assert.ok(!(await privateFile.text()).includes(input.sqlPassword));
const forbidden = await new Promise((yes, no) => {
  const req = request(
    base + "/",
    { headers: { Host: "other.example" } },
    (res) => {
      res.resume();
      yes(res.statusCode);
    },
  );
  req.on("error", no);
  req.end();
});
assert.equal(forbidden, 421);
console.log(
  JSON.stringify({
    normalLogin: true,
    csrfEnforced: true,
    unauthorized401: true,
    privateFilesNotExposed: true,
    hostRejected: true,
    clientExitedIndependently: true,
  }),
);
