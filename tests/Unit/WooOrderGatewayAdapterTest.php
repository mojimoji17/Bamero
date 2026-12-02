<?php
/**
 * Unit tests for WooOrderGatewayAdapter - the HPOS/CRUD boundary.
 *
 * Coverage before this file: Methods 20.00% (1/5), Lines 73.91% (17/23).
 * The uncovered methods were save_track_id(), mark_paid(), mark_failed() and
 * require_order() - which is to say: every method that WRITES an order. The
 * one method that only reads (get_order_summary()) was the covered one, so the
 * suite proved the adapter could read an order and proved nothing about it
 * writing one, even though ADR-001 locks "all order mutations via WooCommerce
 * CRUD" (AGENTS.md section 1, section 4, section 7).
 *
 * What is asserted here is Bamero's own control flow: which WooCommerce CRUD
 * method the adapter calls, with what arguments, and that it asks WooCommerce
 * to persist. Claims about what WooCommerce then does to the HPOS tables are
 * established from WooCommerce source, not from these doubles.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Tests\Support\WpStubs;
use Bamero\Zibal\WooOrderGatewayAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WooOrderGatewayAdapterTest extends TestCase {

	private const ORDER_ID = 42;

	protected function setUp(): void {
		WpStubs::reset();
	}

	protected function tearDown(): void {
		WpStubs::reset();
	}

	/**
	 * Register an order through WooCommerce's own setter API so PHPStan, which
	 * resolves \WC_Order from woocommerce-stubs, accepts every call site.
	 *
	 * @param string $total
	 * @param string $currency
	 */
	private function register_order( string $total = '15000', string $currency = 'IRT' ): \WC_Order {
		$order = new \WC_Order( self::ORDER_ID );
		$order->set_total( $total );
		$order->set_currency( $currency );
		$order->set_billing_phone( '09120000000' );
		$order->set_status( 'pending' );

		WpStubs::$orders[ self::ORDER_ID ] = $order;

		return $order;
	}

	/**
	 * Input:    pending order 42, 15000 IRT, phone 09120000000, no trackId meta
	 * Action:   get_order_summary( 42 )
	 * Expected: the declared array shape, with track_id null when absent
	 * Actual:   see assertions below
	 */
	public function test_get_order_summary_reads_the_order_without_a_track_id(): void {
		$this->register_order();

		$summary = ( new WooOrderGatewayAdapter() )->get_order_summary( self::ORDER_ID );

		$this->assertSame(
			array(
				'amount'          => '15000',
				'currency'        => 'IRT',
				'paid'            => false,
				'track_id'        => null,
				'customer_mobile' => '09120000000',
			),
			$summary
		);
	}

	/**
	 * Input:    order whose trackId meta is present but not a positive integer
	 * Action:   get_order_summary( 42 )
	 * Expected: track_id normalised to null - never a zero or negative trackId
	 *           that could later be "matched" against a callback
	 * Actual:   see assertions below
	 */
	#[DataProvider( 'unusableTrackIdProvider' )]
	public function test_get_order_summary_normalises_an_unusable_track_id_to_null( string $meta ): void {
		$order = $this->register_order();
		$order->update_meta_data( WooOrderGatewayAdapter::META_TRACK_ID, $meta );

		$summary = ( new WooOrderGatewayAdapter() )->get_order_summary( self::ORDER_ID );

		$this->assertNull(
			$summary['track_id'],
			sprintf( "Meta '%s' must not survive as a trackId; got type %s.", $meta, get_debug_type( $summary['track_id'] ) )
		);
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function unusableTrackIdProvider(): array {
		return array(
			'not numeric'  => array( 'not-a-number' ),
			'zero'         => array( '0' ),
			'negative'     => array( '-7' ),
			'empty string' => array( '' ),
		);
	}

	/**
	 * Input:    pending order 42
	 * Action:   save_track_id( 42, 4949329093 )
	 * Expected: the meta is written under the adapter's own key AND save() is
	 *           asked to persist it - writing meta without saving leaves it in
	 *           memory only, and the callback would never match
	 * Actual:   see assertions below
	 */
	public function test_save_track_id_writes_the_meta_and_persists_it(): void {
		$order = $this->register_order();

		( new WooOrderGatewayAdapter() )->save_track_id( self::ORDER_ID, 4949329093 );

		$this->assertSame(
			'4949329093',
			$order->get_meta( WooOrderGatewayAdapter::META_TRACK_ID, true ),
			'the trackId must be stored under WooOrderGatewayAdapter::META_TRACK_ID'
		);
		$this->assertSame(
			array( self::ORDER_ID ),
			WpStubs::$saves,
			'save_track_id() must call save(); WooCommerce persists meta only on save()'
		);
		$this->assertSame(
			4949329093,
			( new WooOrderGatewayAdapter() )->get_order_summary( self::ORDER_ID )['track_id'],
			'the stored trackId must read back through get_order_summary()'
		);
	}

	/**
	 * Input:    pending order 42
	 * Action:   mark_paid( 42, 'ref-12345' )
	 * Expected: payment_complete( 'ref-12345' ) - the WooCommerce CRUD call that
	 *           transitions the order to a paid status and records the gateway
	 *           reference. NOT a direct status write.
	 * Actual:   see assertions below
	 */
	public function test_mark_paid_uses_payment_complete_with_the_gateway_reference(): void {
		$order = $this->register_order();

		( new WooOrderGatewayAdapter() )->mark_paid( self::ORDER_ID, 'ref-12345' );

		$this->assertTrue( $order->is_paid(), 'payment_complete() must leave the order in a paid status' );
		$this->assertSame(
			'ref-12345',
			$order->get_transaction_id(),
			'the Zibal reference must reach the order as its transaction id'
		);
		$this->assertSame(
			'completed',
			$order->get_status(),
			'mark_paid() must reach a paid status through payment_complete(), not by writing a status directly'
		);
	}

	/**
	 * Input:    pending order 42
	 * Action:   mark_failed( 42, 'Zibal verify failed (result: 202)' )
	 * Expected: update_status( 'failed', <reason> ) - the failed status AND the
	 *           reason as the status note, so the failure is explainable from
	 *           the order itself
	 * Actual:   see assertions below
	 */
	public function test_mark_failed_uses_update_status_and_carries_the_reason(): void {
		$order = $this->register_order();

		( new WooOrderGatewayAdapter() )->mark_failed( self::ORDER_ID, 'Zibal verify failed (result: 202)' );

		$this->assertSame(
			'failed',
			$order->get_status(),
			'mark_failed() must call update_status() with the failed status'
		);
		$this->assertFalse( $order->is_paid(), 'a failed order must not read as paid' );
		$this->assertSame(
			array( 'Zibal verify failed (result: 202)' ),
			WpStubs::$status_notes,
			'the failure reason must be passed as the status note, or the order loses why it failed'
		);
	}

	/**
	 * Input:    order id 42 absent from the registry
	 * Action:   each public method
	 * Expected: RuntimeException naming the order - never a null dereference,
	 *           and never a silent no-op that would drop a payment decision
	 * Actual:   see assertions below
	 */
	public function test_every_method_fails_loudly_when_the_order_does_not_exist(): void {
		$adapter = new WooOrderGatewayAdapter();

		$attempts = array(
			'get_order_summary' => static fn (): array => $adapter->get_order_summary( 999 ),
			'save_track_id'     => static function () use ( $adapter ): void {
				$adapter->save_track_id( 999, 1 );
			},
			'mark_paid'         => static function () use ( $adapter ): void {
				$adapter->mark_paid( 999, 'ref-1' );
			},
			'mark_failed'       => static function () use ( $adapter ): void {
				$adapter->mark_failed( 999, 'reason' );
			},
		);

		foreach ( $attempts as $method => $attempt ) {
			$caught = null;

			try {
				$attempt();
			} catch ( \RuntimeException $e ) {
				$caught = $e;
			}

			if ( ! $caught instanceof \RuntimeException ) {
				$this->fail(
					"$method() must throw when the order does not exist; a silent return would drop a payment decision."
				);
			}

			$this->assertStringContainsString(
				'999',
				$caught->getMessage(),
				"$method() must name the missing order id so the failure is diagnosable."
			);
		}
	}

	/**
	 * A missing order must not leave writes half-applied to a registry entry
	 * that does not exist, and must not record a save.
	 *
	 * Input:    order id 999 absent; WpStubs::$orders empty
	 * Action:   save_track_id( 999, 1 )
	 * Expected: RuntimeException, and no save() recorded
	 * Actual:   see assertions below
	 */
	public function test_a_missing_order_produces_no_partial_write(): void {
		try {
			( new WooOrderGatewayAdapter() )->save_track_id( 999, 1 );
			$this->fail( 'Expected a RuntimeException for a missing order.' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( '999', $e->getMessage() );
		}

		$this->assertSame( array(), WpStubs::$saves, 'A rejected write must not report a save.' );
		$this->assertSame( array(), WpStubs::$orders, 'A rejected write must not create an order.' );
	}
}
