# 4. Core Business Rules

## 4.1 Price calculation (server is authoritative)

1. Line gross = (variant price at this branch + modifier prices) × quantity.
2. Subtract the line discount.
3. Subtract the order discount, spread across lines in proportion to their value.
4. Service charge = rate × discounted subtotal, on dine-in orders only.
5. Tax = rate × (discounted subtotal + service charge, if `tax_on_service`). With tax-inclusive prices the tax is extracted instead of added.
6. Cash rounding applies to the cash portion only.
7. Round half-up to whole rupiah at each stored amount.

Example (service 5%, tax 10% on service, rounding to Rp100, all cash):

| Step | Amount |
|---|---|
| 2 × Es Kopi Susu @ 22,000 | 44,000 |
| Order discount 10% | −4,400 |
| Discounted subtotal | 39,600 |
| Service charge | 1,980 |
| Tax on 41,580 | 4,158 |
| Total before rounding | 45,738 |
| Rounding | −38 |
| **Total** | **45,700** |

The POS shows a preview; the server recalculates and rejects checkout if the totals differ (for example after a price change). The compared total is the one before cash rounding.

A discount is a percentage or an amount, on a line or on the order. Without the `sales.discount` permission, all discounts together may not exceed the branch's `cashier_discount_limit` percent of the gross.

## 4.2 Financial definitions

| Figure | Definition |
|---|---|
| Gross sales | Sum of line gross on paid, non-voided orders |
| Discounts | Line + order discounts |
| Refunds | Refunded item value, on the date of the refund |
| Net sales | Gross sales − discounts − refunds (excludes tax and service charge; for tax-inclusive prices, tax is removed) |
| Service charge | Reported on its own line |
| Tax | Reported separately; never revenue |
| COGS | Consumption cost of sold items − cost of restocked refunds |
| Gross profit | Net sales − COGS |
| Inventory losses | Waste, expired, negative adjustments and opname shortfalls |
| Operating profit | Gross profit + service charge + other income − inventory losses − approved operating expenses |

**Ingredient purchases are not an operating expense.** They become inventory and reach profit through COGS. Recording them as expenses too would count the cost twice. They appear in the cash flow report. The "ingredients and supplies" expense category is only for items not tracked in inventory.

## 4.2a Cash flow and other income

- **Other income** (`income.manage`: owner, admin, manager, in their own branches) is money that is not a sale: it has no tax, cost or stock. It needs no approval, so every edit and deletion is written to the activity log with the values it replaced. Recording takes an `Idempotency-Key` like expenses do. The date follows the same bounds (no more than a year back, none past tomorrow).
- The **cash flow** report (`reports.view`) lists money that moved in the chosen range:
  - In: confirmed payments of paid, non-voided orders (split by method) and other income.
  - Out: approved refunds, payments to suppliers, and **approved** expenses. Pending and rejected expenses are not included. Voids are not counted on either side, as the sale itself is left out.
  - Net = in − out.
- Dates: a sale counts on its order's business date (so it matches the sales figures even when an open bill is paid later), an expense or income on its own date, a refund on its business date, and a supplier payment on the day it was paid in the business's timezone. Ingredient purchases therefore reach the cash flow when they are paid to the supplier, not when goods arrive or are used.
- It reports what happened to the money, not when the sale was earned: tax and service charge collected are part of the money in. Profit is a different report (4.2b).
- Cash that moves between the drawer and the bank (cash-in and cash-out of a session) is not in this report.

## 4.2b Profit and loss

The **profit and loss** report (`reports.view`) follows the definitions in 4.2, over the same range, branch and date rules as the cash flow:

- **Net sales** and **service charge** come from the same query as the sales dashboard, so the two cannot disagree.
- **COGS** = `cogs_total` of paid, non-voided orders (by business date) − `restocked_cost` of approved refunds (by their business date). A voided sale has no cost, as it has no revenue.
- **Inventory losses**, valued at the unit cost of the movement: waste and expired stock; negative adjustment and opname lines (shortfalls only, a surplus is not booked as a gain); and the quantity lost in transit on a received transfer, charged to the sending branch on the day it was received. Movements count on the day, in the business's timezone, they were posted.
- **Expenses** are approved ones only, by expense date, listed per category. Ingredient purchases are not here (see above).
- **Operating profit** = net sales − COGS + service charge + other income − inventory losses − expenses. For more than one branch each gets a line of net sales, gross profit and operating profit.
- Tax is never in profit. Service charge counts as income, net of what refunds gave back.

