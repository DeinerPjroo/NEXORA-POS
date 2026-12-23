import { test } from "node:test";
import assert from "node:assert/strict";
import { mkdirSync, readFileSync } from "node:fs";
import { resolve } from "node:path";
import { createServer, request } from "node:https";
import { execFileSync } from "node:child_process";
import { provisionTLS, loadTLS, revokeTLS } from "./tls.mjs";
function root() {
  const r = resolve(".runtime", "lan-tls-" + crypto.randomUUID());
  mkdirSync(r, { recursive: true });
  const sid = execFileSync(
    "C:/Windows/System32/whoami.exe",
    ["/user", "/fo", "csv", "/nh"],
    { encoding: "utf8" },
  ).match(/S-1-5-[0-9-]+/)[0];
  execFileSync(
    "C:/Windows/System32/icacls.exe",
    [
      r,
      "/inheritance:r",
      "/grant:r",
      `*${sid}:(OI)(CI)F`,
      "*S-1-5-18:(OI)(CI)F",
    ],
    { stdio: "pipe" },
  );
  return r;
}
function get(port, options = {}) {
  return new Promise((yes, no) => {
    const q = request({ host: "127.0.0.1", port, ...options }, (r) => {
      r.resume();
      yes(r.statusCode);
    });
    q.on("error", no);
    q.end();
  });
}
test("TLS real validation, explicit CA, wrong trust/hostname and signed CRL", async () => {
  const r = root(),
    p = { installation: crypto.randomUUID() },
    a = await provisionTLS(r, p, ["127.0.0.1"]);
  const other = await provisionTLS(
    root(),
    { installation: crypto.randomUUID() },
    ["127.0.0.1"],
  );
  const server = createServer(
    { key: a.key, cert: a.cert, minVersion: "TLSv1.2" },
    (_q, s) => s.end("ok"),
  );
  await new Promise((y) => server.listen(0, "127.0.0.1", y));
  const port = server.address().port;
  try {
    assert.equal(await get(port, { ca: a.ca, crl: a.crl }), 200);
    await assert.rejects(
      () => get(port),
      (e) => !!e.code,
    );
    await assert.rejects(
      () => get(port, { ca: other.ca }),
      (e) => !!e.code,
    );
    await assert.rejects(
      () => get(port, { ca: a.ca, servername: "wrong.local" }),
      (e) => e.code === "ERR_TLS_CERT_ALTNAME_INVALID",
    );
    await revokeTLS(r);
    assert.throws(() => loadTLS(r));
    await assert.rejects(
      () =>
        get(port, {
          ca: a.ca,
          crl: readFileSync(resolve(r, "tls/revocations.pem")),
        }),
      (e) => e.code === "CERT_REVOKED",
    );
  } finally {
    await new Promise((y) => server.close(y));
  }
});
test("same CA survives certificate renewal/address change and DPAPI roundtrip", async () => {
  const r = root(),
    p = { installation: crypto.randomUUID() },
    a = await provisionTLS(r, p, ["127.0.0.1"]);
  const b = await provisionTLS(r, p, ["127.0.0.1", "127.0.0.2"]);
  assert.equal(a.fingerprint, b.fingerprint);
  assert.notEqual(a.serial, b.serial);
  assert.equal(loadTLS(r).generation, 2);
  assert.ok(readFileSync(resolve(r, "tls", b.keyFile)).length > 0);
  assert.throws(() =>
    loadTLS(r, { now: new Date(Date.now() + 400 * 86400000) }),
  );
});

test("expired certificate is rejected by an actual TLS client", async () => {
  const past = new Date(Date.now() - 20 * 86400000);
  const a = await provisionTLS(
    root(),
    { installation: crypto.randomUUID() },
    ["127.0.0.1"],
    { now: past, leafDays: 1 },
  );
  const server = createServer({ key: a.key, cert: a.cert }, (_q, s) =>
    s.end("ok"),
  );
  await new Promise((y) => server.listen(0, "127.0.0.1", y));
  try {
    await assert.rejects(
      () => get(server.address().port, { ca: a.ca }),
      (e) => e.code === "CERT_HAS_EXPIRED",
    );
  } finally {
    await new Promise((y) => server.close(y));
  }
});

test("explicit renewal after revocation retains CA and prior revoked serial", async () => {
  const r = root(),
    p = { installation: crypto.randomUUID() },
    a = await provisionTLS(r, p, ["127.0.0.1"]);
  await revokeTLS(r);
  await assert.rejects(() => provisionTLS(r, p, ["127.0.0.1"]));
  const b = await provisionTLS(r, p, ["127.0.0.1"], { renewRevoked: true });
  assert.equal(b.fingerprint, a.fingerprint);
  assert.notEqual(b.serial, a.serial);
  assert.ok(b.revoked.some((v) => v.serialNumber === a.serial));
  await revokeTLS(r, { ca: true });
  await assert.rejects(() =>
    provisionTLS(r, p, ["127.0.0.1"], { renewRevoked: true }),
  );
});
