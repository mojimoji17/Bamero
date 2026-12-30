# BAMERO — Release Readiness & Acceptance Criteria

Audit baseline: `df64413` (2026-12-01). The latest documented re-audit is `docs/TEST-EVIDENCE.md` **T-037** (2026-12-07). The most recent production deployment is **T-058** (2026-12-30): exact `main` `444f6c9` (PRs #135–#136 merged) after **T-057** (`9e86273`, Shop canonical via the official Rank Math filter + server config) with backup/hash/`php -l` evidence and live validation on `/`, `/shop/`, product, product category and `/about-bamero/` (exactly one correct canonical and one of each Rank Math-owned meta tag per view); the final readiness pass is **T-059** (`main` `444f6c9`, orders 0/0). The preceding T-052 deployed `146f52e` with an axe 4.10.2 check confirming the mini-cart drawer is `aria-hidden` + `inert` when closed, axe `aria-hidden-focus` 0, Tab skips the drawer, opening moves focus inside and Escape restores inert. Residual live axe findings on the older deployed SHA (five landmark violations on home/shop plus `heading-order:1` on shop) are fixed on `main` by PRs #126/#127 and are now deployed with `e343ee4`. The most recent pass is **T-060** (2026-12-30): documentation-only evidence of an isolated staging verification of WooCommerce 11.3.2 → 11.4.2 (official package, Action Scheduler DB updates completed, routes, Checkout Block, Store API cart, HPOS order creation, Zibal payment-request initiation and callback/verify failure paths; successful payment confirmation not tested; checkout email unchanged as required). Production was not upgraded and remains on WooCommerce 11.3.2; a production upgrade requires separate explicit owner authorization (§3.2 RUNBOOK). The preceding pass **T-059** (2026-12-30) was the final release-readiness check on `main` `444f6c9` (production deployed at `444f6c9`, PRs #135–#136) with read-only functional checks (routes, search, cart via Store API, checkout payment-method status, HPOS, SSL, services) and proven-unused server cleanup; orders remained 0/0. The preceding pass **T-058** (2026-12-30) was the meta-dedupe deploy (`444f6c9`, PR #136); the preceding pass **T-057** (2026-12-30) was the Shop canonical deploy (`9e86273`, PR #135) with `RANK_MATH_REGISTRATION_SKIP` and the Rank Math module review; the preceding pass **T-056** (2026-12-29) was production deployment of `main` `e343ee4` (PRs #129–#133 merged) with a live CDP review, the complete core sitemap, comprehensive SEO schema and the new `llms.txt` for GEO; the preceding pass **T-055** (2026-12-29) was the live-verified RTL/contrast/price-filter fixes in open PR #133 (`b1c966a`) with 3 failing-first guards, `UIUX Verify` run `52539027877` (21 PNGs, same dimensions as T-054; Lighthouse desktop 99/100/100/100 and mobile 84/100/100/100) and a read-only backup checksum check; the preceding comprehensive audit pass is **T-054** (2026-12-29, below); the preceding exact-main UI/UX pass is **T-053** (2026-12-29): exact-main `main` `1f6a14c9697ba749e70ac267a796d78320cdc572` (PRs #124–#127), manual `UIUX Verify` run `52422958525` succeeded with both jobs green — 21 unique valid PNG screenshots (15 desktop 1280px + 6 mobile 390px, all distinct SHA-256, 3,663,247 bytes), `shots_shop.png`/`shots_search.png` back to 1670px and `shots_shop-mobile.png` 2103px (fixing the +24px gap from #126; shop/shop-mobile SHA-256 identical to #125), Lighthouse desktop 99/100/100/100 and mobile 83/100/100/100 (Agentic Browsing 100) — and push CI run `52422945397` passed all seven jobs. Preceding evidence: **T-051** (production `75fe0a8` live matrix), **T-050** (exact-main after PR #119), **T-049** (repository hardening), **T-048**/**T-047** (earlier theme runs). Remaining UNKNOWN/owner actions: human visual review, manual keyboard/screen-reader/touch/200% zoom checks, real Zibal payment and Melipayamak OTP/SMS, staging/browser matrix, backup/restore drill, Search Console, production Lighthouse (not installed) and full caching/tuning; `/sitemap_index.xml` still 404 while core `/wp-sitemap.xml` works; secret-scanning non-provider patterns/validity checks remain disabled (Secret Protection plan/owner action); required approving reviews = 1 is applied and GitHub forbids self-approval. The 2026-12-29 comprehensive audit (**T-054**, `docs/UIUX-AUDIT.md` §9) reviewed the security, accessibility, RTL, responsive and performance surface on `main` `8d19130` with no P0/P1 proven; it opened focused, unmerged PRs #129 (coverage calculator `aria-describedby` quoting), #130 (mini-cart token colours, theme version 0.8.0/POT sync, Persian admin notice), #131 (JSON-LD script-context escaping) and #133 (footer contact-chip contrast, shop price-filter grid areas, RTL mini-cart badge; AUD-20–AUD-22), and left payment-integrity/resilience items AUD-06–AUD-09 for owner approval (D7). A read-only production matrix at 320/360/390/414/768/1024/1280/1440px confirmed HTTP 200, RTL/no horizontal overflow and zero console errors on five routes of the deployed `146f52e`; production is now deployed at `e343ee4` (T-056), merging PRs #129–#133 and #124–#127. §8.1 of the Runbook documents prerequisites, input, output and exit codes.

Authority: `AGENTS.md` (its own `Version:` header is the source of truth for the
current revision); security-reporting policy: `SECURITY.md`.

---

## 1. Architecture decisions (ADRs)

| ADR | Decision | Status | Binding reference |
|---|---|---|---|
| **ADR-001** | HPOS is authoritative for orders; use WooCommerce CRUD for order mutations; no direct SQL against order storage; declare HPOS compatibility | **ACCEPTED / LOCKED** | `AGENTS.md`, WooCommerce HPOS docs |
| **ADR-002** | Custom Zibal REST v1 integration; verify outcome uses `result`; inquiry payment state uses `status`; inquiry `result: 100` is not payment success | **ACCEPTED / LOCKED** | `AGENTS.md`, `docs/ZIBAL-RESEARCH.md` |
| **ADR-003** | Single WordPress block theme (`bamero`), no child theme; RTL requirements and one canonical project stylesheet/design system | **ACCEPTED / LOCKED** (owner-approved amendment 2026-12-28; supersedes the parent + child theme decision) | `AGENTS.md` |
| **ADR-004** | PHP 8.2+, PHPStan level 6 with WP/WC stubs, PHPUnit 11.x | **ACCEPTED / LOCKED** | `AGENTS.md`, `composer.json`, `phpstan.neon`, `phpunit.xml.dist` |
| **ADR-005** | Customer authentication uses SMS OTP via Melipayamak only; alternate delivery factors excluded; security deviation is explicit | **OWNER-APPROVED; CANDIDATE IMPLEMENTED; STAGING VERIFICATION PENDING** | `docs/ADR-005-AUTHENTICATION.md`, `SECURITY.md` |

An ADR is changed only through an explicit owner-approved decision. Release
readiness is evaluated against the features in the candidate, not by requiring
every future product capability to exist in every release.

---

## 2. Current blockers and scope isolation

| Unknown / pending item | Blocks | Does not block |
|---|---|---|
| Melipayamak API contract, sender line, staging credentials, delivery-status behavior and approved recovery process | Building and validating SMS authentication; any release that includes customer authentication | Unrelated storefront, catalog and payment work |
| Staging WordPress/WooCommerce URL and access | Live checkout, HPOS runtime, browser/UAT and staging deployment verification | Repository CI and isolated unit tests |
| Tax, shipping, inventory and currency rules | Final commerce configuration and end-to-end checkout acceptance | Static analysis and code-level tests |
| Production deployment mechanism and host configuration | Executing a production deployment and validating host controls | Preparing and reviewing repository changes |
| Monitoring, alerting and verified backup/restore process | Operational production-readiness approval | Documentation-only changes and local CI |

Unknowns block only the action that depends on them. They must not be converted
into assumptions or used to block independent, unrelated work.

Known accepted limitation (owner decision, 2026-12-30): the WooCommerce
Checkout Block requires a customer email and the Store API rejects an empty
email with `woocommerce_rest_missing_email_address` (400). This is unchanged in
WooCommerce 11.3.2 and 11.4.2; authentication remains SMS-only and this
limitation is not a release blocker while the default WooCommerce behavior is
kept. The staging-verified WooCommerce 11.4.2 upgrade is **not** deployed to
production; production upgrade needs separate explicit owner authorization
(`docs/RUNBOOK.md` §3.2, `docs/TEST-EVIDENCE.md` **T-060**).

---

## 3. Release gates — risk-based acceptance

A gate is a release decision, not a project-management ceremony. Apply only the
gates relevant to the features and risks included in the candidate. A gate is
PASS only when its evidence exists for the exact candidate/environment; missing
runtime evidence is UNKNOWN, not PASS. The project owner makes the release
decision.

| Gate | Applies when | Minimum acceptance evidence | Recovery approach |
|---|---|---|---|
| Architecture & scope | Every release/change | Applicable ADRs respected; scope and known blockers identified | Revert the code/documentation change; do not alter locked decisions without owner approval |
| Build & code quality | Every code change | CI green on exact commit: syntax, PHPCS, PHPStan, PHPUnit, Composer validation/audit, coverage and false-green guard | Revert the change or fix forward; preserve evidence |
| Commerce & data | Product, catalog, checkout, order or HPOS changes | Relevant WooCommerce runtime checks; HPOS status where order storage is affected; representative customer flow | Disable the affected feature/setting or revert code; preserve orders created since deployment |
| Payment | Gateway, callback, reconciliation or payment-state changes | Zibal sandbox/appropriate staging scenarios; verify/inquiry fields interpreted correctly; amount/order binding, idempotency, duplicate and failure paths; owner approval | Stop/disable new gateway transactions, inspect audit trail, reconcile provider transactions before changing order state; never restore an old DB snapshot as the default |
| Identity & access | Authentication, sessions, permissions or account changes | Approved ADR; provider/runtime contract; abuse, expiry, replay, enumeration, session and permission checks appropriate to the flow; owner approval for product/auth changes | Disable affected auth feature or revert code; preserve account and audit data; use documented recovery |
| UX, accessibility & performance | UI or performance-sensitive changes | Relevant WCAG checks and representative flows/viewports; performance measurements only where a reproducible workload and measurement method exist | Revert the affected UI/configuration or fix forward |
| Operations & release | Production release | Verified backup/restore capability, monitoring appropriate to service criticality, secrets/configuration checks, deployment and recovery procedure, production smoke test | Use the incident-specific recovery plan; protect new orders, payments and customer data; owner authorizes production action |

### Performance criteria

The former targets `Checkout P95 < 3s` and `Add-to-cart error < 0.5%` are
not universal release gates. They become enforceable only after the project
defines the environment, representative workload, traffic/sample size,
measurement window, instrumentation, exclusions and pass threshold, and stores
repeatable results. Until then they remain product/observability goals and
must be reported as UNKNOWN where not measured. Do not claim a performance
PASS from unit tests or a single manual page load.

### Recovery and rollback policy

Recovery is specific to the failure mode. For documentation-only changes,
revert the document if needed; no database rollback is relevant. For code or
configuration changes, prefer disabling/reverting the affected component and
preserving live data. Database restoration is a last-resort, owner-authorized
recovery action after assessing data loss and reconciling orders/payments created
after the snapshot. Never prescribe restoring a pre-deploy database as the
default rollback for an e-commerce deployment.

### Ownership

The project owner approves product/architecture/security exceptions and the
production release. A single maintainer may perform engineering, QA and release
tasks; role titles such as Principal Engineer, Release Engineer or Release
Manager are not required organizational prerequisites. Separation of duties
is required only where the actual risk, access model or hosting policy demands it.

---
## 4. Audit register (compact, non-normative)

Historical audit of 2026-12-01 (`df64413`). This register is a status index only —
it is **not** operative policy and must not be used as a release checklist. The
binding release criteria are §2 (current blockers) and §3 (risk-based acceptance).
Item-level history and mutation evidence live in git history and
`docs/TEST-EVIDENCE.md`; duplicating that narrative here served no decision and
has been removed (owner directive, 2026-12-14).

### Closed

| ID | Item | Evidence |
|---|---|---|
| B-01 | `RialConverter` never loaded in WordPress | PR #4 |
| B-02 | `composer.lock` never committed | PR #4 |
| B-03 | No test covered the WordPress runtime load path | PR #4 |
| L-01 | `phpunit.xml.dist` declared a non-existent suite | PR #4 |
| L-03 | Dangling `Bamero\Auth\` PSR-4 mapping | PR #4 |
| L-07 | Duplicated, permissive test doubles | PR #4 |
| C-07 | No composer scripts | PR #4 |
| L-02 | `TEST-EVIDENCE.md` stale test counts | PR #5 |
| L-04 | Space-indented files | PR #5 |
| L-06 | Stale release-gates status text | PR #5 |
| C-05 | Actions referenced by mutable tag | PR #5 |
| C-06 | No `composer validate` / dependency cache in CI | PR #5 |
| C-03 | No `.github/dependabot.yml` | PR #5 |
| L-08 | Missing `languages/` + `.pot` | PR #10 |
| L-10 | Only `templates/index.html` existed | PR #10, PR #11 |
| H-01 | Unauthenticated order-key disclosure (~~H-01~~) | PR #12 |
| H-02 | No payment audit log (~~H-02~~) | PR #12 |
| G-01 | False-green PHPUnit exit 0 with zero tests | PR #12 |
| M-04 | No already-paid guard in `start_payment()` (~~M-04~~) | PR #13 |
| C-08 | No `CONTRIBUTING.md` / `CHANGELOG.md` / templates | PR #15, PR #16 |
| L-05 | `SECURITY.md` claimed controls the code does not implement | PR #15 |
| C-02 | `phpcs:ignore` without PHP_CodeSniffer installed | PR #16 |
| M-01 | Unbounded unauthenticated payment callback (~~M-01~~) | PR #18 |
| M-02 | Both halves closed: sanitization (~~M-02~~) and sandbox-default production guard | PR #19, PR #49 |
| L-09 | `Vazirmatn` declared but not bundled | PR #21 |
| C-04 | Stale Composer constraint claims | PR #8, PR #9 |
| C-01 | Coverage measured and floor enforced (permanent ceilings documented in `docs/TEST-EVIDENCE.md`) | PR #23, PR #24, PR #25 |
| C-11 | Runbook delivered (monitoring/restore drill still open below) | PR #28 |

Payment amount reconciliation on verify closed 2026-12-07 with owner approval.
Do not mint retroactive backlog IDs (the `C-12` mistake).

### Still open

- **M-06** — Zibal `inquiry()` implemented and tested but never wired; no reconciliation. Owner approval required (`AGENTS.md` §5).
- **M-07** — 30 s synchronous cURL timeout vs the checkout latency goal; product decision.
- **H-03** — Required status checks verified configured on `main`: all 7
  contexts including the JavaScript storefront UX tests, strict checks,
  squash-only merge and delete-branch-on-merge (API 2026-12-27). Required
  approving reviews is `1` (applied 2026-12-27 via API; `dismiss_stale_reviews:
  true`, `enforce_admins: true`). Because the sole collaborator is
  `mojimoji17` and GitHub forbids self-approval, further PRs by the current
  account need owner/second-reviewer approval; this does not weaken the gate.
  Secret scanning non-provider patterns and validity checks remain disabled by
  plan/UI and are an owner action. T-051 deployed exact `main` `75fe0a8`; T-052 deployed exact `main` `146f52e`,
  both without a new merge.
- **H-04** — Historical process gap (PR #3); no code action.
- **Open PRs #107/#109** — #107 is the pre-split IranSharp/font bundle already superseded by #119/#120; #109 is a CI download/path hardening whose changes are present in `main`, and it is currently conflicting. Neither is needed for `75fe0a8`; closing/retargeting is an owner/process action, not a code blocker.
- **L-11** — `Tested up to: 6.7` cannot be raised honestly without a staging runtime (`UNKNOWN`).
- **L-12** — Parent `style.css` has no CSS (expected for a block theme; not a defect).
- **C-10** — Integration-suite runs, local WordPress/WooCommerce runtime checks and the 2026-12-27/28 production deployment/runtime verifications exist (`docs/TEST-EVIDENCE.md` T-049–T-052), with exact-main T-053 on `main` `1f6a14c`. Remaining evidence gaps: staging checkout, real Zibal/Melipayamak flows, HPOS migration count on a representative catalog, browser/assistive-tech UAT and backup/restore drill.
- **C-11 (remainder)** — Monitoring/alerting and executed backup→restore drill open; need a runtime.
- **ADR-005** — SMS OTP via Melipayamak approved; `bamero-auth` implementation and deterministic unit tests are merged to main (PR #102 for P1/P3, PR #103 for P6). The plugin is active on production, but OTP delivery is unverified because no Melipayamak sender/credentials are configured; staging/provider/browser verification and owner UAT remain pending.

### UNKNOWN

- Staging URL/DB and access; store currency; whether deployment loads Composer's autoloader.
- Melipayamak API contract, sender line, staging credentials, delivery-status and recovery process.
- Tax, shipping, inventory and currency rules for final commerce configuration.
- Production host/deployment mechanism, monitoring, and verified backup/restore.
- Whether a second language storefront is wanted; source of the `[citation:N]` markers.
- pcov coverage-denominator movement with no source change (C-01).
