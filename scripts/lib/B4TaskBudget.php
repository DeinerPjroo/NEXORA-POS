<?php

// CLI-only reader/writer of the same locked append-only Node journal.
final class B4TaskBudget
{
    public function __construct(private string $root, private string $expected) {
        if (PHP_SAPI !== 'cli') throw new RuntimeException('CLI budget only');
    }
    public function read(): array {
        foreach ([$this->root, $this->root.'/header.json', $this->root.'/key.private', $this->root.'/journal.jsonl'] as $p) if (is_link($p)) throw new RuntimeException('Redirected budget');
        $raw=file_get_contents($this->root.'/header.json');
        if (!hash_equals($this->expected,hash('sha256',$raw))) throw new RuntimeException('Budget header changed');
        $h=json_decode($raw,true,32,JSON_THROW_ON_ERROR);$key=file_get_contents($this->root.'/key.private');
        if (!hash_equals($h['key_sha256'],hash('sha256',$key))) throw new RuntimeException('Budget key changed');
        $raw=file_get_contents($this->root.'/journal.jsonl');
        if (strlen($raw)>4194304||($raw!==''&&!str_ends_with($raw,"\n"))) throw new RuntimeException('Incomplete budget journal');
        $s=['header'=>$h,'charged'=>$h['pending'],'committed'=>$h['pending'],'seq'=>0,'digest'=>$this->expected,'leases'=>[]];
        foreach (array_filter(explode("\n",trim($raw))) as $line) {
            $w=json_decode($line,true,32,JSON_THROW_ON_ERROR);$payload=base64_decode($w['payload'],true);
            if ($payload===false||!hash_equals(hash_hmac('sha256',$payload,$key),$w['mac'])) throw new RuntimeException('Budget MAC rejected');
            $e=json_decode($payload,true,32,JSON_THROW_ON_ERROR);
            if ($e['seq']!==$s['seq']+1||$e['prev']!==$s['digest']) throw new RuntimeException('Budget chain rejected');
            self::apply($s,$e);$s['seq']=$e['seq'];$s['digest']=hash('sha256',$line);
        }
        return $s;
    }
    public function verifySnapshot(array $snapshot): void {
        if(!is_file($this->root.'/header.json')||!is_file($this->root.'/key.private'))throw new RuntimeException('Budget authentication files unavailable');
        $header=file_get_contents($this->root.'/header.json');
        if (!hash_equals($this->expected,hash('sha256',$header))) throw new RuntimeException('Budget header changed');
        $h=json_decode($header,true,32,JSON_THROW_ON_ERROR);$key=file_get_contents($this->root.'/key.private');
        if (!hash_equals($h['key_sha256'],hash('sha256',$key))) throw new RuntimeException('Budget key changed');
        $frame=$snapshot['task_budget_frame']??null;
        if (!is_array($frame)||!is_string($frame['payload']??null)||!is_string($frame['mac']??null)) throw new RuntimeException('Checkpoint MAC missing');
        $raw=base64_decode($frame['payload'],true);
        if ($raw===false||strlen($raw)>262144||!hash_equals(hash_hmac('sha256',$raw,$key),$frame['mac'])) throw new RuntimeException('Checkpoint MAC rejected');
        $signed=json_decode($raw,true,32,JSON_THROW_ON_ERROR);unset($snapshot['task_budget_frame']);
        if ($signed!==$snapshot) throw new RuntimeException('Checkpoint payload changed');
    }

