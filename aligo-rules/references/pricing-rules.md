# ALIGO Pricing Rules

## Single source of truth

`App\\Support\\ProgressivePricing` is the only authoritative implementation for calculating ALIGO selling prices. Never create a parallel formula, hardcode a selling price, or independently approximate the margin.

## Mandatory invariants

- Use the existing `ProgressivePricing` implementation and its configured tiers, margin targets, and rounding behavior.
- **Small-nominal tier (`Rp0–Rp5.000`, all categories):** Target margin is **Rp70** (`SMALL_MIN_MARGIN = 70`), rounded **up** to the nearest **Rp10** (`ceil10(cost + 70)`). Effective margin after rounding may exceed Rp70 (e.g., modal Rp1.616 → Rp1.686 → Rp1.690, effective margin Rp74; modal Rp1.600 → Rp1.670, effective margin Rp70). Do not revert this tier to Rp100.
- All other tiers (`Rp5.001–10.000` target Rp200 / step Rp50, `Rp10.001–15.000` target Rp350, `Rp15.001–20.000` target Rp500, `Rp20.001–25.000` target Rp800, plus E-Wallet, PLN, and Global `> Rp25.000` tiers) remain unchanged unless explicitly authorized.
- Preserve the current global pricing policy unless the user explicitly authorizes a policy change.
- `margin_type` must be `flat` for the affected ALIGO products. Do not write `fixed` as a synonym: the existing application has previously interpreted `fixed` as percentage-based, causing incorrect prices.
- Store a selling price that exactly matches `ProgressivePricing::calculateSellPrice()` for the current modal and applicable configuration.
- Selling price must not be below modal.
- Do not invent a margin, markup, discount, or special pricing tier for an individual SKU.
- Do not change unrelated product prices.

## Required workflow

1. Read the current calculator implementation and tests. Do not rely on memory for the current tier values.
2. Obtain the current modal from the selected, valid seller (passing all checks in `seller-selection.md`, including verified Indonesia market compatibility).
3. Determine the applicable product/pricing configuration exactly as the application does.
4. Calculate the selling price by calling the authoritative calculator.
5. Update only the intended SKU fields.
6. Verify stored `margin_type`, modal/cost, margin fields, and `sell_price`.
7. Independently recompute expected price through `ProgressivePricing::calculateSellPrice()` and compare every affected SKU.
8. Report mismatch count. A successful audit requires zero mismatches.

## Seller/modal change

Any seller or modal change requires a fresh price calculation and database parity audit. Never leave an old selling price attached to a changed modal.

## Prohibited actions

- No hand-calculated production prices.
- No direct SQL price update without invoking or exactly reproducing the authoritative application calculator in a controlled migration/seeder path.
- No `fixed` value for `margin_type`.
- No changes to global margin tiers or rounding rules without explicit user approval.
- No real Digiflazz transaction for price testing.

## Required report

For each affected SKU, show SKU, product, seller, modal, `margin_type`, calculated selling price, stored selling price, margin, and parity result. State the mismatch count explicitly.
