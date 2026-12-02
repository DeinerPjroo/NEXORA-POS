import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Asistencia: entrada y salida observadas con reintentos exactos e historia intacta', async ({
  page,
}) => {
  test.setTimeout(120_000)
  await fixtureWorkspace(page, 'Asistencia de prueba')
  const context = await readApi<{ branches: { id: number }[]; timezone: string }>(
    page,
    'employee-attendances/context',
  )
  const options = await readApi<{ roles: { id: number; name: string }[] }>(
    page,
    'employees/options',
  )
  await writeApi(page, 'POST', 'employees', {
    idempotency_key: crypto.randomUUID(),
    name: 'Chef presente',
    email: `attendance-${crypto.randomUUID()}@example.test`,
    role_id: options.roles.find((r) => r.name === 'Cocinero')!.id,
    is_active: true,
    branch_ids: [context.branches[0].id],
    password: 'EmpleadoSeguro123',
    password_confirmation: 'EmpleadoSeguro123',
  })
  await page.goto('/admin/asistencia')
  await page.getByRole('button', { name: 'Registrar entrada', exact: true }).click()
  const editor = page.getByRole('dialog', { name: 'Registrar entrada de empleado', exact: true })
  await editor
    .getByLabel('Empleado de la entrada', { exact: true })
    .selectOption({ label: 'Chef presente' })
  await editor
    .getByLabel('Motivo de entrada', { exact: true })
    .fill('Presencia observada por supervisor')
  await editor
    .getByRole('checkbox', { name: 'Confirmo que el empleado está presente ahora.', exact: true })
    .check()
  let loseEntry = true
  const entries: string[] = []
  await page.route('**/api/v1/employee-attendances', async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    entries.push(route.request().postData()!)
    if (loseEntry) {
      loseEntry = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await editor.getByRole('button', { name: 'Confirmar entrada observada', exact: true }).click()
  await expect(
    editor.getByRole('button', { name: 'Reintentar exactamente', exact: true }),
  ).toBeVisible()
  await expect(editor.getByRole('button', { name: 'Cerrar', exact: true })).toBeDisabled()
  await expect(editor.getByLabel('Motivo de entrada', { exact: true })).toBeDisabled()
  await editor.getByRole('button', { name: 'Reintentar exactamente', exact: true }).click()
  await expect(editor).toHaveCount(0)
  expect(entries).toHaveLength(2)
  expect(entries[0]).toBe(entries[1])
  expect(JSON.parse(entries[0])).not.toHaveProperty('started_at')
  const table = page.getByRole('table', { name: 'Marcas de asistencia', exact: true })
  await expect(table.getByRole('cell', { name: 'Entrada abierta', exact: true })).toBeVisible()
  const from = await page.getByLabel('Asistencia desde', { exact: true }).inputValue()
  const to = await page.getByLabel('Asistencia hasta', { exact: true }).inputValue()
  const path = `employee-attendances?${new URLSearchParams({ branch_id: String(context.branches[0].id), from, to, expected_timezone: context.timezone })}`
  const { data: before } = await readApi<{
    data: { id: number; employee_name: string; started_at: string }[]
  }>(page, path)
  expect(before).toHaveLength(1)
  expect(before[0].employee_name).toBe('Chef presente')
  let loseExit = true
  const exits: string[] = []
  await page.route(`**/api/v1/employee-attendances/${before[0].id}/leave`, async (route) => {
    exits.push(route.request().postData()!)
    if (loseExit) {
      loseExit = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await table.getByRole('button', { name: 'Registrar salida', exact: true }).click()
  const leave = page.getByRole('dialog', { name: 'Registrar salida de empleado', exact: true })
  await leave
    .getByLabel('Motivo de salida', { exact: true })
    .fill('Salida observada por supervisor')
  await leave
    .getByRole('checkbox', { name: 'Confirmo que el empleado salió realmente.', exact: true })
    .check()
  await leave.getByRole('button', { name: 'Confirmar salida observada', exact: true }).click()
  await expect(
    leave.getByRole('button', { name: 'Reintentar exactamente', exact: true }),
  ).toBeVisible()
  await expect(leave.getByRole('button', { name: 'Cerrar', exact: true })).toBeDisabled()
  await leave.getByRole('button', { name: 'Reintentar exactamente', exact: true }).click()
  await expect(leave).toHaveCount(0)
  expect(exits).toHaveLength(2)
  expect(exits[0]).toBe(exits[1])
  expect(JSON.parse(exits[0])).not.toHaveProperty('ended_at')
  await expect(table.getByRole('button', { name: 'Registrar salida', exact: true })).toHaveCount(0)
  const { data: after } = await readApi<{
    data: {
      id: number
      started_at: string
      departure: { ended_at: string; elapsed_seconds: number; reason: string }
    }[]
  }>(page, path)
  expect(after).toHaveLength(1)
  expect(after[0].id).toBe(before[0].id)
  expect(after[0].started_at).toBe(before[0].started_at)
  expect(after[0].departure.reason).toBe('Salida observada por supervisor')
  expect(after[0].departure.elapsed_seconds).toBe(
    (Date.parse(after[0].departure.ended_at) - Date.parse(before[0].started_at)) / 1000,
  )
})
