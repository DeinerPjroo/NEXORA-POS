import fs from 'node:fs';import fsp from 'node:fs/promises';import{resolve,relative}from 'node:path';import{createHash}from 'node:crypto';
import{ROOT,PHP,INSTALLS,contained}from './contract.mjs';
export const ARTIFACT_ROOT=resolve(ROOT,'.runtime/b4-attempt10-d4b8b72e-a717-4527-aa64-47734f68c08a/payload');
export const ARTIFACT_MANIFEST=resolve(ROOT,'.runtime/b4-task-e2a-1f96e8ec-6d96-422d-895c-c670d1e8c33f/readonly-recovery/code-manifest.json');
export const ARTIFACT_SHA='61d47757075debe356ee1dd6f6b53c977bc572fd979aa493c39c06f73e71517e';
export function artifact(){const raw=fs.readFileSync(ARTIFACT_MANIFEST);if(createHash('sha256').update(raw).digest('hex')!==ARTIFACT_SHA)throw Error('Artifact manifest changed');const m=JSON.parse(raw);if(m.files!==10139||!m.all_source_destination_hashes_equal)throw Error('Artifact evidence invalid');return {root:ARTIFACT_ROOT,manifest:ARTIFACT_MANIFEST,sha:ARTIFACT_SHA,files:m.manifest};}
export function codePath(root,p,name){if(!p.codeArtifact)return contained(root,name);if(p.codeArtifact.root!==ARTIFACT_ROOT||p.codeArtifact.sha!==ARTIFACT_SHA||p.codeArtifact.manifest!==ARTIFACT_MANIFEST)throw Error('Unapproved code artifact');return contained(ARTIFACT_ROOT,name);}
export function sitePath(root,p){return p.codeArtifact?resolve(codePath(root,p,'site/index.html'),'..'):resolve(root,'site');}
export function artifactPreflight(){
 const a=artifact();
 for(const name of ['backend/app/Console/Commands/BackupCreate.php','backend/bootstrap/app.php','site/index.html']){
  const file=contained(a.root,name),b=fs.readFileSync(file);if(createHash('sha256').update(b).digest('hex')!==a.files[name].sha256)throw Error('Preflight sample changed');
  let fd;try{fd=fs.openSync(file,'r+');throw Error('Code is writable');}catch(e){if(!['EACCES','EPERM'].includes(e.code))throw e;}finally{if(fd!==undefined)fs.closeSync(fd);}
 }
 for(const file of [PHP,resolve(a.root,'backend/vendor/autoload.php'),resolve(a.root,'backend/bootstrap/app.php'),resolve(a.root,'site/index.html'),resolve(ROOT,'local-server/identity-entry.php'),resolve(ROOT,'local-server/supervisor.mjs')])if(!fs.statSync(file).isFile())throw Error('Required runtime path missing');
 if(!fs.statSync(INSTALLS).isDirectory())throw Error('Private state root missing');
 return {artifact_sha:a.sha,files:Object.keys(a.files).length,samples:3,readable:true,write_denied:true,required_paths:6};
}
export async function verifyArtifact(inventory,live){
 const a=artifact(),names=Object.keys(a.files);if(names.length!==10139)throw Error('Artifact count invalid');
 let waited=0;for(let at=0;at<names.length;at+=4){while(inventory?.pending){waited++;await inventory.pending;}live();await Promise.all(names.slice(at,at+4).map(async name=>{const file=contained(a.root,name),b=await fsp.readFile(file),e=a.files[name];if(b.length!==e.size||createHash('sha256').update(b).digest('hex')!==e.sha256)throw Error('Artifact file mismatch: '+name);let handle;try{handle=await fsp.open(file,'r+');throw Error('Writable code file: '+name);}catch(error){if(!['EPERM','EACCES'].includes(error.code))throw error;}finally{await handle?.close();}}));await new Promise(yes=>setImmediate(yes));}
 // Directory enumeration checks unexpected files without a redundant metadata
 // traversal racing the inventory. Every expected file was fully hashed.
 let count=0;const dirs=[a.root];while(dirs.length){while(inventory?.pending)await inventory.pending;live();const d=dirs.pop();for(const e of await fsp.readdir(d,{withFileTypes:true})){if(e.isSymbolicLink())throw Error('Artifact link rejected');const file=resolve(d,e.name);if(e.isDirectory())dirs.push(file);else {count++;if(!a.files[relative(a.root,file).replaceAll('\\','/')])throw Error('Unexpected code file');}}}
 if(count!==names.length)throw Error('Artifact enumeration mismatch');return {files:count,waited_for_inventory:waited,sha:ARTIFACT_SHA};
}
