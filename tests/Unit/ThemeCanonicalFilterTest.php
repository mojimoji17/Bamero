<?php
/**
 * Behaviour of the Shop canonical fallback on Rank Math's official filter.
 *
 * Rank Math owns the canonical URL; the theme only fills the one view Rank
 * Math free computes no canonical for (the WooCommerce Shop archive), through
 * the official `rank_math/frontend/canonical` filter. A wrong implementation
 * prints a canonical from the theme, removes Rank Math hooks, or collapses a
 * paginated Shop onto page 1 - each silently misdirects crawlers on a live
 * store.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Tests\Support\WpStubs;
use PHPUnit\Framework\TestCase;

final class ThemeCanonicalFilterTest extends TestCase {

	private const THEME_FUNCTIONS = 'wp-content/themes/bamero/functions.php';

	/**
	 * The entrypoint declares global functions, so it is loaded once for the
	 * process (ThemeBootstrapTest::setUpBeforeClass does the require first
	 * when the suite runs alphabetically; require_once makes the order safe
	 * either way).
	 */
	public static function setUpBeforeClass(): void {
		defined( 'ABSPATH' ) || define( 'ABSPATH', '/tmp/wordpress/' );

		require_once dirname( __DIR__, 2 ) . '/' . self::THEME_FUNCTIONS;
	}

	/**
	 * Deliberately NOT WpStubs::reset(): only the statics this class reads are
	 * (re)set, so nothing captured by another class's load-time registrations
	 * is disturbed.
	 */
	protected function setUp(): void {
		WpStubs::$is_shop                    = false;
		WpStubs::$shop_permalink             = 'https://store.test/shop/';
		WpStubs::$wc_page_permalink_requests = array();
		WpStubs::$query_vars                 = array();
		WpStubs::$pagenum_link               = 'https://store.test/shop/page/2/';
		WpStubs::$pagenum_link_requests      = array();
	}

	/**
	 * A canonical Rank Math already computed must pass through untouched -
	 * home, single products, product categories and regular pages all rely on
	 * this to keep Rank Math as the single canonical owner.
	 */
	public function test_a_rank_math_canonical_is_never_overridden(): void {
		$given = 'https://store.test/product/paint/';

		$this->assertSame( $given, bamero_rank_math_canonical( $given ) );
		$this->assertSame( array(), WpStubs::$wc_page_permalink_requests, 'wc_get_page_permalink() must not run when Rank Math already has a canonical.' );
	}

	/**
	 * An empty canonical on any view that is not the Shop archive stays
	 * Rank Math's decision - the theme must not invent URLs elsewhere.
	 */
	public function test_empty_canonical_off_the_shop_is_left_to_rank_math(): void {
		$this->assertSame( false, bamero_rank_math_canonical( false ) );
		$this->assertSame( array(), WpStubs::$wc_page_permalink_requests );
	}

	/**
	 * The one gap this fills: on the Shop archive, the canonical comes from
	 * WooCommerce's own API for the Shop page.
	 */
	public function test_empty_canonical_on_the_shop_returns_the_shop_permalink(): void {
		WpStubs::$is_shop = true;

		$this->assertSame( 'https://store.test/shop/', bamero_rank_math_canonical( false ) );
		$this->assertSame( array( 'shop' ), WpStubs::$wc_page_permalink_requests, 'The Shop URL must come from wc_get_page_permalink( \'shop\' ).' );
	}

	/**
	 * With no Shop page configured there is no permalink to offer; Rank
	 * Math's (empty) value must survive instead of a half-invented URL.
	 */
	public function test_an_unconfigured_shop_page_is_left_to_rank_math(): void {
		WpStubs::$is_shop        = true;
		WpStubs::$shop_permalink = '';

		$this->assertSame( false, bamero_rank_math_canonical( false ) );
	}

	/**
	 * Pagination must not break: a paginated Shop canonicals to its own
	 * page, never back to page 1.
	 */
	public function test_a_paginated_shop_stays_canonical_to_its_own_page(): void {
		WpStubs::$is_shop             = true;
		WpStubs::$query_vars['paged'] = 2;
		WpStubs::$pagenum_link        = 'https://store.test/shop/page/2/';

		$this->assertSame( 'https://store.test/shop/page/2/', bamero_rank_math_canonical( false ) );
		$this->assertSame( array( 2 ), WpStubs::$pagenum_link_requests, 'A paginated Shop must canonical to its own page, not to page 1.' );
	}

	/**
	 * The wiring contract: the fallback rides the official filter tag and
	 * the theme never prints a canonical link itself (the earlier template
	 * attempts did exactly that and produced a wrong product URL on Shop).
	 */
	public function test_the_theme_registers_the_official_filter_and_prints_no_canonical_itself(): void {
		$source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/' . self::THEME_FUNCTIONS );

		$this->assertStringContainsString(
			"add_filter( 'rank_math/frontend/canonical', 'bamero_rank_math_canonical' )",
			$source,
			'The Shop canonical must ride Rank Math\'s official filter, nothing else.'
		);
		$this->assertStringNotContainsString(
			'<link rel="canonical"',
			$source,
			'The theme must not print a canonical link; Rank Math is the single canonical owner.'
		);
	}
}
