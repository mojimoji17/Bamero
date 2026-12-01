<?php
/**
 * Bamero Child theme bootstrap.
 *
 * @package Bamero\Theme
 */

declare(strict_types=1);

use Bamero\Theme\ThemeMetadata;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( ThemeMetadata::class ) ) {
	require_once get_template_directory() . '/inc/ThemeMetadata.php';
}

/**
 * Enqueue child theme stylesheet after the parent stylesheet.
 */
function bamero_child_enqueue_styles(): void {
	$version = ThemeMetadata::normalize_version( wp_get_theme()->get( 'Version' ) );

	wp_enqueue_style(
		'bamero-child-style',
		get_stylesheet_uri(),
		array( 'bamero-style' ),
		$version
	);
}
add_action( 'wp_enqueue_scripts', 'bamero_child_enqueue_styles', 20 );
