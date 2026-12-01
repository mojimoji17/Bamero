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

final class WooOrderGatewayAdapter implements OrderGatewayPort {

	public const META_TRACK_ID = '_bamero_zibal_track_id';

	/**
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

	public function save_track_id( int $order_id, int $track_id ): void {
		$order = $this->require_order( $order_id );
		$order->update_meta_data( self::META_TRACK_ID, (string) $track_id );
		$order->save();
	}

	public function mark_paid( int $order_id, string $transaction_id ): void {
		$order = $this->require_order( $order_id );
		$order->payment_complete( $transaction_id );
	}

	public function mark_failed( int $order_id, string $reason ): void {
		$order = $this->require_order( $order_id );
		$order->update_status( 'failed', $reason );
	}

	private function require_order( int $order_id ): \WC_Order {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			throw new \RuntimeException( sprintf( 'WooCommerce order %d not found', $order_id ) );
		}

		return $order;
	}
}
