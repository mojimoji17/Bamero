<?php
/**
 * WordPress hooks, form handlers and accessible RTL auth forms.
 *
 * @package Bamero\Auth
 */

declare(strict_types=1);

namespace Bamero\Auth;

/**
 * Wires the SMS OTP service into WordPress and WooCommerce account screens.
 */
final class AuthHooks {

	private const NONCE_FIELD    = 'bamero_auth_nonce';
	private const REDIRECT_FIELD = 'bamero_auth_redirect';

	private const ACTION_REQUEST_OTP         = 'bamero_auth_request_otp';
	private const ACTION_VERIFY_OTP          = 'bamero_auth_verify_otp';
	private const ACTION_LOGOUT              = 'bamero_auth_logout';
	private const ACTION_CHANGE_PHONE_SEND   = 'bamero_auth_change_phone_request';
	private const ACTION_CHANGE_PHONE_VERIFY = 'bamero_auth_change_phone_confirm';

	/**
	 * Create a hooks adapter.
	 *
	 * @param AuthService        $service  OTP authentication service.
	 * @param UserAccountService $accounts Account resolver.
	 * @param AuthAuditLogger    $audit    Masked audit sink.
	 */
	public function __construct(
		private readonly AuthService $service,
		private readonly UserAccountService $accounts,
		private readonly AuthAuditLogger $audit,
	) {
	}

	/**
	 * Build the production wiring from server-side Melipayamak constants.
	 *
	 * @return self
	 */
	public static function create_default(): self {
		$locks    = new OptionLock();
		$audit    = new WcAuthAuditLogger();
		$accounts = new UserAccountService();
		$service  = new AuthService(
			MelipayamakProvider::from_wordpress(),
			new OtpChallengeStore( $locks ),
			new RateLimiter( $locks ),
			$locks,
			$accounts,
			$audit
		);

		return new self( $service, $accounts, $audit );
	}

	/**
	 * Register hooks, shortcodes and the customer password-login gate.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_nopriv_' . self::ACTION_REQUEST_OTP, array( $this, 'handle_bamero_auth_request_otp' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION_VERIFY_OTP, array( $this, 'handle_bamero_auth_verify_otp' ) );
		add_action( 'admin_post_' . self::ACTION_REQUEST_OTP, array( $this, 'handle_bamero_auth_request_otp' ) );
		add_action( 'admin_post_' . self::ACTION_VERIFY_OTP, array( $this, 'handle_bamero_auth_verify_otp' ) );
		add_action( 'admin_post_' . self::ACTION_LOGOUT, array( $this, 'handle_bamero_auth_logout' ) );
		add_action( 'admin_post_' . self::ACTION_CHANGE_PHONE_SEND, array( $this, 'handle_bamero_auth_change_phone_request' ) );
		add_action( 'admin_post_' . self::ACTION_CHANGE_PHONE_VERIFY, array( $this, 'handle_bamero_auth_change_phone_confirm' ) );

		add_filter( 'authenticate', array( $this, 'block_customer_password_auth' ), 99, 1 );
		add_filter( 'wc_get_template', array( $this, 'filter_login_template' ), 10, 5 );
		add_action( 'woocommerce_after_edit_account_form', array( $this, 'render_phone_change_section' ) );
		add_action( 'woocommerce_account_dashboard', array( $this, 'render_logout_section' ) );
		add_action( 'bamero_auth_login_panel', array( $this, 'render_login_panel' ) );
		add_shortcode( 'bamero_auth_login', array( $this, 'render_login_shortcode' ) );
	}

	/**
	 * Route WooCommerce's logged-out my-account form to the SMS OTP panel.
	 *
	 * Only myaccount/form-login.php is substituted; checkout, cart and all
	 * other WooCommerce templates keep their core files.
	 *
	 * @param mixed $template      Resolved template path.
	 * @param mixed $template_name Requested template name.
	 * @param mixed $args          Template arguments.
	 * @param mixed $template_path Template path override.
	 * @param mixed $default_path  Default template path.
	 *
	 * @return mixed Plugin template path for the login form, otherwise input.
	 */
	public function filter_login_template( mixed $template, mixed $template_name = '', mixed $args = array(), mixed $template_path = '', mixed $default_path = '' ): mixed {
		unset( $args, $template_path, $default_path );

		if ( 'myaccount/form-login.php' !== $template_name ) {
			return $template;
		}

		$override = dirname( __DIR__ ) . '/templates/form-login.php';

		return is_readable( $override ) ? $override : $template;
	}

