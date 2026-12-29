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

	protected function setUp(): void {
		WpStubs::$post_meta               = array();
		WpStubs::$woocommerce_text_inputs = array();
		WpStubs::$woocommerce_selects     = array();
		WpStubs::$capability_checks       = array();
		$_POST                            = array();
	}

	protected function tearDown(): void {
		WpStubs::$post_meta               = array();
		WpStubs::$woocommerce_text_inputs = array();
		WpStubs::$woocommerce_selects     = array();
		WpStubs::$capability_checks       = array();
		$_POST                            = array();
	}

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
		$breakout_source = StorefrontIntegration::build_coverage_calculator_html( 10.0, 4.0, 'L', '"><img src=x onerror=alert(1)><script>alert(1)</script>' );
		$this->assertStringContainsString( '&quot;&gt;&lt;img', $breakout_source );
		$this->assertStringNotContainsString( '<img', $breakout_source );
		$this->assertStringNotContainsString( '<script', $breakout_source );

		$this->assertSame( '', StorefrontIntegration::build_coverage_calculator_html( 0.0, 4.0, 'L', 'source' ) );
		$this->assertSame( '', StorefrontIntegration::build_coverage_calculator_html( 10.0, 0.0, 'L', 'source' ) );
		$this->assertSame( '', StorefrontIntegration::build_coverage_calculator_html( 10.0, 4.0, 'invalid', 'source' ) );
		$this->assertSame( '', StorefrontIntegration::build_coverage_calculator_html( 10.0, 4.0, 'L' ) );
		$this->assertSame( '', StorefrontIntegration::build_coverage_calculator_html( INF, 4.0, 'L', 'source' ) );
	}

	/**
	 * F-04 regression: every rendered coverage calculator must carry unique IDs
	 * so multiple estimators on one page (loop, quick view) never collide and
	 * the label/input/note association stays intact.
	 */
	public function test_build_coverage_calculator_html_renders_unique_ids_per_instance(): void {
		$first  = StorefrontIntegration::build_coverage_calculator_html( 10.0, 4.0, 'L', 'Source one.' );
		$second = StorefrontIntegration::build_coverage_calculator_html( 10.0, 4.0, 'kg', 'Source two.' );

		$this->assertNotSame( $first, $second, 'Two renders must not produce identical markup.' );

		preg_match_all( '/id="([^"]+)"/', $first, $first_ids );
		preg_match_all( '/id="([^"]+)"/', $second, $second_ids );

		$all_first  = array_unique( $first_ids[1] );
		$all_second = array_unique( $second_ids[1] );

		$this->assertCount( count( $all_first ), $all_first, 'Within one render every id must be unique.' );
		$this->assertCount( count( $all_second ), $all_second, 'Within one render every id must be unique.' );
		$this->assertEmpty( array_intersect( $all_first, $all_second ), 'Ids must not collide across two calculator instances.' );

		// Each instance associates its label, input and note through matching ids.
		foreach ( array( $first, $second ) as $html ) {
			preg_match( '/for="([^"]+)"/', $html, $for );
			preg_match_all( '/id="([^"]+)"/', $html, $ids, PREG_SET_ORDER );
			$id_values = array_column( $ids, 1 );
			$this->assertContains( $for[1] ?? '', $id_values, 'The label must reference the input id.' );
			$this->assertStringContainsString( 'aria-describedby=', $html, 'The input must reference the note id.' );
		}
	}

	/**
	 * Regression: the coverage input's aria-describedby attribute was emitted
	 * without a closing quote, so the rendered markup read
	 * `aria-describedby=bamero-coverage-1-coverage-note"` and the note
	 * association was not a well-formed attribute. Assert the quoted attribute
	 * and that its value is the id of the rendered note paragraph.
	 */
	public function test_build_coverage_calculator_html_quotes_aria_describedby_and_matches_note_id(): void {
		$html = StorefrontIntegration::build_coverage_calculator_html( 10.0, 4.0, 'L', 'Source one.' );

		$this->assertSame(
			1,
			preg_match( '/<p id="(bamero-coverage-[^"]+-coverage-note)" class="bamero-coverage-note">/', $html, $note ),
			'The rendered calculator must include the note paragraph with a unique id.'
		);
		$note_id = $note[1];

		$this->assertStringContainsString(
			'aria-describedby="' . $note_id . '"',
			$html,
			'The input must carry a properly quoted aria-describedby attribute pointing at the note id.'
		);
		$this->assertDoesNotMatchRegularExpression(
			'/aria-describedby=[^"\s]/',
			$html,
			'aria-describedby must be a quoted attribute, never a bare unquoted value.'
		);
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
		$this->assertContains( array( 'edit_post', array( 91 ) ), WpStubs::$capability_checks );

		$_POST[ StorefrontIntegration::META_PACKAGE_QUANTITY ] = '4oops';
		$_POST[ StorefrontIntegration::META_PACKAGE_UNIT ]     = 'cubic-meter';
		$_POST[ StorefrontIntegration::META_COVERAGE_M2 ]      = 'INF';
		StorefrontIntegration::save_product_fields( 92 );
		$this->assertSame( '', WpStubs::$post_meta[92][ StorefrontIntegration::META_PACKAGE_QUANTITY ] );
		$this->assertSame( '', WpStubs::$post_meta[92][ StorefrontIntegration::META_PACKAGE_UNIT ] );
		$this->assertSame( '', WpStubs::$post_meta[92][ StorefrontIntegration::META_COVERAGE_M2 ] );

		$_POST[ StorefrontIntegration::META_PACKAGE_QUANTITY ] = '1e3';
		$_POST[ StorefrontIntegration::META_PACKAGE_UNIT ]     = 'l';
		$_POST[ StorefrontIntegration::META_COVERAGE_M2 ]      = '8';
		StorefrontIntegration::save_product_fields( 94 );
		$this->assertSame( '', WpStubs::$post_meta[94][ StorefrontIntegration::META_PACKAGE_QUANTITY ] );
		$this->assertSame( 'l', WpStubs::$post_meta[94][ StorefrontIntegration::META_PACKAGE_UNIT ] );
		$this->assertSame( 8.0, WpStubs::$post_meta[94][ StorefrontIntegration::META_COVERAGE_M2 ] );

		WpStubs::$can_edit_posts = false;
		StorefrontIntegration::save_product_fields( 93 );
		$this->assertArrayNotHasKey( 93, WpStubs::$post_meta );
		$this->assertContains( array( 'edit_post', array( 93 ) ), WpStubs::$capability_checks );
		unset(
			$_POST[ StorefrontIntegration::META_PACKAGE_QUANTITY ],
			$_POST[ StorefrontIntegration::META_PACKAGE_UNIT ],
			$_POST[ StorefrontIntegration::META_COVERAGE_M2 ],
			$_POST[ StorefrontIntegration::META_COVERAGE_SOURCE ]
		);
	}

	public function test_renders_product_admin_fields_with_validated_options(): void {
		StorefrontIntegration::render_product_fields();

		$this->assertCount( 3, WpStubs::$woocommerce_text_inputs );
		$this->assertSame(
			array(
				StorefrontIntegration::META_PACKAGE_QUANTITY,
				StorefrontIntegration::META_COVERAGE_M2,
				StorefrontIntegration::META_COVERAGE_SOURCE,
			),
			array_column( WpStubs::$woocommerce_text_inputs, 'id' )
		);
		$this->assertSame( 'number', WpStubs::$woocommerce_text_inputs[0]['type'] );
		$this->assertSame(
			array(
				'step' => 'any',
				'min'  => '0',
			),
			WpStubs::$woocommerce_text_inputs[0]['custom_attributes']
		);
		$this->assertSame( 'number', WpStubs::$woocommerce_text_inputs[1]['type'] );
		$this->assertStringContainsString( 'لیتر یا کیلوگرم', WpStubs::$woocommerce_text_inputs[1]['label'] );
		$this->assertSame( 'منبع پوشش‌دهی', WpStubs::$woocommerce_text_inputs[2]['label'] );

		$this->assertCount( 1, WpStubs::$woocommerce_selects );
		$select = WpStubs::$woocommerce_selects[0];
		$this->assertSame( StorefrontIntegration::META_PACKAGE_UNIT, $select['id'] );
		$this->assertSame( array( '', 'ml', 'l', 'g', 'kg' ), array_keys( $select['options'] ) );
	}

	public function test_append_unit_price_passes_through_missing_or_invalid_price_data(): void {
		$product = new class() {
			public function get_id(): int {
				return 41;
			}

			public function get_price(): string {
				return '100000';
			}
		};

		$this->assertSame( '', StorefrontIntegration::append_unit_price_html( '', $product ) );
		$this->assertSame( '<span>x</span>', StorefrontIntegration::append_unit_price_html( '<span>x</span>', new \stdClass() ) );

		$empty_price = new class() {
			public function get_id(): int {
				return 42;
			}

			public function get_price(): string {
				return '';
			}
		};
		$this->assertSame( '<span>x</span>', StorefrontIntegration::append_unit_price_html( '<span>x</span>', $empty_price ) );

		$negative_price = new class() {
			public function get_id(): int {
				return 43;
			}

			public function get_price(): string {
				return '-5';
			}
		};
		$this->assertSame( '<span>x</span>', StorefrontIntegration::append_unit_price_html( '<span>x</span>', $negative_price ) );

		WpStubs::$post_meta[44][ StorefrontIntegration::META_PACKAGE_QUANTITY ] = '0';
		WpStubs::$post_meta[44][ StorefrontIntegration::META_PACKAGE_UNIT ]     = 'l';
		$invalid_package = new class() {
			public function get_id(): int {
				return 44;
			}

			public function get_price(): string {
				return '100000';
			}
		};
		$this->assertSame( '<span>x</span>', StorefrontIntegration::append_unit_price_html( '<span>x</span>', $invalid_package ) );

		WpStubs::$post_meta[555][ StorefrontIntegration::META_PACKAGE_QUANTITY ] = '500';
		WpStubs::$post_meta[555][ StorefrontIntegration::META_PACKAGE_UNIT ]     = 'ml';
		$fallback_meta = new class() {
			public function get_id(): int {
				return 555;
			}

			public function get_price(): string {
				return '250000';
			}

			public function get_meta( string $key, bool $single ): string {
				return '';
			}
		};
		$html          = StorefrontIntegration::append_unit_price_html( '<span>x</span>', $fallback_meta );
		$this->assertStringContainsString( '۵۰۰٬۰۰۰', $html );
		$this->assertStringContainsString( 'لیتر', $html );
	}

	public function test_variable_unit_price_handles_invalid_ranges_and_single_weight_price(): void {
		$no_prices = new class() {
			public function get_id(): int {
				return 51;
			}

			public function get_price(): string {
				return '100000';
			}

			public function is_type( string $type ): bool {
				return 'variable' === $type;
			}

			public function get_meta( string $key, bool $single ): string {
				return StorefrontIntegration::META_PACKAGE_QUANTITY === $key ? '500' : 'ml';
			}
		};
		$this->assertSame( '<span>range</span>', StorefrontIntegration::append_unit_price_html( '<span>range</span>', $no_prices ) );

		$empty_prices = new class() {
			public function get_id(): int {
				return 52;
			}

			public function get_price(): string {
				return '100000';
			}

			public function is_type( string $type ): bool {
				return 'variable' === $type;
			}

			public function get_meta( string $key, bool $single ): string {
				return StorefrontIntegration::META_PACKAGE_QUANTITY === $key ? '500' : 'ml';
			}

			/** @return array{price: array<int, string>} */
			public function get_variation_prices( bool $for_display ): array {
				return array( 'price' => array() );
			}
		};
		$this->assertSame( '<span>range</span>', StorefrontIntegration::append_unit_price_html( '<span>range</span>', $empty_prices ) );

		$non_numeric = new class() {
			public function get_id(): int {
				return 53;
			}

			public function get_price(): string {
				return '100000';
			}

			public function is_type( string $type ): bool {
				return 'variable' === $type;
			}

			public function get_meta( string $key, bool $single ): string {
				return StorefrontIntegration::META_PACKAGE_QUANTITY === $key ? '500' : 'ml';
			}

			/** @return array{price: array<int, string>} */
			public function get_variation_prices( bool $for_display ): array {
				return array( 'price' => array( 7 => 'not-a-number' ) );
			}
		};
		$this->assertSame( '<span>range</span>', StorefrontIntegration::append_unit_price_html( '<span>range</span>', $non_numeric ) );

		$invalid_calc = new class() {
			public function get_id(): int {
				return 54;
			}

			public function get_price(): string {
				return '100000';
			}

			public function is_type( string $type ): bool {
				return 'variable' === $type;
			}

			public function get_meta( string $key, bool $single ): string {
				return StorefrontIntegration::META_PACKAGE_QUANTITY === $key ? '0' : 'l';
			}

			/** @return array{price: array<int, string>} */
			public function get_variation_prices( bool $for_display ): array {
				return array( 'price' => array( 7 => '320000' ) );
			}
		};
		$this->assertSame( '<span>range</span>', StorefrontIntegration::append_unit_price_html( '<span>range</span>', $invalid_calc ) );

		$single_weight = new class() {
			public function get_id(): int {
				return 55;
			}

			public function get_price(): string {
				return '500000';
			}

			public function is_type( string $type ): bool {
				return 'variable' === $type;
			}

			public function get_meta( string $key, bool $single ): string {
				return StorefrontIntegration::META_PACKAGE_QUANTITY === $key ? '1' : 'kg';
			}

			/** @return array{price: array<int, string>} */
			public function get_variation_prices( bool $for_display ): array {
				return array( 'price' => array( 7 => '500000' ) );
			}
		};
		$html          = StorefrontIntegration::append_unit_price_html( '<span>range</span>', $single_weight );
		$this->assertStringContainsString( '(۵۰۰٬۰۰۰ به ازای هر کیلوگرم)', $html );
		$this->assertStringNotContainsString( ' تا ', $html );
	}

	public function test_admin_save_sanitizes_source_and_rejects_non_scalar_values(): void {
		WpStubs::$can_edit_posts = true;
		$_POST                   = array(
			StorefrontIntegration::META_PACKAGE_QUANTITY => array( '2' ),
			StorefrontIntegration::META_PACKAGE_UNIT     => 'l',
			StorefrontIntegration::META_COVERAGE_M2      => '',
			StorefrontIntegration::META_COVERAGE_SOURCE  => "  <b>Manufacturer</b>\n datasheet  ",
		);

		StorefrontIntegration::save_product_fields( 95 );

		$this->assertSame( '', WpStubs::$post_meta[95][ StorefrontIntegration::META_PACKAGE_QUANTITY ] );
		$this->assertSame( 'l', WpStubs::$post_meta[95][ StorefrontIntegration::META_PACKAGE_UNIT ] );
		$this->assertSame( '', WpStubs::$post_meta[95][ StorefrontIntegration::META_COVERAGE_M2 ] );
		$this->assertSame( 'Manufacturer datasheet', WpStubs::$post_meta[95][ StorefrontIntegration::META_COVERAGE_SOURCE ] );
	}

	public function test_build_coverage_calculator_html_formats_weight_unit(): void {
		$html = StorefrontIntegration::build_coverage_calculator_html( 6.5, 2.0, 'kg', 'Technical sheet' );
		$this->assertStringContainsString( 'data-unit="کیلوگرم"', $html );
		$this->assertStringContainsString( 'Technical sheet.</p>', $html );
	}

	public function test_variable_weight_unit_label_is_trimmed(): void {
		$product = new class() {
			public function get_id(): int {
				return 56;
			}

			public function get_price(): string {
				return '500000';
			}

			public function is_type( string $type ): bool {
				return 'variable' === $type;
			}

			public function get_meta( string $key, bool $single ): string {
				return StorefrontIntegration::META_PACKAGE_QUANTITY === $key ? '1' : 'kg ';
			}

			/** @return array{price: array<int, string>} */
			public function get_variation_prices( bool $for_display ): array {
				return array( 'price' => array( 7 => '500000' ) );
			}
		};

		$html = StorefrontIntegration::append_unit_price_html( '<span>range</span>', $product );
		$this->assertStringContainsString( 'کیلوگرم', $html );
		$this->assertStringNotContainsString( 'لیتر', $html );
	}

	public function test_non_scalar_meta_is_ignored_without_fatal(): void {
		WpStubs::$post_meta[71][ StorefrontIntegration::META_PACKAGE_QUANTITY ] = new \stdClass();
		WpStubs::$post_meta[71][ StorefrontIntegration::META_PACKAGE_UNIT ]     = array( 'kg' );
		$product = new class() {
			public function get_id(): int {
				return 71;
			}

			public function get_price(): string {
				return '100000';
			}
		};
		$this->assertSame( '<span>x</span>', StorefrontIntegration::append_unit_price_html( '<span>x</span>', $product ) );

		$product_with_meta = new class() {
			public function get_id(): int {
				return 72;
			}

			public function get_price(): string {
				return '100000';
			}

			public function get_meta( string $key, bool $single ): mixed {
				return StorefrontIntegration::META_PACKAGE_QUANTITY === $key ? array( '2' ) : new \stdClass();
			}
		};
		$this->assertSame( '<span>x</span>', StorefrontIntegration::append_unit_price_html( '<span>x</span>', $product_with_meta ) );

		WpStubs::$post_meta[73] = array(
			StorefrontIntegration::META_COVERAGE_M2      => '10',
			StorefrontIntegration::META_PACKAGE_QUANTITY => '4',
			StorefrontIntegration::META_PACKAGE_UNIT     => 'l',
			StorefrontIntegration::META_COVERAGE_SOURCE  => array( 'source' ),
		);
		$source_product         = new class() {
			public function get_id(): int {
				return 73;
			}
		};
		$this->assertSame( '', StorefrontIntegration::get_product_meta( $source_product, StorefrontIntegration::META_COVERAGE_SOURCE ) );
		$this->assertSame( '10', StorefrontIntegration::get_product_meta( $source_product, StorefrontIntegration::META_COVERAGE_M2 ) );
	}

	public function test_save_preserves_metadata_for_fields_absent_from_post(): void {
		WpStubs::$can_edit_posts = true;
		WpStubs::$post_meta[96]  = array(
			StorefrontIntegration::META_PACKAGE_QUANTITY => '2',
			StorefrontIntegration::META_PACKAGE_UNIT     => 'l',
			StorefrontIntegration::META_COVERAGE_M2      => '8',
			StorefrontIntegration::META_COVERAGE_SOURCE  => 'Old source',
		);
		$_POST                   = array(
			StorefrontIntegration::META_PACKAGE_QUANTITY => '3',
		);

		StorefrontIntegration::save_product_fields( 96 );

		$this->assertSame( 3.0, WpStubs::$post_meta[96][ StorefrontIntegration::META_PACKAGE_QUANTITY ] );
		$this->assertSame( 'l', WpStubs::$post_meta[96][ StorefrontIntegration::META_PACKAGE_UNIT ] );
		$this->assertSame( '8', WpStubs::$post_meta[96][ StorefrontIntegration::META_COVERAGE_M2 ] );
		$this->assertSame( 'Old source', WpStubs::$post_meta[96][ StorefrontIntegration::META_COVERAGE_SOURCE ] );
	}

	public function test_admin_save_rejects_non_scalar_source_and_unit(): void {
		WpStubs::$can_edit_posts = true;
		$_POST                   = array(
			StorefrontIntegration::META_PACKAGE_QUANTITY => '2',
			StorefrontIntegration::META_PACKAGE_UNIT     => array( 'kg' ),
			StorefrontIntegration::META_COVERAGE_M2      => '8',
			StorefrontIntegration::META_COVERAGE_SOURCE  => array( 'source' ),
		);

		StorefrontIntegration::save_product_fields( 97 );

		$this->assertSame( 2.0, WpStubs::$post_meta[97][ StorefrontIntegration::META_PACKAGE_QUANTITY ] );
		$this->assertSame( '', WpStubs::$post_meta[97][ StorefrontIntegration::META_PACKAGE_UNIT ] );
		$this->assertSame( 8.0, WpStubs::$post_meta[97][ StorefrontIntegration::META_COVERAGE_M2 ] );
		$this->assertSame( '', WpStubs::$post_meta[97][ StorefrontIntegration::META_COVERAGE_SOURCE ] );
	}
}
