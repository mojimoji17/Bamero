<?php
/**
 * Recording authentication audit sink for bamero-auth tests.
 *
 * @package Bamero\Tests\Support
 */

declare(strict_types=1);

namespace Bamero\Tests\Support;

use Bamero\Auth\AuthAuditLogger;

final class SpyAuthAuditLogger implements AuthAuditLogger {

	/** @var list<array{level: string, event: string, context: array<string, mixed>}> */
	public array $entries = array();

	public function log( string $level, string $event, array $context = array() ): void {
		$this->entries[] = array(
			'level'   => $level,
			'event'   => $event,
			'context' => $context,
		);
	}

	/**
	 * Events recorded at a given event name.
	 *
	 * @param string $event Event name.
	 * @return list<array{level: string, event: string, context: array<string, mixed>}>
	 */
	public function for_event( string $event ): array {
		return array_values(
			array_filter(
				$this->entries,
				static fn ( array $entry ): bool => $entry['event'] === $event
			)
		);
	}

	/**
	 * All values from every recorded context, flattened for leak assertions.
	 *
	 * @return list<mixed>
	 */
	public function context_values(): array {
		$values = array();
		$walk   = static function ( mixed $value ) use ( &$walk, &$values ): void {
			if ( is_array( $value ) ) {
				foreach ( $value as $item ) {
					$walk( $item );
				}

				return;
			}

			$values[] = $value;
		};

		foreach ( $this->entries as $entry ) {
			$walk( $entry['context'] );
		}

		return $values;
	}
}
