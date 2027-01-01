<?php
/**
 * LX Kit Pro — GrabExpress Shipping & Delivery Scheduling Module
 *
 * Tích hợp GrabExpress API (OAuth2, Quotes, Create Delivery, Get/Cancel Delivery, Webhook)
 * kết hợp Địa chỉ VN 2 cấp và Khung giờ giao hàng Sáng (8h-11h) / Chiều (14h-17h).
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Helper đọc cấu hình GrabExpress (tương thích cả LX_Kit_Storage & options_*).
 */
function lx_grab_get_opt($key, $default = null)
{
    if (function_exists('lx_kit_get_field')) {
        $val = lx_kit_get_field($key, 'option');
        if ($val !== null && $val !== '') {
            return $val;
        }
    }
    $opt = get_option('options_' . $key, null);
    if ($opt !== null && $opt !== '') {
        return $opt;
    }
    return $default;
}

$grab_dir = __DIR__ . '/grab-express/';
require_once $grab_dir . 'class-lx-grab-express-schedule.php';
require_once $grab_dir . 'class-lx-grab-express-api.php';
require_once $grab_dir . 'class-lx-grab-express-admin.php';
require_once $grab_dir . 'class-lx-grab-express-shipping.php';
require_once $grab_dir . 'class-lx-grab-express-checkout.php';

LX_Grab_Express_Admin::init();
LX_Grab_Express_API::init();
LX_Grab_Express_Shipping_Bootstrap::init();
LX_Grab_Express_Checkout::init();

// Nếu bật GrabExpress (và KHÔNG bật GHTK 3 cấp) và bật tự động Địa chỉ VN 2 cấp -> đảm bảo vn-address-2level.php được nạp
if (
    !empty(lx_grab_get_opt('lx_woo_grab_enable', 0))
    && empty(get_option('options_lx_woo_ghtk_enable', 0))
    && !empty(lx_grab_get_opt('lx_woo_grab_vn_2level', 1))
    && !function_exists('lx_kit_vn_get_provinces_data')
) {
    $vn_addr_file = __DIR__ . '/vn-address-2level.php';
    if (file_exists($vn_addr_file)) {
        require_once $vn_addr_file;
    }
}
