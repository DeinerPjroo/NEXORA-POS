// No SQL/services: binds the explicitly authorized profile to existing guards.
import fs from 'node:fs';
import {resolve} from 'node:path';
import {createHash,randomUUID} from 'node:crypto';
import {execFileSync} from 'node:child_process';
import assert from 'node:assert/strict';
import {TaskBudget} from './lib/b4-task-budget.mjs';
import {approvedHistory,readSafePointBudget} from './lib/b4-safe-point-supervisor.mjs';
import {codeReuseApproval} from '../local-server/activate-code.mjs';

const base=resolve('.runtime/b4-final-20261226');
const p=JSON.parse(fs.readFileSync(resolve(base,'final-integration-budget-83547469.private.json')));
const ledger=new TaskBudget(p.root,p.header_sha256),sha=b=>createHash('sha256').update(b).digest('hex');
const output=resolve(p.root,'prerequisites-83547469.json');
assert(!fs.existsSync(output),'Prerequisite checks already recorded; reuse evidence');
const budget=ledger.read();
assert.equal(budget.header.floor,3604447232);assert.equal(budget.header.cap,419430400);assert.equal(budget.header.global,4026531840);
ledger.admit('integration-83547469',budget.leases['integration-83547469'].observed,Math.max(0,22*1048576-budget.leases['integration-83547469'].observed));
const current=ledger.observe('integration-83547469',22*1048576);
const dir=resolve(p.root,'profile-checks-'+randomUUID());fs.mkdirSync(dir);
const c={id:'unit-profile-83547469',sha:'1'.repeat(64),run_root:dir,authorization:'83547469-integral10',approval:'83547469',kind:'integrated',coordination_version:10,storage_policy_version:2,historical_floor:3604447232,maximum_additional:419430400,cumulative_maximum:4026531840,task_budget_root:p.root,task_budget_sha256:p.header_sha256,task_budget_lease:'integration-83547469'};
const snapshot=ledger.sealSnapshot({id:c.id,context_sha:c.sha,policy_version:2,measurement_complete:true,at:new Date().toISOString(),sequence:1,inventory_at:Date.now(),free:fs.statfsSync('.').bavail*fs.statfsSync('.').bsize,owned:0,reserve:20971520,conservative_additional:22*1048576,cumulative_conservative:current.header.floor+current.committed,global_variation_charged:false,task_budget_header:p.header_sha256,task_charged:current.charged,task_committed:current.committed,task_available:current.header.cap-current.committed},current);
// This unit identifier cannot pass attempt10Context or enable any SQL/finance.
fs.writeFileSync(resolve(dir,'storage-latest.json'),JSON.stringify(snapshot),{flag:'wx'});
assert.equal(approvedHistory(c),3604447232);
assert.throws(()=>approvedHistory({...c,historical_floor:3179102208}));
assert.equal(readSafePointBudget(c).conservative_additional,22*1048576);
const php=String.raw`require getcwd().'/scripts/lib/B4OwnedStoragePolicy.php';require getcwd().'/scripts/lib/B4DdlClient.php';$i=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);$c=$i['context'];$s=$i['snapshot'];$free=(int)disk_free_space(getcwd());$r=[];$r['coherent_profile']=B4OwnedStoragePolicy::readAndValidate($c,$free)===23068672;foreach(['approval'=>'275db048','task_budget_lease'=>'integration-final','historical_floor'=>3179102208,'maximum_additional'=>262144000,'cumulative_maximum'=>3758096384,'coordination_version'=>9]as$k=>$v){$bad=$c;$bad[$k]=$v;try{B4OwnedStoragePolicy::readAndValidate($bad,$free);$r['reject_'.$k]=false;}catch(B4StorageReadException $e){$r['reject_'.$k]=in_array($e->reason,['STORAGE_IDENTITY'],true);}}foreach(['provider','migrator']as$kind){B4DdlClient::assertAuthorized($c,$kind);$r['DDL_'.$kind]=true;}$bad=$c;$bad['approval']='275db048';try{B4DdlClient::assertAuthorized($bad,'provider');$r['DDL_wrong_approval']=false;}catch(LogicException $e){$r['DDL_wrong_approval']=true;}try{B4DdlClient::assertAuthorized($c,'other');$r['DDL_wrong_kind']=false;}catch(LogicException $e){$r['DDL_wrong_kind']=true;}echo json_encode($r,JSON_THROW_ON_ERROR);`;
const checks=JSON.parse(execFileSync('C:/xampp/php/php.exe',['-r',php],{input:JSON.stringify({context:c,snapshot}),encoding:'utf8',windowsHide:true,timeout:10000}));
assert(Object.values(checks).every(v=>v===true),JSON.stringify(checks));
const reused=[];
for(const rel of ['tests-4463ee20-4540-47cf-9046-605636127d9b','additional-2d99be6c-517d-4715-9ff9-3a018cb62db0']){
 const resultFile=resolve(p.previous.previous.root,rel,'result.json'),result=JSON.parse(fs.readFileSync(resultFile));assert(result.passed);
 for(const[file,hash]of Object.entries(result.source_sha256)){
  const baseline=execFileSync('git',['show','1d1c3b8:'+file],{windowsHide:true,maxBuffer:2097152});
  const worktreeCRLF=Buffer.from(baseline.toString('utf8').replace(/\r?\n/g,'\r\n'));
  assert([sha(baseline),sha(worktreeCRLF)].includes(hash),'Approved baseline changed: '+file);
 }
 reused.push({cases:result.cases,result_sha256:sha(fs.readFileSync(resultFile)),baseline:'1d1c3b8',new_profile_checks_separate:true});
}
const sources=[...new Set([
 'scripts/b4-attempt10-prepare.mjs','scripts/b4-attempt10-runner.mjs','scripts/b4-final-stabilize.mjs','scripts/check-b4-final-profile.mjs',
 'scripts/lib/b4-attempt10.mjs','scripts/lib/B4Attempt10.php','scripts/lib/b4-safe-point-supervisor.mjs','scripts/lib/B4OwnedStoragePolicy.php','scripts/lib/B4DdlClient.php',
 'scripts/lib/b4-task-budget.mjs','scripts/lib/B4TaskBudget.php','local-server/install.mjs','local-server/activate-code.mjs','local-server/application.php','local-server/identity-entry.php','local-server/lab-http.php','local-server/supervisor.mjs',
 'scripts/lib/b4-preparation-flow.mjs','scripts/lib/b4-preparation-contracts.mjs','scripts/lib/B4MigrationPreparation.php','scripts/lib/B4Attempt10Fixtures.php','scripts/evaluate-sql.php','local-server/contract.mjs','local-server/lab-tls-check.mjs',
 'scripts/lib/b4-continuity-lease.mjs','scripts/lib/B4ContinuityLease.php','scripts/b4-continuity-lease.ps1','scripts/b4-continuity-launch.ps1'
])];
const proof={passed:true,authorization:'83547469',new_profile_cases:3+Object.keys(checks).length,checks,sql_fixtures:0,sql_connections:0,services:0,baseline_reused:reused,reader_algorithm_unchanged:true,cap:419430400,floor:3604447232,global:4026531840,artifact_sha:codeReuseApproval().artifact,source_sha256:Object.fromEntries(sources.map(f=>[f,sha(fs.readFileSync(f))]))};
fs.writeFileSync(output,JSON.stringify(proof,null,2),{flag:'wx'});
console.log(JSON.stringify({passed:true,new_profile_cases:proof.new_profile_cases,reused_cases:reused.reduce((n,r)=>n+r.cases,0),new_SQL:0,services:0}));
