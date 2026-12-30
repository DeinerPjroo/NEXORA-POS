import {
  SafePointSupervisor,
  readSafePointBudget,
  SAFE_HISTORY,
  SAFE_RESERVE,
} from "./lib/b4-safe-point-supervisor.mjs";
import {
  fullInventory,
  inventoryGrowth,
} from "./lib/b4-safe-point-inventory.mjs";
import { resolve } from "node:path";
import {
  mkdirSync,
  writeFileSync,
  readFileSync,
  statfsSync,
  existsSync,
} from "node:fs";
import { randomUUID, createHash } from "node:crypto";
import { spawn, execFileSync } from "node:child_process";
import assert from "node:assert/strict";

const root = resolve(".runtime/b4-supervisor-check-" + randomUUID());
mkdirSync(root);
mkdirSync(resolve(root, "owned"));
mkdirSync(resolve(root, "baseline"));
writeFileSync(resolve(root, "baseline/a.txt"), "BEFORE");
const c = {
  id: randomUUID(),
  sha: "a".repeat(64),
  authorization: "cb9db8bf-integral10",
  storage_policy_version: 2,
  historical_floor: SAFE_HISTORY,
  maximum_additional: 209715200,
  cumulative_maximum: 2684354560,
  anchor_free: statfsSync(root).bavail * statfsSync(root).bsize,
  stop_file: resolve(root, "STOP"),
  run_root: resolve(root, "owned"),
};
const d = {
  version: 2,
  id: c.id,
  history: SAFE_HISTORY,
  reserve: SAFE_RESERVE,
  preparation_allowance: 1048576,
  baseline_groups: [{ name: "source", roots: [resolve(root, "baseline")] }],
  extra_roots: [],
  watched_parents: [],
};
const file = resolve(root, "descriptor.json"),
  bytes = JSON.stringify(d);
writeFileSync(file, bytes);
let failure = null;
const service = new SafePointSupervisor(c, {
  root: resolve("."),
  descriptor: file,
  descriptorSha: createHash("sha256").update(bytes).digest("hex"),
  checkContext: () => {
    if (existsSync(c.stop_file)) throw Error("STOP");
  },
  fail: (e) => {
    failure = e;
  },
});
let cases = 0;
try {
  await service.baseline();
  service.start();
  const initial = readSafePointBudget(c);
  assert.equal(
    initial.cumulative_conservative,
    SAFE_HISTORY + initial.conservative_additional,
  );
  cases++;
  writeFileSync(resolve(c.run_root, "new.txt"), "DATA");
  await service.refresh(Date.now());
  assert(
    readSafePointBudget(c).conservative_additional >=
      initial.conservative_additional + 4096,
  );
  cases++;
  assert.throws(() => readSafePointBudget(c, 209715200));
  cases++;
  const php = `require $argv[1]; $b=json_decode(file_get_contents($argv[2]),true); $c=json_decode($argv[3],true); B4OwnedStoragePolicy::validate($b,$c,(int)disk_free_space(dirname($argv[2]))); echo 'accepted';`;
  assert.equal(
    execFileSync(
      "C:/xampp/php/php.exe",
      [
        "-r",
        php,
        resolve("scripts/lib/B4OwnedStoragePolicy.php"),
        resolve(c.run_root, "storage-latest.json"),
        JSON.stringify(c),
      ],
      { encoding: "utf8", windowsHide: true },
    ).trim(),
    "accepted",
  );
  cases++;
  const old = JSON.parse(
    readFileSync(resolve(c.run_root, "storage-latest.json")),
  );
  writeFileSync(
    resolve(c.run_root, "storage-latest.json"),
    JSON.stringify({ ...old, inventory_at: Date.now() - 10001 }),
  );
  assert.throws(() => readSafePointBudget(c));
  cases++;
  await service.refresh(Date.now());
  const child = spawn(process.execPath, ["-e", "process.exit(0)"], {
    windowsHide: true,
  });
  await new Promise((r) => child.once("close", r));
  service.processes.add(child.pid);
  assert.throws(() => service.live(), { code: "INVENTORY_COMMUNICATION" });
  service.processes.clear();
  cases++;
  await assert.rejects(
    fullInventory([resolve(root, "baseline"), root], { assertLive: () => {} }),
    { code: "INVENTORY_DUPLICATE" },
  );
  cases++;
  const a = {
    complete: true,
    rows: [
      { path: "x", identity: "a", bytes: 4096, logical: 1, modified_ns: "1" },
    ],
  };
  const b = {
    complete: true,
    rows: [
      { path: "x", identity: "b", bytes: 4096, logical: 1, modified_ns: "1" },
    ],
  };
  assert.equal(inventoryGrowth(a, b).growth, 4096);
  cases++;
  const journal = resolve(c.run_root, "storage-latest.json");
  const valid = JSON.parse(readFileSync(journal));
  writeFileSync(
    journal,
    JSON.stringify({ ...valid, measurement_complete: false }),
  );
  assert.throws(() => readSafePointBudget(c));
  cases++;
  writeFileSync(journal, JSON.stringify(valid));
  assert.throws(() =>
    readSafePointBudget({ ...c, historical_floor: SAFE_HISTORY - 1 }),
  );
  cases++;
  const peak = { ...b, observed_rows: [{ ...b.rows[0], bytes: 8192 }] };
  assert.equal(inventoryGrowth(a, peak).growth, 8192);
  cases++;
  writeFileSync(c.stop_file, "STOP");
  await assert.rejects(service.refresh(Date.now()));
  cases++;
  service.close();
  const result = {
    passed: true,
    cases,
    sql_connections: 0,
    root,
    history: SAFE_HISTORY,
    high_water: service.high,
  };
  writeFileSync(resolve(root, "result.json"), JSON.stringify(result, null, 2));
  console.log(JSON.stringify(result));
} catch (e) {
  service.close();
  writeFileSync(
    resolve(root, "result.json"),
    JSON.stringify({
      passed: false,
      cases,
      message: e.message,
      code: e.code,
      stack: e.stack,
    }),
  );
  console.log(
    JSON.stringify({ passed: false, cases, root, message: e.message }),
  );
  process.exitCode = 1;
}
