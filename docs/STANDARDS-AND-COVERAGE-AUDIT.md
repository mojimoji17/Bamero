# Bamero UI/UX and Security Standards Audit

Audit date: 2026-12-14
Repository: `mojimoji17/Bamero`
Audited baseline: `304c9e0c314fb791abe76b2dc5a93a9668e15390` (main)
Scope: tracked repository source, theme templates, plugin code, CI configuration, project rules, release gates, and recorded test evidence.

> This is a source/configuration audit, not a penetration test, legal certification, or proof of production security. Runtime-dependent controls remain UNKNOWN until a controlled staging environment is available and the relevant evidence is captured.

## 1. Standards baseline

| Area | Reference baseline | How it applies to Bamero |
|---|---|---|
| Application security verification | OWASP ASVS 5.0.0 as a security reference for selecting relevant checks; no blanket Level 2 certification target | Convert applicable requirements into verifiable controls and tests; mark requirements N/A only with a reason |
| Common web risks | OWASP Top 10:2025 | Use as risk taxonomy, not as a substitute for ASVS verification |
| Accessibility | WCAG 2.2 Level AA | Keyboard operation, focus visibility, contrast, semantics, labels, errors, target size, reflow, zoom, reduced motion |
| WordPress security | WordPress Common APIs Security Handbook | Validate/sanitize input, escape output at the point of output, capability checks, nonce verification for state-changing requests, use core APIs |
| WooCommerce data integrity | Official HPOS and extension compatibility guidance | WooCommerce CRUD for orders, HPOS declaration, test Cart/Checkout Blocks and HPOS against supported runtime versions |
| Theme architecture | WordPress Theme Handbook; block theme + child theme | Keep parent/child separation, native templates/parts/patterns, theme.json design tokens, update-safe customization |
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

- Global shell: header, footer, theme.json, parent theme, child theme.
- Storefront: front page, product archive, product search results, single product.
- Commerce: cart, checkout, account, order confirmation.
- Content: page, archive, index, search, single.
- Recovery/empty states: 404, no-results, no-search-results patterns.

The theme is a native WordPress Block Theme with a child theme. WooCommerce Cart and Checkout Blocks are used. The existing theme contains Persian copy, a bundled Vazirmatn variable font, a documented brand palette, RTL-oriented styles, and a visual polish layer. The custom Zibal gateway is registered for WooCommerce Blocks. ADR-005 approves SMS OTP through Melipayamak only. A candidate `wp-content/plugins/bamero-auth/` plugin with deterministic unit tests exists in the release-finalization branch; it is not merged/deployed and live provider/staging verification remains `UNKNOWN`.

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
| ADR-005 authentication | SMS-only through Melipayamak is approved; candidate `bamero-auth` exists in the release-finalization branch with deterministic stub-based tests | Verify the phone OTP flow on a staging WordPress/WooCommerce runtime. Provider account, sender/pattern, credentials, browser/device checks and owner UAT are still needed | PENDING STAGING / OWNER APPROVAL |
| M-06 payment reconciliation | Inquiry code exists but no scheduled reconciliation job is wired | Requires an approved payment-state transition policy, duplicate/concurrency handling, HPOS runtime tests, operational alerting, and owner approval because it changes payment/order behavior | BLOCKED: owner approval |
| M-07 payment latency | cURL timeout is 30 seconds; checkout P95 target is below 3 seconds but not instrumented | Measure real staging latency first; decide timeout/retry/async strategy with Zibal behavior and customer messaging. Do not arbitrarily lower timeout or retry payment requests | OPEN: measurement/product decision |
| Callback rate limiter | WordPress transient counter is approximate under concurrency | If exact enforcement is required, design an atomic shared-store limiter compatible with the deployment cache/database; test parallel requests. Do not trust arbitrary X-Forwarded-For values | OPEN: infrastructure/runtime decision |
| Reverse proxy/CDN | Trusted proxy topology is unknown | Document the actual proxy chain and trusted proxy IPs before using forwarded client IP headers | UNKNOWN |
| Main branch protections (H-03) | Repository documentation says required checks/reviews are not configured. Direct branch-protection API inspection was denied by the current GitHub integration; no claim of current state is made from that failed read | Repository owner must configure required CI checks, required approving review, stale approval dismissal, conversation resolution, and restricted force-push/deletion on main | OWNER ACTION |
| Historical review bypass (H-04) | Release record documents a payment-code merge through a differently titled PR with zero reviews | Preserve the incident record; enforce review rules going forward. Historical commits cannot be retroactively made reviewed | HISTORICAL / PROCESS |
| Deployment hardening | `DISALLOW_FILE_EDIT`, PHP execution blocking in uploads, verified backup/restore, Zibal merchant IP restriction are not verifiable from repository source | Verify in the real host/runtime with evidence and restore drill | UNKNOWN |
| Staging integration | No verified staging WordPress + WooCommerce runtime is available for this audit | Provision a controlled environment with representative plugins, HPOS and Checkout Blocks | BLOCKS runtime acceptance |
| Security automation | Current CI includes PHPCS, PHPStan and Composer audit; no dedicated CodeQL/SAST or authenticated DAST workflow was found in the inspected workflow tree | Add a scanner only after workflow permissions, supported PHP analysis, alert triage, and false-positive handling are defined | OPEN |
| Secrets / supply chain | Composer audit is present; no claim is made that repository secret scanning or all GitHub repository security settings are enabled | Verify GitHub secret scanning/push protection and Dependabot alert settings at repository level | UNKNOWN |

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
- A source scan found no project-owned SEO meta description, canonical, Open Graph, or JSON-LD implementation under `wp-content/`; WordPress/WooCommerce core or a site plugin may add these at runtime, so the live page output is UNKNOWN.
- GEO: Google Search Central currently says there is no special markup required for generative search; clear useful product content and ordinary search accessibility remain the practical baseline. Source reference: https://developers.google.com/search/docs/fundamentals/ai-optimization-guide
- SEO still needs live checks for unique titles/descriptions, indexability, canonical URLs, sitemap, robots directives, product structured data, and Search Console. Reference: https://developers.google.com/search/docs/fundamentals/seo-starter-guide
- Current repository checks pass. Live deployment readiness, actual SEO/GEO output, staging checkout, auth delivery, host hardening and restore remain unverified because no staging URL or host access is configured here.
