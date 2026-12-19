// Security key forms and the Enter key (T-061). Pressing Enter in a text field submits a
// form even without a submit button (implicit submission). On "Add a security key" that
// used to post an empty credential; now it starts the key step, like the button.
// navigator.credentials is stubbed, so no real authenticator is needed.
import { test, expect, signIn, signInWithTwoFactor, gotoConfirmingPassword, fixtures } from './fixtures.js';

// Records each create()/get() call; `outcome` decides the result: 'cancel' rejects like a
// dismissed browser prompt, 'credential' returns a well-formed (but unverifiable) key.
async function stubCredentials(page, outcome) {
    await page.addInitScript((mode) => {
        window.__webauthnCalls = [];
        const bytes = (text) => new TextEncoder().encode(text).buffer;
        const fake = async (kind) => {
            window.__webauthnCalls.push(kind);
            await new Promise((resolve) => setTimeout(resolve, 300)); // long enough to see "Waiting…"
            if (mode === 'cancel') throw new DOMException('The operation was cancelled.', 'NotAllowedError');
            return {
                id: 'ZmFrZQ', rawId: bytes('fake'), type: 'public-key', authenticatorAttachment: 'cross-platform',
                response: { clientDataJSON: bytes('{}'), attestationObject: bytes('x'), getTransports: () => ['usb'] },
                getClientExtensionResults: () => ({}),
            };
        };
        navigator.credentials.create = () => fake('create');
        navigator.credentials.get = () => fake('get');
    }, outcome);
}

const storePosts = (page) => {
    const posts = [];
    page.on('request', (r) => {
        if (r.method() === 'POST' && new URL(r.url()).pathname === '/profile/two-factor/keys') posts.push(r);
    });
    return posts;
};

test('Enter in "Name for this key" starts the key step and posts nothing', async ({ page }) => {
    await stubCredentials(page, 'cancel');
    await signIn(page);
    const posts = storePosts(page);
    await page.goto('/profile/two-factor/keys/create');

    const button = page.getByRole('button', { name: 'Add key' });
    const status = page.locator('#key-status');
    await page.locator('#name').fill('Blue YubiKey');
    await page.locator('#name').press('Enter');

    await expect(status).toHaveText(/^Waiting for your security key/);
    await expect(button).toBeDisabled();
    // Enter again while the prompt is open doesn't start a second one.
    await page.locator('#name').press('Enter');

    await expect(status).toHaveText(/^The key wasn't added\. The request was cancelled/);
    await expect(button).toBeEnabled();
    // Focus goes back to where the user pressed Enter (T-061 review).
    await expect(page.locator('#name')).toBeFocused();
    expect(await page.evaluate(() => window.__webauthnCalls)).toEqual(['create']);
    expect(posts).toHaveLength(0);
    await expect(page).toHaveURL(/\/profile\/two-factor\/keys\/create$/);
    await expect(page.locator('#name')).toHaveValue('Blue YubiKey');
});

test('clicking "Add key" and cancelling leaves focus on the button', async ({ page }) => {
    await stubCredentials(page, 'cancel');
    await signIn(page);
    await page.goto('/profile/two-factor/keys/create');

    const button = page.getByRole('button', { name: 'Add key' });
    await button.click();
    await expect(page.locator('#key-status')).toHaveText(/^Waiting for your security key/);
    await expect(page.locator('#key-status')).toHaveText(/^The key wasn't added\. The request was cancelled/);
    await expect(button).toBeFocused();
});

test('after the key step the form posts once (Enter or click)', async ({ page }) => {
    await stubCredentials(page, 'credential');
    await signIn(page);
    const posts = storePosts(page);

    for (const start of ['enter', 'click']) {
        await page.goto('/profile/two-factor/keys/create');
        const before = posts.length;
        await page.locator('#name').fill('Work laptop');
        if (start === 'enter') await page.locator('#name').press('Enter');
        else await page.getByRole('button', { name: 'Add key' }).click();
        // The stub's credential can't be verified, so the server says so; what matters is one post.
        await expect(page.locator('#key-status')).toHaveText('Something went wrong saving the key. Try again.');
        expect(posts.length - before, start).toBe(1);
        expect(new URLSearchParams(posts.at(-1).postData()).get('credential')).toContain('"rawId"');
    }
});

test('turn off two-factor: Enter in the code field still submits the code', async ({ page }) => {
    // The fixture user has an authenticator app and a security key, so the page has both forms.
    await stubCredentials(page, 'cancel');
    await signInWithTwoFactor(page);
    await gotoConfirmingPassword(page, '/profile/two-factor/disable', fixtures().twoFactor.password);
    await expect(page.getByRole('button', { name: 'Use a security key instead' })).toBeVisible();

    const destroy = page.waitForRequest((r) => r.method() === 'POST' && new URL(r.url()).pathname === '/profile/two-factor');
    await page.locator('#code').fill('000000');
    await page.locator('#code').press('Enter');
    expect(new URLSearchParams((await destroy).postData()).get('code')).toBe('000000');
    await expect(page.locator('#code-error')).toBeVisible();
    expect(await page.evaluate(() => window.__webauthnCalls)).toEqual([]);
});
