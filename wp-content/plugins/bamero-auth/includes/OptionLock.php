<?php
/**
 * Atomic WordPress-option-backed lock for OTP and rate-limit critical sections.
 *
 * @package Bamero\Auth
 */

declare(strict_types=1);

namespace Bamero\Auth;

/**
 * Excludes concurrent critical sections with WordPress' unique option_name index.
 *
 * The lock option is created with add_option() (atomic add-if-absent) and
 * removed/reclaimed with a parameterized compare-and-delete against the
 * WordPress options table, never WooCommerce order storage.
 */
final class OptionLock {

	private const PREFIX = 'bamero_auth_lock_';

	/**
	 * Acquire a timed lock for a scope.
	 *
	 * @param string $scope       Opaque scope key.
	 * @param int    $ttl_seconds Positive lifetime in seconds.
	 *
	 * @return string|null Ownership token or null when held elsewhere.
	 *
	 * @throws \InvalidArgumentException When TTL is not positive.
	 */
	public function acquire( string $scope, int $ttl_seconds ): ?string {
		if ( '' === $scope || $ttl_seconds <= 0 ) {
			throw new \InvalidArgumentException( 'Invalid lock arguments' );
		}

		$option = self::PREFIX . hash( 'sha256', $scope );
		$token  = bin2hex( random_bytes( 16 ) );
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
	 * Release a lock only while this caller still owns the token.
	 *
	 * @param string $scope Opaque scope key.
	 * @param string $token Token returned by acquire().
	 *
	 * @return void
	 */
	public function release( string $scope, string $token ): void {
		if ( '' === $scope || '' === $token ) {
			return;
		}

		$option   = self::PREFIX . hash( 'sha256', $scope );
		$existing = get_option( $option, null );

		if ( is_array( $existing ) && hash_equals( (string) ( $existing['token'] ?? '' ), $token ) ) {
			$this->delete_option_if_unchanged( $option, $existing );
		}
	}

	/**
	 * Delete an option only when its stored value still equals the observed one.
	 *
	 * @param string $option         Full option name generated above.
	 * @param mixed  $observed_value Value observed through get_option().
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
}
