import { expect, test, type Page, type Request } from '@playwright/test'

const ADMIN_EMAIL = 'admin@moj.go.th'
const ADMIN_PASSWORD = 'admin123'
// Seeded by tests/e2e/fixtures/fiscal-code-reports.sql; distinct so a wrong-year
// API response cannot make the smoke pass.
const FIXTURE_AMOUNTS: Record<number, number> = {
  2569: Number(process.env.SMOKE_AMOUNT_2569 ?? '150'),
  2570: Number(process.env.SMOKE_AMOUNT_2570 ?? '275'),
}

const baseUrl = new URL(process.env.BASE_URL || 'http://localhost:5174')
// Root base (vite preview / CI) serves the SPA at '/'; a subdirectory deploy
// serves it at '<public-path>/app'. Both shapes are supported here.
const basePath = baseUrl.pathname.replace(/\/$/, '')
const appPrefix = basePath === '' ? '' : basePath.replace(/\/app$/, '') + '/app'
const apiPrefix = appPrefix.replace(/\/app$/, '')

function apiPath(path: string): string {
  return `${apiPrefix}${path}`
}

function fiscalReportPath(request: Request): string | null {
  const url = new URL(request.url())
  const marker = '/reports/fiscal-codes/'
  const index = url.pathname.indexOf(marker)
  return index >= 0 ? url.pathname.slice(index - '/api/v1'.length) : null
}

async function loginAsAdmin(page: Page): Promise<void> {
  await page.goto(`${appPrefix}/login`)
  await page.fill('input[name="email"]', ADMIN_EMAIL)
  await page.fill('input[name="password"]', ADMIN_PASSWORD)
  await page.click('button[type="submit"]')
  await page.waitForURL('**/dashboard')
}

