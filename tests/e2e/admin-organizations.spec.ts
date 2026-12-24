import { test, expect, type Page } from '@playwright/test';

/** Phase 2 — admin organizations CRUD (DataTable + Dialog). */

const ADMIN_EMAIL = 'admin@moj.go.th';
const ADMIN_PASSWORD = 'admin123';

const STAMP = Date.now().toString(36).slice(-6);
const TEST_CODE = `E2E-${STAMP}`;
const TEST_NAME = `หน่วยงานทดสอบ ${STAMP}`;

async function loginAsAdmin(page: Page): Promise<void> {
    await page.goto('/login');
    await page.fill('input[name="email"]', ADMIN_EMAIL);
    await page.fill('input[name="password"]', ADMIN_PASSWORD);
    await page.click('button[type="submit"]');
    await page.waitForURL('**/dashboard');
}

test.describe.serial('Admin organizations CRUD', () => {
    test.afterAll(async ({ browser }) => {
        // A failed run must not leave its row behind.
        const page = await browser.newPage();
        await loginAsAdmin(page);
        const response = await page.request.get('/api/v1/organizations?per_page=100&org_types=department');
        const { data } = (await response.json()) as { data: { id: number; code: string }[] };
        const row = data.find((unit) => unit.code === TEST_CODE);
        if (row) {
            await page.request.delete(`/api/v1/organizations/${row.id}`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
        }
        await page.close();
    });

    test('list renders and empty form shows Thai zod errors', async ({ page }) => {
        await loginAsAdmin(page);
        await page.goto('/organizations');

        await expect(page.getByRole('heading', { level: 1, name: 'หน่วยงาน' })).toBeVisible({ timeout: 15000 });

        await page.getByRole('button', { name: 'เพิ่มหน่วยงาน' }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog).toBeVisible();

        await dialog.getByRole('button', { name: 'บันทึก' }).click();
        await expect(dialog.getByText('กรุณาระบุรหัสหน่วยงาน')).toBeVisible();
        await expect(dialog.getByText('กรุณาระบุชื่อหน่วยงาน')).toBeVisible();
        await dialog.getByRole('button', { name: 'ยกเลิก' }).click();
    });

    test('create shows toast and row appears', async ({ page }) => {
        await loginAsAdmin(page);
        await page.goto('/organizations');

        await page.getByRole('button', { name: 'เพิ่มหน่วยงาน' }).click();
        const dialog = page.getByRole('dialog');
        await dialog.locator('#org-code').fill(TEST_CODE);
        await dialog.locator('#org-name').fill(TEST_NAME);
        await dialog.locator('#org-type').click();
        await page.getByRole('option', { name: 'กรม', exact: true }).click();
        await dialog.locator('#org-parent').click();
        await page.getByRole('option', { name: 'กระทรวงยุติธรรม', exact: true }).click();
        await dialog.getByRole('button', { name: 'บันทึก' }).click();

        await expect(page.getByText('เพิ่มหน่วยงานสำเร็จ')).toBeVisible({ timeout: 10000 });
        await expect(page.getByRole('row', { name: new RegExp(TEST_CODE) })).toContainText('กระทรวงยุติธรรม');
    });

    test('list only shows ministry and department types', async ({ page }) => {
        await loginAsAdmin(page);
        await page.goto('/organizations');

        await expect(page.getByRole('heading', { level: 1, name: 'หน่วยงาน' })).toBeVisible({ timeout: 15000 });
        await expect(page.getByRole('cell', { name: 'กระทรวง', exact: true }).first()).toBeVisible();
        await expect(page.getByRole('cell', { name: 'สำนัก/กอง', exact: true })).toHaveCount(0);
        await expect(page.getByRole('cell', { name: 'กลุ่มงาน', exact: true })).toHaveCount(0);
        await expect(page.getByRole('cell', { name: 'สำนักงานจังหวัด', exact: true })).toHaveCount(0);
        await expect(page.getByRole('cell', { name: 'สาขา', exact: true })).toHaveCount(0);
    });

    test('edit shows success toast', async ({ page }) => {
        await loginAsAdmin(page);
        await page.goto('/organizations');

        const row = page.getByRole('row', { name: new RegExp(TEST_CODE) });
        await row.getByRole('button', { name: 'แก้ไข' }).click();

        const dialog = page.getByRole('dialog');
        await dialog.locator('#org-abbr').fill('ทดสอบ');
        await dialog.getByRole('button', { name: 'บันทึก' }).click();

        await expect(page.getByText('แก้ไขหน่วยงานสำเร็จ')).toBeVisible();
    });

    test('delete with confirm removes the row', async ({ page }) => {
        await loginAsAdmin(page);
        await page.goto('/organizations');

        const row = page.getByRole('row', { name: new RegExp(TEST_CODE) });
        await row.getByRole('button', { name: 'ลบ' }).click();

        const confirmDialog = page.getByRole('alertdialog');
        await confirmDialog.getByRole('button', { name: 'ลบ' }).click();

        await expect(page.getByText('ลบหน่วยงานสำเร็จ')).toBeVisible();
        await expect(page.getByRole('cell', { name: TEST_CODE })).toBeHidden();
    });
});
