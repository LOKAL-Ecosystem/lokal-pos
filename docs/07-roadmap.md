# 7. Implementation Roadmap

Each step ends with passing tests and a short demo. Tests and authorization are written with each module, not saved for the end.

## Phase 1: Foundation
- **1a** `git init`, commit the starter kit, convert to API + `frontend/`, Sanctum auth, test database.
- **1b** Organization, branches, roles, permissions, branch isolation, audit log.
- **1c** Theme, base components, dashboard layout, branch selector, branch, employee, account and profile screens.
- Still without a screen (API ready): role permissions, business settings, activity log.

Done when: an owner sees all branches, a manager gets 404 on another branch's data, and tests prove it.

## Phase 2: Catalog and inventory
- **2a** (done) Categories, products, variants, modifiers, product images, branch pricing and availability.
- **2b** (done) Units, ingredients, branch stock, ledger, stock entries, adjustments, opname, low-stock flags.
- **2c** (done) Recipes for variants and modifiers (add or replace ingredients), theoretical cost and margin.

Done when: every balance equals the sum of its ledger movements.

## Phase 3: Core POS
- **3a** (done) Cash registers and sessions with pay-in, pay-out and reconciliation.
- **3b** (done) Pricing engine and checkout with automatic deduction (API only; the screen is 3c).
- **3c** (done) POS screen, split payment, tables, receipts, adding to and reducing an open bill.
- **3d** (done) History, cancel, void, refund, basic daily sales dashboard (figures and tables; charts come with the full dashboard).

Done when: concurrent and repeated checkout tests show no double payment or deduction.

## Phase 4: Operations
- **4a** (done) Kitchen display: queue, steps, rush flag, waiting timers. Polls every 5 seconds; WebSocket broadcast can replace it later without changing the screen.
- **4b** (done) Stock transfers between branches: request, approve, ship, receive, shortfall as loss in transit.
- **4c** (done) Suppliers and purchasing: orders, partial receiving at the agreed price, instalment payments.
- **4d** (done) Shift scheduling and attendance: weekly plan per branch, clock in and out, late and overtime from the plan, corrections with a reason.

## Phase 5: Finance
- **5a** (done) Expenses: categories, recording, approval with a manager limit, receipt attachments.
- **5b** (done) Other income and the cash flow report.
- **5c** (done) COGS, inventory losses and the profit and loss report.
- **5d** (done) Full dashboard with charts: daily trend against the period before, peak hours, ranked payment methods, products and branches, each readable as a table.

## Phase 6: Advanced
- **6a** (done) Customers and loyalty: registration, search, points earned and spent at the till, three levels, manual adjustments.
- **6b** (done) Export of the sales summary, daily sales, cash flow and profit and loss to CSV, XLSX and PDF.
- **6c** (done) In-app notifications: approvals waiting, their decisions, transfers shipped, low stock and cash differences, with a bell in every layout.
- **6d** (done) Analytics: margin per product, per category and a branch comparison with growth, in a new Analytics menu, each exportable.
- **6e** Payment gateway. **Deferred:** non-cash payments are confirmed by hand (decision 13 in the [README](README.md)).

## Phase 7: Hardening and deployment
Authorization sweep over all endpoints, load testing, query tuning, API documentation, deployment and backup guide, PRD and technical specification finalized from these documents.

- **7a** Authorization sweep and query tuning. **Done.** See section 4.9 of the business rules.
- **7b** Load test and API documentation. **Done.** See section 4.9 of the business rules and the README.
- **7c** Deployment and backup guide, final PRD and technical specification. **Done:** chapters 8 to 10. **6e** (payment gateway) is deferred.

## Phase 8: Decisions of 2026-12-15
See decisions 7 to 16 in the [README](README.md).

- **8a** Module switches per instance. Optional modules: suppliers and purchasing, shifts and attendance, loyalty, kitchen display (off by default), advanced analytics, expense approval.
- **8b** Archive the `lokal-inventory` repo. Inventory lives here.
- **8c** Test browser receipt printing on Android tablets and Windows PCs with common thermal printers.

## Changes from the suggested roadmap
- Cashier sessions move from phase 4 to phase 3, because cash payments depend on them.
- Employee basics move to phase 1, because branch access depends on them.
- Testing runs through every phase.

## Not in scope unless requested
Offline selling, direct ESC/POS or cash drawer drivers (browser printing is used), payment gateway and EDC (ECR) integration, semi-finished recipes (syrup made from sugar), multi-currency, self-service SaaS signup, payroll.
