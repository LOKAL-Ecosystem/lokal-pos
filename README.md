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

## API reference

`docs/openapi.json` describes every route (OpenAPI 3.1), built from the route table and the Form Requests. While developing, http://localhost:8000/docs/api (your Laravel URL) shows it as a page; it returns 404 in production. After adding or changing a route or its validation rules:

```bash
php artisan api:docs          # rewrite docs/openapi.json
php artisan api:docs --check  # fail if it is out of date (a test does this too)
```

## Load test and integrity check

`scripts/loadtest.mjs` signs in as the demo cashiers and managers and keeps them selling and reading reports against several PHP workers. Before the run it sends one order ten times at once, and ten different payments at one bill, and checks that exactly one order and one payment result. It needs Node 20+ and the demo data, and it writes sales, so it refuses the `pos` database:

```bash
DB_DATABASE=pos_test node scripts/loadtest.mjs --spawn=4 --duration=45 --cashiers-per-branch=6
DB_DATABASE=pos_test php artisan integrity:check
```

`--urls=http://host:port,...` points it at servers that are already running (use a staging copy, never production data); `--p95-limit=800` makes it fail when a sale or read is slower.

`integrity:check` verifies that every running balance agrees with the ledger behind it: stock against stock movements, loyalty points against the points ledger, and paid orders against their payments. It exits non-zero on any difference, so it also works as a health check after a restore or a bad deploy.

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