## 4.2c Report exports
- A file holds the figures the screen shows: the export reads the same Reporting query, so the two cannot differ. Dates, branches and who may ask follow the report itself (`reports.view`, only the caller's branches, at most a year).
- CSV and XLSX keep money and counts as numbers, so they can be added up; PDF writes rupiah as Rp1.234.567. The CSV opens in Excel with accents intact (UTF-8 with a byte order mark) and uses a comma as separator.
- Words in a file (product, branch and category names) are never run as formulas: CSV prefixes them with an apostrophe when they start with `=`, `+`, `-`, `@`, a tab or a carriage return, and XLSX writes them as plain text.
- Every export is recorded in the activity log with the report, format, range and branches.

## 4.2d Analytics
- Products and categories are read from the line snapshots (name, category, price and cost) taken at the sale, so a later price, recipe or category change does not rewrite history. A product is one line per name and variant.
- A line's revenue is what it sold for after discounts, less the tax that sits inside the price of a tax-inclusive order (shared across the order's lines in proportion to their value), so product and category revenue add up to the net sales of the sales report. Its cost is the unit cost fixed at the sale times the quantity; profit is revenue less cost, and margin is profit as a percent of revenue (none when revenue is zero).
- Product and category figures are counted **before refunds**, like the top-products list, because a refund is not tied to a line's value. Voided and unpaid orders are left out. The product table holds the 200 most profitable lines.
- A category's share is its revenue as a percent of all category revenue in the range.
- The branch comparison is **after refunds** and takes its figures from the sales summary and the profit report, so it cannot disagree with them: net sales, orders, average order, COGS, gross profit and margin. Growth compares net sales with the period just before, of the same length; it is empty when that period had no sales.
- Same rules as the other reports: `reports.view`, the caller's branches only, at most a year. All three can be exported.

## 4.3 Order lifecycle

```
draft → confirmed → preparing → ready → completed
  └─────────┴───────────┴─────────→ cancelled
```

- Fulfilment status and payment status are independent.
- Pay-first (default): payment confirms the order and sends it to the kitchen.
- Open bill (branch setting): dine-in orders may be confirmed unpaid and paid later.
- Orders with no kitchen items complete automatically.
- **Kitchen steps** (all branch staff, `kitchen.operate`): `confirmed → preparing → ready → completed`, one step forward or one step back to fix a slip. The queue lists orders that have at least one item marked as needing preparation (copied from the product when sold), unpaid open bills included, oldest first with rush orders on top. Completing means handed to the customer, whether or not it is paid.
- A screen states the status it saw; if a colleague already moved the order the request is refused (409), and asking for the state the order is already in changes nothing. Adding items to an order that is further along sends it back to `confirmed`. Cancelling or voiding removes it from the queue.
- Screens read the queue every 5 seconds while visible (no WebSocket yet) and measure waiting time on the server's clock.

## 4.4 Payment and stock deduction

A sale is final when confirmed payments equal the total. One request pays an order in full, with one or more methods; non-cash methods are confirmed by the cashier until a gateway exists. In one database transaction:

1. Lock the cash session, then the order; stop if `stock_deducted_at` is set.
2. Verify payments, branch access and an open cash session.
3. Total the quantity per ingredient from what was recorded when the order was placed (recipes of variant + modifiers).
4. Lock the inventory rows in ingredient order (prevents deadlocks).
5. Check availability.
6. Write consumptions and ledger movements, update balances, snapshot costs.
7. Assign the receipt number, set `paid` and `stock_deducted_at`.

Events (kitchen broadcast, loyalty, notifications) fire after commit.

**Insufficient stock:** blocked by default, checked before money is taken. An open bill is checked when it is placed; paying it never fails on stock, because it has been served. A branch may allow negative stock. A payment already confirmed by a gateway is never rejected; it posts and raises an alert.

## 4.4a Open bills, tables and receipts

- A bill needs a table or a customer name. A table may hold several bills.
- Any seller may add to an unpaid order. Taking items off needs `sales.manage` and a reason; the approver says whether they were already made, and if so their ingredients are posted as waste. The last item cannot be removed (that is a cancellation, step 3d).
- A changed bill is priced again from the prices and rates it already carries; added items take the current menu price. A discount larger than what is left shrinks with it.
- Paying states the total the cashier saw; if the bill changed in between, payment is refused.
- Receipts print through the browser (58 or 80 mm). Every print is logged, a second one is marked as a copy, and an unpaid bill prints as unpaid.

