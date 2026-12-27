<?php
/**
 * Guards the bundled webfont (L-09).
 *
 * The owner supplied `vazir-font-v16.1.0.zip` and asked for that typeface to
 * be loaded on the storefront. Earlier revisions declared `Vazirmatn` (a
 * later fork) or bundled a proprietary `IranSharp` subset whose licence file
 * carried an unresolved placeholder code. `IranSharp` was removed for licence
 * compliance, so the guards now target the only bundled family — `Vazir` —
 * and keep the declaration, the assets and the shipped licence tied together.
 *
 * There is no staging WordPress runtime yet (UNKNOWN), so what can be proven
 * statically is proven here: the files exist, they are structurally intact,
 * the licence that permits their redistribution ships beside them, the
 * declared weights are the five real Vazir weights (no synthesized 600/800
 * faces), and the family the stylesheet requests is one that a `@font-face`
 * actually defines.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ThemeFontBundleTest extends TestCase {

	private const THEME = 'wp-content/themes/bamero';

	private const FONT_DIR = 'wp-content/themes/bamero/assets/fonts';

	/** The only weights shipped in vazir-font-v16.1.0. */
	private const VAZIR_WEIGHTS = array( '100', '300', '400', '500', '700' );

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
		$raw = file_get_contents( self::path( self::THEME . '/theme.json' ) );

		$json = json_decode( (string) $raw, true );

		return \is_array( $json ) ? $json : array();
	}

	/**
	 * WordPress' WP_Font_Face_Resolver reads `fontFace` from inside each
	 * `fontFamilies` entry, not from `typography.fontFace` at the top level.
	 * A top-level list is silently ignored and no @font-face reaches the page,
	 * which is how the replaced Vazirmatn declaration never loaded.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function font_faces(): array {
		$typography = self::theme_json()['settings']['typography'] ?? array();
		$faces      = array();

		foreach ( $typography['fontFamilies'] ?? array() as $family ) {
			if ( ! is_array( $family ) || ! isset( $family['fontFace'] ) || ! is_array( $family['fontFace'] ) ) {
				continue;
			}

			foreach ( $family['fontFace'] as $face ) {
				if ( is_array( $face ) ) {
					$faces[] = $face;
				}
			}
		}

		return $faces;
	}

	/**
	 * The resolver only prints faces nested under a font family. Pins that
	 * location so a well-meaning move back to the top level fails loudly.
	 */
	public function test_font_faces_are_declared_where_wordpress_resolves_them(): void {
		$typography = self::theme_json()['settings']['typography'] ?? array();

		$this->assertArrayNotHasKey(
			'fontFace',
			$typography,
			'theme.json typography.fontFace at the top level is not read by WP_Font_Face_Resolver; nest it inside the fontFamilies entry.'
		);

		$faces = self::font_faces();
		$this->assertNotEmpty( $faces, 'At least one fontFace must be nested in settings.typography.fontFamilies[].fontFace.' );
	}

	/**
	 * Every `src` a `fontFace` declares must resolve to a file that is really
	 * on disk. A `@font-face` pointing at a missing file costs a request and
	 * still leaves the visitor on the fallback stack — the exact defect this
	 * test exists to prevent.
	 */
	public function test_every_declared_font_face_resolves_to_a_bundled_file(): void {
		$faces = self::font_faces();
		$this->assertNotEmpty( $faces, 'At least one fontFace must be declared; an empty list declares nothing to download.' );

		foreach ( $faces as $index => $face ) {
			$srcs = $face['src'] ?? array();
			$this->assertIsArray( $srcs, "fontFace[$index].src must be a list of URLs." );
			$this->assertNotEmpty( $srcs, "fontFace[$index].src must not be empty." );

			foreach ( $srcs as $src ) {
				$this->assertIsString( $src, "fontFace[$index].src entries must be strings." );
				// WP_Font_Face_Resolver only rewrites the `file:./` placeholder
				// into a theme URI. A bare `./assets/...` is printed verbatim
				// as a page-relative URL and 404s from every non-root page.
				$this->assertStringStartsWith(
					'file:./',
					$src,
					"fontFace src must use the 'file:./' placeholder so WordPress resolves it to the theme URL, got: $src"
				);

				$file = self::path( self::THEME . '/' . substr( $src, 7 ) );
				$this->assertFileExists( $file, "fontFace[$index] declares $src but the file does not exist." );
			}
		}
	}

	/**
	 * A truncated or corrupted download still starts with the four bytes
	 * `wOF2`, so a magic-byte check alone would pass a broken asset. The
	 * woff2 header stores the file's own total length at offset 8. Unlike
	 * WOFF1, WOFF2 header fields are **big-endian** (`N`, not `V`) — this
	 * test originally assumed little-endian and failed on a perfectly good
	 * 111152-byte file, which is how the byte order was established rather
	 * than assumed. Comparing the declared length against the real size
	 * catches truncation without needing a font parser.
	 */
	public function test_bundled_fonts_are_structurally_intact_woff2_files(): void {
		$files = glob( self::path( self::FONT_DIR . '/*.woff2' ) );
		$this->assertIsArray( $files );
		$this->assertNotEmpty( $files, 'No .woff2 files are bundled; theme.json would be declaring a font nobody ships.' );

		$faces   = self::font_faces();
		$shipped = array();

		foreach ( $files as $file ) {
			$bytes = file_get_contents( $file );
			$this->assertIsString( $bytes );
			$this->assertGreaterThan( 0, strlen( $bytes ), "$file is empty." );

			$this->assertSame(
				'wOF2',
				substr( $bytes, 0, 4 ),
				basename( $file ) . ' is not a woff2 file.'
			);

			$this->assertGreaterThanOrEqual(
				12,
				strlen( $bytes ),
				basename( $file ) . ' is too short to carry a woff2 header.'
			);

			$declared = unpack( 'N', substr( $bytes, 8, 4 ) );
			$this->assertIsArray( $declared );
			$this->assertSame(
				strlen( $bytes ),
				(int) $declared[1],
				basename( $file ) . ' is truncated: the woff2 header declares '
					. $declared[1] . ' bytes but only ' . strlen( $bytes ) . ' are present.'
			);

			$shipped[] = 'file:./assets/fonts/' . basename( $file );
		}

		$declared_srcs = array();
		foreach ( $faces as $face ) {
			foreach ( $face['src'] ?? array() as $src ) {
				$declared_srcs[] = $src;
			}
		}

		sort( $shipped );
		sort( $declared_srcs );

		$this->assertSame(
			$declared_srcs,
			$shipped,
			'Every bundled .woff2 must be declared by a fontFace and every declared fontFace must ship a file; orphan files waste bytes and undeclared files are never loaded.'
		);
	}

	/**
	 * vazir-font-v16.1.0 ships five static faces (Thin 100, Light 300,
	 * Regular 400, Medium 500, Bold 700). Declaring 600/800/900 would make
	 * browsers synthesize extra weights; this pins the face map to real files.
	 */
	public function test_declared_faces_cover_the_real_vazir_weights(): void {
		$faces = self::font_faces();

		$declared = array(
			'Vazir' => array(),
		);

		foreach ( $faces as $face ) {
			$family = (string) ( $face['fontFamily'] ?? '' );
			$this->assertSame( 'Vazir', $family, 'The only bundled font family may be the licensed Vazir.' );
			$this->assertSame( 'normal', $face['fontStyle'] ?? null, 'Persian type has no italic; all faces must be normal.' );
			$this->assertSame( 'swap', $face['fontDisplay'] ?? null, 'Every face must use font-display: swap so Persian text paints immediately.' );

			$weight = (string) ( $face['fontWeight'] ?? '' );

			$this->assertContains(
				$weight,
				self::VAZIR_WEIGHTS,
				"Declared weight $weight is not shipped by vazir-font-v16.1.0; browsers would synthesize it."
			);
			$this->assertNotContains( $weight, $declared['Vazir'], "Weight $weight is declared twice for Vazir." );
			$declared['Vazir'][] = $weight;

			$expected_file = match ( $weight ) {
				'100'   => 'file:./assets/fonts/Vazir-Thin.woff2',
				'300'   => 'file:./assets/fonts/Vazir-Light.woff2',
				'400'   => 'file:./assets/fonts/Vazir.woff2',
				'500'   => 'file:./assets/fonts/Vazir-Medium.woff2',
				'700'   => 'file:./assets/fonts/Vazir-Bold.woff2',
				default => throw new \LogicException( "Unhandled Vazir weight: $weight" ),
			};

			$this->assertSame(
				array( $expected_file ),
				$face['src'] ?? null,
				"Weight $weight must point at the matching vazir-font-v16.1.0 file."
			);
		}

		sort( $declared['Vazir'] );
		$this->assertSame( self::VAZIR_WEIGHTS, $declared['Vazir'], 'All five Vazir weights must be declared.' );
	}

	/**
	 * vazir-font-v16.1.0 is distributed without an OFL wrapper: its LICENSE
	 * combines the public-domain changes by Saber Rastikerdar, Apache-2.0
	 * Roboto glyph data, and the Bitstream Vera licence. Redistribution
	 * requires those notices to travel with the font files.
	 */
	public function test_font_licence_ships_beside_the_fonts(): void {
		$licence = self::path( self::FONT_DIR . '/Vazir-LICENSE.txt' );

		$this->assertFileExists(
			$licence,
			'The Vazir-LICENSE.txt from vazir-font-v16.1.0 must ship next to the font files it governs.'
		);

		$text = (string) file_get_contents( $licence );

		$this->assertStringContainsString(
			'Changes by Saber Rastikerdar are in public domain.',
			$text,
			'Vazir-LICENSE.txt must retain the Vazir author dedication.'
		);
		$this->assertStringContainsString(
			'Apache License, Version 2.0',
			$text,
			'Vazir-LICENSE.txt must retain the Roboto glyph-data licence.'
		);
		$this->assertStringContainsString(
			'Bitstream Vera Fonts Copyright',
			$text,
			'Vazir-LICENSE.txt must retain the Bitstream Vera notice.'
		);
	}

	/**
	 * The removed IranSharp font shipped a proprietary licence text with the
	 * code still written as `(.....)`. Redistributing fonts under an unresolved
	 * licence placeholder is a compliance defect, so no font licence file may
	 * carry that placeholder and no IranSharp asset may return silently.
	 */
	public function test_font_assets_do_not_reintroduce_placeholder_licence(): void {
		$iran_sharp = glob( self::path( self::FONT_DIR . '/IranSharp*' ) );
		$this->assertSame( array(), $iran_sharp, 'IranSharp was removed for its unresolved licence placeholder; do not re-add it.' );

		$font_files = glob( self::path( self::FONT_DIR . '/*' ) );
		$this->assertIsArray( $font_files, 'Font directory could not be listed.' );

		foreach ( $font_files as $file ) {
			if ( ! preg_match( '/(license|licence)/i', basename( $file ) ) ) {
				continue;
			}

			$text = (string) file_get_contents( $file );
			$this->assertDoesNotMatchRegularExpression(
				'/\(\.{3,}\)/',
				$text,
				basename( $file ) . ' still contains a placeholder licence code.'
			);
		}
	}

	/**
	 * The preset asks the browser for `Vazir, Tahoma, …`. If no `@font-face`
	 * defines `Vazir`, the browser quietly serves Tahoma and the storefront
	 * renders in the wrong typeface with no error anywhere — which is
	 * precisely how L-09 stayed open unnoticed. The first family in the stack
	 * is therefore checked against the families that are registered.
	 */
	public function test_every_preset_font_family_is_backed_by_a_font_face(): void {
		$typography = self::theme_json()['settings']['typography'] ?? array();

		$preset_families = $typography['fontFamilies'] ?? array();
		$faces           = self::font_faces();

		$this->assertIsArray( $preset_families );
		$this->assertNotEmpty( $preset_families, 'No fontFamilies presets are declared.' );
		$this->assertNotEmpty( $faces, 'No fontFace entries are declared, so every preset family falls back.' );

		$registered = array();
		foreach ( $faces as $face ) {
			if ( isset( $face['fontFamily'] ) && \is_string( $face['fontFamily'] ) ) {
				$registered[] = trim( $face['fontFamily'], " \t\n\r\0\x0B\"'" );
			}
		}

		$this->assertNotEmpty( $registered, 'No fontFace declares a fontFamily.' );

		foreach ( $preset_families as $index => $preset ) {
			$stack = $preset['fontFamily'] ?? '';
			$this->assertIsString( $stack, "fontFamilies[$index].fontFamily must be a string." );

			$primary = trim( explode( ',', $stack )[0], " \t\n\r\0\x0B\"'" );
			$this->assertNotSame( '', $primary, "fontFamilies[$index].fontFamily has no primary family." );

			$this->assertContains(
				$primary,
				$registered,
				"fontFamilies[$index] asks for '$primary' but no fontFace registers it, "
					. 'so browsers render the fallback instead.'
			);
		}

		$this->assertSame(
			'Vazir',
			trim( explode( ',', (string) ( $preset_families[0]['fontFamily'] ?? '' ) )[0], " \t\n\r\0\x0B\"'" ),
			'The primary preset family must be the owner-supplied Vazir.'
		);
	}
}
