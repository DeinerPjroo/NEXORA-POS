import { readFileSync, writeFileSync } from "node:fs";
import { resolve } from "node:path";
import { request } from "node:https";
import { execFileSync } from "node:child_process";
import { WebSocket } from "ws";
import assert from "node:assert/strict";
import { randomBytes } from "node:crypto";
const input = JSON.parse(readFileSync(process.argv[2], "utf8")),
  root = input.root,
  p = JSON.parse(readFileSync(resolve(root, "profile.private.json"), "utf8")),
  origin = "https://127.0.0.1:" + p.network.port,
  ca = readFileSync(resolve(root, "tls/ca.pem"));
function control(action, body = {}) {
  try {
    return JSON.parse(
      execFileSync(
        process.execPath,
        [resolve(import.meta.dirname, "identity-control.mjs"), action, root],
        {
          input: JSON.stringify({ actor_id: input.owner_id, ...body }),
          encoding: "utf8",
          windowsHide: true,
          stdio: ["pipe", "pipe", "pipe"],
          timeout: 45000,
        },
      ),
    );
  } catch {
    throw Error("Private identity command failed: " + action);
  }
}
function jar(saved = {}) {
  const cookies = { ...saved };
  const call = (path, body, csrf = false) =>
    new Promise((yes, no) => {
      const q = request(
        origin + path,
        {
          ca,
          agent: false,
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
                  ...(csrf
                    ? {
                        "X-XSRF-TOKEN": decodeURIComponent(
                          cookies["XSRF-TOKEN"] ?? "",
                        ),
                      }
                    : {}),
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
            yes({ status: r.statusCode, data, text });
          });
        },
      );
      q.on("error", no);
      q.setTimeout(30000, () => q.destroy(Error("Isolated HTTPS timeout")));
      if (body) q.write(JSON.stringify(body));
      q.end();
    });
  return {
    cookies,
    call,
    post: async (path, body) => {
      assert.equal((await call("/sanctum/csrf-cookie")).status, 204);
      return call(path, body, true);
    },
  };
}
assert.equal(control("connectivity").framework_outbound_blocked, true);
if (process.argv.some((arg) => arg.startsWith("--final-"))) {
  const { finalScenario } = await import("./final-scenario.mjs");
  await finalScenario({ root, p, origin, ca, jar, control, WebSocket });
  process.exit(0);
}
if (
  process.argv.includes("--prepare-reboot") ||
  process.argv.includes("--inspect-reboot") ||
  process.argv.includes("--revalidate-reboot")
) {
  const { rebootScenario } = await import("./reboot-scenario.mjs");
  await rebootScenario({ input, root, p, origin, ca, jar, control, WebSocket });
  process.exit(0);
}
if (process.argv.includes("--resume")) {
  const saved = JSON.parse(
    readFileSync(resolve(root, "identity-sessions.private.json"), "utf8"),
  );
  const active = jar(saved.active),
    revoked = jar(saved.revoked);
  assert.equal((await active.call("/api/v1/auth/me")).status, 200);
  const restoredEnrollment = await active.post(
    "/api/v1/local-network/enrollment/status",
    saved.enrollment,
  );
  assert.equal(restoredEnrollment.status, 200);
  assert.equal(restoredEnrollment.data.state, "completed");
  assert.equal((await revoked.call("/api/v1/auth/me")).status, 403);
  assert.equal((await active.post("/api/v1/auth/logout", {})).status, 204);
  assert.equal(
    (await active.post("/api/v1/auth/login", input.login)).status,
    200,
  );
  assert.equal((await active.call("/api/v1/auth/me")).status, 200);
  const receipts = control("status");
  assert.ok(receipts.some((r) => r.state === "confirmed"));
  assert.ok(receipts.some((r) => r.state === "revoked"));
  console.log(
    JSON.stringify({
      persisted: true,
      revokedStillDenied: true,
      loginAfterRestart: true,
    }),
  );
  process.exit(0);
}
control("anchor");
const j = jar();
assert.equal((await j.call("/")).status, 200);
const invite = control("invite", { operation_uuid: crypto.randomUUID() }),
  f = new URLSearchParams(new URL(invite.url).hash.slice(1));
