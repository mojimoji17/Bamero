<?php
/**
 * Title: No search results
 * Slug: bamero/no-search-results
 * Inserter: no
 *
 * @package Bamero\Theme
 */

$bamero_shop_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
?>
<!-- wp:paragraph -->
<p><?php echo esc_html__( 'نتیجه‌ای یافت نشد.', 'bamero' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><?php echo esc_html__( 'واژه‌های کمتری امتحان کنید یا از', 'bamero' ); ?> <a href="<?php echo esc_url( $bamero_shop_url ); ?>"><?php echo esc_html__( 'فهرست محصولات بامرو', 'bamero' ); ?></a> <?php echo esc_html__( 'بازدید کنید.', 'bamero' ); ?></p>
<!-- /wp:paragraph -->
