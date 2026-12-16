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

/**
 * Constant store description used for Organization schema.
 *
 * Organization identity must not change per page: on product views the
 * page description is the product text, which previously leaked into the
 * Organization node. Schema identity stays page-invariant here.
 *
 * @return string Store description.
 */
function bamero_store_description(): string {
	return esc_html__( 'بامرو — فروشگاه تخصصی رنگ، چسب، عایق و ملزومات اجرای پروژه‌های ساختمانی و صنعتی با مشخصات فنی واقعی سازنده.', 'bamero' );
}

/**
 * Sitewide default meta description (Persian, factual).
 *
 * Singular views prefer the excerpt / product short description; archives
 * prefer the term description; everything else falls back to the store
 * line. Output is trimmed to a search-snippet length and escaped for an
 * attribute context.
 *
 * @return string Description text, never empty.
 */
function bamero_meta_description(): string {
	$default = bamero_store_description();

	$text = '';
	if ( is_singular() ) {
		if ( function_exists( 'is_product' ) && is_product() ) {
			$product = wc_get_product( get_the_ID() );
			if ( $product ) {
				$text = wp_strip_all_tags( (string) $product->get_short_description() );
			}
		}
		if ( '' === $text ) {
			$text = wp_strip_all_tags( get_the_excerpt() );
		}
	} elseif ( is_tax() || is_category() || is_tag() ) {
		$text = wp_strip_all_tags( (string) term_description() );
	}

	if ( '' === trim( $text ) ) {
		return $default;
	}

	$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
	if ( function_exists( 'mb_strlen' ) && mb_strlen( $text ) > 160 ) {
		$text = mb_substr( $text, 0, 157 ) . '…';
	}

	return $text;
}

/**
 * SEO/GEO head block: meta description, Open Graph, Twitter card and
 * Organization/WebSite JSON-LD (with sitelinks SearchAction).
 *
 * Product/Offer schema stays with WooCommerce core on product pages;
 * nothing here invents ratings, prices or reviews. All echoed values are
 * escaped for their context; JSON is encoded with wp_json_encode.
 */
function bamero_seo_head(): void {
	$description = bamero_meta_description();
	$url         = esc_url( home_url( '/' ) );
	$current_url = esc_url( (string) get_permalink() );
	$type        = ( function_exists( 'is_product' ) && is_product() ) ? 'product' : 'website';
	$title       = wp_get_document_title();

	printf( '<meta name="description" content="%s">' . "\n", esc_attr( $description ) );
	printf( '<meta property="og:locale" content="fa_IR">' . "\n" );
	printf( '<meta property="og:type" content="%s">' . "\n", esc_attr( $type ) );
	printf( '<meta property="og:site_name" content="%s">' . "\n", esc_attr( get_bloginfo( 'name' ) ) );
	printf( '<meta property="og:title" content="%s">' . "\n", esc_attr( $title ) );
	printf( '<meta property="og:description" content="%s">' . "\n", esc_attr( $description ) );
	printf( '<meta property="og:url" content="%s">' . "\n", esc_url( $current_url ? $current_url : $url ) );
	printf( '<meta name="twitter:card" content="summary">' . "\n" );
	$og_image = get_the_post_thumbnail_url( null, 'full' );
	if ( ! $og_image ) {
		$og_image = get_template_directory_uri() . '/assets/logo/og-image.png';
	}
	printf( '<meta property="og:image" content="%s">' . "\n", esc_url( $og_image ) );
	printf( '<meta name="twitter:title" content="%s">' . "\n", esc_attr( $title ) );
	printf( '<meta name="twitter:description" content="%s">' . "\n", esc_attr( $description ) );
	printf( '<meta name="twitter:image" content="%s">' . "\n", esc_url( $og_image ) );

	$graph = array(
		array(
			'@type'        => 'Organization',
			'@id'          => $url . '#organization',
			'name'         => get_bloginfo( 'name' ),
			'url'          => $url,
			'description'  => bamero_store_description(),
			'inLanguage'   => 'fa-IR',
			'areaServed'   => 'IR',
			'contactPoint' => array(
				'@type'             => 'ContactPoint',
				'contactType'       => 'customer support',
				'availableLanguage' => array( 'fa' ),
			),
		),
		array(
			'@type'           => 'WebSite',
			'@id'             => $url . '#website',
			'url'             => $url,
			'name'            => get_bloginfo( 'name' ),
			'publisher'       => array( '@id' => $url . '#organization' ),
			'inLanguage'      => 'fa-IR',
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => array(
					'@type'       => 'EntryPoint',
					'urlTemplate' => $url . '?s={search_term_string}',
				),
				'query-input' => 'required name=search_term_string',
			),
		),
	);

	printf(
		'<script type="application/ld+json">%s</script>' . "\n",
		wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => $graph,
			)
		)
	);
}
add_action( 'wp_head', 'bamero_seo_head', 5 );

/**
 * Remove the public users REST routes for unauthenticated requests.
 *
 * /wp/v2/users exposes account names and is a standard enumeration
 * surface. Logged-in users who can edit users keep full access; the
 * storefront never needs the collection (author archives are not used).
 *
 * @param array<string, mixed> $endpoints Registered REST endpoints.
 *
 * @return array<string, mixed> Filtered endpoints.
 */
function bamero_restrict_users_endpoint( array $endpoints ): array {
	if ( is_user_logged_in() && current_user_can( 'edit_users' ) ) {
		return $endpoints;
	}

	foreach ( array_keys( $endpoints ) as $route ) {
		if ( '/wp/v2/users' === $route || str_starts_with( (string) $route, '/wp/v2/users/' ) ) {
			unset( $endpoints[ $route ] );
		}
	}

	return $endpoints;
}
add_filter( 'rest_endpoints', 'bamero_restrict_users_endpoint' );
