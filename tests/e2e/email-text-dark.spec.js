// T-120 (T-119 spec): email previews (.email-text) follow dark mode on the Emails page and the
// share page's list view. The generated inline colours are mapped in app.css for display only;
// the Copy button and a manual Ctrl+C both still copy the original light, inline-styled HTML.
import { test, expect, fixtures, signIn, useTheme } from './fixtures.js';

const DENIED = 'rgb(137, 0, 0)'; // #890000, the email's Not Approved colour
const APPROVED = 'rgb(0, 107, 0)'; // #006b00

// What a Tailwind colour token computes to in this browser (oklch), via a probe element.
const token = (page, name, prop = 'color') => page.evaluate(([n, p]) => {
    const probe = document.createElement('div');
    probe.style[p] = `var(--color-${n})`;
    document.body.append(probe);
    const value = getComputedStyle(probe)[p];
    probe.remove();
    return value;
}, [name, prop]);

const computed = (locator, prop) => locator.evaluate((el, p) => getComputedStyle(el)[p], prop);

// The first congregation's email on the Emails page, opened (the demo data gives it all
// three status groups).
async function openEmail(page) {
    await page.goto('/?open=c1');
    const section = page.locator('#boe-accordion .email-section').filter({ visible: true }).first();
    await expect(section.locator('.email-text')).toBeVisible();
    return section;
}

async function openShareList(page, theme) {
    await page.goto('/login');
    await page.evaluate((value) => {
        localStorage.setItem('theme', value);
        localStorage.setItem('vsc.shareView', 'list');
    }, theme);
    await page.goto(`/o/${fixtures().share.open}`);
    await expect(page.locator('html')).toHaveAttribute('data-theme', theme);
    const box = page.locator('.email-text');
    await expect(box).toBeVisible();
    return box;
}

// Select the contents of `from` to the end of `to` (both inside the page), then Ctrl+C.
async function selectAndCopy(page, from, to = from) {
    const start = await from.elementHandle();
    const end = await to.elementHandle();
    await page.evaluate(([a, b]) => {
        const range = document.createRange();
        range.setStart(a.firstChild, 0);
        range.setEnd(b.lastChild, b.lastChild.nodeType === Node.TEXT_NODE ? b.lastChild.length : b.lastChild.childNodes.length);
        const selection = document.getSelection();
        selection.removeAllRanges();
        selection.addRange(range);
    }, [start, end]);
    await page.keyboard.press('ControlOrMeta+C');
    return page.evaluate(async () => {
        const [item] = await navigator.clipboard.read();
        return {
            types: [...item.types].sort(),
            html: item.types.includes('text/html') ? await (await item.getType('text/html')).text() : '',
            text: await (await item.getType('text/plain')).text(),
        };
    });
}

