// Directed synthetic files and clocks only. Never launch Firefox, SQL or runtime.
import fs from 'node:fs';import * as fsp from 'node:fs/promises';
import{resolve}from 'node:path';import{randomUUID,createHash}from 'node:crypto';import{execFileSync}from 'node:child_process';import assert from 'node:assert/strict';import{setTimeout as pause}from 'node:timers/promises';
import{fullInventory,inventoryGrowth}from './lib/b4-safe-point-inventory.mjs';import{SupervisorTelemetry}from './lib/b4-supervisor-telemetry.mjs';import{recordFirstStorageFault,consistentAllocatedBytes}from './lib/b4-storage-measurement.mjs';import{TaskBudget}from './lib/b4-task-budget.mjs';
const sha=b=>createHash('sha256').update(b).digest('hex'),p=JSON.parse(fs.readFileSync('.runtime/b4-final-20261226/owned-startup-budget.private.json')),task=new TaskBudget(p.root,p.header_sha256);
if(task.read().header.authorization!=='owned-firefox-directed-20270101')throw Error('Wrong directed scope');
function guard(){const s=task.read(),st=fs.statfsSync(p.root),used=Math.max(s.leases['inventory-directed'].observed,consistentAllocatedBytes(p.root).bytes+4*1024**2);if(st.bavail*st.bsize<8589934592)throw Error('Physical floor');task.admit('inventory-directed',used,65536);task.observe('inventory-directed',used);}
guard();const root=resolve(p.root,'synthetic-'+randomUUID());fs.mkdirSync(root);const results=[];let serial=0;
const dataset=()=>{const base=resolve(root,'case-'+(++serial)),dir=resolve(base,'owned');fs.mkdirSync(base);fs.mkdirSync(dir);return{base,dir,file:resolve(dir,'prefs.js')};};
const check=async(name,fn)=>{guard();const detail=await fn();results.push({name,passed:true,...detail});console.log(JSON.stringify({name,passed:true}));};
const failure=async(fn,code)=>{let error;try{await fn();}catch(e){error=e;}assert(error,'Incomplete inventory was accepted');if(code)assert.equal(error.code,code);return error;};
const source=fs.readFileSync('scripts/lib/b4-safe-point-inventory.mjs','utf8').replaceAll('\r\n','\n'),old=execFileSync('git',['show','ce5beb0:scripts/lib/b4-safe-point-inventory.mjs'],{encoding:'utf8'}).replaceAll('\r\n','\n');
async function adapted(text,io,clock){const key='ownedTest'+randomUUID().replaceAll('-','');globalThis[key]={...io,clock};let s=text.replace('import { readdir, lstat } from "node:fs/promises";',`const {readdir,lstat}=globalThis['${key}'];`);if(clock)s=s.replace('import { performance } from "node:perf_hooks";',`const performance=globalThis['${key}'].clock.performance;`).replace('import { setTimeout as pause } from "node:timers/promises";',`const pause=globalThis['${key}'].clock.pause;`);return import('data:text/javascript;base64,'+Buffer.from(s).toString('base64'));}
await check('before_after_same_window_eight_scans_memory_model',async()=>{
 const run=async(text,mode)=>{const d=resolve('VIRTUAL-OWNED-NO-FILES'),f=resolve(d,'file'),clock={now:0,scan:1};const m=await adapted(text,{readdir:async()=>['file'],lstat:async path=>{clock.now+=5;const directory=path===d;if(!directory&&mode==='eighth'&&clock.scan===8)throw Object.assign(Error('controlled'),{code:'ENOENT',syscall:'lstat'});const size=mode==='permanent'||mode==='eighth'||clock.now<4200?clock.scan*4096:409600;return{dev:1n,ino:directory?1n:2n,size:directory?0n:BigInt(size),mtimeNs:1n,isFile:()=>!directory,isDirectory:()=>directory,isSymbolicLink:()=>false};}},{performance:{now:()=>clock.now},pause:async ms=>{clock.now+=ms;}});try{return{accepted:true,result:await m.fullInventory([d],{assertLive:()=>{},onScan:scan=>{clock.scan=scan+1;}}),elapsed:clock.now};}catch(e){return{accepted:false,error:e,elapsed:clock.now};}};
 const before=await run(old,'startup'),after=await run(source,'startup'),permanent=await run(source,'permanent'),lost=await run(old,'eighth'),preserved=await run(source,'eighth');
 assert.equal(before.error.code,'INVENTORY_INCOMPLETE');assert(after.accepted&&after.result.complete&&after.result.scans===8&&after.elapsed<5000);assert.equal(permanent.accepted,false);assert.equal(lost.error.scan_differences.at(-1).scan,7);assert.equal(lost.error.first_error.code,'ENOENT');assert.equal(preserved.error.scan_outcomes.at(-1).scan,8);assert.equal(preserved.error.scan_outcomes.at(-1).complete,false);
 return{old_elapsed_model_ms:before.elapsed,new_elapsed_model_ms:after.elapsed,permanent_rejected:true,historical_eighth_errno_confirmed:false};
});
await check('real_files_startup_stable_late_final_pair',async()=>{
 const d=dataset();fs.writeFileSync(d.file,Buffer.alloc(4096));const start=performance.now();
 const r=await fullInventory([d.dir],{assertLive:()=>{},onScan:async scan=>{if(performance.now()-start<4200)fs.writeFileSync(d.file,Buffer.alloc((scan+1)*4096));}});
 assert(r.complete&&r.elapsed_ms<5000);assert(r.scans<=8);return{elapsed_ms:r.elapsed_ms,scans:r.scans};
});
await check('permanent_file_changes_rejected',async()=>{
 const d=dataset();fs.writeFileSync(d.file,Buffer.alloc(4096));const e=await failure(()=>fullInventory([d.dir],{deadlineMs:250,assertLive:()=>{},onScan:scan=>fs.writeFileSync(d.file,Buffer.alloc((scan+1)*4096))}),'INVENTORY_INCOMPLETE');assert.equal(e.scan_outcomes.length,8);assert(e.scan_outcomes.every(s=>s.complete&&s.pending_metadata===0));
});
await check('identity_changes_same_allocation_not_ignored',async()=>{
 const d=dataset();fs.writeFileSync(d.file,Buffer.alloc(4096));await failure(()=>fullInventory([d.dir],{deadlineMs:250,assertLive:()=>{},onScan:scan=>{fs.renameSync(d.file,resolve(d.base,'retained-'+scan));fs.writeFileSync(d.file,Buffer.alloc(4096));}}),'INVENTORY_INCOMPLETE');
});
await check('replacement_then_stable_preserves_observed_identity_growth',async()=>{
 const d=dataset();fs.writeFileSync(d.file,Buffer.alloc(4096));const before=await fullInventory([d.dir],{assertLive:()=>{}});const after=await fullInventory([d.dir],{assertLive:()=>{},onScan:scan=>{if(scan===1){fs.renameSync(d.file,resolve(d.base,'retained-original'));fs.writeFileSync(d.file,Buffer.alloc(4096));}}});assert(after.complete);assert(inventoryGrowth(before,after).growth>=4096);
});
await check('active_budget_and_identity_bounds_still_enforced',async()=>{
 const d=dataset();fs.writeFileSync(d.file,Buffer.alloc(8192));await failure(()=>fullInventory([d.dir],{assertLive:()=>{},activeAllocations:[{path:d.file,bytes:4096}]}),'INVENTORY_ACTIVE_BOUND');
 const st=fs.statSync(d.file,{bigint:true});await failure(()=>fullInventory([d.dir],{assertLive:()=>{},activeAllocations:[{path:d.file,bytes:8192,identity:String(st.dev)+':foreign'}]}),'INVENTORY_ACTIVE_IDENTITY');
});
await check('eighth_disappearance_diagnostic_and_pending_zero_preserved',async()=>{
 const d=dataset();fs.writeFileSync(d.file,Buffer.alloc(4096));let current=1,batches=0,clock=0;const telemetry=new SupervisorTelemetry(d.base,'unit-'+randomUUID(),()=>{});telemetry.begin('owned','full_inventory');let error;
 // Real disappearance, deterministic component clock: OS scheduling must not
 // turn this specific scan-8 diagnostic test into a different deadline test.
 const m=await adapted(source,{readdir:fsp.readdir,lstat:async path=>{clock++;return fsp.lstat(path,{bigint:true});}},{performance:{now:()=>clock},pause:async ms=>{clock+=ms;}});
 try{error=await failure(()=>m.fullInventory([d.dir],{deadlineMs:300,assertLive:()=>{},onScan:scan=>{current=scan+1;batches=0;fs.writeFileSync(d.file,Buffer.alloc((scan+1)*4096));},onOperation:(op,n)=>{telemetry.io(op,n);if(op==='metadata_batch'&&n>0&&current===8&&++batches===2)fs.renameSync(d.file,resolve(d.base,'retained-eighth'));}}),'INVENTORY_INCOMPLETE');telemetry.end(error,error.scan_differences,error.scan_outcomes);recordFirstStorageFault(resolve(d.base,'storage-failure.json'),error,null);}
 finally{telemetry.close();}
 assert.equal(error.first_error.code,'ENOENT');assert.equal(error.first_error.scan,8);const last=error.scan_outcomes.at(-1);assert.equal(last.scan,8);assert.equal(last.complete,false);assert.equal(last.pending_metadata,0);const f=JSON.parse(fs.readFileSync(resolve(d.base,'storage-failure.json')));assert.equal(f.first_scan_exception.code,'ENOENT');assert.equal(f.supervisor_diagnostic.pending_io,0);assert.equal(f.supervisor_diagnostic.scan_outcomes.at(-1).scan,8);
});
await check('failed_batch_drains_siblings_before_next_scan',async()=>{
 const d=dataset();fs.writeFileSync(d.file,'x');fs.writeFileSync(resolve(d.dir,'slow'),'x');let active=0,max=0,earlyNextScan=false;const m=await adapted(source,{readdir:fsp.readdir,lstat:async path=>{if(path===d.dir&&active)earlyNextScan=true;if(path.endsWith('slow')){active++;max=Math.max(max,active);try{await pause(25);return await fsp.lstat(path,{bigint:true});}finally{active--;}}if(path===d.file)throw Object.assign(Error('controlled disappeared metadata'),{code:'ENOENT',syscall:'lstat'});return fsp.lstat(path,{bigint:true});}});
 const e=await failure(()=>m.fullInventory([d.dir],{assertLive:()=>{},deadlineMs:300,maxScans:2}),'INVENTORY_INCOMPLETE');assert.equal(active,0);assert.equal(earlyNextScan,false);assert.equal(max,1);assert(e.scan_outcomes.every(r=>r.pending_metadata===0));
});
await check('slow_batch_drains_then_rejects_deadline_keeps_first_IO',async()=>{
 const d=dataset();fs.writeFileSync(d.file,'x');fs.writeFileSync(resolve(d.dir,'slow'),'x');let active=0,ticks=0;const m=await adapted(source,{readdir:fsp.readdir,lstat:async path=>{if(path.endsWith('slow')){active++;try{await pause(80);return await fsp.lstat(path,{bigint:true});}finally{active--;}}if(path===d.file)throw Object.assign(Error('controlled first error'),{code:'ENOENT',syscall:'lstat'});return fsp.lstat(path,{bigint:true});}});const timer=setInterval(()=>ticks++,5);let e;try{e=await failure(()=>m.fullInventory([d.dir],{assertLive:()=>{},deadlineMs:30}),'INVENTORY_DEADLINE');}finally{clearInterval(timer);}assert.equal(active,0);assert(ticks>1);assert.equal(e.first_error.code,'ENOENT');
});
await check('transient_error_cannot_hide_later_identity_violation',async()=>{
 const d=dataset();fs.writeFileSync(d.file,'x');fs.writeFileSync(resolve(d.dir,'late'),'x');const m=await adapted(source,{readdir:fsp.readdir,lstat:async path=>{if(path===d.file)throw Object.assign(Error('controlled first transient'),{code:'ENOENT',syscall:'lstat'});if(path.endsWith('late')){await pause(15);throw Object.assign(Error('controlled identity violation'),{code:'INVENTORY_ACTIVE_IDENTITY'});}return fsp.lstat(path,{bigint:true});}});const e=await failure(()=>m.fullInventory([d.dir],{assertLive:()=>{}}),'INVENTORY_ACTIVE_IDENTITY');assert.equal(e.first_error.code,'ENOENT');assert.equal(e.scan_outcomes.length,1);assert.equal(e.scan_outcomes[0].pending_metadata,0);
});
await check('non_Error_metadata_observer_exception_fails_closed',async()=>{const d=dataset();fs.writeFileSync(d.file,'x');await failure(()=>fullInventory([d.dir],{assertLive:()=>{},onOperation:(op,n)=>{if(op==='metadata_batch'&&n===0)throw undefined;}}),'INVENTORY_METADATA_FAILURE');});
await check('STOP_and_communication_interrupt_interpair_wait',async()=>{
 for(const code of ['MODEL_STOP','MODEL_COMMUNICATION']){const d=dataset();fs.writeFileSync(d.file,'x');let waiting=false;await failure(()=>fullInventory([d.dir],{deadlineMs:300,assertLive:()=>{if(waiting)throw Object.assign(Error('controlled guard'),{code});},onScan:scan=>fs.writeFileSync(d.file,Buffer.alloc((scan+1)*4096)),onOperation:op=>{if(op==='retry_wait')waiting=true;}}),code);}
});
await check('incomplete_inventory_never_reaches_growth_accounting',async()=>{assert.throws(()=>inventoryGrowth({complete:true,rows:[]},{complete:false,rows:[]}),/Incomplete inventory/);});
await check('admission_HMAC_and_Node_PHP_core_sources_unchanged',()=>{
 const prior=JSON.parse(fs.readFileSync('.runtime/b4-final-20261226/joint-node-reader-budget.private.json')),e=JSON.parse(fs.readFileSync(resolve(prior.root,'validated-evidence.json')));assert.equal(sha(fs.readFileSync('scripts/lib/b4-task-budget.mjs')),e.raw_sha256['scripts/lib/b4-task-budget.mjs']);
 for(const f of ['scripts/lib/B4TaskBudget.php','scripts/lib/B4OwnedStoragePolicy.php'])assert.equal(fs.readFileSync(f,'utf8').replaceAll('\r\n','\n'),execFileSync('git',['show','HEAD:'+f],{encoding:'utf8'}).replaceAll('\r\n','\n'));
 const f='scripts/lib/b4-safe-point-supervisor.mjs',current=fs.readFileSync(f,'utf8').replaceAll('\r\n','\n'),priorText=execFileSync('git',['show','HEAD:'+f],{encoding:'utf8'}).replaceAll('\r\n','\n');assert.equal(current.slice(current.indexOf('const jointReadAuthorizations')),priorText.slice(priorText.indexOf('const jointReadAuthorizations')));
});
guard();const sources=['scripts/lib/b4-safe-point-inventory.mjs','scripts/lib/b4-safe-point-supervisor.mjs','scripts/lib/b4-supervisor-telemetry.mjs','scripts/lib/b4-storage-measurement.mjs','scripts/test-b4-owned-startup.mjs'];const report={passed:true,cases:results.length,results,source_sha256:Object.fromEntries(sources.map(f=>[f,sha(fs.readFileSync(f))])),SQL:0,Firefox:0,new_SQL_fixtures:0,native_acceptance:false};fs.writeFileSync(resolve(root,'results.json'),JSON.stringify(report,null,2),{flag:'wx'});console.log(JSON.stringify({passed:true,cases:results.length,evidence:root.split(/[\\/]/).at(-1),SQL:0,Firefox:0}));
