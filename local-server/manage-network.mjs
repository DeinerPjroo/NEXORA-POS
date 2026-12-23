import {
  readFileSync,
  writeFileSync,
  existsSync,
  appendFileSync,
} from "node:fs";
import { resolve } from "node:path";
import { installation, fixtureLease, validateProfile } from "./contract.mjs";
import { selectAddresses } from "./network.mjs";
import { provisionTLS, revokeTLS } from "./tls.mjs";

// Owner-only private files are ACL-protected by the existing installer.
const [action, path, ...names] = process.argv.slice(2);
if (!["renew", "revoke", "revoke-ca", "interfaces"].includes(action))
  throw Error(
    "Use renew|revoke|revoke-ca|interfaces installation [interface names]",
  );
const { root, p } = installation(path);
if (!p.network) throw Error("Installation has no approved LAN profile");
if (existsSync(resolve(root, "supervisor.lock")))
  throw Error(
    "Stop and verify the supervisor before changing TLS or interfaces",
  );
const env = JSON.parse(
  readFileSync(resolve(root, "environment.private.json"), "utf8"),
);
fixtureLease(p, env);
if (action === "interfaces") {
  if (!names.length) throw Error("Choose explicit OS interface names");
  p.network.interfaces = names;
  validateProfile(p);
  selectAddresses(p.network);
}
if (action === "revoke" || action === "revoke-ca")
  await revokeTLS(root, { ca: action === "revoke-ca" });
else {
  const addresses = [...new Set(["127.0.0.1", ...selectAddresses(p.network)])];
  const tls = await provisionTLS(root, p, addresses, {
    renewRevoked: action === "renew",
  });
  env.FRONTEND_URL =
    "https://" +
    (addresses.find((a) => a !== "127.0.0.1") ?? "127.0.0.1") +
    ":" +
    p.network.port;
  env.APP_URL = env.FRONTEND_URL;
  env.SANCTUM_STATEFUL_DOMAINS = addresses
    .map((ip) => ip + ":" + p.network.port)
    .join(",");
  writeFileSync(resolve(root, "environment.private.json"), JSON.stringify(env));
  writeFileSync(resolve(root, "profile.private.json"), JSON.stringify(p));
  console.log(
    JSON.stringify({
      installation: p.installation,
      url: env.FRONTEND_URL,
      fingerprint: tls.fingerprint,
      expiresAt: tls.expiresAt,
    }),
  );
}
appendFileSync(
  resolve(root, "network-owner-events.private.jsonl"),
  JSON.stringify({
    action,
    installation: p.installation,
    at: new Date().toISOString(),
  }) + "\n",
);
