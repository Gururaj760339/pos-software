# POS Software — Complete Development Plan

**Document status:** Planning only. No application code has been written or modified while preparing this document.

**Project location:** `e:\warmp\www\pos-software`

---

## 0. Existing Project Analysis

The repository was inspected before writing this plan. Findings:

| Aspect | Current State |
|---|---|
| Framework | Laravel **13.x** (PHP ^8.3), installed via `laravel/laravel` skeleton |
| Git | **Not a git repository yet** — no version control initialized |
| Frontend tooling | Vite 7, Tailwind CSS **v4** (via `@tailwindcss/vite`), Blade templating, plain `resources/js/app.js` (no Vue/React/Livewire/Inertia installed) |
| Database | SQLite (`database/database.sqlite`), `DB_CONNECTION=sqlite` in `.env` |
| App code | Only the default `App\Models\User`, default `AppServiceProvider`, default `Controller` base class — **no domain code exists** |
| Migrations | Only default `users`, `cache`, `jobs` tables |
| Routes | Only the default `/` route returning the Laravel welcome view |
| Auth | None installed (no Breeze/Jetstream/Fortify/Sanctum) |
| Testing | PHPUnit 12 configured (`phpunit.xml`), no custom tests written |
| Packages | No POS-relevant packages (no barcode, PDF, permissions, or media library packages) yet |

**Conclusion:** This is a *blank slate*. There are no existing conventions to preserve, no legacy code to work around, and no risk of breaking existing features. The plan below is written as a **greenfield build**, calibrated to what a single Laravel monolith can cleanly support without overengineering.

### Immediate implications for the plan
- The required stack is Laravel Blade + plain HTML5/CSS3 + Vanilla JavaScript (ES6+), with AJAX via the Fetch API. No Livewire, Alpine.js, Tailwind, React, Vue, jQuery, or Axios are used anywhere. The existing Tailwind/Vite frontend scaffolding from the default Laravel skeleton will be removed/replaced with custom CSS3 and vanilla JS assets during Phase 0. Vite is retained, but only as an asset bundler for plain CSS/JS — it introduces no framework.
- **MySQL 8 (InnoDB)** is the required database for both development and production. SQLite is not used at any stage. This gives real row-level locking (`SELECT ... FOR UPDATE`) and consistent decimal precision across environments.
- Since no git repo exists, version control should be initialized before development starts (not done by this planning task, per instructions).

---

## 0.1 MVP Scope Decisions (read this before any other section)

A review of the original requirements and of the database/accounting logic surfaced several points that were ambiguous or risked silent inconsistency (duplicate authoritative data, no opening-balance/opening-stock ledger entry, no defined reversal mechanism, no defined payment model). Each is resolved explicitly below so later sections, and later implementation, have one unambiguous reference. **Nothing here contradicts the original requirements; it only makes implicit behavior explicit.**

