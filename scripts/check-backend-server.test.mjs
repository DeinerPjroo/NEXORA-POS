import { test } from "node:test";
import assert from "node:assert/strict";
import { createServer } from "node:http";
import { spawn } from "node:child_process";
import { createHash } from "node:crypto";
import { realpathSync } from "node:fs";
import { fileURLToPath } from "node:url";
const root = fileURLToPath(new URL("../", import.meta.url));
const workspace = createHash("sha256")
  .update(
    realpathSync(new URL("../backend", import.meta.url))
      .replaceAll("\\", "/")
      .toLowerCase(),
  )
  .digest("hex");
function probe(port) {
  return new Promise((resolve, reject) => {
    const child = spawn(
      process.execPath,
      ["scripts/check-backend-server.mjs", `--port=${port}`],
      { cwd: root, windowsHide: true },
    );
    child.on("error", reject);
    child.stdout.resume();
    child.stderr.resume();
    child.on("close", resolve);
  });
}
async function withServer(body, run) {
  const server = createServer((request, response) => {
    assert.equal(request.url, "/__nexora_backend");
    response.setHeader("Content-Type", "application/json");
    response.end(typeof body === "string" ? body : JSON.stringify(body));
  });
  await new Promise((resolve) => server.listen(0, "127.0.0.1", resolve));
  const port = server.address().port;
  try {
    await run(port);
  } finally {
    await new Promise((resolve) => server.close(resolve));
  }
}
test("reuses only the current Nexora backend identity", async () => {
  await withServer(
    { application: "nexora-pos", kind: "laravel-development", workspace },
    async (port) => assert.equal(await probe(port), 0),
  );
});
test("rejects another Nexora workspace", async () => {
  await withServer(
    {
      application: "nexora-pos",
      kind: "laravel-development",
      workspace: "0".repeat(64),
    },
    async (port) => assert.equal(await probe(port), 1),
  );
});
test("rejects another service without stopping it", async () => {
  await withServer({ application: "other-project" }, async (port) => {
    assert.equal(await probe(port), 1);
    assert.equal(
      (await fetch(`http://127.0.0.1:${port}/__nexora_backend`)).status,
      200,
    );
  });
});
test("rejects non JSON service", async () => {
  await withServer("<html>Other app</html>", async (port) =>
    assert.equal(await probe(port), 1),
  );
});
test("allows the launcher to start only when no service is listening", async () => {
  let closedPort;
  await withServer({}, async (port) => {
    closedPort = port;
  });
  assert.equal(await probe(closedPort), 2);
});
test("refuses database ports", async () => {
  for (const port of [3306, 3308, 3318, 3319, 3320])
    assert.equal(await probe(port), 1);
});
