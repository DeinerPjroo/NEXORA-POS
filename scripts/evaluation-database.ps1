param([ValidateSet('start','status','stop')][string]$Action='status')
$ErrorActionPreference='Stop'
$nexoraEvalRoot='C:\xampp\htdocs\NEXORA POS\.runtime\sql-eval6a2-11.4.14-3322'
$nexoraEvalBinary='C:\xampp\htdocs\NEXORA POS\.runtime\mariadb-official-11.4.14-a2\distribution\mariadb-11.4.14-winx64\bin\mariadbd.exe'
if($Action -ne 'start'){& 'C:\xampp\php\php.exe' (Join-Path $PSScriptRoot 'evaluation-database.php') $Action;exit $LASTEXITCODE}
$nexoraEvalMutex=New-Object Threading.Mutex($false,'Local\NexoraA2Evaluation3322Start')
if(!$nexoraEvalMutex.WaitOne(0)){throw 'Otro inicio de evaluacion esta en curso.'}
try {
 $nexoraEvalServers=@(Get-CimInstance Win32_Process -Filter "name='mysqld.exe' OR name='mariadbd.exe'")
 $nexoraEvalListener=Get-NetTCPConnection -State Listen -LocalPort 3322 -ErrorAction SilentlyContinue
 if($nexoraEvalListener){
  $nexoraEvalOwner=$nexoraEvalServers | Where-Object ProcessId -eq $nexoraEvalListener.OwningProcess
  if(!$nexoraEvalOwner -or $nexoraEvalOwner.ExecutablePath -ne $nexoraEvalBinary -or !$nexoraEvalOwner.CommandLine.Replace('/','\').Contains($nexoraEvalRoot+'\my.ini')){throw 'Puerto ocupado por proceso ajeno/ambiguo; no intervenir.'}
  & 'C:\xampp\php\php.exe' (Join-Path $PSScriptRoot 'evaluation-database.php') status;exit $LASTEXITCODE
 }
 foreach($nexoraEvalServer in $nexoraEvalServers){if(!$nexoraEvalServer.CommandLine -or $nexoraEvalServer.CommandLine.Replace('/','\').ToLowerInvariant().Contains($nexoraEvalRoot.ToLowerInvariant())){throw 'Datadir ocupado o proceso ambiguo; no duplicar.'}}
 $nexoraEvalConfig=Join-Path $nexoraEvalRoot 'my.ini'
 $nexoraEvalContent=Get-Content -LiteralPath $nexoraEvalConfig -Raw
 foreach($nexoraEvalEntry in @(@('datadir',($nexoraEvalRoot+'\data').Replace('\','/')),@('basedir',((Split-Path (Split-Path $nexoraEvalBinary -Parent) -Parent).Replace('\','/'))),@('port','3322'),@('bind-address','127.0.0.1'),@('tmpdir',($nexoraEvalRoot+'\tmp').Replace('\','/')))){
  if($nexoraEvalContent -notmatch ('(?m)^'+[Regex]::Escape($nexoraEvalEntry[0])+'='+[Regex]::Escape($nexoraEvalEntry[1])+'\s*$')){throw 'Configuracion experimental no reconocida.'}
 }
 if($nexoraEvalContent -match '(?im)^\s*(!include|skip-grant|innodb.force.recovery)'){throw 'Configuracion insegura.'}
 $nexoraEvalStamp=Get-Date -Format 'yyyyMMdd-HHmmss-ffff'
 $nexoraEvalTimer=[Diagnostics.Stopwatch]::StartNew()
 Start-Process -FilePath $nexoraEvalBinary -ArgumentList ('--defaults-file="'+$nexoraEvalConfig+'"') -WorkingDirectory $nexoraEvalRoot -WindowStyle Hidden -RedirectStandardOutput (Join-Path $nexoraEvalRoot ('stdout-'+$nexoraEvalStamp+'.private.log')) -RedirectStandardError (Join-Path $nexoraEvalRoot ('stderr-'+$nexoraEvalStamp+'.private.log'))
 for($nexoraEvalAttempt=0;$nexoraEvalAttempt -lt 30;$nexoraEvalAttempt++){
  Start-Sleep -Milliseconds 500
  if(Get-NetTCPConnection -State Listen -LocalPort 3322 -ErrorAction SilentlyContinue){
   & 'C:\xampp\php\php.exe' (Join-Path $PSScriptRoot 'evaluation-database.php') status
   if($LASTEXITCODE -eq 0){Write-Output ('Ready-after-ms='+$nexoraEvalTimer.ElapsedMilliseconds);exit 0}
  }
 }
 throw 'Sin readiness; preservar logs, no repetir reparaciones.'
} finally {$nexoraEvalMutex.ReleaseMutex();$nexoraEvalMutex.Dispose()}
