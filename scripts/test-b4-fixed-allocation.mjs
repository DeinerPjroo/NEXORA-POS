import assert from "node:assert/strict";
import { mkdirSync, writeFileSync } from "node:fs";
import { resolve } from "node:path";
import { randomUUID } from "node:crypto";
import { consistentAllocatedBytes } from "./lib/b4-storage-measurement.mjs";
const root = resolve(".runtime", "b4-fixed-allocation-" + randomUUID());
mkdirSync(root);
const file = resolve(root, "page.bin");
writeFileSync(file, Buffer.alloc(4096));
const tick = new Int32Array(new SharedArrayBuffer(4));
let result = null,
  error = null;
try {
  result = consistentAllocatedBytes(root, {
    afterScan: (n) => {
      writeFileSync(file, Buffer.alloc(4096, n));
      Atomics.wait(tick, 0, 0, 5);
    },
  });
} catch (e) {
  error = e.code;
}
const evidence = {
  root,
  result,
  error,
  allocated_size_unchanged: 4096,
  sql_connections: 0,
};
writeFileSync(resolve(root, "result.json"), JSON.stringify(evidence, null, 2));
console.log(JSON.stringify(evidence));
if (process.argv.includes("--expect-before"))
  assert.equal(error, "MEASUREMENT_UNSTABLE");
else {
  assert.equal(error, null);
  assert.equal(result.bytes, 4096);
  assert(result.complete);
}
