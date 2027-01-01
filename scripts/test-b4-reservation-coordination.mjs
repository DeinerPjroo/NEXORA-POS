// File-only tests. The external work/latency boundaries are controlled; SQL,
// browsers and operational grants are never started by this program.
import fs from 'node:fs';
import {resolve} from 'node:path';
import {pathToFileURL} from 'node:url';
import {createHash,randomUUID,randomBytes} from 'node:crypto';
import {execFileSync,spawn} from 'node:child_process';
import assert from 'node:assert/strict';
import {SafePointSupervisor,SAFE_RESERVE,SNAPSHOT_AGE_MS} from './lib/b4-safe-point-supervisor.mjs';
import {fullInventory,requireFreshInventory} from './lib/b4-safe-point-inventory.mjs';
import {TaskBudget} from './lib/b4-task-budget.mjs';

const ROOT=resolve('.'),BASE=resolve('.runtime/b4-final-20261226');
const pointer=JSON.parse(fs.readFileSync(resolve(BASE,'firefox-inventory-fix-budget.private.json')));
const ledger=new TaskBudget(pointer.root,pointer.header_sha256),initial=ledger.read();
assert.equal(initial.header.floor,4023877632);assert.equal(initial.header.cap,33554432);assert.equal(initial.header.global,4294967296);
ledger.admit('directed-fix',initial.leases['directed-fix'].observed,Math.max(0,24*1048576-initial.leases['directed-fix'].observed));
ledger.observe('directed-fix',24*1048576);
const root=resolve(pointer.root,'tests-'+randomUUID().slice(0,8));fs.mkdirSync(root);
const hash=b=>createHash('sha256').update(b).digest('hex');
const wait=(ms,signal)=>new Promise((yes,no)=>{
 if(signal?.aborted)return no(signal.reason);
 const done=()=>{clearTimeout(timer);signal?.removeEventListener('abort',abort);yes();};
 const abort=()=>{clearTimeout(timer);signal.removeEventListener('abort',abort);no(signal.reason);};
 const timer=setTimeout(done,ms);signal?.addEventListener('abort',abort,{once:true});
});
const results=[];
const scope="if(c.authorization==='firefox-inventory-20261231-no-sql' && c.kind==='directed' && c.purpose==='reservation_coordination_without_sql' && c.id?.startsWith('unit-') && c.historical_floor===4023877632 && c.maximum_additional===33554432 && c.cumulative_maximum===4294967296)return 4023877632;";
const original=execFileSync('git',['show','dff47ca:scripts/lib/b4-safe-point-supervisor.mjs']);
// Only import resolution and nonoperational context admission are adapted.
// The archived reservation/refresh/freshness implementation remains unchanged.
const archived=original.toString('utf8').replace('export function approvedHistory(c) {','export function approvedHistory(c) {\n'+scope).replace(/from (["'])(\.[^"']+)\1/g,(_m,_q,p)=>'from '+JSON.stringify(pathToFileURL(resolve('scripts/lib',p)).href));
const beforeFile=resolve(root,'before-supervisor.mjs');fs.writeFileSync(beforeFile,archived,{flag:'wx'});
const Before=(await import(pathToFileURL(beforeFile))).SafePointSupervisor;

function fixture(name,Class=SafePointSupervisor){
 const dir=resolve(root,name+'-'+randomUUID().slice(0,8));fs.mkdirSync(dir);fs.mkdirSync(resolve(dir,'owned'));fs.mkdirSync(resolve(dir,'source'));fs.writeFileSync(resolve(dir,'source/a'),'same');
 const c={id:'unit-'+randomUUID(),sha:randomBytes(32).toString('hex'),kind:'directed',purpose:'reservation_coordination_without_sql',authorization:'firefox-inventory-20261231-no-sql',historical_floor:4023877632,maximum_additional:33554432,cumulative_maximum:4294967296,storage_policy_version:2,run_root:resolve(dir,'owned'),stop_file:resolve(dir,'STOP'),continuity_required:false};
 const d={version:2,id:c.id,history:c.historical_floor,reserve:SAFE_RESERVE,preparation_allowance:1048576,baseline_groups:[{name:'source',roots:[resolve(dir,'source')]}],extra_roots:[],watched_parents:[]};
 const df=resolve(dir,'descriptor.json'),bytes=JSON.stringify(d);fs.writeFileSync(df,bytes);
 let failure=null;const service=new Class(c,{root:ROOT,descriptor:df,descriptorSha:hash(bytes),checkContext:()=>{if(fs.existsSync(c.stop_file))throw Object.assign(Error('Unit STOP'),{code:'INVENTORY_STOP'});},fail:e=>{failure??=e;if(!fs.existsSync(c.stop_file))fs.writeFileSync(c.stop_file,e.code??'STOP');}});
 return {dir,c,service,get failure(){return failure;}};
}
async function setup(f){await f.service.baseline();f.service.start();return f;}
async function drain(f){try{await f.service.drain();}catch{};assert(!f.service.capacityOperation);assert(!f.service.pending);}
function delayedBoundary(f,predicate,milliseconds){
 const real=f.service.inventory.bind(f.service);
 f.service.inventory=async(name,paths,exclude)=>predicate(name)?fullInventory(paths,{assertLive:()=>f.service.scanLive(),exclude,onScan:()=>wait(milliseconds)}):real(name,paths,exclude);
}
async function record(name,run){const started=performance.now();const details=await run();const row={name,passed:true,elapsed_ms:performance.now()-started,...details};results.push(row);fs.writeFileSync(resolve(root,'partial-results.json'),JSON.stringify(results,null,2));console.log(JSON.stringify({case:name,passed:true}));}
const capacity=f=>({name:'equivalent-Firefox',bytes:1048576,admit:before=>{assert(before.measurement_complete);requireFreshInventory({complete:true,at:before.inventory_at},{maxAgeMs:10000,reservation:SAFE_RESERVE,requiredBytes:SAFE_RESERVE});}});
try{
 await record('before_real_8s_operation_then_2_2s_refresh',async()=>{
  const f=await setup(fixture('before',Before));const before=f.service.last;
  f.service.reserved=true;await wait(7942);delayedBoundary(f,n=>n==='source',1100);f.service.reserved=false;
  try{await assert.rejects(f.service.refresh(Date.now()));assert.equal(f.failure?.code,'INVENTORY_STALE');return {old_checkpoint_age_ms:Date.now()-before.inventory_at,first_error:f.failure.code,source_sha256:hash(original),adapter:'import paths and fresh file-only authorization only'};}finally{await drain(f);}
 });
 await record('after_8s_operation_proactive_and_continuous_refresh',async()=>{
  const f=await setup(fixture('after')),before=f.service.last.sequence;let maxAge=0,startedWithSequence;
  delayedBoundary(f,n=>n==='source',1100);
  const timer=setInterval(()=>{maxAge=Math.max(maxAge,Date.now()-f.service.last.inventory_at);},25);
  try{await f.service.withCapacityReservation(capacity(f),async signal=>{startedWithSequence=f.service.last.sequence;assert(startedWithSequence>before);await wait(8000,signal);});assert(!f.failure);assert(maxAge<10000);assert(f.service.last.sequence>startedWithSequence);return {proactive_refresh:true,max_age_ms:maxAge,final_sequence:f.service.last.sequence};}finally{clearInterval(timer);await drain(f);}
 });
 await record('operation_longer_than_10s_with_valid_complete_inventories',async()=>{
  const f=await setup(fixture('long'));let maxAge=0;const timer=setInterval(()=>{maxAge=Math.max(maxAge,Date.now()-f.service.last.inventory_at);},25);
  try{await f.service.withCapacityReservation(capacity(f),s=>wait(11200,s));assert(!f.failure&&maxAge<10000);return {operation_ms:11200,max_age_ms:maxAge,sequence:f.service.last.sequence};}finally{clearInterval(timer);await drain(f);}
 });
 await record('concurrent_file_changes_require_complete_rescan',async()=>{
  const f=await setup(fixture('concurrent')),native=f.service.inventory.bind(f.service);let injected=false,maxScans=0;
  f.service.inventory=async(name,paths,exclude)=>{if(name!=='owned'||!f.service.capacityOperation)return native(name,paths,exclude);const snapshot=await fullInventory(paths,{assertLive:()=>f.service.scanLive(),exclude,onScan:n=>{if(n===1&&!injected){injected=true;fs.writeFileSync(resolve(f.c.run_root,'created-during-scan'),'new');}}});maxScans=Math.max(maxScans,snapshot.scans);return snapshot;};
  try{await f.service.withCapacityReservation(capacity(f),s=>wait(1300,s));assert(injected&&maxScans>=3);assert(f.service.last.measurement_complete);return {rescans:maxScans};}finally{await drain(f);}
 });
 await record('slow_refresh_over_5s_rejected_without_new_checkpoint',async()=>{
  const f=await setup(fixture('slow'));let runStarted=false;
  try{await assert.rejects(f.service.withCapacityReservation(capacity(f),async signal=>{runStarted=true;delayedBoundary(f,n=>n==='owned',2600);await wait(8000,signal);}),e=>e.code==='INVENTORY_DEADLINE');assert(runStarted);assert.equal(f.failure.code,'INVENTORY_DEADLINE');return {first_error:f.failure.code};}finally{await drain(f);}
 });
 await record('incomplete_inventory_fails_closed',async()=>{
  const f=await setup(fixture('incomplete')),native=f.service.inventory.bind(f.service);let captured;
  f.service.inventory=async(name,paths,exclude)=>{if(name!=='owned'||!f.service.capacityOperation)return native(name,paths,exclude);return fullInventory(paths,{assertLive:()=>f.service.scanLive(),exclude,onScan:()=>fs.appendFileSync(resolve(f.c.run_root,'always-growing'),Buffer.alloc(8192))});};
  try{await assert.rejects(f.service.withCapacityReservation(capacity(f),async signal=>{captured=f.service.last.sequence;await wait(3000,signal);}),e=>e.code==='INVENTORY_INCOMPLETE');assert.equal(f.service.last.sequence,captured);return {last_valid_revision:captured,first_error:f.failure.code};}finally{await drain(f);}
 });
 await record('actual_expiry_10s_never_retimestamped',async()=>{
  const f=await setup(fixture('expiry')),snapshot=f.service.last;clearInterval(f.service.timer);
  try{await wait(10200);assert.equal(f.failure?.code,'INVENTORY_STALE');assert.equal(f.service.last.inventory_at,snapshot.inventory_at);return {observed_age_ms:Date.now()-snapshot.inventory_at,timestamp_unchanged:true};}finally{await drain(f);}
 });
 await record('STOP_during_refresh_prevents_publication',async()=>{
  const f=await setup(fixture('stop')),native=f.service.inventory.bind(f.service);let sequence;
  f.service.inventory=async(name,paths,exclude)=>{if(name!=='owned'||!f.service.capacityOperation)return native(name,paths,exclude);return fullInventory(paths,{assertLive:()=>f.service.scanLive(),exclude,onScan:async()=>{fs.writeFileSync(f.c.stop_file,'STOP');await wait(30);}});};
  try{await assert.rejects(f.service.withCapacityReservation(capacity(f),async signal=>{sequence=f.service.last.sequence;await wait(3000,signal);}),e=>e.code==='INVENTORY_STOP');assert.equal(f.service.last.sequence,sequence);return {last_valid_revision:sequence};}finally{await drain(f);}
 });
 await record('real_child_communication_loss_cancels_operation',async()=>{
  const f=await setup(fixture('communication'));let child,closed;
  try{await assert.rejects(f.service.withCapacityReservation(capacity(f),async signal=>{child=spawn(process.execPath,['-e','setTimeout(()=>process.exit(0),200)'],{windowsHide:true,stdio:'ignore'});closed=new Promise((yes,no)=>{child.once('close',yes);child.once('error',no);});f.service.processes.add(child.pid);await wait(3000,signal);}),e=>e.code==='INVENTORY_COMMUNICATION');await closed;return {real_process:true,first_error:f.failure.code};}finally{f.service.processes.clear();await drain(f);}
 });
 await record('capacity_growth_limit_is_independent_of_freshness',async()=>{
  const f=await setup(fixture('capacity'));
  try{await assert.rejects(f.service.withCapacityReservation({...capacity(f),bytes:16384},async signal=>{fs.writeFileSync(resolve(f.c.run_root,'too-big'),Buffer.alloc(65536));await wait(2000,signal);}),e=>e.code==='OWNED_LIMIT');return {first_error:f.failure.code};}finally{await drain(f);}
 });
 await record('drain_waits_for_cancelled_work_and_releases_capacity',async()=>{
  const f=await setup(fixture('drain'));let workDrained=false;
  const promise=f.service.withCapacityReservation(capacity(f),async signal=>{try{await wait(8000,signal);}finally{workDrained=true;}});const observed=promise.catch(e=>e);
  while(!f.service.capacityOperation)await wait(5);await wait(30);await f.service.drain();const failure=await observed;assert(failure instanceof Error);assert(workDrained&&!f.service.capacityOperation&&!f.service.pending);return {work_drained:true,reservation_released:true};
 });
 await record('Node_PHP_checkpoint_journal_HMAC_coherent',async()=>{
  const f=await setup(fixture('coherence'));
  try{await f.service.withCapacityReservation(capacity(f),s=>wait(600,s));const state=ledger.read();const cp=ledger.sealSnapshot({...f.service.last,task_budget_header:pointer.header_sha256,conservative_additional:state.leases['directed-fix'].observed,task_charged:state.charged,task_committed:state.committed,task_available:state.header.cap-state.committed,cumulative_conservative:state.header.floor+state.committed},state);const file=resolve(f.dir,'sealed-unit-checkpoint.json');fs.writeFileSync(file,JSON.stringify(cp));
   const php=String.raw`require getcwd().'/scripts/lib/B4TaskBudget.php';$i=json_decode(stream_get_contents(STDIN),true);$r=new B4TaskBudget($i['root'],$i['sha']);$s=$r->read();$b=json_decode(file_get_contents($i['file']),true);$r->verifySnapshot($b);if($b['task_budget_sequence']!==$s['seq']||$b['task_budget_revision']!==$s['digest']||$b['conservative_additional']!==$s['leases']['directed-fix']['observed']||$b['task_charged']!==$s['charged']||$b['task_committed']!==$s['committed'])throw new RuntimeException('Generation mismatch');$b['owned']++;try{$r->verifySnapshot($b);throw new RuntimeException('Tamper accepted');}catch(RuntimeException $e){if($e->getMessage()==='Tamper accepted')throw $e;}echo json_encode(['coherent'=>true,'tamper_rejected'=>true]);`;
   const result=JSON.parse(execFileSync('C:/xampp/php/php.exe',['-r',php],{input:JSON.stringify({root:pointer.root,sha:pointer.header_sha256,file}),encoding:'utf8',windowsHide:true,timeout:10000}));assert(result.coherent&&result.tamper_rejected);return {real_PHP:true,coherent:true};
  }finally{await drain(f);}
 });
 const report={passed:true,cases:results.length,results,SQL:0,new_SQL_fixtures:0,preparations:0,browsers:0,external_boundaries:'filesystem latency/mutation; controlled cancellable work; real child process',real_operational_acceptance:false,new_test_identities:true,historical_contexts_reopened:false,old_source_sha256:hash(original),source_sha256:Object.fromEntries(['scripts/lib/b4-safe-point-supervisor.mjs','scripts/lib/b4-safe-point-ddl.mjs','scripts/b4-attempt10-prepare.mjs','scripts/test-b4-quiet-guard.mjs','scripts/test-b4-reservation-coordination.mjs'].map(f=>[f,hash(fs.readFileSync(f))]))};
 fs.writeFileSync(resolve(root,'result.json'),JSON.stringify(report,null,2),{flag:'wx'});console.log(JSON.stringify({passed:true,cases:results.length,root,SQL:0,browsers:0}));
}catch(error){fs.writeFileSync(resolve(root,'failure.json'),JSON.stringify({passed:false,completed:results.length,error:error.message,code:error.code,stack:error.stack,results},null,2),{flag:'wx'});console.log(JSON.stringify({passed:false,root,completed:results.length,error:error.message,code:error.code}));process.exitCode=1;}
