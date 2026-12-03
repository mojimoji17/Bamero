<?php
/**
 * Bamero — HPOS-compatible WooCommerce CRUD adapter for OrderGatewayPort.
 *
 * Uses WooCommerce native CRUD APIs exclusively (no direct SQL against order
 * or posts tables, per AGENTS.md §1 and §4).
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
 * authority for order storage (AGENTS.md section 1 and section 4).
 */
final class WooOrderGatewayAdapter implements OrderGatewayPort {

	/** Order meta key holding the Zibal trackId for a pending payment. */
	public const META_TRACK_ID = '_bamero_zibal_track_id';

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

		$raw_track_id = $order->get_meta( self::META_TRACK_ID, true );
		$track_id     = is_numeric( $raw_track_id ) ? (int) $raw_track_id : null;
		if ( null !== $track_id && $track_id <= 0 ) {
			$track_id = null;
		}

		return array(
			'amount'          => $order->get_total(),
			'currency'        => $order->get_currency(),
			'paid'            => $order->is_paid(),
			'track_id'        => $track_id,
			'customer_mobile' => $order->get_billing_phone(),
		);
	}

	/**
	 * Store the Zibal trackId on the order so the callback can be matched.
	 *
	 * @param int $order_id WooCommerce order ID.
	 * @param int $track_id Zibal trackId from the start response.
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When the order does not exist.
	 */
	public function save_track_id( int $order_id, int $track_id ): void {
		$order = $this->require_order( $order_id );
		$order->update_meta_data( self::META_TRACK_ID, (string) $track_id );
		$order->save();
	}

	/**
	 * Transition the order to completed and record the gateway transaction.
	 *
	 * @param int    $order_id      WooCommerce order ID.
	 * @param string $transaction_id Zibal refNumber (or trackId as fallback).
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When the order does not exist.
	 */
	public function mark_paid( int $order_id, string $transaction_id ): void {
		$order = $this->require_order( $order_id );
		$order->payment_complete( $transaction_id );
	}

	/**
	 * Transition the order to failed and store the reason as its note.
	 *
	 * @param int    $order_id WooCommerce order ID.
	 * @param string $reason   Short human-readable failure reason.
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When the order does not exist.
	 */
	public function mark_failed( int $order_id, string $reason ): void {
		$order = $this->require_order( $order_id );
		$order->update_status( 'failed', $reason );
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
