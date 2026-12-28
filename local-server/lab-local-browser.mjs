import { firefox } from "../frontend/node_modules/playwright/index.mjs";
import { readFileSync, writeFileSync } from "node:fs";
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
const cookies = offline
  ? JSON.parse(
      readFileSync(
        resolve(input.root, "b4-browser-session.private.json"),
        "utf8",
      ),
    )
  : {};
const control = (action, data = {}) =>
  JSON.parse(
    execFileSync(
      process.execPath,
      [
        resolve(import.meta.dirname, "identity-control.mjs"),
        action,
        input.root,
      ],
      {
        input: JSON.stringify({ actor_id: input.owner_id, ...data }),
        encoding: "utf8",
        timeout: 45000,
        windowsHide: true,
      },
    ),
  );
function call(path, body, csrf = true) {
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
          const pair = c.split(";")[0],
            i = pair.indexOf("=");
          cookies[pair.slice(0, i)] = pair.slice(i + 1);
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
  const proposal = control("prepare", {
    data: {
      operation_uuid: crypto.randomUUID(),
      user_id: input.owner_id,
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
    },
  });
  control("confirm", {
    operation_uuid: proposal.operation_uuid,
    payload_hash: proposal.payload_hash,
  });
  await call("/sanctum/csrf-cookie");
  assert.equal((await call("/api/v1/auth/login", input.login)).status, 200);
  assert.equal((await call("/api/v1/auth/me")).status, 200);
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
  assert.equal((await call("/api/v1/orders")).status, 403);
  const renewed = control("prepare", {
    data: {
      operation_uuid: crypto.randomUUID(),
      user_id: input.owner_id,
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
  control("confirm", {
    operation_uuid: renewed.operation_uuid,
    payload_hash: renewed.payload_hash,
  });
  assert.equal((await call("/api/v1/auth/logout", {})).status, 204);
  await call("/sanctum/csrf-cookie");
  const challenge = await call("/api/v1/auth/login", input.login);
  assert.equal(challenge.status, 202);
  assert.equal(challenge.data.mfa_required, true);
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
  writeFileSync(
    resolve(input.root, "b4-local-mfa.private.json"),
    JSON.stringify({
      remaining_codes: enabled.data.recovery_codes.slice(1),
      enabled: true,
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
const base = resolve(import.meta.dirname, "../.runtime/b4-final-20261226");
b4Budget("local-firefox", 30 * 1024 ** 2);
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
    executablePath: resolve(base, "browser/firefox/firefox.exe"),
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
