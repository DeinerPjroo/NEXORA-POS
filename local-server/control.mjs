import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { installation } from "./contract.mjs";
const [action, path] = process.argv.slice(2);
if (!["status", "stop"].includes(action))
  throw Error("Use status|stop installation");
const { root, p } = installation(path);
const response = await fetch(`http://127.0.0.1:${p.control}/${action}`, {
  method: action === "stop" ? "POST" : "GET",
  headers: {
    Authorization:
      "Bearer " + readFileSync(resolve(root, "control-token.private"), "utf8"),
  },
  signal: AbortSignal.timeout(5000),
});
if (!response.ok) throw Error("Control refused");
console.log(
  action === "status"
    ? await response.text()
    : "Orderly drain requested; SQL managed separately and retained",
);
