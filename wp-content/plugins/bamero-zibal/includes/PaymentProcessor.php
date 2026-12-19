<?php
/**
 * Bamero — idempotent, concurrency-safe Zibal payment orchestrator.
 *
 * @package Bamero\Zibal
 */

declare(strict_types=1);

namespace Bamero\Zibal;

use Bamero\Commerce\RialConverter;

/**
 * Idempotent orchestrator for starting and settling Zibal payments.
 *
 * Holds no WordPress and no database handle: every side effect goes through
 * OrderGatewayPort and AuditLogger, which is what makes the ordering rules
 * (M-04 already-paid refusal, H-01 trackId-before-paid, F-01 atomic
 * initiation/callback locks and guarded state transitions) unit-testable.
 */
final class PaymentProcessor {

	/** Lock scope for start_payment(). */
	private const SCOPE_INITIATION = 'payment_initiation';

	/** Lock scope for handle_callback(). */
	private const SCOPE_CALLBACK = 'callback';

	/** Must exceed the 30-second cURL timeout with margin. */
	private const INITIATION_LOCK_TTL = 45;

	/** Must cover a bounded verify + inquiry pair (two 30-second calls). */
	private const CALLBACK_LOCK_TTL = 75;

	/**
	 * Bind the gateway client, the order port and the audit sink.
	 *
	 * @param ZibalClient      $client  Gateway client used for request/verify.
	 * @param OrderGatewayPort $orders  Order persistence and state transitions.
	 * @param AuditLogger      $audit   Audit sink; defaults to a silent one.
	 */
	public function __construct(
		private readonly ZibalClient $client,
		private readonly OrderGatewayPort $orders,
		private readonly AuditLogger $audit = new NullAuditLogger(),
	) {
	}

	/**
	 * Initiate a Zibal payment for an order and return the gateway redirect URL.
	 *
	 * F-01: a single atomic order lock serializes initiation across requests,
	 * so two concurrent checkout submissions can never both open a provider
	 * transaction. A previously recorded trackId is reused without contacting
	 * Zibal again, and trackId persistence is write-once.
	 *
	 * M-04: refuses an order that is already settled, so a replayed checkout
	 * submission (double click, stale cart, crafted POST) can never ask Zibal
	 * for a second amount against a paid order.
	 *
	 * @param int    $order_id     WooCommerce order ID to charge.
	 * @param string $callback_url Absolute URL Zibal returns the customer to.
	 *
	 * @return string Hosted payment URL to redirect the customer to.
	 *
	 * @throws \InvalidArgumentException On invalid amount, currency, or callback URL.
	 * @throws \RuntimeException         When the order is already paid, initiation is busy, or Zibal rejects the request.
	 *
	 * @phpcs:ignore Squiz.Commenting.FunctionCommentThrowTag.WrongNumber -- \InvalidArgumentException is thrown by RialConverter::to_rial() and ZibalClient::request_transaction(), never literally here, so the sniff counts one thrown class against two tags. The tag stays because it is part of this method's contract to its caller.
	 */
	public function start_payment( int $order_id, string $callback_url ): string {
		$lock = $this->orders->acquire_lock( $order_id, self::SCOPE_INITIATION, self::INITIATION_LOCK_TTL );
		if ( null === $lock ) {
			$this->audit->log(
				'warning',
				'Refused to start a payment: initiation already in progress',
				array( 'order_id' => $order_id )
			);

			throw new \RuntimeException( sprintf( 'Payment initiation already in progress for order #%d', $order_id ) );
		}

		try {
			$order = $this->orders->get_order_summary( $order_id );

			if ( $order['paid'] ) {
				$this->audit->log(
					'warning',
					'Refused to start a payment for an order that is already paid',
					array( 'order_id' => $order_id )
				);

				throw new \RuntimeException( sprintf( 'Order #%d is already paid', $order_id ) );
			}

			if ( null !== $order['track_id'] ) {
				$this->audit->log(
					'info',
					'Reused existing Zibal transaction for order',
					array(
						'order_id' => $order_id,
						'track_id' => $order['track_id'],
					)
				);

				return $this->client->start_url( $order['track_id'] );
			}

			$amount_rial = RialConverter::to_rial( $order['amount'], $order['currency'] );

			$response = $this->client->request_transaction(
				$amount_rial,
				$callback_url,
				(string) $order_id,
				sprintf( 'Bamero Order #%d', $order_id ),
				$order['customer_mobile']
			);

			$result   = ZibalClient::response_int( $response, 'result' );
			$track_id = ZibalClient::response_int( $response, 'trackId' );

			if ( ZibalClient::RESULT_OK !== $result || null === $track_id || $track_id <= 0 ) {
				throw new \RuntimeException(
					sprintf( 'Zibal request failed with result %s', null === $result ? 'unknown' : (string) $result )
				);
			}

			if ( ! $this->orders->save_track_id( $order_id, $track_id ) ) {
				$this->audit->log(
					'error',
					'Refused to overwrite an existing Zibal trackId',
					array(
						'order_id' => $order_id,
						'track_id' => $track_id,
					)
				);

				throw new \RuntimeException( sprintf( 'Order #%d already has a different Zibal trackId', $order_id ) );
			}

			$this->audit->log(
				'info',
				'Zibal transaction requested',
				array(
					'order_id'    => $order_id,
					'amount_rial' => $amount_rial,
					'track_id'    => $track_id,
				)
			);

			return $this->client->start_url( $track_id );
		} finally {
			$this->orders->release_lock( $order_id, self::SCOPE_INITIATION, $lock );
		}//end try
	}

