# Lokal POS: Implementation Plan

Status: **approved**. Implementation starts at step 1a of the roadmap.

1. [System architecture](01-architecture.md)
2. [Module breakdown](02-modules.md)
3. [Database design and ERD](03-database.md)
4. [Core business rules](04-business-rules.md)
5. [API structure](05-api.md)
6. [Frontend structure](06-frontend.md)
7. [Roadmap](07-roadmap.md)

## Decisions

| # | Topic | Decision |
|---|---|---|
| 1 | Architecture | REST API with a separate React SPA. Passkey and 2FA screens are dropped for now. |
| 2 | Dine-in payment | Pay first and open bill; open bill is a per-branch setting, off by default. |
| 3 | Insufficient stock | Block the sale; a branch can allow negative stock. |
| 4 | Offline selling | Not needed. |
| 5 | UI language | Indonesian, currency IDR, default timezone Asia/Jakarta. |
| 6 | Roles | One role per user, assignable to several branches. |
