<?php
/**
 * WooCommerce storefront and admin integration for unit price and coverage calculator.
 *
 * @package Bamero\Commerce
 */

declare(strict_types=1);

namespace Bamero\Commerce;

/**
 * Connects UnitPriceCalculator to WooCommerce hooks and renders the coverage calculator.
 */
final class StorefrontIntegration {

	public const META_PACKAGE_QUANTITY = '_bamero_package_quantity';
	public const META_PACKAGE_UNIT     = '_bamero_package_unit';
	public const META_COVERAGE_M2      = '_bamero_coverage_m2_per_unit';
	public const META_COVERAGE_SOURCE  = '_bamero_coverage_source';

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
		$formatted  = self::format_unit_price_number( $calc['unit_price'] );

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

		if ( method_exists( $product, 'is_type' ) && $product->is_type( 'variable' ) ) {
			return self::append_variable_unit_price_html( $price_html, $product );
		}

		$stored_price = $product->get_price();
		if ( ! is_numeric( $stored_price ) || ! is_finite( (float) $stored_price ) ) {
			return $price_html;
		}

		$raw_price = function_exists( 'wc_get_price_to_display' ) ? (float) wc_get_price_to_display( $product ) : (float) $stored_price;
		if ( ! is_finite( $raw_price ) || $raw_price < 0 ) {
			return $price_html;
		}

		$quantity = (float) self::get_product_meta( $product, self::META_PACKAGE_QUANTITY );
		$unit     = (string) self::get_product_meta( $product, self::META_PACKAGE_UNIT );

		$unit_html = self::format_unit_price_html( $raw_price, $quantity, $unit );
		if ( '' === $unit_html ) {
			return $price_html;
		}

