<?php
/**
 * LX Kit Pro — Cookie Consent Popup & Dedicated Settings Page
 *
 * Đăng ký menu con riêng "Đồng ý Cookie" dưới LX Kit Pro để bật/tắt
 * và tùy chỉnh toàn bộ nội dung, màu sắc, vị trí popup Cookie.
 * Hoạt động độc lập trên mọi theme WordPress.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Helper đọc option của Cookie Consent với giá trị mặc định.
 */
function lx_kit_cookie_opt($key, $default = '')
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

/**
 * Đăng ký menu con "Đồng ý Cookie" dưới LX Kit Pro.
 */
add_action('lx_kit/init', 'lx_kit_register_cookie_consent_admin_page', 14);
function lx_kit_register_cookie_consent_admin_page()
{
    if (!function_exists('lx_kit_register_options_sub_page') || !function_exists('lx_kit_register_field_group')) {
        return;
    }

    lx_kit_register_options_sub_page([
        'page_title'  => __('Cài đặt Thông báo Cookie', 'lx-landing'),
        'menu_title'  => __('Đồng ý Cookie', 'lx-landing'),
        'parent_slug' => 'lx-kit-pro',
        'menu_slug'   => 'lx-kit-cookie-consent',
        'capability'  => 'manage_options',
        'position'    => 13,
    ]);

    lx_kit_register_field_group([
        'key'      => 'group_lx_kit_cookie_consent',
        'title'    => __('Cài đặt Thông báo Đồng ý điều khoản Cookie', 'lx-landing'),
        'location' => [[['param' => 'options_page', 'operator' => '==', 'value' => 'lx-kit-cookie-consent']]],
        'fields'   => [
            [
                'key'           => 'field_lx_enable_cookie_consent',
                'label'         => __('Bật Thông báo Đồng ý Cookie', 'lx-landing'),
                'name'          => 'lx_enable_cookie_consent',
                'type'          => 'true_false',
                'ui'            => 1,
                'ui_on_text'    => __('Bật', 'lx-landing'),
                'ui_off_text'   => __('Tắt', 'lx-landing'),
                'default_value' => 0,
                'instructions'  => __('Hiển thị hộp thoại đồng ý điều khoản Cookie cho khách truy cập website.', 'lx-landing'),
            ],
            [
                'key'           => 'field_lx_cookie_position',
                'label'         => __('Vị trí hiển thị', 'lx-landing'),
                'name'          => 'lx_cookie_position',
                'type'          => 'select',
                'default_value' => 'bottom-left',
                'choices'       => [
                    'bottom-left'  => __('Góc dưới bên trái', 'lx-landing'),
                    'bottom-right' => __('Góc dưới bên phải', 'lx-landing'),
                ],
                'conditional_logic' => [[['field' => 'field_lx_enable_cookie_consent', 'operator' => '==', 'value' => '1']]],
            ],
            [
                'key'               => 'field_lx_cookie_accent_color',
                'label'             => __('Màu nhấn chính (Nút & Switch)', 'lx-landing'),
                'name'              => 'lx_cookie_accent_color',
                'type'              => 'color_picker',
                'default_value'     => '#2563eb',
                'conditional_logic' => [[['field' => 'field_lx_enable_cookie_consent', 'operator' => '==', 'value' => '1']]],
            ],
            [
                'key'               => 'field_lx_cookie_title',
                'label'             => __('Tiêu đề hộp thoại', 'lx-landing'),
                'name'              => 'lx_cookie_title',
                'type'              => 'text',
                'default_value'     => __('Cookie & trải nghiệm Website', 'lx-landing'),
                'conditional_logic' => [[['field' => 'field_lx_enable_cookie_consent', 'operator' => '==', 'value' => '1']]],
            ],
            [
                'key'               => 'field_lx_cookie_desc',
                'label'             => __('Nội dung điều khoản / mô tả', 'lx-landing'),
                'name'              => 'lx_cookie_desc',
                'type'              => 'textarea',
                'rows'              => 3,
                'default_value'     => __('Chúng tôi sử dụng cookie để đảm bảo website hoạt động ổn định và mang lại trải nghiệm tốt nhất cho bạn.', 'lx-landing'),
                'conditional_logic' => [[['field' => 'field_lx_enable_cookie_consent', 'operator' => '==', 'value' => '1']]],
            ],
            [
                'key'               => 'field_lx_cookie_policy_text',
                'label'             => __('Chữ liên kết Chính sách (Để trống nếu ẩn)', 'lx-landing'),
                'name'              => 'lx_cookie_policy_text',
                'type'              => 'text',
                'default_value'     => __('Chính sách bảo mật & xử lý dữ liệu', 'lx-landing'),
                'conditional_logic' => [[['field' => 'field_lx_enable_cookie_consent', 'operator' => '==', 'value' => '1']]],
            ],
            [
                'key'               => 'field_lx_cookie_policy_url',
                'label'             => __('Đường dẫn trang Chính sách (URL)', 'lx-landing'),
                'name'              => 'lx_cookie_policy_url',
                'type'              => 'text',
                'placeholder'       => 'https://domain.com/chinh-sach-bao-mat/',
                'conditional_logic' => [[['field' => 'field_lx_enable_cookie_consent', 'operator' => '==', 'value' => '1']]],
            ],
            [
                'key'               => 'field_lx_cookie_btn_decline',
                'label'             => __('Chữ nút Từ chối', 'lx-landing'),
                'name'              => 'lx_cookie_btn_decline',
                'type'              => 'text',
                'default_value'     => __('Từ chối', 'lx-landing'),
                'conditional_logic' => [[['field' => 'field_lx_enable_cookie_consent', 'operator' => '==', 'value' => '1']]],
            ],
            [
                'key'               => 'field_lx_cookie_btn_accept',
                'label'             => __('Chữ nút Đồng ý', 'lx-landing'),
                'name'              => 'lx_cookie_btn_accept',
                'type'              => 'text',
                'default_value'     => __('Đồng ý tất cả', 'lx-landing'),
                'conditional_logic' => [[['field' => 'field_lx_enable_cookie_consent', 'operator' => '==', 'value' => '1']]],
            ],
        ],
    ]);
}

