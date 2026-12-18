<?php
/**
 * Unit tests for UnitPriceCalculator.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Commerce\UnitPriceCalculator;
use PHPUnit\Framework\TestCase;

final class UnitPriceCalculatorTest extends TestCase {

	public function test_converts_milliliters_to_liters(): void {
		$result = UnitPriceCalculator::calculate( 250000.0, 500.0, 'ml' );

		$this->assertNotNull( $result );
		$this->assertSame( 500000.0, $result['unit_price'] );
		$this->assertSame( 'L', $result['base_unit'] );
		$this->assertSame( 0.5, $result['normalized_quantity'] );
	}

	public function test_converts_grams_to_kilograms(): void {
		$result = UnitPriceCalculator::calculate( 120000.0, 250.0, 'G' );

		$this->assertNotNull( $result );
		$this->assertSame( 480000.0, $result['unit_price'] );
		$this->assertSame( 'kg', $result['base_unit'] );
		$this->assertSame( 0.25, $result['normalized_quantity'] );
	}

	public function test_handles_sale_or_variation_effective_price(): void {
		$regular = UnitPriceCalculator::calculate( 400000.0, 4.0, 'l' );
		$sale    = UnitPriceCalculator::calculate( 320000.0, 4.0, 'l' );

		$this->assertNotNull( $regular );
		$this->assertNotNull( $sale );
		$this->assertSame( 100000.0, $regular['unit_price'] );
		$this->assertSame( 80000.0, $sale['unit_price'] );
	}

	public function test_rejects_invalid_or_incompatible_inputs(): void {
		$this->assertNull( UnitPriceCalculator::calculate( -1.0, 1.0, 'l' ) );
		$this->assertNull( UnitPriceCalculator::calculate( 100.0, 0.0, 'l' ) );
		$this->assertNull( UnitPriceCalculator::calculate( 100.0, -2.0, 'kg' ) );
		$this->assertNull( UnitPriceCalculator::calculate( 100.0, 1.0, 'meter' ) );
		$this->assertNull( UnitPriceCalculator::calculate( 100.0, 1.0, '' ) );
		$this->assertNull( UnitPriceCalculator::calculate( INF, 1.0, 'l' ) );
		$this->assertNull( UnitPriceCalculator::calculate( PHP_FLOAT_MAX, 1.0e-308, 'l' ) );
	}
}
