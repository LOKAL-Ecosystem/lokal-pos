# 6. Frontend Structure

React 19, TypeScript (`strict`), Vite, Tailwind CSS v4, DaisyUI v5, React Router, TanStack Query, Zustand, React Hook Form, Zod, Recharts, Lucide.

## 6.1 Folders

```
frontend/src/
├─ app/          providers, router, route guards, query client
├─ layouts/      DashboardLayout, PosLayout, KitchenLayout, AuthLayout
├─ features/     auth, branches, employees, catalog, inventory, pos, orders,
│                kitchen, cash, purchasing, finance, customers, dashboard, reports
│                (each: api.ts, schemas.ts, components/, pages/, hooks/)
├─ components/   ui/ (Button, Modal, ConfirmDialog, Badge, Toast, Skeleton, EmptyState)
│                data/ (DataTable, Pagination, FilterBar, DateRangePicker, KpiCard, charts)
│                form/ (Field, MoneyInput, QuantityInput, Select)
├─ lib/          api client, money, datetime, permissions
├─ stores/       branch, pos cart, ui
└─ styles/       theme.css
```

## 6.2 Rules

- Server data lives in TanStack Query. Zustand holds only the selected branch, the POS cart (persisted per branch, so a refresh keeps it) and UI state.
- The selected branch is part of every branch-scoped query key, so switching branch can never show stale data from another one.
- `<Can permission="...">` and route guards hide what a user cannot do; the API still enforces it.
- Money is handled as integers, never floating-point arithmetic; final totals come from the server.
- Every data screen has loading, error, empty and success states.
- Route-level lazy loading; the POS bundle does not load chart code.

## 6.3 Theme

| Token | Value |
|---|---|
| primary | `#6F4E37` |
| secondary | `#F5F0E8` |
| accent | `#C77B55` |
| base-100 | `#FAFAF8` |
| base-content | `#292524` |
| success / warning / error | green / amber / red |

Terracotta with white text has low contrast, so use it with charcoal text or as a non-text accent. Chart colors get their own validated palette.

## 6.4 Screens

```
Dashboard layout                         POS layout (tablet and desktop)
┌──────┬───────────────────────────┐     ┌──────────────────────────┬──────────────┐
│      │ Branch ▾   Notif   User ▾ │     │ Branch · Session · Search│ Order type   │
│ Side ├───────────────────────────┤     ├──────────────────────────┤ Cart items   │
│ bar  │ Filters                   │     │ Categories               │              │
│      │ KPI KPI KPI KPI           │     │ ┌────┐┌────┐┌────┐┌────┐ │ Discount     │
│      │ Charts / tables           │     │ │item││item││item││item│ │ Tax, service │
│      │                           │     │ └────┘└────┘└────┘└────┘ │ TOTAL  [Pay] │
└──────┴───────────────────────────┘     └──────────────────────────┴──────────────┘
```

On phones the cart becomes a bottom sheet and the sidebar a drawer. Touch targets are at least 44px. Receipts use dedicated 58mm and 80mm print styles.
