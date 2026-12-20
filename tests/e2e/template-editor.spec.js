// Template editor toolbar and insert-variable buttons (T-071): toggles expose aria-pressed
// in step with Quill's ql-active and show "on" without relying on colour; inserted tokens
// keep bold/italic but never land inside a link (T-024).
import { test, expect, signIn, useTheme } from './fixtures.js';

const section = (page) => page.locator('[data-template]').first();
const editor = (page) => section(page).locator('.ql-editor');
const toolbarButton = (page, cls) => section(page).locator(`.ql-toolbar button.${cls}`);

// Start from an empty body with the caret in it.
async function emptyEditor(page) {
    await editor(page).click();
    await page.keyboard.press('ControlOrMeta+a');
    await page.keyboard.press('Delete');
    await expect(editor(page)).toHaveClass(/ql-blank/);
}

// sRGB of any CSS colour (Chromium reports Tailwind's oklch as-is), via a canvas pixel.
const rgbOf = (page, colour) => page.evaluate((c) => {
    const ctx = Object.assign(document.createElement('canvas'), { width: 1, height: 1 }).getContext('2d');
    ctx.fillStyle = c;
    ctx.fillRect(0, 0, 1, 1);
    return [...ctx.getImageData(0, 0, 1, 1).data].slice(0, 3);
}, colour);

const contrast = (a, b) => {
    const lum = (rgb) => {
        const [r, g, bl] = rgb.map((v) => {
            const s = v / 255;
            return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
        });
        return 0.2126 * r + 0.7152 * g + 0.0722 * bl;
    };
    const [hi, lo] = [lum(a), lum(b)].sort((x, y) => y - x);
    return (hi + 0.05) / (lo + 0.05);
};

const styles = (locator) => locator.evaluate((el) => {
    const cs = getComputedStyle(el);
    return { color: cs.color, background: cs.backgroundColor, shadow: cs.boxShadow, outline: `${cs.outlineStyle} ${cs.outlineWidth}` };
});

test.beforeEach(async ({ page }) => {
    await signIn(page);
    await page.goto('/templates');
});

test('aria-pressed follows clicks, keyboard shortcuts and cursor moves', async ({ page }) => {
    const bold = toolbarButton(page, 'ql-bold');
    const italic = toolbarButton(page, 'ql-italic');
    const bullet = section(page).locator('.ql-toolbar button.ql-list[value="bullet"]');
    // Every toggle starts with a state; action buttons (indent, clear formatting) have none.
    await expect(bold).toHaveAttribute('aria-pressed', /^(true|false)$/);
    await expect(toolbarButton(page, 'ql-clean')).not.toHaveAttribute('aria-pressed');
    await expect(section(page).locator('.ql-toolbar button.ql-indent').first()).not.toHaveAttribute('aria-pressed');

    await emptyEditor(page);
    await expect(bold).toHaveAttribute('aria-pressed', 'false');

    await page.keyboard.type('plain ');
    await page.keyboard.press('ControlOrMeta+b'); // shortcut
    await expect(bold).toHaveAttribute('aria-pressed', 'true');
    await page.keyboard.type('bold');
    await expect(bold).toHaveAttribute('aria-pressed', 'true');

    await page.keyboard.press('Home'); // cursor move into plain text
    await expect(bold).toHaveAttribute('aria-pressed', 'false');
    await page.keyboard.press('End');
    await expect(bold).toHaveAttribute('aria-pressed', 'true');

    // Leaving the editor (Shift+Tab reaches the toolbar) keeps the caret's state.
    await page.keyboard.press('Shift+Tab');
    await expect(toolbarButton(page, 'ql-clean')).toBeFocused();
    await expect(bold).toHaveAttribute('aria-pressed', 'true');
    await expect(bold).toHaveClass(/ql-active/);
    await editor(page).focus();
    await page.keyboard.press('End');

    await italic.click(); // toolbar click
    await expect(italic).toHaveAttribute('aria-pressed', 'true');
    await expect(italic).toHaveClass(/ql-active/);
    await italic.click();
    await expect(italic).toHaveAttribute('aria-pressed', 'false');

    await bullet.click();
    await expect(bullet).toHaveAttribute('aria-pressed', 'true');
    await page.keyboard.press('Enter');
    await page.keyboard.press('Enter'); // an empty item ends the list
    await expect(bullet).toHaveAttribute('aria-pressed', 'false');
});

test('a token inserted while bold or italic is on keeps the format', async ({ page }) => {
    const token = section(page).locator('[data-insert-token]').first();
    const text = `{{ ${await token.getAttribute('data-insert-token')} }}`;

    await emptyEditor(page);
    await page.keyboard.press('ControlOrMeta+b');
    await page.keyboard.type('Dear ');
    await token.click();
    await expect(editor(page).locator('strong')).toHaveText(`Dear ${text}`);

    // Toggled at the caret only (no text typed yet): honoured too.
    await editor(page).click();
    await page.keyboard.press('End');
    await page.keyboard.press('ControlOrMeta+b'); // bold off
    await page.keyboard.press('ControlOrMeta+i'); // italic on
    await token.click();
    await expect(editor(page).locator('em')).toHaveText(text);
    await expect(editor(page).locator('em strong, strong em')).toHaveCount(0);
});

