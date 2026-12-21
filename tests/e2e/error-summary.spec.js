// Error summary focus (T-076, Q-026): after a failed submit the "There's a problem" summary
// takes focus with the visible ring; a clean page load moves no focus; summary links still
// take focus to their fields.
import { test, expect, signIn, expectNoAxeViolations } from './fixtures.js';

/** Focus is on the summary, the shared outline shows, and no ancestor clips it. */
async function expectSummaryFocused(page) {
    const summary = page.getByRole('group', { name: "There's a problem" });
    await expect(summary).toBeVisible();
    await expect(summary).toBeFocused();
    await expect(summary).toHaveAttribute('tabindex', '-1');

    const ring = await summary.evaluate((el) => {
        const style = getComputedStyle(el);
        let clippedBy = null;
        for (let node = el.parentElement; node && node !== document.body; node = node.parentElement) {
            const s = getComputedStyle(node);
            if ([s.overflow, s.overflowX, s.overflowY].some((v) => v !== 'visible')) {
                clippedBy = node.tagName + (node.className ? `.${node.className}` : '');
                break;
            }
        }
        return { style: style.outlineStyle, width: style.outlineWidth, clippedBy };
    });
    expect(ring).toEqual({ style: 'solid', width: '2px', clippedBy: null });

    return summary;
}

test.beforeEach(async ({ page }) => {
    await signIn(page);
});

test('volunteer form: a clean load moves no focus; a failed save focuses the summary', async ({ page }) => {
    await page.goto('/volunteers/create');
    await expect(page.locator('[data-error-summary]')).toHaveCount(0);
    expect(await page.evaluate(() => document.activeElement === document.body)).toBe(true);

    // Passes the browser's required checks, fails on the server (no department).
    await page.locator('#first_name').fill('Error');
    await page.locator('#last_name').fill('Summary');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page).toHaveURL(/\/volunteers\/create$/);

    const summary = await expectSummaryFocused(page);
    await expectNoAxeViolations(page, 'volunteer form with errors');

    // The next Tab reaches the first summary link; Enter takes focus to the field.
    await page.keyboard.press('Tab');
    const link = summary.getByRole('link').first();
    await expect(link).toBeFocused();
    const target = (await link.getAttribute('href')).slice(1);
    await page.keyboard.press('Enter');
    await expect(page.locator(`[id="${target}"]`)).toBeFocused();
    await expect(page.locator(`[id="${target}"]`)).toHaveAttribute('type', 'checkbox');
});

test('user form: a failed save focuses the summary and its link reaches the field', async ({ page }) => {
    await page.goto('/users/create');
    await expect(page.locator('[data-error-summary]')).toHaveCount(0);
    expect(await page.evaluate(() => document.activeElement === document.body)).toBe(true);

    // An email that is already taken: valid for the browser, rejected by the server.
    await page.locator('#name').fill('Duplicate Person');
    await page.locator('#email').fill('admin@example.com');
    await page.locator('#password').fill('a-long-enough-password-123');
    await page.locator('#password_confirmation').fill('a-long-enough-password-123');
    await page.locator('main form button[type=submit]').first().click();
    await expect(page).toHaveURL(/\/users\/create$/);

    const summary = await expectSummaryFocused(page);
    await expectNoAxeViolations(page, 'user form with errors');

    await summary.getByRole('link', { name: /email/i }).click();
    await expect(page.locator('#email')).toBeFocused();
    // Leaving the summary drops the forced ring.
    await expect(summary).not.toHaveAttribute('data-focus-visible');
});