const claim = await j.post("/api/v1/local-network/request", {
  id: f.get("invite"),
  installation: p.installation,
  secret: f.get("secret"),
  request_key: crypto.randomUUID(),
  device_uuid: crypto.randomUUID(),
  name: "SIMULADO runtime B3",
});
assert.equal(claim.status, 200);
control("approve", {
  device_uuid: f.get("invite"),
  revision: 1,
  operation_uuid: crypto.randomUUID(),
});
assert.equal(
  (
    await j.post("/api/v1/local-network/complete", {
      id: f.get("invite"),
      installation: p.installation,
      claim_secret: claim.data.claim_secret,
    })
  ).status,
  200,
);
assert.equal((await j.call("/api/v1/auth/login", input.login)).status, 419);
assert.equal((await j.post("/api/v1/auth/login", input.login)).status, 200);
assert.equal((await j.call("/api/v1/auth/me")).status, 403);
function prepare(user, permissions, revision = 0) {
  return control("prepare", {
    data: {
      operation_uuid: crypto.randomUUID(),
      user_id: user,
      device_uuid: f.get("invite"),
      expected_revision: revision,
      permissions,
      seconds: 3600,
    },
  });
}
function confirm(r) {
  return control("confirm", {
    operation_uuid: r.operation_uuid,
    payload_hash: r.payload_hash,
  });
}
const proposal = prepare(input.employee_id, ["orders.view"]);
assert.equal((await j.call("/api/v1/auth/me")).status, 403);
const received = confirm(proposal);
assert.deepEqual(confirm(proposal), received);
const me = await j.call("/api/v1/auth/me");
assert.equal(me.status, 200);
assert.deepEqual(me.data.permissions, ["orders.view"]);
assert.equal(me.data.local_identity.synchronized, false);
assert.equal((await j.call("/api/v1/cloud/me")).status, 404);
assert.equal((await j.call("/api/v1/products")).status, 403);
const secondary = jar({
  ["NEXORA-LAN-DEVICE"]: j.cookies["NEXORA-LAN-DEVICE"],
});
const revokedGrant = confirm(prepare(input.revoked_id, ["orders.view"]));
assert.equal(
  (await secondary.post("/api/v1/auth/login", input.revoked_login)).status,
  200,
);
assert.equal((await secondary.call("/api/v1/auth/me")).status, 200);
control("revoke", { grant_uuid: revokedGrant.result.grant_uuid });
assert.equal((await secondary.call("/api/v1/auth/me")).status, 403);
confirm(
  prepare(input.owner_id, [
    "branches.manage",
    "team.credentials",
    "orders.view",
  ]),
);
const owner = jar({ "NEXORA-LAN-DEVICE": j.cookies["NEXORA-LAN-DEVICE"] });
assert.equal(
  (await owner.post("/api/v1/auth/login", input.owner_login)).status,
  200,
);
const enrollment = {
  id: crypto.randomUUID(),
  email: input.login.email,
  purpose: "pin",
  claim_secret: randomBytes(32).toString("hex"),
};
assert.equal(
  (await j.post("/api/v1/local-network/enrollment/request", enrollment)).status,
  200,
);
assert.equal(
  (
    await j.post("/api/v1/local-network/enrollment/decide", {
      id: enrollment.id,
      operation_uuid: crypto.randomUUID(),
      action: "approve",
      identity_confirmed: true,
      current_password: input.login.password,
      method: "totp",
    })
  ).status,
  403,
);
const decision = {
  id: enrollment.id,
  operation_uuid: crypto.randomUUID(),
  action: "approve",
  identity_confirmed: true,
  current_password: input.owner_login.password,
  method: "totp",
};
const approval = await owner.post(
  "/api/v1/local-network/enrollment/decide",
  decision,
);
assert.equal(approval.status, 200);
assert.deepEqual(
  (await owner.post("/api/v1/local-network/enrollment/decide", decision)).data,
  approval.data,
);
const completion = {
  id: enrollment.id,
  claim_secret: enrollment.claim_secret,
  current_password: input.login.password,
  pin: "918273",
  method: "totp",
};
const finished = await j.post(
  "/api/v1/local-network/enrollment/complete",
  completion,
);
assert.equal(finished.status, 200);
assert.equal(finished.data.result.business_access_granted, false);
assert.deepEqual(
  (await j.post("/api/v1/local-network/enrollment/complete", completion)).data,
  finished.data,
);
assert.equal((await j.call("/api/v1/auth/me")).status, 401);
confirm(prepare(input.employee_id, ["orders.view"], 2));
await j.post("/api/v1/auth/logout", {});
assert.equal((await j.post("/api/v1/auth/login", input.login)).status, 200);
assert.equal((await j.call("/api/v1/auth/me")).status, 200);
assert.equal(
  (await owner.call("/api/v1/local-network/provisioning")).status,
  200,
);
const ws = await new Promise((yes, no) => {
  const s = new WebSocket("wss://127.0.0.1:" + p.network.port + "/lan/events", {
    ca,
    origin,
    headers: {
      Cookie: Object.entries(j.cookies)
        .map(([k, v]) => k + "=" + v)
        .join("; "),
    },
  });
  s.once("open", () => yes(s));
  s.once("error", no);
});
await new Promise((y) => {
  ws.once("close", y);
  ws.close();
});
writeFileSync(
  resolve(root, "identity-sessions.private.json"),
  JSON.stringify({
    active: j.cookies,
    revoked: secondary.cookies,
    enrollment: { id: enrollment.id, claim_secret: enrollment.claim_secret },
  }),
);
console.log(
  JSON.stringify({
    confirmed: true,
    tls: true,
    wss: true,
    revoked: true,
    csrf: true,
    permissions: true,
    cloudAuthority: false,
  }),
);
