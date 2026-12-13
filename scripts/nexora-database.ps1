param([ValidateSet('status','backup','stop','migrations','migrate','start')][string]$Action = 'status')
$ErrorActionPreference = 'Stop'
$nexoraRoot = Join-Path (Split-Path $PSScriptRoot -Parent) '.runtime\verify3319-20261213-233043-43d855'
$nexoraData = Join-Path $nexoraRoot 'data'
$nexoraConfig = Join-Path $nexoraRoot 'my.ini'
$nexoraRuntime = Join-Path (Split-Path $PSScriptRoot -Parent) '.runtime\mysql3318-restored-runtime'
if ($Action -eq 'start') {
    $nexoraMutex = New-Object System.Threading.Mutex($false, 'Local\NexoraDatabase3318Start')
    if (!$nexoraMutex.WaitOne(0)) { throw 'Otro inicio Nexora esta en curso.' }
    try {
    $listeners = @(Get-NetTCPConnection -State Listen -LocalPort 3318 -ErrorAction SilentlyContinue)
    if ($listeners.Count -gt 0) {
        & 'C:\xampp\php\php.exe' (Join-Path $PSScriptRoot 'nexora-database.php') status
        if ($LASTEXITCODE -ne 0) { throw 'Puerto ocupado por instancia no verificada. No se inicio ni detuvo ningun proceso.' }
        exit 0
    }
    $servers = @(Get-CimInstance Win32_Process -Filter "name='mysqld.exe' OR name='mariadbd.exe'")
    foreach ($server in $servers) {
        $command = ([string]$server.CommandLine).Replace('\','/').ToLowerInvariant()
        if (!$command -or $command.Contains($nexoraRoot.Replace('\','/').ToLowerInvariant())) {
            throw 'Proceso existente ambiguo o con configuracion Nexora; inicio detenido para impedir compartir datadir.'
        }
    }
    if (!(Test-Path -LiteralPath $nexoraConfig)) { throw 'Falta configuracion privada.' }
    $content = Get-Content -LiteralPath $nexoraConfig -Raw
    if ($content -notmatch ('(?m)^datadir='+[Regex]::Escape($nexoraData.Replace('\','/'))+'\s*$') -or $content -match '(?im)^\s*!include') {
        throw 'Configuracion privada no reconocida; no se inicio.'
    }
    New-Item -ItemType Directory -Path (Join-Path $nexoraRuntime 'tmp') -Force | Out-Null
    $arguments = @(('--defaults-file="'+$nexoraConfig+'"'),('--datadir="'+$nexoraData+'"'),'--bind-address=127.0.0.1','--port=3318','--event-scheduler=OFF','--skip-slave-start','--skip-log-bin',('--tmpdir="'+(Join-Path $nexoraRuntime 'tmp')+'"'),('--pid-file="'+(Join-Path $nexoraRuntime 'server.pid')+'"'),('--log-error="'+(Join-Path $nexoraRuntime 'server.log')+'"'))
    $nexoraKnownLog = Join-Path $nexoraRoot 'nexora-server.log'
    if ((Test-Path -LiteralPath $nexoraKnownLog) -and ((Get-Content -LiteralPath $nexoraKnownLog -Tail 12) -match "Incorrect file format 'db'")) {
        throw 'Recuperacion de privilegios pendiente; no se reinicia automaticamente una instancia danada.'
    }
    Start-Process -FilePath 'C:\xampp\mysql\bin\mysqld.exe' -ArgumentList $arguments -WorkingDirectory $nexoraRuntime -WindowStyle Hidden
    Write-Output ('Inicio solicitado solo a3318; verifica status. Registro: '+(Join-Path $nexoraRuntime 'server.log'))
    Start-Sleep -Seconds 3
    } finally { $nexoraMutex.ReleaseMutex(); $nexoraMutex.Dispose() }
    exit 0
}
& 'C:\xampp\php\php.exe' (Join-Path $PSScriptRoot 'nexora-database.php') $Action
exit $LASTEXITCODE
