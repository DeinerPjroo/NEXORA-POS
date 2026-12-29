import { assertCloudMfaLogin, writeLabDiagnostic } from "./lab-diagnostics.mjs";
import { supervision } from "../scripts/lib/b4-supervision.mjs";
import { firefox } from "../frontend/node_modules/playwright/index.mjs";
import { readFileSync, writeFileSync, mkdirSync } from "node:fs";
import { resolve } from "node:path";
import { X509Certificate, createHash } from "node:crypto";
import { request as httpsRequest } from "node:https";
import assert from "node:assert/strict";
import { b4Budget } from "../scripts/lib/b4-stabilization-budget.mjs";

const input = JSON.parse(readFileSync(process.argv[2], "utf8"));
const legacyBase = resolve(
  import.meta.dirname,
  "../.runtime/b4-final-20261226",
);
const base =
  process.env.NEXORA_B4_ATTEMPT === "10" ? supervision().run_root : legacyBase;
const executablePath = resolve(legacyBase, "browser/firefox/firefox.exe");
const distribution = resolve(
  base,
  process.env.NEXORA_B4_ATTEMPT === "10"
    ? "firefox-policy"
    : "browser/firefox/distribution",
);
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
const diagnosticFile = supervision().file.replace(
  /\.json$/,
  ".browser-diagnostics.jsonl",
);
const began = performance.now();
let stage = "navigation";
const diagnostic = (fields = {}) =>
  writeLabDiagnostic(diagnosticFile, {
    version: 1,
    stage,
    elapsed_ms: Math.round(performance.now() - began),
    ...fields,
  });
const errors = [],
  requests = [];
