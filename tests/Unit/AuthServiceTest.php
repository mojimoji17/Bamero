<?php
/**
 * Deterministic end-to-end unit tests for the SMS OTP AuthService flow.
 *
 * Uses only test doubles for the SMS provider and WordPress functions; no
 * live SMS, network call or real WordPress authentication runtime runs here.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Auth\AuthPolicy;
use Bamero\Auth\AuthService;
use Bamero\Auth\OptionLock;
use Bamero\Auth\OtpChallengeStore;
use Bamero\Auth\PhoneNumber;
use Bamero\Auth\RateLimiter;
use Bamero\Auth\UserAccountService;
use Bamero\Tests\Support\FakeSmsProvider;
use Bamero\Tests\Support\SpyAuthAuditLogger;
use Bamero\Tests\Support\WpStubs;
use PHPUnit\Framework\TestCase;

final class AuthServiceTest extends TestCase {

	private int $now = 5000000;

	private FakeSmsProvider $provider;

	private OptionLock $locks;

	private OtpChallengeStore $challenges;

	private RateLimiter $limiter;

	private UserAccountService $accounts;

	private SpyAuthAuditLogger $audit;

	private AuthService $service;

	private string $ip    = '203.0.113.10';
	private string $phone = '09121234567';

	protected function setUp(): void {
		WpStubs::reset();
		$this->now        = 5000000;
		$clock            = function (): int {
			return $this->now;
		};
		$this->provider   = new FakeSmsProvider();
		$this->locks      = new OptionLock();
		$this->challenges = new OtpChallengeStore( $this->locks, $clock );
		$this->limiter    = new RateLimiter( $this->locks, $clock );
		$this->accounts   = new UserAccountService( $clock );
		$this->audit      = new SpyAuthAuditLogger();
		$this->service    = new AuthService(
			$this->provider,
			$this->challenges,
			$this->limiter,
			$this->locks,
			$this->accounts,
			$this->audit,
			$clock
		);
	}

	protected function tearDown(): void {
		WpStubs::reset();
	}

	private function challenge_option( string $purpose, string $phone ): string {
		$identity = hash_hmac( 'sha256', $purpose . '|' . $phone, wp_salt( 'auth' ) );

		return 'bamero_auth_challenge_' . $identity;
	}

	private function seed_limit( string $bucket, int $limit, int $window ): void {
		for ( $i = 0; $i < $limit; ++$i ) {
			$this->assertTrue( $this->limiter->attempt( $bucket, $limit, $window ), 'Seeding limit attempt #' . ( $i + 1 ) . ' should be allowed.' );
		}

		$this->assertFalse( $this->limiter->attempt( $bucket, $limit, $window ), 'Seeded bucket should be exhausted.' );
	}

	private function to_persian_digits( string $value ): string {
		return strtr(
			$value,
			array(
				'0' => '۰',
				'1' => '۱',
				'2' => '۲',
				'3' => '۳',
				'4' => '۴',
				'5' => '۵',
				'6' => '۶',
				'7' => '۷',
				'8' => '۸',
				'9' => '۹',
			)
		);
	}

	public function test_request_login_otp_sends_normalized_code_and_stores_only_hashed_data(): void {
		$raw    = '۰۹۱۲ ۱۲۳ ۴۵۶۷';
		$result = $this->service->request_login_otp( $raw, $this->ip );

		$this->assertSame( 'sent', $result );
		$this->assertCount( 1, $this->provider->sent );
		$this->assertSame( $this->phone, $this->provider->sent[0]['phone'] );
		$code = $this->provider->sent[0]['code'];
		$this->assertMatchesRegularExpression( '/^\d{6}$/', $code );

		$blob = serialize( WpStubs::$options ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Assertion inspects recorded test-double option storage for secret leakage only.
		$this->assertStringNotContainsString( $code, $blob );
		$this->assertStringNotContainsString( $this->phone, $blob );

		$option = $this->challenge_option( AuthPolicy::PURPOSE_AUTH, $this->phone );
		$this->assertArrayHasKey( $option, WpStubs::$options );
		$record = WpStubs::$options[ $option ];
		$this->assertIsArray( $record );
		$this->assertSame( AuthPolicy::PURPOSE_AUTH, $record['purpose'] );
		$this->assertSame( hash_hmac( 'sha256', 'auth|' . $this->phone . '|' . $code, wp_salt( 'auth' ) ), $record['hash'] );
		$this->assertNotSame( $code, $record['hash'] );
		$this->assertSame( $this->now + AuthPolicy::OTP_TTL, $record['expires'] );
		$this->assertSame( 0, $record['attempts'] );
		$this->assertSame( AuthPolicy::MAX_VERIFY_ATTEMPTS, $record['max_attempts'] );

		$sent = $this->audit->for_event( 'auth.otp_sent' );
		$this->assertCount( 1, $sent );
		$this->assertSame( PhoneNumber::mask( $this->phone ), $sent[0]['context']['phone_masked'] );
		$this->assertSame( AuthPolicy::PURPOSE_AUTH, $sent[0]['context']['purpose'] );
		$this->assertNotContains( $this->phone, $this->audit->context_values(), 'Audit context must never contain the full phone.' );
		$this->assertNotContains( $code, $this->audit->context_values(), 'Audit context must never contain the OTP.' );
		$this->assertNotContains( $this->ip, $this->audit->context_values(), 'Audit context must not contain the raw IP.' );
	}

	public function test_request_login_otp_rejects_invalid_phone_without_contacting_provider(): void {
		$result = $this->service->request_login_otp( 'not-a-phone', $this->ip );

		$this->assertSame( 'invalid_phone', $result );
		$this->assertSame( array(), $this->provider->sent );
		$this->assertSame( array(), $this->audit->for_event( 'auth.otp_sent' ) );
	}

	public function test_resend_cooldown_blocks_until_window_then_sends_fresh_challenge(): void {
		$this->assertSame( 'sent', $this->service->request_login_otp( $this->phone, $this->ip ) );
		$this->assertSame( 'cooldown', $this->service->request_login_otp( $this->phone, $this->ip ) );
		$this->assertCount( 1, $this->provider->sent );

		$this->now += AuthPolicy::RESEND_COOLDOWN - 1;
		$this->assertSame( 'cooldown', $this->service->request_login_otp( $this->phone, $this->ip ) );
		$this->assertCount( 1, $this->provider->sent );

		++$this->now;
		$this->assertSame( 'sent', $this->service->request_login_otp( $this->phone, $this->ip ) );
		$this->assertCount( 2, $this->provider->sent );

		$code = $this->provider->last_code( $this->phone );
		$ok   = $this->service->verify_otp( $this->phone, $code, $this->ip );
		$this->assertTrue( $ok->ok );
	}

	public function test_request_login_otp_enforces_per_phone_rate_limit(): void {
		for ( $i = 0; $i < AuthPolicy::PHONE_SEND_LIMIT; ++$i ) {
			$this->assertSame( 'sent', $this->service->request_login_otp( $this->phone, $this->ip ), 'Send #' . ( $i + 1 ) . ' should be allowed.' );
			$this->now += AuthPolicy::RESEND_COOLDOWN + 1;
		}
		$this->assertCount( AuthPolicy::PHONE_SEND_LIMIT, $this->provider->sent );

		$this->assertSame( 'throttled', $this->service->request_login_otp( $this->phone, $this->ip ) );
		$this->assertCount( AuthPolicy::PHONE_SEND_LIMIT, $this->provider->sent );

		$limited = $this->audit->for_event( 'auth.otp_send_rate_limited' );
		$this->assertCount( 1, $limited );
		$this->assertSame( PhoneNumber::mask( $this->phone ), $limited[0]['context']['phone_masked'] );
	}

	public function test_request_login_otp_enforces_per_ip_rate_limit(): void {
		for ( $i = 0; $i < AuthPolicy::IP_SEND_LIMIT; ++$i ) {
			$phone = sprintf( '0912%07d', $i );
			$this->assertSame( 'sent', $this->service->request_login_otp( $phone, $this->ip ), 'IP send #' . ( $i + 1 ) . ' should be allowed.' );
		}
		$this->assertCount( AuthPolicy::IP_SEND_LIMIT, $this->provider->sent );

		$this->assertSame( 'throttled', $this->service->request_login_otp( '09120000999', $this->ip ) );
		$this->assertCount( AuthPolicy::IP_SEND_LIMIT, $this->provider->sent );
	}

	public function test_request_login_otp_enforces_per_subnet_send_rate_limit(): void {
		// IPv4 /24 subnet of 203.0.113.10 is 203.0.113.0/24.
		$this->seed_limit(
			'otp_send:subnet:203.0.113.0/24',
			AuthPolicy::SUBNET_SEND_LIMIT,
			AuthPolicy::SUBNET_SEND_WINDOW
		);

		$this->assertSame( 'throttled', $this->service->request_login_otp( $this->phone, $this->ip ) );
		$this->assertSame( array(), $this->provider->sent );
	}

	public function test_request_login_otp_enforces_global_send_rate_limit(): void {
		$this->seed_limit(
			'otp_send:global',
			AuthPolicy::GLOBAL_SEND_LIMIT,
			AuthPolicy::GLOBAL_SEND_WINDOW
		);

		$this->assertSame( 'throttled', $this->service->request_login_otp( $this->phone, $this->ip ) );
		$this->assertSame( array(), $this->provider->sent );
	}

	public function test_verify_phone_rate_limit_does_not_consume_challenge(): void {
		$this->seed_limit(
			'otp_verify:phone:' . hash( 'sha256', $this->phone ),
			AuthPolicy::PHONE_VERIFY_LIMIT,
			AuthPolicy::PHONE_VERIFY_WINDOW
		);
		$this->assertTrue( $this->challenges->store( AuthPolicy::PURPOSE_AUTH, $this->phone, '123456', AuthPolicy::OTP_TTL, AuthPolicy::MAX_VERIFY_ATTEMPTS, $this->now ) );

		$result = $this->service->verify_otp( $this->phone, '123456', $this->ip );

		$this->assertFalse( $result->ok );
		$this->assertSame( 'throttled', $result->code );
		$this->assertSame( 0, WpStubs::$current_user_id );
		$this->assertCount( 1, $this->audit->for_event( 'auth.otp_verify_rate_limited' ) );
		$this->assertSame( 'ok', $this->challenges->consume( AuthPolicy::PURPOSE_AUTH, $this->phone, '123456', $this->now ), 'Throttled verification must not consume the OTP.' );
	}

	public function test_verify_ip_rate_limit_does_not_consume_challenge(): void {
		$this->seed_limit(
			'otp_verify:ip:' . hash( 'sha256', $this->ip ),
			AuthPolicy::IP_VERIFY_LIMIT,
			AuthPolicy::IP_VERIFY_WINDOW
		);
		$this->assertTrue( $this->challenges->store( AuthPolicy::PURPOSE_AUTH, $this->phone, '123456', AuthPolicy::OTP_TTL, AuthPolicy::MAX_VERIFY_ATTEMPTS, $this->now ) );

		$result = $this->service->verify_otp( $this->phone, '123456', $this->ip );

		$this->assertFalse( $result->ok );
		$this->assertSame( 'throttled', $result->code );
		$this->assertSame( 'ok', $this->challenges->consume( AuthPolicy::PURPOSE_AUTH, $this->phone, '123456', $this->now ) );
	}

	public function test_verify_subnet_rate_limit_does_not_consume_challenge(): void {
		// IPv4 /24 subnet of 203.0.113.10 is 203.0.113.0/24.
		$this->seed_limit(
			'otp_verify:subnet:203.0.113.0/24',
			AuthPolicy::SUBNET_VERIFY_LIMIT,
			AuthPolicy::SUBNET_VERIFY_WINDOW
		);
		$this->assertTrue( $this->challenges->store( AuthPolicy::PURPOSE_AUTH, $this->phone, '123456', AuthPolicy::OTP_TTL, AuthPolicy::MAX_VERIFY_ATTEMPTS, $this->now ) );

		$result = $this->service->verify_otp( $this->phone, '123456', $this->ip );

		$this->assertFalse( $result->ok );
		$this->assertSame( 'throttled', $result->code );
		$this->assertSame( 'ok', $this->challenges->consume( AuthPolicy::PURPOSE_AUTH, $this->phone, '123456', $this->now ) );
	}

	public function test_verify_global_rate_limit_does_not_consume_challenge(): void {
		$this->seed_limit(
			'otp_verify:global',
			AuthPolicy::GLOBAL_VERIFY_LIMIT,
			AuthPolicy::GLOBAL_VERIFY_WINDOW
		);
		$this->assertTrue( $this->challenges->store( AuthPolicy::PURPOSE_AUTH, $this->phone, '123456', AuthPolicy::OTP_TTL, AuthPolicy::MAX_VERIFY_ATTEMPTS, $this->now ) );

		$result = $this->service->verify_otp( $this->phone, '123456', $this->ip );

		$this->assertFalse( $result->ok );
		$this->assertSame( 'throttled', $result->code );
		$this->assertSame( 'ok', $this->challenges->consume( AuthPolicy::PURPOSE_AUTH, $this->phone, '123456', $this->now ) );
	}

	public function test_provider_failure_discards_challenge_and_retry_after_cooldown_succeeds(): void {
		$this->provider->succeeds = false;
		$this->assertSame( 'provider_unavailable', $this->service->request_login_otp( $this->phone, $this->ip ) );
		$code = $this->provider->last_code( $this->phone );
		$this->assertMatchesRegularExpression( '/^\d{6}$/', $code );

		$failed = $this->audit->for_event( 'auth.otp_provider_failed' );
		$this->assertCount( 1, $failed );
		$this->assertSame( PhoneNumber::mask( $this->phone ), $failed[0]['context']['phone_masked'] );

		$this->assertFalse( $this->service->verify_otp( $this->phone, $code, $this->ip )->ok, 'A failed provider send must not leave a usable challenge.' );
		$this->assertSame( array(), WpStubs::$auth_cookies );

		$this->assertSame( 'cooldown', $this->service->request_login_otp( $this->phone, $this->ip ) );
		$this->now               += AuthPolicy::RESEND_COOLDOWN + 1;
		$this->provider->succeeds = true;
		$this->assertSame( 'sent', $this->service->request_login_otp( $this->phone, $this->ip ) );
		$this->assertCount( 2, $this->provider->sent );
	}

	public function test_provider_exception_fails_closed_without_logging_exception_or_secrets(): void {
		$this->provider->throws = new \RuntimeException( 'provider secret password=abc phone=' . $this->phone );

		$this->assertSame( 'provider_unavailable', $this->service->request_login_otp( $this->phone, $this->ip ) );
		$this->assertCount( 1, $this->audit->for_event( 'auth.otp_provider_failed' ) );

		$bag = json_encode( $this->audit->entries, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR );
		$this->assertStringNotContainsString( 'provider secret', $bag );
		$this->assertStringNotContainsString( 'password=abc', $bag );
		$this->assertStringNotContainsString( $this->phone, $bag );
		$this->assertSame( array(), WpStubs::$logger_calls );
	}

	public function test_verify_success_creates_customer_logs_in_and_replays_are_rejected(): void {
		$this->assertSame( 'sent', $this->service->request_login_otp( '+98 912 123 4567', $this->ip ) );
		$code    = $this->provider->last_code( $this->phone );
		$persian = $this->to_persian_digits( substr( $code, 0, 3 ) . ' ' . substr( $code, 3 ) );

		$result = $this->service->verify_otp( '+98 912 123 4567', $persian, $this->ip, true );

		$this->assertTrue( $result->ok );
		$this->assertSame( 'ok', $result->code );
		$this->assertGreaterThan( 0, $result->user_id );

		$user = get_user_by( 'id', $result->user_id );
		$this->assertInstanceOf( \WP_User::class, $user );
		$this->assertMatchesRegularExpression( '/^bamero_u_[0-9a-f]{16}$/', $user->user_login );
		$this->assertSame( array( 'customer' ), $user->roles );
		$this->assertSame( $this->phone, WpStubs::$user_meta[ $user->ID ][ AuthPolicy::PHONE_META ] );
		$this->assertSame( $this->now, WpStubs::$user_meta[ $user->ID ][ AuthPolicy::AUTH_TIME_META ] );

		$this->assertCount( 1, WpStubs::$auth_cookies );
		$cookie = WpStubs::$auth_cookies[0];
		$this->assertSame( $user->ID, $cookie['user_id'] );
		$this->assertTrue( $cookie['remember'] );
		$this->assertTrue( $cookie['secure'] );
		$this->assertNotSame( '', $cookie['token'] );
		$this->assertSame( $user->ID, WpStubs::$current_user_id );
		$this->assertTrue( WpStubs::$logged_in );

		$successes = $this->audit->for_event( 'auth.login_success' );
		$this->assertCount( 1, $successes );
		$this->assertTrue( $successes[0]['context']['created'] );
		$this->assertFalse( $successes[0]['context']['claimed_legacy'] );
		$this->assertSame( PhoneNumber::mask( $this->phone ), $successes[0]['context']['phone_masked'] );

		$replay = $this->service->verify_otp( $this->phone, $code, $this->ip );
		$this->assertFalse( $replay->ok );
		$this->assertSame( 'invalid', $replay->code );
		$this->assertCount( 1, WpStubs::$auth_cookies, 'Replay must not establish a second session.' );

		$this->now += AuthPolicy::RESEND_COOLDOWN + 1;
		$this->assertSame( 'sent', $this->service->request_login_otp( $this->phone, $this->ip ) );
		$second_code = $this->provider->last_code( $this->phone );
		$second      = $this->service->verify_otp( $this->phone, $second_code, $this->ip, false );
		$this->assertTrue( $second->ok );
		$this->assertSame( $result->user_id, $second->user_id );
		$this->assertCount( 2, WpStubs::$auth_cookies );
		$this->assertFalse( WpStubs::$auth_cookies[1]['remember'] );
		$this->assertNotSame( $cookie['token'], WpStubs::$auth_cookies[1]['token'] );
		$successes = $this->audit->for_event( 'auth.login_success' );
		$this->assertCount( 2, $successes );
		$this->assertFalse( $successes[1]['context']['created'] );
		$this->assertCount( 1, WpStubs::$users );

		$this->assertNotContains( $this->phone, $this->audit->context_values() );
		$this->assertNotContains( $code, $this->audit->context_values() );
		$this->assertNotContains( $second_code, $this->audit->context_values() );
	}

	public function test_verify_invalid_and_malformed_inputs_return_generic_invalid(): void {
		$this->assertFalse( $this->service->verify_otp( 'not-a-phone', '123456', $this->ip )->ok );
		$this->assertSame( 'invalid', $this->service->verify_otp( $this->phone, 'abc', $this->ip )->code );
		$this->assertSame( 'invalid', $this->service->verify_otp( $this->phone, '123456', $this->ip )->code );
		$this->assertSame( array(), WpStubs::$auth_cookies );
		$this->assertSame( 0, WpStubs::$current_user_id );
	}

	public function test_expired_challenge_returns_generic_invalid_and_is_removed(): void {
		$this->assertSame( 'sent', $this->service->request_login_otp( $this->phone, $this->ip ) );
		$code       = $this->provider->last_code( $this->phone );
		$this->now += AuthPolicy::OTP_TTL + 1;

		$result = $this->service->verify_otp( $this->phone, $code, $this->ip );

		$this->assertFalse( $result->ok );
		$this->assertSame( 'invalid', $result->code );
		$this->assertSame( array(), WpStubs::$auth_cookies );
		$this->assertArrayNotHasKey( $this->challenge_option( AuthPolicy::PURPOSE_AUTH, $this->phone ), WpStubs::$options );
		$rejected = $this->audit->for_event( 'auth.otp_rejected' );
		$this->assertNotEmpty( $rejected );
		$last = end( $rejected );
		$this->assertIsArray( $last );
		$this->assertSame( 'expired', $last['context']['reason'] );
	}

	public function test_attempt_limit_rejects_even_the_correct_code_after_max_wrong_attempts(): void {
		$this->assertSame( 'sent', $this->service->request_login_otp( $this->phone, $this->ip ) );
		$code  = $this->provider->last_code( $this->phone );
		$wrong = '000000' === $code ? '111111' : '000000';

		for ( $i = 0; $i < AuthPolicy::MAX_VERIFY_ATTEMPTS; ++$i ) {
			$attempt = $this->service->verify_otp( $this->phone, $wrong, $this->ip );
			$this->assertFalse( $attempt->ok );
			$this->assertSame( 'invalid', $attempt->code );
		}

		$after = $this->service->verify_otp( $this->phone, $code, $this->ip );
		$this->assertFalse( $after->ok, 'Correct code after max attempts must be rejected.' );
		$this->assertSame( 'invalid', $after->code );
		$this->assertCount( 0, WpStubs::$auth_cookies );
	}

	public function test_challenge_lock_contention_maps_to_busy_without_consuming(): void {
		$this->assertSame( 'sent', $this->service->request_login_otp( $this->phone, $this->ip ) );
		$code                      = $this->provider->last_code( $this->phone );
		$identity                  = hash_hmac( 'sha256', 'auth|' . $this->phone, wp_salt( 'auth' ) );
		$lock                      = 'bamero_auth_lock_' . hash( 'sha256', 'otp:verify:' . $identity );
		WpStubs::$options[ $lock ] = array(
			'token'   => 'other-request',
			'expires' => time() + 30,
		);

		$result = $this->service->verify_otp( $this->phone, $code, $this->ip );
		$this->assertFalse( $result->ok );
		$this->assertSame( 'busy', $result->code );

		unset( WpStubs::$options[ $lock ] );
		$this->assertTrue( $this->service->verify_otp( $this->phone, $code, $this->ip )->ok );
	}

	public function test_account_lock_contention_after_code_consume_returns_busy_and_requires_new_otp(): void {
		$this->assertSame( 'sent', $this->service->request_login_otp( $this->phone, $this->ip ) );
		$code                      = $this->provider->last_code( $this->phone );
		$scope                     = 'auth:account:' . hash( 'sha256', $this->phone );
		$lock                      = 'bamero_auth_lock_' . hash( 'sha256', $scope );
		WpStubs::$options[ $lock ] = array(
			'token'   => 'other-request',
			'expires' => time() + 30,
		);

		$result = $this->service->verify_otp( $this->phone, $code, $this->ip );

		$this->assertFalse( $result->ok );
		$this->assertSame( 'busy', $result->code );
		$this->assertCount( 0, WpStubs::$users );
		$this->assertSame( array(), WpStubs::$auth_cookies );
		$this->assertSame( array(), $this->audit->for_event( 'auth.login_success' ) );
		$this->assertCount( 1, $this->audit->for_event( 'auth.account_lock_busy' ) );

		unset( WpStubs::$options[ $lock ] );
		$this->assertSame( 'invalid', $this->service->verify_otp( $this->phone, $code, $this->ip )->code, 'Consumed OTP must not be reusable after lock release.' );

		$this->now += AuthPolicy::RESEND_COOLDOWN + 1;
		$this->assertSame( 'sent', $this->service->request_login_otp( $this->phone, $this->ip ) );
		$this->assertTrue( $this->service->verify_otp( $this->phone, $this->provider->last_code( $this->phone ), $this->ip )->ok );
	}

	public function test_privileged_numbers_receive_same_generic_responses_without_provider_call(): void {
		WpStubs::create_user( 'shop_manager', array( 'shop_manager' ), array( AuthPolicy::PHONE_META => '09121111111' ) );
		WpStubs::create_user( 'admin', array( 'administrator' ), array( AuthPolicy::BILLING_PHONE_META => '09122222222' ) );

		foreach ( array( '+98 912 111 1111', '0912 222 2222' ) as $raw ) {
			$this->assertSame( 'sent', $this->service->request_login_otp( $raw, $this->ip ) );
			$this->assertSame( 'cooldown', $this->service->request_login_otp( $raw, $this->ip ), 'Privileged suppression must mimic the normal cooldown response.' );
		}

		$this->assertSame( array(), $this->provider->sent );
		$suppressed = $this->audit->for_event( 'auth.otp_suppressed_privileged' );
		$this->assertCount( 2, $suppressed );
		$this->assertArrayNotHasKey( $this->challenge_option( AuthPolicy::PURPOSE_AUTH, '09121111111' ), WpStubs::$options );
		$this->assertArrayNotHasKey( $this->challenge_option( AuthPolicy::PURPOSE_AUTH, '09122222222' ), WpStubs::$options );
	}

	public function test_verify_refuses_privileged_and_ambiguous_accounts_without_session(): void {
		$admin = WpStubs::create_user( 'admin', array( 'shop_manager' ), array( AuthPolicy::PHONE_META => $this->phone ) );
		$this->assertTrue( $this->challenges->store( AuthPolicy::PURPOSE_AUTH, $this->phone, '123456', AuthPolicy::OTP_TTL, AuthPolicy::MAX_VERIFY_ATTEMPTS, $this->now ) );

		$result = $this->service->verify_otp( $this->phone, '123456', $this->ip );
		$this->assertFalse( $result->ok );
		$this->assertSame( 'account_unavailable', $result->code );
		$this->assertSame( array(), WpStubs::$auth_cookies );
		$this->assertSame( 0, WpStubs::$current_user_id );
		$this->assertCount( 1, WpStubs::$users );
		$unavailable = $this->audit->for_event( 'auth.account_unavailable' );
		$this->assertCount( 1, $unavailable );
		$this->assertSame( 'privileged', $unavailable[0]['context']['reason'] );
		$this->assertSame( $admin->ID, (int) array_key_first( WpStubs::$users ) );

		WpStubs::reset();
		WpStubs::create_user( 'legacy_a', array( 'customer' ), array( AuthPolicy::BILLING_PHONE_META => '09121234567' ) );
		WpStubs::create_user( 'legacy_b', array( 'customer' ), array( AuthPolicy::BILLING_PHONE_META => '+98 912 123 4567' ) );
		$this->assertTrue( $this->challenges->store( AuthPolicy::PURPOSE_AUTH, $this->phone, '123456', AuthPolicy::OTP_TTL, AuthPolicy::MAX_VERIFY_ATTEMPTS, $this->now ) );

		$ambiguous = $this->service->verify_otp( $this->phone, '123456', $this->ip );
		$this->assertFalse( $ambiguous->ok );
		$this->assertSame( 'account_unavailable', $ambiguous->code );
		$this->assertSame( array(), WpStubs::$auth_cookies );
		$this->assertCount( 2, WpStubs::$users );
		$this->assertSame( 'ambiguous', $this->audit->for_event( 'auth.account_unavailable' )[1]['context']['reason'] );
	}

	public function test_phone_change_request_validates_fresh_auth_uniqueness_and_purpose_binding(): void {
		$user  = WpStubs::create_user(
			'bamero_u_change',
			array( 'customer' ),
			array(
				AuthPolicy::PHONE_META         => '09120000001',
				AuthPolicy::BILLING_PHONE_META => '09120000001',
			)
		);
		$used  = WpStubs::create_user( 'legacy_other', array( 'customer' ), array( AuthPolicy::BILLING_PHONE_META => '09120000003' ) );
		$admin = WpStubs::create_user( 'admin_change', array( 'administrator' ), array( AuthPolicy::PHONE_META => '09120000004' ) );

		$this->assertSame( 'account_unavailable', $this->service->request_phone_change( 9999, '09120000002', $this->ip ) );
		$this->assertSame( 'account_unavailable', $this->service->request_phone_change( $admin->ID, '09120000002', $this->ip ) );
		$this->assertSame( 'reauth_required', $this->service->request_phone_change( $user->ID, '09120000002', $this->ip ) );
		$this->assertSame( array(), $this->provider->sent );

		$this->accounts->mark_authenticated( $user->ID, $this->now );
		$this->assertSame( 'invalid_phone', $this->service->request_phone_change( $user->ID, '12345', $this->ip ) );
		$this->assertSame( 'same_phone', $this->service->request_phone_change( $user->ID, '09120000001', $this->ip ) );
		$this->assertSame( 'in_use', $this->service->request_phone_change( $user->ID, '09120000003', $this->ip ) );
		$this->assertSame( array(), $this->provider->sent );
		$this->assertCount( 1, $this->audit->for_event( 'auth.phone_change_in_use' ) );

		$this->assertSame( 'sent', $this->service->request_phone_change( $user->ID, '+98 912 000 0002', $this->ip ) );
		$code = $this->provider->last_code( '09120000002' );
		$this->assertMatchesRegularExpression( '/^\d{6}$/', $code );
		$this->assertArrayHasKey( $this->challenge_option( AuthPolicy::PURPOSE_PHONE_CHANGE, '09120000002' ), WpStubs::$options );

		$cross = $this->service->verify_otp( '09120000002', $code, $this->ip );
		$this->assertFalse( $cross->ok, 'Phone-change OTP must not authenticate a login.' );
		$this->assertSame( 'invalid', $cross->code );
		$this->assertSame( array(), WpStubs::$auth_cookies );

		$confirmed = $this->service->confirm_phone_change( $user->ID, '09120000002', $code, $this->ip );
		$this->assertTrue( $confirmed->ok );
		$this->assertSame( 'phone_changed', $confirmed->code );
		$this->assertSame( $user->ID, $confirmed->user_id );
		$this->assertSame( '09120000002', WpStubs::$user_meta[ $user->ID ][ AuthPolicy::PHONE_META ] );
		$this->assertSame( '09120000002', WpStubs::$user_meta[ $user->ID ][ AuthPolicy::BILLING_PHONE_META ] );
		$this->assertCount( 1, $this->audit->for_event( 'auth.phone_changed' ) );
		$this->assertSame( array(), WpStubs::$auth_cookies );

		$replay = $this->service->confirm_phone_change( $user->ID, '09120000002', $code, $this->ip );
		$this->assertFalse( $replay->ok );
		$this->assertSame( 'invalid', $replay->code );
		$this->assertSame( '09120000002', WpStubs::$user_meta[ $user->ID ][ AuthPolicy::PHONE_META ] );

		$this->assertSame( 'in_use', $this->service->request_phone_change( $user->ID, '09120000003', $this->ip ) );
		$this->assertSame( 'sent', $this->service->request_phone_change( $user->ID, '09120000005', $this->ip ) );
		$this->assertNotSame( $used->ID, $admin->ID );
	}

	public function test_phone_change_confirm_requires_fresh_auth_and_rechecks_conflicts(): void {
		$user  = WpStubs::create_user(
			'bamero_u_confirm',
			array( 'customer' ),
			array(
				AuthPolicy::PHONE_META         => '09120000001',
				AuthPolicy::BILLING_PHONE_META => '09120000001',
			)
		);
		$admin = WpStubs::create_user( 'admin_confirm', array( 'administrator' ), array( AuthPolicy::PHONE_META => '09120000009' ) );

		$this->assertSame( 'account_unavailable', $this->service->confirm_phone_change( $admin->ID, '09120000002', '123456', $this->ip )->code );
		$this->assertSame( 'reauth_required', $this->service->request_phone_change( $user->ID, '09120000002', $this->ip ) );

		$this->accounts->mark_authenticated( $user->ID, $this->now );
		$this->assertSame( 'sent', $this->service->request_phone_change( $user->ID, '09120000002', $this->ip ) );
		$code = $this->provider->last_code( '09120000002' );

		// Stale fresh-auth check refuses before consuming the challenge.
		$this->accounts->mark_authenticated( $user->ID, $this->now - AuthPolicy::FRESH_AUTH_WINDOW - 1 );
		$stale = $this->service->confirm_phone_change( $user->ID, '09120000002', $code, $this->ip );
		$this->assertFalse( $stale->ok );
		$this->assertSame( 'reauth_required', $stale->code );
		$this->assertArrayHasKey( $this->challenge_option( AuthPolicy::PURPOSE_PHONE_CHANGE, '09120000002' ), WpStubs::$options );

		// A user claiming the same phone after send makes confirmation fail closed.
		$this->accounts->mark_authenticated( $user->ID, $this->now );
		WpStubs::create_user( 'race_winner', array( 'customer' ), array( AuthPolicy::PHONE_META => '09120000002' ) );
		$race = $this->service->confirm_phone_change( $user->ID, '09120000002', $code, $this->ip );
		$this->assertFalse( $race->ok );
		$this->assertSame( 'in_use', $race->code );
		$this->assertSame( '09120000001', WpStubs::$user_meta[ $user->ID ][ AuthPolicy::PHONE_META ] );
		$this->assertCount( 1, $this->audit->for_event( 'auth.phone_change_in_use' ) );

		// Code was consumed before the conflict; replay is rejected.
		$replay = $this->service->confirm_phone_change( $user->ID, '09120000002', $code, $this->ip );
		$this->assertSame( 'invalid', $replay->code );
	}

	public function test_phone_change_confirm_enforces_verify_rate_limit_without_consuming_challenge(): void {
		$user = WpStubs::create_user(
			'bamero_u_limit',
			array( 'customer' ),
			array(
				AuthPolicy::PHONE_META         => '09120000001',
				AuthPolicy::BILLING_PHONE_META => '09120000001',
			)
		);
		$this->accounts->mark_authenticated( $user->ID, $this->now );
		$new_phone = '09120000006';
		$this->assertTrue( $this->challenges->store( AuthPolicy::PURPOSE_PHONE_CHANGE, $new_phone, '123456', AuthPolicy::OTP_TTL, AuthPolicy::MAX_VERIFY_ATTEMPTS, $this->now ) );
		$this->seed_limit(
			'otp_verify:phone:' . hash( 'sha256', $new_phone ),
			AuthPolicy::PHONE_VERIFY_LIMIT,
			AuthPolicy::PHONE_VERIFY_WINDOW
		);

		$result = $this->service->confirm_phone_change( $user->ID, $new_phone, '123456', $this->ip );

		$this->assertFalse( $result->ok );
		$this->assertSame( 'throttled', $result->code );
		$this->assertCount( 1, $this->audit->for_event( 'auth.phone_change_rate_limited' ) );
		$this->assertSame( 'ok', $this->challenges->consume( AuthPolicy::PURPOSE_PHONE_CHANGE, $new_phone, '123456', $this->now ) );
	}

	public function test_audit_events_across_login_and_phone_change_never_log_secrets_or_identifiers(): void {
		$phone_a = $this->phone;
		$phone_b = '09129999999';

		$this->assertSame( 'sent', $this->service->request_login_otp( $phone_a, $this->ip ) );
		$code_a = $this->provider->last_code( $phone_a );
		$wrong  = '000000' === $code_a ? '111111' : '000000';
		$this->assertFalse( $this->service->verify_otp( $phone_a, $wrong, $this->ip )->ok );

		$this->now += AuthPolicy::RESEND_COOLDOWN + 1;
		$this->assertSame( 'sent', $this->service->request_login_otp( $phone_a, $this->ip ) );
		$code_a = $this->provider->last_code( $phone_a );
		$login  = $this->service->verify_otp( $phone_a, $code_a, $this->ip );
		$this->assertTrue( $login->ok );

		$this->assertSame( 'sent', $this->service->request_phone_change( $login->user_id, $phone_b, $this->ip ) );
		$code_b = $this->provider->last_code( $phone_b );
		$this->assertTrue( $this->service->confirm_phone_change( $login->user_id, $phone_b, $code_b, $this->ip )->ok );

		$this->assertNotEmpty( $this->audit->entries );
		foreach ( array( $phone_a, $phone_b, $code_a, $code_b, $this->ip ) as $secret ) {
			$this->assertStringNotContainsString(
				(string) $secret,
				json_encode( $this->audit->entries, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR ),
				'Authentication audit entries must never contain OTP, full phone or raw IP.'
			);
		}
	}
}
