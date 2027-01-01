// Directed filesystem tests for cadence only. No SQL, browser or old contexts.
import fs from 'node:fs';
import {resolve} from 'node:path';
import {randomUUID,randomBytes,createHash} from 'node:crypto';
import {spawn,execFileSync} from 'node:child_process';
import {setTimeout as wait} from 'node:timers/promises';
import assert from 'node:assert/strict';
import {fullInventory} from './lib/b4-safe-point-inventory.mjs';
import {SafePointSupervisor,SAFE_RESERVE} from './lib/b4-safe-point-supervisor.mjs';
import {TaskBudget} from './lib/b4-task-budget.mjs';
const p=JSON.parse(fs.readFileSync('.runtime/b4-final-20261226/cadence-stageA-budget.private.json'));
const ledger=new TaskBudget(p.root,p.header_sha256);ledger.admit(p.lease,ledger.read().leases[p.lease].observed,0);
const root=resolve(p.root,'directed-'+randomUUID().slice(0,8));fs.mkdirSync(root);
const sha=b=>createHash('sha256').update(b).digest('hex'),results=[];
function dir(name){const d=resolve(root,name);fs.mkdirSync(d);fs.writeFileSync(resolve(d,'places.sqlite'),Buffer.alloc(4096));return d;}
function live(){const s=fs.statfsSync(root);assert(s.bavail*s.bsize>=8*1024**3);}
async function test(name,run){const start=performance.now(),details=await run();results.push({name,passed:true,elapsed_ms:performance.now()-start,...details});fs.writeFileSync(resolve(root,'partial.json'),JSON.stringify(results));console.log(JSON.stringify({name,passed:true}));}
try {
 await test('intensive_initialization_then_stability',async()=>{
  const d=dir('intense'),file=resolve(d,'places.sqlite');let mutations=0,ticks=0;
  const t=setInterval(()=>{ticks++;if(performance.now()-start<850){fs.appendFileSync(file,Buffer.alloc(4096));mutations++;}},12),start=performance.now();
  try{const s=await fullInventory([d],{assertLive:live,onScan:n=>{if(n<=2)fs.appendFileSync(file,Buffer.alloc(4096));}});assert(s.complete&&s.scans>=4&&s.scans<=8&&s.elapsed_ms<5000&&mutations>0&&ticks>5);return {scans:s.scans,wait_ms:s.retry_wait_ms,elapsed:s.elapsed_ms,monitor_ticks:ticks};}finally{clearInterval(t);}
 });
 await test('transient_changes_preserve_peak_and_consecutive_pair',async()=>{
  const d=dir('transient');const s=await fullInventory([d],{assertLive:live,onScan:n=>{if(n<=3)fs.appendFileSync(resolve(d,'places.sqlite'),Buffer.alloc(8192));}});assert(s.scans>=5&&s.complete&&s.observed_rows.length===s.rows.length);return {scans:s.scans,waits:s.retry_waits};
 });
 await test('permanent_mutation_exhausts_eight_without_partial_acceptance',async()=>{
  const d=dir('permanent');let scans=0;const start=performance.now();await assert.rejects(fullInventory([d],{assertLive:live,deadlineMs:1000,onScan:n=>{scans=n;fs.appendFileSync(resolve(d,'places.sqlite'),Buffer.alloc(4096));}}),e=>e.code==='INVENTORY_INCOMPLETE'&&e.retry_waits>0&&e.elapsed_ms>650);assert(scans===8&&performance.now()-start<1200);return {scans};
 });
 await test('appearance_disappearance_and_WAL_preserved',async()=>{
  const d=dir('names'),wal=resolve(d,'places.sqlite-wal');const s=await fullInventory([d],{assertLive:live,deadlineMs:1000,onScan:n=>{if(n===1||n===3)fs.writeFileSync(wal,Buffer.alloc(16384));if(n===2)fs.renameSync(wal,resolve(root,'retained-wal'));}});assert(s.scans>=5&&s.rows.some(r=>r.path===wal)&&s.scan_differences.some(d=>d.changes.some(c=>c.change==='disappeared')));return {scans:s.scans};
 });
 await test('slow_complete_stable_pair_no_unnecessary_wait',async()=>{
  const s=await fullInventory([dir('slow')],{assertLive:live,onScan:()=>wait(90)});assert(s.scans===2&&s.retry_waits===0&&s.elapsed_ms>=180&&s.elapsed_ms<5000);return {scans:s.scans,elapsed:s.elapsed_ms};
 });
 await test('real_deadline_expiration_rejected',async()=>{
  await assert.rejects(fullInventory([dir('deadline')],{assertLive:live,deadlineMs:100,onScan:()=>wait(60)}),{code:'INVENTORY_DEADLINE'});return {deadline_ms:100};
 });
 await test('STOP_during_cooperative_wait',async()=>{
  const d=dir('stop');let stopped=false,timer,waitEntered=false;
  try{await assert.rejects(fullInventory([d],{assertLive:()=>{live();if(stopped)throw Object.assign(Error('STOP'),{code:'INVENTORY_STOP'});},onScan:()=>fs.appendFileSync(resolve(d,'places.sqlite'),Buffer.alloc(4096)),onOperation:n=>{if(n==='retry_wait'&&!waitEntered){waitEntered=true;timer=setTimeout(()=>{stopped=true;},35);}}}),{code:'INVENTORY_STOP'});assert(waitEntered);return {wait_interrupted:true};}finally{clearTimeout(timer);}
 });
 await test('real_child_communication_loss_during_wait',async()=>{
  const d=dir('communication');let lost=false;const child=spawn(process.execPath,['-e','setTimeout(()=>process.exit(0),160)'],{windowsHide:true,stdio:'ignore'}),closed=new Promise((yes,no)=>{child.once('exit',()=>{lost=true;yes();});child.once('error',no);});
  await assert.rejects(fullInventory([d],{assertLive:()=>{live();if(lost)throw Object.assign(Error('Lost child'),{code:'INVENTORY_COMMUNICATION'});},onScan:()=>fs.appendFileSync(resolve(d,'places.sqlite'),Buffer.alloc(4096))}),{code:'INVENTORY_COMMUNICATION'});await closed;return {real_child_closed:true};
 });
 await test('real_supervisor_coherent_checkpoint_and_drain',async()=>{
  const d=dir('supervisor'),owned=resolve(d,'owned');fs.mkdirSync(owned);const source=resolve(d,'source');fs.mkdirSync(source);fs.writeFileSync(resolve(source,'x'),'source');
  const c={id:'unit-'+randomUUID(),sha:randomBytes(32).toString('hex'),kind:'directed',purpose:'reservation_coordination_without_sql',authorization:'cadence-directed-20270101-no-sql',historical_floor:4260855808,maximum_additional:33554432,cumulative_maximum:5368709120,storage_policy_version:2,run_root:owned,stop_file:resolve(d,'STOP'),continuity_required:false};
  const descriptor=resolve(d,'descriptor.json'),bytes=JSON.stringify({version:2,id:c.id,history:c.historical_floor,reserve:SAFE_RESERVE,preparation_allowance:1048576,baseline_groups:[{name:'source',roots:[source]}],extra_roots:[],watched_parents:[]});fs.writeFileSync(descriptor,bytes);
  let failure;const service=new SafePointSupervisor(c,{root:resolve('.'),descriptor,descriptorSha:sha(bytes),checkContext:()=>{live();if(fs.existsSync(c.stop_file))throw Error('STOP');},fail:e=>{failure??=e;}});
  let operationDrained=false;try{await service.baseline();service.start();let mutated=false;const real=service.inventory.bind(service);service.inventory=async(name,paths,exclude)=>name==='owned'?fullInventory(paths,{assertLive:()=>service.scanLive(),exclude,onScan:n=>{if(n===1&&!mutated){mutated=true;fs.writeFileSync(resolve(owned,'created-wal'),Buffer.alloc(8192));}}}):real(name,paths,exclude);
   await service.withCapacityReservation({name:'cadence-files',bytes:1048576,admit:s=>assert(s.measurement_complete)},async signal=>{assert(!signal.aborted);await wait(1000);operationDrained=true;});assert(!failure&&service.last.measurement_complete&&Date.now()-service.last.inventory_at<10000);
   const state=ledger.read(),cp=ledger.sealSnapshot({...service.last,task_budget_header:p.header_sha256,conservative_additional:state.leases[p.lease].observed,task_charged:state.charged,task_committed:state.committed,task_available:state.header.cap-state.committed},state),file=resolve(d,'sealed.json');fs.writeFileSync(file,JSON.stringify(cp));
   const php=String.raw`require getcwd().'/scripts/lib/B4TaskBudget.php';$i=json_decode(stream_get_contents(STDIN),true);$r=new B4TaskBudget($i['root'],$i['sha']);$s=$r->read();$b=json_decode(file_get_contents($i['file']),true);$r->verifySnapshot($b);if($b['task_budget_sequence']!==$s['seq']||$b['task_budget_revision']!==$s['digest'])throw new RuntimeException('Generation mismatch');echo 'coherent';`;
   assert.equal(execFileSync('C:/xampp/php/php.exe',['-r',php],{input:JSON.stringify({root:p.root,sha:p.header_sha256,file}),windowsHide:true,encoding:'utf8',timeout:10000}),'coherent');return {checkpoint_revision:service.last.sequence,PHP:'coherent'};
  }finally{await service.drain();assert(operationDrained&&!service.capacityOperation&&!service.pending);}
 });
 const report={passed:true,cases:results.length,results,SQL:0,Firefox:0,source_sha256:Object.fromEntries(['scripts/lib/b4-safe-point-inventory.mjs','scripts/lib/b4-safe-point-supervisor.mjs','scripts/test-b4-inventory-cadence.mjs'].map(f=>[f,sha(fs.readFileSync(f))]))};fs.writeFileSync(resolve(root,'result.json'),JSON.stringify(report,null,2),{flag:'wx'});fs.writeFileSync(resolve(p.root,'stage-A-result.json'),JSON.stringify({passed:true,cases:results.length,evidence:resolve(root,'result.json'),source_sha256:report.source_sha256},null,2),{flag:'wx'});console.log(JSON.stringify({passed:true,cases:results.length}));
}catch(e){fs.writeFileSync(resolve(root,'failure.json'),JSON.stringify({passed:false,error:e.message,code:e.code,first_error:e.first_error,results},null,2),{flag:'wx'});ledger.retain(p.lease);console.error(JSON.stringify({passed:false,error:e.message,code:e.code}));process.exitCode=1;}
