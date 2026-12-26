# VS Connect

A small internal web app for managing convention volunteers and generating the two kinds of
email the Information & Volunteer Services desk sends:

- **Bodies of Elders** — a per-congregation approval-request email listing the brothers and
  sisters requested as volunteers.
- **Overseers** — a per-department status email summarising that department's volunteers.

It is a ground-up rewrite of the original spreadsheet-driven PHP tool (formerly called
"IVS Email Generator"), built on Laravel with a single-file SQLite database and a Tailwind CSS
interface. See [PLAN.md](PLAN.md) for the original design and phased roadmap.

## Features

- **Sign-in and password reset**; public registration is disabled. The reset form never
  reveals whether an email address has an account.
- **User management** (admins) with an admin flag, plus a self-service profile. Changing your
  email or password needs your current password, and a password change signs out your other
  sessions.
- **Per-user email templates** in a WYSIWYG editor (Quill) with insert-variable buttons. The
  HTML is cleaned on save so only formatting survives.
- **Volunteers**, **congregations**, and **departments** (each with overseers) — full CRUD,
  with search and filters, soft duplicate detection, and concurrent-edit locking.
- **Email generation** on the dashboard: copy-ready To / Subject / body per congregation and
  per department, each shown as a formatted preview.
- **Congregation assignment**: each congregation can be assigned to a staff member, shown on
  the congregations list and next to the congregation's name on the dashboard. An
  **Assigned to me** filter narrows the dashboard to your own congregations.
- **Last contacted**: record the date a congregation or department was contacted, right on
  the dashboard (saved without a page reload). The latest date and who made the contact are
  shown beside it and on the congregations and departments lists, and each congregation and
  department page lists the full contact history.
- **Settings** (admins): timezone, date format, response-due date and its format.
- **Change log** (`/activity`): who changed what, and when. Entries about user accounts are
  shown to admins only.
- **Shareable overseer link** (`/o/{token}`): a public, read-only, no-login page for one
  department's volunteer list — rotatable token, optional passphrase, optional expiry date,
  `noindex`.
- **Accessibility**: the project targets WCAG 2.2 AA in light and dark themes.

## Roles and permissions

- **Every signed-in user** can manage volunteers, congregations and departments, create and
  manage share links, edit their own templates and profile, and view the change log.
- **Admins** can also manage users and Settings, see change-log entries about users, and
  force-release another user's edit lock. The last admin can't lose admin rights or be
  deleted.

## Stack

- PHP 8.4.1+ · Laravel 13 · SQLite
- Tailwind CSS 4 (no JS framework; `laravel/ui` for the auth controllers only) · Quill (template editor) · Vite
- Playwright + axe-core for end-to-end and accessibility tests (`npm run build && npm run test:e2e`)
- `spatie/laravel-activitylog` (change log) · `phpoffice/phpspreadsheet` (one-time import)

## Local development

Requires PHP 8.4.1+ with the `pdo_sqlite`, `mbstring`, `xml`, `dom`, `curl`, `zip`, `gd`,
`bcmath` and `intl` extensions, Composer 2, and Node.js 20.19+ or 22.12+ (to build the
front-end assets).

```sh
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed     # schema + settings + first admin (password shown once)
npm install && npm run build
php artisan serve              # open http://localhost:8000 (not 127.0.0.1: see below)
```

The seeder creates the first admin (`ADMIN_EMAIL`, default `admin@example.com`) and prints a
random password **once** — save it. To choose your own, set `ADMIN_EMAIL`, `ADMIN_NAME` and/or
`ADMIN_PASSWORD` in `.env` before seeding. Running the seeder again never overwrites an
existing admin or settings an admin has changed.

