import { spawn, spawnSync } from "node:child_process";
import { fileURLToPath } from "node:url";
import { resolve } from "node:path";

if (
  process.env.NEXORA_CAPTURE_SERVER !== "1" ||
  !["http://127.0.0.1:8001", "http://127.0.0.1:8011"].includes(
    process.env.NEXORA_API_URL,
  )
) {
  console.error("Usa el iniciador Capture con su API propia configurada.");
  process.exit(1);
}
const frontend = fileURLToPath(new URL("../frontend/", import.meta.url));
const vite = resolve(frontend, "node_modules/vite/bin/vite.js");
const options = {
  cwd: frontend,
  env: process.env,
  stdio: "inherit",
  windowsHide: true,
};
const build = spawnSync(process.execPath, [vite, "build"], options);
if (build.status !== 0) process.exit(build.status ?? 1);
const server = spawn(
  process.execPath,
  [vite, "preview", ...process.argv.slice(2)],
  options,
);
server.on("exit", (code) => process.exit(code ?? 0));
server.on("error", () => {
  console.error("No se pudo iniciar Capture.");
  process.exit(1);
});
for (const signal of ["SIGINT", "SIGTERM"])
  process.on(signal, () => server.kill());
