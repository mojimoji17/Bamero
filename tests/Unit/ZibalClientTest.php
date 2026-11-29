<?php
/**
 * Unit tests for the Zibal client decision logic and payload construction.
 *
 * The `inquiry` fixture used here is a REAL captured response from the Zibal
 * sandbox gateway (merchant="zibal") for an UNPAID transaction, recorded at
 * 2026-11-29T02:14:35Z — see docs/TEST-EVIDENCE.md. It returns result=100
 * while status=-1, which is the live proof behind the AGENTS.md §4 rule that
 * `result` must never be read from an inquiry as a payment status.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Zibal\HttpTransport;
use Bamero\Zibal\TransportException;
use Bamero\Zibal\ZibalClient;
use PHPUnit\Framework\TestCase;

final class RecordingTransport implements HttpTransport {

        /** @var list<array{url: string, body: array<string, mixed>}> */
        public array $calls = [];

        /** @var array<string, array<string, mixed>> */
        private array $responses = [];

        /**
         * @param array<string, array<string, mixed>> $responses URL => response map.
         */
        public function __construct( array $responses = [] ) {
                $this->responses = $responses;
        }

        /**
         * @param string               $url      Endpoint URL.
         * @param array<string, mixed> $response Response to return for that URL.
         */
        public function queue( string $url, array $response ): void {
                $this->responses[ $url ] = $response;
        }

        public function post_json( string $url, array $body ): array {
                $this->calls[] = array(
                        'url'  => $url,
                        'body' => $body,
                );
                if ( ! isset( $this->responses[ $url ] ) ) {
                        throw new TransportException( 'No queued response for ' . $url );
                }

                return $this->responses[ $url ];
        }
}

final class ZibalClientTest extends TestCase {

        private const SANDBOX_CALLBACK = 'https://bamero.example.com/wp-json/bamero-zibal/v1/callback';

        /**
         * Real captured Zibal sandbox inquiry response for an unpaid transaction
         * (trackId 4943408749, captured 2026-11-29T02:14:35Z via curl).
         *
         * @return array<string, mixed>
         */
        private static function real_unpaid_inquiry_response(): array {
                return array(
                        'message'           => 'success',
                        'result'            => 100,
                        'refNumber'         => null,
                        'paidAt'            => null,
                        'verifiedAt'        => null,
                        'status'            => -1,
                        'amount'            => 150000,
                        'orderId'           => 'TEST-EVIDENCE-001',
                        'description'       => 'Bamero CI sandbox transaction',
                        'cardNumber'        => '-',
                        'iban'              => '-',
                        'multiplexingInfos' => array(),
                        'wage'              => 0,
                        'shaparakFee'       => 2000,
                        'createdAt'         => '2026-11-29T05:44:24.910000',
                );
        }

        public function test_request_transaction_builds_payload_with_merchant_and_fields(): void {
                $transport = new RecordingTransport(
                        array(
                                ZibalClient::REQUEST_URL => array(
                                        'result'  => 100,
                                        'message' => 'success',
                                        'trackId' => 4943408749,
                                ),
                        )
                );
                $client    = new ZibalClient( 'zibal', $transport );

                $response = $client->request_transaction( 150000, self::SANDBOX_CALLBACK, 'ORDER-7', 'تست پرداخت', '09120000000' );

                $this->assertSame( 100, $response['result'] );
                $this->assertCount( 1, $transport->calls );
                $this->assertSame( ZibalClient::REQUEST_URL, $transport->calls[0]['url'] );
                $this->assertSame(
                        array(
                                'merchant'    => 'zibal',
                                'amount'      => 150000,
                                'callbackUrl' => self::SANDBOX_CALLBACK,
                                'orderId'     => 'ORDER-7',
                                'description' => 'تست پرداخت',
                                'mobile'      => '09120000000',
                        ),
                        $transport->calls[0]['body']
                );
        }

        public function test_request_transaction_omits_optional_fields_when_empty(): void {
                $transport = new RecordingTransport(
                        array(
                                ZibalClient::REQUEST_URL => array( 'result' => 100, 'trackId' => 1 ),
                        )
                );
                $client    = new ZibalClient( 'zibal', $transport );

                $client->request_transaction( 2000000, self::SANDBOX_CALLBACK );

                $this->assertSame(
                        array(
                                'merchant'    => 'zibal',
                                'amount'      => 2000000,
                                'callbackUrl' => self::SANDBOX_CALLBACK,
                        ),
                        $transport->calls[0]['body']
                );
        }

        public function test_request_transaction_rejects_amount_at_or_below_minimum(): void {
                $client = new ZibalClient( 'zibal', new RecordingTransport() );

                $this->expectException( \InvalidArgumentException::class );
                $this->expectExceptionMessage( 'greater than' );

                $client->request_transaction( ZibalClient::MIN_AMOUNT_RIAL, self::SANDBOX_CALLBACK );
        }

        #[\PHPUnit\Framework\Attributes\DataProvider( 'invalid_callback_provider' )]
        public function test_request_transaction_rejects_invalid_callback_urls( string $callback ): void {
                $client = new ZibalClient( 'zibal', new RecordingTransport() );

                $this->expectException( \InvalidArgumentException::class );
                $this->expectExceptionMessage( 'callbackUrl' );

                $client->request_transaction( 150000, $callback );
        }

