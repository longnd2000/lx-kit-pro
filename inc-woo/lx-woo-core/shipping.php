<?php

/**
 * LX Woo Default Shipping Module
 *
 * Registers a configurable flat-rate shipping method controlled from
 * LX Woo Settings -> Cài đặt chung (lx-woo-settings-general).
 *
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Check whether default LX Woo shipping is enabled.
 *
 * @return bool
 */
function lx_woo_is_shipping_enabled()
{
    return (bool) get_option('options_lx_woo_enable_shipping', false);
}

/**
 * Get the configured shipping fee per order (minimum 0).
 *
 * @return float
 */
function lx_woo_get_shipping_fee()
{
    $fee = get_option('options_lx_woo_shipping_fee', 0);
    if ($fee === '' || $fee === false || $fee === null || !is_numeric($fee)) {
        return 0.0;
    }
    return max(0.0, (float) $fee);
}

/**
 * Define the LX_Woo_Shipping_Method class once WooCommerce shipping is initialized.
 */
add_action('woocommerce_shipping_init', 'lx_woo_shipping_method_init');
function lx_woo_shipping_method_init()
{
    if (class_exists('LX_Woo_Shipping_Method') || !class_exists('WC_Shipping_Method')) {
        return;
    }

    class LX_Woo_Shipping_Method extends WC_Shipping_Method
    {
        /**
         * Constructor.
         *
         * @param int $instance_id Instance ID.
         */
        public function __construct($instance_id = 0)
        {
            parent::__construct($instance_id);

            $this->id                 = 'lx_shipping';
            $this->method_title       = __('Phí vận chuyển mặc định (LX Woo)', 'lx-landing');
            $this->method_description = __('Áp dụng phí vận chuyển mặc định cho mỗi đơn hàng từ LX Woo Settings.', 'lx-landing');
            $this->supports           = array();
            $this->enabled            = lx_woo_is_shipping_enabled() ? 'yes' : 'no';
            $this->title              = __('Phí vận chuyển', 'lx-landing');
        }

        /**
         * Calculate shipping rate for a package.
         *
         * @param array $package Cart package.
         */
        public function calculate_shipping($package = array())
        {
            if (!lx_woo_is_shipping_enabled()) {
                return;
            }

            $this->add_rate(array(
                'id'       => $this->id,
                'label'    => $this->title,
                'cost'     => lx_woo_get_shipping_fee(),
                'calc_tax' => 'per_order',
            ));
        }
    }
}

/**
 * Register LX Woo Shipping Method with WooCommerce.
 */
add_filter('woocommerce_shipping_methods', 'lx_woo_register_shipping_method');
function lx_woo_register_shipping_method($methods)
{
    $methods['lx_shipping'] = 'LX_Woo_Shipping_Method';
    return $methods;
}

/**
 * Include current LX shipping settings in shipping packages so WooCommerce's
 * session package hash automatically invalidates when settings change.
 */
add_filter('woocommerce_cart_shipping_packages', 'lx_woo_inject_shipping_package_hash_data');
function lx_woo_inject_shipping_package_hash_data($packages)
{
    $enabled = lx_woo_is_shipping_enabled() ? 1 : 0;
    $fee     = lx_woo_get_shipping_fee();

    foreach ($packages as $key => $package) {
        $packages[$key]['lx_shipping_enabled'] = $enabled;
        $packages[$key]['lx_shipping_fee']     = $fee;
    }

    return $packages;
}

/**
 * Make lx_shipping the default chosen shipping method when enabled.
 */
add_filter('woocommerce_shipping_chosen_method', 'lx_woo_default_chosen_shipping_method', 10, 3);
function lx_woo_default_chosen_shipping_method($default, $rates, $chosen_method)
{
    if (!lx_woo_is_shipping_enabled()) {
        return $default;
    }

    if (isset($rates['lx_shipping']) && (empty($chosen_method) || !isset($rates[$chosen_method]))) {
        return 'lx_shipping';
    }

    return $default;
}

/**
 * Translate / label the shipping row title as "Phí vận chuyển".
 */
add_filter('woocommerce_shipping_package_name', 'lx_woo_shipping_package_name', 10, 3);
function lx_woo_shipping_package_name($package_name, $i, $package)
{
    if (lx_woo_is_shipping_enabled()) {
        return __('Phí vận chuyển', 'lx-landing');
    }
    return __('Vận chuyển', 'lx-landing');
}

/**
 * Format shipping method label cleanly in order totals (including 0 cost).
 */
