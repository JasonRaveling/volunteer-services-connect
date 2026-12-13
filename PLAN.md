# VS Connect — Rewrite Plan

> **Current status (December 2026): built.** Phases 1–9 below are built (data layer,
> volunteers, departments and congregations, edit locking, email generation, template editor,
> users, settings, change log, share links), and so is most of Phase 10 (tests, deploy docs,
> README; there is no Docker setup). Later hardening added account security, two-factor
> sign-in, security headers, template sanitising and accessibility fixes. For how to install,
> run and use the app today, see [README.md](README.md) and [DEPLOYMENT.md](DEPLOYMENT.md). The
> rest of this document is the original plan, kept for background; where it differs from the
> code, the code is right.

> Status: **proposed** (awaiting build). This document is the agreed plan for rewriting
> `ivs-email-generator` (now named VS Connect). Nothing in the app has been changed yet.

## 1. Summary

Rewrite the tool so it no longer depends on an XLSX spreadsheet. Volunteers and
departments live in a small local database and are managed through a Bootstrap UI behind
a real login. The two core email-generation functions are preserved, and several new
management/sharing features are added.

The current app is plain PHP that reads `private/volunteers.xlsx` on every page load and
"authenticates" with a `?pass=` URL key matched against plaintext passwords in
`config.php`. We replace that with a proper application.

## 2. Goals / Non-goals

**Goals**
- Drop the spreadsheet; manage data in a DB.
- Quick, repeatable setup and deploy on a VPS.
- Preserve both email outputs: per-congregation approval requests, and per-department
  overseer status lists.
- Add: secure login, user management (with admin flag), department management,
  volunteer management, change logging, internal/public notes, a private shareable
  overseer link, a per-user email-template editor, and an admin settings page.
- Use widely accepted standards and established Composer packages instead of hand-rolling
  security-sensitive code.

**Non-goals (for now)**
- Sending email directly from the app (we still generate text to copy/paste, as today).
- Multi-event / multi-tenant support (one convention/instance at a time).
- A public-facing site beyond the single read-only overseer link.

## 3. Decisions (locked)

| Area | Decision | Why |
|------|----------|-----|
| Hosting | **VPS / dedicated server** | Full control of web root + PHP; clean docroot at `/public`. |
| Runtime | **PHP 8.4** + **Laravel (latest stable), Bootstrap via `laravel/ui`** | Modern PHP; Laravel makes auth, ORM, migrations, validation, authorization, and change-logging first-class. (8.4 needs the ondrej/php PPA on Ubuntu 24.04 — see §4.) |
| Database | **SQLite** (swappable to MySQL via Eloquent) | Single file, no DB server, built into PHP, trivially handles ≤500 volunteers; backup = copy one file. Eloquent keeps it DB-agnostic — see §3a for the tradeoffs. |
| UI | **Bootstrap 5** (keep current look, theme toggle, copy buttons) | Required; reuse existing styles/JS. |
| Email editor | **Rich-text WYSIWYG** (self-hosted TinyMCE), safe `{{token}}` replacement | Preserves colored status formatting; no template injection. |
| Share link | **Random per-department token**, rotatable, **optional passphrase**, always `noindex`, read-only | Unguessable + revocable; passphrase for extra protection. |
| Concurrency | **Per-record edit lock** (smart lease + heartbeat) + **save-time version check** | Stops two people clobbering the same volunteer; lock = UX, version check = correctness. See §6a. |

## 3a. Database choice — SQLite vs MySQL

Recommendation: **SQLite**, because at this scale (≤500 volunteers, 2–3 editors, one VPS) it's
the lower-friction choice with no real downside.

