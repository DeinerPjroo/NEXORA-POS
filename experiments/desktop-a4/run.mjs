import { spawn } from "node:child_process";
import { resolve } from "node:path";
import { lab, root, packageDirectory } from "./harness.mjs";
const engine = process.argv[2];
if (!["electron", "tauri"].includes(engine))
  throw Error("Use electron or tauri");
const identity = await fetch("http://127.0.0.1:5204/__a4_identity").then((r) =>
  r.json(),
);
if (identity.application !== "nexora-a4" || !identity.synthetic)
  throw Error("Synthetic server not verified");
const env = { ...process.env, NEXORA_A4_SHOW: "1", NEXORA_A4_LAB_ROOT: lab };
delete env.ELECTRON_RUN_AS_NODE;
delete env.WEBVIEW2_ADDITIONAL_BROWSER_ARGUMENTS;
const binary = resolve(
  packageDirectory(engine),
  engine === "electron" ? "electron.exe" : "nexora-desktop-a4.exe",
);
const child = spawn(binary, [], { cwd: root, env, stdio: "inherit" });
child.on("exit", (code) => process.exit(code ?? 0));
