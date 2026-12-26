// "Assigned to me" filter on the Emails page (T-089 §2): links with aria-current, the
// #congregation-filter fragment that brings keyboard users back to the filter, the count
// line, wrapping at 320px and the check icon that marks the current option in forced colours.
import { test, expect, signIn } from './fixtures.js';

const group = (page) => page.getByRole('group', { name: 'Show' });

test.beforeEach(async ({ page }) => {
    await signIn(page);
});

test('a group named "Show" with two links, the current one marked', async ({ page }) => {
    await page.goto('/');
    const all = group(page).getByRole('link', { name: 'All congregations' });
    const mine = group(page).getByRole('link', { name: 'Assigned to me' });
    await expect(all).toHaveAttribute('aria-current', 'page');
    await expect(mine).not.toHaveAttribute('aria-current');
    await expect(page.locator('#congregation-filter-count')).toHaveCount(0);

    await page.goto('/?assigned=me');
    await expect(mine).toHaveAttribute('aria-current', 'page');
    await expect(all).not.toHaveAttribute('aria-current');
    await expect(page.locator('#congregation-filter-count')).toHaveText(/^Showing \d+ of \d+ congregations?\.$/);
    await expect(page).toHaveTitle(/^Emails: assigned to me/);
    // The check icon is decorative.
    await expect(mine.locator('svg')).toHaveAttribute('aria-hidden', 'true');
});

test('Enter on "Assigned to me" reloads filtered and the next Tab is "All congregations"', async ({ page }) => {
    await page.goto('/');
    await group(page).getByRole('link', { name: 'Assigned to me' }).focus();
    await page.keyboard.press('Enter');
    await page.waitForURL(/\/\?assigned=me#congregation-filter$/);
    await expect(page.locator('#congregation-filter')).toBeInViewport();

    await page.keyboard.press('Tab');
    await expect(page.locator(':focus')).toHaveText('All congregations');
    await page.keyboard.press('Shift+Tab');
    await page.keyboard.press('Shift+Tab');
    await expect(page.locator(':focus')).toHaveAttribute('role', 'tab');
});

test('wraps without horizontal scroll at 320px', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await page.goto('/?assigned=me');
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(0);
    for (const name of ['All congregations', 'Assigned to me']) {
        const box = await group(page).getByRole('link', { name }).boundingBox();
        expect(box.height).toBeGreaterThanOrEqual(24);
        expect(box.x + box.width).toBeLessThanOrEqual(320);
    }
});

test('forced colours: the current option keeps its check icon and both have borders', async ({ page }) => {
    await page.emulateMedia({ forcedColors: 'active' });
    await page.goto('/?assigned=me');
    const mine = group(page).getByRole('link', { name: 'Assigned to me' });
    const all = group(page).getByRole('link', { name: 'All congregations' });
    await expect(mine.locator('svg')).toBeVisible();
    await expect(all.locator('svg')).toHaveCount(0);
    for (const link of [mine, all]) {
        const border = await link.evaluate((el) => getComputedStyle(el).borderTopWidth);
        expect(border).toBe('1px');
    }
});
