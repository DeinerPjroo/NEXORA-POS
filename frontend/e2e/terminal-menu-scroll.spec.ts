import { test, expect } from '@playwright/test'
import { fixtureWorkspace, writeApi } from './helpers'

test('Terminal menu fills height and scrolls through products without pagination', async ({
  page,
}) => {
  test.setTimeout(180_000)
  await fixtureWorkspace(page, 'Menu continuo')
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Carta scroll',
    color: '#1769cb',
    is_active: true,
  })
  for (let i = 1; i <= 40; i++)
    await writeApi(page, 'POST', 'products', {
      name: `Comida ${String(i).padStart(2, '0')}`,
      sku: `SCROLL-${i}`,
      category_id: category.id,
      sale_price: '18000',
      currency: 'COP',
      is_active: true,
      is_available: true,
    })
  await page.setViewportSize({ width: 1920, height: 1080 })
  await page.goto('/pos')
  const grid = page.locator('.order-menu-grid')
  await expect(grid.locator('.order-product').first()).toBeVisible()
  await expect(page.getByText('Pagina 1 de', { exact: false })).toHaveCount(0)
  expect(await grid.evaluate((el) => getComputedStyle(el).scrollbarWidth)).toBe('none')
  const bounds = await grid.boundingBox()
  expect(bounds!.height).toBeGreaterThan(700)
  await grid.evaluate((el) => {
    el.scrollTop = el.scrollHeight
  })
  await expect(grid.locator('.order-product')).toHaveCount(40)
  await grid.evaluate((el) => {
    el.scrollTop = el.scrollHeight
  })
  await expect(
    grid.getByRole('button', { name: 'Agregar Comida 40', exact: true }),
  ).toBeInViewport()
  await page.screenshot({ path: 'test-results/terminal-menu-scroll.png' })
  await page.locator('.order-menu .search-input input').fill('Comida 01')
  await expect(grid.locator('.order-product')).toHaveCount(1)
  await expect(grid.locator('.order-product').first()).toContainText('Comida 01')
})
