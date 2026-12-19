<?php
/**
 * Bamero — WooCommerce payment gateway adapter for Zibal REST v1.
 *
 * @package Bamero\Zibal
 */

declare(strict_types=1);

namespace Bamero\Zibal;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce payment gateway adapter for the Zibal REST v1 API.
 *
 * This class owns the
 * settings form, the customer redirect, and the wc-api callback. Everything
 * that decides an outcome lives in PaymentProcessor and ZibalClient, which
 * are WordPress-free and unit-tested.
 */
final class ZibalGateway extends \WC_Payment_Gateway {

	public const ID = 'bamero_zibal';

	/**
	 * Zibal merchant code; 'zibal' is the sandbox merchant.
	 *
	 * @var string
	 */
	private string $merchant_id = 'zibal';

	/**
	 * Sink for payment audit records (H-02).
	 *
	 * @var AuditLogger
	 */
	private AuditLogger $audit;

	/**
	 * Transport used to reach Zibal; swapped for a fake in tests.
	 *
	 * @var HttpTransport
	 */
	private HttpTransport $transport;

	/**
	 * Per-IP and per-order budget for the unauthenticated callback (M-01).
	 *
	 * @var RateLimiter
	 */
	private RateLimiter $rate_limiter;

	/**
	 * M-01: attempts permitted from ONE client IP inside CALLBACK_WINDOW
	 * seconds on the unauthenticated wc-api callback.
	 *
	 * Deliberately generous. Iranian mobile carriers put many subscribers
	 * behind one CGNAT address, so a tight per-IP budget would refuse
	 * legitimate payers on a busy day - and a customer who cannot complete a
	 * payment is a worse outcome than a bounded amount of extra work.
	 */
	private const CALLBACK_IP_MAX = 60;

	/**
	 * M-01: attempts permitted against ONE order inside CALLBACK_WINDOW
	 * seconds. This is the budget that actually matters for abuse: order ids
	 * are enumerable, and each accepted hit on an unpaid order costs a DB read
	 * plus, once trackId matches, an outbound call to Zibal /v1/verify.
	 */
	private const CALLBACK_ORDER_MAX = 20;

	/** Shared fixed window for both budgets, in seconds. */
	private const CALLBACK_WINDOW = 60;

	/**
	 * Wire the gateway's collaborators, defaulting to production choices.
	 *
	 * All three dependencies are optional and default to production
	 * behaviour: WooCommerce constructs this class with no arguments.
	 *
	 * @param AuditLogger|null   $audit        Injected by tests; defaults to WcAuditLogger/NullAuditLogger.
	 * @param HttpTransport|null $transport    Injected by tests; defaults to CurlTransport.
	 * @param RateLimiter|null   $rate_limiter Injected by tests; defaults to TransientRateLimiter.
	 */
	public function __construct(
		?AuditLogger $audit = null,
		?HttpTransport $transport = null,
		?RateLimiter $rate_limiter = null,
	) {
		$this->id                 = self::ID;
		$this->method_title       = __( 'Zibal (Bamero)', 'bamero-zibal' );
		$this->method_description = __( 'Custom Zibal REST v1 payment gateway (HPOS compatible).', 'bamero-zibal' );
		$this->has_fields         = false;

		$this->init_form_fields();
		$this->init_settings();

		// Default to the WooCommerce logger in a real store; the Null logger
		// keeps unit tests and CLI tooling free of a WC dependency.
		if ( null === $audit ) {
			$audit = function_exists( 'wc_get_logger' ) ? new WcAuditLogger() : new NullAuditLogger();
		}
		$this->audit = $audit;

		$this->transport = $transport ?? new CurlTransport();

		// No function_exists() guard: attempt() is only ever reached from
		// handle_wc_callback(), which is a WordPress web request, where
		// transients are always available. The constructor must not decide
		// differently from the call site.
		$this->rate_limiter = $rate_limiter ?? new TransientRateLimiter( self::CALLBACK_WINDOW );

		$this->title       = (string) $this->get_option( 'title', __( 'پرداخت اینترنتی زیبال', 'bamero-zibal' ) );
		$this->description = (string) $this->get_option( 'description', __( 'پرداخت امن با کلیه کارت‌های عضو شتاب از طریق درگاه زیبال', 'bamero-zibal' ) );

		// M-02 (sanitization half). AGENTS.md §7 requires every input to be
		// sanitized; this was read with trim() alone.
		//
		// Honest threat model: merchant_id is NEVER echoed to HTML (verified -
		// it appears only in ZibalClient payloads) and CurlTransport sends it
		// through json_encode(), so there is no injection to exploit today.
		// This is compliance plus defence in depth for a value that would be
		// dangerous if it were ever logged raw or rendered later.
		//
		// Deliberately NOT validated against a merchant-ID pattern. Rejecting an
		// unrecognised value by falling back to 'zibal' would quietly route
		// PRODUCTION payments to the sandbox merchant - a worse failure than a
		// value Zibal rejects itself with result 102. Sanitize, never redirect.
		$merchant          = sanitize_text_field( (string) $this->get_option( 'merchant', 'zibal' ) );
		$this->merchant_id = '' !== $merchant ? $merchant : 'zibal';

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_api_' . $this->id, array( $this, 'handle_wc_callback' ) );
	}

