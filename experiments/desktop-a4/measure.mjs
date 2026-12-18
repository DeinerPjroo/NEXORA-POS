import { readFileSync, writeFileSync, createWriteStream } from "node:fs";
import { resolve } from "node:path";
import { spawn, execFileSync } from "node:child_process";
import { performance } from "node:perf_hooks";
import { createServer } from "node:net";
import assert from "node:assert/strict";
import {
  lab,
  root,
  chromium,
  launchElectron,
  login,
  seed,
  api,
  packageDirectory,
} from "./harness.mjs";

export const delay = (ms) => new Promise((r) => setTimeout(r, ms));
export async function launchTauri() {
  await new Promise((ok, fail) => {
    const s = createServer();
    s.once("error", fail);
    s.listen(9227, "127.0.0.1", () => s.close(ok));
  });
  const output = createWriteStream(resolve(lab, "tauri-run.private.log"), {
    flags: "a",
  });
  const child = spawn(
    process.env.NEXORA_A4_PACKAGED === "1"
      ? resolve(packageDirectory("tauri"), "nexora-desktop-a4.exe")
      : resolve(lab, "tauri-target/release/nexora-desktop-a4.exe"),
    [],
    {
      cwd: root,
      windowsHide: true,
      env: {
        ...process.env,
        NEXORA_A4_SHOW: "0",
        WEBVIEW2_ADDITIONAL_BROWSER_ARGUMENTS:
          "--remote-debugging-port=9227 --remote-debugging-address=127.0.0.1",
      },
      stdio: ["ignore", "pipe", "pipe"],
    },
  );
  child.stdout.pipe(output);
  child.stderr.pipe(output);
  for (let n = 0; n < 150; n++) {
    try {
      const response = await fetch("http://127.0.0.1:9227/json/version");
      if (response.ok) break;
    } catch {}
    if (child.exitCode !== null) throw Error("Tauri exited " + child.exitCode);
    await delay(100);
  }
  const browser = await chromium.connectOverCDP("http://127.0.0.1:9227");
  let page;
  for (let n = 0; n < 100; n++) {
    page = browser
      .contexts()
      .flatMap((c) => c.pages())
      .find((p) => p.url().startsWith("http://127.0.0.1:5204"));
    if (page) break;
    await delay(100);
  }
  if (!page) throw Error("No A4 WebView target");
  return {
    page,
    pid: child.pid,
    browser,
    async close() {
      await browser.close();
      if (child.exitCode === null) child.kill();
      await delay(500);
      output.end();
    },
  };
}
export function processes(pid) {
  const script = `$p=@(Get-CimInstance Win32_Process | Where-Object { $_.Name -in @('electron.exe','nexora-desktop-a4.exe','msedgewebview2.exe') }); $p | Select-Object ProcessId,ParentProcessId,WorkingSetSize,PrivatePageCount,KernelModeTime,UserModeTime | ConvertTo-Json -Compress`;
  const raw = execFileSync(
    "powershell.exe",
    ["-NoProfile", "-NonInteractive", "-Command", script],
    { encoding: "utf8", windowsHide: true, timeout: 20000 },
  );
  const rows = raw.trim() ? JSON.parse(raw) : [];
  const list = Array.isArray(rows) ? rows : [rows];
  const ids = new Set([pid]);
  let previous = 0;
  while (ids.size !== previous) {
    previous = ids.size;
    for (const row of list)
      if (ids.has(row.ParentProcessId)) ids.add(row.ProcessId);
  }
  const owned = list.filter((row) => ids.has(row.ProcessId));
  return {
    processes: owned.length,
    rssMiB:
      owned.reduce((sum, r) => sum + Number(r.WorkingSetSize), 0) / 1024 ** 2,
    privateCommitMiB:
      owned.reduce((sum, r) => sum + Number(r.PrivatePageCount), 0) / 1024 ** 2,
    cpuSeconds: owned.reduce(
      (sum, r) =>
        sum + (Number(r.KernelModeTime) + Number(r.UserModeTime)) / 1e7,
      0,
    ),
  };
}
export async function launch(engine) {
  if (engine === "electron") {
    const app = await launchElectron();
    return {
      page: await app.firstWindow(),
      pid: app.process().pid,
      app,
      close: () => app.close(),
    };
  }
  return launchTauri();
}
export async function sample(engine, index) {
  const started = performance.now(),
    client = await launch(engine),
    page = client.page;
  page.setDefaultTimeout(45000);
  const errors = [];
  page.on("pageerror", (e) => errors.push(e.message));
  try {
    await page.locator("body").waitFor();
    const documentMs = performance.now() - started;
    await login(page);
    const data = await seed(page);
    await page.setViewportSize({ width: 1366, height: 768 });
    const begin = performance.now();
    const response = await page.goto("http://127.0.0.1:5204/pos");
    const cspResponseHeader = await response.headerValue(
      "content-security-policy",
    );
    await page
      .getByText("Mesa DEMO 1", { exact: true })
      .waitFor({ timeout: 60000 });
    await page
      .getByText("Hamburguesa DEMO 02", { exact: true })
      .waitFor({ timeout: 60000 });
    const terminalReadyMs = performance.now() - begin;
    const idle0 = processes(client.pid);
    const t = performance.now();
    await delay(3000);
    const idle1 = processes(client.pid);
    const idleWallSeconds = (performance.now() - t) / 1000;
    await page.screenshot({ path: resolve(lab, `${engine}-pos-${index}.png`) });
    const security = await page.evaluate(() => ({
      node: typeof window.require,
      process: typeof window.process,
      bridge: window.nexoraLab ? Object.keys(window.nexoraLab) : [],
      origin: location.origin,
      metaCsp: !!document.querySelector(
        'meta[http-equiv="Content-Security-Policy"]',
      ),
    }));
    security.cspResponseHeader = cspResponseHeader;
    assert.equal(security.node, "undefined");
    assert.equal(security.process, "undefined");
    const controls = page.getByRole("button", {
      name: "A4 · Datos ficticios · Impresoras",
      exact: true,
    });
    const modalStart = performance.now();
    await controls.click();
    await page.getByRole("dialog").waitFor();
    const modalMs = performance.now() - modalStart;
    await page
      .getByRole("button", { name: "Simular receipt 80 mm", exact: true })
      .click();
    await page
      .getByRole("status")
      .filter({ hasText: "Archivo generado" })
      .waitFor();
    await page
      .getByRole("button", { name: "Cerrar laboratorio", exact: true })
      .click();
    const after = processes(client.pid);
    return {
      engine,
      index,
      distribution:
        process.env.NEXORA_A4_PACKAGED === "1"
          ? "portable-package"
          : "source-host/release-runtime",
      coldDefinition:
        index === 0
          ? "first recorded launch; existing profiles and OS caches retained; not a true OS-cold test"
          : "subsequent launch; caches/profile retained",
      documentMs,
      terminalReadyMs,
      modalMs,
      idle: idle1,
      idleWallSeconds,
      idleSingleCoreCpuPercent:
        (100 * (idle1.cpuSeconds - idle0.cpuSeconds)) / idleWallSeconds,
      active: after,
      security,
      errors,
      browser: page.context().browser()?.version(),
    };
  } finally {
    await client.close();
  }
}
if (process.argv[1] === import.meta.filename) {
  const engine = process.argv[2];
  if (!["electron", "tauri"].includes(engine)) throw Error("engine required");
  const results = [];
  for (let n = 0; n < 3; n++) {
    results.push(await sample(engine, n));
    writeFileSync(
      resolve(
        lab,
        `${engine}${process.env.NEXORA_A4_PACKAGED === "1" ? "-packaged" : ""}-measurements.private.json`,
      ),
      JSON.stringify(results, null, 2),
    );
    console.log(engine, n, "ready", Math.round(results.at(-1).terminalReadyMs));
  }
}
