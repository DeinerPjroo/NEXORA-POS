import { resolve } from "node:path";
import {
  validateEnvironment,
  validateProfile,
  validateLease,
  PHP,
  INSTALLS,
} from "../../local-server/contract.mjs";

// Side-effect-free preview using the installer's actual validators. The caller
// supplies a fictitious identity during preflight; SQL values come from its slot.
export function checkInstallerInput(input, manifest, installation, ownerSid) {
  const p = validateProfile({
    schema: 1,
    installation,
    ownerSid,
    tenant: input.tenant,
    branch: input.branch,
    mode: input.mode,
    bind: "127.0.0.1",
    http: input.http,
    backend: input.backend,
    control: input.control,
    php: PHP,
    sql: input.sql,
    network: input.network,
    identityExperiment: true,
    commercialExperiment: true,
  });
  const env = {
    ...input.environment,
    NEXORA_LOCAL_INSTALLATION: installation,
    NEXORA_LOCAL_TENANT: String(p.tenant),
    NEXORA_LOCAL_BRANCH: String(p.branch),
    NEXORA_LOCAL_IDENTITY: "6-B3",
    NEXORA_IDENTITY_LOCAL_SANDBOX: "6-B3",
    NEXORA_COMMERCIAL_LOCAL_SANDBOX: "6-B4",
    NEXORA_LOCAL_COMMERCIAL_ROOT: resolve(INSTALLS, installation),
    NEXORA_BLOCK_EXTERNAL_HTTP: "1",
  };
  validateEnvironment(p, env);
  validateLease(manifest, p.sql.database, env.NEXORA_EVAL_RUN_TOKEN);
  return p;
}

// Only the Local slot produces an installed runtime. Cloud's actual SQL
// identity, DML grants and CloudCommercialExchangeTest lease are verified by
// B4Attempt10Fixtures::verify('cloud'), not by the Local activation contract.
export function checkSlotInstallerInput(slot, ...args) {
  if (slot === "cloud") {
    const [input, manifest] = args;
    validateEnvironment({ sql: input.sql }, input.environment);
    if (
      manifest.filter !== "CloudCommercialExchangeTest" ||
      manifest.phase !== "ready" ||
      manifest.account_revoked !== false ||
      manifest.database !== input.sql.database ||
      manifest.token !== input.environment.NEXORA_EVAL_RUN_TOKEN
    )
      throw Error("Cloud preparation lease rejected");
    return { required: false };
  }
  if (slot !== "local") throw Error("Unknown preparation slot");
  checkInstallerInput(...args);
  return { required: true };
}
