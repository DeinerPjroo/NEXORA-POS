import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Ajuste de proveedor: nota documentada con reintento exacto sin devolver dinero', async ({
  page,
}) => {
  test.setTimeout(120_000)
  await fixtureWorkspace(page, 'Ajuste de proveedor')
  const { branches } = await readApi<{ branches: { id: number }[] }>(
    page,
    'purchase-orders/context',
  )
  const { data: supplier } = await writeApi<{ data: { id: number } }>(page, 'POST', 'suppliers', {
    idempotency_key: crypto.randomUUID(),
    revision: 0,
    code: 'PROV',
    name: 'Proveedor de prueba',
    tax_id: null,
    contact_name: null,
    email: null,
    phone: null,
    address: null,
    notes: null,
    is_active: true,
    reason: 'Alta autorizada',
  })
  const { data: item } = await writeApi<{ data: { id: number } }>(page, 'POST', 'inventory/items', {
    idempotency_key: crypto.randomUUID(),
    name: 'Harina',
    code: 'HARINA',
    unit: 'kg',
  })
  const { data: order } = await writeApi<{ data: { id: number; lines: { id: number }[] } }>(
    page,
    'POST',
    'purchase-orders',
    {
      idempotency_key: crypto.randomUUID(),
      branch_id: branches[0].id,
      supplier_id: supplier.id,
      supplier_revision: 1,
      currency: 'COP',
      reference: null,
      notes: null,
      reason: 'Compra autorizada',
      expected_base_total: '100',
      items: [{ inventory_item_id: item.id, quantity: '1', unit_cost: '100' }],
    },
  )
  await writeApi(page, 'POST', `purchase-orders/${order.id}/receipts`, {
    idempotency_key: crypto.randomUUID(),
    revision: 1,
    reference: null,
    reason: 'Entrega fisica verificada',
    confirmed_received: true,
    accept_unassigned_stock: true,
    items: [
      {
        purchase_order_line_id: order.lines[0].id,
        quantity: '1',
        expected_remaining: '1',
        stock_revision: 0,
        expected_stock_quantity: '0',
      },
    ],
  })
  const { data: payable } = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `purchase-orders/${order.id}/payable`,
    {
      idempotency_key: crypto.randomUUID(),
      revision: 2,
      currency: 'COP',
      expected_timezone: 'America/Bogota',
      document_number: 'FACT-NOTA',
      document_date: '2026-12-01',
      due_on: '2026-12-31',
      amount: '123.45',
      reason: 'Documento verificado',
      confirmed_document: true,
    },
  )
  const { data: method } = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    'payment-methods',
    {
      idempotency_key: crypto.randomUUID(),
      code: 'bank',
      name: 'Transferencia proveedor',
      kind: 'non_cash',
      is_active: true,
    },
  )
  const { data: originalPayment } = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `supplier-payables/${payable.id}/payments`,
    {
      idempotency_key: crypto.randomUUID(),
      revision: 1,
      expected_due: '123.45',
      currency: 'COP',
      amount: '23.45',
      payment_method_id: method.id,
      method_revision: 1,
      reference: 'BANK-PREVIO',
      reason: 'Pago previamente confirmado',
      confirmed_payment: true,
    },
  )
  await page.goto('/admin/cuentas-por-pagar')
  await page.getByRole('button', { name: 'Consultar compra y pagos', exact: true }).click()
  const detail = page.getByRole('dialog', { name: `Orden de compra #${order.id}`, exact: true })
  await detail.getByRole('button', { name: 'Reducir deuda con nota', exact: true }).click()
  await detail.getByLabel('Número de nota del proveedor', { exact: true }).fill('NC-E2E')
  await detail.getByLabel('Fecha de la nota del proveedor', { exact: true }).fill('2026-12-02')
  await detail.getByLabel('Importe de reducción de deuda', { exact: true }).fill('100')
  await detail
    .getByLabel('Motivo del ajuste de deuda', { exact: true })
    .fill('Reduccion documentada por proveedor')
  await detail
    .getByRole('checkbox', {
      name: 'Confirmo la nota y la reducción de deuda, sin devolución de dinero.',
      exact: true,
    })
    .check()
  const sent: string[] = []
  let lose = true
  await page.route(`**/api/v1/supplier-payables/${payable.id}/credits`, async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    sent.push(route.request().postData()!)
    if (lose) {
      lose = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await detail.getByRole('button', { name: 'Registrar reducción documentada', exact: true }).click()
  await expect(
    detail.getByRole('button', { name: 'Reintentar exactamente', exact: true }),
  ).toBeVisible()
  await expect(detail.getByRole('button', { name: 'Cerrar', exact: true })).toBeDisabled()
  await expect(detail.getByLabel('Importe de reducción de deuda', { exact: true })).toBeDisabled()
  await detail.getByRole('button', { name: 'Reintentar exactamente', exact: true }).click()
  await expect(detail.getByText('Saldado con ajuste documentado', { exact: true })).toBeVisible()
  await expect(detail.getByText(/^Nota NC-E2E ·/)).toBeVisible()
  expect(sent).toHaveLength(2)
  expect(sent[0]).toBe(sent[1])
  await detail.getByRole('button', { name: 'Cerrar', exact: true }).click()
  await expect(
    page.getByText('Sin documentos que coincidan con los filtros.', { exact: true }),
  ).toBeVisible()
  await page.getByLabel('Estado de cuentas por pagar', { exact: true }).selectOption('settled')
  await expect(
    page
      .getByRole('table', { name: 'Documentos por pagar', exact: true })
      .getByRole('cell', { name: 'Saldado con ajuste', exact: true }),
  ).toBeVisible()
  const { data: document } = await readApi<{
    data: { amount: string; balance: { paid: string; credited: string; due: string } }
  }>(page, `purchase-orders/${order.id}/payable`)
  expect(document.amount).toBe('123.4500')
  expect(document.balance).toMatchObject({ paid: '23.4500', credited: '100.0000', due: '0.0000' })
  const { data: history } = await readApi<{ data: { id: number; amount: string }[] }>(
    page,
    `supplier-payables/${payable.id}/payments`,
  )
  expect(history).toHaveLength(1)
  expect(history[0]).toMatchObject({ id: originalPayment.id, amount: '23.4500' })
  const { data: stock } = await readApi<{ data: { quantity: string } }>(
    page,
    `inventory/items/${item.id}/balance?branch_id=${branches[0].id}`,
  )
  expect(stock.quantity).toBe('1.0000')
  await page.getByRole('button', { name: 'Consultar compra y pagos', exact: true }).click()
  const recoveryDetail = page.getByRole('dialog', {
    name: `Orden de compra #${order.id}`,
    exact: true,
  })
  await recoveryDetail
    .getByRole('button', { name: `Recuperar dinero del pago #${originalPayment.id}`, exact: true })
    .click()
  await expect(
    recoveryDetail.getByLabel('Caja que recibió la recuperación', { exact: true }),
  ).toHaveCount(0)
  await recoveryDetail.getByLabel('Importe recibido del proveedor', { exact: true }).fill('10')
  await recoveryDetail.getByLabel('Referencia de recuperación', { exact: true }).fill('BANK-DEV-1')
  await recoveryDetail
    .getByLabel('Motivo de recuperación', { exact: true })
    .fill('Reintegro realmente recibido')
  await recoveryDetail
    .getByRole('checkbox', {
      name: 'Confirmo que recibí realmente este dinero del proveedor.',
      exact: true,
    })
    .check()
  let loseRecovery = true
  const recoveryPayloads: string[] = []
  await page.route(
    `**/api/v1/supplier-payments/${originalPayment.id}/recoveries`,
    async (route) => {
      if (route.request().method() !== 'POST') return route.continue()
      recoveryPayloads.push(route.request().postData()!)
      if (loseRecovery) {
        loseRecovery = false
        await route.fetch()
        await route.abort('failed')
      } else await route.continue()
    },
  )
  await recoveryDetail
    .getByRole('button', { name: 'Confirmar recuperación recibida', exact: true })
    .click()
  await expect(
    recoveryDetail.getByRole('button', { name: 'Reintentar exactamente', exact: true }),
  ).toBeVisible()
  await expect(recoveryDetail.getByRole('button', { name: 'Cerrar', exact: true })).toBeDisabled()
  await expect(
    recoveryDetail.getByLabel('Importe recibido del proveedor', { exact: true }),
  ).toBeDisabled()
  await recoveryDetail.getByRole('button', { name: 'Reintentar exactamente', exact: true }).click()
  await expect(
    recoveryDetail.getByRole('button', {
      name: `Ver recuperaciones del pago #${originalPayment.id}`,
      exact: true,
    }),
  ).toBeVisible()
  expect(recoveryPayloads).toHaveLength(2)
  expect(recoveryPayloads[0]).toBe(recoveryPayloads[1])
  await recoveryDetail
    .getByRole('button', {
      name: `Ver recuperaciones del pago #${originalPayment.id}`,
      exact: true,
    })
    .click()
  await expect(recoveryDetail.getByText(/BANK-DEV-1/)).toBeVisible()
  const { data: recovered } = await readApi<{
    data: {
      balance: {
        due: string
        paid: string
        recovered: string
        net_paid: string
        credited: string
        status: string
      }
    }
  }>(page, `purchase-orders/${order.id}/payable`)
  expect(recovered.balance).toMatchObject({
    due: '0.0000',
    paid: '23.4500',
    recovered: '10.0000',
    net_paid: '13.4500',
    credited: '100.0000',
    status: 'settled',
  })
  await recoveryDetail.getByRole('button', { name: 'Cerrar', exact: true }).click()
})

