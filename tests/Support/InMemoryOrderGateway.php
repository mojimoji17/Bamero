<?php
/**
 * In-memory OrderGatewayPort double for PaymentProcessor tests.
 *
 * Records every mutation in $events so idempotency assertions can assert the
 * exact sequence of order state transitions.
 *
 * @package Bamero\Tests\Support
 */

declare(strict_types=1);

namespace Bamero\Tests\Support;

use Bamero\Zibal\OrderGatewayPort;

final class InMemoryOrderGateway implements OrderGatewayPort {

	/** @var array<int, array{amount: int|float|string, currency: string, paid: bool, track_id: int|null, customer_mobile: string}> */
	public array $orders = array();

	/** @var list<string> */
	public array $events = array();

	public function get_order_summary( int $order_id ): array {
		if ( ! isset( $this->orders[ $order_id ] ) ) {
			throw new \RuntimeException( 'Order not found: ' . $order_id );
		}

		return $this->orders[ $order_id ];
	}

	public function save_track_id( int $order_id, int $track_id ): void {
		$this->orders[ $order_id ]['track_id'] = $track_id;
		$this->events[]                        = 'save_track_id:' . $track_id;
	}

	public function mark_paid( int $order_id, string $transaction_id ): void {
		$this->orders[ $order_id ]['paid'] = true;
		$this->events[]                    = 'mark_paid:' . $transaction_id;
	}

	public function mark_failed( int $order_id, string $reason ): void {
		$this->events[] = 'mark_failed:' . $reason;
	}
}
