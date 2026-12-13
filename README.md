# IVS Email Generator

A small internal web app for managing convention volunteers and generating the two kinds of
email the Information & Volunteer Services desk sends:

- **Bodies of Elders** — a per-congregation approval-request email listing the brothers and
  sisters requested as volunteers.
- **Overseers** — a per-department status email summarising that department's volunteers.

It is a ground-up rewrite of the original spreadsheet-driven PHP tool, built on Laravel
(PHP 8.4) with a single-file SQLite database and a Bootstrap 5 interface. See
[PLAN.md](PLAN.md) for the full design and phased roadmap.

## Features

- **Real authentication** (login + password reset); public registration is disabled.
- **User management** with an admin flag, plus a self-service profile; **per-user email
  templates** (WYSIWYG) with insert-variable tokens.
- **Volunteers**, **congregations**, and **departments** (each with overseers) — full CRUD,
  with search/filters, soft duplicate detection, and concurrent-edit locking.
- **Email generation** on the dashboard: copy-ready To / Subject / body per congregation and
  per department, with a live preview.
- **Settings** (admin): tool name, timezone, date format, response-due date.
- **Change log** (`/activity`): who changed what, when — visible to every signed-in user.
- **Shareable overseer link** (`/o/{token}`): a public, read-only, no-login page for a
  department's volunteer list — rotatable token, optional passphrase, `noindex`.

## Stack

- PHP 8.4 · Laravel 13 · SQLite
- Bootstrap 5 (via `laravel/ui`) · Vite
- `spatie/laravel-activitylog` (change logging) · `phpoffice/phpspreadsheet` (one-time import)

## Local development

Requires PHP 8.4, Composer, and Node.

```sh
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed     # schema + settings + first admin (password shown once)
npm install && npm run build
php artisan serve              # http://127.0.0.1:8000
```

The seeder prints the first admin's email and a random password **once** — save it. (Set
`ADMIN_PASSWORD` in `.env` before seeding to choose your own.)

## Importing from the old spreadsheet

A one-time importer reads the original `volunteers.xlsx` and creates the congregations,
departments, overseers, and volunteers:

```sh
php artisan ivs:import path/to/volunteers.xlsx
```

## Configuration

Most settings are editable in the app (admin → **Settings**): tool name, timezone, date
format, and the response-due date used in the BOE email. Defaults live in
[`config/ivs.php`](config/ivs.php).

Email delivery (for password resets) is configured via the `MAIL_*` variables in `.env`. The
local default writes emails to `storage/logs`; production uses SMTP — see
[DEPLOYMENT.md](DEPLOYMENT.md).

## Testing

```sh
php artisan test            # feature suite (in-memory SQLite)
./vendor/bin/pint           # code style
```

## Deployment

Plain VPS (nginx + PHP-FPM + SQLite). Step-by-step instructions, including SMTP setup and a
hardening checklist, are in [DEPLOYMENT.md](DEPLOYMENT.md).

## License

[MIT](LICENSE) © Jason Raveling
