import { readFileSync, writeFileSync } from "node:fs";
import { resolve } from "node:path";
import { request } from "node:https";
import { request as plain } from "node:http";
import { WebSocket } from "ws";
import assert from "node:assert/strict";
const input = JSON.parse(readFileSync(process.argv[2], "utf8")),
  root = input.root,
  p = JSON.parse(readFileSync(resolve(root, "profile.private.json"), "utf8")),
  base = "https://127.0.0.1:" + p.network.port,
  ca = readFileSync(resolve(root, "tls/ca.pem"));
function jar(initial = {}) {
  const cookies = { ...initial };
  async function call(path, body) {
    return await new Promise((yes, no) => {
      const q = request(
        base + path,
        {
          method: body ? "POST" : "GET",
          ca,
          agent: false,
          headers: {
            Accept: "application/json",
            Origin: base,
            Cookie: Object.entries(cookies)
              .map(([k, v]) => k + "=" + v)
              .join("; "),
            ...(body
              ? {
                  "Content-Type": "application/json",
                  "X-XSRF-TOKEN": decodeURIComponent(
                    cookies["XSRF-TOKEN"] ?? "",
                  ),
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
          r.on("end", () => {
            let data;
            try {
              data = JSON.parse(text);
            } catch {
              data = {};
            }
            yes({ status: r.statusCode, data, text, headers: r.headers });
          });
        },
      );
      q.on("error", no);
      q.setTimeout(25000, () => q.destroy(Error("HTTPS request timed out")));
      if (body) q.write(JSON.stringify(body));
      q.end();
    });
  }
  return {
    cookies,
    call,
    post: async (path, body) => {
      assert.equal((await call("/sanctum/csrf-cookie")).status, 204);
      return call(path, body);
    },
  };
}
const j = jar();
if (process.argv.includes("--resume")) {
  const saved = JSON.parse(
    readFileSync(resolve(root, "reconnect-session.private.json"), "utf8"),
  );
  assert.equal(
    (await jar(saved).call("/api/v1/local-network/whoami")).status,
    200,
  );
  console.log(JSON.stringify({ reconnected: true }));
  process.exit(0);
}
assert.equal((await j.call("/local-network/manage")).status, 200);
assert.equal((await j.call("/api/v1/orders?branch_id=1")).status, 403);
assert.equal((await j.call("/api/v1/auth/login", input.login)).status, 419);
assert.equal((await j.post("/api/v1/auth/login", input.login)).status, 200);
const admin = j;
const inv = async () => {
  const key = crypto.randomUUID(),
    body = { idempotency_key: key };
  const a = await admin.post("/api/v1/local-network/invites", body);
  assert.equal(a.status, 200, a.text);
  const again = await admin.post("/api/v1/local-network/invites", body);
  assert.equal(again.data.url, a.data.url);
  assert.ok(a.data.qr.startsWith("data:image/svg+xml;base64,"));
  return a.data;
};
async function enroll(device) {
  const i = await inv(),
    f = new URL(i.url).hash.slice(1),
    v = new URLSearchParams(f);
  assert.equal(new URL(i.url).protocol, "https:");
  const body = {
    id: v.get("invite"),
    installation: p.installation,
    secret: v.get("secret"),
    request_key: crypto.randomUUID(),
    device_uuid: crypto.randomUUID(),
    name: "SIMULADO Chrome LAN",
  };
  assert.equal(
    (
      await device.post("/api/v1/local-network/request", {
        ...body,
        installation: crypto.randomUUID(),
      })
    ).status,
    404,
  );
  const r = await device.post("/api/v1/local-network/request", body);
  assert.equal(r.status, 200, r.text);
  assert.equal(
    (await device.post("/api/v1/local-network/request", body)).data
      .claim_secret,
    r.data.claim_secret,
  );
  assert.equal(
    (
      await device.post("/api/v1/local-network/request", {
        ...body,
        request_key: crypto.randomUUID(),
      })
    ).status,
    409,
  );
  const listed = await admin.call("/api/v1/local-network/manage"),
    row = listed.data.links.find((l) => l.public_id === body.id);
  const approved = await admin.post("/api/v1/local-network/change", {
    id: row.public_id,
    revision: row.revision,
    action: "approve",
    idempotency_key: crypto.randomUUID(),
  });
  assert.equal(approved.status, 200, approved.text);
  const claim = {
    id: body.id,
    installation: p.installation,
    claim_secret: r.data.claim_secret,
  };
  const complete = await device.post("/api/v1/local-network/complete", claim);
  assert.equal(complete.status, 200, complete.text);
  assert.ok(
    (complete.headers["set-cookie"] ?? []).some(
      (c) =>
        c.startsWith("NEXORA-LAN-DEVICE=") &&
        /HttpOnly/i.test(c) &&
        /Secure/i.test(c),
    ),
  );
  assert.equal(
    (await device.post("/api/v1/local-network/complete", claim)).status,
    409,
  );
  return body.id;
}
const device = jar(),
  id = await enroll(device);
assert.equal((await device.call("/api/v1/orders?branch_id=1")).status, 401);
assert.equal(
  (await device.post("/api/v1/auth/login", input.login)).status,
  200,
);
assert.equal((await device.call("/api/v1/local-network/whoami")).status, 200);
const context = await device.call("/api/v1/operations/context");
assert.equal(context.status, 200, context.text);
assert.equal(context.data.branches.length, 1);
assert.equal(context.data.branches[0].id, input.branch);
const foreign = jar();
assert.equal(
  (await foreign.post("/api/v1/auth/login", input.peerLogin)).status,
  200,
);
assert.equal((await foreign.call("/api/v1/local-network/manage")).status, 403);
const direct = await new Promise((yes, no) => {
  const q = plain(
    {
      host: "127.0.0.1",
      port: p.backend,
      path: "/api/v1/local-network/manage",
      headers: { Accept: "application/json" },
    },
    (r) => {
      r.resume();
      yes(r.statusCode);
    },
  );
  q.on("error", no);
  q.end();
});
assert.equal(direct, 403);
const ws = new WebSocket("wss://127.0.0.1:" + p.network.port + "/lan/events", {
  ca,
  headers: {
    Origin: base,
    Cookie: Object.entries(device.cookies)
      .map(([k, v]) => k + "=" + v)
      .join("; "),
  },
});
await new Promise((yes, no) => {
  ws.once("message", yes);
  ws.once("error", no);
});
const closed = new Promise((yes, no) => {
  const t = setTimeout(() => no(Error("Revoked WSS did not close")), 15000);
  ws.once("close", (code) => {
    clearTimeout(t);
    yes(code);
  });
});
const rows = (await admin.call("/api/v1/local-network/manage")).data.links,
  r = rows.find((l) => l.public_id === id);
assert.equal(
  (
    await admin.post("/api/v1/local-network/change", {
      id,
      revision: r.revision,
      action: "revoke",
      idempotency_key: crypto.randomUUID(),
    })
  ).status,
  200,
);
assert.equal(await closed, 4003);
assert.equal((await device.call("/api/v1/local-network/whoami")).status, 403);
const fresh = jar();
await enroll(fresh);
assert.equal((await fresh.post("/api/v1/auth/login", input.login)).status, 200);
writeFileSync(
  resolve(root, "reconnect-session.private.json"),
  JSON.stringify(fresh.cookies),
);
console.log(
  JSON.stringify({
    normalLogin: true,
    csrfEnforced: true,
    tlsVerified: true,
    pairing: true,
    reuseRejected: true,
    deviceDoesNotGrantUserAccess: true,
    scopes: true,
    revokedWss: true,
    directBackendDenied: true,
  }),
);
