<?php
/**
 * Trợ lý AI Tư vấn 24/7 - Thu Lead qua Popup Form Contact (ACF-Free Compatible)
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Kiểm tra tính năng thu Lead qua Popup Form có đang bật hay không.
 *
 * @return bool
 */
function lx_chatbot_is_lead_popup_enabled()
{
    $bot_enabled = function_exists('lx_conv_get_opt')
        ? (bool) lx_conv_get_opt('lx_chatbot_enabled', false)
        : (bool) get_option('options_lx_chatbot_enabled', false);

    if (!$bot_enabled) {
        return false;
    }

    $popup_enabled = function_exists('lx_conv_get_opt')
        ? lx_conv_get_opt('lx_chatbot_enable_lead_popup', true)
        : get_option('options_lx_chatbot_enable_lead_popup', true);

    return ($popup_enabled === null || $popup_enabled === '') ? true : (bool) $popup_enabled;
}

/**
 * Lấy danh sách gợi ý câu hỏi nhanh hiển thị trong khung chat.
 *
 * @return array
 */
function lx_chatbot_get_quick_prompts()
{
    $default = __("Tư vấn giải pháp phù hợp\nXem bảng giá & quy trình\nĐăng ký tư vấn ngay", 'lx-landing');
    $raw = function_exists('lx_conv_get_opt')
        ? lx_conv_get_opt('lx_chatbot_quick_prompts', $default)
        : $default;

    $lines   = preg_split('/\r\n|\r|\n/', (string) $raw);
    $prompts = [];
    if (is_array($lines)) {
        foreach ($lines as $line) {
            $clean = trim($line);
            if ($clean !== '') {
                $prompts[] = $clean;
            }
            if (count($prompts) >= 6) {
                break;
            }
        }
    }

    return $prompts;
}

/**
 * Cấu hình Form Contact mặc định (lx_form -> CF7) dành cho Trợ lý AI thu Lead.
 *
 * @return array
 */
function lx_chatbot_get_default_form_config()
{
    return [
        'title'            => __('Form Thu Lead Trợ Lý AI 24/7', 'lx-landing'),
        'custom_title'     => '',
        'description'      => '',
        'style'            => 'v2',
        'submit_text'      => __('Gửi thông tin tư vấn', 'lx-landing'),
        'enable_countdown' => 0,
        'skip_mail'        => 0,
        'fields'           => [
            [
                'label'       => __('Họ và tên', 'lx-landing'),
                'type'        => 'text',
                'placeholder' => __('Nhập họ và tên của bạn', 'lx-landing'),
                'required'    => 1,
                'width'       => '12',
                'icon'        => 'fas fa-user',
            ],
            [
                'label'       => __('Số điện thoại', 'lx-landing'),
                'type'        => 'tel',
                'placeholder' => __('Nhập số điện thoại / Zalo liên hệ', 'lx-landing'),
                'required'    => 1,
                'width'       => '12',
                'icon'        => 'fas fa-phone',
            ],
            [
                'label'       => __('Email', 'lx-landing'),
                'type'        => 'email',
                'placeholder' => __('Email (không bắt buộc)', 'lx-landing'),
                'required'    => 0,
                'width'       => '12',
                'icon'        => 'fas fa-envelope',
            ],
            [
                'label'       => __('Nhu cầu tư vấn', 'lx-landing'),
                'type'        => 'textarea',
                'placeholder' => __('Mô tả ngắn nhu cầu hoặc gói dịch vụ bạn đang quan tâm...', 'lx-landing'),
                'required'    => 0,
                'width'       => '12',
                'icon'        => 'fas fa-comment-dots',
            ],
        ],
    ];
}

/**
 * Tự động tạo/gắn Form Contact thu Lead trong Admin khi bật Chatbot mà chưa chọn Form.
 *
 * @param mixed $post_id Post ID hoặc 'options'.
 */
