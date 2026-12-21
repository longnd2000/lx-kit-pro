<?php

/**
 * Website Security Checklist
 * 
 * Provides a checklist of security hardening measures that can be toggled.
 * 
 * @package lx-landing
 */

/**
 * Register security settings.
 */
function lx_security_register_settings()
{
    register_setting('lx_security_group', 'lx_security_options', [
        'type' => 'array',
        'default' => [],
    ]);

    $options = get_option('lx_security_options');
    if (empty($options)) {
        lx_security_set_defaults();
        $options = get_option('lx_security_options');
    }

    // Migrate old default limit_upload_size_mb from 2MB to 20MB
    if (is_array($options) && isset($options['limit_upload_size_mb']) && $options['limit_upload_size_mb'] == '2') {
        $options['limit_upload_size_mb'] = '20';
        update_option('lx_security_options', $options);
    }

    // Auto-enable limit_cookie_expiration for enhanced client website security
    if (!get_option('lx_security_migrated_cookie_expiration')) {
        if (is_array($options)) {
            $options['limit_cookie_expiration'] = '1';
            update_option('lx_security_options', $options);
        }
        update_option('lx_security_migrated_cookie_expiration', '1');
    }
}
add_action('admin_init', 'lx_security_register_settings');

/**
 * Add security settings page to the menu.
 */
function lx_security_add_menu()
{
    add_submenu_page(
        'lx-kit-pro',
        __('Cấu hình Bảo mật website', 'lx-landing'),
        __('Bảo mật website', 'lx-landing'),
        'manage_options',
        'lx-security',
        'lx_render_security_page',
        2
    );
}
add_action('admin_menu', 'lx_security_add_menu', 30);

/**
 * Enqueue Media Uploader for the security settings page.
 */
function lx_security_admin_scripts($hook)
{
    if ((isset($_GET['page']) && $_GET['page'] === 'lx-security') || substr((string) $hook, -17) === '_page_lx-security') {
        wp_enqueue_media();
    }
}
add_action('admin_enqueue_scripts', 'lx_security_admin_scripts');

/**
 * Render the security settings page.
 */
