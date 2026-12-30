param([Parameter(Mandatory=$true)][string]$Configuration,[Parameter(Mandatory=$true)][string]$ConfigurationSha)
$ErrorActionPreference='Stop'
$cfg=Get-Content -LiteralPath $Configuration -Raw | ConvertFrom-Json
if((Get-FileHash -LiteralPath $Configuration -Algorithm SHA256).Hash.ToLowerInvariant() -cne $ConfigurationSha){throw 'Continuity configuration changed'}
$worker=Join-Path $PSScriptRoot 'b4-continuity-lease.ps1'
$out=Join-Path (Split-Path $Configuration -Parent) ('continuity-'+$cfg.phase+'.stdout.private.log')
$err=Join-Path (Split-Path $Configuration -Parent) ('continuity-'+$cfg.phase+'.stderr.private.log')
$p=Start-Process -FilePath (Join-Path $PSHOME 'powershell.exe') -ArgumentList @('-NoProfile','-File',('"'+$worker+'"'),'-Configuration',('"'+$Configuration+'"'),'-ConfigurationSha',$ConfigurationSha) -WindowStyle Hidden -RedirectStandardOutput $out -RedirectStandardError $err -PassThru
$receipt=@{pid=$p.Id;started_utc_ticks=$p.StartTime.ToUniversalTime().Ticks.ToString()}|ConvertTo-Json -Compress
[IO.File]::WriteAllText($cfg.launch_file,$receipt,[Text.UTF8Encoding]::new($false))
Write-Output $receipt
