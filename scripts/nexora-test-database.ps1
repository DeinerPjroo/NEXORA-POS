param([ValidateSet('start','status','stop')][string]$Action='status')
$ErrorActionPreference='Stop'
$nexoraIdentityScript=Join-Path $PSScriptRoot 'lib\NexoraTestDatabaseIdentity.php'
$nexoraTestsIdentityJson=& 'C:\xampp\php\php.exe' (Join-Path $PSScriptRoot 'test-database-server.php') configuration
if($LASTEXITCODE -ne 0){throw 'No se pudo leer identidad fija.'}
$nexoraTestsIdentity=$nexoraTestsIdentityJson | ConvertFrom-Json
$nexoraTestsRoot=[IO.Path]::GetFullPath($nexoraTestsIdentity.root)
$nexoraTestsPort=[int]$nexoraTestsIdentity.port
$nexoraTestsBinary=Join-Path $nexoraTestsIdentity.bin 'mysqld.exe'
if($Action -ne 'start'){& 'C:\xampp\php\php.exe' (Join-Path $PSScriptRoot 'test-database-server.php') $Action;exit $LASTEXITCODE}
$nexoraTestsMutex=New-Object Threading.Mutex($false,'Local\NexoraSqlTestPrivateStart')
if(!$nexoraTestsMutex.WaitOne(0)){throw 'Inicio de pruebas ya en curso.'}
try {
 $servers=@(Get-CimInstance Win32_Process -Filter "name='mysqld.exe' OR name='mariadbd.exe'")
 $listener=Get-NetTCPConnection -LocalPort $nexoraTestsPort -State Listen -ErrorAction SilentlyContinue
 if($listener){
  $owner=$servers | Where-Object ProcessId -eq $listener.OwningProcess
  if(!$owner -or $owner.ExecutablePath -ne $nexoraTestsBinary.Replace('/','\') -or !$owner.CommandLine -or !$owner.CommandLine.Replace('/','\').Contains($nexoraTestsRoot+'\my.ini')){throw 'Listener ajeno o ambiguo; no intervenir.'}
  & 'C:\xampp\php\php.exe' (Join-Path $PSScriptRoot 'test-database-server.php') status;exit $LASTEXITCODE
 }
 foreach($server in $servers){
  if(!$server.CommandLine){throw 'Proceso ambiguo; no iniciar otro.'}
  if($server.CommandLine.Replace('/','\').ToLowerInvariant().Contains($nexoraTestsRoot.ToLowerInvariant())){throw 'Datadir ya en uso; no iniciar otro.'}
 }
 & 'C:\xampp\php\php.exe' (Join-Path $PSScriptRoot 'prepare-test-database.php');if($LASTEXITCODE -ne 0){exit $LASTEXITCODE}
 $nexoraTestsConfig=Join-Path $nexoraTestsRoot 'my.ini'
 $content=Get-Content -LiteralPath $nexoraTestsConfig -Raw
 foreach($entry in @(@('datadir',($nexoraTestsRoot+'\data').Replace('\','/')),@('basedir',$nexoraTestsIdentity.distribution),@('port',[string]$nexoraTestsPort),@('bind-address','127.0.0.1'))){
  if($content -notmatch ('(?m)^'+[Regex]::Escape($entry[0])+'='+[Regex]::Escape($entry[1])+'\s*$')){throw 'Configuracion privada no reconocida.'}
 }
 if($content -match '(?im)^\s*(!include|skip-grant|innodb.force.recovery)'){throw 'Configuracion insegura.'}
 $stamp=Get-Date -Format 'yyyyMMdd-HHmmss-ffff'
 Start-Process -FilePath $nexoraTestsBinary -ArgumentList ('--defaults-file="'+$nexoraTestsConfig+'"') -WorkingDirectory $nexoraTestsRoot -RedirectStandardOutput (Join-Path $nexoraTestsRoot ('stdout-'+$stamp+'.private.log')) -RedirectStandardError (Join-Path $nexoraTestsRoot ('stderr-'+$stamp+'.private.log')) -WindowStyle Hidden
 Start-Sleep -Seconds 4
 & 'C:\xampp\php\php.exe' (Join-Path $PSScriptRoot 'test-database-server.php') status;exit $LASTEXITCODE
} finally {$nexoraTestsMutex.ReleaseMutex();$nexoraTestsMutex.Dispose()}