## 4.5 Cancel, void, refund

| Action | When | Effect |
|---|---|---|
| Cancel | Unpaid order | No money or stock movement; if already prepared, record waste |
| Void | Paid, same cash session still open | Reverses the whole sale and its payments |
| Refund | Paid, any later time, full or partial | New refund document; the original is unchanged |

Void and refund need an authorized approver and a reason. The approver chooses per item whether stock returns (unopened goods) or not (a drink already made). All are audit logged.

- **Who.** Owner, admin and manager (`sales.reverse`) void or refund in one step. A cashier sends a request; nothing moves until it is approved or rejected, and an order has one pending request at a time. Cancelling an unpaid order is manager and up.
- **Void** is possible only while the cash session that took the payment is open and nothing was refunded. Its payments are marked voided, so they leave the drawer and the sales figures.
- **Refund** money goes back by one method per refund: cash, or a method the order was paid with, up to what came in by it. Cash comes out of the requester's own open drawer and cannot exceed what is in it.
- **Value.** The amount paid is spread over the lines by their total, then over units. Rounding is taken on the running total, so refunding everything in pieces returns exactly what was paid. Cash is rounded to the branch step and never exceeds what is still held.
- **Stock.** Restocked units return their share of the consumption snapshot at the cost they left at.
- **History.** Without `sales.manage` a user lists today's orders only (open bills of any day), but an exact receipt or order number finds any day.

## 4.6 Stock

- Valuation is moving weighted average per branch, updated on goods receipt, transfer in and manual stock in with a price. Bought into an empty or negative balance, the new price replaces the average.
- Manual stock out, waste, expired and adjustments cannot take stock below zero unless the branch allows it. An opname always posts: it states what is on the shelf.
- One open opname per branch. Whoever submits it cannot approve it, and the same holds for adjustments, except for the owner.
- Adjustments are requested, then approved; stock changes on approval.
- Opname captures system quantity when counting starts; approval posts the difference as a movement, so sales made during counting are not lost.
- Transfers: `pending → approved → shipped → received`, or `rejected`. Stock leaves the source at **shipped** and arrives at **received**; in between it is in transit.
  - The branch that needs stock asks (`inventory.manage` there); the branch that holds it approves or rejects (`inventory.approve`, not the requester unless owner) and ships (`inventory.manage`). The receiving branch confirms what arrived. Each step locks the transfer and checks its status, so a repeated click acts once (409 after).
  - The sender may ship less than asked, never more, and never more than it holds (unless the branch allows negative stock). The receiver is valued at the sender's average cost at the moment of shipping.
  - A short receipt needs a note. The difference is **lost in transit**: it stays out of the sender's stock and never reaches the receiver, and is visible on the transfer as `shipped − received` at the sender's unit cost. The financial reports of phase 5 count it with inventory losses.
- Purchase orders: `draft → ordered → partially_received → received`, or `cancelled`. Stock changes only through goods receipts.
  - One permission, `purchasing.manage` (owner, admin, manager), covers suppliers, orders, receiving and paying. A manager works only in their own branches; suppliers belong to the business.
  - A draft may be edited freely. Sending it (`ordered`) freezes it. It can be cancelled only while nothing has been received or paid; after that it runs to `received`.
  - Lines are priced as the supplier quotes them (per kg, per litre, per piece) and stored per base unit at six decimals; a line total is quantity × unit cost rounded to cents, and the order total is the sum of lines.
  - Goods may arrive in several deliveries. Each receipt may not exceed what is still due (no over-receipt), takes a number `GR-…`, and posts a `purchase` movement at the **order's** unit cost, which re-blends the branch's moving average cost.
  - Payments may be made in instalments once the order is sent, even before goods arrive, and never beyond the total: `unpaid → partial → paid`. They are recorded against the order only; there is no cash-drawer link. Supplier payables and the cash flow report arrive in phase 5.
  - Receiving and paying take an `Idempotency-Key`; the same key and body replays the first result, a different body under the same key is a 409. Each step locks the order first, so two devices cannot receive or pay the same amount twice.

## 4.6c Expenses

