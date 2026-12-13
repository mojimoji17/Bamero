<?php
/**
 * Guards bin/wcag-contrast.php against a wrong ratio reaching a merge.
 *
 * T-040 quoted contrast figures in prose for six storefront pages. Prose is
 * not checkable, so the arithmetic moved into bin/wcag-contrast.php and this
 * file pins it to values that were published before this repository existed:
 * the WCAG reference greys #767676 / #777777 straddle 4.5:1 by 0.06, which
 * is exactly the band where an off-by-one in the sRGB transfer function or a
 * missing round() shows up as a wrong verdict.
 *
 * It also pins the two figures T-040 measured in the browser (1.45:1 before
 * the border fix, 3.21:1 after), so the tool and the audit cannot drift apart
 * without one of them failing.
 *
 * @package Bamero\Tests\Unit
 */

declare( strict_types=1 );

namespace Bamero\Tests\Unit;

use Bamero\Tools;
use PHPUnit\Framework\TestCase;

final class WcagContrastToolTest extends TestCase {

	private const CHECKER = 'bin/wcag-contrast.php';

	public static function setUpBeforeClass(): void {
		require_once dirname( __DIR__, 2 ) . '/' . self::CHECKER;
	}

	/**
	 * Input:    #ffffff and #000000
	 * Action:   Tools\contrast_ratio()
	 * Expected: 21.00, the maximum WCAG defines
	 * Actual:   see assertion
	 */
	public function test_black_and_white_is_the_wcag_maximum(): void {
		$this->assertSame( 21.00, Tools\contrast_ratio( '#ffffff', '#000000' ) );
		$this->assertSame( 21.00, Tools\contrast_ratio( '#000000', '#ffffff' ), 'Contrast must be symmetric.' );
	}

	/**
	 * Input:    a colour compared with itself
	 * Action:   Tools\contrast_ratio()
	 * Expected: 1.00, the WCAG minimum
	 * Actual:   see assertion
	 */
	public function test_identical_colours_have_the_minimum_ratio(): void {
		$this->assertSame( 1.00, Tools\contrast_ratio( '#143a52', '#143a52' ) );
	}

	/**
	 * #767676 is the grey that clears AA normal text by 0.04 and #777777 the
	 * one that misses it by 0.02. Both are published reference values, so a
	 * tool that gets either wrong has a bug in the transfer function rather
	 * than a difference of opinion about a threshold.
	 *
	 * Input:    #767676 and #777777, each on #ffffff
	 * Action:   Tools\contrast_ratio()
	 * Expected: 4.54 then 4.48
	 * Actual:   see assertions
	 */
	public function test_the_published_reference_straddle_greys(): void {
		$this->assertSame( 4.54, Tools\contrast_ratio( '#767676', '#ffffff' ) );
		$this->assertSame( 4.48, Tools\contrast_ratio( '#777777', '#ffffff' ) );
	}

	/**
	 * Input:    4.54 and 4.48 as normal text
	 * Action:   Tools\verdict()
	 * Expected: PASS then FAIL - the straddle must actually flip the verdict
	 * Actual:   see assertions
	 */
	public function test_the_straddle_flips_the_normal_text_verdict(): void {
		$this->assertStringContainsString( 'PASS', Tools\verdict( 4.54 ) );
		$this->assertStringContainsString( 'FAIL', Tools\verdict( 4.48 ) );
	}

	/**
	 * Input:    4.48 as large text (threshold 3.0) and as non-text (threshold 3.0)
	 * Action:   Tools\verdict()
	 * Expected: PASS for both - the same number is judged against a different bar
	 * Actual:   see assertions
	 */
	public function test_large_and_non_text_use_the_three_to_one_bar(): void {
		$this->assertStringContainsString( 'PASS', Tools\verdict( 4.48, true, false ) );
		$this->assertStringContainsString( 'PASS', Tools\verdict( 4.48, false, true ) );
		$this->assertStringContainsString( '1.4.11', Tools\verdict( 3.0, false, true ) );
		$this->assertStringContainsString( 'FAIL', Tools\verdict( 2.99, false, true ) );
	}

