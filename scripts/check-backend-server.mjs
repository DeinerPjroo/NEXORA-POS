import { createServer } from "node:net";
import { createHash } from "node:crypto";
import { realpathSync } from "node:fs";

// Read-only lifecycle probe; never stops or reconfigures another service.
const argument = process.argv[2];
const port =
  argument && /^--port=([0-9]{1,5})$/.test(argument)
    ? Number(argument.slice(7))
    : argument
      ? NaN
      : 8001;
if (
  process.argv.length > 3 ||
  !Number.isInteger(port) ||
  port < 1024 ||
  port > 65535 ||
  [3306, 3308, 3318, 3319, 3320].includes(port)
)
  process.exit(1);
const state = await new Promise((resolve) => {
  const server = createServer();
  server.once("error", (error) =>
    resolve(error.code === "EADDRINUSE" ? "occupied" : "unsafe"),
  );
  server.listen({ host: "127.0.0.1", port, exclusive: true }, () =>
    server.close(() => resolve("free")),
  );
});
if (state === "free") process.exit(2);
if (state === "occupied") {
  try {
    const response = await fetch(`http://127.0.0.1:${port}/__nexora_backend`, {
      signal: AbortSignal.timeout(4000),
      redirect: "error",
    });
    const raw = await response.text();
    const marker =
      response.ok &&
      raw.length <= 4096 &&
      response.headers.get("content-type")?.includes("application/json")
        ? JSON.parse(raw)
        : null;
    const workspace = createHash("sha256")
      .update(
        realpathSync(new URL("../backend", import.meta.url))
          .replaceAll("\\", "/")
          .toLowerCase(),
      )
      .digest("hex");
    if (
      marker?.application === "nexora-pos" &&
      marker?.kind === "laravel-development" &&
      marker?.workspace === workspace
    ) {
      console.log(
        `Nexora backend ya esta disponible: http://127.0.0.1:${port}`,
      );
      process.exit(0);
    }
  } catch {}
}
console.error(
  "Puerto ocupado o no verificable para este proyecto. No se inicio ni detuvo ningun proceso.",
);
process.exit(1);