Shortcuts: `composer setup` runs install, `.env`, key, migrate and the asset build in one go
(it doesn't seed: run `php artisan db:seed` afterwards). `composer dev` starts the web server,
queue worker, log viewer and Vite dev server together.

### Demo data

To try the app with realistic sample data (about 60 volunteers, 8 congregations, 6 departments
with overseers, share links, and names with apostrophes, accents and non-Latin scripts):

```sh
php artisan migrate:fresh --seed --seeder=DemoDataSeeder
```

This **wipes the local database** first. It only runs when `APP_ENV` is `local` or `testing`,
and prints the sign-in details and two share-link URLs at the end:

- Admin: `admin@example.com` / `password`
- Staff (not an admin): `staff@example.com` / `password`
- Passphrase for the protected share link: `open sesame`

Open the app at `http://localhost:8000`, the `APP_URL` in `.env.example`, rather than the
`http://127.0.0.1:8000` that `php artisan serve` prints. The printed share URLs then match,
and security keys work: browsers refuse them on an IP address, and the app only accepts them
from its `APP_URL`.

## First steps after signing in

1. Sign in with the admin account and change the password under **Profile**.
2. Under **Settings**, set the timezone, date format, response-due date and its format.
3. Add congregations, departments (with their overseers) and volunteers, or import them from
   the old spreadsheet (below).
4. Under **Email templates**, adjust your two emails if needed.
5. Open **Emails** (the dashboard), pick a congregation or department, and copy the To,
   Subject and body into your email client.

## Email template variables

The insert-variable buttons in the template editor add these tokens. They're replaced when the
emails are generated; any other `{{ … }}` text is left as it is.

| Token | Replaced with | Used in |
|---|---|---|
| `{{ congregation_name }}` | The congregation's name | Bodies of Elders |
| `{{ department_name }}` | The department's name | Overseers |
| `{{ overseer_names }}` | The department's overseers, comma-separated | Overseers |
| `{{ response_due_date }}` | The response-due date from Settings | Both |
| `{{ volunteer_list }}` | The formatted list of volunteers, grouped by status | Both |

## Share links and privacy

On a department's edit page, any signed-in user can create a share link for its overseers,
rotate it (the old link stops working), set a passphrase, set an expiry date (the link works
until the end of that day), or revoke it.

Anyone who has the link (and the passphrase, if one is set) can see that department's
overseer names and its volunteers' names, statuses and public notes. Internal notes and
other departments are never shown. Share pages ask search engines not to index them and
never send the link in a `Referer` header. Rotate or revoke a link if it reaches the wrong
person.

## Importing from the old spreadsheet

A one-time importer reads the original `volunteers.xlsx` (or `.xls`) and creates the
congregations, departments, overseers, and volunteers:

```sh
php artisan ivs:import path/to/volunteers.xlsx
```

## Configuration

Most settings are editable in the app (admin → **Settings**): timezone, date format, the
response-due date and its format (used in the emails). Defaults live in
[`config/ivs.php`](config/ivs.php). The app is always called "VS Connect" (`ivs.tool_name` in
the same file, not a setting); that name is also used as the app name in emails and as the
mail "From" name (unless `MAIL_FROM_NAME` is set to something else).

Everything else is set in `.env`, described below. `.env.example` holds values for local
development. On a server, change the settings marked **Production** (see also
[DEPLOYMENT.md section 3](DEPLOYMENT.md#3-environment)), then run `php artisan config:cache`. While the configuration is cached,
the app doesn't read `.env`, so run `config:cache` again after every change.

How to read the tables:

- **Default if unset** is what the app uses when the variable is missing from `.env` or
  commented out. That can differ from the value in `.env.example`.
- `true` and `false` can be written as `true`/`false` or `(true)`/`(false)`. `null` or an
  empty value means "not set".
- **Production:** in the description gives the value a live server needs, where it differs
  from local development.

Laravel's other standard options still work (Redis, Memcached, Amazon S3/SES/SQS, Postmark,
Resend, Slack, MySQL/PostgreSQL connection details and so on), but VS Connect doesn't use or
need them, so they aren't listed here. That includes `QUEUE_CONNECTION`,
`BROADCAST_CONNECTION` and `FILESYSTEM_DISK`: VS Connect queues no work (emails are sent
straight away), broadcasts nothing and stores no uploaded files, so leave them unset. See
[Laravel's configuration docs](https://laravel.com/docs/configuration) and the files in
[`config/`](config).

### App

| Variable | Accepted values | Default if unset | What it does |
| --- | --- | --- | --- |
| `APP_ENV` | `local`, `production`; `testing` is for the test suite only | `production` | **Production:** `production`. With `production` every link uses `https://`, HTTPS responses send a `Strict-Transport-Security` header, and `php artisan migrate`/`db:seed` ask for confirmation (add `--force`). Any value except `local` or `testing` (for example `staging`) builds every link from `APP_URL` instead of the address the browser asked for. The demo-data seeder only runs in `local` and `testing`. |
| `APP_DEBUG` | `true`, `false` | `false` | `true` shows detailed error pages with code, file paths and `.env` values. **Production:** `false`. |
| `APP_URL` | Full address with scheme, for example `https://vs-connect.example.org` | `http://localhost` | The app's public address. Outside `local`/`testing` every link (password resets, share links, notice emails, redirects) is built from it, never from the request's `Host` header. Its host is also the security-key domain (see `WEBAUTHN_ID`), and its origin is always allowed for security keys. **Production:** the public `https://` address. Locally, use `http://localhost:8000` and open exactly that address (`127.0.0.1` won't work for security keys). |
| `APP_KEY` | `base64:` followed by 32 random bytes; create it with `php artisan key:generate` | none: pages fail with "No application encryption key" | Encrypts cookies (including the session cookie), authenticator-app secrets, and session data when `SESSION_ENCRYPT=true`. Required. Keep it secret, back it up, and never replace it without `APP_PREVIOUS_KEYS`: without the old key, everyone's authenticator app stops working. |
| `APP_PREVIOUS_KEYS` | Old keys, comma separated | empty | When you rotate `APP_KEY`, put the old key here so data encrypted with it (authenticator secrets, cookies) can still be read. |
| `APP_NAME` | Any text | `Laravel` | Not shown anywhere: the app is always called "VS Connect". It still names the session cookie and the cache prefix, and it is `MAIL_FROM_NAME`'s default. Changing it signs everyone out. Leave it as `"VS Connect"`. |
| `APP_REPOSITORY_URL` | A web address, or empty | `https://github.com/JasonRaveling/volunteer-services-connect` | Source-code and licence links in the About dialog. A fork can point it at its own repository; set it empty (`APP_REPOSITORY_URL=`) to hide both links. |
| `APP_LOCALE` | A language code | `en` | Language for Laravel's built-in messages. VS Connect is written in English only, so leave it `en`. |
| `APP_FALLBACK_LOCALE` | A language code | `en` | Language used when a message is missing in `APP_LOCALE`. Leave it `en`. |
| `APP_MAINTENANCE_DRIVER` | `file`, `cache` | `file` | Where `php artisan down` records maintenance mode. `file` is right for a single server. |
| `APP_MAINTENANCE_STORE` | A cache store name, for example `database` | `database` | Only used when `APP_MAINTENANCE_DRIVER=cache`. |

### Security and sign-in

| Variable | Accepted values | Default if unset | What it does |
| --- | --- | --- | --- |
| `TWO_FACTOR_REQUIRED` | `admins`, `all`, `off` (any case, spaces ignored) | `admins` | Who must set up two-factor sign-in before they can use the app: administrators only, everyone, or nobody (still optional for everyone). Any other value, including a typo, `true` or an empty value, requires it for **everyone**, and a warning naming the value is written to the log (`storage/logs`): if everyone is suddenly asked to set it up, check this value and the log. See DEPLOYMENT.md section 9. |
| `TWO_FACTOR_NOTIFY` | `true`, `false` | `true` | Emails users when their sign-in security changes (two-factor turned on or off, reset by an administrator, recovery code used, security key added or removed). Needs a working mailer. If sending fails, the change still goes through and the error is logged. |
| `WEBAUTHN_ID` | A host name only, no `https://` or port, for example `vs-connect.example.org` | The host of `APP_URL` | The domain security keys and passkeys are tied to (the WebAuthn "relying party ID"). It must be the `APP_URL` host or a parent domain of it. Changing it, or moving to another domain, means every user has to add their keys again. Set it only if the default is wrong. |
| `WEBAUTHN_ORIGINS` | Full origins (`https://host` or `https://host:port`), comma separated | empty | Extra addresses allowed to use security keys, on top of the `APP_URL` origin. Rarely needed. |
| `PASSKEYS_USER_HANDLE_SECRET` | A long random string | The value of `APP_KEY` | Secret used to make the anonymous user ID given to each new security key. Each key keeps the ID it was given, so changing this (or `APP_KEY`) doesn't break existing keys. Leave it unset. |
| `AUTH_PASSWORD_TIMEOUT` | Seconds | `900` (15 minutes) | After someone re-enters their password to change their two-factor sign-in or security keys (or, as an administrator, to reset someone else's two-factor sign-in), they aren't asked for it again for this long. Signing in counts as entering it. |
| `BCRYPT_ROUNDS` | A whole number from `4` to `31` | `12` | How much work hashing a password takes. Higher is slower to sign in and slower to crack. Keep `12` or more. Existing passwords keep working when it changes. |

There is no trusted-proxy setting: the app trusts no proxy, so it ignores `X-Forwarded-*`
headers. With the nginx setup in [DEPLOYMENT.md](DEPLOYMENT.md), nginx passes requests straight
to PHP-FPM and PHP sees the real scheme and client address.

### Sessions and cookies

| Variable | Accepted values | Default if unset | What it does |
| --- | --- | --- | --- |
| `SESSION_SECURE_COOKIE` | `true`, `false` | not set: cookies get the HTTPS-only flag only when they're set over an HTTPS connection | `true` makes browsers send the session, share-page unlock and CSRF cookies only over HTTPS. **Production:** `true`. |
| `SESSION_DRIVER` | `database`, `file`, `cookie` | `database` | Where sign-ins are stored. Keep `database`: when someone changes their password, their other sign-ins are deleted outright. With other drivers those sign-ins are still refused on their next request, but not deleted. |
| `SESSION_LIFETIME` | Minutes | `20` | How long a sign-in lasts without any activity. Signed-in pages warn two minutes before the end (with a Stay signed in button) and then go to the sign-in page, so a page left open on a shared computer doesn't stay readable. Activity in any open tab counts. |
| `SHARE_UNLOCK_LIFETIME` | Minutes | `20` | How long a passphrase-protected share page (`/o/…`) stays unlocked without a visit. Each visit starts the time again. Separate from staff sign-ins. Changing the passphrase or the link locks everyone out at once. |
| `SESSION_EXPIRE_ON_CLOSE` | `true`, `false` | `false` | `true` ends the sign-in when the browser closes. |
| `SESSION_ENCRYPT` | `true`, `false` | `false` | `true` also encrypts the stored session data. The session cookie is always encrypted either way. |
| `SESSION_PATH` | A URL path | `/` | Path the session cookie applies to. Leave it `/`. |
| `SESSION_DOMAIN` | A domain, or `null` | `null` (only the exact host that set it) | Leave it `null`. A value such as `.example.org` shares the sign-in cookie with every subdomain. |
| `SESSION_SAME_SITE` | `lax`, `strict`, `none` | `lax` | When browsers send the session cookie with requests from other sites. Leave it `lax`. `none` also needs `SESSION_SECURE_COOKIE=true`. |
| `SESSION_HTTP_ONLY` | `true`, `false` | `true` | `true` keeps the session cookie out of reach of page scripts. Keep it `true`. |
| `SESSION_COOKIE` | A cookie name | Made from `APP_NAME` (with `"VS Connect"`: `vs-connect-session`) | Name of the session cookie. Changing it signs everyone out. |

### Database

| Variable | Accepted values | Default if unset | What it does |
| --- | --- | --- | --- |
| `DB_CONNECTION` | `sqlite` | `sqlite` | VS Connect is built and tested on SQLite. Laravel's other drivers may work but aren't supported. |
| `DB_DATABASE` | Path to the SQLite file: absolute, or relative to the project folder | `database/database.sqlite` | The database file. It must exist (`touch database/database.sqlite`) and be writable by the web server, outside `public/`. |
| `DB_FOREIGN_KEYS` | `true`, `false` | `true` | Makes SQLite enforce links between records. Keep it `true`. |
| `DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD` | Your database server's details | Depends on the driver | Only for MySQL, MariaDB, PostgreSQL or SQL Server. Ignored with `sqlite`, which is why they're commented out in `.env.example`. |

### Mail

Email delivery (password resets and sign-in security notices) uses the `MAIL_*` variables.
The local default, `MAIL_MAILER=log`, writes every email, including password-reset links, to
`storage/logs/laravel.log` instead of sending it. Production uses SMTP: see
[DEPLOYMENT.md](DEPLOYMENT.md) section 4. Emails are sent straight away (no queue).

| Variable | Accepted values | Default if unset | What it does |
| --- | --- | --- | --- |
| `MAIL_MAILER` | `smtp`, `log`, `sendmail`, `array` | `log` | How email is sent. `log` writes it to the log file, `array` throws it away (tests), `sendmail` uses the server's sendmail. **Production:** `smtp`, so reset links are emailed and never land in log files. |
| `MAIL_HOST` | A host name | `127.0.0.1` | Your SMTP server. |
| `MAIL_PORT` | A port number, usually `587` or `465` | `2525` | Your SMTP server's port. |
| `MAIL_SCHEME` | `smtp`, `smtps`, or `null` | `null` | Leave it `null` and the port decides: `465` uses TLS from the start, any other port starts plain and switches to TLS (STARTTLS) when the server offers it. `smtps` forces TLS from the start; `smtp` forces the plain start. |
| `MAIL_USERNAME` | Text, or `null` | none | SMTP user name. |
| `MAIL_PASSWORD` | Text, or `null` | none | SMTP password. Keep it only in `.env`. |
| `MAIL_FROM_ADDRESS` | An email address | `hello@example.com` | Sender address of every email. **Production:** an address your SMTP provider lets you send from. |
| `MAIL_FROM_NAME` | Any text | The value of `APP_NAME` | Sender name. While it equals `APP_NAME` (as in `.env.example`, `"${APP_NAME}"`), the app uses "VS Connect". Set other text to use that instead. |

### Logging

| Variable | Accepted values | Default if unset | What it does |
| --- | --- | --- | --- |
| `LOG_LEVEL` | `debug`, `info`, `notice`, `warning`, `error`, `critical`, `alert`, `emergency` | `debug` | Least serious message that gets logged. **Production:** `warning`: `debug` logs far more, including personal data. |
| `LOG_CHANNEL` | `stack`, `single`, `daily`, `stderr`, `syslog`, `errorlog`, `null` | `stack` | Where log messages go. `stack` sends them to every channel in `LOG_STACK`. |
| `LOG_STACK` | Channel names, comma separated, for example `single` or `daily` | `single` | Channels used by `stack`. `single` writes to `storage/logs/laravel.log`; `daily` starts a new file each day. |
| `LOG_DAILY_DAYS` | A number of days | `14` | How many daily log files `daily` keeps. |
| `LOG_DEPRECATIONS_CHANNEL` | A channel name, or `null` | `null` | Where PHP and Laravel deprecation warnings go. `null` discards them. |

### Cache

| Variable | Accepted values | Default if unset | What it does |
| --- | --- | --- | --- |
| `CACHE_STORE` | `database`, `file` | `database` | Holds the counters that slow down repeated sign-in and two-factor attempts. Don't use `array` outside tests: it forgets them after every request. |
| `CACHE_PREFIX` | Text | Made from `APP_NAME` (with `"VS Connect"`: `vs-connect-cache-`) | Prefix for cache keys. Only matters if several apps share one cache. |

### First administrator

Read only by `php artisan db:seed` (and `migrate --seed`), which creates the first admin
account. Like every other setting, they are read through the configuration: on a server with
cached configuration, run `php artisan config:cache` after editing them in `.env`, then seed.

| Variable | Accepted values | Default if unset | What it does |
| --- | --- | --- | --- |
| `ADMIN_EMAIL` | An email address | `admin@example.com` | Email (sign-in name) of the first admin. If a user with this email already exists, the seeder leaves it alone. |
| `ADMIN_NAME` | Any text | `Administrator` | Display name of the first admin. |
| `ADMIN_PASSWORD` | Any text | A random 16-character password, printed once | Password for unattended set-ups. If you set it, remove it from `.env` once the admin exists, and run `php artisan config:cache` again if the configuration is cached (the cached file keeps a copy). |

### Local development only

| Variable | Accepted values | Default if unset | What it does |
| --- | --- | --- | --- |
| `APP_FAKER_LOCALE` | A Faker locale, for example `en_US` | `en_US` | Language and region of the made-up names in demo data and tests. |
| `PHP_CLI_SERVER_WORKERS` | A whole number | `1` | How many PHP processes `php artisan serve` starts. Has no effect on a real web server. |

## Testing

```sh
php artisan test            # feature suite (in-memory SQLite)
./vendor/bin/pint           # code style
```

The tests don't read your `.env`: they load `.env.testing` (committed, with a test-only app
key), so they run the same in a fresh checkout.

## Troubleshooting

- **"could not find driver"**: PHP's `pdo_sqlite` extension is missing. Install it (for
  example `sudo apt install php8.4-sqlite3`) and try again.
- **"Vite manifest not found"**: the front-end assets haven't been built. Run
  `npm install && npm run build` (or keep `npm run dev` running).
- **"No application encryption key has been specified"**: run `php artisan key:generate`.
- **Password-reset email never arrives locally**: that's expected with `MAIL_MAILER=log`. The
  link is in `storage/logs/laravel.log`.

## Deployment

Plain VPS (nginx + PHP-FPM + SQLite). Step-by-step instructions, including SMTP setup,
HTTPS, security headers and a hardening checklist, are in [DEPLOYMENT.md](DEPLOYMENT.md).

## License

[MIT](LICENSE) © Jason Raveling
