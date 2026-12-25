<?php
/**
 * Fixed security policy values for customer SMS OTP authentication.
 *
 * @package Bamero\Auth
 */

declare(strict_types=1);

namespace Bamero\Auth;

/**
 * Central authentication constants (ADR-005 SMS OTP only).
 */
final class AuthPolicy {

	public const TEXT_DOMAIN          = 'bamero-auth';
	public const PHONE_META           = '_bamero_auth_phone';
	public const AUTH_TIME_META       = '_bamero_auth_at';
	public const BILLING_PHONE_META   = 'billing_phone';
	public const PURPOSE_AUTH         = 'auth';
	public const PURPOSE_PHONE_CHANGE = 'phone_change';
	public const OTP_LENGTH           = 6;
	public const OTP_TTL              = 120;
	public const RESEND_COOLDOWN      = 60;
	public const MAX_VERIFY_ATTEMPTS  = 5;
	public const FRESH_AUTH_WINDOW    = 900;
	public const FLOW_TTL             = 600;
	public const LOCK_TTL             = 15;

	public const PHONE_SEND_LIMIT   = 5;
	public const PHONE_SEND_WINDOW  = 600;
	public const IP_SEND_LIMIT      = 20;
	public const IP_SEND_WINDOW     = 600;
	public const SUBNET_SEND_LIMIT  = 40;
	public const SUBNET_SEND_WINDOW = 600;
	public const GLOBAL_SEND_LIMIT  = 500;
	public const GLOBAL_SEND_WINDOW = 3600;

	public const PHONE_VERIFY_LIMIT   = 10;
	public const PHONE_VERIFY_WINDOW  = 600;
	public const IP_VERIFY_LIMIT      = 30;
	public const IP_VERIFY_WINDOW     = 600;
	public const SUBNET_VERIFY_LIMIT  = 100;
	public const SUBNET_VERIFY_WINDOW = 600;
	public const GLOBAL_VERIFY_LIMIT  = 1000;
	public const GLOBAL_VERIFY_WINDOW = 3600;
}
