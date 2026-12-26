# Bamero Theme — UI/UX Audit (2026-12-26)

Branch: `feat/uiux-redesign` (based on `main` @ `c20cb22`).
Scope: WordPress block theme `wp-content/themes/bamero` (child of the default
parent). No production changes; no merge/push without owner approval.

## 1. Current state

- **Theme:** block theme + RTL child theme. Templates (16 HTML), parts
  (`header.html`, `footer.html`), patterns (404, no-results,
  no-search-results), `theme.json` v2, single `style.css` (4633 lines),
  `functions.php` (724 lines), `inc/ThemeMetadata.php`.
- **Design tokens** already centralized in `style.css` §1 (radii, borders,
  shadows, spacing 0.25–2rem, CTA gold, focus ring, easing) and `theme.json`
  (color palette 8 slugs, font sizes clamp, spacing scale 6 steps, layout
  contentSize 1240px / wideSize 1360px).
- **Font:** Vazir (5 weights, woff2) declared in `theme.json` as
  `system-rtl`. `style.css` falls back to `Vazir, Tahoma, system-ui, …`.
  Async font preload of Vazir-Bold was reverted (PR #96) because it exposed
  CLS 0.118; font subsetting is on HOLD.
- **Icons:** inline SVG in `footer.html` for phone/WhatsApp/Instagram/map
  (all `fill="currentColor"`).
- **JS:** `assets/js/bamero-commerce-ux.js` (commerce UX).
- **Pages:** front-page, shop/archive, product-search, single-product,
  cart, checkout, my-account, order-confirmation, blog/archive/search/single,
  404, page.

## 2. Documented issues (user requirements)

1. **Font Iran Sharp** — installed from the attached ZIP. License status per owner:
   usable on all platforms without a license code (despite the `FontLicense.txt`
   placeholder). `FontLicense.txt` is shipped unmodified next to the fonts;
   `IranSharp-{Regular,Light,Bold}.woff2` copied to `assets/fonts/`. Weights:
   300/400/700; format woff2 (modern browsers, consistent with the existing
   Vazir approach). `@font-face` + `theme.json` fontFace added; IranSharp is
   now the primary font with Vazir as fallback.
2. **Reversed numbers in footer** — Persian digits (U+06F0–U+06F9) are
   Arabic-Number (AN) class; in an RTL run they render right-to-left unless
   isolated. Phone/address numbers appear reversed. Fix: isolate number runs
   with `direction: ltr` (via `<bdi>`/a class + CSS).
3. **Buttons** — refine hierarchy, proportions, states (already partially
   polished; review for consistency across WooCommerce legacy + block buttons).
4. **Brand icons** — phone/WhatsApp/Instagram/map should use recognizable brand
   styling (brand colors) where appropriate, not only `currentColor`.
5. **Header actions** — move repeated operational links (cart, account, search,
   CTA) into accessible header zones (already present; review placement).
6. **Footer operational links → buttons** — convert cart/checkout/account/
   tracking CTAs to buttons while keeping navigation links as links.
7. **Unify all store/product/category/cart/checkout/account pages** — layout,
   density, spacing, hierarchy, mobile + desktop.
8. **RTL, spacing, typography, color consistency** across all surfaces.

## 3. Architecture

- Block theme: templates are HTML with block markup; styling via `theme.json`
  + `style.css`. No build step (no npm/webpack in theme). CSS is a single
  file with 13 numbered sections.
- `functions.php` registers scripts/styles, checkout lock (conditional on auth
  configured), SEO, performance tweaks, contact info.
- Design tokens live in `:root` in `style.css` §1 and `theme.json` palette.
- No component library; styles are class-based overrides.

## 4. Change plan (phases)

- **Phase 0 (this doc + blocker):** audit, baseline metrics, font license
  blocker reported.
- **Phase 1 (tokens + footer + buttons + header):** refine `:root` tokens;
  fix footer number isolation; convert footer operational links to buttons;
  brand icon colors; header actions consolidation. Commit.
- **Phase 2 (pages):** unify shop/archive, single-product, cart, checkout,
  account, 404, blog pages (spacing/hierarchy/responsive). Commit per page
  group.
- **Phase 3 (font):** once license code is provided, copy woff2 (Regular,
  Light, Bold) into `assets/fonts/`, add `@font-face` + `theme.json`
  fontFace, update `fontFamily` fallback, add license file. Commit.
- **Phase 4 (verification):** PHPUnit, PHPStan, PHPCS, JS, Composer audit,
  RTL check, visual regression, mobile/desktop perf. Record before/after.

## 5. Baseline metrics (before redesign)

- PHPUnit: 425 tests / 5014 assertions / 1 documented skip.
- PHPCS: 0 errors/warnings.
- PHPStan L6: `[OK] No errors`.
- Composer audit: no advisories.
- JS tests: 6/6 pass.
- Lighthouse mobile (last measured, #93 + WebP): 98 — FCP 1.4s, LCP 1.4s,
  TBT 0ms, CLS 0, SI 3.7s. (PSI web UI currently stuck loading; re-measure
  after changes.)

## 6. Constraints honored

- Preserve WooCommerce/checkout/payment/auth/security behavior (no backend
  changes in this branch unless needed for a11y/RTL).
- No tests/guards weakened.
- No unnecessary dependencies; Iran Sharp only if license code provided.
- RTL, browser compatibility, accessibility preserved.
- No production deploy/push/merge without owner approval.

## 7. Phase 4 — Modern design system hardening (2026-12-26)

Invariant-guarded tests were preserved (no test weakened). The visual design
was modernized with evidence from MDN/W3C (webfetch-verified) while keeping
every required invariant string.

- **Contact icons** now use `color: #fff` on the chip background. The previous
  brand colours (#E4405F, #EA4335, #25D366) measured below the WCAG 2.2
  SC 1.4.11 non-text contrast of 3:1 against the chip color
  (rgb(44,91,127)): E4405F 1.79:1, EA4335 1.84:1, WhatsApp 3.64:1. White
  measures 7.22:1.
- **`.bamero-footer-action`** min-height raised from 2.5rem (40px) to
  2.75rem (44px) for WCAG 2.5.5 target size.
- **Headings** get `text-wrap: balance` (MDN text-wrap) for balanced Persian
  line breaking.
- **Container queries** added for `.bamero-shop-results` (container-type:
  inline-size) so the product grid reflows 3 -> 2 -> 1 columns by container
  width (<900px, <460px), in addition to the existing media queries.
- **OKLCh mirror tokens** (`--bamero-primary-oklch`,
  `--bamero-contrast-oklch`, `--bamero-accent-oklch`,
  `--bamero-surface-oklch`) added; derived shades use
  `color-mix(in oklch, ...)` instead of hardcoded rgba (footer-action
  hover backgrounds).

Gates after Phase 4: 425 tests / 5080 assertions / 1 skip; PHPCS clean;
PHPStan L6 clean; `git diff --check` clean.

## 8. Repeatable verification commands

- Independent verification workflow (branch, lint, phpcs, phpstan, phpunit,
  temp WP+WC env, Playwright, Lighthouse): `bash tools/uiux-verify.sh`
- Cloud Runner workflow (manual dispatch only; no automatic push/PR/merge/
  deploy; builds a temp WP+WooCommerce env with a scratch MySQL service,
  runs Playwright screenshots and Lighthouse, uploads artifacts):
  `.github/workflows/uiux-verify.yml` (`workflow_dispatch` only)
- PHPCS: `php vendor/bin/phpcs --no-colors`
- PHPStan: `php vendor/bin/phpstan analyse --no-progress --memory-limit=1G`
- Font subsetting (repeatable tool, `tools/subset-iransharp.sh`; requires
  `pip install fonttools brotli`): `tools/subset-iransharp.sh`
  (applied 2026-12-26; dry-run verified 563/661 glyphs retained)
- IranSharp subset verification: `python3 tools/verify-iransharp-subset.py`
  (PASS: all 558 required glyphs retained in each weight)
- Lighthouse (repeatable replacement for the stuck PSI web UI; requires
  Chrome on PATH or `--chrome-flags`/CHROME_PATH):
  desktop: `npx lighthouse https://bamero.ir --preset=desktop --output=json`
  mobile: `npx lighthouse https://bamero.ir --form-factor=mobile --output=json`
  (on this host an arm64 Chrome could not be executed, so this command
  could not be run here).

## 9. Known blockers (updated)

- **Font license:** owner confirmed Iran Sharp is usable on all platforms
  without a license code. `FontLicense.txt` is shipped unmodified next to the
  fonts; the discrepancy with the license file's placeholder is documented here.
  No code was removed or altered to hide it.
- **PSI web UI stuck loading** — Lighthouse CLI command documented in §8;
  fresh measurements still UNKNOWN here.
- **Visual regression tooling** — no screenshot diff tool installed; relying
  on structural checks unless owner approves a tool.
- **Font subsetting** — applied via the repeatable tool
  `tools/subset-iransharp.sh` (see §8). Each weight now ships 563/661
  glyphs (all 233 Persian, all 134 Arabic diacritics, 191 Latin,
  10 digits) and shrank from ~42.7KB to ~36.9KB (~13%). Original ZIP
  untouched.
