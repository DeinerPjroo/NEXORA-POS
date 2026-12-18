import test from "node:test";
import assert from "node:assert/strict";
import { simulate } from "./print-lab.mjs";

test("output generation is explicit simulation, exact replay and changed payload rejection", () => {
  const job = { key: crypto.randomUUID(), kind: "receipt", paper: 80 },
    result = simulate(job);
  assert.equal(result.state, "file_generated");
  assert.equal(result.physicalPrintVerified, false);
  assert.equal(result.osSpoolAcknowledged, false);
  assert.deepEqual(simulate(job), result);
  assert.throws(() => simulate({ ...job, paper: 58 }));
});
test("closed schema rejects paths, non canonical keys, arbitrary paper and arbitrary printer commands", () => {
  const base = { key: crypto.randomUUID(), kind: "kitchen", paper: 58 };
  for (const invalid of [
    { ...base, path: "C:/xampp/mysql/data" },
    { ...base, key: "../../other" },
    { ...base, paper: 80000 },
    { ...base, kind: "exec" },
    { ...base, printer: "default" },
  ])
    assert.throws(() => simulate(invalid));
});
test("drawer command produces a separate file without an OS acknowledgement", () => {
  const result = simulate({
    key: crypto.randomUUID(),
    kind: "drawer",
    paper: 80,
  });
  assert.equal(result.bytes, 5);
  assert.equal(result.physicalPrintVerified, false);
});
