import { test, expect, type Page } from '@playwright/test';

/**
 * Phase 5 — Disbursement tracking wizard on the Vue SPA.
 *
 * Drives the full 4-step flow as the admin:
 *   Step 1  pick an org + the current fiscal year + month  → create-or-fetch session
 *   Step 2  pick the first activity (radio)                → create-or-fetch record
 *   Step 3  fill one item's allocated/disbursed            → live remaining updates
 *   Step 4  สรุป → บันทึก                                   → success toast, back to list
 *
 * Step 1 controls are PrimeVue Select comboboxes (not native <select>), so
 * every choice is driven by accessible role + label, and the saved amounts and
 * revision are read back from the API afterwards (finding 2 of the 2026-12-07
 * review). create-or-fetch is idempotent (session keyed by org+fy+month,
 * record by session+activity), so the spec is rerun-safe locally.
 */

const ADMIN_EMAIL = 'admin@moj.go.th';
const ADMIN_PASSWORD = 'admin123';

const FISCAL_YEAR = '2569';
const MONTH_LABEL = 'พฤศจิกายน';

async function loginAsAdmin(page: Page): Promise<void> {
  await page.goto('/login');
  await page.fill('input[name="email"]', ADMIN_EMAIL);
  await page.fill('input[name="password"]', ADMIN_PASSWORD);
  await page.click('button[type="submit"]');
  await page.waitForURL('**/dashboard');
}

/**
 * PrimeVue Select renders a button with role=combobox, labelled by
 * `${id}-label` through aria-labelledby. Open it, then pick the option with the
 * given accessible name from the listbox.
 */
async function chooseFromCombobox(page: Page, comboName: string, optionName: string): Promise<void> {
  await page.getByRole('combobox', { name: comboName }).click();
  await page.getByRole('option', { name: optionName, exact: true }).click();
}

/** Step 1: first org, the fiscal year (label may carry " (ปีปัจจุบัน)"), the month. */
async function fillStep1(page: Page): Promise<void> {
  await expect(page.getByRole('heading', { name: /ขั้นที่ 1/ })).toBeVisible();
  await page.getByRole('combobox', { name: 'หน่วยงาน' }).click();
  const orgOptions = page.getByRole('option');
  await expect(orgOptions.first()).toBeVisible();
  await orgOptions.first().click();

  await page.getByRole('combobox', { name: 'ปีงบประมาณ' }).click();
  const yearOption = page.getByRole('option', { name: new RegExp(`^${FISCAL_YEAR}`) });
  await expect(yearOption.first()).toBeVisible();
  await yearOption.first().click();

  await chooseFromCombobox(page, 'เดือน', MONTH_LABEL);
}

test.describe('Disbursement tracking workflow (SPA)', () => {
  test('create session → activity → amounts → save, with persisted values', async ({ page }) => {
    await loginAsAdmin(page);

    await page.goto('/disbursements');
    await expect(
      page.getByRole('heading', { name: 'บันทึกการเบิกจ่ายงบประมาณ' }),
    ).toBeVisible();
    await page.getByRole('button', { name: 'บันทึกการเบิกจ่าย', exact: true }).click();
    await page.waitForURL(/\/disbursements\/wizard$/);

    // --- Step 1: org + fiscal year + month ---
    await fillStep1(page);
    await page.getByRole('button', { name: 'ถัดไป' }).click();

    // --- Step 2: pick the first activity ---
    await expect(page.getByRole('heading', { name: /ขั้นที่ 2/ })).toBeVisible();
    const firstActivity = page.locator('input[type="radio"][name="activity"]').first();
    await expect(firstActivity).toBeVisible();
    await firstActivity.check();
    await page.getByRole('button', { name: 'ถัดไป' }).click();

    // --- Step 3: fill one item's allocated + disbursed ---
    await expect(page.getByRole('heading', { name: /ขั้นที่ 3/ })).toBeVisible();
    // Targets are labelled `${item name} ${field label}` (see the input aria-label).
    const allocated = page.locator('input[aria-label$="จัดสรร"]').first();
    const disbursed = page.locator('input[aria-label$="เบิกจ่าย"]').first();
    await expect(allocated).toBeVisible();
    await allocated.fill('100');
    await disbursed.fill('100');
    await page.getByRole('button', { name: 'ถัดไป' }).click();

    // --- Step 4: summary + save ---
    await expect(page.getByRole('heading', { name: /ขั้นที่ 4/ })).toBeVisible();
    await page.getByRole('button', { name: 'บันทึก' }).click();

    // Success toast, then landed back on the list.
    await expect(page.getByText('บันทึกการเบิกจ่ายสำเร็จ')).toBeVisible();
    await page.waitForURL(/\/disbursements$/);

    // Read back the persisted values through the API, not just the toast.
    // page.request shares the page's cookie jar, so it is the same session.
    const api = page.request;
    const sessions = await api.get('/api/v1/disbursement-sessions', {
      params: { fiscal_year: FISCAL_YEAR, record_month: '11' },
    });
    const sessionBody = await sessions.json();
    const session = (sessionBody.data ?? []).find(
      (row: { record_month: number }) => Number(row.record_month) === 11,
    );
    expect(session, 'the session this run created must be readable back').toBeTruthy();

    const records = await api.get(`/api/v1/disbursement-sessions/${session.id}/activities`);
    const recordBody = await records.json();
    const record = (recordBody.data ?? []).find(
      (row: { record_status: string | null }) => row.record_status === 'completed',
    );
    expect(record, 'the saved record must read back completed').toBeTruthy();

    const detail = await api.get(`/api/v1/disbursement-records/${record.record_id}`);
    const detailBody = await detail.json();
    expect(detailBody.success, JSON.stringify(detailBody)).toBe(true);
    expect(detailBody.data.record.revision).toBeGreaterThanOrEqual(1);

    const amounts = Object.values(detailBody.data.trackings) as Array<{ allocated: string; disbursed: string }>;
    // Money columns come back as decimal strings with a scale-2 suffix ("100.00").
    const saved = amounts.find(
      (row) => Number(row.allocated) === 100 && Number(row.disbursed) === 100,
    );
    expect(saved, 'the amounts typed in Step 3 must be persisted').toBeTruthy();
  });

  // A same-record stale-save race between two browser sessions is not
  // reproducible from E2E here: whichever page opens Step 3 second reseeds the
  // fresh revision from create-or-fetch, so no stale payload is sent and no
  // 409 fires. The conflict UI and the kept draft are covered
  // deterministically in frontend/src/pages/__tests__/DisbursementWizardPage.spec.ts
  // (A3), and the revision check in tests/Unit/Services/DisbursementServiceTest.
});
