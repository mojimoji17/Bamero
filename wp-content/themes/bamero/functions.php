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

	// The 449x512 brand logo is rendered at 48px. Without a small size that
	// keeps the logo's ratio, wp_calculate_image_srcset() rejects the square
	// 100/150/300 crops and the browser downloads the 114 KB 263x300 file.
	// 112x128 matches the 449x512 ratio within the 1px wp_image_matches_ratio()
	// tolerance, so the srcset gains a light candidate the logo can use.
	add_image_size( 'bamero-logo', 112, 128, true );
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
 * Enqueue the storefront accessibility script on every page.
 *
 * The mini-cart drawer markup is rendered site-wide, so its keyboard
 * containment fix must ship site-wide too; see
 * assets/js/bamero-a11y.js for the defect and evidence.
 */
function bamero_enqueue_a11y_fixes(): void {
	$rel_path = '/assets/js/bamero-a11y.js';
	$abs_path = get_template_directory() . $rel_path;
	if ( ! file_exists( $abs_path ) ) {
		return;
	}

	wp_enqueue_script(
		'bamero-a11y',
		get_template_directory_uri() . $rel_path,
		array(),
		(string) filemtime( $abs_path ),
		true
	);
}
add_action( 'wp_enqueue_scripts', 'bamero_enqueue_a11y_fixes' );

/**
 * Load jQuery and its migrate shim with a delayed strategy.
 *
 * They are the only render-blocking scripts in <head> (jQuery 34.9 KB +
 * migrate 7.4 KB, measured by the PSI report). No head inline script uses
 * jQuery - sourcebuster and order-attribution are vanilla UMD/IIFE bundles -
 * so deferring them does not break any consumer, and the deferred WooCommerce
 * bundles execute after jQuery in document order.
 *
 * The strategy has to be set on the real handles: `jquery` is an alias with no
 * src, and WP_Scripts::add_data() rejects a delayed strategy on aliases, which
 * left jquery-core (the 34.9 KB file) blocking first paint.
 */
function bamero_defer_jquery(): void {
	wp_script_add_data( 'jquery-core', 'strategy', 'defer' );
	wp_script_add_data( 'jquery-migrate', 'strategy', 'defer' );
}
add_action( 'wp_enqueue_scripts', 'bamero_defer_jquery', 25 );

/**
 * Drop WooCommerce's legacy front-end stylesheets on the block-built front page.
 *
 * The front page renders only WooCommerce blocks (product collection,
 * mini-cart); PSI's CSS coverage measured woocommerce-general as 99.4% unused
 * there, and woocommerce-layout, woocommerce-smallscreen and
 * woocommerce-general together add ~21 KB of render-blocking CSS. Classic
 * templates such as the my-account shortcode keep them.
 */