	/**
	 * Handle OTP request form submissions (nopriv hook uses same handler).
	 *
	 * @return void
	 */
	public function handle_bamero_auth_request_otp(): void {
		if ( ! $this->is_valid_post( self::ACTION_REQUEST_OTP ) ) {
			$this->finish_with_error( $this->fallback_login_url(), 'security' );
		}

		$redirect = $this->validated_redirect( self::post_string( self::REDIRECT_FIELD ), $this->fallback_login_url() );
		$phone    = self::post_string( 'bamero_auth_phone' );
		$result   = $this->service->request_login_otp( $phone, $this->client_ip() );

		$notice = match ( $result ) {
			'sent'     => 'sent',
			'cooldown' => 'cooldown',
			'throttled' => 'throttled',
			'invalid_phone' => 'invalid_phone',
			'provider_unavailable' => 'provider_unavailable',
			default    => 'throttled',
		};

		if ( in_array( $result, array( 'sent', 'cooldown' ), true ) ) {
			$this->finish_with_notice( $redirect, $notice );
		}

		$this->finish_with_error( $redirect, $notice );
	}

	/**
	 * Handle OTP verification form submissions.
	 *
	 * @return void
	 */
	public function handle_bamero_auth_verify_otp(): void {
		if ( ! $this->is_valid_post( self::ACTION_VERIFY_OTP ) ) {
			$this->finish_with_error( $this->fallback_login_url(), 'security' );
		}

		$redirect = $this->validated_redirect( self::post_string( self::REDIRECT_FIELD ), $this->fallback_login_url() );
		$phone    = self::post_string( 'bamero_auth_phone' );
		$code     = self::post_string( 'bamero_auth_code' );
		$remember = '1' === self::post_string( 'bamero_auth_remember' );

		$result = $this->service->verify_otp( $phone, $code, $this->client_ip(), $remember );

		if ( $result->ok ) {
			$this->finish( $redirect );
		}

		$allowed = array( 'invalid', 'throttled', 'busy', 'account_unavailable' );
		$error   = in_array( $result->code, $allowed, true ) ? $result->code : 'invalid';
		$this->finish_with_error( $redirect, $error );
	}

	/**
	 * Handle logout form submissions using native WordPress logout.
	 *
	 * @return void
	 */
	public function handle_bamero_auth_logout(): void {
		if ( ! $this->is_valid_post( self::ACTION_LOGOUT ) ) {
			$this->finish_with_error( $this->fallback_login_url(), 'security' );
		}

		$user_id = get_current_user_id();
		$target  = $this->validated_redirect( self::post_string( self::REDIRECT_FIELD ), $this->fallback_login_url() );

		if ( $user_id > 0 ) {
			$this->accounts->logout();
			$this->audit->log( 'info', 'auth.logout', array( 'user_id' => $user_id ) );
		}

		$this->finish_with_notice( $target, 'logged_out' );
	}

	/**
	 * Handle phone-change OTP request submissions.
	 *
	 * @return void
	 */
	public function handle_bamero_auth_change_phone_request(): void {
		$fallback = $this->fallback_account_url();
		if ( ! $this->is_valid_post( self::ACTION_CHANGE_PHONE_SEND ) ) {
			$this->finish_with_error( $fallback, 'security' );
		}

		$redirect = $this->validated_redirect( self::post_string( self::REDIRECT_FIELD ), $fallback );
		$user_id  = get_current_user_id();
		$new      = self::post_string( 'bamero_auth_new_phone' );

		if ( $user_id <= 0 ) {
			$this->finish_with_error( $redirect, 'account_unavailable' );
		}

		$result  = $this->service->request_phone_change( $user_id, $new, $this->client_ip() );
		$notices = array( 'sent', 'cooldown' );
		if ( in_array( $result, $notices, true ) ) {
			$this->finish_with_notice( $redirect, 'sent' === $result ? 'phone_otp_sent' : 'cooldown' );
		}

		$allowed = array( 'invalid_phone', 'throttled', 'provider_unavailable', 'reauth_required', 'same_phone', 'in_use', 'account_unavailable' );
		$error   = in_array( $result, $allowed, true ) ? $result : 'throttled';
		$this->finish_with_error( $redirect, $error );
	}

