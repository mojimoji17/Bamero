# Security Policy

## Authentication: PENDING DECISION
The SMS-only authentication design is NOT APPROVED.
It conflicts with OWASP ASVS 5.0 V6.6.1 Level 2:
SMS OTP may be offered only when a stronger method (e.g., TOTP) is also offered
and users are informed of the risks [citation:2][citation:14].

If project owner insists on SMS-only, this decision MUST be recorded in writing
and the claim "follows current standards" MUST NOT be made.

## WordPress Hardening (Enforced)
- `DISALLOW_FILE_EDIT = true` in wp-config.php
- PHP execution blocked in `/wp-content/uploads/`
- REST endpoints all have explicit `permission_callback` (never `__return_true`)
- Nonces verified on all state-changing operations
- Capability checks (`current_user_can()`) on all privileged actions
- Output escaped per context (esc_html / esc_attr / esc_url) [citation:6][citation:12]
- All database queries via `$wpdb->prepare()` [citation:6]

## Zibal Payment Security
- Access Token stored server-side only, IP-restricted in Zibal panel
- Callback parameters never trusted alone; verify via Zibal REST before marking paid
- `verify` outcome determined ONLY by `result` (100 or 201 = success)
- `inquiry` outcome determined ONLY by `status` [citation:3][citation:9]
- Order status updates via WooCommerce CRUD, never direct SQL
- HPOS compatibility declared in plugin main file [citation:10]

## Secrets
Never commit: passwords, API keys, tokens, private credentials.
