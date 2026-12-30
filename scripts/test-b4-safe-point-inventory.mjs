import {
  fullInventory,
  inventoryGrowth,
  requireFreshInventory,
} from "./lib/b4-safe-point-inventory.mjs";
import { mkdirSync, writeFileSync, renameSync, statfsSync } from "node:fs";
import { resolve } from "node:path";
import { randomUUID } from "node:crypto";
import assert from "node:assert/strict";
const root = resolve(".runtime", "b4-inventory-check-" + randomUUID());
mkdirSync(root);
const data = resolve(root, "data");
mkdirSync(data);
writeFileSync(resolve(data, "existing.txt"), "AAA");
let stopped = false,
  ticks = 0;
const guard = () => {
  if (stopped) throw Object.assign(Error("STOP"), { code: "INVENTORY_STOP" });
  const s = statfsSync(root);
  if (s.bavail * s.bsize < 8589934592) throw Error("Physical floor");
};
const timer = setInterval(() => {
  ticks++;
  if (!stopped) guard();
}, 25);
let cases = 0;
try {
  const git = await fullInventory([resolve(".git")], { assertLive: guard });
  assert(git.complete);
  assert(ticks > 0);
  cases++;
  const first = await fullInventory([data], { assertLive: guard });
  writeFileSync(resolve(data, "existing.txt"), "BBB");
  writeFileSync(resolve(data, "new.txt"), "NEW");
  const second = await fullInventory([data], { assertLive: guard });
  const delta = inventoryGrowth(first, second);
  assert.equal(delta.added.length, 1);
  assert(delta.modified.some((p) => p.endsWith("existing.txt")));
  cases += 2;
  renameSync(resolve(data, "new.txt"), resolve(root, "retained.txt"));
  const third = await fullInventory([data], { assertLive: guard });
  const gone = inventoryGrowth(second, third);
  assert(gone.missing.length === 1);
  assert.equal(gone.deletion_credit, 0);
  cases++;
  await assert.rejects(fullInventory([data, data], { assertLive: guard }), {
    code: "INVENTORY_DUPLICATE",
  });
  cases++;
  await assert.rejects(
    fullInventory([resolve(root, "absent")], { assertLive: guard }),
    { code: "INVENTORY_INCOMPLETE" },
  );
  cases++;
  assert.throws(
    () =>
      requireFreshInventory(
        { ...third, at: Date.now() - 2000 },
        { maxAgeMs: 1000, reservation: 4096, requiredBytes: 4096 },
      ),
    { code: "INVENTORY_STALE" },
  );
  cases++;
  assert.throws(() =>
    requireFreshInventory(third, { reservation: 0, requiredBytes: 4096 }),
  );
  cases++;
  let mutated = false;
  const concurrent = await fullInventory([data], {
    assertLive: guard,
    onScan: () => {
      if (!mutated) {
        mutated = true;
        writeFileSync(resolve(data, "concurrent.txt"), "REAL");
      }
    },
  });
  assert(concurrent.complete && concurrent.scans >= 3);
  cases++;
  const stop = setTimeout(() => {
    stopped = true;
  }, 20);
  await assert.rejects(
    fullInventory([resolve(".git")], { assertLive: guard }),
    { code: "INVENTORY_STOP" },
  );
  clearTimeout(stop);
  cases++;
  await assert.rejects(fullInventory([data], { assertLive: guard }), {
    code: "INVENTORY_STOP",
  });
  cases++;
  clearInterval(timer);
  const result = {
    passed: true,
    cases,
    git_ms: git.elapsed_ms,
    git_scans: git.scans,
    git_bytes: git.bytes,
    fast_ticks: ticks,
    sql_connections: 0,
    root,
  };
  writeFileSync(resolve(root, "result.json"), JSON.stringify(result, null, 2));
  console.log(JSON.stringify(result));
} catch (error) {
  clearInterval(timer);
  writeFileSync(
    resolve(root, "result.json"),
    JSON.stringify({
      passed: false,
      cases,
      error_class: error.name,
      error_code: error.code,
      message: error.message,
    }),
  );
  console.log(
    JSON.stringify({ passed: false, root, cases, error: error.message }),
  );
  process.exitCode = 1;
}
