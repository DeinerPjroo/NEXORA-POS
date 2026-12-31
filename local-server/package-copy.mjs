import { open, mkdir, readdir, lstat } from 'node:fs/promises';
import { readFileSync, existsSync } from 'node:fs';
import { resolve, relative, isAbsolute } from 'node:path';
import { createHash } from 'node:crypto';
import { authenticatedFrame,decodeFrame,atomicJson } from '../scripts/lib/b4-ddl-coordinator.mjs';
const wait=ms=>new Promise(r=>setTimeout(r,ms));

export async function packageSourceEntries(root){
 const entries=['app','config','routes','resources','public','vendor'].map(name=>({from:resolve(root,'backend',name),to:'backend/'+name,tree:true}));
 for(const name of (await readdir(resolve(root,'backend/bootstrap'))).filter(n=>n.endsWith('.php')))entries.push({from:resolve(root,'backend/bootstrap',name),to:'backend/bootstrap/'+name});
 for(const name of ['artisan','composer.json','composer.lock'])entries.push({from:resolve(root,'backend',name),to:'backend/'+name});
 entries.push({from:resolve(root,'scripts/lib'),to:'scripts/lib',tree:true},{from:resolve(root,'frontend/dist'),to:'site',tree:true});
 return entries;
}
export async function copyPackageSources(copier,source,destination){
 for(const e of await packageSourceEntries(source)){if(e.tree)await copier.tree(e.from,resolve(destination,e.to));else await copier.file(e.from,resolve(destination,e.to));}
 await copier.boundary();await mkdir(resolve(destination,'backend/bootstrap/cache'),{recursive:true});
}

// The installer and native tests share this actual copier and authenticated
// coordinator protocol. No SQL, clock changes, or financial authority here.
export class PackageCopyChannel {
 constructor(c,id,assertLive) {
  if(!/^[a-f0-9-]{36}$/.test(id??''))throw Error('Package channel missing');
  this.c=c;this.assertLive=assertLive;this.dir=resolve(c.run_root,'ddl/channels',id);this.seq=0;
  const control=JSON.parse(readFileSync(resolve(c.run_root,'ddl/control.private.json')));
  this.cfg=decodeFrame(JSON.parse(readFileSync(resolve(this.dir,'descriptor.private.json'))),control.secret).value;
  if(this.cfg.kind!=='package'||this.cfg.context_id!==c.id||this.cfg.context_sha!==c.sha||this.cfg.binary!==process.execPath)throw Error('Package channel identity rejected');
 }
 async exchange(phase,extra={}) {
  this.assertLive();const request={context_id:this.c.id,context_sha:this.c.sha,worker_id:this.cfg.id,pid:process.pid,binary:process.execPath,seq:++this.seq,phase,...extra};
  const frame=authenticatedFrame(request,this.cfg.secret);atomicJson(resolve(this.dir,'requests',`${this.seq}.json`),frame);
  const file=resolve(this.dir,'responses',`${this.seq}.json`),until=performance.now()+20000;
  while(!existsSync(file)){this.assertLive();if(performance.now()>until)throw Object.assign(Error('Package checkpoint communication lost'),{code:'DDL_COMMUNICATION'});await wait(10);}
  const b=decodeFrame(JSON.parse(readFileSync(file)),this.cfg.secret).value;
  const digest=createHash('sha256').update(Buffer.from(frame.payload,'base64')).digest('hex');
  if(b.context_id!==this.c.id||b.worker_id!==this.cfg.id||b.pid!==process.pid||b.seq!==this.seq||b.request_sha256!==digest||b.action==='stop')throw Object.assign(Error('Package checkpoint rejected'),{code:'PACKAGE_STOP'});
  return b;
 }
 async begin(){await this.exchange('hello');}
 async before(){const b=await this.exchange('before',{unit:'package:batch',source_sha256:this.cfg.units['package:batch']});if(b.action!=='permit'||!b.checkpoint_approved||(this.c.authorization==='e2a1f721-no-sql'?(b.total_reservation_bytes!==150994944||!Number.isSafeInteger(b.reservation_bytes)||b.reservation_bytes<=0||b.reservation_bytes>150994944):b.reservation_bytes!==75497472))throw Error('Package reservation rejected');}
 async after(){const b=await this.exchange('after',{unit:'package:batch',success:true});if(b.action!=='checkpoint'||!b.checkpoint_approved)throw Error('Package inventory not approved');}
 async failure(error){await this.exchange('after',{unit:'package:batch',success:false,error_code:error.code??'PACKAGE_IO'});}
 async finish(){const b=await this.exchange('finished');if(b.action!=='finished')throw Error('Package completion rejected');}
}