	/**
	 * Register the gateway's settings form in the WooCommerce admin screen.
	 *
	 * @return void
	 */
	public function init_form_fields(): void {
		$this->form_fields = array(
			'enabled'     => array(
				'title'   => __( 'Enable/Disable', 'bamero-zibal' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable Bamero Zibal Gateway', 'bamero-zibal' ),
				'default' => 'no',
			),
			'title'       => array(
				'title'   => __( 'Title', 'bamero-zibal' ),
				'type'    => 'text',
				'default' => __( 'پرداخت اینترنتی زیبال', 'bamero-zibal' ),
			),
			'description' => array(
				'title'   => __( 'Description', 'bamero-zibal' ),
				'type'    => 'textarea',
				'default' => __( 'پرداخت امن با کلیه کارت‌های عضو شتاب از طریق درگاه زیبال', 'bamero-zibal' ),
			),
			'merchant'    => array(
				'title'       => __( 'Merchant ID', 'bamero-zibal' ),
				'type'        => 'text',
				'description' => __( 'Use "zibal" for sandbox testing only. On a production site (WP_ENVIRONMENT_TYPE = production, WordPress\'s default) the gateway stays hidden at checkout until a real merchant ID is set.', 'bamero-zibal' ),
				'default'     => 'zibal',
			),
		);
	}

	/**
	 * M-02 (sandbox-default half): never offer the sandbox merchant to real
	 * customers.
	 *
	 * `merchant` falls back to Zibal's public sandbox code `zibal`, which
	 * accepts no real money. On a site whose environment type is
	 * `production` - WordPress's own default when WP_ENVIRONMENT_TYPE is not
	 * set - the gateway is therefore unavailable until a real merchant ID is
	 * configured. Staging and local sites (WP_ENVIRONMENT_TYPE = staging,
	 * development or local) keep the sandbox, which is what Gate 3 tests
	 * against. Fails closed: a forgotten setting hides the gateway instead of
	 * taking orders that can never be paid.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		if ( $this->uses_sandbox_merchant_in_production() ) {
			return false;
		}

		return (bool) parent::is_available();
	}

	/**
	 * Whether the sandbox merchant would be used on a production site.
	 *
	 * @return bool
	 */
	private function uses_sandbox_merchant_in_production(): bool {
		return 'zibal' === $this->merchant_id && 'production' === wp_get_environment_type();
	}

	/**
	 * Start a Zibal payment and hand WooCommerce the redirect.
	 *
	 * @param int $order_id WooCommerce order ID (untyped: WooCommerce calls this).
	 *
	 * @return array{result: string, redirect?: string}
	 */
	public function process_payment( $order_id ): array {
		$order_id = absint( $order_id );

		// Defence in depth behind is_available(): a crafted checkout POST that
		// names this gateway must not open a sandbox transaction in production.
		if ( $this->uses_sandbox_merchant_in_production() ) {
			$this->audit->log(
				'error',
				'Refused to start a payment: sandbox merchant "zibal" on a production site',
				array( 'order_id' => $order_id )
			);
			wc_add_notice( __( 'درگاه پرداخت زیبال در حال حاضر در دسترس نیست. لطفاً با فروشگاه تماس بگیرید.', 'bamero-zibal' ), 'error' );

			return array(
				'result' => 'failure',
			);
		}

		$callback_url = add_query_arg(
			array(
				'wc-api'   => $this->id,
				'order_id' => $order_id,
			),
			home_url( '/' )
		);

		try {
			$redirect_url = $this->create_processor()->start_payment( $order_id, $callback_url );

			return array(
				'result'   => 'success',
				'redirect' => $redirect_url,
			);
		} catch ( \Throwable $e ) {
			// F-02: never swallow a transport/verify failure silently. Record
			// a sanitized audit record (order id + exception class only - no
			// secrets or provider internals) so incidents are diagnosable, then
			// keep the customer-facing message generic.
			$this->audit->log(
				'error',
				'Zibal payment initiation failed; no transaction was started',
				array(
					'order_id'  => $order_id,
					'exception' => get_class( $e ),
				)
			);

			wc_add_notice( __( 'خطا در اتصال به درگاه پرداخت زیبال. لطفاً مجدداً تلاش کنید.', 'bamero-zibal' ), 'error' );

			return array(
				'result' => 'failure',
			);
		}//end try
	}

	/**
	 * Serve the gateway return at ?wc-api=bamero_zibal.
	 *
	 * Every exit path ends in wp_safe_redirect() + exit: this runs inside a
	 * WordPress web request, so a bare `return` would leave WooCommerce
	 * printing a blank 200. Order id and trackId are read from the query
	 * string without a nonce on purpose - the gateway cannot send one - and
	 * are trusted only as far as PaymentProcessor::handle_callback() can
	 * match them against the stored trackId, with Zibal /v1/verify as the
	 * final authority (AGENTS.md section 4).
	 *
	 * @return void
	 */
	public function handle_wc_callback(): void {
		// M-01: cheapest check first. It needs no order lookup and no
		// outbound call, so a flood is stopped before it costs anything.
		$client_ip = $this->client_ip();
		if ( ! $this->rate_limiter->attempt( 'ip:' . $client_ip, self::CALLBACK_IP_MAX ) ) {
			$this->reject_rate_limited( 'client_ip', $client_ip );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- External gateway return verified server-side via Zibal /v1/verify.
		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- External gateway return verified server-side via Zibal /v1/verify.
		$track_id = isset( $_GET['trackId'] ) ? absint( wp_unslash( $_GET['trackId'] ) ) : 0;

		if ( $order_id <= 0 || $track_id <= 0 ) {
			wp_safe_redirect( wc_get_checkout_url() );
			exit;
		}

		// M-01 second budget, deliberately BEFORE wc_get_order(): a request
		// this caller has already spent must not reach the database at all.
		if ( ! $this->rate_limiter->attempt( 'order:' . $order_id, self::CALLBACK_ORDER_MAX ) ) {
			$this->reject_rate_limited( 'order', (string) $order_id );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			wp_safe_redirect( wc_get_checkout_url() );
			exit;
		}

		try {
			$paid = $this->create_processor()->handle_callback( $order_id, $track_id );
		} catch ( \Throwable $e ) {
			// F-02: log a sanitized audit record so callback failures are
			// diagnosable, then treat as not verified. The customer sees a
			// generic "not verified" message; internals never reach the UI.
			$this->audit->log(
				'error',
				'Zibal callback handler failed; callback treated as not verified',
				array(
					'order_id'  => $order_id,
					'track_id'  => $track_id,
					'exception' => get_class( $e ),
				)
			);

			// Fall through to the single error redirect below.
			$paid = false;
		}

		if ( $paid ) {
			wp_safe_redirect( $order->get_checkout_order_received_url() );
			exit;
		}

		wc_add_notice( __( 'پرداخت توسط درگاه زیبال تأیید نشد.', 'bamero-zibal' ), 'error' );
		wp_safe_redirect( wc_get_checkout_url() );
		exit;
	}

	/**
	 * The TCP peer address, used as the per-client rate limit key.
	 *
	 * REMOTE_ADDR only - deliberately NOT X-Forwarded-For, which any client
	 * can set for itself and which would therefore let an attacker choose a
	 * fresh bucket per request, defeating the limit entirely.
	 *
	 * UNKNOWN: whether this store sits behind a reverse proxy or CDN. If it
	 * does, every proxied request shares one REMOTE_ADDR and the per-IP
	 * budget becomes a per-store budget, so CALLBACK_ORDER_MAX is what keeps
	 * working. Recorded as an open question in docs/RELEASE-GATES.md.
	 *
	 * @return string Non-empty key. "unknown" when the SAPI supplied no
	 *                address (CLI), so the bucket is still well defined.
	 */
	private function client_ip(): string {
		$raw = isset( $_SERVER['REMOTE_ADDR'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
			: '';

		return '' !== $raw ? $raw : 'unknown';
	}

	/**
	 * Reject a request that exhausted its budget.
	 *
	 * Redirects rather than rendering a 429 body: handle_wc_callback()'s
	 * contract is "always redirect, never echo", and a payer who somehow
	 * trips the limit should land on checkout they can use instead of an
	 * error page. The audit record is what makes the event observable -
	 * H-02's whole point was that payment decisions leave a trace.
	 *
	 * @param string $scope Which budget was exhausted: client_ip or order.
	 * @param string $key   The bucket value. Not a secret: no order key, no
	 *                      trackId, no token - the AuditLogger contract
	 *                      forbids those in $context.
	 */
	private function reject_rate_limited( string $scope, string $key ): void {
		$this->audit->log(
			'warning',
			'Zibal callback rate limited',
			array(
				'scope' => $scope,
				'key'   => $key,
			)
		);

		wp_safe_redirect( wc_get_checkout_url() );
		exit;
	}

	/**
	 * Assemble a PaymentProcessor from this gateway's configured pieces.
	 *
	 * Built per request rather than cached: WooCommerce constructs the
	 * gateway itself, and the transport/audit/rate-limiter choices must be
	 * the ones made in the constructor for THIS request.
	 *
	 * @return PaymentProcessor Ready-to-use orchestrator.
	 */
	private function create_processor(): PaymentProcessor {
		return new PaymentProcessor(
			new ZibalClient( $this->merchant_id, $this->transport ),
			new WooOrderGatewayAdapter(),
			$this->audit,
		);
	}
}
