import {requirePowerOnline} from './lib/b4-power-preflight.mjs';
import fs from 'node:fs';import{resolve}from 'node:path';import{randomUUID,createHash}from 'node:crypto';import{TaskBudget}from './lib/b4-task-budget.mjs';
if(fs.existsSync(resolve('.runtime/b4-final-20261226/f4-infrastructure-blocked.json')))throw Error('Infrastructure validation blocked; inspect retained evidence and simplified proposal');
requirePowerOnline();
const base=resolve('.runtime/b4-final-20261226'),pointer=resolve(base,'f4-budget.private.json'),old=JSON.parse(fs.readFileSync(resolve(base,'e2a-budget-context.private.json'))),prior=new TaskBudget(old.root,old.header_sha256).read();
if(prior.header.floor+prior.committed!==3179102208||prior.charged!==prior.committed)throw Error('Prior reconciliation mismatch');
const stat=fs.statfsSync('.');if(stat.bavail*stat.bsize<9*1024**3)throw Error('Initial physical floor');
let p;if(fs.existsSync(pointer))p=JSON.parse(fs.readFileSync(pointer));else{const root=resolve('.runtime/b4-task-f4-'+randomUUID()),l=TaskBudget.create(root,{task_id:randomUUID(),authorization:'f4ea93d6',floor:3179102208,pending:0,cap:367001600,global:3758096384,previous_header:old.header_sha256,previous_journal_sha256:createHash('sha256').update(fs.readFileSync(resolve(old.root,'journal.jsonl'))).digest('hex')});p={root,header_sha256:l.expected};fs.writeFileSync(pointer,JSON.stringify(p),{flag:'wx'});}
const l=new TaskBudget(p.root,p.header_sha256);for(const [id,mib]of [['native-validation',48],['integration',280],['checks',4],['publication',4]])l.reserve(id,mib*1024**2);
const s=l.read();console.log(JSON.stringify({passed:true,floor:s.header.floor,committed:s.committed,cap:s.header.cap,global:s.header.global,global_total:s.header.floor+s.committed,task_remaining:s.header.cap-s.committed,root:p.root,sql_connections:0}));
