<?php
/**
 * Outcome of an authentication or phone-change operation.
 *
 * @package Bamero\Auth
 */

declare(strict_types=1);

namespace Bamero\Auth;

/**
 * Immutable operation result carrying a machine code and optional user id.
 */
final class AuthResult {

	/**
	 * Create a result.
	 *
	 * @param bool   $ok      Whether the operation succeeded.
	 * @param string $code    Stable result code for UI mapping and audit.
	 * @param int    $user_id Authenticated user id when successful.
	 */
	private function __construct(
		public readonly bool $ok,
		public readonly string $code,
		public readonly int $user_id = 0,
	) {
	}

	/**
	 * Build a success result.
	 *
	 * @param int    $user_id Authenticated user id.
	 * @param string $code    Success code.
	 *
	 * @return self
	 */
	public static function success( int $user_id, string $code = 'ok' ): self {
		return new self( true, $code, $user_id );
	}

	/**
	 * Build a failure result.
	 *
	 * @param string $code Failure code.
	 *
	 * @return self
	 */
	public static function failure( string $code ): self {
		return new self( false, $code );
	}
}
