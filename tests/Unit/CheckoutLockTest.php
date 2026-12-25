<?php
/**
 * Checkout lock tests for P3: checkout lock only applies when SMS auth is configured.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use PHPUnit\Framework\TestCase;

# Load theme functions.php so bamero_is_auth_configured() etc. exist.
require_once __DIR__ . '/../Support/WpStubs.php';
\Bamero\Tests\Support\WpStubs::reset();
defined( 'ABSPATH' ) || \define( 'ABSPATH', '/tmp/wordpress/' );
$__functions = __DIR__ . '/../../wp-content/themes/bamero/functions.php';
if ( \is_file( $__functions ) && ! \function_exists( 'bamero_is_auth_configured' ) ) {
	require_once $__functions;
}

final class CheckoutLockTest extends TestCase {

	/**
	 * P3: when MelipayamakProvider class does not exist (bamero-auth inactive),
	 * bamero_is_auth_configured() must return false.
	 */
	public function test_auth_configured_returns_false_when_class_missing(): void {
		if ( \class_exists( '\Bamero\Auth\MelipayamakProvider' ) ) {
			$this->markTestSkipped( 'MelipayamakProvider class is loaded; cannot test absence.' );
		}

		$this->assertFalse( \bamero_is_auth_configured() );
		$this->assertFalse( \bamero_require_checkout_login() );
		$this->assertFalse( \bamero_dont_allow_checkout_registration() );
	}

	/**
	 * P3: when MelipayamakProvider exists but credentials are not defined,
	 * bamero_is_auth_configured() returns false.
	 */
	public function test_auth_configured_returns_false_when_credentials_missing(): void {
		if ( ! \class_exists( '\Bamero\Auth\MelipayamakProvider' ) ) {
			$this->markTestSkipped( 'MelipayamakProvider class not loaded.' );
		}

		# Ensure credentials are not defined
		foreach ( array( 'BAMERO_MELIPAYAMAK_USERNAME', 'BAMERO_MELIPAYAMAK_PASSWORD', 'BAMERO_MELIPAYAMAK_SENDER' ) as $const ) {
			if ( defined( $const ) ) {
				$this->markTestSkipped( sprintf( 'Constant %s already defined.', $const ) );
			}
		}

		$this->assertFalse( \bamero_is_auth_configured() );
		$this->assertFalse( \bamero_require_checkout_login() );
		$this->assertFalse( \bamero_dont_allow_checkout_registration() );
	}

	/**
	 * P3: when credentials are defined, returns true.
	 */
	public function test_auth_configured_returns_true_when_credentials_defined(): void {
		if ( ! \class_exists( '\Bamero\Auth\MelipayamakProvider' ) ) {
			$this->markTestSkipped( 'MelipayamakProvider class not loaded.' );
		}

		\define( 'BAMERO_MELIPAYAMAK_USERNAME', 'test_user' );
		\define( 'BAMERO_MELIPAYAMAK_PASSWORD', 'test_pass' );
		\define( 'BAMERO_MELIPAYAMAK_SENDER', 'test_sender' );

		$this->assertTrue( \bamero_is_auth_configured() );
		$this->assertTrue( \bamero_require_checkout_login() );
		$this->assertTrue( \bamero_dont_allow_checkout_registration() );
	}
}
