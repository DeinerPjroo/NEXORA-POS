import fs from 'node:fs';
import {resolve,dirname} from 'node:path';
import {randomBytes,randomUUID,createHash,createHmac,timingSafeEqual} from 'node:crypto';
import {execFileSync} from 'node:child_process';
import {authenticatedFrame,decodeFrame} from './b4-ddl-coordinator.mjs';
const sha=b=>createHash('sha256').update(b).digest('hex');
const integer=n=>Number.isSafeInteger(n)&&n>=0;
function verifyPrivateInheritance(path){
 if(fs.lstatSync(path).isSymbolicLink()||fs.realpathSync(path)!==resolve(path))throw Error('Redirected private parent');
 const literal=path.replaceAll("'","''");
 const ps=`$ErrorActionPreference='Stop';$ProgressPreference='SilentlyContinue';$a=Get-Acl -LiteralPath '${literal}';$s=[System.Security.Principal.WindowsIdentity]::GetCurrent().User.Value;$r=@($a.GetAccessRules($true,$true,[System.Security.Principal.SecurityIdentifier]));if($r.Count -ne 2){throw 'Unexpected ACL'};foreach($x in $r){if($x.IdentityReference.Value -notin @($s,'S-1-5-18') -or $x.AccessControlType -ne 'Allow' -or ($x.FileSystemRights -band [System.Security.AccessControl.FileSystemRights]::FullControl) -ne [System.Security.AccessControl.FileSystemRights]::FullControl -or ($x.InheritanceFlags -band [System.Security.AccessControl.InheritanceFlags]::ContainerInherit) -eq 0 -or ($x.InheritanceFlags -band [System.Security.AccessControl.InheritanceFlags]::ObjectInherit) -eq 0){throw 'Private inheritance rejected'}};'verified'`;
 if(execFileSync('C:/Windows/System32/WindowsPowerShell/v1.0/powershell.exe',['-NoProfile','-EncodedCommand',Buffer.from(ps,'utf16le').toString('base64')],{windowsHide:true,encoding:'utf8',timeout:10000,stdio:['ignore','pipe','pipe']}).trim()!=='verified')throw Error('Private inheritance unavailable');
}
export class TaskBudget {
 static create(root,header,options={}){
  const inherit=options.inheritAclFrom!==undefined;
  if(inherit){const parent=resolve(options.inheritAclFrom);if(process.platform!=='win32'||dirname(resolve(root))!==parent)throw Error('Private inheritance scope rejected');verifyPrivateInheritance(parent);}
  if(fs.existsSync(root))throw Error('Budget root already exists');fs.mkdirSync(root);
  if(inherit)verifyPrivateInheritance(resolve(root));
  else if(process.platform==='win32'){const sid=execFileSync('C:/Windows/System32/whoami.exe',['/user','/fo','csv','/nh'],{encoding:'utf8',windowsHide:true}).match(/S-1-5-[0-9-]+/)[0];execFileSync('C:/Windows/System32/icacls.exe',[root,'/inheritance:r','/grant:r',`*${sid}:(OI)(CI)F`,'*S-1-5-18:(OI)(CI)F'],{stdio:'pipe',windowsHide:true});}
  const key=randomBytes(32).toString('hex');header={version:1,...header,key_sha256:sha(key)};
  if(!integer(header.floor)||!integer(header.cap)||!integer(header.pending)||!integer(header.global)||header.pending>header.cap||header.floor+header.cap>header.global)throw Error('Budget header invalid');
  fs.writeFileSync(resolve(root,'key.private'),key,{flag:'wx'});fs.writeFileSync(resolve(root,'header.json'),JSON.stringify(header),{flag:'wx'});fs.writeFileSync(resolve(root,'journal.jsonl'),'',{flag:'wx'});
  return new TaskBudget(root,sha(fs.readFileSync(resolve(root,'header.json'))));
 }
 constructor(root,expected){this.root=resolve(root);this.expected=expected;}
 read(){
  for(const f of [this.root,resolve(this.root,'header.json'),resolve(this.root,'key.private'),resolve(this.root,'journal.jsonl')])if(fs.lstatSync(f).isSymbolicLink())throw Error('Redirected budget');
  const raw=fs.readFileSync(resolve(this.root,'header.json'));if(sha(raw)!==this.expected)throw Error('Budget header changed');
  const h=JSON.parse(raw),key=fs.readFileSync(resolve(this.root,'key.private'),'utf8');if(sha(key)!==h.key_sha256)throw Error('Budget key changed');
  const bytes=fs.readFileSync(resolve(this.root,'journal.jsonl'),'utf8');if(Buffer.byteLength(bytes)>4194304||(bytes&&!bytes.endsWith('\n')))throw Error('Incomplete budget journal');
  const s={header:h,charged:h.pending,committed:h.pending,seq:0,digest:this.expected,leases:{}};
  for(const line of bytes.trim().split('\n').filter(Boolean)){
   const e=decodeFrame(JSON.parse(line),key).value;
   if(e.seq!==s.seq+1||e.prev!==s.digest)throw Error('Budget chain rejected');
   TaskBudget.apply(s,e);s.seq=e.seq;s.digest=sha(line);
  }
  return s;
 }
 static apply(s,e){
  if(!/^[a-zA-Z0-9_-]{1,100}$/.test(e.id??''))throw Error('Budget operation id invalid');
  if(e.action==='amend_cap'){
   if(e.id!=='authorization-275db048'||s.header.floor!==3179102208||s.header.global!==3758096384||s.header.cap!==367001600||e.amount!==440401920||e.proof!=='22a98a4be4b7f403d40ec63c28f746870348d4874576091356fb562f19c6f7fd')throw Error('Budget amendment not authorized');
   s.header.cap=e.amount;s.cap_authorization={id:e.id,proof:e.proof};return;
  }
  const l=s.leases[e.id];
  if(e.action==='reserve'){
   if(l||!integer(e.amount)||e.amount===0)throw Error('Duplicate/invalid reservation');
   if(s.committed+e.amount>s.header.cap||s.header.floor+s.committed+e.amount>s.header.global)throw Object.assign(Error('Joint budget insufficient'),{code:'TASK_BUDGET_LIMIT'});
   s.leases[e.id]={maximum:e.amount,observed:0,closed:false};s.committed+=e.amount;
  }else{
   if(!l||l.closed||!integer(e.amount)||e.amount<l.observed||e.amount>l.maximum)throw Error('Budget observation rejected');
   s.charged+=e.amount-l.observed;l.observed=e.amount;
   if(e.action==='settle'){
    if(!/^[a-f0-9]{64}$/.test(e.proof??''))throw Error('Budget completion proof required');
    s.committed-=l.maximum-e.amount;l.closed=true;l.proof=e.proof;l.closed_action='settle';
   }else if(e.action==='retain'){
    s.charged+=l.maximum-l.observed;l.observed=l.maximum;l.closed=true;l.closed_action='retain';
   }else if(e.action!=='observe')throw Error('Budget event invalid');
  }
  if(s.charged>s.committed||s.committed>s.header.cap||s.header.floor+s.committed>s.header.global)throw Error('Budget invariant rejected');
 }
 transaction(action,id,amount,proof=null){
  const lock=resolve(this.root,'write.lock'),token=randomUUID();let fd;
  try{fd=fs.openSync(lock,'wx');fs.writeFileSync(fd,token);fs.fsyncSync(fd);}catch(e){if(fd!==undefined)fs.closeSync(fd);throw Object.assign(Error('Budget lock unavailable; no stale-lock deletion'),{code:'TASK_BUDGET_LOCK'});}
  try{
   const s=this.read(),l=s.leases[id];
   if(action==='amend_cap'&&s.cap_authorization?.id===id){if(s.header.cap!==amount||s.cap_authorization.proof!==proof)throw Error('Amendment replay mismatch');return s;}
   if(action==='reserve'&&l){if(l.maximum!==amount)throw Error('Reservation replay mismatch');return s;}
   if(action==='observe'&&l&&amount===l.observed)return s;
   if(action==='settle'&&l?.closed&&l.closed_action==='settle'&&l.observed===amount&&l.proof===proof)return s;
   if(action==='retain'&&l?.closed&&l.closed_action==='retain'&&l.observed===l.maximum)return s;
   const e={seq:s.seq+1,prev:s.digest,action,id,amount,proof};TaskBudget.apply(s,e);
   const key=fs.readFileSync(resolve(this.root,'key.private'),'utf8'),line=JSON.stringify(authenticatedFrame(e,key))+'\n';
   const out=fs.openSync(resolve(this.root,'journal.jsonl'),'a');try{fs.writeFileSync(out,line);fs.fsyncSync(out);}finally{fs.closeSync(out);}
   return this.read();
  }finally{fs.closeSync(fd);if(fs.readFileSync(lock,'utf8')!==token)throw Error('Budget lock identity changed');fs.unlinkSync(lock);}
 }
 reserve(id,amount){return this.transaction('reserve',id,amount);}
 observe(id,amount){return this.transaction('observe',id,amount);}
 settle(id,amount,proof){return this.transaction('settle',id,amount,proof);}
 retain(id){return this.transaction('retain',id,this.read().leases[id]?.observed??0);}
 sealSnapshot(record,state){
  if(!Number.isSafeInteger(state.seq)||state.seq<0||!/^[a-f0-9]{64}$/.test(state.digest??'')||record.task_budget_header!==this.expected)throw Error('Snapshot budget revision rejected');
  const key=fs.readFileSync(resolve(this.root,'key.private'),'utf8');if(sha(key)!==state.header.key_sha256)throw Error('Budget key changed');
  const value={...record,task_budget_sequence:state.seq,task_budget_revision:state.digest};
  return {...value,task_budget_frame:authenticatedFrame(value,key)};
 }
 verifySnapshot(snapshot,state){
  const key=fs.readFileSync(resolve(this.root,'key.private'),'utf8');
  if(sha(key)!==state.header.key_sha256)throw Error('Budget key changed');
  const {task_budget_frame:frame,...record}=snapshot;
  if(!frame||typeof frame.payload!=='string'||frame.payload.length>349528||!/^(?:[A-Za-z0-9+/]{4})*(?:[A-Za-z0-9+/]{2}==|[A-Za-z0-9+/]{3}=)?$/.test(frame.payload)||!/^[a-f0-9]{64}$/.test(frame.mac??''))throw Error('Checkpoint MAC missing or invalid');
  const bytes=Buffer.from(frame.payload,'base64');
  if(bytes.length>262144||!timingSafeEqual(createHmac('sha256',key).update(bytes).digest(),Buffer.from(frame.mac,'hex')))throw Error('Checkpoint MAC rejected');
  if(JSON.stringify(JSON.parse(bytes))!==JSON.stringify(record))throw Error('Checkpoint payload changed');
 }
 // Explicit double collect, matching the PHP protocol. Only this method can
 // pass a jointly authenticated generation to the private admission predicate.
 admitCheckpoint(c,forecast,{live,validate,observer}={}){
  const started=performance.now(),path=resolve(c.run_root,'storage-latest.json'),lockPath=resolve(this.root,'write.lock');
  let first=null,snapshot={},after={},attempt=0,observerFailed=false;
  const diagnostic=condition=>({component:'TaskBudget.admitCheckpoint',condition,
   checkpoint_revision:integer(snapshot.sequence)?snapshot.sequence:null,
   checkpoint_journal_revision:integer(snapshot.task_budget_sequence)?snapshot.task_budget_sequence:null,
   journal_revision:integer(after.seq)?after.seq:null,
   growth:integer(snapshot.conservative_additional)?snapshot.conservative_additional:null,
   lease_observed:integer(after.leases?.[c.task_budget_lease]?.observed)?after.leases[c.task_budget_lease].observed:null});
  const reject=(reason,condition)=>{throw Object.assign(Error(reason),{code:reason,diagnostic:diagnostic(condition)});};
  const emit=(phase,data={})=>{if(observer&&!observerFailed)try{observer(phase,{attempt,...data});}catch{observerFailed=true;reject('STORAGE_COMMUNICATION','diagnostic_sink_unavailable');}};
  const deadline=()=>{if(performance.now()-started>500)reject('STORAGE_READ_INCONSISTENT','read_deadline');};
  const guard=()=>{
   if(c.stop_file&&fs.existsSync(c.stop_file))reject('STORAGE_CONTEXT_CLOSED','stop_present');
   try{live();}catch(e){if(e.code?.startsWith('STORAGE_'))throw e;reject(e.code==='SUPERVISOR_COMMUNICATION'?'STORAGE_COMMUNICATION':'STORAGE_IDENTITY','context_guard_unavailable');}
   deadline();
  };
  const lock=()=>{
   try{
    const st=fs.lstatSync(lockPath);if(st.isSymbolicLink())reject('STORAGE_IDENTITY','redirected_budget_lock');
    const raw=fs.readFileSync(lockPath);if(raw.length>4096)reject('STORAGE_INTEGRITY','budget_lock_bound');
    return {identity:st.dev+':'+st.ino,token:sha(raw),size:raw.length};
   }catch(e){if(e.code==='ENOENT')return null;if(e.code?.startsWith('STORAGE_'))throw e;reject('STORAGE_COMMUNICATION','lock_unavailable');}
  };
  const ledger=()=>{
   try{return this.read();}catch(e){
    const reason=e.message==='Incomplete budget journal'?'STORAGE_JOURNAL_INCOMPLETE':e instanceof SyntaxError||e.code==='DDL_AUTH'||/header changed|key changed|chain|Redirected/.test(e.message)?'STORAGE_INTEGRITY':'STORAGE_COMMUNICATION';
    reject(reason,reason==='STORAGE_JOURNAL_INCOMPLETE'?'journal_incomplete':'journal_authentication_or_unavailable');
   }
  };
  const checkpoint=()=>{
   try{
    if(fs.lstatSync(c.run_root).isSymbolicLink()||fs.lstatSync(path).isSymbolicLink())reject('STORAGE_IDENTITY','redirected_checkpoint');
    const bytes=fs.readFileSync(path);if(bytes.length>524288)reject('STORAGE_INTEGRITY','checkpoint_bound');
    const value=JSON.parse(bytes);if(!value||typeof value!=='object'||Array.isArray(value))reject('STORAGE_INTEGRITY','checkpoint_shape');
    return {value,hash:sha(bytes)};
   }catch(e){if(e.code?.startsWith('STORAGE_'))throw e;reject(e instanceof SyntaxError?'STORAGE_INTEGRITY':'STORAGE_COMMUNICATION',e instanceof SyntaxError?'checkpoint_incomplete':'checkpoint_unavailable');}
  };
  if(typeof live!=='function'||typeof validate!=='function'||resolve(c.task_budget_root)!==this.root||c.task_budget_sha256!==this.expected)reject('STORAGE_IDENTITY','reader_owner_binding');
  for(attempt=1;attempt<=4;attempt++){
   try{
    guard();const initialLock=lock();
    if(initialLock){
     emit('writer_lock_seen');const next=lock();
     if(next&&initialLock.identity===next.identity&&initialLock.size>0&&next.size>0&&initialLock.token!==next.token)reject('STORAGE_LOCK_LOST','writer_lock_owner_changed');
     reject('STORAGE_LOCK_UNAVAILABLE','writer_lock_busy');
    }
    const before=ledger();emit('journal_before');deadline();
    const record=checkpoint();snapshot=record.value;emit('checkpoint_before');deadline();
    for(const key of ['sequence','task_budget_sequence','task_charged','task_committed','task_available'])if(!integer(snapshot[key]))reject('STORAGE_GENERATION_INVALID','checkpoint_generation_fields');
    if(snapshot.sequence<1||!/^[a-f0-9]{64}$/.test(snapshot.task_budget_revision??''))reject('STORAGE_GENERATION_INVALID','checkpoint_generation_missing');
    try{this.verifySnapshot(snapshot,before);}catch{reject('STORAGE_INTEGRITY','checkpoint_authentication');}
    const again=checkpoint();after=ledger();emit('journal_after');guard();
    if(lock()!==null)reject('STORAGE_READ_INCONSISTENT','writer_in_progress');
    if(before.seq!==after.seq||before.digest!==after.digest||record.hash!==again.hash)reject('STORAGE_READ_INCONSISTENT','revision_changed_during_read');
    if(snapshot.id!==c.id||snapshot.context_sha!==c.sha||snapshot.task_budget_header!==this.expected||after.header.floor!==c.historical_floor||after.header.global!==c.cumulative_maximum)reject('STORAGE_IDENTITY','checkpoint_or_ledger_identity');
    const lease=after.leases[c.task_budget_lease];
    if(!lease||lease.maximum!==c.maximum_additional)reject('STORAGE_IDENTITY','joint_reservation_owner');
    if(lease.closed)reject('STORAGE_CONTEXT_CLOSED','lease_closed');
    if(snapshot.task_budget_sequence>after.seq)reject('STORAGE_GENERATION_INVALID','checkpoint_ahead_of_journal');
    if(snapshot.task_budget_sequence<after.seq)reject('STORAGE_READ_INCONSISTENT','journal_ahead_of_checkpoint');
    if(snapshot.task_budget_revision!==after.digest)reject('STORAGE_GENERATION_INVALID','generation_digest_mismatch');
    // Do not reread the ledger in admit: use exactly the authenticated pair.
    this.#admitState(after,c.task_budget_lease,snapshot.conservative_additional,forecast);
    if(snapshot.task_charged!==after.charged||snapshot.task_committed!==after.committed||snapshot.task_available!==after.header.cap-after.committed||snapshot.conservative_additional!==lease.observed||snapshot.cumulative_conservative!==after.header.floor+after.committed)reject('STORAGE_GENERATION_INVALID','generation_accounting_mismatch');
    const result=validate(snapshot,after);guard();emit('accepted',{elapsed_ms:performance.now()-started});guard();return result;
   }catch(e){
    if(!e.code?.startsWith('STORAGE_')&&e.code!=='TASK_BUDGET_ADMISSION')throw e;
    first??=e;const elapsed=performance.now()-started;
    const retry=['STORAGE_READ_INCONSISTENT','STORAGE_LOCK_UNAVAILABLE'].includes(e.code)&&attempt<4&&elapsed+10<500;
    emit(retry?'retry':'rejected',{condition:e.diagnostic?.condition??e.diagnostic?.predicate,first_condition:first.diagnostic?.condition??first.diagnostic?.predicate,elapsed_ms:elapsed});
    if(!retry){e.diagnostic={...e.diagnostic,attempts:attempt,elapsed_ms:elapsed,first_condition:first.diagnostic?.condition??first.diagnostic?.predicate};throw e;}
    Atomics.wait(new Int32Array(new SharedArrayBuffer(4)),0,0,10);
   }
  }
 }
 admit(id,measured,forecast=0){return this.#admitState(this.read(),id,measured,forecast);}
 #admitState(s,id,measured,forecast){
  const l=s.leases[id];
  // Same predicates and order as the original admission. Capture the rejected
  // generation itself; another read would risk reporting different operands.
  const predicate=!l?'lease_missing':l.closed?'lease_closed':!integer(forecast)?'forecast_invalid':!integer(measured)?'measurement_invalid':measured<l.observed?'measurement_below_high_water':measured+forecast>l.maximum?'lease_capacity_exceeded':null;
  if(predicate){
   const number=n=>Number.isSafeInteger(n)?n:null;
   throw Object.assign(Error('Joint reservation admission rejected'),{
    code:'TASK_BUDGET_ADMISSION',
    diagnostic:{component:'TaskBudget.admit',predicate,
     lease_id:typeof id==='string'&&/^[a-zA-Z0-9_-]{1,100}$/.test(id)?id:null,
     measured:number(measured),requested:number(forecast),
     observed:number(l?.observed),maximum:number(l?.maximum),
     available_from_observed:number(l?l.maximum-l.observed:null),
     available_from_measured:number(l&&integer(measured)?l.maximum-measured:null),
     lease_closed:l?.closed??null,journal_sequence:s.seq,journal_digest:s.digest,
     header_sha256:this.expected,floor:s.header.floor,cap:s.header.cap,
     global:s.header.global,charged:s.charged,committed:s.committed},
   });
  }
  return s;
 }
}
