<?php
// CLI-only pure budget/continuity reader. No Laravel, PDO or business authority.
require __DIR__.'/lib/B4OwnedStoragePolicy.php';
require __DIR__.'/lib/B4ContinuityLease.php';
try {
    if (PHP_SAPI !== 'cli') throw new RuntimeException('CLI only');
    $input=json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);
    $bytes=file_get_contents($input['context_file']);
    if (!hash_equals($input['context_sha'],hash('sha256',$bytes))) throw new RuntimeException('Native context changed');
    $c=json_decode($bytes,true,32,JSON_THROW_ON_ERROR);
    if (!in_array($c['authorization']??'',['firefox-native-20261231-no-sql','firefox-native-20270101-no-sql','cadence-native-20270101-no-sql','pairs-native-20270101-no-sql','owned-native-20270102-no-sql'],true)||($c['kind']??'')!=='directed'||($c['no_sql']??false)!==true||!preg_match('/\A[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}\z/',$c['id']??'')) throw new RuntimeException('Native scope rejected');
    $c['sha']=$input['context_sha'];$accepted=null;
    $guard=static function()use($input,$c){
        if(!hash_equals($input['context_sha'],hash_file('sha256',$input['context_file'])))throw new RuntimeException('Native context changed');
        B4ContinuityLease::assertRunning($c);
    };
    $guard();
    $additional=B4OwnedStoragePolicy::readAndValidate($c,(int)disk_free_space(getcwd()),$guard,static function($phase,$record)use(&$accepted){if($phase==='accepted')$accepted=$record;});
    echo json_encode(['passed'=>true,'additional'=>$additional,'checkpoint_revision'=>$accepted['checkpoint_revision']??null,'journal_revision'=>$accepted['journal_revision']??null,'attempts'=>$accepted['attempt']??null,'elapsed_ms'=>$accepted['elapsed_ms']??null],JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    echo json_encode(['passed'=>false,'class'=>get_class($e),'reason'=>$e instanceof B4StorageReadException?$e->reason:'NATIVE_READER_REJECTED','condition'=>$e instanceof B4StorageReadException?($e->diagnostic['condition']??null):null],JSON_THROW_ON_ERROR);
    exit(1);
}
