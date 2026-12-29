# Bamero Theme — UI/UX Audit and Redesign Record

Last updated: 2026-12-29
Status: comprehensive security / accessibility / Persian RTL / responsive /
performance / regression audit (2026-12-29) completed on branch
`audit/security-uiux-20261229` from `main` `8d19130`; safe fixes are proposed
in focused PRs #129 (`bf0dd9c`), #130 (`be8cd1b`), #131 (`f82db6f`) and #133
(`b1c966a`, three live-verified RTL/contrast defects), none merged or deployed
by this audit. See §9 and `docs/TEST-EVIDENCE.md` **T-054**/**T-055**.
Earlier status: PR #127 (`fix(theme): neutralise catalogue hidden-heading block gap`)
squash-merged to `main` as `1f6a14c`, after the theme/design-system PRs #124
`3ad36ea` (single theme/stylesheet), #125 `920fb66` (single token source,
zero inline styles) and #126 `d32b2a6` (single landmarks, catalogue heading
order). Exact-main verification after PR #127 is recorded in
`docs/TEST-EVIDENCE.md` **T-053** (UIUX run `52422958525`, CI push run
`52422945397`); the fix-forward PR #127 confirmed the +24px gap regression
from #126 is gone (`shots_shop.png`/`shots_search.png` back to 1670px,
`shots_shop-mobile.png` to 2103px, byte-identical to #125 for shop/shop-mobile).
Production is deployed at `main` `146f52e` (PR #123) with live verification in
**T-052**; the UI redesign PRs #124–#127 are **not yet deployed** pending a
separate owner decision (D8). Earlier evidence: **T-051** production deploy
`75fe0a8`, **T-050** exact-main after PR #119, **T-049** repository
hardening, **T-048**/**T-047** earlier real-theme runs. No production
database, payment or authentication change was made; T-052 read-only checks
created no orders, payments or SMS.

Evidence companion: `docs/TEST-EVIDENCE.md` **T-049**, **T-050**, **T-051**,
**T-052**, **T-053**, **T-054**, **T-055**, `docs/RELEASE-GATES.md`,
`docs/STANDARDS-AND-COVERAGE-AUDIT.md`.

## 1. Current state

