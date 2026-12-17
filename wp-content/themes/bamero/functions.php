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
 * Wrap the minimum price of a variable product range with its Persian prefix.
 *
 * The owner-facing storefront reads «از 10,920,000 ریال» instead of the
 * WooCommerce default range «10,920,000 ریال – 104,160,000 ریال», which
 * wrapped onto two lines inside product cards and buried the entry price.
 * The value is still the real minimum variation price produced by wc_price(),
 * so currency symbol and amount order filters stay in charge.
 *
 * @param string $min_price_html Already formatted minimum price HTML.
 *
 * @return string Price HTML with the «از» prefix.
 */
function bamero_price_range_markup( string $min_price_html ): string {
	return sprintf(
		'<span class="bamero-price-from">%1$s</span> %2$s',
		esc_html__( 'از', 'bamero' ),
		$min_price_html
	);
}

/**
 * Render a variable product price range as its starting price.
 *
 * Runs on the standard woocommerce_get_price_html filter, so product cards,
 * the single product summary and the Store API all read the same value.
 * Single-price products, variations and non-WooCommerce values are returned
 * unchanged.
 *
 * @param string $price_html Price HTML rendered by WooCommerce.
 * @param mixed  $product    Product object supplied by the filter.
 *
 * @return string Filtered price HTML.
 */
function bamero_variable_price_range_html( string $price_html, mixed $product = null ): string {
	if ( ! $product instanceof \WC_Product_Variable || ! function_exists( 'wc_price' ) ) {
		return $price_html;
	}

	$min = (string) $product->get_variation_price( 'min', true );
	$max = (string) $product->get_variation_price( 'max', true );

	if ( '' === $min || '' === $max || (float) $min === (float) $max ) {
		return $price_html;
	}

	return bamero_price_range_markup( wc_price( (float) $min ) );
}
add_filter( 'woocommerce_get_price_html', 'bamero_variable_price_range_html', 10, 2 );

/**
 * Print price HTML with Persian digits and the Persian thousands separator.
 *
 * Runs after the variable-range filter at priority 20 so the «از» entry price
 * reads «از ۱۰٬۹۲۰٬۰۰۰ ریال» instead of mixing Persian words with Latin
 * numerals. Only the display HTML changes: raw price amounts used by the
 * Store API, schema and order calculations stay untouched.
 *
 * @param string $price_html Price HTML rendered by WooCommerce.
 *
 * @return string Price HTML with Persian numerals.
 */
function bamero_persian_price_html( string $price_html ): string {
	return strtr(
		$price_html,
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
add_filter( 'woocommerce_get_price_html', 'bamero_persian_price_html', 20 );

/**
 * Convert non-negative integers to Persian digits for storefront counts.
 *
 * @param int $number Number to convert.
 *
 * @return string Persian-digit string.
 */
function bamero_persian_digits( int $number ): string {
	return strtr(
		(string) $number,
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
		)
	);
}

/**
 * Print the shop's product-results count with Persian numerals.
 *
 * The fa_IR translation supplies the Persian sentence but leaves the count
 * in Latin digits. Convert the digits in the rendered block only; the
 * interactive Store API payload is unaffected.
 *
 * @param string $block_content Rendered results-count block HTML.
 *
 * @return string Block HTML with Persian digits.
 */
function bamero_persianize_result_count( string $block_content ): string {
	return strtr(
		$block_content,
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
		)
	);
}
add_filter( 'render_block_woocommerce/product-results-count', 'bamero_persianize_result_count' );

/**
 * Build the category card list from real product-category rows.
 *
 * @param list<array{name: string, url: string, count: int}> $categories Category rows.
 *
 * @return string Escaped list markup, or an empty string without categories.
 */
