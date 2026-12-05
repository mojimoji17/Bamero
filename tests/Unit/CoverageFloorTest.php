<?php
/**
 * The CI coverage floor must exist, must parse a real report, and must fail.
 *
 * docs/RELEASE-GATES.md's C-01 row recorded that coverage was measured but
 * nothing enforced it. This file proves three separate things, because each
 * one can break silently:
 *
 *   1. the parser reads the SUMMARY figure, not a per-class one;
 *   2. the comparison actually rejects a number below the floor;
 *   3. the CLI entry point fires at all when the file is executed - if the
 *      `realpath( $argv[0] ) === __FILE__` guard never matched, the script
 *      would exit 0 without checking anything, which is the G-01 false green
 *      all over again, this time in the checker itself.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class CoverageFloorTest extends TestCase {

	private const WORKFLOW = '.github/workflows/ci.yml';
	private const CHECKER  = 'bin/check-coverage-floor.php';

	public static function setUpBeforeClass(): void {
		require_once dirname( __DIR__, 2 ) . '/' . self::CHECKER;
	}

	/**
	 * The floor is a documented measurement, not a number rounded up until the
	 * build went green. Pinning it means changing the gate is a deliberate,
	 * reviewed edit rather than a side effect of something else.
	 *
	 * Input:    the constant declared in bin/check-coverage-floor.php
	 * Action:   read it
	 * Expected: 95.0, the value documented beside it and in T-021
	 * Actual:   see assertion
	 */
	public function test_the_floor_is_the_documented_value(): void {
		$this->assertSame( 95.0, \Bamero\Tools\COVERAGE_FLOOR_PERCENT );
	}

	/**
	 * A per-class block carries its own `Lines:` line. Reading the wrong one
	 * would gate on `CurlTransport`'s 31/32 instead of the suite's 417/432.
	 *
	 * Input:    the exact Summary block CI prints (run 47286623702), followed
	 *           by real per-class lines with deliberately different numbers
	 * Action:   \Bamero\Tools\parse_summary_lines()
	 * Expected: 417/432, printed 96.53 - never 31/32 or 17/17
	 * Actual:   see assertions
	 */
	public function test_the_summary_figure_is_read_and_not_a_per_class_one(): void {
		$report = <<<'TEXT'
 Code Coverage Report:
  2026-12-04 06:49:03

 Summary:
  Classes: 70.00% (7/10)
  Methods: 89.74% (35/39)
  Lines:   96.53% (417/432)

Bamero\Commerce\RialConverter
  Methods: 100.00% ( 2/ 2)   Lines: 100.00% ( 17/ 17)
Bamero\Zibal\CurlTransport
  Methods:  66.67% ( 2/ 3)   Lines:  96.88% ( 31/ 32)
Bamero\Zibal\WcAuditLogger
  Methods:   0.00% ( 0/ 1)   Lines:  75.00% (  3/  4)
TEXT;

		$parsed = \Bamero\Tools\parse_summary_lines( $report );

		if ( null === $parsed ) {
			self::fail( 'The Summary block must be found.' );
		}

		$this->assertSame( 417, $parsed['covered'] );
		$this->assertSame( 432, $parsed['total'] );
		$this->assertSame( 96.53, $parsed['printed'] );
	}

	/**
	 * Input:    a report with output but no `Summary:` block
	 * Action:   \Bamero\Tools\parse_summary_lines()
	 * Expected: null, so the caller can refuse to pass
	 * Actual:   see assertion
	 */
	public function test_a_report_without_a_summary_block_is_rejected(): void {
		$this->assertNull( \Bamero\Tools\parse_summary_lines( "PHPUnit 11.5.58\nOK (150 tests, 845 assertions)\n" ) );
	}

	/**
	 * Input:    an empty report
	 * Action:   \Bamero\Tools\parse_summary_lines()
	 * Expected: null rather than a zeroed array that would divide by zero
	 * Actual:   see assertion
	 */
	public function test_an_empty_report_is_rejected(): void {
		$this->assertNull( \Bamero\Tools\parse_summary_lines( '' ) );
	}

	/**
	 * Input:    reports at 96.53%, exactly 95.00%, 94.90% and 0.00%
	 * Action:   \Bamero\Tools\coverage_floor_verdict()
	 * Expected: 0, 0, 1, 1 - the floor is inclusive and everything below it fails
	 * Actual:   see assertions
	 */
	public function test_the_verdict_passes_at_or_above_the_floor_and_fails_below_it(): void {
		$cases = array(
			'current baseline 96.53%' => array( 417, 432, 0 ),
			'exactly the floor'       => array( 95, 100, 0 ),
			'one point below'         => array( 94, 100, 1 ),
			'nothing covered'         => array( 0, 432, 1 ),
		);

		foreach ( $cases as $label => $case ) {
			list( $covered, $total, $expected ) = $case;
			$path                               = self::write_report( sprintf( " Summary:\n  Lines:   %.2f%% (%d/%d)\n", 100 * $covered / $total, $covered, $total ) );
			$verdict                            = \Bamero\Tools\coverage_floor_verdict( $path, 95.0 );

			$this->assertSame( $expected, $verdict['code'], "Case: {$label}. Message: {$verdict['message']}" );
			$this->assertStringContainsString( 'Coverage:', $verdict['message'], "Case: {$label} must explain itself." );
		}
	}

	/**
	 * A checker that passes when there is nothing to check is the false green
	 * this whole guard exists to prevent.
	 *
	 * Input:    a path that does not exist, and a file with no Summary block
	 * Action:   \Bamero\Tools\coverage_floor_verdict()
	 * Expected: code 1 for both, each message naming its own reason
	 * Actual:   see assertions
	 */
	public function test_a_missing_or_unparsable_report_fails_instead_of_passing(): void {
		$missing        = \Bamero\Tools\coverage_floor_verdict( sys_get_temp_dir() . '/bamero-no-such-report.out', 95.0 );
		$malformed_path = self::write_report( "something happened\nnothing was measured\n" );
		$malformed      = \Bamero\Tools\coverage_floor_verdict( $malformed_path, 95.0 );

		$this->assertSame( 1, $missing['code'], 'A missing report must fail.' );
		$this->assertSame( 1, $malformed['code'], 'A report with no Summary block must fail.' );
		$this->assertStringContainsString( 'no report at', $missing['message'] );
		$this->assertStringContainsString( 'Summary', $malformed['message'] );
	}

	/**
	 * The guard itself must be armed. This is the test that fails if someone
	 * deletes the invocation from the workflow, which no unit test of the
	 * parser could ever notice.
	 *
	 * Input:    .github/workflows/ci.yml
	 * Action:   look for the false-green guard and the floor invocation
	 * Expected: both present, floor invoked after the guard
	 * Actual:   see assertions
	 */
	public function test_ci_invokes_the_floor_check_after_the_false_green_guard(): void {
		$workflow = (string) file_get_contents( dirname( __DIR__, 2 ) . '/' . self::WORKFLOW );

		$guard = strpos( $workflow, "grep -qE '^OK \\(" );
		$floor = strpos( $workflow, 'php ' . self::CHECKER . ' phpunit.out' );

		$this->assertNotFalse( $guard, 'The false-green guard must stay in the PHPUnit step.' );
		$this->assertNotFalse( $floor, 'CI must invoke the coverage floor check on phpunit.out.' );
		$this->assertGreaterThan( $guard, $floor, 'The floor check must run after the false-green guard has confirmed tests actually ran.' );
	}

	/**
	 * Prove the entry point fires when the file IS executed - and that it
	 * refuses to pass on a report below the floor.
	 *
	 * Input:    `php bin/check-coverage-floor.php <report>` spawned as a real
	 *           process, with a passing report, a failing report, and no argument
	 * Action:   proc_open(), read the exit code
	 * Expected: 0, 1, 1 respectively
	 * Actual:   see assertions
	 */
	public function test_the_cli_entry_point_fires_and_returns_the_right_codes(): void {
		$passing = self::write_report( " Summary:\n  Lines:   96.53% (417/432)\n" );
		$failing = self::write_report( " Summary:\n  Lines:   94.90% (407/432)\n" );
		$checker = dirname( __DIR__, 2 ) . '/' . self::CHECKER;

		$pass = self::run_checker( array( $checker, $passing ) );
		$fail = self::run_checker( array( $checker, $failing ) );
		$none = self::run_checker( array( $checker ) );

		$this->assertSame( 0, $pass['code'], 'A report above the floor must exit 0. Output: ' . $pass['output'] );
		$this->assertStringContainsString( 'passed', $pass['output'] );
		$this->assertSame( 1, $fail['code'], 'A report below the floor must exit 1. Output: ' . $fail['output'] );
		$this->assertStringContainsString( 'FAILED', $fail['output'] );
		$this->assertSame( 1, $none['code'], 'Running with no argument must exit 1 rather than silently pass.' );
	}

	/**
	 * Write a coverage report to a temp file.
	 *
	 * The file is deliberately not unlinked: `unlink()` is discouraged by the
	 * WordPress standard, `wp_delete_file()` does not exist in this process,
	 * and CurlTransportTest already leaves its server log and router behind
	 * for the runner's OS to reclaim. Nothing here outlives the job.
	 *
	 * @param string $content File contents.
	 * @return string Absolute path.
	 */
	private static function write_report( string $content ): string {
		$path = tempnam( sys_get_temp_dir(), 'bamero-coverage-' );

		if ( false === $path ) {
			self::fail( 'Could not allocate a temporary coverage report.' );
		}

		file_put_contents( $path, $content );

		return $path;
	}

	/**
	 * Run bin/check-coverage-floor.php as a separate process.
	 *
	 * PHP_BINARY under phpdbg would spawn phpdbg, which needs -qrr to run a
	 * script non-interactively; the override exists so the suite stays
	 * runnable under phpdbg for coverage diagnostics.
	 *
	 * @param list<string> $args Arguments after the interpreter.
	 * @return array{code: int, output: string}
	 */
	private static function run_checker( array $args ): array {
		$override = getenv( 'BAMERO_PHP_BINARY' );
		$binary   = is_string( $override ) && '' !== $override ? $override : PHP_BINARY;
		$command  = array( $binary );

		if ( str_contains( basename( $binary ), 'phpdbg' ) ) {
			$command[] = '-qrr';
		}

		foreach ( $args as $arg ) {
			$command[] = $arg;
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- running the CLI entry point as a real process is the only way to prove it returns an exit code at all; calling the function instead would leave the entry-point guard untested, which is the exact false green this file exists to prevent.
		$process = proc_open(
			$command,
			array(
				0 => array( 'pipe', 'r' ),
				1 => array( 'pipe', 'w' ),
				2 => array( 'pipe', 'w' ),
			),
			$pipes
		);

		if ( ! is_resource( $process ) ) {
			self::fail( 'Could not spawn the coverage floor checker.' );
		}

		fclose( $pipes[0] );
		$stdout = (string) stream_get_contents( $pipes[1] );
		$stderr = (string) stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );

		return array(
			'code'   => proc_close( $process ),
			'output' => $stdout . $stderr,
		);
	}
}
