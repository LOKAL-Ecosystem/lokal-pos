# Lokal POS: Implementation Plan

Status: **built**. Chapters 1 to 7 are the plan that was approved and followed; chapters 8 to 10 describe the delivered system.

1. [System architecture](01-architecture.md)
2. [Module breakdown](02-modules.md)
3. [Database design and ERD](03-database.md)
4. [Core business rules](04-business-rules.md)
5. [API structure](05-api.md)
6. [Frontend structure](06-frontend.md)
7. [Roadmap](07-roadmap.md)
8. [Deployment, backup and operations](08-deployment.md)
9. [Product requirements, as built](09-prd.md)
10. [Technical specification, as built](10-technical-specification.md)

The API is also described, machine-readably, in [openapi.json](openapi.json).

## Decisions

| # | Topic | Decision |
|---|---|---|
| 1 | Architecture | REST API with a separate React SPA. Passkey and 2FA screens are dropped for now. |
| 2 | Dine-in payment | Pay first and open bill; open bill is a per-branch setting, off by default. |
| 3 | Insufficient stock | Block the sale; a branch can allow negative stock. |
| 4 | Offline selling | Not needed. |
| 5 | UI language | Indonesian, currency IDR, default timezone Asia/Jakarta. |
| 6 | Roles | One role per user, assignable to several branches. |
| 7 | Target customer | Cafes with several branches. Multi-branch and stock transfers are always on. |
| 8 | Stock app | Inventory stays inside Lokal POS. The separate `lokal-inventory` repo is archived. |
| 9 | Sales model | One instance per customer, set up before hand-over. `organization_id` stays, so a shared SaaS is still possible later. |
| 10 | Cashier devices | Android tablets and Windows laptops or PCs. |
| 11 | Receipt printing | Browser printing. |
| 12 | Kitchen display and barista role | An optional module, off by default. |
| 13 | Non-cash payments | The cashier confirms QRIS, card (EDC) and the rest by hand. No payment gateway and no EDC (ECR) link for now. An EDC slip's approval or trace number can go in the payment reference. |
| 14 | Modules | Always on: cashier, menu and variants, stock and recipes, cash drawers, daily reports, profit and loss, multi-branch and stock transfers. Optional per instance: suppliers and purchasing, shifts and attendance, loyalty, kitchen display, advanced analytics, expense approval. |
| 15 | Frontend | Decision 1 confirmed: the React SPA stays. |
| 16 | Hosting | One VPS runs several instances, each with its own database. |
