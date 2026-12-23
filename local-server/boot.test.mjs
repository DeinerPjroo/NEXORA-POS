import { test } from "node:test";
import assert from "node:assert/strict";
import { mkdirSync, readFileSync } from "node:fs";
import { resolve } from "node:path";
import { recoverBoot } from "./boot.mjs";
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
