<?php
/**
 * Bamero — deterministic currency-to-Rial converter for Gate 2 Core Commerce.
 *
 * Ensures WooCommerce store amounts in IRR (Rial) or IRT (Toman) convert
 * deterministically to integer Rial before reaching payment/order boundaries.
 *
 * @package Bamero\Commerce
 */

declare(strict_types=1);

namespace Bamero\Commerce;

final class RialConverter {

	public const CURRENCY_RIAL  = 'IRR';
	public const CURRENCY_TOMAN = 'IRT';

	/**
	 * Convert a positive store amount in IRR or IRT into integer Rial.
	 *
	 * @throws \InvalidArgumentException When currency is unsupported or amount is invalid/non-positive.
	 */
	public static function to_rial( int|float|string $amount, string $currency ): int {
		$normalized_currency = strtoupper( trim( $currency ) );
		if ( ! self::is_supported_currency( $normalized_currency ) ) {
			throw new \InvalidArgumentException( sprintf( 'Unsupported currency: %s', $currency ) );
		}

		if ( is_string( $amount ) ) {
			$amount = trim( $amount );
		}

		if ( ! is_numeric( $amount ) ) {
			throw new \InvalidArgumentException( 'Amount must be numeric' );
		}

		$numeric = (float) $amount;
		if ( ! is_finite( $numeric ) || $numeric <= 0.0 ) {
			throw new \InvalidArgumentException( 'Amount must be greater than zero' );
		}

		$multiplier = self::CURRENCY_TOMAN === $normalized_currency ? 10.0 : 1.0;
		$rial       = (int) round( $numeric * $multiplier, 0, PHP_ROUND_HALF_UP );

		if ( $rial <= 0 ) {
			throw new \InvalidArgumentException( 'Converted Rial amount must be greater than zero' );
		}

		return $rial;
	}

	public static function is_supported_currency( string $currency ): bool {
		$normalized = strtoupper( trim( $currency ) );

		return self::CURRENCY_RIAL === $normalized || self::CURRENCY_TOMAN === $normalized;
	}
}
