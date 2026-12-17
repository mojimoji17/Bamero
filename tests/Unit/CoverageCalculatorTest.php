<?php
/**
 * Unit tests for CoverageCalculator.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Commerce\CoverageCalculator;
use PHPUnit\Framework\TestCase;

final class CoverageCalculatorTest extends TestCase {

	public function test_calculates_required_units_and_rounds_packages_up(): void {
		$result = CoverageCalculator::calculate( 45.0, 10.0, 4.0 );

		$this->assertNotNull( $result );
		$this->assertSame( 4.5, $result['required_units'] );
		$this->assertSame( 2, $result['packages_needed'] );
	}

	public function test_exact_multiple_does_not_over_round(): void {
		$result = CoverageCalculator::calculate( 40.0, 10.0, 4.0 );

		$this->assertNotNull( $result );
		$this->assertSame( 4.0, $result['required_units'] );
		$this->assertSame( 1, $result['packages_needed'] );
	}

	public function test_rejects_missing_or_invalid_coverage_data(): void {
		$this->assertNull( CoverageCalculator::calculate( 0.0, 10.0, 4.0 ) );
		$this->assertNull( CoverageCalculator::calculate( 20.0, 0.0, 4.0 ) );
		$this->assertNull( CoverageCalculator::calculate( 20.0, 10.0, 0.0 ) );
		$this->assertNull( CoverageCalculator::calculate( -5.0, 10.0, 4.0 ) );
		$this->assertNull( CoverageCalculator::calculate( INF, 10.0, 4.0 ) );
		$this->assertNull( CoverageCalculator::calculate( 1.0e308, 1.0e-308, 4.0 ) );
		$this->assertNull( CoverageCalculator::calculate( 1.0e20, 1.0, 1.0 ) );
	}
}
