import test from "node:test";
import assert from "node:assert/strict";
import {
  eligibleEvidence,
  safeEvidenceFile,
} from "./nexora-retention-evidence.mjs";
const now = Date.parse("2026-12-18T12:00:00Z"),
  m = {
    purpose: "routine-synthetic-evidence",
    state: "closed",
    protected: false,
    investigationActive: false,
    closedAt: "2026-12-10T12:00:00Z",
  };
test("routine evidence expires only after7days and producer exit", () => {
  assert.equal(eligibleEvidence(m, now, false), true);
  assert.equal(eligibleEvidence(m, now, true), false);
  assert.equal(
    eligibleEvidence({ ...m, closedAt: "2026-12-17T12:00:00Z" }, now, false),
    false,
  );
});
test("important, unregistered and investigation evidence remains protected", () => {
  for (const patch of [
    { protected: true },
    { state: "open" },
    { purpose: "operational" },
    { investigationActive: true },
    { closedAt: "invalid" },
  ])
    assert.equal(eligibleEvidence({ ...m, ...patch }, now, false), false);
});
test("backup/source/private files never qualify as routine artifacts", () => {
  for (const name of [
    "db.sql",
    "ibdata1",
    "main.php",
    "private.json",
    "token.png",
    "backup.log",
    "comprobante.jpg",
  ])
    assert.equal(safeEvidenceFile(name), false);
  assert.equal(safeEvidenceFile("synthetic-test-result.png"), true);
});
