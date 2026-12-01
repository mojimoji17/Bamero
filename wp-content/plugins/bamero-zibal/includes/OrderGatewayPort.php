<?php
/**
 * Bamero — WooCommerce order persistence port for Zibal payment processing.
 *
 * Isolates WooCommerce CRUD operations behind an interface so payment
 * orchestration, idempotency, and amount/trackId checks are unit-testable
 * without a WordPress/WooCommerce runtime.
 *
 * @package Bamero\Zibal
 */

declare(strict_types=1);

namespace Bamero\Zibal;

interface OrderGatewayPort {

	/**
	 * @return array{amount: int|float|string, currency: string, paid: bool, track_id: int|null, customer_mobile: string}
	 *
	 * @throws \RuntimeException When the order does not exist.
	 */
	public function get_order_summary( int $order_id ): array;

	public function save_track_id( int $order_id, int $track_id ): void;

	public function mark_paid( int $order_id, string $transaction_id ): void;

	public function mark_failed( int $order_id, string $reason ): void;
}