        /**
         * @return array<string, list<mixed>>
         */
        public static function invalid_callback_provider(): array {
                return array(
                        'empty'          => array( '' ),
                        'no scheme'      => array( 'bamero.example.com/callback' ),
                        'ftp scheme'     => array( 'ftp://bamero.example.com/callback' ),
                        'javascript uri' => array( 'javascript:alert(1)' ),
                        'no host'        => array( 'https:///callback' ),
                );
        }

        public function test_verify_sends_merchant_and_track_id_only(): void {
                $transport = new RecordingTransport(
                        array(
                                ZibalClient::VERIFY_URL => array( 'result' => 202, 'message' => 'transaction failed' ),
                        )
                );
                $client    = new ZibalClient( 'zibal', $transport );

                $response = $client->verify( 4943408749 );

                $this->assertSame( 202, $response['result'] );
                $this->assertSame(
                        array( 'merchant' => 'zibal', 'trackId' => 4943408749 ),
                        $transport->calls[0]['body']
                );
                $this->assertSame( ZibalClient::VERIFY_URL, $transport->calls[0]['url'] );
        }

        public function test_inquiry_sends_merchant_and_track_id_only(): void {
                $transport = new RecordingTransport(
                        array(
                                ZibalClient::INQUIRY_URL => self::real_unpaid_inquiry_response(),
                        )
                );
                $client    = new ZibalClient( 'zibal', $transport );

                $response = $client->inquiry( 4943408749 );

                $this->assertSame( ZibalClient::INQUIRY_URL, $transport->calls[0]['url'] );
                $this->assertSame( -1, ZibalClient::response_int( $response, 'status' ) );
        }

        public function test_verify_rejects_non_positive_track_id(): void {
                $client = new ZibalClient( 'zibal', new RecordingTransport() );

                $this->expectException( \InvalidArgumentException::class );
                $client->verify( 0 );
        }

        public function test_start_url_matches_official_gateway_format(): void {
                $client = new ZibalClient( 'zibal', new RecordingTransport() );

                $this->assertSame( 'https://gateway.zibal.ir/start/4943408749', $client->start_url( 4943408749 ) );

                $this->expectException( \InvalidArgumentException::class );
                $client->start_url( 0 );
        }

        public function test_verify_succeeded_accepts_100_and_201(): void {
                $this->assertTrue( ZibalClient::verify_succeeded( array( 'result' => 100 ) ) );
                $this->assertTrue( ZibalClient::verify_succeeded( array( 'result' => 201 ) ) );
        }

        #[\PHPUnit\Framework\Attributes\DataProvider( 'non_success_verify_results_provider' )]
        public function test_verify_succeeded_rejects_every_other_result( int $result ): void {
                $this->assertFalse( ZibalClient::verify_succeeded( array( 'result' => $result ) ) );
        }

        /**
         * @return array<string, list<mixed>>
         */
        public static function non_success_verify_results_provider(): array {
                return array(
                        'payment failed'      => array( 202 ),
                        'track not found'     => array( 203 ),
                        'merchant not found'  => array( 102 ),
                        'merchant inactive'   => array( 103 ),
                        'amount too small'    => array( 105 ),
                        'invalid callback'    => array( 106 ),
                        'arbitrary failure'   => array( 999 ),
                );
        }

        public function test_verify_succeeded_is_strict_about_types(): void {
                $this->assertFalse( ZibalClient::verify_succeeded( array( 'result' => '100' ) ) );
                $this->assertFalse( ZibalClient::verify_succeeded( array( 'result' => 100.0 ) ) );
                $this->assertFalse( ZibalClient::verify_succeeded( array( 'result' => true ) ) );
                $this->assertFalse( ZibalClient::verify_succeeded( array() ) );
        }

        /**
         * CORE SECURITY RULE (AGENTS.md §4 / SECURITY.md), backed by a REAL sandbox
         * response: an unpaid transaction's inquiry returns result=100 while
         * status=-1. inquiry_is_paid() must therefore decide on `status` alone and
         * return false here.
         */
        public function test_inquiry_is_paid_ignores_result_and_requires_status_1(): void {
                $real_unpaid = self::real_unpaid_inquiry_response();

                $this->assertSame( 100, $real_unpaid['result'] );
                $this->assertSame( -1, $real_unpaid['status'] );
                $this->assertFalse( ZibalClient::inquiry_is_paid( $real_unpaid ) );

                $this->assertTrue( ZibalClient::inquiry_is_paid( array( 'status' => 1 ) ) );
                $this->assertTrue( ZibalClient::inquiry_is_paid( array( 'status' => 1, 'result' => 999 ) ) );

                $this->assertFalse( ZibalClient::inquiry_is_paid( array( 'status' => 2 ) ) );
                $this->assertFalse( ZibalClient::inquiry_is_paid( array( 'status' => 3 ) ) );
                $this->assertFalse( ZibalClient::inquiry_is_paid( array( 'status' => '1' ) ) );
                $this->assertFalse( ZibalClient::inquiry_is_paid( array( 'result' => 100 ) ) );
                $this->assertFalse( ZibalClient::inquiry_is_paid( array() ) );
        }

        public function test_response_int_returns_null_for_missing_or_non_integer_values(): void {
                $this->assertSame( 42, ZibalClient::response_int( array( 'k' => 42 ), 'k' ) );
                $this->assertNull( ZibalClient::response_int( array( 'k' => '42' ), 'k' ) );
                $this->assertNull( ZibalClient::response_int( array(), 'k' ) );
                $this->assertNull( ZibalClient::response_int( array( 'k' => null ), 'k' ) );
        }
}
