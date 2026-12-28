import { test, expect, type Page } from '@playwright/test';

const ADMIN_EMAIL = process.env.E2E_ADMIN_EMAIL || 'admin@moj.go.th';
const ADMIN_PASSWORD = process.env.E2E_ADMIN_PASSWORD || 'admin123';
const CAPTURE = process.env.CAPTURE_E2E_SCREENSHOTS === '1';

async function loginAsAdmin(page: Page): Promise<void> {
  await page.goto('/login');
  await page.fill('input[name="email"]', ADMIN_EMAIL);
  await page.fill('input[name="password"]', ADMIN_PASSWORD);
  await page.click('button[type="submit"]');
  await page.waitForURL('**/dashboard');
}

test.describe('Dashboard org hierarchy filter', () => {
  test.slow();

  test('cascades ministry -> department -> multi-select divisions, searches by abbreviation/tab, persists via URL, removes chip, and resets', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await loginAsAdmin(page);

    const ministryTrigger = page.locator('[data-test="trigger-ministry"]');
    await expect(ministryTrigger).toBeVisible({ timeout: 20_000 });

    // 1. Ministry
    await ministryTrigger.click();
    await page.locator('#org-filter-ministry-list [role="option"]').filter({ hasText: 'กระทรวงยุติธรรม' }).first().click();

    // 2. Department
    await page.locator('[data-test="trigger-department"]').click();
    await page.locator('#org-filter-dept-list [role="option"]').filter({ hasText: 'สำนักงานปลัดกระทรวงยุติธรรม' }).first().click();

    // 3. Division multi-select: search by abbreviation (บค.)
    await page.locator('[data-test="trigger-division"]').click();
    await page.locator('[data-test="search-division"]').fill('บค.');
    await page.locator('#org-filter-division-list [role="option"]').filter({ hasText: 'กองบริหารทรัพยากรบุคคล' }).first().click();

    // Switch to province tab and search by province name
    await page.locator('[data-test="clear-search-division"]').click();
    await page.locator('[data-test="tab-province"]').click();
    await page.locator('[data-test="search-division"]').fill('เชียงใหม่');
    await page.locator('#org-filter-division-list [role="option"]').filter({ hasText: 'สำนักงานยุติธรรมจังหวัดเชียงใหม่' }).first().click();

    // Close popover with Escape
    await page.keyboard.press('Escape');
    await expect(page.locator('[data-test="popover-division"]')).toBeHidden();

    // Verify 2 chips & URL params
    const chips = page.locator('[data-test^="selected-chip-"]');
    await expect(chips).toHaveCount(2);

    const urlAfterSelect = new URL(page.url());
    expect(urlAfterSelect.searchParams.get('ministry')).toBeTruthy();
    expect(urlAfterSelect.searchParams.get('dept')).toBeTruthy();
    expect((urlAfterSelect.searchParams.get('orgs') || '').split(',').filter(Boolean)).toHaveLength(2);

    if (CAPTURE) {
      await page.waitForTimeout(400);
      await page.screenshot({ path: 'research/e2e-dashboard-1440.png', fullPage: true });
    }

    // Reload and verify URL persistence
    await page.reload();
    await expect(page.locator('[data-test="selected-chips-row"]')).toBeVisible({ timeout: 10_000 });
    await expect(chips).toHaveCount(2);

    // Remove one chip
    await page.locator('[data-test^="remove-chip-"]').first().click();
    await expect(chips).toHaveCount(1);

    // Reset all filters
    await page.locator('[data-test="reset-org-filter"]').click();
    await expect(page.locator('[data-test="selected-chips-row"]')).toBeHidden();
    const urlAfterReset = new URL(page.url());
    expect(urlAfterReset.searchParams.get('ministry')).toBeNull();
    expect(urlAfterReset.searchParams.get('dept')).toBeNull();
    expect(urlAfterReset.searchParams.get('orgs')).toBeNull();
  });

  test('renders without horizontal overflow on 390px mobile viewport', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await loginAsAdmin(page);

    await expect(page.locator('[data-test="trigger-ministry"]')).toBeVisible({ timeout: 20_000 });
    await page.waitForTimeout(400);

    const hasOverflow = await page.evaluate(
      () => document.documentElement.scrollWidth > document.documentElement.clientWidth,
    );
    expect(hasOverflow).toBe(false);

    if (CAPTURE) {
      await page.screenshot({ path: 'research/e2e-dashboard-390.png', fullPage: true });
    }
  });
});
