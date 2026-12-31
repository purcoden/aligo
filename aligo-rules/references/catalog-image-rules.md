# ALIGO Catalog Artwork Rules — Single Source of Truth

This file governs creation, revision, quality control, deployment, and cleanup of ALIGO catalog artwork. It **must** be used together with `catalog-image-anomaly-prevention.md` for mandatory anomaly screening, multi-level zoom QC, file-integrity validation, and `PASS`/`REPAIR`/`REJECT` gating.

## Master output

- Final master artwork: exactly **1005 × 1350 px**, portrait 3:4.
- Format: WebP, quality 88–90, optimized, verified real MIME `image/webp` (magic bytes, not extension alone).
- Thumbnail target: exactly **320 × 430 px** WebP, generated directly from the exact QC-approved 1005 × 1350 master.
- Record **SHA-256**, file size, and MIME for both master and thumbnail, and verify master–thumbnail visual and framing consistency.
- Keep local assets, Git, VPS, database references, and Cloudflare R2 synchronized.

## ALIGO visual template

- Upper section: dark cinematic atmosphere or subtle grid / official product-color atmosphere.
- Middle: white curved divider with the official ALIGO emblem centered.
- Lower section: textured blue panel with the official product logo centered.
- Voucher template (for applicable non-game products): vertical strip reads `ALIGO TOP UP`.
- Use the official ALIGO emblem asset. Never recreate, recolor, distort, or stretch it.
- No legacy NT/NESSTA branding.
- No prices, promo badges, unnecessary text, phone mockups, or watermarks.
- Never stretch product logos, characters, or artwork.

## Product-specific visual rules

### Games
- Research official publisher/game sources.
- Compare multiple legitimate candidates before selecting artwork.
- Characters must be identifiable and belong to the correct game.
- Character/artwork should be large and dominant, with safe cropping and full-bleed cinematic atmosphere/lighting (never a generic pasted-on character cutout over a flat gradient or 2D minimap).
- Do not use generic ribbon/abbreviation voucher designs as substitutes for the actual game identity.

## Indonesia vs International Catalog Artwork Standards

### Indonesia catalog (live baseline)
- Live Indonesia artworks remain the authoritative visual baseline (1005×1350 master, 320×430 thumbnail, curved white divider, centered official ALIGO emblem, textured blue lower panel, authentic official game logo).
- Indonesia products must **never** display a country flag ribbon, country badge, or region overlay.
- Do not overwrite or alter existing live Indonesia artworks when adding or revising international variants.

### International catalog (country-based variants)
- International products must preserve the exact ALIGO Production template (`1005×1350` master WebP, `320×430` thumbnail WebP generated directly from the final master, identical curve geometry, centered ALIGO emblem, textured blue lower panel, and official game logo).
- **Distinct hero identity:** Every international category must use a **different hero/key art from the Indonesia version** and must **not be duplicated or swapped across target countries** (e.g., Malaysia, Thailand, Singapore, Japan variants of the same game each carry a distinct official hero/scene).
- **Cinematic standard:** Use authentic, high-resolution, full-bleed official publisher key art/splash art with cohesive environment, lighting, and game-world elements. Reject generic pasted-on character cutouts, low-res screenshots, or off-game assets.
- **Clean base WebP:** Never bake the flag ribbon into the WebP artwork file itself. Keep master and thumbnail WebP files clean and render the country flag ribbon via the storefront UI/CSS overlay component (`resources/views/store/partials/country-flag-badge.blade.php`).

## International Country Flag Ribbon Standard (Locked)

This standard is **locked** and supersedes any earlier draft that used a yellow/gold border, inset icon, or country text/code label:

- **Position & shape:** Top-left corner of the product card media (`.tgz-pcard__media`) and product detail hero avatar (`.product-hero__avatar`), shaped as a **diagonal right-triangle** (`points="0,0 100,0 0,100"` in `viewBox="0 0 100 100"`).
- **Full-bleed edge-to-edge:** The vector flag (`SVG`) must fill **100%** of the diagonal triangle directly to its edges.
- **Strictly prohibited:** **NO** yellow/gold border, **NO** gold gradient, **NO** border stroke, **NO** inset, **NO** padding, **NO** empty/dark space around the flag, **NO** country name text, and **NO** country code text.
- **Sizing & proportions:**
  - Desktop catalog cards: **`44%`** of card width, **`max-width: 88px`**, `min-width: 50px` (`aspect-ratio: 1 / 1`).
  - Product detail hero avatar: **`40%`** width, `max-width: 92px`, `min-width: 54px`.
  - Mobile (`<= 479px`): proportional scaling (`45%` width, `min-width: 46px` on cards; `42%`, `min-width: 50px` on hero avatar).
  - Apply a subtle `drop-shadow` for edge separation without adding any border.
- **Flag fidelity:** Preserve true official flag aspect ratios and crisp vector proportions without distortion so each country (`MY`, `TH`, `SG`, `JP`, etc.) is immediately recognizable.
- **Zero leakage to Indonesia:** Render only when `country_code` is set and non-`ID`. Indonesia categories (`country_code` null or `'ID'`) must never render `.aligo-flag-ribbon`.

