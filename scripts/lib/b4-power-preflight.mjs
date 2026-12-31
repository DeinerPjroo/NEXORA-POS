import {execFileSync} from 'node:child_process';
// Read the same Windows power-line state before reserving a costly run.
// The independent authenticated keeper remains authoritative during execution.
export function requirePowerOnline(){
 const state=execFileSync('C:/Windows/System32/WindowsPowerShell/v1.0/powershell.exe',['-NoProfile','-Command',"$ErrorActionPreference='Stop'; Add-Type -AssemblyName System.Windows.Forms; [string][System.Windows.Forms.SystemInformation]::PowerStatus.PowerLineStatus"],{encoding:'utf8',windowsHide:true,timeout:10000}).trim();
 if(state!=='Online')throw Object.assign(Error('Windows AC power unavailable: '+state),{code:'SUPERVISOR_AC_REQUIRED'});
 return state;
}
