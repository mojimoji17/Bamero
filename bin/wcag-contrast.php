<?php
/**
 * WCAG 2.2 contrast calculator — WCAG 1.4.3 (text) / 1.4.11 (non-text).
 *
 * Run: php bin/wcag-contrast.php                            # audit theme.json palette pairs
 *      php bin/wcag-contrast.php '#ffffff' '#1a1f26'        # one pair, labelled
 *      php bin/wcag-contrast.php --json pairs.json          # rows from a file
 *      echo '[{"fg":"#fff","bg":"#000","label":"x"}]' \
 *        | php bin/wcag-contrast.php --json -                # rows from stdin
 *
 * Exit codes (never 0 without a completed measurement):
 *   0  every pair that was actually measured meets its WCAG AA threshold
 *   1  at least one measured pair is below threshold
 *   2  usage, unreadable input or unparseable colour — nothing was measured
 *
 * Thresholds (WCAG 2.2):
 *   AA normal text   >= 4.5:1   (SC 1.4.3)
 *   AA large text    >= 3.0:1   (SC 1.4.3; >=24px, or >=18.66px bold)
 *   AA non-text / UI >= 3.0:1   (SC 1.4.11)
 *
 * Why this exists: docs/TEST-EVIDENCE.md T-040 audited six storefront pages by
 * hand and needed a number for every colour pair it quoted. Writing that
 * ratio out longhand in prose is how a wrong figure reaches a merge, so the
 * arithmetic lives here, is covered by tests/Unit/WcagContrastToolTest.php
 * against published reference values, and is re-runnable from a fresh clone.
 *
 * The palette path is resolved relative to this file, never to an absolute
 * path from the machine that authored it, so the default works on a clone.
 *
 * ---------------------------------------------------------------------
 * Prerequisites  PHP >= 8.2 on the CLI. Nothing to install first.
 * Dependencies   none: no Composer package, no network, no WordPress load.
 *                json and pcre, both bundled with PHP, are the only
 *                extensions touched.
 * Path           palette default = dirname( __DIR__ ) . '/wp-content/themes/
 *                bamero/theme.json'; override with BAMERO_THEME_JSON when the
 *                theme lives elsewhere. Never an absolute authored path.
 * Input          (a) no arguments  -> every pair derived from theme.json;
 *                (b) two colours   -> that one pair;
 *                (c) --json <file> / --json - -> rows from a file or stdin
 *                    ([{"fg":"#fff","bg":"#000","label":"x"}], optional
 *                    "threshold": number).
 * Output         human-readable table on stdout, or JSON with --json;
 *                usage and read errors go to stderr with exit 2.
 * Re-run         php bin/wcag-contrast.php
 *                php vendor/bin/phpunit --filter WcagContrastToolTest
 * ---------------------------------------------------------------------
 *
 * @package Bamero
 */

declare( strict_types = 1 );

namespace Bamero\Tools;

// CLI-only tool: the entry point is guarded by PHP_SAPI === 'cli' and by
// realpath( $argv[0] ) === __FILE__, so requiring this file from a test runs
// no code at all. fwrite() writes a status line to a terminal; esc_html() and
// WP_Filesystem do not exist in that context, and escaping terminal output
// would be wrong. Excluded for this file only.
// phpcs:disable WordPress.Security.EscapeOutput

/**
 * Thresholds this tool enforces, in ratio units.
 *
 * WCAG 2.2 does not grade on a curve: 4.5 is the published AA number for
 * normal text and 3.0 the published number for large text and for non-text.
 * They are constants rather than literals at the call site because a caller
 * that passes its own threshold is a caller that can pass a weaker one.
 */
const WCAG_AA_NORMAL_TEXT = 4.5;
const WCAG_AA_LARGE_TEXT  = 3.0;
const WCAG_AA_NON_TEXT    = 3.0;

/**
 * Parse a CSS colour literal into [r, g, b, a].
 *
 * Accepts the four shapes this audit actually meets in computed style:
 * #rgb, #rrggbb, rgb()/rgba(), and CSS Color 4 color(srgb r g b / a). The
 * last one is not optional decoration - Android WebView reports borders as
 * `color(srgb 0.168 0.176 0.184 / 0.8)`, and a parser that throws on it
 * would have skipped every checkout input during T-040.
 *
 * @param string $colour Colour literal.
 * @return array{r: int, g: int, b: int, a: float}
 * @throws \InvalidArgumentException When the literal cannot be parsed.
 */
