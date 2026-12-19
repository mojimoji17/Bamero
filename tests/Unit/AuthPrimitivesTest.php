<?php
/**
 * Security primitive tests for the customer SMS OTP plugin.
 *
 * Covers phone normalization/masking, atomic option locks, OTP challenge
 * storage/expiry/replay/attempt limits, layered rate limits, the Melipayamak
 * REST adapter against queued HTTP doubles, and audit log redaction.
 *
 * These run against tests/Support/wp-stubs.php, NOT against WordPress or the
 * live Melipayamak service.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Auth\MelipayamakProvider;
use Bamero\Auth\OptionLock;
use Bamero\Auth\OtpChallengeStore;
use Bamero\Auth\PhoneNumber;
use Bamero\Auth\RateLimiter;
use Bamero\Auth\WcAuthAuditLogger;
use Bamero\Tests\Support\WpStubs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AuthPrimitivesTest extends TestCase {

	protected function setUp(): void {
		WpStubs::reset();
	}

	protected function tearDown(): void {
		WpStubs::reset();
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function validPhoneProvider(): array {
		return array(
			'canonical'         => array( '09121234567', '09121234567' ),
			'persian digits'    => array( '۰۹۱۲۱۲۳۴۵۶۷', '09121234567' ),
			'arabic digits'     => array( '٠٩١٢١٢٣٤٥٦٧', '09121234567' ),
			'plus 98'           => array( '+98 912-123-4567', '09121234567' ),
			'00 98'             => array( '0098 912 123 4567', '09121234567' ),
			'98 prefix'         => array( '989121234567', '09121234567' ),
			'bare 9'            => array( '9121234567', '09121234567' ),
			'parentheses'       => array( '(0912) 123 4567', '09121234567' ),
			'surrounding space' => array( '  09121234567  ', '09121234567' ),
		);
	}

	#[DataProvider( 'validPhoneProvider' )]
	public function test_phone_number_normalizes_iranian_mobile_formats( string $raw, string $expected ): void {
		$this->assertSame( $expected, PhoneNumber::normalize( $raw ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function invalidPhoneProvider(): array {
		return array(
			'empty'             => array( '' ),
			'too short'         => array( '0912' ),
			'too long'          => array( '091212345678' ),
			'landline'          => array( '08121234567' ),
			'foreign prefix'    => array( '+14155550100' ),
			'letters'           => array( '0912abc4567' ),
			'missing leading 0' => array( '912123456' ),
			'plus 98 too short' => array( '+98912123456' ),
		);
	}

	#[DataProvider( 'invalidPhoneProvider' )]
	public function test_phone_number_rejects_invalid_or_ambiguous_input( string $raw ): void {
		$this->assertNull( PhoneNumber::normalize( $raw ) );
	}

	public function test_phone_mask_never_reveals_full_number_or_overlaps_short_input(): void {
		$masked = PhoneNumber::mask( '+98 912 123 4567' );

		$this->assertSame( '0912*****67', $masked );
		$this->assertStringNotContainsString( '09121234567', $masked );
		$this->assertSame( '***', PhoneNumber::mask( '1234' ) );
		$this->assertSame( '12*45', PhoneNumber::mask( '12345' ) );
		$this->assertSame( '12**56', PhoneNumber::mask( '123456' ) );
		$this->assertSame( 'abcd**gh', PhoneNumber::mask( 'abcdefgh' ) );
		$this->assertSame( '***', PhoneNumber::mask( 'abc' ) );
		$this->assertStringNotContainsString( '12345', PhoneNumber::mask( '12345' ) );
	}

	private function lock_option( string $scope ): string {
		return 'bamero_auth_lock_' . hash( 'sha256', $scope );
	}

	public function test_option_lock_is_exclusive_and_release_is_owner_checked(): void {
		$locks = new OptionLock();

		$token = $locks->acquire( 'unit:lock', 30 );
		$this->assertIsString( $token );
		$this->assertNotSame( '', $token );
		$this->assertNull( $locks->acquire( 'unit:lock', 30 ) );

		// A stale/wrong token must not release the current owner's lock.
		$locks->release( 'unit:lock', 'wrong-token' );
		$this->assertNull( $locks->acquire( 'unit:lock', 30 ) );

		$locks->release( 'unit:lock', (string) $token );
		$next = $locks->acquire( 'unit:lock', 30 );
		$this->assertIsString( $next );
		$this->assertNotSame( $token, $next );
		$locks->release( 'unit:lock', $next );
		// Releasing an unheld lock is a harmless no-op.
		$locks->release( 'unit:lock', $next );
	}

	public function test_option_lock_reclaims_expired_lock_without_old_owner_deleting_new_lock(): void {
		$locks = new OptionLock();
		$scope = 'unit:expired';

		$old = $locks->acquire( $scope, 30 );
		$this->assertIsString( $old );

		$option = $this->lock_option( $scope );
		$this->assertIsArray( WpStubs::$options[ $option ] );
		WpStubs::$options[ $option ]['expires'] = time() - 5;

		$new = $locks->acquire( $scope, 30 );
		$this->assertIsString( $new );
		$this->assertNotSame( $old, $new );

		// The previous owner's late release must not remove the new lock.
		$locks->release( $scope, (string) $old );
		$this->assertIsArray( WpStubs::$options[ $option ] );
		$this->assertSame( $new, WpStubs::$options[ $option ]['token'] );
		$this->assertNull( $locks->acquire( $scope, 30 ) );

		$locks->release( $scope, $new );
		$this->assertArrayNotHasKey( $option, WpStubs::$options );
	}

	public function test_option_lock_rejects_invalid_arguments(): void {
		$locks = new OptionLock();

		foreach ( array( array( '', 10 ), array( 'scope', 0 ), array( 'scope', -1 ) ) as $args ) {
			try {
				$locks->acquire( $args[0], $args[1] );
				$this->fail( 'Expected InvalidArgumentException for lock arguments.' );
			} catch ( \InvalidArgumentException $e ) {
				$this->assertStringContainsString( 'Invalid lock arguments', $e->getMessage() );
			}
		}
	}

	private function challenge_option_key(): string {
		$keys = array_values(
			array_filter(
				array_keys( WpStubs::$options ),
				static fn ( string $key ): bool => str_starts_with( $key, 'bamero_auth_challenge_' )
			)
		);

		$this->assertCount( 1, $keys, 'Exactly one challenge option should exist.' );

		return $keys[0];
	}

	public function test_challenge_store_hashes_otp_and_phone_and_consumes_once(): void {
		$now   = 1000000;
		$clock = static function () use ( &$now ): int {
			return $now;
		};
		$store = new OtpChallengeStore( new OptionLock(), $clock );
		$phone = '09121234567';
		$code  = '123456';

		$this->assertTrue( $store->store( 'auth', $phone, $code, 120, 5, $now ) );

		$key    = $this->challenge_option_key();
		$record = WpStubs::$options[ $key ] ?? null;
		$this->assertIsArray( $record );

		$salt     = WpStubs::$salt . '|auth';
		$expected = hash_hmac( 'sha256', 'auth|' . $phone . '|' . $code, $salt );
		$this->assertSame( $expected, $record['hash'] );
		$this->assertNotSame( $code, $record['hash'] );
		$this->assertStringNotContainsString( $phone, $key );
		$this->assertSame( 'bamero_auth_challenge_' . hash_hmac( 'sha256', 'auth|' . $phone, $salt ), $key );
		$this->assertSame( 'auth', $record['purpose'] );
		$this->assertSame( $now + 120, $record['expires'] );
		$this->assertSame( 0, $record['attempts'] );
		$this->assertSame( 5, $record['max_attempts'] );

		$this->assertSame( 'ok', $store->consume( 'auth', $phone, $code, $now ) );
		$this->assertArrayNotHasKey( $key, WpStubs::$options );

		// Replay of the same consumed OTP must fail.
		$this->assertSame( 'invalid', $store->consume( 'auth', $phone, $code, $now ) );
	}

	public function test_challenge_store_enforces_purpose_binding_expiry_and_attempt_limit(): void {
		$now   = 2000000;
		$clock = static function () use ( &$now ): int {
			return $now;
		};
		$store = new OtpChallengeStore( new OptionLock(), $clock );
		$phone = '09121234567';

		$this->assertTrue( $store->store( 'auth', $phone, '111111', 120, 5, $now ) );
		$this->assertSame( 'invalid', $store->consume( 'phone_change', $phone, '111111', $now ) );

		// Wrong code increments attempts; purpose mismatch above was a different key.
		$key    = $this->challenge_option_key();
		$record = WpStubs::$options[ $key ] ?? null;
		$this->assertIsArray( $record );
		$this->assertSame( 0, $record['attempts'], 'Wrong-purpose key must not touch the auth challenge.' );

		$this->assertSame( 'invalid', $store->consume( 'auth', $phone, '222222', $now ) );
		$this->assertIsArray( WpStubs::$options[ $key ] );
		$this->assertSame( 1, WpStubs::$options[ $key ]['attempts'] );

		// Expired challenge is refused and removed before checking the code.
		$now += 121;
		$this->assertSame( 'expired', $store->consume( 'auth', $phone, '111111', $now ) );
		$this->assertArrayNotHasKey( $key, WpStubs::$options );

		// Exhausted attempt counter stored by an earlier request fails closed.
		$this->assertTrue( $store->store( 'auth', $phone, '333333', 120, 3, $now ) );
		$key = $this->challenge_option_key();
		$this->assertIsArray( WpStubs::$options[ $key ] );
		WpStubs::$options[ $key ]['attempts'] = 3;
		$this->assertSame( 'attempts_exhausted', $store->consume( 'auth', $phone, '333333', $now ) );
		$this->assertArrayNotHasKey( $key, WpStubs::$options );

		// A valid code after the last wrong attempt is no longer accepted.
		$this->assertTrue( $store->store( 'auth', $phone, '444444', 120, 3, $now ) );
		$key = $this->challenge_option_key();
		$this->assertSame( 'invalid', $store->consume( 'auth', $phone, '000000', $now ) );
		$this->assertSame( 'invalid', $store->consume( 'auth', $phone, '000001', $now ) );
		$this->assertSame( 'invalid', $store->consume( 'auth', $phone, '000002', $now ) );
		$this->assertArrayNotHasKey( $key, WpStubs::$options );
		$this->assertSame( 'invalid', $store->consume( 'auth', $phone, '444444', $now ) );
	}

	public function test_challenge_store_resend_cooldown_is_atomic_and_time_bounded(): void {
		$now   = 3000000;
		$clock = static function () use ( &$now ): int {
			return $now;
		};
		$store = new OtpChallengeStore( new OptionLock(), $clock );

		$this->assertSame( 'allowed', $store->reserve_send( 'auth', '09121234567', 60, $now ) );
		$this->assertSame( 'cooldown', $store->reserve_send( 'auth', '09121234567', 60, $now + 59 ) );

		// Purpose is part of the identity: a phone-change send is independent.
		$this->assertSame( 'allowed', $store->reserve_send( 'phone_change', '09121234567', 60, $now ) );
		$this->assertSame( 'cooldown', $store->reserve_send( 'phone_change', '09121234567', 60, $now + 1 ) );

		$now += 60;
		$this->assertSame( 'allowed', $store->reserve_send( 'auth', '09121234567', 60, $now ) );

		$store->discard( 'auth', '09121234567' );
		$this->assertSame( 'invalid', $store->consume( 'auth', '09121234567', '123456', $now ) );
	}

	public function test_rate_limiter_enforces_fixed_window_and_resets(): void {
		$now   = 4000000;
		$clock = static function () use ( &$now ): int {
			return $now;
		};
		$locks = new OptionLock();
		$limit = new RateLimiter( $locks, $clock );

		$this->assertTrue( $limit->attempt( 'send:phone:hash', 2, 60 ) );
		$this->assertTrue( $limit->attempt( 'send:phone:hash', 2, 60 ) );
		$this->assertFalse( $limit->attempt( 'send:phone:hash', 2, 60 ) );
		$this->assertTrue( $limit->attempt( 'send:other', 2, 60 ), 'Independent buckets must not share a budget.' );

		$now += 60;
		$this->assertTrue( $limit->attempt( 'send:phone:hash', 2, 60 ) );
		$this->assertTrue( $limit->attempt( 'send:phone:hash', 2, 60 ) );
		$this->assertFalse( $limit->attempt( 'send:phone:hash', 2, 60 ) );
	}

	public function test_rate_limiter_fails_closed_when_its_lock_is_held(): void {
		$locks  = new OptionLock();
		$limit  = new RateLimiter( $locks );
		$bucket = 'send:busy';
		$option = 'bamero_auth_rate_' . hash( 'sha256', $bucket );
		$lock   = 'bamero_auth_lock_' . hash( 'sha256', 'rate:' . $option );

		WpStubs::$options[ $lock ] = array(
			'token'   => 'other-request',
			'expires' => time() + 30,
		);

		$this->assertFalse( $limit->attempt( $bucket, 5, 60 ) );
		$this->assertArrayNotHasKey( $option, WpStubs::$options );
	}

	public function test_rate_limiter_rejects_invalid_arguments(): void {
		$limit = new RateLimiter( new OptionLock() );

		$cases = array(
			array( '', 1, 10 ),
			array( 'bucket', 0, 10 ),
			array( 'bucket', 1, 0 ),
		);

		foreach ( $cases as $args ) {
			try {
				$limit->attempt( $args[0], $args[1], $args[2] );
				$this->fail( 'Expected InvalidArgumentException.' );
			} catch ( \InvalidArgumentException $e ) {
				$this->assertStringContainsString( 'Invalid rate-limit arguments', $e->getMessage() );
			}
		}
	}

	public function test_melipayamak_provider_fails_closed_when_unconfigured_or_invalid(): void {
		$provider = new MelipayamakProvider( '', 'secret', '3000' );
		$this->assertFalse( $provider->is_configured() );
		$this->assertFalse( $provider->send_otp( '09121234567', '123456' ) );
		$this->assertSame( array(), WpStubs::$http_requests );

		$configured = new MelipayamakProvider( 'user', 'secret', '3000' );
		$this->assertTrue( $configured->is_configured() );
		$this->assertFalse( $configured->send_otp( 'invalid', '123456' ) );
		$this->assertFalse( $configured->send_otp( '09121234567', '12345' ) );
		$this->assertSame( array(), WpStubs::$http_requests );

		$http = new MelipayamakProvider( 'user', 'secret', '3000', 'http://insecure.example/api' );
		$this->assertFalse( $http->send_otp( '09121234567', '123456' ) );
		$this->assertSame( array(), WpStubs::$http_requests );
	}

	public function test_melipayamak_provider_posts_documented_fields_over_https_and_requires_retstatus_1(): void {
		$endpoint = MelipayamakProvider::ENDPOINT;
		$this->assertSame( 'https://rest.payamak-panel.com/api/SendSMS/SendOtp', $endpoint );

		$provider = new MelipayamakProvider( 'user-name', 'secret-pass', '30001234' );

		WpStubs::$http_responses[ $endpoint ] = array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode(
				array(
					'RetStatus' => 1,
					'Value'     => 'ok',
				)
			),
		);

		$this->assertTrue( $provider->send_otp( '09121234567', '654321' ) );
		$this->assertCount( 1, WpStubs::$http_requests );

		$request = WpStubs::$http_requests[0];
		$this->assertSame( $endpoint, $request['url'] );
		$this->assertSame( 10, $request['args']['timeout'] );
		$this->assertTrue( $request['args']['sslverify'] );
		$this->assertSame(
			array(
				'username' => 'user-name',
				'password' => 'secret-pass',
				'to'       => '09121234567',
				'from'     => '30001234',
				'code'     => '654321',
			),
			$request['args']['body']
		);
	}

	public function test_melipayamak_provider_rejects_transport_http_malformed_and_unsuccessful_responses(): void {
		$endpoint = MelipayamakProvider::ENDPOINT;
		$provider = new MelipayamakProvider( 'user', 'secret', '3000' );

		$responses = array(
			'wp error'       => new \WP_Error( 'http_request_failed', 'timeout' ),
			'http 500'       => array(
				'response' => array( 'code' => 500 ),
				'body'     => '{"RetStatus":1}',
			),
			'http 302'       => array(
				'response' => array( 'code' => 302 ),
				'body'     => '{"RetStatus":1}',
			),
			'not json'       => array(
				'response' => array( 'code' => 200 ),
				'body'     => 'not-json',
			),
			'json scalar'    => array(
				'response' => array( 'code' => 200 ),
				'body'     => '"ok"',
			),
			'retstatus 0'    => array(
				'response' => array( 'code' => 200 ),
				'body'     => json_encode(
					array(
						'RetStatus' => 0,
						'Message'   => 'failed',
					)
				),
			),
			'missing status' => array(
				'response' => array( 'code' => 200 ),
				'body'     => '{"Value":"x"}',
			),
		);

		foreach ( $responses as $label => $response ) {
			WpStubs::$http_responses[ $endpoint ] = $response;
			$this->assertFalse(
				$provider->send_otp( '09121234567', '123456' ),
				'Provider must fail closed for response case: ' . $label
			);
		}

		// Documented success only counts on HTTP 2xx with explicit RetStatus 1.
		WpStubs::$http_responses[ $endpoint ] = array(
			'response' => array( 'code' => 201 ),
			'body'     => json_encode( array( 'RetStatus' => '1' ) ),
		);
		$this->assertTrue( $provider->send_otp( '09121234567', '123456' ) );
	}

	public function test_audit_logger_redacts_secret_context_keys_and_maps_unknown_level(): void {
		$logger = new WcAuthAuditLogger();
		$logger->log(
			'unexpected-level',
			'auth.test',
			array(
				'otp'          => '123456',
				'code'         => '123456',
				'password'     => 'secret-pass',
				'secret'       => 'hidden',
				'username'     => 'melipayamak-user',
				'phone'        => '09121234567',
				'number'       => '09121234567',
				'phone_masked' => '0912*****67',
				'user_id'      => 42,
			)
		);

		$this->assertCount( 1, WpStubs::$logger_calls );
		$call = WpStubs::$logger_calls[0];
		$this->assertSame( 'info', $call[0], 'Unknown levels must normalize to info.' );
		$this->assertSame( 'auth.test', $call[1] );
		$this->assertSame( 'bamero-auth', $call[2]['source'] );
		$this->assertSame(
			array(
				'phone_masked' => '0912*****67',
				'user_id'      => 42,
			),
			$call[2]['context']
		);
	}
}
