import { test, expect, type Page, type Route } from '@playwright/test';

/**
 * PR-06 (R06) — MTEF menu navigation evidence.
 *
 * Click path under test: AppLayout sidebar `#app-sidebar nav` -> Vue Router
 * -> MtefOverviewPage (route /mtef). Covers PRP live lanes 1, 2, 4, 5, 6, 7
 * and 10 (menu click-through, slow API, failed API, keyboard, mobile drawer,
 * all-admin-menu destinations). Lanes 3, 8, 9 remain open evidence gaps:
 * no reproduced failure was found in the click path, so no UI code changed.
 *
 * Requires a running stack (BASE_URL + API_URL per AGENTS.md boot recipe):
 * with no Vite dev server the error-context shows ERR_CONNECTION_REFUSED,
 * which is the infra failure, not a spec failure.
 */

const ADMIN_EMAIL = 'admin@moj.go.th';
const ADMIN_PASSWORD = 'admin123';

const MTEF_MENU_LABEL = 'ประมาณการล่วงหน้า (MTEF)';
const MTEF_PAGE_TITLE = 'ประมาณการรายจ่ายล่วงหน้า (MTEF)';

async function loginAsAdmin(page: Page): Promise<void> {
  await page.goto('/login');
  await page.fill('input[name="email"]', ADMIN_EMAIL);
  await page.fill('input[name="password"]', ADMIN_PASSWORD);
  await page.click('button[type="submit"]');
  await page.waitForURL('**/dashboard');
}

function sidebar(page: Page) {
  return page.locator('#app-sidebar nav');
}

async function delayMtefApi(route: Route): Promise<void> {
  await new Promise((resolve) => setTimeout(resolve, 3_000));
  await route.continue();
}

test.describe('MTEF navigation (PR-06)', () => {
  test('lane 1+2: sidebar MTEF link lands on /mtef with matching title, then KPI link resolves', async ({ page }) => {
    await loginAsAdmin(page);

    await sidebar(page).getByRole('link', { name: MTEF_MENU_LABEL }).click();
    await page.waitForURL('**/mtef');
    await expect(page).toHaveURL(/\/mtef$/);
    await expect(page.getByRole('heading', { name: MTEF_PAGE_TITLE })).toBeVisible();
    await expect(page).toHaveTitle(/MTEF/);
    await expect(
      sidebar(page).getByRole('link', { name: MTEF_MENU_LABEL }),
    ).toHaveAttribute('aria-current', 'page');

    // Lane 2: the next menu after MTEF (KPI) must land on its own URL.
    await sidebar(page).getByRole('link', { name: /ตัวชี้วัด \(KPI\)/ }).first().click();
    await page.waitForURL('**/kpi');
    await expect(page).toHaveURL(/\/kpi$/);
  });

  test('lane 4: slow MTEF API keeps the sidebar responsive', async ({ page }) => {
    await page.route('**/api/v1/mtef/**', delayMtefApi);
    await loginAsAdmin(page);

    await sidebar(page).getByRole('link', { name: MTEF_MENU_LABEL }).click();
    await page.waitForURL('**/mtef');

    // While the API is still pending, the menu must answer a click.
    await sidebar(page).getByRole('link', { name: /การแจ้งเตือน/ }).click();
    await page.waitForURL('**/notifications');
    await expect(page).toHaveURL(/\/notifications$/);
  });

  test('lane 5: failed MTEF API still lets the user leave the page', async ({ page }) => {
    await page.route('**/api/v1/mtef/**', (route) =>
      route.fulfill({ status: 500, contentType: 'application/json', body: JSON.stringify({ success: false, error: 'stub failure' }) }),
    );
    await loginAsAdmin(page);

    await sidebar(page).getByRole('link', { name: MTEF_MENU_LABEL }).click();
    await page.waitForURL('**/mtef');

    await sidebar(page).getByRole('link', { name: /ตัวชี้วัด \(KPI\)/ }).first().click();
    await page.waitForURL('**/kpi');
    await expect(page).toHaveURL(/\/kpi$/);
  });

  test('lane 6: keyboard Enter on the next menu link reaches the next page', async ({ page }) => {
    await loginAsAdmin(page);
    await sidebar(page).getByRole('link', { name: MTEF_MENU_LABEL }).click();
    await page.waitForURL('**/mtef');

    // Focus is on main after the route change, and Tab from there lands on the
    // page's own controls, so put focus on the link the lane means to activate.
    const kpiLink = sidebar(page).getByRole('link', { name: /ตัวชี้วัด \(KPI\)/ }).first();
    await kpiLink.focus();
    await page.keyboard.press('Enter');

    await page.waitForURL('**/kpi');
    await expect(page).toHaveURL(/\/kpi$/);
    await expect(page.getByRole('heading', { name: /ตัวชี้วัดและผลสัมฤทธิ์ \(KPI\)/ })).toBeVisible();
  });

  test('lane 7: mobile drawer opens, navigates to MTEF, and closes', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await loginAsAdmin(page);

    await page.getByRole('button', { name: 'เปิดเมนู' }).click();
    await expect(sidebar(page)).toBeVisible();

    await sidebar(page).getByRole('link', { name: MTEF_MENU_LABEL }).click();
    await page.waitForURL('**/mtef');
    await expect(page.getByRole('heading', { name: MTEF_PAGE_TITLE })).toBeVisible();

    // Drawer closed on navigation: reopening then Escape must close it.
    await page.getByRole('button', { name: 'เปิดเมนู' }).click();
    await expect(sidebar(page)).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.getByRole('button', { name: 'เปิดเมนู' })).toHaveAttribute('aria-expanded', 'false');

    // The closed drawer keeps its links out of the tab order (#222).
    for (let i = 0; i < 10; i++) await page.keyboard.press('Shift+Tab');
    const focusInDrawer = await page.evaluate(() => !!document.activeElement?.closest('#app-sidebar'));
    expect(focusInDrawer).toBe(false);
  });

  test('lane 10: every admin sidebar link resolves to a real route', async ({ page }) => {
    // 32 client-side navigations against a dev server that compiles each page
    // on first visit. No retries: the wait is on the URL, not on a timer.
    test.setTimeout(120_000);
    await loginAsAdmin(page);

    const hrefs = await sidebar(page)
      .getByRole('link')
      .evaluateAll((els) => els.map((el) => el.getAttribute('href')));
    expect(hrefs.length).toBeGreaterThan(0);

    const failures: string[] = [];
    let previous = new URL(page.url()).pathname;
    for (const href of hrefs) {
      if (!href) continue;
      await sidebar(page).locator(`a[href="${href}"]`).first().click();
      // Wait for the router to commit: the link's own URL, or a guard's redirect.
      await page.waitForURL((url) => url.pathname !== previous || url.pathname === href);
      await expect(page.locator('main h1')).toBeVisible();
      const landed = new URL(page.url()).pathname;
      if (landed !== href) {
        failures.push(`${href} -> ${landed}`);
      }
      previous = landed;
    }
    expect(failures).toEqual([]);
  });
});
