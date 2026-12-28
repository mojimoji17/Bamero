# Bamero UI/UX and Security Standards Audit

Audit date: 2026-12-14
Repository: `mojimoji17/Bamero`
Audited baseline: `304c9e0c314fb791abe76b2dc5a93a9668e15390` (main)
Scope: tracked repository source, theme templates, plugin code, CI configuration, project rules, release gates, and recorded test evidence.

> This is a source/configuration audit, not a penetration test, legal certification, or proof of production security. Runtime-dependent controls remain UNKNOWN until a controlled staging environment is available and the relevant evidence is captured.

> **Addendum (2026-12-26, after PR #117 / real-theme run `51977394369`):** several statements below were true at the 2026-12-14 baseline but are now superseded. See **§9 Addendum** at the end of this document for the corrected font, SEO, branch-protection, theme-content and UI/UX verification status. The original 2026-12-14 findings are preserved as history.

## 1. Standards baseline

| Area | Reference baseline | How it applies to Bamero |
|---|---|---|
| Application security verification | OWASP ASVS 5.0.0 as a security reference for selecting relevant checks; no blanket Level 2 certification target | Convert applicable requirements into verifiable controls and tests; mark requirements N/A only with a reason |
| Common web risks | OWASP Top 10:2025 | Use as risk taxonomy, not as a substitute for ASVS verification |
| Accessibility | WCAG 2.2 Level AA | Keyboard operation, focus visibility, contrast, semantics, labels, errors, target size, reflow, zoom, reduced motion |
| WordPress security | WordPress Common APIs Security Handbook | Validate/sanitize input, escape output at the point of output, capability checks, nonce verification for state-changing requests, use core APIs |
| WooCommerce data integrity | Official HPOS and extension compatibility guidance | WooCommerce CRUD for orders, HPOS declaration, test Cart/Checkout Blocks and HPOS against supported runtime versions |
| Theme architecture | WordPress Theme Handbook; block themes and theme.json | Single `bamero` block theme, no child theme (ADR-003 amended 2026-12-28); native templates/parts/patterns, theme.json design tokens, one canonical project stylesheet |
| Responsive and internationalized UI | WCAG reflow/zoom plus WordPress RTL/i18n practices | Persian RTL at document and component levels, logical CSS properties, mobile-first layouts, translated UI strings |

Official sources:
- WCAG 2.2: https://www.w3.org/TR/WCAG22/
- W3C WCAG overview: https://www.w3.org/WAI/standards-guidelines/wcag/
- OWASP ASVS 5.0: https://asvs.owasp.org/
- OWASP Top 10:2025: https://owasp.org/Top10/2025/
- WordPress security: https://developer.wordpress.org/apis/security/
- WordPress validation: https://developer.wordpress.org/apis/security/data-validation/
- WordPress sanitization: https://developer.wordpress.org/apis/security/sanitizing/
- WordPress escaping: https://developer.wordpress.org/apis/security/escaping/
- WooCommerce HPOS: https://developer.woocommerce.com/docs/features/orders/high-performance-order-storage/
- WooCommerce HPOS recipe book: https://developer.woocommerce.com/docs/features/high-performance-order-storage/recipe-book/
- WooCommerce extension compatibility: https://developer.woocommerce.com/docs/best-practices/compatibility
- WordPress child themes: https://developer.wordpress.org/themes/advanced-topics/child-themes/

## 2. Repository and architecture inventory

The inspected Git tree contains 132 entries and the following storefront template types:

- Global shell: header, footer, theme.json, single `bamero` theme (no child theme).
- Storefront: front page, product archive, product search results, single product.
- Commerce: cart, checkout, account, order confirmation.
- Content: page, archive, index, search, single.
- Recovery/empty states: 404, no-results, no-search-results patterns.

The theme is a native WordPress Block Theme. A child theme existed in the original architecture but was removed by the owner-approved ADR-003 amendment of 2026-12-28; the single `bamero` theme ships one canonical project `style.css` and `theme.json` remains v2. WooCommerce Cart and Checkout Blocks are used. The existing theme contains Persian copy, a bundled Persian font (2026-12-14 baseline: Vazirmatn; 2026-12-26 IranSharp subset primary with Vazir fallback; 2026-12-27 IranSharp removed, Vazir is the sole licensed family — see §9), a documented brand palette, RTL-oriented styles, and a visual polish layer. The custom Zibal gateway is registered for WooCommerce Blocks. ADR-005 approves SMS OTP through Melipayamak only. The `bamero-auth` plugin is merged to main (PR #102 for P1/P3, PR #103 for P6) with deterministic unit tests and is active on production, but OTP delivery is unverified because no Melipayamak sender/credentials are configured; live provider/staging verification remains `UNKNOWN`.

The tracked templates cover the page types listed above at source level. This does not prove that every route is correctly assigned in the live WordPress database or that every block renders correctly in a real WooCommerce runtime.

## 3. Verified strengths

### Security and data integrity

- The Zibal plugin declares HPOS compatibility.
- The inspected payment code uses WooCommerce order abstractions; the only direct SQL is parameterized compare-and-delete against WordPress' own options table for atomic payment/OTP/rate-limit locks.
- Payment callback processing checks the stored `trackId` and performs server-to-server verification before marking an order paid.
- Verification and inquiry outcomes are deliberately separated; inquiry payment state is determined from `status`, not `result`.
- Settled amount reconciliation is implemented before marking an order paid.
- The sandbox merchant is blocked on production when the merchant remains `zibal`.
- Callback rate limiting exists at IP and order scopes. Its documented limitations include transient read-modify-write races, fixed windows, and proxy/CDN uncertainty.
- The code has a full WordPress PHPCS ruleset, PHPStan level 6, PHPUnit, PHP syntax checks, Composer lockfile validation, Composer dependency audit, and a Zibal sandbox smoke workflow.
- No custom REST endpoint or bespoke privileged AJAX endpoint was found in the inspected plugin architecture; the gateway callback is a WooCommerce gateway return route, not a custom REST route.

### UI/UX foundations

- Theme palette and selected text contrast pairs are guarded by unit tests.
- Fluid typography and self-hosted Persian font are configured in theme.json.
- Header/footer, product cards, catalogue filters, cart, checkout, account, notices, and responsive CSS have structural coverage.
- Reduced-motion CSS and visible focus styling exist.
- Existing tests cover template structure and several WooCommerce block contracts.

## 4. Confirmed defect fixed in PR #57

The mobile media query hid `.bamero-filter-sidebar` with `display:none` at widths up to 781px. As a result, price and stock filters were unavailable to mobile shoppers on product catalogue and product search pages.

A minimal reversible fix removes the hiding rule and keeps the existing native WooCommerce filter block available in the responsive stacked layout. A regression test prevents reintroduction of the hidden sidebar.

PR: https://github.com/mojimoji17/Bamero/pull/57

Status: merged as `304c9e0`; all six CI checks passed on the PR head and main push. Browser confirmation on a live WordPress staging site remains unavailable.

## 5. Security gaps and release blockers

The following are not to be silently changed because they touch owner decisions, payment behavior, operations, or production configuration.

| ID / area | Current evidence | Required action | Status |
|---|---|---|---|
| ADR-005 authentication | SMS-only through Melipayamak is approved; `bamero-auth` is merged to main (PR #102, #103) with deterministic stub-based tests and is active on production. No Melipayamak sender/credentials are configured, so OTP delivery is unverified | Verify the phone OTP flow on a staging WordPress/WooCommerce runtime. Provider account, sender/pattern, credentials, browser/device checks and owner UAT are still needed | DEPLOYED / OTP UNVERIFIED — OWNER ACTION |
| M-06 payment reconciliation | Inquiry code exists but no scheduled reconciliation job is wired | Requires an approved payment-state transition policy, duplicate/concurrency handling, HPOS runtime tests, operational alerting, and owner approval because it changes payment/order behavior | BLOCKED: owner approval |
| M-07 payment latency | cURL timeout is 30 seconds; checkout P95 target is below 3 seconds but not instrumented | Measure real staging latency first; decide timeout/retry/async strategy with Zibal behavior and customer messaging. Do not arbitrarily lower timeout or retry payment requests | OPEN: measurement/product decision |
| Callback rate limiter | WordPress transient counter is approximate under concurrency | If exact enforcement is required, design an atomic shared-store limiter compatible with the deployment cache/database; test parallel requests. Do not trust arbitrary X-Forwarded-For values | OPEN: infrastructure/runtime decision |
| Reverse proxy/CDN | Trusted proxy topology is unknown | Document the actual proxy chain and trusted proxy IPs before using forwarded client IP headers | UNKNOWN |
| Main branch protections (H-03) | 2026-12-27 API inspection confirms all 7 required contexts (including `JavaScript storefront UX tests (node --test)`), strict enforcement, linear history, conversation resolution, admins enforced, force-push/deletion blocked; squash is the only merge method and merged branches are deleted. Required approving reviews = 1 is now applied (`dismiss_stale_reviews: true`, `enforce_admins: true`) | Because the sole collaborator is `mojimoji17` and GitHub forbids self-approval, further PRs by the current account need owner/second-reviewer approval; the gate is not weakened. Owner must also decide on Secret Protection plan features below | APPLIED — SOLO-ACCOUNT MERGE LOCK |
| Historical review bypass (H-04) | Release record documents a payment-code merge through a differently titled PR with zero reviews | Preserve the incident record; enforce review rules going forward. Historical commits cannot be retroactively made reviewed | HISTORICAL / PROCESS |
| Deployment hardening | `DISALLOW_FILE_EDIT=true`, uploads PHP execution blocked by nginx, valid TLS/HSTS/HTTP2 and live 200s were verified on the production host (T-051). Backup→restore drill and Zibal merchant IP restriction are still unverified | Verify the restore drill and Zibal IP restriction; re-run after infrastructure changes | PARTIAL — RUNTIME HARDENING VERIFIED, DRILL/PENDING |
| Staging integration | No verified staging WordPress + WooCommerce runtime is available for this audit | Provision a controlled environment with representative plugins, HPOS and Checkout Blocks | BLOCKS runtime acceptance |
| Security automation | Current CI includes PHPCS, PHPStan and Composer audit; no dedicated CodeQL/SAST or authenticated DAST workflow was found in the inspected workflow tree | Add a scanner only after workflow permissions, supported PHP analysis, alert triage, and false-positive handling are defined | OPEN |
| Secrets / supply chain | 2026-12-27: Dependabot security updates enabled and vulnerability-alerts endpoint returns HTTP 204 (Dependabot alerts API 200); secret scanning and push protection enabled. Generic non-provider patterns and validity checks remain disabled: REST PATCH returns 200 without changing state, scan-history returns 404 "Advanced Security is disabled", and the repository settings page exposes no controls for them | Enable generic patterns and validity checks on a GitHub plan/UI that offers Secret Protection, or record a compensating owner decision; verify future API state | PARTIAL — OWNER ACTION |

## 6. Accessibility and UI/UX verification still required

The existing static tests are useful guards, but do not establish WCAG 2.2 AA conformance. The following need browser/runtime evidence:

- Keyboard-only navigation through header, navigation menus, product filters, product cards, cart, checkout, payment selection, account forms, and all dialogs.
- Visible focus, focus order, no keyboard traps, focus restoration, and skip-link behavior.
- Screen-reader labels, heading hierarchy, landmarks, status announcements, form instructions, validation errors, and dynamic cart/checkout updates.
- Contrast of all interactive states, disabled states, placeholders, badges, notices, and focus indicators.
- 200% zoom and narrow viewport reflow without horizontal scrolling or loss of content/functionality.
- Touch target size and spacing; mobile catalogue filters must remain reachable.
- Persian RTL on actual rendered pages, including mixed Persian/Latin product codes, prices, phone numbers, addresses, breadcrumbs, tables, form controls, and payment notices.
- Reduced-motion behavior and no information conveyed by color alone.
- Product image alternative text and decorative-image handling.
- Automated axe/WCAG checks plus manual keyboard and screen-reader sampling.

Target viewport matrix: 360, 390, 768, 1024, 1440, and 1920 CSS pixels. Test both LTR administrative contexts and Persian RTL storefront contexts where relevant.

## 7. Required verification matrix

| Layer | Minimum repeatable evidence |
|---|---|
| Static quality | `composer validate --strict`, PHP lint, PHPCS, PHPStan level 6, PHPUnit and existing coverage floor |
| Dependency security | `composer audit --locked`; review Dependabot/security alerts |
| Source security | Review all input/output boundaries, capabilities, nonces, redirects, URL validation, secrets, logging, transport TLS/timeouts, error paths |
| Dynamic security | Authenticated and unauthenticated DAST on staging; access-control tests; injection/XSS/CSRF checks; rate-limit and replay tests |
| Payment | Zibal sandbox success/failure/cancel, amount mismatch, duplicate and concurrent callback, inquiry reconciliation after approval |
| WooCommerce | HPOS enabled, no unsynced orders, CRUD behavior, Cart/Checkout Blocks, guest and logged-in checkout, account endpoints |
| Accessibility | axe/WCAG automated scan plus manual keyboard, zoom, screen reader and focus review |
| Visual regression | Screenshots at the viewport matrix for every template type, RTL and representative content states |
| Operations | Backup restore drill, logging/alert test, secrets review, uploads PHP block, file editor disabled, rollback rehearsal |

Every new check must fail on a real violation. Do not weaken existing tests or allow scanner errors/timeouts to become false green passes.

## 8. Scope and release decision

- No production site, database, payment configuration, authentication flow, or infrastructure setting was changed by this audit.
- PR #57 is merged and its six CI checks passed. This confirms repository checks, not a live-site visual or accessibility pass.
- ~~A source scan found no project-owned SEO meta description, canonical, Open Graph, or JSON-LD implementation under `wp-content/`~~ **Superseded 2026-12-26 (see §9):** the `bamero` theme now implements escaped meta description, Open Graph and JSON-LD in `functions.php` behind `bamero_seo_head` / `bamero_meta_description` (merged earlier in PR #74; verified again in PR #117). Live rendered output on the production host remains `UNKNOWN`.
- GEO: Google Search Central currently says there is no special markup required for generative search; clear useful product content and ordinary search accessibility remain the practical baseline. Source reference: https://developers.google.com/search/docs/fundamentals/ai-optimization-guide
- SEO still needs live checks for unique titles/descriptions, indexability, canonical URLs, sitemap, robots directives, product structured data, and Search Console. Reference: https://developers.google.com/search/docs/fundamentals/seo-starter-guide
- Current repository checks pass. Live deployment readiness, actual SEO/GEO output, staging checkout, auth delivery, host hardening and restore remain unverified because no staging URL or host access is configured here.

## 9. Addendum — 2026-12-26 source/configuration re-audit after PR #117

Scope: repository source, CI configuration, `docs/TEST-EVIDENCE.md` T-047 and
the `UIUX Verify` run `51977394369` on PR #117 head `9499df9`. No production
access, credentials or host setting was touched during this
2026-12-26 addendum; at that time production security and performance remained
**UNKNOWN**. T-051 (2026-12-27) later deployed exact `main` `75fe0a8` and
verified live storefront/runtime/security basics; OTP, payment, backup/restore
and full SEO/tuning remain open as recorded below.

### 9.1 Corrections to statements above

- **Font (§2, superseded 2026-12-27):** the 2026-12-26 note above recorded
  **IranSharp** as primary with **Vazir** as fallback. IranSharp was removed
  because its `IranSharp-FontLicense.txt` still carried a placeholder licence
  code (not a compliant redistribution basis). The theme now bundles **Vazir
  only** (five woff2 weights: 100/300/400/500/700, `Vazir-LICENSE.txt` ships
  beside them); `style.css` and `theme.json` request the Vazir stack, and
  `tests/Unit/ThemeFontBundleTest.php` + `ThemeDesignSystemTest.php` guard the
  face map, structural woff2 integrity, licence text and absence of a
  placeholder or non-Vazir family.
- **SEO (§8):** project-owned SEO exists in `wp-content/themes/bamero/functions.php`
  (`bamero_seo_head`, `bamero_meta_description`; meta description, Open Graph,
  JSON-LD encoded with `wp_json_encode` / escaped at output). Live production
  metadata, canonical URLs, sitemap and Search Console state remain `UNKNOWN`.
- **Theme inventory (§2 baseline counts):** now 14 templates, 2 parts
  (`header.html`, `footer.html`), 3 patterns (`404.php`, `no-results.php`,
  `no-search-results.php`), `style.css` 5,021 lines, `functions.php` 750 lines,
  18 POT strings. The "132 entries" count was the 2026-12-14 baseline.
- **Branch protection H-03 (§5), updated 2026-12-27:** GitHub API inspection
  confirms `main` requires all **7** contexts (`PHP syntax (php -l)`,
  `PHP_CodeSniffer (WordPress security sniffs)`, `PHPStan (level 6)`,
  `PHPUnit (unit + coverage)`, `Zibal sandbox smoke (request -> verify -> inquiry)`,
  `Composer dependency audit (composer audit)` and
  `JavaScript storefront UX tests (node --test)`), with `enforce_admins: true`,
  strict required checks, linear history, conversation resolution, and
  force-push / deletion disabled. Repository settings now allow squash merges
  only (`allow_squash_merge=true`, `allow_merge_commit=false`,
  `allow_rebase_merge=false`) and `delete_branch_on_merge=true`. Dependabot
  security updates are enabled, `vulnerability-alerts` returns HTTP 204, and
  secret scanning plus push protection remain enabled. Required approving reviews
  is `1` (applied 2026-12-27); because the sole collaborator is `mojimoji17`
  and GitHub forbids self-approval, further PRs by the current account need
  owner/second-reviewer approval. **Blocked/owner action:**
  `secret_scanning_non_provider_patterns` and
  `secret_scanning_validity_checks` remain `disabled` — REST PATCH accepts the
  request with 200 but does not change either value, scan-history returns 404
  "Advanced Security is disabled on this repository", and the repository
  settings UI exposes only secret scanning and push protection (no generic
  patterns/validity controls), consistent with GitHub Secret Protection plan
  gating. Enabling them needs an eligible paid plan or owner-approved
  compensating decision.
- **Repository exposure (resolved in PR #119):** the public `README.md` no
  longer contains the production IP/URL, deploy commit/date, server details or
  WordPress admin username. It points to `<your-site-url>` in
  `docs/RUNBOOK.md` §3; server access remains recorded on the server only.

### 9.2 Security-relevant changes in PR #117

- Removed the third-party Google Maps iframe from `footer.html` (external
  content and cookies) and replaced it with a local link card.
- Added a local `favicon.png` and `bamero_favicon_fallback()` to prevent an
  automatic `/favicon.ico` 404 when no Site Icon is configured.
- Fixed `bamero_persianize_result_count()` so it no longer alters HTML
  attributes (Interactivity API `data-wp-context` JSON) and only filters text.
- No new runtime dependency, outbound service, secret or production config was
  introduced. Workflows remain pinned to action SHAs with least privilege and
  manual dispatch only for `uiux-verify.yml` / `package-theme.yml`; no
  production/deploy workflow exists.
- Prior security gaps (M-06 reconciliation wiring, M-07 latency measurement,
  callback rate-limiter approximation, reverse-proxy trust, deployment
  hardening, DAST/SAST) are unchanged and remain open/UNKNOWN as listed in §5.

### 9.3 UI/UX real-theme verification status (T-047, confirmed on main in T-048/T-050, and deployed in T-051)

- **Confirmed on exact `main` after PR #119 switched fonts (T-050):**
  `c8c0bb6b67e93e81b64c3e70a7d5d3f2a40aeff1` with `UIUX Verify` run
  `52110142352` (both jobs success; artifact has 21 unique valid PNGs at
  1280px/390px; Lighthouse desktop 100/100/100/100 and mobile 84/100/100/100,
  Agentic Browsing 100) and push CI run `52110089131` (all 7 jobs success).
  Details in `docs/TEST-EVIDENCE.md` T-050; repository hardening is **T-049**.
- **Deployed to production and live-verified (T-051):** exact `main` `75fe0a8`
  was deployed to `/var/www/bamero` with theme/plugin hashes matching the repo,
  PHP 8.4 FPM reloaded, and live checks returned HTTP 200 for `/`, `/shop/`,
  `/cart/`, `/my-account/`, `/product-category/paint-coating/`,
  `/selection-guide/`, `/about-bamero/`; `/checkout/` redirected to `/cart/`
  with an empty cart. A Chromium matrix at 320/390/768/1280/1920px recorded
  zero console errors/page exceptions, zero document-level horizontal overflow,
  lazy images loading after scroll, Vazir fonts loaded, and one serious axe
  `aria-hidden-focus` violation on `.wc-block-mini-cart__drawer` (empty cart).
  Cart add/remove via the Store API left order count at 0; checkout with an
  item was rendered but not submitted. `/wp-sitemap.xml` returned 200 with
  pages/products/product_cat sub-sitemaps, while `/sitemap_index.xml` returned
  404 despite Rank Math's sitemap module being on. `/shop/` repeated at ~5.1s
  after a ~15.3s first load; `/home` ~2.5–4.7s. Cold CDP metrics for `/` at
  320px: TTFB 29ms, LCP 744ms, load 853ms, 286KB. No production Lighthouse
  run (not installed), no order/payment/SMS, and no backup/restore drill.
- **Confirmed on exact `main` after PR #117 (T-048):**
  `031aeab61e2a89ed2feb2dfdda6c7616ffe35437` with `UIUX Verify` run
  `52104129238` and CI push run `52104102545` (both success; 21 unique
  screenshots, zero overflow/runtime errors, add-to-cart desktop/mobile,
  Lighthouse home desktop 100/100/100/100 and mobile 84/100/100/100). Details
  in `docs/TEST-EVIDENCE.md` T-048.
- **PASS (automated, temp WP 7.2 / WooCommerce 11.4.1 / PHP 8.2.37 runtime in
  T-048 with real `bamero` theme):** 21 unique screenshots, 21/21 routes
  `themeBamero=true`, zero horizontal-overflow offenders at 1280px and 390px,
  zero page/console/HTTP errors, real add-to-cart on desktop and mobile
  reflected in Store API and cart/checkout, Lighthouse home desktop
  100/100/100/100 and mobile 84/100/100/100. T-050 confirms the same workflow
  remains green after the Vazir-only switch; its full textual Playwright log
  was not re-read because GitHub log download timed out (artifact and job
  success observed).
- **Fixed UI defects:** desktop header overflow 1280–1439px, checkout hidden
  `address_2` width, result-count JSON corruption, footer phone accessible
  name, external map iframe, favicon 404 fallback, unused logo masters removed,
  empty-state patterns enriched (thresholds unchanged).
- **UNKNOWN / owner actions:** human visual inspection of the 21 screenshots;
  manual keyboard/screen-reader/touch/200% zoom and assistive-tech checks;
  checkout with a payment method, order confirmation, real Zibal and
  Melipayamak/OTP flows; backup/restore drill; production Lighthouse and full
  caching/tuning; Search Console; real catalogue unit-price / coverage data;
  the open `aria-hidden-focus` mini-cart finding and the `/sitemap_index.xml`
  404 routing finding. Repository hardening is tracked above: generic
  secret-scanning patterns and validity checks remain disabled without an
  eligible Secret Protection plan; required approving reviews = 1 is applied
  (see the 2026-12-27 addendum in §9), and the sole collaborator/owner must
  review future PRs because GitHub forbids self-approval. Automated Lighthouse
  100 accessibility is not a WCAG 2.2 AA certification. Production deployment
  occurred on 2026-12-27 at `75fe0a8` with the T-051 evidence above; no order,
  payment or SMS was placed, and the database was not changed.