function lx_render_security_page()
{
    $options = get_option('lx_security_options', []);
    if (!is_array($options)) $options = [];

    $checklist = [
        'hide_wp_version' => [
            'label' => __('Ẩn phiên bản WordPress', 'lx-landing'),
            'desc'  => __('Loại bỏ thông tin phiên bản WordPress trong mã nguồn (head, scripts, RSS) để tránh bị tin tặc dò tìm lỗ hổng.', 'lx-landing')
        ],
        'disallow_file_mods' => [
            'label' => __('Chế độ Read-Only (Lock Files & Plugins)', 'lx-landing'),
            'desc'  => __('<strong>Nghiêm ngặt:</strong> Khóa tính năng tự ý cài đặt, cập nhật, xóa Plugin/Theme và sửa mã nguồn. Hệ thống đảm bảo <strong>hoạt động 100% của LiteSpeed Cache & các bộ nhớ đệm</strong>: đánh cache các trang và xóa cache (Purge) vẫn vận hành mượt mà, không bị gián đoạn.', 'lx-landing'),
            'warning' => true
        ],

        'cleanup_head' => [
            'label' => __('Dọn dẹp Header (RSD, WLW, Generator)', 'lx-landing'),
            'desc'  => __('Loại bỏ các liên kết không cần thiết như RSD, WLW Manifest và Shortlink giúp website sạch sẽ và bảo mật hơn.', 'lx-landing')
        ],
        'disable_emoji' => [
            'label' => __('Tắt Emoji', 'lx-landing'),
            'desc'  => __('Vô hiệu hóa các scripts và styles phục vụ Emoji giúp tăng tốc website và giảm thiểu rủi ro.', 'lx-landing')
        ],
        'hide_login_logo' => [
            'label' => __('Ẩn Logo WordPress trang đăng nhập', 'lx-landing'),
            'desc'  => __('Ẩn logo WordPress mặc định tại trang wp-login.php để tăng tính chuyên nghiệp và giảm nhận diện WP.', 'lx-landing')
        ],
        'remove_admin_bar_logo' => [
            'label' => __('Ẩn Logo WordPress thanh công cụ', 'lx-landing'),
            'desc'  => __('Xóa logo WordPress ở góc trên bên trái của thanh Admin Bar.', 'lx-landing')
        ],

        'hide_login_errors' => [
            'label' => __('Ẩn thông báo lỗi đăng nhập cụ thể', 'lx-landing'),
            'desc'  => __('Chỉ hiển thị thông báo lỗi chung chung khi đăng nhập sai, không tiết lộ tên user tồn tại hay không.', 'lx-landing')
        ],
        'disable_lost_password' => [
            'label' => __('Tắt chức năng Quên mật khẩu', 'lx-landing'),
            'desc'  => __('Ẩn liên kết "Lost your password?" và vô hiệu hóa tính năng reset mật khẩu tự động.', 'lx-landing')
        ],
        'disable_wp_cron' => [
            'label' => __('Tắt WP-Cron ảo (Disable Virtual Cron)', 'lx-landing'),
            'desc'  => __('Tắt tiến trình chạy ngầm WP-Cron tự kích hoạt khi có khách truy cập để giảm tải CPU và tăng tốc độ phản hồi cho website. Khuyến nghị thiết lập Cron Job thực tế trên hosting/cPanel (chạy wget/curl gọi file <code>wp-cron.php</code> định kỳ).', 'lx-landing')
        ],
        'limit_upload_size' => [
            'label' => __('Giới hạn dung lượng tải lên', 'lx-landing'),
            'desc'  => __('Giới hạn kích thước file tối đa khi tải lên để bảo vệ dung lượng lưu trữ. Nếu không bật, giới hạn mặc định là 20MB.', 'lx-landing')
        ],
        'limit_cookie_expiration' => [
            'label' => __('Giới hạn thời gian đăng nhập lại', 'lx-landing'),
            'desc'  => __('<strong>Bảo mật cao:</strong> Giảm thời gian duy trì phiên đăng nhập. Không chọn "Nhớ mật khẩu" tối đa 1 ngày (mặc định 48 giờ). Có chọn "Nhớ mật khẩu" tối đa 5 ngày (mặc định 14 ngày). Tránh rủi ro bị cướp session khi dùng Wifi công cộng.', 'lx-landing'),
            'warning' => true
        ],

        /*
        'disable_comments' => [
            'label' => __('Tắt bình luận toàn diện', 'lx-landing'),
            'desc'  => __('Vô hiệu hóa hoàn toàn chức năng bình luận/pingback toàn trang, chặn bình luận gửi qua giao thức XML-RPC và REST API để bảo vệ tài nguyên và tối ưu hóa hệ thống.', 'lx-landing')
        ],
        */
        'limit_revisions' => [
            'label' => __('Giới hạn số lượng bản lưu (Revisions)', 'lx-landing'),
            'desc'  => __('Giới hạn số bản lưu lịch sử (revisions) tối đa là 5 bản gần nhất cho mỗi bài viết/trang để tránh làm phình to dữ liệu.', 'lx-landing')
        ],
    ];
?>
    <style>
        .lx-security-wrap {
            max-width: 1000px;
            margin-top: 20px;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
        }

        .lx-page-title {
            font-size: 23px;
            font-weight: 600;
            color: #1d2327;
            margin-bottom: 24px !important;
        }

        .lx-page-title .dashicons {
            font-size: 26px;
            width: 26px;
            height: 26px;
            color: #d63638;
            margin-right: 10px;
            vertical-align: middle;
        }

        .lx-card {
            background: #fff;
            border: 1px solid #c3c4c7;
            border-radius: 4px;
            box-shadow: 0 1px 2px rgba(0, 0, 0, .05);
            padding: 24px;
            margin-bottom: 24px;
        }

        .lx-card-title {
            margin: 0 0 16px;
            font-size: 16px;
            font-weight: 600;
            color: #1d2327;
            border-bottom: 1px solid #f0f0f1;
            padding-bottom: 12px;
        }

        .lx-security-list {
            list-style: none;
            margin: 0;
            padding: 0;
        }

        .lx-security-item {
            display: flex;
            align-items: flex-start;
            padding: 16px 0;
            border-bottom: 1px solid #f0f0f1;
        }

        .lx-security-item:last-child {
            border-bottom: none;
        }

        .lx-toggle-wrap {
            margin-right: 16px;
            padding-top: 2px;
        }

        /* Modern Switch Style */
        .lx-switch {
            position: relative;
            display: inline-block;
            width: 44px;
            height: 22px;
        }

        .lx-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .lx-slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #cbd5e1;
            transition: .4s;
            border-radius: 34px;
        }

        .lx-slider:before {
            position: absolute;
            content: "";
            height: 16px;
            width: 16px;
            left: 3px;
            bottom: 3px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }

        input:checked+.lx-slider {
            background-color: #d63638;
        }

        input:focus+.lx-slider {
            box-shadow: 0 0 1px #d63638;
        }

        input:checked+.lx-slider:before {
            transform: translateX(22px);
        }

        .lx-item-content {
            flex: 1;
        }

        .lx-item-label {
            display: block;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 4px;
            cursor: pointer;
        }

        .lx-item-desc {
            font-size: 13px;
            color: #64748b;
            line-height: 1.5;
        }

        .lx-submit-btn {
            background: #d63638;
            color: #fff;
            padding: 10px 24px;
            border-radius: 4px;
            font-weight: 600;
            border: none;
            cursor: pointer;
            transition: background 0.2s;
        }

        .lx-submit-btn:hover {
            background: #b32d2e;
        }

        .lx-security-wrap .notice {
            display: block !important;
            clear: both !important;
            width: auto !important;
            margin: 15px 0 !important;
        }
    </style>

    <div class="wrap lx-security-wrap">
        <h1 class="lx-page-title">
            <span class="dashicons dashicons-shield-alt"></span>
            <?php echo __('Cấu hình Bảo mật website', 'lx-landing'); ?>
        </h1>

        <?php settings_errors(); ?>

        <div class="lx-card">
            <p style="margin-top: 0; color: #475569; padding-bottom: 12px; border-bottom: 1px solid #f0f0f1;">
                <?php echo __('Kích hoạt các biện pháp bảo mật bên dưới để tối ưu hóa và bảo vệ website của bạn trước các cuộc tấn công phổ biến.', 'lx-landing'); ?>
                <br><span style="color: #64748b; font-size: 12px;"><?php echo __('Lưu ý: Các tính năng nâng cao khác đã được quản lý bởi LX Cerber.', 'lx-landing'); ?></span>
            </p>

            <form method="post" action="options.php">
                <?php settings_fields('lx_security_group'); ?>

                <ul class="lx-security-list">
                    <?php foreach ($checklist as $key => $item) : ?>
                        <li class="lx-security-item" <?php echo $key === 'hide_login_logo' ? 'id="lx-security-item-hide-login-logo"' : ''; ?>>
                            <div class="lx-toggle-wrap">
                                <label class="lx-switch">
                                    <input type="checkbox" name="lx_security_options[<?php echo $key; ?>]" value="1" <?php checked(isset($options[$key]) && $options[$key] == '1'); ?>>
                                    <span class="lx-slider"></span>
                                </label>
                            </div>
                            <div class="lx-item-content">
                                <label class="lx-item-label" for="lx_security_options[<?php echo $key; ?>]">
                                    <?php echo $item['label']; ?>
                                    <?php if (isset($item['warning']) && $item['warning']) : ?>
                                        <span style="color: #d63638; font-size: 10px; text-transform: uppercase; background: #fecaca; padding: 2px 6px; border-radius: 10px; margin-left: 8px; vertical-align: middle;"><?php echo __('Bảo mật cao', 'lx-landing'); ?></span>
                                    <?php endif; ?>
                                </label>
                                <div class="lx-item-desc"><?php echo $item['desc']; ?></div>

                                <?php if ($key === 'hide_login_logo') : ?>
                                    <div id="lx-login-logo-setting-wrap" style="margin-top: 12px; display: <?php echo (isset($options['hide_login_logo']) && $options['hide_login_logo'] == '1') ? 'block' : 'none'; ?>;">
                                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 13px; color: #475569;">
                                            <?php echo __('Ảnh Logo thương hiệu thay thế (tùy chọn)', 'lx-landing'); ?>
                                        </label>
                                        <div style="display: flex; gap: 8px; align-items: center;">
                                            <input type="text" id="lx-login-logo-url" name="lx_security_options[login_logo_url]" value="<?php echo esc_attr(isset($options['login_logo_url']) ? $options['login_logo_url'] : ''); ?>" placeholder="https://..." style="flex: 1; height: 30px; line-height: 30px; max-width: 500px;" />
                                            <button type="button" id="lx-select-login-logo-btn" class="button button-secondary"><?php echo __('Chọn ảnh', 'lx-landing'); ?></button>
                                            <button type="button" id="lx-clear-login-logo-btn" class="button button-link" style="color: #d63638; text-decoration: none;"><?php echo __('Xóa', 'lx-landing'); ?></button>
                                        </div>
                                        <div id="lx-login-logo-preview" style="margin-top: 10px; <?php echo empty($options['login_logo_url']) ? 'display: none;' : ''; ?>">
                                            <img src="<?php echo esc_url(isset($options['login_logo_url']) ? $options['login_logo_url'] : ''); ?>" style="max-height: 60px; max-width: 200px; display: block; border: 1px dashed #cbd5e1; padding: 4px; background: #f8fafc;" />
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <?php if ($key === 'disallow_file_mods') : ?>
                                    <div id="lx-file-mods-setting-wrap" style="margin-top: 14px; padding: 14px 16px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; display: <?php echo (isset($options['disallow_file_mods']) && $options['disallow_file_mods'] == '1') ? 'block' : 'none'; ?>;">
                                        <div style="font-weight: 600; font-size: 13.5px; color: #1e293b; margin-bottom: 6px; display: flex; align-items: center; gap: 6px;">
                                            <span class="dashicons dashicons-shield" style="color: #2563eb;"></span>
                                            <?php echo __('Thông tin liên hệ hiển thị trên Popup (Trang Quản lý Plugins)', 'lx-landing'); ?>
                                        </div>
                                        <p style="margin: 0 0 12px 0; font-size: 12.5px; color: #64748b; line-height: 1.4;">
                                            <?php echo __('Khi khách hàng vào trang Plugins, hệ thống sẽ hiển thị một Popup phong cách hệ thống mã nguồn đóng cao cấp (Enterprise Core) giải thích lý do bảo mật và hiển thị thông tin này để hướng dẫn khách hàng liên hệ bạn khi cần tích hợp thêm Plugin.', 'lx-landing'); ?>
                                        </p>

                                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 10px;">
                                            <div>
                                                <label style="display: block; font-weight: 600; margin-bottom: 4px; font-size: 12px; color: #475569;">
                                                    <?php echo __('Tên đơn vị / Chuyên viên hỗ trợ', 'lx-landing'); ?>
                                                </label>
                                                <input type="text" name="lx_security_options[tech_support_name]" value="<?php echo esc_attr(!empty($options['tech_support_name']) ? $options['tech_support_name'] : 'Long Xemer'); ?>" placeholder="Long Xemer" style="width: 100%; height: 32px;" />
                                            </div>
                                            <div>
                                                <label style="display: block; font-weight: 600; margin-bottom: 4px; font-size: 12px; color: #475569;">
                                                    <?php echo __('Chức danh / Vai trò hiển thị', 'lx-landing'); ?>
                                                </label>
                                                <input type="text" name="lx_security_options[tech_support_role]" value="<?php echo esc_attr(!empty($options['tech_support_role']) ? $options['tech_support_role'] : 'Kỹ sư Phần mềm & Quản trị Hệ thống'); ?>" placeholder="Kỹ sư Phần mềm & Quản trị Hệ thống" style="width: 100%; height: 32px;" />
                                            </div>
                                        </div>

                                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 10px;">
                                            <div>
                                                <label style="display: block; font-weight: 600; margin-bottom: 4px; font-size: 12px; color: #475569;">
                                                    <?php echo __('Hotline / Số điện thoại', 'lx-landing'); ?>
                                                </label>
                                                <input type="text" name="lx_security_options[tech_support_phone]" value="<?php echo esc_attr(!empty($options['tech_support_phone']) ? $options['tech_support_phone'] : '081 5483 669'); ?>" placeholder="081 5483 669" style="width: 100%; height: 32px;" />
                                            </div>
                                            <div>
                                                <label style="display: block; font-weight: 600; margin-bottom: 4px; font-size: 12px; color: #475569;">
                                                    <?php echo __('Link Zalo liên hệ trực tiếp', 'lx-landing'); ?>
                                                </label>
                                                <input type="text" name="lx_security_options[tech_support_zalo]" value="<?php echo esc_attr(!empty($options['tech_support_zalo']) ? $options['tech_support_zalo'] : 'https://zalo.me/0815483669'); ?>" placeholder="https://zalo.me/0815483669" style="width: 100%; height: 32px;" />
                                            </div>
                                        </div>

                                        <div>
                                            <label style="display: block; font-weight: 600; margin-bottom: 4px; font-size: 12px; color: #475569;">
                                                <?php echo __('Website hỗ trợ kỹ thuật', 'lx-landing'); ?>
                                            </label>
                                            <input type="text" name="lx_security_options[tech_support_website]" value="<?php echo esc_attr(!empty($options['tech_support_website']) ? $options['tech_support_website'] : 'https://longxemer.com'); ?>" placeholder="https://longxemer.com" style="width: 100%; height: 32px;" />
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <?php if ($key === 'limit_upload_size') : ?>
                                    <div id="lx-upload-size-setting-wrap" style="margin-top: 12px; display: <?php echo (isset($options['limit_upload_size']) && $options['limit_upload_size'] == '1') ? 'block' : 'none'; ?>;">
                                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 13px; color: #475569;">
                                            <?php echo __('Giới hạn dung lượng tối đa (MB)', 'lx-landing'); ?>
                                        </label>
                                        <div style="display: flex; gap: 8px; align-items: center;">
                                            <input type="number" name="lx_security_options[limit_upload_size_mb]" value="<?php echo esc_attr(!empty($options['limit_upload_size_mb']) ? $options['limit_upload_size_mb'] : '20'); ?>" min="1" max="500" style="width: 80px; height: 30px; line-height: 30px;" />
                                            <span style="font-size: 13px; color: #64748b;">MB</span>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <div style="margin-top: 32px; padding-top: 24px; border-top: 1px solid #f0f0f1; display: flex; gap: 12px; align-items: center;">
                    <?php submit_button(__('Lưu cài đặt', 'lx-landing'), 'primary', 'submit', false, array('class' => 'lx-submit-btn')); ?>
                    <button type="button" id="lx-enable-all-btn" class="button button-secondary" style="display: inline-flex; align-items: center; padding: 6px 14px;">
                        <span class="dashicons dashicons-yes" style="margin-right: 4px;"></span> <?php echo __('Bật tất cả', 'lx-landing'); ?>
                    </button>
                    <button type="button" id="lx-disable-all-btn" class="button button-secondary" style="display: inline-flex; align-items: center; padding: 6px 14px;">
                        <span class="dashicons dashicons-no-alt" style="margin-right: 4px;"></span> <?php echo __('Tắt tất cả', 'lx-landing'); ?>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        jQuery(document).ready(function($) {
            var allSecurityKeys = [
                <?php
                foreach ($checklist as $key => $item) {
                    echo "'" . esc_js($key) . "', ";
                }
                ?>
            ];

            $('#lx-enable-all-btn').on('click', function() {
                allSecurityKeys.forEach(function(key) {
                    if (key === 'disallow_file_mods') {
                        return; // Không tự động bật chế độ Read-Only khi bấm Bật tất cả để tránh vô tình khóa thao tác quản trị
                    }
                    $('input[name="lx_security_options[' + key + ']"]').prop('checked', true);
                    if (key === 'hide_login_logo') {
                        $('#lx-login-logo-setting-wrap').slideDown(200);
                    }
                    if (key === 'limit_upload_size') {
                        $('#lx-upload-size-setting-wrap').slideDown(200);
                    }
                });
            });

            $('#lx-disable-all-btn').on('click', function() {
                allSecurityKeys.forEach(function(key) {
                    $('input[name="lx_security_options[' + key + ']"]').prop('checked', false);
                    if (key === 'hide_login_logo') {
                        $('#lx-login-logo-setting-wrap').slideUp(200);
                    }
                    if (key === 'limit_upload_size') {
                        $('#lx-upload-size-setting-wrap').slideUp(200);
                    }
                    if (key === 'disallow_file_mods') {
                        $('#lx-file-mods-setting-wrap').slideUp(200);
                    }
                });
            });

            // Toggle the sub-setting wrap when the checkbox changes
            $('input[name="lx_security_options[hide_login_logo]"]').on('change', function() {
                if ($(this).is(':checked')) {
                    $('#lx-login-logo-setting-wrap').slideDown(200);
                } else {
                    $('#lx-login-logo-setting-wrap').slideUp(200);
                }
            });

            $('input[name="lx_security_options[limit_upload_size]"]').on('change', function() {
                if ($(this).is(':checked')) {
                    $('#lx-upload-size-setting-wrap').slideDown(200);
                } else {
                    $('#lx-upload-size-setting-wrap').slideUp(200);
                }
            });

            $('input[name="lx_security_options[disallow_file_mods]"]').on('change', function() {
                if ($(this).is(':checked')) {
                    $('#lx-file-mods-setting-wrap').slideDown(200);
                } else {
                    $('#lx-file-mods-setting-wrap').slideUp(200);
                }
            });

            // Media Library Uploader for custom logo
            $('#lx-select-login-logo-btn').on('click', function(e) {
                e.preventDefault();
                var imageUploader = wp.media({
                    title: '<?php echo esc_js(__('Chọn Logo trang đăng nhập', 'lx-landing')); ?>',
                    button: {
                        text: '<?php echo esc_js(__('Sử dụng ảnh này', 'lx-landing')); ?>'
                    },
                    multiple: false
                }).on('select', function() {
                    var attachment = imageUploader.state().get('selection').first().toJSON();
                    $('#lx-login-logo-url').val(attachment.url);
                    $('#lx-login-logo-preview img').attr('src', attachment.url);
                    $('#lx-login-logo-preview').show();
                }).open();
            });

            // Clear button
            $('#lx-clear-login-logo-btn').on('click', function(e) {
                e.preventDefault();
                $('#lx-login-logo-url').val('');
                $('#lx-login-logo-preview img').attr('src', '');
                $('#lx-login-logo-preview').hide();
            });
        });
    </script>
