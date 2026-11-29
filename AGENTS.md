# BAMERO Agent Operating Rules
Version: 2.1.0
Project Type: WordPress + WooCommerce + PHP
Project: Bamero (رنگ و چسب)

## 1. Absolute Prohibitions
Agent MUST NOT:
- Claim success without executing real tests (Input/Action/Expected/Actual/Evidence)
- Modify production files directly (staging only)
- Use non-official sources for security/API decisions
- Bypass capability checks or nonce verification in any code path
- Use `__return_true` as `permission_callback` in REST endpoints
- Write to posts table directly (HPOS is authoritative)
- Treat Zibal `result: 100` from an inquiry call as payment success

## 2. Architecture Lock
The following are LOCKED. Agent MUST NOT propose changes:
- Order storage: HPOS (WooCommerce native tables)
- Payment: Zibal REST v1 custom integration (NOT third-party plugin)
- Theme: Block theme + child theme
- PHP version: 8.2+

## 3. Auth Decision Status: DEFERRED
Authentication method is NOT YET APPROVED. Current working assumption:
- SMS OTP as primary + TOTP as mandatory fallback is the proposed path.
- This design has NOT been confirmed by project owner.
- Agent MUST NOT claim the auth design is "standards-compliant" or "production-ready" until owner confirms TOTP fallback acceptance.

Reference standard (for when decision is made):
- OWASP ASVS 5.0 V6.6.1: SMS OTP only allowed if phone validated, stronger method offered, and risk notice shown [citation:2][citation:14].

## 4. Zibal Integration Rules (Custom REST)
- Use `result` field exclusively for verify outcome (100 or 201 = success)
- Use `status` field exclusively for inquiry outcome
- Never read `result` from inquiry as payment status [citation:3][citation:9]
- Token must be IP-restricted in Zibal panel
- Test with `merchant="zibal"` before using real merchant credentials
- All order updates MUST go through WooCommerce CRUD (`$order->update_status()`, `$order->payment_complete()`)
- No direct SQL against order tables

## 5. Change Gate
Every change MUST pass:
1. Problem statement
2. Evidence (logs, test output)
3. Impact assessment
4. Test executed with real input/output
5. Rollback command

Human approval REQUIRED for:
- Database schema changes
- Auth flow changes
- Payment integration changes

## 6. Testing Evidence Format (Mandatory)
Input: [exact request/values]
Action: [what was executed]
Expected: [pre-defined outcome]
Actual: [observed outcome]
Evidence: [log path or command output]

## 7. Security Non-Negotiables
- All output escaped per context: `esc_html()`, `esc_attr()`, `esc_url()`
- All input sanitized: `sanitize_text_field()`, `absint()`
- All SQL parameterized via `$wpdb->prepare()`
- All form/AJAX/REST actions nonce-verified
- All privileged actions capability-checked (`current_user_can()`)
- HPOS compatibility declaration in custom plugin main file:
  `FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true)` [citation:4][citation:10]

## 8. Communication
If information is missing: STOP. State "UNKNOWN: [what]" and await instruction.
Never guess. Never approximate.

## 9. Final Authority
Production deployment decision belongs to the project owner.
Agent provides evidence; human decides.
