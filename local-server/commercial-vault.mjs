import { assertSupervised } from "../scripts/lib/b4-supervision.mjs";
import {
  readFileSync,
  writeFileSync,
  mkdirSync,
  existsSync,
  readdirSync,
  openSync,
  closeSync,
  fsyncSync,
  renameSync,
  unlinkSync,
} from "node:fs";
import { resolve } from "node:path";
import {
  generateKeyPairSync,
  createPrivateKey,
  createPublicKey,
  createHash,
  sign,
  randomUUID,
} from "node:crypto";
import { windowsVault } from "./tls.mjs";
import {
  installation,
  fixtureLease,
  validateEnvironment,
} from "./contract.mjs";

if (process.env.NEXORA_B4_INTEGRATED === "6-B4")
  assertSupervised("commercial-vault");
// Private owner-console bridge; never returns private signing material.
const [path, action] = process.argv.slice(2);
const { root, p } = installation(path);
if (!p.commercialExperiment) throw Error("Commercial profile required");
const env = JSON.parse(
  readFileSync(resolve(root, "environment.private.json"), "utf8"),
);
validateEnvironment(p, env);
fixtureLease(p, env);
const input = JSON.parse(readFileSync(0, "utf8"));
const dir = resolve(root, "commercial");
mkdirSync(dir, { recursive: true });
const lock = resolve(dir, "vault.lock");
const fd = openSync(lock, "wx");
function publish(path, data) {
  const tmp = path + "." + randomUUID() + ".pending";
  const h = openSync(tmp, "wx");
  try {
    writeFileSync(h, windowsVault.seal(Buffer.from(JSON.stringify(data))));
    fsyncSync(h);
  } finally {
    closeSync(h);
  }
  renameSync(tmp, path);
}
const read = (file) =>
  JSON.parse(windowsVault.open(readFileSync(file)).toString("utf8"));
const identityPath = resolve(dir, "identity.dpapi");
const hash = (s) => createHash("sha256").update(s).digest("hex");
try {
  if (action === "initialize") {
    if (
      existsSync(identityPath) ||
      readdirSync(dir).some((n) => n.endsWith(".dpapi"))
    )
      throw Error("Identity exists or recovery required");
    const pair = generateKeyPairSync("ed25519");
    const publicRaw = pair.publicKey
      .export({ type: "spki", format: "der" })
      .subarray(-32)
      .toString("base64url");
    publish(identityPath, {
      installation: p.installation,
      public_key: publicRaw,
      private_key: pair.privateKey
        .export({ type: "pkcs8", format: "der" })
        .toString("base64"),
      floor: 0,
      anchor: null,
    });
  }
  const identity = read(identityPath);
  if (identity.installation !== p.installation)
    throw Error("Identity substitution");
  const privateKey = createPrivateKey({
    key: Buffer.from(identity.private_key, "base64"),
    format: "der",
    type: "pkcs8",
  });
  if (
    createPublicKey(privateKey)
      .export({ type: "spki", format: "der" })
      .subarray(-32)
      .toString("base64url") !== identity.public_key
  )
    throw Error("Local key mismatch");
  const journals = readdirSync(dir).filter((n) =>
    /^trust-[1-9][0-9]*-[a-f0-9]{64}\.dpapi$/.test(n),
  );
  let current = null;
  for (const name of journals) {
    const s = read(resolve(dir, name));
    if (
      name !== `trust-${s.revision}-${hash(s.bundle)}.dpapi` ||
      s.installation !== p.installation
    )
      throw Error("Trust journal altered");
    if (!current || s.revision > current.revision) current = s;
    else if (
      s.revision === current.revision &&
      hash(s.bundle) !== hash(current.bundle)
    )
      throw Error("Trust conflict");
  }
  if (
    identity.floor > 0 &&
    (!current ||
      current.revision < identity.floor ||
      JSON.stringify(identity.anchor) !== JSON.stringify(current.anchor))
  )
    throw Error("Trust journal missing or rollback");
  let result = {
    installation_uuid: p.installation,
    receipt_public: identity.public_key,
    manifest_floor: identity.manifest_floor ?? 0,
    manifest_digest: identity.manifest_digest ?? null,
  };
  if (action === "trust") {
    const s = input.state;
    if (
      s.installation !== p.installation ||
      s.binding.installation_uuid !== p.installation ||
      !Number.isSafeInteger(s.revision) ||
      s.revision < 1
    )
      throw Error("Trust scope invalid");
    if (
      identity.anchor &&
      JSON.stringify(identity.anchor) !== JSON.stringify(s.anchor)
    )
      throw Error("Root/binding change requires explicit recovery");
    if (
      current &&
      (s.revision < current.revision ||
        (s.revision === current.revision &&
          hash(s.bundle) !== hash(current.bundle)))
    )
      throw Error("Trust rollback/conflict");
    const file = resolve(dir, `trust-${s.revision}-${hash(s.bundle)}.dpapi`);
    if (!existsSync(file)) publish(file, s);
    identity.anchor = s.anchor;
    identity.floor = s.revision;
    publish(identityPath, identity);
    current = s;
  }
  if (action === "sign") {
    if (typeof input.message !== "string" || input.message.length > 100000)
      throw Error("Invalid receipt");
    const [h, b, ...rest] = input.message.split(".");
    if (rest.length) throw Error("Invalid receipt");
    const header = JSON.parse(Buffer.from(h, "base64url"));
    const body = JSON.parse(Buffer.from(b, "base64url"));
    if (
      header.alg !== "Ed25519" ||
      header.kid !== p.installation ||
      ![
        "nexora-offline-receipt+jws",
        "nexora-offline-enrollment-proof+jws",
      ].includes(header.typ) ||
      body.installation_uuid !== p.installation ||
      !current
    )
      throw Error("Signing purpose or binding rejected");
    if (
      header.typ === "nexora-offline-receipt+jws" &&
      (body.tenant_uuid !== current.binding.tenant_uuid ||
        body.branch_uuid !== current.binding.branch_uuid ||
        body.license_uuid !== current.binding.license_uuid)
    )
      throw Error("Receipt identity mismatch");
    if (header.typ === "nexora-offline-receipt+jws") {
      if (
        body.schema_version !== 2 ||
        !Number.isSafeInteger(body.manifest_revision) ||
        body.manifest_revision < 1 ||
        !/^[a-f0-9]{64}$/.test(body.digest) ||
        body.manifest_revision < (identity.manifest_floor ?? 0) ||
        (body.manifest_revision === identity.manifest_floor &&
          body.digest !== identity.manifest_digest)
      )
        throw Error("Receipt rollback/conflict");
      identity.manifest_floor = body.manifest_revision;
      identity.manifest_digest = body.digest;
      publish(identityPath, identity);
    }
    if (
      header.typ === "nexora-offline-enrollment-proof+jws" &&
      body.authorization_digest !== current.authorization_digest
    )
      throw Error("Proof mismatch");
    result = {
      compact:
        input.message +
        "." +
        sign(null, Buffer.from(input.message), privateKey).toString(
          "base64url",
        ),
    };
  } else if (!["initialize", "status", "trust"].includes(action))
    throw Error("Unknown private commercial command");
  else result = { ...result, trust: current };
  process.stdout.write(JSON.stringify(result));
} finally {
  closeSync(fd);
  unlinkSync(lock);
}
