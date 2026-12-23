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
export function systemBoot() {
  return execFileSync(
    "C:/Windows/System32/WindowsPowerShell/v1.0/powershell.exe",
    [
      "-NoProfile",
      "-Command",
      "(Get-CimInstance Win32_OperatingSystem).LastBootUpTime.ToUniversalTime().ToString('o')",
    ],
    { encoding: "utf8", windowsHide: true, timeout: 15000 },
  ).trim();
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
