<?php
/**
 * Quantity increment and decrement controls for WooCommerce inputs.
 *
 * @package LXLanding
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Load the theme-owned quantity controls and prevent the legacy plugin assets
 * from binding duplicate click handlers while it is still active.
 */
function lx_woo_enqueue_quantity_increment() {
    if (is_admin() || (function_exists('lx_woo_ui_is_woo_page') && !lx_woo_ui_is_woo_page())) {
        return;
    }
    wp_dequeue_script('wcqib-js');
    wp_deregister_script('wcqib-js');
    wp_dequeue_style('wcqib-css');
    wp_deregister_style('wcqib-css');

    $script_path = LX_WOO_PATH . 'assets/js/quantity-increment.js';
    $script_url  = LX_WOO_URL . 'assets/js/quantity-increment.js';
    $version     = file_exists($script_path) ? filemtime($script_path) : CHILD_THEME_VERSION;

    wp_enqueue_script(
        'lx-woo-quantity-increment',
        $script_url,
        ['jquery'],
        $version,
        true
    );
}
add_action('wp_enqueue_scripts', 'lx_woo_enqueue_quantity_increment', 100);

