<?php
/**
 * SMS OTP authentication and phone-change orchestration.
 *
 * @package Bamero\Auth
 */

declare(strict_types=1);

namespace Bamero\Auth;

/**
 * Implements the ADR-005 customer SMS OTP flow using native WordPress auth.
 *
 * Enumeration resistance: invalid phones, unknown numbers, throttled
 * requests and staff-suppressed sends all return non-enumerating outcomes;
 * verification failures collapse invalid/expired/replayed codes to one
 * generic failure code at the UI boundary.
 */
final class AuthService {

	/**
	 * Clock returning Unix time.
	 *
	 * @var \Closure(): int
	 */
	private readonly \Closure $clock;

	/**
	 * Create an authentication service.
	 *
	 * @param SmsProvider        $provider   SMS delivery port.
	 * @param OtpChallengeStore  $challenges Challenge storage and cooldowns.
	 * @param RateLimiter        $limiter    Layered rate limiter.
	 * @param OptionLock         $locks      Atomic option lock.
	 * @param UserAccountService $accounts   Customer account service.
	 * @param AuthAuditLogger    $audit      Masked audit sink.
	 * @param callable|null      $clock      Optional clock returning Unix time.
	 */
	public function __construct(
		private readonly SmsProvider $provider,
		private readonly OtpChallengeStore $challenges,
		private readonly RateLimiter $limiter,
		private readonly OptionLock $locks,
		private readonly UserAccountService $accounts,
		private readonly AuthAuditLogger $audit,
		?callable $clock = null,
	) {
		$this->clock = null === $clock ? static fn (): int => time() : \Closure::fromCallable( $clock );
	}

	/**
	 * Request an OTP for customer login.
	 *
	 * @param string $raw_phone Raw submitted mobile number.
	 * @param string $ip        Client IP address (hashed in audit/limits).
	 *
	 * @return string sent, cooldown, invalid_phone, throttled or provider_unavailable.
	 */
	public function request_login_otp( string $raw_phone, string $ip ): string {
		return $this->request_otp( $raw_phone, AuthPolicy::PURPOSE_AUTH, $ip );
	}

	/**
	 * Request an OTP for changing a customer's phone number.
	 *
	 * @param int    $user_id       Authenticated customer id.
	 * @param string $raw_new_phone Raw submitted new mobile number.
	 * @param string $ip            Client IP address.
	 *
	 * @return string Request outcome code.
	 */
	public function request_phone_change( int $user_id, string $raw_new_phone, string $ip ): string {
		$user = get_user_by( 'id', $user_id );
		if ( ! $user instanceof \WP_User || $this->accounts->is_privileged( $user ) ) {
			return 'account_unavailable';
		}

		if ( ! $this->accounts->is_freshly_authenticated( $user_id ) ) {
			$this->audit->log(
				'warning',
				'auth.phone_change_reauth_required',
				array( 'user_id' => $user_id )
			);

			return 'reauth_required';
		}

		$new_phone = PhoneNumber::normalize( $raw_new_phone );
		if ( null === $new_phone ) {
			return 'invalid_phone';
		}

		$current = (string) get_user_meta( $user_id, AuthPolicy::PHONE_META, true );
		if ( $current === $new_phone ) {
			return 'same_phone';
		}

		if ( $this->accounts->is_phone_in_use( $new_phone, $user_id ) ) {
			$this->audit->log(
				'warning',
				'auth.phone_change_in_use',
				array(
					'user_id'      => $user_id,
					'phone_masked' => PhoneNumber::mask( $new_phone ),
				)
			);

			return 'in_use';
		}

		return $this->request_otp( $new_phone, AuthPolicy::PURPOSE_PHONE_CHANGE, $ip );
	}

