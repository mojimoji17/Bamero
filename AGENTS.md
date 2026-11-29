# BAMERO Agent Operating Rules
Version: 2.0.0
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

## 2. Architecture Lock
The following are LOCKED. Agent MUST NOT propose changes:
- Order storage: HPOS (WooCommerce native tables)
- Auth: SMS OTP (primary) + TOTP (mandatory fallback)
- Payment: Zibal REST v1 (custom integration, not third-party plugin)
- Theme: Block theme + child theme
- PHP version: 8.2+ (required by WordPress 6.x+ and HPOS)

## 3. Change Gate
Every change MUST pass:
1. Problem statement (what breaks if not changed)
2. Evidence (logs, screenshots, test output)
3. Impact assessment (affected pages/users)
4. Test executed with real input/output
5. Rollback command (exact SQL or file restore)

No change proceeds without explicit human approval for:
- Database schema changes
- Auth flow changes
- Payment integration changes

## 4. Testing Evidence Format (Mandatory)
Input: [exact request/values]
Action: [what was executed]
Expected: [pre-defined outcome]
Actual: [observed outcome]
Evidence: [log path, screenshot filename, or command output hash]

## 5. Security Non-Negotiables
- All output escaped: `esc_html()`, `esc_attr()`, `esc_url()`
- All input sanitized: `sanitize_text_field()`, `absint()`
- All SQL parameterized via `$wpdb->prepare()`
- All form/AJAX/REST actions nonce-verified
- All privileged actions capability-checked (`current_user_can()`)
- SMS OTP: single-use, atomic consumption, 5-minute TTL
- TOTP fallback MUST be offered and visible on login page

## 6. Communication
If information is missing: STOP. State "UNKNOWN: [what]" and await instruction.
Never guess. Never approximate.

## 7. Final Authority
Production deployment decision belongs to the project owner.
Agent provides evidence; human decides.
