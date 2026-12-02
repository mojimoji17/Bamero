<?php
/**
 * Unit tests for TransientRateLimiter - the counting mechanism behind M-01.
 *
 * Runs against tests/Support/wp-stubs.php, NOT WordPress. What is proven here
 * is the counter arithmetic: how many attempts a budget admits, when a window
 * resets, and whether state survives into a new instance (i.e. a new PHP
 * request, which is what every wc-api hit is). Claims about how WordPress
 * persists transients across requests are checked against core source, not
 * against these stubs.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Tests\Support\WpStubs;
use Bamero\Zibal\TransientRateLimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TransientRateLimiterTest extends TestCase {

	protected function setUp(): void {
		WpStubs::reset();
	}

	protected function tearDown(): void {
		WpStubs::reset();
	}

	/**
	 * Input:    a fresh limiter, key "ip:1.2.3.4", maximum 5
	 * Action:   attempt() called 6 times against the same key
	 * Expected: exactly the first 5 return true; the 6th returns false
	 * Actual:   see assertions below
	 */
	public function test_it_permits_exactly_the_maximum_then_blocks(): void {
		$limiter = new TransientRateLimiter( 60 );

		$allowed = 0;
		for ( $i = 0; $i < 5; $i++ ) {
			if ( $limiter->attempt( 'ip:1.2.3.4', 5 ) ) {
				++$allowed;
			}
		}

		$this->assertSame( 5, $allowed, 'The first 5 attempts must all be admitted.' );
		$this->assertFalse(
			$limiter->attempt( 'ip:1.2.3.4', 5 ),
			'The 6th attempt must be blocked: budget is 5, not "5 plus however many fit".'
		);
	}

	/**
	 * The whole point of a transient rather than an array: every wc-api hit is
	 * a fresh PHP process, so a counter that died with the request would never
	 * limit anything.
	 *
	 * Input:    instance A spends 1 of a budget of 2, then is discarded
	 * Action:   a brand-new instance B spends against the same key
	 * Expected: B sees the already-spent budget - admits 1, blocks the next
	 * Actual:   see assertions below
	 */
	public function test_a_fresh_instance_sees_the_budget_already_spent(): void {
		( new TransientRateLimiter( 60 ) )->attempt( 'order:42', 2 );

		$fresh = new TransientRateLimiter( 60 );

		$this->assertTrue(
			$fresh->attempt( 'order:42', 2 ),
			'One attempt of the budget of 2 was already spent by another instance; one must remain.'
		);
		$this->assertFalse(
			$fresh->attempt( 'order:42', 2 ),
			'A brand-new instance must see the spent budget, otherwise every request starts from zero and nothing is ever limited.'
		);
	}

	/**
	 * A limiter that never resets would lock a legitimate payer out forever -
	 * a denial of service against the store's own customer.
	 *
	 * Input:    key with maximum 2, window 60s, clock frozen at t=1000
	 * Action:   3 attempts (budget exhausted), then the clock advances 60s
	 * Expected: the next attempt is admitted - the window elapsed and reset
	 * Actual:   see assertions below
	 */
	public function test_it_starts_a_fresh_window_once_the_window_has_elapsed(): void {
		$now   = 1000;
		$clock = static function () use ( &$now ): int {
			return $now;
		};

		$limiter = new TransientRateLimiter( 60, $clock );

		$this->assertTrue( $limiter->attempt( 'k', 2 ) );
		$this->assertTrue( $limiter->attempt( 'k', 2 ) );
		$this->assertFalse( $limiter->attempt( 'k', 2 ), 'Budget of 2 exhausted inside the window.' );

		$now += 60;

		$this->assertTrue(
			$limiter->attempt( 'k', 2 ),
			'At exactly window_seconds elapsed the window must have reset, or the limiter is a permanent lockout.'
		);
	}

	/**
	 * The mirror image: resetting early would make the limit meaningless.
	 *
	 * Input:    budget of 2 exhausted at t=1000, window 60s
	 * Action:   clock advances 59s (still inside the window)
	 * Expected: still blocked - a window must not reset before it has elapsed
	 * Actual:   see assertions below
	 */
	public function test_it_does_not_reset_before_the_window_has_elapsed(): void {
		$now   = 1000;
		$clock = static function () use ( &$now ): int {
			return $now;
		};

		$limiter = new TransientRateLimiter( 60, $clock );

		$limiter->attempt( 'k', 2 );
		$limiter->attempt( 'k', 2 );

		$now += 59;

		$this->assertFalse(
			$limiter->attempt( 'k', 2 ),
			'One second before the window closes the budget must still be spent.'
		);
	}

	/**
	 * The gateway runs two budgets over the same window: one per client IP,
	 * one per order. They must not drain each other.
	 *
	 * Input:    key "ip:1.2.3.4" spends its whole budget of 3
	 * Action:   attempt() against "order:42"
	 * Expected: admitted - a different key is a different bucket
	 * Actual:   see assertions below
	 */
	public function test_independent_keys_do_not_share_a_budget(): void {
		$limiter = new TransientRateLimiter( 60 );

		for ( $i = 0; $i < 3; $i++ ) {
			$limiter->attempt( 'ip:1.2.3.4', 3 );
		}

		$this->assertFalse( $limiter->attempt( 'ip:1.2.3.4', 3 ), 'The IP bucket is now full.' );
		$this->assertTrue(
			$limiter->attempt( 'order:42', 3 ),
			'The order bucket must be untouched by the IP bucket spending its budget.'
		);
	}

	/**
	 * Input:    attempt() with a maximum of 0 or -1
	 * Action:   attempt()
	 * Expected: InvalidArgumentException - NOT a silent clamp to 1, which
	 *           would make a broken configuration look like it is working
	 * Actual:   see assertions below
	 */
	#[DataProvider( 'maximumBelowOneProvider' )]
	public function test_it_rejects_a_maximum_below_one( int $maximum ): void {
		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'at least one attempt' );

		( new TransientRateLimiter( 60 ) )->attempt( 'k', $maximum );
	}

	/**
	 * @return array<string, array{0: int}>
	 */
	public static function maximumBelowOneProvider(): array {
		return array(
			'zero'     => array( 0 ),
			'negative' => array( -1 ),
		);
	}

	/**
	 * Input:    construction with a window of 0 seconds
	 * Action:   __construct()
	 * Expected: InvalidArgumentException - a zero-second window would reset
	 *           on every request and never limit anything
	 * Actual:   see assertions below
	 */
	public function test_it_rejects_a_window_below_one_second(): void {
		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'at least one second' );

		new TransientRateLimiter( 0 );
	}

	/**
	 * Input:    one attempt against a fresh key
	 * Action:   attempt()
	 * Expected: exactly one transient written, so a later request can read it
	 * Actual:   see assertions below
	 */
	public function test_it_persists_its_counter_to_a_transient(): void {
		( new TransientRateLimiter( 60 ) )->attempt( 'ip:1.2.3.4', 60 );

		$this->assertCount(
			1,
			WpStubs::$transients,
			'The counter must be written to a transient; an in-process array dies with the request.'
		);
	}
}
