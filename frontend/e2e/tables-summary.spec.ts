import { defaultTablesLayout } from '../src/features/studio/tables-layout'
import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Mesas: resumen uniforme, personas opcionales y sincronizacion privada entre terminales', async ({
  page,
  context,
  browser,
}, testInfo) => {
  test.setTimeout(150_000)
  await page.setViewportSize({ width: 1440, height: 950 })
  await fixtureWorkspace(page, 'Mesas conectadas')
  const branch = (await readApi<{ branches: { id: number }[] }>(page, 'operations/context'))
    .branches[0].id
  const room = (
    await writeApi<{ data: { id: number } }>(page, 'POST', 'dining-rooms', {
      idempotency_key: crypto.randomUUID(),
      branch_id: branch,
      name: 'Salon operativo',
      color: '#7258df',
      is_active: true,
    })
  ).data
  for (let index = 1; index <= 2; index++)
    await writeApi(page, 'POST', `dining-rooms/${room.id}/tables`, {
      idempotency_key: crypto.randomUUID(),
      room_revision: index,
      name: `Mesa ${index}`,
      shape: 'square',
      capacity: 4,
      color: '#7258df',
      is_active: true,
    })
  const tables = (
    await readApi<{ data: { id: number; revision: number }[] }>(
      page,
      `dining-rooms/${room.id}/tables`,
    )
  ).data
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Carta',
    color: '#7258df',
    is_active: true,
  })
  const product = (
    await writeApi<{ data: { id: number } }>(page, 'POST', 'products', {
      name: 'Pizza',
      sku: 'PIZZA-SUM',
      category_id: category.id,
      sale_price: '18000',
      currency: 'COP',
      is_active: true,
      is_available: true,
    })
  ).data
  await writeApi(page, 'PUT', 'sales/settings', {
    revision: 1,
    confirmed: true,
    tax_mode: 'none',
    tax_name: 'Prueba',
    tax_rate: '0',
  })
  const otherContext = await browser.newContext({
    storageState: await context.storageState(),
    baseURL: 'http://127.0.0.1:5199',
  })
  const operator = await otherContext.newPage()
  await operator.goto('/terminal/mesas')
  if (process.env.NEXORA_E2E_REVERB === '1')
    await page.addInitScript(() => {
      const original = window.setInterval.bind(window)
      window.setInterval = ((handler: TimerHandler, timeout?: number, ...args: unknown[]) =>
        original(handler, timeout === 5000 ? 600000 : timeout, ...args)) as typeof setInterval
    })
  expect(
    (await readApi<{ data: unknown[] }>(page, `dining-rooms/${room.id}/occupancy`)).data,
  ).toHaveLength(2)
  await page.goto('/terminal/mesas')
  const card = page.locator('.digital-table').filter({ hasText: 'Mesa 1' })
  await expect(card).toContainText('Desocupada', { timeout: 30000 })
  if (process.env.NEXORA_E2E_REVERB === '1')
    await expect(page.getByRole('status').filter({ hasText: 'En vivo' })).toBeVisible({
      timeout: 30000,
    })
  await operator.getByRole('button', { name: 'Ocupar Mesa 1', exact: true }).click()
  const editor = operator.getByRole('dialog', { name: 'Ocupar mesas', exact: true })
  await expect(
    editor.getByRole('spinbutton', { name: 'Personas en la atención' }),
  ).not.toHaveAttribute('required', '')
  await editor
    .getByRole('button', { name: /Guardar|Ocupar|Abrir/ })
    .last()
    .click()
  await expect(editor).toHaveCount(0)
  await expect(card).toContainText('Ocupada')
  const occupancy = await readApi<{
    data: {
      table: { id: number }
      session: { id: number; revision: number; guest_count: number | null } | null
    }[]
  }>(operator, `dining-rooms/${room.id}/occupancy`)
  const attention = occupancy.data.find((e) => e.table.id === tables[0].id)!.session!
  expect(attention.guest_count).toBeNull()
  await writeApi(operator, 'POST', 'orders', {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    channel: 'dine_in',
    currency: 'COP',
    dining_session_id: attention.id,
    dining_session_revision: attention.revision,
    items: [
      { product_id: product.id, product_revision: 1, quantity: 1, expected_unit_price: '18000' },
    ],
  })
  await expect(card.locator('.digital-table-total')).toContainText('18.000')
  await expect(card.locator('.digital-table-author')).toContainText('Registro:')
  const configured = {
    ...defaultTablesLayout,
    tokens: { ...defaultTablesLayout.tokens, columns: 2, gap: 12, card_height: 250 },
    options: {
      ...defaultTablesLayout.options,
      due: true,
      waiter: true,
      kitchen: true,
      history: true,
    },
    field_order: ['due', 'waiter', 'capacity', 'elapsed', 'kitchen', 'history'],
  }
  await writeApi(operator, 'POST', 'studio/tables/draft', {
    idempotency_key: crypto.randomUUID(),
    revision: 0,
    configuration: configured,
  })
  await writeApi(operator, 'POST', 'studio/tables/publish', {
    idempotency_key: crypto.randomUUID(),
    revision: 1,
  })
  await page.reload()
  await expect(card.locator('.digital-table-facts > span').first()).toContainText('Saldo:')
  await expect(page.locator('.dining-occupancy-grid')).toHaveCSS('gap', '12px')
  for (const value of ['compact', 'detailed', 'touch', 'plan']) {
    await page.getByRole('combobox', { name: 'Vista de mesas', exact: true }).selectOption(value)
    await expect(card.locator('.digital-table-total')).toBeVisible()
    await expect(card.locator('.digital-table-author')).toBeVisible()
  }
  await page.getByRole('combobox', { name: 'Vista de mesas', exact: true }).selectOption('detailed')
  const sizes = await page.locator('.digital-table').evaluateAll((nodes) =>
    nodes.map((node) => ({
      w: node.getBoundingClientRect().width,
      h: node.getBoundingClientRect().height,
    })),
  )
  expect(new Set(sizes.map((s) => `${s.w}:${s.h}`)).size).toBe(1)
  await page.screenshot({ path: testInfo.outputPath('mesas-resumen.png') })
  await page.setViewportSize({ width: 390, height: 844 })
  await expect(card.locator('.digital-table-total')).toBeVisible()
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(
    true,
  )
  await page.setViewportSize({ width: 1600, height: 950 })
  await page.goto('/pos')
  await page.getByRole('button', { name: 'Mesas', exact: true }).click()
  const inline = page.getByRole('region', { name: 'Mesas del terminal', exact: true })
  const inlineCard = inline.locator('.digital-table').filter({ hasText: 'Mesa 1' })
  await expect(inlineCard.locator('.digital-table-total')).toContainText('18.000')
  await expect(inline.getByRole('combobox', { name: 'Vista de mesas' })).toHaveValue('compact')
  const panelBox = await inline.boundingBox(),
    cardBox = await inlineCard.boundingBox()
  expect(cardBox!.y - panelBox!.y).toBeLessThan(125)
  expect(cardBox!.height).toBeLessThanOrEqual(150)
  await inline.getByLabel('Buscar mesa', { exact: true }).fill('Mesa 2')
  await expect(inline.locator('.digital-table')).toHaveCount(1)
  await inline.getByLabel('Buscar mesa', { exact: true }).clear()
  await page.screenshot({ path: testInfo.outputPath('mesas-pos-compactas.png') })
  await otherContext.close()
})
