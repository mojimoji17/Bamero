# BAMERO — Release Engineering & Gate 0 Project Definition

Status: **Gate 0 Partially Complete (Blocked items isolated; unblocked foundation/CI work ready for Gate 1)**  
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
| **Gate 5 — Quality** | End-to-end verification & performance/security gates | `tests/Integration/`, UAT sign-off, load test (`Checkout P95 < 3s`, `Add-to-cart error < 0.5%`), security audit | Zero critical/high security findings; P95/error targets met on staging; UAT signed off | Hold release; fix & re-verify before Gate 6 | QA / Security / Principal Eng |
| **Gate 6 — Production Readiness** | Operational safety before traffic | Verified backup & **tested restore**, monitoring & alerting, Zibal IP-restricted token, `DISALLOW_FILE_EDIT=true`, uploads PHP block, Runbook | Executed restore drill succeeds; alerts fire in test; all `README.md` Deployment Gate items verified | Keep production in maintenance; do not cut over | DevOps / Release Eng |
| **Gate 7 — Go-Live** | Controlled cutover & hypercare | Change freeze, tagged release, production smoke test, hypercare monitoring | Post-deploy smoke test passes; HPOS sync clean; P95 & error metrics stable through hypercare | Maintenance mode -> restore pre-deploy DB -> `git` revert tag -> `wp wc cot sync --status` -> smoke test | Release Manager + Owner (`AGENTS.md` §9) |
