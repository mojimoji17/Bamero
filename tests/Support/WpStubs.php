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

	/** @var bool Whether the current view is the WooCommerce Shop archive. */
	public static bool $is_shop = false;

	/** @var string Permalink wc_get_page_permalink() returns (empty = no Shop page configured). */
	public static string $shop_permalink = '';

	/** @var list<string> Pages wc_get_page_permalink() was asked for, in call order. */
	public static array $wc_page_permalink_requests = array();

	/** @var array<string, mixed> Query vars get_query_var() reads. */
	public static array $query_vars = array();

	/** @var string URL get_pagenum_link() returns. */
	public static string $pagenum_link = '';

	/** @var list<int> Page numbers get_pagenum_link() was asked for, in call order. */
	public static array $pagenum_link_requests = array();

	/** @var list<string> "type|message" pairs passed to wc_add_notice(). */
	public static array $notices = array();

	/** @var list<string> "hook" strings passed to add_action(). */
	public static array $actions = array();

	/** @var array<string, array{string|false, string[], string|bool|null, array<string, mixed>|bool}> */
	public static array $registered_scripts = array();

	/** @var array<string, \WC_Payment_Gateway> Synthetic gateways returned by WooCommerce. */
	public static array $gateways = array();

	/** @var list<object> Adapters registered by the Blocks hook. */
	public static array $blocks_integrations = array();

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

	/** @var array<int, array<string, mixed>> Product post metadata used by WP meta stubs. */
	public static array $post_meta = array();

	/** @var list<array<string, mixed>> Field definitions passed to woocommerce_wp_text_input(). */
	public static array $woocommerce_text_inputs = array();

	/** @var list<array<string, mixed>> Field definitions passed to woocommerce_wp_select(). */
	public static array $woocommerce_selects = array();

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
	 * Store currency returned by get_woocommerce_currency().
	 *
	 * WooCommerce reads this from the woocommerce_currency option; the theme's
	 * price formatting branches on it, so a test must be able to set IRR (the
	 * store's real value) and a non-Rial currency without touching a database.
	 */
	public static string $woocommerce_currency = 'IRR';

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
	 * Value returned by the wp_get_environment_type() stub.
	 *
	 * Defaults to 'staging', NOT WordPress's real default 'production': the
	 * existing gateway fixtures run on the sandbox merchant `zibal`, which is
	 * exactly the staging setup. Tests of the production guard set
	 * 'production' explicitly.
	 */
	public static string $environment_type = 'staging';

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

	/** @var list<string> Features passed to add_theme_support(). */
	public static array $theme_supports = array();

	/**
	 * Styles handed to wp_enqueue_style(), in call order.
	 *
	 * @var list<array{handle: string, src: string, deps: list<string>, ver: string|false, media: string}>
	 */
	public static array $enqueued_styles = array();

	/**
	 * Style handles passed to wp_dequeue_style(), in call order.
	 *
	 * @var list<string>
	 */
	public static array $dequeued_styles = array();

	/**
	 * Image sizes registered through add_image_size(), in call order.
	 *
	 * @var list<array{name: string, width: int, height: int, crop: bool}>
	 */
	public static array $image_sizes = array();

	/**
	 * Script metadata passed to wp_script_add_data(), in call order.
	 *
	 * @var list<array{0: string, 1: string, 2: mixed}>
	 */
	public static array $script_data = array();

	/**
	 * Domain and path passed to load_theme_textdomain(), in call order.
	 *
	 * @var list<array{0: string, 1: string|false}>
	 */
	public static array $textdomain_loads = array();

	/**
	 * Translation calls the block patterns made, as
	 * array{0: string, 1: string, 2: string} = function, source text, domain.
	 *
	 * Recording the FUNCTION name is the point: AGENTS.md section 7 requires
	 * output escaped per context, so which escaping translator a pattern used
	 * (esc_html__ for element text, esc_attr__ for an attribute) is the
	 * contract. Asserting the stub's RETURN value would only assert the stub.
	 *
	 * @var list<array{0: string, 1: string, 2: string}>
	 */
	public static array $i18n_calls = array();

	/** @var list<string> Hook names passed to add_filter(), in call order. */
	public static array $filters = array();

	/**
	 * Callbacks add_filter() received, keyed by hook name - the filter
	 * counterpart of $action_callbacks.
	 *
	 * @var array<string, list<callable>>
	 */
	public static array $filter_callbacks = array();

	/**
	 * Priority each add_filter() registration used, keyed by hook name.
	 *
	 * @var array<string, list<int>>
	 */
	public static array $filter_priorities = array();

	/**
	 * Priority each add_action() registration used, keyed by hook name.
	 *
	 * add_action() recorded the hook and the callback but threw the priority
	 * away, which made the contract order unassertable - WordPress fires
	 * priority 10 before 25 and 100, and that order is what makes the
	 * WooCommerce style cleanup run after WooCommerce enqueues its styles.
	 *
	 * @var array<string, list<int>>
	 */
	public static array $action_priorities = array();

	// --- Theme bootstrap configuration (set by reset(), read by the doubles) ---

	/** Slug of the parent (template) theme - what get_template() returns. */
	public static string $template = 'bamero';

	/** Slug of the active (stylesheet) theme - what get_stylesheet() returns. */
	public static string $stylesheet = 'bamero';

	/**
	 * Filesystem path of the active theme directory.
	 *
	 * Bamero is a single block theme (ADR-003, amended 2026-12-28): there is
	 * no child theme, so the template and stylesheet directories are the same.
	 */
	public static string $template_directory = '';

	/** @var string URI of the active theme directory. */
	public static string $template_directory_uri = 'https://store.test/wp-content/themes/bamero';

	/** @var string URI of the active theme's stylesheet - get_stylesheet_uri(). */
	public static string $stylesheet_uri = 'https://store.test/wp-content/themes/bamero/style.css';

	/**
	 * Version header per theme slug, served by the WP_Theme double.
	 *
	 * A single theme means one entry: wp_get_theme( get_template() )->get( 'Version' )
	 * must resolve to it. If the call resolved the wrong theme the assertions
	 * below would see the wrong number.
	 *
	 * @var array<string, string>
	 */
	public static array $theme_versions = array(
		'bamero' => '1.2.3',
	);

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

	/**
	 * Shortcode callbacks registered through add_shortcode(), keyed by tag.
	 *
	 * @var array<string, callable>
	 */
	public static array $shortcodes = array();

	/** @var list<string> Taxonomies reported as existing by taxonomy_exists(). */
	public static array $taxonomies = array( 'product_cat', 'category', 'post_tag' );

	/**
	 * Terms returned by get_terms().
	 *
	 * @var list<mixed>
	 */
	public static array $terms = array();

	/**
	 * When set, get_terms() returns this WP_Error instead of $terms.
	 */
	public static ?\WP_Error $terms_error = null;

	/**
	 * Term archive links served by get_term_link(), keyed by term id.
	 *
	 * @var array<int, string>
	 */
	public static array $term_links = array();

	/**
	 * Options returned by get_option().
	 *
	 * @var array<string, mixed>
	 */
	public static array $options = array();

	/**
	 * Min/max values returned by the WC_Product_Variable double.
	 *
	 * @var array{min: string, max: string}
	 */
	public static array $variation_price_range = array(
		'min' => '',
		'max' => '',
	);

	/**
	 * Return adapters observed by the registry double.
	 *
	 * @return list<object>
	 */
	public static function registered_block_integrations(): array {
		return self::$blocks_integrations;
	}


	/** Query-context flags for SEO-head tests (default: front page). */
	public static bool $is_front_page = true;
	public static bool $is_singular   = false;

	/** Whether the current view is a single product (WooCommerce). */
	public static bool $is_product = false;

	/** Whether the current view is a taxonomy archive. */
	public static bool $is_tax = false;

	/** Excerpt returned by the get_the_excerpt() stub. */
	public static string $excerpt = '';

	/** Term description returned by the term_description() stub. */
	public static string $term_description_text = '';

	/** Blog name returned by the get_bloginfo() stub. */
	public static string $blog_name = 'بامرو – رنگ و چسب';

	/** Document title returned by the wp_get_document_title() stub. */
	public static string $document_title = 'بامرو – رنگ و چسب';

	/** Short description returned by the wc_get_product() stub. */
	public static string $product_short_description = '';

	/** Permalink returned by the get_permalink() stub. */
	public static string $current_url = 'https://store.test/';

	/** Whether a user is logged in (is_user_logged_in stub). */
	public static bool $logged_in = false;

	/** Whether the current user can edit users (current_user_can stub). */
	public static bool $can_edit_users = false;

	/** Whether the current user can edit product posts in WordPress stubs. */
	public static bool $can_edit_posts = false;

	/** @var list<array{0: string, 1: array<int, mixed>}> Capability checks made through current_user_can(). */
	public static array $capability_checks = array();

	/** @var array<string, list<string>> Extra capabilities granted to synthetic roles in user_can() tests. */
	public static array $role_extra_caps = array();

	/** @var array<int, \WP_User> WordPress users served by get_user_by()/get_users(). */
	public static array $users = array();

	/** @var array<int, array<string, mixed>> User meta served by get_user_meta(). */
	public static array $user_meta = array();

	/** @var int Next synthetic user ID. */
	public static int $next_user_id = 100;

	/** @var string Static salt returned by wp_salt(). */
	public static string $salt = 'bamero-unit-test-auth-salt';

	/** @var int Current WordPress user id served by get_current_user_id(). */
	public static int $current_user_id = 0;

	/** @var list<array{user_id: int, remember: bool, secure: bool|string, token: string}> Auth cookie calls. */
	public static array $auth_cookies = array();

	/** @var list<int> User IDs passed to wp_destroy_all_sessions(). */
	public static array $destroyed_session_users = array();

	/** @var list<int> User IDs logged out through wp_logout(). */
	public static array $logged_out_users = array();

	/** @var bool Return value of is_ssl(). */
	public static bool $ssl = true;

	/** @var string Referer returned by wp_get_referer() (empty string means false). */
	public static string $referer = '';

	/** @var string Base admin URL returned by admin_url(). */
	public static string $admin_url = 'https://store.test/wp-admin/';

	/** @var list<array{url: string, args: array<string, mixed>}> Outbound HTTP requests. */
	public static array $http_requests = array();

	/** @var array<string, array<string, mixed>|\WP_Error> Queued wp_remote_post() responses by URL. */
	public static array $http_responses = array();

	/** @var list<array{0: string, 1: string}> Capability checks made through user_can()/WP_User::has_cap(). */
	public static array $user_can_checks = array();

	/**
	 * Build and register a synthetic WordPress user for unit tests.
	 *
	 * @param string              $login Login name.
	 * @param list<string>        $roles Assigned roles.
	 * @param array<string,mixed> $meta  User meta values.
	 * @param string              $email Email address.
	 * @return \WP_User
	 */
	public static function create_user( string $login, array $roles = array( 'customer' ), array $meta = array(), string $email = '' ): \WP_User {
		$id                     = self::$next_user_id++;
		$user                   = new \WP_User( $id, $login );
		$user->user_email       = $email;
		$user->roles            = $roles;
		self::$users[ $id ]     = $user;
		self::$user_meta[ $id ] = $meta;

		return $user;
	}

	/**
	 * Role capability model for the unit-test WordPress double.
	 *
	 * @param list<string> $roles      Roles assigned to a user.
	 * @param string       $capability Capability name.
	 * @return bool
	 */
	public static function role_has_cap( array $roles, string $capability ): bool {
		if ( in_array( 'administrator', $roles, true ) ) {
			return true;
		}

		if ( in_array( 'shop_manager', $roles, true ) ) {
			return in_array( $capability, array( 'read', 'manage_woocommerce', 'edit_shop_orders', 'edit_posts', 'edit_users' ), true );
		}

		if ( in_array( 'editor', $roles, true ) || in_array( 'author', $roles, true ) || in_array( 'contributor', $roles, true ) ) {
			return in_array( $capability, array( 'read', 'edit_posts' ), true );
		}

		foreach ( $roles as $role ) {
			if ( in_array( $capability, self::$role_extra_caps[ $role ] ?? array(), true ) ) {
				return true;
			}
		}

		return 'read' === $capability;
	}

	public static function reset(): void {
		self::$redirects                  = array();
		self::$is_shop                    = false;
		self::$shop_permalink             = '';
		self::$wc_page_permalink_requests = array();
		self::$query_vars                 = array();
		self::$pagenum_link               = '';
		self::$pagenum_link_requests      = array();
		self::$notices                    = array();
		self::$registered_scripts         = array();
		self::$gateways                   = array();
		self::$blocks_integrations        = array();
		self::$actions                    = array();
		self::$action_callbacks           = array();
		self::$action_priorities          = array();
		self::$compatibility_declarations = array();
		self::$orders                     = array();
		self::$post_meta                  = array();
		self::$woocommerce_text_inputs    = array();
		self::$woocommerce_selects        = array();
		self::$saves                      = array();
		self::$status_notes               = array();
		self::$option_overrides           = array();
		self::$environment_type           = 'staging';
		self::$transients                 = array();
		self::$logger_calls               = array();
		self::$theme_supports             = array();
		self::$enqueued_styles            = array();
		self::$dequeued_styles            = array();
		self::$image_sizes                = array();
		self::$script_data                = array();
		self::$textdomain_loads           = array();
		self::$i18n_calls                 = array();
		self::$filters                    = array();
		self::$filter_callbacks           = array();
		self::$filter_priorities          = array();
		self::$template                   = 'bamero';
		self::$stylesheet                 = 'bamero';
		self::$template_directory         = dirname( __DIR__, 2 ) . '/wp-content/themes/bamero';
		self::$template_directory_uri     = 'https://store.test/wp-content/themes/bamero';
		self::$stylesheet_uri             = 'https://store.test/wp-content/themes/bamero/style.css';
		self::$theme_versions             = array(
			'bamero' => '1.2.3',
		);
		self::$home                       = 'https://store.test';
		self::$checkout                   = 'https://store.test/checkout/';
		self::$woocommerce_currency       = 'IRR';
		self::$shortcodes                 = array();
		self::$taxonomies                 = array( 'product_cat', 'category', 'post_tag' );
		self::$terms                      = array();
		self::$terms_error                = null;
		self::$term_links                 = array();
		self::$options                    = array();
		self::$variation_price_range      = array(
			'min' => '',
			'max' => '',
		);
		self::$is_front_page              = true;
		self::$is_singular                = false;
		self::$is_product                 = false;
		self::$is_tax                     = false;
		self::$excerpt                    = '';
		self::$term_description_text      = '';
		self::$blog_name                  = 'بامرو – رنگ و چسب';
		self::$document_title             = 'بامرو – رنگ و چسب';
		self::$product_short_description  = '';
		self::$current_url                = 'https://store.test/';
		self::$logged_in                  = false;
		self::$can_edit_posts             = false;
		self::$can_edit_users             = false;
		self::$capability_checks          = array();
		self::$role_extra_caps            = array();
		self::$users                      = array();
		self::$user_meta                  = array();
		self::$next_user_id               = 100;
		self::$salt                       = 'bamero-unit-test-auth-salt';
		self::$current_user_id            = 0;
		self::$auth_cookies               = array();
		self::$destroyed_session_users    = array();
		self::$logged_out_users           = array();
		self::$ssl                        = true;
		self::$referer                    = '';
		self::$admin_url                  = 'https://store.test/wp-admin/';
		self::$http_requests              = array();
		self::$http_responses             = array();
		self::$user_can_checks            = array();
	}

	/**
	 * Fire a hook the way WordPress does: lowest priority first, and within
	 * one priority in registration order.
	 *
	 * Calling the callbacks in registration order instead would be close enough
	 * for today's registrations and silently wrong the moment anything is added
	 * at a different priority - the legacy WooCommerce style cleanup at 100
	 * exists specifically to run AFTER WooCommerce enqueues its styles at the
	 * default priority, and that ordering is what makes the dequeue effective.
	 *
	 * @param string $hook Hook name.
	 * @param mixed  ...$args Arguments passed to each callback.
	 *
	 * @return int Number of callbacks invoked.
	 */
	public static function fire_action( string $hook, mixed ...$args ): int {
		$callbacks  = self::$action_callbacks[ $hook ] ?? array();
		$priorities = self::$action_priorities[ $hook ] ?? array();

		$indexed = array();
		foreach ( $callbacks as $index => $callback ) {
			$indexed[] = array(
				'priority' => $priorities[ $index ] ?? 10,
				'index'    => $index,
				'callback' => $callback,
			);
		}

		usort(
			$indexed,
			static function ( array $a, array $b ): int {
				$by_priority = $a['priority'] <=> $b['priority'];

				return 0 !== $by_priority ? $by_priority : $a['index'] <=> $b['index'];
			}
		);

		foreach ( $indexed as $entry ) {
			$entry['callback']( ...$args );
		}

		return count( $indexed );
	}

	/**
	 * Fire a filter the way WordPress does, passing and returning the value.
	 *
	 * @param string $hook  Hook name.
	 * @param mixed  $value Value passed through each callback in priority order.
	 *
	 * @return mixed Whatever the last callback returned.
	 */
	public static function apply_filters( string $hook, mixed $value ): mixed {
		$callbacks  = self::$filter_callbacks[ $hook ] ?? array();
		$priorities = self::$filter_priorities[ $hook ] ?? array();

		$indexed = array();
		foreach ( $callbacks as $index => $callback ) {
			$indexed[] = array(
				'priority' => $priorities[ $index ] ?? 10,
				'index'    => $index,
				'callback' => $callback,
			);
		}

		usort(
			$indexed,
			static function ( array $a, array $b ): int {
				$by_priority = $a['priority'] <=> $b['priority'];

				return 0 !== $by_priority ? $by_priority : $a['index'] <=> $b['index'];
			}
		);

		foreach ( $indexed as $entry ) {
			$value = $entry['callback']( $value );
		}

		return $value;
	}

	/**
	 * Apply a filter with additional accepted arguments for WooCommerce price hooks.
	 *
	 * @param string $hook  Hook name.
	 * @param mixed  $value Initial value.
	 * @param mixed  ...$args Additional callback arguments.
	 * @return mixed Filtered value.
	 */
	public static function apply_filter_with_args( string $hook, mixed $value, mixed ...$args ): mixed {
		foreach ( self::$filter_callbacks[ $hook ] ?? array() as $callback ) {
			$value = $callback( $value, ...$args );
		}

		return $value;
	}
}
