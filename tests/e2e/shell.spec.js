// Layout shell (T-041): skip link, navbar toggle (disclosure "nav"), theme and user
// dropdowns (disclosure "dropdown") and the About dialog (dialog.js).
import { test, expect, signIn } from './fixtures.js';

test.beforeEach(async ({ page }) => {
    await signIn(page);
});

test('skip link is first and moves focus to main', async ({ page }) => {
    await page.keyboard.press('Tab');
    const skip = page.getByRole('link', { name: 'Skip to main content' });
    await expect(skip).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(page.locator('main#main')).toBeFocused();
});

test('theme dropdown: keys, Escape, outside click, choosing an item', async ({ page }) => {
    const trigger = page.locator('#theme-menu-button');
    const menu = page.locator('#theme-menu');

    await trigger.focus();
    await page.keyboard.press('Enter');
    await expect(trigger).toHaveAttribute('aria-expanded', 'true');
    await expect(menu).toBeVisible();

    await page.keyboard.press('Escape');
    await expect(trigger).toHaveAttribute('aria-expanded', 'false');
    await expect(menu).toBeHidden();
    await expect(trigger).toBeFocused();

    // ArrowDown opens and focuses the first item.
    await page.keyboard.press('ArrowDown');
    await expect(menu.locator('[data-theme-value="light"]')).toBeFocused();

    await page.mouse.click(5, 400);
    await expect(trigger).toHaveAttribute('aria-expanded', 'false');

    await trigger.click();
    await menu.locator('[data-theme-value="dark"]').click();
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
    await expect(menu).toBeHidden();
    await expect(trigger).toBeFocused();
    await expect(trigger).toHaveAccessibleName(/^Theme\s*:\s*Dark$/);
    await expect(menu.locator('[data-theme-value="dark"]')).toHaveAttribute('aria-pressed', 'true');
});

test('user dropdown: Tab moves through items, focus leaving closes it', async ({ page }) => {
    const trigger = page.locator('#user-menu-button');
    await trigger.click();
    await expect(trigger).toHaveAttribute('aria-expanded', 'true');
    await page.keyboard.press('Tab');
    await expect(page.locator('#user-menu a, #user-menu button').first()).toBeFocused();

    // Tab past the last item.
    const items = await page.locator('#user-menu a, #user-menu button').count();
    for (let i = 0; i < items; i++) await page.keyboard.press('Tab');
    await expect(trigger).toHaveAttribute('aria-expanded', 'false');
});

test('About dialog: focus on the heading, Escape and backdrop close, focus returns', async ({ page }) => {
    const open = page.locator('[data-dialog-open="modal-about"]');
    const dialog = page.locator('dialog#modal-about');

    await open.focus();
    await page.keyboard.press('Enter');
    await expect(dialog).toHaveAttribute('open', '');
    await expect(page.locator('#modal-about-title')).toBeFocused();

    await page.keyboard.press('Escape');
    await expect(dialog).not.toHaveAttribute('open', '');
    await expect(open).toBeFocused();

    await open.click();
    await page.mouse.click(5, 5); // the backdrop
    await expect(dialog).not.toHaveAttribute('open', '');
    await expect(open).toBeFocused();

    await open.click();
    await dialog.getByRole('button', { name: 'Close dialog' }).click();
    await expect(dialog).not.toHaveAttribute('open', '');
});

test.describe('narrow screen', () => {
    test.use({ viewport: { width: 375, height: 800 } });

    test('nav toggle: Enter opens, Escape closes and returns focus', async ({ page }) => {
        const toggle = page.locator('[aria-controls="main-nav"]');
        const panel = page.locator('#main-nav');

        await expect(panel).toBeHidden();
        await toggle.focus();
        await page.keyboard.press('Enter');
        await expect(toggle).toHaveAttribute('aria-expanded', 'true');
        await expect(panel).toBeVisible();

        await page.keyboard.press('Tab');
        await expect(panel.getByRole('link').first()).toBeFocused();
        await page.keyboard.press('Escape');
        await expect(toggle).toHaveAttribute('aria-expanded', 'false');
        await expect(panel).toBeHidden();
        await expect(toggle).toBeFocused();
    });
});
