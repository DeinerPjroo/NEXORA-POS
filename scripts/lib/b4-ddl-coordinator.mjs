import {
  readFileSync,
  writeFileSync,
  existsSync,
  readdirSync,
  mkdirSync,
  renameSync,
  appendFileSync,
  statfsSync,
} from "node:fs";
import { resolve, relative } from "node:path";
import {
  randomUUID,
  randomBytes,
  createHmac,
  createHash,
  timingSafeEqual,
} from "node:crypto";

export function authenticatedFrame(payload, key) {
  const bytes = Buffer.from(JSON.stringify(payload));
  return {
    payload: bytes.toString("base64"),
    mac: createHmac("sha256", key).update(bytes).digest("hex"),
  };
}
export function decodeFrame(wire, key) {
  if (
    !wire ||
    typeof wire.payload !== "string" ||
    wire.payload.length > 24000 ||
    !/^[a-f0-9]{64}$/.test(wire.mac ?? "")
  )
    throw Object.assign(Error("Invalid DDL frame"), { code: "DDL_AUTH" });
  const bytes = Buffer.from(wire.payload, "base64"),
    mac = createHmac("sha256", key).update(bytes).digest();
  if (!timingSafeEqual(mac, Buffer.from(wire.mac, "hex")))
    throw Object.assign(Error("DDL authentication rejected"), {
      code: "DDL_AUTH",
    });
  return {
    value: JSON.parse(bytes),
    digest: createHash("sha256").update(bytes).digest("hex"),
  };
}
export function atomicJson(path, value) {
  const tmp = path + "." + randomUUID() + ".pending";
  writeFileSync(tmp, JSON.stringify(value));
  renameSync(tmp, path);
}
export function initializeDdlControl(c, sourceMap, sourcePaths = {}) {
  const dir = resolve(c.run_root, "ddl");
  mkdirSync(resolve(dir, "channels"), { recursive: true });
  const file = resolve(dir, "control.private.json");
  if (existsSync(file)) throw Error("DDL control already issued");
  const control = {
    version: 1,
    context_id: c.id,
    context_sha: c.sha,
    secret: randomBytes(32).toString("hex"),
    source_map: sourceMap,
    source_paths: sourcePaths,
  };
  writeFileSync(file, JSON.stringify(control), { flag: "wx" });
  return control;
}
export function issueDdlChannel(
  c,
  control,
  {
    kind = "filesystem",
    slot = "",
    database = "",
    binary = process.execPath,
    units = {},
  } = {},
) {
  const id = randomUUID(),
    dir = resolve(c.run_root, "ddl/channels", id);
  mkdirSync(dir);
  mkdirSync(resolve(dir, "requests"));
  mkdirSync(resolve(dir, "responses"));
  const cfg = {
    version: 1,
    id,
    context_id: c.id,
    context_sha: control.context_sha,
    kind,
    slot,
    database,
    binary,
    units,
    secret: randomBytes(32).toString("hex"),
  };
  writeFileSync(
    resolve(dir, "descriptor.private.json"),
    JSON.stringify(authenticatedFrame(cfg, control.secret)),
    { flag: "wx" },
  );
  return { cfg, dir };
}

