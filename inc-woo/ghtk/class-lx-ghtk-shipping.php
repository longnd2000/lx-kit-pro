<?php
/**
 * LX Kit Pro — WooCommerce Shipping Method Bootstrap: GHTK
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_GHTK_Shipping_Bootstrap
{
    public static function init()
    {
        add_action('woocommerce_shipping_init', [__CLASS__, 'define_shipping_method']);
        add_filter('woocommerce_shipping_methods', [__CLASS__, 'register_shipping_method']);
        add_filter('woocommerce_package_rates', [__CLASS__, 'maybe_auto_inject_rate'], 21, 2);
        add_filter('woocommerce_cart_shipping_packages', [__CLASS__, 'append_quote_cache_context'], 21);
        add_filter('woocommerce_no_shipping_available_html', [__CLASS__, 'custom_no_shipping_message'], 21);
        add_filter('woocommerce_cart_no_shipping_available_html', [__CLASS__, 'custom_no_shipping_message'], 21);
        add_action('update_option_options_lx_woo_ghtk_enable', [__CLASS__, 'refresh_wc_shipping_cache']);
        add_action('add_option_options_lx_woo_ghtk_enable', [__CLASS__, 'refresh_wc_shipping_cache']);
        add_action('update_option_options_lx_woo_ghtk_transport', [__CLASS__, 'refresh_wc_shipping_cache']);
        add_action('update_option_options_lx_woo_ghtk_is_freeship', [__CLASS__, 'refresh_wc_shipping_cache']);
        add_action('update_option_options_lx_woo_ghtk_insurance_enable', [__CLASS__, 'refresh_wc_shipping_cache']);
    }

    public static function refresh_wc_shipping_cache()
    {
        if (class_exists('WC_Cache_Helper')) {
            WC_Cache_Helper::get_transient_version('shipping', true);
        }
        delete_transient('wc_shipping_method_count');
    }

    public static function define_shipping_method()
    {
        if (class_exists('LX_WC_Shipping_GHTK') || !class_exists('WC_Shipping_Method')) {
            return;
        }
        $file = __DIR__ . '/class-lx-wc-shipping-ghtk.php';
        if (file_exists($file)) {
            require_once $file;
        }
    }

    public static function register_shipping_method($methods)
    {
        $methods['lx_ghtk'] = 'LX_WC_Shipping_GHTK';
        return $methods;
    }

    /**
     * Tự động chèn GHTK vào Checkout khi bật GHTK (hoạt động cả nội thành lẫn toàn quốc).
     */
    public static function maybe_auto_inject_rate($rates, $package)
    {
        if (empty(lx_ghtk_get_opt('lx_woo_ghtk_enable', 0))) {
            return $rates;
        }

        foreach ((array) $rates as $rate) {
            if (is_object($rate) && method_exists($rate, 'get_method_id') && $rate->get_method_id() === 'lx_ghtk') {
                return $rates;
            }
        }

        self::define_shipping_method();
        if (!class_exists('LX_WC_Shipping_GHTK')) {
            return $rates;
        }

        $method    = new LX_WC_Shipping_GHTK(0);
        $new_rates = $method->get_rates_for_package($package);
        if (!empty($new_rates)) {
            $rates = $rates + $new_rates;
        }

        return $rates;
    }

    public static function append_quote_cache_context($packages)
    {
        if (empty(lx_ghtk_get_opt('lx_woo_ghtk_enable', 0)) || !is_array($packages)) {
            return $packages;
        }
        $transport = (string) lx_ghtk_get_opt('lx_woo_ghtk_transport', 'road');
        $freeship  = !empty(lx_ghtk_get_opt('lx_woo_ghtk_is_freeship', 0)) ? '1' : '0';
        $insurance = !empty(lx_ghtk_get_opt('lx_woo_ghtk_insurance_enable', 1)) ? '1' : '0';
        $pick_id   = (string) lx_ghtk_get_opt('lx_woo_ghtk_pick_address_id', '');
        foreach ($packages as $i => $pkg) {
            $packages[$i]['lx_ghtk_cfg'] = $transport . '|' . $freeship . '|' . $insurance . '|' . $pick_id;
        }
        return $packages;
    }

    public static function custom_no_shipping_message($html)
    {
        if (empty(lx_ghtk_get_opt('lx_woo_ghtk_enable', 0)) || !function_exists('WC') || !WC()->session) {
            return $html;
        }
        $last = WC()->session->get('lx_ghtk_last_quote');
        if (is_array($last) && !empty($last['message']) && in_array($last['status'] ?? '', ['incomplete', 'error'], true)) {
            return '<span class="lx-ghtk-no-rate-msg" style="display:block;color:#b45309;font-size:13px;line-height:1.45;">' . esc_html($last['message']) . '</span>';
        }
        return $html;
    }
}
