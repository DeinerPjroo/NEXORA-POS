$ErrorActionPreference='Stop'
$nexoraRoot=Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
$nexoraLab=Join-Path $nexoraRoot '.runtime\a4'
& node (Join-Path $nexoraRoot 'scripts\nexora-storage-budget.mjs') --path $nexoraRoot --operation tauri-build --bytes 3221225472
if ($LASTEXITCODE -ne 0) { throw 'Storage budget rejected before compilation.' }
$nexoraVc='C:\Program Files\Microsoft Visual Studio\18\Community\VC\Tools\MSVC\14.52.37025'
$nexoraSdk=Join-Path $nexoraLab 'sdk\microsoft.windows.sdk.cpp\c'
$nexoraSdkLib=Join-Path $nexoraLab 'sdk\microsoft.windows.sdk.cpp.x64\c'
# All variables apply only to this process and its compiler children. No registry/PATH mutation.
$env:CARGO_HOME=Join-Path $nexoraLab 'cargo-home'
$env:CARGO_TARGET_DIR=Join-Path $nexoraLab 'tauri-target'
$env:PATH=(Join-Path $nexoraLab 'rust\bin')+';'+$nexoraVc+'\bin\Hostx64\x64;'+$nexoraSdk+'\bin\10.0.26100.0\x64;'+$env:PATH
$env:LIB=$nexoraVc+'\lib\x64;'+$nexoraSdkLib+'\um\x64;'+$nexoraSdkLib+'\ucrt\x64'
$env:INCLUDE=$nexoraVc+'\include;'+$nexoraSdk+'\Include\10.0.26100.0\um;'+$nexoraSdk+'\Include\10.0.26100.0\shared;'+$nexoraSdk+'\Include\10.0.26100.0\ucrt'
$env:CARGO_TARGET_X86_64_PC_WINDOWS_MSVC_LINKER=$nexoraVc+'\bin\Hostx64\x64\link.exe'
$env:RC=$nexoraSdk+'\bin\10.0.26100.0\x64\rc.exe'
$env:RUSTC=Join-Path $nexoraLab 'rust\bin\rustc.exe'
$env:TEMP=Join-Path $nexoraLab 'tmp'
$env:TMP=$env:TEMP
New-Item -ItemType Directory -Path $env:TEMP -Force | Out-Null
Push-Location (Join-Path $PSScriptRoot 'tauri')
try { & (Join-Path $nexoraLab 'rust\bin\cargo.exe') build --release --locked; exit $LASTEXITCODE } finally { Pop-Location }
