import { installation, fixtureLease } from "./contract.mjs";
import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { spawnSync } from "node:child_process";
const { root, p } = installation(process.argv[2]);
const env = JSON.parse(
  readFileSync(resolve(root, "environment.private.json"), "utf8"),
);
const lease = fixtureLease(p, env);
if (
  lease.filter !== "LocalCommercialRuntimeTest" ||
  lease.local_financial !== true
)
  throw Error("Registered financial laboratory required");
const boot = JSON.parse(
  readFileSync(resolve(root, "runtime-boot.private.json"), "utf8"),
).boot;
const result = spawnSync(
  p.php,
  [
    "-c",
    resolve(root, "php.ini"),
    resolve(import.meta.dirname, "lab-financial.php"),
    root,
    process.argv[3],
  ],
  {
    cwd: resolve(root, "backend"),
    windowsHide: true,
    timeout: 720000,
    encoding: "utf8",
    maxBuffer: 65536,
    env: {
      SystemRoot: process.env.SystemRoot,
      WINDIR: process.env.WINDIR,
      PATH: resolve(p.php, "..") + ";C:/Windows/System32",
      ...env,
      APP_ENV: "testing",
      NEXORA_LOCAL_BOOT: boot,
      NEXORA_OFFLINE_FINANCIAL_TEST: "6-B4-D",
      NEXORA_SQL_EVALUATION: "6-A2",
      NEXORA_ISOLATED_DATABASE: p.sql.database,
    },
  },
);
if (result.status !== 0)
  throw Error(
    "Native financial scenario failed; inspect private runtime PHP log",
  );
process.stdout.write(result.stdout);
