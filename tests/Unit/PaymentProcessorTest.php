<?php
/**
 * Unit tests for PaymentProcessor.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Tests\Support\FakeTransport;
use Bamero\Tests\Support\InMemoryOrderGateway;
use Bamero\Tests\Support\SpyAuditLogger;
use Bamero\Zibal\PaymentProcessor;
use Bamero\Zibal\ZibalClient;
use PHPUnit\Framework\TestCase;

final class PaymentProcessorTest extends TestCase {

	private const CALLBACK = 'https://bamero.example.com/wp-json/bamero-zibal/v1/callback';

	public function test_start_payment_converts_toman_saves_track_id_and_returns_start_url(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::REQUEST_URL => array(
					'result'  => 100,
					'trackId' => 4949329093,
				),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 15000, 'IRT', false, null, '09120000000' );

		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders );
		$url       = $processor->start_payment( 42, self::CALLBACK );

		$this->assertSame( 'https://gateway.zibal.ir/start/4949329093', $url );
		$this->assertSame( 150000, $transport->calls[0]['body']['amount'] );
		$this->assertSame( 4949329093, $orders->orders[42]['track_id'] );
	}

	public function test_handle_callback_marks_order_paid_on_verify_100(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL => array(
					'result'    => 100,
					'refNumber' => 987654,
					'amount'    => 150000,
				),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'IRR', false, 4949329093, '' );

		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders );

		$this->assertTrue( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertTrue( $orders->orders[42]['paid'] );
		$this->assertSame( array( 'mark_paid:987654' ), $orders->events );
	}

	public function test_handle_callback_is_idempotent_when_order_already_paid(): void {
		$transport          = new FakeTransport();
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'IRR', true, 4949329093, '' );

		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders );

		$this->assertTrue( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertCount( 0, $transport->calls );
		$this->assertSame( array(), $orders->events );
	}

	public function test_handle_callback_rejects_mismatched_track_id(): void {
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'IRR', false, 111111, '' );

		$processor = new PaymentProcessor( new ZibalClient( 'zibal', new FakeTransport() ), $orders );

		$this->expectException( \InvalidArgumentException::class );
		$processor->handle_callback( 42, 222222 );
	}

	public function test_handle_callback_marks_order_failed_on_verify_202(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL => array( 'result' => 202 ),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'IRR', false, 4949329093, '' );

		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders );

		$this->assertFalse( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertFalse( $orders->orders[42]['paid'] );
		$this->assertSame( array( 'mark_failed:Zibal verify failed (result: 202)' ), $orders->events );
	}

	/**
	 * H-01 regression: an already-paid order must NOT answer "true" to a
	 * caller presenting the wrong trackId.
	 *
	 * Before the fix the paid shortcut ran first, so this returned true and
	 * ZibalGateway::handle_wc_callback() 302-redirected to
	 * get_checkout_order_received_url() — leaking that order's secret key to
	 * anyone who could enumerate order ids.
	 *
	 * Input:    order 42, paid=true, stored track_id=4949329093; callback trackId=111111
	 * Action:   handle_callback( 42, 111111 )
	 * Expected: \InvalidArgumentException (auth before answer)
	 * Actual:   see assertion below
	 */
	public function test_handle_callback_rejects_wrong_track_id_even_when_order_is_already_paid(): void {
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'IRR', true, 4949329093, '' );

		$processor = new PaymentProcessor( new ZibalClient( 'zibal', new FakeTransport() ), $orders );

		$this->expectException( \InvalidArgumentException::class );
		$processor->handle_callback( 42, 111111 );
	}

	/**
	 * H-01 must not break the legitimate idempotent replay: the SAME trackId
	 * against an already-paid order still short-circuits with no re-verify.
	 *
	 * Input:    order 42, paid=true, stored track_id=4949329093; callback trackId=4949329093
	 * Action:   handle_callback( 42, 4949329093 )
	 * Expected: true, zero transport calls, zero order mutations
	 * Actual:   see assertions below
	 */
	public function test_handle_callback_idempotent_replay_still_short_circuits_after_h01_fix(): void {
		$transport          = new FakeTransport();
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'IRR', true, 4949329093, '' );

		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders );

		$this->assertTrue( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertCount( 0, $transport->calls, 'Replay must not call /v1/verify again.' );
		$this->assertSame( array(), $orders->events, 'Replay must not mutate the order.' );
	}

	/**
	 * H-02: a rejected callback must leave an audit trail.
	 *
	 * Input:    order 42 with no stored track_id; callback trackId=999
	 * Action:   handle_callback( 42, 999 )
	 * Expected: throws, and exactly one "warning" record naming the rejection
	 * Actual:   see assertions below
	 */
	public function test_handle_callback_records_an_audit_entry_when_it_rejects_a_callback(): void {
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'IRR', false, null, '' );

		$audit     = new SpyAuditLogger();
		$processor = new PaymentProcessor( new ZibalClient( 'zibal', new FakeTransport() ), $orders, $audit );

		try {
			$processor->handle_callback( 42, 999 );
			$this->fail( 'Expected \\InvalidArgumentException for a callback with no stored trackId.' );
		} catch ( \InvalidArgumentException ) {
			// Expected: reaching here proves the missing trackId was rejected.
			$this->addToAssertionCount( 1 );
		}

		$this->assertSame( array( 'warning' ), $audit->levels() );
		$this->assertStringContainsString( 'trackId does not match order', $audit->records[0] );
	}

	/**
	 * H-02: a successful payment must leave an audit trail naming the ref.
	 *
	 * Input:    order 42, unpaid, stored track_id=4949329093; /v1/verify -> 100 + refNumber 987654
	 * Action:   handle_callback( 42, 4949329093 )
	 * Expected: true, and one "info" record about marking the order paid
	 * Actual:   see assertions below
	 */
	public function test_handle_callback_records_an_audit_entry_when_it_marks_an_order_paid(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL => array(
					'result'    => 100,
					'refNumber' => 987654,
					'amount'    => 150000,
				),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'IRR', false, 4949329093, '' );

		$audit     = new SpyAuditLogger();
		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders, $audit );

		$this->assertTrue( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertContains( 'info|Zibal payment verified; order marked paid', $audit->records );
	}

	/**
	 * H-02: a failed verify must leave an audit trail too.
	 *
	 * Input:    order 42, unpaid, stored track_id=4949329093; /v1/verify -> 202
	 * Action:   handle_callback( 42, 4949329093 )
	 * Expected: false, and one "warning" record naming the verify failure
	 * Actual:   see assertions below
	 */
	public function test_handle_callback_records_an_audit_entry_when_verify_fails(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL => array( 'result' => 202 ),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'IRR', false, 4949329093, '' );

		$audit     = new SpyAuditLogger();
		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders, $audit );

		$this->assertFalse( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertContains( 'warning|Zibal verify failed; order marked failed', $audit->records );
	}

	/**
	 * H-02: requesting a transaction must leave an audit trail.
	 *
	 * Input:    order 42, 15000 IRT; /v1/request -> 100 + trackId 4949329093
	 * Action:   start_payment( 42, CALLBACK )
	 * Expected: start URL returned, and one "info" record naming the order
	 * Actual:   see assertions below
	 */
	public function test_start_payment_records_an_audit_entry(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::REQUEST_URL => array(
					'result'  => 100,
					'trackId' => 4949329093,
				),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 15000, 'IRT', false, null, '09120000000' );

		$audit     = new SpyAuditLogger();
		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders, $audit );

		$processor->start_payment( 42, self::CALLBACK );

		$this->assertContains( 'info|Zibal transaction requested', $audit->records );
	}

	/**
	 * M-04: an already-paid order must never open a second Zibal transaction.
	 *
	 * Input:    order 42, paid=true, 15000 IRT; /v1/request configured to answer 100
	 * Action:   start_payment( 42, CALLBACK )
	 * Expected: \RuntimeException, ZERO transport calls (no second charge), audit warning
	 * Actual:   see assertions below
	 *
	 * Before the guard the transport WOULD have been called - a replayed
	 * checkout submission asked Zibal for a fresh amount against a settled
	 * order.
	 */
	public function test_start_payment_refuses_an_order_that_is_already_paid(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::REQUEST_URL => array(
					'result'  => 100,
					'trackId' => 4949329093,
				),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 15000, 'IRT', true, 4949329093, '09120000000' );

		$audit     = new SpyAuditLogger();
		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders, $audit );

		// Captured rather than asserted inside the try: PHPUnit's own
		// AssertionFailedError extends \RuntimeException, so a $this->fail()
		// inside the block would be caught here and reported as a confusing
		// secondary failure instead of "expected exception was not thrown".
		$thrown = null;
		try {
			$processor->start_payment( 42, self::CALLBACK );
		} catch ( \RuntimeException $e ) {
			$thrown = $e;
		}

		$this->assertNotNull(
			$thrown,
			'Expected \\RuntimeException for an already-paid order, but start_payment() returned normally - a second Zibal transaction was requested.'
		);
		$this->assertStringContainsString( 'already paid', $thrown->getMessage() );

		$this->assertCount( 0, $transport->calls, 'No Zibal transaction may be requested for a paid order.' );
		$this->assertSame( array(), $orders->events, 'The order must not be mutated.' );
		$this->assertContains(
			'warning|Refused to start a payment for an order that is already paid',
			$audit->records
		);
	}

	/**
	 * M-04 must not break the normal path: an UNPAID order still requests,
	 * saves the track id and returns the gateway URL.
	 *
	 * Input:    order 42, paid=false, 15000 IRT; /v1/request -> 100 + trackId 4949329093
	 * Action:   start_payment( 42, CALLBACK )
	 * Expected: start URL, one transport call, track id persisted
	 * Actual:   see assertions below
	 */
	public function test_start_payment_still_requests_a_transaction_for_an_unpaid_order(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::REQUEST_URL => array(
					'result'  => 100,
					'trackId' => 4949329093,
				),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 15000, 'IRT', false, null, '09120000000' );

		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders );

		$url = $processor->start_payment( 42, self::CALLBACK );

		$this->assertSame( 'https://gateway.zibal.ir/start/4949329093', $url );
		$this->assertCount( 1, $transport->calls );
		$this->assertSame( 4949329093, $orders->orders[42]['track_id'] );
	}

	/**
	 * Amount reconciliation: a verify that settled a different amount than
	 * the order total must never mark the order paid.
	 *
	 * Input:    order 42, 150000 IRR, unpaid, track_id=4949329093; /v1/verify -> 100, amount 1000
	 * Action:   handle_callback( 42, 4949329093 )
	 * Expected: false, order failed with both amounts named, one "error" audit record
	 * Actual:   see assertions below
	 */
	public function test_handle_callback_marks_order_failed_when_settled_amount_differs(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL => array(
					'result'    => 100,
					'refNumber' => 987654,
					'amount'    => 1000,
				),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'IRR', false, 4949329093, '' );

		$audit     = new SpyAuditLogger();
		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders, $audit );

		$this->assertFalse( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertFalse( $orders->orders[42]['paid'] );
		$this->assertSame( array( 'mark_failed:Zibal amount mismatch (expected 150000 Rial, settled 1000 Rial)' ), $orders->events );
		$this->assertContains( 'error|Zibal settled amount does not match the order total; order marked failed', $audit->records );
	}

	/**
	 * The settled amount is compared in Rial, after the same Toman -> Rial
	 * conversion start_payment() applied.
	 *
	 * Input:    order 42, 15000 IRT, unpaid; /v1/verify -> 100, amount 150000
	 * Action:   handle_callback( 42, 4949329093 )
	 * Expected: true, order marked paid
	 * Actual:   see assertions below
	 */
	public function test_handle_callback_reconciles_toman_orders_in_rial(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL => array(
					'result'    => 100,
					'refNumber' => 987654,
					'amount'    => 150000,
				),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 15000, 'IRT', false, 4949329093, '' );

		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders );

		$this->assertTrue( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertSame( array( 'mark_paid:987654' ), $orders->events );
	}

	/**
	 * Zibal's official plugin compares `amount` as a string, so a digit
	 * string must reconcile exactly like the integer it spells.
	 *
	 * Input:    order 42, 150000 IRR; /v1/verify -> 100, amount "150000"
	 * Action:   handle_callback( 42, 4949329093 )
	 * Expected: true, order marked paid
	 * Actual:   see assertions below
	 */
	public function test_handle_callback_accepts_a_digit_string_settled_amount(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL => array(
					'result'    => 100,
					'refNumber' => 987654,
					'amount'    => '150000',
				),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'IRR', false, 4949329093, '' );

		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders );

		$this->assertTrue( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertSame( array( 'mark_paid:987654' ), $orders->events );
	}

	/**
	 * A verify success without an amount (e.g. `201 already verified`) is
	 * reconciled through inquiry, decided by `status` only.
	 *
	 * Input:    order 42, 150000 IRR; /v1/verify -> 201 (no amount); /v1/inquiry -> result 100, status 1, amount 150000, refNumber 555
	 * Action:   handle_callback( 42, 4949329093 )
	 * Expected: true, order marked paid, inquiry was called
	 * Actual:   see assertions below
	 */
	public function test_handle_callback_falls_back_to_inquiry_when_verify_carries_no_amount(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL  => array( 'result' => 201 ),
				ZibalClient::INQUIRY_URL => array(
					'result' => 100,
					'status' => 1,
					'amount' => 150000,
				),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'IRR', false, 4949329093, '' );

		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders );

		$this->assertTrue( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertSame( ZibalClient::INQUIRY_URL, $transport->calls[1]['url'] );
		$this->assertSame( array( 'mark_paid:4949329093' ), $orders->events );
	}

	/**
	 * AGENTS.md §4: an inquiry `result: 100` is not payment status. When
	 * verify carries no amount and inquiry's `status` is not 1, nothing is
	 * proven, so the order is left untouched (not failed: a concurrent
	 * callback may already have marked it paid).
	 *
	 * Input:    order 42; /v1/verify -> 201 (no amount); /v1/inquiry -> result 100, status -1, amount 150000
	 * Action:   handle_callback( 42, 4949329093 )
	 * Expected: false, no order event, one "error" audit record
	 * Actual:   see assertions below
	 */
	public function test_handle_callback_leaves_order_untouched_when_amount_cannot_be_proven(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL  => array( 'result' => 201 ),
				ZibalClient::INQUIRY_URL => array(
					'result' => 100,
					'status' => -1,
					'amount' => 150000,
				),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'IRR', false, 4949329093, '' );

		$audit     = new SpyAuditLogger();
		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders, $audit );

		$this->assertFalse( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertFalse( $orders->orders[42]['paid'] );
		$this->assertSame( array(), $orders->events );
		$this->assertContains( 'error|Zibal verify succeeded but the settled amount could not be proven; order left for manual reconciliation', $audit->records );
	}

	/**
	 * A malformed settled amount is "unknown", never coerced.
	 *
	 * Input:    order 42; /v1/verify -> 100, amount "150000.5"; /v1/inquiry -> status 1, amount -5
	 * Action:   handle_callback( 42, 4949329093 )
	 * Expected: false, no order event
	 * Actual:   see assertions below
	 */
	public function test_handle_callback_rejects_malformed_settled_amounts(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL  => array(
					'result' => 100,
					'amount' => '150000.5',
				),
				ZibalClient::INQUIRY_URL => array(
					'status' => 1,
					'amount' => -5,
				),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'IRR', false, 4949329093, '' );

		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders );

		$this->assertFalse( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertSame( array(), $orders->events );
	}

	/**
	 * F-01: a second checkout submission while initiation is in progress must
	 * be refused before any provider transaction is opened.
	 *
	 * Input:    order 42 unpaid, initiation lock held by another request
	 * Action:   start_payment( 42, CALLBACK )
	 * Expected: RuntimeException, zero provider calls, warning audit
	 * Actual:   see assertions below
	 */
	public function test_start_payment_refuses_while_initiation_lock_is_held(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::REQUEST_URL => array(
					'result'  => 100,
					'trackId' => 4949329093,
				),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 15000, 'IRT', false, null, '09120000000' );
		$audit              = new SpyAuditLogger();

		$held = $orders->acquire_lock( 42, 'payment_initiation', 45 );
		$this->assertNotNull( $held );

		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders, $audit );

		$thrown = null;
		try {
			$processor->start_payment( 42, self::CALLBACK );
		} catch ( \RuntimeException $e ) {
			$thrown = $e;
		}

		$orders->release_lock( 42, 'payment_initiation', (string) $held );

		$this->assertNotNull( $thrown, 'A concurrent initiation must be refused.' );
		$this->assertStringContainsString( 'already in progress', $thrown->getMessage() );
		$this->assertCount( 0, $transport->calls, 'No second provider transaction may be opened.' );
		$this->assertContains( 'warning|Refused to start a payment: initiation already in progress', $audit->records );
	}

	/**
	 * F-01: an existing trackId is reused instead of opening another provider
	 * transaction for the same order.
	 *
	 * Input:    order 42 unpaid with stored trackId 4949329093; no queued transport response
	 * Action:   start_payment( 42, CALLBACK )
	 * Expected: stored trackId's start URL, zero transport calls, info audit
	 * Actual:   see assertions below
	 */
	public function test_start_payment_reuses_existing_track_id_without_calling_provider(): void {
		$transport          = new FakeTransport();
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 15000, 'IRT', false, 4949329093, '09120000000' );
		$audit              = new SpyAuditLogger();
		$processor          = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders, $audit );

		$url = $processor->start_payment( 42, self::CALLBACK );

		$this->assertSame( 'https://gateway.zibal.ir/start/4949329093', $url );
		$this->assertCount( 0, $transport->calls );
		$this->assertSame( array(), $orders->events );
		$this->assertContains( 'info|Reused existing Zibal transaction for order', $audit->records );
	}

	/**
	 * F-01: the initiation lock must be released on both success and failure.
	 */
	public function test_start_payment_releases_initiation_lock_after_success_and_failure(): void {
		$success_transport  = new FakeTransport(
			array(
				ZibalClient::REQUEST_URL => array(
					'result'  => 100,
					'trackId' => 4949329093,
				),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 15000, 'IRT', false, null, '09120000000' );
		$processor          = new PaymentProcessor( new ZibalClient( 'zibal', $success_transport ), $orders );

		$processor->start_payment( 42, self::CALLBACK );

		$lock = $orders->acquire_lock( 42, 'payment_initiation', 45 );
		$this->assertNotNull( $lock, 'The initiation lock must be released after success.' );
		$orders->release_lock( 42, 'payment_initiation', $lock );

		$failure_transport  = new FakeTransport(
			array(
				ZibalClient::REQUEST_URL => array( 'result' => 102 ),
			)
		);
		$orders->orders[42] = $this->order_row( 15000, 'IRT', false, null, '09120000000' );
		$failing            = new PaymentProcessor( new ZibalClient( 'zibal', $failure_transport ), $orders );

		try {
			$failing->start_payment( 42, self::CALLBACK );
			$this->fail( 'Expected RuntimeException for a failed Zibal request.' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'result 102', $e->getMessage() );
		}

		$lock = $orders->acquire_lock( 42, 'payment_initiation', 45 );
		$this->assertNotNull( $lock, 'The initiation lock must be released after a provider failure.' );
		$orders->release_lock( 42, 'payment_initiation', $lock );
		$this->assertNull( $orders->orders[42]['track_id'] );
	}

	/**
	 * F-01: a write-once trackId conflict must not overwrite the recorded
	 * transaction; the conflicting provider transaction is surfaced as error.
	 */
	public function test_start_payment_refuses_a_conflicting_track_id_write(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::REQUEST_URL => array(
					'result'  => 100,
					'trackId' => 4949329093,
				),
			)
		);
		$orders             = new class() extends InMemoryOrderGateway {
			public function get_order_summary( int $order_id ): array {
				$summary             = parent::get_order_summary( $order_id );
				$summary['track_id'] = null;

				return $summary;
			}

			public function save_track_id( int $order_id, int $track_id ): bool {
				return false;
			}
		};
		$orders->orders[42] = $this->order_row( 15000, 'IRT', false, null, '09120000000' );
		$audit              = new SpyAuditLogger();
		$processor          = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders, $audit );

		$thrown = null;
		try {
			$processor->start_payment( 42, self::CALLBACK );
		} catch ( \RuntimeException $e ) {
			$thrown = $e;
		}

		$this->assertNotNull( $thrown );
		$this->assertStringContainsString( 'already has a different Zibal trackId', $thrown->getMessage() );
		$this->assertContains( 'error|Refused to overwrite an existing Zibal trackId', $audit->records );
		$this->assertNull( $orders->orders[42]['track_id'] );
		$this->assertSame( array(), $orders->events );
	}

	/**
	 * F-01: a concurrent callback must not start a second verify while another
	 * request holds the callback lock.
	 */
	public function test_handle_callback_refuses_while_callback_lock_is_held(): void {
		$transport          = new FakeTransport();
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'IRR', false, 4949329093, '' );
		$audit              = new SpyAuditLogger();

		$held = $orders->acquire_lock( 42, 'callback', 75 );
		$this->assertNotNull( $held );

		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders, $audit );
		$result    = $processor->handle_callback( 42, 4949329093 );

		$orders->release_lock( 42, 'callback', (string) $held );

		$this->assertFalse( $result );
		$this->assertCount( 0, $transport->calls );
		$this->assertContains( 'warning|Zibal callback skipped: another callback is already being processed', $audit->records );
	}

	/**
	 * F-01: if the lock holder settles the order before the waiting callback
	 * can acquire the lock, the duplicate callback still reports success.
	 */
	public function test_handle_callback_returns_true_when_lock_holder_already_paid_order(): void {
		$orders             = new class() extends InMemoryOrderGateway {
			private int $reads = 0;

			public function get_order_summary( int $order_id ): array {
				$summary = parent::get_order_summary( $order_id );
				++$this->reads;
				if ( $this->reads > 1 ) {
					$summary['paid'] = true;
				}

				return $summary;
			}
		};
		$orders->orders[42] = $this->order_row( 150000, 'IRR', false, 4949329093, '' );
		$transport          = new FakeTransport();
		$audit              = new SpyAuditLogger();

		$held = $orders->acquire_lock( 42, 'callback', 75 );
		$this->assertNotNull( $held );

		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders, $audit );
		$result    = $processor->handle_callback( 42, 4949329093 );

		$orders->release_lock( 42, 'callback', (string) $held );

		$this->assertTrue( $result );
		$this->assertCount( 0, $transport->calls );
		$this->assertSame( array(), $orders->events );
		$this->assertContains( 'info|Zibal callback replayed for an already-paid order', $audit->records );
	}

	/**
	 * F-01: a duplicate callback arriving after settlement must not re-verify
	 * or run a second paid transition.
	 */
	public function test_handle_callback_duplicate_after_settlement_does_not_verify_or_fulfill_twice(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL => array(
					'result'    => 100,
					'refNumber' => 987654,
					'amount'    => 150000,
				),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'IRR', false, 4949329093, '' );
		$processor          = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders );

		$this->assertTrue( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertTrue( $processor->handle_callback( 42, 4949329093 ) );

		$this->assertCount( 1, $transport->calls, 'Only the first callback may call /v1/verify.' );
		$this->assertSame( array( 'mark_paid:987654' ), $orders->events, 'Only the first callback may fulfill the order.' );
	}

	/**
	 * F-01: a paid order that races with a failing verify must never regress
	 * to failed; the guarded mark_failed() refusal is reported as success.
	 */
	public function test_handle_callback_verify_failure_leaves_paid_order_untouched(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL => array( 'result' => 202 ),
			)
		);
		$orders             = new class() extends InMemoryOrderGateway {
			public function mark_failed( int $order_id, string $reason ): bool {
				return false;
			}
		};
		$orders->orders[42] = $this->order_row( 150000, 'IRR', false, 4949329093, '' );
		$audit              = new SpyAuditLogger();
		$processor          = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders, $audit );

		$this->assertTrue( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertSame( array(), $orders->events );
		$this->assertContains( 'warning|Zibal verify failed but the order is already paid; left untouched', $audit->records );
	}

	/**
	 * F-01: an amount mismatch racing with a concurrent paid state must also
	 * respect the guarded transition.
	 */
	public function test_handle_callback_amount_mismatch_leaves_paid_order_untouched(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL => array(
					'result'    => 100,
					'refNumber' => 987654,
					'amount'    => 1000,
				),
			)
		);
		$orders             = new class() extends InMemoryOrderGateway {
			public function mark_failed( int $order_id, string $reason ): bool {
				return false;
			}
		};
		$orders->orders[42] = $this->order_row( 150000, 'IRR', false, 4949329093, '' );
		$audit              = new SpyAuditLogger();
		$processor          = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders, $audit );

		$this->assertTrue( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertSame( array(), $orders->events );
		$this->assertContains( 'warning|Zibal amount mismatch but the order is already paid; left untouched', $audit->records );
	}

	/**
	 * F-01: a verify payload that explicitly names another provider order
	 * must not settle this order.
	 */
	public function test_handle_callback_rejects_verify_response_for_a_different_provider_order(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL => array(
					'result'    => 100,
					'refNumber' => 987654,
					'amount'    => 150000,
					'orderId'   => '999',
				),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'IRR', false, 4949329093, '' );
		$audit              = new SpyAuditLogger();
		$processor          = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders, $audit );

		$this->assertFalse( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertSame( array( 'mark_failed:Zibal verify response order mismatch' ), $orders->events );
		$this->assertCount( 1, $transport->calls );
		$this->assertContains( 'error|Zibal provider response order mismatch; order marked failed', $audit->records );
	}

	/**
	 * F-01: a matching provider order id (integer or numeric string) settles.
	 */
	public function test_handle_callback_accepts_matching_provider_order_id(): void {
		foreach ( array( 42, '42', ' 42 ' ) as $provider_order_id ) {
			$transport          = new FakeTransport(
				array(
					ZibalClient::VERIFY_URL => array(
						'result'    => 100,
						'refNumber' => 987654,
						'amount'    => 150000,
						'orderId'   => $provider_order_id,
					),
				)
			);
			$orders             = new InMemoryOrderGateway();
			$orders->orders[42] = $this->order_row( 150000, 'IRR', false, 4949329093, '' );
			$processor          = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders );

			$this->assertTrue( $processor->handle_callback( 42, 4949329093 ) );
			$this->assertSame( array( 'mark_paid:987654' ), $orders->events );
		}
	}

	/**
	 * F-01: an inquiry response naming a different provider order must not
	 * settle an order even when status/amount look plausible.
	 */
	public function test_handle_callback_rejects_inquiry_response_for_a_different_provider_order(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL  => array( 'result' => 201 ),
				ZibalClient::INQUIRY_URL => array(
					'result'  => 100,
					'status'  => 1,
					'amount'  => 150000,
					'orderId' => '999',
				),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'IRR', false, 4949329093, '' );
		$audit              = new SpyAuditLogger();
		$processor          = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders, $audit );

		$this->assertFalse( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertSame( array( 'mark_failed:Zibal inquiry response order mismatch' ), $orders->events );
		$this->assertCount( 2, $transport->calls );
		$this->assertContains( 'error|Zibal provider response order mismatch; order marked failed', $audit->records );
	}

	/**
	 * F-01: the inquiry fallback reconciles the settled amount in Rial too.
	 */
	public function test_handle_callback_marks_failed_when_inquiry_amount_differs(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL  => array( 'result' => 201 ),
				ZibalClient::INQUIRY_URL => array(
					'result' => 100,
					'status' => 1,
					'amount' => 140000,
				),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'IRR', false, 4949329093, '' );
		$processor          = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders );

		$this->assertFalse( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertSame(
			array( 'mark_failed:Zibal amount mismatch (expected 150000 Rial, settled 140000 Rial)' ),
			$orders->events
		);
	}

	/**
	 * F-01: inquiry status 2 (paid but unverified) is not verified evidence
	 * and must not mark an order paid; the order is left untouched.
	 */
	public function test_handle_callback_does_not_mark_paid_from_inquiry_when_status_is_not_verified(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL  => array( 'result' => 201 ),
				ZibalClient::INQUIRY_URL => array(
					'result' => 100,
					'status' => ZibalClient::STATUS_PAID_UNVERIFIED,
					'amount' => 150000,
				),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'IRR', false, 4949329093, '' );
		$processor          = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders );

		$this->assertFalse( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertFalse( $orders->orders[42]['paid'] );
		$this->assertSame( array(), $orders->events );
	}

	/**
	 * F-01: an unsuccessful verify ends the callback without spending an
	 * inquiry request; the order is marked failed once.
	 */
	public function test_handle_callback_does_not_call_inquiry_when_verify_fails(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL => array( 'result' => 202 ),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'IRR', false, 4949329093, '' );
		$processor          = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders );

		$this->assertFalse( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertCount( 1, $transport->calls );
		$this->assertSame( ZibalClient::VERIFY_URL, $transport->calls[0]['url'] );
		$this->assertSame( array( 'mark_failed:Zibal verify failed (result: 202)' ), $orders->events );
	}

	/**
	 * F-01: currency binding happens through the same Rial conversion as
	 * start_payment(); an unsupported order currency never settles as paid.
	 */
	public function test_handle_callback_rejects_unsupported_order_currency_without_marking_paid(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL => array(
					'result'    => 100,
					'refNumber' => 987654,
					'amount'    => 150000,
				),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'USD', false, 4949329093, '' );
		$processor          = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders );

		try {
			$processor->handle_callback( 42, 4949329093 );
			$this->fail( 'Expected InvalidArgumentException for an unsupported currency.' );
		} catch ( \InvalidArgumentException $e ) {
			$this->assertStringContainsString( 'Unsupported currency', $e->getMessage() );
		}

		$this->assertFalse( $orders->orders[42]['paid'] );
		$this->assertSame( array(), $orders->events );
		$lock = $orders->acquire_lock( 42, 'callback', 75 );
		$this->assertNotNull( $lock, 'The callback lock must be released after the exception.' );
		$orders->release_lock( 42, 'callback', $lock );
	}

	/**
	 * Build one order row with an honestly typed `paid` flag.
	 *
	 * The shape is DECLARED rather than left to inference on purpose: a
	 * literal `'paid' => false` written at the call site is constant-folded
	 * into the public property, and PHPStan then "proves" the later
	 * assertTrue()/assertFalse() impossible — even though handle_callback()
	 * legitimately mutates the row through the aliased gateway object.
	 * Declaring `paid: bool` states what the row actually is.
	 *
	 * @param int|float|string $amount
	 * @param int|null          $track_id
	 *
	 * @return mixed
	 */
	/**
	 * P1: after a failed verify, start_payment must request a NEW transaction,
	 * not reuse the stale trackId from the failed attempt.
	 *
	 * Input:    order 42, unpaid, stored track_id=4949329093; /v1/verify -> 202 (fail)
	 * Action:   handle_callback(42, 4949329093) then start_payment(42, CALLBACK)
	 * Expected: a new trackId is requested from Zibal (transport called), and
	 *           the order's active track_id is null after mark_failed.
	 */
	public function test_start_payment_requests_new_transaction_after_failed_verify(): void {
		$transport          = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL  => array( 'result' => 202 ),
				ZibalClient::REQUEST_URL => array(
					'result'  => 100,
					'trackId' => 9999999999,
				),
			)
		);
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 150000, 'IRR', false, 4949329093, '' );

		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders );

		$this->assertFalse( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertNull( $orders->orders[42]['track_id'], 'mark_failed must clear the active trackId' );
		$this->assertContains( 4949329093, $orders->orders[42]['track_id_history'] ?? array(), 'failed trackId must be preserved in history' );

		$url = $processor->start_payment( 42, self::CALLBACK );

		$this->assertSame( 'https://gateway.zibal.ir/start/9999999999', $url );
		$this->assertCount( 2, $transport->calls, 'verify + request must both be called' );
	}

	/**
	 * P1: reuse is preserved for a still-pending order (customer cancelled on
	 * the gateway page and returns to retry).
	 *
	 * Input:    order 42, unpaid, stored track_id=4949329093
	 * Action:   start_payment(42, CALLBACK) without any prior failure
	 * Expected: the existing trackId is reused, no Zibal request is made
	 */
	public function test_start_payment_reuses_track_id_for_pending_order(): void {
		$transport          = new FakeTransport();
		$orders             = new InMemoryOrderGateway();
		$orders->orders[42] = $this->order_row( 15000, 'IRT', false, 4949329093, '09120000000' );
		$audit              = new SpyAuditLogger();
		$processor          = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders, $audit );

		$url = $processor->start_payment( 42, self::CALLBACK );

		$this->assertSame( 'https://gateway.zibal.ir/start/4949329093', $url );
		$this->assertCount( 0, $transport->calls );
	}

	private function order_row( int|float|string $amount, string $currency, bool $paid, ?int $track_id, string $customer_mobile ): mixed {
		return array(
			'amount'          => $amount,
			'currency'        => $currency,
			'paid'            => $paid,
			'track_id'        => $track_id,
			'customer_mobile' => $customer_mobile,
		);
	}
}
