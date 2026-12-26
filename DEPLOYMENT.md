# Deployment

The app is a standard Laravel application that runs on a plain VPS with **nginx + PHP-FPM**
and a single-file **SQLite** database. No containers or external database server required.

## 1. Server requirements

- PHP 8.4.1+ with the usual Laravel extensions (`pdo_sqlite`, `mbstring`, `xml`, `dom`, `curl`,
  `zip`, `gd`, `bcmath`, `intl`)
- Composer
- Node.js 20.19+ or 22.12+, only on the computer that builds the front-end assets (required by
  Vite 8 and laravel-vite-plugin 3). That can be the server, or your own computer if you'd rather
  not install Node on the server (see "Building the assets on another computer" below).
- nginx and PHP-FPM
- SQLite 3

## 2. First deploy

```sh
# As the deploy user, in the app's folder (e.g. /var/www/vs-connect), outside the web root.
# Never clone into public_html, and never copy public/ somewhere else: nginx's root points at
# the app's own public/ subfolder (see "Web root" in section 5).
git clone <repo-url> .
git checkout main

composer install --no-dev --optimize-autoloader

cp .env.example .env
# Edit .env — see "Environment" below.
php artisan key:generate

# SQLite database file
touch database/database.sqlite
php artisan migrate --force --seed     # schema + settings + first admin (SAVE the printed password)

# Front-end assets (or build them on another computer: see below)
npm ci && npm run build

# Cache config/routes/views for production
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

### First administrator

The seed creates the first admin account. Its password is either printed once or, if you set
`ADMIN_PASSWORD` in `.env`, that value. If you set `ADMIN_PASSWORD`, remove it once the admin
exists. The seeder never needs it again, and `php artisan config:cache` keeps a copy in
`bootstrap/cache/config.php`, so re-cache afterwards:

```sh
sed -i '/^ADMIN_PASSWORD=/d' .env     # or delete the line in an editor
php artisan config:cache
```

Either way, sign in straight away and choose a new password on the **Profile** page (in the menu
under your name). The first password has been on screen, in your terminal history or in `.env`.

### Building the assets on another computer

The server doesn't need Node. You can build the CSS and JavaScript on your own computer and
copy only the result, `public/build/`, to the server:

1. On the server: `git pull` (or `git clone` the first time) and
   `composer install --no-dev --optimize-autoloader`, as above.
2. On your computer, check out **the same commit** as the server (compare `git rev-parse HEAD`
   on both), then build:

   ```sh
   npm ci && npm run build
   ```

3. Copy the build folder, and nothing else, to the server:

   ```sh
   rsync -av --delete --chmod=D755,F644 public/build/ user@server:/var/www/vs-connect/public/build/
   ```

   The trailing slashes matter: they copy the folder's contents into the server's
   `public/build/`. `--delete` removes old hashed files, and `--chmod` leaves them readable by
   nginx and PHP-FPM whoever owns them. The first time, add `-n` (`--dry-run`) to see what would
   be copied and deleted. Run it as your deploy user, not root.
4. On the server: re-cache (`php artisan config:cache && php artisan route:cache && php artisan
   view:cache`) and reload PHP-FPM, as in section 7.

Two things never to copy:

- **`public/hot`.** `npm run dev` creates it on your computer, and while it exists the app loads
  its CSS and JavaScript from your computer's Vite dev server instead of `public/build/`, so
  every page breaks. The command above never sends it. If the server has one, delete it.
- **The whole app folder.** Never rsync your working copy over the server's: it would replace or
  delete the server's `.env`, its `database/database.sqlite` and `storage/` (logs and caches).
  Code arrives through `git pull`; only `public/build/` is copied.

### Permissions

PHP-FPM (e.g. `www-data`, or the pool's own user, see section 5) must be able to write
`storage/`, `bootstrap/cache/`, and the SQLite database directory:

```sh
sudo chown -R www-data:www-data storage bootstrap/cache database
sudo chmod -R ug+rw storage bootstrap/cache database
```

On a server shared with other sites, also remove other users' access
(`sudo chmod -R o-rwx storage bootstrap/cache database`, `sudo chgrp www-data .env && sudo chmod 640 .env`) and see
"A dedicated system user" in section 5: while every site's PHP runs as `www-data`, file
permissions can't keep them apart.

## 3. Environment

`.env.example` is set up for local development. On a server, go through the tables in
[README.md → Configuration](README.md#configuration) and change every setting marked
**Production** (at least `APP_ENV`, `APP_DEBUG`, `APP_URL`, `LOG_LEVEL`,
`SESSION_SECURE_COOKIE` and the mail settings in section 4). `APP_KEY` is set by
`php artisan key:generate` in section 2. To choose the first admin's email and password instead
of getting a random password printed, see "First administrator" in the same tables.

After any change to `.env`, re-cache the configuration: `php artisan config:cache`. While it is
cached, the app doesn't read `.env` at all.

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

Re-cache config after editing `.env` (`php artisan config:cache`), then send yourself a test:
on the sign-in page choose **Forgot your password?** and enter your own account's email. The
reset email should arrive within a minute or two. If it doesn't, look for the mail error in
`storage/logs/laravel.log`. (`php artisan tinker` isn't available on the server: it's a
development-only package, left out by `composer install --no-dev`.)

Three things can make the test look broken when it isn't, or fine when it isn't:

- **Rate limit.** Each address gets at most 3 reset emails an hour (and one a minute). From the
  4th try within an hour nothing is sent, but the page shows the same message. Wait between
  tries.
- **`MAIL_MAILER=log`** (the `.env.example` value) sends nothing and logs no error. If nothing
  arrives and the log is clean, check that it says `smtp`.
- **`LOG_LEVEL=debug`** lets the `log` mailer write the whole email, including a working reset
  link, to `laravel.log`. Don't leave debug on: use `warning` (section 8).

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
| `/run/php/php8.4-fpm.sock` | Your PHP-FPM socket (`ls /run/php/`). With the app's own pool (see "A separate PHP-FPM pool"), its socket, for example `/run/php/php8.4-fpm-vs-connect.sock`. |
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

### Web root

Point nginx's `root` at the app's own `public/` folder (`/var/www/vs-connect/public`). Never copy
the contents of `public/` into another folder such as a hosting panel's `public_html`:
`public/index.php` loads `../vendor/autoload.php` and `../bootstrap/app.php`, so a copy fails
with `Failed opening required '…/vendor/autoload.php'`, and it would go stale on the next update.

If a control panel insists on its own web root path, replace that folder with a symbolic link to
the app's `public/` (move any existing folder aside first):

```sh
sudo mv /var/www/example-panel/public_html /var/www/example-panel/public_html.old
sudo ln -s /var/www/vs-connect/public /var/www/example-panel/public_html
```

This works with the example's `$realpath_root`: nginx resolves the link and hands PHP-FPM the
real path, so `../vendor` is found, and `open_basedir` (below) sees the app's folder.

### A separate PHP-FPM pool

Recommended when the server hosts other sites, and good practice anyway. Each pool has its own
socket, processes and limits, and can run as its own user, so a busy site can't use up the
app's PHP processes. `open_basedir` keeps the app from opening files outside its folder, but PHP
doesn't treat it as a security boundary: to keep other sites out of the app's files (and the app
out of theirs), also run the pool as a dedicated user (below).

The symptom it fixes: pages fail with an error like `open_basedir restriction in effect.
File(/var/www/vs-connect/vendor/autoload.php) is not within the allowed path(s):
(/var/www/other-site/:/tmp/)`. The app is running in another site's pool and inherits that
site's limits.

Create `/etc/php/8.4/fpm/pool.d/vs-connect.conf`:

```ini
[vs-connect]
; The user PHP runs as. www-data is fine; a dedicated user (below) isolates the app better.
user = www-data
group = www-data

