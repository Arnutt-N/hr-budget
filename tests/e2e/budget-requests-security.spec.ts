import { test, expect, type Browser, type Cookie, type Page } from '@playwright/test';

/**
 * Security and validation checks for budget requests against the current SPA.
 *
 * Every test creates the data it needs. Credentials come from the environment:
 * E2E_ADMIN_EMAIL / E2E_ADMIN_PASSWORD, and E2E_VIEWER_EMAIL /
 * E2E_VIEWER_PASSWORD. TC08 and TC09 fail, not skip, without the viewer
 * account.
 *
 * The file logs in once per role and reuses the session cookie, because the
 * API allows ten login attempts per minute and email.
 */

const BASE_URL = process.env.BASE_URL || 'http://localhost:5174';
const ADMIN_EMAIL = process.env.E2E_ADMIN_EMAIL;
const ADMIN_PASSWORD = process.env.E2E_ADMIN_PASSWORD;
const VIEWER_EMAIL = process.env.E2E_VIEWER_EMAIL;
const VIEWER_PASSWORD = process.env.E2E_VIEWER_PASSWORD;

let adminCookies: Cookie[] = [];
let viewerCookies: Cookie[] = [];

async function login(page: Page, email?: string, password?: string): Promise<void> {
    if (!email || !password) {
        throw new Error('Set E2E_ADMIN_EMAIL and E2E_ADMIN_PASSWORD, and E2E_VIEWER_* for the viewer tests.');
    }
    await page.goto('/login');
    await page.getByLabel('อีเมล').fill(email);
    await page.getByLabel('รหัสผ่าน', { exact: true }).fill(password);
    await page.getByRole('button', { name: /เข้าสู่ระบบ/ }).click();
    await expect(page).toHaveURL(/dashboard/);
}

async function sessionCookies(browser: Browser, email?: string, password?: string): Promise<Cookie[]> {
    const context = await browser.newContext({ baseURL: BASE_URL });
    const page = await context.newPage();
    await login(page, email, password);
    const cookies = (await context.storageState()).cookies;
    await context.close();
    return cookies;
}

test.beforeAll(async ({ browser }) => {
    adminCookies = await sessionCookies(browser, ADMIN_EMAIL, ADMIN_PASSWORD);
    if (VIEWER_EMAIL && VIEWER_PASSWORD) {
        viewerCookies = await sessionCookies(browser, VIEWER_EMAIL, VIEWER_PASSWORD);
    }
});

/** TC08 and TC09 must fail loudly without the viewer account, never skip. */
function requireViewerCookies(): Cookie[] {
    if (viewerCookies.length === 0) {
        throw new Error(
            'Set E2E_VIEWER_EMAIL and E2E_VIEWER_PASSWORD: TC08 and TC09 need the viewer account.',
        );
    }
    return viewerCookies;
}

test.beforeEach(async ({ context }) => {
    await context.addCookies(adminCookies);
});

async function fillCreateForm(page: Page, title: string): Promise<void> {
    await page.goto('/requests/create');
    await page.locator('#req-title').fill(title);
    await page.getByLabel('แถว 1 ชื่อรายการ').fill('ค่าวัสดุสำนักงาน');
    await page.getByLabel('แถว 1 จำนวน').fill('2');
    await page.getByLabel('แถว 1 ราคาหน่วย').fill('500');
}

/** Submits the filled form and returns the new request id. */
async function submitRequest(page: Page): Promise<number> {
    await page.getByRole('button', { name: 'ส่งอนุมัติ' }).click();
    await page.waitForURL(/\/requests\/\d+$/);
    return Number(new URL(page.url()).pathname.split('/').pop());
}