function lx_chatbot_ensure_default_contact_form_on_admin($post_id = '')
{
    if (!is_admin() || !class_exists('WPCF7') || !function_exists('lx_get_or_create_form_shortcode')) {
        return;
    }

    if ($post_id !== '' && is_string($post_id) && strpos($post_id, 'options') !== 0) {
        return;
    }

    if (!lx_chatbot_is_lead_popup_enabled()) {
        return;
    }

    $current_shortcode = function_exists('lx_conv_get_opt')
        ? trim((string) lx_conv_get_opt('lx_chatbot_contact_form', ''))
        : '';

    if ($current_shortcode !== '' && preg_match('/id=["\']?(\d+)/i', $current_shortcode, $m)) {
        $cf7_post = get_post((int) $m[1]);
        if ($cf7_post && $cf7_post->post_type === 'wpcf7_contact_form' && $cf7_post->post_status === 'publish') {
            return;
        }
    }

    $shortcode = lx_get_or_create_form_shortcode('lx-ai-chatbot-lead', lx_chatbot_get_default_form_config());
    if ($shortcode !== '') {
        if (function_exists('lx_kit_update_field')) {
            lx_kit_update_field('lx_chatbot_contact_form', $shortcode, 'option');
        } else {
            update_option('options_lx_chatbot_contact_form', $shortcode);
        }
    }
}
add_action('lx_kit/save_post', 'lx_chatbot_ensure_default_contact_form_on_admin', 25);
add_action('admin_init', function () {
    if (!current_user_can('manage_options') || wp_doing_ajax()) {
        return;
    }
    lx_chatbot_ensure_default_contact_form_on_admin('options');
}, 30);

/**
 * Lấy shortcode Contact Form 7 dùng cho Popup thu Lead (chỉ đọc DB ở frontend).
 *
 * @return string
 */
function lx_chatbot_resolve_contact_form_shortcode()
{
    if (!class_exists('WPCF7') || !lx_chatbot_is_lead_popup_enabled()) {
        return '';
    }

    $selected = function_exists('lx_conv_get_opt')
        ? trim((string) lx_conv_get_opt('lx_chatbot_contact_form', ''))
        : '';

    if ($selected !== '' && preg_match('/id=["\']?(\d+)/i', $selected, $m)) {
        $cf7_id = (int) $m[1];
        $post   = get_post($cf7_id);
        if ($post && $post->post_type === 'wpcf7_contact_form' && $post->post_status === 'publish') {
            return '[contact-form-7 id="' . $cf7_id . '"]';
        }
    }

    if (post_type_exists('lx_form')) {
        $dedicated = get_posts([
            'post_type'      => 'lx_form',
            'name'           => 'lx-ai-chatbot-lead',
            'post_status'    => 'publish',
            'posts_per_page' => 1,
            'fields'         => 'ids',
        ]);
        if (!empty($dedicated)) {
            $linked_cf7 = (int) get_post_meta((int) $dedicated[0], 'lx_linked_cf7_id', true);
            if ($linked_cf7 > 0) {
                $post = get_post($linked_cf7);
                if ($post && $post->post_type === 'wpcf7_contact_form' && $post->post_status === 'publish') {
                    return '[contact-form-7 id="' . $linked_cf7 . '"]';
                }
            }
        }
    }

    $q_args = [
        'post_type'      => 'wpcf7_contact_form',
        'post_status'    => 'publish',
        'posts_per_page' => 20,
        'orderby'        => 'ID',
        'order'          => 'DESC',
    ];
    if (
        function_exists('pll_current_language')
        && function_exists('pll_is_translated_post_type')
        && pll_is_translated_post_type('wpcf7_contact_form')
    ) {
        $curr_lang = pll_current_language();
        if (!empty($curr_lang)) {
            $q_args['lang'] = $curr_lang;
        }
    }

    $forms = get_posts($q_args);
    if (!empty($forms) && is_array($forms)) {
        foreach ($forms as $f) {
            $title_lower = mb_strtolower((string) $f->post_title, 'UTF-8');
            if (
                strpos($title_lower, 'liên hệ') !== false
                || strpos($title_lower, 'tư vấn') !== false
                || strpos($title_lower, 'contact') !== false
            ) {
                return '[contact-form-7 id="' . (int) $f->ID . '"]';
            }
        }
        return '[contact-form-7 id="' . (int) $forms[0]->ID . '"]';
    }

    return '';
}

