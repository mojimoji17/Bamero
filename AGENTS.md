# BAMERO Agent Operating Rules
Version: 2.3.0
Project Type: WordPress + WooCommerce + PHP
Project: Bamero (رنگ و چسب)

## 1. Absolute Prohibitions
Agent MUST NOT:
- Claim success without executing real tests (Input/Action/Expected/Actual/Evidence)
- Modify production files directly (staging only)
- Use non-official sources for security/API decisions
- Bypass capability checks or nonce verification in any code path
- Give each REST route an explicit permission callback suited to the route; privileged routes must check capabilities. Public routes must still validate input and control abuse.
- Write to posts table directly (HPOS is authoritative)
- Treat Zibal `result: 100` from an inquiry call as payment success

## 2. Architecture Lock
The following are LOCKED. Agent MUST NOT propose changes:
- Order storage: HPOS (WooCommerce native tables)
- Payment: Zibal REST v1 custom integration (NOT third-party plugin)
- Theme: Block theme + child theme
- PHP version: 8.2+

## 3. Auth Decision: APPROVED SMS-ONLY (OWNER DECISION)
The project owner has explicitly selected **SMS OTP delivered through Melipayamak (ملی پیامک) only**.
- TOTP, authenticator applications, email OTP, passkeys, and alternate OTP delivery channels are OUT OF SCOPE.
- Authentication implementation is NOT YET BUILT or production-ready; this section records the approved product decision, not implementation evidence.
- Phone-number ownership MUST be verified by a one-time SMS challenge before an account is created, linked, or its phone number is changed.
- OTPs MUST be cryptographically unpredictable, single-use, short-lived, stored only as a secure hash, and consumed atomically.
- Limit sends by phone and IP; enforce resend cooldown and attempt limits. Fail safely when the provider is unavailable.
- Use the same outward response for existing and new phone numbers to prevent account enumeration.
- Never log OTP values, provider secrets, or full phone numbers. Keep Melipayamak credentials server-side in deployment secrets.
- Use HTTPS for provider API calls; validate provider responses; fail closed on delivery/verification errors.
- Protect authenticated sessions with Secure, HttpOnly, SameSite cookies, session rotation after authentication, logout invalidation, CSRF protection, and re-authentication before sensitive phone-number changes.
- Present a clear warning that SMS can be exposed through SIM swap, number recycling, device compromise, and telecom interception. Provide a documented support-based recovery process; do not silently fall back to another authentication factor.

Security exception / standards status:
- SMS-only is an explicit owner-approved product decision, but it does **not** satisfy OWASP ASVS 5.0.0 V6.6.1 Level 2's stronger-method offering expectation. Do not claim ASVS V6.6.1 / Level 2 conformance for authentication.
- Apply compensating controls and verify the flow against the applicable remaining ASVS requirements. A standards deviation is not a waiver of secure implementation.
- Melipayamak is the selected provider; API contract, sender line, account credentials, delivery receipts, and staging credentials remain UNKNOWN until supplied and verified.

Decision record: [docs/ADR-005-AUTHENTICATION.md](docs/ADR-005-AUTHENTICATION.md).

Reference: OWASP ASVS 5.0.0 V6.6.1:
https://github.com/OWASP/ASVS/blob/v5.0.0_release/5.0/en/0x15-V6-Authentication.md

## 4. Zibal Integration Rules (Custom REST)
- Use `result` field exclusively for verify outcome (100 or 201 = success)
- Use `status` field exclusively for inquiry outcome
- Never read `result` from inquiry as payment status [citation:3][citation:9]
- Token must be IP-restricted in Zibal panel
- Test with `merchant="zibal"` before using real merchant credentials
- All order updates MUST go through WooCommerce CRUD (`$order->update_status()`, `$order->payment_complete()`)
- No direct SQL against order tables

## 5. Change Gate
For a code change, state the defect or requested behavior and run the relevant checks. Record commands and outcomes.

For changes that affect production configuration, data, payments, or authentication, also describe impact and a tested rollback. Do not add a rollback plan for documentation-only edits.

Human approval REQUIRED for:
- Database schema changes
- Auth flow changes
- Payment integration changes

## 6. Test Evidence
For bug fixes and features, report the checks that were actually run and whether they passed. Use Input / Action / Expected / Actual / Evidence when documenting a live integration or release verification; ordinary code changes do not need a separate evidence form.

## 7. Security Non-Negotiables
- All output escaped per context: `esc_html()`, `esc_attr()`, `esc_url()`
- Validate and sanitize each input for its expected type and context (for example, `sanitize_text_field()` for plain text and `absint()` for positive IDs).
- All SQL parameterized via `$wpdb->prepare()`
- Verify nonces for state-changing browser forms and AJAX; REST routes must use an appropriate permission callback and verify a nonce when using cookie-based authentication.
- All privileged actions capability-checked (`current_user_can()`)
- A custom plugin that reads or changes WooCommerce orders must declare HPOS compatibility in its main file:
  `FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true)` [citation:4][citation:10]

## 8. Communication
If an environment value or external result is missing, label it UNKNOWN and do not invent it. Continue independent work; ask only when the missing information blocks the next required action.

## 9. Final Authority
Production deployment decision belongs to the project owner.
The agent reports verified results and blockers. The owner decides when to deploy to production.
