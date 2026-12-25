<?php
/**
 * WooCommerce Quick Buy Button & Redirection
 *
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Quick Buy Button for Single Product Page
 */
add_action('woocommerce_after_add_to_cart_button', 'lx_add_quick_buy_button');
function lx_add_quick_buy_button() {
    if (function_exists('lx_woo_is_not_declared_bct_mode') && lx_woo_is_not_declared_bct_mode()) {
        return;
    }
    global $product;
    if (!$product) return;
    if (empty($product->get_price()) || $product->get_price() == 0) {
        return;
    }

    $text = __('Mua ngay', 'lx-landing');

    echo '<button type="submit" name="lx_quick_buy_btn" value="' . esc_attr($product->get_id()) . '" class="single_add_to_cart_button button lx-quick-buy-btn" style="margin-left: 10px; background-color: var(--primary, #0d6efd); border-color: var(--primary, #0d6efd); color: #fff; border-radius: 99px; padding-left: 16px; padding-right: 16px;">' . esc_html($text) . '</button>';
}

/**
 * Append helper script to single product page footer to correctly inject add-to-cart ID on click
 */
add_action('wp_footer', 'lx_quick_buy_single_js');
function lx_quick_buy_single_js() {
    if (function_exists('lx_woo_is_not_declared_bct_mode') && lx_woo_is_not_declared_bct_mode()) {
        return;
    }
    if (is_product() || !empty($GLOBALS['lx_single_product_rendered'])) {
        ?>
        <script type="text/javascript">
            jQuery(document).ready(function($) {
                $('.lx-quick-buy-btn').on('click', function(e) {
                    var $form = $(this).closest('form.cart');
                    if ($form.length) {
                        // Append product ID to form if not present as hidden input (simple products)
                        if (!$form.find('input[name="add-to-cart"]').length) {
                            var product_id = $(this).val() || $form.find('button[name="add-to-cart"]').val();
                            if (product_id) {
                                $form.append('<input type="hidden" name="add-to-cart" value="' + product_id + '" />');
                            }
                        }
                        // Append quick buy marker so redirect is triggered
                        $form.append('<input type="hidden" name="lx_quick_buy" value="1" />');
                    }
                });
            });
        </script>
        <?php
    }
}

/**
 * Redirect to checkout if Quick Buy button was clicked
 */
add_filter('woocommerce_add_to_cart_redirect', 'lx_quick_buy_redirect', 99, 1);
function lx_quick_buy_redirect($url) {
    if (isset($_REQUEST['lx_quick_buy']) && $_REQUEST['lx_quick_buy']) {
        // Bỏ thông báo "đã được thêm vào giỏ hàng" khi bấm Mua ngay chuyển thẳng sang trang Thanh toán
        if (function_exists('WC') && WC()->session) {
            $notices = WC()->session->get('wc_notices', array());
            if (is_array($notices) && !empty($notices['success'])) {
                unset($notices['success']);
                WC()->session->set('wc_notices', $notices);
            }
        }
        return wc_get_checkout_url();
    }
    return $url;
}
