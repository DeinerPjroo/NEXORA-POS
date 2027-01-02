import { readdir, lstat } from "node:fs/promises";
import { resolve, relative, isAbsolute } from "node:path";
import { performance } from "node:perf_hooks";
import { setTimeout as pause } from "node:timers/promises";

export function inventoryDifferences(before, after) {
  const a=new Map(before.map(r=>[r.path,r])),b=new Map(after.map(r=>[r.path,r]));
  const changes=[];let total=0;
  const add=x=>{total++;if(changes.length<16)changes.push(x);};
  for(const [path,r]of b){const p=a.get(path);if(!p){add({path,change:'appeared'});continue;}
    if(p.identity!==r.identity||p.kind!==r.kind)add({path,change:'identity',before:p.identity,after:r.identity});
    if(p.bytes!==r.bytes)add({path,change:'allocation',before:p.bytes,after:r.bytes});
    if((p.observed_allocated_bytes??p.bytes)!==(r.observed_allocated_bytes??r.bytes))add({path,change:'observed_allocation',before:p.observed_allocated_bytes??p.bytes,after:r.observed_allocated_bytes??r.bytes});
  }
  for(const path of a.keys())if(!b.has(path))add({path,change:'disappeared'});
  return {total,changes,truncated:total>changes.length};
}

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
    activeAllocations = [],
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
  // Explicit finite upper bounds only for authenticated journals admitted by
  // the supervisor. Every path/type/identity and observed allocation is still
  // measured; the whole bound is charged from its first observation.
  const bounds=new Map(activeAllocations.map(b=>[resolve(b.path),{...b}]));
  if(bounds.size!==activeAllocations.length||[...bounds.values()].some(b=>!Number.isSafeInteger(b.bytes)||b.bytes<=0||b.bytes>4194304||b.bytes%4096))throw Error('Active allocation bounds rejected');
  let previousRows=null;const differences=[],scanOutcomes=[];
  const metadataError=error=>error&&typeof error==='object'?error:Object.assign(Error('Metadata failure without error object'),{code:'INVENTORY_METADATA_FAILURE'});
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
  let longestScanMs = 0, retryWaitMs = 0, retryWaits = 0;
  for (let scan = 1; scan <= maxScans; scan++) {
    live();
    // A match must belong to this consecutive pair, never bridge a wait.
    // Keep previousRows/observed intact for differences and high-water evidence.
    if (scan % 2 === 1) previous = null;
    const scanStarted = performance.now();
    const rows = [];
    try {
      const pending = [...paths];
      while (pending.length) {
        live();
        const batch = pending.splice(0, 32);
        onOperation("metadata_batch", batch.length);
        let pendingMetadata=batch.length,firstBatchError=null,terminalBatchError=null;
        // A rejected Promise.all used to leave sibling metadata reads running
        // while the next scan began. Drain this batch before retrying. These are
        // read-only operations; live/deadline checks still prohibit a late result.
        const settled = await Promise.allSettled(
          batch.map(async (p) => {
           try {
            live();
            const s = await lstat(p, { bigint: true });
            const bound=bounds.get(p),identity=String(s.dev)+':'+String(s.ino);
            if(bound){
              if(!s.isFile()||s.isSymbolicLink()||Number(s.size)>bound.bytes)throw Object.assign(Error('Active journal allocation exceeded'),{code:'INVENTORY_ACTIVE_BOUND'});
              bound.identity??=identity;
              if(bound.identity!==identity)throw Object.assign(Error('Active journal identity changed'),{code:'INVENTORY_ACTIVE_IDENTITY'});
            }
            if (s.isSymbolicLink())
              throw Object.assign(Error("Redirected inventory resource"), {
                code: "INVENTORY_PATH",
              });
            if (!s.isFile() && !s.isDirectory())
              throw Error("Unsupported inventory resource");
            return {
              row: {
                path: p,
                identity,
                kind: s.isDirectory() ? "directory" : "file",
                logical: s.isFile() ? Number(s.size) : 0,
                bytes: bound?.bytes??(s.isFile() ? Math.ceil(Number(s.size) / 4096) * 4096 : 0),
                ...(bound?{allocation_bound_bytes:bound.bytes,observed_allocated_bytes:Math.ceil(Number(s.size)/4096)*4096}:{}),
                modified_ns: String(s.mtimeNs),
              },
              children: s.isDirectory()
                ? (await readdir(p)).sort().map((e) => resolve(p, e))
                : [],
            };
           } catch(error) {
            error=metadataError(error);
            firstBatchError??=error;
            if(!['ENOENT','EPERM','EBUSY'].includes(error.code))terminalBatchError??=error;
            throw error;
           } finally {
            pendingMetadata--;
            try{onOperation('metadata_batch',pendingMetadata);}
            catch(error){error=metadataError(error);firstBatchError??=error;terminalBatchError??=error;}
           }
          }),
        );
        onOperation(firstBatchError?'metadata_batch_failed':'metadata_batch_complete',pendingMetadata);
        if(firstBatchError)first??={code:firstBatchError.code??'IO_ERROR',syscall:firstBatchError.syscall??null,scan};
        live();
        if(terminalBatchError)throw terminalBatchError;
        if(firstBatchError)throw firstBatchError;
        const records=settled.map(r=>r.value);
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
      for(const path of bounds.keys())if(!rows.some(r=>r.path===path))throw Object.assign(Error('Active journal missing from complete inventory'),{code:'INVENTORY_ACTIVE_MISSING'});
      if(previousRows)differences.push({scan,...inventoryDifferences(previousRows,rows)});
      previousRows=rows;
      scanOutcomes.push({scan,complete:true,rows:rows.length,pending_metadata:0});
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
      if (scan % 2 === 0 && signature === previous)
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
          scan_differences:differences,
          scan_outcomes:scanOutcomes,
          retry_wait_ms: retryWaitMs,
          retry_waits: retryWaits,
          complete_pairs: scan / 2,
          allocation_method:
            "4KiB conservative estimate; mtime recorded independently",
        };
      previous = signature;
    } catch (error) {
      const scanError={
        code: error.code ?? "IO_ERROR",
        syscall: error.syscall ?? null,
        scan,
      };
      first??=scanError;
      if(scanOutcomes.at(-1)?.scan!==scan)scanOutcomes.push({scan,complete:false,error:scanError,pending_metadata:0});
      previous = null;
      if (!["ENOENT", "EPERM", "EBUSY"].includes(error.code)){
        error.scan_differences??=differences;error.scan_outcomes??=scanOutcomes;error.first_error??=first;throw error;
      }
    }
    longestScanMs = Math.max(longestScanMs, performance.now() - scanStarted);
    // No artificial wait inside a pair. Distribute only inter-pair waits within
    // the SAME deadline, reserving observed cost for all remaining full scans.
    // The awaited slices leave the independent monitor and STOP runnable.
    if (scan < maxScans && scan % 2 === 0) {
      const remaining = deadlineMs - (performance.now() - started);
      const scansLeft = maxScans - scan;
      const pairsLeft = Math.floor(scansLeft / 2);
      // The final pair has no later pair to wait for. Use the remaining window,
      // retaining measured scan cost and at least one existing 25ms wait slice
      // as margin. Never move the deadline or compare across the inter-pair wait.
      const delay = pairsLeft > 0 ? Math.max(0, Math.floor(pairsLeft===1
        ? remaining-longestScanMs*scansLeft-Math.max(25,longestScanMs)
        : (remaining-longestScanMs*scansLeft)/(pairsLeft+1))) : 0;
      if (delay > 0) {
        const until = performance.now() + delay;
        retryWaits++;
        onOperation("retry_wait", delay);
        const beforeWait = performance.now();
        while (performance.now() < until) {
          live();
          await pause(Math.min(25, Math.max(1, until - performance.now())));
        }
        retryWaitMs += performance.now() - beforeWait;
        live();
        onOperation("retry_wait_complete", 0);
      }
    }
  }
  throw Object.assign(Error("Complete inventory unavailable"), {
    code: "INVENTORY_INCOMPLETE",
    first_error: first,
    scan_differences:differences,
    scan_outcomes:scanOutcomes,
    elapsed_ms: performance.now() - started,
    retry_wait_ms: retryWaitMs,
    retry_waits: retryWaits,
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