	/**
	 * Handle a Zibal callback deterministically and idempotently.
	 *
	 * H-01: the trackId check MUST run before any "already paid" answer.
	 * Previously the paid shortcut returned true first, so a caller who knew
	 * only an order id was told "yes" for any already-paid order, and
	 * ZibalGateway::handle_wc_callback() then 302-redirected to
	 * get_checkout_order_received_url() — whose query string carries that
	 * order's secret key. trackId now gates every answer, including the
	 * idempotent replay one, so a legitimate repeat callback (same order,
	 * same trackId) still short-circuits without re-verifying.
	 *
	 * F-01: unpaid callbacks serialize on a per-order atomic lock, re-read the
	 * order under that lock, and use guarded paid/failed transitions. A
	 * concurrent duplicate does no provider call and cannot regress a paid
	 * order to failed.
	 *
	 * Amount reconciliation: a successful verify marks the order paid ONLY
	 * when the amount Zibal settled equals the order total converted to Rial
	 * exactly as start_payment() converted it. A provider response that
	 * carries an orderId must match the order being settled.
	 *
	 * @param int $order_id WooCommerce order ID the callback names.
	 * @param int $track_id trackId Zibal echoed back for that order.
	 *
	 * @return bool True when the order is (or already was) paid.
	 *
	 * @throws \InvalidArgumentException On trackId mismatch, or an order total that cannot be converted to Rial.
	 * @throws TransportException        When verify or inquiry cannot reach Zibal.
	 *
	 * @phpcs:ignore Squiz.Commenting.FunctionCommentThrowTag.WrongNumber -- TransportException propagates from ZibalClient::verify()/inquiry() and the conversion \InvalidArgumentException from RialConverter::to_rial(); neither is thrown literally here, so the sniff counts fewer thrown classes than this method's contract documents.
	 */
	public function handle_callback( int $order_id, int $track_id ): bool {
		$order = $this->orders->get_order_summary( $order_id );
		$this->assert_track_id_matches( $order_id, $track_id, $order );

		if ( $order['paid'] ) {
			$this->audit->log(
				'info',
				'Zibal callback replayed for an already-paid order',
				array(
					'order_id' => $order_id,
					'track_id' => $track_id,
				)
			);

			return true;
		}

		$lock = $this->orders->acquire_lock( $order_id, self::SCOPE_CALLBACK, self::CALLBACK_LOCK_TTL );
		if ( null === $lock ) {
			$current = $this->orders->get_order_summary( $order_id );

			if ( $current['paid'] && $current['track_id'] === $track_id ) {
				$this->audit->log(
					'info',
					'Zibal callback replayed for an already-paid order',
					array(
						'order_id' => $order_id,
						'track_id' => $track_id,
					)
				);

				return true;
			}

			$this->audit->log(
				'warning',
				'Zibal callback skipped: another callback is already being processed',
				array(
					'order_id' => $order_id,
					'track_id' => $track_id,
				)
			);

			return false;
		}//end if

		try {
			// Re-read under the lock: another request may have settled the
			// order between the first read and lock acquisition.
			$order = $this->orders->get_order_summary( $order_id );
			$this->assert_track_id_matches( $order_id, $track_id, $order );

			if ( $order['paid'] ) {
				$this->audit->log(
					'info',
					'Zibal callback replayed for an already-paid order',
					array(
						'order_id' => $order_id,
						'track_id' => $track_id,
					)
				);

				return true;
			}

			$response = $this->client->verify( $track_id );

			if ( ! $this->provider_order_matches( $response, $order_id ) ) {
				$this->refuse_mismatched_provider_order( $order_id, $track_id, 'verify' );

				return false;
			}

			if ( ZibalClient::verify_succeeded( $response ) ) {
				return $this->settle_verified_payment( $order_id, $track_id, $order, $response );
			}

			$result = ZibalClient::response_int( $response, 'result' );
			$reason = sprintf( 'Zibal verify failed (result: %s)', null === $result ? 'unknown' : (string) $result );
			$marked = $this->orders->mark_failed( $order_id, $reason );

			if ( ! $marked ) {
				$this->audit->log(
					'warning',
					'Zibal verify failed but the order is already paid; left untouched',
					array(
						'order_id' => $order_id,
						'track_id' => $track_id,
						'result'   => $result,
					)
				);

				return true;
			}

			$this->audit->log(
				'warning',
				'Zibal verify failed; order marked failed',
				array(
					'order_id' => $order_id,
					'track_id' => $track_id,
					'result'   => $result,
				)
			);

			return false;
		} finally {
			$this->orders->release_lock( $order_id, self::SCOPE_CALLBACK, $lock );
		}//end try
	}

