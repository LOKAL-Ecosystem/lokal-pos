# 10. Technical Specification (as built)

How the system is built and why, for the developers who will run and extend it. It describes the
delivered code. Earlier chapters hold the detail: architecture and layering [1](01-architecture.md),
modules [2](02-modules.md), database [3](03-database.md), rules [4](04-business-rules.md), API [5](05-api.md),
frontend [6](06-frontend.md), operations [8](08-deployment.md). This chapter ties them together and
records where the build departs from the first plan.

## 10.1 Stack

| Layer | Choice |
|---|---|
| Server | PHP 8.4+ (developed on 8.5), Laravel 13, MySQL 8 |
| Auth | Laravel Fortify (headless: login, logout, password reset) behind Sanctum cookie sessions; public registration is off |
| Access control | spatie/laravel-permission: 5 roles, 30 permissions; branch scope by query scope and route binding |
| Money | `DECIMAL` columns, `brick/math` in PHP, strings in JSON |
| Files for export | OpenSpout (CSV, XLSX), Dompdf (PDF) |
| Frontend | React 19, TypeScript (strict), Vite 8, React Router 8, TanStack Query 5, React Hook Form + Zod, Zustand, Tailwind CSS 4 + DaisyUI 5, hand-drawn SVG charts |
| Tests | Pest 5 (against MySQL), Playwright (browser), Pint, Larastan level 7 |
| CI | GitHub Actions: `composer ci:check` (build, style, static analysis, tests), then the browser tests |

## 10.2 Shape of the code

```
app/Domain/<Module>/   Models, Actions (one business operation, owns the DB transaction), Enums
                       Identity, Catalog, Inventory, Recipes, Sales, Purchasing, Finance,
                       Workforce, Customers, Notifications, Reporting
app/Http/              thin Controllers, Form Requests, API Resources, middleware
app/Support/           cross-cutting: Audit, Tenancy, Docs (OpenAPI), Integrity (books check)
database/seeders/      access roles; Demo/ drives the API to build 30 days of data
frontend/src/features/ one folder per module: screens, API hooks, schemas
```

Request path: route → middleware (session, active user) → controller → Form Request (validation and
permission) → Action → Eloquent → Resource. Controllers do not hold business rules.

Two ownership rules keep figures consistent: only the stock ledger writes stock balances and movements,
and only the `Reporting` query classes define financial figures, so the dashboard, the reports and the
exports cannot disagree (a test proves each report adds up to the sales summary).

## 10.3 Data

- 69 tables; the schema is in [3](03-database.md) and in `database/migrations`.
- Soft deletes only on records that can be hidden without damaging history (employees, the catalog, ingredients, suppliers, expense categories, customers). Sales, payments, stock movements and money records are never deleted.
- **Snapshots:** an order line stores the product name, variant name, category, price, discount and unit cost
  as they were, so later edits never rewrite history.
- **Ledgers:** stock movements and loyalty transactions are append-only; the running balance is kept beside them
  and the two are cross-checked.
- **Numbers:** order and receipt numbers come from a locked sequence per branch and day.
- **Time:** instants in UTC; each sale stores its local `business_date`; screens show the business timezone.

## 10.4 Correctness under concurrency

| Risk | Defence |
|---|---|
| Double submit or retry | `Idempotency-Key` header and an order `uuid`; unique keys in the database return the first result |
| Two people change one thing | Pessimistic row locks (`lockForUpdate`) inside the action's transaction, then a re-check of the state |
| A document posted twice | Unique index on (document type, id, ingredient, movement type, branch) for stock; unique `reference` per loyalty posting |
| Overlapping shifts, one open attendance per person | Lock the employee row, then check |
| Approving your own request | Checked in the action, not only in the screen |

These are exercised by tests that fire ten simultaneous requests at checkout, payment, void and refund,
approval, stock transfer, purchasing, loyalty and attendance. `scripts/loadtest.mjs` repeats the two most
important cases against real PHP workers.

## 10.5 Security model

- **Authentication:** session cookie with CSRF token (Sanctum, same origin). A switched-off account is turned
  away by middleware before any route lookup, and its sessions are deleted.
