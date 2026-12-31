# ALIGO Product Fulfillment Rules

## General principle

Fulfillment must be based on verified supplier behavior and the configured `FulfillmentMapping`, not product names, assumptions, or broad category labels. Never change a product's fulfillment type merely to make a UI group look convenient. Fulfillment mechanics, required customer inputs, and delivery behavior must also be verified as compatible for Indonesian customers in accordance with `seller-selection.md`.

## Known ALIGO fulfillment types (`App\Enums\FulfillmentResultType`)

ALIGO defines **6** explicit fulfillment types in `App\Enums\FulfillmentResultType`, resolved by `App\Services\Fulfillment\FulfillmentMapping` (`sku_rules` → `categories` → `prepaid_meta_types` → fallback `STATUS_ONLY`). Only `TOKEN`, `CODE`, `ACCESS`, and `LINK` parse supplier `note` through strict parsers and enforce ownership checks (`CustomerFulfillmentPresenter`).

### STATUS_ONLY
Default fallback for products whose supplier flow performs direct activation/top-up (game direct top-up, pulsa, data, regular e-wallet, PLN postpaid, direct streaming activation/coins) and returns a transaction status without a voucher/account credential that ALIGO must deliver.

- Preserve the required customer input fields and validation.
- Track supplier transaction status through the existing flow.
- Do not fabricate a voucher, copy button, or account delivery.
- Communicate pending/success/failure according to existing policy.

### TOKEN
For prepaid electricity token products (`#27 PLN`, `prepaid_meta_types['token-pln']`) whose supplier returns a 20-digit token in `sn`/`note`.

- Extract the 20-digit token via `PlnTokenExtractor` without corrupting the original supplier SN.
- Display formatted groups (`XXXX-XXXX-XXXX-XXXX-XXXX`), while clipboard copy provides clean 20 digits.
- Flag an anomaly (`OrderAttention`) and withhold the customer token email if the 20-digit token is missing or invalid.

### CODE
For products that deliver a voucher, redemption code, or PIN (e.g., `S02`: WeTV VIP 3 Bulan `pre37481359` & WeTV VIP 12 Bulan `pre37481360`).

- Deliver only the actual parsed code returned by the supplier.
- Protect codes from logs and unauthorized access (owner-gated).
- Ensure delivery is idempotent; duplicate callbacks must not send duplicate codes or emails.
- Provide at most one Copy button per code on the order detail page.

### ACCESS
For products that deliver account/access credentials (e.g., `S01`: Vidio Platinum 30 Hari `pre37481333` with `host_allow: ['vidio.com']`).

- Follow the existing secure delivery and ownership/access rules (`locked: true` for non-owners).
- Do not expose credentials in logs, URLs, analytics, or ordinary reports.
- Preserve domain-restricted `host_allow` checks and secret show/hide toggles.
- Ensure customer email/content is sent only through the intended secure flow.

### LINK
For products whose supplier delivers an activation or invitation URL (supported by enum/parser; requires explicit `host_allow` per category or SKU rule, otherwise rejected by default-deny).

- Validate every URL against `https` and the configured `host_allow` list.
- Provide at most one `Salin Link` button alongside the `Buka Link` action.

### ASSISTED
For products requiring post-top-up customer action or guided steps without exposing raw provider notes (e.g., `#65 TAPCASH BNI` with `guide: 'emoney_update'` for NFC card balance update).

- Render ALIGO-authored guidance steps (`config('fulfillment_results.guides')`), never raw provider notes.
- Do not render credential/voucher copy buttons unless explicitly structured by the presenter.

## Order lifecycle

Maintain correct handling for:
- Pending / processing.
- Successful fulfillment.
- Failed / rejected transactions.
- Supplier timeouts and retry/reconciliation.
- Duplicate callbacks or webhooks.
- Manual intervention paths where already supported.

Use existing application services and state transitions. Do not create a parallel fulfillment implementation.

## Email and customer communication

- Use the existing email policy and templates.
- Do not send credentials or voucher values to unintended recipients.
- Ensure electricity token or other purchased delivery data follows the product's established email delivery requirement.
- Avoid duplicate emails on webhook retries.
- Do not invent customer promises, delivery times, or supplier guarantees.

## Manual refund workflow (WhatsApp)

- ALIGO does **not** use Duitku Disbursement API or automated payout/WhatsApp triggers.
- When a `paid` transaction reaches a confirmed **final** fulfillment failure (`STATUS_ERROR` via `REJECTED_NOT_FORMED` or final supplier failure webhook), `TransactionRefundService::queuePendingRefund()` automatically queues `refund_status = pending` (`Belum Diproses`) and creates a `transaction_refunds` audit record.
- **Mandatory exclusions:** Never auto-queue refunds for `DISPATCH_AMBIGUOUS`, `DISPATCH_SENDING`, `DISPATCH_BALANCE` (RC 44/61), or `DISPATCH_NOT_RECEIVED` (transient RC 56/62/66).
- Admins process the actual money return manually via WhatsApp outside the system and update status in the Admin Dashboard across 4 states: `pending` (*Belum Diproses*), `processing` (*Sedang Diproses*), `refunded` (*Berhasil* — set **only** after funds are actually returned), and `failed` (*Gagal*).
- `payment_status`, fulfillment `status`, and `refund_status` remain strictly separated; once `refunded`, the transaction is immutable against double-refund, affiliate commission is reversed, no automated refund email or WhatsApp message is sent (customer refund communication is 100% manual via WhatsApp), and duplicate gateway callbacks or provider retries are blocked.

