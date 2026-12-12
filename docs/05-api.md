# 5. API Structure

Base path `/api/v1`. `{b}` = branch id; these routes require access to that branch. `CRUD` = list, create, show, update, delete (soft delete or deactivate).

## 5.1 Conventions

- Lists: `?page=&per_page=&sort=-created_at&search=&filter[status]=`
- Success: `{ data, meta, links }`. Error: `{ message, code, errors }`.
- Money and quantities are strings.
- `†` requires `Idempotency-Key`.
- Status codes: 401 unauthenticated, 403 forbidden, 404 also for other branches' records, 409 state conflict, 422 validation, 429 rate limited.

## 5.2 Auth and administration

| Endpoint | Purpose |
|---|---|
| `GET /sanctum/csrf-cookie` | CSRF cookie |
| `POST /auth/login`, `/auth/logout` | Session |
| `POST /auth/forgot-password`, `/auth/reset-password` | Recovery |
| `GET /me` | User, permissions, accessible branches |
| `PATCH /me`, `PUT /me/password` | Profile |
| `GET, POST, PATCH /branches` | Branches; deactivated, never deleted |
| `CRUD /employees`, `PUT /employees/{id}/branches` | Employees |
| `GET, POST, PATCH /users`, `POST /users/{id}/activate`, `/deactivate` | Accounts; created from an employee, password set by emailed link |
| `GET /roles`, `PUT /roles/{role}/permissions` | RBAC |
| `GET, PUT /settings` | Business settings |
| `GET /activity-logs` | Audit trail |

## 5.3 Catalog and inventory

| Endpoint | Purpose |
|---|---|
| `CRUD /categories`, `/products`, `/modifier-groups`, `/ingredients` | Central master data |
| `GET /units` | Units |
| `POST`, `DELETE /products/{id}/image` | Upload |
| `POST`, `PUT /products` | Carry the full list of `variants` and `modifier_group_ids`; modifier groups likewise carry their `modifiers`. Rows left out are soft deleted, so one request is one transaction |
| `PUT /variants/{id}/recipe`, `/modifiers/{id}/recipe` | Replace a recipe; an empty list removes it |
| `GET /products/{id}/recipes?branch_id=`, `/modifier-groups/{id}/recipes` | Recipes; the product view adds theoretical cost and margin |
| `GET /branches/{b}/catalog` | POS menu: resolved price and availability |
| `PUT /branches/{b}/catalog/{variant}` | Branch override |
| `GET /branches/{b}/inventory` | Stock, value, low-stock flags |
| `PUT /branches/{b}/inventory/{ingredient}` | Minimum stock |
| `GET /branches/{b}/stock-movements` | Ledger |
| `POST /branches/{b}/stock-entries` † | Stock in, out, waste, expired |
| `/branches/{b}/stock-adjustments` + `/{id}/approve`, `/reject` | Adjustments |
| `/branches/{b}/stock-opnames` + `/{id}/items`, `/submit`, `/approve`, `/cancel` | Opname |
| `/branches/{b}/stock-transfers` (`GET`, `POST`), `/{id}`, `/{id}/approve`, `/reject`, `/ship`, `/receive`, `/sources` | Transfers, under the branch whose screen it is: `POST` asks for stock *into* `{b}` from `from_branch_id`; approve, reject and ship are for the sending branch, receive for the receiving one; a list shows both directions |

## 5.4 Sales and operations

| Endpoint | Purpose |
|---|---|
| `GET, POST /branches/{b}/cash-registers`, `PUT /{id}` | Registers |
| `GET /branches/{b}/cash-sessions`, `/current`, `/{id}` | History, own open session, detail with totals and movements |
| `POST /branches/{b}/cash-sessions/open`, `/{id}/close` | Open and reconcile |
| `POST /branches/{b}/cash-sessions/{id}/movements` † | Pay in or out |
| `GET, POST /branches/{b}/tables`, `PUT /{id}` | Tables, with their count of open bills; deactivated, never deleted |
| `POST /branches/{b}/orders/quote` | Calculate totals without saving |
| `POST /branches/{b}/orders` † | Create order, optionally with payments (one-step checkout) |
| `GET /branches/{b}/orders/{id}` | One order |
| `GET /branches/{b}/orders?state=open\|paid\|refunded\|voided\|cancelled\|all` | Open bills and history; also `date_from`, `date_to`, `search` |
| `POST /branches/{b}/orders/{id}/items` †, `/items/{item}/remove` † | Add to or take off an open bill |
| `POST /branches/{b}/orders/{id}/payments` † | Pay an open bill (split supported) |
| `POST /branches/{b}/orders/{id}/cancel` † | Cancel an unpaid order (`reason`, `wasted`) |
| `POST /branches/{b}/orders/{id}/refunds` † | Void or refund (`type`); performed at once by `sales.reverse`, otherwise a request |
| `GET /branches/{b}/refunds`, `POST /branches/{b}/refunds/{id}/approve`, `/reject` | Pending requests and the decision on them |
| `POST /branches/{b}/orders/{id}/receipt` | Receipt data; each call is one print and is logged |
| `GET /branches/{b}/kitchen/orders` | Queue, with the server time (`now`) |
| `PATCH /branches/{b}/kitchen/orders/{id}/status` (`from`, `status`), `/priority` | Move an order one step; mark it as a rush |

Order body: `uuid`, `type`, `items[{variant_id, quantity, modifier_ids, discount{type,value}, notes}]`, `discount`, `customer_name`, `notes`, `expected_total`, `payments[{method, amount, tendered, reference}]` (cash has no `amount`: it settles the rest). A repeated order answers 200 with the first result.

Planned, not built (the kitchen polls instead): broadcast channel `private-branch.{b}.orders`: `OrderConfirmed`, `OrderStatusChanged`, `OrderCancelled`.

