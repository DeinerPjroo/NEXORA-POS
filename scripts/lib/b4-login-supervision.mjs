import {
  readFileSync,
  realpathSync,
  lstatSync,
  existsSync,
  appendFileSync,
  statfsSync,
  readdirSync,
  statSync,
} from "node:fs";
import { resolve, dirname } from "node:path";
import { createHash } from "node:crypto";

const root = resolve(import.meta.dirname, "../..");
const base = resolve(root, ".runtime/b4-final-20261226/supervision");
const norm = (p) => resolve(p).toLowerCase();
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
    c.version !== 1 ||
    c.id !== id ||
    c.attempt !== "cloud-login" ||
    c.purpose !== "cloud-auth-only" ||
    c.maximum_bytes !== 67108864 ||
    c.historical_floor !== 1792176128 ||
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
  const size = (p) =>
    readdirSync(p, { withFileTypes: true }).reduce((n, e) => {
      const q = resolve(p, e.name);
      if (e.isSymbolicLink()) throw Error("Redirected diagnostic evidence");
      return (
        n +
        (e.isDirectory() ? size(q) : Math.ceil(statSync(q).size / 4096) * 4096)
      );
    }, 0);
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
      if (existsSync(p)) sqlOwned += Math.ceil(statSync(p).size / 4096) * 4096;
    }
  }
  const owned = size(c.directory) + sqlOwned,
    observed = Math.max(0, c.anchor_free - free);
  // Retain20MiB inside the64MiB cap for source/evidence/publication and shared
  // engine growth; never treat space released elsewhere as negative consumption.
  const spent = Math.max(owned + 20971520, observed);
  if (
    free < (initial ? 9 : 8) * 1024 ** 3 ||
    spent > c.maximum_bytes ||
    c.historical_floor + spent > 2147483648
  )
    throw Error("Login diagnostic storage rejected");
  return {
    free,
    owned,
    observed,
    conservative_additional: spent,
    remaining: 2147483648 - c.historical_floor - spent,
  };
}
