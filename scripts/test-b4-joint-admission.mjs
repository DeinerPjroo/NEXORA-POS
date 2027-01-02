// File-only diagnostic scope. Never bootstrap Laravel or issue runtime authority.
import fs from 'node:fs';
import {resolve,relative,isAbsolute} from 'node:path';
import {randomUUID,createHash} from 'node:crypto';
import {spawn} from 'node:child_process';
import assert from 'node:assert/strict';
import {TaskBudget} from './lib/b4-task-budget.mjs';
import {authenticatedFrame,decodeFrame} from './lib/b4-ddl-coordinator.mjs';
import {readSafePointBudget} from './lib/b4-safe-point-supervisor.mjs';
import {infrastructurePolicy,infrastructurePolicySha} from './lib/b4-infrastructure-time.mjs';
import {assertContinuityLease,createContinuityKey} from './lib/b4-continuity-lease.mjs';
import {consistentAllocatedBytes,recordFirstStorageFault} from './lib/b4-storage-measurement.mjs';

const hash=b=>createHash('sha256').update(b).digest('hex');
const pointer=JSON.parse(fs.readFileSync('.runtime/b4-final-20261226/joint-diagnosis-budget.private.json'));
const task=new TaskBudget(pointer.root,pointer.header_sha256);
if(task.read().header.authorization!=='joint-admission-diagnosis-20270101')throw Error('Diagnostic authorization required');
const beneath=p=>{const r=relative(pointer.root,resolve(p));if(!r||r.startsWith('..')||isAbsolute(r))throw Error('Synthetic path outside diagnostic task');return resolve(p);};
function guard(){
 const v=fs.statfsSync(pointer.root);if(v.bavail*v.bsize<8*1024**3)throw Error('Physical floor');
 const used=consistentAllocatedBytes(pointer.root).bytes+4*1024**2;
 const s=task.read();task.admit('diagnosis',Math.max(used,s.leases.diagnosis.observed),65536);
 task.observe('diagnosis',Math.max(used,s.leases.diagnosis.observed));
}
async function waitFile(path){const end=performance.now()+5000;while(!fs.existsSync(path)){if(performance.now()>end)throw Error('Synthetic barrier timeout');await new Promise(r=>setTimeout(r,5));}}
if(process.argv[2]==='--worker'){
 const f=beneath(process.argv[3]),input=JSON.parse(fs.readFileSync(f));beneath(input.root);
 const ledger=new TaskBudget(input.root,input.header);
 await waitFile(beneath(input.go));
 try{
  if(input.mode==='reserve')ledger.reserve(input.id,60);
  else if(input.mode==='observe')ledger.observe('integration-080c',input.amount);
  else throw Error('Synthetic mode rejected');
  fs.writeFileSync(beneath(input.result),JSON.stringify({accepted:true}));
 }catch(e){fs.writeFileSync(beneath(input.result),JSON.stringify({accepted:false,code:e.code??null}));}
}else{
 guard();
 const root=resolve(pointer.root,'synthetic-'+randomUUID());fs.mkdirSync(root);
 const make=(name,header)=>TaskBudget.create(resolve(root,name),header,{inheritAclFrom:root});
 const ledger=make('ledger',{task_id:'SYNTHETIC-NO-AUTHORITY',floor:4971790336,pending:0,cap:478150656,global:5637144576});
 ledger.reserve('integration-080c',461373440);ledger.observe('integration-080c',133361664);
 const context={...infrastructurePolicy.profile,id:'unit-'+randomUUID(),sha:hash('synthetic-context'),run_root:root,storage_policy_version:2,infrastructure_time_sha256:infrastructurePolicySha,task_budget_root:ledger.root,task_budget_sha256:ledger.expected};
 const checkpoint=()=>{const s=ledger.read();return ledger.sealSnapshot({id:context.id,context_sha:context.sha,policy_version:2,global_variation_charged:false,sequence:1,measurement_complete:true,inventory_at:Date.now(),reserve:20971520,owned:s.leases['integration-080c'].observed-20971520,conservative_additional:s.leases['integration-080c'].observed,task_budget_header:ledger.expected,task_charged:s.charged,task_committed:s.committed,task_available:s.header.cap-s.committed},s);};
 const publish=b=>fs.writeFileSync(resolve(root,'storage-latest.json'),JSON.stringify(b));
 let snapshot=checkpoint();publish(snapshot);
 const results=[];
 const check=async(name,fn)=>{guard();await fn();results.push({name,passed:true});console.log(JSON.stringify({name,passed:true}));};
 const rejected=(fn,predicate)=>{let error;try{fn();}catch(e){error=e;}assert(error);assert.equal(error.message,'Joint reservation admission rejected');assert.equal(error.diagnostic.predicate,predicate);return error;};
 const worker=(name,input)=>{
  const f=resolve(root,name+'.input.json');fs.writeFileSync(f,JSON.stringify(input));
  const child=spawn(process.execPath,[import.meta.filename,'--worker',f],{windowsHide:true,stdio:['ignore','pipe','pipe']});
  let stderr='';child.stderr.on('data',b=>stderr+=b);child.stdout.resume();
  const done=new Promise((yes,no)=>{child.once('error',no);child.once('close',code=>code===0?yes():no(Error('Synthetic child failed: '+stderr)));});
  return {child,done};
 };
 await check('coherent_signed_checkpoint_and_journal',()=>{
  const value=decodeFrame(snapshot.task_budget_frame,fs.readFileSync(resolve(ledger.root,'key.private'),'utf8')).value;
  assert.equal(value.task_budget_revision,ledger.read().digest);
  assert.equal(readSafePointBudget(context,20971520).conservative_additional,133361664);
 });
 await check('same_observation_older_revision_is_not_itself_admit_predicate',()=>{
  ledger.reserve('other',1);assert(snapshot.task_budget_sequence<ledger.read().seq);
  assert.doesNotThrow(()=>readSafePointBudget(context,20971520));
 });
 await check('single_read_checkpoint_authentication_gap_characterized_not_approved',()=>{
  publish({...snapshot,task_budget_revision:hash('wrong'),task_budget_frame:{...snapshot.task_budget_frame,mac:'0'.repeat(64)}});
  assert.doesNotThrow(()=>readSafePointBudget(context,20971520));publish(snapshot);
 });
 await check('below_current_high_water_rejected_with_exact_operands',()=>{
  ledger.observe('integration-080c',133365760);
  const e=rejected(()=>readSafePointBudget(context,20971520),'measurement_below_high_water');
  assert.equal(e.diagnostic.measured,133361664);assert.equal(e.diagnostic.observed,133365760);
  assert.equal(e.diagnostic.requested,20971520);assert(e.diagnostic.available_from_measured>20971520);
  assert.equal(e.diagnostic.checkpoint.journal_sequence,snapshot.task_budget_sequence);
  assert.equal(e.diagnostic.journal_sequence,ledger.read().seq);
  fs.writeFileSync(resolve(root,'below-high-water.json'),JSON.stringify(e.diagnostic));
 });
 await check('new_coherent_publication_accepted',()=>{snapshot=checkpoint();publish(snapshot);assert.doesNotThrow(()=>readSafePointBudget(context,20971520));});
 await check('identity_and_context_rejected',()=>{
  assert.throws(()=>readSafePointBudget({...context,id:'unit-foreign'},0),/identity rejected/);
  assert.throws(()=>readSafePointBudget({...context,sha:hash('foreign')},0),/identity rejected/);
  publish({...snapshot,task_budget_header:hash('foreign')});assert.throws(()=>readSafePointBudget(context),/Joint checkpoint mismatch/);publish(snapshot);
 });
 await check('missing_invalid_and_overcapacity_predicates',()=>{
  rejected(()=>ledger.admit('absent',0),'lease_missing');
  rejected(()=>ledger.admit('integration-080c',NaN),'measurement_invalid');
  rejected(()=>ledger.admit('integration-080c',133365760,-1),'forecast_invalid');
  rejected(()=>ledger.admit('integration-080c',133365760,461373440),'lease_capacity_exceeded');
 });
 await check('all_admission_decisions_unchanged',()=>{
  // Exhaust the original boolean expression over missing/closed/open leases,
  // boundary, non-finite, unsafe and incorrectly typed inputs.
  const original=TaskBudget.prototype.admit,values=[undefined,null,-1,0,1,9,10,11,NaN,Infinity,Number.MAX_SAFE_INTEGER+1,'1'];
  let cases=0;
  for(const l of [undefined,{closed:true,observed:1,maximum:10},{closed:false,observed:1,maximum:10}])for(const m of values)for(const f of values){
   const forecast=f===undefined?0:f,integer=n=>Number.isSafeInteger(n)&&n>=0;
   const reject=!l||l.closed||!integer(forecast)||!integer(m)||m<l.observed||m+forecast>l.maximum;
   const state={header:{floor:0,cap:10,global:10},charged:0,committed:10,seq:1,digest:hash('test'),leases:l?{a:l}:{}};
   let accepted=true;try{original.call({read:()=>state,expected:hash('header')},'a',m,f);}catch{accepted=false;}
   assert.equal(accepted,!reject);cases++;
  }
  assert.equal(cases,432);
 });
 await check('concurrent_publication_reproduces_stale_measurement_fail_closed',async()=>{
  snapshot=checkpoint();publish(snapshot);const before=JSON.parse(fs.readFileSync(resolve(root,'storage-latest.json')));
  const go=resolve(root,'publication.go'),result=resolve(root,'publication.result.json');
  const w=worker('publisher',{root:ledger.root,header:ledger.expected,mode:'observe',amount:133369856,go,result});
  try{fs.writeFileSync(go,'go');await w.done;assert(JSON.parse(fs.readFileSync(result)).accepted);
   rejected(()=>ledger.admit('integration-080c',before.conservative_additional,20971520),'measurement_below_high_water');
   snapshot=checkpoint();publish(snapshot);assert.doesNotThrow(()=>readSafePointBudget(context,20971520));
  }finally{if(w.child.exitCode===null){w.child.kill();await w.done;}}
 });
 await check('simultaneous_reservations_never_overbook',async()=>{
  const l=make('race-ledger',{task_id:'SYNTHETIC-RACE',floor:0,pending:0,cap:100,global:100});
  const go=resolve(root,'race.go');const children=['a','b'].map(id=>worker('race-'+id,{root:l.root,header:l.expected,mode:'reserve',id,go,result:resolve(root,'race-'+id+'.result.json')}));
  try{fs.writeFileSync(go,'go');await Promise.all(children.map(c=>c.done));assert.equal(l.read().committed,60);assert.equal(['a','b'].filter(id=>JSON.parse(fs.readFileSync(resolve(root,'race-'+id+'.result.json'))).accepted).length,1);}
  finally{for(const w of children)if(w.child.exitCode===null){w.child.kill();await w.done;}}
 });
 await check('closed_lease_rejected',()=>{ledger.retain('integration-080c');rejected(()=>ledger.admit('integration-080c',461373440),'lease_closed');});
 const corrupt=(name,change)=>{const d=resolve(root,name);fs.mkdirSync(d);for(const f of ['header.json','key.private','journal.jsonl'])fs.copyFileSync(resolve(ledger.root,f),resolve(d,f));change(d);return new TaskBudget(d,ledger.expected);};
 await check('header_identity_tampering_rejected',()=>assert.throws(()=>new TaskBudget(ledger.root,hash('wrong')).read(),/header changed/));
 await check('journal_HMAC_tampering_rejected',()=>{
  const l=corrupt('bad-hmac',d=>{const p=resolve(d,'journal.jsonl'),lines=fs.readFileSync(p,'utf8').trimEnd().split('\n'),frame=JSON.parse(lines[0]);frame.mac='0'.repeat(64);lines[0]=JSON.stringify(frame);fs.writeFileSync(p,lines.join('\n')+'\n');});assert.throws(()=>l.read(),{code:'DDL_AUTH'});
 });
 await check('authenticated_wrong_predecessor_digest_rejected',()=>{
  const l=corrupt('bad-chain',d=>{const p=resolve(d,'journal.jsonl'),key=fs.readFileSync(resolve(d,'key.private'),'utf8'),lines=fs.readFileSync(p,'utf8').trimEnd().split('\n'),v=decodeFrame(JSON.parse(lines[0]),key).value;v.prev=hash('wrong');lines[0]=JSON.stringify(authenticatedFrame(v,key));fs.writeFileSync(p,lines.join('\n')+'\n');});assert.throws(()=>l.read(),/chain rejected/);
 });
 await check('checkpoint_HMAC_verifier_rejects_tampering',()=>{const bad={...snapshot.task_budget_frame,mac:'0'.repeat(64)};assert.throws(()=>decodeFrame(bad,fs.readFileSync(resolve(ledger.root,'key.private'),'utf8')),{code:'DDL_AUTH'});});
 await check('STOP_and_missing_supervisor_communication_rejected',()=>{
  const d=resolve(root,'continuity');fs.mkdirSync(d);const c={id:'unit-'+randomUUID(),sha:hash('continuity'),run_root:d,continuity_required:true,stop_file:resolve(d,'STOP'),continuity_key_sha256:createContinuityKey(d)};
  fs.writeFileSync(c.stop_file,'controlled STOP');assert.throws(()=>assertContinuityLease(c),{code:'SUPERVISOR_COMMUNICATION'});
  // Separate isolated context proves missing channel rejection without clearing STOP.
  const other={...c,stop_file:resolve(d,'never-issued-STOP')};assert.throws(()=>assertContinuityLease(other),{code:'SUPERVISOR_COMMUNICATION'});
 });
 await check('first_rejected_generation_preserved_without_secrets',()=>{
  const e=rejected(()=>ledger.admit('integration-080c',133361664),'lease_closed'),f=resolve(root,'first-failure.json');
  recordFirstStorageFault(f,e,null);const first=fs.readFileSync(f,'utf8');
  recordFirstStorageFault(f,rejected(()=>ledger.admit('absent',0),'lease_missing'),null);
  assert.equal(fs.readFileSync(f,'utf8'),first);assert.equal(JSON.parse(first).supervisor_diagnostic.predicate,'lease_closed');
  for(const secret of [ledger.root,fs.readFileSync(resolve(ledger.root,'key.private'),'utf8')])assert(!first.includes(secret));
 });
 await check('invalid_identifier_object_never_enters_diagnostic',()=>{
  const id={toString:()=> 'absent',sensitive:'synthetic-secret'};
  const e=rejected(()=>ledger.admit(id,0),'lease_missing');assert.equal(e.diagnostic.lease_id,null);
  assert(!JSON.stringify(e.diagnostic).includes('synthetic-secret'));
 });
 guard();
 const report={passed:true,cases:results.length,results,sql:0,browsers:0,acceptance_behavior_changed:false,historical_root_cause_confirmed:false,limitations:['Node single-read does not enforce checkpoint/journal revision equality or verify checkpoint frame; HMAC test exercises existing verifier, not automatic Node enforcement.','Concurrent model demonstrates a possible predicate; it does not recover the missing historical operands.'],sources:Object.fromEntries(['scripts/lib/b4-task-budget.mjs','scripts/lib/b4-safe-point-supervisor.mjs',import.meta.filename].map(f=>[f===import.meta.filename?'scripts/test-b4-joint-admission.mjs':f,hash(fs.readFileSync(f))]))};
 fs.writeFileSync(resolve(root,'results.json'),JSON.stringify(report,null,2),{flag:'wx'});
 console.log(JSON.stringify({passed:true,cases:report.cases,evidence:relative(pointer.root,root)}));
}
