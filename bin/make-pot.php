<?php
/**
 * Generate languages/<textdomain>.pot from the theme's translatable calls.
 *
 * Run: php bin/make-pot.php
 *
 * Kept in the repository (rather than hand-editing the .pot) so the template
 * is reproducible and tests/Unit/ThemeStructureTest.php can prove the committed
 * file is in sync with the source strings.
 *
 * @package Bamero
 */

declare(strict_types=1);

namespace Bamero\Tools;

// CLI-only tool: the entry point is guarded by PHP_SAPI === 'cli', it reads and
// writes files inside this repository, and its printf() writes a status line to
// a terminal. esc_html() and WP_Filesystem do not exist in that context, and
// escaping terminal output would be wrong. Excluded for this file only.
// phpcs:disable WordPress.Security.EscapeOutput

/**
 * Functions whose first argument is the msgid and whose last is the text domain.
 *
 * @var list<string>
 */
const TRANSLATE_FUNCTIONS = array(
	'__',
	'_e',
	'esc_html__',
	'esc_html_e',
	'esc_attr__',
	'esc_attr_e',
);

/**
 * Recursively collect PHP files under a directory.
 *
 * @return list<string> Absolute paths, sorted.
 */
function php_files( string $dir ): array {
	if ( ! is_dir( $dir ) ) {
		return array();
	}

	$out = array();
	foreach ( (array) scandir( $dir ) as $entry ) {
		if ( '.' === $entry || '..' === $entry ) {
			continue;
		}
		$path = $dir . '/' . $entry;
		if ( is_dir( $path ) ) {
			$out = array_merge( $out, php_files( $path ) );
		} elseif ( str_ends_with( $path, '.php' ) ) {
			$out[] = $path;
		}
	}

	sort( $out );

	return $out;
}

/**
 * Extract translatable strings from one PHP source file.
 *
 * Only literal single-quoted msgids are collected; anything built at runtime
 * is deliberately skipped rather than guessed at.
 *
 * @return list<array{file: string, line: int, msgid: string}>
 */
function extract_from_file( string $path, string $root ): array {
	$source = file_get_contents( $path );
	if ( false === $source ) {
		return array();
	}

	$rel   = str_starts_with( $path, $root ) ? ltrim( substr( $path, strlen( $root ) ), '/' ) : $path;
	$found = array();
	// msgid => space-separated list of "#:" references, first occurrence included.
	// Kept apart from $found so the entry shapes stay exact for static analysis.
	$refs = array();

	foreach ( TRANSLATE_FUNCTIONS as $fn ) {
		$pattern = '/\b' . preg_quote( $fn, '/' ) . '\s*\(\s*(\'(?:[^\'\\\\]|\\\\.)*\')\s*,\s*\'([^\']+)\'\s*\)/';

		if ( ! preg_match_all( $pattern, $source, $matches, PREG_OFFSET_CAPTURE ) ) {
			continue;
		}

		foreach ( $matches[0] as $i => $whole ) {
			$msgid = strip_single_quoted( $matches[1][ $i ][0] );
			$line  = substr_count( substr( $source, 0, $whole[1] ), "\n" ) + 1;
			$key   = $msgid;
			$ref   = $rel . ':' . $line;

			if ( isset( $refs[ $key ] ) ) {
				// Same msgid twice on one line (e.g. label + buttonText) must
				// not produce a duplicated "#:" reference.
				if ( ! in_array( $ref, explode( ' ', $refs[ $key ] ), true ) ) {
					$refs[ $key ] .= ' ' . $ref;
				}
				continue;
			}

			$refs[ $key ] = $ref;
			$found[]      = array(
				'file'  => $ref,
				'line'  => $line,
				'msgid' => $msgid,
			);
		}
	}

	// Fold every collected reference of a repeated msgid back into its first entry.
	$merged = array();
	foreach ( $found as $entry ) {
		$entry['file'] = $refs[ $entry['msgid'] ];
		$merged[]      = $entry;
	}

	return $merged;
}

/**
 * Unescape a single-quoted PHP string literal (minus the quotes).
 */
function strip_single_quoted( string $literal ): string {
	$inner = substr( $literal, 1, -1 );

	return str_replace( array( '\\\'', '\\\\' ), array( '\'', '\\' ), $inner );
}

