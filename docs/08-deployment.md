# 8. Deployment, Backup and Operations

This guide takes a server from nothing to a running Lokal POS, and says how to keep it safe.
Everything here was checked against the code in this repository. The two parts that could not be
run on the build machine (the nginx file and the Linux cron lines) are marked **not run here**.

## 8.1 What runs where

```
Browser ──HTTPS──> nginx ──┬── /            built React app (frontend/dist), any unknown path returns index.html
                           ├── /api/*       PHP-FPM → public/index.php
                           ├── /sanctum/*   PHP-FPM
                           ├── /up          PHP-FPM (health check)
                           └── /storage/*   storage/app/public (product pictures)
                                        PHP-FPM ──> MySQL 8
```

- **One domain for both the app and the API.** The app calls `/api/v1/...` with a relative path and
  relies on a session cookie, so it must be served from the same origin as the API. Do not put them on
  different domains; there is no CORS setup.
- **No queue worker and no WebSocket server are needed.** Nothing is queued today, and the kitchen
  screen polls every 5 seconds. `QUEUE_CONNECTION=database` stays in place so a worker can be added later.
- **A scheduler is needed** (section 8.6): it prunes old notifications and runs the nightly integrity check.

## 8.2 Requirements

| Item | Needs |
|---|---|
| PHP | 8.4 or newer, with the extensions `bcmath`, `dom`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `xml`, `zip`. `zip` is needed for Excel exports and `gd` for PDF exports. |
| Database | MySQL 8.0 or newer (row locking behaves differently elsewhere; tests run on MySQL for that reason). Use a dedicated database and a dedicated user that owns only that database. |
| Web server | nginx (or Apache) with PHP-FPM, and TLS. |
| Build tools | Composer 2, and Node 24 to build the app. Node is not needed to run it. |

## 8.3 Settings for production (`.env`)

Copy `.env.example` to `.env` and change at least these. Never commit `.env`.

| Setting | Value | Why |
|---|---|---|
| `APP_ENV` | `production` | Turns off the API reference at `/docs/api`, and the demo seeder refuses to run |
| `APP_DEBUG` | `false` | Debug pages leak settings and queries |
| `APP_KEY` | `php artisan key:generate` | Encrypts sessions and signed data. Losing it logs everyone out; keep it in the backup |
| `APP_URL`, `FRONTEND_URL` | `https://pos.example.com` (the same value) | Links in emails and the password reset address |
| `SANCTUM_STATEFUL_DOMAINS` | `pos.example.com` (host only, no scheme) | Without it, login returns 401 or 419 |
| `SESSION_SECURE_COOKIE` | `true` | Cookie only travels over HTTPS |
| `SESSION_DOMAIN` | leave empty | Cookie stays on the exact host |
| `DB_*` | the dedicated database and user | |
| `MAIL_*` | a real SMTP service | Password reset mail goes to the log until this is set |
| `LOG_STACK` | `daily` | The default `single` file grows forever |
| `LOG_LEVEL` | `warning` | `debug` writes every query-adjacent detail |

If TLS ends at a load balancer and not at nginx, Laravel must be told to trust it, otherwise it builds
`http://` links. Add `$middleware->trustProxies(at: '<balancer address>');` in `bootstrap/app.php`. This
repository does not set it, because the supported layout ends TLS at the server that runs PHP.

## 8.4 First installation

```bash
git clone https://github.com/LOKAL-Ecosystem/lokal-pos.git /var/www/lokal-pos
cd /var/www/lokal-pos
composer install --no-dev --optimize-autoloader
cp .env.example .env            # then edit it (8.3)
php artisan key:generate
php artisan migrate --force
php artisan access:sync          # creates the roles and permissions
php artisan lokal:install        # asks for the business name and the owner account
php artisan storage:link         # product pictures
php artisan optimize             # caches config, routes, events and views

npm --prefix frontend ci
npm --prefix frontend run build  # writes frontend/dist
```

