# 5. API

This page explains how to use the API. For every field of every request, see [openapi.json](openapi.json). In development it is also a web page at `/docs/api`.

## 5.1 Basics

- Base path: `/api/v1`
- Format: JSON
- Money and quantities are **strings** (`"25000"`), never floats.
- `{b}` is a branch id. You must have access to that branch.

## 5.2 Signing in

The API uses a session cookie, not a token.

1. `GET /sanctum/csrf-cookie`
2. `POST /api/v1/auth/login` with `{"email": "...", "password": "..."}`
3. Send the cookies on every later request.

On every `POST`, `PUT`, `PATCH` and `DELETE`:

- Send the `XSRF-TOKEN` cookie back in an `X-XSRF-TOKEN` header (URL-decoded).
- The request must come from a domain in `SANCTUM_STATEFUL_DOMAINS`. A browser does this itself. A script must send `Origin`.

Always send `Accept: application/json`.

Login allows 5 tries a minute. `GET /me` returns the user, their permissions and their branches.

A working client is in `scripts/loadtest.mjs`.

## 5.3 Answers

One record:

```json
{ "data": { "id": 1 } }
```

A list has `data` and `meta`:

```json
{ "data": [], "meta": { "current_page": 1, "last_page": 1, "per_page": 20, "total": 0 } }
```

Use `?page=2&per_page=50` (at most 100). Some lists also take `search` or `status`.

An error:

```json
{ "message": "...", "code": "validation_failed", "errors": { "quantity": ["..."] } }
```

| Status | Meaning |
|---|---|
| 401 | Not signed in, or the account is off |
| 403 | No permission |
| 404 | Not found, or it belongs to another branch |
| 409 | The record changed state. Reload it |
| 419 | CSRF token missing or old |
| 422 | Invalid input. See `errors` |
| 429 | Too many requests |

## 5.4 Safe retries

Requests marked **†** need an `Idempotency-Key` header. Use a new random value for each action.

If the network drops, send the **same** key again. The action happens only once.

## 5.5 Who may do what

The **Needs** column below names a permission.

| Permission | Owner | Admin | Manager | Cashier | Barista |
|---|:-:|:-:|:-:|:-:|:-:|
| `kitchen.operate`, `attendance.clock` | ✓ | ✓ | ✓ | ✓ | ✓ |
| `sales.operate`, `cash.operate`, `customers.operate` | ✓ | ✓ | ✓ | ✓ | |
| `sales.manage`, `sales.reverse`, `sales.discount`, `cash.manage` | ✓ | ✓ | ✓ | | |
| `inventory.view`, `inventory.manage`, `inventory.approve`, `purchasing.manage` | ✓ | ✓ | ✓ | | |
| `expenses.manage`, `expenses.approve`, `income.manage`, `reports.view` | ✓ | ✓ | ✓ | | |
| `employees.view`, `employees.manage`, `users.manage`, `shifts.manage` | ✓ | ✓ | ✓ | | |
| `customers.manage`, `catalog.branch_pricing` | ✓ | ✓ | ✓ | | |
| `catalog.manage`, `loyalty.manage`, `branches.update`, `activity_logs.view` | ✓ | ✓ | | | |
| `branches.create`, `roles.manage`, `settings.manage` | ✓ | | | | |

These are the starting values. The owner can change them.

## 5.6 Accounts and setup

| Request | Does | Needs |
|---|---|---|
| `POST /auth/login`, `/auth/logout` | Sign in and out | |
| `POST /auth/forgot-password`, `/auth/reset-password` | Reset a password | |
| `GET /me`, `PATCH /me`, `PUT /me/password` | Own profile | signed in |
| `GET /branches` | Your branches | signed in |
| `POST /branches` | Add a branch | `branches.create` |
| `PATCH /branches/{id}` | Edit a branch | `branches.update` |
| `GET`, `POST`, `PATCH`, `DELETE /employees` | Staff | `employees.view`, `employees.manage` |
| `PUT /employees/{id}/branches` | Where someone works | `employees.manage` |
| `GET`, `POST`, `PATCH /users` | Accounts. The password link is emailed | `users.manage` |
| `POST /users/{id}/activate`, `/deactivate` | Turn an account on or off | `users.manage` |
| `GET /roles` | Roles and permissions | `users.manage` or `roles.manage` |
| `PUT /roles/{role}/permissions` | Change a role | `roles.manage` |
| `GET /settings` | Business settings | signed in |
| `PUT /settings` | Change them | `settings.manage` |
| `GET /activity-logs` | Who changed what | `activity_logs.view` |

