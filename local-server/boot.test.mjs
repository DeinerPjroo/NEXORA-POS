import { test } from "node:test";
import assert from "node:assert/strict";
import { mkdirSync, readFileSync } from "node:fs";
import { resolve } from "node:path";
import { recoverBoot, systemBoot } from "./boot.mjs";
test("OS boot source uses immutable startup event rather than drifting CIM time", () => {
  const immutable = "2026-12-24T14:37:45.5000000Z";
  const root = resolve(".runtime", "boot-source-" + crypto.randomUUID());
  mkdirSync(root, { recursive: true });
  const p = { installation: crypto.randomUUID(), ownerSid: "synthetic" };
  // Actual observed CIM values before/after resume would incorrectly rotate boot.
  const before = recoverBoot(root, p, immutable);
  const drifted = recoverBoot(root, p, "2026-12-24T14:37:49.1620470Z");
  assert.notEqual(before.boot, drifted.boot);
  let script;
  const run = (_bin, args) => {
    script = args.at(-1);
    return immutable + "\r\n";
  };
  const a = recoverBoot(root, p, systemBoot(run));
  const b = recoverBoot(root, p, systemBoot(run));
  assert.equal(a.boot, b.boot);
  assert.match(script, /Kernel-General/);
  assert.match(script, /StartTime/);
  assert.doesNotMatch(script, /Get-CimInstance/);
  assert.throws(() => systemBoot(() => ""));
  assert.throws(() => systemBoot(() => "invalid"));
});
test("runtime restarts retain identity within OS boot; new OS boot rotates context", () => {
  const root = resolve(".runtime", "boot-check-" + crypto.randomUUID());
  mkdirSync(root, { recursive: true });
  const p = {
    installation: crypto.randomUUID(),
    ownerSid: "S-1-5-21-synthetic",
  };
  const a = recoverBoot(root, p, "2026-12-23T00:00:00.000Z"),
    b = recoverBoot(root, p, "2026-12-23T00:00:00.000Z");
  assert.equal(a.boot, b.boot);
  const c = recoverBoot(root, p, "2026-12-24T00:00:00.000Z");
  assert.notEqual(a.boot, c.boot);
  const before = readFileSync(
    resolve(root, "runtime-boot.private.json"),
    "utf8",
  );
  assert.throws(() =>
    recoverBoot(
      root,
      { ...p, installation: crypto.randomUUID() },
      "2026-12-24T00:00:00.000Z",
    ),
  );
  assert.equal(
    readFileSync(resolve(root, "runtime-boot.private.json"), "utf8"),
    before,
  );
  assert.throws(() => recoverBoot(root, p, "invalid"));
});
