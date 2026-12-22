import test from "node:test";
import assert from "node:assert/strict";
import { assessStorage, GiB } from "./lib/storage-budget.mjs";
test("heavy work is blocked under5GiB even for a small output", () =>
  assert.equal(assessStorage(4 * GiB, 1).allowed, false));
test("estimates include a safety margin and reject oversized work", () =>
  assert.equal(assessStorage(6 * GiB, 5 * GiB).allowed, false));
test("small safe diagnostics and recovery remain possible below2GiB", () => {
  assert.equal(assessStorage(GiB, 1024, "diagnostic").allowed, true);
  assert.equal(assessStorage(GiB, 100 * 1024 ** 2, "recovery").allowed, true);
  assert.equal(assessStorage(GiB, GiB, "recovery").allowed, false);
});
test("target and preventive warning do not invent a hard30GiB requirement", () => {
  assert.equal(assessStorage(6 * GiB, GiB).allowed, true);
  assert.equal(assessStorage(6 * GiB, GiB).warning, true);
  assert.equal(assessStorage(31 * GiB, GiB).warning, false);
  assert.throws(() => assessStorage(GiB, -1));
});
