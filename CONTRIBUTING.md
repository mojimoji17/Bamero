# Contributing to Bamero

This is the practical development workflow. Binding constraints are in
[`AGENTS.md`](AGENTS.md); release criteria are in
[`docs/RELEASE-GATES.md`](docs/RELEASE-GATES.md).

## Getting set up

- PHP >= 8.2 and Composer 2.
- Install dependencies with `composer install`.
- Run `composer check` before opening a PR. It runs PHP syntax checks, PHPCS,
  PHPStan level 6 and the PHPUnit unit suite.

`composer check` is not the complete CI workflow. CI also runs Composer
validation, the coverage floor and PHPUnit false-green guard, the Zibal sandbox
contract smoke test, `composer audit --locked`, and the JavaScript storefront UX
tests (`node --test tests/js/bamero-commerce-ux.test.mjs`). CI also runs
`bin/check-coverage-floor.php` (95.00% line floor) and requires a real
`OK (N tests, N assertions)` summary so an early process exit cannot report a
false green. Read the workflow result for the exact commit; never infer CI
success from a local command.

Two guards exist against the historical ABSPATH-exit false green:
`PluginBootstrapTest::test_autoloadable_includes_files_never_call_exit()` and
a CI grep requiring a real `OK (N tests, N assertions)` summary line.

Individual gates:

```sh
composer lint
composer phpcs
composer analyse
composer test
composer validate --strict --no-check-publish
composer check
```

### The coding standard

PHPCS uses the full `WordPress` standard configured in `phpcs.xml.dist`.
Read the rationale beside existing exclusions before changing them. Keep
exclusions narrow and evidence-based; do not disable security-relevant checks
to silence unrelated findings.

## Branches, commits and pull requests

1. Branch from the current `main`; use a descriptive name.
2. Keep changes focused and reviewable. Do not mix unrelated refactors.
3. Use Conventional Commit-style messages and include a backlog ID when relevant.
4. Open a PR to `main`, explain scope/risk and provide the relevant verification.
5. Merge only after required checks for the exact PR head are green and merge
   conflicts are resolved. The repository currently uses squash merges.
6. After merge, verify the merge commit on `main` and confirm its CI result.
   Delete the working branch only after verification.

A green PR run is not proof of production readiness. A merge to `main` is not
a production deployment.

## Testing policy

Choose tests by changed behavior and risk; do not maximize test count for its
own sake.

- Bug fix: add a regression test that fails for the defect when practical.
- New behavior: cover normal, boundary and relevant failure paths.
- Payment, authentication, authorization, replay/idempotency and security
  boundaries: test the security/business invariant, concurrency or abuse case
  where applicable. Use targeted mutation testing when a meaningful mutation
  is available and safe.
- Refactor: retain behavior with relevant tests; add tests only if behavior or
  risk warrants them.
- CSS, content, translation and documentation-only edits: verify the affected
  output; mutation testing is not required.
- If a useful test cannot run because its runtime/service is unavailable, state
  `UNKNOWN` and identify the missing prerequisite. Do not substitute a stub
  result for a live integration claim.

Never delete, weaken, skip or suppress a meaningful test solely to make CI pass.
Do not add a test suite declaration for a directory/suite that does not exist.

## PHP and WordPress standards

- PHPCS uses the repository's `phpcs.xml.dist` and WordPress Coding Standards.
  Read the rationale beside existing exclusions before changing them.
- Do not broadly disable WordPress standards. A new exclusion must be narrow,
  justified by the execution context, and must not remove a real security check.
- PHPStan level 6 over `wp-content`, `tests` and `bin` (`phpstan.neon`). Prefer
  fixing types and declared shapes over suppressions.
- Keep test doubles aligned with the WordPress/WooCommerce APIs they represent.
  A stubbed unit test proves only the behavior exercised through that stub.

## Evidence and PR description

Include:
- What changed and why.
- Risk/impact and any compatibility or data implications.
- Exact checks run and their observed result (command, exit code, concise output).
- What was not tested and why.
- Recovery/rollback steps only when the change can affect code, configuration,
  data or external behavior; document how new orders/payments/data are preserved.

For live integration or release verification, use:

```text
Input:
Action:
Expected:
Actual:
Evidence:
```

Use `UNKNOWN: <item>` for unavailable evidence. Do not edit old test-evidence
entries to make history look current; append new evidence records.

## Security and commerce invariants

- Escape output by context; validate/sanitize inputs; parameterize SQL.
- Every REST route has an appropriate permission callback. Public routes still
  need validation and abuse controls; privileged actions require capabilities.
- Nonces mitigate CSRF for applicable cookie-authenticated requests; they are
  not authentication or authorization.
- Use WooCommerce CRUD for order changes; never write order tables directly.
- Zibal verify outcome comes from `result`; inquiry payment state comes from
  `status`. An inquiry `result: 100` is not payment success.
- Preserve duplicate-payment protection, callback idempotency, amount/order
  binding, audit logging and secret hygiene.
- Preserve HPOS compatibility declarations and tests.

See `AGENTS.md` and the relevant ADR/research record for full constraints.

## Documentation ownership

Nine documents are kept in sync with the code:

| Document | Owns |
| `AGENTS.md` | Binding agent and architecture/security constraints |
| `CONTRIBUTING.md` | Local workflow, tests and PR evidence |
| `SECURITY.md` | Security reporting and security posture |
| `docs/RELEASE-GATES.md` | Release gates, blockers and current readiness |
| `docs/RUNBOOK.md` | Operational procedures and recovery |
| `docs/TEST-EVIDENCE.md` | Append-only record of executed evidence |
| `docs/ADR-005-AUTHENTICATION.md` | Owner-approved authentication/product decision |
| `docs/STANDARDS-AND-COVERAGE-AUDIT.md` | Standards scope and reproducible quality audit |
| `docs/WOO-CLI-RESEARCH.md` | Verified WP-CLI command provenance |
| `docs/WOO-TEMPLATES-RESEARCH.md` | Verified WooCommerce template provenance |
| `docs/UIUX-AUDIT.md` | UI/UX audit and redesign plan |
| `docs/ZIBAL-RESEARCH.md` | Verified Zibal API contract provenance |

Each requirement has one authoritative home. Other documents should link to it
rather than restating it with a different threshold or interpretation.