function bamero_categories_markup( array $categories ): string {
	if ( array() === $categories ) {
		return '';
	}

	$tones = array( 'primary', 'accent', 'success' );
	$items = '';

	foreach ( $categories as $index => $category ) {
		$tone  = $tones[ $index % count( $tones ) ];
		$count = sprintf(
			/* translators: %s: number of published products in the category. */
			esc_html__( '%s محصول', 'bamero' ),
			esc_html( bamero_persian_digits( $category['count'] ) )
		);
		$items .= sprintf(
			'<li class="bamero-category-item"><a class="bamero-category-card" href="%1$s"><span class="bamero-category-card__marker bamero-category-card__marker--%2$s" aria-hidden="true"></span><span class="bamero-category-card__name">%3$s</span><span class="bamero-category-card__meta"><span class="bamero-category-card__count">%4$s</span><span class="bamero-category-card__arrow" aria-hidden="true">←</span></span></a></li>',
			esc_url( $category['url'] ),
			esc_attr( $tone ),
			esc_html( $category['name'] ),
			$count
		);
	}

	return '<ul class="bamero-category-grid">' . $items . '</ul>';
}

/**
 * Shortcode callback for the homepage category section.
 *
 * @return string Real product categories with published product counts.
 */
function bamero_categories_shortcode(): string {
	if ( ! taxonomy_exists( 'product_cat' ) ) {
		return '';
	}

	$terms = get_terms(
		array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => true,
			'orderby'    => 'count',
			'order'      => 'DESC',
			'exclude'    => array( (int) get_option( 'default_product_cat', 0 ) ),
		)
	);

	if ( is_wp_error( $terms ) ) {
		return '';
	}

	$categories = array();

	foreach ( $terms as $term ) {
		$link = get_term_link( $term );
		if ( is_wp_error( $link ) ) {
			continue;
		}

		$categories[] = array(
			'name'  => $term->name,
			'url'   => $link,
			'count' => (int) $term->count,
		);
	}

	return bamero_categories_markup( $categories );
}
add_shortcode( 'bamero_categories', 'bamero_categories_shortcode' );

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

/**
 * Connect Bamero\Commerce\StorefrontIntegration to WooCommerce storefront & admin hooks.
 */
function bamero_register_commerce_ux(): void {
	if ( ! class_exists( \Bamero\Commerce\StorefrontIntegration::class ) ) {
		return;
	}

	add_filter(
		'woocommerce_get_price_html',
		array( \Bamero\Commerce\StorefrontIntegration::class, 'append_unit_price_html' ),
		20,
		2
	);
	add_action( 'woocommerce_after_add_to_cart_form', 'bamero_render_coverage_calculator', 20 );
	add_action( 'wp_enqueue_scripts', 'bamero_enqueue_commerce_ux_assets' );
	add_action( 'woocommerce_product_options_general_product_data', 'bamero_render_product_package_fields' );
	add_action( 'woocommerce_process_product_meta', 'bamero_save_product_package_fields' );
}
add_action( 'init', 'bamero_register_commerce_ux' );

/**
 * Enqueue coverage calculator script only on single product pages.
 */
function bamero_enqueue_commerce_ux_assets(): void {
	if ( ! function_exists( 'is_product' ) || ! is_product() ) {
		return;
	}

	$rel_path = '/assets/js/bamero-commerce-ux.js';
	$abs_path = get_template_directory() . $rel_path;
	if ( ! file_exists( $abs_path ) ) {
		return;
	}

	wp_enqueue_script(
		'bamero-commerce-ux',
		get_template_directory_uri() . $rel_path,
		array(),
		(string) filemtime( $abs_path ),
		true
	);
}

/**
 * Render coverage calculator on single product page when valid meta exists.
 */
