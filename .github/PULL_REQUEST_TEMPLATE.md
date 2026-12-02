<!--
Bamero PR template.

For anything touching payment, auth, or database schema, section 2 is
MANDATORY (AGENTS.md §5 Change Gate). If you cannot fill in a section with
real executed evidence, write "UNKNOWN: <what>" - do not guess.

Batches are squash-merged, so your branch SHAs will NOT be reachable from
main afterwards. Cite PR numbers, not branch SHAs, in any docs you update.
-->

## 1. What changed and why

<!-- Problem statement. One or two sentences, plus the backlog ID if there is
one (H-01, M-04, C-08, ...). The authoritative backlog is
docs/RELEASE-GATES.md. -->

## 2. Change gate (AGENTS.md §5) — REQUIRED for payment / auth / DB schema

<!-- Delete this whole section if the change touches none of those. -->

**Problem statement**

**Evidence** (logs, test output, CI run id)

**Impact assessment**

**Test executed** — Input / Action / Expected / Actual:

```
Input:
Action:
Expected:
Actual:
Evidence:
```

**Rollback command**

## 3. Evidence (AGENTS.md §6)

<!-- Paste real output. Every claim needs an executed test, CI log,
phpstan/phpunit/lint output, PR link, or commit SHA. Otherwise write
"UNKNOWN: <what>". -->

| Gate | Input | Expected | Actual | exit |
|---|---|---|---|---|
| `php -l` | | 0 errors | | |
| PHPStan level 6 | | no errors | | |
| PHPUnit | | pass | | |
| `composer validate --strict` | | valid | | |

**Local counts:** `lint N files, errors: X` / `PHPStan: …` / `PHPUnit: OK (N tests, N assertions)`

## 4. Mutation proof

<!-- A new test that passes on first run proves nothing. Break the fix
deliberately, show the test fails with a meaningful message, restore, show
green. Paste both outputs. Skip only if this PR adds no behaviour. -->

**Mutation applied:**

**Fails with:**

**Restored:**

## 5. Impact assessment

- [ ] Database schema change — **human approval required**
- [ ] Auth flow change — **human approval required**
- [ ] Payment integration change — **human approval required**
- [ ] Docs updated (`docs/RELEASE-GATES.md`, `docs/TEST-EVIDENCE.md`)
- [ ] Backlog item moved to the closed table citing **this PR number**
- [ ] No production behaviour change (test-only / docs-only)

## 6. Deliberately not done

<!-- Honest scope. What did you look at and leave alone, and why? What is
still UNKNOWN? Completion may not be claimed while any backlog item is open. -->

## 7. Rollback

<!-- Exact command(s). `git revert <range>` is the normal answer. -->

## AGENTS.md §5 note

<!--
Production deployment decision belongs to the project owner. Agent provides
evidence; human decides.
-->