## 5.7 Menu and stock

| Request | Does | Needs |
|---|---|---|
| `/categories`, `/products`, `/modifier-groups` | Manage the menu | `catalog.manage` |
| `GET /ingredients` | List ingredients | `catalog.manage` or `inventory.view` |
| `POST`, `PATCH`, `DELETE /ingredients` | Change them | `catalog.manage` |
| `GET /units` | Units | signed in |
| `POST`, `DELETE /products/{id}/image` | Product picture | `catalog.manage` |
| `PUT /variants/{id}/recipe`, `/modifiers/{id}/recipe` | Set a recipe | `catalog.manage` |
| `GET /products/{id}/recipes`, `/modifier-groups/{id}/recipes` | Read recipes and cost | `catalog.manage` |
| `GET /branches/{b}/catalog` | The branch's selling menu | branch access |
| `PUT /branches/{b}/catalog/{variant}` | Branch price or availability | `catalog.branch_pricing` |
| `GET /branches/{b}/inventory`, `/stock-movements` | Stock and its history | `inventory.view` |
| `PUT /branches/{b}/inventory/{ingredient}` | Minimum stock | `inventory.manage` |
| `POST /branches/{b}/stock-entries` † | Stock in, out, waste, expired | `inventory.manage` |
| `/branches/{b}/stock-adjustments` | Correct stock. `/{id}/approve`, `/reject` | `inventory.view`; decide: `inventory.approve` |
| `/branches/{b}/stock-opnames` | Stock count. `/{id}/items`, `/submit`, `/cancel`, `/approve` | `inventory.manage`; approve: `inventory.approve` |
| `/branches/{b}/stock-transfers` | Move stock between branches | see below |

When you save a product or modifier group, send the **whole** list of variants or modifiers. Rows you leave out are removed.

**Transfers.** Branch B asks branch A for stock.

1. B: `POST /branches/{B}/stock-transfers` with `from_branch_id` = A.
2. A: `/{id}/approve` or `/reject` (`inventory.approve`).
3. A: `/{id}/ship` (`inventory.manage`). Stock leaves A.
4. B: `/{id}/receive` (`inventory.manage`). Stock arrives at B.

`GET /branches/{b}/stock-transfers/sources` lists branches to ask.

## 5.8 Selling

| Request | Does | Needs |
|---|---|---|
| `GET /branches/{b}/cash-registers` | Tills | `cash.operate` |
| `POST`, `PUT …/cash-registers` | Set up tills | `cash.manage` |
| `GET /branches/{b}/cash-sessions`, `/current`, `/{id}` | Drawer sessions | `cash.operate` |
| `POST …/cash-sessions/open`, `/{id}/close` | Open and close a drawer | `cash.operate` |
| `POST …/cash-sessions/{id}/movements` † | Cash in or out | `cash.operate` |
| `GET /branches/{b}/tables` | Tables | `sales.operate` |
| `POST`, `PUT …/tables` | Set up tables | `sales.manage` |
| `POST /branches/{b}/orders/quote` | Price a cart. Saves nothing | `sales.operate` |
| `POST /branches/{b}/orders` † | Create an order, paid or open | `sales.operate` |
| `GET /branches/{b}/orders`, `/{id}` | Open bills and history | `sales.operate` |
| `POST …/orders/{id}/items` † | Add to an open bill | `sales.operate` |
| `POST …/orders/{id}/items/{item}/remove` † | Take off an open bill | `sales.manage` |
| `POST …/orders/{id}/payments` † | Pay an open bill | `sales.operate` |
| `POST …/orders/{id}/cancel` † | Cancel an unpaid order | `sales.manage` |
| `POST …/orders/{id}/refunds` † | Void or refund | `sales.operate` |
| `GET /branches/{b}/refunds` | Waiting refunds | `sales.reverse` |
| `POST …/refunds/{id}/approve`, `/reject` | Decide | `sales.reverse` |
| `POST …/orders/{id}/receipt` | Receipt. Each call is logged | `sales.operate` |
| `GET /branches/{b}/kitchen/orders` | Kitchen queue | `kitchen.operate` |
| `PATCH …/kitchen/orders/{id}/status`, `/priority` | Move an order, mark it urgent | `kitchen.operate` |

