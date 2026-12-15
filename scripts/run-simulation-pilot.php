<?php
use Symfony\Component\Process\Process;
require __DIR__.'/../backend/vendor/autoload.php';
$pointer=json_decode(file_get_contents(__DIR__.'/../.runtime/'.(in_array('--source',$argv,true)?'simulation-pilot-source.private.json':'simulation-current.private.json')),true,512,JSON_THROW_ON_ERROR);$path=$pointer['manifest'];$m=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);$folder=dirname($path);$access=json_decode(file_get_contents($folder.'/access.private.json'),true,512,JSON_THROW_ON_ERROR);
$keys=json_decode(file_get_contents($m['restore_directory'].'/keys.json'),true,512,JSON_THROW_ON_ERROR);
$args=[PHP_BINARY,'artisan','nexora:simulation-run','--tenant=1','--branch=1','--from=2026-11-15','--to=2026-12-14','--seed=louis-month-v1','--batch=louis-20261115-20261214','--daily-orders=90','--actor=1','--execute','--confirm-batch=louis-20261115-20261214','--pilot-days=5'];
$process=new Process($args,__DIR__.'/../backend',['APP_ENV'=>'testing','APP_KEY'=>$keys['key'],'APP_PREVIOUS_KEYS'=>implode(',',$keys['previous_keys']??[]),'DB_CONNECTION'=>$access['driver'],'DB_HOST'=>'127.0.0.1','DB_PORT'=>'3320','DB_DATABASE'=>$m['pilot_database'],'DB_USERNAME'=>$access['username'],'DB_PASSWORD'=>$access['password'],'DB_URL'=>'','NEXORA_ISOLATED_DATABASE'=>$m['pilot_database'],'SESSION_DRIVER'=>'array','CACHE_STORE'=>'array','BROADCAST_CONNECTION'=>'null','MAIL_MAILER'=>'array','BCRYPT_ROUNDS'=>'4','NEXORA_SIMULATION_EVIDENCE_ROOT'=>$m['restore_directory'].'/payment-evidence']);
if(in_array('--migrate-only',$argv,true)){
 $environment=$process->getEnv();$migration=new Process([PHP_BINARY,'artisan','migrate','--path=database/migrations/2026_12_15_000106_index_simulation_audit_receipts.php','--force'],__DIR__.'/../backend',$environment);$migration->setTimeout(120);$code=$migration->run(fn($type,$chunk)=>print($chunk));exit($code);
}
$process->setTimeout(1800);$log=fopen($folder.'/pilot.log','ab');$output='';$exit=$process->run(function($type,$chunk)use($log,&$output){fwrite($log,$chunk);$output.=$chunk;echo $chunk;});fclose($log);
if($exit!==0)exit($exit);
$start=strpos($output,'{'.PHP_EOL.'    "ok"');if($start===false)$start=strpos($output,"{\n    \"ok\"");if($start===false)throw new LogicException('Falta informe de integridad.');$result=json_decode(substr($output,$start),true,512,JSON_THROW_ON_ERROR);$m['pilot']=$result;$m['verified_at_unix']=time();file_put_contents($path,json_encode($m,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo 'Pilot manifest updated.'.PHP_EOL;
