import { execFileSync } from "node:child_process";
import {
  readFileSync,
  writeFileSync,
  existsSync,
  renameSync,
  appendFileSync,
} from "node:fs";
import { resolve } from "node:path";
import { randomUUID } from "node:crypto";
export function systemBoot(run = execFileSync) {
  const observed = run(
    "C:/Windows/System32/WindowsPowerShell/v1.0/powershell.exe",
    [
      "-NoProfile",
      "-Command",
      "$ErrorActionPreference='Stop'; $event=Get-WinEvent -FilterHashtable @{LogName='System';ProviderName='Microsoft-Windows-Kernel-General';Id=12} -MaxEvents 1; $xml=[xml]$event.ToXml(); $start=@($xml.Event.EventData.Data | Where-Object {$_.Name -eq 'StartTime'}); if($start.Count -ne 1){throw 'Immutable OS boot evidence unavailable'}; [string]$start[0].'#text'",
    ],
    { encoding: "utf8", windowsHide: true, timeout: 15000 },
  ).trim();
  // CIM LastBootUpTime can move after RTC/suspend adjustments without a reboot.
  // Event 12 StartTime is captured at boot. Missing/cleared evidence fails closed.
  if (
    !/^\d{4}-\d{2}-\d{2}T.*Z$/.test(observed) ||
    !Number.isFinite(Date.parse(observed))
  )
    throw Error("Immutable OS boot evidence unavailable");
  return observed;
}
export function recoverBoot(root, p, observed = systemBoot()) {
  if (!Number.isFinite(Date.parse(observed)))
    throw Error("OS boot identity unavailable");
  const file = resolve(root, "runtime-boot.private.json");
  let previous = existsSync(file)
    ? JSON.parse(readFileSync(file, "utf8"))
    : null;
  if (
    previous &&
    (previous.installation !== p.installation ||
      previous.ownerSid !== p.ownerSid ||
      !/^[a-f0-9-]{36}$/.test(previous.boot))
  )
    throw Error("Boot record identity altered");
  const record = {
    installation: p.installation,
    ownerSid: p.ownerSid,
    osBoot: observed,
    boot: previous?.osBoot === observed ? previous.boot : randomUUID(),
    runtimePid: process.pid,
    startedAt: new Date().toISOString(),
  };
  writeFileSync(file + ".new", JSON.stringify(record));
  renameSync(file + ".new", file);
  appendFileSync(
    resolve(root, "boot-history.private.jsonl"),
    JSON.stringify(record) + "\n",
  );
  return record;
}
