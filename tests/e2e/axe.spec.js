// axe (WCAG 2.2 AA tags) on every page, light and dark (T-046). Each page is its own test,
// so a failure names the page. Pages behind password.confirm confirm first; the 2FA pages
// use the fixture user from tests/e2e/fixtures.php.
import {
    test, expect, fixtures, signIn, signInWithTwoFactor, gotoConfirmingPassword, useTheme, expectNoAxeViolations, axeViolations, totp,
} from './fixtures.js';

const ADMIN_PASSWORD = 'password';

// Paths may use fixture values, resolved inside the test (the server writes fixtures.json
// only once it starts, after the tests are listed).
const resolve = (path) => (typeof path === 'function' ? path(fixtures()) : path);

const adminPages = [
        ['dashboard', '/'],
        ['dashboard with a congregation open', '/?open=c1'],
        ['dashboard with a department open', '/?open=d1'],
        ['dashboard assigned to me', '/?assigned=me'],
        ['volunteers', '/volunteers'],
        ['volunteers page 2', '/volunteers?page=2'],
        ['add volunteer', '/volunteers/create'],
        ['edit volunteer', '/volunteers/1/edit'],
        ['departments', '/departments'],
        ['add department', '/departments/create'],
        ['edit department with share section', (f) => `/departments/${f.share.lockedDepartmentId}/edit`],
        ['department page with history', '/departments/1'],
        ['department page without history', '/departments/6'],
        ['congregations', '/congregations'],
        ['add congregation', '/congregations/create'],
        ['edit congregation', '/congregations/1/edit'],
        ['congregation page with history', '/congregations/1'],
        ['congregation page without history', '/congregations/8'],
        ['users', '/users'],
        ['add user', '/users/create'],
        ['edit user with two-factor', (f) => `/users/${f.twoFactor.id}/edit`],
        ['settings', '/settings'],
        ['activity', '/activity'],
        ['templates', '/templates'],
        ['profile', '/profile'],
        ['two-factor chooser', '/profile/two-factor'],
        ['confirm password', '/password/confirm'],
];

// Behind password.confirm.
const confirmedAdminPages = [
    ['two-factor app setup', '/profile/two-factor/setup'],
    ['add security key', '/profile/two-factor/keys/create'],
    ['reset a user\'s two-factor', (f) => `/users/${f.twoFactor.id}/two-factor/reset`],
];

const twoFactorUserPages = [
    ['profile with app and key', '/profile', false],
    ['rename security key', (f) => `/profile/two-factor/keys/${f.twoFactor.keyId}/edit`, true],
    ['turn off two-factor', '/profile/two-factor/disable', true],
    ['new recovery codes', '/profile/two-factor/recovery-codes/new', true],
    // This user has no congregations assigned: the filter's empty state (T-089).
    ['dashboard assigned to me, none assigned', '/?assigned=me', false],
];