const page = await context.newPage();
page.on("pageerror", (e) => errors.push(e.message));
page.on("request", (r) => {
  if (r.url().includes("/api/"))
    requests.push(new URL(r.url()).pathname + new URL(r.url()).search);
});
try {
  diagnostic();
  await page.goto(input.origin + "/cloud/ingresar");
  stage = "login_form";
  diagnostic();
  await page.getByLabel("Correo de plataforma").fill(input.email);
  await page.getByLabel("Contrasena de plataforma").fill(input.password);
  stage = "login_submit";
  diagnostic();
  // Worker limit45s +5s transport margin; overall150s is unchanged.
  const [login] = await Promise.all([
    page.waitForResponse(
      (r) =>
        new URL(r.url()).pathname === "/api/v1/cloud/login" &&
        r.request().method() === "POST",
      { timeout: 50000 },
    ),
    page
      .getByRole("button", { name: "Entrar a Nexora Cloud", exact: true })
      .click(),
  ]);
  stage = "login_response";
  diagnostic({ http_status: login.status() });
  assertCloudMfaLogin(login.status(), await login.json().catch(() => null));
  stage = "mfa_form";
  diagnostic();
  await page.getByLabel("Metodo de verificacion").selectOption("recovery");
  await page.getByLabel("Codigo MFA de plataforma").fill(input.mfa_code);
  stage = "mfa_submit";
  diagnostic();
  await page
    .getByRole("button", { name: "Verificar acceso", exact: true })
    .click();
  await page
    .getByRole("link", { name: "Empresas", exact: true })
    .waitFor({ timeout: 30000 });
  await page.goto(input.origin + "/cloud/empresas/" + input.company);
  const firstPage = page.waitForResponse(
    (r) =>
      r.url().includes(`/companies/${input.company}/offline?page=1`) && r.ok(),
  );
  await page
    .getByRole("button", { name: "Licencias offline", exact: true })
    .click();
  const initial = (await firstPage).json();
  const initialData = (await initial).data;
  assert.equal(initialData.installations_total, 103);
  assert.equal(initialData.installations.length, 100);
  assert(
    !initialData.installations.some(
      (i) => i.installation_uuid === input.installation_uuid,
    ),
  );
  // Same-origin Fetch Metadata is a valid Laravel CSRF defense. To exercise
  // token rejection, use a real TLS client without that browser-only metadata.
  const cookie = (await context.cookies(input.origin + "/api/v1/cloud"))
    .map((c) => c.name + "=" + c.value)
    .join("; ");
  const rejected = await new Promise((yes, no) => {
    const q = httpsRequest(
      input.origin +
        `/api/v1/cloud/companies/${input.company}/offline/actions/policy.configure`,
      {
        ca: readFileSync(input.ca),
        method: "POST",
        agent: false,
        headers: {
          Cookie: cookie,
          Origin: "https://untrusted.example",
          Accept: "application/json",
          "Content-Type": "application/json",
        },
      },
      (r) => {
        r.resume();
        r.on("end", () => yes(r.statusCode));
      },
    );
    q.on("error", no);
    q.setTimeout(20000, () =>
      q.destroy(Error("Negative CSRF TLS request timed out")),
    );
    q.end(
      JSON.stringify({
        operation_id: crypto.randomUUID(),
        reason: "SIMULADO sin token ni origen valido",
        confirmed: true,
        revision: 1,
        window_seconds: 86400,
        device_limit: 2,
      }),
    );
  });
  assert.equal(rejected, 419);
  // Exercise a real administrative write, preserving the same explicit policy
  // and finite device limit. No new commercial conditions or restaurant writes.
  await page
    .getByRole("button", { name: "Configurar ventana", exact: true })
    .click();
  const dialog = page.getByRole("dialog");
  await dialog.locator("[name=window_seconds]").selectOption("86400");
  await dialog.locator("[name=device_limit]").fill("2");
  await dialog
    .getByLabel("Motivo", { exact: true })
    .fill("SIMULADO confirmar política vigente por panel real");
  await dialog.getByRole("checkbox").check();
  const changed = page.waitForResponse(
    (r) =>
      r.url().includes("/actions/policy.configure") &&
      r.request().method() === "POST",
  );
  await dialog
    .getByRole("button", { name: "Confirmar acción", exact: true })
    .click();
  const saved = await changed;
  assert.equal(saved.status(), 200);
  assert.equal((await saved.json()).data.revision, 2);
  await dialog.waitFor({ state: "hidden" });
  await page
    .getByText("Instalaciones y derechos comerciales", { exact: true })
    .waitFor();
  await Promise.all([
    page.waitForResponse(
      (r) => r.url().includes("modality=local_cloud") && r.ok(),
    ),
    page.getByLabel("Modalidad", { exact: true }).selectOption("local_cloud"),
  ]);
  // Fetch in the real browser: APIRequestContext uses a separate TLS stack and
  // does not inherit Firefox's explicit private CA trust.
  const response = await page.evaluate(async (url) => {
    const r = await fetch(url, {
      credentials: "include",
      headers: { Accept: "application/json" },
    });
    return { status: r.status, body: await r.json() };
  }, `/api/v1/cloud/companies/${input.company}/offline?modality=local_cloud`);
  assert.equal(response.status, 200);
  const body = response.body;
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
  await page
    .locator("section.offline-admin")
    .screenshot({ path: resolve(base, "cloud-real-desktop.png") });
  await page.setViewportSize({ width: 390, height: 844 });
  await page
    .locator("section.offline-admin")
    .screenshot({ path: resolve(base, "cloud-real-mobile.png") });
  assert.deepEqual(errors, []);
  writeFileSync(
    resolve(base, "browser-cloud-result.json"),
    JSON.stringify(
      {
        tls_verified: true,
        ca_sha256: fingerprint,
        ca_der_sha256: createHash("sha256").update(ca.raw).digest("hex"),
        real_auth_mfa: true,
        real_cloud_administrative_write: true,
        missing_csrf_rejected: true,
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
} catch (error) {
  diagnostic({
    error_class: /^[A-Za-z]+$/.test(error.name ?? "") ? error.name : "Error",
  });
  await page
    .screenshot({
      path: resolve(base, "cloud-failure-private.png"),
      mask: [page.locator("[name=password], [name=credential]")],
    })
    .catch(() => {});
  writeFileSync(
    resolve(base, "cloud-failure-status.json"),
    JSON.stringify({ url: page.url(), pageerrors: errors, requests }),
  );
  throw error;
} finally {
  await context.close();
  b4Budget("firefox-closed");
}
