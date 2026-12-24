import { test, expect, type Locator, type Page } from '@playwright/test';

/** สำนัก/กอง menu: the organization tree under one department (TreeTable + Dialog). */

const ADMIN_EMAIL = 'admin@moj.go.th';
const ADMIN_PASSWORD = 'admin123';

const STAMP = Date.now().toString(36).slice(-6);
const DIVISION_CODE = `DIV-${STAMP}`;
const DIVISION_NAME = `กองทดสอบ ${STAMP}`;
const SUB_CODE = `SUB-${STAMP}`;
const SUB_NAME = `กลุ่มงานทดสอบ ${STAMP}`;

async function loginAsAdmin(page: Page): Promise<void> {
    await page.goto('/login');
    await page.fill('input[name="email"]', ADMIN_EMAIL);
    await page.fill('input[name="password"]', ADMIN_PASSWORD);
    await page.click('button[type="submit"]');
    await page.waitForURL('**/dashboard');
}

/** The tree for the first department, narrowed to the rows this run created. */
async function openOwnUnits(page: Page): Promise<void> {
    await loginAsAdmin(page);
    await page.goto('/divisions');
    await page.getByRole('searchbox', { name: 'ค้นหาหน่วยงาน' }).fill(STAMP);
}

const unitRow = (page: Page, code: string): Locator =>
    page.getByRole('row').filter({ has: page.getByRole('cell', { name: code, exact: true }) });

const toast = (page: Page, text: string): Locator => page.getByText(text, { exact: true });

async function addUnit(page: Page, code: string, name: string): Promise<void> {
    const dialog = page.getByRole('dialog');
    await dialog.locator('#unit-code').fill(code);
    await dialog.locator('#unit-name').fill(name);
    await dialog.getByRole('button', { name: 'บันทึก' }).click();
    await expect(toast(page, 'เพิ่มสำนัก/กองสำเร็จ')).toBeVisible({ timeout: 10000 });
}

/** A PrimeVue Select ignores clicks while its options load, so retry until it opens. */
async function openUnitPicker(page: Page): Promise<void> {
    const list = page.getByRole('listbox');
    await expect(async () => {
        if ((await list.count()) === 0) await page.getByRole('combobox', { name: 'เลือกหน่วยงาน' }).click();
        await expect(list).toBeVisible({ timeout: 1000 });
    }).toPass({ timeout: 30000 });
}

async function confirmDelete(page: Page, code: string): Promise<void> {
    await unitRow(page, code).getByRole('button', { name: 'ลบ', exact: true }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'ลบ', exact: true }).click();
}

