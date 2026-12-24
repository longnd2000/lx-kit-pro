<?php
/**
 * LX Kit Pro — Zalo OAuth 2.0 Flow Controller
 *
 * Điều phối toàn bộ luồng xác thực:
 * - Endpoint bắt đầu xác thực (/zalo-login hoặc ?lx_zalo_action=login|link)
 * - Callback handler (/zalo/callback/ hoặc đường dẫn Callback cấu hình)
 * - Kiểm tra CSRF state (single-use) & PKCE code_verifier
 * - Xử lý tài khoản chưa liên kết (tạo mới, yêu cầu nhập email/liên kết, hoặc yêu cầu đăng nhập trước)
 * - Thu hồi liên kết tài khoản an toàn
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Zalo_OAuth_Controller
{
    const STATE_TTL     = 600; // 10 phút (khớp thời hạn code Zalo)
    const NOTICE_TTL    = 120;
    const COOKIE_NOTICE = 'lx_zalo_notice_id';

    /**
     * Khởi tạo hooks xử lý OAuth và liên kết/hủy liên kết tài khoản.
     */
    public static function init()
    {
        add_action('init', [__CLASS__, 'dispatch_request'], 5);
        add_action('admin_post_lx_zalo_unlink', [__CLASS__, 'handle_unlink_action']);
    }

    /**
     * Kiểm tra tính năng Đăng nhập Zalo có đang bật và đủ cấu hình tối thiểu không.
     *
     * @return bool
     */
    public static function is_enabled()
    {
        if (!function_exists('lx_kit_get_field')) {
            return false;
        }
        $enabled = (bool) lx_kit_get_field('lx_zalo_enable', 'option');
        if (!$enabled) {
            return false;
        }
        return self::get_app_id() !== '' && self::get_app_secret() !== '';
    }

    public static function get_app_id()
    {
        return trim((string) lx_kit_get_field('lx_zalo_app_id', 'option'));
    }

    public static function get_app_secret()
    {
        return trim((string) lx_kit_get_field('lx_zalo_app_secret', 'option'));
    }

    /**
     * Callback URI cố định của module (/zalo/callback/).
     *
     * @return string
     */
    public static function get_callback_uri()
    {
        return home_url('/zalo/callback/');
    }

    /**
     * Trường dữ liệu Graph API cố định (chỉ xin quyền tối thiểu: id, name).
     *
     * @return string
     */
    public static function get_fields_param()
    {
        return 'id,name';
    }

    /**
     * Chính sách xử lý mặc định khi Zalo chưa liên kết: tự động tạo tài khoản WordPress mới.
     *
     * @return string
     */
    public static function get_unlinked_behavior()
    {
        return 'auto_create';
    }

    /**
     * Lấy mã xác thực quyền sở hữu domain Zalo (hỗ trợ dán mã thuần, thẻ meta, DNS TXT hoặc tên file HTML).
     *
     * @return string
     */
    public static function get_site_verification_code()
    {
        $raw = function_exists('lx_kit_get_field') ? trim((string) lx_kit_get_field('lx_zalo_site_verification', 'option')) : '';
        return self::extract_verification_code($raw);
    }

    /**
     * Chuẩn hóa chuỗi xác thực Zalo về mã thuần chỉ gồm [A-Za-z0-9_-].
     *
     * @param string $raw
     * @return string
     */
    public static function extract_verification_code($raw)
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return '';
        }

        // Trường hợp dán nguyên thẻ <meta ... content="CODE" />
        if (preg_match('/content\s*=\s*["\']([A-Za-z0-9_\-]+)["\']/i', $raw, $m)) {
            return $m[1];
        }

        // Trường hợp dán nguyên DNS TXT: zalo-platform-site-verification=CODE
        if (preg_match('/zalo-platform-site-verification\s*=\s*([A-Za-z0-9_\-]+)/i', $raw, $m)) {
            return $m[1];
        }

        // Trường hợp dán tên file: zalo_verifierCODE.html hoặc CODE.html
        if (preg_match('/^(?:zalo_verifier)?([A-Za-z0-9_\-]+)\.html$/i', $raw, $m)) {
            return $m[1];
        }

        return preg_replace('/[^A-Za-z0-9_\-]/', '', $raw);
    }

    /**
     * Kiểm tra Callback URI có sử dụng HTTPS hay không (bắt buộc HTTPS).
     *
     * @param string $url
     * @return bool
     */
    public static function is_transport_secure($url)
    {
        $parsed = wp_parse_url($url);
        if (!is_array($parsed) || empty($parsed['scheme']) || empty($parsed['host'])) {
            return false;
        }

        return strtolower((string) $parsed['scheme']) === 'https';
    }

    /**
     * Tạo URL bắt đầu luồng đăng nhập hoặc liên kết Zalo.
     *
     * @param string $redirect_to
     * @param string $mode 'login'|'link'
     * @return string
     */
    public static function get_start_url($redirect_to = '', $mode = 'login')
    {
        $mode = ($mode === 'link') ? 'link' : 'login';
        $url  = home_url('/zalo-login');

        $args = [];
        if ($mode === 'link') {
            $args['mode']     = 'link';
            $args['_wpnonce'] = wp_create_nonce('lx_zalo_start_link');
        }
        if ($redirect_to !== '') {
            $args['redirect_to'] = $redirect_to;
        }

        return !empty($args) ? add_query_arg($args, $url) : $url;
    }

    /**
     * Tạo URL hủy liên kết Zalo cho user đang đăng nhập.
     *
     * @param string $redirect_to
     * @return string
     */
    public static function get_unlink_url($redirect_to = '')
    {
        $args = [
            'action' => 'lx_zalo_unlink',
        ];
        if ($redirect_to !== '') {
            $args['redirect_to'] = $redirect_to;
        }
        return wp_nonce_url(add_query_arg($args, admin_url('admin-post.php')), 'lx_zalo_unlink_nonce');
    }

    /**
     * Điều phối request tới start, callback hoặc trang hoàn tất liên kết.
     */
    public static function dispatch_request()
    {
        $action = isset($_GET['lx_zalo_action']) ? sanitize_key(wp_unslash($_GET['lx_zalo_action'])) : '';
        $req_uri = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
        $req_path = (string) wp_parse_url($req_uri, PHP_URL_PATH);

        $home_path = (string) wp_parse_url(home_url('/'), PHP_URL_PATH);
        $rel_path  = trim($req_path, '/');
        if ($home_path !== '' && $home_path !== '/') {
            $trimmed_home = trim($home_path, '/');
            if (strpos($rel_path, $trimmed_home . '/') === 0) {
                $rel_path = substr($rel_path, strlen($trimmed_home) + 1);
            } elseif ($rel_path === $trimmed_home) {
                $rel_path = '';
            }
        }

        if ($action === 'start' || $action === 'login' || $action === 'link' || $rel_path === 'zalo-login') {
            self::mark_nocache();
            self::handle_start($action === 'link' ? 'link' : '');
            exit;
        }

        if ($action === 'callback' || $rel_path === 'zalo/callback') {
            self::mark_nocache();
            self::handle_callback();
            exit;
        }

        if ($action === 'phone') {
            self::mark_nocache();
            self::handle_phone_completion();
            exit;
        }
    }

    /**
     * Bắt đầu luồng OAuth: tạo state + PKCE và chuyển hướng sang Zalo.
     *
     * @param string $forced_mode
     */
    private static function handle_start($forced_mode = '')
    {
        if (!self::is_enabled()) {
            self::redirect_with_notice('error', __('Tính năng Đăng nhập bằng Zalo chưa được bật hoặc chưa cấu hình đầy đủ.', 'lx-landing'), self::get_default_login_url());
        }

        $callback_uri = self::get_callback_uri();
        if (!self::is_transport_secure($callback_uri)) {
            LX_Zalo_Logger::log('error', 'insecure_callback', 'Từ chối khởi tạo Zalo OAuth vì Callback URI không sử dụng HTTPS.', [
                'callback_scheme' => (string) wp_parse_url($callback_uri, PHP_URL_SCHEME),
            ]);
            self::redirect_with_notice('error', __('Đăng nhập Zalo yêu cầu HTTPS cho website và Callback URI.', 'lx-landing'), self::get_default_login_url());
        }

        $current_user_id = get_current_user_id();
        $req_mode        = $forced_mode !== '' ? $forced_mode : (isset($_GET['mode']) ? sanitize_key(wp_unslash($_GET['mode'])) : 'login');

        if ($req_mode === 'link') {
            if ($current_user_id <= 0) {
                self::redirect_with_notice('error', __('Vui lòng đăng nhập tài khoản trước khi liên kết với Zalo.', 'lx-landing'), self::get_default_login_url());
            }
            $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
            if (!wp_verify_nonce($nonce, 'lx_zalo_start_link')) {
                self::redirect_with_notice('error', __('Phiên yêu cầu liên kết không hợp lệ. Vui lòng thử lại.', 'lx-landing'), self::get_account_url());
            }
            $mode = 'link';
        } else {
            if ($current_user_id > 0) {
                wp_safe_redirect(self::get_account_url());
                exit;
            }
            $mode = 'login';
        }

        $default_redirect = self::get_account_url();
        $raw_redirect     = isset($_GET['redirect_to']) ? esc_url_raw(wp_unslash($_GET['redirect_to'])) : '';
        if ($raw_redirect === '' && !empty($_SERVER['HTTP_REFERER'])) {
            $referer = esc_url_raw((string) wp_unslash($_SERVER['HTTP_REFERER']));
            if (strpos($referer, '/zalo-login') === false && strpos($referer, '/zalo/callback') === false) {
                $raw_redirect = $referer;
            }
        }
        $redirect_to = wp_validate_redirect($raw_redirect, $default_redirect);

        try {
            $state = bin2hex(random_bytes(24));
        } catch (Exception $e) {
            $state = wp_generate_password(48, false, false);
        }

        $code_verifier  = LX_Zalo_API_Client::generate_code_verifier(43);
        $code_challenge = LX_Zalo_API_Client::generate_code_challenge($code_verifier);

        $state_key = self::state_transient_key($state);
        set_transient($state_key, [
            'code_verifier' => $code_verifier,
            'redirect_to'   => $redirect_to,
            'mode'          => $mode,
            'user_id'       => $current_user_id,
            'created_at'    => time(),
        ], self::STATE_TTL);

        $auth_url = LX_Zalo_API_Client::build_authorization_url(
            self::get_app_id(),
            $callback_uri,
            $code_challenge,
            $state
        );

        wp_redirect($auth_url);
        exit;
    }

    /**
     * Xử lý Callback từ Zalo OAuth.
     */
    private static function handle_callback()
    {
        if (!self::is_enabled()) {
            self::redirect_with_notice('error', __('Tính năng Đăng nhập bằng Zalo hiện không khả dụng.', 'lx-landing'), self::get_default_login_url());
        }

        $callback_uri = self::get_callback_uri();
        if (!self::is_transport_secure($callback_uri)) {
            self::redirect_with_notice('error', __('Đăng nhập Zalo yêu cầu HTTPS cho website và Callback URI.', 'lx-landing'), self::get_default_login_url());
        }

        $state = isset($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '';
        if ($state === '') {
            LX_Zalo_Logger::log('warning', 'missing_state', 'Callback Zalo thiếu tham số state.');
            self::redirect_with_notice('error', __('Phiên xác thực Zalo không hợp lệ hoặc đã hết hạn (thiếu state).', 'lx-landing'), self::get_default_login_url());
        }

        $state_key  = self::state_transient_key($state);
        $state_data = get_transient($state_key);
        // Xóa state ngay lập tức để chống dùng lại (replay)
        delete_transient($state_key);

        if (!is_array($state_data) || empty($state_data['code_verifier'])) {
            LX_Zalo_Logger::log('warning', 'invalid_or_expired_state', 'Tham số state không khớp hoặc đã hết hạn.');
            self::redirect_with_notice('error', __('Phiên đăng nhập Zalo đã hết hạn hoặc không hợp lệ. Vui lòng thử lại.', 'lx-landing'), self::get_default_login_url());
        }

        $mode        = isset($state_data['mode']) && $state_data['mode'] === 'link' ? 'link' : 'login';
        $fallback_to = ($mode === 'link') ? self::get_account_url() : self::get_default_login_url();
        $redirect_to = !empty($state_data['redirect_to']) ? wp_validate_redirect($state_data['redirect_to'], $fallback_to) : $fallback_to;

        // Kiểm tra lỗi trả về từ Zalo (từ chối cấp quyền hoặc lỗi cấu hình)
        $error_code = isset($_GET['error']) ? sanitize_text_field(wp_unslash($_GET['error'])) : '';
        $error_name = isset($_GET['error_name']) ? sanitize_text_field(wp_unslash($_GET['error_name'])) : '';
        $error_desc = isset($_GET['error_description']) ? sanitize_text_field(wp_unslash($_GET['error_description'])) : (isset($_GET['error_reason']) ? sanitize_text_field(wp_unslash($_GET['error_reason'])) : '');

        if ($error_code !== '' || $error_name !== '') {
            $is_user_denied = in_array($error_code, ['-7008', '-7009', 'access_denied'], true)
                || in_array(strtoupper($error_name), ['USER_BACK', 'USER_REJECT', 'ACCESS_DENIED'], true);

            if ($is_user_denied) {
                LX_Zalo_Logger::log('info', 'user_cancelled', 'Người dùng đã hủy hoặc từ chối cấp quyền đăng nhập Zalo.', [
                    'error_code' => $error_code,
                    'error_name' => $error_name,
                ]);
                self::redirect_with_notice('notice', __('Bạn đã hủy xác thực đăng nhập bằng Zalo.', 'lx-landing'), $fallback_to);
            }

            LX_Zalo_Logger::log('error', 'callback_oauth_error', 'Zalo trả về lỗi ở bước callback.', [
                'error_code' => $error_code,
                'error_name' => $error_name,
                'error_desc' => $error_desc,
            ]);
            self::redirect_with_notice('error', __('Đăng nhập Zalo không thành công. Vui lòng thử lại sau.', 'lx-landing'), $fallback_to);
        }

        $code = isset($_GET['code']) ? sanitize_text_field(wp_unslash($_GET['code'])) : '';
        if ($code === '') {
            LX_Zalo_Logger::log('warning', 'missing_auth_code', 'Callback Zalo thiếu authorization code.');
            self::redirect_with_notice('error', __('Không nhận được mã xác thực từ Zalo. Vui lòng thử lại.', 'lx-landing'), $fallback_to);
        }

        // Đổi authorization code lấy access token ở backend
        $token_data = LX_Zalo_API_Client::exchange_code_for_token(
            self::get_app_id(),
            self::get_app_secret(),
            $code,
            (string) $state_data['code_verifier']
        );

        if (is_wp_error($token_data)) {
            self::redirect_with_notice('error', $token_data->get_error_message(), $fallback_to);
        }

        // Lấy thông tin người dùng từ Zalo Graph API (không lưu access_token)
        $profile = LX_Zalo_API_Client::get_user_profile($token_data['access_token'], self::get_fields_param());
        unset($token_data);

        if (is_wp_error($profile)) {
            self::redirect_with_notice('error', $profile->get_error_message(), $fallback_to);
        }

        // Chế độ liên kết từ tài khoản đang đăng nhập
        if ($mode === 'link') {
            $expected_uid = (int) ($state_data['user_id'] ?? 0);
            $current_uid  = get_current_user_id();
            if ($expected_uid <= 0 || $current_uid !== $expected_uid) {
                self::redirect_with_notice('error', __('Phiên liên kết tài khoản không khớp. Vui lòng đăng nhập lại.', 'lx-landing'), $fallback_to);
            }

            $link_res = LX_Zalo_User_Mapper::link_zalo_to_user($current_uid, $profile);
            if (is_wp_error($link_res)) {
                self::redirect_with_notice('error', $link_res->get_error_message(), self::get_account_url());
            }

            if (LX_Zalo_User_Mapper::get_user_phone($current_uid) === '') {
                self::redirect_after_login($current_uid, self::get_account_url());
            }

            self::redirect_with_notice('success', __('Đã liên kết tài khoản Zalo thành công.', 'lx-landing'), self::get_account_url());
        }

        // Chế độ đăng nhập: tìm tài khoản đã liên kết theo _lx_zalo_user_id
        $linked_user = LX_Zalo_User_Mapper::find_user_by_zalo_id($profile['id']);
        if ($linked_user) {
            // Cập nhật tên mới nhất từ Zalo nếu có
            LX_Zalo_User_Mapper::link_zalo_to_user($linked_user->ID, $profile);
            LX_Zalo_User_Mapper::login_user($linked_user->ID);
            self::redirect_after_login($linked_user->ID, $redirect_to);
        }

        // Chưa liên kết tài khoản WordPress nào: tự động tạo tài khoản mới
        $auto_email = (!empty($profile['email']) && !email_exists($profile['email'])) ? $profile['email'] : '';
        $new_uid    = LX_Zalo_User_Mapper::create_user_from_zalo($profile, $auto_email);
        if (is_wp_error($new_uid)) {
            self::redirect_with_notice('error', $new_uid->get_error_message(), $fallback_to);
        }

        LX_Zalo_User_Mapper::login_user($new_uid);
        self::redirect_after_login($new_uid, $redirect_to);
    }

    /**
     * Sau khi đăng nhập Zalo: nếu chưa có billing_phone thì chuyển tới bước xác thực số Zalo.
     *
     * @param int    $user_id
     * @param string $redirect_to
     */
    private static function redirect_after_login($user_id, $redirect_to)
    {
        if (LX_Zalo_User_Mapper::get_user_phone($user_id) === '') {
            $phone_url = add_query_arg([
                'lx_zalo_action' => 'phone',
                'redirect_to'    => $redirect_to,
            ], home_url('/'));
            wp_safe_redirect($phone_url);
            exit;
        }

        wp_safe_redirect($redirect_to);
        exit;
    }

    /**
     * Hiển thị & xử lý biểu mẫu nhập lại số Zalo xác thực (lưu thẳng vào billing_phone & đồng bộ email mặc định).
     */
    private static function handle_phone_completion()
    {
        if (!is_user_logged_in()) {
            wp_safe_redirect(self::get_default_login_url());
            exit;
        }

        $user_id     = get_current_user_id();
        $user        = get_userdata($user_id);
        $raw_redir   = isset($_REQUEST['redirect_to']) ? esc_url_raw(wp_unslash($_REQUEST['redirect_to'])) : '';
        $redirect_to = wp_validate_redirect($raw_redir, self::get_account_url());

        if (!$user || LX_Zalo_User_Mapper::get_user_phone($user_id) !== '') {
            wp_safe_redirect($redirect_to);
            exit;
        }

        $error_msg     = '';
        $prefill_phone = '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $prefill_phone = isset($_POST['zalo_phone']) ? sanitize_text_field(wp_unslash($_POST['zalo_phone'])) : '';
            $nonce         = isset($_POST['lx_zalo_phone_nonce']) ? sanitize_text_field(wp_unslash($_POST['lx_zalo_phone_nonce'])) : '';

            if (!wp_verify_nonce($nonce, 'lx_zalo_save_phone_' . $user_id)) {
                $error_msg = __('Phiên biểu mẫu không hợp lệ. Vui lòng thử lại.', 'lx-landing');
            } else {
                $save_res = LX_Zalo_User_Mapper::save_user_phone($user_id, $prefill_phone);
                if (is_wp_error($save_res)) {
                    $error_msg = $save_res->get_error_message();
                } else {
                    self::redirect_with_notice('success', __('Đã xác thực số điện thoại Zalo cho tài khoản của bạn.', 'lx-landing'), $redirect_to);
                }
            }
        }

        LX_Zalo_UI::render_phone_completion_page($user, $redirect_to, $error_msg, $prefill_phone);
        exit;
    }

    /**
     * Xử lý yêu cầu thu hồi liên kết Zalo của người dùng hiện tại.
     */
    public static function handle_unlink_action()
    {
        if (!is_user_logged_in()) {
            wp_safe_redirect(self::get_default_login_url());
            exit;
        }

        check_admin_referer('lx_zalo_unlink_nonce');

        $user_id     = get_current_user_id();
        $raw_redir   = isset($_REQUEST['redirect_to']) ? esc_url_raw(wp_unslash($_REQUEST['redirect_to'])) : '';
        $redirect_to = wp_validate_redirect($raw_redir, self::get_account_url());

        $res = LX_Zalo_User_Mapper::unlink_zalo_from_user($user_id, false);
        if (is_wp_error($res)) {
            self::redirect_with_notice('error', $res->get_error_message(), $redirect_to);
        }

        self::redirect_with_notice('success', __('Đã hủy liên kết tài khoản Zalo.', 'lx-landing'), $redirect_to);
    }

    /**
     * Lưu thông báo ngắn hạn và chuyển hướng an toàn.
     */
    public static function redirect_with_notice($type, $message, $redirect_url)
    {
        $type = in_array($type, ['success', 'error', 'notice'], true) ? $type : 'notice';
        try {
            $notice_id = bin2hex(random_bytes(12));
        } catch (Exception $e) {
            $notice_id = wp_generate_password(24, false, false);
        }

        set_transient('lx_zalo_notice_' . $notice_id, [
            'type'    => $type,
            'message' => (string) $message,
        ], self::NOTICE_TTL);

        self::set_secure_cookie(self::COOKIE_NOTICE, $notice_id, time() + self::NOTICE_TTL);

        $target = wp_validate_redirect($redirect_url, home_url('/'));
        wp_safe_redirect($target);
        exit;
    }

    /**
     * Lấy và xóa thông báo tạm thời của phiên hiện tại (1 lần).
     *
     * @return array|null ['type' => ..., 'message' => ...]
     */
    public static function consume_notice()
    {
        if (empty($_COOKIE[self::COOKIE_NOTICE])) {
            return null;
        }
        $notice_id = sanitize_key(wp_unslash($_COOKIE[self::COOKIE_NOTICE]));
        self::clear_cookie(self::COOKIE_NOTICE);

        if ($notice_id === '') {
            return null;
        }

        $key  = 'lx_zalo_notice_' . $notice_id;
        $data = get_transient($key);
        delete_transient($key);

        if (!is_array($data) || empty($data['message'])) {
            return null;
        }
        return $data;
    }

    private static function state_transient_key($state)
    {
        return 'lx_zalo_state_' . hash('sha256', (string) $state);
    }

    private static function get_account_url()
    {
        if (function_exists('wc_get_page_permalink')) {
            $woo_acc = wc_get_page_permalink('myaccount');
            if ($woo_acc) {
                return $woo_acc;
            }
        }
        return admin_url('profile.php');
    }

    private static function get_default_login_url()
    {
        if (function_exists('wc_get_page_permalink')) {
            $woo_acc = wc_get_page_permalink('myaccount');
            if ($woo_acc) {
                return $woo_acc;
            }
        }
        return wp_login_url();
    }

    private static function mark_nocache()
    {
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        if (!defined('LSCACHE_NO_CACHE')) {
            define('LSCACHE_NO_CACHE', true);
        }
        nocache_headers();
    }

    private static function set_secure_cookie($name, $value, $expire)
    {
        if (headers_sent()) {
            return;
        }
        $path = defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/';
        $dom  = defined('COOKIE_DOMAIN') ? COOKIE_DOMAIN : '';
        if (PHP_VERSION_ID >= 70300) {
            setcookie($name, $value, [
                'expires'  => $expire,
                'path'     => $path,
                'domain'   => $dom,
                'secure'   => is_ssl(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        } else {
            setcookie($name, $value, $expire, $path, $dom, is_ssl(), true);
        }
        $_COOKIE[$name] = $value;
    }

    private static function clear_cookie($name)
    {
        unset($_COOKIE[$name]);
        if (headers_sent()) {
            return;
        }
        $path = defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/';
        $dom  = defined('COOKIE_DOMAIN') ? COOKIE_DOMAIN : '';
        if (PHP_VERSION_ID >= 70300) {
            setcookie($name, '', [
                'expires'  => time() - HOUR_IN_SECONDS,
                'path'     => $path,
                'domain'   => $dom,
                'secure'   => is_ssl(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        } else {
            setcookie($name, '', time() - HOUR_IN_SECONDS, $path, $dom, is_ssl(), true);
        }
    }
}
