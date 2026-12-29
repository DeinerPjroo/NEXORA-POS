import { attempt10Context, attempt10Running } from "./b4-attempt10.mjs";
import { loginContext, loginGuard } from "./b4-login-supervision.mjs";
import {
  readFileSync,
  realpathSync,
  lstatSync,
  existsSync,
  appendFileSync,
  writeFileSync,
} from "node:fs";
import { resolve, dirname } from "node:path";
import { createHash } from "node:crypto";

const ROOT = resolve(import.meta.dirname, "../..");
const BASE = resolve(ROOT, ".runtime/b4-final-20261226/supervision");
const seen = new Set();
const norm = (p) => resolve(p).toLowerCase();
export function supervision(env = process.env) {
  if (env.NEXORA_B4_ATTEMPT === "10") return attempt10Context(env);
  if (env.NEXORA_B4_DIAGNOSTIC) return loginContext(env);
  const id = env.NEXORA_B4_SUPERVISION_ID;
  if (
    env.NEXORA_B4_ATTEMPT !== "9" ||
    !/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/.test(
      id ?? "",
    )
  )
    throw Error("Invalid active B4 identity");
  const expected = resolve(BASE, `attempt9-${id}.json`);
  if (
    !env.NEXORA_B4_SUPERVISION_FILE ||
    norm(env.NEXORA_B4_SUPERVISION_FILE) !== norm(expected)
  )
    throw Error("Invalid active B4 supervision path");
  for (let p = expected; norm(p) !== norm(ROOT); p = dirname(p)) {
    if (lstatSync(p).isSymbolicLink())
      throw Error("Redirected B4 supervision path");
  }
  if (norm(realpathSync(expected)) !== norm(expected))
    throw Error("Redirected B4 manifest");
  const bytes = readFileSync(expected);
  const sha = createHash("sha256").update(bytes).digest("hex");
  if (sha !== env.NEXORA_B4_SUPERVISION_SHA256)
    throw Error("Changed B4 supervision manifest");
  const c = JSON.parse(bytes.toString("utf8"));
  if (
    c.version !== 1 ||
    c.attempt !== 9 ||
    c.id !== id ||
    c.stop_file !== resolve(BASE, `attempt9-${id}.stop.json`)
  )
    throw Error("Mismatched B4 supervision manifest");
  return { ...c, file: expected, sha };
}
export function supervisionEnvironment(env = process.env) {
  const c = supervision(env);
  return {
    NEXORA_B4_ATTEMPT: String(c.attempt),
    ...(c.attempt === "cloud-login"
      ? { NEXORA_B4_DIAGNOSTIC: "cloud-login" }
      : {}),
    NEXORA_B4_INTEGRATED: c.attempt === "cloud-login" ? "" : "6-B4",
    NEXORA_B4_SUPERVISION_FILE: c.file,
    NEXORA_B4_SUPERVISION_ID: c.id,
    NEXORA_B4_SUPERVISION_SHA256: c.sha,
  };
}
export function assertSupervised(role, env = process.env) {
  if (env.NEXORA_B4_ATTEMPT === "10") return attempt10Running(role, env);
  if (env.NEXORA_B4_DIAGNOSTIC) return loginGuard(role, env);
  const c = supervision(env);
  if (existsSync(c.stop_file)) {
    if (lstatSync(c.stop_file).isSymbolicLink())
      throw Error("Redirected B4 stop signal");
    const signal = JSON.parse(readFileSync(c.stop_file, "utf8"));
    if (
      signal.id !== c.id ||
      signal.attempt !== 9 ||
      typeof signal.reason !== "string"
    )
      throw Error("Invalid active B4 stop signal");
    throw Error("B4 active execution stopped: " + signal.reason);
  }
  const key = c.id + ":" + role;
  if (!seen.has(key)) {
    appendFileSync(
      resolve(BASE, `attempt9-${c.id}.receipts.jsonl`),
      JSON.stringify({
        at: new Date().toISOString(),
        role,
        id: c.id,
        attempt: 9,
        pid: process.pid,
        language: "node",
      }) + "\n",
    );
    seen.add(key);
  }
  return c;
}
export function requestSupervisedStop(reason, env = process.env) {
  const c = supervision(env);
  if (!existsSync(c.stop_file))
    writeFileSync(
      c.stop_file,
      JSON.stringify({
        id: c.id,
        attempt: c.attempt,
        reason,
        at: new Date().toISOString(),
      }),
      { flag: "wx" },
    );
  return c.stop_file;
}
