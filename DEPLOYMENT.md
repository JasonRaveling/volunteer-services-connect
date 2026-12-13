# Deployment

The app is a standard Laravel application that runs on a plain VPS with **nginx + PHP-FPM**
and a single-file **SQLite** database. No containers or external database server required.

## 1. Server requirements

- PHP 8.4 with the usual Laravel extensions (`pdo_sqlite`, `mbstring`, `xml`, `dom`, `curl`,
  `zip`, `gd`, `bcmath`, `intl`)
- Composer
- Node.js 20+ (to build front-end assets)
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

Key `.env` values for production:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://ivs.example.org
APP_KEY=                       # set by `php artisan key:generate`

DB_CONNECTION=sqlite           # uses database/database.sqlite

# First-admin seeding (optional — otherwise a random password is printed once)
ADMIN_EMAIL=admin@example.org
ADMIN_NAME="Administrator"
ADMIN_PASSWORD=                # set for unattended provisioning
```

## 4. Mail (SMTP)

Password resets (and any future email) need a working mailer. Point these at your SMTP
provider:

```ini
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.org
MAIL_PORT=587
MAIL_USERNAME=your-smtp-user
MAIL_PASSWORD=your-smtp-pass
MAIL_SCHEME=tls                # or `ssl` for port 465
MAIL_FROM_ADDRESS="noreply@example.org"
MAIL_FROM_NAME="${APP_NAME}"
```

Re-cache config after editing `.env` (`php artisan config:cache`), then send a test:

```sh
php artisan tinker --execute="Mail::raw('IVS test', fn(\$m) => \$m->to('you@example.org')->subject('Test'));"
```

## 5. nginx

Point the document root at `public/`:

```nginx
server {
    listen 80;
    server_name ivs.example.org;
    root /var/www/ivs/public;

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

Enable HTTPS with Let's Encrypt: `certbot --nginx -d ivs.example.org`.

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
- HTTPS enforced; `APP_URL` uses `https://`
- `.env` and the SQLite file live **outside** `public/` (they do by default) and are not
  web-accessible
- Back up `database/database.sqlite` and `.env` regularly — the entire app state lives in
  those two files
- Keep the first-admin password safe; change it after first login if it was auto-generated
