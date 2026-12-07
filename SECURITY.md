# Security Policy

## Authentication: PENDING DECISION

The SMS-only authentication design is NOT APPROVED.
It conflicts with OWASP ASVS 5.0 V6.6.1 Level 2:
SMS OTP may be offered only when a stronger method (e.g., TOTP) is also offered
and users are informed of the risks [citation:2][citation:14].

If project owner insists on SMS-only, this decision MUST be recorded in writing
and the claim "follows current standards" MUST NOT be made.

> **Note on `[citation:N]` markers:** these are carried over from `AGENTS.md`
> §3 and §4 — the two sections of that file that carry the same markers, so a
> reader of one file can find the sentence in the other. They do **not**
> resolve to anything inside this repository — there is no bibliography or
> reference list here. Their source document is **UNKNOWN**; treat them as
> pointers to research held outside the repo, not as verifiable in-repo
> references.

## Scope of this document

This file describes the **Bamero Zibal payment plugin and theme**, i.e. the
code in this repository. WordPress core and WooCommerce core hardening is out
of scope here and is assumed to come from upstream.

Claims below are marked with what was actually **verified against the code**
in the 2026-12-02 repository audit, because an earlier version of this file
listed controls as "Enforced" that this plugin does not implement. The
**"Known security gaps" list was re-verified against the code on 2026-12-05**
and two entries were found to be stale in the *other* direction — gaps that
had since been fixed were still being listed as open (see the note in that
section). Every claim in this file is now checked rather than remembered.

## Verified properties of this codebase

- **No direct SQL.** The plugin contains **zero** `$wpdb` references. All
  order reads and writes go through WooCommerce CRUD (`$order->get_meta()`,
  `$order->update_meta_data()`, `$order->save()`, `$order->update_status()`,
  `$order->payment_complete()`), so HPOS remains authoritative and AGENTS.md
  §1/§4 are satisfied by construction rather than by discipline.
- **HPOS compatibility declared.** `FeaturesUtil::declare_compatibility(
  'custom_order_tables', __FILE__, true )` is present in
  `wp-content/plugins/bamero-zibal/bamero-zibal.php`.
- **HTML output — escaped per context, and it does exist, in the theme.** The
  *plugin* emits no `echo`, `print` or template markup of its own, so it has no
  output context to escape: its user-visible messages go through
  `wc_add_notice()` with literal translated strings, and admin settings fields
  are rendered by WooCommerce's `WC_Settings_API`. The *theme* — inside this
  document's stated scope, see "Scope of this document" above — **does** print
  HTML, in the three `wp-content/themes/bamero/patterns/*.php` files, and every
  one of them escapes per context (`esc_html__` for text; `esc_attr__` for the
  two block-attribute strings in `404.php`, where an apostrophe would break the
  JSON the block parser reads). That property is asserted, not remembered, by
  `tests/Unit/ThemeBootstrapTest::test_block_patterns_translate_through_the_right_escaping_function`
  (evidence `docs/TEST-EVIDENCE.md` **T-020**). **Any future code that prints
  HTML must escape per context** (`esc_html()` / `esc_attr()` / `esc_url()`).
- **No REST endpoints.** The plugin registers none, so the standing rule
  "REST `permission_callback` must never be `__return_true`" currently has
  **nothing to apply to**. It binds the moment an endpoint is added.
- **No nonce or capability checks in this plugin.** It performs no
  privileged admin action of its own; gateway settings are saved by
  `WC_Settings_API`, which performs its own capability handling in core.
  Form-level nonces are likewise WooCommerce's responsibility at checkout.
  The rules in AGENTS.md §7 still bind all future state-changing code.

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
  order paid. **What it does *not* check:** that the amount Zibal verified
  equals the order total — see *Amount not reconciled on verify* in the gap
  list below.
- **Server-side pricing.** The charged amount is read from the order —
  `$order->get_total()` in `WooOrderGatewayAdapter::get_order_summary()` —
  and reaches `PaymentProcessor::start_payment()` as `$order['amount']`;
  never from a request. This repository reads **no** `$_POST`/`$_REQUEST` at all
  (the only superglobals touched are `$_GET` on the gateway return and
  `$_SERVER['REMOTE_ADDR']`), so no client-supplied price, discount or tax can
  reach a Zibal amount. The cart, tax and shipping maths is WooCommerce core's
  and runs on the server.
- **`verify` outcome is determined ONLY by `result`** (100 or 201 = success).
- **`inquiry` outcome is determined ONLY by `status`** [citation:3][citation:9].
  A `result: 100` returned by an inquiry call means *the inquiry succeeded*,
  **not** that the customer paid. This distinction is enforced by tests and
  is a standing rule under AGENTS.md §4.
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
- **Amount not reconciled on verify** — `PaymentProcessor::handle_callback()`
  marks an order paid when `ZibalClient::verify_succeeded()` says the
  *transaction* verified (`result` 100/201); the amount Zibal actually settled
  is never compared with the order total. **Recorded, deliberately not
  fixed:** implementing it is an `AGENTS.md` §5 payment-integration change and
  needs owner approval first (`docs/RELEASE-GATES.md`, *Requires owner
  decision*). **Not a client-trust hole, stated honestly:** the amount handed
  to Zibal was fixed server-side — `$order->get_total()` is read in
  `WooOrderGatewayAdapter::get_order_summary()` and reaches
  `PaymentProcessor::start_payment()` as `$order['amount']`, never from a
  request. `trackId` binds the callback to that order, and `verify` is
  server-to-server — so this is defence in depth against a
  transaction settled for some *other* amount, not an open door.
  **Answered from Zibal's own integration, not guessed (2026-12-07).**
  Zibal's official WooCommerce plugin completes a payment only on
  `isset($result->result, $result->amount) && '100' === (string) $result->result && $this->amounts_equal($result->amount, $Amount)`
  and reports a mismatch with
  `isset($result->amount) ? (string) $result->amount : 'نامشخص'` — so a
  successful verify that carried no `amount` would complete nothing in Zibal's
  own code either. Verbatim quotes, the download URL and its sha256 are
  vendored in `docs/ZIBAL-RESEARCH.md`.
  **Still UNKNOWN, deliberately:** this repository has never captured a
  *successful* verify response itself. The only real responses captured here
  are an inquiry (which does carry `amount`: `docs/TEST-EVIDENCE.md` T-003)
  and a *failed* verify (`{"message":"transaction failed","result":202}`,
  T-002) — a successful verify needs a paid transaction, and no real payment
  has been authorised.
- **M-07** — 30 s synchronous cURL timeout at checkout vs the P95 < 3 s
  performance target.
- **H-03** — `main` has no required status checks and no required approving
  reviews; CODEOWNERS is decorative (GitHub repo settings, owner-only).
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

**Status: UNKNOWN until a staging environment exists.**

## Secrets

Never commit: passwords, API keys, tokens, private credentials.

The Zibal `merchant` code is a credential. It must be IP-restricted in the
Zibal panel; the panel-side restriction cannot be verified from this
repository (**UNKNOWN**).
