import {
  phpDiagnostic,
  cloudRoute,
  writeLabDiagnostic,
} from "./lab-diagnostics.mjs";
import { randomUUID } from "node:crypto";
import {
  assertSupervised,
  supervisionEnvironment,
} from "../scripts/lib/b4-supervision.mjs";
import { createServer } from "node:https";
import { readFileSync, realpathSync, statSync, writeFileSync } from "node:fs";
import { spawn } from "node:child_process";
import { resolve, extname } from "node:path";

// Loopback-only laboratory endpoint. Configuration and TLS private material are
// supplied by the private coordinator, never by an HTTP request.
const file = realpathSync(process.argv[2]);
const c = JSON.parse(readFileSync(file, "utf8"));
if (
  c.role !== "b4-cloud-exchange" ||
  c.host !== `127.0.0.1:${c.port}` ||
  c.environment.DB_PORT !== "3322"
)
  throw Error("Cloud laboratory binding rejected");
assertSupervised("cloud-https");
const workers = new Set();
let supervisionBlocked = false;
const server = createServer(
  { key: c.tls.key, cert: c.tls.cert, minVersion: "TLSv1.2" },
  (req, res) => {
    try {
      assertSupervised("cloud-https-request");
    } catch {
      res.writeHead(503).end();
      return;
    }
    res.setHeader("Cache-Control", "no-store");
    if (req.headers.host !== c.host) return res.writeHead(421).end();
    if (req.url.startsWith("/api/")) {
      const requestId = randomUUID();
      const began = process.hrtime.bigint();
      let workerCode = null,
        workerSignal = null,
        stderr = "",
        stderrBytes = 0,
        transportError = null;
      let recorded = false;
      const finishDiagnostic = () => {
        if (recorded) return;
        recorded = true;
        if (!res.writableFinished) transportError ??= "connection_closed";
        writeLabDiagnostic(file + ".diagnostics.jsonl", {
          version: 1,
          request_id: requestId,
          supervision_id: process.env.NEXORA_B4_SUPERVISION_ID,
          route: cloudRoute(req.url),
          method: [
            "GET",
            "POST",
            "PUT",
            "PATCH",
            "DELETE",
            "HEAD",
            "OPTIONS",
          ].includes(req.method)
            ? req.method
            : "other",
          http_status: res.headersSent ? res.statusCode : null,
          elapsed_ms: Number((process.hrtime.bigint() - began) / 1000000n),
          worker_exit_code: workerCode,
          worker_signal: workerSignal,
          transport_error: transportError,
          stderr_truncated: stderrBytes > 16384,
          ...phpDiagnostic(stderr),
        });
      };
      res.once("finish", finishDiagnostic);
      res.once("close", finishDiagnostic);
      let size = 0;
      const chunks = [];
      req.on("data", (b) => {
        size += b.length;
        if (size > 1048576) req.destroy();
        else chunks.push(b);
      });
      req.on("end", () => {
        if (size > 1048576) return;
        const headers = { ...req.headers };
        for (const key of Object.keys(headers))
          if (key.startsWith("x-nexora-")) delete headers[key];
        const child = spawn(
          c.php,
          [
            "-c",
            c.ini,
            resolve(import.meta.dirname, "lab-cloud-http.php"),
            file,
          ],
          {
            cwd: c.backend,
            env: {
              ...supervisionEnvironment(),
              SystemRoot: process.env.SystemRoot,
              WINDIR: process.env.WINDIR,
              PATH: resolve(c.php, "..") + ";C:/Windows/System32",
            },
            windowsHide: true,
            stdio: ["pipe", "pipe", "pipe"],
          },
        );
        workers.add(child);
        let output = Buffer.alloc(0);
        const timer = setTimeout(() => {
          transportError = "worker_timeout";
          child.kill();
        }, 45000);
        child.stdout.on("data", (b) => {
          output = Buffer.concat([output, b]);
          if (output.length > 4194304) {
            transportError = "output_limit";
            child.kill();
          }
        });
        child.stderr.on("data", (b) => {
          if (stderrBytes < 16384)
            stderr += b.subarray(0, 16384 - stderrBytes).toString("utf8");
          stderrBytes += b.length;
        });
        const fail = () => {
          if (!res.headersSent) res.writeHead(503);
          res.end();
        };
        child.on("error", () => {
          transportError = "spawn_error";
          fail();
        });
        child.on("close", (code, signal) => {
          workerCode = code;
          workerSignal = signal;
          workers.delete(child);
          clearTimeout(timer);
          try {
            if (code !== 0) {
              transportError ??= "worker_exit";
              throw Error();
            }
            const r = JSON.parse(output);
            res.writeHead(r.status, r.headers);
            res.end(Buffer.from(r.body, "base64"));
          } catch {
            transportError ??= "response_protocol";
            fail();
          }
        });
        child.stdin.on("error", () => {});
        child.stdin.end(
          JSON.stringify({
            method: req.method,
            url: req.url,
            headers,
            body: Buffer.concat(chunks).toString("base64"),
          }),
        );
      });
      return;
    }
    if (!["GET", "HEAD"].includes(req.method)) return res.writeHead(405).end();
    try {
      const path = decodeURIComponent(req.url.split("?")[0]);
      if (path.includes("..") || path.includes("\\") || path.includes("\0"))
        throw Error();
      let target = resolve(c.site, "." + path);
      try {
        if (!statSync(target).isFile()) target = resolve(c.site, "index.html");
      } catch {
        target = resolve(c.site, "index.html");
      }
      if (!realpathSync(target).startsWith(realpathSync(c.site) + "\\"))
        throw Error();
      res.setHeader(
        "Content-Type",
        {
          ".html": "text/html",
          ".js": "text/javascript",
          ".css": "text/css",
          ".svg": "image/svg+xml",
        }[extname(target)] ?? "application/octet-stream",
      );
      res.end(req.method === "HEAD" ? undefined : readFileSync(target));
    } catch {
      res.writeHead(404).end();
    }
  },
);
server.listen(c.port, "127.0.0.1", () =>
  process.stdout.write(
    JSON.stringify({ ready: true, pid: process.pid }) + "\n",
  ),
);
const supervisionWatch = setInterval(() => {
  try {
    assertSupervised("cloud-https-watch");
  } catch {
    if (!supervisionBlocked) server.close();
    supervisionBlocked = true;
  }
}, 1000);
async function stop() {
  clearInterval(supervisionWatch);
  server.close();
  const until = Date.now() + 50000;
  while (workers.size && Date.now() < until)
    await new Promise((r) => setTimeout(r, 100));
  if (workers.size) throw Error("Cloud laboratory drain timeout");
  writeFileSync(
    file + ".closed.json",
    JSON.stringify({
      pid: process.pid,
      workers: workers.size,
      drained_at: new Date().toISOString(),
      orderly: true,
    }),
  );
}
process.on("SIGTERM", stop);
process.on("SIGINT", stop);
process.stdin.resume();
process.stdin.on("data", (b) => {
  if (b.toString().trim() === "stop") void stop().then(() => process.exit(0));
});
