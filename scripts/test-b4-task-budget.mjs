import fs from 'node:fs';import{resolve}from 'node:path';import{createHash}from 'node:crypto';import{spawn,execFileSync}from 'node:child_process';import assert from 'node:assert/strict';import{TaskBudget}from './lib/b4-task-budget.mjs';
const base=resolve('.runtime/b4-final-20261226'),final=process.argv[2]==='--acl-final',p=JSON.parse(fs.readFileSync(resolve(base,final?'f4-budget.private.json':'e2a-budget-context.private.json'))),task=new TaskBudget(p.root,p.header_sha256),checkLease=final?'checks-acl-final':'directed-checks';
task.admit(checkLease,0,4*1024**2);const dir=resolve(p.root,final?'small-tests-275db048':'small-tests');fs.mkdirSync(dir);const l=TaskBudget.create(resolve(dir,'ledger'),{task_id:'unit',floor:100,pending:10,cap:100,global:200});
const php=String.raw`require getcwd().'/scripts/lib/B4TaskBudget.php';try{$l=new B4TaskBudget($argv[1],$argv[2]);$s=$argv[3]==='read'?$l->read():$l->transaction($argv[3],$argv[4],(int)$argv[5],$argv[6]??null);echo json_encode(['charged'=>$s['charged'],'committed'=>$s['committed'],'seq'=>$s['seq']]);}catch(Throwable $e){fwrite(STDERR,'rejected');exit(2);}`;
const call=(action,id='',amount=0,proof='')=>JSON.parse(execFileSync('C:/xampp/php/php.exe',['-r',php,l.root,l.expected,action,id,String(amount),proof],{encoding:'utf8',windowsHide:true}));
const results=[];const check=(name,fn)=>{fn();results.push({name,passed:true});};
check('Node_PHP_same_initial',()=>assert.equal(call('read').charged,10));
check('reservation_replay_once',()=>{l.reserve('a',40);l.reserve('a',40);assert.equal(call('reserve','a',40).committed,50);});
check('observation_high_water',()=>{l.observe('a',20);call('observe','a',20);assert.equal(l.read().charged,30);assert.throws(()=>l.observe('a',19));});
check('joint_insufficient_rejected',()=>assert.throws(()=>l.reserve('overspend',51)));
check('verified_settle_and_proof_replay',()=>{call('settle','a',20,'a'.repeat(64));assert.equal(l.read().committed,30);l.settle('a',20,'a'.repeat(64));assert.throws(()=>l.settle('a',20,'b'.repeat(64)));});
check('failed_reservation_retained',()=>{l.reserve('failed',10);l.retain('failed');assert.equal(call('read').charged,40);assert.throws(()=>l.observe('failed',0));});
// Two PHP processes race for a finite shared budget; at most one wins.
const race=async id=>{const c=spawn('C:/xampp/php/php.exe',['-r',php,l.root,l.expected,'reserve',id,'50',''],{windowsHide:true,stdio:'ignore'});return await new Promise((yes,no)=>{c.once('error',no);c.once('close',yes);});};
const codes=await Promise.all([race('race1'),race('race2')]);assert.equal(codes.filter(x=>x===0).length,1);assert.equal(l.read().committed,90);results.push({name:'cross_process_concurrency_no_overbooking',passed:true,codes});
check('foreign_lock_fail_closed',()=>{fs.writeFileSync(resolve(l.root,'write.lock'),'controlled-owner');assert.throws(()=>l.reserve('locked',1));fs.renameSync(resolve(l.root,'write.lock'),resolve(l.root,'preserved-lock-evidence'));});
const journal=resolve(l.root,'journal.jsonl'),raw=fs.readFileSync(journal);fs.writeFileSync(resolve(dir,'journal-before-corruption'),raw);fs.appendFileSync(journal,'incomplete');check('partial_journal_rejected',()=>assert.throws(()=>l.read()));
const report={passed:true,cases:results.length,results,sql_connections:0,root:dir,source_sha256:Object.fromEntries(['scripts/lib/b4-task-budget.mjs','scripts/lib/B4TaskBudget.php'].map(f=>[f,createHash('sha256').update(fs.readFileSync(f)).digest('hex')]))};fs.writeFileSync(resolve(dir,'result.json'),JSON.stringify(report,null,2));
task.retain(checkLease);console.log(JSON.stringify(report));