Then give the web server write access to `storage/` and `bootstrap/cache/`, point nginx at
`frontend/dist` and `public/` (below), and sign in as the owner. Branches, employees, the menu and
stock are set up in the app. **Do not run the demo seeder in production**; it refuses to, and its
accounts all use the password `password`.

### nginx (not run here)

```nginx
server {
    listen 443 ssl http2;
    server_name pos.example.com;
    # ssl_certificate / ssl_certificate_key ...

    root /var/www/lokal-pos/frontend/dist;
    index index.html;
    client_max_body_size 8m;                 # receipts and pictures are 5 MB at most

    location / { try_files $uri /index.html; }

    location ~ ^/(api|sanctum|up)(/|$) {
        root /var/www/lokal-pos/public;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME /var/www/lokal-pos/public/index.php;
        fastcgi_param SCRIPT_NAME /index.php;
    }

    location /storage/ { alias /var/www/lokal-pos/storage/app/public/; }
    location ~ /\.(?!well-known) { deny all; }
}
```

Check it with `nginx -t`, then try: `curl -i https://pos.example.com/up` returns 200, and the
sign-in page loads at `/`.

## 8.5 Updating

Take a backup first (8.7). Migrations only add tables and columns, but a backup is what makes a bad
release undoable.

```bash
cd /var/www/lokal-pos
php artisan down
git pull --ff-only
composer install --no-dev --optimize-autoloader
npm --prefix frontend ci && npm --prefix frontend run build
php artisan migrate --force
php artisan access:sync          # adds roles and permissions that new releases introduce
php artisan optimize
sudo systemctl reload php8.4-fpm  # clears opcache
php artisan up
php artisan integrity:check       # must print only "ok"
```

**Rolling back:** do not use `migrate:rollback`. Put the previous code back (`git checkout <tag>`, then
`composer install` and the build), and only if a migration changed data, restore the backup taken before
the update (8.8).

## 8.6 Scheduler

Add one cron line for the user that runs the app (**not run here**):

```
* * * * * cd /var/www/lokal-pos && php artisan schedule:run >> /dev/null 2>&1
```

