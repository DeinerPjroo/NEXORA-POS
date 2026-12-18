import {
  cpSync,
  mkdirSync,
  readFileSync,
  writeFileSync,
  existsSync,
  symlinkSync,
} from "node:fs";
import { resolve } from "node:path";
import { randomBytes } from "node:crypto";
import { pathToFileURL } from "node:url";
import { assertStorageBudget } from "../../scripts/lib/storage-budget.mjs";

const root = resolve(import.meta.dirname, "../..");
const lab = resolve(root, ".runtime/a4");
assertStorageBudget(root, "experimental-client-preparation", 1024 ** 3);
mkdirSync(lab, { recursive: true });
const credentialFile = resolve(lab, "application.private.json");
if (!existsSync(credentialFile))
  writeFileSync(
    credentialFile,
    JSON.stringify({
      key: `base64:${randomBytes(32).toString("base64")}`,
      email: "desktop-a4@example.test",
      password: randomBytes(24).toString("hex"),
    }),
    { flag: "wx" },
  );
const credentials = JSON.parse(readFileSync(credentialFile));
const client = resolve(lab, "client");
mkdirSync(client, { recursive: true });
if (!existsSync(resolve(client, "node_modules")))
  symlinkSync(
    resolve(root, "frontend/node_modules"),
    resolve(client, "node_modules"),
    "junction",
  );
for (const path of ["src", "public", "index.html"])
  cpSync(resolve(root, "frontend", path), resolve(client, path), {
    recursive: true,
  });
const dependencies = Object.keys(
  JSON.parse(readFileSync(resolve(root, "frontend/package.json"))).dependencies,
);
const aliases = Object.fromEntries(
  dependencies.map((name) => [
    name,
    resolve(root, "frontend/node_modules", name),
  ]),
);
writeFileSync(
  resolve(lab, "vite.config.mjs"),
  `import { defineConfig } from ${JSON.stringify(pathToFileURL(resolve(root, "frontend/node_modules/vite/dist/node/index.js")).href)};
import react from ${JSON.stringify(pathToFileURL(resolve(root, "frontend/node_modules/@vitejs/plugin-react/dist/index.js")).href)};
import tailwind from ${JSON.stringify(pathToFileURL(resolve(root, "frontend/node_modules/@tailwindcss/vite/dist/index.mjs")).href)};
export default defineConfig({root:${JSON.stringify(client)},cacheDir:${JSON.stringify(resolve(lab, "vite-cache"))},plugins:[react(),tailwind()],resolve:{alias:${JSON.stringify(aliases)}},build:{outDir:${JSON.stringify(resolve(lab, "web"))},emptyOutDir:false}});
`,
);
const env = {
  APP_ENV: "local",
  APP_DEBUG: "false",
  APP_KEY: credentials.key,
  APP_URL: "http://127.0.0.1:8024",
  FRONTEND_URL: "http://127.0.0.1:5204",
  DB_CONNECTION: "sqlite",
  DB_DATABASE: resolve(lab, "data.sqlite"),
  DB_URL: "",
  SESSION_DRIVER: "database",
  SESSION_DOMAIN: "null",
  SESSION_SECURE_COOKIE: "false",
  SANCTUM_STATEFUL_DOMAINS: "127.0.0.1:5204,127.0.0.1:8024",
  CACHE_STORE: "array",
  BROADCAST_CONNECTION: "null",
  MAIL_MAILER: "array",
  QUEUE_CONNECTION: "sync",
  BCRYPT_ROUNDS: "4",
  PAYMENT_EVIDENCE_ROOT: resolve(lab, "evidence"),
  SUPPORT_ATTACHMENT_ROOT: resolve(lab, "support"),
  CATALOG_MEDIA_ROOT: resolve(lab, "catalog"),
};
writeFileSync(
  resolve(lab, "server-env.private.json"),
  JSON.stringify(env, null, 2),
);
mkdirSync(resolve(lab, "cache"), { recursive: true });
Object.assign(env, {
  APP_CONFIG_CACHE: resolve(lab, "cache/config.php"),
  APP_ROUTES_CACHE: resolve(lab, "cache/routes.php"),
  APP_EVENTS_CACHE: resolve(lab, "cache/events.php"),
  SESSION_COOKIE: "nexora_a4_session",
});
writeFileSync(
  resolve(lab, "server-env.private.json"),
  JSON.stringify(env, null, 2),
);
if (!existsSync(env.DB_DATABASE))
  writeFileSync(env.DB_DATABASE, "", { flag: "wx" });
console.log(
  "Isolated source snapshot, credentials and SQLite prepared; no operational source changed.",
);
