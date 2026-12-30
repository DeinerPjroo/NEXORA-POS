import { isAbsolute, basename } from "node:path";
import {
  checkInstallerInput,
  checkSlotInstallerInput,
} from "./b4-preparation-contracts.mjs";
import {
  validateProfile,
  validateEnvironment,
} from "../../local-server/contract.mjs";

export function preferredPreparationError(primary, fallback) {
  return primary ?? fallback;
}

export function checkCheckpointCoverage({ workers, checkpoints }) {
  if (
    workers.length !== 3 ||
    workers.filter((w) => w.kind === "migrator").length !== 1 ||
    workers.filter((w) => w.kind === "provider").length !== 2
  )
    throw Error("Three authenticated DDL workers required");
  const ids = new Set(workers.map((w) => w.id));
  const rows = checkpoints.filter((x) => ids.has(x.worker_id));
  const units = rows.map((x) => x.unit);
  if (
    rows.length !== 128 ||
    rows.some((x) => x.approved !== true) ||
    new Set(units).size !== 128 ||
    units.filter((u) => u === "repository:install").length !== 1 ||
    units.filter((u) => u.startsWith("migration:")).length !== 125 ||
    !units.includes("provider:create") ||
    !units.includes("provider:finalize")
  )
    throw Error(
      "128 approved distinct DDL checkpoints required before next fixture",
    );
  return {
    checkpoints: 128,
    repository_checkpoints: 1,
    migration_checkpoints: 125,
    provider_checkpoints: 2,
  };
}

// This is the sole preparation orchestrator. Simulation replaces external
// adapters, never these decisions, validators, ordering or cleanup rules.
export async function runPreparationFlow(a, mode) {
  if (!["real", "simulation"].includes(mode) || a.executionKind !== mode)
    throw Error("Preparation execution kind mismatch");
  let primary = null;
  const step = async (name, fn) => {
    await a.guard(name);
    return await fn();
  };
  try {
    await step("begin", () => a.begin());
    for (const slot of ["local", "cloud"]) {
      await step("prepare-" + slot, () => a.prepareSlot(slot));
      const coverage = checkCheckpointCoverage(
        await step("checkpoints-" + slot, () => a.checkpoints(slot)),
      );
      await step("verify-" + slot, () => a.verifySlot(slot));
      const { input, manifest, installation, ownerSid } = await step(
        "contract-" + slot,
        () => a.slotInput(slot),
      );
      const contract = checkSlotInstallerInput(
        slot,
        input,
        manifest,
        installation,
        ownerSid,
      );
      if (contract.required !== (slot === "local"))
        throw Error("Wrong slot activation contract");
      await step("record-" + slot, () =>
        a.recordSlot(slot, {
          ...coverage,
          dml_verified: true,
          installer_contract: contract.required
            ? "verified"
            : "not_applicable_cloud",
        }),
      );
    }
    await step("end-ddl", () => a.endDdl());
    await step("verify-fixtures", () => a.verifyFixtures());
    await step("owner", () => a.prepareOwner());
    const input = await step("install-input", () => a.installInput());
    const nics = await step("interfaces", () => a.interfaces()),
      loop = nics.find((n) => n.internal);
    if (!loop || typeof loop.name !== "string")
      throw Error("Loopback interface required");
    input.network.interfaces = [loop.name];
    const local = await step("local-lease", () => a.localLease());
    checkInstallerInput(
      input,
      local.manifest,
      local.installation,
      local.ownerSid,
    );
    await step("persist-input", () => a.persistInput(input));
    await step("pause-copy-watch", () => a.pauseCopyWatch());
    const pack = await step("package", () => a.package(input));
    if (
      !isAbsolute(pack.installation ?? "") ||
      !/^[a-f0-9-]{36}$/.test(basename(pack.installation))
    )
      throw Error("Invalid package result");
    await step("resume-copy-watch", () => a.resumeCopyWatch());
    const { profile, environment, profileSha } = await step(
      "package-profile",
      () => a.profile(pack),
    );
    validateProfile(profile);
    validateEnvironment(profile, environment);
    if (
      profile.sql.database !== input.sql.database ||
      profile.tenant !== input.tenant ||
      profile.branch !== input.branch ||
      !/^[a-f0-9]{64}$/.test(profileSha) ||
      !/^base64:[A-Za-z0-9+/]{43}=$/.test(environment.APP_KEY ?? "")
    )
      throw Error("Installed identity or APP_KEY mismatch");
    await step("record-package", () =>
      a.recordPackage(pack, profile, profileSha),
    );
    const tls = await step("tls", () => a.tls(pack));
    if (!tls.key?.length || !tls.cert?.length)
      throw Error("Missing TLS material");
    await step("persist-tls", () => a.persistTls(pack, tls));
    for (const profile of ["local", "cloud"]) {
      const proof = await step("firefox-" + profile, () => a.firefox(profile));
      if (
        proof.firefox_explicit_ca_verified !== true ||
        proof.windows_trust_changed !== false ||
        proof.tls_validation_disabled !== false
      )
        throw Error("Firefox CA contract rejected");
    }
    await step("filters", () => a.filters());
    const receipt = {
      execution_kind: mode,
      ready: mode === "real",
      attempt: 10,
      prepared_fixture_count: 2,
      checkpoints_verified: 256,
      package_ready: true,
      firefox_ca_verified: true,
      filters_reused: true,
    };
    await step("seal", () => a.seal(receipt));
    return receipt;
  } catch (error) {
    primary = error;
    try {
      await a.revoke(error);
    } catch (secondary) {
      try {
        await a.secondary("revoke", secondary);
      } catch {}
    }
    throw error;
  } finally {
    try {
      await a.close();
    } catch (error) {
      if (primary) {
        try {
          await a.secondary("close", error);
        } catch {}
      } else throw error;
    }
  }
}