export class PackageCopier {
 constructor(root,{channel=null,assertLive=()=>{},afterChunk=async()=>{},afterFile=async()=>{}}={}) {
  this.root=resolve(root);this.channel=channel;this.assertLive=assertLive;this.afterChunk=afterChunk;this.afterFile=afterFile;this.manifest={};this.active=false;this.bytes=0;this.files=0;this.batches=0;
 }
 async start(){await this.channel?.begin();}
 async admit(){this.assertLive();if(!this.active){await this.channel?.before();this.active=true;this.started=performance.now();this.bytes=0;this.files=0;}}
 async checkpoint(){if(!this.active)return;await this.channel?.after();this.active=false;this.batches++;}
 async boundary(nextBytes=0){if(this.active&&(this.files>=64||this.bytes+nextBytes>8*1024**2||performance.now()-this.started>=1000))await this.checkpoint();await this.admit();}
 async file(from,to) {
  const rel=relative(this.root,resolve(to));if(rel.startsWith('..')||isAbsolute(rel))throw Error('Package destination outside installation');
  const before=await lstat(from,{bigint:true});if(!before.isFile()||before.isSymbolicLink())throw Error('Package source type rejected');
  await this.boundary();await mkdir(resolve(to,'..'),{recursive:true});
  const input=await open(from,'r');let output,primary;
  try {
   output=await open(to,'wx+');const hash=createHash('sha256'),buffer=Buffer.alloc(262144),verify=Buffer.alloc(262144);let pos=0;
   while(pos<Number(before.size)) {
    await this.boundary(Math.min(buffer.length,Number(before.size)-pos));this.assertLive();
    const {bytesRead}=await input.read(buffer,0,Math.min(buffer.length,Number(before.size)-pos),pos);if(!bytesRead)throw Error('Package source truncated');
    let written=0;while(written<bytesRead){const r=await output.write(buffer,written,bytesRead-written,pos+written);if(!r.bytesWritten)throw Error('Package short write');written+=r.bytesWritten;}
    await output.sync();let checked=0;while(checked<bytesRead){const r=await output.read(verify,checked,bytesRead-checked,pos+checked);if(!r.bytesRead)throw Error('Package readback truncated');checked+=r.bytesRead;}
    if(!verify.subarray(0,bytesRead).equals(buffer.subarray(0,bytesRead)))throw Error('Package content verification failed');
    hash.update(verify.subarray(0,bytesRead));pos+=bytesRead;this.bytes+=bytesRead;await this.afterChunk({from,to,bytes:bytesRead});
   }
   const after=await input.stat({bigint:true});if(before.ino!==after.ino||before.size!==after.size||before.mtimeNs!==after.mtimeNs)throw Error('Package source changed during copy');
   this.manifest[rel.replaceAll('\\','/')]=hash.digest('hex');this.files++;await this.afterFile({from,to});
  }catch(error){primary=error;throw error;}finally{
   let closeError;
   try{await output?.close();}catch(error){closeError=error;}
   try{await input.close();}catch(error){closeError??=error;}
   if(!primary&&closeError)throw closeError;
  }
 }
 async tree(from,to){await this.boundary();await mkdir(to,{recursive:true});for(const e of await readdir(from,{withFileTypes:true})){if(e.isSymbolicLink())throw Error('Package links forbidden');const source=resolve(from,e.name),dest=resolve(to,e.name);if(e.isDirectory())await this.tree(source,dest);else await this.file(source,dest);}}
 async finish(){await this.checkpoint();await this.channel?.finish();return this.manifest;}
 async abort(error){if(this.active){try{await this.channel?.failure(error);}catch{}}}
}
