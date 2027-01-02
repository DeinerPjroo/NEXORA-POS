<?php

// Pure snapshot validation; measurement remains in the authenticated Node
// supervisor. No database, HTTP entry point or financial authority is created.
final class B4StorageReadException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $diagnostic, ?Throwable $previous=null)
    {
        parent::__construct($reason,0,$previous);
    }
}

final class B4OwnedStoragePolicy
{
    public const READ_ATTEMPTS=4;
    public const READ_DEADLINE_MS=500;

    private static function diagnostic(string $condition,array $snapshot,array $context,array $ledger=[]): array
    {
        $lease=$ledger['leases'][$context['task_budget_lease']??'']??[];
        $integer=static fn($v)=>is_int($v)?$v:null;
        $id=$context['id']??'';
        return [
            'condition'=>$condition,'context_id'=>is_string($id)&&preg_match('/\A[a-zA-Z0-9_-]{1,80}\z/',$id)?$id:'invalid',
            'checkpoint_revision'=>$integer($snapshot['sequence']??null),'checkpoint_journal_revision'=>$integer($snapshot['task_budget_sequence']??null),
            'journal_revision'=>$integer($ledger['seq']??null),'growth'=>$integer($snapshot['conservative_additional']??null),
            'lease_observed'=>$integer($lease['observed']??null),'lease_maximum'=>$integer($lease['maximum']??null),
            'reservation_available'=>isset($lease['maximum'],$lease['observed'])?$lease['maximum']-$lease['observed']:null,
            'high_water'=>$integer($lease['observed']??null),'read_utc_ms'=>(int)floor(microtime(true)*1000),
        ];
    }

    private static function reject(string $reason,string $condition,array $snapshot,array $context,array $ledger=[],?Throwable $previous=null): never
    {
        throw new B4StorageReadException($reason,self::diagnostic($condition,$snapshot,$context,$ledger),$previous);
    }

    public static function validate(array $snapshot, array $context, int $free): int
    {
        return self::validateState($snapshot,$context,$free,null);
    }

    private static function guard(array $context,?callable $live): void
    {
        if(isset($context['stop_file'])&&file_exists($context['stop_file']))self::reject('STORAGE_CONTEXT_CLOSED','stop_present',[],$context);
        if($live)try{$live();}catch(B4StorageReadException $e){throw $e;}catch(Throwable $e){
            $reason=preg_match('/closed|stopped/i',$e->getMessage())?'STORAGE_CONTEXT_CLOSED':(preg_match('/MAC|key changed|authentication/i',$e->getMessage())?'STORAGE_INTEGRITY':(preg_match('/identity|manifest|redirected|configuration changed/i',$e->getMessage())?'STORAGE_IDENTITY':'STORAGE_COMMUNICATION'));
            self::reject($reason,'context_guard_unavailable',[],$context,[],$e);
        }
    }

