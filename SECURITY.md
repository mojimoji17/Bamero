# Security Policy

## SMS Authentication Constraints (Enforced)
- SMS OTP codes: single-use, 5-minute expiry, maximum 3 attempts per number per hour
- Every OTP verification: atomic UPDATE with `used_at IS NULL` condition [citation:19]
- TOTP fallback: MUST be implemented and visible. Hiding it violates NIST RESTRICTED requirements [citation:28]
- Phone number validation: verified at enrollment before use for login [citation:27]

## WordPress Hardening (Mandatory)
- `DISALLOW_FILE_EDIT = true`
- `wp-config.php` protected via server config
- PHP execution blocked in `/wp-content/uploads/`
- 2FA required for all administrator accounts (TOTP)
- Database user permissions: SELECT, INSERT, UPDATE only (no DELETE/ALTER) [citation:8]

## Zibal Integration Security
- Verify callback signature on every return
- Store trackId server-side before redirect
- Verify transaction via Zibal REST before marking order paid
- Never trust callback parameters alone