- Two permissions, `expenses.manage` (record, edit, withdraw, read; owner, admin, manager) and `expenses.approve` (owner, admin, manager). A manager works only in their own branches. Categories are read with `expenses.manage` and kept with `catalog.manage` (owner, admin).
- `pending → approved` or `rejected`, decided once. Only approved expenses reach the reports; pending and rejected ones never do. A rejection needs a reason.
- An owner's own expense is approved on the spot. For everyone else, nobody approves their own expense (403).
- A manager may approve up to **Rp1.000.000** per expense (the limit itself is allowed); above that only an admin or the owner can. The limit is a constant for now; a business settings screen can make it editable later.
- While pending the expense can be edited, withdrawn (deleted, with its files) and have receipts added or removed. Once decided it is frozen. A rejected expense is not resubmitted: record a new one.
- Recording takes an `Idempotency-Key`; the same key and body replays the first result, a different body under the same key is a 409. Each step locks the expense, so two approvers cannot both decide it.
- The date cannot be more than a year back or beyond tomorrow; amounts are positive with at most two decimals.
- Receipts live on the private disk under the business's folder, are checked by their real type and size, and are opened only through the expense's own route, which re-checks branch and permission.
- Ingredient purchases are not recorded here (see 4.2): they come through purchasing.

## 4.6b Shifts and attendance

- Two permissions: `attendance.clock` (all roles: clock in and out, see one's own shifts and records) and `shifts.manage` (owner, admin, manager: plan shifts, see everyone's records, correct them). A manager acts only in their own branches.
- Shifts are stored as UTC instants and entered in the **branch's** wall clock. A shift whose end is earlier than its start ends the next day. One person cannot hold two overlapping shifts (back to back is fine); planning locks the employee so two managers cannot both create an overlap. Only people assigned to the branch can be scheduled there.
- Clocking in needs an employee record at that branch (an owner who is not an employee does not clock). Each step locks the employee, so a double tap or a second device cannot open two records or close one twice (409 after).
- A person with an open record cannot clock in again, at any branch, until it is closed or a manager corrects it.
- A shift is matched when the person clocks in up to 2 hours before it starts until it ends. **Late** is the whole minutes after the shift start; **overtime** is the whole minutes after the shift end at clock-out. Arriving early is not late, and working without a shift is still recorded with zero late and zero overtime.
- A correction needs a reason and keeps the original clock-in and clock-out on the record, plus who corrected and when; late and overtime are recalculated against the same shift and the change goes to the activity log. A record cannot span more than 24 hours.
- Deleting a shift never deletes attendance that already references it.
- Payroll, leave and geofencing are not part of this step.

## 4.6a Recipes and theoretical cost

- A variant recipe lists ingredients and quantities. A modifier either adds ingredients (extra shot) or replaces one with another of the same unit (fresh milk → oat milk), taking the quantity the variant uses.
- What one unit consumes: the variant recipe, plus every addition, then the replacements. So a replacement also covers amounts other modifiers added, and replacements never chain.
- Theoretical cost uses the branch's average cost, or without a branch the average over the user's branches weighted by stock on hand. Ingredients never bought count as zero and are named.
- A variant without a recipe uses its manual cost.

## 4.7 Cash sessions

- A cashier needs an open session to take payment; one open session per register and per user.
- Expected cash = opening float + cash sales − cash refunds + pay-ins − pay-outs.
- Closing records counted cash and the difference; a closed session is immutable.
- The cashier sees the expected amount while counting. A difference needs a note.
- A cashier records pay-ins and pay-outs on their own session, with a reason. A pay-out cannot exceed the expected cash.
- Managers and above see every session of their branch and may close one left open, with a note.
- Anything that changes a drawer locks its session row first; checkout and refunds must do the same.
- Cash sales are part of the expected amount; cash refunds join it when refunds are built (step 3d).

## 4.7a Customers and loyalty
- Customers belong to the business and are shared by all branches. Anyone who sells may search and register them; changing, deleting and adjusting points need `customers.manage` (manager and above). A deleted customer disappears from the till, but their orders and point history stay.
- **Earning:** 1 point for every Rp10.000 of net sales, rounded down, times the multiplier of the customer's level. Net sales is what the customer paid for goods after every discount and after the points they spent, without tax or service charge. The level used is the one held before this sale.
- **Spending:** 1 point is worth Rp100 off. A customer may pay at most 50% of what is left to pay with points, never more than their balance. Points are spent only on a payment made at once; an open bill can carry a customer and earns on payment, but cannot spend points.
- **Levels:** Reguler (Rp0, 1x), Silver (Rp2.000.000, 1,25x) and Gold (Rp10.000.000, 1,5x), by lifetime spend. The owner or an admin may rename them and change the thresholds and multipliers; the three levels cannot be added or removed. The earn rate, point value and 50% cap are constants for now (a settings screen is Phase 7).
- **Voiding** an order takes back the points it earned, gives back the points it spent and reduces lifetime spend. **Refunding** takes back points in proportion to what has been refunded so far and reduces lifetime spend; points spent are not given back by a partial refund. A balance may end up negative after a refund, but a manual adjustment may not make it negative.
- Every change is one signed row in the points ledger with a unique reference per document (`earn:order`, `redeem:order`, `void:order`, `restore:order`, `refund:refund`, `adjust:key`), so a retry cannot count twice. Accounts are locked after the cash session and the order. Manual adjustments need a reason and are audited.