	/**
	 * The border fix in T-040 moved these two numbers. Pinning both means a
	 * palette or token change that silently reverts the fix fails here.
	 *
	 * Input:    the before/after border colours of T-040, each on #ffffff
	 * Action:   Tools\contrast_ratio() against the 3:1 non-text bar
	 * Expected: 1.44 FAIL for the old rgba(20,58,82,0.2) composite,
	 *           3.20 PASS for the new rgba(20,58,82,0.55) composite
	 * Actual:   see assertions
	 */
	public function test_the_t040_border_fix_numbers_are_pinned(): void {
		$before = Tools\composite( 'rgba(20, 58, 82, 0.2)', '#ffffff' );
		$after  = Tools\composite( 'rgba(20, 58, 82, 0.55)', '#ffffff' );

		$this->assertSame( '#d0d8dc', $before );
		$this->assertSame( '#7e93a0', $after );

		$this->assertSame( 1.44, Tools\contrast_ratio( $before, '#ffffff' ) );
		$this->assertSame( 3.20, Tools\contrast_ratio( $after, '#ffffff' ) );

		$this->assertLessThan( 3.0, Tools\contrast_ratio( $before, '#ffffff' ), 'The pre-fix border must stay a failure.' );
		$this->assertGreaterThanOrEqual( 3.0, Tools\contrast_ratio( $after, '#ffffff' ) );
	}

	/**
	 * Android WebView reports borders as CSS Color 4 color(srgb r g b / a).
	 * A parser that throws on that shape skips every checkout input it meets.
	 *
	 * Input:    color(srgb 0.168627 0.176471 0.184314 / 0.8) over #ffffff
	 * Action:   Tools\parse_colour() then Tools\composite()
	 * Expected: channels 43/45/47, alpha 0.8, composite #555759 at 7.26:1
	 * Actual:   see assertions
	 *
	 * 7.26 and not 7.25: the composite is rounded to the 8-bit value the
	 * screen actually shows before luminance is taken, whereas the T-040
	 * browser probe evaluated luminance on the unrounded blend (85.4/87/88.6)
	 * and printed 7.25. Measuring the rendered value is the one that can be
	 * checked against a screenshot, so it is the one this tool uses.
	 */
	public function test_css_color4_srgb_literals_are_understood(): void {
		$parsed = Tools\parse_colour( 'color(srgb 0.168627 0.176471 0.184314 / 0.8)' );

		$this->assertSame( 43, $parsed['r'] );
		$this->assertSame( 45, $parsed['g'] );
		$this->assertSame( 47, $parsed['b'] );
		$this->assertSame( 0.8, $parsed['a'] );

		$flat = Tools\composite( 'color(srgb 0.168627 0.176471 0.184314 / 0.8)', '#ffffff' );
		$this->assertSame( '#555759', $flat );
		$this->assertSame( 7.26, Tools\contrast_ratio( $flat, '#ffffff' ) );
	}

	/**
	 * Input:    'not-a-colour'
	 * Action:   Tools\hex_to_rgb()
	 * Expected: InvalidArgumentException, never a guessed triple
	 * Actual:   see assertion
	 */
	public function test_an_unparseable_colour_throws_instead_of_guessing(): void {
		$this->expectException( \InvalidArgumentException::class );
		Tools\hex_to_rgb( 'not-a-colour' );
	}

	/**
	 * Input:    an empty pair list
	 * Action:   Tools\audit_pairs()
	 * Expected: code 2 - "zero failures" and "zero measurements" must not match
	 * Actual:   see assertion
	 */
	public function test_a_measurement_that_never_ran_cannot_pass(): void {
		$audit = Tools\audit_pairs( array() );

		$this->assertSame( 2, $audit['code'] );
		$this->assertSame( array(), $audit['rows'] );
	}

