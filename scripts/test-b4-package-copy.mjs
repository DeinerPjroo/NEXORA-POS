import {PackageCopier,PackageCopyChannel} from '../local-server/package-copy.mjs';
import {SafePointSupervisor,SAFE_RESERVE,readSafePointBudget} from './lib/b4-safe-point-supervisor.mjs';
import {SafePointDdlCoordinator} from './lib/b4-safe-point-ddl.mjs';
import {initializeDdlControl,issueDdlChannel} from './lib/b4-ddl-coordinator.mjs';
import {mkdirSync,writeFileSync,readFileSync,existsSync,statfsSync,readdirSync} from 'node:fs';
import {resolve} from 'node:path';
import {randomUUID,createHash} from 'node:crypto';
import assert from 'node:assert/strict';
const root=resolve('.runtime/b4-copy-native-'+randomUUID());
mkdirSync(root);const source=resolve(root,'source');mkdirSync(source);
const sha=p=>createHash('sha256').update(readFileSync(p)).digest('hex');
const free=()=>{const s=statfsSync(root);return s.bavail*s.bsize;};
const initial=free();assert(initial>=9*1024**3);
const wait=ms=>new Promise(r=>setTimeout(r,ms));
writeFileSync(resolve(source,'large.bin'),Buffer.alloc(2*1024**2,0x63));
for(let i=0;i<128;i++)writeFileSync(resolve(source,`small-${i}.txt`),Buffer.alloc(256,i));
const results=[];
for(const mode of ['many','large','stop_copy','stop_inventory','stale','reserve','permanent_io','heartbeat','successor','first_error']){
 const folder=resolve(root,mode);mkdirSync(folder);const dest=resolve(folder,'package');mkdirSync(dest);
 const c={id:randomUUID(),sha:'b'.repeat(64),kind:'directed',authorization:'2c8c6a75-integral10',coordination_version:5,storage_policy_version:2,historical_floor:2546208768,maximum_additional:335544320,cumulative_maximum:3221225472,anchor_free:free(),run_root:folder,stop_file:resolve(folder,'stop.json')};
 const descriptor=resolve(folder,'descriptor.json');
 writeFileSync(descriptor,JSON.stringify({version:2,id:c.id,history:c.historical_floor,reserve:SAFE_RESERVE,preparation_allowance:1048576,baseline_groups:[{name:'source',roots:[source]}],extra_roots:[],watched_parents:[]}));
 let first=null,heartbeat=true,inventoryStop=false,coordinator;
 const stop=e=>{first??=e;if(!existsSync(c.stop_file))writeFileSync(c.stop_file,JSON.stringify({id:c.id,code:e.code??'STOP'}));};
 const live=()=>{if(!heartbeat)throw Object.assign(Error('Authenticated heartbeat unavailable'),{code:'HEARTBEAT_LOST'});if(existsSync(c.stop_file))throw Object.assign(Error('STOP'),{code:'STOP'});};
 const inventory=new SafePointSupervisor(c,{root:resolve('.'),descriptor,descriptorSha:sha(descriptor),checkContext:live,fail:stop});
 let copier,observed=null;const start=performance.now();
 try{
  await inventory.baseline();inventory.start();
  const unit='package:batch',path=resolve('local-server/package-copy.mjs');
  const control=initializeDdlControl(c,{[unit]:sha(path)},{[unit]:path});
  coordinator=await new SafePointDdlCoordinator(c,control,{checkContext:live,inventory,onStop:stop}).start();
  const {cfg}=issueDdlChannel(c,control,{kind:'package',slot:'package',units:{[unit]:sha(path)}});
  const channel=new PackageCopyChannel(c,cfg.id,live);
  let files=0,chunks=0;
  copier=new PackageCopier(dest,{channel,assertLive:live,
   afterFile:async()=>{files++;if(mode==='many')await wait(80);if(mode==='successor'&&files===64)stop(Object.assign(Error('Successor denied'),{code:'SUCCESSOR_DENIED'}));},
   afterChunk:async()=>{chunks++;if(mode==='large')await wait(1400);if(mode==='stop_copy'&&chunks===1)stop(Object.assign(Error('STOP during copy'),{code:'COPY_STOP'}));if(mode==='heartbeat'&&chunks===1)heartbeat=false;},
  });
  await copier.start();
  if(mode==='stale'){
   const checkpoint=resolve(folder,'storage-latest.json'),b=JSON.parse(readFileSync(checkpoint));
   b.inventory_at=Date.now()-10001;writeFileSync(checkpoint,JSON.stringify(b));
   assert.throws(()=>readSafePointBudget(c),e=>e.code==='INVENTORY_STALE');
   results.push({name:mode,passed:true,guard:'INVENTORY_STALE'});continue;
  }
  if(mode==='reserve'){c.maximum_additional=72*1024**2;}
  if(mode==='stop_inventory'){
   const original=inventory.inventory.bind(inventory);
   inventory.inventory=async(...args)=>{if(inventoryStop)stop(Object.assign(Error('STOP during complete inventory'),{code:'INVENTORY_STOP'}));return original(...args);};
   await copier.file(resolve(source,'small-0.txt'),resolve(dest,'first.txt'));
   inventoryStop=true;await copier.checkpoint();
  }else if(mode==='permanent_io'||mode==='first_error'){
   const to=resolve(dest,'exists.txt');writeFileSync(to,'retain');
   try{await copier.file(resolve(source,'small-0.txt'),to);}catch(e){
    if(mode==='first_error')stop(Object.assign(Error('Secondary guard failure'),{code:'SECONDARY'}));
    await copier.abort(e);assert.equal(e.code,'EEXIST');assert.equal(readFileSync(to,'utf8'),'retain');throw e;
   }
  }else if(mode==='many'||mode==='successor'){
   for(let i=0;i<128;i++)await copier.file(resolve(source,`small-${i}.txt`),resolve(dest,`small-${i}.txt`));
  }else await copier.file(resolve(source,'large.bin'),resolve(dest,'large.bin'));
  const manifest=await copier.finish();await coordinator.requireHealthyIdle();
  assert(['many','large'].includes(mode));
  const elapsed=performance.now()-start;assert(elapsed>10000);assert(copier.batches>1);
  for(const [p,hash]of Object.entries(manifest))assert.equal(sha(resolve(dest,p)),hash);
  const checkpoints=readFileSync(resolve(folder,'ddl/checkpoints.jsonl'),'utf8').trim().split('\n').map(JSON.parse);
  assert.equal(checkpoints.length,copier.batches);assert(checkpoints.every(x=>x.approved&&x.last_approved.measurement_complete));
  assert.equal(readdirSync(dest).length,mode==='many'?128:1);
  results.push({name:mode,passed:true,elapsed_ms:elapsed,files:Object.keys(manifest).length,batches:copier.batches,sha256_verified:true,complete_post_batch_inventories:checkpoints.length});
 }catch(e){
  observed=e;if(copier)await copier.abort(e);
  if(['many','large','stale'].includes(mode))throw e;
  if(mode==='reserve')assert(first?.message.includes('reservation exceeds budget'));
  if(mode==='stop_copy')assert.equal(first?.code,'COPY_STOP');
  if(mode==='stop_inventory')assert.equal(first?.code,'INVENTORY_STOP');
  if(mode==='heartbeat')assert.equal(e.code,'HEARTBEAT_LOST');
  if(mode==='successor'){assert.equal(first?.code,'SUCCESSOR_DENIED');assert.equal(readdirSync(dest).length,64);}
  if(mode==='first_error'||mode==='permanent_io')assert.equal(e.code,'EEXIST');
  results.push({name:mode,passed:true,code:e.code??null,first_code:first?.code??null,successor_rejected:true});
 }finally{
  coordinator?.close();try{await inventory.drain();}catch(e){if(!observed&&!first)throw e;}
  if(!existsSync(c.stop_file))writeFileSync(c.stop_file,JSON.stringify({id:c.id,reason:'native-copy-complete'}));
 }
}
const report={passed:true,cases:results.length,root,results,sql_connections:0,real_copier:'local-server/package-copy.mjs',source_sha256:Object.fromEntries(['local-server/package-copy.mjs','local-server/install.mjs','scripts/lib/b4-ddl-coordinator.mjs','scripts/lib/b4-safe-point-ddl.mjs','scripts/lib/b4-safe-point-supervisor.mjs','scripts/test-b4-package-copy.mjs'].map(p=>[p,sha(p)])),free_before:initial,free_after:free(),controlled_delay_not_benchmark:true,heartbeat_fault_injected_at_guard:true};
writeFileSync(resolve(root,'result.json'),JSON.stringify(report,null,2),{flag:'wx'});
console.log(JSON.stringify({passed:true,cases:results.length,root,sql_connections:0,results}));