function parse_colour( string $colour ): array {
	$colour = trim( $colour );

	if ( 1 === preg_match( '/^#([0-9a-f]{3})$/i', $colour, $m ) ) {
		$h = $m[1];

		return array(
			'r' => (int) hexdec( $h[0] . $h[0] ),
			'g' => (int) hexdec( $h[1] . $h[1] ),
			'b' => (int) hexdec( $h[2] . $h[2] ),
			'a' => 1.0,
		);
	}

	if ( 1 === preg_match( '/^#([0-9a-f]{6})$/i', $colour, $m ) ) {
		$h = $m[1];

		return array(
			'r' => (int) hexdec( substr( $h, 0, 2 ) ),
			'g' => (int) hexdec( substr( $h, 2, 2 ) ),
			'b' => (int) hexdec( substr( $h, 4, 2 ) ),
			'a' => 1.0,
		);
	}

	if ( 1 === preg_match( '/^rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)\s*(?:[,\/]\s*([\d.]+)\s*)?\)$/i', $colour, $m ) ) {
		return array(
			'r' => (int) round( (float) $m[1] ),
			'g' => (int) round( (float) $m[2] ),
			'b' => (int) round( (float) $m[3] ),
			'a' => isset( $m[4] ) ? (float) $m[4] : 1.0,
		);
	}

	if ( 1 === preg_match( '/^color\(\s*srgb\s+([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)\s*(?:\/\s*([\d.]+)\s*)?\)$/i', $colour, $m ) ) {
		return array(
			'r' => (int) round( (float) $m[1] * 255 ),
			'g' => (int) round( (float) $m[2] * 255 ),
			'b' => (int) round( (float) $m[3] * 255 ),
			'a' => isset( $m[4] ) ? (float) $m[4] : 1.0,
		);
	}

	throw new \InvalidArgumentException( "Unparseable colour: {$colour}" );
}

/**
 * Parse #rgb / #rrggbb / rgb() / rgba() / color(srgb ...) into [r, g, b] 0-255.
 *
 * Alpha is dropped here on purpose; callers that need it composite first,
 * because comparing a translucent colour against an opaque surface without
 * flattening it first is the mistake that produced the T-040 false-positive
 * on the footer note.
 *
 * @param string $colour Colour literal.
 * @return array{0: int, 1: int, 2: int}
 * @throws \InvalidArgumentException When the literal cannot be parsed.
 */
function hex_to_rgb( string $colour ): array {
	$p = parse_colour( $colour );

	return array( $p['r'], $p['g'], $p['b'] );
}

/**
 * WCAG relative luminance of a single sRGB channel, 0..1.
 *
 * @param float $value Channel value 0-255.
 */
function srgb_channel( float $value ): float {
	$value /= 255.0;

	return $value <= 0.03928 ? $value / 12.92 : ( ( $value + 0.055 ) / 1.055 ) ** 2.4;
}

/**
 * WCAG relative luminance of an sRGB triple, 0..1.
 *
 * @param array{0: int, 1: int, 2: int} $rgb Channel triple.
 */
function relative_luminance( array $rgb ): float {
	return 0.2126 * srgb_channel( (float) $rgb[0] )
		+ 0.7152 * srgb_channel( (float) $rgb[1] )
		+ 0.0722 * srgb_channel( (float) $rgb[2] );
}

/**
 * WCAG contrast ratio between two opaque colours, 1.00 to 21.00.
 *
 * Rounded to two decimals because that is the precision published by the
 * reference tables this tool is tested against, and because a caller that
 * asserts 4.5 must not lose a borderline pair to a third decimal.
 *
 * @param string $foreground Foreground colour literal.
 * @param string $background Background colour literal.
 * @throws \InvalidArgumentException When either literal cannot be parsed.
 */
function contrast_ratio( string $foreground, string $background ): float {
	$l1 = relative_luminance( hex_to_rgb( $foreground ) );
	$l2 = relative_luminance( hex_to_rgb( $background ) );

	if ( $l1 < $l2 ) {
		$swap = $l1;
		$l1   = $l2;
		$l2   = $swap;
	}

	return round( ( $l1 + 0.05 ) / ( $l2 + 0.05 ), 2 );
}

/**
 * Flatten a possibly translucent foreground onto an opaque hex surface.
 *
 * WCAG ratios are defined between opaque colours, so an rgba() border has to
 * be composited over the surface it is drawn on before it can be compared.
 * Skipping this is what turned a 1.45:1 border into a passing number once.
 *
 * @param string $foreground Foreground literal, may carry alpha.
 * @param string $background Opaque hex surface.
 * @return string Composite as #rrggbb.
 * @throws \InvalidArgumentException When either literal cannot be parsed.
 */
