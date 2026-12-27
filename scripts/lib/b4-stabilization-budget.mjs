import { readFileSync, statfsSync, appendFileSync } from "node:fs";
import { resolve } from "node:path";
const root = resolve(import.meta.dirname, "../..");
export function b4Budget(stage, forecast = 0) {
  const file = resolve(
    root,
    ".runtime/b4-final-20261226/budget-and-browser.json",
  );
  const b = JSON.parse(readFileSync(file, "utf8").replace(/^\uFEFF/, ""));
  const fs = statfsSync(root),
    free = fs.bavail * fs.bsize;
  const consumed = Math.max(
    b.budget_anchor_free_bytes - free,
    (b.continuation_owned_allocated_bytes ?? 0) +
      (b.continuation_anchor_free_bytes ?? free) -
      free,
  );
  const allowed =
    free - forecast >= b.minimum_free_bytes &&
    consumed + forecast <= b.maximum_additional_bytes;
  appendFileSync(
    resolve(root, ".runtime/b4-final-20261226/storage-observations.jsonl"),
    JSON.stringify({
      at: new Date().toISOString(),
      stage,
      free,
      forecast,
      allowed,
    }) + "\n",
  );
  if (!allowed)
    throw Error(
      `B4 storage stop: ${stage}, free=${free}, forecast=${forecast}`,
    );
  return free;
}
if (process.argv[1] === import.meta.filename)
  b4Budget(process.argv[2] ?? "preflight", Number(process.argv[3] ?? 0));