	/**
	 * Verify a login OTP and establish a native WordPress session.
	 *
	 * @param string $raw_phone Raw submitted mobile number.
	 * @param string $code      Submitted OTP digits.
	 * @param string $ip        Client IP address.
	 * @param bool   $remember  Whether to persist the login cookie.
	 *
	 * @return AuthResult
	 */
	public function verify_otp( string $raw_phone, string $code, string $ip, bool $remember = false ): AuthResult {
		$phone = PhoneNumber::normalize( $raw_phone );
		$code  = self::normalize_code( $code );

		if ( ! $this->consume_verify_limits( $phone, $ip ) ) {
			$this->audit->log(
				'warning',
				'auth.otp_verify_rate_limited',
				array( 'phone_masked' => null === $phone ? '' : PhoneNumber::mask( $phone ) )
			);

			return AuthResult::failure( 'throttled' );
		}

		if ( null === $phone || '' === $code ) {
			$this->audit->log( 'info', 'auth.otp_rejected', array( 'reason' => 'invalid_format' ) );

			return AuthResult::failure( 'invalid' );
		}

		$status = $this->challenges->consume( AuthPolicy::PURPOSE_AUTH, $phone, $code );
		if ( 'ok' !== $status ) {
			$this->audit->log(
				'info',
				'auth.otp_rejected',
				array(
					'reason'       => $status,
					'phone_masked' => PhoneNumber::mask( $phone ),
				)
			);

			return AuthResult::failure( 'locked' === $status ? 'busy' : 'invalid' );
		}

		$lock = $this->locks->acquire( 'auth:account:' . hash( 'sha256', $phone ), AuthPolicy::LOCK_TTL );
		if ( null === $lock ) {
			$this->audit->log(
				'warning',
				'auth.account_lock_busy',
				array( 'phone_masked' => PhoneNumber::mask( $phone ) )
			);

			return AuthResult::failure( 'busy' );
		}

		try {
			$resolution = $this->accounts->resolve_or_create( $phone );

			if ( AccountResolution::OK !== $resolution->status || ! $resolution->user instanceof \WP_User ) {
				$this->audit->log(
					'warning',
					'auth.account_unavailable',
					array(
						'reason'       => $resolution->status,
						'phone_masked' => PhoneNumber::mask( $phone ),
					)
				);

				return AuthResult::failure( 'account_unavailable' );
			}

			$this->accounts->login( $resolution->user, $remember );

			$this->audit->log(
				'info',
				'auth.login_success',
				array(
					'user_id'        => $resolution->user->ID,
					'created'        => $resolution->created,
					'claimed_legacy' => $resolution->claimed_legacy,
					'phone_masked'   => PhoneNumber::mask( $phone ),
				)
			);

			return AuthResult::success( $resolution->user->ID, 'ok' );
		} finally {
			$this->locks->release( 'auth:account:' . hash( 'sha256', $phone ), $lock );
		}//end try
	}

	/**
	 * Verify a phone-change OTP and update the customer's linked phone.
	 *
	 * Requires fresh OTP authentication in this session (ADR-005).
	 *
	 * @param int    $user_id       Authenticated customer id.
	 * @param string $raw_new_phone Raw submitted new mobile number.
	 * @param string $code          Submitted OTP digits.
	 * @param string $ip            Client IP address.
	 *
	 * @return AuthResult
	 */
	public function confirm_phone_change( int $user_id, string $raw_new_phone, string $code, string $ip ): AuthResult {
		$user = get_user_by( 'id', $user_id );
		if ( ! $user instanceof \WP_User || $this->accounts->is_privileged( $user ) ) {
			return AuthResult::failure( 'account_unavailable' );
		}

		if ( ! $this->accounts->is_freshly_authenticated( $user_id ) ) {
			$this->audit->log(
				'warning',
				'auth.phone_change_reauth_required',
				array( 'user_id' => $user_id )
			);

			return AuthResult::failure( 'reauth_required' );
		}

		$new_phone = PhoneNumber::normalize( $raw_new_phone );
		$code      = self::normalize_code( $code );

		if ( ! $this->consume_verify_limits( $new_phone, $ip ) ) {
			$this->audit->log(
				'warning',
				'auth.phone_change_rate_limited',
				array( 'user_id' => $user_id )
			);

			return AuthResult::failure( 'throttled' );
		}

		if ( null === $new_phone || '' === $code ) {
			return AuthResult::failure( 'invalid' );
		}

		$status = $this->challenges->consume( AuthPolicy::PURPOSE_PHONE_CHANGE, $new_phone, $code );
		if ( 'ok' !== $status ) {
			$this->audit->log(
				'info',
				'auth.phone_change_rejected',
				array(
					'reason'       => $status,
					'phone_masked' => PhoneNumber::mask( $new_phone ),
				)
			);

			return AuthResult::failure( 'locked' === $status ? 'busy' : 'invalid' );
		}

		$lock = $this->locks->acquire( 'auth:account:' . hash( 'sha256', $new_phone ), AuthPolicy::LOCK_TTL );
		if ( null === $lock ) {
			return AuthResult::failure( 'busy' );
		}

		try {
			$changed = $this->accounts->change_phone( $user_id, $new_phone );
			if ( 'in_use' === $changed ) {
				$this->audit->log(
					'warning',
					'auth.phone_change_in_use',
					array(
						'user_id'      => $user_id,
						'phone_masked' => PhoneNumber::mask( $new_phone ),
					)
				);

				return AuthResult::failure( 'in_use' );
			}

			if ( 'ok' !== $changed ) {
				return AuthResult::failure( 'account_unavailable' );
			}

			$this->audit->log(
				'info',
				'auth.phone_changed',
				array(
					'user_id'      => $user_id,
					'phone_masked' => PhoneNumber::mask( $new_phone ),
				)
			);

			return AuthResult::success( $user_id, 'phone_changed' );
		} finally {
			$this->locks->release( 'auth:account:' . hash( 'sha256', $new_phone ), $lock );
		}//end try
	}

