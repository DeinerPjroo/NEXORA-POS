<?php

// File-only test driver. Its deliberately invalid runtime ID cannot authorize
// a B4 operation; no Laravel bootstrap, database, service or financial scope.
if (PHP_SAPI!=='cli') exit(2);
require __DIR__.'/lib/B4OwnedStoragePolicy.php';
set_error_handler(static function(int $severity,string $message){if(!(error_reporting()&$severity))return false;throw new ErrorException($message,0,$severity);});
$pointer=json_decode(file_get_contents(__DIR__.'/../.runtime/b4-final-20261226/aa8-budget.private.json'),true,32,JSON_THROW_ON_ERROR);
$inputPath=realpath($argv[1]??'');
$normalize=static fn(string $p)=>strtolower(str_replace('\\','/',$p));
if(!$inputPath||!str_starts_with($normalize($inputPath),$normalize($pointer['root']).'/'))throw new RuntimeException('Test input outside diagnostic task');
$input=json_decode(file_get_contents($inputPath),true,32,JSON_THROW_ON_ERROR);$c=$input['context'];
if(!str_starts_with($c['id']??'','unit-')||!str_starts_with($normalize($c['run_root']),$normalize($pointer['root']).'/'))throw new RuntimeException('Test context outside diagnostic task');
$events=[];$paused=false;
$observer=static function(string $phase,array $data)use(&$events,&$paused,$input,$c):void{
    $events[]=['phase'=>$phase,...$data];
    if(count($events)>64)throw new RuntimeException('Diagnostic event bound');
    if(!$paused&&($input['pause_phase']??'')===$phase){
        $paused=true;file_put_contents($c['run_root'].'/reader-barrier','ready');
        $until=hrtime(true)+400000000;
        while(!is_file($c['run_root'].'/writer-finished')){if(hrtime(true)>$until)throw new RuntimeException('Controlled writer unavailable');usleep(1000);clearstatcache(true,$c['run_root'].'/writer-finished');}
    }
};
$guard=static function()use($input):void{if(($input['guard_mode']??'')==='communication')throw new RuntimeException('Unit supervisor communication unavailable');};
$start=hrtime(true);
try{
    $amount=B4OwnedStoragePolicy::readAndValidate($c,$input['free']??(int)disk_free_space(getcwd()),$guard,$observer);
    $result=['accepted'=>true,'additional'=>$amount,'elapsed_ms'=>(hrtime(true)-$start)/1000000,'events'=>$events];
}catch(B4StorageReadException $e){
    $result=['accepted'=>false,'reason'=>$e->reason,'diagnostic'=>$e->diagnostic,'elapsed_ms'=>(hrtime(true)-$start)/1000000,'events'=>$events];
}
echo json_encode($result,JSON_THROW_ON_ERROR);
