# ALIGO Product Fulfillment Rules

## General principle

Fulfillment must be based on verified supplier behavior and the configured `FulfillmentMapping`, not product names, assumptions, or broad category labels. Never change a product's fulfillment type merely to make a UI group look convenient.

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

## Testing

Use mocks/sandbox. Cover each relevant fulfillment type and order lifecycle. Never make a real supplier purchase to prove fulfillment unless explicitly authorized.
