<?php
/**
 * LX Kit Pro — Zalo Login Safe Logger
 *
 * Ghi log lỗi OAuth/API ở mức cần thiết, tự động che giấu mọi thông tin nhạy cảm
 * (App Secret, Access Token, Refresh Token, Code Verifier, Authorization Code).
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Zalo_Logger
{
    const OPTION_LOGS = 'lx_zalo_login_logs';
    const MAX_ENTRIES = 50;

    /**
     * Ghi nhận một sự kiện lỗi / cảnh báo đã được làm sạch dữ liệu nhạy cảm.
     *
     * @param string $level   error|warning|info
     * @param string $code    Mã lỗi ngắn gọn
     * @param string $message Thông báo lỗi
     * @param array  $context Ngữ cảnh bổ sung (sẽ tự động redact các key nhạy cảm)
     */
    public static function log($level, $code, $message, array $context = [])
    {
        $level = in_array($level, ['error', 'warning', 'info'], true) ? $level : 'error';
        $code  = sanitize_key((string) $code);
        if ($code === '') {
            $code = 'zalo_error';
        }

        $safe_message = self::redact_string((string) $message);
        $safe_context = self::redact_array($context);

        $entry = [
            'time'    => wp_date('Y-m-d H:i:s'),
            'level'   => $level,
            'code'    => $code,
            'message' => mb_substr($safe_message, 0, 500, 'UTF-8'),
            'context' => $safe_context,
        ];

        $logs = get_option(self::OPTION_LOGS, []);
        if (!is_array($logs)) {
            $logs = [];
        }

        array_unshift($logs, $entry);
        if (count($logs) > self::MAX_ENTRIES) {
            $logs = array_slice($logs, 0, self::MAX_ENTRIES);
        }

        update_option(self::OPTION_LOGS, $logs, false);

        if (defined('WP_DEBUG') && WP_DEBUG && $level === 'error') {
            $ctx_str = !empty($safe_context) ? ' | ' . wp_json_encode($safe_context) : '';
            error_log('[LX Zalo Login][' . $code . '] ' . $safe_message . $ctx_str);
        }
    }

    /**
     * Lấy danh sách log gần nhất.
     *
     * @return array
     */
    public static function get_logs()
    {
        $logs = get_option(self::OPTION_LOGS, []);
        return is_array($logs) ? $logs : [];
    }

    /**
     * Xóa toàn bộ log lỗi Zalo Login.
     */
    public static function clear_logs()
    {
        delete_option(self::OPTION_LOGS);
    }

    /**
     * Đệ quy che giấu giá trị của các khóa nhạy cảm trong context.
     *
     * @param array $data
     * @return array
     */
    public static function redact_array(array $data)
    {
        $out = [];
        foreach ($data as $k => $v) {
            $key_str = (string) $k;
            if (preg_match('/secret|token|verifier|password|authorization|cookie|auth_code|client_secret/i', $key_str)) {
                $out[$key_str] = '[REDACTED]';
                continue;
            }
            if (is_array($v)) {
                $out[$key_str] = self::redact_array($v);
            } elseif (is_scalar($v) || $v === null) {
                $out[$key_str] = self::redact_string((string) $v);
            } else {
                $out[$key_str] = '[OBJECT]';
            }
        }
        return $out;
    }

    /**
     * Che giấu các mẫu token / secret có thể xuất hiện trong chuỗi thông báo lỗi.
     *
     * @param string $text
     * @return string
     */
    public static function redact_string($text)
    {
        $text = (string) $text;
        $text = preg_replace('/(access_token|refresh_token|secret_key|app_secret|code_verifier|authorization|bearer)\s*[:=]\s*[^\s,&"\']+/i', '$1=[REDACTED]', $text);
        return trim(wp_strip_all_tags($text));
    }
}
