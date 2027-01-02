// One authorized Firefox-only run. No Laravel, SQL, package or old profiles.
import fs from 'node:fs';
import {resolve,relative} from 'node:path';
import {randomUUID,createHash,X509Certificate} from 'node:crypto';
import {spawn} from 'node:child_process';
import {createServer,request} from 'node:https';
import assert from 'node:assert/strict';
import {firefox} from '../frontend/node_modules/playwright/index.mjs';
import {TaskBudget} from './lib/b4-task-budget.mjs';
import {decodeFrame,authenticatedFrame} from './lib/b4-ddl-coordinator.mjs';
import {SafePointSupervisor,safePointGroups,readSafePointBudget,readCompactBaseline} from './lib/b4-safe-point-supervisor.mjs';
import {inventoryGrowth} from './lib/b4-safe-point-inventory.mjs';
import {ContinuityLease,createContinuityKey,assertContinuityLease,continuityKey} from './lib/b4-continuity-lease.mjs';
import {requirePowerOnline} from './lib/b4-power-preflight.mjs';
import {provisionTLS} from '../local-server/tls.mjs';
import {artifact} from '../local-server/code-artifact.mjs';
import {codeReuseApproval} from '../local-server/activate-code.mjs';

const ROOT=resolve('.'),BASE=resolve('.runtime/b4-final-20261226');
const owned=process.argv[2]==='--owned-native-20270102';
const pairs=owned||process.argv[2]==='--pairs-native-20270101';
const cadence=pairs||process.argv[2]==='--cadence-native-20270101';
const optimized=cadence||process.argv[2]==='--optimized-native-20270101';
if(process.argv.length!== (optimized?3:2))throw Error('Invalid native mode');
const FLOOR=owned?5932285952:pairs?4420239360:cadence?4273438720:optimized?4135026688:4051140608,CAP=owned?100663296:cadence?134217728:optimized?125829120:83886080,GLOBAL=owned?6494322688:cadence?5368709120:4294967296;
const task=JSON.parse(fs.readFileSync(resolve(BASE,owned?'owned-native-20270102-budget.private.json':pairs?'pairs-stageB-budget.private.json':cadence?'cadence-stageB-budget.private.json':optimized?'firefox-native-optimized-budget.private.json':'firefox-native-budget.private.json'))),ledger=new TaskBudget(task.root,task.header_sha256);
const sha=b=>createHash('sha256').update(b).digest('hex'),wait=ms=>new Promise(r=>setTimeout(r,ms));
const marker=resolve(task.root,'native-consumed.json');
assert(!fs.existsSync(marker),'Native run already consumed; no automatic repetition');
const master=ledger.read();assert.equal(master.header.floor,FLOOR);assert.equal(master.header.cap,CAP);assert.equal(master.header.global,GLOBAL);
ledger.admit('native-firefox',master.leases['native-firefox'].observed,CAP-master.leases['native-firefox'].observed);
const AC=requirePowerOnline();const physical=()=>{const s=fs.statfsSync(ROOT);return s.bavail*s.bsize;};assert(physical()>=9*1024**3&&physical()-CAP>=8*1024**3);
const approved=artifact(),approval=codeReuseApproval();assert.equal(approved.sha,approval.artifact);
const c={version:1,id:randomUUID(),kind:'directed',purpose:'native_firefox_inventory_without_sql',authorization:owned?'owned-native-20270102-no-sql':pairs?'pairs-native-20270101-no-sql':cadence?'cadence-native-20270101-no-sql':optimized?'firefox-native-20270101-no-sql':'firefox-native-20261231-no-sql',no_sql:true,coordination_version:owned?5:pairs?4:cadence?3:optimized?2:1,historical_floor:FLOOR,maximum_additional:CAP,cumulative_maximum:GLOBAL,storage_policy_version:2,owned_inventory_complete:true,continuity_required:true,run_root:task.root,stop_file:resolve(task.root,'STOP.json'),anchor_free:physical(),task_budget_root:task.root,task_budget_sha256:task.header_sha256,task_budget_lease:'native-firefox',installation:randomUUID()};
fs.writeFileSync(marker,JSON.stringify({id:c.id,installation:c.installation,SQL:0,at:new Date().toISOString()}),{flag:'wx'});
fs.mkdirSync(resolve(task.root,'native-tmp'));process.env.TMP=process.env.TEMP=resolve(task.root,'native-tmp');
let primary=null,inventory,keeper,context=null,ageTimer,goodServer,badServer,goodOrigin,badOrigin,workerPid=null;
const secondary=[];const failure=error=>{primary??=error;if(!fs.existsSync(c.stop_file))fs.writeFileSync(c.stop_file,JSON.stringify({id:c.id,reason:error.code??'NATIVE_FAILURE'}),{flag:'wx'});};
let browserActive=false,browserStarted=false;
const baselineEvidence=[];
const stats={active_checkpoints:0,active_group_inventories:0,active_profile_modifications:0,max_age_during_browser_ms:0,complete_checkpoints:0,complete_inventories:0,max_inventory_ms:0,max_scans:0,max_age_ms:0,profile_added:0,profile_modified:0,profile_peak_bytes:0,profile_scans:0,PHP:[],Node_reads:0,requests:0,activity_cycles:0};
const profilePath=resolve(task.root,'profile-new'),measurements=[],readings=[];let previousProfile=null;
function sourceHashes(){return Object.fromEntries(['scripts/lib/b4-safe-point-supervisor.mjs','scripts/lib/B4OwnedStoragePolicy.php','scripts/lib/b4-safe-point-inventory.mjs','scripts/lib/b4-continuity-lease.mjs','scripts/lib/B4ContinuityLease.php','scripts/lib/b4-task-budget.mjs','scripts/lib/B4TaskBudget.php','scripts/b4-firefox-native-reader.php','scripts/b4-firefox-native.mjs','local-server/tls.mjs'].map(f=>[f,sha(fs.readFileSync(f))]));}
let input;
let receiptSequence=0,receiptDigest='0'.repeat(64);
function milestone(kind,facts){
 if(!pairs)return;
 const value={version:1,id:c.id,context_sha:c.sha,sequence:++receiptSequence,previous:receiptDigest,at:new Date().toISOString(),kind,facts};
 const bytes=JSON.stringify(authenticatedFrame(value,continuityKey(c)));
 fs.writeFileSync(resolve(task.root,'milestone-'+String(receiptSequence).padStart(4,'0')+'.json'),bytes,{flag:'wx'});receiptDigest=sha(bytes);
}
function live(){
 const raw=fs.readFileSync(input.context_file);if(sha(raw)!==input.context_sha)throw Error('Native context changed');
 if(fs.existsSync(c.stop_file))throw Error('Native STOP');assertContinuityLease(c);
}
function NodeRead(forecast=0){
 live();const record=readSafePointBudget(c,forecast),state=ledger.read(),frame=decodeFrame(record.task_budget_frame,fs.readFileSync(resolve(task.root,'key.private'),'utf8')).value;
 const payload={...record};delete payload.task_budget_frame;delete payload.forecast;
 // readSafePointBudget replaces free with a live measurement; the signed
 // original remains in the checkpoint file and must exactly match its frame.
 const persisted=JSON.parse(fs.readFileSync(resolve(task.root,'storage-latest.json'))),signed={...persisted};delete signed.task_budget_frame;
 assert.deepEqual(frame,signed);assert.equal(record.task_budget_sequence,state.seq);assert.equal(record.task_budget_revision,state.digest);assert.equal(record.conservative_additional,state.leases['native-firefox'].observed);
 stats.Node_reads++;milestone('Node_reader_complete',{checkpoint:record.sequence,journal:state.seq,digest:state.digest});return record;
}
async function PHPRead(){
 const child=spawn('C:/xampp/php/php.exe',['scripts/b4-firefox-native-reader.php'],{cwd:ROOT,windowsHide:true,stdio:['pipe','pipe','pipe']}),out=[],err=[];
 child.stdout.on('data',b=>out.push(b));child.stderr.on('data',b=>err.push(b));child.stdin.end(JSON.stringify(input));
 const deadline=setTimeout(()=>child.kill(),20000);
 let code;try{code=await new Promise((yes,no)=>{child.once('close',yes);child.once('error',no);});}finally{clearTimeout(deadline);}
 const value=JSON.parse(Buffer.concat(out).toString());stats.PHP.push(value);
 if(code!==0||!value.passed)throw Object.assign(Error('Native PHP budget reader rejected'),{code:value.reason??'NATIVE_PHP_READ',diagnostic:{condition:value.condition}});
 milestone('PHP_reader_complete',value);
 return value;
}
async function server(tls){
 const s=createServer({key:tls.key,cert:tls.cert,minVersion:'TLSv1.2'},(_req,res)=>{stats.requests++;res.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});res.end('<!doctype html><title>Nexora native laboratory</title><h1>Firefox HTTPS laboratory</h1><p>Fictitious isolated test; no restaurant data.</p>');});
 await new Promise((yes,no)=>{s.once('error',no);s.listen(0,'127.0.0.1',yes);});return s;
}
async function closeServer(s){if(s?.listening)await new Promise((yes,no)=>s.close(e=>e?no(e):yes()));}
try{
 // New DPAPI-protected keys/CA, before inventory supervision starts. No ACL
 // change, root-store installation, old identity or private-key HTTP output.
 const good=await provisionTLS(task.root,{installation:c.installation},['127.0.0.1']);
 const badRoot=resolve(task.root,'untrusted-server');fs.mkdirSync(badRoot);const wrong=await provisionTLS(badRoot,{installation:randomUUID()},['127.0.0.1']);
 c.continuity_key_sha256=createContinuityKey(task.root);
 const descriptor=resolve(task.root,'inventory-descriptor.json'),descriptorBytes=JSON.stringify({version:2,id:c.id,history:c.historical_floor,reserve:20971520,preparation_allowance:2097152,baseline_groups:safePointGroups(ROOT),...(optimized?{baseline_evidence:'gzip-json-v1'}:{}),extra_roots:[],watched_parents:[],continuity_phases:['directed']});fs.writeFileSync(descriptor,descriptorBytes,{flag:'wx'});c.inventory_descriptor_sha256=sha(descriptorBytes);
 c.file=resolve(task.root,'context.private.json');const contextBytes=JSON.stringify(c);fs.writeFileSync(c.file,contextBytes,{flag:'wx'});c.sha=sha(contextBytes);input={context_file:c.file,context_sha:c.sha};
 milestone('identity_CA_and_AC_ready',{AC,installation:c.installation,CA_fingerprint:new X509Certificate(good.ca).fingerprint256,profile_absent:!fs.existsSync(profilePath)});
 keeper=new ContinuityLease(c,'directed',{requireAC:true,fail:failure});await keeper.start();workerPid=keeper.child.pid;
 inventory=new SafePointSupervisor(c,{root:ROOT,checkContext:live,descriptor,descriptorSha:c.inventory_descriptor_sha256,fail:failure});
 const nativeInventory=inventory.inventory.bind(inventory);inventory.inventory=async(name,paths,exclude)=>{
  const r=await nativeInventory(name,paths,exclude);stats.complete_inventories++;if(browserActive)stats.active_group_inventories++;stats.max_inventory_ms=Math.max(stats.max_inventory_ms,r.elapsed_ms);stats.max_scans=Math.max(stats.max_scans,r.scans);
  if(name==='owned'){
   const rows=r.rows.filter(x=>x.path===profilePath||x.path.startsWith(profilePath+'\\')||x.path.startsWith(profilePath+'/'));
   const current={complete:true,rows};stats.profile_peak_bytes=Math.max(stats.profile_peak_bytes,rows.reduce((n,x)=>n+x.bytes,0));
   if(previousProfile){const delta=inventoryGrowth(previousProfile,current);stats.profile_added+=delta.added.length;stats.profile_modified+=delta.modified.length;if(browserActive)stats.active_profile_modifications+=delta.modified.length;}
   previousProfile=current;if(rows.length)stats.profile_scans++;
  }
  return r;
 };
 const nativeMeasure=inventory.measure.bind(inventory);inventory.measure=async()=>{const r=await nativeMeasure();stats.complete_checkpoints++;if(browserActive)stats.active_checkpoints++;measurements.push({sequence:r.sequence,at:r.inventory_at,started:r.measurement_started_at,high:r.conservative_additional,owned:r.owned,changes:r.changes});milestone('complete_checkpoint',{sequence:r.sequence,inventory_at:r.inventory_at,journal_revision:r.task_budget_sequence,checkpoint_sha:sha(JSON.stringify(r)),browser_active:browserActive});return r;};
 inventory.start();await inventory.baseline();
 if(optimized){for(const group of safePointGroups(ROOT)){const proof=readCompactBaseline(c,c.inventory_descriptor_sha256,group);assert(proof.snapshot.complete);baselineEvidence.push({group:group.name,raw_bytes:proof.commitment.raw_bytes,compressed_bytes:proof.commitment.compressed_bytes,stored_allocation:Math.ceil(fs.statSync(resolve(task.root,`inventory-baseline-${group.name}.json`)).size/4096)*4096+Math.ceil(proof.commitment.compressed_bytes/4096)*4096,rows:proof.commitment.rows,raw_sha:proof.commitment.raw_sha,roundtrip_verified:true});}}
 NodeRead();await PHPRead();
 milestone('complete_inventory_before_browser',{checkpoint:inventory.last.sequence,measurement_complete:inventory.last.measurement_complete});
 goodServer=await server(good);badServer=await server(wrong);goodOrigin=`https://127.0.0.1:${goodServer.address().port}`;badOrigin=`https://127.0.0.1:${badServer.address().port}`;
 const nodeUntrusted=await new Promise(yes=>{const q=request(goodOrigin,{agent:false},r=>{r.resume();yes(false)});q.once('error',()=>yes(true));q.end();});assert(nodeUntrusted);
 const policies=resolve(task.root,'firefox-policy.json');fs.writeFileSync(policies,JSON.stringify({policies:{Certificates:{ImportEnterpriseRoots:false,Install:[resolve(task.root,'tls/ca.pem')]}}}),{flag:'wx'});
 ageTimer=setInterval(()=>{if(inventory.last)stats.max_age_ms=Math.max(stats.max_age_ms,Date.now()-inventory.last.inventory_at);if(browserActive&&inventory.last)stats.max_age_during_browser_ms=Math.max(stats.max_age_during_browser_ms,Date.now()-inventory.last.inventory_at);},100);
 let browserVersion,negativeFirefox=false,activity_ms=0,browserClosed=false;
 const beforeSequence=inventory.last.sequence;
 if(optimized){const before=await inventory.refresh(Date.now());NodeRead(48*1048576+4*1048576);fs.writeFileSync(resolve(task.root,'pre-Firefox-footprint.json'),JSON.stringify({high_water:before.conservative_additional,owned:before.owned,Firefox_pending:48*1048576,postflight_pending:4*1048576,total:before.conservative_additional+52*1048576,cap:CAP,baselineEvidence},null,2),{flag:'wx'});}
 await inventory.withCapacityReservation({name:'native-firefox',bytes:48*1048576,admit:()=>NodeRead(48*1048576)},async signal=>{
  milestone('Firefox_capacity_admitted',{bytes:48*1048576,cap:CAP,high:inventory.last.conservative_additional,postflight_pending:4*1048576});
  const abort=()=>{if(context)void context.close().catch(e=>secondary.push({phase:'browser_abort',class:e.name}));};signal.addEventListener('abort',abort,{once:true});
  try{
   context=await firefox.launchPersistentContext(profilePath,{executablePath:resolve(BASE,'browser/firefox/firefox.exe'),env:{...process.env,PLAYWRIGHT_FIREFOX_POLICIES_JSON:policies},headless:true,ignoreHTTPSErrors:false,firefoxUserPrefs:{'security.enterprise_roots.enabled':false,'browser.policies.alternatePath':policies}});
   if(signal.aborted)throw signal.reason;browserStarted=true;browserActive=true;browserVersion=context.browser()?.version();
   milestone('browser_context_usable',{ready:true});
   const page=await context.newPage();
   try{await page.goto(badOrigin);}catch(e){negativeFirefox=/SEC_ERROR_UNKNOWN_ISSUER|SEC_ERROR_UNTRUSTED_ISSUER/.test(e.message);}assert(negativeFirefox,'Firefox accepted CA not installed in its explicit policy');
   milestone('foreign_CA_rejected',{rejected:negativeFirefox,verification_disabled:false});
   let response;const until=Date.now()+15000;while(!response){live();try{response=await page.goto(goodOrigin);}catch(e){if(!e.message.includes('SEC_ERROR_UNKNOWN_ISSUER')||Date.now()>=until)throw e;await wait(500);}}
   assert.equal(response.status(),200);assert.equal(await page.title(),'Nexora native laboratory');NodeRead();await PHPRead();
   milestone('valid_HTTPS_accepted',{status:response.status(),explicit_CA:true});
   const start=performance.now();while(performance.now()-start<12000){
    live();if(signal.aborted)throw signal.reason;
    const nextCycle=stats.activity_cycles+1;
    await page.evaluate(async n=>{localStorage.setItem('nexora-native-activity',String(n));await new Promise((yes,no)=>{const q=indexedDB.open('nexora-native-probe',1);q.onupgradeneeded=()=>q.result.createObjectStore('activity');q.onerror=()=>no(q.error);q.onsuccess=()=>{const db=q.result,t=db.transaction('activity','readwrite');t.objectStore('activity').put(n,'counter');t.oncomplete=()=>{const read=db.transaction('activity','readonly').objectStore('activity').get('counter');read.onerror=()=>{db.close();no(read.error)};read.onsuccess=()=>{const valid=read.result===n&&localStorage.getItem('nexora-native-activity')===String(n);db.close();valid?yes():no(Error('Functional readback mismatch'));};};t.onerror=()=>{db.close();no(t.error)};};});},nextCycle);
    stats.activity_cycles=nextCycle;milestone('functional_write_and_readback_complete',{cycle:nextCycle});
    NodeRead();if(stats.activity_cycles%4===0){await inventory.refresh(Date.now());await PHPRead();}
    await wait(900);
   }
   activity_ms=performance.now()-start;assert(activity_ms>10000);
   milestone('functional_activity_over10s',{activity_ms,completed_cycles:stats.activity_cycles});
  }finally{signal.removeEventListener('abort',abort);if(context){await context.close();context=null;browserClosed=true;browserActive=false;milestone('browser_closed',{closed:true});}}
 });
 const after=await inventory.refresh(Date.now());NodeRead();await PHPRead();
 milestone('post_browser_inventory_complete',{sequence:after.sequence,measurement_complete:after.measurement_complete});
 assert(!primary&&negativeFirefox&&browserClosed);assert(stats.profile_added>0&&stats.profile_modified>0);assert(stats.max_age_ms<=10000);assert(stats.max_inventory_ms<=5000);assert(after.sequence>beforeSequence);assert(stats.profile_scans>2);assert(stats.active_checkpoints>0&&stats.active_group_inventories>0&&stats.active_profile_modifications>0);assert(!inventory.capacityOperation);
 const result={passed:true,id:c.id,installation:c.installation,baselineEvidence,optimized,task_cap:CAP,browserVersion,CA_fingerprint:new X509Certificate(good.ca).fingerprint256,Firefox_untrusted_rejected:negativeFirefox,Node_untrusted_rejected:nodeUntrusted,explicit_CA_HTTPS:true,windows_trust_changed:false,TLS_disabled:false,profile_new:true,profile_preferences:'same existing TLS probe; trust settings only; no growth reduction',activity_ms,browser_closed:browserClosed,capacity_released:true,post_refresh_sequence:after.sequence,high_water:after.conservative_additional,...stats,SQL:0,preparations:0,integral10:0,artifact_manifest:approved.sha,artifact_files_rehashed:0,source_sha256:sourceHashes()};
 fs.writeFileSync(resolve(task.root,'native-result.json'),JSON.stringify(result,null,2),{flag:'wx'});
 console.log(JSON.stringify({passed:true,id:c.id,activity_ms,max_age_ms:stats.max_age_ms,complete_checkpoints:stats.complete_checkpoints,profile_peak_bytes:stats.profile_peak_bytes,high_water:after.conservative_additional,PHP_reads:stats.PHP.length}));
}catch(error){
 failure(primary??error);const e=primary??error;fs.writeFileSync(resolve(task.root,'native-failure.json'),JSON.stringify({passed:false,id:c.id,class:e.name,code:e.code??null,message:e.message,first_IO_error:e.first_error??null,scan_differences:e.scan_differences??null,inventory_elapsed_ms:e.elapsed_ms??null,retry_wait_ms:e.retry_wait_ms??null,diagnostic:e.diagnostic??null,stats,source_sha256:sourceHashes()},null,2),{flag:'wx'});console.log(JSON.stringify({passed:false,id:c.id,code:e.code??null,error:e.message}));process.exitCode=1;
}finally{
 clearInterval(ageTimer);
 if(context)try{await context.close();context=null;}catch(e){secondary.push({phase:'browser_close',class:e.name});}
 try{await inventory?.drain();}catch(e){if(!primary)failure(e);secondary.push({phase:'inventory_drain',code:e.code??null});}
 let released=null;try{released=await keeper?.close();}catch(e){if(!primary)failure(e);secondary.push({phase:'power_drain',message:e.message});}
 try{await closeServer(goodServer);await closeServer(badServer);}catch(e){if(!primary)failure(e);secondary.push({phase:'HTTPS_close',class:e.name});}
 fs.writeFileSync(resolve(task.root,'measurements.json'),JSON.stringify(measurements),{flag:'wx'});
 const cleanup={id:c.id,PowerRequest_released:released?.released===true,power_worker_state:released?.state,worker_pid:workerPid,main_pid:process.pid,browser_started:browserStarted,browser_closed:context===null,capacity_released:!inventory?.capacityOperation,inventory_pending:!!inventory?.pending,HTTPS_closed:!goodServer?.listening&&!badServer?.listening,secondary,primary_code:primary?.code??null};
 fs.writeFileSync(resolve(task.root,'native-cleanup.json'),JSON.stringify(cleanup,null,2),{flag:'wx'});
 if(c.sha)milestone('resources_drained',cleanup);
 if(primary||secondary.length||!cleanup.PowerRequest_released){process.exitCode=1;ledger.retain('native-firefox');}
 fs.writeFileSync(resolve(task.root,'overall-status.json'),JSON.stringify({passed:!process.exitCode&&fs.existsSync(resolve(task.root,'native-result.json')),primary_code:primary?.code??null,cleanup_confirmed:cleanup.PowerRequest_released&&cleanup.browser_closed&&cleanup.HTTPS_closed&&!cleanup.inventory_pending&&cleanup.capacity_released,secondary_count:secondary.length,SQL:0},null,2),{flag:'wx'});
 if(!fs.existsSync(c.stop_file))fs.writeFileSync(c.stop_file,JSON.stringify({id:c.id,reason:process.exitCode?'native_failed':'native_closed'}),{flag:'wx'});
 console.log(JSON.stringify({cleanup,SQL:0}));
}
