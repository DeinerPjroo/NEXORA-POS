import { existsSync, readFileSync, writeFileSync } from "node:fs";
import { resolve } from "node:path";
import assert from "node:assert/strict";
import { performance } from "node:perf_hooks";
import { launch, processes, delay } from "./measure.mjs";
import { api, login, seed, lab } from "./harness.mjs";

const engine = process.argv[2];
if (!["electron", "tauri"].includes(engine)) throw Error("engine required");
const client = await launch(engine),
  page = client.page;
page.setDefaultTimeout(45000);
const errors = [];
page.on("pageerror", (e) => errors.push(e.message));
const report = { engine, errors, physicalTouch: false, physicalPrinter: false };
try {
  await login(page);
  const data = await seed(page);
  const fixtureFile = resolve(lab, "operations-fixture.private.json");
  const fixture = existsSync(fixtureFile)
    ? JSON.parse(readFileSync(fixtureFile))
    : {};
  const save = () =>
    writeFileSync(fixtureFile, JSON.stringify(fixture, null, 2));
  if (!fixture.cash) {
    const settings = await api(page, "sales/settings");
    const current = settings.data ?? settings;
    const updated = await api(page, "sales/settings", "PUT", {
      revision: current.revision,
      confirmed: true,
      tax_mode: "none",
      tax_name: "DEMO",
      tax_rate: "0",
    });
    fixture.settings = (updated.data ?? updated).revision;
    const registers = await api(page, "cash/registers");
    fixture.cash = (
      await api(
        page,
        "cash/registers/" + registers.data[0].id + "/open",
        "POST",
        {
          idempotency_key: crypto.randomUUID(),
          opening_amount: "0",
          currency: "COP",
        },
      )
    ).data.id;
    save();
  }
  if (!fixture.station) {
    fixture.station = (
      await api(page, "kitchen-stations", "POST", {
        idempotency_key: crypto.randomUUID(),
        branch_id: data.branch,
        name: "Cocina sintética A4",
        color: "#1769CB",
        target_minutes: 10,
        is_active: true,
      })
    ).data.id;
    save();
  }
  if (!fixture.routeConfigured) {
    fixture.routeRequest ??= {
      idempotency_key: crypto.randomUUID(),
      branch_id: data.branch,
      product_id: data.products[0].id,
      product_revision: data.products[0].revision,
      kitchen_station_id: fixture.station,
      is_active: true,
    };
    save();
    await api(page, "kitchen-routes", "POST", fixture.routeRequest);
    fixture.routeConfigured = true;
    save();
  }
  const product = (await api(page, "products/" + data.products[0].id)).data;
  fixture.orders ??= {};
  if (!fixture.orders[engine]) {
    const order = (
      await api(page, "orders", "POST", {
        idempotency_key: crypto.randomUUID(),
        branch_id: data.branch,
        channel: "takeaway",
        customer_name: "Cliente DEMOSTRACIÓN " + engine,
        reference: "A4 sintético",
        currency: "COP",
        items: [
          {
            product_id: product.id,
            product_revision: product.revision,
            quantity: 1,
            expected_unit_price: product.sale_price,
            notes: "Pedido ficticio de evaluación",
            preparation_destination: "takeaway",
          },
        ],
      })
    ).data;
    fixture.orders[engine] = order.id;
    save();
    await api(page, "orders/" + order.id + "/kitchen-dispatch", "POST", {
      idempotency_key: crypto.randomUUID(),
      order_revision: order.revision,
    });
  }
  await page.setViewportSize({ width: 1366, height: 768 });
  await page.goto("http://127.0.0.1:5204/terminal/cocina");
  await page
    .locator(".kitchen-board .kitchen-ticket")
    .first()
    .waitFor({ timeout: 60000 });
  await page.screenshot({ path: resolve(lab, engine + "-kitchen.png") });
  report.kitchen = true;
  await page.goto("http://127.0.0.1:5204/terminal/recogidas");
  await page.getByText("Pizzas demo", { exact: true }).click();
  const add = page.getByRole("button", {
    name: "Agregar Pizza DEMO 01",
    exact: true,
  });
  await add.waitFor();
  await add.click();
  await page
    .getByRole("button", {
      name: "Editar cantidad de Pizza DEMO 01",
      exact: true,
    })
    .click();
  const quantity = page.getByRole("dialog", {
    name: "Cambiar cantidad",
    exact: true,
  });
  await quantity
    .getByRole("button", { name: "Cantidad 2", exact: true })
    .click();
  await quantity
    .getByRole("button", { name: "Aplicar cantidad", exact: true })
    .click();
  report.virtualKeypad = true;
  await page.screenshot({ path: resolve(lab, engine + "-order.png") });
  await page
    .getByRole("button", { name: "Continuar al cobro", exact: true })
    .click();
  await page.getByLabel("Efectivo recibido", { exact: true }).waitFor();
  await page.getByLabel("Efectivo recibido", { exact: true }).fill("50000");
  await page.screenshot({ path: resolve(lab, engine + "-payment.png") });
  report.checkout = true;
  await page
    .getByRole("button", { name: "Confirmar cobro en efectivo", exact: true })
    .click();
  await page.getByRole("heading", { name: /Recibo V-/ }).waitFor();
  report.backendPayment = true;
  // PDF generation exercises the existing print CSS and React receipt; no printer is selected or spooled.
  await page
    .getByRole("button", { name: "Imprimir recibo", exact: true })
    .click();
  await page.getByLabel("Ancho de papel", { exact: true }).waitFor();
  for (const paper of [58, 80]) {
    await page
      .getByLabel("Ancho de papel", { exact: true })
      .selectOption(String(paper));
    let pdf;
    if (engine === "electron")
      pdf = await client.app.evaluate(async ({ BrowserWindow }, width) => {
        const win = BrowserWindow.getAllWindows()[0];
        const data = await win.webContents.printToPDF({
          printBackground: true,
          pageSize: { width: width / 25.4, height: 240 / 25.4 },
          margins: { top: 0, bottom: 0, left: 0, right: 0 },
        });
        return data.toString("base64");
      }, paper);
    else {
      try {
        const cdp = await page.context().newCDPSession(page);
        const result = await cdp.send("Page.printToPDF", {
          paperWidth: paper / 25.4,
          paperHeight: 240 / 25.4,
          printBackground: true,
          marginTop: 0,
          marginBottom: 0,
          marginLeft: 0,
          marginRight: 0,
        });
        pdf = result.data;
        await cdp.detach();
      } catch (error) {
        report.pdfProtocolLimitation = error.message;
      }
    }
    if (pdf) {
      writeFileSync(
        resolve(lab, `${engine}-receipt-${paper}.pdf`),
        Buffer.from(pdf, "base64"),
      );
      report.nativePdf = true;
    }
  }
  await page.screenshot({ path: resolve(lab, engine + "-receipt.png") });
  await page
    .getByRole("dialog", { name: /Imprimir recibo/ })
    .getByRole("button", { name: "Cerrar", exact: true })
    .click();
  const sales = await api(page, "sales");
  report.syntheticSales = sales.data.length;
  writeFileSync(
    resolve(lab, engine + "-operational.private.json"),
    JSON.stringify(report, null, 2),
  );
  console.log(JSON.stringify(report));
} catch (error) {
  await page
    .screenshot({ path: resolve(lab, engine + "-operational-failure.png") })
    .catch(() => {});
  writeFileSync(
    resolve(lab, engine + "-operational-failure.private.json"),
    JSON.stringify(
      {
        error: error.message,
        text: await page
          .locator("body")
          .innerText()
          .catch(() => ""),
        report,
      },
      null,
      2,
    ),
  );
  throw error;
} finally {
  await client.close();
}
