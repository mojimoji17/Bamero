<?php
/**
 * WooCommerce logger-backed authentication audit sink.
 *
 * @package Bamero\Auth
 */

declare(strict_types=1);

namespace Bamero\Auth;

/**
 * Writes authentication audit events through WooCommerce's logger when present.
 */
final class WcAuthAuditLogger implements AuthAuditLogger {

	/**
	 * Record one authentication audit event.
	 *
	 * @param string              $level   Log level: info, warning or error.
	 * @param string              $event   Stable event name.
	 * @param array<string,mixed> $context Masked context (never OTP/full phone/secret).
	 *
	 * @return void
	 */
	public function log( string $level, string $event, array $context = array() ): void {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}

		$allowed = array( 'debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency' );
		$level   = in_array( $level, $allowed, true ) ? $level : 'info';

		// Defensive redaction: callers mask phones and never pass OTP/secrets,
		// but a future context key must not be able to leak them into logs.
		foreach ( array_keys( $context ) as $key ) {
			if ( in_array( strtolower( (string) $key ), array( 'otp', 'code', 'password', 'secret', 'username', 'phone', 'number' ), true ) ) {
				unset( $context[ $key ] );
			}
		}

		wc_get_logger()->log(
			$level,
			$event,
			array(
				'source'  => AuthPolicy::TEXT_DOMAIN,
				'context' => $context,
			)
		);
	}
}
