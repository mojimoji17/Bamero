<?php
/**
 * Minimal WordPress + WooCommerce runtime for unit tests.
 *
 * Required explicitly by tests/bootstrap.php - it is NOT PSR-4 autoloaded
 * because it declares global functions and global classes (WC_Payment_Gateway,
 * WC_Order) that ZibalGateway and WooOrderGatewayAdapter resolve by their
 * unqualified global names.
 *
 * EXCLUDED FROM PHPANALYSIS (phpstan.neon -> excludePaths). phpstan.neon loads
 * php-stubs/woocommerce-stubs, which already declares WC_Order and
 * WC_Payment_Gateway - and PHPStan resolves those authoritative declarations in
 * preference to the duplicates here, so analysing this file only produces
 * false conflicts (e.g. "constructor invoked with 6 parameters, 0-1 required").
 * The CALL SITES remain analysed: tests/Unit/ZibalGatewayTest.php is checked
 * against the real WooCommerce signatures, which is why these doubles mirror
 * WooCommerce's own API (set_total/set_currency/set_status/...).
 *
 * Scope: only what wp-content/plugins/bamero-zibal actually calls. This layer
 * lets PaymentProcessor's WordPress-facing adapters be exercised offline; it is
 * NOT a WordPress implementation, and any assertion about WordPress' own
 * behaviour must be checked against core source, not against these stubs.
 *
 * @package Bamero\Tests
 */

declare(strict_types=1);

use Bamero\Tests\Support\SimulatedExit;
use Bamero\Tests\Support\WpStubs;

// ZibalGateway.php is guarded by `defined( 'ABSPATH' ) || exit;`. Defining it
// here is what lets PHPUnit load that file at all.
defined( 'ABSPATH' ) || define( 'ABSPATH', '/tmp/wordpress/' );

// WooCommerce's FeaturesUtil, as a runtime double. woocommerce-stubs is a
// static-analysis package with no autoload rule, so without this the class
// does not exist in the PHPUnit process and the entrypoint's
// `class_exists( FeaturesUtil::class )` guard silently skips the ADR-001
// declaration. See tests/Support/FeaturesUtilSpy.php.
require_once __DIR__ . '/FeaturesUtilSpy.php';

if ( ! function_exists( '__' ) ) {
	function __( string $text, string $domain = 'default' ): string {
		return $text;
	}
}

if ( ! function_exists( 'absint' ) ) {
	function absint( mixed $maybeint ): int {
		return abs( (int) $maybeint );
	}
}

