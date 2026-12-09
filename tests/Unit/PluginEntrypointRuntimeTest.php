<?php
/**
 * Runtime tests for the two plugin entry files.
 *
 * tests/Unit/PluginBootstrapTest.php locks the entrypoint's include list
 * STATICALLY - it reads the source and checks every __DIR__ path exists and
 * every referenced Bamero\* class is listed. It never executes the file, so
 * nothing there proved that the loop actually runs, that the gateway filter is
 * actually registered, or that the commerce entrypoint actually loads
 * RialConverter. Those are runtime facts: a `require_once` inside a closure
 * that never fires is invisible to every static check in this repository.
 *
 * These tests run against tests/Support/wp-stubs.php, NOT against WordPress.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Commerce\RialConverter;
use Bamero\Tests\Support\WpStubs;
use Bamero\Zibal\ZibalGateway;
use PHPUnit\Framework\TestCase;

final class PluginEntrypointRuntimeTest extends TestCase {

	private const ENTRYPOINT = 'wp-content/plugins/bamero-zibal/bamero-zibal.php';

	private const COMMERCE = 'wp-content/plugins/bamero-commerce/bamero-commerce.php';

	/**
	 * `require`, not `require_once`: the entrypoint declares no class,
	 * function or constant, so re-executing it is safe - and it is the only
	 * way to register its hooks again after WpStubs::reset() has cleared them
	 * for the next test. (The theme entrypoints are the opposite case; see
	 * ThemeBootstrapTest::setUpBeforeClass().)
	 */
	protected function setUp(): void {
		WpStubs::reset();

		defined( 'ABSPATH' ) || define( 'ABSPATH', '/tmp/wordpress/' );

		require dirname( __DIR__, 2 ) . '/' . self::ENTRYPOINT;
	}

	protected function tearDown(): void {
		WpStubs::reset();
	}

	/**
	 * Everything the entrypoint does must be DEFERRED. Executing the include
	 * loop at load time would work in the tests and break in WordPress, where
	 * the file runs before WooCommerce exists; executing the declaration at
	 * load time would make FeaturesUtil::declare_compatibility() return false
	 * (see HposCompatibilityTest for that half of the contract).
	 *
	 * Input:    the entrypoint required, no hook fired
	 * Action:   read what the stubs recorded
	 * Expected: deferred actions registered, no filters, no compatibility declaration
	 * Actual:   see assertions below
	 */
	public function test_the_entrypoint_defers_all_loading_until_hooks_fire(): void {
		$this->assertContains(
			'before_woocommerce_init',
			WpStubs::$actions,
			'ADR-001 requires the HPOS declaration to be bound to before_woocommerce_init.'
		);

		$this->assertContains(
			'plugins_loaded',
			WpStubs::$actions,
			'The include loop and the gateway filter must be bound to plugins_loaded.'
		);

		$this->assertSame(
			array(),
			WpStubs::$filters,
			'No filter may be registered while the entrypoint merely loads - woocommerce_payment_gateways does not exist that early.'
		);

		$this->assertSame(
			array(),
			WpStubs::$compatibility_declarations,
			'Loading the file must not declare HPOS compatibility directly; the real method only succeeds from inside before_woocommerce_init.'
		);
	}

	/**
	 * The only test in this class that fires plugins_loaded, and deliberately
	 * so: firing it twice registers the gateway filter twice, and applying the
	 * filter then would append ZibalGateway twice. Everything the first firing
	 * must accomplish is asserted here, in the order it happens.
	 *
	 * The precondition on ZibalGateway is what makes the last assertion real.
	 * Composer's autoloader would find the class just as happily if the
	 * entrypoint's `require_once` line had been deleted, so "class exists"
	 * proves nothing on its own - it only proves something when the class was
	 * provably NOT loaded a moment earlier. If a future test starts loading
	 * ZibalGateway first, this precondition fails loudly and the proof has to
	 * be re-established, not deleted.
	 *
	 * Input:    plugins_loaded fired once
	 * Action:   compare get_included_files() against the entrypoint's include list, then apply the gateway filter
	 * Expected: all 14 paths included, exactly one filter, Zibal appended after the existing gateways
	 * Actual:   see assertions below
	 */
	public function test_plugins_loaded_loads_every_include_and_registers_the_gateway_filter(): void {
		$this->assertFalse(
			class_exists( ZibalGateway::class, false ),
			'ZibalGateway must not be loaded before plugins_loaded fires - if another test in this suite loads it first, this precondition (and with it the proof below) has to be re-established rather than dropped.'
		);

		WpStubs::fire_action( 'plugins_loaded' );

		$included = get_included_files();
		foreach ( $this->declared_include_paths() as $path ) {
			$this->assertContains(
				$path,
				$included,
				'plugins_loaded must include ' . $path . ' - the entrypoint lists it, and Composer is not loaded in a WordPress runtime.'
			);
		}

		$this->assertTrue(
			class_exists( ZibalGateway::class, false ),
			'The entrypoint must declare ZibalGateway itself: /vendor/ is gitignored in production, so nothing else will.'
		);

		$this->assertSame(
			array( 'woocommerce_payment_gateways' ),
			WpStubs::$filters,
			'After plugins_loaded exactly one woocommerce_payment_gateways filter must be registered, or WooCommerce never learns the gateway exists.'
		);

		$result = WpStubs::apply_filters(
			'woocommerce_payment_gateways',
			array( 'WC_Gateway_BACS' )
		);

		$this->assertSame(
			array( 'WC_Gateway_BACS', ZibalGateway::class ),
			$result,
			'The filter must append ZibalGateway to the list it was given; returning a fresh array would silently remove every other payment gateway from the store.'
		);
	}

	/**
	 * The commerce entry file is a pure include: it exists to declare
	 * RialConverter for plugins that load it directly, and nothing else.
	 * Registering a hook from it would run shared domain code in a context
	 * with no gateway and no order.
	 *
	 * Input:    hooks cleared, then the commerce entrypoint required twice
	 * Action:   read what the stubs recorded, and whether RialConverter is declared without autoload
	 * Expected: no hooks, no filters, RialConverter already declared
	 * Actual:   see assertions below
	 *
	 * The DOUBLE require is what makes this more than a line-coverage test.
	 * The entrypoint's own comment claims "require_once keeps the two paths
	 * idempotent"; swapping that one keyword for `require` fatals on the
	 * second inclusion with "Cannot declare class RialConverter", which is
	 * exactly what this reproduces.
	 *
	 * Note on class_exists( ..., false ): PaymentProcessorTest runs earlier in
	 * this suite and reaches RialConverter through start_payment(), so the
	 * assertion that it is declared afterwards does NOT by itself prove this
	 * entrypoint loaded it - PluginBootstrapTest::
	 * test_every_plugin_include_file_is_required_by_its_own_entry_file locks
	 * that line statically. What only this test can catch is the idempotency
	 * and the hook-free contract above.
	 */
	public function test_the_commerce_entrypoint_is_an_idempotent_hook_free_include(): void {
		// Clears the actions setUp() registered by requiring bamero-zibal.php.
		WpStubs::reset();

		require dirname( __DIR__, 2 ) . '/' . self::COMMERCE;
		require dirname( __DIR__, 2 ) . '/' . self::COMMERCE;

		$this->assertTrue(
			class_exists( RialConverter::class, false ),
			'After the commerce entrypoint runs, Bamero\Commerce\RialConverter must be declared - not merely autoloadable, because /vendor/ is gitignored in production.'
		);

		$this->assertSame(
			array(),
			WpStubs::$actions,
			'The commerce entrypoint is a pure include file: it must not register any hook.'
		);

		$this->assertSame(
			array(),
			WpStubs::$filters,
			'The commerce entrypoint is a pure include file: it must not register any filter.'
		);
	}

	/**
	 * Every unconditional `__DIR__ . '<relative>'` path under plugins_loaded, resolved
	 * to the absolute path PHP will put in get_included_files().
	 *
	 * @return list<string>
	 */
	private function declared_include_paths(): array {
		$root = dirname( __DIR__, 2 );
		$code = (string) file_get_contents( $root . '/' . self::ENTRYPOINT );

		// The Checkout Blocks adapter loads on its own WooCommerce registry hook.
		$code = explode( "'woocommerce_blocks_payment_method_type_registration'", $code, 2 )[0];
		$hits = preg_match_all( "#__DIR__ \\. '([^']+)'#", $code, $matches );
		$this->assertNotFalse( $hits );
		$this->assertNotEmpty( $matches[1], 'bamero-zibal.php must declare its includes with __DIR__ concatenation.' );

		$paths = array();
		foreach ( $matches[1] as $relative ) {
			$real = realpath( dirname( $root . '/' . self::ENTRYPOINT ) . $relative );
			$this->assertIsString( $real, 'Declared include could not be resolved: ' . $relative );
			$paths[] = $real;
		}

		return $paths;
	}
}
