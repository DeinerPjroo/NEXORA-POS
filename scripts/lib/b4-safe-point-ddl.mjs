import { DdlCoordinator, decodeFrame } from "./b4-ddl-coordinator.mjs";
import { existsSync, readFileSync } from "node:fs";
import { resolve } from "node:path";

// Keep the established authenticated DDL protocol and admission rules. Only
// the complete measurement adapter is asynchronous; physical watch stays live.
export class SafePointDdlCoordinator extends DdlCoordinator {
  constructor(c, control, options) {
    super(c, control, {
      ...options,
      measure: () => {
        if (!this.approved) throw Error("Complete DDL snapshot required");
        return this.approved;
      },
    });
    this.inventory = options.inventory;
  }
  async start() {
    this.checkContext();
    this.approved = this.lastApproved = await this.inventory.refresh();
    this.timer = setInterval(() => this.tick(), 100);
    this.physicalTimer = setInterval(() => {
      try {
        this.checkContext();
        this.physicalWatch();
      } catch (e) {
        this.fail(e);
      }
    }, 100);
    return this;
  }
  close() {
    super.close();
    clearInterval(this.physicalTimer);
  }
  async tick() {
    if (this.busy) return;
    this.busy = true;
    try {
      this.physicalWatch();
      if (!this.stopped()) this.checkContext();
      this.discover();
      for (const worker of this.workers.values()) {
        const f = resolve(worker.folder, "requests", `${worker.next}.json`);
        if (!existsSync(f)) continue;
        const { value, digest } = decodeFrame(
          JSON.parse(readFileSync(f)),
          worker.cfg.secret,
        );
        try {
          if (["before", "after"].includes(value.phase) && !this.stopped()) {
            this.approved = await this.inventory.refresh(Date.now());
            // The before call needs both the complete snapshot and its entire
            // finite reservation, exactly as in the synchronous coordinator.
            if (
              value.phase === "before" &&
              this.approved.conservative_additional + this.reservationFor(worker) >
                this.c.maximum_additional
            )
              throw Error("DDL reservation exceeds budget");
          }
          super.handle(worker, value, digest);
          // this.active retains the finite DDL capacity reservation. It does
          // not suspend complete inventories or extend checkpoint freshness.
        } catch (e) {
          this.fail(e);
          if (
            Number.isSafeInteger(value.seq) &&
            !existsSync(
              resolve(worker.folder, "responses", `${value.seq}.json`),
            )
          )
            this.respond(worker, value, digest, "stop");
        }
      }
    } catch (e) {
      this.fail(e);
    } finally {
      this.busy = false;
    }
  }
  async requireHealthyIdle() {
    while (this.busy) await new Promise((r) => setTimeout(r, 10));
    await this.tick();
    if (this.firstFailure || this.stopped())
      throw Error("DDL coordination failed");
    if (this.active || [...this.workers.values()].some((w) => !w.finished))
      throw Error("DDL worker not finished");
    return this.lastApproved;
  }
}
