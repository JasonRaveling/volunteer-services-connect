// T-077: adding a security key, end to end with Chromium's virtual authenticator, and what the
// user sees when the page's address can't use keys (e.g. http://127.0.0.1:8000 while APP_URL is
// http://localhost:8000: the browser throws SecurityError and the server would refuse the origin).
import { test, expect, fixtures, signIn, gotoConfirmingPassword, USERS } from './fixtures.js';

async function signInAs(page, { email, password }) {
    await page.goto('/login');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(password);
    await page.locator('main button[type=submit]').first().click();
}

async function addVirtualAuthenticator(page) {
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('WebAuthn.enable');
    await cdp.send('WebAuthn.addVirtualAuthenticator', {
        options: { protocol: 'ctap2', transport: 'usb', hasResidentKey: false, hasUserVerification: true, isUserVerified: true, automaticPresenceSimulation: true },
    });
}

test('at the app address a key is added and then signs in (virtual authenticator)', async ({ page }) => {
    const user = fixtures().keyUser;
    await addVirtualAuthenticator(page);
    await signInAs(page, user);
    await gotoConfirmingPassword(page, '/profile/two-factor/keys/create', user.password);

    await page.locator('#name').fill('Virtual key');
    await page.getByRole('button', { name: 'Add key' }).click();
    await expect(page).toHaveURL(/\/profile\/two-factor\/recovery-codes$/);
    await expect(page.getByText('Two-factor sign-in is on.')).toBeVisible();

    // The same key works at the sign-in challenge.
    await page.context().clearCookies();
    await signInAs(page, user);
    await expect(page).toHaveURL(/two-factor-challenge/);
    await page.goto('/two-factor-challenge?method=key');
    await page.getByRole('button', { name: 'Use security key' }).click();
    await expect(page).not.toHaveURL(/two-factor-challenge|login/);
});

test('at an address the server does not accept, the page says where to go instead', async ({ page }) => {
    // Simulated: the served page lists a different allowed origin than the one we're on.
    await page.route('**/profile/two-factor/keys/create', async (route) => {
        const response = await route.fetch();
        const html = (await response.text()).replace(/data-allowed-origins="[^"]*"/, 'data-allowed-origins="[&quot;http://localhost:8000&quot;]"');
        await route.fulfill({ response, body: html });
    });
    // The admin (no key yet; the key user above already has two-factor on).
    await signIn(page);
    await gotoConfirmingPassword(page, '/profile/two-factor/keys/create', USERS.admin.password);

    await expect(page.locator('#key-status')).toHaveText(
        "Security keys don't work at this address. Go to http://localhost:8000/profile/two-factor/keys/create and try there (you may need to sign in again).",
    );
    await expect(page.getByRole('button', { name: 'Add key' })).toBeHidden();
    await expect(page.locator('#key-status')).toHaveAttribute('role', 'status');

    // The address is a real link (reviewer's T-077 decision), inside the status region.
    const target = 'http://localhost:8000/profile/two-factor/keys/create';
    const link = page.locator('#key-status').getByRole('link', { name: target });
    await expect(link).toHaveAttribute('href', target);
    await page.keyboard.press('Tab'); // reachable by keyboard
    await page.setViewportSize({ width: 320, height: 800 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
});

test('the set-up chooser hides the key option at such an address and says where to go', async ({ page }) => {
    await page.route('**/profile/two-factor', async (route) => {
        if (route.request().method() !== 'GET') return route.continue();
        const response = await route.fetch();
        const html = (await response.text()).replace(/data-allowed-origins="[^"]*"/, 'data-allowed-origins="[&quot;http://localhost:8000&quot;]"');
        await route.fulfill({ response, body: html });
    });
    await signIn(page);
    await page.goto('/profile/two-factor');

    await expect(page.getByRole('link', { name: 'Use an authenticator app' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Use a security key or passkey' })).toBeHidden();
    await expect(page.locator('[data-webauthn-unavailable]')).toBeHidden();
    const note = page.locator('[data-webauthn-wrong-origin-note]');
    await expect(note).toBeVisible();
    await expect(note).toContainText("Security keys and passkeys aren't offered at this address.");
    // The link is server-rendered from the real first allowed origin (here the e2e server's).
    const link = note.getByRole('link', { name: /^http:\/\/localhost:\d+\/profile\/two-factor$/ });
    await expect(link).toHaveAttribute('href', await link.textContent());
});

test('at the app address the chooser still offers keys and shows no note', async ({ page }) => {
    await signIn(page);
    await page.goto('/profile/two-factor');
    await expect(page.getByRole('link', { name: 'Use a security key or passkey' })).toBeVisible();
    await expect(page.locator('[data-webauthn-wrong-origin-note]')).toBeHidden();
    await expect(page.locator('[data-webauthn-unavailable]')).toBeHidden();
});

test('a SecurityError from the browser explains the address settings, not "try again"', async ({ page }) => {
    await page.addInitScript(() => {
        navigator.credentials.create = async () => { throw new DOMException('This is an invalid domain.', 'SecurityError'); };
    });
    // The admin (no key yet; the key user above already has two-factor on).
    await signIn(page);
    await gotoConfirmingPassword(page, '/profile/two-factor/keys/create', USERS.admin.password);

    const button = page.getByRole('button', { name: 'Add key' });
    await button.click();
    await expect(page.locator('#key-status')).toHaveText(/^Security keys can't be used at this address because the site's address settings don't match it\./);
    await expect(button).toBeEnabled();
    await expect(button).toBeFocused(); // T-061: focus goes back where the user was
});
