<?php
/**
 * Bamero — fixed-window rate limiter backed by WordPress transients.
 *
 * @package Bamero\Zibal
 */

declare(strict_types=1);

namespace Bamero\Zibal;

// No ABSPATH guard: a class file under includes/, exactly like
// WcAuditLogger.php and WooOrderGatewayAdapter.php. PHPUnit PSR-4 autoloads
// this directory, so an `exit` here would kill the run with code 0 (G-01).
// get_transient()/set_transient() are only touched inside attempt(), i.e. at
// call time, never at load time.

/**
 * Counts attempts per key inside a fixed window and reports whether the
 * caller is still within budget.
 *
 * Storage is a WordPress transient rather than an in-process array because
 * the wc-api callback is a fresh PHP request every time - a process-local
 * counter would reset to zero on each hit and never limit anything.
 *
 * Honest limitations, none of which this class hides:
 *
 * - The window is fixed, not sliding. Budget resets at window_start +
 *   window_seconds, so two requests straddling a boundary can both be
 *   permitted less than a full window apart.
 * - WordPress transients are a read-modify-write with no locking, so
 *   concurrent requests can overshoot the maximum by a small amount. The
 *   bound is approximate under concurrency, not exact.
 * - The window length is fixed at construction; only the maximum is passed
 *   per call, so both budgets in ZibalGateway share one window.
 */
final class TransientRateLimiter implements RateLimiter {

	/**
	 * Transient names are capped at 172 characters by WordPress, so the key
	 * is hashed. md5() here is a name compressor, NOT a security hash - no
	 * secret is involved and no attacker-controlled value is trusted from it.
	 */
	private const TRANSIENT_PREFIX = 'bamero_rl_';

	/**
	 * Validate the window length before any attempt is counted against it.
	 *
	 * @param int           $window_seconds Window length in seconds. Must be >= 1.
	 * @param \Closure|null $clock          Returns the current unix time; injected by
	 *                                      tests so a window reset can be proven
	 *                                      without sleeping. Defaults to time().
	 *
	 * @throws \InvalidArgumentException When the window is shorter than one second.
	 */
	public function __construct(
		private readonly int $window_seconds,
		private readonly ?\Closure $clock = null,
	) {
		if ( $window_seconds < 1 ) {
			throw new \InvalidArgumentException( 'Rate limit window must be at least one second.' );
		}
	}
	/**
	 * Count one attempt against this key and report whether it is allowed.
	 *
	 * The counter is incremented before the answer is computed, so an
	 * over-budget caller still consumes a slot - rejecting the request does
	 * not give it its attempt back.
	 *
	 * @param string $key          Caller-chosen bucket (IP, order id, ...).
	 * @param int    $max_attempts Attempts permitted inside the window.
	 *
	 * @return bool True when this attempt is within budget.
	 *
	 * @throws \InvalidArgumentException When $max_attempts is below 1.
	 */
	public function attempt( string $key, int $max_attempts ): bool {
		if ( $max_attempts < 1 ) {
			// Fail closed and loudly. Clamping to 1 would hide a configuration
			// mistake behind behaviour that looks like it is working.
			throw new \InvalidArgumentException(
				'A rate limit must permit at least one attempt; a maximum below 1 would reject every request, including a customer completing a legitimate payment.'
			);
		}

		$transient_key = self::TRANSIENT_PREFIX . md5( $key );
		$now           = $this->now();

		$state          = $this->current_window( $transient_key, $now );
		$state['count'] = $state['count'] + 1;

		set_transient( $transient_key, $state, $this->window_seconds );

		return $state['count'] <= $max_attempts;
	}

	/**
	 * Read the counter for this key, starting a fresh window when there is no
	 * stored state or when the stored window has already elapsed.
	 *
	 * @param string $transient_key The hashed storage key.
	 * @param int    $now           Current unix time.
	 *
	 * @return array{count: int, window_start: int}
	 */
	private function current_window( string $transient_key, int $now ): array {
		$stored = get_transient( $transient_key );

		if (
			is_array( $stored )
			&& isset( $stored['count'], $stored['window_start'] )
			&& is_int( $stored['count'] )
			&& is_int( $stored['window_start'] )
			&& ( $now - $stored['window_start'] ) < $this->window_seconds
		) {
			return array(
				'count'        => $stored['count'],
				'window_start' => $stored['window_start'],
			);
		}

		return array(
			'count'        => 0,
			'window_start' => $now,
		);
	}

	/**
	 * Current unix time, from the injected clock or from the system.
	 *
	 * @return int Unix timestamp in seconds.
	 */
	private function now(): int {
		return null !== $this->clock ? (int) ( $this->clock )() : time();
	}
}
