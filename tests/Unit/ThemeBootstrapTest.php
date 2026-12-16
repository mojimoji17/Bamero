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
	 */
	public function test_child_enqueues_after_the_parent_so_its_overrides_win(): void {
		$this->assertSame(
			array( 'bamero_enqueue_styles', 'bamero_child_enqueue_styles' ),
			WpStubs::$action_callbacks['wp_enqueue_scripts'] ?? array(),
			'wp_enqueue_scripts must hold exactly the parent handler then the child handler, in that registration order.'
		);

		$this->assertSame(
			array( 10, 20 ),
			WpStubs::$action_priorities['wp_enqueue_scripts'] ?? array(),
			'The parent must be priority 10 and the child priority 20: WordPress fires lower priorities first, and the child stylesheet has to come second in the cascade.'
		);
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
}
