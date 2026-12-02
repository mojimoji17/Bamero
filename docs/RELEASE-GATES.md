# BAMERO — Release Engineering & Gate 0 Project Definition

Status: **Gate 0 ✅ · Gate 1 ✅ · Gate 2 / Gate 3 deliverable code merged to `main` (exit criteria NOT yet met) · Gate 4 DEFERRED (ADR-005) · Gates 5–6 not started · Release NOT approved**  
Last audited: `df64413` (2026-12-01) — see "Known gaps" below.  
Authority: `AGENTS.md` (v2.1.0), `SECURITY.md`

---

## 1. Gate 0 — Architecture Decision Records (ADRs)

| ID | Decision | Status | Basis / Contract | Isolated Impact |
|---|---|---|---|---|
| **ADR-001** | Order storage uses WooCommerce HPOS native tables exclusively; all order mutations via WooCommerce CRUD (`$order->update_status()`, `$order->payment_complete()`), no direct SQL against order/posts tables, plugin declares `FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true)` | **ACCEPTED (Locked)** | `AGENTS.md` §1, §2, §4, §7 | Applies to Gate 2, Gate 3 |
| **ADR-002** | Custom Zibal REST v1 integration (no third-party gateway plugin); `verify` decided strictly by `result` (`100` or `201`), `inquiry` decided strictly by `status` (`1`), `result: 100` from `inquiry` never treated as payment success; initial verification uses `merchant="zibal"` | **ACCEPTED (Locked)** | `AGENTS.md` §1, §2, §4; `docs/TEST-EVIDENCE.md` | Applies to Gate 3 |
| **ADR-003** | Theme architecture uses a WordPress Block Theme + Child Theme (RTL) | **ACCEPTED (Locked)** | `AGENTS.md` §2 | Applies to Gate 2 |
| **ADR-004** | Runtime & static baseline: PHP `8.2+`, PHPStan level 6 with WP/WC stubs, PHPUnit `11.x` | **ACCEPTED (Locked)** | `AGENTS.md` §2; `composer.json`, `phpstan.neon`, `phpunit.xml.dist` | Applies to Gate 1–5 |
| **ADR-005** | Customer authentication (`bamero-auth`): proposed SMS OTP primary + mandatory TOTP (RFC 6238) fallback + login risk notice | **DEFERRED (Pending Owner Decision)** | `AGENTS.md` §3; `SECURITY.md` | **Isolated to Gate 4**; does NOT block Gate 1 or non-auth Gate 2/3 prep |

---

## 2. Dependency & Blocker Isolation Matrix

| Unresolved / Unknown Item | Directly Blocks | Does NOT Block |
|---|---|---|
| Owner decision on ADR-005 (Auth flow + SMS vendor) | Gate 4 (`bamero-auth`), Gate 5 Auth/UAT, Gate 7 | Gate 0 ADRs (ADR-001..004), Gate 1 CI, Gate 2 theme/catalog prep, Gate 3 Zibal gateway |
| Local Termux `php` / `composer` absent (requires user permission per Termux rule) | Local execution of `php -l`, PHPStan, PHPUnit in Termux | GitHub Actions CI execution (`.github/workflows/ci.yml` on `origin/ci/workflows`), doc/config review |
| `UNKNOWN`: Staging WP/WC environment & DB credentials | Gate 2/3 runtime integration & `tests/Integration`, Gate 5 load/UAT, Gate 6 | Gate 1 CI baseline (`lint`, `phpstan`, `phpunit` unit, `zibal-sandbox-smoke`) |
| `UNKNOWN`: Commerce rules (tax, shipping zones, inventory policy, currency conversion) | Gate 2 WooCommerce store configuration | Gate 1 CI baseline, Gate 3 pure gateway contract tests |

---

## 3. 8-Gate Delivery Plan & Exit Criteria

Every Gate transition requires verifiable evidence (`AGENTS.md` §6: Input / Action / Expected / Actual / Evidence) and a tested rollback path (`AGENTS.md` §5).

