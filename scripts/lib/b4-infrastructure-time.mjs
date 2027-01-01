// Infrastructure deadlines for the explicitly authorized B4 laboratory only.
// This module issues no identity, commercial rights or financial authority.
import { readFileSync, existsSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { resolve } from 'node:path';
const file = resolve(import.meta.dirname, 'b4-infrastructure-time.json');
export const infrastructurePolicyBytes = readFileSync(file);
export const infrastructurePolicySha = createHash('sha256').update(infrastructurePolicyBytes).digest('hex');
export const infrastructurePolicy = JSON.parse(infrastructurePolicyBytes);
export function timingProfile(c) {
  if (c.authorization !== infrastructurePolicy.profile.authorization) return false;
  if (Object.entries(infrastructurePolicy.profile).some(([k,v]) => c[k] !== v) ||
      c.infrastructure_time_sha256 !== infrastructurePolicySha ||
      !/^[a-f0-9]{64}$/.test(c.task_budget_sha256 ?? ''))
    throw Object.assign(Error('B4 infrastructure profile changed'), {code:'INFRA_TIME_PROFILE'});
  return true;
}
export function infrastructureLeaseMs(c, phase) {
  if (!['prepare','integral','directed'].includes(phase)) throw Error('Infrastructure phase rejected');
  return timingProfile(c) && phase !== 'directed'
    ? infrastructurePolicy[phase + '_ms'] : phase === 'integral' ? 1500000 : 900000;
}
export function remainingInfrastructureMs(c, cfg, now = process.hrtime.bigint()) {
  if (!timingProfile(c)) return null;
  if (cfg.time_policy_sha256 !== infrastructurePolicySha ||
      !/^[0-9]{1,20}$/.test(cfg.started_mono_ns ?? '') ||
      cfg.lease_ms !== infrastructureLeaseMs(c, cfg.phase)) throw Error('Infrastructure deadline binding changed');
  const elapsed = Number(now - BigInt(cfg.started_mono_ns)) / 1e6;
  if (elapsed < 0 || elapsed > cfg.lease_ms) throw Object.assign(Error('Infrastructure duration expired'), {code:'INFRA_TIME_EXPIRED'});
  return cfg.lease_ms - elapsed;
}
export function requireRemainingTime(remaining, required, label) {
  if (!Number.isFinite(remaining) || !Number.isSafeInteger(required) || required < 0 || remaining < required)
    throw Object.assign(Error('Insufficient infrastructure time: ' + label), {code:'INFRA_TIME_INSUFFICIENT'});
  return {label, remaining_ms:Math.floor(remaining), required_ms:required};
}
// Existing shared continuity key authenticates the optional child deadline.
export function childInfrastructureRemaining(c, decodeFrame, key, now = process.hrtime.bigint()) {
  const f = resolve(c.run_root, 'integral-child-time.private.json');
  if (!timingProfile(c) || !existsSync(f)) return null;
  const v = decodeFrame(JSON.parse(readFileSync(f)), key).value;
  if (v.id !== c.id || v.context_sha !== c.sha || v.duration_ms !== infrastructurePolicy.integral_child_ms ||
      !/^[0-9]{1,20}$/.test(v.started_mono_ns ?? '')) throw Error('Child infrastructure identity changed');
  const elapsed=Number(now-BigInt(v.started_mono_ns))/1e6;
  if(elapsed<0||elapsed>v.duration_ms)throw Object.assign(Error('Child infrastructure duration expired'),{code:'INFRA_TIME_EXPIRED'});
  return v.duration_ms-elapsed;
}
