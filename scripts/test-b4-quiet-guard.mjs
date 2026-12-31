import fs from 'node:fs';
import {resolve} from 'node:path';
import {randomUUID,createHash} from 'node:crypto';
import {execFileSync,spawn} from 'node:child_process';
import assert from 'node:assert/strict';
import {attempt10Context,attempt10Check,attempt10Running} from './lib/b4-attempt10.mjs';
import {SafePointSupervisor,safePointGroups,readSafePointBudget} from './lib/b4-safe-point-supervisor.mjs';
import {fullInventory} from './lib/b4-safe-point-inventory.mjs';
import {ContinuityLease,createContinuityKey,assertContinuityLease,readContinuityFrame} from './lib/b4-continuity-lease.mjs';
import {initializeDdlControl,issueDdlChannel,authenticatedFrame,decodeFrame} from './lib/b4-ddl-coordinator.mjs';
import {SafePointDdlCoordinator} from './lib/b4-safe-point-ddl.mjs';
import {PackageCopier,PackageCopyChannel,packageSourceEntries} from '../local-server/package-copy.mjs';
import {provisionTLS} from '../local-server/tls.mjs';
const ROOT=resolve('.'),BASE=resolve('.runtime/b4-final-20261226'),id=randomUUID(),root=resolve('.runtime/b4-attempt10-'+id);
const hash=p=>createHash('sha256').update(fs.readFileSync(p)).digest('hex'),wait=ms=>new Promise(r=>setTimeout(r,ms));
const physical=()=>{const s=fs.statfsSync(ROOT);return s.bavail*s.bsize;};
if(fs.existsSync(resolve(BASE,'no-sql-5f5122d5-budget-blocked.json')))throw Error('No-SQL quota reconciliation blocked further runs; new authorization required');
assert(physical()>=9*1024**3);fs.mkdirSync(root);
const sid=execFileSync('C:/Windows/System32/whoami.exe',['/user','/fo','csv','/nh'],{encoding:'utf8',windowsHide:true}).match(/S-1-5-[0-9-]+/)[0];
execFileSync('C:/Windows/System32/icacls.exe',[root,'/inheritance:r','/grant:r',`*${sid}:(OI)(CI)F`,'*S-1-5-18:(OI)(CI)F'],{stdio:'pipe',windowsHide:true});
const c={version:1,id,attempt:10,kind:'directed',purpose:'preparation_validation_without_sql',authorization:'5f5122d5-no-sql',historical_floor:2788433920,coordination_version:6,continuity_required:true,continuity_key_sha256:createContinuityKey(root),storage_policy_version:2,owned_inventory_complete:true,maximum_additional:134217728,cumulative_maximum:3221225472,anchor_free:physical(),run_root:root,stop_file:resolve(BASE,'supervision',`attempt10-${id}.stop.json`)};
const descriptor=resolve(root,'inventory-descriptor.json');
fs.writeFileSync(descriptor,JSON.stringify({version:2,id,history:c.historical_floor,reserve:20971520,preparation_allowance:2097152,baseline_groups:safePointGroups(ROOT),extra_roots:[],watched_parents:[],continuity_journals:['owner','worker'].map(role=>resolve(root,`continuity-prepare.${role}.json`))}));
c.inventory_descriptor_sha256=hash(descriptor);const file=resolve(BASE,'supervision',`attempt10-${id}.json`);fs.writeFileSync(file,JSON.stringify(c),{flag:'wx'});
const env={...process.env,APP_ENV:'testing',NEXORA_B4_ATTEMPT:'10',NEXORA_B4_INTEGRATED:'6-B4',NEXORA_B4_DIAGNOSTIC:'',NEXORA_B4_SUPERVISION_ID:id,NEXORA_B4_SUPERVISION_FILE:file,NEXORA_B4_SUPERVISION_SHA256:hash(file)};
const ctx=attempt10Context(env),results=[];let primary=null,inventory=null,ddl=null,keeper=null;
const stop=e=>{primary??=e;if(!fs.existsSync(c.stop_file))fs.writeFileSync(c.stop_file,JSON.stringify({id,reason:e.code??'STOP'}),{flag:'wx'});};
const live=()=>attempt10Check(env);
const source=resolve(root,'small-source.bin'),destination=resolve(root,'small-package');fs.writeFileSync(source,Buffer.alloc(65536,0x63));fs.mkdirSync(destination);
async function child(args){const p=spawn(process.execPath,args,{env,windowsHide:true,stdio:['ignore','pipe','pipe']}),out=[],err=[];p.stdout.on('data',b=>out.push(b));p.stderr.on('data',b=>err.push(b));const code=await new Promise((yes,no)=>{p.once('error',no);p.once('close',yes);});fs.writeFileSync(resolve(root,'tls-'+(args[0]==='--input-type=module'?'prepare':args.includes('--cloud-profile')?'probe-cloud':'probe-local')+'.private.log'),Buffer.concat([...out,...err]));if(code!==0)throw Error('TLS probe failed');return JSON.parse(Buffer.concat(out).toString());}
try{
 keeper=new ContinuityLease(ctx,'prepare',{fail:stop,requireAC:true});await keeper.start();
 if(!process.argv.includes('--tls-only')){
 // Reproduce the historical wiring with the real writing guard, on a small
 // complete tree. Exact differences are persisted after the measurement.
 const pollDir=resolve(root,'poll-reproduction');fs.mkdirSync(pollDir);const log=resolve(root,'supervision.jsonl');
 let reproduced;
 try{await fullInventory([root],{assertLive:live,onScan:()=>{for(let n=0;n<40;n++)attempt10Running('package-copy',env);}});}catch(e){reproduced=e;}
 assert.equal(reproduced?.code,'INVENTORY_INCOMPLETE');assert(reproduced.scan_differences.some(s=>s.changes.some(x=>x.path===log&&x.change==='allocation')));
 fs.writeFileSync(resolve(root,'poll-reproduction.json'),JSON.stringify({code:reproduced.code,first_error:reproduced.first_error,differences:reproduced.scan_differences},null,2));results.push({name:'old_poll_wiring_real_guard',passed:true});
 const size=fs.statSync(log).size;let checks=0;
 const clean=await fullInventory([pollDir],{assertLive:live,onScan:async()=>{for(let n=0;n<20;n++){live();checks++;await wait(2);}}});
 assert(clean.complete);assert.equal(fs.statSync(log).size,size);results.push({name:'quiet_real_guard_poll',passed:true,checks});
 // Ordinary paths still require exact allocation/identity/name agreement.
 for(const mode of ['growth','replacement','appearance','disappearance']){
  const dir=resolve(root,'difference-'+mode);fs.mkdirSync(dir);const f=resolve(dir,'item');fs.writeFileSync(f,'a');
  const snap=await fullInventory([dir],{assertLive:live,onScan:n=>{if(n!==1)return;if(mode==='growth')fs.appendFileSync(f,Buffer.alloc(8192));if(mode==='replacement'){fs.renameSync(f,resolve(dir,'old'));fs.writeFileSync(f,'b');}if(mode==='appearance')fs.writeFileSync(resolve(dir,'new'),'c');if(mode==='disappearance')fs.renameSync(f,resolve(root,'retained-'+mode));}});
  assert(snap.scan_differences.some(d=>d.total>0));fs.writeFileSync(resolve(root,'difference-'+mode+'.json'),JSON.stringify(snap.scan_differences));results.push({name:'differences_'+mode,passed:true});
 }
 const protectedFile=resolve(root,'bounded-negative.bin');fs.writeFileSync(protectedFile,Buffer.alloc(32));
 await assert.rejects(fullInventory([protectedFile],{assertLive:live,activeAllocations:[{path:protectedFile,bytes:4096}],onScan:n=>{if(n===1){fs.renameSync(protectedFile,resolve(root,'bounded-original.bin'));fs.writeFileSync(protectedFile,'replacement');}}}),e=>e.code==='INVENTORY_ACTIVE_IDENTITY');results.push({name:'bounded_identity_rejected',passed:true});
 fs.appendFileSync(protectedFile,Buffer.alloc(8192));await assert.rejects(fullInventory([protectedFile],{assertLive:live,activeAllocations:[{path:protectedFile,bytes:4096}]}),e=>e.code==='INVENTORY_ACTIVE_BOUND');results.push({name:'bounded_growth_rejected',passed:true});
 // A separately signed expired vector exercises the authentic heartbeat
 // verifier. It is never installed as the active context or revalidated.
 const vector=resolve(root,'expired-vector');fs.mkdirSync(vector);const key=fs.readFileSync(resolve(root,'continuity-key.private'),'utf8');fs.writeFileSync(resolve(vector,'continuity-key.private'),key);
 const binding=decodeFrame(JSON.parse(fs.readFileSync(resolve(root,'continuity-active.private.json'))),key).value;
 const cfg=JSON.parse(fs.readFileSync(resolve(root,'continuity-prepare.config.private.json')));cfg.worker_file=resolve(vector,'worker.json');const configFile=resolve(vector,'continuity-prepare.config.private.json');fs.writeFileSync(configFile,JSON.stringify(cfg));
 fs.writeFileSync(resolve(vector,'continuity-active.private.json'),JSON.stringify(authenticatedFrame({...binding,config_sha:hash(configFile)},key)));
 const frame=readContinuityFrame(resolve(root,'continuity-prepare.worker.json'),key);fs.writeFileSync(cfg.worker_file,JSON.stringify(authenticatedFrame({...frame,mono_ns:(process.hrtime.bigint()-6000000000n).toString()},key))+'\n');
 assert.throws(()=>assertContinuityLease({...ctx,run_root:vector}),e=>e.code==='SUPERVISOR_COMMUNICATION');results.push({name:'signed_expired_heartbeat_rejected',passed:true});
 inventory=new SafePointSupervisor(ctx,{root:ROOT,checkContext:live,fail:stop,descriptor,descriptorSha:c.inventory_descriptor_sha256});inventory.start();await inventory.baseline();
 const path=resolve('local-server/package-copy.mjs'),unit='package:batch',control=initializeDdlControl(ctx,{[unit]:hash(path)},{[unit]:path});
 ddl=await new SafePointDdlCoordinator(ctx,control,{checkContext:live,inventory,onStop:stop}).start();
 const {cfg:channelConfig}=issueDdlChannel(ctx,control,{kind:'package',slot:'package',units:{[unit]:hash(path)}});
 const channel=new PackageCopyChannel(ctx,channelConfig.id,live);let delayed=false;
 const copier=new PackageCopier(destination,{channel,assertLive:live,afterFile:async()=>{if(!delayed){delayed=true;await wait(11000);}}});
 const before=fs.statSync(log).size,t=performance.now();await copier.start();await copier.file(source,resolve(destination,'one.bin'));await copier.file(source,resolve(destination,'two.bin'));const manifest=await copier.finish();await ddl.requireHealthyIdle();
 assert(performance.now()-t>10000);assert.equal(Object.keys(manifest).length,2);for(const [p,h]of Object.entries(manifest))assert.equal(hash(resolve(destination,p)),h);assert.equal(fs.statSync(log).size,before);assert(inventory.previous.get('owned').rows.filter(r=>r.allocation_bound_bytes===4194304).length===2);
 results.push({name:'actual_copy_monitor_and_keeper',passed:true,elapsed_ms:performance.now()-t,batches:copier.batches,files:2,quiet_guard:true});
 const checkpoint=JSON.parse(fs.readFileSync(resolve(root,'storage-latest.json'))),fake=resolve(root,'negative-budget');fs.mkdirSync(fake);const cp=resolve(fake,'storage-latest.json');
 for(const mode of ['stale','reserve','limit']){const b={...checkpoint};if(mode==='stale')b.inventory_at=Date.now()-10001;if(mode==='reserve')b.reserve=0;if(mode==='limit'){b.conservative_additional=134217729;b.cumulative_conservative=c.historical_floor+b.conservative_additional;}fs.writeFileSync(cp,JSON.stringify(b));assert.throws(()=>readSafePointBudget({...ctx,run_root:fake}));results.push({name:'budget_'+mode+'_rejected',passed:true});}
 }
 if(!inventory){
  inventory=new SafePointSupervisor(ctx,{root:ROOT,checkContext:live,fail:stop,descriptor,descriptorSha:c.inventory_descriptor_sha256});inventory.start();await inventory.baseline();
  const control=initializeDdlControl(ctx,{});ddl=await new SafePointDdlCoordinator(ctx,control,{checkContext:live,inventory,onStop:stop}).start();
 }
 await inventory.refresh(Date.now());
 // The real installer also runs synchronous DPAPI in its child, leaving
 // the parent supervisor and authenticated power keeper continuously active.
 await child(['--input-type=module','-e',`import fs from 'node:fs';import{resolve}from 'node:path';import{randomUUID}from 'node:crypto';import{attempt10Check}from './scripts/lib/b4-attempt10.mjs';import{provisionTLS}from './local-server/tls.mjs';const c=attempt10Check(),r=c.run_root,d=resolve(r,'tls-validation');fs.mkdirSync(d);const t=await provisionTLS(d,{installation:randomUUID()},['127.0.0.1']);fs.writeFileSync(resolve(r,'cloud-http.private.json'),JSON.stringify({tls:{key:t.key.toString(),cert:t.cert.toString()}}));fs.writeFileSync(resolve(r,'transport.json'),JSON.stringify({ca:resolve(d,'tls/ca.pem')}));console.log(JSON.stringify({prepared:true,private_keys_printed:false}));`]);
 const browserBefore=await inventory.refresh(Date.now());readSafePointBudget(ctx,20*1024**2);
 inventory.reserved=true;
 let tlsProof;
 try{tlsProof=await child(['local-server/lab-tls-check.mjs',root]);}
 finally{
  inventory.reserved=false;
  const after=await inventory.refresh(Date.now());
  if(after.owned-browserBefore.owned>20*1024**2)throw Object.assign(Error('Browser allocation exceeded reservation'),{code:'OWNED_LIMIT'});
 }
 assert(tlsProof.firefox_explicit_ca_verified);results.push({name:'real_tls_dpapi_firefox',passed:true,explicit_ca:true,browser_reservation:20971520});
 // Complete all measurements before the deliberate terminal STOP.
 await inventory.refresh(Date.now());const budget=readSafePointBudget(ctx);fs.writeFileSync(resolve(root,'budget-before-stop.json'),JSON.stringify(budget));
 const first=Object.assign(Error('Deliberate terminal STOP'),{code:'DIRECTED_STOP'});stop(first);assert.throws(live);if(typeof channel!=='undefined')await assert.rejects(channel.before());stop(Error('secondary'));assert.equal(primary,first);results.push({name:'stop_successor_and_first_error',passed:true});
}catch(error){stop(error);fs.writeFileSync(resolve(root,'first-failure.json'),JSON.stringify({name:primary.name,code:primary.code??null,message:primary.message,scan_differences:primary.scan_differences??null,secondary:error===primary?null:{name:error.name,message:error.message}}));process.exitCode=1;}
finally{ddl?.close();try{await inventory?.drain();}catch(error){if(!primary)stop(error);}try{await keeper?.close();}catch(error){stop(error);process.exitCode=1;}if(!fs.existsSync(c.stop_file))stop(Error('Directed context closed'));}
const report={passed:!process.exitCode,root,id,version:'0.48.0-alpha.5',results,sql_connections:0,sql_fixtures:0,complete_package_copied:false,financial_operations:0,free:physical(),first_error:process.exitCode?{code:primary?.code,message:primary?.message}:null,source_sha256:Object.fromEntries(['scripts/test-b4-quiet-guard.mjs','scripts/lib/b4-attempt10.mjs','scripts/lib/b4-safe-point-inventory.mjs','scripts/lib/b4-safe-point-supervisor.mjs','scripts/lib/b4-safe-point-ddl.mjs','scripts/lib/b4-ddl-coordinator.mjs','scripts/lib/b4-supervisor-telemetry.mjs','local-server/package-copy.mjs','local-server/install.mjs'].map(p=>[p,hash(p)]))};
fs.writeFileSync(resolve(root,'no-sql-result.json'),JSON.stringify(report,null,2),{flag:'wx'});console.log(JSON.stringify({passed:report.passed,root,cases:results.length,results,sql_connections:0,first_error:report.first_error}));
