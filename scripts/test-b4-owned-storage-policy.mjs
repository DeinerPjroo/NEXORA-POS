import assert from "node:assert/strict";
import { mkdirSync, writeFileSync, readFileSync, statfsSync } from "node:fs";
import { resolve } from "node:path";
import { randomUUID } from "node:crypto";
import { execFileSync } from "node:child_process";
import {
  ownedStorageSample,
  measureOwnedResources,
  APPROVED_HISTORY,
  TASK_CAP,
  GLOBAL_CAP,
} from "./lib/b4-owned-storage-policy.mjs";
const root = resolve(".runtime", "b4-owned-policy-" + randomUUID());
mkdirSync(root);
let cases = 0;
const test = (f) => {
  f();
  cases++;
};
const defaults = {
  free: 12 * 1024 ** 3,
  anchorFree: 12 * 1024 ** 3,
  owned: 8192,
  previousAdditional: 0,
  reserve: 20971520,
  complete: true,
  identity: "fictitious-policy",
  expectedIdentity: "fictitious-policy",
};
test(() =>
  assert.equal(ownedStorageSample(defaults).conservative_additional, 20979712),
);
test(() => {
  const r = ownedStorageSample({ ...defaults, free: 10 * 1024 ** 3 });
  assert.equal(r.conservative_additional, 20979712);
  assert.equal(r.global_free_decrease_observation, 2 * 1024 ** 3);
});
test(() =>
  assert.throws(() => ownedStorageSample({ ...defaults, owned: TASK_CAP }), {
    code: "OWNED_LIMIT",
  }),
);
test(() =>
  assert.throws(
    () => ownedStorageSample({ ...defaults, free: 7 * 1024 ** 3 }),
    { code: "PHYSICAL_LIMIT" },
  ),
);
test(() =>
  assert.throws(
    () =>
      ownedStorageSample({ ...defaults, free: 8 * 1024 ** 3, initial: true }),
    { code: "PHYSICAL_LIMIT" },
  ),
);
test(() =>
  assert.throws(() => ownedStorageSample({ ...defaults, reserve: 0 })),
);
test(() =>
  assert.throws(() => ownedStorageSample({ ...defaults, forecast: TASK_CAP }), {
    code: "OWNED_LIMIT",
  }),
);
test(() =>
  assert.throws(() => ownedStorageSample({ ...defaults, complete: false }), {
    code: "OWNED_INCOMPLETE",
  }),
);
test(() =>
  assert.throws(
    () => ownedStorageSample({ ...defaults, unknown: ["unregistered"] }),
    { code: "OWNED_UNKNOWN" },
  ),
);
test(() =>
  assert.throws(
    () => ownedStorageSample({ ...defaults, duplicates: ["same"] }),
    { code: "OWNED_DUPLICATE" },
  ),
);
test(() =>
  assert.throws(() => ownedStorageSample({ ...defaults, identity: "wrong" }), {
    code: "OWNED_IDENTITY",
  }),
);
test(() => {
  const r = ownedStorageSample({ ...defaults, previousAdditional: 30000000 });
  assert.equal(r.conservative_additional, 30000000);
  assert.equal(r.cumulative_conservative, APPROVED_HISTORY + 30000000);
});
const data = resolve(root, "data");
mkdirSync(data);
writeFileSync(resolve(data, "owned.txt"), "FICTITIOUS");
const inventory = {
  identity: "test",
  expectedIdentity: "test",
  roots: [{ path: data }],
};
test(() => assert.equal(measureOwnedResources(inventory).owned, 4096));
test(() =>
  assert.throws(
    () =>
      measureOwnedResources({
        ...inventory,
        roots: [{ path: data }, { path: data }],
      }),
    { code: "OWNED_DUPLICATE" },
  ),
);
test(() =>
  assert.throws(
    () =>
      measureOwnedResources({
        ...inventory,
        growthFiles: [{ path: resolve(data, "owned.txt"), baseline_bytes: 0 }],
      }),
    { code: "OWNED_DUPLICATE" },
  ),
);
test(() =>
  assert.throws(
    () =>
      measureOwnedResources({
        ...inventory,
        roots: [{ path: resolve(root, "missing"), seen: true }],
      }),
    { code: "OWNED_INCOMPLETE" },
  ),
);
test(() => {
  writeFileSync(resolve(root, "unregistered.txt"), "UNKNOWN");
  assert.throws(
    () =>
      measureOwnedResources({
        ...inventory,
        watchedParents: [{ path: root, baseline_entries: ["data"] }],
      }),
    { code: "OWNED_UNKNOWN" },
  );
});
const snapshot = { id: "fictitious-policy", ...ownedStorageSample(defaults) },
  context = {
    id: "fictitious-policy",
    storage_policy_version: 2,
    historical_floor: APPROVED_HISTORY,
    maximum_additional: TASK_CAP,
    cumulative_maximum: GLOBAL_CAP,
  };
const php =
  "require 'scripts/lib/B4OwnedStoragePolicy.php';$i=json_decode(stream_get_contents(STDIN),true);try{echo json_encode(['accepted'=>true,'additional'=>B4OwnedStoragePolicy::validate($i['snapshot'],$i['context'],$i['free'])]);}catch(Throwable $e){echo json_encode(['accepted'=>false]);}";
const check = (s, free = defaults.free) =>
  JSON.parse(
    execFileSync("C:/xampp/php/php.exe", ["-r", php], {
      input: JSON.stringify({ snapshot: s, context, free }),
      encoding: "utf8",
      windowsHide: true,
    }),
  );
test(() =>
  assert.equal(check(snapshot).additional, snapshot.conservative_additional),
);
test(() => assert.equal(check({ ...snapshot, id: "wrong" }).accepted, false));
test(() =>
  assert.equal(
    check({ ...snapshot, measurement_complete: false }).accepted,
    false,
  ),
);
test(() => assert.equal(check(snapshot, 7 * 1024 ** 3).accepted, false));
const fs = statfsSync(root);
assert(fs.bavail * fs.bsize >= 9663676416);
writeFileSync(
  resolve(root, "result.json"),
  JSON.stringify({
    passed: true,
    cases,
    sql_connections: 0,
    history: APPROVED_HISTORY,
    globalCap: GLOBAL_CAP,
    real_policy_context_not_activated: true,
  }),
);
console.log(JSON.stringify({ passed: true, cases, root }));
