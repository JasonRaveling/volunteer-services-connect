# Deployment

The app is a standard Laravel application that runs on a plain VPS with **nginx + PHP-FPM**
and a single-file **SQLite** database. No containers or external database server required.

## 1. Server requirements

- PHP 8.4.1+ with the usual Laravel extensions (`pdo_sqlite`, `mbstring`, `xml`, `dom`, `curl`,
  `zip`, `gd`, `bcmath`, `intl`)
- Composer
- Node.js 20.19+ or 22.12+ (to build front-end assets; required by Vite 8 and laravel-vite-plugin 3)
- nginx and PHP-FPM
- SQLite 3

## 2. First deploy

```sh
# As the deploy user, in your web root (e.g. /var/www/vs-connect):
git clone <repo-url> .
git checkout main

composer install --no-dev --optimize-autoloader

cp .env.example .env
# Edit .env — see "Environment" below.
php artisan key:generate

# SQLite database file
touch database/database.sqlite
php artisan migrate --force --seed     # schema + settings + first admin (SAVE the printed password)

# Front-end assets
npm ci && npm run build

# Cache config/routes/views for production
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

### Permissions

PHP-FPM (e.g. `www-data`) must be able to write `storage/`, `bootstrap/cache/`, and the SQLite
database directory:

```sh
sudo chown -R www-data:www-data storage bootstrap/cache database
sudo chmod -R ug+rw storage bootstrap/cache database
```

## 3. Environment

`.env.example` is set up for local development. On a server, change these values in `.env`
(each line says why). Every setting, with its accepted values and default, is described in
[README.md → Configuration](README.md#configuration).

```ini
APP_ENV=production             # turns on production behaviour (and forces https:// URLs, see below)
APP_DEBUG=false                # never show stack traces: they reveal code, paths and .env values
APP_URL=https://vs-connect.example.org  # used for links in emails (password resets); must be https
APP_KEY=                       # set by `php artisan key:generate`; encrypts cookies and 2FA secrets

LOG_LEVEL=warning              # `debug` logs far more than you need, including personal data

SESSION_SECURE_COOKIE=true     # only send the login cookie over HTTPS, never plain HTTP

MAIL_MAILER=smtp               # `log` (the local default) writes password-reset links into
                               # storage/logs instead of emailing them; see "Mail" below

DB_CONNECTION=sqlite           # uses database/database.sqlite

# First-admin seeding (optional — otherwise a random password is printed once)
ADMIN_EMAIL=admin@example.org
ADMIN_NAME="Administrator"
ADMIN_PASSWORD=                # set for unattended provisioning
```

With `APP_ENV=production` the app also generates every URL with `https://`, even if a proxy in
front of it talks plain HTTP to PHP.

After any change to `.env`, re-cache the configuration: `php artisan config:cache`.

## 4. Mail (SMTP)

Password resets (and any future email) need a working mailer. Point these at your SMTP
provider:

```ini
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.org
MAIL_PORT=587
MAIL_USERNAME=your-smtp-user
MAIL_PASSWORD=your-smtp-pass
# MAIL_SCHEME is optional: leave it unset and port 587 uses STARTTLS, port 465 uses
# implicit TLS. If you set it, the only valid values are `smtp` and `smtps`.
MAIL_FROM_ADDRESS="noreply@example.org"
MAIL_FROM_NAME="${APP_NAME}"
```

Re-cache config after editing `.env` (`php artisan config:cache`), then send a test:

```sh
php artisan tinker --execute="Mail::raw('VS Connect test', fn(\$m) => \$m->to('you@example.org')->subject('Test'));"
```

## 5. nginx

The complete, suggested site configuration is in
[`docs/nginx/vs-connect.conf.example`](docs/nginx/vs-connect.conf.example). Copy it, replace
the placeholders, and follow the first-deploy order below. The rest of this section explains
what each part does and why, so you can change it safely.

The example assumes that:

- nginx **1.25.1 or newer** is used (Debian 13 ships 1.26; see "Older nginx" below),
- nginx **handles HTTPS itself and faces the internet directly**, with no load balancer or CDN
  in front (see "Behind a proxy" below),
- the app lives in `/var/www/vs-connect`, and the web root is its **`public/`** folder.

### Placeholders

Replace each of these everywhere in the file. Each one is marked `# PLACEHOLDER` there.

