param([ValidateSet('start','status','stop')][string]$Action='status')
$ErrorActionPreference='Stop'
$nexoraTestsRootValue = & 'C:\xampp\php\php.exe' '-r' 'require $argv[1]; echo NexoraTestDatabaseIdentity::ROOT;' (Join-Path $PSScriptRoot 'lib\NexoraTestDatabaseIdentity.php')
if ($LASTEXITCODE -ne 0 -or !$nexoraTestsRootValue) { throw 'No se pudo leer identidad fija del motor de pruebas.' }
$nexoraTestsRoot = [IO.Path]::GetFullPath(([string]$nexoraTestsRootValue).Trim())
$nexoraTestsFamilyRoot = Join-Path (Split-Path $PSScriptRoot -Parent) '.runtime\sql-test3320'
if($Action -ne 'start'){ & 'C:\xampp\php\php.exe' (Join-Path $PSScriptRoot 'test-database-server.php') $Action; exit $LASTEXITCODE }
$nexoraTestsMutex=New-Object Threading.Mutex($false,'Local\NexoraSqlTest3320Start')
if(!$nexoraTestsMutex.WaitOne(0)){throw 'Inicio de pruebas ya en curso.'}
try {
 if(Get-NetTCPConnection -LocalPort 3320 -State Listen -ErrorAction SilentlyContinue){& 'C:\xampp\php\php.exe' (Join-Path $PSScriptRoot 'test-database-server.php') status; exit $LASTEXITCODE}
 $nexoraTestsServers=@(Get-CimInstance Win32_Process -Filter "name='mysqld.exe' OR name='mariadbd.exe'")
 foreach($server in $nexoraTestsServers){$command=[string]$server.CommandLine;if(!$command -or $command.Replace('/','\').ToLowerInvariant().Contains($nexoraTestsFamilyRoot.ToLowerInvariant())){throw 'Proceso ambiguo o datadir de pruebas ya en uso; no se inicia otro.'}}
 & 'C:\xampp\php\php.exe' (Join-Path $PSScriptRoot 'prepare-test-database.php');if($LASTEXITCODE -ne 0){exit $LASTEXITCODE}
 $nexoraTestsConfig=Join-Path $nexoraTestsRoot 'my.ini'
 $content=Get-Content -LiteralPath $nexoraTestsConfig -Raw
 if($content -notmatch ('(?m)^datadir='+[Regex]::Escape(($nexoraTestsRoot+'\data').Replace('\','/'))+'\s*$') -or $content -notmatch '(?m)^port=3320\s*$' -or $content -match '(?im)^\s*!include'){throw 'Configuracion de pruebas no reconocida.'}
 Start-Process -FilePath 'C:\xampp\mysql\bin\mysqld.exe' -ArgumentList ('--defaults-file="'+$nexoraTestsConfig+'"') -WorkingDirectory $nexoraTestsRoot -WindowStyle Hidden
 Start-Sleep -Seconds 3
 & 'C:\xampp\php\php.exe' (Join-Path $PSScriptRoot 'test-database-server.php') status;exit $LASTEXITCODE
} finally {$nexoraTestsMutex.ReleaseMutex();$nexoraTestsMutex.Dispose()}
