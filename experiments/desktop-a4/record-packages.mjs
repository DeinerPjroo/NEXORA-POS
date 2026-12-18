import {
  readFileSync,
  writeFileSync,
  existsSync,
  cpSync,
  readdirSync,
  statSync,
} from "node:fs";
import { resolve, relative } from "node:path";
import { createHash } from "node:crypto";
import assert from "node:assert/strict";
const root = resolve(import.meta.dirname, "../.."),
  lab = resolve(root, ".runtime/a4");
const walk = (folder) =>
  readdirSync(folder, { withFileTypes: true }).flatMap((entry) =>
    entry.isDirectory()
      ? walk(resolve(folder, entry.name))
      : [resolve(folder, entry.name)],
  );
const prior = resolve(lab, "package-results.private.json");
if (!existsSync(resolve(lab, "package-p1.private.json")))
  cpSync(prior, resolve(lab, "package-p1.private.json"));
const log = readFileSync(resolve(lab, "nsis-p2-verbose.log"));
assert.ok(
  log
    .toString(log[0] === 255 && log[1] === 254 ? "utf16le" : "utf8")
    .includes("Total size:"),
);
const result = JSON.parse(
  readFileSync(resolve(lab, "package-p1.private.json")),
);
const folder = resolve(lab, "electron-unpacked-p2"),
  installer = resolve(
    lab,
    "artifacts-1797573947590/Nexora-A4-electron-experimental-retry.exe",
  );
assert.equal(
  readFileSync(resolve(folder, "resources/app/main.cjs"), "utf8"),
  readFileSync(
    resolve(root, "experiments/desktop-a4/electron/main.cjs"),
    "utf8",
  ),
);
const files = walk(folder);
result.electron = {
  directory: relative(root, folder),
  files: files.length,
  unpackedBytes: files.reduce((sum, file) => sum + statSync(file).size, 0),
  installerPath: relative(root, installer),
  installerBytes: statSync(installer).size,
  installerSha256: createHash("sha256")
    .update(readFileSync(installer))
    .digest("hex"),
  installerExecuted: false,
  signed: false,
  compilerExitVerified: true,
};
result.tauri.directory = relative(root, resolve(lab, "tauri-unpacked"));
assert.deepEqual(
  readFileSync(resolve(lab, "tauri-unpacked/nexora-desktop-a4.exe")),
  readFileSync(resolve(lab, "tauri-target/release/nexora-desktop-a4.exe")),
);
writeFileSync(prior, JSON.stringify(result, null, 2));
console.log(JSON.stringify(result));
