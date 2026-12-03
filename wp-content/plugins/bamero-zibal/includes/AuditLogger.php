<?php
/**
 * Bamero — payment audit log port.
 *
 * Audit logging is a Gate 3 deliverable (docs/RELEASE-GATES.md, H-02). The
 * port keeps PaymentProcessor free of WordPress so the decisions it records
 * stay unit-testable; the WordPress implementation is WcAuditLogger.
 *
 * @package Bamero\Zibal
 */

declare(strict_types=1);

namespace Bamero\Zibal;

// No ABSPATH guard: a pure interface, loaded by unit tests exactly like
// OrderGatewayPort.php. An `exit` on line 16 would kill PHPUnit mid-run and
// report green having executed nothing.

interface AuditLogger {

	/**
	 * Record one payment audit event.
	 *
	 * Implementations MUST NOT accept secrets (order keys, card data, gateway
	 * tokens) in $context - this record is written to disk.
	 *
	 * @param string                              $level   One of debug|info|warning|error.
	 * @param string                              $message Human readable event.
	 * @param array<string, int|string|bool|null> $context Structured non-secret fields.
	 *
	 * @return void
	 */
	public function log( string $level, string $message, array $context = array() ): void;
}
