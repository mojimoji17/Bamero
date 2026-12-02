<?php
/**
 * ADR-001: the plugin must declare HPOS compatibility to WooCommerce.
 *
 * ADR-001 (docs/RELEASE-GATES.md) locks order storage to WooCommerce's native
 * tables and requires the plugin to call
 * `FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true )`.
 * That declaration had NO test coverage: nothing failed if it was removed,
 * retimed, or its compatibility flag flipped to false.
 *
 * Why the failure is silent: woocommerce-stubs is a static-analysis package
 * with no autoload rule, so `class_exists( FeaturesUtil::class )` is FALSE in
 * the PHPUnit process. Removing the declaration changes no assertion anywhere,
 * and PHPStan still sees a well-typed call site. tests/Support/FeaturesUtilSpy.php
 * makes the class exist so the real closure runs and its arguments are visible.
 *
 * These tests run against tests/Support/wp-stubs.php, NOT against WordPress.
 * The real method's own contract (woocommerce-stubs docblock) is what makes
 * each assertion meaningful:
 *
 *   "This method MUST be executed from inside a handler for the
 *    'before_woocommerce_init' hook and SHOULD be executed from the main
 *    plugin file passing __FILE__ ... False on error (feature doesn't exist
 *    or not inside the required hook)."
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Tests\Support\WpStubs;
use PHPUnit\Framework\TestCase;

final class HposCompatibilityTest extends TestCase {

	private const ENTRYPOINT = 'wp-content/plugins/bamero-zibal/bamero-zibal.php';

	private const HOOK = 'before_woocommerce_init';

	private const FEATURE_ID = 'custom_order_tables';

	protected function setUp(): void {
		// Clears registered hooks, their callbacks, and any declaration the
		// FeaturesUtil double recorded for a previous test.
		WpStubs::reset();

		// The entrypoint opens with `defined( 'ABSPATH' ) || exit;`, which would
		// terminate PHPUnit with exit code 0 - the G-01 false green. wp-stubs.php
		// defines ABSPATH already; declaring it here keeps this test independent
		// of that load order rather than depending on it silently.
		defined( 'ABSPATH' ) || define( 'ABSPATH', '/tmp/wordpress/' );

		// `require`, not `require_once`: the entrypoint declares no class,
		// function or constant, so re-executing it is safe - and it is the only
		// way to register its hooks again after WpStubs::reset() has cleared
		// them for the next test.
		require dirname( __DIR__, 2 ) . '/' . self::ENTRYPOINT;
	}

	protected function tearDown(): void {
		WpStubs::reset();
	}

	/**
	 * The single handler the entrypoint registered on the required hook.
	 *
	 * assertCount() rather than a null coalesce: two handlers would mean the
	 * declaration runs twice, which is a defect worth failing on rather than
	 * silently picking the first.
	 *
	 * @return callable
	 */
	private function before_woocommerce_init_callback(): callable {
		$callbacks = WpStubs::$action_callbacks[ self::HOOK ] ?? array();

		$this->assertCount(
			1,
			$callbacks,
			'The entrypoint must register exactly one handler on ' . self::HOOK . ' - ADR-001 requires the declaration there, and WooCommerce returns false when it runs anywhere else.'
		);

		return $callbacks[0];
	}

	/**
	 * ADR-001 timing: the declaration must be bound to before_woocommerce_init.
	 *
	 * Not cosmetic - the real method refuses to work outside that hook, so a
	 * declaration registered on any other hook would return false in
	 * production while every test in this repository stayed green.
	 *
	 * Input:    the entrypoint loaded through the WordPress stubs
	 * Action:   read back what add_action() received
	 * Expected: exactly one handler on before_woocommerce_init
	 * Actual:   see assertions below
	 */
	public function test_the_entrypoint_binds_the_declaration_to_before_woocommerce_init(): void {
		$this->assertContains(
			self::HOOK,
			WpStubs::$actions,
			'ADR-001: FeaturesUtil::declare_compatibility() MUST run inside a before_woocommerce_init handler.'
		);

		$this->assertCount(
			1,
			WpStubs::$action_callbacks[ self::HOOK ] ?? array(),
			'ADR-001 requires exactly one before_woocommerce_init handler; more than one would declare compatibility twice.'
		);
	}

	/**
	 * The declaration must be DEFERRED, not executed while the file loads.
	 *
	 * Moving the call to the top level would still satisfy a grep for the
	 * string and still type-check, but it would run before WooCommerce's hook
	 * fires - where the real method returns false and compatibility is never
	 * recorded. This test is what distinguishes "registered for later" from
	 * "called too early".
	 *
	 * Input:    the entrypoint required, hook not yet fired
	 * Action:   read what the FeaturesUtil double recorded
	 * Expected: empty - nothing declared at load time
	 * Actual:   see assertions below
	 */
	public function test_the_declaration_does_not_run_at_load_time(): void {
		$this->assertSame(
			array(),
			WpStubs::$compatibility_declarations,
			'Loading bamero-zibal.php must not declare HPOS compatibility directly - the real method only succeeds from inside before_woocommerce_init.'
		);
	}

	/**
	 * ADR-001 arguments, asserted exactly as the ADR states them.
	 *
	 * `true` is asserted with assertSame, not assertEquals: a truthy string or
	 * 1 would satisfy assertEquals and mean something different to a
	 * `bool $positive_compatibility` parameter.
	 *
	 * Input:    the before_woocommerce_init handler invoked
	 * Action:   fire the callback, read what the FeaturesUtil double recorded
	 * Expected: exactly one call - ('custom_order_tables', <entrypoint path>, true)
	 * Actual:   see assertions below
	 */
	public function test_firing_the_hook_declares_compatible_with_custom_order_tables(): void {
		( $this->before_woocommerce_init_callback() )();

		$this->assertCount(
			1,
			WpStubs::$compatibility_declarations,
			'Firing the hook once must produce exactly one declaration.'
		);

		$declaration = WpStubs::$compatibility_declarations[0];

		$this->assertSame(
			self::FEATURE_ID,
			$declaration[0],
			'ADR-001 locks order storage to WooCommerce HPOS; the feature id is custom_order_tables.'
		);

		$this->assertSame(
			true,
			$declaration[2],
			'A compatibility flag of false would declare the plugin INCOMPATIBLE with HPOS and disable it.'
		);

		// __FILE__ inside the entrypoint resolves to its realpath, so compare
		// against realpath() rather than a string built from __DIR__ - a
		// symlinked checkout would otherwise produce a false failure.
		$expected = realpath( dirname( __DIR__, 2 ) . '/' . self::ENTRYPOINT );

		$this->assertIsString( $expected, 'The entrypoint path could not be resolved.' );
		$this->assertSame(
			$expected,
			$declaration[1],
			'WooCommerce keys the declaration on the plugin file path, so it must be the entrypoint itself.'
		);
	}
}
