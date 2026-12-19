<?php
/**
 * Deterministic hook, handler, template and output tests for bamero-auth.
 *
 * Uses WordPress function doubles and simulated redirects; it does not prove
 * browser rendering or a live WordPress/WooCommerce runtime.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Auth\AuthPolicy;
use Bamero\Auth\AuthService;
use Bamero\Auth\AuthHooks;
use Bamero\Auth\OptionLock;
use Bamero\Auth\OtpChallengeStore;
use Bamero\Auth\RateLimiter;
use Bamero\Auth\UserAccountService;
use Bamero\Tests\Support\FakeSmsProvider;
use Bamero\Tests\Support\SimulatedExit;
use Bamero\Tests\Support\SpyAuthAuditLogger;
use Bamero\Tests\Support\WpStubs;
use PHPUnit\Framework\TestCase;

final class AuthHooksTest extends TestCase {

	/** @var array<string, mixed> */
	private array $server_backup = array();

	/** @var array<string, mixed> */
	private array $post_backup = array();

	/** @var array<string, mixed> */
	private array $get_backup = array();

	private int $now = 6000000;

	private FakeSmsProvider $provider;

	private SpyAuthAuditLogger $audit;

	private UserAccountService $accounts;

	private OtpChallengeStore $challenges;

	private AuthService $service;

	private AuthHooks $hooks;

	private string $ip = '203.0.113.10';

	protected function setUp(): void {
		$this->server_backup = $_SERVER;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Test setup snapshots the request array before stubbing handler input; every handler verifies its nonce before reading POST fields.
		$this->post_backup = $_POST;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test setup snapshots the query array for read-only notice rendering; no state changes depend on it.
		$this->get_backup = $_GET;

		WpStubs::reset();
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['REMOTE_ADDR']    = $this->ip;
		$_POST                     = array();
		$_GET                      = array();

		$this->now        = 6000000;
		$clock            = function (): int {
			return $this->now;
		};
		$locks            = new OptionLock();
		$this->provider   = new FakeSmsProvider();
		$this->audit      = new SpyAuthAuditLogger();
		$this->accounts   = new UserAccountService( $clock );
		$this->challenges = new OtpChallengeStore( $locks, $clock );
		$this->service    = new AuthService(
			$this->provider,
			$this->challenges,
			new RateLimiter( $locks, $clock ),
			$locks,
			$this->accounts,
			$this->audit,
			$clock
		);
		$this->hooks      = new AuthHooks( $this->service, $this->accounts, $this->audit );
	}

	protected function tearDown(): void {
		$_SERVER = $this->server_backup;
		$_POST   = $this->post_backup;
		$_GET    = $this->get_backup;
		WpStubs::reset();
	}

	/**
	 * Simulate a form POST with a valid action nonce.
	 *
	 * @param string                $action Action whose nonce is required.
	 * @param array<string, string> $fields Extra POST fields.
	 */
	private function post_for( string $action, array $fields = array() ): void {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REMOTE_ADDR']    = $this->ip;
		$_POST                     = array_merge(
			array( 'bamero_auth_nonce' => wp_create_nonce( $action ) ),
			$fields
		);
	}

	/**
	 * Run a redirecting handler and return the committed redirect URL.
	 *
	 * @param callable(): void $handler Handler.
	 */
	private function redirect_from( callable $handler ): string {
		try {
			$handler();
		} catch ( SimulatedExit $exit ) {
			return $exit->location;
		}

		$this->fail( 'Expected the handler to redirect and exit.' );
	}

	private function render_shortcode(): string {
		$this->hooks->register();
		$callback = WpStubs::$shortcodes['bamero_auth_login'] ?? null;
		$this->assertIsCallable( $callback );

		return (string) call_user_func( $callback );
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

	public function test_register_wires_all_handlers_filters_and_shortcode(): void {
		$this->hooks->register();

		$actions = array(
			'admin_post_nopriv_bamero_auth_request_otp',
			'admin_post_nopriv_bamero_auth_verify_otp',
			'admin_post_bamero_auth_request_otp',
			'admin_post_bamero_auth_verify_otp',
			'admin_post_bamero_auth_logout',
			'admin_post_bamero_auth_change_phone_request',
			'admin_post_bamero_auth_change_phone_confirm',
			'woocommerce_after_edit_account_form',
			'woocommerce_account_dashboard',
			'bamero_auth_login_panel',
		);
		foreach ( $actions as $action ) {
			$this->assertContains( $action, WpStubs::$actions, 'Missing action registration: ' . $action );
			$this->assertArrayHasKey( $action, WpStubs::$action_callbacks );
		}

		$this->assertContains( 'authenticate', WpStubs::$filters );
		$this->assertContains( 'wc_get_template', WpStubs::$filters );
		$this->assertSame( array( 99 ), WpStubs::$filter_priorities['authenticate'] );
		$this->assertSame( array( 10 ), WpStubs::$filter_priorities['wc_get_template'] );
		$this->assertArrayHasKey( 'bamero_auth_login', WpStubs::$shortcodes );
	}

	public function test_wc_get_template_filter_only_replaces_myaccount_form_login_and_template_fires_hooks(): void {
		$this->hooks->register();
		$original = 'woocommerce/templates/original.php';

		$this->assertSame(
			$original,
			WpStubs::apply_filter_with_args( 'wc_get_template', $original, 'myaccount/form-account.php', array(), '', '' )
		);
		$this->assertSame(
			$original,
			WpStubs::apply_filter_with_args( 'wc_get_template', $original, 'checkout/form-checkout.php', array(), '', '' )
		);

		$login = WpStubs::apply_filter_with_args( 'wc_get_template', $original, 'myaccount/form-login.php', array(), '', '' );
		$this->assertIsString( $login );
		$this->assertNotSame( $original, $login );
		$this->assertFileExists( $login );
		$this->assertStringEndsWith( '/wp-content/plugins/bamero-auth/templates/form-login.php', str_replace( '\\', '/', $login ) );

		$order = array();
		add_action(
			'woocommerce_before_customer_login_form',
			static function () use ( &$order ): void {
				$order[] = 'before';
			}
		);
		add_action(
			'woocommerce_after_customer_login_form',
			static function () use ( &$order ): void {
				$order[] = 'after';
			}
		);

		ob_start();
		include $login;
		$html = (string) ob_get_clean();

		$this->assertSame( array( 'before', 'after' ), $order );
		$this->assertStringContainsString( 'class="bamero-auth"', $html );
		$this->assertStringContainsString( 'dir="rtl"', $html );
	}

	public function test_password_auth_gate_blocks_customers_but_keeps_staff_and_passes_other_results(): void {
		$customer = WpStubs::create_user( 'customer', array( 'customer' ) );
		$admin    = WpStubs::create_user( 'admin', array( 'administrator' ) );
		$manager  = WpStubs::create_user( 'manager', array( 'shop_manager' ) );
		$editor   = WpStubs::create_user( 'editor', array( 'editor' ) );

		$blocked = $this->hooks->block_customer_password_auth( $customer );
		$this->assertInstanceOf( \WP_Error::class, $blocked );
		$this->assertSame( 'bamero_sms_otp_required', $blocked->get_error_code() );
		$this->assertStringContainsString( 'رمز یک‌بارمصرف پیامکی', $blocked->get_error_message() );

		foreach ( array( $admin, $manager, $editor ) as $staff ) {
			$this->assertSame( $staff, $this->hooks->block_customer_password_auth( $staff ) );
		}
		$this->assertNull( $this->hooks->block_customer_password_auth( null ) );
		$error = new \WP_Error( 'other', 'other' );
		$this->assertSame( $error, $this->hooks->block_customer_password_auth( $error ) );

		$this->hooks->register();
		$filtered = WpStubs::apply_filters( 'authenticate', $customer );
		$this->assertInstanceOf( \WP_Error::class, $filtered );
		$this->assertSame( 'bamero_sms_otp_required', $filtered->get_error_code() );
		$this->assertSame( $admin, WpStubs::apply_filters( 'authenticate', $admin ) );
	}

	public function test_login_panel_renders_accessible_rtl_forms_with_nonce_and_escaped_notices(): void {
		$_GET['bamero_auth_notice'] = 'sent';
		$_GET['bamero_auth_error']  = 'invalid';

		$html = $this->render_shortcode();

		$this->assertStringContainsString( '<section class="bamero-auth" dir="rtl" aria-labelledby="bamero-auth-title">', $html );
		$this->assertStringContainsString( '<h2 id="bamero-auth-title">', $html );
		$this->assertStringContainsString( 'class="bamero-auth-notice bamero-auth-notice--success" role="status"', $html );
		$this->assertStringContainsString( 'class="bamero-auth-notice bamero-auth-notice--error" role="alert"', $html );
		$this->assertStringContainsString( 'role="note"', $html );
		$this->assertStringContainsString( 'هشدار امنیتی:', $html );
		$this->assertStringContainsString( 'action="https://store.test/wp-admin/admin-post.php"', $html );
		$this->assertStringContainsString( 'name="action" value="bamero_auth_request_otp"', $html );
		$this->assertStringContainsString( 'name="action" value="bamero_auth_verify_otp"', $html );
		$this->assertStringContainsString( 'name="bamero_auth_nonce"', $html );
		$this->assertSame( 2, substr_count( $html, 'name="bamero_auth_nonce"' ), 'Both login forms need their own nonce field.' );
		$this->assertStringContainsString( 'name="bamero_auth_redirect"', $html );
		$this->assertStringContainsString( 'for="bamero-auth-phone-request"', $html );
		$this->assertStringContainsString( 'id="bamero-auth-phone-request"', $html );
		$this->assertStringContainsString( 'name="bamero_auth_phone"', $html );
		$this->assertStringContainsString( 'type="tel" inputmode="tel" autocomplete="tel"', $html );
		$this->assertStringContainsString( 'for="bamero-auth-phone-verify"', $html );
		$this->assertStringContainsString( 'for="bamero-auth-code"', $html );
		$this->assertStringContainsString( 'autocomplete="one-time-code"', $html );
		$this->assertStringContainsString( 'maxlength="6"', $html );
		$this->assertStringContainsString( 'aria-describedby="bamero-auth-code-help"', $html );
		$this->assertStringContainsString( 'for="bamero-auth-remember"', $html );
		$this->assertStringContainsString( 'type="checkbox"', $html );
		$this->assertSame( 2, substr_count( $html, 'class="button bamero-auth-submit"' ) );
		$this->assertStringContainsString( 'required', $html );

		$this->assertNotSame( 'sent', $html );
		$_GET['bamero_auth_notice'] = 'unknown_notice';
		$_GET['bamero_auth_error']  = '<script>alert(1)</script>';
		ob_start();
		$this->hooks->register();
		$this->hooks->render_login_panel();
		$clean = (string) ob_get_clean();
		$this->assertStringNotContainsString( '<script>', $clean );
		$this->assertStringNotContainsString( 'bamero-auth-notice', $clean );
	}

	public function test_login_panel_is_hidden_for_logged_in_customers_and_privileged(): void {
		$customer = WpStubs::create_user( 'bamero_u_logged', array( 'customer' ) );
		wp_set_current_user( $customer->ID );

		$this->assertSame( '', $this->render_shortcode() );
		ob_start();
		$this->hooks->render_login_panel();
		$this->assertSame( '', (string) ob_get_clean() );
	}

	public function test_phone_change_and_logout_panels_render_for_customers_only_with_nonce_and_masking(): void {
		$phone    = '09125551234';
		$customer = WpStubs::create_user(
			'bamero_u_panel',
			array( 'customer' ),
			array( AuthPolicy::PHONE_META => $phone )
		);

		ob_start();
		$this->hooks->render_phone_change_section();
		$this->assertSame( '', (string) ob_get_clean() );
		ob_start();
		$this->hooks->render_logout_section();
		$this->assertSame( '', (string) ob_get_clean() );

		wp_set_current_user( $customer->ID );
		ob_start();
		$this->hooks->render_phone_change_section();
		$phone_html = (string) ob_get_clean();

		$this->assertStringContainsString( 'dir="rtl"', $phone_html );
		$this->assertStringContainsString( 'aria-labelledby="bamero-auth-phone-title"', $phone_html );
		$this->assertStringContainsString( '0912*****34', $phone_html );
		$this->assertStringNotContainsString( $phone, $phone_html );
		$this->assertStringContainsString( 'name="action" value="bamero_auth_change_phone_request"', $phone_html );
		$this->assertStringContainsString( 'name="action" value="bamero_auth_change_phone_confirm"', $phone_html );
		$this->assertSame( 2, substr_count( $phone_html, 'name="bamero_auth_nonce"' ), 'Both phone-change forms need a nonce field.' );
		$this->assertStringContainsString( 'for="bamero-auth-new-phone-request"', $phone_html );
		$this->assertStringContainsString( 'id="bamero-auth-change-code"', $phone_html );
		$this->assertStringContainsString( 'autocomplete="one-time-code"', $phone_html );
		$this->assertStringContainsString( 'role="note"', $phone_html );

		ob_start();
		$this->hooks->render_logout_section();
		$logout_html = (string) ob_get_clean();
		$this->assertStringContainsString( 'dir="rtl"', $logout_html );
		$this->assertStringContainsString( 'aria-labelledby="bamero-auth-logout-title"', $logout_html );
		$this->assertStringContainsString( 'name="action" value="bamero_auth_logout"', $logout_html );
		$this->assertStringContainsString( 'name="bamero_auth_nonce"', $logout_html );
		$this->assertStringContainsString( 'type="submit"', $logout_html );

		$admin = WpStubs::create_user( 'admin_panel', array( 'administrator' ), array( AuthPolicy::PHONE_META => '09120000002' ) );
		wp_set_current_user( $admin->ID );
		ob_start();
		$this->hooks->render_phone_change_section();
		$this->assertSame( '', (string) ob_get_clean() );
		ob_start();
		$this->hooks->render_logout_section();
		$this->assertSame( '', (string) ob_get_clean() );
	}

	public function test_phone_change_panel_shows_unlinked_state_when_no_phone_meta_exists(): void {
		$customer = WpStubs::create_user( 'unlinked', array( 'customer' ) );
		wp_set_current_user( $customer->ID );

		ob_start();
		$this->hooks->render_phone_change_section();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'ثبت نشده', $html );
		$this->assertStringNotContainsString( '*****', $html );
	}

	public function test_all_handlers_reject_get_and_invalid_nonce_without_side_effects(): void {
		$handlers = array(
			'handle_bamero_auth_request_otp'          => 'security',
			'handle_bamero_auth_verify_otp'           => 'security',
			'handle_bamero_auth_logout'               => 'security',
			'handle_bamero_auth_change_phone_request' => 'security',
			'handle_bamero_auth_change_phone_confirm' => 'security',
		);

		foreach ( $handlers as $method => $expected_error ) {
			$_SERVER['REQUEST_METHOD'] = 'GET';
			$_POST                     = array();
			$location                  = $this->redirect_from( array( $this->hooks, $method ) );
			$this->assertStringContainsString( 'bamero_auth_error=' . $expected_error, $location, $method . ' must reject GET.' );

			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_POST                     = array( 'bamero_auth_nonce' => 'not-a-valid-nonce' );
			$location                  = $this->redirect_from( array( $this->hooks, $method ) );
			$this->assertStringContainsString( 'bamero_auth_error=' . $expected_error, $location, $method . ' must reject a bad nonce.' );
		}

		$this->assertSame( array(), $this->provider->sent );
		$this->assertSame( array(), WpStubs::$auth_cookies );
		$this->assertSame( array(), WpStubs::$logged_out_users );
	}

	public function test_request_otp_handler_validates_redirect_maps_outcomes_and_masks_privileged(): void {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REMOTE_ADDR']    = $this->ip;

		$this->post_for(
			'bamero_auth_request_otp',
			array(
				'bamero_auth_phone'    => '+98 912 123 4567',
				'bamero_auth_redirect' => 'https://store.test/shop/',
			)
		);
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_request_otp' ) );
		$this->assertSame( 'https://store.test/shop/?bamero_auth_notice=sent', $location );
		$this->assertCount( 1, $this->provider->sent );

		$this->post_for(
			'bamero_auth_request_otp',
			array(
				'bamero_auth_phone'    => '09121234567',
				'bamero_auth_redirect' => 'https://store.test/shop/',
			)
		);
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_request_otp' ) );
		$this->assertSame( 'https://store.test/shop/?bamero_auth_notice=cooldown', $location );
		$this->assertCount( 1, $this->provider->sent );

		$this->post_for(
			'bamero_auth_request_otp',
			array(
				'bamero_auth_phone'    => '09121234568',
				'bamero_auth_redirect' => 'https://evil.test/steal',
			)
		);
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_request_otp' ) );
		$this->assertSame( 'https://store.test/my-account/?bamero_auth_notice=sent', $location );

		$this->post_for( 'bamero_auth_request_otp', array( 'bamero_auth_phone' => 'bad-number' ) );
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_request_otp' ) );
		$this->assertSame( 'https://store.test/my-account/?bamero_auth_error=invalid_phone', $location );

		$this->provider->succeeds = false;
		$this->post_for(
			'bamero_auth_request_otp',
			array(
				'bamero_auth_phone'    => '09121234569',
				'bamero_auth_redirect' => 'https://store.test/shop/',
			)
		);
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_request_otp' ) );
		$this->assertSame( 'https://store.test/shop/?bamero_auth_error=provider_unavailable', $location );
		$this->provider->succeeds = true;
		$before_privileged        = count( $this->provider->sent );

		WpStubs::create_user( 'staff_phone', array( 'shop_manager' ), array( AuthPolicy::PHONE_META => '09121234570' ) );
		$this->post_for(
			'bamero_auth_request_otp',
			array(
				'bamero_auth_phone'    => '09121234570',
				'bamero_auth_redirect' => 'https://store.test/shop/',
			)
		);
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_request_otp' ) );
		$this->assertSame( 'https://store.test/shop/?bamero_auth_notice=sent', $location );
		$this->assertCount( $before_privileged, $this->provider->sent );
	}

	public function test_verify_handler_success_redirects_and_uses_native_session_and_errors_are_generic(): void {
		$this->assertSame( 'sent', $this->service->request_login_otp( '09121234567', $this->ip ) );
		$code = $this->provider->last_code( '09121234567' );

		$this->post_for(
			'bamero_auth_verify_otp',
			array(
				'bamero_auth_phone'    => '09121234567',
				'bamero_auth_code'     => $this->to_persian_digits( substr( $code, 0, 3 ) ) . ' ' . substr( $code, 3 ),
				'bamero_auth_remember' => '1',
				'bamero_auth_redirect' => 'https://store.test/my-account/',
			)
		);
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_verify_otp' ) );
		$this->assertSame( 'https://store.test/my-account/', $location );
		$this->assertCount( 1, WpStubs::$auth_cookies );
		$this->assertTrue( WpStubs::$auth_cookies[0]['remember'] );
		$this->assertNotSame( '', WpStubs::$auth_cookies[0]['token'] );
		$this->assertTrue( WpStubs::$logged_in );

		$cookies_before = count( WpStubs::$auth_cookies );
		$this->assertSame( 'sent', $this->service->request_login_otp( '09121234568', $this->ip ) );
		$code2 = $this->provider->last_code( '09121234568' );
		$wrong = '000000' === $code2 ? '111111' : '000000';

		$this->post_for(
			'bamero_auth_verify_otp',
			array(
				'bamero_auth_phone'    => '09121234568',
				'bamero_auth_code'     => $wrong,
				'bamero_auth_redirect' => 'https://store.test/shop/',
			)
		);
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_verify_otp' ) );
		$this->assertSame( 'https://store.test/shop/?bamero_auth_error=invalid', $location );
		$this->assertCount( $cookies_before, WpStubs::$auth_cookies );

		$this->post_for(
			'bamero_auth_verify_otp',
			array(
				'bamero_auth_phone' => '09121234568',
				'bamero_auth_code'  => 'abc',
			)
		);
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_verify_otp' ) );
		$this->assertSame( 'https://store.test/my-account/?bamero_auth_error=invalid', $location );

		WpStubs::create_user( 'admin_verify', array( 'administrator' ), array( AuthPolicy::PHONE_META => '09121234570' ) );
		$this->assertTrue( $this->challenges->store( AuthPolicy::PURPOSE_AUTH, '09121234570', '123456', AuthPolicy::OTP_TTL, AuthPolicy::MAX_VERIFY_ATTEMPTS, $this->now ) );
		$cookies_before = count( WpStubs::$auth_cookies );
		$this->post_for(
			'bamero_auth_verify_otp',
			array(
				'bamero_auth_phone' => '09121234570',
				'bamero_auth_code'  => '123456',
			)
		);
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_verify_otp' ) );
		$this->assertSame( 'https://store.test/my-account/?bamero_auth_error=account_unavailable', $location );
		$this->assertCount( $cookies_before, WpStubs::$auth_cookies );
	}

	public function test_logout_handler_uses_native_logout_only_after_nonce_verification(): void {
		$customer = WpStubs::create_user( 'bamero_u_logout', array( 'customer' ) );
		wp_set_current_user( $customer->ID );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array( 'bamero_auth_nonce' => 'bad' );
		$location                  = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_logout' ) );
		$this->assertSame( 'https://store.test/my-account/?bamero_auth_error=security', $location );
		$this->assertTrue( WpStubs::$logged_in );
		$this->assertSame( array(), WpStubs::$logged_out_users );

		$this->post_for(
			'bamero_auth_logout',
			array( 'bamero_auth_redirect' => 'https://store.test/my-account/' )
		);
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_logout' ) );
		$this->assertSame( 'https://store.test/my-account/?bamero_auth_notice=logged_out', $location );
		$this->assertSame( array( $customer->ID ), WpStubs::$logged_out_users );
		$this->assertSame( 0, WpStubs::$current_user_id );
		$this->assertFalse( WpStubs::$logged_in );
		$this->assertCount( 1, $this->audit->for_event( 'auth.logout' ) );

		$this->post_for( 'bamero_auth_logout' );
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_logout' ) );
		$this->assertSame( 'https://store.test/my-account/?bamero_auth_notice=logged_out', $location );
		$this->assertCount( 1, WpStubs::$logged_out_users, 'Logged-out requests must be a harmless notice.' );
	}

	public function test_phone_change_request_handler_requires_fresh_customer_and_maps_outcomes(): void {
		$customer = WpStubs::create_user(
			'bamero_u_phone',
			array( 'customer' ),
			array(
				AuthPolicy::PHONE_META         => '09120000001',
				AuthPolicy::BILLING_PHONE_META => '09120000001',
			)
		);
		WpStubs::create_user( 'other_phone', array( 'customer' ), array( AuthPolicy::BILLING_PHONE_META => '09120000003' ) );

		$this->post_for(
			'bamero_auth_change_phone_request',
			array( 'bamero_auth_new_phone' => '09120000002' )
		);
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_change_phone_request' ) );
		$this->assertSame( 'https://store.test/my-account/edit-account/?bamero_auth_error=account_unavailable', $location );

		wp_set_current_user( $customer->ID );
		$this->post_for(
			'bamero_auth_change_phone_request',
			array( 'bamero_auth_new_phone' => '09120000002' )
		);
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_change_phone_request' ) );
		$this->assertSame( 'https://store.test/my-account/edit-account/?bamero_auth_error=reauth_required', $location );
		$this->assertSame( array(), $this->provider->sent );

		$this->accounts->mark_authenticated( $customer->ID, $this->now );
		$this->post_for(
			'bamero_auth_change_phone_request',
			array(
				'bamero_auth_new_phone' => '09120000002',
				'bamero_auth_redirect'  => 'https://store.test/my-account/edit-account/',
			)
		);
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_change_phone_request' ) );
		$this->assertSame( 'https://store.test/my-account/edit-account/?bamero_auth_notice=phone_otp_sent', $location );
		$this->assertCount( 1, $this->provider->sent );

		$this->post_for(
			'bamero_auth_change_phone_request',
			array(
				'bamero_auth_new_phone' => '09120000002',
				'bamero_auth_redirect'  => 'https://store.test/my-account/edit-account/',
			)
		);
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_change_phone_request' ) );
		$this->assertSame( 'https://store.test/my-account/edit-account/?bamero_auth_notice=cooldown', $location );

		$this->post_for( 'bamero_auth_change_phone_request', array( 'bamero_auth_new_phone' => 'bad' ) );
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_change_phone_request' ) );
		$this->assertSame( 'https://store.test/my-account/edit-account/?bamero_auth_error=invalid_phone', $location );

		$this->post_for( 'bamero_auth_change_phone_request', array( 'bamero_auth_new_phone' => '09120000001' ) );
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_change_phone_request' ) );
		$this->assertSame( 'https://store.test/my-account/edit-account/?bamero_auth_error=same_phone', $location );

		$this->post_for( 'bamero_auth_change_phone_request', array( 'bamero_auth_new_phone' => '09120000003' ) );
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_change_phone_request' ) );
		$this->assertSame( 'https://store.test/my-account/edit-account/?bamero_auth_error=in_use', $location );

		$this->provider->succeeds = false;
		$this->post_for(
			'bamero_auth_change_phone_request',
			array(
				'bamero_auth_new_phone' => '09120000004',
				'bamero_auth_redirect'  => 'https://store.test/my-account/edit-account/',
			)
		);
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_change_phone_request' ) );
		$this->assertSame( 'https://store.test/my-account/edit-account/?bamero_auth_error=provider_unavailable', $location );
		$this->provider->succeeds = true;

		$admin = WpStubs::create_user( 'admin_phone_change', array( 'administrator' ), array( AuthPolicy::PHONE_META => '09120000009' ) );
		wp_set_current_user( $admin->ID );
		$this->post_for( 'bamero_auth_change_phone_request', array( 'bamero_auth_new_phone' => '09120000010' ) );
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_change_phone_request' ) );
		$this->assertSame( 'https://store.test/my-account/edit-account/?bamero_auth_error=account_unavailable', $location );
	}

	public function test_phone_change_confirm_handler_updates_phone_and_maps_failures(): void {
		$customer = WpStubs::create_user(
			'bamero_u_confirm',
			array( 'customer' ),
			array(
				AuthPolicy::PHONE_META         => '09120000001',
				AuthPolicy::BILLING_PHONE_META => '09120000001',
			)
		);
		$this->accounts->mark_authenticated( $customer->ID, $this->now );

		wp_set_current_user( $customer->ID );
		$this->assertSame( 'sent', $this->service->request_phone_change( $customer->ID, '09120000002', $this->ip ) );
		$code = $this->provider->last_code( '09120000002' );

		$this->post_for(
			'bamero_auth_change_phone_confirm',
			array(
				'bamero_auth_new_phone' => '09120000002',
				'bamero_auth_code'      => '000001',
			)
		);
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_change_phone_confirm' ) );
		$this->assertSame( 'https://store.test/my-account/edit-account/?bamero_auth_error=invalid', $location );
		$this->assertSame( '09120000001', WpStubs::$user_meta[ $customer->ID ][ AuthPolicy::PHONE_META ] );

		$this->post_for(
			'bamero_auth_change_phone_confirm',
			array(
				'bamero_auth_new_phone' => '09120000002',
				'bamero_auth_code'      => $this->to_persian_digits( $code ),
				'bamero_auth_redirect'  => 'https://store.test/my-account/edit-account/',
			)
		);
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_change_phone_confirm' ) );
		$this->assertSame( 'https://store.test/my-account/edit-account/?bamero_auth_notice=phone_changed', $location );
		$this->assertSame( '09120000002', WpStubs::$user_meta[ $customer->ID ][ AuthPolicy::PHONE_META ] );
		$this->assertSame( '09120000002', WpStubs::$user_meta[ $customer->ID ][ AuthPolicy::BILLING_PHONE_META ] );
		$this->assertCount( 1, $this->audit->for_event( 'auth.phone_changed' ) );

		$this->post_for(
			'bamero_auth_change_phone_confirm',
			array(
				'bamero_auth_new_phone' => '09120000002',
				'bamero_auth_code'      => $code,
			)
		);
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_change_phone_confirm' ) );
		$this->assertSame( 'https://store.test/my-account/edit-account/?bamero_auth_error=invalid', $location );

		$this->assertSame( 'sent', $this->service->request_phone_change( $customer->ID, '09120000003', $this->ip ) );
		$code3 = $this->provider->last_code( '09120000003' );
		$this->accounts->mark_authenticated( $customer->ID, $this->now - AuthPolicy::FRESH_AUTH_WINDOW - 1 );
		$this->post_for(
			'bamero_auth_change_phone_confirm',
			array(
				'bamero_auth_new_phone' => '09120000003',
				'bamero_auth_code'      => $code3,
			)
		);
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_change_phone_confirm' ) );
		$this->assertSame( 'https://store.test/my-account/edit-account/?bamero_auth_error=reauth_required', $location );

		$this->accounts->mark_authenticated( $customer->ID, $this->now );
		$this->post_for(
			'bamero_auth_change_phone_confirm',
			array(
				'bamero_auth_new_phone' => '09120000003',
				'bamero_auth_code'      => $code3,
				'bamero_auth_redirect'  => 'https://evil.test/steal',
			)
		);
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_change_phone_confirm' ) );
		$this->assertSame( 'https://store.test/my-account/edit-account/?bamero_auth_notice=phone_changed', $location );

		$admin = WpStubs::create_user( 'admin_confirm_hook', array( 'administrator' ), array( AuthPolicy::PHONE_META => '09120000009' ) );
		wp_set_current_user( $admin->ID );
		$this->post_for(
			'bamero_auth_change_phone_confirm',
			array(
				'bamero_auth_new_phone' => '09120000008',
				'bamero_auth_code'      => '123456',
			)
		);
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_change_phone_confirm' ) );
		$this->assertSame( 'https://store.test/my-account/edit-account/?bamero_auth_error=account_unavailable', $location );

		WpStubs::$current_user_id = 0;
		WpStubs::$logged_in       = false;
		$this->post_for(
			'bamero_auth_change_phone_confirm',
			array(
				'bamero_auth_new_phone' => '09120000008',
				'bamero_auth_code'      => '123456',
			)
		);
		$location = $this->redirect_from( array( $this->hooks, 'handle_bamero_auth_change_phone_confirm' ) );
		$this->assertSame( 'https://store.test/my-account/edit-account/?bamero_auth_error=account_unavailable', $location );
	}
}
