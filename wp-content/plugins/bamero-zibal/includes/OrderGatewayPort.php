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
	 * Acquire an atomic, timed lock for one order and scope.
	 *
	 * The backing store must rely on an atomic add-if-absent primitive
	 * (WordPress options have a unique option_name index) so two concurrent
	 * requests cannot both believe they acquired the same lock. An expired
	 * lock may be reclaimed.
	 *
	 * @param int    $order_id    WooCommerce order ID.
	 * @param string $scope       Lock scope, e.g. payment_initiation or callback.
	 * @param int    $ttl_seconds Positive lock lifetime in seconds.
	 *
	 * @return string|null Opaque ownership token when acquired, null when held elsewhere.
	 */
	public function acquire_lock( int $order_id, string $scope, int $ttl_seconds ): ?string;

	/**
	 * Release a lock only if the caller still owns it.
	 *
	 * @param int    $order_id WooCommerce order ID.
	 * @param string $scope    Lock scope.
	 * @param string $token    Token returned by acquire_lock().
	 *
	 * @return void
	 */
	public function release_lock( int $order_id, string $scope, string $token ): void;

	/**
	 * Persist the Zibal trackId once for later callback matching.
	 *
	 * Write-once: an existing positive trackId is never overwritten. Storing
	 * the same value again is idempotent.
	 *
	 * @param int $order_id WooCommerce order ID.
	 * @param int $track_id Zibal trackId returned by /v1/request.
	 *
	 * @return bool True when saved or already equal; false when a DIFFERENT trackId is already recorded.
	 *
	 * @throws \InvalidArgumentException When track_id is not positive.
	 * @throws \RuntimeException         When the order does not exist.
	 */
	public function save_track_id( int $order_id, int $track_id ): bool;

	/**
	 * Mark the order paid and record the gateway transaction ID.
	 *
	 * Must never re-run the paid transition or overwrite the transaction
	 * reference of an already-paid order.
	 *
	 * @param int    $order_id       WooCommerce order ID.
	 * @param string $transaction_id Zibal reference from /v1/verify.
	 *
	 * @return bool True when the order is now (or already was) paid.
	 *
	 * @throws \RuntimeException When the order does not exist.
	 */
	public function mark_paid( int $order_id, string $transaction_id ): bool;

	/**
	 * Mark the order failed and record why, unless it is already paid.
	 *
	 * A paid order must never regress to failed.
	 *
	 * @param int    $order_id WooCommerce order ID.
	 * @param string $reason   Short human-readable failure reason.
	 *
	 * @return bool True when the order was marked failed, false when refused because it is already paid.
	 *
	 * @throws \RuntimeException When the order does not exist.
	 */
	public function mark_failed( int $order_id, string $reason ): bool;
}