for (const theme of ['light', 'dark']) {
    test.describe(`${theme}`, () => {
        test.describe('signed in as admin', () => {
            test.beforeEach(async ({ page }) => {
                await signIn(page);
                await useTheme(page, theme);
            });

            for (const [name, path] of adminPages) {
                test(`${name}`, async ({ page }) => {
                    const target = resolve(path);
                    await page.goto(target);
                    // Make sure we're on the page itself, not a redirect (login, confirm…).
                    expect(new URL(page.url()).pathname).toBe(target.split('?')[0]);
                    await expectNoAxeViolations(page, `${name} (${theme})`);
                });
            }

            for (const [name, path] of confirmedAdminPages) {
                test(`${name}`, async ({ page }) => {
                    const target = resolve(path);
                    await gotoConfirmingPassword(page, target, ADMIN_PASSWORD);
                    expect(new URL(page.url()).pathname).toBe(target);
                    await expectNoAxeViolations(page, `${name} (${theme})`);
                });
            }

            test('open menus and dialogs', async ({ page }) => {
                await page.goto('/volunteers/create');
                await page.locator('#theme-menu-button').click();
                await expectNoAxeViolations(page, `theme menu (${theme})`, { soft: true });
                await page.keyboard.press('Escape');
                await page.locator('#user-menu-button').click();
                await expectNoAxeViolations(page, `user menu (${theme})`, { soft: true });
                await page.keyboard.press('Escape');

                await page.getByRole('button', { name: 'Add a congregation' }).click();
                await expectNoAxeViolations(page, `quick-add dialog (${theme})`, { soft: true });
                await page.keyboard.press('Escape');

                await page.locator('[data-dialog-open="modal-about"]').click();
                await expectNoAxeViolations(page, `About dialog (${theme})`, { soft: true });
            });

            test('forms with errors (volunteer, department, user)', async ({ page }) => {
                for (const [name, path] of [['volunteer', '/volunteers/create'], ['department', '/departments/create'], ['user', '/users/create']]) {
                    await page.goto(path);
                    await page.evaluate(() => document.querySelectorAll('main [required]').forEach((el) => el.removeAttribute('required')));
                    await page.locator('main form button[type=submit]').first().click();
                    await page.waitForLoadState('load');
                    await expectNoAxeViolations(page, `${name} form errors (${theme})`, { soft: true });
                }
            });

            test('mobile nav open (375px)', async ({ page }) => {
                await page.setViewportSize({ width: 375, height: 800 });
                await page.goto('/');
                await page.locator('[aria-controls="main-nav"]').click();
                await expectNoAxeViolations(page, `mobile nav (${theme})`);
            });
        });

        test.describe('signed out', () => {
            test.beforeEach(async ({ page }) => {
                await page.goto('/login');
                await useTheme(page, theme);
            });

            test('login', async ({ page }) => {
                await expectNoAxeViolations(page, `login (${theme})`);
            });

            test('login with an error', async ({ page }) => {
                await page.locator('#email').fill('nobody@example.com');
                await page.locator('#password').fill('wrong password');
                await page.locator('main button[type=submit]').first().click();
                await page.waitForLoadState('load');
                await expectNoAxeViolations(page, `login error (${theme})`);
            });

            test('forgot password', async ({ page }) => {
                await page.goto('/password/reset');
                await expectNoAxeViolations(page, `forgot password (${theme})`);
            });

            test('reset password', async ({ page }) => {
                await page.goto(`/password/reset/${fixtures().resetToken}?email=admin%40example.com`);
                await expectNoAxeViolations(page, `reset password (${theme})`);
            });

            test('two-factor challenge: app, recovery code and security key', async ({ page }) => {
                const { email, password } = fixtures().twoFactor;
                await page.locator('#email').fill(email);
                await page.locator('#password').fill(password);
                await page.locator('main button[type=submit]').first().click();
                await expect(page).toHaveURL(/two-factor-challenge/);
                await expectNoAxeViolations(page, `challenge, app code (${theme})`, { soft: true });

                await page.locator('#code').fill('000000');
                await page.locator('main form[action$="/two-factor-challenge"] button[type=submit]').click();
                await page.waitForLoadState('load');
                await expectNoAxeViolations(page, `challenge, wrong code (${theme})`, { soft: true });

                await page.goto('/two-factor-challenge?method=recovery');
                await expectNoAxeViolations(page, `challenge, recovery code (${theme})`, { soft: true });
                await page.goto('/two-factor-challenge?method=key');
                await expectNoAxeViolations(page, `challenge, security key (${theme})`, { soft: true });
            });
        });

        test.describe('signed in with two-factor', () => {
            test('profile, key and recovery pages', async ({ page }) => {
                await signInWithTwoFactor(page);
                await useTheme(page, theme);
                for (const [name, pathOrFn, confirm] of twoFactorUserPages) {
                    const path = resolve(pathOrFn);
                    if (confirm) await gotoConfirmingPassword(page, path, fixtures().twoFactor.password);
                    else await page.goto(path);
                    expect.soft(new URL(page.url()).pathname, name).toBe(path.split('?')[0]);
                    await expectNoAxeViolations(page, `${name} (${theme})`, { soft: true });
                }
            });

            test('app setup to recovery codes', async ({ page }) => {
                const user = fixtures().setupUsers[theme];
                await page.goto('/login');
                await page.locator('#email').fill(user.email);
                await page.locator('#password').fill(user.password);
                await page.locator('main button[type=submit]').first().click();
                await useTheme(page, theme);

                await gotoConfirmingPassword(page, '/profile/two-factor/setup', user.password);
                const secret = await page.locator('[data-copy-status]').getAttribute('data-copy-text');
                await page.locator('#code').fill(totp(secret));
                await page.locator('main form[action$="/profile/two-factor/confirm"] button[type=submit]').click();
                await expect(page).toHaveURL(/recovery-codes/);
                await expectNoAxeViolations(page, `recovery codes (${theme})`);
            });
        });

        test.describe('public share pages', () => {
            test.beforeEach(async ({ page }) => {
                await page.goto('/login');
                await page.evaluate((value) => localStorage.setItem('theme', value), theme); // public layout stays light
            });

            test('passphrase page, wrong passphrase, unlocked list', async ({ page }) => {
                const { locked, passphrase } = fixtures().share;
                await page.goto(`/o/${locked}`);
                await expectNoAxeViolations(page, `share unlock (${theme})`, { soft: true });

                await page.locator('#passphrase').fill('not it');
                await page.locator('main button[type=submit]').click();
                await page.waitForLoadState('load');
                await expectNoAxeViolations(page, `share unlock error (${theme})`, { soft: true });

                await page.locator('#passphrase').fill(passphrase);
                await page.locator('main button[type=submit]').click();
                await page.waitForLoadState('load');
                await expect(page.locator('#passphrase')).toHaveCount(0);
                await expectNoAxeViolations(page, `share list, unlocked (${theme})`, { soft: true });
            });

            test('open share list', async ({ page }) => {
                await page.goto(`/o/${fixtures().share.open}`);
                await expectNoAxeViolations(page, `share table, open (${theme})`);
                // The List view of the same page (T-095).
                await page.getByRole('button', { name: 'Show as a list' }).click();
                await expect(page.locator('.email-text')).toBeVisible();
                await expectNoAxeViolations(page, `share list, open (${theme})`);
            });

            test('expired share link', async ({ page }) => {
                const response = await page.goto(`/o/${fixtures().share.expired}`);
                expect(response.status()).toBe(410);
                await expectNoAxeViolations(page, `share expired (${theme})`);
            });
        });
    });
}

// Guard against a silent no-op: axe must report a planted problem.
test('the axe helper reports a planted violation', async ({ page }) => {
    await page.goto('/login');
    await page.evaluate(() => {
        const input = document.createElement('input');
        input.type = 'text';
        document.querySelector('main').append(input);
    });
    expect((await axeViolations(page)).join(' ')).toMatch(/label/);
});
