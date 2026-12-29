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
			(int) hexdec( substr( $hex, 0, 2 ) ),
			(int) hexdec( substr( $hex, 2, 2 ) ),
			(int) hexdec( substr( $hex, 4, 2 ) ),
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
				'base'      => '#ffffff',
				'surface'   => '#f3f5f7',
				'contrast'  => '#202832',
				'primary'   => '#245b8a',
				'secondary' => '#6d9bb8',
				'accent'    => '#c9ae78',
				'success'   => '#1e7a4c',
				'error'     => '#b42318',
			),
			self::palette(),
			'Approved 2026-12-17 palette: royal blue (#245B8A), soft blue (#6D9BB8), champagne gold (#C9AE78), white (#FFFFFF), light gray (#F3F5F7), charcoal (#202832).'
		);
	}

	public function test_text_colour_pairs_meet_wcag_aa_contrast(): void {
		$palette = self::palette();

		$pairs = array(
			'contrast text on base'    => array( $palette['contrast'], $palette['base'] ),
			'contrast text on surface' => array( $palette['contrast'], $palette['surface'] ),
			'primary button text'      => array( $palette['base'], $palette['primary'] ),
			'accent badge text'        => array( $palette['contrast'], $palette['accent'] ),
			'success text on base'     => array( $palette['success'], $palette['base'] ),
			'error text on base'       => array( $palette['error'], $palette['base'] ),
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
			self::contrast_ratio( $palette['primary'], $palette['base'] ),
			'Primary is used as a focus indicator, so it must meet WCAG non-text contrast against the base surface.'
		);
	}

	public function test_focus_visible_outline_uses_primary_and_not_accent(): void {
		$css = file_get_contents( dirname( __DIR__, 2 ) . '/wp-content/themes/bamero/style.css' );
		$this->assertIsString( $css );
		$matched = preg_match_all( '/[^{}]*:focus-visible\s*\{([^}]*)\}/s', $css, $matches );
		$this->assertGreaterThan( 0, $matched, 'Expected at least one :focus-visible rule block in style.css.' );

		$focus_blocks = implode( "\n", $matches[1] );
		$this->assertStringContainsString(
			'outline: 3px solid var(--wp--preset--color--primary)',
			$focus_blocks,
			':focus-visible outline must use primary (#245B8A, 7.15:1 on white).'
		);
		$this->assertStringNotContainsString(
			'var(--wp--preset--color--accent)',
			$focus_blocks,
			':focus-visible rules must not use accent (#C9AE78, 2.14:1 on white).'
		);
	}

	public function test_theme_does_not_use_navy_or_accent_for_text(): void {
		$css = strtolower( (string) file_get_contents( self::path( self::THEME . '/style.css' ) ) );
		$this->assertStringNotContainsString( '#0f2f44', $css, 'Navy is excluded from the approved palette.' );
		$this->assertDoesNotMatchRegularExpression(
			'/color\s*:\s*#?c9ae78\b/',
			$css,
			'Champagne gold must not be used as text; its contrast on white is below WCAG AA.'
		);
	}

	/**
	 * Parse #rrggbb or rgba(r, g, b, a) into separate channels plus alpha.
	 *
	 * @return array{r: int, g: int, b: int, a: float}
	 */
	private static function parse_colour( string $value ): array {
		$value = trim( $value );

		if ( str_starts_with( $value, '#' ) ) {
			[ $red, $green, $blue ] = self::rgb( $value );

			return array(
				'r' => $red,
				'g' => $green,
				'b' => $blue,
				'a' => 1.0,
			);
		}

		if ( preg_match( '/^rgba?\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)\s*(?:,\s*([\d.]+)\s*)?\)$/', $value, $matches ) ) {
			return array(
				'r' => (int) round( (float) $matches[1] ),
				'g' => (int) round( (float) $matches[2] ),
				'b' => (int) round( (float) $matches[3] ),
				'a' => isset( $matches[4] ) ? (float) $matches[4] : 1.0,
			);
		}

		throw new \InvalidArgumentException( "Unsupported colour literal: $value" );
	}

	/**
	 * Flatten a possibly translucent foreground onto an opaque hex surface.
	 */
	private static function composite( string $foreground, string $background ): string {
		$fg    = self::parse_colour( $foreground );
		$bg    = self::rgb( $background );
		$alpha = $fg['a'];

		return sprintf(
			'#%02x%02x%02x',
			(int) round( ( $fg['r'] * $alpha ) + ( $bg[0] * ( 1 - $alpha ) ) ),
			(int) round( ( $fg['g'] * $alpha ) + ( $bg[1] * ( 1 - $alpha ) ) ),
			(int) round( ( $fg['b'] * $alpha ) + ( $bg[2] * ( 1 - $alpha ) ) )
		);
	}

	/**
	 * WCAG 2.2 SC 1.4.11 requires a 3:1 boundary for anything that identifies a
	 * control. Two surfaces carry control borders in this theme: the neutral
	 * `base` page and the warm `surface` sidebar. Both must be satisfied.
	 */
	public function test_control_borders_meet_wcag_non_text_contrast(): void {
		$css     = (string) file_get_contents( self::path( self::THEME . '/style.css' ) );
		$palette = self::palette();

		preg_match( '/--bamero-border-strong:\s*([^;]+);/', $css, $token_match );
		$token = trim( (string) ( $token_match[1] ?? '' ) );

		preg_match(
			'/\.bamero-product-search \.wp-block-search__inside-wrapper\s*\{([^}]*)\}/',
			$css,
			$search_match
		);
		preg_match( '/border:\s*1px solid ([^;]+);/', (string) ( $search_match[1] ?? '' ), $border_match );
		$search = trim( (string) ( $border_match[1] ?? '' ) );

		$this->assertNotSame( '', $token, 'style.css must declare --bamero-border-strong.' );
		$this->assertNotSame( '', $search, 'The product search wrapper must declare its own boundary colour.' );

		$boundaries = array(
			'token --bamero-border-strong (inputs, select, textarea)' => $token,
			'.bamero-product-search .wp-block-search__inside-wrapper'   => $search,
		);

		foreach ( array( 'base', 'surface' ) as $slug ) {
			$surface = $palette[ $slug ];

			foreach ( $boundaries as $label => $literal ) {
				$composite = self::composite( $literal, $surface );
				$ratio     = self::contrast_ratio( $composite, $surface );

				$this->assertGreaterThanOrEqual(
					3.0,
					$ratio,
					sprintf(
						'%s is %s composited over %s = %.2f:1; WCAG 2.2 SC 1.4.11 needs 3:1 to identify a control boundary.',
						$label,
						$composite,
						$surface,
						$ratio
					)
				);
			}
		}
	}

	/**
	 * WCAG 2.2 SC 1.4.11 covers only the visual information *required* to
	 * identify a component. The header CTA keeps a 1px rgba(255,255,255,0.18)
	 * inner highlight that composites to 1.72:1 on the primary fill, but that
	 * border is decorative: the button is already identified by its primary
	 * fill against the near-white header, plus its pill radius and drop shadow.
	 * This test pins that exemption to a measured number so a future palette
	 * change cannot silently invalidate the reasoning.
	 */
	public function test_header_cta_fill_identifies_the_control_without_its_border(): void {
		$palette = self::palette();
		$css     = (string) file_get_contents( self::path( self::THEME . '/style.css' ) );

		$this->assertMatchesRegularExpression(
			'/\.bamero-header-cta \.wp-block-button__link\s*\{[^}]*background:\s*var\(--wp--preset--color--primary\)/s',
			$css,
			'The header CTA must keep the primary fill, which is what identifies it as a control.'
		);

		$this->assertGreaterThanOrEqual(
			3.0,
			self::contrast_ratio( $palette['primary'], $palette['base'] ),
			'Header CTA fill must clear 3:1 against the header surface so SC 1.4.11 is met by the fill rather than the decorative border.'
		);

		$this->assertStringContainsString(
			'border: 1px solid rgba(255, 255, 255, 0.18)',
			$css,
			'The CTA inner highlight is decorative and intentionally left below 3:1; if it changes, re-run the storefront audit before merging.'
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
		// The owner supplied vazir-font-v16.1.0.zip and asked for it to be
		// loaded, replacing the previously bundled Vazirmatn fork. The stack
		// must name the family that the bundled @font-face actually registers.
		$this->assertStringStartsWith( 'Vazir,', $stack, 'The Persian storefront font stack must start with the owner-supplied bundled Vazir.' );
		$this->assertCount( 1, $families, 'Only the licensed Vazir family may be bundled; the IranSharp font had an unresolved licence placeholder.' );
		$this->assertStringContainsString(
			'font-family: Vazir, Tahoma, system-ui, -apple-system, sans-serif;',
			(string) file_get_contents( self::path( self::THEME . '/style.css' ) ),
			'style.css must request the same licensed Vazir stack as theme.json.'
		);
	}

	/**
	 * vazir-font-v16.1.0 contains static 100/300/400/500/700 faces only.
	 * Design CSS asking for 600/650/750/800/850 would make browsers pick a
	 * neighbouring file or synthesize a bold, defeating the supplied font.
	 */
	public function test_design_css_uses_only_weights_bundled_by_vazir(): void {
		$css = (string) file_get_contents( self::path( self::THEME . '/style.css' ) );

		preg_match_all( '/font-weight:\s*([0-9]+)/', $css, $matches );

		$this->assertNotEmpty( $matches[1], 'style.css must declare font weights.' );

		foreach ( array_unique( $matches[1] ) as $weight ) {
			$this->assertContains(
				$weight,
				array( '100', '300', '400', '500', '700' ),
				"style.css requests font-weight $weight, but vazir-font-v16.1.0 only ships 100/300/400/500/700."
			);
		}

		$this->assertStringNotContainsString(
			'Vazirmatn',
			$css,
			'style.css must not keep the replaced Vazirmatn family in its font stacks.'
		);
		$this->assertStringNotContainsString(
			'IranSharp',
			$css,
			'style.css must not keep the removed IranSharp family (placeholder licence) in its font stacks.'
		);
	}

	public function test_header_contains_brand_mark_storefront_cta_and_cart(): void {
		$header = (string) file_get_contents( self::path( self::THEME . '/parts/header.html' ) );

		$this->assertStringContainsString( 'wp:site-logo', $header, 'Header must render the uploaded Bamero site logo via the site-logo block.' );
		$this->assertStringContainsString( 'bamero-brand-mark', $header, 'Site logo must carry the brand-mark sizing class.' );
		$this->assertStringContainsString( 'bamero-brand-text', $header, 'Brand lockup must keep the Persian site-title text as its accessible name.' );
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

		$this->assertStringContainsString( 'aria-label="تماس تلفنی: ۰۹۱۳ ۴۲۹ ۲۳۲۹"', $footer, 'The phone link accessible name must contain its visible phone number (WCAG 2.5.3).' );
		$this->assertStringNotContainsString( '<iframe', $footer, 'The footer must not embed the third-party Google Maps iframe (third-party cookies).' );
		$this->assertStringNotContainsString( 'output=embed', $footer, 'The footer must link to the map instead of embedding it.' );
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

	/**
	 * Regression guards for the mobile header, product gallery and content
	 * button defects found by the live viewport audit.
	 */
	public function test_mobile_header_gallery_and_content_button_fixes_stay_in_place(): void {
		$css = (string) file_get_contents( self::path( self::THEME . '/style.css' ) );

		$this->assertMatchesRegularExpression(
			'/@media \(max-width: 1199px\)\s*\{[\s\S]*?\.bamero-header-cta\s*\{[^}]*display:\s*none\s*!important/s',
			$css,
			'The header CTA must be hidden below 1200px with enough precedence to beat layout utilities.'
		);

		$this->assertMatchesRegularExpression(
			'/\.woocommerce-product-gallery \.zoomImg\s*\{[^}]*display:\s*none\s*!important/s',
			$css,
			'The broken WooCommerce zoom overlay must stay hidden so the PDP photo is never covered by a blank layer.'
		);

		$this->assertStringContainsString(
			'main .wp-block-post-content a:where(:not(.wp-block-button__link, .wp-element-button, .wc-block-components-button))',
			$css,
			'Content link colours must not override the global button fill and text colour.'
		);

		$this->assertStringContainsString(
			'.wp-block-woocommerce-empty-cart-block .wc-block-grid.has-4-columns .wc-block-grid__products',
			$css,
			'The empty-cart product list must stay styled as a compact responsive card grid.'
		);

		$this->assertMatchesRegularExpression(
			'/\.woocommerce-cart \.bamero-header-actions \.wp-block-woocommerce-mini-cart,\s*\.woocommerce-checkout \.bamero-header-actions \.wp-block-woocommerce-mini-cart\s*\{\s*display:\s*none;/s',
			$css,
			"The Mini Cart's hidden core placeholder must not reserve space on cart and checkout pages."
		);

		$this->assertStringContainsString(
			'.bamero-header-inner > .wp-block-woocommerce-customer-account',
			$css,
			'The hooked customer-account block must stay aligned and styled inside the header.'
		);
	}

	/**
	 * Single-design-system contract: storefront markup must not carry inline
	 * style attributes. Inline flex-basis/colour values bypass theme.json and
	 * style.css tokens and were the original source of the 16 inline styles
	 * (24%/76% columns, 54% PDP column, 8 swatch hex colours, spacing presets).
	 */
	public function test_templates_parts_and_patterns_have_no_inline_style_attributes(): void {
		$files = array_merge(
			(array) glob( self::path( self::THEME . '/templates/*.html' ) ),
			(array) glob( self::path( self::THEME . '/parts/*.html' ) ),
			(array) glob( self::path( self::THEME . '/patterns/*.php' ) )
		);

		$this->assertNotEmpty( $files, 'No templates, parts or patterns were found to inspect.' );

		// The WooCommerce product-image block serializes a fixed aspect ratio
		// through a `dimensions` attribute; it renders as a wrapper class, not
		// an inline style, and is the only allowed style object in markup.
		$allowed_style_object = '"style":{"dimensions":{"aspectRatio":"1"}}';

		foreach ( $files as $file ) {
			$contents = (string) file_get_contents( $file );
			$relative = str_replace( self::$root . '/', '', $file );

			$this->assertDoesNotMatchRegularExpression(
				'/\sstyle\s*=/',
				$contents,
				"$relative must not carry an inline style attribute; use a class styled from style.css tokens."
			);
			$this->assertDoesNotMatchRegularExpression(
				'/"style"\s*:/',
				str_replace( $allowed_style_object, '', $contents ),
				"$relative must not carry a block-attribute style object; use a class styled from style.css tokens."
			);
			$this->assertDoesNotMatchRegularExpression(
				'/#[0-9a-fA-F]{3,8}\b/',
				$contents,
				"$relative must not embed raw hex colours in block attributes; reference palette slugs or classes styled from style.css tokens."
			);
		}
	}

	/**
	 * The header mini-cart block carried raw hex colours in its priceColor and
	 * iconColor block attributes (#202832 / #245B8A). WordPress serialises them
	 * into inline style/fill output, bypassing the single token source. The
	 * block attributes are now palette-free and style.css paints the amount and
	 * icon from the same palette tokens the attributes used.
	 */
	public function test_header_mini_cart_uses_tokens_instead_of_hex_block_attributes(): void {
		$header = (string) file_get_contents( self::path( self::THEME . '/parts/header.html' ) );

		$this->assertStringContainsString(
			'<!-- wp:woocommerce/mini-cart {"miniCartIcon":"bag","hasHiddenPrice":false} /-->',
			$header,
			'The header mini-cart must keep its icon/price visibility options without hex colour attributes.'
		);
		$this->assertStringNotContainsString( 'priceColor', $header, 'Mini-cart priceColor must not carry a raw hex block attribute.' );
		$this->assertStringNotContainsString( 'iconColor', $header, 'Mini-cart iconColor must not carry a raw hex block attribute.' );

		$css = (string) file_get_contents( self::path( self::THEME . '/style.css' ) );

		$this->assertMatchesRegularExpression(
			'/\.wp-block-woocommerce-mini-cart \.wc-block-mini-cart__amount\s*\{\s*color:\s*var\(--wp--preset--color--contrast\);/s',
			$css,
			'Mini-cart amount must keep the contrast token colour through style.css.'
		);
		$this->assertMatchesRegularExpression(
			'/\.wp-block-woocommerce-mini-cart \.wc-block-mini-cart__icon path\s*\{\s*fill:\s*var\(--wp--preset--color--primary\);/s',
			$css,
			'Mini-cart icon must keep the primary token fill through style.css.'
		);
	}

	/**
	 * style.css carried `Version: 0.7.0` while already shipping the 0.8.0
	 * luxury layer and subsequent fixes. WordPress enqueues the stylesheet with
	 * that header version, so `?ver=0.7.0` never changed across deployments and
	 * the package workflow produced bamero-0.7.0.zip for newer CSS.
	 */
	public function test_theme_header_version_matches_the_shipped_0_8_0_layer(): void {
		$css = (string) file_get_contents( self::path( self::THEME . '/style.css' ) );

		$this->assertSame(
			1,
			preg_match( '/^Version:\s*(\S+)$/m', $css, $matches ),
			'style.css must declare its Version header.'
		);
		$this->assertSame(
			'0.8.0',
			$matches[1],
			'The theme header version must be 0.8.0 to match the shipped luxury CSS layer so enqueue cache busting and the package filename advance.'
		);
		$this->assertStringContainsString(
			'BAMERO LUXURY GOLD REDESIGN LAYER (0.8.0)',
			$css,
			'This guard pins 0.8.0 to the layer that is actually shipped; bump both together.'
		);
	}

	/**
	 * The checkout-lock admin notice previously mixed garbled Arabic and
	 * English fragments (`قفل خرید الرسائل textes غیرفعال است`) into the
	 * Persian warning. Keep a clear, complete Persian message.
	 */
	public function test_checkout_lock_admin_notice_contains_clear_persian_text(): void {
		$functions = (string) file_get_contents( self::path( self::THEME . '/functions.php' ) );

		$this->assertStringContainsString(
			'هشدار بامرو: افزونهٔ احراز هویت (bamero-auth) فعال یا پیکربندی نشده است؛ قفل خرید غیرفعال است و هر مشتری می‌تواند بدون احراز هویت خرید کند.',
			$functions,
			'The checkout-lock admin notice must present a clear Persian warning.'
		);

		foreach ( array( 'الرسائل', 'textes' ) as $garbled ) {
			$this->assertStringNotContainsString(
				$garbled,
				$functions,
				"functions.php must not keep the garbled admin-notice fragment '$garbled'."
			);
		}
	}

	/**
	 * Every hex colour in the stylesheet must live in the single top-level
	 * :root token block. A raw #fff or one-off hex inside a rule is how a
	 * second, undocumented palette appears.
	 */
	public function test_stylesheet_hex_colours_live_only_in_the_root_token_block(): void {
		$raw = (string) file_get_contents( self::path( self::THEME . '/style.css' ) );
		$css = (string) preg_replace( '/\/\*.*?\*\//s', '', $raw );

		$this->assertSame(
			1,
			preg_match_all( '/^:root\s*\{/m', $css ),
			'style.css must declare exactly one top-level :root token block (media-query overrides aside).'
		);

		$this->assertSame(
			1,
			preg_match( '/^:root\s*\{[^}]*\}/m', $css, $matches ),
			'The top-level :root token block must exist.'
		);

		$outside_tokens = str_replace( $matches[0], '', $css );

		$this->assertDoesNotMatchRegularExpression(
			'/#[0-9a-fA-F]{3,8}\b/',
			$outside_tokens,
			'Hex colour literals belong in the :root token block only; rules must reference a token with var().'
		);
		$this->assertDoesNotMatchRegularExpression(
			'/\bvar\([^)]*,\s*#[0-9a-fA-F]{3,8}\b/',
			$css,
			'Fallback hex colour literals inside var() mask undefined tokens and bypass the palette.'
		);
	}

	/**
	 * A var(--bamero-…) reference to a token nobody declares silently falls
	 * back to the inherited value. The 0.8.0 layer used an undefined fallback
	 * token in several places; this guard keeps every custom property
	 * resolvable from the stylesheet itself.
	 */
	public function test_stylesheet_bamero_tokens_are_all_defined(): void {
		$raw = (string) file_get_contents( self::path( self::THEME . '/style.css' ) );
		$css = (string) preg_replace( '/\/\*.*?\*\//s', '', $raw );

		preg_match_all( '/(--bamero-[a-z0-9-]+)\s*:/', $css, $defined_matches );
		preg_match_all( '/var\(\s*(--bamero-[a-z0-9-]+)/', $css, $used_matches );

		$defined = array_unique( $defined_matches[1] );
		$used    = array_unique( $used_matches[1] );

		$this->assertNotEmpty( $defined );
		$this->assertSame(
			array(),
			array_values( array_diff( $used, $defined ) ),
			'Every var(--bamero-*) reference must resolve to a token declared in style.css.'
		);
	}

	/**
	 * Footer contact chips sit on the dark primary footer, not on a white
	 * surface. The late layer had repainted them in --bamero-gold-ink
	 * (#8A5A00) on rgba(138, 90, 0, 0.08) (the older deployed CSS resolved
	 * its CTA token to #C9A227), giving roughly 1.2:1 on main and 3.0:1 live
	 * on navy, both below WCAG AA text contrast. They must use the light base
	 * token on a translucent white chip: white on 14% white over #245B8A
	 * composites to rgb(67, 114, 154) = 5.11:1.
	 */
	public function test_footer_contact_chips_use_light_text_on_dark_footer(): void {
		$css = (string) file_get_contents( self::path( self::THEME . '/style.css' ) );

		$this->assertSame(
			1,
			preg_match( '/\.bamero-contact-icon\s*\{([^}]*)\}/s', $css, $matches ),
			'style.css must declare .bamero-contact-icon.'
		);
		$rule = $matches[1];

		$this->assertMatchesRegularExpression(
			'/color:\s*var\(--wp--preset--color--base\);/',
			$rule,
			'Footer contact chip text must use the light base token on the dark footer.'
		);
		$this->assertMatchesRegularExpression(
			'/background:\s*rgba\(255,\s*255,\s*255,\s*0\.14\);/',
			$rule,
			'Footer contact chips must use the same light translucent chip fill as footer actions.'
		);
		$this->assertDoesNotMatchRegularExpression(
			'/color:\s*var\(--bamero-gold-ink\);/',
			$rule,
			'Dark gold ink is only for light surfaces; on the primary footer it is unreadable.'
		);
		$this->assertDoesNotMatchRegularExpression(
			'/background:\s*rgba\(138,\s*90,\s*0,/',
			$rule,
			'Translucent gold chip fill assumes a light surface and disappears on the dark footer.'
		);

		$this->assertMatchesRegularExpression(
			'/\.bamero-contact-icon:hover\s*\{[^}]*background:\s*rgba\(255,\s*255,\s*255,\s*0\.18\);/s',
			$css,
			'Contact chip hover must stay above 4.5:1 for normal text (18% white over primary ≈ 4.56:1).'
		);
	}

	/**
	 * WooCommerce core's price-slider CSS declares a three-column grid with
	 * grid-template-areas "price-slider ..." / "left-input middle-input
	 * right-input". style.css overrode grid-template-columns to two equal
	 * tracks but left the three named areas in place, which resolved to
	 * 0px 0px 214.8px on production (min input only 16.4px wide). The theme
	 * must declare matching two-column areas so both min/max inputs stay
	 * visible and share the row below the slider.
	 */
	public function test_shop_price_filter_inputs_are_not_collapsed_by_core_three_column_areas(): void {
		$css = (string) file_get_contents( self::path( self::THEME . '/style.css' ) );

		$this->assertSame(
			1,
			preg_match( '/\n\n\.wc-block-product-filter-price-slider__content\s*\{([^}]*)\}/s', $css, $matches ),
			'style.css must declare the standalone .wc-block-product-filter-price-slider__content rule.'
		);
		$rule = (string) preg_replace( '/\/\*.*?\*\//s', '', $matches[1] );

		$this->assertMatchesRegularExpression(
			'/grid-template-columns:\s*minmax\(0,\s*1fr\)\s+minmax\(0,\s*1fr\);/',
			$rule,
			'The price filter row must keep two equal columns.'
		);
		$this->assertMatchesRegularExpression(
			'/grid-template-areas:\s*"price-slider price-slider"\s*"left-input right-input";/',
			$rule,
			'Named areas must match the two theme columns and omit core\'s unused middle-input track.'
		);
		$this->assertStringNotContainsString(
			'middle-input',
			$rule,
			'Core\'s three-area template must not survive alongside the two-column theme grid.'
		);
	}

	/**
	 * WooCommerce positions the mini-cart badge with physical right and
	 * margin-right tuned for LTR. In the RTL storefront that placed the badge
	 * left of the icon and over the subtotal text (measured on production:
	 * 2.3px overlap at 1280px and 2.6px at 390px). Logical offsets mirror it
	 * to the icon's outer corner in RTL while leaving LTR unchanged.
	 */
	public function test_mini_cart_badge_uses_logical_offsets_so_rtl_does_not_overlap_subtotal(): void {
		$css = (string) file_get_contents( self::path( self::THEME . '/style.css' ) );

		$this->assertSame(
			1,
			preg_match( '/\.wp-block-woocommerce-mini-cart \.wc-block-mini-cart__badge\s*\{([^}]*)\}/s', $css, $matches ),
			'style.css must override the mini-cart badge position with logical offsets.'
		);
		$rule = $matches[1];

		foreach ( array(
			'inset-inline-end:\s*100%;',
			'inset-inline-start:\s*auto;',
			'margin-inline-end:\s*-44%;',
			'margin-inline-start:\s*0;',
		) as $declaration ) {
			$this->assertMatchesRegularExpression(
				'/' . $declaration . '/',
				$rule,
				"The mini-cart badge override is missing logical declaration /$declaration/."
			);
		}
		$this->assertDoesNotMatchRegularExpression(
			'/(?<!-)\b(?:left|right)\s*:/',
			$rule,
			'The badge override must stay logical so it mirrors automatically in RTL.'
		);
		$this->assertDoesNotMatchRegularExpression(
			'/margin-(?:left|right)\s*:/',
			$rule,
			'The badge offset must use margin-inline properties, not physical margins.'
		);
	}

	/**
	 * Axe live results (T-051 / deploy verify): every page rendered two
	 * nested <header> landmarks and two nested <footer> landmarks because the
	 * template-part wrapper already renders <header>/<footer> and the part
	 * files added a second one inside. That produced
	 * landmark-banner-is-top-level, landmark-contentinfo-is-top-level,
	 * landmark-no-duplicate-banner/contentinfo and landmark-unique.
	 *
	 * The landmark must come from the template-part wrapper only; the part
	 * root is a neutral <div> group and every template declares the wrapper
	 * tagName explicitly.
	 */
	public function test_site_parts_do_not_nest_banner_or_contentinfo_landmarks(): void {
		$header = (string) file_get_contents( self::path( self::THEME . '/parts/header.html' ) );
		$footer = (string) file_get_contents( self::path( self::THEME . '/parts/footer.html' ) );

		$this->assertStringStartsWith(
			'<!-- wp:group {"className":"bamero-site-header","layout":{"type":"constrained"}} -->',
			ltrim( $header ),
			'parts/header.html must start with a neutral group; the template-part wrapper supplies the <header> landmark.'
		);
		$this->assertStringNotContainsString( '<header', $header, 'parts/header.html must not render its own <header> inside the template-part <header>.' );
		$this->assertStringNotContainsString( '</header>', $header );
		$this->assertStringNotContainsString( '"tagName":"header"', $header );

		$this->assertStringStartsWith(
			'<!-- wp:group {"className":"bamero-site-footer","layout":{"type":"constrained"}} -->',
			ltrim( $footer ),
			'parts/footer.html must start with a neutral group; the template-part wrapper supplies the <footer> landmark.'
		);
		$this->assertStringNotContainsString( '<footer', $footer, 'parts/footer.html must not render its own <footer> inside the template-part <footer>.' );
		$this->assertStringNotContainsString( '</footer>', $footer );
		$this->assertStringNotContainsString( '"tagName":"footer"', $footer );

		$templates = (array) glob( self::path( self::THEME . '/templates/*.html' ) );
		$this->assertNotEmpty( $templates );

		foreach ( $templates as $template ) {
			$html     = (string) file_get_contents( $template );
			$relative = basename( $template );

			$this->assertSame(
				1,
				substr_count( $html, '{"slug":"header","tagName":"header"}' ),
				"$relative must declare exactly one explicit header template-part wrapper."
			);
			$this->assertSame(
				1,
				substr_count( $html, '{"slug":"footer","tagName":"footer"}' ),
				"$relative must declare exactly one explicit footer template-part wrapper."
			);
			$this->assertStringNotContainsString( '<header', $html, "$relative must not add another raw <header> landmark." );
			$this->assertStringNotContainsString( '<footer', $html, "$relative must not add another raw <footer> landmark." );
		}
	}

	/**
	 * Axe live result on /shop/ (T-051 deploy verify): at 390px the sidebar's
	 * h2 is display:none, so the visible heading order jumped h1 → h3 for the
	 * product cards (heading-order:1). Shop and product-search catalogues now
	 * render a screen-reader-only h2 "محصولات" before the toolbar/collection so
	 * the sequence is h1 → h2 → h3 on every viewport. Because the clipped h2 is
	 * still a flow child, core's `* + *` block gap pushed the toolbar down 24px
	 * (#126 regression); style.css neutralises that gap before the toolbar.
	 */
	public function test_catalogue_templates_render_an_h2_results_heading_before_h3_product_titles(): void {
		$css = (string) file_get_contents( self::path( self::THEME . '/style.css' ) );
		$this->assertStringContainsString(
			".bamero-shop-results > .screen-reader-text + .bamero-shop-toolbar {\n\tmargin-block-start: 0;\n}",
			$css,
			'style.css must neutralise the core block gap between the hidden catalogue heading and the toolbar.'
		);

		foreach ( array( 'archive-product.html', 'product-search-results.html' ) as $template ) {
			$html = (string) file_get_contents( self::path( self::THEME . '/templates/' . $template ) );

			$heading     = '<h2 class="wp-block-heading screen-reader-text">محصولات</h2>';
			$heading_pos = strpos( $html, $heading );
			$results_pos = strpos( $html, 'bamero-shop-results' );
			$title_pos   = strpos( $html, 'wp:post-title {"level":3' );

			$this->assertNotFalse( $heading_pos, "$template must contain the screen-reader-only h2 results heading." );
			$this->assertNotFalse( $results_pos );
			$this->assertNotFalse( $title_pos );
			$this->assertGreaterThan( $results_pos, $heading_pos, "$template's results heading must be inside the .bamero-shop-results column." );
			$this->assertLessThan( $title_pos, $heading_pos, "$template's results heading must come before the level-3 product titles." );
			$this->assertStringContainsString( '<!-- wp:heading {"level":2,"className":"screen-reader-text"} -->', $html );
		}
	}
}
