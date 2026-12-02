<?php
/**
 * Thrown by the wp_safe_redirect() stub in place of WordPress' `exit`.
 *
 * Real WordPress calls `wp_safe_redirect(); exit;`. PHPUnit cannot survive an
 * `exit`, so the stub records the URL and throws this instead. Note that
 * ZibalGateway wraps its first redirect in `catch ( \Throwable )`, which means
 * a throw there falls through to the next redirect - tests therefore assert on
 * WpStubs::first_redirect(), the URL the real code committed to.
 *
 * @package Bamero\Tests\Support
 */

declare(strict_types=1);

namespace Bamero\Tests\Support;

final class SimulatedExit extends \RuntimeException {

	public function __construct( public readonly string $location ) {
		parent::__construct( 'wp_safe_redirect() -> exit: ' . $location );
	}
}
