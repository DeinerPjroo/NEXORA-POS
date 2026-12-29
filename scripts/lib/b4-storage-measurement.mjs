import { readdirSync, statSync } from "node:fs";
import { resolve } from "node:path";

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
    reason: limit ? "storage_limit" : "storage_measurement_error",
    error_class: /^[A-Za-z]+$/.test(error?.name ?? "") ? error.name : "Error",
    error_code: /^[A-Z0-9_]{1,40}$/.test(error?.code ?? "") ? error.code : null,
  };
}
