import "reflect-metadata";
import * as x509 from "@peculiar/x509";
import {
  randomBytes,
  createHash,
  createPrivateKey,
  X509Certificate,
} from "node:crypto";
import {
  readFileSync,
  writeFileSync,
  mkdirSync,
  existsSync,
  renameSync,
} from "node:fs";
import { resolve } from "node:path";
import { execFileSync } from "node:child_process";
const algorithm = { name: "ECDSA", namedCurve: "P-256", hash: "SHA-256" };
function dpapi(mode, bytes) {
  return Buffer.from(
    execFileSync(
      "C:/Windows/System32/WindowsPowerShell/v1.0/powershell.exe",
      [
        "-NoProfile",
        "-File",
        resolve(import.meta.dirname, "vault.ps1"),
        "-Mode",
        mode,
      ],
      {
        input: Buffer.from(bytes).toString("base64"),
        windowsHide: true,
        encoding: "utf8",
        stdio: ["pipe", "pipe", "pipe"],
      },
    ).trim(),
    "base64",
  );
}
export const windowsVault = {
  seal: (b) => dpapi("protect", b),
  open: (b) => dpapi("unprotect", b),
};
const serial = () => "01" + randomBytes(15).toString("hex");
const exportKey = async (key) =>
  Buffer.from(await crypto.subtle.exportKey("pkcs8", key));
const importKey = (der) =>
  crypto.subtle.importKey("pkcs8", der, algorithm, false, ["sign"]);
