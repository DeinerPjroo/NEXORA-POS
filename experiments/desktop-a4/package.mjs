import {
  cpSync,
  mkdirSync,
  writeFileSync,
  readdirSync,
  statSync,
  readFileSync,
  existsSync,
} from "node:fs";
import { resolve, relative } from "node:path";
import { execFileSync } from "node:child_process";
import { createHash } from "node:crypto";
import { assertStorageBudget } from "../../scripts/lib/storage-budget.mjs";
const root = resolve(import.meta.dirname, "../.."),
  lab = resolve(root, ".runtime/a4"),
  artifacts = resolve(lab, "artifacts-" + Date.now());
assertStorageBudget(root, "experimental-installers", 1024 ** 3);
mkdirSync(artifacts, { recursive: true });
const walk = (dir) =>
  readdirSync(dir, { withFileTypes: true }).flatMap((e) =>
    e.isDirectory() ? walk(resolve(dir, e.name)) : [resolve(dir, e.name)],
  );
const result = {};
const tag = process.env.NEXORA_A4_PACKAGE_TAG ?? "";
if (!/^(-[a-z0-9]+)?$/.test(tag)) throw Error("Invalid package tag");
for (const engine of ["electron", "tauri"]) {
  const folder = resolve(lab, engine + "-unpacked" + tag);
  const reused = existsSync(folder);
  if (
    reused &&
    engine === "electron" &&
    readFileSync(resolve(folder, "resources/app/main.cjs"), "utf8") !==
      readFileSync(
        resolve(root, "experiments/desktop-a4/electron/main.cjs"),
        "utf8",
      )
  )
    throw Error("Preserve conflicting package");
  if (!reused) mkdirSync(folder);
  if (!reused && engine === "electron") {
    cpSync(resolve(lab, "tooling/node_modules/electron/dist"), folder, {
      recursive: true,
    });
    const app = resolve(folder, "resources/app");
    mkdirSync(app, { recursive: true });
    cpSync(resolve(root, "experiments/desktop-a4/electron"), app, {
      recursive: true,
    });
    writeFileSync(
      resolve(app, "package.json"),
      JSON.stringify({
        name: "nexora-a4-laboratory",
        version: "0.1.0",
        main: "main.cjs",
      }),
    );
  } else if (!reused)
    cpSync(
      resolve(lab, "tauri-target/release/nexora-desktop-a4.exe"),
      resolve(folder, "nexora-desktop-a4.exe"),
    );
  if (!reused) {
    cpSync(resolve(lab, "web"), resolve(folder, "shared-client"), {
      recursive: true,
    });
    writeFileSync(
      resolve(folder, "LABORATORY.txt"),
      "Synthetic A4 client only. Requires isolated server5204/backend8024. Not production. No SQL or private data bundled. Installer intentionally unsigned and not executed. Profiles/data remain outside client installation.\n",
    );
  }
  const files = walk(folder),
    output = resolve(artifacts, `Nexora-A4-${engine}-experimental.exe`),
    script = resolve(artifacts, engine + ".nsi");
  const escaped = (s) => s.replaceAll("$", "$$").replaceAll('"', '$\\"');
  const dirs = [
    ...new Set(files.map((f) => relative(folder, resolve(f, "..")))),
  ]
    .filter(Boolean)
    .sort((a, b) => b.length - a.length);
  const uninstall = files
    .map((f) => 'Delete "$INSTDIR\\' + escaped(relative(folder, f)) + '"')
    .join("\n");
  writeFileSync(
    script,
    `Unicode true\nName "Nexora A4 ${engine} LAB ONLY"\nOutFile "${escaped(output)}"\nInstallDir "$LOCALAPPDATA\\NexoraA4Laboratory\\${engine}"\nRequestExecutionLevel user\nSetCompressor zlib\nPage instfiles\nSection\nSetOutPath "$INSTDIR"\nFile /r "${escaped(folder)}\\*"\nWriteUninstaller "$INSTDIR\\Uninstall.exe"\nSectionEnd\nSection Uninstall\n${uninstall}\nDelete "$INSTDIR\\Uninstall.exe"\n${dirs.map((d) => 'RMDir "$INSTDIR\\' + escaped(d) + '"').join("\n")}\nRMDir "$INSTDIR"\nSectionEnd\n`,
  );
  execFileSync(resolve(lab, "nsis/nsis-3.13/makensis.exe"), ["/V2", script], {
    windowsHide: true,
    timeout: 600000,
    env: {
      ...process.env,
      TEMP: resolve(lab, "tmp"),
      TMP: resolve(lab, "tmp"),
    },
  });
  result[engine] = {
    directory: relative(root, folder),
    files: files.length,
    unpackedBytes: files.reduce((sum, f) => sum + statSync(f).size, 0),
    installerPath: relative(root, output),
    installerBytes: statSync(output).size,
    installerSha256: createHash("sha256")
      .update(readFileSync(output))
      .digest("hex"),
    installerExecuted: false,
    signed: false,
  };
}
writeFileSync(
  resolve(lab, "package-results.private.json"),
  JSON.stringify(result, null, 2),
);
console.log(JSON.stringify(result));
