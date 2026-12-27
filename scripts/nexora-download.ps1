param([Parameter(Mandatory=$true)][uri]$Uri,[Parameter(Mandatory=$true)][string]$FileName,[Parameter(Mandatory=$true)][ValidatePattern('^[a-fA-F0-9]{64}$')][string]$Sha256,[Parameter(Mandatory=$true)][long]$RequiredBytes,[long]$MinimumFreeBytes=0,[long]$BudgetAnchorFreeBytes=0,[long]$MaximumAdditionalBytes=0)
$ErrorActionPreference='Stop'
$nexoraRoot=Split-Path $PSScriptRoot -Parent
$nexoraFirefox=($Uri.AbsoluteUri -eq 'https://cdn.playwright.dev/dbazure/download/playwright/builds/firefox/1572/firefox-win64.zip')
if($Uri.Scheme -ne 'https' -or $Uri.UserInfo -or (!$nexoraFirefox -and $Uri.Host -notin @('archive.mariadb.org','static.rust-lang.org','api.nuget.org','github.com','downloads.php.net'))){throw 'Official HTTPS source required'}
if($Uri.Host -eq 'downloads.php.net' -and $Uri.AbsolutePath -notmatch '^/~windows/releases/archives/php-8\.3\.38-nts-Win32-vs16-x64\.zip$'){throw 'Unapproved PHP artifact'}
if($Uri.Host -eq 'github.com' -and $Uri.AbsolutePath -notmatch '^/(tauri-apps/binary-releases|electron/electron)/releases/download/'){throw 'Unapproved binary publisher'}
if($FileName -notmatch '^[A-Za-z0-9][A-Za-z0-9._-]{0,150}$'){throw 'Plain archive name required'}
& node (Join-Path $PSScriptRoot 'nexora-storage-budget.mjs') --path $nexoraRoot --operation official-download-and-expansion --bytes $RequiredBytes
if($LASTEXITCODE -ne 0){throw 'Storage budget rejected before download'}
$nexoraFolder=Join-Path $nexoraRoot '.runtime\downloads'
New-Item -ItemType Directory -Path $nexoraFolder -Force | Out-Null
$nexoraFile=[IO.Path]::GetFullPath((Join-Path $nexoraFolder $FileName))
if(!$nexoraFile.StartsWith($nexoraFolder+'\',[StringComparison]::OrdinalIgnoreCase)){throw 'Path escaped download root'}
if(Test-Path -LiteralPath $nexoraFile){if((Get-FileHash -LiteralPath $nexoraFile -Algorithm SHA256).Hash -ne $Sha256){throw 'Preserve conflicting existing file'};Write-Output 'Verified archive already present';exit 0}
$nexoraPartial=$nexoraFile+'.'+[Guid]::NewGuid().ToString('N')+'.partial'
if($MinimumFreeBytes -gt 0){
  Add-Type -AssemblyName System.Net.Http
  $nexoraClient=[Net.Http.HttpClient]::new();$nexoraResponse=$null;$nexoraSource=$null;$nexoraTarget=$null
  try{
    $nexoraResponse=$nexoraClient.GetAsync($Uri,[Net.Http.HttpCompletionOption]::ResponseHeadersRead).GetAwaiter().GetResult()
    $nexoraResponse.EnsureSuccessStatusCode() | Out-Null
    $nexoraSource=$nexoraResponse.Content.ReadAsStreamAsync().GetAwaiter().GetResult()
    $nexoraTarget=[IO.File]::Open($nexoraPartial,[IO.FileMode]::CreateNew,[IO.FileAccess]::Write,[IO.FileShare]::Read)
    $nexoraBuffer=New-Object byte[] (128KB)
    while(($nexoraRead=$nexoraSource.Read($nexoraBuffer,0,$nexoraBuffer.Length)) -gt 0){
      $nexoraFree=[IO.DriveInfo]::new([IO.Path]::GetPathRoot($nexoraRoot)).AvailableFreeSpace
      if($nexoraFree -lt $MinimumFreeBytes -or ($MaximumAdditionalBytes -gt 0 -and $BudgetAnchorFreeBytes-$nexoraFree -gt $MaximumAdditionalBytes)){throw 'Download stopped by explicit storage guard; partial retained'}
      $nexoraTarget.Write($nexoraBuffer,0,$nexoraRead)
    }
  }finally{
    if($nexoraTarget){$nexoraTarget.Dispose()};if($nexoraSource){$nexoraSource.Dispose()};if($nexoraResponse){$nexoraResponse.Dispose()};$nexoraClient.Dispose()
  }
}else{Invoke-WebRequest -Uri $Uri -OutFile $nexoraPartial -UseBasicParsing}
if((Get-FileHash -LiteralPath $nexoraPartial -Algorithm SHA256).Hash -ne $Sha256){throw 'Hash mismatch; partial preserved for diagnosis'}
Move-Item -LiteralPath $nexoraPartial -Destination $nexoraFile
Write-Output 'Official archive downloaded and verified; not extracted or executed'
