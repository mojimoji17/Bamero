<?php
/**
 * Bamero parent block theme bootstrap.
 *
 * @package Bamero\Theme
 */

declare(strict_types=1);

use Bamero\Theme\ThemeMetadata;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( ThemeMetadata::class ) ) {
	require_once __DIR__ . '/inc/ThemeMetadata.php';
}

/**
 * Register core block and WooCommerce theme support declarations.
 */
function bamero_theme_setup(): void {
	load_theme_textdomain( ThemeMetadata::TEXT_DOMAIN, get_template_directory() . '/languages' );

	foreach ( ThemeMetadata::theme_supports() as $feature ) {
		add_theme_support( $feature );
	}
}
add_action( 'after_setup_theme', 'bamero_theme_setup' );

/**
 * Enqueue parent theme stylesheet with deterministic version fallback.
 */
function bamero_enqueue_styles(): void {
	$version = ThemeMetadata::normalize_version( wp_get_theme( get_template() )->get( 'Version' ) );

	wp_enqueue_style(
		'bamero-style',
		get_template_directory_uri() . '/style.css',
		array(),
		$version
	);
}
add_action( 'wp_enqueue_scripts', 'bamero_enqueue_styles' );
