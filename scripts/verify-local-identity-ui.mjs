// Synthetic UI fixture, not a physical offline/TLS acceptance test.
import { createRequire } from "node:module";
import { resolve } from "node:path";
import { mkdirSync } from "node:fs";
import assert from "node:assert/strict";
const require = createRequire(resolve("frontend/package.json"));
const { chromium } = require("@playwright/test");
const browser = await chromium.launch({ channel: "chrome", headless: true });
const mfaMode = process.argv.includes("--mfa");
const out = resolve(
  mfaMode ? ".runtime/local-b3-mfa-visual" : ".runtime/local-b3-visual",
);
mkdirSync(out, { recursive: true });
try {
  const page = await browser.newPage();
  const errors = [];
  page.on("pageerror", (e) => errors.push(e.message));
  const session = {
    user: {
      id: 1,
      name: "SIMULADO local",
      email: "local@example.test",
      email_verified_at: null,
    },
    company: {
      id: 999,
      public_id: crypto.randomUUID(),
      name: "SIMULADO B3",
      business_type: "restaurant",
      currency: "COP",
      timezone: "America/Bogota",
      locale: "es-CO",
    },
    role: { id: 1, name: "SIMULADO", is_owner: false },
    permissions: ["settings.view"],
    settings: {
      revision: 1,
      theme: {
        primary: "#1769CB",
        secondary: "#133552",
        mode: "light",
        radius: "rounded",
      },
    },
    security: {
      locked: false,
      challenge: null,
      pin_enabled: false,
      revision: 1,
    },
    local_identity: {
      user_id: 1,
      grant: crypto.randomUUID(),
      permissions: [],
      expires_at: "2026-12-23 18:00:00",
      cloud_connection: "not_checked",
      synchronized: false,
    },
  };
  let meReads = 0,
    setupStarted = false,
    enabled = false;
  await page.route("**/sanctum/**", (route) => route.fulfill({ status: 204 }));
  await page.route("**/api/v1/**", (route) => {
    const path = new URL(route.request().url()).pathname;
    if (path.endsWith("/auth/me")) meReads++;
    let data = path.endsWith("/auth/me") ? session : { data: [] };
    if (mfaMode && path.endsWith("/auth/mfa/setup")) {
      setupStarted = true;
      data = {
        secret: "SIMULADO-MFA-SECRET",
        qr_image:
          "data:image/svg+xml;base64," +
          Buffer.from(
            '<svg xmlns="http://www.w3.org/2000/svg" width="240" height="240"><rect width="240" height="240" fill="#1769cb"/></svg>',
          ).toString("base64"),
        revision: 2,
        pending_id: crypto.randomUUID(),
      };
    } else if (mfaMode && path.endsWith("/auth/mfa/enable")) {
      enabled = true;
      data = {
        enabled: true,
        revision: 3,
        recovery_remaining: 1,
        recovery_codes: ["SIMULADO-RECOVERY-ONE"],
      };
    } else if (mfaMode && path.endsWith("/auth/mfa")) {
      if (setupStarted)
        return route.fulfill({
          status: 403,
          contentType: "application/json",
          body: "{}",
        });
      data = { enabled: false, revision: 1, recovery_remaining: 0 };
    }
    return route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify(data),
    });
  });
  if (mfaMode) {
    await page.goto("http://127.0.0.1:5174/mi-seguridad");
    await page
      .locator(".mfa-panel input[autocomplete=current-password]")
      .fill("Synthetic-Ui-923!");
    await page.locator(".mfa-panel form button").first().click();
    await page.getByTestId("mfa-enrollment-secret").waitFor();
    await page.locator(".mfa-panel input[inputmode=numeric]").fill("123456");
    const readsBeforeEnable = meReads;
    await page.locator(".mfa-panel form button").first().click();
    await page.getByText("SIMULADO-RECOVERY-ONE", { exact: true }).waitFor();
    assert.equal(enabled, true);
    assert.equal(meReads, readsBeforeEnable);
    for (const [name, width, height] of [
      ["desktop", 1366, 900],
      ["mobile", 390, 844],
    ]) {
      await page.setViewportSize({ width, height });
      await page.waitForFunction(
        () => document.documentElement.scrollWidth <= innerWidth,
        {},
        { timeout: 3000 },
      );
      assert.equal(
        await page.evaluate(
          () => document.documentElement.scrollWidth <= innerWidth,
        ),
        true,
      );
      await page.screenshot({
        path: resolve(out, name + ".png"),
        fullPage: true,
      });
    }
    await page.locator(".mfa-recovery button").click();
    await page.locator('.mfa-panel a[href="/local-network"]').waitFor();
    assert.equal(await page.locator(".mfa-panel form").count(), 0);
    assert.deepEqual(errors, []);
    console.log(
      JSON.stringify({
        synthetic: true,
        mfaCodesRemainUntilAcknowledged: true,
        reauthorizationRequired: true,
        viewports: 2,
        pageErrors: 0,
      }),
    );
  } else {
    await page.goto("http://127.0.0.1:5174/inicio");
    await page.getByText("Sesion local autorizada", { exact: true }).waitFor();
    await page
      .getByText(
        "Servidor local disponible. Cloud sin comprobar. Sin sincronizacion.",
        { exact: true },
      )
      .waitFor();
    for (const [name, width, height] of [
      ["desktop", 1366, 900],
      ["mobile", 390, 844],
    ]) {
      await page.setViewportSize({ width, height });
      await page.waitForFunction(
        () => document.documentElement.scrollWidth <= innerWidth,
        {},
        { timeout: 3000 },
      );
      assert.equal(
        await page.evaluate(
          () => document.documentElement.scrollWidth <= innerWidth,
        ),
        true,
      );
      await page.screenshot({
        path: resolve(out, name + ".png"),
        fullPage: true,
      });
    }
    assert.deepEqual(errors, []);
    console.log(
      JSON.stringify({
        synthetic: true,
        localSession: true,
        cloudNotAssumed: true,
        noSynchronizationClaim: true,
        viewports: 2,
        pageErrors: 0,
      }),
    );
  }
} finally {
  await browser.close();
}
