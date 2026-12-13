# Deployment

The app is a standard Laravel application that runs on a plain VPS with **nginx + PHP-FPM**
and a single-file **SQLite** database. No containers or external database server required.

## 1. Server requirements

- PHP 8.4 with the usual Laravel extensions (`pdo_sqlite`, `mbstring`, `xml`, `dom`, `curl`,
  `zip`, `gd`, `bcmath`, `intl`)
- Composer
- Node.js 20.19+ or 22.12+ (to build front-end assets; required by Vite 8 and laravel-vite-plugin 3)
- nginx and PHP-FPM
- SQLite 3

## 2. First deploy

```sh
# As the deploy user, in your web root (e.g. /var/www/ivs):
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
(each line says why):

```ini
APP_ENV=production             # turns on production behaviour (and forces https:// URLs, see below)
APP_DEBUG=false                # never show stack traces: they reveal code, paths and .env values
APP_URL=https://ivs.example.org  # used for links in emails (password resets); must be https
APP_KEY=                       # set by `php artisan key:generate`; encrypts sessions and cookies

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
php artisan tinker --execute="Mail::raw('IVS test', fn(\$m) => \$m->to('you@example.org')->subject('Test'));"
```

## 5. nginx

Point the document root at `public/`. Plain HTTP only redirects to HTTPS; the app is served
over TLS only.

nginx won't start if a config points at a certificate that doesn't exist yet. On a first
deploy, do it in this order:

1. Put only the first (`listen 80`) server block below in place and reload nginx:
   `sudo nginx -t && sudo systemctl reload nginx`.
2. Get the certificate with Let's Encrypt, using the ACME challenge path that block serves:
   `sudo certbot certonly --webroot -w /var/www/ivs/public -d ivs.example.org`.
3. Add the second (`listen 443`) server block and reload nginx again.

Renewals then work unattended through the same challenge path.

```nginx
# Redirect every plain-HTTP request to HTTPS.
server {
    listen 80;
    listen [::]:80;
    server_name ivs.example.org;

    location /.well-known/acme-challenge/ {
        root /var/www/ivs/public;   # lets certbot renew certificates over HTTP
    }

    location / {
        return 301 https://$host$request_uri;
    }
}

server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;
    server_name ivs.example.org;
    root /var/www/ivs/public;

    ssl_certificate     /etc/letsencrypt/live/ivs.example.org/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/ivs.example.org/privkey.pem;

    # Security headers (HSTS, CSP, etc.) are added by a later task; see the hardening checklist.

    index index.php;
    charset utf-8;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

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
- Back up `database/database.sqlite` and `.env` regularly — the entire app state lives in
  those two files
- Keep the first-admin password safe; change it after first login if it was auto-generated
