# BAMERO — رنگ و چسب بامرو

Production e-commerce store. WordPress + WooCommerce + HPOS.

## Auth Policy (PENDING OWNER DECISION — see AGENTS.md §3 & SECURITY.md)
- Status: **DEFERRED** (not yet approved; no standards-compliance claim may be made until confirmed)
- Proposed path (unconfirmed): SMS OTP via official Iranian SMS gateway + mandatory TOTP (RFC 6238) fallback
- Conditional requirement (only if proposed path is approved per OWASP ASVS 5.0 V6.6.1): login page must display `"SMS can be intercepted. Enable authenticator app for stronger security."`
- See `SECURITY.md` and `docs/RELEASE-GATES.md` (ADR-005) for decision status and Gate 4 isolation.

## Release Engineering & Gates
- Delivery follows the 8-Gate model (`Gate 0` through `Gate 7`) documented in `docs/RELEASE-GATES.md`.
- Day-to-day operations, incident response and rollback: `docs/RUNBOOK.md` — partial; its `UNKNOWN` register lists everything that still needs a runtime.

## Performance Target (10K MAU)
- Checkout P95 < 3s — **not measurable from this code today.** There is no
  timing instrumentation anywhere in the repository (no `microtime`, `hrtime`
  or duration logging, and the payment audit records carry no durations), so
  WooCommerce's logs cannot answer this either. It is a **target, not a
  measurement** — recorded that way rather than with a method that does not
  exist. See `docs/RUNBOOK.md` §6; backlog **M-07** (30 s cURL timeout against
  this < 3 s target) is a product decision and still open.
- Add-to-cart error rate < 0.5%
- HPOS authoritative tables confirmed active

## Deployment Gate
Before production:
[ ] Staging URL tested with real Zibal sandbox transaction
[ ] SMS OTP consumption race condition tested (two parallel requests, one succeeds)
[ ] HPOS sync status = "No pending orders"
[ ] TOTP fallback visible on login page
[ ] DISALLOW_FILE_EDIT = true in wp-config.php
[ ] PHP execution blocked in /wp-content/uploads/
[ ] Database backup verified restorable

## Rollback
1. Restore database from pre-deploy snapshot
2. Revert theme/plugin files via git
3. Verify HPOS table integrity: wp wc cot sync --status
4. Smoke test: add product → checkout → Zibal redirect
