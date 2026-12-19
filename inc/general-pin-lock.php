<?php
/**
 * Theme Settings General — PIN Security Lock
 *
 * Bảo vệ trang Theme Settings > Cài đặt chung (admin.php?page=theme-settings-general)
 * bằng mã PIN mã hóa (wp_hash_password), phiên mở khóa an toàn qua HttpOnly cookie + transient,
 * chống brute-force và chặn ghi đè POST trái phép từ phía server.
 *
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('LX_GENERAL_PIN_COOKIE')) {
    define('LX_GENERAL_PIN_COOKIE', 'lx_general_pin_session');
}

if (!defined('LX_GENERAL_PIN_SESSION_TTL')) {
    define('LX_GENERAL_PIN_SESSION_TTL', 30 * MINUTE_IN_SECONDS);
}

/**
 * Kiểm tra khóa bảo mật PIN của trang Cài đặt chung có đang bật và hợp lệ hay không.
 *
 * @return bool
 */
function lx_is_general_pin_lock_active()
{
    if (function_exists('lx_kit_is_module_enabled') && !lx_kit_is_module_enabled('general_pin_lock')) {
        return false;
    }
    $enabled = get_option('options_lx_general_pin_lock_enabled', 0);
    if (empty($enabled) || $enabled === '0') {
        return false;
    }

    $hash = (string) get_option('lx_general_pin_lock_hash', '');
    return $hash !== '';
}

/**
 * Lấy version hiện tại của khóa PIN (tăng lên khi đổi PIN hoặc khóa thủ công để vô hiệu phiên cũ).
 *
 * @return int
 */
function lx_get_general_pin_lock_version()
{
    return max(1, (int) get_option('lx_general_pin_lock_version', 1));
}

/**
 * Tăng version khóa PIN để vô hiệu hóa toàn bộ phiên đang mở khóa.
 */
function lx_bump_general_pin_lock_version()
{
    $ver = lx_get_general_pin_lock_version() + 1;
    update_option('lx_general_pin_lock_version', $ver, false);
}

/**
 * Kiểm tra xem hiện tại có đang ở trang admin.php?page=theme-settings-general hay không.
 *
 * @return bool
 */
function lx_is_theme_settings_general_request()
{
    if (!is_admin()) {
        return false;
    }
    if (class_exists('LX_Kit_Pro_License') && LX_Kit_Pro_License::is_author_console_request()) {
        return false;
    }
    global $pagenow;
    $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    return ($pagenow === 'admin.php' && in_array($page, ['lx-kit-pro', 'theme-settings-general'], true));
}

function lx_get_pin_protected_page_slug()
{
    $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    return in_array($page, ['lx-kit-pro', 'theme-settings-general'], true) ? $page : 'lx-kit-pro';
}

/**
 * Kiểm tra người dùng hiện tại đã mở khóa phiên PIN hợp lệ chưa.
 *
 * @return bool
 */
function lx_is_general_pin_session_unlocked()
{
    if (!lx_is_general_pin_lock_active()) {
        return true;
    }

    $user_id = get_current_user_id();
    if ($user_id <= 0 || !current_user_can('edit_theme_options')) {
        return false;
    }

    if (empty($_COOKIE[LX_GENERAL_PIN_COOKIE])) {
        return false;
    }

    $raw_token = sanitize_text_field(wp_unslash($_COOKIE[LX_GENERAL_PIN_COOKIE]));
    if ($raw_token === '' || strlen($raw_token) < 32) {
        return false;
    }

    $transient_key = 'lx_gpin_sess_' . $user_id . '_' . substr(hash('sha256', $raw_token), 0, 24);
    $session_data  = get_transient($transient_key);

    if (!is_array($session_data)) {
        return false;
    }

    $current_ver = lx_get_general_pin_lock_version();
    if (!isset($session_data['ver']) || (int) $session_data['ver'] !== $current_ver) {
        delete_transient($transient_key);
        return false;
    }

    return true;
}

/**
 * Tạo phiên mở khóa mới sau khi nhập đúng mã PIN.
 *
 * @param int $user_id
 */