Honest SQLite caveats (and why they don't bite us here):
- **One writer at a time** (DB-level write lock). With 2–3 occasional editors you'll never feel
  it; WAL mode lets reads run during a write. Non-issue.
- **Limited `ALTER TABLE`** — some schema changes need a table rebuild. Laravel's migrations
  handle this transparently; a few complex future migrations may be slightly fiddlier. Minor.
- **Loose typing** (type affinity). Eloquent casts smooth over bools/dates; only matters in raw SQL.
- **Single host** — the DB is a local file, can't be shared across multiple app servers. Not in scope.
- **Backups** — don't copy the file mid-write; use `VACUUM INTO` / the sqlite3 backup, or back up
  when idle. Trivial to script.

MySQL setup delta on a VPS: install + secure the server, create a database/user/grant, put creds in
`.env`, then run/patch/back up a daemon (mysqldump). ~10 extra minutes up front and one more
always-on service — moderately more, not dramatically. **Basically zero extra if the deploy box
already runs MySQL/MariaDB** (e.g. alongside other sites).

Not a one-way door: because everything goes through Eloquent + migrations, switching to MySQL later
is an `.env` change + a one-time data migration, not a rewrite. Pick MySQL now only if (a) the box
already runs it, or (b) you foresee multiple app servers.

## 4. Proposed stack / packages

- **PHP 8.4, Laravel (latest stable)** — verify exact version at `composer create-project` time.
  On Ubuntu 24.04 (ships 8.3), 8.4 comes from the **`ppa:ondrej/php`** PPA (one-time
  `add-apt-repository`, which needs root beyond my apt-only sudo). 8.3 is installed and works as a
  fallback until the PPA is added.
- **`laravel/ui`** — Bootstrap 5 auth scaffolding (login + password reset). **Public
  registration removed**; users are created only via User Management.
- **`spatie/laravel-activitylog`** — the standard package for change logging (who changed
  what, old → new values) on volunteers, departments, and overseers.
- **TinyMCE (self-hosted community build, no API key)** — WYSIWYG email-template editor
  with custom "insert variable" toolbar buttons.
- **`phpoffice/phpspreadsheet`** — kept only for a **one-time import** command to seed the
  DB from the existing `volunteers.xlsx`. Removed from the runtime path otherwise.
- Built-in Laravel for the rest: Eloquent (ORM), migrations/seeders, Form Requests
  (validation), Gates/Policies (admin authorization), Vite (asset build), CSRF, hashed
  passwords (bcrypt/argon2), signed/tokened routes.

## 5. Data model

SQLite, via Eloquent migrations. Tables:

**users**
- `id`, `name`, `email` (unique), `password` (hashed), `is_admin` (bool, default false),
  `email_verified_at`, `remember_token`, timestamps.

**departments**
- `id`, `name`, `share_token` (string, unique, nullable), `share_passphrase_hash`
  (nullable), `share_token_created_at` (nullable), timestamps.
- **Must have ≥1 overseer** (enforced at the app/validation layer).

**department_overseers** (multiple per department)
- `id`, `department_id` (FK → departments, cascade delete), `name`, `email` (nullable),
  timestamps.

**congregations**
- `id`, `name` (free text), `email` (nullable) — a group email for contacting the
  congregation's body of elders, timestamps. A managed lookup so volunteers pick from a
  dropdown instead of re-typing (avoids grouping typos).

**volunteers** (one row per person)
- `id`, `first_name`, `last_name`,
  `congregation_id` (FK → congregations, **nullable** — "unknown" is a real state the BOE email flags),
  `status` (enum: `waiting` | `approved` | `denied`, default `waiting`),
  `notes_public` (text, nullable) — shown in lists + emails,
  `notes_internal` (text, nullable) — managers only, never public,
  `status_updated_at` (timestamp, nullable) — set whenever `status` changes,
  `version` (unsigned int, default 0) — bumped on every save; powers the optimistic save-time
  check (§6a),
  timestamps.
- Belongs to **one congregation** but **many departments** (pivot below); **≥1 department
  required** (app/validation layer).

**department_volunteer** (pivot — many-to-many)
- `department_id` (FK → departments, cascade), `volunteer_id` (FK → volunteers, cascade),
  unique on the pair. One person, one volunteer row, surfaced in every department they serve.

**edit_locks** (concurrent-edit leases — see §6a)
- `id`, `lockable_type`, `lockable_id` (polymorphic — applied to volunteers now, reusable),
  `user_id` (FK → users; lock holder), `expires_at` (timestamp), timestamps.
- Unique on (`lockable_type`, `lockable_id`) — one active lock per record. Expired rows are
  treated as free (lazy expiry, no cron needed).

**email_templates** (per user, two types)
- `id`, `user_id` (FK → users, cascade), `type` (enum: `boe` | `overseer`),
  `subject`, `body_html`, timestamps. Unique on (`user_id`, `type`).
- Seeded with sensible defaults (ported from the current email text) for each new user.

**settings** (key/value, admin-editable)
- `key` (pk), `value`, `type` (cast hint), timestamps.
- Seeded keys: `tool_name`, `timezone`, `time_format`, `response_due_date`.

**activity_log** — provided by `spatie/laravel-activitylog` (logs causer + subject +
changed attributes).

Notes on modeling choices:
- **Congregation** is now its own managed entity (`congregations`) with a small management
  screen (name + optional group email). On the volunteer form it's a **dropdown** with a
  **+ quick-add** beside it; the congregation's `name` is free text when editing it. Still
  nullable on the volunteer so the BOE email can flag volunteers whose congregation is unknown.
- **Many-to-many volunteers↔departments**: one volunteer record can serve several departments
  and appears in each department's overseer list — no duplicate person rows.
- **Statuses** (waiting/approved/denied) and their display (nicename, icon, color) stay in
  a `config/ivs.php` file — they're presentation, and the Settings page doesn't include
  them. Easy to extend later.
- **Two templates per user** (BOE + Overseer) — confirmed. Each uses the relevant variables;
  see §6 "Email template editor."

## 6. Features → implementation

**Login / authentication.** `laravel/ui` Bootstrap scaffolding: hashed passwords, sessions,
CSRF, "remember me," password reset. Registration route removed. All app pages behind
`auth` middleware except the public overseer link.

**User management** (`/users`, admin only). List users; create/edit/delete; toggle
`is_admin`. Guarded by a `manage-users` Gate (admins only). An admin cannot remove their
own admin flag if they are the last admin (safety check).

**Congregation management** (`/congregations`). List all congregations, each with an edit
icon. Create/edit/delete; fields are `Name` (free text) and `Email` (optional — a group email
for contacting the congregation). Drives the volunteer congregation dropdown.

**Department management** (`/departments`). List all departments, each with an edit icon.
Edit screen: `Name` + a repeater of `Overseer(s)` rows, each with `Name` and `Email`
(add/remove rows dynamically) — **at least one overseer is required to save**. Also exposes
the share-link controls (token display, rotate button, optional passphrase).

**Volunteer management** (`/volunteers`). List all volunteers (searchable/filterable by
department, status, congregation), each with an edit icon. Edit screen: name; a **congregation
dropdown** with a **+ icon** beside it that opens a quick-add (Name + optional Email) and
selects the new one; **multi-select departments** (≥1 required — a person can serve several);
status; public notes; internal notes. Changing status stamps `status_updated_at`.

**Concurrent-edit locking (§6a).** When a user opens a volunteer's **edit** form (viewing/list
stays lock-free), the app atomically acquires a lease in `edit_locks` for that volunteer
(`expires_at = now + 2 min`):
- *Heartbeat.* While the form is open, JS pings `POST /volunteers/{id}/lock/heartbeat` every
  ~60s to renew the lease, so the lock lives exactly as long as the editor is actually present.
  On tab close / navigate-away it releases via `navigator.sendBeacon` (`DELETE …/lock`); the
  2-min TTL is the backstop. Net effect: frees ~1–2 min after they leave, not a blind 5.
