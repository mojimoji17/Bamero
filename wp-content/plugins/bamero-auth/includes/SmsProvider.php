<?php
/**
 * SMS delivery port for one-time passwords.
 *
 * @package Bamero\Auth
 */

declare(strict_types=1);

namespace Bamero\Auth;

/**
 * Delivers one OTP to one normalized Iranian mobile number.
 */
interface SmsProvider {

	/**
	 * Send a one-time password.
	 *
	 * @param string $phone Normalized 09XXXXXXXXX mobile number.
	 * @param string $code  Six-digit OTP (never logged).
	 *
	 * @return bool True only when the provider explicitly accepted the request.
	 */
	public function send_otp( string $phone, string $code ): bool;
}
