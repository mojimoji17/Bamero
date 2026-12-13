<?php
/**
 * Bamero parent block theme bootstrap.
 *
 * @package Bamero\Theme
 */

declare(strict_types=1);

use Bamero\Theme\ThemeMetadata;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( ThemeMetadata::class ) ) {
	require_once __DIR__ . '/inc/ThemeMetadata.php';
}

/**
 * Register core block and WooCommerce theme support declarations.
 */
function bamero_theme_setup(): void {
	load_theme_textdomain( ThemeMetadata::TEXT_DOMAIN, get_template_directory() . '/languages' );

	foreach ( ThemeMetadata::theme_supports() as $feature ) {
		add_theme_support( $feature );
	}
}
add_action( 'after_setup_theme', 'bamero_theme_setup' );

/**
 * Enqueue parent theme stylesheet with deterministic version fallback.
 */
function bamero_enqueue_styles(): void {
	$version = ThemeMetadata::normalize_version( wp_get_theme( get_template() )->get( 'Version' ) );

	wp_enqueue_style(
		'bamero-style',
		get_template_directory_uri() . '/style.css',
		array(),
		$version
	);
}
add_action( 'wp_enqueue_scripts', 'bamero_enqueue_styles' );

/**
 * Currencies whose prices are written amount-first with the unit as a word.
 *
 * Mirrors Bamero\Commerce\RialConverter without coupling the theme to that
 * plugin, which may not be loaded on every request that formats a price.
 *
 * @var list<string>
 */
const BAMERO_WORD_CURRENCIES = array( 'IRR', 'IRT' );

/**
 * Replace the IRR/IRT glyph with the Persian unit word.
 *
 * WooCommerce renders <span class="woocommerce-Price-currencySymbol"> before
 * the amount, so the glyph U+FDFC is what the storefront showed as
 * "﷼150,000". The owner's format is "150,000 ریال"; the order comes from
 * bamero_price_format() below. Both hooks are WooCommerce core filters, so no
 * core file and no database option is touched and the format is reproducible
 * from this repository alone.
 *
 * @param string $currency_symbol Symbol WooCommerce resolved for the store.
 * @param string $currency        ISO currency code, e.g. IRR.
 *
 * @return string Symbol to print.
 */
function bamero_price_currency_symbol( string $currency_symbol, string $currency ): string {
	if ( ! in_array( strtoupper( trim( $currency ) ), BAMERO_WORD_CURRENCIES, true ) ) {
		return $currency_symbol;
	}

	return esc_html__( 'ریال', 'bamero' );
}
add_filter( 'woocommerce_currency_symbol', 'bamero_price_currency_symbol', 10, 2 );

/**
 * Print the amount before the unit, joined by a non-breaking space.
 *
 * WooCommerce's format string uses %1$s for the symbol and %2$s for the
 * amount, and its own "right space" position uses &nbsp; so the unit can
 * never wrap away from its amount. The currency guard keeps every other
 * currency on the core default instead of silently reordering it.
 *
 * @param string $format Core sprintf format, e.g. "%1$s%2$s".
 *
 * @return string Format to print.
 */
function bamero_price_format( string $format ): string {
	$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';

	if ( ! in_array( strtoupper( trim( (string) $currency ) ), BAMERO_WORD_CURRENCIES, true ) ) {
		return $format;
	}

	return '%2$s&nbsp;%1$s';
}
add_filter( 'woocommerce_price_format', 'bamero_price_format' );
