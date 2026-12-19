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
use Bamero\Tests\Support\SpyAuditLogger;
use Bamero\Tests\Support\WpStubs;
use Bamero\Zibal\AuditLogger;
use Bamero\Zibal\ZibalClient;
use Bamero\Zibal\ZibalGateway;
use PHPUnit\Framework\TestCase;

final class ZibalGatewayTest extends TestCase {

	private const ORDER_ID  = 42;
	private const TRACK_ID  = 4949329093;
	private const ORDER_KEY = 'wc_order_testkey';

	/** A documentation-range address, so no real host appears in the logs. */
	private const CLIENT_IP = '203.0.113.7';

	protected function setUp(): void {
		WpStubs::reset();
		$_GET = array();

		$_SERVER['REMOTE_ADDR'] = self::CLIENT_IP;
	}

	protected function tearDown(): void {
		WpStubs::reset();
		$_GET = array();

		unset( $_SERVER['REMOTE_ADDR'] );
	}

	private function gateway( ?FakeTransport $transport = null, ?AuditLogger $audit = null ): ZibalGateway {
		return new ZibalGateway( $audit, $transport ?? new FakeTransport() );
	}

	/**
	 * Run the callback to completion, which in this harness means until the
	 * wp_safe_redirect() stub throws where the real code would have exited.
	 *
	 * @param ZibalGateway $gateway
	 */
	private function invoke_callback( ZibalGateway $gateway ): void {
		try {
			$gateway->handle_wc_callback();
			$this->fail( 'Expected a redirect out of handle_wc_callback().' );
		} catch ( \Bamero\Tests\Support\SimulatedExit ) {
			// Redirect stood in for exit - expected. Reaching here IS the check
			// that the callback terminated, so record it instead of leaving an
			// empty body for the sniff to report.
			$this->addToAssertionCount( 1 );
		}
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
			// Redirect stood in for exit - expected. Reaching here IS the check
			// that the callback terminated, so record it instead of leaving an
			// empty body for the sniff to report.
			$this->addToAssertionCount( 1 );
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
			// Expected: reaching here proves the redirect ran in place of exit.
			$this->addToAssertionCount( 1 );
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
			// Expected: reaching here proves the redirect ran in place of exit.
			$this->addToAssertionCount( 1 );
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
			// Expected: reaching here proves the redirect ran in place of exit.
			$this->addToAssertionCount( 1 );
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
				ZibalClient::VERIFY_URL => array(
					'result'    => 100,
					'refNumber' => 987654,
				),
			)
		);
		$this->register_order( false, self::TRACK_ID );

		$_GET['order_id'] = (string) self::ORDER_ID;
		$_GET['trackId']  = '1';

		try {
			$this->gateway( $transport )->handle_wc_callback();
			$this->fail( 'Expected a redirect out of handle_wc_callback().' );
		} catch ( \Bamero\Tests\Support\SimulatedExit ) {
			// Expected: reaching here proves the redirect ran in place of exit.
			$this->addToAssertionCount( 1 );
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
				ZibalClient::REQUEST_URL => array(
					'result'  => 100,
					'trackId' => self::TRACK_ID,
				),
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
				ZibalClient::REQUEST_URL => array(
					'result'  => 100,
					'trackId' => self::TRACK_ID,
				),
			)
		);
		$this->register_order( true, self::TRACK_ID );

		$result = $this->gateway( $transport )->process_payment( self::ORDER_ID );

		$this->assertSame( 'failure', $result['result'] );
		$this->assertCount( 0, $transport->calls, 'A paid order must never reach Zibal /v1/request.' );
	}

	/**
	 * M-02 (sanitization half): the merchant option is read through
	 * sanitize_text_field(), not trim() alone.
	 *
	 * The input carries a tag AND a tab/newline, so a single assertion proves
	 * both halves of what the function is there to do. The residual is a value
	 * Zibal would reject with result 102 - deliberately not 'zibal', so the
	 * assertion cannot pass by way of the fallback.
	 *
	 * The assertion is on the WIRE value (FakeTransport's recorded body), not
	 * on merchant_id, which is private. What the gateway sends is the only
	 * thing a test can honestly observe.
	 *
	 * Input:    merchant option "<b>  \tmerchant_998877  </b>\n"
	 * Action:   process_payment( 42 )
	 * Expected: 'merchant_998877' in the /v1/request body - tags gone, runs of
	 *           whitespace collapsed to one space, ends trimmed
	 * Actual:   see assertions below
	 */
	public function test_merchant_option_is_sanitized_before_it_reaches_the_wire(): void {
		WpStubs::$option_overrides['merchant'] = "<b>  \tmerchant_998877  </b>\n";

		$transport = new FakeTransport(
			array(
				ZibalClient::REQUEST_URL => array(
					'result'  => 100,
					'trackId' => self::TRACK_ID,
				),
			)
		);
		$this->register_order( false );

		$this->gateway( $transport )->process_payment( self::ORDER_ID );

		$this->assertCount( 1, $transport->calls );
		$this->assertSame(
			'merchant_998877',
			$transport->calls[0]['body']['merchant'] ?? null,
			'The merchant option must be sanitised before it is put on the wire.'
		);
	}

	/**
	 * M-02: sanitising must not MANGLE a correctly configured value.
	 *
	 * The counterpart to the test above. Sanitization that rewrites a legitimate
	 * merchant ID would break payments silently - Zibal would answer result 102
	 * and the checkout would fail for every customer, which is a worse outcome
	 * than the unsanitised read it replaces. This locks in that a clean value
	 * survives byte for byte.
	 *
	 * Input:    merchant option "abcDEF123"
	 * Action:   process_payment( 42 )
	 * Expected: 'abcDEF123' unchanged in the /v1/request body
	 * Actual:   see assertions below
	 */
	public function test_a_clean_merchant_option_reaches_the_wire_byte_for_byte(): void {
		WpStubs::$option_overrides['merchant'] = 'abcDEF123';

		$transport = new FakeTransport(
			array(
				ZibalClient::REQUEST_URL => array(
					'result'  => 100,
					'trackId' => self::TRACK_ID,
				),
			)
		);
		$this->register_order( false );

		$this->gateway( $transport )->process_payment( self::ORDER_ID );

		$this->assertSame(
			'abcDEF123',
			$transport->calls[0]['body']['merchant'] ?? null,
			'Sanitisation must be a no-op on a value that is already clean.'
		);
	}

	/**
	 * M-02: an absent or empty option still falls back to the sandbox default.
	 *
	 * This pins CURRENT behaviour. Replacing the sandbox default with a
	 * production guard is the other half of M-02 and needs an owner decision
	 * (UNKNOWN: whether this deployment is production or staging), so it is
	 * deliberately not attempted here. What is asserted is only that
	 * sanitisation did not disturb the fallback path.
	 *
	 * Input:    merchant option "" (empty string)
	 * Action:   process_payment( 42 )
	 * Expected: 'zibal' in the /v1/request body
	 * Actual:   see assertions below
	 */
	public function test_an_empty_merchant_option_falls_back_to_the_sandbox_default(): void {
		WpStubs::$option_overrides['merchant'] = '';

		$transport = new FakeTransport(
			array(
				ZibalClient::REQUEST_URL => array(
					'result'  => 100,
					'trackId' => self::TRACK_ID,
				),
			)
		);
		$this->register_order( false );

		$this->gateway( $transport )->process_payment( self::ORDER_ID );

		$this->assertSame(
			'zibal',
			$transport->calls[0]['body']['merchant'] ?? null,
			'An empty option must fall back to the sandbox merchant, as it did before M-02.'
		);
	}

	/**
	 * M-01, first budget: one client cannot make the store do unlimited work.
	 *
	 * The requests carry no order_id at all, which is what a flood looks like -
	 * garbage in, redirect out. They therefore consume only the per-IP budget
	 * and never reach the order budget, so what is measured here is the flood
	 * path in isolation.
	 *
	 * Input:    61 callbacks from IP 203.0.113.7 with no order_id
	 * Action:   handle_wc_callback() x61
	 * Expected: the first 60 are admitted silently; the 61st is rejected AND
	 *           recorded with scope=client_ip; every one redirects to checkout
	 * Actual:   see assertions below
	 */
	public function test_handle_wc_callback_rejects_one_client_after_the_ip_budget(): void {
		$audit   = new SpyAuditLogger();
		$gateway = $this->gateway( null, $audit );

		for ( $i = 0; $i < 60; $i++ ) {
			$this->invoke_callback( $gateway );
		}

		$this->assertSame(
			0,
			$audit->count_for( 'Zibal callback rate limited' ),
			'The first 60 requests are inside budget and must not be reported as rate limited.'
		);

		$this->invoke_callback( $gateway );

		$this->assertSame(
			1,
			$audit->count_for( 'Zibal callback rate limited' ),
			'The 61st request must be rejected and recorded.'
		);
		$this->assertSame(
			'client_ip',
			$audit->context_for( 'Zibal callback rate limited', 'scope' ),
			'The IP budget is what must have fired.'
		);
		$this->assertSame(
			self::CLIENT_IP,
			$audit->context_for( 'Zibal callback rate limited', 'key' ),
			'The record must name the offending client.'
		);
		$this->assertSame( 'warning', explode( '|', $audit->records[0] )[0], 'A rejection must be a warning, not an info line.' );

		$this->assertContains(
			WpStubs::$checkout,
			WpStubs::$redirects,
			'A rate-limited payer must still be redirected somewhere usable, not shown an error page.'
		);
		$this->assertSame(
			0,
			count( array_filter( WpStubs::$redirects, static fn ( string $u ): bool => str_contains( $u, 'order-received' ) ) ),
			'Rate limiting must never produce an order-received redirect.'
		);
	}

	/**
	 * M-01, second budget - and the reason it exists.
	 *
	 * Every accepted hit on an unpaid order whose trackId matches costs one
	 * outbound call to Zibal /v1/verify. Unbounded, that is amplification: a
	 * caller with no credentials can make the store hammer its own payment
	 * provider and risk being throttled by it.
	 *
	 * The transport is primed to FAIL so the order never becomes paid - which
	 * keeps every request on the verify path instead of short-circuiting on
	 * the idempotent replay.
	 *
	 * Input:    unpaid order 42 with matching trackId, /v1/verify -> 202,
	 *           21 callbacks from one IP
	 * Action:   handle_wc_callback() x21
	 * Expected: exactly 20 outbound verify calls, not 21; the 21st is rejected
	 *           with scope=order
	 * Actual:   see assertions below
	 */
	public function test_handle_wc_callback_bounds_outbound_verify_calls_per_order(): void {
		$transport = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL => array( 'result' => 202 ),
			)
		);
		$audit     = new SpyAuditLogger();
		$this->register_order( false, self::TRACK_ID );

		$_GET['order_id'] = (string) self::ORDER_ID;
		$_GET['trackId']  = (string) self::TRACK_ID;

		$gateway = $this->gateway( $transport, $audit );

		for ( $i = 0; $i < 20; $i++ ) {
			$this->invoke_callback( $gateway );
		}

		$this->assertCount( 20, $transport->calls, 'The first 20 requests are inside the order budget.' );
		$this->assertSame(
			0,
			$audit->count_for( 'Zibal callback rate limited' ),
			'No request inside the budget may be reported as rate limited.'
		);

		$this->invoke_callback( $gateway );

		$this->assertCount(
			20,
			$transport->calls,
			'The 21st request must not reach Zibal. This count is the whole point of the order budget.'
		);

		$this->assertSame(
			1,
			$audit->count_for( 'Zibal callback rate limited' ),
			'The 21st request must be rejected and recorded.'
		);
		$this->assertSame( 'order', $audit->context_for( 'Zibal callback rate limited', 'scope' ) );
		$this->assertSame( (string) self::ORDER_ID, $audit->context_for( 'Zibal callback rate limited', 'key' ) );
	}

	/**
	 * Exhausting one client's budget must not stop a different payer. This is
	 * also why the key is REMOTE_ADDR and not an order id: an attacker who
	 * could rotate the key would never fill any bucket.
	 *
	 * Input:    IP A exhausts its budget of 60; IP B then makes one request
	 * Action:   handle_wc_callback() x61, changing $_SERVER['REMOTE_ADDR'] at 61
	 * Expected: zero rate-limit records - IP B starts with its own budget
	 * Actual:   see assertions below
	 */
	public function test_two_clients_do_not_share_a_budget(): void {
		$audit   = new SpyAuditLogger();
		$gateway = $this->gateway( null, $audit );

		for ( $i = 0; $i < 60; $i++ ) {
			$this->invoke_callback( $gateway );
		}

		$_SERVER['REMOTE_ADDR'] = '198.51.100.9';
		$this->invoke_callback( $gateway );

		$this->assertSame(
			0,
			$audit->count_for( 'Zibal callback rate limited' ),
			'A second client must have its own budget; one flooded IP must not lock out other payers.'
		);
	}

	/**
	 * The limit must not create false positives on the flow it exists to
	 * protect. A paying customer reaching checkout once is not an attack.
	 *
	 * Input:    paid order 42 with its real trackId, one callback
	 * Action:   handle_wc_callback()
	 * Expected: order-received redirect reached, and NO rate-limit record
	 * Actual:   see assertions below
	 */
	public function test_a_legitimate_callback_is_never_reported_as_rate_limited(): void {
		$audit = new SpyAuditLogger();
		$this->register_order( true, self::TRACK_ID );

		$_GET['order_id'] = (string) self::ORDER_ID;
		$_GET['trackId']  = (string) self::TRACK_ID;

		$this->invoke_callback( $this->gateway( null, $audit ) );

		$this->assertStringContainsString( 'order-received', WpStubs::first_redirect() ?? '' );
		$this->assertSame(
			0,
			$audit->count_for( 'Zibal callback rate limited' ),
			'A legitimate first callback must never be reported as rate limited.'
		);
	}

	/**
	 * The fallback inside client_ip(), and why it is a security question and
	 * not a cosmetic one.
	 *
	 * When the SAPI supplies no REMOTE_ADDR the key would otherwise be an
	 * empty string. An empty key is a bucket like any other, but a *silent*
	 * one: every address-less caller would share it with no way to tell from
	 * the audit record that the address was missing rather than genuinely
	 * blank. Falling back to the literal "unknown" keeps the bucket defined
	 * and keeps the audit record honest about why.
	 *
	 * Input:    $_SERVER['REMOTE_ADDR'] unset, 61 callbacks with no order_id
	 * Action:   handle_wc_callback() x61
	 * Expected: the 61st is rejected with key "unknown" - one well-defined
	 *           shared bucket, not an empty one and not an unlimited one
	 * Actual:   see assertions below
	 */
	public function test_handle_wc_callback_still_bounds_a_client_that_has_no_remote_addr(): void {
		unset( $_SERVER['REMOTE_ADDR'] );

		$audit   = new SpyAuditLogger();
		$gateway = $this->gateway( null, $audit );

		for ( $i = 0; $i < 60; $i++ ) {
			$this->invoke_callback( $gateway );
		}

		$this->invoke_callback( $gateway );

		$this->assertSame(
			1,
			$audit->count_for( 'Zibal callback rate limited' ),
			'A client with no REMOTE_ADDR must still be bounded; an absent address must not mean an unlimited budget.'
		);
		$this->assertSame(
			'unknown',
			$audit->context_for( 'Zibal callback rate limited', 'key' ),
			'The bucket must be the literal "unknown", not an empty string, so the audit record names a real bucket.'
		);
		$this->assertSame(
			'client_ip',
			$audit->context_for( 'Zibal callback rate limited', 'scope' ),
			'The IP budget is what fired, even with no address to key on.'
		);
	}

	/**
	 * M-02 (sandbox-default half): the sandbox merchant is never offered on a
	 * production site, even when the gateway is enabled.
	 *
	 * Input:    environment 'production', enabled 'yes', merchant option unset (falls back to 'zibal')
	 * Action:   is_available()
	 * Expected: false
	 * Actual:   see assertion below
	 */
	public function test_gateway_is_unavailable_with_the_sandbox_merchant_in_production(): void {
		WpStubs::$environment_type            = 'production';
		WpStubs::$option_overrides['enabled'] = 'yes';

		$this->assertFalse( $this->gateway()->is_available() );
	}

	/**
	 * A real merchant ID on a production site restores availability.
	 *
	 * Input:    environment 'production', enabled 'yes', merchant 'abcDEF123'
	 * Action:   is_available()
	 * Expected: true
	 * Actual:   see assertion below
	 */
	public function test_gateway_is_available_with_a_real_merchant_in_production(): void {
		WpStubs::$environment_type             = 'production';
		WpStubs::$option_overrides['enabled']  = 'yes';
		WpStubs::$option_overrides['merchant'] = 'abcDEF123';

		$this->assertTrue( $this->gateway()->is_available() );
	}

	/**
	 * Staging keeps the sandbox merchant usable - that is what Gate 3 tests on.
	 *
	 * Input:    environment 'staging', enabled 'yes', merchant falls back to 'zibal'
	 * Action:   is_available()
	 * Expected: true
	 * Actual:   see assertion below
	 */
	public function test_gateway_keeps_the_sandbox_merchant_on_staging(): void {
		WpStubs::$option_overrides['enabled'] = 'yes';

		$this->assertTrue( $this->gateway()->is_available() );
	}

	/**
	 * The guard never makes a disabled gateway available.
	 *
	 * Input:    environment 'staging', enabled 'no'
	 * Action:   is_available()
	 * Expected: false
	 * Actual:   see assertion below
	 */
	public function test_a_disabled_gateway_stays_unavailable(): void {
		$this->assertFalse( $this->gateway()->is_available() );
	}

	/**
	 * Defence in depth: a crafted checkout naming the gateway in production
	 * with the sandbox merchant opens no transaction.
	 *
	 * Input:    environment 'production', merchant falls back to 'zibal'; /v1/request primed to succeed
	 * Action:   process_payment( 42 )
	 * Expected: failure, one error notice, ZERO transport calls
	 * Actual:   see assertions below
	 */
	public function test_process_payment_refuses_the_sandbox_merchant_in_production(): void {
		WpStubs::$environment_type = 'production';
		$transport                 = new FakeTransport(
			array(
				ZibalClient::REQUEST_URL => array(
					'result'  => 100,
					'trackId' => self::TRACK_ID,
				),
			)
		);
		$this->register_order( false, null );

		$result = $this->gateway( $transport )->process_payment( self::ORDER_ID );

		$this->assertSame( 'failure', $result['result'] );
		$this->assertCount( 0, $transport->calls, 'The sandbox merchant must never reach Zibal on a production site.' );
		$this->assertCount( 1, WpStubs::$notices );
		$this->assertStringStartsWith( 'error|', WpStubs::$notices[0] );
	}

	/**
	 * F-02: a transport failure while starting a payment must be audited,
	 * not swallowed silently. The customer still sees a generic failure.
	 *
	 * Input:    unpaid order; /v1/request has no queued response (throws)
	 * Action:   process_payment( 42 )
	 * Expected: failure, zero redirect, one error audit record naming the
	 *           exception class only.
	 */
	public function test_process_payment_audits_a_transport_failure_instead_of_swallowing_it(): void {
		$audit = new SpyAuditLogger();
		// No queued response => FakeTransport throws TransportException.
		$transport = new FakeTransport();
		$this->register_order( false );

		$result = $this->gateway( $transport, $audit )->process_payment( self::ORDER_ID );

		$this->assertSame( 'failure', $result['result'] );
		$this->assertArrayNotHasKey( 'redirect', $result );
		$this->assertSame(
			1,
			$audit->count_for( 'Zibal payment initiation failed; no transaction was started' ),
			'F-02 REGRESSION: initiation failures must be audited.'
		);
		$this->assertSame(
			'Bamero\\Zibal\\TransportException',
			$audit->context_for( 'Zibal payment initiation failed; no transaction was started', 'exception' ),
			'The audit record must name the exception class, not the message.'
		);
	}

	/**
	 * F-02: a callback handler failure must be audited and treated as not
	 * verified, never silently swallowed into a blank result.
	 *
	 * Input:    unpaid order with a matching stored trackId; /v1/verify
	 *           has no queued response (throws)
	 * Action:   handle_wc_callback()
	 * Expected: checkout redirect, one error audit record.
	 */
	public function test_handle_wc_callback_audits_a_handler_failure_instead_of_swallowing_it(): void {
		$audit     = new SpyAuditLogger();
		$transport = new FakeTransport(); // /v1/verify has no queued response => throws
		$gateway   = $this->gateway( $transport, $audit );
		$this->register_order( false, self::TRACK_ID );

		$_GET['order_id'] = (string) self::ORDER_ID;
		$_GET['trackId']  = (string) self::TRACK_ID;

		try {
			$gateway->handle_wc_callback();
			$this->fail( 'Expected a redirect out of handle_wc_callback().' );
		} catch ( \Bamero\Tests\Support\SimulatedExit ) {
			$this->addToAssertionCount( 1 );
		}

		$this->assertSame(
			1,
			$audit->count_for( 'Zibal callback handler failed; callback treated as not verified' ),
			'F-02 REGRESSION: callback handler failures must be audited.'
		);
		$this->assertSame(
			'Bamero\\Zibal\\TransportException',
			$audit->context_for( 'Zibal callback handler failed; callback treated as not verified', 'exception' ),
			'The audit record must name the exception class, not the message.'
		);
	}
}
