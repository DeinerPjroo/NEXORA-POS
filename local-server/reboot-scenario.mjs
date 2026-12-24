import { readFileSync, writeFileSync, existsSync } from "node:fs";
import { resolve } from "node:path";
import { randomUUID, randomBytes } from "node:crypto";
import assert from "node:assert/strict";

export async function rebootScenario({
  input,
  root,
  p,
  origin,
  ca,
  jar,
  control,
  WebSocket,
}) {
  const file = resolve(root, "reboot-session.private.json");
  const save = () => writeFileSync(file, JSON.stringify(state, null, 2));
  let state = existsSync(file)
    ? JSON.parse(readFileSync(file, "utf8"))
    : {
        installation: p.installation,
        steps: {},
        keys: {},
        secrets: {},
        cookies: {},
      };
  assert.equal(state.installation, p.installation);
  const key = (name) => {
    if (!state.keys[name]) {
      state.keys[name] = randomUUID();
      save();
    }
    return state.keys[name];
  };
  const secret = (name) => {
    if (!state.secrets[name]) {
      state.secrets[name] = randomBytes(32).toString("hex");
      save();
    }
    return state.secrets[name];
  };
  const once = async (name, fn) => {
    if (state.steps[name] !== undefined) return state.steps[name];
    const result = await fn();
    state.steps[name] = result ?? true;
    save();
    return result;
  };
  const deviceCookie = "NEXORA-LAN-DEVICE";
  const makeJar = (name) => {
    const j = jar(
      state.cookies[name] ??
        (state.cookies.pair
          ? { [deviceCookie]: state.cookies.pair[deviceCookie] }
          : {}),
    );
    state.cookies[name] = j.cookies;
    return j;
  };
  const requireStatus = (result, status, label) => {
    assert.equal(result.status, status, label);
    return result.data;
  };
  const wsCheck = async (j) => {
    await new Promise((yes, no) => {
      const ws = new WebSocket(
        origin.replace("https:", "wss:") + "/lan/events",
        {
          ca,
          rejectUnauthorized: true,
          origin,
          headers: {
            Cookie: Object.entries(j.cookies)
              .map(([k, v]) => k + "=" + v)
              .join("; "),
          },
        },
      );
      const timer = setTimeout(() => {
        ws.terminate();
        no(Error("WSS heartbeat timeout"));
      }, 15000);
      ws.on("error", no);
      ws.on("message", (data) => {
        if (JSON.parse(String(data)).type === "transport.alive") {
          clearTimeout(timer);
          ws.once("close", yes);
          ws.close();
        }
      });
    });
    return true;
  };
  if (process.argv.includes("--prepare-reboot")) {
    const fixture = control("reboot-fixture");
    const f = JSON.parse(readFileSync(fixture.fixture_file, "utf8"));
    await once("initialAnchor", () => control("anchor"));
    assert.equal(control("reboot-clock").allowed, true);
    const pair = makeJar("pair");
    const invite = await once("invite", () =>
      control("invite", { operation_uuid: key("invite") }),
    );
    const fields = new URLSearchParams(new URL(invite.url).hash.slice(1));
    const claim = await once("claim", async () =>
      requireStatus(
        await pair.post("/api/v1/local-network/request", {
          id: fields.get("invite"),
          installation: p.installation,
          secret: fields.get("secret"),
          request_key: key("claim"),
          device_uuid: key("device"),
          name: "SIMULADO Windows reboot device",
        }),
        200,
        "claim",
      ),
    );
    await once("approveDevice", () =>
      control("approve", {
        device_uuid: fields.get("invite"),
        revision: 1,
        operation_uuid: key("deviceApprove"),
      }),
    );
    await once("completeDevice", async () =>
      requireStatus(
        await pair.post("/api/v1/local-network/complete", {
          id: fields.get("invite"),
          installation: p.installation,
          claim_secret: claim.claim_secret,
        }),
        200,
        "complete device",
      ),
    );
    async function grant(user, permissions, revision, seconds, tag) {
      const proposal = await once(tag + "Prepare", () =>
        control("prepare", {
          data: {
            operation_uuid: key(tag),
            user_id: user,
            device_uuid: fields.get("invite"),
            expected_revision: revision,
            seconds,
            permissions,
          },
        }),
      );
      return once(tag + "Confirm", () =>
        control("confirm", {
          operation_uuid: proposal.operation_uuid,
          payload_hash: proposal.payload_hash,
        }),
      );
    }
    await grant(f.users.expired.id, ["orders.view"], 0, 60, "expiredGrant");
    await grant(
      f.owner.id,
      ["orders.view", "branches.manage", "team.credentials"],
      0,
      3600,
      "ownerGrant",
    );
    await grant(
      f.users.authorized.id,
      ["orders.view"],
      0,
      3600,
      "originalActive",
    );
    const revokedGrant = await grant(
      f.users.revoked.id,
      ["orders.view"],
      0,
      3600,
      "revokedGrant",
    );
    const owner = makeJar("owner");
    await once("ownerPassword", async () =>
      requireStatus(
        await owner.post("/api/v1/auth/login", {
          email: f.owner.email,
          password: f.owner.password,
        }),
        202,
        "owner MFA challenge",
      ),
    );
    await once("ownerMFA", async () =>
      requireStatus(
        await owner.post("/api/v1/auth/mfa/challenge", {
          method: "recovery",
          credential: f.owner.recovery_codes[0],
        }),
        200,
        "owner MFA",
      ),
    );
    const active = makeJar("authorized");
    await once("activeLogin", async () =>
      requireStatus(
        await active.post("/api/v1/auth/login", f.users.authorized),
        200,
        "active login",
      ),
    );
    await once("activeAccess", async () =>
      requireStatus(
        await active.call("/api/v1/auth/me"),
        200,
        "active authorization",
      ),
    );
    const requested = await once("enrollmentRequested", async () =>
      requireStatus(
        await active.post("/api/v1/local-network/enrollment/request", {
          id: key("completedEnrollment"),
          email: f.users.authorized.email,
          purpose: "pin",
          claim_secret: secret("completedEnrollment"),
        }),
        200,
        "assisted request",
      ),
    );
    await once("enrollmentApproved", async () =>
      requireStatus(
        await owner.post("/api/v1/local-network/enrollment/decide", {
          id: requested.id,
          operation_uuid: key("enrollmentApproval"),
          action: "approve",
          identity_confirmed: true,
          current_password: f.owner.password,
          method: "recovery",
          credential: f.owner.recovery_codes[1],
        }),
        200,
        "assisted approval",
      ),
    );
    await once("enrollmentCompleted", async () =>
      requireStatus(
        await active.post("/api/v1/local-network/enrollment/complete", {
          id: requested.id,
          claim_secret: secret("completedEnrollment"),
          current_password: f.users.authorized.password,
          pin: f.new_pin,
          method: "totp",
        }),
        200,
        "private PIN recovery",
      ),
    );
    await once("previousSessionInvalid", async () => {
      requireStatus(
        await active.call("/api/v1/auth/me"),
        401,
        "old session invalidated",
      );
      return true;
    });
    await grant(
      f.users.authorized.id,
      ["orders.view"],
      2,
      3600,
      "reissuedActive",
    );
    await once("activeFreshLogin", async () =>
      requireStatus(
        await active.post("/api/v1/auth/login", f.users.authorized),
        200,
        "active fresh login",
      ),
    );
    await once("activeFreshAccess", async () =>
      requireStatus(
        await active.call("/api/v1/auth/me"),
        200,
        "active reauthorized",
      ),
    );
    const revoked = makeJar("revoked");
    await once("revokedLogin", async () =>
      requireStatus(
        await revoked.post("/api/v1/auth/login", f.users.revoked),
        200,
        "revoked fixture login",
      ),
    );
    await once("beforeRevocationAccess", async () =>
      requireStatus(
        await revoked.call("/api/v1/auth/me"),
        200,
        "before revocation",
      ),
    );
    await once("revoke", () =>
      control("revoke", { grant_uuid: revokedGrant.result.grant_uuid }),
    );
    await once("revokedRejected", async () => {
      requireStatus(
        await revoked.call("/api/v1/auth/me"),
        403,
        "revoked rejected",
      );
      return true;
    });
    for (const [kind, action, codeIndex] of [
      ["approved", "approve", 2],
      ["revoked", "revoke", 3],
    ]) {
      const r = await once(kind + "Request", async () =>
        requireStatus(
          await active.post("/api/v1/local-network/enrollment/request", {
            id: key(kind + "Request"),
            email: f.users.authorized.email,
            purpose: "sessions",
            claim_secret: secret(kind + "Request"),
          }),
          200,
          kind + " request",
        ),
      );
      await once(kind + "Decision", async () =>
        requireStatus(
          await owner.post("/api/v1/local-network/enrollment/decide", {
            id: r.id,
            operation_uuid: key(kind + "Decision"),
            action,
            identity_confirmed: true,
            current_password: f.owner.password,
            method: "recovery",
            credential: f.owner.recovery_codes[codeIndex],
          }),
          200,
          kind + " decision",
        ),
      );
    }
    const expired = makeJar("expired");
    await once("expiredLogin", async () =>
      requireStatus(
        await expired.post("/api/v1/auth/login", f.users.expired),
        200,
        "expired fixture login",
      ),
    );
    const expires =
      control("reboot-snapshot").grants.find(
        (g) => g.user_id === f.users.expired.id,
      ).expires_epoch * 1000;
    while (Date.now() <= expires)
      await new Promise((r) =>
        setTimeout(r, Math.min(10000, expires - Date.now() + 100)),
      );
    await once("expiredRejected", async () => {
      requireStatus(
        await expired.call("/api/v1/auth/me"),
        403,
        "natural expiry rejected",
      );
      return true;
    });
    await once("verifiedWSS", () => wsCheck(active));
    assert.equal(control("connectivity").framework_outbound_blocked, true);
    state.phase = "PREFLIGHT_PASSED";
    save();
    console.log(
      JSON.stringify({
        preflight: true,
        installation: p.installation,
        authorized: true,
        revokedRejected: true,
        naturalExpiryRejected: true,
        assistedRecoveryDurable: true,
        ownerMFA: true,
        WSS: true,
        cloudHTTPBlocked: true,
        clockChanged: false,
      }),
    );
    return;
  }
  const cpFile = resolve(root, "reboot-checkpoint.private.json");
  const cp = JSON.parse(readFileSync(cpFile, "utf8"));
  const live = JSON.parse(
    readFileSync(resolve(root, "runtime-boot.private.json"), "utf8"),
  );
  assert.notEqual(
    live.osBoot,
    cp.boot.osBoot,
    "Windows must actually reboot; process restart is insufficient",
  );
  assert.notEqual(live.boot, cp.boot.boot);
  const before = control("reboot-snapshot");
  const reportFile = resolve(root, "reboot-after-inspection.private.json");
  if (process.argv.includes("--inspect-reboot")) {
    assert.deepEqual(
      before.tables,
      cp.snapshot.tables,
      "Persistent credential/authorization/session hashes must match before HTTP validation",
    );
    assert.deepEqual(before.credentials, cp.snapshot.credentials);
    const clock = control("reboot-clock");
    assert.equal(clock.allowed, false);
    assert.equal(clock.status, 423);
    assert.equal(clock.clock.quarantined, 1);
    const previousSessions = {};
    for (const kind of ["authorized", "revoked", "expired"]) {
      const result = await jar(state.cookies[kind]).call("/api/v1/auth/me");
      assert.ok(
        [401, 423].includes(result.status),
        "Old sessions must not bypass new OS boot quarantine",
      );
      previousSessions[kind] = result.status;
    }
    const report = {
      phase: "WAITING_EXPLICIT_OWNER_TIME_REVALIDATION",
      osBootChanged: true,
      bootUUIDChanged: true,
      persistentHashesEqual: true,
      credentialsPersisted: true,
      quarantine: clock,
      previousSessions,
      at: new Date().toISOString(),
    };
    writeFileSync(reportFile, JSON.stringify(report, null, 2));
    console.log(JSON.stringify(report));
    return;
  }
  assert.ok(
    process.argv.includes("--time-confirmed"),
    "Explicit time confirmation required; no automatic anchor",
  );
  const report = JSON.parse(readFileSync(reportFile, "utf8"));
  assert.equal(report.phase, "WAITING_EXPLICIT_OWNER_TIME_REVALIDATION");
  const f = JSON.parse(
    readFileSync(resolve(root, "reboot-fixture.private.json"), "utf8"),
  );
  const data = {
    previous_boot: cp.boot.boot,
    time_checked: true,
    current_password: f.owner.password,
    credential: f.owner.recovery_codes[4],
  };
  const result = control("reboot-revalidate", {
    ...data,
    operation_uuid: key("bootRevalidation"),
  });
  assert.equal(result.revalidated, true);
  assert.equal(result.grant_deadlines_extended, false);
  assert.equal(control("reboot-clock").allowed, true);
  const after = control("reboot-snapshot");
  assert.deepEqual(
    after.tables.local_identity_grants,
    cp.snapshot.tables.local_identity_grants,
    "No grant expiry or revocation may change during revalidation",
  );
  assert.deepEqual(after.credentials, cp.snapshot.credentials);
  const previous = await jar(state.cookies.authorized).call("/api/v1/auth/me");
  assert.ok([200, 401].includes(previous.status));
  for (const kind of ["authorized", "revoked", "expired"]) {
    const fresh = jar({ [deviceCookie]: state.cookies.pair[deviceCookie] });
    requireStatus(
      await fresh.post("/api/v1/auth/login", f.users[kind]),
      200,
      "fresh credential login",
    );
    const response = await fresh.call("/api/v1/auth/me");
    requireStatus(
      response,
      kind === "authorized" ? 200 : 403,
      kind + " post boot authorization",
    );
    if (kind === "authorized") {
      assert.deepEqual(response.data.permissions, ["orders.view"]);
      await wsCheck(fresh);
    }
  }
  assert.equal(control("connectivity").framework_outbound_blocked, true);
  const final = {
    phase: "POST_BOOT_CORE_PASSED",
    actualWindowsReboot: true,
    revalidatedWithOwnerMFA: true,
    grantDeadlinesUnchanged: true,
    revocationsPersisted: true,
    expiredRejected: true,
    oldActiveSessionStatus: previous.status,
    localLogin: true,
    HTTPS_WSS: true,
    cloudHTTPBlocked: true,
    at: new Date().toISOString(),
  };
  writeFileSync(
    resolve(root, "reboot-after-revalidation.private.json"),
    JSON.stringify(final, null, 2),
  );
  console.log(JSON.stringify(final));
}
