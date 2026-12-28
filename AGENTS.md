# Bamero — Agent Operating Rules
Version: 2.5.0
Project: WordPress + WooCommerce + PHP

This file defines binding repository rules. Apply the least costly control that
reliably manages the risk. A rule is mandatory only where marked MUST/MUST NOT;
examples and recommendations are not release gates.

## 1. Authority and scope
- Owner-approved ADRs and explicit owner decisions govern product/architecture.
- This file owns agent conduct and non-negotiable engineering constraints.
- `CONTRIBUTING.md` owns the practical development workflow.
- `docs/RELEASE-GATES.md` owns release criteria and current blockers.
- `docs/RUNBOOK.md` owns operational procedures.
- Other documents may explain or link to a rule; they must not create a conflicting copy.
- When documents conflict, stop the affected operation, report the conflict and use
  the most conservative safe behavior. Do not silently reinterpret an owner decision.
- Rules apply to the changed surface and its dependencies, not indiscriminately to
  unrelated files or future hypothetical systems.

## 2. Non-negotiable project constraints
- Order storage: WooCommerce HPOS. Read/write orders through WooCommerce CRUD;
  never write order data directly to posts or HPOS tables.
- Payment: the custom Zibal REST v1 integration; do not replace it with a gateway
  plugin without an approved architecture decision.
- Theme: single WordPress block theme (`bamero`), no child theme, with the existing RTL requirements and one canonical project stylesheet/design system (ADR-003).
- PHP baseline: >= 8.2, consistent with Composer and CI.
- Preserve the existing architecture unless the owner approves an ADR change.

## 3. Security and payment invariants
- Escape output for its actual context; validate and sanitize input according to
  its type and intended use. Sanitization is not authorization.
- Parameterize SQL. Prefer WordPress/WooCommerce APIs where they provide the
  required operation; direct SQL against order storage is prohibited.
- Every REST route MUST declare a `permission_callback` appropriate to its
  audience and operation. Public access may be intentional, but still requires
  input validation, abuse controls and safe output. Privileged operations MUST
  enforce the relevant capability server-side.
- Verify a nonce for state-changing browser/AJAX requests and for cookie-authenticated
  REST requests where it provides CSRF protection. A nonce is not authentication,
  authorization, or a substitute for a capability check. Do not require a cookie
  nonce for routes authenticated by a different mechanism unless the platform
  contract requires it.
- State-changing operations must be protected against replay/duplicate execution
  where the business consequence requires it.
- Zibal: use `result` for verify outcomes; use `status` for inquiry payment
  state. An inquiry `result: 100` means the inquiry request succeeded, not that
  the order was paid. Never mark an order paid without validating the applicable
  provider response and amount/order binding.
- Update orders only through WooCommerce CRUD (for example
  `payment_complete()` / `update_status()`). Preserve idempotency and auditability.
- Keep credentials and tokens out of source, logs, responses and committed evidence.
  Use deployment secrets and HTTPS for provider calls.
- A plugin that interacts with orders must declare and test HPOS compatibility
  in the plugin bootstrap as required by WooCommerce.

## 4. Authentication decision
Customer authentication is an owner-approved SMS OTP product decision using
Melipayamak only. Do not silently add another delivery factor or change this
decision. The feature is not implemented/production-ready unless repository
evidence says otherwise. OTPs must be unpredictable, single-use, short-lived,
stored as secure hashes and consumed atomically; enforce send/attempt limits,
enumeration resistance, safe provider failure, secure sessions and recovery.
Never log OTPs, provider secrets or full phone numbers.

SMS-only has a documented deviation from OWASP ASVS 5.0.0 V6.6.1 Level 2's
stronger-method expectation. Do not claim conformance to that requirement.
Keep the deviation and compensating controls explicit; this does not waive the
remaining applicable security requirements.

## 5. Change control
- Make the smallest change that fully addresses the requested behavior.
- Do not change production directly. Work on a branch and use the repository's
  review/CI path. A merge to `main` is not a production deployment.
- Owner approval is required before changing payment behavior/integration,
  authentication behavior/product decision, database schema, or a locked ADR.
- Documentation-only changes do not need a fictional runtime rollback plan.
  For code/config/data changes, describe recovery proportional to the actual
  failure mode and preserve new customer/order/payment data.
- Do not perform destructive operations, deploy, rotate credentials or alter
  external services unless specifically authorized.

## 6. Verification and evidence
- Run checks that cover the changed behavior and its relevant integration
  boundaries. Report exact commands, exit status and observed result.
