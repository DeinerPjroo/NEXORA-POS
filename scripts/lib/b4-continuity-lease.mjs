import {
  readFileSync,
  writeFileSync,
  appendFileSync,
  existsSync,
  mkdirSync,
  openSync,
  closeSync,
  fstatSync,
  readSync,
} from "node:fs";
import { resolve } from "node:path";
import { randomBytes, createHash } from "node:crypto";
import { spawn } from "node:child_process";
import {timingProfile, infrastructurePolicySha, infrastructureLeaseMs, remainingInfrastructureMs, requireRemainingTime, childInfrastructureRemaining} from './b4-infrastructure-time.mjs';
import {
  authenticatedFrame,
  decodeFrame,
  atomicJson,
} from "./b4-ddl-coordinator.mjs";
const ns = () => process.hrtime.bigint();
const hash = (b) => createHash("sha256").update(b).digest("hex");
export function continuityKey(c) {
  const key = readFileSync(
    resolve(c.run_root, "continuity-key.private"),
    "utf8",
  );
  if (hash(key) !== c.continuity_key_sha256)
    throw Error("Continuity key changed");
  return key;
}
export function createContinuityKey(root) {
  const key = randomBytes(32).toString("hex");
  writeFileSync(resolve(root, "continuity-key.private"), key, { flag: "wx" });
  return hash(key);
}
export function readContinuityFrame(file, key) {
  const fd = openSync(file, "r");
  let text;
  try {
    const size = fstatSync(fd).size;
    if (size > 4194304) throw Error("Continuity frame log bound");
    const length = Math.min(size, 16384),
      bytes = Buffer.alloc(length);
    const got = readSync(fd, bytes, 0, length, size - length);
    text = bytes.subarray(0, got).toString("utf8");
  } finally {
    closeSync(fd);
  }
  const end = text.lastIndexOf("\n");
  if (end < 0) throw Error("Complete continuity frame required");
  const complete = text.slice(0, end).trimEnd(),
    start = complete.lastIndexOf("\n");
  if (complete.length - start > 8192) throw Error("Continuity frame length");
  return decodeFrame(JSON.parse(complete.slice(start + 1)), key).value;
}
export function assertContinuityLease(c) {
  if (!c.continuity_required) return;
  try {
    if (existsSync(c.stop_file)) throw Error("closed");
    const key = continuityKey(c),
      binding = decodeFrame(
        JSON.parse(
          readFileSync(resolve(c.run_root, "continuity-active.private.json")),
        ),
        key,
      ).value;
    if (
      binding.id !== c.id ||
      binding.context_sha !== c.sha ||
      !["prepare", "integral", "directed"].includes(binding.phase)
    )
      throw Error("identity");
    const file = resolve(
        c.run_root,
        `continuity-${binding.phase}.config.private.json`,
      ),
      cfgBytes = readFileSync(file),
      cfg = JSON.parse(cfgBytes);
    if (
      hash(cfgBytes) !== binding.config_sha ||
      cfg.context_sha !== c.sha ||
      cfg.owner_pid !== binding.owner_pid ||
      cfg.lease_ms !== infrastructureLeaseMs(c, binding.phase) ||
      cfg.heartbeat_ms !== 5000
    )
      throw Error("configuration");
    const b = readContinuityFrame(cfg.worker_file, key);
    const age = Number(ns() - BigInt(b.mono_ns)) / 1e6;
    if (
      b.id !== c.id ||
      b.context_sha !== c.sha ||
      b.pid !== binding.worker_pid ||
      b.owner_pid !== binding.owner_pid ||
      b.phase !== binding.phase ||
      b.state !== "open" ||
      age < 0 ||
      age > 5000 ||
      !b.power_request
    )
      throw Error("heartbeat");
    process.kill(b.pid, 0);
    const remaining=remainingInfrastructureMs(c,cfg);
    return remaining===null?b:{...b,infrastructure_remaining_ms:remaining};
  } catch (e) {
    if (['INFRA_TIME_EXPIRED','INFRA_TIME_PROFILE'].includes(e.code)) throw e;
    throw Object.assign(Error("Continuity lease rejected"), {
      code: "SUPERVISOR_COMMUNICATION",
      cause: e,
    });
  }
}
export function admitInfrastructureTime(c, requiredMs, label) {
  if(!timingProfile(c))return null;
  const b=assertContinuityLease(c),child=childInfrastructureRemaining(c,decodeFrame,continuityKey(c));
  return requireRemainingTime(child===null?b.infrastructure_remaining_ms:Math.min(child,b.infrastructure_remaining_ms),requiredMs,label);
}
export class ContinuityLease {
  constructor(c, phase, { fail = () => {}, requireAC = false } = {}) {
    this.c = c;
    this.phase = phase;
    this.fail = fail;
    this.requireAC = requireAC;
    this.seq = 0;
    this.finishing = false;
  }
  pulse(action = "heartbeat") {
    appendFileSync(
      this.cfg.owner_file,
      JSON.stringify(
        authenticatedFrame(
          {
            id: this.c.id,
            context_sha: this.c.sha,
            pid: process.pid,
            seq: ++this.seq,
            mono_ns: ns().toString(),
            action,
          },
          this.key,
        ),
      ) + "\n",
    );
    this.lastPulse = performance.now();
  }
  async start() {
    try {
      if (existsSync(this.c.stop_file))
        throw Error("Continuity context closed");
      this.key = continuityKey(this.c);
      const temp = resolve(this.c.run_root, "native-tmp");
      mkdirSync(temp, { recursive: true });
      this.cfg = {
        id: this.c.id,
        context_file: this.c.file,
        context_sha: this.c.sha,
        owner_pid: process.pid,
        phase: this.phase,
        // Only the newly authorized profile has a longer infrastructure lease.
        // The evaluator stays1500s and financial authority stays900s.
        lease_ms: infrastructureLeaseMs(this.c, this.phase),
        ...(timingProfile(this.c)?{time_policy_sha256:infrastructurePolicySha,started_mono_ns:ns().toString()}:{}),
        heartbeat_ms: 5000,
        require_ac: this.requireAC,
        launch_file: resolve(
          this.c.run_root,
          `continuity-${this.phase}.launch.json`,
        ),
        owner_file: resolve(
          this.c.run_root,
          `continuity-${this.phase}.owner.json`,
        ),
        worker_file: resolve(
          this.c.run_root,
          `continuity-${this.phase}.worker.json`,
        ),
      };
      const file = resolve(
          this.c.run_root,
          `continuity-${this.phase}.config.private.json`,
        ),
        bytes = JSON.stringify(this.cfg);
      writeFileSync(file, bytes, { flag: "wx" });
      this.pulse();
      this.launcher = spawn(
        "C:/Windows/System32/WindowsPowerShell/v1.0/powershell.exe",
        [
          "-NoProfile",
          "-File",
          resolve("scripts/b4-continuity-launch.ps1"),
          "-Configuration",
          file,
          "-ConfigurationSha",
          hash(bytes),
        ],
        {
          windowsHide: true,
          stdio: ["ignore", "pipe", "pipe"],
          env: { ...process.env, TMP: temp, TEMP: temp },
        },
      );
      this.launcher.stdout.resume();
      this.launcher.stderr.resume();
      this.launcher.on("error", (e) => {
        this.launchError = e;
      });
      const launchUntil = performance.now() + 5000;
      while (!existsSync(this.cfg.launch_file)) {
        if (
          this.launchError ||
          this.launcher.exitCode !== null ||
          performance.now() > launchUntil
        )
          throw Error("Continuity independent launch failed");
        this.pulse();
        await new Promise((r) => setTimeout(r, 100));
      }
      const receipt = JSON.parse(readFileSync(this.cfg.launch_file));
      if (!Number.isSafeInteger(receipt.pid) || receipt.pid < 1)
        throw Error("Continuity PID missing");
      this.child = {
        pid: receipt.pid,
        get exitCode() {
          try {
            process.kill(receipt.pid, 0);
            return null;
          } catch {
            return 0;
          }
        },
      };
      atomicJson(
        resolve(this.c.run_root, "continuity-active.private.json"),
        authenticatedFrame(
          {
            id: this.c.id,
            context_sha: this.c.sha,
            phase: this.phase,
            owner_pid: process.pid,
            worker_pid: this.child.pid,
            config_sha: hash(bytes),
          },
          this.key,
        ),
      );
      this.timer = setInterval(() => {
        try {
          if (performance.now() - this.lastPulse >= 500) this.pulse();
          if (this.ready) assertContinuityLease(this.c);
        } catch (e) {
          this.fail(e);
        }
      }, 100);
      const until = performance.now() + 5000;
      while (!existsSync(this.cfg.worker_file)) {
        if (this.child.exitCode !== null || performance.now() > until)
          throw Error(
            "Continuity worker startup failed: " +
              JSON.stringify(this.exitInfo ?? { timeout: true }),
          );
        await new Promise((r) => setTimeout(r, 25));
      }
      this.ready = true;
      assertContinuityLease(this.c);
      return this;
    } catch (error) {
      clearInterval(this.timer);
      this.finishing = true;
      if (!existsSync(this.c.stop_file))
        writeFileSync(
          this.c.stop_file,
          JSON.stringify({
            id: this.c.id,
            attempt: 10,
            reason: error.code ?? "SUPERVISOR_COMMUNICATION",
          }),
          { flag: "wx" },
        );
      try {
        await this.close();
      } catch {}
      if (this.launcher?.exitCode === null) this.launcher.kill();
      throw error;
    }
  }
  async close() {
    this.finishing = true;
    clearInterval(this.timer);
    if (!this.child) return;
    if (this.child.exitCode === null) {
      this.pulse("finish");
      const until = performance.now() + 5000;
      while (this.child.exitCode === null && performance.now() < until)
        await new Promise((r) => setTimeout(r, 25));
      if (this.child.exitCode === null) {
        throw Error("Continuity drain failed");
      }
    }
    const b = readContinuityFrame(this.cfg.worker_file, this.key);
    if (!b.released || b.power_request)
      throw Error("Power request release unconfirmed");
    if (this.launcher) {
      const until = performance.now() + 5000;
      while (this.launcher.exitCode === null && performance.now() < until)
        await new Promise((r) => setTimeout(r, 25));
      if (this.launcher.exitCode === null)
        throw Error("Continuity launcher drain failed");
    }
    return b;
  }
}
