<?php
/**
 * Unit tests for Bamero theme metadata helpers and theme.json artifacts.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Theme\ThemeMetadata;
use PHPUnit\Framework\TestCase;

final class ThemeMetadataTest extends TestCase {

	public function test_normalize_version_accepts_non_empty_string(): void {
		$this->assertSame( '1.2.3', ThemeMetadata::normalize_version( ' 1.2.3 ' ) );
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'invalid_version_provider' )]
	public function test_normalize_version_falls_back_for_invalid_inputs( mixed $raw_version ): void {
		$this->assertSame( ThemeMetadata::DEFAULT_VERSION, ThemeMetadata::normalize_version( $raw_version ) );
	}

	/**
	 * @return array<string, list<mixed>>
	 */
	public static function invalid_version_provider(): array {
		return array(
			'empty string' => array( '' ),
			'whitespace'   => array( '   ' ),
			'false'        => array( false ),
			'null'         => array( null ),
			'array'        => array( array( '1.0.0' ) ),
			'integer'      => array( 100 ),
		);
	}

	public function test_theme_supports_includes_block_and_woocommerce_features(): void {
		$supports = ThemeMetadata::theme_supports();

		$this->assertContains( 'wp-block-styles', $supports );
		$this->assertContains( 'woocommerce', $supports );
		$this->assertContains( 'wc-product-gallery-zoom', $supports );
		$this->assertContains( 'wc-product-gallery-lightbox', $supports );
		$this->assertContains( 'wc-product-gallery-slider', $supports );
		$this->assertSame( array_values( array_unique( $supports ) ), $supports );
	}

	public function test_repository_theme_json_files_are_valid(): void {
		$parent_json = file_get_contents( __DIR__ . '/../../wp-content/themes/bamero/theme.json' );
		$child_json  = file_get_contents( __DIR__ . '/../../wp-content/themes/bamero-child/theme.json' );

		$this->assertIsString( $parent_json );
		$this->assertIsString( $child_json );
		$this->assertTrue( ThemeMetadata::validate_theme_json( $parent_json ) );
		$this->assertTrue( ThemeMetadata::validate_theme_json( $child_json ) );
	}

	public function test_validate_theme_json_rejects_invalid_payloads(): void {
		$this->assertFalse( ThemeMetadata::validate_theme_json( '{not-json' ) );
		$this->assertFalse( ThemeMetadata::validate_theme_json( '[]' ) );
		$this->assertFalse( ThemeMetadata::validate_theme_json( '{"version":1}' ) );
		$this->assertFalse( ThemeMetadata::validate_theme_json( '{"version":"2"}' ) );
		$this->assertFalse( ThemeMetadata::validate_theme_json( '{"version":2,"settings":"bad"}' ) );
		$this->assertFalse( ThemeMetadata::validate_theme_json( '{"version":2,"styles":"bad"}' ) );
	}

	/**
	 * Valid JSON that is not an object has to be refused by the is_array() guard.
	 *
	 * '{not-json' only proves the JsonException path; a bare number, string,
	 * boolean or null parses happily and reaches a different branch, one that
	 * would otherwise never run. theme.json is an object or it is nothing.
	 *
	 * Input:    '5', '"bamero"', 'null', 'true', '42.5' - all valid JSON
	 * Action:   ThemeMetadata::validate_theme_json()
	 * Expected: false from the non-array guard, not from the version check
	 * Actual:   see assertions below
	 */
	public function test_validate_theme_json_rejects_json_that_is_not_an_object(): void {
		$scalars = array(
			'integer' => '5',
			'string'  => '"bamero"',
			'null'    => 'null',
			'boolean' => 'true',
			'float'   => '42.5',
		);

		foreach ( $scalars as $kind => $payload ) {
			$this->assertFalse(
				ThemeMetadata::validate_theme_json( $payload ),
				"A valid JSON $kind payload was accepted as a theme.json."
			);
		}
	}
}