- *Second user.* If someone else opens that volunteer while locked, the form renders **read-only**
  with a banner: *"‹holder› has been editing since ‹time›. This page unlocks automatically when
  they're done."* That page polls `GET /volunteers/{id}/lock` ~every 20s and enables editing the
  moment the lock frees.
- *Atomic acquire* (claim only if unlocked/expired, single conditional write) so simultaneous
  opens can't both win. *Same user* re-takes their own lock (second tab / crash recovery).
  *Admins* can force-release a stuck lock.
- *Save-time version check (the seatbelt).* Independent of the lock: each edit form carries the
  `version` it loaded; on save the app does `UPDATE … WHERE id=? AND version=?` (and bumps
  `version`). If the row changed underneath (lock lapsed + someone else saved), the save is
  rejected with *"changed by someone else while you were away — your entries are intact, reload
  to reconcile"* instead of silently overwriting. The editor never loses their typed work.
- Locks use **server time** (UTC) and are **not** written to the change log (ephemeral).

**Volunteer list display.** Lists (management view, generated emails, and the public
overseer page) show each volunteer's existing info **plus** their public note and the date
their status was last updated. Internal notes appear **only** in the authenticated
management views.

**Email generation** (`/`, the dashboard — preserves today's two tabs):
- *Bodies of Elders / approval:* volunteers grouped by **congregation**; for each
  congregation, render the user's BOE template with the volunteer list (statuses, public
  notes, last-updated date). When the congregation has an email on file, show it on that
  accordion with its own **copy button** (separate from the copy-email-text button) so the
  user can grab the recipient address. Missing-congregation volunteers still flagged.
- *Overseers:* for each department, render the user's Overseer template with that
  department's full volunteer list (everyone linked via the many-to-many pivot, so a person
  in two departments shows in both).
- Keep the copy-to-clipboard (rich text) buttons and accordion UX.

