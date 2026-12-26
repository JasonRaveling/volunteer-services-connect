// "Contacted on" saves on the Emails page (T-085 §3, T-086) for congregations and
// departments: no-reload save, "Saved" on the button for 2s (T-094), one request per double-click, field errors take focus,
// network failures are reported, the no-JavaScript fallback, the history pages, and the
// To/Subject add-ons (joined from 640px, stacked below).
import { test, expect, signIn } from './fixtures.js';

// DemoDataSeeder ids: congregation 3 (Lakeview) and department 2 (Cleaning) have volunteers.
const ITEMS = [
    { kind: 'congregation', open: 'c3', tab: '#boe-tab' },
    { kind: 'department', open: 'd2', tab: '#overseer-tab' },
];

// The open item's form (the only visible contact form on the page).
const openForm = (page) => page.locator('[role="region"]:not([hidden]) form[data-contact-form]');

// Today in the browser's zone matches the server's Settings day closely enough here; the
// form's own default (max) is used where the exact day matters.
async function parts(page) {
    const form = openForm(page);
    return {
        form,
        input: form.locator('input[type="date"]'),
        button: form.locator('button[type="submit"]'),
        status: form.locator('[role="status"]'),
        last: form.locator('[data-contact-last]'),
    };
}

// The shared polite live region (announce.js).
const announcer = (page) => page.locator('[data-announcer]');

// T-094: "Saved" (check icon + text) on the button, which keeps its name.
async function expectSaved(button) {
    await expect(button).toHaveAttribute('data-state', 'saved');
    await expect(button).toHaveAccessibleName(/^Save contact date for .+/);
    await expect(button.getByText('Saved', { exact: true })).toBeVisible();
    await expect(button.locator('svg.icon-saved')).toBeVisible();
}