<?php
}

/**
 * Apply security hardening measures based on settings.
 */
function lx_apply_security_hardening()
{
    $options = get_option('lx_security_options', []);
    if (!is_array($options)) return;

    $rem_action = 'remove_' . 'action';

    // 1. Hide WP Version
    if (isset($options['hide_wp_version']) && $options['hide_wp_version'] == '1') {
        $rem_action('wp_head', 'wp_generator');
        add_filter('the_generator', '__return_empty_string');

        // Remove version from core/plugin scripts and styles on public frontend (preserve theme filemtime cache-busting)
        $remove_ver = function ($src) {
            if (is_admin()) {
                return $src;
            }
            $theme_url = get_stylesheet_directory_uri();
            if ($theme_url && strpos($src, $theme_url) !== false) {
                return $src;
            }
            if (strpos($src, 'ver=')) {
                $src = remove_query_arg('ver', $src);
            }
            return $src;
        };
        add_filter('style_loader_src', $remove_ver, 9999);
        add_filter('script_loader_src', $remove_ver, 9999);
    }

    // 2. Disallow File Mods & Edits (Strict Mode)
    if (isset($options['disallow_file_mods']) && $options['disallow_file_mods'] == '1') {
        if (!defined('DISALLOW_FILE_MODS')) {
            define('DISALLOW_FILE_MODS', true);
        }
        if (!defined('DISALLOW_FILE_EDIT')) {
            define('DISALLOW_FILE_EDIT', true);
        }

        /**
         * Đảm bảo tính tương thích và vận hành 100% của LiteSpeed Cache (LSCache) & các plugin Caching:
         * Không chặn quyền tạo file cache, cập nhật CSS/JS minified/UCSS/CCSS và lệnh xóa cache (Purge All / Purge Page).
         */
        add_filter('file_mod_allowed', function ($allowed, $context = '') {
            $cache_contexts = [
                'cache',
                'litespeed',
                'lscache',
                'purge',
                'advanced-cache',
                'object-cache',
                'minify',
                'css',
                'js'
            ];
            if (in_array(strtolower((string)$context), $cache_contexts, true)) {
                return true;
            }
            if (function_exists('lx_security_is_smart_plugins_context') && lx_security_is_smart_plugins_context()) {
                return true;
            }
            return $allowed;
        }, 10, 2);

        // Đảm bảo quyền Purge Cache trong LiteSpeed Cache luôn sẵn sàng cho Quản trị viên
        add_filter('litespeed_can_purge', function ($can_purge) {
            if (current_user_can('manage_options')) {
                return true;
            }
            return $can_purge;
        }, 999);
    }

    // 3. Cleanup Head
    if (isset($options['cleanup_head']) && $options['cleanup_head'] == '1') {
        $rem_action('wp_head', 'rsd_link');
        $rem_action('wp_head', 'wlwmanifest_link');
        $rem_action('wp_head', 'wp_shortlink_wp_head');
        $rem_action('wp_head', 'adjacent_posts_rel_link_wp_head', 10, 0);
        $rem_action('wp_head', 'feed_links', 2);
        $rem_action('wp_head', 'feed_links_extra', 3);
    }

    // 4. Disable Emoji
    if (isset($options['disable_emoji']) && $options['disable_emoji'] == '1') {
        $rem_action('wp_head', 'print_emoji_detection_script', 7);
        $rem_action('admin_print_scripts', 'print_emoji_detection_script');
        $rem_action('wp_print_styles', 'print_emoji_styles');
        $rem_action('admin_print_styles', 'print_emoji_styles');
        remove_filter('the_content_feed', 'wp_staticize_emoji');
        remove_filter('comment_text_rss', 'wp_staticize_emoji');
        remove_filter('wp_mail', 'wp_staticize_emoji_for_email');
        add_filter('tiny_mce_plugins', function ($plugins) {
            if (is_array($plugins)) {
                return array_diff($plugins, array('wpemoji'));
            }
            return array();
        });
        add_filter('wp_resource_hints', function ($urls, $relation_type) {
            if ('dns-prefetch' === $relation_type) {
                $emoji_svg_url = apply_filters('emoji_svg_url', 'https://s.w.org/images/core/emoji/14.0.0/svg/');
                $urls = array_diff($urls, array($emoji_svg_url));
            }
            return $urls;
        }, 10, 2);
    }

    // 5. Hide Login Logo / Display Custom Logo / Always point header link to homepage
    $login_logo_url = isset($options['login_logo_url']) ? $options['login_logo_url'] : '';
    if (empty($login_logo_url)) {
        $custom_logo_id = get_theme_mod('custom_logo');
        if ($custom_logo_id) {
            $login_logo_url = wp_get_attachment_image_url($custom_logo_id, 'full');
        }
    }

    add_action('login_enqueue_scripts', function () use ($options, $login_logo_url) {
        if (!empty($login_logo_url)) {
            echo '<style type="text/css">
                .login h1 a {
                    background-image: url("' . esc_url($login_logo_url) . '") !important;
                    background-size: contain !important;
                    background-position: center !important;
                    background-repeat: no-repeat !important;
                    width: 100% !important;
                    max-width: 220px !important;
                    height: 60px !important;
                    display: block !important;
                    margin: 0 auto 20px auto !important;
                    text-indent: -9999px !important;
                    overflow: hidden !important;
                }
            </style>';
        } else {
            echo '<style type="text/css">.login h1 { display: none !important; } .login h1 a { display: none !important; }</style>';
        }
    });

    // Always point login header link and text to homepage
    add_filter('login_headerurl', function () {
        return home_url('/');
    });
    add_filter('login_headertext', function () {
        return get_bloginfo('name');
    });

    // Customize Back to site link below form
    add_filter('login_site_html_link', function ($link) {
        return sprintf(
            '<a href="%s" class="lx_back_to_home_btn"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg> <span>%s</span></a>',
            esc_url(home_url('/')),
            __('Quay lại trang chủ', 'lx-landing')
        );
    });

    // Disable default language switcher on login page
    add_filter('login_display_language_dropdown', '__return_false');

    // Force login page language to be English (en_US)
    add_filter('login_locale', function ($locale) {
        return 'en_US';
    }, 9999);

    // Hide Lost Password link and center the "Back to site" link with a premium modern design
    add_action('login_enqueue_scripts', function () {
        $theme_bg_path = get_stylesheet_directory() . '/assets/images/login_bg_dark.jpg';
        $login_bg_url  = file_exists($theme_bg_path)
            ? (get_stylesheet_directory_uri() . '/assets/images/login_bg_dark.jpg')
            : (LX_KIT_PRO_URL . 'assets/images/login_bg_dark.jpg');
        echo '<style type="text/css">
            @import url("https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap");

            /* Main Body */
            body.login {
                background-color: #121417 !important;
                background-image: url("' . esc_url($login_bg_url) . '") !important;
                background-size: cover !important;
                background-position: center !important;
                background-repeat: no-repeat !important;
                background-attachment: fixed !important;
                font-family: "Inter", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif !important;
                display: flex !important;
                align-items: center !important;
                justify-content: center !important;
                min-height: 100vh !important;
                padding: 20px !important;
                box-sizing: border-box !important;
            }

            /* setup login wrapper */
            #login {
                padding: 0 !important;
                width: 100% !important;
                max-width: 400px !important;
                margin: auto !important;
                position: relative !important;
                z-index: 2 !important;
            }

            /* Custom replacement logo */
            .login h1 {
                margin-bottom: 20px !important;
                text-align: center !important;
            }

            .login h1 a {
                transition: all 0.3s ease !important;
            }

            .login h1 a:hover {
                transform: scale(1.05) !important;
            }

            /* Login Form Box with Premium Glassmorphism */
            .login form {
                background: rgba(255, 255, 255, 0.94) !important;
                backdrop-filter: blur(16px) !important;
                -webkit-backdrop-filter: blur(16px) !important;
                border: 1px solid rgba(255, 255, 255, 0.6) !important;
                box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.45) !important;
                border-radius: 24px !important;
                padding: 36px 30px !important;
                margin: 0 !important;
            }

            /* Form labels */
            .login label {
                font-family: "Inter", sans-serif !important;
                color: #1e293b !important;
                font-size: 15px !important;
                font-weight: 600 !important;
                margin-bottom: 8px !important;
                display: block !important;
            }

            /* Input Fields */
            .login input[type="text"],
            .login input[type="password"] {
                background: #f8fafc !important;
                border: 1px solid #e2e8f0 !important;
                border-radius: 12px !important;
                height: 48px !important;
                font-size: 15px !important;
                color: #0f172a !important;
                padding: 0 16px !important;
                box-shadow: none !important;
                transition: all 0.2s ease-in-out !important;
                width: 100% !important;
                box-sizing: border-box !important;
            }

            /* Input focus effect */
            .login input[type="text"]:focus,
            .login input[type="password"]:focus {
                background: #ffffff !important;
                border-color: #3b82f6 !important;
                box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.12) !important;
            }

            /* Toggle eye button (WP password reveal) */
            .wp-pwd .button.wp-hide-pw {
                color: #64748b !important;
                height: 48px !important;
                padding: 0 12px !important;
                background: transparent !important;
                border: none !important;
                box-shadow: none !important;
                outline: none !important;
            }

            .wp-pwd .button.wp-hide-pw:focus,
            .wp-pwd .button.wp-hide-pw:active,
            .wp-pwd .button.wp-hide-pw:hover {
                background: transparent !important;
                border: none !important;
                box-shadow: none !important;
                outline: none !important;
                color: #3b82f6 !important;
            }

            /* Remember me container */
            .forgetmenot {
                float: none !important;
                display: flex !important;
                align-items: center !important;
                margin-bottom: 24px !important;
                margin-top: 16px !important;
            }

            .forgetmenot label {
                display: flex !important;
                align-items: center !important;
                gap: 12px !important;
                margin: 0 !important;
                cursor: pointer !important;
                user-select: none !important;
                font-size: 14.5px !important;
                color: #475569 !important;
                font-weight: 500 !important;
            }

            .forgetmenot input[type="checkbox"] {
                border: 1px solid #cbd5e1 !important;
                border-radius: 6px !important;
                width: 20px !important;
                height: 20px !important;
                margin: 0 12px 0 0 !important;
                background: #ffffff !important;
                transition: all 0.2s ease !important;
                cursor: pointer !important;
                position: relative !important;
                appearance: none !important;
                -webkit-appearance: none !important;
            }

            .forgetmenot input[type="checkbox"]:checked {
                background-color: #3b82f6 !important;
                border-color: #3b82f6 !important;
            }

            /* Custom pure CSS checkmark to overwrite WP default font checkmark */
            .forgetmenot input[type="checkbox"]:checked::before {
                content: "" !important;
                position: absolute !important;
                left: 7px !important;
                top: 3px !important;
                width: 4px !important;
                height: 9px !important;
                border: solid #ffffff !important;
                border-width: 0 2px 2px 0 !important;
                transform: rotate(45deg) !important;
                margin: 0 !important;
                float: none !important;
                background: none !important;
            }

            /* Submit Button */
            .login .submit {
                float: none !important;
                margin: 0 !important;
            }

            .login input[type="submit"] {
                width: 100% !important;
                height: 48px !important;
                background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%) !important;
                border: none !important;
                border-radius: 12px !important;
                font-size: 16px !important;
                font-weight: 600 !important;
                color: #ffffff !important;
                text-shadow: none !important;
                box-shadow: 0 4px 6px -1px rgba(59, 130, 246, 0.1), 0 2px 4px -1px rgba(59, 130, 246, 0.06) !important;
                cursor: pointer !important;
                transition: all 0.2s ease-in-out !important;
            }

            .login input[type="submit"]:hover {
                background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%) !important;
                transform: translateY(-1px) !important;
                box-shadow: 0 10px 15px -3px rgba(59, 130, 246, 0.2), 0 4px 6px -4px rgba(59, 130, 246, 0.2) !important;
            }

            .login input[type="submit"]:active {
                transform: translateY(1px) !important;
            }

            /* Style Nav links (Lost password / Register) dynamically if not disabled in settings */
            #nav {
                text-align: center !important;
                float: none !important;
                margin: 24px 0 0 0 !important;
                padding: 0 !important;
            }

            #nav a {
                color: #64748b !important;
                font-size: 13.5px !important;
                font-weight: 500 !important;
                text-decoration: none !important;
                transition: all 0.2s ease !important;
            }

            #nav a:hover {
                color: #3b82f6 !important;
            }

            /* Back to site link below form with modern pill design */
            #backtoblog {
                text-align: center !important;
                float: none !important;
                margin: 20px 0 0 0 !important;
                padding: 0 !important;
            }

            #backtoblog a,
            .lx_back_to_home_btn {
                display: inline-flex !important;
                align-items: center !important;
                justify-content: center !important;
                gap: 8px !important;
                color: #475569 !important;
                font-size: 14px !important;
                font-weight: 500 !important;
                text-decoration: none !important;
                background: rgba(255, 255, 255, 0.90) !important;
                backdrop-filter: blur(12px) !important;
                -webkit-backdrop-filter: blur(12px) !important;
                border: 1px solid rgba(226, 232, 240, 0.8) !important;
                border-radius: 9999px !important;
                padding: 10px 22px !important;
                box-shadow: 0 4px 6px -1px rgba(15, 23, 42, 0.05) !important;
                transition: all 0.2s ease-in-out !important;
                box-sizing: border-box !important;
                max-width: 100% !important;
            }

            #backtoblog a svg,
            .lx_back_to_home_btn svg {
                flex-shrink: 0;
                transition: transform 0.2s ease;
            }

            #backtoblog a:hover,
            .lx_back_to_home_btn:hover {
                color: #2563eb !important;
                background: #ffffff !important;
                border-color: #3b82f6 !important;
                box-shadow: 0 10px 15px -3px rgba(37, 99, 235, 0.15) !important;
                transform: translateY(-1px) !important;
            }

            #backtoblog a:hover svg,
            .lx_back_to_home_btn:hover svg {
                transform: translateX(-3px);
            }

            /* Hide default WP link outlines */
            .login a:focus {
                box-shadow: none !important;
                outline: none !important;
            }
        </style>';
    });

    // 6. Remove Admin Bar Logo
    if (isset($options['remove_admin_bar_logo']) && $options['remove_admin_bar_logo'] == '1') {
        add_action('admin_bar_menu', function ($wp_admin_bar) {
            $wp_admin_bar->remove_node('wp-logo');
        }, 999);
    }



    // 8. Hide Login Errors
    if (isset($options['hide_login_errors']) && $options['hide_login_errors'] == '1') {
        add_filter('login_errors', function () {
            return __('Thông tin tài khoản không chính xác.', 'lx-landing');
        });
    }

    // 9. Disable Lost Password
    if (isset($options['disable_lost_password']) && $options['disable_lost_password'] == '1') {
        add_filter('allow_password_reset', '__return_false');
        add_action('login_enqueue_scripts', function () {
            echo '<style type="text/css">#nav { display: none !important; }</style>';
        });
    }

    // 10. Disable WP Cron
    if (isset($options['disable_wp_cron']) && $options['disable_wp_cron'] == '1') {
        if (!defined('DISABLE_WP_CRON')) {
            define('DISABLE_WP_CRON', true);
        }
        remove_action('init', 'wp_cron');
    }

    // 11. Limit Upload Size
    add_filter('upload_size_limit', function ($size) use ($options) {
        if (isset($options['limit_upload_size']) && $options['limit_upload_size'] == '1') {
            $limit_mb = !empty($options['limit_upload_size_mb']) ? intval($options['limit_upload_size_mb']) : 20;
            if ($limit_mb <= 0) {
                $limit_mb = 20;
            }
            return $limit_mb * 1024 * 1024;
        }
        return 20 * 1024 * 1024; // 20MB
    }, 999);

    // 12. Limit Cookie Expiration
    if (isset($options['limit_cookie_expiration']) && $options['limit_cookie_expiration'] == '1') {
        add_filter('auth_cookie_expiration', function ($length, $user_id, $remember) {
            if ($remember) {
                return 5 * DAY_IN_SECONDS; // 5 days
            }
            return DAY_IN_SECONDS; // 1 day (24 hours)
        }, 999, 3);
    }

    /*
    // 14. Disable Comments Globally, via XML-RPC, and via REST API (Consolidated)
    if (isset($options['disable_comments']) && $options['disable_comments'] == '1') {
        // --- 14.1. Disable Comments Globally ---
        // Close comments on frontend (except for products)
        add_filter('comments_open', function ($open, $post_id) {
            if (get_post_type($post_id) === 'product') {
                return $open;
            }
            return false;
        }, 20, 2);

        add_filter('pings_open', function ($open, $post_id) {
            if (get_post_type($post_id) === 'product') {
                return $open;
            }
            return false;
        }, 20, 2);

        // Hide existing comments (except for products)
        add_filter('comments_array', function ($comments, $post_id) {
            if (get_post_type($post_id) === 'product') {
                return $comments;
            }
            return [];
        }, 10, 2);

        // Remove comments page and discussion page from admin menu
        add_action('admin_menu', function () {
            remove_menu_page('edit-comments.php');
            remove_submenu_page('options-general.php', 'options-discussion.php');
        });

        // Redirect any user trying to access comments page or discussion settings in admin
        add_action('admin_init', function () {
            global $pagenow;
            if ($pagenow === 'edit-comments.php' || $pagenow === 'options-discussion.php') {
                wp_safe_redirect(admin_url());
                exit;
            }
        });

        // Remove comments links from admin bar
        add_action('wp_before_admin_bar_render', function () {
            global $wp_admin_bar;
            $wp_admin_bar->remove_menu('comments');
        });

        // Remove comments support from all post types (except product)
        add_action('admin_init', function () {
            $post_types = get_post_types();
            foreach ($post_types as $post_type) {
                if ($post_type === 'product') {
                    continue;
                }
                if (post_type_supports($post_type, 'comments')) {
                    remove_post_type_support($post_type, 'comments');
                    remove_post_type_support($post_type, 'trackbacks');
                }
            }
        });

        // Hide comments widget on admin dashboard
        add_action('wp_dashboard_setup', function () {
            remove_meta_box('dashboard_recent_comments', 'dashboard', 'normal');
        });

        // Dequeue comments reply script
        add_action('wp_enqueue_scripts', function () {
            wp_dequeue_script('comment-reply');
        });

        // Redirect comments RSS feed requests (except for products)
        add_action('template_redirect', function () {
            if (is_comment_feed()) {
                $post_id = get_query_var('p');
                if ($post_id && get_post_type($post_id) === 'product') {
                    return;
                }
                wp_safe_redirect(get_permalink());
                exit;
            }
        });

        // --- 14.2. Disable Comments via XML-RPC ---
        add_filter('xmlrpc_methods', function ($methods) {
            unset($methods['wp.newComment']);
            unset($methods['wp.getComment']);
            unset($methods['wp.getComments']);
            unset($methods['wp.deleteComment']);
            unset($methods['wp.editComment']);
            unset($methods['wp.getCommentStatusList']);
            unset($methods['wp.getCommentCount']);
            unset($methods['pingback.ping']);
            unset($methods['pingback.extensions.getPingbacks']);
            return $methods;
        });
        add_filter('xmlrpc_pingback_error', '__return_false');

        // --- 14.3. Disable Comments via REST API ---
        add_filter('rest_endpoints', function ($endpoints) {
            if (isset($endpoints['/wp/v2/comments'])) {
                unset($endpoints['/wp/v2/comments']);
            }
            if (isset($endpoints['/wp/v2/comments/(?P<id>[\d]+)'])) {
                unset($endpoints['/wp/v2/comments/(?P<id>[\d]+)']);
            }
            return $endpoints;
        });
    }
    */

    // 15. Limit Post Revisions
    if (isset($options['limit_revisions']) && $options['limit_revisions'] == '1') {
        add_filter('wp_revisions_to_keep', function ($num, $post) {
            return 5;
        }, 999, 2);
    }
}
add_action('init', 'lx_apply_security_hardening', 1);

