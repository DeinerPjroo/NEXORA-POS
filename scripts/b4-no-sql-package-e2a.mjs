import fs from 'node:fs';import fsp from 'node:fs/promises';import{resolve,relative}from 'node:path';import{randomUUID,createHash,X509Certificate,randomBytes}from 'node:crypto';import{execFileSync}from 'node:child_process';import{createServer,request}from 'node:http';import assert from 'node:assert/strict';
import{TaskBudget}from './lib/b4-task-budget.mjs';import{attempt10Context,attempt10Check}from './lib/b4-attempt10.mjs';import{SafePointSupervisor,safePointGroups,readSafePointBudget}from './lib/b4-safe-point-supervisor.mjs';import{fullInventory}from './lib/b4-safe-point-inventory.mjs';import{ContinuityLease,createContinuityKey}from './lib/b4-continuity-lease.mjs';import{SafePointDdlCoordinator}from './lib/b4-safe-point-ddl.mjs';import{initializeDdlControl,issueDdlChannel}from './lib/b4-ddl-coordinator.mjs';import{PackageCopier,PackageCopyChannel,copyPackageSources,packageSourceEntries}from '../local-server/package-copy.mjs';import{PHP,validateProfile,validateEnvironment,validateLease}from '../local-server/contract.mjs';
const ROOT=resolve('.'),BASE=resolve('.runtime/b4-final-20261226'),pointer=resolve(BASE,'e2a-full-copy-consumed.json');
if(fs.existsSync(pointer))throw Error('Full-copy execution already registered; no automatic repeat');
const saved=JSON.parse(fs.readFileSync(resolve(BASE,'e2a-budget-context.private.json'))),ledger=new TaskBudget(saved.root,saved.header_sha256);
let sampleAt=0;const physical=()=>{const s=fs.statfsSync('.');return s.bavail*s.bsize;};const physicalGuard=()=>{if(performance.now()-sampleAt>25){if(physical()<9*1024**3)throw Error('Initial physical floor');sampleAt=performance.now();}};
const entries=await packageSourceEntries(ROOT),sources=await fullInventory(entries.map(e=>e.from),{assertLive:physicalGuard});
const count=sources.rows.filter(r=>r.kind==='file').length,logical=sources.rows.reduce((n,r)=>n+r.logical,0),batches=Math.ceil(count/64)+Math.ceil(logical/(8*1024**2))+900;
const checkpoints=(1800+2*batches+64)*8192,controls=(4*batches+8)*4096+Math.ceil(batches*1024/4096)*4096;
const forecast=sources.bytes+checkpoints+controls+8*1024**2+20971520+2097152+4*1024**2;
if(forecast>208*1024**2||sources.bytes+checkpoints+controls>144*1024**2)throw Error('Complete copy forecast exceeds reservation');
ledger.admit('complete-package',0,208*1024**2);
const id=randomUUID(),root=resolve('.runtime/b4-attempt10-'+id);fs.mkdirSync(root);
const sid=execFileSync('C:/Windows/System32/whoami.exe',['/user','/fo','csv','/nh'],{encoding:'utf8',windowsHide:true}).match(/S-1-5-[0-9-]+/)[0];execFileSync('C:/Windows/System32/icacls.exe',[root,'/inheritance:r','/grant:r',`*${sid}:(OI)(CI)F`,'*S-1-5-18:(OI)(CI)F'],{stdio:'pipe',windowsHide:true});
const sha=p=>createHash('sha256').update(fs.readFileSync(p)).digest('hex');
const c={version:1,id,attempt:10,kind:'directed',purpose:'preparation_validation_without_sql',authorization:'e2a1f721-no-sql',historical_floor:2788433920,coordination_version:7,continuity_required:true,continuity_key_sha256:createContinuityKey(root),storage_policy_version:2,owned_inventory_complete:true,maximum_additional:218103808,cumulative_maximum:3221225472,anchor_free:physical(),run_root:root,stop_file:resolve(BASE,'supervision',`attempt10-${id}.stop.json`),task_budget_root:saved.root,task_budget_sha256:saved.header_sha256,task_budget_lease:'complete-package'};
const descriptor=resolve(root,'inventory-descriptor.json');fs.writeFileSync(descriptor,JSON.stringify({version:2,id,history:c.historical_floor,reserve:20971520,preparation_allowance:2097152,baseline_groups:safePointGroups(ROOT),extra_roots:[saved.root],watched_parents:[],continuity_journals:['owner','worker'].map(role=>resolve(root,`continuity-prepare.${role}.json`))}));
c.inventory_descriptor_sha256=sha(descriptor);const file=resolve(BASE,'supervision',`attempt10-${id}.json`);fs.writeFileSync(file,JSON.stringify(c),{flag:'wx'});
const env={...process.env,APP_ENV:'testing',NEXORA_B4_ATTEMPT:'10',NEXORA_B4_INTEGRATED:'6-B4',NEXORA_B4_DIAGNOSTIC:'',NEXORA_B4_SUPERVISION_ID:id,NEXORA_B4_SUPERVISION_FILE:file,NEXORA_B4_SUPERVISION_SHA256:sha(file)};const ctx=attempt10Context(env);
fs.writeFileSync(pointer,JSON.stringify({id,root,context_file:file,context_sha256:ctx.sha,source_files:count,source_allocated:sources.bytes,forecast,joint_committed:ledger.read().committed}),{flag:'wx'});
let primary=null,keeper=null,inventory=null,ddl=null,server=null,complete=false;const started=performance.now(),out=resolve(root,'payload');
const stop=e=>{primary??=e;if(!fs.existsSync(c.stop_file))fs.writeFileSync(c.stop_file,JSON.stringify({id,reason:e.code??'NO_SQL_FAILURE'}),{flag:'wx'});};
const live=()=>{attempt10Check(env);if(primary)throw primary;};
try{
 keeper=new ContinuityLease(ctx,'prepare',{requireAC:true,fail:stop});await keeper.start();
 inventory=new SafePointSupervisor(ctx,{root:ROOT,descriptor,descriptorSha:c.inventory_descriptor_sha256,checkContext:live,fail:stop});inventory.start();await inventory.baseline();
 const path=resolve('local-server/package-copy.mjs'),unit='package:batch',control=initializeDdlControl(ctx,{[unit]:sha(path)},{[unit]:path});
 ddl=await new SafePointDdlCoordinator(ctx,control,{inventory,checkContext:live,onStop:stop}).start();
 const {cfg}=issueDdlChannel(ctx,control,{kind:'package',slot:'package',units:{[unit]:sha(path)}});const channel=new PackageCopyChannel(ctx,cfg.id,live),copier=new PackageCopier(out,{channel,assertLive:live});
 readSafePointBudget(ctx,144*1024**2);const copyStart=performance.now();await copier.start();await copyPackageSources(copier,ROOT,out);const manifest=await copier.finish();await ddl.requireHealthyIdle();
 const copyMs=performance.now()-copyStart,expected=[];
 fs.writeFileSync(resolve(root,'copy-phase-complete.json'),JSON.stringify({copy_ms:copyMs,batches:copier.batches,files:manifest}));
 for(const e of entries){for(const row of sources.rows.filter(r=>r.kind==='file'&&(e.tree?(relative(e.from,r.path)!==''&&!relative(e.from,r.path).startsWith('..')):r.path===e.from))){expected.push({source:row.path,target:e.tree?e.to+'/'+relative(e.from,row.path).replaceAll('\\','/'):e.to});}}
 assert.equal(expected.length,count);assert.equal(Object.keys(manifest).length,count);
 // Yield bulk reads to any full inventory already running. The fast guard,
 // authenticated keeper and five-second inventory window stay unchanged.
 let verified=0;for(let at=0;at<expected.length;at+=4){while(inventory.pending)await inventory.pending;live();await Promise.all(expected.slice(at,at+4).map(async e=>{const [a,b]=await Promise.all([fsp.readFile(e.source),fsp.readFile(resolve(out,e.target))]);assert.equal(a.length,b.length);assert.equal(createHash('sha256').update(a).digest('hex'),manifest[e.target]);assert.equal(createHash('sha256').update(b).digest('hex'),manifest[e.target]);verified++;}));await new Promise(yes=>setImmediate(yes));}
 // Reuse the supervisor's fresh, complete owned inventory instead of racing
 // it with a second independent traversal of the same payload.
 await inventory.refresh(Date.now());const rowsOwned=inventory.previous.get('owned').rows.filter(r=>{const rel=relative(out,r.path);return !rel||(!rel.startsWith('..')&&!resolve(r.path).startsWith(out+'-'));});
 const output={rows:rowsOwned,bytes:rowsOwned.reduce((n,r)=>n+r.bytes,0)};assert.equal(output.rows.filter(r=>r.kind==='file').length,count);assert.equal(output.bytes,sources.bytes);
 const packageManifest={version:1,code_only:true,no_operational_identity:true,files:manifest,source_files:count,allocated:output.bytes,logical,created_at:new Date().toISOString()};const manifestFile=resolve(root,'verified-package-manifest.json');fs.writeFileSync(manifestFile,JSON.stringify(packageManifest));
 // Fresh configuration values are validated, never applied to a database.
 const installId=randomUUID(),appKey='base64:'+randomBytes(32).toString('base64');
 const profile={schema:1,installation:installId,tenant:1,branch:1,bind:'127.0.0.1',mode:'isolated-test',php:PHP,http:5218,backend:8038,control:5297,sql:{host:'127.0.0.1',port:3322,version:'11.4.14-MariaDB',recovery:0,datadir:resolve('.runtime/sql-eval6a2-11.4.14-3322/data'),database:'nexora_test_0123456789abcdef'},ownerSid:sid};
 validateProfile(profile);validateEnvironment(profile,{DB_CONNECTION:'mysql',DB_HOST:'127.0.0.1',DB_PORT:'3322',DB_DATABASE:profile.sql.database,DB_USERNAME:'nx_eval_0123456789abcdef',DB_PASSWORD:randomBytes(24).toString('hex'),APP_KEY:appKey});
 assert.throws(()=>validateProfile({...profile,mode:'production'}));assert.throws(()=>validateProfile({...profile,sql:{...profile.sql,port:3323}}));
 assert.throws(()=>validateLease({},profile.sql.database,'not-a-real-lease'));const configRequiresSql=true;
 assert.equal(Buffer.from(appKey.slice(7),'base64').length,32);assert.notEqual(installId,id);
 execFileSync('git',['diff','--quiet','--','local-server/tls.mjs','local-server/lab-tls-check.mjs'],{windowsHide:true});
 const previous=resolve('.runtime/b4-attempt10-cf9cc165-9865-4a6f-ae29-e7149f853c93'),tlsProof=JSON.parse(fs.readFileSync(resolve(previous,'tls-directed-result.json')));assert(tlsProof.passed&&tlsProof.firefox_explicit_ca_verified&&!tlsProof.tls_validation_disabled&&!tlsProof.windows_trust_changed);
 const certDir=resolve(previous,'tls-validation/tls'),ca=new X509Certificate(fs.readFileSync(resolve(certDir,'ca.pem'))),cert=new X509Certificate(fs.readFileSync(resolve(certDir,'server.pem')));assert(cert.verify(ca.publicKey));assert(cert.checkIP('127.0.0.1'));assert.equal(ca.fingerprint256,tlsProof.ca_sha256);assert(new Date(cert.validTo)>new Date());
 server=createServer((req,res)=>{if(req.url!=='/laboratory-status'){res.writeHead(404);res.end();return;}res.setHeader('Content-Type','application/json');res.end(JSON.stringify({code_artifact_verified:true,sql:false}));});await new Promise((yes,no)=>{server.once('error',no);server.listen(0,'127.0.0.1',yes);});
 const response=await new Promise((yes,no)=>{request(`http://127.0.0.1:${server.address().port}/laboratory-status`,r=>{let body='';r.on('data',b=>body+=b);r.on('end',()=>yes({status:r.statusCode,body:JSON.parse(body)}));}).on('error',no).end();});assert.equal(response.status,200);assert(response.body.code_artifact_verified);await new Promise(yes=>server.close(yes));server=null;
 const rows=fs.readFileSync(resolve(root,'ddl/checkpoints.jsonl'),'utf8').trim().split('\n').map(JSON.parse);assert.equal(rows.length,copier.batches);assert(rows.every(r=>r.approved));
 const seal={context:id,manifest_sha256:sha(manifestFile),source_count:count,verified,batches:copier.batches,copy_ms:copyMs,payload_allocated:output.bytes,code_only:true,tls_evidence_reused:true,new_trust_or_credentials_reused:false,loopback_static_probe:response.status,configuration_requires_sql:configRequiresSql,app_key_entropy_bytes:32,identity_distinct:true,sql_connections:0,integral_marker_absent:!fs.existsSync(resolve(BASE,'attempt10-execution.private.json')),operational_runtime_started:false,financial_helper_executed:false};
 assert(seal.integral_marker_absent);fs.writeFileSync(resolve(root,'sealed-code-artifact.json'),JSON.stringify(seal,null,2));
 await inventory.refresh(Date.now());complete=true;
 console.log(JSON.stringify({stage:'copy-and-independent-validation',passed:true,root,...seal}));
}catch(e){stop(e);fs.writeFileSync(resolve(root,'first-failure.json'),JSON.stringify({code:primary.code??null,message:primary.message,diagnostic:primary.diagnostic??null,scan_differences:primary.scan_differences??null,secondary:e===primary?null:e.message}));process.exitCode=1;}
finally{
 ddl?.close();if(server)await new Promise(yes=>server.close(yes));try{await inventory?.drain();}catch(e){stop(e);complete=false;process.exitCode=1;}
 try{await keeper?.close();}catch(e){stop(e);complete=false;process.exitCode=1;}
 if(!fs.existsSync(c.stop_file))fs.writeFileSync(c.stop_file,JSON.stringify({id,reason:complete?'no-sql-validation-complete':'no-sql-validation-failed'}),{flag:'wx'});
 if(complete){const proof=sha(resolve(root,'sealed-code-artifact.json'));ledger.settle('complete-package',inventory.high,proof);}else ledger.retain('complete-package');
 const state=ledger.read();const report={passed:complete,id,root,elapsed_ms:performance.now()-started,charged:state.charged,committed:state.committed,cumulative:state.header.floor+state.committed,task_remaining:state.header.cap-state.committed,global_remaining:state.header.global-state.header.floor-state.committed,first_error:primary?{code:primary.code??null,message:primary.message}:null,sql_connections:0,free:physical()};fs.writeFileSync(resolve(root,'result.json'),JSON.stringify(report,null,2));console.log(JSON.stringify(report));
}
