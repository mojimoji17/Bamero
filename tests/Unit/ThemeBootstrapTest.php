<?php
/**
 * Runtime tests for the two theme entrypoints and the block patterns.
 *
 * wp-content/themes/bamero/functions.php, .../bamero-child/functions.php and
 * patterns/*.php had NO execution coverage: nothing failed if the textdomain
 * load disappeared, a theme support was dropped, the child stylesheet stopped
 * declaring its parent as a dependency, or a pattern echoed an unescaped
 * string. Those are production defects PHPStan cannot see - the files are
 * plain procedural WordPress code with no types to check - and the last one is
 * an AGENTS.md section 7 non-negotiable (output escaped per context).
 *
 * These tests run against tests/Support/wp-stubs.php, NOT against WordPress.
 * Each assertion names the contract that would otherwise break silently.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Tests\Support\WpStubs;
use Bamero\Theme\ThemeMetadata;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ThemeBootstrapTest extends TestCase {

	private const PARENT_FUNCTIONS = 'wp-content/themes/bamero/functions.php';

	private const CHILD_FUNCTIONS = 'wp-content/themes/bamero-child/functions.php';

	private const PARENT_STYLE = 'bamero-style';

	private const CHILD_STYLE = 'bamero-child-style';

	/**
	 * Both entrypoints declare global functions, so they cannot be re-executed
	 * per test the way bamero-zibal.php (which declares nothing) can: a second
	 * `require` would fatal with "Cannot redeclare bamero_theme_setup()".
	 *
	 * setUpBeforeClass runs once, immediately before this class's first test,
	 * so the add_action() registrations it captures are not cleared by an
	 * earlier class's WpStubs::reset(). A later class clearing them is
	 * harmless - these tests are finished by then.
	 */
	public static function setUpBeforeClass(): void {
		// wp-stubs.php already defines ABSPATH; declaring it here keeps this
		// test independent of that load order rather than depending on it.
		// Without it the entrypoints' `defined( 'ABSPATH' ) || exit;` would end
		// PHPUnit with exit code 0 - the G-01 false green.
		defined( 'ABSPATH' ) || define( 'ABSPATH', '/tmp/wordpress/' );

		require_once dirname( __DIR__, 2 ) . '/' . self::PARENT_FUNCTIONS;
		require_once dirname( __DIR__, 2 ) . '/' . self::CHILD_FUNCTIONS;
	}

	/**
	 * Deliberately NOT WpStubs::reset(): that clears $action_callbacks and
	 * $action_priorities, which are the registrations setUpBeforeClass made and
	 * the exact thing these tests fire. Only the recordings are cleared, and
	 * the theme configuration is written explicitly so no test in this class
	 * inherits a value another test class happened to leave behind.
	 */
	protected function setUp(): void {
		WpStubs::$theme_supports   = array();
		WpStubs::$enqueued_styles  = array();
		WpStubs::$dequeued_styles  = array();
		WpStubs::$image_sizes      = array();
		WpStubs::$is_front_page    = true;
		WpStubs::$script_data      = array();
		WpStubs::$textdomain_loads = array();
		WpStubs::$i18n_calls       = array();

		WpStubs::$template               = 'bamero';
		WpStubs::$stylesheet             = 'bamero-child';
		WpStubs::$template_directory     = dirname( __DIR__, 2 ) . '/wp-content/themes/bamero';
		WpStubs::$template_directory_uri = 'https://store.test/wp-content/themes/bamero';
		WpStubs::$stylesheet_uri         = 'https://store.test/wp-content/themes/bamero-child/style.css';
		WpStubs::$theme_versions         = array(
			'bamero'       => '1.2.3',
			'bamero-child' => '4.5.6',
		);
	}

	public function test_both_entrypoints_bind_the_hooks_wordpress_will_fire(): void {
		$this->assertContains(
			'after_setup_theme',
			WpStubs::$actions,
			'bamero_theme_setup() must run on after_setup_theme - theme supports registered anywhere else are ignored by WordPress.'
		);

		$this->assertContains(
			'wp_enqueue_scripts',
			WpStubs::$actions,
			'Both stylesheets must be enqueued from wp_enqueue_scripts; registering on any other hook means the CSS never loads.'
		);
	}

	/**
	 * The cascade contract: WordPress fires 10 before 20, so the child's
	 * overrides win only because it enqueues AFTER the parent. Registering the
	 * child at 10 (or the parent at 20) keeps every individual assertion in
	 * this file green while the child theme silently stops overriding
	 * anything - which is why the two registrations are asserted TOGETHER.
	 * bamero_defer_jquery is registered in the parent file (before the child
	 * loads) but fires at priority 25, after both enqueue handlers.
	 */
	public function test_child_enqueues_after_the_parent_so_its_overrides_win(): void {
		$this->assertSame(
			array( 'bamero_enqueue_styles', 'bamero_defer_jquery', 'bamero_drop_legacy_woocommerce_styles', 'bamero_child_enqueue_styles' ),
			WpStubs::$action_callbacks['wp_enqueue_scripts'] ?? array(),
			'wp_enqueue_scripts must hold the parent handler, the jquery deferral, the legacy-style cleanup, then the child handler, in that registration order.'
		);

		$this->assertSame(
			array( 10, 25, 100, 20 ),
			WpStubs::$action_priorities['wp_enqueue_scripts'] ?? array(),
			'The parent must be priority 10, the child priority 20, the jquery deferral 25, and the legacy-style dequeue 100 so it runs after WooCommerce enqueues its styles.'
		);
	}

	/**
	 * Input:    wp_enqueue_scripts fired through the WordPress stubs
	 * Action:   read back what wp_script_add_data() received
	 * Expected: jquery-core and jquery-migrate both carry strategy=defer, so
	 *           they stop blocking first paint; every other head script is
	 *           already defer/module and none of the head inline scripts uses
	 *           jQuery. `jquery` itself is an alias without src and must not
	 *           receive a strategy: WP_Scripts::add_data() rejects it.
	 * Actual:   see assertion below
	 */
	public function test_jquery_is_registered_with_a_delayed_strategy(): void {
		WpStubs::fire_action( 'wp_enqueue_scripts' );

		$jquery_rows = array();
		foreach ( WpStubs::$script_data as $row ) {
			if ( in_array( $row[0], array( 'jquery', 'jquery-core', 'jquery-migrate' ), true ) ) {
				$jquery_rows[] = $row;
			}
		}

		$this->assertSame(
			array(
				array( 'jquery-core', 'strategy', 'defer' ),
				array( 'jquery-migrate', 'strategy', 'defer' ),
			),
			$jquery_rows,
			'jquery-core and its migrate shim must carry the delayed "defer" strategy: without it jQuery stays render-blocking in the head.'
		);
	}

	/**
	 * Input:    wp_enqueue_scripts fired with is_front_page() true, then false
	 * Action:   read back what wp_dequeue_style() received
	 * Expected: the three legacy WooCommerce stylesheets are dequeued on the
	 *           block-built front page only; classic templates keep them
	 * Actual:   see assertions below
	 */
	public function test_legacy_woocommerce_styles_are_dequeued_on_the_front_page_only(): void {
		WpStubs::$is_front_page = true;
		WpStubs::fire_action( 'wp_enqueue_scripts' );

		$this->assertSame(
			array( 'woocommerce-layout', 'woocommerce-smallscreen', 'woocommerce-general' ),
			WpStubs::$dequeued_styles,
			'The front page renders WooCommerce blocks only, so the legacy layout, smallscreen and general stylesheets must be dequeued there.'
		);

		WpStubs::$dequeued_styles = array();
		WpStubs::$is_front_page   = false;
		WpStubs::fire_action( 'wp_enqueue_scripts' );

		$this->assertSame(
			array(),
			WpStubs::$dequeued_styles,
			'Classic templates such as the my-account shortcode still need the legacy WooCommerce stylesheets.'
		);
	}

	/**
	 * Input:    a core-generated <link> tag for one of the six WooCommerce
	 *           block stylesheets, is_front_page() true
	 * Action:   run the style_loader_tag filter functions.php registered
	 * Expected: the tag switches to media='print' with the onload flip back to
	 *           all, and the original tag follows inside <noscript> so
	 *           no-JS browsers keep the stylesheet
	 * Actual:   see assertions below
	 */
	public function test_front_page_block_stylesheets_switch_to_async_with_a_noscript_fallback(): void {
		$this->assertContains(
			'style_loader_tag',
			WpStubs::$filters,
			'functions.php must filter style_loader_tag or the six WooCommerce block stylesheets stay render-blocking on the front page.'
		);

		$callback = WpStubs::$filter_callbacks['style_loader_tag'][0] ?? null;
		$this->assertTrue( is_callable( $callback ), 'The style_loader_tag filter was not registered.' );

		WpStubs::$is_front_page = true;

		$tag = "<link rel='stylesheet' id='wc-blocks-style-rtl-css' href='https://store.test/wp-content/plugins/woocommerce/assets/client/blocks/wc-blocks-rtl.css?ver=wc-11.3.2' media='all' />"; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- fixture reproducing WP_Styles::do_item() output; this suite prints no stylesheet, and the production filter only rewrites tags that wp_enqueue_style() produced.

		$result = $callback( $tag, 'wc-blocks-style' );

		$this->assertSame(
			"<link rel='stylesheet' id='wc-blocks-style-rtl-css' href='https://store.test/wp-content/plugins/woocommerce/assets/client/blocks/wc-blocks-rtl.css?ver=wc-11.3.2' media='print' onload=\"this.media='all'\" />" // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- expected filter output, same fixture as above.
			. '<noscript>' . $tag . '</noscript>',
			$result,
			'The front-page copy must download as print media, flip to all on load, and repeat the blocking tag inside noscript.'
		);
	}

	/**
	 * Input:    the same filter, with a handle outside the six, a tag without
	 *           the media='all' marker, and is_front_page() false
	 * Action:   run the callback for each case
	 * Expected: every tag comes back byte-identical: other templates and other
	 *           handles keep render-blocking stylesheets, and an unexpected
	 *           markup change degrades to blocking instead of mangling the tag
	 * Actual:   see assertions below
	 */
	public function test_style_loader_tag_filter_leaves_everything_but_the_front_page_set_untouched(): void {
		$callback = WpStubs::$filter_callbacks['style_loader_tag'][0] ?? null;
		$this->assertTrue( is_callable( $callback ), 'The style_loader_tag filter was not registered.' );

		$tag       = "<link rel='stylesheet' id='wc-blocks-style-mini-cart-contents-rtl-css' href='https://store.test/mini-cart-contents-rtl.css?ver=wc-11.3.2' media='all' />"; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- fixture reproducing WP_Styles::do_item() output; this suite prints no stylesheet.
		$other     = "<link rel='stylesheet' id='bamero-style-css' href='https://store.test/style.css?ver=0.7.0' media='all' />"; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- fixture, not an emitted stylesheet.
		$odd_media = "<link rel='stylesheet' id='wc-blocks-style-rtl-css' href='https://store.test/wc-blocks-rtl.css?ver=wc-11.3.2' media='screen' />"; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- fixture, not an emitted stylesheet.

		WpStubs::$is_front_page = true;
		$this->assertSame( $other, $callback( $other, 'bamero-style' ), 'Handles outside the six must stay blocking.' );
		$this->assertSame( $odd_media, $callback( $odd_media, 'wc-blocks-style' ), 'A tag without the media=all marker must be returned untouched rather than mangled.' );

		WpStubs::$is_front_page = false;
		$this->assertSame( $tag, $callback( $tag, 'wc-blocks-style-mini-cart-contents' ), 'Non-front-page templates must keep the stylesheet render-blocking.' );
	}

	/**
	 * Input:    after_setup_theme fired through the WordPress stubs
	 * Action:   read back what load_theme_textdomain() and add_theme_support() received
	 * Expected: one textdomain load from <parent>/languages, and the six features ThemeMetadata declares
	 * Actual:   see assertions below
	 */
	public function test_after_setup_theme_loads_the_textdomain_and_registers_every_support(): void {
		WpStubs::fire_action( 'after_setup_theme' );

		$this->assertSame(
			array( array( ThemeMetadata::TEXT_DOMAIN, WpStubs::$template_directory . '/languages' ) ),
			WpStubs::$textdomain_loads,
			'The textdomain must be loaded from the parent theme /languages directory, or every Persian string renders in English.'
		);

		$this->assertSame(
			ThemeMetadata::theme_supports(),
			WpStubs::$theme_supports,
			'add_theme_support() must be called once per feature ThemeMetadata::theme_supports() declares - a dropped entry would disable that feature with no other symptom.'
		);

		$this->assertCount(
			6,
			WpStubs::$theme_supports,
			'ThemeMetadata::theme_supports() declares six features; fewer registrations means the loop stopped early.'
		);
	}

	/**
	 * Input:    after_setup_theme fired through the WordPress stubs
	 * Action:   read back what add_image_size() received
	 * Expected: one bamero-logo 112x128 cropped size - the ratio-matched
	 *           candidate wp_calculate_image_srcset() needs so a 48px logo
	 *           stops downloading the 114 KB 263x300 file
	 * Actual:   see assertion below
	 */
	public function test_after_setup_theme_registers_the_logo_srcset_size(): void {
		WpStubs::fire_action( 'after_setup_theme' );

		$this->assertSame(
			array(
				array(
					'name'   => 'bamero-logo',
					'width'  => 112,
					'height' => 128,
					'crop'   => true,
				),
			),
			WpStubs::$image_sizes,
			'add_image_size() must register the 112x128 logo size: the 100/150/300 crops are rejected by wp_image_matches_ratio() and the browser falls back to the 263x300 medium file.'
		);
	}

	/**
	 * Input:    wp_enqueue_scripts fired with the parent theme active
	 * Action:   read back what wp_enqueue_style() received
	 * Expected: one entry - bamero-style, parent style.css, no deps, version 1.2.3
	 * Actual:   see assertions below
	 */
	public function test_parent_stylesheet_is_enqueued_with_the_parent_version(): void {
		WpStubs::fire_action( 'wp_enqueue_scripts' );

		$this->assertCount(
			2,
			WpStubs::$enqueued_styles,
			'wp_enqueue_scripts must enqueue exactly two stylesheets: the parent then the child.'
		);

		$parent = WpStubs::$enqueued_styles[0];

		$this->assertSame( self::PARENT_STYLE, $parent['handle'] );
		$this->assertSame(
			WpStubs::$template_directory_uri . '/style.css',
			$parent['src'],
			'The parent stylesheet must resolve against the TEMPLATE directory URI - using the stylesheet URI here would 404 whenever a child theme is active.'
		);
		$this->assertSame( array(), $parent['deps'] );
		$this->assertSame( '1.2.3', $parent['ver'] );
		$this->assertSame( 'all', $parent['media'] );
	}

	/**
	 * Input:    wp_enqueue_scripts fired with the child theme active
	 * Action:   read back what wp_enqueue_style() received for the child
	 * Expected: bamero-child-style, the child's own style.css, depending on bamero-style, version 4.5.6
	 * Actual:   see assertions below
	 */
	public function test_child_stylesheet_is_enqueued_with_the_parent_as_a_dependency(): void {
		WpStubs::fire_action( 'wp_enqueue_scripts' );

		$child = WpStubs::$enqueued_styles[1];

		$this->assertSame( self::CHILD_STYLE, $child['handle'] );
		$this->assertSame(
			WpStubs::$stylesheet_uri,
			$child['src'],
			'The child stylesheet must resolve against the STYLESHEET URI; pointing it at the parent would ship the parent CSS twice.'
		);
		$this->assertSame(
			array( self::PARENT_STYLE ),
			$child['deps'],
			'Declaring the parent as a dependency is what guarantees WordPress prints bamero-style before bamero-child-style even when something else re-orders the queue.'
		);
		$this->assertSame( '4.5.6', $child['ver'] );
	}

	/**
	 * The two version headers are deliberately different (1.2.3 vs 4.5.6), but
	 * a regression that resolved the WRONG theme would still be caught by the
	 * assertions above only because those defaults happen to differ. Rewriting
	 * both headers here proves the value is read live from WP_Theme::get() on
	 * every call rather than matching a constant by coincidence.
	 *
	 * Input:    version headers replaced, then wp_enqueue_scripts fired
	 * Action:   read back both enqueued versions
	 * Expected: 7.7.7 on the parent entry, 8.8.8 on the child entry
	 * Actual:   see assertions below
	 */
	public function test_each_stylesheet_is_versioned_from_its_own_theme_header(): void {
		WpStubs::$theme_versions = array(
			'bamero'       => '7.7.7',
			'bamero-child' => '8.8.8',
		);

		WpStubs::fire_action( 'wp_enqueue_scripts' );

		$this->assertCount( 2, WpStubs::$enqueued_styles );

		$this->assertSame(
			'7.7.7',
			WpStubs::$enqueued_styles[0]['ver'],
			'The parent entry must read wp_get_theme( get_template() )->get( "Version" ).'
		);

		$this->assertSame(
			'8.8.8',
			WpStubs::$enqueued_styles[1]['ver'],
			'The child entry must read wp_get_theme()->get( "Version" ) - the active stylesheet theme, not the template theme.'
		);
	}

	/**
	 * AGENTS.md section 7: output escaped per context. Which translator a
	 * pattern reached for IS the contract - esc_html__ for element text,
	 * esc_attr__ for a block attribute - and a pattern that swapped them would
	 * still render identically for these Persian strings. Asserting the
	 * recorded CALL is what catches it; asserting the stub's return value
	 * would only assert the stub.
	 *
	 * @param list<array{0: string, 1: string, 2: string}> $expected function, source text, text domain.
	 */
	#[DataProvider( 'pattern_provider' )]
	public function test_block_patterns_translate_through_the_right_escaping_function(
		string $pattern,
		array $expected
	): void {
		ob_start();
		require dirname( __DIR__, 2 ) . '/' . $pattern;
		$output = (string) ob_get_clean();

		$this->assertNotSame(
			'',
			$output,
			$pattern . ' must render markup; an empty capture means the pattern file produced nothing.'
		);

		$this->assertSame(
			$expected,
			WpStubs::$i18n_calls,
			$pattern . ' must translate every source string through the recorded function with text domain "bamero".'
		);

		foreach ( $expected as $call ) {
			$this->assertStringContainsString(
				$call[1],
				$output,
				$pattern . ' must echo the string it translated; recording the call without printing it would ship an empty page.'
			);
		}
	}

	/**
	 * Structural check on the 404 pattern: the translated heading must stay
	 * inside the <h1> and the translated label inside the search block's
	 * attribute, otherwise the escaping is right but the markup is broken.
	 */
	public function test_404_pattern_keeps_translated_text_inside_its_block_markup(): void {
		ob_start();
		require dirname( __DIR__, 2 ) . '/wp-content/themes/bamero/patterns/404.php';
		$output = (string) ob_get_clean();

		$this->assertStringContainsString(
			'<h1 class="wp-block-heading">صفحه پیدا نشد</h1>',
			$output,
			'The 404 heading must render as a level-1 block heading containing the translated title.'
		);

		$this->assertStringContainsString(
			'<!-- wp:search {"label":"جستجو"',
			$output,
			'The search block label must carry the translated attribute value inside its JSON block attributes.'
		);
	}

	/**
	 * Input:    the owner's price decision - "150,000 ریال", never "﷼150,000"
	 * Action:   run the two WooCommerce core filters functions.php registered
	 * Expected: Rial currencies print the amount first with the Persian unit
	 *           word after it; every other currency keeps the core format
	 * Actual:   see assertions
	 *
	 * WooCommerce hard-codes "%1$s%2$s" (symbol first) and returns U+FDFC for
	 * IRR, so the storefront showed "﷼150,000". Both halves of the decision
	 * are two documented core filters; a third change would reorder a price
	 * nobody decided to reorder, so the exact format string is pinned here.
	 */
	public function test_prices_render_amount_first_with_the_rial_word(): void {
		$this->assertContains(
			'woocommerce_currency_symbol',
			WpStubs::$filters,
			'functions.php must filter the currency symbol or WooCommerce prints the ﷼ glyph verbatim.'
		);

		$this->assertContains(
			'woocommerce_price_format',
			WpStubs::$filters,
			'functions.php must filter the price format or the unit stays in front of the amount.'
		);

		$symbol_filter = WpStubs::$filter_callbacks['woocommerce_currency_symbol'][0] ?? null;
		$format_filter = WpStubs::$filter_callbacks['woocommerce_price_format'][0] ?? null;

		$this->assertTrue( is_callable( $symbol_filter ), 'The currency symbol filter was not registered.' );
		$this->assertTrue( is_callable( $format_filter ), 'The price format filter was not registered.' );

		WpStubs::$woocommerce_currency = 'IRR';

		$this->assertSame(
			'ریال',
			$symbol_filter( '﷼', 'IRR' ),
			'IRR must render the Persian unit word instead of the U+FEFC glyph.'
		);

		$this->assertSame(
			'%2$s&nbsp;%1$s',
			$format_filter( '%1$s%2$s' ),
			'IRR must print the amount before the unit, joined by a non-breaking space so the unit cannot wrap onto its own line.'
		);

		// The composed string is what a customer actually reads.
		$unit     = $symbol_filter( '﷼', 'IRR' );
		$rendered = sprintf(
			$format_filter( '%1$s%2$s' ),
			'<span class="woocommerce-Price-currencySymbol">' . $unit . '</span>',
			'150,000'
		);

		$this->assertSame(
			'150,000&nbsp;<span class="woocommerce-Price-currencySymbol">ریال</span>',
			$rendered,
			'A 150,000 Rial price must read "150,000 ریال" in that order.'
		);

		WpStubs::$woocommerce_currency = 'USD';

		$this->assertSame(
			'﷼',
			$symbol_filter( '﷼', 'USD' ),
			'A non-Rial currency must keep its own symbol; the store could be reconfigured.'
		);

		$this->assertSame(
			'%1$s%2$s',
			$format_filter( '%1$s%2$s' ),
			'A non-Rial currency must keep WooCommerce\'s core format instead of being silently reordered.'
		);

		WpStubs::$woocommerce_currency = 'IRR';
	}

	/**
	 * IRT (Toman) must render the Toman unit word while IRR keeps Rial. This is
	 * the F-03 regression: IRT amounts are multiplied by 10 into Rial at payment
	 * time, so a Toman amount must never wear the Rial word on the storefront.
	 */
	public function test_irt_renders_toman_while_irr_renders_rial(): void {
		$symbol_filter = WpStubs::$filter_callbacks['woocommerce_currency_symbol'][0] ?? null;

		$this->assertTrue( is_callable( $symbol_filter ), 'The currency symbol filter must be registered.' );

		$this->assertSame(
			'تومان',
			$symbol_filter( '﷼', 'IRT' ),
			'IRT must render the Toman word, not Rial.'
		);

		$this->assertSame(
			'ریال',
			$symbol_filter( '﷼', 'IRR' ),
			'IRR must still render the Rial word.'
		);

		$this->assertSame(
			'﷼',
			$symbol_filter( '﷼', 'USD' ),
			'A non-Rial/Toman currency keeps its own symbol.'
		);
	}

	/**
	 * Variable products must read «از ۱۰٬۹۲۰٬۰۰۰ ریال» — the minimum
	 * variation price, through the same IRR symbol/format filters, with
	 * Persian numerals and the Persian thousands separator. A single fixed
	 * price and an equal min/max range must pass through untouched.
	 */
	public function test_variable_products_render_a_persian_starting_price(): void {
		$range_filter   = WpStubs::$filter_callbacks['woocommerce_get_price_html'][0] ?? null;
		$persian_filter = WpStubs::$filter_callbacks['woocommerce_get_price_html'][1] ?? null;

		$this->assertTrue( is_callable( $range_filter ), 'The variable price-range filter must be registered on woocommerce_get_price_html.' );
		$this->assertTrue( is_callable( $persian_filter ), 'The Persian price-digits filter must be registered on woocommerce_get_price_html.' );

		WpStubs::$variation_price_range = array(
			'min' => '10920000',
			'max' => '104160000',
		);

		$ranged = $range_filter( '<span>10,920,000 – 104,160,000</span>', new \WC_Product_Variable() );

		$this->assertStringContainsString( 'bamero-price-from', $ranged, 'The variable product price must be marked as a starting-price range.' );
		$this->assertStringContainsString( 'از', $ranged, 'The starting price must carry the Persian «از» prefix.' );
		$this->assertStringContainsString( '10,920,000', $ranged, 'The real minimum variation price from the product must be used.' );
		$this->assertStringNotContainsString( '104,160,000', $ranged, 'The maximum price must not be printed in the card.' );

		$persian = $persian_filter( $ranged );

		$this->assertStringContainsString( 'از', (string) $persian, 'The Persian prefix must survive the digits pass.' );
		$this->assertStringContainsString( '۱۰٬۹۲۰٬۰۰۰', (string) $persian, 'Prices must print Persian numerals with U+066C as the thousands separator.' );
		$this->assertDoesNotMatchRegularExpression( '/[0-9,]/', (string) $persian, 'No Latin numerals or ASCII commas may remain in the displayed price markup.' );

		$fixed = '<span>500,000&nbsp;ریال</span>';
		$this->assertSame( $fixed, $range_filter( $fixed, null ), 'A fixed-price product must pass through the range filter unchanged.' );

		WpStubs::$variation_price_range = array(
			'min' => '500000',
			'max' => '500000',
		);
		$this->assertSame( $fixed, $range_filter( $fixed, new \WC_Product_Variable() ), 'An equal min/max range is not a range and must not gain an «از» prefix.' );

		WpStubs::$variation_price_range = array(
			'min' => '',
			'max' => '',
		);
	}

	/**
	 * The shop result count must print Persian numerals inside its Persian
	 * sentence — the fa_IR translation leaves the count in Latin digits.
	 */
	public function test_shop_result_count_renders_persian_digits(): void {
		$filter = WpStubs::$filter_callbacks['render_block_woocommerce/product-results-count'][0] ?? null;
		$this->assertTrue( is_callable( $filter ), 'The results-count block must be filtered to Persian digits.' );

		$rendered = (string) $filter( '<p class="woocommerce-result-count">نمایش همه 12 نتیجه</p>' );

		$this->assertStringContainsString( 'نمایش همه ۱۲ نتیجه', $rendered, 'Digits inside the results count must be Persian.' );
		$this->assertStringNotContainsString( '12', $rendered, 'No Latin numerals may remain in the results count.' );
	}

	/**
	 * The homepage category section is generated from real product_cat rows,
	 * never hard-coded cards. Counts use Persian digits, each card links to
	 * the term archive, the default category is excluded by the query, and
	 * a term without a resolvable link or an errored query renders nothing.
	 */
	public function test_category_shortcode_builds_persian_cards_from_real_terms(): void {
		$shortcode = WpStubs::$shortcodes['bamero_categories'] ?? null;
		$this->assertTrue( is_callable( $shortcode ), 'The [bamero_categories] shortcode must be registered.' );

		$paint = new \WP_Term(
			(object) array(
				'term_id'  => 12,
				'name'     => 'رنگ و پوشش',
				'slug'     => 'paint-coating',
				'taxonomy' => 'product_cat',
				'count'    => 7,
			)
		);

		$glue = new \WP_Term(
			(object) array(
				'term_id'  => 13,
				'name'     => 'چسب و اتصال',
				'slug'     => 'adhesive-bonding',
				'taxonomy' => 'product_cat',
				'count'    => 3,
			)
		);

		WpStubs::$terms      = array( $paint, $glue );
		WpStubs::$term_links = array(
			12 => 'https://store.test/product-category/paint-coating/',
			13 => 'https://store.test/product-category/adhesive-bonding/',
		);

		$html = (string) $shortcode();

		$this->assertStringContainsString( 'bamero-category-grid', $html, 'The shortcode must render the category grid list.' );
		$this->assertStringContainsString( 'رنگ و پوشش', $html, 'Real term names must be rendered.' );
		$this->assertStringContainsString( '۷ محصول', $html, 'Product counts must use Persian digits and the translated «محصول» unit.' );
		$this->assertStringContainsString( '۳ محصول', $html, 'The second term count must also be converted.' );
		$this->assertStringContainsString( 'href="https://store.test/product-category/paint-coating/"', $html, 'Each card must link to the real term archive.' );
		$this->assertStringContainsString( 'marker--primary', $html, 'The first card gets the primary marker tone.' );
		$this->assertStringContainsString( 'marker--accent', $html, 'The second card gets the accent marker tone.' );

		// A term whose link cannot be resolved is skipped, not printed as href="".
		WpStubs::$terms      = array( $paint, $glue );
		WpStubs::$term_links = array( 12 => 'https://store.test/product-category/paint-coating/' );

		$partial = (string) $shortcode();
		$this->assertStringContainsString( 'رنگ و پوشش', $partial );
		$this->assertStringNotContainsString( 'چسب و اتصال', $partial, 'A term without a resolvable link must be skipped.' );

		// A WP_Error from get_terms() renders nothing rather than a broken list.
		WpStubs::$terms_error = new \WP_Error( 'db', 'failed' );
		$this->assertSame( '', $shortcode(), 'An errored get_terms() result must return an empty string.' );
		WpStubs::$terms_error = null;

		WpStubs::$terms      = array( $paint, $glue );
		WpStubs::$term_links = array(
			12 => 'https://store.test/product-category/paint-coating/',
			13 => 'https://store.test/product-category/adhesive-bonding/',
		);
	}

	/**
	 * @return array<string, array{string, list<array{0: string, 1: string, 2: string}>}>
	 */
	public static function pattern_provider(): array {
		return array(
			'404 page'          => array(
				'wp-content/themes/bamero/patterns/404.php',
				array(
					array( 'esc_html__', 'صفحه پیدا نشد', 'bamero' ),
					array(
						'esc_html__',
						'صفحه‌ای که به دنبال آن هستید وجود ندارد یا جابه‌جا شده است. لطفاً از فرم زیر جستجو کنید.',
						'bamero',
					),
					array( 'esc_attr__', 'جستجو', 'bamero' ),
					array( 'esc_attr__', 'جستجو', 'bamero' ),
				),
			),
			'no results'        => array(
				'wp-content/themes/bamero/patterns/no-results.php',
				array(
					array( 'esc_html__', 'موردی یافت نشد.', 'bamero' ),
				),
			),
			'no search results' => array(
				'wp-content/themes/bamero/patterns/no-search-results.php',
				array(
					array( 'esc_html__', 'نتیجه‌ای یافت نشد.', 'bamero' ),
				),
			),
		);
	}

	/**
	 * Reset every SEO query flag to the front-page default.
	 *
	 * The class setUp() deliberately avoids WpStubs::reset() (it would
	 * clear the hook registrations captured in setUpBeforeClass), so each
	 * SEO test pins the flags it depends on instead of inheriting them.
	 */
	private function reset_seo_context(): void {
		WpStubs::$is_singular               = false;
		WpStubs::$is_product                = false;
		WpStubs::$is_tax                    = false;
		WpStubs::$excerpt                   = '';
		WpStubs::$term_description_text     = '';
		WpStubs::$product_short_description = '';
		WpStubs::$logged_in                 = false;
		WpStubs::$can_edit_users            = false;
	}

	public function test_meta_description_falls_back_to_store_default(): void {
		$this->reset_seo_context();

		$this->assertStringContainsString( 'بامرو', \bamero_meta_description() );
	}

	public function test_meta_description_uses_trimmed_excerpt_on_singular(): void {
		$this->reset_seo_context();
		WpStubs::$is_singular = true;
		WpStubs::$excerpt     = str_repeat( 'رنگ اکریلیک پایه آب ', 30 );

		$description = \bamero_meta_description();

		$this->assertStringStartsWith( 'رنگ اکریلیک', $description );
		$this->assertLessThanOrEqual( 160, mb_strlen( $description ) );
		$this->assertStringEndsWith( '…', $description );
	}

	public function test_meta_description_prefers_product_short_description(): void {
		$this->reset_seo_context();
		WpStubs::$is_singular               = true;
		WpStubs::$is_product                = true;
		WpStubs::$product_short_description = 'پوشرنگ روغنی براق برای سطوح فلزی و چوبی.';
		WpStubs::$excerpt                   = 'متن جایگزین که نباید انتخاب شود.';

		$this->assertSame( 'پوشرنگ روغنی براق برای سطوح فلزی و چوبی.', \bamero_meta_description() );
	}

	public function test_meta_description_product_without_short_desc_falls_back_to_excerpt(): void {
		$this->reset_seo_context();
		WpStubs::$is_singular = true;
		WpStubs::$is_product  = true;
		WpStubs::$excerpt     = 'توضیح مقاله‌ای صفحه.';

		$this->assertSame( 'توضیح مقاله‌ای صفحه.', \bamero_meta_description() );
	}

	public function test_meta_description_uses_term_description_on_archive(): void {
		$this->reset_seo_context();
		WpStubs::$is_tax                = true;
		WpStubs::$term_description_text = 'انواع رنگ ساختمانی و صنعتی.';
		WpStubs::$excerpt               = 'این متن نباید انتخاب شود.';

		$this->assertSame( 'انواع رنگ ساختمانی و صنعتی.', \bamero_meta_description() );
	}

	public function test_seo_head_emits_meta_og_twitter_and_jsonld(): void {
		$this->reset_seo_context();

		ob_start();
		WpStubs::fire_action( 'wp_head' );
		$output = (string) ob_get_clean();

		$this->assertStringContainsString( '<meta name="description"', $output );
		$this->assertStringContainsString( 'property="og:locale" content="fa_IR"', $output );
		$this->assertStringContainsString( 'property="og:type" content="website"', $output );
		$this->assertStringContainsString( '<meta name="twitter:card" content="summary">', $output );
		$this->assertStringContainsString( 'application/ld+json', $output );
		$this->assertStringContainsString( '"Organization"', $output );
		$this->assertStringContainsString( '"SearchAction"', $output );
		$this->assertStringContainsString( 'search_term_string', $output );
		$this->assertStringContainsString( 'property="og:image"', $output );
		$this->assertStringContainsString( 'assets/logo/og-image.png', $output );
	}

	public function test_seo_head_uses_product_og_type_on_product_views(): void {
		$this->reset_seo_context();
		WpStubs::$is_product                = true;
		WpStubs::$product_short_description = 'پوشرنگ براق.';

		ob_start();
		WpStubs::fire_action( 'wp_head' );
		$output = (string) ob_get_clean();

		$this->assertStringContainsString( 'property="og:type" content="product"', $output );
		// Organization identity stays constant even on product views.
		$this->assertStringContainsString( 'فروشگاه تخصصی رنگ، چسب، عایق', $output );
	}

	public function test_wp_head_preloads_only_the_three_vazir_weights_the_theme_uses(): void {
		$this->reset_seo_context();

		ob_start();
		WpStubs::fire_action( 'wp_head' );
		$output = (string) ob_get_clean();

		foreach ( array( 'Vazir.woff2', 'Vazir-Medium.woff2', 'Vazir-Bold.woff2' ) as $font ) {
			$this->assertStringContainsString(
				sprintf(
					'<link rel="preload" href="%s/assets/fonts/%s" as="font" type="font/woff2" crossorigin>',
					WpStubs::$template_directory_uri,
					$font
				),
				$output,
				"style.css renders weight {$font} but wp_head does not preload it; the text paints in the fallback face and reflows on swap."
			);
		}

		$this->assertSame(
			3,
			substr_count( $output, 'as="font"' ),
			'Exactly the three weights style.css uses may be preloaded; Thin/Light are unused and would add bytes no rule asks for.'
		);
	}

	public function test_restrict_users_endpoint_removes_routes_when_anonymous(): void {
		$this->reset_seo_context();

		$filtered = \bamero_restrict_users_endpoint(
			array(
				'/wp/v2/users'               => array(),
				'/wp/v2/users/(?P<id>[\d]+)' => array(),
				'/wp/v2/posts'               => array(),
			)
		);

		$this->assertArrayNotHasKey( '/wp/v2/users', $filtered );
		$this->assertArrayNotHasKey( '/wp/v2/users/(?P<id>[\d]+)', $filtered );
		$this->assertArrayHasKey( '/wp/v2/posts', $filtered );
	}

	public function test_restrict_users_endpoint_removes_routes_for_logged_in_without_capability(): void {
		$this->reset_seo_context();
		WpStubs::$logged_in = true;

		$filtered = \bamero_restrict_users_endpoint( array( '/wp/v2/users' => array() ) );

		$this->assertArrayNotHasKey( '/wp/v2/users', $filtered );
	}

	public function test_restrict_users_endpoint_keeps_routes_for_user_editors(): void {
		$this->reset_seo_context();
		WpStubs::$logged_in      = true;
		WpStubs::$can_edit_users = true;

		$filtered = \bamero_restrict_users_endpoint(
			array(
				'/wp/v2/users' => array(),
				'/wp/v2/posts' => array(),
			)
		);

		$this->assertArrayHasKey( '/wp/v2/users', $filtered );
		$this->assertArrayHasKey( '/wp/v2/posts', $filtered );
	}

	public function test_commerce_ux_filter_is_connected_and_asset_is_product_page_only(): void {
		WpStubs::$filter_callbacks['woocommerce_get_price_html'] = array();
		WpStubs::$is_product                                     = false;
		WpStubs::$registered_scripts                             = array();

		\bamero_register_commerce_ux();
		$price_callbacks = WpStubs::$filter_callbacks['woocommerce_get_price_html'];
		$this->assertNotEmpty( $price_callbacks );
		$this->assertContains( array( \Bamero\Commerce\StorefrontIntegration::class, 'append_unit_price_html' ), $price_callbacks );
		$this->assertContains( 'woocommerce_product_options_general_product_data', WpStubs::$actions );
		$this->assertContains( 'woocommerce_process_product_meta', WpStubs::$actions );
		$this->assertContains( 'woocommerce_after_add_to_cart_form', WpStubs::$actions );
		$this->assertContains(
			array( \Bamero\Commerce\StorefrontIntegration::class, 'render_product_fields' ),
			WpStubs::$action_callbacks['woocommerce_product_options_general_product_data']
		);

		$product    = new class() {
			public function get_id(): int {
				return 717;
			}

			public function get_price(): string {
				return '250000';
			}

			public function get_meta( string $key, bool $single ): string {
				return \Bamero\Commerce\StorefrontIntegration::META_PACKAGE_QUANTITY === $key ? '500' : 'ml';
			}
		};
		$price_html = WpStubs::apply_filter_with_args( 'woocommerce_get_price_html', '<span>۲۵۰٬۰۰۰</span>', $product );
		$this->assertStringContainsString( '۵۰۰٬۰۰۰', $price_html );
		$this->assertStringContainsString( 'لیتر', $price_html );

		\bamero_enqueue_commerce_ux_assets();
		$this->assertArrayNotHasKey( 'bamero-commerce-ux', WpStubs::$registered_scripts );

		WpStubs::$is_product = true;
		\bamero_enqueue_commerce_ux_assets();
		$this->assertArrayHasKey( 'bamero-commerce-ux', WpStubs::$registered_scripts );
	}

	public function test_coverage_markup_requires_valid_product_data_and_source(): void {
		global $product;
		$product = new class() {
			/** @return int */
			public function get_id(): int {
				return 71;
			}

			public function get_meta( string $key, bool $single ): string {
				$data = array(
					\Bamero\Commerce\StorefrontIntegration::META_COVERAGE_M2     => '10',
					\Bamero\Commerce\StorefrontIntegration::META_PACKAGE_QUANTITY => '4',
					\Bamero\Commerce\StorefrontIntegration::META_PACKAGE_UNIT     => 'l',
					\Bamero\Commerce\StorefrontIntegration::META_COVERAGE_SOURCE  => 'برگه فنی سازنده',
				);
				return $data[ $key ] ?? '';
			}
		};

		ob_start();
		\bamero_render_coverage_calculator();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'data-coverage="10"', $html );
		$this->assertStringContainsString( 'برگه فنی سازنده', $html );

		$product = null;
	}

	/**
	 * Input:    the theme's checkout login gate filters, as registered by functions.php
	 * Action:   read the registered callbacks back and invoke them
	 * Expected: registration is required, inline checkout registration is
	 *           disabled, and the guest-checkout message is the Persian
	 *           replacement. These are the two halves of the owner decision
	 *           that purchase is limited to logged-in customers.
	 */
	public function test_checkout_purchase_is_limited_to_logged_in_customers(): void {
		$required = WpStubs::$filter_callbacks['woocommerce_checkout_registration_required'][0] ?? null;
		$this->assertTrue(
			is_callable( $required ),
			'woocommerce_checkout_registration_required must be registered with a callable.'
		);
		$this->assertTrue(
			$required(),
			'woocommerce_checkout_registration_required must force registration (login) to be required.'
		);

		$enabled = WpStubs::$filter_callbacks['woocommerce_checkout_registration_enabled'][0] ?? null;
		$this->assertTrue(
			is_callable( $enabled ),
			'woocommerce_checkout_registration_enabled must be registered with a callable.'
		);
		$this->assertFalse(
			$enabled(),
			'woocommerce_checkout_registration_enabled must force inline checkout registration off.'
		);

		$message = WpStubs::$filter_callbacks['woocommerce_checkout_must_be_logged_in_message'][0] ?? null;
		$this->assertTrue(
			is_callable( $message ),
			'woocommerce_checkout_must_be_logged_in_message must be registered with a callable.'
		);
		$this->assertStringContainsString(
			'وارد شوید',
			(string) $message(),
			'The guest-checkout message must be the Persian replacement.'
		);
	}
}
