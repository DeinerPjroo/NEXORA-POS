param([switch]$CheckOnly)
$ErrorActionPreference='Stop'
$nexoraProject=Split-Path $PSScriptRoot -Parent
$nexoraPilotMarker=Join-Path $nexoraProject '.runtime\sql-eval6a2-11.4.14-3322\local-network-pilot.private.json'
$nexoraPilotCloser=Join-Path $PSScriptRoot 'local-network-pilot.php'
if($CheckOnly){ & 'C:\xampp\php\php.exe' $nexoraPilotCloser --close-if-expired; exit $LASTEXITCODE }
# Per-user process only: no scheduled task, Windows service, firewall or trust change.
$nexoraExpiryMutex=[Threading.Mutex]::new($false,'Local\NexoraB2PilotExpiry-a93e2826-87ce-4f05-92dd-7bde5003e736')
if(!$nexoraExpiryMutex.WaitOne(0)){ $nexoraExpiryMutex.Dispose();exit 0 }
try {
    while(Test-Path -LiteralPath $nexoraPilotMarker){
        $nexoraPilot=Get-Content -LiteralPath $nexoraPilotMarker -Raw | ConvertFrom-Json
        if($nexoraPilot.closed_at){exit 0}
        $nexoraExpiry=[DateTimeOffset]::Parse($nexoraPilot.expires_at)
        if($nexoraExpiry -le [DateTimeOffset]::UtcNow){
            & 'C:\xampp\php\php.exe' $nexoraPilotCloser --close-if-expired
            if($LASTEXITCODE -ne 0){throw 'Pilot closure failed; evidence retained, no process kill or renewal'}
            exit 0
        }
        Start-Sleep -Seconds 30
    }
} finally { $nexoraExpiryMutex.ReleaseMutex();$nexoraExpiryMutex.Dispose() }