	/**
	 * Shared OTP send flow for login and phone-change purposes.
	 *
	 * @param string $raw_phone Raw mobile number input.
	 * @param string $purpose   Purpose binding.
	 * @param string $ip        Client IP address.
	 *
	 * @return string Outcome code.
	 *
	 * @throws \InvalidArgumentException On unknown purpose.
	 */
	private function request_otp( string $raw_phone, string $purpose, string $ip ): string {
		if ( ! in_array( $purpose, array( AuthPolicy::PURPOSE_AUTH, AuthPolicy::PURPOSE_PHONE_CHANGE ), true ) ) {
			throw new \InvalidArgumentException( 'Unknown OTP purpose.' );
		}

		$phone    = PhoneNumber::normalize( $raw_phone );
		$identity = null === $phone
			? 'invalid:' . hash( 'sha256', trim( $raw_phone ) )
			: hash( 'sha256', $phone );

		$phone_ok  = $this->limiter->attempt( 'otp_send:phone:' . $identity, AuthPolicy::PHONE_SEND_LIMIT, AuthPolicy::PHONE_SEND_WINDOW );
		$ip_ok     = $this->limiter->attempt( 'otp_send:ip:' . hash( 'sha256', $ip ), AuthPolicy::IP_SEND_LIMIT, AuthPolicy::IP_SEND_WINDOW );
		$subnet_ok = $this->limiter->attempt( 'otp_send:subnet:' . $this->subnet_key( $ip ), AuthPolicy::SUBNET_SEND_LIMIT, AuthPolicy::SUBNET_SEND_WINDOW );
		$global_ok = $this->limiter->attempt( 'otp_send:global', AuthPolicy::GLOBAL_SEND_LIMIT, AuthPolicy::GLOBAL_SEND_WINDOW );

		if ( ! $phone_ok || ! $ip_ok || ! $subnet_ok || ! $global_ok ) {
			$this->audit->log(
				'warning',
				'auth.otp_send_rate_limited',
				array(
					'purpose'      => $purpose,
					'phone_masked' => null === $phone ? '' : PhoneNumber::mask( $phone ),
				)
			);

			return 'throttled';
		}

		if ( null === $phone ) {
			return 'invalid_phone';
		}

		$now         = ( $this->clock )();
		$reservation = $this->challenges->reserve_send( $purpose, $phone, AuthPolicy::RESEND_COOLDOWN, $now );
		if ( 'locked' === $reservation ) {
			return 'throttled';
		}
		if ( 'cooldown' === $reservation ) {
			return 'cooldown';
		}

		// Staff/admin accounts keep native authentication. Return the same
		// generic outcome and cooldown as a normal send without contacting the
		// provider, so probing cannot distinguish a privileged number.
		if ( AuthPolicy::PURPOSE_AUTH === $purpose && $this->accounts->has_privileged_user_for_phone( $phone ) ) {
			$this->audit->log(
				'warning',
				'auth.otp_suppressed_privileged',
				array(
					'phone_masked' => PhoneNumber::mask( $phone ),
					'purpose'      => $purpose,
				)
			);

			return 'sent';
		}

		$code = sprintf(
			'%0' . AuthPolicy::OTP_LENGTH . 'd',
			random_int( 0, ( 10 ** AuthPolicy::OTP_LENGTH ) - 1 )
		);

		$stored = $this->challenges->store(
			$purpose,
			$phone,
			$code,
			AuthPolicy::OTP_TTL,
			AuthPolicy::MAX_VERIFY_ATTEMPTS,
			$now
		);

		if ( ! $stored ) {
			$this->audit->log(
				'error',
				'auth.otp_store_failed',
				array( 'phone_masked' => PhoneNumber::mask( $phone ) )
			);

			return 'throttled';
		}

		try {
			$sent = $this->provider->send_otp( $phone, $code );
		} catch ( \Throwable ) {
			// Fail closed without logging the exception message, which could
			// contain request details; discard the unused challenge.
			$sent = false;
		}

		if ( ! $sent ) {
			$this->challenges->discard( $purpose, $phone );
			$this->audit->log(
				'error',
				'auth.otp_provider_failed',
				array(
					'phone_masked' => PhoneNumber::mask( $phone ),
					'purpose'      => $purpose,
				)
			);

			return 'provider_unavailable';
		}

		$this->audit->log(
			'info',
			'auth.otp_sent',
			array(
				'phone_masked' => PhoneNumber::mask( $phone ),
				'purpose'      => $purpose,
			)
		);

		return 'sent';
	}

