<?php
/**
 * Unit tests for RialConverter.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Commerce\RialConverter;
use PHPUnit\Framework\TestCase;

final class RialConverterTest extends TestCase {

	public function test_converts_irr_to_integer_rial(): void {
		$this->assertSame( 150000, RialConverter::to_rial( 150000, 'IRR' ) );
		$this->assertSame( 150000, RialConverter::to_rial( ' 150000 ', 'irr' ) );
	}

	public function test_converts_irt_toman_to_integer_rial(): void {
		$this->assertSame( 150000, RialConverter::to_rial( 15000, 'IRT' ) );
		$this->assertSame( 150000, RialConverter::to_rial( '15000', 'irt' ) );
		$this->assertSame( 155, RialConverter::to_rial( 15.5, 'IRT' ) );
	}

	public function test_rejects_unsupported_currency(): void {
		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'Unsupported currency' );

		RialConverter::to_rial( 100, 'USD' );
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'invalid_amount_provider' )]
	public function test_rejects_invalid_or_non_positive_amounts( int|float|string $amount ): void {
		$this->expectException( \InvalidArgumentException::class );

		RialConverter::to_rial( $amount, 'IRR' );
	}

	/**
	 * @return array<string, list<mixed>>
	 */
	public static function invalid_amount_provider(): array {
		return array(
			'zero int'     => array( 0 ),
			'negative'     => array( -500 ),
			'zero float'   => array( 0.0 ),
			'empty string' => array( '' ),
			'non-numeric'  => array( 'abc' ),
			'nan'          => array( NAN ),
			'inf'          => array( INF ),
		);
	}

	public function test_is_supported_currency(): void {
		$this->assertTrue( RialConverter::is_supported_currency( 'IRR' ) );
		$this->assertTrue( RialConverter::is_supported_currency( 'irt' ) );
		$this->assertFalse( RialConverter::is_supported_currency( 'EUR' ) );
	}

	/**
	 * The last line of defence: a positive amount that ROUNDS to zero Rial.
	 *
	 * Everything above it passes - the currency is supported, the amount is
	 * numeric, finite and greater than zero - so only the post-rounding check
	 * can refuse it. Without it the payment boundary would receive 0 Rial.
	 *
	 * Input:    to_rial( 0.4, 'IRR' ): positive, numeric, supported, rounds to 0
	 * Action:   RialConverter::to_rial()
	 * Expected: InvalidArgumentException naming the converted amount
	 * Actual:   see assertions below
	 */
	public function test_rejects_an_amount_that_rounds_to_zero_rial(): void {
		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'Converted Rial amount must be greater than zero' );

		RialConverter::to_rial( 0.4, 'IRR' );
	}
}
