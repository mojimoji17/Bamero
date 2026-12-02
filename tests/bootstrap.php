<?php
/**
 * Bamero test bootstrap.
 *
 * Order matters: the composer autoloader must be in place BEFORE the WordPress
 * stubs are loaded, because wp-stubs.php references
 * Bamero\Tests\Support\WpStubs / SimulatedExit, which PSR-4 resolves.
 *
 * @package Bamero\Tests
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

// Declares ABSPATH plus the WP/WC functions and classes that
// wp-content/plugins/bamero-zibal resolves by global name. Without it,
// ZibalGateway.php cannot even be loaded outside WordPress.
require_once __DIR__ . '/Support/wp-stubs.php';