	/**
	 * Enforce per-phone, per-IP and global verification budgets.
	 *
	 * @param string|null $phone Normalized phone when valid.
	 * @param string      $ip    Client IP address.
	 *
	 * @return bool True when allowed.
	 */
	private function consume_verify_limits( ?string $phone, string $ip ): bool {
		$identity = null === $phone
			? 'invalid:' . hash( 'sha256', $ip )
			: hash( 'sha256', $phone );

		$phone_ok  = $this->limiter->attempt( 'otp_verify:phone:' . $identity, AuthPolicy::PHONE_VERIFY_LIMIT, AuthPolicy::PHONE_VERIFY_WINDOW );
		$ip_ok     = $this->limiter->attempt( 'otp_verify:ip:' . hash( 'sha256', $ip ), AuthPolicy::IP_VERIFY_LIMIT, AuthPolicy::IP_VERIFY_WINDOW );
		$subnet_ok = $this->limiter->attempt( 'otp_verify:subnet:' . $this->subnet_key( $ip ), AuthPolicy::SUBNET_VERIFY_LIMIT, AuthPolicy::SUBNET_VERIFY_WINDOW );
		$global_ok = $this->limiter->attempt( 'otp_verify:global', AuthPolicy::GLOBAL_VERIFY_LIMIT, AuthPolicy::GLOBAL_VERIFY_WINDOW );

		return $phone_ok && $ip_ok && $subnet_ok && $global_ok;
	}

	/**
	 * Normalize Persian/Arabic digits and whitespace in a submitted OTP.
	 *
	 * @param string $code Raw code input.
	 *
	 * @return string Either six ASCII digits or an empty string.
	 */
	private static function normalize_code( string $code ): string {
		$digits = PhoneNumber::ascii_digits( trim( $code ) );
		$digits = (string) preg_replace( '/\s+/u', '', $digits );

		return 1 === preg_match( '/^\d{6}$/', $digits ) ? $digits : '';
	}

	/**
	 * Derive a subnet key from a client IP.
	 *
	 * IPv4 is masked to /24; IPv6 is masked to /64. This provides an
	 * additional rate-limit layer that cannot be bypassed by rotating IPs
	 * inside the same subnet (common with cloud ranges and botnets).
	 *
	 * @param string $ip Validated IP address.
	 *
	 * @return string Subnet key (e.g. "192.168.1.0/24" or "2001:db8::/64").
	 */
	private function subnet_key( string $ip ): string {
		$binary = @inet_pton( $ip );
		if ( false === $binary || '' === $binary ) {
			return 'invalid:' . hash( 'sha256', $ip );
		}

		$bits = 8 * strlen( $binary );
		// 32 for IPv4, 128 for IPv6.
		$mask = 32 === $bits ? 24 : ( 128 === $bits ? 64 : $bits );
		$len  = strlen( $binary );

		$masked = '';
		$full   = intdiv( $mask, 8 );
		$rem    = $mask % 8;

		for ( $i = 0; $i < $len; $i++ ) {
			$byte = ord( $binary[ $i ] );
			if ( $i < $full ) {
				$masked .= chr( $byte );
			} elseif ( $i === $full && $rem > 0 ) {
				$masked .= chr( $byte & ( 0xFF << ( 8 - $rem ) & 0xFF ) );
			} else {
				$masked .= "\x00";
			}
		}

		$network = inet_ntop( $masked );
		if ( false === $network ) {
			return 'invalid:' . hash( 'sha256', $ip );
		}

		return $network . '/' . $mask;
	}
}
