<?php
/**
 * Audit sink contract for authentication events.
 *
 * @package Bamero\Auth
 */

declare(strict_types=1);

namespace Bamero\Auth;

/**
 * Receives masked, non-secret authentication audit events.
 */
interface AuthAuditLogger {

	/**
	 * Record one authentication audit event.
	 *
	 * @param string              $level   Log level: info, warning or error.
	 * @param string              $event   Stable event name.
	 * @param array<string,mixed> $context Masked context (never OTP/full phone/secret).
	 *
	 * @return void
	 */
	public function log( string $level, string $event, array $context = array() ): void;
}