function lx_grant_general_pin_session($user_id)
{
    try {
        $raw_token = bin2hex(random_bytes(24));
    } catch (Exception $e) {
        $raw_token = wp_generate_password(48, false, false);
    }

    $transient_key = 'lx_gpin_sess_' . $user_id . '_' . substr(hash('sha256', $raw_token), 0, 24);
    set_transient($transient_key, [
        'ver'        => lx_get_general_pin_lock_version(),
        'granted_at' => time(),
    ], LX_GENERAL_PIN_SESSION_TTL);

    $cookie_path = defined('ADMIN_COOKIE_PATH') && ADMIN_COOKIE_PATH ? ADMIN_COOKIE_PATH : (defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/');
    $secure      = is_ssl();

    @setcookie(
        LX_GENERAL_PIN_COOKIE,
        $raw_token,
        time() + LX_GENERAL_PIN_SESSION_TTL,
        $cookie_path,
        defined('COOKIE_DOMAIN') ? COOKIE_DOMAIN : '',
        $secure,
        true
    );
    $_COOKIE[LX_GENERAL_PIN_COOKIE] = $raw_token;
}

/**
 * Hủy phiên mở khóa hiện tại và xóa cookie.
 */
function lx_revoke_general_pin_session()
{
    $user_id = get_current_user_id();
    if ($user_id > 0 && !empty($_COOKIE[LX_GENERAL_PIN_COOKIE])) {
        $raw_token     = sanitize_text_field(wp_unslash($_COOKIE[LX_GENERAL_PIN_COOKIE]));
        $transient_key = 'lx_gpin_sess_' . $user_id . '_' . substr(hash('sha256', $raw_token), 0, 24);
        delete_transient($transient_key);
    }

    $cookie_path = defined('ADMIN_COOKIE_PATH') && ADMIN_COOKIE_PATH ? ADMIN_COOKIE_PATH : (defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/');
    @setcookie(
        LX_GENERAL_PIN_COOKIE,
        '',
        time() - 3600,
        $cookie_path,
        defined('COOKIE_DOMAIN') ? COOKIE_DOMAIN : '',
        is_ssl(),
        true
    );
    unset($_COOKIE[LX_GENERAL_PIN_COOKIE]);
}

/**
 * Validate ACF trước khi lưu để tránh bật khóa khi chưa có mã PIN hợp lệ.
 */
function lx_validate_general_pin_acf_save()
{
    if (!lx_is_theme_settings_general_request() && (!isset($_POST['lx_kit_screen']) || $_POST['lx_kit_screen'] !== 'options')) {
        return;
    }

    if (empty($_POST['lx_kit_fields']) || !is_array($_POST['lx_kit_fields'])) {
        return;
    }

    $enabled_key = 'field_lx_general_pin_lock_enabled';
    $pin_key     = 'field_lx_general_pin_code';

    if (!array_key_exists($enabled_key, $_POST['lx_kit_fields'])) {
        return;
    }

    $is_enabling = !empty($_POST['lx_kit_fields'][$enabled_key]);
    if (!$is_enabling) {
        return;
    }

    $raw_pin       = isset($_POST['lx_kit_fields'][$pin_key]) ? trim((string) wp_unslash($_POST['lx_kit_fields'][$pin_key])) : '';
    $existing_hash = (string) get_option('lx_general_pin_lock_hash', '');

    if ($raw_pin !== '') {
        if (!preg_match('/^\d{4,}$/', $raw_pin)) {
            lx_kit_add_validation_error($pin_key, __('Mã PIN bảo mật chỉ được chứa các chữ số (0-9) và có ít nhất 4 số.', 'lx-landing'));
        }
    } elseif ($existing_hash === '') {
        lx_kit_add_validation_error($pin_key, __('Vui lòng nhập mã PIN dạng số (tối thiểu 4 số) trước khi bật khóa bảo mật.', 'lx-landing'));
    }
}
add_action('lx_kit/validate_save', 'lx_validate_general_pin_acf_save', 10);

/**
 * Lưu mã PIN dạng số (hiển thị trong ACF khi đã mở khóa) và đồng bộ hash xác thực an toàn.
 */
function lx_handle_general_pin_acf_update($value, $post_id, $field)
{
    if ($post_id !== 'options') {
        return '';
    }

    $was_active    = lx_is_general_pin_lock_active();
    $old_hash      = (string) get_option('lx_general_pin_lock_hash', '');
    $raw_pin       = preg_replace('/\D+/', '', trim((string) $value));

    if ($raw_pin !== '' && strlen($raw_pin) >= 4) {
        $is_changed = ($old_hash === '' || !wp_check_password($raw_pin, $old_hash));
        if ($is_changed) {
            update_option('lx_general_pin_lock_hash', wp_hash_password($raw_pin), false);
            lx_bump_general_pin_lock_version();
            lx_revoke_general_pin_session();
        } elseif (!$was_active) {
            // Vừa bật lại khóa từ trạng thái tắt
            lx_bump_general_pin_lock_version();
            lx_revoke_general_pin_session();
        }
        return $raw_pin;
    }

    // Nếu để trống nhưng trước đó đã có mã PIN lưu ở ACF option -> giữ nguyên giá trị cũ
    $saved_pin = (string) get_option('options_lx_general_pin_code', '');
    return $saved_pin;
}
add_filter('lx_kit/update_value/key=field_lx_general_pin_code', 'lx_handle_general_pin_acf_update', 10, 3);

/**
 * Xử lý khi bật/tắt công tắc khóa PIN trên Theme Settings > Cài đặt chung.
 */
function lx_handle_general_pin_toggle_save($post_id)
{
    if ($post_id !== 'options' || empty($_POST['lx_kit_fields']) || !is_array($_POST['lx_kit_fields'])) {
        return;
    }

    if (!array_key_exists('field_lx_general_pin_lock_enabled', $_POST['lx_kit_fields'])) {
        return;
    }

    $was_enabled = !empty($_POST['lx_kit_fields']['field_lx_general_pin_lock_enabled']);

    if (!$was_enabled) {
        delete_option('lx_general_pin_lock_hash');
        delete_option('options_lx_general_pin_code');
        lx_bump_general_pin_lock_version();
        lx_revoke_general_pin_session();
    }
}
add_action('lx_kit/save_post', 'lx_handle_general_pin_toggle_save', 20);

/**
 * Chuẩn bị trường Mã PIN trong Custom UI (chỉ nhập số, hiển thị rõ khi đã mở khóa).
 */
function lx_prepare_general_pin_acf_field($field)
{
    if (!is_array($field)) {
        return $field;
    }

    // Bảo vệ thêm: không bao giờ nạp giá trị PIN ra HTML nếu trang đang bị khóa
    if (lx_is_general_pin_lock_active() && !lx_is_general_pin_session_unlocked()) {
        $field['value'] = '';
    }

    return $field;
}
add_filter('lx_kit/prepare_field/key=field_lx_general_pin_code', 'lx_prepare_general_pin_acf_field', 10, 1);

/**
 * Chỉ cho phép nhập số vào ô Mã PIN trong Theme Settings.
 */
function lx_render_general_pin_acf_numeric_script()
{
    if (!lx_is_theme_settings_general_request() || !lx_is_general_pin_session_unlocked()) {
        return;
    }
    ?>
    <script>
    (function() {
        var pinInput = document.querySelector('[data-field-key="field_lx_general_pin_code"] input');
        if (!pinInput) return;
        pinInput.setAttribute('inputmode', 'numeric');
        pinInput.setAttribute('pattern', '[0-9]*');
        pinInput.addEventListener('input', function() {
            var cleaned = this.value.replace(/\D+/g, '');
            if (this.value !== cleaned) {
                this.value = cleaned;
            }
        });
    })();
    </script>
    <?php
}
add_action('admin_footer', 'lx_render_general_pin_acf_numeric_script', 99);

/**
 * Xử lý xác thực mã PIN, khóa thủ công và chặn truy cập POST trái phép ở tầng admin_init.
 */
function lx_general_pin_lock_request_guard()
{
    if (!lx_is_theme_settings_general_request()) {
        return;
    }

    if (!current_user_can('edit_theme_options')) {
        return;
    }

    $target_page = lx_get_pin_protected_page_slug();

    // 1. Xử lý nút "Khóa lại ngay"
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['lx_general_pin_action']) && $_POST['lx_general_pin_action'] === 'lock_now') {
        check_admin_referer('lx_lock_general_now_action', 'lx_lock_general_now_nonce');
        lx_revoke_general_pin_session();
        lx_bump_general_pin_lock_version();
        wp_safe_redirect(add_query_arg(['page' => $target_page, 'lx_pin_locked' => '1'], admin_url('admin.php')));
        exit;
    }

    // Nếu khóa đang tắt thì cho qua bình thường
    if (!lx_is_general_pin_lock_active()) {
        return;
    }

    // 2. Xử lý gửi form nhập mã PIN
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['lx_general_pin_action']) && $_POST['lx_general_pin_action'] === 'unlock') {
        check_admin_referer('lx_verify_general_pin_action', 'lx_general_pin_nonce');

        $user_id      = get_current_user_id();
        $attempt_key  = 'lx_gpin_tries_' . $user_id;
        $attempt_info = get_transient($attempt_key);
        $tries        = is_array($attempt_info) ? (int) ($attempt_info['count'] ?? 0) : 0;
        $locked_until = is_array($attempt_info) ? (int) ($attempt_info['locked_until'] ?? 0) : 0;

        if ($locked_until > time()) {
            wp_safe_redirect(add_query_arg(['page' => $target_page, 'lx_pin_err' => 'rate_limit'], admin_url('admin.php')));
            exit;
        }

        $entered_pin = isset($_POST['lx_general_pin_input']) ? trim((string) wp_unslash($_POST['lx_general_pin_input'])) : '';
        $stored_hash = (string) get_option('lx_general_pin_lock_hash', '');

        if ($entered_pin !== '' && $stored_hash !== '' && wp_check_password($entered_pin, $stored_hash)) {
            delete_transient($attempt_key);
            lx_grant_general_pin_session($user_id);
            wp_safe_redirect(admin_url('admin.php?page=' . $target_page));
            exit;
        }

        $tries++;
        $new_locked_until = ($tries >= 5) ? (time() + 5 * MINUTE_IN_SECONDS) : 0;
        set_transient($attempt_key, [
            'count'        => $tries,
            'locked_until' => $new_locked_until,
        ], 10 * MINUTE_IN_SECONDS);

        $err_code = $new_locked_until > 0 ? 'rate_limit' : 'invalid';
        wp_safe_redirect(add_query_arg(['page' => $target_page, 'lx_pin_err' => $err_code], admin_url('admin.php')));
        exit;
    }

    // 3. Chặn tuyệt đối mọi POST lưu cấu hình ACF nếu chưa mở khóa phiên
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !lx_is_general_pin_session_unlocked()) {
        wp_die(
            htmlspecialchars(__('Trang Cài đặt chung đang được khóa bảo mật bằng mã PIN. Vui lòng mở khóa trước khi lưu thay đổi.', 'lx-landing'), ENT_QUOTES, 'UTF-8'),
            htmlspecialchars(__('Truy cập bị từ chối', 'lx-landing'), ENT_QUOTES, 'UTF-8'),
            ['response' => 403]
        );
    }
}
add_action('admin_init', 'lx_general_pin_lock_request_guard', 1);

