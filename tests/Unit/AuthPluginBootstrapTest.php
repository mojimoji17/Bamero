<?php
/**
 * Bootstrap and hook-registration tests for the bamero-auth plugin.
 *
 * Deterministic WordPress function doubles only; these tests do not prove
 * live WordPress/WooCommerce loading or provider delivery.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Bamero\Auth\AuthHooks;
use Bamero\Auth\AuthService;
use Bamero\Auth\MelipayamakProvider;
use Bamero\Auth\UserAccountService;
use Bamero\Tests\Support\WpStubs;
use PHPUnit\Framework\TestCase;

final class AuthPluginBootstrapTest extends TestCase {

	private const ENTRYPOINT = 'wp-content/plugins/bamero-auth/bamero-auth.php';

	protected function setUp(): void {
		WpStubs::reset();
	}

	protected function tearDown(): void {
		WpStubs::reset();
	}

	/**
	 * @return array<string, string> Declared __DIR__ relative path => canonical absolute path.
	 */
	private function declared_includes(): array {
		$root    = dirname( __DIR__, 2 );
		$entry   = $root . '/' . self::ENTRYPOINT;
		$code    = (string) file_get_contents( $entry );
		$matches = array();
		$count   = preg_match_all( "#__DIR__ \\. '([^']+)'#", $code, $matches );
		$this->assertNotFalse( $count );
		$this->assertGreaterThan( 0, $count, 'bamero-auth.php must declare its includes with __DIR__ concatenation for a runtime without Composer.' );

		$includes = array();
		foreach ( $matches[1] as $relative ) {
			$absolute = dirname( $entry ) . $relative;
			$real     = realpath( $absolute );
			$this->assertIsString( $real, 'Declared include must exist on disk: ' . $relative );
			$includes[ $relative ] = $real;
		}

		return $includes;
	}

	public function test_entrypoint_declares_every_plugin_include_and_waits_for_plugins_loaded(): void {
		$root     = dirname( __DIR__, 2 );
		$includes = $this->declared_includes();
		$on_disk  = glob( $root . '/wp-content/plugins/bamero-auth/includes/*.php' );
		$this->assertIsArray( $on_disk );

		$declared_basenames = array_map( 'basename', array_values( $includes ) );
		foreach ( $on_disk as $file ) {
			$this->assertContains(
				basename( $file ),
				$declared_basenames,
				basename( $file ) . ' must be required by bamero-auth.php because /vendor/ is gitignored in WordPress.'
			);
		}

		defined( 'ABSPATH' ) || define( 'ABSPATH', '/tmp/wordpress/' );
		require $root . '/' . self::ENTRYPOINT;

		$this->assertContains( 'plugins_loaded', WpStubs::$actions );
		$this->assertSame( array(), WpStubs::$filters, 'Merely loading the entrypoint must not register filters.' );
		$this->assertSame( array(), WpStubs::$shortcodes, 'Merely loading the entrypoint must not register shortcodes.' );
		$this->assertArrayNotHasKey(
			'admin_post_nopriv_bamero_auth_request_otp',
			WpStubs::$action_callbacks,
			'Request handlers must wait for plugins_loaded.'
		);
	}

	public function test_plugins_loaded_loads_includes_and_wires_handlers_filters_and_panels(): void {
		$root = dirname( __DIR__, 2 );
		$real = realpath( $root . '/' . self::ENTRYPOINT );
		$this->assertIsString( $real );
		defined( 'ABSPATH' ) || define( 'ABSPATH', '/tmp/wordpress/' );

		require $root . '/' . self::ENTRYPOINT;
		WpStubs::fire_action( 'plugins_loaded' );

		$included = array_map( 'realpath', get_included_files() );
		foreach ( $this->declared_includes() as $relative => $path ) {
			$this->assertContains(
				$path,
				$included,
				$relative . ' must be included after plugins_loaded.'
			);
		}

		$required_actions = array(
			'admin_post_nopriv_bamero_auth_request_otp',
			'admin_post_nopriv_bamero_auth_verify_otp',
			'admin_post_bamero_auth_request_otp',
			'admin_post_bamero_auth_verify_otp',
			'admin_post_bamero_auth_logout',
			'admin_post_bamero_auth_change_phone_request',
			'admin_post_bamero_auth_change_phone_confirm',
			'woocommerce_after_edit_account_form',
			'woocommerce_account_dashboard',
			'bamero_auth_login_panel',
		);
		foreach ( $required_actions as $action ) {
			$this->assertContains( $action, WpStubs::$actions, 'plugins_loaded must register ' . $action );
			$this->assertArrayHasKey( $action, WpStubs::$action_callbacks );
		}

		$this->assertArrayHasKey( 'authenticate', WpStubs::$filter_callbacks );
		$this->assertSame( array( 99 ), WpStubs::$filter_priorities['authenticate'] );
		$this->assertArrayHasKey( 'wc_get_template', WpStubs::$filter_callbacks );
		$this->assertSame( array( 10 ), WpStubs::$filter_priorities['wc_get_template'] );
		$this->assertArrayHasKey( 'bamero_auth_login', WpStubs::$shortcodes );

		$this->assertTrue( class_exists( AuthHooks::class, false ) );
		$this->assertTrue( class_exists( AuthService::class, false ) );
		$this->assertTrue( class_exists( UserAccountService::class, false ) );
		$this->assertTrue( class_exists( MelipayamakProvider::class, false ) );
	}
}
