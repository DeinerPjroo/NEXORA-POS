// Admission/evidence around the existing, explicitly scoped laboratory ACL calls.
// This module never changes ACL, creates directories or follows redirects.
import fs from 'node:fs';
import {resolve,dirname} from 'node:path';
import {execFileSync} from 'node:child_process';
import {createHash} from 'node:crypto';
import {ROOT,INSTALLS,contained} from './contract.mjs';
import {TaskBudget} from '../scripts/lib/b4-task-budget.mjs';
const hash=b=>createHash('sha256').update(b).digest('hex');
const uuid=x=>/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/.test(x);
function acl(path,privateRequired=false){
 const literal=path.replaceAll("'","''");
 const ps=`$ErrorActionPreference='Stop';$a=Get-Acl -LiteralPath '${literal}';$sid=[Security.Principal.WindowsIdentity]::GetCurrent().User.Value;$r=@($a.GetAccessRules($true,$true,[Security.Principal.SecurityIdentifier]));$ok=$r.Count -eq 2;foreach($x in $r){if($x.IdentityReference.Value -notin @($sid,'S-1-5-18') -or $x.AccessControlType -ne 'Allow' -or ($x.FileSystemRights -band [Security.AccessControl.FileSystemRights]::FullControl) -ne [Security.AccessControl.FileSystemRights]::FullControl -or ($x.InheritanceFlags -band [Security.AccessControl.InheritanceFlags]::ContainerInherit) -eq 0 -or ($x.InheritanceFlags -band [Security.AccessControl.InheritanceFlags]::ObjectInherit) -eq 0){$ok=$false}};[pscustomobject]@{sddl=$a.Sddl;private=$ok}|ConvertTo-Json -Compress`;
 const r=JSON.parse(execFileSync('C:/Windows/System32/WindowsPowerShell/v1.0/powershell.exe',['-NoProfile','-EncodedCommand',Buffer.from(ps,'utf16le').toString('base64')],{encoding:'utf8',windowsHide:true,timeout:10000}));
 if(privateRequired&&!r.private)throw Error('New directory private ACL not established');
 return {sddl_sha256:hash(r.sddl),private:r.private};
}
export function validateNewPrivatePath(kind,id,path,contextId){
 if(!uuid(id)||!uuid(contextId)||!['context','local'].includes(kind)||(kind==='context'&&id!==contextId))throw Error('New directory identity rejected');
 const parent=kind==='context'?resolve(ROOT,'.runtime'):INSTALLS;
 const expected=contained(parent,kind==='context'?'b4-attempt10-'+id:id);
 if(resolve(path)!==expected||fs.lstatSync(expected,{throwIfNoEntry:false}))throw Error('New directory must be exact and absent');
 for(let p=parent;;p=dirname(p)){if(fs.lstatSync(p).isSymbolicLink()||resolve(fs.realpathSync(p))!==p)throw Error('Redirected new directory parent');if(p===ROOT)break;if(dirname(p)===p)throw Error('New directory outside workspace');}
 return {kind,id,context_id:contextId,path:expected,parent};
}
export function registerNewPrivateDirectory(kind,id,path,c){
 const temporal=c.approval==='acceptance-86ca028'&&c.task_budget_lease==='integration-acceptance-86ca028';
 if(!temporal&&(c.approval!=='f74bee37'||c.task_budget_lease!=='integration-f74bee37'))throw Error('New directory ACL exception not authorized');
 const ledger=new TaskBudget(c.task_budget_root,c.task_budget_sha256),s=ledger.read();
 if(s.header.floor!==(temporal?5462523904:4504125440)||s.header.cap!==(temporal?461373440:461373440)||s.header.global!==(temporal?6442450944:5368709120)||s.leases[c.task_budget_lease]?.closed!==false)throw Error('New directory budget binding rejected');
 const plan=validateNewPrivatePath(kind,id,path,c.id);plan.parent_acl=acl(plan.parent);
 plan.registration=resolve(c.task_budget_root,'acl-registration-'+hash(plan.path)+'.json');
 fs.writeFileSync(plan.registration,JSON.stringify({...plan,approval:c.approval,stage:'before_creation'}),{flag:'wx'});
 return plan;
}
export function markNewDirectoryCreated(plan){
 const s=fs.lstatSync(plan.path,{bigint:true});
 if(!s.isDirectory()||s.isSymbolicLink()||resolve(fs.realpathSync(plan.path))!==plan.path||fs.readdirSync(plan.path).length)throw Error('New ACL target replaced or not empty');
 plan.identity=String(s.dev)+':'+String(s.ino);
}
export function verifyNewPrivateDirectory(plan){
 const s=fs.lstatSync(plan.path,{bigint:true});
 if(s.isSymbolicLink()||String(s.dev)+':'+String(s.ino)!==plan.identity||fs.readdirSync(plan.path).length)throw Error('New ACL target identity changed');
 const verified=acl(plan.path,true),parent=acl(plan.parent);
 if(parent.sddl_sha256!==plan.parent_acl.sddl_sha256)throw Error('Parent ACL changed');
 fs.writeFileSync(plan.registration+'.verified.json',JSON.stringify({context_id:plan.context_id,path:plan.path,identity:plan.identity,private_ACL:true,parent_ACL_unchanged:true,ACL:verified}),{flag:'wx'});
}
