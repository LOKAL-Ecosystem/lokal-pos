# 3. Database Design

## 3.1 Conventions

- `id` bigint primary key; records created by the POS also carry a unique `uuid`.
- Every business table has `organization_id`; operational tables also have `branch_id`. Child rows inherit scope from their parent.
- Money `DECIMAL(15,2)`; unit cost `DECIMAL(18,6)`; quantity `DECIMAL(15,3)`; rates `DECIMAL(5,2)`.
- Timestamps in UTC. Soft deletes only on master data (products, variants, categories, ingredients, suppliers, customers, employees).
- Financial and stock history is append-only: corrections are new rows.
- Foreign keys everywhere; `RESTRICT` on anything referenced by history.

## 3.2 Changes from the suggested entity list

| Suggested | Design | Reason |
|---|---|---|
| `transactions` and `orders` | One `orders` table with separate fulfilment and payment status; a receipt number is assigned when paid | Two tables would duplicate items and totals and could drift apart |
| Variant optional | Every product has at least one variant | Price, SKU and recipe live in one place |
| `product_addons` | `modifier_groups`, `modifiers`, `product_modifier_group` | Supports "choose one" and "choose many", reusable across products |
| Recipe history | `order_item_consumptions` stores what each sale actually used | Recipes can be edited freely without touching history |
| Role tables | Provided by `spatie/laravel-permission` | Standard and tested |
| `settings` | Business settings are columns on `organizations` for now | No key-value settings needed yet |
| (missing) | `cash_movements`, `idempotency_keys`, `webhook_events`, `document_sequences` | Reconciliation, duplicate protection, numbering |

## 3.3 ERD: organization and access

```mermaid
erDiagram
  organizations ||--o{ branches : has
  organizations ||--o{ users : has
  users ||--o| employees : "profile of"
  employees ||--o{ employee_branches : assigned
  branches ||--o{ employee_branches : staffed
  users }o--o{ roles : has
  roles }o--o{ permissions : grants
  organizations ||--o{ settings : configures
  users ||--o{ activity_logs : performs
```

## 3.4 ERD: catalog and recipes

```mermaid
erDiagram
  categories ||--o{ products : groups
  products ||--|{ product_variants : has
  products }o--o{ modifier_groups : offers
  modifier_groups ||--|{ modifiers : contains
  product_variants ||--o{ product_branch_settings : "priced per branch"
  branches ||--o{ product_branch_settings : overrides
  product_variants ||--o| recipes : "made by"
  modifiers ||--o| recipes : consumes
  recipes ||--|{ recipe_items : lists
  ingredients ||--o{ recipe_items : used_in
  units ||--o{ ingredients : "base unit"
```

## 3.5 ERD: sales and cash

```mermaid
erDiagram
  branches ||--o{ orders : sells
  dining_tables |o--o{ orders : seats
  customers |o--o{ orders : places
  cash_registers ||--o{ cash_register_sessions : opens
  cash_register_sessions ||--o{ orders : records
  cash_register_sessions ||--o{ cash_movements : "pay in/out"
  orders ||--|{ order_items : contains
  product_variants ||--o{ order_items : "snapshot of"
  order_items ||--o{ order_item_modifiers : with
  order_items ||--o{ order_item_consumptions : used
  orders ||--o{ payments : "paid by"
  orders ||--o{ refunds : reversed_by
  refunds ||--|{ refund_items : covers
  refunds ||--|{ refund_payments : returns
  order_items ||--o{ refund_items : refunded
```

## 3.6 ERD: inventory and purchasing

```mermaid
erDiagram
  branches ||--o{ branch_inventories : holds
  ingredients ||--o{ branch_inventories : stocked_as
  branches ||--o{ stock_movements : ledger
  ingredients ||--o{ stock_movements : moves
  branches ||--o{ stock_adjustments : requests
  stock_adjustments ||--|{ stock_adjustment_items : lines
  branches ||--o{ stock_opnames : counts
  stock_opnames ||--|{ stock_opname_items : lines
  branches ||--o{ stock_transfers : "from / to"
  stock_transfers ||--|{ stock_transfer_items : lines
  suppliers ||--o{ purchase_orders : receives
  branches ||--o{ purchase_orders : orders
  purchase_orders ||--|{ purchase_order_items : lines
  purchase_orders ||--o{ goods_receipts : fulfilled_by
  goods_receipts ||--|{ goods_receipt_items : lines
  purchase_orders ||--o{ supplier_payments : settled_by
```

## 3.7 ERD: finance, workforce, loyalty

```mermaid
erDiagram
  expense_categories ||--o{ expenses : classifies
  branches ||--o{ expenses : incurs
  expenses ||--o{ attachments : documents
  branches ||--o{ income_records : earns
  employees ||--o{ shifts : scheduled
  employees ||--o{ employee_attendances : clocks
  customers ||--o| loyalty_accounts : owns
  loyalty_accounts ||--o{ loyalty_transactions : logs
  membership_levels ||--o{ loyalty_accounts : tiers
```

