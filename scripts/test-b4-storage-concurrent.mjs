import assert from "node:assert/strict";
import { Worker } from "node:worker_threads";
import { mkdirSync, writeFileSync, renameSync, readFileSync } from "node:fs";
import { randomUUID } from "node:crypto";
import { resolve } from "node:path";
import {
  allocatedTreeBytes,
  consistentAllocatedBytes,
  storageFailure,
  conservativeStorageSample,
  recordFirstStorageFault,
} from "./lib/b4-storage-measurement.mjs";

const root = resolve(".runtime", "b4-monitor-" + randomUUID());
mkdirSync(root);
const data = resolve(root, "data");
mkdirSync(data);
const sync = new Int32Array(new SharedArrayBuffer(8));
const worker = new Worker(
  `const {parentPort,workerData}=require('node:worker_threads'); const fs=require('node:fs'); const path=require('node:path'); const a=new Int32Array(workerData.sync); parentPort.postMessage('ready'); Atomics.wait(a,0,0); const p=workerData.root; fs.writeFileSync(path.join(p,'created.bin'),Buffer.alloc(4096)); fs.appendFileSync(path.join(p,'stable.bin'),Buffer.alloc(4096)); fs.renameSync(path.join(p,'vanish.bin'),path.join(p,'renamed.bin')); fs.writeFileSync(path.join(p,'disappear.bin'),Buffer.alloc(4096)); fs.unlinkSync(path.join(p,'disappear.bin')); Atomics.store(a,1,1); Atomics.notify(a,1); parentPort.postMessage('done');`,
  { eval: true, workerData: { root: data, sync: sync.buffer } },
);
await new Promise((yes, no) => {
  worker.once("message", yes);
  worker.once("error", no);
});
writeFileSync(resolve(data, "stable.bin"), Buffer.alloc(4096));
writeFileSync(resolve(data, "vanish.bin"), Buffer.alloc(8192));
let firstNativeError;
// Force an actual rename between the real listing and stat, not a mocked ENOENT.
const { readdirSync, statSync } = await import("node:fs");
try {
  allocatedTreeBytes(data, {
    readdirSync: (...args) => {
      const rows = readdirSync(...args);
      Atomics.store(sync, 0, 1);
      Atomics.notify(sync, 0);
      assert.notEqual(Atomics.wait(sync, 1, 0, 2000), "timed-out");
      return rows;
    },
    statSync,
  });
} catch (e) {
  firstNativeError = e;
}
await new Promise((yes, no) => {
  worker.once("exit", (code) =>
    code === 0 ? yes() : no(Error("worker failed")),
  );
  worker.once("error", no);
});
assert.equal(firstNativeError?.code, "ENOENT");
assert.equal(
  storageFailure(firstNativeError).reason,
  "storage_measurement_error",
);
const stable = consistentAllocatedBytes(data);
assert.equal(stable.bytes, 20480);
assert(stable.complete && stable.scans >= 2);

const recovering = resolve(root, "recovering");
mkdirSync(recovering);
writeFileSync(resolve(recovering, "before.bin"), Buffer.alloc(4096));
const recovered = consistentAllocatedBytes(recovering, {
  afterList: (p, entries, n) => {
    if (n === 1) renameSync(resolve(p, "before.bin"), resolve(p, "after.bin"));
  },
});
assert.equal(recovered.first_error.error_code, "ENOENT");
assert.equal(recovered.bytes, 4096);
assert.equal(recovered.complete, true);

// Real synchronous changes between complete scans must not yield a valid sample.
assert.throws(
  () =>
    consistentAllocatedBytes(data, {
      maxScans: 4,
      afterScan: (n) =>
        writeFileSync(resolve(data, "changing.bin"), Buffer.alloc(n * 4096)),
    }),
  (e) => e.code === "MEASUREMENT_UNSTABLE",
);
const shrinking = resolve(root, "shrinking");
mkdirSync(shrinking);
writeFileSync(resolve(shrinking, "large.bin"), Buffer.alloc(32768));
const high = consistentAllocatedBytes(shrinking, {
  afterScan: (n) => {
    if (n === 1)
      writeFileSync(resolve(shrinking, "large.bin"), Buffer.alloc(4096));
  },
});
assert.equal(high.bytes, 32768);
const sample = conservativeStorageSample({
  free: 20 * 1024 ** 3,
  anchorFree: 20 * 1024 ** 3,
  owned: high.bytes,
  previousAdditional: 40000000,
  maximum: 100663296,
  floor: 1845706752,
  cumulativeMaximum: 2684354560,
});
assert.equal(sample.conservative_additional, 40000000);
assert.throws(
  () =>
    conservativeStorageSample({
      free: 20 * 1024 ** 3,
      anchorFree: 20 * 1024 ** 3,
      owned: high.bytes,
      previousAdditional: 100663297,
      maximum: 100663296,
      floor: 1845706752,
      cumulativeMaximum: 2684354560,
    }),
  (e) => storageFailure(e).reason === "storage_limit",
);
const faultFile = resolve(root, "first-fault.json");
recordFirstStorageFault(faultFile, firstNativeError, sample);
recordFirstStorageFault(
  faultFile,
  Object.assign(Error("PRIVATE SECOND"), { code: "EBUSY" }),
  null,
);
const kept = JSON.parse(readFileSync(faultFile));
assert.equal(kept.error_code, "ENOENT");
assert.equal(kept.last_successful_budget.conservative_additional, 40000000);
assert(!JSON.stringify(kept).includes("PRIVATE SECOND"));
const evidence = {
  passed: true,
  cases: 8,
  sql_connections: 0,
  sql_fixtures: 0,
  native_race: storageFailure(firstNativeError),
  stable_sample: stable,
  recovered_sample: recovered,
  conservative_peak: high,
  previous_high_water_preserved: true,
  experiment_root: root,
  retained: true,
};
writeFileSync(resolve(root, "result.json"), JSON.stringify(evidence, null, 2));
console.log(JSON.stringify(evidence));