		return $price_html . $unit_html;
	}

	/**
	 * Append a sale-aware unit-price range for variable products with one shared pack definition.
	 * WooCommerce regenerates each selected variation's price HTML through the same filter.
	 *
	 * @param string $price_html Existing WooCommerce price range.
	 * @param object $product    Variable product.
	 * @return string
	 */
	private static function append_variable_unit_price_html( string $price_html, object $product ): string {
		if ( ! method_exists( $product, 'get_variation_prices' ) ) {
			return $price_html;
		}

		$quantity = (float) self::get_product_meta( $product, self::META_PACKAGE_QUANTITY );
		$unit     = (string) self::get_product_meta( $product, self::META_PACKAGE_UNIT );
		$prices   = $product->get_variation_prices( true );
		$values   = is_array( $prices ) && isset( $prices['price'] ) && is_array( $prices['price'] ) ? array_values( $prices['price'] ) : array();
		if ( empty( $values ) ) {
			return $price_html;
		}

		$unit_prices    = array();
		$base_unit_code = 'L';
		foreach ( $values as $price ) {
			if ( ! is_numeric( $price ) ) {
				return $price_html;
			}
			$calc = UnitPriceCalculator::calculate( (float) $price, $quantity, $unit );
			if ( null === $calc ) {
				return $price_html;
			}
			$base_unit_code = $calc['base_unit'];
			$unit_prices[]  = $calc['unit_price'];
		}

		$min       = min( $unit_prices );
		$max       = max( $unit_prices );
		$base_unit = 'kg' === $base_unit_code ? 'کیلوگرم' : 'لیتر';
		$range     = self::format_unit_price_number( $min );
		if ( $min !== $max ) {
			$range .= ' تا ' . self::format_unit_price_number( $max );
		}
		return $price_html . ' <span class="bamero-unit-price" dir="rtl">(' . self::escape_html( $range ) . ' به ازای هر ' . self::escape_html( $base_unit ) . ')</span>';
	}

	/**
	 * Format unit-price values with Persian digits and separators.
	 *
	 * @param float $value Numeric unit price.
	 * @return string
	 */
	private static function format_unit_price_number( float $value ): string {
		return strtr(
			number_format( $value, 0, '.', ',' ),
			array(
				'0' => '۰',
				'1' => '۱',
				'2' => '۲',
				'3' => '۳',
				'4' => '۴',
				'5' => '۵',
				'6' => '۶',
				'7' => '۷',
				'8' => '۸',
				'9' => '۹',
				',' => '٬',
			)
		);
	}

	/**
	 * Build coverage calculator markup for a product (pure, testable helper).
	 *
	 * @param float  $coverage_m2_per_unit Valid coverage (> 0).
	 * @param float  $package_size         Package size in base unit (> 0).
	 * @param string $base_unit            Base unit ('L' or 'kg').
	 * @param string $source               Verified source text entered by the catalog manager.
	 * @return string
	 */
	public static function build_coverage_calculator_html( float $coverage_m2_per_unit, float $package_size, string $base_unit, string $source = '' ): string {
		if ( $coverage_m2_per_unit <= 0 || $package_size <= 0 || ! is_finite( $coverage_m2_per_unit ) || ! is_finite( $package_size ) || '' === trim( $source ) || ! in_array( $base_unit, array( 'L', 'kg' ), true ) ) {
			return '';
		}

		$unit_label    = 'L' === $base_unit ? 'لیتر' : 'کیلوگرم';
		$cov_str       = self::escape_attr( (string) $coverage_m2_per_unit );
		$pkg_str       = self::escape_attr( (string) $package_size );
		$unit_attr     = self::escape_attr( $unit_label );
		$source        = trim( $source );
		$source_str    = self::escape_html( $source );
		$source_suffix = preg_match( '/[.!?؟…]$/u', $source ) ? '' : '.';

		$id       = wp_unique_id( 'bamero-coverage-' );
		$input_id = esc_attr( $id . '-surface-area' );
		$note_id  = esc_attr( $id . '-coverage-note' );

		return '<div class="bamero-coverage-estimator" dir="rtl" data-coverage="' . $cov_str . '" data-package="' . $pkg_str . '" data-unit="' . $unit_attr . '">'
			. '<h3 class="bamero-coverage-title">محاسبه‌گر پوشش‌دهی</h3>'
			. '<label class="bamero-coverage-label" for="' . $input_id . '">متراژ سطح (متر مربع):</label>'
			. '<input id="' . $input_id . '" class="bamero-coverage-input" type="number" min="0.1" step="0.1" inputmode="decimal" aria-describedby="' . $note_id . '" />'
			. '<p class="bamero-coverage-result" aria-live="polite" aria-atomic="true"></p>'
			. '<p id="' . $note_id . '" class="bamero-coverage-note">مقدار پوشش بر اساس منبع ثبت‌شده: ' . $source_str . $source_suffix . '</p>'
			. '<p class="bamero-coverage-note">مقدار واقعی مصرف بسته به جنس سطح، تعداد لایه‌ها و شرایط اجرا متفاوت است.</p>'
			. '</div>';
	}

	/**
	 * Read a product's own metadata first, then inherit package metadata from its parent.
	 *
	 * @param object $product Product or product variation.
	 * @param string $key     Bamero product metadata key.
	 * @return mixed
	 */
	public static function get_product_meta( object $product, string $key ): mixed {
		if ( method_exists( $product, 'get_meta' ) ) {
			$value = $product->get_meta( $key, true );
			if ( '' !== $value && null !== $value ) {
				return is_scalar( $value ) ? $value : '';
			}
		}

		if ( method_exists( $product, 'get_parent_id' ) ) {
			$parent_id = (int) $product->get_parent_id();
			if ( $parent_id > 0 ) {
				return self::get_meta( $parent_id, $key );
			}
		}

		return method_exists( $product, 'get_id' ) ? self::get_meta( (int) $product->get_id(), $key ) : '';
	}

	/**
	 * Render WooCommerce product-level package and coverage data fields.
	 */
	public static function render_product_fields(): void {
		if ( ! function_exists( 'woocommerce_wp_text_input' ) || ! function_exists( 'woocommerce_wp_select' ) ) {
			return;
		}

		self::render_fields();
	}

	/**
	 * Persist validated product-level package and coverage data.
	 *
	 * @param int $post_id Product post ID.
	 */
	public static function save_product_fields( int $post_id ): void {
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		self::save_fields( $post_id );
	}

	/**
	 * Render the product-level package and coverage fields.
	 */
	private static function render_fields(): void {
		$keys = array(
			'quantity' => self::META_PACKAGE_QUANTITY,
			'unit'     => self::META_PACKAGE_UNIT,
			'coverage' => self::META_COVERAGE_M2,
			'source'   => self::META_COVERAGE_SOURCE,
		);

		woocommerce_wp_text_input(
			array(
				'id'                => $keys['quantity'],
				'label'             => 'مقدار بسته‌بندی',
				'desc_tip'          => true,
				'description'       => 'مقدار واقعی درج‌شده روی بسته؛ Variationها از این مقدار مشترک استفاده می‌کنند.',
				'type'              => 'number',
				'custom_attributes' => array(
					'step' => 'any',
					'min'  => '0',
				),
			)
		);
		woocommerce_wp_select(
			array(
				'id'          => $keys['unit'],
				'label'       => 'واحد بسته‌بندی',
				'options'     => array(
					''   => '— انتخاب نشده —',
					'ml' => 'میلی‌لیتر (ml)',
					'l'  => 'لیتر (L)',
					'g'  => 'گرم (g)',
					'kg' => 'کیلوگرم (kg)',
				),
				'desc_tip'    => true,
				'description' => 'واحد باید با مقدار درج‌شده روی بسته سازگار باشد.',
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'                => $keys['coverage'],
				'label'             => 'پوشش‌دهی (متر مربع به ازای هر لیتر یا کیلوگرم)',
				'desc_tip'          => true,
				'description'       => 'فقط مقدار تأییدشده از برچسب یا مستندات سازنده را وارد کنید؛ این مقدار باید بر مبنای هر لیتر یا هر کیلوگرم و هم‌واحد با واحد بسته‌بندی باشد.',
				'type'              => 'number',
				'custom_attributes' => array(
					'step' => 'any',
					'min'  => '0',
				),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'          => $keys['source'],
				'label'       => 'منبع پوشش‌دهی',
				'desc_tip'    => true,
				'description' => 'نام سند/برچسب یا نشانی منبع رسمی سازنده.',
			)
		);
	}

	/**
	 * Save numeric and enumerated metadata after WooCommerce's product save checks.
	 *
	 * @param int $post_id Post ID.
	 */
	private static function save_fields( int $post_id ): void {
		$quantity = self::positive_decimal_post_value( self::META_PACKAGE_QUANTITY );
		$coverage = self::positive_decimal_post_value( self::META_COVERAGE_M2 );
		$unit     = self::post_value( self::META_PACKAGE_UNIT );
		$source   = self::post_value( self::META_COVERAGE_SOURCE );

		if ( self::has_posted_field( self::META_PACKAGE_QUANTITY ) ) {
			update_post_meta( $post_id, self::META_PACKAGE_QUANTITY, $quantity ?? '' );
		}
		if ( self::has_posted_field( self::META_PACKAGE_UNIT ) ) {
			update_post_meta( $post_id, self::META_PACKAGE_UNIT, in_array( $unit, array( 'ml', 'l', 'g', 'kg' ), true ) ? $unit : '' );
		}
		if ( self::has_posted_field( self::META_COVERAGE_M2 ) ) {
			update_post_meta( $post_id, self::META_COVERAGE_M2, $coverage ?? '' );
		}
		if ( self::has_posted_field( self::META_COVERAGE_SOURCE ) ) {
			update_post_meta( $post_id, self::META_COVERAGE_SOURCE, sanitize_text_field( $source ) );
		}
	}

	/**
	 * Whether a product editor field was present in the save request.
	 *
	 * @param string $key Posted field name.
	 * @return bool
	 */
	private static function has_posted_field( string $key ): bool {
		return array_key_exists( $key, $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WC_Admin_Meta_Boxes::save_meta_boxes verifies woocommerce_meta_nonce before woocommerce_process_product_meta.
	}

	/**
	 * Read and validate a positive finite decimal from the product editor request.
	 *
	 * @param string $key Posted field name.
	 * @return float|null
	 */
	private static function positive_decimal_post_value( string $key ): ?float {
		$value = self::post_value( $key );
		if ( 1 !== preg_match( '/^(?:\d+(?:\.\d+)?|\.\d+)$/', $value ) ) {
			return null;
		}
		$value = function_exists( 'wc_format_decimal' ) ? wc_format_decimal( $value ) : $value;
		if ( '' === $value || ! is_numeric( $value ) ) {
			return null;
		}

		$number = (float) $value;
		return $number > 0 && is_finite( $number ) ? $number : null;
	}

	/**
	 * Read a scalar product editor field, unslash it, and sanitize it as text.
	 * WooCommerce verifies its product editor nonce before firing the save hook.
	 *
	 * @param string $key Posted field name.
	 * @return string
	 */
	private static function post_value( string $key ): string {
		if ( ! isset( $_POST[ $key ] ) || ! is_scalar( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WC_Admin_Meta_Boxes::save_meta_boxes verifies woocommerce_meta_nonce before woocommerce_process_product_meta.
			return '';
		}

		$value = (string) wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- WooCommerce verified the save nonce; scalar input is sanitized immediately below.
		return sanitize_text_field( $value );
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

		$value = get_post_meta( $post_id, $key, true );
		return is_scalar( $value ) ? $value : '';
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