test('fiscal code report smoke', async ({ page }) => {
  const requests: Request[] = []
  page.on('request', (request) => {
    if (fiscalReportPath(request)) requests.push(request)
  })

  await loginAsAdmin(page)

  const consoleErrors: string[] = []
  page.on('console', (message) => {
    if (message.type() !== 'error') return
    const text = message.text()
    if (text.includes('ERR_NAME_NOT_RESOLVED')) return
    consoleErrors.push(text)
  })

  const yearsResponse = await page.request.get(apiPath('/api/v1/reports/fiscal-codes/years'))
  expect(yearsResponse.status()).toBe(200)
  const years = (await yearsResponse.json()).data as { year: number; is_current: boolean }[]
  const currentYear = years.find((year) => year.is_current)?.year
  expect(currentYear, 'fixture must mark 2569 as the current year').toBe(2569)
  expect(
    years.some(({ year, is_current }) => year === 2570 && !is_current),
    'fixture must seed 2570 as a non-current year',
  ).toBe(true)

  await page.goto(`${appPrefix}/fiscal-code-reports`)
  await expect(page.getByRole('heading', { name: 'รหัสงบประมาณ' })).toBeVisible()
  await expect.poll(() => new Set(requests.map(fiscalReportPath)).size).toBe(5)
  await expect(page.getByText(`ประจำปีงบ พ.ศ. ${currentYear}`)).toBeVisible()

  const byPath = new Map<string, URL>()
  for (const request of requests) {
    const path = fiscalReportPath(request)
    if (path) byPath.set(path, new URL(request.url()))
  }

  expect(byPath.has('/api/v1/reports/fiscal-codes/years')).toBe(true)
  expect(byPath.has('/api/v1/reports/fiscal-codes/by-expense-category')).toBe(true)
  expect(byPath.has('/api/v1/reports/fiscal-codes/by-activity')).toBe(true)
  expect(byPath.has('/api/v1/reports/fiscal-codes/by-parent-rollup')).toBe(true)
  expect(byPath.has('/api/v1/reports/fiscal-codes/by-agency')).toBe(true)
  expect(byPath.get('/api/v1/reports/fiscal-codes/by-expense-category')!.searchParams.get('year')).toBe(String(currentYear))
  expect(byPath.get('/api/v1/reports/fiscal-codes/by-activity')!.searchParams.get('year')).toBe(String(currentYear))

  await expect(page.getByText('ปีที่เลือกใช้เฉพาะยอดจัดสรร จำนวนรหัสไม่กรองตามปี · ยอดจัดสรรกรองตามหน่วยงานในขอบเขตสิทธิ์')).toBeVisible()
  // The page intro now states both the scope line and the per-user allocation note.
  await expect(
    page.getByText(/ยอดจัดสรรแสดงเฉพาะหน่วยงานตามสิทธิ์ของผู้ใช้ \(ผู้ดูแลระบบเห็นทุกหน่วยงาน\) · จำนวนรหัสแสดงเป็นข้อมูลกลางทั้งระบบ/),
  ).toBeVisible()
  await expect(page.getByText('จำนวนแถวแผนในปีที่เลือก')).toBeVisible()
  expect(await page.getByText('ไม่กรองตามปี', { exact: true }).count()).toBe(2)

  for (const name of ['by-parent-rollup', 'by-agency']) {
    expect(byPath.get(`/api/v1/reports/fiscal-codes/${name}`)!.searchParams.has('year')).toBe(false)
  }

  await expect(page.getByRole('heading', { name: 'รหัสตามประเภทรายจ่าย' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'รหัสตามกิจกรรมหลัก' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'รหัสลูกต่อรหัสแม่' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'รหัสลูกตามหน่วยงาน' })).toBeVisible()
  await expect(page.getByText('ไม่กรองตามปี').first()).toBeVisible()

  const initialResponse = await page.request.get(
    apiPath('/api/v1/reports/fiscal-codes/by-expense-category'),
  )
  expect(initialResponse.status()).toBe(200)
  const initialRows = (await initialResponse.json()).data as { code: string; allocated_pba: string }[]
  const initialAmount = Number(initialRows.find((row) => row.code === '090')?.allocated_pba)
  expect(initialAmount, 'initial-year API must return the 2569 fixture amount').toBe(FIXTURE_AMOUNTS[2569])

  const targetYear = 2570

  await page.getByRole('combobox', { name: 'เลือกปีงบประมาณ' }).click()
  await page.getByRole('option', { name: `ปีงบ ${targetYear}`, exact: true }).click()

  const hasTargetYear = (request: Request): boolean =>
    new URL(request.url()).searchParams.get('year') === String(targetYear)
  await expect.poll(() => requests.filter(hasTargetYear).length, { timeout: 10000 }).toBe(2)
  const scopedPaths = requests.filter(hasTargetYear).map((request) => fiscalReportPath(request))
  expect(new Set(scopedPaths)).toEqual(
    new Set([
      '/api/v1/reports/fiscal-codes/by-expense-category',
      '/api/v1/reports/fiscal-codes/by-activity',
    ]),
  )
  await expect(page.getByText(`ประจำปีงบ พ.ศ. ${targetYear}`)).toBeVisible()

  const expenseResponse = await page.request.get(
    apiPath(`/api/v1/reports/fiscal-codes/by-expense-category?year=${targetYear}`),
  )
  expect(expenseResponse.status()).toBe(200)
  const expenseRows = (await expenseResponse.json()).data as { code: string; allocated_pba: string }[]
  expect(Array.isArray(expenseRows)).toBe(true)
  const allocationRow = expenseRows.find(({ code }) => code === '090')
  expect(allocationRow, 'no expense row for the 090 smoke fixture').toBeDefined()
  const apiAmount = Number(allocationRow!.allocated_pba)
  expect(Number.isFinite(apiAmount)).toBe(true)
  const expectedAmountValue = FIXTURE_AMOUNTS[targetYear]
  expect(apiAmount, 'API must return the target-year fixture amount').toBe(expectedAmountValue)
  // Format in the browser so ICU data matches the Vue page's formatter.
  const expectedAmount = await page.evaluate(
    (amount) => new Intl.NumberFormat('th-TH', { style: 'currency', currency: 'THB' }).format(amount),
    apiAmount,
  )
  const expenseSection = page.locator('section').filter({
    has: page.getByRole('heading', { name: 'รหัสตามประเภทรายจ่าย' }),
  })
  const matchedRow = expenseSection.getByRole('row').filter({
    has: page.getByRole('cell', { name: allocationRow!.code, exact: true }),
  })
  await expect(matchedRow).toHaveCount(1)
  await expect(matchedRow.getByRole('cell', { name: expectedAmount, exact: true })).toBeVisible()

  const amountColumn = page.getByRole('columnheader', { name: 'งบตาม พ.ร.บ. (บาท)' })
  await expect(amountColumn).toBeVisible()
  await expect(page.getByRole('columnheader', { name: 'งบสุทธิ (บาท)' })).toBeVisible()

  await page.screenshot({ path: 'test-results/fiscal-code-reports-smoke.png', fullPage: true })
  expect(consoleErrors).toEqual([])
})

test('fiscal code report requires authentication', async ({ request }) => {
  for (const name of ['by-expense-category', 'by-activity', 'by-parent-rollup', 'by-agency']) {
    const response = await request.get(apiPath(`/api/v1/reports/fiscal-codes/${name}`))
    expect(response.status()).toBe(401)
  }
})
