// Idle sign-out (T-112): warning at lifetime − 2 min with focus on "Stay signed in",
// which pings the server and returns focus; at the lifetime, sign-out and the login notice;
// activity in another tab counts. The browser clock is faked (page.clock), so the test
// runs with the real 20-minute lifetime the server sends in data-lifetime.
import { test, expect, signIn, useTheme, expectNoAxeViolations } from './fixtures.js';

const warning = (page) => page.getByRole('alertdialog', { name: 'Are you still there?' });
const stay = (page) => warning(page).getByRole('button', { name: 'Stay signed in' });

test.beforeEach(async ({ page }) => {
    await page.clock.install();
    await signIn(page);
    await page.goto('/');
    await expect(page.locator('dialog[data-idle-timeout]')).toHaveAttribute('data-lifetime', '1200');
});

test('the warning opens at 18 minutes, Stay signed in keeps the session and returns focus', async ({ page }) => {
    const link = page.getByRole('link', { name: 'Volunteers' }).first();
    await link.focus();

    await page.clock.fastForward('17:50');
    await expect(warning(page)).toBeHidden();

    await page.clock.fastForward('00:15');
    await expect(warning(page)).toBeVisible();
    // The sign-out clock time, not "in 2 minutes" (stays right if the warning is found late).
    const at = await page.evaluate(() => new Date(Number(localStorage.getItem('vsc.lastActivity')) + 1200000)
        .toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }));
    await expect(warning(page)).toHaveAccessibleDescription(
        `For your security, you'll be signed out at ${at} because there's been no activity. Anything you haven't saved will be lost.`,
    );
    await expect(stay(page)).toBeFocused();
    await expectNoAxeViolations(page, 'idle warning (light)');

    const ping = page.waitForResponse((response) => response.url().endsWith('/session/keep-alive') && response.request().method() === 'POST');
    await page.keyboard.press('Enter');
    expect((await ping).status()).toBe(204);
    await expect(warning(page)).toBeHidden();
    await expect(link).toBeFocused();

    // The time started again: no warning 17 minutes later, and still signed in.
    await page.clock.fastForward('17:00');
    await expect(warning(page)).toBeHidden();
    await expect(page).toHaveURL(/\/$/);
});

test('Esc also counts as staying signed in', async ({ page }) => {
    await page.clock.fastForward('18:05');
    await expect(stay(page)).toBeFocused();

    const ping = page.waitForRequest((request) => request.url().endsWith('/session/keep-alive'));
    await page.keyboard.press('Escape');
    await ping;
    await expect(warning(page)).toBeHidden();
});

test('the warning works in dark mode', async ({ page }) => {
    await useTheme(page, 'dark');
    await page.clock.fastForward('18:05');
    await expect(warning(page)).toBeVisible();
    await expectNoAxeViolations(page, 'idle warning (dark)');
});

test('mouse movement or typing behind the warning does not dismiss it', async ({ page }) => {
    await page.clock.fastForward('18:05');
    await expect(warning(page)).toBeVisible();
    await page.mouse.move(10, 10);
    await page.mouse.wheel(0, 100);
    await page.clock.fastForward('00:05');
    await expect(warning(page)).toBeVisible();
});

test('at 20 minutes it signs out and the login page says why', async ({ page }) => {
    await page.clock.fastForward('18:05');
    await expect(warning(page)).toBeVisible();

    await page.clock.fastForward('02:00');
    await expect(page).toHaveURL(/\/login\?signed_out=idle$/);
    const notice = page.getByRole('status').filter({ hasText: 'You were signed out after 20 minutes of no activity.' });
    await expect(notice).toBeVisible();
    await expect(page.locator('#email')).toHaveAccessibleDescription('You were signed out after 20 minutes of no activity.');

    // Really signed out on the server, not just a redirect.
    await page.goto('/');
    await expect(page).toHaveURL(/\/login$/);
});

