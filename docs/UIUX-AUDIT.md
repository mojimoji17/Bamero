# Bamero Theme — UI/UX Audit and Redesign Record

Last updated: 2026-12-29
Status: PR #127 (`fix(theme): neutralise catalogue hidden-heading block gap`)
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
**T-052**, **T-053**, `docs/RELEASE-GATES.md`,
`docs/STANDARDS-AND-COVERAGE-AUDIT.md`.

## 1. Current state

- **Theme:** native WordPress block theme `bamero`; no child theme (ADR-003 amended 2026-12-28).
  - Templates: **14** (`404`, `archive`, `archive-product`, `front-page`,
    `index`, `order-confirmation`, `page`, `page-cart`, `page-checkout`,
    `page-my-account`, `product-search-results`, `search`, `single`,
    `single-product`).
  - Parts: **2** (`header.html`, `footer.html`).
  - Patterns: **3** (`404.php`, `no-results.php`, `no-search-results.php`).
  - Styles: exactly one project stylesheet, `wp-content/themes/bamero/style.css` (**5,077 lines**), plus `theme.json` v2 design tokens; the former inactive child theme and its stylesheet were removed with the ADR-003 amendment. Token contract: §8.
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
  Footer contact icons use white on the chip background (7.22:1 measured
  contrast; the previous brand colours were below WCAG 2.2 SC 1.4.11 non-text
  contrast 3:1 on the `rgb(44,91,127)` chip: Instagram `#E4405F` 1.79:1,
  Google `#EA4335` 1.84:1, WhatsApp `#25D366` 3.64:1). `.bamero-footer-action`
  minimum height is 2.75rem (44px) for WCAG 2.5.5 target size. Headings use
  `text-wrap: balance`; `.bamero-shop-results` uses container queries to reflow
  the product grid 3 → 2 → 1 columns.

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
selectors are declared more than once (171 extra declarations). PR #125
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
