# Changelog

All notable changes to Bamero are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

**Versioning note:** the repository has **no git tags yet**, so there is no
released version to anchor `## [Unreleased]` against. The first numbered
section will be created when the project owner cuts the first release. Until
then every change is listed under `Unreleased`, grouped by PR in reverse
chronological order.

Types of change: `Added`, `Changed`, `Deprecated`, `Removed`, `Fixed`,
`Security`.

## [Unreleased]

### Changed

- **WooCommerce 11.3.2 → 11.4.2 staging verification 2026-12-30 (T-060, documentation only; production unchanged).**
  Recorded the isolated staging upgrade procedure and evidence in
  `docs/RUNBOOK.md` §3.2, `docs/TEST-EVIDENCE.md` T-060, `docs/RELEASE-GATES.md`
  and this changelog. Verified on a temporary staging copy: official 11.4.2
  package, Action Scheduler DB updates completed (`woocommerce_db_version`
  matched only after the queue finished), routes, Checkout Block, Store API
  cart, HPOS order creation, Zibal payment-request initiation and
  callback/verify failure paths. Actual payment confirmation was not tested;
  the checkout email-required behavior is unchanged and documented as a known
  limitation. No production change, deployment, database write or plugin
  upgrade was performed; production remains on WooCommerce 11.3.2 and any
  production upgrade needs separate explicit owner authorization.
