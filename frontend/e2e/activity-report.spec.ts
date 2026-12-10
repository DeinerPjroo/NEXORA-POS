import { test, expect } from '@playwright/test'
import { readFile } from 'node:fs/promises'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Reportes de egresos y cancelaciones: Excel y PDF desde registros reales', async ({
  page,
}, testInfo) => {
  test.setTimeout(150_000)
  await fixtureWorkspace(page, 'Actividad operativa')
  const registers = await readApi<{ data: { id: number; branch_id: number }[] }>(
    page,
    'cash/registers',
  )
  const session = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `cash/registers/${registers.data[0].id}/open`,
    { idempotency_key: crypto.randomUUID(), opening_amount: '100', currency: 'COP' },
  )
  await writeApi(page, 'POST', `cash/sessions/${session.data.id}/movements`, {
    idempotency_key: crypto.randomUUID(),
    revision: 1,
    type: 'expense',
    amount: '25.01',
    reason: '=Salida de prueba',
  })
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Menu',
    color: '#8271FF',
    is_active: true,
  })
  const product = await writeApi<{ data: { id: number } }>(page, 'POST', 'products', {
    name: 'Pizza',
    sku: 'PIZZA',
    category_id: category.id,
    sale_price: '10',
    currency: 'COP',
    is_active: true,
    is_available: true,
  })
  const order = await writeApi<{ data: { id: number } }>(page, 'POST', 'orders', {
    idempotency_key: crypto.randomUUID(),
    branch_id: registers.data[0].branch_id,
    channel: 'takeaway',
    currency: 'COP',
    items: [
      { product_id: product.data.id, quantity: 1, product_revision: 1, expected_unit_price: '10' },
    ],
  })
  await writeApi(page, 'POST', `orders/${order.data.id}/status`, {
    idempotency_key: crypto.randomUUID(),
    revision: 1,
    status: 'cancelled',
    reason: '<script>Solo texto</script>',
  })
  const today = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'America/Bogota',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).format(new Date())
  for (const spec of [
    {
      route: '/caja',
      title: 'Egresos de caja',
      prefix: 'Egresos',
      subject: 'egresos',
      file: 'egresos',
      expected: '25.0100',
    },
    {
      route: '/ventas',
      title: 'Pedidos cancelados',
      prefix: 'Cancelaciones',
      subject: 'cancelaciones',
      file: 'cancelaciones',
      expected: '<script>Solo texto</script>',
    },
  ]) {
    await page.goto(spec.route)
    const panel = page
      .locator('details')
      .filter({ has: page.locator('summary').filter({ hasText: spec.title }) })
    await panel.locator('summary').click()
    await panel.getByLabel(`${spec.prefix} desde`, { exact: true }).fill(today)
    await panel.getByLabel(`${spec.prefix} hasta`, { exact: true }).fill(today)
    await panel.getByRole('button', { name: 'Aplicar período al reporte', exact: true }).click()
    const report = page.getByRole('region', {
      name: `Reporte completo de ${spec.subject}`,
      exact: true,
    })
    await report.getByRole('button', { name: 'Preparar reporte Excel', exact: true }).click()
    const downloaded = page.waitForEvent('download')
    await report.getByRole('button', { name: 'Descargar Excel', exact: true }).click()
    const file = await downloaded
    expect(file.suggestedFilename()).toBe(`nexora-${spec.file}-${today}-${today}.xlsx`)
    const path = testInfo.outputPath(`${spec.file}.xlsx`)
    await file.saveAs(path)
    expect((await readFile(path)).subarray(0, 2).toString()).toBe('PK')
    await report.getByRole('button', { name: 'Ver para imprimir / PDF', exact: true }).click()
    const preview = page.getByRole('dialog', {
      name: 'Vista para imprimir o guardar PDF',
      exact: true,
    })
    const table = preview.getByRole('table', { name: `Detalle imprimible de ${spec.subject}` })
    await expect(table.locator('tbody tr')).toHaveCount(1)
    await expect(table).toContainText(spec.expected)
    expect(await preview.locator('script').count()).toBe(0)
    const pdf = await page.pdf({
      path: testInfo.outputPath(`${spec.file}.pdf`),
      preferCSSPageSize: true,
    })
    expect(pdf.subarray(0, 5).toString()).toBe('%PDF-')
    await preview.getByRole('button', { name: 'Cerrar vista', exact: true }).click()
  }
  const after = await readApi<{ data: { expected_amount: string } }>(
    page,
    `cash/sessions/${session.data.id}`,
  )
  expect(after.data.expected_amount).toBe('74.9900')
})
