# ALIGO Production Safety, Database, Testing, and Deployment

## Scope discipline

- Confirm whether work targets local, staging, or production.
- Production root commonly used for ALIGO: `/var/www/aligo`; production database commonly used: `aligo_prod`. Verify current configuration instead of assuming.
- Keep changes limited to explicitly requested SKUs, categories, and files.
- Do not expose `.env`, credentials, API keys, tokens, customer data, or database dumps.

## Backup

Before production database changes, destructive changes, bulk imports/deletes, migrations with data impact, or risky deployment:
1. Create a timestamped database backup.
2. Confirm the backup file exists, is non-empty, and has restrictive permissions.
3. Record its exact path and size.
4. Do not delete or overwrite existing backups as part of routine cleanup.

For risky code changes, use the repository's established backup/version-control workflow. Never store secrets in Git.

## Database and data integrity

- Prefer migrations/seeders/services that are repeatable and idempotent.
- A rerun must not create duplicate products, mappings, orders, or records.
- Use transactions for multi-record changes where appropriate.
- Verify foreign keys and references before deleting or changing records.
- Never delete order history, payment records, customer records, fulfillment logs, audit trails, or backups to tidy a catalog.
- Before deleting a product/SKU, check references in orders, transactions, mappings, scheduled jobs, and external provider dashboards.
- Do not assume removing a product from the storefront removes it from the supplier dashboard, or vice versa.
- Preserve existing identifiers unless a change is explicitly required.

## Testing

- Prefer unit and feature tests, mocks, fixtures, and provider sandbox facilities.
- Never initiate a real Digiflazz purchase, customer charge, payment, refund, or other financial transaction for testing without explicit authorization for that exact action.
- Test success, pending, failure, retry, duplicate callback/webhook, and idempotency paths where relevant.
- Run the narrow relevant test suite, then broader tests when risk warrants.
- Report exact test counts and assertions. A passing mock test is not proof of a live supplier transaction.

## Deployment

1. Review the diff and ensure no unrelated changes or secrets.
2. Run tests and build steps.
3. Commit with a descriptive message.
4. Push to the intended branch (commonly `main`, but verify task instructions).
5. Deploy to the verified production directory.
6. Run required migrations/cache operations safely.
7. Reload services only when required and through the established deployment process.
8. Verify production behavior after deployment.

Do not report deployment success until the deployed commit/version and live behavior are checked.

## Production verification

- Verify actual affected pages/endpoints and relevant data.
- For UI changes, inspect desktop and mobile rendering; check console errors, network failures, clipping, and horizontal overflow.
- For catalog sync, compare the exact SKU set between ALIGO database and Digiflazz Buyer dashboard.
- For pricing, compare all stored values to the authoritative calculator.
- For images, verify CDN response status (`HTTP 200`), real `image/webp` content type, and SHA-256/visual parity against the QC-`PASS` local master and thumbnail (see `catalog-image-anomaly-prevention.md`). HTTP 200 and `image/webp` alone do not prove an image is anomaly-free.
- HTTP 200 alone is not sufficient to prove correct behavior.

## Reporting

Separate:
- Confirmed by direct production inspection.
- Confirmed by automated tests.
- Reported by a subagent but not independently inspected.
- Not verified / blocked.