for (const item of ITEMS) {
    test.describe(`${item.kind}`, () => {
        test.beforeEach(async ({ page }) => {
            await signIn(page);
            await page.goto(`/?open=${item.open}`);
            await expect(page.locator(item.tab)).toHaveAttribute('aria-selected', 'true');
        });

        test('saves without reloading, shows Saved on the button, announces once, updates the summary', async ({ page }) => {
            const { input, button, status, last } = await parts(page);
            await page.evaluate(() => { window.__noReload = true; });
            const today = await input.getAttribute('max');
            await expect(input).toHaveValue(today);
            await expect(status).toBeEmpty();
            await expect(button).not.toHaveAttribute('data-state', /.*/);
            await expect(button).toHaveAccessibleName(/^Save contact date for .+/);
            await expect(button.getByText('Saved', { exact: true })).toBeHidden();
            await expect(button.locator('svg.icon-saved')).toBeHidden();
            // The live region exists, empty, before the first save.
            await expect(announcer(page)).toBeAttached();
            await expect(announcer(page)).toBeEmpty();
            const name = await openForm(page).getAttribute('data-contact-name');
            const width = (await button.boundingBox()).width;
            // Count the announcer's non-empty texts: once per save.
            await page.evaluate(() => {
                window.__said = [];
                new MutationObserver(() => {
                    const text = document.querySelector('[data-announcer]').textContent;
                    if (text) window.__said.push(text);
                }).observe(document.querySelector('[data-announcer]'), { childList: true, characterData: true, subtree: true });
            });

            const requests = [];
            page.on('request', (r) => { if (r.url().includes('/contacts')) requests.push(r); });
            await button.focus();
            await page.keyboard.press('Enter');

            await expectSaved(button);
            await expect(announcer(page)).toHaveText(`Contact date saved for ${name}.`);
            await expect(last).toContainText(/^Last contacted .+ by .+\.$/);
            await expect(last.locator('time')).toHaveAttribute('datetime', today);
            await expect(button).toBeFocused();
            await expect(button).not.toHaveAttribute('aria-disabled', /.*/);
            expect(await page.evaluate(() => window.__noReload)).toBe(true);
            expect(requests).toHaveLength(1);
            // No success line, and no empty space under the row (T-093).
            await expect(status).toBeEmpty();
            expect((await status.boundingBox())?.height ?? 0).toBe(0);
            await expect(openForm(page).getByText('Contact date saved', { exact: false })).toHaveCount(0);
            // The width doesn't jump; the check icon is decorative.
            expect(Math.abs((await button.boundingBox()).width - width)).toBeLessThan(1);
            await expect(button.locator('svg.icon-saved')).toHaveAttribute('aria-hidden', 'true');

            // Back to "Save" after about 2s, focus still on the button.
            await expect(button).not.toHaveAttribute('data-state', /.*/, { timeout: 4000 });
            await expect(button.getByText('Save', { exact: true })).toBeVisible();
            await expect(button.locator('svg.icon-saved')).toBeHidden();
            await expect(button).toBeFocused();
            expect(await page.evaluate(() => window.__said)).toEqual([`Contact date saved for ${name}.`]);
        });

        test('an older date shows Saved with no line and the usual announcement (T-096)', async ({ page }) => {
            const { input, button, status, last } = await parts(page);
            const today = await input.getAttribute('max');
            const name = await openForm(page).getAttribute('data-contact-name');
            await button.click();
            await expectSaved(button);
            await expect(last.locator('time')).toHaveAttribute('datetime', today);
            await expect(announcer(page)).toHaveText(`Contact date saved for ${name}.`);
            await page.evaluate(() => {
                window.__said = [];
                new MutationObserver(() => {
                    const text = document.querySelector('[data-announcer]').textContent;
                    if (text) window.__said.push(text);
                }).observe(document.querySelector('[data-announcer]'), { childList: true, characterData: true, subtree: true });
            });

            await input.fill('2020-01-01');
            // Changing the date clears "Saved".
            await expect(button).not.toHaveAttribute('data-state', /.*/);
            await button.click();
            await expectSaved(button);
            await expect.poll(() => page.evaluate(() => window.__said)).toEqual([`Contact date saved for ${name}.`]);
            // No line, no space, and the summary still shows the latest.
            await expect(status).toBeEmpty();
            expect((await status.boundingBox())?.height ?? 0).toBe(0);
            await expect(openForm(page).getByText('The last contact is still')).toHaveCount(0);
            await expect(last.locator('time')).toHaveAttribute('datetime', today);
        });

        test('a double-click sends one request', async ({ page }) => {
            const { button, status } = await parts(page);
            let count = 0;
            await page.route('**/contacts', async (route) => {
                count += 1;
                await new Promise((r) => setTimeout(r, 300));
                await route.continue();
            });
            await button.dblclick();
            await expectSaved(button);
            await expect(status).toBeEmpty();
            expect(count).toBe(1);
        });

        test('a bad date moves focus to the field with the error first in its description', async ({ page }) => {
            const { input, status } = await parts(page);
            await input.fill('1999-12-31');
            await openForm(page).locator('button[type="submit"]').click();

            await expect(input).toBeFocused();
            await expect(input).toHaveAttribute('aria-invalid', 'true');
            const errorId = await input.getAttribute('id') + '-error';
            await expect(page.locator(`#${errorId}`)).toHaveText('Enter a date in 2000 or later.');
            await expect(page.locator(`#${errorId}`)).toBeVisible();
            expect((await input.getAttribute('aria-describedby')).split(' ')[0]).toBe(errorId);
            await expect(status).toBeEmpty();

            // A good save clears it.
            await input.fill(await input.getAttribute('max'));
            await openForm(page).locator('button[type="submit"]').click();
            await expectSaved(openForm(page).locator('button[type="submit"]'));
            await expect(status).toBeEmpty();
            await expect(input).not.toHaveAttribute('aria-invalid', /.*/);
            await expect(page.locator(`#${errorId}`)).toBeHidden();
            expect(await input.getAttribute('aria-describedby')).not.toContain(errorId);
        });

        test('a network failure is reported and focus stays on Save', async ({ page }) => {
            const { button, status } = await parts(page);
            await page.route('**/contacts', (route) => route.abort('internetdisconnected'));
            await button.click();
            await expect(status).toHaveText("Couldn't save the contact date. Check your connection and try again.");
            await expect(status).toHaveAttribute('data-state', 'error');
            await expect(button).toBeFocused();
            // No "Saved" flash on an error.
            await expect(button).not.toHaveAttribute('data-state', /.*/);
        });

        test('a deleted item and an expired session get their own messages', async ({ page }) => {
            const { button, status } = await parts(page);
            await page.route('**/contacts', (route) => route.fulfill({ status: 404, contentType: 'application/json', body: '{"message":"Not Found."}' }));
            await button.click();
            await expect(status).toHaveText(`This ${item.kind} no longer exists. Reload the page to see the current list.`);

            await page.unroute('**/contacts');
            await page.route('**/contacts', (route) => route.fulfill({ status: 419, contentType: 'application/json', body: '{"message":"CSRF token mismatch."}' }));
            await button.click();
            await expect(status).toHaveText('Your session has expired. Reload the page, then save the date again.');

            await page.unroute('**/contacts');
            await page.route('**/contacts', (route) => route.fulfill({ status: 401, contentType: 'application/json', body: '{"message":"Unauthenticated."}' }));
            await button.click();
            await expect(status).toHaveText("You've been signed out. Sign in again, then save the date.");
            await expect(status.getByRole('link', { name: 'Sign in again' })).toHaveAttribute('href', /\/login$/);
        });

        test('the history link goes to the page with the history table', async ({ page }) => {
            const { button, status, form } = await parts(page);
            await button.click();
            await expectSaved(button);
            await expect(status).toBeEmpty();
            await form.getByRole('link', { name: /^View contact history for / }).click();

            await expect(page).toHaveURL(new RegExp(`/${item.kind}s/\\d+#contact-history$`));
            const table = page.getByRole('table', { name: /^Contact history for / });
            await expect(table).toBeVisible();
            await expect(table.getByRole('columnheader')).toHaveText(['Date contacted', 'Contacted by', 'Recorded at']);
            expect(await table.getByRole('rowheader').count()).toBeGreaterThan(0);
        });
    });
}

