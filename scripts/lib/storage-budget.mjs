import { statfsSync } from "node:fs";
export const GiB = 1024 ** 3;
export function assessStorage(free, required, mode = "heavy") {
  if (
    ![free, required].every(Number.isSafeInteger) ||
    free < 0 ||
    required < 0 ||
    !["heavy", "diagnostic", "recovery"].includes(mode)
  )
    throw Error("Invalid storage estimate");
  const margin =
    mode === "diagnostic"
      ? 64 * 1024 ** 2
      : Math.max(256 * 1024 ** 2, Math.ceil(required * 0.25));
  const restricted = mode === "heavy" && free < 5 * GiB;
  const allowed = !restricted && free >= required + margin;
  return {
    allowed,
    free,
    required,
    margin,
    mode,
    target: 30 * GiB,
    warning: free < 15 * GiB,
    restricted,
    belowEmergency: free < 2 * GiB,
  };
}
export function assertStorageBudget(path, operation, required, mode = "heavy") {
  const fs = statfsSync(path),
    result = assessStorage(fs.bavail * fs.bsize, required, mode);
  if (!result.allowed)
    throw Error(
      `Storage budget rejected ${operation}: free=${result.free}, required=${required}, margin=${result.margin}, mode=${mode}`,
    );
  if (result.warning)
    process.stderr.write(
      `Storage warning: ${operation}; below15GiB; target30GiB.\n`,
    );
  return result;
}
