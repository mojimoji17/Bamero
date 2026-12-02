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

	public function log( string $level, string $message, array $context = array() ): void {
		$this->records[] = $level . '|' . $message;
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
