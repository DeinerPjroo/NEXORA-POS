import {
  readFileSync,
  writeFileSync,
  mkdirSync,
  statfsSync,
  existsSync,
} from "node:fs";
import { resolve } from "node:path";
import { randomUUID, createHash } from "node:crypto";
import { spawn } from "node:child_process";
import assert from "node:assert/strict";
import {
  initializeDdlControl,
  issueDdlChannel,
  DdlCoordinator,
} from "./lib/b4-ddl-coordinator.mjs";
import { consistentAllocatedBytes } from "./lib/b4-storage-measurement.mjs";
const root = resolve(".runtime", `b4-ddl-php-${randomUUID()}`),
  data = resolve(root, "data");
mkdirSync(data, { recursive: true });
const free = () => {
  const s = statfsSync(root);
  return s.bavail * s.bsize;
};
if (free() < 9663676416) throw Error("9GiB required");
const c = {
  id: randomUUID(),
  sha: "c".repeat(64),
  kind: "directed",
  run_root: root,
  stop_file: resolve(root, "stop.json"),
  anchor_free: free(),
  maximum_additional: 209715200,
  historical_floor: 1979215872,
  cumulative_maximum: 2684354560,
};
const control = initializeDdlControl(c, {}),
  channel = issueDdlChannel(c, control, {
    binary: "C:/xampp/php/php.exe",
    units: { unit: "a".repeat(64) },
  });
const input = resolve(root, "input.private.json");
writeFileSync(input, JSON.stringify({ ...channel, context: c, data }));
const coordinator = new DdlCoordinator(c, control, {
  checkContext: () => {
    if (existsSync(c.stop_file)) throw Error("Stopped");
  },
  measure: () => ({
    owned: consistentAllocatedBytes(data).bytes,
    free: free(),
    conservative_additional: 20971520,
  }),
  onStop: () => writeFileSync(c.stop_file, "{}"),
}).start();
let result;
try {
  const child = spawn(
    "C:/xampp/php/php.exe",
    ["scripts/test-b4-ddl-php.php", input],
    { windowsHide: true, stdio: ["ignore", "pipe", "pipe"] },
  );
  let output = "",
    errors = "";
  child.stdout.on("data", (b) => (output += b));
  child.stderr.on("data", (b) => (errors += b));
  const code = await new Promise((yes, no) => {
    child.once("error", no);
    child.once("close", yes);
  });
  writeFileSync(resolve(root, "worker.private.log"), errors);
  assert.equal(code, 0);
  assert.equal(JSON.parse(output).protocol_passed, true);
  coordinator.requireHealthyIdle();
  result = {
    passed: true,
    cases: 1,
    sql_fixtures: 0,
    php_node_authenticated_protocol: true,
  };
} catch (error) {
  result = { passed: false, error_class: error.name, message: error.message };
  process.exitCode = 1;
} finally {
  coordinator.close();
  writeFileSync(c.stop_file, "{}");
  writeFileSync(resolve(root, "result.json"), JSON.stringify(result));
}
if (result.passed) {
  const sources = [
    "scripts/lib/b4-ddl-coordinator.mjs",
    "scripts/lib/B4DdlClient.php",
    "scripts/lib/B4Attempt10Fixtures.php",
    "scripts/evaluate-sql.php",
  ];
  const prior = JSON.parse(
    readFileSync(
      ".runtime/b4-ddl-directed-985e51ae-e49b-4cf2-bee8-324f14e9ceba/result.json",
    ),
  );
  assert.equal(prior.passed, true);
  assert.equal(prior.cases, 8);
  writeFileSync(
    ".runtime/b4-final-20261226/ddl-coordination-approved-94845.json",
    JSON.stringify(
      {
        passed: true,
        filesystem_cases: 8,
        php_protocol_cases: 1,
        sql_fixtures: 0,
        evidence: [
          root,
          ".runtime/b4-ddl-directed-985e51ae-e49b-4cf2-bee8-324f14e9ceba",
        ],
        source_sha256: Object.fromEntries(
          sources.map((p) => [
            p,
            createHash("sha256").update(readFileSync(p)).digest("hex"),
          ]),
        ),
      },
      null,
      2,
    ),
    { flag: "wx" },
  );
}
console.log(JSON.stringify({ ...result, root }));
