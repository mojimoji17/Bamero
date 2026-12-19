<?php
/**
 * Iranian mobile number normalization and masking.
 *
 * @package Bamero\Auth
 */

declare(strict_types=1);

namespace Bamero\Auth;

/**
 * Normalizes Iranian mobile numbers to canonical 09XXXXXXXXX form.
 */
final class PhoneNumber {

	/**
	 * Convert Persian/Arabic digits to ASCII digits.
	 *
	 * @param string $value Raw input.
	 *
	 * @return string ASCII-digit string.
	 */
	public static function ascii_digits( string $value ): string {
		return strtr(
			$value,
			array(
				'۰' => '0',
				'۱' => '1',
				'۲' => '2',
				'۳' => '3',
				'۴' => '4',
				'۵' => '5',
				'۶' => '6',
				'۷' => '7',
				'۸' => '8',
				'۹' => '9',
				'٠' => '0',
				'١' => '1',
				'٢' => '2',
				'٣' => '3',
				'٤' => '4',
				'٥' => '5',
				'٦' => '6',
				'٧' => '7',
				'٨' => '8',
				'٩' => '9',
			)
		);
	}

	/**
	 * Normalize an Iranian mobile number to 09XXXXXXXXX, or null when invalid.
	 *
	 * Accepts Persian/Arabic digits, spaces/dashes/parentheses, +98, 0098 and
	 * bare 98/9 prefixes. It never guesses a missing digit.
	 *
	 * @param string $raw Raw phone input.
	 *
	 * @return string|null Canonical 11-digit mobile number or null.
	 */
	public static function normalize( string $raw ): ?string {
		$value = trim( self::ascii_digits( $raw ) );
		$value = (string) preg_replace( '/[\s\-().]+/u', '', $value );

		if ( str_starts_with( $value, '+98' ) ) {
			$value = '0' . substr( $value, 3 );
		} elseif ( str_starts_with( $value, '0098' ) ) {
			$value = '0' . substr( $value, 4 );
		} elseif ( str_starts_with( $value, '98' ) && 12 === strlen( $value ) ) {
			$value = '0' . substr( $value, 2 );
		} elseif ( str_starts_with( $value, '9' ) && 10 === strlen( $value ) ) {
			$value = '0' . $value;
		}

		if ( 1 !== preg_match( '/^09\d{9}$/', $value ) ) {
			return null;
		}

		return $value;
	}

	/**
	 * Mask a phone number for logs and customer-facing summaries.
	 *
	 * @param string $phone Raw or normalized phone.
	 *
	 * @return string Masked value that never contains the full number.
	 */
	public static function mask( string $phone ): string {
		$normalized = self::normalize( $phone );
		$value      = null === $normalized ? trim( $phone ) : $normalized;

		$length = strlen( $value );
		if ( $length <= 4 ) {
			return '***';
		}

		// Never overlap the visible prefix and suffix on short raw input:
		// "12345" must not become "123445" (which reveals every digit twice).
		if ( $length <= 6 ) {
			return substr( $value, 0, 2 ) . str_repeat( '*', $length - 4 ) . substr( $value, -2 );
		}

		$hidden = $length - 6;

		return substr( $value, 0, 4 ) . str_repeat( '*', $hidden ) . substr( $value, -2 );
	}
}
