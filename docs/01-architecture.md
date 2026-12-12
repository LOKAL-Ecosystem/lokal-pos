# 1. System Architecture

## 1.1 Starting point (before step 1a)

| Item | Found | Spec asks for |
|---|---|---|
| Framework | Laravel 13.46, PHP 8.5 (Herd) | Laravel, PHP 8.4+ |
| Frontend | Inertia 3 + React 19, inside `resources/js` | Separate React SPA over a REST API |
| UI kit | shadcn/Radix | DaisyUI v5 |
| Auth | Fortify (+ passkeys, 2FA) | Sanctum |
| Database | MySQL 8 service running, database `pos`, not yet migrated | MySQL 8+ |
| Version control | No git repository | not specified |

The scaffold is an untouched starter kit, so converting it now costs little.

## 1.2 Target architecture

> This is the plan that was approved. Where the build differs (polling instead of Reverb, no queue worker, SVG charts, no payment gateway yet) see [10.9](10-technical-specification.md).

```mermaid
flowchart LR
  subgraph Browser
    SPA["React SPA<br/>back office, POS, kitchen display"]
  end
  subgraph Server
    API["Laravel REST API /api/v1"]
    WS["Laravel Reverb (WebSocket)"]
    Q["Queue worker<br/>exports, notifications, webhooks"]
    DB[("MySQL 8")]
    FS["File storage<br/>product images, attachments, exports"]
  end
  GW["Payment gateway (phase 6)"]

  SPA -- "HTTPS, Sanctum session cookie" --> API
  SPA <-- "order events" --> WS
  API --> DB
  API --> FS
  API --> Q
  API --> WS
  Q --> DB
  GW -- "signed webhook" --> API
```

## 1.3 Repository layout

Laravel stays at the root (the Herd site keeps working); the SPA lives in `frontend/`.

```
lokal-pos/
├─ app/ config/ database/ routes/ tests/    Laravel API
├─ frontend/                                React SPA with its own package.json
└─ docs/
```

Removed from the starter kit: Inertia, Wayfinder, `resources/js`, shadcn/Radix, passkeys, the root `package.json`.
Kept: Fortify in headless mode (login, logout, password reset) behind Sanctum cookie authentication. Public registration is disabled.

Development: Vite proxies `/api` and `/sanctum` to Laravel, so the browser sees one origin and needs no CORS setup. Production: the web server serves the built SPA and forwards `/api`, `/sanctum` and the WebSocket path.

## 1.4 Backend layering

```
Route → Middleware (auth, active user, branch access)
      → Controller (thin)
      → Form Request (validation + policy check)
      → Action (one business operation, owns the DB transaction)
      → Domain service (pricing, stock ledger, numbering)
      → Eloquent model
      → API Resource
```

```
app/
├─ Domain/
│  ├─ Identity/     Organization, Branch, User, Employee
│  ├─ Catalog/      Category, Product, Variant, Modifier, Recipe
│  ├─ Inventory/    Ingredient, StockLedger, Adjustment, Opname, Transfer
│  ├─ Sales/        Order, Payment, Refund, PricingCalculator
│  ├─ Purchasing/   Supplier, PurchaseOrder, GoodsReceipt
│  ├─ Finance/      Expense, Income, ProfitAndLoss
│  ├─ Workforce/    Shift, Attendance, CashSession
│  ├─ Customers/    Customer, Loyalty
│  └─ Reporting/    query objects shared by dashboard, reports, exports
│     (each: Models/ Actions/ Services/ Enums/ Events/ Policies/)
├─ Http/            Controllers/Api/V1, Requests, Resources, Middleware
└─ Support/         Money, Quantity, DocumentNumber, Idempotency
```

No repository layer: Eloquent already fills that role, and report queries live in dedicated query classes.

Two rules keep the system consistent:
- Only `StockLedger` writes to `branch_inventories` and `stock_movements`.
- Only the `Reporting` query classes define financial figures, so dashboard, reports and exports cannot disagree.

## 1.5 Cross-cutting concerns

| Concern | Approach |
|---|---|
| Branch isolation | One `visibleTo` query scope per model, used by lists and by route bindings (anything outside it is a 404), plus policies; tested per endpoint |
| Permissions | `spatie/laravel-permission`; one role per user, branch access from `employee_branches` |
| Money | `DECIMAL` in MySQL, `brick/math` in PHP, strings in JSON; never floats |
| Time | Stored in UTC; displayed in the organization timezone (branch may override); each sale also stores its local `business_date` |
| Errors | One JSON shape: `{ message, code, errors }` with stable machine codes |
| Idempotency | `Idempotency-Key` header on checkout, payment, refund, stock posting |
| Audit | `activity_logs` written by actions: actor, branch, subject, before/after, IP |
| Real time | Reverb broadcasting per branch channel; polling fallback |
| Files | Type and size validation, random names, private disk for attachments |
| Tests | Pest against a separate MySQL database, because row locking differs in SQLite |
