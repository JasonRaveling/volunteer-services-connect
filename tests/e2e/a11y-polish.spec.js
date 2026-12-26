// T-072: keyboard and screen-reader follow-ups (T-028, T-030, T-047).
import { test, expect, fixtures, signIn, useTheme } from './fixtures.js';

// The unknown-congregation group's accordion button (it carries the "Assign congregations" badge).
const unknownGroupButton = (page) => page.locator('#boe-accordion button[data-disclosure="accordion"]', { hasText: 'Assign congregations' });

// The one focus indicator (app.css base layer): 2px solid outline, offset 2px, and none of it
// clipped by an ancestor that clips (overflow hidden/auto). Resting shadows (shadow-xs, ring
// borders) are not focus styles, so box-shadow isn't compared; BootstrapRemovedTest bans focus:ring-*.
async function focusStyle(locator) {
    return locator.evaluate((el) => {
        const style = getComputedStyle(el);
        const ring = parseFloat(style.outlineWidth) + parseFloat(style.outlineOffset);
        const box = el.getBoundingClientRect();
        let clipped = false;
        for (let parent = el.parentElement; parent; parent = parent.parentElement) {
            const ps = getComputedStyle(parent);
            if (ps.overflowX === 'visible' && ps.overflowY === 'visible') continue;
            const clip = parent.getBoundingClientRect();
            if (box.left - ring < clip.left - 0.5 || box.right + ring > clip.right + 0.5
                || box.top - ring < clip.top - 0.5 || box.bottom + ring > clip.bottom + 0.5) {
                clipped = true;
            }
        }
        return {
            focusVisible: el.matches(':focus-visible, [data-focus-visible]:focus'),
            outline: `${style.outlineStyle} ${style.outlineWidth} ${style.outlineOffset}`,
            clipped,
        };
    });
}

const RING = { focusVisible: true, outline: 'solid 2px 2px', clipped: false };

