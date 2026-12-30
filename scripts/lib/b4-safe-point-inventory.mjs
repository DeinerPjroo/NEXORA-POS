import { readdir, lstat } from "node:fs/promises";
import { resolve, relative, isAbsolute } from "node:path";
import { performance } from "node:perf_hooks";

// Full inventories have their own bounded window. Awaited metadata calls keep
// STOP/physical supervision runnable; no caching or partial-snapshot acceptance.
export async function fullInventory(
  roots,
  {
    assertLive,
    deadlineMs = 5000,
    maxScans = 8,
    onScan = () => {},
    exclude = [],
    onOperation = () => {},
  } = {},
) {
  if (
    typeof assertLive !== "function" ||
    deadlineMs > 5000 ||
    deadlineMs <= 0 ||
    !roots.length ||
    maxScans < 2 ||
    maxScans > 8
  )
    throw Error("Inventory guard/window rejected");
  const started = performance.now(),
    paths = roots.map((r) => resolve(r)),
    omitted = new Set(exclude.map((p) => resolve(p).toLowerCase()));
  const inside = (a, b) => {
    const r = relative(a.toLowerCase(), b.toLowerCase());
    return !r || (!r.startsWith("..") && !isAbsolute(r));
  };
  for (let i = 0; i < paths.length; i++)
    for (let j = i + 1; j < paths.length; j++) {
      if (inside(paths[i], paths[j]) || inside(paths[j], paths[i]))
        throw Object.assign(Error("Overlapping inventory roots"), {
          code: "INVENTORY_DUPLICATE",
        });
    }
  let previous = null,
    first = null;
  const observed = new Map();
  let peakBytes = 0;
  const live = () => {
    assertLive();
    if (performance.now() - started >= deadlineMs)
      throw Object.assign(Error("Full inventory deadline"), {
        code: "INVENTORY_DEADLINE",
        diagnostic: {
          operation: "inventory",
          started_mono_ms: started,
          finished_mono_ms: performance.now(),
          elapsed_ms: performance.now() - started,
          deadline_ms: deadlineMs,
          pid: process.pid,
        },
      });
  };
  for (let scan = 1; scan <= maxScans; scan++) {
    live();
    const rows = [];
    try {
      const pending = [...paths];
      while (pending.length) {
        live();
        const batch = pending.splice(0, 32);
        onOperation("metadata_batch", batch.length);
        const records = await Promise.all(
          batch.map(async (p) => {
            live();
            const s = await lstat(p, { bigint: true });
            if (s.isSymbolicLink())
              throw Object.assign(Error("Redirected inventory resource"), {
                code: "INVENTORY_PATH",
              });
            if (!s.isFile() && !s.isDirectory())
              throw Error("Unsupported inventory resource");
            return {
              row: {
                path: p,
                identity: String(s.dev) + ":" + String(s.ino),
                kind: s.isDirectory() ? "directory" : "file",
                logical: s.isFile() ? Number(s.size) : 0,
                bytes: s.isFile() ? Math.ceil(Number(s.size) / 4096) * 4096 : 0,
                modified_ns: String(s.mtimeNs),
              },
              children: s.isDirectory()
                ? (await readdir(p)).sort().map((e) => resolve(p, e))
                : [],
            };
          }),
        );
        onOperation("metadata_batch_complete", 0);
        for (const r of records) {
          rows.push(r.row);
          pending.push(
            ...r.children.filter((p) => !omitted.has(p.toLowerCase())),
          );
        }
        if (rows.length + pending.length > 100000)
          throw Error("Inventory resource bound exceeded");
      }
      rows.sort((a, b) => a.path.localeCompare(b.path));
      peakBytes = Math.max(
        peakBytes,
        rows.reduce((n, r) => n + r.bytes, 0),
      );
      for (const row of rows) {
        const key = row.path + "\0" + row.identity;
        if (!observed.has(key) || observed.get(key).bytes < row.bytes)
          observed.set(key, row);
      }
      live();
      await onScan(scan, rows);
      live();
      const signature = JSON.stringify(
        rows.map(({ path, identity, kind, bytes }) => [
          path,
          identity,
          kind,
          bytes,
        ]),
      );
      if (signature === previous)
        return {
          complete: true,
          at: Date.now(),
          elapsed_ms: performance.now() - started,
          scans: scan,
          rows,
          bytes: rows.reduce((n, r) => n + r.bytes, 0),
          peak_bytes: peakBytes,
          observed_rows: [...observed.values()],
          first_error: first,
          allocation_method:
            "4KiB conservative estimate; mtime recorded independently",
        };
      previous = signature;
    } catch (error) {
      first ??= {
        code: error.code ?? "IO_ERROR",
        syscall: error.syscall ?? null,
      };
      previous = null;
      if (!["ENOENT", "EPERM", "EBUSY"].includes(error.code)) throw error;
    }
  }
  throw Object.assign(Error("Complete inventory unavailable"), {
    code: "INVENTORY_INCOMPLETE",
    first_error: first,
  });
}

export function inventoryGrowth(before, after) {
  if (!before.complete || !after.complete)
    throw Error("Incomplete inventory comparison");
  const old = new Map(before.rows.map((r) => [r.path, r])),
    now = new Map(after.rows.map((r) => [r.path, r]));
  let growth = 0;
  const added = [],
    modified = [],
    missing = [];
  const priorAllocation = new Map(
    (before.observed_rows ?? before.rows).map((r) => [
      r.path + "\0" + r.identity,
      r.bytes,
    ]),
  );
  for (const r of after.observed_rows ?? after.rows)
    growth += Math.max(
      0,
      r.bytes - (priorAllocation.get(r.path + "\0" + r.identity) ?? 0),
    );
  for (const [path, r] of now) {
    const p = old.get(path);
    if (!p) {
      added.push(path);
    } else {
      if (
        p.identity !== r.identity ||
        p.logical !== r.logical ||
        p.modified_ns !== r.modified_ns
      )
        modified.push(path);
    }
  }
  for (const path of old.keys()) if (!now.has(path)) missing.push(path);
  return { growth, added, modified, missing, deletion_credit: 0 };
}

export function requireFreshInventory(
  snapshot,
  { now = Date.now(), maxAgeMs = 1000, reservation, requiredBytes } = {},
) {
  if (
    snapshot.complete !== true ||
    !Number.isSafeInteger(snapshot.at) ||
    now < snapshot.at ||
    now - snapshot.at > maxAgeMs
  )
    throw Object.assign(Error("Required inventory stale or invalid"), {
      code: "INVENTORY_STALE",
    });
  if (!Number.isSafeInteger(reservation) || reservation < requiredBytes)
    throw Error("Inventory reservation insufficient");
  return snapshot;
}