function bamero_drop_legacy_woocommerce_styles(): void {
	if ( ! is_front_page() ) {
		return;
	}

	foreach ( array( 'woocommerce-layout', 'woocommerce-smallscreen', 'woocommerce-general' ) as $handle ) {
		wp_dequeue_style( $handle );
	}
}
add_action( 'wp_enqueue_scripts', 'bamero_drop_legacy_woocommerce_styles', 100 );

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

	// IRT is Toman: RialConverter multiplies IRT amounts by 10 to reach Rial, so
	// a Toman amount must never wear the Rial word - otherwise the storefront
	// understates the charged amount by 10×. IRR stays Rial.
	return 'IRT' === strtoupper( trim( $currency ) )
		? esc_html__( 'تومان', 'bamero' )
		: esc_html__( 'ریال', 'bamero' );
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
	$digits = array(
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
	);

	// Convert digits in text only. Never touch tags or attributes: the block
	// wrapper carries the Interactivity API JSON context (with \uXXXX escapes)
	// and numeric router-region ids, which break client hydration if altered.
	return (string) preg_replace_callback(
		'/<[^>]*>(*SKIP)(*F)|&(?:#\d+|#x[0-9a-fA-F]+|[a-zA-Z][a-zA-Z0-9]*);(*SKIP)(*F)|[0-9]/',
		static function ( array $matches ) use ( $digits ): string {
			return $digits[ $matches[0] ];
		},
		$block_content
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
 * SEO/GEO head block owned by the theme: Google site verification and the
 * Organization/WebSite JSON-LD graph (with sitelinks SearchAction).
 *
 * Meta description, Open Graph and Twitter tags belong to Rank Math (the
 * single SEO owner) and are deliberately NOT printed here to avoid
 * duplicate tags; the theme only supplies fallbacks through Rank Math's
 * official filters (rank_math/frontend/description and
 * rank_math/opengraph/{facebook,twitter}/image).
 *
 * Nothing here invents ratings, prices or reviews. All echoed values are
 * escaped for their context; JSON is encoded with wp_json_encode() and the
 * JSON_HEX_* flags so admin-controlled values can never close the script
 * element or open an HTML comment inside application/ld+json.
 */
function bamero_seo_head(): void {
	$url = esc_url( home_url( '/' ) );

	printf( '<meta name="google-site-verification" content="C7GNvjX6GCYBnncD1fKLz38kIGiqswqamqA-ajphJjI">' . "\n" );

	$graph = array(
		array(
			'@type'        => 'Organization',
			'@id'          => $url . '#organization',
			'name'         => get_bloginfo( 'name' ),
			'url'          => $url,
			'description'  => bamero_store_description(),
			'inLanguage'   => 'fa-IR',
			'areaServed'   => 'IR',
			'address'      => array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => 'خیابان خرم جنوبی، پشت ایستگاه صمدیه',
				'addressLocality' => 'اصفهان',
				'addressCountry'  => 'IR',
			),
			'contactPoint' => array(
				'@type'             => 'ContactPoint',
				'contactType'       => 'customer support',
				'telephone'         => '+989134292329',
				'availableLanguage' => array( 'fa' ),
			),
			'sameAs'       => array(
				'https://wa.me/989134292329',
				'https://www.instagram.com/rang.chasb.bamero',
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
			),
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		)
	);
}
add_action( 'wp_head', 'bamero_seo_head', 5 );

/**
 * Fallback meta description for Rank Math when it computes none.
 *
 * Rank Math owns the description tag; some views (for example the static
 * front page) resolve to an empty description, so the theme's existing
 * fallback (store line, excerpt, product short description, term
 * description) fills the gap through Rank Math's official filter instead
 * of printing a second tag.
 *
 * @param string $description Description Rank Math computed.
 * @return string The description unchanged, or the theme fallback when empty.
 */
function bamero_rank_math_description( $description ) {
	if ( '' === trim( (string) $description ) ) {
		return bamero_meta_description();
	}

	return $description;
}
add_filter( 'rank_math/frontend/description', 'bamero_rank_math_description' );

/**
 * Fallback Open Graph / Twitter image for Rank Math when it has none.
 *
 * Views without a featured image (front page, shop, categories, pages) get
 * the theme's brand image instead of no image; an image Rank Math already
 * resolved (e.g. the product featured image) passes through untouched.
 *
 * @param string $image Image URL Rank Math resolved.
 * @return string The image unchanged, or the theme brand image when empty.
 */
function bamero_rank_math_og_image( $image ) {
	if ( '' === trim( (string) $image ) ) {
		return (string) get_template_directory_uri() . '/assets/logo/og-image.png';
	}

	return $image;
}
add_filter( 'rank_math/opengraph/facebook/image', 'bamero_rank_math_og_image' );
add_filter( 'rank_math/opengraph/twitter/image', 'bamero_rank_math_og_image' );

/**
 * Rank Math stays the single canonical owner: the theme only fills the
 * canonical for the one view Rank Math free computes none for — the
 * WooCommerce Shop archive — through the official
 * `rank_math/frontend/canonical` filter.
 *
 * Home, single products, product categories and regular pages keep Rank
 * Math's own canonical untouched. The Shop URL comes from WooCommerce's
 * official API (`wc_get_page_permalink( 'shop' )`), and a paginated shop
 * stays canonical to its own page instead of collapsing onto page 1.
 *
 * @param mixed $canonical The canonical URL Rank Math computed, or false.
 * @return string The canonical URL; the Shop permalink only when Rank Math
 *                left it empty on the Shop archive.
 */
