import fs from 'node:fs';
import {resolve}from 'node:path';
import {randomUUID,createHash}from 'node:crypto';
import assert from 'node:assert/strict';
import {fullInventory,requireFreshInventory}from './lib/b4-safe-point-inventory.mjs';
import {PackageCopier}from '../local-server/package-copy.mjs';
const root=resolve('.runtime/b4-inventory-diagnostics-'+randomUUID());fs.mkdirSync(root);
const results=[],guard=()=>{const s=fs.statfsSync('.');assert(s.bavail*s.bsize>=9*1024**3);};
for(const mode of ['poll_writer','quiet','growth','identity','appearance','disappearance','active_growth','active_identity','active_missing','active_overflow']){
 const dir=resolve(root,mode);fs.mkdirSync(dir);const file=resolve(dir,'journal.jsonl');fs.writeFileSync(file,'{}\n');let caught;
 try{
  const active=mode.startsWith('active_');
  const snapshot=await fullInventory([dir],{assertLive:guard,activeAllocations:active?[{path:file,bytes:16384}]:[],onScan:scan=>{
   if(mode==='poll_writer'){for(let n=0;n<40;n++)fs.appendFileSync(file,JSON.stringify({role:'package-copy',scan,n,padding:'x'.repeat(160)})+'\n');return;}
   if(scan!==1)return;
   if(['growth','active_growth'].includes(mode))fs.appendFileSync(file,Buffer.alloc(8192));
   if(['identity','active_identity'].includes(mode)){fs.renameSync(file,resolve(dir,'original'));fs.writeFileSync(file,'replacement');}
   if(mode==='appearance')fs.writeFileSync(resolve(dir,'new'),'new');
   if(['disappearance','active_missing'].includes(mode))fs.renameSync(file,resolve(root,'retained-'+mode));
   if(mode==='active_overflow')fs.appendFileSync(file,Buffer.alloc(20480));
  }});
  assert(!['poll_writer','active_identity','active_missing','active_overflow'].includes(mode));
  if(mode==='active_growth'){assert.equal(snapshot.rows.find(r=>r.path===file).bytes,16384);assert(snapshot.scan_differences.some(d=>d.changes.some(x=>x.change==='observed_allocation')));}
  if(['growth','identity','appearance','disappearance'].includes(mode))assert(snapshot.scan_differences.some(d=>d.total>0));
  fs.writeFileSync(resolve(root,mode+'-evidence.json'),JSON.stringify({complete:snapshot.complete,scans:snapshot.scans,differences:snapshot.scan_differences},null,2));
 }catch(e){caught=e;const codes={poll_writer:'INVENTORY_INCOMPLETE',active_identity:'INVENTORY_ACTIVE_IDENTITY',active_missing:'INVENTORY_ACTIVE_MISSING',active_overflow:'INVENTORY_ACTIVE_BOUND'};assert.equal(e.code,codes[mode]);if(mode==='poll_writer')assert(e.scan_differences.some(d=>d.changes.some(x=>x.path===file&&x.change==='allocation')));fs.writeFileSync(resolve(root,mode+'-evidence.json'),JSON.stringify({code:e.code,first:e.first_error??null,differences:e.scan_differences??[]},null,2));}
 results.push({name:mode,passed:true,rejected:!!caught,code:caught?.code??null});
}
assert.throws(()=>requireFreshInventory({complete:true,at:Date.now()-10001},{maxAgeMs:10000,reservation:20971520,requiredBytes:20971520}),e=>e.code==='INVENTORY_STALE');results.push({name:'checkpoint_expired',passed:true});
assert.throws(()=>requireFreshInventory({complete:true,at:Date.now()},{maxAgeMs:10000,reservation:0,requiredBytes:20971520}));results.push({name:'reservation_insufficient',passed:true});
const copyRoot=resolve(root,'permanent-io');fs.mkdirSync(copyRoot);const source=resolve(copyRoot,'source'),dest=resolve(copyRoot,'exists');fs.writeFileSync(source,'source');fs.writeFileSync(dest,'retain');const copier=new PackageCopier(copyRoot);
await assert.rejects(copier.file(source,dest),e=>e.code==='EEXIST');assert.equal(fs.readFileSync(dest,'utf8'),'retain');results.push({name:'copy_permanent_io_preserves_existing',passed:true});
const paths=['scripts/test-b4-inventory-diagnostics.mjs','scripts/lib/b4-safe-point-inventory.mjs','local-server/package-copy.mjs'];
const report={passed:true,root,cases:results.length,results,sql_connections:0,scope:'actual filesystem and functions; not the native keeper acceptance',source_sha256:Object.fromEntries(paths.map(p=>[p,createHash('sha256').update(fs.readFileSync(p)).digest('hex')]))};fs.writeFileSync(resolve(root,'result.json'),JSON.stringify(report,null,2),{flag:'wx'});console.log(JSON.stringify({passed:true,cases:results.length,root,results}));
