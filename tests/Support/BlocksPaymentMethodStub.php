<?php
/**
 * Runtime double mirroring WooCommerce 11.3.2's AbstractPaymentMethodType.
 *
 * The method set is copied from the inspected WooCommerce source
 * (src/Blocks/Payments/Integrations/AbstractPaymentMethodType.php) so the
 * adapter under test is exercised against the same inheritance contract the
 * real Blocks runtime provides.
 *
 * @package Bamero\Tests\Support
 */

declare(strict_types=1);

namespace Bamero\Tests\Support;

abstract class BlocksPaymentMethodStub {

	/** @var string Payment method identifier. */
	protected $name = '';

	/** @var array<string, mixed> */
	protected $settings = array();

	/**
	 * @param string $name     Setting key.
	 * @param mixed  $fallback Fallback value.
	 * @return mixed
	 */
	protected function get_setting( $name, $fallback = '' ) {
		return isset( $this->settings[ $name ] ) ? $this->settings[ $name ] : $fallback;
	}

	/** @return string */
	public function get_name() {
		return $this->name;
	}

	/** @return bool */
	public function is_active() {
		return true;
	}

	/** @return list<string> */
	public function get_payment_method_script_handles() {
		return array();
	}

	/** @return list<string> */
	public function get_payment_method_script_handles_for_admin() {
		return $this->get_payment_method_script_handles();
	}

	/** @return list<string> */
	public function get_supported_features() {
		return array( 'products' );
	}

	/** @return array<string, mixed> */
	public function get_payment_method_data() {
		return array();
	}

	/** @return list<string> */
	public function get_script_handles() {
		return $this->get_payment_method_script_handles();
	}

	/** @return list<string> */
	public function get_editor_script_handles() {
		return $this->get_payment_method_script_handles_for_admin();
	}

	/** @return array<string, mixed> */
	public function get_script_data() {
		return $this->get_payment_method_data();
	}
}