- **Production readiness, cleanup & final check 2026-12-30 — `main` `444f6c9` (PRs #135–#136, T-059).**
  Production re-verified on `444f6c9`: live routes (`/`, `/shop/`, product,
  category, `/cart/`, `/checkout/`, `/my-account/`, `/wp-login.php`) 200/302,
  search results, anonymous add-to-cart through the Store API (1 item,
  10,920,000 IRR), HPOS enabled, orders 0/0, SSL valid to 2026-03-25, fail2ban
  and ufw active. Removed proven-unused server packages (`avahi-daemon`/`avahi-utils`,
  `stunnel4`, `libfcgi-bin`), stopped leftover headless Chromium processes
  (closed 127.0.0.1:9222) and disabled the unused `upower` daemon; `nsd` kept
  (authoritative DNS for bamero.ir). No secret, order or product data changed.
- **PR #136 — de-duplicate Rank Math vs theme meta tags.** `bamero_seo_head()`
  stopped printing meta description, Open Graph and Twitter tags (Rank Math
  owns them); the theme keeps Google site verification and the Organization/WebSite
  JSON-LD graph and fills Rank Math gaps via the official
  `rank_math/frontend/description` and `rank_math/opengraph/{facebook,twitter}/image`
  filters. Live check: every meta tag appears exactly once on Home, Shop,
  Product, Category and regular pages; canonical untouched. Deployed `444f6c9`
  (backup `/root/backups/bamero-deploy-444f6c9-20261230-030629`).
- **PR #135 — Shop canonical through the official Rank Math filter.** Root cause:
  Rank Math's frontend never ran (`Registration->invalid` aborted `instantiate()`;
  `rank_math/head` never fired) and WordPress core `rel_canonical` only covers
  singular/front views, leaving the Shop archive without a canonical. The theme
  now fills only the Shop canonical via `rank_math/frontend/canonical` +
  `wc_get_page_permalink('shop')` (paginated Shop stays self-canonical; other
  views keep Rank Math's canonical). Server config: `RANK_MATH_REGISTRATION_SKIP=true`
  in `wp-config.php`; `rank_math_modules` reduced to `woocommerce, schema`
  (removed `sitemap` to keep D3 core sitemap; removed `redirections` whose DB
  tables never existed and whose missing-table errors 502'd product pages).
  Deployed `9e86273` (backup `/root/backups/bamero-deploy-9e86273-20261230-020409`).
- **Production deploy 2026-12-29 — `main` `e343ee4` + sitemap/SEO/GEO completion.** Merged and deployed the five audit fix PRs to the production WordPress runtime (theme `bamero` + `bamero-commerce`; retired the stale `bamero-child` per ADR-003), purged the nginx fastcgi cache, verified live via Chromium CDP (`dir=rtl`, one `h1`, no horizontal overflow, zero console errors), standardised the sitemap on the core WordPress sitemap (referenced by `robots.txt`), confirmed comprehensive product SEO schema, and added `llms.txt` for GEO. Recorded as T-056.
- **Audit 2026-12-29 — comprehensive security/accessibility/RTL/responsive/
  performance audit report (docs only; no deployment).** Added §9 findings
  register (P0–P3, IDs AUD-01–AUD-22), route/state/template coverage matrix,
  D3–D8 owner-decision status and T-054/T-055 evidence to `docs/UIUX-AUDIT.md`
  and `docs/TEST-EVIDENCE.md`; refreshed `docs/RELEASE-GATES.md`. Production
  stays at `main` `146f52e`; PRs #129–#133 remain open for review, not merged
  or deployed.
- **PR #133 — footer contact-chip contrast, shop price-filter inputs and RTL
  mini-cart badge.** Restored WCAG AA text contrast on the dark footer
  (white on `rgba(255,255,255,0.14)` over `#245B8A` = 5.11:1, hover 4.65:1)
  replacing unreadable gold-ink/gold-chip styling; added matching two-column
  `grid-template-areas` so both min/max price-filter inputs stay visible;
  replaced WooCommerce's physical LTR badge offsets with logical properties so
  the RTL badge sits on the icon corner without overlapping the subtotal.
  Added three failing-first `ThemeDesignSystemTest` guards; local CI green and
  UIUX run `52539027877` verified 21 unique screenshots (unchanged dimensions),
  desktop/mobile Lighthouse 99/100/100/100 and 84/100/100/100.
- **PR #131 — hex-escaped JSON-LD script embedding.** `bamero_seo_head()`
  now encodes Organization/WebSite JSON-LD with
  `JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT`; added a hostile
  site-name round-trip regression test and flag-forwarding
  `wp_json_encode()` test stub.
- **PR #130 — mini-cart colours via tokens, theme version 0.8.0, POT
  version sync and Persian admin notice.** Removed raw hex `priceColor`/
  `iconColor` block attributes from `parts/header.html` and painted the
  amount/icon from palette tokens in `style.css`; bumped `style.css` Version
  from stale `0.7.0` to `0.8.0`; fixed `bin/make-pot.php` version parsing and
  regenerated `languages/bamero.pot`; replaced the garbled checkout-lock admin
  notice with clear Persian text; added design-system/POT guards.
- **PR #129 — quoted coverage-calculator `aria-describedby` attribute.**
  Fixed the missing opening quote in `StorefrontIntegration` so the coverage
  input references its actual note id; added a strict association regression
  test.
- **PR #128 — recorded T-052/T-053 production and exact-main UI/UX
  verification through PR #127.** Docs-only follow-up: appended **T-052**
  (production deployment of `146f52e`, backup/hash/`php -l` evidence, live
  Chromium CDP + axe check of the mini-cart `inert` fix, residual
  landmark/heading findings) and **T-053** (exact-main `1f6a14c` `UIUX Verify`
  run `52422958525` + push CI `52422945397`; 21 unique PNGs, restored
  `shots_shop.png`/`shots_search.png` 1670px and `shots_shop-mobile.png`
  2103px, Lighthouse desktop 99/100/100/100 and mobile 83/100/100/100) to
  `docs/TEST-EVIDENCE.md`; corrected `docs/UIUX-AUDIT.md` §5/§7/§8.4 and
  refreshed `docs/RELEASE-GATES.md`/`docs/RUNBOOK.md` pointers. No production
  deployment in this PR; main PRs #124–#127 remain undeployed pending D8.
- **Fix catalogue results heading layout regression from #126.**
  The screen-reader-only `h2` «محصولات» added in #126 remained a flow child
  inside `.bamero-shop-results`, so core's `* + *` block gap gave the following
  toolbar `margin-top: 24px` (measured on live `/shop/` by DOM injection and
  visible as +24px in the #126 mobile/desktop shop and search screenshots).
  `style.css` now neutralises that gap with
  `.bamero-shop-results > .screen-reader-text + .bamero-shop-toolbar {
  margin-block-start: 0; }`, keeping the heading first for screen readers and
  the toolbar layout identical to #125. `ThemeDesignSystemTest` guards the
  rule and `docs/UIUX-AUDIT.md` §8.4 records the correction. No production
  deployment.
- **Single-theme, single-stylesheet architecture (ADR-003 amendment,
  2026-12-28).** Bamero is now one WordPress block theme (`bamero`); the
  unused `bamero-child` theme (`style.css`, `functions.php`, `theme.json`) was
  removed so the project ships exactly one design system and one project CSS
  file. The package workflow builds and validates only the parent theme;
  `ThemeStructureTest` now fails if a child theme or any additional project
  stylesheet reappears. No production deployment or commerce logic change is
  included in this change.
- **Single token source and zero inline styles in markup.** `style.css` now
  keeps every hex colour literal inside its single top-level `:root` token
  block (`--bamero-surface-*`, `--bamero-card-border`, `--bamero-gold-ornament`,
  `--bamero-swatch-1…8`), replaces 68 legacy `#fff` values and two undefined
  token fallbacks with tokens, drops the duplicate `:root` palette block and an
  exact duplicate hover rule, and fixes `.bamero-contact-icon` to use the 5.93:1
  gold-ink token instead of the low-contrast CTA fill. Templates/parts/patterns
  no longer contain inline `style` attributes: shop/PDP column widths, 404 and
  single spacing, and the eight swatch colours moved to classes/tokens.
  `ThemeDesignSystemTest` guards the token-only colour rule, defined
  `--bamero-*` references and inline-style ban. No production deployment.
- **Accessibility: single top-level landmarks and catalogue heading order.**
  `parts/header.html` and `parts/footer.html` no longer render nested
  `<header>`/`<footer>` landmarks inside the template-part wrapper; all 14
  templates declare the wrapper `tagName` explicitly. Shop and product-search
  templates add a screen-reader-only `h2` «محصولات» before the product
  collection so the mobile heading sequence is `h1 → h2 → h3` (fixes axe
  `landmark-banner-is-top-level`, `landmark-contentinfo-is-top-level`,
  `landmark-no-duplicate-banner/contentinfo`, `landmark-unique` and
  `heading-order` on `/shop/`). `ThemeDesignSystemTest` guards both fixes.
  No production deployment.

### Security

- **PR #119 — repository security/licensing hardening and README exposure
  removed.** `README.md` no longer publishes the production IP/URL, server
  stack/commit/date or WordPress admin username; it points to
  `<your-site-url>` in `docs/RUNBOOK.md` §3 instead. Repository settings were
  hardened via the GitHub API: vulnerability alerts now return HTTP 204 (the
  Dependabot alerts endpoint returns 200), Dependabot security updates and
  secret scanning/push protection are enabled, `main` allows squash merges
  only (`allow_merge_commit=false`, `allow_rebase_merge=false`),
  `delete_branch_on_merge=true`, and branch protection requires all seven CI
  contexts including `JavaScript storefront UX tests (node --test)` with
  strict checks, linear history, conversation resolution, admins enforced and
  force-push/deletion blocked. The proprietary IranSharp font and its
  placeholder licence were removed; the only bundled family is licensed
  Vazir with `Vazir-LICENSE.txt`, and automated guards reject non-Vazir faces
  and placeholder licence text. Generic non-provider secret-scanning patterns
  and validity checks could not be enabled (API PATCH returns 200 without
  changing state; settings UI shows no controls; owner/plan action remains).
  Required approving reviews is still 0 at PR time and is set to 1 after the
  hardening PRs merge. Evidence: T-049.
- **M-02, sanitization half — `merchant` option sanitised (PR #19).**
  The constructor read it with `trim()` alone; it now passes
  `sanitize_text_field()`, as `AGENTS.md` §7 requires of every input. It is
  deliberately **not** pattern-validated: rejecting an unrecognised value by
  falling back to `'zibal'` would route **production** payments to the
  **sandbox**. The sandbox-default half still needs an owner decision.
- **M-01 — unauthenticated `wc-api` callback bounded (PR #18).**
  Every hit cost a database read and, once `trackId` matched, an outbound
  `/v1/verify`; `handle_wc_callback()` now consults a `RateLimiter` port before
  doing any work, with `CALLBACK_IP_MAX = 60` per address and
  `CALLBACK_ORDER_MAX = 20` per order inside a shared 60-second window
  (`TransientRateLimiter` — each `wc-api` request is a fresh PHP process, so an
  in-process counter would reset on every hit). The IP check runs before any
  order lookup; the order check runs before `wc_get_order()`. Rejections are
  audit records and still redirect to checkout. Stated honestly: the bound is
  approximate under concurrency (transients are read-modify-write with no
  locking), the window is fixed rather than sliding, and budgets are per site.
- **M-04 — second transaction against a settled order fixed (PR #13).**
  `start_payment()` had no already-paid guard, so a replayed checkout
  submission (double click, stale cart, crafted `POST`) asked Zibal for a fresh
  amount against an order that had already settled. The guard runs after
  `get_order_summary()` and **before any Zibal request**, and records a warning
  through the audit log.
- **H-01 — unauthenticated order-key disclosure fixed (PR #12).**
  `PaymentProcessor::handle_callback()` answered `true` for an already-paid
  order **before** checking `trackId`, so `handle_wc_callback()` redirected to
  `WC_Order::get_checkout_order_received_url()`, which appends
  `key=<order_key>` unconditionally. `WC_Shortcode_Checkout::order_received()`
  accepts the order only when `hash_equals()` passes — so the leaked key really
  did unlock the order details page, and order ids are enumerable. The `trackId`
  check now runs first; the paid shortcut survives only as an idempotent replay
  for the *same* `trackId`. Proven end to end at the HTTP layer in PR #14, with
  a mutation that reproduces the exact leaked URL.
- **H-02 — payment audit log added (PR #12).** New `AuditLogger` port with
  `WcAuditLogger` (WooCommerce logs, source `bamero-zibal`) and
  `NullAuditLogger` default, wired into `start_payment()` and every
  `handle_callback()` outcome. Payment decisions now leave a trace.
- **G-01 — false-green CI guard added (PR #12).** An `ABSPATH` `exit` in an
  autoloadable class was killing PHPUnit after the banner with **exit code 0
  and zero tests executed**, so CI reported green having run nothing. Two
  guards now exist: `PluginBootstrapTest::test_autoloadable_includes_files_never_call_exit()`
  removes the cause, and the CI PHPUnit step requires a real
  `OK (N tests, N assertions)` summary line.

### Added
- **PR #47 — ADR-004's runtime baseline is now read from the files it cites.**
  The ADR row names `composer.json`, `phpstan.neon` and `phpunit.xml.dist` as
  the sources of its four numbers (PHP 8.2+, PHPStan level 6, WP/WC stubs,
  PHPUnit 11.x) and no test opened any of them. The level alone was written
  down seven times across six files — CONTRIBUTING twice, RUNBOOK twice, the
  ADR row, the pull-request template, the workflow's job label — and the only
  cross-check that existed compared RUNBOOK's job table with `ci.yml`, i.e.
  two copies of the same number agreeing with each other while both could
  disagree with the configuration. Two new guards derive the level and the
  analysis paths from `phpstan.neon`, the PHP floor and the PHPUnit major
  from `composer.json`, the stub pair from `scanFiles`, and check the ADR row
  and RUNBOOK's stack baseline against them; the citations are checked both
  ways, a file the guard reads must be named by the row and a file the row
  names must exist. Nine mutations M50–M58 all applied exactly once and all
  went red, including one whose needle matched twice in Gate 1's row and was
  refused rather than silently applied, and one whose unanchored lazy regex
  wandered across CONTRIBUTING and failed on unrelated text. Evidence
  **T-037**.
- **PR #44 — four countable claims in the operator docs now have guards.**
  `docs/RUNBOOK.md` stated how many gates `composer check` runs (three times),
  `docs/RUNBOOK.md` stated how many rollback steps README has (twice),
  `CONTRIBUTING.md` stated how many false-green guards exist, and each was
  true but derived from nothing — measured on `b3d023d` as 4 `@refs` in
  `scripts.check`, 4 numbered steps in README's Rollback section and in
  RUNBOOK's section 4, and 2 guards (one PHPUnit method plus one CI grep).
  The fourth claim was not merely unguarded but wrong: `SECURITY.md`'s
  `[citation:N]` note attributed its markers to AGENTS.md §3 alone while the
  file also carries markers defined in §4. Four new guards derive every one of
  those numbers from the file it names instead of repeating it, and the
  citation note is checked both ways against the sections that actually
  contain SECURITY.md's markers. Eight mutations M42–M49 all applied exactly
  once and all went red, including one that never applied at all (a malformed
  `\u00a7` escape made the patcher report `count=0` rather than silently
  mutating nothing) and one whose `git checkout` restore wiped the very edits
  this PR was making, because they were not in HEAD yet. Evidence **T-036**.
- **PR #43 — SECURITY.md's three plugin absence claims are now enforced, not remembered.**
  The document states in the present tense that the plugin contains zero
  `$wpdb` references, registers no REST endpoints, and has no nonce or
  capability checks of its own. All three were true (measured: 0 / 0 / 0 under
  `wp-content/plugins/`) and none of them was guarded — the same hole the
  "five patterns" claim (PR #41) and the "only microtime" claim (PR #42) went
  through, except an absence claim goes stale in the safe direction and is
  still wrong. New two-way guard
  `test_security_md_plugin_absence_claims_match_the_plugin_code` counts each
  construct under `wp-content/plugins/`: while the code is clean the claim
  must be present (a security property worth stating), and the moment a
  construct appears the claim must be gone, with a failure message naming the
  AGENTS.md rule that then binds (§1 HPOS-only order store for `$wpdb`, §7
  `permission_callback` never `__return_true` for REST, §7 capability/nonce
  requirements). Six mutations M36–M41 all applied exactly once — three that
  add the construct to the code, three that rewrite the claim away while the
  code is clean. Also hardened the mutation harness to restore via
  `git checkout` after a rerun once overwrote its `.bak` with the mutated
  copy. Evidence **T-035**.

- **PR #42 — the "only `microtime` in this repository" claim was false, twice.**
  `README.md` said the only `microtime` in this repository is a deadline loop
  in `tests/Unit/CurlTransportTest.php`, and `docs/RUNBOOK.md` said the one
  `microtime` in this repository is a test's deadline loop — but a grep for
  `microtime(` returns **two** files: `CurlTransportTest` (two real calls, a
  deadline loop) and `tests/Unit/DocsIntegrityTest.php` (three textual
  mentions — twice in the docblock that explains the timing guard, once as the
  string literal that guard counts with). A reader grepping to verify either
  sentence finds two files and cannot tell which sentence is wrong: the same
  defect class as the "five patterns" claim in PR #41. **The claim was correct
  about calls** — nothing else in the repository times anything — so the fix
  says `microtime(` **call** and names the file the grep also returns, instead
  of deleting a true property. A new derived guard
  (`test_timing_exclusivity_claims_name_every_file_that_mentions_the_timing_call`)
  collects every PHP file in the repository outside `vendor/` and the
  dot-directories that mentions `microtime(`/`hrtime(` and requires **both**
  documents to name each one, so adding real instrumentation later forces
  both sentences to be rewritten rather than left exclusive and false — the
  path by which both got that way. Four mutations M32–M35 all applied exactly
  once: two that remove a file name (one per document), one that adds a new
  file mentioning a timing call, one that names a file which never makes the
  call. Evidence **T-034**.

- **PR #41 — `SECURITY.md` re-audited line by line against the code, and two of
  its claims were false.** The file says *"Every claim in this file is now
  checked rather than remembered"*, so both were fixed rather than left:
  (1) it said the theme prints *"in the **five**
  `wp-content/themes/bamero/patterns/*.php` files"* while that directory holds
  **three** (six `echo` calls across them — `esc_html__` four, `esc_attr__`
  two); the guard that already audits that bullet only checked that the
  *directory* was named and never counted the files, so the wrong inventory
  passed. (2) It said the charged amount was read from the order *"inside
  `PaymentProcessor::start_payment()`"* — twice — while `$order->get_total()`
  appears exactly **once** under `wp-content/`, in
  `WooOrderGatewayAdapter::get_order_summary()`; `start_payment()` only ever
  sees `$order['amount']` out of the summary that port returned.
  `docs/RELEASE-GATES.md` and the T-029 evidence row already named the
  adapter, so `SECURITY.md` was the single document sending a reader to the
  wrong function to audit. **The security properties themselves were true
  either way** (server-side, never from a request) — which is why the wrong
  call site survived — and no code changed. Two two-way guards were added
  (`test_security_md_pattern_file_count_matches_the_filesystem` derives its
  count word *and* its path from SECURITY's own sentence and counts only the
  printing files there;
  `test_security_md_attributes_the_order_total_read_to_the_function_that_makes_it`
  resolves the call site from the code, requires **both** `$order->get_total()`
  mentions in SECURITY.md to name that class::method, and requires the T-029
  row to name it too), with six mutations M26–M31 all verified to apply
  exactly once — including one that adds a fourth printing pattern file and
  one that edits the code, so neither direction is checked against the other
  alone. Evidence **T-033**.

- **PR #40 — two `UNKNOWN`s about what Zibal's API sends were answerable from Zibal's own integration all along.**
  `SECURITY.md` and `docs/RELEASE-GATES.md` both recorded that it was unknown
  whether a *successful* `/v1/verify` response carries an `amount` field, and
  `SECURITY.md` separately recorded that whether the callback carries
  `trackId` was `UNKNOWN` pending a live sandbox return. Both were answered by
  fetching **Zibal's official WooCommerce plugin** from WordPress.org (slug
  `zibal-payment-gateway-for-woocommerce`, v2.1, published by the `zibal`
  account with `Author URI: https://zibal.ir`, `download_link` sha256
  `6dce86ab…d0d59e2a`, downloaded twice with the same hash): its success
  branch is
  `isset($result->result, $result->amount) && '100' === (string) $result->result && $this->amounts_equal($result->amount, $Amount)`
  and its mismatch branch reads `isset($result->amount) ? … : 'نامشخص'`, while
  the `callbackUrl` it sends holds only `wc_order` and `key` and its return
  handler reads `$_GET['trackId']`. The gold source — Zibal's own docs — was
  unreachable and that is recorded as a negative result (`docs.zibal.ir` does
  not resolve, `help.zibal.ir` returned 504, the Wayback Machine 429, web
  search 402). New `docs/ZIBAL-RESEARCH.md` vendors the quotes with line
  numbers, the API response, the download URL and the digest, and retires the
  `abbasudo/laravel-zibal` third-party wrapper as the source for verify/callback
  shape (`AGENTS.md` §1: no unofficial source for an API or security decision).
  **What did not change: the code.** Amount reconciliation on verify is still
  an `AGENTS.md` §5 payment-integration change and still needs owner approval;
  the half that stays unknown (this repository has never captured a successful
  verify) is stated in both files. Four two-way guards
  (`test_zibal_research_records_the_same_reproducible_source_as_the_evidence_log`,
  `test_security_md_callback_trackid_claim_tracks_the_vendored_evidence`,
  `test_verify_amount_unknowns_track_the_vendored_evidence`,
  `test_contributing_document_count_matches_the_docs_directory`) and seven
  mutations (M19–M25), each verified to apply exactly once. Evidence
  **T-032**.

- **PR #39 — dependencies were never audited by anything automated.**
  `composer audit` existed only as a manual command, and GitHub's
  `dependabot_security_updates` is disabled at the repository level (H-03,
  owner-only), so a vulnerable package could sit in `composer.lock`
  indefinitely with no reporter. CI now runs a sixth job,
  `Composer dependency audit (composer audit)` →
  `composer audit --locked --no-interaction`. Both directions of Composer's
  documented exit-code contract (`https://getcomposer.org/doc/03-cli.md#audit`
  — 0 no issues, 1 findings) were **executed before the job existed**: a clean
  lock exited 0 from a directory holding only `composer.json`+`composer.lock`
  (so no install step, no cache), and a lock forced to hold
  `guzzlehttp/guzzle` 6.5.5 exited 1 with 18 advisories. `--ignore-unreachable`
  is deliberately **not** used — it would turn an unreachable advisory
  database into a silent pass, and a control that cannot fail reports nothing.
  Also discovered and recorded: Composer 2.11.3 blocks advisory-affected
  packages at resolve time by default, so that layer already existed. Two
  guards (`test_ci_workflow_runs_a_dependency_audit`,
  `test_runbook_job_claims_match_the_workflow`) keep the invocation present
  and un-neutered and keep RUNBOOK's job count *and* job table equal to the
  workflow — four mutations (M15–M18), each verified to apply exactly once.
  Honest boundary: **Composer only** — WordPress core/plugins/themes are not
  Composer-managed here and nothing scans them (`UNKNOWN`). Evidence
  **T-031**.

- **PR #25 — coverage floor enforced in CI, not just printed.**
  `bin/check-coverage-floor.php` reads the `Summary:` block of the coverage
  report and fails the PHPUnit job below **95.00%** lines. Missing or
  unparsable input also fails, because a checker that passes when there is
  nothing to check is the same false green as the banner guard above it. Only
  `Lines` is enforced: `Methods` and `Classes` would gate on documented
  permanent ceilings rather than on defects. `tests/Unit/CoverageFloorTest.php`
  spawns the real entry point as a process and asserts that CI still invokes
  the checker *after* the false-green guard.
- **PR #21 — Vazirmatn variable font bundled (L-09).**
  `assets/fonts/Vazirmatn-Variable.woff2` is byte-identical to
  `rastikerdar/vazirmatn` v33.003 (only the filename changed, so no `[` `]`
  reaches a URL) with `OFL.txt` beside it, registered through
  `settings.typography.fontFace`. Until then `theme.json` requested a font
  that did not exist anywhere in the repository, so every visitor was rendered
  in Tahoma.
- **PR #16 — PHP_CodeSniffer with the WordPress standard (C-02).**
  PHPCS and WPCS installed, `phpcs.xml.dist` committed, `composer phpcs` added
  to `composer check`, and a `phpcs` CI job — so the two pre-existing
  `phpcs:ignore` annotations are genuinely enforced instead of pointing at
  nothing. This PR also repaired the issue templates that PR #15 had merged
  with broken YAML, and added the parsing guard that caught them.
- **PR #15 — `CONTRIBUTING.md`, `CHANGELOG.md`, and GitHub PR/issue
  templates (C-08).** The issue templates as first merged were broken YAML
  (`Write "UNKNOWN: <what>"` puts a `: ` in an unquoted scalar, which YAML
  reads as a mapping) — GitHub would have rejected both forms; PR #16 repaired
  them and added the guard that caught it.
- **PR #14 — `ZibalGateway` test coverage.** `tests/Support/wp-stubs.php`
  provides `ABSPATH`, the WordPress/WooCommerce functions the plugin calls, and
  runtime doubles for `WC_Payment_Gateway` and `WC_Order`. `ZibalGateway` and
  `WooOrderGatewayAdapter` previously had **zero** covered lines. Nine tests
  cover hook registration, both `handle_wc_callback()` rejection paths, the
  mismatched-`trackId` path (zero `/v1/verify` calls), the legitimate paid
  return, and all three `process_payment()` outcomes.
- **PR #11 — six WooCommerce block templates** (`single-product`,
  `archive-product`, `product-search-results`, `page-cart`, `page-checkout`,
  `order-confirmation`), byte-identical to the official `blockified/` set, plus
  `docs/WOO-TEMPLATES-RESEARCH.md` recording the provenance and the filenames
  that do **not** exist upstream.
- **PR #10 — core block templates** (`single`, `page`, `archive`, `search`,
  `404`) adapted from official `WordPress/wordpress-develop` twentytwentyfour,
  three translatable patterns, `languages/bamero.pot` generated by the
  committed `bin/make-pot.php`, and `tests/Unit/ThemeStructureTest.php`.
- **PR #5 — repository hygiene:** actions pinned by commit SHA,
  `composer validate` and dependency caching in CI, coverage reporting,
  `.github/dependabot.yml`, `.editorconfig` and `.gitattributes`.
- **PR #4 — `Bamero\Commerce\RialConverter` runtime loading**, a regression
  guard test for the WordPress load path, and a reproducible build
  (`composer.lock` committed).
- **PR #3 — Gate 2: RTL block theme + child theme baseline (ADR-003).** The
  `bamero` block theme, its `bamero-child` companion, and the `theme.json`
  / `templates/` / `patterns/` structure every later theme PR (#10, #11, #21)
  extended.

### Changed
- **PR #120 — recorded T-050 exact-main UI/UX verification after PR #119
  switched the theme to licensed Vazir-only.** Docs-only follow-up: appended
  T-050 to `docs/TEST-EVIDENCE.md` for `UIUX Verify` run `52110142352`
  (`main` at `c8c0bb6`: both jobs success, 21 unique valid screenshots,
  Lighthouse desktop 100/100/100/100, mobile 84/100/100/100) and push CI run
  `52110089131` (all 7 jobs success); updated `docs/RELEASE-GATES.md`,
  `docs/UIUX-AUDIT.md`, `docs/STANDARDS-AND-COVERAGE-AUDIT.md` and
  `docs/RUNBOOK.md` evidence pointers/counts. Remaining browser-log fetch
  timeout and human/manual verification UNKNOWNs are stated in T-050.
- **PR #119 — Vazir is the sole bundled Persian font after the IranSharp
  removal, and repository hygiene docs match the hardened GitHub settings.**
  `theme.json` drops the IranSharp family preset and body typography now
  references `var(--wp--preset--font-family--system-rtl)`; `style.css` requests
  `Vazir, Tahoma, system-ui, -apple-system, sans-serif`. Font guards in
  `ThemeFontBundleTest` and `ThemeDesignSystemTest` enforce the single Vazir
  family, all five real weights, structural woff2/HTML integrity, the shipped
  Vazir licence text, and absence of any placeholder licence or IranSharp
  asset. `docs/RUNBOOK.md`, `docs/UIUX-AUDIT.md`,
  `docs/STANDARDS-AND-COVERAGE-AUDIT.md`, `SECURITY.md` and
  `docs/RELEASE-GATES.md` updated with the hardening evidence and remaining
  owner actions. No production, payment, auth, database or deployment change.
- **PR #118 — exact-main UI/UX verification recorded as T-048 after PR #117
  merged.** Docs-only follow-up: post-merge manual `UIUX Verify` run
  `52104129238` on `main` at `031aeab` passed with 21 unique screenshots, zero
  overflow/runtime errors, add-to-cart on desktop and mobile, and Lighthouse
  home desktop 100/100/100/100 and mobile 84/100/100/100; push CI run
  `52104102545` succeeded. `docs/RUNBOOK.md` range and `docs/RELEASE-GATES.md`
  pointer moved to T-048; `docs/UIUX-AUDIT.md` and
  `docs/STANDARDS-AND-COVERAGE-AUDIT.md` updated with the merged status.
- **PR #117 — real-theme UI/UX verification expanded to 21 unique screenshots
  and made reproducible in CI.** `.github/workflows/uiux-verify.yml` now drives
  a real WordPress 7.2 / WooCommerce 11.4.1 / PHP 8.2.37 temp runtime with the
  `bamero` theme active (not a fallback), covering 15 desktop routes at 1280px
  (home, product search with results, general search with results, empty search,
  404, page, post, category with results, empty category, shop, product, cart,
  checkout, logged-out my-account, logged-in my-account dashboard) and 6 mobile
  routes at 390px (home, shop, product, cart, checkout, my-account), with real
  add-to-cart via the product-page button on desktop and mobile and Store API
  assertions. The test server runs with `PHP_CLI_SERVER_WORKERS=8` and
  `DISABLE_WP_CRON=true` after a single-worker server hung on the expanded route
  set; WP/WC/PHP versions are logged explicitly; Lighthouse runs even when the
  screenshot step fails and always uploads artifacts. Run `51977394369` on
  `9499df9`: 21 screenshots, zero overflow offenders, zero runtime errors,
  Lighthouse desktop 100/100/100/100 and mobile 84/100/100/100. Evidence: T-047.
- **PR #38 — README's "no `microtime` anywhere" claim was false, and RUNBOOK
  quoted a P95 sentence README had already corrected.** Re-reading `README.md`
  (Rule 1) found an absolute claim that a single `grep` falsifies:
  `git grep microtime -- ':(exclude)*.md'` returns **two lines in
  `tests/Unit/CurlTransportTest.php`** — a deadline loop in a test, whose value
  is never recorded. The claim was **narrowed, not deleted**: zero `microtime(`
  and zero `hrtime(` under `wp-content/` (measured), plus an explicit note
  naming the one test that does use it — because the *reason* the P95 target
  can't be measured still holds. Same fix in `docs/RUNBOOK.md` §6 and in
  T-025's evidence cell, which said the same over-broad thing. Second defect:
  `docs/RUNBOOK.md` stated in the present tense that *"`README.md` sets
  Checkout P95 < 3s (measured via WooCommerce > Status > Logs)"* while T-025
  had already rewritten that sentence to say the opposite — two documents
  contradicting each other, in the one a responder reads during an incident.
  Two two-way guards close both: every italic span attached to a
  `` `README.md` `` reference in **any** Markdown file must exist in README
  (and at least one must be found, so the guard cannot silently die), and
  README's timing-absence claim must match a count of `microtime(`/`hrtime(`
  and duration-shaped keys in the runtime code. Four valid mutations
  (M11–M14) plus **one discarded**: M13's needle matched an unguarded table
  row instead of the italic quote and left the suite green — counted as
  *applied* but **not cited as evidence**, because a mutation that does not
  hit the structure the guard reads proves nothing. Evidence **T-030**.
- **PR #37 — the payment-amount gap was nowhere, and the pricing claim was
  unproven.** `PaymentProcessor::handle_callback()` marks an order paid on
  `verify_succeeded()` alone and never compares the amount Zibal settled with
  the order total; that is an `AGENTS.md` §5 payment-integration change, so it
  is **recorded, not implemented** — now in `docs/RELEASE-GATES.md` under
  *Requires owner decision* and in `SECURITY.md` under *Known security gaps*,
  with the honest severity (defence in depth, not an open door: the amount is
  fixed server-side from `$order->get_total()`, `trackId` binds the callback,
  `verify` is server-to-server) and the `UNKNOWN` about whether a *successful*
  verify response even carries an `amount` — the official docs could not be
  read this session (`webfetch` timeout, `websearch` HTTP 402), so nothing is
  claimed about a response shape nobody has observed. Backend pricing is now
  **measured instead of asserted**: zero `$_POST`/`$_REQUEST`/`$_COOKIE`/
  `$_FILES` reads under `wp-content/`, `WooOrderGatewayAdapter` reads
  `$order->get_total()`/`get_currency()` server-side, `RialConverter::to_rial()`
  throws on anything but IRR/IRT and on non-positive amounts. Three two-way
  guards keep each side honest (`test_amount_reconciliation_gap_is_disclosed_…`,
  `test_security_md_superglobal_absence_claim_matches_the_code`, and a
  "most recent pass" pointer check added to the evidence-range guard after this
  PR's own header was found pointing at T-028 while T-029 already existed).
  Ten mutations, each verified to apply exactly once (M6–M10) — evidence
  **T-029**.

- **PR #36 — six present-tense claims re-audited across four documents, plus a
  repeatable repository security audit (five derived guards, six mutations).**
  `docs/RUNBOOK.md` still cited the evidence range as `T-001 … T-022` while the
  log ran to T-027, and placed `composer check` directly above "CI runs the
  same five jobs" — four local gates read as five CI jobs, an equivalence
  `CONTRIBUTING.md` explicitly refutes. The `docs/RELEASE-GATES.md` status line
  claimed "Gates 5–6 not started" while the same file records Gate 6's Runbook
  as delivered in PR #28, and omitted Gate 7 altogether. `CHANGELOG.md`
  promised both reverse-chronological sections (three of five were not) and
  that *every* change is listed (five merged PRs were not: #1, #3, #6, #7, #8).
  `SECURITY.md` claimed "**No HTML output.**" for a scope that includes the
  theme, which prints in five pattern files today. Each fix is now held by a
  guard derived from the other side of the claim, and each of the five new
  guards was mutation-tested — six mutations in all, every one verified to
  have applied exactly once before its failure was cited (two of them target
  the disclosure guard: a wrong floor percentage, and a new document that
  recommends `composer check` without it). The same pass ran the repository security audit recorded
  as evidence T-028: zero secrets in 514 historical blobs, `composer audit`
  clean, and the GitHub settings behind H-03/H-04 read read-only.
- **PR #35 — `.env` was not gitignored.** `.gitignore` covered `/vendor/`,
  `composer.lock` artefacts and editor noise, but nothing stopped a real
  `.env` — carrying a merchant id or gateway credential — from being added and
  pushed. Now ignored are `.env`, `.env.*` and `!.env.example`, verified in
  both directions (`git check-ignore -v .env` matches; `.env.example` still
  shows as untracked). WordPress does not read `.env` at all (configuration is
  `wp-config.php`), so the exception costs nothing.
- **PR #34 — the WP-CLI commands in the rollback and incident paths were wrong
  (docs + one new provenance document + one guard).** `wp wc cot sync --status`
  was cited **seven times across three documents**; it is wrong twice over — the
  `wc cot` namespace is officially deprecated in favour of `wc hpos`, and `--status`
  is not a flag of `sync` (its only documented flag is `--batch-size`). The
  commands that actually report are `wp wc hpos status` and
  `wp wc hpos count_unmigrated`. This mattered more than a typo: `sync`
  **migrates order data between datastores**, while every citation wanted a
  *read* ("expect No pending orders"), and one of them sat in Gate 7's go-live
  rollback path. `docs/RUNBOOK.md` also cited **`wp plugin disable`**, which
  does not exist — the official reference has `deactivate`. Both were found by
  fetching the official WooCommerce and WP-CLI documentation, which is why
  `docs/WOO-CLI-RESEARCH.md` now vendors that snapshot with its URLs and
  retrieval date: the truth lives outside this repository, so it had to be
  brought in before it could be checked. Guarded by
  `test_wp_cli_commands_cited_in_documents_exist_officially()`, which reads that
  document's allow-list and prefix-matches every `wp …` citation against it —
  skipping the research document itself, which must be free to name deprecated
  commands. Also corrected in README: *"Add-to-cart error rate < 0.5%"* (there is
  **no add-to-cart code in `wp-content` at all**, so there is no counter to read)
  and *"HPOS authoritative tables confirmed active"* (what CI verifies is the
  plugin's **declaration**, not the store's state — that is a runtime `UNKNOWN`).
  Four mutations killed the guard, including a brand-new file, proving the scan
  is derived from the directory. Evidence: `docs/TEST-EVIDENCE.md` **T-027**.
- **PR #33 — `CONTRIBUTING.md` carried four present-tense claims the code had
  moved past (docs + three guards).** `composer check` was described as *"the
  same gates CI runs"* — it is not: CI additionally enforces the `95.00%`
  coverage floor via `bin/check-coverage-floor.php` and greps for a real
  `OK (N tests, N assertions)` summary, and neither is reachable locally since
  this machine has no coverage driver. The coding standard was described as
  *"focused on"* the AGENTS.md §7 rules; PR #22 widened `phpcs.xml.dist` to
  `<rule ref="WordPress"/>`, the full standard. `declare_compatibility` was
  called *"no test covers this"* — `HposCompatibilityTest` has covered it since
  PR #20. And the docs table said *"Three documents"* while `docs/` holds four,
  missing `docs/RUNBOOK.md` from PR #28. Three guards now derive from the
  other files rather than a second list: the table must have a row for every
  `docs/*.md`, the gate block must agree with `composer.json`'s scripts **in
  both directions**, and CONTRIBUTING's description of the standard must be
  *equivalent* to what `phpcs.xml.dist` actually references — so it fails if
  the ruleset is narrowed again too. Four mutations killed them, including a
  replay of each original defect. Evidence: `docs/TEST-EVIDENCE.md` **T-026**.
- **PR #32 — `SECURITY.md` was two closures behind, and README claimed a
  measurement that does not exist (docs + one test).** The "Known security gaps"
  list still reported **M-01** (callback rate limiting) as open — it closed in
  PR #18; `RateLimiter` is injected and `CALLBACK_IP_MAX`/`CALLBACK_ORDER_MAX`
  are declared on `ZibalGateway` — and still reported the **`merchant`
  sanitization** as missing, which PR #19 added at line 128. Understating a
  posture is the safe direction, but it is a false statement about the code,
  and it is the same defect class as L-05 (this file once claimed controls it
  does not have). Both closed items are now recorded as verified properties
  with their honest limitations, **H-04** was added so the list really does
  mirror the backlog it claims to mirror, and README's *"Checkout P95 < 3s
  (measured via WooCommerce > Status > Logs)"* was replaced — there is no
  timing code anywhere, so it is a target, not a measurement. Guarded by
  `test_security_gap_list_agrees_with_the_backlog()`, which reads the
  backlog's `~~ID~~` markers instead of a second hardcoded list: an item fully
  closed there may appear as a gap only if its bullet says the closure was
  partial (`M-02` is). Three mutations killed it, including a replay of the
  original defect. Evidence: `docs/TEST-EVIDENCE.md` **T-025**.
- **PR #31 — the backlog's present-tense claims re-measured (docs only).**
  The `C-01` row closed with a "Still uncovered" list whose **all six class
  figures were stale**, and only two of them carried a supersession marker — so
  four numbers had been reading as current fact while the code moved. Checked
  against CI run `47512670551`: `RialConverter` `50.00% (1/2)` is really
  `100.00% (2/2)`; `ThemeMetadata` `66.67% (2/3)` is `100.00% (3/3)`;
  `ZibalGateway` Methods `80.00% (4/5)` is `71.43% (5/7)` — the ratio *fell*
  because the class gained two methods, not because coverage regressed;
  `ZibalGateway` Lines `95.00% (76/80)` is `95.05% (96/101)`. The lesson is
  recorded: a supersession marker must name every claim it retires. The
  section heading *"Still open (executable without a human)"* was also made
  honest — nothing under it is currently executable, so it now states that and
  is kept as the admission criterion rather than a description. The missing
  `.mo` was measured instead of assumed: the five `.pot` msgids are already
  Persian, no `.po` exists and `msgfmt` is absent, so there is nothing to
  compile — whether a second language is wanted at all stays `UNKNOWN`.
- **PR #30 — the docs-integrity guard now covers what it could not see.**
  `DocsIntegrityTest` pinned the core document set with a hardcoded list, so
  `docs/RUNBOOK.md` (added in PR #28, linked from `README.md`) was absent from
  it — deleting the file would have left README pointing at nothing with a
  green suite, the exact failure the class exists to prevent. Two tests were
  added instead of a longer list: one derives every local path named in
  `README.md`/`CONTRIBUTING.md` and asserts it exists (bare names such as
  `composer.json` are excluded deliberately, since they are config keys rather
  than paths), and one asserts every `docs/*.md` is cited by an entrypoint, so
  an orphaned or half-renamed document also fails. Three mutations each killed
  exactly their intended test; evidence in `docs/TEST-EVIDENCE.md` T-023.
- **PR #29 — a fourth false CI-anomaly claim corrected (docs only).**
  T-020 asserted in a parenthetical that the missing-`pull_request` anomaly also
  hit PR #24 and that `gh workflow run` was the workaround. Measuring the branch
  refutes both halves: `c01-theme-entrypoints` has **three** `pull_request` runs
  (on `233ed00`, `d113729` and the final head `72f1e36` → run `47286623702`, 5
  checks) and **zero** `workflow_dispatch` runs — the repo has exactly eleven
  dispatch runs and none is on that branch. T-022 had already swept T-015,
  T-018 and T-019 but missed this line, even though its own dataset row (`#24`
  → 5 checks) and its own evidence sentence contradicted it. Recorded lesson:
  correct *claims* as well as data — a right dataset will not find a surviving
  claim that disagrees with it.
- **PR #28 — operations runbook added (`C-11`, the runbook half only).**
  `docs/RUNBOOK.md` documents the pre-deploy checklist with each item's honest
  status, the rollback procedure, payment incident response (disable the gateway
  → read source `bamero-zibal` in WooCommerce logs → reconcile manually, since
  `inquiry()` has no callers), the CI false-green traps that have already fired
  in this repository, and a consolidated `UNKNOWN` register. **Not delivered
  here:** monitoring/alerting and the executed backup → restore drill — both
  need a runtime this repository does not have, so Gate 6 stays blocked. The
  runbook also records that *Checkout P95 < 3s* is currently **unmeasurable**:
  a search of the codebase finds no timing code at all.
- **PR #27 — CHANGELOG.md brought current through PR #26, and one
  misattribution corrected.** Changelog-only.
- **PR #26 — the CI anomaly record corrected (docs only).**
  The evidence file claimed `pull_request` runs were missing for PRs #19–#21
  and for "new PRs in this repo"; re-measuring every PR from #18 to #26 shows
  seven of eight had a run on their final head with 5 checks attached, and only
  PR #19's final head has none. Part of the old claim was a check-timing
  problem — runs are created 4–5 seconds after the PR — which is now measured
  rather than inferred. The useful consequence: PR #19 merged with **zero
  checks attached**, giving H-03 an actual instance instead of only a wrong
  setting.
- **PR #24 — theme and plugin entrypoints covered (C-01).**
  Both `functions.php`, the three `patterns/*.php`, and both plugin entry
  files went from uncovered to tested: textdomain loading, the six
  `add_theme_support()` features, parent/child enqueue priorities 10 and 20,
  the child's `bamero-style` dependency, per-pattern escaping functions, and
  the `plugins_loaded` → `woocommerce_payment_gateways` registration.
- **PR #23 — remaining named coverage gaps closed (C-01).**
  `CurlTransport` 0% → `96.88% (31/32)` and `WcAuditLogger` 0% →
  `75.00% (3/4)`, plus `ThemeMetadata` 100% and a `RialConverter` line.
  `CurlTransport` mattered most: it is the only class that puts bytes on the
  wire, and nothing had proved `post_json()` sends a JSON body, decodes the
  reply, or turns a malformed reply into an exception.
- **PR #22 — `phpcs.xml.dist` widened to the full WordPress standard.**
  The ruleset ran a selected subset; it now references `<rule
  ref="WordPress"/>` (Core + Docs + Extra). 160 violations were fixed (86 by
  `phpcbf`, 74 by hand); two were behavioural rather than cosmetic — a
  deprecated `curl_close()` in `try/finally`, and an **empty `catch`** in
  `handle_wc_callback()` that swallowed the paid/not-paid decision.
- **PR #20 — ADR-001's `declare_compatibility()` covered.**
  The locked HPOS declaration had no test at all: `woocommerce-stubs` declares
  `"no-autoload"`, so `class_exists( FeaturesUtil::class )` is false in the
  PHPUnit process and the entrypoint's guard short-circuited — a green suite
  and a green static analyser both failed to notice a missing locked
  requirement.
- **PR #17 — `WooOrderGatewayAdapter` write path covered (C-01).**
  Only `get_order_summary()` (a read) was covered, so the suite proved the
  adapter could read an order but not write one — while ADR-001 locks every
  order mutation to WooCommerce CRUD. All five methods are now covered.
- **PRs #6, #7 and #8 — dependency and action bumps:** `actions/checkout`
  4.4.0 → 7.0.1, `actions/cache` 4.3.0 → 6.1.0,
  `php-stubs/woocommerce-stubs` 9.9.5 → 11.3.1.
- **PR #14 — `ZibalGateway` transport is injectable.** `create_processor()`
  no longer constructs `new CurlTransport()` inline, so the gateway's payment
  paths are testable without issuing real HTTPS. The default is unchanged, so
  production behaviour is identical.
- **PR #14 — `phpstan.neon` excludes `tests/Support/wp-stubs.php`.** The file
  necessarily redeclares global classes that `woocommerce-stubs` also
  declares; analysing it yields only false conflicts. Call sites in
  `tests/Unit/*` remain analysed against the real WooCommerce signatures.
- **PR #10 — `theme.json` gained explicit `settings.spacing.spacingSizes`**
  (slugs 10–60), because core ships only `defaultSpacingSizes: true` and the
  templates reference the named slugs.
- **PR #9 — `phpstan/phpstan` 1.12 → 2.3.7**, which required declaring an
  order-row fixture shape in `PaymentProcessorTest` rather than suppressing the
  new `method.impossibleType` rule.
- **PR #8 — `php-stubs/woocommerce-stubs` 9.9.5 → 11.3.1** (Dependabot
  version update; the stubs are what PHPStan analyses the WooCommerce API
  against, so a stale stub set means stale analysis).
- **PR #7 — `actions/cache` 4.3.0 → 6.1.0** (Dependabot version update).
- **PR #6 — `actions/checkout` 4.4.0 → 7.0.1** (Dependabot version update).
- **PR #5 — file indentation normalised to tabs** across four space-indented
  files.
- **PR #1 — CI baseline.** The first workflow on this repository: the
  checkout/build/test skeleton every later CI change (PR #5, #16, #25) built
  on. Listed here rather than left out, because the versioning note promises
  *every* change and the early PRs were the ones most easily forgotten.

### Fixed

- **PR #117 — UI/UX audit defects fixed in the `bamero` theme.** Desktop header
  overflow at 1280–1439px (fit header layout, trim duplicate links/CTA, clip
  root overflow); checkout hidden `address_2` input inflating layout width
  (clip in place); `bamero_persianize_result_count()` corrupting Interactivity
  API `data-wp-context` JSON (now text-only); footer phone `aria-label` not
  matching its visible text; third-party Google Maps iframe (and its cookies)
  replaced with a local map link card; local `favicon.png` fallback stops the
  automatic `/favicon.ico` 404 when no Site Icon is set; unused logo masters
  removed (`bamero-logo.svg` 3,287,507 bytes, `bamero-logo-master.png`
  1,232,608 bytes); empty-state patterns `no-results.php` and
  `no-search-results.php` enriched with shop guidance and POT regenerated
  (18 strings) without lowering the `mainLen > 40` guard. Evidence: T-047.
- **L-05 — `SECURITY.md` described controls this plugin does not implement
  (PR #15).** It claimed a Zibal "Access Token stored server-side only" that
  the code does not use, and listed four WordPress controls as "Enforced" when
  none of them existed here (there were zero REST endpoints at the time).
  Rewritten to state what is actually present.
- **L-08 — `load_theme_textdomain()` pointed at a non-existent `/languages`
  directory with no `.pot`** (PR #10).
- **L-02 — `TEST-EVIDENCE.md` reported `23 tests, 52 assertions` when the real
  figures were 52/127** (PR #5).
- **B-01 — `RialConverter` was never loaded in WordPress**, so checkout failed
  silently (PR #4).
- **B-02 — `composer.lock` was never committed**, giving non-reproducible CI
  builds (PR #4).
- **L-01 — `phpunit.xml.dist` declared a non-existent `tests/Integration`
  suite** (PR #4).
- **L-03 — dangling `Bamero\Auth\` PSR-4 mapping** (PR #4).

### Removed

- **PR #119 — removed the proprietary IranSharp font bundle and its tooling
  because `IranSharp-FontLicense.txt` carried an unresolved licence placeholder
  `(.....)`.** Deleted `IranSharp-Light/Regular/Bold.woff2`,
  `IranSharp-FontLicense.txt`, `tools/subset-iransharp.sh` and
  `tools/verify-iransharp-subset.py`; redistributing the font had no valid
  licence basis, while the bundled Vazir family ships its complete
  `Vazir-LICENSE.txt`.
- **C-07 — replaced ad-hoc commands with composer scripts** `lint`, `analyse`,
  `test`, `check` (PR #4).
- **L-07 — duplicated, permissive test doubles** consolidated (PR #4).

[Unreleased]: https://github.com/mojimoji17/Bamero/compare/main...HEAD
