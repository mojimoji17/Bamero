<?php
/**
 * Integration tests for the storefront purchase flow.
 *
 * @package Bamero\Tests\Integration
 */

declare(strict_types=1);

namespace Bamero\Tests\Integration;

/**
 * Products -> Cart -> Checkout -> Order, against the isolated instance.
 *
 * Every test builds its own cart from a fresh Cart-Token (see the base class),
 * so the suite can run in any order and twice in a row. The negative case is a
 * real server-side rejection, not a locally-constructed error: an Iranian
 * state code that WooCommerce's schema refuses.
 */
final class CheckoutFlowTest extends StoreApiTestCase {

	/**
	 * Storefront product id, resolved once from the catalog.
	 */
	private int $product_id = 0;

	/**
	 * Empty this test's cart so nothing leaks into the next one.
	 */
	protected function tearDown(): void {
		$this->request(
			'/index.php?rest_route=/wc/store/v1/cart/items',
			'DELETE'
		);
		parent::tearDown();
	}

	/**
	 * Resolve the product id from the live catalog rather than hard-coding it.
	 */
	private function product_id(): int {
		if ( 0 !== $this->product_id ) {
			return $this->product_id;
		}

		$products = $this->request( '/index.php?rest_route=/wc/store/v1/products' );
		$this->assertSame( 200, $products['status'], 'Product catalog must be readable.' );
		$this->assertNotEmpty( $this->json_body( $products ), 'Catalog must contain at least one product.' );

		$this->product_id = (int) $this->json_body( $products )[0]['id'];

		return $this->product_id;
	}

	public function test_catalog_returns_a_purchasable_product_in_rial(): void {
		$products = $this->request( '/index.php?rest_route=/wc/store/v1/products' );

		$this->assertSame( 200, $products['status'] );
		$first = $this->json_body( $products )[0];

		// Store API nests money under `prices`; a flat `price` key does not
		// exist and asserting on it would test the test.
		$this->assertArrayHasKey( 'prices', $first );
		$this->assertArrayHasKey( 'price', $first['prices'], 'Product must expose a price.' );
		$this->assertTrue( $first['is_purchasable'], 'Product must be purchasable.' );
		$this->assertSame(
			0,
			(int) $first['prices']['currency_minor_unit'],
			'Rial has no minor unit; a non-zero value means the price is still in IRT.'
		);
		$this->assertSame( 'IRR', $first['prices']['currency_code'] );
	}

	public function test_cart_accepts_a_product_without_a_nonce(): void {
		$this->product_id();

		$added = $this->request(
			'/index.php?rest_route=/wc/store/v1/cart/add-item',
			'POST',
			array(
				'id'       => $this->product_id,
				'quantity' => 1,
			)
		);

		$this->assertSame(
			201,
			$added['status'],
			'Cart-Token must authorise a write: got ' . json_encode( $this->json_body( $added ) )
		);
		$this->assertSame( 1, count( $this->json_body( $added )['items'] ) );
	}

	public function test_cart_totals_are_whole_rials(): void {
		$this->product_id();
		$this->request(
			'/index.php?rest_route=/wc/store/v1/cart/add-item',
			'POST',
			array(
				'id'       => $this->product_id,
				'quantity' => 1,
			)
		);

		$cart   = $this->request( '/index.php?rest_route=/wc/store/v1/cart' );
		$totals = $this->json_body( $cart )['totals'];

		$this->assertSame( 'IRR', $totals['currency_code'] );
		$this->assertSame( 0, (int) $totals['currency_minor_unit'] );
		$this->assertMatchesRegularExpression(
			'/^\d+$/',
			(string) $totals['total_price'],
			'A whole-rial total must have no decimal separator: ' . $totals['total_price']
		);
		$this->assertGreaterThan( 0, (int) $totals['total_price'] );
	}

	public function test_checkout_creates_a_pending_order_linked_to_the_gateway(): void {
		$this->product_id();
		$this->request(
			'/index.php?rest_route=/wc/store/v1/cart/add-item',
			'POST',
			array(
				'id'       => $this->product_id,
				'quantity' => 1,
			)
		);

		$order = $this->request(
			'/index.php?rest_route=/wc/store/v1/checkout',
			'POST',
			$this->checkoutPayload()
		);

		$this->assertSame(
			200,
			$order['status'],
			'Checkout must succeed: ' . json_encode( $this->json_body( $order ) )
		);
		$this->assertGreaterThan( 0, (int) $this->json_body( $order )['order_id'] );
		$this->assertSame( 'pending', $this->json_body( $order )['status'] );
		$this->assertSame( 'bamero_zibal', $this->json_body( $order )['payment_method'] );
		$this->assertArrayHasKey( 'redirect_url', $this->json_body( $order )['payment_result'] );
		$this->assertStringContainsString(
			'gateway.zibal.ir',
			(string) $this->json_body( $order )['payment_result']['redirect_url'],
			'The gateway must return a real sandbox start URL.'
		);
	}

	public function test_checkout_rejects_an_invalid_province(): void {
		$this->product_id();
		$this->request(
			'/index.php?rest_route=/wc/store/v1/cart/add-item',
			'POST',
			array(
				'id'       => $this->product_id,
				'quantity' => 1,
			)
		);

		$payload                             = $this->checkoutPayload();
		$payload['billing_address']['state'] = 'TEHRAN';

		$rejected = $this->request(
			'/index.php?rest_route=/wc/store/v1/checkout',
			'POST',
			$payload
		);

		$this->assertSame( 400, $rejected['status'], 'Server-side validation must reject it.' );
		$this->assertSame( 'rest_invalid_param', $this->json_body( $rejected )['code'] );
		$this->assertArrayHasKey( 'billing_address', $this->json_body( $rejected )['data']['params'] );
	}

	/**
	 * A complete, schema-valid Iranian billing and shipping address.
	 *
	 * @return array<string,mixed>
	 */
	private function checkoutPayload(): array {
		$address = array(
			'first_name' => 'Integration',
			'last_name'  => 'Test',
			'company'    => '',
			'address_1'  => 'Test Street 1',
			'address_2'  => '',
			'city'       => 'Tehran',
			'state'      => 'THR',
			'postcode'   => '1234567890',
			'country'    => 'IR',
		);

		return array(
			'billing_address'  => array_merge(
				$address,
				array(
					'email' => 'integration-test@example.com',
					'phone' => '09120000000',
				)
			),
			'shipping_address' => $address,
			'payment_method'   => 'bamero_zibal',
		);
	}
}
