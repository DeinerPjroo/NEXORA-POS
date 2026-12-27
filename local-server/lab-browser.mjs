import { firefox } from "../frontend/node_modules/playwright/index.mjs";
import { readFileSync, writeFileSync, mkdirSync } from "node:fs";
import { resolve } from "node:path";
import { X509Certificate, createHash } from "node:crypto";
import assert from "node:assert/strict";
import { b4Budget } from "../scripts/lib/b4-stabilization-budget.mjs";

const input = JSON.parse(readFileSync(process.argv[2], "utf8"));
const base = resolve(import.meta.dirname, "../.runtime/b4-final-20261226");
const executablePath = resolve(base, "browser/firefox/firefox.exe");
const distribution = resolve(base, "browser/firefox/distribution");
mkdirSync(distribution, { recursive: true });
const ca = new X509Certificate(readFileSync(input.ca));
assert(
  new Date(ca.validFrom) <= new Date() && new Date(ca.validTo) > new Date(),
);
const fingerprint = ca.fingerprint256.replaceAll(":", "").toLowerCase();
const policies = {
  policies: {
    Certificates: {
      ImportEnterpriseRoots: false,
      Install: [resolve(input.ca)],
    },
  },
};
writeFileSync(resolve(distribution, "policies.json"), JSON.stringify(policies));
b4Budget("firefox-" + input.role, 30 * 1024 ** 2);
const context = await firefox.launchPersistentContext(
  resolve(base, "profile-" + input.role),
  {
    executablePath,
    env: {
      ...process.env,
      PLAYWRIGHT_FIREFOX_POLICIES_JSON: resolve(distribution, "policies.json"),
    },
    headless: true,
    ignoreHTTPSErrors: false,
    firefoxUserPrefs: {
      "security.enterprise_roots.enabled": false,
      "browser.policies.alternatePath": resolve(distribution, "policies.json"),
    },
    viewport: { width: 1440, height: 1000 },
  },
);
const errors = [],
  requests = [];
const page = await context.newPage();
page.on("pageerror", (e) => errors.push(e.message));
page.on("request", (r) => {
  if (r.url().includes("/api/"))
    requests.push(new URL(r.url()).pathname + new URL(r.url()).search);
});
try {
  await page.goto(input.origin + "/cloud/ingresar");
  await page.getByLabel("Correo de plataforma").fill(input.email);
  await page.getByLabel("Contrasena de plataforma").fill(input.password);
  await page
    .getByRole("button", { name: "Entrar a Nexora Cloud", exact: true })
    .click();
  await page.getByLabel("Metodo de verificacion").selectOption("recovery");
  await page.getByLabel("Codigo MFA de plataforma").fill(input.mfa_code);
  await page
    .getByRole("button", { name: "Verificar acceso", exact: true })
    .click();
  await page
    .getByRole("link", { name: "Empresas", exact: true })
    .waitFor({ timeout: 30000 });
  await page.goto(input.origin + "/cloud/empresas/" + input.company);
  await page
    .getByRole("button", { name: "Licencias offline", exact: true })
    .click();
  await page
    .getByText("Instalaciones y derechos comerciales", { exact: true })
    .waitFor();
  await page
    .getByLabel("Modalidad", { exact: true })
    .selectOption("local_cloud");
  await page.waitForResponse(
    (r) => r.url().includes("modality=local_cloud") && r.ok(),
  );
  const response = await context.request.get(
    input.origin +
      `/api/v1/cloud/companies/${input.company}/offline?modality=local_cloud`,
  );
  assert.equal(response.status(), 200);
  const body = await response.json();
  assert.equal(body.data.installations_total, 1);
  assert.equal(
    body.data.installations[0].installation_uuid,
    input.installation_uuid,
  );
  assert(
    !/encrypted_secret|APP_KEY|DB_PASSWORD|control-token/.test(
      JSON.stringify(body),
    ),
  );
  await page.screenshot({ path: resolve(base, "cloud-real-desktop.png") });
  await page.setViewportSize({ width: 390, height: 844 });
  await page.screenshot({ path: resolve(base, "cloud-real-mobile.png") });
  assert.deepEqual(errors, []);
  writeFileSync(
    resolve(base, "browser-cloud-result.json"),
    JSON.stringify(
      {
        tls_verified: true,
        ca_sha256: fingerprint,
        ca_der_sha256: createHash("sha256").update(ca.raw).digest("hex"),
        real_auth_mfa: true,
        filtered_target_beyond100: true,
        pageerrors: errors,
        requests,
      },
      null,
      2,
    ),
  );
  console.log(
    JSON.stringify({
      browser: "Firefox",
      real_cloud_panel: true,
      tls_verified: true,
      global_filter: true,
    }),
  );
} finally {
  await context.close();
  b4Budget("firefox-closed");
}
