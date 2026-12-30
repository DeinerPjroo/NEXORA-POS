import { safePointGroups } from "./lib/b4-safe-point-supervisor.mjs";
import { fullInventory } from "./lib/b4-safe-point-inventory.mjs";
import { statfsSync, mkdirSync, writeFileSync } from "node:fs";
import { resolve } from "node:path";
import { randomUUID, createHash } from "node:crypto";
const root = resolve("."),
  out = resolve(".runtime/b4-coverage-" + randomUUID());
mkdirSync(out);
let stop = false,
  ticks = 0;
const results = [];
const guard = () => {
  const s = statfsSync(root);
  if (stop || s.bavail * s.bsize < 9663676416) throw Error("Coverage guard");
};
const timer = setInterval(() => {
  ticks++;
  guard();
}, 100);
try {
  for (const group of safePointGroups(root)) {
    let last = 0;
    const snap = await fullInventory(group.roots, {
      exclude: group.exclude ?? [],
      assertLive: () => {
        if (performance.now() - last >= 25) {
          guard();
          last = performance.now();
        }
      },
    });
    results.push({
      name: group.name,
      elapsed_ms: snap.elapsed_ms,
      rows: snap.rows.length,
      scans: snap.scans,
      bytes: snap.bytes,
      sha256: createHash("sha256")
        .update(JSON.stringify(snap.rows))
        .digest("hex"),
    });
  }
  const result = {
    passed: true,
    results,
    fast_ticks: ticks,
    sql_connections: 0,
  };
  writeFileSync(resolve(out, "result.json"), JSON.stringify(result, null, 2));
  console.log(JSON.stringify({ ...result, out }));
} catch (e) {
  writeFileSync(
    resolve(out, "result.json"),
    JSON.stringify({ passed: false, error: e.message, code: e.code, results }),
  );
  console.log(
    JSON.stringify({ passed: false, out, error: e.message, code: e.code }),
  );
  process.exitCode = 1;
} finally {
  clearInterval(timer);
}
