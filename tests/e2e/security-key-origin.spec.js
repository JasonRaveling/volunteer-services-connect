// T-077: adding a security key, end to end with Chromium's virtual authenticator, and what the
// user sees when the page's address can't use keys (e.g. http://127.0.0.1:8000 while APP_URL is
// http://localhost:8000: the browser throws SecurityError and the server would refuse the origin).
import { test, expect, fixtures, signIn, gotoConfirmingPassword, USERS } from './fixtures.js';

// Serve the page at `path` with data-allowed-origins replaced by what `origins(pageOrigin)`
// returns, to simulate an APP_URL that differs from the address the page is on.
async function withAllowedOrigins(page, path, origins) {
    await page.route(`**${path}`, async (route) => {
        if (route.request().method() !== 'GET') return route.continue();
        const response = await route.fetch();
        const list = JSON.stringify(origins(new URL(route.request().url()).origin)).replace(/"/g, '&quot;');
        const html = (await response.text()).replace(/data-allowed-origins="[^"]*"/, `data-allowed-origins="${list}"`);
        await route.fulfill({ response, body: html });
    });
}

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
    // Simulated: the served page lists another host than the one we're on (127.0.0.1 vs
    // localhost). Same host with another port or scheme has its own message (T-091, below).
    await withAllowedOrigins(page, '/profile/two-factor/keys/create', () => ['http://127.0.0.1:8000']);
    // The admin (no key yet; the key user above already has two-factor on).
    await signIn(page);
    await gotoConfirmingPassword(page, '/profile/two-factor/keys/create', USERS.admin.password);

    await expect(page.locator('#key-status')).toHaveText(
        "Security keys don't work at this address. Go to http://127.0.0.1:8000/profile/two-factor/keys/create and try there (you may need to sign in again).",
    );
    await expect(page.getByRole('button', { name: 'Add key' })).toBeHidden();
    await expect(page.locator('#key-status')).toHaveAttribute('role', 'status');

    // The address is a real link (reviewer's T-077 decision), inside the status region.
    const target = 'http://127.0.0.1:8000/profile/two-factor/keys/create';
    const link = page.locator('#key-status').getByRole('link', { name: target });
    await expect(link).toHaveAttribute('href', target);
    await page.keyboard.press('Tab'); // reachable by keyboard
    await page.setViewportSize({ width: 320, height: 800 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
});

test('the set-up chooser hides the key option at such an address and says where to go', async ({ page }) => {
    await withAllowedOrigins(page, '/profile/two-factor', () => ['http://127.0.0.1:8000']);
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

// T-091: the same host with another scheme or port. "Go to <address>" would name an address
// that looks like this one, so the message explains the APP_URL setting instead, with no link.
// (The e2e server is plain http, so the scheme case is simulated the other way round from a
// live site served over https with APP_URL=http://…; the script treats both alike.)
test.describe('same host, other scheme or port (T-091)', () => {
    test.beforeEach(async ({ page }) => {
        // The admin (no key yet; the key user above already has two-factor on).
        await signIn(page);
    });

    const keyPage = '/profile/two-factor/keys/create';

    test('scheme mismatch: explains the setting, no link, key button hidden', async ({ page, baseURL }) => {
        const here = new URL(baseURL).origin;
        const configured = here.replace(/^http:/, 'https:');
        await withAllowedOrigins(page, keyPage, () => [configured]);
        await gotoConfirmingPassword(page, keyPage, USERS.admin.password);

        const status = page.locator('#key-status');
        await expect(status).toHaveAttribute('role', 'status');
        await expect(status).toHaveText(
            `Security keys can't be used here because the site's address setting doesn't match this page: it's set to ${configured}, but this page is ${here} (http instead of https). Ask an administrator to set APP_URL to ${here}.`,
        );
        await expect(status.getByRole('link')).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Add key' })).toBeHidden();
        await expect(page.locator('#name')).toBeHidden();

        // Long addresses wrap: no sideways scrolling at 320px.
        await page.setViewportSize({ width: 320, height: 800 });
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
    });

    test('port mismatch: names both ports, no link', async ({ page, baseURL }) => {
        const here = new URL(baseURL);
        await withAllowedOrigins(page, keyPage, () => ['http://localhost:8000']);
        await gotoConfirmingPassword(page, keyPage, USERS.admin.password);

        const status = page.locator('#key-status');
        await expect(status).toHaveText(
            `Security keys can't be used here because the site's address setting doesn't match this page: it's set to http://localhost:8000, but this page is ${here.origin} (port ${here.port} instead of 8000). Ask an administrator to set APP_URL to ${here.origin}.`,
        );
        await expect(status.getByRole('link')).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Add key' })).toBeHidden();
    });

    test('a same-host origin later in the list is preferred over another host', async ({ page, baseURL }) => {
        const here = new URL(baseURL).origin;
        await withAllowedOrigins(page, keyPage, () => ['http://127.0.0.1:8000', here.replace(/^http:/, 'https:')]);
        await gotoConfirmingPassword(page, keyPage, USERS.admin.password);
        await expect(page.locator('#key-status')).toContainText('(http instead of https)');
    });

    test('matching origin: no message, the key button is offered', async ({ page, baseURL }) => {
        const here = new URL(baseURL).origin;
        await withAllowedOrigins(page, keyPage, () => ['http://127.0.0.1:8000', here]);
        await gotoConfirmingPassword(page, keyPage, USERS.admin.password);
        await expect(page.locator('#key-status')).toHaveText('');
        await expect(page.getByRole('button', { name: 'Add key' })).toBeVisible();
    });

    test('the chooser hides the key option and explains the setting without a link', async ({ page, baseURL }) => {
        const here = new URL(baseURL).origin;
        const configured = here.replace(/^http:/, 'https:');
        await withAllowedOrigins(page, '/profile/two-factor', () => [configured]);
        await page.goto('/profile/two-factor');

        await expect(page.getByRole('link', { name: 'Use a security key or passkey' })).toBeHidden();
        const note = page.locator('[data-webauthn-wrong-origin-note]');
        await expect(note).toHaveText(
            `Security keys and passkeys aren't offered here because the site's address setting doesn't match this page: it's set to ${configured}, but this page is ${here} (http instead of https). Ask an administrator to set APP_URL to ${here}.`,
        );
        await expect(note.getByRole('link')).toHaveCount(0);

        await withAllowedOrigins(page, '/profile/two-factor', () => ['http://localhost:8000']);
        await page.goto('/profile/two-factor');
        await expect(note).toContainText(`(port ${new URL(baseURL).port} instead of 8000)`);
    });
});
