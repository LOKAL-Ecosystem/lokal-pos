# Lokal POS

A point of sale and management app for a café with several branches.

## What it does

- **Sell:** cashier screen, split payments, open bills, refunds and voids.
- **Cook:** kitchen screen with the order queue.
- **Stock:** recipes use up ingredients on every sale. Counts, adjustments and transfers between branches.
- **Buy:** suppliers, purchase orders, goods receipts, payments.
- **Money:** cash drawers, expenses, other income, cash flow, profit and loss.
- **People:** roles, shifts, attendance, customers and loyalty points.
- **See:** dashboard, product and branch analytics, exports (CSV, XLSX, PDF), notifications.

The screens are in Indonesian. Code and docs are in English.

## How it works

```
Browser (React)  ──  /api/v1  ──  Laravel API  ──  MySQL
```

- The React app and the API share one domain. Sign-in uses a session cookie.
- The server decides everything: prices, totals, stock and permissions. The app only shows them.
- Every user works in one or more **branches**. They cannot see other branches.
- A **role** (owner, admin, manager, cashier, barista) sets what a user may do.

### A sale, step by step

1. A cashier opens a cash drawer.
2. They build an order. The server prices it.
3. They take payment. The order is saved once, even if the button is pressed twice.
4. Stock goes down by the recipe.
5. The kitchen screen shows the order within a few seconds.
6. Reports include it at once.

## Requirements

PHP 8.4+, Composer, Node 22.22+, MySQL 8.

## Setup

1. Create two databases: `pos` (development) and `pos_test` (tests, wiped on every run).
2. Copy `.env.example` to `.env`. Set the database login.
3. Run:

```bash
composer setup
php artisan db:seed      # roles, and a local login
```

4. Start it:

```bash
composer dev
```

Open http://localhost:5173 and sign in with `owner@lokalpos.test` / `password`.

**Using Laravel Herd?** Copy `frontend/.env.example` to `frontend/.env.local`, set `VITE_API_PROXY=http://lokal-pos.test`, then run `npm run dev`.

Password emails are written to `storage/logs` on a local machine.

## Demo data

Fills an empty database with three cafés and a month of trading.

```bash
php artisan migrate:fresh --seed          # ERASES the database in .env
php artisan db:seed --class=DemoSeeder    # about 9 minutes
```

A faster, smaller run:

```bash
DEMO_DAYS=7 DEMO_SCALE=0.5 php artisan db:seed --class=DemoSeeder
```

All passwords are `password`:

| Login | Role |
|---|---|
| `owner@lokalpos.test` | Owner |
| `admin@lokalpos.test` | Admin |
| `manager.menteng@lokalpos.test` | Manager |
| `kasir1.menteng@lokalpos.test` | Cashier |
| `barista1.menteng@lokalpos.test` | Barista |

Swap `menteng` for `kemang` or `dago`. It only runs with `APP_ENV=local`.

## Folders

| Path | What is in it |
|---|---|
| `app/Domain/` | Business rules, one folder per area |
| `app/Http/` | Controllers, validation, JSON output |
| `routes/api.php` | All API routes |
| `database/` | Tables and seeders |
| `frontend/src/features/` | Screens, one folder per area |
| `frontend/src/lib/` | API client, money, alerts, motion |
| `tests/` | PHP tests |
| `frontend/e2e/` | Browser tests |
| `docs/` | Design and reference |

## Tests

```bash
composer ci:check                          # build, style, types, PHP tests
npm --prefix frontend run test:e2e         # browser tests
```

- Browser tests erase `pos_test`. Do not run both at once.
- They use ports 8765 and 5273, so `composer dev` can stay on.
- Windows uses Edge. Elsewhere, run `npx playwright install chromium` in `frontend/` once.

## Useful commands

| Command | Use |
|---|---|
| `php artisan lokal:install` | Create the business and owner on a real server |
| `php artisan access:sync` | Update roles after each deployment |
| `php artisan integrity:check` | Check that stock, points and payments add up |
| `php artisan api:docs` | Rebuild `docs/openapi.json` |
| `php artisan api:docs --check` | Fail if that file is out of date |
| `php artisan storage:link` | Make product images public |

## Load test

Needs the demo data. It writes sales, so it refuses the `pos` database.

```bash
DB_DATABASE=pos_test node scripts/loadtest.mjs --spawn=4 --duration=45
DB_DATABASE=pos_test php artisan integrity:check
```

To test running servers, add `--urls=http://host:port`. Use staging, never production.

## Going live

Follow [docs/08-deployment.md](docs/08-deployment.md). In short:

- Set working mail. New users get their password link by email.
- Run the scheduler every minute (`php artisan schedule:run`).
- Back up with `scripts/backup.sh`.

## More reading

- [How the API works](docs/05-api.md)
- [Business rules](docs/04-business-rules.md)
- [All documents](docs/README.md)
