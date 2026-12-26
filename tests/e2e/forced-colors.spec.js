// Forced colours (Windows High Contrast; T-033 test 10, T-047 review). Backgrounds and
// box-shadows are dropped and borders are drawn in system colours, so selected/current
// state must show as a Highlight border, and filled buttons need a real border to keep
// their boundary. Checked in light and dark (the forced-colors: rules must beat dark:).
import { test, expect, signIn, useTheme, fixtures } from './fixtures.js';

const border = (locator, side) => locator.evaluate((el, s) => {
    const cs = getComputedStyle(el);
    return { color: cs[`border${s}Color`], width: cs[`border${s}Width`], style: cs[`border${s}Style`] };
}, side);

for (const theme of ['light', 'dark']) {
    test.describe(`forced colours, ${theme}`, () => {
        test.beforeEach(async ({ page }) => {
            await signIn(page);
            await useTheme(page, theme, false);
            await page.emulateMedia({ forcedColors: 'active' });
        });

        test('current nav link and selected tab stand out from their siblings', async ({ page }) => {
            await page.setViewportSize({ width: 1280, height: 900 });
            await page.goto('/');
            expect(await page.evaluate(() => matchMedia('(forced-colors: active)').matches)).toBe(true);

            const nav = page.getByRole('navigation', { name: 'Main' });
            const current = await border(nav.locator('a[aria-current="page"]'), 'Bottom');
            const other = await border(nav.getByRole('link', { name: 'Volunteers' }), 'Bottom');
            expect(current.width).toBe('2px');
            expect(current.color).not.toBe(other.color);

            const selected = await border(page.getByRole('tab', { selected: true }), 'Bottom');
            const unselected = await border(page.getByRole('tab', { selected: false }).first(), 'Bottom');
            expect(selected.width).toBe('2px');
            expect(selected.color).not.toBe(unselected.color);
            // The others' bar matches the page (Canvas), so it doesn't read as "selected" too.
            const canvas = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);
            expect(unselected.color).toBe(canvas);
            expect(other.color).toBe(canvas);
        });

        test('stacked nav (small screen) marks the current page too', async ({ page }) => {
            await page.setViewportSize({ width: 375, height: 800 });
            await page.goto('/volunteers');
            await page.getByRole('button', { name: 'Toggle navigation' }).click();
            const nav = page.getByRole('navigation', { name: 'Main' });
            const current = await border(nav.locator('a[aria-current="page"]'), 'Left');
            const other = await border(nav.getByRole('link', { name: 'Departments' }), 'Left');
            expect(current.width).toBe('4px');
            expect(current.color).not.toBe(other.color);
        });

        test('filled, secondary and pagination buttons keep a visible boundary', async ({ page }) => {
            await page.setViewportSize({ width: 1280, height: 900 });
            await page.goto('/volunteers');
            const canvas = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);
            for (const name of ['Add volunteer', 'Filter']) {
                const b = await border(page.getByRole('link', { name }).or(page.getByRole('button', { name })).first(), 'Top');
                expect(b, name).toMatchObject({ width: '1px', style: 'solid' });
                expect(b.color, name).not.toBe(canvas);
            }
            const pagination = page.getByRole('navigation', { name: 'Pagination' });
            const next = await border(pagination.getByRole('link', { name: /Next/ }), 'Top');
            expect(next).toMatchObject({ width: '1px', style: 'solid' });
            const currentPage = await border(pagination.locator('[aria-current="page"]'), 'Top');
            expect(currentPage.width).toBe('2px');
            expect(currentPage.color).not.toBe(next.color);
        });

        test('header logo: mark and dots follow the link colour (T-066)', async ({ page }) => {
            await page.setViewportSize({ width: 1280, height: 900 });
            await page.goto('/');
            const brand = page.locator('header nav a').first();
            const colours = await brand.evaluate((a) => ({
                text: getComputedStyle(a.querySelector('span')).color,
                fills: [...a.querySelectorAll('svg > g, svg > circle')].map((el) => getComputedStyle(el).fill),
                canvas: getComputedStyle(document.body).backgroundColor,
            }));
            expect(colours.fills.length).toBe(6); // person, badge, four dots
            for (const fill of colours.fills) expect(fill).toBe(colours.text);
            expect(colours.text).not.toBe(colours.canvas);
        });

        test('theme icon button keeps a visible boundary (T-051)', async ({ page }) => {
            await page.setViewportSize({ width: 1280, height: 900 });
            await page.goto('/');
            const canvas = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);
            const b = await border(page.locator('#theme-menu-button'), 'Top');
            expect(b).toMatchObject({ width: '1px', style: 'solid' });
            expect(b.color).not.toBe(canvas);
            await expect(page.locator('#theme-menu-button [data-theme-icon]:visible')).toHaveCount(1);
        });

        test('copy-field buttons keep a visible boundary', async ({ page }) => {
            await page.setViewportSize({ width: 1280, height: 900 });
            await page.goto('/');
            await page.locator('[data-accordion] button[aria-expanded]').nth(2).click();
            const canvas = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);
            for (const name of [/^Copy email address for/, /^Copy subject for/]) {
                const button = page.getByRole('button', { name }).first();
                await expect(button).toBeVisible();
                for (const side of ['Top', 'Right', 'Bottom']) {
                    const b = await border(button, side);
                    expect(b, `${name} ${side}`).toMatchObject({ width: '1px', style: 'solid' });
                    expect(b.color, `${name} ${side}`).not.toBe(canvas);
                }
            }
        });
    });
}

