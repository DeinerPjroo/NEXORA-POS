import { execFile } from "node:child_process";
import { promisify } from "node:util";
import { mkdirSync, existsSync, readFileSync, writeFileSync } from "node:fs";
import { resolve } from "node:path";
import { createHash } from "node:crypto";

const execute = promisify(execFile),
  folder = resolve(import.meta.dirname, "../../.runtime/a4/print-output");
mkdirSync(folder, { recursive: true });
let printerCache,
  printerCacheAt = 0,
  pendingPrinters;
export async function printers() {
  if (printerCache && Date.now() - printerCacheAt < 15000) return printerCache;
  if (!pendingPrinters)
    pendingPrinters = (async () => {
      const { stdout } = await execute(
        "powershell.exe",
        [
          "-NoProfile",
          "-NonInteractive",
          "-Command",
          "Get-CimInstance Win32_Printer | Select-Object Name,Default,PrinterStatus | ConvertTo-Json -Compress",
        ],
        { windowsHide: true, timeout: 15000 },
      );
      const rows = stdout.trim() ? JSON.parse(stdout) : [];
      printerCache = Array.isArray(rows) ? rows : [rows];
      printerCacheAt = Date.now();
      return printerCache;
    })().finally(() => (pendingPrinters = null));
  return pendingPrinters;
}
let jobTimes = [];
export function simulate(job) {
  if (
    !job ||
    Object.keys(job).sort().join(",") !== "key,kind,paper" ||
    ![58, 80].includes(job.paper) ||
    !["receipt", "kitchen", "drawer"].includes(job.kind) ||
    !/^([0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12})$/.test(
      job.key,
    )
  )
    throw Error("Closed print DTO rejected");
  const canonical = JSON.stringify({
      key: job.key,
      kind: job.kind,
      paper: job.paper,
    }),
    hash = createHash("sha256").update(canonical).digest("hex"),
    manifest = resolve(folder, job.key + ".json");
  if (existsSync(manifest)) {
    const previous = JSON.parse(readFileSync(manifest));
    if (previous.requestHash !== hash) throw Error("Print key conflict");
    return previous;
  }
  jobTimes = jobTimes.filter((time) => Date.now() - time < 60000);
  if (jobTimes.length >= 40) throw Error("Print laboratory rate limit");
  jobTimes.push(Date.now());
  // Fixed fictional receipt only. No order totals are calculated or replayed here.
  const text = `NEXORA POS - DEMOSTRACIÓN\nARCHIVO SIMULADO - NO IMPRESO\nPeña / piña / café\nPapel ${job.paper}mm · ${job.kind}\nMuestra visual, sin valor fiscal\n`;
  const init = Buffer.from([27, 64, 27, 116, 16]),
    raster = Buffer.from([
      29, 118, 48, 0, 1, 0, 8, 0, 129, 195, 165, 153, 153, 165, 195, 129,
    ]);
  const qr = Buffer.from("NEXORA_A4_SINTETICO"),
    qrStore = Buffer.concat([
      Buffer.from([29, 40, 107, qr.length + 3, 0, 49, 80, 48]),
      qr,
    ]),
    qrRender = Buffer.from([29, 40, 107, 3, 0, 49, 81, 48]);
  const payload =
    job.kind === "drawer"
      ? Buffer.from([27, 112, 0, 25, 250])
      : Buffer.concat([
          init,
          Buffer.from(text, "latin1"),
          raster,
          qrStore,
          qrRender,
          Buffer.from([10, 10, 29, 86, 0]),
        ]);
  writeFileSync(resolve(folder, job.key + ".escpos"), payload, { flag: "wx" });
  const result = {
    key: job.key,
    kind: job.kind,
    paper: job.paper,
    requestHash: hash,
    outputSha256: createHash("sha256").update(payload).digest("hex"),
    bytes: payload.length,
    state: "file_generated",
    osSpoolAcknowledged: false,
    physicalPrintVerified: false,
    createdAt: new Date().toISOString(),
  };
  writeFileSync(manifest, JSON.stringify(result, null, 2), { flag: "wx" });
  return result;
}
