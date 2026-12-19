<?php
/**
 * Deterministic SMS provider double for bamero-auth tests.
 *
 * Records every attempted send. No real SMS or network call is made.
 *
 * @package Bamero\Tests\Support
 */

declare(strict_types=1);

namespace Bamero\Tests\Support;

use Bamero\Auth\SmsProvider;

final class FakeSmsProvider implements SmsProvider {

	/** @var list<array{phone: string, code: string}> */
	public array $sent = array();

	/** Whether send_otp() reports success. */
	public bool $succeeds = true;

	/** Optional exception thrown instead of returning. */
	public ?\Throwable $throws = null;

	public function send_otp( string $phone, string $code ): bool {
		$this->sent[] = array(
			'phone' => $phone,
			'code'  => $code,
		);

		if ( null !== $this->throws ) {
			throw $this->throws;
		}

		return $this->succeeds;
	}

	/**
	 * Last code sent to a phone, or '' when none.
	 *
	 * @param string $phone Normalized phone.
	 * @return string
	 */
	public function last_code( string $phone = '' ): string {
		for ( $index = count( $this->sent ) - 1; $index >= 0; --$index ) {
			if ( '' === $phone || $this->sent[ $index ]['phone'] === $phone ) {
				return $this->sent[ $index ]['code'];
			}
		}

		return '';
	}
}
