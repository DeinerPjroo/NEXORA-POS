import {timingProfile} from './b4-infrastructure-time.mjs';
import { ownedStorageSample } from "./b4-owned-storage-policy.mjs";
import { readSafePointBudget } from "./b4-safe-point-supervisor.mjs";
import { assertContinuityLease } from "./b4-continuity-lease.mjs";
import { persistStorageJournal } from "./b4-storage-journal.mjs";
import {
  readFileSync,
  writeFileSync,
  existsSync,
  lstatSync,
  realpathSync,
  readdirSync,
  appendFileSync,
  statfsSync,
  mkdirSync,
  renameSync,
} from "node:fs";
import { resolve, dirname, relative } from "node:path";
import { createHash, randomUUID } from "node:crypto";
import {
  consistentAllocatedBytes,
  conservativeStorageSample,
  recordFirstStorageFault,
} from "./b4-storage-measurement.mjs";
const ROOT = resolve(import.meta.dirname, "../.."),
  BASE = resolve(ROOT, ".runtime/b4-final-20261226/supervision"),
  norm = (p) => resolve(p).toLowerCase();
export function attempt10Context(env = process.env) {
  const id = env.NEXORA_B4_SUPERVISION_ID;
  if (
    env.NEXORA_B4_ATTEMPT !== "10" ||
    env.NEXORA_B4_INTEGRATED !== "6-B4" ||
    env.NEXORA_B4_DIAGNOSTIC ||
    !/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/.test(
      id ?? "",
    )
  )
    throw Error("Invalid attempt10 identity");
  const file = resolve(BASE, `attempt10-${id}.json`);
  if (norm(env.NEXORA_B4_SUPERVISION_FILE ?? "") !== norm(file))
    throw Error("Invalid attempt10 path");
  for (let p = file; norm(p) !== norm(ROOT); p = dirname(p))
    if (lstatSync(p).isSymbolicLink()) throw Error("Redirected attempt10 path");
  const bytes = readFileSync(file),
    sha = createHash("sha256").update(bytes).digest("hex"),
    c = JSON.parse(bytes);
  if (
    norm(realpathSync(file)) !== norm(file) ||
    sha !== env.NEXORA_B4_SUPERVISION_SHA256 ||
    c.version !== 1 ||
    c.id !== id ||
    c.attempt !== 10 ||
    !["integrated", "directed"].includes(c.kind) ||
    !(
      (timingProfile(c) && c.storage_policy_version===2 && c.owned_inventory_complete===true && c.continuity_required===true && /^[a-f0-9]{64}$/.test(c.continuity_key_sha256??'') && /^[a-f0-9]{64}$/.test(c.inventory_descriptor_sha256??'')) ||
      (c.authorization === "713aba44-integral10" &&
        c.historical_floor === 1935421440) ||
      (c.authorization === "94845ae7-integral10" &&
        c.historical_floor === 1979215872 &&
        c.coordination_version === 1) ||
      (c.authorization === "0878cfbd-integral10" &&
        c.historical_floor === 2051854336 &&
        c.coordination_version === 2) ||
      (c.authorization === "fa3ebd0b-integral10" &&
        c.historical_floor === 2123702272 &&
        c.coordination_version === 3) ||
      (c.authorization === "cb9db8bf-integral10" &&
        c.historical_floor === 2199375872 &&
        c.coordination_version === 3 &&
        c.storage_policy_version === 2 &&
        c.owned_inventory_complete === true &&
        /^[a-f0-9]{64}$/.test(c.inventory_descriptor_sha256 ?? "")) ||
      (c.authorization === "7b2e09e8-integral10" &&
        c.historical_floor === 2347565056 &&
        c.coordination_version === 4 &&
        c.storage_policy_version === 2 &&
        c.owned_inventory_complete === true &&
        c.continuity_required === true &&
        /^[a-f0-9]{64}$/.test(c.continuity_key_sha256 ?? "") &&
        /^[a-f0-9]{64}$/.test(c.inventory_descriptor_sha256 ?? "")) ||
      (c.authorization === "bd11b12e-integral10" &&
        c.historical_floor === 2372235264 &&
        c.coordination_version === 4 &&
        c.storage_policy_version === 2 &&
        c.owned_inventory_complete === true &&
        c.continuity_required === true &&
        /^[a-f0-9]{64}$/.test(c.continuity_key_sha256 ?? "") &&
        /^[a-f0-9]{64}$/.test(c.inventory_descriptor_sha256 ?? "")) ||
      (c.authorization==='2c8c6a75-integral10' && c.historical_floor===2546208768 && c.coordination_version===5 && c.storage_policy_version===2 && c.owned_inventory_complete===true && c.continuity_required===true && /^[a-f0-9]{64}$/.test(c.continuity_key_sha256??'') && /^[a-f0-9]{64}$/.test(c.inventory_descriptor_sha256??'')) ||
      (c.authorization==='5f5122d5-no-sql' && c.kind==='directed' && c.purpose==='preparation_validation_without_sql' && c.historical_floor===2788433920 && c.coordination_version===6 && c.storage_policy_version===2 && c.owned_inventory_complete===true && c.continuity_required===true && /^[a-f0-9]{64}$/.test(c.continuity_key_sha256??'') && /^[a-f0-9]{64}$/.test(c.inventory_descriptor_sha256??'')) ||
      (c.authorization==='e2a1f721-no-sql' && c.kind==='directed' && c.purpose==='preparation_validation_without_sql' && c.historical_floor===2788433920 && c.maximum_additional===218103808 && c.coordination_version===7 && c.storage_policy_version===2 && c.continuity_required===true && c.owned_inventory_complete===true && /^[a-f0-9]{64}$/.test(c.continuity_key_sha256??'') && /^[a-f0-9]{64}$/.test(c.inventory_descriptor_sha256??'') && /^[a-f0-9]{64}$/.test(c.task_budget_sha256??'') && c.task_budget_lease==='complete-package') ||
      (c.authorization==='f74bee37-integral10' && c.approval==='f74bee37' && c.historical_floor===4504125440 && c.coordination_version===11 && c.kind==='integrated' && c.storage_policy_version===2 && c.owned_inventory_complete===true && c.continuity_required===true && c.task_budget_lease==='integration-f74bee37' && /^[a-f0-9]{64}$/.test(c.task_budget_sha256??'') && /^[a-f0-9]{64}$/.test(c.continuity_key_sha256??'') && /^[a-f0-9]{64}$/.test(c.inventory_descriptor_sha256??'')) ||
      (c.authorization==='83547469-integral10' && c.approval==='83547469' && c.historical_floor===3604447232 && c.coordination_version===10 && c.kind==='integrated' && c.storage_policy_version===2 && c.owned_inventory_complete===true && c.continuity_required===true && c.task_budget_lease==='integration-83547469' && /^[a-f0-9]{64}$/.test(c.task_budget_sha256??'') && /^[a-f0-9]{64}$/.test(c.continuity_key_sha256??'') && /^[a-f0-9]{64}$/.test(c.inventory_descriptor_sha256??'')) ||
      (['f4ea93d6-validation','f4ea93d6-integral10','275db048-validation','275db048-integral10'].includes(c.authorization) && c.historical_floor===3179102208 && c.coordination_version===9 && c.storage_policy_version===2 && c.owned_inventory_complete===true && c.continuity_required===true && c.kind===(c.authorization.endsWith('-validation')?'directed':'integrated') && (c.authorization.startsWith('275db048-')?(c.approval==='275db048'&&c.task_budget_lease===(c.kind==='directed'?'native-validation-final':'integration-final')):(c.kind==='directed'?['native-validation','native-validation-2'].includes(c.task_budget_lease):c.task_budget_lease==='integration')) && /^[a-f0-9]{64}$/.test(c.task_budget_sha256??'') && /^[a-f0-9]{64}$/.test(c.continuity_key_sha256??'') && /^[a-f0-9]{64}$/.test(c.inventory_descriptor_sha256??''))
    ) ||
    c.maximum_additional !==
      (c.authorization==='acceptance-d203cdd-integral10'?461373440:c.authorization==='f74bee37-integral10'?461373440:c.authorization==='83547469-integral10'?419430400:c.authorization==='275db048-integral10'?262144000:['f4ea93d6-validation','275db048-validation'].includes(c.authorization)?50331648:c.authorization==='f4ea93d6-integral10'?293601280:c.authorization==='e2a1f721-no-sql'?218103808:c.authorization==='5f5122d5-no-sql'?134217728:c.authorization==='2c8c6a75-integral10'?335544320:c.authorization === "bd11b12e-integral10" ? 272629760 : 209715200) ||
    c.cumulative_maximum !== (c.authorization==='acceptance-d203cdd-integral10'?6494322688:c.authorization==='f74bee37-integral10'?5368709120:c.authorization==='83547469-integral10'?4026531840:['f4ea93d6-','275db048-'].some(prefix=>c.authorization.startsWith(prefix))?3758096384:['e2a1f721-no-sql','5f5122d5-no-sql','2c8c6a75-integral10'].includes(c.authorization)?3221225472:2684354560) ||
    c.stop_file !== resolve(BASE, `attempt10-${id}.stop.json`) ||
    norm(c.run_root) !== norm(resolve(ROOT, `.runtime/b4-attempt10-${id}`))
  )
    throw Error("Changed attempt10 manifest");
  if (
    c.storage_policy_version === 2 &&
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
      "acceptance-d203cdd-integral10",
      "f74bee37-integral10",
    ].includes(c.authorization)
  )
    throw Error("Owned policy2 real context blocked: Git coverage pending");
  if (
    c.storage_policy_version === 2 &&
    createHash("sha256")
      .update(readFileSync(resolve(c.run_root, "inventory-descriptor.json")))
      .digest("hex") !== c.inventory_descriptor_sha256
  )
    throw Error("Safe-point inventory descriptor changed");
  return { ...c, file, sha };
}
export function attempt10Check(env = process.env) {
  const c = attempt10Context(env);
  if (existsSync(c.stop_file)) throw Error("Attempt10 stopped");
  assertContinuityLease(c);
  return c;
}
export function attempt10Running(role, env = process.env) {
  const c = attempt10Check(env);
  appendFileSync(
    resolve(c.run_root, "supervision.jsonl"),
    JSON.stringify({
      at: new Date().toISOString(),
      id: c.id,
      attempt: 10,
      role,
      pid: process.pid,
      language: "node",
    }) + "\n",
  );
  return c;
}
export function registerAttempt10Resource(path, env = process.env) {
  const c = attempt10Running("resource-register", env),
    p = resolve(path),
    rel = relative(ROOT, p).replaceAll("\\", "/");
  if (
    !/^\.runtime\/(?:local-server\/[a-f0-9-]{36}|b4-exchange-[a-f0-9]{16}|sql-eval6a2-11\.4\.14-3322\/(?:data\/nexora_test_[a-f0-9]{16}|runs\/nexora_test_[a-f0-9]{16}\.[a-z.]+))$/.test(
      rel,
    )
  )
    throw Error("Unregistered attempt10 resource class");
  const dir = resolve(c.run_root, "resources");
  mkdirSync(dir, { recursive: true });
  const f = resolve(
    dir,
    createHash("sha256").update(p).digest("hex") + ".json",
  );
  if (!existsSync(f)) {
    const tmp = f + "." + randomUUID() + ".pending";
    writeFileSync(tmp, JSON.stringify({ id: c.id, path: p }));
    renameSync(tmp, f);
  }
  return p;
}
const peaks = new Map();
export function attempt10Budget(stage, forecast = 0, env = process.env) {
  const c = attempt10Running("budget:" + stage, env);
  if (c.storage_policy_version === 2) return readSafePointBudget(c, forecast);
  const fs = statfsSync(ROOT),
    free = fs.bavail * fs.bsize;
  const peakDir = resolve(c.run_root, "budget-peaks");
  mkdirSync(peakDir, { recursive: true });
  let previous = peaks.get(c.id) ?? 0;
  for (const e of readdirSync(peakDir)) {
    if (!e.endsWith(".json")) continue;
    const j = JSON.parse(readFileSync(resolve(peakDir, e)));
    if (j.id !== c.id || !Number.isSafeInteger(j.additional))
      throw Error("Invalid attempt10 peak");
    previous = Math.max(previous, j.additional);
  }
  const samples = [];
  const size = (p) => {
    const s = consistentAllocatedBytes(p);
    samples.push(s);
    return s.bytes;
  };
  let owned = size(c.run_root);
  const registry = resolve(c.run_root, "resources");
  if (existsSync(registry))
    for (const entry of readdirSync(registry).filter((f) =>
      f.endsWith(".json"),
    )) {
      const r = JSON.parse(readFileSync(resolve(registry, entry)));
      if (r.id !== c.id || typeof r.path !== "string")
        throw Error("Foreign resource");
      const rel = relative(ROOT, resolve(r.path)).replaceAll("\\", "/");
      if (
        !/^\.runtime\/(?:local-server\/[a-f0-9-]{36}|b4-exchange-[a-f0-9]{16}|sql-eval6a2-11\.4\.14-3322\/(?:data\/nexora_test_[a-f0-9]{16}|runs\/nexora_test_[a-f0-9]{16}\.[a-z.]+))$/.test(
          rel,
        )
      )
        throw Error("Foreign resource path");
      if (existsSync(r.path)) owned += size(r.path);
    }
  if (c.storage_policy_version === 2 && !c.owned_inventory_complete)
    throw Error("Owned inventory coverage not authorized");
  const b =
    c.storage_policy_version === 2
      ? ownedStorageSample({
          free,
          anchorFree: c.anchor_free,
          owned,
          previousAdditional: previous,
          reserve: 20971520,
          forecast,
          history: c.historical_floor,
          cap: c.maximum_additional,
          globalCap: c.cumulative_maximum,
          complete: samples.every((s) => s.complete),
          identity: c.id,
          expectedIdentity: c.id,
        })
      : conservativeStorageSample({
          free,
          anchorFree: c.anchor_free,
          owned,
          previousAdditional: previous,
          reserve: 20971520,
          maximum: c.maximum_additional - forecast,
          floor: c.historical_floor,
          cumulativeMaximum: c.cumulative_maximum - forecast,
        });
  peaks.set(c.id, b.conservative_additional);
  const first = samples.find((s) => s.first_error)?.first_error ?? null;
  if (first) {
    try {
      writeFileSync(
        resolve(c.run_root, "first-measurement-exception.json"),
        JSON.stringify(first),
        { flag: "wx" },
      );
    } catch (error) {
      if (error.code !== "EEXIST") throw error;
    }
  }
  const record = {
    at: new Date().toISOString(),
    id: c.id,
    stage,
    ...b,
    forecast,
    first_measurement_error: first,
    measurement_scans: samples.reduce((n, s) => n + s.scans, 0),
    measurement_complete: samples.every((s) => s.complete === true),
  };
  persistStorageJournal(c.run_root, stage, record, {
    id: c.id,
    latest: stage === "attempt10-monitor" || stage === "attempt10-initial",
    assertLive: () => {
      attempt10Context(env);
      if (existsSync(c.stop_file)) throw Error("Attempt10 stopped");
    },
    assertPhysical: () => {
      const s = statfsSync(ROOT),
        available = s.bavail * s.bsize;
      if (
        available < 8589934592 ||
        Math.max(record.conservative_additional, c.anchor_free - available) >
          c.maximum_additional ||
        c.historical_floor +
          Math.max(record.conservative_additional, c.anchor_free - available) >
          c.cumulative_maximum
      )
        throw Error("Login diagnostic storage rejected");
    },
  });
  return record;
}
export function attempt10StorageFailure(error, c, last) {
  return recordFirstStorageFault(
    resolve(c.run_root, "storage-failure.json"),
    error,
    last,
  );
}
