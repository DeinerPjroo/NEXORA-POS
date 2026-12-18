param([switch]$Apply,[ValidateSet('VERDE','AMARILLO')][string]$Category='VERDE')
$ErrorActionPreference='Stop'
$nexoraRoot=Split-Path $PSScriptRoot -Parent
$nexoraLab=[IO.Path]::GetFullPath((Join-Path $nexoraRoot '.runtime\a4'))
$nexoraState=Join-Path $nexoraRoot '.runtime\cleanup-20261218'
$nexoraPlan=Get-Content -LiteralPath (Join-Path $nexoraState 'filesystem-plan.private.json') -Raw | ConvertFrom-Json
if ($nexoraPlan.authorization -ne 'user attachment152af20f-3c61-462d-bb2b-123aaef5d239') { throw 'Unknown cleanup authorization' }
$nexoraAudit=Import-Csv -LiteralPath (Join-Path $nexoraRoot '.runtime\storage-audit-20261218\cleanup-proposal.private.csv')
$nexoraAllowed=@('tauri-target','rustc-extracted','rust-std-extracted','cargo-extracted','cargo-home','npm-cache','generated-icons','sdk','rust','electron-unpacked','tooling\node_modules\electron\dist')
$nexoraMutex=New-Object Threading.Mutex($false,'Local\NexoraRetentionFiles')
if(!$nexoraMutex.WaitOne(0)){throw 'Retention already running'}
try {
 foreach($group in @($nexoraPlan.groups | Where-Object risk -eq $Category)) {
  $target=[IO.Path]::GetFullPath([string]$group.path)
  if(!$target.StartsWith($nexoraLab+'\',[StringComparison]::OrdinalIgnoreCase)){throw 'Outside fixed laboratory'}
  $ancestor = Split-Path $target -Parent
  while ($ancestor -and $ancestor.StartsWith($nexoraRoot,[StringComparison]::OrdinalIgnoreCase)) {
   if ((Get-Item -LiteralPath $ancestor -Force).Attributes -band [IO.FileAttributes]::ReparsePoint) { throw 'Redirected ancestor rejected' }
   if ($ancestor -eq $nexoraRoot) { break }
   $ancestor = Split-Path $ancestor -Parent
  }
  $relative=$target.Substring($nexoraLab.Length+1)
  $installer=$relative -match '^artifacts(?:-[0-9]+)?\\Nexora-A4-(electron|tauri)-experimental(?:-retry)?\.exe$'
  if($relative -notin $nexoraAllowed -and !$installer){throw 'Not in closed allowlist'}
  $audit=@($nexoraAudit | Where-Object { ($_.path -eq $target -or ($relative -eq 'tooling\node_modules\electron\dist' -and $_.path -eq (Join-Path $nexoraLab 'tooling'))) -and $_.risk -eq $Category })
  if($audit.Count -ne 1){throw 'Audit authorization mismatch'}
  if($Category -eq 'AMARILLO' -and $relative -notin @('sdk','rust','electron-unpacked','tooling\node_modules\electron\dist')){throw 'Yellow target requires individual verification'}
  if(!(Test-Path -LiteralPath $target)) {
   $receipt=Join-Path $nexoraState 'groups.private.jsonl'
   $completed=@(); if(Test-Path -LiteralPath $receipt){$completed=@(Get-Content -LiteralPath $receipt | ForEach-Object {$_ | ConvertFrom-Json} | Where-Object { $_.action -eq 'group_completed' -and $_.path -eq $target -and $_.risk -eq $Category })}
   if(!$completed.Count){throw 'Missing target without completion receipt'}
   Write-Output ('Already removed with receipt: '+$relative);continue
  }
  $item=Get-Item -LiteralPath $target -Force
  $all=@($item)
  if($item.PSIsContainer){$all+=@(Get-ChildItem -LiteralPath $target -Force -Recurse)}
  if(@($all | Where-Object { $_.Attributes -band [IO.FileAttributes]::ReparsePoint }).Count){throw 'Reparse point rejected'}
  $leaves=@($all | Where-Object { !$_.PSIsContainer })
  if($leaves.Count -ne @($group.files).Count){throw 'Changed file membership'}
  foreach($entry in $group.files) {
   $path=[IO.Path]::GetFullPath([string]$entry.path)
   if($path -ne $target -and !$path.StartsWith($target+'\',[StringComparison]::OrdinalIgnoreCase)){throw 'File escaped target'}
   $file=Get-Item -LiteralPath $path -Force
   $epoch=([DateTimeOffset]$file.LastWriteTimeUtc).ToUnixTimeMilliseconds()/1000.0
   if($file.PSIsContainer -or $file.Length -ne $entry.bytes -or [Math]::Abs($epoch-[double]$entry.mtime) -gt 0.003){throw 'Changed file metadata'}
  }
  if(!$Apply){Write-Output ("DRY-RUN $Category : $target : $($group.bytes) bytes");continue}
  $servers=@(Get-CimInstance Win32_Process)
  foreach($server in $servers) {
   if($server.Name -match '^(cargo|rustc|makensis|electron|nexora-desktop-a4|link|cl|msbuild|cmake)\.exe$'){throw 'Build/client active; preserve'}
   if($server.CommandLine -and $server.CommandLine.IndexOf($target,[StringComparison]::OrdinalIgnoreCase) -ge 0){throw 'Target referenced by active process'}
  }
  $before=([IO.DriveInfo]::new([IO.Path]::GetPathRoot($target))).AvailableFreeSpace
  $writer=[IO.StreamWriter]::new((Join-Path $nexoraState 'file-deletions.private.jsonl'),$true,[Text.UTF8Encoding]::new($false));$writer.AutoFlush=$true
  try {
   foreach($entry in $group.files) {
    Remove-Item -LiteralPath ([string]$entry.path) -Force
    $writer.WriteLine((@{action='file_deleted';path=$entry.path;bytes=$entry.bytes;risk=$Category;at=[DateTime]::UtcNow.ToString('o')} | ConvertTo-Json -Compress))
   }
   foreach($directory in @($all | Where-Object PSIsContainer | Sort-Object {$_.FullName.Length} -Descending)) {
    if(@(Get-ChildItem -LiteralPath $directory.FullName -Force).Count){throw 'Directory changed; preserve new contents'}
    Remove-Item -LiteralPath $directory.FullName -Force
    $writer.WriteLine((@{action='empty_directory_removed';path=$directory.FullName;risk=$Category;at=[DateTime]::UtcNow.ToString('o')} | ConvertTo-Json -Compress))
   }
  } finally {$writer.Dispose()}
  $after=([IO.DriveInfo]::new([IO.Path]::GetPathRoot($target))).AvailableFreeSpace
  (@{action='group_completed';path=$target;risk=$Category;logical_bytes=$group.bytes;free_before=$before;free_after=$after;observed_delta=$after-$before;at=[DateTime]::UtcNow.ToString('o')} | ConvertTo-Json -Compress) | Add-Content -LiteralPath (Join-Path $nexoraState 'groups.private.jsonl') -Encoding UTF8
  Write-Output ("Removed $Category : $relative ; observed delta $($after-$before)")
 }
} finally {$nexoraMutex.ReleaseMutex();$nexoraMutex.Dispose()}
