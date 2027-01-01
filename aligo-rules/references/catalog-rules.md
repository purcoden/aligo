# ALIGO Catalog, SKU, Digiflazz Sync, and Storefront Rules

## Product identity and synchronization

- Treat supplier `buyer_sku_code` as a key identifier; verify it from current Digiflazz Buyer data.
- Keep ALIGO database and Digiflazz Buyer dashboard synchronized for the intended product set.
- Verify product name, brand/category, denomination, modal, seller, active status, customer input schema, and fulfillment mapping.
- Verify target-market compatibility for every catalog product/SKU: Indonesia compatibility for `country_scope = ID` categories, and explicit target-country compatibility (`MY`/`TH`/`SG`/`JP`/`KR`) via `service_country_mappings` for `country_scope = INTL` categories, in accordance with `seller-selection.md`.
- Preserve `DigiflazzCatalogSync` empty/unavailable status when a SKU is offline at the seller (`seller_product_status = false`) or absent from Digiflazz `/price-list`; never force-activate unavailable SKUs.
- Never assume a deleted SKU can be restored by re-enabling a database row. Re-add it through the correct supplier/dashboard process when required, then synchronize verified current data.
- Prevent scheduled sync/cron jobs from reintroducing deleted products or overwriting intentional grouping/mapping.
- Make sync operations idempotent and scope-limited.

## SKU changes and deletion

Before removing a SKU:
1. Confirm the exact SKU list and count.
2. Check orders, transactions, mappings, jobs, and supplier dashboard references.
3. Obtain explicit approval for destructive removal.
4. Preserve historical order and transaction data.
5. Verify removal from both supplier dashboard and ALIGO database when both are in scope.

Never delete unrelated SKUs or historical records.

## Fulfillment-based grouping

- Group products using verified `FulfillmentMapping`, not product-name string matching.
- Group labels must accurately describe what the customer receives/how it is fulfilled.
- For the established Streaming catalog:
  - Vidio: `STATUS_ONLY` → **Aktivasi Langsung**; `ACCESS` → **Akun & Voucher**.
  - WeTV: `STATUS_ONLY` → **Aktivasi Langsung**; `CODE` → **Membership & Voucher**.
- These labels are product-specific presentation choices; do not apply them blindly to unrelated categories.
- Backend grouping is incomplete unless the customer-facing UI renders visible group headings and places each product under the correct heading.
- Verify controller data, Blade rendering, JavaScript rendering, and the live storefront.
- Ensure every expected SKU appears exactly once, with no missing or duplicated products.
- Verify desktop and mobile layout, including console errors and horizontal overflow.

## UI principles

- Keep ALIGO's established visual language and product-card design.
- Every new catalog product/brand artwork must pass the mandatory `PASS` QC gate defined in `catalog-image-rules.md` and `catalog-image-anomaly-prevention.md` before entering the catalog. If one image fails QC (`REPAIR`/`REJECT`), hold only that image without blocking other `PASS` candidates.
- Game catalogs strictly separate **GLOBAL region-locked** products (`country_code = 'GLOBAL'`, `country_scope = 'GLOBAL'`, rendered with a clean circular globe icon UI badge without `GLOBAL` text and label format `Nama Game Global` without parentheses — strictly for games proven to enforce top-up region-lock such as `Mobile Legends Global`, `PUBG Mobile Global`, `Free Fire Global`, `Delta Force Global`) from **REGIONAL / Normal** products (`country_code = null/'ID'` without badge for Indonesia, non-region-locked games, and unverified games; `MY`/`TH`/`SG`/`JP`/`KR` with their country flag badge). A SKU may appear in **only one** catalog (zero cross-catalog duplication). International and Global game variants must use distinct official hero artworks (different from Indonesia and from each other) with clean base WebP files (badges rendered via UI/CSS overlay only, zero leakage to Indonesia/normal products).
- After any local artwork or CSS change, clear local Laravel caches (`view:clear`, `cache:clear`, `config:clear`, `route:clear`) and rebuild storefront bundles if CSS changed before running Desktop (`1366×900`) and Mobile (`390×844`) visual QA.
- Make product type and customer requirements clear before checkout.
- Do not alter price, seller, SKU, checkout, payment, or fulfillment behavior as a side effect of a catalog UI task.
- Do not rely on HTTP 200 alone as proof that a group or product is visible.

## Required catalog audit

Report:
- Expected and actual SKU counts.
- Exact SKU set differences.
- Group names and counts.
- Seller/modal/price parity if supplier data changed.
- Dashboard/database sync status.
- Live desktop/mobile evidence.
