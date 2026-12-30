# Bamero — Operations Runbook

**Status: partial.** This runbook records only operational procedures supported by
repository evidence. Host/runtime facts that are unavailable are marked
`UNKNOWN` rather than inferred.

**Operational readiness is incomplete:** monitoring/alerting configuration and
an executed backup/restore drill have not been verified because staging/production
access is UNKNOWN. Production release approval remains blocked until the applicable
operational controls are verified.

---

## UNKNOWN register

Consolidated so nobody has to rediscover them. Each row is a decision or fact this
repository does not hold.

| `UNKNOWN:` | Directly blocks |
|---|---|
| Staging URL / DB credentials | deploy, live commerce verification, UAT and operational readiness |
| How a build reaches the server — **no deploy workflow exists** (`.github/workflows/` holds only `ci.yml`) | §3 Deploy |
| Production vs staging — set `WP_ENVIRONMENT_TYPE` in `wp-config.php` (`staging` on staging; unset or `production` on production hides the gateway while `merchant` is still sandbox `zibal`) | live payment verification |
| Format of a real Zibal merchant ID | any validation of `merchant` |
| Store currency, tax/shipping/inventory rules | store configuration and checkout acceptance |
| Whether the deployment loads Composer's autoloader | runtime loading path |
| Reverse proxy / CDN in front of the store | M-01 per-IP budget tuning |
| Monitoring & alerting stack — **none configured in this repository** | operational readiness |
| Melipayamak sender line, credentials and staging account | live SMS OTP delivery and staging authentication acceptance |
| Staging WordPress/WooCommerce runtime behavior for `bamero-auth` (plugin load, template override, browser/device rendering) | authentication UAT and production approval |
| Backup & restore drill — **never executed** | verified backup/restore capability (`docs/RELEASE-GATES.md` §3, Operations & release) |
| Exact production deployment mechanism | deploy procedure; no deployment pipeline is present in this repository |

---

## 1. What is being operated

- **WordPress + WooCommerce + HPOS.** Order storage is HPOS-only and every order
  mutation goes through WooCommerce CRUD — never SQL against `wp_posts`
  (`AGENTS.md` §1, ADR-001). Verify with `wp wc hpos status`.
- **Payments: custom Zibal REST v1 integration**, no third-party gateway plugin
  (ADR-002, `AGENTS.md` §2). Gateway id `bamero_zibal`; the customer return and the
  unauthenticated callback both arrive at **`?wc-api=bamero_zibal`** →
  `ZibalGateway::handle_wc_callback()`.
- **Theme:** single WordPress block theme `bamero`, no child theme (ADR-003,
  amended 2026-12-28); exactly one project stylesheet,
  `wp-content/themes/bamero/style.css`. One licensed Persian
  family is bundled locally: **Vazir** (`vazir-font-v16.1.0`, five woff2 weights
  100/300/400/500/700) with `assets/fonts/Vazir-LICENSE.txt` shipped beside the
  files and `Vazir, Tahoma, system-ui, -apple-system, sans-serif` requested by
  `style.css` and `theme.json`. The proprietary **IranSharp** subset and its
  licence file carrying a placeholder code were removed on 2026-12-27 for
  licence compliance; `ThemeFontBundleTest` fails if any non-Vazir face or
  placeholder licence template returns.
