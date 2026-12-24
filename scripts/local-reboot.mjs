import { readFileSync, writeFileSync, existsSync, readdirSync } from "node:fs";
import { resolve } from "node:path";
import { fileURLToPath } from "node:url";
import { execFileSync } from "node:child_process";
import { createHash } from "node:crypto";
import assert from "node:assert/strict";
import {
  installation,
  fixtureLease,
  validateEnvironment,
} from "../local-server/contract.mjs";
import { systemBoot } from "../local-server/boot.mjs";

const project = resolve(fileURLToPath(new URL("../", import.meta.url)));
const marker = JSON.parse(
  readFileSync(
    resolve(
      project,
      ".runtime/sql-eval6a2-11.4.14-3322/local-identity-reboot-pilot.private.json",
    ),
    "utf8",
  ),
);
const { root, p } = installation(marker.installation);
assert.equal(marker.identity_experiment, true);
assert.equal(p.identityExperiment, true);
assert.ok(
  !marker.closed_at && Date.parse(marker.expires_at) > Date.now(),
  "Reboot pilot lease expired; do not extend or reactivate",
);
const env = JSON.parse(
  readFileSync(resolve(root, "environment.private.json"), "utf8"),
);
validateEnvironment(p, env);
fixtureLease(p, env);
const action = process.argv[2];
assert.ok(["input", "checkpoint", "inspect", "revalidate"].includes(action));
const inputFile = resolve(root, "reboot-client-input.private.json");
const checkpoint = resolve(root, "reboot-checkpoint.private.json");
const run = (bin, args, timeout = 120000) =>
  execFileSync(bin, args, {
    cwd: project,
    windowsHide: true,
    encoding: "utf8",
    timeout,
    stdio: ["pipe", "pipe", "pipe"],
  });
const json = (text) => JSON.parse(text.replace(/^\uFEFF/, ""));
const control = (what) =>
  json(
    execFileSync(
      process.execPath,
      [resolve(project, "local-server/identity-control.mjs"), what, root],
      {
        cwd: project,
        input: JSON.stringify({ actor_id: marker.owner_id }),
        windowsHide: true,
        encoding: "utf8",
        timeout: 45000,
      },
    ),
  );
const digest = (f) =>
  createHash("sha256").update(readFileSync(f)).digest("hex");
const ps = (script, args = []) =>
  run("C:/Windows/System32/WindowsPowerShell/v1.0/powershell.exe", [
    "-NoProfile",
    "-File",
    resolve(project, script),
    ...args,
  ]);