test('a token inserted right after a link is not part of the link', async ({ page }) => {
    const token = section(page).locator('[data-insert-token]').first();
    const text = `{{ ${await token.getAttribute('data-insert-token')} }}`;

    await emptyEditor(page);
    await page.keyboard.press('ControlOrMeta+b');
    await page.keyboard.type('site');
    await page.keyboard.press('Shift+Home');
    await toolbarButton(page, 'ql-link').click();
    const urlField = section(page).locator('.ql-tooltip input[type=text]');
    await urlField.fill('https://example.com');
    await urlField.press('Enter');
    await expect(editor(page).locator('a')).toHaveText('site');

    await editor(page).click();
    await page.keyboard.press('End');
    await token.click();
    await expect(editor(page).locator('a')).toHaveText('site');
    // Still bold, as the text before it was, but outside the link.
    await expect(editor(page)).toContainText(`site${text}`);
    expect((await editor(page).locator('strong').allTextContents()).join('')).toContain(text);
    expect(await editor(page).locator('a').evaluate((a) => a.textContent)).not.toContain('{{');
});

for (const theme of ['light', 'dark']) {
    test(`on state: fill and 2px bar with >= 3:1 contrast, visible focus ring (${theme})`, async ({ page }) => {
        await useTheme(page, theme);
        await emptyEditor(page);
        await page.keyboard.press('ControlOrMeta+b');
        const on = toolbarButton(page, 'ql-bold');
        const off = toolbarButton(page, 'ql-italic');
        await expect(on).toHaveAttribute('aria-pressed', 'true');
        await page.mouse.move(0, 0); // no hover styles

        const onStyle = await styles(on);
        const offStyle = await styles(off);
        const toolbarBg = await section(page).locator('.ql-toolbar').evaluate((el) => getComputedStyle(el).backgroundColor);
        expect(onStyle.shadow).toMatch(/inset/);
        expect(onStyle.shadow).toMatch(/-2px/);
        expect(offStyle.shadow).toBe('none');
        expect(onStyle.background).not.toBe(offStyle.background);

        // The bar (glyph colour) against the fill above it and the toolbar around it.
        const bar = await rgbOf(page, onStyle.color);
        const fill = await rgbOf(page, onStyle.background);
        const toolbar = await rgbOf(page, toolbarBg);
        const glyphOff = await rgbOf(page, offStyle.color);
        const report = {
            barVsFill: contrast(bar, fill),
            barVsToolbar: contrast(bar, toolbar),
            glyphOffVsToolbar: contrast(glyphOff, toolbar),
            fillVsToolbar: contrast(fill, toolbar),
        };
        test.info().annotations.push({ type: `contrast ${theme}`, description: JSON.stringify(report) });
        console.log(`T-071 contrast ${theme}:`, JSON.stringify(Object.fromEntries(Object.entries(report).map(([k, v]) => [k, v.toFixed(2)]))));
        expect(report.barVsFill).toBeGreaterThanOrEqual(3);
        expect(report.barVsToolbar).toBeGreaterThanOrEqual(3);
        expect(report.glyphOffVsToolbar).toBeGreaterThanOrEqual(3);

        // Keyboard focus shows the global outline on both states.
        await off.focus();
        await page.keyboard.press('Shift+Tab');
        await page.keyboard.press('Tab');
        await expect(off).toBeFocused();
        expect((await styles(off)).outline).toBe('solid 2px');
        await page.keyboard.press('Shift+Tab');
        await expect(on).toBeFocused();
        expect((await styles(on)).outline).toBe('solid 2px');
    });

    test(`forced colours: the on toggle is Highlight, the others are not (${theme})`, async ({ page }) => {
        await useTheme(page, theme, false);
        await page.emulateMedia({ forcedColors: 'active' });
        await emptyEditor(page);
        await page.keyboard.press('ControlOrMeta+b');
        const on = toolbarButton(page, 'ql-bold');
        await expect(on).toHaveAttribute('aria-pressed', 'true');
        await page.mouse.move(0, 0);

        const highlight = await page.evaluate(() => {
            const probe = document.body.appendChild(document.createElement('span'));
            probe.style.cssText = 'forced-color-adjust:none;background-color:Highlight;color:HighlightText';
            const cs = getComputedStyle(probe);
            const out = { background: cs.backgroundColor, color: cs.color };
            probe.remove();
            return out;
        });
        const onStyle = await styles(on);
        const offStyle = await styles(toolbarButton(page, 'ql-italic'));
        expect(onStyle.background).toBe(highlight.background);
        expect(onStyle.color).toBe(highlight.color);
        expect(offStyle.background).not.toBe(highlight.background);
        // Glyph strokes follow the text colour, so they stay visible on Highlight.
        const stroke = await on.locator('.ql-stroke').first().evaluate((el) => getComputedStyle(el).stroke);
        expect(stroke).toBe(highlight.color);
    });
}

