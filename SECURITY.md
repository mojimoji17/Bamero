# Security Policy

## Authentication: OWNER-APPROVED SMS-ONLY DECISION; CANDIDATE IMPLEMENTED, PRODUCTION DEPLOYED, OTP VERIFICATION PENDING

**Decision:** Customer authentication uses only one-time passwords delivered by **Melipayamak (ملی پیامک)** through the candidate `wp-content/plugins/bamero-auth/` plugin and native WordPress authentication/session APIs. TOTP, authenticator apps, email OTP, passkeys, and alternate OTP channels are excluded.

This is an owner-approved product decision plus repository implementation covered by deterministic stub-based unit tests. It is **not** a claim of live-provider verification or OTP readiness. The production storefront/deployment was verified on 2026-12-27 (T-051), and `bamero-auth` is active, but no Melipayamak sender/credentials are configured, so OTP delivery remains unverified. The provider API response details, sender line, credentials, delivery receipts, staging account, and provider-specific rate limits remain UNKNOWN until verified from Melipayamak's official documentation and an authorized staging account.

### Candidate implementation in this repository

- `wp-content/plugins/bamero-auth/` loads its 14 `includes/*.php` files explicitly on `plugins_loaded`; no Composer autoloader is required at runtime. Its entrypoint registers `admin_post_*` handlers, the `authenticate` password-login gate (priority 99), the `wc_get_template` login-form override, account phone-change/logout panels, and the `[bamero_auth_login]` shortcode.
- Iranian mobile numbers are normalized to `09XXXXXXXXX` (Persian/Arabic digits accepted). Customer accounts use opaque usernames and random passwords; a legacy account is linked by normalized `billing_phone` only when unambiguous. Multiple/conflicting accounts and staff/admin-capable accounts are refused OTP login; admin/staff keep native authentication.
- OTP challenges are 6 digits from `random_int()`, expire in 120 seconds, are single-use, and are stored only as HMAC-SHA256 (`wp_salt('auth')`) hashes bound to purpose and phone in WordPress options. Verification consumes atomically with an attempt cap of 5; sends have a 60-second resend cooldown and locked fixed-window limits per phone, IP and global scope for both send and verify.
- Authentication forms are POST-only with per-action nonces; redirects are validated to this site. Customer logout calls `wp_logout()`, login calls `wp_set_auth_cookie()` with a fresh native session token plus `wp_set_current_user()`. Phone change requires a login within the last 15 minutes and OTP confirmation on the new number.
- `MelipayamakProvider` sends server-side HTTPS requests to Melipayamak's documented REST `SendOtp` endpoint using server constants `BAMERO_MELIPAYAMAK_USERNAME`, `BAMERO_MELIPAYAMAK_PASSWORD` and `BAMERO_MELIPAYAMAK_SENDER`. It fails closed when configuration is absent, the endpoint is not HTTPS, the request errors/times out (10 s), the response is non-2xx/malformed, or `RetStatus` is not explicitly `1`.
- Audit records are written through WooCommerce's logger with masked phone numbers and secret/OTP/phone key redaction; OTPs and provider credentials are never logged. Deterministic unit tests cover OTP hashing/expiry/replay/attempts/cooldowns, rate limits, provider failures, enumeration resistance, account ambiguity, privilege isolation, session/logout calls, nonces and hook wiring with stubs only; no live SMS was sent.

**Still UNKNOWN / not verified:** live Melipayamak delivery, actual response/result semantics beyond the documented fields, sender line and credentials, provider-specific limits, real OTP/auth flow, real Zibal payment/callback/inquiry, and an executed staging or production acceptance pass for those flows. T-051 verified the production storefront runtime, read-only pages, cart add/remove without orders, and basic deployment hardening; browser rendering/assistive-tech and full acceptance remain open. Production release approval is not granted by this document.

### Mandatory implementation controls
- Verify phone ownership before account creation/linking and before changing a phone number.
- Generate OTPs with a cryptographically secure random generator; use a short validity window, single-use semantics, secure-hash storage, and atomic consume/compare to prevent replay and parallel-use races.
- Apply layered throttling to send and verify operations by phone, IP, account, and global service; include resend cooldowns, attempt ceilings, abuse monitoring, and safe provider outage handling.
- Avoid account/phone enumeration through response content and timing.
- Keep provider credentials in server-side deployment secrets; never expose them to browsers, source control, logs, or client-side code.
- Use HTTPS to call the provider; validate responses and treat ambiguous delivery/verification outcomes as failures requiring a safe retry path, not as successful authentication.
- Never log OTP values; mask phone numbers in operational logs and restrict access to authentication audit events.
- Use secure session cookies (Secure, HttpOnly, SameSite), rotate session identifiers after login, invalidate sessions on logout, protect state-changing requests against CSRF, and require re-authentication before sensitive account changes.
- Warn users that SMS is vulnerable to SIM swap, number recycling, handset compromise, and telecom interception. Define a support-assisted account recovery process with identity checks and audit trail; do not add an unapproved alternate authentication factor.
- Test OTP expiry, replay, brute force, resend abuse, parallel requests, provider timeout/failure, enumeration, session fixation, CSRF, phone change, and recovery.

