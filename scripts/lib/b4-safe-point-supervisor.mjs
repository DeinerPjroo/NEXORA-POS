import {timingProfile} from './b4-infrastructure-time.mjs';
import {decodeFrame,authenticatedFrame} from './b4-ddl-coordinator.mjs';
import {gzipSync,gunzipSync} from 'node:zlib';
import {continuityKey} from './b4-continuity-lease.mjs';
import {TaskBudget} from './b4-task-budget.mjs';
import {
  fullInventory,
  inventoryGrowth,
  requireFreshInventory,
} from "./b4-safe-point-inventory.mjs";
import {
  readFileSync,
  readdirSync,
  existsSync,
  writeFileSync,
  statfsSync,
  lstatSync,
} from "node:fs";
import { resolve, relative, isAbsolute } from "node:path";
import { createHash } from "node:crypto";
import { persistStorageJournal } from "./b4-storage-journal.mjs";
import { SupervisorTelemetry } from "./b4-supervisor-telemetry.mjs";
import { assertContinuityLease } from "./b4-continuity-lease.mjs";

export const SAFE_HISTORY = 2199375872;
export const CONTINUITY_HISTORY = 2347565056;
export const FINAL_HISTORY = 2372235264;
export function approvedHistory(c) {
  if(c.authorization==='owned-native-20270102-no-sql' && c.kind==='directed' && c.purpose==='native_firefox_inventory_without_sql' && c.no_sql===true && c.coordination_version===5 && c.historical_floor===5932285952 && c.maximum_additional===100663296 && c.cumulative_maximum===6494322688 && c.task_budget_lease==='native-firefox')return 5932285952;
  if(timingProfile(c))return 5462523904;
  if(c.authorization==='f74bee37-integral10' && c.approval==='f74bee37' && c.kind==='integrated' && c.historical_floor===4504125440 && c.maximum_additional===461373440 && c.cumulative_maximum===5368709120 && c.coordination_version===11 && c.task_budget_lease==='integration-f74bee37')return 4504125440;
  if(c.authorization==='pairs-native-20270101-no-sql' && c.kind==='directed' && c.purpose==='native_firefox_inventory_without_sql' && c.no_sql===true && c.coordination_version===4 && c.historical_floor===4420239360 && c.maximum_additional===134217728 && c.cumulative_maximum===5368709120 && c.task_budget_lease==='native-firefox')return 4420239360;
  if(c.authorization==='pairs-directed-20270101-no-sql' && c.kind==='directed' && c.purpose==='reservation_coordination_without_sql' && c.id?.startsWith('unit-') && c.historical_floor===4407656448 && c.maximum_additional===33554432 && c.cumulative_maximum===5368709120)return 4407656448;
  if(c.authorization==='cadence-native-20270101-no-sql' && c.kind==='directed' && c.purpose==='native_firefox_inventory_without_sql' && c.no_sql===true && c.coordination_version===3 && c.historical_floor===4273438720 && c.maximum_additional===134217728 && c.cumulative_maximum===5368709120 && c.task_budget_lease==='native-firefox')return 4273438720;
  if(c.authorization==='cadence-directed-20270101-no-sql' && c.kind==='directed' && c.purpose==='reservation_coordination_without_sql' && c.id?.startsWith('unit-') && c.historical_floor===4260855808 && c.maximum_additional===33554432 && c.cumulative_maximum===5368709120)return 4260855808;
  if(c.authorization==='firefox-native-20270101-no-sql' && c.kind==='directed' && c.purpose==='native_firefox_inventory_without_sql' && c.no_sql===true && c.historical_floor===4135026688 && c.maximum_additional===125829120 && c.cumulative_maximum===4294967296 && c.task_budget_lease==='native-firefox')return 4135026688;
  if(c.authorization==='firefox-native-20261231-no-sql' && c.kind==='directed' && c.purpose==='native_firefox_inventory_without_sql' && c.no_sql===true && c.historical_floor===4051140608 && c.maximum_additional===83886080 && c.cumulative_maximum===4294967296 && c.task_budget_lease==='native-firefox')return 4051140608;
  // File-only regression scope; never accepted by attempt10Context/PHP/HTTP.
  if(c.authorization==='firefox-inventory-20261231-no-sql' && c.kind==='directed' && c.purpose==='reservation_coordination_without_sql' && c.id?.startsWith('unit-') && c.historical_floor===4023877632 && c.maximum_additional===33554432 && c.cumulative_maximum===4294967296)return 4023877632;
  if(c.authorization==='83547469-integral10'&&c.historical_floor===3604447232)return 3604447232;
  if(['f4ea93d6-','275db048-'].some(prefix=>c.authorization.startsWith(prefix))&&c.historical_floor===3179102208)return 3179102208;
  if(c.authorization==='e2a1f721-no-sql'&&c.kind==='directed'&&c.historical_floor===2788433920)return 2788433920;
  if(c.authorization==='5f5122d5-no-sql' && c.kind==='directed' && c.historical_floor===2788433920)return 2788433920;
  if(c.authorization==='2c8c6a75-integral10' && c.historical_floor===2546208768)return 2546208768;
  if (
    c.authorization === "bd11b12e-integral10" &&
    c.historical_floor === FINAL_HISTORY
  )
    return FINAL_HISTORY;
  if (
    c.authorization === "7b2e09e8-integral10" &&
    c.historical_floor === CONTINUITY_HISTORY
  )
    return CONTINUITY_HISTORY;
  if (
    c.authorization === "cb9db8bf-integral10" &&
    c.historical_floor === SAFE_HISTORY
  )
    return SAFE_HISTORY;
  throw Error("Approved storage history rejected");
}
export const SNAPSHOT_AGE_MS = 10000;
export const SAFE_RESERVE = 20971520;
const norm = (p) => resolve(p).toLowerCase();
const hash = (b) => createHash("sha256").update(b).digest("hex");
const inside = (parent, child) => {
  const r = relative(norm(parent), norm(child));
  return !r || (!r.startsWith("..") && !isAbsolute(r));
};