	/**
	 * Handle phone-change OTP confirmation submissions.
	 *
	 * @return void
	 */
	public function handle_bamero_auth_change_phone_confirm(): void {
		$fallback = $this->fallback_account_url();
		if ( ! $this->is_valid_post( self::ACTION_CHANGE_PHONE_VERIFY ) ) {
			$this->finish_with_error( $fallback, 'security' );
		}

		$redirect = $this->validated_redirect( self::post_string( self::REDIRECT_FIELD ), $fallback );
		$user_id  = get_current_user_id();
		$new      = self::post_string( 'bamero_auth_new_phone' );
		$code     = self::post_string( 'bamero_auth_code' );

		if ( $user_id <= 0 ) {
			$this->finish_with_error( $redirect, 'account_unavailable' );
		}

		$result = $this->service->confirm_phone_change( $user_id, $new, $code, $this->client_ip() );

		if ( $result->ok ) {
			$this->finish_with_notice( $redirect, 'phone_changed' );
		}

		$allowed = array( 'invalid', 'throttled', 'busy', 'reauth_required', 'in_use', 'account_unavailable' );
		$error   = in_array( $result->code, $allowed, true ) ? $result->code : 'invalid';
		$this->finish_with_error( $redirect, $error );
	}

	/**
	 * Keep customer password sign-in disabled while leaving admin/staff untouched.
	 *
	 * @param mixed $user Authentication result from earlier callbacks.
	 *
	 * @return mixed
	 */
	public function block_customer_password_auth( mixed $user ): mixed {
		if ( ! $user instanceof \WP_User ) {
			return $user;
		}

		if ( $this->accounts->is_privileged( $user ) ) {
			return $user;
		}

		return new \WP_Error(
			'bamero_sms_otp_required',
			__( 'ورود مشتریان فقط با رمز یک‌بارمصرف پیامکی انجام می‌شود.', 'bamero-auth' )
		);
	}

	/**
	 * Shortcode callback rendering the SMS-only login/registration panel.
	 *
	 * @return string
	 */
	public function render_login_shortcode(): string {
		if ( is_user_logged_in() ) {
			return '';
		}

		ob_start();
		$this->render_login_form();

		return (string) ob_get_clean();
	}

	/**
	 * Render the login/registration panel when the login template fires its action.
	 *
	 * @return void
	 */
	public function render_login_panel(): void {
		if ( is_user_logged_in() ) {
			return;
		}

		$this->render_login_form();
	}