## 3.8 Key tables

**branches**: `code` (unique per organization), `name`, `address`, `phone`, `manager_employee_id`, `operating_hours` json, `timezone` null, `is_active`, `tax_rate`, `tax_inclusive`, `tax_on_service`, `service_charge_rate`, `cash_rounding`, `cashier_discount_limit`, `allow_negative_stock`, `allow_open_bill`, `receipt_settings` json.

**product_variants**: `product_id`, `name`, `sku` (unique per organization), `price`, `manual_cost` null (used when there is no recipe), `is_default`, `is_active`.

**product_branch_settings**: `branch_id`, `product_variant_id`, `price` null (null means central price), `is_available`. Unique (`branch_id`, `product_variant_id`).

**orders**
- Identity: `uuid` unique (set by the client), `branch_id`, `order_number`, `receipt_number` null, `business_date`
- Context: `type` (dine_in, takeaway, pickup), `dining_table_id`, `customer_id`, `customer_name`, `cash_register_session_id`, `cashier_id`, `notes`
- State: `status` (draft, confirmed, preparing, ready, completed, cancelled), `payment_status` (unpaid, partial, paid, partially_refunded, refunded, voided), `priority`
- Amounts: `gross_amount`, `item_discount`, `order_discount`, `service_charge`, `tax_amount`, `rounding`, `total`, `cogs_total`, rate snapshots
- Markers: `paid_at`, `stock_deducted_at`, `confirmed_at`, `ready_at`, `completed_at`, `cancelled_at`
- Duplicate protection: `idempotency_key` and `request_hash`; `payment_key` and `payment_hash` for an open bill paid later
- Built so far (step 3b): statuses confirmed and completed, payment unpaid and paid. Tables, customers, kitchen fields and the other states arrive with their steps

**order_items**: snapshots `product_name`, `variant_name`, `category_name`, `unit_price`, `unit_cost`; plus `quantity`, `discount`, `allocated_order_discount`, `line_total`, `notes`, `kitchen_status`.

**payments**: `order_id`, `cash_register_session_id`, `user_id`, `method` (cash, qris, bank_transfer, card, ewallet), `amount`, `tendered`, `change_amount`, `reference`, `status` (confirmed; pending, failed and voided later), `paid_at`. Gateway columns (`provider`, `provider_reference`) arrive with the gateway.

**dining_tables**: `branch_id`, `name` (unique per branch), `is_active`.

**order_changes** (append-only): items added to or removed from an unpaid order, `user_id`, `reason`, `wasted`, `idempotency_key` unique per order. A removal posted as waste is the ledger's reference.

**order_item_consumptions**: what a line takes from stock, fixed when the order is placed; `unit_cost` is filled in when stock is deducted.

**recipes / recipe_items**: a recipe belongs to one variant or one modifier. An item has `ingredient_id` and `quantity`, or on a modifier `replaces_ingredient_id` with no quantity.

**cash_register_sessions**: `branch_id`, `cash_register_id`, `user_id`, `opening_float`, `opened_at`, `closed_at`, `closed_by`, `expected_cash`, `counted_cash`, `difference`, `closing_note`. `open_register_id` and `open_user_id` are unique and set only while open, so the database allows one open session per register and per person.

**cash_movements** (append-only): `type` (pay_in, pay_out), `amount`, `reason`, `user_id`, `idempotency_key` unique per session.

**branch_inventories**: `branch_id`, `ingredient_id`, `quantity`, `average_cost`, `minimum_quantity`. Unique (`branch_id`, `ingredient_id`).

**stock_movements** (append-only): `branch_id`, `ingredient_id`, `type`, `quantity` (signed), `unit_cost`, `balance_after`, `reference_type`, `reference_id`, `user_id`, `reason`, `occurred_at`.
Types: purchase, sale, sale_reversal, adjustment, opname, transfer_out, transfer_in, waste, expired, manual_in, manual_out.
Unique (`reference_type`, `reference_id`, `ingredient_id`, `type`, `branch_id`) blocks double posting.

**units / ingredients**: units are a fixed list in code (g, kg, ml, l, pcs), not a table. An ingredient is counted in a base unit (g, ml, pcs), which cannot change once it has stock history; kg and l are converted on input.

**stock_entries**: the document behind a manual movement, with the `Idempotency-Key` it was recorded under.

## 3.9 Main indexes

- `orders`: (`branch_id`, `business_date`, `payment_status`), (`branch_id`, `status`), unique (`branch_id`, `order_number`), unique (`branch_id`, `receipt_number`)
- `order_items`: (`order_id`), (`product_variant_id`)
- `payments`: (`order_id`), (`method`, `created_at`)
- `stock_movements`: (`branch_id`, `ingredient_id`, `occurred_at`)
- `expenses`: (`branch_id`, `expense_date`, `status`)
- `activity_logs`: (`subject_type`, `subject_id`), (`branch_id`, `created_at`)