/**
 * Thay thế giao diện ACF Options Page bằng màn hình nhập PIN khi trang đang bị khóa.
 */
function lx_general_pin_lock_screen_override($screen)
{
    if (!lx_is_theme_settings_general_request() || !lx_is_general_pin_lock_active()) {
        return;
    }

    if (lx_is_general_pin_session_unlocked()) {
        return;
    }

    if (!is_object($screen) || empty($screen->id)) {
        return;
    }

    $hook = $screen->id;
    remove_all_actions('load-' . $hook);
    remove_all_actions($hook);
    add_action($hook, 'lx_render_general_pin_lock_screen');
}
add_action('current_screen', 'lx_general_pin_lock_screen_override', 1);

/**
 * Giao diện màn hình nhập mã PIN khi truy cập Cài đặt chung.
 */
function lx_render_general_pin_lock_screen()
{
    $user_id      = get_current_user_id();
    $attempt_key  = 'lx_gpin_tries_' . $user_id;
    $attempt_info = get_transient($attempt_key);
    $tries        = is_array($attempt_info) ? (int) ($attempt_info['count'] ?? 0) : 0;
    $locked_until = is_array($attempt_info) ? (int) ($attempt_info['locked_until'] ?? 0) : 0;
    $wait_secs    = max(0, $locked_until - time());

    $err_param    = isset($_GET['lx_pin_err']) ? sanitize_key(wp_unslash($_GET['lx_pin_err'])) : '';
    $just_locked  = isset($_GET['lx_pin_locked']) && $_GET['lx_pin_locked'] === '1';

    $error_msg = '';
    if ($wait_secs > 0 || $err_param === 'rate_limit') {
        $wait_mins = max(1, (int) ceil($wait_secs / 60));
        $error_msg = __('Bạn đã nhập sai mã PIN quá 5 lần. Vui lòng thử lại sau khoảng ', 'lx-landing') . $wait_mins . __(' phút.', 'lx-landing');
    } elseif ($err_param === 'invalid') {
        $left      = max(0, 5 - $tries);
        $error_msg = __('Mã PIN không chính xác.', 'lx-landing')
            . ($left > 0 ? (' ' . __('Còn ', 'lx-landing') . $left . __(' lần thử.', 'lx-landing')) : '');
    }
    ?>
    <style>
        .lx-gpin-wrap {
            max-width: 480px;
            margin: 56px auto;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08);
            overflow: hidden;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        }
        .lx-gpin-head {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            color: #ffffff;
            padding: 24px 28px;
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .lx-gpin-icon {
            width: 44px;
            height: 44px;
            border-radius: 10px;
            background: rgba(16, 185, 129, 0.18);
            border: 1px solid rgba(16, 185, 129, 0.4);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .lx-gpin-icon .dashicons {
            color: #34d399;
            font-size: 22px;
            width: 22px;
            height: 22px;
        }
        .lx-gpin-head h1 {
            margin: 0 0 4px 0;
            font-size: 18px;
            font-weight: 700;
            color: #ffffff;
            padding: 0;
        }
        .lx-gpin-head p {
            margin: 0;
            font-size: 13px;
            color: #94a3b8;
        }
        .lx-gpin-body {
            padding: 24px 28px 28px;
        }
        .lx-gpin-alert {
            padding: 10px 14px;
            border-radius: 8px;
            font-size: 13px;
            margin-bottom: 16px;
            line-height: 1.5;
        }
        .lx-gpin-alert.error {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #b91c1c;
        }
        .lx-gpin-alert.info {
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            color: #065f46;
        }
        .lx-gpin-label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 8px;
        }
        .lx-gpin-input-row {
            position: relative;
            display: flex;
            align-items: center;
            margin-bottom: 18px;
        }
        .lx-gpin-input {
            width: 100%;
            height: 44px;
            padding: 8px 44px 8px 14px;
            font-size: 16px;
            letter-spacing: 3px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            box-sizing: border-box;
        }
        .lx-gpin-input:focus {
            border-color: #10b981;
            box-shadow: 0 0 0 2px rgba(16, 185, 129, 0.18);
            outline: none;
        }
        .lx-gpin-eye {
            position: absolute;
            right: 8px;
            background: none;
            border: none;
            cursor: pointer;
            color: #64748b;
            padding: 6px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .lx-gpin-eye:hover {
            color: #0f172a;
        }
        .lx-gpin-submit {
            width: 100%;
            height: 42px;
            background: #10b981;
            color: #ffffff;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: opacity 0.2s ease;
        }
        .lx-gpin-submit:hover {
            opacity: 0.92;
        }
        .lx-gpin-submit:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
    </style>

    <div class="wrap">
        <div class="lx-gpin-wrap">
            <div class="lx-gpin-head">
                <div class="lx-gpin-icon">
                    <span class="dashicons dashicons-lock"></span>
                </div>
                <div>
                    <h1><?php echo htmlspecialchars(__('Cài đặt chung đang được khóa', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></h1>
                    <p><?php echo htmlspecialchars(__('Khu vực chứa cấu hình hệ thống & API Keys', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></p>
                </div>
            </div>
            <div class="lx-gpin-body">
                <?php if ($just_locked) : ?>
                    <div class="lx-gpin-alert info">
                        <?php echo htmlspecialchars(__('Đã khóa lại phiên truy cập trang Cài đặt chung.', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <?php if ($error_msg !== '') : ?>
                    <div class="lx-gpin-alert error">
                        <?php echo htmlspecialchars($error_msg, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?php echo htmlspecialchars(admin_url('admin.php?page=' . lx_get_pin_protected_page_slug()), ENT_QUOTES, 'UTF-8'); ?>" autocomplete="off">
                    <?php wp_nonce_field('lx_verify_general_pin_action', 'lx_general_pin_nonce'); ?>
                    <input type="hidden" name="lx_general_pin_action" value="unlock" />

                    <label class="lx-gpin-label" for="lx-general-pin-input">
                        <?php echo htmlspecialchars(__('Nhập mã PIN (dạng số) để mở khóa', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                    </label>
                    <div class="lx-gpin-input-row">
                        <input
                            type="text"
                            inputmode="numeric"
                            pattern="[0-9]*"
                            id="lx-general-pin-input"
                            name="lx_general_pin_input"
                            class="lx-gpin-input"
                            placeholder="<?php echo htmlspecialchars(__('Nhập mã PIN số...', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>"
                            autocomplete="off"
                            autofocus
                            required
                            <?php echo $wait_secs > 0 ? 'disabled' : ''; ?>
                        />
                        <button type="button" class="lx-gpin-eye" id="lx-gpin-toggle-eye" aria-label="<?php echo htmlspecialchars(__('Ẩn/Hiện mã PIN', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>">
                            <span class="dashicons dashicons-hidden"></span>
                        </button>
                    </div>

                    <button type="submit" class="lx-gpin-submit" <?php echo $wait_secs > 0 ? 'disabled' : ''; ?>>
                        <?php echo htmlspecialchars(__('Mở khóa truy cập', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
        (function() {
            var btn = document.getElementById('lx-gpin-toggle-eye');
            var input = document.getElementById('lx-general-pin-input');
            if (input) {
                input.addEventListener('input', function() {
                    var cleaned = this.value.replace(/\D+/g, '');
                    if (this.value !== cleaned) {
                        this.value = cleaned;
                    }
                });
            }
            if (btn && input) {
                btn.addEventListener('click', function() {
                    var isText = input.getAttribute('type') === 'text';
                    input.setAttribute('type', isText ? 'password' : 'text');
                    var icon = btn.querySelector('.dashicons');
                    if (icon) {
                        icon.classList.toggle('dashicons-visibility', isText);
                        icon.classList.toggle('dashicons-hidden', !isText);
                    }
                });
            }
        })();
    </script>
    <?php
}

/**
 * Hiển thị thanh trạng thái đã mở khóa + nút "Khóa lại ngay" ở đầu trang Cài đặt chung.
 */
function lx_render_general_pin_unlocked_notice()
{
    if (!lx_is_theme_settings_general_request() || !lx_is_general_pin_lock_active()) {
        return;
    }

    if (!lx_is_general_pin_session_unlocked()) {
        return;
    }
    ?>
    <div class="notice notice-info" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;padding:10px 14px;border-left-color:#10b981;">
        <div style="display:flex;align-items:center;gap:8px;font-size:13px;color:#065f46;">
            <span class="dashicons dashicons-unlock" style="color:#10b981;"></span>
            <span>
                <strong><?php echo htmlspecialchars(__('Bảo mật PIN đang bật:', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></strong>
                <?php echo htmlspecialchars(__('Bạn đã mở khóa tạm thời (phiên tự động khóa lại sau 30 phút không thao tác mới).', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
            </span>
        </div>
        <form method="post" action="<?php echo htmlspecialchars(admin_url('admin.php?page=' . lx_get_pin_protected_page_slug()), ENT_QUOTES, 'UTF-8'); ?>" style="margin:0;">
            <?php wp_nonce_field('lx_lock_general_now_action', 'lx_lock_general_now_nonce'); ?>
            <input type="hidden" name="lx_general_pin_action" value="lock_now" />
            <button type="submit" class="button button-secondary">
                <span class="dashicons dashicons-lock" style="font-size:15px;width:15px;height:15px;vertical-align:middle;margin-top:-2px;"></span>
                <?php echo htmlspecialchars(__('Khóa lại ngay', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
            </button>
        </form>
    </div>
    <?php
}
add_action('admin_notices', 'lx_render_general_pin_unlocked_notice', 4);
