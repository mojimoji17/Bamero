<!--
Bamero PR template.

For payment, authentication, schema or locked-ADR changes, complete section 2
and obtain owner approval before implementation/merge as required by AGENTS.md.
For unavailable evidence, write "UNKNOWN: <what>" - do not guess.

Batches are squash-merged, so your branch SHAs will NOT be reachable from
main afterwards. Cite PR numbers, not branch SHAs, in any docs you update.
-->

## 1. What changed and why

<!-- Problem statement. One or two sentences, plus the backlog ID if there is
one (H-01, M-04, C-08, ...). The authoritative backlog is
docs/RELEASE-GATES.md. -->

## 2. Owner approval (AGENTS.md §5 Change control) — REQUIRED for payment / auth / DB schema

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

**Rollback command / recovery (when applicable; write N/A for docs-only changes)**

## 3. Evidence (AGENTS.md §6 Verification and evidence)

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

## 4. Targeted mutation proof (risk-based)

<!-- Use for high-risk behavior when a meaningful, safe mutation is available
(payment state, authentication, permissions, replay/idempotency). Not required
for docs, CSS, translations, mechanical refactors or low-risk edits. -->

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

## 7. Recovery notes (when applicable)

<!-- Describe the narrowest safe recovery for code/config/data changes. Preserve
orders and payments created after deployment. Database restore is exceptional,
not the default. Docs-only changes: N/A. -->

## AGENTS.md §5 — Change control

<!--
Production deployment decision belongs to the project owner. Agent provides
evidence; human decides.
-->
