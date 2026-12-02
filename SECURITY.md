# Security Policy

## Authentication: PENDING DECISION

The SMS-only authentication design is NOT APPROVED.
It conflicts with OWASP ASVS 5.0 V6.6.1 Level 2:
SMS OTP may be offered only when a stronger method (e.g., TOTP) is also offered
and users are informed of the risks [citation:2][citation:14].

If project owner insists on SMS-only, this decision MUST be recorded in writing
and the claim "follows current standards" MUST NOT be made.

> **Note on `[citation:N]` markers:** these are carried over from `AGENTS.md`
> §3 so the two files stay consistent. They do **not** resolve to anything
> inside this repository — there is no bibliography or reference list here.
> Their source document is **UNKNOWN**; treat them as pointers to research
> held outside the repo, not as verifiable in-repo references.

## Scope of this document

This file describes the **Bamero Zibal payment plugin and theme**, i.e. the
code in this repository. WordPress core and WooCommerce core hardening is out
of scope here and is assumed to come from upstream.

Claims below are marked with what was actually **verified against the code**
in the 2026-12-02 repository audit, because an earlier version of this file
listed controls as "Enforced" that this plugin does not implement.

## Verified properties of this codebase

- **No direct SQL.** The plugin contains **zero** `$wpdb` references. All
  order reads and writes go through WooCommerce CRUD (`$order->get_meta()`,
  `$order->update_meta_data()`, `$order->save()`, `$order->update_status()`,
  `$order->payment_complete()`), so HPOS remains authoritative and AGENTS.md
  §1/§4 are satisfied by construction rather than by discipline.
- **HPOS compatibility declared.** `FeaturesUtil::declare_compatibility(
  'custom_order_tables', __FILE__, true )` is present in
  `wp-content/plugins/bamero-zibal/bamero-zibal.php`.
- **No HTML output.** The plugin emits no `echo`, `print` or template markup
  of its own, so there is no output context for it to escape. User-visible
  messages go through `wc_add_notice()` with literal translated strings, and
  admin settings fields are rendered by WooCommerce's `WC_Settings_API`.
  **Any future code that does print HTML must escape per context**
  (`esc_html()` / `esc_attr()` / `esc_url()`).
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
  (`ZibalGateway`, `get_option( 'merchant', 'zibal' )`). Whether this
  deployment is production or staging is **UNKNOWN**, so the default is
  deliberately not hard-failed — see backlog **M-02**.
- **Callback parameters are never trusted alone.** `handle_callback()`
  re-verifies with Zibal's `/v1/verify` server-to-server before marking an
  order paid.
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

## Known security gaps (tracked, not fixed)

These are open items in `docs/RELEASE-GATES.md`. They are listed here so this
file does not read as more complete than it is:

- **M-01** — no rate limiting on the payment callback endpoint.
- **M-02** — `merchant` option is not sanitized, and defaults to sandbox
  `zibal`; the production/staging decision is **UNKNOWN** (owner).
- **M-06** — `inquiry()` / `inquiry_is_paid()` are implemented and tested but
  never wired: there is no reconciliation job for orders paid out of band.
- **M-07** — 30 s synchronous cURL timeout at checkout vs the P95 < 3 s
  performance target.
- **H-03** — `main` has no required status checks and no required approving
  reviews; CODEOWNERS is decorative (GitHub repo settings, owner-only).
- Whether the Zibal callback URL actually carries `trackId` is **UNKNOWN**
  pending a live sandbox return; the original code required it for unpaid
  orders, so behaviour is unchanged.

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
