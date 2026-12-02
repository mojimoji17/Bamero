<?php
/**
 * Bamero — callback rate limiting port.
 *
 * M-01 in docs/RELEASE-GATES.md: the wc-api callback
 * (?wc-api=bamero_zibal) is unauthenticated and reachable by anyone who can
 * guess an order id, so it needs a bound on how much work one caller can
 * make the store do. Left unbounded it is a disk-flood (one audit record per
 * rejected attempt) and, for an unpaid order whose trackId is known, an
 * outbound-amplification vector: PaymentProcessor::handle_callback() calls
 * Zibal /v1/verify once per request.
 *
 * The port keeps that policy out of WordPress so it can be unit-tested the
 * same way AuditLogger keeps payment decisions testable. The WordPress
 * implementation is TransientRateLimiter.
 *
 * @package Bamero\Zibal
 */

declare(strict_types=1);

namespace Bamero\Zibal;

// No ABSPATH guard: a pure interface, loaded by unit tests exactly like
// AuditLogger.php and OrderGatewayPort.php. An `exit` here would terminate
// PHPUnit with exit code 0 before any test ran - CI would report green
// having executed nothing (see G-01).

interface RateLimiter {

	/**
	 * Record one attempt against $key and report whether it is permitted.
	 *
	 * Recording and checking are deliberately the SAME call. A separate
	 * "peek" would be a check an attacker can repeat for free, because it
	 * would never consume budget.
	 *
	 * OWNERSHIP OF POLICY: the caller supplies $max_attempts, the
	 * implementation supplies only the mechanism (where counts are stored and
	 * when a window resets). The gateway owns the numbers because they are a
	 * product decision about how much inconvenience a payer may suffer -
	 * TransientRateLimiter must not be able to change them.
	 *
	 * The same $key MUST always be used with the same $max_attempts. Passing
	 * a larger maximum later would hand back budget the window already spent.
	 *
	 * Implementations MUST be fixed- or sliding-window counters that
	 * eventually reset. A limiter that never resets is a denial of service
	 * against the store's own customers, not against an attacker.
	 *
	 * @param string $key          Opaque bucket identifier. The caller prefixes
	 *                             the scope (e.g. "ip:", "order:") so
	 *                             independent budgets cannot collide.
	 * @param int    $max_attempts Attempts permitted inside one window for this
	 *                             key. Values below 1 are a programming error
	 *                             and MUST be rejected, not silently clamped.
	 *
	 * @return bool True when the attempt is inside the budget and may proceed;
	 *              false when the budget is exhausted and the caller must
	 *              reject the request.
	 */
	public function attempt( string $key, int $max_attempts ): bool;
}