	/**
	 * Settle a verify that Zibal reported successful: reconcile the settled
	 * amount with the order total, then mark the order paid or failed.
	 *
	 * @param int                                                                                                        $order_id WooCommerce order ID.
	 * @param int                                                                                                        $track_id Zibal trackId already matched to the order.
	 * @param array{amount: int|float|string, currency: string, paid: bool, track_id: int|null, customer_mobile: string} $order    Order summary from the port.
	 * @param array<string, mixed>                                                                                       $response Successful verify response.
	 *
	 * @return bool True when the order was marked paid.
	 *
	 * @throws \InvalidArgumentException When the order total cannot be converted to Rial.
	 * @throws TransportException        When the inquiry fallback cannot reach Zibal.
	 *
	 * @phpcs:ignore Squiz.Commenting.FunctionCommentThrowTag.WrongNumber -- both exceptions propagate from RialConverter::to_rial() and ZibalClient::inquiry(); neither is thrown literally here.
	 */
	private function settle_verified_payment( int $order_id, int $track_id, array $order, array $response ): bool {
		$expected_rial = RialConverter::to_rial( $order['amount'], $order['currency'] );
		$settled_rial  = self::settled_amount( $response );

		if ( null === $settled_rial ) {
			$inquiry = $this->client->inquiry( $track_id );

			if ( ! $this->provider_order_matches( $inquiry, $order_id ) ) {
				$this->refuse_mismatched_provider_order( $order_id, $track_id, 'inquiry' );

				return false;
			}

			if ( ZibalClient::inquiry_is_paid( $inquiry ) ) {
				$settled_rial = self::settled_amount( $inquiry );
			}
		}

		if ( null === $settled_rial ) {
			$this->audit->log(
				'error',
				'Zibal verify succeeded but the settled amount could not be proven; order left for manual reconciliation',
				array(
					'order_id'      => $order_id,
					'track_id'      => $track_id,
					'expected_rial' => $expected_rial,
				)
			);

			return false;
		}

		if ( $settled_rial !== $expected_rial ) {
			$marked = $this->orders->mark_failed(
				$order_id,
				sprintf( 'Zibal amount mismatch (expected %d Rial, settled %d Rial)', $expected_rial, $settled_rial )
			);

			if ( ! $marked ) {
				$this->audit->log(
					'warning',
					'Zibal amount mismatch but the order is already paid; left untouched',
					array(
						'order_id'      => $order_id,
						'track_id'      => $track_id,
						'expected_rial' => $expected_rial,
						'settled_rial'  => $settled_rial,
					)
				);

				return true;
			}

			$this->audit->log(
				'error',
				'Zibal settled amount does not match the order total; order marked failed',
				array(
					'order_id'      => $order_id,
					'track_id'      => $track_id,
					'expected_rial' => $expected_rial,
					'settled_rial'  => $settled_rial,
				)
			);

			return false;
		}//end if

		$ref_number = ZibalClient::response_int( $response, 'refNumber' );
		$this->orders->mark_paid( $order_id, null !== $ref_number ? (string) $ref_number : (string) $track_id );

		$this->audit->log(
			'info',
			'Zibal payment verified; order marked paid',
			array(
				'order_id'   => $order_id,
				'track_id'   => $track_id,
				'ref_number' => $ref_number,
			)
		);

		return true;
	}

