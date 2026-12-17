<?php
/**
 * Unit tests for StorefrontIntegration.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Commerce\StorefrontIntegration;
use Bamero\Tests\Support\WpStubs;
use PHPUnit\Framework\TestCase;

final class StorefrontIntegrationTest extends TestCase {

	public function test_formats_unit_price_html_for_valid_volume_and_weight(): void {
		$volume_html = StorefrontIntegration::format_unit_price_html( 250000.0, 500.0, 'ml' );
		$this->assertStringContainsString( 'bamero-unit-price', $volume_html );
		$this->assertStringContainsString( '۵۰۰٬۰۰۰', $volume_html );
		$this->assertStringContainsString( 'لیتر', $volume_html );

		$weight_html = StorefrontIntegration::format_unit_price_html( 120000.0, 250.0, 'g' );
		$this->assertStringContainsString( '۴۸۰٬۰۰۰', $weight_html );
		$this->assertStringContainsString( 'کیلوگرم', $weight_html );
	}

	public function test_returns_empty_unit_price_html_for_missing_or_invalid_data(): void {
		$this->assertSame( '', StorefrontIntegration::format_unit_price_html( 100000.0, 0.0, 'l' ) );
		$this->assertSame( '', StorefrontIntegration::format_unit_price_html( 100000.0, 1.0, '' ) );
		$this->assertSame( '', StorefrontIntegration::format_unit_price_html( -10.0, 1.0, 'kg' ) );
	}

	public function test_builds_coverage_calculator_html_only_for_valid_data(): void {
		$html = StorefrontIntegration::build_coverage_calculator_html( 10.0, 4.0, 'L', 'برگه رسمی سازنده' );
		$this->assertStringContainsString( 'bamero-coverage-estimator', $html );
		$this->assertStringContainsString( 'data-coverage="10"', $html );
		$this->assertStringContainsString( 'data-package="4"', $html );
		$this->assertStringContainsString( 'محاسبه‌گر پوشش‌دهی', $html );
		$this->assertStringContainsString( 'برگه رسمی سازنده', $html );
		$this->assertStringContainsString( 'aria-live="polite"', $html );
		$punctuated_source = StorefrontIntegration::build_coverage_calculator_html( 10.0, 4.0, 'L', 'Manufacturer datasheet.' );
		$this->assertStringContainsString( 'Manufacturer datasheet.</p>', $punctuated_source );
		$escaped_source = StorefrontIntegration::build_coverage_calculator_html( 10.0, 4.0, 'L', '<img src=x onerror=alert(1)>' );
		$this->assertStringContainsString( '&lt;img', $escaped_source );
		$this->assertStringNotContainsString( '<img', $escaped_source );

		$this->assertSame( '', StorefrontIntegration::build_coverage_calculator_html( 0.0, 4.0, 'L', 'source' ) );
		$this->assertSame( '', StorefrontIntegration::build_coverage_calculator_html( 10.0, 0.0, 'L', 'source' ) );
		$this->assertSame( '', StorefrontIntegration::build_coverage_calculator_html( 10.0, 4.0, 'invalid', 'source' ) );
		$this->assertSame( '', StorefrontIntegration::build_coverage_calculator_html( 10.0, 4.0, 'L' ) );
		$this->assertSame( '', StorefrontIntegration::build_coverage_calculator_html( INF, 4.0, 'L', 'source' ) );
	}

	public function test_price_html_uses_current_effective_variation_price_and_parent_pack_data(): void {
		$product = new class() {
			public function get_id(): int {
				return 22;
			}

			public function get_price(): string {
				return '320000';
			}

			public function get_meta( string $key, bool $single ): string {
				return '';
			}

			public function get_parent_id(): int {
				return 11;
			}
		};
		WpStubs::$post_meta[11][ StorefrontIntegration::META_PACKAGE_QUANTITY ] = '4';
		WpStubs::$post_meta[11][ StorefrontIntegration::META_PACKAGE_UNIT ]     = 'l';

		$html = StorefrontIntegration::append_unit_price_html( '<span>320,000</span>', $product );

		$this->assertStringContainsString( '۸۰٬۰۰۰', $html );
		$this->assertStringContainsString( 'لیتر', $html );
	}

	public function test_variable_product_unit_range_uses_sale_aware_variation_prices(): void {
		$product = new class() {
			public function get_id(): int {
				return 33;
			}

			public function get_price(): string {
				return '80000';
			}

			public function is_type( string $type ): bool {
				return 'variable' === $type;
			}

			public function get_meta( string $key, bool $single ): string {
				return StorefrontIntegration::META_PACKAGE_QUANTITY === $key ? '4' : 'l';
			}

			/** @return array{price: array<int, string>} */
			public function get_variation_prices( bool $for_display ): array {
				return array(
					'price' => array(
						21 => '320000',
						22 => '400000',
					),
				);
			}
		};

		$html = StorefrontIntegration::append_unit_price_html( '<span>80,000–100,000</span>', $product );

		$this->assertStringContainsString( '۸۰٬۰۰۰ تا ۱۰۰٬۰۰۰', $html );
		$this->assertStringContainsString( 'لیتر', $html );
	}

	public function test_admin_save_validates_values_and_requires_edit_capability(): void {
		WpStubs::reset();
		WpStubs::$can_edit_posts                               = true;
		$_POST[ StorefrontIntegration::META_PACKAGE_QUANTITY ] = '2.5';
		$_POST[ StorefrontIntegration::META_PACKAGE_UNIT ]     = 'kg';
		$_POST[ StorefrontIntegration::META_COVERAGE_M2 ]      = '8';
		$_POST[ StorefrontIntegration::META_COVERAGE_SOURCE ]  = 'Manufacturer datasheet';
		StorefrontIntegration::save_product_fields( 91 );
		$this->assertSame( 2.5, WpStubs::$post_meta[91][ StorefrontIntegration::META_PACKAGE_QUANTITY ] );
		$this->assertSame( 'kg', WpStubs::$post_meta[91][ StorefrontIntegration::META_PACKAGE_UNIT ] );
		$this->assertSame( 8.0, WpStubs::$post_meta[91][ StorefrontIntegration::META_COVERAGE_M2 ] );

		$_POST[ StorefrontIntegration::META_PACKAGE_QUANTITY ] = '4oops';
		$_POST[ StorefrontIntegration::META_PACKAGE_UNIT ]     = 'cubic-meter';
		$_POST[ StorefrontIntegration::META_COVERAGE_M2 ]      = 'INF';
		StorefrontIntegration::save_product_fields( 92 );
		$this->assertSame( '', WpStubs::$post_meta[92][ StorefrontIntegration::META_PACKAGE_QUANTITY ] );
		$this->assertSame( '', WpStubs::$post_meta[92][ StorefrontIntegration::META_PACKAGE_UNIT ] );
		$this->assertSame( '', WpStubs::$post_meta[92][ StorefrontIntegration::META_COVERAGE_M2 ] );

		WpStubs::$can_edit_posts = false;
		StorefrontIntegration::save_product_fields( 93 );
		$this->assertArrayNotHasKey( 93, WpStubs::$post_meta );
		unset(
			$_POST[ StorefrontIntegration::META_PACKAGE_QUANTITY ],
			$_POST[ StorefrontIntegration::META_PACKAGE_UNIT ],
			$_POST[ StorefrontIntegration::META_COVERAGE_M2 ],
			$_POST[ StorefrontIntegration::META_COVERAGE_SOURCE ]
		);
	}
}
