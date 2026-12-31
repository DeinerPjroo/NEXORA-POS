import fs from 'node:fs';import{resolve}from 'node:path';import{randomUUID,createHash}from 'node:crypto';
import{TaskBudget}from './lib/b4-task-budget.mjs';
const base=resolve('.runtime/b4-final-20261226'),pointer=resolve(base,'e2a-budget-context.private.json');
const priorFile=resolve(base,'no-sql-5f5122d5-budget-blocked.json'),prior=JSON.parse(fs.readFileSync(priorFile));
if(prior.historical_floor!==2788433920||prior.conservative_additional!==159981568||prior.planning_upper.total_task_bytes!==405053440||prior.planning_upper.future_bytes+prior.conservative_additional!==405053440)throw Error('Reconciliation/forecast mismatch');
const stat=fs.statfsSync('.');if(stat.bavail*stat.bsize<9*1024**3)throw Error('Initial9GiB required');
let saved;if(fs.existsSync(pointer))saved=JSON.parse(fs.readFileSync(pointer));else{
 const root=resolve('.runtime/b4-task-e2a-'+randomUUID());const ledger=TaskBudget.create(root,{task_id:randomUUID(),authorization:'e2a1f721',floor:2788433920,pending:159981568,cap:419430400,global:3221225472,reconciliation_sha256:createHash('sha256').update(fs.readFileSync(priorFile)).digest('hex')});
 saved={root,header_sha256:ledger.expected};fs.writeFileSync(pointer,JSON.stringify(saved),{flag:'wx'});
}
const ledger=new TaskBudget(saved.root,saved.header_sha256);
ledger.reserve('directed-checks',4*1024**2);ledger.reserve('publication',4*1024**2);ledger.reserve('complete-package',208*1024**2);
const s=ledger.read();console.log(JSON.stringify({passed:true,root:saved.root,header_sha256:saved.header_sha256,pending:s.header.pending,committed:s.committed,cap:s.header.cap,global_total:s.header.floor+s.committed,remaining_unreserved:s.header.cap-s.committed,forecast405_includes_pending:true,free:stat.bavail*stat.bsize,sql_connections:0}));
