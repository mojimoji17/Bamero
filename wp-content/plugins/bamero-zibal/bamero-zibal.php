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

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry;
use Automattic\WooCommerce\Utilities\FeaturesUtil;
use Bamero\Zibal\ZibalBlocks;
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

		// Every file a loaded class depends on MUST be listed here: Composer's
		// autoloader is not loaded in a WordPress runtime (/vendor/ is
		// gitignored), so a missing entry surfaces only as a checkout failure.
		// tests/Unit/PluginBootstrapTest.php locks this list against the `use`
		// statements of every file below.
		$includes = array(
			__DIR__ . '/includes/HttpTransport.php',
			__DIR__ . '/includes/TransportException.php',
			__DIR__ . '/includes/CurlTransport.php',
			__DIR__ . '/includes/ZibalClient.php',
			__DIR__ . '/includes/OrderGatewayPort.php',
			__DIR__ . '/includes/WooOrderGatewayAdapter.php',
			// Bamero\Commerce\RialConverter — used by PaymentProcessor::start_payment().
			__DIR__ . '/../bamero-commerce/includes/RialConverter.php',
			__DIR__ . '/includes/PaymentProcessor.php',
			__DIR__ . '/includes/AuditLogger.php',
			__DIR__ . '/includes/NullAuditLogger.php',
			__DIR__ . '/includes/WcAuditLogger.php',
			__DIR__ . '/includes/RateLimiter.php',
			__DIR__ . '/includes/TransientRateLimiter.php',
			__DIR__ . '/includes/ZibalGateway.php',
		);

		// Unconditional on purpose: a missing dependency must fail loudly while
		// the plugin loads, never silently as "payment gateway connection error"
		// at checkout time.
		foreach ( $includes as $file ) {
			require_once $file;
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

add_action(
	'woocommerce_blocks_payment_method_type_registration',
	static function ( PaymentMethodRegistry $registry ): void {
		if ( ! class_exists( AbstractPaymentMethodType::class ) ) {
			return;
		}

		$gateway = WC()->payment_gateways()->payment_gateways()[ ZibalGateway::ID ] ?? null;
		if ( ! $gateway instanceof ZibalGateway ) {
			return;
		}

		require_once __DIR__ . '/includes/ZibalBlocks.php';
		$registry->register( new ZibalBlocks( $gateway, __FILE__ ) );
	}
);
