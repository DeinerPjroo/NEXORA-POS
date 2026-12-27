import { loadTLS } from "./tls.mjs";
import { installation, fixtureLease } from "./contract.mjs";
import { readFileSync, writeFileSync, realpathSync } from "node:fs";
import { resolve } from "node:path";
const { root, p } = installation(process.argv[2]);
const env = JSON.parse(
  readFileSync(resolve(root, "environment.private.json"), "utf8"),
);
const lease = fixtureLease(p, env);
if (!p.commercialExperiment || lease.filter !== "LocalCommercialRuntimeTest")
  throw Error("Only registered B4 exchange");
const dir = realpathSync(process.argv[3]);
if (!/b4-exchange-[a-f0-9]{16}$/.test(dir))
  throw Error("Private exchange directory required");
const tls = loadTLS(root);
writeFileSync(
  resolve(dir, "cloud-tls.private.json"),
  JSON.stringify({ key: tls.key.toString(), cert: tls.cert.toString() }),
  { flag: "wx" },
);
console.log(JSON.stringify({ exported_to_private_coordinator: true }));
