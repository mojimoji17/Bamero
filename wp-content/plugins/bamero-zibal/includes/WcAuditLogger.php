<?php
/**
 * Bamero — WooCommerce-backed payment audit logger.
 *
 * @package Bamero\Zibal
 */

declare(strict_types=1);

namespace Bamero\Zibal;

// No ABSPATH guard: matches WooOrderGatewayAdapter.php, the other
// WordPress-facing class in includes/. The WC dependency is checked at call
// time via function_exists('wc_get_logger'), not at load time.

/**
 * Writes audit records through WooCommerce's logger so they land in
 * WooCommerce > Status > Logs under the source "bamero-zibal".
 *
 * Uses WC_Logger::log() (the level-dispatching method declared by
 * WC_Logger_Interface) rather than calling ->debug()/->error() dynamically:
 * a variable method name is unverifiable by static analysis.
 */
final class WcAuditLogger implements AuditLogger {

	/** Levels WC_Logger::log() accepts. Anything else degrades to "info". */
	private const WC_LEVELS = array( 'debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency' );

	/**
	 * Hand the record to WooCommerce's logger.
	 *
	 * @param string               $level   Severity label; anything outside
	 *                                      WC_LEVELS is degraded to "info".
	 * @param string               $message Human-readable audit line.
	 * @param array<string, mixed> $context Structured fields; merged with the
	 *                                      "bamero-zibal" source key.
	 *
	 * @return void
	 */
	public function log( string $level, string $message, array $context = array() ): void {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}

		$level = in_array( $level, self::WC_LEVELS, true ) ? $level : 'info';

		wc_get_logger()->log( $level, $message, $context + array( 'source' => 'bamero-zibal' ) );
	}
}
