import { createRequire } from "node:module";
import { readFileSync, writeFileSync, mkdirSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { spawnSync } from "node:child_process";
const require = createRequire(
  new URL("../frontend/package.json", import.meta.url),
);
const { chromium } = require("@playwright/test");
const probe = spawnSync(
  process.execPath,
  [fileURLToPath(new URL("./check-backend-server.mjs", import.meta.url))],
  { encoding: "utf8", windowsHide: true },
);
if (probe.status !== 0) throw new Error("Backend identity not verified");
const credentials = JSON.parse(
  readFileSync(
    new URL("../.runtime/sim-review-nexora_pos.private.json", import.meta.url),
    "utf8",
  ),
);
const runtime = fileURLToPath(
  new URL("../.runtime/simulation-ui/", import.meta.url),
);
mkdirSync(runtime, { recursive: true });
const browser = await chromium.launch({ channel: "chrome", headless: true });
const context = await browser.newContext({
  viewport: { width: 1600, height: 1000 },
});
await context.route("**/*", async (route) => {
  const u = new URL(route.request().url());
  if (
    ["http:", "https:"].includes(u.protocol) &&
    !["127.0.0.1", "localhost"].includes(u.hostname)
  )
    await route.abort();
  else await route.continue();
});
const page = await context.newPage();
page.setDefaultTimeout(60000);
const errors = [];
page.on("pageerror", (e) => errors.push(e.message));
const report = { login: false, views: [], api: {}, errors };
try {
  await page.goto("http://127.0.0.1:5174/ingresar");
  await page.getByLabel(/Correo electr/).fill(credentials.email);
  await page.locator('input[type="password"]').fill(credentials.password);
  const logged = page.waitForResponse(
    (r) => r.url().includes("/auth/login") && r.request().method() === "POST",
  );
  await page.getByRole("button", { name: "Entrar a mi espacio" }).click();
  if ((await logged).status() !== 200)
    throw new Error("Normal authentication failed");
  await page.waitForURL((u) => !u.pathname.includes("ingresar"));
  report.login = true;
  if (!process.argv.includes("--login-only")) {
    if (!process.argv.includes("--reports-only"))
      for (const path of [
        "/admin/clientes",
        "/inventario",
        "/admin/recetas",
        "/admin/compras",
        "/admin/proveedores",
        "/equipo",
        "/ventas/historial",
        "/terminal/domicilios",
      ]) {
        await page.goto("http://127.0.0.1:5174" + path);
        if (path === "/ventas/historial") {
          await page
            .getByLabel("Desde la fecha", { exact: true })
            .fill("2026-11-15");
          await page
            .getByLabel("Hasta la fecha", { exact: true })
            .fill("2026-12-14");
          await page.getByRole("button", { name: "Aplicar filtros" }).click();
        }
        if (path === "/salones/reservas") {
          await page
            .getByLabel("Fecha de reservas", { exact: true })
            .fill("2026-11-15");
          await page
            .getByLabel("Estado de reservas", { exact: true })
            .selectOption("");
        }
        await page
          .getByText(/SIMULADO/)
          .filter({ visible: true })
          .first()
          .waitFor({ state: "visible", timeout: 60000 });
        report.views.push({ path, simulatedRowsVisible: true });
      }
    if (!process.argv.includes("--modules-only")) {
      if (!process.argv.includes("--api-only")) {
        await page.goto("http://127.0.0.1:5174/salones/reservas");
        await page
          .getByLabel("Fecha de reservas", { exact: true })
          .fill("2026-11-15");
        await page
          .getByLabel("Estado de reservas", { exact: true })
          .selectOption("");
        await page
          .getByText(/SIMULADO/)
          .filter({ visible: true })
          .first()
          .waitFor({ state: "visible" });
        report.views.push({
          path: "/salones/reservas",
          simulatedRowsVisible: true,
        });
        await page.goto("http://127.0.0.1:5174/pos");
        await page
          .locator(".dining-occupancy-grid button")
          .first()
          .waitFor({ state: "visible" });
        await page
          .getByText(/Mesas y salones|Selecciona una mesa|MAPA DE MESAS/i)
          .first()
          .waitFor({ timeout: 60000 });
        await page.screenshot({ path: runtime + "/terminal.png" });
        report.views.push({ path: "/pos", rendered: true });
        await page.goto("http://127.0.0.1:5174/inicio");
        await page.getByLabel("Desde", { exact: true }).fill("2026-11-15");
        await page.getByLabel("Hasta", { exact: true }).fill("2026-12-14");
        const dashboard = page.waitForResponse((r) =>
          r.url().includes("workspace/commercial-dashboard?from=2026-11-15"),
        );
        await page.getByRole("button", { name: "Consultar periodo" }).click();
        const d = await dashboard;
        report.api.dashboard = { status: d.status(), data: await d.json() };
        if (d.status() !== 200) throw new Error("Dashboard read failed");
        await page.screenshot({ path: runtime + "/dashboard.png" });
        await page.goto("http://127.0.0.1:5174/admin/analytics?report=sales");
        await page
          .getByLabel("Reporte desde", { exact: true })
          .fill("2026-11-15");
        await page
          .getByLabel("Reporte hasta", { exact: true })
          .fill("2026-12-14");
        await page.getByRole("button", { name: /Aplicar per/ }).click();
        const sales = page.waitForResponse((r) =>
          r.url().includes("finance/sales/report"),
        );
        await page
          .getByRole("button", { name: "Preparar reporte Excel" })
          .click();
        const s = await sales;
        const data = await s.json();
        report.api.sales = {
          status: s.status(),
          count: data.count,
          summary: data.summary,
        };
        if (
          s.status() !== 200 ||
          !Number.isInteger(data.count) ||
          data.count < 2600
        )
          throw new Error("Monthly sales report incomplete");
        await page.screenshot({ path: runtime + "/analytics.png" });
      }
      for (const endpoint of [
        "finance/payments/insights",
        "finance/products/report",
      ]) {
        const result = await page.evaluate(async (endpoint) => {
          const r = await fetch(
            "/api/v1/" +
              endpoint +
              "?from=2026-11-15&to=2026-12-14&branch_id=1",
            { credentials: "include", headers: { Accept: "application/json" } },
          );
          const j = await r.json();
          return {
            status: r.status,
            count: j.count ?? null,
            data: j.data?.summary ?? j.summary ?? null,
          };
        }, endpoint);
        report.api[endpoint] = result;
        if (result.status !== 200)
          throw new Error("Period read failed: " + endpoint);
      }
    }
  }
  if (errors.length) throw new Error("Browser runtime errors");
  console.log(
    JSON.stringify({
      login: report.login,
      views: report.views.length,
      api: Object.fromEntries(
        Object.entries(report.api).map(([k, v]) => [
          k,
          { status: v.status, count: v.count ?? null },
        ]),
      ),
      runtimeErrors: errors.length,
    }),
  );
} finally {
  writeFileSync(
    runtime +
      "/verification-" +
      (process.argv.includes("--modules-only")
        ? "modules"
        : process.argv.includes("--api-only")
          ? "api"
          : process.argv.includes("--reports-only")
            ? "reports"
            : "full") +
      ".private.json",
    JSON.stringify(report, null, 2),
  );
  if (report.login) {
    try {
      await page.evaluate(async () => {
        const { api } = await import("/src/lib/api.ts");
        await api("auth/logout", { method: "POST" });
      });
    } catch {}
  }
  await context.close();
  await browser.close();
}
