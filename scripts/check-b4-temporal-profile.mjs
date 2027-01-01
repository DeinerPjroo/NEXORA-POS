// Directed infrastructure-only checks. No SQL, Laravel runtime or browser.
import fs from 'node:fs';
import {resolve} from 'node:path';
import {randomUUID,createHash} from 'node:crypto';
import {execFileSync} from 'node:child_process';
import assert from 'node:assert/strict';
import {TaskBudget} from './lib/b4-task-budget.mjs';
import {infrastructurePolicy as policy,infrastructurePolicySha,timingProfile,infrastructureLeaseMs,remainingInfrastructureMs,requireRemainingTime} from './lib/b4-infrastructure-time.mjs';
import {ContinuityLease,createContinuityKey,assertContinuityLease,admitInfrastructureTime} from './lib/b4-continuity-lease.mjs';
import {approvedHistory,readSafePointBudget} from './lib/b4-safe-point-supervisor.mjs';
import {codeReuseApproval} from '../local-server/activate-code.mjs';
import {requirePowerOnline} from './lib/b4-power-preflight.mjs';
const sha=b=>createHash('sha256').update(b).digest('hex');
const base=resolve('.runtime/b4-final-20261226'),p=JSON.parse(fs.readFileSync(resolve(base,'temporal-080c-budget.private.json'))),budget=new TaskBudget(p.root,p.header_sha256);
const state=budget.read();assert.equal(state.header.floor,4971790336);assert.equal(state.header.cap,478150656);assert.equal(state.header.global,5637144576);
budget.admit('timing-080c',state.leases['timing-080c'].observed,8*1024**2);
budget.reserve('integration-080c',461373440);
const folder=resolve(p.root,'time-checks-'+randomUUID().slice(0,8));fs.mkdirSync(folder);
const checks=[];const check=(name,fn)=>{fn();checks.push(name);};
const c={...policy.profile,infrastructure_time_sha256:infrastructurePolicySha,task_budget_sha256:p.header_sha256,task_budget_root:p.root,id:'unit-time-'+randomUUID(),sha:'1'.repeat(64),run_root:folder,storage_policy_version:2};
const pureReport=resolve(p.root,'time-pure-080c.json');
const prior=fs.existsSync(pureReport)?JSON.parse(fs.readFileSync(pureReport)):null;
if(prior){
 const self=fs.readFileSync(import.meta.filename,'utf8'),begin=self.indexOf('\nconst php=String.raw')+1,end=self.indexOf('\n}\nrequirePowerOnline();',begin);
 if(begin<1||end<begin||!prior.passed||prior.case_count!==19||sha(self.slice(begin,end))!==prior.pure_block_sha256)throw Error('Pure test source receipt changed');
 for(const [path,digest]of Object.entries(prior.source_sha256))assert.equal(sha(fs.readFileSync(path)),digest,path);
 checks.push(...prior.checks);
} else {
const php=String.raw`require getcwd().'/scripts/lib/B4InfrastructureTime.php';$i=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);try{$c=$i['context'];$p=B4InfrastructureTime::policy();$out=['valid'=>B4InfrastructureTime::profile($c),'prepare'=>B4InfrastructureTime::leaseMs($c,'prepare'),'integral'=>B4InfrastructureTime::leaseMs($c,'integral'),'child'=>$p['integral_child_ms'],'financial'=>$p['financial_authority_ms_unchanged']];if(isset($i['cfg']))$out['remaining']=B4InfrastructureTime::remainingMs($c,$i['cfg'],(int)$i['now']);echo json_encode($out,JSON_THROW_ON_ERROR);}catch(Throwable $e){echo json_encode(['rejected'=>true,'class'=>get_class($e)]);}`;
const ask=(context,extra={})=>JSON.parse(execFileSync('C:/xampp/php/php.exe',['-r',php],{input:JSON.stringify({context,...extra}),encoding:'utf8',windowsHide:true,timeout:10000}));
check('Node/PHP prepare1800 integral1800 child1500 financial900',()=>{assert(timingProfile(c));assert.equal(infrastructureLeaseMs(c,'prepare'),1800000);assert.equal(infrastructureLeaseMs(c,'integral'),1800000);assert.deepEqual(ask(c),{valid:true,prepare:1800000,integral:1800000,child:1500000,financial:900000});});
for(const [key,value]of Object.entries({...policy.profile,infrastructure_time_sha256:infrastructurePolicySha,task_budget_sha256:p.header_sha256})){if(key==='authorization')continue;check('reject changed '+key,()=>{const bad={...c,[key]:typeof value==='number'?value+1:'altered'};assert.throws(()=>timingProfile(bad));assert.equal(ask(bad).rejected,true);});}
check('legacy infrastructure unchanged',()=>{assert.equal(infrastructureLeaseMs({authorization:'legacy'},'prepare'),900000);assert.equal(infrastructureLeaseMs({authorization:'legacy'},'integral'),1500000);assert.equal(ask({authorization:'legacy'}).valid,false);});
const cfg={phase:'prepare',lease_ms:1800000,time_policy_sha256:infrastructurePolicySha,started_mono_ns:'1000000000'};
check('remaining Node/PHP coherent',()=>{const now=1000000000n+1234000000n;const a=remainingInfrastructureMs(c,cfg,now);assert.equal(a,1798766);assert.equal(ask(c,{cfg,now:now.toString()}).remaining,a);});
check('expired duration simulation rejected Node/PHP',()=>{const now=1000000000n+1800000000001n;assert.throws(()=>remainingInfrastructureMs(c,cfg,now));assert.equal(ask(c,{cfg,now:now.toString()}).rejected,true);});
check('future monotonic reference rejected',()=>assert.throws(()=>remainingInfrastructureMs(c,cfg,999999999n)));
check('residual admission refuses child plus drain beyond parent',()=>{assert.throws(()=>requireRemainingTime(1649999,1650000,'child'));assert.equal(requireRemainingTime(1650000,1650000,'child').remaining_ms,1650000);assert(1770000<=policy.prepare_ms);assert(120000+policy.integral_child_ms+150000<=policy.integral_ms);});
check('commercial/helper/authority remain600/720/900',()=>assert.deepEqual([policy.contract_ms_unchanged,policy.financial_helper_ms_unchanged,policy.financial_authority_ms_unchanged],[600000,720000,900000]));
const expiry=performance.now()+25;await new Promise(r=>setTimeout(r,40));check('real elapsed deadline rejected',()=>assert.throws(()=>requireRemainingTime(expiry-performance.now(),0,'real elapsed')));
const snapState=budget.read();const snap=budget.sealSnapshot({id:c.id,context_sha:c.sha,policy_version:2,measurement_complete:true,at:new Date().toISOString(),sequence:1,inventory_at:Date.now(),free:fs.statfsSync('.').bavail*fs.statfsSync('.').bsize,owned:0,reserve:20971520,conservative_additional:23068672,cumulative_conservative:snapState.header.floor+snapState.committed,global_variation_charged:false,task_budget_header:p.header_sha256,task_charged:snapState.charged,task_committed:snapState.committed,task_available:snapState.header.cap-snapState.committed},snapState);fs.writeFileSync(resolve(folder,'storage-latest.json'),JSON.stringify(snap),{flag:'wx'});
check('new budget profile admitted Node',()=>{assert.equal(approvedHistory(c),4971790336);assert.equal(readSafePointBudget(c).conservative_additional,23068672);});
const storagePhp=String.raw`require getcwd().'/scripts/lib/B4OwnedStoragePolicy.php';require getcwd().'/scripts/lib/B4DdlClient.php';$c=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);$n=B4OwnedStoragePolicy::validate(json_decode(file_get_contents($c['run_root'].'/storage-latest.json'),true),$c,(int)disk_free_space(getcwd()));B4DdlClient::assertAuthorized($c,'provider');B4DdlClient::assertAuthorized($c,'migrator');echo $n;`;
check('pure budget and DDL profile validation PHP without SQL',()=>assert.equal(execFileSync('C:/xampp/php/php.exe',['-r',storagePhp],{input:JSON.stringify(c),encoding:'utf8',windowsHide:true,timeout:10000}).trim(),'23068672'));

}
requirePowerOnline();
const native=[];
for(const phase of ['prepare','integral']){
 const root=resolve(folder,'native-'+phase);fs.mkdirSync(root);const v={...c,id:randomUUID(),run_root:root,stop_file:resolve(root,'STOP.json'),continuity_required:true,continuity_key_sha256:createContinuityKey(root)};
 const file=resolve(root,'context.private.json');fs.writeFileSync(file,JSON.stringify(v),{flag:'wx'});v.file=file;v.sha=sha(fs.readFileSync(file));
 let first=null;const lease=new ContinuityLease(v,phase,{requireAC:true,fail:e=>{first??=e.code??e.name;}});
 try{
  await lease.start();assert(assertContinuityLease(v).infrastructure_remaining_ms>1700000);assert(admitInfrastructureTime(v,1650000,'native residual'));
  const code=String.raw`require getcwd().'/scripts/lib/B4ContinuityLease.php';$c=json_decode(stream_get_contents(STDIN),true);echo json_encode(B4ContinuityLease::assertRunning($c));`;
  const live=JSON.parse(execFileSync('C:/xampp/php/php.exe',['-r',code],{input:JSON.stringify(v),encoding:'utf8',windowsHide:true,timeout:10000}));assert(live.infrastructure_remaining_ms>1700000);
  if(phase==='integral'){
   fs.renameSync(lease.cfg.worker_file,lease.cfg.worker_file+'.retained');assert.throws(()=>assertContinuityLease(v));
   fs.writeFileSync(v.stop_file,JSON.stringify({id:v.id,attempt:10,reason:'directed_communication_stop'}),{flag:'wx'});assert.throws(()=>assertContinuityLease(v));
  }
 }finally{const ended=await lease.close();assert(ended.released&&!ended.power_request);native.push({phase,released:ended.released,power_request:ended.power_request,state:ended.state,first});}
 checks.push('native '+phase+' Node/PHP/PowerShell1800 and drain');
}
const oldFlow=fs.readFileSync(resolve(base,'flow-approved-2c8.json'));const flow=JSON.parse(oldFlow);for(const [path,digest]of Object.entries(flow.source_sha256)){if(['scripts/lib/b4-preparation-flow.mjs','scripts/lib/b4-preparation-contracts.mjs','scripts/lib/B4MigrationPreparation.php','scripts/evaluate-sql.php','local-server/contract.mjs','local-server/lab-tls-check.mjs'].includes(path))assert.equal(sha(fs.readFileSync(path)),digest,path);}
const sources=['scripts/check-b4-temporal-profile.mjs','scripts/lib/b4-infrastructure-time.json','scripts/lib/b4-infrastructure-time.mjs','scripts/lib/B4InfrastructureTime.php','scripts/lib/b4-continuity-lease.mjs','scripts/lib/B4ContinuityLease.php','scripts/b4-continuity-lease.ps1','scripts/b4-continuity-launch.ps1','scripts/lib/B4Attempt10Fixtures.php','scripts/lib/B4Attempt10.php','scripts/lib/B4DdlClient.php','scripts/lib/B4OwnedStoragePolicy.php','scripts/lib/b4-attempt10.mjs','scripts/lib/b4-safe-point-supervisor.mjs','scripts/b4-attempt10-prepare.mjs','scripts/b4-attempt10-runner.mjs','scripts/b4-final-stabilize.mjs','local-server/install.mjs','local-server/new-private-directory.mjs','backend/tests/Feature/LocalCommercialRuntimeTest.php'];
const proof={passed:true,authorization:'080c1c51',new_profile_cases:checks.length,checks,native,sql_fixtures:0,sql_connections:0,services:0,isolated_Firefox_repeated:false,cap:461373440,floor:4971790336,global:5637144576,artifact_sha:codeReuseApproval().artifact,old_flow_evidence_sha256:sha(oldFlow),source_sha256:Object.fromEntries(sources.map(f=>[f,sha(fs.readFileSync(f))]))};fs.writeFileSync(resolve(p.root,'prerequisites-080c.json'),JSON.stringify(proof,null,2),{flag:'wx'});console.log(JSON.stringify({passed:true,cases:checks.length,native,SQL:0,Firefox:0}));