/**
 * Lấy thông tin user đang đăng nhập (nếu có) để tự điền sẵn vào Popup Form.
 *
 * @return array
 */
function lx_chatbot_get_prefill_user_data()
{
    $data = [
        'name'  => '',
        'phone' => '',
        'email' => '',
    ];

    if (!is_user_logged_in()) {
        return $data;
    }

    $user_id = get_current_user_id();
    $user    = wp_get_current_user();

    $name = '';
    if ($user instanceof WP_User) {
        $name = trim($user->first_name . ' ' . $user->last_name);
        if ($name === '') {
            $name = (string) $user->display_name;
        }
        $data['email'] = (string) $user->user_email;
    }

    $meta_name = trim((string) get_user_meta($user_id, 'billing_first_name', true));
    if ($meta_name !== '') {
        $name = $meta_name;
    }

    $data['name']  = $name;
    $data['phone'] = trim((string) get_user_meta($user_id, 'billing_phone', true));

    return $data;
}

/**
 * Xóa cache danh sách Dịch vụ / Bảng giá khi cập nhật nội dung.
 */
function lx_chatbot_clear_services_cache($post_id = 0)
{
    if ($post_id && !in_array(get_post_type($post_id), ['lx_pricing', 'lx_service'], true)) {
        return;
    }

    global $wpdb;
    if (!isset($wpdb)) {
        return;
    }

    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_lx_chatbot_services_%' OR option_name LIKE '_transient_timeout_lx_chatbot_services_%'");
}
add_action('save_post_lx_pricing', 'lx_chatbot_clear_services_cache');
add_action('save_post_lx_service', 'lx_chatbot_clear_services_cache');
add_action('before_delete_post', 'lx_chatbot_clear_services_cache');

/**
 * Lấy danh mục Dịch vụ & Bảng giá (CPT) thực tế trên web để AI tư vấn chính xác.
 *
 * @return array
 */
function lx_chatbot_get_services_context()
{
    $lang      = function_exists('pll_current_language') ? (string) pll_current_language() : 'default';
    $cache_key = 'lx_chatbot_services_v1_' . sanitize_key($lang);
    $items     = get_transient($cache_key);

    if (!is_array($items)) {
        $items = [];
        foreach (['lx_pricing', 'lx_service'] as $cpt) {
            if (!post_type_exists($cpt)) {
                continue;
            }
            $cpt_args = [
                'post_type'      => $cpt,
                'post_status'    => 'publish',
                'posts_per_page' => 25,
                'orderby'        => ['menu_order' => 'ASC', 'date' => 'DESC'],
                'fields'         => 'ids',
                'no_found_rows'  => true,
            ];
            if ($lang !== '' && $lang !== 'default') {
                $cpt_args['lang'] = $lang;
            }
            $ids = get_posts($cpt_args);
            if (empty($ids)) {
                continue;
            }

            foreach ($ids as $cid) {
                $title = trim((string) get_the_title($cid));
                if ($title === '') {
                    continue;
                }
                $price_meta = '';
                if ($cpt === 'lx_pricing') {
                    $price_meta = trim((string) get_post_meta($cid, 'lx_pricing_price', true));
                } elseif ($cpt === 'lx_service') {
                    $price_meta = trim((string) get_post_meta($cid, 'lx_service_price', true));
                }
                $summary = wp_trim_words(wp_strip_all_tags((string) get_post_field('post_excerpt', $cid)), 20, '...');
                $items[] = [
                    'type'    => ($cpt === 'lx_pricing') ? __('Gói bảng giá', 'lx-landing') : __('Dịch vụ', 'lx-landing'),
                    'title'   => $title,
                    'price'   => $price_meta,
                    'summary' => $summary,
                ];
            }
        }

        set_transient($cache_key, $items, 15 * MINUTE_IN_SECONDS);
    }

    return $items;
}

/**
 * Helper trích xuất thông tin Lead từ dữ liệu Contact Form 7 đã submit.
 */
