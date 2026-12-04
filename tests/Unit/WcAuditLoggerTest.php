<?php
/**
 * Unit tests for the WooCommerce-backed payment audit logger (H-02).
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Zibal\WcAuditLogger;
use Bamero\Tests\Support\WpStubs;
use PHPUnit\Framework\TestCase;

/**
 * WcAuditLogger is the sink a real store uses: it forwards to WooCommerce so
 * records land in WooCommerce > Status > Logs under source "bamero-zibal".
 *
 * Assertions are on the ARGUMENTS WcAuditLogger passes, not on what WooCommerce
 * does with them - the double only records, and claiming anything about
 * WooCommerce' own logging would be asserting the stub rather than WordPress.
 */
final class WcAuditLoggerTest extends TestCase {

	protected function setUp(): void {
		WpStubs::reset();
	}

	/**
	 * The record must reach the WooCommerce logger with the source key attached,
	 * because "bamero-zibal" is how an operator finds these lines at all.
	 *
	 * Input:    log( 'error', 'verify failed', array( 'trackId' => 4242 ) )
	 * Action:   WcAuditLogger::log() with wc_get_logger() available
	 * Expected: exactly one logger call carrying level, message and context
	 * Actual:   see assertions below
	 */
	public function test_the_record_reaches_the_woocommerce_logger_with_its_source_key(): void {
		( new WcAuditLogger() )->log( 'error', 'verify failed', array( 'trackId' => 4242 ) );

		$this->assertCount( 1, WpStubs::$logger_calls, 'The record never reached wc_get_logger().' );

		$call = WpStubs::$logger_calls[0];

		$this->assertSame( 'error', $call[0] );
		$this->assertSame( 'verify failed', $call[1] );
		$this->assertSame(
			array(
				'trackId' => 4242,
				'source'  => 'bamero-zibal',
			),
			$call[2]
		);
	}

	/**
	 * A level outside WC_Logger's own vocabulary must degrade rather than be
	 * passed through: an unknown string is not a severity WooCommerce recognises.
	 *
	 * Input:    log( 'banana', 'nonsense' )
	 * Action:   WcAuditLogger::log()
	 * Expected: recorded as 'info', not as 'banana'
	 * Actual:   see assertions below
	 */
	public function test_an_unrecognised_level_degrades_to_info(): void {
		( new WcAuditLogger() )->log( 'banana', 'nonsense' );

		$this->assertCount( 1, WpStubs::$logger_calls );
		$this->assertSame( 'info', WpStubs::$logger_calls[0][0] );
	}

	/**
	 * Every level WC_Logger documents must survive the round trip untouched -
	 * otherwise a 'critical' would silently arrive as 'info' and the operator
	 * would lose the one field that tells them how bad it was.
	 *
	 * Input:    log( <level>, 'x' ) for each of WC_LEVELS
	 * Action:   WcAuditLogger::log()
	 * Expected: the level is recorded verbatim, one call per level
	 * Actual:   see assertions below
	 */
	public function test_every_documented_level_is_passed_through_unchanged(): void {
		$levels = array( 'debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency' );

		foreach ( $levels as $level ) {
			( new WcAuditLogger() )->log( $level, 'x' );
		}

		$this->assertCount( count( $levels ), WpStubs::$logger_calls );

		foreach ( WpStubs::$logger_calls as $index => $call ) {
			$this->assertSame( $levels[ $index ], $call[0], "Level '$levels[$index]' was altered in transit." );
		}
	}

	/**
	 * The caller's context must survive: scope/key are what make a rate-limit or
	 * verification failure findable later, and the union keeps them.
	 *
	 * Input:    log( 'warning', 'limited', array( 'scope' => 'order', 'key' => '42' ) )
	 * Action:   WcAuditLogger::log()
	 * Expected: both caller keys present alongside the injected source
	 * Actual:   see assertions below
	 */
	public function test_the_callers_context_is_kept_alongside_the_source_key(): void {
		( new WcAuditLogger() )->log(
			'warning',
			'limited',
			array(
				'scope' => 'order',
				'key'   => '42',
			)
		);

		$context = WpStubs::$logger_calls[0][2];

		$this->assertSame( 'order', $context['scope'] );
		$this->assertSame( '42', $context['key'] );
		$this->assertSame( 'bamero-zibal', $context['source'] );
	}

	/**
	 * An empty context must still carry the source - the operator must never get
	 * a record from this plugin that cannot be filtered back to it.
	 *
	 * Input:    log( 'info', 'started' ) with no context at all
	 * Action:   WcAuditLogger::log()
	 * Expected: context is exactly array( 'source' => 'bamero-zibal' )
	 * Actual:   see assertions below
	 */
	public function test_an_empty_context_still_carries_the_source_key(): void {
		( new WcAuditLogger() )->log( 'info', 'started' );

		$this->assertSame(
			array( 'source' => 'bamero-zibal' ),
			WpStubs::$logger_calls[0][2]
		);
	}
}
