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
        await expect(table.getByRole('columnheader')).toHaveText(['Name', 'Status', 'Updated', 'Notes']);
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
        await expect(unknown.getByRole('columnheader')).toHaveText(['Name', 'Status', 'Updated', 'Notes']);
        // The congregation line under each name (T-108): "Unknown" in this table, never in the main one.
        const unknownCells = unknown.locator('tbody th[scope="row"] > span:last-child');
        expect(await unknownCells.count()).toBeGreaterThan(0);
        for (const cell of await unknownCells.all()) await expect(cell).toHaveText('Unknown congregation');
        // Row headers read "Name, Congregation" (T-108).
        await expect(unknown.getByRole('rowheader').first()).toHaveAccessibleName(/^\S.*, Unknown congregation$/);
        await expect(main.getByRole('rowheader').first()).toHaveAccessibleName(/^\S.*, .*Congregation.*$/);
        await expect(main.locator('tbody th[scope="row"] > span:last-child', { hasText: /^\s*Unknown/ })).toHaveCount(0);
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

    for (const width of [1280, 1024, 800]) {
        test(`Option C at ${width}px: both tables' columns line up; rows are two lines (name, congregation) from 1024 (T-105, T-108)`, async ({ page }) => {
            await page.setViewportSize({ width, height: 900 });
            await page.reload();
            const widths = (name) => page.getByRole('table', { name, exact: true }).locator('thead th')
                .evaluateAll((ths) => ths.map((th) => Math.round(th.getBoundingClientRect().width)));
            expect(await widths('More information needed')).toEqual(await widths('Volunteers'));
            if (width >= 1024) {
                // The wide container: 1152px content at 1280, the full width minus padding at 1024.
                const box = await page.getByRole('region', { name: 'Volunteers', exact: true }).boundingBox();
                expect(box.width).toBeGreaterThan(width >= 1280 ? 1100 : 950);
                // No sideways scroll inside the region; rows without a long note are one line.
                expect(await page.getByRole('region', { name: 'Volunteers', exact: true }).evaluate((el) => el.scrollWidth <= el.clientWidth)).toBe(true);
                const heights = await page.getByRole('table', { name: 'Volunteers', exact: true }).locator('tbody tr')
                    .evaluateAll((rows) => rows.filter((r) => r.lastElementChild.textContent.trim().length < 30).map((r) => r.getBoundingClientRect().height));
                for (const h of heights) expect(h).toBeLessThan(56); // name + congregation, nothing wraps further
            }
        });
    }

    test('1.4.12 text spacing at 1280: status stays in its cell and dates stay whole (T-105 review)', async ({ page }) => {
        await page.setViewportSize({ width: 1280, height: 900 });
        // Constructed stylesheet (a <style> tag would be blocked by the CSP).
        await page.evaluate(() => {
            const sheet = new CSSStyleSheet();
            sheet.replaceSync('* { line-height: 1.5 !important; letter-spacing: 0.12em !important; word-spacing: 0.16em !important; }');
            document.adoptedStyleSheets = [...document.adoptedStyleSheets, sheet];
        });
        const problems = await page.getByRole('table', { name: 'Volunteers', exact: true }).locator('tbody tr').evaluateAll((rows) => rows.flatMap((tr) => {
            const [, status, updated] = tr.children;
            const out = [];
            const span = status.firstElementChild.getBoundingClientRect();
            const cell = status.getBoundingClientRect();
            if (span.right > cell.right - 1) out.push(`status spills: ${status.textContent.trim()}`);
            const time = updated.querySelector('time');
            if (time && time.getClientRects().length > 1) out.push(`date breaks: ${time.textContent}`);
            return out;
        }));
        expect(problems).toEqual([]);
    });

    test('long-month dates stay on one line at 1280 (T-105 review)', async ({ page }) => {
        await page.setViewportSize({ width: 1280, height: 900 });
        const heights = await page.getByRole('table', { name: 'Volunteers', exact: true }).locator('tbody tr').evaluateAll((rows) => {
            for (const time of document.querySelectorAll('table time')) time.textContent = '26 September 2026';
            return rows.filter((r) => r.lastElementChild.textContent.trim().length < 30).map((r) => r.getBoundingClientRect().height);
        });
        for (const h of heights) expect(h).toBeLessThan(56); // name + congregation, nothing wraps further
    });

    test('the list view keeps its readable width on the wide page (T-105 review)', async ({ page }) => {
        await page.setViewportSize({ width: 1280, height: 900 });
        await listButton(page).click();
        const box = await listPanel(page).boundingBox();
        expect(box.width).toBeLessThanOrEqual(768);
    });

    test('forced colours: the table region and the rows keep visible boundaries (T-105)', async ({ page }) => {
        await page.emulateMedia({ forcedColors: 'active' });
        await page.reload();
        const region = page.getByRole('region', { name: 'Volunteers', exact: true });
        const canvas = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);
        expect(await region.evaluate((el) => getComputedStyle(el).borderTopWidth)).toBe('1px');
        expect(await region.evaluate((el) => getComputedStyle(el).borderTopColor)).not.toBe(canvas);
        // Row dividers (tbody divide-y in forced colours: a bottom border on all but the last row).
        const first = region.locator('tbody tr').first();
        expect(await first.evaluate((el) => getComputedStyle(el).borderBottomWidth)).toBe('1px');
        expect(await first.evaluate((el) => getComputedStyle(el).borderBottomColor)).not.toBe(canvas);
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

test.describe('theme on share pages (T-107)', () => {
    const themeButton = (page) => page.getByRole('banner').getByRole('button', { name: /^Theme: / });
    const theme = (page) => page.evaluate(() => document.documentElement.getAttribute('data-theme'));

    test('auto follows the OS colour scheme on first visit', async ({ page }) => {
        await page.emulateMedia({ colorScheme: 'dark' });
        await page.goto(`/o/${fixtures().share.open}`);
        expect(await theme(page)).toBe('dark');
        await expect(themeButton(page)).toHaveAccessibleName('Theme: Auto');
        // The body really is dark (the list view follows it too since T-120).
        expect(await page.evaluate(() => getComputedStyle(document.body).backgroundColor)).not.toBe('rgb(249, 250, 251)');
        await page.emulateMedia({ colorScheme: 'light' });
        await expect.poll(() => theme(page)).toBe('light'); // auto follows a live OS change
    });

    test('the switcher sets Light/Dark/Auto by keyboard, and the choice persists on every share page', async ({ page }) => {
        await page.emulateMedia({ colorScheme: 'light' });
        await page.goto(`/o/${fixtures().share.open}`);
        const button = themeButton(page);
        await button.focus();
        // ArrowDown opens the menu on the first item (Light); ArrowDown again reaches Dark.
        await page.keyboard.press('ArrowDown');
        const dark = page.getByRole('button', { name: 'Dark', exact: true });
        await expect(page.getByRole('button', { name: 'Light', exact: true })).toBeFocused();
        await page.keyboard.press('ArrowDown');
        await expect(dark).toBeFocused();
        await page.keyboard.press('Enter');
        expect(await theme(page)).toBe('dark');
        await expect(button).toBeFocused(); // focus returns to the trigger
        await expect(button).toHaveAccessibleName('Theme: Dark');
        expect(await page.evaluate(() => localStorage.getItem('theme'))).toBe('dark');

        for (const token of [fixtures().share.open, fixtures().share.locked, fixtures().share.expired]) {
            await page.goto(`/o/${token}`);
            expect(await theme(page)).toBe('dark');
            await expect(themeButton(page)).toHaveAccessibleName('Theme: Dark');
        }
    });

    test('the theme is set before first paint (no flash)', async ({ page }) => {
        await page.addInitScript(() => {
            localStorage.setItem('theme', 'dark');
            // Record data-theme when the body element first appears.
            new MutationObserver((_, observer) => {
                if (document.body) {
                    window.__themeAtBody = document.documentElement.getAttribute('data-theme');
                    observer.disconnect();
                }
            }).observe(document, { childList: true, subtree: true });
        });
        await page.goto(`/o/${fixtures().share.open}`);
        expect(await page.evaluate(() => window.__themeAtBody)).toBe('dark');
    });

    test('dark at 320px: no page-level sideways scroll', async ({ page }) => {
        await page.emulateMedia({ colorScheme: 'dark' });
        await page.setViewportSize({ width: 320, height: 800 });
        await page.goto(`/o/${fixtures().share.open}`);
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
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
        // The logo is the header's first child (the theme switcher follows it, T-107).
        await expect(header.locator('> span').first()).toHaveText('VS Connect');
        await expect(header.locator('> span').first()).toBeVisible();
    }
});