- **Authorization:** a permission check in every controller or Form Request, plus branch visibility on every
  query and route binding (a record from another branch is a 404, not a 403, so existence is not revealed).
  `AuthorizationSweepTest` walks every route as a guest, a switched-off user, an owner of another business, a user
  with no permissions and a manager of another branch, and fails if a route lets any of them in. The
  deliberate exceptions are written in the test with a reason.
- **Frontend checks are convenience only.** Every restriction is enforced again on the server.
- **Uploads:** type and size validated; stored under random names; receipts on a private disk and served only
  through a route that checks the branch and permission.
- **Exports:** values that start with `=`, `+`, `-` or `@` are neutralized so a product name cannot become a spreadsheet formula.
- **Secrets:** `.env` is never committed; the backup keeps a copy for restore.
- **Known limit:** roles are global to an installation, so one installation serves one business.

## 10.6 API

- Base `/api/v1`; JSON; a decimal is always a string.
- Errors: `{ message, code, errors? }` with a stable `code` (`unauthenticated`, `forbidden`, `not_found`, `conflict`,
  `validation_failed`, ...). Validation messages are in Indonesian.
- **Reference:** `docs/openapi.json` (OpenAPI 3.1) is generated from the routes and Form Requests by
  `php artisan api:docs`; `php artisan api:docs --check` and a test fail when it is stale. `/docs/api` renders it
  in development. It does not yet describe response bodies or the permission each route needs ([5](05-api.md) does).

## 10.7 Reports

Dashboard, reports, analytics and exports share query classes (`SalesSummary`, `SalesTrend`, `PeakHours`,
`CashFlow`, `ProfitLoss`, `Analytics`). `SalesSummary::headline()` and `ProfitLoss::gross()` give the light
versions used when comparing branches, which cut that screen from 95 queries to 20. A sale counts on its business
date; an expense or income on its own date; a supplier payment on the day it was paid; a refund on its own date.

## 10.8 Quality evidence

| Check | Result |
|---|---|
| Server tests | 216, including the endpoint sweep, report reconciliation, concurrency and the demo-data builder |
| Browser tests | 109 across all screens, with a phone-width check on the main ones |
| Static analysis | Larastan level 7, no errors; TypeScript strict |
| Query profile (30 days, ~3,200 orders) | every read endpoint under 200 ms; no query run in a loop |
| Load test (see [8.10](08-deployment.md)) | 54 requests/s on one laptop, no server errors; duplicates collapsed to one order and one payment |
| Books check | `integrity:check` ok after the load test and after a restore |
| Restore drill | 88 orders, all payments, 472 stock movements and 17 accounts identical after restore |

## 10.9 Departures from the first plan

| Plan ([1](01-architecture.md)) | Built |
|---|---|
| Laravel Reverb WebSocket for live updates | Polling: kitchen every 5 s, notifications every 30 s. Nothing else needed to run; Reverb can be added behind the same hooks |
| Queue worker for exports, notifications, webhooks | No queue is used. Exports are built on request; notifications are written after the transaction commits |
| `Money`, `Quantity`, `Idempotency` helpers under `Support/` | Money uses `brick/math` directly; idempotency lives in each action with unique keys |
| Recharts | SVG charts drawn in the app |
| Payment gateway webhooks (step 6e) | Not built; payments are recorded by the cashier |
| Settings screen for business constants | Constants are in code (see [9.7](09-prd.md)) |

## 10.10 Where to extend

| To add | Start in |
|---|---|
| A payment provider | `Domain/Sales/Actions/PayOrder` and `SettleOrder`; keep payment `status` and a unique provider event id; verify the webhook signature; add a queue worker |
| Real-time kitchen | Broadcast an event from `KitchenController` actions; swap `refetchInterval` in `features/kitchen/api.ts` for a channel subscription |
| A setting that is now a constant | `LoyaltyLedger`, `ExpenseWorkflow::MANAGER_LIMIT`, `AttendanceWorkflow::EARLY_WINDOW_HOURS`: move to `organizations`/`branches` settings and `SettingsRequest` |
| A report | A query class in `Domain/Reporting`, a controller beside `AnalyticsController`, a `ReportSheets` entry for the export, and a test that it adds up to the sales summary |
| A route | Add it, run `php artisan api:docs`, and let `AuthorizationSweepTest` tell you if a permission check is missing |