test.describe('highlighted text is replaced by the token (T-080)', () => {
    const tokenOf = async (page) => {
        const button = section(page).locator('[data-insert-token]').first();
        return { button, text: `{{ ${await button.getAttribute('data-insert-token')} }}` };
    };
    const selectBack = async (page, count) => {
        for (let i = 0; i < count; i += 1) await page.keyboard.press('Shift+ArrowLeft');
    };

    test('plain text: replaced, focus back in the editor, one undo restores it', async ({ page }) => {
        const { button, text } = await tokenOf(page);
        await emptyEditor(page);
        await page.keyboard.type('Dear NAME,');
        await page.waitForTimeout(1100); // Quill merges changes within 1 s; keep typing a separate step
        await page.keyboard.press('ArrowLeft');
        await selectBack(page, 4);
        await button.click();
        await expect(editor(page)).toHaveText(`Dear ${text},`);
        await expect(editor(page)).toBeFocused();

        await page.keyboard.press('ControlOrMeta+z');
        await expect(editor(page)).toHaveText('Dear NAME,');
    });

    test('bold text: the token takes the bold, and Bold stays pressed', async ({ page }) => {
        const { button, text } = await tokenOf(page);
        await emptyEditor(page);
        await page.keyboard.type('Hi ');
        await page.keyboard.press('ControlOrMeta+b');
        await page.keyboard.type('NAME');
        await selectBack(page, 4);
        await button.click();
        await expect(editor(page)).toHaveText(`Hi ${text}`);
        await expect(editor(page).locator('strong')).toHaveText(text);
        await expect(toolbarButton(page, 'ql-bold')).toHaveAttribute('aria-pressed', 'true');
        // The caret is right after the token.
        await page.keyboard.type('!');
        await expect(editor(page)).toHaveText(`Hi ${text}!`);
    });

    test('a selection running out of a link: the link is cut short, the token is outside it', async ({ page }) => {
        const { button, text } = await tokenOf(page);
        await emptyEditor(page);
        await page.keyboard.type('site');
        await page.keyboard.press('Shift+Home');
        await toolbarButton(page, 'ql-link').click();
        const urlField = section(page).locator('.ql-tooltip input[type=text]');
        await urlField.fill('https://example.com');
        await urlField.press('Enter');
        await editor(page).click();
        await page.keyboard.press('End');
        await page.keyboard.type(' now');
        await selectBack(page, 6); // "te now"
        await button.click();
        await expect(editor(page)).toHaveText(`si${text}`);
        await expect(editor(page).locator('a')).toHaveText('si');
    });

    test('a selection across list items: replaced, the items join', async ({ page }) => {
        const { button, text } = await tokenOf(page);
        await emptyEditor(page);
        await section(page).locator('.ql-toolbar button.ql-list[value="bullet"]').click();
        await page.keyboard.type('one');
        await page.keyboard.press('Enter');
        await page.keyboard.type('two');
        await page.waitForTimeout(1100); // typing and the replace are separate undo steps
        await page.keyboard.press('ControlOrMeta+a');
        await button.click();
        await expect(editor(page).locator('li')).toHaveCount(1);
        await expect(editor(page).locator('li')).toHaveText(text);
        await page.keyboard.press('ControlOrMeta+z');
        await expect(editor(page).locator('li')).toHaveText(['one', 'two']);
    });
});

for (const theme of ['light', 'dark']) {
    test(`after a failed save, the editor has the invalid border of the other fields (${theme})`, async ({ page }) => {
        await useTheme(page, theme);
        await emptyEditor(page);
        // An empty Subject too, as the reference invalid field (skip the browser's own check).
        await section(page).locator('[data-editor-subject]').fill('');
        await section(page).evaluate((el) => { el.closest('form').noValidate = true; });
        await page.locator('main button[type=submit]').first().click();
        await expect(editor(page)).toHaveAttribute('aria-invalid', 'true');

        const border = (locator) => locator.evaluate((el) => {
            const cs = getComputedStyle(el);
            return { color: cs.borderBottomColor, width: cs.borderBottomWidth, top: cs.borderTopWidth };
        });
        const box = await border(section(page).locator('.ql-container'));
        const subject = await border(section(page).locator('[data-editor-subject]'));
        await expect(section(page).locator('[data-editor-subject]')).toHaveAttribute('aria-invalid', 'true');
        expect(box).toEqual(subject); // same colour and 2px width as the invalid Subject field

        // The focus ring still shows on top of it.
        await editor(page).focus();
        const outline = await section(page).locator('.ql-container').evaluate((el) => `${getComputedStyle(el).outlineStyle} ${getComputedStyle(el).outlineWidth}`);
        expect(outline).toBe('solid 2px');

        // Forced colours: still a 2px border, as for Subject.
        await page.emulateMedia({ forcedColors: 'active' });
        const forcedBox = await border(section(page).locator('.ql-container'));
        const forcedSubject = await border(section(page).locator('[data-editor-subject]'));
        expect(forcedBox.width).toBe('2px');
        expect(forcedBox).toEqual(forcedSubject);
    });
}