**Email template editor** (`/templates`). Per-user editing of the BOE and Overseer
templates — **both the subject (plain text) and the body (WYSIWYG HTML)**, with the same
tokens available to each. "Insert variable" buttons drop tokens:
`{{ congregation_name }}`, `{{ department_name }}`, `{{ overseer_names }}`,
`{{ volunteer_list }}`, and `{{ response_due_date }}` (the approval deadline, pulled from the
`response_due_date` setting — primarily for the BOE template). On generate, tokens are replaced
by safe string substitution (the template HTML is **not** executed as code). `{{ volunteer_list }}`
expands to the generated list HTML. Changes apply only to the editing user's account.

**Change logging** (`/activity`). `spatie/laravel-activitylog` records create/update/delete
on volunteers, departments, and overseers, with the causing user and a before/after diff.
A simple viewer lists recent changes (filterable by subject). Visible to logged-in
managers.

**Settings** (`/settings`, admin only). Edit `tool_name`, `timezone`, `time_format`,
`response_due_date` (the values currently hard-coded in `config-sample.php`). Stored in the
`settings` table and read app-wide.

**Shareable overseer link** (`/o/{token}`, public, read-only). Each department has an
unguessable token (16-char URL-safe). The page renders that department's live volunteer
list (same content as the overseer email — public notes + last-updated, **no internal
notes, no editing**). Always sends `noindex` (`X-Robots-Tag` + meta). **Rotatable**:
regenerate the token to revoke the old link. **Optional passphrase**: if set, the viewer
must enter it (checked against a hash, gated via session) before seeing the list.

## 7. Routes & pages (summary)

| Route | Access | Purpose |
|-------|--------|---------|
| `GET /login`, `POST /login`, `POST /logout`, password-reset routes | public | Auth (laravel/ui) |
| `GET /` | auth | Dashboard: BOE + Overseer email generation tabs |
| `GET/POST/PUT/DELETE /volunteers[...]` | auth | Volunteer management |
| `GET /volunteers/{id}/lock`, `POST …/lock/heartbeat`, `DELETE …/lock` | auth | Edit-lock status / renew / release (§6a) |
| `GET/POST/PUT/DELETE /congregations[...]` | auth | Congregation management (+ quick-add) |
| `GET/POST/PUT/DELETE /departments[...]` | auth | Department + overseer management, share-link controls |
| `GET/POST/PUT/DELETE /users[...]` | admin | User management |
| `GET/PUT /templates` | auth | Edit my BOE + Overseer templates |
| `GET /activity` | auth | Change-log viewer |
| `GET/PUT /settings` | admin | App settings |
| `GET /o/{token}` (+ passphrase POST) | public | Read-only department list |
| `php artisan ivs:import {file}` | CLI | One-time XLSX → DB seed |

## 8. Security

- Real auth: hashed passwords, server sessions, CSRF on all forms (Laravel defaults).
- Authorization: `manage-users` / admin Gate on user management + settings.
- SQLite file lives outside the web root (Laravel keeps `database/` above `public/`).
- Internal notes never rendered in any unauthenticated context (verified on the public page).
- Shareable link: unguessable token + optional hashed passphrase + `noindex` + read-only +
  rotation to revoke. (This is obscurity-based access for a low-sensitivity internal list —
  acceptable here, and the passphrase adds a real gate.)
- Validation via Form Requests; mass-assignment guarded by Eloquent `$fillable`.
- HTTPS assumed in production (documented in deploy).

## 9. Data migration (one-time)

`php artisan ivs:import private/volunteers.xlsx` maps the current spreadsheet columns
(`first name`, `last name`, `congregation`, `department`, `overseer`, `approved`) into the
new schema: creates **congregations** and **departments** (+ overseers) as needed, creates one
volunteer per person, links each to their department via the pivot, sets congregation, derives
status (`approved` y/n/blank → approved/denied/waiting), and stamps `status_updated_at`. The
old sheet has no congregation email column, so `congregations.email` imports blank and is
filled in later via Congregation management. Rows missing a department are linked to an
"Unassigned" department and flagged for review (a department is now required). After import
the spreadsheet is no longer used.

## 10. Deployment (VPS)

Target: nginx or Apache with docroot → `public/`, PHP 8.4 FPM, no DB server (SQLite).

Bare-metal sequence:
```sh
git clone <repo> /var/www/vs-connect && cd /var/www/vs-connect
composer install --no-dev --optimize-autoloader
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed         # creates schema + first admin + default templates/settings
# build assets (committed or built once with Node, which is already available):
npm ci && npm run build
# point web server docroot at public/, ensure storage/ + database/ are writable
```
- A **Docker** option (PHP-FPM + nginx image, assets built in the image) will be provided
  for one-command, reproducible deploys.
