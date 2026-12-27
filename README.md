# BAMERO — رنگ و چسب بامرو

Production e-commerce store. WordPress + WooCommerce + HPOS.

## Live Deployment

| Item | Detail |
|---|---|
| URL | http://176.97.218.185 |
| Server | Debian 13 · Nginx · PHP 8.4 · MariaDB 11.8 |
| Commit | `339b584` (main) |
| Deployed | 2026-12-16 |

SSH access and deploy commands are recorded on the server.
See `docs/RUNBOOK.md` §3 for the deploy procedure.

WordPress admin panel at the URL above (user: `bamero_admin`).

CI: 7 GitHub Actions jobs — lint, phpcs, phpstan(L6), phpunit,
js-ux-tests, zibal-smoke, composer-audit — [all green on main](https://github.com/mojimoji17/Bamero/actions).
(CodeRabbit review is a GitHub App check, not a CI job. The manual `UIUX Verify` workflow runs the real-theme Playwright/Lighthouse check on demand.)

## Auth Policy (OWNER-APPROVED SMS-ONLY DECISION — see ADR-005)
- Decision: customer login and registration use SMS OTP through Melipayamak only; TOTP and alternate OTP channels are excluded.
- Status: **implementation merged to main** (PR #102, PR #103) with deterministic unit tests; the plugin itself is not deployed. Live WordPress/WooCommerce behavior, Melipayamak sender/credentials/delivery, staging verification and owner UAT remain **UNKNOWN**.
- Standards status: SMS-only does not satisfy OWASP ASVS 5.0.0 V6.6.1 Level 2; no conformance or production-readiness claim is made.
- See `SECURITY.md` and `docs/ADR-005-AUTHENTICATION.md`; staging verification, provider account setup and production approval remain open.

## Standards audit
- Current source-based standards, security, accessibility, responsive and release-gap review: [docs/STANDARDS-AND-COVERAGE-AUDIT.md](docs/STANDARDS-AND-COVERAGE-AUDIT.md).
- UI/UX audit and redesign plan: [docs/UIUX-AUDIT.md](docs/UIUX-AUDIT.md).

## Release readiness
- Release readiness uses risk-based criteria in `docs/RELEASE-GATES.md`; only gates relevant to the candidate's changed features and risks apply.
- Day-to-day operations, incident response and rollback: `docs/RUNBOOK.md` — partial; its `UNKNOWN` register lists everything that still needs a runtime.

## Performance goals (not yet measurable)
- Checkout P95 < 3s — **not measurable from this code today.** There is no
  timing instrumentation in the runtime code: `wp-content/` contains **zero**
  `microtime(` and **zero** `hrtime(` calls, and the payment audit records
  carry no durations, so WooCommerce's logs cannot answer this either. *(The
  only `microtime(` **call** in this repository is a deadline loop in
  `tests/Unit/CurlTransportTest.php`, used to stop a fake slow transport — its
  value is never recorded, so it measures nothing about the store. A grep for
  `microtime(` also returns `tests/Unit/DocsIntegrityTest.php`, which only
  counts that text to prove this sentence.)* It is a
  **target, not a
  measurement** — recorded that way rather than with a method that does not
  exist. See `docs/RUNBOOK.md` §6; backlog **M-07** (30 s cURL timeout against
  this < 3 s target) is a product decision and still open.
- Add-to-cart error rate < 0.5% — **also not measurable today**, and for a
  stronger reason than P95: `wp-content/` contains **no add-to-cart code at
  all** (a grep for `add_to_cart` / `woocommerce_add_to_cart` returns nothing),
  because the storefront runs on WooCommerce core, which this repository does
  not instrument. There is no counter to read, so the number cannot come from
  this codebase — it needs a runtime and an analytics path. A **target**, like
  the P95 above, not a measurement.
- HPOS order storage — **what is verified here is the plugin's
  *declaration*, not the store's state.** `tests/Unit/HposCompatibilityTest.php`
  (PR #20) proves the entrypoint binds
  `FeaturesUtil::declare_compatibility( 'custom_order_tables', …, true )` to
  `before_woocommerce_init` with the right arguments; that is a property of the
  code and it runs in CI. Whether the **tables are actually authoritative on a
  given install** is a runtime fact and is **`UNKNOWN` from this machine** —
  it is a Deployment Gate checkbox below (`wp wc hpos status` →
  `HPOS enabled?: yes`), not something a green build can confirm.

## Deployment Gate
Before production:
[ ] Staging URL tested with real Zibal sandbox transaction
[ ] Before deploying `bamero-auth`: staging SMS OTP race test passed (two parallel requests, exactly one succeeds); deterministic local unit tests are not live staging evidence
[ ] HPOS sync status = "No pending orders"
[ ] DISALLOW_FILE_EDIT = true in wp-config.php
[ ] PHP execution blocked in /wp-content/uploads/
[ ] Database backup verified restorable

## Rollback

1. Stop the affected operation; for payment incidents, disable the Zibal gateway.
2. Preserve logs, order IDs, provider track IDs and all customer/order/payment data.
3. Disable or revert the affected code/configuration through the reviewed deployment path.
4. Reconcile WooCommerce orders with Zibal provider state before changing payment status.
5. Verify HPOS synchronization where order state is affected, then run the relevant checkout/payment smoke test.

Restoring a pre-deploy database is an exceptional, owner-approved recovery action,
not the default rollback: it may erase orders or payment records created after
the snapshot. Follow the data-preservation procedure in `docs/RUNBOOK.md` §4.