// Lossless laboratory evidence only. Full measured rows remain in memory and
// every renewal still calls fullInventory; this archive is never a measurement.
function compactScope(c) {
  if(!['firefox-native-20270101-no-sql','cadence-native-20270101-no-sql','pairs-native-20270101-no-sql','owned-native-20270102-no-sql'].includes(c.authorization)||c.kind!=='directed'||c.purpose!=='native_firefox_inventory_without_sql'||c.no_sql!==true)throw Error('Compact baseline laboratory scope rejected');
}
export function writeCompactBaseline(c,descriptorSha,group,snapshot) {
  compactScope(c);
  if(!/^[a-zA-Z0-9_-]{1,40}$/.test(group.name)||!snapshot.complete)throw Error('Compact baseline input rejected');
  const raw=Buffer.from(JSON.stringify(snapshot)),packed=gzipSync(raw);
  const name=`inventory-baseline-${group.name}.json`,archive=name+'.gz';
  const commitment={version:1,format:'gzip-json-v1',context_id:c.id,context_sha:c.sha,descriptor_sha:descriptorSha,group:group.name,scope_sha:hash(JSON.stringify({roots:group.roots,exclude:group.exclude??[]})),archive,raw_bytes:raw.length,compressed_bytes:packed.length,raw_sha:hash(raw),compressed_sha:hash(packed),rows:snapshot.rows.length,complete:true,at:snapshot.at,bytes:snapshot.bytes,scans:snapshot.scans};
  writeFileSync(resolve(c.run_root,archive),packed,{flag:'wx'});
  writeFileSync(resolve(c.run_root,name),JSON.stringify(authenticatedFrame(commitment,continuityKey(c))),{flag:'wx'});
  return commitment;
}
export function readCompactBaseline(c,descriptorSha,group) {
  compactScope(c);
  if(!/^[a-zA-Z0-9_-]{1,40}$/.test(group.name))throw Error('Compact baseline group rejected');
  const path=resolve(c.run_root,`inventory-baseline-${group.name}.json`);
  if(lstatSync(path).isSymbolicLink()||lstatSync(path).size>16384)throw Error('Compact evidence redirected or oversized');
  const m=decodeFrame(JSON.parse(readFileSync(path)),continuityKey(c)).value;
  if(m.version!==1||m.format!=='gzip-json-v1'||m.context_id!==c.id||m.context_sha!==c.sha||m.descriptor_sha!==descriptorSha||m.group!==group.name||m.scope_sha!==hash(JSON.stringify({roots:group.roots,exclude:group.exclude??[]}))||m.archive!==`inventory-baseline-${group.name}.json.gz`||!Number.isSafeInteger(m.raw_bytes)||m.raw_bytes<=0||m.raw_bytes>64*1024**2)throw Error('Compact evidence identity rejected');
  const archive=resolve(c.run_root,m.archive);
  if(lstatSync(archive).isSymbolicLink()||lstatSync(archive).size!==m.compressed_bytes)throw Error('Compact archive size or path rejected');
  const packed=readFileSync(archive);if(hash(packed)!==m.compressed_sha)throw Error('Compact archive digest rejected');
  const raw=gunzipSync(packed,{maxOutputLength:64*1024**2});
  if(raw.length!==m.raw_bytes||hash(raw)!==m.raw_sha)throw Error('Compact restored digest rejected');
  const snapshot=JSON.parse(raw);
  if(!snapshot.complete||snapshot.rows.length!==m.rows||snapshot.at!==m.at||snapshot.bytes!==m.bytes||snapshot.scans!==m.scans)throw Error('Compact restored facts rejected');
  return {snapshot,commitment:m};
}