test('accordion buttons read "Name, assigned to User" with no space before the comma', async ({ page }) => {
    await signIn(page);
    await page.goto('/');
    await expect(page.getByRole('button', { name: 'Lakeview Congregation, assigned to Administrator', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Hillcrest Congregation, Not assigned', exact: true })).toBeVisible();
});

test.describe('JavaScript save: other failures', () => {
    test.beforeEach(async ({ page }) => {
        await signIn(page);
        await page.goto('/?open=c3');
    });

    test('a 429 asks to wait a minute', async ({ page }) => {
        const { button, status } = await parts(page);
        await page.route('**/contacts', (route) => route.fulfill({ status: 429, contentType: 'application/json', body: '{"message":"Too Many Attempts."}' }));
        await button.click();
        await expect(status).toHaveText('Too many saves in a short time. Wait a minute, then try again.');
        await expect(status).toHaveAttribute('data-state', 'error');
    });

    test('a field error does not linger after a later save fails another way', async ({ page }) => {
        const { input, button, status } = await parts(page);
        const error = page.locator('#boe-3-contacted-on-error');
        await input.fill('2099-01-01');
        await button.click();
        await expect(error).toBeVisible();
        await expect(error.locator('svg')).toHaveAttribute('aria-hidden', 'true');

        // Changing the date clears the stale error at once.
        await input.fill('2020-01-01');
        await expect(error).toBeHidden();
        await expect(input).not.toHaveAttribute('aria-invalid', /.*/);

        // And a failed save never brings it back.
        await input.fill('2099-01-01');
        await button.click();
        await expect(error).toBeVisible();
        await page.route('**/contacts', (route) => route.abort('internetdisconnected'));
        await page.evaluate(() => document.querySelector('#boe-3-contacted-on').closest('form').requestSubmit());
        await expect(status).toHaveText("Couldn't save the contact date. Check your connection and try again.");
        await expect(error).toBeHidden();
        await expect(input).not.toHaveAttribute('aria-invalid', /.*/);
        expect(await input.getAttribute('aria-describedby')).not.toContain('boe-3-contacted-on-error');
    });
});

test.describe('Tab order in an open congregation panel', () => {
    test('date → Save → history link → To → copy → Subject → copy', async ({ page }) => {
        await signIn(page);
        await page.goto('/?open=c3');
        await page.locator('#boe-3-contacted-on').focus();
        const seen = [];
        // A date input has several Tab stops (month/day/year) in Chromium; they share the element.
        for (let i = 0; i < 14 && seen.length < 7; i += 1) {
            const name = await page.evaluate(() => {
                const el = document.activeElement;
                // innerText: skips the Save button's hidden "Saved" text (T-094).
                return el.id && el.tagName === 'INPUT' ? el.id : (el.getAttribute('aria-label') || el.innerText).trim().replace(/\s+/g, ' ');
            });
            if (seen.at(-1) !== name) seen.push(name);
            await page.keyboard.press('Tab');
        }
        expect(seen).toEqual([
            'boe-3-contacted-on',
            'Save contact date for Lakeview Congregation',
            'View contact history for Lakeview Congregation',
            'boe-3-to',
            'Copy email address for Lakeview Congregation',
            'boe-3-subject',
            'Copy subject for Lakeview Congregation',
        ]);
    });
});

test.describe('without JavaScript', () => {
    test.use({ javaScriptEnabled: false });

    test('a save returns to the open item; an error focuses the field', async ({ page }) => {
        await signIn(page);
        await page.goto('/?open=c3');
        const form = page.locator('#boe-accordion form[data-contact-form]').filter({ has: page.locator('#boe-3-contacted-on') });
        const input = page.locator('#boe-3-contacted-on');

        await input.fill('2099-01-01');
        await form.locator('button[type="submit"]').click();
        await expect(page).toHaveURL(/\?open=c3$/);
        await expect(input).toHaveAttribute('aria-invalid', 'true');
        await expect(input).toBeFocused();
        await expect(page.locator('#boe-3-contacted-on-error')).toHaveText("The contact date can't be in the future. Choose today or an earlier date.");
        await expect(input).toHaveValue('2099-01-01');

        await input.fill(await input.getAttribute('max'));
        await form.locator('button[type="submit"]').click();
        await expect(page).toHaveURL(/\?open=c3$/);
        // The button is rendered "Saved" (until the next load); no success line (T-094).
        const button = form.locator('button[type="submit"]');
        await expect(button).toHaveAttribute('data-state', 'saved');
        await expect(button).toHaveAccessibleName('Save contact date for Lakeview Congregation');
        await expect(button.getByText('Saved', { exact: true })).toBeVisible();
        await expect(page.locator('#boe-3-contact-status')).toBeEmpty();
        await expect(page.getByText('Contact date saved')).toHaveCount(0);
        await expect(page.locator('#boe-3-button')).toBeFocused();
    });
});

test.describe('layout', () => {
    test.beforeEach(async ({ page }) => {
        await signIn(page);
    });

    test('add-ons are joined from 640px and stacked below; no sideways scroll at 320px', async ({ page }) => {
        await page.setViewportSize({ width: 1280, height: 900 });
        await page.goto('/?open=c3');
        const label = page.locator('label[for="boe-3-subject"]');
        const input = page.locator('#boe-3-subject');
        let [l, i] = [await label.boundingBox(), await input.boundingBox()];
        expect(Math.abs(l.y - i.y)).toBeLessThan(2); // same row
        expect(l.x + l.width).toBeGreaterThanOrEqual(i.x - 1); // touching
        // The date add-on and the To/Subject add-ons line up.
        const widths = await page.locator('#boe-3 label').evaluateAll((els) => els.map((el) => Math.round(el.getBoundingClientRect().width)));
        expect(new Set(widths.slice(0, 3)).size).toBe(1);

        await page.setViewportSize({ width: 640, height: 450 });
        [l, i] = [await label.boundingBox(), await input.boundingBox()];
        expect(Math.abs(l.y - i.y)).toBeLessThan(2);

        await page.setViewportSize({ width: 320, height: 640 });
        [l, i] = [await label.boundingBox(), await input.boundingBox()];
        expect(i.y).toBeGreaterThan(l.y + l.height - 1); // stacked
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        expect(overflow).toBeLessThanOrEqual(0);
    });

    // T-086 review: at 640–767px the joined To/Subject inputs pushed the copy buttons out of
    // the panel. The long-subject congregations (c5, c6) and long recipient lists (d1) are the worst cases.
    for (const width of [640, 700]) {
        for (const open of ['c5', 'c6', 'd1', 'd3', 'd5']) {
            test(`nothing scrolls sideways at ${width}px with ${open} open`, async ({ page }) => {
                await page.setViewportSize({ width, height: 800 });
                await page.goto(`/?open=${open}`);
                const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
                expect(overflow).toBeLessThanOrEqual(0);
                // Every copy button stays inside its panel.
                const panel = await page.locator('[role="region"]:not([hidden])').boundingBox();
                for (const button of await page.locator('[role="region"]:not([hidden]) [data-copy-text]').all()) {
                    const box = await button.boundingBox();
                    expect(box.x + box.width).toBeLessThanOrEqual(panel.x + panel.width + 0.5);
                }
            });
        }
    }

    test('the congregation page reflows at 320px', async ({ page }) => {
        await page.setViewportSize({ width: 320, height: 640 });
        await page.goto('/congregations/1');
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        expect(overflow).toBeLessThanOrEqual(0);
    });
});
