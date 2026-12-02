<?php
/**
 * Mutable state captured by the WordPress/WooCommerce function stubs.
 *
 * The stubs live in tests/Support/wp-stubs.php (global namespace). This class
 * holds what they record so a test can assert on WordPress-visible effects -
 * redirects, notices, registered hooks - without a WordPress runtime.
 *
 * @package Bamero\Tests\Support
 */

declare(strict_types=1);

namespace Bamero\Tests\Support;

final class WpStubs {

	/** @var list<string> URLs passed to wp_safe_redirect(), in call order. */
	public static array $redirects = array();

	/** @var list<string> "type|message" pairs passed to wc_add_notice(). */
	public static array $notices = array();

	/** @var list<string> "hook" strings passed to add_action(). */
	public static array $actions = array();

	/** @var array<int, \WC_Order> Registry served by wc_get_order(). */
	public static array $orders = array();

	/** Home URL returned by home_url(). */
	public static string $home = 'https://store.test';

	/** Checkout URL returned by wc_get_checkout_url(). */
	public static string $checkout = 'https://store.test/checkout/';

	/**
	 * Option overrides installed on WC_Payment_Gateway::init_settings().
	 *
	 * Kept here rather than as a static on WC_Payment_Gateway because PHPStan
	 * resolves that class from woocommerce-stubs, which has no such property.
	 *
	 * @var array<string, mixed>
	 */
	public static array $option_overrides = array();

	/**
	 * First URL redirected to - the one real code would have `exit`ed on.
	 *
	 * wp_safe_redirect() cannot actually exit (that would kill PHPUnit), so it
	 * records and throws instead. A throw inside ZibalGateway's
	 * `catch ( \Throwable )` falls through to the next redirect, which means a
	 * single call path can record MORE than one URL. The first entry is the
	 * decision the real code committed to before `exit`, so assertions use it.
	 */
	public static function first_redirect(): ?string {
		return self::$redirects[0] ?? null;
	}

	public static function reset(): void {
		self::$redirects        = array();
		self::$notices          = array();
		self::$actions          = array();
		self::$orders           = array();
		self::$option_overrides = array();
		self::$home             = 'https://store.test';
		self::$checkout         = 'https://store.test/checkout/';
	}
}