    private static function apply(array &$s,array $e): void {
        if (!preg_match('/\A[a-zA-Z0-9_-]{1,100}\z/',$e['id']??'')) throw new RuntimeException('Budget operation id invalid');
        $id=$e['id'];$l=$s['leases'][$id]??null;$n=$e['amount'];
        if (!is_int($n)||$n<0) throw new RuntimeException('Budget integer invalid');
        if ($e['action']==='amend_cap') {
            if ($id!=='authorization-275db048'||$s['header']['floor']!==3179102208||$s['header']['global']!==3758096384||$s['header']['cap']!==367001600||$n!==440401920||($e['proof']??null)!=='22a98a4be4b7f403d40ec63c28f746870348d4874576091356fb562f19c6f7fd') throw new RuntimeException('Budget amendment not authorized');
            $s['header']['cap']=$n;$s['cap_authorization']=['id'=>$id,'proof'=>$e['proof']];return;
        }
        if ($e['action']==='reserve') {
            if ($l||$n===0||$s['committed']+$n>$s['header']['cap']||$s['header']['floor']+$s['committed']+$n>$s['header']['global']) throw new RuntimeException('Joint budget insufficient');
            $s['leases'][$id]=['maximum'=>$n,'observed'=>0,'closed'=>false];$s['committed']+=$n;
        } else {
            if (!$l||$l['closed']||$n<$l['observed']||$n>$l['maximum']) throw new RuntimeException('Budget observation rejected');
            $s['charged']+=$n-$l['observed'];$l['observed']=$n;
            if ($e['action']==='settle') {if (!preg_match('/\A[a-f0-9]{64}\z/',$e['proof']??'')) throw new RuntimeException('Budget proof required');$s['committed']-=$l['maximum']-$n;$l['closed']=true;$l['proof']=$e['proof'];$l['closed_action']='settle';}
            elseif ($e['action']==='retain') {$s['charged']+=$l['maximum']-$l['observed'];$l['observed']=$l['maximum'];$l['closed']=true;$l['closed_action']='retain';}
            elseif ($e['action']!=='observe') throw new RuntimeException('Invalid event');
            $s['leases'][$id]=$l;
        }
        if ($s['charged']>$s['committed']||$s['committed']>$s['header']['cap']||$s['header']['floor']+$s['committed']>$s['header']['global']) throw new RuntimeException('Budget invariant');
    }
    public function transaction(string $action,string $id,int $amount,?string $proof=null): array {
        $path=$this->root.'/write.lock';$token=bin2hex(random_bytes(16));$lock=@fopen($path,'x');
        if (!$lock) throw new RuntimeException('Budget lock unavailable');
        fwrite($lock,$token);fflush($lock);fsync($lock);
        try {
            $s=$this->read();$l=$s['leases'][$id]??null;
            if ($action==='amend_cap'&&($s['cap_authorization']['id']??null)===$id) {if ($s['header']['cap']!==$amount||$s['cap_authorization']['proof']!==$proof) throw new RuntimeException('Amendment replay mismatch');return $s;}
            if ($action==='reserve'&&$l) {if ($l['maximum']!==$amount) throw new RuntimeException('Reservation replay mismatch');return $s;}
            if ($action==='observe'&&$l&&$amount===$l['observed']) return $s;
            if ($action==='settle'&&$l&&$l['closed']&&($l['closed_action']??'')==='settle'&&$l['observed']===$amount&&$l['proof']===$proof) return $s;
            if ($action==='retain'&&$l&&$l['closed']&&($l['closed_action']??'')==='retain'&&$l['observed']===$l['maximum']) return $s;
            $e=['seq'=>$s['seq']+1,'prev'=>$s['digest'],'action'=>$action,'id'=>$id,'amount'=>$amount,'proof'=>$proof];self::apply($s,$e);
            $payload=json_encode($e,JSON_THROW_ON_ERROR);$key=file_get_contents($this->root.'/key.private');$line=json_encode(['payload'=>base64_encode($payload),'mac'=>hash_hmac('sha256',$payload,$key)],JSON_THROW_ON_ERROR)."\n";
            $out=fopen($this->root.'/journal.jsonl','a');try{if(fwrite($out,$line)!==strlen($line))throw new RuntimeException('Short journal write');fflush($out);fsync($out);}finally{fclose($out);}
            return $this->read();
        } finally {fclose($lock);if(file_get_contents($path)!==$token)throw new RuntimeException('Budget lock identity changed');unlink($path);}
    }
}
