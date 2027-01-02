import { readdirSync, statSync, lstatSync, writeFileSync } from "node:fs";
import { resolve } from "node:path";
import { latestApprovedBudget } from "./b4-supervisor-telemetry.mjs";

// A disappearing DDL file must remain a failed measurement, never be counted
// as zero or confused with a demonstrated capacity overrun.
export function allocatedTreeBytes(path, io = { readdirSync, statSync }) {
  return io.readdirSync(path, { withFileTypes: true }).reduce((n, e) => {
    const p = resolve(path, e.name);
    if (e.isSymbolicLink()) throw Error("Redirected diagnostic evidence");
    return (
      n +
      (e.isDirectory()
        ? allocatedTreeBytes(p, io)
        : Math.ceil(io.statSync(p).size / 4096) * 4096)
    );
  }, 0);
}

export function storageFailure(error) {
  const limit = error?.message === "Login diagnostic storage rejected";
  return {
    reason: limit
      ? "storage_limit"
      : error?.code === "SUPERVISOR_CONTINUITY_LOST"
        ? "supervisor_continuity_error"
        : error?.code === "SUPERVISOR_COMMUNICATION"
          ? "supervisor_communication_error"
          : "storage_measurement_error",
    error_class: /^[A-Za-z]+$/.test(error?.name ?? "") ? error.name : "Error",
    error_code: /^[A-Z0-9_]{1,40}$/.test(error?.code ?? "") ? error.code : null,
  };
}

export function recordFirstStorageFault(file, error, lastApproved) {
  const detail = storageFailure(error);
  try {
    writeFileSync(
      file,
      JSON.stringify({
        ...detail,
        first_scan_exception: error.first_sanitized_error ?? error.first_error ?? null,
        at: new Date().toISOString(),
        last_successful_budget: latestApprovedBudget(
          resolve(file, ".."),
          lastApproved?.id,
          lastApproved,
        ),
        supervisor_diagnostic: error.diagnostic ?? null,
      }),
      { flag: "wx" },
    );
  } catch (writeError) {
    if (writeError.code !== "EEXIST") detail.evidence_write_failed = true;
  }
  return detail;
}

// Metadata sampling is not an atomic filesystem snapshot. Require two identical
// COMPLETE scans; retry the whole scan on concurrent DDL, never skip a file.
// A bounded failure remains fail-closed. Retain the largest complete size seen.
export function consistentAllocatedBytes(
  path,
  { maxScans = 8, maxMilliseconds = 250, afterList, afterScan } = {},
) {
  const started = performance.now();
  let previous = null,
    peak = 0,
    firstError = null;
  for (
    let scan = 1;
    scan <= maxScans && performance.now() - started <= maxMilliseconds;
    scan++
  ) {
    try {
      const rows = [];
      let bytes = 0;
      const visit = (p) => {
        const s = lstatSync(p, { bigint: true });
        if (s.isSymbolicLink())
          throw Object.assign(Error("Redirected measurement"), {
            code: "MEASUREMENT_REDIRECT",
          });
        // Storage stability concerns the complete name/identity/allocation
        // graph. Page writes at constant allocation can change mtime/ctime
        // continuously without changing storage consumption.
        rows.push([
          p,
          String(s.dev),
          String(s.ino),
          s.isDirectory() ? "directory" : "file",
          s.isFile() ? Math.ceil(Number(s.size) / 4096) : 0,
        ]);
        if (s.isDirectory()) {
          const entries = readdirSync(p, { withFileTypes: true }).sort((a, b) =>
            a.name.localeCompare(b.name),
          );
          afterList?.(p, entries, scan);
          for (const entry of entries) visit(resolve(p, entry.name));
        } else if (s.isFile()) bytes += Math.ceil(Number(s.size) / 4096) * 4096;
        else
          throw Object.assign(Error("Unsupported measurement resource"), {
            code: "MEASUREMENT_RESOURCE",
          });
      };
      visit(path);
      const signature = JSON.stringify(rows);
      peak = Math.max(peak, bytes);
      afterScan?.(scan);
      if (signature === previous)
        return {
          bytes: peak,
          scans: scan,
          first_error: firstError,
          complete: true,
        };
      previous = signature;
    } catch (error) {
      firstError ??= storageFailure(error);
      previous = null;
      if (!["ENOENT", "EBUSY", "EPERM"].includes(error.code)) throw error;
    }
  }
  const error = Object.assign(Error("Consistent measurement unavailable"), {
    code: "MEASUREMENT_UNSTABLE",
    first_sanitized_error: firstError,
  });
  throw error;
}

export function conservativeStorageSample({
  free,
  anchorFree,
  owned,
  previousAdditional = 0,
  reserve = 20971520,
  maximum,
  floor,
  cumulativeMaximum,
  initial = false,
}) {
  const observed = Math.max(0, anchorFree - free);
  const additional = Math.max(previousAdditional, owned + reserve, observed);
  if (
    free < (initial ? 9 : 8) * 1024 ** 3 ||
    additional > maximum ||
    floor + additional > cumulativeMaximum
  )
    throw Error("Login diagnostic storage rejected");
  return {
    free,
    owned,
    observed,
    conservative_additional: additional,
    remaining: cumulativeMaximum - floor - additional,
  };
}
