import { request } from "node:https";
import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import {
  installation,
  fixtureLease,
  validateEnvironment,
} from "./contract.mjs";
const { root, p } = installation(process.argv[2]);
const env = JSON.parse(readFileSync(resolve(root, "environment.private.json")));
validateEnvironment(p, env);
fixtureLease(p, env);
await new Promise((yes, no) => {
  const q = request(
    `https://127.0.0.1:${p.network.port}/_nexora/ready`,
    { ca: readFileSync(resolve(root, "tls/ca.pem")) },
    (r) => {
      r.resume();
      r.on("end", () =>
        r.statusCode === 200 ? yes() : no(Error("HTTPS unavailable")),
      );
    },
  );
  q.on("error", no);
  q.setTimeout(10000, () => q.destroy(Error("TLS probe timed out")));
  q.end();
});
console.log(JSON.stringify({ tls: true }));
