// Directed file-only regression. Synthetic identities have no runtime authority.
import fs from 'node:fs';
import {resolve,relative,isAbsolute} from 'node:path';
import {randomUUID,createHash} from 'node:crypto';
import {spawn,execFileSync} from 'node:child_process';
import assert from 'node:assert/strict';
import {TaskBudget} from './lib/b4-task-budget.mjs';
import {authenticatedFrame} from './lib/b4-ddl-coordinator.mjs';
import {readSafePointBudget} from './lib/b4-safe-point-supervisor.mjs';
import {infrastructurePolicy,infrastructurePolicySha} from './lib/b4-infrastructure-time.mjs';
import {createContinuityKey} from './lib/b4-continuity-lease.mjs';
import {consistentAllocatedBytes} from './lib/b4-storage-measurement.mjs';

const sha=b=>createHash('sha256').update(b).digest('hex');
const pointer=JSON.parse(fs.readFileSync('.runtime/b4-final-20261226/joint-node-reader-budget.private.json'));
const task=new TaskBudget(pointer.root,pointer.header_sha256);
if(task.read().header.authorization!=='joint-node-reader-20270101')throw Error('Wrong directed task');
const beneath=p=>{const path=resolve(p),rel=relative(pointer.root,path);if(!rel||rel.startsWith('..')||isAbsolute(rel))throw Error('Synthetic path outside directed task');return path;};
const pause=ms=>Atomics.wait(new Int32Array(new SharedArrayBuffer(4)),0,0,ms);
const waitSync=(p,ms=350)=>{const end=performance.now()+ms;while(!fs.existsSync(p)){if(performance.now()>end)throw Error('Synthetic barrier deadline');pause(1);}};
const wait=async(p,ms=5000)=>{const end=performance.now()+ms;while(!fs.existsSync(p)){if(performance.now()>end)throw Error('Synthetic startup deadline');await new Promise(r=>setTimeout(r,5));}};
function guard(){
 const st=fs.statfsSync(pointer.root);if(st.bavail*st.bsize<8*1024**3)throw Error('Physical floor');
 const s=task.read(),used=Math.max(s.leases.reader.observed,consistentAllocatedBytes(pointer.root).bytes+6*1024**2);
 task.admit('reader',used,65536);task.observe('reader',used);
}
function publish(d,overrides={},state=d.ledger.read()){
 const amount=state.leases['integration-080c'].observed;
 const record={id:d.c.id,context_sha:d.c.sha,sequence:1,policy_version:2,global_variation_charged:false,measurement_complete:true,inventory_at:Date.now(),reserve:20971520,owned:amount-20971520,conservative_additional:amount,cumulative_conservative:state.header.floor+state.committed,task_budget_header:d.ledger.expected,task_charged:state.charged,task_committed:state.committed,task_available:state.header.cap-state.committed,...overrides};
 const sealed=d.ledger.sealSnapshot(record,state);fs.writeFileSync(resolve(d.c.run_root,'storage-latest.json'),JSON.stringify(sealed));return sealed;
}
function rewriteSigned(d,changes){
 const path=resolve(d.c.run_root,'storage-latest.json'),value=JSON.parse(fs.readFileSync(path));delete value.task_budget_frame;Object.assign(value,changes);
 fs.writeFileSync(path,JSON.stringify({...value,task_budget_frame:authenticatedFrame(value,fs.readFileSync(resolve(d.ledger.root,'key.private'),'utf8'))}));
}
const php=String.raw`
require getcwd().'/scripts/lib/B4OwnedStoragePolicy.php';
require getcwd().'/scripts/lib/B4TaskBudget.php';
$input=json_decode(file_get_contents($argv[1]),true,32,JSON_THROW_ON_ERROR);
$p=json_decode(file_get_contents(getcwd().'/.runtime/b4-final-20261226/joint-node-reader-budget.private.json'),true,32,JSON_THROW_ON_ERROR);
$norm=static fn($v)=>strtolower(str_replace(chr(92),'/',$v));
$c=$input['context'];if(!str_starts_with($c['id'],'unit-')||!str_starts_with($norm(realpath($c['run_root'])),$norm($p['root']).'/'))throw new RuntimeException('Synthetic scope');
if(($input['mode']??'')==='advance'){
 file_put_contents($input['ready'],'ready');$end=hrtime(true)+5000000000;
 while(!file_exists($input['go'])){if(hrtime(true)>$end)throw new RuntimeException('Barrier timeout');usleep(1000);clearstatcache();}
 $l=new B4TaskBudget($c['task_budget_root'],$c['task_budget_sha256']);$s=$l->transaction('observe',$c['task_budget_lease'],133365760);
 file_put_contents($input['done'],'done');exit(0);
}
$events=[];$observer=static function($phase,$data)use(&$events,$input){$events[]=['phase'=>$phase,...$data];if(($input['pause_phase']??'')===$phase){file_put_contents($input['go'],'go');$end=hrtime(true)+350000000;while(!file_exists($input['done'])){if(hrtime(true)>$end)throw new RuntimeException('Barrier timeout');usleep(1000);clearstatcache();}}};
try{$v=B4OwnedStoragePolicy::readAndValidate($c,(int)disk_free_space(getcwd()),null,$observer);echo json_encode(['accepted'=>true,'additional'=>$v,'events'=>$events]);}
catch(B4StorageReadException $e){echo json_encode(['accepted'=>false,'reason'=>$e->reason,'diagnostic'=>$e->diagnostic,'events'=>$events]);}
`;

