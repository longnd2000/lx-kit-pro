<?php

/**
 * LX Kit Pro — Native Settings Schema (Menu nổi bật, AI, Disk Quota, PIN, Reset)
 *
 * Hiển thị trên màn hình admin.php?page=lx-kit-pro bằng LX_Kit_UI (không dùng ACF Pro).
 * Lưu trữ vào options_lx_* để đồng bộ dữ liệu mượt mà với hệ thống.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('lx_kit/init', 'lx_kit_pro_register_settings_schema', 10);
function lx_kit_pro_register_settings_schema()
{
    if (!function_exists('lx_kit_register_field_group')) {
        return;
    }

    // 1. Menu Admin & Hệ thống vận hành
    lx_kit_register_field_group([
        'key'        => 'group_lx_kit_pro_admin_system',
        'title'      => __('1. Menu Admin Nổi Bật & Vận hành Hệ thống', 'lx-landing'),
        'menu_order' => 0,
        'location'   => [
            [
                [
                    'param'    => 'options_page',
                    'operator' => '==',
                    'value'    => 'lx-kit-pro',
                ],
            ],
        ],
        'fields'     => [
            [
                'key'           => 'field_lx_enable_highlighted_admin_menu',
                'label'         => __('Menu Admin Nổi Bật (LX Kit Pro)', 'lx-landing'),
                'name'          => 'lx_enable_highlighted_admin_menu',
                'type'          => 'true_false',
                'instructions'  => __('Làm nổi bật nhóm menu cốt lõi (Trang quản trị, Bài viết, Trang, Thư viện, Sản phẩm, Đơn hàng, Inbox, LX Kit Pro, Mở rộng...) và đưa lên đầu sidebar.', 'lx-landing'),
                'default_value' => 1,
                'ui'            => 1,
                'ui_on_text'    => __('Bật', 'lx-landing'),
                'ui_off_text'   => __('Tắt', 'lx-landing'),
            ],
            [
                'key'               => 'field_lx_enable_extensions_group_menu',
                'label'             => __('Gom nhóm menu "Mở rộng"', 'lx-landing'),
                'name'              => 'lx_enable_extensions_group_menu',
                'type'              => 'true_false',
                'instructions'      => __('Gom các CPT mở rộng, Tài khoản, Menu Settings và Tổng quan vào mục "Mở rộng".', 'lx-landing'),
                'default_value'     => 1,
                'ui'                => 1,
                'ui_on_text'        => __('Bật', 'lx-landing'),
                'ui_off_text'       => __('Tắt', 'lx-landing'),
                'conditional_logic' => [
                    [
                        [
                            'field'    => 'field_lx_enable_highlighted_admin_menu',
                            'operator' => '==',
                            'value'    => '1',
                        ],
                    ],
                ],
            ],
            [
                'key'           => 'field_lx_compact_admin_menu',
                'label'         => __('Chế độ Menu Admin Rút Gọn', 'lx-landing'),
                'name'          => 'lx_compact_admin_menu',
                'type'          => 'true_false',
                'default_value' => 0,
                'ui'            => 1,
                'ui_on_text'    => __('Rút gọn', 'lx-landing'),
                'ui_off_text'   => __('Đầy đủ', 'lx-landing'),
            ],
            [
                'key'               => 'field_lx_compact_menu_full_users',
                'label'             => __('User Admin được phép xem Menu Đầy Đủ', 'lx-landing'),
                'name'              => 'lx_compact_menu_full_users',
                'type'              => 'select',
                'choices'           => [],
                'ui'                => 1,
                'allow_null'        => 1,
                'multiple'          => 1,
                'return_format'     => 'value',
                'placeholder'       => __('Tìm theo user hoặc email...', 'lx-landing'),
                'conditional_logic' => [
                    [
                        [
                            'field'    => 'field_lx_compact_admin_menu',
                            'operator' => '==',
                            'value'    => '1',
                        ],
                    ],
                ],
            ],
            [
                'key'           => 'field_lx_enable_cf7_auto_translate',
                'label'         => __('Bật dịch tự động Contact Form 7', 'lx-landing'),
                'name'          => 'lx_enable_cf7_auto_translate',
                'type'          => 'true_false',
                'instructions'  => __('Hiển thị thanh chọn ngôn ngữ và nút "Dịch Auto" trong tab Thông báo và Chú ý khi chỉnh sửa Contact Form 7.', 'lx-landing'),
                'default_value' => 1,
                'ui'            => 1,
                'ui_on_text'    => __('Bật', 'lx-landing'),
                'ui_off_text'   => __('Tắt', 'lx-landing'),
            ],
            [
                'key'           => 'field_lx_enable_cf7_ai_mail',
                'label'         => __('Bật gợi ý nội dung AI Contact Form 7', 'lx-landing'),
                'name'          => 'lx_enable_cf7_ai_mail',
                'type'          => 'true_false',
                'instructions'  => __('Hiển thị nút "Tự động tạo Form Mail (Bằng AI)" trong tab Cấu hình Mail khi chỉnh sửa Contact Form 7.', 'lx-landing'),
                'default_value' => 1,
                'ui'            => 1,
                'ui_on_text'    => __('Bật', 'lx-landing'),
                'ui_off_text'   => __('Tắt', 'lx-landing'),
            ],
            [
                'key'           => 'field_lx_disk_quota_enabled',
                'label'         => __('Theo dõi dung lượng lưu trữ (Disk Monitor)', 'lx-landing'),
                'name'          => 'lx_disk_quota_enabled',
                'type'          => 'true_false',
                'instructions'  => __('Hiển thị dung lượng website trên Admin Bar, Dashboard & Media (quét wp-content).', 'lx-landing'),
                'default_value' => 1,
                'ui'            => 1,
                'ui_on_text'    => __('Bật', 'lx-landing'),
                'ui_off_text'   => __('Tắt', 'lx-landing'),
            ],
            [
                'key'               => 'field_lx_disk_quota_limit_mb',
                'label'             => __('Hạn mức dung lượng Disk tối đa (MB)', 'lx-landing'),
                'name'              => 'lx_disk_quota_limit_mb',
                'type'              => 'number',
                'instructions'      => __('Để trống hoặc nhập 0 nếu chỉ hiển thị dung lượng đang dùng (không giới hạn). Nhập > 0 để đặt hạn mức tối đa & tự khóa upload khi chạm ngưỡng.', 'lx-landing'),
                'default_value'     => '',
                'min'               => 0,
                'step'              => 1,
                'append'            => 'MB',
                'placeholder'       => __('Không giới hạn', 'lx-landing'),
                'conditional_logic' => [
                    [
                        [
                            'field'    => 'field_lx_disk_quota_enabled',
                            'operator' => '==',
                            'value'    => '1',
                        ],
                    ],
                ],
            ],
            [
                'key'           => 'field_lx_image_upload_limit_enabled',
                'label'         => __('Hạn chế dung lượng ảnh tải lên', 'lx-landing'),
                'name'          => 'lx_image_upload_limit_enabled',
                'type'          => 'true_false',
                'instructions'  => __('Chặn tải lên ảnh vượt quá 128 KB và hiển thị khung hướng dẫn nén TinyPNG trong Media.', 'lx-landing'),
                'default_value' => 1,
                'ui'            => 1,
                'ui_on_text'    => __('Bật', 'lx-landing'),
                'ui_off_text'   => __('Tắt', 'lx-landing'),
            ],
            [
                'key'           => 'field_lx_general_pin_lock_enabled',
                'label'         => __('Bật khóa bảo mật bằng mã PIN', 'lx-landing'),
                'name'          => 'lx_general_pin_lock_enabled',
                'type'          => 'true_false',
                'default_value' => 0,
                'ui'            => 1,
                'ui_on_text'    => __('Đang khóa', 'lx-landing'),
                'ui_off_text'   => __('Tắt', 'lx-landing'),
            ],
            [
                'key'               => 'field_lx_general_pin_code',
                'label'             => __('Mã PIN bảo mật (Chỉ nhập số)', 'lx-landing'),
                'name'              => 'lx_general_pin_code',
                'type'              => 'text',
                'placeholder'       => __('VD: 123456', 'lx-landing'),
                'conditional_logic' => [
                    [
                        [
                            'field'    => 'field_lx_general_pin_lock_enabled',
                            'operator' => '==',
                            'value'    => '1',
                        ],
                    ],
                ],
            ],
        ],
    ]);

    // 2. Cấu hình AI dùng chung (Post Demo, Yoast AI, Import SP AI)
    lx_kit_register_field_group([
        'key'        => 'group_lx_kit_pro_ai_keys',
        'title'      => __('2. Cấu hình AI & Kiến thức nền (Dùng chung)', 'lx-landing'),
        'menu_order' => 1,
        'location'   => [
            [
                [
                    'param'    => 'options_page',
                    'operator' => '==',
                    'value'    => 'lx-kit-pro',
                ],
            ],
        ],
        'fields'     => [
            [
                'key'          => 'field_lx_global_ai_keys',
                'label'        => __('Gemini API Keys', 'lx-landing'),
                'name'         => 'lx_global_ai_keys',
                'type'         => 'textarea',
                'instructions' => __('Lấy mã API tại <a href="https://aistudio.google.com/app/apikey" target="_blank">Google AI Studio</a>. Nhập mỗi dòng 1 key.', 'lx-landing'),
                'rows'         => 6,
            ],
            [
                'key'     => 'field_lx_global_ai_scan_action',
                'label'   => __('Tự động tạo Kiến thức nền từ Website', 'lx-landing'),
                'name'    => '',
                'type'    => 'message',
                'message' => '<button type="button" id="lx_scan_global_ai_btn" class="button button-primary" style="height:36px;font-weight:600;">' . __('Tự động quét dữ liệu & Lọc AI', 'lx-landing') . '</button>'
                    . '<span class="spinner" style="float:none;margin:0 8px;vertical-align:middle;"></span>'
                    . '<span class="lx-global-ai-scan-status" style="display:block;margin-top:8px;font-size:13px;color:#475569;">'
                    . __('Gom dữ liệu toàn website và lọc qua AI 1 lượt để điền tự động vào ô Kiến thức nền bên dưới.', 'lx-landing')
                    . '</span>',
            ],
            [
                'key'   => 'field_lx_global_ai_system_prompt',
                'label' => __('Kiến thức nền AI toàn hệ thống (System Prompt)', 'lx-landing'),
                'name'  => 'lx_global_ai_system_prompt',
                'type'  => 'textarea',
                'rows'  => 10,
            ],
        ],
    ]);

    // 3. WP Reset Local
    if (current_user_can('manage_options') && function_exists('lx_get_wp_reset_settings_html')) {
        lx_kit_register_field_group([
            'key'        => 'group_lx_kit_pro_wp_reset',
            'title'      => __('3. Làm mới WordPress (Reset WP Local)', 'lx-landing'),
            'menu_order' => 99,
            'location'   => [
                [
                    [
                        'param'    => 'options_page',
                        'operator' => '==',
                        'value'    => 'lx-kit-pro',
                    ],
                ],
            ],
            'fields'     => [
                [
                    'key'     => 'field_lx_wp_reset_action',
                    'label'   => __('Xóa trắng & Cài mới WordPress', 'lx-landing'),
                    'name'    => '',
                    'type'    => 'message',
                    'message' => lx_get_wp_reset_settings_html(),
                ],
            ],
        ]);
    }
}

add_filter('lx_kit/load_field/name=lx_compact_menu_full_users', function ($field) {
    if (!is_admin()) {
        return $field;
    }

    $admins  = get_users(['role__in' => ['administrator'], 'orderby' => 'user_login', 'order' => 'ASC']);
    $choices = [];
    foreach ((array) $admins as $user) {
        if (!is_object($user) || empty($user->ID)) {
            continue;
        }
        $login = !empty($user->user_login) ? $user->user_login : $user->display_name;
        $email = !empty($user->user_email) ? $user->user_email : __('chưa có email', 'lx-landing');
        $choices[(string) $user->ID] = $login . ' - ' . $email;
    }
    $field['choices'] = $choices;
    return $field;
});

add_action('admin_footer', function () {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || (!isset($_GET['page']) || $_GET['page'] !== 'lx-kit-pro')) {
        return;
    }
?>
    <script type="text/javascript">
        jQuery(document).ready(function($) {
            $(document).on('click', '#lx_scan_global_ai_btn', function(e) {
                e.preventDefault();
                var $btn = $(this);
                var $spinner = $btn.parent().find('.spinner');
                var $status = $btn.parent().find('.lx-global-ai-scan-status');
                if ($btn.hasClass('disabled')) return;

                var apiKeysVal = $('[data-field-name="lx_global_ai_keys"] textarea').val() || '';
                $btn.addClass('disabled').prop('disabled', true);
                $spinner.addClass('is-active');
                $status.css('color', '#64748b').text('<?php echo esc_js(__('Đang gom dữ liệu toàn website và lọc qua AI, vui lòng chờ vài giây...', 'lx-landing')); ?>');

                $.post(ajaxurl, {
                    action: 'lx_scan_global_ai_knowledge',
                    nonce: '<?php echo wp_create_nonce('lx_scan_global_ai_nonce'); ?>',
                    api_keys: apiKeysVal
                }, function(response) {
                    $spinner.removeClass('is-active');
                    $btn.removeClass('disabled').prop('disabled', false);
                    if (response && response.success && response.data) {
                        $status.css('color', '#16a34a').text(response.data.message);
                        if (typeof response.data.knowledge === 'string') {
                            $('[data-field-name="lx_global_ai_system_prompt"] textarea').val(response.data.knowledge).trigger('change');
                        }
                    } else {
                        var errMsg = (response && response.data && response.data.message) ? response.data.message : '<?php echo esc_js(__('Quét dữ liệu thất bại.', 'lx-landing')); ?>';
                        $status.css('color', '#dc2626').text(errMsg);
                    }
                }).fail(function() {
                    $spinner.removeClass('is-active');
                    $btn.removeClass('disabled').prop('disabled', false);
                    $status.css('color', '#dc2626').text('<?php echo esc_js(__('Không thể kết nối máy chủ hoặc quá thời gian chờ.', 'lx-landing')); ?>');
                });
            });
        });
    </script>
<?php
});
