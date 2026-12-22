<?php
/**
 * LX Kit Pro — LX Cerber (Lite Security, Activity Log, Live Sessions, Hardening & Anti-Spam)
 *
 * Thay thế độc lập cho WP Cerber với 3 tab quản lý tại submenu LX Cerber:
 * 1. Hoạt động (Activity Log)
 * 2. Phiên đăng nhập (Live Sessions)
 * 3. Cài đặt bảo mật (Main + REST API + Hardening + Anti-Spam)
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Kit_Cerber
{
    const OPTION_KEY = 'lx_cerber_settings';

    /**
     * Singleton instance.
     *
     * @var LX_Kit_Cerber|null
     */
    private static $instance = null;

    /**
     * Cached settings.
     *
     * @var array|null
     */
    private $settings = null;

    /**
     * Get singleton instance.
     *
     * @return LX_Kit_Cerber
     */
    public static function get_instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor.
     */
    private function __construct()
    {
        add_action('init', array($this, 'ensure_table_ready'), 5);
        add_action('admin_init', array($this, 'maybe_prune_old_logs'));
        add_action('init', array($this, 'handle_login_and_dashboard_protection'), 1);

        // Activity telemetry
        add_action('wp_login', array($this, 'on_login_success'), 10, 2);
        add_action('wp_login_failed', array($this, 'on_login_failed'), 10, 2);
        add_action('wp_logout', array($this, 'on_logout'), 10, 1);
        add_action('after_password_reset', array($this, 'on_password_reset'), 10, 2);
        add_action('user_register', array($this, 'on_user_register'), 10, 1);

        // Brute-force lockout, login/reset error masking & strong password enforcement for administrators
        add_filter('authenticate', array($this, 'check_login_lockout'), 30, 3);
        add_filter('wp_authenticate_user', array($this, 'track_admin_password_strength_on_login'), 20, 2);
        add_action('user_profile_update_errors', array($this, 'enforce_admin_strong_password_profile'), 10, 3);
        add_action('validate_password_reset', array($this, 'enforce_admin_strong_password_reset'), 10, 2);
        add_action('profile_update', array($this, 'mark_admin_strong_password_saved'), 10, 1);
        add_filter('login_errors', array($this, 'filter_login_errors'), 20);
        add_filter('lostpassword_errors', array($this, 'filter_lostpassword_errors'), 20, 2);

        // Hardening & REST API
        add_action('init', array($this, 'apply_hardening_hooks'), 10);
        add_action('init', array($this, 'early_block_unauth_rest_users'), 2);
        add_filter('wp_redirect', array($this, 'filter_dashboard_redirect'), 0);
        add_filter('rest_authentication_errors', array($this, 'filter_rest_api_access'), 5);
        add_action('template_redirect', array($this, 'block_author_enumeration_and_pages'), 1);
        add_filter('oembed_response_data', array($this, 'filter_oembed_author'), 20, 4);
        add_filter('wp_sitemaps_add_provider', array($this, 'filter_user_sitemap'), 20, 2);

        // Anti-spam engine
        add_action('comment_form_after_fields', array($this, 'render_honeypot_field'));
        add_action('comment_form_logged_in_after', array($this, 'render_honeypot_field'));
        add_action('login_form', array($this, 'render_honeypot_field'));
        add_action('register_form', array($this, 'render_honeypot_field'));
        add_action('woocommerce_register_form', array($this, 'render_honeypot_field'));
        add_action('wp_footer', array($this, 'render_antibot_script'), 99);
        add_action('login_footer', array($this, 'render_antibot_script'), 99);
        add_action('init', array($this, 'protect_other_frontend_forms'), 12);
        add_action('pre_comment_on_post', array($this, 'check_pre_comment_antispam'), 1);
        add_filter('preprocess_comment', array($this, 'check_comment_antispam'), 5);
        add_filter('registration_errors', array($this, 'check_registration_antispam'), 10, 3);
        add_filter('woocommerce_registration_errors', array($this, 'check_registration_antispam'), 10, 3);
        add_filter('wpcf7_spam', array($this, 'check_cf7_antispam'), 10, 2);

        // Google reCAPTCHA v2 protection (chạy ở priority 0 trước handle_login_and_dashboard_protection ở priority 1)
        add_action('init', array($this, 'init_recaptcha_hooks'), 0);

        // Admin UI & actions
        if (is_admin()) {
            add_action('admin_menu', array($this, 'register_admin_menu'), 50);
            add_action('admin_post_lx_cerber_save_settings', array($this, 'handle_save_settings'));
            add_action('admin_post_lx_cerber_save_recaptcha', array($this, 'handle_save_recaptcha'));
            add_action('admin_post_lx_cerber_apply_preset', array($this, 'handle_apply_preset'));
            add_action('admin_post_lx_cerber_session_action', array($this, 'handle_session_action'));
            add_action('admin_post_lx_cerber_activity_action', array($this, 'handle_activity_action'));
            add_action('admin_post_lx_cerber_unlock_ip', array($this, 'handle_unlock_ip'));
            add_action('wp_ajax_lx_cerber_ip_whois', array($this, 'ajax_ip_whois'));
        }
    }

    /**
     * Safe HTML escape helper.
     *
     * @param mixed $val Raw value.
     * @return string
     */
    private static function esc($val)
    {
        return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Default settings matching WP Cerber essentials.
     *
     * @return array
     */
    public static function get_defaults()
    {
        return array(
            // Main & Login
            'enable_limit_login'        => 1,
            'attempts'                  => 5,
            'period'                    => 30,
            'lockout'                   => 60,
            'block_subnet'              => 0,
            'ignore_allowed_ip'         => 1,
            'allowed_ips'               => '',
            'custom_login_slug'         => 'admin',
            'wplogin_mode'              => 'allow', // allow | block
            'strict_wplogin_block'      => 0,
            'disable_dashboard_redirect'=> 0,
            'disable_login_errors'      => 1,
            'disable_reset_errors'      => 1,
            'show_ip_whois'             => 1,
            'date_format'               => 'd/m/Y H:i:s',
            'keeplog'                   => 60,
            // REST API
            'block_rest_users'          => 1,
            'rest_user_roles'           => array('administrator'),
            'disable_rest_api'          => 0,
            'rest_allow_logged_in'      => 1,
            'rest_allowed_roles'        => array('administrator'),
            'rest_allowed_namespaces'   => "oembed\nwp-site-health\ncontact-form-7\nsepay-gateway",
            // Hardening
            'block_author_scan'         => 1,
            'disable_oembed_author'     => 1,
            'disable_user_sitemap'      => 1,
            'block_author_pages'        => 1,
            'protect_admin_scripts'     => 1,
            'disable_php_uploads'       => 1,
            'disable_php_errors'        => 1,
            'disable_xmlrpc'            => 1,
            'disable_feeds'             => 1,
            // Anti-Spam
            'antispam_honeypot'         => 1,
            'antispam_registration'     => 1,
            'antispam_comments'         => 1,
            'antispam_other_forms'      => 1,
            'antispam_skip_logged_in'   => 0,
            'antispam_whitelist_urls'   => "/wc-api/\n/sepay\nwebhook",
            // Google reCAPTCHA v2
            'recaptcha_enable'          => 1,
            'recaptcha_site_key'        => '',
            'recaptcha_secret_key'      => '',
            'recaptcha_login'           => 1,
            'recaptcha_register'        => 1,
            'recaptcha_comments'        => 1,
            'recaptcha_cf7'             => 1,
            'recaptcha_checkout'        => 0,
            'recaptcha_skip_logged_in'  => 0,
        );
    }

    /**
     * Get merged settings.
     *
     * @return array
     */
    public function get_settings()
    {
        if ($this->settings === null) {
            $saved = get_option(self::OPTION_KEY, array());
            if (!is_array($saved)) {
                $saved = array();
            }
            $this->settings = array_merge(self::get_defaults(), $saved);
        }
        return $this->settings;
    }

    /**
     * Activity table name.
     *
     * @return string
     */
    public static function get_table_name()
    {
        global $wpdb;
        return $wpdb->prefix . 'lx_cerber_activity';
    }

    /**
     * Ensure activity log table exists.
     */
    public function ensure_table_ready()
    {
        if (get_option('lx_cerber_schema_ver') === '1.0.0') {
            return;
        }

        global $wpdb;
        $table_name      = self::get_table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table_name} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            ip varchar(45) NOT NULL DEFAULT '',
            user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            user_login varchar(100) NOT NULL DEFAULT '',
            activity varchar(50) NOT NULL DEFAULT '',
            details text NULL,
            url varchar(255) NOT NULL DEFAULT '',
            created_at datetime NOT NULL,
            PRIMARY KEY (id),
            KEY ip (ip),
            KEY activity (activity),
            KEY created_at (created_at)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
        update_option('lx_cerber_schema_ver', '1.0.0', false);
    }

    /**
     * Prune activity logs older than 60 days once per day.
     */
    public function maybe_prune_old_logs()
    {
        if (get_transient('lx_cerber_log_pruned')) {
            return;
        }
        set_transient('lx_cerber_log_pruned', 1, DAY_IN_SECONDS);

        global $wpdb;
        $table_name = self::get_table_name();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name)) !== $table_name) {
            return;
        }

        $cutoff = gmdate('Y-m-d H:i:s', time() - (60 * DAY_IN_SECONDS));
        $wpdb->query($wpdb->prepare("DELETE FROM {$table_name} WHERE created_at < %s", $cutoff));
    }

    /**
     * Get client IP address.
     *
     * @return string
     */
    public static function get_client_ip()
    {
        $candidates = array('HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR');
        foreach ($candidates as $key) {
            if (!empty($_SERVER[$key])) {
                $raw = (string) wp_unslash($_SERVER[$key]);
                $ip  = trim(explode(',', $raw)[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
        return '127.0.0.1';
    }

    /**
     * Get Class C subnet prefix for IPv4 (e.g., 192.168.1).
     *
     * @param string $ip IP address.
     * @return string
     */
    private static function get_ipv4_subnet($ip)
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return '';
        }
        $parts = explode('.', $ip);
        return count($parts) === 4 ? ($parts[0] . '.' . $parts[1] . '.' . $parts[2]) : '';
    }

    /**
     * Lock an IP (and optionally its Class C subnet).
     *
     * @param string $ip           IP address.
     * @param int    $lock_secs    Duration in seconds.
     * @param string $reason_label Log reason.
     * @param string $username     Attempted username.
     */
    private function lock_ip($ip, $lock_secs, $reason_label, $username = '')
    {
        $cfg   = $this->get_settings();
        $until = time() + max(60, (int) $lock_secs);

        set_transient('lx_cerber_lock_' . md5($ip), $until, $lock_secs);

        if (!empty($cfg['block_subnet'])) {
            $subnet = self::get_ipv4_subnet($ip);
            if ($subnet !== '') {
                set_transient('lx_cerber_lock_sub_' . md5($subnet), $until, $lock_secs);
            }
        }

        $locked_ips      = get_option('lx_cerber_locked_ips', array());
        if (!is_array($locked_ips)) {
            $locked_ips = array();
        }
        $now = time();
        foreach ($locked_ips as $lip => $lexp) {
            if ((int) $lexp <= $now) {
                unset($locked_ips[$lip]);
            }
        }
        $locked_ips[$ip] = $until;
        update_option('lx_cerber_locked_ips', $locked_ips, false);

        $this->log_activity('lockout', $reason_label, 0, $username);
    }

    /**
     * Check if an IP is in the Allowed IP Access List (whitelist).
     *
     * @param string $ip IP address.
     * @return bool
     */
    private function is_ip_allowed($ip)
    {
        $cfg = $this->get_settings();
        if (empty($cfg['allowed_ips'])) {
            return false;
        }
        $list = array_filter(array_map('trim', preg_split('/[\r\n]+/', (string) $cfg['allowed_ips'])));
        return in_array($ip, $list, true);
    }

    /**
     * Check if an IP or its Class C subnet is currently locked.
     *
     * @param string $ip IP address.
     * @return int Expiration timestamp or 0 if not locked.
     */
    private function get_ip_lock_until($ip)
    {
        $until = (int) get_transient('lx_cerber_lock_' . md5($ip));
        if ($until > time()) {
            return $until;
        }

        $cfg = $this->get_settings();
        if (!empty($cfg['block_subnet'])) {
            $subnet = self::get_ipv4_subnet($ip);
            if ($subnet !== '') {
                $sub_until = (int) get_transient('lx_cerber_lock_sub_' . md5($subnet));
                if ($sub_until > time()) {
                    return $sub_until;
                }
            }
        }

        return 0;
    }

    /**
     * Write an activity event to the log table.
     */
    public function log_activity($activity, $details = '', $user_id = 0, $user_login = '')
    {
        global $wpdb;
        $table_name = self::get_table_name();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name)) !== $table_name) {
            $this->ensure_table_ready();
        }

        $req_uri = isset($_SERVER['REQUEST_URI']) ? substr((string) wp_unslash($_SERVER['REQUEST_URI']), 0, 250) : '';

        $wpdb->insert(
            $table_name,
            array(
                'ip'         => self::get_client_ip(),
                'user_id'    => absint($user_id),
                'user_login' => sanitize_text_field((string) $user_login),
                'activity'   => sanitize_key((string) $activity),
                'details'    => sanitize_text_field((string) $details),
                'url'        => sanitize_text_field($req_uri),
                'created_at' => current_time('Y-m-d H:i:s'),
            ),
            array('%s', '%d', '%s', '%s', '%s', '%s', '%s')
        );
    }

    // =========================================================================
    // 1. AUTHENTICATION, LOCKOUT, DASHBOARD REDIRECT & CUSTOM LOGIN
    // =========================================================================

    /**
     * Check if current IP/subnet is locked out before authentication.
     */
    public function check_login_lockout($user, $username, $password)
    {
        $cfg = $this->get_settings();
        if (empty($cfg['enable_limit_login'])) {
            return $user;
        }

        $ip = self::get_client_ip();
        if ($this->is_ip_allowed($ip) && empty($cfg['ignore_allowed_ip'])) {
            return $user;
        }

        $until = $this->get_ip_lock_until($ip);

        if ($until > time()) {
            $mins = max(1, (int) ceil(($until - time()) / 60));
            return new WP_Error(
                'lx_cerber_locked',
                sprintf(
                    __('Địa chỉ IP của bạn tạm thời bị khóa do đăng nhập sai quá nhiều lần. Vui lòng thử lại sau %d phút.', 'lx-landing'),
                    $mins
                )
            );
        }

        return $user;
    }

    /**
     * Record successful login.
     */
    public function on_login_success($user_login, $user)
    {
        $ip = self::get_client_ip();
        delete_transient('lx_cerber_fail_' . md5($ip));
        $uid = ($user instanceof WP_User) ? (int) $user->ID : 0;
        $this->log_activity('login_ok', __('Đăng nhập thành công', 'lx-landing'), $uid, $user_login);
    }

    /**
     * Record failed login and trigger IP/subnet lockout if threshold exceeded.
     */
    public function on_login_failed($username, $error = null)
    {
        $cfg = $this->get_settings();
        $ip  = self::get_client_ip();

        $this->log_activity(
            'login_failed',
            sprintf(__('Đăng nhập thất bại (tài khoản: %s)', 'lx-landing'), sanitize_text_field((string) $username)),
            0,
            (string) $username
        );

        if (empty($cfg['enable_limit_login'])) {
            return;
        }

        if ($this->is_ip_allowed($ip) && empty($cfg['ignore_allowed_ip'])) {
            return;
        }

        $max_attempts = max(1, (int) $cfg['attempts']);
        $period_secs  = max(1, (int) $cfg['period']) * 60;
        $lock_secs    = max(1, (int) $cfg['lockout']) * 60;

        $fail_key = 'lx_cerber_fail_' . md5($ip);
        $fails    = (int) get_transient($fail_key) + 1;
        set_transient($fail_key, $fails, $period_secs);

        if ($fails >= $max_attempts) {
            $this->lock_ip(
                $ip,
                $lock_secs,
                sprintf(__('Đã khóa IP %s trong %d phút (vượt quá %d lần sai)', 'lx-landing'), $ip, (int) $cfg['lockout'], $max_attempts),
                (string) $username
            );
        }
    }

    /**
     * Record logout.
     */
    public function on_logout($user_id)
    {
        $user  = $user_id ? get_userdata($user_id) : null;
        $login = $user ? $user->user_login : '';
        $this->log_activity('logout', __('Đăng xuất khỏi hệ thống', 'lx-landing'), (int) $user_id, $login);
    }

    /**
     * Record password reset.
     */
    public function on_password_reset($user, $new_pass)
    {
        if ($user instanceof WP_User) {
            if (in_array('administrator', (array) $user->roles, true)) {
                $ok = self::is_strong_password((string) $new_pass, $user->user_login);
                update_user_meta($user->ID, '_lx_strong_pw_verified', $ok ? '1' : '0');
            }
            $this->log_activity('password_reset', __('Đặt lại mật khẩu thành công', 'lx-landing'), (int) $user->ID, $user->user_login);
        }
    }

    /**
     * Validate whether a password meets maximum-strength policy (12+ chars, upper, lower, digit, symbol, not matching username).
     *
     * @param string $password Plaintext password.
     * @param string $username Username to disallow inside password.
     * @return string Empty string if valid, otherwise Vietnamese error reason.
     */
    public static function validate_strong_password($password, $username = '')
    {
        $pw = (string) $password;
        if (mb_strlen($pw) < 12) {
            return __('Mật khẩu Quản trị viên phải dài tối thiểu 12 ký tự.', 'lx-landing');
        }
        if (!preg_match('/[A-Z]/', $pw) || !preg_match('/[a-z]/', $pw) || !preg_match('/[0-9]/', $pw) || !preg_match('/[^a-zA-Z0-9]/', $pw)) {
            return __('Mật khẩu Quản trị viên phải bao gồm đầy đủ: chữ HOA, chữ thường, chữ số và ký tự đặc biệt (ví dụ @, #, $, !, ...).', 'lx-landing');
        }
        if ($username !== '' && stripos($pw, $username) !== false) {
            return __('Mật khẩu Quản trị viên không được chứa tên đăng nhập.', 'lx-landing');
        }
        $weak_tokens = array('123456', '12345678', 'password', 'qwerty', 'admin123', 'letmein');
        foreach ($weak_tokens as $wt) {
            if (stripos($pw, $wt) !== false) {
                return __('Mật khẩu chứa chuỗi dễ đoán. Vui lòng chọn mật khẩu mạnh hơn.', 'lx-landing');
            }
        }
        return '';
    }

    /**
     * Boolean wrapper for strong password validation.
     */
    public static function is_strong_password($password, $username = '')
    {
        return self::validate_strong_password($password, $username) === '';
    }

    /**
     * Track whether an administrator logging in currently uses a maximum-strength password.
     */
    public function track_admin_password_strength_on_login($user, $password)
    {
        if ($user instanceof WP_User && !is_wp_error($user) && in_array('administrator', (array) $user->roles, true)) {
            if (wp_check_password((string) $password, $user->user_pass, $user->ID)) {
                $ok = self::is_strong_password((string) $password, $user->user_login);
                update_user_meta($user->ID, '_lx_strong_pw_verified', $ok ? '1' : '0');
            }
        }
        return $user;
    }

    /**
     * Enforce strong password when creating or updating any Administrator account in WP Admin.
     */
    public function enforce_admin_strong_password_profile($errors, $update, $user)
    {
        $role = isset($user->role) ? (string) $user->role : '';
        $is_admin_role = ($role === 'administrator');

        if (!$is_admin_role && $update && !empty($user->ID)) {
            $existing = get_userdata((int) $user->ID);
            if ($existing && in_array('administrator', (array) $existing->roles, true) && $role === '') {
                $is_admin_role = true;
            }
        }

        if (!$is_admin_role) {
            return;
        }

        $pass1 = isset($_POST['pass1']) ? (string) wp_unslash($_POST['pass1']) : '';
        if ($pass1 === '' && !$update && isset($user->user_pass)) {
            $pass1 = (string) $user->user_pass;
        }

        if ($pass1 !== '') {
            $username = isset($user->user_login) ? (string) $user->user_login : '';
            $err      = self::validate_strong_password($pass1, $username);
            if ($err !== '') {
                $errors->add('lx_weak_admin_password', '<strong>' . __('Lỗi bảo mật', 'lx-landing') . ':</strong> ' . $err);
            }
        }
    }

    /**
     * Enforce strong password when an Administrator resets password via wp-login.php.
     */
    public function enforce_admin_strong_password_reset($errors, $user)
    {
        if (!($user instanceof WP_User) || !in_array('administrator', (array) $user->roles, true)) {
            return;
        }

        $pass1 = isset($_POST['pass1']) ? (string) wp_unslash($_POST['pass1']) : '';
        if ($pass1 !== '') {
            $err = self::validate_strong_password($pass1, $user->user_login);
            if ($err !== '') {
                $errors->add('lx_weak_admin_password', '<strong>' . __('Lỗi bảo mật', 'lx-landing') . ':</strong> ' . $err);
            }
        }
    }

    /**
     * Mark verified flag when an administrator saves a validated password.
     */
    public function mark_admin_strong_password_saved($user_id)
    {
        $user = get_userdata($user_id);
        if (!$user || !in_array('administrator', (array) $user->roles, true)) {
            return;
        }
        $pass1 = isset($_POST['pass1']) ? (string) wp_unslash($_POST['pass1']) : '';
        if ($pass1 !== '' && self::is_strong_password($pass1, $user->user_login)) {
            update_user_meta($user_id, '_lx_strong_pw_verified', '1');
        }
    }

    /**
     * Record user registration.
     */
    public function on_user_register($user_id)
    {
        $user  = get_userdata($user_id);
        $login = $user ? $user->user_login : '';
        $this->log_activity('user_created', __('Tài khoản mới được tạo', 'lx-landing'), (int) $user_id, $login);
    }

    /**
     * Mask detailed login errors when enabled.
     */
    public function filter_login_errors($error)
    {
        $cfg = $this->get_settings();
        if (!empty($cfg['disable_login_errors'])) {
            return __('Thông tin đăng nhập không chính xác.', 'lx-landing');
        }
        return $error;
    }

    /**
     * Mask detailed password reset errors (do not reveal non-existing usernames/emails).
     */
    public function filter_lostpassword_errors($errors, $user_data = null)
    {
        $cfg = $this->get_settings();
        if (empty($cfg['disable_reset_errors']) || !is_wp_error($errors)) {
            return $errors;
        }
        if ($errors->has_errors()) {
            $codes = $errors->get_error_codes();
            if (in_array('invalid_email', $codes, true) || in_array('invalidcombo', $codes, true) || in_array('empty_username', $codes, true)) {
                return new WP_Error('lx_reset_generic', __('Nếu tài khoản tồn tại, email khôi phục mật khẩu đã được gửi.', 'lx-landing'));
            }
        }
        return $errors;
    }

    /**
     * Render the actual theme 404 page safely (identical to any unknown URL, matching WP Cerber).
     */
    private function render_404_and_exit()
    {
        if (function_exists('header_remove')) {
            @header_remove('Link');
        }
        status_header(404);
        nocache_headers();

        // Ensure WooCommerce cart/session is initialized if theme header calls WC()->cart
        if (function_exists('WC') && WC() && WC()->cart === null && function_exists('wc_load_cart')) {
            try {
                wc_load_cart();
            } catch (\Throwable $e) {
                // Ignore cart init error and allow fallback below if needed
            }
        }

        global $wp_query;
        if (isset($wp_query) && is_object($wp_query) && method_exists($wp_query, 'set_404')) {
            $wp_query->set_404();
        }
        remove_action('wp_body_open', 'wp_global_styles_render_svg_filters');

        if (function_exists('get_404_template')) {
            $tpl = get_404_template();
            if ($tpl && file_exists($tpl)) {
                ob_start();
                try {
                    include $tpl;
                    ob_end_flush();
                    exit;
                } catch (\Throwable $e) {
                    if (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                }
            }
        }

        $req_uri = isset($_SERVER['REQUEST_URI']) ? self::esc(wp_unslash($_SERVER['REQUEST_URI'])) : '/';
        header('HTTP/1.0 404 Not Found', true, 404);
        echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>404 Not Found</title></head><body style="font-family:sans-serif;padding:40px;color:#1e293b;"><h1>Not Found</h1><p>The requested URL <code>' . $req_uri . '</code> was not found on this server.</p></body></html>';
        exit;
    }

    /**
     * Block automatic redirect to login when /wp-admin/ is requested by unauthenticated user (WP Cerber noredirect).
     */
    public function filter_dashboard_redirect($location)
    {
        $cfg = $this->get_settings();
        if (empty($cfg['disable_dashboard_redirect']) || is_user_logged_in()) {
            return $location;
        }

        $parts = explode('redirect_to=', (string) $location);
        if (isset($parts[1])) {
            $redirect_to = urldecode(urldecode($parts[1]));
            if (strpos($redirect_to, '/wp-admin/') !== false) {
                $this->log_activity('hardening_blocked', __('Chặn chuyển hướng /wp-admin/ khi chưa đăng nhập', 'lx-landing'));
                $this->render_404_and_exit();
            }
        }

        return $location;
    }

    /**
     * Handle Custom Login URL, wp-login.php blocking, strict IP lockout, and dashboard redirect blocking.
     */
    public function handle_login_and_dashboard_protection()
    {
        $cfg        = $this->get_settings();
        $ip         = self::get_client_ip();
        $is_allowed = $this->is_ip_allowed($ip);
        $req_uri    = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
        $req_path   = trim((string) wp_parse_url($req_uri, PHP_URL_PATH), '/');
        $script     = isset($_SERVER['SCRIPT_NAME']) ? basename((string) $_SERVER['SCRIPT_NAME']) : '';

        // 1. Disable dashboard redirection when /wp-admin/ is requested by an unauthorized visitor
        if (!$is_allowed && !empty($cfg['disable_dashboard_redirect']) && is_admin() && !is_user_logged_in() && !wp_doing_ajax() && $script !== 'admin-post.php') {
            $this->log_activity('hardening_blocked', __('Chặn chuyển hướng /wp-admin/ khi chưa đăng nhập', 'lx-landing'));
            $this->render_404_and_exit();
        }

        // 2. Custom Login URL rewriting
        $slug      = trim(sanitize_title((string) $cfg['custom_login_slug']), '/');
        $home_path = trim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
        $rel_path  = ($home_path !== '' && strpos($req_path, $home_path) === 0)
            ? trim(substr($req_path, strlen($home_path)), '/')
            : $req_path;

        if ($slug !== '') {
            $rewrite_login_url = function ($url) use ($slug) {
                if (strpos((string) $url, 'wp-login.php') !== false) {
                    return str_replace('wp-login.php', $slug, $url);
                }
                return $url;
            };

            add_filter('site_url', $rewrite_login_url, 10, 1);
            add_filter('network_site_url', $rewrite_login_url, 10, 1);
            add_filter('login_url', $rewrite_login_url, 10, 1);
            add_filter('logout_url', $rewrite_login_url, 10, 1);
            add_filter('lostpassword_url', $rewrite_login_url, 10, 1);

            if ($rel_path === $slug) {
                global $error, $interim_login, $action, $user_login, $wpdb, $wp_version;
                require ABSPATH . 'wp-login.php';
                exit;
            }
        }

        // 3. Direct wp-login.php protection (block or strict IP lockout when custom login slug is configured)
        if (!$is_allowed && $script === 'wp-login.php' && $slug !== '' && $rel_path !== $slug) {
            $action_param = isset($_GET['action']) ? sanitize_key(wp_unslash($_GET['action'])) : '';
            $is_logout_cb = ($action_param === 'logout' || isset($_GET['loggedout']));

            if (!empty($cfg['strict_wplogin_block']) && !is_user_logged_in() && !$is_logout_cb) {
                $lock_secs = max(1, (int) $cfg['lockout']) * 60;
                $this->lock_ip(
                    $ip,
                    $lock_secs,
                    sprintf(__('Khóa IP ngay lập tức do truy cập wp-login.php (%s)', 'lx-landing'), $ip)
                );
                status_header(403);
                exit('Access to wp-login.php is strictly prohibited.');
            }

            if ($cfg['wplogin_mode'] === 'block' && !is_user_logged_in() && $action_param === '') {
                $this->log_activity('hardening_blocked', __('Chặn truy cập trực tiếp wp-login.php', 'lx-landing'));
                $this->render_404_and_exit();
            }
        }
    }

    // =========================================================================
    // 2. HARDENING & REST API
    // =========================================================================

    /**
     * Apply hardening hooks.
     */
    public function apply_hardening_hooks()
    {
        $cfg = $this->get_settings();

        if (!empty($cfg['disable_php_errors']) && !is_admin()) {
            @ini_set('display_errors', '0');
        }

        if (!empty($cfg['disable_xmlrpc'])) {
            add_filter('xmlrpc_enabled', '__return_false');
            add_filter('xmlrpc_methods', function ($methods) {
                unset($methods['pingback.ping'], $methods['pingback.extensions.getPingbacks']);
                return $methods;
            });
            add_filter('wp_headers', function ($headers) {
                unset($headers['X-Pingback']);
                return $headers;
            });
            if (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST) {
                $this->log_activity('hardening_blocked', __('Chặn yêu cầu XML-RPC', 'lx-landing'));
                status_header(403);
                exit('XML-RPC is disabled.');
            }
        }

        if (!empty($cfg['disable_feeds'])) {
            foreach (array('do_feed', 'do_feed_rdf', 'do_feed_rss', 'do_feed_rss2', 'do_feed_atom') as $feed_hook) {
                add_action($feed_hook, function () {
                    wp_die(__('RSS Feed đã bị tắt bởi quản trị viên.', 'lx-landing'), '', array('response' => 403));
                }, 1);
            }
        }

        remove_action('wp_head', 'wp_generator');
        add_filter('the_generator', '__return_empty_string');
    }

    /**
     * Check if current user has any role in allowed list.
     */
    private static function user_has_any_role($allowed_roles)
    {
        if (!is_user_logged_in() || empty($allowed_roles) || !is_array($allowed_roles)) {
            return false;
        }
        $user = wp_get_current_user();
        return !empty(array_intersect((array) $user->roles, $allowed_roles));
    }

    /**
     * Early check on init for unauthenticated /wp/v2/users REST enumeration
     * (ensures logging & blocking even before other plugins exit).
     */
    public function early_block_unauth_rest_users()
    {
        $cfg = $this->get_settings();
        if (empty($cfg['block_rest_users']) || is_user_logged_in() || $this->is_ip_allowed(self::get_client_ip())) {
            return;
        }

        $req_uri    = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
        $rest_route = isset($_GET['rest_route']) ? (string) wp_unslash($_GET['rest_route']) : '';

        if (strpos($req_uri, '/wp/v2/users') !== false || strpos($rest_route, '/wp/v2/users') !== false) {
            $this->log_activity('hardening_blocked', __('Chặn dò tìm user qua REST API (/wp/v2/users)', 'lx-landing'));
            status_header(401);
            header('Content-Type: application/json; charset=UTF-8');
            echo wp_json_encode(array(
                'code'    => 'rest_user_cannot_view',
                'message' => __('Không có quyền truy cập danh sách người dùng.', 'lx-landing'),
                'data'    => array('status' => 401),
            ));
            exit;
        }
    }

    /**
     * Enforce REST API access rules (User enumeration + Disable REST API with namespace whitelist).
     */
    public function filter_rest_api_access($access)
    {
        $cfg = $this->get_settings();
        if ($this->is_ip_allowed(self::get_client_ip())) {
            return $access;
        }
        $req_uri    = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
        $rest_route = isset($_GET['rest_route']) ? (string) wp_unslash($_GET['rest_route']) : '';
        $target     = $rest_route !== '' ? $rest_route : $req_uri;

        // 1. Stop user enumeration via /wp/v2/users
        if (!empty($cfg['block_rest_users']) && strpos($target, '/wp/v2/users') !== false) {
            if (!self::user_has_any_role((array) $cfg['rest_user_roles'])) {
                $this->log_activity('hardening_blocked', __('Chặn dò tìm user qua REST API', 'lx-landing'));
                return new WP_Error('rest_user_cannot_view', __('Không có quyền truy cập danh sách người dùng.', 'lx-landing'), array('status' => 401));
            }
        }

        // 2. Disable REST API except allowed users/roles/namespaces
        if (!empty($cfg['disable_rest_api'])) {
            if (!empty($cfg['rest_allow_logged_in']) && is_user_logged_in()) {
                return $access;
            }
            if (self::user_has_any_role((array) $cfg['rest_allowed_roles'])) {
                return $access;
            }

            $allowed_ns = array_filter(array_map('trim', preg_split('/[\r\n]+/', (string) $cfg['rest_allowed_namespaces'])));
            $prefix     = '/' . trim(rest_get_url_prefix(), '/') . '/';
            foreach ($allowed_ns as $ns) {
                $ns = trim($ns, '/');
                if ($ns !== '' && (strpos($req_uri, $prefix . $ns) !== false || strpos($rest_route, '/' . $ns) !== false)) {
                    return $access;
                }
            }

            $this->log_activity('hardening_blocked', __('Chặn truy cập REST API trái phép', 'lx-landing'));
            return new WP_Error('rest_disabled', __('REST API đã bị hạn chế truy cập.', 'lx-landing'), array('status' => 401));
        }

        return $access;
    }

    /**
     * Block ?author=N scan and /author/{username} pages.
     */
    public function block_author_enumeration_and_pages()
    {
        $cfg = $this->get_settings();
        if (is_admin() || is_user_logged_in() || $this->is_ip_allowed(self::get_client_ip())) {
            return;
        }

        if (!empty($cfg['block_author_scan']) && isset($_GET['author']) && is_numeric($_GET['author'])) {
            $this->log_activity('hardening_blocked', __('Chặn dò tìm tài khoản qua ?author=', 'lx-landing'));
            wp_safe_redirect(home_url('/'), 301);
            exit;
        }

        if (!empty($cfg['block_author_pages']) && is_author()) {
            $this->log_activity('hardening_blocked', __('Chặn truy cập trang tác giả (/author/)', 'lx-landing'));
            wp_safe_redirect(home_url('/'), 301);
            exit;
        }
    }

    /**
     * Remove author_name and author_url from oEmbed responses.
     */
    public function filter_oembed_author($data, $post, $width, $height)
    {
        $cfg = $this->get_settings();
        if (!empty($cfg['disable_oembed_author']) && is_array($data)) {
            unset($data['author_name'], $data['author_url']);
        }
        return $data;
    }

    /**
     * Remove users XML sitemap provider.
     */
    public function filter_user_sitemap($provider, $name)
    {
        $cfg = $this->get_settings();
        if (!empty($cfg['disable_user_sitemap']) && $name === 'users') {
            return false;
        }
        return $provider;
    }

    /**
     * Write/remove .htaccess rules to block PHP execution in uploads folder.
     */
    private function sync_uploads_php_protection($enable)
    {
        $upload_dir = wp_upload_dir();
        if (empty($upload_dir['basedir']) || !is_dir($upload_dir['basedir'])) {
            return;
        }

        $htaccess = trailingslashit($upload_dir['basedir']) . '.htaccess';
        $marker   = "# LX Cerber: Disable PHP in uploads\n<Files *.php>\n    deny from all\n</Files>\n";

        if ($enable) {
            if (!file_exists($htaccess) || strpos((string) @file_get_contents($htaccess), 'LX Cerber: Disable PHP in uploads') === false) {
                @file_put_contents($htaccess, $marker, FILE_APPEND);
            }
        } elseif (file_exists($htaccess)) {
            $content = (string) @file_get_contents($htaccess);
            if (strpos($content, 'LX Cerber: Disable PHP in uploads') !== false) {
                $updated = str_replace($marker, '', $content);
                @file_put_contents($htaccess, $updated);
            }
        }
    }

    /**
     * Protect wp-admin/load-scripts.php and load-styles.php (CVE-2018-6389) via root .htaccess markers.
     */
    private function sync_main_htaccess($enable)
    {
        $htaccess = ABSPATH . '.htaccess';
        if (!file_exists($htaccess) || !is_writable($htaccess)) {
            return;
        }

        if (!function_exists('insert_with_markers')) {
            require_once ABSPATH . 'wp-admin/includes/misc.php';
        }

        if ($enable) {
            $rules = array(
                '<IfModule mod_rewrite.c>',
                'RewriteEngine On',
                'RewriteCond %{REQUEST_URI} ^.*/+wp-admin/+load-(scripts|styles)\.php$ [NC]',
                'RewriteCond %{HTTP_COOKIE} !wordpress_logged_in_ [NC]',
                'RewriteRule ^ - [R=403,L]',
                '</IfModule>',
            );
            @insert_with_markers($htaccess, 'LX Cerber', $rules);
        } else {
            @insert_with_markers($htaccess, 'LX Cerber', array());
        }
    }

    // =========================================================================
    // 3. ANTI-SPAM ENGINE (WP Cerber-style Dynamic Markers + JS Cookies + Honeypot)
    // =========================================================================

    /**
     * Generate or retrieve persistent per-site antibot field & cookie markers (cache-safe).
     *
     * @return array
     */
    private function get_antibot_markers()
    {
        $markers = get_option('lx_cerber_antibot_markers');
        if (is_array($markers) && !empty($markers['fields']) && !empty($markers['cookies'])) {
            return $markers;
        }

        $markers = array(
            'fields'  => array(),
            'cookies' => array(),
        );

        for ($i = 0; $i < 3; $i++) {
            $markers['fields'][]  = array(
                'lx_' . substr(md5(wp_generate_password(12, false) . $i . 'f'), 0, 10),
                substr(md5(wp_generate_password(16, true) . $i . 'v'), 0, 14),
            );
            $markers['cookies'][] = array(
                'lxc_' . substr(md5(wp_generate_password(12, false) . $i . 'c'), 0, 10),
                substr(md5(wp_generate_password(16, true) . $i . 'cv'), 0, 14),
            );
        }

        update_option('lx_cerber_antibot_markers', $markers, true);
        return $markers;
    }

    /**
     * Check whether anti-spam engine should inspect the current request.
     *
     * @return bool
     */
    private function is_antispam_exempt()
    {
        if ((defined('DOING_CRON') && DOING_CRON) || (defined('WP_CLI') && WP_CLI)) {
            return true;
        }

        $cfg = $this->get_settings();
        if (!empty($cfg['antispam_skip_logged_in']) && is_user_logged_in()) {
            return true;
        }

        if ($this->is_ip_allowed(self::get_client_ip())) {
            return true;
        }

        $req_uri = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
        $wl_raw  = !empty($cfg['antispam_whitelist_urls']) ? (string) $cfg['antispam_whitelist_urls'] : '';
        $wl      = array_filter(array_map('trim', preg_split('/[\r\n]+/', $wl_raw)));
        foreach ($wl as $pattern) {
            if ($pattern !== '' && stripos($req_uri, $pattern) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Verify dynamic JS markers, JS cookies, and honeypot on a POST request.
     *
     * @param string $context_label Context label for activity log.
     * @param string $user_login    Optional username.
     * @return bool True if submission is detected as a bot/spam.
     */
    private function is_bot_submission($context_label = '', $user_login = '')
    {
        $cfg = $this->get_settings();
        if (empty($cfg['antispam_honeypot']) || $this->is_antispam_exempt()) {
            return false;
        }

        // 1. Honeypot check
        $hp = isset($_POST['lx_hp_website']) ? trim((string) wp_unslash($_POST['lx_hp_website'])) : '';
        if ($hp !== '') {
            $this->log_activity('spam_blocked', sprintf(__('%s (Bẫy ẩn Honeypot)', 'lx-landing'), $context_label), 0, $user_login);
            return true;
        }

        // 2. Dynamic JS-injected form fields check
        $markers = $this->get_antibot_markers();
        foreach ($markers['fields'] as $pair) {
            if (!isset($_POST[$pair[0]]) || (string) wp_unslash($_POST[$pair[0]]) !== $pair[1]) {
                $this->log_activity('spam_blocked', sprintf(__('%s (Thiếu mã xác thực trình duyệt)', 'lx-landing'), $context_label), 0, $user_login);
                return true;
            }
        }

        // 3. JS-set antibot cookies check
        foreach ($markers['cookies'] as $pair) {
            if (!isset($_COOKIE[$pair[0]]) || (string) wp_unslash($_COOKIE[$pair[0]]) !== $pair[1]) {
                $this->log_activity('spam_blocked', sprintf(__('%s (Thiếu cookie chống bot)', 'lx-landing'), $context_label), 0, $user_login);
                return true;
            }
        }

        return false;
    }

    /**
     * Render hidden honeypot field inside WordPress/WooCommerce forms.
     */
    public function render_honeypot_field()
    {
        $cfg = $this->get_settings();
        if (empty($cfg['antispam_honeypot'])) {
            return;
        }
        echo '<p style="position:absolute;left:-9999px;top:-9999px;height:0;overflow:hidden;" aria-hidden="true">';
        echo '<label for="lx_hp_website">Website</label>';
        echo '<input type="text" name="lx_hp_website" id="lx_hp_website" value="" tabindex="-1" autocomplete="off" />';
        echo '</p>';
    }

    /**
     * Inject WP Cerber-style antibot markers, JS cookies, jQuery.ajaxSetup, and window.fetch guard.
     */
    public function render_antibot_script()
    {
        $cfg = $this->get_settings();
        if (empty($cfg['antispam_honeypot'])) {
            return;
        }
        if (empty($cfg['antispam_registration']) && empty($cfg['antispam_comments']) && empty($cfg['antispam_other_forms'])) {
            return;
        }

        $markers = $this->get_antibot_markers();
        ?>
        <script type="text/javascript">
        (function () {
            var lxMarkers = <?php echo wp_json_encode($markers, JSON_UNESCAPED_UNICODE); ?>;
            var homeHost = <?php echo wp_json_encode((string) wp_parse_url(home_url('/'), PHP_URL_HOST)); ?>;

            function setAntibotCookies() {
                var exp = new Date(Date.now() + 86400000).toUTCString();
                var sec = window.location.protocol === 'https:' ? '; SameSite=Lax; Secure' : '; SameSite=Lax';
                for (var i = 0; i < lxMarkers.cookies.length; i++) {
                    document.cookie = lxMarkers.cookies[i][0] + '=' + encodeURIComponent(lxMarkers.cookies[i][1]) + '; path=/; expires=' + exp + sec;
                }
            }

            function appendHiddenInput(form, name, val) {
                var existing = form.querySelector('input[name="' + name + '"]');
                if (existing) {
                    existing.value = val;
                    return;
                }
                var inp = document.createElement('input');
                inp.type = 'hidden';
                inp.name = name;
                inp.value = val;
                form.appendChild(inp);
            }

            function guardForm(form) {
                if (!form || (form.method && form.method.toLowerCase() === 'get')) {
                    return;
                }
                for (var i = 0; i < lxMarkers.fields.length; i++) {
                    appendHiddenInput(form, lxMarkers.fields[i][0], lxMarkers.fields[i][1]);
                }
                if (!form.querySelector('input[name="lx_hp_website"]')) {
                    var wrap = document.createElement('span');
                    wrap.style.cssText = 'position:absolute;left:-9999px;top:-9999px;height:0;overflow:hidden;';
                    wrap.setAttribute('aria-hidden', 'true');
                    wrap.innerHTML = '<input type="text" name="lx_hp_website" value="" tabindex="-1" autocomplete="off">';
                    form.appendChild(wrap);
                }
            }

            setAntibotCookies();

            document.addEventListener('DOMContentLoaded', function () {
                setAntibotCookies();
                for (var i = 0; i < document.forms.length; i++) {
                    guardForm(document.forms[i]);
                }
            });

            document.addEventListener('submit', function (e) {
                setAntibotCookies();
                if (e.target && e.target.tagName === 'FORM') {
                    guardForm(e.target);
                }
            }, true);

            if (window.jQuery) {
                jQuery.ajaxSetup({
                    beforeSend: function (xhr, settings) {
                        if (!settings || String(settings.type || '').toUpperCase() !== 'POST') {
                            return;
                        }
                        setAntibotCookies();
                        if (typeof FormData !== 'undefined' && settings.data instanceof FormData) {
                            for (var i = 0; i < lxMarkers.fields.length; i++) {
                                if (!settings.data.has(lxMarkers.fields[i][0])) {
                                    settings.data.append(lxMarkers.fields[i][0], lxMarkers.fields[i][1]);
                                }
                            }
                        } else if (typeof settings.data === 'string') {
                            for (var j = 0; j < lxMarkers.fields.length; j++) {
                                if (settings.data.indexOf(lxMarkers.fields[j][0] + '=') === -1) {
                                    settings.data += (settings.data ? '&' : '') + encodeURIComponent(lxMarkers.fields[j][0]) + '=' + encodeURIComponent(lxMarkers.fields[j][1]);
                                }
                            }
                        }
                    }
                });
            }

            if (typeof window.fetch === 'function') {
                var origFetch = window.fetch;
                window.fetch = function (resource, init) {
                    try {
                        var urlStr = typeof resource === 'string' ? resource : (resource && resource.url ? resource.url : '');
                        var method = (init && init.method) ? String(init.method).toUpperCase() : 'GET';
                        var isSameHost = !urlStr || urlStr.indexOf('/') === 0 || urlStr.indexOf(homeHost) !== -1;
                        if (method === 'POST' && isSameHost && init && typeof FormData !== 'undefined' && init.body instanceof FormData) {
                            setAntibotCookies();
                            for (var i = 0; i < lxMarkers.fields.length; i++) {
                                if (!init.body.has(lxMarkers.fields[i][0])) {
                                    init.body.append(lxMarkers.fields[i][0], lxMarkers.fields[i][1]);
                                }
                            }
                        }
                    } catch (err) {}
                    return origFetch.apply(this, arguments);
                };
            }
        })();
        </script>
        <?php
    }

    /**
     * Protect other frontend forms (generic POST & nopriv admin-ajax form submissions).
     */
    public function protect_other_frontend_forms()
    {
        if (!isset($_SERVER['REQUEST_METHOD']) || strtoupper((string) $_SERVER['REQUEST_METHOD']) !== 'POST') {
            return;
        }

        $cfg = $this->get_settings();
        if (empty($cfg['antispam_other_forms']) || empty($cfg['antispam_honeypot']) || $this->is_antispam_exempt()) {
            return;
        }

        $script  = isset($_SERVER['SCRIPT_NAME']) ? basename((string) $_SERVER['SCRIPT_NAME']) : '';
        $req_uri = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';

        if ($script === 'wp-comments-post.php') {
            if (!empty($cfg['antispam_comments']) && !current_user_can('moderate_comments') && $this->is_bot_submission(__('Chặn bình luận spam', 'lx-landing'))) {
                wp_die(__('Yêu cầu bình luận bị từ chối bởi bộ lọc chống spam.', 'lx-landing'), '', array('response' => 403));
            }
            return;
        }

        // Skip WP login & REST API (CF7 handles via wpcf7_spam)
        if ($script === 'wp-login.php' || strpos($req_uri, '/wp-json/') !== false) {
            return;
        }

        if (wp_doing_ajax()) {
            $ajax_action = isset($_POST['action']) ? sanitize_key(wp_unslash($_POST['action'])) : '';
            $guarded_ajax = array('lx_submit_dynamic_form', 'lx_chatbot_submit_lead');
            if (!in_array($ajax_action, $guarded_ajax, true)) {
                return;
            }
            if ($this->is_bot_submission(__('Chặn spam biểu mẫu AJAX', 'lx-landing'))) {
                wp_send_json_error(array('message' => __('Yêu cầu bị từ chối bởi hệ thống chống spam.', 'lx-landing')), 403);
            }
            return;
        }

        // Standard non-admin POST form submissions (e.g. admin-post.php contact form or custom frontend forms)
        if (!is_admin() || ($script === 'admin-post.php' && isset($_POST['action']) && strpos((string) $_POST['action'], 'lx_') === 0)) {
            // Skip WooCommerce cart/checkout/account actions so storefront checkout never breaks
            if (isset($_POST['wc-ajax']) || isset($_POST['woocommerce-process-checkout-nonce']) || isset($_POST['add-to-cart']) || isset($_POST['woocommerce-login-nonce']) || isset($_POST['woocommerce-register-nonce'])) {
                return;
            }
            if ($this->is_bot_submission(__('Chặn spam biểu mẫu trên trang', 'lx-landing'))) {
                wp_die(__('Yêu cầu bị từ chối bởi hệ thống chống spam.', 'lx-landing'), '', array('response' => 403));
            }
        }
    }

    /**
     * Early block spam bots hitting wp-comments-post.php before WP validates post/fields.
     */
    public function check_pre_comment_antispam($comment_post_id)
    {
        $cfg = $this->get_settings();
        if (empty($cfg['antispam_comments']) || is_admin() || current_user_can('moderate_comments')) {
            return;
        }

        if ($this->is_bot_submission(__('Chặn bình luận spam', 'lx-landing'))) {
            wp_die(__('Yêu cầu bình luận bị từ chối bởi bộ lọc chống spam.', 'lx-landing'), '', array('response' => 403));
        }
    }

    /**
     * Validate comment anti-spam.
     */
    public function check_comment_antispam($commentdata)
    {
        $cfg = $this->get_settings();
        if (empty($cfg['antispam_comments']) || is_admin() || current_user_can('moderate_comments')) {
            return $commentdata;
        }

        if ($this->is_bot_submission(__('Chặn bình luận spam', 'lx-landing'))) {
            wp_die(__('Yêu cầu bình luận bị từ chối bởi bộ lọc chống spam.', 'lx-landing'), '', array('response' => 403));
        }

        return $commentdata;
    }

    /**
     * Validate registration anti-spam (WordPress & WooCommerce).
     */
    public function check_registration_antispam($errors, $sanitized_user_login, $user_email)
    {
        $cfg = $this->get_settings();
        if (empty($cfg['antispam_registration'])) {
            return $errors;
        }

        if ($this->is_bot_submission(__('Chặn đăng ký spam', 'lx-landing'), (string) $sanitized_user_login)) {
            $errors->add('lx_spam_blocked', __('<strong>Lỗi</strong>: Đăng ký bị từ chối bởi hệ thống chống spam.', 'lx-landing'));
        }

        return $errors;
    }

    /**
     * Validate Contact Form 7 submissions when "Protect other forms" is enabled.
     */
    public function check_cf7_antispam($spam, $submission)
    {
        if ($spam) {
            return $spam;
        }
        $cfg = $this->get_settings();
        if (empty($cfg['antispam_other_forms'])) {
            return $spam;
        }

        if ($this->is_bot_submission(__('Chặn spam Contact Form 7', 'lx-landing'))) {
            return true;
        }

        return $spam;
    }

    // =========================================================================
    // 4. ADMIN UI (ACTIVITY, SESSIONS, SETTINGS)
    // =========================================================================

    /**
     * Register LX Cerber submenu under LX Kit Pro.
     */
    public function register_admin_menu()
    {
        add_submenu_page(
            'lx-kit-pro',
            __('LX Cerber — Bảo mật & Giám sát', 'lx-landing'),
            __('LX Cerber', 'lx-landing'),
            'manage_options',
            'lx-cerber',
            array($this, 'render_admin_page')
        );
    }

    /**
     * Render main LX Cerber page with 3 tabs.
     */
    public function render_admin_page()
    {
        if (!current_user_can('manage_options')) {
            wp_die(__('Bạn không có quyền truy cập trang này.', 'lx-landing'));
        }

        $tab      = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'activity';
        $base_url = admin_url('admin.php?page=lx-cerber');
        $tabs     = array(
            'activity'  => __('Nhật ký hoạt động', 'lx-landing'),
            'sessions'  => __('Phiên đăng nhập', 'lx-landing'),
            'settings'  => __('Cài đặt bảo mật', 'lx-landing'),
            'recaptcha' => __('reCAPTCHA v2', 'lx-landing'),
            'hardening' => __('Bảo mật website', 'lx-landing'),
            'scan'      => __('Quét bảo mật', 'lx-landing'),
        );
        if (!isset($tabs[$tab])) {
            $tab = 'activity';
        }
        $tab_icons = array(
            'activity'  => 'dashicons-visibility',
            'sessions'  => 'dashicons-groups',
            'settings'  => 'dashicons-admin-generic',
            'recaptcha' => 'dashicons-yes-alt',
            'hardening' => 'dashicons-lock',
            'scan'      => 'dashicons-search',
        );
        ?>
        <style id="lx-cerber-admin-css">
            .lx-cerber-wrap { max-width: 1380px; }
            .lx-cerber-head { display:flex; align-items:center; gap:12px; margin: 10px 0 14px; }
            .lx-cerber-head-icon { width:38px; height:38px; border-radius:10px; background:linear-gradient(135deg,#0f766e,#0284c7); color:#fff; display:inline-flex; align-items:center; justify-content:center; box-shadow:0 4px 10px rgba(2,132,199,0.22); }
            .lx-cerber-head-icon .dashicons { font-size:20px; width:20px; height:20px; }
            .lx-cerber-head h1 { margin:0; padding:0; font-size:22px; font-weight:700; color:#0f172a; }
            .lx-cerber-tabs { display:flex; gap:6px; border-bottom:2px solid #e2e8f0; margin-bottom:16px; }
            .lx-cerber-tabs a { display:inline-flex; align-items:center; gap:6px; padding:10px 16px; text-decoration:none; color:#475569; font-weight:600; font-size:13px; border-radius:8px 8px 0 0; border:1px solid transparent; border-bottom:none; margin-bottom:-2px; background:#f8fafc; transition:all .15s ease; }
            .lx-cerber-tabs a:hover { color:#0f172a; background:#f1f5f9; }
            .lx-cerber-tabs a.is-active { background:#fff; color:#0284c7; border-color:#e2e8f0; border-bottom:2px solid #fff; }
            .lx-cerber-tabs a .dashicons { font-size:16px; width:16px; height:16px; }
            .lx-cerber-quick-pills { display:flex; flex-wrap:wrap; gap:6px; margin-bottom:12px; }
            .lx-cerber-qpill { display:inline-flex; align-items:center; gap:5px; padding:5px 11px; border-radius:6px; font-size:12px; font-weight:600; text-decoration:none; background:#fff; border:1px solid #cbd5e1; color:#334155; transition:all .15s ease; }
            .lx-cerber-qpill:hover { border-color:#0284c7; color:#0284c7; }
            .lx-cerber-qpill.is-active { background:#0284c7; border-color:#0284c7; color:#fff; }
            .lx-cerber-table { border-radius:8px; overflow:hidden; border:1px solid #e2e8f0 !important; box-shadow:0 1px 3px rgba(15,23,42,0.04); }
            .lx-cerber-table thead th { background:#f8fafc !important; font-weight:700 !important; color:#334155 !important; border-bottom:1px solid #e2e8f0 !important; }
            .lx-cerber-table tbody tr:hover { background:#f8fafc !important; }
            .lx-cerber-ip-chip { display:inline-flex; align-items:center; gap:5px; text-decoration:none; }
            .lx-cerber-ip-chip code { background:#f1f5f9; border:1px solid #cbd5e1; color:#0f172a; padding:2px 7px; border-radius:5px; font-weight:600; font-size:12px; }
            .lx-cerber-ip-chip:hover code { background:#e0f2fe; border-color:#38bdf8; color:#0369a1; }
            .lx-cerber-whois-tag { font-size:10px; font-weight:700; color:#0284c7; background:#e0f2fe; padding:2px 5px; border-radius:4px; text-decoration:none; }
            .lx-cerber-event-cell { border-left:4px solid var(--ev-color, #64748b); padding-left:10px; display:flex; flex-direction:column; gap:3px; }
            .lx-cerber-ev-top { display:flex; align-items:center; gap:6px; flex-wrap:wrap; }
            .lx-cerber-ev-badge { display:inline-flex; align-items:center; padding:2px 8px; border-radius:5px; font-size:11px; font-weight:700; white-space:nowrap; background:var(--ev-bg, #f1f5f9); color:var(--ev-color, #334155); border:1px solid var(--ev-border, #e2e8f0); }
            .lx-cerber-ev-tag { display:inline-block; padding:1px 6px; border-radius:4px; font-size:11px; font-weight:600; background:#f1f5f9; color:#475569; white-space:nowrap; }
            .lx-cerber-ev-url { font-size:11px; color:#64748b; word-break:break-all; font-family:monospace; }
            .lx-cerber-subtab-host .wrap,
            .lx-cerber-subtab-host .lx_scan_wrap { margin: 0 !important; max-width: 100% !important; }
            .lx-cerber-subtab-host .lx-page-title { display: none; }
        </style>
        <div class="wrap lx-cerber-wrap">
            <div class="lx-cerber-head">
                <span class="lx-cerber-head-icon"><span class="dashicons dashicons-shield-alt"></span></span>
                <h1><?php echo self::esc(__('LX Cerber — Bảo mật & Giám sát hệ thống', 'lx-landing')); ?></h1>
            </div>

            <nav class="lx-cerber-tabs">
                <?php foreach ($tabs as $slug => $label) : ?>
                    <a href="<?php echo self::esc(add_query_arg('tab', $slug, $base_url)); ?>" class="<?php echo $tab === $slug ? 'is-active' : ''; ?>">
                        <span class="dashicons <?php echo self::esc($tab_icons[$slug] ?? 'dashicons-admin-generic'); ?>"></span>
                        <span><?php echo self::esc($label); ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div>
                <?php
                if ($tab === 'sessions') {
                    $this->render_sessions_tab();
                } elseif ($tab === 'settings') {
                    $this->render_settings_tab();
                } elseif ($tab === 'recaptcha') {
                    $this->render_recaptcha_tab();
                } elseif ($tab === 'hardening') {
                    echo '<div class="lx-cerber-subtab-host">';
                    if (function_exists('lx_render_security_page')) {
                        lx_render_security_page();
                    }
                    echo '</div>';
                } elseif ($tab === 'scan') {
                    echo '<div class="lx-cerber-subtab-host">';
                    if (function_exists('lx_security_scan_admin_page_render')) {
                        lx_security_scan_admin_page_render();
                    }
                    echo '</div>';
                } else {
                    $this->render_activity_tab();
                }
                if ($tab === 'activity' || $tab === 'sessions') {
                    $this->render_ip_whois_modal();
                }
                ?>
            </div>
        </div>
        <?php
    }

    /**
     * Tab 1: Activity Log with date_format and WHOIS link.
     */
    private function render_activity_tab()
    {
        global $wpdb;
        $cfg        = $this->get_settings();
        $date_fmt   = !empty($cfg['date_format']) ? $cfg['date_format'] : 'd/m/Y H:i:s';
        $show_whois = !empty($cfg['show_ip_whois']);
        $table_name = self::get_table_name();
        $base_url   = admin_url('admin.php?page=lx-cerber&tab=activity');

        $event_filter = isset($_GET['event']) ? sanitize_key(wp_unslash($_GET['event'])) : '';
        $search       = isset($_GET['s']) ? trim((string) wp_unslash($_GET['s'])) : '';
        $paged        = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
        $per_page     = 30;
        $offset       = ($paged - 1) * $per_page;

        $where  = array('1=1');
        $params = array();
        if ($event_filter !== '') {
            $where[]  = 'activity = %s';
            $params[] = $event_filter;
        }
        if ($search !== '') {
            $like     = '%' . $wpdb->esc_like($search) . '%';
            $where[]  = '(ip LIKE %s OR user_login LIKE %s OR details LIKE %s)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $where_sql = implode(' AND ', $where);
        $count_sql = "SELECT COUNT(*) FROM {$table_name} WHERE {$where_sql}";
        $rows_sql  = "SELECT * FROM {$table_name} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";

        $total_items = empty($params)
            ? (int) $wpdb->get_var($count_sql)
            : (int) $wpdb->get_var($wpdb->prepare($count_sql, $params));

        $rows_params = array_merge($params, array($per_page, $offset));
        $rows        = $wpdb->get_results($wpdb->prepare($rows_sql, $rows_params));

        $event_labels = array(
            'login_ok'          => array(__('Đăng nhập', 'lx-landing'), '#15803d', '#dcfce7', '#86efac', __('Thành công', 'lx-landing')),
            'login_failed'      => array(__('Sai mật khẩu', 'lx-landing'), '#b45309', '#fef3c7', '#fcd34d', __('Cảnh báo', 'lx-landing')),
            'lockout'           => array(__('Khóa IP', 'lx-landing'), '#b91c1c', '#fee2e2', '#fca5a5', __('Đã chặn', 'lx-landing')),
            'spam_blocked'      => array(__('Chặn Spam', 'lx-landing'), '#7e22ce', '#f3e8ff', '#d8b4fe', __('Đã chặn', 'lx-landing')),
            'hardening_blocked' => array(__('Từ chối truy cập', 'lx-landing'), '#dc2626', '#fee2e2', '#fca5a5', __('Đã chặn', 'lx-landing')),
            'logout'            => array(__('Đăng xuất', 'lx-landing'), '#475569', '#f1f5f9', '#cbd5e1', ''),
            'password_reset'    => array(__('Đổi mật khẩu', 'lx-landing'), '#0f766e', '#ccfbf1', '#5eead4', ''),
            'user_created'      => array(__('Tạo tài khoản', 'lx-landing'), '#1d4ed8', '#dbeafe', '#93c5fd', ''),
        );

        $clear_url = wp_nonce_url(
            admin_url('admin-post.php?action=lx_cerber_activity_action&do=clear'),
            'lx_cerber_activity_nonce'
        );
        $total_pages = max(1, (int) ceil($total_items / $per_page));
        ?>
        <div class="lx-cerber-quick-pills">
            <a href="<?php echo self::esc($base_url); ?>" class="lx-cerber-qpill <?php echo $event_filter === '' ? 'is-active' : ''; ?>"><?php echo self::esc(__('Tất cả', 'lx-landing')); ?></a>
            <?php foreach (array('login_ok', 'login_failed', 'lockout', 'hardening_blocked', 'spam_blocked') as $qkey) : ?>
                <a href="<?php echo self::esc(add_query_arg('event', $qkey, $base_url)); ?>" class="lx-cerber-qpill <?php echo $event_filter === $qkey ? 'is-active' : ''; ?>">
                    <span style="width:8px;height:8px;border-radius:50%;background:<?php echo self::esc($event_labels[$qkey][1]); ?>;display:inline-block;"></span>
                    <?php echo self::esc($event_labels[$qkey][0]); ?>
                </a>
            <?php endforeach; ?>
        </div>

        <div style="display:flex;flex-wrap:wrap;gap:10px;justify-content:space-between;align-items:center;margin-bottom:12px;">
            <form method="get" action="<?php echo self::esc(admin_url('admin.php')); ?>" style="display:flex;gap:8px;align-items:center;">
                <input type="hidden" name="page" value="lx-cerber">
                <input type="hidden" name="tab" value="activity">
                <select name="event">
                    <option value=""><?php echo self::esc(__('Tất cả sự kiện', 'lx-landing')); ?></option>
                    <?php foreach ($event_labels as $ek => $ev) : ?>
                        <option value="<?php echo self::esc($ek); ?>" <?php selected($event_filter, $ek); ?>><?php echo self::esc($ev[0]); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="search" name="s" value="<?php echo self::esc($search); ?>" placeholder="<?php echo self::esc(__('Tìm IP, user, mô tả...', 'lx-landing')); ?>">
                <button type="submit" class="button button-primary"><?php echo self::esc(__('Lọc', 'lx-landing')); ?></button>
            </form>

            <a href="<?php echo esc_url($clear_url); ?>" class="button" onclick="return confirm('Xóa toàn bộ nhật ký hoạt động?');"><?php echo self::esc(__('Dọn sạch nhật ký', 'lx-landing')); ?></a>
        </div>

        <table class="wp-list-table widefat fixed striped lx-cerber-table">
            <thead>
                <tr>
                    <th style="width:155px;"><?php echo self::esc(__('Thời gian', 'lx-landing')); ?></th>
                    <th style="width:170px;"><?php echo self::esc(__('Địa chỉ IP', 'lx-landing')); ?></th>
                    <th style="width:270px;"><?php echo self::esc(__('Sự kiện', 'lx-landing')); ?></th>
                    <th style="width:130px;"><?php echo self::esc(__('Tài khoản', 'lx-landing')); ?></th>
                    <th><?php echo self::esc(__('Chi tiết', 'lx-landing')); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)) : ?>
                    <tr><td colspan="5"><?php echo self::esc(__('Chưa có hoạt động nào được ghi nhận.', 'lx-landing')); ?></td></tr>
                <?php else : ?>
                    <?php foreach ($rows as $r) :
                        $meta = isset($event_labels[$r->activity]) ? $event_labels[$r->activity] : array($r->activity, '#475569', '#f1f5f9', '#cbd5e1', '');
                        $ts   = strtotime((string) $r->created_at);
                        $time_str = $ts ? date_i18n($date_fmt, $ts) : $r->created_at;
                        ?>
                        <tr>
                            <td style="color:#475569;font-size:12px;"><?php echo self::esc($time_str); ?></td>
                            <td>
                                <a href="#" class="lx-cerber-ip-lookup lx-cerber-ip-chip" data-ip="<?php echo self::esc($r->ip); ?>" title="<?php echo self::esc(__('Nhấn để xem thông tin chi tiết IP', 'lx-landing')); ?>">
                                    <code><?php echo self::esc($r->ip); ?></code>
                                </a>
                                <?php if ($show_whois && $r->ip && $r->ip !== '127.0.0.1' && $r->ip !== '::1') : ?>
                                    <a href="#" class="lx-cerber-ip-lookup lx-cerber-whois-tag" data-ip="<?php echo self::esc($r->ip); ?>">WHOIS</a>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="lx-cerber-event-cell" style="--ev-color:<?php echo self::esc($meta[1]); ?>;--ev-bg:<?php echo self::esc($meta[2]); ?>;--ev-border:<?php echo self::esc($meta[3]); ?>;">
                                    <div class="lx-cerber-ev-top">
                                        <span class="lx-cerber-ev-badge"><?php echo self::esc($meta[0]); ?></span>
                                        <?php if (!empty($meta[4])) : ?>
                                            <span class="lx-cerber-ev-tag"><?php echo self::esc($meta[4]); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($r->url)) : ?>
                                        <span class="lx-cerber-ev-url"><?php echo self::esc($r->url); ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td><?php echo $r->user_login ? '<strong>' . self::esc($r->user_login) . '</strong>' : '<span style="color:#94a3b8;">—</span>'; ?></td>
                            <td style="color:#1e293b;"><?php echo self::esc($r->details); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <?php if ($total_pages > 1) :
            $page_base = add_query_arg(
                array_filter(array('event' => $event_filter, 's' => $search), function ($v) { return $v !== ''; }),
                $base_url
            );
            ?>
            <div class="tablenav bottom">
                <div class="tablenav-pages">
                    <span class="displaying-num"><?php echo $total_items; ?> <?php echo self::esc(__('mục', 'lx-landing')); ?></span>
                    <?php if ($paged > 1) : ?>
                        <a class="button" href="<?php echo self::esc(add_query_arg('paged', $paged - 1, $page_base)); ?>">&lsaquo;</a>
                    <?php endif; ?>
                    <span style="margin:0 8px;"><?php echo $paged; ?> / <?php echo $total_pages; ?></span>
                    <?php if ($paged < $total_pages) : ?>
                        <a class="button" href="<?php echo self::esc(add_query_arg('paged', $paged + 1, $page_base)); ?>">&rsaquo;</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        <?php
    }

    /**
     * Render shared inline IP WHOIS modal & JS for Activity and Sessions tabs.
     */
    private function render_ip_whois_modal()
    {
        ?>

        <!-- Modal xem chi tiết IP trực tiếp -->
        <div id="lx-cerber-ip-modal" style="display:none;position:fixed;inset:0;z-index:100000;background:rgba(0,0,0,0.55);align-items:center;justify-content:center;">
            <div style="background:#fff;border-radius:10px;width:92%;max-width:520px;box-shadow:0 20px 40px rgba(0,0,0,0.25);overflow:hidden;">
                <div style="display:flex;justify-content:space-between;align-items:center;padding:14px 18px;background:#f8fafc;border-bottom:1px solid #e2e8f0;">
                    <strong style="font-size:15px;"><?php echo self::esc(__('Thông tin địa chỉ IP:', 'lx-landing')); ?> <code id="lx-cerber-ip-title"></code></strong>
                    <button type="button" id="lx-cerber-ip-close" style="background:none;border:none;font-size:22px;cursor:pointer;color:#64748b;line-height:1;">&times;</button>
                </div>
                <div id="lx-cerber-ip-body" style="padding:18px;font-size:13px;line-height:1.6;"></div>
            </div>
        </div>
        <script type="text/javascript">
        jQuery(function ($) {
            var whoisNonce = <?php echo wp_json_encode(wp_create_nonce('lx_cerber_whois_nonce')); ?>;

            function closeIpModal() {
                $('#lx-cerber-ip-modal').fadeOut(150);
            }

            $('#lx-cerber-ip-close').on('click', closeIpModal);
            $('#lx-cerber-ip-modal').on('click', function (e) {
                if (e.target === this) closeIpModal();
            });

            $(document).on('click', '.lx-cerber-ip-lookup', function (e) {
                e.preventDefault();
                var ip = $(this).data('ip');
                if (!ip) return;

                $('#lx-cerber-ip-title').text(ip);
                $('#lx-cerber-ip-body').html('<p style="color:#64748b;margin:0;"><?php echo esc_js(__('Đang tra cứu thông tin IP...', 'lx-landing')); ?></p>');
                $('#lx-cerber-ip-modal').css('display', 'flex').hide().fadeIn(150);

                $.post(ajaxurl, {
                    action: 'lx_cerber_ip_whois',
                    nonce: whoisNonce,
                    ip: ip
                }, function (res) {
                    if (res && res.success && res.data) {
                        var d = res.data;
                        var html = '<table class="widefat striped" style="border:1px solid #e2e8f0;"><tbody>';
                        html += '<tr><th style="width:140px;">IP</th><td><code>' + $('<div/>').text(d.ip).html() + '</code></td></tr>';
                        html += '<tr><th>Hostname</th><td>' + $('<div/>').text(d.hostname || '—').html() + '</td></tr>';
                        html += '<tr><th>Quốc gia</th><td>' + $('<div/>').text(d.country || '—').html() + '</td></tr>';
                        html += '<tr><th>Khu vực / Thành phố</th><td>' + $('<div/>').text(d.location || '—').html() + '</td></tr>';
                        html += '<tr><th>Nhà mạng (ISP)</th><td>' + $('<div/>').text(d.isp || '—').html() + '</td></tr>';
                        html += '<tr><th>Tổ chức / ASN</th><td>' + $('<div/>').text(d.org || '—').html() + '</td></tr>';
                        html += '</tbody></table>';
                        if (d.externalUrl) {
                            html += '<p style="margin:12px 0 0;text-align:right;"><a href="' + d.externalUrl + '" target="_blank" rel="noopener" class="button button-small">Xem hồ sơ WHOIS đầy đủ &rarr;</a></p>';
                        }
                        $('#lx-cerber-ip-body').html(html);
                    } else {
                        var msg = (res && res.data && res.data.message) ? res.data.message : 'Không thể tra cứu thông tin IP.';
                        $('#lx-cerber-ip-body').html('<p style="color:#dc2626;margin:0;">' + $('<div/>').text(msg).html() + '</p>');
                    }
                }).fail(function () {
                    $('#lx-cerber-ip-body').html('<p style="color:#dc2626;margin:0;">Lỗi kết nối máy chủ khi tra cứu IP.</p>');
                });
            });
        });
        </script>
        <?php
    }

    /**
     * Tab 2: Active Sessions.
     */
    private function render_sessions_tab()
    {
        $cfg      = $this->get_settings();
        $date_fmt = !empty($cfg['date_format']) ? $cfg['date_format'] : 'd/m/Y H:i:s';
        $users    = get_users(array(
            'meta_key'     => 'session_tokens',
            'meta_compare' => 'EXISTS',
            'fields'       => 'all',
        ));

        $sessions = array();
        $now      = time();
        foreach ($users as $u) {
            $tokens = get_user_meta($u->ID, 'session_tokens', true);
            if (!is_array($tokens)) {
                continue;
            }
            foreach ($tokens as $verifier => $data) {
                $exp = isset($data['expiration']) ? (int) $data['expiration'] : 0;
                if ($exp > 0 && $exp < $now) {
                    continue;
                }
                $sessions[] = array(
                    'user'       => $u,
                    'verifier'   => $verifier,
                    'ip'         => isset($data['ip']) ? (string) $data['ip'] : '',
                    'ua'         => isset($data['ua']) ? (string) $data['ua'] : '',
                    'login'      => isset($data['login']) ? (int) $data['login'] : 0,
                    'expiration' => $exp,
                );
            }
        }

        usort($sessions, function ($a, $b) {
            return $b['login'] <=> $a['login'];
        });
        ?>
        <p style="color:#475569;margin-top:0;">
            <?php echo self::esc(sprintf(__('Hiện có %d phiên đăng nhập đang hoạt động.', 'lx-landing'), count($sessions))); ?>
        </p>

        <table class="wp-list-table widefat fixed striped lx-cerber-table">
            <thead>
                <tr>
                    <th style="width:190px;"><?php echo self::esc(__('Người dùng', 'lx-landing')); ?></th>
                    <th style="width:120px;"><?php echo self::esc(__('Vai trò', 'lx-landing')); ?></th>
                    <th style="width:130px;"><?php echo self::esc(__('Địa chỉ IP', 'lx-landing')); ?></th>
                    <th><?php echo self::esc(__('Thiết bị / Trình duyệt', 'lx-landing')); ?></th>
                    <th style="width:155px;"><?php echo self::esc(__('Đăng nhập lúc', 'lx-landing')); ?></th>
                    <th style="width:155px;"><?php echo self::esc(__('Hết hạn', 'lx-landing')); ?></th>
                    <th style="width:120px;"><?php echo self::esc(__('Thao tác', 'lx-landing')); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($sessions)) : ?>
                    <tr><td colspan="7"><?php echo self::esc(__('Không có phiên đăng nhập nào.', 'lx-landing')); ?></td></tr>
                <?php else : ?>
                    <?php foreach ($sessions as $s) :
                        $u          = $s['user'];
                        $roles      = !empty($u->roles) ? implode(', ', $u->roles) : '—';
                        $revoke_url = wp_nonce_url(
                            add_query_arg(
                                array(
                                    'action'   => 'lx_cerber_session_action',
                                    'uid'      => (int) $u->ID,
                                    'verifier' => $s['verifier'],
                                ),
                                admin_url('admin-post.php')
                            ),
                            'lx_cerber_session_' . $u->ID
                        );
                        ?>
                        <tr>
                            <td>
                                <strong><?php echo self::esc($u->display_name); ?></strong><br>
                                <small style="color:#64748b;"><?php echo self::esc($u->user_login); ?> (<?php echo self::esc($u->user_email); ?>)</small>
                            </td>
                            <td><?php echo self::esc($roles); ?></td>
                            <td>
                                <?php if (!empty($s['ip'])) : ?>
                                    <a href="#" class="lx-cerber-ip-lookup" data-ip="<?php echo self::esc($s['ip']); ?>" style="text-decoration:none;font-weight:600;" title="<?php echo self::esc(__('Nhấn để xem thông tin chi tiết IP', 'lx-landing')); ?>">
                                        <code><?php echo self::esc($s['ip']); ?></code>
                                    </a>
                                    <?php if (!empty($cfg['show_ip_whois']) && $s['ip'] !== '127.0.0.1' && $s['ip'] !== '::1') : ?>
                                        <a href="#" class="lx-cerber-ip-lookup" data-ip="<?php echo self::esc($s['ip']); ?>" style="font-size:11px;margin-left:4px;">WHOIS</a>
                                    <?php endif; ?>
                                <?php else : ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td><small><?php echo self::esc($s['ua'] ?: '—'); ?></small></td>
                            <td><?php echo $s['login'] ? self::esc(wp_date($date_fmt, $s['login'])) : '—'; ?></td>
                            <td><?php echo $s['expiration'] ? self::esc(wp_date($date_fmt, $s['expiration'])) : '—'; ?></td>
                            <td>
                                <a href="<?php echo esc_url($revoke_url); ?>" class="button button-small" style="color:#dc2626;border-color:#fca5a5;" onclick="return confirm('Buộc đăng xuất phiên này?');">
                                    <?php echo self::esc(__('Đăng xuất', 'lx-landing')); ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
        <?php
    }

    /**
     * Tab 3: Combined Security Settings (Main + REST API + Hardening + Anti-Spam).
     */
    private function render_settings_tab()
    {
        $cfg        = $this->get_settings();
        $locked_ips = get_option('lx_cerber_locked_ips', array());
        if (!is_array($locked_ips)) {
            $locked_ips = array();
        }
        $now = time();
        foreach ($locked_ips as $ip => $until) {
            if ((int) $until <= $now) {
                unset($locked_ips[$ip]);
            }
        }
        $all_roles = function_exists('get_editable_roles') ? get_editable_roles() : array();
        ?>
        <?php if (isset($_GET['saved']) && $_GET['saved'] === '1') : ?>
            <div class="notice notice-success is-dismissible"><p><?php echo self::esc(__('Đã lưu cài đặt LX Cerber.', 'lx-landing')); ?></p></div>
        <?php endif; ?>
        <?php if (isset($_GET['applied']) && $_GET['applied'] === '1') : ?>
            <div class="notice notice-success is-dismissible"><p><?php echo self::esc(__('Đã áp dụng bộ cấu hình bảo mật chuẩn cho LX Cerber.', 'lx-landing')); ?></p></div>
        <?php endif; ?>

        <?php
        $apply_preset_url = wp_nonce_url(
            admin_url('admin-post.php?action=lx_cerber_apply_preset'),
            'lx_cerber_apply_preset_nonce'
        );
        ?>
        <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:14px 18px;margin-bottom:18px;max-width:960px;display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;box-sizing:border-box;">
            <div>
                <strong style="color:#166534;font-size:14px;"><?php echo self::esc(__('Thiết lập nhanh cấu hình bảo mật chuẩn', 'lx-landing')); ?></strong>
                <div style="color:#475569;font-size:13px;margin-top:2px;">
                    <?php echo self::esc(__('Tự động bật đầy đủ các quy tắc giới hạn đăng nhập, chặn REST API/nhân bản user, gia cố WordPress và chống spam.', 'lx-landing')); ?>
                </div>
            </div>
            <a href="<?php echo esc_url($apply_preset_url); ?>" class="button button-primary" style="background:#16a34a;border-color:#15803d;font-weight:600;" onclick="return confirm('Áp dụng ngay bộ cấu hình bảo mật chuẩn?');">
                <?php echo self::esc(__('Áp dụng bảo mật', 'lx-landing')); ?>
            </a>
        </div>

        <?php if (!empty($locked_ips)) : ?>
            <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:14px 18px;margin-bottom:18px;">
                <h3 style="margin-top:0;color:#b91c1c;"><?php echo self::esc(__('Danh sách IP đang bị khóa', 'lx-landing')); ?></h3>
                <ul style="margin:0;padding-left:18px;">
                    <?php foreach ($locked_ips as $ip => $until) :
                        $unlock_url = wp_nonce_url(
                            admin_url('admin-post.php?action=lx_cerber_unlock_ip&ip=' . urlencode($ip)),
                            'lx_cerber_unlock_' . $ip
                        );
                        ?>
                        <li style="margin-bottom:6px;">
                            <code><?php echo self::esc($ip); ?></code> — <?php echo self::esc(sprintf(__('Hết khóa lúc %s', 'lx-landing'), wp_date('H:i:s d/m/Y', (int) $until))); ?>
                            <a href="<?php echo esc_url($unlock_url); ?>" class="button button-small" style="margin-left:8px;"><?php echo self::esc(__('Mở khóa ngay', 'lx-landing')); ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="<?php echo self::esc(admin_url('admin-post.php')); ?>" style="max-width:960px;">
            <input type="hidden" name="action" value="lx_cerber_save_settings">
            <?php wp_nonce_field('lx_cerber_save_settings_nonce', 'lx_cerber_nonce'); ?>

            <!-- 1. CÀI ĐẶT CHÍNH -->
            <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:20px;margin-bottom:18px;">
                <h2 style="margin-top:0;border-bottom:1px solid #f1f5f9;padding-bottom:10px;"><?php echo self::esc(__('1. Cài đặt chính & Đăng nhập', 'lx-landing')); ?></h2>
                <table class="form-table">
                    <tr>
                        <th><?php echo self::esc(__('Giới hạn đăng nhập sai', 'lx-landing')); ?></th>
                        <td>
                            <label><input type="checkbox" name="cfg[enable_limit_login]" value="1" <?php checked(!empty($cfg['enable_limit_login'])); ?>> <?php echo self::esc(__('Tự động khóa IP khi đăng nhập sai liên tiếp', 'lx-landing')); ?></label>
                        </td>
                    </tr>
                    <tr>
                        <th><?php echo self::esc(__('Ngưỡng khóa IP', 'lx-landing')); ?></th>
                        <td>
                            <?php echo self::esc(__('Sai tối đa', 'lx-landing')); ?>
                            <input type="number" name="cfg[attempts]" value="<?php echo (int) $cfg['attempts']; ?>" min="1" max="50" style="width:70px;">
                            <?php echo self::esc(__('lần trong', 'lx-landing')); ?>
                            <input type="number" name="cfg[period]" value="<?php echo (int) $cfg['period']; ?>" min="1" max="1440" style="width:70px;">
                            <?php echo self::esc(__('phút. Khóa trong', 'lx-landing')); ?>
                            <input type="number" name="cfg[lockout]" value="<?php echo (int) $cfg['lockout']; ?>" min="1" max="10080" style="width:70px;">
                            <?php echo self::esc(__('phút.', 'lx-landing')); ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php echo self::esc(__('Khóa nâng cao', 'lx-landing')); ?></th>
                        <td style="display:flex;flex-direction:column;gap:8px;">
                            <label><input type="checkbox" name="cfg[block_subnet]" value="1" <?php checked(!empty($cfg['block_subnet'])); ?>> <?php echo self::esc(__('Khóa toàn bộ dải IP (Class C) của kẻ tấn công', 'lx-landing')); ?></label>
                            <label><input type="checkbox" name="cfg[ignore_allowed_ip]" value="1" <?php checked(!empty($cfg['ignore_allowed_ip'])); ?>> <?php echo self::esc(__('Áp dụng giới hạn đăng nhập cho cả các IP trong danh sách cho phép', 'lx-landing')); ?></label>
                            <div style="margin-top:4px;">
                                <small style="color:#64748b;display:block;margin-bottom:4px;"><?php echo self::esc(__('Danh sách IP tin cậy (mỗi IP 1 dòng):', 'lx-landing')); ?></small>
                                <textarea name="cfg[allowed_ips]" rows="3" placeholder="127.0.0.1" style="width:100%;max-width:340px;font-family:monospace;"><?php echo self::esc($cfg['allowed_ips']); ?></textarea>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th><?php echo self::esc(__('Đường dẫn đăng nhập riêng', 'lx-landing')); ?></th>
                        <td>
                            <code><?php echo self::esc(home_url('/')); ?></code><input type="text" name="cfg[custom_login_slug]" value="<?php echo self::esc($cfg['custom_login_slug']); ?>" placeholder="admin" style="width:180px;">
                            <p class="description"><?php echo self::esc(__('Để trống nếu giữ nguyên đường dẫn wp-login.php mặc định.', 'lx-landing')); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><?php echo self::esc(__('Bảo vệ wp-login.php & /wp-admin/', 'lx-landing')); ?></th>
                        <td style="display:flex;flex-direction:column;gap:8px;">
                            <div>
                                <select name="cfg[wplogin_mode]">
                                    <option value="allow" <?php selected($cfg['wplogin_mode'], 'allow'); ?>><?php echo self::esc(__('Cho phép truy cập wp-login.php bình thường', 'lx-landing')); ?></option>
                                    <option value="block" <?php selected($cfg['wplogin_mode'], 'block'); ?>><?php echo self::esc(__('Chặn truy cập trực tiếp vào wp-login.php', 'lx-landing')); ?></option>
                                </select>
                            </div>
                            <label><input type="checkbox" name="cfg[strict_wplogin_block]" value="1" <?php checked(!empty($cfg['strict_wplogin_block'])); ?>> <?php echo self::esc(__('Khóa IP ngay lập tức khi có bất kỳ truy cập nào tới wp-login.php', 'lx-landing')); ?></label>
                            <label><input type="checkbox" name="cfg[disable_dashboard_redirect]" value="1" <?php checked(!empty($cfg['disable_dashboard_redirect'])); ?>> <?php echo self::esc(__('Tắt tự động chuyển hướng về trang đăng nhập khi chưa đăng nhập mà vào /wp-admin/', 'lx-landing')); ?></label>
                        </td>
                    </tr>
                    <tr>
                        <th><?php echo self::esc(__('Ẩn thông báo lỗi mặc định', 'lx-landing')); ?></th>
                        <td style="display:flex;flex-direction:column;gap:8px;">
                            <label><input type="checkbox" name="cfg[disable_login_errors]" value="1" <?php checked(!empty($cfg['disable_login_errors'])); ?>> <?php echo self::esc(__('Không tiết lộ tên đăng nhập hoặc email tồn tại khi đăng nhập sai', 'lx-landing')); ?></label>
                            <label><input type="checkbox" name="cfg[disable_reset_errors]" value="1" <?php checked(!empty($cfg['disable_reset_errors'])); ?>> <?php echo self::esc(__('Không tiết lộ tên đăng nhập hoặc email tồn tại khi quên mật khẩu', 'lx-landing')); ?></label>
                        </td>
                    </tr>
                    <tr>
                        <th><?php echo self::esc(__('Hiển thị & Nhật ký', 'lx-landing')); ?></th>
                        <td>
                            <label><input type="checkbox" name="cfg[show_ip_whois]" value="1" <?php checked(!empty($cfg['show_ip_whois'])); ?>> <?php echo self::esc(__('Hiển thị liên kết tra cứu thông tin IP (WHOIS) khi xem nhật ký', 'lx-landing')); ?></label>
                            <p class="description"><?php echo self::esc(__('Mặc định định dạng ngày giờ d/m/Y H:i:s và tự động lưu nhật ký trong 60 ngày.', 'lx-landing')); ?></p>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- 2. QUYỀN TRUY CẬP REST API -->
            <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:20px;margin-bottom:18px;">
                <h2 style="margin-top:0;border-bottom:1px solid #f1f5f9;padding-bottom:10px;"><?php echo self::esc(__('2. Quyền truy cập WordPress REST API', 'lx-landing')); ?></h2>
                <table class="form-table">
                    <tr>
                        <th><?php echo self::esc(__('Chặn dò tìm tài khoản', 'lx-landing')); ?></th>
                        <td>
                            <label><input type="checkbox" name="cfg[block_rest_users]" value="1" <?php checked(!empty($cfg['block_rest_users'])); ?>> <?php echo self::esc(__('Chặn truy cập dữ liệu người dùng qua REST API (/wp/v2/users)', 'lx-landing')); ?></label>
                            <div style="margin-top:8px;">
                                <small style="color:#64748b;display:block;margin-bottom:4px;"><?php echo self::esc(__('Chỉ cho phép các vai trò sau truy cập dữ liệu người dùng qua REST API:', 'lx-landing')); ?></small>
                                <?php foreach ($all_roles as $rkey => $rdata) : ?>
                                    <label style="margin-right:12px;">
                                        <input type="checkbox" name="cfg[rest_user_roles][]" value="<?php echo self::esc($rkey); ?>" <?php checked(in_array($rkey, (array) $cfg['rest_user_roles'], true)); ?>>
                                        <?php echo self::esc($rdata['name']); ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th><?php echo self::esc(__('Vô hiệu hóa REST API', 'lx-landing')); ?></th>
                        <td>
                            <label><input type="checkbox" name="cfg[disable_rest_api]" value="1" <?php checked(!empty($cfg['disable_rest_api'])); ?>> <?php echo self::esc(__('Chặn toàn bộ WordPress REST API ngoại trừ các ngoại lệ bên dưới', 'lx-landing')); ?></label>
                            <div style="margin-top:8px;">
                                <label><input type="checkbox" name="cfg[rest_allow_logged_in]" value="1" <?php checked(!empty($cfg['rest_allow_logged_in'])); ?>> <?php echo self::esc(__('Cho phép người dùng đã đăng nhập sử dụng REST API', 'lx-landing')); ?></label>
                            </div>
                            <div style="margin-top:8px;">
                                <small style="color:#64748b;display:block;margin-bottom:4px;"><?php echo self::esc(__('Cho phép các vai trò sau sử dụng REST API:', 'lx-landing')); ?></small>
                                <?php foreach ($all_roles as $rkey => $rdata) : ?>
                                    <label style="margin-right:12px;">
                                        <input type="checkbox" name="cfg[rest_allowed_roles][]" value="<?php echo self::esc($rkey); ?>" <?php checked(in_array($rkey, (array) $cfg['rest_allowed_roles'], true)); ?>>
                                        <?php echo self::esc($rdata['name']); ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <div style="margin-top:10px;">
                                <small style="color:#64748b;display:block;margin-bottom:4px;"><?php echo self::esc(__('Cho phép các đường dẫn REST API sau hoạt động (mỗi dòng 1 tên):', 'lx-landing')); ?></small>
                                <textarea name="cfg[rest_allowed_namespaces]" rows="4" style="width:100%;max-width:420px;font-family:monospace;"><?php echo self::esc($cfg['rest_allowed_namespaces']); ?></textarea>
                            </div>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- 3. GIA CỐ BẢO MẬT WORDPRESS -->
            <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:20px;margin-bottom:18px;">
                <h2 style="margin-top:0;border-bottom:1px solid #f1f5f9;padding-bottom:10px;"><?php echo self::esc(__('3. Gia cố bảo mật WordPress', 'lx-landing')); ?></h2>
                <table class="form-table">
                    <tr>
                        <th><?php echo self::esc(__('Chặn quét & Gia cố hệ thống', 'lx-landing')); ?></th>
                        <td style="display:flex;flex-direction:column;gap:8px;">
                            <label><input type="checkbox" name="cfg[block_author_scan]" value="1" <?php checked(!empty($cfg['block_author_scan'])); ?>> <?php echo self::esc(__('Chặn dò tìm tài khoản qua đường dẫn /?author=n', 'lx-landing')); ?></label>
                            <label><input type="checkbox" name="cfg[disable_oembed_author]" value="1" <?php checked(!empty($cfg['disable_oembed_author'])); ?>> <?php echo self::esc(__('Ngăn lộ tên đăng nhập qua dữ liệu nhúng oEmbed', 'lx-landing')); ?></label>
                            <label><input type="checkbox" name="cfg[disable_user_sitemap]" value="1" <?php checked(!empty($cfg['disable_user_sitemap'])); ?>> <?php echo self::esc(__('Ngăn lộ tên đăng nhập qua sơ đồ trang XML của người dùng', 'lx-landing')); ?></label>
                            <label><input type="checkbox" name="cfg[block_author_pages]" value="1" <?php checked(!empty($cfg['block_author_pages'])); ?>> <?php echo self::esc(__('Chặn truy cập trang tác giả theo tên đăng nhập (/author/ten-dang-nhap)', 'lx-landing')); ?></label>
                            <label><input type="checkbox" name="cfg[protect_admin_scripts]" value="1" <?php checked(!empty($cfg['protect_admin_scripts'])); ?>> <?php echo self::esc(__('Bảo vệ script quản trị (hạn chế truy cập trái phép load-scripts.php / load-styles.php)', 'lx-landing')); ?></label>
                            <label><input type="checkbox" name="cfg[disable_php_uploads]" value="1" <?php checked(!empty($cfg['disable_php_uploads'])); ?>> <?php echo self::esc(__('Chặn thực thi file PHP bên trong thư mục hình ảnh / uploads', 'lx-landing')); ?></label>
                            <label><input type="checkbox" name="cfg[disable_php_errors]" value="1" <?php checked(!empty($cfg['disable_php_errors'])); ?>> <?php echo self::esc(__('Ẩn toàn bộ thông báo lỗi PHP ngoài trang chủ', 'lx-landing')); ?></label>
                            <label><input type="checkbox" name="cfg[disable_xmlrpc]" value="1" <?php checked(!empty($cfg['disable_xmlrpc'])); ?>> <?php echo self::esc(__('Vô hiệu hóa hoàn toàn XML-RPC (bao gồm Pingback và Trackback)', 'lx-landing')); ?></label>
                            <label><input type="checkbox" name="cfg[disable_feeds]" value="1" <?php checked(!empty($cfg['disable_feeds'])); ?>> <?php echo self::esc(__('Tắt các nguồn cấp dữ liệu RSS, Atom và RDF Feed', 'lx-landing')); ?></label>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- 4. CHỐNG SPAM TỰ ĐỘNG -->
            <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:20px;margin-bottom:18px;">
                <h2 style="margin-top:0;border-bottom:1px solid #f1f5f9;padding-bottom:10px;"><?php echo self::esc(__('4. Bộ lọc chống Spam tự động', 'lx-landing')); ?></h2>
                <table class="form-table">
                    <tr>
                        <th><?php echo self::esc(__('Bảo vệ biểu mẫu khỏi Bot', 'lx-landing')); ?></th>
                        <td style="display:flex;flex-direction:column;gap:8px;">
                            <label><input type="checkbox" name="cfg[antispam_honeypot]" value="1" <?php checked(!empty($cfg['antispam_honeypot'])); ?>> <?php echo self::esc(__('Bật cơ chế phát hiện bot đa lớp (mã xác thực JS động, cookie trình duyệt & bẫy ẩn)', 'lx-landing')); ?></label>
                            <label><input type="checkbox" name="cfg[antispam_registration]" value="1" <?php checked(!empty($cfg['antispam_registration'])); ?>> <?php echo self::esc(__('Bảo vệ biểu mẫu đăng ký tài khoản', 'lx-landing')); ?></label>
                            <label><input type="checkbox" name="cfg[antispam_comments]" value="1" <?php checked(!empty($cfg['antispam_comments'])); ?>> <?php echo self::esc(__('Bảo vệ biểu mẫu bình luận bài viết', 'lx-landing')); ?></label>
                            <label><input type="checkbox" name="cfg[antispam_other_forms]" value="1" <?php checked(!empty($cfg['antispam_other_forms'])); ?>> <?php echo self::esc(__('Bảo vệ Contact Form 7 và các biểu mẫu khác trên website', 'lx-landing')); ?></label>
                            <label><input type="checkbox" name="cfg[antispam_skip_logged_in]" value="1" <?php checked(!empty($cfg['antispam_skip_logged_in'])); ?>> <?php echo self::esc(__('Không áp dụng lọc spam đối với người dùng đã đăng nhập (Bỏ tích để chặn spam cả người dùng đã đăng nhập)', 'lx-landing')); ?></label>
                            <div style="margin-top:6px;">
                                <small style="color:#64748b;display:block;margin-bottom:4px;"><?php echo self::esc(__('Đường dẫn ngoại lệ không lọc spam (mỗi dòng 1 chuỗi):', 'lx-landing')); ?></small>
                                <textarea name="cfg[antispam_whitelist_urls]" rows="3" style="width:100%;max-width:420px;font-family:monospace;"><?php echo self::esc($cfg['antispam_whitelist_urls']); ?></textarea>
                            </div>
                        </td>
                    </tr>
                </table>
            </div>

            <p>
                <button type="submit" class="button button-primary button-large"><?php echo self::esc(__('Lưu tất cả cài đặt LX Cerber', 'lx-landing')); ?></button>
            </p>
        </form>
        <?php
    }

    /**
     * Save settings handler.
     */
    public function handle_save_settings()
    {
        if (!current_user_can('manage_options') || empty($_POST['lx_cerber_nonce']) || !wp_verify_nonce(wp_unslash($_POST['lx_cerber_nonce']), 'lx_cerber_save_settings_nonce')) {
            wp_die(__('Yêu cầu không hợp lệ.', 'lx-landing'));
        }

        $current = $this->get_settings();
        $raw     = isset($_POST['cfg']) && is_array($_POST['cfg']) ? wp_unslash($_POST['cfg']) : array();
        $new = array(
            'enable_limit_login'         => !empty($raw['enable_limit_login']) ? 1 : 0,
            'attempts'                   => max(1, (int) ($raw['attempts'] ?? 5)),
            'period'                     => max(1, (int) ($raw['period'] ?? 30)),
            'lockout'                    => max(1, (int) ($raw['lockout'] ?? 60)),
            'block_subnet'               => !empty($raw['block_subnet']) ? 1 : 0,
            'ignore_allowed_ip'          => !empty($raw['ignore_allowed_ip']) ? 1 : 0,
            'allowed_ips'                => isset($raw['allowed_ips']) ? sanitize_textarea_field($raw['allowed_ips']) : '',
            'custom_login_slug'          => isset($raw['custom_login_slug']) ? trim(sanitize_title($raw['custom_login_slug']), '/') : '',
            'wplogin_mode'               => (isset($raw['wplogin_mode']) && $raw['wplogin_mode'] === 'block') ? 'block' : 'allow',
            'strict_wplogin_block'       => !empty($raw['strict_wplogin_block']) ? 1 : 0,
            'disable_dashboard_redirect' => !empty($raw['disable_dashboard_redirect']) ? 1 : 0,
            'disable_login_errors'       => !empty($raw['disable_login_errors']) ? 1 : 0,
            'disable_reset_errors'       => !empty($raw['disable_reset_errors']) ? 1 : 0,
            'show_ip_whois'              => !empty($raw['show_ip_whois']) ? 1 : 0,
            'date_format'                => 'd/m/Y H:i:s',
            'keeplog'                    => 60,
            'block_rest_users'           => !empty($raw['block_rest_users']) ? 1 : 0,
            'rest_user_roles'            => isset($raw['rest_user_roles']) && is_array($raw['rest_user_roles']) ? array_map('sanitize_key', $raw['rest_user_roles']) : array(),
            'disable_rest_api'           => !empty($raw['disable_rest_api']) ? 1 : 0,
            'rest_allow_logged_in'       => !empty($raw['rest_allow_logged_in']) ? 1 : 0,
            'rest_allowed_roles'         => isset($raw['rest_allowed_roles']) && is_array($raw['rest_allowed_roles']) ? array_map('sanitize_key', $raw['rest_allowed_roles']) : array(),
            'rest_allowed_namespaces'    => isset($raw['rest_allowed_namespaces']) ? sanitize_textarea_field($raw['rest_allowed_namespaces']) : '',
            'block_author_scan'          => !empty($raw['block_author_scan']) ? 1 : 0,
            'disable_oembed_author'      => !empty($raw['disable_oembed_author']) ? 1 : 0,
            'disable_user_sitemap'       => !empty($raw['disable_user_sitemap']) ? 1 : 0,
            'block_author_pages'         => !empty($raw['block_author_pages']) ? 1 : 0,
            'protect_admin_scripts'      => !empty($raw['protect_admin_scripts']) ? 1 : 0,
            'disable_php_uploads'        => !empty($raw['disable_php_uploads']) ? 1 : 0,
            'disable_php_errors'         => !empty($raw['disable_php_errors']) ? 1 : 0,
            'disable_xmlrpc'             => !empty($raw['disable_xmlrpc']) ? 1 : 0,
            'disable_feeds'              => !empty($raw['disable_feeds']) ? 1 : 0,
            'antispam_honeypot'          => !empty($raw['antispam_honeypot']) ? 1 : 0,
            'antispam_registration'      => !empty($raw['antispam_registration']) ? 1 : 0,
            'antispam_comments'          => !empty($raw['antispam_comments']) ? 1 : 0,
            'antispam_other_forms'       => !empty($raw['antispam_other_forms']) ? 1 : 0,
            'antispam_skip_logged_in'    => !empty($raw['antispam_skip_logged_in']) ? 1 : 0,
            'antispam_whitelist_urls'    => isset($raw['antispam_whitelist_urls']) ? sanitize_textarea_field($raw['antispam_whitelist_urls']) : '',
            'recaptcha_enable'           => 1,
            'recaptcha_site_key'         => (string) ($current['recaptcha_site_key'] ?? ''),
            'recaptcha_secret_key'       => (string) ($current['recaptcha_secret_key'] ?? ''),
            'recaptcha_login'            => !empty($current['recaptcha_login']) ? 1 : 0,
            'recaptcha_register'         => !empty($current['recaptcha_register']) ? 1 : 0,
            'recaptcha_comments'         => !empty($current['recaptcha_comments']) ? 1 : 0,
            'recaptcha_cf7'              => !empty($current['recaptcha_cf7']) ? 1 : 0,
            'recaptcha_checkout'         => !empty($current['recaptcha_checkout']) ? 1 : 0,
            'recaptcha_skip_logged_in'   => !empty($current['recaptcha_skip_logged_in']) ? 1 : 0,
        );

        update_option(self::OPTION_KEY, $new, false);
        $this->sync_uploads_php_protection(!empty($new['disable_php_uploads']));
        $this->sync_main_htaccess(!empty($new['protect_admin_scripts']));

        wp_safe_redirect(admin_url('admin.php?page=lx-cerber&tab=settings&saved=1'));
        exit;
    }

    /**
     * One-click apply recommended security preset matching user's standard configuration.
     */
    public function handle_apply_preset()
    {
        if (!current_user_can('manage_options') || empty($_GET['_wpnonce']) || !wp_verify_nonce(wp_unslash($_GET['_wpnonce']), 'lx_cerber_apply_preset_nonce')) {
            wp_die(__('Yêu cầu không hợp lệ.', 'lx-landing'));
        }

        $current    = $this->get_settings();
        $login_slug = 'admin';

        $preset = array(
            'enable_limit_login'         => 1,
            'attempts'                   => 5,
            'period'                     => 30,
            'lockout'                    => 60,
            'block_subnet'               => 1,
            'ignore_allowed_ip'          => 1,
            'allowed_ips'                => !empty($current['allowed_ips']) ? $current['allowed_ips'] : '',
            'custom_login_slug'          => $login_slug,
            'wplogin_mode'               => 'block',
            'strict_wplogin_block'       => 1,
            'disable_dashboard_redirect' => 1,
            'disable_login_errors'       => 1,
            'disable_reset_errors'       => 1,
            'show_ip_whois'              => 1,
            'date_format'                => 'd/m/Y H:i:s',
            'keeplog'                    => 60,
            'block_rest_users'           => 1,
            'rest_user_roles'            => array('administrator'),
            'disable_rest_api'           => 1,
            'rest_allow_logged_in'       => 1,
            'rest_allowed_roles'         => array('administrator'),
            'rest_allowed_namespaces'    => "oembed\nwp-site-health\ncontact-form-7\nsepay-gateway",
            'block_author_scan'          => 1,
            'disable_oembed_author'      => 1,
            'disable_user_sitemap'       => 1,
            'block_author_pages'         => 1,
            'protect_admin_scripts'      => 1,
            'disable_php_uploads'        => 1,
            'disable_php_errors'         => 1,
            'disable_xmlrpc'             => 1,
            'disable_feeds'              => 1,
            'antispam_honeypot'          => 1,
            'antispam_registration'      => 1,
            'antispam_comments'          => 1,
            'antispam_other_forms'       => 1,
            'antispam_skip_logged_in'    => 0,
            'antispam_whitelist_urls'    => !empty($current['antispam_whitelist_urls']) ? $current['antispam_whitelist_urls'] : "/wc-api/\n/sepay\nwebhook",
            'recaptcha_enable'           => 1,
            'recaptcha_site_key'         => (string) ($current['recaptcha_site_key'] ?? ''),
            'recaptcha_secret_key'       => (string) ($current['recaptcha_secret_key'] ?? ''),
            'recaptcha_login'            => !empty($current['recaptcha_login']) ? 1 : 0,
            'recaptcha_register'         => !empty($current['recaptcha_register']) ? 1 : 0,
            'recaptcha_comments'         => !empty($current['recaptcha_comments']) ? 1 : 0,
            'recaptcha_cf7'              => !empty($current['recaptcha_cf7']) ? 1 : 0,
            'recaptcha_checkout'         => !empty($current['recaptcha_checkout']) ? 1 : 0,
            'recaptcha_skip_logged_in'   => !empty($current['recaptcha_skip_logged_in']) ? 1 : 0,
        );

        update_option(self::OPTION_KEY, $preset, false);
        $this->sync_uploads_php_protection(true);
        $this->sync_main_htaccess(true);

        wp_safe_redirect(admin_url('admin.php?page=lx-cerber&tab=settings&applied=1'));
        exit;
    }

    /**
     * Terminate a user session from the Sessions tab.
     */
    public function handle_session_action()
    {
        $uid      = isset($_GET['uid']) ? absint($_GET['uid']) : 0;
        $verifier = isset($_GET['verifier']) ? sanitize_text_field(wp_unslash($_GET['verifier'])) : '';

        if (!current_user_can('manage_options') || !$uid || $verifier === '' || empty($_GET['_wpnonce']) || !wp_verify_nonce(wp_unslash($_GET['_wpnonce']), 'lx_cerber_session_' . $uid)) {
            wp_die(__('Yêu cầu không hợp lệ.', 'lx-landing'));
        }

        if (class_exists('WP_Session_Tokens')) {
            $manager = WP_Session_Tokens::get_instance($uid);
            $manager->destroy($verifier);
        }

        wp_safe_redirect(admin_url('admin.php?page=lx-cerber&tab=sessions'));
        exit;
    }

    /**
     * Clear activity log handler.
     */
    public function handle_activity_action()
    {
        if (!current_user_can('manage_options') || empty($_GET['_wpnonce']) || !wp_verify_nonce(wp_unslash($_GET['_wpnonce']), 'lx_cerber_activity_nonce')) {
            wp_die(__('Yêu cầu không hợp lệ.', 'lx-landing'));
        }

        $do = isset($_GET['do']) ? sanitize_key(wp_unslash($_GET['do'])) : '';
        if ($do === 'clear') {
            global $wpdb;
            $table_name = self::get_table_name();
            $wpdb->query("TRUNCATE TABLE {$table_name}");
        }

        wp_safe_redirect(admin_url('admin.php?page=lx-cerber&tab=activity'));
        exit;
    }

    /**
     * Unlock a locked IP (and its subnet) manually.
     */
    public function handle_unlock_ip()
    {
        $ip = isset($_GET['ip']) ? sanitize_text_field(wp_unslash($_GET['ip'])) : '';
        if (!current_user_can('manage_options') || $ip === '' || empty($_GET['_wpnonce']) || !wp_verify_nonce(wp_unslash($_GET['_wpnonce']), 'lx_cerber_unlock_' . $ip)) {
            wp_die(__('Yêu cầu không hợp lệ.', 'lx-landing'));
        }

        delete_transient('lx_cerber_lock_' . md5($ip));
        delete_transient('lx_cerber_fail_' . md5($ip));

        $subnet = self::get_ipv4_subnet($ip);
        if ($subnet !== '') {
            delete_transient('lx_cerber_lock_sub_' . md5($subnet));
        }

        $locked_ips = get_option('lx_cerber_locked_ips', array());
        if (is_array($locked_ips) && isset($locked_ips[$ip])) {
            unset($locked_ips[$ip]);
            update_option('lx_cerber_locked_ips', $locked_ips, false);
        }

        wp_safe_redirect(admin_url('admin.php?page=lx-cerber&tab=settings'));
        exit;
    }

    /**
     * AJAX handler for inline IP WHOIS / GeoIP lookup in Activity Log.
     */
    public function ajax_ip_whois()
    {
        if (!current_user_can('manage_options') || empty($_POST['nonce']) || !wp_verify_nonce(wp_unslash($_POST['nonce']), 'lx_cerber_whois_nonce')) {
            wp_send_json_error(array('message' => __('Yêu cầu không hợp lệ.', 'lx-landing')));
        }

        $ip = isset($_POST['ip']) ? trim((string) wp_unslash($_POST['ip'])) : '';
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            wp_send_json_error(array('message' => __('Địa chỉ IP không hợp lệ.', 'lx-landing')));
        }

        if ($ip === '127.0.0.1' || $ip === '::1' || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            $host = @gethostbyaddr($ip);
            wp_send_json_success(array(
                'ip'          => $ip,
                'hostname'    => ($host && $host !== $ip) ? $host : 'localhost',
                'country'     => __('Mạng nội bộ / Localhost', 'lx-landing'),
                'location'    => '—',
                'isp'         => '—',
                'org'         => '—',
                'externalUrl' => '',
            ));
        }

        $cache_key = 'lx_cerber_whois_' . md5($ip);
        $cached    = get_transient($cache_key);
        if (is_array($cached)) {
            wp_send_json_success($cached);
        }

        $hostname = @gethostbyaddr($ip);
        $result   = array(
            'ip'          => $ip,
            'hostname'    => ($hostname && $hostname !== $ip) ? $hostname : '—',
            'country'     => '—',
            'location'    => '—',
            'isp'         => '—',
            'org'         => '—',
            'externalUrl' => 'https://who.is/whois-ip/ip-address/' . urlencode($ip),
        );

        $resp = wp_remote_get(
            'http://ip-api.com/json/' . rawurlencode($ip) . '?fields=status,country,countryCode,regionName,city,isp,org,as,reverse',
            array('timeout' => 8)
        );
        if (!is_wp_error($resp) && wp_remote_retrieve_response_code($resp) === 200) {
            $json = json_decode(wp_remote_retrieve_body($resp), true);
            if (is_array($json) && isset($json['status']) && $json['status'] === 'success') {
                $result['country']  = trim(($json['country'] ?? '') . (!empty($json['countryCode']) ? ' (' . $json['countryCode'] . ')' : '')) ?: '—';
                $result['location'] = trim(implode(', ', array_filter(array($json['city'] ?? '', $json['regionName'] ?? '')))) ?: '—';
                $result['isp']      = !empty($json['isp']) ? $json['isp'] : '—';
                $result['org']      = trim(implode(' — ', array_filter(array($json['org'] ?? '', $json['as'] ?? '')))) ?: '—';
                if ($result['hostname'] === '—' && !empty($json['reverse'])) {
                    $result['hostname'] = $json['reverse'];
                }
            }
        }

        set_transient($cache_key, $result, DAY_IN_SECONDS);
        wp_send_json_success($result);
    }

    // =========================================================================
    // 6. GOOGLE RECAPTCHA V2 TAB & FORM PROTECTION
    // =========================================================================

    /**
     * Check whether reCAPTCHA v2 is enabled and properly configured.
     *
     * @return bool
     */
    private function is_recaptcha_ready()
    {
        $cfg = $this->get_settings();
        if (empty($cfg['recaptcha_enable'])) {
            return false;
        }
        if (!empty($cfg['recaptcha_skip_logged_in']) && is_user_logged_in()) {
            return false;
        }
        return (trim((string) $cfg['recaptcha_site_key']) !== '' && trim((string) $cfg['recaptcha_secret_key']) !== '');
    }

    /**
     * Register reCAPTCHA v2 hooks for all configured forms.
     */
    public function init_recaptcha_hooks()
    {
        if (!$this->is_recaptcha_ready()) {
            return;
        }

        $cfg = $this->get_settings();

        add_action('login_enqueue_scripts', array($this, 'enqueue_recaptcha_script'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_recaptcha_script'));

        if (!empty($cfg['recaptcha_login'])) {
            add_action('login_form', array($this, 'render_recaptcha_widget'));
            add_filter('login_form_middle', array($this, 'filter_login_form_middle_recaptcha'));
            add_action('lostpassword_form', array($this, 'render_recaptcha_widget'));
            add_filter('authenticate', array($this, 'verify_login_recaptcha'), PHP_INT_MAX, 3);
            add_filter('wp_authenticate_user', array($this, 'verify_login_user_recaptcha'), PHP_INT_MAX, 2);
            add_action('lostpassword_post', array($this, 'verify_lostpassword_recaptcha'), 10, 1);

            add_action('woocommerce_login_form', array($this, 'render_recaptcha_widget'));
            add_action('woocommerce_lostpassword_form', array($this, 'render_recaptcha_widget'));
            add_filter('woocommerce_process_login_errors', array($this, 'verify_wc_login_recaptcha'), PHP_INT_MAX, 3);
            add_filter('allow_password_reset', array($this, 'verify_wc_lostpassword_recaptcha'), PHP_INT_MAX, 2);
        }

        if (!empty($cfg['recaptcha_register'])) {
            add_action('register_form', array($this, 'render_recaptcha_widget'));
            add_filter('registration_errors', array($this, 'verify_registration_recaptcha'), PHP_INT_MAX, 3);

            add_action('woocommerce_register_form', array($this, 'render_recaptcha_widget'));
            add_filter('woocommerce_registration_errors', array($this, 'verify_registration_recaptcha'), PHP_INT_MAX, 3);
            add_filter('woocommerce_process_registration_errors', array($this, 'verify_registration_recaptcha'), PHP_INT_MAX, 3);
        }

        if (!empty($cfg['recaptcha_comments'])) {
            add_action('comment_form_after_fields', array($this, 'render_recaptcha_widget'));
            add_action('comment_form_logged_in_after', array($this, 'render_recaptcha_widget'));
            add_filter('preprocess_comment', array($this, 'verify_comment_recaptcha'), 4);
        }

        if (!empty($cfg['recaptcha_cf7'])) {
            add_filter('wpcf7_form_elements', array($this, 'inject_cf7_recaptcha'), 20);
            add_filter('wpcf7_spam', array($this, 'verify_cf7_recaptcha'), PHP_INT_MAX, 2);
            add_filter('wpcf7_display_message', array($this, 'filter_cf7_recaptcha_message'), 99, 2);
            add_filter('wpcf7_feedback_response', array($this, 'filter_cf7_recaptcha_response'), 99, 2);
            add_action('wp_footer', array($this, 'render_cf7_recaptcha_reset_script'), 100);
        }

        if (!empty($cfg['recaptcha_checkout'])) {
            add_action('woocommerce_review_order_before_submit', array($this, 'render_recaptcha_widget'), 15);
            add_action('woocommerce_checkout_process', array($this, 'verify_checkout_recaptcha'), 10);
        }
    }

    /**
     * Enqueue Google reCAPTCHA v2 API script.
     */
    public function enqueue_recaptcha_script()
    {
        if (is_admin()) {
            return;
        }
        wp_enqueue_script('google-recaptcha-v2', 'https://www.google.com/recaptcha/api.js', array(), null, true);
    }

    /**
     * Render reCAPTCHA v2 widget HTML.
     */
    public function render_recaptcha_widget()
    {
        echo $this->get_recaptcha_widget_html();
    }

    /**
     * Build reCAPTCHA v2 widget HTML.
     *
     * @return string
     */
    private function get_recaptcha_widget_html()
    {
        $cfg      = $this->get_settings();
        $site_key = trim((string) ($cfg['recaptcha_site_key'] ?? ''));
        if ($site_key === '') {
            return '';
        }
        return '<div class="lx-cerber-recaptcha-wrap" style="margin:10px 0;"><div class="g-recaptcha" data-sitekey="' . self::esc($site_key) . '"></div></div>';
    }

    /**
     * Inject reCAPTCHA into wp_login_form() middle.
     *
     * @param string $content Existing HTML.
     * @return string
     */
    public function filter_login_form_middle_recaptcha($content)
    {
        return $content . $this->get_recaptcha_widget_html();
    }

    /**
     * Verify submitted g-recaptcha-response against Google API (cached per request).
     *
     * @return bool
     */
    private function verify_recaptcha_response()
    {
        static $cached_result = null;
        if ($cached_result !== null) {
            return $cached_result;
        }

        $cfg    = $this->get_settings();
        $secret = trim((string) ($cfg['recaptcha_secret_key'] ?? ''));
        if ($secret === '') {
            $cached_result = false;
            return false;
        }

        $token = isset($_POST['g-recaptcha-response']) ? sanitize_text_field(wp_unslash($_POST['g-recaptcha-response'])) : '';
        if ($token === '') {
            $cached_result = false;
            return false;
        }

        $resp = wp_remote_post('https://www.google.com/recaptcha/api/siteverify', array(
            'timeout' => 8,
            'body'    => array(
                'secret'   => $secret,
                'response' => $token,
                'remoteip' => self::get_client_ip(),
            ),
        ));

        if (is_wp_error($resp) || wp_remote_retrieve_response_code($resp) !== 200) {
            $cached_result = false;
            return false;
        }

        $body          = json_decode(wp_remote_retrieve_body($resp), true);
        $cached_result = (is_array($body) && isset($body['success']) && $body['success'] === true);
        return $cached_result;
    }

    public function verify_login_recaptcha($user, $username, $password)
    {
        if (empty($_POST) || (empty($username) && empty($password))) {
            return $user;
        }
        if (defined('REST_REQUEST') && REST_REQUEST) {
            return $user;
        }
        if (!$this->verify_recaptcha_response()) {
            $this->log_activity('antispam_blocked', __('Chặn đăng nhập do chưa xác thực reCAPTCHA v2', 'lx-landing'), 0, (string) $username);
            return new WP_Error('lx_recaptcha_failed', __('Vui lòng xác nhận "Tôi không phải là người máy" (reCAPTCHA).', 'lx-landing'));
        }
        return $user;
    }

    public function verify_login_user_recaptcha($user, $password = '')
    {
        if (empty($_POST) || is_wp_error($user)) {
            return $user;
        }
        if (defined('REST_REQUEST') && REST_REQUEST) {
            return $user;
        }
        if (!$this->verify_recaptcha_response()) {
            $uname = ($user instanceof WP_User) ? $user->user_login : '';
            $uid   = ($user instanceof WP_User) ? $user->ID : 0;
            $this->log_activity('antispam_blocked', __('Chặn đăng nhập do chưa xác thực reCAPTCHA v2', 'lx-landing'), $uid, $uname);
            return new WP_Error('lx_recaptcha_failed', __('Vui lòng xác nhận "Tôi không phải là người máy" (reCAPTCHA).', 'lx-landing'));
        }
        return $user;
    }

    public function verify_lostpassword_recaptcha($errors)
    {
        if (!$this->verify_recaptcha_response()) {
            $this->log_activity('antispam_blocked', __('Chặn quên mật khẩu do chưa xác thực reCAPTCHA v2', 'lx-landing'));
            if (is_wp_error($errors)) {
                $errors->add('lx_recaptcha_failed', __('Vui lòng xác nhận "Tôi không phải là người máy" (reCAPTCHA).', 'lx-landing'));
            }
        }
    }

    public function verify_wc_login_recaptcha($validation_error, $username, $password)
    {
        if (!$this->verify_recaptcha_response()) {
            $this->log_activity('antispam_blocked', __('Chặn đăng nhập WooCommerce do chưa xác thực reCAPTCHA v2', 'lx-landing'), 0, (string) $username);
            $validation_error->add('lx_recaptcha_failed', __('Vui lòng xác nhận "Tôi không phải là người máy" (reCAPTCHA).', 'lx-landing'));
        }
        return $validation_error;
    }

    public function verify_wc_lostpassword_recaptcha($allow, $user_id = 0)
    {
        if (isset($_POST['wc_reset_password'], $_POST['user_login']) && !$this->verify_recaptcha_response()) {
            $this->log_activity('antispam_blocked', __('Chặn quên mật khẩu WooCommerce do chưa xác thực reCAPTCHA v2', 'lx-landing'), (int) $user_id);
            return new WP_Error('lx_recaptcha_failed', __('Vui lòng xác nhận "Tôi không phải là người máy" (reCAPTCHA).', 'lx-landing'));
        }
        return $allow;
    }

    public function verify_registration_recaptcha($errors, $sanitized_user_login = '', $user_email = '')
    {
        $cfg = $this->get_settings();
        if (empty($cfg['recaptcha_checkout']) && defined('WOOCOMMERCE_CHECKOUT') && WOOCOMMERCE_CHECKOUT) {
            return $errors;
        }
        if (!$this->verify_recaptcha_response()) {
            $this->log_activity('antispam_blocked', __('Chặn đăng ký tài khoản do chưa xác thực reCAPTCHA v2', 'lx-landing'), 0, (string) $sanitized_user_login);
            $errors->add('lx_recaptcha_failed', __('Vui lòng xác nhận "Tôi không phải là người máy" (reCAPTCHA).', 'lx-landing'));
        }
        return $errors;
    }

    public function verify_comment_recaptcha($commentdata)
    {
        if (is_admin() && current_user_can('moderate_comments')) {
            return $commentdata;
        }
        if (!$this->verify_recaptcha_response()) {
            $this->log_activity('antispam_blocked', __('Chặn bình luận do chưa xác thực reCAPTCHA v2', 'lx-landing'));
            wp_die(
                esc_html__('Vui lòng xác nhận "Tôi không phải là người máy" (reCAPTCHA) trước khi gửi bình luận.', 'lx-landing'),
                esc_html__('Xác thực reCAPTCHA', 'lx-landing'),
                array('response' => 403, 'back_link' => true)
            );
        }
        return $commentdata;
    }

    public function inject_cf7_recaptcha($html)
    {
        if (strpos($html, 'g-recaptcha') !== false) {
            return $html;
        }
        $cfg      = $this->get_settings();
        $site_key = trim((string) ($cfg['recaptcha_site_key'] ?? ''));
        if ($site_key === '') {
            return $html;
        }
        $widget = '<div class="lx-cerber-recaptcha-wrap" style="margin:10px 0;"><div class="g-recaptcha" data-sitekey="' . self::esc($site_key) . '"></div></div>';
        if (preg_match('/<input[^>]*type=["\']submit["\'][^>]*>/i', $html, $m)) {
            return str_replace($m[0], $widget . $m[0], $html);
        }
        if (preg_match('/<button[^>]*type=["\']submit["\'][^>]*>/i', $html, $m)) {
            return str_replace($m[0], $widget . $m[0], $html);
        }
        return $html . $widget;
    }

    private $cf7_recaptcha_failed = false;

    public function verify_cf7_recaptcha($spam, $submission = null)
    {
        if ($spam) {
            return $spam;
        }
        if (!$this->verify_recaptcha_response()) {
            $this->cf7_recaptcha_failed = true;
            $this->log_activity('antispam_blocked', __('Chặn Contact Form 7 do chưa xác thực reCAPTCHA v2', 'lx-landing'));
            return true;
        }
        return false;
    }

    public function filter_cf7_recaptcha_message($message, $status = '')
    {
        if ($this->cf7_recaptcha_failed) {
            return __('Vui lòng xác nhận "Tôi không phải là người máy" (reCAPTCHA) trước khi gửi.', 'lx-landing');
        }
        return $message;
    }

    public function filter_cf7_recaptcha_response($response, $result = null)
    {
        if ($this->cf7_recaptcha_failed && is_array($response)) {
            $msg                 = __('Vui lòng xác nhận "Tôi không phải là người máy" (reCAPTCHA) trước khi gửi.', 'lx-landing');
            $response['status']  = 'validation_failed';
            $response['message'] = $msg;
        }
        return $response;
    }

    public function render_cf7_recaptcha_reset_script()
    {
        if (is_admin()) {
            return;
        }
        $msg = __('Vui lòng xác nhận "Tôi không phải là người máy" (reCAPTCHA).', 'lx-landing');
        ?>
        <script id="lx-cerber-cf7-recaptcha-reset">
        (function() {
            var errMsg = <?php echo wp_json_encode($msg, JSON_UNESCAPED_UNICODE); ?>;
            function showCf7RecaptchaTip(form, show) {
                if (!form) return;
                var wrap = form.querySelector('.lx-cerber-recaptcha-wrap');
                if (!wrap) return;
                var tip = wrap.querySelector('.lx-cf7-recaptcha-tip');
                if (show) {
                    if (!tip) {
                        tip = document.createElement('span');
                        tip.className = 'wpcf7-not-valid-tip lx-cf7-recaptcha-tip';
                        tip.setAttribute('aria-hidden', 'true');
                        tip.style.marginTop = '4px';
                        wrap.appendChild(tip);
                    }
                    tip.textContent = errMsg;
                } else if (tip) {
                    tip.remove();
                }
            }
            document.addEventListener('wpcf7mailsent', function(e) {
                showCf7RecaptchaTip(e.target, false);
                if (window.grecaptcha) { try { grecaptcha.reset(); } catch(err) {} }
            });
            document.addEventListener('wpcf7invalid', function(e) {
                var form = e.target;
                var resp = form ? form.querySelector('[name="g-recaptcha-response"]') : null;
                if (resp && !resp.value) {
                    showCf7RecaptchaTip(form, true);
                } else {
                    showCf7RecaptchaTip(form, false);
                }
                if (window.grecaptcha) { try { grecaptcha.reset(); } catch(err) {} }
            });
            document.addEventListener('wpcf7spam', function(e) {
                var form = e.target;
                var resp = form ? form.querySelector('[name="g-recaptcha-response"]') : null;
                if (resp && !resp.value) {
                    showCf7RecaptchaTip(form, true);
                }
                if (window.grecaptcha) { try { grecaptcha.reset(); } catch(err) {} }
            });
        })();
        </script>
        <?php
    }

    public function verify_checkout_recaptcha()
    {
        if (!$this->verify_recaptcha_response()) {
            $this->log_activity('antispam_blocked', __('Chặn đơn hàng Checkout do chưa xác thực reCAPTCHA v2', 'lx-landing'));
            if (function_exists('wc_add_notice')) {
                wc_add_notice(__('Vui lòng xác nhận "Tôi không phải là người máy" (reCAPTCHA) trước khi đặt hàng.', 'lx-landing'), 'error');
            }
        }
    }

    /**
     * Render Tab: Google reCAPTCHA v2.
     */
    private function render_recaptcha_tab()
    {
        $cfg = $this->get_settings();
        if (isset($_GET['saved']) && $_GET['saved'] === '1') {
            echo '<div class="notice notice-success is-dismissible"><p>' . self::esc(__('Đã lưu cấu hình Google reCAPTCHA v2.', 'lx-landing')) . '</p></div>';
        }
        if (
            !empty($cfg['recaptcha_enable'])
            && (strpos((string) $cfg['recaptcha_site_key'], '6LeIxAcT') === 0 || strpos((string) $cfg['recaptcha_secret_key'], '6LeIxAcT') === 0)
        ) {
            echo '<div class="notice notice-warning"><p><strong>' . self::esc(__('Cảnh báo bảo mật:', 'lx-landing')) . '</strong> '
                . self::esc(__('Bạn đang dùng Key thử nghiệm (Test Key) của Google reCAPTCHA — mọi yêu cầu đều tự động vượt qua! Hãy thay bằng Site Key & Secret Key thật của tên miền trước khi chạy chính thức.', 'lx-landing'))
                . '</p></div>';
        }
        ?>
        <form method="post" action="<?php echo self::esc(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="lx_cerber_save_recaptcha">
            <?php wp_nonce_field('lx_cerber_save_recaptcha_nonce', 'lx_cerber_recaptcha_nonce'); ?>

            <div class="postbox" style="padding:18px 22px;margin-bottom:18px;border-radius:10px;border:1px solid #e2e8f0;">
                <h2 style="margin-top:0;font-size:16px;border-bottom:1px solid #f1f5f9;padding-bottom:10px;">
                    <?php echo self::esc(__('Cấu hình Google reCAPTCHA v2 (Checkbox "Tôi không phải là người máy")', 'lx-landing')); ?>
                </h2>
                <p style="color:#475569;margin-top:6px;">
                    <?php echo self::esc(__('Lấy Site Key và Secret Key (loại reCAPTCHA v2 - "I\'m not a robot" Checkbox) tại ', 'lx-landing')); ?>
                    <a href="https://www.google.com/recaptcha/admin" target="_blank" rel="noopener noreferrer">Google reCAPTCHA Admin Console</a>.
                </p>

                <table class="form-table">
                    <tr>
                        <th><?php echo self::esc(__('Kích hoạt reCAPTCHA v2', 'lx-landing')); ?></th>
                        <td>
                            <label><input type="checkbox" name="rc[recaptcha_enable]" value="1" <?php checked(!empty($cfg['recaptcha_enable'])); ?>> <?php echo self::esc(__('Bật bảo vệ bằng Google reCAPTCHA v2', 'lx-landing')); ?></label>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="lx_rc_site_key"><?php echo self::esc(__('Site Key (Public Key)', 'lx-landing')); ?></label></th>
                        <td>
                            <input type="text" id="lx_rc_site_key" name="rc[recaptcha_site_key]" value="<?php echo self::esc($cfg['recaptcha_site_key']); ?>" class="regular-text code" placeholder="6Lc...">
                        </td>
                    </tr>
                    <tr>
                        <th><label for="lx_rc_secret_key"><?php echo self::esc(__('Secret Key (Private Key)', 'lx-landing')); ?></label></th>
                        <td>
                            <input type="password" id="lx_rc_secret_key" name="rc[recaptcha_secret_key]" value="<?php echo self::esc($cfg['recaptcha_secret_key']); ?>" class="regular-text code" placeholder="6Lc...">
                        </td>
                    </tr>
                    <tr>
                        <th><?php echo self::esc(__('Các biểu mẫu được bảo vệ', 'lx-landing')); ?></th>
                        <td>
                            <label style="display:block;margin-bottom:8px;"><input type="checkbox" name="rc[recaptcha_login]" value="1" <?php checked(!empty($cfg['recaptcha_login'])); ?>> <?php echo self::esc(__('Biểu mẫu Đăng nhập & Quên mật khẩu (WordPress & WooCommerce)', 'lx-landing')); ?></label>
                            <label style="display:block;margin-bottom:8px;"><input type="checkbox" name="rc[recaptcha_register]" value="1" <?php checked(!empty($cfg['recaptcha_register'])); ?>> <?php echo self::esc(__('Biểu mẫu Đăng ký tài khoản (WordPress & WooCommerce)', 'lx-landing')); ?></label>
                            <label style="display:block;margin-bottom:8px;"><input type="checkbox" name="rc[recaptcha_comments]" value="1" <?php checked(!empty($cfg['recaptcha_comments'])); ?>> <?php echo self::esc(__('Biểu mẫu Bình luận bài viết', 'lx-landing')); ?></label>
                            <label style="display:block;margin-bottom:8px;"><input type="checkbox" name="rc[recaptcha_cf7]" value="1" <?php checked(!empty($cfg['recaptcha_cf7'])); ?>> <?php echo self::esc(__('Tất cả biểu mẫu Contact Form 7', 'lx-landing')); ?></label>
                            <label style="display:block;margin-bottom:8px;"><input type="checkbox" name="rc[recaptcha_checkout]" value="1" <?php checked(!empty($cfg['recaptcha_checkout'])); ?>> <?php echo self::esc(__('Trang Thanh toán WooCommerce (Checkout)', 'lx-landing')); ?></label>
                        </td>
                    </tr>
                    <tr>
                        <th><?php echo self::esc(__('Ngoại lệ', 'lx-landing')); ?></th>
                        <td>
                            <label><input type="checkbox" name="rc[recaptcha_skip_logged_in]" value="1" <?php checked(!empty($cfg['recaptcha_skip_logged_in'])); ?>> <?php echo self::esc(__('Bỏ qua reCAPTCHA đối với người dùng đã đăng nhập', 'lx-landing')); ?></label>
                        </td>
                    </tr>
                </table>
            </div>

            <p>
                <button type="submit" class="button button-primary button-large"><?php echo self::esc(__('Lưu cấu hình reCAPTCHA v2', 'lx-landing')); ?></button>
            </p>
        </form>
        <?php
    }

    /**
     * Save Google reCAPTCHA v2 settings.
     */
    public function handle_save_recaptcha()
    {
        if (!current_user_can('manage_options') || empty($_POST['lx_cerber_recaptcha_nonce']) || !wp_verify_nonce(wp_unslash($_POST['lx_cerber_recaptcha_nonce']), 'lx_cerber_save_recaptcha_nonce')) {
            wp_die(__('Yêu cầu không hợp lệ.', 'lx-landing'));
        }

        $current = $this->get_settings();
        $raw     = isset($_POST['rc']) && is_array($_POST['rc']) ? wp_unslash($_POST['rc']) : array();

        $current['recaptcha_enable']         = !empty($raw['recaptcha_enable']) ? 1 : 0;
        $current['recaptcha_site_key']       = isset($raw['recaptcha_site_key']) ? sanitize_text_field(trim($raw['recaptcha_site_key'])) : '';
        $current['recaptcha_secret_key']     = isset($raw['recaptcha_secret_key']) ? sanitize_text_field(trim($raw['recaptcha_secret_key'])) : '';
        $current['recaptcha_login']          = !empty($raw['recaptcha_login']) ? 1 : 0;
        $current['recaptcha_register']       = !empty($raw['recaptcha_register']) ? 1 : 0;
        $current['recaptcha_comments']       = !empty($raw['recaptcha_comments']) ? 1 : 0;
        $current['recaptcha_cf7']            = !empty($raw['recaptcha_cf7']) ? 1 : 0;
        $current['recaptcha_checkout']       = !empty($raw['recaptcha_checkout']) ? 1 : 0;
        $current['recaptcha_skip_logged_in'] = !empty($raw['recaptcha_skip_logged_in']) ? 1 : 0;

        update_option(self::OPTION_KEY, $current, false);
        wp_safe_redirect(admin_url('admin.php?page=lx-cerber&tab=recaptcha&saved=1'));
        exit;
    }
}

LX_Kit_Cerber::get_instance();
