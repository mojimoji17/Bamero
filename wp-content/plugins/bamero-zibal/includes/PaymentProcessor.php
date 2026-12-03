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
	 * @param int $order_id WooCommerce order ID the callback names.
	 * @param int $track_id trackId Zibal echoed back for that order.
	 *
	 * @return bool True when the order is (or already was) paid.
	 *
	 * @throws \InvalidArgumentException On trackId mismatch.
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
}