// DDL is admitted only against a complete snapshot plus a finite reservation.
// While the worker owns that reservation, monitor physical space continuously;
// never label that interval as a complete filesystem sample.
export class DdlCoordinator {
  constructor(
    c,
    control,
    {
      checkContext,
      measure,
      physical,
      onStop,
      reservation = 100663296,
      leaseMilliseconds = 20000,
    } = {},
  ) {
    if (
      c.kind === "integrated" &&
      (reservation !== 100663296 || leaseMilliseconds !== 20000)
    )
      throw Error("DDL laboratory reservation changed");
    this.c = c;
    this.control = control;
    this.checkContext = checkContext;
    this.measure = measure;
    this.physical =
      physical ??
      (() => {
        const s = statfsSync(c.run_root);
        return s.bavail * s.bsize;
      });
    this.onStop = onStop;
    this.reservation = reservation;
    this.leaseMilliseconds = leaseMilliseconds;
    this.workers = new Map();
    this.active = null;
    this.firstFailure = null;
    this.lastApproved = null;
    this.lastIdle = 0;
    this.timer = null;
  }
  start() {
    this.checkContext();
    this.lastApproved = this.measure(0);
    this.timer = setInterval(() => this.tick(), 100);
    return this;
  }
  close() {
    clearInterval(this.timer);
    this.timer = null;
  }
  fail(error) {
    if (!this.firstFailure) {
      const safePath = (p) => {
        if (typeof p !== "string") return null;
        const name = relative(this.c.run_root, p);
        return {
          role: name.startsWith("..")
            ? "outside_run_root"
            : name.replaceAll("\\", "/"),
          sha256: createHash("sha256").update(p).digest("hex"),
        };
      };
      this.firstFailure = {
        at: new Date().toISOString(),
        reason: ["DDL_STORAGE_LIMIT", "DDL_RESERVATION"].includes(error.code)
          ? "storage_limit"
          : ["SUPERVISOR_CONTINUITY_LOST", "SUPERVISOR_COMMUNICATION"].includes(
                error.code,
              )
            ? error.code === "SUPERVISOR_COMMUNICATION"
              ? "supervisor_communication_error"
              : "supervisor_continuity_error"
            : [
                  "MEASUREMENT_UNSTABLE",
                  "INVENTORY_DEADLINE",
                  "INVENTORY_INCOMPLETE",
                ].includes(error.code)
              ? "storage_measurement_error"
              : "ddl_coordination_error",
        error_class: error.name ?? "Error",
        error_code: error.code ?? "DDL_CONTROL",
        supervisor_diagnostic: error.diagnostic ?? null,
        syscall: typeof error.syscall === "string" ? error.syscall : null,
        source_path: safePath(error.path),
        destination_path: safePath(error.dest),
        coordinator_phase: this.diagnosticPhase ?? "unspecified",
        stack_frames: String(error.stack ?? "")
          .split("\n")
          .filter((s) => /^\s+at /.test(s))
          .slice(0, 6)
          .map((s) =>
            s
              .replaceAll(resolve(this.c.run_root, "../.."), "<workspace>")
              .replaceAll(
                resolve(this.c.run_root, "../..").replaceAll("\\", "/"),
                "<workspace>",
              ),
          ),
        active_unit: this.active?.unit ?? null,
        worker_id: this.active?.worker.cfg.id ?? null,
        pid: this.active?.worker.pid ?? null,
        last_approved: this.lastApproved,
      };
      try {
        writeFileSync(
          resolve(this.c.run_root, "ddl/first-failure.json"),
          JSON.stringify(this.firstFailure),
          { flag: "wx" },
        );
      } finally {
        try {
          this.onStop?.(error);
        } catch {
          /* Never replace the first failure with cleanup errors. */
        }
      }
    }
  }
  stopped() {
    return this.firstFailure !== null || existsSync(this.c.stop_file);
  }
  packageMaximum(){return this.c.authorization==='e2a1f721-no-sql'?150994944:75497472;}
  reservationFor(worker){if(worker.cfg.kind!=='package')return this.reservation;if(this.c.authorization!=='e2a1f721-no-sql')return 75497472;return Math.max(0,this.packageMaximum()-Math.max(0,(this.approved?.owned??this.lastApproved?.owned??0)-(worker.packageStartOwned??(this.approved?.owned??0))));}
  physicalWatch() {
    const free = this.physical();
    const observed = Math.max(0, this.c.anchor_free - free),
      known = this.lastApproved?.conservative_additional ?? 0;
    if (
      free < 8589934592 ||
      (this.c.storage_policy_version !== 2 &&
        observed > this.c.maximum_additional) ||
      this.c.historical_floor +
        (this.c.storage_policy_version === 2
          ? known
          : Math.max(observed, known)) >
        this.c.cumulative_maximum
    )
      throw Object.assign(Error("Login diagnostic storage rejected"), {
        code: "DDL_STORAGE_LIMIT",
      });
    if (this.active) {
      const growth = Math.max(0, this.active.freeAtPermit - free);
      if (this.c.storage_policy_version !== 2 && growth > this.reservation)
        throw Object.assign(Error("DDL reservation exceeded"), {
          code: "DDL_RESERVATION",
        });
      try {
        process.kill(this.active.worker.pid, 0);
      } catch {
        throw Object.assign(Error("DDL worker communication lost"), {
          code: "DDL_COMMUNICATION",
        });
      }
      if (performance.now() - this.active.since > this.leaseMilliseconds)
        throw Object.assign(Error("DDL completion lease elapsed"), {
          code: "DDL_COMMUNICATION",
        });
    }
    if(this.inventory?.pending){
      const a=this.pendingPhysical??={samples:0,min_free:free,max_observed:observed};
      a.samples++;a.min_free=Math.min(a.min_free,free);a.max_observed=Math.max(a.max_observed,observed);
      return;
    }
    const coalesced=this.pendingPhysical??null;this.pendingPhysical=null;
    appendFileSync(
      resolve(this.c.run_root, "ddl/physical-watch.jsonl"),
      JSON.stringify({
        at: new Date().toISOString(),
        context_id: this.c.id,
        mode: this.active ? "ddl_reserved" : "safe_point",
        free,
        observed,
        reservation: this.active ? this.reservationFor(this.active.worker) : 0,
        unit: this.active?.unit ?? null,
        coalesced,
      }) + "\n",
    );
  }
  discover() {
    const dir = resolve(this.c.run_root, "ddl/channels");
    for (const id of readdirSync(dir)) {
      if (this.workers.has(id)) continue;
      if (!/^[a-f0-9-]{36}$/.test(id)) throw Error("Invalid DDL channel");
      const folder = resolve(dir, id),
        file = resolve(folder, "descriptor.private.json");
      if (!existsSync(file)) continue;
      const { value: cfg } = decodeFrame(
        JSON.parse(readFileSync(file)),
        this.control.secret,
      );
      if (
        cfg.id !== id ||
        cfg.context_id !== this.c.id ||
        cfg.context_sha !== this.control.context_sha ||
        !["filesystem", "provider", "migrator", "package"].includes(cfg.kind)
      )
        throw Object.assign(Error("Foreign DDL descriptor"), {
          code: "DDL_IDENTITY",
        });
      if (cfg.kind === "filesystem" && this.c.kind !== "directed")
        throw Object.assign(Error("No filesystem test in integral"), {
          code: "DDL_IDENTITY",
        });
      if(cfg.kind==='package') {
        const approved=(this.c.coordination_version===7&&this.c.authorization==='e2a1f721-no-sql'&&this.c.kind==='directed'&&this.c.purpose==='preparation_validation_without_sql')||(this.c.coordination_version===5&&this.c.authorization==='2c8c6a75-integral10')||(this.c.coordination_version===6&&this.c.authorization==='5f5122d5-no-sql'&&this.c.kind==='directed'&&this.c.purpose==='preparation_validation_without_sql');
        if(!approved||cfg.slot!=='package'||cfg.database!==''||resolve(cfg.binary).toLowerCase()!==resolve(process.execPath).toLowerCase()||Object.keys(cfg.units).length!==1||cfg.units['package:batch']!==this.control.source_map['package:batch'])throw Error('Package channel not authorized');
      }
      if (!["filesystem","package"].includes(cfg.kind)) {
        if (
          this.c.kind !== "integrated" ||
          !["local", "cloud"].includes(cfg.slot) ||
          !/^nexora_test_[a-f0-9]{16}$/.test(cfg.database)
        )
          throw Error("Invalid DDL SQL descriptor");
        const slot = JSON.parse(
          readFileSync(
            resolve(this.c.run_root, `slot-${cfg.slot}.private.json`),
          ),
        );
        if (
          slot.context_id !== this.c.id ||
          slot.database !== cfg.database ||
          resolve(cfg.binary).toLowerCase() !==
            resolve("C:/xampp/php/php.exe").toLowerCase()
        )
          throw Object.assign(Error("DDL fixture identity mismatch"), {
            code: "DDL_IDENTITY",
          });
        for (const [name, sha] of Object.entries(cfg.units))
          if (this.control.source_map[name] !== sha)
            throw Object.assign(Error("Changed DDL source"), {
              code: "DDL_SOURCE",
            });
      }
      this.workers.set(id, {
        cfg,
        folder,
        next: 1,
        pid: null,
        finished: false,
      });
    }
  }
  respond(worker, request, digest, action, approved = false) {
    this.diagnosticPhase = "authenticated_response_write";
    const response = {
      context_id: this.c.id,
      worker_id: worker.cfg.id,
      seq: request.seq,
      pid: request.pid,
      request_sha256: digest,
      action,
      checkpoint_approved: approved,
      reservation_bytes: action === "permit" ? this.reservationFor(worker) : 0,
      ...(worker.cfg.kind==='package'?{total_reservation_bytes:this.packageMaximum()}:{}),
    };
    atomicJson(
      resolve(worker.folder, "responses", `${request.seq}.json`),
      authenticatedFrame(response, worker.cfg.secret),
    );
    worker.next++;
  }
  handle(worker, request, digest) {
    if (
      request.context_id !== this.c.id ||
      request.context_sha !== this.control.context_sha ||
      request.worker_id !== worker.cfg.id ||
      request.seq !== worker.next ||
      !Number.isSafeInteger(request.pid) ||
      request.pid < 1 ||
      resolve(request.binary).toLowerCase() !==
        resolve(worker.cfg.binary).toLowerCase()
    )
      throw Object.assign(Error("DDL process/context identity rejected"), {
        code: "DDL_IDENTITY",
      });
    if (worker.pid !== null && worker.pid !== request.pid)
      throw Object.assign(Error("DDL process changed"), {
        code: "DDL_IDENTITY",
      });
    worker.pid ??= request.pid;
    if (request.phase === "hello") {
      if (request.seq !== 1 || worker.finished)
        throw Error("Invalid DDL hello");
      if (!["filesystem","package"].includes(worker.cfg.kind)) {
        const d = request.sql_identity ?? {},
          path = String(d.datadir ?? "")
            .replaceAll("\\", "/")
            .replace(/\/$/, "")
            .toLowerCase();
        if (
          Number(d.port) !== 3322 ||
          Number(d.recovery) !== 0 ||
          d.version !== "11.4.14-MariaDB" ||
          !path.endsWith("/.runtime/sql-eval6a2-11.4.14-3322/data") ||
          d.database_name !==
            (worker.cfg.kind === "provider" ? "mysql" : worker.cfg.database)
        )
          throw Object.assign(Error("DDL SQL server rejected"), {
            code: "DDL_IDENTITY",
          });
      }
      return this.respond(
        worker,
        request,
        digest,
        this.stopped() ? "stop" : "hello",
      );
    }
    if (worker.finished) throw Error("DDL worker already finished");
    if (request.phase === "before") {
      if (this.stopped()) return this.respond(worker, request, digest, "stop");
      if (this.active)
        throw Object.assign(Error("Concurrent DDL is not admitted"), {
          code: "DDL_CONCURRENCY",
        });
      if (worker.cfg.units[request.unit] !== request.source_sha256)
        throw Object.assign(Error("Unapproved DDL unit"), {
          code: "DDL_SOURCE",
        });
      if (worker.cfg.kind !== "filesystem") {
        const source = this.control.source_paths[request.unit];
        if (
          !source ||
          createHash("sha256").update(readFileSync(source)).digest("hex") !==
            request.source_sha256
        )
          throw Object.assign(
            Error("DDL source changed since admission seal"),
            { code: "DDL_SOURCE" },
          );
      }
      this.checkContext();
      this.diagnosticPhase = "ddl_admission_budget";
      const b = this.measure(this.reservationFor(worker));
      if(worker.cfg.kind==='package')worker.packageStartOwned??=b.owned;
      this.lastApproved = b;
      this.active = {
        worker,
        unit: request.unit,
        before: b,
        freeAtPermit: this.physical(),
        since: performance.now(),
        reservation: this.reservationFor(worker),
      };
      return this.respond(worker, request, digest, "permit", true);
    }
    if (request.phase === "after") {
      if (this.active?.worker !== worker || this.active.unit !== request.unit)
        throw Object.assign(Error("Unmatched DDL completion"), {
          code: "DDL_SEQUENCE",
        });
      const active = this.active;
      if (request.success === false)
        this.fail(
          Object.assign(Error("DDL worker reported failure"), {
            code: request.error_code ?? "DDL_WORKER",
          }),
        );
      if (!this.stopped()) {
        this.checkContext();
        this.diagnosticPhase = "ddl_completion_budget";
        const b = this.measure(0);
        if (b.owned - active.before.owned > active.reservation)
          throw Object.assign(Error("DDL allocation exceeded reservation"), {
            code: "DDL_RESERVATION",
          });
        if(worker.cfg.kind==='package'&&b.owned-worker.packageStartOwned>this.packageMaximum())
          throw Object.assign(Error('Complete package allocation exceeded reservation'),{code:'DDL_RESERVATION'});
        this.lastApproved = b;
      }
      this.active = null;
      appendFileSync(
        resolve(this.c.run_root, "ddl/checkpoints.jsonl"),
        JSON.stringify({
          worker_id: worker.cfg.id,
          pid: worker.pid,
          unit: request.unit,
          approved: !this.stopped(),
          last_approved: this.lastApproved,
        }) + "\n",
      );
      return this.respond(
        worker,
        request,
        digest,
        this.stopped() ? "stop" : "checkpoint",
        !this.stopped(),
      );
    }
    if (request.phase === "finished") {
      if (this.active?.worker === worker)
        throw Object.assign(Error("DDL completion missing"), {
          code: "DDL_SEQUENCE",
        });
      worker.finished = true;
      return this.respond(
        worker,
        request,
        digest,
        this.stopped() ? "stop" : "finished",
        !this.stopped(),
      );
    }
    throw Object.assign(Error("Invalid DDL phase"), { code: "DDL_SEQUENCE" });
  }
  tick() {
    // A failed physical guard stops admission, but must still answer completion
    // messages so the current DDL can drain without authorizing its successor.
    try {
      this.diagnosticPhase = "physical_watch";
      this.physicalWatch();
    } catch (error) {
      this.fail(error);
    }
    try {
      this.diagnosticPhase = "context_check";
      if (!this.stopped()) this.checkContext();
      this.diagnosticPhase = "worker_discovery";
      this.discover();
      for (const worker of this.workers.values()) {
        const f = resolve(worker.folder, "requests", `${worker.next}.json`);
        if (!existsSync(f)) continue;
        this.diagnosticPhase = "request_read";
        const { value, digest } = decodeFrame(
          JSON.parse(readFileSync(f)),
          worker.cfg.secret,
        );
        try {
          this.diagnosticPhase = "worker_request";
          this.handle(worker, value, digest);
        } catch (error) {
          this.fail(error);
          if (
            !existsSync(
              resolve(worker.folder, "responses", `${value.seq}.json`),
            ) &&
            Number.isSafeInteger(value.seq)
          )
            this.respond(worker, value, digest, "stop");
        }
      }
      if (
        !this.active &&
        !this.stopped() &&
        performance.now() - this.lastIdle >= 500
      ) {
        this.diagnosticPhase = "idle_budget";
        this.lastApproved = this.measure(0);
        this.lastIdle = performance.now();
      }
    } catch (error) {
      this.fail(error);
    }
  }
  requireHealthyIdle() {
    this.tick();
    if (this.firstFailure || this.stopped())
      throw Object.assign(Error("DDL coordination failed"), {
        code: this.firstFailure?.error_code ?? "DDL_STOPPED",
      });
    if (this.active || [...this.workers.values()].some((w) => !w.finished))
      throw Error("DDL worker not finished");
    return this.lastApproved;
  }
}
