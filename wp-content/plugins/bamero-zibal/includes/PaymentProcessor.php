<?php
/**
 * Bamero — idempotent Zibal payment orchestrator.
 *
 * @package Bamero\Zibal
 */

declare(strict_types=1);

namespace Bamero\Zibal;

use Bamero\Commerce\RialConverter;

final class PaymentProcessor {

	public function __construct(
		private readonly ZibalClient $client,
		private readonly OrderGatewayPort $orders,
	) {
	}

	/**
	 * Initiate a Zibal payment for an order and return the gateway redirect URL.
	 *
	 * @throws \InvalidArgumentException On invalid amount, currency, or callback URL.
	 * @throws \RuntimeException         When Zibal rejects the request.
	 */
	public function start_payment( int $order_id, string $callback_url ): string {
		$order       = $this->orders->get_order_summary( $order_id );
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

		return $this->client->start_url( $track_id );
	}

	/**
	 * Handle a Zibal callback deterministically and idempotently.
	 *
	 * @throws \InvalidArgumentException On trackId mismatch.
	 */
	public function handle_callback( int $order_id, int $track_id ): bool {
		$order = $this->orders->get_order_summary( $order_id );

		if ( $order['paid'] ) {
			return true;
		}

		if ( null === $order['track_id'] || $order['track_id'] !== $track_id ) {
			throw new \InvalidArgumentException( 'trackId does not match order' );
		}

		$response = $this->client->verify( $track_id );

		if ( ZibalClient::verify_succeeded( $response ) ) {
			$ref_number = ZibalClient::response_int( $response, 'refNumber' );
			$this->orders->mark_paid( $order_id, null !== $ref_number ? (string) $ref_number : (string) $track_id );

			return true;
		}

		$result = ZibalClient::response_int( $response, 'result' );
		$this->orders->mark_failed(
			$order_id,
			sprintf( 'Zibal verify failed (result: %s)', null === $result ? 'unknown' : (string) $result )
		);

		return false;
	}
}
