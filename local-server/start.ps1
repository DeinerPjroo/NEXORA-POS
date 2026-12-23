param([Parameter(Mandatory=$true)][ValidatePattern('^[a-f0-9-]{36}$')][string]$Installation)
$ErrorActionPreference='Stop'
$project=Split-Path $PSScriptRoot -Parent
$runtime=Join-Path $project ('.runtime\local-server\'+$Installation)
if(!(Test-Path -LiteralPath (Join-Path $runtime 'profile.private.json'))){throw 'Instalacion no encontrada'}
$node='C:\Program Files\nodejs\node.exe'
if(Test-Path -LiteralPath (Join-Path $runtime 'supervisor.lock')){
    & $node (Join-Path $PSScriptRoot 'control.mjs') status $runtime
    if($LASTEXITCODE -ne 0){throw 'Lease existente no verificable; conservarlo, no duplicar ni terminar procesos'}
    exit 0
}
& $node (Join-Path $project 'scripts\nexora-storage-budget.mjs') --path $runtime --operation local-supervisor-start --bytes 268435456
if($LASTEXITCODE -ne 0){throw 'Presupuesto insuficiente'}
$stamp=Get-Date -Format 'yyyyMMdd-HHmmss-ffff'
$child=Start-Process -FilePath $node -ArgumentList @(('"'+(Join-Path $PSScriptRoot 'supervisor.mjs')+'"'),('"'+$runtime+'"')) -WorkingDirectory $project -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $runtime ('supervisor-'+$stamp+'.private.stdout.log')) -RedirectStandardError (Join-Path $runtime ('supervisor-'+$stamp+'.private.stderr.log'))
for($attempt=0;$attempt -lt 60;$attempt++){
    Start-Sleep -Milliseconds 1000
    $child.Refresh()
    if($child.HasExited){throw 'Supervisor no disponible; conservar logs y no reiniciar repetidamente'}
    if(Test-Path -LiteralPath (Join-Path $runtime 'supervisor.lock')){
        # The lease is acquired before listeners open. A refused connection during
        # this bounded readiness window must not abort the polling PowerShell.
        try { $raw=& $node (Join-Path $PSScriptRoot 'control.mjs') status $runtime 2>$null }
        catch { continue }
        if($LASTEXITCODE -eq 0){
            $state=$raw|ConvertFrom-Json
            if($state.pid -ne $child.Id -or $state.installation -ne $Installation){throw 'Identidad del supervisor inesperada'}
            if($state.state -eq 'ready'){$raw;exit 0}
            if($state.state -eq 'failed'){throw 'Supervisor detuvo reintentos; conservar evidencia'}
        }
    }
}
throw 'Sin readiness; proceso y evidencia conservados, no duplicar'