test.describe.serial('Admin สำนัก/กอง tree', () => {
    test.afterAll(async ({ browser }) => {
        // A failed run must not leave its rows behind; children go first.
        const page = await browser.newPage();
        await loginAsAdmin(page);
        const response = await page.request.get('/api/v1/organizations?per_page=100&org_types=division,section');
        const { data } = (await response.json()) as { data: { id: number; code: string }[] };
        for (const code of [SUB_CODE, DIVISION_CODE]) {
            const row = data.find((unit) => unit.code === code);
            if (row) {
                await page.request.delete(`/api/v1/organizations/${row.id}`, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });
            }
        }
        await page.close();
    });

    test('tree renders and empty form shows Thai zod errors', async ({ page }) => {
        await loginAsAdmin(page);
        await page.goto('/divisions');

        await expect(page.getByRole('heading', { level: 1, name: 'สำนัก/กอง' })).toBeVisible({ timeout: 15000 });

        await page.getByRole('button', { name: 'เพิ่มสำนัก/กอง' }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog).toBeVisible();

        await dialog.getByRole('button', { name: 'บันทึก' }).click();
        await expect(dialog.getByText('กรุณาระบุรหัส', { exact: true })).toBeVisible();
        await expect(dialog.getByText('กรุณาระบุชื่อหน่วยงาน')).toBeVisible();
        await dialog.getByRole('button', { name: 'ยกเลิก' }).click();
    });

    test('a new สำนัก/กอง reaches other pages without a reload', async ({ page }) => {
        // Two pages that each load the whole unit list, on a cold dev server.
        test.slow();
        await loginAsAdmin(page);
        // Load another page's picker first, so its list is already cached.
        await page.goto('/plan-vs-actual');
        await openUnitPicker(page);
        await expect(page.getByRole('option').nth(1)).toBeVisible({ timeout: 15000 });
        await page.keyboard.press('Escape');

        await page.getByRole('link', { name: 'สำนัก/กอง', exact: true }).click();
        await page.getByRole('button', { name: 'เพิ่มสำนัก/กอง' }).click();
        await addUnit(page, DIVISION_CODE, DIVISION_NAME);
        await page.getByRole('searchbox', { name: 'ค้นหาหน่วยงาน' }).fill(STAMP);
        await expect(unitRow(page, DIVISION_CODE)).toBeVisible();

        await page.getByRole('link', { name: 'แผนเทียบผลเบิกจ่าย' }).click();
        await openUnitPicker(page);
        await expect(page.getByRole('option', { name: DIVISION_NAME })).toBeVisible({ timeout: 15000 });
    });

    test('adds a sub-unit under the กอง', async ({ page }) => {
        await openOwnUnits(page);

        await unitRow(page, DIVISION_CODE).getByRole('button', { name: 'เพิ่มหน่วยย่อย' }).click();
        await addUnit(page, SUB_CODE, SUB_NAME);

        await expect(unitRow(page, SUB_CODE)).toContainText('กลุ่มงาน');
    });

    test('closing the กอง closes its sub-unit, reopening does not', async ({ page }) => {
        await openOwnUnits(page);

        const divisionSwitch = page.getByRole('switch', { name: `สลับสถานะ ${DIVISION_NAME}` });
        const confirmDialog = page.getByRole('alertdialog');

        await divisionSwitch.click();
        await expect(confirmDialog).toContainText('หน่วยย่อยที่เปิดอยู่อีก 1 หน่วย');
        await confirmDialog.getByRole('button', { name: 'ยกเลิก' }).click();
        await expect(confirmDialog).toBeHidden();
        await expect(divisionSwitch).toBeChecked();

        await divisionSwitch.click();
        await confirmDialog.getByRole('button', { name: 'ปิดใช้งาน', exact: true }).click();
        await expect(toast(page, 'ปิดใช้งานหน่วยงานและหน่วยย่อยทั้งหมดแล้ว')).toBeVisible();
        await expect(unitRow(page, DIVISION_CODE)).toHaveCount(0);
        await expect(unitRow(page, SUB_CODE)).toHaveCount(0);

        await page.getByRole('checkbox', { name: 'แสดงที่ปิดใช้งาน' }).check();
        await expect(unitRow(page, DIVISION_CODE)).toContainText('ไม่ใช้งาน');
        await expect(unitRow(page, SUB_CODE)).toContainText('ไม่ใช้งาน');

        await page.getByRole('switch', { name: `สลับสถานะ ${DIVISION_NAME}` }).click();
        await expect(toast(page, 'เปิดใช้งานหน่วยงานแล้ว')).toBeVisible();
        await expect(unitRow(page, DIVISION_CODE)).not.toContainText('ไม่ใช้งาน');
        await expect(unitRow(page, SUB_CODE)).toContainText('ไม่ใช้งาน');
    });

    test('edit shows success toast', async ({ page }) => {
        await openOwnUnits(page);

        await unitRow(page, DIVISION_CODE).getByRole('button', { name: 'แก้ไข' }).click();
        const dialog = page.getByRole('dialog');
        await dialog.locator('#unit-abbr').fill('ทดสอบ');
        await dialog.getByRole('button', { name: 'บันทึก' }).click();

        await expect(toast(page, 'แก้ไขสำนัก/กองสำเร็จ')).toBeVisible();
        await expect(unitRow(page, DIVISION_CODE)).toContainText('(ทดสอบ)');
    });

    test('a กลุ่มงาน can be raised to สำนัก/กอง and put back', async ({ page }) => {
        await openOwnUnits(page);
        await page.getByRole('checkbox', { name: 'แสดงที่ปิดใช้งาน' }).check();
        const dialog = page.getByRole('dialog');
        const pick = async (field: string, option: string): Promise<void> => {
            await dialog.getByRole('combobox', { name: field }).click();
            await page.getByRole('option', { name: option, exact: true }).click();
        };

        await unitRow(page, SUB_CODE).getByRole('button', { name: 'แก้ไข' }).click();
        await pick('ประเภท', 'สำนัก/กอง');
        await dialog.getByRole('button', { name: 'บันทึก' }).click();
        await expect(dialog).toBeHidden();
        await expect(unitRow(page, SUB_CODE)).toContainText('สำนัก/กอง');

        await unitRow(page, SUB_CODE).getByRole('button', { name: 'แก้ไข' }).click();
        await pick('ประเภท', 'กลุ่มงาน');
        await pick('ต้นสังกัด', DIVISION_NAME);
        await dialog.getByRole('button', { name: 'บันทึก' }).click();
        await expect(dialog).toBeHidden();
        await expect(unitRow(page, SUB_CODE)).toContainText('กลุ่มงาน');
    });

    test('a กอง with a sub-unit cannot be deleted; emptied, it can', async ({ page }) => {
        await openOwnUnits(page);
        await page.getByRole('checkbox', { name: 'แสดงที่ปิดใช้งาน' }).check();

        await confirmDelete(page, DIVISION_CODE);
        await expect(page.getByText('ลบไม่ได้ เพราะยังมีหน่วยงานย่อยอยู่ภายใต้หน่วยงานนี้')).toBeVisible();
        await expect(unitRow(page, DIVISION_CODE)).toBeVisible();

        await confirmDelete(page, SUB_CODE);
        await expect(unitRow(page, SUB_CODE)).toHaveCount(0);
        await confirmDelete(page, DIVISION_CODE);
        await expect(unitRow(page, DIVISION_CODE)).toHaveCount(0);
        await expect(toast(page, 'ลบสำนัก/กองสำเร็จ').first()).toBeVisible();
    });
});