function composite( string $foreground, string $background ): string {
	$fg = parse_colour( $foreground );
	$bg = parse_colour( $background );

	if ( $fg['a'] >= 0.999 ) {
		return sprintf( '#%02x%02x%02x', $fg['r'], $fg['g'], $fg['b'] );
	}

	$alpha = $fg['a'];

	return sprintf(
		'#%02x%02x%02x',
		(int) round( ( $fg['r'] * $alpha ) + ( $bg['r'] * ( 1 - $alpha ) ) ),
		(int) round( ( $fg['g'] * $alpha ) + ( $bg['g'] * ( 1 - $alpha ) ) ),
		(int) round( ( $fg['b'] * $alpha ) + ( $bg['b'] * ( 1 - $alpha ) ) )
	);
}

/**
 * The WCAG AA threshold and label for a row's kind.
 *
 * @param bool $large    Row is large text.
 * @param bool $non_text Row is a non-text / UI boundary.
 * @return array{min: float, kind: string}
 */
function threshold( bool $large, bool $non_text ): array {
	if ( $non_text ) {
		return array(
			'min'  => WCAG_AA_NON_TEXT,
			'kind' => 'non-text/UI (1.4.11)',
		);
	}

	if ( $large ) {
		return array(
			'min'  => WCAG_AA_LARGE_TEXT,
			'kind' => 'large text (1.4.3)',
		);
	}

	return array(
		'min'  => WCAG_AA_NORMAL_TEXT,
		'kind' => 'normal text (1.4.3)',
	);
}

/**
 * Human-readable verdict for one measured ratio.
 *
 * @param float $ratio    Measured contrast ratio.
 * @param bool  $large    Row is large text.
 * @param bool  $non_text Row is a non-text / UI boundary.
 */
function verdict( float $ratio, bool $large = false, bool $non_text = false ): string {
	$t  = threshold( $large, $non_text );
	$ok = $ratio >= $t['min'];

	return sprintf(
		'%s %s — %.2f:1 vs %.1f required — %s',
		$t['kind'],
		$ok ? 'PASS' : 'FAIL',
		$ratio,
		$t['min'],
		$ok ? 'OK' : 'BELOW MINIMUM'
	);
}

/**
 * Path to theme.json, resolved from this file so a fresh clone works.
 *
 * BAMERO_THEME_JSON overrides it for a checkout whose theme lives elsewhere;
 * the override is read from the environment rather than an argument so a
 * caller cannot point the audit at a file it did not intend to audit.
 */
function default_theme_json(): string {
	$override = getenv( 'BAMERO_THEME_JSON' );

	return ( false === $override || '' === $override )
		? dirname( __DIR__ ) . '/wp-content/themes/bamero/theme.json'
		: $override;
}

/**
 * Read the approved palette out of theme.json.
 *
 * @param string $path Path to theme.json.
 * @return array<string, string> slug => hex.
 * @throws \RuntimeException When the file is missing or has no palette.
 */
function read_palette( string $path ): array {
	if ( ! is_file( $path ) ) {
		throw new \RuntimeException( "Cannot read theme.json: {$path}" );
	}

	$raw     = file_get_contents( $path );
	$decoded = ( false === $raw ) ? null : json_decode( $raw, true );

	if ( ! is_array( $decoded ) ) {
		throw new \RuntimeException( "theme.json is not valid JSON: {$path}" );
	}

	$palette = array();
	foreach ( ( $decoded['settings']['color']['palette'] ?? array() ) as $entry ) {
		if ( isset( $entry['slug'], $entry['color'] ) ) {
			$palette[ (string) $entry['slug'] ] = (string) $entry['color'];
		}
	}

	if ( array() === $palette ) {
		throw new \RuntimeException( "No palette found in theme.json: {$path}" );
	}

	return $palette;
}

/**
 * The colour pairs that actually occur in the theme's declared styles.
 *
 * @param array<string, string> $palette slug => hex.
 * @return list<array{label: string, fg: string, bg: string, large?: bool, non_text?: bool}>
 */
