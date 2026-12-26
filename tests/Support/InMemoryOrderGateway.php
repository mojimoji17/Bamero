<?php
/**
 * In-memory OrderGatewayPort double for PaymentProcessor tests.
 *
 * Records every mutation in $events so idempotency assertions can assert the
 * exact sequence of order state transitions. Models the same lock and guarded
 * transition contract as WooOrderGatewayAdapter: locks are exclusive per
 * order/scope until released or expired, save_track_id() is write-once, and a
 * paid order never regresses to failed.
 *
 * @package Bamero\Tests\Support
 */

declare(strict_types=1);

namespace Bamero\Tests\Support;

use Bamero\Zibal\OrderGatewayPort;

class InMemoryOrderGateway implements OrderGatewayPort {

	/** @var array<int, array{amount: int|float|string, currency: string, paid: bool, track_id: int|null, customer_mobile: string, track_id_history?: list<int>}> */
	public array $orders = array();

	/** @var list<string> */
	public array $events = array();

	/**
	 * Active locks keyed by "order_id|scope".
	 *
	 * @var array<string, array{token: string, expires: int}>
	 */
	private array $locks = array();

	public function get_order_summary( int $order_id ): array {
		if ( ! isset( $this->orders[ $order_id ] ) ) {
			throw new \RuntimeException( 'Order not found: ' . $order_id );
		}

		return $this->orders[ $order_id ];
	}

	public function acquire_lock( int $order_id, string $scope, int $ttl_seconds ): ?string {
		if ( $order_id <= 0 || $ttl_seconds <= 0 || 1 !== preg_match( '/^[a-z][a-z0-9_]{0,31}$/', $scope ) ) {
			throw new \InvalidArgumentException( 'Invalid lock arguments' );
		}

		$key = $order_id . '|' . $scope;
		if ( isset( $this->locks[ $key ] ) && $this->locks[ $key ]['expires'] > time() ) {
			return null;
		}

		$token               = bin2hex( random_bytes( 16 ) );
		$this->locks[ $key ] = array(
			'token'   => $token,
			'expires' => time() + $ttl_seconds,
		);

		return $token;
	}

	public function release_lock( int $order_id, string $scope, string $token ): void {
		$key = $order_id . '|' . $scope;
		if ( isset( $this->locks[ $key ] ) && hash_equals( $this->locks[ $key ]['token'], $token ) ) {
			unset( $this->locks[ $key ] );
		}
	}

	public function save_track_id( int $order_id, int $track_id ): bool {
		if ( $track_id <= 0 ) {
			throw new \InvalidArgumentException( 'trackId must be positive' );
		}

		if ( ! isset( $this->orders[ $order_id ] ) ) {
			throw new \RuntimeException( 'Order not found: ' . $order_id );
		}

		if ( null !== $this->orders[ $order_id ]['track_id'] ) {
			return $this->orders[ $order_id ]['track_id'] === $track_id;
		}

		$this->orders[ $order_id ]['track_id'] = $track_id;
		$this->events[]                        = 'save_track_id:' . $track_id;

		return true;
	}

	public function mark_paid( int $order_id, string $transaction_id ): bool {
		if ( ! isset( $this->orders[ $order_id ] ) ) {
			throw new \RuntimeException( 'Order not found: ' . $order_id );
		}

		if ( $this->orders[ $order_id ]['paid'] ) {
			return true;
		}

		$this->orders[ $order_id ]['paid'] = true;
		$this->events[]                    = 'mark_paid:' . $transaction_id;

		return true;
	}

	public function mark_failed( int $order_id, string $reason ): bool {
		if ( ! isset( $this->orders[ $order_id ] ) ) {
			throw new \RuntimeException( 'Order not found: ' . $order_id );
		}

		if ( $this->orders[ $order_id ]['paid'] ) {
			return false;
		}

		$track_id = $this->orders[ $order_id ]['track_id'] ?? null;
		if ( null !== $track_id ) {
			$history                                       = $this->orders[ $order_id ]['track_id_history'] ?? array();
			$history[]                                     = $track_id;
			$this->orders[ $order_id ]['track_id_history'] = $history;
			$this->orders[ $order_id ]['track_id']         = null;
		}

		$this->events[] = 'mark_failed:' . $reason;

		return true;
	}
}
