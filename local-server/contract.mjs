import { realpathSync, lstatSync, readFileSync } from "node:fs";
import { resolve, relative, isAbsolute, sep } from "node:path";
export const ROOT = resolve(import.meta.dirname, "..");
export const INSTALLS = resolve(ROOT, ".runtime/local-server");
export const PHP = resolve(ROOT, ".runtime/php-official-8.3.38/php.exe");
export function validateEnvironment(p, env) {
  if (
    p.commercialExperiment &&
    (env.NEXORA_COMMERCIAL_LOCAL_SANDBOX !== "6-B4" ||
      resolve(env.NEXORA_LOCAL_COMMERCIAL_ROOT ?? ".") !==
        resolve(INSTALLS, p.installation) ||
      env.NEXORA_BLOCK_EXTERNAL_HTTP !== "1")
  )
    throw Error("Commercial environment mismatch");
  if (
    p.identityExperiment &&
    (!p.network ||
      env.NEXORA_LOCAL_IDENTITY !== "6-B3" ||
      env.NEXORA_IDENTITY_LOCAL_SANDBOX !== "6-B3")
  )
    throw Error("Identity configuration incomplete");
  if (!p.identityExperiment && env.NEXORA_LOCAL_IDENTITY)
    throw Error("Identity not enabled in profile");
  if (
    p.network &&
    (env.NEXORA_LOCAL_INSTALLATION !== p.installation ||
      env.NEXORA_LOCAL_TENANT !== String(p.tenant) ||
      env.NEXORA_LOCAL_BRANCH !== String(p.branch))
  )
    throw Error("Environment scope mismatch");

  if (
    env.DB_CONNECTION !== "mysql" ||
    env.DB_HOST !== p.sql.host ||
    Number(env.DB_PORT) !== p.sql.port ||
    env.DB_DATABASE !== p.sql.database ||
    env.DB_URL ||
    env.DB_SOCKET ||
    !/^nx_eval_[a-f0-9]{16}$/.test(env.DB_USERNAME ?? "") ||
    !env.DB_PASSWORD
  )
    throw Error("SQL environment mismatch");
}
export function validateLease(m, database, token) {
  if (
    m.database !== database ||
    m.phase !== "ready" ||
    ![
      "LocalServerRuntimeTest",
      "LocalServerNetworkTest",
      "LocalIdentityRuntimeTest",
      "LocalCommercialRuntimeTest",
    ].includes(m.filter) ||
    (m.filter === "LocalServerNetworkTest" && m.local_network !== true) ||
    (m.filter === "LocalIdentityRuntimeTest" &&
      (m.local_identity !== true || m.local_network !== true)) ||
    (m.filter === "LocalCommercialRuntimeTest" &&
      (!m.local_commercial || !m.local_identity || !m.local_network)) ||
    m.account_revoked === true ||
    (m.expires_at &&
      (!Number.isFinite(Date.parse(m.expires_at)) ||
        Date.parse(m.expires_at) <= Date.now())) ||
    m.identity_sandbox ||
    !/^[a-f0-9]{64}$/.test(token ?? "") ||
    m.token !== token
  )
    throw Error("Only a live registered6-B1 fixture may be activated");
}
export function fixtureLease(p, env) {
  const manifest = JSON.parse(
    readFileSync(
      resolve(
        ROOT,
        ".runtime/sql-eval6a2-11.4.14-3322/runs",
        p.sql.database + ".private.json",
      ),
      "utf8",
    ),
  );
  validateLease(manifest, p.sql.database, env.NEXORA_EVAL_RUN_TOKEN);
  if (
    p.identityExperiment &&
    (manifest.local_identity !== true ||
      !["LocalIdentityRuntimeTest", "LocalCommercialRuntimeTest"].includes(
        manifest.filter,
      ))
  )
    throw Error("Identity fixture not registered");
  if (
    p.commercialExperiment &&
    (manifest.filter !== "LocalCommercialRuntimeTest" ||
      !manifest.local_commercial)
  )
    throw Error("Commercial fixture not registered");
  return manifest;
}
export function contained(root, path) {
  const result = resolve(root, path),
    rel = relative(root, result);
  if (!rel || rel === ".." || rel.startsWith(".." + sep) || isAbsolute(rel))
    throw Error("Path outside private installation");
  let current = result;
  while (current !== root) {
    if (lstatSync(current, { throwIfNoEntry: false })?.isSymbolicLink())
      throw Error("Links forbidden");
    current = resolve(current, "..");
  }
  if (realpathSync(root) !== resolve(root)) throw Error("Aliased root");
  return result;
}
export function validateProfile(p) {
  if (
    p.commercialExperiment !== undefined &&
    (p.commercialExperiment !== true || !p.identityExperiment)
  )
    throw Error("Invalid commercial profile");
  if (
    p.schema !== 1 ||
    !/^[a-f0-9-]{36}$/.test(p.installation) ||
    !Number.isSafeInteger(p.tenant) ||
    p.tenant < 1 ||
    !Number.isSafeInteger(p.branch) ||
    p.branch < 1
  )
    throw Error("Installation identity invalid");
  if (p.bind !== "127.0.0.1" || p.mode !== "isolated-test")
    throw Error(
      "6-B1 activation is isolated development only; operational authority requires later increments",
    );
  if (p.php !== PHP || !p.ownerSid || !/^S-1-5-/.test(p.ownerSid))
    throw Error("Runtime/account not approved");
  const ports = [p.http, p.backend, p.control];
  if (
    new Set(ports).size !== 3 ||
    ports.some(
      (n) =>
        !Number.isInteger(n) ||
        n < 1024 ||
        n > 65535 ||
        [
          3306, 3308, 3318, 3319, 3320, 3321, 3322, 3323, 5174, 5198, 8001,
          8011, 8024,
        ].includes(n),
    )
  )
    throw Error("Port not allowed");
  if (
    p.sql.host !== "127.0.0.1" ||
    p.sql.recovery !== 0 ||
    p.sql.version !== "11.4.14-MariaDB"
  )
    throw Error("SQL identity invalid");
  const expected = resolve(ROOT, ".runtime/sql-eval6a2-11.4.14-3322/data");
  if (
    p.sql.port !== 3322 ||
    resolve(p.sql.datadir) !== expected ||
    !/^nexora_test_[a-f0-9]{16}$/.test(p.sql.database)
  )
    throw Error("Test SQL identity rejected");
  if (
    p.identityExperiment !== undefined &&
    (p.identityExperiment !== true || !p.network)
  )
    throw Error("Invalid identity profile");
  if (p.network) {
    if (
      p.network.version !== 1 ||
      !Array.isArray(p.network.interfaces) ||
      !p.network.interfaces.length ||
      typeof p.network.discovery !== "boolean" ||
      !Number.isInteger(p.network.port) ||
      p.network.port < 1024 ||
      p.network.port > 65535 ||
      [
        ...ports,
        3306,
        3308,
        3318,
        3320,
        3321,
        3322,
        3323,
        5174,
        5198,
        8001,
        8024,
      ].includes(p.network.port)
    )
      throw Error("Network policy invalid");
  }
  return p;
}
export function installation(path) {
  const root = contained(INSTALLS, path);
  const p = validateProfile(
    JSON.parse(readFileSync(resolve(root, "profile.private.json"), "utf8")),
  );
  if (resolve(root) !== resolve(INSTALLS, p.installation))
    throw Error("Installation directory mismatch");
  return { root, p };
}
