<?php
/**
 * Customer account resolution for verified phone numbers.
 *
 * @package Bamero\Auth
 */

declare(strict_types=1);

namespace Bamero\Auth;

/**
 * Immutable result of resolving a verified phone number to a WordPress user.
 */
final class AccountResolution {

	public const OK            = 'ok';
	public const AMBIGUOUS     = 'ambiguous';
	public const PRIVILEGED    = 'privileged';
	public const CREATE_FAILED = 'create_failed';

	/**
	 * Create a resolution result.
	 *
	 * @param string        $status         Resolution status constant.
	 * @param \WP_User|null $user           Resolved customer user when status is OK.
	 * @param bool          $claimed_legacy Whether an existing legacy account was linked.
	 * @param bool          $created        Whether a new account was created.
	 */
	public function __construct(
		public readonly string $status,
		public readonly ?\WP_User $user = null,
		public readonly bool $claimed_legacy = false,
		public readonly bool $created = false,
	) {
	}
}