function lx_chatbot_extract_lead_from_cf7_data($posted_data)
{
    $result = [
        'name'  => '',
        'phone' => '',
        'email' => '',
        'note'  => '',
    ];

    if (!is_array($posted_data)) {
        return $result;
    }

    $consumed  = [];
    $name_keys = ['your-name', 'name', 'ho-ten', 'hoten', 'ho_ten', 'full-name', 'fullname', 'customer_name'];
    foreach ($posted_data as $k => $val) {
        $k_clean = str_replace(['lx_field_', '-', '_'], '', strtolower((string) $k));
        if (in_array($k, $name_keys, true) || strpos($k_clean, 'hovaten') !== false || strpos($k_clean, 'hoten') !== false || $k_clean === 'name' || $k_clean === 'fullname') {
            $raw            = is_array($val) ? reset($val) : $val;
            $result['name'] = sanitize_text_field((string) $raw);
            $consumed[]     = $k;
            break;
        }
    }

    $phone_keys = ['your-phone', 'phone', 'so-dien-thoai', 'sdt', 'tel', 'your-tel'];
    foreach ($posted_data as $k => $val) {
        if (in_array($k, $consumed, true)) {
            continue;
        }
        $k_clean = str_replace(['lx_field_', '-', '_'], '', strtolower((string) $k));
        if (in_array($k, $phone_keys, true) || strpos($k_clean, 'sodienthoai') !== false || strpos($k_clean, 'phone') !== false || strpos($k_clean, 'tel') !== false || strpos($k_clean, 'sdt') !== false) {
            $raw             = is_array($val) ? reset($val) : $val;
            $result['phone'] = sanitize_text_field((string) $raw);
            $consumed[]      = $k;
            break;
        }
    }

    $email_keys = ['your-email', 'email', 'mail'];
    foreach ($posted_data as $k => $val) {
        if (in_array($k, $consumed, true)) {
            continue;
        }
        $k_clean = str_replace(['lx_field_', '-', '_'], '', strtolower((string) $k));
        if (in_array($k, $email_keys, true) || strpos($k_clean, 'email') !== false || $k_clean === 'mail') {
            $raw             = is_array($val) ? reset($val) : $val;
            $result['email'] = sanitize_email((string) $raw);
            $consumed[]      = $k;
            break;
        }
    }

    $notes     = [];
    $skip_keys = ['_wpcf7', 'cfdb7_status', 'g-recaptcha-response', 'lx_show_success_popup', 'lx_page_id', 'lx_page_title', 'lx_page_url'];
    foreach ($posted_data as $k => $val) {
        if (in_array($k, $consumed, true) || in_array($k, $skip_keys, true) || strpos((string) $k, '_') === 0) {
            continue;
        }
        $str = is_array($val) ? implode(', ', $val) : trim((string) $val);
        if ($str !== '') {
            $notes[] = sanitize_textarea_field($str);
        }
    }
    $result['note'] = implode("\n", $notes);

    return $result;
}

/**
 * Xử lý tiếp nhận Lead từ Popup Form Contact mở bởi Trợ lý AI (trước CFDB7 & Mail).
 */
