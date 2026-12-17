<?php
/**
 * Plugin Name: Bamero Commerce
 * Plugin URI: https://github.com/mojimoji17/Bamero
 * Description: Bamero commerce domain services (currency conversion) shared across Bamero plugins.
 * Version: 0.1.0
 * Requires at least: 6.4
 * Requires PHP: 8.2
 * Author: Bamero Engineering
 * License: Proprietary
 * Text Domain: bamero-commerce
 *
 * @package Bamero\Commerce
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// Bamero\Commerce\RialConverter is also required directly by the
// bamero-zibal entrypoint so that the gateway stays loadable even when this
// plugin is not activated. require_once keeps the two paths idempotent.
require_once __DIR__ . '/includes/RialConverter.php';
require_once __DIR__ . '/includes/UnitPriceCalculator.php';
require_once __DIR__ . '/includes/CoverageCalculator.php';
require_once __DIR__ . '/includes/StorefrontIntegration.php';
