import { readFileSync, writeFileSync, existsSync } from "node:fs";
import { resolve } from "node:path";
import { pathToFileURL } from "node:url";
import assert from "node:assert/strict";

export const root = resolve(import.meta.dirname, "../.."),
  lab = resolve(root, ".runtime/a4");
export const { _electron, chromium } = await import(
  pathToFileURL(
    resolve(root, "frontend/node_modules/playwright-core/index.mjs"),
  ).href
);
export function packageDirectory(engine) {
  const manifest = JSON.parse(
    readFileSync(resolve(lab, "package-results.private.json")),
  );
  const folder = resolve(
    root,
    manifest[engine].directory ?? `.runtime/a4/${engine}-unpacked`,
  );
  if (!folder.startsWith(lab + "\\")) throw Error("Package outside laboratory");
  return folder;
}
export async function launchElectron() {
  const env = { ...process.env, NEXORA_A4_SHOW: "0", NEXORA_A4_LAB_ROOT: lab };
  delete env.ELECTRON_RUN_AS_NODE;
  const packaged = env.NEXORA_A4_PACKAGED === "1";
  return _electron.launch({
    executablePath: packaged
      ? resolve(packageDirectory("electron"), "electron.exe")
      : resolve(lab, "tooling/node_modules/electron/dist/electron.exe"),
    args: packaged
      ? []
      : [resolve(root, "experiments/desktop-a4/electron/main.cjs")],
    env,
    timeout: 45000,
  });
}
export async function api(page, path, method = "GET", body) {
  return page.evaluate(
    async ({ path, method, body }) => {
      if (method !== "GET")
        await fetch("/sanctum/csrf-cookie", { credentials: "include" });
      const token = document.cookie
        .split("; ")
        .find((x) => x.startsWith("XSRF-TOKEN="))
        ?.slice(11);
      const response = await fetch("/api/v1/" + path, {
        method,
        credentials: "include",
        headers: {
          Accept: "application/json",
          ...(body ? { "Content-Type": "application/json" } : {}),
          ...(token ? { "X-XSRF-TOKEN": decodeURIComponent(token) } : {}),
        },
        ...(body ? { body: JSON.stringify(body) } : {}),
      });
      const value = await response.json();
      if (!response.ok)
        throw Error(path + " " + response.status + " " + JSON.stringify(value));
      return value;
    },
    { path, method, body },
  );
}
export async function login(page) {
  const identity = await page.request
    .get("http://127.0.0.1:5204/__a4_identity")
    .then((r) => r.json());
  assert.equal(identity.synthetic, true);
  const c = JSON.parse(readFileSync(resolve(lab, "application.private.json")));
  await page.goto("http://127.0.0.1:5204/ingresar");
  try {
    await api(page, "auth/me");
    return;
  } catch {}
  await page.getByLabel("Correo electrónico", { exact: true }).fill(c.email);
  await page.getByLabel("Contraseña", { exact: true }).fill(c.password);
  await page
    .getByRole("button", { name: "Entrar a mi espacio", exact: true })
    .click();
  await page.waitForURL((url) => !url.pathname.includes("ingresar"));
  await api(page, "auth/me");
}
export async function seed(page) {
  const file = resolve(lab, "dataset.private.json");
  const data = existsSync(file)
    ? JSON.parse(readFileSync(file))
    : { products: [], rooms: [], categories: [] };
  data.products = data.products.map((row) => row.data ?? row);
  const save = () => writeFileSync(file, JSON.stringify(data, null, 2));
  const context = await api(page, "operations/context");
  data.branch = context.branches[0].id;
  for (let n = data.categories.length; n < 4; n++) {
    data.categories.push(
      await api(page, "categories", "POST", {
        name: [
          "Pizzas demo",
          "Hamburguesas demo",
          "Bebidas demo",
          "Postres demo",
        ][n],
        color: "#1769CB",
        is_active: true,
      }),
    );
    save();
  }
  for (let n = data.products.length; n < 40; n++) {
    const row = await api(page, "products", "POST", {
      name:
        ["Pizza", "Hamburguesa", "Jugo", "Helado"][n % 4] +
        " DEMO " +
        String(n + 1).padStart(2, "0"),
      sku: "A4-" + n,
      category_id: data.categories[n % 4].id,
      sale_price: "18000.00",
      currency: "COP",
      is_active: true,
      is_available: true,
    });
    data.products.push(row.data ?? row);
    save();
  }
  if (!data.rooms.length) {
    const result = await api(page, "dining-rooms", "POST", {
      idempotency_key: crypto.randomUUID(),
      branch_id: data.branch,
      name: "Salón DEMOSTRACIÓN",
      color: "#1769CB",
      is_active: true,
    });
    data.rooms.push(result.data);
    save();
  }
  data.tables ??= [];
  while (data.tables.length < 12) {
    const room = (await api(page, "dining-rooms/" + data.rooms[0].id)).data;
    const result = await api(
      page,
      "dining-rooms/" + room.id + "/tables",
      "POST",
      {
        idempotency_key: crypto.randomUUID(),
        room_revision: room.revision,
        name: "Mesa DEMO " + (data.tables.length + 1),
        shape: "square",
        color: "#1769CB",
        capacity: 4,
        is_active: true,
      },
    );
    data.tables.push(result.data);
    save();
  }
  return data;
}