add_action('wpcf7_before_send_mail', 'lx_chatbot_handle_lead_before_send_mail', 5, 3);
function lx_chatbot_handle_lead_before_send_mail($contact_form, &$abort, $submission)
{
    $source = isset($_POST['lx_chatbot_source']) ? sanitize_text_field(wp_unslash($_POST['lx_chatbot_source'])) : '';
    if ($source !== 'ai_chatbot') {
        return;
    }

    if (!$submission && class_exists('WPCF7_Submission')) {
        $submission = WPCF7_Submission::get_instance();
    }
    if (!$submission) {
        return;
    }

    if (has_action('wpcf7_before_send_mail', 'lx_cf7_sales_create_order_from_form')) {
        remove_action('wpcf7_before_send_mail', 'lx_cf7_sales_create_order_from_form', 10);
    }

    $posted_data     = $submission->get_posted_data();
    $lead            = lx_chatbot_extract_lead_from_cf7_data($posted_data);
    $chat_transcript = isset($_POST['lx_chatbot_transcript']) ? sanitize_textarea_field(wp_unslash($_POST['lx_chatbot_transcript'])) : '';

    if (function_exists('lx_send_telegram_message')) {
        $tg_lines = [
            '🤖 <b>' . __('LEAD TƯ VẤN MỚI TỪ TRỢ LÝ AI 24/7', 'lx-landing') . '</b>',
            '👤 ' . __('Họ tên:', 'lx-landing') . ' ' . ($lead['name'] !== '' ? $lead['name'] : '—'),
            '📞 ' . __('SĐT:', 'lx-landing') . ' ' . ($lead['phone'] !== '' ? $lead['phone'] : '—'),
        ];
        if ($lead['email'] !== '') {
            $tg_lines[] = '✉️ Email: ' . $lead['email'];
        }
        if ($lead['note'] !== '') {
            $tg_lines[] = '📝 ' . __('Nhu cầu:', 'lx-landing') . ' ' . $lead['note'];
        }
        lx_send_telegram_message(implode("\n", $tg_lines));
    }

    $GLOBALS['lx_chatbot_lead_context'] = [
        'name'            => $lead['name'],
        'phone'           => $lead['phone'],
        'email'           => $lead['email'],
        'note'            => $lead['note'],
        'chat_transcript' => $chat_transcript,
    ];
}

/**
 * Bổ sung thông tin nguồn Trợ lý AI & Tóm tắt tư vấn vào CFDB7 Inbox.
 */
add_filter('cfdb7_before_save_data', 'lx_chatbot_enrich_cfdb7_lead_data', 20, 1);
function lx_chatbot_enrich_cfdb7_lead_data($form_data)
{
    if (empty($GLOBALS['lx_chatbot_lead_context']) || !is_array($GLOBALS['lx_chatbot_lead_context'])) {
        return $form_data;
    }

    $ctx                              = $GLOBALS['lx_chatbot_lead_context'];
    $form_data['nguon_lead']          = __('Trợ lý AI 24/7', 'lx-landing');
    if (!empty($ctx['chat_transcript'])) {
        $form_data['tom_tat_tu_van_ai'] = $ctx['chat_transcript'];
    }

    return $form_data;
}

/**
 * Bổ sung tóm tắt hội thoại AI vào nội dung Email Contact Form 7 gửi Admin.
 */
add_filter('wpcf7_mail_components', 'lx_chatbot_enrich_cf7_lead_mail', 20, 3);
function lx_chatbot_enrich_cf7_lead_mail($components, $contact_form, $mail)
{
    if (empty($GLOBALS['lx_chatbot_lead_context']) || !is_array($GLOBALS['lx_chatbot_lead_context']) || !is_array($components)) {
        return $components;
    }

    $ctx         = $GLOBALS['lx_chatbot_lead_context'];
    $extra_lines = [
        '',
        '--------------------------------------------------',
        __('Nguồn tiếp nhận: Trợ lý AI 24/7 (Popup Form)', 'lx-landing'),
    ];

    if (!empty($ctx['chat_transcript'])) {
        $extra_lines[] = __('Tóm tắt hội thoại AI:', 'lx-landing') . "\n" . $ctx['chat_transcript'];
    }

    $extra_text = implode("\n", $extra_lines);
    if (isset($components['body'])) {
        $is_html             = (strpos($components['body'], '<br') !== false || strpos($components['body'], '</p>') !== false);
        $components['body'] .= $is_html ? nl2br(htmlspecialchars($extra_text, ENT_QUOTES, 'UTF-8')) : $extra_text;
    }

    return $components;
}

/**
 * Gắn cờ phản hồi về JS khi Lead Form gửi thành công từ Popup Trợ lý AI.
 */
add_filter('wpcf7_feedback_response', 'lx_chatbot_attach_lead_feedback', 20, 2);
function lx_chatbot_attach_lead_feedback($response, $result)
{
    if (!empty($GLOBALS['lx_chatbot_lead_context']) && is_array($GLOBALS['lx_chatbot_lead_context']) && is_array($response)) {
        $response['lx_chatbot_lead_saved'] = true;
    }

    return $response;
}