	/**
	 * Echo the SMS OTP login/registration form panel.
	 *
	 * @return void
	 */
	private function render_login_form(): void {
		$redirect = $this->fallback_login_url();
		$notice   = self::render_query_notice( 'bamero_auth_notice', true );
		$error    = self::render_query_notice( 'bamero_auth_error', false );

		if ( '' !== $notice ) {
			printf( '<div class="bamero-auth-notice bamero-auth-notice--success" role="status">%s</div>', esc_html( $notice ) );
		}
		if ( '' !== $error ) {
			printf( '<div class="bamero-auth-notice bamero-auth-notice--error" role="alert">%s</div>', esc_html( $error ) );
		}

		printf(
			'<section class="bamero-auth" dir="rtl" aria-labelledby="bamero-auth-title">'
			. '<h2 id="bamero-auth-title">%s</h2>'
			. '<p class="bamero-auth-intro">%s</p>'
			. '<div class="bamero-auth-step"><h3>%s</h3>'
			. '<form class="bamero-auth-form" method="post" action="%s">'
			. '<input type="hidden" name="action" value="%s" />'
			. '<input type="hidden" name="%s" value="%s" />',
			esc_html__( 'ورود و ثبت‌نام با شماره موبایل', 'bamero-auth' ),
			esc_html__( 'با شماره موبایل خود وارد شوید یا حساب بسازید. ورود مشتریان فقط با رمز یک‌بارمصرف پیامکی انجام می‌شود.', 'bamero-auth' ),
			esc_html__( '۱. دریافت کد تأیید', 'bamero-auth' ),
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( self::ACTION_REQUEST_OTP ),
			esc_attr( self::REDIRECT_FIELD ),
			esc_attr( $redirect )
		);

		wp_nonce_field( self::ACTION_REQUEST_OTP, self::NONCE_FIELD );

		printf(
			'<p class="bamero-auth-field"><label for="bamero-auth-phone-request">%s</label>'
			. '<input id="bamero-auth-phone-request" name="bamero_auth_phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="09121234567" dir="ltr" required /></p>'
			. '<button type="submit" class="button bamero-auth-submit">%s</button>'
			. '</form></div>',
			esc_html__( 'شماره موبایل', 'bamero-auth' ),
			esc_html__( 'ارسال کد تأیید', 'bamero-auth' )
		);

		printf(
			'<div class="bamero-auth-step"><h3>%s</h3>'
			. '<form class="bamero-auth-form" method="post" action="%s">'
			. '<input type="hidden" name="action" value="%s" />'
			. '<input type="hidden" name="%s" value="%s" />',
			esc_html__( '۲. ورود با کد تأیید', 'bamero-auth' ),
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( self::ACTION_VERIFY_OTP ),
			esc_attr( self::REDIRECT_FIELD ),
			esc_attr( $redirect )
		);

		wp_nonce_field( self::ACTION_VERIFY_OTP, self::NONCE_FIELD );

		printf(
			'<p class="bamero-auth-field"><label for="bamero-auth-phone-verify">%s</label>'
			. '<input id="bamero-auth-phone-verify" name="bamero_auth_phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="09121234567" dir="ltr" required /></p>'
			. '<p class="bamero-auth-field"><label for="bamero-auth-code">%s</label>'
			. '<input id="bamero-auth-code" name="bamero_auth_code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" dir="ltr" required aria-describedby="bamero-auth-code-help" /></p>'
			. '<p id="bamero-auth-code-help" class="bamero-auth-help">%s</p>'
			. '<p class="bamero-auth-checkbox"><input id="bamero-auth-remember" name="bamero_auth_remember" type="checkbox" value="1" />'
			. '<label for="bamero-auth-remember">%s</label></p>'
			. '<button type="submit" class="button bamero-auth-submit">%s</button>'
			. '</form></div>',
			esc_html__( 'شماره موبایل', 'bamero-auth' ),
			esc_html__( 'کد ۶ رقمی پیامک‌شده', 'bamero-auth' ),
			esc_html__( 'کد ۶ رقمی ارسال‌شده به گوشی خود را وارد کنید. این کد کوتاه‌عمر و یک‌بارمصرف است.', 'bamero-auth' ),
			esc_html__( 'مرا در این دستگاه به خاطر بسپار', 'bamero-auth' ),
			esc_html__( 'ورود به حساب', 'bamero-auth' )
		);

		$this->render_risk_notice();
		echo '</section>';
	}