test('Cuenta por pagar: documento, abonos y reintentos exactos sin doble deuda ni egreso', async ({
  page,
}) => {
  test.setTimeout(120_000)
  await fixtureWorkspace(page, 'Deuda de proveedor')
  const { data: supplier } = await writeApi<{ data: { id: number } }>(page, 'POST', 'suppliers', {
    idempotency_key: crypto.randomUUID(),
    revision: 0,
    code: 'PROV',
    name: 'Proveedor de prueba',
    tax_id: null,
    contact_name: null,
    email: null,
    phone: null,
    address: null,
    notes: null,
    is_active: true,
    reason: 'Proveedor autorizado',
  })
  const { branches } = await readApi<{ branches: { id: number }[] }>(
    page,
    'purchase-orders/context',
  )
  const { data: item } = await writeApi<{ data: { id: number } }>(page, 'POST', 'inventory/items', {
    idempotency_key: crypto.randomUUID(),
    name: 'Harina',
    code: 'HARINA',
    unit: 'kg',
  })
  const { data: order } = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    'purchase-orders',
    {
      idempotency_key: crypto.randomUUID(),
      branch_id: branches[0].id,
      supplier_id: supplier.id,
      supplier_revision: 1,
      currency: 'COP',
      reference: null,
      notes: null,
      reason: 'Compra autorizada',
      expected_base_total: '100',
      items: [{ inventory_item_id: item.id, quantity: '1', unit_cost: '100' }],
    },
  )
  const { data: context } = await readApi<{
    data: { lines: { id: number; stock_revision: number; stock_quantity: string }[] }
  }>(page, `purchase-orders/${order.id}/receipt-context`)
  await writeApi(page, 'POST', `purchase-orders/${order.id}/receipts`, {
    idempotency_key: crypto.randomUUID(),
    revision: 1,
    reference: null,
    reason: 'Entrega fisica verificada',
    confirmed_received: true,
    accept_unassigned_stock: true,
    items: [
      {
        purchase_order_line_id: context.lines[0].id,
        quantity: '1',
        expected_remaining: '1',
        stock_revision: context.lines[0].stock_revision,
        expected_stock_quantity: context.lines[0].stock_quantity,
      },
    ],
  })
  await page.goto('/admin/compras')
  await page.getByRole('button', { name: 'Consultar orden', exact: true }).click()
  const detail = page.getByRole('dialog', { name: `Orden de compra #${order.id}`, exact: true })
  await detail.getByRole('button', { name: 'Registrar cuenta por pagar', exact: true }).click()
  await detail.getByLabel('Número de documento del proveedor', { exact: true }).fill('FACT-E2E')
  await detail.getByLabel('Fecha del documento', { exact: true }).fill('2026-12-01')
  await detail.getByLabel('Vencimiento del documento', { exact: true }).fill('2026-12-31')
  await detail.getByLabel('Importe documentado (COP)', { exact: true }).fill('123.45')
  await detail
    .getByLabel('Motivo del registro de deuda', { exact: true })
    .fill('Documento real verificado')
  await detail
    .getByRole('checkbox', {
      name: 'Confirmo el documento, su importe y vencimiento.',
      exact: true,
    })
    .check()
  let lose = true
  const payloads: string[] = []
  await page.route(`**/api/v1/purchase-orders/${order.id}/payable`, async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    payloads.push(route.request().postData()!)
    if (lose) {
      lose = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await detail.getByRole('button', { name: 'Confirmar cuenta por pagar', exact: true }).click()
  await expect(
    detail.getByRole('button', { name: 'Reintentar exactamente', exact: true }),
  ).toBeVisible()
  await expect(detail.getByLabel('Importe documentado (COP)', { exact: true })).toBeDisabled()
  await expect(detail.getByRole('button', { name: 'Cerrar', exact: true })).toBeDisabled()
  await detail.getByRole('button', { name: 'Reintentar exactamente', exact: true }).click()
  await expect(detail.getByText(/Documento FACT-E2E/)).toBeVisible()
  expect(payloads).toHaveLength(2)
  expect(payloads[0]).toBe(payloads[1])
  const { data: payable } = await readApi<{
    data: { id: number; amount: string; revision: number }
  }>(page, `purchase-orders/${order.id}/payable`)
  expect(payable.amount).toBe('123.4500')
  expect(payable.revision).toBe(1)
  const { data: balance } = await readApi<{ data: { quantity: string } }>(
    page,
    `inventory/items/${item.id}/balance?branch_id=${branches[0].id}`,
  )
  expect(balance.quantity).toBe('1.0000')
  const { data: register } = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    'cash/registers',
    {
      idempotency_key: crypto.randomUUID(),
      branch_id: branches[0].id,
      code: 'PROV',
      name: 'Caja proveedores',
    },
  )
  const { data: cash } = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `cash/registers/${register.id}/open`,
    {
      idempotency_key: crypto.randomUUID(),
      currency: 'COP',
      opening_amount: '500',
    },
  )
  await writeApi(page, 'POST', 'payment-methods', {
    idempotency_key: crypto.randomUUID(),
    code: 'bank',
    name: 'Transferencia proveedor',
    kind: 'non_cash',
    is_active: true,
  })
  await detail.getByRole('button', { name: 'Abonar o pagar al proveedor', exact: true }).click()
  await detail
    .getByLabel('Método de pago al proveedor', { exact: true })
    .selectOption({ label: 'Efectivo' })
  await detail
    .getByLabel('Caja para pagar al proveedor', { exact: true })
    .selectOption(String(cash.id))
  await detail.getByLabel('Importe del pago al proveedor', { exact: true }).fill('23.45')
  await detail
    .getByLabel('Motivo del pago al proveedor', { exact: true })
    .fill('Entrega fisica confirmada')
  await detail
    .getByRole('checkbox', { name: 'Confirmo que realicé este pago al proveedor.', exact: true })
    .check()
  const staleAttempts: number[] = []
  page.on('request', (request) => {
    if (
      request.method() === 'POST' &&
      request.url().endsWith(`/supplier-payables/${payable.id}/payments`)
    )
      staleAttempts.push(JSON.parse(request.postData()!).cash_revision)
  })
  await writeApi(page, 'POST', `cash/sessions/${cash.id}/movements`, {
    idempotency_key: crypto.randomUUID(),
    revision: 1,
    type: 'income',
    amount: '1',
    reason: 'Ingreso concurrente de prueba',
  })
  await detail.getByRole('button', { name: 'Registrar pago al proveedor', exact: true }).click()
  await expect(
    detail.getByText('La caja cambió. Actualiza sus datos antes de continuar.', { exact: true }),
  ).toBeVisible()
  await detail.getByRole('button', { name: 'Registrar pago al proveedor', exact: true }).click()
  await expect.poll(() => staleAttempts.length).toBe(2)
  await expect(
    detail.getByText('La caja cambió. Actualiza sus datos antes de continuar.', { exact: true }),
  ).toBeVisible()
  expect(staleAttempts).toEqual([1, 1])
  await detail.getByRole('button', { name: 'Actualizar saldo y cajas', exact: true }).click()
  await expect(
    detail.getByRole('checkbox', {
      name: 'Confirmo que realicé este pago al proveedor.',
      exact: true,
    }),
  ).not.toBeChecked()
  await detail
    .getByLabel('Método de pago al proveedor', { exact: true })
    .selectOption({ label: 'Efectivo' })
  await detail
    .getByLabel('Caja para pagar al proveedor', { exact: true })
    .selectOption(String(cash.id))
  await detail
    .getByRole('checkbox', { name: 'Confirmo que realicé este pago al proveedor.', exact: true })
    .check()
  let losePayment = true
  const paymentPayloads: string[] = []
  await page.route(`**/api/v1/supplier-payables/${payable.id}/payments`, async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    paymentPayloads.push(route.request().postData()!)
    if (losePayment) {
      losePayment = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await detail.getByRole('button', { name: 'Registrar pago al proveedor', exact: true }).click()
  await expect(
    detail.getByRole('button', { name: 'Reintentar exactamente', exact: true }),
  ).toBeVisible()
  await expect(detail.getByLabel('Importe del pago al proveedor', { exact: true })).toBeDisabled()
  await expect(detail.getByRole('button', { name: 'Cerrar', exact: true })).toBeDisabled()
  await detail.getByRole('button', { name: 'Reintentar exactamente', exact: true }).click()
  await expect(detail.getByText('Con abonos', { exact: true })).toBeVisible()
  expect(paymentPayloads).toHaveLength(2)
  expect(paymentPayloads[0]).toBe(paymentPayloads[1])
  await detail.getByRole('button', { name: 'Abonar o pagar al proveedor', exact: true }).click()
  await detail
    .getByLabel('Método de pago al proveedor', { exact: true })
    .selectOption({ label: 'Transferencia proveedor' })
  await expect(detail.getByLabel('Caja para pagar al proveedor', { exact: true })).toHaveCount(0)
  await detail.getByLabel('Importe del pago al proveedor', { exact: true }).fill('100')
  await detail.getByLabel('Referencia del pago al proveedor', { exact: true }).fill('BANK-E2E')
  await detail
    .getByLabel('Motivo del pago al proveedor', { exact: true })
    .fill('Transferencia realizada por operador')
  await detail
    .getByRole('checkbox', { name: 'Confirmo que realicé este pago al proveedor.', exact: true })
    .check()
  await detail.getByRole('button', { name: 'Registrar pago al proveedor', exact: true }).click()
  await expect(detail.getByText('Documento pagado', { exact: true })).toBeVisible()
  const { data: settled } = await readApi<{ data: { balance: { due: string; paid: string } } }>(
    page,
    `purchase-orders/${order.id}/payable`,
  )
  expect(settled.balance.due).toBe('0.0000')
  expect(settled.balance.paid).toBe('123.4500')
  const { data: cashBalance } = await readApi<{
    data: { expected_amount: string; revision: number }
  }>(page, `cash/sessions/${cash.id}`)
  expect(cashBalance.expected_amount).toBe('477.5500')
  expect(cashBalance.revision).toBe(3)
  const { data: history } = await readApi<{ data: { id: number; method_kind: string }[] }>(
    page,
    `supplier-payables/${payable.id}/payments`,
  )
  expect(history).toHaveLength(2)
  await detail.getByRole('button', { name: 'Cerrar', exact: true }).click()
  await page.getByRole('link', { name: 'Cuentas por pagar', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Cuentas por pagar', exact: true })).toBeVisible()
  await expect(
    page.getByText('Sin documentos que coincidan con los filtros.', { exact: true }),
  ).toBeVisible()
  await page.getByLabel('Estado de cuentas por pagar', { exact: true }).selectOption('all')
  await page.getByLabel('Buscar proveedor o documento', { exact: true }).fill('FACT-E2E')
  const documents = page.getByRole('table', { name: 'Documentos por pagar', exact: true })
  await expect(documents.getByRole('cell', { name: /^FACT-E2E Compra #/ })).toBeVisible()
  await expect(documents.getByRole('cell', { name: 'Pagado', exact: true })).toBeVisible()
  await expect(
    page
      .getByRole('table', { name: 'Resumen de cuentas por pagar', exact: true })
      .getByRole('cell', { name: 'COP', exact: true }),
  ).toBeVisible()
  await documents.getByRole('button', { name: 'Consultar compra y pagos', exact: true }).click()
  const reportDetail = page.getByRole('dialog', {
    name: `Orden de compra #${order.id}`,
    exact: true,
  })
  await expect(reportDetail.getByText('Documento pagado', { exact: true })).toBeVisible()
  await reportDetail.getByRole('button', { name: 'Cerrar', exact: true }).click()
  await expect(page.getByLabel('Estado de cuentas por pagar', { exact: true })).toHaveValue('all')
  await expect(page.getByLabel('Buscar proveedor o documento', { exact: true })).toHaveValue(
    'FACT-E2E',
  )
  const cashPayment = history.find((p) => p.method_kind === 'cash')!
  await documents.getByRole('button', { name: 'Consultar compra y pagos', exact: true }).click()
  await reportDetail
    .getByRole('button', { name: `Recuperar dinero del pago #${cashPayment.id}`, exact: true })
    .click()
  await reportDetail
    .getByLabel('Caja que recibió la recuperación', { exact: true })
    .selectOption(String(cash.id))
  await reportDetail.getByLabel('Importe recibido del proveedor', { exact: true }).fill('10')
  await reportDetail
    .getByLabel('Motivo de recuperación', { exact: true })
    .fill('Efectivo realmente recibido')
  await reportDetail
    .getByRole('checkbox', {
      name: 'Confirmo que recibí realmente este dinero del proveedor.',
      exact: true,
    })
    .check()
  await reportDetail
    .getByRole('button', { name: 'Confirmar recuperación recibida', exact: true })
    .click()
  await expect(
    reportDetail.getByRole('button', {
      name: `Ver recuperaciones del pago #${cashPayment.id}`,
      exact: true,
    }),
  ).toBeVisible()
  const { data: receivedCash } = await readApi<{
    data: { expected_amount: string; revision: number }
  }>(page, `cash/sessions/${cash.id}`)
  expect(receivedCash.expected_amount).toBe('487.5500')
  expect(receivedCash.revision).toBe(4)
  const { data: recoveredCash } = await readApi<{
    data: { balance: { due: string; paid: string; recovered: string; net_paid: string } }
  }>(page, `purchase-orders/${order.id}/payable`)
  expect(recoveredCash.balance).toMatchObject({
    due: '0.0000',
    paid: '123.4500',
    recovered: '10.0000',
    net_paid: '113.4500',
  })
  await reportDetail.getByRole('button', { name: 'Cerrar', exact: true }).click()
})

test('Compra: registro, anulación y recepción parcial con reintentos exactos', async ({ page }) => {
  test.setTimeout(120_000)
  await fixtureWorkspace(page, 'Compras de prueba')
  const { data: supplier } = await writeApi<{ data: { id: number } }>(page, 'POST', 'suppliers', {
    idempotency_key: crypto.randomUUID(),
    revision: 0,
    code: 'PROV',
    name: 'Distribuidora de prueba',
    tax_id: null,
    contact_name: null,
    email: null,
    phone: null,
    address: null,
    notes: null,
    is_active: true,
    reason: 'Proveedor autorizado de prueba',
  })
  const { data: item } = await writeApi<{ data: { id: number } }>(page, 'POST', 'inventory/items', {
    idempotency_key: crypto.randomUUID(),
    name: 'Harina',
    code: 'HARINA',
    unit: 'kg',
  })
  await page.goto('/admin/compras')
  await page.getByRole('button', { name: 'Nueva orden de compra', exact: true }).click()
  const dialog = page.getByRole('dialog', { name: 'Nueva orden de compra', exact: true })
  await dialog.getByLabel('Proveedor', { exact: true }).selectOption(String(supplier.id))
  await dialog.getByLabel('Agregar insumo', { exact: true }).selectOption(String(item.id))
  await dialog.getByLabel('Cantidad de Harina', { exact: true }).fill('2.5')
  await dialog.getByLabel('Costo unitario de Harina', { exact: true }).fill('1000.1234')
  await dialog.getByLabel('Motivo del registro', { exact: true }).fill('Orden de compra autorizada')
  await dialog.getByRole('button', { name: 'Revisar orden', exact: true }).click()
  await expect(dialog.getByRole('cell', { name: '1000.1234 COP', exact: true })).toBeVisible()
  let lose = true
  const sent: string[] = []
  await page.route('**/api/v1/purchase-orders', async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    sent.push(route.request().postData()!)
    if (lose) {
      lose = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await dialog.getByRole('button', { name: 'Registrar orden de compra', exact: true }).click()
  await expect(
    dialog.getByRole('button', { name: 'Reintentar exactamente', exact: true }),
  ).toBeVisible()
  await expect(dialog.getByRole('button', { name: 'Cerrar', exact: true })).toBeDisabled()
  await dialog.getByRole('button', { name: 'Reintentar exactamente', exact: true }).click()
  await expect(dialog).toHaveCount(0)
  expect(sent).toHaveLength(2)
  expect(sent[0]).toBe(sent[1])
  expect(JSON.parse(sent[0]).expected_base_total).toBe('2500.3100')
  const { branches } = await readApi<{ branches: { id: number }[] }>(
    page,
    'purchase-orders/context',
  )
  const { data: orders } = await readApi<{ data: { id: number; base_total: string }[] }>(
    page,
    `purchase-orders?branch_id=${branches[0].id}`,
  )
  expect(orders).toHaveLength(1)
  expect(orders[0].base_total).toBe('2500.3100')
  const { data: balance } = await readApi<{ data: { quantity: string } }>(
    page,
    `inventory/items/${item.id}/balance?branch_id=${branches[0].id}`,
  )
  expect(balance.quantity).toBe('0.0000')
  await page.getByRole('button', { name: 'Consultar orden', exact: true }).click()
  const detail = page.getByRole('dialog', { name: `Orden de compra #${orders[0].id}`, exact: true })
  await detail.getByRole('button', { name: 'Anular orden', exact: true }).click()
  await detail
    .getByLabel('Motivo de anulación', { exact: true })
    .fill('Cotización descartada por administración')
  let loseCancel = true
  const cancelled: string[] = []
  await page.route(`**/api/v1/purchase-orders/${orders[0].id}/cancel`, async (route) => {
    cancelled.push(route.request().postData()!)
    if (loseCancel) {
      loseCancel = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await detail.getByRole('button', { name: 'Confirmar anulación', exact: true }).click()
  await expect(
    detail.getByRole('button', { name: 'Reintentar exactamente', exact: true }),
  ).toBeVisible()
  await expect(detail.getByRole('button', { name: 'Cerrar', exact: true })).toBeDisabled()
  await detail.getByRole('button', { name: 'Reintentar exactamente', exact: true }).click()
  await expect(detail.getByText('Estado: Anulada', { exact: true })).toBeVisible()
  expect(cancelled).toHaveLength(2)
  expect(cancelled[0]).toBe(cancelled[1])
  const { data: cancelledOrder } = await readApi<{
    data: { status: string; state_revision: number; base_total: string; events: unknown[] }
  }>(page, `purchase-orders/${orders[0].id}`)
  expect(cancelledOrder.status).toBe('cancelled')
  expect(cancelledOrder.state_revision).toBe(2)
  expect(cancelledOrder.base_total).toBe('2500.3100')
  expect(cancelledOrder.events).toHaveLength(1)
  const secondDraft = {
    ...JSON.parse(sent[0]),
    idempotency_key: crypto.randomUUID(),
    reference: 'ENT-02',
  }
  const { data: second } = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    'purchase-orders',
    secondDraft,
  )
  await detail.getByRole('button', { name: 'Cerrar', exact: true }).click()
  await page.getByRole('button', { name: 'Actualizar', exact: true }).click()
  await page
    .getByRole('row')
    .filter({ has: page.getByRole('cell', { name: `#${second.id}`, exact: true }) })
    .getByRole('button', { name: 'Consultar orden', exact: true })
    .click()
  const receiveDetail = page.getByRole('dialog', {
    name: `Orden de compra #${second.id}`,
    exact: true,
  })
  await receiveDetail.getByRole('button', { name: 'Recibir mercancía', exact: true }).click()
  await receiveDetail.getByLabel('Recibir Harina', { exact: true }).fill('1')
  await receiveDetail.getByLabel('Registrar lote de Harina', { exact: true }).check()
  await receiveDetail.getByLabel('Código de lote de Harina', { exact: true }).fill('COMPRA-E2E')
  await receiveDetail
    .getByLabel('Vencimiento declarado de Harina', { exact: true })
    .fill('2030-12-31')
  await receiveDetail
    .getByRole('checkbox', {
      name: 'Confirmo físicamente la asignación de Harina a este lote.',
      exact: true,
    })
    .check()
  await receiveDetail
    .getByLabel('Motivo de recepción', { exact: true })
    .fill('Entrega parcial físicamente confirmada')
  await receiveDetail
    .getByRole('checkbox', {
      name: 'Confirmo que recibí físicamente estas cantidades.',
      exact: true,
    })
    .check()
  await expect(
    receiveDetail.getByRole('checkbox', {
      name: 'Acepto ingresar las cantidades no verificadas como stock sin asignación de lote.',
      exact: true,
    }),
  ).toHaveCount(0)
  let loseReceive = true
  const received: string[] = []
  await page.route(`**/api/v1/purchase-orders/${second.id}/receipts`, async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    received.push(route.request().postData()!)
    if (loseReceive) {
      loseReceive = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await receiveDetail
    .getByRole('button', { name: 'Confirmar recepción física', exact: true })
    .click()
  await expect(
    receiveDetail.getByRole('button', { name: 'Reintentar exactamente', exact: true }),
  ).toBeVisible()
  await expect(receiveDetail.getByRole('button', { name: 'Cerrar', exact: true })).toBeDisabled()
  await receiveDetail.getByRole('button', { name: 'Reintentar exactamente', exact: true }).click()
  await expect(
    receiveDetail.getByText('Estado: Recibida parcialmente', { exact: true }),
  ).toBeVisible()
  expect(received).toHaveLength(2)
  expect(received[0]).toBe(received[1])
  const { data: receivedBalance } = await readApi<{ data: { quantity: string } }>(
    page,
    `inventory/items/${item.id}/balance?branch_id=${branches[0].id}`,
  )
  expect(receivedBalance.quantity).toBe('1.0000')
  const { data: receipts } = await readApi<{ data: unknown[] }>(
    page,
    `purchase-orders/${second.id}/receipts`,
  )
  expect(receipts).toHaveLength(1)
})
