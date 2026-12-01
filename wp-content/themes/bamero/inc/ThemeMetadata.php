<?php
/**
 * Bamero — deterministic theme metadata and configuration helpers.
 *
 * @package Bamero\Theme
 */

declare(strict_types=1);

namespace Bamero\Theme;

final class ThemeMetadata {

	public const DEFAULT_VERSION   = '0.1.0';
	public const TEXT_DOMAIN       = 'bamero';
	public const CHILD_TEXT_DOMAIN = 'bamero-child';

	/**
	 * Normalize a raw theme version header value (e.g. from WP_Theme::get('Version'))
	 * into a non-empty string safe for wp_enqueue_style().
	 */
	public static function normalize_version( mixed $raw_version, string $fallback = self::DEFAULT_VERSION ): string {
		if ( ! is_string( $raw_version ) ) {
			return $fallback;
		}

		$trimmed = trim( $raw_version );

		return '' !== $trimmed ? $trimmed : $fallback;
	}

	/**
	 * WordPress and WooCommerce theme support features registered by Bamero.
	 *
	 * @return list<string>
	 */
	public static function theme_supports(): array {
		return array(
			'wp-block-styles',
			'responsive-embeds',
			'woocommerce',
			'wc-product-gallery-zoom',
			'wc-product-gallery-lightbox',
			'wc-product-gallery-slider',
		);
	}

	/**
	 * Validate a WordPress block theme.json payload at compile/test time.
	 */
	public static function validate_theme_json( string $json ): bool {
		try {
			$decoded = json_decode( $json, true, 512, JSON_THROW_ON_ERROR );
		} catch ( \JsonException ) {
			return false;
		}

		if ( ! is_array( $decoded ) ) {
			return false;
		}

		$version = $decoded['version'] ?? null;
		if ( ! is_int( $version ) || ( 2 !== $version && 3 !== $version ) ) {
			return false;
		}

		if ( isset( $decoded['settings'] ) && ! is_array( $decoded['settings'] ) ) {
			return false;
		}

		if ( isset( $decoded['styles'] ) && ! is_array( $decoded['styles'] ) ) {
			return false;
		}

		return true;
	}
}