export function safePointGroups(root) {
  root = resolve(root);
  return [
    { name: "git", roots: [resolve(root, ".git")] },
    {
      name: "repository",
      roots: [root],
      exclude: [
        ".git",
        ".runtime",
        ".codex",
        ".agents",
        ".aws",
        "frontend/node_modules",
        "backend/vendor",
      ].map((p) => resolve(root, p)),
    },
  ];
}

export function safePointDescriptor(root, c, extraRoots = []) {
  const sql = resolve(root, ".runtime/sql-eval6a2-11.4.14-3322");
  const shared = [sql, resolve(sql, "data"), resolve(sql, "runs")].flatMap(
    (p) =>
      readdirSync(p, { withFileTypes: true })
        .filter((e) => e.isFile())
        .map((e) => resolve(p, e.name)),
  );
  if (existsSync(resolve(sql, "tmp"))) shared.push(resolve(sql, "tmp"));
  return {
    version: 2,
    id: c.id,
    history: approvedHistory(c),
    reserve: SAFE_RESERVE,
    preparation_allowance: 2097152,
    baseline_groups: [
      ...safePointGroups(root),
      { name: "sql-shared", roots: shared },
    ],
    extra_roots: extraRoots,
    watched_parents: [
      ".runtime",
      ".runtime/local-server",
      ".runtime/sql-eval6a2-11.4.14-3322/data",
      ".runtime/sql-eval6a2-11.4.14-3322/runs",
    ].map((p) => ({
      path: resolve(root, p),
      entries: readdirSync(resolve(root, p)),
    })),
  };
}