add_filter('woocommerce_cart_shipping_method_full_label', 'lx_woo_shipping_method_full_label', 10, 2);
function lx_woo_shipping_method_full_label($label, $method)
{
    if (!lx_woo_is_shipping_enabled() || $method->get_id() !== 'lx_shipping') {
        return $label;
    }

    $cost = (float) $method->cost;
    if (WC()->cart && WC()->cart->display_prices_including_tax()) {
        $cost += (float) $method->get_shipping_tax();
    }
    $price_html = wc_price($cost);

    // Count available rates in the first package to avoid duplicating the "Phí vận chuyển" label when single.
    $rate_count = 0;
    if (function_exists('WC') && WC()->shipping()) {
        $packages = WC()->shipping()->get_packages();
        if (!empty($packages[0]['rates']) && is_array($packages[0]['rates'])) {
            $rate_count = count($packages[0]['rates']);
        }
    }

    if ($rate_count <= 1) {
        return $price_html;
    }

    return esc_html($method->get_label()) . ': ' . $price_html;
}

/**
 * Hide Cart shipping calculator when using flat LX Woo shipping as the only rate.
 */
add_filter('woocommerce_shipping_show_shipping_calculator', 'lx_woo_hide_cart_shipping_calculator', 10, 3);
function lx_woo_hide_cart_shipping_calculator($show, $i, $package)
{
    if (lx_woo_is_shipping_enabled() && isset($package['rates']['lx_shipping']) && count($package['rates']) === 1) {
        return false;
    }
    return $show;
}

/**
 * Never display WooCommerce's "Ship to a different address?" / shipping address fields on Checkout.
 * Shipping applies to the order using the theme's configured checkout fields only.
 */
add_filter('woocommerce_cart_needs_shipping_address', 'lx_woo_disable_shipping_address_fields', 999);
function lx_woo_disable_shipping_address_fields($needs_address)
{
    if (lx_woo_is_shipping_enabled()) {
        return false;
    }
    return $needs_address;
}

/**
 * Hide WooCommerce's separate "Shipping address" block on Thank You / View Order / Email
 * for orders using lx_shipping (since only billing/custom checkout fields are used).
 */
add_filter('woocommerce_order_hide_shipping_address', 'lx_woo_hide_order_shipping_address', 10, 2);
function lx_woo_hide_order_shipping_address($hide, $order)
{
    $hide[] = 'lx_shipping';
    return $hide;
}

/**
 * Remove the redundant "via Phí vận chuyển" suffix on Thank You / View Order / Email.
 */
add_filter('woocommerce_order_shipping_to_display_shipped_via', 'lx_woo_remove_order_shipped_via', 10, 2);
function lx_woo_remove_order_shipped_via($shipped_via, $order) {
    if ($order instanceof WC_Order && $order->has_shipping_method('lx_shipping')) {
        return '';
    }
    return $shipped_via;
}

/**
 * Display 0 price cleanly instead of method name when lx_shipping cost is 0.
 */
add_filter('woocommerce_order_shipping_to_display', 'lx_woo_order_shipping_zero_display', 10, 3);
function lx_woo_order_shipping_zero_display($shipping, $order, $tax_display) {
    if ($order instanceof WC_Order && $order->has_shipping_method('lx_shipping') && (float) $order->get_shipping_total() == 0) {
        return wc_price(0, array('currency' => $order->get_currency()));
    }
    return $shipping;
}

/**
 * Remove the shipping estimate text under the shipping price on Cart page.
 */
add_filter('woocommerce_shipping_estimate_html', 'lx_woo_remove_cart_shipping_estimate_html');
function lx_woo_remove_cart_shipping_estimate_html($html)
{
    if (lx_woo_is_shipping_enabled()) {
        return '';
    }
    return $html;
}

/**
 * Ensure shipping method list inside order review / cart totals renders cleanly without bullet points.
 */
add_action('wp_head', 'lx_woo_shipping_inline_css');
function lx_woo_shipping_inline_css()
{
    if (!lx_woo_is_shipping_enabled()) {
        return;
    }
    if (!function_exists('is_checkout') || (!is_checkout() && !is_cart())) {
        return;
    }
?>
    <style>
        #shipping_method.woocommerce-shipping-methods {
            list-style: none !important;
            margin: 0 !important;
            padding: 0 !important;
        }

        #shipping_method.woocommerce-shipping-methods li {
            list-style: none !important;
            margin: 0 !important;
            padding: 0 !important;
        }

        #shipping_method.woocommerce-shipping-methods li label {
            margin: 0 !important;
            display: inline !important;
            font-weight: inherit !important;
            color: inherit !important;
            cursor: default;
        }

        .woocommerce-shipping-totals .woocommerce-shipping-destination {
            display: none !important;
        }
    </style>
<?php
}
