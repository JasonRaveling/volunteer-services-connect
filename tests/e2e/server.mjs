// Throwaway app server for the Playwright suite (T-046). Never touches the developer's
// .env database or sessions:
//   - a fresh SQLite file in a new temp dir, migrated and filled by DemoDataSeeder;
//   - every setting that could reach real data or services is set here, and real
//     environment variables win over .env (phpdotenv doesn't overwrite them);
//   - a guard asks Laravel which database it would use and aborts unless it's ours;
//   - `php -S` (not `artisan serve`, which drops most exported variables).
// The temp dir is removed on a clean stop and wiped on the next start.
import { spawn, execFileSync } from 'node:child_process';
import { mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { randomBytes } from 'node:crypto';

const root = resolve(import.meta.dirname, '../..');
const port = process.env.E2E_PORT || '8790';
// One fixed dir per port, wiped on every start: Playwright may stop the server without
// running our exit handler, so at most one stale copy can ever be left behind.
const dir = join(tmpdir(), `vs-connect-e2e-${port}`);
rmSync(dir, { recursive: true, force: true });
mkdirSync(dir, { recursive: true, mode: 0o700 });
const database = join(dir, 'e2e.sqlite');
writeFileSync(database, '');

const env = {
    ...process.env,
    APP_ENV: 'local', // DemoDataSeeder runs only in local/testing
    APP_KEY: `base64:${randomBytes(32).toString('base64')}`,
    APP_DEBUG: 'true',
    APP_URL: `http://localhost:${port}`,
    DB_CONNECTION: 'sqlite',
    DB_URL: '',
    DB_DATABASE: database,
    SESSION_DRIVER: 'database', // the sessions table in the temp DB, not storage/
    SESSION_LIFETIME: '20', // the app defaults (T-112), whatever a local .env says; idle-logout.spec.js relies on it
    SHARE_UNLOCK_LIFETIME: '20',
    CACHE_STORE: 'array',
    QUEUE_CONNECTION: 'sync',
    MAIL_MAILER: 'array',
    BROADCAST_CONNECTION: 'log',
    LOG_CHANNEL: 'stderr',
    LOG_LEVEL: 'warning',
    TWO_FACTOR_REQUIRED: 'off', // the specs sign in as the demo admin, who has no 2FA (the app default is admins)
};

const artisan = (...args) => execFileSync('php', ['artisan', ...args], { cwd: root, env, stdio: ['ignore', 'pipe', 'inherit'] }).toString();

const cleanup = () => rmSync(dir, { recursive: true, force: true });

try {
    const used = artisan('tinker', '--execute', "echo config('database.default').'|'.config('database.connections.sqlite.database');").trim();
    if (used !== `sqlite|${database}`) {
        throw new Error(`Refusing to start: Laravel would use "${used}", not the throwaway database.`);
    }

    artisan('migrate:fresh', '--force', '--seed', '--seeder=DemoDataSeeder');
    // Extra users, tokens and share links for the specs (tests/e2e/fixtures.php).
    const fixturesPhp = join(root, 'tests/e2e/fixtures.php').replaceAll("'", "\\'");
    const json = artisan('tinker', '--execute', `echo '@@'.json_encode(require '${fixturesPhp}').'@@';`);
    const fixtures = json.match(/@@(.*)@@/s)?.[1];
    if (!fixtures) throw new Error(`Fixtures failed: ${json}`);
    writeFileSync(join(dir, 'fixtures.json'), fixtures);
} catch (error) {
    cleanup();
    console.error(error.message);
    process.exit(1);
}

const server = spawn('php', ['-S', `localhost:${port}`, join(root, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], {
    cwd: join(root, 'public'),
    env,
    stdio: ['ignore', 'inherit', 'inherit'],
});

const stop = () => {
    server.kill();
    cleanup();
    process.exit(0);
};
process.on('SIGINT', stop);
process.on('SIGTERM', stop);
server.on('exit', (code) => {
    cleanup();
    process.exit(code ?? 0);
});
