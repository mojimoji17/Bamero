# BAMERO — رنگ و چسب بامرو

Production e-commerce store. WordPress + WooCommerce + HPOS.

## Auth Policy (OWNER-APPROVED SMS-ONLY DECISION — see ADR-005)
- Decision: if customer OTP authentication is included later, use Melipayamak SMS OTP only; TOTP and alternate OTP channels are excluded.
- Status: **not implemented**; this repository has no customer-authentication plugin or SMS OTP endpoint.
- Standards status: SMS-only does not satisfy OWASP ASVS 5.0.0 V6.6.1 Level 2; no conformance or production-readiness claim is made.
- See `SECURITY.md` and `docs/ADR-005-AUTHENTICATION.md`; Gate 4 implementation and verification remain open.

## Standards audit
- Current source-based standards, security, accessibility, responsive and release-gap review: [docs/STANDARDS-AND-COVERAGE-AUDIT.md](docs/STANDARDS-AND-COVERAGE-AUDIT.md).

## Release Engineering & Gates
- Delivery follows the 8-Gate model (`Gate 0` through `Gate 7`) documented in `docs/RELEASE-GATES.md`.
- Day-to-day operations, incident response and rollback: `docs/RUNBOOK.md` — partial; its `UNKNOWN` register lists everything that still needs a runtime.

## Performance Target (10K MAU)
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
[ ] If future `bamero-auth` is included: SMS OTP race test passed (two parallel requests, exactly one succeeds)
[ ] HPOS sync status = "No pending orders"
[ ] DISALLOW_FILE_EDIT = true in wp-config.php
[ ] PHP execution blocked in /wp-content/uploads/
[ ] Database backup verified restorable

## Rollback
1. Restore database from pre-deploy snapshot
2. Revert theme/plugin files via git
3. Verify HPOS table integrity: `wp wc hpos status` → expect `Unsynced orders: 0`
   (count of pending orders alone: `wp wc hpos count_unmigrated`)
4. Smoke test: add product → checkout → Zibal redirect
