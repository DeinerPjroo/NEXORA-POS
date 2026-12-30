import { readFileSync, readdirSync, lstatSync, existsSync } from "node:fs";
import { resolve, relative } from "node:path";
import { createHash } from "node:crypto";
import { consistentAllocatedBytes } from "./b4-storage-measurement.mjs";

export const APPROVED_HISTORY = 2177335296;
export const GLOBAL_CAP = 2684354560;
export const TASK_CAP = 209715200;

// Policy2 never treats an unassigned change in volume free space as ownership.
// Physical safety and ownership are independent, and either can refuse work.
export function ownedStorageSample({
  free,
  anchorFree,
  owned,
  previousAdditional = 0,
  reserve,
  forecast = 0,
  history = APPROVED_HISTORY,
  cap = TASK_CAP,
  globalCap = GLOBAL_CAP,
  complete,
  identity,
  expectedIdentity,
  unknown = [],
  duplicates = [],
  initial = false,
}) {
  if (
    history !== APPROVED_HISTORY ||
    globalCap !== GLOBAL_CAP ||
    cap > TASK_CAP
  )
    throw Error("Historical storage boundary changed");
  if (identity !== expectedIdentity || !identity)
    throw Object.assign(Error("Owned storage identity rejected"), {
      code: "OWNED_IDENTITY",
    });
  if (complete !== true)
    throw Object.assign(Error("Complete owned measurement required"), {
      code: "OWNED_INCOMPLETE",
    });
  if (unknown.length)
    throw Object.assign(Error("Unregistered resource growth"), {
      code: "OWNED_UNKNOWN",
    });
  if (duplicates.length)
    throw Object.assign(Error("Overlapping owned resources"), {
      code: "OWNED_DUPLICATE",
    });
  if (
    ![
      owned,
      previousAdditional,
      reserve,
      forecast,
      history,
      cap,
      globalCap,
      free,
    ].every(Number.isSafeInteger) ||
    [owned, previousAdditional, reserve, forecast].some((x) => x < 0) ||
    reserve === 0
  )
    throw Error("Invalid owned budget or reserve");
  if (free < (initial ? 9663676416 : 8589934592))
    throw Object.assign(Error("Physical storage floor"), {
      code: "PHYSICAL_LIMIT",
    });
  const additional = Math.max(previousAdditional, owned + reserve);
  if (
    additional + forecast > cap ||
    history + additional + forecast > globalCap
  )
    throw Object.assign(Error("Owned storage budget exceeded"), {
      code: "OWNED_LIMIT",
    });
  return {
    policy_version: 2,
    measurement_complete: true,
    free,
    owned,
    reserve,
    forecast,
    conservative_additional: additional,
    cumulative_conservative: history + additional,
    remaining: globalCap - history - additional,
    global_free_decrease_observation: Math.max(0, anchorFree - free),
    global_variation_charged: false,
  };
}

// Immutable descriptor plus individually registered roots. Never scan or reset
// historical SQL schemas. Paths are scoped by the descriptor, not by a prefix.
export function measureOwnedResources({
  identity,
  expectedIdentity,
  roots,
  watchedParents = [],
  growthFiles = [],
}) {
  if (identity !== expectedIdentity || !identity)
    throw Object.assign(Error("Inventory identity rejected"), {
      code: "OWNED_IDENTITY",
    });
  const normalized = roots.map((r) => resolve(r.path).toLowerCase());
  const duplicates = [];
  for (let i = 0; i < normalized.length; i++)
    for (let j = i + 1; j < normalized.length; j++)
      if (
        normalized[i] === normalized[j] ||
        normalized[i].startsWith(normalized[j] + "\\") ||
        normalized[j].startsWith(normalized[i] + "\\")
      )
        duplicates.push([i, j]);
  if (duplicates.length)
    throw Object.assign(Error("Overlapping owned roots"), {
      code: "OWNED_DUPLICATE",
    });
  let owned = 0;
  const samples = [];
  for (const r of roots) {
    if (!existsSync(r.path)) {
      if (r.pending === true && r.seen !== true) continue;
      throw Object.assign(Error("Registered owned resource missing"), {
        code: "OWNED_INCOMPLETE",
      });
    }
    if (r.baseline_bytes)
      throw Error("Use per-file baselines for historical resources");
    const sample = consistentAllocatedBytes(resolve(r.path));
    if (sample.complete !== true)
      throw Error("Incomplete resource measurement");
    owned += sample.bytes;
    samples.push({ path: resolve(r.path), ...sample });
  }
  const unknown = [];
  for (const watch of watchedParents) {
    for (const entry of readdirSync(watch.path)) {
      if (watch.baseline_entries.includes(entry)) continue;
      const path = resolve(watch.path, entry);
      if (
        !normalized.some(
          (root) => root === path || path.startsWith(root + "\\"),
        )
      )
        unknown.push(path);
    }
  }
  const growthSeen = new Set();
  for (const f of growthFiles) {
    const name = resolve(f.path).toLowerCase();
    if (
      growthSeen.has(name) ||
      normalized.some((r) => name === r || name.startsWith(r + "\\"))
    )
      throw Object.assign(Error("Duplicate growth resource"), {
        code: "OWNED_DUPLICATE",
      });
    growthSeen.add(name);
    if (!existsSync(f.path)) {
      if (f.baseline_bytes > 0) continue;
      throw Error("Growth resource missing");
    }
    const s = lstatSync(f.path);
    if (!s.isFile() || s.isSymbolicLink()) throw Error("Invalid growth file");
    owned += Math.max(0, Math.ceil(s.size / 4096) * 4096 - f.baseline_bytes);
  }
  if (unknown.length)
    throw Object.assign(Error("Unregistered owned entry"), {
      code: "OWNED_UNKNOWN",
    });
  return {
    identity,
    owned,
    complete: true,
    samples,
    unknown,
    duplicates,
    allocation_method:
      "complete file identity graph; conservative 4KiB estimate where native allocation unavailable",
  };
}

export function verifyOwnedDescriptor(file, expectedSha) {
  const bytes = readFileSync(file);
  if (createHash("sha256").update(bytes).digest("hex") !== expectedSha)
    throw Error("Owned descriptor changed");
  const p = JSON.parse(bytes);
  if (
    p.version !== 2 ||
    p.authorization !== "0ab86b88" ||
    p.history !== APPROVED_HISTORY ||
    p.cap !== TASK_CAP ||
    p.globalCap !== GLOBAL_CAP
  )
    throw Error("Owned policy transition rejected");
  return p;
}
