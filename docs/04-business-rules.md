# 4. Core Business Rules

## 4.1 Price calculation (server is authoritative)

1. Line gross = (variant price at this branch + modifier prices) × quantity.
2. Subtract the line discount.
3. Subtract the order discount, spread across lines in proportion to their value.
4. Service charge = rate × discounted subtotal.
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

The POS shows a preview; the server recalculates and rejects checkout if the totals differ (for example after a price change).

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

## 4.3 Order lifecycle

```
draft → confirmed → preparing → ready → completed
  └─────────┴───────────┴─────────→ cancelled
```

- Fulfilment status and payment status are independent.
- Pay-first (default): payment confirms the order and sends it to the kitchen.
- Open bill (branch setting): dine-in orders may be confirmed unpaid and paid later.
- Orders with no kitchen items complete automatically.

## 4.4 Payment and stock deduction

A sale is final when confirmed payments equal the total. In one database transaction:

1. Lock the order; stop if `stock_deducted_at` is set.
2. Verify payments, branch access and an open cash session.
3. Expand recipes (variant + modifiers) and total the quantity per ingredient.
4. Lock the inventory rows in ingredient order (prevents deadlocks).
5. Check availability.
6. Write consumptions and ledger movements, update balances, snapshot costs.
7. Assign the receipt number, set `paid` and `stock_deducted_at`.

Events (kitchen broadcast, loyalty, notifications) fire after commit.

**Insufficient stock:** blocked by default, checked before money is taken. A branch may allow negative stock. A payment already confirmed by a gateway is never rejected; it posts and raises an alert.

## 4.5 Cancel, void, refund

| Action | When | Effect |
|---|---|---|
| Cancel | Unpaid order | No money or stock movement; if already prepared, record waste |
| Void | Paid, same cash session still open | Reverses the whole sale and its payments |
| Refund | Paid, any later time, full or partial | New refund document; the original is unchanged |

Void and refund need an authorized approver and a reason. The approver chooses per item whether stock returns (unopened goods) or not (a drink already made). All are audit logged.

## 4.6 Stock

- Valuation is moving weighted average per branch, updated on goods receipt, transfer in and manual stock in with a price. Bought into an empty or negative balance, the new price replaces the average.
- Manual stock out, waste, expired and adjustments cannot take stock below zero unless the branch allows it. An opname always posts: it states what is on the shelf.
- One open opname per branch. Whoever submits it cannot approve it, and the same holds for adjustments, except for the owner.
- Adjustments are requested, then approved; stock changes on approval.
- Opname captures system quantity when counting starts; approval posts the difference as a movement, so sales made during counting are not lost.
- Transfers: `pending → approved → shipped → received`, or `rejected`. Stock leaves the source at **shipped** and arrives at **received**; in between it is in transit. Short receipts are recorded as a discrepancy with a reason.
- Purchase orders: `draft → ordered → partially_received → received`, or `cancelled`. Stock changes only through goods receipts.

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
- Cash sales and refunds join the expected amount when checkout is built (step 3b).

## 4.8 Integrity

- Checkout is idempotent by order `uuid` and `Idempotency-Key`; a repeat returns the first result.
- Webhooks: verify signature, store the event id (unique), process in a queue.
- Order and receipt numbers come from a locked sequence per branch and day, e.g. `JKT01-261211-0042`.
- Deactivated users lose their sessions immediately.