; The app's own socket. nginx (www-data) must be able to connect to it.
listen = /run/php/php8.4-fpm-vs-connect.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660

; Start PHP processes only when requests arrive, and stop them when idle.
pm = ondemand
pm.max_children = 10
pm.process_idle_timeout = 30s
pm.max_requests = 500

; PHP may only open files inside the app's folder and /tmp.
php_admin_value[open_basedir] = /var/www/vs-connect/:/tmp/

; Don't announce the PHP version (no X-Powered-By header).
php_admin_flag[expose_php] = off
```

- **`/tmp`** is the only folder outside the app that PHP may open: it is PHP's temporary
  folder. PHP and libraries write scratch files there, for
  example the spreadsheet reader used by the import, and PHP itself for any uploaded request
  body. Without it those fail with the same `open_basedir` error. (The import in section 6 runs
  on the command line, which doesn't use this pool, so its limits don't apply there.)
- Keep the trailing `/` on each folder, or `/var/www/vs-connect` would also allow
  `/var/www/vs-connect-old`.
- Leave `access.log` unset (off), as in Debian's `www.conf` (see "Logs without secrets").
- `expose_php = off` stops PHP from sending `X-Powered-By: PHP/8.4.x`, which tells attackers
  exactly which version to look up. nginx's `fastcgi_hide_header X-Powered-By` already hides it,
  so this is a second layer. Without a separate pool, set `expose_php = Off` in
  `/etc/php/8.4/fpm/php.ini` instead (it affects every site on the server). It can't be set
  from the app: PHP only reads it from these files.
- Change `/var/www/vs-connect/` if the app lives elsewhere. Use the real folder, not a symlink.
- After deploying, load a few pages and check the PHP-FPM and app logs for `open_basedir`.

Point nginx's PHP block at the new socket (the `fastcgi_pass` line in the example):

```nginx
fastcgi_pass unix:/run/php/php8.4-fpm-vs-connect.sock;
```

Then check both configurations and reload:

```sh
sudo php-fpm8.4 -t                      # "configuration file /etc/php/8.4/fpm/php-fpm.conf test is successful"
sudo systemctl reload php8.4-fpm
sudo nginx -t && sudo systemctl reload nginx
```

**A dedicated system user (optional).** For more isolation, run the pool as its own user, so
the app's PHP can't touch files owned by `www-data` or other sites:

```sh
sudo adduser --system --group --no-create-home vs-connect
```

Set `user = vs-connect` and `group = vs-connect` in the pool (keep `listen.owner` and
`listen.group` as `www-data`, so nginx can still connect). Then give that user what PHP writes,
instead of `www-data` (section 2, "Permissions"):

```sh
sudo usermod -aG vs-connect <deploy-user>     # so composer and git can still write; sign out and in again
sudo chown -R vs-connect:vs-connect storage bootstrap/cache database
sudo chmod -R u+rwX,g+rwX,o-rwx storage bootstrap/cache database
sudo find storage bootstrap/cache database -type d -exec chmod g+s {} +
sudo chown <deploy-user>:vs-connect .env && sudo chmod 640 .env
```

`o-rwx` matters as much as the `.env` line: `php artisan config:cache` copies every `.env` value
(including `APP_KEY` and the mail password) into `bootstrap/cache/config.php`, and the SQLite file
holds all the app's data. Without it, both are readable by every user on the server. nginx needs
none of these folders; it only serves `public/`. The group step lets your deploy user keep
running `composer install`, which writes `bootstrap/cache/packages.php` and reads `database/`;
`g+s` keeps new files in the `vs-connect` group.

The rest of the app (code, `vendor/`, `public/`) stays owned by your deploy user, so PHP can read
the code but not change it. Run `artisan` commands that write (migrate, cache) as the pool's user,
for example `sudo -u vs-connect php artisan migrate --force`. Files your deploy user creates in
these folders are readable but not writable by the pool, so if a log or cache file ends up owned
by your deploy user (for example `storage/logs/laravel.log`), run the `chown` line again. Give the
other sites their own pool users too: any process running as `www-data` can reach the app's
socket.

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
- The **error log is not redacted.** When PHP-FPM fails (for example, when it is down or times
  out) or a request is too large (413), nginx writes the full request line and referrer there,
  so a working share link (`/o/<token>`) or reset link can end up in
  `/var/log/nginx/vs-connect.error.log`. Treat it as sensitive:
  - keep the files in `/var/log/nginx/` readable only by root, the web server and the `adm`
    group (Debian's default, `0640 www-data:adm`), and only add people to `adm` who may see
    share links;
  - keep it rotated (Debian's logrotate does this daily) and don't copy it to other systems
    without the same care;
  - if share links were logged and someone else may have seen the log, use **Rotate link**
    under "Shareable overseer link" on each affected department's edit page.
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
npm ci && npm run build        # or build on another computer and rsync public/build/ now (section 2)
php artisan config:cache && php artisan route:cache && php artisan view:cache
sudo systemctl reload php8.4-fpm   # reloads every pool, the app's own included
```

