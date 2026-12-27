# BAMERO — Release Readiness & Acceptance Criteria

Audit baseline: `df64413` (2026-12-01). The latest documented re-audit is `docs/TEST-EVIDENCE.md` **T-037** (2026-12-07). The most recent pass is `docs/TEST-EVIDENCE.md` **T-048** (2026-12-27): exact-main verification after the squash merge of PR #117, `main` at `031aeab61e2a89ed2feb2dfdda6c7616ffe35437` — manually dispatched `UIUX Verify` run `52104129238` passed with a real WordPress 7.2 / WooCommerce 11.4.1 / PHP 8.2.37 temp runtime and the `bamero` theme active: 21 unique Playwright screenshots (15 desktop routes at 1280px + 6 mobile routes at 390px), zero horizontal-overflow offenders, zero page/console/HTTP errors, real add-to-cart on desktop and mobile confirmed via Store API and cart/checkout, Lighthouse home desktop 100/100/100/100 and mobile 84/100/100/100 (FCP/LCP 0.7s desktop / 3.5s mobile on an uncached PHP test server); push CI run `52104102545` on the same merge commit succeeded. PR #117's tested code head (`9499df9`) is recorded in **T-047** (UIUX run `51977394369`, CI run `51977399705`). Theme defects fixed in PR #117: desktop header overflow at 1280–1439px, checkout hidden `address_2` width inflation, result-count JSON escaping, footer phone accessible name, third-party Google Maps iframe removal, local favicon fallback, unused logo masters removed, empty-state patterns enriched. Not verified (UNKNOWN): human visual review of the 21 screenshots, manual keyboard/screen-reader/device-touch and 200% zoom checks, checkout order placement/payment/OTP flows, production/staging host performance and real catalogue/coverage data; owner approval for production deployment and open repository settings items remain owner actions. §8.1 of the Runbook documents prerequisites, input, output and exit codes.

Authority: `AGENTS.md` (its own `Version:` header is the source of truth for the
current revision); security-reporting policy: `SECURITY.md`.

---

## 1. Architecture decisions (ADRs)

| ADR | Decision | Status | Binding reference |
|---|---|---|---|
| **ADR-001** | HPOS is authoritative for orders; use WooCommerce CRUD for order mutations; no direct SQL against order storage; declare HPOS compatibility | **ACCEPTED / LOCKED** | `AGENTS.md`, WooCommerce HPOS docs |
| **ADR-002** | Custom Zibal REST v1 integration; verify outcome uses `result`; inquiry payment state uses `status`; inquiry `result: 100` is not payment success | **ACCEPTED / LOCKED** | `AGENTS.md`, `docs/ZIBAL-RESEARCH.md` |
| **ADR-003** | WordPress block theme + child theme with RTL requirements | **ACCEPTED / LOCKED** | `AGENTS.md` |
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
  approving reviews is still 0 at PR #119 time; set to 1 after the hardening
  PRs merge, after which a second reviewer is required (GitHub forbids
  self-approval). Secret scanning non-provider patterns and validity checks
  remain disabled by plan/UI and are an owner action.
- **H-04** — Historical process gap (PR #3); no code action.
- **L-11** — `Tested up to: 6.7` cannot be raised honestly without a staging runtime (`UNKNOWN`).
- **L-12** — Parent `style.css` has no CSS (expected for a block theme; not a defect).
- **C-10** — Integration-suite runs and local WordPress/WooCommerce runtime checks exist (`docs/TEST-EVIDENCE.md`); missing evidence is staging/production runtime verification (live URL, HPOS, browser UAT).
- **C-11 (remainder)** — Monitoring/alerting and executed backup→restore drill open; need a runtime.
- **ADR-005** — SMS OTP via Melipayamak approved; `bamero-auth` implementation and deterministic unit tests are merged to main (PR #102 for P1/P3, PR #103 for P6), but the plugin is not deployed and staging/provider/browser verification and owner UAT are pending.

### UNKNOWN

- Staging URL/DB and access; store currency; whether deployment loads Composer's autoloader.
- Melipayamak API contract, sender line, staging credentials, delivery-status and recovery process.
- Tax, shipping, inventory and currency rules for final commerce configuration.
- Production host/deployment mechanism, monitoring, and verified backup/restore.
- Whether a second language storefront is wanted; source of the `[citation:N]` markers.
- pcov coverage-denominator movement with no source change (C-01).