It runs `notifications:prune` daily, and `integrity:check` at 03:30 Jakarta time. When the check finds a
difference it writes a critical line to `storage/logs/laravel-*.log` ("The nightly integrity check
failed"). Watch for that line, or for any `critical` entry, with whatever alerting you have.

## 8.7 Backups

What must be backed up, because it cannot be rebuilt:

| What | Where | Notes |
|---|---|---|
| The database | MySQL | Every sale, stock movement, payment and account |
| Expense receipts | `storage/app/private` | Private: only served through the app, checked per branch |
| Product pictures | `storage/app/public` | |
| `.env` | app root | Holds `APP_KEY` and the database password |

`scripts/backup.sh` writes all four into a dated folder, with a checksum file, and removes folders
older than `KEEP_DAYS` (14 by default). It uses a consistent snapshot (`--single-transaction`), so the
till can keep selling, and it never puts the database password on a command line. It was run and the
archive verified on the build machine.

```
30 2 * * * BACKUP_DIR=/var/backups/lokal-pos KEEP_DAYS=14 /var/www/lokal-pos/scripts/backup.sh >> /var/log/lokal-backup.log 2>&1
```

Rules that matter more than the script:

1. **Keep a copy on another machine** (object storage, or another server). A backup on the same disk
   dies with the disk. The backup folder holds `.env`, so encrypt the copy or store it somewhere private.
2. Keep daily copies for 2 weeks, plus one a week for 2 months, plus one a month for a year; or longer if
   your accountant needs it.
3. For less than a day of loss on a failure, also turn on MySQL binary logging and keep the logs between
   dumps. Without it, you lose everything since the last night's dump.
4. **A backup you have not restored is a guess.** Do the drill below every quarter.

## 8.8 Restoring

Restoring replaces the live database, so stop selling first (`php artisan down`).

```bash
# 1. pick the backup and verify it
cd /var/backups/lokal-pos/20261212-023000 && sha256sum -c SHA256SUMS

# 2. restore the database (the user needs the database's own password)
mysql -u pos_user -p -e 'DROP DATABASE pos; CREATE DATABASE pos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;'
gzip -dc database.sql.gz | mysql -u pos_user -p pos

# 3. restore the files
tar -xzf files.tar.gz -C /var/www/lokal-pos/storage/app

# 4. restore .env only if the server itself was lost (it holds APP_KEY)
cp env.backup /var/www/lokal-pos/.env

# 5. bring it back and check the books
cd /var/www/lokal-pos && php artisan migrate --force && php artisan access:sync && php artisan optimize
php artisan integrity:check
php artisan up
```

### Restore drill (run quarterly, on a scratch database, never on the live one)

The drill was run on the build machine against a disposable copy with 88 paid orders, 472 stock
movements and 17 accounts: it was backed up, the database was wiped, and the dump was loaded back.
The order count, the total of all payments (6,671,846.00), the number of stock movements and the number
of accounts were identical, and `integrity:check` printed five `ok` lines. Repeat it with your own data:

1. Create an empty scratch database and point a copy of `.env` at it.
2. Load the latest dump into it (step 2 above, with the scratch name).
3. Run `php artisan integrity:check`, and compare the order count and the total of payments with the live system.
4. Open the receipt of a recent expense: it proves the files came back too.

## 8.9 Watching the system

| Check | How | Act when |
|---|---|---|
| Is it up | `GET /up` from an outside monitor | not 200 for 2 minutes |
| Do the books agree | the nightly check; or `php artisan integrity:check --json` | any `FAIL`, or a `critical` log line. Stop and look before the next sale; restore if it cannot be explained |
| Errors | `storage/logs/laravel-*.log` | `error` or `critical` |
| Disk | free space on the database volume and `storage/` | under 20 percent |
| Backups | the newest folder in the backup directory | older than a day |
| Accounts | the Users screen | leavers are switched off, not just forgotten; a switched-off account loses its session at once |

Sign-in attempts are rate limited by the framework (the response is 429); the same address is not
locked out forever. Password changes are limited to 6 per minute.

## 8.10 Capacity

Measured with `scripts/loadtest.mjs` on one laptop that also ran the load generator and MySQL: 21
virtual users (18 cashiers selling continuously, 3 managers reading reports) produced about 54
requests per second with no server errors, sale p95 near 700 ms, and 291 sales in 45 seconds. The
busiest real branch sells far slower than that: a few sales a minute. Treat these numbers as a
floor, not a promise, and repeat the run against your own staging copy before an opening:

```bash
DB_DATABASE=<scratch database> node scripts/loadtest.mjs --urls=https://staging.example.com --duration=60
```

Add `--p95-limit=800` to make the run fail when a sale or a read is slower than that.

## 8.11 Common problems

| Symptom | Cause and fix |
|---|---|
| Login says 419 or returns to the sign-in page | `SANCTUM_STATEFUL_DOMAINS` does not name the host the browser uses, or `SESSION_SECURE_COOKIE=true` on plain HTTP |
| White page after an update | The old app is cached by the browser, or `npm run build` was skipped |
| 500 right after `git pull` | `composer install` or `php artisan optimize` was skipped, or `storage/` is not writable |
| Excel or PDF export fails | PHP extension `zip` or `gd` is missing |
| Dates are a day off | The business timezone is wrong (Settings); the server clock itself is UTC and that is fine |
| Password reset emails never arrive | `MAIL_MAILER` is still `log`; read them in `storage/logs` until a real service is set |
| `integrity:check` fails | A write went wrong. Note the lines it prints, stop selling at the affected branch, and restore from the last good backup if the cause is not clear |