/**
 * Encode a string as a POT msgid/msgstr body.
 */
function pot_quote( string $value ): string {
	$value = str_replace( array( '\\', '"', "\n", "\t" ), array( '\\\\', '\\"', '\\n', '\\t' ), $value );

	return '"' . $value . '"';
}

/**
 * Render the full POT document.
 *
 * @param list<array{file: string, line: int, msgid: string}> $entries
 */
function build_pot( array $entries, string $version ): string {
	$entries = array_values( array_unique( $entries, SORT_REGULAR ) );
	usort(
		$entries,
		// Order by file first, then by msgid, so the generated .pot is
		// deterministic and diffable. strcmp() returns 0 for "equal", which a
		// short ternary would read as "no answer" and silently drop.
		static function ( array $a, array $b ): int {
			$by_file = strcmp( $a['file'], $b['file'] );

			return 0 !== $by_file ? $by_file : strcmp( $a['msgid'], $b['msgid'] );
		}
	);

	$lines   = array();
	$lines[] = '# Copyright (C) ' . gmdate( 'Y' ) . ' Bamero Engineering';
	$lines[] = '# This file is distributed under the same license as the Bamero theme.';
	$lines[] = '#';
	$lines[] = '# Regenerate with: php bin/make-pot.php';
	$lines[] = '#';
	$lines[] = '#, fuzzy';
	$lines[] = 'msgid ""';
	$lines[] = 'msgstr ""';
	$lines[] = '"Project-Id-Version: Bamero ' . $version . '\\n"';
	$lines[] = '"Report-Msgid-Bugs-To: https://github.com/mojimoji17/Bamero/issues\\n"';
	$lines[] = '"POT-Creation-Date: ' . gmdate( 'Y-m-d H:i:s +0000' ) . '\\n"';
	$lines[] = '"MIME-Version: 1.0\\n"';
	$lines[] = '"Content-Type: text/plain; charset=UTF-8\\n"';
	$lines[] = '"Content-Transfer-Encoding: 8bit\\n"';
	$lines[] = '"X-Generator: Bamero bin/make-pot.php\\n"';
	$lines[] = '"Language: \\n"';
	$lines[] = '';

	foreach ( $entries as $entry ) {
		$lines[] = '#: ' . $entry['file'];
		$lines[] = 'msgid ' . pot_quote( $entry['msgid'] );
		$lines[] = 'msgstr ""';
		$lines[] = '';
	}

	return implode( "\n", $lines );
}

/**
 * Extract every translatable string from a theme directory.
 *
 * @return list<array{file: string, line: int, msgid: string}>
 */
function extract_theme_strings( string $theme_dir, string $root ): array {
	$entries = array();

	foreach ( php_files( $theme_dir ) as $file ) {
		$entries = array_merge( $entries, extract_from_file( $file, $root ) );
	}

	return $entries;
}

/**
 * CLI entry point.
 *
 * @param list<string> $argv
 */
function main( array $argv ): int {
	$root  = dirname( __DIR__ );
	$theme = $root . '/wp-content/themes/bamero';
	$out   = $theme . '/languages/bamero.pot';

	$entries = extract_theme_strings( $theme, $root );
	if ( array() === $entries ) {
		fwrite( STDERR, "No translatable strings found in {$theme}\n" );

		return 1;
	}

	if ( ! is_dir( dirname( $out ) ) && ! mkdir( dirname( $out ), 0755, true ) && ! is_dir( dirname( $out ) ) ) {
		fwrite( STDERR, 'Cannot create ' . dirname( $out ) . "\n" );

		return 1;
	}

	$version = '0.1.0';
	if ( preg_match( '/^[ \t]*\*?[ \t]*Version:[ \t]*(\S+)/m', (string) file_get_contents( $theme . '/style.css' ), $m ) ) {
		$version = $m[1];
	}

	file_put_contents( $out, build_pot( $entries, $version ) );
	printf( "Wrote %s (%d strings)\n", substr( $out, strlen( $root ) + 1 ), count( $entries ) );

	return 0;
}

if ( PHP_SAPI === 'cli' && isset( $argv[0] ) && realpath( $argv[0] ) === __FILE__ ) {
	exit( main( $argv ) );
}
