import { supervision } from "../scripts/lib/b4-supervision.mjs";
import { firefox } from "../frontend/node_modules/playwright/index.mjs";
import { readFileSync, writeFileSync, mkdirSync } from "node:fs";
import { resolve } from "node:path";
import { createServer, request } from "node:https";
import { X509Certificate } from "node:crypto";
import assert from "node:assert/strict";
import { b4Budget } from "../scripts/lib/b4-stabilization-budget.mjs";
// No database, grant, runtime or business service is started by this probe.
const dir = resolve(process.argv[2]),
  legacyBase = resolve(import.meta.dirname, "../.runtime/b4-final-20261226"),
  base =
    process.env.NEXORA_B4_ATTEMPT === "10"
      ? supervision().run_root
      : legacyBase;
const c = JSON.parse(
  readFileSync(resolve(dir, "cloud-http.private.json"), "utf8"),
);
const caPath = resolve(
  JSON.parse(readFileSync(resolve(dir, "transport.json"), "utf8")).ca,
);
const ca = new X509Certificate(readFileSync(caPath));
assert(
  new Date(ca.validFrom) <= new Date() && new Date(ca.validTo) > new Date(),
);
b4Budget("tls-directed-before", 20 * 1024 ** 2);
const server = createServer({ ...c.tls, minVersion: "TLSv1.2" }, (_req, res) =>
  res.end("B4 TLS laboratory only"),
);
await new Promise((yes, no) => {
  server.once("error", no);
  server.listen(0, "127.0.0.1", yes);
});
const origin = `https://127.0.0.1:${server.address().port}`;
let context;
try {
  await assert.rejects(
    new Promise((yes, no) => {
      const q = request(origin, (r) => {
        r.resume();
        yes();
      });
      q.on("error", no);
      q.end();
    }),
  );
  mkdirSync(resolve(base, "browser/firefox/distribution"), { recursive: true });
  const policies = resolve(base, "browser/firefox/distribution/policies.json");
  writeFileSync(
    policies,
    JSON.stringify({
      policies: {
        Certificates: { ImportEnterpriseRoots: false, Install: [caPath] },
      },
    }),
  );
  context = await firefox.launchPersistentContext(
    resolve(
      base,
      process.env.NEXORA_B4_ATTEMPT === "10" &&
        process.argv.includes("--cloud-profile")
        ? "profile-cloud"
        : "profile-tls-check",
    ),
    {
      executablePath: resolve(legacyBase, "browser/firefox/firefox.exe"),
      env: { ...process.env, PLAYWRIGHT_FIREFOX_POLICIES_JSON: policies },
      headless: true,
      ignoreHTTPSErrors: false,
      firefoxUserPrefs: {
        "security.enterprise_roots.enabled": false,
        "browser.policies.alternatePath": policies,
      },
    },
  );
  const page = await context.newPage();
  let response;
  const deadline = Date.now() + 15000;
  while (!response) {
    try {
      response = await page.goto(origin);
    } catch (error) {
      if (
        !String(error.message).includes("SEC_ERROR_UNKNOWN_ISSUER") ||
        Date.now() >= deadline
      )
        throw error;
      await new Promise((r) => setTimeout(r, 500));
    }
  }
  assert.equal(response.status(), 200);
  assert.equal(
    await page.locator("body").textContent(),
    "B4 TLS laboratory only",
  );
  const result = {
    passed: true,
    negative_untrusted_rejected: true,
    firefox_explicit_ca_verified: true,
    ca_sha256: ca.fingerprint256,
    private_policy_loader: "browser.policies.alternatePath",
    windows_trust_changed: false,
    tls_validation_disabled: false,
  };
  writeFileSync(
    resolve(
      base,
      process.env.NEXORA_B4_ATTEMPT === "10" &&
        process.argv.includes("--cloud-profile")
        ? "tls-directed-cloud-result.json"
        : "tls-directed-result.json",
    ),
    JSON.stringify(result, null, 2),
  );
  console.log(JSON.stringify(result));
} finally {
  await context?.close();
  await new Promise((yes) => server.close(yes));
  b4Budget("tls-directed-after");
}
