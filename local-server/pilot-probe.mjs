import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { request } from "node:https";
import assert from "node:assert/strict";
const m = JSON.parse(
  readFileSync(
    resolve(
      ".runtime/sql-eval6a2-11.4.14-3322/local-network-pilot.private.json",
    ),
    "utf8",
  ),
);
const ca = readFileSync(resolve(m.installation, "tls/ca.pem"));
const login = JSON.parse(readFileSync(m.credentials_file, "utf8"));
const origin = new URL(m.url).origin,
  cookies = {};
function call(path, body) {
  return new Promise((yes, no) => {
    const q = request(
      origin + path,
      {
        ca,
        method: body ? "POST" : "GET",
        headers: {
          Accept: "application/json",
          Origin: origin,
          Cookie: Object.entries(cookies)
            .map(([k, v]) => k + "=" + v)
            .join("; "),
          ...(body
            ? {
                "Content-Type": "application/json",
                "X-XSRF-TOKEN": decodeURIComponent(cookies["XSRF-TOKEN"] ?? ""),
              }
            : {}),
        },
      },
      (r) => {
        for (const c of r.headers["set-cookie"] ?? []) {
          const v = c.split(";")[0],
            i = v.indexOf("=");
          cookies[v.slice(0, i)] = v.slice(i + 1);
        }
        let text = "";
        r.on("data", (b) => (text += b));
        r.on("end", () => yes({ status: r.statusCode, text }));
      },
    );
    q.on("error", no);
    q.setTimeout(30000, () => q.destroy(Error("Pilot request timed out")));
    if (body) q.write(JSON.stringify(body));
    q.end();
  });
}
assert.equal((await call("/local-network")).status, 200);
assert.equal((await call("/api/v1/orders")).status, 403);
assert.equal((await call("/sanctum/csrf-cookie")).status, 204);
assert.equal((await call("/api/v1/auth/login", login)).status, 200);
const r = await call("/api/v1/local-network/manage");
assert.equal(r.status, 200);
assert.ok(Array.isArray(JSON.parse(r.text).events));
assert.equal((await call("/api/v1/local-network/whoami")).status, 403);
console.log(
  JSON.stringify({
    url: m.url,
    validatedCA: true,
    normalLogin: true,
    deviceStillRequired: true,
    history: true,
    physicalPhoneTest: false,
  }),
);
