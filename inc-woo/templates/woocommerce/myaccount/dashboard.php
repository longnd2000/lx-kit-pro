<?php
/**
 * My Account dashboard.
 *
 * Overridden to remove default welcome text and only show custom hooks.
 *
 * @package Child_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * My Account dashboard.
 *
 * @since 2.6.0
 */
do_action( 'woocommerce_account_dashboard' );

/**
 * Deprecated list of action hooks.
 *
 * @since 2.6.0
 */
do_action( 'woocommerce_after_my_account' );