| Gate | Goal | Required Deliverables | Acceptance / Exit Criteria | Rollback | Owner |
|---|---|---|---|---|---|
| **Gate 0 — Project Definition** | Lock architecture, isolate unknowns, resolve doc conflicts | `AGENTS.md`, `SECURITY.md`, aligned `README.md`, `docs/RELEASE-GATES.md` (ADRs) | Locked ADRs recorded; `README.md` aligned with `AGENTS.md` §3; unknowns isolated | `git revert` | Owner (`@mojimoji17`) / Principal Eng |
| **Gate 1 — Foundation** | Reproducible build, lint, static analysis, unit CI | `.github/workflows/ci.yml` on `main`, `composer.json`, `phpstan.neon`, `phpunit.xml.dist`, `.github/CODEOWNERS` | `php -l`, `phpstan` (level 6), `phpunit --testsuite unit`, and `zibal-sandbox-smoke` green on `main` | `git revert` | Release Eng |
| **Gate 2 — Core Commerce** | WooCommerce + HPOS + Block/Child theme baseline | `wp-content/themes/` (Block + Child RTL), WC product/stock/tax/shipping config, HPOS active | `wp wc cot sync --status` reports no pending orders; checkout P95 & error targets measurable on staging | Restore pre-change DB snapshot + `git revert` | WP/WC Eng |
| **Gate 3 — Payment** | Custom Zibal WooCommerce gateway + REST callback | `bamero-zibal.php` (HPOS compat), `WC_Payment_Gateway`, idempotent callback, CRUD order updates, audit log | Real `merchant="zibal"` staging flow (pay, fail, cancel, duplicate concurrent callback, inquiry) passes with evidence | Disable gateway in WC + `git revert` + reconcile pending orders via `inquiry()` `status` | Payment Eng + Owner approval (`AGENTS.md` §5) |
| **Gate 4 — Identity** | Approved auth plugin (`bamero-auth`) | `wp-content/plugins/bamero-auth/` implementing approved ADR-005, rate limiting, atomic OTP, non-`__return_true` REST permissions | Parallel OTP race test (1 succeeds), rate-limit test, session/nonce/capability review pass | Disable `bamero-auth` + `git revert` | Security/Backend Eng + Owner approval (`AGENTS.md` §5) |
| **Gate 5 — Quality** | End-to-end verification & performance/security gates | `tests/Integration/` **plus re-adding the `integration` testsuite to `phpunit.xml.dist`** (deliberately removed — the directory did not exist), UAT sign-off, load test (`Checkout P95 < 3s`, `Add-to-cart error < 0.5%`), security audit | Zero critical/high security findings; P95/error targets met on staging; UAT signed off | Hold release; fix & re-verify before Gate 6 | QA / Security / Principal Eng |
| **Gate 6 — Production Readiness** | Operational safety before traffic | Verified backup & **tested restore**, monitoring & alerting, Zibal IP-restricted token, `DISALLOW_FILE_EDIT=true`, uploads PHP block, Runbook | Executed restore drill succeeds; alerts fire in test; all `README.md` Deployment Gate items verified | Keep production in maintenance; do not cut over | DevOps / Release Eng |
| **Gate 7 — Go-Live** | Controlled cutover & hypercare | Change freeze, tagged release, production smoke test, hypercare monitoring | Post-deploy smoke test passes; HPOS sync clean; P95 & error metrics stable through hypercare | Maintenance mode -> restore pre-deploy DB -> `git` revert tag -> `wp wc cot sync --status` -> smoke test | Release Manager + Owner (`AGENTS.md` §9) |

---

## 4. Known gaps (repository audit, 2026-12-01, tip `df64413`)

Audit scope per AGENTS.md §1/§6: source, tests, CI, docs, TODO/FIXME, PHPCS annotations, open issues/PRs/branches, stubs, mocks, runtime/integration/deployment gaps.
**Backlog is not empty — Project Completion is NOT declared.**

