# ALIGO Catalog Image Anomaly Prevention & Mandatory QC

This reference establishes permanent image quality safeguards and a mandatory Quality Control (QC) gate for all ALIGO catalog artwork. It reinforces `catalog-image-rules.md` and does not weaken or replace any existing ALIGO rule.

## Scope and non-retroactive policy

- Applies mandatorily to **every new catalog image** and **every explicitly requested artwork revision** before it may enter the ALIGO catalog.
- **Do not alter the 108 already-live brand artworks** merely because this rule exists. Existing live artwork may only be revised when a verified anomaly is reported or when explicitly requested by the user.
- **Do not modify Production configuration, database, R2, or storefront behavior** as part of a local rules/QC definition task.

---

## Permanent case study: ghost text above logos

### Incident summary
During catalog artwork review, **ghost text** (faint residual lettering / leftover promotional or title text) was discovered **directly above the game logo** on three titles:
1. **Crystal of Atlan**
2. **Farlight 84**
3. **Snowbreak Containment Zone**

### Root causes identified
- Source key art contained publisher taglines, subtitles, or promotional text near the logo zone that was only partially removed, masked, or inpainted.
- Faint residual characters and low-opacity alpha remnants were invisible at thumbnail size (320×430) or in small contact-sheet previews.
- Relying on quick overview checks or automated scores missed low-contrast text remnants and edge halos around the logo.

### Permanent prevention mandate
Every rule in this document is designed so this class of defect cannot pass into the ALIGO catalog again:
- Inspect the **entire canvas**, with mandatory focused inspection **above and around the logo**.
- Require **100% full-resolution visual inspection at 100%, 200%, and 300% zoom**.
- Inspect both **pre-WebP** and **post-WebP** outputs.
- **Never pass an image based solely on automated scores, thumbnails, or contact sheets.**

---

## Mandatory anomaly detection categories

### 1. Content, text, and generative anomalies
Inspect and reject/flag any occurrence of:
- **Ghost text:** faint, low-opacity, blurred, or partially erased text remnants (especially directly above/around the logo or in dark/textured backgrounds).
- **Stray text:** leftover publisher taglines, release dates, version numbers, store labels, age ratings, copyright lines, or promotional copy.
- **Watermarks:** stock agency marks, press-kit stamps, scraper logos, or subtle diagonal/corner overlays.
- **Residual characters:** clipped letters, stray strokes, punctuation fragments, or remnants left behind after cropping/masking.
- **Generative artifacts:** AI inpainting/outpainting smears, repeating texture patches, warped anatomy/weapons, melting edges, or pseudo-text gibberish.
- **Foreign objects:** stray UI buttons, platform badges, leftover frame borders, unintended objects, or elements belonging to another title.

### 2. Technical and visual degradation
Inspect and flag any occurrence of:
- **Halo:** bright or dark artificial glow/outline around characters, logo edges, or masked seams.
- **Ringing / mosquito noise:** wavy edge ripples around high-contrast boundaries (logo lettering, ALIGO emblem, divider curves).
- **Blur / softness:** loss of crispness caused by low-resolution sources, excessive upscaling, or aggressive smoothing.
- **Pixel noise:** unnatural grain, luminance speckle, or chroma noise in dark atmospheres or flat panels.
- **Banding:** visible color stepping in dark gradients or the lower blue textured panel.
- **Oversharpening:** jagged/aliased edges, harsh white/black edge outlines, or exaggerated micro-contrast.
- **Transparency damage:** alpha fringing (white/dark matte edges on pasted logos), unintended semi-transparent holes, or dirty alpha cutouts.

### 3. Logo and original game identity integrity
- Official game/service logo must remain **authentic, legible, properly proportioned, and correctly colored**.
- Logo must **not** be stretched, squashed, recolored, misspelled, clipped by panel edges, or colliding with the white curved divider or ALIGO emblem.
- Character/key art must unmistakably belong to the **exact official game/product** (no wrong-game assets, no unverified fan art, no AI-altered character identity) and must feature cohesive, full-bleed cinematic atmosphere/lighting (never a generic pasted-on character cutout over a flat gradient or 2D minimap).
- For **international variants**, hero artwork must be **distinct from the Indonesia artwork**, unique per target country (never swapped or duplicated across countries), and must keep the base WebP clean without baked-in flag ribbons (flag ribbon is rendered via full-bleed diagonal UI/CSS overlay with **no gold/yellow border, no inset/padding, and no text**, strictly excluded from Indonesia products).
- Official ALIGO template elements (curved divider, centered official ALIGO emblem, lower textured blue panel, and `ALIGO TOP UP` strip where applicable) must remain clean and unaltered.

---

## Mandatory full-canvas inspection zones

Inspect every image systematically across all five zones:
1. **Top area (upper edge & upper atmosphere):** check for leftover titles, publisher banners, ratings, or 1–2 px crop borders.
2. **Logo zone (directly above, beside, behind, and below the logo):** primary hot-spot for ghost text, residual letters, alpha fringing, and haloing (directly addressing the Crystal of Atlan, Farlight 84, and Snowbreak Containment Zone pattern).
3. **All four edges & corners:** check for incomplete crops, stray border lines, clipped text, or unmasked seams.
4. **Background & panels:** check upper cinematic atmosphere, white divider seam, and lower blue panel for banding, noise, smears, or ghosting.
5. **Entire canvas (100% sweep):** methodical top-left to bottom-right visual scan so no region is skipped.

