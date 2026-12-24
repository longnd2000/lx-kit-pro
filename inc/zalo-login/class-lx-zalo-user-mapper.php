<?php
/**
 * LX Kit Pro — Zalo User Mapper & Privacy Handler
 *
 * Ánh xạ định danh người dùng Zalo (_lx_zalo_user_id) với tài khoản WordPress/WooCommerce,
 * hỗ trợ liên kết, thu hồi liên kết và xuất/xóa dữ liệu cá nhân theo chuẩn WordPress.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Zalo_User_Mapper
{
    const META_ZALO_ID        = '_lx_zalo_user_id';
    const META_ZALO_NAME      = '_lx_zalo_display_name';
    const META_ZALO_LINKED_AT = '_lx_zalo_linked_at';

    /**
     * Đăng ký hook xuất / xóa dữ liệu cá nhân WordPress Privacy.
     */
    public static function register_privacy_hooks()
    {
        add_filter('wp_privacy_personal_data_exporters', [__CLASS__, 'register_data_exporter']);
        add_filter('wp_privacy_personal_data_erasers', [__CLASS__, 'register_data_eraser']);
    }

    /**
     * Tìm user WordPress theo định danh Zalo ổn định (_lx_zalo_user_id).
     * Tuyệt đối không tra cứu theo tên hiển thị hay tự động ghép theo email/SĐT chưa xác minh.
     *
     * @param string $zalo_id
     * @return WP_User|null
     */
    public static function find_user_by_zalo_id($zalo_id)
    {
        $zalo_id = trim((string) $zalo_id);
        if ($zalo_id === '') {
            return null;
        }

        $users = get_users([
            'meta_key'   => self::META_ZALO_ID,
            'meta_value' => $zalo_id,
            'number'     => 1,
            'fields'     => 'all',
        ]);

        if (!empty($users) && $users[0] instanceof WP_User) {
            return $users[0];
        }

        return null;
    }

    /**
     * Lấy thông tin Zalo đã liên kết của một user WordPress.
     *
     * @param int $user_id
     * @return array|null
     */
    public static function get_user_zalo_info($user_id)
    {
        $user_id = (int) $user_id;
        if ($user_id <= 0) {
            return null;
        }

        $zalo_id = trim((string) get_user_meta($user_id, self::META_ZALO_ID, true));
        if ($zalo_id === '') {
            return null;
        }

        return [
            'id'        => $zalo_id,
            'name'      => (string) get_user_meta($user_id, self::META_ZALO_NAME, true),
            'linked_at' => (string) get_user_meta($user_id, self::META_ZALO_LINKED_AT, true),
        ];
    }

    /**
     * Liên kết tài khoản Zalo với một user WordPress đã tồn tại.
     *
     * @param int   $user_id
     * @param array $profile ['id', 'name', 'avatar']
     * @return true|WP_Error
     */
    public static function link_zalo_to_user($user_id, array $profile)
    {
        $user_id = (int) $user_id;
        $zalo_id = isset($profile['id']) ? trim((string) $profile['id']) : '';

        if ($user_id <= 0 || !get_userdata($user_id)) {
            return new WP_Error('invalid_user', __('Tài khoản WordPress không tồn tại.', 'lx-landing'));
        }

        if ($zalo_id === '') {
            return new WP_Error('invalid_zalo_id', __('Thiếu mã định danh Zalo hợp lệ.', 'lx-landing'));
        }

        // Kiểm tra tài khoản Zalo này đã được liên kết với user khác chưa
        $existing_owner = self::find_user_by_zalo_id($zalo_id);
        if ($existing_owner && (int) $existing_owner->ID !== $user_id) {
            LX_Zalo_Logger::log('warning', 'zalo_id_conflict', 'Từ chối liên kết vì Zalo ID đã thuộc về tài khoản khác.', [
                'target_user_id' => $user_id,
            ]);
            return new WP_Error(
                'zalo_already_linked',
                __('Tài khoản Zalo này đã được liên kết với một tài khoản khác trên website.', 'lx-landing')
            );
        }

        // Kiểm tra user hiện tại đã liên kết với một Zalo ID khác chưa
        $current_zalo_id = trim((string) get_user_meta($user_id, self::META_ZALO_ID, true));
        if ($current_zalo_id !== '' && $current_zalo_id !== $zalo_id) {
            return new WP_Error(
                'user_already_linked',
                __('Tài khoản của bạn đang liên kết với một tài khoản Zalo khác. Vui lòng hủy liên kết cũ trước.', 'lx-landing')
            );
        }

        update_user_meta($user_id, self::META_ZALO_ID, sanitize_text_field($zalo_id));
        if (isset($profile['name'])) {
            update_user_meta($user_id, self::META_ZALO_NAME, sanitize_text_field((string) $profile['name']));
        }
        if ($current_zalo_id === '') {
            update_user_meta($user_id, self::META_ZALO_LINKED_AT, current_time('mysql'));
        }

        self::sync_default_zalo_email($user_id, $zalo_id);

        return true;
    }

    /**
     * Thu hồi liên kết Zalo khỏi tài khoản WordPress.
     *
     * @param int  $user_id
     * @param bool $force Bỏ qua kiểm tra email (dùng cho thao tác quản trị / xóa dữ liệu)
     * @return true|WP_Error
     */
    public static function unlink_zalo_from_user($user_id, $force = false)
    {
        $user_id = (int) $user_id;
        $user    = get_userdata($user_id);
        if (!$user) {
            return new WP_Error('invalid_user', __('Tài khoản không tồn tại.', 'lx-landing'));
        }

        if (!$force && trim((string) $user->user_email) === '') {
            return new WP_Error(
                'missing_email_before_unlink',
                __('Vui lòng cập nhật địa chỉ Email trong phần Thông tin tài khoản trước khi hủy liên kết Zalo để tránh mất quyền truy cập.', 'lx-landing')
            );
        }

        delete_user_meta($user_id, self::META_ZALO_ID);
        delete_user_meta($user_id, self::META_ZALO_NAME);
        delete_user_meta($user_id, '_lx_zalo_avatar_url');
        delete_user_meta($user_id, self::META_ZALO_LINKED_AT);

        return true;
    }

    /**
     * Tạo tài khoản WordPress mới từ hồ sơ Zalo đã xác thực qua API.
     *
     * @param array  $profile
     * @param string $verified_email Email do người dùng nhập hoặc do API có quyền cung cấp
     * @return int|WP_Error User ID mới hoặc WP_Error
     */
    public static function create_user_from_zalo(array $profile, $verified_email = '')
    {
        $zalo_id = isset($profile['id']) ? trim((string) $profile['id']) : '';
        if ($zalo_id === '') {
            return new WP_Error('invalid_zalo_id', __('Thiếu mã định danh Zalo để tạo tài khoản.', 'lx-landing'));
        }

        if (self::find_user_by_zalo_id($zalo_id)) {
            return new WP_Error('zalo_already_exists', __('Tài khoản Zalo này đã tồn tại trên hệ thống.', 'lx-landing'));
        }

        $email = sanitize_email((string) $verified_email);
        if ($email !== '') {
            if (!is_email($email)) {
                return new WP_Error('invalid_email', __('Địa chỉ Email không hợp lệ.', 'lx-landing'));
            }
            if (email_exists($email)) {
                return new WP_Error(
                    'email_already_exists',
                    __('Email này đã được đăng ký. Vui lòng đăng nhập tài khoản hiện có để liên kết với Zalo.', 'lx-landing')
                );
            }
        } else {
            $email = self::build_default_zalo_email(0, $zalo_id);
        }

        $display_name = !empty($profile['name']) ? sanitize_text_field((string) $profile['name']) : __('Thành viên Zalo', 'lx-landing');
        $username     = self::generate_unique_username($zalo_id);
        $role         = class_exists('WooCommerce') ? 'customer' : get_option('default_role', 'subscriber');

        $user_data = [
            'user_login'   => $username,
            'user_pass'    => wp_generate_password(24, true, true),
            'user_email'   => $email,
            'display_name' => $display_name,
            'nickname'     => $display_name,
            'first_name'   => $display_name,
            'role'         => $role,
        ];

        $user_id = wp_insert_user($user_data);
        if (is_wp_error($user_id)) {
            LX_Zalo_Logger::log('error', 'wp_insert_user_failed', 'Không thể tạo user WordPress từ Zalo: ' . $user_id->get_error_message());
            return $user_id;
        }

        update_user_meta($user_id, 'sign_in_with', 'zalo');
        if (trim((string) get_user_meta($user_id, 'billing_first_name', true)) === '') {
            update_user_meta($user_id, 'billing_first_name', $display_name);
        }
        if ($email !== '' && trim((string) get_user_meta($user_id, 'billing_email', true)) === '') {
            update_user_meta($user_id, 'billing_email', $email);
        }
        $link_result = self::link_zalo_to_user($user_id, $profile);
        if (is_wp_error($link_result)) {
            return $link_result;
        }

        return (int) $user_id;
    }

    /**
     * Lấy số điện thoại WooCommerce (billing_phone) của người dùng.
     *
     * @param int $user_id
     * @return string
     */
    public static function get_user_phone($user_id)
    {
        $user_id = (int) $user_id;
        if ($user_id <= 0) {
            return '';
        }
        return trim((string) get_user_meta($user_id, 'billing_phone', true));
    }

    /**
     * Chuẩn hóa và lưu số điện thoại vào user meta `billing_phone` của WooCommerce.
     *
     * @param int    $user_id
     * @param string $raw_phone
     * @return string|WP_Error Số điện thoại đã chuẩn hóa hoặc WP_Error
     */
    public static function save_user_phone($user_id, $raw_phone)
    {
        $user_id = (int) $user_id;
        $user    = get_userdata($user_id);
        if (!$user) {
            return new WP_Error('invalid_user', __('Tài khoản không tồn tại.', 'lx-landing'));
        }

        $phone = self::normalize_vn_phone($raw_phone);
        if ($phone === '') {
            return new WP_Error(
                'invalid_phone',
                __('Số điện thoại không hợp lệ. Vui lòng nhập đúng số điện thoại (VD: 0912345678).', 'lx-landing')
            );
        }

        update_user_meta($user_id, 'billing_phone', $phone);

        if (trim((string) get_user_meta($user_id, 'billing_first_name', true)) === '' && !empty($user->display_name) && trim((string) $user->display_name) !== '') {
            update_user_meta($user_id, 'billing_first_name', sanitize_text_field((string) $user->display_name));
        }

        self::sync_default_zalo_email($user_id);

        return $phone;
    }

    /**
     * Đồng bộ email mặc định dạng `{mã kết nối}_zalo@gmail.com` khi user chưa có email thật
     * (hoặc đang dùng email placeholder `*_zalo@gmail.com`).
     *
     * @param int    $user_id
     * @param string $zalo_id
     * @return string Email sau đồng bộ hoặc '' nếu bỏ qua
     */
    public static function sync_default_zalo_email($user_id, $zalo_id = '')
    {
        $user_id = (int) $user_id;
        $user    = get_userdata($user_id);
        if (!$user) {
            return '';
        }

        if ($zalo_id === '') {
            $zalo_id = trim((string) get_user_meta($user_id, self::META_ZALO_ID, true));
        } else {
            $zalo_id = trim((string) $zalo_id);
        }

        if ($zalo_id === '') {
            return '';
        }

        $current_email = trim((string) $user->user_email);
        $is_zalo_email = ($current_email !== '' && preg_match('/_zalo@gmail\.com$/i', $current_email) === 1);

        if ($current_email !== '' && !$is_zalo_email) {
            return $current_email;
        }

        $target_email = self::build_default_zalo_email($user_id, $zalo_id);
        if ($target_email === '' || $target_email === $current_email) {
            return $current_email;
        }

        add_filter('send_email_change_email', '__return_false', 999);
        $res = wp_update_user([
            'ID'         => $user_id,
            'user_email' => $target_email,
        ]);
        remove_filter('send_email_change_email', '__return_false', 999);

        if (is_wp_error($res)) {
            LX_Zalo_Logger::log('warning', 'sync_zalo_email_failed', 'Không thể cập nhật email mặc định Zalo: ' . $res->get_error_message(), [
                'user_id' => $user_id,
            ]);
            return $current_email;
        }

        $billing_email = trim((string) get_user_meta($user_id, 'billing_email', true));
        if ($billing_email === '' || preg_match('/_zalo@gmail\.com$/i', $billing_email) === 1) {
            update_user_meta($user_id, 'billing_email', $target_email);
        }

        return $target_email;
    }

    /**
     * Tạo email mặc định `{mã kết nối}_zalo@gmail.com` (chống trùng nếu đã thuộc về user khác).
     *
     * @param int    $user_id
     * @param string $zalo_id
     * @return string
     */
    public static function build_default_zalo_email($user_id, $zalo_id)
    {
        $user_id   = (int) $user_id;
        $clean_id  = preg_replace('/[^a-zA-Z0-9._\-]/', '', trim((string) $zalo_id));
        if ($clean_id === '') {
            return '';
        }

        $candidate = $clean_id . '_zalo@gmail.com';
        $owner_id  = email_exists($candidate);
        if (!$owner_id || (int) $owner_id === $user_id) {
            return $candidate;
        }

        $suffix_base = $user_id > 0 ? (string) $user_id : substr(hash('sha256', $clean_id), 0, 6);
        $candidate   = $clean_id . '_' . $suffix_base . '_zalo@gmail.com';
        $suffix      = 2;
        while (($existing = email_exists($candidate)) && (int) $existing !== $user_id) {
            $candidate = $clean_id . '_' . $suffix_base . '_' . $suffix . '_zalo@gmail.com';
            $suffix++;
        }

        return $candidate;
    }

    /**
     * Chuẩn hóa số điện thoại Việt Nam (loại bỏ khoảng trắng/ký tự phân cách, chuyển +84/84 về 0).
     *
     * @param string $raw_phone
     * @return string Chuỗi hợp lệ (9-11 chữ số bắt đầu bằng 0) hoặc '' nếu không hợp lệ
     */
    public static function normalize_vn_phone($raw_phone)
    {
        $cleaned = preg_replace('/[\s\.\-\(\)]+/', '', trim((string) $raw_phone));
        if ($cleaned === '') {
            return '';
        }

        if (strpos($cleaned, '+84') === 0) {
            $cleaned = '0' . substr($cleaned, 3);
        } elseif (strpos($cleaned, '84') === 0 && strlen($cleaned) >= 10 && strlen($cleaned) <= 12) {
            $cleaned = '0' . substr($cleaned, 2);
        }

        if (!preg_match('/^0[0-9]{8,10}$/', $cleaned)) {
            return '';
        }

        return $cleaned;
    }

    /**
     * Khởi tạo phiên đăng nhập WordPress an toàn cho user.
     *
     * @param int $user_id
     * @return bool
     */
    public static function login_user($user_id)
    {
        $user_id = (int) $user_id;
        $user    = get_userdata($user_id);
        if (!$user) {
            return false;
        }

        wp_clear_auth_cookie();
        wp_set_current_user($user_id, $user->user_login);
        wp_set_auth_cookie($user_id, true, is_ssl());
        do_action('wp_login', $user->user_login, $user);

        return true;
    }

    /**
     * Sinh username duy nhất lấy trực tiếp mã kết nối Zalo (`_lx_zalo_user_id`) làm khóa.
     *
     * @param string $zalo_id
     * @return string
     */
    private static function generate_unique_username($zalo_id)
    {
        $base     = preg_replace('/[^a-zA-Z0-9_\-]/', '', trim((string) $zalo_id));
        $base     = substr($base, 0, 48);
        $username = sanitize_user($base, true);

        if ($username === '') {
            $username = 'zalo_' . substr(hash('sha256', (string) $zalo_id), 0, 12);
        }

        $candidate = $username;
        $suffix    = 1;
        while (username_exists($candidate)) {
            $candidate = $username . '_' . $suffix;
            $suffix++;
        }

        return $candidate;
    }

    /**
     * Đăng ký exporter dữ liệu cá nhân Zalo cho công cụ Privacy của WordPress.
     */
    public static function register_data_exporter($exporters)
    {
        $exporters['lx-zalo-login'] = [
            'exporter_friendly_name' => __('LX Kit Pro — Đăng nhập Zalo', 'lx-landing'),
            'callback'               => [__CLASS__, 'export_personal_data'],
        ];
        return $exporters;
    }

    /**
     * Xuất dữ liệu liên kết Zalo theo email user.
     */
    public static function export_personal_data($email_address, $page = 1)
    {
        $export_items = [];
        $user         = get_user_by('email', $email_address);
        if ($user) {
            $info = self::get_user_zalo_info($user->ID);
            if ($info) {
                $export_items[] = [
                    'group_id'    => 'lx_zalo_login',
                    'group_label' => __('Liên kết tài khoản Zalo', 'lx-landing'),
                    'item_id'     => 'lx-zalo-' . $user->ID,
                    'data'        => [
                        [
                            'name'  => __('Zalo User ID (App-scoped)', 'lx-landing'),
                            'value' => $info['id'],
                        ],
                        [
                            'name'  => __('Tên hiển thị Zalo', 'lx-landing'),
                            'value' => $info['name'],
                        ],
                        [
                            'name'  => __('Thời điểm liên kết', 'lx-landing'),
                            'value' => $info['linked_at'],
                        ],
                    ],
                ];
            }
        }

        return [
            'data' => $export_items,
            'done' => true,
        ];
    }

    /**
     * Đăng ký eraser dữ liệu cá nhân Zalo cho công cụ Privacy của WordPress.
     */
    public static function register_data_eraser($erasers)
    {
        $erasers['lx-zalo-login'] = [
            'eraser_friendly_name' => __('LX Kit Pro — Đăng nhập Zalo', 'lx-landing'),
            'callback'             => [__CLASS__, 'erase_personal_data'],
        ];
        return $erasers;
    }

    /**
     * Xóa toàn bộ dữ liệu liên kết Zalo của user khi có yêu cầu xóa dữ liệu cá nhân.
     */
    public static function erase_personal_data($email_address, $page = 1)
    {
        $removed = false;
        $user    = get_user_by('email', $email_address);
        if ($user && self::get_user_zalo_info($user->ID)) {
            self::unlink_zalo_from_user($user->ID, true);
            $removed = true;
        }

        return [
            'items_removed'  => $removed,
            'items_retained' => false,
            'messages'       => [],
            'done'           => true,
        ];
    }
}