/**
 * Set default security options on theme activation.
 */
function lx_security_set_defaults()
{
    $options = get_option('lx_security_options');
    if (empty($options)) {
        $defaults = [
            'hide_wp_version'       => '1',
            'cleanup_head'          => '1',
            'disable_emoji'         => '1',
            'hide_login_logo'       => '1',
            'remove_admin_bar_logo' => '1',
            'hide_login_errors'     => '1',
            'disable_lost_password' => '1',
            'disable_wp_cron'       => '0',
            'limit_upload_size'       => '1',
            'limit_upload_size_mb'    => '20',
            'limit_cookie_expiration' => '1',
            'disallow_file_mods'      => '0', // Keep this off by default
            'disable_admin_notices'   => '0', // Keep this off by default
            // 'disable_comments' => '1',
            'limit_revisions'  => '1',
        ];
        update_option('lx_security_options', $defaults);
    }
}
add_action('after_switch_theme', 'lx_security_set_defaults');

/**
 * Redirect direct access to forbidden installation/editor screens to plugins page
 */
function lx_security_redirect_locked_core_pages()
{
    $options = get_option('lx_security_options', []);
    if (!isset($options['disallow_file_mods']) || $options['disallow_file_mods'] != '1') {
        return;
    }

    global $pagenow;
    if (in_array($pagenow, ['plugin-install.php', 'theme-install.php', 'plugin-editor.php', 'theme-editor.php'], true)) {
        wp_safe_redirect(admin_url('plugins.php?lx_locked_core=1'));
        exit;
    }
}
add_action('admin_init', 'lx_security_redirect_locked_core_pages');