### Closed in this audit
| ID | Item | Fix |
|---|---|---|
| B-01 | `Bamero\Commerce\RialConverter` was never loaded in WordPress → checkout always failed silently | PR #4 (`df64413`) |
| B-02 | `composer.lock` never committed → non-reproducible CI builds | PR #4 |
| B-03 | No test covered the WordPress runtime load path | PR #4 |
| L-01 | `phpunit.xml.dist` declared a non-existent `tests/Integration` suite | PR #4 |
| L-03 | Dangling `Bamero\Auth\` PSR-4 mapping | PR #4 |
| L-07 | Duplicated, permissive test doubles | PR #4 |
| C-07 | No composer scripts | PR #4 |
| L-02 | `TEST-EVIDENCE.md` reported `23 tests, 52 assertions` (real: 52/127) | PR #5 |
| L-04 | 4 files space-indented, rest tab-indented | PR #5 |
| L-06 | `RELEASE-GATES.md` status stale ("Gate 0 Partially") | PR #5 |
| C-05 | Actions referenced by mutable tag | PR #5 |
| C-06 | No `composer validate` / no dependency cache in CI | PR #5 |
| C-03 | No `.github/dependabot.yml` (version updates only) | PR #5 |
| L-08 | `load_theme_textdomain()` pointed at a non-existent `/languages`, no `.pot` | PR #10 |
| L-10 | Only `templates/index.html` existed — no singular/archive/search/404, no WooCommerce templates | PR #10 (core), PR #11 (Woo) |
| H-01 | Unauthenticated order-key disclosure: `PaymentProcessor::handle_callback()` answered `true` for an already-paid order **before** the `trackId` check, so `handle_wc_callback()` 302-redirected to a URL carrying `key=<order_key>` | PR #12 |
| H-02 | No payment audit log — payment decisions left no trace | PR #12 |
| G-01 | **False green:** an `ABSPATH` `exit` in an autoloadable class killed PHPUnit after the banner with exit code **0**, reporting success having run **zero** tests | PR #12 |
| M-04 | No already-paid guard in `start_payment()` — a replayed checkout submission opened a **second** Zibal transaction against a settled order | PR #13 |
| C-08 | No `CONTRIBUTING.md`, no `CHANGELOG.md`, no PR template, no issue templates. **Also fixed:** the issue templates as first merged in PR #15 were broken YAML (`Write "UNKNOWN: <what>"` puts a `: ` in an unquoted scalar, which YAML reads as a mapping) — GitHub would have rejected both forms; the parsing guard that caught it was added in PR #16 | PR #15 (added), PR #16 (YAML fix + guard) |
| L-05 | `SECURITY.md` claimed an "Access Token stored server-side only" that **the code does not use**, and listed four WordPress controls as "Enforced" that this plugin does not implement (zero REST endpoints, zero nonce checks, zero `current_user_can()`, zero HTML output) | PR #15 |
| C-02 | `phpcs:ignore` annotations existed with **no PHP_CodeSniffer installed**, so nothing could tell whether the suppressions were still correct | PR #16 |
| M-01 | Unauthenticated `wc-api` callback with no bound on request rate. Every hit cost a DB read; once `trackId` matched on an unpaid order it also cost an outbound call to Zibal `/v1/verify`, so any caller could amplify traffic against the store's own payment provider and flood the audit log with one record per request | PR #18 |

> **Note on SHAs:** batches are **squash**-merged, so the individual branch commits are *not* reachable from `main` (`git merge-base --is-ancestor 41594c2 main` → false). Evidence is therefore cited by **PR number and squash commit**, which is what `main`'s history actually contains.

### Still open (executable without a human)
- **Security** — M-02's **sandbox-default half** (production guard for a `merchant` that still falls back to `zibal`); M-06 `inquiry()`/`inquiry_is_paid()` implemented and tested but never wired (no reconciliation); M-07 30s cURL timeout inside synchronous checkout vs the P95 < 3s target. *The **sanitization** half of M-02 is closed — see the `~~M-02~~` entry below; it no longer belongs to this line.*
  > ~~M-01~~ ✅ **closed in PR #18**: `handle_wc_callback()` now consults a `RateLimiter` port before doing any work, with two budgets inside a shared 60-second fixed window — `CALLBACK_IP_MAX = 60` per client address and `CALLBACK_ORDER_MAX = 20` per order, both declared as constants on `ZibalGateway` next to the rationale for each number. The IP check runs first (no order lookup, no outbound call); the order check runs after parameter validation but **before** `wc_get_order()`, so a request that has already spent its budget never reaches the database. Implementation is `TransientRateLimiter`, backed by WordPress transients — an in-process counter would reset on every hit, because each `wc-api` request is a fresh PHP process. Both limits are deliberately generous rather than tight, because Iranian mobile carriers put many subscribers behind one CGNAT address and a customer who cannot complete a payment is worse than a bounded amount of extra work. Rejections are `warning`-level audit records carrying `scope` and `key`, and still redirect to checkout instead of rendering a 429 body, preserving the method's "always redirect, never echo" contract.
  > **What is proven:** six mutations, each applied → suite fails → restored → green. Removing the IP check, removing the order check, removing the audit record, making the limiter admit everything, making a window never reset, and making every client share one bucket — each produces a named failure, including `The 21st request must not reach Zibal. This count is the whole point of the order budget.` Evidence: `docs/TEST-EVIDENCE.md` **T-014**.
  > **Honest limitations, not hidden:** transients are a read-modify-write with no locking, so the bound is approximate under concurrency; the window is fixed, not sliding, so two requests straddling a boundary can both be permitted; budgets are per site (multisite subsites do not share).
  > **UNKNOWN:** whether this store sits behind a reverse proxy or CDN. If it does, every proxied request shares one `REMOTE_ADDR`, which would make the per-IP budget a per-store budget — the per-order budget is what keeps working in that case. `REMOTE_ADDR` is used deliberately instead of `X-Forwarded-For`, because the latter is client-settable and would let an attacker pick a fresh bucket per request. **Not done:** limits are constants, not `apply_filters()`-tunable, so retuning requires a code change; distributed (multi-IP) floods are out of scope and need a WAF/CDN that this deployment's existence is **UNKNOWN**.
  > ~~M-02 (sanitization half)~~ ✅ **closed in PR #19**: `ZibalGateway`'s constructor read the `merchant` option with `trim()` alone; it now passes through `sanitize_text_field()`, as `AGENTS.md` §7 requires of every input. **Honest threat model — this was never an exploitable injection:** `merchant_id` is never echoed into HTML (verified: it appears only in `ZibalClient` payloads), and `CurlTransport` serialises the body with `json_encode( …, JSON_THROW_ON_ERROR )`, so the value reached the wire already JSON-escaped. The fix is compliance plus defence in depth for a value that would be dangerous if it were ever logged raw or rendered later — **not** a patch for a live hole, and it is written that way rather than inflated.
  > **Deliberately not validated against a merchant-ID pattern.** Rejecting an unrecognised value by falling back to `'zibal'` would quietly route **production** payments to the **sandbox** merchant — a worse failure than a value Zibal itself rejects with `result 102`. Sanitize, never redirect.
  > **What is proven:** three mutations, each applied → suite fails → restored → green. Reverting `sanitize_text_field()` to `trim()` breaks `test_merchant_option_is_sanitized_before_it_reaches_the_wire`; making sanitisation destructive (`strtolower`) breaks `test_a_clean_merchant_option_reaches_the_wire_byte_for_byte`; dropping the empty-value fallback breaks `test_an_empty_merchant_option_falls_back_to_the_sandbox_default`. One named failure each. Assertions are on the **wire value** (`FakeTransport`'s recorded body), because `merchant_id` is private and what the gateway sends is the only thing a test can honestly observe. Evidence: `docs/TEST-EVIDENCE.md` **T-015**.
  > **Still open (the other half):** the sandbox `zibal` default needs an owner decision — see *Requires owner decision*. **Not done:** `title` and `description` are read with a cast only and are deliberately left alone — they are rendered by WooCommerce core templates (no theme override exists), which escape on output, and sanitising a `textarea` description with `sanitize_text_field()` would collapse its newlines and change what the storefront shows. **UNKNOWN:** the format of a real Zibal merchant ID, so no assertion here claims to know what a valid one looks like.
  > ~~M-04~~ ✅ closed in PR #13: `start_payment()` now refuses an order whose `paid` flag is set, before any Zibal request is made, and records a warning. The "default merchant is sandbox `zibal`" half of **M-02** still needs an owner decision — whether this deployment is production or staging is **UNKNOWN**, so hard-failing on the sandbox default would be a guess. The *sanitization* half of M-02 was closed later, in PR #19 — see the `~~M-02~~` entry above.
  > ~~H-01~~ ✅ closed in PR #12. The leak was in `PaymentProcessor::handle_callback()` (not `handle_wc_callback()`, as previously written): the `if ( $order['paid'] ) return true;` shortcut sat **above** the `trackId` match, so any caller who knew an order id got `true` and was redirected to `get_checkout_order_received_url()`.
  > **Impact verified from official WooCommerce source, not memory:** `WC_Order::get_checkout_order_received_url()` does `add_query_arg( 'key', $this->get_order_key(), … )` unconditionally, and `WC_Shortcode_Checkout::order_received()` accepts the order only when `hash_equals( $order->get_order_key(), $order_key )` passes — so the disclosed key **does** unlock the order details page. Order ids are enumerable, so this was unauthenticated, repeatable disclosure of any paid order's key.
  > **Fix:** the `trackId` check now runs first; the paid shortcut survives only as an idempotent replay for the *same* trackId. A legitimate Zibal return carries the correct `trackId`, so the customer flow is unchanged.
  > ~~H-02~~ ✅ closed in PR #12: `AuditLogger` port + `WcAuditLogger` (WooCommerce logs, source `bamero-zibal`) + `NullAuditLogger` default, wired into `start_payment()` and every `handle_callback()` outcome.
- **G-01 false green (closed in PR #12, recorded because it will recur)** — `Bamero\Zibal\` PSR-4-maps to `includes/`, so PHPUnit autoloads *every* file there. Adding `AuditLogger $audit = new NullAuditLogger()` as a constructor default autoloaded `NullAuditLogger.php`, which carried `defined( 'ABSPATH' ) || exit;`. PHPUnit printed its banner, hit `exit`, and the run returned **exit 0 with zero tests executed** — a green CI job proving nothing. Two guards now exist: `PluginBootstrapTest::test_autoloadable_includes_files_never_call_exit()` removes the cause, and the CI PHPUnit step greps for a real `OK (N tests, N assertions)` summary so *any* early exit fails the build.
- **CI / deps** — C-01 coverage now **measured** on every run and **rose sharply in PR #14** (CI run `46790184230`, printed by the PHPUnit job): **`Lines 68.22% (264/387)`**, `Methods 66.67% (22/33)`, `Classes 33.33% (3/9)` — up from `36.51% (115/315)` at run `46774157802`. Per class: `ZibalGateway` **0% → 95.00% (76/80)**, `WooOrderGatewayAdapter` **0% → 73.91% (17/23)**, `PaymentProcessor` 100%, `ZibalClient` 100%. **Still no enforced threshold** — there is still no honest baseline to enforce (AGENTS.md §6). **Still uncovered:** `CurlTransport` and `WcAuditLogger` (both report **0%**, so they are absent from the per-class table), both `functions.php` (not classes, so not in the table at all), plus one method each in `RialConverter` (`50.00% (1/2)`), `ThemeMetadata` (`66.67% (2/3)`) and `ZibalGateway` (`80.00% (4/5)`, `Lines 95.00% (76/80)`).
  > ~~`WooOrderGatewayAdapter` `Methods 20.00% (1/5)` — a named gap under C-01~~ ✅ **closed in PR #17**: the only covered method was `get_order_summary()`, which *reads*, so the suite proved the adapter could read an order and proved nothing about it writing one — while ADR-001 and `AGENTS.md` §1/§4/§7 lock "all order mutations via WooCommerce CRUD, no direct SQL". `tests/Unit/WooOrderGatewayAdapterTest.php` (10 tests) now covers all five methods. **Measured, not asserted** — CI run `46804944478` on PR #17 (all 5 jobs success; the run's `headSha` was this PR's branch head, verified against `git rev-parse HEAD` before merge):
  >
  > | | `main` `bc1f80d` run `46798682806` | PR #17 run `46804944478` |
  > |---|---|---|
  > | `WooOrderGatewayAdapter` | `Methods 20.00% (1/5)`, `Lines 73.91% (17/23)` | **`Methods 100.00% (5/5)`, `Lines 100.00% (23/23)`** |
  > | Summary — Classes | `33.33% (3/9)` | `44.44% (4/9)` |
  > | Summary — Methods | `66.67% (22/33)` | `78.79% (26/33)` |
  > | Summary — Lines | `68.22% (264/387)` | `69.77% (270/387)` |
  > | Suite | `OK (89 tests, 421 assertions)` | `OK (99 tests, 442 assertions)` |
  >
  > Three mutations prove the tests bite: dropping `save()` from `save_track_id()`, swapping `payment_complete()` for a direct `update_status()` (the exact write `AGENTS.md` §1 forbids), and letting `require_order()` return a blank order silently — each → `phpunit exit=1` with a named message; all restored → green with the adapter byte-identical. Evidence: `docs/TEST-EVIDENCE.md` **T-013**. **No threshold is enforced** — see the note above; `CurlTransport` and `WcAuditLogger` are still at 0%. ~~C-04 stale constraints~~ ✅ **closed**: dependabot PRs #8/#9 already moved `composer.json` to `phpstan ^2.3`, `wordpress-stubs ^6.7`, `woocommerce-stubs ^11.3`, and the lock carries `phpstan 2.3.7` / `wordpress-stubs v6.9.4` / `woocommerce-stubs v11.3.1` — all verified installed this batch. **Still open:** ~~C-02 `phpcs:ignore` annotations exist with no PHP_CodeSniffer installed~~ ✅ closed in PR #16: PHPCS 3.13.6 + WPCS 3.4.1 installed, `phpcs.xml.dist` committed, `composer phpcs` added to `composer check`, and a `phpcs` CI job. Both pre-existing annotations are now genuinely enforced (mutation-proven).
  > **Scope note (do not read this as "the WordPress standard is enforced").** `phpcs.xml.dist` runs a **selected subset** of WPCS — the security sniffs AGENTS.md §7 names, plus `Generic.Files.OneObjectStructurePerFile`. It does **not** run the full `WordPress` standard (naming conventions, i18n, whitespace, Yoda conditions, hook naming, …), and there is no `WordPress.PHP.StrictComparisons`/`StrictInArray` either. Five exclusions are deliberate and commented in the ruleset: `ExceptionNotEscaped` (fires only on `throw`; `OutputNotEscaped` for real `echo` stays active), `file_get_contents` (audited: every use reads a local file, `wp_remote_get()` would be wrong), `parse_url` (ZibalClient is deliberately WordPress-independent), `file_system_operations_*` for `bin/` (CLI tool), and `AlternativeFunctions` inside `CurlTransport` (the class *is* the cURL transport; moving to `wp_remote_*` is an AGENTS.md §5 payment change and is what M-07 is about). Widening to the full standard is a **new backlog item, not started**.
- **Docs / DX** — ~~C-08 `CONTRIBUTING.md`, `CHANGELOG.md`, PR/issue templates~~ ✅ closed in PR #15; ~~L-05 `SECURITY.md` describes a Zibal access token the code does not use~~ ✅ closed in PR #15 (see below). **Still open:** nothing in this line — but note `AGENTS.md` and the new docs still carry `[citation:N]` markers that resolve to nothing in this repository (**UNKNOWN** source); `AGENTS.md` is the binding operating ruleset and was deliberately left untouched.
- **Theme (Gate 2 exit)** — ~~L-10 only `templates/index.html` exists~~ ✅ closed: core set (`single`, `page`, `archive`, `search`, `404`) in PR #10 + WooCommerce set (`single-product`, `archive-product`, `product-search-results`, `page-cart`, `page-checkout`, `order-confirmation`) added verbatim from upstream. ~~L-08 missing `languages/` + `.pot`~~ ✅ closed in PR #10 (`languages/bamero.pot`, generated by `bin/make-pot.php`). **Still open:** L-09 `Vazirmatn` declared but not bundled; L-11 `Tested up to: 6.7` — **cannot be raised honestly without a staging runtime (UNKNOWN)**, it is a testing claim; L-12 parent `style.css` has no CSS (expected for a block theme — re-evaluated, not a defect); no compiled `.mo`.

  > **Filename correction (research, 2026-12-02):** `cart.html`, `checkout.html` and `order-received.html` **do not exist in WooCommerce** (all three verified 404 upstream). The real names are `page-cart.html`, `page-checkout.html`, `order-confirmation.html`. Full source evidence in `docs/WOO-TEMPLATES-RESEARCH.md`.
- **Integration / deployment** — C-10 no `tests/Integration` (Gate 5 blocked); C-11 no runbook, monitoring, backup-restore drill (Gate 6).

### Requires owner decision
- **H-03** `main` has **no required status checks** and `required_approving_review_count = 0`; CODEOWNERS is decorative — contradicts `docs/TEST-EVIDENCE.md`'s "merge only after green". GitHub repo settings, not repository files.
- **H-04** Gate 3 payment code reached `main` inside PR #3 titled "Gate 2: RTL Block Theme" (squash `afeac68`, 0 reviews).
- **UNKNOWN:** staging URL/DB, store currency, and whether the deployment loads Composer's autoloader. Blocks M-02's production guard, the theme template set, and Gates 5–6.
