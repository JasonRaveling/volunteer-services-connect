// Volunteers (T-043): the quick-add congregation dialog (dialog.js + congregation-quick-add.js).
import { test, expect, signIn } from './fixtures.js';

test.beforeEach(async ({ page }) => {
    await signIn(page);
    await page.goto('/volunteers/create');
});

test('quick-add: focus in, Enter submits only the dialog form, errors inline, focus returns', async ({ page }) => {
    const open = page.getByRole('button', { name: 'Add a congregation' });
    const dialog = page.getByRole('dialog', { name: 'Add a congregation' });
    const name = dialog.getByLabel('Name');

    await open.focus();
    await page.keyboard.press('Enter');
    await expect(dialog).toBeVisible();
    await expect(name).toBeFocused();

    // Empty: inline error, still open, the volunteer form wasn't submitted.
    await page.keyboard.press('Enter');
    await expect(dialog.locator('#quick-cong-error')).toHaveText('Name is required.');
    await expect(dialog).toBeVisible();
    await expect(page).toHaveURL(/\/volunteers\/create$/);

    // Duplicate (case-insensitive): the server's message, focus back on Name.
    await name.fill('pine valley congregation');
    await page.keyboard.press('Enter');
    await expect(dialog.locator('#quick-cong-error')).toContainText('already exists');
    await expect(name).toBeFocused();

    const newName = `E2E Hall ${Date.now()}`;
    await name.fill(newName);
    await page.keyboard.press('Enter');
    await expect(dialog).toBeHidden();
    await expect(page.locator('#congregation_id option:checked')).toHaveText(newName);
    await expect(open).toBeFocused();

    // Escape closes it again and returns focus.
    await page.keyboard.press('Enter');
    await expect(dialog).toBeVisible();
    await expect(dialog.locator('#quick-cong-error')).toHaveText('');
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(open).toBeFocused();
});

test('filters are labelled and keep their values', async ({ page }) => {
    await page.goto('/volunteers');
    await page.getByLabel('Search by name').fill('a');
    await page.getByLabel('Status').selectOption('approved');
    await Promise.all([page.waitForURL(/q=a/, { waitUntil: 'load' }), page.getByRole('button', { name: 'Filter' }).click()]);
    await expect(page.getByLabel('Status')).toHaveValue('approved');
    await expect(page.getByRole('link', { name: 'Clear filters' })).toBeVisible();
});

test("delete asks first, with the volunteer's name", async ({ page }) => {
    await page.goto("/volunteers?q=O'Brien");
    // The demo data and server.mjs each add a Sean O'Brien.
    const button = page.getByRole('button', { name: "Delete Sean O'Brien" }).first();
    let message = null;
    page.once('dialog', (d) => { message = d.message(); d.dismiss(); });
    await button.click();
    expect(message).toBe("Delete Sean O'Brien?");
    await expect(button).toBeVisible();
});

test('select and input in a row are the same height', async ({ page }) => {
    await page.goto('/volunteers');
    const input = await page.locator('#q').boundingBox();
    const select = await page.locator('#status').boundingBox();
    expect(Math.round(select.height)).toBe(Math.round(input.height));
    expect(Math.round(select.y)).toBe(Math.round(input.y));
});