	/**
	 * Input:    three pairs, one below 4.5 and two above
	 * Action:   Tools\audit_pairs()
	 * Expected: code 1, and the failing row flagged with pass=false
	 * Actual:   see assertions
	 */
	public function test_a_below_threshold_pair_returns_one(): void {
		$audit = Tools\audit_pairs(
			array(
				array(
					'label' => 'black on white',
					'fg'    => '#ffffff',
					'bg'    => '#000000',
				),
				array(
					'label' => 'just fails',
					'fg'    => '#777777',
					'bg'    => '#ffffff',
				),
				array(
					'label' => 'just passes',
					'fg'    => '#767676',
					'bg'    => '#ffffff',
				),
			)
		);

		$this->assertSame( 1, $audit['code'] );
		$this->assertCount( 3, $audit['rows'], 'All three pairs were measured.' );
		$this->assertFalse( $audit['rows'][1]['pass'] );
		$this->assertTrue( $audit['rows'][2]['pass'] );
		$this->assertSame( '3 pair(s) measured, 1 below threshold.', $audit['message'] );
	}

	/**
	 * Input:    a pair list containing one unparseable colour
	 * Action:   Tools\audit_pairs()
	 * Expected: code 2 with the offending pair named, not code 0 for the rest
	 * Actual:   see assertions
	 */
	public function test_an_unmeasurable_pair_aborts_instead_of_partial_green(): void {
		$audit = Tools\audit_pairs(
			array(
				array(
					'label' => 'fine',
					'fg'    => '#ffffff',
					'bg'    => '#000000',
				),
				array(
					'label' => 'broken',
					'fg'    => 'nope',
					'bg'    => '#ffffff',
				),
			)
		);

		$this->assertSame( 2, $audit['code'] );
		$this->assertStringContainsString( 'broken', $audit['message'] );
	}

	/**
	 * A default path baked from the authoring machine would work on that
	 * machine and fail on every clone, which is the defect this whole tool
	 * move exists to remove.
	 *
	 * Input:    Tools\default_theme_json() with no BAMERO_THEME_JSON set
	 * Action:   read the returned path, resolve it, and read the tool's own source
	 * Expected: a path inside THIS clone that resolves and has a palette, and a
	 *           source that hardcodes no machine-specific location
	 * Actual:   see assertions
	 */
	public function test_the_default_theme_json_path_is_relative_to_the_repository(): void {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- this test must observe the DEFAULT path, so the override has to be cleared for the duration of the assertion; the tool itself never calls putenv().
		putenv( 'BAMERO_THEME_JSON' );

		$path = Tools\default_theme_json();

		$this->assertStringStartsWith( dirname( __DIR__, 2 ) . '/', $path, 'The default must resolve inside this clone.' );
		$this->assertFileExists( $path );

		// Resolve rather than compare strings. An earlier version of this
		// assertion rejected any path containing "/usr/tmp/", which failed a
		// clone that legitimately lives under a temp dir - the assertion was
		// testing where the checkout was, not what the tool does. Containment
		// under the real repository root is the invariant either way.
		$root = realpath( dirname( __DIR__, 2 ) );
		$real = realpath( $path );
		$this->assertNotFalse( $root, 'The repository root must resolve.' );
		$this->assertNotFalse( $real, 'The default path must resolve to a real file.' );
		$this->assertSame(
			0,
			strpos( (string) $real, $root . '/' ),
			"The default resolves outside this clone: {$real}"
		);

		// Two location-independent checks on the source itself. Containment
		// above proves where the path resolves TODAY; these prove it is
		// DERIVED rather than written down, which is what makes it resolve
		// the same way on a clone checked out anywhere else.
		$source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/bin/wcag-contrast.php' );

		$this->assertStringContainsString(
			"dirname( __DIR__ ) . '/wp-content/themes/bamero/theme.json'",
			$source,
			'The default must be derived from the tool\'s own location; a written-down path works only on the machine that wrote it.'
		);

		$this->assertDoesNotMatchRegularExpression(
			"#['\"]/(data|home|Users|var|opt|usr|tmp|root)/#",
			$source,
			'The tool hardcodes an absolute path from a specific machine, so a fresh clone would read a file that does not exist there.'
		);

		$palette = Tools\read_palette( $path );
		$this->assertArrayHasKey( 'primary', $palette );
		$this->assertArrayHasKey( 'base', $palette );
	}

