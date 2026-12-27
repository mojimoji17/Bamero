<?php
/**
 * Title: No results
 * Slug: bamero/no-results
 * Inserter: no
 *
 * @package Bamero\Theme
 */

$bamero_shop_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
?>
<!-- wp:paragraph -->
<p><?php echo esc_html__( 'موردی یافت نشد.', 'bamero' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><?php echo esc_html__( 'عبارت دیگری را جستجو کنید یا از', 'bamero' ); ?> <a href="<?php echo esc_url( $bamero_shop_url ); ?>"><?php echo esc_html__( 'فهرست محصولات بامرو', 'bamero' ); ?></a> <?php echo esc_html__( 'بازدید کنید.', 'bamero' ); ?></p>
<!-- /wp:paragraph -->
