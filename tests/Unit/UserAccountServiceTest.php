<?php
/**
 * Deterministic tests for customer account resolution and native sessions.
 *
 * Runs against tests/Support/wp-stubs.php, not a WordPress runtime.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Auth\AccountResolution;
use Bamero\Auth\AuthPolicy;
use Bamero\Auth\UserAccountService;
use Bamero\Tests\Support\WpStubs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UserAccountServiceTest extends TestCase {

	protected function setUp(): void {
		WpStubs::reset();
	}

	protected function tearDown(): void {
		WpStubs::reset();
	}

	/**
	 * @return array<string, array{0: list<string>, 1: bool}>
	 */
	public static function roleProvider(): array {
		return array(
			'administrator' => array( array( 'administrator' ), true ),
			'shop manager'  => array( array( 'shop_manager' ), true ),
			'editor'        => array( array( 'editor' ), true ),
			'author'        => array( array( 'author' ), true ),
			'contributor'   => array( array( 'contributor' ), true ),
			'customer'      => array( array( 'customer' ), false ),
			'subscriber'    => array( array( 'subscriber' ), false ),
		);
	}

	/**
	 * @param list<string> $roles Roles.
	 */
	#[DataProvider( 'roleProvider' )]
	public function test_privileged_detection_covers_roles_without_flagging_customers( array $roles, bool $expected ): void {
		$service = new UserAccountService();
		$user    = WpStubs::create_user( 'user', $roles );

		$this->assertSame( $expected, $service->is_privileged( $user ) );
	}

	public function test_privileged_detection_checks_capabilities_without_a_staff_role(): void {
		$service                  = new UserAccountService();
		$plain                    = WpStubs::create_user( 'plain_custom', array( 'plain_role' ) );
		$capable                  = WpStubs::create_user( 'capable_custom', array( 'custom_reviewer' ) );
		WpStubs::$role_extra_caps = array( 'custom_reviewer' => array( 'edit_shop_orders' ) );

		$this->assertFalse( $service->is_privileged( $plain ) );
		$this->assertTrue( $service->is_privileged( $capable ) );
		WpStubs::$role_extra_caps = array();
		$this->assertFalse( $service->is_privileged( $capable ) );
	}

	public function test_resolve_creates_opaque_customer_without_email_or_guessable_login(): void {
		$service    = new UserAccountService();
		$resolution = $service->resolve_or_create( '09121234567' );

		$this->assertSame( AccountResolution::OK, $resolution->status );
		$this->assertInstanceOf( \WP_User::class, $resolution->user );
		$this->assertTrue( $resolution->created );
		$this->assertFalse( $resolution->claimed_legacy );
		$this->assertMatchesRegularExpression( '/^bamero_u_[0-9a-f]{16}$/', $resolution->user->user_login );
		$this->assertStringNotContainsString( '09121234567', $resolution->user->user_login );
		$this->assertSame( '', $resolution->user->user_email );
		$this->assertSame( array( 'customer' ), $resolution->user->roles );
		$this->assertSame( '09121234567', WpStubs::$user_meta[ $resolution->user->ID ][ AuthPolicy::PHONE_META ] );
		$this->assertSame( array(), WpStubs::$auth_cookies );
	}

	public function test_resolve_returns_existing_linked_customer_idempotently(): void {
		$user = WpStubs::create_user(
			'bamero_u_existing',
			array( 'customer' ),
			array( AuthPolicy::PHONE_META => '09121234567' )
		);

		$resolution = ( new UserAccountService() )->resolve_or_create( '09121234567' );

		$this->assertSame( AccountResolution::OK, $resolution->status );
		$this->assertSame( $user->ID, $resolution->user?->ID );
		$this->assertFalse( $resolution->created );
		$this->assertFalse( $resolution->claimed_legacy );
		$this->assertCount( 1, WpStubs::$users );
	}

	public function test_resolve_claims_single_legacy_billing_phone_with_formatted_input(): void {
		$legacy  = WpStubs::create_user(
			'legacy_customer',
			array( 'customer' ),
			array( AuthPolicy::BILLING_PHONE_META => '+98 912-123-4567' )
		);
		$service = new UserAccountService();

		$resolution = $service->resolve_or_create( '09121234567' );

		$this->assertSame( AccountResolution::OK, $resolution->status );
		$this->assertSame( $legacy->ID, $resolution->user?->ID );
		$this->assertTrue( $resolution->claimed_legacy );
		$this->assertFalse( $resolution->created );
		$this->assertSame( '09121234567', WpStubs::$user_meta[ $legacy->ID ][ AuthPolicy::PHONE_META ] );
		$this->assertSame( '+98 912-123-4567', WpStubs::$user_meta[ $legacy->ID ][ AuthPolicy::BILLING_PHONE_META ] );
		$this->assertCount( 1, WpStubs::$users );

		$again = $service->resolve_or_create( '09121234567' );
		$this->assertSame( AccountResolution::OK, $again->status );
		$this->assertSame( $legacy->ID, $again->user?->ID );
		$this->assertFalse( $again->claimed_legacy );
	}

	public function test_resolve_refuses_inconsistent_legacy_link(): void {
		$legacy = WpStubs::create_user(
			'legacy_inconsistent',
			array( 'customer' ),
			array(
				AuthPolicy::BILLING_PHONE_META => '09121234567',
				AuthPolicy::PHONE_META         => '09120000000',
			)
		);

		$resolution = ( new UserAccountService() )->resolve_or_create( '09121234567' );

		$this->assertSame( AccountResolution::AMBIGUOUS, $resolution->status );
		$this->assertNull( $resolution->user );
		$this->assertSame( '09120000000', WpStubs::$user_meta[ $legacy->ID ][ AuthPolicy::PHONE_META ] );
		$this->assertCount( 1, WpStubs::$users );
	}

	public function test_resolve_refuses_multiple_matching_managed_or_legacy_accounts(): void {
		WpStubs::create_user( 'managed_a', array( 'customer' ), array( AuthPolicy::PHONE_META => '09121234567' ) );
		WpStubs::create_user( 'managed_b', array( 'customer' ), array( AuthPolicy::PHONE_META => '09121234567' ) );
		$service = new UserAccountService();

		$this->assertSame( AccountResolution::AMBIGUOUS, $service->resolve_or_create( '09121234567' )->status );

		WpStubs::reset();
		WpStubs::create_user( 'legacy_a', array( 'customer' ), array( AuthPolicy::BILLING_PHONE_META => '09121234567' ) );
		WpStubs::create_user( 'legacy_b', array( 'customer' ), array( AuthPolicy::BILLING_PHONE_META => '+98 912 123 4567' ) );

		$resolution = ( new UserAccountService() )->resolve_or_create( '09121234567' );
		$this->assertSame( AccountResolution::AMBIGUOUS, $resolution->status );
		$this->assertArrayNotHasKey( AuthPolicy::PHONE_META, WpStubs::$user_meta[100] );
		$this->assertArrayNotHasKey( AuthPolicy::PHONE_META, WpStubs::$user_meta[101] );
	}

	public function test_resolve_refuses_managed_account_when_legacy_account_also_claims_phone(): void {
		$managed = WpStubs::create_user( 'managed', array( 'customer' ), array( AuthPolicy::PHONE_META => '09121234567' ) );
		$legacy  = WpStubs::create_user( 'legacy', array( 'customer' ), array( AuthPolicy::BILLING_PHONE_META => '09121234567' ) );

		$resolution = ( new UserAccountService() )->resolve_or_create( '09121234567' );

		$this->assertSame( AccountResolution::AMBIGUOUS, $resolution->status );
		$this->assertNull( $resolution->user );
		$this->assertSame( '09121234567', WpStubs::$user_meta[ $managed->ID ][ AuthPolicy::PHONE_META ] );
		$this->assertArrayNotHasKey( AuthPolicy::PHONE_META, WpStubs::$user_meta[ $legacy->ID ] );
	}

	public function test_resolve_refuses_privileged_accounts_managed_or_legacy(): void {
		$service = new UserAccountService();

		WpStubs::create_user( 'staff', array( 'shop_manager' ), array( AuthPolicy::PHONE_META => '09121234567' ) );
		$this->assertSame( AccountResolution::PRIVILEGED, $service->resolve_or_create( '09121234567' )->status );

		WpStubs::reset();
		WpStubs::create_user( 'admin_legacy', array( 'administrator' ), array( AuthPolicy::BILLING_PHONE_META => '09121234567' ) );
		$resolution = $service->resolve_or_create( '09121234567' );
		$this->assertSame( AccountResolution::PRIVILEGED, $resolution->status );
		$this->assertCount( 1, WpStubs::$users );
	}

	public function test_phone_uniqueness_checks_both_managed_and_legacy_links_and_excludes_self(): void {
		$service = new UserAccountService();
		$first   = WpStubs::create_user( 'first', array( 'customer' ), array( AuthPolicy::PHONE_META => '09121234567' ) );
		$legacy  = WpStubs::create_user( 'legacy', array( 'customer' ), array( AuthPolicy::BILLING_PHONE_META => '09121111111' ) );

		$this->assertTrue( $service->is_phone_in_use( '09121234567' ) );
		$this->assertFalse( $service->is_phone_in_use( '09121234567', $first->ID ) );
		$this->assertTrue( $service->is_phone_in_use( '09121111111' ) );
		$this->assertFalse( $service->is_phone_in_use( '09121111111', $legacy->ID ) );
		$this->assertFalse( $service->is_phone_in_use( '09120000009' ) );
	}

	public function test_privileged_phone_lookup_checks_managed_and_legacy_accounts(): void {
		$service = new UserAccountService();

		$this->assertFalse( $service->has_privileged_user_for_phone( '09121234567' ) );

		WpStubs::create_user( 'shop', array( 'shop_manager' ), array( AuthPolicy::PHONE_META => '09121234567' ) );
		$this->assertTrue( $service->has_privileged_user_for_phone( '09121234567' ) );

		WpStubs::reset();
		WpStubs::create_user( 'admin', array( 'administrator' ), array( AuthPolicy::BILLING_PHONE_META => '+98 912 123 4567' ) );
		$this->assertTrue( $service->has_privileged_user_for_phone( '09121234567' ) );

		WpStubs::reset();
		WpStubs::create_user( 'customer', array( 'customer' ), array( AuthPolicy::BILLING_PHONE_META => '09121234567' ) );
		$this->assertFalse( $service->has_privileged_user_for_phone( '09121234567' ) );
	}

	public function test_change_phone_updates_both_meta_values_and_respects_uniqueness(): void {
		$service = new UserAccountService();
		$user    = WpStubs::create_user(
			'bamero_u_change',
			array( 'customer' ),
			array(
				AuthPolicy::PHONE_META         => '09120000001',
				AuthPolicy::BILLING_PHONE_META => '09120000001',
			)
		);
		$other   = WpStubs::create_user( 'other', array( 'customer' ), array( AuthPolicy::BILLING_PHONE_META => '09120000003' ) );
		$admin   = WpStubs::create_user( 'admin', array( 'administrator' ), array( AuthPolicy::PHONE_META => '09120000004' ) );

		$this->assertSame( 'not_found', $service->change_phone( 9999, '09120000002' ) );
		$this->assertSame( 'in_use', $service->change_phone( $user->ID, '09120000003' ) );
		$this->assertSame( 'in_use', $service->change_phone( $other->ID, '09120000001' ) );
		$this->assertSame( 'not_found', $service->change_phone( $admin->ID, '09120000002' ), 'Privileged accounts cannot be changed through OTP.' );

		$this->assertSame( 'ok', $service->change_phone( $user->ID, '09120000002' ) );
		$this->assertSame( '09120000002', WpStubs::$user_meta[ $user->ID ][ AuthPolicy::PHONE_META ] );
		$this->assertSame( '09120000002', WpStubs::$user_meta[ $user->ID ][ AuthPolicy::BILLING_PHONE_META ] );
		$this->assertSame( 'ok', $service->change_phone( $user->ID, '09120000002' ), 'Own existing number is excluded from conflicts.' );
	}

	public function test_fresh_authentication_window_is_time_bounded(): void {
		$now     = 2000000;
		$service = new UserAccountService(
			static function () use ( &$now ): int {
				return $now;
			}
		);
		$user    = WpStubs::create_user( 'fresh', array( 'customer' ) );

		$this->assertFalse( $service->is_freshly_authenticated( $user->ID ) );

		$service->mark_authenticated( $user->ID );
		$this->assertSame( $now, WpStubs::$user_meta[ $user->ID ][ AuthPolicy::AUTH_TIME_META ] );
		$this->assertTrue( $service->is_freshly_authenticated( $user->ID ) );

		$now += AuthPolicy::FRESH_AUTH_WINDOW;
		$this->assertTrue( $service->is_freshly_authenticated( $user->ID ) );

		++$now;
		$this->assertFalse( $service->is_freshly_authenticated( $user->ID ) );
	}

	public function test_login_uses_native_cookies_with_fresh_session_tokens_and_logout_destroys_session(): void {
		$now          = 3000000;
		$service      = new UserAccountService(
			static function () use ( &$now ): int {
				return $now;
			}
		);
		$user         = WpStubs::create_user( 'bamero_u_login', array( 'customer' ) );
		WpStubs::$ssl = false;

		$service->login( $user, true );
		$this->assertSame( $now, WpStubs::$user_meta[ $user->ID ][ AuthPolicy::AUTH_TIME_META ] );
		$this->assertCount( 1, WpStubs::$auth_cookies );
		$first = WpStubs::$auth_cookies[0];
		$this->assertSame( $user->ID, $first['user_id'] );
		$this->assertTrue( $first['remember'] );
		$this->assertFalse( $first['secure'] );
		$this->assertNotSame( '', $first['token'] );
		$this->assertSame( $user->ID, WpStubs::$current_user_id );
		$this->assertTrue( WpStubs::$logged_in );

		$now += 60;
		$service->login( $user, false );
		$this->assertCount( 2, WpStubs::$auth_cookies );
		$second = WpStubs::$auth_cookies[1];
		$this->assertFalse( $second['remember'] );
		$this->assertNotSame( $first['token'], $second['token'], 'Each login must receive a fresh native session token.' );

		$service->logout();
		$this->assertSame( array( $user->ID ), WpStubs::$logged_out_users );
		$this->assertSame( 0, WpStubs::$current_user_id );
		$this->assertFalse( WpStubs::$logged_in );
	}
}
