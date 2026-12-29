import {
  readFileSync,
  realpathSync,
  lstatSync,
  existsSync,
  appendFileSync,
  statfsSync,
} from "node:fs";
import { resolve, dirname } from "node:path";
import { createHash } from "node:crypto";
import {
  consistentAllocatedBytes,
  conservativeStorageSample,
} from "./b4-storage-measurement.mjs";

const root = resolve(import.meta.dirname, "../..");
const base = resolve(root, ".runtime/b4-final-20261226/supervision");
const norm = (p) => resolve(p).toLowerCase();
const previousSamples = new Map();
const roles = new Set([
  "cloud-https",
  "cloud-https-request",
  "cloud-https-watch",
  "cloud-http-php",
  "sql-evaluator",
  "sql-before-fixture",
  "login-diagnostic",
]);
export function loginContext(env = process.env) {
  const id = env.NEXORA_B4_SUPERVISION_ID;
  if (
    env.NEXORA_B4_DIAGNOSTIC !== "cloud-login" ||
    env.NEXORA_B4_ATTEMPT !== "cloud-login" ||
    env.NEXORA_B4_INTEGRATED ||
    env.NEXORA_OFFLINE_FINANCIAL_TEST ||
    !/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/.test(
      id ?? "",
    )
  )
    throw Error("Invalid login diagnostic identity");
  const file = resolve(base, `cloud-login-${id}.json`);
  if (norm(env.NEXORA_B4_SUPERVISION_FILE ?? "") !== norm(file))
    throw Error("Invalid login diagnostic path");
  for (let p = file; norm(p) !== norm(root); p = dirname(p))
    if (lstatSync(p).isSymbolicLink())
      throw Error("Redirected login diagnostic path");
  if (norm(realpathSync(file)) !== norm(file))
    throw Error("Redirected login diagnostic manifest");
  const bytes = readFileSync(file),
    sha = createHash("sha256").update(bytes).digest("hex"),
    c = JSON.parse(bytes);
  if (
    sha !== env.NEXORA_B4_SUPERVISION_SHA256 ||
    !(
      (c.version === 1 &&
        c.maximum_bytes === 67108864 &&
        c.historical_floor === 1792176128) ||
      (c.version === 2 &&
        c.authorization === "cloud-login-96-6ccbcb0" &&
        c.maximum_bytes === 100663296 &&
        c.historical_floor === 1845706752 &&
        c.cumulative_maximum === 2684354560) ||
      (c.version === 3 &&
        c.authorization === "cloud-login-third-ff02c04" &&
        c.maximum_bytes === 100663296 &&
        c.historical_floor === 1890545664 &&
        c.cumulative_maximum === 2684354560)
    ) ||
    c.id !== id ||
    c.attempt !== "cloud-login" ||
    c.purpose !== "cloud-auth-only" ||
    c.stop_file !== resolve(base, `cloud-login-${id}.stop.json`) ||
    norm(c.directory) !== norm(resolve(root, `.runtime/b4-login-${id}`))
  )
    throw Error("Changed login diagnostic manifest");
  return { ...c, file, sha };
}
export function loginGuard(role, env = process.env) {
  if (!roles.has(role)) throw Error("Role outside login diagnostic scope");
  const c = loginContext(env);
  if (existsSync(c.stop_file)) throw Error("Login diagnostic closed");
  appendFileSync(
    resolve(c.directory, "supervision.jsonl"),
    JSON.stringify({ role, id: c.id, pid: process.pid, language: "node" }) +
      "\n",
  );
  return c;
}
export function loginBudget(c, initial = false) {
  const fs = statfsSync(root),
    free = fs.bavail * fs.bsize;
  const measures = [];
  const size = (p) => {
    const m = consistentAllocatedBytes(p);
    measures.push(m);
    return m.bytes;
  };
  let sqlOwned = 0;
  const marker = resolve(c.directory, "fixture-identity.json");
  if (existsSync(marker)) {
    const { database } = JSON.parse(readFileSync(marker));
    if (!/^nexora_test_[a-f0-9]{16}$/.test(database))
      throw Error("Invalid diagnostic SQL identity");
    const data = resolve(
      root,
      ".runtime/sql-eval6a2-11.4.14-3322/data",
      database,
    );
    if (existsSync(data)) sqlOwned += size(data);
    for (const suffix of [".private.json", ".migration.log", ".evidence.log"]) {
      const p = resolve(
        root,
        ".runtime/sql-eval6a2-11.4.14-3322/runs",
        database + suffix,
      );
      if (existsSync(p)) sqlOwned += size(p);
    }
  }
  const owned = size(c.directory) + sqlOwned;
  const sample = conservativeStorageSample({
    free,
    anchorFree: c.anchor_free,
    owned,
    previousAdditional: previousSamples.get(c.id) ?? 0,
    maximum: c.maximum_bytes,
    floor: c.historical_floor,
    cumulativeMaximum: c.cumulative_maximum ?? 2147483648,
    initial,
  });
  previousSamples.set(c.id, sample.conservative_additional);
  return {
    ...sample,
    measurement_scans: measures.reduce((n, m) => n + m.scans, 0),
    first_measurement_error:
      measures.find((m) => m.first_error)?.first_error ?? null,
  };
}