### Standards deviation
SMS-only is an explicit owner-approved product choice. It does **not** satisfy OWASP ASVS 5.0.0 V6.6.1 Level 2's expectation that SMS OTP be accompanied by a stronger authentication method. Therefore:
- Do not claim authentication conformance to ASVS V6.6.1 or ASVS Level 2.
- Do not describe the SMS-only design as phishing-resistant or equivalent to a stronger factor.
- Continue to apply all other applicable ASVS, OWASP, WordPress, and privacy/security requirements; document this exception in the security assessment and risk register.

Decision record: [docs/ADR-005-AUTHENTICATION.md](docs/ADR-005-AUTHENTICATION.md).

Reference: official OWASP ASVS v5.0.0, requirement V6.6.1:
https://github.com/OWASP/ASVS/blob/v5.0.0_release/5.0/en/0x15-V6-Authentication.md

## Scope of this document

This file describes the **Bamero Zibal payment plugin, the Bamero Auth plugin and the theme**, i.e. the code in this repository. WordPress core and WooCommerce core hardening is out of scope here and is assumed to come from upstream.

Claims below are marked with what was actually **verified against the code**
in the 2026-12-02 repository audit, because an earlier version of this file
listed controls as "Enforced" that this plugin does not implement. The
**"Known security gaps" list was re-verified against the code on 2026-12-05**
and two entries were found to be stale in the *other* direction — gaps that
had since been fixed were still being listed as open (see the note in that
section). Every claim in this file is now checked rather than remembered.

## Verified properties of this codebase

- **No SQL against order storage.** All order reads and writes go through
  WooCommerce CRUD (`$order->get_meta()`, `$order->update_meta_data()`,
  `$order->save()`, `$order->update_status()`, `$order->payment_complete()`),
  so HPOS remains authoritative and AGENTS.md §2/§3 are satisfied by
  construction rather than by discipline. The only direct SQL in the plugins
  is parameterized compare-and-delete against WordPress' own options table
  (`$wpdb->options`) in `WooOrderGatewayAdapter` and `Bamero\Auth\OptionLock`,
  used to release/reclaim payment, OTP and rate-limit locks atomically; it
  never touches posts or WooCommerce order tables.
- **HPOS compatibility declared.** `FeaturesUtil::declare_compatibility(
  'custom_order_tables', __FILE__, true )` is present in
  `wp-content/plugins/bamero-zibal/bamero-zibal.php`.
- **HTML output — escaped per context, and it does exist, in the theme.** The
  *plugin* emits no `echo`, `print` or template markup of its own, so it has no
  output context to escape: its user-visible messages go through
  `wc_add_notice()` with literal translated strings, and admin settings fields
  are rendered by WooCommerce's `WC_Settings_API`. The *theme* — inside this
  document's stated scope, see "Scope of this document" above — **does** print
  HTML, in the three `wp-content/themes/bamero/patterns/*.php` files
  (`wp-content/themes/bamero/patterns/404.php`,
  `wp-content/themes/bamero/patterns/no-results.php`,
  `wp-content/themes/bamero/patterns/no-search-results.php`) and in
  `wp-content/themes/bamero/functions.php`, whose single `echo` delegates to
  `StorefrontIntegration::build_coverage_calculator_html()`. Every one of them
  escapes per context (`esc_html__` for pattern text; `esc_attr__` for the two
  block-attribute strings in `404.php`, where an apostrophe would break the
  JSON the block parser reads; `esc_html`/`esc_attr` inside the coverage
  calculator helper). The candidate `bamero-auth` plugin also prints escaped
  HTML in `wp-content/plugins/bamero-auth/includes/AuthHooks.php` (masked
  phone, notice and RTL form sections using `esc_html()`, `esc_attr()`,
  `esc_url()` and `wp_nonce_field()`); its template
  `wp-content/plugins/bamero-auth/templates/form-login.php` only fires hooks.
  The pattern property is asserted, not remembered, by
  `tests/Unit/ThemeBootstrapTest::test_block_patterns_translate_through_the_right_escaping_function`
  (evidence `docs/TEST-EVIDENCE.md` **T-020**), the coverage calculator
  output by `tests/Unit/StorefrontIntegrationTest`, and the auth markup by
  `tests/Unit/AuthHooksTest.php`. **Any future code that
  prints HTML must escape per context** (`esc_html()` / `esc_attr()` / `esc_url()`).
