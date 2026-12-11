<?php
/**
 * Guards the Bamero storefront design system (M1/M2).
 *
 * These tests verify what can be proven without a staging WordPress runtime:
 * the approved palette is encoded in theme.json, text/button colour pairs meet
 * WCAG contrast thresholds, Persian RTL typography remains self-hosted, and
 * the storefront shell carries the required brand/navigation/footer structure.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ThemeDesignSystemTest extends TestCase {

	private const THEME = 'wp-content/themes/bamero';

	private static string $root = '';

	protected function setUp(): void {
		self::$root = dirname( __DIR__, 2 );
	}

	private static function path( string $relative ): string {
		return self::$root . '/' . $relative;
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function theme_json(): array {
		$decoded = json_decode(
			(string) file_get_contents( self::path( self::THEME . '/theme.json' ) ),
			true,
			512,
			JSON_THROW_ON_ERROR
		);

		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * @return array<string, string>
	 */
	private static function palette(): array {
		$palette = array();

		foreach ( self::theme_json()['settings']['color']['palette'] ?? array() as $entry ) {
			if ( is_array( $entry ) && isset( $entry['slug'], $entry['color'] ) ) {
				$palette[ (string) $entry['slug'] ] = strtolower( (string) $entry['color'] );
			}
		}

		return $palette;
	}

	/**
	 * @return array{0: int, 1: int, 2: int}
	 */
	private static function rgb( string $hex ): array {
		$hex = ltrim( $hex, '#' );

		return array(
			hexdec( substr( $hex, 0, 2 ) ),
			hexdec( substr( $hex, 2, 2 ) ),
			hexdec( substr( $hex, 4, 2 ) ),
		);
	}

	private static function channel( int $value ): float {
		$linear = $value / 255;

		return $linear <= 0.03928 ? $linear / 12.92 : ( ( $linear + 0.055 ) / 1.055 ) ** 2.4;
	}

	private static function luminance( string $hex ): float {
		[ $red, $green, $blue ] = self::rgb( $hex );

		return ( 0.2126 * self::channel( $red ) ) + ( 0.7152 * self::channel( $green ) ) + ( 0.0722 * self::channel( $blue ) );
	}

	private static function contrast_ratio( string $foreground, string $background ): float {
		$fg = self::luminance( $foreground );
		$bg = self::luminance( $background );

		$lighter = max( $fg, $bg );
		$darker  = min( $fg, $bg );

		return ( $lighter + 0.05 ) / ( $darker + 0.05 );
	}

	public function test_approved_brand_palette_is_encoded_in_theme_json(): void {
		$this->assertSame(
			array(
				'base'     => '#ffffff',
				'surface'  => '#f4f1ec',
				'contrast' => '#1a1f26',
				'primary'  => '#143a52',
				'accent'   => '#ba551c',
				'success'  => '#1e7a4c',
				'error'    => '#b42318',
			),
			self::palette(),
			'M1 palette is owner-approved; accent was darkened under the 2026-12-11 execution directive because white-on-accent failed WCAG AA (4.30 < 4.5). Any further change requires new approval.'
		);
	}

	public function test_text_colour_pairs_meet_wcag_aa_contrast(): void {
		$palette = self::palette();

		$pairs = array(
			'contrast text on base' => array( $palette['contrast'], $palette['base'] ),
			'primary button text'   => array( $palette['base'], $palette['primary'] ),
			'accent button text'    => array( $palette['base'], $palette['accent'] ),
			'success text on base'  => array( $palette['success'], $palette['base'] ),
			'error text on base'    => array( $palette['error'], $palette['base'] ),
		);

		foreach ( $pairs as $label => [ $foreground, $background ] ) {
			$this->assertGreaterThanOrEqual(
				4.5,
				self::contrast_ratio( $foreground, $background ),
				"$label must meet WCAG AA contrast for normal text."
			);
		}
	}

	public function test_accent_focus_indicator_meets_non_text_contrast(): void {
		$palette = self::palette();

		$this->assertGreaterThanOrEqual(
			3.0,
			self::contrast_ratio( $palette['accent'], $palette['base'] ),
			'Accent is used as a focus indicator, so it must meet WCAG non-text contrast against the base surface.'
		);
	}

	public function test_theme_json_keeps_native_persian_typography_controls(): void {
		$typography = self::theme_json()['settings']['typography'] ?? array();

		$this->assertSame( true, $typography['fluid'] ?? null, 'Persian storefront typography must use fluid sizing for mobile and desktop.' );
		$this->assertNotEmpty( $typography['fontSizes'] ?? array(), 'theme.json must declare named fluid font sizes.' );

		$families = $typography['fontFamilies'] ?? array();
		$this->assertIsArray( $families );

		$stack = $families[0]['fontFamily'] ?? '';
		$this->assertIsString( $stack );
		$this->assertStringStartsWith( 'Vazirmatn,', $stack, 'The Persian storefront font stack must start with bundled Vazirmatn.' );
	}

	public function test_header_contains_brand_mark_storefront_cta_and_cart(): void {
		$header = (string) file_get_contents( self::path( self::THEME . '/parts/header.html' ) );

		$this->assertStringContainsString( 'bamero-brand-mark', $header, 'Header must include the vector Bamero brand mark.' );
		$this->assertStringContainsString( 'aria-label="بامرو، صفحه اصلی"', $header, 'Brand link must have a Persian accessible label.' );
		$this->assertStringContainsString( 'wp:woocommerce/mini-cart', $header, 'Header must expose the WooCommerce mini cart.' );
		$this->assertStringContainsString( 'مشاهده محصولات', $header, 'Header must include a direct product discovery CTA.' );
		$this->assertStringNotContainsString( 'Screenshot_', $header, 'The header must not embed a lossy gallery screenshot as the logo.' );
	}

	public function test_footer_is_complete_without_dead_placeholder_destinations(): void {
		$footer = (string) file_get_contents( self::path( self::THEME . '/parts/footer.html' ) );

		foreach ( array( 'خرید', 'خدمات فروشگاه', 'درباره بامرو', 'سبد خرید', 'تسویه حساب', 'حساب کاربری' ) as $text ) {
			$this->assertStringContainsString( $text, $footer, "Footer is missing required Persian storefront text: $text" );
		}

		foreach ( array( '/shipping/', '/returns/', '/contact/' ) as $unknown_path ) {
			$this->assertStringNotContainsString(
				$unknown_path,
				$footer,
				"Footer must not link to $unknown_path until that customer-facing page demonstrably exists."
			);
		}
	}

	public function test_visual_polish_layer_preserves_rtl_and_reduced_motion_preferences(): void {
		$css = (string) file_get_contents( self::path( self::THEME . '/style.css' ) );

		$this->assertStringContainsString( 'BAMERO UX polish layer', $css );
		$this->assertStringContainsString( 'direction: rtl;', $css );
		$this->assertStringContainsString( '@media (prefers-reduced-motion: reduce)', $css );
		$this->assertStringContainsString( 'scroll-behavior: auto !important;', $css );
	}

	public function test_visual_polish_layer_covers_existing_commerce_surfaces_responsively(): void {
		$css = (string) file_get_contents( self::path( self::THEME . '/style.css' ) );

		foreach (
			array(
				'.bamero-product-card',
				'.wc-block-cart__sidebar',
				'.wc-block-checkout__sidebar',
				'.woocommerce-account .woocommerce-MyAccount-navigation',
				'.wc-block-components-notice-banner',
				'@media (max-width: 781px)',
				'@media (max-width: 480px)',
			) as $required_rule
		) {
			$this->assertStringContainsString( $required_rule, $css, "Visual polish layer is missing $required_rule." );
		}
	}
}