if (action === "input") {
  if (!existsSync(inputFile))
    writeFileSync(
      inputFile,
      JSON.stringify({ root, owner_id: marker.owner_id }),
    );
  console.log(
    JSON.stringify({
      inputFile,
      installation: p.installation,
      ports: {
        http: p.http,
        php: p.backend,
        control: p.control,
        https: p.network.port,
      },
    }),
  );
} else if (action === "checkpoint") {
  assert.ok(
    !existsSync(checkpoint),
    "Checkpoint already exists; preserve the original baseline",
  );
  const state = json(
    readFileSync(resolve(root, "reboot-session.private.json"), "utf8"),
  );
  assert.equal(state.phase, "PREFLIGHT_PASSED");
  const boot = json(
    readFileSync(resolve(root, "runtime-boot.private.json"), "utf8"),
  );
  assert.equal(systemBoot(), boot.osBoot);
  const snapshot = control("reboot-snapshot");
  assert.equal(Number(snapshot.clock.quarantined), 0);
  assert.ok(
    Object.values(snapshot.credentials).every(
      (x) => x.password_valid && x.pin_valid,
    ),
  );
  assert.equal(snapshot.sales, 0);
  assert.equal(snapshot.payments, 0);
  const files = [
    "profile.private.json",
    "environment.private.json",
    "control-token.private",
    "php.ini",
    "tls/ca.cer",
    "tls/ca.pem",
    "tls/state.private.json",
    ...readdirSync(resolve(root, "tls"))
      .filter((n) => n.endsWith(".dpapi"))
      .map((n) => "tls/" + n),
  ];
  const immutable = Object.fromEntries(
    files.map((f) => [f, digest(resolve(root, f))]),
  );
  const code = [
    "scripts/local-reboot.mjs",
    "scripts/local-network-pilot.php",
    "local-server/identity-control.mjs",
    "local-server/identity-entry.php",
    "local-server/reboot-procedure.php",
    "local-server/reboot-scenario.mjs",
    "local-server/identity-client.mjs",
    "local-server/boot.mjs",
    "local-server/contract.mjs",
    "local-server/supervisor.mjs",
    "local-server/gateway.mjs",
    "scripts/reboot-web-services.ps1",
    "scripts/evaluation-database.ps1",
    "scripts/nexora-database.ps1",
  ];
  const main = json(
    run("C:/xampp/php/php.exe", [".runtime/cloud-mfa-main-verify.php"]),
  );
  assert.equal(main.port, 3323);
  assert.equal(main.recovery, 0);
  assert.equal(main.counts.sales, 2712);
  assert.equal(main.counts.payments, 2921);
  const business = json(
    run("C:/xampp/php/php.exe", [
      ".runtime/main11-3323-20261222/final-business.php",
    ]),
  );
  assert.equal(business.all_original_hashes_equal, true);
  const cp = {
    schema: 1,
    phase: "PREPARED_BEFORE_REAL_WINDOWS_REBOOT",
    installation: p.installation,
    root,
    createdAt: new Date().toISOString(),
    leaseExpires: marker.expires_at,
    boot,
    immutable,
    source: Object.fromEntries(
      code.map((f) => [f, digest(resolve(project, f))]),
    ),
    snapshot,
    main,
    business,
    backup: json(
      readFileSync(resolve(root, "reboot-backup-proof.json"), "utf8"),
    ),
    revalidation:
      "Must first observe new OSboot and quarantine; explicit owner password/MFA/time confirmation; never renew old grant deadlines",
  };
  writeFileSync(checkpoint, JSON.stringify(cp, null, 2), { flag: "wx" });
  writeFileSync(
    resolve(root, "reboot-checkpoint.sha256"),
    digest(checkpoint) + "\n",
    { flag: "wx" },
  );
  console.log(
    JSON.stringify({
      checkpoint,
      sha256: digest(checkpoint),
      installation: p.installation,
      windowsNotRebooted: true,
      persistentTables: Object.keys(snapshot.tables).length,
      credentialsVerified: true,
      mainSales: main.counts.sales,
      mainPayments: main.counts.payments,
    }),
  );
} else {
  assert.ok(existsSync(checkpoint));
  assert.equal(
    digest(checkpoint),
    readFileSync(resolve(root, "reboot-checkpoint.sha256"), "utf8").trim(),
    "Checkpoint hash mismatch",
  );
  const cp = json(readFileSync(checkpoint, "utf8"));
  assert.equal(cp.installation, p.installation);
  const actualBoot = systemBoot();
  assert.ok(
    actualBoot !== cp.boot.osBoot &&
      Date.parse(actualBoot) >= Date.parse(cp.createdAt) - 5000,
    "Windows has NOT restarted. Do not simulate a new boot or reset its clock.",
  );
  assert.equal(
    digest(cp.backup.file),
    cp.backup.sha256,
    "Synthetic backup checksum mismatch",
  );
  for (const [f, hash] of Object.entries(cp.immutable))
    assert.equal(
      digest(resolve(root, f)),
      hash,
      "Installation/certificate drift: " + f,
    );
  for (const [f, hash] of Object.entries(cp.source))
    assert.equal(
      digest(resolve(project, f)),
      hash,
      "Validation code changed: " + f,
    );
  if (action === "inspect") {
    // Existing starters verify datadir/PID/authentication and reject duplicates.
    ps("scripts/nexora-database.ps1", ["start"]);
    ps("scripts/evaluation-database.ps1", ["start"]);
    ps("scripts/reboot-web-services.ps1");
    ps("local-server/start.ps1", ["-Installation", p.installation]);
    const result = run(
      process.execPath,
      ["local-server/identity-client.mjs", inputFile, "--inspect-reboot"],
      180000,
    );
    console.log(result);
  } else {
    assert.ok(
      process.argv.includes("--time-confirmed"),
      "Stop: an explicit human time check is required before revalidation",
    );
    const output = run(
      process.execPath,
      [
        "local-server/identity-client.mjs",
        inputFile,
        "--revalidate-reboot",
        "--time-confirmed",
      ],
      180000,
    );
    console.log(output);
  }
}
