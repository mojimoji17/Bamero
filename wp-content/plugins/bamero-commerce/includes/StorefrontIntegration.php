<?php
/**
 * WooCommerce storefront and admin integration for unit price and coverage calculator.
 *
 * @package Bamero\Commerce
 */

declare(strict_types=1);

namespace Bamero\Commerce;

/**
 * Connects UnitPriceCalculator and CoverageCalculator to WooCommerce hooks.
 */
final class StorefrontIntegration {

	public const META_PACKAGE_QUANTITY = '_bamero_package_quantity';
	public const META_PACKAGE_UNIT     = '_bamero_package_unit';
	public const META_COVERAGE_M2      = '_bamero_coverage_m2_per_unit';

	/**
	 * Format unit price HTML from raw product data (pure, testable helper).
	 *
	 * @param float  $price    Effective product or variation price.
	 * @param float  $quantity Package quantity.
	 * @param string $unit     Package unit ('ml', 'l', 'g', 'kg').
	 * @return string
	 */
	public static function format_unit_price_html( float $price, float $quantity, string $unit ): string {
		$calc = UnitPriceCalculator::calculate( $price, $quantity, $unit );
		if ( null === $calc ) {
			return '';
		}

		$unit_label = 'L' === $calc['base_unit'] ? 'لیتر' : 'کیلوگرم';
		$formatted  = number_format( $calc['unit_price'], 0, '.', ',' );

		return sprintf(
			' <span class="bamero-unit-price" dir="rtl">(%s به ازای هر %s)</span>',
			self::escape_html( $formatted ),
			self::escape_html( $unit_label )
		);
	}

	/**
	 * Append unit price to WooCommerce price HTML when valid package meta exists.
	 *
	 * @param string $price_html Existing price HTML.
	 * @param mixed  $product    WC_Product instance.
	 * @return string
	 */
	public static function append_unit_price_html( string $price_html, mixed $product ): string {
		if ( '' === $price_html || ! is_object( $product ) || ! method_exists( $product, 'get_id' ) || ! method_exists( $product, 'get_price' ) ) {
			return $price_html;
		}

		$product_id = (int) $product->get_id();
		$raw_price  = (float) $product->get_price();
		$quantity   = (float) self::get_meta( $product_id, self::META_PACKAGE_QUANTITY );
		$unit       = (string) self::get_meta( $product_id, self::META_PACKAGE_UNIT );

		$unit_html = self::format_unit_price_html( $raw_price, $quantity, $unit );
		if ( '' === $unit_html ) {
			return $price_html;
		}

		return $price_html . $unit_html;
	}

	/**
	 * Build coverage calculator markup for a product (pure, testable helper).
	 *
	 * @param float  $coverage_m2_per_unit Valid coverage (> 0).
	 * @param float  $package_size         Package size in base unit (> 0).
	 * @param string $base_unit            Base unit ('L' or 'kg').
	 * @return string
	 */
	public static function build_coverage_calculator_html( float $coverage_m2_per_unit, float $package_size, string $base_unit ): string {
		if ( $coverage_m2_per_unit <= 0 || $package_size <= 0 || ! in_array( $base_unit, array( 'L', 'kg' ), true ) ) {
			return '';
		}

		$unit_label = 'L' === $base_unit ? 'لیتر' : 'کیلوگرم';
		$cov_str    = self::escape_attr( (string) $coverage_m2_per_unit );
		$pkg_str    = self::escape_attr( (string) $package_size );
		$unit_attr  = self::escape_attr( $unit_label );

		return '<div class="bamero-coverage-estimator" dir="rtl" data-coverage="' . $cov_str . '" data-package="' . $pkg_str . '" data-unit="' . $unit_attr . '">'
			. '<h3 class="bamero-coverage-title">محاسبه‌گر پوشش‌دهی</h3>'
			. '<label class="bamero-coverage-label" for="bamero-surface-area">متراژ سطح (متر مربع):</label>'
			. '<input id="bamero-surface-area" class="bamero-coverage-input" type="number" min="1" step="0.5" placeholder="مثلاً 25" />'
			. '<p class="bamero-coverage-result" aria-live="polite"></p>'
			. '<p class="bamero-coverage-note">مقدار واقعی مصرف بسته به جنس سطح، تعداد لایه‌ها و شرایط اجرا متفاوت است.</p>'
			. '</div>';
	}

	/**
	 * Read post meta safely when WordPress is loaded.
	 *
	 * @param int    $post_id Product ID.
	 * @param string $key     Meta key.
	 * @return mixed
	 */
	private static function get_meta( int $post_id, string $key ): mixed {
		if ( ! function_exists( 'get_post_meta' ) ) {
			return '';
		}

		return get_post_meta( $post_id, $key, true );
	}

	/**
	 * Escape HTML text safely in both WordPress and unit-test environments.
	 *
	 * @param string $value Raw text.
	 * @return string
	 */
	private static function escape_html( string $value ): string {
		if ( function_exists( 'esc_html' ) ) {
			return esc_html( $value );
		}

		return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Escape HTML attribute safely in both WordPress and unit-test environments.
	 *
	 * @param string $value Raw attribute.
	 * @return string
	 */
	private static function escape_attr( string $value ): string {
		if ( function_exists( 'esc_attr' ) ) {
			return esc_attr( $value );
		}

		return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' );
	}
}
