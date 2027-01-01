// Affected-consumer regressions: real file protocol, no SQL/old identities.
import fs from 'node:fs';
import {resolve} from 'node:path';
import {randomUUID,randomBytes,createHash} from 'node:crypto';
import {spawn} from 'node:child_process';
import assert from 'node:assert/strict';
import {TaskBudget} from './lib/b4-task-budget.mjs';
import {SafePointSupervisor,SAFE_RESERVE} from './lib/b4-safe-point-supervisor.mjs';
import {SafePointDdlCoordinator} from './lib/b4-safe-point-ddl.mjs';
import {initializeDdlControl,issueDdlChannel} from './lib/b4-ddl-coordinator.mjs';
const p=JSON.parse(fs.readFileSync('.runtime/b4-final-20261226/firefox-inventory-fix-budget.private.json')),budget=new TaskBudget(p.root,p.header_sha256);budget.admit('directed-fix',budget.read().leases['directed-fix'].observed,0);
const root=resolve(p.root,'consumer-tests-'+randomUUID().slice(0,8));fs.mkdirSync(root);
const wait=ms=>new Promise(r=>setTimeout(r,ms)),hash=b=>createHash('sha256').update(b).digest('hex'),results=[];
async function fixture(name){
 const dir=resolve(root,name);fs.mkdirSync(dir);fs.mkdirSync(resolve(dir,'data'));fs.mkdirSync(resolve(dir,'source'));fs.writeFileSync(resolve(dir,'source/a'),'stable');
 const c={id:'unit-'+randomUUID(),sha:randomBytes(32).toString('hex'),kind:'directed',purpose:'reservation_coordination_without_sql',authorization:'firefox-inventory-20261231-no-sql',historical_floor:4023877632,maximum_additional:33554432,cumulative_maximum:4294967296,storage_policy_version:2,run_root:dir,stop_file:resolve(dir,'stop.json'),continuity_required:false,anchor_free:fs.statfsSync('.').bavail*fs.statfsSync('.').bsize};
 const d=JSON.stringify({version:2,id:c.id,history:c.historical_floor,reserve:SAFE_RESERVE,preparation_allowance:1048576,baseline_groups:[{name:'source',roots:[resolve(dir,'source')]}],extra_roots:[],watched_parents:[]}),file=resolve(dir,'descriptor.json');fs.writeFileSync(file,d);
 let failure=null;const stop=e=>{failure??=e;if(!fs.existsSync(c.stop_file))fs.writeFileSync(c.stop_file,e.code??'STOP');};
 const s=new SafePointSupervisor(c,{root:resolve('.'),descriptor:file,descriptorSha:hash(d),checkContext:()=>{if(fs.existsSync(c.stop_file))throw Error('STOP');},fail:stop});await s.baseline();s.start();return {c,s,stop,get failure(){return failure;}};
}
try{
 for(const mode of ['normal','stop','lost']){
  const f=await fixture('DDL-'+mode);let ddl,timer;
  try{
   const control=initializeDdlControl(f.c,{});ddl=await new SafePointDdlCoordinator(f.c,control,{checkContext:()=>{if(fs.existsSync(f.c.stop_file))throw Error('STOP');},inventory:f.s,onStop:f.stop,reservation:1048576}).start();
   const {cfg,dir}=issueDdlChannel(f.c,control,{units:{unit:'a'.repeat(64)}}),input=resolve(f.c.run_root,'worker.private.json');fs.writeFileSync(input,JSON.stringify({cfg,dir,mode,data:resolve(f.c.run_root,'data')}));
   const child=spawn(process.execPath,['scripts/test-b4-ddl-coordination.mjs','--worker',input],{windowsHide:true,stdio:['ignore','pipe','pipe']});let errors='';child.stderr.on('data',b=>{errors+=b.toString();});child.stdout.resume();
   if(mode==='stop')timer=setInterval(()=>{if(fs.existsSync(resolve(dir,'permitted.json')))f.stop(Error('STOP requested'));},25);
   const code=await new Promise((yes,no)=>{child.once('close',yes);child.once('error',no);});clearInterval(timer);
   if(mode==='normal'){assert.equal(code,0,errors);await ddl.requireHealthyIdle();assert(!f.failure);assert(f.s.last.measurement_complete);assert(!Object.hasOwn(f.s,'reserved'));}
   if(mode==='stop'){assert.notEqual(code,0);assert(fs.existsSync(resolve(dir,'next-refused.json')));}
   if(mode==='lost'){await wait(250);assert.equal(ddl.firstFailure?.error_code,'DDL_COMMUNICATION');}
   results.push({name:'filesystem_DDL_'+mode,passed:true,real_protocol:true,reservation:1048576,production_SQL_reservation_unchanged:100663296});
  }finally{clearInterval(timer);ddl?.close();try{await f.s.drain();}catch{}}
 }
 {
  const f=await fixture('exclusive-reservation');
  try{const op=()=>f.s.withCapacityReservation({name:'parallel',bytes:1048576,admit:()=>{}},()=>wait(400));const both=await Promise.allSettled([op(),op()]);assert.equal(both.filter(r=>r.status==='fulfilled').length,1);assert.equal(both.filter(r=>r.status==='rejected').length,1);assert(!f.s.capacityOperation&&!f.failure);results.push({name:'concurrent_capacity_owners_rejected',passed:true});}finally{await f.s.drain();}
 }
 {
  const f=await fixture('denied-admission');let launched=false;
  try{await assert.rejects(f.s.withCapacityReservation({name:'denied',bytes:1048576,admit:()=>{throw Error('Denied by existing budget');}},()=>{launched=true;}));assert(!launched&&!f.s.capacityOperation);results.push({name:'denied_budget_never_launches_external_work',passed:true});}finally{try{await f.s.drain();}catch{}}
 }
 const report={passed:true,cases:results.length,results,SQL:0,old_contexts_reused:false,root,source_sha256:Object.fromEntries(['scripts/lib/b4-safe-point-supervisor.mjs','scripts/lib/b4-safe-point-ddl.mjs','scripts/lib/b4-ddl-coordinator.mjs','scripts/test-b4-ddl-coordination.mjs','scripts/test-b4-reservation-ddl.mjs'].map(f=>[f,hash(fs.readFileSync(f))]))};fs.writeFileSync(resolve(root,'result.json'),JSON.stringify(report,null,2),{flag:'wx'});console.log(JSON.stringify(report));
}catch(error){fs.writeFileSync(resolve(root,'failure.json'),JSON.stringify({passed:false,results,message:error.message,stack:error.stack},null,2),{flag:'wx'});console.log(JSON.stringify({passed:false,root,error:error.message}));process.exitCode=1;}