test.describe('signed in', () => {
    test.beforeEach(async ({ page }) => {
        await signIn(page);
    });

    test('returning to /?open=unknown reopens the group and focuses its button visibly (T-028)', async ({ page }) => {
        // The real round trip: open the group, follow an Edit link, Cancel back.
        await page.goto('/');
        await unknownGroupButton(page).click();
        const panel = page.locator(`#${await unknownGroupButton(page).getAttribute('aria-controls')}`);
        await panel.getByRole('link', { name: /^Edit / }).first().click();
        await expect(page).toHaveURL(/\/volunteers\/\d+\/edit/);
        await page.getByRole('link', { name: 'Cancel' }).click();

        await expect(page).toHaveURL(/\/\?open=unknown$/);
        const button = unknownGroupButton(page);
        await expect(button).toBeFocused();
        await expect(button).toHaveAttribute('aria-expanded', 'true');
        await expect(panel).toBeVisible();
        expect(await focusStyle(button)).toEqual(RING);
    });

    test('rich copy writes text/html and text/plain (T-047)', async ({ page, context }) => {
        await context.grantPermissions(['clipboard-read', 'clipboard-write']);
        await page.goto('/');
        const section = page.locator('#boe-accordion .email-section').first();
        const panelId = await section.evaluate((el) => el.closest('[role="region"]').id);
        await page.locator(`[aria-controls="${panelId}"]`).click();
        await section.locator('.copy-button').click();
        await expect(section.locator('.copy-button')).toHaveAttribute('data-state', 'copied');

        const expectedText = await section.locator('.email-text').evaluate((el) => el.innerText);
        const copied = await page.evaluate(async () => {
            const [item] = await navigator.clipboard.read();
            return {
                types: [...item.types].sort(),
                text: await (await item.getType('text/plain')).text(),
                html: await (await item.getType('text/html')).text(),
            };
        });
        expect(copied.types).toEqual(['text/html', 'text/plain']);
        expect(copied.text).toBe(expectedText);
        expect(copied.text).not.toContain('<');
        expect(copied.html).toContain('<');
    });

    // Sweep: every Tab stop on the main staff pages gets the same ring, unclipped.
    // (Templates is left out: Quill's editor draws its ring on the container, T-071.)
    test('every Tab stop shows the same unclipped 2px ring (T-047 sweep)', async ({ page }) => {
        const problems = [];
        for (const path of ['/', '/?open=c1', '/?open=d1', '/?assigned=me', '/congregations/1', '/departments/1', '/volunteers', '/volunteers/create', '/congregations', '/departments', '/departments/create', '/users', '/settings', '/activity', '/profile']) {
            await page.goto(path);
            if (path === '/') {
                // Open a group with copy fields so its controls are in the Tab order too.
                await page.locator('#boe-accordion button[data-disclosure="accordion"]').nth(1).click();
                // Start the Tab order from the top again.
                await page.evaluate(() => {
                    document.body.tabIndex = -1;
                    document.body.focus();
                    document.body.removeAttribute('tabindex');
                });
            }
            const seen = new Set();
            let previous = null;
            for (let i = 0; i < 120; i++) {
                await page.keyboard.press('Tab');
                const focused = page.locator(':focus');
                if (await focused.count() === 0) {
                    // Inside a date input's year segment Playwright's :focus finds nothing,
                    // though the input has focus (T-086); only an unfocused page ends the sweep.
                    if (await page.evaluate(() => document.activeElement?.type === 'date')) continue;
                    break;
                }
                const key = await focused.evaluate((el) => {
                    el.dataset.t072 ??= Math.random().toString(36).slice(2);
                    return el.dataset.t072;
                });
                // A date input has several Tab stops (month/day/year) on one element (T-086).
                if (key === previous) continue;
                previous = key;
                if (seen.has(key)) break; // wrapped round
                seen.add(key);
                const style = await focusStyle(focused);
                if (JSON.stringify(style) !== JSON.stringify(RING)) {
                    const what = await focused.evaluate((el) => `${el.tagName.toLowerCase()}#${el.id} "${(el.getAttribute('aria-label') || el.textContent).trim().slice(0, 40)}"`);
                    problems.push(`${path} ${what}: ${JSON.stringify(style)}`);
                }
            }
            expect(seen.size, `Tab stops on ${path}`).toBeGreaterThan(3);
        }
        expect(problems).toEqual([]);
    });

    test('the dashboard accordion still fits its frame at 320px (T-072)', async ({ page }) => {
        await page.setViewportSize({ width: 320, height: 800 });
        await page.goto('/');
        await page.locator('#boe-accordion button[data-disclosure="accordion"]').nth(1).click();
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
    });

    for (const theme of ['light', 'dark', 'forced colours']) {
        test(`hand-rolled buttons share the x-button focus ring (${theme}) (T-047)`, async ({ page }) => {
            await page.goto('/');
            if (theme === 'forced colours') {
                await page.emulateMedia({ forcedColors: 'active' });
            } else {
                await useTheme(page, theme);
            }
            const accordion = page.locator('#boe-accordion button[data-disclosure="accordion"]').nth(1);
            await accordion.click();
            const panel = page.locator(`#${await accordion.getAttribute('aria-controls')}`);

            const controls = {
                'accordion button': accordion,
                'tab': page.locator('#boe-tab'),
                'copy-field button': panel.locator('[data-copy-text]').first(),
                'email copy button': panel.locator('.copy-button'),
                'x-button (reference)': page.locator('main a, main button').filter({ hasText: /\S/ }).first(),
            };
            await page.keyboard.press('Tab'); // keyboard modality, so scripted focus is :focus-visible
            for (const [name, control] of Object.entries(controls)) {
                await control.focus();
                expect(await focusStyle(control), name).toEqual(RING);
            }
        });
    }
});

test('share page: status symbols in headings are hidden from screen readers (T-030)', async ({ page }) => {
    // The grouped list is the share page's List view since T-095, with h3 status headings.
    await page.addInitScript(() => localStorage.setItem('vsc.shareView', 'list'));
    await page.goto(`/o/${fixtures().share.open}`);
    await expect(page.locator('.email-text')).toBeVisible();
    const headings = page.locator('.email-text h3');
    expect(await headings.count()).toBeGreaterThan(0);

    for (const heading of await headings.all()) {
        // The symbol is the first child, aria-hidden; the accessible name is the words only.
        await expect(heading.locator('> span:first-child')).toHaveAttribute('aria-hidden', 'true');
        await expect(heading).toHaveAccessibleName(/^[\p{L}\p{N}][^◴∅✓⚠]*$/u);
    }
});
