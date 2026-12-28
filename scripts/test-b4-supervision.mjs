import assert from "node:assert/strict";
import { randomUUID, createHash } from "node:crypto";
import { mkdirSync, writeFileSync, readFileSync, existsSync } from "node:fs";
import { resolve } from "node:path";
import { pathToFileURL } from "node:url";
import { spawnSync } from "node:child_process";
import {
  assertSupervised,
  supervisionEnvironment,
} from "./lib/b4-supervision.mjs";

const root = resolve(import.meta.dirname, "..");
const dir = resolve(root, ".runtime/b4-final-20261226/supervision");
mkdirSync(dir, { recursive: true });
const php = "C:/xampp/php/php.exe";
const results = [];
function context() {
  const id = randomUUID(),
    file = resolve(dir, `attempt9-${id}.json`);
  const c = {
    version: 1,
    attempt: 9,
    id,
    kind: "directed",
    stop_file: resolve(dir, `attempt9-${id}.stop.json`),
  };
  const bytes = JSON.stringify(c);
  writeFileSync(file, bytes, { flag: "wx" });
  return {
    c,
    env: {
      ...process.env,
      NEXORA_B4_ATTEMPT: "9",
      NEXORA_B4_SUPERVISION_ID: id,
      NEXORA_B4_SUPERVISION_FILE: file,
      NEXORA_B4_SUPERVISION_SHA256: createHash("sha256")
        .update(bytes)
        .digest("hex"),
    },
  };
}
const phpProbe = `require $argv[1].'/scripts/lib/B4Supervision.php'; try { $c=B4Supervision::assertRunning('directed-php'); echo json_encode(['id'=>$c['id']]); } catch(Throwable $e) { fwrite(STDERR,$e->getMessage()); exit(12); }`;
function check(name, test) {
  test();
  results.push({ name, passed: true });
}
function bothRejected(env) {
  assert.throws(() => assertSupervised("directed-invalid", env));
  assert.notEqual(
    spawnSync(php, ["-r", phpProbe, root], {
      env,
      encoding: "utf8",
      windowsHide: true,
    }).status,
    0,
  );
}
check("historical_signal_is_preserved_and_does_not_stop_new_context", () => {
  const old = resolve(root, ".runtime/b4-final-20261226/stop.json");
  assert.ok(existsSync(old));
  const digest = createHash("sha256").update(readFileSync(old)).digest("hex");
  const { c, env } = context();
  assert.equal(assertSupervised("directed-node", env).id, c.id);
  const reply = spawnSync(php, ["-r", phpProbe, root], {
    env,
    encoding: "utf8",
    windowsHide: true,
  });
  assert.equal(reply.status, 0, reply.stderr);
  assert.equal(JSON.parse(reply.stdout).id, c.id);
  assert.equal(
    createHash("sha256").update(readFileSync(old)).digest("hex"),
    digest,
  );
});
check("active_signal_stops_node_and_php", () => {
  const { c, env } = context();
  writeFileSync(
    c.stop_file,
    JSON.stringify({ id: c.id, attempt: 9, reason: "directed cancellation" }),
    { flag: "wx" },
  );
  bothRejected(env);
});
for (const kind of [
  "absent_path",
  "incorrect_path",
  "other_attempt",
  "other_identity",
  "wrong_hash",
  "missing_id",
]) {
  check(kind + "_fails_closed_in_both_languages", () => {
    const { env } = context();
    if (kind === "absent_path") delete env.NEXORA_B4_SUPERVISION_FILE;
    if (kind === "incorrect_path")
      env.NEXORA_B4_SUPERVISION_FILE = resolve(
        root,
        ".runtime/b4-final-20261226/stop.json",
      );
    if (kind === "other_attempt") env.NEXORA_B4_ATTEMPT = "8";
    if (kind === "other_identity") env.NEXORA_B4_SUPERVISION_ID = randomUUID();
    if (kind === "wrong_hash")
      env.NEXORA_B4_SUPERVISION_SHA256 = "0".repeat(64);
    if (kind === "missing_id") delete env.NEXORA_B4_SUPERVISION_ID;
    bothRejected(env);
  });
}
check("foreign_signal_is_not_ignored", () => {
  const { c, env } = context();
  writeFileSync(
    c.stop_file,
    JSON.stringify({ id: randomUUID(), attempt: 8, reason: "foreign" }),
    { flag: "wx" },
  );
  bothRejected(env);
});
check("isolated_node_to_php_child_keeps_same_identity", () => {
  const { c, env } = context();
  const module = pathToFileURL(
    resolve(root, "scripts/lib/b4-supervision.mjs"),
  ).href;
  const code = `import {assertSupervised,supervisionEnvironment} from ${JSON.stringify(module)}; import {spawnSync} from 'node:child_process'; assertSupervised('directed-isolated-node'); const child=spawnSync(${JSON.stringify(php)},['-r',${JSON.stringify(phpProbe)},${JSON.stringify(root)}],{env:{SystemRoot:process.env.SystemRoot,WINDIR:process.env.WINDIR,...supervisionEnvironment()},encoding:'utf8',windowsHide:true}); if(child.status!==0)throw Error(child.stderr); console.log(child.stdout);`;
  const result = spawnSync(
    process.execPath,
    ["--input-type=module", "-e", code],
    { env, encoding: "utf8", windowsHide: true },
  );
  assert.equal(result.status, 0, result.stderr);
  assert.equal(JSON.parse(result.stdout).id, c.id);
});
check(
  "financial_storage_predicate_keeps_physical_and_cumulative_limits",
  () => {
    const code = `require $argv[1].'/scripts/lib/B4Supervision.php'; $b=['retained_consumption_floor_bytes'=>1616547840,'supervision_consumption_floor_bytes'=>1616547840,'supervision_anchor_free_bytes'=>10737418240,'attempt8_consumption_floor_bytes'=>1473024000,'attempt8_anchor_free_bytes'=>10937184256,'budget_anchor_free_bytes'=>9797193728,'continuation_owned_allocated_bytes'=>1428742144,'continuation_anchor_free_bytes'=>9002143744,'maximum_additional_bytes'=>2147483648,'minimum_free_bytes'=>8589934592]; if(!B4Supervision::storageAllowed($b,10737418240)||B4Supervision::storageAllowed($b,8589934591))exit(1); $b['retained_consumption_floor_bytes']=2147483649;if(B4Supervision::storageAllowed($b,12000000000))exit(2);echo 'kept';`;
    const reply = spawnSync(php, ["-r", code, root], {
      encoding: "utf8",
      windowsHide: true,
    });
    assert.equal(reply.status, 0, reply.stderr);
  },
);
check("active_cancellation_preserves_primary_and_drains_owned_process", () => {
  const { c, env } = context();
  const module = pathToFileURL(
    resolve(root, "scripts/lib/b4-supervision.mjs"),
  ).href;
  const receipt = resolve(dir, `attempt9-${c.id}.drain.json`);
  const childCode = `import {assertSupervised} from ${JSON.stringify(module)};import {writeFileSync} from 'node:fs';assertSupervised('directed-owned-child');console.log(JSON.stringify({ready:true,pid:process.pid}));process.stdin.resume();process.stdin.on('data',b=>{if(b.toString().trim()==='stop'){writeFileSync(${JSON.stringify(receipt)},JSON.stringify({pid:process.pid,orderly:true,workers:0}));process.exit(0);}});`;
  const code = `require $argv[1].'/backend/vendor/autoload.php';require $argv[1].'/scripts/lib/B4Supervision.php';$p=new Symfony\\Component\\Process\\Process([$argv[2],'--input-type=module','-e',$argv[3]]);$i=new Symfony\\Component\\Process\\InputStream;$p->setInput($i)->setTimeout(10)->start();$until=hrtime(true)+5e9;while(!str_contains($p->getOutput(),'ready')){if(hrtime(true)>$until)throw new RuntimeException('readiness');usleep(10000);}file_put_contents($argv[4],json_encode(['id'=>getenv('NEXORA_B4_SUPERVISION_ID'),'attempt'=>9,'reason'=>'directed cancel']));try{B4Supervision::assertRunning('directed-cancel');throw new RuntimeException('cancel ignored');}catch(Throwable $original){$primary=$original;}$notes=[];Tests\\Support\\MonotonicProcessDrain::cleanup($primary,['secondary'=>fn()=>throw new RuntimeException('secondary drain error'),'owned'=>fn()=>Tests\\Support\\MonotonicProcessDrain::stop($p,$i,$argv[5],10)],function($n,$e)use(&$notes){$notes[]=$e->getMessage();});if(!str_contains($primary->getMessage(),'directed cancel')||$p->isRunning()||!$p->isSuccessful()||$notes!==['secondary drain error'])throw new RuntimeException('primary/drain invariant');echo 'preserved';`;
  const reply = spawnSync(
    php,
    ["-r", code, root, process.execPath, childCode, c.stop_file, receipt],
    { env, encoding: "utf8", windowsHide: true, timeout: 20000 },
  );
  assert.equal(reply.status, 0, reply.stderr);
  assert.equal(JSON.parse(readFileSync(receipt)).orderly, true);
});
const result = {
  passed: true,
  checks: results,
  sql_executed: false,
  fixtures_created: 0,
  historical_signals_unchanged: true,
};
writeFileSync(
  resolve(root, ".runtime/b4-final-20261226/supervision-directed-result.json"),
  JSON.stringify(result, null, 2),
);
console.log(JSON.stringify(result));
