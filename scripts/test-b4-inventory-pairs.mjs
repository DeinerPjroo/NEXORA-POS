// New filesystem-only fixtures; controlled mutation/latency boundaries are not
// Firefox acceptance. Retain every fixture and link the actual prior differences.
import fs from 'node:fs';
import {resolve} from 'node:path';
import {randomUUID,randomBytes,createHash} from 'node:crypto';
import {spawn,execFileSync} from 'node:child_process';
import {setTimeout as wait} from 'node:timers/promises';
import assert from 'node:assert/strict';
import {fullInventory} from './lib/b4-safe-point-inventory.mjs';
import {SafePointSupervisor,SAFE_RESERVE} from './lib/b4-safe-point-supervisor.mjs';
import {TaskBudget} from './lib/b4-task-budget.mjs';
const p=JSON.parse(fs.readFileSync('.runtime/b4-final-20261226/pairs-stageA-budget.private.json'));
const ledger=new TaskBudget(p.root,p.header_sha256);ledger.admit(p.lease,ledger.read().leases[p.lease].observed,0);
const admission=JSON.parse(fs.readFileSync(resolve(p.root,'admission.json')));
assert(admission.representative_differences.some(s=>s.changes.some(c=>c.path.endsWith('prefs.js')&&c.change==='identity')));
assert(admission.representative_differences.some(s=>s.changes.some(c=>c.path.endsWith('.sqlite-wal'))));
const root=resolve(p.root,'directed-'+randomUUID().slice(0,8));fs.mkdirSync(root);
const sha=b=>createHash('sha256').update(b).digest('hex'),results=[];
function dir(name){const d=resolve(root,name);fs.mkdirSync(d);fs.writeFileSync(resolve(d,'places.sqlite'),Buffer.alloc(4096));return d;}
function live(){const s=fs.statfsSync(root);assert(s.bavail*s.bsize>=8*1024**3);}
const mutate=d=>fs.appendFileSync(resolve(d,'places.sqlite'),Buffer.alloc(4096));
async function test(name,run){const start=performance.now(),details=await run();results.push({name,passed:true,elapsed_ms:performance.now()-start,...details});fs.writeFileSync(resolve(root,'partial.json'),JSON.stringify(results));console.log(JSON.stringify({name,passed:true}));}
function supervisor(name){
 const d=dir(name),owned=resolve(d,'owned'),source=resolve(d,'source');fs.mkdirSync(owned);fs.mkdirSync(source);fs.writeFileSync(resolve(source,'code'),'same');
 const c={id:'unit-'+randomUUID(),sha:randomBytes(32).toString('hex'),kind:'directed',purpose:'reservation_coordination_without_sql',authorization:'pairs-directed-20270101-no-sql',historical_floor:4407656448,maximum_additional:33554432,cumulative_maximum:5368709120,storage_policy_version:2,run_root:owned,stop_file:resolve(d,'STOP'),continuity_required:false};
 const descriptor=resolve(d,'descriptor.json'),bytes=JSON.stringify({version:2,id:c.id,history:c.historical_floor,reserve:SAFE_RESERVE,preparation_allowance:1048576,baseline_groups:[{name:'source',roots:[source]}],extra_roots:[],watched_parents:[]});fs.writeFileSync(descriptor,bytes);
 let failure;const service=new SafePointSupervisor(c,{root:resolve('.'),descriptor,descriptorSha:sha(bytes),checkContext:()=>{live();if(fs.existsSync(c.stop_file))throw Object.assign(Error('STOP'),{code:'INVENTORY_STOP'});},fail:e=>{failure??=e;}});return {d,c,service,get failure(){return failure;}};
}
try {
 await test('intensive_SQLite_initialization_then_stability',async()=>{
  const d=dir('intense');let changes=0,ticks=0;const start=performance.now(),t=setInterval(()=>{ticks++;if(performance.now()-start<700){mutate(d);changes++;}},12);
  try{const s=await fullInventory([d],{assertLive:live,onScan:n=>{if(n<=2)mutate(d);}});assert(s.complete&&s.scans%2===0&&s.scans>=4&&s.scans<=8&&changes>0&&ticks>5);return {scans:s.scans,pairs:s.complete_pairs,wait_ms:s.retry_wait_ms,ticks};}finally{clearInterval(t);}
 });
 await test('between_pairs_mutation_and_no_inner_wait',async()=>{
  const d=dir('between');let scan=0;const waited=[];const s=await fullInventory([d],{assertLive:live,deadlineMs:1000,onScan:n=>{scan=n;if(n===1)mutate(d);},onOperation:op=>{if(op==='retry_wait'){assert(scan%2===0);waited.push(scan);mutate(d);}}});assert(s.scans===4&&waited.length===1&&waited[0]===2);return {scans:s.scans,wait_after_scans:waited};
 });
 await test('within_pair_mutation_never_matches_across_wait',async()=>{
  const d=dir('within');const s=await fullInventory([d],{assertLive:live,deadlineMs:1000,onScan:n=>{if(n%2===1&&n<=5)mutate(d);}});assert.equal(s.scans,8);assert.equal(s.retry_waits,3);return {scans:s.scans,pairs:s.complete_pairs};
 });
 await test('brief_quiet_window_requires_complete_pair',async()=>{
  const d=dir('quiet');let timer;try{const s=await fullInventory([d],{assertLive:live,deadlineMs:1000,onScan:n=>{if(n===1)mutate(d);if(n===3)timer=setTimeout(()=>mutate(d),150);}});assert(s.scans===4&&s.complete);return {quiet_boundary_ms:150,scans:s.scans};}finally{if(timer){await wait(170);clearTimeout(timer);}}
 });
 await test('SQLite_WAL_SHM_appearance_and_disappearance',async()=>{
  const d=dir('names'),wal=resolve(d,'places.sqlite-wal'),shm=resolve(d,'places.sqlite-shm');const s=await fullInventory([d],{assertLive:live,deadlineMs:1000,onScan:n=>{if(n===1)fs.writeFileSync(wal,Buffer.alloc(16384));if(n===3){fs.renameSync(wal,resolve(root,'retained-WAL'));fs.writeFileSync(shm,Buffer.alloc(32768));}}});assert(s.scans===6&&s.rows.some(r=>r.path===shm)&&!s.rows.some(r=>r.path===wal)&&s.scan_differences.some(d=>d.changes.some(c=>c.change==='disappeared')));return {scans:s.scans,all_paths_measured:true};
 });
 await test('prefs_identity_replacement_same_allocation_rejected',async()=>{
  const d=dir('identity'),f=resolve(d,'prefs.js');fs.writeFileSync(f,Buffer.alloc(4096));const s=await fullInventory([d],{assertLive:live,deadlineMs:1000,onScan:n=>{if(n===1){fs.renameSync(f,resolve(root,'retained-prefs'));fs.writeFileSync(f,Buffer.alloc(4096));}}});assert(s.scans===4&&s.scan_differences.some(d=>d.changes.some(c=>c.path===f&&c.change==='identity')));assert(s.observed_rows.filter(r=>r.path===f).length===2);return {identities:2,scans:s.scans};
 });
 await test('permanent_mutation_fails_after_four_pairs',async()=>{
  const d=dir('permanent');let scans=0;await assert.rejects(fullInventory([d],{assertLive:live,deadlineMs:1000,onScan:n=>{scans=n;if(n%2===1)mutate(d);}}),e=>e.code==='INVENTORY_INCOMPLETE'&&e.retry_waits===3&&e.elapsed_ms>600);assert(scans===8);return {scans,pairs:4};
 });
 await test('slow_final_pair_respects_original_five_seconds',async()=>{
  const d=dir('slow-last');const s=await fullInventory([d],{assertLive:live,onScan:async n=>{if(n%2===1&&n<=5)mutate(d);if(n>=7)await wait(200);}});assert(s.scans===8&&s.complete&&s.elapsed_ms<5000);return {scans:s.scans,elapsed:s.elapsed_ms,final_pair_boundary_ms:400};
 });
 await test('STOP_interrupts_inter_pair_wait',async()=>{
  const d=dir('stop');let stop=false,timer;try{await assert.rejects(fullInventory([d],{assertLive:()=>{live();if(stop)throw Object.assign(Error('STOP'),{code:'INVENTORY_STOP'});},onScan:()=>mutate(d),onOperation:op=>{if(op==='retry_wait'&&!timer)timer=setTimeout(()=>{stop=true;},35);}}),{code:'INVENTORY_STOP'});return {wait_cancelled:true};}finally{clearTimeout(timer);}
 });
 await test('real_child_communication_loss',async()=>{
  const d=dir('communication');let lost=false;const child=spawn(process.execPath,['-e','setTimeout(()=>process.exit(0),160)'],{windowsHide:true,stdio:'ignore'}),closed=new Promise((yes,no)=>{child.once('exit',()=>{lost=true;yes();});child.once('error',no);});await assert.rejects(fullInventory([d],{assertLive:()=>{live();if(lost)throw Object.assign(Error('Lost child'),{code:'INVENTORY_COMMUNICATION'});},onScan:()=>mutate(d)}),{code:'INVENTORY_COMMUNICATION'});await closed;return {real_child_closed:true};
 });
 await test('actual_expiration_never_accepts_slow_pair',async()=>{await assert.rejects(fullInventory([dir('deadline')],{assertLive:live,deadlineMs:100,onScan:()=>wait(60)}),{code:'INVENTORY_DEADLINE'});return {deadline_ms:100};});
 await test('real_supervisor_checkpoint_Node_PHP_and_drain',async()=>{
  const f=supervisor('supervisor');try{await f.service.baseline();f.service.start();const real=f.service.inventory.bind(f.service);let changed=false;f.service.inventory=async(name,paths,exclude)=>name==='owned'?fullInventory(paths,{assertLive:()=>f.service.scanLive(),exclude,onScan:n=>{if(n===1&&!changed){changed=true;fs.writeFileSync(resolve(f.c.run_root,'new-wal'),Buffer.alloc(8192));}}}):real(name,paths,exclude);
   await f.service.withCapacityReservation({name:'paired-files',bytes:1048576,admit:s=>assert(s.measurement_complete)},async signal=>{assert(!signal.aborted);await wait(700);});assert(!f.failure&&f.service.last.measurement_complete&&Date.now()-f.service.last.inventory_at<10000);
   const state=ledger.read(),cp=ledger.sealSnapshot({...f.service.last,task_budget_header:p.header_sha256,conservative_additional:state.leases[p.lease].observed,task_charged:state.charged,task_committed:state.committed,task_available:state.header.cap-state.committed},state),file=resolve(f.d,'sealed.json');fs.writeFileSync(file,JSON.stringify(cp));const php=String.raw`require getcwd().'/scripts/lib/B4TaskBudget.php';$i=json_decode(stream_get_contents(STDIN),true);$r=new B4TaskBudget($i['root'],$i['sha']);$s=$r->read();$b=json_decode(file_get_contents($i['file']),true);$r->verifySnapshot($b);if($b['task_budget_sequence']!==$s['seq']||$b['task_budget_revision']!==$s['digest'])throw new RuntimeException('Generation mismatch');echo 'coherent';`;assert.equal(execFileSync('C:/xampp/php/php.exe',['-r',php],{input:JSON.stringify({root:p.root,sha:p.header_sha256,file}),windowsHide:true,encoding:'utf8',timeout:10000}),'coherent');return {sequence:f.service.last.sequence,PHP:'coherent'};
  }finally{await f.service.drain();assert(!f.service.pending&&!f.service.capacityOperation);}
 });
 await test('drain_cancels_real_pending_inter_pair_wait',async()=>{
  const f=supervisor('drain');await f.service.baseline();f.service.start();const real=f.service.inventory.bind(f.service);let waiting=false;f.service.inventory=async(name,paths,exclude)=>name==='owned'?fullInventory(paths,{assertLive:()=>f.service.scanLive(),exclude,onScan:()=>fs.appendFileSync(resolve(f.c.run_root,'always-wal'),Buffer.alloc(4096)),onOperation:op=>{if(op==='retry_wait')waiting=true;}}):real(name,paths,exclude);const pending=f.service.refresh(Date.now()).catch(e=>e);while(!waiting)await wait(5);try{await f.service.drain();}catch(e){assert(e instanceof Error);}const e=await pending;assert(e instanceof Error&&!f.service.pending&&!f.service.capacityOperation);return {pending_drained:true};
 });
 const report={passed:true,cases:results.length,results,prior_failure_sha256:admission.prior_failure_sha256,representative_prior_paths:['key4.db','prefs.js','places.sqlite-wal','places.sqlite-shm'],controlled_boundaries:'mutation/latency only; real filesystem/child/supervisor/PHP',SQL:0,Firefox:0,native_equivalence_claimed:false,source_sha256:Object.fromEntries(['scripts/lib/b4-safe-point-inventory.mjs','scripts/lib/b4-safe-point-supervisor.mjs','scripts/test-b4-inventory-pairs.mjs'].map(f=>[f,sha(fs.readFileSync(f))]))};fs.writeFileSync(resolve(root,'result.json'),JSON.stringify(report,null,2),{flag:'wx'});fs.writeFileSync(resolve(p.root,'stage-A-result.json'),JSON.stringify({passed:true,cases:results.length,evidence:resolve(root,'result.json'),source_sha256:report.source_sha256},null,2),{flag:'wx'});console.log(JSON.stringify({passed:true,cases:results.length}));
}catch(e){fs.writeFileSync(resolve(root,'failure.json'),JSON.stringify({passed:false,error:e.message,code:e.code,first_error:e.first_error,results},null,2),{flag:'wx'});ledger.retain(p.lease);console.error(JSON.stringify({passed:false,error:e.message,code:e.code}));process.exitCode=1;}
