import { createServer, request } from "node:http";
import { networkInterfaces } from "node:os";

// Test-only byte-preserving transport. Never targets the development API or database.
if (process.env.NEXORA_E2E_CAPTURE_PROXY !== "1") {
  console.error("Este proxy requiere el iniciador E2E aislado.");
  process.exit(1);
}
const host = "192.168.1.4";
const port = 5197;
const upstream = "http://127.0.0.1:5199";
if (
  !Object.values(networkInterfaces())
    .flat()
    .some((address) => address?.address === host)
) {
  console.error(
    "La IP privada de pruebas no pertenece a este equipo; no se cambio la red.",
  );
  process.exit(1);
}
try {
  const response = await fetch(`${upstream}/__nexora_dev`, {
    signal: AbortSignal.timeout(4000),
  });
  const marker = await response.json();
  if (
    !response.ok ||
    marker.application !== "nexora-pos" ||
    marker.kind !== "vite-development" ||
    marker.capture !== false
  )
    throw new Error("identity");
} catch {
  console.error("No se verifico el frontend E2E5199; no se inicio el proxy.");
  process.exit(1);
}
const server = createServer((incoming, outgoing) => {
  if (incoming.url === "/__nexora_e2e_capture") {
    outgoing.writeHead(200, {
      "Content-Type": "application/json",
      "Cache-Control": "no-store",
    });
    outgoing.end(JSON.stringify({ application: "nexora-e2e-capture-proxy" }));
    return;
  }
  const forwarded = request(
    `${upstream}${incoming.url}`,
    {
      method: incoming.method,
      headers: { ...incoming.headers, host: "127.0.0.1:5199" },
    },
    (response) => {
      outgoing.writeHead(response.statusCode ?? 502, response.headers);
      response.pipe(outgoing);
    },
  );
  forwarded.on("error", () => {
    if (!outgoing.headersSent)
      outgoing.writeHead(502, { "Content-Type": "text/plain" });
    outgoing.end("Transporte E2E no disponible.");
  });
  incoming.on("aborted", () => forwarded.destroy());
  incoming.pipe(forwarded);
});
server.on("error", () => {
  console.error(
    "Puerto E2E5197 ocupado o no disponible; no se detuvo otro servicio.",
  );
  process.exit(1);
});
server.listen({ host, port, exclusive: true }, () =>
  console.log(
    "Proxy E2E Capture5197 listo; destino fijo5199, sin cambios de firewall.",
  ),
);
for (const signal of ["SIGINT", "SIGTERM"])
  process.on(signal, () => server.close(() => process.exit(0)));