---

## Mandatory 100% visual inspection & multi-level zoom protocol

Every candidate master image **must** undergo direct visual inspection at all three zoom levels:

| Zoom Level | Primary Inspection Focus |
| :--- | :--- |
| **100% (1:1 pixels)** | Overall composition, ALIGO template alignment, official emblem placement, logo balance, character framing, safe cropping, contrast, and product identity. |
| **200%** | High-risk zones: top area, area directly above and around the logo, divider curve/emblem edges, all 4 image borders, and background gradients. |
| **300%** | Micro-level defect hunt: faint ghost text, residual strokes, halo, ringing, pixel noise, oversharpening edges, banding, and transparency/alpha fringing. |

> **Low-contrast ghost-text check:** During inspection (without saving changes to the asset), temporarily raising brightness/contrast or inspecting dark/blue zones closely is strongly recommended to expose near-invisible residual text.

### Hard prohibitions (anti-shortcut rules)
- **Never** approve (`PASS`) an image based solely on automated scores, OCR output, SSIM/PSNR metrics, or script checks.
- **Never** approve (`PASS`) an image based solely on inspecting the 320×430 thumbnail or a multi-image contact sheet. Contact sheets are supplementary for batch consistency, not a substitute for 100%/200%/300% master inspection.

---

## Pre-WebP and post-WebP inspection

QC must verify **both** stages:
1. **Pre-WebP (lossless composition / PNG master before encoding):**
   - Confirm zero ghost text, stray text, watermarks, residual characters, generative artifacts, alpha fringing, or cropping defects before lossy compression.
2. **Post-WebP (encoded WebP master at quality 88–90 and WebP thumbnail):**
   - Compare post-WebP directly against pre-WebP at 100%–300% zoom.
   - Confirm WebP encoding did **not** introduce ringing around logo text/emblem, banding in gradients/blue panel, blockiness, blur, or noticeable color shift.
   - If WebP compression introduces visible artifacts, adjust encoding parameters or clean the source composition and re-verify.

---

## Technical, dimension, and file-integrity validation

Every candidate pair (master + thumbnail) must pass all technical checks:

1. **Exact dimensions:**
   - Master: exactly **1005 × 1350 px** (portrait 3:4).
   - Thumbnail: exactly **320 × 430 px**.
2. **MIME type & binary header:**
   - Verified real MIME type **`image/webp`** via file header / magic bytes (`RIFF....WEBP`), not merely a `.webp` filename extension.
3. **File size sanity:**
   - Non-zero, within a reasonable range for 1005×1350 WebP q88–90 and 320×430 WebP (flag abnormally tiny files that suggest corruption/over-compression or abnormally huge files that suggest failed optimization).
4. **SHA-256 checksums:**
   - Compute and record **SHA-256** hashes for both master and thumbnail.
   - The deployed/staged files must match the QC-approved SHA-256 bit-for-bit.
5. **Master–thumbnail consistency:**
   - The 320×430 thumbnail **must be generated directly from the exact QC-approved 1005×1350 master** (never from an older draft or different crop).
   - Verify visual parity side-by-side (identical framing, logo, colors, and clean rendering) and record the paired paths and SHA-256 hashes.

---

## Mandatory QC status system

Every new or revised catalog image must receive one explicit QC status:

| Status | Definition | Required Action |
| :--- | :--- | :--- |
| **`PASS`** | All visual (100%/200%/300%), anomaly-free, pre/post-WebP, logo/identity, dimension (1005×1350 & 320×430), MIME, file-size, SHA-256, and master–thumbnail consistency checks are 100% satisfied. | Eligible to proceed into the ALIGO catalog pipeline. |
| **`REPAIR`** | Official source artwork is valid and high enough quality, but fixable anomalies exist (e.g., faint ghost text, minor edge halo, slight logo misalignment, WebP ringing/banding, or out-of-sync thumbnail). | Hold this image only, apply targeted fix, and **re-run the full QC cycle from scratch**. |
| **`REJECT`** | Source artwork is unofficial/wrong game, resolution is too low (blur/heavy upscaling), logo/identity is broken or distorted, severe generative artifacts exist, watermark cannot be cleanly removed, or defect persists after repair. | Hold and discard candidate; source a new official asset and run full QC. |

### Non-blocking failure isolation rule
- **No image may enter the catalog without `PASS`.**
- If one image receives `REPAIR` or `REJECT`, **quarantine only that failing image**. Do **not** block, delay, or revert other candidate images in the same batch that have already achieved `PASS`.

---

## Role of automated image analysis (assistive only)

Automated image analysis is **encouraged as a preflight / early-warning layer** to speed up triage, but it is **never a replacement for visual inspection**.