If you build the assets on another computer, keep this order: `git pull` and
`composer install` on the server, then the `rsync` of `public/build/` from a build of the same
commit, then re-cache and reload. See "Building the assets on another computer" in section 2.

## 8. Hardening checklist

- `APP_ENV=production` and `APP_DEBUG=false`
- HTTPS enforced: port 80 only redirects, `APP_URL` uses `https://`, `SESSION_SECURE_COOKIE=true`
- `SESSION_LIFETIME=20`: staff are signed out after 20 minutes without activity (with a
  warning two minutes before), so a desk computer left signed in doesn't stay open to the next
  person. 20 is the default; an older `.env` copied from `.env.example` may still say `120`.
  Change it and run `php artisan config:cache`.
- `SHARE_UNLOCK_LIFETIME=20`: an unlocked overseer share page asks for the passphrase again
  after 20 minutes without activity. It is separate from staff sign-in; 20 is the default.
- `CACHE_STORE` keeps its data between requests: `database` (the default) or `file`, never
  `array`. The sign-in, password and reset rate limits, and the equal-time wrong-password check,
  depend on it; `array` silently switches them off.
- `LOG_LEVEL=warning` and a real `MAIL_MAILER` (not `log`), so reset links never land in log files
- `.env` and the SQLite file live **outside** `public/` (they do by default) and are not
  web-accessible
