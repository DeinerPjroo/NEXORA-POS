import { test, expect, type Locator } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'
import { defaultTablesLayout } from '../src/features/studio/tables-layout'

async function expectFilled(grid: Locator) {
  await expect
    .poll(() =>
      grid.evaluate((element) => {
        const box = element.getBoundingClientRect()
        const styles = getComputedStyle(element)
        const cards = [...element.querySelectorAll('.digital-table')].map((card) =>
          card.getBoundingClientRect(),
        )
        if (!cards.length) return 999
        const top = Math.min(...cards.map((card) => card.top))
        const right = Math.max(
          ...cards.filter((card) => Math.abs(card.top - top) < 2).map((card) => card.right),
        )
        const floor = element.parentElement!.getBoundingClientRect()
        return Math.max(
          Math.abs(box.width - floor.width),
          Math.abs(right - (box.left + element.clientWidth - parseFloat(styles.paddingRight))),
        )
      }),
    )
    .toBeLessThan(3)
  const sizes = await grid
    .locator('.digital-table')
    .evaluateAll((cards) => cards.map((card) => Math.round(card.getBoundingClientRect().width)))
  expect(Math.max(...sizes) - Math.min(...sizes)).toBeLessThanOrEqual(1)
}

test('Mesas inline aprovechan todo el ancho con columnas automaticas y Studio', async ({
  page,
}) => {
  test.setTimeout(120_000)
  await page.setViewportSize({ width: 1440, height: 850 })
  await fixtureWorkspace(page, 'Mesas sin franja vacia')
  const { branches } = await readApi<{ branches: { id: number }[] }>(page, 'operations/context')
  const { data: room } = await writeApi<{ data: { id: number } }>(page, 'POST', 'dining-rooms', {
    idempotency_key: crypto.randomUUID(),
    branch_id: branches[0].id,
    name: 'Salon ancho',
    color: '#7255db',
    is_active: true,
  })
  for (let index = 0; index < 6; index++) {
    await writeApi(page, 'POST', `dining-rooms/${room.id}/tables`, {
      idempotency_key: crypto.randomUUID(),
      room_revision: index + 1,
      name: `Mesa ${index + 1}`,
      shape: 'square',
      capacity: 4,
      color: '#258ca7',
      is_active: true,
    })
  }
  await page.goto('/pos')
  const panel = page.getByRole('region', { name: 'Mesas del terminal', exact: true })
  await expect(panel).toBeVisible()
  const grid = panel.locator('.dining-occupancy-grid')
  expect(await grid.evaluate((el) => getComputedStyle(el).scrollbarWidth)).toBe('none')
  expect(await panel.evaluate((el) => getComputedStyle(el).scrollbarGutter)).toBe('auto')
  await expect(grid.locator('.digital-table')).toHaveCount(6)
  await expectFilled(grid)
  await expect(grid.locator('.digital-table-state').first()).toHaveText('Desocupada')
  const config = {
    ...defaultTablesLayout,
    tokens: { ...defaultTablesLayout.tokens, card_width: 170, columns: 3 },
  }
  await writeApi(page, 'POST', 'studio/tables/draft', {
    idempotency_key: crypto.randomUUID(),
    revision: 0,
    configuration: config,
  })
  await writeApi(page, 'POST', 'studio/tables/publish', {
    idempotency_key: crypto.randomUUID(),
    revision: 1,
  })
  await page.reload()
  await expect(panel.locator('.digital-floor')).toHaveAttribute('data-fixed-columns', 'true', {
    timeout: 30000,
  })
  await expectFilled(grid)
  expect((await grid.locator('.digital-table').first().boundingBox())!.height).toBeLessThanOrEqual(
    150,
  )
  await page.screenshot({ path: 'test-results/pos-tables-fill.png' })
  await panel
    .getByRole('combobox', { name: 'Vista de mesas', exact: true })
    .selectOption('detailed')
  await expectFilled(grid)
  await panel.getByRole('combobox', { name: 'Vista de mesas', exact: true }).selectOption('plan')
  await expect(grid.locator('.digital-table').first()).toHaveCSS('width', '170px')
})
