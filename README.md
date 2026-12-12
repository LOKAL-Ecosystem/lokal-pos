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
