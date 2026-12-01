<?php
/**
 * Plugin Name: Bamero Zibal Gateway
 * Plugin URI: https://github.com/mojimoji17/Bamero
 * Description: Custom Zibal REST v1 payment gateway for Bamero (HPOS compatible).
 * Version: 0.1.0
 * Requires at least: 6.4
 * Requires PHP: 8.2
 * Requires Plugins: woocommerce
 * Author: Bamero Engineering
 * License: Proprietary
 * Text Domain: bamero-zibal
 *
 * @package Bamero\Zibal
 */

declare(strict_types=1);

use Automattic\WooCommerce\Utilities\FeaturesUtil;
use Bamero\Zibal\ZibalGateway;

defined( 'ABSPATH' ) || exit;

add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( FeaturesUtil::class ) ) {
			FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! class_exists( \WC_Payment_Gateway::class ) ) {
			return;
		}

		$includes = array(
			__DIR__ . '/includes/HttpTransport.php',
			__DIR__ . '/includes/TransportException.php',
			__DIR__ . '/includes/CurlTransport.php',
			__DIR__ . '/includes/ZibalClient.php',
			__DIR__ . '/includes/OrderGatewayPort.php',
			__DIR__ . '/includes/WooOrderGatewayAdapter.php',
			__DIR__ . '/includes/PaymentProcessor.php',
			__DIR__ . '/includes/ZibalGateway.php',
		);

		foreach ( $includes as $file ) {
			if ( file_exists( $file ) ) {
				require_once $file;
			}
		}

		add_filter(
			'woocommerce_payment_gateways',
			static function ( array $gateways ): array {
				$gateways[] = ZibalGateway::class;

				return $gateways;
			}
		);
	}
);
