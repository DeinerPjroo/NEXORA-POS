import { createServer, request as upstream } from "node:http";
import { readFileSync, statSync, existsSync, writeFileSync } from "node:fs";
import { resolve, extname } from "node:path";
import { createHash } from "node:crypto";
import { printers, simulate } from "./print-lab.mjs";
import { createRequire } from "node:module";

const root = resolve(import.meta.dirname, "../.."),
  web = resolve(root, ".runtime/a4/web");
const { WebSocketServer } = createRequire(
  resolve(root, ".runtime/a4/tooling/package.json"),
)("ws");
const sockets = new WebSocketServer({
  noServer: true,
  maxPayload: 64,
  perMessageDeflate: false,
});
sockets.on("connection", (socket) =>
  socket.on("message", (data, binary) => {
    if (binary || data.toString() !== "ping") {
      socket.close(1008, "Synthetic echo only");
      return;
    }
    socket.send("pong-demo");
  }),
);
const mime = {
  ".html": "text/html; charset=utf-8",
  ".js": "text/javascript",
  ".css": "text/css",
  ".svg": "image/svg+xml",
  ".woff2": "font/woff2",
  ".png": "image/png",
  ".jpg": "image/jpeg",
};
const csp =
  "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self' ws://127.0.0.1:5204; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'";
const server = createServer((req, res) => {
  try {
    const url = new URL(req.url, "http://127.0.0.1:5204");
    if (req.headers.host !== "127.0.0.1:5204") {
      res.writeHead(403).end();
      return;
    }
    res.setHeader("Content-Security-Policy", csp);
    res.setHeader("X-Content-Type-Options", "nosniff");
    res.setHeader("Cache-Control", "no-store");
    if (url.pathname === "/__a4_identity") {
      res.setHeader("Content-Type", "application/json");
      res.end(
        JSON.stringify({
          application: "nexora-a4",
          synthetic: true,
          backend: 8024,
        }),
      );
      return;
    }
    if (url.pathname === "/lab/controls.js" && req.method === "GET") {
      res.setHeader("Content-Type", "text/javascript");
      res.end(
        readFileSync(resolve(root, "experiments/desktop-a4/controls.js")),
      );
      return;
    }
    if (url.pathname === "/lab/printers" && req.method === "GET") {
      printers()
        .then((rows) => {
          res.setHeader("Content-Type", "application/json");
          res.end(JSON.stringify(rows));
        })
        .catch(() => res.writeHead(503).end("{}"));
      return;
    }
    if (url.pathname === "/lab/print" && req.method === "POST") {
      if (
        req.headers.origin !== "http://127.0.0.1:5204" ||
        req.headers["content-type"] !== "application/json"
      ) {
        res.writeHead(403).end();
        return;
      }
      let body = "";
      req.on("data", (data) => {
        body += data;
        if (body.length > 1024) req.destroy();
      });
      req.on("end", () => {
        try {
          const result = simulate(JSON.parse(body));
          res.setHeader("Content-Type", "application/json");
          res.end(JSON.stringify(result));
        } catch {
          res
            .writeHead(422, { "Content-Type": "application/json" })
            .end(
              JSON.stringify({
                message: "Solicitud de impresión simulada rechazada.",
              }),
            );
        }
      });
      return;
    }
    if (
      url.pathname.startsWith("/api/") ||
      url.pathname.startsWith("/sanctum/")
    ) {
      const proxy = upstream(
        {
          host: "127.0.0.1",
          port: 8024,
          path: req.url,
          method: req.method,
          headers: { ...req.headers, host: "127.0.0.1:5204" },
        },
        (response) => {
          res.writeHead(response.statusCode, response.headers);
          response.pipe(res);
        },
      );
      proxy.on("error", () => {
        if (!res.headersSent)
          res.writeHead(503, { "Content-Type": "application/json" });
        res.end(
          JSON.stringify({
            message:
              "Servidor sintetico desconectado; no se confirma ninguna operacion.",
          }),
        );
      });
      req.pipe(proxy);
      return;
    }
    if (req.method !== "GET") {
      res.writeHead(405).end();
      return;
    }
    const candidate = resolve(web, "." + decodeURIComponent(url.pathname));
    if (candidate !== web && !candidate.startsWith(web + "\\")) {
      res.writeHead(403).end();
      return;
    }
    const path =
      existsSync(candidate) && statSync(candidate).isFile()
        ? candidate
        : resolve(web, "index.html");
    res.setHeader(
      "Content-Type",
      mime[extname(path)] ?? "application/octet-stream",
    );
    const content = readFileSync(path);
    res.end(
      extname(path) === ".html"
        ? content
            .toString()
            .replace(
              "</body>",
              '<script type="module" src="/lab/controls.js"></script></body>',
            )
        : content,
    );
  } catch {
    if (!res.headersSent) res.writeHead(400);
    res.end("Invalid laboratory request");
  }
});
server.headersTimeout = 5000;
server.requestTimeout = 10000;
server.maxHeadersCount = 40;
server.on("upgrade", (request, socket, head) => {
  if (
    request.headers.host !== "127.0.0.1:5204" ||
    request.url !== "/lab/ws" ||
    request.headers.origin !== "http://127.0.0.1:5204"
  ) {
    socket.destroy();
    return;
  }
  sockets.handleUpgrade(request, socket, head, (ws) =>
    sockets.emit("connection", ws, request),
  );
});
server.listen(5204, "127.0.0.1", () =>
  console.log("Nexora A4 synthetic-only 127.0.0.1:5204"),
);
