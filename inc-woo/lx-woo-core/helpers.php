<?php
/**
 * LX Woo Helper Functions
 * 
 * General utility functions for WooCommerce data handling.
 * 
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Get formatted price with currency
 */
function lx_woo_get_product_price($product_id) {
    $product = wc_get_product($product_id);
    if (!$product) return '';
    return $product->get_price_html();
}

/**
 * Get Sale Percentage
 */
function lx_woo_get_sale_percentage($product_id) {
    $product = wc_get_product($product_id);
    if (!$product || !$product->is_on_sale()) return 0;

    $regular_price = (float) $product->get_regular_price();
    $sale_price    = (float) $product->get_sale_price();

    if ($regular_price > 0) {
        return round((($regular_price - $sale_price) / $regular_price) * 100);
    }
    return 0;
}

/**
 * Check if product is new (added within last 7 days)
 */
function lx_woo_is_new_product($product_id, $days = 7) {
    $product = wc_get_product($product_id);
    if (!$product) return false;

    $created_date = $product->get_date_created();
    if (!$created_date) return false;

    $threshold = time() - ($days * 24 * 60 * 60);
    return $created_date->getTimestamp() > $threshold;
}

/**
 * Check whether product reviews are enabled in LX Woo Settings & WooCommerce.
 */
function lx_woo_is_reviews_enabled() {
    return get_option('woocommerce_enable_reviews', 'yes') === 'yes';
}
