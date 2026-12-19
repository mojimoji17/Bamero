<?php
/**
 * Fixed-window rate limiter backed by locked WordPress options.
 *
 * @package Bamero\Auth
 */

declare(strict_types=1);

namespace Bamero\Auth;

/**
 * Enforces layered per-phone, per-IP and global attempt budgets.
 */
final class RateLimiter {

	private const PREFIX = 'bamero_auth_rate_';

	/**
	 * Clock returning Unix time.
	 *
	 * @var \Closure(): int
	 */
	private readonly \Closure $clock;

	/**
	 * Create a rate limiter.
	 *
	 * @param OptionLock    $locks Option lock.
	 * @param callable|null $clock Optional clock returning unix time.
	 */
	public function __construct(
		private readonly OptionLock $locks,
		?callable $clock = null,
	) {
		$this->clock = null === $clock ? static fn (): int => time() : \Closure::fromCallable( $clock );
	}

	/**
	 * Consume one attempt from a bucket when its window budget allows it.
	 *
	 * @param string $bucket Bucket key (already includes scope and hashed identity).
	 * @param int    $limit  Maximum attempts per window.
	 * @param int    $window Window length in seconds.
	 *
	 * @return bool True when the attempt is allowed; false when throttled or busy.
	 *
	 * @throws \InvalidArgumentException On non-positive arguments.
	 */
	public function attempt( string $bucket, int $limit, int $window ): bool {
		if ( '' === $bucket || $limit <= 0 || $window <= 0 ) {
			throw new \InvalidArgumentException( 'Invalid rate-limit arguments' );
		}

		$option = self::PREFIX . hash( 'sha256', $bucket );
		$scope  = 'rate:' . $option;
		$lock   = $this->locks->acquire( $scope, AuthPolicy::LOCK_TTL );
		if ( null === $lock ) {
			return false;
		}

		try {
			$now     = ( $this->clock )();
			$record  = get_option( $option, null );
			$expires = is_array( $record ) ? (int) ( $record['expires'] ?? 0 ) : 0;
			$count   = is_array( $record ) ? (int) ( $record['count'] ?? 0 ) : 0;

			if ( ! is_array( $record ) || $expires <= $now ) {
				$record  = array(
					'count'   => 0,
					'expires' => $now + $window,
				);
				$expires = $now + $window;
				$count   = 0;
			}

			if ( $count >= $limit || $expires <= $now ) {
				return false;
			}

			$record['count'] = ++$count;
			update_option( $option, $record, false );

			return true;
		} finally {
			$this->locks->release( $scope, $lock );
		}//end try
	}
}
