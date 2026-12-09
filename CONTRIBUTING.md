# Contributing to Bamero

Bamero is a production e-commerce store: WordPress + WooCommerce + HPOS, with a
custom Zibal REST v1 payment integration. This document describes how work
actually gets into `main` here. It is not aspirational — every command and rule
below is one that is already enforced by CI or by `AGENTS.md`.

Read `AGENTS.md` first. It is the binding operating ruleset; this file is the
practical "how do I run it" companion.

## Requirements

- PHP **8.2+** (CI runs 8.2; `composer.json` pins `config.platform.php` to
  `8.2.28` so dependency resolution matches production)
- Composer 2
- No MySQL, no WordPress install and no network are needed to run the test
  suite — the unit tests run against stubs (see [Testing](#testing))

## Getting set up

```bash
composer install
composer check          # lint + phpcs + PHPStan + PHPUnit — the local pre-push gate
```

`composer check` is the pre-push gate. If it exits non-zero, the branch is not
ready.

> **`composer check` is *not* everything CI runs.** CI additionally enforces a
> **coverage floor of `95.00%`** on `Lines`, via
> `bin/check-coverage-floor.php`, and greps PHPUnit's output for a real
> `OK (N tests, N assertions)` summary so an early `exit` cannot report green.
> Neither is reachable from `composer check`: this machine has **no local
> coverage driver**, so `composer test` produces no coverage report at all and
> the floor can only be observed in CI. Read the run's log rather than
> assuming a green `composer check` means a green build. The floor value lives
> in `COVERAGE_FLOOR_PERCENT` — it is a *measured* number held deliberately
> below the current figure, not a target to be nudged upward to make a red run
> pass.

Individual gates:

```bash
composer lint           # php -l over wp-content, tests, bin
composer phpcs          # PHP_CodeSniffer against phpcs.xml.dist
composer analyse        # PHPStan level 6
composer test           # PHPUnit, --testsuite unit
composer validate --strict --no-check-publish   # composer.json + lock sync
```

CI runs all of these on every push and every pull request, plus a Zibal sandbox
smoke test (`request -> verify -> inquiry` against Zibal's real sandbox) and a
Composer dependency audit (`composer audit --locked`, exit 1 on any advisory in
`composer.lock`).

### The coding standard

`phpcs.xml.dist` runs the **full `WordPress` standard** — `WordPress-Core`,
`WordPress-Docs` and `WordPress-Extra` — as `<rule ref="WordPress"/>` at
`phpcs.xml.dist:49`. It did not always: it started as the hand-picked subset of
rules `AGENTS.md` §7 makes non-negotiable (nonce verification, input
sanitisation, safe redirects, escaping, prepared SQL, no direct database
queries) and was **widened in PR #22**. Those security rules are still listed
individually in the ruleset, but only as documentation of intent — `<rule
ref="WordPress"/>` already subsumes them, so do not read the list as the
boundary of what runs. `Generic.Files.OneObjectStructurePerFile` is referenced
separately because the test doubles in `tests/Support/wp-stubs.php` suppress
it.

Two things to know before you "fix" a finding by deleting the rule:

- **PHPCS exits with `errors + warnings`.** A warning fails the build exactly
  like an error, so there is no soft tier.
- **`phpcs.xml.dist` carries deliberate exclusions, each with its reasoning in
  a comment.** They are measured decisions (for example, `ExceptionNotEscaped`
  only fires on `throw`, and this codebase never prints an exception message;
  the real unescaped-`echo` check, `OutputNotEscaped`, stays active). Read the
  comment before widening one — and if you disagree, the comment is the thing
  to argue with.

The standards are registered through `<config name="installed_paths">` in the
ruleset rather than `phpcs --config-set`, because the latter writes into
`vendor/` and would be lost on the next `composer install`.

## Branches and pull requests

- Branch from `main`. Use a descriptive branch name
  (`security-h01-h02-audit`, `zibalgateway-test-layer`, `m04-already-paid-guard`).
- Open a pull request against `main`.
- **Squash merge.** Because of this, commits on a feature branch are *not*
  reachable from `main` after merge. Cite the **PR number and the squash
  commit** in documentation, never a branch SHA — a branch SHA will dangle.
- After a green merge: delete the branch and prune the remote.

### Merge hygiene (the order matters)

1. CI green on the branch head.
2. Merge (squash).
3. Delete the branch, `git fetch --prune`.
4. `git checkout main && git pull --ff-only origin main`.
5. **Verify CI on `main` is green for the merge commit.**
6. Only then start the next feature.

Skipping step 5 means you have not actually verified the merge.

### PR descriptions

Use the PR template. For anything touching payment, auth or database schema,
the description must carry the `AGENTS.md` §5 change gate as five explicit
parts:

1. **Problem statement**
2. **Evidence** — logs, test output, CI run id
3. **Impact assessment**
4. **Test executed** with real input/output
5. **Rollback command**

Human approval is required for database schema changes, auth flow changes and
payment integration changes. A green CI run is not a substitute for that
approval; production deployment is always the project owner's decision.

## Evidence format (mandatory)

Every claim of "this works" must be written as:

```
Input:     [exact request/values]
Action:    [what was executed]
Expected:  [pre-defined outcome]
Actual:    [observed outcome]
Evidence:  [log path or command output]
```

If you cannot produce that, write **`UNKNOWN: [what]`** instead of guessing.
`UNKNOWN` is an acceptable and expected answer; a plausible-sounding guess is
not.

## Testing

Tests live in `tests/Unit` (PHPUnit, `--testsuite unit`). `tests/Support`
holds test doubles.

### The WordPress runtime stub layer

`tests/bootstrap.php` loads the composer autoloader and then
`tests/Support/wp-stubs.php`, which declares `ABSPATH`, the handful of
WordPress/WooCommerce functions the plugin actually calls, and runtime doubles
for `WC_Payment_Gateway` and `WC_Order`. This is what lets `ZibalGateway` and
`WooOrderGatewayAdapter` be executed at all outside WordPress.

Three rules that exist because of hard-won experience — please preserve them:

- **`wp_safe_redirect()` records the URL and throws `SimulatedExit`.** It
  cannot really `exit`, because that would kill PHPUnit. `ZibalGateway` wraps
  its first redirect in `catch ( \Throwable )`, so a throw there falls through
  to the next redirect and **one call path can record more than one URL**.
  Assert on `WpStubs::first_redirect()` — the URL the real code committed to.
- **The `WC_Order` / `WC_Payment_Gateway` doubles mirror WooCommerce's real
  API** (0–1 constructor, `set_total`/`set_currency`/`set_status`/…). PHPStan
  resolves those classes from `php-stubs/woocommerce-stubs` and rejects any
  signature that differs from the real class. A convenient bespoke constructor
  will fail PHPStan, not pass it.
- **`wp-stubs.php` is excluded in `phpstan.neon`.** It necessarily redeclares
  global classes that `woocommerce-stubs` also declares, so analysing it only
  produces false conflicts. The *call sites* in `tests/Unit/*` stay analysed
  against the real signatures, which is the part that matters.

### Prove the test can fail

A new test that passes on its first run proves nothing. For any behavioural
change, run the **mutation**: break the fix deliberately, confirm the new test
fails with a meaningful message, restore, confirm green again. Record both
outputs in the PR description and in `docs/TEST-EVIDENCE.md`.

Wrong-shaped failures are a real hazard. Example: calling `$this->fail()`
inside `catch ( \RuntimeException )` gets swallowed, because PHPUnit's own
`AssertionFailedError` *extends* `\RuntimeException` — the test then reports a
confusing secondary assertion instead of "expected exception was not thrown".
Capture the exception into a variable and assert outside the `try`.

### Do not add an `ABSPATH` guard to autoloadable class files

`Bamero\Zibal\` PSR-4-maps to `wp-content/plugins/bamero-zibal/includes/`, so
PHPUnit autoloads **every** file there. A `defined( 'ABSPATH' ) || exit;` line
in such a file makes PHPUnit print its banner, hit `exit`, and return **exit 0
having run zero tests** — a green CI job proving nothing. Two guards exist
against this (`PluginBootstrapTest::test_autoloadable_includes_files_never_call_exit()`
and a CI grep requiring a real `OK (N tests, N assertions)` summary line);
the guard on the cause is the one to keep.

Only entry files carry the guard. `ZibalGateway.php` is the documented
exception (it extends `WC_Payment_Gateway` and is never autoloaded by tests).

## Static analysis

PHPStan level 6 over `wp-content`, `tests` and `bin` (`phpstan.neon`).
It must report `[OK] No errors`.

Prefer fixing the reported type over suppressing it. When a shape genuinely
needs declaring — for example a fixture array whose `paid` key must be `bool`
so PHPStan can prove a branch reachable — declare the shape rather than
suppressing the rule.

## Security rules that are not negotiable

These come from `AGENTS.md`. Some are now enforced by `composer phpcs` in CI;
the rest are enforced only by review, and are listed as such so nobody assumes
a green build proves them.

**Enforced by CI** (`phpcs.xml.dist` — WordPress security sniffs):

- Escape all output per context: `esc_html()`, `esc_attr()`, `esc_url()`
  (`WordPress.Security.EscapeOutput`)
- Sanitize all input (`WordPress.Security.ValidatedSanitizedInput`)
- Nonce-verify state-changing code
  (`WordPress.Security.NonceVerification`)
- Parameterize all SQL (`WordPress.DB.PreparedSQL`,
  `PreparedSQLPlaceholders`)
- Never write to the posts table directly (`WordPress.DB.DirectDatabaseQuery`)
- No silenced error suppression (`WordPress.PHP.NoSilencedErrors`)

**Enforced by review only** — no automated check exists for these:

- `esc_url()` on every URL (partially covered above; the context rules are not)
- Capability-check every privileged action (`current_user_can()`)
- Never use `__return_true` as a `permission_callback`
- Order updates go through WooCommerce CRUD
  (`$order->update_status()`, `$order->payment_complete()`), never direct SQL
  against order tables — the *absence* of `$wpdb` is visible in review, not
  proven by a rule
- Declare HPOS compatibility in the plugin main file:
  `FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true )`
  — **covered since PR #20** by `tests/Unit/HposCompatibilityTest.php`, which
  asserts the timing (bound to `before_woocommerce_init`, not run at load
  time), the exact arguments, and the `true` flag with `assertSame`. Before
  that PR the call genuinely had no coverage: `woocommerce-stubs` is a
  static-analysis package with no autoload rule, so `class_exists(
  FeaturesUtil::class )` is **false** in the PHPUnit process and removing the
  declaration changed no assertion anywhere. `tests/Support/FeaturesUtilSpy.php`
  is what makes the class exist so the real closure runs and its arguments are
  visible.

### Zibal-specific rules

- Use **`result`** exclusively for the verify outcome (`100` or `201` =
  success)
- Use **`status`** exclusively for the inquiry outcome
- **Never** read `result` from an inquiry call as payment status — a
  `result: 100` on inquiry means the call succeeded, not that the customer paid
- The token must be IP-restricted in the Zibal panel
- Test with `merchant="zibal"` before using real merchant credentials

## Documentation

Eight documents are kept in sync with the code:

| File | What it holds |
|---|---|
| `docs/ADR-005-AUTHENTICATION.md` | Owner-approved Melipayamak SMS-only authentication decision, security deviation, mandatory controls and Gate 4 acceptance evidence. |
| `docs/STANDARDS-AND-COVERAGE-AUDIT.md` | Source-based security, accessibility, responsive UI and release-readiness audit with standards references and repeatable checks. |
| `docs/ADR-005-AUTHENTICATION.md` | Approved SMS-only authentication decision and implementation status. |
| `docs/RELEASE-GATES.md` | The authoritative backlog and gate status. Every item carries an ID (`H-01`, `M-04`, `C-08`, …) and, once closed, the PR that closed it. |
| `docs/TEST-EVIDENCE.md` | Executed evidence in the `Input/Action/Expected/Actual` format, numbered `T-001`, `T-002`, … |
| `docs/RUNBOOK.md` | Day-to-day operations, incident response and rollback. **Partial**: its `UNKNOWN` register lists everything that still needs a runtime. Added in PR #28. |
| `docs/WOO-CLI-RESEARCH.md` | Provenance for the WP-CLI commands this repository cites (official WooCommerce and WP-CLI references, with `UNKNOWN`s). It is the allow-list `DocsIntegrityTest` checks every `wp …` invocation against. |
| `docs/WOO-TEMPLATES-RESEARCH.md` | Provenance for WooCommerce block template filenames, with explicit `UNKNOWN`s |
| `docs/ZIBAL-RESEARCH.md` | Provenance for what Zibal's API sends on a verify and on a callback, quoted from Zibal's own official WooCommerce plugin with its download URL and sha256, plus the official endpoints that were unreachable. It retired the two `UNKNOWN`s about the verify `amount` field and the callback `trackId`. |

When you close a backlog item, move it to the closed table in
`RELEASE-GATES.md` **citing the PR number** — not a branch SHA, because squash
merges make branch SHAs unreachable from `main`.

When you add evidence, append a new `T-0NN` section rather than editing an
old one; the record is a log, not a summary.

### On completion claims

Do not write "done", "complete" or "project completed" while any of these
exist: `TODO`, `FIXME`, a stub, a placeholder, mock-only coverage, a missing
runtime/adapter/test/doc/security/CI/integration piece. The backlog in
`docs/RELEASE-GATES.md` is the definition of "not finished", and several of
its items are blocked on the project owner rather than on effort.

## Commit messages

Conventional commits, matching the existing history:

```
fix(security): refuse to open a Zibal transaction for an already-paid order (M-04)
test(zibal): cover ZibalGateway end to end, including the H-01 redirect
docs: record the ZibalGateway coverage batch, correct stale C-04
ci: pin actions by SHA, add coverage reporting, dependabot, repo hygiene
```

Reference the backlog ID in the subject when there is one. The body should
carry the evidence — inputs, expected, actual, mutation output — because that
is what a future reader needs to know the change was really verified.

## Release engineering

Delivery follows the 8-Gate model (`Gate 0` through `Gate 7`) documented in
`docs/RELEASE-GATES.md`. Several gates are blocked on information only the
project owner can supply (staging URL, store currency, whether the deployment
loads Composer's autoloader). Those are recorded as `UNKNOWN` rather than
assumed.

`README.md` holds the deployment gate checklist and rollback procedure.
