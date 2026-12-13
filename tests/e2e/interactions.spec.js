// Focus management and announcements outside the generic modules (T-046):
// overseer rows on the department form (A-26) and copy buttons (A-21).
import { test, expect, fixtures, signIn, gotoConfirmingPassword } from './fixtures.js';

test.beforeEach(async ({ page }) => {
    await signIn(page);
});

test.describe('overseer rows', () => {
    const rows = (page) => page.locator('#overseers .overseer-row');
    const nameIn = (row) => row.locator('input[name$="[name]"]');

    test('add focuses the new name field; remove moves focus up, or to Add overseer', async ({ page }) => {
        await page.goto('/departments/create');
        const add = page.locator('[data-add-overseer]');
        await expect(rows(page)).toHaveCount(1);

        await add.click();
        await add.click();
        await expect(rows(page)).toHaveCount(3);
        await expect(nameIn(rows(page).nth(2))).toBeFocused();
        // Names stay unique and numbered in order.
        await expect(rows(page).nth(2).locator('[data-remove-overseer]')).toHaveAccessibleName('Remove overseer 3');

        // Removing the last row: focus goes to the row above.
        await rows(page).nth(2).locator('[data-remove-overseer]').click();
        await expect(rows(page)).toHaveCount(2);
        await expect(nameIn(rows(page).nth(1))).toBeFocused();

        // Removing the first row: there's no row above, so focus goes to "Add overseer".
        await rows(page).nth(0).locator('[data-remove-overseer]').focus();
        await page.keyboard.press('Enter');
        await expect(rows(page)).toHaveCount(1);
        await expect(add).toBeFocused();
        await expect(rows(page).nth(0).locator('[data-remove-overseer]')).toHaveAccessibleName('Remove overseer 1');

        // The last remaining row is cleared, not removed, and keeps focus.
        await nameIn(rows(page).nth(0)).fill('Bro A');
        await rows(page).nth(0).locator('[data-remove-overseer]').click();
        await expect(rows(page)).toHaveCount(1);
        await expect(nameIn(rows(page).nth(0))).toHaveValue('');
        await expect(nameIn(rows(page).nth(0))).toBeFocused();
    });
});

test.describe('copy buttons', () => {
    test.use({ permissions: ['clipboard-read', 'clipboard-write'] });

    test('dashboard: visible "Copied", state, and a polite announcement', async ({ page }) => {
        await page.goto('/');
        const live = page.locator('[data-copy-live]');
        await expect(live).toHaveAttribute('role', 'status'); // exists before the first copy
        await expect(live).toHaveText('');

        // Open the first group that has copy fields (some groups, e.g. unknown congregation, don't).
        const panelId = await page.locator('#boe-accordion [data-copy-text]').first()
            .evaluate((el) => el.closest('[role="region"], [id^="boe-"]:not([id$="-button"])').id);
        await page.locator(`[aria-controls="${panelId}"]`).click();
        const button = page.locator(`#${panelId} [data-copy-text]`).first();
        const name = (await button.getAttribute('aria-label')).replace(/^Copy\s+/i, '');

        await button.click();
        await expect(button).toHaveAttribute('data-state', 'copied');
        await expect(button.locator('[data-copy-feedback]')).toHaveText(/Copied/);
        const escaped = name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        await expect(live).toHaveText(new RegExp(`^${escaped}\\s+copied$`, 'i'));
        await expect(button).toHaveAccessibleName(/^Copy /); // the name doesn't change
        expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(await button.getAttribute('data-copy-text'));

        // Resets after 2 s.
        await expect(button).not.toHaveAttribute('data-state', 'copied', { timeout: 4000 });
    });

    test('department share link copy is announced', async ({ page }) => {
        await page.goto(`/departments/${fixtures().share.lockedDepartmentId}/edit`);
        const button = page.getByRole('button', { name: 'Copy share link' });
        await button.click();
        await expect(page.locator('[data-copy-live]')).toHaveText(/share link copied/i);
    });

    test('two-factor setup key copy is announced in its own status region', async ({ page }) => {
        await gotoConfirmingPassword(page, '/profile/two-factor/setup', 'demo-admin-password');
        const button = page.locator('[data-copy-status]');
        const status = page.locator(`#${await button.getAttribute('data-copy-status')}`);
        await button.click();
        await expect(status).toHaveText(await button.getAttribute('data-copy-done'));
    });
});
