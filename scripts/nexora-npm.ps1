param([ValidateSet('frontend','desktop-a4','local-server')][string]$Target='frontend',[ValidateSet('ci','install')][string]$Action='ci',[long]$RequiredBytes=3221225472)
$ErrorActionPreference='Stop'
$nexoraRoot=Split-Path $PSScriptRoot -Parent
& node (Join-Path $PSScriptRoot 'nexora-storage-budget.mjs') --path $nexoraRoot --operation ('npm-'+$Target) --bytes $RequiredBytes
if($LASTEXITCODE -ne 0){throw 'Storage budget rejected before dependency installation'}
$nexoraWork=if($Target -eq 'frontend'){Join-Path $nexoraRoot 'frontend'}elseif($Target -eq 'local-server'){Join-Path $nexoraRoot 'local-server'}else{Join-Path $nexoraRoot '.runtime\a4\tooling'}
if(!(Test-Path -LiteralPath (Join-Path $nexoraWork 'package-lock.json'))){throw 'Pinned lock required'}
Push-Location -LiteralPath $nexoraWork
try { & npm.cmd $Action; exit $LASTEXITCODE } finally {Pop-Location}
