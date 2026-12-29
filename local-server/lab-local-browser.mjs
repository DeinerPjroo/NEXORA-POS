import { supervision } from "../scripts/lib/b4-supervision.mjs";
import { firefox } from "../frontend/node_modules/playwright/index.mjs";
import {
  readFileSync,
  writeFileSync,
  appendFileSync,
  mkdirSync,
} from "node:fs";
import { resolve } from "node:path";
import { execFileSync } from "node:child_process";
import { request } from "node:https";
import { X509Certificate } from "node:crypto";
import assert from "node:assert/strict";
import { b4Budget } from "../scripts/lib/b4-stabilization-budget.mjs";
const input = JSON.parse(readFileSync(process.argv[2], "utf8"));
const p = JSON.parse(
  readFileSync(resolve(input.root, "profile.private.json"), "utf8"),
);
const origin = `https://127.0.0.1:${p.network.port}`,
  ca = readFileSync(resolve(input.root, "tls/ca.pem"));
const offline = process.argv.includes("--offline");
const userId = input.user_id ?? input.owner_id;
if ([7, 8, 9, 10].includes(input.attempt))
  assert.notEqual(input.owner_id, userId);
const securityStage = (check, value = true) =>
  appendFileSync(
    resolve(input.root, "b4-security-stages.private.jsonl"),
    JSON.stringify({ at: new Date().toISOString(), check, value }) + "\n",
  );
const cookies = offline
  ? JSON.parse(
      readFileSync(
        resolve(input.root, "b4-browser-session.private.json"),
        "utf8",
      ),
    )
  : {};
const control = (action, data = {}, actorId = input.owner_id) =>
  JSON.parse(
    execFileSync(
      process.execPath,
      [
        resolve(import.meta.dirname, "identity-control.mjs"),
        action,
        input.root,
      ],
      {
        input: JSON.stringify({ actor_id: actorId, ...data }),
        encoding: "utf8",
        timeout: 45000,
        windowsHide: true,
      },
    ),
  );