export async function provisionTLS(
  root,
  profile,
  addresses,
  {
    vault = windowsVault,
    now = new Date(),
    leafDays = 14,
    renewRevoked = false,
  } = {},
) {
  const dir = resolve(root, "tls");
  mkdirSync(dir, { recursive: true });
  let ca, caKey, secrets, state;
  if (existsSync(resolve(dir, "state.private.json"))) {
    state = JSON.parse(
      readFileSync(resolve(dir, "state.private.json"), "utf8"),
    );
    secrets = JSON.parse(
      vault.open(readFileSync(resolve(dir, state.keyFile))).toString(),
    );
    ca = new x509.X509Certificate(readFileSync(resolve(dir, "ca.pem"), "utf8"));
    caKey = await importKey(Buffer.from(secrets.ca, "base64"));
    if (
      state.installation !== profile.installation ||
      state.caRevoked ||
      ca.notAfter.getTime() <= now.getTime()
    )
      throw Error(
        "CA identity expired/revoked; explicit trust replacement required",
      );
  } else {
    if (existsSync(resolve(dir, "ca.pem")))
      throw Error("Partial CA preserved; review before provisioning");
    const keys = await crypto.subtle.generateKey(algorithm, true, [
      "sign",
      "verify",
    ]);
    caKey = keys.privateKey;
    ca = await x509.X509CertificateGenerator.createSelfSigned({
      serialNumber: serial(),
      name: `CN=Nexora ${profile.installation} Root`,
      notBefore: new Date(now.getTime() - 60000),
      notAfter: new Date(now.getTime() + 365 * 86400000),
      signingAlgorithm: algorithm,
      keys,
      extensions: [
        new x509.BasicConstraintsExtension(true, 0, true),
        new x509.KeyUsagesExtension(
          x509.KeyUsageFlags.keyCertSign | x509.KeyUsageFlags.cRLSign,
          true,
        ),
        await x509.SubjectKeyIdentifierExtension.create(keys.publicKey),
      ],
    });
    secrets = { ca: (await exportKey(caKey)).toString("base64") };
    state = {
      installation: profile.installation,
      revoked: [],
      generation: 0,
      caRevoked: false,
    };
    writeFileSync(resolve(dir, "ca.pem"), ca.toString("pem"));
    writeFileSync(resolve(dir, "ca.cer"), Buffer.from(ca.rawData));
  }
  const dns = `nexora-${profile.installation}.local`,
    set = [...addresses].sort();
  const old = existsSync(resolve(dir, "server.pem"))
    ? new x509.X509Certificate(
        readFileSync(resolve(dir, state.serverFile), "utf8"),
      )
    : null;
  if (
    old &&
    !state.leafRevoked &&
    JSON.stringify(state.addresses) === JSON.stringify(set) &&
    old.notAfter.getTime() - now.getTime() > 3 * 86400000
  ) {
    return loadTLS(root, { vault, now });
  }
  if (state.leafRevoked && !renewRevoked)
    throw Error("Leaf certificate revoked; renew explicitly before restart");
  state.leafRevoked = false;
  if (old && !state.revoked.some((v) => v.serialNumber === old.serialNumber))
    state.revoked.push({
      serialNumber: old.serialNumber,
      revocationDate: now.toISOString(),
    });
  const keys = await crypto.subtle.generateKey(algorithm, true, [
    "sign",
    "verify",
  ]);
  const leaf = await x509.X509CertificateGenerator.create({
    serialNumber: serial(),
    subject: `CN=${dns}`,
    issuer: ca.subject,
    notBefore: new Date(now.getTime() - 60000),
    notAfter: new Date(
      Math.min(ca.notAfter.getTime(), now.getTime() + leafDays * 86400000),
    ),
    publicKey: keys.publicKey,
    signingKey: caKey,
    signingAlgorithm: algorithm,
    extensions: [
      new x509.BasicConstraintsExtension(false, undefined, true),
      new x509.KeyUsagesExtension(x509.KeyUsageFlags.digitalSignature, true),
      new x509.ExtendedKeyUsageExtension([x509.ExtendedKeyUsage.serverAuth]),
      new x509.SubjectAlternativeNameExtension([
        { type: "dns", value: dns },
        ...set.map((value) => ({ type: "ip", value })),
      ]),
      await x509.SubjectKeyIdentifierExtension.create(keys.publicKey),
      await x509.AuthorityKeyIdentifierExtension.create(ca),
    ],
  });
  secrets.server = (await exportKey(keys.privateKey)).toString("base64");
  state.addresses = set;
  state.serial = leaf.serialNumber;
  state.expiresAt = leaf.notAfter.toISOString();
  state.generation++;
  const crl = await x509.X509CrlGenerator.create({
    issuer: ca.subject,
    thisUpdate: now,
    nextUpdate: new Date(now.getTime() + 14 * 86400000),
    signingAlgorithm: algorithm,
    signingKey: caKey,
    entries: state.revoked.map((v) => ({
      serialNumber: v.serialNumber,
      revocationDate: new Date(v.revocationDate),
    })),
  });
  const stamp = state.generation;
  state.keyFile = `keys-${stamp}.dpapi`;
  state.serverFile = `server-${stamp}.pem`;
  writeFileSync(resolve(dir, `server-${stamp}.pem`), leaf.toString("pem"));
  writeFileSync(resolve(dir, "server.pem"), leaf.toString("pem"));
  writeFileSync(
    resolve(dir, "revocations.pem"),
    x509.PemConverter.encode(crl.rawData, "X509 CRL"),
  );
  writeFileSync(
    resolve(dir, state.keyFile),
    vault.seal(Buffer.from(JSON.stringify(secrets))),
  );
  writeFileSync(resolve(dir, "state.private.json.new"), JSON.stringify(state));
  renameSync(
    resolve(dir, "state.private.json.new"),
    resolve(dir, "state.private.json"),
  );
  return loadTLS(root, { vault, now });
}
export function loadTLS(root, { vault = windowsVault, now = new Date() } = {}) {
  const dir = resolve(root, "tls"),
    state = JSON.parse(
      readFileSync(resolve(dir, "state.private.json"), "utf8"),
    );
  const cert = readFileSync(resolve(dir, state.serverFile)),
    ca = readFileSync(resolve(dir, "ca.pem"));
  if (state.caRevoked || state.leafRevoked || new Date(state.expiresAt) <= now)
    throw Error("Certificate expired or revoked");
  const secrets = JSON.parse(
    vault.open(readFileSync(resolve(dir, state.keyFile))).toString(),
  );
  return {
    cert,
    key: createPrivateKey({
      key: Buffer.from(secrets.server, "base64"),
      format: "der",
      type: "pkcs8",
    }).export({ format: "pem", type: "pkcs8" }),
    ca,
    crl: readFileSync(resolve(dir, "revocations.pem")),
    fingerprint: new X509Certificate(ca).fingerprint256,
    ...state,
  };
}
export async function revokeTLS(
  root,
  { vault = windowsVault, ca = false } = {},
) {
  const dir = resolve(root, "tls"),
    s = JSON.parse(readFileSync(resolve(dir, "state.private.json"), "utf8"));
  const secrets = JSON.parse(
    vault.open(readFileSync(resolve(dir, s.keyFile))).toString(),
  );
  if (!s.revoked.some((v) => v.serialNumber === s.serial))
    s.revoked.push({
      serialNumber: s.serial,
      revocationDate: new Date().toISOString(),
    });
  s.leafRevoked = true;
  s.caRevoked = ca;
  const cert = new x509.X509Certificate(
    readFileSync(resolve(dir, "ca.pem"), "utf8"),
  );
  const crl = await x509.X509CrlGenerator.create({
    issuer: cert.subject,
    thisUpdate: new Date(),
    nextUpdate: new Date(Date.now() + 14 * 86400000),
    signingAlgorithm: algorithm,
    signingKey: await importKey(Buffer.from(secrets.ca, "base64")),
    entries: s.revoked.map((e) => ({
      serialNumber: e.serialNumber,
      revocationDate: new Date(e.revocationDate),
    })),
  });
  writeFileSync(
    resolve(dir, "revocations.pem"),
    x509.PemConverter.encode(crl.rawData, "X509 CRL"),
  );
  writeFileSync(resolve(dir, "state.private.json"), JSON.stringify(s));
}
