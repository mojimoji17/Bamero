<?php
/**
 * Unit tests for PaymentProcessor.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Tests\Support\FakeTransport;
use Bamero\Tests\Support\InMemoryOrderGateway;
use Bamero\Zibal\PaymentProcessor;
use Bamero\Zibal\ZibalClient;
use PHPUnit\Framework\TestCase;

final class PaymentProcessorTest extends TestCase {

	private const CALLBACK = 'https://bamero.example.com/wp-json/bamero-zibal/v1/callback';

	public function test_start_payment_converts_toman_saves_track_id_and_returns_start_url(): void {
		$transport = new FakeTransport(
			array(
				ZibalClient::REQUEST_URL => array( 'result' => 100, 'trackId' => 4949329093 ),
			)
		);
		$orders    = new InMemoryOrderGateway();
		$orders->orders[42] = array(
			'amount'          => 15000,
			'currency'        => 'IRT',
			'paid'            => false,
			'track_id'        => null,
			'customer_mobile' => '09120000000',
		);

		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders );
		$url       = $processor->start_payment( 42, self::CALLBACK );

		$this->assertSame( 'https://gateway.zibal.ir/start/4949329093', $url );
		$this->assertSame( 150000, $transport->calls[0]['body']['amount'] );
		$this->assertSame( 4949329093, $orders->orders[42]['track_id'] );
	}

	public function test_handle_callback_marks_order_paid_on_verify_100(): void {
		$transport = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL => array( 'result' => 100, 'refNumber' => 987654 ),
			)
		);
		$orders    = new InMemoryOrderGateway();
		$orders->orders[42] = array(
			'amount'          => 150000,
			'currency'        => 'IRR',
			'paid'            => false,
			'track_id'        => 4949329093,
			'customer_mobile' => '',
		);

		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders );

		$this->assertTrue( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertTrue( $orders->orders[42]['paid'] );
		$this->assertSame( array( 'mark_paid:987654' ), $orders->events );
	}

	public function test_handle_callback_is_idempotent_when_order_already_paid(): void {
		$transport = new FakeTransport();
		$orders    = new InMemoryOrderGateway();
		$orders->orders[42] = array(
			'amount'          => 150000,
			'currency'        => 'IRR',
			'paid'            => true,
			'track_id'        => 4949329093,
			'customer_mobile' => '',
		);

		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders );

		$this->assertTrue( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertCount( 0, $transport->calls );
		$this->assertSame( array(), $orders->events );
	}

	public function test_handle_callback_rejects_mismatched_track_id(): void {
		$orders = new InMemoryOrderGateway();
		$orders->orders[42] = array(
			'amount'          => 150000,
			'currency'        => 'IRR',
			'paid'            => false,
			'track_id'        => 111111,
			'customer_mobile' => '',
		);

		$processor = new PaymentProcessor( new ZibalClient( 'zibal', new FakeTransport() ), $orders );

		$this->expectException( \InvalidArgumentException::class );
		$processor->handle_callback( 42, 222222 );
	}

	public function test_handle_callback_marks_order_failed_on_verify_202(): void {
		$transport = new FakeTransport(
			array(
				ZibalClient::VERIFY_URL => array( 'result' => 202 ),
			)
		);
		$orders    = new InMemoryOrderGateway();
		$orders->orders[42] = array(
			'amount'          => 150000,
			'currency'        => 'IRR',
			'paid'            => false,
			'track_id'        => 4949329093,
			'customer_mobile' => '',
		);

		$processor = new PaymentProcessor( new ZibalClient( 'zibal', $transport ), $orders );

		$this->assertFalse( $processor->handle_callback( 42, 4949329093 ) );
		$this->assertFalse( $orders->orders[42]['paid'] );
		$this->assertSame( array( 'mark_failed:Zibal verify failed (result: 202)' ), $orders->events );
	}
}
