<?php
/**
 * Unit price calculator for Bamero products (volume: ml/L, weight: g/kg).
 *
 * @package Bamero\Commerce
 */

declare(strict_types=1);

namespace Bamero\Commerce;

/**
 * Pure unit price calculation and unit normalization.
 */
final class UnitPriceCalculator {

	private const VOLUME_UNITS = array(
		'ml' => 0.001,
		'l'  => 1.0,
	);

	private const WEIGHT_UNITS = array(
		'g'  => 0.001,
		'kg' => 1.0,
	);

	/**
	 * Calculate standardized unit price (per L or per kg).
	 *
	 * @param float  $price    Effective product or variation price (>= 0).
	 * @param float  $quantity Package quantity (> 0).
	 * @param string $unit     Unit of measurement ('ml', 'l', 'g', 'kg').
	 * @return array{unit_price: float, base_unit: string, normalized_quantity: float}|null
	 */
	public static function calculate( float $price, float $quantity, string $unit ): ?array {
		if ( $price < 0 || $quantity <= 0 || ! is_finite( $price ) || ! is_finite( $quantity ) ) {
			return null;
		}

		$normalized_unit = strtolower( trim( $unit ) );

		if ( isset( self::VOLUME_UNITS[ $normalized_unit ] ) ) {
			$factor    = self::VOLUME_UNITS[ $normalized_unit ];
			$base_unit = 'L';
		} elseif ( isset( self::WEIGHT_UNITS[ $normalized_unit ] ) ) {
			$factor    = self::WEIGHT_UNITS[ $normalized_unit ];
			$base_unit = 'kg';
		} else {
			return null;
		}

		$normalized_quantity = $quantity * $factor;
		if ( $normalized_quantity <= 0 ) {
			return null;
		}

		$unit_price = $price / $normalized_quantity;
		if ( ! is_finite( $unit_price ) ) {
			return null;
		}

		return array(
			'unit_price'          => round( $unit_price, 2 ),
			'base_unit'           => $base_unit,
			'normalized_quantity' => $normalized_quantity,
		);
	}
}
