<?php
/**
 * Recording AuditLogger double for PaymentProcessor tests.
 *
 * @package Bamero\Tests\Support
 */

declare(strict_types=1);

namespace Bamero\Tests\Support;

use Bamero\Zibal\AuditLogger;

final class SpyAuditLogger implements AuditLogger {

	/**
	 * One entry per log() call, formatted "level|message" so assertions can
	 * check both without re-parsing the context.
	 *
	 * @var list<string>
	 */
	public array $records = array();

	/**
	 * The $context of every log() call, in call order.
	 *
	 * Kept separate from $records because some assertions care only about the
	 * message (most tests) and some must prove WHICH budget was exhausted -
	 * "rate limited" alone cannot tell a client_ip rejection from an order
	 * one (M-01).
	 *
	 * @var list<array<string, int|string|bool|null>>
	 */
	public array $contexts = array();

	public function log( string $level, string $message, array $context = array() ): void {
		$this->records[]  = $level . '|' . $message;
		$this->contexts[] = $context;
	}

	/**
	 * How many log() calls carried exactly $message.
	 *
	 * @param string $message Exact message to match, regardless of level.
	 *
	 * @return int
	 */
	public function count_for( string $message ): int {
		$count = 0;

		foreach ( $this->records as $record ) {
			$parts = explode( '|', $record, 2 );

			if ( ( $parts[1] ?? '' ) === $message ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * One field from the context of the FIRST log() call carrying $message.
	 *
	 * Returns null both when nothing matched and when the field was absent,
	 * so a caller asserting on it must already have asserted the count - which
	 * is the order these tests use.
	 *
	 * @param string $message Exact message to match, regardless of level.
	 * @param string $field   Context key, e.g. "scope".
	 *
	 * @return int|string|bool|null
	 */
	public function context_for( string $message, string $field ): int|string|bool|null {
		foreach ( $this->records as $index => $record ) {
			$parts = explode( '|', $record, 2 );

			if ( ( $parts[1] ?? '' ) === $message ) {
				return $this->contexts[ $index ][ $field ] ?? null;
			}
		}

		return null;
	}

	/**
	 * @return list<string>
	 */
	public function levels(): array {
		$levels = array();
		foreach ( $this->records as $record ) {
			$levels[] = explode( '|', $record, 2 )[0];
		}

		return $levels;
	}
}
