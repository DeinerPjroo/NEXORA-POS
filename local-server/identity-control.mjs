import {
  assertSupervised,
  supervisionEnvironment,
} from "../scripts/lib/b4-supervision.mjs";
import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { execFileSync } from "node:child_process";
import {
  installation,
  validateEnvironment,
  fixtureLease,
} from "./contract.mjs";
const [action, path] = process.argv.slice(2);
if (
  ![
    "status",
    "anchor",
    "prepare",
    "confirm",
    "revoke",
    "invite",
    "approve",
    "connectivity",
    "reboot-fixture",
    "reboot-snapshot",
    "reboot-clock",
    "reboot-revalidate",
    "commercial-initialize",
    "commercial-enroll",
    "commercial-keys",
    "commercial-receive",
    "commercial-receive-interrupted",
    "commercial-status",
    "commercial-operational-status",
    "commercial-recovery-confirm",
  ].includes(action)
)
  throw Error("Unknown local identity action");
const { root, p } = installation(path);
if (!p.identityExperiment) throw Error("No local identity experiment");
const env = JSON.parse(
  readFileSync(resolve(root, "environment.private.json"), "utf8"),
);
validateEnvironment(p, env);
fixtureLease(p, env);
const boot = JSON.parse(
  readFileSync(resolve(root, "runtime-boot.private.json"), "utf8"),
);
const status = await fetch(`http://127.0.0.1:${p.control}/status`, {
  headers: {
    Authorization:
      "Bearer " + readFileSync(resolve(root, "control-token.private"), "utf8"),
  },
  signal: AbortSignal.timeout(10000),
});
if (!status.ok) throw Error("Private supervisor not available");
const live = await status.json();
if (
  live.installation !== p.installation ||
  live.pid !== boot.runtimePid ||
  boot.installation !== p.installation
)
  throw Error("Runtime boot identity mismatch");
const input = readFileSync(0, "utf8");
const supervisedEnvironment =
  process.env.NEXORA_B4_INTEGRATED === "6-B4" ? supervisionEnvironment() : {};
if (process.env.NEXORA_B4_INTEGRATED === "6-B4")
  assertSupervised("identity-node");
const output = execFileSync(
  p.php,
  [
    "-c",
    resolve(root, "php.ini"),
    resolve(import.meta.dirname, "identity-entry.php"),
    root,
    action,
  ],
  {
    cwd: resolve(root, "backend"),
    env: {
      SystemRoot: process.env.SystemRoot,
      WINDIR: process.env.WINDIR,
      ...env,
      ...supervisedEnvironment,
      NEXORA_LOCAL_BOOT: boot.boot,
    },
    input,
    windowsHide: true,
    timeout: 30000,
    encoding: "utf8",
    stdio: ["pipe", "pipe", "pipe"],
  },
);
process.stdout.write(output);
