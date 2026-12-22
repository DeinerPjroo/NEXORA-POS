import { parseArgs } from "node:util";
import { assertStorageBudget } from "./lib/storage-budget.mjs";
const { values } = parseArgs({
  options: {
    path: { type: "string" },
    operation: { type: "string" },
    bytes: { type: "string" },
    mode: { type: "string", default: "heavy" },
  },
});
try {
  console.log(
    JSON.stringify(
      assertStorageBudget(
        values.path,
        values.operation,
        Number(values.bytes),
        values.mode,
      ),
    ),
  );
} catch (error) {
  console.error(error.message);
  process.exitCode = 1;
}
