import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Turnos: programar y cancelar con reintentos exactos conserva el historial', async ({
  page,
}) => {
  test.setTimeout(120_000)
  await fixtureWorkspace(page, 'Turnos de prueba')
  const context = await readApi<{ branches: { id: number }[]; timezone: string }>(
    page,
    'employee-shifts/context',
  )
  const options = await readApi<{ roles: { id: number; name: string }[] }>(
    page,
    'employees/options',
  )
  await writeApi(page, 'POST', 'employees', {
    idempotency_key: crypto.randomUUID(),
    name: 'Chef de turno',
    email: `chef-${crypto.randomUUID()}@example.test`,
    role_id: options.roles.find((r) => r.name === 'Cocinero')!.id,
    is_active: true,
    branch_ids: [context.branches[0].id],
    password: 'EmpleadoSeguro123',
    password_confirmation: 'EmpleadoSeguro123',
  })
  const date = new Date(Date.now() + 2 * 86400000).toISOString().slice(0, 10)
  await page.goto('/admin/turnos')
  await page.getByRole('button', { name: 'Programar turno', exact: true }).click()
  const editor = page.getByRole('dialog', { name: 'Programar turno', exact: true })
  await editor
    .getByLabel('Empleado del turno', { exact: true })
    .selectOption({ label: 'Chef de turno' })
  await editor.getByLabel('Inicio del turno', { exact: true }).fill(`${date}T09:00`)
  await editor.getByLabel('Fin del turno', { exact: true }).fill(`${date}T13:00`)
  await editor
    .getByLabel('Motivo de programación', { exact: true })
    .fill('Turno acordado con empleado')
  let lose = true
  const sent: string[] = []
  await page.route('**/api/v1/employee-shifts', async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    sent.push(route.request().postData()!)
    if (lose) {
      lose = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await editor.getByRole('button', { name: 'Guardar turno', exact: true }).click()
  await expect(
    editor.getByRole('button', { name: 'Reintentar exactamente', exact: true }),
  ).toBeVisible()
  await expect(editor.getByRole('button', { name: 'Cerrar', exact: true })).toBeDisabled()
  await expect(editor.getByLabel('Inicio del turno', { exact: true })).toBeDisabled()
  await editor.getByRole('button', { name: 'Reintentar exactamente', exact: true }).click()
  await expect(editor).toHaveCount(0)
  const table = page.getByRole('table', { name: 'Turnos de empleados', exact: true })
  await expect(table.getByRole('cell', { name: 'Chef de turno', exact: true })).toBeVisible()
  expect(sent).toHaveLength(2)
  expect(sent[0]).toBe(sent[1])
  const path = `employee-shifts?${new URLSearchParams({ branch_id: String(context.branches[0].id), from: date, to: date, expected_timezone: context.timezone })}`
  const { data: shifts } = await readApi<{
    data: { id: number; employee_name: string; cancellation: unknown }[]
  }>(page, path)
  expect(shifts).toHaveLength(1)
  expect(shifts[0].employee_name).toBe('Chef de turno')
  let loseCancel = true
  const cancellations: string[] = []
  await page.route(`**/api/v1/employee-shifts/${shifts[0].id}/cancel`, async (route) => {
    cancellations.push(route.request().postData()!)
    if (loseCancel) {
      loseCancel = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await table.getByRole('button', { name: 'Cancelar turno', exact: true }).click()
  const cancel = page.getByRole('dialog', { name: 'Cancelar turno programado', exact: true })
  await cancel
    .getByLabel('Motivo de cancelación del turno', { exact: true })
    .fill('Reprogramacion acordada')
  await cancel.getByRole('button', { name: 'Confirmar cancelación del turno', exact: true }).click()
  await expect(
    cancel.getByRole('button', { name: 'Reintentar exactamente', exact: true }),
  ).toBeVisible()
  await expect(cancel.getByRole('button', { name: 'Cerrar', exact: true })).toBeDisabled()
  await cancel.getByRole('button', { name: 'Reintentar exactamente', exact: true }).click()
  await expect(cancel).toHaveCount(0)
  await expect(table.getByRole('cell', { name: 'Cancelado', exact: true })).toBeVisible()
  expect(cancellations).toHaveLength(2)
  expect(cancellations[0]).toBe(cancellations[1])
  const { data: history } = await readApi<{
    data: { id: number; cancellation: { reason: string } }[]
  }>(page, path)
  expect(history).toHaveLength(1)
  expect(history[0].id).toBe(shifts[0].id)
  expect(history[0].cancellation.reason).toBe('Reprogramacion acordada')
})
