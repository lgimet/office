# OFFICE-INVOICE-PAYMENTS-FACTURX-1 — Office

**Status:** `PAYMENTS_FACTURX_IMPLEMENTED_READY_FOR_REVIEW`. The implementation is qualified in development worktrees; PRs remain open and nothing is deployed.

## Change and dependency

Office base: `49e156cf97d3612a7d7d3c28a7803c5fd9e244bc`; branch `feature/office-invoice-payments-facturx-1`.
Office PR #31 is open at https://github.com/lgimet/office/pull/31; code/report commit `e4a6be5092e91a951d8cd105b359ca2cc548fa78`.

`DevsysInvoiceReadService` maps the optional immutable `paymentSnapshot` from `shared/InvoicesApi` to `paid_at_issue` and `amount_due_at_issue`. The invoice detail view shows these issue-time figures separately from the live payment journal, including when the journal is unavailable or the invoice total is zero. No existing commercial edit or payment actions changed.

After shared PR #17 was merged, the Office Composer constraint was changed from the temporary feature branch to `dev-main`; only `devsys/shared` was updated. The final lock and installed vendor resolve to immutable shared `main` commit `e7c6f5eb8616f953037084bd95ec028c1eccec1f`, which contains SDK implementation commit `bf36e62a4c7b77c0cd1425cef381dd680ac22c37`. `composer install --prefer-dist --no-interaction` then verified the lock without further package changes. No global dependency update was run.

## Checks

- `composer test`: PASS — 184 tests / 610 assertions.
- `npm run build`: PASS.
- `node --check public/assets/js/Object/Invoices.js`: PASS.
- PHP lint for changed service and test: PASS.
- `git diff --check`: PASS; build left no generated asset changes.
- `composer audit --locked`: nonzero due to 9 pre-existing `twig/twig` advisories. Twig is unchanged by this PR; dependency remediation is outside this lot and remains for the separate Composer security task.

The initial API qualification used `FACTURX_OFFICE_TEST_ROOT` and `FACTURX_SHARED_TEST_ROOT` explicitly to bind the real HTTP round-trip to these development worktrees. An initial invocation using the test's stale default Office path failed to autoload `CompanyInvoiceNotesService`; with the correct explicit roots the full suite passed. No test was skipped or suppressed.

The service test confirms the two issue-time amounts are mapped from the SDK DTO. API full integration and document validation results are recorded in `Office-Api/docs/reports/OFFICE-INVOICE-PAYMENTS-FACTURX-1.md`.

## Operational boundary

No production call, payment, invoice, migration, configuration, grant, release, vhost, Apache or PHP-FPM change was made. The new API migration 032 remains unapplied in production. No historical snapshots or PDF/Factur-X archives were modified.

Next action: review and merge the API PR #38, SDK PR #17, and this Office PR in dependency order; deployment and migration require a separate authorization.
