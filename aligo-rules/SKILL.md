---
name: aligo-rules
description: Mandatory operating rules for developing, maintaining, pricing, sourcing, fulfilling, and deploying the ALIGO digital-products platform. Read before any ALIGO task.
---

# ALIGO — Master Rules

These rules are the persistent source of truth for ALIGO work. Apply them to every task, including tasks performed by Claude Code, Codex, Antigravity, subagents, browser agents, and automation.

## Mandatory startup procedure

1. Identify the exact task scope, affected products/SKUs, environment, and expected outcome.
2. Read the relevant rule files in `references/` before acting:
   - Seller selection or supplier changes: `seller-selection.md`
   - Modal, margin, or selling-price changes: `pricing-rules.md`
   - Database, production, deployment, or destructive operations: `production-safety.md`
   - Order processing, delivery, callbacks, or product mechanics: `fulfillment-rules.md`
   - Product import, categories, groups, storefront, or Digiflazz sync: `catalog-rules.md`
   - Catalog artwork creation, revision, or QC: `catalog-image-rules.md` and `catalog-image-anomaly-prevention.md`
   - Blog/news article writing, editorial revision, CTA, FAQ policy, SEO/GEO/AEO, images, and publishing: `ALIGO-ARTICLE-WRITING-SKILL.md`
3. If a task spans multiple areas, read every relevant file. Do not assume one rule file overrides another.
4. Inspect the existing implementation and production state before changing anything. Do not infer unseen code, data, or provider behavior.
5. If a user instruction conflicts with a safety-critical rule or would cause irreversible effects, stop and explain the conflict. Obtain explicit approval before proceeding.

## Priority and invariants

- The user's latest explicit instruction defines task scope, but does not silently waive unrelated ALIGO safeguards.
- Preserve existing business rules unless the user explicitly approves a change to those rules.
- Never broaden a task to unrelated SKUs, categories, customers, orders, or services.
- Never claim a task is complete based only on code changes, unit tests, HTTP 200, or an agent's unverified report. Verify the actual requested outcome in the relevant environment.
- Never approve catalog artwork based only on automated scores, thumbnail inspection, or contact-sheet previews. Every new or revised artwork must pass the full `PASS`/`REPAIR`/`REJECT` QC protocol in `references/catalog-image-anomaly-prevention.md` (including 100%/200%/300% visual inspection, pre/post-WebP check, SHA-256 & file-integrity checks, and Desktop/Mobile visual QA after clearing local caches). International game artworks must use distinct official cinematic hero art per country on the standard ALIGO template (`1005×1350` master / `320×430` thumb WebP) and the locked full-bleed diagonal top-left flag ribbon (no gold/yellow border, no inset/padding, no text, `44%` / max `88px` desktop, zero leakage to Indonesia). Do not alter already-live Indonesia artwork merely because new QC rules were introduced.
- Clearly distinguish mock/test results from real provider transactions.
- Do not expose secrets, credentials, API keys, customer personal data, or private supplier details in reports or commits.
- Use Indonesian for user-facing operational reports unless asked otherwise. Be concise and report status, result, evidence, and blockers.

## ALIGO architecture and business principles

- **Catalog market isolation (GLOBAL vs REGIONAL):**
  - **GLOBAL catalog (`country_scope = GLOBAL`, `service_categories.country_code = 'GLOBAL'`):** Dedicated catalog **strictly** for game SKUs proven by official publisher specifications and Digiflazz seller evidence to enforce **top-up region-lock** (incompatible regional vs Global accounts/SKUs, currently: `Mobile Legends Global`, `PUBG Mobile Global`, `Free Fire Global`, `Delta Force Global`). Rendered with the official circular globe icon UI badge (icon-only, no `GLOBAL` text, never baked into WebP artwork) and catalog label format `Nama Game Global` (no parentheses). Games without top-up region-lock or unverified games must remain in normal catalog without globe icon or `Global` label. A GLOBAL SKU appears **only** in the GLOBAL catalog (zero duplication in any regional country catalog).
  - **REGIONAL Indonesia catalog (`country_scope = ID`, `service_categories.country_code` null or `'ID'`):** Indonesia is ALIGO's primary market. Every Indonesia product must be verified usable by Indonesian customers (region, server, account, denomination, fulfillment). Never assume a global/international seller supports Indonesia merely because it is cheaper or labeled `Unlimited`. Unverified or SEA/region-locked titles remain in REGIONAL Indonesia (no country badge rendered).
  - **REGIONAL International catalog (`country_scope = INTL`, `service_categories.country_code` in `MY`/`TH`/`SG`/`JP`/`KR`):** Country-based categories mapped explicitly through `service_country_mappings` strictly for country-specific regional SKUs (never duplicating GLOBAL SKUs into regional country catalogs). Every international SKU must be verified compatible with its exact target country/server; **ALIGO uses IDR as the single system currency** across all Indonesia, Global, and International catalogs, product prices, promos, strike-throughs, checkout, invoices, reports, and Duitku settlement (`ProgressivePricing`, `margin_type = flat`). Foreign currency (`MYR`/`THB`/`SGD`/`JPY`/`KRW`) is shown **only** as an informational checkout estimate (`total IDR ÷ rate`) when FX rates are fresh and valid (hidden automatically if stale/unavailable) and never alters official IDR billing.
- Digiflazz Buyer is a supplier/product source, not permission to perform real purchases during testing.
- `App\\Support\\ProgressivePricing` is the authoritative selling-price calculator. All Indonesia (`ID`) and International (`INTL`) Digiflazz SKUs use `AUTO ProgressivePricing` (`margin_type = flat`, no manual margin mode); `plan()` and `apply()` must stay aligned, unchanged SKUs must not trigger redundant DB updates or cache invalidations, promo strike-through/discount stays consistent across modal changes and is hidden on out-of-stock products, and FX Order Summary arithmetic must be exact across MYR/THB/SGD/JPY/KRW.
- **Manual Refund Policy (WhatsApp):** ALIGO refunds are processed **100% manually via WhatsApp outside the system** (no Duitku Disbursement API, no automated payouts, and no automated WhatsApp messages). Final confirmed fulfillment failures on paid orders automatically queue `refund_status = pending` in `transaction_refunds` (excluding ambiguous, sending, insufficient balance, and transient failures). Admin manages 4 states (`pending` / `processing` / `refunded` / `failed`), setting `refunded` only after funds are actually returned, with full audit trail and strict idempotency.
- Product fulfillment must follow the configured and verified `FulfillmentMapping`; do not classify a product from its name alone.
- Product catalog grouping must be visible in the customer-facing UI, not merely present in controller data.
- Preserve customer order history, payment records, fulfillment records, and audit trails.
- Changes must remain consistent across application code, database, Digiflazz Buyer where relevant, and Cloudflare R2 where relevant.

## Required completion report

For implementation tasks, report:
- Exact scope and files/data changed.
- Backup location and timestamp for production-risk changes.
- Seller, modal, margin, selling price, and SKU changes when relevant.
- Tests run and exact results.
- Commit hash and deployment target when deployed.
- Production verification evidence and any limitations.
- Artwork QC status (`PASS`/`REPAIR`/`REJECT`), master/thumb SHA-256, and inspection evidence when catalog images are in scope.
- Remaining risks or blockers.

Do not claim independent verification if relying only on another agent's report or inaccessible screenshots.
