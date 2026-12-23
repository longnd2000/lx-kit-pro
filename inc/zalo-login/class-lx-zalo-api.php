<?php
/**
 * LX Kit Pro — Zalo OAuth 2.0 (v4 + PKCE) & Graph API Client
 *
 * Giao tiếp với các endpoint chính thức của Zalo Developers:
 * - Permission:   https://oauth.zaloapp.com/v4/permission
 * - Access Token: https://oauth.zaloapp.com/v4/access_token
 * - User Profile: https://graph.zalo.me/v2.0/me
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Zalo_API_Client
{
    const AUTH_URL    = 'https://oauth.zaloapp.com/v4/permission';
    const TOKEN_URL   = 'https://oauth.zaloapp.com/v4/access_token';
    const PROFILE_URL = 'https://graph.zalo.me/v2.0/me';
    const HTTP_TIMEOUT = 15;

    /**
     * Tạo chuỗi PKCE code_verifier ngẫu nhiên (43 ký tự chữ hoa, chữ thường, số).
     *
     * @param int $length
     * @return string
     */
    public static function generate_code_verifier($length = 43)
    {
        $length   = max(43, min(128, (int) $length));
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
        $max_idx  = strlen($alphabet) - 1;
        $verifier = '';

        for ($i = 0; $i < $length; $i++) {
            $verifier .= $alphabet[random_int(0, $max_idx)];
        }

        return $verifier;
    }

    /**
     * Tạo code_challenge từ code_verifier theo chuẩn SHA-256 + Base64URL (không padding).
     *
     * @param string $code_verifier
     * @return string
     */
    public static function generate_code_challenge($code_verifier)
    {
        $hash = hash('sha256', (string) $code_verifier, true);
        return rtrim(strtr(base64_encode($hash), '+/', '-_'), '=');
    }

    /**
     * Tạo URL chuyển hướng người dùng đến màn hình xác thực / cấp quyền Zalo OAuth v4.
     *
     * @param string $app_id
     * @param string $redirect_uri
     * @param string $code_challenge
     * @param string $state
     * @return string
     */
    public static function build_authorization_url($app_id, $redirect_uri, $code_challenge, $state)
    {
        $params = [
            'app_id'         => (string) $app_id,
            'redirect_uri'   => (string) $redirect_uri,
            'code_challenge' => (string) $code_challenge,
            'state'          => (string) $state,
        ];

        return self::AUTH_URL . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Đổi authorization code lấy access token qua POST https://oauth.zaloapp.com/v4/access_token.
     * App Secret được truyền qua HTTP Header `secret_key` ở phía máy chủ.
     *
     * @param string $app_id
     * @param string $app_secret
     * @param string $code
     * @param string $code_verifier
     * @return array|WP_Error
     */
    public static function exchange_code_for_token($app_id, $app_secret, $code, $code_verifier)
    {
        $app_id        = trim((string) $app_id);
        $app_secret    = trim((string) $app_secret);
        $code          = trim((string) $code);
        $code_verifier = trim((string) $code_verifier);

        if ($app_id === '' || $app_secret === '') {
            return new WP_Error('zalo_missing_credentials', __('Chưa cấu hình đầy đủ Zalo App ID hoặc App Secret.', 'lx-landing'));
        }

        if ($code === '' || $code_verifier === '') {
            return new WP_Error('zalo_missing_code', __('Thiếu mã xác thực hoặc code_verifier hợp lệ.', 'lx-landing'));
        }

        $response = wp_remote_post(self::TOKEN_URL, [
            'timeout'   => self::HTTP_TIMEOUT,
            'sslverify' => true,
            'headers'   => [
                'Content-Type' => 'application/x-www-form-urlencoded',
                'secret_key'   => $app_secret,
            ],
            'body'      => http_build_query([
                'app_id'        => $app_id,
                'code'          => $code,
                'code_verifier' => $code_verifier,
                'grant_type'    => 'authorization_code',
            ], '', '&'),
        ]);

        if (is_wp_error($response)) {
            LX_Zalo_Logger::log('error', 'token_http_error', 'Không thể kết nối tới endpoint đổi token Zalo: ' . $response->get_error_message());
            return new WP_Error('zalo_http_error', __('Không thể kết nối tới máy chủ Zalo. Vui lòng thử lại sau.', 'lx-landing'));
        }

        $http_code = (int) wp_remote_retrieve_response_code($response);
        $raw_body  = (string) wp_remote_retrieve_body($response);
        $data      = json_decode($raw_body, true);

        if (!is_array($data)) {
            LX_Zalo_Logger::log('error', 'token_invalid_json', 'Phản hồi đổi token từ Zalo không phải JSON hợp lệ.', [
                'http_code' => $http_code,
            ]);
            return new WP_Error('zalo_invalid_response', __('Phản hồi từ Zalo không hợp lệ.', 'lx-landing'));
        }

        if (!empty($data['error']) || empty($data['access_token'])) {
            $err_code = isset($data['error']) ? (string) $data['error'] : (string) $http_code;
            $err_name = isset($data['error_name']) ? (string) $data['error_name'] : '';
            $err_desc = isset($data['error_description']) ? (string) $data['error_description'] : (isset($data['error_reason']) ? (string) $data['error_reason'] : 'Token exchange failed');

            LX_Zalo_Logger::log('error', 'token_api_error', 'Zalo từ chối cấp access token.', [
                'http_code'  => $http_code,
                'zalo_error' => $err_code,
                'error_name' => $err_name,
                'error_desc' => $err_desc,
            ]);

            return new WP_Error('zalo_token_rejected', __('Xác thực Zalo thất bại hoặc mã xác thực đã hết hạn. Vui lòng đăng nhập lại.', 'lx-landing'));
        }

        return [
            'access_token'  => (string) $data['access_token'],
            'refresh_token' => isset($data['refresh_token']) ? (string) $data['refresh_token'] : '',
            'expires_in'    => isset($data['expires_in']) ? (int) $data['expires_in'] : 0,
        ];
    }

    /**
     * Lấy thông tin người dùng từ Zalo Graph API (https://graph.zalo.me/v2.0/me).
     *
     * @param string $access_token
     * @param string $fields
     * @return array|WP_Error
     */
    public static function get_user_profile($access_token, $fields = 'id,name')
    {
        $access_token = trim((string) $access_token);
        if ($access_token === '') {
            return new WP_Error('zalo_missing_token', __('Thiếu access token để truy vấn hồ sơ Zalo.', 'lx-landing'));
        }

        $clean_fields = self::sanitize_fields_param($fields);
        $url          = self::PROFILE_URL . '?fields=' . rawurlencode($clean_fields);

        $response = wp_remote_get($url, [
            'timeout'   => self::HTTP_TIMEOUT,
            'sslverify' => true,
            'headers'   => [
                'access_token' => $access_token,
            ],
        ]);

        if (is_wp_error($response)) {
            LX_Zalo_Logger::log('error', 'profile_http_error', 'Lỗi kết nối Zalo Graph API: ' . $response->get_error_message());
            return new WP_Error('zalo_profile_http_error', __('Không thể lấy thông tin tài khoản từ Zalo. Vui lòng thử lại.', 'lx-landing'));
        }

        $http_code = (int) wp_remote_retrieve_response_code($response);
        $raw_body  = (string) wp_remote_retrieve_body($response);
        $data      = json_decode($raw_body, true);

        if (!is_array($data)) {
            LX_Zalo_Logger::log('error', 'profile_invalid_json', 'Phản hồi Graph API Zalo không hợp lệ.', [
                'http_code' => $http_code,
            ]);
            return new WP_Error('zalo_profile_invalid', __('Dữ liệu người dùng từ Zalo không hợp lệ.', 'lx-landing'));
        }

        if (isset($data['error']) && (int) $data['error'] !== 0) {
            LX_Zalo_Logger::log('error', 'profile_api_error', 'Zalo Graph API trả về lỗi.', [
                'http_code'  => $http_code,
                'zalo_error' => (string) $data['error'],
                'message'    => isset($data['message']) ? (string) $data['message'] : '',
            ]);
            return new WP_Error('zalo_profile_rejected', __('Không thể truy xuất thông tin tài khoản Zalo.', 'lx-landing'));
        }

        $zalo_id = isset($data['id']) ? trim((string) $data['id']) : '';
        if ($zalo_id === '') {
            LX_Zalo_Logger::log('error', 'profile_missing_id', 'Zalo Graph API không trả về định danh người dùng (id).', [
                'http_code' => $http_code,
            ]);
            return new WP_Error('zalo_missing_id', __('Không nhận được mã định danh người dùng từ Zalo.', 'lx-landing'));
        }

        $email = '';
        if (!empty($data['email']) && is_email((string) $data['email'])) {
            $email = sanitize_email((string) $data['email']);
        }

        $phone = '';
        if (!empty($data['phone'])) {
            $phone = sanitize_text_field((string) $data['phone']);
        }

        return [
            'id'    => sanitize_text_field($zalo_id),
            'name'  => isset($data['name']) ? sanitize_text_field((string) $data['name']) : '',
            'email' => $email,
            'phone' => $phone,
        ];
    }

    /**
     * Làm sạch danh sách fields truyền lên Graph API và đảm bảo luôn có `id`.
     *
     * @param string $fields
     * @return string
     */
    private static function sanitize_fields_param($fields)
    {
        $fields = preg_replace('/[^a-zA-Z0-9_.,()]/', '', (string) $fields);
        $parts  = array_filter(array_map('trim', explode(',', $fields)));

        if (!in_array('id', $parts, true)) {
            array_unshift($parts, 'id');
        }
        if (empty($parts)) {
            $parts = ['id', 'name'];
        }

        return implode(',', array_unique($parts));
    }
}