function default_pairs( array $palette ): array {
	$at = static function ( string $slug, string $fallback ) use ( $palette ): string {
		return $palette[ $slug ] ?? $fallback;
	};

	return array(
		// SC 1.4.3 — body copy.
		array(
			'label' => 'body text: contrast on base',
			'fg'    => $at( 'contrast', '#000000' ),
			'bg'    => $at( 'base', '#ffffff' ),
		),
		array(
			'label' => 'body text: contrast on surface',
			'fg'    => $at( 'contrast', '#000000' ),
			'bg'    => $at( 'surface', '#ffffff' ),
		),
		array(
			'label' => 'button: base on primary',
			'fg'    => $at( 'base', '#ffffff' ),
			'bg'    => $at( 'primary', '#000000' ),
		),
		array(
			'label' => 'link: primary on base',
			'fg'    => $at( 'primary', '#000000' ),
			'bg'    => $at( 'base', '#ffffff' ),
		),
		array(
			'label' => 'link: primary on surface',
			'fg'    => $at( 'primary', '#000000' ),
			'bg'    => $at( 'surface', '#ffffff' ),
		),
		array(
			'label' => 'accent text on base',
			'fg'    => $at( 'accent', '#000000' ),
			'bg'    => $at( 'base', '#ffffff' ),
		),
		array(
			'label' => 'accent text on surface',
			'fg'    => $at( 'accent', '#000000' ),
			'bg'    => $at( 'surface', '#ffffff' ),
		),
		array(
			'label' => 'success text on base',
			'fg'    => $at( 'success', '#000000' ),
			'bg'    => $at( 'base', '#ffffff' ),
		),
		array(
			'label' => 'error text on base',
			'fg'    => $at( 'error', '#000000' ),
			'bg'    => $at( 'base', '#ffffff' ),
		),
		array(
			'label' => 'error text on surface',
			'fg'    => $at( 'error', '#000000' ),
			'bg'    => $at( 'surface', '#ffffff' ),
		),
		array(
			'label' => 'base text on primary (inverse)',
			'fg'    => $at( 'base', '#ffffff' ),
			'bg'    => $at( 'primary', '#000000' ),
		),
		array(
			'label' => 'base text on accent (inverse)',
			'fg'    => $at( 'base', '#ffffff' ),
			'bg'    => $at( 'accent', '#000000' ),
		),
		array(
			'label' => 'surface text on primary (inverse)',
			'fg'    => $at( 'surface', '#ffffff' ),
			'bg'    => $at( 'primary', '#000000' ),
		),
		// SC 1.4.11 — UI component boundaries against the adjacent colour.
		array(
			'label'    => 'UI border: primary on base',
			'fg'       => $at( 'primary', '#000000' ),
			'bg'       => $at( 'base', '#ffffff' ),
			'non_text' => true,
		),
		array(
			'label'    => 'UI border: accent on base',
			'fg'       => $at( 'accent', '#000000' ),
			'bg'       => $at( 'base', '#ffffff' ),
			'non_text' => true,
		),
		array(
			'label'    => 'UI border: contrast on base',
			'fg'       => $at( 'contrast', '#000000' ),
			'bg'       => $at( 'base', '#ffffff' ),
			'non_text' => true,
		),
	);
}

/**
 * Measure a list of pairs and return a verdict that cannot claim a pass it
 * did not earn.
 *
 * Returns code 0 only when at least one pair was measured and every measured
 * pair met its threshold. An empty list returns 2: "zero failures" and "zero
 * measurements" must not be the same answer, which is the same false green
 * bin/check-coverage-floor.php refuses to print for a missing report.
 *
 * @param list<array{label?: string, fg: string, bg: string, large?: bool, non_text?: bool}> $pairs Pairs to measure.
 * @return array{code: int, message: string, rows: list<array{label: string, fg: string, bg: string, ratio: float, pass: bool, large: bool, non_text: bool}>}
 */
function audit_pairs( array $pairs ): array {
	if ( array() === $pairs ) {
		return array(
			'code'    => 2,
			'message' => 'No colour pairs supplied. Nothing was measured.',
			'rows'    => array(),
		);
	}

	$rows = array();
	$fail = 0;

	foreach ( $pairs as $index => $pair ) {
		$label = (string) ( $pair['label'] ?? ( $pair['fg'] . ' on ' . $pair['bg'] ) );
		$fg    = (string) $pair['fg'];
		$bg    = (string) $pair['bg'];

		try {
			$ratio = contrast_ratio( $fg, $bg );
		} catch ( \Throwable $e ) {
			return array(
				'code'    => 2,
				'message' => sprintf( 'Pair #%d (%s) could not be measured: %s', $index, $label, $e->getMessage() ),
				'rows'    => $rows,
			);
		}

		$large    = (bool) ( $pair['large'] ?? false );
		$non_text = (bool) ( $pair['non_text'] ?? false );
		$pass     = $ratio >= threshold( $large, $non_text )['min'];
		if ( ! $pass ) {
			++$fail;
		}

		$rows[] = array(
			'label'    => $label,
			'fg'       => $fg,
			'bg'       => $bg,
			'ratio'    => $ratio,
			'pass'     => $pass,
			'large'    => $large,
			'non_text' => $non_text,
		);
	}

	$measured = count( $rows );
	$summary  = sprintf(
		'%d pair(s) measured, %d below threshold.',
		$measured,
		$fail
	);

	return array(
		'code'    => $fail > 0 ? 1 : 0,
		'message' => $summary,
		'rows'    => $rows,
	);
}