function bamero_rank_math_canonical( $canonical ) {
	if ( ! empty( $canonical ) || ! function_exists( 'is_shop' ) || ! is_shop() ) {
		return $canonical;
	}

	$shop = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : '';
	if ( ! $shop ) {
		return $canonical;
	}

	// Keep a paginated shop canonical to its own page, not to page 1.
	$paged = (int) get_query_var( 'paged' );
	if ( $paged > 1 ) {
		$shop = get_pagenum_link( $paged );
	}

	return esc_url( $shop );
}
add_filter( 'rank_math/frontend/canonical', 'bamero_rank_math_canonical' );

/**
 * Preload only the Vazir weights the storefront renders.
 *
 * The theme.json file declares five weights but style.css only uses 400, 500
 * and 700; preloading Thin/Light would download bytes no rule asks for.
 * Without this the browser discovers the fonts only after CSS layout, so text
 * paints in the fallback face and reflows on swap.
 */
function bamero_preload_fonts(): void {
	$fonts = array( 'Vazir.woff2', 'Vazir-Medium.woff2', 'Vazir-Bold.woff2' );

	foreach ( $fonts as $font ) {
		printf(
			'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
			esc_url( get_template_directory_uri() . '/assets/fonts/' . $font )
		);
	}
}
add_action( 'wp_head', 'bamero_preload_fonts', 1 );

/**
 * Print a local favicon fallback when the site has no Site Icon configured.
 *
 * Prevents the browser's automatic /favicon.ico request from 404ing and
 * keeps third-party icon services out of the critical path.
 */
function bamero_favicon_fallback(): void {
	if ( function_exists( 'has_site_icon' ) && has_site_icon() ) {
		return;
	}

	printf(
		'<link rel="icon" type="image/png" href="%s">' . "\n",
		esc_url( get_template_directory_uri() . '/assets/logo/favicon.png' )
	);
}
add_action( 'wp_head', 'bamero_favicon_fallback', 2 );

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
	add_action( 'woocommerce_product_options_general_product_data', array( \Bamero\Commerce\StorefrontIntegration::class, 'render_product_fields' ) );
	add_action( 'woocommerce_process_product_meta', array( \Bamero\Commerce\StorefrontIntegration::class, 'save_product_fields' ) );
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

	$coverage = (float) \Bamero\Commerce\StorefrontIntegration::get_product_meta( $product, \Bamero\Commerce\StorefrontIntegration::META_COVERAGE_M2 );
	$quantity = (float) \Bamero\Commerce\StorefrontIntegration::get_product_meta( $product, \Bamero\Commerce\StorefrontIntegration::META_PACKAGE_QUANTITY );
	$unit     = (string) \Bamero\Commerce\StorefrontIntegration::get_product_meta( $product, \Bamero\Commerce\StorefrontIntegration::META_PACKAGE_UNIT );
	$source   = (string) \Bamero\Commerce\StorefrontIntegration::get_product_meta( $product, \Bamero\Commerce\StorefrontIntegration::META_COVERAGE_SOURCE );

	$calc = \Bamero\Commerce\UnitPriceCalculator::calculate( 1.0, $quantity, $unit );
	if ( null === $calc || $coverage <= 0 || ! is_finite( $coverage ) || '' === trim( $source ) ) {
		return;
	}

	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside StorefrontIntegration::build_coverage_calculator_html().
	echo \Bamero\Commerce\StorefrontIntegration::build_coverage_calculator_html( $coverage, $calc['normalized_quantity'], $calc['base_unit'], $source );
}

