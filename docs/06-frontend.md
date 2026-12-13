# 6. Frontend Structure

React 19, TypeScript (`strict`), Vite, Tailwind CSS v4, DaisyUI v5, React Router, TanStack Query, Zustand, React Hook Form, Zod, Lucide (charts are hand-drawn SVG).

## 6.1 Folders

```
frontend/src/
├─ app/          providers, router, route guards, query client
├─ layouts/      DashboardLayout, PosLayout, KitchenLayout, AuthLayout
├─ features/     auth, branches, employees, catalog, inventory, pos, orders,
│                kitchen, cash, purchasing, finance, customers, dashboard, reports
│                (each: api.ts, schemas.ts, components/, pages/, hooks/)
├─ components/   ui/ (Button, Modal, ConfirmDialog, Badge, BrandMark, Skeleton, EmptyState)
│                data/ (DataTable, Pagination, FilterBar, DateRangePicker, KpiCard, charts)
│                form/ (Field, MoneyInput, QuantityInput, Select)
├─ lib/          api client, money, datetime, permissions, alert (SweetAlert2), motion (GSAP)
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

The look follows `DESIGN.md` (a Miro-style system): white canvas, near-black pill buttons, hairline borders, pastel tint cards, with the logo orange as the accent. It replaces the earlier brown café palette.

| Token | Value |
|---|---|
| primary (buttons, ink) | `#1c1c1e` |
| secondary / info (links, focus) | `#b04a0c`, the logo orange deepened to read as text |
| accent (fills, kitchen arrival glow) | `#ff914d`, the logo orange, with `#1c1c1e` text |
| base-100 / 200 / 300 | `#ffffff` / `#f7f8fa` / `#e0e2e8` |
| success / warning / error | `#187574` / `#746019` / `#b3261e` |
| radius | pills for buttons and badges, 8px fields, 16px cards, 28px tint cards |

Deviations from `DESIGN.md`, all on purpose: Roobert PRO is licensed and not shipped, so the font stack falls back to self-hosted Noto Sans Variable; success and warning use darker tones than the source's brighter greens and yellows so text on them clears 4.5:1; error is a solid red the source does not define; buttons and inputs are 44px tall for touch.

Chart colors get their own tokens (`--chart-*` in `theme.css`): a mid orange (`#d2601a`) carries the data, and grid, axes and the comparison line are neutral grays. Charts are drawn as plain SVG in `components/charts/` (no chart library), each inside a `ChartCard` that can switch to a table of the same values; hover, focus and arrow keys show a tooltip, and the line chart is the only one that prints a value on the chart itself (its last point).

The logo is `public/logo.svg` (kept in both `public/` and `frontend/public/`): the sidebar, the sign-in screens and the browser tab all use it. Its orange is the theme accent; the source's yellow and blue are not used.

## 6.3.1 Alerts and confirmations

All toasts and confirmations use SweetAlert2 through `lib/alert.ts`, themed in `theme.css` with the same tokens.

- `toast.success` / `toast.error` (from `stores/toast`) show a short pill at the top; errors stay longer. Only one shows at a time and the newest wins.
- `<ConfirmDialog>` keeps its props and opens a SweetAlert2 dialog; it stays busy until the caller closes it, so a slow request cannot be confirmed twice.
- `askNote()` asks for a reason (reject, cancel) and resolves to the text, or `null` when dismissed.
- Messages are always set as text, never HTML, because they can carry names a user typed.
- Banners that must stay visible while someone works (load errors, field errors, stock warnings) remain inline `alert` elements, and forms that collect several fields stay DaisyUI dialogs.

## 6.3.2 Motion

Motion uses GSAP through `lib/motion.ts` (`useGSAP`, scoped to a ref, reverted on unmount), and only where it helps someone find their place:

- the page content settles in when the route changes (200 ms);
- the dashboard's headline tiles rise in once when the first numbers land;
- a kitchen ticket that was not on the board a moment ago slides in and glows once, so it is not missed. Tickets already seen never move on a refresh.

Everything runs inside `gsap.matchMedia()` for `prefers-reduced-motion: no-preference`, animates only opacity, transform and shadow, and clears its inline styles when done. The browser tests turn motion off.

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