| Placeholder | Replace with |
|---|---|
| `vs-connect.example.org` | Your host name. It must be **exactly** the host in `APP_URL` (and `WEBAUTHN_ID`, if set). |
| `/var/www/vs-connect` | The app's folder. The web root is always its `public/` subfolder. |
| `/run/php/php8.4-fpm.sock` | Your PHP-FPM socket (`ls /run/php/`). |
| `/etc/letsencrypt/live/…` | Your certificate paths (certbot's defaults are already filled in). |
| `rate=10r/m`, `burst=20` | The per-IP limits for sign-in and share pages (see "Rate limits"). |

### First deploy

nginx won't start if a config points at a certificate that doesn't exist yet. The catch-all
blocks need no certificate, so only the app's HTTPS block has to wait. On a first deploy, do it
in this order:

1. Copy the file and put the last server block ("Port 443: the app") aside for now, by
   commenting it out or deleting it. Then enable the site and reload:

   ```sh
   sudo cp docs/nginx/vs-connect.conf.example /etc/nginx/sites-available/vs-connect
   sudo nano /etc/nginx/sites-available/vs-connect      # placeholders; comment out the last block
   sudo ln -s /etc/nginx/sites-available/vs-connect /etc/nginx/sites-enabled/
   sudo nginx -t && sudo systemctl reload nginx
   ```

2. Get the certificate with Let's Encrypt. certbot uses the ACME challenge path that the
   port-80 block serves:

   ```sh
   sudo certbot certonly --webroot -w /var/www/vs-connect/public -d vs-connect.example.org
   ```

3. Put the app's HTTPS block back, then run `sudo nginx -t && sudo systemctl reload nginx`
   again.

Renewals then work unattended through the same challenge path.

The example adds `default_server` blocks for ports 80 and 443. If another site on the same
server already has a `default_server` on those ports, nginx refuses to start. Keep only one
catch-all for the whole server: remove nginx's stock `sites-enabled/default`, or the
catch-all blocks from this file.

### What each part does

**Shared definitions (top of the file).** The `map`, `log_format` and `limit_req_zone` lines
define the redacted log format and the rate-limit zone. They can sit in a site file because
Debian reads `sites-enabled/` inside nginx's `http {}` block. Their names start with `vsc_` so
they won't clash with other sites.

**Catch-all servers: refuse unknown host names (required).** These two blocks answer every
request that doesn't name `vs-connect.example.org`. On port 80, `return 444` closes the
connection. On port 443, `ssl_reject_handshake on` refuses the TLS handshake, so no
certificate is needed. Why this matters: without a catch-all, the app's block is nginx's
default and receives any `Host` header a client sends. The app builds links in emails, such as
password resets, from `APP_URL`; the catch-all makes sure a forged host name never even
reaches it. It also keeps security keys working on a single address. If the TLS name and the
`Host` header disagree, nginx answers `421 Misdirected Request` by itself.

**Port 80 (required).** This block only serves certbot's challenge files and redirects
everything else to `https://vs-connect.example.org`. It uses the fixed name rather than
whatever host the browser sent. To send another name (such as `www.`) to the app, give it its
own redirect block and include it in the certificate. Never serve the app under a second name.

**TLS (required).** `ssl_protocols TLSv1.2 TLSv1.3` with nginx's default ciphers matches
Mozilla's "intermediate" profile. Session tickets are off and a shared session cache is used
instead. There is no `ssl_stapling`: Let's Encrypt no longer runs OCSP, so stapling would only
produce warnings.

**Web root and PHP (required).** `root` must be `public/`, never the app folder. That alone
keeps `.env`, `.env.testing`, `.git`, `vendor/` and the SQLite database off the web. Only
`public/index.php` runs: the `location = /index.php` block passes it to PHP-FPM, and any other
`.php` URL gets a 404. That way a stray PHP file in `public/` can never run or be downloaded.
The `\.php$` block must stay near the top, right after the hidden-files block: nginx uses the
first regex location that matches, so a later one (such as the rate-limited block) would
otherwise serve a stray `.php` file as plain text. Other lines in
the PHP block:

- `include fastcgi_params` passes `HTTPS` to PHP (Debian's file does this). Without it the app
  thinks the request is plain HTTP and leaves out HSTS.
- `fastcgi_param HTTP_PROXY ""` ignores a client's `Proxy:` header (the "httpoxy" problem).
- `fastcgi_hide_header X-Powered-By` hides the PHP version. `server_tokens off` hides
  nginx's.

**Hidden files (required).** `location ~ /\.` answers 404 for anything whose path contains a
part starting with a dot (`.env`, `.git/`, `.htaccess`). It is the first regex location, so it
wins over the `/build/` and other blocks. A 404 rather than a 403 doesn't confirm that
the file exists.

**Security headers (required: don't duplicate).** The app sends its own security headers on
every page (table below). Don't add them in nginx at server level or in the PHP block: browsers
would get them twice, and a second CSP can't know the app's per-request nonce. nginx only adds
headers to the files it serves itself (`/build/`, favicons, `robots.txt`). nginx pitfall: a
location with **any** `add_header` ignores every `add_header` from the server level. So each
static block lists all of its own headers, including `Cache-Control`.

**HSTS.** The app and the static blocks both send `Strict-Transport-Security:
max-age=31536000`. Keep the values the same. Only add `includeSubDomains` or `preload` if every
subdomain of your domain will be HTTPS for good. Preloading is hard to undo, and it affects
every other site on the domain.

**Rate limits (recommended).** The app already limits wrong sign-in attempts:

- sign-in: 5 per minute per email address and IP,
- two-factor codes: 5 per minute per user and per IP, plus a cap on failures,
- share passphrase: 10 per minute per IP,
- reset emails: one per address per minute.

nginx adds a per-IP limit on **form posts** (not page views) to `/login`, `/password/email`,
`/password/reset`, `/two-factor-challenge` and `/o/…`. This stops one address from trying
passwords against many accounts, or from sending reset emails to many addresses. The limit
(`rate=10r/m` with `burst=20`) is set looser than the app's limits, so people normally see the
app's own message ("try again in N seconds") instead of nginx's bare "429 Too Many Requests"
page. Desk computers at a convention often share one public IP address. If staff see 429
pages, raise `burst`, and `rate` if needed. Refused requests go to the access log (status 429)
but not to the error log, which would otherwise record the full URL, share token included
(as long as this server's `error_log` stays at its default level, `error`). The
security-key pages are behind sign-in and password confirmation, so they need no nginx limit.

**Upload size (recommended).** `client_max_body_size 2m`. The largest form is Email templates
(two bodies of up to 100,000 characters). The app has no web uploads: the spreadsheet import
runs on the command line (section 6), so there's no reason to raise this.

**Logs without secrets (required).** Share links (`/o/{token}`) and password-reset links
(`/password/reset/{token}?email=…`) carry a working secret in the URL. The `vsc_redacted` log
format writes `/o/[redacted]` and `/password/reset/[redacted]` instead, and redacts the same
URLs in the `Referer` field. Anyone who can read the logs, or a leaked backup of them, could
otherwise open a share page or reset a password. Also:

- `access_log off` in a `/o/` location would **not** help, because the request is logged by the
  PHP block it's handed to. The redacted format is the fix.
- The **error log** can still contain a request line when PHP-FPM fails (for example, when it
  is down) or a request is too large (413). Keep the files in `/var/log/nginx/` readable only by the web server and the `adm`
  group (Debian's default), and rotated.
- Keep PHP-FPM's own `access.log` off (the default in Debian's `www.conf`).
- Logs hold IP addresses, so don't keep them longer than you need. Debian's logrotate keeps
  14 days.

**Static files and caching (recommended).** Files in `/build/assets/` have a content hash in
their names, so they are cached for a year (`immutable`). Favicons and `robots.txt` are cached
for a day. PHP pages are never cached by nginx (no `fastcgi_cache`), because every page is
personal. Compression is on only for the built CSS, JS and SVG. Pages aren't compressed,
because they contain the CSRF token next to text a user typed (the "BREACH" attack). The gain
would be small anyway.

**Health check (optional).** Laravel answers `/up` for uptime monitors. The commented-out
block limits it to the server itself; add your monitor's address with another `allow` line.

**Security keys (WebAuthn).** Security keys only work over HTTPS, on the one host name in
`APP_URL` (section 9). The catch-all and the fixed-name redirect keep it that way. If you add a
`Permissions-Policy` header, it must allow `publickey-credentials-get` and
`publickey-credentials-create` for `self`, or security keys stop working.

**Behind a proxy.** As the server facing the internet, nginx sees the real client address and
nothing needs configuring. If you later put a load balancer or CDN in front, tell nginx which
addresses belong to it, and only those:

```nginx
set_real_ip_from 203.0.113.0/24;   # your proxy's address range: never 0.0.0.0/0
real_ip_header X-Forwarded-For;
real_ip_recursive on;
```

Trusting every address (`0.0.0.0/0`) would let anyone pretend to be any IP and get around
every rate limit. If the proxy handles HTTPS instead of nginx, Laravel also needs to be told
to trust it. That isn't set up yet, so ask a developer first.

**Older nginx.** `http2 on;` needs nginx 1.25.1 or newer. On older versions, delete that line
and write `listen 443 ssl http2;` instead. `ssl_reject_handshake` needs 1.19.4 or newer.

### Checking it

After the last reload, run these from any computer (with your host name):

```sh
# Exactly one of each security header, no version numbers:
curl -sI https://vs-connect.example.org/login
# Hidden files and stray PHP files are not served (both 404):
curl -s -o /dev/null -w '%{http_code}\n' https://vs-connect.example.org/.env
curl -s -o /dev/null -w '%{http_code}\n' https://vs-connect.example.org/foo.php
# Plain HTTP redirects to the fixed https:// address:
curl -sI http://vs-connect.example.org/login | grep -i '^location'
# A forged host name never reaches the app (421, or the connection is closed):
curl -s -o /dev/null -w '%{http_code}\n' -H 'Host: evil.example' https://vs-connect.example.org/
```

### Security headers

Who sends which header:

| Header | Value | Sent by |
|---|---|---|
| `Content-Security-Policy` | `default-src 'self'`; scripts from this site or with the per-request nonce only; `frame-ancestors 'none'`; `object-src 'none'`; `form-action 'self'` | the app (`App\Http\Middleware\SecurityHeaders`), every page |
| `X-Frame-Options` | `DENY` | the app |
| `X-Content-Type-Options` | `nosniff` | the app; nginx for static files |
| `Referrer-Policy` | `same-origin` (`no-referrer` on `/o/…` share pages, so tokens never leak) | the app |
| `Strict-Transport-Security` | `max-age=31536000` | the app (only when `APP_ENV=production` and the request is HTTPS); nginx for static files, same value |
| `Cache-Control` | `public, max-age=31536000, immutable` (built assets), `public, max-age=86400` (favicons, robots.txt) | nginx for static files; the app sets its own on pages |

Fonts are self-hosted, so no third-party requests are made.

## 6. Importing the old data (one-time)

```sh
php artisan ivs:import /path/to/volunteers.xlsx
```

## 7. Updating (redeploy)

```sh
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
npm ci && npm run build
php artisan config:cache && php artisan route:cache && php artisan view:cache
sudo systemctl reload php8.4-fpm
```

## 8. Hardening checklist

- `APP_ENV=production` and `APP_DEBUG=false`
- HTTPS enforced: port 80 only redirects, `APP_URL` uses `https://`, `SESSION_SECURE_COOKIE=true`
- `LOG_LEVEL=warning` and a real `MAIL_MAILER` (not `log`), so reset links never land in log files
- `.env` and the SQLite file live **outside** `public/` (they do by default) and are not
  web-accessible
- nginx (section 5): the web root is `public/`, a catch-all `default_server` refuses unknown
  host names, and the access logs redact share-link and password-reset tokens
- nginx adds no second copy of the app's security headers (check with `curl -sI`)
- `APP_URL` must be the public https URL: the app builds every emailed and shown link from it
- Back up `database/database.sqlite` and `.env` regularly — the entire app state lives in
  those two files
- Keep the first-admin password safe; change it after first login if it was auto-generated

## 9. Two-factor sign-in

Users can turn on two-factor sign-in from their profile with an authenticator app, security
keys or passkeys, or both, plus recovery codes. These settings control it:

```ini
TWO_FACTOR_REQUIRED=admins     # who must set it up: admins (default), all, or off (optional for everyone)
TWO_FACTOR_NOTIFY=true         # email users when their two-factor sign-in changes
```

- **Notice emails** (turned on, turned off, reset by an administrator, recovery code used,
  security key added or removed)
  need a working mailer (section 4). If sending fails, the change still goes through and
  the error goes to the log.
- **Don't lose or replace `APP_KEY`.** Authenticator secrets are encrypted with it. To rotate
  the key, put the old one in `APP_PREVIOUS_KEYS` so existing secrets can still be read:

  ```ini
  APP_KEY=base64:NEW...
  APP_PREVIOUS_KEYS=base64:OLD...
  ```

  Without the old key, everyone with two-factor sign-in is locked out until an administrator
  resets it for them (Users → edit → Reset two-factor sign-in).
- **Security keys and passkeys are tied to the domain** in `APP_URL` (the WebAuthn
  "relying party ID", the host only: `vs-connect.example.org`). Moving the app to another domain
  means every user has to add their keys again; their authenticator apps and recovery codes
  keep working. Set these only if the defaults are wrong:

  ```ini
  WEBAUTHN_ID=vs-connect.example.org         # default: the host of APP_URL
  WEBAUTHN_ORIGINS=                    # extra full origins, comma separated, e.g. https://other.example.org (rarely needed)
  ```

  Browsers only allow security keys over **https**, or on `http://localhost`. For local
  development use `APP_URL=http://localhost:8000` and open the app at that address:
  `http://127.0.0.1:8000` won't work, because an IP address can't be a relying party ID.
  The key prompt times out after 5 minutes (`config/passkeys.php`). Security keys use the
  `laravel/passkeys` package (pre-1.0, so composer.json pins it to one minor version: read
  its changelog before raising it). Only the second-factor checks are used; the package's
  passkey sign-in routes are turned off.
- **Upgrading from before T-026:** the move to `laravel/passkeys` drops security keys added
  earlier (the old format can't be converted). Users add their keys again from their profile.
  Anyone whose only method was a security key has two-factor sign-in turned off by the
  migration; if `TWO_FACTOR_REQUIRED` applies to them, they're asked to set it up again at
  their next sign-in.
- An administrator who is locked out needs another administrator to reset them. Keep at
  least two administrators, or keep your recovery codes somewhere safe.
