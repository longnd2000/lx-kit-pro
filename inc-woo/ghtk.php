<?php
/**
 * LX Kit Pro — GHTK (Giao Hàng Tiết Kiệm) Shipping Module
 *
 * Tích hợp đầy đủ API GHTK (https://api.ghtk.vn/docs/submit-order/calculate-shipping-fee):
 * - Tính phí ship theo Tỉnh/TP -> Quận/Huyện -> Xã/Phường -> Địa chỉ (road / fly / cả hai)
 * - Lấy danh sách kho lấy hàng (list_pick_add)
 * - Đẩy đơn tạo vận đơn (POST /services/shipment/order/?ver=1.5)
 * - Kiểm tra trạng thái & Hủy đơn
 * - Webhook cập nhật trạng thái đơn hàng tự động
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Helper đọc cấu hình GHTK (tương thích cả LX_Kit_Storage & options_*).
 */
function lx_ghtk_get_opt($key, $default = null)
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

$ghtk_dir = __DIR__ . '/ghtk/';
require_once $ghtk_dir . 'class-lx-ghtk-api.php';
require_once $ghtk_dir . 'class-lx-ghtk-shipping.php';
require_once $ghtk_dir . 'class-lx-ghtk-orders.php';

LX_GHTK_API::init();
LX_GHTK_Shipping_Bootstrap::init();
LX_GHTK_Orders::init();
