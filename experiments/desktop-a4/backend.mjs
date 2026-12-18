import { readFileSync, writeFileSync, existsSync } from "node:fs";
import { resolve } from "node:path";
import { spawnSync, spawn } from "node:child_process";

const root = resolve(import.meta.dirname, "../.."),
  lab = resolve(root, ".runtime/a4");
const env = {
  ...process.env,
  ...JSON.parse(readFileSync(resolve(lab, "server-env.private.json"))),
};
if (
  env.DB_CONNECTION !== "sqlite" ||
  env.DB_DATABASE !== resolve(lab, "data.sqlite") ||
  env.DB_URL
)
  throw Error("Lab identity rejected");
const run = (args) => {
  const p = spawnSync("C:/xampp/php/php.exe", args, {
    cwd: resolve(root, "backend"),
    env,
    stdio: "inherit",
    windowsHide: true,
  });
  if (p.status !== 0) process.exit(p.status ?? 1);
};
if (!existsSync(resolve(lab, "migrated"))) {
  run(["artisan", "migrate", "--seed", "--force", "--no-interaction"]);
  writeFileSync(resolve(lab, "migrated"), "normal migration completed");
}
run([resolve(root, "experiments/desktop-a4/seed.php")]);
const child = spawn(
  "C:/xampp/php/php.exe",
  ["artisan", "serve", "--host=127.0.0.1", "--port=8024", "--no-reload"],
  { cwd: resolve(root, "backend"), env, stdio: "inherit", windowsHide: true },
);
child.on("exit", (c) => process.exit(c ?? 0));
for (const signal of ["SIGINT", "SIGTERM"])
  process.on(signal, () => child.kill());