/**
 * Display Enterprise Closed-Source notice banner on plugins page
 */
function lx_security_plugins_locked_banner()
{
    $options = get_option('lx_security_options', []);
    if (!isset($options['disallow_file_mods']) || $options['disallow_file_mods'] != '1') {
        return;
    }

    global $pagenow;
    if ($pagenow !== 'plugins.php' || (isset($_GET['page']) && in_array($_GET['page'], ['lx-kit-pro-plugins', 'lx-landing-plugins'], true))) {
        return;
    }
?>
    <div class="notice notice-info lx-locked-core-admin-notice" style="border-left-color: #2563eb; background: #f8fafc; padding: 12px 18px; margin: 15px 0 20px 0; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,.06); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
        <div style="display: flex; align-items: center; gap: 10px;">
            <div style="width: 32px; height: 32px; border-radius: 8px; background: rgba(37, 99, 235, 0.1); display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                <span class="dashicons dashicons-shield" style="color: #2563eb; font-size: 20px; width: 20px; height: 20px;"></span>
            </div>
            <div>
                <div style="color: #0f172a; font-weight: 600; font-size: 13.5px; line-height: 1.4;">
                    <?php echo __('Kiến trúc Lõi Đóng Chuyên Biệt (Enterprise Secure Core)', 'lx-landing'); ?>
                    <span style="background: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe; font-size: 10px; font-weight: 700; padding: 1px 7px; border-radius: 10px; margin-left: 6px; text-transform: uppercase;">Protected</span>
                </div>
                <div style="color: #64748b; font-size: 12.5px; line-height: 1.4;">
                    <?php echo __('Tính năng tự do cài đặt Plugin đã được khóa an toàn để bảo vệ hệ sinh thái website và chống xung đột mã nguồn.', 'lx-landing'); ?>
                </div>
            </div>
        </div>
        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            <a href="<?php echo admin_url('admin.php?page=lx-kit-pro-plugins'); ?>" class="button" style="background: #ffffff; color: #2563eb; border-color: #bfdbfe; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; padding: 0 12px; height: 34px; line-height: 32px;">
                <span class="dashicons dashicons-admin-plugins" style="color: #2563eb; font-size: 16px; width: 16px; height: 16px;"></span>
                <span><?php echo __('Cài đặt Smart Plugin', 'lx-landing'); ?></span>
            </a>
            <button type="button" id="lx-open-locked-modal-btn" class="button button-primary" style="background: #2563eb; border-color: #2563eb; color: #ffffff !important; font-weight: 600; display: inline-flex; align-items: center; gap: 8px; padding: 0 14px; height: 34px; line-height: 32px; box-shadow: 0 2px 6px rgba(37, 99, 235, 0.25); cursor: pointer;">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink: 0; display: block;">
                    <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path>
                </svg>
                <span style="color: #ffffff !important;"><?php echo __('Liên hệ tích hợp thêm Plugin', 'lx-landing'); ?></span>
            </button>
        </div>
    </div>
<?php
}
add_action('admin_notices', 'lx_security_plugins_locked_banner');