function bamero_render_coverage_calculator(): void {
	global $product;
	if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
		return;
	}

	$product_id = (int) $product->get_id();
	$coverage   = (float) get_post_meta( $product_id, \Bamero\Commerce\StorefrontIntegration::META_COVERAGE_M2, true );
	$quantity   = (float) get_post_meta( $product_id, \Bamero\Commerce\StorefrontIntegration::META_PACKAGE_QUANTITY, true );
	$unit       = (string) get_post_meta( $product_id, \Bamero\Commerce\StorefrontIntegration::META_PACKAGE_UNIT, true );

	$calc = \Bamero\Commerce\UnitPriceCalculator::calculate( 1.0, $quantity, $unit );
	if ( null === $calc || $coverage <= 0 ) {
		return;
	}

	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside StorefrontIntegration::build_coverage_calculator_html().
	echo \Bamero\Commerce\StorefrontIntegration::build_coverage_calculator_html( $coverage, $calc['normalized_quantity'], $calc['base_unit'] );
}

/**
 * Render WooCommerce admin product data fields for package size, unit, and coverage.
 */
function bamero_render_product_package_fields(): void {
	if ( ! function_exists( 'woocommerce_wp_text_input' ) || ! function_exists( 'woocommerce_wp_select' ) ) {
		return;
	}

	echo '<div class="options_group">';
	woocommerce_wp_text_input(
		array(
			'id'                => \Bamero\Commerce\StorefrontIntegration::META_PACKAGE_QUANTITY,
			'label'             => 'مقدار بسته‌بندی',
			'type'              => 'number',
			'custom_attributes' => array(
				'step' => 'any',
				'min'  => '0',
			),
		)
	);
	woocommerce_wp_select(
		array(
			'id'      => \Bamero\Commerce\StorefrontIntegration::META_PACKAGE_UNIT,
			'label'   => 'واحد بسته‌بندی',
			'options' => array(
				''   => '— انتخاب نشده —',
				'ml' => 'میلی‌لیتر (ml)',
				'l'  => 'لیتر (L)',
				'g'  => 'گرم (g)',
				'kg' => 'کیلوگرم (kg)',
			),
		)
	);
	woocommerce_wp_text_input(
		array(
			'id'                => \Bamero\Commerce\StorefrontIntegration::META_COVERAGE_M2,
			'label'             => 'پوشش‌دهی (متر مربع بر واحد)',
			'type'              => 'number',
			'custom_attributes' => array(
				'step' => 'any',
				'min'  => '0',
			),
		)
	);
	echo '</div>';
}

/**
 * Save WooCommerce admin product data fields with capability check and sanitization.
 *
 * @param int $post_id Product post ID.
 */
function bamero_save_product_package_fields( int $post_id ): void {
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$qty_key  = \Bamero\Commerce\StorefrontIntegration::META_PACKAGE_QUANTITY;
	$unit_key = \Bamero\Commerce\StorefrontIntegration::META_PACKAGE_UNIT;
	$cov_key  = \Bamero\Commerce\StorefrontIntegration::META_COVERAGE_M2;

	$raw_qty  = filter_input( INPUT_POST, $qty_key, FILTER_SANITIZE_FULL_SPECIAL_CHARS );
	$raw_unit = filter_input( INPUT_POST, $unit_key, FILTER_SANITIZE_FULL_SPECIAL_CHARS );
	$raw_cov  = filter_input( INPUT_POST, $cov_key, FILTER_SANITIZE_FULL_SPECIAL_CHARS );

	$quantity = is_string( $raw_qty ) ? (float) sanitize_text_field( $raw_qty ) : 0.0;
	$unit     = is_string( $raw_unit ) ? sanitize_text_field( $raw_unit ) : '';
	$coverage = is_string( $raw_cov ) ? (float) sanitize_text_field( $raw_cov ) : 0.0;

	update_post_meta( $post_id, $qty_key, $quantity > 0 ? $quantity : '' );
	update_post_meta( $post_id, $unit_key, in_array( $unit, array( 'ml', 'l', 'g', 'kg' ), true ) ? $unit : '' );
	update_post_meta( $post_id, $cov_key, $coverage > 0 ? $coverage : '' );
}