function call(path, body, csrf = true, jar = cookies) {
  return new Promise((yes, no) => {
    const q = request(
      origin + path,
      {
        ca,
        agent: false,
        method: body ? "POST" : "GET",
        headers: {
          Accept: "application/json",
          Origin: origin,
          Cookie: Object.entries(jar)
            .map(([k, v]) => k + "=" + v)
            .join("; "),
          ...(body
            ? {
                "Content-Type": "application/json",
                ...(csrf
                  ? {
                      "X-XSRF-TOKEN": decodeURIComponent(
                        jar["XSRF-TOKEN"] ?? "",
                      ),
                    }
                  : {}),
              }
            : {}),
        },
      },
      (r) => {
        for (const c of r.headers["set-cookie"] ?? []) {
          const pair = c.split(";")[0],
            i = pair.indexOf("=");
          jar[pair.slice(0, i)] = pair.slice(i + 1);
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
          yes({ status: r.statusCode, data });
        });
      },
    );
    q.on("error", no);
    q.setTimeout(30000, () => q.destroy(Error("Local HTTPS timeout")));
    if (body) q.write(JSON.stringify(body));
    q.end();
  });
}
if (!offline) {
  assert.equal((await call("/sanctum/csrf-cookie")).status, 204);
  assert.equal((await call("/api/v1/local-commercial/status")).status, 403);
  const invitation = control("invite", { operation_uuid: crypto.randomUUID() });
  const f = new URLSearchParams(new URL(invitation.url).hash.slice(1));
  const claim = await call("/api/v1/local-network/request", {
    id: f.get("invite"),
    installation: p.installation,
    secret: f.get("secret"),
    request_key: crypto.randomUUID(),
    device_uuid: crypto.randomUUID(),
    name: "SIMULADO B4 Firefox",
  });
  assert.equal(claim.status, 200);
  control("approve", {
    device_uuid: f.get("invite"),
    revision: 1,
    operation_uuid: crypto.randomUUID(),
  });
  assert.equal(
    (
      await call("/api/v1/local-network/complete", {
        id: f.get("invite"),
        installation: p.installation,
        claim_secret: claim.data.claim_secret,
      })
    ).status,
    200,
  );
  const grantData = {
    operation_uuid: crypto.randomUUID(),
    user_id: userId,
    device_uuid: f.get("invite"),
    expected_revision: 0,
    permissions: [
      "branches.manage",
      "settings.view",
      "catalog.view",
      "orders.view",
      "orders.manage",
      "cash.manage",
      "sales.collect",
    ],
    seconds: 3600,
  };
  const proposal = control("prepare", { data: grantData });
  const initialConfirmation = control("confirm", {
    operation_uuid: proposal.operation_uuid,
    payload_hash: proposal.payload_hash,
  });
  await call("/sanctum/csrf-cookie");
  assert.equal((await call("/api/v1/auth/login", input.login)).status, 200);
  assert.equal((await call("/api/v1/auth/me")).status, 200);
  securityStage("initial_login_and_grant");
  let probe;
  if ([7, 8, 9, 10].includes(input.attempt)) {
    const invitation = control(
      "invite",
      { operation_uuid: crypto.randomUUID() },
      userId,
    );
    const fields = new URLSearchParams(new URL(invitation.url).hash.slice(1));
    const jar = {};
    assert.equal(
      (await call("/sanctum/csrf-cookie", undefined, true, jar)).status,
      204,
    );
    const request = await call(
      "/api/v1/local-network/request",
      {
        id: fields.get("invite"),
        installation: p.installation,
        secret: fields.get("secret"),
        request_key: crypto.randomUUID(),
        device_uuid: crypto.randomUUID(),
        name: "SIMULADO dispositivo negativo MFA",
      },
      true,
      jar,
    );
    assert.equal(request.status, 200);
    const approved = control(
      "approve",
      {
        device_uuid: fields.get("invite"),
        revision: 1,
        operation_uuid: crypto.randomUUID(),
      },
      userId,
    );
    assert.equal(
      (
        await call(
          "/api/v1/local-network/complete",
          {
            id: fields.get("invite"),
            installation: p.installation,
            claim_secret: request.data.claim_secret,
          },
          true,
          jar,
        )
      ).status,
      200,
    );
    const data = {
      operation_uuid: crypto.randomUUID(),
      user_id: input.owner_id,
      device_uuid: fields.get("invite"),
      expected_revision: 0,
      permissions: ["branches.manage", "settings.view"],
      seconds: 3600,
    };
    const prepared = control("prepare", { data });
    probe = {
      id: fields.get("invite"),
      revision: approved.revision,
      jar,
      data,
      prepared,
    };
    securityStage("separate_device_valid_proposal");
  }
  const initialMfa = await call("/api/v1/auth/mfa");
  assert.equal(initialMfa.status, 200);
  const setup = await call("/api/v1/auth/mfa/setup", {
    current_password: input.login.password,
    revision: initialMfa.data.revision,
  });
  assert.equal(setup.status, 200);
  const otp = execFileSync(
    p.php,
    [
      "-c",
      resolve(input.root, "php.ini"),
      "-r",
      'require $argv[1]."/backend/vendor/autoload.php";echo (new \\PragmaRX\\Google2FA\\Google2FA)->getCurrentOtp(trim(stream_get_contents(STDIN)));',
      resolve(import.meta.dirname, ".."),
    ],
    {
      input: setup.data.secret,
      encoding: "utf8",
      windowsHide: true,
      timeout: 20000,
    },
  ).trim();
  assert.match(otp, /^[0-9]{6}$/);
  const enabled = await call("/api/v1/auth/mfa/enable", {
    current_password: input.login.password,
    revision: setup.data.revision,
    pending_id: setup.data.pending_id,
    credential: otp,
  });
  assert.equal(enabled.status, 200);
  assert.equal(enabled.data.enabled, true);
  securityStage("operator_mfa_enabled");
  const stale = await call("/api/v1/orders");
  assert.equal(stale.status, 403);
  if ([7, 8, 9, 10].includes(input.attempt)) {
    assert.match(stale.data.message, /credenciales o permisos cambiaron/i);
    const main = await call("/api/v1/local-network/status", {
      id: f.get("invite"),
      installation: p.installation,
      claim_secret: claim.data.claim_secret,
    });
    assert.equal(main.status, 200);
    assert.equal(main.data.state, "claimed");
    securityStage("stale_grant_rejected_with_main_device_issuer_valid");
    assert.equal(
      (await call("/api/v1/auth/login", input.login, true, probe.jar)).status,
      403,
    );
    securityStage("separate_mfa_invalid_device_login_rejected");
    for (const [action, data, expected] of [
      [
        "prepare",
        { data: { ...probe.data, operation_uuid: crypto.randomUUID() } },
        403,
      ],
      [
        "confirm",
        {
          operation_uuid: probe.prepared.operation_uuid,
          payload_hash: probe.prepared.payload_hash,
        },
        409,
      ],
    ]) {
      let rejected = false;
      try {
        control(action, data);
      } catch (error) {
        rejected = String(error.stderr ?? error.message).includes(
          "status " + expected,
        );
      }
      assert(rejected, "Invalid device must reject " + action);
      securityStage("invalid_device_" + action + "_rejected", expected);
    }
    assert.equal(
      control("prepare", { data: probe.data }).payload_hash,
      probe.prepared.payload_hash,
    );
    securityStage("pending_replay_preserves_hash_without_grant");
  }
  const renewed = control("prepare", {
    data: {
      operation_uuid: crypto.randomUUID(),
      user_id: userId,
      device_uuid: f.get("invite"),
      expected_revision: 1,
      permissions: [
        "branches.manage",
        "settings.view",
        "catalog.view",
        "orders.view",
        "orders.manage",
        "cash.manage",
        "sales.collect",
      ],
      seconds: 3600,
    },
  });
  const refreshed = control("confirm", {
    operation_uuid: renewed.operation_uuid,
    payload_hash: renewed.payload_hash,
  });
  assert.equal(refreshed.result.revision, 2);
  securityStage("new_grant_revision", refreshed.result.revision);
  assert.equal((await call("/api/v1/auth/logout", {})).status, 204);
  await call("/sanctum/csrf-cookie");
  const challenge = await call("/api/v1/auth/login", input.login);
  assert.equal(challenge.status, 202);
  assert.equal(challenge.data.mfa_required, true);
  securityStage("mfa_challenge_requested");
  await call("/sanctum/csrf-cookie");
  assert.equal(
    (
      await call("/api/v1/auth/mfa/challenge", {
        method: "recovery",
        credential: "INVALID-TEST",
      })
    ).status,
    422,
  );
  assert.equal(
    (
      await call("/api/v1/auth/mfa/challenge", {
        method: "recovery",
        credential: enabled.data.recovery_codes[0],
      })
    ).status,
    200,
  );
  assert.equal((await call("/api/v1/auth/me")).status, 200);
  securityStage("mfa_challenge_accepted_and_session_loaded");
  if ([7, 8, 9, 10].includes(input.attempt)) {
    assert.equal((await call("/api/v1/local-network/whoami")).status, 200);
    const replay = control("confirm", {
      operation_uuid: proposal.operation_uuid,
      payload_hash: proposal.payload_hash,
    });
    assert.deepEqual(replay.result, initialConfirmation.result);
    assert.equal(
      control("prepare", { data: grantData }).payload_hash,
      proposal.payload_hash,
    );
    const revoked = await call("/api/v1/local-network/change", {
      id: probe.id,
      revision: probe.revision,
      action: "revoke",
      idempotency_key: crypto.randomUUID(),
    });
    assert.equal(revoked.status, 200);
    assert.equal(revoked.data.state, "revoked");
    securityStage("independent_mfa_challenge_and_current_device");
    securityStage("completed_replay_no_reissue");
    securityStage("negative_device_explicitly_revoked");
  }
  writeFileSync(
    resolve(input.root, "b4-local-mfa.private.json"),
    JSON.stringify({
      remaining_codes: enabled.data.recovery_codes.slice(1),
      enabled: true,
      actor_id: userId,
    }),
  );
  writeFileSync(
    resolve(input.root, "b4-browser-session.private.json"),
    JSON.stringify(cookies),
  );
}
const status = await call("/api/v1/local-commercial/status");
assert.equal(status.status, 200);
assert.equal(status.data.data.financial_operations_enabled, false);
const denied = await call("/api/v1/orders", {
  idempotency_key: crypto.randomUUID(),
  branch_id: p.branch,
  channel: "takeaway",
  currency: "COP",
  items: [
    {
      product_id: 2147483647,
      quantity: 1,
      expected_unit_price: "100.00",
      product_revision: 1,
    },
  ],
});
assert.equal(denied.status, 403);
assert.match(denied.data.message, /no production authority/i);
const legacyBase = resolve(
  import.meta.dirname,
  "../.runtime/b4-final-20261226",
);
const base =
  process.env.NEXORA_B4_ATTEMPT === "10" ? supervision().run_root : legacyBase;
