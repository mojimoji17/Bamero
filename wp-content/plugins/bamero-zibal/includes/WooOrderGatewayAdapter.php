<?php
/**
 * Bamero — HPOS-compatible WooCommerce CRUD adapter for OrderGatewayPort.
 *
 * Uses WooCommerce native CRUD APIs exclusively (no direct SQL against order
 * or posts tables, per AGENTS.md §2 and §3). Cross-request locks use the
 * WordPress options table's unique option_name index as an atomic
 * add-if-absent primitive; no order data is ever written through SQL.
 *
 * @package Bamero\Zibal
 */

declare(strict_types=1);

namespace Bamero\Zibal;

/**
 * OrderGatewayPort implementation backed by WooCommerce's CRUD API.
 *
 * Every order change here goes through $order->save(), payment_complete()
 * or update_status() - never a query builder - so HPOS stays the single
 * authority for order storage.
 */
final class WooOrderGatewayAdapter implements OrderGatewayPort {

	/** Order meta key holding the Zibal trackId for a pending payment. */
	public const META_TRACK_ID = '_bamero_zibal_track_id';

	/** Order meta key holding the history of superseded Zibal trackIds. */
	public const META_TRACK_ID_HISTORY = '_bamero_zibal_track_id_history';

	/** Prefix for the option-backed cross-request lock. */
	private const LOCK_OPTION_PREFIX = 'bamero_zibal_lock_';

	/**
	 * Read the order fields PaymentProcessor checks against.
	 *
	 * @param int $order_id WooCommerce order ID.
	 *
	 * @return array{amount: int|float|string, currency: string, paid: bool, track_id: int|null, customer_mobile: string}
	 *
	 * @throws \RuntimeException When the order does not exist.
	 */
	public function get_order_summary( int $order_id ): array {
		$order = $this->require_order( $order_id );

		return array(
			'amount'          => $order->get_total(),
			'currency'        => $order->get_currency(),
			'paid'            => $order->is_paid(),
			'track_id'        => $this->read_track_id( $order ),
			'customer_mobile' => $order->get_billing_phone(),
		);
	}

	/**
	 * Acquire an order/scope lock through WordPress' atomic add_option().
	 *
	 * WordPress stores option_name under a UNIQUE index, so inserting a new
	 * row with add_option() succeeds for exactly one concurrent request.
	 * The stored token makes release ownership-checked; an expired lock may
	 * be reclaimed by a later request.
	 *
	 * @param int    $order_id    WooCommerce order ID.
	 * @param string $scope       Lock scope.
	 * @param int    $ttl_seconds Positive lifetime in seconds.
	 *
	 * @return string|null Opaque token when acquired, null otherwise.
	 *
	 * @throws \InvalidArgumentException On invalid scope or non-positive TTL.
	 */
	public function acquire_lock( int $order_id, string $scope, int $ttl_seconds ): ?string {
		if ( $order_id <= 0 || $ttl_seconds <= 0 || 1 !== preg_match( '/^[a-z][a-z0-9_]{0,31}$/', $scope ) ) {
			throw new \InvalidArgumentException( 'Invalid lock arguments' );
		}

		$token  = bin2hex( random_bytes( 16 ) );
		$option = self::LOCK_OPTION_PREFIX . $order_id . '_' . $scope;
		$value  = array(
			'token'   => $token,
			'expires' => time() + $ttl_seconds,
		);

		add_option( $option, $value, '', false );
		$existing = get_option( $option, null );

		if ( is_array( $existing ) && hash_equals( (string) ( $existing['token'] ?? '' ), $token ) ) {
			return $token;
		}

		if ( is_array( $existing ) && (int) ( $existing['expires'] ?? 0 ) > time() ) {
			return null;
		}

		// Missing or expired: remove only the exact stale value we observed
		// with one conditional SQL delete, then race on add_option(). A plain
		// delete_option() would let a slow reclaimer delete the lock a faster
		// reclaimer had already installed, giving both callers ownership.
		if ( null !== $existing && ! $this->delete_option_if_unchanged( $option, $existing ) ) {
			return null;
		}

		// Retry add_option() and verify possession by reading the token back.
		add_option( $option, $value, '', false );
		$current = get_option( $option, null );

		if ( is_array( $current ) && hash_equals( (string) ( $current['token'] ?? '' ), $token ) ) {
			return $token;
		}

		return null;
	}

	/**
	 * Release a lock if this caller still owns the token.
	 *
	 * @param int    $order_id WooCommerce order ID.
	 * @param string $scope    Lock scope.
	 * @param string $token    Token returned by acquire_lock().
	 *
	 * @return void
	 */
	public function release_lock( int $order_id, string $scope, string $token ): void {
		if ( '' === $token || 1 !== preg_match( '/^[a-z][a-z0-9_]{0,31}$/', $scope ) ) {
			return;
		}

		$option   = self::LOCK_OPTION_PREFIX . $order_id . '_' . $scope;
		$existing = get_option( $option, null );

		if ( is_array( $existing ) && hash_equals( (string) ( $existing['token'] ?? '' ), $token ) ) {
			// Conditional delete: an expired lock may already have been
			// reclaimed by a new owner between the read and this release.
			$this->delete_option_if_unchanged( $option, $existing );
		}
	}

