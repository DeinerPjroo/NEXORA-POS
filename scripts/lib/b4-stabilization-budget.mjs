import { attempt10Budget } from "./b4-attempt10.mjs";
import { assertSupervised } from "./b4-supervision.mjs";
import { readFileSync, statfsSync, appendFileSync } from "node:fs";
import { resolve } from "node:path";
const root = resolve(import.meta.dirname, "../..");
export function b4Budget(stage, forecast = 0) {
  const active = assertSupervised("budget:" + stage);
  if (active.attempt === 10) return attempt10Budget(stage, forecast).free;
  const file = resolve(
    root,
    ".runtime/b4-final-20261226/budget-and-browser.json",
  );
  const b = JSON.parse(readFileSync(file, "utf8").replace(/^\uFEFF/, ""));
  if (
    b.maximum_additional_bytes !== 2147483648 ||
    b.minimum_free_bytes !== 8589934592
  )
    throw Error("B4 fixed storage limits changed");
  const fs = statfsSync(root),
    free = fs.bavail * fs.bsize;
  const consumed = Math.max(
    b.supervision_consumption_floor_bytes,
    b.supervision_consumption_floor_bytes +
      Math.max(0, b.supervision_anchor_free_bytes - free),
    b.retained_consumption_floor_bytes ?? 0,
    (b.attempt8_consumption_floor_bytes ?? 0) +
      Math.max(0, (b.attempt8_anchor_free_bytes ?? free) - free),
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
      supervision_id: active.id,
      attempt: active.attempt,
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
