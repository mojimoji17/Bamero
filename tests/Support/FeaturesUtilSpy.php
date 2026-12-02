<?php
/**
 * Runtime double for WooCommerce's Automattic\WooCommerce\Utilities\FeaturesUtil.
 *
 * Why this file has to exist: php-stubs/woocommerce-stubs is a STATIC ANALYSIS
 * package - its composer.json declares "no-autoload" - so in the PHPUnit
 * process `class_exists( FeaturesUtil::class )` is FALSE. The entrypoint's
 * guard then short-circuits, declare_compatibility() is never called, and a
 * test of ADR-001 would assert against nothing. Declaring the class here is
 * what lets the real closure execute so its arguments become observable.
 *
 * The method signature mirrors woocommerce-stubs EXACTLY, and that is
 * deliberate: phpstan.neon loads the stubs via scanFiles, so PHPStan resolves
 * this class from the stubs in preference to this file - exactly as it does
 * for WC_Order in wp-stubs.php. Any extra member declared here would therefore
 * be invisible to PHPStan and every read of it a staticProperty.notFound error
 * at the call site. So the double records into WpStubs::$compatibility_
 * declarations instead of keeping its own state, and declares nothing the real
 * class does not declare.
 *
 * Its own file rather than tests/Support/wp-stubs.php: that file is in the
 * GLOBAL namespace and PHP forbids mixing bracketed and unbracketed namespace
 * declarations, so a namespaced class cannot be added to it.
 *
 * @package Bamero\Tests\Support
 */

declare(strict_types=1);

namespace Automattic\WooCommerce\Utilities;

use Bamero\Tests\Support\WpStubs;

final class FeaturesUtil {

	/**
	 * Records the call instead of performing it - the real method's whole
	 * effect is to write into WooCommerce's feature registry, which does not
	 * exist here.
	 *
	 * @param string $feature_id             Unique feature id.
	 * @param string $plugin_file            The full plugin file path.
	 * @param bool   $positive_compatibility True = declaring compatibility.
	 *
	 * @return bool Always true, matching the real method's success value.
	 */
	public static function declare_compatibility( string $feature_id, string $plugin_file, bool $positive_compatibility = true ): bool {
		WpStubs::$compatibility_declarations[] = array( $feature_id, $plugin_file, $positive_compatibility );

		return true;
	}
}
