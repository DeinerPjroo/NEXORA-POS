import { registerAttempt10Resource,attempt10Context,attempt10Check } from "../scripts/lib/b4-attempt10.mjs";
import { PackageCopier,PackageCopyChannel,copyPackageSources } from './package-copy.mjs';
import { activateCodeState, codeReuseApproval } from './activate-code.mjs';
import {registerNewPrivateDirectory,markNewDirectoryCreated,verifyNewPrivateDirectory} from './new-private-directory.mjs';
import {
  mkdirSync,
  readdirSync,
  copyFileSync,
  readFileSync,
  writeFileSync,
  statSync,
  existsSync,
} from "node:fs";
import { resolve, relative } from "node:path";
import { randomUUID, randomBytes, createHash } from "node:crypto";
import { execFileSync } from "node:child_process";
import {
  ROOT,
  INSTALLS,
  PHP,
  validateProfile,
  fixtureLease,
  validateEnvironment,
} from "./contract.mjs";
import { provisionTLS } from "./tls.mjs";
import { selectAddresses } from "./network.mjs";
import { assertStorageBudget } from "../scripts/lib/storage-budget.mjs";
import { b4Budget } from "../scripts/lib/b4-stabilization-budget.mjs";

export async function install(input) {
  const active=process.env.NEXORA_B4_ATTEMPT==='10'?attempt10Context():null;
  const reuse = active && ['275db048-integral10','83547469-integral10','f74bee37-integral10','acceptance-d203cdd-integral10'].includes(active.authorization);
  if (process.env.NEXORA_B4_INTEGRATED === "6-B4")
    b4Budget("local-package", (reuse?8:72) * 1024 ** 2);
  assertStorageBudget(ROOT, "local-server-private-package", 1024 ** 3);
  if (
    !existsSync(PHP) ||
    !existsSync(resolve(ROOT, "frontend/dist/index.html"))
  )
    throw Error("Verified private PHP and built frontend required");
  const ownerSid = execFileSync(
    "C:/Windows/System32/whoami.exe",
    ["/user", "/fo", "csv", "/nh"],
    { encoding: "utf8" },
  ).match(/S-1-5-[0-9-]+/)?.[0];
  const id = randomUUID(),
    root = resolve(INSTALLS, id);
  const p = validateProfile({
    schema: 1,
    installation: id,
    tenant: input.tenant,
    branch: input.branch,
    mode: input.mode,
    bind: "127.0.0.1",
    http: input.http,
    backend: input.backend,
    control: input.control,
    php: PHP,
    ownerSid,
    sql: input.sql,
    ...(input.network ? { network: input.network } : {}),
    ...(input.identityExperiment ? { identityExperiment: true } : {}),
    ...(input.commercialExperiment ? { commercialExperiment: true } : {}),
  });
  if (p.network)
    Object.assign(input.environment, {
      NEXORA_LOCAL_INSTALLATION: p.installation,
      NEXORA_LOCAL_TENANT: String(p.tenant),
      NEXORA_LOCAL_BRANCH: String(p.branch),
    });
  if (p.identityExperiment)
    Object.assign(input.environment, {
      NEXORA_LOCAL_IDENTITY: "6-B3",
      NEXORA_IDENTITY_LOCAL_SANDBOX: "6-B3",
    });
  if (p.commercialExperiment)
    Object.assign(input.environment, {
      NEXORA_COMMERCIAL_LOCAL_SANDBOX: "6-B4",
      NEXORA_LOCAL_COMMERCIAL_ROOT: root,
      NEXORA_BLOCK_EXTERNAL_HTTP: "1",
    });
  validateEnvironment(p, input.environment ?? {});
  fixtureLease(p, input.environment);
  const toolchain = JSON.parse(
    readFileSync(resolve(import.meta.dirname, "toolchain-lock.json"), "utf8"),
  );
  if (
    createHash("sha256").update(readFileSync(PHP)).digest("hex") !==
    toolchain.php_exe_sha256
  )
    throw Error("Private PHP does not match verified official artifact");
  const allowed = [
    "DB_CONNECTION",
    "DB_HOST",
    "DB_PORT",
    "DB_DATABASE",
    "DB_USERNAME",
    "DB_PASSWORD",
    "NEXORA_EVAL_RUN_TOKEN",
  ];
  input.environment = Object.fromEntries(
    Object.entries(input.environment).filter(([k]) => allowed.includes(k)),
  );
  if (process.env.NEXORA_B4_ATTEMPT === "10") registerAttempt10Resource(root);
  const aclPlan=['f74bee37-integral10','acceptance-d203cdd-integral10'].includes(active?.authorization)?registerNewPrivateDirectory('local',id,root,active):null;
  mkdirSync(root, { recursive: !aclPlan });
  if(aclPlan)markNewDirectoryCreated(aclPlan);
  // Restrict only this new directory. No global accounts, services, or policy changes.
  execFileSync(
    "C:/Windows/System32/icacls.exe",
    [
      root,
      "/inheritance:r",
      "/grant:r",
      `*${ownerSid}:(OI)(CI)F`,
      "*S-1-5-18:(OI)(CI)F",
    ],
    { stdio: "pipe" },
  );
  if(aclPlan)verifyNewPrivateDirectory(aclPlan);
  const guarded=process.env.NEXORA_B4_ATTEMPT==='10';
  const assertLive=()=>{if(guarded)attempt10Check();};
  let manifest,approval=null;
  if(reuse){
    assertLive();approval=codeReuseApproval();const activated=activateCodeState(root);
    p.codeArtifact=activated.reference;manifest=activated.files;
  }else{
    const channel=guarded?new PackageCopyChannel(attempt10Context(),process.env.NEXORA_B4_COPY_CHANNEL,assertLive):null;
    const copier=new PackageCopier(root,{channel,assertLive});manifest=copier.manifest;
    await copier.start();
    try {await copyPackageSources(copier,ROOT,root);await copier.finish();}
    catch(error){await copier.abort(error);throw error;}
  }
  for (const name of [
    "framework/cache/data",
    "framework/sessions",
    "framework/views",
    "logs",
    "app/private/payment-evidence",
    "app/private/support",
    "app/catalog",
    "tmp",
  ])
    mkdirSync(resolve(root, "backend/storage", name), { recursive: true });
  const selected = p.network ? selectAddresses(p.network) : [];
  const addresses = p.network ? [...new Set(["127.0.0.1", ...selected])] : [];
  const tls = p.network ? await provisionTLS(root, p, addresses) : null;
  const primary = selected.find((ip) => !ip.startsWith("127.")) ?? "127.0.0.1";
  const url = p.network
    ? `https://${primary}:${p.network.port}`
    : `http://127.0.0.1:${p.http}`;
  const env = {
    ...input.environment,
    APP_ENV: "local",
    APP_DEBUG: "false",
    APP_URL: url,
    FRONTEND_URL: url,
    APP_KEY:
      input.environment.APP_KEY ??
      "base64:" + randomBytes(32).toString("base64"),
    NEXORA_LOCAL_INSTALLATION: id,
    ...(p.commercialExperiment
      ? {
          NEXORA_COMMERCIAL_LOCAL_SANDBOX: "6-B4",
          NEXORA_LOCAL_COMMERCIAL_ROOT: root,
          NEXORA_COMMERCIAL_NODE: "C:/Program Files/nodejs/node.exe",
        }
      : {}),
    ...(p.identityExperiment
      ? {
          NEXORA_LOCAL_IDENTITY: "6-B3",
          NEXORA_IDENTITY_LOCAL_SANDBOX: "6-B3",
          NEXORA_BLOCK_EXTERNAL_HTTP: "1",
        }
      : {}),
    ...(p.network
      ? {
          NEXORA_LOCAL_NETWORK: "6-B2",
          NEXORA_LAN_SANDBOX: "6-B2",
          NEXORA_LOCAL_TENANT: String(p.tenant),
          NEXORA_LOCAL_BRANCH: String(p.branch),
          NEXORA_LOCAL_PROXY_SECRET: randomBytes(32).toString("hex"),
          NEXORA_LOCAL_CA_FINGERPRINT: tls.fingerprint,
          SESSION_SECURE_COOKIE: "true",
        }
      : {}),
    DB_URL: "",
    DB_SOCKET: "",
    SESSION_DRIVER: "database",
    SESSION_COOKIE: "nx_local_" + id.replaceAll("-", ""),
    SESSION_DOMAIN: "",
    SANCTUM_STATEFUL_DOMAINS: p.network
      ? addresses.map((ip) => `${ip}:${p.network.port}`).join(",")
      : `127.0.0.1:${p.http}`,
    CACHE_STORE: "database",
    CACHE_PREFIX: "nx_" + id + "_",
    QUEUE_CONNECTION: "database",
    DB_QUEUE: "local-" + id,
    MAIL_MAILER: "array",
    BROADCAST_CONNECTION: "null",
    APP_CONFIG_CACHE: "bootstrap/cache/unused-config.php",
    APP_SERVICES_CACHE: "bootstrap/cache/services.php",
    APP_PACKAGES_CACHE: "bootstrap/cache/packages.php",
    TMP: resolve(root, "backend/storage/tmp"),
    TEMP: resolve(root, "backend/storage/tmp"),
  };
  writeFileSync(resolve(root, "environment.private.json"), JSON.stringify(env));
  writeFileSync(resolve(root, "profile.private.json"), JSON.stringify(p));
  writeFileSync(
    resolve(root, "control-token.private"),
    randomBytes(32).toString("hex"),
  );
  writeFileSync(
    resolve(root, "package-manifest.private.json"),
    JSON.stringify({
      version: JSON.parse(readFileSync(resolve(ROOT, "frontend/package.json")))
        .version,
      phpSHA256: createHash("sha256").update(readFileSync(PHP)).digest("hex"),
      files: manifest,
      ...(approval?{code_approval:approval,helper_sha256:createHash('sha256').update(readFileSync(resolve(ROOT,'local-server/application.php'))).digest('hex')}:{}),
    }),
  );
  writeFileSync(
    resolve(root, "php.ini"),
    `extension_dir="${resolve(PHP, "../ext").replaceAll("\\", "/")}"\n${p.commercialExperiment ? "extension=sodium\n" : ""}extension=curl\nextension=fileinfo\nextension=gd\nextension=intl\nextension=mbstring\nextension=openssl\nextension=pdo_mysql\nextension=pdo_sqlite\nextension=sqlite3\nextension=zip\nexpose_php=Off\ndisplay_errors=Off\nlog_errors=On\nerror_log="${resolve(root, "php-errors.private.log").replaceAll("\\", "/")}"\nupload_tmp_dir="${resolve(root, "backend/storage/tmp").replaceAll("\\", "/")}"\npost_max_size=8M\nupload_max_filesize=6M\nmemory_limit=256M\n`,
  );
  return root;
}
if (process.argv[1] === import.meta.filename) {
  const input = JSON.parse(readFileSync(process.argv[2], "utf8"));
  console.log(JSON.stringify({ installation: await install(input) }));
}
