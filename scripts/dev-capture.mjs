import { readFileSync } from "node:fs";
import { spawn } from "node:child_process";
import { createServer } from "node:net";
import { fileURLToPath } from "node:url";
import { resolve } from "node:path";

const root = fileURLToPath(new URL("../", import.meta.url));
const line = readFileSync(resolve(root, "backend/.env"), "utf8")
  .match(/^NEXORA_CAPTURE_URL=(.*)$/m)?.[1]
  ?.trim()
  .replace(/^['"]|['"]$/g, "");
let url;
try {
  url = new URL(process.env.NEXORA_CAPTURE_URL || line || "");
} catch {
  console.error("Configura NEXORA_CAPTURE_URL en backend/.env.");
  process.exit(1);
}
const host = url.hostname;
const port = Number(url.port);
if (
  url.protocol !== "http:" ||
  !/^(10\.|192\.168\.|172\.(1[6-9]|2[0-9]|3[01])\.)/.test(host) ||
  url.username ||
  url.password ||
  url.pathname !== "/" ||
  url.search ||
  url.hash ||
  !Number.isInteger(port) ||
  port < 1024 ||
  [3306, 3308, 3318, 3319, 3320, 5174, 8001, 8011, 5199].includes(port)
) {
  console.error(
    "Este iniciador requiere una IPv4 privada HTTP y puerto propio (ejemplo http://192.168.1.4:5198). HTTPS se configura en el despliegue.",
  );
  process.exit(1);
}
const available = await new Promise((resolvePort) => {
  const server = createServer();
  server.once("error", () => resolvePort(false));
  server.listen(port, host, () => server.close(() => resolvePort(true)));
});
if (!available) {
  try {
    const response = await fetch(`${url.origin}/__nexora_dev`, {
      signal: AbortSignal.timeout(2000),
    });
    const marker = await response.json();
    if (
      marker.application === "nexora-pos" &&
      marker.capture === true &&
      marker.kind === "vite-development"
    ) {
      console.error(
        "Capture sigue usando el servidor de desarrollo anterior. Reinicia solo Capture y vuelve a ejecutar npm run capture --prefix frontend.",
      );
      process.exit(1);
    }

    if (
      marker.application === "nexora-pos" &&
      marker.capture === true &&
      marker.kind === "vite-preview"
    ) {
      console.log(`Nexora Capture ya esta disponible: ${url.origin}`);
      process.exit(0);
    }
  } catch {}
  console.error(
    "El puerto de Capture esta ocupado o la IP no pertenece a este equipo. No se detuvo ningun proceso.",
  );
  process.exit(1);
}
console.log(
  `Nexora Capture: ${url.origin}. Telefono y caja deben compartir la red privada. No se modifica el firewall ni MariaDB.`,
);
const server = spawn(
  process.execPath,
  [
    resolve(root, "scripts/start-capture-preview.mjs"),
    "--host",
    host,
    "--port",
    String(port),
    "--strictPort",
  ],
  {
    cwd: resolve(root, "frontend"),
    env: {
      ...process.env,
      NEXORA_CAPTURE_SERVER: "1",
      NEXORA_API_URL: "http://127.0.0.1:8001",
    },
    stdio: "inherit",
    windowsHide: true,
  },
);
server.on("exit", (code) => process.exit(code ?? 0));
for (const signal of ["SIGINT", "SIGTERM"])
  process.on(signal, () => server.kill());
