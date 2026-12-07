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
	 * @return array{amount: int|float|string, currency: string, paid: bool, track_id: int|null, customer_mobile: string}
	 */
	private function order_row( $amount, string $currency, bool $paid, $track_id, string $customer_mobile ): array {
		return array(
			'amount'          => $amount,
			'currency'        => $currency,
			'paid'            => $paid,
			'track_id'        => $track_id,
			'customer_mobile' => $customer_mobile,
		);
	}
}