## 5.5 Purchasing, finance, people, reports

| Endpoint | Purpose |
|---|---|
| `CRUD /suppliers` (no `show`) | Suppliers; delete is a soft delete, refused (409) while an order is running |
| `/branches/{b}/purchase-orders` (`GET` with `?status=`, `POST`), `/{id}` (`GET`, `PUT` for drafts), `/{id}/submit`, `/cancel` (needs `reason`), `/receipts` †, `/payments` † | Purchasing. Lines are `{ingredient_id, quantity, unit, price}` with the price per chosen unit; a receipt lists `{ingredient_id, quantity, unit}` for what arrived |
| `CRUD /expense-categories` (no `show`) | Kinds of spending: read by anyone who records expenses, kept by owners and admins; deleting is a soft delete |
| `/branches/{b}/expenses` (`GET ?status=`, `POST` †), `/{id}` (`GET`, `PUT`, `DELETE`, pending only), `/{id}/approve`, `/reject` (needs `note`) | Expenses |
| `POST /branches/{b}/expenses/{id}/attachments` (multipart `file`), `GET`/`DELETE …/attachments/{file}` | Receipts: jpg, png, webp or pdf up to 5 MB, five per expense, stored on the private disk and streamed only through this authorized route |
| `/branches/{b}/incomes` (`GET`, `POST` †, `PUT /{id}`, `DELETE /{id}`) | Other income. No approval step; every change is logged with what it replaced |
| `GET /reports/cash-flow?date_from&date_to&branch_ids[]` | Cash flow: inflows (sales by method, other income), outflows (refunds, supplier payments, approved expenses), net, per day and per branch. Default is the last 7 days; at most a year; branches are cut down to those the caller may see |
| `GET /reports/profit-loss?date_from&date_to&branch_ids[]` | Profit and loss: net sales, COGS, gross profit and margin, service charge, other income, inventory losses by kind, approved expenses by category, operating profit, and a line per branch when more than one. Same range and branch rules as the cash flow |
| `/branches/{b}/shifts` (`GET ?from&to`, `POST`, `PUT /{id}`, `DELETE /{id}`), `/shifts/staff` | Shift plan. Times are the branch's wall clock (`date`, `start_time`, `end_time`; an end earlier than the start runs past midnight). Managers see everyone; other staff see only their own |
| `/branches/{b}/attendance` (`GET ?from&to&employee_id`), `/attendance/mine`, `POST /attendance/clock-in`, `/clock-out`, `PUT /attendance/{id}` | Attendance. `mine` is the clock screen (open record plus the next 7 days of shifts); `PUT` is a manager's correction and needs a `reason` |
| `CRUD /customers` (`?search`, `?inactive=1` for managers), `GET /customers/{id}/orders`, `GET /customers/{id}/loyalty` | Customers. Search matches a name, or a phone number when digits are given. Orders and point history need `customers.manage` |
| `POST /customers/{id}/loyalty-adjustments` | Add or take points: `points` (not zero), `reason`, and an `Idempotency-Key` header. Needs `customers.manage` |
| `GET /membership-levels`, `PUT /membership-levels/{id}` | The levels and the point rules; changing a level needs `loyalty.manage` |

The order body and the quote also take `customer_id` and `redeem_points`. The quote answers with a `loyalty` block (balance, level, `max_redeemable`, `points_to_earn`, the points and discount applied) when a customer is attached.
| `GET /dashboard/summary?date_from&date_to&branch_ids[]` | Figures of the day or range (`reports.view`), limited to the caller's branches |
| `GET /dashboard/sales-trend` | Net sales and orders for every day of the range (days with none are present, and the days add up to the summary) |
| `GET /dashboard/peak-hours` | Paid orders and amount collected for each of the 24 hours, by the business's own clock |

Top products, payment methods and the branch comparison are part of `/dashboard/summary`; one query defines each figure, so they cannot differ from the totals. Both new endpoints take the same `date_from`, `date_to` and `branch_ids[]` as the summary.
| `GET /analytics/products?date_from&date_to&branch_ids[]` | Per product and variant: quantity, revenue, cost, profit and margin, most profitable first (before refunds; see business rules 4.2d) |
| `GET /analytics/categories?…` | Per category: the same figures and its share of the revenue, plus the total revenue |
| `GET /analytics/branches?…` | One row per visible branch: orders, net sales, average order, COGS, gross profit and margin, net sales of the period before and growth against it |
| `GET /reports/{type}` | `sales, transactions, products, categories, branches, inventory, stock-movements, opname, purchasing, expenses, profit-loss, cash-sessions, payments` |
| `GET /reports/{type}/export?format=csv\|xlsx\|pdf&date_from&date_to&branch_ids[]` | A report as a file to download, for `type` `sales-summary`, `sales-trend`, `cash-flow`, `profit-loss`, `product-margin`, `category-margin` or `branch-comparison`. Needs `reports.view`; the range and branch rules are those of the screen. Built when asked and returned at once (ranges are capped at a year), not queued; a queue can be added if ranges grow. Each export is written to the activity log |
| `GET /notifications?unread=1&per_page=` | The caller's own notifications, newest first: `kind`, `title`, `body`, `link` (a path in the app), `branch_id`, `branch_name`, `read_at`, `created_at`. `meta.unread_count` counts the unread ones. Those about a branch the caller no longer works at are left out |
| `POST /notifications/{id}/read`, `POST /notifications/read-all` | Mark one or all as read. Another user's notification is a 404 |
| `POST /webhooks/payments/{provider}` | Signed gateway callback |

Dashboard and report filters: `date_from`, `date_to`, `branch_ids[]`, `category_id`, `payment_method`. Requested branches are always intersected with the user's allowed branches.
