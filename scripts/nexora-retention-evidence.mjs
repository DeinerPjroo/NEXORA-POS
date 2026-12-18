// Managed synthetic routine evidence only. Existing unregistered evidence is never swept.
import {
  mkdirSync,
  readFileSync,
  writeFileSync,
  appendFileSync,
  readdirSync,
  lstatSync,
  realpathSync,
  unlinkSync,
  rmdirSync,
  existsSync,
} from "node:fs";
import { resolve, extname, join, dirname } from "node:path";
import { randomUUID, createHash } from "node:crypto";
import { parseArgs } from "node:util";
import { pathToFileURL } from "node:url";
export function eligibleEvidence(m, now, alive) {
  return (
    m.purpose === "routine-synthetic-evidence" &&
    m.state === "closed" &&
    m.protected === false &&
    m.investigationActive === false &&
    Number.isFinite(Date.parse(m.closedAt)) &&
    now - Date.parse(m.closedAt) >= 7 * 86400000 &&
    !alive
  );
}
export function safeEvidenceFile(name) {
  return (
    [
      ".png",
      ".jpg",
      ".webp",
      ".webm",
      ".mp4",
      ".log",
      ".txt",
      ".html",
      ".json",
    ].includes(extname(name).toLowerCase()) &&
    !/private|credential|secret|token|backup|comprobante/i.test(name)
  );
}
export function runEvidence(argv) {
  const command = argv[0],
    { values } = parseArgs({
      args: argv.slice(1),
      options: {
        id: { type: "string" },
        producer: { type: "string" },
        pid: { type: "string" },
        routine: { type: "boolean" },
        apply: { type: "boolean" },
      },
    });
  const root = resolve(import.meta.dirname, ".."),
    base = join(root, ".runtime/retention-evidence");
  const sha = (path) =>
    createHash("sha256").update(readFileSync(path)).digest("hex");
  const alive = (pid) => {
    if (!Number.isInteger(pid) || pid <= 0) return true;
    try {
      process.kill(pid, 0);
      return true;
    } catch (e) {
      return e.code !== "ESRCH";
    }
  };
  if (command === "register") {
    const producer = resolve(root, values.producer ?? "");
    if (
      !producer.startsWith(root + "\\scripts\\") &&
      !producer.startsWith(root + "\\frontend\\e2e\\")
    )
      throw Error("Producer outside approved source roots");
    const pid = Number(values.pid);
    if (!Number.isInteger(pid) || pid < 1 || !existsSync(producer))
      throw Error("Known producer PID/source required");
    const id = randomUUID(),
      folder = join(base, id);
    mkdirSync(join(folder, "files"), { recursive: true });
    writeFileSync(
      join(folder, "manifest.private.json"),
      JSON.stringify(
        {
          id,
          purpose: "routine-synthetic-evidence",
          state: "open",
          producer,
          producerHash: sha(producer),
          producerPid: pid,
          protected: values.routine !== true,
          investigationActive: false,
          createdAt: new Date().toISOString(),
        },
        null,
        2,
      ),
    );
    return { id, output: join(folder, "files") };
  }
  if (
    !["close", "clean"].includes(command) ||
    !/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/.test(
      values.id ?? "",
    )
  )
    throw Error("Explicit registered UUID required");
  const folder = join(base, values.id),
    file = join(folder, "manifest.private.json");
  if (realpathSync(folder) !== folder || lstatSync(folder).isSymbolicLink())
    throw Error("Redirected root rejected");
  const m = JSON.parse(readFileSync(file));
  if (m.id !== values.id) throw Error("Manifest identity mismatch");
  if (command === "close") {
    if (m.state === "closed") return { closed: true, id: m.id, replay: true };
    if (m.state !== "open") throw Error("Cannot reopen retired evidence");
    if (alive(m.producerPid)) throw Error("Producer still active");
    m.state = "closed";
    m.closedAt = new Date().toISOString();
    writeFileSync(file, JSON.stringify(m, null, 2));
    return { closed: true, id: m.id };
  }
  if (
    !eligibleEvidence(m, Date.now(), alive(m.producerPid)) ||
    !existsSync(m.producer) ||
    sha(m.producer) !== m.producerHash
  )
    throw Error(
      "Evidence protected, active, younger than7days or no longer reproducible",
    );
  const output = join(folder, "files"),
    files = [],
    dirs = [];
  const walk = (dir) => {
    if (realpathSync(dir) !== dir || lstatSync(dir).isSymbolicLink())
      throw Error("Reparse rejected");
    for (const entry of readdirSync(dir)) {
      const path = join(dir, entry),
        s = lstatSync(path);
      if (s.isSymbolicLink()) throw Error("Link rejected");
      if (s.isDirectory()) walk(path);
      else {
        if (!safeEvidenceFile(entry))
          throw Error("Unexpected/sensitive evidence file; preserve");
        files.push({ path, bytes: s.size, modified: s.mtimeMs });
      }
    }
    dirs.push(dir);
  };
  walk(output);
  if (!values.apply)
    return {
      dryRun: true,
      id: m.id,
      files: files.length,
      bytes: files.reduce((n, x) => n + x.bytes, 0),
    };
  mkdirSync(base, { recursive: true });
  for (const f of files) {
    if (!f.path.startsWith(output + "\\"))
      throw Error("Path escaped managed output");
    const current = lstatSync(f.path);
    if (
      realpathSync(dirname(f.path)) !== dirname(f.path) ||
      realpathSync(f.path) !== f.path ||
      current.isSymbolicLink() ||
      current.size !== f.bytes ||
      current.mtimeMs !== f.modified
    )
      throw Error("Evidence changed; preserve");
    unlinkSync(f.path);
    appendFileSync(
      join(base, "deletions.private.jsonl"),
      JSON.stringify({
        id: m.id,
        action: "file_deleted",
        ...f,
        at: new Date().toISOString(),
      }) + "\n",
    );
  }
  for (const dir of dirs) rmdirSync(dir);
  m.state = "retired";
  m.retiredAt = new Date().toISOString();
  writeFileSync(file, JSON.stringify(m, null, 2));
  return { retired: true, id: m.id, files: files.length };
}
if (
  process.argv[1] &&
  import.meta.url === pathToFileURL(resolve(process.argv[1])).href
) {
  try {
    console.log(JSON.stringify(runEvidence(process.argv.slice(2))));
  } catch (e) {
    console.error(e.message);
    process.exitCode = 1;
  }
}