	/**
	 * Render the phone-change panel on the WooCommerce edit-account screen.
	 *
	 * @return void
	 */
	public function render_phone_change_section(): void {
		if ( ! is_user_logged_in() ) {
			return;
		}

		$user = wp_get_current_user();
		if ( $this->accounts->is_privileged( $user ) ) {
			return;
		}

		$current_raw = (string) get_user_meta( $user->ID, AuthPolicy::PHONE_META, true );
		$current     = '' === $current_raw
			? esc_html__( 'ثبت نشده', 'bamero-auth' )
			: esc_html( PhoneNumber::mask( $current_raw ) );
		$redirect    = $this->fallback_account_url();
		$notice      = self::render_query_notice( 'bamero_auth_notice', true );
		$error       = self::render_query_notice( 'bamero_auth_error', false );

		echo '<section class="bamero-auth bamero-auth--phone-change" dir="rtl" aria-labelledby="bamero-auth-phone-title">';
		printf( '<h2 id="bamero-auth-phone-title">%s</h2>', esc_html__( 'تغییر شماره موبایل', 'bamero-auth' ) );
		printf( '<p class="bamero-auth-intro">%s <strong>%s</strong></p>', esc_html__( 'شماره موبایل ثبت‌شده:', 'bamero-auth' ), $current ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Masked phone was escaped above with esc_html().

		if ( '' !== $notice ) {
			printf( '<div class="bamero-auth-notice bamero-auth-notice--success" role="status">%s</div>', esc_html( $notice ) );
		}
		if ( '' !== $error ) {
			printf( '<div class="bamero-auth-notice bamero-auth-notice--error" role="alert">%s</div>', esc_html( $error ) );
		}

		printf(
			'<p class="bamero-auth-help">%s</p>'
			. '<div class="bamero-auth-step"><h3>%s</h3>'
			. '<form class="bamero-auth-form" method="post" action="%s">'
			. '<input type="hidden" name="action" value="%s" />'
			. '<input type="hidden" name="%s" value="%s" />',
			esc_html__( 'برای تغییر شماره موبایل، ورود شما باید در ۱۵ دقیقه اخیر انجام شده باشد. کد تأیید به شماره جدید ارسال می‌شود.', 'bamero-auth' ),
			esc_html__( '۱. ارسال کد به شماره جدید', 'bamero-auth' ),
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( self::ACTION_CHANGE_PHONE_SEND ),
			esc_attr( self::REDIRECT_FIELD ),
			esc_attr( $redirect )
		);

		wp_nonce_field( self::ACTION_CHANGE_PHONE_SEND, self::NONCE_FIELD );

		printf(
			'<p class="bamero-auth-field"><label for="bamero-auth-new-phone-request">%s</label>'
			. '<input id="bamero-auth-new-phone-request" name="bamero_auth_new_phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="09121234567" dir="ltr" required /></p>'
			. '<button type="submit" class="button bamero-auth-submit">%s</button>'
			. '</form></div>',
			esc_html__( 'شماره موبایل جدید', 'bamero-auth' ),
			esc_html__( 'ارسال کد تأیید', 'bamero-auth' )
		);

		printf(
			'<div class="bamero-auth-step"><h3>%s</h3>'
			. '<form class="bamero-auth-form" method="post" action="%s">'
			. '<input type="hidden" name="action" value="%s" />'
			. '<input type="hidden" name="%s" value="%s" />',
			esc_html__( '۲. تأیید شماره جدید', 'bamero-auth' ),
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( self::ACTION_CHANGE_PHONE_VERIFY ),
			esc_attr( self::REDIRECT_FIELD ),
			esc_attr( $redirect )
		);

		wp_nonce_field( self::ACTION_CHANGE_PHONE_VERIFY, self::NONCE_FIELD );

		printf(
			'<p class="bamero-auth-field"><label for="bamero-auth-new-phone-confirm">%s</label>'
			. '<input id="bamero-auth-new-phone-confirm" name="bamero_auth_new_phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="09121234567" dir="ltr" required /></p>'
			. '<p class="bamero-auth-field"><label for="bamero-auth-change-code">%s</label>'
			. '<input id="bamero-auth-change-code" name="bamero_auth_code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" dir="ltr" required /></p>'
			. '<button type="submit" class="button bamero-auth-submit">%s</button>'
			. '</form></div>',
			esc_html__( 'شماره موبایل جدید', 'bamero-auth' ),
			esc_html__( 'کد ۶ رقمی پیامک‌شده', 'bamero-auth' ),
			esc_html__( 'ثبت شماره جدید', 'bamero-auth' )
		);

		$this->render_risk_notice();
		echo '</section>';
	}

	/**
	 * Render an accessible nonce-protected logout form on the account dashboard.
	 *
	 * Admin/staff accounts keep WordPress' own logout controls, so this panel
	 * is only shown to customer accounts managed by this plugin.
	 *
	 * @return void
	 */
	public function render_logout_section(): void {
		if ( ! is_user_logged_in() ) {
			return;
		}

		$user = wp_get_current_user();
		if ( $this->accounts->is_privileged( $user ) ) {
			return;
		}

		$redirect = $this->fallback_login_url();

		echo '<section class="bamero-auth bamero-auth--logout" dir="rtl" aria-labelledby="bamero-auth-logout-title">';
		printf( '<h2 id="bamero-auth-logout-title">%s</h2>', esc_html__( 'خروج از حساب کاربری', 'bamero-auth' ) );
		printf( '<p class="bamero-auth-intro">%s</p>', esc_html__( 'با خروج، نشست فعلی وردپرس پایان می‌یابد و برای ورود دوباره باید کد تأیید پیامکی دریافت کنید.', 'bamero-auth' ) );
		printf(
			'<form class="bamero-auth-form" method="post" action="%s">'
			. '<input type="hidden" name="action" value="%s" />'
			. '<input type="hidden" name="%s" value="%s" />',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( self::ACTION_LOGOUT ),
			esc_attr( self::REDIRECT_FIELD ),
			esc_attr( $redirect )
		);
		wp_nonce_field( self::ACTION_LOGOUT, self::NONCE_FIELD );
		printf(
			'<button type="submit" class="button bamero-auth-submit">%s</button>'
			. '</form></section>',
			esc_html__( 'خروج از حساب', 'bamero-auth' )
		);
	}

	/**
	 * Echo the ADR-005 SMS risk notice.
	 *
	 * @return void
	 */
	private function render_risk_notice(): void {
		printf(
			'<p class="bamero-auth-risk" role="note"><strong>%s</strong> %s</p>',
			esc_html__( 'هشدار امنیتی:', 'bamero-auth' ),
			esc_html__( 'ورود با پیامک در برابر تعویض سیم‌کارت، بازچرخانی شماره، نفوذ به گوشی و شنود مخابراتی آسیب‌پذیر است. کد تأیید را در اختیار دیگران قرار ندهید.', 'bamero-auth' )
		);
	}

	/**
	 * Verify POST method and the action nonce.
	 *
	 * @param string $action Nonce action.
	 *
	 * @return bool
	 */
	private function is_valid_post( string $action ): bool {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] )
			? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) )
			: '';

		if ( 'POST' !== $method ) {
			return false;
		}

		$nonce = isset( $_POST[ self::NONCE_FIELD ] ) && is_string( $_POST[ self::NONCE_FIELD ] )
			? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) )
			: '';

		return '' !== $nonce && false !== wp_verify_nonce( $nonce, $action );
	}

	/**
	 * Read a sanitized POST string.
	 *
	 * @param string $key POST key.
	 *
	 * @return string
	 */
	private static function post_string( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Every caller verifies the action nonce in is_valid_post() before reading input.
		if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Every caller verifies the action nonce in is_valid_post() before reading input.
		return sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
	}

	/**
	 * Return the current client IP address from REMOTE_ADDR only.
	 *
	 * @return string
	 */
	private function client_ip(): string {
		$raw = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] )
			? trim( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) )
			: '';
		$ip  = filter_var( $raw, FILTER_VALIDATE_IP );

		return is_string( $ip ) ? $ip : '0.0.0.0';
	}

	/**
	 * Validate a posted redirect target to this site.
	 *
	 * @param string $candidate Raw URL.
	 * @param string $fallback  Same-site fallback.
	 *
	 * @return string
	 */
	private function validated_redirect( string $candidate, string $fallback ): string {
		if ( '' === trim( $candidate ) ) {
			return $fallback;
		}

		$validated = wp_validate_redirect( $candidate, $fallback );

		return '' === $validated ? $fallback : $validated;
	}

	/**
	 * Return the account login screen URL.
	 *
	 * @return string
	 */
	private function fallback_login_url(): string {
		return home_url( '/my-account/' );
	}

	/**
	 * Return the edit-account screen URL.
	 *
	 * @return string
	 */
	private function fallback_account_url(): string {
		return home_url( '/my-account/edit-account/' );
	}

	/**
	 * Redirect and stop the request.
	 *
	 * @param string $url Destination URL.
	 *
	 * @return never
	 */
	private function finish( string $url ): never {
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Redirect with a whitelisted error code.
	 *
	 * @param string $base Destination base URL.
	 * @param string $code Error code.
	 *
	 * @return never
	 */
	private function finish_with_error( string $base, string $code ): never {
		$this->finish( add_query_arg( array( 'bamero_auth_error' => $code ), $base ) );
	}

	/**
	 * Redirect with a whitelisted notice code.
	 *
	 * @param string $base Destination base URL.
	 * @param string $code Notice code.
	 *
	 * @return never
	 */
	private function finish_with_notice( string $base, string $code ): never {
		$this->finish( add_query_arg( array( 'bamero_auth_notice' => $code ), $base ) );
	}

	/**
	 * Map a query notice code to safe Persian text.
	 *
	 * @param string $key      Query key.
	 * @param bool   $is_notice Whether it is a notice (not an error).
	 *
	 * @return string Empty when absent or unknown.
	 */
	private static function render_query_notice( string $key, bool $is_notice ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display code; the value is whitelisted against a fixed message map and never trusted for state.
		if ( ! isset( $_GET[ $key ] ) || ! is_string( $_GET[ $key ] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display code; the value is whitelisted against a fixed message map and never trusted for state.
		$code = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );

		$messages = $is_notice
			? array(
				'sent'           => __( 'اگر این شماره معتبر باشد، کد تأیید پیامک می‌شود.', 'bamero-auth' ),
				'cooldown'       => __( 'کد قبلاً ارسال شده است. لطفاً کمی صبر کنید و سپس دوباره درخواست دهید.', 'bamero-auth' ),
				'phone_otp_sent' => __( 'اگر این شماره مجاز باشد، کد تأیید به آن پیامک می‌شود.', 'bamero-auth' ),
				'phone_changed'  => __( 'شماره موبایل شما با موفقیت تغییر کرد.', 'bamero-auth' ),
				'logged_out'     => __( 'از حساب کاربری خارج شدید.', 'bamero-auth' ),
			)
			: array(
				'invalid_phone'        => __( 'شماره موبایل واردشده معتبر نیست. شماره را به شکل ۰۹xxxxxxxxx وارد کنید.', 'bamero-auth' ),
				'throttled'            => __( 'تعداد درخواست‌ها بیش از حد مجاز است. لطفاً کمی بعد دوباره تلاش کنید.', 'bamero-auth' ),
				'provider_unavailable' => __( 'سرویس ارسال پیامک در حال حاضر در دسترس نیست. لطفاً بعداً تلاش کنید.', 'bamero-auth' ),
				'cooldown'             => __( 'کد قبلاً ارسال شده است. لطفاً کمی صبر کنید و سپس دوباره درخواست دهید.', 'bamero-auth' ),
				'invalid'              => __( 'کد واردشده نامعتبر یا منقضی شده است. لطفاً کد تازه درخواست کنید.', 'bamero-auth' ),
				'busy'                 => __( 'درخواست‌های هم‌زمان در حال پردازش است. لطفاً دوباره تلاش کنید.', 'bamero-auth' ),
				'account_unavailable'  => __( 'ورود با این حساب در حال حاضر ممکن نیست؛ لطفاً با پشتیبانی تماس بگیرید.', 'bamero-auth' ),
				'security'             => __( 'اعتبار نشست شما تأیید نشد. صفحه را دوباره بارگذاری کرده و تلاش کنید.', 'bamero-auth' ),
				'reauth_required'      => __( 'برای تغییر شماره موبایل باید ورود شما در ۱۵ دقیقه اخیر انجام شده باشد. لطفاً خارج و دوباره وارد شوید.', 'bamero-auth' ),
				'same_phone'           => __( 'شماره جدید با شماره فعلی یکسان است.', 'bamero-auth' ),
				'in_use'               => __( 'امکان ثبت این شماره وجود ندارد. لطفاً با پشتیبانی تماس بگیرید.', 'bamero-auth' ),
				'phone_otp_sent'       => __( 'اگر این شماره مجاز باشد، کد تأیید به آن پیامک می‌شود.', 'bamero-auth' ),
				'phone_changed'        => __( 'شماره موبایل شما با موفقیت تغییر کرد.', 'bamero-auth' ),
				'logged_out'           => __( 'از حساب کاربری خارج شدید.', 'bamero-auth' ),
			);

		return $messages[ $code ] ?? '';
	}
}
