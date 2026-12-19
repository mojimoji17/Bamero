<?php
/**
 * Melipayamak REST SendOtp adapter.
 *
 * @package Bamero\Auth
 */

declare(strict_types=1);

namespace Bamero\Auth;

/**
 * Sends OTPs through Melipayamak's documented REST SendOtp endpoint.
 *
 * Endpoint and field names follow Melipayamak's published REST documentation
 * (`/api/SendSMS/SendOtp` with username/password/to/from/code). The exact
 * success payload, sender line, credentials and staging behavior remain
 * UNKNOWN until an authorized staging account is verified; this adapter fails
 * closed unless the response explicitly reports RetStatus 1.
 */
final class MelipayamakProvider implements SmsProvider {

	/** Documented REST endpoint. */
	public const ENDPOINT = 'https://rest.payamak-panel.com/api/SendSMS/SendOtp';

	/**
	 * Bind server-side credentials and sender line.
	 *
	 * @param string $username Melipayamak username from server-side config.
	 * @param string $password Melipayamak password from server-side config.
	 * @param string $sender   Approved sender line from server-side config.
	 * @param string $endpoint HTTPS endpoint URL.
	 */
	public function __construct(
		private readonly string $username,
		private readonly string $password,
		private readonly string $sender,
		private readonly string $endpoint = self::ENDPOINT,
	) {
	}

	/**
	 * Build the provider from server-side WordPress constants.
	 *
	 * Expected constants (wp-config.php/deployment secrets, never committed):
	 * BAMERO_MELIPAYAMAK_USERNAME, BAMERO_MELIPAYAMAK_PASSWORD,
	 * BAMERO_MELIPAYAMAK_SENDER.
	 *
	 * @return self Provider that fails closed when constants are absent.
	 */
	public static function from_wordpress(): self {
		$username = defined( 'BAMERO_MELIPAYAMAK_USERNAME' ) ? (string) constant( 'BAMERO_MELIPAYAMAK_USERNAME' ) : '';
		$password = defined( 'BAMERO_MELIPAYAMAK_PASSWORD' ) ? (string) constant( 'BAMERO_MELIPAYAMAK_PASSWORD' ) : '';
		$sender   = defined( 'BAMERO_MELIPAYAMAK_SENDER' ) ? (string) constant( 'BAMERO_MELIPAYAMAK_SENDER' ) : '';

		return new self( $username, $password, $sender );
	}

	/**
	 * Whether all server-side provider settings are present.
	 *
	 * @return bool
	 */
	public function is_configured(): bool {
		return '' !== trim( $this->username ) && '' !== trim( $this->password ) && '' !== trim( $this->sender );
	}

	/**
	 * Send a one-time password.
	 *
	 * @param string $phone Normalized 09XXXXXXXXX mobile number.
	 * @param string $code  Six-digit OTP.
	 *
	 * @return bool True only on an explicit provider success response.
	 */
	public function send_otp( string $phone, string $code ): bool {
		if ( ! $this->is_configured() || 1 !== preg_match( '#^https://#i', $this->endpoint ) ) {
			return false;
		}

		if ( 1 !== preg_match( '/^09\d{9}$/', $phone ) || 1 !== preg_match( '/^\d{6}$/', $code ) ) {
			return false;
		}

		$response = wp_remote_post(
			$this->endpoint,
			array(
				'timeout'   => 10,
				'sslverify' => true,
				'body'      => array(
					'username' => $this->username,
					'password' => $this->password,
					'to'       => $phone,
					'from'     => $this->sender,
					'code'     => $code,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$status = wp_remote_retrieve_response_code( $response );
		if ( $status < 200 || $status >= 300 ) {
			return false;
		}

		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $decoded ) ) {
			return false;
		}

		return isset( $decoded['RetStatus'] ) && 1 === (int) $decoded['RetStatus'];
	}
}