if ( ! function_exists( 'wp_unique_id' ) ) {
	/**
	 * WordPress's wp_unique_id() - a monotonic counter so repeated calls in one
	 * request never collide. Deterministic within a process, which is what the
	 * unit tests need for the coverage-calculator uniqueness regression.
	 *
	 * @param string $prefix Prefix to prepend to the generated id.
	 *
	 * @return string
	 */
	function wp_unique_id( string $prefix = '' ): string {
		static $counter = 0;

		return $prefix . (string) ++$counter;
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( mixed $value ): mixed {
		return $value;
	}
}

if ( ! function_exists( 'home_url' ) ) {
	function home_url( string $path = '' ): string {
		return rtrim( WpStubs::$home, '/' ) . '/' . ltrim( $path, '/' );
	}
}

if ( ! function_exists( 'add_query_arg' ) ) {
	/**
	 * @param array<string, int|string> $args
	 */
	function add_query_arg( array $args, string $url ): string {
		$separator = str_contains( $url, '?' ) ? '&' : '?';

		$pairs = array();
		foreach ( $args as $key => $value ) {
			$pairs[] = rawurlencode( (string) $key ) . '=' . rawurlencode( (string) $value );
		}

		return $url . $separator . implode( '&', $pairs );
	}
}

if ( ! function_exists( 'add_action' ) ) {
	/**
	 * @param callable $callback
	 */
	function add_action( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
		WpStubs::$actions[]                    = $hook;
		WpStubs::$action_callbacks[ $hook ][]  = $callback;
		WpStubs::$action_priorities[ $hook ][] = $priority;

		return true;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	/**
	 * WordPress registers actions and filters in the same table; the stubs
	 * keep them apart so a test can fire one without running the other.
	 *
	 * @param callable $callback
	 */
	function add_filter( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
		WpStubs::$filters[]                    = $hook;
		WpStubs::$filter_callbacks[ $hook ][]  = $callback;
		WpStubs::$filter_priorities[ $hook ][] = $priority;

		return true;
	}
}

if ( ! function_exists( 'do_action' ) ) {
	/**
	 * Fire registered action callbacks the way WordPress does.
	 *
	 * @param string $hook Hook name.
	 * @param mixed  ...$args Arguments passed to each callback.
	 */
	function do_action( string $hook, mixed ...$args ): void {
		WpStubs::fire_action( $hook, ...$args );
	}
}

// --- Block theme bootstrap: what the two functions.php files and the patterns call ---

if ( ! function_exists( 'get_template' ) ) {
	function get_template(): string {
		return WpStubs::$template;
	}
}

if ( ! function_exists( 'get_template_directory' ) ) {
	/**
	 * Always the PARENT theme directory, even when the child is active -
	 * WordPress resolves template lookups against the template, not the
	 * stylesheet. The child's functions.php depends on that: it reaches for
	 * get_template_directory() . '/inc/ThemeMetadata.php', which only exists
	 * in the parent.
	 */
	function get_template_directory(): string {
		return WpStubs::$template_directory;
	}
}

if ( ! function_exists( 'get_template_directory_uri' ) ) {
	function get_template_directory_uri(): string {
		return WpStubs::$template_directory_uri;
	}
}

if ( ! function_exists( 'get_stylesheet_uri' ) ) {
	function get_stylesheet_uri(): string {
		return WpStubs::$stylesheet_uri;
	}
}

if ( ! function_exists( 'load_theme_textdomain' ) ) {
	function load_theme_textdomain( string $domain, string|false $path = false ): bool {
		WpStubs::$textdomain_loads[] = array( $domain, $path );

		return true;
	}
}

if ( ! function_exists( 'add_theme_support' ) ) {
	function add_theme_support( string $feature, mixed ...$args ): bool {
		WpStubs::$theme_supports[] = $feature;

		return true;
	}
}

if ( ! function_exists( 'add_image_size' ) ) {
	function add_image_size( string $name, int $width = 0, int $height = 0, bool $crop = false ): void {
		WpStubs::$image_sizes[] = array(
			'name'   => $name,
			'width'  => $width,
			'height' => $height,
			'crop'   => $crop,
		);
	}
}

if ( ! function_exists( 'wp_script_add_data' ) ) {
	function wp_script_add_data( string $handle, string $key, mixed $value ): bool {
		WpStubs::$script_data[] = array( $handle, $key, $value );

		return true;
	}
}

if ( ! function_exists( 'wp_enqueue_style' ) ) {
	function wp_enqueue_style(
		string $handle,
		string $src = '',
		array $deps = array(),
		string|false $ver = false,
		string $media = 'all'
	): void {
		WpStubs::$enqueued_styles[] = array(
			'handle' => $handle,
			'src'    => $src,
			'deps'   => array_values( $deps ),
			'ver'    => $ver,
			'media'  => $media,
		);
	}
}

if ( ! function_exists( 'wp_dequeue_style' ) ) {
	function wp_dequeue_style( string $handle ): bool {
		WpStubs::$dequeued_styles[] = $handle;

		return true;
	}
}

if ( ! function_exists( 'wp_get_theme' ) ) {
	/**
	 * Returns the theme WordPress would resolve for the given slug: the
	 * stylesheet (child) when no slug is passed, the named theme otherwise.
	 *
	 * @param string $stylesheet Slug, or '' for the active stylesheet theme.
	 * @param string $theme_root Unused; the double has one root.
	 *
	 * @return \WP_Theme
	 */
	function wp_get_theme( string $stylesheet = '', string $theme_root = '' ): \WP_Theme {
		return new \WP_Theme( '' === $stylesheet ? WpStubs::$stylesheet : $stylesheet );
	}
}

if ( ! class_exists( 'WP_Theme' ) ) {
	/**
	 * Only what the theme bootstrap reads: the Version header.
	 *
	 * Deliberately UNTYPED like php-stubs/wordpress-stubs, so the double adds
	 * no native types the real class does not have.
	 */
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound, Universal.Files.SeparateFunctionsFromOO.Mixed -- test double for the global WP_Theme class, declared beside the wp_get_theme() double that constructs it; splitting them would separate the factory from its return type.
	class WP_Theme {

		/** @var string Slug this instance was resolved for. */
		private string $slug;

		/**
		 * @param string $slug Theme slug.
		 */
		public function __construct( string $slug ) {
			$this->slug = $slug;
		}

		/**
		 * @param string $header Header name, e.g. 'Version'.
		 * @param bool   $markup Unused.
		 * @param bool   $translate Unused.
		 *
		 * @return string
		 */
		public function get( $header, $markup = true, $translate = true ) {
			if ( 'Version' !== $header ) {
				return '';
			}

			return WpStubs::$theme_versions[ $this->slug ] ?? '';
		}
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	/**
	 * Records the call, then escapes exactly as the real function does.
	 *
	 * Recording matters more than the escaping here: which translator a pattern
	 * reached for is the AGENTS.md section 7 contract, and the stub's return
	 * value on its own would only prove the stub.
	 *
	 * @param string $text   Source string.
	 * @param string $domain Text domain.
	 *
	 * @return string
	 */
	function esc_html__( string $text, string $domain = 'default' ): string {
		WpStubs::$i18n_calls[] = array( 'esc_html__', $text, $domain );

		return htmlspecialchars( $text, ENT_QUOTES );
	}
}

if ( ! function_exists( 'esc_attr__' ) ) {
	/**
	 * @param string $text   Source string.
	 * @param string $domain Text domain.
	 *
	 * @return string
	 */
	function esc_attr__( string $text, string $domain = 'default' ): string {
		WpStubs::$i18n_calls[] = array( 'esc_attr__', $text, $domain );

		return htmlspecialchars( $text, ENT_QUOTES );
	}
}

if ( ! function_exists( 'wp_safe_redirect' ) ) {
	/**
	 * Records the URL, then throws instead of exiting - see SimulatedExit.
	 *
	 * @return bool Never reached; the throw stands in for `exit`.
	 *
	 * @throws SimulatedExit Always.
	 */
	function wp_safe_redirect( string $location, int $status = 302 ): bool {
		WpStubs::$redirects[] = $location;

		throw new SimulatedExit( $location );
	}
}

if ( ! function_exists( 'wc_get_checkout_url' ) ) {
	function wc_get_checkout_url(): string {
		return WpStubs::$checkout;
	}
}

if ( ! function_exists( 'get_woocommerce_currency' ) ) {
	/**
	 * Store currency code, mirroring WooCommerce's own function so the theme's
	 * price-format branch can be exercised offline. Defaults to IRR, the
	 * currency this store is configured with.
	 */
	function get_woocommerce_currency(): string {
		return WpStubs::$woocommerce_currency;
	}
}

if ( ! function_exists( 'wc_add_notice' ) ) {
	function wc_add_notice( string $message, string $type = 'success' ): void {
		WpStubs::$notices[] = $type . '|' . $message;
	}
}

if ( ! function_exists( 'wc_get_order' ) ) {
	/**
	 * @return \WC_Order|false
	 */
	function wc_get_order( int $order_id ): \WC_Order|false {
		return WpStubs::$orders[ $order_id ] ?? false;
	}
}

// --- H-02 audit sink: what WcAuditLogger hands to WooCommerce ---------------
//
// Declaring this flips ZibalGateway's default logger from NullAuditLogger to
// WcAuditLogger, which is what a real store gets because WooCommerce is always
// present there. It also means the guard at the top of WcAuditLogger::log() can
// never be false in this process - that branch is unreachable and is recorded
// as a coverage ceiling in docs/RELEASE-GATES.md rather than deleted: removing
// a guard from a payment-audit class to raise a number is not a fix.

if ( ! function_exists( 'wc_get_logger' ) ) {
	/**
	 * WooCommerce returns one shared logger; the double returns a recording one.
	 *
	 * @return \WC_Logger
	 */
	function wc_get_logger(): \WC_Logger {
		return new \WC_Logger();
	}
}

if ( ! class_exists( 'WC_Logger' ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound, Universal.Files.SeparateFunctionsFromOO.Mixed -- test double living beside the global function doubles it is returned from; splitting it would separate wc_get_logger() from the class it hands back.
	class WC_Logger {

		/**
		 * Record one line so a test can assert on WcAuditLogger's arguments.
		 *
		 * Deliberately UNTYPED, matching php-stubs/woocommerce-stubs, so the
		 * double adds no native types the real class does not have.
		 *
		 * @param string               $level
		 * @param string               $message
		 * @param array<string, mixed> $context
		 * @return void
		 */
		public function log( $level, $message, $context = array() ): void {
			WpStubs::$logger_calls[] = array( $level, $message, $context );
		}
	}
}

// --- M-01 rate limiting, M-02 option sanitization --------------------------

if ( ! function_exists( 'wp_get_environment_type' ) ) {
	/**
	 * Stub for wp_get_environment_type(); the value comes from
	 * WpStubs::$environment_type (see the note there on its default).
	 */
	function wp_get_environment_type(): string {
		return WpStubs::$environment_type;
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	/**
	 * Deliberately narrower than WordPress' own implementation: it strips
	 * markup and collapses whitespace runs to a single space, then trims.
	 * wp-includes/formatting.php does considerably more (invalid UTF-8,
	 * percent-encoded octets, octet stripping).
	 *
	 * Used by M-01 for the rate limit key and by M-02 for the merchant
	 * option, so both halves of that behaviour are reproduced here.
	 *
	 * Nothing in this repository may assert that WordPress sanitisation
	 * happened - only that the gateway passed its input through the
	 * function WordPress provides. A test asserting the OUTPUT of this
	 * stub is asserting the stub, not WordPress.
	 *
	 * @param string $str
	 *
	 * @return string
	 */
	function sanitize_text_field( string $str ): string {
		$stripped  = preg_replace( '/<[^>]*>/', '', $str );
		$collapsed = preg_replace( '/[\r\n\t ]+/', ' ', null === $stripped ? $str : $stripped );

		return trim( null === $collapsed ? $str : $collapsed );
	}
}

if ( ! function_exists( 'set_transient' ) ) {
	/**
	 * Stores into WpStubs::$transients with a real expiry, so a test can prove
	 * a window both resets on elapsed time AND survives while it has not
	 * elapsed. A plain array without expiry would prove neither.
	 *
	 * @param string $transient
	 * @param mixed  $value
	 * @param int    $expiration Seconds; 0 = never expires.
	 *
	 * @return bool
	 */
	function set_transient( string $transient, mixed $value, int $expiration = 0 ): bool {
		WpStubs::$transients[ $transient ] = array(
			'value'   => $value,
			'expires' => $expiration > 0 ? time() + $expiration : 0,
		);

		return true;
	}
}

if ( ! function_exists( 'get_transient' ) ) {
	/**
	 * Returns false for a missing OR expired transient, matching WordPress.
	 *
	 * @param string $transient
	 *
	 * @return mixed
	 */
	function get_transient( string $transient ): mixed {
		$entry = WpStubs::$transients[ $transient ] ?? null;

		if ( null === $entry ) {
			return false;
		}

		if ( $entry['expires'] > 0 && $entry['expires'] <= time() ) {
			unset( WpStubs::$transients[ $transient ] );

			return false;
		}

		return $entry['value'];
	}
}

/**
 * Concrete test double for WooCommerce's abstract WC_Payment_Gateway.
 *
 * Property and method signatures are deliberately UNTYPED to match
 * php-stubs/woocommerce-stubs, so PHPStan does not report the child as adding
 * native types the parent does not have.
 */
if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound, Universal.Files.SeparateFunctionsFromOO.Mixed -- this file IS the WordPress runtime stand-in: the global function doubles and the conditional WooCommerce class doubles are loaded together, once, by tests/bootstrap.php. Splitting them would move the class_exists() guard, which only makes sense beside the functions it stands in for, into a file of its own.
	abstract class WC_Settings_API {

		/** @var array<string, array<string, mixed>> */
		public $form_fields = array();

		/** @var array<string, mixed> */
		public $settings = array();

		/**
		 * @param string $key
		 * @param mixed  $empty_value
		 * @return mixed
		 */
		public function get_option( $key, $empty_value = null ) {
			if ( array_key_exists( (string) $key, $this->settings ) ) {
				return $this->settings[ (string) $key ];
			}

			return $empty_value;
		}
	}

	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound -- test double.
	class WC_Payment_Gateway extends WC_Settings_API {

		/** @var string */
		public $id = '';

		/** @var string */
		public $method_title = '';

		/** @var string */
		public $method_description = '';

		/** @var bool */
		public $has_fields = false;

		/** @var string */
		public $title = '';

		/** @var string */
		public $description = '';

		/** @var string */
		public $enabled = 'no';

		/**
		 * Mirrors the first check of WooCommerce's own is_available():
		 * the gateway's `enabled` setting must be 'yes'.
		 *
		 * @return bool
		 */
		public function is_available() {
			return 'yes' === $this->enabled;
		}

		public function init_form_fields(): void {
		}

		public function init_settings(): void {
			$settings = array();
			foreach ( $this->form_fields as $key => $field ) {
				if ( isset( $field['default'] ) ) {
					$settings[ $key ] = $field['default'];
				}
			}

			$this->settings = array_merge( $settings, WpStubs::$option_overrides );
			$this->enabled  = ( $this->settings['enabled'] ?? 'no' ) === 'yes' ? 'yes' : 'no';
		}

		public function process_admin_options(): bool {
			return true;
		}
	}
}

/**
 * Test double for WC_Order.
 *
 * The constructor matches WooCommerce's (0-1 argument) and data is set through
 * the same setters WooCommerce exposes, so PHPStan - which resolves WC_Order
 * from woocommerce-stubs - accepts every call site.
 *
 * get_checkout_order_received_url() reproduces what was read from official
 * WooCommerce source (plugins/woocommerce/includes/class-wc-order.php):
 *
 *     $order_received_url = wc_get_endpoint_url( 'order-received', $this->get_id(), wc_get_checkout_url() );
 *     $order_received_url = add_query_arg( 'key', $this->get_order_key(), $order_received_url );
 *
 * The `key` is the point of H-01: WC_Shortcode_Checkout::order_received()
 * only renders the order when hash_equals( get_order_key(), $_GET['key'] ),
 * so a redirect carrying it discloses the order.
 */
if ( ! class_exists( 'WC_Order' ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound -- test double.
	class WC_Order {

		/** @var array<string, mixed> */
		public $meta = array();

		/** @var list<string> Status transitions recorded by update_status()/payment_complete(). */
		public $status_log = array();

		/** @var int */
		public $id = 0;

		/** @var string WooCommerce status slug. */
		private $status = 'pending';

		/** @var string */
		private $total = '0';

		/** @var string */
		private $currency = 'IRR';

		/** @var string */
		private $billing_phone = '';

		/** @var string */
		private $order_key = 'wc_order_testkey';

		/** @var string */
		private $transaction_id = '';

		/**
		 * @param int|\WC_Order|null $order Order id (WooCommerce also accepts an
		 *                                  order object or null; only the id form
		 *                                  is used by these tests).
		 */
		public function __construct( $order = 0 ) {
			$this->id = is_int( $order ) ? $order : 0;
		}

		// ---- data setters (WooCommerce API) --------------------------------

		/**
		 * @param string|float $value
		 * @param string       $context
		 */
		public function set_total( $value = '', $context = 'edit' ): void {
			$this->total = (string) $value;
		}

		/**
		 * @param string $currency
		 */
		public function set_currency( $currency ): void {
			$this->currency = (string) $currency;
		}

		/**
		 * @param string $phone
		 */
		public function set_billing_phone( $phone ): void {
			$this->billing_phone = (string) $phone;
		}

		/**
		 * @param string $key
		 */
		public function set_order_key( $key ): void {
			$this->order_key = (string) $key;
		}

		/**
		 * Mirrors WooCommerce: only these statuses count as paid.
		 *
		 * @param string $new_status
		 * @param string $note
		 * @param bool   $manual
		 */
		public function set_status( $new_status, $note = '', $manual = false ): void {
			$this->status = (string) $new_status;
		}

		// ---- data getters (WooCommerce API) --------------------------------

		/**
		 * @return string
		 */
		public function get_total() {
			return $this->total;
		}

		/**
		 * @return string
		 */
		public function get_currency() {
			return $this->currency;
		}

		/**
		 * @return string
		 */
		public function get_status() {
			return $this->status;
		}

		/**
		 * @return bool
		 */
		public function is_paid() {
			return in_array( $this->status, array( 'processing', 'completed' ), true );
		}

		/**
		 * @return string
		 */
		public function get_billing_phone() {
			return $this->billing_phone;
		}

		/**
		 * @return string
		 */
		public function get_order_key() {
			return $this->order_key;
		}

		/**
		 * @param string $key
		 * @param bool   $single
		 * @return mixed
		 */
		public function get_meta( $key, $single = true ) {
			return $this->meta[ (string) $key ] ?? '';
		}

		/**
		 * @param string $key
		 * @param mixed  $value
		 */
		public function update_meta_data( $key, $value ): void {
			$this->meta[ (string) $key ] = $value;
		}

		public function save(): void {
			// WooCommerce only persists meta when save() is called, so record
			// the request: a test must be able to tell an adapter that persists
			// from one that writes meta and silently drops it.
			WpStubs::$saves[] = $this->id;
		}

		/**
		 * @param string $transaction_id
		 * @return bool
		 */
		public function payment_complete( $transaction_id = '' ) {
			$this->status         = 'completed';
			$this->transaction_id = (string) $transaction_id;
			$this->status_log[]   = 'payment_complete:' . $transaction_id;

			return true;
		}

		/**
		 * @return string
		 */
		public function get_transaction_id() {
			return $this->transaction_id;
		}

		/**
		 * @param string $new_status
		 * @param string $note
		 * @param bool   $manual
		 * @return bool
		 */
		public function update_status( $new_status, $note = '', $manual = false ) {
			$this->status            = (string) $new_status;
			$this->status_log[]      = 'update_status:' . $new_status;
			WpStubs::$status_notes[] = (string) $note;

			return true;
		}

		/**
		 * @return string
		 */
		public function get_checkout_order_received_url() {
			return 'https://store.test/checkout/order-received/' . $this->id . '/?key=' . rawurlencode( $this->order_key );
		}
	}
}

/**
 * Return a synthetic plugin asset URL for the Blocks registration test.
 *
 * @param string $path Asset path.
 * @param string $plugin Plugin entrypoint.
 * @return string
 */
function plugins_url( $path = '', $plugin = '' ) {
	return 'https://example.test/plugins/' . basename( dirname( $plugin ) ) . '/' . $path;
}

/**
 * Capture WordPress script registrations without enqueuing assets.
 *
 * @param string               $handle Script handle.
 * @param string|false         $src Script URL.
 * @param string[]             $deps Dependency handles.
 * @param string|bool|null      $ver Cache version.
 * @param array<string, mixed>|bool $args Script options.
 * @return bool
 */
function wp_register_script( $handle, $src, $deps = array(), $ver = false, $args = array() ) {
	WpStubs::$registered_scripts[ $handle ] = array( $src, $deps, $ver, $args );
	return true;
}

if ( ! function_exists( 'wp_enqueue_script' ) ) {
	function wp_enqueue_script( string $handle, string $src = '', array $deps = array(), string|false $ver = false, array|bool $args = array() ): void {
		WpStubs::$registered_scripts[ $handle ] = array( $src, $deps, $ver, $args );
	}
}

/**
 * Remove HTML from a payment description.
 *
 * @param string $text Input text.
 * @param bool   $remove_breaks Whether to collapse whitespace.
 * @return string
 */
function wp_strip_all_tags( $text, $remove_breaks = false ) {
	$text = strip_tags( $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- This is the test double for wp_strip_all_tags().
	return trim( $remove_breaks ? (string) preg_replace( '/[\r\n\t ]+/', ' ', $text ) : $text );
}

/**
 * WooCommerce facade used by the Blocks registry hook.
 *
 * @return object
 */
function WC() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid -- Mirrors WooCommerce's WC() function.
	return new class() {
		public function payment_gateways() {
			return new class() {
				public function payment_gateways() {
					return WpStubs::$gateways;
				}
			};
		}
	};
}

// ---------------------------------------------------------------------------
// Query-context stubs for the theme SEO head (bamero_seo_head). Defaults
// describe the front page; tests flip the WpStubs flags explicitly.
// ---------------------------------------------------------------------------

if ( ! function_exists( 'is_front_page' ) ) {
	function is_front_page(): bool {
		return WpStubs::$is_front_page;
	}
}

if ( ! function_exists( 'is_singular' ) ) {
	function is_singular(): bool {
		return WpStubs::$is_singular;
	}
}

if ( ! function_exists( 'is_product' ) ) {
	function is_product(): bool {
		return WpStubs::$is_product;
	}
}

if ( ! function_exists( 'is_tax' ) ) {
	function is_tax(): bool {
		return WpStubs::$is_tax;
	}
}

if ( ! function_exists( 'is_category' ) ) {
	function is_category(): bool {
		return false;
	}
}

if ( ! function_exists( 'is_tag' ) ) {
	function is_tag(): bool {
		return false;
	}
}

if ( ! function_exists( 'get_the_excerpt' ) ) {
	function get_the_excerpt(): string {
		return WpStubs::$excerpt;
	}
}

if ( ! function_exists( 'term_description' ) ) {
	function term_description(): string {
		return WpStubs::$term_description_text;
	}
}

if ( ! function_exists( 'get_the_ID' ) ) {
	function get_the_ID(): int { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid -- Mirrors core get_the_ID().
		return 1;
	}
}

if ( ! function_exists( 'wc_get_product' ) ) {
	function wc_get_product( $product_id = false ) {
		return new class() {
			public function get_short_description(): string {
				return WpStubs::$product_short_description;
			}
		};
	}
}

if ( ! function_exists( 'get_bloginfo' ) ) {
	function get_bloginfo( string $show = '' ): string {
		return WpStubs::$blog_name;
	}
}

if ( ! function_exists( 'wp_get_document_title' ) ) {
	function wp_get_document_title(): string {
		return WpStubs::$document_title;
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( string $url ): string {
		return trim( $url );
	}
}

if ( ! function_exists( 'get_permalink' ) ) {
	function get_permalink( $post_id = 0 ): string {
		return WpStubs::$current_url;
	}
}

if ( ! function_exists( 'is_shop' ) ) {
	function is_shop(): bool {
		return WpStubs::$is_shop;
	}
}

if ( ! function_exists( 'wc_get_page_permalink' ) ) {
	function wc_get_page_permalink( string $page ): string {
		WpStubs::$wc_page_permalink_requests[] = $page;
		return WpStubs::$shop_permalink;
	}
}

if ( ! function_exists( 'get_query_var' ) ) {
	function get_query_var( string $query_var_name, mixed $fallback_value = '' ): mixed {
		return WpStubs::$query_vars[ $query_var_name ] ?? $fallback_value;
	}
}

if ( ! function_exists( 'get_pagenum_link' ) ) {
	function get_pagenum_link( int $pagenum = 1, bool $escape = true ): string {
		WpStubs::$pagenum_link_requests[] = $pagenum;
		return WpStubs::$pagenum_link;
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $value, int $flags = 0, int $depth = 512 ): string {
		return (string) json_encode( $value, $flags, $depth );
	}
}

if ( ! function_exists( 'is_user_logged_in' ) ) {
	function is_user_logged_in(): bool {
		return WpStubs::$logged_in;
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( string $capability, mixed ...$args ): bool {
		WpStubs::$capability_checks[] = array( $capability, $args );
		if ( 'edit_users' === $capability ) {
			return WpStubs::$can_edit_users;
		}

		return 'edit_post' === $capability && WpStubs::$can_edit_posts;
	}
}

if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( int $post_id, string $key = '', bool $single = false ): mixed {
		$value = WpStubs::$post_meta[ $post_id ][ $key ] ?? '';
		return $single ? $value : array( $value );
	}
}

if ( ! function_exists( 'wc_get_price_to_display' ) ) {
	function wc_get_price_to_display( object $product, array $args = array() ): float {
		return (float) $product->get_price();
	}
}

if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( int $post_id, string $key, mixed $value ): bool {
		WpStubs::$post_meta[ $post_id ][ $key ] = $value;
		return true;
	}
}


if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'get_the_post_thumbnail_url' ) ) {
	function get_the_post_thumbnail_url( $post = null, $size = 'post-thumbnail' ) {
		return '';
	}
}

// ---------------------------------------------------------------------------
// Theme storefront helpers: shortcode registration, product categories, price
// formatting and WP_Term/WP_Error doubles for functions.php.
// ---------------------------------------------------------------------------

if ( ! function_exists( 'add_shortcode' ) ) {
	/**
	 * @param callable $callback
	 */
	function add_shortcode( string $tag, callable $callback ): bool {
		WpStubs::$shortcodes[ $tag ] = $callback;

		return true;
	}
}

if ( ! function_exists( 'taxonomy_exists' ) ) {
	function taxonomy_exists( string $taxonomy ): bool {
		return in_array( $taxonomy, WpStubs::$taxonomies, true );
	}
}

if ( ! function_exists( 'get_terms' ) ) {
	/**
	 * @param array<string, mixed> $args
	 * @return array<int, mixed>|\WP_Error
	 */
	function get_terms( array $args = array() ): array|\WP_Error {
		if ( null !== WpStubs::$terms_error ) {
			return WpStubs::$terms_error;
		}

		return WpStubs::$terms;
	}
}

if ( ! function_exists( 'get_term_link' ) ) {
	/**
	 * @param \WP_Term|int|string $term
	 * @return string|\WP_Error
	 */
	function get_term_link( $term ): string|\WP_Error {
		$id = $term instanceof \WP_Term ? (int) $term->term_id : (int) $term;

		if ( ! isset( WpStubs::$term_links[ $id ] ) ) {
			return new \WP_Error( 'missing_term_link', 'No term link registered for the double.' );
		}

		return WpStubs::$term_links[ $id ];
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( mixed $thing ): bool {
		return $thing instanceof \WP_Error;
	}
}

if ( ! function_exists( 'maybe_serialize' ) ) {
	function maybe_serialize( mixed $data ): string {
		if ( is_array( $data ) || is_object( $data ) ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Test helper mirrors WordPress maybe_serialize() for the conditional option delete double.
			return serialize( $data );
		}

		return (string) $data;
	}
}

if ( ! class_exists( 'wpdb' ) ) {
	/**
	 * Create a WordPress request-global database double.
	 */
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound, Universal.Files.SeparateFunctionsFromOO.Mixed, PEAR.NamingConventions.ValidClassName.StartWithCapital -- Minimal test double named wpdb (the real WordPress global class name) recording only the conditional option delete WooOrderGatewayAdapter issues.
	class wpdb {

		/** @var string Options table name used in prepared queries. */
		public string $options = 'wp_options';

		/**
		 * Mirror wpdb::prepare() for the %s placeholders the plugin uses.
		 */
		public function prepare( string $query, mixed ...$args ): string {
			$index = 0;

			return (string) preg_replace_callback(
				'/%s/',
				static function () use ( &$index, $args ): string {
					$value = (string) ( $args[ $index ] ?? '' );
					++$index;

					return "'" . addslashes( $value ) . "'";
				},
				$query
			);
		}

		/**
		 * Execute the only direct query in the plugin: conditional option delete.
		 *
		 * Refuses anything else loudly so a future SQL statement cannot pass
		 * against an over-permissive test double.
		 */
		public function query( string $query ): int {
			$pattern = '/^\s*DELETE FROM\s+wp_options\s+WHERE option_name\s*=\s*\'((?:[^\'\\\\]|\\\\.)*)\'\s+AND option_value\s*=\s*\'((?:[^\'\\\\]|\\\\.)*)\'\s*;?\s*$/s';

			if ( 1 === preg_match( $pattern, $query, $matches ) ) {
				$name    = stripslashes( $matches[1] );
				$encoded = stripslashes( $matches[2] );

				if ( array_key_exists( $name, WpStubs::$options ) && maybe_serialize( WpStubs::$options[ $name ] ) === $encoded ) {
					unset( WpStubs::$options[ $name ] );

					return 1;
				}

				return 0;
			}

			throw new \RuntimeException( 'Unsupported wpdb query in test double: ' . $query );
		}
	}
}

if ( ! isset( $GLOBALS['wpdb'] ) ) {
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Test bootstrap installs the minimal wpdb double the plugin's option lock reads via global $wpdb.
	$GLOBALS['wpdb'] = new wpdb();
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( string $option, mixed $default_value = false ): mixed {
		return array_key_exists( $option, WpStubs::$options ) ? WpStubs::$options[ $option ] : $default_value;
	}
}

if ( ! function_exists( 'add_option' ) ) {
	function add_option( string $option, mixed $value = '', string $deprecated = '', string|bool $autoload = 'yes' ): bool {
		if ( array_key_exists( $option, WpStubs::$options ) ) {
			return false;
		}

		WpStubs::$options[ $option ] = $value;

		return true;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	function update_option( string $option, mixed $value, string|bool|null $autoload = null ): bool {
		WpStubs::$options[ $option ] = $value;

		return true;
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( string $option ): bool {
		if ( ! array_key_exists( $option, WpStubs::$options ) ) {
			return false;
		}

		unset( WpStubs::$options[ $option ] );

		return true;
	}
}

if ( ! function_exists( 'wc_price' ) ) {
	/**
	 * Minimal WooCommerce price formatter for unit tests: the real function
	 * applies the currency symbol and price format filters registered by the
	 * theme (verified live), so the double only needs deterministic HTML.
	 *
	 * @param float|string        $price
	 * @param array<string,mixed> $args
	 */
	function wc_price( $price, $args = array() ): string {
		return '<span class="woocommerce-Price-amount amount">' . number_format( (float) $price, 0, '.', ',' ) . '&nbsp;<span class="woocommerce-Price-currencySymbol">ریال</span></span>';
	}
}

if ( ! function_exists( 'woocommerce_wp_text_input' ) ) {
	/**
	 * Record a WooCommerce product text field definition.
	 *
	 * @param array<string, mixed> $field Field definition.
	 */
	function woocommerce_wp_text_input( array $field ): void {
		WpStubs::$woocommerce_text_inputs[] = $field;
	}
}

if ( ! function_exists( 'woocommerce_wp_select' ) ) {
	/**
	 * Record a WooCommerce product select field definition.
	 *
	 * @param array<string, mixed> $field Field definition.
	 */
	function woocommerce_wp_select( array $field ): void {
		WpStubs::$woocommerce_selects[] = $field;
	}
}

if ( ! function_exists( 'wc_clean' ) ) {
	/**
	 * Clean variables using sanitize_text_field, recursively for arrays.
	 *
	 * Mirrors WooCommerce's wc_clean() for the scalar/array inputs used here.
	 *
	 * @param mixed $value Data to sanitize.
	 * @return mixed
	 */
	function wc_clean( mixed $value ): mixed {
		if ( is_array( $value ) ) {
			return array_map( 'wc_clean', $value );
		}

		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : $value;
	}
}

if ( ! function_exists( 'wc_format_decimal' ) ) {
	/**
	 * Format a decimal string the way WooCommerce does for the default locale.
	 *
	 * @param mixed $number Number to format.
	 * @return string
	 */
	function wc_format_decimal( mixed $number ): string {
		$number = $number ?? '';
		if ( '' === $number ) {
			return '';
		}

		if ( ! is_float( $number ) ) {
			$formatted = preg_replace( '/\.(?![^.]+$)|[^0-9.-]/', '', (string) wc_clean( $number ) );
			$number    = is_string( $formatted ) ? $formatted : '';
		}

		return (string) $number;
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound, Universal.Files.SeparateFunctionsFromOO.Mixed -- test double for the WordPress class returned by get_terms()/get_term_link().
	class WP_Error {

		/** @var string */
		private string $code;

		/** @var string */
		private string $message;

		public function __construct( string $code = '', string $message = '' ) {
			$this->code    = $code;
			$this->message = $message;
		}

		public function get_error_code(): string {
			return $this->code;
		}

		public function get_error_message(): string {
			return $this->message;
		}
	}
}

if ( ! class_exists( 'WP_Term' ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound, Universal.Files.SeparateFunctionsFromOO.Mixed -- test double for the WordPress term object consumed by bamero_categories_shortcode().
	class WP_Term {

		/** @var int */
		public $term_id = 0;

		/** @var string */
		public $name = '';

		/** @var string */
		public $slug = '';

		/** @var string */
		public $taxonomy = '';

		/** @var int */
		public $count = 0;

		/**
		 * Mirrors WP_Term::__construct($term) for terms read back from the DB.
		 *
		 * @param object|null $term Raw term row.
		 */
		public function __construct( ?object $term = null ) {
			if ( null === $term ) {
				return;
			}

			$this->term_id  = (int) ( $term->term_id ?? 0 );
			$this->name     = (string) ( $term->name ?? '' );
			$this->slug     = (string) ( $term->slug ?? '' );
			$this->taxonomy = (string) ( $term->taxonomy ?? '' );
			$this->count    = (int) ( $term->count ?? 0 );
		}
	}
}

if ( ! class_exists( 'WC_Product_Variable' ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound, Universal.Files.SeparateFunctionsFromOO.Mixed -- test double for the WooCommerce variable product checked by bamero_variable_price_range_html().
	class WC_Product_Variable {

		/**
		 * @param string $min_or_max
		 * @param bool   $for_display
		 */
		public function get_variation_price( $min_or_max = 'min', $for_display = false ) {
			return WpStubs::$variation_price_range[ 'min' === $min_or_max ? 'min' : 'max' ] ?? '';
		}
	}
}

// ---------------------------------------------------------------------------
// Customer SMS OTP authentication doubles (bamero-auth plugin).
// These record effects only; they are not a WordPress authentication runtime.
// ---------------------------------------------------------------------------

if ( ! class_exists( 'WP_User' ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound, Universal.Files.SeparateFunctionsFromOO.Mixed -- Test double for the WordPress user object consumed by bamero-auth.
	class WP_User {

		/** @var int */
		public int $ID = 0;

		/** @var string */
		public string $user_login = '';

		/** @var string */
		public string $user_email = '';

		/** @var list<string> */
		public array $roles = array();

		/**
		 * @param int          $id    User ID.
		 * @param string       $login Login.
		 * @param string       $email Email.
		 * @param list<string> $roles Roles.
		 */
		public function __construct( int $id = 0, string $login = '', string $email = '', array $roles = array() ) {
			$this->ID         = $id;
			$this->user_login = $login;
			$this->user_email = $email;
			$this->roles      = $roles;
		}

		/**
		 * @param string $capability Capability name.
		 * @return bool
		 */
		public function has_cap( $capability ): bool {
			WpStubs::$user_can_checks[] = array( (string) $capability, (string) $this->ID );

			return WpStubs::role_has_cap( $this->roles, (string) $capability );
		}

		/**
		 * @param string $key Property name.
		 * @return mixed
		 */
		public function get( $key ): mixed {
			if ( 'ID' === $key ) {
				return $this->ID;
			}
			if ( 'user_login' === $key ) {
				return $this->user_login;
			}
			if ( 'user_email' === $key ) {
				return $this->user_email;
			}
			if ( 'roles' === $key ) {
				return $this->roles;
			}

			return '';
		}

		public function exists(): bool {
			return $this->ID > 0;
		}
	}
}

if ( ! class_exists( 'WP_Role' ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound, Universal.Files.SeparateFunctionsFromOO.Mixed -- Minimal role double returned by get_role().
	class WP_Role {

		/** @var string */
		public string $name;

		/**
		 * @param string $name Role name.
		 */
		public function __construct( string $name ) {
			$this->name = $name;
		}
	}
}

if ( ! function_exists( 'wp_salt' ) ) {
	function wp_salt( string $scheme = 'auth' ): string {
		return WpStubs::$salt . '|' . $scheme;
	}
}

if ( ! function_exists( 'wp_create_nonce' ) ) {
	function wp_create_nonce( string|int $action = -1 ): string {
		return substr( hash_hmac( 'sha256', (string) $action, WpStubs::$salt ), 0, 10 );
	}
}

if ( ! function_exists( 'wp_verify_nonce' ) ) {
	function wp_verify_nonce( string $nonce, string|int $action = -1 ): int|false {
		return hash_equals( wp_create_nonce( $action ), $nonce ) ? 1 : false;
	}
}

if ( ! function_exists( 'wp_nonce_field' ) ) {
	function wp_nonce_field( string|int $action = -1, string $name = '_wpnonce', bool $referer = true, bool $display = true ): string {
		$field = sprintf(
			'<input type="hidden" name="%s" value="%s" />',
			htmlspecialchars( $name, ENT_QUOTES, 'UTF-8' ),
			htmlspecialchars( wp_create_nonce( $action ), ENT_QUOTES, 'UTF-8' )
		);
		if ( $display ) {
			echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped immediately above in this test double.
		}

		return $field;
	}
}

if ( ! function_exists( 'get_user_by' ) ) {
	function get_user_by( string $field, int|string $value ): \WP_User|false {
		if ( 'id' === strtolower( $field ) ) {
			return WpStubs::$users[ (int) $value ] ?? false;
		}
		foreach ( WpStubs::$users as $user ) {
			if ( 'login' === $field && $user->user_login === (string) $value ) {
				return $user;
			}
			if ( 'email' === $field && $user->user_email === (string) $value ) {
				return $user;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'get_users' ) ) {
	/**
	 * @param array<string, mixed> $args Query arguments.
	 * @return list<\WP_User>
	 */
	function get_users( array $args = array() ): array {
		$users = array_values( WpStubs::$users );

		if ( isset( $args['meta_key'] ) ) {
			$key     = (string) $args['meta_key'];
			$value   = isset( $args['meta_value'] ) ? (string) $args['meta_value'] : null;
			$compare = isset( $args['meta_compare'] ) ? (string) $args['meta_compare'] : '=';

			$users = array_values(
				array_filter(
					$users,
					static function ( \WP_User $user ) use ( $key, $value, $compare ): bool {
						$meta = WpStubs::$user_meta[ $user->ID ] ?? array();
						if ( 'EXISTS' === strtoupper( $compare ) ) {
							return array_key_exists( $key, $meta ) && '' !== $meta[ $key ];
						}

						return array_key_exists( $key, $meta ) && (string) $meta[ $key ] === $value;
					}
				)
			);
		}

		if ( isset( $args['role'] ) ) {
			$role  = (string) $args['role'];
			$users = array_values(
				array_filter(
					$users,
					static fn ( \WP_User $user ): bool => in_array( $role, $user->roles, true )
				)
			);
		}

		$number = isset( $args['number'] ) ? (int) $args['number'] : 0;
		if ( $number > 0 ) {
			$users = array_slice( $users, 0, $number );
		}

		return $users;
	}
}

if ( ! function_exists( 'get_user_meta' ) ) {
	function get_user_meta( int $user_id, string $key = '', bool $single = false ): mixed {
		$meta = WpStubs::$user_meta[ $user_id ] ?? array();
		if ( '' === $key ) {
			return $meta;
		}
		$value = $meta[ $key ] ?? '';

		return $single ? $value : array( $value );
	}
}

if ( ! function_exists( 'update_user_meta' ) ) {
	function update_user_meta( int $user_id, string $key, mixed $value ): bool {
		if ( ! isset( WpStubs::$users[ $user_id ] ) ) {
			return false;
		}
		WpStubs::$user_meta[ $user_id ][ $key ] = $value;

		return true;
	}
}

if ( ! function_exists( 'wp_insert_user' ) ) {
	/**
	 * @param array<string, mixed> $userdata User data.
	 * @return int|\WP_Error
	 */
	function wp_insert_user( array $userdata ): int|\WP_Error {
		$login = (string) ( $userdata['user_login'] ?? '' );
		foreach ( WpStubs::$users as $existing ) {
			if ( '' !== $login && $existing->user_login === $login ) {
				return new \WP_Error( 'existing_user_login', 'Sorry, that username already exists!' );
			}
		}

		$role  = (string) ( $userdata['role'] ?? 'subscriber' );
		$roles = array( $role );
		$user  = WpStubs::create_user( $login, $roles, array(), (string) ( $userdata['user_email'] ?? '' ) );

		return $user->ID;
	}
}

if ( ! function_exists( 'get_role' ) ) {
	function get_role( string $role ): ?\WP_Role {
		$known = array( 'administrator', 'shop_manager', 'editor', 'author', 'contributor', 'subscriber', 'customer' );

		return in_array( $role, $known, true ) ? new \WP_Role( $role ) : null;
	}
}

if ( ! function_exists( 'user_can' ) ) {
	function user_can( int|\WP_User $user, string $capability, mixed ...$args ): bool {
		$id                         = $user instanceof \WP_User ? $user->ID : $user;
		WpStubs::$user_can_checks[] = array( $capability, (string) $id );
		$object                     = WpStubs::$users[ $id ] ?? null;
		if ( ! $object instanceof \WP_User ) {
			return false;
		}

		return WpStubs::role_has_cap( $object->roles, $capability );
	}
}

if ( ! function_exists( 'wp_set_auth_cookie' ) ) {
	function wp_set_auth_cookie( int $user_id, bool $remember = false, bool|string $secure = '', string $token = '' ): void {
		if ( '' === $token ) {
			$token = 'session-' . count( WpStubs::$auth_cookies ) . '-' . $user_id;
		}
		WpStubs::$auth_cookies[]  = array(
			'user_id'  => $user_id,
			'remember' => $remember,
			'secure'   => $secure,
			'token'    => $token,
		);
		WpStubs::$current_user_id = $user_id;
		WpStubs::$logged_in       = true;
	}
}

if ( ! function_exists( 'wp_set_current_user' ) ) {
	function wp_set_current_user( int $user_id ): \WP_User {
		$user = get_user_by( 'id', $user_id );
		if ( $user instanceof \WP_User ) {
			WpStubs::$current_user_id = $user_id;
			WpStubs::$logged_in       = true;
			return $user;
		}
		WpStubs::$current_user_id = 0;
		WpStubs::$logged_in       = false;

		return new \WP_User();
	}
}

if ( ! function_exists( 'wp_get_current_user' ) ) {
	function wp_get_current_user(): \WP_User {
		$user = get_user_by( 'id', WpStubs::$current_user_id );

		return $user instanceof \WP_User ? $user : new \WP_User();
	}
}

if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id(): int {
		return WpStubs::$current_user_id;
	}
}

if ( ! function_exists( 'wp_destroy_all_sessions' ) ) {
	function wp_destroy_all_sessions( int $user_id ): void {
		WpStubs::$destroyed_session_users[] = $user_id;
	}
}

if ( ! function_exists( 'wp_logout' ) ) {
	function wp_logout(): void {
		if ( WpStubs::$current_user_id > 0 ) {
			WpStubs::$logged_out_users[] = WpStubs::$current_user_id;
		}
		WpStubs::$current_user_id = 0;
		WpStubs::$logged_in       = false;
	}
}

if ( ! function_exists( 'is_ssl' ) ) {
	function is_ssl(): bool {
		return WpStubs::$ssl;
	}
}

if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( string $path = '', string $scheme = 'admin' ): string {
		return rtrim( WpStubs::$admin_url, '/' ) . '/' . ltrim( $path, '/' );
	}
}

if ( ! function_exists( 'wp_get_referer' ) ) {
	function wp_get_referer(): string|false {
		return '' === WpStubs::$referer ? false : WpStubs::$referer;
	}
}

if ( ! function_exists( 'wp_validate_redirect' ) ) {
	function wp_validate_redirect( string $location, string $fallback = '' ): string {
		if ( '' === $location ) {
			return $fallback;
		}
		$host = parse_url( $location, PHP_URL_HOST );
		if ( null === $host || parse_url( home_url( '/' ), PHP_URL_HOST ) === $host ) {
			return $location;
		}

		return $fallback;
	}
}

if ( ! function_exists( 'remove_query_arg' ) ) {
	/**
	 * @param string|list<string> $key Query key(s).
	 * @param string|false        $query_arg URL.
	 */
	function remove_query_arg( string|array $key, string|false $query_arg = false ): string {
		$url   = false === $query_arg ? '' : $query_arg;
		$query = parse_url( $url, PHP_URL_QUERY );
		if ( ! is_string( $query ) || '' === $query ) {
			return $url;
		}
		parse_str( $query, $args );
		foreach ( (array) $key as $name ) {
			unset( $args[ $name ] );
		}
		$base = strtok( $url, '?' );

		return empty( $args ) ? (string) $base : (string) $base . '?' . http_build_query( $args );
	}
}

if ( ! function_exists( 'wp_remote_post' ) ) {
	/**
	 * @param array<string, mixed> $args Request args.
	 * @return array<string, mixed>|\WP_Error
	 */
	function wp_remote_post( string $url, array $args = array() ): array|\WP_Error {
		WpStubs::$http_requests[] = array(
			'url'  => $url,
			'args' => $args,
		);
		if ( array_key_exists( $url, WpStubs::$http_responses ) ) {
			return WpStubs::$http_responses[ $url ];
		}

		return new \WP_Error( 'http_request_failed', 'No HTTP response queued for ' . $url );
	}
}

if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	function wp_remote_retrieve_response_code( mixed $response ): int {
		return is_array( $response ) ? (int) ( $response['response']['code'] ?? 0 ) : 0;
	}
}

if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	function wp_remote_retrieve_body( mixed $response ): string {
		return is_array( $response ) ? (string) ( $response['body'] ?? '' ) : '';
	}
}