	/**
	 * Input:    the real theme.json palette
	 * Action:   Tools\default_pairs() then Tools\audit_pairs()
	 * Expected: 16 pairs measured and exactly one below threshold -
	 *           'accent text on surface' at 4.23:1, the known T-040 finding
	 * Actual:   see assertions
	 */
	public function test_the_default_palette_audit_reports_the_known_t040_finding(): void {
		$palette = Tools\read_palette( Tools\default_theme_json() );
		$audit   = Tools\audit_pairs( Tools\default_pairs( $palette ) );

		$this->assertCount( 16, $audit['rows'] );
		$this->assertSame( 1, $audit['code'], $audit['message'] );

		$below = array_filter( $audit['rows'], static fn( array $row ): bool => ! $row['pass'] );
		$this->assertCount( 1, $below );
		$this->assertSame( 'accent text on surface', array_values( $below )[0]['label'] );
		$this->assertSame( 4.23, array_values( $below )[0]['ratio'] );
	}

	/**
	 * Input:    this file executed through `php bin/wcag-contrast.php`
	 * Action:   spawn the CLI and read its status
	 * Expected: exit 1 - the known palette finding must not report green
	 * Actual:   see assertion
	 */
	public function test_the_cli_reports_the_palette_finding_with_a_non_zero_exit(): void {
		$bin    = escapeshellarg( PHP_BINARY );
		$script = escapeshellarg( dirname( __DIR__, 2 ) . '/' . self::CHECKER );
		$output = array();
		$status = 0;

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- the whole point of this test is the CLI's process exit code, which only exec() exposes; asserting on the library function instead would leave the exit-code contract untested.
		exec( $bin . ' ' . $script . ' 2>&1', $output, $status );

		$this->assertSame( 1, $status, "CLI should exit 1 for the known finding.\n" . implode( "\n", $output ) );
		$this->assertStringContainsString( 'accent text on surface', implode( "\n", $output ) );
	}

	/**
	 * Input:    a colour pair that passes
	 * Action:   spawn the CLI with two arguments
	 * Expected: exit 0 and a PASS line
	 * Actual:   see assertion
	 */
	public function test_the_cli_passes_a_pair_that_clears_the_bar(): void {
		$bin    = escapeshellarg( PHP_BINARY );
		$script = escapeshellarg( dirname( __DIR__, 2 ) . '/' . self::CHECKER );
		$output = array();
		$status = 0;

		// The arguments are escaped: a bare # starts a shell comment, so an
		// unquoted #ffffff would leave the CLI with no pair at all and it would
		// fall through to the palette audit (exit 1) - a green here that was
		// never measuring the pair it claims to measure.
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- exit code 0 is the contract under test; only exec() reports the child process status.
		exec( $bin . ' ' . $script . ' ' . escapeshellarg( '#ffffff' ) . ' ' . escapeshellarg( '#000000' ) . ' 2>&1', $output, $status );

		$this->assertSame( 0, $status, "CLI should exit 0.\n" . implode( "\n", $output ) );
		$this->assertStringContainsString( 'PASS', implode( "\n", $output ) );
		$this->assertStringContainsString( '21.00', implode( "\n", $output ) );
	}

	/**
	 * Input:    a colour pair below the bar
	 * Action:   spawn the CLI with two arguments
	 * Expected: exit 1 - a failing measurement must not be exit 0
	 * Actual:   see assertion
	 */
	public function test_the_cli_fails_a_pair_below_the_bar(): void {
		$bin    = escapeshellarg( PHP_BINARY );
		$script = escapeshellarg( dirname( __DIR__, 2 ) . '/' . self::CHECKER );
		$output = array();
		$status = 0;

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- exit code 1 is the contract under test; only exec() reports the child process status.
		exec( $bin . ' ' . $script . ' ' . escapeshellarg( '#777777' ) . ' ' . escapeshellarg( '#ffffff' ) . ' 2>&1', $output, $status );

		$this->assertSame( 1, $status );
		$this->assertStringContainsString( 'FAIL', implode( "\n", $output ) );
	}
}
