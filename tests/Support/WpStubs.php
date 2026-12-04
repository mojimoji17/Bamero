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

	/**
	 * The callbacks add_action() received, keyed by hook name.
	 *
	 * $actions keeps only the hook names, which proves a hook was REGISTERED
	 * but says nothing about what runs on it. This array is what lets a test
	 * fire a hook and observe the real closure - the only way to assert the
	 * arguments an entrypoint actually passed (see HposCompatibilityTest).
	 *
	 * @var array<string, list<callable>>
	 */
	public static array $action_callbacks = array();

	/**
	 * Arguments FeaturesUtil::declare_compatibility() received, in call order,
	 * as array{0: string, 1: string, 2: bool}.
	 *
	 * Lives here rather than as a static on the FeaturesUtil double for the
	 * same reason $option_overrides does not live on WC_Payment_Gateway:
	 * PHPStan resolves that class from woocommerce-stubs (phpstan.neon
	 * scanFiles), which declares neither this property nor reset(), so reading
	 * them off the double is a staticProperty.notFound error at every call
	 * site. Call sites in tests/Unit ARE analysed against the real class.
	 *
	 * @var list<array{0: string, 1: string, 2: bool}>
	 */
	public static array $compatibility_declarations = array();

	/** @var array<int, \WC_Order> Registry served by wc_get_order(). */
	public static array $orders = array();

	/**
	 * Order ids passed to WC_Order::save(), in call order.
	 *
	 * WooCommerce only persists meta when save() is called, and the double's
	 * save() is a no-op - so without this record a test cannot tell an adapter
	 * that persists from one that writes meta and drops it on the floor.
	 *
	 * @var list<int>
	 */
	public static array $saves = array();

	/**
	 * Notes passed to WC_Order::update_status(), in call order.
	 *
	 * @var list<string>
	 */
	public static array $status_notes = array();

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
	 * Backing store for the get_transient()/set_transient() stubs.
	 *
	 * @var array<string, array{value: mixed, expires: int}> expires is a unix
	 *      time; 0 means the transient never expires.
	 */
	public static array $transients = array();

	/**
	 * Records handed to the WC_Logger double by wc_get_logger().
	 *
	 * One entry per log() call: array{0: string, 1: string, 2: array<string, mixed>}.
	 * Lives here rather than on WC_Logger for the same reason $option_overrides
	 * lives here rather than on WC_Payment_Gateway: PHPStan resolves the
	 * WooCommerce class from woocommerce-stubs in preference to any double, so
	 * state kept on the double is invisible at the call site.
	 *
	 * @var list<array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	public static array $logger_calls = array();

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
		self::$redirects                  = array();
		self::$notices                    = array();
		self::$actions                    = array();
		self::$action_callbacks           = array();
		self::$compatibility_declarations = array();
		self::$orders                     = array();
		self::$saves                      = array();
		self::$status_notes               = array();
		self::$option_overrides           = array();
		self::$transients                 = array();
		self::$logger_calls               = array();
		self::$home                       = 'https://store.test';
		self::$checkout                   = 'https://store.test/checkout/';
	}
}