Order list filters: `state` (`open`, `paid`, `refunded`, `voided`, `cancelled`, `all`), `date_from`, `date_to`, `search`.

A refund by someone without `sales.reverse` becomes a request. Someone who has it must approve.

### Create an order

`POST /api/v1/branches/1/orders` with `Idempotency-Key: <random>`

```json
{
    "uuid": "0b7c2a1e-5f4d-4c57-9a2b-0f9e6d1c2a11",
    "type": "takeaway",
    "items": [{ "variant_id": 3, "quantity": 2, "modifier_ids": [] }],
    "payments": [{ "method": "cash", "tendered": "100000" }]
}
```

- `type`: `dine_in`, `takeaway`, `pickup`
- `method`: `cash`, `qris`, `bank_transfer`, `card`, `ewallet`
- Cash takes `tendered` and covers what is left. Other methods take `amount`.
- Leave out `payments` to open a bill.
- Optional: `customer_id`, `redeem_points`, `discount`, `notes`, `customer_name`, `dining_table_id`, `expected_total`.
- The server sets all prices. If `expected_total` differs, the order is refused.
- Taking payment needs an open cash drawer.

## 5.9 Buying, money and people

| Request | Does | Needs |
|---|---|---|
| `/suppliers` | Suppliers | `purchasing.manage` |
| `/branches/{b}/purchase-orders` | Draft orders. `/{id}/submit`, `/cancel` | `purchasing.manage` |
| `POST …/purchase-orders/{id}/receipts` †, `/payments` † | Goods in, money out | `purchasing.manage` |
| `GET /expense-categories` | List kinds of spending | `expenses.manage` |
| `POST`, `PUT`, `DELETE /expense-categories` | Change them | `catalog.manage` |
| `/branches/{b}/expenses` (create †) | Record spending | `expenses.manage` |
| `POST …/expenses/{id}/approve`, `/reject` | Decide | `expenses.approve` |
| `…/expenses/{id}/attachments` | Receipt files (jpg, png, webp, pdf; 5 MB; 5 files) | `expenses.manage` |
| `/branches/{b}/incomes` (create †) | Other income | `income.manage` |
| `GET /branches/{b}/shifts` | Shift plan. Staff see their own | `shifts.manage` or `attendance.clock` |
| `POST`, `PUT`, `DELETE …/shifts`, `GET …/shifts/staff` | Plan shifts | `shifts.manage` |
| `GET /branches/{b}/attendance`, `/mine` | Attendance | `attendance.clock` |
| `POST …/attendance/clock-in`, `/clock-out` | Start and end work | `attendance.clock` |
| `PUT …/attendance/{id}` | Fix a record. Needs a `reason` | `shifts.manage` |
| `GET`, `POST /customers` | Find and register | `customers.operate` |
| `PUT`, `DELETE /customers/{id}`, `GET …/orders`, `/loyalty` | Edit and history | `customers.manage` |
| `POST /customers/{id}/loyalty-adjustments` † | Add or take points | `customers.manage` |
| `GET /membership-levels` | Levels | `customers.manage` |
| `PUT /membership-levels/{id}` | Change a level | `loyalty.manage` |

A manager may approve expenses only up to a limit, and never their own.

## 5.10 Reports and notices

Reports need `reports.view`. They take `date_from`, `date_to` and `branch_ids[]`. You only ever get your own branches.

| Request | Shows |
|---|---|
| `GET /dashboard/summary` | Sales totals, top products, payment methods, branches |
| `GET /dashboard/sales-trend` | Sales for each day |
| `GET /dashboard/peak-hours` | Sales for each hour |
| `GET /reports/cash-flow` | Money in and out |
| `GET /reports/profit-loss` | Profit and loss |
| `GET /analytics/products`, `/categories`, `/branches` | Margin and growth |
| `GET /reports/{type}/export?format=` | A file: `csv`, `xlsx` or `pdf` |

Export `type`: `sales-summary`, `sales-trend`, `cash-flow`, `profit-loss`, `product-margin`, `category-margin`, `branch-comparison`.

Notifications are for the signed-in user:

| Request | Does |
|---|---|
| `GET /notifications` | List. `?unread=1` for unread only |
| `POST /notifications/{id}/read`, `/read-all` | Mark as read |

## 5.11 Adding a route

1. Add it in `routes/api.php`.
2. Validate with a Form Request and check the permission.
3. Run `php artisan api:docs`.
4. Run the tests. One fails if a route has no permission check or the file is old.