## 4.7b Notifications
- In-app only (a bell in the header of every layout, checked every 30 seconds); nothing is emailed.
- Who hears what:

| Event | Told to |
|---|---|
| Expense waiting (not recorded by an owner) | Holders of `expenses.approve` at the branch; above the manager limit only owners and admins |
| Stock adjustment requested, opname submitted | Holders of `inventory.approve` at the branch |
| Transfer requested | Holders of `inventory.approve` at the sending branch |
| Transfer shipped | Holders of `inventory.manage` at the receiving branch |
| Void or refund requested (by someone who cannot approve it) | Holders of `sales.reverse` at the branch |
| Any of the above approved or rejected | The person who asked |
| An ingredient reaches its minimum, or goes below zero | Holders of `inventory.manage` at the branch, once when the line is crossed (several ingredients of one posting share a notice) |
| A drawer closed with a difference | Holders of `cash.manage` at the branch |

- Owners count as working at every branch. Inactive accounts are skipped, and nobody is told about their own action.
- Sent after the transaction commits: a rolled back action announces nothing, and a failure to notify is reported without undoing the action.
- Each notice carries the branch it is about. A user who no longer works at that branch no longer sees it; opening one switches the app to its branch.
- Read notices are deleted after 90 days and every notice after 180 days (a daily scheduled job; the scheduler has to run).

## 4.8 Integrity

- Checkout is idempotent by order `uuid` and `Idempotency-Key`; a repeat returns the first result.
- Webhooks: verify signature, store the event id (unique), process in a queue.
- Order and receipt numbers come from a locked sequence per branch and day, e.g. `JKT01-261211-0042`.
- Deactivated users lose their sessions immediately.

## 4.9 Authorization sweep and query tuning

- `AuthorizationSweepTest` walks every `api/v1` route (except login and webhooks) against the demo data set and checks, per route: a guest gets 401; a deactivated user gets 401 (never a 404 from route binding); the owner of another business sees nothing of this one and gets 403 or 404; a user whose role has no permissions gets 403 or 404; a manager of another branch gets 404 on branch routes. A new route that forgets its policy or permission check fails this test.
- Documented exceptions, all in the test with a reason: branch details, the branch menu and settings are readable by any user assigned to the branch (the menu carries no cost figures); roles are global to the installation, so the roles route is not isolated per business.
- Report endpoints check the permission before they validate input, so a user without the permission gets 403 and never learns what the endpoint accepts.
- Profiled on 30 days of demo data (about 3,200 orders, 6,900 order lines, 16,500 stock movements): every read endpoint answers in under 200 ms and none loads related rows in a loop. Branch comparison went from 422 ms and 95 queries to 46 ms and 20, and the profit and loss report from 392 ms and 58 queries to about 130 ms and 34, by reusing the sales headline and a gross-profit method instead of building whole reports per branch. The product and category analytics read each order line once.
- Existing indexes were checked against the busiest queries and kept: none was missing.
- `api:docs` writes `docs/openapi.json` from the route table and Form Requests; a test fails when a route is missing from it, a path parameter is undeclared, or the committed file is stale.
- `integrity:check` compares every running balance with its ledger (stock, loyalty points, payments against orders). `scripts/loadtest.mjs` drives the demo users against several PHP workers and is followed by this check.
- Measured on one laptop (client, four PHP workers and MySQL all on the same machine) with 14 days of demo data and 18 virtual cashiers plus 3 managers for 45 s: 2,450 requests at about 54 per second, no server errors, sale p95 about 700 ms, report p95 about 600–780 ms. Ten identical orders sent at once became one order; ten different payments at one bill produced exactly one; stock, points and payments still agreed with their ledgers afterwards (291 more paid orders). The figures are an upper bound on latency, since the load generator competes with the servers for the same CPU; real servers with a separate database should do better, so repeat the run there before relying on a number.
