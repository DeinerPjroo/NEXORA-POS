import { writeFileSync, readFileSync } from "node:fs";
import { resolve } from "node:path";
import assert from "node:assert/strict";
import { launch, delay } from "./measure.mjs";
import { lab, login, api } from "./harness.mjs";
const engine = process.argv[2];
if (!["electron", "tauri"].includes(engine)) throw Error("engine required");
const client = await launch(engine),
  page = client.page;
page.setDefaultTimeout(45000);
const report = {
  engine,
  scope:
    "HTTP real Laravel synthetic profile; WS echo only, not Reverb/Sync; no TLS trust-store changes",
};
try {
  await login(page);
  await page.goto("http://127.0.0.1:5204/pos");
  await page
    .getByText("Mesa DEMO 1", { exact: true })
    .waitFor({ timeout: 60000 });
  report.websocket = [];
  for (let n = 0; n < 2; n++) {
    const reply = await page.evaluate(
      () =>
        new Promise((ok, fail) => {
          const socket = new WebSocket("ws://127.0.0.1:5204/lab/ws");
          const timeout = setTimeout(() => {
            socket.close();
            fail(Error("WS timed out"));
          }, 5000);
          socket.onopen = () => socket.send("ping");
          socket.onmessage = (event) => {
            clearTimeout(timeout);
            socket.close();
            ok(event.data);
          };
          socket.onerror = () => {
            clearTimeout(timeout);
            fail(Error("WS failed"));
          };
        }),
    );
    assert.equal(reply, "pong-demo");
    report.websocket.push(reply);
  }
  report.reconnectedWebSocket = true;
  const sameOrigin = await page.evaluate(async () => {
    const response = await fetch("/api/v1/categories", {
      method: "POST",
      credentials: "include",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
      },
      body: "{}",
    });
    return response.status;
  });
  assert.equal(sameOrigin, 422);
  report.sameOriginFetchMetadataAcceptedBeforeValidation = sameOrigin;
  const csrf = await page.request.post(
    "http://127.0.0.1:5204/api/v1/categories",
    {
      headers: {
        Origin: "http://127.0.0.1:5204",
        "Sec-Fetch-Site": "cross-site",
        Accept: "application/json",
        "Content-Type": "application/json",
      },
      data: {},
    },
  );
  assert.equal(csrf.status(), 419);
  report.crossSiteWithoutCsrfRejected = csrf.status();
  const cookies = await page.context().cookies();
  report.httpOnlySession = cookies.some(
    (c) => c.name === "nexora_a4_session" && c.httpOnly,
  );
  assert.ok(report.httpOnlySession);
  await page.context().setOffline(true);
  report.offlineRejected = await page.evaluate(async () => {
    try {
      await fetch("/api/v1/auth/me");
      return false;
    } catch {
      return true;
    }
  });
  assert.ok(report.offlineRejected);
  await page.context().setOffline(false);
  await api(page, "auth/me");
  report.httpRecovered = true;
  const privateResponse = await page.request.get(
    "http://127.0.0.1:5204/.runtime/a4/application.private.json",
  );
  const text = await privateResponse.text();
  const credentials = JSON.parse(
    readFileSync(resolve(lab, "application.private.json")),
  );
  assert.ok(!text.includes(credentials.password));
  report.privateFileNotExposed = true;
  const badPrint = await page.request.post("http://127.0.0.1:5204/lab/print", {
    headers: {
      Origin: "http://127.0.0.1:5205",
      "Content-Type": "application/json",
    },
    data: { key: crypto.randomUUID(), paper: 80, kind: "receipt" },
  });
  assert.equal(badPrint.status(), 403);
  report.foreignPrintOriginDenied = true;
  await page
    .getByRole("button", { name: "Pantalla completa", exact: true })
    .click();
  await delay(300);
  report.htmlFullscreen = await page.evaluate(
    () => !!document.fullscreenElement,
  );
  if (report.htmlFullscreen)
    await page.evaluate(() => document.exitFullscreen());
  if (engine === "electron")
    report.nativePrinterCount = (
      await page.evaluate(() => window.nexoraLab.printers())
    ).length;
  writeFileSync(
    resolve(lab, engine + "-transport.private.json"),
    JSON.stringify(report, null, 2),
  );
  console.log(JSON.stringify(report));
} finally {
  await page
    .context()
    .setOffline(false)
    .catch(() => {});
  await client.close();
}
