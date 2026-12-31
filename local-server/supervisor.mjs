import { createServer, request } from "node:http";
import { createServer as netServer } from "node:net";
import {
  readFileSync,
  writeFileSync,
  openSync,
  closeSync,
  unlinkSync,
  existsSync,
  statSync,
  realpathSync,
} from "node:fs";
import { resolve, extname } from "node:path";
import { spawn, execFileSync } from "node:child_process";
import { timingSafeEqual, createHash } from "node:crypto";
import {
  installation,
  contained,
  fixtureLease,
  validateEnvironment,
} from "./contract.mjs";
import { recoverBoot } from "./boot.mjs";
import { gateway } from "./gateway.mjs";
import { laboratoryHttp } from "./lab-http.mjs";
import { sitePath, artifact } from './code-artifact.mjs';
import { codeReuseApproval } from './activate-code.mjs';
import { ROOT } from './contract.mjs';
import { assertStorageBudget } from "../scripts/lib/storage-budget.mjs";

export async function serve(path) {
  const { root, p } = installation(path);
  assertStorageBudget(root, "local-supervisor-start", 256 * 1024 ** 2);
  const sid = execFileSync(
    "C:/Windows/System32/whoami.exe",
    ["/user", "/fo", "csv", "/nh"],
    { encoding: "utf8" },
  ).match(/S-1-5-[0-9-]+/)?.[0];
  if (sid !== p.ownerSid)
    throw Error("Execution account differs from installation owner");
  const env = {
    SystemRoot: process.env.SystemRoot,
    WINDIR: process.env.WINDIR,
    PATH: resolve(p.php, "..") + ";C:/Windows/System32",
    ...JSON.parse(
      readFileSync(resolve(root, "environment.private.json"), "utf8"),
    ),
  };
  validateEnvironment(p, env);
  fixtureLease(p, env);
  let supervised = null;
  if (process.env.NEXORA_B4_INTEGRATED === "6-B4") {
    supervised = await import("../scripts/lib/b4-supervision.mjs");
    supervised.assertSupervised("local-supervisor");
    Object.assign(env, supervised.supervisionEnvironment());
  }
  const phpArgs = ["-c", resolve(root, "php.ini")],
    cwd = resolve(root, "backend");
  const php = (args, timeout = 20000) =>
    new Promise((yes, no) => {
      const child = spawn(p.php, [...phpArgs, ...args], {
        cwd,
        env,
        windowsHide: true,
        stdio: ["ignore", "pipe", "pipe"],
      });
      let out = "";
      const timer = setTimeout(() => {
        child.kill();
        no(Error("Private PHP timeout"));
      }, timeout);
      child.stdout.on("data", (b) => {
        out += b;
        if (out.length > 65536) {
          child.kill();
        }
      });
      child.stderr.on("data", () => {});
      child.on("error", (e) => {
        clearTimeout(timer);
        no(e);
      });
      child.on("exit", (code) => {
        clearTimeout(timer);
        code === 0 ? yes(out) : no(Error("Private PHP failed"));
      });
    });
  const probe = () => php([resolve(import.meta.dirname, "probe.php"), root]);
  const pkg = JSON.parse(
    readFileSync(resolve(root, "package-manifest.private.json"), "utf8"),
  );
  if(p.codeArtifact){
    const approval=codeReuseApproval();artifact();
    if(JSON.stringify(pkg.code_approval)!==JSON.stringify(approval)||pkg.helper_sha256!==createHash('sha256').update(readFileSync(resolve(ROOT,'local-server/application.php'))).digest('hex'))throw Error('Code activation approval changed');
  }
  if (
    createHash("sha256").update(readFileSync(p.php)).digest("hex") !==
    pkg.phpSHA256
  )
    throw Error("PHP checksum changed");
  for (const [name, hash] of Object.entries(pkg.files))
    if (
      createHash("sha256")
        .update(readFileSync(contained(root, name)))
        .digest("hex") !== hash
    )
      throw Error("Installed package changed");
  await probe();
  // Reserve all ports before spawning anything. Refuse occupied ports without stopping owners.
  const reservations = [];
  try {
    for (const port of [p.http, p.backend, p.control]) {
      const server = netServer();
      await new Promise((yes, no) => {
        server.once("error", no);
        server.listen(port, p.bind, yes);
      });
      reservations.push(server);
    }
  } catch (e) {
    for (const s of reservations) s.close();
    throw e;
  }
  const lock = resolve(root, "supervisor.lock");
  try {
    const fd = openSync(lock, "wx");
    writeFileSync(
      fd,
      JSON.stringify({ pid: process.pid, installation: p.installation }),
    );
    closeSync(fd);
  } catch (e) {
    for (const s of reservations) s.close();
    throw Error("Existing supervisor lease; no automatic stale lock deletion");
  }
  for (const server of reservations)
    await new Promise((yes) => server.close(yes));
  let stopping = false,
    state = "starting",
    inflight = 0,
    checking = false,
    lastProbe = 0,
    interval,
    lan;
  const children = {},
    attempts = { backend: [], worker: [] };
  const logFd = openSync(resolve(root, "processes.private.log"), "a");
  const events = openSync(resolve(root, "events.private.jsonl"), "a");
  const event = (action) =>
    writeFileSync(
      events,
      JSON.stringify({
        at: new Date().toISOString(),
        action,
        installation: p.installation,
      }) + "\n",
    );
  const http = createServer(),
    control = createServer();
  function launch(kind) {
    const args =
      kind === "backend"
        ? [
            "-S",
            `127.0.0.1:${p.backend}`,
            "-t",
            resolve(cwd, "public"),
            resolve(import.meta.dirname, "router.php"),
          ]
        : [
            "artisan",
            "queue:work",
            "database",
            `--queue=${env.DB_QUEUE}`,
            "--sleep=1",
            "--tries=1",
            "--timeout=30",
            "--memory=128",
          ];
    const child = spawn(p.php, [...phpArgs, ...args], {
      cwd,
      env,
      windowsHide: true,
      stdio: ["ignore", logFd, logFd],
    });
    children[kind] = child;
    child.on("error", () => {
      state = "degraded";
      event(kind + ".spawn_failed");
    });
    child.on("exit", () => {
      if (stopping) return;
      state = "degraded";
      event(kind + ".exited");
      const now = Date.now();
      attempts[kind] = attempts[kind].filter((t) => now - t < 60000);
      if (attempts[kind].length >= 3) {
        state = "failed";
        event(kind + ".restart_limit");
        return;
      }
      attempts[kind].push(now);
      setTimeout(() => {
        if (!stopping) launch(kind);
      }, 1000);
    });
  }
  async function readiness() {
    if (stopping || checking || state === "failed") return;
    if (supervised) {
      try {
        supervised.assertSupervised("local-supervisor-watch");
      } catch {
        await stop();
        return;
      }
    }
    checking = true;
    try {
      fixtureLease(p, env);
      if (Date.now() - lastProbe > 4000) {
        await probe();
        lastProbe = Date.now();
      }
      const result = await fetch(`http://127.0.0.1:${p.backend}/up`, {
        signal: AbortSignal.timeout(10000),
      });
      if (
        !result.ok ||
        !children.worker?.pid ||
        children.worker.exitCode !== null
      )
        throw Error("Dependencies unavailable");
      state = "ready";
    } catch {
      state = "degraded";
    } finally {
      checking = false;
    }
  }
  const authorized = (req) => {
    const actual = Buffer.from(req.headers.authorization ?? ""),
      expected = Buffer.from(
        "Bearer " +
          readFileSync(resolve(root, "control-token.private"), "utf8"),
      );
    return (
      req.headers.host === `127.0.0.1:${p.control}` &&
      actual.length === expected.length &&
      timingSafeEqual(actual, expected)
    );
  };
  async function stop() {
    if (stopping) return;
    stopping = true;
    state = "stopping";
    event("stop.requested");
    clearInterval(interval);
    await lan?.close();
    http.close();
    // Laravel cache prefix is unique per installation. Finish current job before stopping worker.
    await php(["artisan", "queue:restart"]).catch(() =>
      event("worker.drain_failed"),
    );
    const until = Date.now() + 35000;
    while (
      (inflight > 0 || children.worker?.exitCode === null) &&
      Date.now() < until
    )
      await new Promise((y) => setTimeout(y, 200));
    if (inflight > 0 || children.worker?.exitCode === null) {
      state = "drain_timeout";
      event("stop.drain_timeout");
      stopping = false;
      return;
    }
    if (children.backend?.exitCode === null) children.backend.kill();
    control.close();
    event("stop.complete");
    unlinkSync(lock);
    closeSync(logFd);
    closeSync(events);
  }
  control.on("request", (req, res) => {
    res.setHeader("Cache-Control", "no-store");
    if (!authorized(req)) {
      res.writeHead(403).end();
      return;
    }
    if (req.method === "GET" && req.url === "/status") {
      res.setHeader("Content-Type", "application/json");
      res.end(
        JSON.stringify({
          state,
          installation: p.installation,
          pid: process.pid,
          backend: children.backend?.pid,
          worker: children.worker?.pid,
          sqlPort: p.sql.port,
          ...(lan ? { network: lan.status() } : {}),
        }),
      );
    } else if (req.method === "POST" && req.url === "/stop") {
      res.writeHead(202).end();
      void stop();
    } else res.writeHead(404).end();
  });
  const handler = (req, res) => {
    res.setHeader("X-Content-Type-Options", "nosniff");
    res.setHeader("X-Robots-Tag", "noindex, nofollow");
    if (
      !(req.socket.encrypted
        ? lan?.allowed(req.headers.host)
        : req.headers.host === `127.0.0.1:${p.http}`)
    ) {
      res.writeHead(421).end();
      return;
    }
    if (req.url === "/_nexora/ready") {
      res.setHeader("Cache-Control", "no-store");
      res
        .writeHead(state === "ready" ? 200 : 503, {
          "Content-Type": "application/json",
        })
        .end(JSON.stringify({ ready: state === "ready" }));
      return;
    }
    if (p.network && !req.socket.encrypted) {
      res
        .writeHead(426, { "Content-Type": "text/plain" })
        .end("Usa la direccion HTTPS configurada; no hay operacion por HTTP.");
      return;
    }
    if (state !== "ready") {
      res
        .writeHead(503, { "Retry-After": "2" })
        .end("Servidor local no disponible");
      return;
    }
    let path;
    try {
      path = decodeURIComponent(req.url.split("?")[0]);
      if (path.includes("..") || path.includes("\\") || path.includes("\0"))
        throw Error();
    } catch {
      res.writeHead(400).end();
      return;
    }
    if (/^\/(api\/|sanctum\/|up$)/.test(path)) {
      inflight++;
      let finished = false;
      const finish = () => {
        if (!finished) {
          finished = true;
          inflight--;
        }
      };
      res.on("finish", finish);
      res.on("close", finish);
      if (p.commercialExperiment && process.env.NEXORA_B4_HTTP === "6-B4") {
        try {
          laboratoryHttp({ root, p, env, req, res });
        } catch {
          res.writeHead(503).end();
        }
        return;
      }
      const proxy = request(
        {
          host: "127.0.0.1",
          port: p.backend,
          path: req.url,
          method: req.method,
          headers: {
            ...req.headers,
            host: req.socket.encrypted
              ? req.headers.host
              : `127.0.0.1:${p.http}`,
            ...(p.network
              ? {
                  "x-nexora-local-proxy": env.NEXORA_LOCAL_PROXY_SECRET,
                  "x-nexora-peer-ip": req.socket.remoteAddress,
                }
              : {}),
          },
        },
        (up) => {
          res.writeHead(up.statusCode, up.headers);
          up.pipe(res);
        },
      );
      proxy.on("error", () => {
        if (!res.headersSent) res.writeHead(502);
        res.end();
      });
      proxy.setTimeout(60000, () => proxy.destroy());
      req.pipe(proxy);
      return;
    }
    if (req.method !== "GET" && req.method !== "HEAD") {
      res.writeHead(405).end();
      return;
    }
    try {
      let file = contained(
        sitePath(root,p),
        path.replace(/^\//, "") || "index.html",
      );
      if (!existsSync(file) || !statSync(file).isFile())
        file = resolve(sitePath(root,p), "index.html");
      if (
        !realpathSync(file).startsWith(
          realpathSync(sitePath(root,p)) + "\\",
        )
      )
        throw Error();
      const mime = {
        ".html": "text/html; charset=utf-8",
        ".js": "text/javascript",
        ".css": "text/css",
        ".svg": "image/svg+xml",
        ".png": "image/png",
        ".webp": "image/webp",
        ".woff2": "font/woff2",
      };
      res.setHeader(
        "Content-Type",
        mime[extname(file)] ?? "application/octet-stream",
      );
      res.end(req.method === "HEAD" ? undefined : readFileSync(file));
    } catch {
      res.writeHead(404).end();
    }
  };
  http.on("request", handler);
  http.on("upgrade", (_req, socket) => socket.destroy());
  try {
    if (p.identityExperiment) env.NEXORA_LOCAL_BOOT = recoverBoot(root, p).boot;
    await new Promise((y, n) => {
      control.once("error", n);
      control.listen(p.control, p.bind, y);
    });
    await new Promise((y, n) => {
      http.once("error", n);
      http.listen(p.http, p.bind, y);
    });
    launch("backend");
    launch("worker");
    if (p.network) lan = await gateway({ root, p, env, handler, event });
    event("start");
  } catch (e) {
    stopping = true;
    http.close();
    control.close();
    for (const c of Object.values(children)) c.kill();
    unlinkSync(lock);
    throw e;
  }
  interval = setInterval(readiness, 2000);
  void readiness();
  process.once("SIGINT", () => void stop());
  process.once("SIGTERM", () => void stop());
  return { root, profile: p };
}
if (process.argv[1] === import.meta.filename) {
  serve(process.argv[2]).catch(() => {
    console.error("Runtime refused; private evidence preserved");
    process.exitCode = 1;
  });
}