test('without forced colours, buttons look as before (filled: transparent border; secondary: gray border; same height)', async ({ page }) => {
    await signIn(page);
    await page.goto('/volunteers');
    const add = page.getByRole('link', { name: 'Add volunteer' });
    expect(await add.evaluate((el) => getComputedStyle(el).borderTopColor)).toBe('rgba(0, 0, 0, 0)');
    expect((await add.boundingBox()).height).toBe(36);
    const filter = page.getByRole('button', { name: 'Filter' });
    expect((await filter.boundingBox()).height).toBe(36);
    // Secondary keeps its visible gray-300 border (not overridden by a transparent one).
    expect(await filter.evaluate((el) => getComputedStyle(el).borderTopColor)).not.toBe('rgba(0, 0, 0, 0)');
});

test('table row actions line up with the row text', async ({ page }) => {
    await signIn(page);
    await page.setViewportSize({ width: 1280, height: 900 });
    for (const path of ['/volunteers', '/departments', '/congregations', '/users']) {
        await page.goto(path);
        const row = page.locator('tbody tr').first();
        const text = await row.locator('th, td').first().evaluate((cell) => {
            const range = document.createRange();
            range.selectNodeContents(cell);
            const r = range.getClientRects()[0];
            return r.top + r.height / 2;
        });
        const button = await row.locator('td').last().locator('a, button').first().boundingBox();
        expect(Math.abs(button.y + button.height / 2 - text), path).toBeLessThanOrEqual(2);
    }
});

test('the Emails page email card keeps a CanvasText edge in forced colours, dark (T-120)', async ({ page }) => {
    await signIn(page);
    await useTheme(page, 'dark', false);
    await page.emulateMedia({ forcedColors: 'active' });
    await page.goto('/?open=c1');
    const card = page.locator('#boe-accordion .email-section').filter({ visible: true }).first();
    await expect(card).toBeVisible();
    // Its ring is a box-shadow, which forced colours drop.
    const edge = await border(card, 'Top');
    expect(edge.width).toBe('1px');
    expect(edge.style).toBe('solid');
    const canvas = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);
    expect(edge.color).not.toBe(canvas);
});

test('share page email list keeps a CanvasText edge in forced colours, dark (T-120)', async ({ page }) => {
    await page.goto('/login');
    await page.evaluate(() => { localStorage.setItem('theme', 'dark'); localStorage.setItem('vsc.shareView', 'list'); });
    await page.emulateMedia({ forcedColors: 'active' });
    await page.goto(`/o/${fixtures().share.open}`);
    const box = page.locator('.email-text');
    await expect(box).toBeVisible();
    const edge = await border(box, 'Top');
    expect(edge.width).toBe('1px');
    expect(edge.style).toBe('solid');
    const canvas = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);
    expect(edge.color).not.toBe(canvas);
});

test('share page email list: top gap matches the bottom gap', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    // The list is the share page's List view since T-095 (the table is the default).
    await page.addInitScript(() => localStorage.setItem('vsc.shareView', 'list'));
    await page.goto(`/o/${fixtures().share.open}`);
    await expect(page.locator('.email-text')).toBeVisible();
    const gaps = await page.locator('.email-text').evaluate((box) => {
        const outer = box.getBoundingClientRect();
        const first = box.firstElementChild.getBoundingClientRect();
        const last = box.lastElementChild.getBoundingClientRect();
        return { top: first.top - outer.top, bottom: outer.bottom - last.bottom };
    });
    expect(Math.abs(gaps.top - gaps.bottom)).toBeLessThanOrEqual(1);
    // The generator's inline style is still there (emails unchanged); only the page overrides it.
    expect(await page.locator('.email-text > :first-child').getAttribute('style')).toContain('margin:0.6em 0 0.2em');
});