- **No REST endpoints.** The plugin registers none, so the standing rule
  "REST `permission_callback` must never be `__return_true`" currently has
  **nothing to apply to**. It binds the moment an endpoint is added.
- **Product editor metadata writes are capability-checked.** The Bamero
  Commerce fields save package quantity/unit and verified coverage/source
  metadata only after `current_user_can( 'edit_post', $post_id )` succeeds.
  WooCommerce verifies `woocommerce_meta_nonce` before firing
  `woocommerce_process_product_meta`; the callback then unslashes, validates,
  allowlists and sanitizes its values. No order, price, stock, tax or payment
  data is written by these fields.

## Zibal payment security

- **No access token exists in this code.** The plugin authenticates to Zibal
  with the **`merchant`** code only — it is the sole credential sent, in the
  request body of `/v1/request`, `/v1/verify` and `/v1/inquiry`. Any earlier
  statement that an "Access Token [is] stored server-side" described something
  **this code does not use**; that claim was removed as part of audit item
  **L-05**.
- **`merchant` is configurable and defaults to the sandbox value `zibal`**
  (`ZibalGateway`, `get_option( 'merchant', 'zibal' )`). **M-02 sandbox-default
  half closed 2026-12-07 (owner-approved):** when `wp_get_environment_type()`
  is `production` — WordPress's default when `WP_ENVIRONMENT_TYPE` is unset —
  and the merchant is still `zibal`, `ZibalGateway::is_available()` returns
  false and `process_payment()` refuses with an `error` audit record before
  any Zibal call. Staging/development/local keep the sandbox. Fails closed;
  enforced by `tests/Unit/ZibalGatewayTest.php`.
- **Callback parameters are never trusted alone.** `handle_callback()`
  re-verifies with Zibal's `/v1/verify` server-to-server before marking an
  order paid.
- **Settled amount reconciled on verify (closed 2026-12-07, owner-approved).**
  A successful verify marks the order paid **only** when the amount Zibal
  settled equals the order total converted to Rial exactly as
  `start_payment()` converted it — the same rule Zibal's official WooCommerce
  plugin applies (`docs/ZIBAL-RESEARCH.md`). A different amount marks the
  order failed and writes an `error` audit record naming both amounts. A
  verify success that carries no amount (e.g. `201`) falls back to
  `/v1/inquiry`, decided by `status` only (AGENTS.md §3); when the amount
  still cannot be proven the order is **left untouched** for manual
  reconciliation, so a concurrent callback that already marked it paid is
  never overwritten. Enforced by `tests/Unit/PaymentProcessorTest.php`.
  **Still UNKNOWN:** a real *successful* verify response has never been
  captured by this repository (no real payment authorised); the parser
  accepts `amount` as an integer or a digit string for that reason.

- **Server-side pricing.** The charged amount is read from the order —
  `$order->get_total()` in `WooOrderGatewayAdapter::get_order_summary()` —
  and reaches `PaymentProcessor::start_payment()` as `$order['amount']`;
  never from a request. The Zibal payment flow does not use `$_POST` or
  `$_REQUEST` for transaction amounts. Separately, the product editor reads
  `$_POST` only for WooCommerce product metadata (package quantity/unit and
  coverage/source), and the candidate auth plugin reads `$_POST` only in
  nonce-verified OTP, phone-change and logout form handlers; none of these
  fields write order totals. The cart, tax and
  shipping maths is WooCommerce core's and runs on the server.
- **`verify` outcome is determined ONLY by `result`** (100 or 201 = success).
- **`inquiry` outcome is determined ONLY by `status`** .
  A `result: 100` returned by an inquiry call means *the inquiry succeeded*,
  **not** that the customer paid. This distinction is enforced by tests,
  is a standing rule under AGENTS.md §3, and is backed by the official-source
  research record in `docs/ZIBAL-RESEARCH.md`.
