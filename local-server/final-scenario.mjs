import { readFileSync, writeFileSync, existsSync } from "node:fs";
import { resolve } from "node:path";
import { randomUUID } from "node:crypto";
import assert from "node:assert/strict";
import { systemBoot } from "./boot.mjs";

// Registered synthetic fixture only, through the existing guarded owner console.
export async function finalScenario({
  root,
  p,
  origin,
  ca,
  jar,
  control,
  WebSocket,
}) {
  const file = resolve(root, "final-validation.private.json");
  const s = existsSync(file)
    ? JSON.parse(readFileSync(file, "utf8"))
    : { installation: p.installation, steps: {}, keys: {} };
  assert.equal(s.installation, p.installation);
  const save = () => writeFileSync(file, JSON.stringify(s, null, 2));
  const key = (n) => {
    if (!s.keys[n]) {
      s.keys[n] = randomUUID();
      save();
    }
    return s.keys[n];
  };
  const once = async (n, fn) => {
    if (s.steps[n] !== undefined) return s.steps[n];
    const value = await fn();
    s.steps[n] = value;
    save();
    return value;
  };
  const denied = async (fn) => {
    let rejected = false;
    try {
      await fn();
    } catch {
      rejected = true;
    }
    assert.equal(rejected, true);
  };
  const boot = () =>
    JSON.parse(
      readFileSync(resolve(root, "runtime-boot.private.json"), "utf8"),
    );
  const stable = () => {
    assert.equal(systemBoot(), s.osBoot);
    assert.equal(boot().boot, s.boot);
    assert.equal(control("reboot-clock").allowed, true);
  };
  const j = jar(s.cookies ?? {});
  s.cookies = j.cookies;
  const wsOptions = () => ({
    ca,
    rejectUnauthorized: true,
    origin,
    headers: {
      Cookie: Object.entries(j.cookies)
        .map(([k, v]) => k + "=" + v)
        .join("; "),
    },
  });
  const wss = (revoke = false) =>
    new Promise((yes, no) => {
      const ws = new WebSocket(
        origin.replace("https:", "wss:") + "/lan/events",
        wsOptions(),
      );
      let alive = false;
      const timer = setTimeout(() => {
        ws.terminate();
        no(Error("WSS validation timeout"));
      }, 35000);
      ws.on("error", (e) => {
        clearTimeout(timer);
        no(e);
      });
      ws.on("close", (code) => {
        clearTimeout(timer);
        if (revoke) {
          try {
            assert.equal(code, 4003);
            assert.equal(alive, true);
            yes(true);
          } catch (e) {
            no(e);
          }
        } else if (alive) yes(true);
        else no(Error("WSS closed before heartbeat"));
      });
      ws.on("message", (data) => {
        if (JSON.parse(String(data)).type !== "transport.alive" || alive)
          return;
        alive = true;
        if (revoke) {
          try {
            control("revoke", {
              grant_uuid: s.steps.confirm.result.grant_uuid,
            });
            s.revocationIssued = true;
            save();
          } catch (e) {
            clearTimeout(timer);
            ws.terminate();
            no(e);
          }
        } else ws.close();
      });
    });
  if (process.argv.includes("--final-setup")) {
    const location = control("reboot-fixture");
    const fixture = JSON.parse(readFileSync(location.fixture_file, "utf8"));
    await once("MFA_time", async () => {
      assert.equal(control("reboot-clock").allowed, false);
      const data = {
        initial_time_review: true,
        expected_runtime_boot: boot().boot,
        operation_uuid: key("time"),
        time_checked: true,
        current_password: fixture.owner.password,
        credential: fixture.owner.recovery_codes[0],
      };
      await denied(() =>
        control("reboot-revalidate", {
          ...data,
          operation_uuid: key("badPassword"),
          current_password: "INVALID-TEST",
        }),
      );
      await denied(() =>
        control("reboot-revalidate", {
          ...data,
          operation_uuid: key("badMFA"),
          credential: "INVALID-TEST",
        }),
      );
      assert.equal(control("reboot-clock").allowed, false);
      const result = control("reboot-revalidate", data);
      assert.equal(result.revalidated, true);
      assert.equal(result.grant_deadlines_extended, false);
      assert.deepEqual(control("reboot-revalidate", data), result);
      await denied(() =>
        control("reboot-revalidate", {
          ...data,
          operation_uuid: key("resetHealthyClock"),
        }),
      );
      assert.equal(control("reboot-clock").allowed, true);
      return {
        invalidPasswordDenied: true,
        invalidMFADenied: true,
        passwordMFAPassed: true,
        exactReplay: true,
        healthyClockCannotReset: true,
      };
    });
    if (!s.osBoot) {
      s.osBoot = boot().osBoot;
      s.boot = boot().boot;
      save();
    }
    stable();
    const invite = await once("invite", () =>
      control("invite", { operation_uuid: key("invite") }),
    );
    const f = new URLSearchParams(new URL(invite.url).hash.slice(1));
    const claim = await once("claim", async () => {
      const r = await j.post("/api/v1/local-network/request", {
        id: f.get("invite"),
        installation: p.installation,
        secret: f.get("secret"),
        request_key: key("claim"),
        device_uuid: key("device"),
        name: "SIMULADO FINAL 6-B3",
      });
      assert.equal(r.status, 200);
      return r.data;
    });
    await once("approve", () =>
      control("approve", {
        device_uuid: f.get("invite"),
        revision: 1,
        operation_uuid: key("approve"),
      }),
    );
    await once("complete", async () => {
      assert.equal(
        (
          await j.post("/api/v1/local-network/complete", {
            id: f.get("invite"),
            installation: p.installation,
            claim_secret: claim.claim_secret,
          })
        ).status,
        200,
      );
      return true;
    });
    await once("login", async () => {
      assert.equal(
        (await j.post("/api/v1/auth/login", fixture.users.authorized)).status,
        200,
      );
      assert.equal((await j.call("/api/v1/auth/me")).status, 403);
      return true;
    });
    const proposal = await once("prepare", () =>
      control("prepare", {
        data: {
          operation_uuid: key("grant"),
          user_id: fixture.users.authorized.id,
          device_uuid: f.get("invite"),
          expected_revision: 0,
          seconds: 3600,
          permissions: ["orders.view"],
        },
      }),
    );
    await once("confirm", () =>
      control("confirm", {
        operation_uuid: proposal.operation_uuid,
        payload_hash: proposal.payload_hash,
      }),
    );
    const me = await j.call("/api/v1/auth/me");
    assert.equal(me.status, 200);
    assert.deepEqual(me.data.permissions, ["orders.view"]);
    assert.equal(me.data.local_identity.synchronized, false);
    assert.equal((await j.call("/api/v1/products")).status, 403);
    assert.equal((await j.call("/api/v1/cloud/me")).status, 404);
    await once("HTTPS_WSS", () => wss());
    s.phase = "READY_FOR_OBSERVATION";
    save();
    console.log(
      JSON.stringify({
        phase: s.phase,
        installation: p.installation,
        grant: s.steps.confirm.result,
        MFA: s.steps.MFA_time,
        permissions: ["orders.view"],
        HTTPS_WSS: true,
        frameworkCloudBlocked: true,
      }),
    );
    return;
  }
  stable();
  if (process.argv.includes("--final-observe")) {
    assert.equal(s.phase, "READY_FOR_OBSERVATION");
    const startWall = Date.now(),
      startTick = process.hrtime.bigint();
    const observed = {
      startedUTC: new Date().toISOString(),
      durationRequiredSeconds: 600,
      intervalSeconds: 15,
      samples: [],
    };
    s.observation = observed;
    save();
    do {
      const tick = process.hrtime.bigint(),
        wall = Date.now();
      assert.equal(control("reboot-clock").allowed, true);
      assert.equal((await j.call("/api/v1/auth/me")).status, 200);
      const delta = wall - startWall - Number(tick - startTick) / 1e6;
      assert.ok(
        Math.abs(delta) <= 5000,
        "UTC/monotonic discrepancy; preserve quarantine",
      );
      if (observed.samples.length % 4 === 0) stable();
      observed.samples.push({
        at: new Date(wall).toISOString(),
        elapsedMilliseconds: Number(tick - startTick) / 1e6,
        wallMonotonicDifferenceMilliseconds: delta,
      });
      save();
      if (Number(tick - startTick) / 1e9 >= 600) break;
      await new Promise((r) => setTimeout(r, 15000));
    } while (true);
    observed.completedUTC = new Date().toISOString();
    s.phase = "OBSERVATION_PASSED";
    save();
    console.log(
      JSON.stringify({
        phase: s.phase,
        samples: observed.samples.length,
        elapsedSeconds: observed.samples.at(-1).elapsedMilliseconds / 1000,
        maximumAbsoluteDifferenceMilliseconds: Math.max(
          ...observed.samples.map((v) =>
            Math.abs(v.wallMonotonicDifferenceMilliseconds),
          ),
        ),
      }),
    );
    return;
  }
  if (process.argv.includes("--final-restart-check")) {
    assert.equal(s.phase, "OBSERVATION_PASSED");
    const fixture = JSON.parse(
      readFileSync(resolve(root, "reboot-fixture.private.json"), "utf8"),
    );
    assert.equal(
      (await j.post("/api/v1/auth/login", fixture.users.authorized)).status,
      200,
    );
    assert.equal((await j.call("/api/v1/auth/me")).status, 200);
    await wss();
    s.phase = "RESTART_PASSED";
    save();
    console.log(
      JSON.stringify({
        phase: s.phase,
        sameBoot: true,
        localLogin: true,
        WSS: true,
      }),
    );
    return;
  }
  if (process.argv.includes("--final-revoke")) {
    assert.equal(s.phase, "RESTART_PASSED");
    await wss(true);
    assert.equal((await j.call("/api/v1/auth/me")).status, 403);
    s.phase = "REVOKED_WAITING_RESTART_CHECK";
    save();
    console.log(
      JSON.stringify({
        phase: s.phase,
        HTTPSDenied: true,
        WSSClosed4003: true,
      }),
    );
    return;
  }
  if (process.argv.includes("--final-revoked-check")) {
    assert.equal(s.phase, "REVOKED_WAITING_RESTART_CHECK");
    const fixture = JSON.parse(
      readFileSync(resolve(root, "reboot-fixture.private.json"), "utf8"),
    );
    assert.equal(
      (await j.post("/api/v1/auth/login", fixture.users.authorized)).status,
      200,
    );
    assert.equal((await j.call("/api/v1/auth/me")).status, 403);
    const snapshot = control("reboot-snapshot");
    const grant = snapshot.grants.find(
      (g) => g.public_id === s.steps.confirm.result.grant_uuid,
    );
    assert.ok(grant.revoked_at);
    assert.equal(grant.revision, 2);
    assert.equal(snapshot.sales, 0);
    assert.equal(snapshot.payments, 0);
    s.phase = "FINAL_PASSED_AND_REVOKED";
    s.completedUTC = new Date().toISOString();
    save();
    console.log(
      JSON.stringify({
        phase: s.phase,
        revocationPersisted: true,
        sameBoot: true,
        sales: 0,
        payments: 0,
      }),
    );
    return;
  }
  throw Error("Unknown final validation stage");
}
