# BAMERO — رنگ و چسب بامرو

Production e-commerce store. WordPress + WooCommerce + HPOS.

## Auth Policy (Critical)
- Primary: SMS OTP via official Iranian SMS gateway
- Fallback: TOTP (RFC 6238) — REQUIRED, not optional
- Rationale: NIST SP 800-63B classifies SMS as RESTRICTED [citation:28]
- OWASP ASVS 5.0 V6.6.1 Level 2 compliance [citation:27]
- Login page MUST display: "SMS can be intercepted. Enable authenticator app for stronger security."

## Performance Target (10K MAU)
- Checkout P95 < 3s (measured via WooCommerce > Status > Logs)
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
