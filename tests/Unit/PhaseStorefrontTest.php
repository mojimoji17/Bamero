<?php
/**
 * Phase 2 storefront structural tests.
 *
 * Verifies that every deliverable template and template part exists and
 * carries the expected block structure — without requiring a WordPress
 * runtime. All assertions are against static file content.
 *
 * No executable code, no authentication logic, no new PHP production
 * classes. These tests read .html files only.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class PhaseStorefrontTest extends TestCase {

	private const THEME = 'wp-content/themes/bamero';

	private static string $root = '';

	protected function setUp(): void {
		self::$root = dirname( __DIR__, 2 );
	}

	private static function path( string $relative ): string {
		return self::$root . '/' . $relative;
	}

	private static function tpl( string $name ): string {
		return (string) file_get_contents(
			self::path( self::THEME . '/templates/' . $name )
		);
	}

	private static function part( string $name ): string {
		return (string) file_get_contents(
			self::path( self::THEME . '/parts/' . $name )
		);
	}

	// -------------------------------------------------------------------------
	// T-P2-01  front-page exists and carries required structure
	// -------------------------------------------------------------------------
	public function test_front_page_template_exists_and_has_required_blocks(): void {
		$file = self::path( self::THEME . '/templates/front-page.html' );

		$this->assertFileExists(
			$file,
			'front-page.html must exist so WordPress uses it as the site front page instead of index.html.'
		);

		$content = (string) file_get_contents( $file );

		$this->assertStringContainsString(
			'wp:woocommerce/product-collection',
			$content,
			'front-page.html must contain at least one product-collection block to surface real products.'
		);

		$this->assertStringContainsString(
			'wp:template-part',
			$content,
			'front-page.html must reference header and footer template parts.'
		);

		$this->assertStringNotContainsString(
			'TODO',
			$content,
			'front-page.html must not contain TODO placeholders (rule R-03).'
		);
	}

	// -------------------------------------------------------------------------
	// T-P2-02  archive-product has filter sidebar
	// -------------------------------------------------------------------------
	public function test_archive_product_template_has_filter_sidebar(): void {
		$content = self::tpl( 'archive-product.html' );

		$this->assertStringContainsString(
			'woocommerce/product-filters',
			$content,
			'archive-product.html must include the product-filters block (native WooCommerce filter system).'
		);

		$this->assertStringContainsString(
			'woocommerce/product-filter-price',
			$content,
			'archive-product.html must include a price filter.'
		);

		$this->assertStringContainsString(
			'woocommerce/product-filter-active',
			$content,
			'archive-product.html must include the active-filters (clear) block.'
		);

		$this->assertStringContainsString(
			'"perPage":12',
			$content,
			'archive-product.html must keep perPage:12.'
		);
	}

	// -------------------------------------------------------------------------
	// T-P2-03  product-search-results has filter sidebar
	// -------------------------------------------------------------------------
	public function test_product_search_results_template_has_filter_sidebar(): void {
		$content = self::tpl( 'product-search-results.html' );

		$this->assertStringContainsString(
			'woocommerce/product-filters',
			$content,
			'product-search-results.html must include the product-filters block.'
		);

		$this->assertStringContainsString(
			'"type":"search"',
			$content,
			'product-search-results.html must use query-title type:search.'
		);
	}

	// -------------------------------------------------------------------------
	// T-P2-04  page-cart renders configured WooCommerce page content
	// -------------------------------------------------------------------------
	public function test_page_cart_renders_configured_page_content(): void {
		$content = self::tpl( 'page-cart.html' );

		$this->assertStringContainsString(
			'wp:post-content',
			$content,
			'page-cart.html must render the page content configured in WooCommerce.'
		);

		$this->assertStringContainsString(
			'woocommerce/page-content-wrapper',
			$content,
			'page-cart.html must retain the page-content-wrapper block so WooCommerce registers the cart page correctly.'
		);
	}

	// -------------------------------------------------------------------------
	// T-P2-05  page-checkout renders configured WooCommerce page content
	// -------------------------------------------------------------------------
	public function test_page_checkout_renders_configured_page_content(): void {
		$content = self::tpl( 'page-checkout.html' );

		$this->assertStringContainsString(
			'wp:post-content',
			$content,
			'page-checkout.html must render the page content configured in WooCommerce.'
		);

		$this->assertStringContainsString(
			'woocommerce/page-content-wrapper',
			$content,
			'page-checkout.html must retain the page-content-wrapper block.'
		);
	}

	// -------------------------------------------------------------------------
	// T-P2-06  page-my-account template exists
	// -------------------------------------------------------------------------
	public function test_page_my_account_template_exists(): void {
		$file = self::path( self::THEME . '/templates/page-my-account.html' );

		$this->assertFileExists(
			$file,
			'page-my-account.html must exist so customers have a styled account page.'
		);

		$content = (string) file_get_contents( $file );

		$this->assertStringContainsString(
			'woocommerce/page-content-wrapper',
			$content,
			'page-my-account.html must include page-content-wrapper.'
		);

		$this->assertStringContainsString(
			'wp:post-content',
			$content,
			'page-my-account.html must render the configured WooCommerce account form and endpoints.'
		);
	}

	// -------------------------------------------------------------------------
	// T-P2-07  header carries product search block
	// -------------------------------------------------------------------------
	public function test_header_contains_product_search_block(): void {
		$content = self::part( 'header.html' );

		$this->assertStringContainsString(
			'wp:search',
			$content,
			'header.html must contain a wp:search block so customers can search products from every page.'
		);

		$this->assertStringContainsString(
			'post_type":"product"',
			$content,
			'The search block in header.html must target the product post type.'
		);
	}

	// -------------------------------------------------------------------------
	// T-P2-08  no English UI strings in phase-2 templates
	// -------------------------------------------------------------------------
	public function test_phase2_templates_contain_no_raw_english_ui_prefixes(): void {
		$templates = array(
			'front-page.html',
			'archive-product.html',
			'product-search-results.html',
			'page-cart.html',
			'page-checkout.html',
			'page-my-account.html',
		);

		$forbidden = array( 'Category: ', 'Tags: ', 'Add to cart', 'View cart', 'Proceed to checkout' );

		foreach ( $templates as $template ) {
			$content = self::tpl( $template );
			foreach ( $forbidden as $string ) {
				$this->assertStringNotContainsString(
					$string,
					$content,
					sprintf(
						'%s must not contain the English UI string "%s". Use the Persian equivalent or let WooCommerce translate it.',
						$template,
						$string
					)
				);
			}
		}
	}

	/**
	 * Mobile catalogue filters must remain reachable without a hidden desktop-only sidebar.
	 */
	public function test_mobile_product_filters_are_not_hidden(): void {
		$css = (string) file_get_contents( self::path( self::THEME . '/style.css' ) );

		$this->assertDoesNotMatchRegularExpression(
			'/\.bamero-filter-sidebar\\s*\\{\\s*display:\\s*none\\s*;/',
			$css,
			'Product filters must remain available on mobile viewports.'
		);
	}

}