add_action('init', function () {
    // Tránh render trùng nếu theme LX Landing cũng có hàm này
    if (function_exists('lx_render_cookie_consent_popup')) {
        remove_action('wp_footer', 'lx_render_cookie_consent_popup');
    }
}, 20);

add_action('wp_footer', 'lx_kit_render_cookie_consent_popup', 95);
function lx_kit_render_cookie_consent_popup()
{
    if (is_admin()) {
        return;
    }

    $enable_cookie = get_option('options_lx_enable_cookie_consent', 0);
    if (empty($enable_cookie)) {
        return;
    }

    $position    = (string) lx_kit_cookie_opt('lx_cookie_position', 'bottom-left');
    $accent      = sanitize_hex_color((string) lx_kit_cookie_opt('lx_cookie_accent_color', '#2563eb')) ?: '#2563eb';
    $title       = (string) lx_kit_cookie_opt('lx_cookie_title', __('Cookie & trải nghiệm Website', 'lx-landing'));
    $desc        = (string) lx_kit_cookie_opt('lx_cookie_desc', __('Chúng tôi sử dụng cookie để đảm bảo website hoạt động ổn định và mang lại trải nghiệm tốt nhất cho bạn.', 'lx-landing'));
    $policy_text = trim((string) lx_kit_cookie_opt('lx_cookie_policy_text', ''));
    $policy_url  = trim((string) lx_kit_cookie_opt('lx_cookie_policy_url', ''));
    $btn_decline = (string) lx_kit_cookie_opt('lx_cookie_btn_decline', __('Từ chối', 'lx-landing'));
    $btn_accept  = (string) lx_kit_cookie_opt('lx_cookie_btn_accept', __('Đồng ý', 'lx-landing'));

    $pos_css = ($position === 'bottom-right') ? 'right: 20px; left: auto;' : 'left: 20px; right: auto;';
    ?>
    <style id="lx-cookie-consent-css">
        .lx-cookie-popup {
            position: fixed;
            bottom: 20px;
            <?php echo $pos_css; ?>
            z-index: 999990;
            width: 370px;
            max-width: calc(100vw - 32px);
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            box-shadow: 0 18px 42px rgba(15, 23, 42, 0.16);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            color: #0f172a;
            display: none;
            overflow: hidden;
        }
        .lx-cookie-popup.show {
            display: block;
            animation: lxCookieFadeIn 0.25s ease-out;
        }
        @keyframes lxCookieFadeIn {
            from { opacity: 0; transform: translateY(12px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .lx-cookie-header {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 14px 18px;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
        }
        .lx-cookie-header h4 {
            margin: 0;
            font-size: 15px;
            font-weight: 700;
            color: #0f172a;
        }
        .lx-cookie-body {
            padding: 16px 18px 18px;
            font-size: 13px;
            line-height: 1.5;
            color: #475569;
        }
        .lx-cookie-body > p {
            margin: 0 0 12px;
        }
        .lx-cookie-list-title {
            margin-bottom: 10px;
        }
        .lx-cookie-list-title strong {
            display: block;
            font-size: 13px;
            color: #0f172a;
            margin-bottom: 2px;
        }
        .lx-cookie-list-title span {
            display: block;
            font-size: 12px;
            color: #64748b;
        }
        .lx-cookie-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 8px 0;
            border-top: 1px solid #f1f5f9;
            font-size: 12.5px;
            color: #1e293b;
        }
        .lx-cookie-item .lx-switch {
            position: relative;
            display: inline-block;
            width: 38px;
            height: 22px;
            flex-shrink: 0;
            margin: 0;
        }
        .lx-cookie-item .lx-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }
        .lx-cookie-item .lx-slider {
            position: absolute;
            cursor: pointer;
            inset: 0;
            background-color: #cbd5e1;
            border-radius: 999px;
            transition: 0.2s;
        }
        .lx-cookie-item .lx-slider::before {
            position: absolute;
            content: "";
            height: 16px;
            width: 16px;
            left: 3px;
            bottom: 3px;
            background-color: #ffffff;
            border-radius: 50%;
            transition: 0.2s;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.2);
        }
        .lx-cookie-item .lx-switch input:checked + .lx-slider {
            background-color: <?php echo esc_html($accent); ?>;
        }
        .lx-cookie-item .lx-switch input:disabled + .lx-slider {
            opacity: 0.65;
            cursor: not-allowed;
        }
        .lx-cookie-item .lx-switch input:checked + .lx-slider::before {
            transform: translateX(16px);
        }
        .lx-cookie-policy-link {
            margin-top: 10px;
            font-size: 12px;
            color: #64748b;
        }
        .lx-cookie-policy-link a {
            color: <?php echo esc_html($accent); ?>;
            text-decoration: underline;
        }
        .lx-cookie-actions {
            display: flex;
            gap: 8px;
            margin-top: 14px;
        }
        .lx-btn-cookie-outline,
        .lx-btn-cookie-primary {
            flex: 1;
            padding: 9px 14px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: opacity 0.15s ease, background-color 0.15s ease;
        }
        .lx-btn-cookie-outline {
            background: #ffffff;
            border: 1px solid #cbd5e1;
            color: #334155;
        }
        .lx-btn-cookie-outline:hover {
            background: #f1f5f9;
        }
        .lx-btn-cookie-primary {
            background: <?php echo esc_html($accent); ?>;
            border: 1px solid <?php echo esc_html($accent); ?>;
            color: #ffffff;
        }
        .lx-btn-cookie-primary:hover {
            opacity: 0.9;
        }
        @media (max-width: 480px) {
            .lx-cookie-popup {
                left: 16px;
                right: 16px;
                bottom: 16px;
                width: auto;
            }
        }
    </style>

    <div id="lx-cookie-consent-popup" class="lx-cookie-popup" role="dialog" aria-label="<?php echo esc_attr($title); ?>">
        <div class="lx-cookie-header">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="#f59e0b" aria-hidden="true"><path d="M21.598 11.064a1.006 1.006 0 0 0-.854-.172A2.938 2.938 0 0 1 20 11c-1.654 0-3-1.346-3.003-2.937.005-.034.016-.136.017-.17a.998.998 0 0 0-1.254-1.006A2.963 2.963 0 0 1 15 7c-1.654 0-3-1.346-3-3 0-.217.031-.444.099-.716a1 1 0 0 0-1.067-1.236A9.956 9.956 0 0 0 2 12c0 5.514 4.486 10 10 10s10-4.486 10-10c0-.049-.003-.097-.007-.16a1.004 1.004 0 0 0-.395-.776zM8.5 6a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3zm-2 8a1.5 1.5 0 1 1 0-3 1.5 1.5 0 0 1 0 3zm3 4a1.5 1.5 0 1 1 0-3 1.5 1.5 0 0 1 0 3zm2.5-6.5a1.5 1.5 0 1 1 3 0 1.5 1.5 0 0 1-3 0zm3.5 6.5a1.5 1.5 0 1 1 0-3 1.5 1.5 0 0 1 0 3z"/></svg>
            <h4><?php echo esc_html($title); ?></h4>
        </div>
        <div class="lx-cookie-body">
            <p><?php echo nl2br(esc_html($desc)); ?></p>

            <?php if ($policy_text !== '' && $policy_url !== '') : ?>
                <div class="lx-cookie-policy-link">
                    <a href="<?php echo esc_url($policy_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($policy_text); ?></a>
                </div>
            <?php endif; ?>

            <div class="lx-cookie-actions">
                <button type="button" id="lx-btn-cookie-decline" class="lx-btn-cookie-outline"><?php echo esc_html($btn_decline); ?></button>
                <button type="button" id="lx-btn-cookie-accept" class="lx-btn-cookie-primary"><?php echo esc_html($btn_accept); ?></button>
            </div>
        </div>
    </div>

    <script id="lx-cookie-consent-js">
    (function() {
        var cookieName = 'lx_cookie_consent_status';
        var popup = document.getElementById('lx-cookie-consent-popup');
        if (!popup) return;

        function getCookie(name) {
            var m = document.cookie.match('(^|;) ?' + name + '=([^;]*)(;|$)');
            return m ? m[2] : null;
        }
        function setCookie(name, value) {
            var d = new Date();
            d.setTime(d.getTime() + (365 * 24 * 60 * 60 * 1000));
            document.cookie = name + '=' + value + ';path=/;expires=' + d.toUTCString();
        }

        if (!getCookie(cookieName)) {
            popup.classList.add('show');
        }

        var acceptBtn = document.getElementById('lx-btn-cookie-accept');
        var declineBtn = document.getElementById('lx-btn-cookie-decline');
        if (acceptBtn) {
            acceptBtn.addEventListener('click', function(e) {
                e.preventDefault();
                setCookie(cookieName, 'accepted');
                popup.classList.remove('show');
            });
        }
        if (declineBtn) {
            declineBtn.addEventListener('click', function(e) {
                e.preventDefault();
                setCookie(cookieName, 'declined');
                popup.classList.remove('show');
            });
        }
    })();
    </script>
    <?php
}
