<?php
/**
 * Hashed, single-use, rate-limited OTP challenge and resend-cooldown storage.
 *
 * @package Bamero\Auth
 */

declare(strict_types=1);

namespace Bamero\Auth;

/**
 * Stores only HMAC-SHA256 OTP verifiers in WordPress options.
 *
 * Challenges are keyed by a hash of purpose and normalized phone number; the
 * plaintext OTP and raw phone number are never stored in the option value.
 * Consume and resend reservation run inside an atomic OptionLock so two
 * concurrent requests cannot both verify or both send.
 */
final class OtpChallengeStore {

	private const CHALLENGE_PREFIX = 'bamero_auth_challenge_';
	private const COOLDOWN_PREFIX  = 'bamero_auth_cooldown_';

	/**
	 * Clock returning Unix time.
	 *
	 * @var \Closure(): int
	 */
	private readonly \Closure $clock;

	/**
	 * Create an OTP challenge store.
	 *
	 * @param OptionLock    $locks Option lock for atomic sections.
	 * @param callable|null $clock Optional clock returning Unix time.
	 */
	public function __construct(
		private readonly OptionLock $locks,
		?callable $clock = null,
	) {
		$this->clock = null === $clock ? static fn (): int => time() : \Closure::fromCallable( $clock );
	}

	/**
	 * Reserve the resend cooldown atomically before contacting the provider.
	 *
	 * @param string   $purpose   Purpose binding (auth or phone_change).
	 * @param string   $phone     Normalized 09XXXXXXXXX mobile number.
	 * @param int      $cooldown  Cooldown seconds.
	 * @param int|null $now       Optional current Unix time.
	 *
	 * @return string One of allowed, cooldown or locked.
	 */
	public function reserve_send( string $purpose, string $phone, int $cooldown, ?int $now = null ): string {
		$now      = $now ?? ( $this->clock )();
		$identity = self::identity( $purpose, $phone );
		$option   = self::COOLDOWN_PREFIX . $identity;
		$scope    = 'otp:send:' . $identity;
		$lock     = $this->locks->acquire( $scope, AuthPolicy::LOCK_TTL );

		if ( null === $lock ) {
			return 'locked';
		}

		try {
			$until = (int) get_option( $option, 0 );
			if ( $until > $now ) {
				return 'cooldown';
			}

			update_option( $option, $now + $cooldown, false );

			return 'allowed';
		} finally {
			$this->locks->release( $scope, $lock );
		}
	}

	/**
	 * Store a fresh HMAC-hashed challenge, replacing any earlier one.
	 *
	 * @param string   $purpose      Purpose binding.
	 * @param string   $phone        Normalized mobile number.
	 * @param string   $code         Plaintext OTP (hashed before storage).
	 * @param int      $ttl          Challenge lifetime in seconds.
	 * @param int      $max_attempts Maximum verification attempts.
	 * @param int|null $now          Optional current Unix time.
	 *
	 * @return bool True when stored.
	 */
	public function store( string $purpose, string $phone, string $code, int $ttl, int $max_attempts, ?int $now = null ): bool {
		$now      = $now ?? ( $this->clock )();
		$identity = self::identity( $purpose, $phone );
		$option   = self::CHALLENGE_PREFIX . $identity;
		$scope    = 'otp:store:' . $identity;
		$lock     = $this->locks->acquire( $scope, AuthPolicy::LOCK_TTL );

		if ( null === $lock ) {
			return false;
		}

		try {
			$record = array(
				'hash'         => self::hash_code( $purpose, $phone, $code ),
				'purpose'      => $purpose,
				'expires'      => $now + $ttl,
				'attempts'     => 0,
				'max_attempts' => $max_attempts,
			);

			return update_option( $option, $record, false );
		} finally {
			$this->locks->release( $scope, $lock );
		}
	}

	/**
	 * Remove a pending challenge (for example after a provider failure).
	 *
	 * @param string $purpose Purpose binding.
	 * @param string $phone   Normalized mobile number.
	 *
	 * @return void
	 */
	public function discard( string $purpose, string $phone ): void {
		$option = self::CHALLENGE_PREFIX . self::identity( $purpose, $phone );
		delete_option( $option );
	}

	/**
	 * Verify and atomically consume a challenge.
	 *
	 * @param string   $purpose Purpose binding.
	 * @param string   $phone   Normalized mobile number.
	 * @param string   $code    Submitted OTP digits.
	 * @param int|null $now     Optional current Unix time.
	 *
	 * @return string One of ok, invalid, expired, attempts_exhausted or locked.
	 */
	public function consume( string $purpose, string $phone, string $code, ?int $now = null ): string {
		$now      = $now ?? ( $this->clock )();
		$identity = self::identity( $purpose, $phone );
		$option   = self::CHALLENGE_PREFIX . $identity;
		$scope    = 'otp:verify:' . $identity;
		$lock     = $this->locks->acquire( $scope, AuthPolicy::LOCK_TTL );

		if ( null === $lock ) {
			return 'locked';
		}

		try {
			$record = get_option( $option, null );
			if ( ! is_array( $record ) ) {
				return 'invalid';
			}

			if ( (string) ( $record['purpose'] ?? '' ) !== $purpose ) {
				return 'invalid';
			}

			$expires = (int) ( $record['expires'] ?? 0 );
			if ( $expires <= $now ) {
				delete_option( $option );

				return 'expired';
			}

			$attempts = (int) ( $record['attempts'] ?? 0 );
			$max      = (int) ( $record['max_attempts'] ?? AuthPolicy::MAX_VERIFY_ATTEMPTS );

			if ( $attempts >= $max ) {
				delete_option( $option );

				return 'attempts_exhausted';
			}

			$expected = (string) ( $record['hash'] ?? '' );
			$provided = self::hash_code( $purpose, $phone, $code );

			if ( '' === $expected || ! hash_equals( $expected, $provided ) ) {
				++$attempts;
				if ( $attempts >= $max ) {
					delete_option( $option );
				} else {
					$record['attempts'] = $attempts;
					update_option( $option, $record, false );
				}

				return 'invalid';
			}

			// Require the delete to remove the row so a consumed code cannot be replayed.
			if ( ! delete_option( $option ) ) {
				return 'invalid';
			}

			return 'ok';
		} finally {
			$this->locks->release( $scope, $lock );
		}//end try
	}

	/**
	 * Stable HMAC identity for a purpose and phone.
	 *
	 * @param string $purpose Purpose binding.
	 * @param string $phone   Normalized mobile number.
	 *
	 * @return string Hex HMAC-SHA256 marker.
	 */
	private static function identity( string $purpose, string $phone ): string {
		return hash_hmac( 'sha256', $purpose . '|' . $phone, wp_salt( 'auth' ) );
	}

	/**
	 * HMAC-SHA256 hash of an OTP bound to its purpose and phone.
	 *
	 * @param string $purpose Purpose binding.
	 * @param string $phone   Normalized mobile number.
	 * @param string $code    Plaintext OTP.
	 *
	 * @return string Hex HMAC-SHA256.
	 */
	private static function hash_code( string $purpose, string $phone, string $code ): string {
		return hash_hmac( 'sha256', $purpose . '|' . $phone . '|' . $code, wp_salt( 'auth' ) );
	}
}