test.describe('Emails page', () => {
    test.use({ permissions: ['clipboard-read', 'clipboard-write'] });
    test.beforeEach(async ({ page }) => signIn(page));

    test('dark: the body is gray-900 with mapped status colours; light: unchanged', async ({ page }) => {
        await useTheme(page, 'dark');
        let section = await openEmail(page);
        const text = section.locator('.email-text');
        expect(await computed(text, 'backgroundColor')).toBe(await token(page, 'gray-900', 'backgroundColor'));
        expect(await computed(text, 'color')).toBe(await token(page, 'gray-100'));
        const denied = text.locator('li[style*="color:#890000"]').first();
        expect(await computed(denied, 'color')).toBe(await token(page, 'red-300'));
        expect(await computed(denied, 'color')).not.toBe(DENIED);
        expect(await computed(text.locator('li[style*="color:#006b00"]').first(), 'color')).toBe(await token(page, 'green-300'));
        expect(await computed(text.locator('li[style*="color:#373737"]').first(), 'color')).toBe(await token(page, 'gray-300'));

        await useTheme(page, 'light');
        section = await openEmail(page);
        expect(await computed(section.locator('.email-text'), 'backgroundColor')).toBe('rgb(255, 255, 255)');
        expect(await computed(section.locator('.email-text li[style*="color:#890000"]').first(), 'color')).toBe(DENIED);
        expect(await computed(section.locator('.email-text li[style*="color:#006b00"]').first(), 'color')).toBe(APPROVED);
    });

    test('dark: the Copy button still copies the original light HTML', async ({ page }) => {
        await useTheme(page, 'dark');
        const section = await openEmail(page);
        const original = await section.locator('.email-text').evaluate((el) => el.innerHTML);
        await section.locator('.copy-button').click();
        await expect(section.locator('.copy-button')).toHaveAttribute('data-state', 'copied');
        const html = await page.evaluate(async () => (await (await (await navigator.clipboard.read())[0].getType('text/html')).text()));
        expect(html).toContain(original);
        expect(html).toContain('color:#890000');
        expect(html).toContain('color:#006b00');
        expect(html).not.toContain('oklch');
        expect(html).not.toContain('background');
    });

    test('dark: a manual copy inside one line keeps its inline light colour', async ({ page }) => {
        await useTheme(page, 'dark');
        const section = await openEmail(page);
        const li = section.locator('.email-text li[style*="color:#890000"]').first();
        const copied = await selectAndCopy(page, li);
        expect(copied.types).toEqual(['text/html', 'text/plain']);
        // Within one line: inline text, a <span> with the line's style (not a new bullet).
        expect(copied.html).toMatch(/^<span style="color:#890000;">[^<]/);
        expect(copied.html).not.toMatch(/<(ul|li)\b/);
        expect(copied.html).not.toContain('oklch(');
        expect(copied.html).not.toContain('background-color');
        expect(copied.text).toBe(await li.evaluate((el) => el.textContent));
    });

    test('dark: a few words from the middle of a line paste as inline text in its colour', async ({ page }) => {
        await useTheme(page, 'dark');
        const section = await openEmail(page);
        const li = section.locator('.email-text li[style*="color:#890000"]').first();
        const handle = await li.elementHandle();
        const words = await page.evaluate((el) => {
            const node = el.firstChild; // the name's text node
            const range = document.createRange();
            range.setStart(node, 1);
            range.setEnd(node, Math.min(node.length, 6));
            document.getSelection().removeAllRanges();
            document.getSelection().addRange(range);
            return range.toString();
        }, handle);
        await page.keyboard.press('ControlOrMeta+C');
        const copied = await page.evaluate(async () => {
            const [item] = await navigator.clipboard.read();
            return { html: await (await item.getType('text/html')).text(), text: await (await item.getType('text/plain')).text() };
        });
        expect(copied.text).toBe(words);
        expect(copied.html).toBe(`<span style="color:#890000;">${words.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\u00a0/g, '&nbsp;')}</span>`);
    });

    test('dark: a manual copy across the groups keeps every original colour', async ({ page }) => {
        await useTheme(page, 'dark');
        const section = await openEmail(page);
        const text = section.locator('.email-text');
        const copied = await selectAndCopy(page, text.locator(':scope > :first-child'), text.locator(':scope > :last-child'));
        for (const hex of ['#373737', '#890000', '#006b00']) expect(copied.html).toContain(`color:${hex};`);
        // Across lines the lists stay lists.
        expect(copied.html).toContain('<li style="color:#890000;">');
        expect(copied.html).not.toContain('oklch(');
        expect(copied.html).not.toContain('background-color');
        expect(copied.text).toContain('Not Approved');
    });

    test('a selection that reaches outside the email keeps the browser default copy', async ({ page }) => {
        await useTheme(page, 'dark');
        const section = await openEmail(page);
        const copied = await selectAndCopy(page, section.getByText('Email text', { exact: true }), section.locator('.email-text li').first());
        // The browser's own copy serialises computed styles (oklch colours); ours never does.
        expect(copied.text).toContain('Email text');
        expect(copied.html).toMatch(/oklch\(|rgb\(/);
    });
});

test.describe('share page list view', () => {
    test.use({ permissions: ['clipboard-read', 'clipboard-write'] });

    test('dark: gray-900 box, gray-800 ring and mapped colours; light: unchanged', async ({ page }) => {
        let box = await openShareList(page, 'dark');
        expect(await computed(box, 'backgroundColor')).toBe(await token(page, 'gray-900', 'backgroundColor'));
        expect(await computed(box, 'boxShadow')).toContain(await token(page, 'gray-800'));
        const denied = box.locator('li[style*="color:#890000"]').first();
        expect(await computed(denied, 'color')).toBe(await token(page, 'red-300'));

        box = await openShareList(page, 'light');
        expect(await computed(box, 'backgroundColor')).toBe('rgb(255, 255, 255)');
        expect(await computed(box.locator('li[style*="color:#890000"]').first(), 'color')).toBe(DENIED);
    });

    test('dark: a manual copy keeps the original colours', async ({ page }) => {
        const box = await openShareList(page, 'dark');
        const copied = await selectAndCopy(page, box.locator('li[style*="color:#890000"]').first());
        // Within one line: inline text, a <span> with the line's style (not a new bullet).
        expect(copied.html).toMatch(/^<span style="color:#890000;">[^<]/);
        expect(copied.html).not.toMatch(/<(ul|li)\b/);
        expect(copied.html).not.toContain('oklch(');
    });

    test('dark: a selection inside the "(updated …)" note keeps both the line and note styles', async ({ page }) => {
        const box = await openShareList(page, 'dark');
        const copied = await selectAndCopy(page, box.locator('li[style*="color:#890000"] small').first());
        expect(copied.html).toMatch(/^<span style="color:#890000;"><small style="color:#666;">\(updated [^<]+\)<\/small><\/span>$/);
    });

    test('dark at 320px: no horizontal scroll', async ({ page }) => {
        await page.setViewportSize({ width: 320, height: 800 });
        await openShareList(page, 'dark');
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
    });
});