// One complete inventory per safe point. The Git baseline is refreshed at
// most every five seconds; its ten-second admission lease is covered by the
// same explicit 20 MiB reserve. No filesystem event cache is used.
export class SafePointSupervisor {
  constructor(c, { root, checkContext, fail, descriptor, descriptorSha }) {
    this.c = c;
    this.root = resolve(root);
    this.checkContext = checkContext;
    this.fail = fail;
    this.descriptor = descriptor;
    this.descriptorSha = descriptorSha;
    this.previous = new Map();
    this.growth = 0;
    this.high = 0;
    this.last = null;
    this.pending = null;
    this.failure = null;
    this.closed = false;
    this.capacityOperation = null;
    this.processes = new Set();
    this.rootsSeen = new Set();
    this.telemetry = new SupervisorTelemetry(c.run_root, c.id, (e) =>
      this.stop(e),
    );
  }
  live() {
    if(this.closed)throw Object.assign(Error('Inventory supervisor closed'),{code:'INVENTORY_CLOSED'});
    this.telemetry.assertContinuity();
    this.checkContext();
    assertContinuityLease(this.c);
    if (this.failure) throw this.failure;
    if (existsSync(this.c.stop_file)) throw Error("Safe-point STOP");
    // Capacity reservations never renew or suspend temporal validity.
    if(this.last)requireFreshInventory(this.last,{
      maxAgeMs:SNAPSHOT_AGE_MS,reservation:SAFE_RESERVE,requiredBytes:SAFE_RESERVE,
    });
    const bytes = readFileSync(this.descriptor);
    if (hash(bytes) !== this.descriptorSha)
      throw Error("Inventory descriptor changed");
    const s = statfsSync(this.root),
      free = s.bavail * s.bsize;
    if (free < 8589934592)
      throw Object.assign(Error("Physical storage floor"), {
        code: "PHYSICAL_LIMIT",
      });
    for (const pid of this.processes) {
      try {
        process.kill(pid, 0);
      } catch {
        throw Object.assign(Error("Supervised process lost"), {
          code: "INVENTORY_COMMUNICATION",
        });
      }
    }
    return free;
  }
  async baseline() {
    this.baselineReady = false;
    const d = JSON.parse(readFileSync(this.descriptor));
    if (
      d.version !== 2 ||
      d.id !== this.c.id ||
      d.history !== approvedHistory(this.c) ||
      d.reserve !== SAFE_RESERVE
    )
      throw Error("Inventory descriptor mismatch");
    this.d = d;
    for (const group of d.baseline_groups) {
      const snap = await this.inventory(
        group.name,
        group.roots,
        group.exclude ?? [],
      );
      this.previous.set(group.name, snap);
      if(d.baseline_evidence){
        if(d.baseline_evidence!=='gzip-json-v1')throw Error('Unknown baseline evidence format');
        writeCompactBaseline(this.c,this.descriptorSha,group,snap);
        const verified=readCompactBaseline(this.c,this.descriptorSha,group);
        if(hash(JSON.stringify(verified.snapshot))!==hash(JSON.stringify(snap)))throw Error('Baseline archive roundtrip rejected');
      }else{
        writeFileSync(
          resolve(this.c.run_root, `inventory-baseline-${group.name}.json`),
          JSON.stringify(snap),
          { flag: "wx" },
        );
      }
    }
    const record = await this.refresh();
    this.baselineReady = true;
    return record;
  }
  start() {
    if(this.closed)throw Error('Closed inventory cannot restart');
    this.telemetry.start();
    this.fast = setInterval(() => {
      try {
        this.live();
      } catch (e) {
        this.stop(e);
      }
    }, 100);
    this.timer = setInterval(() => {
      if (this.baselineReady)
        this.refresh().catch((e) => this.stop(e));
    }, 500);
    return this;
  }
  close() {
    this.closed = true;
    this.capacityOperation?.controller.abort(this.failure??Object.assign(Error('Inventory drained'),{code:'INVENTORY_CLOSED'}));
    this.telemetry.close();
    clearInterval(this.fast);
    clearInterval(this.timer);
  }
  async drain() {
    const operation=this.capacityOperation;
    this.close();
    try{if (this.pending) await this.pending;}
    finally{if(operation)await operation.done;}
  }
  // Existing byte admission plus proactive refresh, not a temporal exemption.
  // run must drain its external work when the signal is aborted.
  async withCapacityReservation({name,bytes,admit},run) {
    this.live();
    if(!this.baselineReady||!this.fast||!this.timer)throw Error('Live periodic inventory required');
    if(this.capacityOperation)throw Error('Capacity operation already active');
    if(typeof name!=='string'||!name||!Number.isSafeInteger(bytes)||bytes<=0||bytes>this.c.maximum_additional||typeof admit!=='function'||typeof run!=='function')throw Error('Capacity reservation rejected');
    const before=await this.refresh(Date.now());
    this.live();
    if(this.capacityOperation)throw Error('Capacity operation already active');
    let finish,primary=null;
    const operation={name,bytes,beforeOwned:before.owned,controller:new AbortController(),done:new Promise(resolve=>{finish=resolve;})};
    this.capacityOperation=operation;
    try{
      await admit(before,bytes);
      this.live();
      const result=await run(operation.controller.signal);
      this.live();
      const after=await this.refresh(Date.now());
      this.live();
      if(after.owned-before.owned>bytes)throw Object.assign(Error('Capacity reservation exceeded'),{code:'OWNED_LIMIT'});
      return result;
    }catch(error){
      primary=this.failure??error;
      this.stop(primary);
      throw primary;
    }finally{
      try{if(this.pending)await this.pending;}
      catch(error){if(!primary){this.stop(error);throw error;}}
      finally{this.capacityOperation=null;finish();}
    }
  }
  async save() {
    const path = resolve(this.c.run_root, "inventory-resume.private.json");
    const state = () =>
      JSON.stringify({
        id: this.c.id,
        context_sha: this.c.sha,
        growth: this.growth,
        high: this.high,
        previous: [...this.previous],
        roots_seen: [...this.rootsSeen],
      });
    writeFileSync(path, state());
    await this.refresh(Date.now());
    writeFileSync(path, state());
    return hash(readFileSync(path));
  }
  async resume(expectedSha) {
    const bytes = readFileSync(
      resolve(this.c.run_root, "inventory-resume.private.json"),
    );
    if (hash(bytes) !== expectedSha) throw Error("Inventory resume changed");
    const s = JSON.parse(bytes);
    if (
      s.id !== this.c.id ||
      s.context_sha !== this.c.sha ||
      !Number.isSafeInteger(s.high) ||
      s.high < SAFE_RESERVE
    )
      throw Error("Inventory resume identity rejected");
    this.d = JSON.parse(readFileSync(this.descriptor));
    this.growth = s.growth;
    this.high = s.high;
    this.previous = new Map(s.previous);
    this.activeBindings=new Map((this.previous.get('owned')?.rows??[]).filter(r=>r.allocation_bound_bytes).map(r=>[r.path,r.identity]));
    this.rootsSeen = new Set(s.roots_seen);
    const record = await this.refresh(Date.now());
    this.baselineReady = true;
    return record;
  }
  stop(error) {
    if (!this.failure) {
      this.failure = error;
      this.capacityOperation?.controller.abort(error);
      this.fail(error);
    }
  }
  async refresh(after = 0) {
    while (this.pending) {
      const record = await this.pending;
      if (record.measurement_started_at >= after) return record;
    }
    this.pending = this.measure().finally(() => {
      this.pending = null;
    });
    return this.pending;
  }
  scanLive() {
    if (!this.scanGuardAt || performance.now() - this.scanGuardAt >= 25) {
      this.live();
      this.scanGuardAt = performance.now();
    }
  }
  async measure() {
    const measurementStarted = Date.now(),
      free = this.live(),
      d = this.d;
    const changes = [];
    const take = async (name, roots, exclude = [], historical = false) => {
      const old = this.previous.get(name);
      for (const root of roots) {
        for (
          let p = resolve(root);
          inside(this.root, p);
          p = resolve(p, "..")
        ) {
          if (lstatSync(p).isSymbolicLink())
            throw Error("Redirected inventory ancestor");
          if (norm(p) === norm(this.root)) break;
        }
      }
      const snap = await this.inventory(name, roots, exclude);
      if (old) {
        const delta = inventoryGrowth(old, snap);
        this.growth += delta.growth;
        changes.push({
          name,
          added: delta.added.length,
          modified: delta.modified.length,
          missing: delta.missing.length,
          deletion_credit: 0,
        });
      } else if (!historical)
        this.growth += (snap.observed_rows ?? snap.rows).reduce(
          (n, r) => n + r.bytes,
          0,
        );
      this.previous.set(name, snap);
      return snap;
    };
    // Unchanged source and Git still require complete renewed inventories.
    for (const group of d.baseline_groups) {
      const old = this.previous.get(group.name);
      if (!old || Date.now() - old.at >= 5000)
        await take(group.name, group.roots, group.exclude ?? [], true);
    }
    const resources = [this.c.run_root, ...d.extra_roots];
    const registry = resolve(this.c.run_root, "resources");
    if (existsSync(registry))
      for (const f of readdirSync(registry).filter((f) =>
        f.endsWith(".json"),
      )) {
        const r = JSON.parse(readFileSync(resolve(registry, f)));
        if (r.id !== this.c.id || typeof r.path !== "string")
          throw Error("Foreign registered resource");
        const rel = relative(this.root, resolve(r.path)).replaceAll("\\", "/");
        if (
          !/^\.runtime\/(?:local-server\/[a-f0-9-]{36}|b4-exchange-[a-f0-9]{16}|sql-eval6a2-11\.4\.14-3322\/(?:data\/nexora_test_[a-f0-9]{16}|runs\/nexora_test_[a-f0-9]{16}\.[a-z.]+))$/.test(
            rel,
          )
        )
          throw Error("Foreign inventory path");
        if (existsSync(r.path)) {
          resources.push(r.path);
          this.rootsSeen.add(norm(r.path));
        } else if (this.rootsSeen.has(norm(r.path)))
          throw Error("Registered resource disappeared");
      }
    for (const watch of d.watched_parents)
      for (const entry of readdirSync(watch.path)) {
        if (watch.entries.includes(entry)) continue;
        const p = resolve(watch.path, entry);
        if (!resources.some((r) => inside(r, p)))
          throw Object.assign(Error("Unknown inventory resource"), {
            code: "OWNED_UNKNOWN",
          });
      }
    await take("owned", resources);
    this.live();
    if(this.capacityOperation&&this.growth-this.capacityOperation.beforeOwned>this.capacityOperation.bytes)
      throw Object.assign(Error('Capacity reservation exceeded'),{code:'OWNED_LIMIT'});
    for (const group of d.baseline_groups)
      requireFreshInventory(this.previous.get(group.name), {
        maxAgeMs: SNAPSHOT_AGE_MS,
        reservation: SAFE_RESERVE,
        requiredBytes: SAFE_RESERVE,
      });
    this.high = Math.max(
      this.high,
      this.growth + SAFE_RESERVE + d.preparation_allowance,
    );
    if (
      this.high > this.c.maximum_additional ||
      this.c.historical_floor + this.high > this.c.cumulative_maximum
    )
      throw Object.assign(Error("Owned storage budget exceeded"), {
        code: "OWNED_LIMIT",
      });
    const jointBudget=['e2a1f721-no-sql','f4ea93d6-validation','f4ea93d6-integral10','275db048-validation','275db048-integral10','83547469-integral10','acceptance-86ca028-integral10','f74bee37-integral10','firefox-native-20261231-no-sql','firefox-native-20270101-no-sql','cadence-native-20270101-no-sql','pairs-native-20270101-no-sql','owned-native-20270102-no-sql'].includes(this.c.authorization)?new TaskBudget(this.c.task_budget_root,this.c.task_budget_sha256):null;
    const joint=jointBudget?.observe(this.c.task_budget_lease,this.high);
    let record = {
      id: this.c.id,
      context_sha: this.c.sha,
      policy_version: 2,
      measurement_complete: true,
      at: new Date().toISOString(),
      measurement_started_at: measurementStarted,
      inventory_at: Date.now(),
      sequence: (this.last?.sequence ?? 0) + 1,
      free: this.live(),
      owned: this.growth,
      reserve: SAFE_RESERVE,
      conservative_additional: this.high,
      cumulative_conservative: joint?joint.header.floor+joint.committed:this.c.historical_floor+this.high,
      ...(joint?{task_budget_header:this.c.task_budget_sha256,task_charged:joint.charged,task_committed:joint.committed,task_available:joint.header.cap-joint.committed}:{}),
      remaining:
        this.c.cumulative_maximum - this.c.historical_floor - this.high,
      global_variation_charged: false,
      global_free_decrease_observation: Math.max(0, this.c.anchor_free - free),
      changes,
    };
    if(joint)record=jointBudget.sealSnapshot(record,joint);
    persistStorageJournal(this.c.run_root, "attempt10-monitor", record, {
      id: this.c.id,
      latest: true,
      assertLive: () => this.live(),
      assertPhysical: () => this.live(),
    });
    this.last = { ...record, complete: true, at: record.inventory_at };
    return record;
  }
  async inventory(name, roots, exclude) {
    this.telemetry.begin(name, "full_inventory");
    try {
      const activeAllocations=[];
      if(name==='owned'&&this.d.continuity_phases){
        const native=['firefox-native-20261231-no-sql','firefox-native-20270101-no-sql','cadence-native-20270101-no-sql','pairs-native-20270101-no-sql','owned-native-20270102-no-sql'].includes(this.c.authorization)&&this.c.kind==='directed'&&this.c.no_sql===true&&JSON.stringify(this.d.continuity_phases)===JSON.stringify(['directed']);
        if(!native&&(!['f4ea93d6-','275db048-','83547469-','acceptance-86ca028-','f74bee37-'].some(prefix=>this.c.authorization.startsWith(prefix))||JSON.stringify(this.d.continuity_phases)!==JSON.stringify(['prepare','integral'])))throw Error('Journal phase scope invalid');
        const binding=decodeFrame(JSON.parse(readFileSync(resolve(this.c.run_root,'continuity-active.private.json'))),continuityKey(this.c)).value;
        if(binding.id!==this.c.id||binding.context_sha!==this.c.sha||!this.d.continuity_phases.includes(binding.phase))throw Error('Journal phase identity rejected');
        this.activeBindings??=new Map();for(const role of ['owner','worker']){const path=resolve(this.c.run_root,`continuity-${binding.phase}.${role}.json`);activeAllocations.push({path,bytes:4194304,identity:this.activeBindings.get(path)});}
      }
      if(name==='owned'&&this.d.continuity_journals){
        if(!['5f5122d5-no-sql','e2a1f721-no-sql'].includes(this.c.authorization)||this.c.kind!=='directed'||![6,7].includes(this.c.coordination_version)||!this.c.continuity_required||this.d.continuity_journals.length!==2)throw Error('Unapproved active journal scope');
        this.activeBindings??=new Map();
        const expected=['owner','worker'].map(role=>resolve(this.c.run_root,`continuity-prepare.${role}.json`));
        for(const path of this.d.continuity_journals){if(!expected.includes(path))throw Error('Foreign active journal');activeAllocations.push({path,bytes:4194304,identity:this.activeBindings.get(path)});}
        if(new Set(this.d.continuity_journals).size!==2)throw Error('Duplicate active journal');
      }
      const result = await fullInventory(roots, {
        assertLive: () => this.scanLive(),
        exclude,
        onOperation: (op, n) => this.telemetry.io(op, n),
        activeAllocations,
      });
      for(const r of result.rows)if(r.allocation_bound_bytes)this.activeBindings.set(r.path,r.identity);
      this.telemetry.end(null,result.scan_differences,result.scan_outcomes);
      return result;
    } catch (e) {
      this.telemetry.end(e,e.scan_differences,e.scan_outcomes);
      throw e;
    }
  }
}