## Universal Dynamic Seller Price Protection

- Applies universally across **all** Digiflazz prepaid SKUs (ID, INTL, Game, Voucher, Pulsa, Data, E-Wallet, Token PLN, TV, etc.) via `App\Services\Fulfillment\DynamicPriceProtectionService` without altering `ProgressivePricing`.
- Formula: `net_profit = net_revenue - actual_seller_cost - other_variable_costs`, where `net_revenue` deducts only actual merchant-borne gateway fees (never double-counting customer-paid `payment_fee`) and `other_variable_costs` includes eligible affiliate commission.
- **Decision rules:**
  - Seller modal drops: full savings become additional ALIGO profit; auto-proceeds.
  - Seller modal rises with `net_profit >= Rp50`: auto-proceeds with atomic Digiflazz `max_price = safe_auto_max_price` (protects against in-flight race conditions).
  - Seller modal rises with `net_profit < Rp50` (including Rp0 or negative), or in-flight Digiflazz `RC 69`: holds atomically in Admin Decision Queue (`DISPATCH_PRICE_HOLD`, `OrderAttention::PRICE_PROTECTION_HOLD`). Never auto-dispatches, never auto-refunds, never switches sellers automatically, and never bills the customer extra.
- **Admin actions (`/admin/transactions/{id}/price-decision`):**
  - **LANJUTKAN:** Re-verifies actual modal and live Digiflazz balance (no auto top-up), requires explicit loss confirmation when `net_profit < 0`, dispatches once to the same SKU/seller with `max_price = verified_actual_cost`, and logs full audit trail.
  - **JANGAN LANJUTKAN:** Strict **pure no-op** — zero Digiflazz call, zero cancellation, zero refund/balance change, zero status/queue/DB mutation, zero email/notification, and zero cron/retry trigger. The transaction stays in the admin decision queue and can be decided later.
- **Internal vs Customer Isolation:** `DISPATCH_BALANCE` and `DISPATCH_PRICE_HOLD` are strictly admin-only. Never write internal balance/price details into customer-visible fields (`vip_transactions.note`), never flag `escalated = true` on `CustomerFulfillmentPresenter`, and never send failure/internal emails to customers while held.
- **Kirim Ulang (Retry) Rules:** Only genuinely retryable final failures (`RETRYABLE_FAILURE_RCS`: `01, 02, 55, 56, 58, 62, 66, 70, 83, 85`) on `paid` orders are eligible. Strictly blocked for successful orders, `DISPATCH_PRICE_HOLD`, `DISPATCH_BALANCE`, `OPEN_STATUSES` (`pending`/`waiting`/`processing`), ambiguous states, and permanent non-retryable RCs (`14, 43, 54, 68, 69`, etc.). Every retry enforces latest price protection (`>= Rp50`), supplier balance check, live previous-attempt verification, and strict anti-double-send idempotency.

## Digiflazz Supplier Balance Auto-Recovery

- When a paid Digiflazz transaction fails due to insufficient supplier balance (live `/cek-saldo` pre-check or Digiflazz `RC 44`/`61`), it MUST NOT be marked as a permanent customer failure or auto-refunded.
- It enters `recovery_status = waiting_supplier_balance` (`DISPATCH_BALANCE`, `status = STATUS_PENDING`) while preserving all payment, price, SKU, and reference data, and stays isolated from customer-facing views (`CustomerFulfillmentPresenter` shows neutral `processing`, `escalated: false`).
- `App\Services\Digiflazz\DigiflazzBalanceRecoveryService` (scheduled via `digiflazz:recover-balance` every 2 minutes with global + per-transaction locks, `withoutOverlapping`, finite `recovery_max_attempts`, and `recovery_retry_cooldown_seconds`) polls `/cek-saldo`, records `digiflazz_balance_checks` & `digiflazz_recovery_logs`, and automatically resumes queued orders FIFO once balance is sufficient.
- Before every recovery dispatch, the service strictly verifies: (1) transaction is not already succeeded/refunded/canceled, (2) any existing `trx_id` or ambiguous/sending attempt is re-checked using the **same** `provider_ref_id` (never creating duplicate orders), and (3) latest seller modal & margin are re-validated against `ProgressivePricing` + `DynamicPriceProtectionService` (`net_profit >= Rp50`; otherwise escalates to `DISPATCH_PRICE_HOLD` + `needs_admin_review`).
- Admin views and handles only the 3 operational issue categories directly inside the existing `/admin/transactions` page (no separate recovery page or duplicate buttons): (1) margin `< Rp50` (`DISPATCH_PRICE_HOLD`), (2) insufficient Digiflazz balance (`waiting_supplier_balance`, auto-resumed after deposit without manual retry), and (3) seller/provider failures (`STATUS_ERROR` / `DISPATCH_AMBIGUOUS` / `needs_admin_review`).

## Testing

Use mocks/sandbox. Cover each relevant fulfillment type and order lifecycle. Never make a real supplier purchase to prove fulfillment unless explicitly authorized.