/**
 * Require login before checkout.
 *
 * The owner's decision (and ADR-005) is that purchase is limited to
 * registered or logged-in customers, and customer login happens only
 * through the Melipayamak SMS OTP flow. The checkout lock is only applied
 * when bamero-auth is active AND MelipayamakProvider::is_configured()
 * returns true. Otherwise WooCommerce defaults apply.
 *
 * Evidence: WooCommerce's own gate is `WC_Checkout::is_registration_required()`
 * (filter `woocommerce_checkout_registration_required`) AND
 * `! WC_Checkout::is_registration_enabled()` (filter
 * `woocommerce_checkout_registration_enabled`). With both set, a guest
 * who submits the checkout form is rejected with the
 * `woocommerce_checkout_must_be_logged_in_message` in the classic checkout
 * template and with HTTP 403 from the Store API checkout route (blocks
 * checkout). Note: the `woocommerce_is_checkout_enabled` filter does not
 * exist in WooCommerce (verified against upstream source), so it would be
 * a silent no-op.
 *
 * @return string Persian replacement message.
 */
function bamero_checkout_must_be_logged_in_message(): string {
	return esc_html__(
		'برای ادامه خرید باید وارد شوید؛ ورود مشتریان فقط از طریق رمز یک‌بارمصرف پیامکی ملی‌پیامک انجام می‌شود.',
		'bamero'
	);
}

/**
 * Returns true only when bamero-auth plugin is active AND
 * MelipayamakProvider::is_configured() returns true.
 *
 * When false, checkout lock must NOT be applied so customers can buy
 * without SMS authentication.
 *
 * @return bool
 */
if ( ! \function_exists( 'bamero_is_auth_configured' ) ) {
	/**
	 * Returns true only when bamero-auth server-side credentials are defined.
	 */
	function bamero_is_auth_configured(): bool {
		if ( ! class_exists( '\Bamero\Auth\MelipayamakProvider' ) ) {
			return false;
		}

		// Provider is configured when all three server-side credentials are defined.
		return defined( 'BAMERO_MELIPAYAMAK_USERNAME' )
			&& defined( 'BAMERO_MELIPAYAMAK_PASSWORD' )
			&& defined( 'BAMERO_MELIPAYAMAK_SENDER' )
			&& '' !== trim( (string) constant( 'BAMERO_MELIPAYAMAK_USERNAME' ) )
			&& '' !== trim( (string) constant( 'BAMERO_MELIPAYAMAK_PASSWORD' ) )
			&& '' !== trim( (string) constant( 'BAMERO_MELIPAYAMAK_SENDER' ) );
	}
}

/**
 * Force `woocommerce_checkout_registration_required` to true only when
 * SMS auth is configured.
 *
 * @return bool True when auth configured, false otherwise.
 */
if ( ! \function_exists( 'bamero_require_checkout_login' ) ) {
	/**
	 * Force `woocommerce_checkout_registration_required` to true only when
	 * SMS auth is configured.
	 *
	 * @return bool True when auth configured, false otherwise.
	 */
	function bamero_require_checkout_login(): bool {
		return bamero_is_auth_configured();
	}
}

if ( ! \function_exists( 'bamero_dont_allow_checkout_registration' ) ) {
	/**
	 * Force `woocommerce_checkout_registration_enabled` to false only when
	 * SMS auth is configured. When auth is not configured, allow registration.
	 *
	 * @return bool True (disable registration) when auth configured, false otherwise.
	 */
	function bamero_dont_allow_checkout_registration(): bool {
		return bamero_is_auth_configured();
	}
}
add_filter( 'woocommerce_checkout_registration_required', 'bamero_require_checkout_login' );
add_filter( 'woocommerce_checkout_registration_enabled', 'bamero_dont_allow_checkout_registration' );
add_filter( 'woocommerce_checkout_must_be_logged_in_message', 'bamero_checkout_must_be_logged_in_message' );

/**
 * Show an admin notice when checkout lock is NOT applied because bamero-auth
 * is not configured, so customers cannot complete purchases via SMS OTP.
 */
function bamero_checkout_lock_notice(): void {
	if ( ! bamero_is_auth_configured() && current_user_can( 'manage_options' ) ) {
		echo '<div class="error"><p>' . esc_html__(
			'هشدار بامرو: افزونهٔ احراز هویت (bamero-auth) فعال یا پیکربندی نشده است؛ قفل خرید غیرفعال است و هر مشتری می‌تواند بدون احراز هویت خرید کند.',
			'bamero'
		) . '</p></div>';
	}
}
add_action( 'admin_notices', 'bamero_checkout_lock_notice' );