- First-run: seeder creates one admin account (credentials shown once / set via `.env`),
  who then adds the other 1–2 managers.

## 11. Implementation roadmap (phased)

Ordered so the **existing functionality is restored early**, then new features layer on.

- **Phase 0 — Scaffold.** Laravel app, SQLite, `laravel/ui` Bootstrap auth (registration
  removed), base layout ported from current `header.php`/`footer.php` (navbar, theme
  toggle, copy-button JS), `config/ivs.php` for statuses.
- **Phase 1 — Data layer.** Migrations, models, relationships, seeders, and the
  `ivs:import` command to load existing data.
- **Phase 2 — Volunteer management.** List + CRUD + notes + status + `status_updated_at`,
  congregation dropdown (+ quick-add), multi-department select (≥1 required).
- **Phase 3 — Department & congregation management.** Departments (CRUD + overseer repeater,
  ≥1 overseer required) and congregations (CRUD: name + optional group email).
- **Phase 3.5 — Concurrent-edit locking.** `edit_locks` + acquire/heartbeat/release/poll
  routes, read-only banner with auto-unlock, optimistic `version` check on save, admin
  force-release (§6a).
- **Phase 4 — Email generation.** BOE-by-congregation + Overseer-by-department from the DB,
  matching current output (statuses, colors, copy buttons), now with notes, last-updated, and
  the congregation email (with its own copy button).
- **Phase 5 — Template editor.** WYSIWYG, two templates per user, token replacement — incl.
  `{{ response_due_date }}` from settings — wired into Phase 4.
- **Phase 6 — Users + authorization.** User management, admin flag, Gates.
- **Phase 7 — Settings page.**
- **Phase 8 — Change logging.** activitylog + viewer.
- **Phase 9 — Shareable link.** Token, rotate, optional passphrase, public read-only page,
  noindex.
- **Phase 10 — Polish + deploy.** Tests, deploy docs, Docker, README rewrite, mail config
  (so the password-reset flow can send). Plus two activity-log enhancements:
  - **Log volunteer↔department membership changes.** activitylog only tracks a model's own
    columns, so add/remove from a department (the many-to-many pivot) isn't captured today;
    add explicit pivot-sync logging on the volunteer.
  - **Resolve `congregation_id` to the congregation name** in the `/activity` display, instead
    of showing the raw foreign-key ID.

  And UI polish:
  - **Add an "Emails" link to the main nav** pointing at `/` (the email dashboard),
    so it reads as a section alongside Volunteers / Departments / Congregations.
  - **Dark-mode readability.** The generated email text / volunteer list is rendered with inline
    email-safe colours (dark text for a light email), which is unreadable on the dark card
    background in dark mode. Fix natively with Bootstrap by forcing `data-bs-theme="light"` on
    the email-preview surface — the dashboard's `partials/email-body` card and the public share
    page's list card. This makes a light "email preview" island that is both readable in dark
    mode and an accurate preview of how the email actually looks. (Confirmed feasible.)
  - **Rename the dashboard "Overseers" tab → "Departments".**

## 12. Testing

Pest/PHPUnit feature tests (SQLite in-memory): auth + access control, CRUD for each entity,
admin-only guards, status-stamping, edit-lock acquire/heartbeat/expiry + version-conflict on save, token access + passphrase gate, internal-notes never
leaking to the public page, and template token rendering. Run before each deploy.

## 13. Decisions confirmed (2026-06-26)

1. **Two editable templates per user** (BOE + Overseer). ✓
2. **First admin** — random password generated and shown once on first `migrate --seed`. ✓
3. **Change-log** visible to all logged-in managers. ✓
4. **Congregations** are a managed entity: name + **optional group email** when editing; on the
   volunteer form a dropdown + quick-add (name + optional email). The email shows on the BOE
   view with its own copy button (no template variable). ✓
5. **A department requires ≥1 overseer; a volunteer requires ≥1 department.** ✓
6. **Volunteers can belong to multiple departments** (one person, one record). ✓
7. **Concurrent edits**: per-record edit lock (smart lease + ~60s heartbeat, ~2-min TTL) with all
   refinements, plus a save-time `version` check (§6a). ✓
8. **Runtime**: PHP 8.4 installed (default `php`); **DB = SQLite** (swappable to MySQL later). ✓
9. **`{{ response_due_date }}` token** available in templates (BOE approval deadline, from the
   `response_due_date` setting). Contrast: `{{ congregation_email }}` is deliberately not a token. ✓

Open: none blocking — proceeding on SQLite unless told otherwise. Awaiting the go to commit + build.