test.describe('Budget Requests Security', () => {
    test('TC08: a viewer cannot open another user\'s pending request', async ({ page, browser }) => {
        await fillCreateForm(page, `คำขอสำหรับผู้ดู ${Date.now()}`);
        const viewer = requireViewerCookies();
        const id = await submitRequest(page);

        const viewerContext = await browser.newContext({
            baseURL: BASE_URL,
            storageState: { cookies: viewer, origins: [] },
        });
        const viewerPage = await viewerContext.newPage();
        await viewerPage.goto(`/requests/${id}`);

        await expect(viewerPage.getByText('ไม่พบคำของบประมาณ')).toBeVisible();
        await expect(viewerPage.getByRole('button', { name: 'อนุมัติขั้นนี้' })).toHaveCount(0);
        await expect(viewerPage.getByRole('button', { name: 'ปฏิเสธ', exact: true })).toHaveCount(0);
        await viewerContext.close();
    });

    test('TC09: the API refuses a viewer\'s approve call and the request stays pending', async ({ page, browser }) => {
        await fillCreateForm(page, `คำขอทดสอบสิทธิ์ ${Date.now()}`);
        const viewer = requireViewerCookies();
        const id = await submitRequest(page);

        const viewerContext = await browser.newContext({
            baseURL: BASE_URL,
            storageState: { cookies: viewer, origins: [] },
        });
        const viewerPage = await viewerContext.newPage();
        const response = await viewerPage.request.post(`/api/v1/requests/${id}/approval/approve`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            data: {},
        });
        expect(response.status()).toBe(403);
        await viewerContext.close();

        const check = await page.request.get(`/api/v1/requests/${id}`);
        expect((await check.json()).data.request_status).toBe('pending');
    });

    test('TC10: a script payload in the request title renders as text', async ({ page }) => {
        const xssPayload = '<script>alert("XSS")</script>';
        let dialogFired = false;
        page.on('dialog', async (dialog) => {
            dialogFired = true;
            await dialog.dismiss();
        });

        await fillCreateForm(page, xssPayload);
        await page.getByRole('button', { name: 'บันทึกร่าง' }).click();
        await page.waitForURL(/\/requests\/\d+$/);

        await expect(page.getByRole('heading', { level: 2, name: xssPayload })).toBeVisible();
        await expect(page.locator('h2 script')).toHaveCount(0);
        expect(dialogFired).toBe(false);
    });

    test('TC11: a SQL payload in the requests search leaves the list working', async ({ page }) => {
        const sqlPayload = "'; DROP TABLE budget_requests; --";
        const title = `คำขอ TC11 ${Date.now()}`;
        await fillCreateForm(page, title);
        await page.getByRole('button', { name: 'บันทึกร่าง' }).click();
        await page.waitForURL(/\/requests\/\d+$/);

        await page.goto('/requests');
        const search = page.locator('#req-filter-search');
        await search.fill(sqlPayload);
        const payloadResponse = page.waitForResponse((res) => {
            const url = new URL(res.url());
            return url.pathname === '/api/v1/requests' && url.searchParams.get('search') === sqlPayload;
        });
        await search.press('Enter');
        const payloadRes = await payloadResponse;
        expect(payloadRes.status()).toBe(200);
        const payloadBody = await payloadRes.json();
        expect(payloadBody.success).toBe(true);
        expect(payloadBody.data).toEqual([]);
        await expect(page.getByRole('heading', { name: 'คำของบประมาณ' })).toBeVisible();
        await expect(page.getByText('ไม่มีคำของบประมาณ')).toBeVisible();
        await expect(page.getByRole('link', { name: title, exact: true })).toHaveCount(0);

        // The table still answers real searches afterwards.
        await search.fill(title);
        const foundResponse = page.waitForResponse((res) => {
            const url = new URL(res.url());
            return url.pathname === '/api/v1/requests' && url.searchParams.get('search') === title;
        });
        await search.press('Enter');
        const foundRes = await foundResponse;
        expect(foundRes.status()).toBe(200);
        const foundBody = await foundRes.json();
        expect(foundBody.success).toBe(true);
        expect(foundBody.data.map((row: { request_title: string }) => row.request_title)).toContain(title);
        await expect(page.getByRole('link', { name: title, exact: true })).toBeVisible();
    });

    test('TC12: a request without items cannot be saved', async ({ page }) => {
        await page.goto('/requests/create');
        await page.locator('#req-title').fill('คำขอไม่มีรายการ');

        await expect(page.getByRole('button', { name: 'บันทึกร่าง' })).toBeDisabled();
        await expect(page.getByRole('button', { name: 'ส่งอนุมัติ' })).toBeDisabled();
    });

    test('TC13: a negative quantity blocks the submit', async ({ page }) => {
        await fillCreateForm(page, 'คำขอจำนวนติดลบ');
        const quantity = page.getByLabel('แถว 1 จำนวน');
        await quantity.fill('-5');
        await expect(quantity).toHaveJSProperty('validity.rangeUnderflow', true);

        await page.getByRole('button', { name: 'ส่งอนุมัติ' }).click();
        await expect(page).toHaveURL(/\/requests\/create$/);
    });

    test('TC14: a submitted request cannot be edited', async ({ page }) => {
        await fillCreateForm(page, `คำขอส่งแล้ว ${Date.now()}`);
        const id = await submitRequest(page);

        await page.goto(`/requests/${id}/edit`);

        await expect(page).toHaveURL(new RegExp(`/requests/${id}$`));
        await expect(page.getByRole('button', { name: 'บันทึก', exact: true })).toHaveCount(0);
        await expect(page.getByRole('link', { name: 'แก้ไข' })).toHaveCount(0);
    });

    test('TC15: a cookie-authed mutation without the CSRF header is refused', async ({ page }) => {
        await fillCreateForm(page, `คำขอ CSRF ${Date.now()}`);
        const id = await submitRequest(page);

        const response = await page.request.post(`/api/v1/requests/${id}/approval/approve`, { data: {} });

        expect(response.status()).toBe(403);
        expect((await response.json()).error).toBe('Missing CSRF header');
        const check = await page.request.get(`/api/v1/requests/${id}`);
        expect((await check.json()).data.request_status).toBe('pending');
    });

    test('TC16: a request without a title cannot be saved', async ({ page }) => {
        await page.goto('/requests/create');
        await page.getByLabel('แถว 1 ชื่อรายการ').fill('ค่าวัสดุสำนักงาน');

        await expect(page.getByRole('button', { name: 'บันทึกร่าง' })).toBeDisabled();
        await expect(page.getByRole('button', { name: 'ส่งอนุมัติ' })).toBeDisabled();
    });

    test('TC17: the item amount is quantity times unit price', async ({ page }) => {
        await page.goto('/requests/create');
        await page.getByLabel('แถว 1 ชื่อรายการ').fill('เครื่องคิดเลข');
        await page.getByLabel('แถว 1 จำนวน').fill('10');
        await page.getByLabel('แถว 1 ราคาหน่วย').fill('250');

        await expect(page.locator('tbody tr').first()).toContainText('2,500.00');
        await expect(page.getByText('2,500.00 บาท')).toBeVisible();
    });
});