### Recommended automated preflight checks
- **Technical validator:** exact pixel dimensions (`1005×1350` & `320×430`), WebP magic bytes / `image/webp` MIME, file size bounds, and SHA-256 generation.
- **Master–thumbnail parity check:** downsample master to 320×430 and compute SSIM / perceptual hash diff against the candidate thumbnail to catch stale/mismatched thumbnails.
- **Pre- vs post-WebP diff check:** compute SSIM/PSNR/max-pixel-delta between lossless pre-WebP and encoded WebP to flag unexpected compression degradation.
- **Text/ghost-text pre-scanner:** high-sensitivity OCR + contrast-enhanced edge/text-region scan focused on the **top zone** and **above-logo zone** (flagging unexpected text boxes for human review).
- **Artifact heuristics:** Laplacian variance (blur detection), border-line variance (incomplete crop detection), alpha-fringe detection on logo layers, and gradient banding metrics.

### Hard boundary
- Automated tools may automatically flag an image as **Needs Review / `REPAIR` / `REJECT`**.
- Automated tools may **never** unilaterally issue **`PASS`**. Low-opacity ghost text, stylized watermarks, subtle AI artifacts, and wrong-character identity frequently evade automated detectors; **100%/200%/300% visual inspection remains mandatory for every `PASS`.**

---

## Repeatable Final QC Checklist (per image)

Run and record this checklist for every candidate image before approving it for catalog entry:

```markdown
### Image QC Record
- **Product / Brand:** <name>
- **Source URL(s):** <official publisher/source URL>
- **Master Path & SHA-256:** `<path>` | `<sha256>`
- **Thumb Path & SHA-256:** `<path>` | `<sha256>`

#### A. Technical & File Integrity
- [ ] Master dimensions exactly `1005 × 1350` px
- [ ] Thumbnail dimensions exactly `320 × 430` px
- [ ] Real MIME verified as `image/webp` (magic bytes) for both master and thumbnail
- [ ] File sizes valid and optimized (master WebP q88–90, non-zero, no anomalies)
- [ ] SHA-256 recorded for both master and thumbnail
- [ ] Thumbnail generated directly from the exact final master (visual & framing parity verified)

#### B. Pre-WebP vs Post-WebP Comparison
- [ ] Pre-WebP lossless master inspected and clean
- [ ] Post-WebP compared directly against pre-WebP (no added ringing, banding, blockiness, or color shift)

#### C. Full-Canvas Zone Inspection (100% / 200% / 300% Zoom)
- [ ] Inspected at **100% zoom** (overall composition, template, balance, identity)
- [ ] Inspected at **200% zoom** (top area, above/around logo, divider/emblem, all 4 borders, background)
- [ ] Inspected at **300% zoom** (micro-artifacts, faint ghost text, edge quality, alpha seams)
- [ ] **Top area** clean (no stray titles, banners, ratings, or border lines)
- [ ] **Area above & around logo** clean (zero ghost text, zero residual strokes — Crystal of Atlan / Farlight 84 / Snowbreak lesson)
- [ ] **All 4 edges & corners** clean (no leftover borders or clipped characters)
- [ ] **Background & panels** clean (no smears, ghosting, or foreign objects)

#### D. Anomaly & Degradation Screening
- [ ] Zero ghost text, stray text, watermarks, or residual characters
- [ ] Zero generative / AI inpainting artifacts or foreign objects
- [ ] Zero halo, ringing, blur, pixel noise, banding, oversharpening, or transparency/alpha damage

#### E. Identity, International Parity & ALIGO Template Compliance
- [ ] Official game/product logo authentic, crisp, unstretched, unclipped, and centered properly
- [ ] Character/artwork unmistakably matches the official product with high character quality and cohesive cinematic background (not a generic pasted cutout)
- [ ] Official ALIGO emblem, curved divider & blue panel intact (no legacy NT/NESSTA branding, no prices/promos)
- [ ] *(If international)* Hero artwork is distinct from Indonesia and not swapped/duplicated with another country
- [ ] *(If international)* Diagonal top-left flag ribbon is full-bleed (44% card width, max 88px desktop, proportional mobile), zero gold/yellow border, zero inset/padding, zero text, true flag aspect ratio, and zero leakage to Indonesia products

#### F. Local Cache Refresh & Desktop/Mobile Visual QA
- [ ] Local Laravel caches cleared (`view:clear`, `cache:clear`, `config:clear`, `route:clear`) and CSS bundles rebuilt (`npm run build:storefront`) if CSS changed
- [ ] Visual QA completed with browser hard reload at **Desktop `1366×900`** and **Mobile `390×844`** (0 broken images, 0 console errors, 0 horizontal overflow)

#### G. Anti-Shortcut & Final Decision
- [ ] Decision NOT based solely on automated scores, thumbnail, or contact sheet
- [ ] **QC Status:** `[ ] PASS` | `[ ] REPAIR` | `[ ] REJECT`
- [ ] **Failure Isolation:** If `REPAIR`/`REJECT`, image quarantined without blocking other `PASS` candidates
- [ ] **Notes / Required Fixes:** <none or exact coordinates/issues>
```
