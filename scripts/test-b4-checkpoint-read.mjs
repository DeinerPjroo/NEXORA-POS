import fs from 'node:fs';
import {resolve} from 'node:path';
import {randomUUID,createHash} from 'node:crypto';
import {execFileSync,spawn} from 'node:child_process';
import assert from 'node:assert/strict';
import {TaskBudget} from './lib/b4-task-budget.mjs';
import {persistStorageJournal} from './lib/b4-storage-journal.mjs';
import {consistentAllocatedBytes} from './lib/b4-storage-measurement.mjs';
const pointer=JSON.parse(fs.readFileSync('.runtime/b4-final-20261226/aa8-budget.private.json'));
const task=new TaskBudget(pointer.root,pointer.header_sha256);
function guard(measure=false){const v=fs.statfsSync('.');if(v.bavail*v.bsize<8*1024**3)throw Error('Physical floor');const s=task.read();task.admit('diagnostic',s.leases.diagnostic.observed,0);if(measure){const bytes=consistentAllocatedBytes(pointer.root).bytes+4718592;if(bytes>16777216)throw Error('Diagnostic quota exceeded');task.observe('diagnostic',Math.max(bytes,s.leases.diagnostic.observed));}}
function publish(d,mutate={},stateOverride=null){
 const l=new TaskBudget(d.counter.root,d.counter.sha),s=stateOverride??l.read(),observed=s.leases['integration-final'].observed,path=resolve(d.dir,'storage-latest.json');
 const previous=fs.existsSync(path)?JSON.parse(fs.readFileSync(path)):null;
 const record={id:d.context.id,context_sha:d.context.sha,sequence:(previous?.sequence??0)+1,policy_version:2,measurement_complete:true,global_variation_charged:false,owned:observed-23068672,reserve:20971520,conservative_additional:observed,cumulative_conservative:d.context.historical_floor+s.committed,inventory_at:Date.now(),task_budget_header:l.expected,task_charged:s.charged,task_committed:s.committed,task_available:s.header.cap-s.committed,...mutate};
 const sealed=l.sealSnapshot(record,s);
 persistStorageJournal(d.dir,'unit-checkpoint',sealed,{id:d.context.id,latest:true,assertLive:()=>guard(),assertPhysical:()=>guard()});return sealed;
}
async function dataset(parent,name){
 guard(true);const dir=resolve(parent,name);fs.mkdirSync(dir);
 const l=TaskBudget.create(resolve(dir,'ledger'),{task_id:'UNIT-NO-AUTHORITY',floor:3179102208,pending:0,cap:440401920,global:3758096384},{inheritAclFrom:dir});
 l.reserve('integration-final',262144000);l.observe('integration-final',79724544);
 const context={id:'unit-'+randomUUID(),sha:'a'.repeat(64),run_root:dir,stop_file:resolve(dir,'STOP'),authorization:'275db048-integral10',historical_floor:3179102208,maximum_additional:262144000,cumulative_maximum:3758096384,storage_policy_version:2,task_budget_root:l.root,task_budget_sha256:l.expected,task_budget_lease:'integration-final'};
 const d={dir,context,counter:{root:l.root,sha:l.expected}};fs.writeFileSync(resolve(dir,'dataset.json'),JSON.stringify(d));publish(d);return d;
}
let inputSequence=0;
function read(d,extra={}){
 const file=resolve(d.dir,'input-'+(++inputSequence)+'.json');fs.writeFileSync(file,JSON.stringify({context:d.context,...extra}));
 const raw=execFileSync('C:/xampp/php/php.exe',['scripts/b4-checkpoint-read-probe.php',file],{encoding:'utf8',windowsHide:true,timeout:10000});
 const result=JSON.parse(raw);fs.writeFileSync(file+'.result.json',JSON.stringify(result,null,2));return result;
}
async function concurrent(d,mode,phase='checkpoint_before'){
 const child=spawn(process.execPath,[import.meta.filename,'--writer',resolve(d.dir,'dataset.json'),mode],{windowsHide:true,stdio:['ignore','pipe','pipe']});
 let errors='';child.stderr.on('data',b=>errors+=b);child.stdout.resume();const done=new Promise((yes,no)=>{child.once('error',no);child.once('close',yes);});
 try{
  const until=performance.now()+5000;while(!fs.existsSync(resolve(d.dir,'writer-started'))){if(performance.now()>until)throw Error('Owned writer startup deadline');await new Promise(yes=>setTimeout(yes,5));}
  const result=read(d,{pause_phase:phase});assert.equal(await done,0,errors);return result;
 }finally{if(child.exitCode===null){child.kill();await done;}}
}
if(process.argv[2]==='--writer'){
 const d=JSON.parse(fs.readFileSync(process.argv[3]));if(!resolve(d.dir).startsWith(pointer.root+'\\')||!d.context.id.startsWith('unit-'))throw Error('Unit writer scope rejected');
 fs.writeFileSync(resolve(d.dir,'writer-started'),'ready');const until=performance.now()+5000;
 while(!fs.existsSync(resolve(d.dir,'reader-barrier'))){if(performance.now()>until)throw Error('Owned reader barrier deadline');await new Promise(yes=>setTimeout(yes,5));}
 const mode=process.argv[4],l=new TaskBudget(d.counter.root,d.counter.sha);
 if(mode==='publish'){l.observe('integration-final',79835136);publish(d);}
 else if(mode==='publish-next'){l.observe('integration-final',l.read().leases['integration-final'].observed+4096);publish(d);}
 else if(mode==='checkpoint')publish(d);
 else if(mode==='lock-change')fs.writeFileSync(resolve(d.counter.root,'write.lock'),'controlled-owner-B');
 else throw Error('Unknown unit writer mode');
 fs.writeFileSync(resolve(d.dir,'writer-finished'),'complete');
}else if(process.argv[2]==='--advance'){
 const d=JSON.parse(fs.readFileSync(process.argv[3]));
 if(!resolve(d.root).startsWith(pointer.root+'\\'))throw Error('Unit data scope rejected');
 const l=new TaskBudget(d.root,d.sha);l.observe('integration-final',79835136);console.log(JSON.stringify({seq:l.read().seq,observed:l.read().leases['integration-final'].observed}));
}else if(process.argv[2]==='--reproduce'){
 guard();const dir=resolve(pointer.root,'reproduction-before');fs.mkdirSync(dir);
 const l=TaskBudget.create(resolve(dir,'ledger'),{task_id:'UNIT-NO-AUTHORITY',floor:3179102208,pending:0,cap:440401920,global:3758096384},{inheritAclFrom:dir});
 l.reserve('integration-final',262144000);l.observe('integration-final',79724544);const before=l.read();
 const c={id:'unit-'+randomUUID(),sha:'a'.repeat(64),run_root:dir,stop_file:resolve(dir,'STOP'),authorization:'275db048-integral10',historical_floor:3179102208,maximum_additional:262144000,cumulative_maximum:3758096384,storage_policy_version:2,task_budget_root:l.root,task_budget_sha256:l.expected,task_budget_lease:'integration-final'};
 const snapshot={id:c.id,context_sha:c.sha,sequence:1,policy_version:2,measurement_complete:true,global_variation_charged:false,owned:79724544-23068672,reserve:20971520,conservative_additional:79724544,cumulative_conservative:c.historical_floor+before.committed,inventory_at:Date.now(),task_budget_header:l.expected,task_budget_sequence:before.seq,task_budget_revision:before.digest};
 fs.writeFileSync(resolve(dir,'context.json'),JSON.stringify(c));fs.writeFileSync(resolve(dir,'storage-latest.json'),JSON.stringify(snapshot));
 fs.writeFileSync(resolve(dir,'unit-pointer.json'),JSON.stringify({root:l.root,sha:l.expected}));
 const advance=JSON.parse(execFileSync(process.execPath,[import.meta.filename,'--advance',resolve(dir,'unit-pointer.json')],{encoding:'utf8',windowsHide:true}));
 const php=String.raw`require getcwd().'/scripts/lib/B4OwnedStoragePolicy.php';$c=json_decode(file_get_contents($argv[1]),true,32,JSON_THROW_ON_ERROR);$s=json_decode(file_get_contents($argv[2]),true,32,JSON_THROW_ON_ERROR);$at=hrtime(true);try{B4OwnedStoragePolicy::validate($s,$c,(int)disk_free_space(getcwd()));echo json_encode(['accepted'=>true]);}catch(Throwable $e){echo json_encode(['accepted'=>false,'exception'=>get_class($e),'message'=>$e->getMessage(),'elapsed_ms'=>(hrtime(true)-$at)/1000000]);}`;
 const result=JSON.parse(execFileSync('C:/xampp/php/php.exe',['-r',php,resolve(dir,'context.json'),resolve(dir,'storage-latest.json')],{encoding:'utf8',windowsHide:true}));
 assert.equal(result.accepted,false);assert.equal(result.message,'Joint reservation rejected');assert.equal(before.seq+1,advance.seq);
 const evidence={reproduced:true,context:c.id,checkpoint_revision:1,checkpoint_journal_revision:before.seq,journal_revision:advance.seq,checkpoint_growth:79724544,lease_observed:advance.observed,lease_maximum:262144000,reservation_available:262144000-advance.observed,high_water:advance.observed,first_condition:'checkpoint_growth < lease.observed',budget_insufficient:false,node_php_processes:true,sql_connections:0,result,reader_source_sha256:createHash('sha256').update(fs.readFileSync('scripts/lib/B4OwnedStoragePolicy.php')).digest('hex')};
 fs.writeFileSync(resolve(dir,'evidence.json'),JSON.stringify(evidence,null,2),{flag:'wx'});console.log(JSON.stringify(evidence));
}else if(process.argv[2]==='--test'){
 const root=resolve(pointer.root,'tests-'+randomUUID());fs.mkdirSync(root);const results=[];
 const test=async(name,fn)=>{guard(true);await fn();guard(true);results.push({name,passed:true});console.log(JSON.stringify({case:name,passed:true}));};
 const reject=(r,reason)=>{assert.equal(r.accepted,false);assert.equal(r.reason,reason);};
 try{
  await test('stable_authenticated_read',async()=>{const d=await dataset(root,'stable');const r=read(d);assert.equal(r.accepted,true);assert.equal(r.additional,79724544);});
  await test('concurrent_Node_PHP_publication',async()=>{const d=await dataset(root,'concurrent'),r=await concurrent(d,'publish');assert.equal(r.accepted,true);assert.equal(r.additional,79835136);assert(r.events.some(x=>x.phase==='retry'&&x.condition==='revision_changed_during_read'));});
  await test('checkpoint_revision_changes_during_read',async()=>{const d=await dataset(root,'checkpoint-change'),r=await concurrent(d,'checkpoint');assert.equal(r.accepted,true);assert(r.events.some(x=>x.phase==='retry'));});
  await test('checkpoint_ahead_of_journal_rejected',async()=>{const d=await dataset(root,'checkpoint-ahead'),l=new TaskBudget(d.counter.root,d.counter.sha),s=l.read();publish(d,{}, {...s,seq:s.seq+1,digest:'b'.repeat(64)});reject(read(d),'STORAGE_GENERATION_INVALID');});
  await test('journal_ahead_retries_bounded_then_rejects',async()=>{const d=await dataset(root,'journal-ahead'),l=new TaskBudget(d.counter.root,d.counter.sha);l.observe('integration-final',79835136);const r=read(d);reject(r,'STORAGE_READ_INCONSISTENT');assert.equal(r.diagnostic.attempts,4);assert.equal(r.diagnostic.first_condition,'journal_ahead_of_checkpoint');});
  await test('real_reservation_insufficient_distinct_from_race',async()=>{const d=await dataset(root,'insufficient');publish(d,{conservative_additional:262144001});const r=read(d);reject(r,'STORAGE_LIMIT');assert.equal(r.diagnostic.condition,'growth_exceeds_reservation');});
  await test('high_water_increases_and_cannot_decrease',async()=>{const d=await dataset(root,'highwater'),l=new TaskBudget(d.counter.root,d.counter.sha);assert.equal(read(d).additional,79724544);l.observe('integration-final',79835136);publish(d);assert.equal(read(d).additional,79835136);assert.throws(()=>l.observe('integration-final',79724544));});
  await test('idempotent_read_and_observation',async()=>{const d=await dataset(root,'replay'),l=new TaskBudget(d.counter.root,d.counter.sha),a=l.read();read(d);read(d);l.observe('integration-final',79724544);const b=l.read();assert.equal(a.seq,b.seq);assert.equal(a.digest,b.digest);assert.equal(a.charged,b.charged);});
  await test('incomplete_journal_fail_closed',async()=>{const d=await dataset(root,'partial'),f=resolve(d.counter.root,'journal.jsonl');fs.copyFileSync(f,f+'.before');fs.appendFileSync(f,'partial');reject(read(d),'STORAGE_JOURNAL_INCOMPLETE');});
  await test('checkpoint_MAC_tamper_rejected',async()=>{const d=await dataset(root,'mac'),f=resolve(d.dir,'storage-latest.json'),r=JSON.parse(fs.readFileSync(f));r.task_budget_frame.mac='0'.repeat(64);fs.writeFileSync(f,JSON.stringify(r));reject(read(d),'STORAGE_INTEGRITY');});
  await test('journal_HMAC_tamper_rejected',async()=>{const d=await dataset(root,'journal-mac'),f=resolve(d.counter.root,'journal.jsonl'),lines=fs.readFileSync(f,'utf8').trim().split('\n'),r=JSON.parse(lines[0]);fs.copyFileSync(f,f+'.before');r.mac='0'.repeat(64);lines[0]=JSON.stringify(r);fs.writeFileSync(f,lines.join('\n')+'\n');reject(read(d),'STORAGE_INTEGRITY');});
  await test('header_hash_tamper_rejected',async()=>{const d=await dataset(root,'hash'),f=resolve(d.counter.root,'header.json');fs.copyFileSync(f,f+'.before');fs.appendFileSync(f,' ');reject(read(d),'STORAGE_INTEGRITY');});
  await test('STOP_rejected',async()=>{const d=await dataset(root,'stop');fs.writeFileSync(d.context.stop_file,'unit stop');reject(read(d),'STORAGE_CONTEXT_CLOSED');});
  await test('closed_context_rejected',async()=>{const d=await dataset(root,'closed'),l=new TaskBudget(d.counter.root,d.counter.sha);l.retain('integration-final');reject(read(d),'STORAGE_CONTEXT_CLOSED');});
  await test('expired_checkpoint_rejected',async()=>{const d=await dataset(root,'expired');publish(d,{inventory_at:Date.now()-11000});reject(read(d),'STORAGE_CHECKPOINT_EXPIRED');});
  await test('writer_lock_ownership_loss_rejected',async()=>{const d=await dataset(root,'lock-lost');fs.writeFileSync(resolve(d.counter.root,'write.lock'),'controlled-owner-A');const r=await concurrent(d,'lock-change','writer_lock_seen');reject(r,'STORAGE_LOCK_LOST');});
  await test('writer_lock_unavailable_retries_bounded',async()=>{const d=await dataset(root,'lock-busy');fs.writeFileSync(resolve(d.counter.root,'write.lock'),'controlled-owner');const r=read(d);reject(r,'STORAGE_LOCK_UNAVAILABLE');assert.equal(r.diagnostic.attempts,4);});
  await test('incompatible_generation_digest_rejected',async()=>{const d=await dataset(root,'generation'),l=new TaskBudget(d.counter.root,d.counter.sha),s=l.read();publish(d,{}, {...s,digest:'b'.repeat(64)});reject(read(d),'STORAGE_GENERATION_INVALID');});
  await test('invalid_context_identity_rejected',async()=>{const d=await dataset(root,'identity');reject(read(d,{context:{...d.context,id:'unit-other'}}),'STORAGE_IDENTITY');});
  await test('communication_loss_at_guard_boundary',async()=>{const d=await dataset(root,'communication');reject(read(d,{guard_mode:'communication'}),'STORAGE_COMMUNICATION');});
  await test('partial_checkpoint_rejected',async()=>{const d=await dataset(root,'checkpoint-partial');fs.writeFileSync(resolve(d.dir,'storage-latest.json'),'{"partial":');reject(read(d),'STORAGE_INTEGRITY');});
  const report={passed:true,cases:results.length,results,root,sql_connections:0,acl_changes:0,runtime_or_services_started:false,financial_authority:false,communication_fault_injected_at_guard_boundary:true,source_sha256:Object.fromEntries(['scripts/lib/B4OwnedStoragePolicy.php','scripts/lib/B4TaskBudget.php','scripts/lib/b4-task-budget.mjs','scripts/lib/b4-safe-point-supervisor.mjs','scripts/lib/B4Attempt10.php','scripts/b4-checkpoint-read-probe.php'].map(f=>[f,createHash('sha256').update(fs.readFileSync(f)).digest('hex')]))};
  fs.writeFileSync(resolve(root,'result.json'),JSON.stringify(report,null,2),{flag:'wx'});guard(true);console.log(JSON.stringify({passed:true,cases:results.length,root,sql_connections:0}));
 }catch(e){fs.writeFileSync(resolve(root,'first-failure.json'),JSON.stringify({message:e.message,code:e.code??null,completed:results},null,2),{flag:'wx'});throw e;}
}else if(process.argv[2]==='--additional'){
 const root=resolve(pointer.root,'additional-'+randomUUID());fs.mkdirSync(root);const results=[];
 try{
  const d=await dataset(root,'depth'),l=new TaskBudget(d.counter.root,d.counter.sha);
  for(let i=1;i<=400;i++)l.observe('integration-final',79724544+i*4096);
  publish(d);const expected=l.read().leases['integration-final'].observed+4096,r=await concurrent(d,'publish-next');
  assert.equal(r.accepted,true);assert.equal(r.additional,expected);assert(r.events.some(x=>x.phase==='retry'));assert(r.elapsed_ms<=500);
  results.push({name:'402_record_journal_concurrent_publication',passed:true,journal_revision:l.read().seq,elapsed_ms:r.elapsed_ms});
  const payload=await dataset(root,'payload'),file=resolve(payload.dir,'storage-latest.json'),body=JSON.parse(fs.readFileSync(file));body.conservative_additional+=4096;fs.writeFileSync(file,JSON.stringify(body));
  const altered=read(payload);assert.equal(altered.accepted,false);assert.equal(altered.reason,'STORAGE_INTEGRITY');results.push({name:'signed_payload_tamper_rejected',passed:true});
  const generation=await dataset(root,'missing-generation'),gfile=resolve(generation.dir,'storage-latest.json'),g=JSON.parse(fs.readFileSync(gfile));delete g.task_budget_sequence;fs.writeFileSync(gfile,JSON.stringify(g));
  const missing=read(generation);assert.equal(missing.accepted,false);assert.equal(missing.reason,'STORAGE_GENERATION_INVALID');results.push({name:'missing_generation_rejected',passed:true});
  const report={passed:true,cases:results.length,results,root,sql_connections:0,acl_changes:0,source_sha256:Object.fromEntries(['scripts/lib/B4OwnedStoragePolicy.php','scripts/lib/B4TaskBudget.php','scripts/lib/b4-task-budget.mjs','scripts/lib/b4-safe-point-supervisor.mjs','scripts/lib/B4Attempt10.php','scripts/b4-checkpoint-read-probe.php','scripts/test-b4-checkpoint-read.mjs'].map(f=>[f,createHash('sha256').update(fs.readFileSync(f)).digest('hex')]))};
  fs.writeFileSync(resolve(root,'result.json'),JSON.stringify(report,null,2),{flag:'wx'});guard(true);console.log(JSON.stringify({passed:true,cases:results.length,results,root,sql_connections:0}));
 }catch(e){fs.writeFileSync(resolve(root,'first-failure.json'),JSON.stringify({message:e.message,completed:results},null,2),{flag:'wx'});throw e;}
}else throw Error('Use --reproduce, --test or --additional');
