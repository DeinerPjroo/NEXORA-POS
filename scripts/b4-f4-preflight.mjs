import {requirePowerOnline} from './lib/b4-power-preflight.mjs';
import fs from 'node:fs';import{resolve}from 'node:path';import{randomUUID,createHash}from 'node:crypto';import{TaskBudget}from './lib/b4-task-budget.mjs';
import{artifactPreflight}from '../local-server/code-artifact.mjs';
const final=process.argv.length===3&&process.argv[2]==='--acl-final';
if(!final&&fs.existsSync(resolve('.runtime/b4-final-20261226/f4-infrastructure-blocked.json')))throw Error('Infrastructure validation blocked; inspect retained evidence and simplified proposal');
requirePowerOnline();
const base=resolve('.runtime/b4-final-20261226'),pointer=resolve(base,'f4-budget.private.json'),old=JSON.parse(fs.readFileSync(resolve(base,'e2a-budget-context.private.json'))),prior=new TaskBudget(old.root,old.header_sha256).read();
if(prior.header.floor+prior.committed!==3179102208||prior.charged!==prior.committed)throw Error('Prior reconciliation mismatch');
const stat=fs.statfsSync('.');if(stat.bavail*stat.bsize<9*1024**3)throw Error('Initial physical floor');
let p;if(fs.existsSync(pointer))p=JSON.parse(fs.readFileSync(pointer));else{if(final)throw Error('Existing joint ledger required');const root=resolve('.runtime/b4-task-f4-'+randomUUID()),l=TaskBudget.create(root,{task_id:randomUUID(),authorization:'f4ea93d6',floor:3179102208,pending:0,cap:367001600,global:3758096384,previous_header:old.header_sha256,previous_journal_sha256:createHash('sha256').update(fs.readFileSync(resolve(old.root,'journal.jsonl'))).digest('hex')});p={root,header_sha256:l.expected};fs.writeFileSync(pointer,JSON.stringify(p),{flag:'wx'});}
const l=new TaskBudget(p.root,p.header_sha256);
if(final){
 const receipt=resolve(base,'acl-final-preflight.json');if(fs.existsSync(receipt)||fs.existsSync(resolve(base,'acl-final-native-consumed.json'))||fs.existsSync(resolve(base,'attempt10-execution.private.json')))throw Error('Authorized admission already used');
 const check=artifactPreflight(),s=l.read();if(s.charged!==105906176||s.committed!==s.charged||stat.bavail*stat.bsize-320864256<8*1024**3)throw Error('Current allowance or physical forecast rejected');
 l.transaction('amend_cap','authorization-275db048',440401920,'22a98a4be4b7f403d40ec63c28f746870348d4874576091356fb562f19c6f7fd');
 for(const [id,mib]of [['native-validation-final',48],['integration-final',250],['checks-acl-final',4],['publication-acl-final',4]])l.reserve(id,mib*1024**2);
 fs.writeFileSync(receipt,JSON.stringify({authorization:'275db048',...check,original_floor:s.header.floor,prior_charged:s.charged,total_forecast:320864256,validation:50331648,preparation_integral:262144000,physical_free:stat.bavail*stat.bsize,sql_connections:0}),{flag:'wx'});
}else for(const [id,mib]of [['native-validation',48],['integration',280],['checks',4],['publication',4]])l.reserve(id,mib*1024**2);
const s=l.read();console.log(JSON.stringify({passed:true,floor:s.header.floor,committed:s.committed,cap:s.header.cap,global:s.header.global,global_total:s.header.floor+s.committed,task_remaining:s.header.cap-s.committed,root:p.root,sql_connections:0}));