- A passing test suite is evidence only for what it executes; unit stubs do not
  prove live WordPress, WooCommerce, database, browser, provider or deployment behavior.
- New regression tests are expected for meaningful bug fixes. Test failure-before-fix
  is useful when it can be reproduced safely and cheaply; it is not a universal
  requirement for every edit.
- Use targeted mutation testing for high-risk logic (payment state, duplicate
  processing, authentication, permissions, security boundaries) when a meaningful
  mutation can be made. Do not require mutation testing for documentation, CSS,
  translations, mechanical refactors or low-risk changes.
- Preserve CI's real-test-summary guard, dependency audit, coverage floor and
  pinned Actions. Never weaken/delete a test or gate merely to obtain a green run.
- Record live/release checks as Input / Action / Expected / Actual / Evidence.
  For ordinary code edits, concise command/output evidence is sufficient.
- Mark unavailable evidence `UNKNOWN`; do not turn missing infrastructure into
  a pass or invent an observed result.

## 7. Quality and proportionality
- Keep PHPStan level 6, PHPUnit, PHPCS/WordPress standards and the current
  coverage floor unless measured evidence justifies a narrowly scoped change.
- Prefer fixing a real finding over suppressing it. A PHPCS exclusion requires
  a specific path/scope, reason, and confirmation that the relevant security
  behavior remains covered.
- Do not impose universal role titles, ceremony, toolchains or test types that
  the repository does not use. One maintainer can satisfy review/approval duties
  without pretending an organizational team exists.
- Performance thresholds are release gates only when the metric, environment,
  workload, sample size, measurement window and acceptance rule are defined and
  reproducible. Otherwise record them as goals/unknowns, not PASS/FAIL gates.
- Responsive/accessibility verification must target applicable standards and
  representative flows/viewports. Do not require arbitrary device-count matrices.
  For WCAG reflow, include the applicable 320 CSS px width test, subject to the
  standard's exceptions, and test keyboard/focus/contrast where relevant.

## 8. Unknowns and communication
If a fact, environment, external contract or result is unavailable, state
`UNKNOWN: <specific item>`. Continue independent work; stop only the action
that depends on it. Distinguish observed fact, inference and recommendation.
Do not claim success without evidence.

## 9. Release authority
The owner decides whether a release is approved and whether production deployment
may occur. The agent may prepare, test, commit and merge an authorized change
through the repository workflow, but must not infer production approval from
a successful merge.

## 10. Necessity gate — before any state-changing action (MUST)
Before any edit, state-changing command, feature or claim, answer these questions
in order, with searched evidence — not memory. Each question has one passing
answer; proceed only when every question passes. A failed or `UNKNOWN` answer
stops that action — state `UNKNOWN: <specific item>` and do only independent
proven work.

**Exempt from this gate:** read-only searches (code, tests, docs, git history,
open PRs/issues, API reads) — they are how the evidence is gathered;
documented setup and workflow commands for in-scope, owner-authorized work
(their list lives in CONTRIBUTING.md, which owns workflow per §1) — Q2's owner
decision is the named need, and defect reproduction is not required for them;
factual reporting of a check's observed result when that check was actually run
(with command and output as evidence), which is not an unsupported success claim
(§6); and controlled temporary code changes made only for mutation testing and
restored afterward (§7). The §6 requirement to report exact commands and
observed results is unaffected.

1. **Already done?** PASS = searched and confirmed it does not already exist or
   work. If it is already done, stop: MUST NOT redo or re-change it (the
   mutation-testing exemption above still applies).
2. **Proven necessary?** PASS = a concrete defect or missing acceptance is named
   (owner decision, spec, failing evidence, or source inspection). Without it,
   MUST NOT add the feature/fix.
3. **Proven and repeatable?** PASS = the documented, current, repeatable method
   (repository tooling, upstream docs/source) reproduces the problem and will
   re-verify the result with the same inputs; OR the defect is established by
   source inspection when a safe, repeatable reproduction is unavailable, in
   which case verification is proportionate to the change (§6); OR, for an
   owner-authorized change that fixes no defect (Q2's owner decision is the
   need), a documented, current, repeatable repository check confirms the
   stated result with the same inputs (§6: report the command and its observed
   output). Unrepeatable without any basis = `UNKNOWN`, not a pass.
4. **Best reliable method?** PASS = current docs/source were checked and no
   simpler, newer, more reliable method exists — or it was adopted. No new
   toolchain, framework, redesign or extra gate without explicit owner approval.
5. **100% required?** PASS = every line changed is strictly required for the
   proven need. No opportunistic refactors, display work, or unrelated cleanup.
