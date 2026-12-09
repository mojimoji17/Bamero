<?php
/**
 * Minimal runtime double for WooCommerce's abstract Blocks integration.
 *
 * @package Bamero\Tests\Support
 */

declare(strict_types=1);

namespace Bamero\Tests\Support;

abstract class BlocksPaymentMethodStub {

	/** @var string Payment method identifier. */
	protected $name = '';

	public function get_name(): string {
		return $this->name;
	}

	/** @return list<string> */
	public function get_supported_features(): array {
		return array( 'products' );
	}
}
