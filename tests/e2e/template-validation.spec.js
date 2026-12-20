// T-081: a template body cleared in the editor can't be saved; the error names the template,
// the summary link lands in the editor, and the editor is marked invalid and described by it.
import { test, expect, signIn } from './fixtures.js';

test('clearing a template body and saving shows a readable error tied to the editor', async ({ page }) => {
    await signIn(page);
    await page.goto('/templates');

    const editor = page.locator('#overseer-body');
    await editor.click();
    await page.keyboard.press('ControlOrMeta+a');
    await page.keyboard.press('Delete');
    await expect(editor).toHaveText('');
    await page.getByRole('button', { name: 'Save templates' }).click();

    const message = "Write the body of the Overseers email. It can't be empty.";
    const summary = page.getByRole('group', { name: "There's a problem" });
    await expect(summary).toBeFocused();
    await expect(page.locator('#overseer-body-error')).toHaveText(message);

    const body = page.locator('#overseer-body');
    await expect(body).toHaveAttribute('aria-invalid', 'true');
    await expect(body).toHaveAccessibleDescription(new RegExp(`^${message.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}`));

    await summary.getByRole('link', { name: message }).click();
    await expect(body).toBeFocused();

    // The Bodies of Elders template was valid and is not flagged.
    await expect(page.locator('#boe-body')).not.toHaveAttribute('aria-invalid', 'true');
});