    private static function record(string $path,array $context): array
    {
        if(is_link($path))self::reject('STORAGE_IDENTITY','redirected_checkpoint',[],$context);
        $raw=@file_get_contents($path);
        if($raw===false)self::reject('STORAGE_COMMUNICATION','checkpoint_unavailable',[],$context);
        if(strlen($raw)>524288)self::reject('STORAGE_INTEGRITY','checkpoint_bound',[],$context);
        try{$value=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(Throwable $e){self::reject('STORAGE_INTEGRITY','checkpoint_incomplete',[],$context,[],$e);}
        if(!is_array($value))self::reject('STORAGE_INTEGRITY','checkpoint_shape',[],$context);
        return [$value,hash('sha256',$raw)];
    }

    private static function ledger(B4TaskBudget $reader,array $context): array
    {
        set_error_handler(static function(int $severity,string $message){throw new ErrorException($message,0,$severity);});
        try{return $reader->read();}
        catch(Throwable $e){
            $message=$e->getMessage();
            $reason=str_contains($message,'Incomplete budget journal')?'STORAGE_JOURNAL_INCOMPLETE':($e instanceof JsonException||preg_match('/MAC|hash|header changed|key changed|chain|Redirected/i',$message)?'STORAGE_INTEGRITY':'STORAGE_COMMUNICATION');
            self::reject($reason,$reason==='STORAGE_JOURNAL_INCOMPLETE'?'journal_incomplete':($reason==='STORAGE_INTEGRITY'?'journal_authentication_or_identity':'journal_unavailable'),[],$context,[],$e);
        }finally{restore_error_handler();}
    }

    private static function lock(string $path,array $context): ?array
    {
        clearstatcache(true,$path);
        if(!file_exists($path))return null;
        if(is_link($path))self::reject('STORAGE_IDENTITY','redirected_budget_lock',[],$context);
        $stat=@stat($path);$raw=@file_get_contents($path);
        if($stat===false||$raw===false)return ['changing'=>true];
        return ['identity'=>$stat['dev'].':'.$stat['ino'],'token'=>hash('sha256',$raw),'size'=>strlen($raw)];
    }

    // Read both generations twice. Only a matching authenticated checkpoint and
    // journal head reach validateState; no second journal read occurs there.
    public static function readAndValidate(array $context,int $free,?callable $live=null,?callable $observer=null): int
    {
        $started=hrtime(true);$first=null;$path=$context['run_root'].'/storage-latest.json';$snapshot=[];$after=[];
        $observerFailed=false;
        $emit=static function(string $phase,array $data)use($observer,&$observerFailed,$context):void{
            if(!$observer||$observerFailed)return;
            try{$observer($phase,$data);}catch(Throwable $e){$observerFailed=true;self::reject('STORAGE_COMMUNICATION','diagnostic_sink_unavailable',[],$context,[],$e);}
        };
        if(!in_array($context['authorization']??'',['275db048-integral10','83547469-integral10','acceptance-86ca028-integral10','f74bee37-integral10','firefox-native-20261231-no-sql','firefox-native-20270101-no-sql','cadence-native-20270101-no-sql','pairs-native-20270101-no-sql','owned-native-20270102-no-sql'],true)){
            self::guard($context,$live);[$s]=self::record($path,$context);return self::validate($s,$context,$free);
        }
        require_once __DIR__.'/B4TaskBudget.php';
        $reader=new B4TaskBudget($context['task_budget_root'],$context['task_budget_sha256']);
        $lockPath=$context['task_budget_root'].'/write.lock';
        for($attempt=1;$attempt<=self::READ_ATTEMPTS;$attempt++){
            try{
                self::guard($context,$live);
                $lock=self::lock($lockPath,$context);
                if($lock!==null){
                    $emit('writer_lock_seen',self::diagnostic('writer_lock_busy',[],$context));
                    $next=self::lock($lockPath,$context);
                    if(isset($lock['identity'],$next['identity'])&&$lock['identity']===$next['identity']&&$lock['size']>0&&$next['size']>0&&$lock['token']!==$next['token'])self::reject('STORAGE_LOCK_LOST','writer_lock_owner_changed',[],$context);
                    self::reject('STORAGE_LOCK_UNAVAILABLE','writer_lock_busy',[],$context);
                }
                $before=self::ledger($reader,$context);
                $emit('journal_before',self::diagnostic('journal_before',[],$context,$before));
                [$snapshot,$snapshotHash]=self::record($path,$context);
                $emit('checkpoint_before',self::diagnostic('checkpoint_before',$snapshot,$context,$before));
                foreach(['sequence','task_budget_sequence','task_charged','task_committed','task_available']as$field)if(!is_int($snapshot[$field]??null)||$snapshot[$field]<0)self::reject('STORAGE_GENERATION_INVALID','checkpoint_generation_fields',$snapshot,$context,$before);
                if($snapshot['sequence']<1||!is_string($snapshot['task_budget_revision']??null)||!preg_match('/\A[a-f0-9]{64}\z/',$snapshot['task_budget_revision']))self::reject('STORAGE_GENERATION_INVALID','checkpoint_generation_missing',$snapshot,$context,$before);
                try{$reader->verifySnapshot($snapshot);}catch(Throwable $e){self::reject(str_contains($e->getMessage(),'unavailable')?'STORAGE_COMMUNICATION':'STORAGE_INTEGRITY','checkpoint_authentication',$snapshot,$context,$before,$e);}
                [$again,$againHash]=self::record($path,$context);
                $after=self::ledger($reader,$context);
                $emit('journal_after',self::diagnostic('journal_after',$snapshot,$context,$after));
                self::guard($context,$live);
                if(self::lock($lockPath,$context)!==null)self::reject('STORAGE_READ_INCONSISTENT','writer_in_progress',$snapshot,$context,$after);
                if($before['seq']!==$after['seq']||$before['digest']!==$after['digest']||$snapshotHash!==$againHash)self::reject('STORAGE_READ_INCONSISTENT','revision_changed_during_read',$snapshot,$context,$after);
                $lease=$after['leases'][$context['task_budget_lease']]??null;
                if($lease&&$lease['closed'])self::reject('STORAGE_CONTEXT_CLOSED','lease_closed',$snapshot,$context,$after);
                if($snapshot['task_budget_sequence']>$after['seq'])self::reject('STORAGE_GENERATION_INVALID','checkpoint_ahead_of_journal',$snapshot,$context,$after);
                if($snapshot['task_budget_sequence']<$after['seq'])self::reject('STORAGE_READ_INCONSISTENT','journal_ahead_of_checkpoint',$snapshot,$context,$after);
                if($snapshot['task_budget_revision']!==$after['digest'])self::reject('STORAGE_GENERATION_INVALID','generation_digest_mismatch',$snapshot,$context,$after);
                $additional=self::validateState($snapshot,$context,$free,$after);
                if($snapshot['task_charged']!==$after['charged']||$snapshot['task_committed']!==$after['committed']||$snapshot['task_available']!==$after['header']['cap']-$after['committed']||$additional!==$lease['observed'])self::reject('STORAGE_GENERATION_INVALID','generation_accounting_mismatch',$snapshot,$context,$after);
                if((hrtime(true)-$started)/1000000>self::READ_DEADLINE_MS)self::reject('STORAGE_READ_INCONSISTENT','read_deadline',$snapshot,$context,$after);
                $emit('accepted',[...self::diagnostic('coherent',$snapshot,$context,$after),'attempt'=>$attempt,'elapsed_ms'=>(hrtime(true)-$started)/1000000]);
                return $additional;
            }catch(B4StorageReadException $e){
                $first??=$e;$elapsed=(hrtime(true)-$started)/1000000;
                $retry=in_array($e->reason,['STORAGE_READ_INCONSISTENT','STORAGE_LOCK_UNAVAILABLE'],true)&&$attempt<self::READ_ATTEMPTS&&$elapsed+10<self::READ_DEADLINE_MS;
                $emit($retry?'retry':'rejected',[...$e->diagnostic,'reason'=>$e->reason,'attempt'=>$attempt,'elapsed_ms'=>$elapsed,'first_condition'=>$first->diagnostic['condition']]);
                if(!$retry)throw new B4StorageReadException($e->reason,[...$e->diagnostic,'attempts'=>$attempt,'elapsed_ms'=>$elapsed,'first_condition'=>$first->diagnostic['condition']],$first);
                usleep(10000);
            }
        }
        self::reject('STORAGE_READ_INCONSISTENT','read_attempts_exhausted',$snapshot,$context,$after);
    }

    private static function validateState(array $snapshot,array $context,int $free,?array $coherentLedger): int
    {
        if(($snapshot['measurement_complete']??false)!==true)self::reject('STORAGE_INTEGRITY','measurement_incomplete',$snapshot,$context);
        if (($context['storage_policy_version'] ?? 0) !== 2 || ($snapshot['policy_version'] ?? 0) !== 2 || ($snapshot['measurement_complete'] ?? false) !== true || ($snapshot['id'] ?? '') !== ($context['id'] ?? null) || ($snapshot['global_variation_charged'] ?? null) !== false) {
            self::reject('STORAGE_IDENTITY','snapshot_identity',$snapshot,$context);
        }
        $additional = $snapshot['conservative_additional'] ?? null;
        $optimized = ($context['authorization'] ?? '') === 'firefox-native-20270101-no-sql';
        $ownedNative = ($context['authorization'] ?? '') === 'owned-native-20270102-no-sql';
        $pairs = $ownedNative || ($context['authorization'] ?? '') === 'pairs-native-20270101-no-sql';
        $cadence = $pairs || ($context['authorization'] ?? '') === 'cadence-native-20270101-no-sql';
        $native = $cadence || $optimized || ($context['authorization'] ?? '') === 'firefox-native-20261231-no-sql';
        $nativeHistory = $ownedNative ? 5932285952 : ($pairs ? 4420239360 : ($cadence ? 4273438720 : ($optimized ? 4135026688 : 4051140608)));
        $nativeCap = $ownedNative ? 100663296 : ($cadence ? 134217728 : ($optimized ? 125829120 : 83886080));
        $nativeGlobal = $ownedNative ? 6494322688 : ($cadence ? 5368709120 : 4294967296);
        require_once __DIR__.'/B4InfrastructureTime.php';
        $temporal = B4InfrastructureTime::profile($context);
        $current = $temporal || ($context['authorization'] ?? '') === 'f74bee37-integral10';
        $fresh = $current || ($context['authorization'] ?? '') === '83547469-integral10';
        $freshHistory = $temporal ? 5462523904 : ($current ? 4504125440 : 3604447232);
        $freshCap = $current ? 461373440 : 419430400;
        $freshGlobal = $temporal ? 6442450944 : ($current ? 5368709120 : 4026531840);
        $joint = $native || $fresh || ($context['authorization'] ?? '') === '275db048-integral10';
        $copy = ($context['authorization'] ?? '') === '2c8c6a75-integral10';
        $final = ($context['authorization'] ?? '') === 'bd11b12e-integral10';
        $safePoint = $joint || in_array($context['authorization'] ?? '', ['cb9db8bf-integral10', '7b2e09e8-integral10', 'bd11b12e-integral10', '2c8c6a75-integral10'], true);
        $history = $native ? $nativeHistory : ($fresh ? $freshHistory : ($joint ? 3179102208 : ($copy ? 2546208768 : ($final ? 2372235264 : (($context['authorization'] ?? '') === '7b2e09e8-integral10' ? 2347565056 : 2199375872)))));
        if(!is_int($additional)||$additional<0)self::reject('STORAGE_INTEGRITY','growth_not_nonnegative_integer',$snapshot,$context);
        $expectedCumulative = $context['historical_floor'] + $additional;
        if ($joint) {
            require_once __DIR__.'/B4TaskBudget.php';
            if (($snapshot['task_budget_header'] ?? '') !== ($context['task_budget_sha256'] ?? '')) self::reject('STORAGE_IDENTITY','budget_header_identity',$snapshot,$context);
            $ledger = $coherentLedger??(new B4TaskBudget($context['task_budget_root'], $context['task_budget_sha256']))->read();
            $lease = $ledger['leases'][$context['task_budget_lease']] ?? null;
            if($ledger['header']['floor']!==($native?$nativeHistory:($fresh?$freshHistory:3179102208))||$ledger['header']['global']!==($native?$nativeGlobal:($fresh?$freshGlobal:3758096384))||$ledger['header']['cap']!==($temporal?461373440:($native?$nativeCap:($fresh?$freshCap:440401920)))||!$lease||($fresh&&(($context['approval']??'')!==($temporal?'acceptance-86ca028':($current?'f74bee37':'83547469'))||($context['task_budget_lease']??'')!==($temporal?'integration-acceptance-86ca028':($current?'integration-f74bee37':'integration-83547469'))||($context['coordination_version']??0)!==($temporal?12:($current?11:10)))))self::reject('STORAGE_IDENTITY','joint_reservation_identity',$snapshot,$context,$ledger);
            if($native&&(PHP_SAPI!=='cli'||($context['kind']??'')!=='directed'||($context['purpose']??'')!=='native_firefox_inventory_without_sql'||($context['no_sql']??false)!==true||($context['task_budget_lease']??'')!=='native-firefox'||($context['coordination_version']??0)!==($ownedNative?5:($pairs?4:($cadence?3:($optimized?2:1))))))self::reject('STORAGE_IDENTITY','native_no_sql_scope',$snapshot,$context,$ledger);
            if($lease['closed'])self::reject('STORAGE_CONTEXT_CLOSED','lease_closed',$snapshot,$context,$ledger);
            if($additional>$lease['maximum'])self::reject('STORAGE_LIMIT','growth_exceeds_reservation',$snapshot,$context,$ledger);
            if($additional<$lease['observed'])self::reject('STORAGE_READ_INCONSISTENT','checkpoint_growth_lt_lease_observed',$snapshot,$context,$ledger);
            $expectedCumulative = $ledger['header']['floor'] + $ledger['committed'];
        }
        if ($safePoint && (! is_int($snapshot['owned'] ?? null) || $snapshot['owned'] < 0 || $additional < $snapshot['owned'] + 20971520 || ($snapshot['cumulative_conservative'] ?? null) !== $expectedCumulative)) {
            self::reject('STORAGE_INTEGRITY','checkpoint_accounting',$snapshot,$context,$coherentLedger??[]);
        }
        if ($safePoint && (($snapshot['context_sha'] ?? '') !== ($context['sha'] ?? '') || ! is_int($snapshot['inventory_at'] ?? null) || $snapshot['inventory_at'] > (int) floor(microtime(true) * 1000) || (int) floor(microtime(true) * 1000) - $snapshot['inventory_at'] > 10000 || ($snapshot['reserve'] ?? 0) !== 20971520)) {
            self::reject(($snapshot['context_sha']??'')!==($context['sha']??'')?'STORAGE_IDENTITY':'STORAGE_CHECKPOINT_EXPIRED','inventory_identity_or_freshness',$snapshot,$context,$coherentLedger??[]);
        }
        if (! is_int($additional) || $additional < 0 || ($context['historical_floor'] ?? 0) !== ($safePoint ? $history : 2177335296) || ($context['maximum_additional'] ?? 0) !== ($native ? $nativeCap : ($fresh ? $freshCap : ($joint ? 262144000 : ($copy ? 335544320 : ($final ? 272629760 : 209715200))))) || ($context['cumulative_maximum'] ?? 0) !== ($native ? $nativeGlobal : ($fresh ? $freshGlobal : ($joint ? 3758096384 : ($copy ? 3221225472 : 2684354560))))) {
            self::reject('STORAGE_IDENTITY','policy_scope',$snapshot,$context,$coherentLedger??[]);
        }
        if ($free < 8589934592 || $additional > $context['maximum_additional'] || $context['cumulative_maximum'] < $context['historical_floor'] + $additional) {
            self::reject('STORAGE_LIMIT','owned_or_physical_limit',$snapshot,$context,$coherentLedger??[]);
        }

        return $additional;
    }
}
