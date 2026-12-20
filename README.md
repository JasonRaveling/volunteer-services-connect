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

Email delivery (for password resets) is configured with the `MAIL_*`
variables in `.env`. The local default (`MAIL_MAILER=log`) writes emails, including
password-reset links, to `storage/logs/laravel.log`. Production uses SMTP — see
[DEPLOYMENT.md](DEPLOYMENT.md).

## Testing

```sh
php artisan test            # feature suite (in-memory SQLite)
./vendor/bin/pint           # code style
```

The tests need an app key. Without a `.env` file, pass one inline:
`APP_KEY=base64:$(head -c32 /dev/urandom | base64) php artisan test`.

## Troubleshooting

- **"could not find driver"**: PHP's `pdo_sqlite` extension is missing. Install it (for
  example `sudo apt install php8.4-sqlite3`) and try again.
- **"Vite manifest not found"**: the front-end assets haven't been built. Run
  `npm install && npm run build` (or keep `npm run dev` running).
- **"No application encryption key has been specified"**: run `php artisan key:generate`
  (or pass `APP_KEY` as shown under Testing).
- **Password-reset email never arrives locally**: that's expected with `MAIL_MAILER=log`. The
  link is in `storage/logs/laravel.log`.

## Deployment

Plain VPS (nginx + PHP-FPM + SQLite). Step-by-step instructions, including SMTP setup,
HTTPS, security headers and a hardening checklist, are in [DEPLOYMENT.md](DEPLOYMENT.md).

## License

[MIT](LICENSE) © Jason Raveling
