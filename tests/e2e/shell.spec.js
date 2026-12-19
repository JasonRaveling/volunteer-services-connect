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
    await expect(trigger).toHaveAccessibleName('Theme: Dark');
    await expect(menu.locator('[data-theme-value="dark"]')).toHaveAttribute('aria-pressed', 'true');
});

// T-051: an icon-only button left of About; the icon and name show the current choice.
const visibleThemeIcons = (trigger) => trigger.locator('[data-theme-icon]').evaluateAll(
    (icons) => icons.filter((i) => getComputedStyle(i).display !== 'none').map((i) => i.dataset.themeIcon));

test('theme button: icon and name follow the choice without a reload', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    const trigger = page.locator('#theme-menu-button');
    const about = page.getByRole('button', { name: 'About' });
    await expect(trigger).toHaveAccessibleName('Theme: Auto');
    expect(await visibleThemeIcons(trigger)).toEqual(['auto']);

    const t = await trigger.boundingBox();
    const a = await about.boundingBox();
    expect(t.x + t.width).toBeLessThanOrEqual(a.x);
    expect(t.width).toBeGreaterThanOrEqual(24);
    expect(t.height).toBeGreaterThanOrEqual(24);
    await expect(trigger.locator('.icon-caret')).toHaveCount(0);

    for (const [value, name] of [['light', 'Light'], ['dark', 'Dark'], ['auto', 'Auto']]) {
        await trigger.focus();
        await page.keyboard.press('Space');
        await page.locator('#theme-menu').getByRole('button', { name, exact: true }).press('Enter');
        await expect(trigger).toBeFocused();
        await expect(trigger).toHaveAccessibleName(`Theme: ${name}`);
        expect(await visibleThemeIcons(trigger)).toEqual([value]);
    }

    // The stored choice shows the right icon from the first paint after a reload.
    await trigger.click();
    await page.locator('#theme-menu [data-theme-value="dark"]').click();
    await page.reload();
    await expect(page.locator('html')).toHaveAttribute('data-theme-choice', 'dark');
    expect(await visibleThemeIcons(trigger)).toEqual(['dark']);
    await expect(trigger).toHaveAccessibleName('Theme: Dark');
});

test('theme button works in the stacked (mobile) nav', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.getByRole('button', { name: 'Toggle navigation' }).click();
    const trigger = page.locator('#theme-menu-button');
    await expect(trigger).toBeVisible();
    const t = await trigger.boundingBox();
    const a = await page.getByRole('button', { name: 'About' }).boundingBox();
    expect(t.x + t.width).toBeLessThanOrEqual(a.x);

    await trigger.click();
    const menu = page.locator('#theme-menu');
    const box = await menu.boundingBox();
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(375);
    await menu.locator('[data-theme-value="light"]').click();
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'light');
    await expect(trigger).toHaveAccessibleName('Theme: Light');
    expect(await visibleThemeIcons(trigger)).toEqual(['light']);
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

// Phase 5 (T-046): with Bootstrap gone, every control's keyboard focus is the one 2px indigo
// outline from app.css: no 3px rule, no focus box-shadow on top. Skip-link target <main>
// stays unringed. Icons stay inline (Preflight would make SVGs blocks).
test('one 2px focus outline, no focus shadows, inline icons', async ({ page }) => {
    await page.goto('/volunteers');
    // shadowAdded: focus changes nothing about box-shadow (resting shadow-xs is fine).
    const focusStyle = () => page.evaluate(() => {
        const el = document.activeElement;
        const s = getComputedStyle(el);
        const focused = { tag: el.tagName, width: s.outlineWidth, style: s.outlineStyle, shadow: s.boxShadow };
        el.blur();
        const resting = getComputedStyle(el).boxShadow;
        el.focus({ focusVisible: true });
        return { tag: focused.tag, width: focused.width, style: focused.style, shadowAdded: focused.shadow !== resting };
    });

    // Skip link, then nav links, buttons and the filter fields, all by keyboard.
    const seen = new Set();
    for (let i = 0; i < 16; i++) {
        await page.keyboard.press('Tab');
        const f = await focusStyle();
        if (f.tag === 'BODY') continue;
        seen.add(f.tag);
        expect(f, `focus style on ${f.tag} (#${i})`).toEqual({ tag: f.tag, width: '2px', style: 'solid', shadowAdded: false });
    }
    expect([...seen]).toEqual(expect.arrayContaining(['A', 'BUTTON', 'INPUT', 'SELECT']));

    await page.goto('/volunteers');
    await page.keyboard.press('Tab');
    await page.keyboard.press('Enter');
    await expect(page.locator('main#main')).toBeFocused();
    expect(await page.locator('main#main').evaluate((el) => getComputedStyle(el).outlineStyle)).toBe('none');

    expect(await page.locator('svg.icon').first().evaluate((el) => getComputedStyle(el).display)).toBe('inline-block');
});

// T-066: logo C2 in the header.
test('header logo: named by the tool name, focus ring, fits at 320px, mark only when very narrow', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 800 });
    const brand = page.getByRole('link', { name: 'VS Connect', exact: true });
    expect(new URL(await brand.getAttribute('href'), page.url()).pathname).toBe('/');
    expect(await brand.locator('svg').evaluateAll((svgs) => svgs.every((s) => s.closest('[aria-hidden="true"]')))).toBe(true);
    const box = await brand.boundingBox();
    expect(Math.round(box.width)).toBe(185);
    expect(box.height).toBe(36);

    await page.keyboard.press('Tab'); // skip link
    await page.keyboard.press('Tab');
    await expect(brand).toBeFocused();
    expect(await brand.evaluate((a) => getComputedStyle(a).outlineWidth)).toBe('2px');

    for (const width of [320, 280]) {
        await page.setViewportSize({ width, height: 640 });
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `${width}px`).toBe(true);
        const toggle = await page.getByRole('button', { name: 'Toggle navigation' }).boundingBox();
        const b = await brand.boundingBox();
        expect(b.x + b.width, `${width}px`).toBeLessThan(toggle.x);
        await expect(brand).toHaveAccessibleName('VS Connect');
    }
    // At 280px (e.g. 400% zoom on a narrow window) the text is visually hidden and the dots go.
    expect(Math.round((await brand.boundingBox()).width)).toBe(36);
});

