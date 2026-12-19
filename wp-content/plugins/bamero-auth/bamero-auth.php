<?php
/**
 * Plugin Name: Bamero Auth
 * Plugin URI: https://github.com/mojimoji17/Bamero
 * Description: Customer SMS OTP authentication through Melipayamak (ADR-005), native WordPress sessions and account phone-change verification.
 * Version: 0.1.0
 * Requires at least: 6.4
 * Requires PHP: 8.2
 * Author: Bamero Engineering
 * License: Proprietary
 * Text Domain: bamero-auth
 *
 * @package Bamero\Auth
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

add_action(
	'plugins_loaded',
	static function (): void {
		// Composer's autoloader is not loaded in a WordPress runtime
		// (/vendor/ is gitignored), so every runtime dependency is listed.
		// tests/Unit/PluginBootstrapTest.php locks this list.
		$includes = array(
			__DIR__ . '/includes/AuthPolicy.php',
			__DIR__ . '/includes/PhoneNumber.php',
			__DIR__ . '/includes/AuthAuditLogger.php',
			__DIR__ . '/includes/WcAuthAuditLogger.php',
			__DIR__ . '/includes/SmsProvider.php',
			__DIR__ . '/includes/MelipayamakProvider.php',
			__DIR__ . '/includes/OptionLock.php',
			__DIR__ . '/includes/RateLimiter.php',
			__DIR__ . '/includes/OtpChallengeStore.php',
			__DIR__ . '/includes/AccountResolution.php',
			__DIR__ . '/includes/UserAccountService.php',
			__DIR__ . '/includes/AuthResult.php',
			__DIR__ . '/includes/AuthService.php',
			__DIR__ . '/includes/AuthHooks.php',
		);

		foreach ( $includes as $file ) {
			require_once $file;
		}

		\Bamero\Auth\AuthHooks::create_default()->register();
	}
);
