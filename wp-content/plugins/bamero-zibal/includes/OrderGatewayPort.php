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
	 * Read the order fields the payment check needs.
	 *
	 * @param int $order_id WooCommerce order ID.
	 *
	 * @return array{amount: int|float|string, currency: string, paid: bool, track_id: int|null, customer_mobile: string}
	 *
	 * @throws \RuntimeException When the order does not exist.
	 */
	public function get_order_summary( int $order_id ): array;

	/**
	 * Persist the Zibal trackId against the order for later reconciliation.
	 *
	 * @param int $order_id WooCommerce order ID.
	 * @param int $track_id Zibal trackId returned by /v1/startPurchase.
	 *
	 * @return void
	 */
	public function save_track_id( int $order_id, int $track_id ): void;

	/**
	 * Mark the order paid and record the gateway transaction ID.
	 *
	 * @param int    $order_id      WooCommerce order ID.
	 * @param string $transaction_id Zibal transaction ID from /v1/verify.
	 *
	 * @return void
	 */
	public function mark_paid( int $order_id, string $transaction_id ): void;

	/**
	 * Mark the order failed and record why.
	 *
	 * @param int    $order_id WooCommerce order ID.
	 * @param string $reason   Short human-readable failure reason.
	 *
	 * @return void
	 */
	public function mark_failed( int $order_id, string $reason ): void;
}
