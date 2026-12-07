<?php
/**
 * Bamero — idempotent Zibal payment orchestrator.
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
 * (M-04 already-paid refusal, H-01 trackId-before-paid) unit-testable.
 */
final class PaymentProcessor {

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
	 * @throws \RuntimeException         When the order is already paid, or Zibal rejects the request.
	 *
	 * @phpcs:ignore Squiz.Commenting.FunctionCommentThrowTag.WrongNumber -- \InvalidArgumentException is thrown by RialConverter::to_rial() and ZibalClient::request_transaction(), never literally here, so the sniff counts one thrown class against two tags. The tag stays because it is part of this method's contract to its caller.
	 */
	public function start_payment( int $order_id, string $callback_url ): string {
		$order = $this->orders->get_order_summary( $order_id );

		if ( $order['paid'] ) {
			$this->audit->log(
				'warning',
				'Refused to start a payment for an order that is already paid',
				array( 'order_id' => $order_id )
			);

			throw new \RuntimeException( sprintf( 'Order #%d is already paid', $order_id ) );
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

		$this->orders->save_track_id( $order_id, $track_id );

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
	 * Amount reconciliation: a successful verify marks the order paid ONLY
	 * when the amount Zibal settled equals the order total converted to Rial
	 * exactly as start_payment() converted it. This mirrors Zibal's official
	 * WooCommerce plugin, which completes a payment only on
	 * `result === 100 && amounts_equal( amount, Amount )`
	 * (docs/ZIBAL-RESEARCH.md):
	 *
	 * - settled amount present and equal  -> mark_paid().
	 * - settled amount present and differs -> mark_failed() + "error" audit.
	 * - settled amount absent (a `201 already verified` answer may carry
	 *   none) -> fall back to `/v1/inquiry`, decided ONLY by `status` per
	 *   AGENTS.md §4, and reconcile its `amount` the same way. When that
	 *   cannot prove the amount either, the order is left untouched for
	 *   manual reconciliation: a concurrent callback that already marked it
	 *   paid must never be overwritten with "failed".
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

		if ( null === $order['track_id'] || $order['track_id'] !== $track_id ) {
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

		if ( ZibalClient::verify_succeeded( $response ) ) {
			return $this->settle_verified_payment( $order_id, $track_id, $order, $response );
		}

		$result = ZibalClient::response_int( $response, 'result' );
		$this->orders->mark_failed(
			$order_id,
			sprintf( 'Zibal verify failed (result: %s)', null === $result ? 'unknown' : (string) $result )
		);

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
			$this->orders->mark_failed(
				$order_id,
				sprintf( 'Zibal amount mismatch (expected %d Rial, settled %d Rial)', $expected_rial, $settled_rial )
			);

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
		}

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
