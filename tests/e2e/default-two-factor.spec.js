// Default two-factor method (T-117, spec T-116 §5): the challenge opens on the default, a
// security-key default starts the browser prompt once by itself (never again after a cancel
// or a refusal), and the profile setting works by keyboard. navigator.credentials.get is
// stubbed, so no authenticator is needed.
import { test, expect, fixtures, totp, useTheme, expectNoAxeViolations } from './fixtures.js';

// 'credential' resolves after 300 ms with an unverifiable key (the server then refuses it);
// 'cancel' rejects like a person dismissing the prompt (after 1.5 s); 'refuse' rejects at
// once, like Safari refusing a prompt that no click started.
async function stubGet(page, mode) {
    await page.addInitScript((outcome) => {
        window.__webauthnCalls = [];
        const bytes = (text) => new TextEncoder().encode(text).buffer;
        navigator.credentials.get = async () => {
            window.__webauthnCalls.push('get');
            if (outcome === 'refuse') throw new DOMException('Not allowed without a user gesture.', 'NotAllowedError');
            await new Promise((resolve) => setTimeout(resolve, outcome === 'cancel' ? 1500 : 300));
            if (outcome === 'cancel') throw new DOMException('The operation was cancelled.', 'NotAllowedError');
            return {
                id: 'ZmFrZQ', rawId: bytes('fake'), type: 'public-key', authenticatorAttachment: 'cross-platform',
                response: { clientDataJSON: bytes('{}'), authenticatorData: bytes('a'), signature: bytes('s') },
                getClientExtensionResults: () => ({}),
            };
        };
    }, mode);
}

async function passwordStep(page, handle) {
    const { email, password } = fixtures().defaultMethod[handle];
    await page.goto('/login');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(password);
    await page.locator('main button[type=submit]').first().click();
    await expect(page).toHaveURL(/\/two-factor-challenge/);
}

const calls = (page) => page.evaluate(() => window.__webauthnCalls);
const keyButton = (page) => page.getByRole('button', { name: 'Use security key' });
const status = (page) => page.locator('#key-status');

test('a key default starts the prompt once without a click and posts the key once', async ({ page }) => {
    await stubGet(page, 'credential');
    const posts = [];
    page.on('request', (r) => {
        if (r.method() === 'POST' && new URL(r.url()).pathname === '/two-factor-challenge') posts.push(r);
    });

    await passwordStep(page, 'keyDefault');
    await expect(page.getByText('Your browser will ask for your security key or passkey. If nothing appears, select Use security key.')).toBeVisible();
    await expect(status(page)).toHaveText(/^Waiting for your security key/);

    // The fake key is refused by the server: back on the page with the error, no new prompt.
    await expect(status(page)).toHaveText(/That security key didn't work|This key isn't registered to your account/);
    expect(posts).toHaveLength(1);
    expect(await calls(page)).toEqual([]);
    await expect(page.getByText('Use your security key or passkey to finish signing in.')).toBeVisible();
    await expect(keyButton(page)).toBeFocused();
});

test('a cancel shows the message, focuses the button and never prompts again', async ({ page }) => {
    await stubGet(page, 'cancel');
    await passwordStep(page, 'keyDefault');

    await expect(status(page)).toHaveText(/^Sign-in with your security key didn't finish/);
    await expect(keyButton(page)).toBeEnabled();
    await expect(keyButton(page)).toBeFocused();
    await page.waitForTimeout(3000);
    expect(await calls(page)).toEqual(['get']);
});

test('a browser that refuses the automatic prompt falls back quietly to the button', async ({ page }) => {
    await stubGet(page, 'refuse');
    await passwordStep(page, 'keyDefault');

    await expect.poll(() => calls(page)).toEqual(['get']);
    await expect(keyButton(page)).toBeEnabled();
    await expect(keyButton(page)).toBeFocused();
    await expect(status(page)).toHaveText('');
    await expectNoAxeViolations(page, 'auto-started challenge');

    // The button is a normal, button-started run: a refusal there is a real failure message.
    await keyButton(page).click();
    await expect.poll(() => calls(page)).toEqual(['get', 'get']);
    await expect(status(page)).toHaveText(/^Sign-in with your security key didn't finish/);
});

test('an app default asks for no key; choosing "Use a security key" starts it once', async ({ page }) => {
    await stubGet(page, 'cancel');
    await passwordStep(page, 'chooser');

    await expect(page.locator('#code')).toBeFocused();
    expect(await calls(page)).toEqual([]);

    await page.getByRole('link', { name: 'Use a security key' }).click();
    await expect(status(page)).toHaveText(/^Waiting for your security key/);
    await expect(status(page)).toHaveText(/^Sign-in with your security key didn't finish/);
    expect(await calls(page)).toEqual(['get']);
});

test('coming back to the challenge with Back does not prompt a second time', async ({ page }) => {
    await stubGet(page, 'cancel');
    await passwordStep(page, 'keyDefault');
    await expect(status(page)).toHaveText(/^Sign-in with your security key didn't finish/);

    await page.getByRole('link', { name: 'Use a recovery code' }).click();
    await page.goBack();
    await expect(keyButton(page)).toBeVisible();
    await page.waitForTimeout(2000);
    // Restored from the back/forward cache: still the one call. (A full reload is a new
    // arrival and may prompt once, so at most one call either way.)
    expect((await calls(page)).length).toBeLessThanOrEqual(1);
});

test('profile: choose the default by keyboard, kept after a reload, axe clean', async ({ page }) => {
    const { secret } = fixtures().defaultMethod.chooser;
    await passwordStep(page, 'chooser');
    await page.locator('#code').fill(totp(secret));
    await page.locator('#code').press('Enter');
    await expect(page).not.toHaveURL(/two-factor-challenge|login/);

    await page.goto('/profile');
    const group = page.getByRole('group', { name: 'Default sign-in method' });
    await expect(group).toHaveAccessibleDescription("We'll ask for this first when you sign in. You can still choose another way on the sign-in page.");
    const app = group.getByRole('radio', { name: 'Authenticator app' });
    const key = group.getByRole('radio', { name: 'Security key' });
    await expect(app).toBeChecked();

    await app.focus();
    await page.keyboard.press('ArrowDown');
    await expect(key).toBeChecked();
    await page.keyboard.press('Tab');
    await expect(page.getByRole('button', { name: 'Save default method' })).toBeFocused();
    await page.keyboard.press('Enter');

    await expect(page.getByText('Your default sign-in method is now your security key.')).toBeVisible();
    await page.reload();
    await expect(key).toBeChecked();
    await expectNoAxeViolations(page, 'profile with default method (light)');
    await useTheme(page, 'dark');
    await expectNoAxeViolations(page, 'profile with default method (dark)');

    // Forced colours: native radios, so the checked one still shows.
    await page.emulateMedia({ forcedColors: 'active' });
    await expect(key).toBeChecked();
    await expect(key).toBeVisible();

    // Put it back for any later run against the same server.
    await app.check();
    await page.getByRole('button', { name: 'Save default method' }).click();
    await expect(page.getByText('Your default sign-in method is now your authenticator app.')).toBeVisible();
});
