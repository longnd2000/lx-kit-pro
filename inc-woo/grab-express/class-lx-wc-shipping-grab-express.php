<?php
/**
 * LX Kit Pro — WooCommerce Shipping Method Class: GrabExpress
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('WC_Shipping_Method')) {
    return;
}

class LX_WC_Shipping_Grab_Express extends WC_Shipping_Method
{
    public function __construct($instance_id = 0)
    {
        $this->id                 = 'lx_grab_express';
        $this->instance_id        = absint($instance_id);
        $this->method_title       = __('GrabExpress (LX Kit Pro)', 'lx-landing');
        $this->method_description = __('Tự động tính phí giao hàng theo Tỉnh/TP → Xã/Phường → Địa chỉ qua GrabExpress API.', 'lx-landing');
        // Khi bật tự động áp dụng toàn bộ Checkout (mặc định), bỏ 'shipping-zones'
        // để WooCommerce luôn tính đây là phương thức vận chuyển đang hoạt động kể cả khi chưa tạo Shipping Zone.
        $auto_apply = !empty(lx_grab_get_opt('lx_woo_grab_auto_apply_checkout', 1));
        $this->supports = $auto_apply ? ['settings'] : ['shipping-zones', 'instance-settings', 'settings'];
        $this->init();
    }

    public function init()
    {
        $this->init_form_fields();
        $this->init_settings();

        $this->enabled = !empty(lx_grab_get_opt('lx_woo_grab_enable', 0)) ? 'yes' : 'no';
        $custom_title  = trim((string) lx_grab_get_opt('lx_woo_grab_method_title', ''));
        $this->title   = $custom_title !== '' ? $custom_title : __('Giao nhanh GrabExpress', 'lx-landing');

        add_action('woocommerce_update_options_shipping_' . $this->id, [$this, 'process_admin_options']);
    }

    public function init_form_fields()
    {
        $settings_url = admin_url('admin.php?page=lx-kit-woo-shipping');
        $this->form_fields = [
            'info' => [
                'title'       => __('Cấu hình tập trung', 'lx-landing'),
                'type'        => 'title',
                'description' => sprintf(
                    __('Toàn bộ cấu hình API GrabExpress, điểm lấy hàng, khung giờ và phí dự phòng được quản lý tại <a href="%s">LX Kit Pro → Vận chuyển</a>.', 'lx-landing'),
                    esc_url($settings_url)
                ),
            ],
        ];
    }

    /**
     * Tính phí ship cho package.
     */
    public function calculate_shipping($package = [])
    {
        if (empty(lx_grab_get_opt('lx_woo_grab_enable', 0))) {
            return;
        }

        $dest     = $package['destination'] ?? [];
        $province = trim((string) ($dest['state'] ?? ''));
        $is_3l    = function_exists('lx_kit_is_3level_address_active') && lx_kit_is_3level_address_active();
        $district = $is_3l ? trim((string) ($dest['city'] ?? '')) : '';
        $ward     = $is_3l
            ? (function_exists('lx_kit_vn3_get_package_ward') ? lx_kit_vn3_get_package_ward($package) : '')
            : trim((string) ($dest['city'] ?? ''));
        $street   = trim((string) ($dest['address'] ?? ($dest['address_1'] ?? '')));

        // Nếu bật song song GHTK và đơn hàng ngoài thành phố cửa hàng -> ẩn im lặng GrabExpress
        if (!empty(get_option('options_lx_woo_ghtk_enable', 0))) {
            $origin_prov = LX_Grab_Express_Checkout::get_origin_province_for_checkout('');
            if ($province === '' || $origin_prov === ''
                || !LX_Grab_Express_API::is_supported_province($province)
                || LX_Grab_Express_API::normalize_province_key($province) !== LX_Grab_Express_API::normalize_province_key($origin_prov)
            ) {
                return;
            }
        }

        if ($province === '' || $street === '' || ($ward === '' && $district === '')) {
            self::store_session_quote([
                'status'  => 'incomplete',
                'message' => __('Vui lòng chọn Tỉnh/TP, Xã/Phường và nhập Địa chỉ cụ thể để tính phí GrabExpress.', 'lx-landing'),
            ]);
            return;
        }

        $quote = LX_Grab_Express_API::calculate_checkout_quote($package);
        if (is_wp_error($quote)) {
            self::store_session_quote([
                'status'  => 'error',
                'code'    => $quote->get_error_code(),
                'message' => $quote->get_error_message(),
            ]);
            return;
        }

        self::store_session_quote([
            'status' => 'ok',
            'quote'  => $quote,
        ]);

        $km_text = isset($quote['distance_m']) && $quote['distance_m'] > 0
            ? sprintf(' (%s km)', number_format($quote['distance_m'] / 1000, 1))
            : '';
        $demo_text = (($quote['source'] ?? '') === 'grab_mock' || !empty($quote['is_mock'])) ? ' [Demo]' : '';

        $label = $this->title . $km_text . $demo_text;

        $this->add_rate([
            'id'        => $this->get_rate_id(),
            'label'     => $label,
            'cost'      => (float) $quote['amount'],
            'package'   => $package,
            'meta_data' => [
                'grab_distance_m' => (int) ($quote['distance_m'] ?? 0),
                'grab_source'     => (string) ($quote['source'] ?? ''),
            ],
        ]);
    }

    /**
     * Lưu trạng thái báo giá vào WC Session để Checkout UI hiển thị chính xác.
     */
    public static function store_session_quote(array $data)
    {
        if (function_exists('WC') && WC()->session) {
            WC()->session->set('lx_grab_last_quote', $data);
        }
    }
}
