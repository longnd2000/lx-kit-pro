<?php
/**
 * LX Kit Pro — Fallback Helpers (Standalone Safety for Flatsome / Elementor / Custom Themes)
 *
 * Đăng ký ở hook after_setup_theme (priority 5) — sau khi theme hiện tại đã nạp
 * functions.php — để tự động nhường quyền nếu theme LX Landing đã khai báo,
 * đồng thời giúp LX Kit Pro chạy độc lập hoàn toàn trên Flatsome, Elementor hoặc theme bất kỳ.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('lx_kit/save_post', function ($post_id) {
    if ($post_id === 'options' && function_exists('lx_clear_gemini_model_bans')) {
        lx_clear_gemini_model_bans();
    }
}, 25);

add_action('after_setup_theme', 'lx_kit_pro_register_fallback_helpers', 5);
function lx_kit_pro_register_fallback_helpers()
{
    if (!function_exists('lx_get_field')) {
        function lx_get_field($selector, $post_id = false, $format_value = true)
        {
            return lx_kit_get_field($selector, $post_id, true);
        }
    }

    if (!function_exists('lx_clone_fields_for_multilingual')) {
        function lx_clone_fields_for_multilingual(array $fields): array
        {
            return $fields;
        }
    }

    if (!function_exists('lx_get_default_gemini_models')) {
        function lx_get_default_gemini_models()
        {
            return [
                'gemini-3.5-flash-lite',
                'gemini-3.1-flash-lite',
                'gemini-flash-lite-latest',
                'gemini-2.5-flash',
                'gemini-3-flash-preview',
                'gemini-3.6-flash',
                'gemini-3.5-flash',
                'gemini-4-hydrogen',
            ];
        }
    }

    if (!function_exists('lx_get_gemini_models')) {
        function lx_get_gemini_models()
        {
            return lx_get_default_gemini_models();
        }
    }

    if (!function_exists('lx_get_gemini_api_keys')) {
        function lx_get_gemini_api_keys()
        {
            $raw  = get_option('options_lx_global_ai_keys', '');
            $keys = array_values(array_filter(array_map('trim', preg_split('/[\r\n]+/', (string) $raw))));
            return $keys;
        }
    }

    if (!function_exists('lx_clear_gemini_model_bans')) {
        function lx_clear_gemini_model_bans()
        {
            global $wpdb;
            if (!isset($wpdb)) {
                return;
            }
            $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_lx_gemini_ban_%' OR option_name LIKE '_transient_timeout_lx_gemini_ban_%'");
        }
    }

    if (!function_exists('lx_get_global_ai_knowledge')) {
        function lx_get_global_ai_knowledge()
        {
            $raw = get_option('options_lx_global_ai_system_prompt', '');
            return is_string($raw) ? trim($raw) : '';
        }
    }

    if (!function_exists('lx_get_global_ai_system_instruction')) {
        function lx_get_global_ai_system_instruction()
        {
            $knowledge = lx_get_global_ai_knowledge();
            if ($knowledge === '') {
                return '';
            }
            return "=== KIẾN THỨC NỀN TẢNG DOANH NGHIỆP / WEBSITE (BẮT BUỘC TUÂN THỦ) ===\n"
                . $knowledge . "\n"
                . "=== HẾT KIẾN THỨC NỀN ===";
        }
    }

    if (!function_exists('lx_gemini_generate_text')) {
        function lx_gemini_generate_text($api_keys, $payload, $args = [])
        {
            $api_keys = is_array($api_keys) ? array_values(array_filter(array_map('trim', $api_keys))) : [];
            if (empty($api_keys)) {
                return ['success' => false, 'text' => '', 'model' => '', 'error' => 'Chưa cấu hình Gemini API Key.'];
            }

            $models  = !empty($args['models']) && is_array($args['models']) ? $args['models'] : lx_get_gemini_models();
            $timeout = !empty($args['timeout']) ? (int) $args['timeout'] : 45;

            if (!empty($args['inject_global_knowledge'])) {
                $sys = lx_get_global_ai_system_instruction();
                if ($sys !== '' && empty($payload['systemInstruction'])) {
                    $payload['systemInstruction'] = ['parts' => [['text' => $sys]]];
                }
            }

            $last_error = 'Gemini API request failed.';
            foreach ($api_keys as $key) {
                foreach ($models as $model) {
                    $ban_key = 'lx_gemini_ban_' . md5($key . '|' . $model);
                    if (get_transient($ban_key)) {
                        continue;
                    }

                    $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent?key=' . rawurlencode($key);
                    $res = wp_remote_post($url, [
                        'headers' => ['Content-Type' => 'application/json'],
                        'body'    => wp_json_encode($payload),
                        'timeout' => $timeout,
                    ]);

                    if (is_wp_error($res)) {
                        $last_error = $res->get_error_message();
                        continue;
                    }

                    $code = wp_remote_retrieve_response_code($res);
                    $body = json_decode(wp_remote_retrieve_body($res), true);

                    if ($code === 200 && !empty($body['candidates'][0]['content']['parts'][0]['text'])) {
                        return [
                            'success' => true,
                            'text'    => (string) $body['candidates'][0]['content']['parts'][0]['text'],
                            'model'   => $model,
                            'error'   => '',
                        ];
                    }

                    $msg        = isset($body['error']['message']) ? (string) $body['error']['message'] : ('HTTP ' . $code);
                    $last_error = $msg;
                    if (in_array($code, [400, 403, 404, 429], true)) {
                        set_transient($ban_key, 1, 15 * MINUTE_IN_SECONDS);
                    }
                }
            }

            return ['success' => false, 'text' => '', 'model' => '', 'error' => $last_error];
        }
    }

    if (!function_exists('lx_import_media_from_file')) {
        function lx_import_media_from_file($file_path, $title = '', $parent_post_id = 0)
        {
            if (!file_exists($file_path)) {
                return new WP_Error('file_not_found', 'File không tồn tại: ' . $file_path);
            }

            $upload_dir       = wp_upload_dir();
            $file_name        = basename($file_path);
            $unique_file_name = wp_unique_filename($upload_dir['path'], $file_name);
            $dest_file        = $upload_dir['path'] . '/' . $unique_file_name;

            if (!@copy($file_path, $dest_file)) {
                return new WP_Error('copy_failed', 'Không thể sao chép file: ' . $dest_file);
            }

            $file_type        = wp_check_filetype($dest_file, null);
            $mime_type        = !empty($file_type['type']) ? $file_type['type'] : 'image/jpeg';
            $attachment_title = !empty($title) ? sanitize_text_field($title) : sanitize_file_name(pathinfo($file_name, PATHINFO_FILENAME));

            $attachment_id = wp_insert_attachment([
                'guid'           => $upload_dir['url'] . '/' . $unique_file_name,
                'post_mime_type' => $mime_type,
                'post_title'     => $attachment_title,
                'post_content'   => '',
                'post_status'    => 'inherit',
            ], $dest_file, $parent_post_id);

            if (is_wp_error($attachment_id)) {
                return $attachment_id;
            }

            require_once ABSPATH . 'wp-admin/includes/image.php';
            $attach_data = wp_generate_attachment_metadata($attachment_id, $dest_file);
            if (!empty($attach_data)) {
                wp_update_attachment_metadata($attachment_id, $attach_data);
            }
            if (!empty($title)) {
                update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($title));
            }

            return $attachment_id;
        }
    }

    if (!function_exists('lx_get_company_info')) {
        function lx_get_company_info()
        {
            $name = (string) get_option('options_lx_company_name', get_bloginfo('name'));
            if ($name === '') {
                $name = (string) get_bloginfo('name');
            }
            return [
                'name'            => $name,
                'legal_name'      => (string) get_option('options_lx_company_legal_name', ''),
                'slogan'          => (string) get_option('options_lx_company_slogan', ''),
                'short_desc'      => (string) get_option('options_lx_company_short_desc', ''),
                'logo_url'        => '',
                'tax_id'          => (string) get_option('options_lx_company_tax_id', ''),
                'copyright'       => (string) get_option('options_lx_company_copyright', '&copy; ' . date('Y') . ' ' . $name),
                'hotline'         => (string) get_option('options_lx_company_hotline', ''),
                'phone_secondary' => (string) get_option('options_lx_company_phone_secondary', ''),
                'zalo'            => (string) get_option('options_lx_company_zalo', ''),
                'zalo_url'        => '',
                'email'           => (string) get_option('options_lx_company_email', get_option('admin_email')),
                'email_support'   => (string) get_option('options_lx_company_email_support', ''),
                'website'         => (string) get_option('options_lx_company_website', home_url('/')),
                'address'         => (string) get_option('options_lx_company_address', ''),
                'hours'           => (string) get_option('options_lx_company_hours', ''),
                'bank_code'       => (string) get_option('options_lx_company_bank_name', ''),
                'bank_name'       => (string) get_option('options_lx_company_bank_name', ''),
                'bank_account'    => (string) get_option('options_lx_company_bank_account', ''),
                'bank_owner'      => (string) get_option('options_lx_company_bank_owner', ''),
            ];
        }
    }

    if (!function_exists('lx_generate_vietqr_url')) {
        function lx_generate_vietqr_url($amount = 0, $add_info = '', $template = 'compact2')
        {
            return '';
        }
    }

    if (!function_exists('lx_extract_post_ai_context')) {
        function lx_extract_post_ai_context($post_id = 0, $options = [])
        {
            $post_id = (int) $post_id;
            if ($post_id <= 0) {
                return '';
            }
            $post = get_post($post_id);
            if (!$post) {
                return '';
            }
            $parts   = [];
            $parts[] = 'Tiêu đề: ' . wp_strip_all_tags((string) $post->post_title);
            $excerpt = trim(wp_strip_all_tags((string) $post->post_excerpt));
            if ($excerpt !== '') {
                $parts[] = 'Tóm tắt: ' . $excerpt;
            }
            $content = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags(strip_shortcodes((string) $post->post_content))));
            if ($content !== '') {
                $parts[] = 'Nội dung: ' . mb_substr($content, 0, 2500, 'UTF-8');
            }
            return implode("\n", $parts);
        }
    }
}

/**
 * Kiểm tra có nên ẩn form đăng nhập/đăng ký mặc định của WooCommerce để chỉ dùng Google / Zalo hay không.
 *
 * @return bool
 */
