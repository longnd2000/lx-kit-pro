<?php
/**
 * LX Kit Pro — WooCommerce Shipping Method Class: GHTK
 *
 * Hỗ trợ giao toàn quốc (cả nội thành lẫn liên tỉnh), chế độ Đường bộ / Đường bay / Cả hai.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('WC_Shipping_Method')) {
    return;
}

class LX_WC_Shipping_GHTK extends WC_Shipping_Method
{
    public function __construct($instance_id = 0)
    {
        $this->id                 = 'lx_ghtk';
        $this->instance_id        = absint($instance_id);
        $this->method_title       = __('GHTK - Giao Hàng Tiết Kiệm (LX Kit Pro)', 'lx-landing');
        $this->method_description = __('Tự động tính phí vận chuyển toàn quốc & nội thành qua API Giao Hàng Tiết Kiệm (GHTK).', 'lx-landing');
        $this->supports           = ['settings'];
        $this->init();
    }

    public function init()
    {
        $this->init_form_fields();
        $this->init_settings();

        $this->enabled = !empty(lx_ghtk_get_opt('lx_woo_ghtk_enable', 0)) ? 'yes' : 'no';
        $custom_title  = trim((string) lx_ghtk_get_opt('lx_woo_ghtk_method_title', ''));
        $this->title   = $custom_title !== '' ? $custom_title : __('Giao Hàng Tiết Kiệm (GHTK)', 'lx-landing');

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
                    __('Toàn bộ cấu hình API GHTK, kho lấy hàng và quy tắc hiển thị được quản lý tại <a href="%s">LX Kit Pro → Vận chuyển</a>.', 'lx-landing'),
                    esc_url($settings_url)
                ),
            ],
        ];
    }

    /**
     * Tính phí ship GHTK cho package.
     */
    public function calculate_shipping($package = [])
    {
        if (empty(lx_ghtk_get_opt('lx_woo_ghtk_enable', 0))) {
            return;
        }

        $dest     = $package['destination'] ?? [];
        $province = trim((string) ($dest['state'] ?? ''));
        $district = trim((string) ($dest['city'] ?? ''));

        if ($province === '' || $district === '') {
            self::store_session_quote([
                'status'  => 'incomplete',
                'message' => __('Vui lòng chọn Tỉnh/TP và Quận/Huyện để tính phí Giao Hàng Tiết Kiệm (GHTK).', 'lx-landing'),
            ]);
            return;
        }

        $transport_cfg = (string) lx_ghtk_get_opt('lx_woo_ghtk_transport', 'road');
        $modes = [];
        if ($transport_cfg === 'both') {
            $modes = [
                'road' => __('Đường bộ', 'lx-landing'),
                'fly'  => __('Đường bay', 'lx-landing'),
            ];
        } elseif ($transport_cfg === 'fly') {
            $modes = ['fly' => __('Đường bay', 'lx-landing')];
        } else {
            $modes = ['road' => __('Tiêu chuẩn', 'lx-landing')];
        }

        $added       = 0;
        $last_error  = null;
        $first_quote = null;

        foreach ($modes as $mode => $suffix) {
            $quote = LX_GHTK_API::calculate_checkout_quote($package, $mode);
            if (is_wp_error($quote)) {
                $last_error = $quote;
                continue;
            }
            if ($first_quote === null) {
                $first_quote = $quote;
            }
            $label = count($modes) > 1
                ? sprintf('%s - %s', $this->title, $suffix)
                : $this->title;
            if (!empty($quote['is_mock'])) {
                $label .= ' [Demo]';
            }

            $this->add_rate([
                'id'        => $this->id . ':' . $mode,
                'label'     => $label,
                'cost'      => (float) $quote['amount'],
                'package'   => $package,
                'meta_data' => [
                    'ghtk_transport'     => $mode,
                    'ghtk_route_name'    => (string) ($quote['route_name'] ?? ''),
                    'ghtk_ship_fee_only' => (float) ($quote['ship_fee_only'] ?? 0),
                    'ghtk_insurance_fee' => (float) ($quote['insurance_fee'] ?? 0),
                    'ghtk_weight_g'      => (int) ($quote['weight_g'] ?? 0),
                ],
            ]);
            $added++;
        }

        if ($added > 0) {
            self::store_session_quote([
                'status' => 'ok',
                'quote'  => $first_quote,
            ]);
        } elseif ($last_error instanceof WP_Error) {
            self::store_session_quote([
                'status'  => 'error',
                'code'    => $last_error->get_error_code(),
                'message' => $last_error->get_error_message(),
            ]);
        }
    }

    public static function store_session_quote(array $data)
    {
        if (function_exists('WC') && WC()->session) {
            WC()->session->set('lx_ghtk_last_quote', $data);
        }
    }
}
