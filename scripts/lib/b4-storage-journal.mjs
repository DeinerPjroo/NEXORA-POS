import {
  mkdirSync,
  writeFileSync,
  renameSync,
  appendFileSync,
  lstatSync,
  readFileSync,
} from "node:fs";
import { resolve } from "node:path";
import { randomUUID, createHash } from "node:crypto";

// Shared by the real budget monitor and the native filesystem diagnostic.
// Only the final latest-checkpoint replacement can recover from a short native
// EPERM. Measurement and all other I/O retain their existing fail-closed rules.
export function persistStorageJournal(root, stage, record, options = {}) {
  if (
    record.id !== options.id ||
    !Number.isSafeInteger(record.conservative_additional) ||
    record.measurement_complete !== true
  )
    throw Error("Storage journal identity rejected");
  if (
    options.latest &&
    (typeof options.assertLive !== "function" ||
      typeof options.assertPhysical !== "function")
  )
    throw Error("Live checkpoint guards required");
  options.assertLive?.();
  options.assertPhysical?.();
  const peakDir = resolve(root, "budget-peaks");
  mkdirSync(peakDir, { recursive: true });
  const key = createHash("sha256").update(stage).digest("hex"),
    target = resolve(peakDir, key + ".json"),
    temp = target + "." + randomUUID() + ".pending";
  writeFileSync(
    temp,
    JSON.stringify({
      id: record.id,
      additional: record.conservative_additional,
    }),
  );
  renameSync(temp, target);
  appendFileSync(
    resolve(root, "storage-observations.jsonl"),
    JSON.stringify(record) + "\n",
  );
  if (options.latest) {
    options.assertLive?.();
    options.assertPhysical?.();
    const destination = resolve(root, "storage-latest.json"),
      pending = destination + "." + randomUUID() + ".pending",
      bytes = JSON.stringify(record);
    writeFileSync(pending, bytes, { flag: "wx" });
    const started = performance.now(),
      until = started + 150;
    let first = null,
      attempts = 0;
    const audit = (outcome, reason = null) => {
      if (!first) return;
      try {
        appendFileSync(
          resolve(root, "checkpoint-publication.jsonl"),
          JSON.stringify({
            at: new Date().toISOString(),
            id: record.id,
            pid: process.pid,
            stage,
            phase: "latest_checkpoint_publication",
            outcome,
            reason,
            attempts,
            elapsed_ms: performance.now() - started,
            sequence: record.sequence ?? null,
            first_error: {
              error_class: first.name,
              errno: first.errno ?? null,
              code: first.code,
              syscall: first.syscall,
              source_role: "owned_unique_pending",
              destination_role: "storage-latest.json",
            },
          }) + "\n",
        );
        return true;
      } catch (error) {
        first.publication_evidence_error = error.code ?? "IO_ERROR";
        return false;
      }
    };
    while (attempts < 8) {
      try {
        options.assertLive?.();
        options.assertPhysical?.();
        if (readFileSync(pending, "utf8") !== bytes)
          throw Error("Owned checkpoint source changed");
      } catch (error) {
        if (first) {
          audit("failed", "guard_or_source_rejected");
          first.publication_aborted = true;
          throw first;
        }
        throw error;
      }
      if (first && performance.now() >= until) {
        audit("failed", "deadline");
        throw first;
      }
      attempts++;
      try {
        renameSync(pending, destination);
        if (first && !audit("recovered")) throw first;
        return;
      } catch (error) {
        first ??= error;
        let regular = false;
        try {
          const s = lstatSync(destination);
          regular = s.isFile() && !s.isSymbolicLink();
        } catch {}
        if (
          error.code !== "EPERM" ||
          !regular ||
          attempts === 8 ||
          performance.now() >= until
        ) {
          audit(
            "failed",
            !regular
              ? "non_regular_destination"
              : "not_recoverable_or_exhausted",
          );
          throw first;
        }
        if (attempts === 1 && !audit("blocked")) throw first;
        Atomics.wait(
          new Int32Array(new SharedArrayBuffer(4)),
          0,
          0,
          Math.min(20, Math.max(0, until - performance.now())),
        );
      }
    }
  }
}