- **Theme:** native WordPress block theme `bamero`; no child theme (ADR-003 amended 2026-12-28).
  - Templates: **14** (`404`, `archive`, `archive-product`, `front-page`,
    `index`, `order-confirmation`, `page`, `page-cart`, `page-checkout`,
    `page-my-account`, `product-search-results`, `search`, `single`,
    `single-product`).
  - Parts: **2** (`header.html`, `footer.html`).
  - Patterns: **3** (`404.php`, `no-results.php`, `no-search-results.php`).
  - Styles: exactly one project stylesheet, `wp-content/themes/bamero/style.css` (**5,093 lines** at #133; **5,101** combined with #130's token rules), plus `theme.json` v2 design tokens; the former inactive child theme and its stylesheet were removed with the ADR-003 amendment. Token contract: §8.
  - Logic: `functions.php` (**750 lines**), `inc/ThemeMetadata.php`.
  - JS: `assets/js/bamero-commerce-ux.js` (storefront UX).
  - Translation: `languages/bamero.pot` (**18 strings** after the empty-state
    enrichment; regenerated with `php bin/make-pot.php`).
- **Fonts:** only the licensed **Vazir** family is bundled — five locally
  shipped woff2 weights (100/300/400/500/700) with `Vazir-LICENSE.txt` beside
  them. `style.css` requests `Vazir, Tahoma, system-ui, -apple-system,
  sans-serif`, `theme.json` declares the same single family, and
  `ThemeFontBundleTest` pins every shipped face to its file. The proprietary
  **IranSharp** subset (3 weights) was removed on 2026-12-27 together with
  `IranSharp-FontLicense.txt` (its placeholder licence code `(.....)` made
  redistribution non-compliant) and its `tools/subset-iransharp.sh` /
  `tools/verify-iransharp-subset.py` helpers; a guard rejects any non-Vazir
  face or placeholder licence text. Earlier screenshots (T-047/T-048) were
  captured while IranSharp was primary; T-050 re-verified the Vazir-only theme
  on exact `main` after PR #119 merged (21 unique valid PNGs + Lighthouse);
  T-051 re-verified the deployed `75fe0a8` theme in a live Chromium matrix
  (Vazir fonts, lazy images, overflow, axe, live SEO metadata).
  An async preload of Vazir-Bold was reverted earlier (PR #96) because it
  produced CLS 0.118.
- **Design tokens:** centralized in `style.css` §1 (`:root` radii, borders,
  shadows, spacing, CTA gold, focus ring, easing, plus OKLCH mirror tokens and
  `color-mix(in oklch, …)` derivatives) and `theme.json` (8 color slugs, fluid
  font sizes, spacing scale, `contentSize` 1240px / `wideSize` 1360px).
- **Icons:** inline SVG in `footer.html` for phone/WhatsApp/Instagram/map.
  Footer contact chips use white (`var(--wp--preset--color--base)`) on
  `rgba(255, 255, 255, 0.14)` over the primary `#245B8A` footer: white on
  `rgb(67, 114, 154)` = **5.11:1** (hover 18% = 4.65:1), fixed in PR #133
  (AUD-20). The previous brand colours were below WCAG 2.2 SC 1.4.11
  non-text contrast 3:1 on the `rgb(44,91,127)` chip (Instagram `#E4405F`
  1.79:1, Google `#EA4335` 1.84:1, WhatsApp `#25D366` 3.64:1), and the later
  gold-ink/gold-chip override had regressed text contrast to ≈1.2:1
  (≈3.0:1 as deployed `146f52e`). `.bamero-footer-action` minimum height is
  2.75rem (44px) for WCAG 2.5.5 target size. Headings use `text-wrap: balance`;
  `.bamero-shop-results` uses container queries to reflow the product grid
  3 → 2 → 1 columns.

## 2. Defects fixed in PR #117

All found by auditing the live test workflow's DOM/HTTP/overflow output and
then re-verified on the exact PR head (`9499df9`):

| # | Defect (observed) | Fix | Evidence |
|---|---|---|---|
| 1 | Desktop header horizontally overflowed at 1280–1439px (`scrollWidth > viewport`) | Fit header layout at `max-width: 1439px`, remove duplicated header links/extra CTA, add `overflow-x: clip` on root | 1280px routes: `scrollWidth=1280`, `offenderCount=0` |
| 2 | Checkout hidden `address_2` input inflated page layout width | Clip `.wc-block-components-address-form__address_2-hidden-input` in place instead of letting it contribute width | `/checkout/` desktop + mobile `offenderCount=0` |
| 3 | `bamero_persianize_result_count()` Persianized digits inside HTML attributes, corrupting Interactivity API `data-wp-context` JSON escapes | Make it a text-only filter (attributes untouched) | Shop/search/product routes render with zero page/console errors; unit tests updated |
| 4 | Footer phone link `aria-label` did not contain its visible phone number (WCAG 2.5.3 label-in-name risk) | `aria-label` now `تماس تلفنی: ۰۹۱۳ ۴۲۹ ۲۳۲۹`, matching visible text | `footer.html` + unit guards |
| 5 | Third-party Google Maps iframe in footer loaded external content/cookies | Removed the iframe and replaced it with a local map link card | Footer DOM + external-request reduction; both viewports clean |
| 6 | Browser automatic `/favicon.ico` request 404'd when no Site Icon was set | Added local `assets/logo/favicon.png` (128×128) and `bamero_favicon_fallback()` hooked to `wp_head` when no site icon exists | `functions.php`; HTTP errors 0 in E2E |
| 7 | Large unused logo masters shipped in the theme | Deleted `assets/logo/bamero-logo.svg` (3,287,507 bytes) and `assets/logo/bamero-logo-master.png` (1,232,608 bytes); kept `og-image.png` and new `favicon.png` | Git tree; no 404s |
| 8 | `/category/qa-empty/` empty-state `main` was too thin (guard `mainLen > 40` failed at 31) | Enriched `patterns/no-results.php` and `patterns/no-search-results.php` with shop-guidance links and regenerated POT (18 strings); threshold was **not** lowered | `mainLen`: empty category 97, empty search 138; `ThemeBootstrapTest` updated |
| 9 | Verification workflow hung on the expanded route set with PHP's single-worker built-in server, logged an empty WooCommerce version, and skipped Lighthouse when screenshots failed | `PHP_CLI_SERVER_WORKERS=8`, `DISABLE_WP_CRON=true`, explicit WP/WC/PHP version logs, `if: always()` on both Lighthouse steps, 21-route coverage | Run `51977394369` green; T-047 |

## 3. Page coverage matrix (real theme, run `51977394369`)

Runtime: WordPress 7.2, WooCommerce 11.4.1, PHP 8.2.37, MySQL service, temp
WP install, `bamero` active (`themeBamero=true`), Coming Soon off. All rows had
zero page/console/HTTP errors, zero overflow offenders and `scrollWidth` equal
to the viewport width.

| Viewport | Route | HTTP | `mainLen` | Notes |
|---|---|---:|---:|---|
| 1280 | `/` | 200 | 1160 | Home |
| 1280 | `/?s=Sample&post_type=product` | 200 | 382 | Product search with results |
| 1280 | `/missing-page-qa-404/` | 404 | 116 | 404 pattern (expected status) |
| 1280 | `/qa-page/` | 200 | 48 | Page template |
| 1280 | `/qa-post/` | 200 | 79 | Single post |
| 1280 | `/category/qa-category/` | 200 | 66 | Category with post |
| 1280 | `/category/qa-empty/` | 200 | 97 | Empty category → `no-results` pattern |
| 1280 | `/?s=QA` | 200 | 132 | General search with results |
| 1280 | `/?s=zzzz-no-such-term-qa` | 200 | 138 | Empty search → `no-search-results` pattern |
| 1280 | `/shop/` | 200 | 348 | Product archive |
| 1280 | `/product/sample-product-a/` | 200 | 329 | Single product |
| 1280 | `/cart/` | 200 | 237 | Cart with product added via real button |
| 1280 | `/checkout/` | 200 | 4021 | Checkout with product in cart |
| 1280 | `/my-account/` | 200 | 130 | Logged-out account |
| 1280 | `/my-account/` | 200 | 277 | Logged-in admin dashboard |
| 390 | `/` | 200 | 1160 | Home mobile |
| 390 | `/shop/` | 200 | 309 | Shop mobile |
| 390 | `/product/sample-product-a/` | 200 | 329 | Product mobile |
| 390 | `/cart/` | 200 | 196 | Cart mobile (product present) |
| 390 | `/checkout/` | 200 | 4049 | Checkout mobile (product present) |
| 390 | `/my-account/` | 200 | 130 | Account mobile |

Add-to-cart flow (real click on the product page's
`.single_add_to_cart_button`): desktop `addedNotice=true`,
`cartApiStatus=200`, `cartItems=["Sample Product A"]`; mobile `status=200`,
`items=["Sample Product A"]`. Screenshots: 21 unique PNG files
(`shots_*.png`), desktop 1280px wide, mobile 390px wide.

## 4. Real-theme verification evidence

- **Workflow run:** https://github.com/mojimoji17/Bamero/actions/runs/51977394369
  (commit `9499df958cf63757d99d595f190109dbc5f6c557`, PR #117 head).
  Post-merge exact-main run: https://github.com/mojimoji17/Bamero/actions/runs/52104129238
  on `main` at `031aeab61e2a89ed2feb2dfdda6c7616ffe35437` (T-048) — same green
  assertions (21 screenshots, zero overflow, zero runtime errors, add-to-cart
  desktop/mobile, desktop Lighthouse 100/100/100/100, mobile 84/100/100/100;
  mobile TBT 10ms, render-blocking ≈ 2,050ms; minor content-dependent values
  such as checkout `mainLen` 3836 differ from T-047). Artifacts from that run:
  `uiux-e2e-screenshots` (ID `17974445640`, 3,587,956 bytes) and
  `uiux-e2e-lighthouse` (ID `17973029916`, 311,990 bytes).
- **Artifacts (T-047):** `uiux-e2e-screenshots` (ID `17923476812`, 3,601,585 bytes,
  21 PNGs) and `uiux-e2e-lighthouse` (ID `17923147882`, 296,964 bytes; desktop
  + mobile JSON and logs). Artifacts are subject to GitHub retention; they are
  uploaded, not committed to the repository.
- **Lighthouse (home page on the temp runtime, real `bamero` theme):**

  | Form factor | Perf | A11y | Best practices | SEO | FCP | LCP | TBT | CLS | Speed Index |
  |---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
  | Desktop | 100 | 100 | 100 | 100 | 0.7s | 0.7s | 0ms | 0.001 | 0.7s |
  | Mobile | 84 | 100 | 100 | 100 | 3.5s | 3.5s | 0ms | 0 | 3.5s |

  Agentic Browsing category scored 100 on both. Total byte weight was 913 KiB;
  unused CSS ≈ 246 KiB (desktop) / 244 KiB (mobile); unused JS ≈ 53 KiB;
  render-blocking ≈ 370ms desktop / 2,130ms mobile; server response 80ms.
  **Caveat:** measured against PHP's built-in test server with no page cache,
  CDN or object cache, on one route only. It is repeatable CI evidence, not a
  production performance claim and not directly comparable to earlier
  production PSI numbers.
- **CI on the same PR head:** run
  https://github.com/mojimoji17/Bamero/actions/runs/51977399705 — all 7 jobs
  green (PHP syntax, PHPCS, PHPStan L6, PHPUnit + coverage, JS storefront UX
  tests, Zibal sandbox smoke, Composer dependency audit). Post-merge CI on
  `main` (`031aeab`): run `52104102545` succeeded.
- **Local gates on `9499df9`:** PHPUnit `Tests: 425, Assertions: 5094,
  Skipped: 1` (documented skip in `CheckoutLockTest` when
  `MelipayamakProvider` is loaded); PHPCS exit 0; PHPStan `[OK] No errors`;
  `php -l` on 90 PHP files exit 0; `node --test
  tests/js/bamero-commerce-ux.test.mjs` 6 pass / 0 fail;
  `tools/verify-iransharp-subset.py` PASS; `php bin/make-pot.php` writes 18
  strings; `git diff --check` exit 0.

## 5. CSS debt (documented, deliberately not blindly refactored)

Measured on 2026-12-29 after PRs #124–#127: `style.css` is **5,077 lines**
with **668 rule blocks** across **497 unique selector strings**; **91**
selectors are declared more than once (171 extra declarations). Additive fixes
in the audit branches take it to **5,093 lines / 694 raw `{` blocks** on #133
(**5,101 / 696** combined with #130's mini-cart token rules); `@media`,
`!important` and `rgba()` counts are unchanged. PR #125
removed all same-context exact duplicate selector+body pairs: **0 remain**.
Three identical-body duplicates still exist across different `@media`
contexts:

- `.bamero-brand-kicker` `display: none` at `max-width: 1279px` and
  `max-width: 1439px`
- `.bamero-product-card .wp-block-woocommerce-product-button`
  `margin: auto 0.65rem 0.65rem` at `max-width: 700px` and `max-width: 781px`
- `.bamero-hero-actions .wp-block-button` `flex: 1 1 100%` at
  `max-width: 480px` and `max-width: 781px`

There are 23 `@media` blocks across 15 distinct queries (`max-width: 781px`
appears 4 times, `min-width: 1024px` 3 times), 69 `!important` declarations
and 123 `rgba()` occurrences. This is real maintenance debt for a future
dedicated CSS cleanup PR with screenshot comparison; it was left intact here
to avoid visual regressions in an audit whose verification is structural +
screenshots rather than pixel-diff. Recommendations: consolidate breakpoints,
delete the exact duplicate rules, and add visual regression tooling before
larger refactors.

## 6. Repeatable verification commands

- Manual real-theme workflow (temp WordPress + WooCommerce + MySQL, Playwright,
  Lighthouse, artifacts; `workflow_dispatch` only):
  `.github/workflows/uiux-verify.yml`
  - Trigger: `gh workflow run uiux-verify.yml --ref <branch-or-main>`
  - Screenshots artifact: `uiux-e2e-screenshots`; Lighthouse: `uiux-e2e-lighthouse`.
- Local independent runner (no cloud): `bash tools/uiux-verify.sh` (requires
  local PHP/WP/Chrome/tooling; this phone environment lacks WP-CLI/MySQL/Chrome,
  so the cloud workflow is the executable path).
- Unit/static: `php vendor/bin/phpunit --testsuite unit`;
  `php vendor/bin/phpcs -q`; `php vendor/bin/phpstan analyse --no-progress
  --memory-limit=1G`; `node --test tests/js/bamero-commerce-ux.test.mjs`;
  `git diff --check`.
- POT: `php bin/make-pot.php`; font guard:
  `php vendor/bin/phpunit --filter ThemeFontBundleTest`.

## 7. Known limitations, UNKNOWNs and owner actions

- **Mini-cart drawer keyboard containment — defect confirmed and fixed in the
  `fix/mini-cart-drawer-inert` PR (2026-12-28):** WooCommerce Blocks 11.3.2
  renders `.wc-block-mini-cart__drawer` in the DOM on every page. Closed, it
  sits off-canvas with `aria-hidden="true"` but only `pointer-events: none`,
  so its links stay in the sequential focus order. Reproduced live
  (Chromium 156 CDP against `https://bamero.ir/shop/` at 390px): tabbing from
  the last footer focusable moves focus into the closed drawer
  (`inDrawer: true` while `aria-hidden="true"`); axe 4.10.2 reports the
  serious `aria-hidden-focus` violation. A `visibility: hidden` rule was
  rejected because it would skip the drawer's 0.3s transform slide-out (and
  replacing `transition` would break WooCommerce's own transform transition).
  The fix mirrors `aria-hidden` to the standard `inert` property from
  `assets/js/bamero-a11y.js` (enqueued sitewide in the footer), keeping the
  animation and removing the closed subtree from tab order and the
  accessibility tree. Verified on the live DOM by injecting the shipped
  script: axe `aria-hidden-focus` 1 → 0 violations; Tab from the last
  footer focusable skips the drawer; opening the drawer drops `inert` and
  moves focus inside; closing restores it. Unit coverage:
  `tests/js/bamero-a11y.test.mjs` (4 tests) and
  `ThemeBootstrapTest::test_a11y_script_is_enqueued_sitewide_in_the_footer()`.
  Upstream cause remains in WooCommerce Blocks 11.3.2; if the store upgrades
  WooCommerce and upstream fixes the drawer, this shim can be removed.
- **Visual pixel review is UNKNOWN:** the agent produced and structurally
  checked 21 screenshots but cannot view images; the owner should inspect the
  artifacts and approve the visual design.
- **Manual accessibility/device checks remain UNKNOWN:** T-051 executed an
  automated Chromium matrix at 320/390/768/1280/1920px (console/page errors,
  document overflow, lazy images, fonts, axe) but not keyboard-only traversal,
  screen-reader sampling, 200% zoom, physical touch targets or assistive-tech
  verification. Automated axe/Lighthouse a11y is not a WCAG 2.2 AA conformance
  certificate.
- **Commerce paths not executed end-to-end:** T-051 added/removed a cart item
  via the WooCommerce Store API and loaded checkout with an item and with an
  empty cart (empty cart redirects to `/cart/`), but no payment method was
  configured and no order/payment was submitted; order confirmation, real
  Zibal checkout/callback/inquiry, Melipayamak SMS OTP, account
  registration/login, and real customer data remain UNKNOWN.
- **Data-dependent features:** unit-price/coverage fields remain disabled for
  real products until the owner supplies real package/coverage/source data
  (`docs/RELEASE-GATES.md`).
- **Production/staging host performance and SEO are partially verified (T-051):**
  live HTTP 200s, valid TLS/HSTS/HTTP2, core sitemap 200 with three
  sub-sitemaps, live meta/OG/JSON-LD on the home page, and cold CDP metrics
  for `/` at 320px (TTFB 29ms, LCP 744ms, load 853ms, 286KB) were measured.
  `/sitemap_index.xml` still returns 404 despite Rank Math's sitemap module
  being on (owner/ops action), `/shop/` repeats at ~5.1s after a ~15.3s first
  load and `/home` at ~2.5–4.7s, and no production Lighthouse run was possible
  (not installed; CDP metrics only). Staging, full caching/tuning and Search
  Console state remain unverified.
- **Font license:** resolved on 2026-12-27 by removing the proprietary
  IranSharp font, its placeholder licence file and its tooling; the only
  bundled family is Vazir with its `Vazir-LICENSE.txt` and automated guards.
- **Repository/process hardening (2026-12-27):** the README production
  IP/URL/admin username were removed; Dependabot security updates and
  vulnerability alerts are enabled; `main` allows squash merges only, deletes
  branches on merge, and requires all seven CI contexts with strict checks,
  linear history, conversation resolution, admins enforced, and force-push /
  deletion blocked. Required approving reviews was 0 at PR #120 time and is
  now `1` (applied 2026-12-27); GitHub still forbids self-approval, so the
  sole collaborator/owner must review future PRs. Secret scanning and
  push protection are enabled; non-provider (generic) patterns and validity
  checks remain disabled — the REST PATCH returns 200 without changing state
  and the repository UI shows no controls for them, matching GitHub's paid
  Secret Protection requirements. The owner must enable them on an eligible
  plan/UI or record a compensating decision.
- **Mini-cart drawer a11y finding (T-051) — fixed in PR #123 / live-verified
  in T-052:** the closed drawer previously stayed focusable inside
  `aria-hidden="true"` (axe `aria-hidden-focus`). `bamero-a11y.js` now mirrors
  `aria-hidden` to `inert`; on the deployed `146f52e` at 390×844 (home and
  shop) the closed drawer reports `aria-hidden="true"` + `inert=true`, axe
  `aria-hidden-focus` reports 0 violations, Tab skips the drawer, opening
  drops `inert` and moves focus inside, Escape restores it, and console errors
  stay empty. Upstream cause remains in WooCommerce Blocks 11.3.2; the shim
  can be removed if an upstream release fixes the drawer.
- **Residual live axe findings in T-052 (fixed on `main`, awaiting deploy):**
  the full axe scan on the deployed `146f52e` still reports five landmark
  violations on home/shop and `heading-order:1` on shop; PRs #126/#127 fix
  them on `main` `1f6a14c`, and live re-verification is UNKNOWN until a
  separately authorized deployment (D8).
- **Open SEO routing finding (T-051):** `/sitemap_index.xml` returns 404 while
  Rank Math's sitemap module is enabled; `/wp-sitemap.xml` returns 200 with
  pages/products/product_cat sub-sitemaps. Verify Rank Math's rewrite/sitemap
  routing or add a canonical redirect; the core sitemap remains valid.
- **CSS debt** described in §5 remains for a dedicated follow-up.

## 8. Single CSS/design-system contract (2026-12-28)

The project ships **one theme** (`bamero`) and **one project stylesheet**
(`wp-content/themes/bamero/style.css`); there is no child theme (ADR-003,
amended 2026-12-28). `theme.json` is the only source for global palette,
fluid type scale, spacing presets and the licensed font faces; `style.css`
consumes those presets and its own semantic tokens.

### 8.1 Token layers

| Layer | Tokens | Source of truth | Use |
|---|---|---|---|
| Global presets | `--wp--preset--color--{base,surface,contrast,primary,secondary,accent,success,error}`, `--wp--preset--font-size--*`, `--wp--preset--spacing--*`, `--wp--preset--font-family--system-rtl` | `theme.json` (v2) | Palette, fluid type, spacing, Vazir family |
| Semantic shell | `--bamero-radius-*`, `--bamero-border*`, `--bamero-shadow-*`, `--bamero-focus-ring`, `--bamero-transition-*`, `--bamero-ease-out`, `--bamero-gutter`, `--bamero-header-height` | single top-level `:root` in `style.css` | Cards, controls, focus, motion |
| Commerce | `--bamero-cta`, `--bamero-cta-hover`, `--bamero-cta-active`, `--bamero-shadow-cta`, `--bamero-gold-ink`, `--bamero-gold-ornament` | single top-level `:root` in `style.css` | Gold CTA fill (`#C9A227`, 6.15:1 with charcoal), dark gold ink for light-surface text (`#8A5A00`, 5.93:1 on white), decorative ornament only |
| Surfaces | `--bamero-surface-warm`, `--bamero-surface-warm-strong`, `--bamero-surface-neutral`, `--bamero-card-border` | single top-level `:root` in `style.css` | Card stages and warm/neutral gradient stops |
| Illustrative only | `--bamero-swatch-1` … `--bamero-swatch-8` | single top-level `:root` in `style.css` | Decorative `.bamero-swatch-grid` paint chips; never UI text, links, controls or status |

Rules enforced by `tests/Unit/ThemeDesignSystemTest.php`:

- every hex colour literal in `style.css` must be inside the single top-level
  `:root` block (comments stripped); rules reference tokens with `var()`;
- no hex fallback inside `var(--token, #hex)` and no `var(--bamero-*)`
  reference to an undefined token;
- templates, parts and patterns carry **no** `style=` inline attributes and no
  block-attribute `style` objects (the only allowed object is WooCommerce's
  product-image `"style":{"dimensions":{"aspectRatio":"1"}}`, which renders a
  wrapper class, not an inline style);
- the 24%/76% shop columns, 54% product-gallery column, spacing presets on the
  404/single templates and the eight inline swatch colours were replaced by
  classes and tokens (`.bamero-shop-layout`, `.bamero-pdp`, `.bamero-page-spacing`,
  `.bamero-post-terms`, `.bamero-post-navigation`, `.bamero-swatch-grid
  span:nth-child(n)`).

### 8.2 Dec-2026 baseline referenced

- **WCAG 2.2 AA** (W3C): all 2.2 new success criteria are part of the target,
  including 2.4.11 Focus Not Obscured, 2.5.7 Dragging Movements, 2.5.8 Target
  Size (Minimum), 3.3.7 Redundant Entry and 3.3.8 Accessible Authentication;
  text pairs stay ≥ 4.5:1, control boundaries ≥ 3:1, focus outline uses
  primary `#245B8A` (7.15:1 on white).
  <https://www.w3.org/WAI/standards-guidelines/wcag/new-in-22/>
- **Core Web Vitals** (web.dev): LCP ≤ 2.5 s, INP ≤ 200 ms, CLS ≤ 0.1 at the
  75th percentile of field data; lab/Lighthouse numbers are diagnostics, not a
  field pass. <https://web.dev/articles/vitals>
- **Baseline 2026** (web.dev): target the Baseline 2026 browser set for modern
  CSS (Grid, container queries, `:focus-visible`, logical properties,
  `text-wrap: balance/pretty`, `color-mix()`); no IE/legacy-engine fallbacks.
  <https://web.dev/baseline> and <https://web.dev/baseline/2026>
- **Typography:** Vazir v16.1.0 (licensed, bundled, five static weights
  100/300/400/500/700) remains the single family until the owner decides on
  the proposed Vazirmatn migration (D4, still open). Vazirmatn reference:
  <https://github.com/rastikerdar/vazirmatn>
- **Marketplace benchmarks:** Torob <https://torob.com/> and Basalam
  <https://basalam.com/> were inspected for RTL/A11y conventions only; no
  paint/coating specialist benchmark could be fetched (search unavailable), so
  specialist competitor claims remain UNKNOWN.

### 8.3 Still open CSS debt

This pass removed raw hex colours outside the token block, undefined-token
fallbacks, duplicate `:root` palette blocks, one exact duplicate hover rule and
all inline markup styles. It deliberately did **not** rewrite the full cascade
(duplicate selector blocks across the 0.7/0.8 layers, 23 `@media` blocks,
`!important` count, rgba literals and the appended layer order): that requires
the owner-approved visual baseline and pixel/screenshot comparison first
(§7). Until then the stylesheet stays one file with one token source rather
than a speculative rewrite.

### 8.4 Landmark and heading-order fixes (2026-12-28)

Axe on the live deployment (T-051 evidence and a read-only Chromium 156 CDP
re-check of `https://bamero.ir/` and `https://bamero.ir/shop/` on 2026-12-28)
reported:

- `landmark-banner-is-top-level:1`, `landmark-contentinfo-is-top-level:1`,
  `landmark-no-duplicate-banner:1`, `landmark-no-duplicate-contentinfo:1` and
  `landmark-unique:2` on every page: the template-part wrapper rendered
  `<header class="wp-block-template-part">` / `<footer …>` and the part files
  added a second `<header class="bamero-site-header">` / `<footer …>` inside
  it (confirmed in the rendered DOM: two nested banner landmarks and two
  nested contentinfo landmarks).
- `heading-order:1` on `/shop/` at 390px: the sidebar's `h2` is
  `display:none` below 1024px, so the visible sequence jumped from the `h1`
  page title straight to `h3` product-card titles.

Fixes in this change:

- `parts/header.html` and `parts/footer.html` now use neutral `div` groups;
  the landmark is supplied once by the template-part wrapper, and every
  template declares `"tagName":"header"` / `"tagName":"footer"` explicitly.
- `archive-product.html` and `product-search-results.html` render an
  `h2.screen-reader-text` «محصولات» inside `.bamero-shop-results` before the
  toolbar/product collection, so the heading sequence is `h1 → h2 → h3` on
  mobile, tablet and desktop.
- **Correction (fix-forward after #126):** the first #126 pass claimed the
  visible layout was unchanged, but the clipped `h2` remained a flow child, so
  core's `* + *` block gap (`--wp--style--block-gap: 24px`) gave the toolbar
  `margin-top: 24px`. Reproduced on `https://bamero.ir/shop/` by DOM injection
  (toolbar top 354 → 378px with the heading first) and visible in the #126
  screenshots (`shots_shop.png` / `shots_search.png` 1670 → 1694px,
  `shots_shop-mobile.png` 2103 → 2127px). `style.css` now pins
  `.bamero-shop-results > .screen-reader-text + .bamero-shop-toolbar {
  margin-block-start: 0; }`, and DOM injection with the heading placed after
  the toolbar confirmed zero layout shift at 1280px and 390px with
  `heading-order` cleared.
- `ThemeDesignSystemTest` guards the part root groups, explicit template-part
  tag names, the results heading position and the block-gap neutraliser.
- Exact-main `UIUX Verify` run `52422958525` (T-053) confirmed the restored
  heights: `shots_shop.png`/`shots_search.png` 1670px and
  `shots_shop-mobile.png` 2103px (shop pixels byte-identical to #125).

Live axe re-verification after deployment is still UNKNOWN until this change
is deployed with separate owner authorization; no production files were
changed by this work.

## 9. Comprehensive audit — security, accessibility, RTL, responsive, performance, regression (2026-12-29)

### 9.1 Scope, baseline and method

- **Audit branch:** `audit/security-uiux-20261229` created from `main`
  `8d19130` (docs PR #128). An existing code baseline is `main` `1f6a14c`
  (PR #127) plus docs #128; production stays at `main` `146f52e` (PR #123)
  and is **not** deployed or modified by this audit (D8).
- **Standards targeted:** OWASP ASVS 5.0.0 and OWASP Top 10:2025, WCAG 2.2 AA,
  W3C Persian/RTL and bidi guidance, responsive widths
  320/360/390/414/768/1024/1280/1440px, Core Web Vitals lab vs field, CSS/JS
  engineering and visual regression against the 21-screenshot baseline.
- **Code/static review completed for:** all `bamero-auth` includes and
  `templates/form-login.php`; all `bamero-zibal` gateway/processor/client/
  adapter/rate-limiter/logger/blocks JS; `bamero-commerce` plugin includes;
  theme `functions.php` (774 lines), `ThemeMetadata.php`, all 14 templates,
  2 parts, 3 patterns, `theme.json`, both theme JS assets, `style.css` tokens/
  focus/responsive rules, and the related unit tests (`ThemeDesignSystemTest`,
  `StorefrontIntegrationTest`, `WcAuditLoggerTest`,
  `WooOrderGatewayAdapterTest`, `ThemeBootstrapTest`, `ThemeStructureTest`).
- **Environment:** local PHP `8.5.14`, PHPUnit `11.5.58`, Node `v26.15.1`;
  PHPCS/PHPStan from `vendor/bin`; no local WordPress/MySQL/Chromium stack, so
  runtime checks use GitHub `UIUX Verify` / CI and read-only production CDP.
  Local `composer --version` fails because the installed PHAR has a broken
  SHA512 signature; `vendor/bin` tools work. Production: VPS
  `176.97.218.185`, WordPress 7.2, WooCommerce 11.3.2, PHP 8.4.29, MariaDB
  11.8.9, HPOS enabled/sync false, orders 0/0, IRR, Zibal gateway disabled,
  no Melipayamak options, Chromium 156 CDP, Node 20.19.2.
- **No real orders, payments, SMS, customer data, production files, database
  or configuration were changed.** D3–D8 remain owner decisions; see §9.6.
  Searches (`websearch`) remained unavailable (`HTTP 402`), so competitor
  evidence is UNKNOWN except the previously inspected Torob/Basalam RTL
  conventions.

### 9.2 Findings register (P0–P3)

**No P0/P1 defect was proven in the audited scope.** This is not a proof of
absence. Every finding below has an ID, severity, status, evidence, impact,
reproduction, remediation/regression test and residual risk.

| ID | Sev | Status | Evidence | Impact & reproduction | Fix / regression test | Residual risk |
|---|---|---|---|---|---|---|
| **AUD-01** | P2 | **FIXED PR #129** (`bf0dd9c`) | `bamero-commerce/includes/StorefrontIntegration.php:182` emitted `aria-describedby=' . $note_id . '"` without the opening quote: `<input … aria-describedby=bamero-coverage-7-coverage-note" />`. | Parsed attribute value includes a stray quote, so the coverage input is not associated with its source note (AT does not announce the note). Reproduce: render `build_coverage_calculator_html()` or run the regression test on `8d19130`. | Quote the attribute; `StorefrontIntegrationTest::test_build_coverage_calculator_html_quotes_aria_describedby_and_matches_note_id` asserts quoted attribute, exact note-id match and no unquoted value. | Calculator renders only when a product has valid coverage/package/source metadata (currently none in production); live rendering with real metadata is UNKNOWN. |
| **AUD-02** | P3 | **FIXED PR #130** (`be8cd1b`) | `parts/header.html:31` mini-cart block carried `priceColor:#202832` and `iconColor:#245B8A`; fetched production HTML showed inline `style="color:#202832"` and SVG `fill="#245B8A"`. | Bypassed the single token source/theme.json palette and the "no inline styles in markup" contract; palette changes would not propagate. Existing guard only checked `style=`/`"style":`, not block hex attributes. | Remove both block attributes; `style.css` paints `.wc-block-mini-cart__amount` with `var(--wp--preset--color--contrast)` and `.wc-block-mini-cart__icon path` with `var(--wp--preset--color--primary)`. `ThemeDesignSystemTest` rejects raw hex in templates/parts/patterns and guards the two token rules. | Live rendering/visual parity after merging/deploying #130 is UNKNOWN locally; CI `UIUX Verify` and D5 human review cover it. |
| **AUD-03** | P3 | **FIXED PR #130** (`be8cd1b`) | `style.css` header `Version: 0.7.0` while the shipped luxury layer is 0.8.0; `bamero_enqueue_styles()` enqueues with the header version and `package-theme.yml` names the ZIP from it. `bin/make-pot.php` only matched `* Version:` docblocks, falling back to `0.1.0` in `bamero.pot`. | Deployments kept `?ver=0.7.0` (stale CSS cache-busting) and packaging produced `bamero-0.7.0.zip`; POT Project-Id-Version was wrong. Production RUNBOOK snapshot remains correctly `0.7.0` because `146f52e` is still deployed. | Bump header to `0.8.0`; guard ties it to the shipped 0.8.0 layer and POT Project-Id-Version to the header; fix the generator regex and regenerate the POT. | Production will report `0.7.0` until #130 is deployed with D8 authorization; RUNBOOK snapshot was deliberately not rewritten. |
| **AUD-04** | P3 | **FIXED PR #130** (`be8cd1b`) | `functions.php:769` `bamero_checkout_lock_notice()` text `هشدار بامرو: … قفل خرید الرسائل textes غیرفعال است…` mixed garbled Arabic/Latin fragments. | Admin-only (`manage_options`) notice was incoherent Persian when `bamero_is_auth_configured()` is false; could mislead operators about checkout lock state. | Replace with clear Persian warning; regenerate `languages/bamero.pot`; `ThemeDesignSystemTest::test_checkout_lock_admin_notice_contains_clear_persian_text` asserts the sentence and rejects the garbled fragments. | Only displayed to administrators when SMS auth is unconfigured; production currently has no Melipayamak options, so operators should configure auth before launch (see AUD-14). |
| **AUD-05** | P3 | **FIXED PR #131** (`f82db6f`) | `functions.php` `bamero_seo_head()` printed JSON-LD via `wp_json_encode()` with default flags; `<`/`>`/`&`/quotes/`<!--` stayed literal in the script data block. | Admin-controlled site name/title containing `<!--` could open an HTML comment inside `<script type="application/ld+json">`; PHP already escaped `/` so `</script>` became `<\/script>`, but script-context escaping was incomplete. Reproduction: hostile site name in `ThemeBootstrapTest`. | Add `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT`; update `wp_json_encode` stub to forward flags/depth; regression test asserts no raw `<!--`/`</script>`, `\u003C` present and exact JSON round-trip. | Requires admin/DB write, not untrusted visitor input; live WP rendering is UNKNOWN locally but the same function is exercised via `wp_head` stub. |
| **AUD-06** | P2 | **OPEN — owner approval required (D7)** | `bamero-zibal/includes/WooOrderGatewayAdapter.php:199` `save_track_id()` calls `$order->save()` and returns `true` unconditionally; no check of the return value or `get_last_save_error()`. | If the order meta write fails (e.g. DB error), the processor believes `trackId` was persisted; a retry can create a second gateway transaction for an order whose `trackId` is missing, risking reconciliation/idempotency loss. | Recommendation only (AGENTS §5 requires owner approval before payment-integration behavior changes): check the save result / `get_last_save_error()`, log/throw, and add a failing-save adapter test. | Not fixed in this audit; production Zibal is disabled and orders are 0/0, reducing immediate exposure, but this is a payment-integrity risk before enabling Zibal. |
| **AUD-07** | P3 | **OPEN — recommendation** | `bamero-zibal/includes/WcAuditLogger.php` forwards `$context` directly to `wc_get_logger()->log()` without redaction. Current call sites log `order_id`, `track_id`, `amount_rial`, `result`, `expected_rial` (no phone/PAN observed). | Future caller logging customer mobile/card data or secrets would write it to WooCommerce logs; no defense-in-depth masking and no `WcAuditLoggerTest` redaction assertion. | Recommendation: add a defensive redaction allow/deny list for sensitive keys and a unit test; no behavior change was made. | Current call sites are low-risk; future changes could regress without the guard. |
| **AUD-08** | P3 | **OPEN — owner decision (D7)** | `bamero-zibal/includes/ZibalGateway.php`: callback rate limit shares a per-order bucket (20/order/60s) across all clients (documented M-01 tradeoff). | An attacker can consume an order's callback budget with fake callbacks and delay legitimate callback completion by up to 60s (Zibal retries/verify later); not a payment theft path. | Recommendation only: evaluate per-order+IP keying or separate verified-source allowance; owner decides after staging/sandbox review. | Documented tradeoff remains until decided; no code changed. |
| **AUD-09** | P2/P3 | **OPEN — owner decision (D7)** | Known Zibal items M-06 inquiry not wired into reconciliation and M-07 30s timeout remain open in code/docs. | Lost callbacks or ambiguous network timeouts rely on manual reconciliation rather than automated inquiry; timeout can tie up a PHP worker up to 30s. | Recommendation only: owner specifies timeout/retry/inquiry reconciliation behavior and staging sandbox cases; no payment behavior changed here. | Open until D7 decision; production gateway disabled. |
| **AUD-10** | P2 | **DECIDED — core provider (D3, T-056)** | Production read-only check: `/sitemap_index.xml` returns 404 while Rank Math sitemap module is enabled; core `/wp-sitemap.xml` returns 200 with pages/products/product_cat sub-sitemaps. | Search engines may not discover the sitemap from the conventional Rank Math URL; two providers (Rank Math vs core) need one canonical owner. | Owner decision D3: choose one provider (keep core and disable Rank Math sitemap, or fix Rank Math routing/rewrite and canonical redirect), verify with HTTP status/robots and Search Console. No plugin/config change by this audit. | Crawl/index coverage UNKNOWN without Search Console access; core sitemap remains valid fallback. |
| **AUD-11** | P2 | **UNKNOWN — D6 ops** | Read-only backup inspection (T-055): `/root/backups/bamero-20261216-235252` passes `sha256sum -c SHA256SUMS.txt` for `db.sql` (572,553 bytes, 50 tables, dump dated 2026-12-16), `site-files.tar.gz` and `server-config.tar.gz`; tar listing is valid. The latest SQL found under `/root/backups` is dated 2026-12-20 (`db-before.sql`, 1,204,525 bytes), still before the 2026-12-27/28 deployments. No scheduled DB backup job, offsite copy, staging URL/access, monitoring alert channel, restore drill or Search Console access was found. | Cannot verify recovery point/objective, alerting or offsite durability; the latest full DB dump predates current production changes. Production changes beyond read-only checks are blocked by D8. | Audit-only: owner supplies staging/monitoring/offsite/backup-restore drill evidence; no infrastructure was invented. | Operational readiness remains UNKNOWN; local historical backups are not an offsite/restore-drill proof. |
| **AUD-12** | P3 | **BLOCKED — D4/D5** | Vazir v16.1.0 remains bundled with licence/guards; D4 Vazir→Vazirmatn migration is report-only. 21 CI screenshots are structurally verified (dimensions/hashes/no overflow/unique) but not human pixel-reviewed. | Font migration/browser matrix and visual baseline approval cannot be completed without owner authorization/access. | Report only: no font change made; owner reviews screenshot artifacts and decides D4/D5. | Visual pixel approval and cross-browser font rendering remain UNKNOWN. |
| **AUD-13** | P3 | **OPEN — documented debt** | `style.css` at `8d19130`: 5,077 lines, 693 raw `{` blocks (method: comments stripped, count all blocks including `@media` wrappers), 23 `@media` blocks across 15 distinct queries; 3 identical cross-`@media` rule pairs; 91 multi-declared selectors; 69 `!important`; 123 `rgba()`. After PR #130 + #133: 5,101 lines, 696 raw `{` blocks, `@media`/`!important`/`rgba()` counts unchanged (#133 alone: 5,093/694). | Duplicate media queries/layer order and `!important`/rgba literals increase maintenance risk; blind refactor could shift visuals. | No speculative rewrite; documented in §5 and here. Future dedicated cleanup requires visual regression tooling + owner baseline. | Debt persists; risk is maintainability, not a proven current visual defect. |
| **AUD-14** | P3 | **OPEN — owner configuration (D7)** | Production read-only state (T-051/T-052, RUNBOOK §): Zibal gateway disabled, no Melipayamak options/credentials, orders 0/0. | With auth not configured, the SMS checkout lock is intentionally inactive and the admin notice (now cleaned by #130) shows to admins; checkout/payment/SMS launch paths are not live-tested. | Owner configures Melipayamak/Zibal in approved staging then production with D7/D8 authorization; no secrets were requested or changed. | Expected pre-launch state, not a code defect; blocks live checkout/OTP audit. |
| **AUD-15** | INFO | **VERIFIED** | Read-only production CDP matrix, Chromium 156 at 320/360/390/414/768/1024/1280/1440px × `/`, `/shop/`, `/cart/`, `/my-account/`, `/selection-guide/` (40 rows, T-054, deployed `146f52e`). | All 40 HTTP 200; `docOverflow=false`, visible overflow offenders 0, `dir=rtl`, exactly 1 `h1`, console errors 0, page exceptions 0; closed drawer `aria-hidden=true` + `inert=true` on all 32 rows where present; 12 product cards on `/shop/` at 390/1280. | Evidence JSON `audit-responsive-results.json` outside repo; no changes made. | This verifies deployed `146f52e` (before #124–#127 and #129–#131); live responsive recheck of those fixes is UNKNOWN until D8 deployment. |
| **AUD-16** | INFO | **VERIFIED (source)** | `style.css` RTL/bidi inspection: `body { direction: rtl }`; 0 physical `left`/`right`/`margin-left`/`margin-right`/`padding-left`/`padding-right`/`border-left`/`border-right` properties; `text-align: start` (or center) everywhere except `.bamero-auth-field input[dir="ltr"] { text-align: left }` for LTR OTP/phone input; phone numbers wrapped in `<bdi dir="ltr">` with `unicode-bidi: isolate`. | No direction/mirroring defect found in source-level inspection; browser RTL verified via `dir=rtl` in AUD-15. | Documentation/evidence only; no bidi change required. | Real screen-reader/voiceover sampling, 200% zoom, physical touch targets and bidi edge cases with mixed Persian/Latin data remain manual UNKNOWN (D5). |
| **AUD-17** | INFO | **VERIFIED (source)** | `bamero-auth` review: 6-digit `random_int()` OTP, 120s TTL, HMAC-SHA256 under `wp_salt('auth')`, atomic `OptionLock`; send limits phone 5/600s, IP 20/600s, subnet 40/600s, global 500/3600s; verify phone 10/600s, IP 30/600s, subnet 100/600s, global 1000/3600s; 60s resend cooldown, attempt cap 5, fresh-auth window 900s, role/capability isolation, generic notices, POST + per-action nonces, `wp_validate_redirect`, Melipayamak fails closed unless all constants present and `RetStatus===1`. | No P0/P1 bypass found in source/unit review. | Existing unit suite remains green; no auth code changed. | Live Melipayamak sandbox/SMS delivery, sender line and account recovery are UNKNOWN (D7); unit tests are not penetration testing. |
| **AUD-18** | INFO | **VERIFIED (source)** | `bamero-zibal` review: verify success strictly `result` 100/201; inquiry paid strictly `status===1`; exact Rial amount reconciliation; `orderId` binding when present; trackId-before-paid; per-order locks; write-once trackId; re-charge guard; callback rate limits (60/IP + 20/order/60s). | Core payment state machine is fail-closed on ambiguous results; no P0/P1 found. | Existing unit/sandbox-smoke tests stay green; open items AUD-06–AUD-09 are recommendations only. | Live Zibal sandbox/production callback, inquiry and timeout behavior UNKNOWN (D7); production gateway disabled. |
| **AUD-19** | INFO | **VERIFIED (lab) / UNKNOWN (field)** | T-053 exact-main Lighthouse: desktop 99/100/100/100, mobile 83/100/100/100 (Agentic 100); FCP/LCP 0.7s desktop, 3.5s mobile; TBT 0, CLS 0, 845 KiB, SRT 60ms. T-051 production cold home 320px: TTFB 29ms, LCP 744ms; `/shop/` repeats ~5.1s after ~15.3s first load; no production Lighthouse binary. | Lab CWV pass on CI; field CWV cannot be claimed without CrUX/Search Console data; production host repeat latency is a risk. | Recorded lab vs field distinction; no performance hacks or dependency upgrades. | Field CWV, production Lighthouse, caching tuning and staging performance remain UNKNOWN (D6). |
| **AUD-20** | P2 | **FIXED PR #133** (`b1c966a`) | Live CDP production `146f52e` computed `.bamero-contact-icon` as `rgb(201, 162, 39)` on `rgba(138, 90, 0, 0.08)` over `#245B8A` ≈ 2.99:1; main's late override `--bamero-gold-ink` (#8A5A00) on the same gold chip ≈ 1.22:1. 13.6px footer contact labels failed WCAG AA 4.5:1. | Footer phone/WhatsApp/Instagram labels were hard to read; the override also contradicted §1's earlier "white on chip" claim. | `style.css` `.bamero-contact-icon` now uses `var(--wp--preset--color--base)` (white) on `rgba(255, 255, 255, 0.14)` (5.11:1 over primary; hover 18% = 4.65:1). `ThemeDesignSystemTest` guards light text/translucent chip plus hover contrast and rejects gold-ink; live CDP injection confirmed computed white/14% with unchanged 40.5px chip height. | Text is now AA at normal size on the primary footer; radial-gradient areas may reduce contrast slightly. Manual screen/zoom review UNKNOWN (D5). |
| **AUD-21** | P2 | **FIXED PR #133** (`b1c966a`) | Live CDP production `/shop/` 1280px computed `.wc-block-product-filter-price-slider__content` as `grid-template-columns: 0px 0px 214.8px`; min/max inputs measured **16.4px** and **214.8px** wide (min input effectively unusable). Woo core declares a three-column template with areas `price-slider price-slider price-slider` / `left-input middle-input right-input`; theme overrode only `grid-template-columns`, not the named areas. | Shoppers could not use the minimum price input on the shop price filter. | Add matching two-column `grid-template-areas: "price-slider price-slider" / "left-input right-input"`; `ThemeDesignSystemTest` asserts two equal columns, matching named areas and no `middle-input`. Live CDP injection measured both inputs **111.4px** at 1280px; scrollWidth unchanged 1265. | Mobile/other viewport width check of the injected fix was not separately recorded; CI `UIUX Verify` and manual filter use remain verification. |
| **AUD-22** | P2/P3 | **FIXED PR #133** (`b1c966a`) | Live CDP production 1280px and 390px: mini-cart count badge overlapped the subtotal amount by **2.3px** (desktop) and **2.6px** (mobile). Woo core pins `.wc-block-mini-cart__badge` with physical `right: 100%; margin-right: -44%` (LTR); in RTL the amount is left of the icon, so the badge sat on the amount side. | Price/count text collided in the header mini-cart in RTL. Injected mirrored rule produced badge over the icon's outer corner with `badgeOverlapsAmount=false` and no horizontal overflow. | Add logical offsets (`inset-inline-end/start`, `margin-inline-end/start`) scoped to `.wc-block-mini-cart__badge`; derived from Woo's own offsets so LTR is unchanged and RTL mirrors to the icon corner. `ThemeDesignSystemTest` guards logical declarations and rejects physical left/right. | Only CSS-injected live simulation and static guards exist so far; visual parity after #130/#133 merge is checked by CI `UIUX Verify` (T-055) and D5 human review. |

### 9.3 Route / state / template coverage matrix

Status values: **VERIFIED** (evidence exists for that exact route/state),
**UNKNOWN** (not runtime-tested or owner evidence missing), **N/A** (not
applicable). CI screenshot evidence is T-053 run `52422958525` (21 PNGs);
static template/pattern coverage is `ThemeStructureTest`/`ThemeBootstrapTest`;
production read-only matrix is T-054 (AUD-15).

| Customer-facing route / state | Template / part / pattern | Evidence | Status |
|---|---|---|---|
| Home `/` desktop + mobile | `front-page.html`, `parts/header.html`, `parts/footer.html` | T-053 screenshots `shots_home.png`, `shots_home-mobile.png`; production T-054 8 widths HTTP 200/no overflow; T-052 live axe residual landmarks pending deploy #126/#127 | VERIFIED (CI), live axe recheck UNKNOWN until D8 |
| Shop catalogue `/shop/` desktop + mobile | `archive-product.html` | T-053 `shots_shop.png`/`shots_shop-mobile.png` (1670/2103px, 2 sample cards); production 12 cards at 390/1280, 8 widths clean | VERIFIED; live heading-order recheck pending deploy |
| Shop empty catalogue (0 products) | `archive-product.html` | No runtime fixture for zero products in CI UIUX | UNKNOWN |
| Product search results `/?s=Sample&post_type=product` | `product-search-results.html` | T-053 `shots_search.png` (1670px, 2 cards) | VERIFIED |
| Single product `/product/sample-product-a/` desktop + mobile | `single-product.html` | T-053 `shots_product.png`, `shots_product-mobile.png`; add-to-cart notice asserted | VERIFIED; real catalogue product data still limited (12 products) |
| Product coverage calculator with validated metadata | `StorefrontIntegration` + PDP | Unit tests only after PR #129; production products have no coverage metadata | UNKNOWN live |
| Add-to-cart + mini-cart drawer closed/open/Escape | `parts/header.html` + `bamero-a11y.js` + WooCommerce Blocks | T-052 production CDP/axe: closed `aria-hidden`+`inert`, Tab skips, open focus inside, Escape restores; T-054 32/32 closed drawer checks | VERIFIED on deployed `146f52e` |
| Cart `/cart/` desktop + mobile (with item) | `page-cart.html` | T-053 `shots_cart.png`, `shots_cart-mobile.png`; production 8 widths 200 | VERIFIED |
| Cart `/cart/` empty state | `page-cart.html` | T-053 captures cart with item; empty-cart copy/CTA not runtime-asserted | UNKNOWN |
| Checkout `/checkout/` with item desktop + mobile | `page-checkout.html` | T-053 `shots_checkout.png`, `shots_checkout-mobile.png`; block present; no payment method configured | VERIFIED rendering; payment/error states UNKNOWN (D7) |
| Checkout `/checkout/` empty cart redirect | `page-checkout.html` | Production read-only HTTP `302` → `https://bamero.ir/cart/` (previous pass); T-054 not repeated for checkout | VERIFIED redirect |
| Checkout validation/error/place-order/order-received states | `page-checkout.html`, `order-confirmation.html` | `order-confirmation.html` exists and passes static structure tests; no real order/payment permitted | UNKNOWN |
| Order confirmation `/checkout/order-received/` | `order-confirmation.html` | Template present/static only; no order created | UNKNOWN (N/A for live test without order) |
| My Account guest `/my-account/` desktop + mobile | `page-my-account.html`, auth `form-login.php` | T-053 `shots_my-account.png`, `shots_my-account-mobile.png` login form; production 8 widths 200 | VERIFIED guest |
| My Account logged-in dashboard | `page-my-account.html` hooks | T-053 `shots_my-account-dashboard.png` account nav | VERIFIED rendering |
| My Account orders / edit-account / addresses / downloads / logout / OTP login error states | WooCommerce endpoints + auth plugin | Production read-only 200 on `/my-account/orders/`, `/my-account/edit-account/`; auth unit tests cover OTP; no live SMS/login | UNKNOWN live states |
| Lost password / password reset | WooCommerce/core templates | Not exercised; no email/SMTP test | UNKNOWN |
| Static pages `/about-bamero/`, `/contact-us/`, `/privacy-policy/`, `/selection-guide/`, `/qa-page/` | `page.html` | T-053 `shots_page.png`; production 8 widths 200 for `/selection-guide/` and production HTTP 200 for all listed (prior pass) | VERIFIED rendering |
| Single blog post `/qa-post/` | `single.html` | T-053 `shots_post.png` | VERIFIED |
| Blog category `/category/qa-category/` | `archive.html` | T-053 `shots_category.png` | VERIFIED |
| Empty category `/category/qa-empty/` | `archive.html` + `patterns/no-results.php` | T-053 `shots_category-empty.png`, assertion `موردی یافت نشد.` | VERIFIED |
| General search `/?s=QA` | `search.html` | T-053 `shots_search-general.png` | VERIFIED |
| Empty search `/?s=zzzz-no-such-term-qa` | `search.html` + `patterns/no-search-results.php` | T-053 `shots_search-empty.png`, assertion `نتیجه‌ای یافت نشد.` | VERIFIED |
| 404 `/missing-page-qa-404/` | `404.html` + `patterns/404.php` | T-053 `shots_404.png`, HTTP 404 and `.error404` assertion | VERIFIED |
| Dialogs / drawers (non-cart) / product filters overlay / navigation mobile menu | WooCommerce Blocks / navigation | Only mini-cart drawer is runtime-tested; other overlays not opened in CI/CDP | UNKNOWN |
| Error/loading/empty notices | WooCommerce/core notices + theme patterns | Empty category/search and 404 covered; checkout/cart/auth error notices not runtime-injected | PARTIAL / UNKNOWN |
| RTL/bidi 8-width responsive sweep (production) | all templates above | T-054 40 rows across 5 routes × 8 widths, `dir=rtl`, no overflow, console 0 | VERIFIED on deployed `146f52e` |

### 9.4 Security, accessibility, RTL, responsive, performance summary

- **Security:** no P0/P1 in auth/Zibal/commerce/theme source review; safe
  hardening fixes landed in PR #129 (attribute quoting),
  PR #130 (token/version/notice) and PR #131 (JSON-LD escaping). Payment
  integrity/resilience recommendations AUD-06–AUD-09 are deliberately left
  for owner approval per AGENTS §5 and D7. Production orders remain 0/0 and
  Zibal disabled; no secrets were read or changed.
- **Accessibility:** no P0/P1 WCAG 2.2 AA defect was proven; the new
  accessibility defects found were AUD-01 (P2 coverage input description,
  fixed in #129) and AUD-20 (P2 footer contact text contrast ≈2.99:1 live /
  ≈1.22:1 source, fixed to 5.11:1 in #133), alongside the already-known
  landmark/heading fixes merged in #126/#127 awaiting deployment. Axe/Lighthouse
  automated checks do not prove WCAG conformance; manual keyboard,
  screen-reader, 200% zoom, target-size and dragging checks remain UNKNOWN
  (D5).
- **Persian RTL/bidi:** source uses logical directions (`direction: rtl`,
  `text-align: start`, `<bdi dir="ltr">` for phone numbers, LTR isolated OTP
  input) with no physical left/right margin/padding/border properties found;
  deployed production images render `dir=rtl` with one `h1` on every tested
  route/width. Live inspection found one RTL third-party mirroring defect:
  AUD-22 (mini-cart badge physical right offset overlapping the subtotal),
  fixed with logical offsets in #133; AUD-21 also fixed the shop price-filter
  grid areas. Native-speaker visual proofreading of all Persian copy beyond
  the fixed admin notice is UNKNOWN.
- **Responsive:** 40/40 production route×width checks at 320/360/390/414/768/
  1024/1280/1440px passed HTTP 200/overflow/console checks (deployed
  `146f52e`); CI baseline covers 1280 and 390 for 21 screenshots. The
  unmerged fixes (#124–#127, #129–#131, #133) still require post-merge
  `UIUX Verify` and D8 deployment before live verification.
- **Performance (CWV lab vs field):** lab passing (T-053 Lighthouse desktop
  99/100/100/100, mobile 83/100/100/100; LCP 0.7s/3.5s, TBT 0, CLS 0), but
  **field CWV is UNKNOWN** (no CrUX/Search Console access, D6). Production
  T-051 showed fast home TTFB 29ms but slow repeat `/shop/` ~5.1s; caching/
  host tuning and production Lighthouse are UNKNOWN.

### 9.5 CSS/JS engineering and dependencies

- **No duplicate CSS system / no dependency upgrades / no speculative
  redesign.** ADR-003 single theme and single top-level `:root` token source
  remain intact. PR #130 removed the last raw hex block attributes from
  templates/parts and extended `ThemeDesignSystemTest` to reject future hex
  literals there; `bin/make-pot.php` version parsing was corrected and
  `languages/bamero.pot` regenerated.
- Current CSS metrics are in §5 and AUD-13 (5,077 lines/693 raw `{` blocks
  before #130; 5,093/694 on #133; 5,101/696 combined with #130; 23 `@media`
  blocks/15 distinct queries; 69 `!important`; 123 `rgba()`). Refactoring
  remains deferred to a dedicated visual-regression-backed task.
- **JS:** 10/10 storefront UX tests pass (`node --test tests/js/*.mjs`):
  mini-cart `inert` observer and coverage calculator safety (unit/reject/
  clamp/textContent/XSS). No JS change was required by this audit.
- **Tests added by this audit:** `StorefrontIntegrationTest` quoted
  `aria-describedby` + note-id match (PR #129); `ThemeDesignSystemTest` raw
  hex ban, mini-cart token CSS rules, 0.8.0 version guard, Persian admin
  notice guard and `ThemeStructureTest` POT/theme version sync (PR #130);
  `ThemeBootstrapTest` JSON-LD script-context escaping and `wp_json_encode`
  stub flag forwarding (PR #131); `ThemeDesignSystemTest` footer contact-chip
  contrast, price-filter grid areas and logical RTL mini-cart badge offsets
  (PR #133).
- **Local gates for each PR:** all green — PHPUnit (PR #129: `434 tests,
  5,154 assertions, 1 skipped`; PR #130: `437 tests, 5,183 assertions, 1
  skipped`; PR #131: `434 tests, 5,157 assertions, 1 skipped`; PR #133: `435
  tests, 5,166 assertions, 1 skipped`), PHPCS exit 0, PHPStan `[OK] No errors`
  exit 0 (environment turbo-ext `.so` warning only), JS 10/10, `php -l`,
  `git diff --check` exit 0. PR CI runs for #129/#130/#131/#133 all 7/7 green
  (details in T-054/T-055).

### 9.6 Owner decisions D3–D8 (unchanged boundaries)

- **D3 sitemap provider (DECIDED — core):** the owner authorised completing the sitemap (2026-12-29). The core WordPress sitemap is now the canonical provider: `/wp-sitemap.xml` returns 200 with page/product/product_cat sub-sitemaps (all 200) and `robots.txt` already references it as `Sitemap:`. Rank Math's `/sitemap_index.xml` still 404s but is not the discovery path; it is a harmless artifact (a permalink flush or disabling the Rank Math sitemap module would clean it up if the owner prefers Rank Math). No Rank Math configuration was changed.
- **D4 font migration (report only):** Vazir v16.1.0 stays bundled and guarded;
  Vazir→Vazirmatn migration and cross-browser matrix were **not** performed
  (AUD-12).
- **D5 competitor/screenshot review:** `websearch` unavailable (HTTP 402), so
  specialist paint/coating competitor evidence is UNKNOWN; only Torob/Basalam
  RTL conventions previously inspected. Human pixel review/approval of the 21
  screenshots remains owner work.
- **D6 backup/staging/monitoring/recovery:** local production backup files
  exist and checksums pass (T-052/T-055, full DB dump dated 2026-12-16), but
  no scheduled DB backup job, offsite copy, restore drill, staging URL,
  monitoring alerts or Search Console access is proven; no infrastructure
  invented.
- **D7 Zibal/Melipayamak:** code/sandbox audit only; no real payment, order or
  SMS; M-06/M-07 and timeout/retry/inquiry decisions plus AUD-06–AUD-08 remain
  owner decisions; production gateway disabled/no Melipayamak options.
- **D8 production:** **untouched** at `146f52e`. PRs #129/#130/#131/#133
  (and docs PR #132) are open for review and are **not merged or deployed** by
  this audit. Any merge or deployment of `main`/these PRs requires separate
  explicit owner authorization plus backup/`php -l`/smoke/recovery steps. No
  auto-merge, auto-deploy, DB restore, or production write was performed.

### 9.7 Focused PRs from this audit (not merged/deployed)

| PR | Branch | Commit | Change | Local checks | CI |
|---|---|---|---|---|---|
| #129 | `fix/coverage-calculator-aria-describedby` | `bf0dd9c` | Quote coverage input `aria-describedby` + regression test | PHPUnit 434/5154/1 skip; PHPCS, PHPStan, JS, `php -l`, diff-check exit 0 | 7/7 success |
| #130 | `fix/theme-token-cache-notice` | `be8cd1b` | Mini-cart colours via tokens; version 0.8.0; POT generator sync; Persian admin notice + guards | PHPUnit 437/5183/1 skip; PHPCS, PHPStan, JS, `php -l`, diff-check exit 0 | 7/7 success; UIUX proof in T-054 |
| #131 | `fix/seo-jsonld-escaping` | `f82db6f` | Hex-escape JSON-LD script context + test/stub flags | PHPUnit 434/5157/1 skip; PHPCS, PHPStan, JS, `php -l`, diff-check exit 0 | 7/7 success |
| #133 | `fix/theme-rtl-visual-defects` | `b1c966a` | Fix footer contact-chip contrast (AUD-20), shop price-filter grid areas (AUD-21), RTL mini-cart badge overlap (AUD-22) + three guards | PHPUnit 435/5166/1 skip; PHPCS, PHPStan, JS, diff-check exit 0 | 7/7 success; UIUX proof in T-055 |

No branch was pushed to production, no PR was auto-merged, and no production
file/database/config changed.