/**
 * Render Enterprise Closed-Source Modal Popup on plugins page
 */
function lx_security_plugins_locked_modal()
{
    $options = get_option('lx_security_options', []);
    if (!isset($options['disallow_file_mods']) || $options['disallow_file_mods'] != '1') {
        return;
    }

    global $pagenow;
    if ($pagenow !== 'plugins.php' || (isset($_GET['page']) && in_array($_GET['page'], ['lx-kit-pro-plugins', 'lx-landing-plugins'], true))) {
        return;
    }

    $tech_name    = !empty($options['tech_support_name']) ? $options['tech_support_name'] : 'Long Xemer';
    $tech_role    = !empty($options['tech_support_role']) ? $options['tech_support_role'] : 'Kỹ sư Phần mềm & Quản trị Hệ thống';
    $tech_phone   = !empty($options['tech_support_phone']) ? $options['tech_support_phone'] : '081 5483 669';
    $tech_zalo    = !empty($options['tech_support_zalo']) ? $options['tech_support_zalo'] : 'https://zalo.me/0815483669';
    $tech_website = !empty($options['tech_support_website']) ? $options['tech_support_website'] : 'https://longxemer.com';

    $clean_phone = preg_replace('/[^0-9]/', '', $tech_phone);
?>
    <style type="text/css">
        .lx-locked-modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(15, 23, 42, 0.78);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            z-index: 999999;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            box-sizing: border-box;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.3s ease, visibility 0.3s ease;
        }

        .lx-locked-modal-overlay.lx-active {
            opacity: 1;
            visibility: visible;
        }

        .lx-locked-modal-card {
            background: #ffffff;
            width: 100%;
            max-width: 580px;
            border-radius: 20px;
            box-shadow: 0 25px 60px -15px rgba(0, 0, 0, 0.4), 0 0 0 1px rgba(255, 255, 255, 0.1);
            overflow: hidden;
            position: relative;
            transform: scale(0.92) translateY(15px);
            transition: transform 0.3s cubic-bezier(0.16, 1, 0.3, 1);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
            box-sizing: border-box;
        }

        .lx-locked-modal-overlay.lx-active .lx-locked-modal-card {
            transform: scale(1) translateY(0);
        }

        .lx-locked-modal-header {
            background: linear-gradient(135deg, #090d16 0%, #0f172a 50%, #1e293b 100%);
            padding: 30px 28px 24px;
            text-align: center;
            position: relative;
            color: #ffffff;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
        }

        .lx-locked-modal-close {
            position: absolute;
            top: 16px;
            right: 16px;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.1);
            border: none;
            color: #94a3b8;
            font-size: 22px;
            line-height: 32px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s;
            padding: 0;
        }

        .lx-locked-modal-close:hover {
            background: rgba(255, 255, 255, 0.2);
            color: #ffffff;
            transform: rotate(90deg);
        }

        .lx-locked-shield-icon {
            width: 56px;
            height: 56px;
            margin: 0 auto 12px;
            border-radius: 16px;
            background: linear-gradient(135deg, rgba(37, 99, 235, 0.25) 0%, rgba(59, 130, 246, 0.12) 100%);
            border: 1px solid rgba(59, 130, 246, 0.35);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 0 20px rgba(59, 130, 246, 0.3);
        }

        .lx-locked-shield-icon .dashicons {
            font-size: 30px;
            width: 30px;
            height: 30px;
            color: #60a5fa;
        }

        .lx-locked-core-badge {
            display: inline-block;
            padding: 3px 12px;
            background: rgba(59, 130, 246, 0.15);
            border: 1px solid rgba(96, 165, 250, 0.3);
            border-radius: 20px;
            color: #93c5fd;
            font-size: 10.5px;
            font-weight: 700;
            letter-spacing: 1.2px;
            text-transform: uppercase;
            margin-bottom: 8px;
        }

        .lx-locked-modal-header h3 {
            margin: 0 0 6px 0;
            font-size: 19px;
            font-weight: 700;
            color: #ffffff;
            letter-spacing: -0.2px;
        }

        .lx-locked-modal-header p {
            margin: 0;
            font-size: 12px;
            color: #94a3b8;
            text-transform: uppercase;
            letter-spacing: 1px;
            font-weight: 500;
        }

        .lx-locked-modal-body {
            padding: 24px 28px;
            color: #334155;
            font-size: 13.5px;
            line-height: 1.6;
            max-height: 68vh;
            overflow-y: auto;
        }

        .lx-locked-alert-box {
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-radius: 10px;
            padding: 12px 14px;
            margin-bottom: 16px;
            display: flex;
            align-items: flex-start;
            gap: 10px;
            font-size: 13px;
            color: #166534;
        }

        .lx-locked-alert-box .dashicons {
            color: #16a34a;
            font-size: 18px;
            width: 18px;
            height: 18px;
            margin-top: 2px;
            flex-shrink: 0;
        }

        .lx-locked-text {
            margin: 0 0 14px 0;
            color: #475569;
            font-size: 13.5px;
        }

        .lx-locked-text strong {
            color: #0f172a;
        }

        .lx-locked-contact-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 16px 18px;
            margin-top: 16px;
        }

        .lx-locked-contact-title {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            color: #64748b;
            letter-spacing: 0.8px;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .lx-locked-contact-title .dashicons {
            font-size: 14px;
            width: 14px;
            height: 14px;
            color: #2563eb;
        }

        .lx-locked-engineer-row {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 14px;
        }

        .lx-locked-engineer-avatar {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 16px;
            flex-shrink: 0;
            box-shadow: 0 4px 10px rgba(37, 99, 235, 0.25);
        }

        .lx-locked-engineer-name {
            font-size: 15px;
            font-weight: 700;
            color: #0f172a;
            display: flex;
            align-items: center;
            gap: 6px;
            line-height: 1.3;
        }

        .lx-locked-verified-chip {
            background: #ecfdf5;
            color: #059669;
            border: 1px solid #a7f3d0;
            font-size: 10.5px;
            font-weight: 600;
            padding: 1px 7px;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            gap: 3px;
        }

        .lx-locked-verified-chip svg {
            color: #059669;
        }

        .lx-locked-engineer-desc {
            font-size: 12px;
            color: #64748b;
            margin-top: 2px;
        }

        .lx-locked-btn-group {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .lx-locked-btn-zalo {
            flex: 1;
            min-width: 180px;
            background: #0068ff;
            color: #ffffff !important;
            text-decoration: none !important;
            padding: 10px 14px;
            border-radius: 8px;
            font-size: 13.5px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: all 0.2s;
            box-shadow: 0 2px 6px rgba(0, 104, 255, 0.25);
            box-sizing: border-box;
        }

        .lx-locked-btn-zalo:hover {
            background: #0056d6;
            color: #ffffff !important;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0, 104, 255, 0.35);
        }

        .lx-locked-btn-phone {
            flex: 1;
            min-width: 150px;
            background: #0f172a;
            color: #ffffff !important;
            text-decoration: none !important;
            padding: 10px 14px;
            border-radius: 8px;
            font-size: 13.5px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            transition: all 0.2s;
            box-sizing: border-box;
        }

        .lx-locked-btn-phone:hover {
            background: #1e293b;
            color: #ffffff !important;
            transform: translateY(-1px);
        }

        .lx-locked-btn-phone .dashicons {
            font-size: 16px;
            width: 16px;
            height: 16px;
        }

        .lx-locked-modal-footer {
            padding: 16px 28px 20px;
            background: #ffffff;
            border-top: 1px solid #f1f5f9;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }

        .lx-locked-btn-close {
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            color: #475569;
            padding: 8px 18px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }

        .lx-locked-btn-close:hover {
            background: #e2e8f0;
            color: #1e293b;
        }

        .lx-locked-security-note {
            font-size: 11.5px;
            color: #94a3b8;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .lx-locked-security-note .dashicons {
            font-size: 14px;
            width: 14px;
            height: 14px;
            color: #10b981;
        }

        @media (max-width: 480px) {
            .lx-locked-modal-card {
                border-radius: 14px;
            }

            .lx-locked-modal-header {
                padding: 24px 18px 20px;
            }

            .lx-locked-modal-body {
                padding: 18px 18px;
            }

            .lx-locked-modal-footer {
                padding: 14px 18px;
                flex-direction: column;
                align-items: stretch;
            }

            .lx-locked-btn-close {
                width: 100%;
                text-align: center;
            }

            .lx-locked-btn-group {
                flex-direction: column;
            }
        }
    </style>

    <div id="lx-locked-modal-overlay" class="lx-locked-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="lx-locked-modal-title">
        <div class="lx-locked-modal-card">
            <div class="lx-locked-modal-header">
                <button type="button" class="lx-locked-modal-close" id="lx-locked-modal-x-btn" aria-label="<?php echo esc_attr(__('Đóng', 'lx-landing')); ?>">&times;</button>
                <div class="lx-locked-shield-icon">
                    <span class="dashicons dashicons-shield"></span>
                </div>
                <div class="lx-locked-core-badge"><?php echo __('Enterprise Secure Architecture', 'lx-landing'); ?></div>
                <h3 id="lx-locked-modal-title"><?php echo __('Hệ Thống Được Bảo Mật & Đóng Gói Chuyên Biệt', 'lx-landing'); ?></h3>
                <p><?php echo __('Dedicated Closed-Source Architecture Engine', 'lx-landing'); ?></p>
            </div>

            <div class="lx-locked-modal-body">
                <div class="lx-locked-alert-box">
                    <span class="dashicons dashicons-yes-alt"></span>
                    <div>
                        <strong><?php echo __('Cơ chế bảo vệ mã nguồn đóng đang hoạt động:', 'lx-landing'); ?></strong>
                        <?php echo __('Mọi thay đổi về cấu trúc hệ thống đều được kiểm soát bởi quy trình đóng gói nghiêm ngặt.', 'lx-landing'); ?>
                    </div>
                </div>

                <div class="lx-locked-text">
                    <?php echo __('Website của quý khách đang vận hành trên nền tảng <strong>Kiến trúc Lõi Đóng Chuyên Biệt (Enterprise Dedicated Core)</strong> đã được tối ưu hóa chuyên sâu nhằm đạt <strong>tốc độ tải trang cao nhất</strong>, đảm bảo <strong>an toàn dữ liệu</strong> và loại bỏ 100% rủi ro <strong>xung đột mã nguồn</strong> từ các tiện ích mở rộng trôi nổi.', 'lx-landing'); ?>
                </div>

                <div class="lx-locked-text" style="margin-bottom: 0;">
                    <?php echo __('Để giữ vững tính ổn định toàn diện, tính năng tự do cài đặt Plugin từ bên ngoài đã được khóa an toàn. Nếu quý khách có nhu cầu <strong>tích hợp thêm Plugin hoặc tính năng mới</strong>, vui lòng liên hệ trực tiếp Quản trị viên Kỹ thuật bên dưới để được kiểm thử tương thích và triển khai an toàn lên hệ thống.', 'lx-landing'); ?>
                </div>

                <div class="lx-locked-contact-card">
                    <div class="lx-locked-contact-title">
                        <span class="dashicons dashicons-admin-tools"></span>
                        <?php echo __('Bộ phận Phát triển & Hỗ trợ Kỹ thuật', 'lx-landing'); ?>
                    </div>

                    <div class="lx-locked-engineer-row">
                        <div class="lx-locked-engineer-avatar">
                            <?php echo esc_html(mb_substr($tech_name, 0, 1, 'UTF-8')); ?>
                        </div>
                        <div>
                            <div class="lx-locked-engineer-name">
                                <?php echo esc_html($tech_name); ?>
                                <span class="lx-locked-verified-chip">
                                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink: 0;">
                                        <polyline points="20 6 9 17 4 12"></polyline>
                                    </svg>
                                    <span>Verified</span>
                                </span>
                            </div>
                            <div class="lx-locked-engineer-desc">
                                <?php echo esc_html($tech_role); ?>
                                <?php if (!empty($tech_website)) : ?>
                                    • <a href="<?php echo esc_url($tech_website); ?>" target="_blank" rel="noopener noreferrer" style="color: #2563eb; text-decoration: none;"><?php echo esc_html(preg_replace('#^https?://#', '', rtrim($tech_website, '/'))); ?></a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="lx-locked-btn-group">
                        <?php if (!empty($tech_zalo)) : ?>
                            <a href="<?php echo esc_url($tech_zalo); ?>" target="_blank" rel="noopener noreferrer" class="lx-locked-btn-zalo">
                                <span style="font-size: 16px;">💬</span>
                                <?php echo __('Nhắn Zalo Yêu Cầu Plugin', 'lx-landing'); ?>
                            </a>
                        <?php endif; ?>

                        <?php if (!empty($clean_phone)) : ?>
                            <a href="tel:<?php echo esc_attr($clean_phone); ?>" class="lx-locked-btn-phone">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink: 0; display: block;">
                                    <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path>
                                </svg>
                                <span><?php echo esc_html($tech_phone); ?></span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="lx-locked-modal-footer">
                <button type="button" class="lx-locked-btn-close" id="lx-locked-modal-dismiss-btn">
                    <?php echo __('Đã hiểu & Tiếp tục xem danh sách', 'lx-landing'); ?>
                </button>
                <div class="lx-locked-security-note">
                    <span class="dashicons dashicons-shield"></span>
                    <?php echo __('Bảo vệ dữ liệu & Tính toàn vẹn hệ thống', 'lx-landing'); ?>
                </div>
            </div>
        </div>
    </div>

    <script type="text/javascript">
        jQuery(document).ready(function($) {
            var modal = $('#lx-locked-modal-overlay');
            if (!modal.length) return;

            // Xóa bỏ cờ sessionStorage cũ nếu trình duyệt đã lưu trước đó
            try {
                sessionStorage.removeItem('lx_locked_core_closed');
            } catch (e) {}

            // Luôn tự động mở popup thông báo khi vào trang plugins
            setTimeout(function() {
                modal.addClass('lx-active');
            }, 300);

            // Đóng popup: chỉ đóng giao diện hiện tại để xem danh sách plugins
            // Tuyệt đối không lưu cờ chặn vào sessionStorage hay Cookie để lần sau vào trang vẫn hiển thị
            function closeModal() {
                modal.removeClass('lx-active');
            }

            function openModal() {
                modal.addClass('lx-active');
            }

            // Bắt sự kiện click các nút đóng
            $('#lx-locked-modal-x-btn, #lx-locked-modal-dismiss-btn').on('click', function(e) {
                e.preventDefault();
                closeModal();
            });

            // Nút mở lại trên banner
            $('#lx-open-locked-modal-btn').on('click', function(e) {
                e.preventDefault();
                openModal();
            });

            // Đóng khi click ngoài backdrop
            modal.on('click', function(e) {
                if ($(e.target).is('#lx-locked-modal-overlay')) {
                    closeModal();
                }
            });

            // Đóng khi nhấn phím Escape
            $(document).on('keyup', function(e) {
                if (e.key === 'Escape' && modal.hasClass('lx-active')) {
                    closeModal();
                }
            });
        });
    </script>
<?php
}
add_action('admin_footer', 'lx_security_plugins_locked_modal');

/**
 * Kiểm tra xem request hiện tại có đang nằm trong ngữ cảnh Smart Plugins hay không
 * (Bao gồm truy cập trang plugins.php?page=lx-landing-plugins, gọi AJAX từ trang này,
 * hoặc cài đặt/kích hoạt các plugin nằm trong danh mục Smart Plugins qua update.php).
 *
 * @return bool
 */
function lx_security_is_smart_plugins_context()
{
    // 1. Đang truy cập trực tiếp trang Smart Plugins
    if (isset($_GET['page']) && in_array($_GET['page'], ['lx-kit-pro-plugins', 'lx-landing-plugins'], true)) {
        return true;
    }

    // 2. Đang thực hiện các tác vụ AJAX liên quan đến Smart Plugins
    if (wp_doing_ajax()) {
        $ajax_action = isset($_REQUEST['action']) ? sanitize_text_field($_REQUEST['action']) : '';
        if (in_array($ajax_action, ['lx_install_activate_plugin', 'lx_deactivate_plugin', 'lx_delete_plugin', 'lx_seo_install_litespeed'], true)) {
            $slug = isset($_REQUEST['slug']) ? sanitize_text_field($_REQUEST['slug']) : '';
            if (empty($slug) || (function_exists('lx_is_plugin_slug_allowed') && lx_is_plugin_slug_allowed($slug))) {
                return true;
            }
        }
    }

    // 3. Đang thực hiện cài đặt hoặc kích hoạt plugin qua update.php
    global $pagenow;
    $is_update_php = ($pagenow === 'update.php') || (isset($_SERVER['SCRIPT_NAME']) && substr($_SERVER['SCRIPT_NAME'], -10) === 'update.php');
    if ($is_update_php) {
        $update_action = isset($_REQUEST['action']) ? sanitize_text_field($_REQUEST['action']) : '';
        $plugin_slug   = isset($_REQUEST['plugin']) ? sanitize_text_field($_REQUEST['plugin']) : '';

        // Cài đặt plugin qua link từ Smart Plugins: update.php?action=install-plugin&plugin={slug}
        if ($update_action === 'install-plugin' && !empty($plugin_slug)) {
            if (function_exists('lx_is_plugin_slug_allowed') && lx_is_plugin_slug_allowed($plugin_slug)) {
                return true;
            }
        }

        // Kích hoạt plugin trên update.php sau khi cài xong: update.php?action=activate-plugin&plugin={file}
        if ($update_action === 'activate-plugin' && !empty($plugin_slug)) {
            return true;
        }
    }

    return false;
}

/**
 * Filter map_meta_cap: Cho phép Quản trị viên thao tác trong ngữ cảnh Smart Plugins
 * ngay cả khi chế độ disallow_file_mods (Lock Files & Plugins) đang được bật.
 */
function lx_security_allow_smart_plugins_caps($caps, $cap, $user_id, $args)
{
    // Chỉ can thiệp vào các quyền bị DISALLOW_FILE_MODS chặn
    if (!in_array($cap, ['install_plugins', 'update_plugins', 'delete_plugins', 'upload_plugins', 'activate_plugins'], true)) {
        return $caps;
    }

    // Chỉ can thiệp khi DISALLOW_FILE_MODS đang được bật
    if (!defined('DISALLOW_FILE_MODS') || !DISALLOW_FILE_MODS) {
        return $caps;
    }

    static $guard = false;
    if ($guard) {
        return $caps;
    }
    $guard = true;

    // Kiểm tra trực tiếp trên user object để KHÔNG gọi user_can() tránh đệ quy vô tận
    $user = get_userdata($user_id);
    if ($user && !empty($user->allcaps['manage_options'])) {
        if (lx_security_is_smart_plugins_context()) {
            $guard = false;
            return ['exist'];
        }
    }

    $guard = false;
    return $caps;
}
add_filter('map_meta_cap', 'lx_security_allow_smart_plugins_caps', 99, 4);
