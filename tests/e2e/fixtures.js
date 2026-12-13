// Shared Playwright fixtures: sign-in helpers, and a check that fails any test whose
// page logged a CSP violation or an uncaught error (T-033 acceptance test 11).
import { test as base, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { createHmac } from 'node:crypto';
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

// Written by tests/e2e/server.mjs from tests/e2e/fixtures.php (tokens, extra users).
const fixturesDir = join(tmpdir(), `vs-connect-e2e-${process.env.E2E_PORT || '8790'}`);
export const fixtures = () => JSON.parse(readFileSync(join(fixturesDir, 'fixtures.json'), 'utf8'));

// RFC 6238 TOTP (SHA-1, 6 digits, 30 s), as the authenticator app would show it.
export function totp(base32Secret, now = Date.now()) {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    let bits = '';
    for (const char of base32Secret.replace(/=+$/, '').toUpperCase()) bits += alphabet.indexOf(char).toString(2).padStart(5, '0');
    const key = Buffer.from(bits.match(/.{8}/g).map((byte) => parseInt(byte, 2)));
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(now / 30000)));
    const hmac = createHmac('sha1', key).update(counter).digest();
    const offset = hmac[hmac.length - 1] & 0xf;
    return String((hmac.readUInt32BE(offset) & 0x7fffffff) % 1_000_000).padStart(6, '0');
}

// A different recovery code for each sign-in: a TOTP code can't be reused within its
// 30 s step (replay protection), and the specs sign this user in more than once.
function nextRecoveryCode() {
    const usedFile = join(fixturesDir, 'used-recovery-codes');
    const used = existsSync(usedFile) ? Number(readFileSync(usedFile, 'utf8')) : 0;
    writeFileSync(usedFile, String(used + 1));
    return fixtures().twoFactor.recoveryCodes[used];
}

export const USERS = {
    admin: { email: 'admin@example.com', password: 'demo-admin-password' }, // DemoDataSeeder
    staff: { email: 'staff@example.com', password: 'demo-staff-password' },
};

export const test = base.extend({
    page: async ({ page }, use) => {
        const problems = [];
        page.on('console', (message) => {
            if (/Content Security Policy|Refused to/i.test(message.text())) problems.push(message.text());
        });
        page.on('pageerror', (error) => problems.push(error.message));
        await use(page);
        expect(problems, 'CSP violations or page errors').toEqual([]);
    },
});

export async function signIn(page, who = 'admin') {
    const { email, password } = USERS[who];
    await page.goto('/login');
    // Ids, not label text: the auth views' wording may still change during the migration.
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(password);
    await page.locator('main button[type=submit]').first().click();
    await expect(page).not.toHaveURL(/\/login/);
}

// The user with two-factor sign-in (fixtures.php): password, then a recovery code.
export async function signInWithTwoFactor(page) {
    const { email, password } = fixtures().twoFactor;
    await page.goto('/login');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(password);
    await page.locator('main button[type=submit]').first().click();
    await expect(page).toHaveURL(/two-factor-challenge/);
    await page.goto('/two-factor-challenge?method=recovery');
    await page.locator('#recovery_code').fill(nextRecoveryCode());
    await page.locator('main form[action$="/two-factor-challenge"] button[type=submit]').click();
    await expect(page).not.toHaveURL(/two-factor-challenge|login/);
}

// Pages behind password.confirm redirect to /password/confirm first.
export async function gotoConfirmingPassword(page, path, password) {
    await page.goto(path);
    if (new URL(page.url()).pathname === '/password/confirm') {
        await page.locator('#password').fill(password);
        await page.locator('main button[type=submit]').first().click();
        await page.waitForURL((url) => url.pathname !== '/password/confirm');
    }
}

// The stored theme choice is read by the pre-paint script on the next load.
// The public layout is light-only (a light island), so pass check=false there.
export async function useTheme(page, theme, check = true) {
    await page.evaluate((value) => localStorage.setItem('theme', value), theme);
    await page.reload();
    if (check) await expect(page.locator('html')).toHaveAttribute('data-theme', theme);
}

export async function axeViolations(page) {
    const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    return results.violations.map((v) => `${v.id} [${v.impact}] (${v.nodes.length}): ${v.nodes.slice(0, 3).map((n) => n.target.join(' ')).join(' | ')}`);
}

export async function expectNoAxeViolations(page, label, { soft = false } = {}) {
    const summary = await axeViolations(page);
    (soft ? expect.soft : expect)(summary, `axe violations on ${label}`).toEqual([]);
}

export { expect };
