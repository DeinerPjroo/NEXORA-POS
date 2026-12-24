import { fixtureLease } from "./contract.mjs";
import { createServer } from "node:https";
import { request } from "node:http";
import { WebSocketServer } from "ws";
import { selectAddresses, announce } from "./network.mjs";
import { provisionTLS, loadTLS } from "./tls.mjs";
import { readFileSync, writeFileSync } from "node:fs";
import { resolve } from "node:path";

export async function gateway({ root, p, env, handler, event }) {
  let servers = [],
    stopAdvert = () => {},
    closed = false,
    changing = false,
    signature = "",
    hosts = new Set(),
    current = null;
  const wss = new WebSocketServer({ noServer: true, maxPayload: 1024 });
  const backend = (cookie, host) =>
    new Promise((yes) => {
      try {
        fixtureLease(p, env);
      } catch {
        yes(false);
        return;
      }
      const q = request(
        {
          host: "127.0.0.1",
          port: p.backend,
          path: "/api/v1/local-network/whoami",
          headers: {
            host,
            Accept: "application/json",
            Origin: "https://" + host,
            cookie: cookie ?? "",
            "x-nexora-local-proxy": env.NEXORA_LOCAL_PROXY_SECRET,
          },
        },
        (r) => {
          r.resume();
          yes(r.statusCode === 200);
        },
      );
      q.on("error", () => yes(false));
      q.setTimeout(5000, () => {
        q.destroy();
        yes(false);
      });
      q.end();
    });
  async function closeEndpoints() {
    stopAdvert();
    for (const c of wss.clients) {
      c.close(1012, "Servidor de red reconectando");
      c.terminate();
    }
    for (const s of servers) {
      s.closeAllConnections();
      await new Promise((y) => s.close(y));
    }
    servers = [];
    hosts.clear();
  }
  async function refresh() {
    if (closed || changing) return;
    changing = true;
    try {
      fixtureLease(p, env);
      const selected = selectAddresses(p.network),
        addresses = [...new Set(["127.0.0.1", ...selected])];
      current = await provisionTLS(root, p, addresses);
      const next = JSON.stringify([addresses, current.generation]);
      if (signature === next) return;
      await closeEndpoints();
      hosts = new Set(
        [...addresses, `nexora-${p.installation}.local`].map(
          (host) => host + ":" + p.network.port,
        ),
      );
      for (const address of addresses) {
        const server = createServer(
          { cert: current.cert, key: current.key, minVersion: "TLSv1.2" },
          (req, res) => {
            if (!hosts.has(req.headers.host)) {
              res.writeHead(421).end();
              return;
            }
            res.setHeader("Strict-Transport-Security", "max-age=86400");
            if (req.url === "/_nexora/network") {
              res
                .writeHead(200, {
                  "Content-Type": "application/json",
                  "Cache-Control": "no-store",
                })
                .end(
                  JSON.stringify({
                    installation: p.installation,
                    addresses: [...hosts],
                    fingerprint: current.fingerprint,
                    expiresAt: current.expiresAt,
                    localIdentity: p.identityExperiment === true,
                  }),
                );
              return;
            }
            if (req.url === "/_nexora/ca.cer") {
              res
                .writeHead(200, {
                  "Content-Type": "application/pkix-cert",
                  "Cache-Control": "no-store",
                })
                .end(readFileSync(resolve(root, "tls/ca.cer")));
              return;
            }
            if (req.url === "/_nexora/crl.pem") {
              res
                .writeHead(200, {
                  "Content-Type": "application/pkix-crl",
                  "Cache-Control": "no-store",
                })
                .end(current.crl);
              return;
            }
            if (
              req.url === "/local-network" ||
              req.url === "/local-network/manage" ||
              req.url?.startsWith("/local-network/pair")
            ) {
              res
                .writeHead(200, {
                  "Content-Type": "text/html; charset=utf-8",
                  "Cache-Control": "no-store",
                  "X-Content-Type-Options": "nosniff",
                  "Content-Security-Policy":
                    "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'",
                })
                .end(
                  readFileSync(resolve(import.meta.dirname, "network.html")),
                );
              return;
            }
            if (
              req.url === "/local-network/portal.js" ||
              req.url === "/local-network/portal.css"
            ) {
              const css = req.url.endsWith(".css");
              res
                .writeHead(200, {
                  "Content-Type": css ? "text/css" : "text/javascript",
                  "Cache-Control": "no-store",
                })
                .end(
                  readFileSync(
                    resolve(
                      import.meta.dirname,
                      css ? "portal.css" : "portal.js",
                    ),
                  ),
                );
              return;
            }
            handler(req, res);
          },
        );
        // A Wi-Fi interruption can reset the TLS socket while upgrade awaits auth.
        // Keep an error listener on the transport; a client reset must not kill
        // the supervisor or weaken the authorization/CA checks below.
        server.on("secureConnection", (socket) => {
          socket.on("error", () => socket.destroy());
        });
        server.on("tlsClientError", (_error, socket) => socket.destroy());
        server.on("clientError", (_error, socket) => socket.destroy());
        server.on("upgrade", async (req, socket, head) => {
          if (
            !hosts.has(req.headers.host) ||
            req.url !== "/lan/events" ||
            req.headers.origin !== "https://" + req.headers.host ||
            !(await backend(req.headers.cookie, req.headers.host))
          ) {
            socket.end("HTTP/1.1 403 Forbidden\r\nConnection: close\r\n\r\n");
            return;
          }
          wss.handleUpgrade(req, socket, head, (ws) => {
            ws.on("message", () =>
              ws.close(1008, "Canal de estado; no recibe operaciones"),
            );
            ws.credentials = {
              cookie: req.headers.cookie,
              host: req.headers.host,
            };
            ws.send(
              JSON.stringify({
                type: "transport.connected",
                installation: p.installation,
                at: new Date().toISOString(),
              }),
            );
          });
        });
        await new Promise((y, n) => {
          server.once("error", n);
          server.listen(p.network.port, address, y);
        });
        servers.push(server);
      }
      if (p.network.discovery)
        stopAdvert = announce({ ...p, http: p.network.port }, selected, () =>
          event("discovery.unavailable"),
        );
      signature = next;
      event("network.ready");
    } catch (e) {
      writeFileSync(
        resolve(root, "network-error.private.log"),
        String(e?.stack ?? e),
      );
      await closeEndpoints();
      signature = "";
      event("network.unavailable");
      if (!current) throw e;
    } finally {
      changing = false;
    }
  }
  await refresh();
  const timer = setInterval(() => void refresh().catch(() => {}), 5000);
  const heartbeat = setInterval(() => {
    for (const ws of wss.clients) {
      void backend(ws.credentials.cookie, ws.credentials.host).then((ok) => {
        if (!ok) ws.close(4003, "Vinculacion o sesion no disponible");
        else if (ws.readyState === 1)
          ws.send(
            JSON.stringify({
              type: "transport.alive",
              at: new Date().toISOString(),
            }),
          );
      });
    }
  }, 3000);
  return {
    allowed: (host) => hosts.has(host),
    status: () => ({
      ready: servers.length > 0,
      addresses: [...hosts],
      certificate: current
        ? {
            fingerprint: current.fingerprint,
            expiresAt: current.expiresAt,
            generation: current.generation,
          }
        : null,
    }),
    close: async () => {
      closed = true;
      clearInterval(timer);
      clearInterval(heartbeat);
      await closeEndpoints();
      wss.close();
    },
  };
}
