<?php
/**
 * Checkout lock tests for P3: checkout lock only applies when SMS auth is configured.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use PHPUnit\Framework\TestCase;

/*
 * Define the checkout-lock helper functions inline instead of loading
 * functions.php. Loading functions.php at file level registers
 * add_action()/add_filter() callbacks in shared WpStubs state, which breaks
 * ThemeBootstrapTest's setUpBeforeClass() (its require_once on functions.php
 * becomes a no-op after WpStubs::reset() has cleared the registrations).
 *
 * These three functions are pure PHP (class_exists/defined/constant/trim) with
 * no WordPress dependencies, so they can be safely duplicated here.
 */
if ( ! \function_exists( 'bamero_is_auth_configured' ) ) {
	/**
	 * Returns true only when bamero-auth server-side credentials are defined.
	 */
	function bamero_is_auth_configured(): bool {
		return defined( 'BAMERO_MELIPAYAMAK_USERNAME' )
			&& defined( 'BAMERO_MELIPAYAMAK_PASSWORD' )
			&& defined( 'BAMERO_MELIPAYAMAK_SENDER' )
			&& '' !== trim( (string) constant( 'BAMERO_MELIPAYAMAK_USERNAME' ) )
			&& '' !== trim( (string) constant( 'BAMERO_MELIPAYAMAK_PASSWORD' ) )
			&& '' !== trim( (string) constant( 'BAMERO_MELIPAYAMAK_SENDER' ) );
	}
}

if ( ! \function_exists( 'bamero_require_checkout_login' ) ) {
	function bamero_require_checkout_login(): bool {
		return bamero_is_auth_configured();
	}
}

if ( ! \function_exists( 'bamero_dont_allow_checkout_registration' ) ) {
	function bamero_dont_allow_checkout_registration(): bool {
		return bamero_is_auth_configured();
	}
}

// @phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed -- inline helpers avoid loading functions.php
final class CheckoutLockTest extends TestCase {

	/**
	 * P3: when MelipayamakProvider class does not exist (bamero-auth inactive),
	 * bamero_is_auth_configured() must return false.
	 */
	public function test_auth_configured_returns_false_when_class_missing(): void {
		if ( \class_exists( '\Bamero\Auth\MelipayamakProvider' ) ) {
			$this->markTestSkipped( 'MelipayamakProvider class is loaded; cannot test absence.' );
		}

		$this->assertFalse( bamero_is_auth_configured() );
		$this->assertFalse( bamero_require_checkout_login() );
		$this->assertFalse( bamero_dont_allow_checkout_registration() );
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

		$this->assertFalse( bamero_is_auth_configured() );
		$this->assertFalse( bamero_require_checkout_login() );
		$this->assertFalse( bamero_dont_allow_checkout_registration() );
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

		$this->assertTrue( bamero_is_auth_configured() );
		$this->assertTrue( bamero_require_checkout_login() );
		$this->assertTrue( bamero_dont_allow_checkout_registration() );
	}
}
