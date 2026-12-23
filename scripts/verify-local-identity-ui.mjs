// Synthetic UI fixture, not a physical offline/TLS acceptance test.
import { createRequire } from "node:module";
import { resolve } from "node:path";
import { mkdirSync } from "node:fs";
import assert from "node:assert/strict";
const require = createRequire(resolve("frontend/package.json"));
const { chromium } = require("@playwright/test");
const browser = await chromium.launch({ channel: "chrome", headless: true });
const out = resolve(".runtime/local-b3-visual");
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
  await page.route("**/api/v1/**", (route) =>
    route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify(
        new URL(route.request().url()).pathname.endsWith("/auth/me")
          ? session
          : { data: [] },
      ),
    }),
  );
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
} finally {
  await browser.close();
}
