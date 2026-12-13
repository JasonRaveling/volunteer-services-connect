// Browser tests for the framework-free UI modules and axe checks (T-046, Q-015).
// Run: `npm run build && npm run test:e2e`. The server is a throwaway copy of the app on a
// temp SQLite database (tests/e2e/server.mjs), never your .env database.
// Browser: PLAYWRIGHT_CHROMIUM_PATH, else /usr/bin/chromium if present, else Playwright's
// own (install it once with `npx playwright install chromium`).
import { defineConfig, devices } from '@playwright/test';
import { existsSync } from 'node:fs';

const port = process.env.E2E_PORT || '8790';
const systemChromium = ['/usr/bin/chromium', '/usr/bin/chromium-browser'].find((path) => existsSync(path));
const executablePath = process.env.PLAYWRIGHT_CHROMIUM_PATH || systemChromium;

export default defineConfig({
    testDir: 'tests/e2e',
    fullyParallel: false, // one shared demo database
    workers: 1,
    forbidOnly: !!process.env.CI,
    retries: 0,
    reporter: process.env.CI ? 'line' : 'list',
    use: {
        ...devices['Desktop Chrome'],
        baseURL: `http://localhost:${port}`,
        launchOptions: executablePath ? { executablePath } : {},
        trace: 'retain-on-failure',
    },
    webServer: {
        command: 'node tests/e2e/server.mjs',
        url: `http://localhost:${port}/login`,
        env: { E2E_PORT: port },
        reuseExistingServer: false,
        timeout: 120_000,
        stdout: 'ignore',
        stderr: 'pipe',
    },
});
