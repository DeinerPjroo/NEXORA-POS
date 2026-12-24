// UI-only synthetic interception. This does not validate browser TLS or phones.
import { createRequire } from "node:module";
import { readFileSync, mkdirSync } from "node:fs";
import { resolve } from "node:path";
import assert from "node:assert/strict";
const require = createRequire(resolve("frontend/package.json"));
const { chromium } = require("@playwright/test");
const out = resolve(".runtime/local-b3-enrollment-visual");
mkdirSync(out, { recursive: true });
const browser = await chromium.launch({ channel: "chrome", headless: true });
try {
  const page = await browser.newPage();
  const errors = [];
  page.on("pageerror", (e) => errors.push(e.message));
  let socketConnections = 0;
  await page.routeWebSocket("**/lan/events", (socket) => {
    socketConnections++;
    socket.send(JSON.stringify({ type: "transport.alive" }));
  });
  let pairingRequests = 0;
  await page.route("http://localhost:5459/**", async (route) => {
    const u = new URL(route.request().url());
    let body,
      type = "application/json";
    if (u.pathname.endsWith("portal.css")) {
      body = readFileSync(resolve("local-server/portal.css"), "utf8");
      type = "text/css";
    } else if (u.pathname.endsWith("portal.js")) {
      body = readFileSync(resolve("local-server/portal.js"), "utf8");
      type = "text/javascript";
    } else if (u.pathname.startsWith("/local-network")) {
      body = readFileSync(resolve("local-server/network.html"), "utf8");
      type = "text/html; charset=utf-8";
    } else if (u.pathname === "/_nexora/network")
      body = JSON.stringify({
        installation: "11111111-1111-4111-8111-111111111111",
        localIdentity: true,
        addresses: ["192.168.1.4:5445"],
        fingerprint: "AA:".repeat(31) + "AA",
        expiresAt: "2027-01-01T00:00:00Z",
      });
    else if (u.pathname.endsWith("/enrollment"))
      body = JSON.stringify({
        data: [
          {
            id: "11111111-1111-4111-8111-111111111111",
            employee: "SIMULADO empleado",
            device: "SIMULADO telefono",
            purpose: "pin",
            state: "pending",
            expires_at: "2026-12-23 18:00:00",
          },
        ],
      });
    else if (u.pathname.endsWith("/provisioning"))
      body = JSON.stringify({
        data: [
          {
            employee: "SIMULADO empleado",
            role: "Mesero",
            state: "pending",
            current_revision: 0,
            confirmed_at: null,
          },
        ],
      });
    else if (u.pathname.endsWith("/manage"))
      body = JSON.stringify({
        links: [
          {
            public_id: "synthetic",
            name: "SIMULADO Samsung",
            state: "pending",
            verification: "AB1234",
            revision: 1,
          },
        ],
        events: [{ kind: "requested", created_at: "2026-12-22T12:00:00Z" }],
      });
    else if (u.pathname.endsWith("/auth/me"))
      body = JSON.stringify({ permissions: ["branches.manage"] });
    else if (u.pathname.endsWith("/whoami")) {
      await route.fulfill({ status: 200, body: '{"paired":true}' });
      return;
    } else if (u.pathname.endsWith("/enrollment/request")) {
      await route.fulfill({
        status: 403,
        contentType: "application/json",
        body: JSON.stringify({ message: "Solicitud no autorizada de prueba" }),
      });
      return;
    } else if (u.pathname.endsWith("/request")) {
      pairingRequests++;
      body = "{}";
    } else body = "{}";
    await route.fulfill({ status: 200, contentType: type, body });
  });
  if (process.argv.includes("--reconnect")) {
    await page.goto("http://localhost:5459/local-network");
    await page
      .locator("#connection")
      .filter({ hasText: "En línea · conexión verificada" })
      .waitFor();
    const originalDocument = await page.evaluate(() => {
      window.__reconnectionDocument = crypto.randomUUID();
      return window.__reconnectionDocument;
    });
    await page.context().setOffline(true);
    await page
      .locator("#connection")
      .filter({ hasText: "Conexión perdida · reintentando" })
      .waitFor();
    await page.context().setOffline(false);
    await page
      .locator("#connection")
      .filter({ hasText: "En línea · conexión verificada" })
      .waitFor();
    assert.ok(socketConnections >= 2);
    assert.equal(
      await page.evaluate(() => window.__reconnectionDocument),
      originalDocument,
    );
    assert.deepEqual(errors, []);
    console.log(
      JSON.stringify({
        browserNetworkOfflineOnline: true,
        reconnectedWithoutReload: true,
        pageErrors: 0,
      }),
    );
  } else {
    for (const [name, width, height] of [
      ["desktop", 1366, 900],
      ["mobile", 390, 844],
    ]) {
      await page.setViewportSize({ width, height });
      await page.goto("about:blank");
      await page.goto(
        "http://localhost:5459/local-network#invite=aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa&installation=wrong-install&secret=synthetic",
      );
      await page.locator("#devices .device").waitFor();
      await page.locator("#local-identity-panel").waitFor();
      await page.getByText("Pendiente de confirmar", { exact: true }).waitFor();
      await page.getByRole("button", { name: "Revisar identidad" }).click();
      await page.locator("#enrollment-approval").waitFor();
      await page
        .locator("#enrollment-decide input[name=current_password]")
        .fill("Private-Synthetic-923!");
      await page.getByRole("button", { name: "Volver", exact: true }).click();
      assert.equal(
        await page
          .locator("#enrollment-decide input[name=current_password]")
          .inputValue(),
        "",
      );
      await page.locator("#employee-assistance").waitFor();
      await page
        .locator("#enrollment-request input[name=email]")
        .fill("employee@example.test");
      await page.locator("#enrollment-request select").selectOption("password");
      await page.locator("input[name=name]").fill("SIMULADO");
      await page.locator("#pair-form button").click();
      await page
        .getByText(
          "El código pertenece a otra instalación. Solicita uno nuevo.",
          { exact: true },
        )
        .waitFor();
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
      await page.getByRole("button", { name: "Revisar identidad" }).click();
      assert.equal(
        await page.evaluate(
          () =>
            document.querySelector("dialog").getBoundingClientRect().width <=
            innerWidth,
        ),
        true,
      );
      await page.screenshot({
        path: resolve(out, name + "-approval.png"),
        fullPage: true,
      });
      await page.getByRole("button", { name: "Volver", exact: true }).click();
    }
    await page.goto("about:blank");
    await page.goto(
      "http://localhost:5459/local-network#invite=aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa&installation=11111111-1111-4111-8111-111111111111&secret=synthetic&ca=wrong",
    );
    await page.locator("#devices .device").waitFor();
    await page.locator("input[name=name]").fill("SIMULADO");
    await page.locator("#pair-form button").click();
    await page
      .getByText(
        "La huella no coincide. Solicita al administrador un nuevo enlace verificado.",
        { exact: true },
      )
      .waitFor();
    assert.equal(pairingRequests, 0);
    await page.locator("#employee-assistance").waitFor();
    await page
      .locator("#enrollment-request input[name=email]")
      .fill("invalid@example.test");
    await page.locator("#enrollment-request button").click();
    await page
      .getByText("Solicitud no autorizada de prueba", { exact: true })
      .waitFor();
    assert.equal(
      await page.evaluate(() => sessionStorage.getItem("nx-local-enrollment")),
      null,
    );
    assert.deepEqual(errors, []);
    console.log(
      JSON.stringify({
        ui: "synthetic interception only",
        viewports: 2,
        wrongInstallationBlocked: true,
        pageErrors: 0,
        screenshots: out,
      }),
    );
  }
} finally {
  await browser.close();
}
