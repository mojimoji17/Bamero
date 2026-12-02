<?php
/**
 * Unit tests for ZibalGateway - the WooCommerce adapter, previously at 0% coverage.
 *
 * These run against tests/Support/wp-stubs.php, NOT against WordPress. What is
 * proven here is Bamero's own control flow (which URL it commits to, whether it
 * talks to Zibal, what it returns). Claims about WordPress' behaviour are
 * established from core/WooCommerce source, not from these stubs.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Tests\Support\FakeTransport;
use Bamero\Tests\Support\WpStubs;
use Bamero\Zibal\ZibalClient;
use Bamero\Zibal\ZibalGateway;
use PHPUnit\Framework\TestCase;

final class ZibalGatewayTest extends TestCase {

	private const ORDER_ID = 42;
	private const TRACK_ID = 4949329093;
	private const ORDER_KEY = 'wc_order_testkey';

	protected function setUp(): void {
		WpStubs::reset();
		$_GET = array();
	}

	protected function tearDown(): void {
		WpStubs::reset();
		$_GET = array();
	}

	private function gateway( ?FakeTransport $transport = null ): ZibalGateway {
		return new ZibalGateway( null, $transport ?? new FakeTransport() );
	}

	/**
	 * Builds an order through WooCommerce's own setter API - not a bespoke
	 * constructor - because PHPStan resolves \WC_Order from woocommerce-stubs
	 * and would reject any signature that differs from the real class.
	 *
	 * @param bool     $paid      Drives is_paid() via the status, exactly as WooCommerce does.
	 * @param int|null $track_id  Stored under the adapter's meta key when present.
	 * @param string   $total
	 * @param string   $currency
	 */
	private function register_order( bool $paid, ?int $track_id = null, string $total = '15000', string $currency = 'IRT' ): void {
		$order = new \WC_Order( self::ORDER_ID );
		$order->set_total( $total );
		$order->set_currency( $currency );
		$order->set_billing_phone( '09120000000' );
		$order->set_order_key( self::ORDER_KEY );
		$order->set_status( $paid ? 'completed' : 'pending' );

		if ( null !== $track_id ) {
			$order->update_meta_data( '_bamero_zibal_track_id', (string) $track_id );
		}

		WpStubs::$orders[ self::ORDER_ID ] = $order;
	}

	/**
	 * Input:    a freshly constructed gateway
	 * Action:   read the hooks WooCommerce received
	 * Expected: both the admin-settings hook and the wc-api callback hook
	 * Actual:   see assertions below
	 */
	public function test_gateway_registers_the_wc_api_and_admin_action_hooks(): void {
		$this->gateway();

		$this->assertContains( 'woocommerce_api_bamero_zibal', WpStubs::$actions );
		$this->assertContains( 'woocommerce_update_options_payment_gateways_bamero_zibal', WpStubs::$actions );
	}

	/**
	 * Input:    no order_id / trackId in $_GET
	 * Action:   handle_wc_callback()
	 * Expected: redirect to checkout, never to order-received
	 * Actual:   see assertions below
	 */
	public function test_handle_wc_callback_redirects_to_checkout_when_parameters_are_missing(): void {
		$this->register_order( true, self::TRACK_ID );

		try {
			$this->gateway()->handle_wc_callback();
			$this->fail( 'Expected a redirect out of handle_wc_callback().' );
		} catch ( \Bamero\Tests\Support\SimulatedExit ) {
			// Redirect stood in for exit - expected.
		}

		$this->assertSame( array( WpStubs::$checkout ), WpStubs::$redirects );
		$this->assertStringNotContainsString( 'order-received', WpStubs::first_redirect() ?? '' );
	}

	/**
	 * Input:    order_id 999 which is not in the registry
	 * Action:   handle_wc_callback()
	 * Expected: redirect to checkout
	 * Actual:   see assertions below
	 */
	public function test_handle_wc_callback_redirects_to_checkout_when_the_order_does_not_exist(): void {
		$_GET['order_id'] = '999';
		$_GET['trackId']  = (string) self::TRACK_ID;

		try {
			$this->gateway()->handle_wc_callback();
			$this->fail( 'Expected a redirect out of handle_wc_callback().' );
		} catch ( \Bamero\Tests\Support\SimulatedExit ) {
			// Expected.
		}

		$this->assertSame( array( WpStubs::$checkout ), WpStubs::$redirects );
	}

	/**
	 * H-01, proven end to end at the HTTP layer.
	 *
	 * The attacker knows only an order id. The order IS paid - which is exactly
	 * the state in which the old code answered "yes" before checking trackId.
	 *
	 * Input:    paid order 42 (stored trackId 4949329093), $_GET trackId=111111
	 * Action:   handle_wc_callback()
	 * Expected: ONLY a checkout redirect - no order-received URL, therefore no
	 *           `key=` in any Location header
	 * Actual:   see assertions below
	 */
	public function test_handle_wc_callback_never_discloses_the_order_key_on_a_wrong_track_id(): void {
		$this->register_order( true, self::TRACK_ID );

		$_GET['order_id'] = (string) self::ORDER_ID;
		$_GET['trackId']  = '111111';

		try {
			$this->gateway()->handle_wc_callback();
			$this->fail( 'Expected a redirect out of handle_wc_callback().' );
		} catch ( \Bamero\Tests\Support\SimulatedExit ) {
			// Expected.
		}

		$joined = implode( "\n", WpStubs::$redirects );

		$this->assertStringNotContainsString(
			'order-received',
			$joined,
			'H-01 REGRESSION: a wrong trackId must never reach the order-received redirect.'
		);
		$this->assertStringNotContainsString(
			'key=',
			$joined,
			'H-01 REGRESSION: the order key leaked into a redirect Location header.'
		);
		$this->assertSame( array( WpStubs::$checkout ), WpStubs::$redirects );
	}

	/**
	 * The legitimate return must still work: same order, correct trackId.
	 *
	 * Input:    paid order 42 (stored trackId 4949329093), $_GET trackId=4949329093
	 * Action:   handle_wc_callback()
	 * Expected: first redirect IS order-received and DOES carry key= - the
	 *           customer needs it to see their own receipt
	 * Actual:   see assertions below
	 */
	public function test_handle_wc_callback_reaches_order_received_for_a_legitimate_paid_callback(): void {
		$this->register_order( true, self::TRACK_ID );

		$_GET['order_id'] = (string) self::ORDER_ID;
		$_GET['trackId']  = (string) self::TRACK_ID;

		try {
			$this->gateway()->handle_wc_callback();
			$this->fail( 'Expected a redirect out of handle_wc_callback().' );
		} catch ( \Bamero\Tests\Support\SimulatedExit ) {
			// Expected.
		}

		$first = WpStubs::first_redirect();

		$this->assertNotNull( $first );
		$this->assertStringContainsString( 'order-received', $first );
		$this->assertStringContainsString( 'key=' . self::ORDER_KEY, $first );
	}

	/**
	 * Input:    unpaid order 42 with a stored trackId; $_GET trackId mismatched
	 * Action:   handle_wc_callback()
	 * Expected: checkout redirect, and no /v1/verify request to Zibal
	 * Actual:   see assertions below
	 */
	public function test_handle_wc_callback_does_not_verify_zibal_for_a_mismatched_track_id(): void {
		$transport = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL => array( 'result' => 100, 'refNumber' => 987654 ),
			)
		);
		$this->register_order( false, self::TRACK_ID );

		$_GET['order_id'] = (string) self::ORDER_ID;
		$_GET['trackId']  = '1';

		try {
			$this->gateway( $transport )->handle_wc_callback();
			$this->fail( 'Expected a redirect out of handle_wc_callback().' );
		} catch ( \Bamero\Tests\Support\SimulatedExit ) {
			// Expected.
		}

		$this->assertCount( 0, $transport->calls, 'A mismatched trackId must never reach Zibal /v1/verify.' );
		$this->assertSame( array( WpStubs::$checkout ), WpStubs::$redirects );
	}

	/**
	 * Input:    unpaid order 42, 15000 IRT; /v1/request -> 100 + trackId
	 * Action:   process_payment( 42 )
	 * Expected: result=success and the Zibal start URL
	 * Actual:   see assertions below
	 */
	public function test_process_payment_returns_the_gateway_redirect_on_success(): void {
		$transport = new FakeTransport(
			array(
				ZibalClient::REQUEST_URL => array( 'result' => 100, 'trackId' => self::TRACK_ID ),
			)
		);
		$this->register_order( false );

		$result = $this->gateway( $transport )->process_payment( self::ORDER_ID );

		$this->assertSame( 'success', $result['result'] );
		$this->assertSame( 'https://gateway.zibal.ir/start/' . self::TRACK_ID, $result['redirect'] ?? null );
		$this->assertSame( array(), WpStubs::$notices );
	}

	/**
	 * Input:    unpaid order 42; /v1/request -> 102 (merchant not found)
	 * Action:   process_payment( 42 )
	 * Expected: result=failure plus a user-facing error notice
	 * Actual:   see assertions below
	 */
	public function test_process_payment_returns_failure_when_zibal_rejects_the_request(): void {
		$transport = new FakeTransport(
			array(
				ZibalClient::REQUEST_URL => array( 'result' => 102 ),
			)
		);
		$this->register_order( false );

		$result = $this->gateway( $transport )->process_payment( self::ORDER_ID );

		$this->assertSame( 'failure', $result['result'] );
		$this->assertArrayNotHasKey( 'redirect', $result );
		$this->assertCount( 1, WpStubs::$notices );
		$this->assertStringStartsWith( 'error|', WpStubs::$notices[0] );
	}

	/**
	 * M-04 at the gateway layer: a settled order must not open a transaction.
	 *
	 * Input:    order 42 already paid; /v1/request primed to succeed
	 * Action:   process_payment( 42 )
	 * Expected: failure, and ZERO transport calls
	 * Actual:   see assertions below
	 */
	public function test_process_payment_refuses_an_already_paid_order(): void {
		$transport = new FakeTransport(
			array(
				ZibalClient::REQUEST_URL => array( 'result' => 100, 'trackId' => self::TRACK_ID ),
			)
		);
		$this->register_order( true, self::TRACK_ID );

		$result = $this->gateway( $transport )->process_payment( self::ORDER_ID );

		$this->assertSame( 'failure', $result['result'] );
		$this->assertCount( 0, $transport->calls, 'A paid order must never reach Zibal /v1/request.' );
	}
}
