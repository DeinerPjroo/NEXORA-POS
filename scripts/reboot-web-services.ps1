param()
$ErrorActionPreference='Stop'
$nexoraProject=Split-Path $PSScriptRoot -Parent
$logRoot=Join-Path $nexoraProject '.runtime'
$stamp=Get-Date -Format 'yyyyMMdd-HHmmss'
foreach($service in @(@{Port=8001;Script='dev-backend.cmd';Check='check-backend-server.mjs'},@{Port=5174;Script='dev-frontend.cmd';Check=$null})) {
    $listening=Get-NetTCPConnection -State Listen -LocalPort $service.Port -ErrorAction SilentlyContinue
    if(!$listening) {
        # Existing wrappers validate exact ports/identities; no migrations or global configuration.
        $command='"'+(Join-Path $PSScriptRoot $service.Script)+'"'
        Start-Process -FilePath 'C:\Windows\System32\cmd.exe' -ArgumentList @('/d','/c',$command) -WorkingDirectory $nexoraProject -WindowStyle Hidden -RedirectStandardOutput (Join-Path $logRoot ('reboot-web-'+$service.Port+'-'+$stamp+'.stdout.log')) -RedirectStandardError (Join-Path $logRoot ('reboot-web-'+$service.Port+'-'+$stamp+'.stderr.log')) | Out-Null
    }
}
$deadline=[DateTime]::UtcNow.AddSeconds(80)
do {
    $front=$false;$back=$false
    try { $marker=Invoke-RestMethod 'http://127.0.0.1:5174/__nexora_dev' -TimeoutSec 3; $front=$marker.application -eq 'nexora-pos' -and $marker.kind -eq 'vite-development' } catch {}
    try { $response=Invoke-WebRequest 'http://127.0.0.1:8001/up' -UseBasicParsing -TimeoutSec 3; $back=$response.StatusCode -eq 200 } catch {}
    if($front -and $back) {
        & 'C:\Program Files\nodejs\node.exe' (Join-Path $PSScriptRoot 'check-backend-server.mjs')
        if($LASTEXITCODE -ne 0){throw 'Backend identity verification failed; no unrelated process stopped'}
        Write-Output 'Nexora frontend5174/backend8001 available; no migrations applied.'
        exit 0
    }
    Start-Sleep -Milliseconds 500
} while([DateTime]::UtcNow -lt $deadline)
throw 'Web services not ready; preserve logs and do not start duplicates.'
