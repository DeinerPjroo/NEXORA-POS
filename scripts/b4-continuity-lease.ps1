param([Parameter(Mandatory=$true)][string]$Configuration,[Parameter(Mandatory=$true)][string]$ConfigurationSha)
$ErrorActionPreference='Stop'
$cfg=$null; $key=$null; $power=[IntPtr]::Zero; $state='failed'; $reason='SUPERVISOR_COMMUNICATION'; $seq=0; $stage='configuration'
function Sha([byte[]]$bytes) { $h=[Security.Cryptography.SHA256]::Create();try{return ([BitConverter]::ToString($h.ComputeHash($bytes))).Replace('-','').ToLowerInvariant()}finally{$h.Dispose()} }
function Mac([byte[]]$bytes) { $h=[Security.Cryptography.HMACSHA256]::new([Text.Encoding]::UTF8.GetBytes($key));try{return ([BitConverter]::ToString($h.ComputeHash($bytes))).Replace('-','').ToLowerInvariant()}finally{$h.Dispose()} }
function Read-Frame([string]$file) {
  $stream=[IO.FileStream]::new($file,[IO.FileMode]::Open,[IO.FileAccess]::Read,([IO.FileShare]::ReadWrite -bor [IO.FileShare]::Delete))
  if($stream.Length -gt 4194304){$stream.Dispose();throw 'SUPERVISOR_COMMUNICATION'}
  $stream.Position=[Math]::Max(0,$stream.Length-16384)
  try{$reader=[IO.StreamReader]::new($stream);try{$text=$reader.ReadToEnd();$end=$text.LastIndexOf("`n");if($end -lt 0){throw 'SUPERVISOR_COMMUNICATION'};$line=$text.Substring(0,$end).TrimEnd("`r");$start=$line.LastIndexOf("`n");$wire=$line.Substring($start+1) | ConvertFrom-Json}finally{$reader.Dispose()}}finally{$stream.Dispose()}
  $bytes=[Convert]::FromBase64String($wire.payload)
  if($wire.mac -cne (Mac $bytes)){throw 'SUPERVISOR_COMMUNICATION'}
  return ([Text.Encoding]::UTF8.GetString($bytes) | ConvertFrom-Json)
}
function Write-Frame([string]$file,$value) {
  $bytes=[Text.Encoding]::UTF8.GetBytes(($value | ConvertTo-Json -Compress -Depth 8))
  $wire=@{payload=[Convert]::ToBase64String($bytes);mac=(Mac $bytes)} | ConvertTo-Json -Compress
  [IO.File]::AppendAllText($file,$wire+[Environment]::NewLine,[Text.UTF8Encoding]::new($false))
}
try {
  [IO.File]::AppendAllText($Configuration+'.progress.jsonl',(@{stage=$stage;pid=$PID;at=[DateTime]::UtcNow.ToString('o')}|ConvertTo-Json -Compress)+[Environment]::NewLine)
  $raw=[IO.File]::ReadAllBytes($Configuration)
  if((Sha $raw) -cne $ConfigurationSha){throw 'SUPERVISOR_COMMUNICATION'}
  $cfg=[Text.Encoding]::UTF8.GetString($raw) | ConvertFrom-Json
  $ctxRaw=[IO.File]::ReadAllBytes($cfg.context_file)
  if((Sha $ctxRaw) -cne $cfg.context_sha){throw 'SUPERVISOR_COMMUNICATION'}
  $ctx=[Text.Encoding]::UTF8.GetString($ctxRaw) | ConvertFrom-Json
  $leaseMaximum=if($cfg.phase -eq 'integral'){1500000}else{900000}
  $timingProfile=$ctx.authorization -ceq 'acceptance-d203cdd-integral10'
  if($timingProfile){
    $policyFile=Join-Path $PSScriptRoot 'lib/b4-infrastructure-time.json'
    $policyRaw=[IO.File]::ReadAllBytes($policyFile);$policy=[Text.Encoding]::UTF8.GetString($policyRaw)|ConvertFrom-Json
    foreach($item in $policy.profile.PSObject.Properties){if([string]$ctx.($item.Name) -cne [string]$item.Value){throw 'SUPERVISOR_CONTEXT_CLOSED'}}
    if($ctx.infrastructure_time_sha256 -cne (Sha $policyRaw) -or $cfg.time_policy_sha256 -cne $ctx.infrastructure_time_sha256 -or [string]$cfg.started_mono_ns -notmatch '^[0-9]{1,20}$'){throw 'SUPERVISOR_CONTEXT_CLOSED'}
    $leaseMaximum=if($cfg.phase -eq 'integral'){$policy.integral_ms}elseif($cfg.phase -eq 'prepare'){$policy.prepare_ms}else{throw 'SUPERVISOR_CONTEXT_CLOSED'}
  }
  if($ctx.id -cne $cfg.id -or $cfg.lease_ms -ne $leaseMaximum -or $cfg.heartbeat_ms -ne 5000 -or [IO.File]::Exists($ctx.stop_file)){throw 'SUPERVISOR_CONTEXT_CLOSED'}
  $key=[IO.File]::ReadAllText((Join-Path $ctx.run_root 'continuity-key.private'))
  if((Sha ([Text.Encoding]::UTF8.GetBytes($key))) -cne $ctx.continuity_key_sha256){throw 'SUPERVISOR_COMMUNICATION'}
  $stage='native_compile'
  [IO.File]::AppendAllText($Configuration+'.progress.jsonl',(@{stage=$stage;pid=$PID;at=[DateTime]::UtcNow.ToString('o')}|ConvertTo-Json -Compress)+[Environment]::NewLine)
  Add-Type -TypeDefinition @'
using System; using System.Diagnostics; using System.Runtime.InteropServices;
public static class NexoraLabPower {
 [StructLayout(LayoutKind.Explicit,Size=32)] public struct Reason { [FieldOffset(0)]public uint Version;[FieldOffset(4)]public uint Flags;[FieldOffset(8)]public IntPtr Text; }
 [StructLayout(LayoutKind.Sequential)] public struct PowerStatus {public byte AC;public byte Flag;public byte Percent;public byte Reserved;public uint Life;public uint Full;}
 [DllImport("kernel32.dll",SetLastError=true)]static extern IntPtr PowerCreateRequest(ref Reason r);
 [DllImport("kernel32.dll",SetLastError=true)]static extern bool PowerSetRequest(IntPtr h,int type);
 [DllImport("kernel32.dll",SetLastError=true)]static extern bool PowerClearRequest(IntPtr h,int type);
 [DllImport("kernel32.dll")]static extern bool CloseHandle(IntPtr h);
 [DllImport("kernel32.dll")]static extern bool GetSystemPowerStatus(out PowerStatus s);
 public static long NowNs(){return (long)(Stopwatch.GetTimestamp()*(1000000000.0/Stopwatch.Frequency));}
 public static bool OnAC(){PowerStatus s;if(!GetSystemPowerStatus(out s))throw new Exception("POWER_STATUS");return s.AC==1;}
 public static IntPtr Begin(){var text=Marshal.StringToHGlobalUni("Nexora 6-B4 laboratorio temporal");try{var r=new Reason{Version=0,Flags=1,Text=text};var h=PowerCreateRequest(ref r);if(h==new IntPtr(-1))throw new Exception("POWER_CREATE");if(!PowerSetRequest(h,1)||!PowerSetRequest(h,3)){PowerClearRequest(h,1);PowerClearRequest(h,3);CloseHandle(h);throw new Exception("POWER_SET");}return h;}finally{Marshal.FreeHGlobal(text);}}
 public static void End(IntPtr h){if(h!=IntPtr.Zero){PowerClearRequest(h,1);PowerClearRequest(h,3);CloseHandle(h);}}
}
'@
  $stage='native_power_request'
  [IO.File]::AppendAllText($Configuration+'.progress.jsonl',(@{stage=$stage;pid=$PID;at=[DateTime]::UtcNow.ToString('o')}|ConvertTo-Json -Compress)+[Environment]::NewLine)
  if($cfg.require_ac -and -not [NexoraLabPower]::OnAC()){throw 'SUPERVISOR_AC_REQUIRED'}
  $power=[NexoraLabPower]::Begin()
  $owner=[Diagnostics.Process]::GetProcessById([int]$cfg.owner_pid)
  $ownerStart=$owner.StartTime.ToUniversalTime().Ticks
  $last=[NexoraLabPower]::NowNs();$start=if($timingProfile){[long]$cfg.started_mono_ns}else{$last};$ownerSeq=0;$state='open';$published=0
  if($start -gt $last){throw 'SUPERVISOR_COMMUNICATION'}
  $stage='heartbeat'
  while($true) {
    $now=[NexoraLabPower]::NowNs()
    if(($now-$last)/1e6 -gt 5000){throw 'SUPERVISOR_CONTINUITY_LOST'}
    $last=$now
    if([IO.File]::Exists($ctx.stop_file)){throw 'SUPERVISOR_CONTEXT_CLOSED'}
    if($cfg.require_ac -and -not [NexoraLabPower]::OnAC()){throw 'SUPERVISOR_AC_REQUIRED'}
    if(($now-$start)/1e6 -gt $leaseMaximum){throw 'SUPERVISOR_LEASE_EXPIRED'}
    if((Sha ([IO.File]::ReadAllBytes($cfg.context_file))) -cne $cfg.context_sha){throw 'SUPERVISOR_COMMUNICATION'}
    $owner.Refresh()
    if($owner.HasExited -or $owner.StartTime.ToUniversalTime().Ticks -ne $ownerStart){throw 'SUPERVISOR_OWNER_EXITED'}
    $beat=Read-Frame $cfg.owner_file
    if($beat.id -cne $cfg.id -or $beat.context_sha -cne $cfg.context_sha -or $beat.pid -ne $cfg.owner_pid -or $beat.seq -lt $ownerSeq){throw 'SUPERVISOR_COMMUNICATION'}
    $now=[NexoraLabPower]::NowNs()
    if(($now-[long]$beat.mono_ns)/1e6 -gt 5000 -or [long]$beat.mono_ns -gt $now){throw 'SUPERVISOR_CONTINUITY_LOST'}
    $ownerSeq=$beat.seq
    if($beat.action -eq 'finish'){$state='closed';$reason='complete';break}
    if($beat.action -ne 'heartbeat'){throw 'SUPERVISOR_COMMUNICATION'}
    if(($now-$published)/1e6 -ge 500){$seq++
      Write-Frame $cfg.worker_file @{id=$cfg.id;context_sha=$cfg.context_sha;phase=$cfg.phase;pid=$PID;owner_pid=$cfg.owner_pid;seq=$seq;mono_ns=$now.ToString();at=[DateTimeOffset]::UtcNow.ToUnixTimeMilliseconds();state='open';owner_sequence=$ownerSeq;on_ac=[NexoraLabPower]::OnAC();power_request=$true}
      $published=$now
    }
    [Threading.Thread]::Sleep(100)
  }
} catch {
  $state='failed'
  Write-Output (@{error_class=$_.Exception.GetType().Name;error_id=$_.FullyQualifiedErrorId;line=$_.InvocationInfo.ScriptLineNumber;stage=$stage} | ConvertTo-Json -Compress)
  $reason=if($_.Exception.Message -match '^SUPERVISOR_[A-Z_]+$'){$_.Exception.Message}else{'SUPERVISOR_COMMUNICATION'}
  if($cfg -and $ctx -and -not [IO.File]::Exists($ctx.stop_file)) {
    try{$fd=[IO.File]::Open($ctx.stop_file,[IO.FileMode]::CreateNew,[IO.FileAccess]::Write,[IO.FileShare]::Read);try{$b=[Text.Encoding]::UTF8.GetBytes((@{id=$ctx.id;attempt=10;reason=$reason;pid=$PID}|ConvertTo-Json -Compress));$fd.Write($b,0,$b.Length)}finally{$fd.Dispose()}}catch{}
  }
} finally {
  if('NexoraLabPower' -as [type]){[NexoraLabPower]::End($power)}
  if($cfg -and $key) {
    try{Write-Frame $cfg.worker_file @{id=$cfg.id;context_sha=$cfg.context_sha;phase=$cfg.phase;pid=$PID;owner_pid=$cfg.owner_pid;seq=($seq+1);mono_ns=if('NexoraLabPower' -as [type]){[NexoraLabPower]::NowNs().ToString()}else{'0'};at=[DateTimeOffset]::UtcNow.ToUnixTimeMilliseconds();state=$state;reason=$reason;power_request=$false;released=$true}}catch{}
  }
}
if($state -ne 'closed'){exit 1}