	/**
	 * Reject a callback whose echoed trackId does not match the stored one.
	 *
	 * @param int                                                                                                        $order_id WooCommerce order ID.
	 * @param int                                                                                                        $track_id Callback trackId.
	 * @param array{amount: int|float|string, currency: string, paid: bool, track_id: int|null, customer_mobile: string} $order    Order summary.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException Always, after logging the audit warning.
	 */
	private function assert_track_id_matches( int $order_id, int $track_id, array $order ): void {
		if ( null !== $order['track_id'] && $order['track_id'] === $track_id ) {
			return;
		}

		$this->audit->log(
			'warning',
			'Zibal callback rejected: trackId does not match order',
			array(
				'order_id' => $order_id,
				'track_id' => $track_id,
				'paid'     => $order['paid'],
			)
		);

		throw new \InvalidArgumentException( 'trackId does not match order' );
	}

	/**
	 * Reject a provider response that explicitly names a different order.
	 *
	 * Zibal's verify/inquiry payload may omit orderId; absence is not a
	 * mismatch. When it IS present it must bind to this exact order. A
	 * mismatch is marked failed through the guarded transition (never
	 * overwriting a paid order) and audited.
	 *
	 * @param int    $order_id WooCommerce order ID.
	 * @param int    $track_id Zibal trackId.
	 * @param string $source   Provider call name: verify or inquiry.
	 *
	 * @return void
	 */
	private function refuse_mismatched_provider_order( int $order_id, int $track_id, string $source ): void {
		$marked = $this->orders->mark_failed(
			$order_id,
			sprintf( 'Zibal %s response order mismatch', $source )
		);

		$this->audit->log(
			'error',
			'Zibal provider response order mismatch; order marked failed',
			array(
				'order_id' => $order_id,
				'track_id' => $track_id,
				'source'   => $source,
				'marked'   => $marked,
			)
		);
	}

	/**
	 * Whether a provider response proves it belongs to this order.
	 *
	 * @param array<string, mixed> $response Raw provider verify/inquiry response.
	 * @param int                  $order_id WooCommerce order ID.
	 *
	 * @return bool True when orderId is absent/empty or equals this order.
	 */
	private function provider_order_matches( array $response, int $order_id ): bool {
		if ( ! array_key_exists( 'orderId', $response ) || null === $response['orderId'] || '' === $response['orderId'] ) {
			return true;
		}

		$provider_order = $response['orderId'];

		if ( is_int( $provider_order ) ) {
			return $provider_order === $order_id;
		}

		if ( is_string( $provider_order ) ) {
			return trim( $provider_order ) === (string) $order_id;
		}

		return false;
	}

	/**
	 * Read the settled amount (Rial) out of a Zibal verify or inquiry response.
	 *
	 * Accepts a JSON integer or a string of decimal digits — Zibal's official
	 * plugin compares the field as a string, so both encodings are treated as
	 * the same number. Anything else (absent, negative, decimal, empty) is
	 * "unknown" and returns null, never a coerced guess.
	 *
	 * @param array<string, mixed> $response Raw Zibal response.
	 *
	 * @return int|null The settled amount in Rial, or null when it is not a positive integer.
	 */
	private static function settled_amount( array $response ): ?int {
		$amount = $response['amount'] ?? null;

		if ( is_string( $amount ) && 1 === preg_match( '/^[0-9]{1,18}$/', $amount ) ) {
			$amount = (int) $amount;
		}

		return is_int( $amount ) && $amount > 0 ? $amount : null;
	}
}
