import {
  readFileSync,
  writeFileSync,
  existsSync,
  statfsSync,
  appendFileSync,
} from "node:fs";
import { resolve } from "node:path";
import { createHash } from "node:crypto";
import { execFileSync, spawn } from "node:child_process";
import { SafePointSupervisor } from "./lib/b4-safe-point-supervisor.mjs";
import { ContinuityLease, admitInfrastructureTime } from "./lib/b4-continuity-lease.mjs";
import {
  attempt10Context,
  attempt10Budget,
  attempt10StorageFailure,
} from "./lib/b4-attempt10.mjs";
import {
  requestSupervisedStop,
  supervisionEnvironment,
} from "./lib/b4-supervision.mjs";

export async function runAttempt10({final=false,fresh=false,current=false,temporal=false}={}) {
  const root = resolve(import.meta.dirname, ".."),
    base = resolve(root, ".runtime/b4-final-20261226"),
    ready = JSON.parse(
      readFileSync(resolve(base, temporal?"attempt10-prepared-acceptance-d203cdd.json":current?"attempt10-prepared-f74bee37.json":fresh?"attempt10-prepared-83547469.json":final?"attempt10-prepared-acl-final.json":"attempt10-prepared-2c8.json"), "utf8"),
    );
  Object.assign(process.env, ready.env, {
    APP_ENV: "testing",
    NEXORA_B4_DIAGNOSTIC: "",
  });
  const c = attempt10Context();
  if (
    !ready.ready ||
    ready.execution_kind !== "real" ||
    ready.checkpoints_verified !== 256 ||
    ready.id !== c.id ||
    ready.attempt !== 10 ||
    ready.prepared_fixture_count !== 2 ||
    !ready.package_ready ||
    !ready.firefox_ca_verified ||
    !ready.filters_reused
  )
    throw Error("Attempt10 prerequisite gate rejected");
  for (const [p, sha] of Object.entries(ready.source_sha256))
    if (
      createHash("sha256")
        .update(readFileSync(resolve(root, p)))
        .digest("hex") !== sha
    )
      throw Error("Attempt10 prerequisite source changed");
  const once = resolve(base, "attempt10-execution.private.json");
  if (existsSync(once))
    throw Error("Tenth integral attempt already consumed; no eleventh attempt");
  const fs = statfsSync(root);
  if (fs.bavail * fs.bsize < 9663676416)
    throw Error("Attempt10 initial9GiB required");
  const env = {
    ...process.env,
    ...supervisionEnvironment(),
    NEXORA_B4_HTTP: "6-B4",
    NEXORA_KEEP_TEST_RUN: "1",
    NEXORA_B4_REUSE_APPROVED_FILTERS: "1",
  };
  let inventoryFailure = null;
  const inventory = new SafePointSupervisor(c, {
    root,
    descriptor: resolve(c.run_root, "inventory-descriptor.json"),
    descriptorSha: c.inventory_descriptor_sha256,
    checkContext: () => attempt10Context(),
    fail: (e) => {
      inventoryFailure ??= e;
      requestSupervisedStop("inventory_guard");
    },
  });
  const continuity = new ContinuityLease(c, "integral", {
    requireAC: true,
    fail: (e) => {
      inventoryFailure ??= e;
      requestSupervisedStop("supervisor_continuity");
    },
  });
  const readOnly = async (args) => {
    if(temporal&&!args.includes('revoke'))admitInfrastructureTime(c,170000,'integral-read-only');
    const p = spawn("C:/xampp/php/php.exe", args, {
      cwd: root,
      env,
      windowsHide: true,
      stdio: ["ignore", "pipe", "pipe"],
    });
    const bytes = [];
    p.stdout.on("data", (b) => bytes.push(b));
    p.stderr.on("data", (b) => bytes.push(b));
    const deadline = setTimeout(() => p.kill(), 20000);
    try {
      const code = await new Promise((yes, no) => {
        p.once("error", no);
        p.once("close", yes);
      });
      if (code !== 0) throw Error("Integral read-only prerequisite failed");
    } finally {
      clearTimeout(deadline);
    }
  };
  try {
    await continuity.start();
    inventory.start();
    await inventory.resume(ready.inventory_resume_sha256);
    if(temporal)admitInfrastructureTime(c,1690000,'integral-admission-child-and-drain');
    // These are read-only verification steps, not another migration or test run.
    await readOnly(["scripts/evaluation-database.php", "status"]);
    await readOnly(["scripts/b4-attempt10-prepare.php", "verify"]);
    let last = attempt10Budget("attempt10-monitor", 40 * 1024 ** 2); // remaining UI/log growth, not a new package
    writeFileSync(
      once,
      JSON.stringify({ id: c.id, attempt: 10, at: new Date().toISOString() }),
      { flag: "wx" },
    );
    const output = resolve(c.run_root, "integrated-attempt10.private.log");
    if(temporal)admitInfrastructureTime(c,1650000,'integral-start-child');
    const child = spawn(
      "C:/xampp/php/php.exe",
      [
        "-d",
        "extension=sodium",
        "scripts/evaluate-sql.php",
        "--filter=LocalCommercialRuntimeTest",
        "--local-financial",
      ],
      { cwd: root, env, windowsHide: true, stdio: ["ignore", "pipe", "pipe"] },
    );
    for (const stream of [child.stdout, child.stderr])
      stream.on("data", (b) => appendFileSync(output, b));
    let reason = null;
    const timer = setInterval(() => {
      try {
        last = attempt10Budget("attempt10-monitor");
      } catch (e) {
        reason ??= "storage_guard";
        attempt10StorageFailure(e, c, last);
        requestSupervisedStop(reason);
      }
    }, 500);
    let code;
    try {
      code = await new Promise((yes, no) => {
        child.once("error", no);
        child.once("close", yes);
      });
    } finally {
      clearInterval(timer);
    }
    // Always revoke both owned accounts, even if one child failed before starting.
    try {
      await readOnly(["scripts/b4-attempt10-prepare.php", "revoke"]);
    } catch {
      reason ??= "account_revocation_unconfirmed";
    }
    if (!reason && !existsSync(c.stop_file))
      last = attempt10Budget("attempt10-monitor");
    if (inventoryFailure)
      reason ??= inventoryFailure.code ?? "supervisor_guard";
    await inventory.drain();
    const result = {
      id: c.id,
      attempt: 10,
      code,
      reason,
      state: code === 0 && !reason ? "segment_passed" : "failed",
      budget: last,
      finished: new Date().toISOString(),
    };
    writeFileSync(
      resolve(c.run_root, "outcome.json"),
      JSON.stringify(result, null, 2),
    );
    if (!existsSync(c.stop_file))
      requestSupervisedStop(
        code === 0 && !reason ? "integral_complete" : "integral_failed",
      );
    console.log(JSON.stringify(result));
    process.exitCode = code === 0 && !reason ? 0 : 1;
  } finally {
    try {
      await inventory.drain();
    } finally {
      await continuity.close();
    }
  }
}