if(process.argv[2]==='--worker'){
 const input=JSON.parse(fs.readFileSync(beneath(process.argv[3]))),root=beneath(input.context.run_root);
 if(!input.context.id.startsWith('unit-'))throw Error('Synthetic worker identity');
 const ledger=new TaskBudget(beneath(input.context.task_budget_root),input.context.task_budget_sha256),d={c:input.context,ledger};
 fs.writeFileSync(beneath(input.ready),'ready');await wait(beneath(input.go));
 if(input.mode==='publish'){ledger.observe('integration-080c',133365760);publish(d);}
 else if(input.mode==='checkpoint')publish(d,{sequence:2});
 else if(input.mode==='php-read')throw Error('Use PHP read mode');
 else throw Error('Synthetic worker mode');
 fs.writeFileSync(beneath(input.done),'done');
}else{
 guard();const root=resolve(pointer.root,'tests-'+randomUUID());fs.mkdirSync(root);
 let serial=0;const results=[];
 const dataset=()=>{
  guard();const dir=resolve(root,'case-'+(++serial));fs.mkdirSync(dir);
  const ledger=TaskBudget.create(resolve(dir,'ledger'),{task_id:'SYNTHETIC-PAIR-NO-AUTHORITY',floor:4971790336,pending:0,cap:478150656,global:5637144576},{inheritAclFrom:dir});
  ledger.reserve('integration-080c',461373440);ledger.observe('integration-080c',133361664);
  const c={...infrastructurePolicy.profile,id:'unit-'+randomUUID(),sha:sha(randomUUID()),run_root:dir,stop_file:resolve(dir,'STOP'),storage_policy_version:2,infrastructure_time_sha256:infrastructurePolicySha,task_budget_root:ledger.root,task_budget_sha256:ledger.expected};
  const d={c,ledger};publish(d);return d;
 };
 const read=(d,observer,forecast=20971520)=>readSafePointBudget(d.c,forecast,{observer});
 const events=()=>{const rows=[];return {rows,observer:(phase,data)=>rows.push({phase,...data})};};
 const reject=(fn,code,condition)=>{let e;try{fn();}catch(err){e=err;}assert(e,'Invalid state accepted');if(code)assert.equal(e.code,code);if(condition)assert.equal(e.diagnostic?.condition??e.diagnostic?.predicate,condition);return e;};
 const check=async(name,fn)=>{guard();const detail=await fn();results.push({name,passed:true,...detail});console.log(JSON.stringify({name,passed:true}));};
 const phpRead=(d,extra={})=>{
  const input=resolve(d.c.run_root,'php-'+randomUUID()+'.json');fs.writeFileSync(input,JSON.stringify({context:d.c,...extra}));
  return JSON.parse(execFileSync('C:/xampp/php/php.exe',['-r',php,input],{encoding:'utf8',windowsHide:true,timeout:10000}));
 };
 async function start(d,mode,language='node'){
  const suffix=randomUUID(),input={context:d.c,mode,ready:resolve(d.c.run_root,'ready-'+suffix),go:resolve(d.c.run_root,'go-'+suffix),done:resolve(d.c.run_root,'done-'+suffix)};
  const file=resolve(d.c.run_root,'worker-'+suffix+'.json');fs.writeFileSync(file,JSON.stringify(input));
  const args=language==='php'?['-r',php,file]:[import.meta.filename,'--worker',file];
  const child=spawn(language==='php'?'C:/xampp/php/php.exe':process.execPath,args,{windowsHide:true,stdio:['ignore','pipe','pipe']});
  let stderr='';child.stderr.on('data',b=>stderr+=b);child.stdout.resume();
  const done=new Promise((yes,no)=>{child.once('error',no);child.once('close',code=>code===0?yes():no(Error('Synthetic worker failed: '+stderr)));});
  try{await wait(input.ready);return {input,child,done};}catch(e){if(child.exitCode===null)child.kill();await done.catch(()=>{});throw e;}
 }
 const drain=async w=>{if(w.child.exitCode===null)w.child.kill();await w.done.catch(()=>{});};
 await check('coherent_Node_PHP_pair_and_no_hidden_third_read',()=>{
  const d=dataset(),ev=events(),original=d.ledger.read;
  const result=read(d,ev.observer);assert.equal(result.conservative_additional,133361664);assert.equal(phpRead(d).additional,133361664);
  assert.deepEqual(ev.rows.filter(e=>e.phase.startsWith('journal_')).map(e=>e.phase),['journal_before','journal_after']);
  assert.equal(ev.rows.filter(e=>e.phase==='accepted').length,1);
  // Instrument the actual public read method: no hidden admit() ledger read.
  let calls=0;TaskBudget.prototype.read=function(){calls++;return original.call(this);};
  try{read(d);assert.equal(calls,2);}finally{TaskBudget.prototype.read=original;}
 });
 await check('concurrent_Node_publication_retries_to_exact_new_pair',async()=>{
  const d=dataset(),w=await start(d,'publish');let once=false;const rows=[];
  try{const r=read(d,(phase,data)=>{rows.push({phase,...data});if(phase==='checkpoint_before'&&!once){once=true;fs.writeFileSync(w.input.go,'go');waitSync(w.input.done);}});await w.done;assert.equal(r.conservative_additional,133365760);assert(rows.some(e=>e.phase==='retry'&&e.condition==='revision_changed_during_read'));assert.equal(rows.filter(e=>e.phase==='accepted').length,1);}
  finally{await drain(w);}
 });
 await check('concurrent_PHP_writer_Node_reader_never_admits_stale_pair',async()=>{
  const d=dataset(),w=await start(d,'advance','php');let once=false;
  try{const e=reject(()=>read(d,phase=>{if(phase==='checkpoint_before'&&!once){once=true;fs.writeFileSync(w.input.go,'go');waitSync(w.input.done);}}),'STORAGE_READ_INCONSISTENT','journal_ahead_of_checkpoint');assert.equal(e.diagnostic.attempts,4);await w.done;publish(d);assert.equal(read(d).conservative_additional,133365760);}
  finally{await drain(w);}
 });
 await check('PHP_reader_concurrent_Node_publisher_same_protocol',async()=>{
  const d=dataset(),w=await start(d,'publish');
  try{const r=phpRead(d,{pause_phase:'checkpoint_before',go:w.input.go,done:w.input.done});await w.done;assert(r.accepted);assert.equal(r.additional,133365760);assert(r.events.some(e=>e.phase==='retry'));}
  finally{await drain(w);}
 });
 await check('journal_ahead_with_equal_measurement_still_rejected',()=>{
  const d=dataset();d.ledger.reserve('other',1);const ev=events(),e=reject(()=>read(d,ev.observer),'STORAGE_READ_INCONSISTENT','journal_ahead_of_checkpoint');assert.equal(e.diagnostic.attempts,4);assert(!ev.rows.some(r=>r.phase==='accepted'));assert.equal(phpRead(d).accepted,false);
 });
 await check('checkpoint_ahead_rejected_without_retry',()=>{
  const d=dataset(),s=d.ledger.read();publish(d,{}, {...s,seq:s.seq+1});const ev=events(),e=reject(()=>read(d,ev.observer),'STORAGE_GENERATION_INVALID','checkpoint_ahead_of_journal');assert.equal(e.diagnostic.attempts,1);assert.equal(phpRead(d).accepted,false);
 });
 await check('checkpoint_HMAC_and_unsigned_payload_changes_rejected',()=>{
  const d=dataset(),path=resolve(d.c.run_root,'storage-latest.json'),b=JSON.parse(fs.readFileSync(path));b.task_budget_frame.mac='0'.repeat(64);fs.writeFileSync(path,JSON.stringify(b));reject(()=>read(d),'STORAGE_INTEGRITY','checkpoint_authentication');assert.equal(phpRead(d).accepted,false);
  publish(d);const other=JSON.parse(fs.readFileSync(path));other.conservative_additional++;fs.writeFileSync(path,JSON.stringify(other));reject(()=>read(d),'STORAGE_INTEGRITY','checkpoint_authentication');
 });
 await check('signed_digest_mismatch_rejected',()=>{const d=dataset();rewriteSigned(d,{task_budget_revision:'0'.repeat(64)});reject(()=>read(d),'STORAGE_GENERATION_INVALID','generation_digest_mismatch');assert.equal(phpRead(d).accepted,false);});
 await check('identity_context_header_and_reservation_owner_rejected',()=>{
  const d=dataset();for(const bad of [{id:'unit-foreign'},{context_sha:sha('foreign')},{task_budget_header:sha('foreign')}]){publish(d);rewriteSigned(d,bad);reject(()=>read(d),'STORAGE_IDENTITY','checkpoint_or_ledger_identity');}
  publish(d);reject(()=>read({...d,c:{...d.c,task_budget_lease:'other'}}),'STORAGE_IDENTITY','joint_reservation_owner');
 });
 await check('high_water_lower_measurement_never_accepted',()=>{
  const d=dataset();publish(d,{conservative_additional:133361663});const e=reject(()=>read(d),'TASK_BUDGET_ADMISSION','measurement_below_high_water');assert.equal(e.diagnostic.observed,133361664);assert.equal(phpRead(d).accepted,false);
 });
 await check('higher_measurement_without_corresponding_observation_rejected',()=>{const d=dataset();publish(d,{conservative_additional:133361665});reject(()=>read(d),'STORAGE_GENERATION_INVALID','generation_accounting_mismatch');});
 await check('charged_committed_available_and_cumulative_require_exact_generation',()=>{
  const d=dataset();for(const key of ['task_charged','task_committed','task_available','cumulative_conservative']){const s=publish(d);publish(d,{[key]:s[key]+1});reject(()=>read(d),'STORAGE_GENERATION_INVALID','generation_accounting_mismatch');}
 });
 await check('closed_reservation_rejected',()=>{const d=dataset();d.ledger.retain('integration-080c');publish(d);reject(()=>read(d),'STORAGE_CONTEXT_CLOSED','lease_closed');assert.equal(phpRead(d).accepted,false);});
 await check('incomplete_missing_and_oversized_checkpoints_rejected',()=>{
  const d=dataset(),path=resolve(d.c.run_root,'storage-latest.json');fs.writeFileSync(path,'{"incomplete":');reject(()=>read(d),'STORAGE_INTEGRITY','checkpoint_incomplete');fs.renameSync(path,path+'.retained');reject(()=>read(d),'STORAGE_COMMUNICATION','checkpoint_unavailable');fs.writeFileSync(path,' '.repeat(524289));reject(()=>read(d),'STORAGE_INTEGRITY','checkpoint_bound');
 });
 await check('incomplete_and_invalid_journal_HMAC_fail_closed',()=>{
  const d=dataset(),path=resolve(d.ledger.root,'journal.jsonl'),raw=fs.readFileSync(path,'utf8');fs.appendFileSync(path,'partial');reject(()=>read(d),'STORAGE_JOURNAL_INCOMPLETE','journal_incomplete');
  fs.renameSync(path,path+'.partial-retained');const rows=raw.trimEnd().split('\n'),first=JSON.parse(rows[0]);first.mac='0'.repeat(64);rows[0]=JSON.stringify(first);fs.writeFileSync(path,rows.join('\n')+'\n');reject(()=>read(d),'STORAGE_INTEGRITY','journal_authentication_or_unavailable');
 });
 await check('stale_future_and_incomplete_inventory_rejected',()=>{
  const d=dataset();for(const bad of [{inventory_at:Date.now()-10001},{inventory_at:Date.now()+60000},{measurement_complete:false}]){publish(d,bad);reject(()=>read(d),'INVENTORY_STALE');}
 });
 await check('STOP_before_and_during_collect_rejected',()=>{
  const d=dataset();fs.writeFileSync(d.c.stop_file,'controlled');reject(()=>read(d),'STORAGE_CONTEXT_CLOSED','stop_present');
  const other=dataset();reject(()=>read(other,phase=>{if(phase==='checkpoint_before')fs.writeFileSync(other.c.stop_file,'controlled');}),'STORAGE_CONTEXT_CLOSED','stop_present');
 });
 const continuity=d=>{
  const c=d.c;c.continuity_required=true;c.continuity_key_sha256=createContinuityKey(c.run_root);const key=fs.readFileSync(resolve(c.run_root,'continuity-key.private'),'utf8'),worker=resolve(c.run_root,'worker.synthetic.jsonl');
  const cfg={phase:'directed',owner_pid:process.pid,context_sha:c.sha,lease_ms:900000,heartbeat_ms:5000,worker_file:worker,time_policy_sha256:infrastructurePolicySha,started_mono_ns:process.hrtime.bigint().toString()};
  const file=resolve(c.run_root,'continuity-directed.config.private.json');fs.writeFileSync(file,JSON.stringify(cfg));const binding={id:c.id,context_sha:c.sha,phase:'directed',owner_pid:process.pid,worker_pid:process.pid,config_sha:sha(fs.readFileSync(file))};
  fs.writeFileSync(resolve(c.run_root,'continuity-active.private.json'),JSON.stringify(authenticatedFrame(binding,key)));
  fs.writeFileSync(worker,JSON.stringify(authenticatedFrame({id:c.id,context_sha:c.sha,pid:process.pid,owner_pid:process.pid,phase:'directed',state:'open',power_request:true,mono_ns:process.hrtime.bigint().toString()},key))+'\n');return {file,key,binding,cfg,worker};
 };
 await check('signed_synthetic_supervisor_owner_verified_and_change_rejected',()=>{
  const d=dataset(),v=continuity(d);assert.equal(read(d).conservative_additional,133361664);
  const cfg={...v.cfg,owner_pid:process.pid+100000};fs.writeFileSync(v.file,JSON.stringify(cfg));v.binding.config_sha=sha(fs.readFileSync(v.file));fs.writeFileSync(resolve(d.c.run_root,'continuity-active.private.json'),JSON.stringify(authenticatedFrame(v.binding,v.key)));reject(()=>read(d),'STORAGE_COMMUNICATION','context_guard_unavailable');
 });
 await check('supervisor_channel_loss_mid_read_rejected',()=>{
  const d=dataset(),v=continuity(d);reject(()=>read(d,phase=>{if(phase==='checkpoint_before')fs.renameSync(v.worker,v.worker+'.retained');}),'STORAGE_COMMUNICATION','context_guard_unavailable');
 });
 await check('writer_lock_four_attempts_and_owner_change_rejected',()=>{
  const d=dataset(),lock=resolve(d.ledger.root,'write.lock');fs.writeFileSync(lock,'owner-A');const ev=events(),e=reject(()=>read(d,ev.observer),'STORAGE_LOCK_UNAVAILABLE','writer_lock_busy');assert.equal(e.diagnostic.attempts,4);assert.equal(ev.rows.filter(e=>e.phase==='retry').length,3);
  const other=dataset(),p=resolve(other.ledger.root,'write.lock');fs.writeFileSync(p,'owner-A');reject(()=>read(other,phase=>{if(phase==='writer_lock_seen')fs.writeFileSync(p,'owner-B');}),'STORAGE_LOCK_LOST','writer_lock_owner_changed');
 });
 await check('four_attempts_bound_under_continuous_publication',()=>{
  const d=dataset(),ev=events();const e=reject(()=>read(d,(phase,data)=>{ev.observer(phase,data);if(phase==='checkpoint_before')publish(d,{sequence:data.attempt+1});}),'STORAGE_READ_INCONSISTENT','revision_changed_during_read');assert.equal(e.diagnostic.attempts,4);assert(!ev.rows.some(e=>e.phase==='accepted'));
 });
 await check('real_500ms_deadline_rejects_before_acceptance',()=>{
  const d=dataset(),rows=[];let slept=false;const e=reject(()=>read(d,(phase,data)=>{rows.push({phase,...data});if(phase==='checkpoint_before'&&!slept){slept=true;pause(505);}}),'STORAGE_READ_INCONSISTENT','read_deadline');assert(e.diagnostic.elapsed_ms>=500);assert.equal(e.diagnostic.attempts,1);assert(!rows.some(r=>r.phase==='accepted'));return {elapsed_ms:e.diagnostic.elapsed_ms};
 });
 await check('first_failure_preserved_when_retry_hits_deadline',()=>{
  const d=dataset();d.ledger.reserve('other',1);const e=reject(()=>read(d,phase=>{if(phase==='retry')pause(505);}),'STORAGE_READ_INCONSISTENT','read_deadline');assert.equal(e.diagnostic.first_condition,'journal_ahead_of_checkpoint');assert(e.diagnostic.elapsed_ms>=500);
 });
 await check('diagnostic_sink_failure_is_not_swallowed_or_retried',()=>{const d=dataset();let n=0;reject(()=>read(d,()=>{n++;throw Error('synthetic diagnostic outage');}),'STORAGE_COMMUNICATION','diagnostic_sink_unavailable');assert.equal(n,1);});
 await check('no_second_reservation_or_charge_on_Node_PHP_reads',()=>{
  const d=dataset(),before=d.ledger.read();assert(phpRead(d).accepted);read(d);assert(phpRead(d).accepted);const after=d.ledger.read();assert.equal(after.seq,before.seq);assert.equal(after.digest,before.digest);assert.equal(after.charged,before.charged);assert.equal(after.committed,before.committed);
 });
 await check('six_admit_predicates_and_432_decisions_unchanged',()=>{
  const l=TaskBudget.create(resolve(root,'matrix'),{task_id:'SYNTHETIC-MATRIX',floor:0,pending:0,cap:10,global:10},{inheritAclFrom:root}),values=[undefined,null,-1,0,1,9,10,11,NaN,Infinity,Number.MAX_SAFE_INTEGER+1,'1'];let count=0;
  for(const lease of [undefined,{closed:true,observed:1,maximum:10},{closed:false,observed:1,maximum:10}])for(const m of values)for(const raw of values){const f=raw===undefined?0:raw,integer=n=>Number.isSafeInteger(n)&&n>=0,expected=!lease||lease.closed||!integer(f)||!integer(m)||m<lease.observed||m+f>lease.maximum;l.read=()=>({header:{floor:0,cap:10,global:10},charged:0,committed:10,seq:1,digest:sha('matrix'),leases:lease?{a:lease}:{}});let accepted=true;try{l.admit('a',m,raw);}catch{accepted=false;}assert.equal(accepted,!expected);count++;}assert.equal(count,432);
 });
 guard();const sources=['scripts/lib/b4-task-budget.mjs','scripts/lib/b4-safe-point-supervisor.mjs','scripts/lib/B4TaskBudget.php','scripts/lib/B4OwnedStoragePolicy.php','scripts/lib/b4-continuity-lease.mjs','scripts/test-b4-joint-node-read.mjs'];const report={passed:true,cases:results.length,results,SQL:0,new_SQL_fixtures:0,browsers:0,operational_contexts:0,historical_cause_confirmed:false,source_sha256:Object.fromEntries(sources.map(f=>[f,sha(fs.readFileSync(f))]))};fs.writeFileSync(resolve(root,'results.json'),JSON.stringify(report,null,2),{flag:'wx'});console.log(JSON.stringify({passed:true,cases:report.cases,evidence:relative(pointer.root,root)}));
}
