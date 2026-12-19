<?php
/**
 * Regression tests for the first go-live remediation batch.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class GoLiveStepOneTest extends TestCase {

	private static string $root;

	public static function setUpBeforeClass(): void {
		self::$root = dirname( __DIR__, 2 );
	}

	private function read( string $relative ): string {
		$path = self::$root . '/' . $relative;

		$this->assertFileExists( $path );

		$contents = file_get_contents( $path );
		$this->assertIsString( $contents );

		return $contents;
	}

	public function test_product_taxonomy_prefixes_are_persian(): void {
		$template = $this->read( 'wp-content/themes/bamero/templates/single-product.html' );

		$this->assertStringContainsString( '"prefix":"دسته‌بندی: "', $template );
		$this->assertStringContainsString( '"prefix":"برچسب‌ها: "', $template );
		$this->assertStringNotContainsString( '"prefix":"Category: "', $template );
		$this->assertStringNotContainsString( '"prefix":"Tags: "', $template );
	}

	public function test_product_collection_templates_show_twelve_products(): void {
		$templates = array(
			'wp-content/themes/bamero/templates/archive-product.html',
			'wp-content/themes/bamero/templates/product-search-results.html',
		);

		foreach ( $templates as $path ) {
			$template = $this->read( $path );

			$this->assertStringContainsString( '"perPage":12', $template, $path );
			$this->assertStringNotContainsString( '"perPage":10', $template, $path );
		}
	}

	public function test_composer_description_reports_candidate_auth_verification_pending(): void {
		$composer = json_decode(
			$this->read( 'composer.json' ),
			true,
			512,
			JSON_THROW_ON_ERROR
		);

		$this->assertIsArray( $composer );
		$description = (string) ( $composer['description'] ?? '' );

		$this->assertStringContainsString( 'customer SMS OTP authentication via Melipayamak', $description );
		$this->assertStringContainsString( 'provider staging verification pending', $description );
		$this->assertStringNotContainsString( 'Authentication is DEFERRED', $description );
		$this->assertStringNotContainsString( 'intentionally not implemented', $description );
		$this->assertStringNotContainsString( 'SMS OTP + TOTP authentication', $description );
	}

	public function test_security_policy_links_to_the_official_asvs_release(): void {
		$security = $this->read( 'SECURITY.md' );

		$this->assertStringContainsString( 'OWASP ASVS 5.0.0 V6.6.1', $security );
		$this->assertStringContainsString(
			'https://github.com/OWASP/ASVS/blob/v5.0.0_release/5.0/en/0x15-V6-Authentication.md',
			$security
		);
		$this->assertStringNotContainsString( '[citation:2][citation:14]', $security );
	}
}
