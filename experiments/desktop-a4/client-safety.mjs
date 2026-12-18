import { writeFileSync } from "node:fs";
import { resolve } from "node:path";
import assert from "node:assert/strict";
import { performance } from "node:perf_hooks";
import { launch, processes, delay } from "./measure.mjs";
import { lab, login } from "./harness.mjs";
const engine = process.argv[2];
if (!["electron", "tauri"].includes(engine)) throw Error("engine required");
const client = await launch(engine),
  page = client.page;
page.setDefaultTimeout(45000);
const report = {
  engine,
  errors: [],
  physicalTouch: false,
  multiMonitorPhysical: false,
};
page.on("pageerror", (error) => report.errors.push(error.message));
try {
  await login(page);
  const response = await page.goto("http://127.0.0.1:5204/pos");
  report.cspHeader = await response.headerValue("content-security-policy");
  assert.ok(report.cspHeader.includes("object-src 'none'"));
  await page
    .getByText("Mesa DEMO 1", { exact: true })
    .waitFor({ timeout: 60000 });
  const snapshot = await page.evaluate(() => ({
    require: typeof window.require,
    process: typeof window.process,
    bridge: window.nexoraLab ? Object.keys(window.nexoraLab) : [],
    servedScriptEvalBlocked: document.documentElement.dataset.a4EvalBlocked,
  }));
  assert.equal(snapshot.require, "undefined");
  assert.equal(snapshot.process, "undefined");
  assert.equal(snapshot.servedScriptEvalBlocked, "true");
  report.security = snapshot;
  const count = page.context().pages().length;
  await page.evaluate(() => window.open("http://127.0.0.1:5205/forbidden"));
  await delay(500);
  assert.equal(page.context().pages().length, count);
  report.popupsDenied = true;
  const before = page.url();
  await page
    .evaluate(() => {
      location.href = "http://127.0.0.1:5205/forbidden";
    })
    .catch(() => {});
  await delay(500);
  assert.equal(page.url(), before);
  report.foreignNavigationDenied = true;
  const stop = await page.context().newCDPSession(page);
  await stop.send("Page.stopLoading");
  await stop.detach();
  await page.goto("http://127.0.0.1:5204/pos");
  await page
    .getByText("Mesa DEMO 1", { exact: true })
    .waitFor({ timeout: 60000 });
  await page
    .getByRole("button", { name: "Pantalla completa", exact: true })
    .click();
  await delay(300);
  report.htmlFullscreen = await page.evaluate(
    () => !!document.fullscreenElement,
  );
  if (report.htmlFullscreen)
    await page.evaluate(() => document.exitFullscreen());
  if (engine === "electron") {
    report.displays = await client.app.evaluate(({ screen }) =>
      screen
        .getAllDisplays()
        .map((d) => ({
          width: d.size.width,
          height: d.size.height,
          scale: d.scaleFactor,
        })),
    );
    report.kiosk = await client.app.evaluate(({ BrowserWindow }) => {
      const w = BrowserWindow.getAllWindows()[0];
      try {
        w.setKiosk(true);
        return w.isKiosk();
      } finally {
        w.setKiosk(false);
      }
    });
    report.kioskExit =
      "Native test controller restored kiosk immediately; not a production administrator-exit implementation";
  }
  report.viewports = [];
  for (const dimensions of [
    { width: 1024, height: 600 },
    { width: 1366, height: 768 },
    { width: 1920, height: 1080 },
  ]) {
    await page.setViewportSize(dimensions);
    report.viewports.push({
      ...dimensions,
      horizontalOverflow: await page.evaluate(
        () => document.documentElement.scrollWidth > innerWidth + 1,
      ),
    });
  }
  await page.setViewportSize({ width: 1366, height: 768 });
  const start = processes(client.pid),
    clock = performance.now();
  let turns = 0;
  while (performance.now() - clock < 120000) {
    await page
      .getByRole("button", {
        name: turns % 2 ? "Pizzas demo" : "Bebidas demo",
        exact: true,
      })
      .click();
    turns++;
    await delay(2000);
  }
  const end = processes(client.pid),
    seconds = (performance.now() - clock) / 1000;
  report.soak = {
    seconds,
    turns,
    start,
    end,
    singleCoreCpuPercent: (100 * (end.cpuSeconds - start.cpuSeconds)) / seconds,
  };
  report.memoryDeltaMiB = end.rssMiB - start.rssMiB;
  writeFileSync(
    resolve(lab, engine + "-safety.private.json"),
    JSON.stringify(report, null, 2),
  );
  console.log(JSON.stringify(report));
} catch (error) {
  await page
    .screenshot({ path: resolve(lab, engine + "-safety-failure.png") })
    .catch(() => {});
  writeFileSync(
    resolve(lab, engine + "-safety-failure.private.json"),
    JSON.stringify({ error: error.message, report }, null, 2),
  );
  throw error;
} finally {
  await client.close();
}
