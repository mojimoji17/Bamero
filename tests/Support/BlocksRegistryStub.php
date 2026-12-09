<?php
/**
 * Blocks payment registry test double.
 *
 * @package Bamero\Tests\Support
 */

declare(strict_types=1);

namespace Bamero\Tests\Support;

final class BlocksRegistryStub {

	/**
	 * Record the integration passed to WooCommerce.
	 *
	 * @param object $integration Registered adapter.
	 * @return bool
	 */
	public function register( object $integration ): bool {
		WpStubs::$blocks_integrations[] = $integration;
		return true;
	}
}