- PHP doesn't announce its version: `php_admin_flag[expose_php] = off` in the pool (section 5)
- Only trusted people can read `/var/log/nginx/` (the error log may contain share links,
  section 5)
- nginx (section 5): the web root is `public/`, a catch-all `default_server` refuses unknown
  host names, and the access logs redact share-link and password-reset tokens
- nginx adds no second copy of the app's security headers (check with `curl -sI`)
- `APP_URL` must be the public https URL: the app builds every emailed and shown link from it
- Backups of `database/database.sqlite` and `.env`, protected (section 10)
- `ADMIN_PASSWORD` removed from `.env` after the first seed, and the first admin's password
  changed after the first sign-in ("First administrator" in section 2)

## 9. Two-factor sign-in

Users can turn on two-factor sign-in from their profile with an authenticator app, security
keys or passkeys, or both, plus recovery codes. These settings control it:

```ini
TWO_FACTOR_REQUIRED=admins     # who must set it up: admins (default), all, or off (optional for everyone)
TWO_FACTOR_NOTIFY=true         # email users when their two-factor sign-in changes
```

- **A mistyped `TWO_FACTOR_REQUIRED`** (anything but `admins`, `all` or `off`, in any case)
  requires two-factor sign-in for everyone and logs a warning naming the value. If every user
  is suddenly sent to set it up, check the value and `storage/logs`.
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

## 10. Backups

The whole app state is two files in the app's folder: the database,
`database/database.sqlite` (for example `/var/www/vs-connect/database/database.sqlite`), and
`.env`. Together they hold everything an attacker could want: volunteer details, password
hashes, two-factor secrets, and `APP_KEY`, which decrypts those secrets. Protect the copies as
well as the originals:

- **Copy the database with SQLite's backup command, not `cp`.** `cp` on a database that is in
  use can catch it half-written. Write the copies to a folder outside the app and outside the
  web root that only root can read, for example:

  ```sh
  sudo install -d -m 700 /var/backups/vs-connect
  backup=/var/backups/vs-connect/vs-connect-$(date +%F).sqlite
  sudo sqlite3 /var/www/vs-connect/database/database.sqlite ".backup '$backup'"
  sudo chmod 600 "$backup"
  ```

  `sqlite3` is the SQLite command-line tool (`sudo apt install sqlite3` if it's missing). Never
  put a backup under `public/`: anything there can be downloaded.
- **Keep the `.env` copy apart from the database copies** (another folder or medium), so one
  leaked copy doesn't hold both the data and the key. You only need a new `.env` copy when you
  change it.
- **`bootstrap/cache/config.php` holds the same secrets as `.env`**, including `APP_KEY`
  (`php artisan config:cache` writes it). Don't back up the app folder next to the database
  copies: treat that file like `.env`, or leave `bootstrap/cache/` out of folder backups.
- **Encrypt copies that leave the server**, for example
  `gpg --symmetric --cipher-algo AES256 vs-connect-2026-12-26.sqlite` (this writes
  `vs-connect-2026-12-26.sqlite.gpg`; keep the passphrase somewhere else, such as a password
  manager).
- **Don't keep copies forever.** They contain personal data. For example, delete local copies
  older than 30 days:
  `sudo find /var/backups/vs-connect -name '*.sqlite' -mtime +30 -delete`.
- **Check that a copy works** now and then:
  `sudo sqlite3 /var/backups/vs-connect/vs-connect-2026-12-26.sqlite 'PRAGMA integrity_check;'`
  prints `ok`.
