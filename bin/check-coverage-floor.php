<?php
/**
 * Enforce the measured line-coverage floor against a `--coverage-text` report.
 *
 * Run: php bin/check-coverage-floor.php phpunit.out
 *
 * Why this exists: docs/RELEASE-GATES.md's C-01 row recorded "coverage is now
 * measured on every run, but no threshold is enforced - there is still no
 * honest baseline to enforce". Four CI runs then printed the same number, so
 * the baseline stopped being an estimate and became a measurement, and the
 * gap closed. This is a guard against a class of change (a code path quietly
 * leaving the suite), not a score - see the rationale beside the constant.
 *
 * It deliberately fails when the report cannot be read or cannot be parsed:
 * a checker that passes on missing input is the same false green as the
 * PHPUnit banner guard in .github/workflows/ci.yml.
 *
 * @package Bamero
 */

declare(strict_types=1);

namespace Bamero\Tools;

// CLI-only tool: the entry point is guarded by PHP_SAPI === 'cli' and by
// realpath( $argv[0] ) === __FILE__, so requiring this file from a test runs
// no code at all. fwrite() writes a status line to a terminal; esc_html() and
// WP_Filesystem do not exist in that context, and escaping terminal output
// would be wrong. Excluded for this file only.
// phpcs:disable WordPress.Security.EscapeOutput

/**
 * Minimum accepted line coverage, in percent of executable lines.
 *
 * MEASURED BASELINE: 96.53% (417/432), printed identically by four CI runs -
 * 47284246405, 47286099290, 47286623702 (PR #24) and 47286918592 (main) - so
 * this is not a guess and not a target, it is the value the suite actually
 * produces today.
 *
 * WHY 95.00 AND NOT SOMETHING TIGHTER: the denominator itself has moved
 * without any source change (435 -> 432, recorded as an UNKNOWN in
 * docs/TEST-EVIDENCE.md T-020), and at T = 432 a single line is worth 0.23
 * points. A floor set inside that noise would go red for reasons nobody could
 * diagnose, and a gate that cries wolf is worse than no gate. 1.53 points of
 * headroom absorbs roughly six lines of movement while still failing the
 * change this exists to catch: dropping a whole code path from the suite
 * (CurlTransport alone is 31 lines, ~7 points).
 *
 * Tighten it once the denominator UNKNOWN is resolved; do not widen it to make
 * a red build go green.
 */
const COVERAGE_FLOOR_PERCENT = 95.0;

/**
 * Read the `Lines` figure out of the `Summary:` block of a coverage report.
 *
 * Per-class blocks carry their own `Lines:` lines (e.g. `Lines: 96.88% ( 31/ 32)`),
 * so scanning stops at the first `Lines:` after `Summary:` rather than taking
 * whichever match comes first in the file.
 *
 * @return array{printed: float, covered: int, total: int}|null Null when the
 *                                                            report has no
 *                                                            Summary block.
 */
function parse_summary_lines( string $report ): ?array {
	$lines = preg_split( '/\r\n|\r|\n/', $report );
	if ( ! is_array( $lines ) ) {
		return null;
	}

	$in_summary = false;
	foreach ( $lines as $line ) {
		if ( ! $in_summary ) {
			if ( 'Summary:' === trim( $line ) ) {
				$in_summary = true;
			}
			continue;
		}

		$trimmed = trim( $line );
		if ( '' === $trimmed ) {
			break;
		}

		if ( 1 === preg_match( '/^Lines:\s+([0-9]+(?:\.[0-9]+)?)%\s+\(([0-9]+)\/([0-9]+)\)/', $trimmed, $m ) ) {
			return array(
				'printed' => (float) $m[1],
				'covered' => (int) $m[2],
				'total'   => (int) $m[3],
			);
		}
	}

	return null;
}

/**
 * Measure one coverage report against the floor and say why.
 *
 * Returns code 0 only for a report that was read, parsed and measured at or
 * above the floor. Every other outcome - missing file, unreadable file, no
 * Summary block, zero executable lines, below the floor - returns code 1 with
 * a message that names the reason, so the caller never has to invent one.
 *
 * @param string $path  Path to the `--coverage-text` output.
 * @param float  $floor Floor in percent.
 * @return array{code: int, message: string}
 */
function coverage_floor_verdict( string $path, float $floor ): array {
	if ( ! is_file( $path ) ) {
		return array(
			'code'    => 1,
			'message' => "::error::Coverage floor: no report at {$path}. Refusing to pass without a measurement.",
		);
	}

	$report = file_get_contents( $path );
	if ( false === $report ) {
		return array(
			'code'    => 1,
			'message' => "::error::Coverage floor: {$path} exists but could not be read. Refusing to pass without a measurement.",
		);
	}

	$summary = parse_summary_lines( $report );
	if ( null === $summary ) {
		return array(
			'code'    => 1,
			'message' => "::error::Coverage floor: no 'Summary:' / 'Lines: N% (C/T)' block in {$path}. The coverage report is missing or malformed, so nothing was measured.",
		);
	}

	if ( $summary['total'] <= 0 ) {
		return array(
			'code'    => 1,
			'message' => '::error::Coverage floor: report lists 0 executable lines. Nothing was measured.',
		);
	}

	// Derived from covered/total rather than from the printed, rounded value,
	// so the decision does not depend on how many decimals the reporter chose.
	$percent = 100 * $summary['covered'] / $summary['total'];
	$line    = sprintf(
		'Coverage: %.2f%% (%d/%d), floor %.2f%%',
		$percent,
		$summary['covered'],
		$summary['total'],
		$floor
	);

	if ( $percent + 0.0000001 < $floor ) {
		return array(
			'code'    => 1,
			'message' => '::error::' . $line . ' - FAILED, coverage fell below the floor.',
		);
	}

	return array(
		'code'    => 0,
		'message' => $line . ' - passed.',
	);
}

/**
 * CLI entry point.
 *
 * @param list<string> $argv
 */
function coverage_floor_main( array $argv ): int {
	$path = $argv[1] ?? '';
	if ( '' === $path ) {
		fwrite( STDERR, "Usage: php bin/check-coverage-floor.php <coverage-text-file>\n" );

		return 1;
	}

	$verdict = coverage_floor_verdict( $path, COVERAGE_FLOOR_PERCENT );
	fwrite( STDERR, $verdict['message'] . "\n" );

	return $verdict['code'];
}

// Entry point: fires only when this file IS the executed script, never when a
// test require()s it - which is what makes the exit below safe to have at all
// (reaching an exit from inside the PHPUnit process is the G-01 false green).
if ( PHP_SAPI === 'cli' && isset( $argv[0] ) && realpath( $argv[0] ) === __FILE__ ) {
	exit( coverage_floor_main( $argv ) );
}