### Non-game products
- Use official service logos and relevant objects in their native colors.
- Do not add game characters.
- Maintain quality and visual balance comparable to game product cards.
- E-wallet, mobile credit/data, electricity, streaming, and digital services must look like ALIGO product artwork, not unrelated generic templates.

## Revision policy

- Audit existing artwork before changing it.
- Do not revise an artwork that already passes QC merely to create a new version.
- **Non-retroactive protection:** Do not alter the 108 already-live brand artworks merely because stricter QC rules were added; revise live artwork only upon a verified anomaly report or explicit user request.
- Make targeted revisions only.
- Create a contact sheet for batches and revisions; inspect it visually alongside mandatory 100%/200%/300% full-resolution master QC before approval. Never approve based solely on a contact sheet, thumbnail, or automated score.
- Never stretch, distort, or crop official logos improperly.
- Garena Shell is permanently discontinued and must not be recreated.

## Mandatory QC gate (see `catalog-image-anomaly-prevention.md`)

Every new or revised image must complete the full QC protocol in `catalog-image-anomaly-prevention.md` before entering the catalog:
- **100% visual inspection** across the entire canvas (top area, directly above and around the logo, all four edges, and background) at **100%, 200%, and 300% zoom**.
- **Anomaly screening:** zero ghost text, stray text, watermarks, residual characters, generative artifacts, foreign objects, halo, ringing, blur, pixel noise, banding, oversharpening, or transparency damage.
- **Pre-WebP and post-WebP verification:** verify clean lossless composition before encoding and confirm WebP encoding introduces no visible degradation.
- **File integrity:** exact dimensions (`1005×1350` master, `320×430` thumbnail), verified `image/webp` MIME, valid file size, recorded SHA-256, and verified master–thumbnail parity.
- **QC status & failure isolation:** assign `PASS`, `REPAIR`, or `REJECT`. Only `PASS` images may enter the catalog. If one image fails (`REPAIR`/`REJECT`), quarantine only that image without blocking other `PASS` candidates in the batch.
- **Automated analysis boundary:** automated image checks are assistive preflight tools only and can never grant `PASS` without full visual inspection.

## Mandatory workflow

1. Audit active products and current `image_path` / `image_thumb` references.
2. Research official asset sources and record source URLs.
3. Select appropriate product imagery.
4. Compose using the official ALIGO template and emblem.
5. Inspect the pre-WebP lossless master for anomalies, then export exact master (`1005×1350`) and thumbnail (`320×430`) optimized WebP files.
6. Run the full mandatory QC checklist in `catalog-image-anomaly-prevention.md` (100%/200%/300% visual inspection, pre/post-WebP comparison, anomaly/artifact screening, logo identity, dimensions, MIME, file size, SHA-256, and master–thumbnail parity) and assign `PASS`, `REPAIR`, or `REJECT`.
7. Generate and inspect a contact sheet for batches/revisions as a supplementary consistency check (never as a substitute for 100%/200%/300% QC).
8. Hold any `REPAIR`/`REJECT` images in isolation without blocking `PASS` candidates; apply targeted fixes or replace sources and re-run full QC from scratch.
9. **Local cache & asset refresh (mandatory before local QA):** After any artwork or CSS change in the local environment, rebuild storefront CSS bundles (`npm run build:storefront`) when CSS changed, clear local Laravel caches (`php artisan view:clear`, `php artisan cache:clear`, `php artisan config:clear`, `php artisan route:clear`), and perform a browser hard reload (cache bypass) so QA never inspects stale cached assets. Clearing local caches does **not** refresh Production Cloudflare R2/CDN cache until an approved deployment runs.
10. Deploy to Cloudflare R2 (only with explicit approval) and update both `service_categories.image_path` and `image_thumb` through an idempotent seeder or established safe mechanism; clear relevant cache.
11. Verify live CDN responses (HTTP 200 and `image/webp`), actual storefront rendering, desktop 1366×900 and mobile 390×844, zero broken images, zero horizontal overflow, and zero relevant JS console errors.
12. Remove obsolete versions/test files only after checking all references.

## Cleanup safety

- Check code, database, and CDN references before deleting an asset.
- Remove obsolete versions from local, Git, VPS, and R2 only when no active reference remains.
- Never delete shared template assets, the official emblem, database backups, environment files, or credentials.
- Do not change SKU, prices, sellers, slug, customer input, checkout, payment, fulfillment, or order history during an artwork-only task.

## Required artwork report

Include product names, official asset source URLs, QC status (`PASS`/`REPAIR`/`REJECT`) with completed checklist summary, master/thumb dimensions, file sizes, real MIME, SHA-256 checksums, pre/post-WebP and 100%/200%/300% inspection evidence, CDN status/content type (when deployed), contact-sheet QC, desktop/mobile verification (when deployed), cleanup results, and commit/deployment identifier (when applicable).
