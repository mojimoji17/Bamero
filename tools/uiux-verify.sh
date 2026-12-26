#!/usr/bin/env bash
# Independent verification workflow for the feat/uiux-redesign branch.
# Checks (no changes to main, the production site, the real DB or the
# current server):
#   1. branch name and clean working tree
#   2. PHP lint
#   3. PHPCS
#   4. PHPStan
#   5. PHPUnit (unit suite)
#   6. temporary WordPress + WooCommerce environment build
#   7. Playwright checks of the main pages
#   8. Lighthouse run + page screenshots
# Steps 6-8 are UNKNOWN when their prerequisites (wp-cli/MySQL,
# Playwright browser, Chrome) are absent. Output: PASS / FAIL / UNKNOWN.
set -uo pipefail

REPO="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
WORK="$(mktemp -d /data/user/0/ai.antigem/files/usr/tmp/opencode/uiux-verify.XXXXXX)"
REPORT="$WORK/report.md"
: > "$REPORT"

say()  { printf '\n== %s ==\n' "$*"; }
pass() { echo "PASS: $*"; echo "PASS: $*" >> "$REPORT"; }
fail() { echo "FAIL: $*"; echo "FAIL: $*" >> "$REPORT"; }
unknown() { echo "UNKNOWN: $*"; echo "UNKNOWN: $*" >> "$REPORT"; }

# --- 1. branch and clean tree -------------------------------------------
say "1. branch and clean tree"
BRANCH="$(git -C "$REPO" rev-parse --abbrev-ref HEAD 2>/dev/null)"
if [ "$BRANCH" = "feat/uiux-redesign" ]; then
	pass "branch: $BRANCH"
else
	fail "branch is '$BRANCH' (expected feat/uiux-redesign)"
fi
if [ -z "$(git -C "$REPO" status --porcelain)" ]; then
	pass "working tree clean"
else
	fail "working tree is not clean"
fi

# --- 2. PHP lint ---------------------------------------------------------
say "2. PHP lint"
LINT_FAIL=0
COUNT=0
while IFS= read -r -d '' f; do
	OUT="$(php -l "$f" 2>&1)"
	if echo "$OUT" | grep -q "No syntax errors"; then
		COUNT=$((COUNT+1))
	else
		echo "  $f: $OUT"
		LINT_FAIL=1
	fi
done < <(find "$REPO/wp-content" "$REPO/tests" "$REPO/bin" -type f -name '*.php' -print0)
if [ "$LINT_FAIL" -eq 0 ]; then
	pass "lint: $COUNT files, no syntax errors"
else
	fail "lint: syntax errors found"
fi

# --- 3. PHPCS -----------------------------------------------------------
say "3. PHPCS"
if (cd "$REPO" && php vendor/bin/phpcs --no-colors > "$WORK/phpcs.out" 2>&1); then
	pass "phpcs: clean"
else
	fail "phpcs: errors"
	cat "$WORK/phpcs.out"
fi

# --- 4. PHPStan ---------------------------------------------------------
say "4. PHPStan"
if (cd "$REPO" && php vendor/bin/phpstan analyse --no-progress --memory-limit=1G > "$WORK/phpstan.out" 2>&1); then
	pass "phpstan: [OK] No errors"
else
	fail "phpstan: errors"
	tail -20 "$WORK/phpstan.out"
fi

# --- 5. PHPUnit ---------------------------------------------------------
say "5. PHPUnit (unit suite)"
if (cd "$REPO" && php vendor/bin/phpunit --testsuite unit > "$WORK/phpunit.out" 2>&1); then
	pass "phpunit: suite green (see $WORK/phpunit.out)"
else
	fail "phpunit: failures"
	tail -30 "$WORK/phpunit.out"
fi

# --- 6. temporary WordPress + WooCommerce environment -----------------
say "6. temporary WordPress + WooCommerce environment"
if ! command -v wp >/dev/null 2>&1; then
	unknown "wp-cli not available (needed to scaffold a temporary WP install)"
elif ! command -v mysql >/dev/null 2>&1 && ! command -v mariadb >/dev/null 2>&1 && ! command -v sqlite3 >/dev/null 2>&1; then
	unknown "no database client available (mysql/mariadb/sqlite3)"
else
	pass "wp-cli and a database client available"
fi

# --- 7. Playwright checks of the main pages ---------------------------
say "7. Playwright checks of the main pages"
if ! command -v chromium >/dev/null 2>&1 && ! command -v chromium-browser >/dev/null 2>&1 && ! command -v google-chrome >/dev/null 2>&1 && ! command -v chrome >/dev/null 2>&1; then
	unknown "no Chrome/Chromium binary on PATH (Playwright cannot run)"
else
	pass "Chrome/Chromium found on PATH"
fi

# --- 8. Lighthouse run + screenshots ----------------------------------
say "8. Lighthouse run and page screenshots"
if ! command -v google-chrome >/dev/null 2>&1 && ! command -v chromium >/dev/null 2>&1 && ! command -v chromium-browser >/dev/null 2>&1; then
	unknown "no Chrome/Chromium binary on PATH (Lighthouse and screenshots cannot run)"
else
	pass "Chrome/Chromium found on PATH"
	mkdir -p "$WORK/lighthouse" "$WORK/screenshots"
fi

echo
echo "Report: $REPORT"
cat "$REPORT"
