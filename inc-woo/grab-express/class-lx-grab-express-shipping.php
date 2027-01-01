<?php
/**
 * LX Kit Pro — WooCommerce Shipping Method Bootstrap: GrabExpress
 *
 * Đăng ký phương thức vận chuyển WC_Shipping_Method (`lx_grab_express`)
 * và tự động tính phí ship dựa trên Tỉnh/TP -> Xã/Phường -> Địa chỉ cụ thể.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Grab_Express_Shipping_Bootstrap
{
    public static function init()
    {
        add_action('woocommerce_shipping_init', [__CLASS__, 'define_shipping_method']);
        add_filter('woocommerce_shipping_methods', [__CLASS__, 'register_shipping_method']);
        add_filter('woocommerce_package_rates', [__CLASS__, 'maybe_auto_inject_rate'], 20, 2);
        add_filter('woocommerce_cart_shipping_packages', [__CLASS__, 'append_quote_cache_context'], 20);
        add_filter('woocommerce_no_shipping_available_html', [__CLASS__, 'custom_no_shipping_message'], 20);
        add_filter('woocommerce_cart_no_shipping_available_html', [__CLASS__, 'custom_no_shipping_message'], 20);
        add_action('update_option_options_lx_woo_grab_enable', [__CLASS__, 'refresh_wc_shipping_cache']);
        add_action('add_option_options_lx_woo_grab_enable', [__CLASS__, 'refresh_wc_shipping_cache']);
        add_action('init', [__CLASS__, 'maybe_refresh_stale_shipping_count'], 25);
    }

    /**
     * Xóa cache đếm phương thức vận chuyển của WooCommerce khi bật/tắt GrabExpress.
     */
    public static function refresh_wc_shipping_cache()
    {
        if (class_exists('WC_Cache_Helper')) {
            WC_Cache_Helper::get_transient_version('shipping', true);
        }
        delete_transient('wc_shipping_method_count');
    }

    /**
     * Nếu GrabExpress đang bật nhưng transient wc_shipping_method_count cũ đang = 0 thì tự làm mới.
     */
    public static function maybe_refresh_stale_shipping_count()
    {
        if (empty(lx_grab_get_opt('lx_woo_grab_enable', 0))) {
            return;
        }
        $cached = get_transient('wc_shipping_method_count');
        if (is_array($cached) && (int) ($cached['legacy'] ?? 0) === 0 && (int) ($cached['enabled'] ?? 0) === 0) {
            self::refresh_wc_shipping_cache();
        }
    }

    /**
     * Nạp class LX_WC_Shipping_Grab_Express khi WooCommerce sẵn sàng.
     */
    public static function define_shipping_method()
    {
        if (class_exists('LX_WC_Shipping_Grab_Express') || !class_exists('WC_Shipping_Method')) {
            return;
        }
        $file = __DIR__ . '/class-lx-wc-shipping-grab-express.php';
        if (file_exists($file)) {
            require_once $file;
        }
    }

    /**
     * Đăng ký phương thức với WooCommerce.
     */
    public static function register_shipping_method($methods)
    {
        $methods['lx_grab_express'] = 'LX_WC_Shipping_Grab_Express';
        return $methods;
    }

    /**
     * Tự động chèn GrabExpress vào Checkout nếu bật "Tự động áp dụng toàn bộ Checkout"
     * và website chưa thêm GrabExpress vào Shipping Zone nào.
     */
    public static function maybe_auto_inject_rate($rates, $package)
    {
        if (empty(lx_grab_get_opt('lx_woo_grab_enable', 0))) {
            return $rates;
        }
        if (empty(lx_grab_get_opt('lx_woo_grab_auto_apply_checkout', 1))) {
            return $rates;
        }

        // Khi bật song song GHTK, chỉ hiển thị GrabExpress cho đơn giao CÙNG thành phố với cửa hàng
        if (!empty(get_option('options_lx_woo_ghtk_enable', 0))) {
            $dest_prov   = trim((string) ($package['destination']['state'] ?? ''));
            $origin_prov = LX_Grab_Express_Checkout::get_origin_province_for_checkout('');
            if ($dest_prov === '' || $origin_prov === ''
                || !LX_Grab_Express_API::is_supported_province($dest_prov)
                || LX_Grab_Express_API::normalize_province_key($dest_prov) !== LX_Grab_Express_API::normalize_province_key($origin_prov)
            ) {
                return $rates;
            }
        }

        foreach ((array) $rates as $rate) {
            if (is_object($rate) && method_exists($rate, 'get_method_id') && $rate->get_method_id() === 'lx_grab_express') {
                return $rates;
            }
        }

        self::define_shipping_method();
        if (!class_exists('LX_WC_Shipping_Grab_Express')) {
            return $rates;
        }

        $method    = new LX_WC_Shipping_Grab_Express(0);
        $new_rates = $method->get_rates_for_package($package);
        if (!empty($new_rates)) {
            $rates = $rates + $new_rates;
        }

        return $rates;
    }

    /**
     * Gắn phương thức thanh toán vào hash của package để báo giá COD luôn chính xác.
     */
    public static function append_quote_cache_context($packages)
    {
        if (empty(lx_grab_get_opt('lx_woo_grab_enable', 0)) || !is_array($packages)) {
            return $packages;
        }
        $pm = (function_exists('WC') && WC()->session) ? (string) WC()->session->get('chosen_payment_method') : '';
        foreach ($packages as $i => $pkg) {
            $packages[$i]['lx_grab_cod'] = ($pm === 'cod') ? '1' : '0';
        }
        return $packages;
    }

    /**
     * Tùy biến thông báo khi chưa có phí ship trên Checkout để nhắc khách chọn đủ Tỉnh -> Xã/Phường -> Địa chỉ.
     */
    public static function custom_no_shipping_message($html)
    {
        if (empty(lx_grab_get_opt('lx_woo_grab_enable', 0))) {
            return $html;
        }
        // Nếu GHTK đang bật, để thông báo thiếu/lỗi GHTK ưu tiên hiển thị khi ngoại tỉnh
        if (!empty(get_option('options_lx_woo_ghtk_enable', 0))) {
            return $html;
        }
        if (!function_exists('WC') || !WC()->session) {
            return $html;
        }
        $last = WC()->session->get('lx_grab_last_quote');
        if (is_array($last) && !empty($last['message']) && in_array($last['status'] ?? '', ['incomplete', 'error'], true)) {
            return '<span class="lx-grab-no-rate-msg">' . esc_html($last['message']) . '</span>';
        }
        return $html;
    }
}
