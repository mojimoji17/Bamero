<?php
/**
 * WordPress user lookup, linking, creation and login helpers for SMS OTP auth.
 *
 * @package Bamero\Auth
 */

declare(strict_types=1);

namespace Bamero\Auth;

/**
 * Resolves verified phone numbers to customers without auto-merging ambiguity.
 *
 * Managed customers carry `_bamero_auth_phone` meta. Legacy WooCommerce
 * customers are matched once by normalized `billing_phone`; multiple matches
 * or privileged accounts are refused rather than merged or OTP-authenticated.
 */
final class UserAccountService {

	private const STAFF_ROLES = array( 'administrator', 'shop_manager', 'editor', 'author', 'contributor' );

	/**
	 * Clock returning Unix time.
	 *
	 * @var \Closure(): int
	 */
	private readonly \Closure $clock;

	/**
	 * Create an account service.
	 *
	 * @param callable|null $clock Optional clock returning Unix time.
	 */
	public function __construct( ?callable $clock = null ) {
		$this->clock = null === $clock ? static fn (): int => time() : \Closure::fromCallable( $clock );
	}

	/**
	 * Find users explicitly linked to this normalized phone.
	 *
	 * @param string $phone Normalized mobile number.
	 *
	 * @return list<\WP_User>
	 */
	public function find_by_auth_phone( string $phone ): array {
		$users = get_users(
			array(
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Linked-phone lookup reads the plugin's own user meta key.
				'meta_key'   => AuthPolicy::PHONE_META,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Exact phone match on the linked-phone user meta key.
				'meta_value' => $phone,
				'number'     => -1,
				'orderby'    => 'ID',
				'order'      => 'ASC',
			)
		);

		return self::user_list( $users );
	}

	/**
	 * Find legacy accounts whose billing_phone normalizes to this phone.
	 *
	 * @param string $phone Normalized mobile number.
	 *
	 * @return list<\WP_User>
	 */
	public function find_legacy_by_billing_phone( string $phone ): array {
		$candidates = get_users(
			array(
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Legacy accounts are found by billing_phone meta; normalization runs in PHP.
				'meta_key'     => AuthPolicy::BILLING_PHONE_META,
				'meta_compare' => 'EXISTS',
				'number'       => -1,
				'orderby'      => 'ID',
				'order'        => 'ASC',
			)
		);

		$matches = array();
		foreach ( self::user_list( $candidates ) as $user ) {
			$billing = (string) get_user_meta( $user->ID, AuthPolicy::BILLING_PHONE_META, true );
			if ( PhoneNumber::normalize( $billing ) === $phone ) {
				$matches[] = $user;
			}
		}

		return $matches;
	}

