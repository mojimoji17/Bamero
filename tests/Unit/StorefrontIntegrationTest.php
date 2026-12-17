<?php
/**
 * Unit tests for StorefrontIntegration.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Commerce\StorefrontIntegration;
use PHPUnit\Framework\TestCase;

final class StorefrontIntegrationTest extends TestCase {

	public function test_formats_unit_price_html_for_valid_volume_and_weight(): void {
		$volume_html = StorefrontIntegration::format_unit_price_html( 250000.0, 500.0, 'ml' );
		$this->assertStringContainsString( 'bamero-unit-price', $volume_html );
		$this->assertStringContainsString( '500,000', $volume_html );
		$this->assertStringContainsString( 'لیتر', $volume_html );

		$weight_html = StorefrontIntegration::format_unit_price_html( 120000.0, 250.0, 'g' );
		$this->assertStringContainsString( '480,000', $weight_html );
		$this->assertStringContainsString( 'کیلوگرم', $weight_html );
	}

	public function test_returns_empty_unit_price_html_for_missing_or_invalid_data(): void {
		$this->assertSame( '', StorefrontIntegration::format_unit_price_html( 100000.0, 0.0, 'l' ) );
		$this->assertSame( '', StorefrontIntegration::format_unit_price_html( 100000.0, 1.0, '' ) );
		$this->assertSame( '', StorefrontIntegration::format_unit_price_html( -10.0, 1.0, 'kg' ) );
	}

	public function test_builds_coverage_calculator_html_only_for_valid_data(): void {
		$html = StorefrontIntegration::build_coverage_calculator_html( 10.0, 4.0, 'L' );
		$this->assertStringContainsString( 'bamero-coverage-estimator', $html );
		$this->assertStringContainsString( 'data-coverage="10"', $html );
		$this->assertStringContainsString( 'data-package="4"', $html );
		$this->assertStringContainsString( 'محاسبه‌گر پوشش‌دهی', $html );

		$this->assertSame( '', StorefrontIntegration::build_coverage_calculator_html( 0.0, 4.0, 'L' ) );
		$this->assertSame( '', StorefrontIntegration::build_coverage_calculator_html( 10.0, 0.0, 'L' ) );
		$this->assertSame( '', StorefrontIntegration::build_coverage_calculator_html( 10.0, 4.0, 'invalid' ) );
	}
}