- **`trackId` is the callback authenticator.** `handle_callback()` compares
  the incoming `trackId` against the value stored on the order **before**
  considering the order's paid state, so a caller who knows only an order id
  cannot be redirected to an order-received URL carrying `key=<order_key>`
  (audit item **H-01**, closed in PR #12).
- **Re-charge guard.** `start_payment()` refuses an order whose paid flag is
  set, before any Zibal request is made (audit item **M-04**, closed in
  PR #13), and records a warning.
- **Payment decisions are audited** through `AuditLogger` / `WcAuditLogger`
  (source `bamero-zibal`) — audit item **H-02**, closed in PR #12.
- **Callback rate limiting.** `handle_wc_callback()` consults a `RateLimiter`
  port before doing any work — `CALLBACK_IP_MAX = 60` per client address and
  `CALLBACK_ORDER_MAX = 20` per order inside a shared 60-second window,
  implemented by `TransientRateLimiter`. The IP check runs before any order
  lookup and the order check before `wc_get_order()`, so a request that has
  spent its budget never reaches the database or Zibal. Rejections are
  `warning` audit records and still redirect to checkout. Audit item
  **M-01, closed in PR #18**. Honest limitations: the bound is approximate
  under concurrency (transients are read-modify-write with no locking), the
  window is fixed rather than sliding, budgets are per site, and they are
  constants rather than `apply_filters()`-tunable. **`UNKNOWN`:** whether a
  reverse proxy or CDN sits in front of this store — if it does, every
  proxied request shares one `REMOTE_ADDR` and the per-IP budget becomes a
  per-store budget (the per-order budget still works).
- **`merchant` is sanitised** with `sanitize_text_field()` before it reaches
  the wire — audit item **M-02, sanitization half, closed in PR #19**. It is
  deliberately **not** pattern-validated, because rejecting an unrecognised
  value by falling back to `'zibal'` would route production payments to the
  sandbox. The *sandbox-default* half of M-02 is closed too (see above).

## Known security gaps (tracked, not fixed)

These are open items in `docs/RELEASE-GATES.md`. They are listed here so this
file does not read as more complete than it is:

- **M-06** — `inquiry()` / `inquiry_is_paid()` are implemented and tested but
  never wired: there is no reconciliation job for orders paid out of band.
- **M-07** — 30 s synchronous cURL timeout at checkout vs the P95 < 3 s
  performance target.
- **H-03** — `main` has seven required status checks (verified via API,
  2026-12-27), squash-only merges and delete-branch-on-merge; required
  approving reviews is now 1 (applied 2026-12-27). Because the sole
  collaborator is `mojimoji17` and GitHub forbids self-approval, further PRs
  by the current account need owner/second-reviewer approval. Generic
  secret-scanning patterns and validity checks remain disabled pending an
  eligible plan/owner decision.
- **H-04** — Gate 3 payment code reached `main` inside PR #3, titled
  "Gate 2: RTL Block Theme" (squash `afeac68`, **0 reviews**). A review-bypass
  process gap, listed here because this section claims to mirror the backlog's
  open items and H-04 is one of them.
- **The callback carries `trackId` — answered 2026-12-07, no longer UNKNOWN.**
  Zibal's official WooCommerce plugin sends a `callbackUrl` holding only
  `wc_order` and `key` (lines 646–652) and then reads `$_GET['trackId']` on
  return (line 729), so the parameter can only arrive because **Zibal's
  redirect appends it**. This repository reads the same `$_GET['trackId']` in
  `ZibalGateway::handle_wc_callback()`, so nothing about the callback's shape
  is assumed any more. Verbatim quotes, the download URL and the source's
  sha256: `docs/ZIBAL-RESEARCH.md`.

> **Two entries were removed from this list on 2026-12-05 because they had
> stopped being true, not because they were forgotten:** **M-01** (no rate
> limiting on the callback) closed in PR #18, and the **sanitization half of
> M-02** closed in PR #19. Both were re-checked against the code —
> `RateLimiter` is injected with `CALLBACK_IP_MAX`/`CALLBACK_ORDER_MAX`
> declared on `ZibalGateway`, and line 128 passes `merchant` through
> `sanitize_text_field()`. **A security file that lists a fixed gap as open
> misstates the posture in the safe direction, but it is still wrong** — and
> it is the same defect class as L-05 (this file once listed controls as
> "Enforced" that did not exist). Both directions get corrected here.

## Deployment controls

These live in `wp-config.php` / the server config, **not** in this repository,
so they cannot be verified from a git checkout. They are the deployment gate
checklist in `README.md`:

- `DISALLOW_FILE_EDIT = true`
- PHP execution blocked in `/wp-content/uploads/`
- Database backup verified restorable
- `BAMERO_MELIPAYAMAK_USERNAME`, `BAMERO_MELIPAYAMAK_PASSWORD` and
  `BAMERO_MELIPAYAMAK_SENDER` supplied as server-side secrets/constants (the
  auth provider fails closed when any is absent)

**Status: PARTIAL — `DISALLOW_FILE_EDIT=true`, uploads PHP execution blocked, valid TLS/HSTS/HTTP2 and live 200s were verified on production (T-051). Database restore drill and Melipayamak credentials/sender remain unverified; no staging environment exists for the OTP/payment flows. The auth provider fails closed while those secrets are absent.**

## Secrets

Never commit: passwords, API keys, tokens, private credentials.

The Zibal `merchant` code is a credential. It must be IP-restricted in the
Zibal panel; the panel-side restriction cannot be verified from this
repository (**UNKNOWN**).
