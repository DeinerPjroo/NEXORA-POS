import { appendFileSync, readFileSync } from "node:fs";
import { resolve } from "node:path";
import { monitorEventLoopDelay, performance } from "node:perf_hooks";

export const CONTINUITY_LIMIT_MS = 5000;
export class SupervisorTelemetry {
  constructor(root, id, fail) {
    this.root = root;
    this.id = id;
    this.fail = fail;
    this.previous = performance.now();
    this.operation = { group: null, operation: "initializing", pending_io: 0 };
    this.delay = monitorEventLoopDelay({ resolution: 20 });
    this.delay.enable();
    this.started = performance.now();
    this.lastRecord = 0;
    this.sequence = 0;
    this.coalescedHeartbeats=0;
  }
  frame(action, extra = {}) {
    return {
      at: new Date().toISOString(),
      mono_ms: performance.now(),
      id: this.id,
      pid: process.pid,
      parent_pid: process.ppid,
      sequence: ++this.sequence,
      action,
      ...this.operation,
      event_loop_max_ms: Number.isFinite(this.delay.max)
        ? this.delay.max / 1e6
        : 0,
      ...extra,
    };
  }
  record(action, extra = {}) {
    const row = this.frame(action, extra);
    appendFileSync(
      resolve(this.root, "continuity-telemetry.jsonl"),
      JSON.stringify(row) + "\n",
    );
    return row;
  }
  assertContinuity() {
    const elapsed = performance.now() - this.previous;
    if (elapsed > CONTINUITY_LIMIT_MS)
      throw Object.assign(Error("Supervisor continuity lost"), {
        code: "SUPERVISOR_CONTINUITY_LOST",
        diagnostic: this.frame("continuity_lost", {
          heartbeat_age_ms: elapsed,
          limit_ms: CONTINUITY_LIMIT_MS,
        }),
      });
  }
  start() {
    this.previous = performance.now();
    this.record("started");
    this.timer = setInterval(() => {
      try {
        this.assertContinuity();
        this.previous = performance.now();
        if (this.previous - this.lastRecord >= 1000) {
          if(this.operation.group===null){this.record("heartbeat",{coalesced_heartbeats:this.coalescedHeartbeats});this.coalescedHeartbeats=0;}
          else this.coalescedHeartbeats++;
          this.lastRecord = this.previous;
          this.delay.reset();
        }
      } catch (e) {
        this.fail(e);
      }
    }, 100);
    return this;
  }
  begin(group, operation) {
    this.assertContinuity();
    this.operation = {
      group,
      operation,
      pending_io: 0,
      operation_started_mono_ms: performance.now(),
    };
    this.record("inventory_begin");
  }
  io(operation, pending) {
    this.operation.operation = operation;
    this.operation.pending_io = pending;
  }
  end(error = null, differences=[], scanOutcomes=[]) {
    this.record(error ? "inventory_failed" : "inventory_end", {
      duration_ms: performance.now() - this.operation.operation_started_mono_ms,
      error_code: error?.code ?? null,
      coalesced_heartbeats:this.coalescedHeartbeats,
      scan_differences:differences,
      scan_outcomes:scanOutcomes,
      first_scan_error:error?.first_error??null,
    });
    this.coalescedHeartbeats=0;
    if (error) {
      error.diagnostic ??= this.frame("first_exception", {
        duration_ms:
          performance.now() - this.operation.operation_started_mono_ms,
        first_scan_error:error.first_error??null,
        scan_outcomes:scanOutcomes,
      });
    }
    this.operation = { group: null, operation: "idle", pending_io: 0 };
  }
  close() {
    clearInterval(this.timer);
    this.delay.disable();
  }
}

export function latestApprovedBudget(root, id, fallback = null) {
  // A failed publication may leave this file at the last approved version;
  // never substitute a partially measured candidate or mutate old evidence.
  try {
    const b = JSON.parse(readFileSync(resolve(root, "storage-latest.json")));
    if (
      b.id === id &&
      b.measurement_complete === true &&
      Number.isSafeInteger(b.conservative_additional) &&
      (b.sequence ?? 0) >= (fallback?.sequence ?? 0)
    )
      return b;
  } catch {}
  return fallback;
}
