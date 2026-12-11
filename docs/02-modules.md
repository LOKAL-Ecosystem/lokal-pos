# 2. Module Breakdown

| # | Module | Contents | Depends on | Phase |
|---|---|---|---|---|
| M1 | Identity & access | Login, password reset, profile, users, roles, permissions, activation | none | 1 |
| M2 | Organization & branches | Business settings, branches, hours, tax, service charge, receipt setup | M1 | 1 |
| M3 | Employees | Profiles, branch assignment | M1, M2 | 1 |
| M4 | Catalog | Categories, products, variants, modifier groups, per-branch price and availability | M2 | 2 |
| M5 | Inventory | Units, ingredients, branch stock, ledger, stock in/out, adjustments, waste, opname, alerts | M2 | 2 |
| M6 | Recipes | Recipes per variant and modifier, theoretical cost | M4, M5 | 2 |
| M7 | Cash sessions | Registers, open/close, pay in/out, reconciliation | M3 | 3 |
| M8 | POS & sales | Cart, pricing, discounts, tables, orders, split payment, receipts, void, refund, history | M4, M6, M7 | 3 |
| M9 | Kitchen display | Queue, status changes, timers, priority, live updates | M8 | 4 |
| M10 | Stock transfers | Request, approve, ship, receive, discrepancy | M5 | 4 |
| M11 | Purchasing | Suppliers, purchase orders, goods receipts, payment status | M5 | 4 |
| M12 | Attendance & scheduling | Shift plans, clock in/out | M3 | 4 |
| M13 | Finance | Expense categories, expenses with approval, other income, cash flow, P&L | M8, M11 | 5 |
| M14 | Customers & loyalty | Profiles, points, tiers, redemption | M8 | 6 |
| M15 | Analytics & reports | Dashboard, reports, PDF/XLSX/CSV export | all | basic in 3, full in 5–6 |
| M16 | Notifications & gateway | In-app notifications, payment gateway webhooks | M8 | 6 |

## 2.1 Default permission matrix

`✓` all branches, `B` assigned branches only, `–` no access. The owner can change role permissions.

| Capability | Owner | Admin | Manager | Cashier | Barista |
|---|---|---|---|---|---|
| Business settings, roles | ✓ | – | – | – | – |
| Branch configuration | ✓ | B | – | – | – |
| Users and employees | ✓ | B | B | – | – |
| Catalog and ingredients (central) | ✓ | ✓ | – | – | – |
| Branch price and availability | ✓ | B | B | – | – |
| View stock | ✓ | B | B | – | – |
| Create stock operations | ✓ | B | B | – | – |
| Approve adjustment, opname, transfer | ✓ | B | B | – | – |
| Sell, take payment, add to an open bill | ✓ | B | B | B | – |
| Tables, taking items off an open bill | ✓ | B | B | – | – |
| Discount above cashier limit | ✓ | B | B | – | – |
| Void or refund | ✓ | B | B | request | – |
| Kitchen queue | ✓ | B | B | B | B |
| Open and close own cash session, pay in/out | ✓ | B | B | B | – |
| Registers, all cash sessions of a branch | ✓ | B | B | – | – |
| Record expense | ✓ | B | B | – | – |
| Approve expense | ✓ | B | B (up to limit) | – | – |
| Reports | ✓ | B (by permission) | B | own session | – |
| Consolidated financials | ✓ | – | – | – | – |

Nobody may approve their own expense or adjustment request, except the owner. Voids and refunds are different: managers and up perform them directly, with a reason (see 4.5).

## 2.2 Account rules (built in step 1b)

- Except for the owner, a user manages only accounts whose role is below their own (admin > manager > cashier, barista) and whose branches are all within their access.
- Nobody changes their own role or status.
- `branches.create`, `roles.manage` and `settings.manage` stay with the owner and cannot be granted.
- Permissions are added to the code as each module is built; the matrix above is the target.
