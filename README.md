# Lokal POS

Multi-branch café POS and management system. Laravel REST API at the root, React app in `frontend/`.
The plan, design and roadmap are in [docs/](docs/README.md).

## Requirements

PHP 8.4+, Composer, Node 22.22+, MySQL 8.

## Setup

1. Create two databases: `pos` (development) and `pos_test` (tests, wiped on every run).
2. Copy `.env.example` to `.env` and set the database credentials.
3. Run:

```bash
composer setup
php artisan db:seed   # roles and permissions; locally also owner@lokalpos.test / password
```

### Demo data

To have something to look at, fill an **empty** local database with a business that has traded for a month:

```bash
php artisan migrate:fresh --seed          # wipes the database it is pointed at, so check .env first
php artisan db:seed --class=DemoSeeder    # about nine minutes
```

It builds three cafés (Menteng, Kemang, Dago) with an admin, a manager, two cashiers and two baristas each, a menu with recipes and modifiers, suppliers, stock, 30 customers and thirty days of trading: shifts and attendance, drawers opened and closed (some with a difference), sales paid several ways and open dine-in bills, kitchen steps, refunds, voids and cancellations, loyalty points, purchases with part payments, two stock transfers, counts and write-offs, expenses (approved, rejected and waiting) and other income. The last day stops at the present moment, so the kitchen queue and some drawers are still open.

It drives the application's own API with the clock set to when each thing would have happened, so stock, drawers, points and costs are consistent and the reports have real figures to show. The data is the same on every run. Every account uses the password `password`: `owner@lokalpos.test`, `admin@lokalpos.test`, `manager.menteng@lokalpos.test`, `kasir1.menteng@lokalpos.test`, `barista1.menteng@lokalpos.test` (and the same for `kemang` and `dago`).

`DEMO_DAYS` (1 to 120, default 30) sets how many days to build and `DEMO_SCALE` (default 1) how busy they are, e.g. `DEMO_DAYS=7 DEMO_SCALE=0.5 php artisan db:seed --class=DemoSeeder` takes about a minute. It only runs when `APP_ENV=local` and refuses a database that already has branches.

On a real server, create the business and its owner with `php artisan lokal:install` instead of the local account, and run `php artisan access:sync` after every deployment. Product images are served from `public/storage`: `composer setup` creates the link, otherwise run `php artisan storage:link`.

New accounts receive an emailed link to set their password, so production needs working mail settings.

Run Laravel's scheduler on the server (`php artisan schedule:run` every minute); it removes old notifications.

## Development

```bash
composer dev
```

Open http://localhost:5173. The dev server forwards `/api` and `/sanctum` to Laravel.
With Laravel Herd, copy `frontend/.env.example` to `frontend/.env.local`, set `VITE_API_PROXY=http://lokal-pos.test`, and run `npm --prefix frontend run dev`.

Password reset emails are written to `storage/logs` by default.

## Checks

```bash
composer ci:check   # frontend build, code style, static analysis, tests
```

Browser tests drive the real app against the real API:

```bash
npm --prefix frontend run test:e2e
```

They wipe and reseed `pos_test` (set `E2E_DB_DATABASE` for another name ending in `_test` or `_e2e`;
anything else is refused), so do not run them at the same time as the PHP tests. They use their own
ports (8765 and 5273), so `composer dev` can keep running. On Windows they use the installed Edge;
elsewhere run `npx playwright install chromium` in `frontend/` once.
