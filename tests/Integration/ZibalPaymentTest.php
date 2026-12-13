<?php
/**
 * Integration tests for the Zibal sandbox payment cycle.
 *
 * @package Bamero\Tests\Integration
 */

declare(strict_types=1);

namespace Bamero\Tests\Integration;

/**
 * Order -> Zibal request -> verify -> inquiry, against the real sandbox.
 *
 * The gateway under test is the one wired into the instance, so these tests
 * exercise ZibalClient, PaymentProcessor and ZibalGateway together rather than
 * a fake. No money moves: a transaction that was never paid must be refused by
 * verify (result 202) and must report status -1 with paidAt null on inquiry.
 *
 * The merchant is read from BAMERO_ZIBAL_MERCHANT, defaulting to the public
 * sandbox merchant the CI smoke job already uses. A wrong merchant makes the
 * gateway answer with a non-100 result and the assertions below fail loudly.
 */
final class ZibalPaymentTest extends StoreApiTestCase {

	/**
	 * Sandbox merchant identifier.
	 */
	private string $merchant;

	/**
	 * Resolve the merchant once per test.
	 */
	protected function setUp(): void {
		parent::setUp();

		$merchant       = getenv( 'BAMERO_ZIBAL_MERCHANT' );
		$this->merchant = is_string( $merchant ) && '' !== $merchant ? $merchant : 'zibal';
	}

	/**
	 * Place an order and return [orderId, trackId].
	 *
	 * @return array{int,string}
	 */
	private function placeOrder(): array {
		$products = $this->request( '/index.php?rest_route=/wc/store/v1/products' );
		$this->assertSame( 200, $products['status'] );
		$product_id = (int) $this->json_body( $products )[0]['id'];

		$this->request(
			'/index.php?rest_route=/wc/store/v1/cart/add-item',
			'POST',
			array(
				'id'       => $product_id,
				'quantity' => 1,
			)
		);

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

		$order = $this->request(
			'/index.php?rest_route=/wc/store/v1/checkout',
			'POST',
			array(
				'billing_address'  => array_merge(
					$address,
					array(
						'email' => 'integration-test@example.com',
						'phone' => '09120000000',
					)
				),
				'shipping_address' => $address,
				'payment_method'   => 'bamero_zibal',
			)
		);

		$this->assertSame( 200, $order['status'], 'Checkout must succeed: ' . json_encode( $this->json_body( $order ) ) );

		$redirect = (string) ( $this->json_body( $order )['payment_result']['redirect_url'] ?? '' );
		$this->assertStringContainsString( '/start/', $redirect, 'Gateway must return a start URL.' );

		$track_id = substr( $redirect, (int) strrpos( $redirect, '/' ) + 1 );
		$this->assertMatchesRegularExpression( '/^\d+$/', $track_id, 'trackId must be numeric.' );

		return array( (int) $this->json_body( $order )['order_id'], $track_id );
	}

	/**
	 * Call one gateway endpoint directly.
	 *
	 * @param string $action Endpoint name under /v1.
	 * @param array<string,mixed> $payload JSON body.
	 * @return array<string,mixed>
	 */
	private function gateway( string $action, array $payload ): array {
		$url     = 'https://gateway.zibal.ir/v1/' . $action;
		$encoded = json_encode( $payload, JSON_UNESCAPED_UNICODE );
		if ( false === $encoded ) {
			$this->fail( 'Gateway payload is not JSON-encodable: ' . json_last_error_msg() );
		}

		$ch = curl_init();
		curl_setopt_array(
			$ch,
			array(
				CURLOPT_URL            => $url,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_TIMEOUT        => 30,
				CURLOPT_POST           => true,
				CURLOPT_POSTFIELDS     => $encoded,
				CURLOPT_HTTPHEADER     => array( 'Content-Type: application/json' ),
			)
		);

		$raw = curl_exec( $ch );

		$this->assertIsString( $raw, 'Gateway call to ' . $action . ' must return a body.' );

		$decoded = json_decode( (string) $raw, true );
		$this->assertIsArray( $decoded, 'Gateway answer must be JSON: ' . $raw );

		return $decoded;
	}

	public function test_checkout_hands_the_order_to_the_gateway(): void {
		list( $order_id, $track_id ) = $this->placeOrder();

		$this->assertGreaterThan( 0, $order_id );
		$this->assertMatchesRegularExpression( '/^\d+$/', $track_id );
	}

	public function test_verify_refuses_an_unpaid_transaction(): void {
		list( , $track_id ) = $this->placeOrder();

		$verify = $this->gateway(
			'verify',
			array(
				'merchant' => $this->merchant,
				'trackId'  => (int) $track_id,
			)
		);

		$this->assertSame(
			202,
			$verify['result'],
			'An unpaid transaction must not verify; got ' . json_encode( $verify )
		);
	}

	public function test_inquiry_reports_the_order_amount_and_pending_status(): void {
		list( $order_id, $track_id ) = $this->placeOrder();

		$cart     = $this->request( '/index.php?rest_route=/wc/store/v1/cart' );
		$expected = (int) $this->json_body( $cart )['totals']['total_price'];

		$inquiry = $this->gateway(
			'inquiry',
			array(
				'merchant' => $this->merchant,
				'trackId'  => (int) $track_id,
			)
		);

		$this->assertSame( 100, $inquiry['result'], 'Inquiry must succeed: ' . json_encode( $inquiry ) );
		$this->assertSame( -1, $inquiry['status'], 'Unpaid must be status -1.' );
		$this->assertSame( (string) $order_id, (string) $inquiry['orderId'], 'Order id must round-trip.' );
		$this->assertStringContainsString( 'Order #' . $order_id, (string) $inquiry['description'] );
		$this->assertSame(
			$expected,
			(int) $inquiry['amount'],
			'Gateway amount must equal the cart total in whole rials.'
		);
	}

	public function test_inquiry_shows_no_money_moved(): void {
		list( , $track_id ) = $this->placeOrder();

		$inquiry = $this->gateway(
			'inquiry',
			array(
				'merchant' => $this->merchant,
				'trackId'  => (int) $track_id,
			)
		);

		$this->assertSame( 100, $inquiry['result'] );
		$this->assertNull( $inquiry['paidAt'], 'Nothing may be paid.' );
		$this->assertNull( $inquiry['verifiedAt'], 'Nothing may be verified.' );
		$this->assertSame( '-', (string) $inquiry['cardNumber'] );
	}

	public function test_inquiry_rejects_an_unknown_track_id(): void {
		$inquiry = $this->gateway(
			'inquiry',
			array(
				'merchant' => $this->merchant,
				'trackId'  => 999999999,
			)
		);

		$this->assertNotSame(
			100,
			$inquiry['result'],
			'An unknown track id must not answer success: ' . json_encode( $inquiry )
		);
	}
}