// Shared by synchronous Node consumers (including the installer). The parent
// keeps measuring while those children run. Never fall back to policy1.
const jointReadAuthorizations = new Set(['e2a1f721-no-sql','f4ea93d6-validation','f4ea93d6-integral10','275db048-validation','275db048-integral10','83547469-integral10','acceptance-86ca028-integral10','f74bee37-integral10','firefox-native-20261231-no-sql','firefox-native-20270101-no-sql','cadence-native-20270101-no-sql','pairs-native-20270101-no-sql','owned-native-20270102-no-sql']);
export function readSafePointBudget(c, forecast = 0, {observer} = {}) {
  const live=()=>{
    if(c.stop_file&&existsSync(c.stop_file))throw Object.assign(Error('Storage context stopped'),{code:'STORAGE_CONTEXT_CLOSED'});
    if(c.file&&(lstatSync(c.file).isSymbolicLink()||hash(readFileSync(c.file))!==c.sha))throw Object.assign(Error('Storage context changed'),{code:'STORAGE_IDENTITY'});
    assertContinuityLease(c);
  };
  const validate=(b,joint)=>{
    const s=statfsSync(c.run_root),free=s.bavail*s.bsize;
    return validateSafePointBudget(c,b,forecast,free,joint);
  };
  if(jointReadAuthorizations.has(c.authorization))return new TaskBudget(c.task_budget_root,c.task_budget_sha256).admitCheckpoint(c,forecast,{live,validate:b=>validate(b,true),observer});
  live();
  if(lstatSync(resolve(c.run_root,'storage-latest.json')).isSymbolicLink())throw Error('Redirected storage checkpoint');
  return validate(JSON.parse(readFileSync(resolve(c.run_root,'storage-latest.json'))),false);
}
function validateSafePointBudget(c,b,forecast,free,joint) {
  if (
    c.storage_policy_version !== 2 ||
    ![
      "cb9db8bf-integral10",
      "7b2e09e8-integral10",
      "bd11b12e-integral10",
      "2c8c6a75-integral10",
      "5f5122d5-no-sql",
      "e2a1f721-no-sql",
      "f4ea93d6-validation",
      "f4ea93d6-integral10",
      "275db048-validation",
      "275db048-integral10",
      "83547469-integral10",
      "acceptance-86ca028-integral10",
      "f74bee37-integral10",
      "firefox-native-20261231-no-sql",
      "firefox-native-20270101-no-sql",
      "cadence-native-20270101-no-sql",
      "pairs-native-20270101-no-sql",
      "owned-native-20270102-no-sql",
    ].includes(c.authorization) ||
    c.historical_floor !== approvedHistory(c) ||
    b.id !== c.id ||
    b.context_sha !== c.sha ||
    b.policy_version !== 2 ||
    b.global_variation_charged !== false
  )
    throw Error("Safe-point policy identity rejected");
  requireFreshInventory(
    { complete: b.measurement_complete, at: b.inventory_at },
    {
      maxAgeMs: SNAPSHOT_AGE_MS,
      reservation: b.reserve,
      requiredBytes: SAFE_RESERVE,
    },
  );
  if (
    !Number.isSafeInteger(b.conservative_additional) ||
    !Number.isSafeInteger(b.owned) ||
    b.owned < 0 ||
    b.reserve !== SAFE_RESERVE ||
    b.owned + SAFE_RESERVE > b.conservative_additional ||
    (!joint&&b.cumulative_conservative !== c.historical_floor + b.conservative_additional) ||
    !Number.isSafeInteger(forecast) ||
    forecast < 0 ||
    b.conservative_additional + forecast > c.maximum_additional ||
    c.historical_floor + b.conservative_additional + forecast >
      c.cumulative_maximum ||
    free < 8589934592
  )
    throw Error("Safe-point budget rejected");
  return { ...b, free, forecast };
}
