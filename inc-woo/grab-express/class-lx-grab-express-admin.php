<?php
/**
 * LX Kit Pro — GrabExpress Admin Settings, Tools & Logs
 *
 * Đăng ký submenu "GrabExpress" dưới LX Kit Pro (Zero ACF Pro)
 * kèm công cụ Test OAuth Token, Geocode tọa độ cửa hàng và xem log API.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Grab_Express_Admin
{
    const PAGE_SLUG = 'lx-kit-woo-grab-express';

    public static function init()
    {
        add_action('lx_kit/init', [__CLASS__, 'register_settings_page'], 33);
        add_action('admin_footer', [__CLASS__, 'render_admin_footer_js']);
        add_action('wp_ajax_lx_grab_test_oauth', [__CLASS__, 'ajax_test_oauth']);
        add_action('wp_ajax_lx_grab_parse_gmaps_link', [__CLASS__, 'ajax_parse_gmaps_link']);
        add_action('wp_ajax_lx_grab_clear_logs', [__CLASS__, 'ajax_clear_logs']);
    }

    /**
     * Đọc danh sách 5 thành phố lớn hỗ trợ GrabExpress và map tên -> code từ province.json.
     */
    private static function get_provinces_data()
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $choices = ['' => __('-- Chọn Thành phố hỗ trợ --', 'lx-landing')];
        $map     = [];
        $file    = LX_KIT_WOO_PATH . 'json/province.json';
        if (file_exists($file)) {
            $items = json_decode((string) file_get_contents($file), true);
            if (is_array($items)) {
                foreach ($items as $p) {
                    if (!empty($p['name']) && !empty($p['code']) && LX_Grab_Express_API::is_supported_province($p['name'])) {
                        $choices[$p['name']] = $p['name'];
                        $map[$p['name']]     = (string) $p['code'];
                    }
                }
            }
        }
        $cache = ['choices' => $choices, 'map' => $map];
        return $cache;
    }

    /**
     * Đọc danh sách Xã/Phường theo Tỉnh/TP đã lưu để render sẵn trong admin.
     */
    private static function get_ward_choices_for_province($province_name)
    {
        $choices = ['' => __('-- Chọn Xã / Phường --', 'lx-landing')];
        $pdata   = self::get_provinces_data();
        $code    = $pdata['map'][$province_name] ?? '';
        if ($code === '') {
            return $choices;
        }

        $ward_file = LX_KIT_WOO_PATH . 'json/ward.json';
        if (file_exists($ward_file)) {
            $wards = json_decode((string) file_get_contents($ward_file), true);
            if (is_array($wards)) {
                foreach ($wards as $w) {
                    if (!empty($w['name']) && isset($w['parent_code']) && (string) $w['parent_code'] === $code) {
                        $choices[$w['name']] = $w['name'];
                    }
                }
            }
        }
        return $choices;
    }

    /**
     * Đăng ký trang cài đặt GrabExpress (tối giản, mặc định hệ thống các thông số kỹ thuật).
     */
    public static function register_settings_page()
    {
        if (!function_exists('lx_kit_register_options_sub_page') || !function_exists('lx_kit_register_field_group')) {
            return;
        }

        lx_kit_register_options_sub_page([
            'page_title'  => __('Cấu hình GrabExpress Shipping', 'lx-landing'),
            'menu_title'  => __('GrabExpress', 'lx-landing'),
            'parent_slug' => 'lx-kit-pro',
            'menu_slug'   => self::PAGE_SLUG,
            'capability'  => 'manage_woocommerce',
            'position'    => 13,
        ]);

        $store_country_state = (string) get_option('woocommerce_default_country', 'VN:Hà Nội');
        $default_province    = '';
        if (strpos($store_country_state, ':') !== false) {
            [, $default_province] = explode(':', $store_country_state, 2);
        }
        if (!LX_Grab_Express_API::is_supported_province($default_province)) {
            $default_province = 'Hà Nội';
        }
        $pdata          = self::get_provinces_data();
        $saved_province = trim((string) lx_grab_get_opt('lx_woo_grab_origin_province', $default_province));
        $ward_choices   = self::get_ward_choices_for_province($saved_province);

        $saved_env = (string) lx_grab_get_opt('lx_woo_grab_env', 'sandbox');
        $is_prod   = ($saved_env === 'production');

        $api_fields = [
            [
                'key'           => 'field_lx_woo_grab_enable',
                'label'         => __('Bật tính năng GrabExpress', 'lx-landing'),
                'name'          => 'lx_woo_grab_enable',
                'type'          => 'true_false',
                'ui'            => 1,
                'ui_on_text'    => __('Bật', 'lx-landing'),
                'ui_off_text'   => __('Tắt', 'lx-landing'),
                'default_value' => 0,
                'message'       => __('Tự động tính phí ship GrabExpress (Giao nhanh INSTANT, Xe máy BIKE) tại HN, TP.HCM, Hải Phòng, Đà Nẵng, Cần Thơ; ngoại tỉnh không bán.', 'lx-landing'),
            ],
            [
                'key'           => 'field_lx_woo_grab_env',
                'label'         => __('Môi trường API', 'lx-landing'),
                'name'          => 'lx_woo_grab_env',
                'type'          => 'select',
                'default_value' => 'sandbox',
                'choices'       => [
                    'sandbox'    => __('Sandbox (Thử nghiệm)', 'lx-landing'),
                    'production' => __('Production (Chạy thật)', 'lx-landing'),
                ],
            ],
            [
                'key'          => 'field_lx_woo_grab_client_id',
                'label'        => __('Grab Client ID', 'lx-landing'),
                'name'         => 'lx_woo_grab_client_id',
                'type'         => 'text',
                'instructions' => __('Lấy từ Grab Developer Portal (bắt buộc để tính phí ship và đặt giao hàng qua GrabExpress API).', 'lx-landing'),
            ],
            [
                'key'   => 'field_lx_woo_grab_client_secret',
                'label' => __('Grab Client Secret', 'lx-landing'),
                'name'  => 'lx_woo_grab_client_secret',
                'type'  => 'password',
            ],
            [
                'key'     => 'field_lx_woo_grab_sandbox_guide',
                'label'   => __('Hướng dẫn đăng ký Sandbox & Production', 'lx-landing'),
                'name'    => '',
                'type'    => 'message',
                'message' => '<div id="lx-grab-env-guide" style="display:flex;flex-direction:column;gap:10px;line-height:1.65;color:#334155;">'
                    . '<div id="lx-grab-guide-sandbox" style="padding:12px 14px;background:#eff6ff;border:1.5px solid #2563eb;border-radius:8px;' . ($is_prod ? 'display:none;' : '') . '">'
                    . '<strong>' . esc_html__('1. Môi trường Sandbox (Thử nghiệm miễn phí):', 'lx-landing') . '</strong>'
                    . '<ol style="margin:6px 0 4px;padding-left:18px;">'
                    . '<li>Đăng ký tài khoản / yêu cầu mở Sandbox tại <a href="https://developer.grab.com/contact-us" target="_blank" rel="noopener noreferrer">https://developer.grab.com/contact-us</a>, sau đó đăng nhập vào <a href="https://developer.grab.com/" target="_blank" rel="noopener noreferrer">Grab Developer Portal</a>.</li>'
                    . '<li>Tạo <strong>Project</strong> mới → ở mục chọn sản phẩm (Product/API), chọn đúng <strong>GrabExpress</strong>.</li>'
                    . '<li>Vào tab <strong>Configurations</strong> trên Sandbox, chọn quốc gia <strong>Vietnam (+84 / VND)</strong> <em>(bắt buộc trước khi gọi API)</em>.</li>'
                    . '<li>Vào <strong>Project → Add OAuth 2.0 Clients</strong>, tạo client để lấy <strong>Client ID</strong> & <strong>Client Secret</strong> Sandbox (scope: <code>grab_express.partner_deliveries</code>).</li>'
                    . '<li>Dán 2 khóa vào trên → <strong>Lưu thay đổi</strong> → bấm <strong>Test lấy OAuth2 Token Grab</strong> ở mục 3 bên dưới.</li>'
                    . '</ol>'
                    . '</div>'
                    . '<div id="lx-grab-guide-production" style="padding:12px 14px;background:#f0fdf4;border:1.5px solid #00b14f;border-radius:8px;' . ($is_prod ? '' : 'display:none;') . '">'
                    . '<strong>' . esc_html__('2. Môi trường Production (Chạy thật):', 'lx-landing') . '</strong>'
                    . '<ol style="margin:6px 0 4px;padding-left:18px;">'
                    . '<li>Hoàn tất kiểm thử các kịch bản đặt đơn / hủy đơn trên <strong>Sandbox</strong>.</li>'
                    . '<li>Liên hệ <strong>GrabExpress Business PIC</strong> để ký hợp đồng thương mại và yêu cầu mở quyền Production cho các thành phố: <strong>Hà Nội, TP.HCM, Hải Phòng, Đà Nẵng, Cần Thơ</strong>.</li>'
                    . '<li>Gửi <strong>Tracking Webhook URL</strong> và <strong>Webhook Authorization Token</strong> (lấy sẵn ở mục 3 bên dưới) cho <strong>GrabExpress Tech Support</strong> để cấu hình nhận callback trạng thái.</li>'
                    . '<li>Nhận <strong>Client ID</strong> & <strong>Client Secret Production</strong> (khác với khóa Sandbox), điền vào 2 ô trên và chuyển Môi trường API sang <strong>Production</strong>.</li>'
                    . '</ol>'
                    . '</div>'
                    . '</div>',
            ],
            [
                'key'     => 'field_lx_woo_grab_system_defaults_note',
                'label'   => __('Thông số mặc định hệ thống', 'lx-landing'),
                'name'    => '',
                'type'    => 'message',
                'message' => '<div style="line-height:1.65;color:#334155;">'
                    . '• <strong>Dịch vụ & Phương tiện:</strong> Giao nhanh (<code>INSTANT</code>) — Xe máy (<code>BIKE</code>).<br>'
                    . '• <strong>Phạm vi phục vụ:</strong> Hà Nội, TP. Hồ Chí Minh, Hải Phòng, Đà Nẵng, Cần Thơ (ngoại tỉnh không hỗ trợ đặt hàng).<br>'
                    . '• <strong>Khung giờ giao hàng:</strong> Sáng (<code>08:00 - 11:00</code>) & Chiều (<code>14:00 - 17:00</code>). Quá giờ sáng tự ẩn Sáng; quá giờ chiều chỉ chọn từ ngày tiếp theo.<br>'
                    . '• <strong>Đẩy đơn & Trạng thái:</strong> Chuyển đơn sang <code>Chuyển giao hàng</code> để gọi GrabExpress API; Webhook tự cập nhật sang <code>Giao hàng thành công</code> hoặc <code>Giao hàng thất bại</code>.'
                    . '</div>',
            ],
        ];

        $saved_lat = trim((string) lx_grab_get_opt('lx_woo_grab_origin_lat', ''));
        $saved_lng = trim((string) lx_grab_get_opt('lx_woo_grab_origin_lng', ''));
        $has_coords = ($saved_lat !== '' && $saved_lng !== '' && (float) $saved_lat != 0.0 && (float) $saved_lng != 0.0);
        $gmaps_url  = $has_coords ? ('https://www.google.com/maps?q=' . rawurlencode($saved_lat . ',' . $saved_lng)) : '#';

        $origin_fields = [
            [
                'key'           => 'field_lx_woo_grab_sender_name',
                'label'         => __('Tên cửa hàng / Người gửi', 'lx-landing'),
                'name'          => 'lx_woo_grab_sender_name',
                'type'          => 'text',
                'default_value' => get_bloginfo('name'),
            ],
            [
                'key'         => 'field_lx_woo_grab_sender_phone',
                'label'       => __('Số điện thoại cửa hàng', 'lx-landing'),
                'name'        => 'lx_woo_grab_sender_phone',
                'type'        => 'text',
                'placeholder' => '0912345678',
            ],
            [
                'key'           => 'field_lx_woo_grab_origin_province',
                'label'         => __('Thành phố điểm lấy hàng', 'lx-landing'),
                'name'          => 'lx_woo_grab_origin_province',
                'type'          => 'select',
                'ui'            => 1,
                'choices'       => $pdata['choices'],
                'default_value' => $default_province,
            ],
            [
                'key'           => 'field_lx_woo_grab_origin_ward',
                'label'         => __('Xã / Phường điểm lấy hàng', 'lx-landing'),
                'name'          => 'lx_woo_grab_origin_ward',
                'type'          => 'select',
                'ui'            => 1,
                'choices'       => $ward_choices,
                'default_value' => '',
            ],
            [
                'key'           => 'field_lx_woo_grab_origin_address',
                'label'         => __('Địa chỉ chi tiết điểm lấy hàng', 'lx-landing'),
                'name'          => 'lx_woo_grab_origin_address',
                'type'          => 'text',
                'default_value' => (string) get_option('woocommerce_store_address', ''),
                'placeholder'   => 'VD: 123 Nguyễn Trãi',
            ],
            [
                'key'     => 'field_lx_woo_grab_origin_gmaps_url',
                'label'   => __('Link Google Maps cửa hàng', 'lx-landing'),
                'name'    => '',
                'type'    => 'message',
                'message' => '<input type="text" id="lx-grab-gmaps-url-input" class="lx-ui-input" placeholder="https://www.google.com/maps/place/.../@21.0120723,105.7827833..." autocomplete="off" />'
                    . '<p class="description" style="margin:6px 0 0;">'
                    . esc_html__('Dán link Google Maps (hoặc link rút gọn maps.app.goo.gl) để tự động lấy Tên cửa hàng, Vĩ độ & Kinh độ (link không lưu lại sau khi tải trang).', 'lx-landing')
                    . '</p>',
            ],
            [
                'key'     => 'field_lx_woo_grab_gmaps_preview',
                'label'   => __('Xem trước vị trí cửa hàng', 'lx-landing'),
                'name'    => '',
                'type'    => 'message',
                'message' => '<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">'
                    . '<a id="lx-grab-gmaps-link" href="' . esc_url($gmaps_url) . '" target="_blank" rel="noopener noreferrer" class="button button-secondary"' . ($has_coords ? '' : ' style="display:none;"') . '>'
                    . esc_html__('Xem trên Google Maps ↗', 'lx-landing')
                    . '</a>'
                    . '<span id="lx-grab-geocode-status" style="font-size:13px;"></span>'
                    . '</div>',
            ],
            [
                'key'          => 'field_lx_woo_grab_origin_lat',
                'label'        => __('Vĩ độ (Latitude)', 'lx-landing'),
                'name'         => 'lx_woo_grab_origin_lat',
                'type'         => 'text',
                'placeholder'  => '21.0285110',
                'instructions' => __('Tự động điền khi dán Link Google Maps cửa hàng ở trên.', 'lx-landing'),
            ],
            [
                'key'         => 'field_lx_woo_grab_origin_lng',
                'label'       => __('Kinh độ (Longitude)', 'lx-landing'),
                'name'        => 'lx_woo_grab_origin_lng',
                'type'        => 'text',
                'placeholder' => '105.8048170',
            ],
        ];

        lx_kit_register_field_group([
            'key'        => 'group_lx_kit_woo_grab_express_api',
            'title'      => __('1. Kết nối GrabExpress API', 'lx-landing'),
            'menu_order' => 0,
            'location'   => [[['param' => 'options_page', 'operator' => '==', 'value' => self::PAGE_SLUG]]],
            'fields'     => $api_fields,
        ]);

        lx_kit_register_field_group([
            'key'        => 'group_lx_kit_woo_grab_express_origin',
            'title'      => __('2. Địa chỉ cửa hàng', 'lx-landing'),
            'menu_order' => 1,
            'location'   => [[['param' => 'options_page', 'operator' => '==', 'value' => self::PAGE_SLUG]]],
            'fields'     => $origin_fields,
        ]);

        $webhook_url   = rest_url('lx-kit/v1/grab-express/webhook');
        $webhook_token = LX_Grab_Express_API::get_webhook_token();
        $logs          = get_option(LX_Grab_Express_API::OPTION_LOGS, []);
        if (!is_array($logs)) {
            $logs = [];
        }

        $tools_html = '<div style="line-height:1.7;">'
            . '<div style="margin-bottom:10px;">'
            . '<button type="button" id="lx-grab-btn-test-oauth" class="button button-secondary">' . esc_html__('Test lấy OAuth2 Token Grab', 'lx-landing') . '</button> '
            . '<span id="lx-grab-tool-result" style="margin-left:8px;font-size:13px;"></span>'
            . '</div>'
            . '<div style="padding:10px 12px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:8px;margin-bottom:12px;">'
            . '<div><strong>' . esc_html__('Tracking Webhook URL:', 'lx-landing') . '</strong><br>'
            . '<code style="display:inline-block;margin-top:4px;padding:4px 8px;background:#fff;border:1px solid #e2e8f0;border-radius:4px;user-select:all;">' . esc_html($webhook_url) . '</code></div>'
            . '<div style="margin-top:8px;"><strong>' . esc_html__('Webhook Authorization Token:', 'lx-landing') . '</strong><br>'
            . '<code style="display:inline-block;margin-top:4px;padding:4px 8px;background:#fff;border:1px solid #e2e8f0;border-radius:4px;user-select:all;">' . esc_html($webhook_token) . '</code></div>'
            . '</div>'
            . '<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;">'
            . '<strong>' . esc_html__('Nhật ký GrabExpress API (30 dòng gần nhất)', 'lx-landing') . '</strong>'
            . (!empty($logs) ? '<button type="button" id="lx-grab-btn-clear-logs" class="button button-small">' . esc_html__('Xóa nhật ký', 'lx-landing') . '</button>' : '')
            . '</div>'
            . '<pre id="lx-grab-logs-pre" style="max-height:200px;overflow:auto;background:#0f172a;color:#e2e8f0;padding:10px 12px;border-radius:8px;font-size:12px;line-height:1.5;margin:0;">'
            . (!empty($logs) ? esc_html(implode("\n", $logs)) : esc_html__('Chưa có bản ghi log nào.', 'lx-landing'))
            . '</pre>'
            . '</div>';

        lx_kit_register_field_group([
            'key'        => 'group_lx_kit_woo_grab_express_tools',
            'title'      => __('3. Webhook & Nhật ký API', 'lx-landing'),
            'menu_order' => 2,
            'location'   => [[['param' => 'options_page', 'operator' => '==', 'value' => self::PAGE_SLUG]]],
            'fields'     => [
                [
                    'key'     => 'field_lx_woo_grab_tools_panel',
                    'label'   => __('Kiểm tra & Webhook', 'lx-landing'),
                    'name'    => '',
                    'type'    => 'message',
                    'message' => $tools_html,
                ],
            ],
        ]);
    }

    /**
     * Nạp JS xử lý Xã/Phường, Lấy tọa độ cửa hàng (Nominatim Free), Test OAuth & Xóa log.
     */
    public static function render_admin_footer_js()
    {
        if (!isset($_GET['page']) || $_GET['page'] !== self::PAGE_SLUG) {
            return;
        }
        $nonce = wp_create_nonce('lx_grab_tools_nonce');
        ?>
        <script type="text/javascript">
        (function($){
            var nonce = '<?php echo esc_js($nonce); ?>';
            var $out = $('#lx-grab-tool-result');
            var provinceMap = <?php echo wp_json_encode(self::get_provinces_data()['map'], JSON_UNESCAPED_UNICODE); ?>;
            var wardJsonUrl = <?php echo wp_json_encode(LX_KIT_WOO_URL . 'json/ward.json'); ?>;
            var savedWard = <?php echo wp_json_encode((string) lx_grab_get_opt('lx_woo_grab_origin_ward', ''), JSON_UNESCAPED_UNICODE); ?>;
            var cachedWards = null;

            function loadOriginWards(cb) {
                if (cachedWards !== null) {
                    cb(cachedWards);
                    return;
                }
                $.getJSON(wardJsonUrl, function(data) {
                    cachedWards = data || {};
                    cb(cachedWards);
                });
            }

            function populateOriginWards(provinceName, keepSaved) {
                var $ward = $('[name="lx_kit_fields[field_lx_woo_grab_origin_ward]"]');
                if (!$ward.length) return;
                var code = provinceMap[provinceName] || '';
                var targetWard = keepSaved ? (savedWard || $ward.val() || '') : '';

                $ward.empty().append('<option value=""><?php echo esc_js(__('-- Chọn Xã / Phường --', 'lx-landing')); ?></option>');
                if (!code) {
                    $ward.val('').trigger('change');
                    return;
                }

                loadOriginWards(function(wards) {
                    var matched = '';
                    $.each(wards, function(_, w) {
                        if (String(w.parent_code) === String(code)) {
                            var opt = new Option(w.name, w.name, false, false);
                            $ward.append(opt);
                            if (targetWard && targetWard.toLowerCase() === String(w.name).toLowerCase()) {
                                matched = w.name;
                            }
                        }
                    });
                    $ward.val(matched || '').trigger('change');
                });
            }

            $(document).on('change', '[name="lx_kit_fields[field_lx_woo_grab_origin_province]"]', function() {
                savedWard = '';
                populateOriginWards($(this).val() || '', false);
            });

            var initProv = $('[name="lx_kit_fields[field_lx_woo_grab_origin_province]"]').val() || '';
            if (initProv && $('[name="lx_kit_fields[field_lx_woo_grab_origin_ward]"] option').length <= 1) {
                populateOriginWards(initProv, true);
            }

            function toggleEnvGuide() {
                var env = $('[name="lx_kit_fields[field_lx_woo_grab_env]"]').val() || 'sandbox';
                var $sb = $('#lx-grab-guide-sandbox');
                var $pd = $('#lx-grab-guide-production');
                if (!$sb.length || !$pd.length) return;
                if (env === 'production') {
                    $sb.hide();
                    $pd.show();
                } else {
                    $pd.hide();
                    $sb.show();
                }
            }
            $(document).on('change', '[name="lx_kit_fields[field_lx_woo_grab_env]"]', toggleEnvGuide);
            toggleEnvGuide();

            $(document).on('click', '#lx-grab-btn-test-oauth', function(){
                var $btn = $(this).prop('disabled', true);
                var $out = $('#lx-grab-tool-result');
                $out.css('color', '#475569').text('<?php echo esc_js(__('Đang gọi OAuth2 Token...', 'lx-landing')); ?>');
                $.post(ajaxurl, { action: 'lx_grab_test_oauth', nonce: nonce }, function(res){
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

            $(document).on('click', '#lx-grab-btn-clear-logs', function(){
                var $btn = $(this).prop('disabled', true);
                $.post(ajaxurl, { action: 'lx_grab_clear_logs', nonce: nonce }, function(res){
                    if (res && res.success) {
                        $('#lx-grab-logs-pre').text('<?php echo esc_js(__('Chưa có bản ghi log nào.', 'lx-landing')); ?>');
                        $btn.remove();
                    } else {
                        $btn.prop('disabled', false);
                    }
                });
            });

            function updateGmapsLink(lat, lng) {
                var $link = $('#lx-grab-gmaps-link');
                if (!$link.length) return;
                var latStr = $.trim(String(lat || ''));
                var lngStr = $.trim(String(lng || ''));
                if (latStr && lngStr && parseFloat(latStr) !== 0 && parseFloat(lngStr) !== 0) {
                    $link.attr('href', 'https://www.google.com/maps?q=' + encodeURIComponent(latStr + ',' + lngStr)).show();
                } else {
                    $link.hide();
                }
            }

            function extractCoordsFromMapsUrl(url) {
                url = $.trim(String(url || ''));
                if (!url) return null;
                var lat = null, lng = null, placeName = '';
                var m3d = url.match(/!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/g);
                if (m3d && m3d.length) {
                    var last = m3d[m3d.length - 1].match(/!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/);
                    if (last) { lat = last[1]; lng = last[2]; }
                }
                if (lat === null) {
                    var mAt = url.match(/@(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/);
                    if (mAt) { lat = mAt[1]; lng = mAt[2]; }
                }
                if (lat === null) {
                    var mQ = url.match(/[?&](?:q|ll|center)=(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/);
                    if (mQ) { lat = mQ[1]; lng = mQ[2]; }
                }
                if (lat === null) return null;

                var mPlace = url.match(/\/maps\/place\/([^\/@]+)/i);
                if (mPlace && mPlace[1]) {
                    try {
                        var decoded = $.trim(decodeURIComponent(mPlace[1].replace(/\+/g, ' ')));
                        if (decoded && !/^\d+[°\d\.\'\"]+[NS][,\s]+\d+/i.test(decoded) && !/^-?\d+\.\d+,\s*-?\d+\.\d+$/.test(decoded)) {
                            placeName = decoded;
                        }
                    } catch (e) {}
                }
                return { lat: lat, lng: lng, placeName: placeName };
            }

            var gmapsTimer = null;
            $(document).on('input paste change', '#lx-grab-gmaps-url-input', function() {
                var val = $.trim($(this).val() || '');
                var $geoStatus = $('#lx-grab-geocode-status');
                if (!val) return;

                var coords = extractCoordsFromMapsUrl(val);
                if (coords) {
                    $('[name="lx_kit_fields[field_lx_woo_grab_origin_lat]"]').val(coords.lat);
                    $('[name="lx_kit_fields[field_lx_woo_grab_origin_lng]"]').val(coords.lng);
                    if (coords.placeName) {
                        $('[name="lx_kit_fields[field_lx_woo_grab_sender_name]"]').val(coords.placeName);
                    }
                    updateGmapsLink(coords.lat, coords.lng);
                    $geoStatus.css('color', '#15803d').text('<?php echo esc_js(__('Đã tách tọa độ từ link Google Maps: ', 'lx-landing')); ?>' + coords.lat + ', ' + coords.lng + (coords.placeName ? ' (' + coords.placeName + ')' : ''));
                    return;
                }

                if (/^https?:\/\/(?:www\.)?(?:maps\.app\.goo\.gl|goo\.gl\/maps)/i.test(val)) {
                    if (gmapsTimer) clearTimeout(gmapsTimer);
                    gmapsTimer = setTimeout(function() {
                        $geoStatus.css('color', '#475569').text('<?php echo esc_js(__('Đang giải mã link Google Maps rút gọn...', 'lx-landing')); ?>');
                        $.post(ajaxurl, {
                            action: 'lx_grab_parse_gmaps_link',
                            nonce: nonce,
                            url: val
                        }, function(res) {
                            if (res && res.success && res.data) {
                                $('[name="lx_kit_fields[field_lx_woo_grab_origin_lat]"]').val(res.data.lat);
                                $('[name="lx_kit_fields[field_lx_woo_grab_origin_lng]"]').val(res.data.lng);
                                if (res.data.place_name) {
                                    $('[name="lx_kit_fields[field_lx_woo_grab_sender_name]"]').val(res.data.place_name);
                                }
                                updateGmapsLink(res.data.lat, res.data.lng);
                                $geoStatus.css('color', '#15803d').text(res.data.message);
                            } else {
                                $geoStatus.css('color', '#dc2626').text((res && res.data && res.data.message) ? res.data.message : 'Không tách được tọa độ.');
                            }
                        });
                    }, 300);
                }
            });

            $(document).on('input change', '[name="lx_kit_fields[field_lx_woo_grab_origin_lat]"], [name="lx_kit_fields[field_lx_woo_grab_origin_lng]"]', function() {
                updateGmapsLink(
                    $('[name="lx_kit_fields[field_lx_woo_grab_origin_lat]"]').val(),
                    $('[name="lx_kit_fields[field_lx_woo_grab_origin_lng]"]').val()
                );
            });
        })(jQuery);
        </script>
        <?php
    }

    public static function ajax_test_oauth()
    {
        if (!current_user_can('manage_woocommerce') || !check_ajax_referer('lx_grab_tools_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => __('Không hợp lệ.', 'lx-landing')]);
        }
        $res = LX_Grab_Express_API::get_access_token(true);
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()]);
        }
        wp_send_json_success([
            'message' => sprintf(__('Kết nối GrabExpress OAuth2 thành công! Token hết hạn sau %d giây.', 'lx-landing'), (int) ($res['expires_in'] ?? 0)),
        ]);
    }

    public static function ajax_parse_gmaps_link()
    {
        if (!current_user_can('manage_woocommerce') || !check_ajax_referer('lx_grab_tools_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => __('Không hợp lệ.', 'lx-landing')]);
        }
        $url = isset($_POST['url']) ? esc_url_raw(wp_unslash($_POST['url'])) : '';
        $res = LX_Grab_Express_API::extract_coords_from_google_maps_url($url);
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message()]);
        }
        update_option('options_lx_woo_grab_origin_lat', (string) $res['latitude']);
        update_option('options_lx_woo_grab_origin_lng', (string) $res['longitude']);

        if (!empty($res['place_name'])) {
            update_option('options_lx_woo_grab_sender_name', $res['place_name']);
        }

        wp_send_json_success([
            'lat'        => $res['latitude'],
            'lng'        => $res['longitude'],
            'place_name' => $res['place_name'] ?? '',
            'message'    => sprintf(__('Đã tách & lưu tọa độ từ Google Maps: %1$s, %2$s.', 'lx-landing'), $res['latitude'], $res['longitude']),
        ]);
    }

    public static function ajax_clear_logs()
    {
        if (!current_user_can('manage_woocommerce') || !check_ajax_referer('lx_grab_tools_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => __('Không hợp lệ.', 'lx-landing')]);
        }
        delete_option(LX_Grab_Express_API::OPTION_LOGS);
        wp_send_json_success();
    }
}