	/**
	 * Whether an account is staff/admin-capable and must keep native auth.
	 *
	 * @param \WP_User $user WordPress user.
	 *
	 * @return bool
	 */
	public function is_privileged( \WP_User $user ): bool {
		if ( array() !== array_intersect( self::STAFF_ROLES, $user->roles ) ) {
			return true;
		}

		foreach ( array( 'edit_posts', 'edit_users', 'manage_options', 'manage_woocommerce', 'edit_shop_orders' ) as $capability ) {
			if ( user_can( $user, $capability ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether this phone belongs to any staff/admin-capable account.
	 *
	 * @param string $phone Normalized mobile number.
	 *
	 * @return bool
	 */
	public function has_privileged_user_for_phone( string $phone ): bool {
		foreach ( $this->find_by_auth_phone( $phone ) as $user ) {
			if ( $this->is_privileged( $user ) ) {
				return true;
			}
		}

		foreach ( $this->find_legacy_by_billing_phone( $phone ) as $user ) {
			if ( $this->is_privileged( $user ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a phone is already tied to another account.
	 *
	 * @param string $phone           Normalized mobile number.
	 * @param int    $exclude_user_id Account allowed to keep this phone.
	 *
	 * @return bool
	 */
	public function is_phone_in_use( string $phone, int $exclude_user_id = 0 ): bool {
		foreach ( $this->find_by_auth_phone( $phone ) as $user ) {
			if ( $user->ID !== $exclude_user_id ) {
				return true;
			}
		}

		foreach ( $this->find_legacy_by_billing_phone( $phone ) as $user ) {
			if ( $user->ID !== $exclude_user_id ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Resolve a verified phone to a customer, linking or creating when unambiguous.
	 *
	 * Must be called while holding the per-phone account lock.
	 *
	 * @param string $phone Verified normalized mobile number.
	 *
	 * @return AccountResolution
	 */
	public function resolve_or_create( string $phone ): AccountResolution {
		$managed = $this->find_by_auth_phone( $phone );

		if ( 1 === count( $managed ) ) {
			$user = $managed[0];
			if ( $this->is_privileged( $user ) ) {
				return new AccountResolution( AccountResolution::PRIVILEGED );
			}

			// A different legacy account with the same billing phone makes
			// ownership of the number ambiguous: preserve both accounts and
			// refuse OTP login rather than silently picking one or merging.
			foreach ( $this->find_legacy_by_billing_phone( $phone ) as $legacy_user ) {
				if ( $legacy_user->ID !== $user->ID ) {
					return new AccountResolution( AccountResolution::AMBIGUOUS );
				}
			}

			return new AccountResolution( AccountResolution::OK, $user );
		}

		if ( count( $managed ) > 1 ) {
			return new AccountResolution( AccountResolution::AMBIGUOUS );
		}

		$legacy = $this->find_legacy_by_billing_phone( $phone );
		if ( count( $legacy ) > 1 ) {
			return new AccountResolution( AccountResolution::AMBIGUOUS );
		}

		if ( 1 === count( $legacy ) ) {
			$user = $legacy[0];
			if ( $this->is_privileged( $user ) ) {
				return new AccountResolution( AccountResolution::PRIVILEGED );
			}

			// A legacy billing_phone match whose explicit linked phone already
			// names a different number is inconsistent data: refuse it rather
			// than silently moving the account between numbers.
			$linked = (string) get_user_meta( $user->ID, AuthPolicy::PHONE_META, true );
			if ( '' !== $linked && $linked !== $phone ) {
				return new AccountResolution( AccountResolution::AMBIGUOUS );
			}

			update_user_meta( $user->ID, AuthPolicy::PHONE_META, $phone );

			return new AccountResolution( AccountResolution::OK, $user, true );
		}

		$user_id = $this->create_customer( $phone );
		if ( null === $user_id ) {
			return new AccountResolution( AccountResolution::CREATE_FAILED );
		}

		$user = get_user_by( 'id', $user_id );
		if ( ! $user instanceof \WP_User ) {
			return new AccountResolution( AccountResolution::CREATE_FAILED );
		}

		update_user_meta( $user->ID, AuthPolicy::PHONE_META, $phone );

		return new AccountResolution( AccountResolution::OK, $user, false, true );
	}

	/**
	 * Change a customer's linked phone after OTP verification.
	 *
	 * @param int    $user_id   Customer user id.
	 * @param string $new_phone Verified normalized mobile number.
	 *
	 * @return string ok, in_use or not_found.
	 */
	public function change_phone( int $user_id, string $new_phone ): string {
		$user = get_user_by( 'id', $user_id );
		if ( ! $user instanceof \WP_User ) {
			return 'not_found';
		}

		if ( $this->is_privileged( $user ) ) {
			return 'not_found';
		}

		if ( $this->is_phone_in_use( $new_phone, $user_id ) ) {
			return 'in_use';
		}

		update_user_meta( $user_id, AuthPolicy::PHONE_META, $new_phone );
		update_user_meta( $user_id, AuthPolicy::BILLING_PHONE_META, $new_phone );

		return 'ok';
	}

	/**
	 * Record fresh authentication timestamp for sensitive account changes.
	 *
	 * @param int      $user_id Customer user id.
	 * @param int|null $now     Optional current Unix time.
	 *
	 * @return void
	 */
	public function mark_authenticated( int $user_id, ?int $now = null ): void {
		update_user_meta( $user_id, AuthPolicy::AUTH_TIME_META, $now ?? ( $this->clock )() );
	}

	/**
	 * Whether the current session authenticated recently enough for sensitive changes.
	 *
	 * @param int      $user_id Customer user id.
	 * @param int|null $now     Optional current Unix time.
	 *
	 * @return bool
	 */
	public function is_freshly_authenticated( int $user_id, ?int $now = null ): bool {
		$authenticated_at = (int) get_user_meta( $user_id, AuthPolicy::AUTH_TIME_META, true );
		if ( $authenticated_at <= 0 ) {
			return false;
		}

		$now = $now ?? ( $this->clock )();

		return ( $now - $authenticated_at ) <= AuthPolicy::FRESH_AUTH_WINDOW;
	}

	/**
	 * Establish a native WordPress authenticated session for a customer.
	 *
	 * The wp_set_auth_cookie() call without a token creates a fresh native
	 * WordPress session token (no pre-login session identifier is reused).
	 * The wp_logout() call lets WordPress destroy the current session token
	 * and clear the cookies.
	 *
	 * @param \WP_User $user     Customer account.
	 * @param bool     $remember Whether to persist the login cookie.
	 * @param int|null $now      Optional current Unix time.
	 *
	 * @return void
	 */
	public function login( \WP_User $user, bool $remember, ?int $now = null ): void {
		$this->mark_authenticated( $user->ID, $now );
		wp_set_auth_cookie( $user->ID, $remember, is_ssl() );
		wp_set_current_user( $user->ID );
	}

	/**
	 * Log out the current WordPress session.
	 *
	 * @return void
	 */
	public function logout(): void {
		wp_logout();
	}

	/**
	 * Create a new customer account without guessing a password or email.
	 *
	 * @param string $phone Normalized mobile number.
	 *
	 * @return int|null New user id or null on failure.
	 */
	private function create_customer( string $phone ): ?int {
		$username = $this->unique_username();
		if ( null === $username ) {
			return null;
		}

		$role = null !== get_role( 'customer' ) ? 'customer' : 'subscriber';

		$result = wp_insert_user(
			array(
				'user_login'   => $username,
				'user_pass'    => bin2hex( random_bytes( 24 ) ),
				'user_email'   => '',
				'display_name' => 'مشتری بامرو',
				'role'         => $role,
			)
		);

		if ( ! is_int( $result ) || $result <= 0 ) {
			return null;
		}

		// Keep the phone off user_login/display_name so it is never exposed in author archives.
		update_user_meta( $result, AuthPolicy::PHONE_META, $phone );

		return $result;
	}

	/**
	 * Generate an unused opaque username.
	 *
	 * @return string|null
	 */
	private function unique_username(): ?string {
		for ( $attempt = 0; $attempt < 5; ++$attempt ) {
			$candidate = 'bamero_u_' . bin2hex( random_bytes( 8 ) );
			if ( ! get_user_by( 'login', $candidate ) instanceof \WP_User ) {
				return $candidate;
			}
		}

		return null;
	}

	/**
	 * Normalize a get_users() return value to a list of WP_User.
	 *
	 * @param mixed $users Raw return value.
	 *
	 * @return list<\WP_User>
	 */
	private static function user_list( mixed $users ): array {
		if ( ! is_array( $users ) ) {
			return array();
		}

		$out = array();
		foreach ( $users as $user ) {
			if ( $user instanceof \WP_User ) {
				$out[] = $user;
			}
		}

		return $out;
	}
}
