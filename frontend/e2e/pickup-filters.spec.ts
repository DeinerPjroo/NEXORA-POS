import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'
test('Pickup state chips combine with server customer search', async ({ page }) => {
  test.setTimeout(120_000)
  await fixtureWorkspace(page, 'Recogidas filtros')
  const { branches } = await readApi<{ branches: { id: number }[] }>(page, 'operations/context')
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Carta',
    color: '#1769cb',
    is_active: true,
  })
  const { data: product } = await writeApi<{ data: { id: number; revision: number } }>(
    page,
    'POST',
    'products',
    {
      name: 'Pizza',
      sku: 'FILTER-PIZZA',
      category_id: category.id,
      sale_price: '18000',
      currency: 'COP',
      is_active: true,
      is_available: true,
    },
  )
  for (const name of ['Laura Gomez', 'Carlos Perez'])
    await writeApi(page, 'POST', 'orders', {
      idempotency_key: crypto.randomUUID(),
      branch_id: branches[0].id,
      channel: 'takeaway',
      currency: 'COP',
      customer_name: name,
      items: [
        {
          product_id: product.id,
          product_revision: product.revision,
          expected_unit_price: '18000',
          quantity: 1,
        },
      ],
    })
  await page.goto('/terminal/recogidas')
  await page.getByRole('button', { name: 'Recogidas', exact: true }).click()
  const panel = page.getByRole('region', { name: 'Recogidas del terminal' })
  await expect(panel.locator('.pos-pickup-card')).toHaveCount(2)
  await panel.getByRole('button', { name: 'Activos', exact: true }).click()
  await expect(panel.locator('.pos-pickup-card')).toHaveCount(2)
  await panel.getByRole('searchbox', { name: 'Buscar cliente' }).fill('Laura')
  await expect(panel.locator('.pos-pickup-card')).toHaveCount(1)
  await expect(panel.locator('.pos-pickup-card')).toContainText('Laura Gomez')
  await expect(panel.locator('.pos-pickup-state')).toContainText('Pendiente')
  await page.screenshot({ path: 'test-results/pickup-filters.png' })
  await panel.getByRole('button', { name: 'Entregado', exact: true }).click()
  await expect(panel.locator('.pos-pickup-card')).toHaveCount(0)
  await panel.getByRole('button', { name: 'Pendiente', exact: true }).click()
  await expect(panel.locator('.pos-pickup-card')).toHaveCount(1)
  await panel.getByRole('searchbox', { name: 'Buscar cliente' }).fill('')
  await expect(panel.locator('.pos-pickup-card')).toHaveCount(2)
})
