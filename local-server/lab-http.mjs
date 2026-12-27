import { spawn } from "node:child_process";
import { resolve } from "node:path";
import { fixtureLease } from "./contract.mjs";

// B4 laboratory adapter: the real HTTP kernel in a fresh CLI process. No actor
// injection, financial scope, session fabrication or supervisor token forwarding.
export function laboratoryHttp({ root, p, env, req, res }) {
  const lease = fixtureLease(p, env);
  if (!p.commercialExperiment || lease.filter !== "LocalCommercialRuntimeTest")
    throw Error("Unregistered laboratory HTTP fixture");
  const chunks = [];
  let bytes = 0;
  req.on("data", (b) => {
    bytes += b.length;
    if (bytes > 1024 * 1024) req.destroy();
    else chunks.push(b);
  });
  req.on("end", () => {
    if (bytes > 1024 * 1024) return;
    const headers = { ...req.headers };
    for (const key of Object.keys(headers))
      if (key.startsWith("x-nexora-") || key === "authorization")
        delete headers[key];
    headers["x-nexora-local-proxy"] = env.NEXORA_LOCAL_PROXY_SECRET;
    headers["x-nexora-peer-ip"] = req.socket.remoteAddress;
    const childEnv = { ...env, NEXORA_LAB_HTTP: "6-B4" };
    delete childEnv.NEXORA_OFFLINE_FINANCIAL_TEST;
    const child = spawn(
      p.php,
      [
        "-c",
        resolve(root, "php.ini"),
        resolve(import.meta.dirname, "lab-http.php"),
        root,
      ],
      {
        cwd: resolve(root, "backend"),
        env: childEnv,
        windowsHide: true,
        stdio: ["pipe", "pipe", "pipe"],
      },
    );
    let output = Buffer.alloc(0);
    const timer = setTimeout(() => child.kill(), 45000);
    child.stdout.on("data", (b) => {
      output = Buffer.concat([output, b]);
      if (output.length > 4 * 1024 * 1024) child.kill();
    });
    child.stderr.resume();
    const fail = () => {
      if (!res.headersSent) res.writeHead(503);
      res.end();
    };
    child.on("error", () => {
      clearTimeout(timer);
      fail();
    });
    child.on("close", (code) => {
      clearTimeout(timer);
      try {
        if (code !== 0) throw Error();
        const reply = JSON.parse(output.toString("utf8"));
        if (
          !Number.isInteger(reply.status) ||
          reply.status < 100 ||
          reply.status > 599
        )
          throw Error();
        res.writeHead(reply.status, reply.headers);
        res.end(Buffer.from(reply.body, "base64"));
      } catch {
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
}
