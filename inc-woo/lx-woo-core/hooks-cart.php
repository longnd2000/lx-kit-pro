<?php
/**
 * LX Woo Cart Hooks
 * 
 * Custom hooks and layout modifications for Cart page.
 * 
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Check whether the standalone Cart page (/cart) is disabled in LX Woo Settings.
 *
 * Only applies in standard B2C mode (B2B, CF7, and BCT modes manage their own redirects).
 *
 * @return bool
 */
function lx_woo_is_cart_page_disabled() {
    if (!class_exists('WooCommerce')) {
        return false;
    }

    $raw = function_exists('lx_get_field')
        ? lx_get_field('lx_woo_disable_cart_page', 'option')
        : (function_exists('get_field') ? get_field('lx_woo_disable_cart_page', 'option') : get_option('options_lx_woo_disable_cart_page', 0));

    if (empty($raw)) {
        return false;
    }

    $site_mode = function_exists('lx_get_field')
        ? (string) lx_get_field('lx_woo_site_mode', 'option')
        : (function_exists('get_field') ? (string) get_field('lx_woo_site_mode', 'option') : (string) get_option('options_lx_woo_site_mode', 'b2c'));

    if ($site_mode !== '' && $site_mode !== 'b2c') {
        return false;
    }

    return true;
}

/**
 * Redirect /cart requests directly to /checkout when the Cart page is disabled.
 */
function lx_woo_redirect_cart_to_checkout() {
    if (is_admin() || wp_doing_ajax() || !lx_woo_is_cart_page_disabled()) {
        return;
    }

    if (!function_exists('is_cart') || !is_cart()) {
        return;
    }

    $cart_page_id     = function_exists('wc_get_page_id') ? (int) wc_get_page_id('cart') : 0;
    $checkout_page_id = function_exists('wc_get_page_id') ? (int) wc_get_page_id('checkout') : 0;
    if ($cart_page_id > 0 && $cart_page_id === $checkout_page_id) {
        return;
    }

    $checkout_url = function_exists('wc_get_checkout_url') ? wc_get_checkout_url() : '';
    if ($checkout_url === '') {
        return;
    }

    if (has_action('litespeed_control_set_nocache')) {
        do_action('litespeed_control_set_nocache', 'LX cart disabled redirect');
    }

    nocache_headers();
    wp_safe_redirect($checkout_url, 301);
    exit;
}
add_action('template_redirect', 'lx_woo_redirect_cart_to_checkout', 10);

/**
 * Prevent WooCommerce from redirecting an empty /checkout back to /cart (avoids redirect loop).
 *
 * @param bool $redirect Whether WooCommerce should redirect empty cart checkouts.
 * @return bool
 */
function lx_woo_prevent_empty_checkout_cart_redirect($redirect) {
    if (lx_woo_is_cart_page_disabled()) {
        return false;
    }
    return $redirect;
}
add_filter('woocommerce_checkout_redirect_empty_cart', 'lx_woo_prevent_empty_checkout_cart_redirect', 999);

/**
 * Point wc_get_cart_url() to Checkout URL on frontend when Cart page is disabled.
 *
 * @param string $url Cart URL.
 * @return string
 */
function lx_woo_filter_cart_url_to_checkout($url) {
    static $resolving = false;

    if ($resolving || (is_admin() && !wp_doing_ajax()) || !lx_woo_is_cart_page_disabled()) {
        return $url;
    }

    $resolving    = true;
    $checkout_url = function_exists('wc_get_checkout_url') ? wc_get_checkout_url() : '';
    $resolving    = false;

    return ($checkout_url !== '') ? $checkout_url : $url;
}
add_filter('woocommerce_get_cart_url', 'lx_woo_filter_cart_url_to_checkout', 999);

/**
 * Remove cross-sells display from cart collaterals
 */
remove_action('woocommerce_cart_collaterals', 'woocommerce_cross_sell_display');

/**
 * Wrap Cart Page in standard containers
 */
function lx_woo_before_cart() {
    echo '<section class="lx_section"><div class="container">';
    echo '<h1 class="lx_cart_title">' . esc_html__('Giỏ hàng', 'lx-landing') . '</h1>';
}
add_action('woocommerce_before_cart', 'lx_woo_before_cart', 5);

function lx_woo_after_cart() {
    echo '</div></section>';
}
add_action('woocommerce_after_cart', 'lx_woo_after_cart', 30);

/**
 * Translate empty cart message to Vietnamese
 */
function lx_woo_empty_cart_message($message) {
    return __('Chưa có sản phẩm nào trong giỏ hàng.', 'lx-landing');
}
add_filter('woocommerce_empty_cart_message', 'lx_woo_empty_cart_message', 999);

/**
 * Update cart count dynamically via AJAX
 */
function lx_woo_cart_count_fragments($fragments) {
    ob_start();
    $count = WC()->cart->get_cart_contents_count();
    ?>
    <span class="lx-cart-count <?php echo ($count > 0) ? 'has-items' : ''; ?>"><?php echo esc_html($count); ?></span>
    <?php
    $fragments['span.lx-cart-count'] = ob_get_clean();

    // Include the mini cart dropdown fragment
    ob_start();
    lx_woo_render_mini_cart_dropdown();
    $fragments['div.lx_mini_cart_dropdown'] = ob_get_clean();

    // Include the floating cart fragment
    if (function_exists('lx_woo_render_floating_cart_dropdown')) {
        ob_start();
        lx_woo_render_floating_cart_dropdown();
        $fragments['div.lx_floating_cart_dropdown'] = ob_get_clean();
    }

    return $fragments;
}
add_filter('woocommerce_add_to_cart_fragments', 'lx_woo_cart_count_fragments');

