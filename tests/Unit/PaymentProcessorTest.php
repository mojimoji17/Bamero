<?php
/**
 * Unit tests for PaymentProcessor.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Zibal\HttpTransport;
use Bamero\Zibal\OrderGatewayPort;
use Bamero\Zibal\PaymentProcessor;
use Bamero\Zibal\ZibalClient;
use PHPUnit\Framework\TestCase;

final class InMemoryOrderGateway implements OrderGatewayPort {

	/** @var array<int, array{amount: int|float|string, currency: string, paid: bool, track_id: int|null, customer_mobile: string}> */
	public array $orders = array();

	/** @var list<string> */
	public array $events = array();

	public function get_order_summary( int $order_id ): array {
		if ( ! isset( $this->orders[ $order_id ] ) ) {
			throw new \RuntimeException( 'Order not found: ' . $order_id );
		}

		return $this->orders[ $order_id ];
	}

	public function save_track_id( int $order_id, int $track_id ): void {
		$this->orders[ $order_id ]['track_id'] = $track_id;
		$this->events[]                        = 'save_track_id:' . $track_id;
	}

	public function mark_paid( int $order_id, string $transaction_id ): void {
		$this->orders[ $order_id ]['paid'] = true;
		$this->events[]                    = 'mark_paid:' . $transaction_id;
	}

	public function mark_failed( int $order_id, string $reason ): void {
		$this->events[] = 'mark_failed:' . $reason;
	}
}

final class StubTransport implements HttpTransport {

	/** @var list<array{url: string, body: array<string, mixed>}> */
	public array $calls = array();

	/** @var array<string, array<string, mixed>> */
	private array $responses;

	/**
	 * @param array<string, array<string, mixed>> $responses
	 */
	public function __construct( array $responses = array() ) {
		$this->responses = $responses;
	}

	public function post_json( string $url, array $body ): array {
		$this->calls[] = array( 'url' => $url, 'body' => $body );

		return $this->responses[ $url ] ?? array();
	}
}

final class PaymentProcessorTest extends TestCase {

	private const CALLBACK = 'https://bamero.example.com/wp-json/bamero-zibal/v1/callback';

	public function test_start_payment_converts_toman_saves_track_id_and_returns_start_url(): void {
		$transport = new StubTransport(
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
		$transport = new StubTransport(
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
		$transport = new StubTransport();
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

		$processor = new PaymentProcessor( new ZibalClient( 'zibal', new StubTransport() ), $orders );

		$this->expectException( \InvalidArgumentException::class );
		$processor->handle_callback( 42, 222222 );
	}

	public function test_handle_callback_marks_order_failed_on_verify_202(): void {
		$transport = new StubTransport(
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