function lx_kit_woo_should_hide_default_login()
{
    if (is_admin() || is_user_logged_in() || !class_exists('WooCommerce')) {
        return false;
    }

    if (!function_exists('lx_kit_get_field') || !function_exists('lx_kit_is_module_enabled')) {
        return false;
    }

    if (!lx_kit_get_field('lx_woo_hide_default_login_form', 'option')) {
        return false;
    }

    $google_ready = lx_kit_is_module_enabled('woo_google_login')
        && (bool) lx_kit_get_field('lx_woo_enable_google_login', 'option')
        && trim((string) lx_kit_get_field('lx_woo_google_client_id', 'option')) !== ''
        && trim((string) lx_kit_get_field('lx_woo_google_client_secret', 'option')) !== '';

    $zalo_ready = lx_kit_is_module_enabled('zalo_login')
        && class_exists('LX_Zalo_OAuth_Controller')
        && LX_Zalo_OAuth_Controller::is_enabled();

    return $google_ready || $zalo_ready;
}

add_filter('body_class', function ($classes) {
    if (lx_kit_woo_should_hide_default_login()) {
        $classes[] = 'lx-woo-social-only-login';
    }
    return $classes;
});

add_action('wp_head', function () {
    if (!lx_kit_woo_should_hide_default_login()) {
        return;
    }
    ?>
    <style id="lx-woo-social-only-login-css">
        body.lx-woo-social-only-login form.woocommerce-form-login .woocommerce-form-row,
        body.lx-woo-social-only-login form.woocommerce-form-login .form-row,
        body.lx-woo-social-only-login form.woocommerce-form-login .woocommerce-form-login__rememberme,
        body.lx-woo-social-only-login form.woocommerce-form-login .woocommerce-form-login__submit,
        body.lx-woo-social-only-login form.woocommerce-form-login .lost_password,
        body.lx-woo-social-only-login form.woocommerce-form-login .lx-cerber-recaptcha-wrap,
        body.lx-woo-social-only-login form.woocommerce-form-login button[name="login"],
        body.lx-woo-social-only-login form.woocommerce-form-login .lx_google_separator,
        body.lx-woo-social-only-login form.woocommerce-form-login .lx_zalo_separator,
        body.lx-woo-social-only-login form.woocommerce-form-login .lx_form_group,
        body.lx-woo-social-only-login form.woocommerce-form-login .lx_login_meta,
        body.lx-woo-social-only-login form.woocommerce-form-login .lx_submit_row,
        body.lx-woo-social-only-login form.woocommerce-form-login .lx_form_switch,
        body.lx-woo-social-only-login #lx_register_form,
        body.lx-woo-social-only-login #customer_login .u-column2,
        body.lx-woo-social-only-login #customer_login .col-2,
        body.lx-woo-social-only-login form.woocommerce-form-register {
            display: none !important;
        }
        body.lx-woo-social-only-login #customer_login {
            display: block !important;
        }
        body.lx-woo-social-only-login #customer_login .u-column1,
        body.lx-woo-social-only-login #customer_login .col-1 {
            float: none !important;
            width: 100% !important;
            max-width: 460px !important;
            margin: 0 auto !important;
        }
    </style>
    <?php
}, 90);
