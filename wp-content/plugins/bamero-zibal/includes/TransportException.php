<?php
/**
 * Bamero — transport-level failure exception for the Zibal client.
 *
 * @package Bamero\Zibal
 */

declare(strict_types=1);

namespace Bamero\Zibal;

/**
 * Failure raised by the HTTP transport layer rather than by Zibal itself.
 *
 * Carries no Zibal `result` code: it means the request never produced a
 * usable reply, so the caller has no gateway answer to interpret at all.
 * Extends RuntimeException so a transport failure and a programming error
 * can both be caught with `catch ( \Throwable )` without losing the type.
 */
final class TransportException extends \RuntimeException {
}