	/**
	 * Delete an option only while its stored value still equals the observed
	 * one, using a single parameterized SQL statement against WordPress' own
	 * options table (never order storage).
	 *
	 * WordPress' options API has no conditional delete and update_option() is
	 * read-then-write, so without this compare-and-delete two concurrent
	 * reclaimers of an expired lock could each delete the other's new lock.
	 * MySQL evaluates the DELETE predicate and modifies the single row
	 * atomically; exactly one reclaimer can succeed.
	 *
	 * @param string $option       Full option name (already generated here).
	 * @param mixed  $observed_value Value returned by get_option() for the option.
	 *
	 * @return bool True when this call removed the row.
	 */
	private function delete_option_if_unchanged( string $option, mixed $observed_value ): bool {
		global $wpdb;

		if ( ! is_object( $wpdb ) || ! isset( $wpdb->options ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Conditional DELETE on WordPress' own options table is the compare-and-delete primitive WordPress' options API lacks; order storage is untouched.
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
				$option,
				maybe_serialize( $observed_value )
			)
		);

		return is_int( $deleted ) && $deleted > 0;
	}

	/**
	 * Store the Zibal trackId once on the order so the callback can be matched.
	 *
	 * @param int $order_id WooCommerce order ID.
	 * @param int $track_id Zibal trackId from the request response.
	 *
	 * @return bool True when stored or already identical; false on conflict.
	 *
	 * @throws \InvalidArgumentException On non-positive trackId.
	 * @throws \RuntimeException         When the order does not exist.
	 *
	 * @phpcs:ignore Squiz.Commenting.FunctionCommentThrowTag.WrongNumber -- RuntimeException propagates from require_order(); the sniff counts only literal throws in this method, not transitive ones.
	 */
	public function save_track_id( int $order_id, int $track_id ): bool {
		if ( $track_id <= 0 ) {
			throw new \InvalidArgumentException( 'trackId must be positive' );
		}

		$order    = $this->require_order( $order_id );
		$existing = $this->read_track_id( $order );

		if ( null !== $existing ) {
			return $existing === $track_id;
		}

		$order->update_meta_data( self::META_TRACK_ID, (string) $track_id );
		$order->save();

		return true;
	}

	/**
	 * Transition the order to completed and record the gateway transaction.
	 *
	 * Idempotent: an already-paid order is left untouched, so a duplicate or
	 * concurrent callback cannot run fulfillment twice or replace the
	 * transaction reference.
	 *
	 * @param int    $order_id       WooCommerce order ID.
	 * @param string $transaction_id Zibal refNumber (or trackId fallback).
	 *
	 * @return bool True when the order is paid.
	 *
	 * @throws \RuntimeException When the order does not exist.
	 */
	public function mark_paid( int $order_id, string $transaction_id ): bool {
		$order = $this->require_order( $order_id );

		if ( $order->is_paid() ) {
			return true;
		}

		$order->payment_complete( $transaction_id );

		return true;
	}

	/**
	 * Transition the order to failed and store the reason as its note.
	 *
	 * Refuses to regress an order that is already paid.
	 *
	 * @param int    $order_id WooCommerce order ID.
	 * @param string $reason   Short human-readable failure reason.
	 *
	 * @return bool True when marked failed, false when already paid.
	 *
	 * @throws \RuntimeException When the order does not exist.
	 */
	public function mark_failed( int $order_id, string $reason ): bool {
		$order = $this->require_order( $order_id );

		if ( $order->is_paid() ) {
			return false;
		}

		$track_id = $this->read_track_id( $order );
		if ( null !== $track_id ) {
			$history   = $order->get_meta( self::META_TRACK_ID_HISTORY, true );
			$history   = is_array( $history ) ? $history : array();
			$history[] = $track_id;
			$order->update_meta_data( self::META_TRACK_ID_HISTORY, $history );
			$order->delete_meta_data( self::META_TRACK_ID );
		}

		$order->update_status( 'failed', $reason );
		$order->save();

		return true;
	}

	/**
	 * Read a positive, numeric trackId from order meta; anything else is null.
	 *
	 * @param \WC_Order $order Loaded order.
	 *
	 * @return int|null Positive trackId or null.
	 */
	private function read_track_id( \WC_Order $order ): ?int {
		$raw_track_id = $order->get_meta( self::META_TRACK_ID, true );
		$track_id     = is_numeric( $raw_track_id ) ? (int) $raw_track_id : null;

		return null !== $track_id && $track_id > 0 ? $track_id : null;
	}

	/**
	 * Fetch an order or refuse to touch it, so no method below can act on a
	 * wrong or missing ID by accident.
	 *
	 * @param int $order_id WooCommerce order ID.
	 *
	 * @return \WC_Order The loaded order.
	 *
	 * @throws \RuntimeException When no WooCommerce order exists for the ID.
	 */
	private function require_order( int $order_id ): \WC_Order {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			throw new \RuntimeException( sprintf( 'WooCommerce order %d not found', $order_id ) );
		}

		return $order;
	}
}
