<?php
/**
 * Registers the existing Zibal gateway with WooCommerce Checkout Blocks.
 *
 * @package Bamero\Zibal
 */

declare(strict_types=1);

namespace Bamero\Zibal;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/** Registers the method and its assets with WooCommerce. */
final class ZibalBlocks extends AbstractPaymentMethodType {

	/**
	 * WooCommerce gateway ID.
	 *
	 * @var string
	 */
	protected $name = ZibalGateway::ID;

	/**
	 * Reuse the registered WooCommerce gateway.
	 *
	 * @param ZibalGateway $gateway Existing WooCommerce gateway instance.
	 * @param string       $plugin_file Main plugin file for asset URLs.
	 */
	public function __construct( private ZibalGateway $gateway, private string $plugin_file ) {
	}

	/** The gateway already owns its settings. */
	public function initialize(): void {
	}

	/** Apply the same server-side availability checks as classic checkout. */
	public function is_active(): bool {
		return $this->gateway->is_available();
	}

	/**
	 * Register the checkout script.
	 *
	 * @return list<string>
	 */
	public function get_payment_method_script_handles(): array {
		$handle = 'bamero-zibal-blocks';
		$src    = plugins_url( 'assets/checkout-blocks.js', $this->plugin_file );

		wp_register_script(
			$handle,
			'' === $src ? false : $src,
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element' ),
			(string) filemtime( dirname( $this->plugin_file ) . '/assets/checkout-blocks.js' ),
			true
		);

		return array( $handle );
	}

	/**
	 * Publish customer-facing display data only.
	 *
	 * @return array{title: string, description: string, supports: string[]}
	 */
	public function get_payment_method_data(): array {
		return array(
			'title'       => $this->gateway->title,
			'description' => wp_strip_all_tags( $this->gateway->description ),
			'supports'    => $this->get_supported_features(),
		);
	}
}
