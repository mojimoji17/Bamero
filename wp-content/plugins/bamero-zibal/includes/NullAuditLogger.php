<?php
/**
 * Bamero — audit logger that records nothing.
 *
 * @package Bamero\Zibal
 */

declare(strict_types=1);

namespace Bamero\Zibal;

// No ABSPATH guard: this class is the PaymentProcessor constructor DEFAULT,
// so PHPUnit autoloads it on every PaymentProcessorTest. An `exit` here ends
// the process with code 0 after the PHPUnit header - CI reports green while
// running zero tests. Mirrors PaymentProcessor.php / OrderGatewayPort.php.

/**
 * Used wherever no logger was supplied, so PaymentProcessor never has to
 * branch on "is logging enabled" before writing an audit record.
 */
final class NullAuditLogger implements AuditLogger {

	public function log( string $level, string $message, array $context = array() ): void {
		// Intentionally empty: silence is the contract of this implementation.
	}
}
