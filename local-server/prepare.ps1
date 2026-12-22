$ErrorActionPreference='Stop'
$project=Split-Path $PSScriptRoot -Parent
$lock=Get-Content -LiteralPath (Join-Path $PSScriptRoot 'toolchain-lock.json') -Raw|ConvertFrom-Json
& (Join-Path $project 'scripts\nexora-download.ps1') -Uri $lock.archive_url -FileName 'php-8.3.38-nts-Win32-vs16-x64.zip' -Sha256 $lock.archive_sha256 -RequiredBytes 536870912
if($LASTEXITCODE -ne 0){throw 'Descarga/presupuesto no verificados'}
$destination=Join-Path $project '.runtime\php-official-8.3.38'
if(!(Test-Path -LiteralPath $destination)){
    Expand-Archive -LiteralPath (Join-Path $project '.runtime\downloads\php-8.3.38-nts-Win32-vs16-x64.zip') -DestinationPath $destination
}
if((Get-FileHash -LiteralPath (Join-Path $destination 'php.exe') -Algorithm SHA256).Hash.ToLowerInvariant() -ne $lock.php_exe_sha256){throw 'Binario existente distinto; conservar sin sobrescribir'}
$owner=[Security.Principal.WindowsIdentity]::GetCurrent().User.Value
& 'C:\Windows\System32\icacls.exe' $destination /inheritance:r /grant:r ('*'+$owner+':(OI)(CI)F') '*S-1-5-18:(OI)(CI)F' | Out-Null
if($LASTEXITCODE -ne 0){throw 'No se pudo restringir el runtime privado'}
& (Join-Path $destination 'php.exe') -n -v
if($LASTEXITCODE -ne 0){throw 'PHP privado no disponible'}
Write-Output 'Runtime privado verificado; no cambios XAMPP/PATH/servicios globales'
