<?php
/**
 * LX Woo Thank You Page Hooks
 * 
 * Customizes the Order Received page.
 * 
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Wrap Thank You page in lx_section container
 */
add_action('woocommerce_before_thankyou', 'lx_thankyou_wrapper_start', 5);
function lx_thankyou_wrapper_start() {
    echo '<section class="lx_section lx_thankyou_section"><div class="container">';
    echo '<div class="lx_thankyou_inner">';
    echo '<div class="lx_thankyou_header">';
    echo '<div class="lx_thankyou_icon">
        <svg width="64" height="64" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
            <circle cx="32" cy="32" r="32" fill="#2ecc71"/>
            <path d="M18 32L28 42L46 24" stroke="white" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
    </div>';
    echo '<h1 class="lx_thankyou_title">' . __('Cảm ơn bạn đã đặt hàng!', 'lx-landing') . '</h1>';
    echo '<p class="lx_thankyou_subtitle">' . __('Đơn hàng của bạn đã được nhận và đang được xử lý.', 'lx-landing') . '</p>';
    echo '</div>';
}

add_action('woocommerce_thankyou', 'lx_thankyou_wrapper_end', 999);
function lx_thankyou_wrapper_end() {
    echo '</div></div></section>'; // Close lx_thankyou_inner, container, lx_section
}

/**
 * Add a "Continue Shopping" button after the order details
 */
add_action('woocommerce_thankyou', 'lx_thankyou_continue_shopping', 20);
function lx_thankyou_continue_shopping($order_id) {
    echo '<div class="lx_thankyou_actions">';
    echo '<a href="' . esc_url(apply_filters('woocommerce_return_to_shop_redirect', wc_get_page_permalink('shop'))) . '" class="button lx_button_primary">' . __('Tiếp tục mua sắm', 'lx-landing') . '</a>';
    echo '</div>';
}
