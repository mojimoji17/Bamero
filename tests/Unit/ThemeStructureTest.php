<?php
/**
 * Structural tests for the Bamero block theme (Gate 2).
 *
 * There is no staging WordPress runtime yet (UNKNOWN), so these tests verify
 * what CAN be proven statically: that templates exist, that block markup is
 * well formed, and that every reference a template makes actually resolves.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Theme\ThemeMetadata;
use PHPUnit\Framework\TestCase;

final class ThemeStructureTest extends TestCase {

	private const THEME = 'wp-content/themes/bamero';

	private static string $root = '';

	/** @var list<string> */
	private const REQUIRED_TEMPLATES = array(
		'index.html',
		'single.html',
		'page.html',
		'archive.html',
		'search.html',
		'404.html',
	);

	/** @var list<string> */
	private const WOO_TEMPLATES = array(
		'single-product.html',
		'archive-product.html',
		'product-search-results.html',
		'page-cart.html',
		'page-checkout.html',
		'order-confirmation.html',
	);

	protected function setUp(): void {
		self::$root = dirname( __DIR__, 2 );
	}

	private static function path( string $relative ): string {
		return self::$root . '/' . $relative;
	}

	/**
	 * @return list<string>
	 */
	private static function glob_files( string $relative_dir, string $suffix ): array {
		$dir = self::path( $relative_dir );
		if ( ! is_dir( $dir ) ) {
			return array();
		}

		$out     = array();
		$entries = scandir( $dir );

		foreach ( ( is_array( $entries ) ? $entries : array() ) as $entry ) {
			if ( str_ends_with( $entry, $suffix ) ) {
				$out[] = $relative_dir . '/' . $entry;
			}
		}

		sort( $out );

		return $out;
	}

	public function test_required_block_templates_exist(): void {
		$present = self::glob_files( self::THEME . '/templates', '.html' );
		$names   = array_map( static fn( string $p ): string => basename( $p ), $present );

		foreach ( self::REQUIRED_TEMPLATES as $required ) {
			$this->assertContains(
				$required,
				$names,
				"Block theme is missing templates/{$required} - WordPress falls back to index.html for it."
			);
		}
	}

	public function test_woocommerce_block_templates_exist(): void {
		$present = self::glob_files( self::THEME . '/templates', '.html' );
		$names   = array_map( static fn( string $p ): string => basename( $p ), $present );

		foreach ( self::WOO_TEMPLATES as $required ) {
			$this->assertContains(
				$required,
				$names,
				"Missing templates/{$required}. Filenames come from docs/WOO-TEMPLATES-RESEARCH.md; note cart/checkout/order-received do NOT exist upstream - they are page-cart/page-checkout/order-confirmation."
			);
		}
	}

	public function test_woocommerce_templates_are_pure_html_block_templates(): void {
		// Provenance: these are verbatim copies of woocommerce/woocommerce
		// trunk (see docs/WOO-TEMPLATES-RESEARCH.md). This asserts only what
		// is checkable offline - that each is a block template and carries no
		// embedded PHP. Byte-identity with upstream needs network access and
		// is NOT asserted here.
		foreach ( self::WOO_TEMPLATES as $name ) {
			$path = self::path( self::THEME . '/templates/' . $name );
			$this->assertFileExists( $path );

			$html = (string) file_get_contents( $path );
			$this->assertStringContainsString(
				'wp:',
				$html,
				"{$name} does not look like a block template."
			);
			$this->assertDoesNotMatchRegularExpression(
				'/<\?(php|=)/',
				$html,
				"{$name} is an HTML block template; PHP must not be embedded in it."
			);
		}
	}

	public function test_template_part_references_resolve_to_files(): void {
		$parts = array_map(
			static fn( string $p ): string => basename( $p, '.html' ),
			self::glob_files( self::THEME . '/parts', '.html' )
		);

		foreach ( self::glob_files( self::THEME . '/templates', '.html' ) as $template ) {
			$html = (string) file_get_contents( self::path( $template ) );
			preg_match_all( '/wp:template-part\s+\{([^}]*)\}/', $html, $m );

			foreach ( $m[1] as $attrs ) {
				if ( str_contains( $attrs, '"theme"' ) ) {
					// A "theme" key makes WordPress resolve the part from that
					// theme (WooCommerce ships its own checkout-header), so it
					// must NOT exist in ours.
					continue;
				}

				if ( ! preg_match( '/"slug":"([a-z0-9_-]+)"/', $attrs, $slug ) ) {
					continue;
				}

				$this->assertContains(
					$slug[1],
					$parts,
					"{$template} references template part \"{$slug[1]}\" but parts/{$slug[1]}.html does not exist."
				);
			}
		}
	}

	public function test_pattern_references_resolve_to_files(): void {
		$patterns = array_map(
			static fn( string $p ): string => basename( $p, '.php' ),
			self::glob_files( self::THEME . '/patterns', '.php' )
		);

		$files = array_merge(
			self::glob_files( self::THEME . '/templates', '.html' ),
			self::glob_files( self::THEME . '/parts', '.html' )
		);

		foreach ( $files as $file ) {
			$html = (string) file_get_contents( self::path( $file ) );
			preg_match_all( '/wp:pattern\s+\{"slug":"bamero\/([a-z0-9_-]+)"/', $html, $m );

			foreach ( $m[1] as $slug ) {
				$this->assertContains(
					$slug,
					$patterns,
					"{$file} references pattern \"bamero/{$slug}\" but patterns/{$slug}.php does not exist."
				);
			}
		}
	}

	public function test_block_markup_is_well_formed(): void {
		$files = array_merge(
			self::glob_files( self::THEME . '/templates', '.html' ),
			self::glob_files( self::THEME . '/parts', '.html' )
		);

		$this->assertNotEmpty( $files, 'No theme templates found to validate.' );

		foreach ( $files as $file ) {
			$html    = (string) file_get_contents( self::path( $file ) );
			$stack   = array();
			$matched = preg_match_all(
				'/<!--\s+(\/)?wp:([a-z][a-z0-9-]*)(?:\s+(\{.*?\}))?\s*(\/)?-->/s',
				$html,
				$matches,
				PREG_SET_ORDER
			);

			$this->assertNotFalse( $matched, "Regex failed on {$file}" );
			$this->assertGreaterThan( 0, $matched, "{$file} contains no block comments at all." );

			foreach ( $matches as $i => $match ) {
				[ $whole, $closing, $name, $attrs, $self_closing ] = $match + array(
					1 => '',
					2 => '',
					3 => null,
					4 => '',
				);

				if ( null !== $attrs && '' !== $attrs ) {
					try {
						json_decode( $attrs, true, 512, JSON_THROW_ON_ERROR );
					} catch ( \JsonException $e ) {
						$this->fail( "{$file}: block wp:{$name} has invalid attribute JSON ({$e->getMessage()})" );
					}
				}

				$line = substr_count( substr( $html, 0, (int) strpos( $html, $whole ) ), "\n" ) + 1;

				if ( '' === $closing && '/' === $self_closing ) {
					continue; // Self-closing: no stack entry.
				}

				if ( '' !== $closing ) {
					$top = array_pop( $stack );
					$this->assertSame(
						$name,
						$top,
						"{$file}:{$line} closes wp:{$name} but the open block is " . ( $top ?? 'nothing' ) . '.'
					);
					continue;
				}

				$stack[] = $name;
			}

			$this->assertSame(
				array(),
				$stack,
				"{$file}: unclosed block(s): " . implode( ', ', $stack )
			);
		}
	}

	public function test_spacing_presets_used_by_templates_are_defined_in_theme_json(): void {
		$json = (string) file_get_contents( self::path( self::THEME . '/theme.json' ) );
		$this->assertTrue( ThemeMetadata::validate_theme_json( $json ), 'theme.json is not valid.' );

		$decoded = json_decode( $json, true, 512, JSON_THROW_ON_ERROR );

		$defined = array();
		foreach ( $decoded['settings']['spacing']['spacingSizes'] ?? array() as $size ) {
			$defined[] = (string) ( $size['slug'] ?? '' );
		}

		$this->assertNotEmpty( $defined, 'theme.json must declare settings.spacing.spacingSizes.' );

		$files = array_merge(
			self::glob_files( self::THEME . '/templates', '.html' ),
			self::glob_files( self::THEME . '/parts', '.html' )
		);

		foreach ( $files as $file ) {
			$html = (string) file_get_contents( self::path( $file ) );

			preg_match_all( '/var:preset\|spacing\|([a-z0-9]+)/', $html, $m );
			preg_match_all( '/--wp--preset--spacing--([a-z0-9]+)/', $html, $m2 );

			foreach ( array_merge( $m[1], $m2[1] ) as $slug ) {
				$this->assertContains(
					$slug,
					$defined,
					"{$file} uses spacing preset \"{$slug}\" which theme.json does not define."
				);
			}
		}
	}

	/**
	 * ADR-003 (amended 2026-12-28): Bamero is a single block theme. A child
	 * theme directory would be a second theme and a second stylesheet, which
	 * violates the single CSS/design-system requirement.
	 */
	public function test_child_theme_directory_is_absent(): void {
		$this->assertDirectoryDoesNotExist(
			self::path( 'wp-content/themes/bamero-child' ),
			'bamero-child must not exist: the project ships one theme and one design system.'
		);
	}

	/**
	 * Exactly one project-authored stylesheet may live under wp-content. CSS
	 * bundled inside third-party runtime plugins is not tracked in this
	 * repository; every tracked .css file is project CSS and must be the
	 * canonical bamero/style.css.
	 */
	public function test_single_project_stylesheet_exists_under_wp_content(): void {
		$css_files = array();
		$iterator  = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( self::path( 'wp-content' ), \FilesystemIterator::SKIP_DOTS )
		);

		foreach ( $iterator as $file ) {
			if ( $file->isFile() && 'css' === strtolower( $file->getExtension() ) ) {
				$css_files[] = str_replace( '\\', '/', substr( $file->getPathname(), strlen( self::$root ) + 1 ) );
			}
		}

		sort( $css_files );

		$this->assertSame(
			array( self::THEME . '/style.css' ),
			$css_files,
			'wp-content must contain exactly one project CSS file: wp-content/themes/bamero/style.css.'
		);
	}

	public function test_style_css_headers_are_present_and_text_domain_matches_directory(): void {
		$css = (string) file_get_contents( self::path( self::THEME . '/style.css' ) );

		foreach ( array( 'Theme Name', 'Version', 'Text Domain', 'Requires PHP', 'Tested up to' ) as $header ) {
			$this->assertMatchesRegularExpression(
				'/^\s*' . preg_quote( $header, '/' ) . ':\s*\S+/m',
				$css,
				self::THEME . "/style.css is missing the \"{$header}\" header."
			);
		}

		preg_match( '/^\s*Text Domain:\s*(\S+)/m', $css, $m );
		$this->assertSame(
			'bamero',
			$m[1] ?? '',
			self::THEME . '/style.css Text Domain must be "bamero" for translation lookups to work.'
		);
	}

	public function test_languages_directory_exists_where_load_theme_textdomain_points(): void {
		$functions = (string) file_get_contents( self::path( self::THEME . '/functions.php' ) );

		$this->assertStringContainsString(
			"get_template_directory() . '/languages'",
			$functions,
			'functions.php must keep loading the textdomain from /languages.'
		);

		$dir = self::path( self::THEME . '/languages' );
		$this->assertDirectoryExists(
			$dir,
			'load_theme_textdomain() points at /languages but the directory does not exist.'
		);

		$this->assertFileExists(
			$dir . '/bamero.pot',
			'languages/bamero.pot is missing - translators have nothing to work from.'
		);
	}

	public function test_committed_pot_is_in_sync_with_source_strings(): void {
		require_once self::path( 'bin/make-pot.php' );

		$source = \Bamero\Tools\extract_theme_strings( self::path( self::THEME ), self::$root );

		$expected = array();
		foreach ( $source as $entry ) {
			$expected[ $entry['msgid'] ] = true;
		}

		$pot = (string) file_get_contents( self::path( self::THEME . '/languages/bamero.pot' ) );
		preg_match_all( '/^msgid "(.+)"$/mu', $pot, $m );

		$actual = array();
		foreach ( $m[1] as $msgid ) {
			// The pattern uses (.+), so the empty header msgid is never matched.
			$actual[ $msgid ] = true;
		}

		$this->assertEqualsCanonicalizing(
			array_keys( $expected ),
			array_keys( $actual ),
			'languages/bamero.pot is out of date - run: php bin/make-pot.php'
		);
	}

	/**
	 * bin/make-pot.php previously matched only `* Version:` docblock lines, so
	 * the style.css `Version:` header never matched and the generated POT
	 * header stayed at the 0.1.0 fallback regardless of the theme version.
	 */
	public function test_committed_pot_project_version_matches_the_theme_header(): void {
		$css = (string) file_get_contents( self::path( self::THEME . '/style.css' ) );

		$this->assertSame(
			1,
			preg_match( '/^[ \t]*\*?[ \t]*Version:[ \t]*(\S+)/m', $css, $header ),
			'style.css must declare a Version header.'
		);

		$pot = (string) file_get_contents( self::path( self::THEME . '/languages/bamero.pot' ) );

		$this->assertStringContainsString(
			'"Project-Id-Version: Bamero ' . $header[1] . '\\n"',
			$pot,
			'bin/make-pot.php must read the style.css Version header so the POT Project-Id-Version follows the theme version.'
		);
	}

	public function test_single_product_template_uses_the_pdp_layout_and_persian_meta_prefixes(): void {
		$html = (string) file_get_contents( self::path( self::THEME . '/templates/single-product.html' ) );

		$this->assertStringContainsString( 'bamero-pdp', $html, 'single-product.html must use the two-column .bamero-pdp grid.' );
		$this->assertStringContainsString( 'bamero-pdp-summary', $html, 'The purchase column must carry .bamero-pdp-summary.' );
		$this->assertStringContainsString( 'wp:woocommerce/product-details', $html, 'Single product technical attributes must use WooCommerce’s native product-details output.' );
		$this->assertStringContainsString( '"prefix":"کد کالا: "', $html, 'The SKU block must print the Persian «کد کالا:» prefix instead of WooCommerce\'s English default.' );
		$this->assertStringContainsString( '"term":"product_cat","prefix":"دسته‌بندی: "', $html, 'Category terms must use a Persian prefix.' );
		$this->assertStringNotContainsString( 'SKU:', $html, 'No raw English SKU prefix may remain in the template.' );
	}

	public function test_cart_checkout_and_account_templates_use_the_site_header_footer_and_page_shell(): void {
		foreach ( array( 'page-cart.html', 'page-checkout.html', 'page-my-account.html' ) as $template ) {
			$html = (string) file_get_contents( self::path( self::THEME . '/templates/' . $template ) );

			$this->assertStringContainsString( '{"slug":"header","tagName":"header"}', $html, "$template must use the site header template part with an explicit header landmark wrapper." );
			$this->assertStringContainsString( '{"slug":"footer","tagName":"footer"}', $html, "$template must use the site footer template part with an explicit footer landmark wrapper." );
			$this->assertStringContainsString( 'bamero-page', $html, "$template must use the .bamero-page shell." );
			$this->assertStringNotContainsString( 'checkout-header', $html, "$template must not swap the site header for WooCommerce's header, which dropped the footer." );
		}
	}

	public function test_header_navigation_links_to_real_destinations_with_custom_types(): void {
		$header = (string) file_get_contents( self::path( self::THEME . '/parts/header.html' ) );

		foreach ( array( '/', '/shop/', '/selection-guide/', '/about-bamero/', '/my-account/' ) as $url ) {
			$this->assertStringContainsString(
				'"url":"' . $url . '","type":"custom"',
				$header,
				"Header navigation is missing its real destination $url as a custom link."
			);
		}

		$this->assertStringNotContainsString( 'href="#"', $header, 'Navigation must not contain dead placeholder links.' );
	}

	public function test_theme_json_parses_and_declares_version(): void {
		$json = (string) file_get_contents( self::path( self::THEME . '/theme.json' ) );

		$this->assertTrue(
			ThemeMetadata::validate_theme_json( $json ),
			self::THEME . '/theme.json failed ThemeMetadata::validate_theme_json().'
		);
	}
}