- **Customer authentication:** `bamero-auth` plugin (ADR-005), merged to main
  (PR #102, #103) and active on production, using native WordPress
  auth/session APIs and Melipayamak SMS OTP; deterministic unit tests use stubs
  only. No Melipayamak sender/credentials are configured, so live provider
  delivery and OTP verification are `UNKNOWN`.
- **Stack baseline:** PHP 8.2+, PHPStan level 6 with WP/WC stubs, PHPUnit 11 (ADR-004).

---

## 2. Pre-deploy checklist

Reproduces `README.md`'s **Deployment Gate** with the honest status of each item.
An item that cannot be ticked from this repository is not ticked.

- [ ] **Staging URL tested with a real Zibal sandbox transaction** — `UNKNOWN`
      (no staging access). CI runs a `Zibal sandbox smoke (request → verify → inquiry)`
      job on every run against `merchant="zibal"`; that proves **Zibal's API contract**,
      not a store checkout. Do not read it as the latter.
- [ ] **SMS OTP consumption race test** — before deploying the candidate
      `bamero-auth` plugin, run the two-parallel-request race test on staging and
      capture exactly one success; deterministic unit tests cover only the
      modeled option-lock and store behavior and are not staging, WordPress-runtime
      or provider proof.
- [ ] **Melipayamak live configuration** — `BAMERO_MELIPAYAMAK_USERNAME`,
      `BAMERO_MELIPAYAMAK_PASSWORD` and `BAMERO_MELIPAYAMAK_SENDER` present in
      server-side deployment secrets, sender line approved, and a real staging
      send/verify verified: `UNKNOWN` from this repository (the provider fails
      closed when these are absent).
- [ ] **HPOS sync status = "No pending orders"** — `wp wc hpos count_unmigrated`
      (expect `There are 0 orders to be synced.`; full overview:
      `wp wc hpos status`) — needs a WP runtime: `UNKNOWN` from this machine.
- [ ] **`DISALLOW_FILE_EDIT = true` in `wp-config.php`** — server-side, not in this
      repository, therefore **not verifiable from a green CI run**.
- [ ] **PHP execution blocked in `/wp-content/uploads/`** — server-side (`.htaccess`
      or PHP-FPM `php_admin_flag`), not in this repository.
- [ ] **Database backup verified restorable** — **not executed**; see §6.
- [ ] **All seven CI jobs green on the exact commit being deployed**, and the
      coverage floor passed (≥ 95.00% lines).

### 2.1 Domain and HTTPS checklist

Verified on the production host via SSH during go-live. These are server-side
items: the repository does not contain the DNS records or TLS material, so each
row records the command that proves it and its current observed state. Re-run
them after any DNS, certificate, or nginx change.

- [ ] **DNS/NS resolve correctly** — `dig +short bamero.ir NS` and
      `dig +short bamero.ir A` / `dig +short www.bamero.ir A` return the
      expected records. Observed: resolves to the production VPS.
- [ ] **TLS certificate valid and not expiring soon** —
      `openssl x509 -in /etc/letsencrypt/live/bamero.ir/fullchain.pem -noout -dates`.
      Observed: `notAfter=Mar 25 2027 GMT` (auto-renew via `certbot.timer`).
- [ ] **Certbot auto-renew dry-run passes** —
      `certbot renew --dry-run`. A successful dry-run proves renewal will run
      before expiry.
- [ ] **HTTP redirects to HTTPS** — `curl -sI http://bamero.ir/` returns
      `301` with `Location: https://bamero.ir/...` (and the same for
      `www.bamero.ir`). nginx config contains `return 301
      https://$host$request_uri`.
- [ ] **HTTP/2 negotiated** — `curl -sI --http2 https://bamero.ir/` shows
      HTTP/2 in the response line, or `nginx -T` shows `http2 on` in the
      server block. Observed: `http2 on` in `/etc/nginx/sites-available/bamero`.
- [ ] **HSTS header present** — `curl -sI https://bamero.ir/` includes
      `Strict-Transport-Security`. Observed:
      `max-age=31536000; includeSubDomains` (nginx `add_header`).
- [ ] **SSL config matches the intended TLS version/ciphers** —
      `openssl s_client -connect bamero.ir:443 -servername bamero.ir </dev/null 2>/dev/null | openssl x509 -noout -subject -dates`.
      Confirm the served certificate matches the requested hostname and that
      only intended TLS versions are enabled.

> These items are **server-side** and cannot be proven from a green CI run
> alone. The repository records the expected commands and the go-live observed
> state; a redeploy must re-run them after any infrastructure change.

---

## 2.2 Post-deploy verification (2026-12-27, production `75fe0a8`)

The latest production deployment is `444f6c9` (PRs #135–#136 merged), verified
live in `docs/TEST-EVIDENCE.md` **T-057**, **T-058** and **T-059**; the Shop
canonical fix (`9e86273`) and the Rank Math/theme meta dedupe (`444f6c9`) are
merged and deployed, and orders remained 0/0. Production still runs WooCommerce
11.3.2; upgrade to 11.4.2 was verified on isolated staging only (**T-060**) and
is not deployed (see §3.2). The earlier deploy `e343ee4`
(PRs #129–#133) is recorded in T-056 and the theme/design-system PRs
#124–#127 in T-053. The section below records the earlier `75fe0a8` go-live.

Deployment was authorized by the owner and executed from local `main`
`75fe0a8` (not from unmerged PRs). Evidence is also recorded in
`docs/TEST-EVIDENCE.md` **T-051**.

- **Source/server state:** `/var/www/bamero` on `75fe0a8`, clean, `origin/main`
  in sync; previous HEAD preserved on
  `backup/pre-75fe0a8-20261227-224321`; backup directory
  `/root/backups/bamero-deploy-75fe0a8-20261227-224321` contains the old
  theme/plugins, `BEFORE.md5`, `AFTER.md5` and `php-lint.log`.
- **Files/runtime:** live theme/plugins copied and chowned to
  `www-data:www-data`; PHP 8.4 FPM reloaded; `php -l` passed on 40
  repo-managed files; live theme `style.css`/`theme.json`/`functions.php` MD5s
  match the repo and live plugin directory hashes match the repo exactly.
- **Live HTTP:** `200` for `/`, `/shop/`, `/cart/`, `/my-account/`,
  `/product-category/paint-coating/`, `/selection-guide/`, `/about-bamero/`;
  `/checkout/` returns `302` to `/cart/` with an empty cart;
  `/wp-json/wc/store/v1/cart` returns `200`.
- **WordPress runtime:** `bamero 0.7.0`, environment `production`, HPOS
  enabled/sync false, orders `0`, currency `IRR`, active plugins include
  `bamero-auth`, `bamero-commerce`, `bamero-zibal`, WooCommerce and Rank Math;
  gateway `bamero_zibal` disabled; no Melipayamak options/credentials.
- **Browser matrix (Chromium 156 CDP, production):** 320/390/768/1280/1920px
  across the key routes; zero console errors/page exceptions, zero
  document-level horizontal overflow, lazy images loading after scroll, Vazir
  fonts loaded. Automated axe: one serious `aria-hidden-focus` on
  `.wc-block-mini-cart__drawer` when the cart is empty (WooCommerce Blocks
  11.3.2); owner/ops action, not changed in this deployment.
- **Commerce smoke:** Store API cart add/remove succeeded; order count remained
  `0` before/after; checkout with an item was rendered but not submitted; no
  order, payment or SMS was created. `/checkout/` with an empty cart redirects
  to `/cart/`.
- **SEO/runtime:** `/wp-sitemap.xml` `200` with pages/products/product_cat
  sub-sitemaps; `/sitemap_index.xml` `404` despite Rank Math's sitemap module
  being on (owner/ops routing action). `/shop/` repeat latency ~5.1s after a
  ~15.3s first load; `/home` ~2.5–4.7s; cold CDP `/` at 320px: TTFB 29ms,
  LCP 744ms, load 853ms, 286KB. No production Lighthouse run (not installed).
- **Not executed / owner actions:** backup→restore drill, real Zibal payment
  and callback/inquiry, Melipayamak OTP/SMS (no credentials/sender), manual
  keyboard/screen-reader/touch/200% zoom/assistive-tech review, production
  Lighthouse and full caching/tuning, Search Console. The database/uploads/
  wp-config were not changed by the deployment; only theme/plugin files and
  the WordPress runtime were updated.

---

## 3. Deploy

**There is no deploy pipeline in this repository.** `.github/workflows/` contains
`ci.yml` and nothing else; no `scp`/`rsync`/SSH/`wp-cli` step exists anywhere in it.
The verified deploy procedure (used for `9e86273` and `444f6c9`, T-057/T-058) is
manual:

1. `git -C /var/www/bamero pull --ff-only origin main` (server checkout must equal
   `origin/main`).
2. Back up the live runtime first: copy
   `/var/www/wordpress/wp-content/themes/bamero` and the first-party plugins
   (`bamero-auth`, `bamero-commerce`, `bamero-zibal`) to
   `/root/backups/bamero-deploy-<sha>-<timestamp>/` (plus `OLD_SHA.txt`/`NEW_SHA.txt`,
   `php-lint.log`, and — when config is touched — `wp-config.php.bak` and the old
   `rank_math_modules` value).
3. Copy the changed first-party files from `/var/www/bamero` into
   `/var/www/wordpress`, `chown www-data:www-data`, `php -l`, and compare `md5sum`
   repo ↔ runtime (must match).
4. `systemctl reload php8.4-fpm`; purge the nginx FastCGI cache
   (`find /var/cache/nginx/bamero -type f -delete`); `systemctl reload nginx`.
5. Verify the live HTML and record the result in `docs/TEST-EVIDENCE.md`.

### 3.1 Production configuration baseline (non-secret)

Server-side values are kept on the server only; this is the safe, non-secret
baseline a redeploy or recovery must preserve (verified 2026-12-30, T-059):

- `wp-config.php` defines: `WP_DEBUG=false`, `WP_ENVIRONMENT_TYPE='production'`,
  `DISALLOW_FILE_EDIT=true`, `FS_METHOD='direct'`, and
  `RANK_MATH_REGISTRATION_SKIP=true`. The last one is required: Rank Math free
  aborts its frontend (`instantiate()` returns at the registration check) when
  neither connected nor skipped, leaving all archives without canonicals
  (T-057). Secrets (`DB_PASSWORD`, auth keys/salts, and the optional
  `BAMERO_MELIPAYAMAK_USERNAME`/`_PASSWORD`/`_SENDER` constants) live only on
  the server.
- Rank Math modules (`rank_math_modules` option): `woocommerce, schema` only.
  `sitemap` is intentionally off so the core WordPress sitemap stays the single
  provider (D3); `redirections` is intentionally off because its DB tables were
  never created (enabling it directly in the option breaks every request with
  missing-table errors and can 502 product pages; enable it from Rank Math →
  Modules so the plugin installer creates the tables). SEO metadata is owned by
  Rank Math; the theme only keeps Google site verification, the
  Organization/WebSite JSON-LD graph, and fallbacks through Rank Math's
  official filters (`rank_math/frontend/description`,
  `rank_math/opengraph/{facebook,twitter}/image`, and
  `rank_math/frontend/canonical` for the Shop archive only).
- Payment/SMS (pending owner access, D7): Zibal gateway id `bamero_zibal`; no
  `woocommerce_bamero_zibal_settings` option is stored yet, so the gateway is
  hidden on production (M-02 guard) until a real merchant ID is set and the
  gateway enabled. Melipayamak OTP (ADR-005) reads the three
  `BAMERO_MELIPAYAMAK_*` constants and fails closed when absent.
- Nginx FastCGI page cache: `/var/cache/nginx/bamero` (purge after any PHP
  deploy); default FastCGI buffers are sufficient once the redirections module
  is off. `nsd` is the authoritative DNS server for `bamero.ir` (keep it);
  `certbot.timer` renews the TLS certificate.

### 3.2 WooCommerce plugin upgrade procedure (staging-verified 11.3.2 → 11.4.2, T-060)

This procedure was verified on an isolated staging copy (separate database,
document root and hostname) in `docs/TEST-EVIDENCE.md` **T-060**. **Production
was not upgraded and remains on WooCommerce 11.3.2.** Applying this procedure
to production requires separate explicit owner authorization; a merge to
`main` does not authorize a plugin upgrade.

**Backup requirements (mandatory before touching production):**
- Full file backup of `/var/www/wordpress` (at minimum
  `wp-content/plugins/woocommerce`, the first-party plugins and `wp-config.php`)
  under `/root/backups/woocommerce-<from>-to-<to>-<timestamp>/`, with a copy of
  the *current* `wp-content/plugins/woocommerce` directory kept intact as the
  rollback artifact.
- Full database dump before the upgrade
  (`mysqldump --single-transaction --quick bamero > <backup>/bamero.sql`) and
  record `woocommerce_version` and `woocommerce_db_version` from the `options`
  table before and after. The dump is a last-resort recovery artifact only
  (§4.2), not the default rollback.
- A staging rehearsal (isolated database seeded read-only from production, URL
  rewritten to a staging hostname, separate vhost) and a written rollback
  decision before production is touched. Never test the upgrade directly on
  production data.

**Upgrade steps:**
1. Download the official package from `downloads.wordpress.org` for the exact
   target version and confirm the `Version:` header and package size. Do not
   upgrade from an unofficial archive.
2. Confirm compatibility with the production stack (PHP 8.4, WordPress 7.2,
   HPOS enabled, first-party plugins `bamero-auth`/`bamero-commerce`/
   `bamero-zibal`). Check the target release notes for database updates and
   behaviour changes.
3. Record baseline smoke results (routes, cart, checkout block, gateway
   visibility, order count) before replacing files.
4. Replace `wp-content/plugins/woocommerce` with the extracted official package
   while preserving the old directory in the backup; `chown -R www-data:www-data`
   the new directory.
5. Trigger one request so WooCommerce detects the version change. At this point
   the code version (`woocommerce_version`) is already the new version while
   `woocommerce_db_version` is still the old one until the scheduled updates
   finish.

**Database updates — Action Scheduler completion is mandatory:**
WooCommerce 11.4.x does **not** finish its database updates synchronously inside
the upgrade request. It schedules callbacks in the `woocommerce-db-updates`
Action Scheduler group (including `wc_update_1140_*` and, for 11.4.2,
`wc_update_1142_delete_api_keys_for_deleted_users`) and a final
`woocommerce_update_db_to_current_version` action. **Matching
`woocommerce_db_version` alone is not proof of completion.**
1. Inspect the actions in group `woocommerce-db-updates` (via WooCommerce →
   Status → Scheduled Actions or WP-CLI) and identify the callbacks scheduled
   for this upgrade — the pending ones (`--status=pending`), failed ones
   (`--status=failed`), in-progress ones and the completed ones:
   `php wp-cli.phar --allow-root --path=/var/www/wordpress action-scheduler action list --group=woocommerce-db-updates --status=pending`
   `php wp-cli.phar --allow-root --path=/var/www/wordpress action-scheduler action list --group=woocommerce-db-updates --status=failed`
   Record the action IDs and hook names that belong to this upgrade (for
   example the expected `wc_update_1140_*` callbacks,
   `wc_update_1142_delete_api_keys_for_deleted_users`, and
   `woocommerce_update_db_to_current_version`) so their individual final
   statuses can be checked, not just an aggregate count.
2. Run only that group's queue and repeat until the upgrade's own actions are
   processed (or let real cron/action-scheduler traffic run them):
   `php wp-cli.phar --allow-root --path=/var/www/wordpress action-scheduler run --batch-size=10 --group=woocommerce-db-updates`
3. Do **not** treat "zero pending actions in the group" as sufficient proof of
   completion by itself: an action can be failed, cancelled, still in-progress
   or belong to an unrelated/unfinished batch. Verify every action scheduled by
   this upgrade by its action ID/hook (for example with
   `action-scheduler action get <id>` or the Scheduled Actions screen) is
   `complete` with a successful result, and that no pending, in-progress, failed
   or cancelled action remains for the upgrade callbacks in
   `woocommerce-db-updates`. A **cancelled action is never success by itself**:
   determine why it was cancelled and check whether the same callback work was
   verifiably completed by a different action. Only when that alternative
   completion is proven (record both action IDs and evidence) may the work be
   treated as done; otherwise stop and investigate. Only then verify both
   `woocommerce_version` and `woocommerce_db_version` in `options` equal the
   target version, and check the `wc-updater` log
   (`wp-content/uploads/wc-logs/*wc-updater*.log`) shows the expected callbacks
   were scheduled and ran without errors. A version option that matches while
   upgrade actions are pending, failed, cancelled or unverified is **not** a
   completed upgrade.
4. Note that `wc_update_1142_delete_api_keys_for_deleted_users` deletes stale
   API keys for deleted users; this cleanup is not reversed by restoring plugin
   files.

**Smoke tests after upgrade (production and staging):**
- HTTP 200 on `/`, `/shop/`, product-category, `/cart/`, `/my-account/`,
  `/wp-login.php`, `/wp-json/`, `/wp-sitemap.xml`, `/robots.txt`; `/checkout/`
  without a cart stays 302 to `/cart/` and with a cart renders the Checkout
  Block.
- Store API cart: add a variation to an anonymous cart, read
  `/wp-json/wc/store/v1/cart` (item count, total, currency, `payment_methods`),
  update quantity and remove item.
- HPOS: `woocommerce_custom_orders_table_enabled=yes`, order count unchanged
  before/after deploy, and any staging test order is created in HPOS with
  gateway metadata in `wc_orders_meta`.
- Payment flow on staging only (sandbox merchant): an authorized test checkout
  must create an HPOS order in `wc-pending` and return a Zibal redirect URL;
  callback handling must leave pending on a wrong track ID and must not mark
  the order paid when verify says the transaction is unpaid.
- Known unchanged limitation: WooCommerce Checkout Block still requires a
  customer email and the Store API rejects an empty email with
  `woocommerce_rest_missing_email_address` (400). This is core WooCommerce
  behaviour in 11.3.2 and 11.4.2; the owner decision is to keep it unchanged
  (no unofficial Store API override).
- Logs: no new PHP/DB errors attributable to the upgrade. Under `WP_DEBUG`,
  pre-existing warnings (for example the missing `$table_prefix` line in
  `wp-config.php` and the Action Scheduler `str_getcsv` deprecation present in
  11.3.2 as well) are not upgrade regressions.

**Payment evidence terminology (do not conflate):**
- *Payment request initiation*: the gateway created a provider transaction and
  stored a track ID and redirect URL. This is not a payment.
- *Callback/verify*: the return URL reached the callback and the server asked
  Zibal to verify the track ID; rejected/unpaid verification is a failure path,
  not a successful payment.
- *Actual payment and final confirmation*: the customer completed payment at
  the provider and verification marked the order paid via WooCommerce CRUD.
  This requires an explicit paid test (not performed in T-060) and must not be
  claimed from a redirect URL or from WooCommerce's `payment_result.payment_status`
  value returned when a redirect is merely created.

**Rollback procedure (if the production upgrade is later authorized and fails):**
1. Put the store in maintenance / disable the gateway before touching files.
2. Preserve evidence: logs, failed action IDs, order IDs and track IDs.
3. Restore the backed-up `wp-content/plugins/woocommerce` directory, set
   ownership, reload `php8.4-fpm`, purge the nginx cache and reload nginx.
4. Verify the old code version and routes/cart/checkout; check HPOS and order
   count. WooCommerce 11.4.x database migrations and the 11.4.2 API-key cleanup
   are **not** automatically reverted by restoring plugin files. If the old
   plugin cannot operate with the migrated database, escalate to the owner and
   follow §4.2 (database restore is exceptional and requires reconciling any
   orders/payments created after the dump). Do not restore the pre-upgrade dump
   by default.

What *is* verified before a deploy:

```sh
composer check        # = lint + phpcs + phpstan + phpunit
```

> **`composer check` is *not* the same thing as CI.** It runs the four gates listed below. CI
> runs seven jobs — the same four plus the Zibal sandbox smoke test, the Composer
> dependency audit (`composer audit`, which no composer script runs), and the
> JavaScript storefront UX tests (`node --test tests/js/bamero-commerce-ux.test.mjs`)
> — and enforces two further conditions that `composer check` cannot reach: the
> **coverage floor** (`bin/check-coverage-floor.php`, ≥ 95.00% lines) and the
> **false-green grep** that requires a real `OK (N tests, N assertions)` summary
> line. This machine has no local coverage driver, so the floor is observable
> only in CI. `CONTRIBUTING.md` states the same caveat; both documents are
> checked against `composer.json` and `.github/workflows/ci.yml` rather than
> against each other.

CI runs those seven jobs on every push and every pull request:

| job | what it proves |
|---|---|
| `PHP syntax (php -l)` | parseability of every file under `wp-content`, `tests`, `bin` |
| `PHP_CodeSniffer (WordPress security sniffs)` | the full WordPress standard, including escaping/sanitisation rules |
| `PHPStan (level 6)` | static types against WP/WC stubs |
| `PHPUnit (unit + coverage)` | the full unit suite + the `OK (N tests, N assertions)` false-green guard + coverage floor ≥ 95.00% |
| `JavaScript storefront UX tests (node --test)` | the coverage calculator behaviour, validation and literal text handling via Node's built-in test runner |
| `Zibal sandbox smoke (request → verify → inquiry)` | live sandbox contract, incl. "verify of an unpaid transaction must return 202" and "inquiry `result` is not payment status" |
| `Composer dependency audit (composer audit)` | every package in `composer.lock` checked against Packagist's security advisories; `composer audit` exits 1 on a finding, so a known-vulnerable dependency fails the run |

> **Do not deploy a commit whose CI run is red — or absent.** All seven status
> checks are required on `main` (verified via API on 2026-12-27, backlog
> `H-03`), squash is the only allowed merge method, and merged branches are
> deleted. Required approving reviews is now 1 (applied 2026-12-27); after
> that an author cannot self-merge and needs a second reviewer/owner approval.
> Before the required checks existed, one payment-security PR
> merged with **zero checks attached** (PR #19, `docs/TEST-EVIDENCE.md` T-022).

---

## 4. Rollback

The five steps below are the operational sequence. Database restoration is not
the default rollback for an online store: it can erase orders, customer changes
or payment records created after the snapshot and leave WooCommerce out of sync
with Zibal.

1. **Stop the harmful operation.** For a payment incident, disable the Zibal
   gateway in WooCommerce before attempting code or database recovery.
2. **Preserve evidence.** Retain logs, order IDs, Zibal track IDs, timestamps
   and the current deployment/configuration state. Never copy credentials or
   customer secrets into the incident record.
3. **Establish data impact.** Identify orders, payments, refunds, account changes
   and other writes created after the last known-good point.
4. **Use the narrowest safe recovery.** Prefer disabling the affected feature,
   reverting application code/configuration or applying a tested forward fix.
   A Git revert does not reverse database migrations or external provider actions.
5. **Reconcile and verify.** Reconcile WooCommerce orders with provider state,
   run the relevant smoke tests and verify HPOS synchronization where order
   state is affected before resuming operations.

### 4.1 Code rollback

Use the repository's reviewed Git history to revert the specific deployment
commit/PR, then rebuild and deploy through the verified deployment mechanism.
Do not assume this repository has a deployment pipeline: §3 records that it
currently does not.

### 4.2 Database restore — exceptional path only

Restore a database snapshot only when the incident cannot be safely recovered
by disabling/reverting code or by a targeted data repair, and only after the
owner approves the data-loss implications. Before restoring:

- establish the snapshot time and prove the backup is restorable;
- identify all orders, payments, refunds, user changes and other writes since
  that point;
- export/preserve those newer records and establish a reconciliation plan with
  WooCommerce and Zibal;
- confirm the restore will not create duplicate charges, erase paid orders or
  falsely mark unpaid orders as paid;
- record the exact restore command, expected impact and post-restore checks.

If any prerequisite is UNKNOWN, do not execute the restore. Escalate and
preserve the current data.

### 4.3 Verification after recovery

- Confirm the affected feature behaves as expected.
- Run the relevant checkout/payment/account smoke test.
- Check `wp wc hpos status` and `wp wc hpos count_unmigrated` where HPOS/order
  state is in scope.
- Reconcile every affected Zibal transaction using provider state and the
  WooCommerce order record.
- Record Input / Action / Expected / Actual / Evidence and remaining risks.

---

## 5. Payment incident response

### 5.1 Stop new payments first

**WooCommerce → Settings → Payments → Zibal (Bamero) → Disable.** This flips the
gateway's `enabled` option — a settings change, not a code change, so it needs no
deploy and no `AGENTS.md` §5 approval.

### 5.2 Read the audit trail

**WooCommerce → Status → Logs → source `bamero-zibal`.**

Every payment decision writes a record: `start_payment()` and **every**
`handle_callback()` outcome (backlog `H-02`). Records carry structured context —
`order_id`, `trackId`, `scope`, `key` — so an operator can filter on the exact
order or on the rate-limiter's `scope`/`key` (§5.4).

### 5.3 Reconcile pending orders — **manual today**

> **`M-06`: `ZibalClient::inquiry()` and `inquiry_is_paid()` are implemented and
> unit-tested but have no callers.** Verified by grep: `inquiry()` is never invoked
> outside its own class. There is **no in-product reconciliation**. Wiring it is an
> `AGENTS.md` §5 payment-integration change and requires owner approval, so it is
> not done and must not be assumed.

Until M-06 is approved and wired, reconcile by hand:

1. Take the order's `trackId` (audit log or the Zibal merchant panel).
2. `POST https://gateway.zibal.ir/v1/inquiry` with the `trackId`.
3. **Decide paid/not-paid only from `status` — `1` means paid (ADR-002, locked).**
   `result: 100` means *the inquiry call succeeded* and **must never** be read as
   payment success. This is the single most dangerous misreading available in this
   integration, and `AGENTS.md` §4 names it explicitly.
4. Update the order **through WooCommerce CRUD only**
   (`$order->payment_complete()`, `$order->update_status()`). Never SQL
   (`AGENTS.md` §1).

### 5.4 Callback abuse / traffic anomalies

Rate limiting (`M-01`) is already active on the unauthenticated callback:

| budget | value | window |
|---|---|---|
| `CALLBACK_IP_MAX` | 60 requests per client address | 60 s (`CALLBACK_WINDOW`) |
| `CALLBACK_ORDER_MAX` | 20 requests per order | same shared window |

Rejections are `warning` audit records and **still redirect to checkout** (the
method never echoes a body). A flood therefore looks like repeated `warning`
records with `scope`/`key`, not like HTTP 429s.

> **`UNKNOWN`: whether a reverse proxy or CDN sits in front of this store.** If it
> does, every proxied request shares one `REMOTE_ADDR` and the per-IP budget
> becomes a per-store budget; the per-order budget is what keeps working. `REMOTE_ADDR`
> is used deliberately instead of `X-Forwarded-For`, which is client-settable.

### 5.5 Never re-open a settled order

`start_payment()` refuses an order whose `paid` flag is set and records a warning
(`M-04`). If a customer reports a double charge, that refusal is evidence — check
the audit log before touching the order.

---

## 6. Observability, monitoring and backups — current state

**What exists:**

- **Payment audit log** — WooCommerce logs, source `bamero-zibal` (§5.2). This is
  the only first-party signal this repository produces.
- **CI** — seven jobs per run; a red run is the deploy gate that actually works
  today (§3).
- **Dependency audit** — `composer audit --locked` in CI fails the run on any
  advisory in `composer.lock` (exit 1 by contract), and Composer's own
  advisory blocking refuses to *install* a package matching a policy at
  resolve time. **Boundary, stated plainly:** this covers Composer
  dependencies only. WordPress core, plugins and themes are not Composer-managed
  here, so nothing in this repository scans them — that needs a runtime and a
  tool this repo does not have: `UNKNOWN`.
- **Coverage floor** — `bin/check-coverage-floor.php` fails the job below 95.00%
  lines, and fails on a missing report rather than passing silently.

**What does not exist, stated plainly:**

- **No alerting.** Nothing in this repository notifies anyone of a failure.
  `UNKNOWN:` whether the host or WordPress.org hosting provides any.
- **No performance instrumentation.** `README.md` states that checkout P95 is
  **not measurable from this code today**, and a search of the runtime code
  backs that up: `wp-content/` contains **no timing calls at all** (zero
  `microtime(`, zero `hrtime(`), and the payment audit records carry no
  durations — `WcAuditLogger` writes `$context + array( 'source' => … )` with
  no elapsed-time key. **The only `microtime(` call in this repository is a
  test's deadline loop** (`tests/Unit/CurlTransportTest.php`), whose value is
  read to stop a fake slow transport and is never recorded anywhere — a grep
  for `microtime(` also returns `tests/Unit/DocsIntegrityTest.php`, which only
  counts that text. **That target is
  currently unmeasurable from this code** —
  treat it as a goal, not a measurement, until instrumentation exists. (`M-07`, the
  30 s cURL timeout against a < 3 s target, is a product decision and still open.)
- **No backup or restore drill.** `README.md`'s *Database backup verified
  restorable* is unticked. The release requirement is verified backup/restore
  capability (`docs/RELEASE-GATES.md` §3, Operations & release), and this
  repository holds no evidence of it.
  `UNKNOWN:` backup mechanism, retention, and last successful restore.

---

## 7. CI health — the traps that have already fired once

These are recorded because each one has actually happened in this repository.

1. **G-01 — PHPUnit exiting green with zero tests.** An `exit` in any autoloaded
   file (the classic case: a `defined( 'ABSPATH' ) || exit;` guard in `includes/`)
   kills PHPUnit right after the banner and returns **exit code 0**. Two guards
   exist: `PluginBootstrapTest::test_autoloadable_includes_files_never_call_exit()`
   removes the cause, and the CI step greps for a real
   `OK (N tests, N assertions)` line so *any* early exit fails the build.
   **If you ever see a "green" run with no `OK (...)` line, that is this bug.**
2. **Coverage floor** — below 95.00% lines, or a report that cannot be read, fails
   the job on purpose. If it goes red, investigate; **do not widen the floor** to
   make a red build green.
3. **`phpcs` exit code = errors + warnings.** A warning is not a pass.
4. **`pull_request` runs appear seconds after a PR is created** (measured 4–5 s,
   `docs/TEST-EVIDENCE.md` T-022). If `gh pr checks` shows nothing, **wait and
   re-check** before reaching for `gh workflow run CI --ref <branch>` — a
   `workflow_dispatch` run is fine for proving a SHA is green, but it reports
   nothing back to the PR, so the PR will show no checks.
5. **Required checks are configured on `main` (`H-03`, verified via API
   2026-12-27: all seven contexts including `JavaScript storefront UX tests
   (node --test)`, strict checks, squash-only merge, delete branch on merge).
   Required approving reviews is 1 (applied 2026-12-27).** A red required
   check blocks the merge; with approvals = 1, an author needs another
   reviewer/owner approval and cannot self-merge.

---

## 8. Verification commands

```sh
composer check                                   # lint + phpcs + phpstan + phpunit
php vendor/bin/phpunit --no-coverage             # suite only
php vendor/bin/phpcs                             # exit = errors + warnings
php -d memory_limit=1G vendor/bin/phpstan analyse --no-progress
php bin/check-coverage-floor.php <report>        # CI does this on phpunit.out
```

Runtime commands (need a WordPress install — `UNKNOWN` from this machine):

```sh
wp wc hpos status                 # HPOS: expect "Unsynced orders: 0"
wp wc hpos count_unmigrated       # HPOS: expect "There are 0 orders to be synced."
wp plugin deactivate bamero-zibal # §5.1 equivalent from WP-CLI
```

### 8.1 WCAG contrast audit tools

Two tools carry the colour arithmetic behind `docs/TEST-EVIDENCE.md` T-040 and
T-041. Both live in this repository, take no dependency outside it, and neither
prints a pass it did not measure.

**`bin/wcag-contrast.php` — WCAG 1.4.3 / 1.4.11 calculator**

| | |
|---|---|
| Prerequisites | PHP >= 8.2 CLI. Nothing to install. |
| Dependencies | none (bundled `json`, `pcre` only); no Composer package, no network, no WordPress load |
| Path | palette default `wp-content/themes/bamero/theme.json` resolved from the script's own location; override with `BAMERO_THEME_JSON` |
| Input | no arguments (whole palette) · two colours (one pair) · `--json <file>` or `--json -` (rows) |
| Output | table on stdout, or JSON with `--json`; usage/read errors on stderr |
| Exit | `0` all measured pairs pass · `1` a pair is below threshold · `2` nothing measured (usage/unreadable input) |

```sh
php bin/wcag-contrast.php                     # audit theme.json palette pairs
php bin/wcag-contrast.php '#ffffff' '#000000' # one pair
php bin/wcag-contrast.php --json pairs.json    # rows from a file
php vendor/bin/phpunit --filter WcagContrastToolTest
```

**`tests/wcag/browser-audit.mjs` — six-page storefront contrast audit over CDP**

| | |
|---|---|
| Prerequisites | Node >= 22 (global `WebSocket`) **and** a Chromium binary on `PATH`/`CHROME_PATH`, or a running browser via `--cdp` |
| Dependencies | none — `node:` builtins plus `tests/wcag/probe.js`; no `package.json`, no `npm install` |
| Path | page list `tests/wcag/pages.t040.json` (six T-040 pages), overridable with `--pages` |
| Input | `--base-url` (required) · `--pages` · `--cdp` · `--viewport` · `--json` · `--keep-profile` |
| Output | per-page `MEASURED` / `NOT MEASURED` table plus violations; `--json` for machine-readable |
| Exit | `0` every requested page loaded **and** measured **and** clean · `1` all measured, ≥1 breach · `2` measurement incomplete — never a pass |

```sh
node tests/wcag/browser-audit.mjs --base-url=http://127.0.0.1:8901
node tests/wcag/browser-audit.mjs --base-url=http://127.0.0.1:8901 --json
node tests/wcag/browser-audit.mjs --help
php vendor/bin/phpunit --filter WcagBrowserProbeTest
```

A page is counted only when it loaded and the probe returned something to
measure; an unmeasured page is reported as `NOT MEASURED` and forces exit `2`,
so a partial run cannot be read as a pass.

---

## 9. Escalation and authority

- **`AGENTS.md` §9 — production deployment decisions belong to the project owner.**
  The agent provides evidence; the human decides. Nothing in this runbook overrides
  that.
- **`AGENTS.md` §5 — human approval is required** for database schema changes, auth
  flow changes, and payment integration changes. `M-06` (wiring `inquiry()`) is in
  that category and is **not** to be shipped without it. (The M-02 sandbox-default
  guard was owner-approved and shipped on 2026-12-07.)
- **`AGENTS.md` §8 — if information is missing, stop and write
  `UNKNOWN: <what>`.** Every row of the register at the top of this file follows
  that rule; do not fill one in by inference.

---

## Related documents

- `docs/RELEASE-GATES.md` — the risk-based release criteria, ADRs, and the authoritative backlog.
- `docs/TEST-EVIDENCE.md` — executed evidence per change (T-001 … T-060).
- `README.md` — deployment gate checklist and the five rollback steps.
- `CONTRIBUTING.md` — how to get a change merged (green CI, no shortcuts).
- `docs/WOO-CLI-RESEARCH.md`, `docs/WOO-TEMPLATES-RESEARCH.md`, `docs/ZIBAL-RESEARCH.md` — what was fetched from an official source before a WP-CLI command, a template filename or a Zibal API shape was written down, including the endpoints that did not answer.