b4Budget("local-firefox", 30 * 1024 ** 2);
mkdirSync(resolve(base, "browser/firefox/distribution"), { recursive: true });
writeFileSync(
  resolve(base, "browser/firefox/distribution/policies.json"),
  JSON.stringify({
    policies: {
      Certificates: {
        ImportEnterpriseRoots: false,
        Install: [resolve(input.root, "tls/ca.pem")],
      },
    },
  }),
);
const context = await firefox.launchPersistentContext(
  // Closed TLS-only profile has no earlier business credentials. Cloud keeps
  // its independent profile; reuse avoids another complete Firefox profile.
  resolve(base, "profile-tls-check"),
  {
    executablePath: resolve(legacyBase, "browser/firefox/firefox.exe"),
    env: {
      ...process.env,
      PLAYWRIGHT_FIREFOX_POLICIES_JSON: resolve(
        base,
        "browser/firefox/distribution/policies.json",
      ),
    },
    headless: true,
    ignoreHTTPSErrors: false,
    firefoxUserPrefs: {
      "security.enterprise_roots.enabled": false,
      "browser.policies.alternatePath": resolve(
        base,
        "browser/firefox/distribution/policies.json",
      ),
    },
    viewport: { width: 1440, height: 1000 },
  },
);
try {
  await context.addCookies(
    Object.entries(cookies).map(([name, value]) => ({
      name,
      value,
      domain: "127.0.0.1",
      path: "/",
      secure: true,
      httpOnly: name !== "XSRF-TOKEN",
      sameSite: "Lax",
    })),
  );
  const page = await context.newPage();
  const errors = [];
  page.on("pageerror", (e) => errors.push(e.message));
  await page.goto(origin + "/configuracion");
  await page
    .getByRole("button", { name: /Informaci.n comercial local/ })
    .click();
  await page.getByText("Vigencia comercial", { exact: true }).waitFor();
  await page.locator("section.offline-admin").screenshot({
    path: resolve(
      base,
      offline ? "local-offline-desktop.png" : "local-real-desktop.png",
    ),
  });
  await page.setViewportSize({ width: 390, height: 844 });
  await page.locator("section.offline-admin").screenshot({
    path: resolve(
      base,
      offline ? "local-offline-mobile.png" : "local-real-mobile.png",
    ),
  });
  assert.deepEqual(errors, []);
  writeFileSync(
    resolve(
      base,
      offline
        ? "browser-local-offline-result.json"
        : "browser-local-result.json",
    ),
    JSON.stringify({
      real_local_panel: true,
      local_password_mfa_verified: true,
      unauthenticated_denied: true,
      ordinary_financial_http_denied: true,
      tls_verified: true,
      ca_sha256: new X509Certificate(ca).fingerprint256,
      pageerrors: errors,
    }),
  );
  console.log(
    JSON.stringify({ real_local_panel: true, financial_http_denied: true }),
  );
} finally {
  await context.close();
  b4Budget("local-firefox-closed");
}
