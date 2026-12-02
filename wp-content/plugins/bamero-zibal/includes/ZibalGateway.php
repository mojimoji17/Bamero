<?php
/**
 * Bamero — WooCommerce payment gateway adapter for Zibal REST v1.
 *
 * @package Bamero\Zibal
 */

declare(strict_types=1);

namespace Bamero\Zibal;

defined( 'ABSPATH' ) || exit;

final class ZibalGateway extends \WC_Payment_Gateway {

	private string $merchant_id = 'zibal';

	private AuditLogger $audit;

	private HttpTransport $transport;

	/**
	 * Both dependencies are optional and default to production behaviour:
	 * WooCommerce constructs this class with no arguments.
	 *
	 * @param AuditLogger|null  $audit     Injected by tests; defaults to WcAuditLogger/NullAuditLogger.
	 * @param HttpTransport|null $transport Injected by tests; defaults to CurlTransport.
	 */
	public function __construct( ?AuditLogger $audit = null, ?HttpTransport $transport = null ) {
		$this->id                 = 'bamero_zibal';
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

		$this->title       = (string) $this->get_option( 'title', __( 'پرداخت اینترنتی زیبال', 'bamero-zibal' ) );
		$this->description = (string) $this->get_option( 'description', __( 'پرداخت امن با کلیه کارت‌های عضو شتاب از طریق درگاه زیبال', 'bamero-zibal' ) );
		$merchant          = trim( (string) $this->get_option( 'merchant', 'zibal' ) );
		$this->merchant_id = '' !== $merchant ? $merchant : 'zibal';

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_api_' . $this->id, array( $this, 'handle_wc_callback' ) );
	}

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
				'description' => __( 'Use "zibal" for sandbox testing.', 'bamero-zibal' ),
				'default'     => 'zibal',
			),
		);
	}

	/**
	 * @param int $order_id WooCommerce order ID.
	 *
	 * @return array{result: string, redirect?: string}
	 */
	public function process_payment( $order_id ): array {
		$order_id     = absint( $order_id );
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
			wc_add_notice( __( 'خطا در اتصال به درگاه پرداخت زیبال. لطفاً مجدداً تلاش کنید.', 'bamero-zibal' ), 'error' );

			return array(
				'result' => 'failure',
			);
		}
	}

	public function handle_wc_callback(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- External gateway return verified server-side via Zibal /v1/verify.
		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- External gateway return verified server-side via Zibal /v1/verify.
		$track_id = isset( $_GET['trackId'] ) ? absint( wp_unslash( $_GET['trackId'] ) ) : 0;

		if ( $order_id <= 0 || $track_id <= 0 ) {
			wp_safe_redirect( wc_get_checkout_url() );
			exit;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			wp_safe_redirect( wc_get_checkout_url() );
			exit;
		}

		try {
			$paid = $this->create_processor()->handle_callback( $order_id, $track_id );
			if ( $paid ) {
				wp_safe_redirect( $order->get_checkout_order_received_url() );
				exit;
			}
		} catch ( \Throwable ) {
			// Fall through to checkout error redirect.
		}

		wc_add_notice( __( 'پرداخت توسط درگاه زیبال تأیید نشد.', 'bamero-zibal' ), 'error' );
		wp_safe_redirect( wc_get_checkout_url() );
		exit;
	}

	private function create_processor(): PaymentProcessor {
		return new PaymentProcessor(
			new ZibalClient( $this->merchant_id, $this->transport ),
			new WooOrderGatewayAdapter(),
			$this->audit,
		);
	}
}