test('activity in another tab keeps this one open', async ({ page, context }) => {
    const other = await context.newPage();
    await other.goto('/volunteers');

    await page.clock.fastForward('10:00');
    await other.locator('body').press('Shift'); // activity in the other tab

    // 19 minutes after this tab loaded, but only 9 after the other tab's activity.
    await page.clock.fastForward('09:00');
    await expect(warning(page)).toBeHidden();

    // 18½ minutes after the other tab's activity: both warn.
    await page.clock.fastForward('09:30');
    await expect(warning(page)).toBeVisible();
    await expect(warning(other)).toBeVisible();

    // Stay signed in in the other tab closes the warning here too.
    await stay(other).click();
    await page.clock.fastForward('00:02');
    await expect(warning(page)).toBeHidden();
    await other.close();
});

test('logging out in one tab sends the other tabs to the login page', async ({ page, context }) => {
    const other = await context.newPage();
    await other.goto('/volunteers');
    await expect(other.getByRole('heading', { level: 1, name: 'Volunteers' })).toBeVisible();

    await page.locator('#user-menu-button').click();
    await page.getByRole('button', { name: 'Log out' }).click();
    await expect(page).toHaveURL(/\/login$/);

    // The other tab follows at once, without the idle notice, and the server session is gone.
    await expect(other).toHaveURL(/\/login$/);
    await expect(other.locator('#signed-out-notice')).toHaveCount(0);
    await other.goto('/volunteers');
    await expect(other).toHaveURL(/\/login$/);
    await other.close();
});

test('an idle sign-out tells the other tabs why, and they follow with the idle notice', async ({ page, context }) => {
    // Activity is shared, so every tab runs out at the same moment; the message's reason is
    // what a tab that was asleep (or slower) uses to show the right notice.
    await page.clock.fastForward('20:01');
    await expect(page).toHaveURL(/\/login\?signed_out=idle$/);
    const message = await page.evaluate(() => JSON.parse(localStorage.getItem('vsc.signedOut')));
    expect(message.reason).toBe('idle');

    // A tab still open on a signed-in page follows such a message to the idle notice.
    await signIn(page);
    const other = await context.newPage();
    await other.goto('/volunteers');
    // As signOut() does: end the session on the server first, then post the message.
    await page.evaluate(async () => {
        const token = document.querySelector('meta[name="csrf-token"]').content;
        await fetch('/logout', { method: 'POST', headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' } });
        localStorage.setItem('vsc.signedOut', JSON.stringify({ at: Date.now(), reason: 'idle' }));
    });
    await expect(other).toHaveURL(/\/login\?signed_out=idle$/);
    await other.close();
});

test('in forced colours the warning and the other dialogs keep a visible edge', async ({ page }) => {
    await page.emulateMedia({ forcedColors: 'active' });
    await page.clock.fastForward('18:05');
    await expect(warning(page)).toBeVisible();
    const edge = (locator) => locator.evaluate((el) => getComputedStyle(el).borderTopWidth);
    expect(await edge(page.locator('#idle-timeout'))).toBe('1px');
    await page.keyboard.press('Escape');

    await page.getByRole('button', { name: 'About' }).click();
    await expect(page.locator('#modal-about')).toBeVisible();
    expect(await edge(page.locator('#modal-about'))).toBe('1px');
});

test('Sign out now signs out every tab and shows the plain login page', async ({ page, context }) => {
    const other = await context.newPage();
    await other.goto('/volunteers');

    await page.clock.fastForward('18:05');
    await expect(stay(page)).toBeFocused(); // focus still starts on Stay signed in
    const signOutNow = warning(page).getByRole('button', { name: 'Sign out now' });
    await expect(signOutNow).toBeVisible();

    const logout = page.waitForRequest((request) => new URL(request.url()).pathname === '/logout' && request.method() === 'POST');
    await signOutNow.click();
    expect((await logout).headers()['x-csrf-token']).toBeTruthy();

    await expect(page).toHaveURL(/\/login$/);
    await expect(page.locator('#signed-out-notice')).toHaveCount(0);
    await expect(other).toHaveURL(/\/login$/);
    await other.goto('/volunteers');
    await expect(other).toHaveURL(/\/login$/);
    await other.close();
});
