<?php
/**
 * Coverage calculator for paint and adhesive products.
 *
 * @package Bamero\Commerce
 */

declare(strict_types=1);

namespace Bamero\Commerce;

/**
 * Pure coverage and package count calculator.
 */
final class CoverageCalculator {

	/**
	 * Calculate required units and rounded-up package count.
	 *
	 * @param float $surface_area_m2      Surface area in square meters (> 0).
	 * @param float $coverage_m2_per_unit Coverage per base unit (m2/L or m2/kg, > 0).
	 * @param float $package_size         Package size in the same base unit (> 0).
	 * @return array{required_units: float, packages_needed: int}|null
	 */
	public static function calculate( float $surface_area_m2, float $coverage_m2_per_unit, float $package_size ): ?array {
		if (
			$surface_area_m2 <= 0
			|| $coverage_m2_per_unit <= 0
			|| $package_size <= 0
			|| ! is_finite( $surface_area_m2 )
			|| ! is_finite( $coverage_m2_per_unit )
			|| ! is_finite( $package_size )
		) {
			return null;
		}

		$required_units = $surface_area_m2 / $coverage_m2_per_unit;
		$package_count  = ceil( $required_units / $package_size );
		if ( ! is_finite( $required_units ) || ! is_finite( $package_count ) || $package_count > PHP_INT_MAX ) {
			return null;
		}

		$packages_needed = (int) $package_count;

		return array(
			'required_units'  => round( $required_units, 3 ),
			'packages_needed' => max( 1, $packages_needed ),
		);
	}
}