| Area | Decision | Rationale |
|---|---|---|
| **Opening Balance** | Every account's `opening_balance` generates its own `account_transactions` ledger row at creation time (type `in`, `reference_type = AccountOpeningBalance`). The cached `accounts.balance` is therefore always exactly the sum of its ledger, opening balance included — never a separately-tracked number. **Negative opening balances are not supported in MVP** — `opening_balance` is validated `>= 0` at the application level (no business requirement in the original scope describes what a negative starting balance would mean). | Without this, reconciliation (ledger sum vs. cached balance) would never match for any account with a non-zero opening balance. A negative opening balance would also be ambiguous (is it a debt the business starts with, or a data-entry error?) with no requirement to resolve that ambiguity, so MVP simply disallows it. See §3.1, §6.1. |
| **Account Transfer Linking & Idempotency** | Each `account_transfers` row stores two explicit foreign keys — `source_transaction_id` and `destination_transaction_id` — pointing at the exact two `account_transactions` rows it produced, so the source/destination side of a transfer is always identified by an explicit column, never inferred by comparing amounts or re-deriving from `reference_id` alone. Every transfer request carries a client-generated `idempotency_key` (e.g. a UUID the form generates once per submission); `account_transfers.idempotency_key` is unique, so a duplicate submission (double-click, network retry) is rejected at the database level before a second pair of ledger rows can ever be created. | Section 2 of the review flagged that `reference_type = AccountTransfer` / `reference_id = transfer.id` alone does not reliably say *which* of the two linked rows is the source and which is the destination, and that nothing previously prevented the same transfer being processed twice. See §3.2.8, §6.3. |
| **Opening Stock** | Giving a product an initial stock quantity at creation time generates its own `stock_movements` row (type `opening_stock`, `reference_type = ProductOpeningStock`). `products.current_stock` is set from that row, not written directly. | Same reasoning as Opening Balance — `stock_movements` must remain the single source of truth with no exceptions. See §3.1, §6.2. |
| **Payments / Partial Payments / Dues** | **MVP is full-payment-only.** A sale or purchase can only be completed when `paid_amount == total_amount`. No partial payments, no customer/supplier running dues, and **no separate `payments` table** are introduced in the MVP, because the original requirements never describe credit sales or dues. The single, full payment of each sale/purchase is already fully recorded by its one `account_transactions` row. | Avoids unnecessary complexity (KISS) for a feature that was never requested. A clean, additive extension path for partial payments/dues is documented in §2.3 if the business later needs it — it would not require changing any existing table. |
| **Sales Returns / Purchase Returns** | **Out of MVP scope.** Not present in the original requirements. Not implemented. A recommended (not built) extension approach is documented in §2.6a for the record. | Prevents scope creep; the original requirement list never mentions returns. |
| **Sale / Purchase Void (cancel a mistaken transaction)** | **In scope**, because without *some* reversal mechanism a cashier has no safe way to correct a mistaken completed sale, and the original requirements' repeated emphasis on "safely" deleting/deactivating records implies the same safety expectation for transactions. Implemented as **compensating ledger entries** — the original `sales`/`purchases`, `stock_movements`, and `account_transactions` rows are **never edited or deleted**; a void inserts new reversing rows and flips `status` to `void`. | Satisfies the non-negotiable rule that completed historical ledger entries are immutable and append-only (§6.0), while still giving the business a real-world "undo a mistake" workflow. |
| **Account Transfers** (e.g., moving cash to bank) | **In scope**, implemented as two linked `account_transactions` rows (one `out` of the source account, one `in` to the destination account) under a single `account_transfers` record. Money is never created or destroyed: the two linked ledger rows always net to zero across the system. | A normal, low-complexity accounting need; keeping it ledger-based (not a special-cased balance edit) preserves the one invariant the whole schema depends on — balances are always derivable from their ledger. |
| **Stock Adjustment vs. Stock Movement duplication** | `stock_movements` is the **sole authoritative ledger** for all quantity history, including adjustments. `stock_adjustments` is downgraded to a **thin, non-authoritative metadata record** — it stores only `product_id`, `user_id`, `type` (increase/decrease), `quantity`, and `reason`. It does **not** store `quantity_before`/`quantity_after` any more; those values live only on the `stock_movements` row the adjustment creates (via `reference_type = StockAdjustment`). | Section D of the review explicitly flagged this as duplicate authoritative data — one adjustment should never be able to disagree with its own stock movement. |
| **Negative Stock** | Disallowed by default. A single boolean, `settings.allow_negative_stock` (default `false`), controls whether a sale/adjustment that would drive `current_stock` below zero is blocked (default) or permitted (opt-in, e.g. for a business that pre-sells backordered stock). | The original requirements never ask for negative stock, but a hard-coded "always block" would be an assumption the business may need to override later; a single settings flag avoids both overengineering and silent overselling. |
| **Quantity precision** | All stock/line-item quantity columns use `decimal(12,3)` (three decimal places), not `decimal(12,2)`. Money columns remain `decimal(12,2)`. | The original requirements mention units like "pcs" but do not rule out weight/volume-based units (kg, liters); three decimal places covers both integer and fractional-unit products without overengineering a per-unit precision system. |
| **Void Idempotency** | A void is processed as an atomic, row-locked **compare-and-swap**: the sale/purchase row is locked (`lockForUpdate()`), its `status` is re-checked inside that lock, and the status transition itself is written as `UPDATE ... SET status = 'void', ... WHERE id = ? AND status = 'completed'`, checking that exactly one row was affected. A second, concurrent, or repeated void request on the same already-voided (or mid-flight) transaction affects zero rows, is detected, and is rejected with a clear "already voided" error — it never creates a second set of reversal ledger rows. | Section 3 of the review flagged that nothing previously stopped a double-submitted or racing void request from creating two sets of reversal entries for the same sale/purchase. A lock-then-check alone is not sufficient under concurrency without the atomic conditional update, because two transactions could both pass the "status is still completed" check before either commits; the `WHERE status = 'completed'` clause closes exactly that gap. See §6.7. |
| **Sale / Purchase Void — Refund Balance** | **Sale Void**: reversing a sale removes money that was credited to an account — but if that money has since been spent (via a later purchase or transfer), removing it again could drive the account negative. MVP guards this: the void defaults to reversing from the *original* sale account, but if that account's locked balance is insufficient, the Admin/Manager voiding the sale must explicitly pick a different active account with sufficient balance (`refund_account_id` on the void request) to absorb the reversal; if no account has sufficient balance and `settings.allow_negative_account_balance` is `false` (the default), the void is blocked with a clear error. **Purchase Void**: reversing a purchase *restores* money to an account (`type = in`), which can never drive a balance negative, so this guard does not apply to Purchase Void — only its existing stock-sufficiency guard (§0.1 Void row below) does. | Section 4 of the review flagged that the original design let a Sale Void silently drive an account negative with no defined behavior. Money is never force-created to avoid this (that would invent cash that doesn't exist); instead the responsible human picks a real funding source, or the void is refused. See §6.7, §3.2.3 (new `allow_negative_account_balance` setting), §3.2.10 (new `refund_account_id` column). |
| **Polymorphic Ledger Reference Integrity** | Every `reference_type`/`reference_id` pair written to `stock_movements` or `account_transactions` is validated at the application level, inside the same transaction, to point at a row that was just created or already exists (never a guessed or client-supplied ID) — polymorphic references are never backed by a real DB foreign-key constraint (MySQL can't enforce one across varying target tables), so this check exists purely in the Service layer. The reconciliation commands (§6.8) are extended to also scan for orphaned references (a `reference_id` whose target row no longer resolves) and for duplicate reversal reference sets (the specific failure Void Idempotency above prevents, caught here as a second line of defense). | Section 5 of the review flagged that polymorphic references had no documented integrity check and no test coverage for an orphaned or duplicated reference. See §6.9, §9. |
| **Product Unit Changes** | Once a product has at least one `stock_movements` row (including its own opening stock) or appears in any `sale_items`/`purchase_items` row, its `unit` field becomes **immutable** — the edit form disables it and `UpdateProductRequest` rejects any attempt to change it. A product created with no transaction history yet may still have its unit corrected freely. | Section 6 of the review flagged that changing a unit (e.g. "pcs" → "kg") after history exists would make every historical quantity on that product silently misleading, with no record of what the number actually meant at the time. A real unit-conversion feature (e.g. relabeling 12 "pcs" as 1 "dozen" with a defined conversion factor) is a separate, deliberately out-of-MVP feature — see §2.1. |
| **Cash Flow Classification** | The Cash Flow report and Dashboard income/expense totals are computed **only** from `account_transactions` rows where `reference_type IN ('Sale', 'SaleVoidReversal', 'Purchase', 'PurchaseVoidReversal')` — a sale (minus any later void of it) counts as income, a purchase (minus any later void of it) counts as expense. Rows with `reference_type IN ('AccountOpeningBalance', 'AccountTransfer')` are always shown in their own separate sections ("Starting Balances," "Internal Transfers") and are **never** added into the income/expense totals, because an opening balance is not earned revenue and an internal transfer between the business's own accounts is not income or expense — it only moves money sideways. | Section 7 of the review flagged that without this rule, a Cash Flow report would overstate business activity by counting money the business simply moved between its own accounts as if it had been earned or spent. See §2.3, §2.8, §6. |

Everything in §2–§15 below is written consistently with this table. Where a section references "returns" or "partial payments," it is only to point back here.

---

## 1. Recommended Technology Stack

| Layer | Choice | Reason |
|---|---|---|
| Backend framework | Laravel 13 (already installed), PHP 8.3+ | Already scaffolded; mature ecosystem for POS needs |
| Frontend templating | Laravel **Blade** only | Server-rendered views, reusable Blade components/partials for layout, forms, tables, and the POS screen |
| Frontend structure | **HTML5** | Standard semantic markup rendered by Blade |
| Styling | **Custom CSS3** (hand-written, no utility framework) | Full control over responsive layouts without a CSS framework dependency; organized into a small set of reusable stylesheets (base/reset, layout, components, pages) |
| Frontend interactivity | **Vanilla JavaScript (ES6+)**, no framework/library | Cart updates, live search/filtering, modals, barcode-scanner input handling, form validation feedback — all via plain DOM APIs and ES6 modules |
| Async requests | **Fetch API** (native, no Axios, no jQuery) | AJAX calls from vanilla JS to JSON endpoints (e.g., live product search, add-to-cart, stock lookups) without a page reload |
| Database | **MySQL 8, InnoDB engine** (dev and prod, no SQLite) | ACID transactions, real row locking (`SELECT ... FOR UPDATE`), proper decimal types, concurrent-write safety |
| Asset bundling | **Vite** (already installed) | Bundles/minifies the plain CSS/JS files only — introduces no frontend framework |
| Auth | Laravel's native session-based authentication (manual Blade login/register/password-reset views backed by Laravel's `Auth` facade/guards, or Fortify's backend-only actions with custom Blade views) | Stock Laravel conventions, no Livewire-coupled starter kit |
| Authorization | Laravel Policies + `spatie/laravel-permission` | Role-based permissions (Admin, Manager, Cashier, etc.) without reinventing RBAC |
| Barcode generation | `picqer/php-barcode-generator` or `milon/barcode` | Generates Code128/EAN13 images/SVG for labels |
| PDF (invoices/receipts/labels) | `barryvdh/laravel-dompdf` or `spatie/laravel-pdf` | Invoice, receipt, barcode label printing |
| Product images | Laravel's own filesystem (`storage` disk) + optional `spatie/laravel-medialibrary` | Simple, standard image handling |
| Activity/audit logging | `spatie/laravel-activitylog` | Tracks who did what (stock adjustments, voids, account edits) |
| Money handling | Plain `decimal:2` Eloquent casts + integer-safe arithmetic (no float) | Prevent float rounding errors; `brick/money` considered but not required for MVP's arithmetic complexity |
| Testing | PHPUnit (already configured) + Laravel's built-in testing helpers | Already available, no extra setup |
| Queue/cache | Laravel's database or Redis queue driver | For report generation, backups, notifications |

**Why plain Blade + vanilla JS instead of Livewire/Alpine/a JS framework?** This is an explicit, non-negotiable requirement for this project: Laravel Blade + HTML5 + CSS3 + Vanilla JS + MySQL, nothing else. Every interactive screen (notably the POS cart) is a standard Blade page progressively enhanced with a page-specific vanilla JS module that talks to JSON endpoints via `fetch()`. Controllers return either a Blade view (full page loads) or a JSON response (AJAX endpoints consumed by that page's JS module) — never a Livewire/Inertia response. **Business rule, not just a preference: all pricing, tax, discount, and total calculations performed in JavaScript are for on-screen user feedback only — the server always independently recalculates and is the sole authority on what gets persisted** (see §6.0). The Service layer stays framework-agnostic, so a future Sanctum-based API could reuse it without any rewrite (see §10).

---

## 2. Module-by-Module Feature Breakdown

### 2.1 Product Management
- CRUD for products (name, SKU, barcode, category, unit, cost price, selling price, tax rate, image, description, status).
- **Opening stock**: an optional initial quantity at creation time, recorded as a `stock_movements` row of type `opening_stock` (see §0.1, §6.2) — never written directly to `products.current_stock`.
- Auto-generate unique barcode on creation if not supplied (Code128).
- Print barcode labels (single or batch, PDF).
- Soft-delete (deactivate) instead of hard delete when product has sale/purchase history.
- Image upload with server-side validation (MIME type, extension, max size) and storage on the `public` disk; no file is trusted by extension alone.
- **Unit is locked after first transaction** (§0.1): once a product has any `stock_movements` row (opening stock included) or appears in any `sale_items`/`purchase_items` row, its `unit` field can no longer be edited, to prevent historical quantities from becoming misleading. A true unit-conversion feature is documented as a future extension, not built in MVP.

### 2.2 Stock Management
- Real-time stock quantity per product, always read from `products.current_stock` (a cached value kept in sync transactionally with `stock_movements` — see §3.1), never computed ad hoc.
- Search/filter by name, SKU, barcode, category, stock status.
- Low-stock and out-of-stock views, driven by a per-product `reorder_level`.
- Full stock movement history per product (opening stock, sale, purchase, adjustment, void reversal — with before/after quantity on every row).
- Negative stock is blocked by default; see `settings.allow_negative_stock` in §0.1/§3.2.

### 2.3 Accounting Management
- **Accounts**: Cash / Bank / Mobile Banking types, each with a running balance that is **always** the sum of its own ledger (`account_transactions`), opening balance included (§0.1). Opening balance must be **non-negative** — negative starting balances are not supported in MVP (§0.1, §6.1).
- **Account Transfers**: move money between two of the business's own accounts (e.g., cash deposited to bank) without creating or destroying money — implemented as two linked ledger rows under one `account_transfers` record, explicitly cross-referenced by `source_transaction_id`/`destination_transaction_id`, with a unique `idempotency_key` preventing a duplicate/retried submission from processing twice (§0.1, §6.3).
- **Cash Flow**: unified ledger view of all `account_transactions` (in/out), filterable by date range and account. **Income/expense totals are computed only from `Sale`/`SaleVoidReversal` and `Purchase`/`PurchaseVoidReversal` references; `AccountOpeningBalance` and `AccountTransfer` rows are shown in their own separate sections and never counted as income or expense** (§0.1) — moving the business's own money between its own accounts is not revenue or spending.
- **Full-payment-only in MVP** (§0.1): `sales.paid_amount` and `purchases.paid_amount` must equal their respective `total_amount` for a transaction to be marked `completed`. No partial payments, no customer/supplier dues, no `payments` table.
  - **Documented (not built) future extension**, should dues ever be required: add a `payments` table (polymorphic `payable_type`/`payable_id` referencing `Sale` or `Purchase`, `method`, `direction`, `account_id`, `amount`, `paid_at`, `user_id`, `reference`), plus running `customer_due`/`supplier_due` balance columns maintained the same transactional way as every other balance in this system. This would be purely additive — no existing table would need to change.

### 2.4 POS (Sales)
- Product grid (server-rendered Blade page) with image, name, price; search by name/SKU/barcode via a vanilla JS module calling a JSON search endpoint through `fetch()`; barcode scanner support (keyboard-wedge input into the search field, Enter-terminated, handled with a plain `keydown`/`input` listener).
- Cart: add/update qty/remove handled client-side in a vanilla JS cart module (in-memory + DOM updates), with live subtotal/discount/tax/total calculation computed in JS **for display only**. The server independently recalculates every figure from current product prices and quantities at checkout and never trusts the client-submitted totals (§6.0).
- Checkout: select account, apply discount/tax (if configured), submit the cart via `fetch()` POST to a `CompleteSaleRequest`-validated endpoint; `paid_amount` must equal the server-computed `total_amount` (§0.1, full-payment-only).
- On completion: create `sales` + `sale_items`, decrement stock (one `stock_movements` row per line, product rows locked in deterministic order — §6.4), credit selected account (`account_transactions`), generate invoice/receipt (PDF + printable view).
- **Void**: an Admin/Manager can void a completed sale. This reverses stock and account effects via new compensating ledger rows and flips `sales.status` to `void` — the original rows are never edited or deleted (§0.1, §6.7). The void is **idempotent**: it is implemented as a locked, atomic status transition, so a duplicate or racing void request is safely rejected rather than creating a second set of reversal entries. If the original sale's money has since been spent (the account's balance is now insufficient to absorb the reversal), the voiding Admin/Manager must pick a different active account with sufficient balance (`refund_account_id`) to complete the void, or the void is blocked if `settings.allow_negative_account_balance` is `false` and no suitable account is chosen (§0.1).
- Sales history with filters (date, cashier, account, status — including voided sales, clearly marked, and showing which account absorbed the void if it differed from the original).

### 2.5 Supplier Management
- CRUD for suppliers (name, phone, email, address, status).
- Supplier purchase history view.

### 2.6 Purchase Management
- Select supplier, add multiple products with quantity + purchase price, compute totals.
- **Full-payment-only** (§0.1): select payment account, `paid_amount` must equal `total_amount` to complete.
- On completion: create `purchases` + `purchase_items`, increment stock (`stock_movements`), debit selected account (`account_transactions`).
- **Void**: an Admin/Manager can void a completed purchase, subject to a stock-sufficiency guard (§6.7) — if the received stock has already been partially consumed by later sales/adjustments such that reversing it would drive `current_stock` negative, the void is blocked (unless `settings.allow_negative_stock` is enabled) and the user is told to resolve stock first via a Stock Adjustment. A Purchase Void always *credits* money back to the original account, which can never drive a balance negative, so (unlike Sale Void) no alternate-account selection is ever needed. Like Sale Void, it is idempotent — a duplicate/racing void request is safely rejected.
- Purchase history with invoices (including voided purchases, clearly marked).

### 2.6a Sales/Purchase Returns — explicitly out of MVP scope
Not part of this build (§0.1). For the record, if ever added later, the recommended approach is a dedicated `sale_returns`/`purchase_returns` table per direction, each generating its **own** `stock_movements` (`sale_return`/`purchase_return` types) and `account_transactions` rows — never editing the original sale/purchase. This keeps the same append-only-ledger invariant the rest of the system relies on, and can be added without touching any table defined in §3.2.

### 2.7 Stock Adjustment
- Select product, increase/decrease quantity, mandatory reason, UI shows previous → new quantity (sourced live from the resulting `stock_movements` row, not from `stock_adjustments` — see §0.1, §3.2.7).
- `stock_adjustments` records only who/why/what-type; the authoritative before/after quantities live solely in `stock_movements`.

### 2.8 Dashboard
- Today's sales/purchases totals, product/supplier/stock counts, low/out-of-stock counts, account balances, cash flow summary, recent sales/purchases, simple sales/purchase trend chart (last 7/30 days).
- The cash flow summary follows the same classification rule as §2.3: income/expense figures are derived only from `Sale`/`SaleVoidReversal` and `Purchase`/`PurchaseVoidReversal` ledger rows; opening balances and internal account transfers are shown separately and never folded into those totals (§0.1).
- Built from read-optimized query/service classes, cached briefly (e.g., 60s) to avoid recomputation on every page load.

### 2.9 Cross-cutting (implied by requirements, not optional)
- **Authentication & Roles**: Admin, Manager, Cashier (minimum). Required because "who performed each adjustment" and "role-based permissions" are explicitly requested.
- **Settings**: a single-row `settings` table (business name, currency, default tax rate, `allow_negative_stock`, invoice/purchase invoice number prefixes) — needed because POS checkout references "tax if configured" and because §0.1 introduces the negative-stock toggle.
- **Audit Log**: for voids, account edits, stock adjustments, account transfers, and permission-sensitive actions.

---

## 3. Database Architecture

### 3.1 Design principles
- Every monetary column uses `decimal(12,2)` (never `float`/`double`). Every quantity column uses `decimal(12,3)` (§0.1).
- `stock_movements` is the **single, non-negotiable source of truth** for all stock history, including opening stock, sales, purchases, adjustments, and void reversals. `products.current_stock` is a cached column, **always** written inside the same DB transaction as the `stock_movements` row that justifies the change — never written on its own.
- `account_transactions` is the **single, non-negotiable source of truth** for all money movement, including opening balances, sales, purchases, transfers, and void reversals. `accounts.balance` is a cached column, **always** written inside the same DB transaction as the `account_transactions` row that justifies the change — never written on its own.
- **Formulas** (used by the reconciliation commands in §6.8 and the testing strategy in §9):
  - `accounts.balance` must always equal `SUM(CASE WHEN account_transactions.type = 'in' THEN amount ELSE -amount END)` for that account, across its entire ledger (opening balance included, since it is itself an `in` row).
  - `products.current_stock` must always equal `SUM(stock_movements.quantity_change)` for that product, across its entire ledger (opening stock included, since it is itself the first row).
- All multi-step writes (sale, purchase, adjustment, void, transfer) are wrapped in `DB::transaction()` with row locking (`lockForUpdate()`) on the specific product/account rows being mutated, rows locked in **ascending primary-key order** across every workflow, to prevent race conditions and deadlocks under concurrent terminals (§6.4).
- Soft deletes (`deleted_at`) on `products`, `suppliers`, `users`, `accounts` — never hard-delete rows referenced by historical transactions. **No completed financial or stock ledger row (`sales`, `sale_items`, `purchases`, `purchase_items`, `stock_movements`, `account_transactions`, `account_transfers`) is ever hard-deleted, updated in place, or soft-deleted** — correction only happens via new compensating rows (void workflow, §6.7).
- Foreign keys use `restrictOnDelete()` / `nullOnDelete()` as appropriate (never silently cascade-delete financial history).

### 3.2 Core Tables

#### 3.2.1 `users`
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| name | varchar(255) | |
| email | varchar(255) unique | |
| password | varchar(255) | |
| is_active | boolean default true | |
| deleted_at | timestamp nullable | soft delete |
| timestamps | | |

Roles/permissions assigned via `spatie/laravel-permission`'s own tables (`roles`, `permissions`, `model_has_roles`, etc.) — no custom `role_id` column needed.

#### 3.2.2 `categories`
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| name | varchar(255) | |
| slug | varchar(255) unique | |
| timestamps | | |

#### 3.2.3 `settings` (single row, id = 1 by convention)
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| business_name | varchar(255) | |
| currency_code | varchar(10) default `USD` | |
| currency_symbol | varchar(10) default `$` | |
| default_tax_rate | decimal(5,2) default 0 | percentage |
| allow_negative_stock | boolean default false | §0.1 negative-stock toggle |
| allow_negative_account_balance | boolean default false | §0.1 Sale Void refund-balance toggle — when `false` (default), a Sale Void that would drive an account negative is blocked unless an alternate account is chosen (§6.7) |
| invoice_prefix | varchar(20) default `INV-` | |
| purchase_invoice_prefix | varchar(20) default `PUR-` | |
| timestamps | | |

#### 3.2.4 `products`
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| category_id | bigint FK → categories, nullOnDelete | index |
| name | varchar(255) | index |
| sku | varchar(100) unique | index |
| barcode | varchar(100) unique | index, auto-generated if blank |
| unit | varchar(50) | e.g. pcs, kg, liter |
| cost_price | decimal(12,2) | |
| selling_price | decimal(12,2) | |
| tax_rate | decimal(5,2) default 0 | percentage |
| image_path | varchar(255) nullable | |
| current_stock | decimal(12,3) default 0 | **cached/derived** from `stock_movements`, synced transactionally; never written outside that transaction |
| reorder_level | decimal(12,3) default 0 | for low-stock alerts |
| is_active | boolean default true | |
| deleted_at | timestamp nullable | soft delete |
| timestamps | | |

Indexes: `(name)`, `(sku)` unique, `(barcode)` unique, `(category_id, is_active)`.

#### 3.2.5 `stock_movements` (authoritative stock ledger — append-only)
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| product_id | bigint FK → products, restrictOnDelete | index |
| type | enum(`opening_stock`,`sale`,`purchase`,`adjustment_increase`,`adjustment_decrease`,`sale_void_reversal`,`purchase_void_reversal`) | sales/purchase **return** types intentionally excluded — out of MVP scope, §2.6a |
| quantity_before | decimal(12,3) | |
| quantity_change | decimal(12,3) | signed |
| quantity_after | decimal(12,3) | |
| reference_type | varchar(100) nullable | polymorphic: `ProductOpeningStock`, `Sale`, `Purchase`, `StockAdjustment`, `SaleVoidReversal`, `PurchaseVoidReversal` |
| reference_id | bigint nullable | |
| reason | varchar(255) nullable | required for adjustments and void reversals at the application level |
| user_id | bigint FK → users, restrictOnDelete | who/what performed it |
| created_at | timestamp | immutable, no `updated_at` — append-only ledger, never edited |

Indexes: `(product_id, created_at)`, `(reference_type, reference_id)`.

**Reconciliation formula:** `products.current_stock == SUM(quantity_change) WHERE product_id = X` (§3.1, §6.8).

#### 3.2.6 `accounts`
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| name | varchar(255) | |
| type | enum(`cash`,`bank`,`mobile_banking`) | |
| account_number | varchar(100) nullable | |
| opening_balance | decimal(12,2) default 0, **validated ≥ 0** | the amount entered at creation; also immediately recorded as the account's first `account_transactions` row (§0.1, §6.1) — kept as its own column purely as a readable record of what was originally entered, never read by balance calculations. Negative values are rejected by `StoreAccountRequest`; MVP does not support an account starting in debt (§0.1). |
| balance | decimal(12,2) default 0 | **cached/derived** from `account_transactions`, synced transactionally; never written outside that transaction |
| is_active | boolean default true | |
| deleted_at | timestamp nullable | |
| timestamps | | |

#### 3.2.7 `account_transactions` (authoritative cash-flow ledger — append-only)
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| account_id | bigint FK → accounts, restrictOnDelete | index |
| type | enum(`in`,`out`) | |
| amount | decimal(12,2) | always positive; sign implied by `type` |
| balance_after | decimal(12,2) | snapshot for audit/debugging, not authoritative — the ledger sum is authoritative |
| description | varchar(255) nullable | |
| reference_type | varchar(100) nullable | polymorphic: `AccountOpeningBalance`, `Sale`, `Purchase`, `AccountTransfer`, `SaleVoidReversal`, `PurchaseVoidReversal` |
| reference_id | bigint nullable | |
| user_id | bigint FK → users, restrictOnDelete | |
| transaction_date | date | indexable for date filtering |
| created_at | timestamp | append-only, never edited |

Indexes: `(account_id, transaction_date)`, `(reference_type, reference_id)`.

**Reconciliation formula:** `accounts.balance == SUM(CASE WHEN type='in' THEN amount ELSE -amount END) WHERE account_id = X` (§3.1, §6.8).

#### 3.2.8 `account_transfers`
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| from_account_id | bigint FK → accounts, restrictOnDelete | index |
| to_account_id | bigint FK → accounts, restrictOnDelete | index |
| amount | decimal(12,2) | |
| description | varchar(255) nullable | |
| source_transaction_id | bigint FK → account_transactions, nullable, restrictOnDelete | set once, immediately after the linked `account_transactions` row is created (§6.3) — explicitly identifies the `out` side, never inferred |
| destination_transaction_id | bigint FK → account_transactions, nullable, restrictOnDelete | set once, immediately after the linked `account_transactions` row is created (§6.3) — explicitly identifies the `in` side, never inferred |
| idempotency_key | varchar(100) nullable unique | client-generated (e.g. UUID) per transfer form submission; the unique constraint rejects a duplicate/retried submission at the database level (§0.1) |
| user_id | bigint FK → users, restrictOnDelete | |
| transfer_date | date | |
| created_at | timestamp | the header row itself is written once and its two `*_transaction_id` columns are filled in immediately within the same transaction (§6.3) — after that point, like every other ledger-adjacent row in this schema, it is never changed again |

Each transfer produces exactly two `account_transactions` rows (`out` on `from_account_id`, `in` on `to_account_id`), both referencing this row via `reference_type = AccountTransfer`, and — per §0.1 — each is additionally pinned back by `source_transaction_id`/`destination_transaction_id`, so the source/destination side is always an explicit column lookup, never a derived comparison. Money is conserved: the two linked rows always net to zero (§6.3).

#### 3.2.9 `suppliers`
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| name | varchar(255) | index |
| phone | varchar(30) nullable | |
| email | varchar(255) nullable | |
| address | text nullable | |
| is_active | boolean default true | |
| deleted_at | timestamp nullable | |
| timestamps | | |

#### 3.2.10 `sales`
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| invoice_number | varchar(50) unique | generated, e.g. `INV-00001` (prefix from `settings`) |
| user_id | bigint FK → users, restrictOnDelete | cashier |
| account_id | bigint FK → accounts, restrictOnDelete | where money went |
| subtotal | decimal(12,2) | |
| discount_amount | decimal(12,2) default 0 | |
| tax_amount | decimal(12,2) default 0 | |
| total_amount | decimal(12,2) | |
| paid_amount | decimal(12,2) | **must equal `total_amount`** for `status = completed` (§0.1, full-payment-only) |
| status | enum(`completed`,`void`) default `completed` | |
| sale_date | timestamp | |
| voided_at | timestamp nullable | set only by the void workflow (§6.7) |
| voided_by | bigint FK → users, nullOnDelete, nullable | |
| void_reason | varchar(255) nullable | required when `status = void` at the application level |
| refund_account_id | bigint FK → accounts, nullOnDelete, nullable | only set when the void's reversal had to come from a different account than `account_id` because the original account's balance was insufficient (§0.1, §6.7); `null` means the reversal used `account_id` itself |
| timestamps | | |

Indexes: `(invoice_number)` unique, `(sale_date)`, `(user_id)`, `(status)`.

Purchases do not need an equivalent column: a Purchase Void always *credits* money back to `account_id`, which can never drive a balance negative, so there is never a need to pick an alternate account (§0.1).

#### 3.2.11 `sale_items`
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| sale_id | bigint FK → sales, cascadeOnDelete (only ever deleted together with its never-deleted parent — i.e. in practice never) | index |
| product_id | bigint FK → products, restrictOnDelete | |
| quantity | decimal(12,3) | |
| unit_price | decimal(12,2) | price at time of sale (never re-read live product price for history) |
| discount_amount | decimal(12,2) default 0 | |
| tax_amount | decimal(12,2) default 0 | |
| line_total | decimal(12,2) | |

#### 3.2.12 `purchases`
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| invoice_number | varchar(50) unique | e.g. `PUR-00001` (prefix from `settings`) |
| supplier_id | bigint FK → suppliers, restrictOnDelete | |
| user_id | bigint FK → users, restrictOnDelete | |
| account_id | bigint FK → accounts, restrictOnDelete | |
| subtotal | decimal(12,2) | |
| total_amount | decimal(12,2) | |
| paid_amount | decimal(12,2) | **must equal `total_amount`** for `status = completed` (§0.1) |
| status | enum(`completed`,`void`) default `completed` | |
| purchase_date | timestamp | |
| voided_at | timestamp nullable | |
| voided_by | bigint FK → users, nullOnDelete, nullable | |
| void_reason | varchar(255) nullable | |
| timestamps | | |

Indexes: `(invoice_number)` unique, `(purchase_date)`, `(status)`.

#### 3.2.13 `purchase_items`
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| purchase_id | bigint FK → purchases | |
| product_id | bigint FK → products, restrictOnDelete | |
| quantity | decimal(12,3) | |
| unit_cost | decimal(12,2) | cost at time of purchase |
| line_total | decimal(12,2) | |

#### 3.2.14 `stock_adjustments` (thin, non-authoritative metadata — see §0.1)
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| product_id | bigint FK → products, restrictOnDelete | |
| user_id | bigint FK → users, restrictOnDelete | |
| type | enum(`increase`,`decrease`) | classification only — not the authoritative quantity math |
| quantity | decimal(12,3) | the amount requested |
| reason | varchar(255) | required |
| created_at | timestamp | append-only |

**Deliberately does not store `quantity_before`/`quantity_after`.** Those values exist exactly once, on the paired `stock_movements` row (`reference_type = StockAdjustment`, `reference_id = stock_adjustments.id`) created in the same transaction. Every UI/report reads before/after quantities from `stock_movements`, never from this table, so the two can never disagree (§0.1).

#### 3.2.15 `activity_log` (from `spatie/laravel-activitylog`)
Standard package table — logs auth events, permission changes, voids, account transfers, etc.

### 3.3 Relationships (summary)
- `categories` 1—N `products`
- `products` 1—N `stock_movements`, 1—N `sale_items`, 1—N `purchase_items`, 1—N `stock_adjustments`
- `accounts` 1—N `account_transactions`, 1—N `sales`, 1—N `purchases`, 1—N `account_transfers` (as `from_account_id` and separately as `to_account_id`)
- `suppliers` 1—N `purchases`
- `sales` 1—N `sale_items`; `purchases` 1—N `purchase_items`
- `users` 1—N `sales`, `purchases`, `stock_adjustments`, `account_transactions`, `account_transfers` (as actor)
- `sales`/`purchases` → `account_transactions` and `stock_movements` via polymorphic `reference_type`/`reference_id`
- `stock_adjustments` → `stock_movements` via `reference_type = StockAdjustment` (one adjustment produces exactly one stock movement)
- `account_transfers` → two `account_transactions` rows via `reference_type = AccountTransfer`, additionally pinned by the explicit `source_transaction_id`/`destination_transaction_id` columns (§0.1, §3.2.8)
- `sales` → `accounts` via an optional second FK, `refund_account_id`, used only when a Sale Void had to draw its reversal from a different account than the original `account_id` (§0.1, §6.7)

### 3.4 ERD (Mermaid)

```mermaid
erDiagram
    USERS ||--o{ SALES : "cashier"
    USERS ||--o{ PURCHASES : "performed by"
    USERS ||--o{ STOCK_ADJUSTMENTS : "performed by"
    USERS ||--o{ ACCOUNT_TRANSACTIONS : "performed by"
    USERS ||--o{ STOCK_MOVEMENTS : "performed by"
    USERS ||--o{ ACCOUNT_TRANSFERS : "performed by"

    CATEGORIES ||--o{ PRODUCTS : "classifies"

    PRODUCTS ||--o{ SALE_ITEMS : "sold as"
    PRODUCTS ||--o{ PURCHASE_ITEMS : "purchased as"
    PRODUCTS ||--o{ STOCK_MOVEMENTS : "tracks"
    PRODUCTS ||--o{ STOCK_ADJUSTMENTS : "adjusted"

    ACCOUNTS ||--o{ ACCOUNT_TRANSACTIONS : "ledger"
    ACCOUNTS ||--o{ SALES : "receives into"
    ACCOUNTS ||--o{ PURCHASES : "paid from"
    ACCOUNTS ||--o{ ACCOUNT_TRANSFERS : "source account"
    ACCOUNTS ||--o{ ACCOUNT_TRANSFERS : "destination account"
    ACCOUNTS ||--o{ SALES : "alternate refund account (void)"
    ACCOUNT_TRANSACTIONS ||--o| ACCOUNT_TRANSFERS : "source transaction"
    ACCOUNT_TRANSACTIONS ||--o| ACCOUNT_TRANSFERS : "destination transaction"

    SUPPLIERS ||--o{ PURCHASES : "sold to shop"

    SALES ||--o{ SALE_ITEMS : "contains"
    PURCHASES ||--o{ PURCHASE_ITEMS : "contains"

    SALES ||--o| ACCOUNT_TRANSACTIONS : "generates"
    PURCHASES ||--o| ACCOUNT_TRANSACTIONS : "generates"
    SALES ||--o{ STOCK_MOVEMENTS : "generates"
    PURCHASES ||--o{ STOCK_MOVEMENTS : "generates"
    STOCK_ADJUSTMENTS ||--|| STOCK_MOVEMENTS : "produces exactly one"
    ACCOUNT_TRANSFERS ||--o{ ACCOUNT_TRANSACTIONS : "produces exactly two"

    USERS {
        bigint id PK
        string name
        string email
        string password
        boolean is_active
        timestamp deleted_at
    }
    CATEGORIES {
        bigint id PK
        string name
        string slug
    }
    SETTINGS {
        bigint id PK
        string business_name
        string currency_code
        decimal default_tax_rate
        boolean allow_negative_stock
        boolean allow_negative_account_balance
        string invoice_prefix
        string purchase_invoice_prefix
    }
    PRODUCTS {
        bigint id PK
        bigint category_id FK
        string name
        string sku
        string barcode
        decimal cost_price
        decimal selling_price
        decimal tax_rate
        decimal current_stock
        decimal reorder_level
        boolean is_active
        timestamp deleted_at
    }
    STOCK_MOVEMENTS {
        bigint id PK
        bigint product_id FK
        string type
        decimal quantity_before
        decimal quantity_change
        decimal quantity_after
        string reference_type
        bigint reference_id
        string reason
        bigint user_id FK
    }
    ACCOUNTS {
        bigint id PK
        string name
        string type
        decimal opening_balance
        decimal balance
        boolean is_active
        timestamp deleted_at
    }
    ACCOUNT_TRANSACTIONS {
        bigint id PK
        bigint account_id FK
        string type
        decimal amount
        decimal balance_after
        string description
        string reference_type
        bigint reference_id
        bigint user_id FK
        date transaction_date
    }
    ACCOUNT_TRANSFERS {
        bigint id PK
        bigint from_account_id FK
        bigint to_account_id FK
        decimal amount
        string description
        bigint source_transaction_id FK
        bigint destination_transaction_id FK
        string idempotency_key
        bigint user_id FK
        date transfer_date
    }
    SUPPLIERS {
        bigint id PK
        string name
        string phone
        string email
        boolean is_active
        timestamp deleted_at
    }
    SALES {
        bigint id PK
        string invoice_number
        bigint user_id FK
        bigint account_id FK
        decimal subtotal
        decimal discount_amount
        decimal tax_amount
        decimal total_amount
        decimal paid_amount
        string status
        timestamp sale_date
        timestamp voided_at
        bigint voided_by FK
        string void_reason
        bigint refund_account_id FK
    }
    SALE_ITEMS {
        bigint id PK
        bigint sale_id FK
        bigint product_id FK
        decimal quantity
        decimal unit_price
        decimal line_total
    }
    PURCHASES {
        bigint id PK
        string invoice_number
        bigint supplier_id FK
        bigint user_id FK
        bigint account_id FK
        decimal subtotal
        decimal total_amount
        decimal paid_amount
        string status
        timestamp purchase_date
        timestamp voided_at
        bigint voided_by FK
        string void_reason
    }
    PURCHASE_ITEMS {
        bigint id PK
        bigint purchase_id FK
        bigint product_id FK
        decimal quantity
        decimal unit_cost
        decimal line_total
    }
    STOCK_ADJUSTMENTS {
        bigint id PK
        bigint product_id FK
        bigint user_id FK
        string type
        decimal quantity
        string reason
    }
```

---

## 4. SOLID Principles — Applied Strategy

- **Single Responsibility**: Controllers only handle HTTP concerns (validate request, call a Service, return a response). All business logic (stock math, balance math, invoice numbering, void reversal, transfer orchestration) lives in Service classes. Models hold relationships/casts/scopes only, not business rules.
- **Open/Closed**: Discount/tax calculation and invoice numbering are implemented behind small interfaces (`DiscountStrategy`, `TaxCalculator`, `InvoiceNumberGenerator`) so new rules (e.g., tiered discounts, VAT variants) can be added as new classes without editing existing sale logic.
- **Liskov Substitution**: Any `StockMovementSource` (opening stock, Sale, Purchase, StockAdjustment, void reversal) implementing a shared `AffectsStockInterface` must be fully substitutable wherever stock-affecting records are processed — no subtype may violate the parent contract (e.g., all must respect the `allow_negative_stock` guard identically).
- **Interface Segregation**: Separate narrow interfaces instead of one "god" repository interface — e.g., `ProductStockRepositoryInterface` (stock reads/writes) is distinct from `ProductCatalogRepositoryInterface` (CRUD/listing), so a class needing only stock lookups doesn't depend on catalog-management methods.
- **Dependency Inversion**: Controllers depend on Service **interfaces** (bound in a `AppServiceProvider` or dedicated `DomainServiceProvider`), not concrete classes — enabling test doubles and future swap (e.g., swapping the barcode generator library) without touching call sites.

## 5. Design Pattern Strategy (used only where they add real value)

| Pattern | Where used | Why |
|---|---|---|
| **Repository Pattern** | `ProductRepository`, `AccountRepository`, `StockMovementRepository`, `AccountTransactionRepository` | Isolates Eloquent query details from Services; makes Services unit-testable with fakes |
| **Service Layer** | `SaleService`, `PurchaseService`, `StockAdjustmentService`, `AccountService`, `AccountTransferService`, `DashboardService` | Encapsulates each multi-step business transaction (the core of §6 workflows); this is the most load-bearing pattern in the whole app |
| **Strategy Pattern** | `TaxCalculator` / `DiscountStrategy` interfaces with concrete implementations (flat %, fixed amount, none) | Lets checkout swap tax/discount rules without branching logic in `SaleService` |
| **Factory Pattern** | `InvoiceNumberGeneratorFactory` (sale vs. purchase numbering, prefixes read from `settings`), `BarcodeGeneratorFactory` (symbology choice) | Centralizes object creation logic that may vary by config |
| **Observer Pattern** | Laravel Model Events/Observers: `ProductObserver` (clears dashboard cache on stock change), `SaleObserver` (triggers low-stock notification check after sale) | Decouples side effects from the core service logic |
| **Adapter Pattern** | `BarcodeGeneratorInterface` wrapping the chosen barcode library; `PdfRendererInterface` wrapping dompdf/Spatie PDF | Insulates the app from a specific third-party package's API, easing future swaps |
| **Command Pattern** | "Complete Sale," "Complete Purchase," and "Void Sale/Purchase" as invokable Action classes (`CompleteSaleAction`, `VoidSaleAction`) called by both the Blade-page AJAX controller and (later) a dedicated API controller | Reuses the same business operation from multiple entry points |
| **Policy Pattern** | Laravel Authorization Policies (`ProductPolicy`, `SalePolicy`, `PurchasePolicy`, `AccountPolicy`, `StockAdjustmentPolicy`, `AccountTransferPolicy`) | Native Laravel mechanism, directly satisfies "role-based permissions" requirement; void and transfer specifically gated to Admin/Manager |
| **Dependency Injection** | Throughout — services/repositories injected via constructor, bound to interfaces in a provider | Core to testability and DIP above |

**Explicitly not used:** State Pattern (sale/purchase `status` only has two simple states — `completed`/`void` — a full State Pattern would be overengineering for this; a simple enum + policy check is sufficient and follows KISS). **Also explicitly not built:** a `Payments`/dues subsystem and a `Returns` subsystem (§0.1) — both out of MVP scope.

---

## 6. Critical Business Logic — Transaction Design

### 6.0 Non-Negotiable Business Rules

These hold for every workflow below without exception:

1. **Server-side calculation is authoritative.** Any total/subtotal/tax/discount computed in vanilla JS is for on-screen user experience only; the server always independently recalculates from current database values before persisting anything.
2. **Every stock change creates a `stock_movements` row.** There is no code path that changes `products.current_stock` without one.
3. **Every account balance change creates an `account_transactions` row.** There is no code path that changes `accounts.balance` without one.
4. **Ledger rows (`stock_movements`, `account_transactions`, `account_transfers`) are append-only.** They are never updated or deleted after creation.
5. **Related stock and accounting operations are atomic.** Each workflow below runs inside exactly one `DB::transaction()`; if any step fails, everything in that workflow rolls back together.
6. **Completed historical transactions (`sales`, `purchases`) are never silently edited or deleted.** The only way to reverse one is the Void workflow (§6.7), which adds compensating rows and never touches the originals.
7. **Reconciliation commands (§6.8) must be able to detect, not silently hide, any discrepancy** between a cached column and its ledger.

### 6.1 Opening Balance (`AccountService::createAccount()`)
1. Validate account data (name, type, **opening balance ≥ 0 — negative opening balances are rejected by validation; MVP does not support an account starting in debt, §0.1**).
2. Begin DB transaction.
3. Insert `accounts` row with `balance = 0` initially.
4. If `opening_balance > 0`: insert one `account_transactions` row (`type = in`, `amount = opening_balance`, `reference_type = AccountOpeningBalance`, `reference_id = account.id`, `description = "Opening Balance"`), then set `accounts.balance = opening_balance`.
5. If `opening_balance == 0`: no ledger row is created — the account simply starts with an empty, consistent ledger (sum of zero rows = 0 = cached balance).
6. Commit.

### 6.2 Opening Stock (`ProductService::createProduct()`)
1. Validate product data, including optional `initial_stock` (≥ 0, decimal(12,3)).
2. Begin DB transaction.
3. Insert `products` row with `current_stock = 0` initially.
4. If `initial_stock > 0`: insert one `stock_movements` row (`type = opening_stock`, `quantity_before = 0`, `quantity_change = +initial_stock`, `quantity_after = initial_stock`, `reference_type = ProductOpeningStock`, `reference_id = product.id`, `user_id = creator`), then set `products.current_stock = initial_stock`.
5. If `initial_stock == 0`: no ledger row is created, consistent with the same empty-ledger-equals-zero rule as §6.1.
6. Commit.

### 6.3 Account Transfer (`AccountTransferService::transfer()`)
1. Validate: `from_account_id != to_account_id`, `amount > 0`, both accounts active, and the request carries a client-generated `idempotency_key`.
2. **Idempotency check** (before opening the main transaction, and again enforced by the DB's unique constraint as the final guard): if an `account_transfers` row already exists with this `idempotency_key`, return its existing result instead of processing anything twice — this is what makes a double-click or network-retried submission safe.
3. Begin DB transaction.
4. Lock both `accounts` rows for update, **in ascending `id` order** regardless of which is "from" and which is "to" (§6.4) — prevents deadlock against a simultaneous reverse-direction transfer.
5. Re-check the source account's balance ≥ amount after locking (abort with a domain exception if insufficient — no overdraft).
6. Insert `account_transfers` row (with `idempotency_key`; the column's unique constraint rejects a race where two requests both passed step 2 at the same instant).
7. Insert `account_transactions` row #1 ("source leg"): `account_id = from_account_id`, `type = out`, `reference_type = AccountTransfer`, `reference_id = transfer.id`. Decrement `accounts.balance` on the source.
8. Insert `account_transactions` row #2 ("destination leg"): `account_id = to_account_id`, `type = in`, same `reference_type`/`reference_id`. Increment `accounts.balance` on the destination.
9. **Link both legs back explicitly**: `UPDATE account_transfers SET source_transaction_id = <row #1 id>, destination_transaction_id = <row #2 id> WHERE id = transfer.id` — this is the one allowed "fill-in" update on this row, done immediately within the same transaction, never touched again afterward (§0.1, §3.2.8). From this point on, which row is the source and which is the destination is always read from these two explicit columns, never inferred.
10. Commit. The two rows always net to zero system-wide — no money created or destroyed.

### 6.4 POS Sale (`SaleService::completeSale()`)
1. Validate cart: products exist, are active, quantities > 0.
2. **Aggregate duplicate product IDs** in the submitted cart into a single line per product before any locking — a cart that (through a UI bug or a crafted request) lists the same product twice must not lock or decrement it twice.
3. **Sort the aggregated line items by `product_id` ascending** — this fixed lock order, applied identically in every workflow that touches products (§6.5, §6.7), is what prevents cross-workflow deadlocks when two concurrent sales/purchases touch overlapping products in different cart orders.
4. Begin `DB::transaction($callback, attempts: 3)` — Laravel's built-in transaction retry handles a MySQL deadlock (SQLSTATE 40001) by automatically re-running the whole closure up to 3 times before giving up.
5. Lock each product row in that order (`lockForUpdate()`) and re-check stock; if `current_stock - quantity < 0` and `settings.allow_negative_stock` is `false`, abort the whole transaction with a domain exception (no partial sale).
6. Create `sales` row (status `completed`, `paid_amount` validated equal to the server-computed `total_amount` — §0.1, §6.0).
7. Create `sale_items` rows (price snapshotted from the product at time of sale).
8. For each line: insert `stock_movements` (`type = sale`, negative `quantity_change`, `reference_type = Sale`) and decrement `products.current_stock`.
9. Lock the selected `accounts` row; increment `accounts.balance`; insert `account_transactions` (`type = in`, `reference_type = Sale`).
10. Commit transaction.
11. Outside the transaction: generate invoice/receipt (PDF) and fire `SaleCompleted` event (for notifications/activity log) — kept outside so a slow PDF render never holds a DB lock.

### 6.5 Purchase (`PurchaseService::completePurchase()`)
1. Validate supplier + line items; aggregate duplicate product IDs; sort by `product_id` ascending (same rationale as §6.4).
2. Begin `DB::transaction($callback, attempts: 3)`.
3. Create `purchases` + `purchase_items` (`paid_amount` validated equal to `total_amount` — §0.1).
4. Lock each product row in order; for each line: insert `stock_movements` (`type = purchase`, positive `quantity_change`, `reference_type = Purchase`), increment `products.current_stock`.
5. Lock selected `accounts` row; decrement `accounts.balance`; insert `account_transactions` (`type = out`, `reference_type = Purchase`).
6. Commit. Outside the transaction: generate purchase invoice document, fire `PurchaseCompleted` event.

### 6.6 Stock Adjustment (`StockAdjustmentService::adjust()`)
1. Validate product, quantity, and that `reason` is non-empty.
2. Begin DB transaction.
3. Lock the product row; compute `quantity_before`/`quantity_after`; if the result would go negative and `settings.allow_negative_stock` is `false`, abort.
4. Insert the thin `stock_adjustments` row (`type`, `quantity`, `reason`, `user_id` — no before/after columns, §0.1/§3.2.14).
5. Insert the paired `stock_movements` row (`type = adjustment_increase`/`adjustment_decrease`, full `quantity_before`/`quantity_after`, `reference_type = StockAdjustment`, `reference_id = stock_adjustments.id`).
6. Update `products.current_stock` from that same movement.
7. Commit — both rows are written together in the same transaction, so they can never disagree.

### 6.7 Void Sale / Void Purchase (`SaleService::voidSale()` / `PurchaseService::voidPurchase()`)
Authorization: Admin/Manager only (`SalePolicy::void` / `PurchasePolicy::void`), `void_reason` required.

1. Load and **lock** the sale/purchase row (`lockForUpdate()`) *before* checking anything — this closes the race where two requests both read `status = completed` before either writes.
2. With the lock held, reject if `status` is not `completed` (i.e., already `void`, or — not possible in this schema, but checked defensively — any other state).
3. Begin `DB::transaction($callback, attempts: 3)` (the lock from step 1 is acquired and held inside this same transaction in the real implementation; it is described as a separate step here only for clarity).
4. Lock the related product rows (sorted by `product_id` ascending, §6.4) and its related account row(s).
5. **For Sale Void only — refund-account resolution, before any ledger rows are written:**
   - Default target account for the reversal = the sale's original `account_id`.
   - After locking it, check its balance ≥ the sale's `total_amount`. If sufficient, proceed with that account.
   - If insufficient, and the void request supplies an explicit `refund_account_id` (a different active account the Admin/Manager has chosen), lock *that* account instead (in ascending-ID order alongside the other locked rows, §6.4) and verify *its* balance ≥ `total_amount`.
   - If still insufficient, and `settings.allow_negative_account_balance` is `false` (the default), **abort the whole void** with a domain exception explaining that the original sale's proceeds have already been spent and a different, sufficiently-funded account must be chosen — no money is ever invented to force the reversal through (§0.1).
   - Record which account was actually used in `sales.refund_account_id` (left `null` if the original account was sufficient).
6. **Stock reversal, with a guard:**
   - Voiding a **sale** restores stock: insert `stock_movements` (`type = sale_void_reversal`, positive `quantity_change` equal to the original sold quantity, `reference_type = SaleVoidReversal`, `reference_id = sale.id`), increment `products.current_stock`. This direction can never go negative, so no guard is needed here.
   - Voiding a **purchase** removes the stock it had added: insert `stock_movements` (`type = purchase_void_reversal`, negative `quantity_change`, `reference_type = PurchaseVoidReversal`, `reference_id = purchase.id`), decrement `products.current_stock`. **Guard**: if this would drive `current_stock` below zero and `settings.allow_negative_stock` is `false`, the whole void is aborted with a domain exception telling the user the received stock has already been partially consumed and must be resolved via a Stock Adjustment first (§2.6 risk).
7. **Account reversal** (opposite direction of the original transaction, against the account resolved in step 5 for a sale, or the original `account_id` for a purchase — which, per §0.1, never needs an alternate): voiding a sale removes money (`account_transactions`, `type = out`, `reference_type = SaleVoidReversal`, `reference_id = sale.id`); voiding a purchase restores money (`type = in`, `reference_type = PurchaseVoidReversal`, `reference_id = purchase.id`). Update `accounts.balance` accordingly.
8. **Atomic status transition** (the idempotency guarantee, §0.1): `UPDATE sales SET status = 'void', voided_at = now(), voided_by = user, void_reason = ..., refund_account_id = ... WHERE id = ? AND status = 'completed'` (same shape for `purchases`). Check exactly one row was affected; if zero, another request won the race (or it was already void) — roll back and return the same "already voided" error as step 2, having written no ledger rows at all in this attempt.
9. Commit. Fire `SaleVoided`/`PurchaseVoided` event (activity log, including which account absorbed the reversal).

**The original `sales`/`purchases`/`sale_items`/`purchase_items`/`stock_movements`/`account_transactions` rows are never edited** — a void is purely additive, consistent with §6.0 rule 6. **No two reversal attempts for the same sale/purchase can both succeed** — the lock in step 1 plus the conditional update in step 8 together make the whole operation idempotent (§0.1).

### 6.8 Reconciliation Commands
Two scheduled Artisan commands recompute each cached column from its ledger and compare:
- `accounts:reconcile` — for every account, computes `SUM(CASE WHEN type='in' THEN amount ELSE -amount END)` from `account_transactions` and compares it to `accounts.balance`.
- `stock:reconcile` — for every product, computes `SUM(quantity_change)` from `stock_movements` and compares it to `products.current_stock`.

Either command logs any mismatch (via `spatie/laravel-activitylog`) and alerts an Admin; it does **not** silently auto-correct the cached value without that log entry, so a bug is always surfaced rather than hidden. (Given rule 2/3 in §6.0, a mismatch should never occur in correctly-written code — these commands exist specifically to catch the case where it does.) Both commands are extended per §6.9 to also run the polymorphic-reference integrity scan in the same pass.

### 6.9 Polymorphic Reference Integrity
Because `reference_type`/`reference_id` on `stock_movements` and `account_transactions` are polymorphic, MySQL cannot enforce them with a real foreign key — the integrity check that exists instead is split across two layers:

1. **At write time (application-level, inside the same transaction as every workflow in §6.1–§6.7):** before any `stock_movements`/`account_transactions` row is inserted with a given `reference_type`/`reference_id`, the Service writing it must already hold (or have just created, in the same transaction) the exact row that pair identifies — a reference is never written from a client-supplied ID that hasn't been loaded and locked server-side. This makes an orphaned reference a programming bug, not a possible user input.
2. **At reconciliation time (`accounts:reconcile` / `stock:reconcile`, §6.8), as a second line of defense**, each command additionally:
   - Scans for **orphaned references** — any `reference_id` whose target row (by `reference_type`) no longer resolves (e.g. a `Sale` row referenced by a `stock_movements` entry that somehow no longer exists — which, given §3.1's hard-delete ban, should be structurally impossible, but the scan exists to catch the impossible-in-theory case).
   - Scans for **duplicate reversal reference sets** — more than one `SaleVoidReversal`/`PurchaseVoidReversal`-referenced group of rows for the same `sale_id`/`purchase_id`, which would mean the Void Idempotency guarantee (§0.1, §6.7) was somehow bypassed.

Any finding from either scan is logged exactly like a balance/stock mismatch (§6.8) — surfaced to an Admin, never silently corrected.

---

## 7. Security Strategy

- **Authentication**: Laravel's native session-based authentication (manual Blade login/register/password-reset views backed by Laravel's `Auth` facade/guards, or Fortify's backend actions with custom Blade views) — appropriate since this is a server-rendered Blade app, not a public API.
- **Authorization**: Policies for every model (`ProductPolicy`, `SalePolicy`, `PurchasePolicy`, `AccountPolicy`, `AccountTransferPolicy`, `StockAdjustmentPolicy`, `SupplierPolicy`) + `spatie/laravel-permission` roles (Admin, Manager, Cashier) mapped to abilities (e.g., only Admin/Manager can edit accounts, transfer funds, or void sales/purchases; Cashier can only create sales).
- **Input validation**: Laravel Form Requests for every write endpoint (`StoreProductRequest`, `CompleteSaleRequest`, `VoidSaleRequest`, `AccountTransferRequest`, etc.).
- **Server-side price/total authority** (§6.0 rule 1): the server always recalculates subtotal/tax/discount/total from current product prices and quantities; it never trusts a client-submitted total, and `paid_amount` is validated against that server-computed total, not the client's.
- **SQL injection**: Eloquent/Query Builder parameter binding only; no raw string-interpolated SQL.
- **XSS**: Blade's automatic `{{ }}` escaping; no `{!! !!}` on user-controlled data; all vanilla JS DOM insertion uses `textContent`/safe DOM APIs rather than `innerHTML` with untrusted data; sanitize any rich text fields if added later.
- **CSRF**: Laravel's built-in CSRF middleware for all Blade form submissions; for `fetch()`-based AJAX requests, the CSRF token is read from a `<meta>` tag in the layout and sent as the `X-CSRF-TOKEN` header on every POST/PUT/DELETE request.
- **File upload validation**: product images validated server-side on MIME type and file extension (not just the client-reported content type), a maximum file size, and re-encoded/stored under a generated filename (never the user-supplied original filename) to prevent path traversal or executable upload disguised as an image.
- **Mass assignment**: explicit `$fillable` (never `$guarded = []`) on every model.
- **Concurrency**: deterministic row-level locking as described in §6.4–§6.7; unique DB constraints as a last line of defense (e.g., unique `sku`/`barcode`/`invoice_number`).
- **Audit logging**: `spatie/laravel-activitylog` on sensitive models + custom logging on voids, account transfers, and reconciliation mismatches.
- **Secrets/config**: `.env` never committed (already correctly gitignored); production `APP_DEBUG=false`.
- **Backups**: recommend `spatie/laravel-backup` scheduled nightly, stored off-server.

---

## 8. Performance Strategy

- **Eager loading**: always eager-load relationships used in listings (`Product::with('category')`, `Sale::with('items.product','user','account')`) to avoid N+1 queries — enforce via `Model::preventLazyLoading()` in non-production environments during development.
- **Pagination**: all index listings (products, sales, purchases, stock movements, account transactions, transfers) paginated (default 15–25/page), never loaded in full.
- **Indexing**: as specified per table in §3.2 — especially `sku`, `barcode`, `invoice_number`, date columns used for filtering, `status`, and foreign keys.
- **Caching**: Dashboard summary cached for a short TTL (e.g., 60s) via `Cache::remember()`, invalidated on relevant writes through Observers.
- **Query optimization**: dashboard aggregates computed with single grouped queries (`SUM`, `COUNT`) rather than looping in PHP.
- **Database choice**: MySQL (InnoDB) in both development and production for proper concurrent write handling and row-level locking.

---

## 9. Testing Strategy

| Type | Scope | Example |
|---|---|---|
| Unit | Service/Strategy classes in isolation, repositories mocked | `SaleServiceTest::it_rejects_sale_when_stock_insufficient()` |
| Feature | HTTP endpoint behavior end-to-end against test DB (both full-page Blade routes and JSON AJAX endpoints) | `test_cashier_can_complete_a_sale_and_see_invoice()` |
| Integration | Multi-step workflows across Service + DB | Full sale → stock movement → account transaction chain assertion |
| Database | Migration integrity, constraint enforcement | Unique SKU violation throws, FK restrict prevents deleting a product with sales |
| Authorization | Policy-gated actions per role | Cashier forbidden from editing accounts, transferring funds, or voiding; Manager allowed |
| **Opening Stock** | Creating a product with `initial_stock > 0` produces exactly one `opening_stock` movement and `current_stock` matches it; `initial_stock = 0` produces no movement | `it_creates_opening_stock_movement_on_product_creation()` |
| **Opening Balance** | Creating an account with `opening_balance > 0` produces exactly one `AccountOpeningBalance` ledger row and `balance` matches it; a negative `opening_balance` is rejected by validation | `it_creates_opening_balance_transaction_on_account_creation()`, `it_rejects_negative_opening_balance()` |
| **Stock Adjustment** | Reason required; `stock_adjustments` and its paired `stock_movements` row are created in the same transaction and always agree; negative-stock guard respected | `it_keeps_adjustment_and_movement_in_sync()` |
| **Sale** | Stock decrement, balance increment, invoice number uniqueness, insufficient-stock rejection (full transaction rollback, not partial), `paid_amount != total_amount` rejected | |
| **Purchase** | Stock increment, balance decrement, supplier history updates, `paid_amount != total_amount` rejected | |
| **Sale Void** | Reversing stock_movements/account_transactions created correctly; original rows untouched; cannot void an already-void sale; unauthorized role rejected; **refund falls back to an alternate `refund_account_id` when the original account's balance is insufficient; blocked with no money invented when no account has sufficient balance and `allow_negative_account_balance` is false** | `it_reverses_stock_and_balance_without_editing_original_rows()`, `it_uses_alternate_refund_account_when_original_is_insufficient()`, `it_blocks_void_when_no_account_has_sufficient_balance()` |
| **Purchase Void** | Same as Sale Void, plus: void blocked when reversing would drive stock negative and `allow_negative_stock` is false; confirms the money-side reversal never needs (or offers) an alternate account, since crediting money back can never go negative | `it_blocks_void_when_stock_already_consumed()` |
| **Void Idempotency** | Two concurrent/duplicate void requests for the same sale/purchase — exactly one succeeds, the other is rejected as "already voided," and only one set of reversal ledger rows exists afterward; the atomic `WHERE status = 'completed'` conditional update is verified to affect zero rows on the loser | `it_rejects_duplicate_void_request_without_double_reversal()` |
| **Account Transfer** | Two linked ledger rows created, net zero across the system, insufficient-balance rejected, deadlock-safe lock ordering verified under concurrency; `source_transaction_id`/`destination_transaction_id` correctly identify each leg; a duplicate submission with the same `idempotency_key` is rejected and processes the transfer only once | `it_transfers_without_creating_or_destroying_money()`, `it_rejects_duplicate_transfer_with_same_idempotency_key()` |
| **Polymorphic Reference Integrity** | Reconciliation detects an artificially-introduced orphaned `reference_id` and a duplicated void-reversal reference set, logging both without silently correcting them | `it_detects_orphaned_ledger_reference()`, `it_detects_duplicate_void_reversal_reference_set()` |
| **Product Unit Immutability** | A product with existing stock history (including just its own opening stock) rejects a `unit` change in `UpdateProductRequest`; a product with no history yet may still change it | `it_locks_product_unit_after_first_stock_movement()` |
| **Cash Flow Classification** | A dataset containing a sale, a purchase, an account transfer, and an opening balance produces income/expense totals that include only the sale and purchase (net of any void reversal) and explicitly exclude the transfer and the opening balance | `it_excludes_transfers_and_opening_balances_from_income_expense_totals()` |
| **Concurrent Sales** | Two simultaneous sales of the last unit — exactly one succeeds, the other is correctly rejected, no deadlock under the fixed lock order, `DB::transaction` retry recovers from a transient deadlock | |
| **Concurrent Purchases** | Simultaneous purchases on the same product correctly serialize via row locking without lost updates | |
| **Stock & Account Reconciliation** | `stock:reconcile` / `accounts:reconcile` detect an artificially introduced mismatch and log it; report no mismatch on a correctly-processed dataset | |
| **Role-based authorization** | Full matrix: Admin/Manager/Cashier × every sensitive action (void, transfer, account edit, user management) | |
| Performance | N+1 detection (`preventLazyLoading` in tests), index usage sanity checks on large seeded datasets | |

Recommended: seed a realistic dataset (hundreds of products, thousands of movements) via factories for performance/integration tests, including at least one product/account with non-trivial opening stock/balance to catch the reconciliation edge case directly.

---

## 10. Backend Architecture (layered)

```
HTTP Layer (Controllers — return Blade views for page loads,
             JSON responses for AJAX endpoints consumed by page-specific JS)
        ↓ depends on (interfaces)
Service Layer (SaleService, PurchaseService, StockAdjustmentService,
                AccountService, AccountTransferService, DashboardService)
        ↓ depends on (interfaces)
Repository Layer (ProductRepository, AccountRepository,
                   StockMovementRepository, AccountTransactionRepository,
                   SaleRepository, PurchaseRepository, ...)
        ↓
Eloquent Models (relationships, casts, scopes only — no business logic)
        ↓
Database (MySQL, InnoDB)

Cross-cutting: Policies (authorization), Form Requests (validation),
Observers (side effects), Events/Listeners (decoupled notifications),
Strategies (tax/discount), Factories (invoice numbers, barcodes),
Adapters (barcode lib, PDF lib), Reconciliation Artisan commands
```

## 11. Frontend Architecture

- **Blade** is the only templating layer — page layout/structure (admin shell, navigation, auth pages) built from a base layout (`layouts/app.blade.php`) plus reusable Blade components/partials (`components/button.blade.php`, `components/table.blade.php`, `components/modal.blade.php`, etc.) to keep markup DRY without introducing a component framework.
- **HTML5** semantic markup throughout (`<nav>`, `<main>`, `<table>`, `<form>`, `<dialog>` for modals where supported) rendered by Blade.
- **CSS3**: a small hand-written stylesheet set compiled/served via Vite (already installed) but containing **no utility framework** — e.g. `resources/css/base.css` (reset/typography), `resources/css/layout.css` (grid/flex page shell), `resources/css/components.css` (buttons, cards, tables, modals), `resources/css/pages/pos.css` (POS-screen-specific layout). Responsive behavior via plain CSS media queries.
- **Vanilla JavaScript (ES6+)**, organized as small ES6 modules under `resources/js/`, one per page/feature, loaded only on the pages that need them:
  - `resources/js/pos-cart.js` — the sales screen: product search/barcode input, cart state (add/update qty/remove), live subtotal/discount/tax/total calculation **for display only**, checkout submission via `fetch()`.
  - `resources/js/product-form.js` — client-side form helpers (image preview, barcode field behavior, optional initial-stock input) for product create/edit.
  - `resources/js/stock-adjustment.js` — live before/after quantity preview as the adjustment quantity is typed (purely a preview — the server computes the real values, §6.6).
  - `resources/js/purchase-form.js` — add/remove purchase line rows, running-total preview.
  - `resources/js/account-transfer.js` — simple two-account transfer form helper.
  - `resources/js/dashboard.js` — fetches dashboard stats/chart data via `fetch()` and renders them with the native `<canvas>` API (no charting library).
  - A shared `resources/js/csrf.js` helper that reads the CSRF `<meta>` tag and attaches the `X-CSRF-TOKEN` header to every `fetch()` call.
- Barcode scanning handled as rapid keyboard input into a focused search field, terminated by Enter — no special hardware SDK required for most USB/Bluetooth HID scanners; implemented with plain `addEventListener('keydown', ...)` logic in `pos-cart.js`.
- No component framework, virtual DOM, or build-time templating beyond Blade + Vite's asset bundling — Vite here only bundles/minifies the plain CSS/JS files, it does not introduce any JS framework.

## 12. Module Dependencies

```
Users/Roles ──────────────┐
                           ├──→ Stock Adjustment ──┐
Categories ──→ Products ───┤ (incl. Opening Stock) ├──→ Stock Movements ──→ Dashboard
  (Settings) ──────────────┤                       │
                           ├──→ Sales (POS) ────────┤──→ Void (Sale)
Accounts ──────────────────┤   (full payment only)  │
  (incl. Opening Balance)  └──→ Purchases ──────────┘──→ Void (Purchase)
Accounts ──────────────────→ Account Transfers ──→ Account Transactions ──→ Cash Flow ──→ Dashboard
Suppliers ─────────────────→ Purchases
```

**Build-order implication:** `Settings` and Auth/Roles come first (nothing else is safe to build without roles/policies). `Products`/`Categories` (with Opening Stock) and `Accounts` (with Opening Balance) must exist, and their ledgers proven consistent, before Stock Adjustment, Sales, or Purchases are built — because Sales/Purchases/Adjustments all extend the same stock/account ledger pattern. Void is built immediately after Sales/Purchases, reusing their exact locking and ledger conventions. Account Transfers can be built alongside Accounts since it only depends on the account ledger. Dashboard is last, since it aggregates everything else.

---

## 13. Development Roadmap (Phased)

Each phase below specifies: **1. Objective, 2. Features, 3. Database tables/migrations, 4. Backend classes, 5. Frontend Blade pages, 6. JavaScript modules, 7. Dependencies, 8. Validation, 9. Testing requirements, 10. Completion criteria.**

### Phase 0 — Project Foundation
1. **Objective**: Establish the base the rest of the app builds on.
2. **Features**: Git initialization; switch `DB_CONNECTION` to `mysql` and create the database; remove the default Tailwind/`@tailwindcss/vite` scaffolding and replace with plain CSS3 files; install `spatie/laravel-permission`, `spatie/laravel-activitylog`, barcode + PDF packages; build manual Blade auth views (login/register/password reset).
3. **Database**: `settings` table (single seeded row with sensible defaults, including `allow_negative_stock = false`).
4. **Backend classes**: `DomainServiceProvider` (interface bindings).
5. **Blade pages**: `layouts/app.blade.php`, `auth/login.blade.php`, `auth/register.blade.php`.
6. **JS modules**: `resources/js/csrf.js` (shared fetch helper).
7. **Dependencies**: none.
8. **Validation**: n/a (infrastructure phase).
9. **Testing**: smoke test that the app boots, migrations run, auth pages render, MySQL connection works.
10. **Completion criteria**: runnable skeleton with working login, empty dashboard shell, Tailwind fully removed, package set installed.

### Phase 1 — Users, Roles & Permissions
1. **Objective**: Secure the app before any business data exists.
2. **Features**: Admin/Manager/Cashier roles, user management (admin-only), permission seeding.
3. **Database**: `spatie/laravel-permission` package tables; `is_active` on `users`.
4. **Backend classes**: `RoleSeeder`, `UserPolicy`, `UserManagementController`.
5. **Blade pages**: `users/index.blade.php`, `users/create.blade.php`, `users/edit.blade.php` (admin-only).
6. **JS modules**: small inline confirm-dialog helper for deactivate actions (no dedicated file needed yet).
7. **Dependencies**: Phase 0.
8. **Validation**: `StoreUserRequest`/`UpdateUserRequest` (unique email, role assignment rules).
9. **Testing**: authorization tests per role; RoleSeeder idempotency test.
10. **Completion criteria**: working RBAC with at least 3 roles enforced on every subsequent module's routes.

### Phase 2 — Product Catalog, Categories & Opening Stock
1. **Objective**: Core product data model, including the opening-stock ledger workflow.
2. **Features**: §2.1 in full (CRUD, **opening stock on creation**, barcode generation, label printing, image upload).
3. **Database**: `categories`, `products`, `stock_movements` tables/migrations (stock_movements is introduced here, not deferred to Phase 4, since opening stock needs it immediately).
4. **Backend classes**: `ProductRepository`, `CategoryRepository`, `StockMovementRepository`, `ProductService` (barcode assignment + opening-stock transaction, §6.2), `BarcodeGeneratorInterface`/adapter, `ProductPolicy`.
5. **Blade pages**: `products/index.blade.php` (paginated), `products/create.blade.php`, `products/edit.blade.php`, `products/barcode-labels.blade.php` (PDF).
6. **JS modules**: `resources/js/product-form.js` (image preview, optional initial-stock field).
7. **Dependencies**: Phase 1 (roles gate who can manage products).
8. **Validation**: `StoreProductRequest`/`UpdateProductRequest` (unique SKU/barcode, `initial_stock >= 0`, image MIME/size rules, **`unit` field locked/rejected on update once the product has any stock movement or transaction line, §0.1**).
9. **Testing**: unit (barcode uniqueness, opening-stock movement created correctly — §9), feature (CRUD), policy tests.
10. **Completion criteria**: full product management module; every seeded/created product with a non-zero initial stock has a matching `opening_stock` movement and correct `current_stock`.

### Phase 3 — Accounts, Opening Balance & Account Transfers
1. **Objective**: Money infrastructure needed by Sales/Purchases, including the opening-balance and transfer workflows.
2. **Features**: §2.3 in full (Account List, **Opening Balance**, Cash Flow, **Account Transfers**).
3. **Database**: `accounts`, `account_transactions`, `account_transfers` tables.
4. **Backend classes**: `AccountRepository`, `AccountTransactionRepository`, `AccountService` (opening balance + balance mutation always via transactional ledger insert, §6.1), `AccountTransferService` (§6.3), `AccountPolicy`, `AccountTransferPolicy`.
5. **Blade pages**: `accounts/index.blade.php`, `accounts/create.blade.php`, `accounts/edit.blade.php`, `accounts/cash-flow.blade.php`, `accounts/transfer.blade.php`.
6. **JS modules**: `resources/js/account-transfer.js`; optional AJAX-filtered cash flow view.
7. **Dependencies**: Phase 1.
8. **Validation**: `StoreAccountRequest` (**opening balance ≥ 0 — negative values rejected, §0.1**), `AccountTransferRequest` (`from != to`, `amount > 0`, sufficient balance, **`idempotency_key` required and unique**).
9. **Testing**: unit (opening-balance ledger row created correctly, negative opening balance rejected; balance math never drifts from ledger sum — §9), feature (filters, transfer form), concurrency test (simultaneous transfers in opposite directions never deadlock; duplicate-submission with the same `idempotency_key` processes only once, §6.3).
10. **Completion criteria**: working account/ledger module, fully independently usable and reconciliation-clean before Sales exist.

### Phase 4 — Stock Management & Stock Adjustment
1. **Objective**: Stock visibility and the corrected, non-duplicated adjustment workflow.
2. **Features**: §2.2 (stock views, driven by the ledger introduced in Phase 2) + §2.7 (adjustment, thin `stock_adjustments` + paired `stock_movements`).
3. **Database**: `stock_adjustments` table (thin version, §3.2.14 — `stock_movements` already exists from Phase 2).
4. **Backend classes**: `StockAdjustmentService` (§6.6, transactional, writes both rows together), `StockAdjustmentPolicy`.
5. **Blade pages**: `stock/index.blade.php` (qty, low/out-of-stock filters), `stock/history.blade.php` (per-product movement history), `stock/adjust.blade.php`.
6. **JS modules**: `resources/js/stock-adjustment.js` (live before/after preview).
7. **Dependencies**: Phase 2 (products + `stock_movements` must exist).
8. **Validation**: `StoreStockAdjustmentRequest` (`reason` required, quantity > 0, negative-stock guard per `settings.allow_negative_stock`).
9. **Testing**: unit (adjustment and its paired movement always agree, §9), feature (reason required), integration (movement + `product.current_stock` stay consistent).
10. **Completion criteria**: full stock visibility + adjustment workflow, with the core transactional/ledger pattern (§6) proven out before Sales/Purchases reuse it.

### Phase 5 — Supplier Management
1. **Objective**: Supplier data needed by Purchases.
2. **Features**: §2.5 in full.
3. **Database**: `suppliers` table.
4. **Backend classes**: `SupplierRepository`, `SupplierPolicy`.
5. **Blade pages**: `suppliers/index.blade.php`, `suppliers/create.blade.php`, `suppliers/edit.blade.php` (purchase-history tab populated once Phase 6 lands).
6. **JS modules**: none dedicated.
7. **Dependencies**: Phase 1.
8. **Validation**: `StoreSupplierRequest`.
9. **Testing**: CRUD + policy tests.
10. **Completion criteria**: supplier module complete.

### Phase 6 — Purchase Management (incl. Purchase Void)
1. **Objective**: Implement the first full multi-table transactional workflow, including its reversal.
2. **Features**: §2.6 in full (full-payment-only), workflow per §6.5; **Purchase Void** per §6.7 (with the stock-sufficiency guard).
3. **Database**: `purchases`, `purchase_items` tables (including `voided_at`/`voided_by`/`void_reason` columns from the start, §3.2.12).
4. **Backend classes**: `PurchaseRepository`, `PurchaseService` (completion + void, reuses `StockMovementRepository` + `AccountService`), `PurchasePolicy` (`create`, `void`), `InvoiceNumberGeneratorFactory`.
5. **Blade pages**: `purchases/create.blade.php` (supplier select, multi-product add, account select), `purchases/index.blade.php`, `purchases/show.blade.php` (invoice view + void action).
6. **JS modules**: `resources/js/purchase-form.js` (add/remove line rows, running totals for display only).
7. **Dependencies**: Phases 2, 3, 4, 5.
8. **Validation**: `CompletePurchaseRequest` (`paid_amount == total_amount`, lines ≥ 1, quantities > 0), `VoidPurchaseRequest` (`void_reason` required; the status transition is the atomic compare-and-swap described in §6.7, so a duplicate void request is rejected without extra client-side input).
9. **Testing**: integration (stock increment + balance decrement atomicity, §9), feature (full purchase flow + void flow), concurrency test (simultaneous purchases on the same product, deterministic lock order; duplicate/racing void requests on the same purchase, §9), void-blocked-by-insufficient-stock test.
10. **Completion criteria**: working purchase module with PDF invoice and a working, safely-guarded void.

### Phase 7 — POS Sales (incl. Sale Void)
1. **Objective**: The centerpiece workflow — reuses every pattern proven in Phase 6, plus its own void.
2. **Features**: §2.4 in full (full-payment-only), workflow per §6.4; **Sale Void** per §6.7.
3. **Database**: `sales`, `sale_items` tables (including `voided_at`/`voided_by`/`void_reason` columns from the start, §3.2.10).
4. **Backend classes**: `SaleRepository`, `SaleService` (completion + void), `TaxCalculator`/`DiscountStrategy` interfaces + implementations, `SalePolicy` (`create`, `void`), receipt/invoice PDF rendering (`PdfRendererInterface` adapter).
5. **Blade pages**: the main POS screen — a single Blade view rendering the product grid and an empty cart shell; `sales/index.blade.php`, `sales/show.blade.php` (invoice/receipt view + void action).
6. **JS modules**: `resources/js/pos-cart.js` (product search/barcode input via `fetch()`, cart add/update/remove, live totals for display only, checkout submission, receipt print view).
7. **Dependencies**: Phases 2, 3, 4 (reuses the exact transactional pattern built in Phase 4/6).
8. **Validation**: `CompleteSaleRequest` (`paid_amount == server-computed total_amount`, stock re-checked server-side regardless of client state), `VoidSaleRequest` (`void_reason` required, optional `refund_account_id` when the original account's balance is insufficient — §0.1, §6.7).
9. **Testing**: integration (stock decrement + balance increment atomicity, insufficient-stock rejection), feature (full checkout + void flow, including the alternate-refund-account path and the fully-blocked path when no account qualifies), concurrency test (two simultaneous sales of the last unit — only one must succeed, deadlock-safe; duplicate/racing void requests on the same sale, §9).
10. **Completion criteria**: fully working POS checkout with invoice/receipt generation, sales history, and a working void.

### Phase 8 — Dashboard & Reporting
1. **Objective**: Business overview, built last since it aggregates all prior modules.
2. **Features**: §2.8 in full.
3. **Database**: none new (read-only aggregation).
4. **Backend classes**: `DashboardService` (cached aggregate queries), scheduled `accounts:reconcile` / `stock:reconcile` Artisan commands (§6.8).
5. **Blade pages**: `dashboard/index.blade.php` (stat tiles, recent sales/purchases tables rendered server-side on load).
6. **JS modules**: `resources/js/dashboard.js` (fetches trend data via `fetch()`, renders with native `<canvas>`).
7. **Dependencies**: Phases 2–7 (needs real data from every module, including void/transfer history for accurate totals).
8. **Validation**: n/a (read-only).
9. **Testing**: unit (aggregate correctness against seeded data, including voided transactions correctly excluded/flagged), performance test (dashboard load time with large dataset).
10. **Completion criteria**: complete dashboard, reconciliation commands scheduled and verified against a seeded dataset; **end of MVP**.

### Phase 9 — Hardening & Launch Readiness
1. **Objective**: Production-readiness pass.
2. **Features**: full audit-log coverage review, backup scheduling (`spatie/laravel-backup`), error monitoring, MySQL production configuration review (connection pooling, backups, tuning), load testing POS checkout under concurrency (including deadlock-retry behavior under real contention), UAT with real printer/scanner hardware, cross-browser testing of the vanilla JS modules.
3. **Database**: none new.
4. **Backend classes**: none new — tuning/configuration only.
5. **Blade pages**: none new.
6. **JS modules**: none new.
7. **Dependencies**: all prior phases.
8. **Validation**: n/a.
9. **Testing**: full regression pass across §9's complete test matrix; load test with concurrent sales/purchases/voids/transfers against the production-equivalent MySQL config.
10. **Completion criteria**: production deployment checklist signed off.

### Recommended Implementation Order (condensed)
`Phase 0 → 1 → 2 → 3 → 4 → 5 → 6 → 7 → 8 → 9`

This order exists specifically so that:
1. Security (roles/policies) exists before any business data.
2. Products (with Opening Stock) and Accounts (with Opening Balance) exist, and their ledgers are proven self-consistent, before anything that references them.
3. The core "transactional ledger" pattern (stock movement + account transaction inside `DB::transaction()`, deterministic lock order, retry-on-deadlock) is built and tested once, in the simpler **Stock Adjustment** module (Phase 4), *before* it's reused — identically — in the more complex **Purchase** (Phase 6) and **Sale** (Phase 7) workflows, including their Void extensions.
4. Dashboard is last because it has no value until every other module, including reversal/transfer history, has real data to aggregate.

---

## 14. Potential Risks & Solutions

| Risk | Impact | Solution |
|---|---|---|
| Hand-written vanilla JS (no framework) growing unmanageable as the POS cart logic becomes complex | Harder-to-maintain client code, inconsistent patterns across pages | Keep each page's JS as a small, focused ES6 module with clear single responsibilities (state, rendering, API calls separated into functions); `pos-cart.js` must only mirror server state for display, never own business logic (§6.0, §11) |
| Browser compatibility differences for native DOM/Fetch APIs used by vanilla JS (no framework polyfills) | Inconsistent behavior across older browsers/POS terminal hardware | Target evergreen browsers only (document as a system requirement); verify against the actual POS terminal's browser during Phase 9 UAT |
| Race condition: two cashiers sell the last unit of a product simultaneously | Overselling, negative stock | `lockForUpdate()` row locking inside `DB::transaction()`, products locked in deterministic ascending-ID order, MySQL/InnoDB enforcing it consistently across environments (§6.4) |
| Deadlocks from inconsistent lock ordering across concurrent carts/purchases/transfers touching overlapping rows | Transaction failures, poor user experience under load | Every workflow sorts the rows it locks by primary key ascending before locking (§6.4–§6.7); Laravel's `DB::transaction($callback, attempts: 3)` automatically retries on a MySQL deadlock (SQLSTATE 40001) |
| A cart submission listing the same product twice (UI bug or crafted request) | Double-locking, incorrect stock math, possible double-decrement | Cart lines are aggregated by `product_id` before any locking or stock math (§6.4) |
| Floating-point rounding in money math | Incorrect totals/balances over time | `decimal(12,2)` money / `decimal(12,3)` quantity columns everywhere, no `float` casts |
| Account balance or stock quantity drifting from their ledger over time (bugs, manual DB edits) | Silent accounting/inventory errors | Cached columns are *always* written transactionally with their ledger row (§6.0 rules 2–3); scheduled reconciliation commands recompute and log any drift without hiding it (§6.8) |
| Opening Balance/Opening Stock implemented as a bare column instead of a ledger entry (the original design flaw this revision corrects) | Reconciliation would never match for any account/product with a non-zero starting value | Both now generate their own first ledger row (§6.1, §6.2) — this was corrected before any code was written |
| `stock_adjustments` storing its own copy of before/after quantities (the original design flaw this revision corrects) | The adjustment record and its stock movement could silently disagree | `stock_adjustments` is now a thin, non-authoritative metadata record; before/after values exist exactly once, on the paired `stock_movements` row (§0.1, §3.2.14) |
| Voiding a purchase after its stock has already been consumed by later sales/adjustments | Reversing it would drive `current_stock` negative, corrupting inventory | Void is blocked with a clear error unless `settings.allow_negative_stock` is enabled; the user is directed to resolve via Stock Adjustment first (§6.7) |
| Voiding a sale after its proceeds have already been spent (via a later purchase or transfer) | Reversing it could silently drive an account negative — money that no longer exists would be "removed" again | The void defaults to the original account, falls back to an explicit Admin/Manager-chosen `refund_account_id` with sufficient balance, and is blocked outright (no money invented) if none exists and `settings.allow_negative_account_balance` is false (§0.1, §6.7) |
| Duplicate/racing void requests (double-click, retried network request, or two admins voiding the same sale at once) | Could create two sets of reversal ledger rows, double-reversing stock and money | The sale/purchase row is locked and its status transition is written as an atomic `UPDATE ... WHERE status = 'completed'`; any request that doesn't affect a row is rejected as "already voided" before writing any ledger rows (§0.1, §6.7) |
| Duplicate/retried account transfer submission | Could move the same money twice, corrupting both account balances | A client-generated `idempotency_key`, unique at the database level on `account_transfers`, makes a repeat submission a no-op rather than a second transfer (§0.1, §3.2.8, §6.3) |
| Ambiguity about which `account_transactions` row is the "source" vs. "destination" leg of a transfer | A report or correction script could attribute the wrong leg to the wrong account | `account_transfers.source_transaction_id`/`destination_transaction_id` make this an explicit column lookup, never a derived guess (§0.1, §3.2.8) |
| A polymorphic `reference_type`/`reference_id` pointing nowhere, or a reversal somehow producing more than one reference set for the same sale/purchase | Silent data corruption with no way to detect it | References are only ever written from a row the Service already holds/locked in the same transaction (never a client-supplied ID); reconciliation (§6.8/§6.9) additionally scans for orphaned or duplicated references and logs any finding | 
| Changing a product's unit (e.g. "pcs" → "kg") after it already has stock/sale/purchase history | Every historical quantity on that product becomes silently misleading — a "5" recorded under the old unit now looks like "5" of the new one | `unit` is locked by validation as soon as the product has any stock movement or transaction line; a real conversion feature is documented as a future extension, not built (§0.1, §2.1) |
| Counting an internal account transfer, or an account's opening balance, as business income/expense in the Cash Flow report or Dashboard | Overstated or misleading revenue/expense figures | Income/expense totals are computed only from `Sale`/`SaleVoidReversal` and `Purchase`/`PurchaseVoidReversal` references; `AccountTransfer` and `AccountOpeningBalance` rows are shown separately and never added into those totals (§0.1, §2.3, §2.8) |
| Barcode collisions on auto-generation | Duplicate product identification | Unique DB constraint on `barcode` + retry-on-collision generation logic in `ProductService` |
| Deleting a product/supplier/account that has historical transactions | Breaks historical sales/purchase records | Soft deletes only; FKs use `restrictOnDelete()`, never cascade, on all financial/historical references; completed ledger rows are never hard-deleted (§3.1, §6.0 rule 6) |
| Client-side tampering with cart totals or `paid_amount` before checkout submission | Fraudulent discounts/underpayment | Server always recalculates subtotal/tax/discount/total from DB prices and validates `paid_amount` against that server total, never the client-submitted one (§6.0 rule 1, §7) |
| Scope creep into Partial Payments/Dues or Returns during implementation, since they are common POS features | Unplanned complexity, schema churn mid-build | Both are explicitly documented as out of MVP scope with a pre-planned, additive extension path (§0.1, §2.3, §2.6a) — if requested later, they can be added without altering any existing table |
| No authentication/authorization built yet | Anyone could access sensitive financial data during early development | Phase 1 (Roles/Permissions) is scheduled immediately after foundation, before any business module |
| Barcode scanner hardware behaving as unpredictable keyboard input (varies by model) | Scan fails to populate search field correctly | Design POS search input to accept rapid sequential keystrokes terminated by Enter (standard HID scanner behavior); test with actual target scanner hardware during Phase 7/9 |
| Printing (receipts/labels) differing by thermal printer/browser print settings | Inconsistent print output | Use a dedicated print CSS/view per document type (receipt vs. label vs. A4 invoice) rather than one generic PDF template; verify with real hardware in Phase 9 UAT |
| Dashboard aggregate queries becoming slow as transaction volume grows | Slow dashboard load | Proper indexing (§8) + short-TTL caching; consider a materialized daily-summary table if growth continues post-launch |
| Monolith architecture becoming a constraint if a future mobile app/offline terminal is needed | Costly rearchitecture later | Service Layer is deliberately decoupled from the Blade/HTTP layer (§1, §10) so a Sanctum-based API can be added later calling the same Services, without rewriting business logic |

---

## 15. Final Recommended Implementation Order

1. **Phase 0** — Foundation (git, packages, base providers, `settings` table)
2. **Phase 1** — Users, Roles & Permissions
3. **Phase 2** — Product Catalog, Categories & Opening Stock *(introduces `stock_movements`)*
4. **Phase 3** — Accounts, Opening Balance & Account Transfers *(introduces `account_transactions`)*
5. **Phase 4** — Stock Management & Stock Adjustment *(proves the core transactional ledger pattern on the simplest case, with the corrected non-duplicated adjustment design)*
6. **Phase 5** — Supplier Management
7. **Phase 6** — Purchase Management, including Purchase Void *(reuses the proven pattern)*
8. **Phase 7** — POS Sales, including Sale Void *(reuses the proven pattern, most complex screen)*
9. **Phase 8** — Dashboard & Reporting (includes scheduling the reconciliation commands)
10. **Phase 9** — Hardening & Launch Readiness

---

*End of plan. No application code has been written. This document is ready for review before development begins.*
