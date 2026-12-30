# ALIGO Seller Selection Rules

These rules govern supplier selection for Digiflazz products. They apply whenever a seller/provider is selected, replaced, re-evaluated, or synchronized — including all seller evaluations, price audits, seller replacements, catalog sync/updates, and fulfillment reviews.

## Core rule

Choose the lowest-cost seller that is genuinely valid for the product, compatible with ALIGO's primary target market (Indonesia), and compatible with the required fulfillment method. Lowest nominal price alone is not sufficient.

## Target market and region compatibility (Indonesia vs International)

- **Indonesia catalog (`country_scope = ID`):** Indonesia is ALIGO's primary target market. Every Indonesia SKU must be usable by Indonesian customers. Global/international sellers may be selected for Indonesia SKUs only when Indonesia compatibility (region, server, account type, denomination, and fulfillment mechanism) is explicitly verified.
- **International catalog (`country_scope = INTL` — `MY`, `TH`, `SG`, `JP`, `KR`):** Every international SKU must be verified compatible with its exact target country/region (and server/login type, e.g., Garena MY vs Non-Garena). A Global SKU may be mapped to multiple target countries via `service_country_mappings` **only** for countries explicitly proven supported by seller evidence (never map excluded regions such as CN/KR/JP unless verified).
- **No automatic assumptions:** Never assume a seller supports Indonesia or any target international country merely because its modal is cheaper or its stock status is labeled `Unlimited`.
- **Provisional rejection:** Sellers with mismatched regions, country/region restrictions, or unclear/unverified compatibility for the SKU's target country must be provisionally rejected until valid supporting evidence is confirmed.
- **Empty/disabled supplier SKUs:** When a seller becomes temporarily offline (`seller_product_status = false`) or a SKU is OFF/removed at Digiflazz Buyer, allow `DigiflazzCatalogSync` to mark it `status = 'empty'` rather than force-activating unavailable stock.
- **Mandatory scope:** Apply these region-compatibility rules across all seller evaluations, price audits, seller replacements, catalog work, and fulfillment checks.

## Required checks

Before selecting a seller, verify using current provider data:

1. Seller/product is active and available.
2. Current modal (supplier cost) is known and current.
3. Product identity, denomination, duration, region, and package match the ALIGO SKU exactly.
4. The seller's actual delivery mechanism is understood (direct activation, account/access, voucher/code, or another explicitly supported type).
5. The mechanism is compatible with ALIGO's configured fulfillment flow.
6. Required customer input fields are supported and correct (for example, user ID, server ID, phone number, or account details).
7. Availability/stock and supplier status are suitable. Do not treat an `Unlimited` label as proof that a seller is operationally reliable or supports Indonesia.
8. Any seller-specific restrictions, country/region limitations, notes, or delivery conditions have been reviewed.
9. Seller explicitly supports ALIGO's primary target market (Indonesia) and the required transaction type — including region, server, account, denomination, and delivery mechanism. For multi-region products, confirm that the Indonesia region is available and matches the ALIGO SKU.

## Selection and tie-breaking

- Select the cheapest seller among candidates that pass every required check, including verified Indonesia compatibility.
- If the cheapest seller is incompatible, unavailable, ambiguous, or materially riskier, reject it and document why; evaluate the next cheapest valid candidate.
- If a seller has a non-Indonesia region, country/region restriction, or unverified/unclear Indonesia compatibility, provisionally reject it until valid supporting evidence is confirmed, and document why; evaluate the next cheapest valid candidate.
- Do not select based on masked seller names or price alone.
- If two candidates are effectively equivalent, prefer the one with clearer fulfillment behavior, clearer Indonesia compatibility evidence, and stronger availability evidence.
- Never fabricate seller capabilities or assume that a product name proves delivery behavior or Indonesia support.

## Seller changes

When a seller changes:
- Record old and new seller identifiers (mask sensitive identifiers in user-facing reports where appropriate).
- Re-verify Indonesia market compatibility (region, server, account, denomination, and transaction mechanism), including explicit Indonesia availability for multi-region products.
- Re-check product mapping and fulfillment compatibility.
- Re-read the new modal from the supplier.
- Recalculate selling price using `ProgressivePricing`.
- Verify the final database values against the calculator.
- Check whether customer instructions, input validation, email delivery, or order status handling need adjustment.
- Do not change unrelated SKUs.

## Prohibited actions

- Do not choose a cheaper seller if its fulfillment method does not match the ALIGO product flow.
- Do not assume a global/international seller automatically supports Indonesia solely because it is cheaper or labeled `Unlimited`.
- Do not select a seller with a non-Indonesia region, country restriction, or unclear/unverified Indonesia compatibility without valid evidence.
- Do not change a seller merely to make a margin look larger.
- Do not silently change seller selection policy for one product or globally.
- Do not perform a real supplier purchase to test a seller unless the user explicitly authorizes that exact transaction.
- Do not assume a seller is reliable based on a prior successful test; re-check current status and product details.

## Required report

For each affected SKU, report supplier/seller, modal, selected fulfillment type, Indonesia compatibility status/evidence (especially for global or multi-region sellers), reason it is valid, and any rejected cheaper or non-Indonesia/unverified alternatives with reasons. Mask sensitive seller identifiers in ordinary user-facing reports.