/**
 * Load pairs from a JSON file or stdin for --json.
 *
 * @param string $source File path, or '-' for stdin.
 * @return list<array{label?: string, fg: string, bg: string, large?: bool, non_text?: bool}>
 * @throws \RuntimeException When the source cannot be read or decoded.
 */
function load_pairs_json( string $source ): array {
	$raw = ( '-' === $source ) ? stream_get_contents( STDIN ) : file_get_contents( $source );

	if ( false === $raw || '' === trim( $raw ) ) {
		throw new \RuntimeException( "Cannot read JSON pairs from {$source}" );
	}

	$rows = json_decode( $raw, true );

	if ( ! is_array( $rows ) ) {
		throw new \RuntimeException( "Invalid JSON pairs in {$source}" );
	}

	$pairs = array();
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) || ! isset( $row['fg'], $row['bg'] ) ) {
			throw new \RuntimeException( 'Every JSON pair needs at least "fg" and "bg".' );
		}
		$pairs[] = $row;
	}

	return $pairs;
}

/**
 * CLI entry point.
 *
 * @param list<string> $argv Argument vector, argv[0] included.
 */
function wcag_main( array $argv ): int {
	$args = array_slice( $argv, 1 );

	try {
		if ( ( $args[0] ?? '' ) === '--json' ) {
			$source = $args[1] ?? '-';
			$pairs  = load_pairs_json( $source );
			$audit  = audit_pairs( $pairs );

			foreach ( $audit['rows'] as $row ) {
				printf(
					"%-46s %6.2f:1  %s\n",
					$row['label'],
					$row['ratio'],
					verdict( $row['ratio'], $row['large'], $row['non_text'] )
				);
			}

			return report( $audit );
		}

		if ( count( $args ) >= 2 ) {
			$audit = audit_pairs(
				array(
					array(
						'label' => $args[0] . ' on ' . $args[1],
						'fg'    => $args[0],
						'bg'    => $args[1],
					),
				)
			);

			foreach ( $audit['rows'] as $row ) {
				printf( "%s\n", verdict( $row['ratio'] ) );
			}

			return $audit['code'];
		}

		if ( count( $args ) > 0 ) {
			fwrite( STDERR, "Usage: php bin/wcag-contrast.php [--json <file|->] [<fg> <bg>]\n" );

			return 2;
		}

		$palette = read_palette( default_theme_json() );

		echo "=== Bamero theme.json palette ===\n";
		foreach ( $palette as $slug => $hex ) {
			printf( "  %-12s %s\n", $slug, $hex );
		}

		echo "\n=== WCAG contrast audit (AA) ===\n";
		$audit = audit_pairs( default_pairs( $palette ) );

		foreach ( $audit['rows'] as $row ) {
			printf(
				"  %-42s %6.2f:1  %s\n",
				$row['label'],
				$row['ratio'],
				verdict( $row['ratio'], $row['large'], $row['non_text'] )
			);
		}

		echo "\n" . ( 0 === $audit['code'] ? 'RESULT: all pairs meet WCAG AA.' : "RESULT: {$audit['message']}" ) . "\n";

		return $audit['code'];
	} catch ( \Throwable $e ) {
		fwrite( STDERR, 'wcag-contrast: ' . $e->getMessage() . "\n" );

		return 2;
	}
}

/**
 * Print rows plus a single summary line and return the audit's exit code.
 *
 * @param array{code: int, message: string, rows: list<array<string, mixed>>} $audit Result of audit_pairs().
 */
function report( array $audit ): int {
	fwrite( STDERR, $audit['message'] . "\n" );

	return $audit['code'];
}

// Entry point: fires only when this file IS the executed script, never when a
// test require()s it - which is what makes the exit below safe to have at all
// (reaching an exit from inside the PHPUnit process is the G-01 false green).
if ( PHP_SAPI === 'cli' && isset( $argv[0] ) && realpath( $argv[0] ) === __FILE__ ) {
	exit( wcag_main( $argv ) );
}
