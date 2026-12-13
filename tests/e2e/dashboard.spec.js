// Dashboard (T-044): tabs (tabs.js) and the accordion (disclosure.js "accordion").
import { test, expect, signIn } from './fixtures.js';

test.beforeEach(async ({ page }) => {
    await signIn(page);
    await page.goto('/');
});

test('tabs: roving tabindex, arrows wrap, Home/End, one Tab stop', async ({ page }) => {
    const tabs = page.getByRole('tablist').first().getByRole('tab');
    const count = await tabs.count();
    expect(count).toBeGreaterThan(1);

    const first = tabs.first();
    const last = tabs.last();
    await expect(first).toHaveAttribute('aria-selected', 'true');
    await expect(first).toHaveAttribute('tabindex', '0');
    await expect(last).toHaveAttribute('tabindex', '-1');

    await first.focus();
    await page.keyboard.press('ArrowRight');
    const second = tabs.nth(1);
    await expect(second).toBeFocused();
    await expect(second).toHaveAttribute('aria-selected', 'true');
    await expect(first).toHaveAttribute('aria-selected', 'false');
    await expect(page.locator(`#${await second.getAttribute('aria-controls')}`)).toBeVisible();
    await expect(page.locator(`#${await first.getAttribute('aria-controls')}`)).toBeHidden();

    await page.keyboard.press('Home');
    await expect(first).toBeFocused();
    await page.keyboard.press('ArrowLeft'); // wraps
    await expect(last).toBeFocused();
    await page.keyboard.press('End');
    await expect(last).toBeFocused();

    // Tab leaves the tablist for the selected panel (tabindex 0), not the next tab.
    await page.keyboard.press('Tab');
    await expect(page.locator(`#${await last.getAttribute('aria-controls')}`)).toBeFocused();
});

test('accordion: Enter/Space toggle, one open at a time, regions follow', async ({ page }) => {
    const buttons = page.locator('#boe-accordion [data-disclosure="accordion"]');
    expect(await buttons.count()).toBeGreaterThan(1);
    const a = buttons.nth(0);
    const b = buttons.nth(1);
    const panelOf = async (button) => page.locator(`#${await button.getAttribute('aria-controls')}`);

    await a.focus();
    await page.keyboard.press('Enter');
    await expect(a).toHaveAttribute('aria-expanded', 'true');
    await expect(await panelOf(a)).toBeVisible();

    await b.focus();
    await page.keyboard.press('Space');
    await expect(b).toHaveAttribute('aria-expanded', 'true');
    await expect(a).toHaveAttribute('aria-expanded', 'false');
    await expect(await panelOf(a)).toBeHidden();

    await page.keyboard.press('Enter');
    await expect(b).toHaveAttribute('aria-expanded', 'false');
    await expect(await panelOf(b)).toBeHidden();
});

test.describe('reduced motion', () => {
    test.use({ reducedMotion: 'reduce' });

    test('the accordion chevron does not animate', async ({ page }) => {
        const chevron = page.locator('#boe-accordion [data-disclosure="accordion"] svg').first();
        // transition-none: no property animates (the duration may stay set).
        const { property, duration } = await chevron.evaluate((el) => ({
            property: getComputedStyle(el).transitionProperty,
            duration: getComputedStyle(el).transitionDuration,
        }));
        expect(property === 'none' || duration.split(',').every((d) => parseFloat(d) === 0)).toBe(true);
    });
});
