// T-095: the share page's list/table toggle (resources/js/share-view.js), the table at 320px,
// and the logo on every share page.
import { test, expect, fixtures } from './fixtures.js';

const KEY = 'vsc.shareView';
const toggle = (page) => page.getByRole('group', { name: 'Volunteer list format' });
const tableButton = (page) => toggle(page).getByRole('button', { name: 'Show as a table' });
const listButton = (page) => toggle(page).getByRole('button', { name: 'Show as a list' });
const tablePanel = (page) => page.locator('[data-share-view-panel="table"]');
const listPanel = (page) => page.locator('[data-share-view-panel="list"]');

async function expectView(page, view) {
    await expect(tableButton(page)).toHaveAttribute('aria-pressed', String(view === 'table'));
    await expect(listButton(page)).toHaveAttribute('aria-pressed', String(view === 'list'));
    // Exactly one panel shows.
    await expect(view === 'table' ? tablePanel(page) : listPanel(page)).toBeVisible();
    await expect(view === 'table' ? listPanel(page) : tablePanel(page)).toBeHidden();
}

test.describe('share page view toggle', () => {
    test.beforeEach(async ({ page }) => {
        await page.goto(`/o/${fixtures().share.open}`);
    });

    test('the table is the default and the five columns are in order', async ({ page }) => {
        await expectView(page, 'table');
        await expect(page.getByRole('heading', { level: 2, name: /^Volunteers \(\d+\)$/ })).toBeVisible();
        const table = page.getByRole('table', { name: 'Volunteers' });
        await expect(table.getByRole('columnheader')).toHaveText(['Name', 'Congregation', 'Status', 'Status Updated', 'Notes']);
        expect(await table.getByRole('rowheader').count()).toBeGreaterThan(0);
        expect(await page.evaluate((key) => localStorage.getItem(key), KEY)).toBeNull();
    });

    test('switching to List shows the list, and the choice survives a reload', async ({ page }) => {
        await listButton(page).click();
        await expectView(page, 'list');
        await expect(listButton(page)).toBeFocused();
        expect(await page.evaluate((key) => localStorage.getItem(key), KEY)).toBe('list');

        await page.reload();
        await expectView(page, 'list');

        await tableButton(page).click();
        await expectView(page, 'table');
        await page.reload();
        await expectView(page, 'table');
    });

    test('clicking the pressed button changes nothing', async ({ page }) => {
        await tableButton(page).click();
        await expectView(page, 'table');
        expect(await page.evaluate((key) => localStorage.getItem(key), KEY)).toBeNull();
    });

    test('keyboard: Tab reaches the group, Enter and Space toggle, focus stays put', async ({ page }) => {
        await tableButton(page).focus();
        await page.keyboard.press('Tab');
        await expect(listButton(page)).toBeFocused();
        await page.keyboard.press('Enter');
        await expectView(page, 'list');
        await expect(listButton(page)).toBeFocused();

        await page.keyboard.press('Shift+Tab');
        await expect(tableButton(page)).toBeFocused();
        await page.keyboard.press('Space');
        await expectView(page, 'table');
        await expect(tableButton(page)).toBeFocused();

        // Next stops after the group: the unknown-congregation table's scroll region (T-099),
        // then the main table's.
        await page.keyboard.press('Tab');
        await page.keyboard.press('Tab');
        await expect(page.getByRole('region', { name: 'More information needed', exact: true })).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(page.getByRole('region', { name: 'Volunteers', exact: true })).toBeFocused();
    });

    test('toggle buttons and the table region show the unclipped 2px focus ring; targets are 32px', async ({ page }) => {
        for (const control of [tableButton(page), listButton(page), page.getByRole('region', { name: 'Volunteers', exact: true })]) {
            await control.focus();
            await page.keyboard.press('Shift+Tab');
            await page.keyboard.press('Tab');
            await expect(control).toBeFocused();
            const style = await control.evaluate((el) => {
                const s = getComputedStyle(el);
                return { visible: el.matches(':focus-visible'), outline: `${s.outlineStyle} ${s.outlineWidth} ${s.outlineOffset}` };
            });
            expect(style).toEqual({ visible: true, outline: 'solid 2px 2px' });
        }
        for (const button of [tableButton(page), listButton(page)]) {
            const box = await button.boundingBox();
            expect(box.width).toBeGreaterThanOrEqual(32);
            expect(box.height).toBeGreaterThanOrEqual(32);
        }
    });

    test('pressed state is still visible in forced colours', async ({ page }) => {
        await page.emulateMedia({ forcedColors: 'active' });
        await page.reload();
        expect(await page.evaluate(() => matchMedia('(forced-colors: active)').matches)).toBe(true);
        const borders = await toggle(page).evaluate((group) => [...group.querySelectorAll('button')].map((b) => {
            const s = getComputedStyle(b);
            return { pressed: b.getAttribute('aria-pressed'), width: s.borderTopWidth, color: s.borderTopColor, bg: getComputedStyle(document.body).backgroundColor };
        }));
        const pressed = borders.find((b) => b.pressed === 'true');
        const unpressed = borders.find((b) => b.pressed === 'false');
        expect(pressed.width).toBe('1px');
        expect(pressed.color).not.toBe(unpressed.color);
        expect(unpressed.color).toBe(unpressed.bg); // Canvas: no border shows on the other button
    });

    test('320px: no page scroll; the table scrolls in its focusable region', async ({ page }) => {
        await page.setViewportSize({ width: 320, height: 800 });
        await page.reload();
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
        const region = page.getByRole('region', { name: 'Volunteers', exact: true });
        expect(await region.evaluate((el) => el.scrollWidth > el.clientWidth)).toBe(true);
        await region.focus();
        await page.keyboard.press('ArrowRight');
        await page.keyboard.press('ArrowRight');
        await expect.poll(() => region.evaluate((el) => el.scrollLeft)).toBeGreaterThan(0);
        // The heading row fits: the group sits inside the viewport.
        const box = await toggle(page).boundingBox();
        expect(box.x + box.width).toBeLessThanOrEqual(320);

        await listButton(page).click();
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
    });

    test('unknown-congregation volunteers have their own named table above the main one (T-099)', async ({ page }) => {
        const unknown = page.getByRole('table', { name: 'More information needed' });
        const main = page.getByRole('table', { name: 'Volunteers', exact: true });
        await expect(unknown).toBeVisible();
        await expect(unknown.getByRole('columnheader')).toHaveText(['Name', 'Congregation', 'Status', 'Status Updated', 'Notes']);
        const unknownCells = unknown.locator('tbody tr td:nth-child(2)');
        expect(await unknownCells.count()).toBeGreaterThan(0);
        for (const cell of await unknownCells.all()) await expect(cell).toHaveText('Unknown');
        await expect(main.locator('tbody td:nth-child(2)', { hasText: /^\s*Unknown\s*$/ })).toHaveCount(0);
        // The unknown table comes first; both scroll regions are named and focusable.
        const [a, b] = [await unknown.boundingBox(), await main.boundingBox()];
        expect(a.y).toBeLessThan(b.y);
        for (const name of ['More information needed', 'Volunteers']) {
            const region = page.getByRole('region', { name, exact: true });
            await expect(region).toHaveAttribute('tabindex', '0');
        }
        await page.setViewportSize({ width: 320, height: 800 });
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
    });

    test('storage blocked: the toggle still works for the visit', async ({ page }) => {
        await page.addInitScript(() => {
            const fail = () => { throw new DOMException('blocked', 'SecurityError'); };
            Object.defineProperty(window, 'localStorage', { get: fail });
        });
        await page.reload();
        await expectView(page, 'table');
        await listButton(page).click();
        await expectView(page, 'list');
    });
});

test.describe('without JavaScript', () => {
    test.use({ javaScriptEnabled: false });

    test('the table shows and the toggle and list do not', async ({ page }) => {
        await page.goto(`/o/${fixtures().share.open}`);
        await expect(page.getByRole('table', { name: 'Volunteers' })).toBeVisible();
        await expect(page.locator('[data-share-view-toggle]')).toBeHidden();
        await expect(page.locator('[data-share-view-panel="list"]')).toBeHidden();
    });
});

test('the logo is plain text (not a link) named "VS Connect" on every share page', async ({ page }) => {
    const { open, locked, expired } = fixtures().share;
    for (const token of [open, locked, expired]) {
        await page.goto(`/o/${token}`);
        const header = page.getByRole('banner');
        await expect(header.getByRole('link')).toHaveCount(0);
        await expect(header).toHaveText('VS Connect');
        await expect(header.locator('> span')).toBeVisible();
    }
});
