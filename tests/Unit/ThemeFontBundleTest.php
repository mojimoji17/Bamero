<?php
/**
 * Guards the bundled webfont (L-09).
 *
 * `theme.json` declared `Vazirmatn` as the storefront's font family long
 * before any font file existed in the repository, so every visitor was
 * silently falling back to Tahoma. These tests make the declaration and the
 * asset depend on each other: neither can be present without the other.
 *
 * There is no staging WordPress runtime yet (UNKNOWN), so what can be proven
 * statically is proven here: the files exist, they are structurally intact,
 * the licence that permits their redistribution ships beside them, and the
 * family the stylesheet requests is one that a `@font-face` actually defines.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ThemeFontBundleTest extends TestCase {

	private const THEME = 'wp-content/themes/bamero';

	private const FONT_DIR = 'wp-content/themes/bamero/assets/fonts';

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
	 * Every `src` a `fontFace` declares must resolve to a file that is really
	 * on disk. A `@font-face` pointing at a missing file costs a request and
	 * still leaves the visitor on the fallback stack — the exact defect this
	 * test exists to prevent.
	 */
	public function test_every_declared_font_face_resolves_to_a_bundled_file(): void {
		$faces = self::theme_json()['settings']['typography']['fontFace'] ?? array();
		$this->assertIsArray( $faces, 'theme.json must declare settings.typography.fontFace' );
		$this->assertNotEmpty( $faces, 'At least one fontFace must be declared; an empty list declares nothing to download.' );

		foreach ( $faces as $index => $face ) {
			$srcs = $face['src'] ?? array();
			$this->assertIsArray( $srcs, "fontFace[$index].src must be a list of URLs." );
			$this->assertNotEmpty( $srcs, "fontFace[$index].src must not be empty." );

			foreach ( $srcs as $src ) {
				$this->assertIsString( $src, "fontFace[$index].src entries must be strings." );
				$this->assertStringStartsWith(
					'./',
					$src,
					"fontFace src must be theme-relative ('./…') so WordPress can resolve it, got: $src"
				);

				$file = self::path( self::THEME . '/' . substr( $src, 2 ) );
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
		}
	}

	/**
	 * The SIL Open Font License permits redistribution only alongside the
	 * licence text. A font in the repository with no licence beside it is a
	 * compliance defect regardless of how well the theme renders.
	 */
	public function test_font_licence_ships_beside_the_fonts(): void {
		$licence = self::path( self::FONT_DIR . '/OFL.txt' );

		$this->assertFileExists(
			$licence,
			'The Vazirmatn OFL.txt must ship next to the font files it governs.'
		);

		$text = (string) file_get_contents( $licence );

		$this->assertStringContainsString(
			'SIL Open Font License',
			$text,
			'OFL.txt must actually be the SIL Open Font License.'
		);
		$this->assertStringContainsString(
			'Vazirmatn Project Authors',
			$text,
			'OFL.txt must retain the copyright line of the font it covers.'
		);
	}

	/**
	 * The preset asks the browser for `Vazirmatn, Tahoma, …`. If no
	 * `@font-face` defines `Vazirmatn`, the browser quietly serves Tahoma and
	 * the storefront renders in the wrong typeface with no error anywhere —
	 * which is precisely how L-09 stayed open unnoticed. The first family in
	 * the stack is therefore checked against the families that are registered.
	 */
	public function test_every_preset_font_family_is_backed_by_a_font_face(): void {
		$typography = self::theme_json()['settings']['typography'] ?? array();

		$preset_families = $typography['fontFamilies'] ?? array();
		$faces           = $typography['fontFace'] ?? array();

		$this->assertIsArray( $preset_families );
		$this->assertIsArray( $faces );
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
	}
}
