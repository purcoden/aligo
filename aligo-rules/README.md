# ALIGO Rules Skill Pack

This folder contains the master ALIGO skill and focused rule references.

## Contents

- `SKILL.md` — mandatory entry point and global principles.
- `references/seller-selection.md` — Digiflazz seller selection and Indonesia target-market compatibility.
- `references/pricing-rules.md` — ProgressivePricing and price parity.
- `references/production-safety.md` — backup, data integrity, testing, deployment.
- `references/fulfillment-rules.md` — `STATUS_ONLY`, `TOKEN`, `CODE`, `ACCESS`, `LINK`, `ASSISTED`, and order lifecycle.
- `references/catalog-rules.md` — SKU, synchronization, grouping and storefront.
- `references/catalog-image-rules.md` — ALIGO artwork source of truth.
- `references/catalog-image-anomaly-prevention.md` — permanent image anomaly prevention, 100%/200%/300% visual QC, `PASS`/`REPAIR`/`REJECT` gate, and repeatable QC checklist.

## Installation

Copy the entire `aligo-rules` directory into the skills location supported by your agent. Keep the `references/` directory beside `SKILL.md`.

For Hermes, a typical user skill location is:

`~/.hermes/skills/`

For Claude Code or Codex, use the skill discovery/location convention configured in that environment. Do not assume every agent automatically discovers a skill just because the files exist.

## Important

This pack records the ALIGO rules known from the project context. Before treating a numeric margin tier, rounding threshold, provider capability, or current production value as authoritative, inspect the current implementation and live data. The skill intentionally does not invent those values.
