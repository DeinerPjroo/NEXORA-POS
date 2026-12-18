const { app, BrowserWindow, ipcMain, dialog } = require("electron");
const { performance } = require("node:perf_hooks");
const path = require("node:path");
const started = performance.now(),
  origin = "http://127.0.0.1:5204";
const lab =
  process.env.NEXORA_A4_LAB_ROOT ||
  path.resolve(__dirname, "../../../.runtime/a4");
app.setPath("userData", path.join(lab, "electron-profile"));
app.setPath("crashDumps", path.join(lab, "electron-crashes"));
app.commandLine.appendSwitch("disable-background-networking");
let main;
function allowed(event) {
  if (
    event.sender !== main.webContents ||
    event.senderFrame !== main.webContents.mainFrame ||
    new URL(event.senderFrame.url).origin !== origin
  )
    throw Error("Untrusted IPC sender");
}
app.whenReady().then(async () => {
  main = new BrowserWindow({
    width: 1366,
    height: 900,
    show: process.env.NEXORA_A4_SHOW === "1",
    backgroundColor: "#1769CB",
    webPreferences: {
      preload: path.join(__dirname, "preload.cjs"),
      sandbox: true,
      contextIsolation: true,
      nodeIntegration: false,
      webSecurity: true,
      allowRunningInsecureContent: false,
      spellcheck: false,
    },
  });
  main.webContents.setWindowOpenHandler(() => ({ action: "deny" }));
  main.webContents.on("will-navigate", (event, url) => {
    if (new URL(url).origin !== origin) event.preventDefault();
  });
  const trustedFullscreen = (wc, permission, url) => {
    try {
      return (
        wc === main.webContents &&
        permission === "fullscreen" &&
        new URL(url).origin === origin
      );
    } catch {
      return false;
    }
  };
  main.webContents.session.setPermissionRequestHandler(
    (wc, permission, callback, details) =>
      callback(
        trustedFullscreen(wc, permission, details.requestingUrl || wc.getURL()),
      ),
  );
  main.webContents.session.setPermissionCheckHandler(
    (wc, permission, requestingOrigin) =>
      trustedFullscreen(wc, permission, requestingOrigin),
  );
  main.webContents.session.webRequest.onBeforeRequest((details, callback) => {
    let ok = false;
    try {
      const url = new URL(details.url);
      ok =
        url.origin === origin ||
        (url.origin === "ws://127.0.0.1:5204" && url.pathname === "/lab/ws");
    } catch {}
    callback({ cancel: !ok });
  });
  ipcMain.handle("a4:printers", (event) => {
    allowed(event);
    return main.webContents
      .getPrintersAsync()
      .then((rows) =>
        rows.map(({ name, isDefault, status }) => ({
          name,
          isDefault,
          status,
        })),
      );
  });
  ipcMain.handle("a4:info", (event) => {
    allowed(event);
    return {
      engine: "Electron",
      version: process.versions.electron,
      synthetic: true,
      startupMs: performance.now() - started,
    };
  });
  main.webContents.on("did-finish-load", () =>
    console.log(
      JSON.stringify({
        event: "window-loaded",
        milliseconds: performance.now() - started,
      }),
    ),
  );
  await main.loadURL(origin + "/ingresar");
});
app.on("window-all-closed", () => app.quit());
