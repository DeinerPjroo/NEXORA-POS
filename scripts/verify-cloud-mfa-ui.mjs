// UI-only synthetic scenario; backend security is tested separately on3322.
import { createRequire } from "node:module";
import { resolve } from "node:path";
import { mkdirSync } from "node:fs";
import assert from "node:assert/strict";
const require = createRequire(resolve("frontend/package.json"));
const { chromium } = require("@playwright/test");
const browser = await chromium.launch({ channel: "chrome", headless: true });
const out = resolve(".runtime/cloud-mfa-visual");
mkdirSync(out, { recursive: true });
try {
  const page = await browser.newPage();
  const errors = [];
  page.on("pageerror", (e) => errors.push(e.message));
  let logged = false,
    enabled = false,
    revision = 1;
  const user = {
    id: 999,
    name: "SIMULADO Cloud",
    email: "cloud@example.test",
    role: "owner",
    permissions: [],
  };
  await page.route("**/api/v1/cloud/**", async (route) => {
    const path = new URL(route.request().url()).pathname.split("/cloud/")[1];
    let data = {},
      status = 200;
    if (path === "csrf") {
      await route.fulfill({ status: 204 });
      return;
    }
    if (path === "me") {
      if (logged) data = { data: user };
      else status = 401;
    } else if (path === "login") data = { mfa_required: true };
    else if (path === "mfa/challenge") {
      logged = true;
      data = { data: user };
    } else if (path === "mfa")
      data = { enabled, revision, recovery_remaining: enabled ? 8 : 0 };
    else if (path === "mfa/begin") {
      revision++;
      data = {
        enabled: false,
        revision,
        pending_id: "11111111-1111-4111-8111-111111111111",
        secret: "SIMULATED_ONLY",
        qr_image:
          "data:image/svg+xml;base64," +
          Buffer.from(
            '<svg xmlns="http://www.w3.org/2000/svg" width="120" height="120"><rect width="120" height="120" fill="#1769cb"/></svg>',
          ).toString("base64"),
      };
    } else if (path === "mfa/enable") {
      enabled = true;
      revision++;
      data = {
        enabled,
        revision,
        recovery_remaining: 8,
        recovery_codes: ["SIMULADO-RECUPERACION"],
      };
    } else throw Error("Unexpected Cloud request: " + path);
    await route.fulfill({
      status,
      contentType: "application/json",
      body: JSON.stringify(data),
    });
  });
  await page.goto("http://127.0.0.1:5174/cloud/ingresar");
  await page.getByLabel("Correo de plataforma").fill(user.email);
  await page
    .getByLabel("Contrasena de plataforma")
    .fill("SyntheticPassword123!");
  await page.getByRole("button", { name: "Entrar a Nexora Cloud" }).click();
  await page.getByLabel("Codigo MFA de plataforma").fill("123456");
  await page
    .getByRole("button", { name: "Verificar acceso", exact: true })
    .click();
  await page.getByRole("link", { name: "Seguridad MFA" }).click();
  await page
    .getByLabel("Contraseña actual de plataforma")
    .fill("SyntheticPassword123!");
  await page
    .getByRole("button", { name: "Configurar MFA", exact: true })
    .click();
  await page.getByText("SIMULATED_ONLY", { exact: true }).waitFor();
  await page
    .getByLabel("Contraseña actual de plataforma")
    .fill("SyntheticPassword123!");
  await page.getByLabel("Código de verificación").fill("123456");
  await page
    .getByRole("button", { name: "Confirmar activación", exact: true })
    .click();
  await page
    .getByText("Guarda tus códigos de recuperación", { exact: true })
    .waitFor();
  for (const [name, width, height] of [
    ["desktop", 1366, 900],
    ["mobile", 390, 844],
  ]) {
    await page.setViewportSize({ width, height });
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
      loginChallenge: true,
      setup: true,
      recovery: true,
      viewports: 2,
      pageErrors: 0,
    }),
  );
} finally {
  await browser.close();
}
