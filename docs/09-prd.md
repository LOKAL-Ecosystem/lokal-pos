# 9. Product Requirements (as built)

This describes what Lokal POS does today, for the people who own and run the cafés. It was written
from the delivered system, not from the original wish list. Where the two differ, section 9.6 says so.

## 9.1 Purpose

A café business with several branches needs one system that:

- takes orders and payments at the till without slowing the queue;
- knows what is on the shelf, so recipes use up stock as drinks are sold;
- shows the owner, the same day, what was sold, what it cost and what was left over;
- keeps staff to what their role allows, and keeps each branch's records to that branch's people.

It runs in a web browser (a tablet at the till, a phone for managers), in Indonesian, in Rupiah,
by default in Jakarta time. It does not work without an internet connection.

## 9.2 Who uses it

| Role | Typical person | What they do |
|---|---|---|
| Owner | The business owner | Everything, in every branch: settings, roles, all financial reports |
| Admin | Head office | Sets up branches, the menu and ingredients; sees assigned branches |
| Manager | Branch manager | Runs a branch: stock, purchasing, shifts, expenses, approvals, reports |
| Cashier | Counter staff | Sells, takes payment, opens and closes their own cash drawer |
| Barista | Kitchen or bar staff | Works the kitchen queue |

One person has one role and can be assigned to several branches. The full table of what each role may
do is in [2.1](02-modules.md). The owner can change it.

## 9.3 What it does

| Area | What a person can do |
|---|---|
| **Selling** | Build an order from the branch menu with sizes and extras; discount per line or for the whole bill; take cash, QRIS, card, e-wallet or bank transfer, split between methods, with change for cash; print or share a receipt; keep an open bill on a table and add to it until the guest pays |
| **Corrections** | Cancel an unpaid order; void a sale or refund part of it. Managers do it directly; a cashier asks and a manager approves or declines. Each needs a reason and leaves a record |
| **Cash drawer** | Open with a float, pay money in or out with a reason, close by counting; the system shows the difference between what it expected and what was counted |
| **Kitchen** | A live queue of paid and open orders, in three columns (new, making, ready). Drinks and food that need making appear; items that do not (a bottle of water) do not. Orders can be marked priority |
| **Menu** | Categories, products with sizes, extras with their own price and recipe, per-branch price and on/off, product pictures |
| **Stock** | Ingredients in grams, millilitres or pieces; stock in, adjustments, waste and expired stock, and stock counts (opname), each with an approval where it matters; low-stock alerts; every movement kept |
| **Recipes** | A recipe per product size and per extra. A sale uses up the ingredients and records what they cost at that moment |
| **Transfers** | A branch short of an ingredient asks another; the sender approves and ships, the receiver confirms what arrived; anything lost in transit is recorded as a loss |
| **Purchasing** | Suppliers, purchase orders, goods received in parts, and payments to suppliers (part or full); stock and average cost update when goods arrive |
| **Staff time** | Weekly shift plan per branch, clock in and out from the till, late and overtime worked out from the plan, corrections by a manager with a reason |
| **Money** | Expenses with receipts and approval (managers up to Rp1,000,000, above that admin or owner); other income; cash flow report; profit and loss with cost of goods and stock losses |
| **Customers** | Customer list shared by all branches; points earned on every sale and spendable at the till; three membership levels based on lifetime spending |
| **Reports** | Dashboard with charts, sales by day and hour, payment methods, top products, branch comparison; margin by product and by category; every report downloads as Excel, CSV or PDF |
| **Notifications** | In-app notices (a bell in the header, nothing is emailed): low stock, requests waiting for approval (expenses, stock changes, transfers, voids and refunds), transfers on the way, and a drawer closed with a difference |
| **Accounts** | Sign in, change password, reset password by email, switch an account off (it loses its session at once), an activity log of who did what |

## 9.4 Rules the business can rely on

- **A sale is never lost or doubled.** Pressing pay twice, a slow connection and a second tablet all
  produce exactly one order and one payment. This was tested with ten simultaneous attempts.
- **History does not change when prices do.** Each sale keeps the product name, price and ingredient cost as they were.
- **Stock always adds up.** The stock on the shelf equals the sum of its movements. A nightly check
  verifies this for stock, points and payments, and writes an alert if anything disagrees.
- **Branches are separate.** A branch's people see only their branch; the owner sees all. Another
  business's data is unreachable. A test walks every endpoint to prove it.
- **Nobody approves their own request** (except the owner).
- **Money is exact.** Amounts are kept as decimals, never as floating-point numbers.
- Receipt and order numbers are unique per branch and day, for example `JKT01-261211-0042`.

The detail behind each rule is in [4. Business rules](04-business-rules.md).

## 9.5 Not included

Offline selling, direct receipt-printer or cash-drawer control (the browser prints), semi-finished
recipes (a syrup made from sugar), several currencies, self-service sign-up for new businesses, payroll,
leave, and online payment through a payment provider (QRIS, card and e-wallet are recorded by the
cashier with a reference, not charged by the system).

## 9.6 Where this differs from the first plan

| First plan | As built | Why |
|---|---|---|
| Kitchen screen updates instantly by WebSocket | Polls every 5 seconds | No extra server to run; an order shows within 5 seconds. WebSocket can be added without changing the screen |
| Exports built in the background and downloaded later | Built on request and downloaded at once | Ranges are limited to a year, so they finish fast |
| Recharts for charts | Hand-drawn SVG charts | No extra dependency, keyboard and tooltip control |
| Payment gateway in phase 6 | **Not built** | Needs a provider, an account and keys chosen by the business; see 9.7 |
| PHP 8.3 acceptable | PHP 8.4 or newer | A library for Excel files needs it |

## 9.7 Open decisions and values fixed in the code

These work today but cannot yet be changed from a screen. Changing one needs a developer.

| Value | Today | Where it matters |
|---|---|---|
| Points earned | 1 point per Rp10,000 of net spend, times the level's multiplier | Customers |
| Point value | Rp100 per point; points may pay at most 50% of what is left to pay | Customers |
| Levels | Reguler, Silver (from Rp2,000,000 spent, x1.25), Gold (from Rp10,000,000, x1.5); names and limits can be edited, the number of levels cannot | Customers |
| Manager's expense limit | Rp1,000,000 per expense | Finance |
| Receipts per expense | 5 files of 5 MB, JPG, PNG, WebP or PDF | Finance |
| Early clock-in | Up to 2 hours before a shift counts as that shift | Staff time |
| Kitchen refresh | Every 5 seconds | Kitchen |
| Report range | At most one year | Reports |
| Nightly check time | 03:30 Jakarta time | Operations |

**Decision still open:** whether to connect a payment provider (step 6e of the roadmap). If yes,
name the provider; the sale flow already records a payment method and reference per payment, so the
system only needs to confirm the payment instead of trusting the cashier.

## 9.8 How we know it works

- 216 automated server tests and 109 browser tests that click through the real screens, run on every change.
- A test that tries every endpoint as a visitor, a switched-off user, another business, a user with no
  permissions and a manager of another branch.
- A load test with 18 virtual cashiers and 3 managers, followed by the books check ([8.10](08-deployment.md)).
- A backup and restore drill that restored 88 orders exactly ([8.8](08-deployment.md)).
- A demo data set of 30 days across 3 branches, to see every screen with realistic numbers (see the README).
