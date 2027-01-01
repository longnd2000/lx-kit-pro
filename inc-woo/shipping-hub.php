<?php
/**
 * LX Kit Pro — Unified Shipping Hub (Vận chuyển: GrabExpress & GHTK)
 *
 * Gộp chung cấu hình 2 nhà vận chuyển vào 1 trang duy nhất với các tab trực quan:
 * - Tab 1: Tổng quan & Quy tắc hiển thị
 * - Tab 2: GrabExpress (giao nội thành gần cửa hàng)
 * - Tab 3: GHTK - Giao Hàng Tiết Kiệm (toàn quốc & nội thành, địa chỉ 3 cấp)
 *
 * Đồng thời tự động chuyển hướng URL cũ `lx-kit-woo-grab-express` -> `lx-kit-woo-shipping`.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Shipping_Hub
{
    const PAGE_SLUG   = 'lx-kit-woo-shipping';
    const LEGACY_SLUG = 'lx-kit-woo-grab-express';

    public static function init()
    {
        add_action('lx_kit/init', [__CLASS__, 'register_settings_page'], 33);
        add_action('admin_init', [__CLASS__, 'redirect_legacy_slug']);
        add_action('admin_footer', [__CLASS__, 'render_ghtk_admin_js']);

        add_action('wp_ajax_lx_ghtk_load_pick_addresses', [__CLASS__, 'ajax_load_pick_addresses']);
        add_action('wp_ajax_lx_ghtk_test_fee', [__CLASS__, 'ajax_test_fee']);
        add_action('wp_ajax_lx_ghtk_clear_logs', [__CLASS__, 'ajax_clear_logs']);
    }

    /**
     * Redirect URL bookmark cũ `lx-kit-woo-grab-express` sang `lx-kit-woo-shipping`.
     */
    public static function redirect_legacy_slug()
    {
        if (!is_admin() || !isset($_GET['page']) || $_GET['page'] !== self::LEGACY_SLUG) {
            return;
        }
        wp_safe_redirect(admin_url('admin.php?page=' . self::PAGE_SLUG));
        exit;
    }

    /**
     * Đăng ký menu "Vận chuyển" duy nhất dưới LX Kit Pro với 3 tab.
     */
    public static function register_settings_page()
    {
        if (!function_exists('lx_kit_register_options_sub_page') || !function_exists('lx_kit_register_field_group')) {
            return;
        }

        lx_kit_register_options_sub_page([
            'page_title'  => __('Cấu hình Vận chuyển (GrabExpress & GHTK)', 'lx-landing'),
            'menu_title'  => __('Vận chuyển', 'lx-landing'),
            'parent_slug' => 'lx-kit-pro',
            'menu_slug'   => self::PAGE_SLUG,
            'capability'  => 'manage_woocommerce',
            'position'    => 13,
        ]);

        $fields = [];

        // TAB 1: Tổng quan & Quy tắc
        $fields[] = [
            'key'   => 'field_lx_ship_tab_overview',
            'label' => __('Tổng quan & Quy tắc', 'lx-landing'),
            'type'  => 'tab',
        ];
        $fields[] = [
            'key'     => 'field_lx_ship_overview_html',
            'label'   => __('Trạng thái & Quy tắc hiển thị nhà vận chuyển', 'lx-landing'),
            'name'    => '',
            'type'    => 'message',
            'message' => self::render_overview_html(),
        ];

        // TAB 2: GrabExpress
        if (class_exists('LX_Grab_Express_Admin')) {
            $fields[] = [
                'key'   => 'field_lx_ship_tab_grab',
                'label' => __('GrabExpress (Nội thành)', 'lx-landing'),
                'type'  => 'tab',
            ];
            $fields = array_merge($fields, LX_Grab_Express_Admin::get_tab_fields());
        }

        // TAB 3: GHTK
        if (class_exists('LX_GHTK_API')) {
            $fields[] = [
                'key'   => 'field_lx_ship_tab_ghtk',
                'label' => __('GHTK (Toàn quốc)', 'lx-landing'),
                'type'  => 'tab',
            ];
            $fields = array_merge($fields, self::get_ghtk_tab_fields());
        }

        lx_kit_register_field_group([
            'key'        => 'group_lx_kit_woo_shipping_hub',
            'title'      => __('Vận chuyển: GrabExpress & Giao Hàng Tiết Kiệm (GHTK)', 'lx-landing'),
            'menu_order' => 0,
            'location'   => [[['param' => 'options_page', 'operator' => '==', 'value' => self::PAGE_SLUG]]],
            'fields'     => $fields,
        ]);
    }

    /**
     * Render bảng trạng thái và ma trận hiển thị vận chuyển ở Tab 1.
     */
    private static function render_overview_html()
    {
        $grab_on  = !empty(get_option('options_lx_woo_grab_enable', 0));
        $ghtk_on  = !empty(get_option('options_lx_woo_ghtk_enable', 0));
        $grab_env = (string) get_option('options_lx_woo_grab_env', 'sandbox');
        $ghtk_env = (string) get_option('options_lx_woo_ghtk_env', 'production');
        $origin   = class_exists('LX_Grab_Express_Checkout')
            ? LX_Grab_Express_Checkout::get_origin_province_for_checkout('')
            : (string) get_option('options_lx_woo_grab_origin_province', 'Hà Nội');
        $addr_mode = $ghtk_on
            ? __('3 cấp (Tỉnh/TP → Quận/Huyện → Xã/Phường → Địa chỉ) — tự động bật để khớp API GHTK 100%', 'lx-landing')
            : __('2 cấp (Tỉnh/TP → Xã/Phường → Địa chỉ)', 'lx-landing');

        $badge = static function ($on, $env = '') {
            if (!$on) {
                return '<span style="display:inline-block;padding:2px 10px;border-radius:999px;background:#f1f5f9;color:#64748b;font-weight:700;font-size:12px;">Đang TẮT</span>';
            }
            if ($env === 'mock') {
                return '<span style="display:inline-block;padding:2px 10px;border-radius:999px;background:#fef08a;color:#854d0e;font-weight:700;font-size:12px;">DEMO / GIẢ LẬP</span>';
            }
            return '<span style="display:inline-block;padding:2px 10px;border-radius:999px;background:#dcfce7;color:#15803d;font-weight:700;font-size:12px;">Đang BẬT</span>';
        };

        $html = '<div style="display:flex;flex-direction:column;gap:14px;line-height:1.6;color:#334155;">'
            . '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;">'
            . '<div style="padding:14px 16px;border:1px solid #bbf7d0;border-radius:10px;background:#f0fdf4;">'
            . '<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;">'
            . '<strong style="color:#166534;">🛵 GrabExpress (Ship gần)</strong>' . $badge($grab_on, $grab_env)
            . '</div>'
            . '<div style="font-size:13px;">Hiển thị cho đơn giao <strong>nội thành cùng thành phố với shop</strong>' . ($origin ? ' (<code>' . esc_html($origin) . '</code>)' : '') . ' trong 5 TP: HN, TP.HCM, Hải Phòng, Đà Nẵng, Cần Thơ.</div>'
            . '</div>'
            . '<div style="padding:14px 16px;border:1px solid #fed7aa;border-radius:10px;background:#fff7ed;">'
            . '<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;">'
            . '<strong style="color:#9a3412;">📦 GHTK (Toàn quốc & Nội thành)</strong>' . $badge($ghtk_on, $ghtk_env)
            . '</div>'
            . '<div style="font-size:13px;">Phục vụ <strong>63 tỉnh/thành</strong> toàn quốc và cả giao nội thành. Khách luôn chọn được GHTK nếu shop đang bật.</div>'
            . '</div>'
            . '</div>'
            . '<div style="padding:12px 14px;border:1px solid #cbd5e1;border-radius:8px;background:#f8fafc;font-size:13px;">'
            . '<strong>' . esc_html__('Chuẩn địa chỉ Checkout hiện tại:', 'lx-landing') . '</strong> ' . esc_html($addr_mode)
            . '</div>'
            . '<table class="widefat striped" style="border-radius:8px;overflow:hidden;">'
            . '<thead><tr>'
            . '<th>' . esc_html__('Kịch bản đơn hàng', 'lx-landing') . '</th>'
            . '<th>' . esc_html__('Bật chỉ Grab', 'lx-landing') . '</th>'
            . '<th>' . esc_html__('Bật chỉ GHTK', 'lx-landing') . '</th>'
            . '<th>' . esc_html__('Bật cả Grab + GHTK', 'lx-landing') . '</th>'
            . '</tr></thead><tbody>'
            . '<tr><td><strong>' . esc_html__('Cùng thành phố shop (VD: HN → HN)', 'lx-landing') . '</strong></td>'
            . '<td>GrabExpress</td><td>GHTK</td><td><strong>GrabExpress + GHTK</strong> (khách tự chọn)</td></tr>'
            . '<tr><td><strong>' . esc_html__('Khác tỉnh (VD: HN → Đà Nẵng)', 'lx-landing') . '</strong></td>'
            . '<td>Khóa tỉnh shop (không bán ngoại tỉnh)</td><td>GHTK</td><td><strong>Chỉ GHTK</strong> (tự ẩn GrabExpress)</td></tr>'
            . '<tr><td><strong>' . esc_html__('Khung giờ giao hàng Grab', 'lx-landing') . '</strong></td>'
            . '<td>Luôn hiện & bắt buộc</td><td>Ẩn</td><td>Chỉ hiện & bắt buộc khi khách chọn GrabExpress</td></tr>'
            . '</tbody></table>'
            . '<p class="description" style="margin:0;">' . esc_html__('Lưu ý: Chuyển sang tab "GrabExpress (Nội thành)" hoặc "GHTK (Toàn quốc)" ở trên để cấu hình API key, kho lấy hàng và bấm Lưu thay đổi.', 'lx-landing') . '</p>'
            . '</div>';

        return $html;
    }

    /**
     * Trả về toàn bộ fields cho tab GHTK.
     */
    private static function get_ghtk_tab_fields()
    {
        $saved_prov = trim((string) lx_ghtk_get_opt('lx_woo_ghtk_pick_province', ''));
        $saved_dist = trim((string) lx_ghtk_get_opt('lx_woo_ghtk_pick_district', ''));

        $prov_choices = function_exists('lx_kit_vn3_get_provinces_data')
            ? lx_kit_vn3_get_provinces_data()['options']
            : ['' => __('Chọn Tỉnh, thành phố...', 'lx-landing')];
        $dist_choices = ($saved_prov !== '' && function_exists('lx_kit_vn3_get_districts_for_province'))
            ? lx_kit_vn3_get_districts_for_province($saved_prov)
            : ['' => __('Chọn Quận, huyện...', 'lx-landing')];
        $ward_choices = ($saved_prov !== '' && $saved_dist !== '' && function_exists('lx_kit_vn3_get_wards_for_district'))
            ? lx_kit_vn3_get_wards_for_district($saved_prov, $saved_dist)
            : ['' => __('Chọn Xã, phường...', 'lx-landing')];

        $webhook_token = LX_GHTK_API::get_webhook_token();
        $webhook_url   = add_query_arg('token', $webhook_token, rest_url('lx-kit/v1/ghtk/webhook'));
        $logs          = get_option(LX_GHTK_API::OPTION_LOGS, []);
        if (!is_array($logs)) {
            $logs = [];
        }

        $pick_loader_html = '<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:4px;">'
            . '<button type="button" id="lx-ghtk-btn-load-picks" class="button button-secondary">' . esc_html__('Tải danh sách kho từ GHTK', 'lx-landing') . '</button>'
            . '<span id="lx-ghtk-pick-status" style="font-size:13px;"></span>'
            . '</div>'
            . '<div id="lx-ghtk-pick-list" style="margin-top:8px;"></div>';

        $tools_html = '<div style="line-height:1.7;">'
            . '<div style="margin-bottom:10px;">'
            . '<button type="button" id="lx-ghtk-btn-test-fee" class="button button-secondary">' . esc_html__('Test kết nối & tính phí GHTK', 'lx-landing') . '</button> '
            . '<span id="lx-ghtk-tool-result" style="margin-left:8px;font-size:13px;"></span>'
            . '</div>'
            . '<div style="padding:10px 12px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:8px;margin-bottom:12px;">'
            . '<div><strong>' . esc_html__('GHTK Tracking Webhook URL (dán vào cấu hình API trên GHTK):', 'lx-landing') . '</strong><br>'
            . '<code style="display:inline-block;margin-top:4px;padding:4px 8px;background:#fff;border:1px solid #e2e8f0;border-radius:4px;user-select:all;word-break:break-all;">' . esc_html($webhook_url) . '</code></div>'
            . '<div style="margin-top:8px;"><strong>' . esc_html__('Webhook Token:', 'lx-landing') . '</strong> '
            . '<code style="padding:2px 6px;background:#fff;border:1px solid #e2e8f0;border-radius:4px;user-select:all;">' . esc_html($webhook_token) . '</code></div>'
            . '</div>'
            . '<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;">'
            . '<strong>' . esc_html__('Nhật ký GHTK API (30 dòng gần nhất)', 'lx-landing') . '</strong>'
            . (!empty($logs) ? '<button type="button" id="lx-ghtk-btn-clear-logs" class="button button-small">' . esc_html__('Xóa nhật ký', 'lx-landing') . '</button>' : '')
            . '</div>'
            . '<pre id="lx-ghtk-logs-pre" style="max-height:200px;overflow:auto;background:#0f172a;color:#e2e8f0;padding:10px 12px;border-radius:8px;font-size:12px;line-height:1.5;margin:0;">'
            . (!empty($logs) ? esc_html(implode("\n", $logs)) : esc_html__('Chưa có bản ghi log nào.', 'lx-landing'))
            . '</pre>'
            . '</div>';

        return [
            [
                'key'           => 'field_lx_woo_ghtk_enable',
                'label'         => __('Bật tính năng GHTK', 'lx-landing'),
                'name'          => 'lx_woo_ghtk_enable',
                'type'          => 'true_false',
                'ui'            => 1,
                'ui_on_text'    => __('Bật', 'lx-landing'),
                'ui_off_text'   => __('Tắt', 'lx-landing'),
                'default_value' => 0,
                'message'       => __('Kích hoạt Giao Hàng Tiết Kiệm toàn quốc & nội thành. Khi bật GHTK, Checkout tự động chuyển sang địa chỉ 3 cấp (Tỉnh/TP → Quận/Huyện → Xã/Phường).', 'lx-landing'),
            ],
            [
                'key'           => 'field_lx_woo_ghtk_env',
                'label'         => __('Môi trường API GHTK', 'lx-landing'),
                'name'          => 'lx_woo_ghtk_env',
                'type'          => 'select',
                'default_value' => 'production',
                'choices'       => [
                    'mock'       => __('Giả lập / Demo (Test ngay không cần API key)', 'lx-landing'),
                    'staging'    => __('Staging (Test) — services-staging.ghtklab.com', 'lx-landing'),
                    'production' => __('Production — services.giaohangtietkiem.vn', 'lx-landing'),
                ],
            ],
            [
                'key'     => 'field_lx_woo_ghtk_env_guide',
                'label'   => __('Hướng dẫn lấy tài khoản Staging / Production & Chế độ Demo', 'lx-landing'),
                'name'    => '',
                'type'    => 'message',
                'message' => '<div style="display:flex;flex-direction:column;gap:8px;line-height:1.6;color:#334155;">'
                    . '<div style="padding:10px 12px;background:#fefce8;border:1px solid #eab308;border-radius:8px;font-size:13px;">'
                    . '<strong>Chưa có tài khoản Sandbox/Staging?</strong> Chọn <strong>Giả lập / Demo</strong> ở trên → bấm <strong>Lưu thay đổi</strong> để test ngay toàn bộ luồng Checkout 3 cấp, hiển thị song song Grab + GHTK, đẩy đơn <code>MOCK-GHTK-...</code>, kiểm tra trạng thái & hủy đơn.'
                    . '</div>'
                    . '<div style="padding:10px 12px;background:#eff6ff;border:1px solid #93c5fd;border-radius:8px;font-size:13px;">'
                    . '<strong>Đăng ký tài khoản Staging GHTK thật (tách biệt hoàn toàn với Production):</strong><br>'
                    . '• Portal Staging: <a href="https://khachhang-staging.ghtklab.com" target="_blank" rel="noopener noreferrer">https://khachhang-staging.ghtklab.com</a> (đăng ký mới tại đây, <em>không dùng chung token Production</em>)<br>'
                    . '• Portal Production: <a href="https://khachhang.giaohangtietkiem.vn" target="_blank" rel="noopener noreferrer">https://khachhang.giaohangtietkiem.vn</a> → <em>Thông tin shop → Cấu hình API</em><br>'
                    . '• Lưu ý: Token Staging chỉ dùng được với môi trường <strong>Staging</strong>; Token Production chỉ dùng với <strong>Production</strong>.'
                    . '</div>'
                    . '</div>',
            ],
            [
                'key'          => 'field_lx_woo_ghtk_token',
                'label'        => __('GHTK API Token', 'lx-landing'),
                'name'         => 'lx_woo_ghtk_token',
                'type'         => 'password',
                'instructions' => __('Lấy tại trang quản trị GHTK → Thông tin shop → Cấu hình API.', 'lx-landing'),
            ],
            [
                'key'          => 'field_lx_woo_ghtk_partner_code',
                'label'        => __('Mã khách hàng (X-Client-Source)', 'lx-landing'),
                'name'         => 'lx_woo_ghtk_partner_code',
                'type'         => 'text',
                'placeholder'  => 'VD: S123456',
                'instructions' => __('Mã shop trên GHTK (tùy chọn nhưng khuyến nghị theo tài liệu GHTK API).', 'lx-landing'),
            ],
            [
                'key'           => 'field_lx_woo_ghtk_method_title',
                'label'         => __('Tên hiển thị ở Checkout', 'lx-landing'),
                'name'          => 'lx_woo_ghtk_method_title',
                'type'          => 'text',
                'default_value' => 'Giao Hàng Tiết Kiệm (GHTK)',
            ],
            [
                'key'           => 'field_lx_woo_ghtk_transport',
                'label'         => __('Hình thức vận chuyển', 'lx-landing'),
                'name'          => 'lx_woo_ghtk_transport',
                'type'          => 'select',
                'default_value' => 'road',
                'choices'       => [
                    'road' => __('Đường bộ (Tiêu chuẩn / Tiết kiệm)', 'lx-landing'),
                    'fly'  => __('Đường bay (Nhanh)', 'lx-landing'),
                    'both' => __('Hiện cả Đường bộ & Đường bay cho khách chọn', 'lx-landing'),
                ],
            ],
            [
                'key'           => 'field_lx_woo_ghtk_default_weight_g',
                'label'         => __('Khối lượng mặc định / sản phẩm (gram)', 'lx-landing'),
                'name'          => 'lx_woo_ghtk_default_weight_g',
                'type'          => 'number',
                'default_value' => 500,
                'instructions'  => __('Dùng khi sản phẩm chưa điền cân nặng trong WooCommerce (tối thiểu 50g).', 'lx-landing'),
            ],
            [
                'key'           => 'field_lx_woo_ghtk_insurance_enable',
                'label'         => __('Tính phí bảo hiểm hàng hóa', 'lx-landing'),
                'name'          => 'lx_woo_ghtk_insurance_enable',
                'type'          => 'true_false',
                'ui'            => 1,
                'default_value' => 1,
                'message'       => __('Gửi giá trị đơn hàng (value) sang GHTK để tính thêm phí bảo hiểm nếu đơn giá trị cao.', 'lx-landing'),
            ],
            [
                'key'           => 'field_lx_woo_ghtk_is_freeship',
                'label'         => __('Shop trả phí ship (Freeship cho khách)', 'lx-landing'),
                'name'          => 'lx_woo_ghtk_is_freeship',
                'type'          => 'true_false',
                'ui'            => 1,
                'default_value' => 0,
                'message'       => __('Khi bật, phí GHTK hiển thị cho khách là 0đ và gửi is_freeship=1 khi đẩy đơn.', 'lx-landing'),
            ],
            [
                'key'          => 'field_lx_woo_ghtk_pick_address_id',
                'label'        => __('Mã kho lấy hàng GHTK (pick_address_id)', 'lx-landing'),
                'name'         => 'lx_woo_ghtk_pick_address_id',
                'type'         => 'text',
                'instructions' => __('Nếu điền pick_address_id, GHTK sẽ ưu tiên mã kho này thay cho địa chỉ kho nhập tay bên dưới.', 'lx-landing'),
            ],
            [
                'key'     => 'field_lx_woo_ghtk_pick_loader',
                'label'   => __('Lấy nhanh danh sách kho từ GHTK', 'lx-landing'),
                'name'    => '',
                'type'    => 'message',
                'message' => $pick_loader_html,
            ],
            [
                'key'           => 'field_lx_woo_ghtk_pick_name',
                'label'         => __('Tên kho / Người gửi', 'lx-landing'),
                'name'          => 'lx_woo_ghtk_pick_name',
                'type'          => 'text',
                'default_value' => get_bloginfo('name'),
            ],
            [
                'key'         => 'field_lx_woo_ghtk_pick_tel',
                'label'       => __('SĐT kho lấy hàng', 'lx-landing'),
                'name'        => 'lx_woo_ghtk_pick_tel',
                'type'        => 'text',
                'placeholder' => '0912345678',
            ],
            [
                'key'     => 'field_lx_woo_ghtk_pick_province',
                'label'   => __('Tỉnh/TP kho lấy hàng', 'lx-landing'),
                'name'    => 'lx_woo_ghtk_pick_province',
                'type'    => 'select',
                'ui'      => 1,
                'choices' => $prov_choices,
            ],
            [
                'key'     => 'field_lx_woo_ghtk_pick_district',
                'label'   => __('Quận/Huyện kho lấy hàng', 'lx-landing'),
                'name'    => 'lx_woo_ghtk_pick_district',
                'type'    => 'select',
                'ui'      => 1,
                'choices' => $dist_choices,
            ],
            [
                'key'     => 'field_lx_woo_ghtk_pick_ward',
                'label'   => __('Xã/Phường kho lấy hàng', 'lx-landing'),
                'name'    => 'lx_woo_ghtk_pick_ward',
                'type'    => 'select',
                'ui'      => 1,
                'choices' => $ward_choices,
            ],
            [
                'key'           => 'field_lx_woo_ghtk_pick_address',
                'label'         => __('Địa chỉ chi tiết kho lấy hàng', 'lx-landing'),
                'name'          => 'lx_woo_ghtk_pick_address',
                'type'          => 'text',
                'default_value' => (string) get_option('woocommerce_store_address', ''),
                'placeholder'   => 'VD: Số 8 Phạm Hùng',
            ],
            [
                'key'     => 'field_lx_woo_ghtk_tools_panel',
                'label'   => __('Kiểm tra & Webhook GHTK', 'lx-landing'),
                'name'    => '',
                'type'    => 'message',
                'message' => $tools_html,
            ],
        ];
    }

    /**
     * JS cho tab GHTK: liên kết 3 cấp kho lấy hàng, tải danh sách kho GHTK, test tính phí & xóa log.
     */
    public static function render_ghtk_admin_js()
    {
        if (!isset($_GET['page']) || $_GET['page'] !== self::PAGE_SLUG) {
            return;
        }
        $nonce    = wp_create_nonce('lx_ghtk_tools_nonce');
        $pdata    = function_exists('lx_kit_vn3_get_provinces_data') ? lx_kit_vn3_get_provinces_data()['map'] : [];
        $tree_url = LX_KIT_WOO_URL . 'json/vn-3level.json';
        $saved_d  = (string) lx_ghtk_get_opt('lx_woo_ghtk_pick_district', '');
        $saved_w  = (string) lx_ghtk_get_opt('lx_woo_ghtk_pick_ward', '');
        ?>
        <script type="text/javascript">
        (function($){
            var nonce = '<?php echo esc_js($nonce); ?>';
            var provMap = <?php echo wp_json_encode($pdata, JSON_UNESCAPED_UNICODE); ?>;
            var treeUrl = <?php echo wp_json_encode($tree_url); ?>;
            var savedDist = <?php echo wp_json_encode($saved_d, JSON_UNESCAPED_UNICODE); ?>;
            var savedWard = <?php echo wp_json_encode($saved_w, JSON_UNESCAPED_UNICODE); ?>;
            var treeCache = null;

            function loadTree(cb) {
                if (treeCache !== null) { cb(treeCache); return; }
                $.getJSON(treeUrl, function(data) {
                    treeCache = data || {};
                    cb(treeCache);
                });
            }

            function populateGhtkWards(provName, distName, keep) {
                var $ward = $('[name="lx_kit_fields[field_lx_woo_ghtk_pick_ward]"]');
                if (!$ward.length) return;
                var code = provMap[provName] || '';
                var target = keep ? savedWard : '';
                $ward.empty().append('<option value=""><?php echo esc_js(__('Chọn Xã, phường...', 'lx-landing')); ?></option>');
                if (!code || !distName) { $ward.val('').trigger('change'); return; }
                loadTree(function(tree){
                    var pObj = tree[code];
                    var matched = '';
                    if (pObj && pObj.districts) {
                        var dl = $.trim(distName).toLowerCase();
                        $.each(pObj.districts, function(_, d){
                            if ($.trim(String(d.name)).toLowerCase() === dl && d.wards) {
                                $.each(d.wards, function(_, w){
                                    $ward.append(new Option(w.name, w.name, false, false));
                                    if (target && target.toLowerCase() === String(w.name).toLowerCase()) matched = w.name;
                                });
                                return false;
                            }
                        });
                    }
                    $ward.val(matched || '').trigger('change.select2');
                });
            }

            function populateGhtkDistricts(provName, keep) {
                var $dist = $('[name="lx_kit_fields[field_lx_woo_ghtk_pick_district]"]');
                var $ward = $('[name="lx_kit_fields[field_lx_woo_ghtk_pick_ward]"]');
                if (!$dist.length) return;
                var code = provMap[provName] || '';
                var target = keep ? savedDist : '';
                $dist.empty().append('<option value=""><?php echo esc_js(__('Chọn Quận, huyện...', 'lx-landing')); ?></option>');
                $ward.empty().append('<option value=""><?php echo esc_js(__('Chọn Xã, phường...', 'lx-landing')); ?></option>').val('').trigger('change.select2');
                if (!code) { $dist.val('').trigger('change.select2'); return; }
                loadTree(function(tree){
                    var pObj = tree[code];
                    var matched = '';
                    if (pObj && pObj.districts) {
                        $.each(pObj.districts, function(_, d){
                            $dist.append(new Option(d.name, d.name, false, false));
                            if (target && target.toLowerCase() === String(d.name).toLowerCase()) matched = d.name;
                        });
                    }
                    $dist.val(matched || '').trigger('change.select2');
                    if (matched) populateGhtkWards(provName, matched, keep);
                });
            }

            $(document).on('change', '[name="lx_kit_fields[field_lx_woo_ghtk_pick_province]"]', function(){
                savedDist = '';
                savedWard = '';
                populateGhtkDistricts($(this).val() || '', false);
            });

            $(document).on('change', '[name="lx_kit_fields[field_lx_woo_ghtk_pick_district]"]', function(){
                var prov = $('[name="lx_kit_fields[field_lx_woo_ghtk_pick_province]"]').val() || '';
                var dist = $(this).val() || '';
                if (!savedWard) {
                    populateGhtkWards(prov, dist, false);
                } else {
                    populateGhtkWards(prov, dist, true);
                    savedWard = '';
                }
            });

            $(document).on('click', '#lx-ghtk-btn-load-picks', function(){
                var $btn = $(this).prop('disabled', true);
                var $st = $('#lx-ghtk-pick-status').css('color', '#475569').text('<?php echo esc_js(__('Đang tải danh sách kho từ GHTK...', 'lx-landing')); ?>');
                var $list = $('#lx-ghtk-pick-list').empty();
                $.post(ajaxurl, { action: 'lx_ghtk_load_pick_addresses', nonce: nonce }, function(res){
                    $btn.prop('disabled', false);
                    if (res && res.success && res.data && res.data.items && res.data.items.length) {
                        $st.css('color', '#15803d').text(res.data.message);
                        var html = '<div style="display:flex;flex-direction:column;gap:6px;">';
                        res.data.items.forEach(function(it){
                            var id = String(it.pick_address_id || '');
                            var label = (it.pick_name || '') + ' — ' + (it.address || '') + ' (ID: ' + id + ')';
                            html += '<button type="button" class="button button-small lx-ghtk-select-pick" data-id="' + $('<div/>').text(id).html() + '" style="text-align:left;">'
                                + $('<div/>').text(label).html() + '</button>';
                        });
                        html += '</div>';
                        $list.html(html);
                    } else {
                        $st.css('color', '#dc2626').text((res && res.data && res.data.message) ? res.data.message : 'Không tải được danh sách kho.');
                    }
                }).fail(function(){
                    $btn.prop('disabled', false);
                    $st.css('color', '#dc2626').text('<?php echo esc_js(__('Không thể kết nối máy chủ.', 'lx-landing')); ?>');
                });
            });

            $(document).on('click', '.lx-ghtk-select-pick', function(){
                var id = $(this).data('id');
                $('[name="lx_kit_fields[field_lx_woo_ghtk_pick_address_id]"]').val(id).trigger('change');
                $('#lx-ghtk-pick-status').css('color', '#15803d').text('<?php echo esc_js(__('Đã chọn kho pick_address_id: ', 'lx-landing')); ?>' + id + ' (nhớ bấm Lưu thay đổi)');
            });

            $(document).on('click', '#lx-ghtk-btn-test-fee', function(){
                var $btn = $(this).prop('disabled', true);
                var $out = $('#lx-ghtk-tool-result').css('color', '#475569').text('<?php echo esc_js(__('Đang gọi API tính phí GHTK...', 'lx-landing')); ?>');
                $.post(ajaxurl, { action: 'lx_ghtk_test_fee', nonce: nonce }, function(res){
                    $btn.prop('disabled', false);
                    if (res && res.success) {
                        $out.css('color', '#15803d').text(res.data.message);
                    } else {
                        $out.css('color', '#dc2626').text((res && res.data && res.data.message) ? res.data.message : 'Lỗi kết nối');
                    }
                }).fail(function(){
                    $btn.prop('disabled', false);
                    $out.css('color', '#dc2626').text('<?php echo esc_js(__('Không thể kết nối máy chủ.', 'lx-landing')); ?>');
                });
            });

            $(document).on('click', '#lx-ghtk-btn-clear-logs', function(){
                var $btn = $(this).prop('disabled', true);
                $.post(ajaxurl, { action: 'lx_ghtk_clear_logs', nonce: nonce }, function(res){
                    if (res && res.success) {
                        $('#lx-ghtk-logs-pre').text('<?php echo esc_js(__('Chưa có bản ghi log nào.', 'lx-landing')); ?>');
                        $btn.remove();
                    } else {
                        $btn.prop('disabled', false);
                    }
                });
            });
        })(jQuery);
        </script>
        <?php
    }

    public static function ajax_load_pick_addresses()
    {
        if (!current_user_can('manage_woocommerce') || !check_ajax_referer('lx_ghtk_tools_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => __('Không hợp lệ.', 'lx-landing')]);
        }
        $items = LX_GHTK_API::get_pick_addresses();
        if (is_wp_error($items)) {
            wp_send_json_error(['message' => $items->get_error_message()]);
        }
        wp_send_json_success([
            'items'   => $items,
            'message' => sprintf(__('Đã tải %d kho lấy hàng từ GHTK. Bấm để chọn:', 'lx-landing'), count($items)),
        ]);
    }

    public static function ajax_test_fee()
    {
        if (!current_user_can('manage_woocommerce') || !check_ajax_referer('lx_ghtk_tools_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => __('Không hợp lệ.', 'lx-landing')]);
        }
        $origin = LX_GHTK_API::get_origin_config();
        $params = [
            'province'  => 'Thành phố Hồ Chí Minh',
            'district'  => 'Quận 1',
            'weight'    => 500,
            'value'     => 200000,
            'transport' => 'road',
        ];
        if ($origin['pick_address_id'] !== '') {
            $params['pick_address_id'] = $origin['pick_address_id'];
        } else {
            $params['pick_province'] = $origin['pick_province'] !== '' ? $origin['pick_province'] : 'Thành phố Hà Nội';
            $params['pick_district'] = $origin['pick_district'] !== '' ? $origin['pick_district'] : 'Quận Cầu Giấy';
        }
        $res = LX_GHTK_API::calculate_fee($params);
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()]);
        }
        wp_send_json_success([
            'message' => sprintf(
                __('Kết nối GHTK thành công! Phí test (500g → Quận 1, TP.HCM): %s đ (%s).', 'lx-landing'),
                number_format((float) ($res['fee'] ?? 0), 0, ',', '.'),
                (string) ($res['name'] ?? 'OK')
            ),
        ]);
    }

    public static function ajax_clear_logs()
    {
        if (!current_user_can('manage_woocommerce') || !check_ajax_referer('lx_ghtk_tools_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => __('Không hợp lệ.', 'lx-landing')]);
        }
        delete_option(LX_GHTK_API::OPTION_LOGS);
        wp_send_json_success();
    }
}

LX_Shipping_Hub::init();
