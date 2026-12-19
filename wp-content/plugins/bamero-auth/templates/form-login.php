<?php
/**
 * WooCommerce my-account login template replaced by the SMS OTP panel.
 *
 * Substituted for woocommerce/myaccount/form-login.php through the
 * `wc_get_template` filter so customer login and registration use the
 * owner-approved Melipayamak SMS OTP flow (ADR-005) only.
 *
 * @package Bamero\Auth
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_before_customer_login_form' );
do_action( 'bamero_auth_login_panel' );
do_action( 'woocommerce_after_customer_login_form' );
