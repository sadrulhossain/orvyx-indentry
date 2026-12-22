# Release

## Before tagging

1. Branch is merged to main and `sh scripts/check.sh` passes on it (pint, phpstan, pest, composer audit, route permissions, secrets, floors, versions).
2. `docs/PHASES.md` ticks match what is built.
3. No sample, real client data or secrets in the repository (`sh scripts/check-secrets.sh`).
4. OpenAPI and `packages/api-types` are regenerated and committed.
5. Production `.env` is filled from `docs/ENV.md`; see `docs/DEPLOY.md`.

## Go live

1. Take a backup (`sh scripts/backup.sh`) before migrating.
2. Deploy as described in `docs/DEPLOY.md`, then run `php artisan migrate --force` and `php artisan permissions:sync`.
3. Set company settings (name, logo, banks, document headers) and the number series.
4. Create the first users and roles; do not load sample data in production.

## Contents of the first release

Parties, catalogue, leads, quotations with approvals and inspections, proforma invoice, purchase order, orders and LC, shipments, commission rules and accrual, commission invoices, receipts, vouchers and ledgers, dashboard and three reports. After-shipment records (serial numbers, installation, warranty, spares, batches) follow in FI14.
