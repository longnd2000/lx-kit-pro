<?php
/**
 * Contact Form 7 Sync Logic
 * Automatically creates/updates CF7 forms from LX Form posts.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('write_log')) {
    function write_log($log, $prefix = '') {
        if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
            $msg = is_array($log) || is_object($log) ? print_r($log, true) : (string) $log;
            error_log(($prefix ? "[{$prefix}] " : '') . $msg);
        }
    }
}

if (!function_exists('lx_form_get_field')) {
    function lx_form_get_field($selector, $post_id = false) {
        if (function_exists('lx_kit_get_field')) {
            $val = lx_kit_get_field($selector, $post_id, true);
            if ($val !== null && $val !== '' && $val !== false) {
                return $val;
            }
        }
        if (function_exists('get_field')) {
            return get_field($selector, $post_id);
        }
        if (is_numeric($post_id)) {
            return get_post_meta((int) $post_id, $selector, true);
        }
        return null;
    }
}

if (class_exists('WPCF7')) {
    add_action('lx_kit/save_post', 'lx_sync_to_cf7_acf_hook', 20);
    add_action('lx_kit/save_post', 'lx_auto_translate_lx_form_on_save', 99);
    add_action('acf/save_post', 'lx_sync_to_cf7_acf_hook', 20);
    add_action('acf/save_post', 'lx_auto_translate_lx_form_on_save', 99);
    add_action('transition_post_status', 'lx_handle_form_status_change', 10, 3);
    add_action('before_delete_post', 'lx_delete_linked_cf7');
    add_filter('manage_lx_form_posts_columns', 'lx_add_cf7_column');
    add_action('manage_lx_form_posts_custom_column', 'lx_display_cf7_column', 10, 2);
    add_action('add_meta_boxes', 'lx_add_form_meta_box');
    // add_action('admin_notices', 'lx_cf7_admin_notice'); // Disabled as per user request to access CF7 directly
}

function lx_translate_text_gtx($text, $target_lang) {
    $text = is_string($text) ? trim($text) : '';
    if ($text === '' || $target_lang === '') {
        return $text;
    }

    $cache_key = 'lx_gtx_' . md5($target_lang . '|' . $text);
    $cached = get_transient($cache_key);
    if ($cached !== false) {
        return $cached;
    }

    $url = add_query_arg([
        'client' => 'gtx',
        'sl'     => 'auto',
        'tl'     => $target_lang,
        'dt'     => 't',
        'q'      => $text,
    ], 'https://translate.googleapis.com/translate_a/single');

    $response = wp_remote_get($url, ['timeout' => 15]);
    if (is_wp_error($response)) {
        $GLOBALS['lx_last_gtx_translate_error'] = $response->get_error_message();
        return $text;
    }

    $status_code = wp_remote_retrieve_response_code($response);
    if ($status_code < 200 || $status_code >= 300) {
        $GLOBALS['lx_last_gtx_translate_error'] = 'HTTP ' . $status_code;
        return $text;
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (empty($body[0]) || !is_array($body[0])) {
        $GLOBALS['lx_last_gtx_translate_error'] = 'Invalid translate response';
        return $text;
    }

    $translated = '';
    foreach ($body[0] as $part) {
        if (isset($part[0])) {
            $translated .= $part[0];
        }
    }

    $translated = trim($translated);
    if ($translated === '') {
        $GLOBALS['lx_last_gtx_translate_error'] = 'Empty translate response';
        return $text;
    }

    set_transient($cache_key, $translated, DAY_IN_SECONDS);
    return $translated;
}

function lx_translate_multiline_gtx($text, $target_lang) {
    $lines = preg_split('/\r\n|\r|\n/', (string) $text);
    $translated = [];
    foreach ($lines as $line) {
        $translated[] = trim($line) === '' ? $line : lx_translate_text_gtx($line, $target_lang);
    }
    return implode("\n", $translated);
}

function lx_translate_cf7_messages_array($messages, $target_lang) {
    if (!is_array($messages)) {
        return $messages;
    }

    foreach ($messages as $key => $value) {
        if (is_array($value)) {
            $messages[$key] = lx_translate_cf7_messages_array($value, $target_lang);
        } elseif (is_string($value) && trim($value) !== '') {
            $messages[$key] = lx_translate_text_gtx($value, $target_lang);
        }
    }

    return $messages;
}

function lx_get_global_ai_keys_for_translation() {
    $api_keys_str = get_option('options_lx_global_ai_keys');
    if (!$api_keys_str) {
        $api_keys_str = get_option('lx_post_demo_api_key');
    }

    return array_values(array_filter(array_map('trim', preg_split('/[\r\n]+/', (string) $api_keys_str))));
}

function lx_get_translation_language_label($target_lang) {
    $labels = [
        'en'    => 'English',
        'vi'    => 'Vietnamese',
        'ko'    => 'Korean',
        'ja'    => 'Japanese',
        'zh-CN' => 'Chinese Simplified',
        'zh-TW' => 'Chinese Traditional',
        'km'    => 'Khmer',
        'lo'    => 'Lao',
        'th'    => 'Thai',
        'id'    => 'Indonesian',
        'ms'    => 'Malay',
        'fr'    => 'French',
        'de'    => 'German',
        'ru'    => 'Russian',
        'es'    => 'Spanish',
        'it'    => 'Italian',
        'pt'    => 'Portuguese',
        'nl'    => 'Dutch',
        'ar'    => 'Arabic',
        'hi'    => 'Hindi',
    ];

    return isset($labels[$target_lang]) ? $labels[$target_lang] : $target_lang;
}

function lx_extract_json_object_from_text($text) {
    $text = trim((string) $text);
    $text = preg_replace('/^```(?:json)?\s*/i', '', $text);
    $text = preg_replace('/\s*```$/', '', $text);

    $decoded = json_decode($text, true);
    if (is_array($decoded)) {
        return $decoded;
    }

    $start = strpos($text, '{');
    $end = strrpos($text, '}');
    if ($start !== false && $end !== false && $end > $start) {
        $decoded = json_decode(substr($text, $start, $end - $start + 1), true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }

    return [];
}

function lx_translate_cf7_messages_with_ai($messages, $target_lang) {
    if (!function_exists('lx_gemini_generate_text')) {
        return [
            'success' => false,
            'messages' => $messages,
            'error' => 'Gemini helper unavailable',
            'model' => '',
        ];
    }

    $api_keys = lx_get_global_ai_keys_for_translation();
    if (empty($api_keys)) {
        return [
            'success' => false,
            'messages' => $messages,
            'error' => 'Gemini API key empty',
            'model' => '',
        ];
    }

    $target_label = lx_get_translation_language_label($target_lang);
    $prompt = "Translate this Contact Form 7 Messages JSON object to {$target_label} ({$target_lang}). "
        . "Return only valid JSON with exactly the same keys. Translate only the string values. "
        . "Do not add explanations, markdown, comments, or extra keys.\n\n"
        . wp_json_encode($messages, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $result = lx_gemini_generate_text($api_keys, [
        'contents' => [
            [
                'parts' => [
                    ['text' => $prompt],
                ],
            ],
        ],
        'generationConfig' => [
            'response_mime_type' => 'application/json',
            'temperature' => 0.1,
        ],
    ], [
        'timeout'                  => 45,
        'max_attempts'             => 6,
        'use_global_context'       => false,
        'require_global_knowledge' => false,
    ]);

    if (empty($result['success'])) {
        return [
            'success' => false,
            'messages' => $messages,
            'error' => isset($result['error']) ? $result['error'] : 'Gemini translation failed',
            'model' => isset($result['model']) ? $result['model'] : '',
        ];
    }

    $translated = lx_extract_json_object_from_text($result['text']);
    foreach ($messages as $key => $value) {
        if (!array_key_exists($key, $translated) || !is_string($translated[$key]) || trim($translated[$key]) === '') {
            return [
                'success' => false,
                'messages' => $messages,
                'error' => 'Gemini returned invalid messages JSON',
                'model' => isset($result['model']) ? $result['model'] : '',
            ];
        }
    }

    return [
        'success' => true,
        'messages' => array_intersect_key($translated, $messages),
        'error' => '',
        'model' => isset($result['model']) ? $result['model'] : '',
    ];
}

function lx_auto_translate_lx_form_on_save($post_id) {
    static $running = [];
    static $translated_posts = [];
    if (isset($running[$post_id])) {
        return;
    }
    if (isset($translated_posts[$post_id])) {
        return;
    }
    if (!is_numeric($post_id) || get_post_type($post_id) !== 'lx_form') {
        return;
    }

    $enabled = lx_form_get_field('lx_form_auto_translate', $post_id);
    $target_lang = lx_form_get_field('lx_form_language', $post_id);
    if (empty($enabled) || empty($target_lang)) {
        update_post_meta($post_id, '_lx_form_last_auto_translate_status', 'skipped: auto translate disabled or empty language');
        return;
    }

    $running[$post_id] = true;
    $GLOBALS['lx_last_gtx_translate_error'] = '';

    $linked_cf7_id = get_post_meta($post_id, 'lx_linked_cf7_id', true);
    if (!$linked_cf7_id || !get_post($linked_cf7_id)) {
        update_post_meta($post_id, '_lx_form_last_auto_translate_status', 'skipped: linked CF7 form not found');
        unset($running[$post_id]);
        return;
    }

    $contact_form = class_exists('WPCF7_ContactForm') ? WPCF7_ContactForm::get_instance($linked_cf7_id) : null;
    $messages = $contact_form ? $contact_form->prop('messages') : get_post_meta($linked_cf7_id, '_messages', true);
    if ((empty($messages) || !is_array($messages)) && function_exists('wpcf7_messages')) {
        $messages = [];
        foreach (wpcf7_messages() as $key => $message) {
            $messages[$key] = isset($message['default']) ? $message['default'] : '';
        }
    }

    if (!empty($messages) && is_array($messages)) {
        $ai_translation = lx_translate_cf7_messages_with_ai($messages, $target_lang);
        if (!empty($ai_translation['success'])) {
            $translated_messages = $ai_translation['messages'];
            update_post_meta($post_id, '_lx_form_last_auto_translate_model', $ai_translation['model']);
        } else {
            $translated_messages = lx_translate_cf7_messages_array($messages, $target_lang);
            if ($translated_messages === $messages) {
                $error = !empty($GLOBALS['lx_last_gtx_translate_error']) ? $GLOBALS['lx_last_gtx_translate_error'] : $ai_translation['error'];
                update_post_meta($post_id, '_lx_form_last_auto_translate_status', 'failed: ' . $error);
                unset($running[$post_id]);
                return;
            }
            update_post_meta($post_id, '_lx_form_last_auto_translate_model', 'google-translate-gtx');
        }

        if ($contact_form) {
            $contact_form->set_properties([
                'messages' => $translated_messages,
            ]);
            $contact_form->save();
        }
        update_post_meta($linked_cf7_id, '_messages', $translated_messages);

        update_post_meta($post_id, '_lx_form_last_auto_translated_lang', $target_lang);
        update_post_meta($post_id, '_lx_form_last_auto_translated_cf7_id', $linked_cf7_id);
        update_post_meta($post_id, '_lx_form_last_auto_translated_at', current_time('mysql'));
        update_post_meta($post_id, '_lx_form_last_auto_translate_status', 'success');
        $translated_posts[$post_id] = true;
    } else {
        update_post_meta($post_id, '_lx_form_last_auto_translate_status', 'skipped: CF7 messages empty');
    }

    unset($running[$post_id]);
}

/**
 * Hook for ACF to trigger sync after fields are saved.
 */
function lx_sync_to_cf7_acf_hook($post_id) {
    if (get_post_type($post_id) === 'lx_form') {
        lx_sync_to_cf7($post_id);
    }
}

/**
 * Sync LX Form to Contact Form 7 on save.
 */
function lx_sync_to_cf7($post_id) {
    static $synced_posts = [];
    if (in_array($post_id, $synced_posts)) return;
    $synced_posts[] = $post_id;

    if (!is_numeric($post_id)) return;
    if (get_post_type($post_id) !== 'lx_form' || get_post_status($post_id) !== 'publish') return;

    $post_title = get_the_title($post_id);
    $custom_title = lx_form_get_field('lx_form_custom_title', $post_id);
    $fields = lx_form_get_field('lx_form_fields', $post_id);
    $description = lx_form_get_field('lx_form_description', $post_id);
    $submit_text = lx_form_get_field('lx_form_submit_text', $post_id) ?: 'Nhận tư vấn ngay';
    $enable_terms = lx_form_get_field('lx_form_enable_terms', $post_id);
    $terms_content = lx_form_get_field('lx_form_terms_content', $post_id);
    $skip_mail = lx_form_get_field('lx_form_skip_mail', $post_id); // Tùy chọn Yes/No từ ACF
    $form_style = lx_form_get_field('lx_form_style', $post_id) ?: 'v1';
    
    // Đếm ngược (Countdown)
    $enable_countdown = lx_form_get_field('lx_form_enable_countdown', $post_id);
    $countdown_title  = lx_form_get_field('lx_form_countdown_title', $post_id) ?: 'Thời gian đăng ký còn lại:';
    $countdown_time   = lx_form_get_field('lx_form_countdown_time', $post_id);
    if (!is_numeric($countdown_time) || intval($countdown_time) <= 0) {
        $countdown_time = 15;
    }

    $cf7_content = '<div class="lx_form_ctf7 lx_form_style_' . esc_attr($form_style) . '">' . "\n";
    if (!empty($custom_title)) {
        $cf7_content .= '    <div class="lx_col_12"><h3 class="lx_form_title lx_wow_item">' . esc_html($custom_title) . '</h3></div>' . "\n\n";
    }

    if ($enable_countdown && !empty($countdown_time)) {
        $cf7_content .= '    <div class="lx_col_12 lx_form_countdown_wrap">' . "\n";
        if (!empty($countdown_title)) {
            $cf7_content .= '        <div class="lx_form_countdown_title lx_wow_item">' . esc_html($countdown_title) . '</div>' . "\n";
        }
        $cf7_content .= '        <div class="lx_form_countdown_timer" data-form-id="' . intval($post_id) . '" data-minutes="' . esc_attr($countdown_time) . '">' . "\n";
        $cf7_content .= '            <div class="countdown_item"><span class="countdown_num days">00</span><span class="countdown_lbl">Ngày</span></div>' . "\n";
        $cf7_content .= '            <div class="countdown_item"><span class="countdown_num hours">00</span><span class="countdown_lbl">Giờ</span></div>' . "\n";
        $cf7_content .= '            <div class="countdown_item"><span class="countdown_num minutes">00</span><span class="countdown_lbl">Phút</span></div>' . "\n";
        $cf7_content .= '            <div class="countdown_item"><span class="countdown_num seconds">00</span><span class="countdown_lbl">Giây</span></div>' . "\n";
        $cf7_content .= '        </div>' . "\n";
        $cf7_content .= '    </div>' . "\n\n";
    }

    $has_email = false;

    if ($fields) {
        foreach ($fields as $field) {
            $label = mb_strtoupper($field['label'], 'UTF-8');
            $type = $field['type'];
            if ($type === 'email') {
                $has_email = true;
            }
            $placeholder = $field['placeholder'];
            $required = $field['required'] ? '*' : '';
            $width = $field['width'] ?? '12';
            if ($form_style === 'v3') $width = '12';
            $name = 'lx_field_' . sanitize_title($field['label']);

            $icon_class = $field['icon'] ?? '';
            $icon_html = (!empty($icon_class) && $form_style === 'v3') ? '<i class="' . esc_attr($icon_class) . '"></i> ' : '';

            if ($type === 'file') {
                $cf7_content .= '    <div class="lx_col_' . $width . ($form_style === 'v3' ? ' lx_form_item_v3 lx_item_top' : '') . '">' . "\n";

                if ($form_style === 'v3') {
                    $cf7_content .= '        <div class="lx_form_item_inner">' . "\n";
                    $cf7_content .= '            <div class="lx_form_label_side">' . $icon_html . ' <span class="lx_label_text lx_wow_item">' . esc_html($label) . ($field['required'] ? ' <span class="required">*</span>' : '') . '</span></div>' . "\n";
                    $cf7_content .= '            <div class="lx_form_input_side">' . "\n";
                } else {
                    $cf7_content .= '        <span class="lx_label_text lx_wow_item"> ' . $icon_html . esc_html($label) . ($field['required'] ? ' <span class="required">*</span>' : '') . '</span>' . "\n";
                }

                $file_types = $field['file_types'] ?? [];
                $file_types_str = !empty($file_types) ? ' filetypes:' . implode('|', $file_types) : '';
                $display_types = implode(', ', array_map('ucfirst', $file_types));

                $size_limit = $field['file_size_limit'] ?? 5;
                $size_limit_str = ' limit:' . $size_limit . 'mb';
                
                $cf7_content .= '        <div class="lx_file_upload_box">' . "\n";
                $cf7_content .= '            <div class="lx_file_inner">' . "\n";
                $cf7_content .= '                <div class="lx_file_icon"></div>' . "\n";
                $cf7_content .= '                <p class="lx_wow_item">' . esc_html($display_types) . ' (< ' . $size_limit . 'MB) <span>Tải tệp lên</span></p>' . "\n";
                $cf7_content .= '            </div>' . "\n";
                $cf7_content .= '            [file' . $required . ' ' . $name . $file_types_str . $size_limit_str . ']' . "\n";
                $cf7_content .= '        </div>' . "\n";

                if ($form_style === 'v3') {
                    $cf7_content .= '            </div>' . "\n";
                    $cf7_content .= '        </div>' . "\n";
                }

                $cf7_content .= '    </div>' . "\n\n";
            } else {
                $is_standalone_field = ($type === 'product_select') || ($type === 'woo_products');

                $cf7_content .= '    <div class="lx_col_' . $width . ($form_style === 'v3' ? ' lx_form_item_v3' . ($type === 'textarea' ? ' lx_item_top' : '') : '') . '">' . "\n";
                
                if ($form_style === 'v3') {
                    $cf7_content .= '        <div class="lx_form_item_inner">' . "\n";
                    $cf7_content .= '            <div class="lx_form_label_side">' . $icon_html . ' <span class="lx_label_text lx_wow_item">' . esc_html($label) . ($field['required'] ? ' <span class="required">*</span>' : '') . '</span></div>' . "\n";
                    $cf7_content .= '            <div class="lx_form_input_side">' . "\n";
                } else {
                    if ($is_standalone_field) {
                        $cf7_content .= '        <span class="lx_label_text lx_wow_item">' . $icon_html . esc_html($label) . ($field['required'] ? ' <span class="required">*</span>' : '') . '</span>' . "\n";
                    } else {
                        $cf7_content .= '        <label class="lx_wow_item"> ' . $icon_html . esc_html($label) . ($field['required'] ? ' <span class="required">*</span>' : '') . "\n";
                    }
                }

                switch ($type) {
                    case 'woo_products':
                        $woo_layout     = 'checkbox_cards';
                        $woo_manual     = !empty($field['woo_manual_select']);
                        $woo_show_price = !isset($field['woo_show_price']) || !empty($field['woo_show_price']);

                        $tag_args = array();
                        $tag_args[] = $name;
                        $tag_args[] = 'layout:' . $woo_layout;

                        if ($woo_manual && !empty($field['woo_products_list'])) {
                            $selected_ids = is_array($field['woo_products_list']) ? $field['woo_products_list'] : explode(',', (string)$field['woo_products_list']);
                            $selected_ids = array_filter(array_map('intval', $selected_ids));
                            if (!empty($selected_ids)) {
                                $tag_args[] = 'include:' . implode(',', $selected_ids);
                            }
                        } else {
                            if (!empty($field['woo_category'])) {
                                $tag_args[] = 'category:' . trim($field['woo_category']);
                            }
                            $woo_limit = isset($field['woo_limit']) && is_numeric($field['woo_limit']) ? intval($field['woo_limit']) : -1;
                            if ($woo_limit > 0) {
                                $tag_args[] = 'limit:' . $woo_limit;
                            }
                        }

                        if (!$woo_show_price) {
                            $tag_args[] = 'no_price';
                        }
                        if (!empty($placeholder)) {
                            $tag_args[] = 'first_option:"' . esc_attr($placeholder) . '"';
                        }

                        $tag_prefix = $field['required'] ? 'lx_cf7_products*' : 'lx_cf7_products';
                        $cf7_content .= '                [' . $tag_prefix . ' ' . implode(' ', $tag_args) . ']' . "\n";
                        break;
                    case 'textarea':
                        $cf7_content .= '                [textarea' . $required . ' ' . $name . ' placeholder "' . esc_attr($placeholder) . '"]' . "\n";
                        break;
                    case 'select':
                        $options_arr = explode("\n", str_replace("\r", "", $field['options'] ?? ''));
                        $options_str = '"' . esc_attr($placeholder) . '"';
                        foreach ($options_arr as $opt) {
                            if (trim($opt)) $options_str .= ' "' . esc_attr(trim($opt)) . '"';
                        }
                        $cf7_content .= '                [select' . $required . ' ' . $name . ' first_as_label ' . $options_str . ']' . "\n";
                        break;
                    case 'tel':
                        $cf7_content .= '                [tel' . $required . ' ' . $name . ' placeholder "' . esc_attr($placeholder) . '"]' . "\n";
                        break;
                    case 'email':
                        $cf7_content .= '                [email' . $required . ' ' . $name . ' placeholder "' . esc_attr($placeholder) . '"]' . "\n";
                        break;
                    case 'date':
                        $date_attr = '';
                        $validation = $field['date_validation'] ?? '';
                        if ($validation === 'future') {
                            $date_attr = ' min:today';
                        } elseif ($validation === 'over_18') {
                            $date_attr = ' max:today-18years';
                        }
                        $cf7_content .= '                [date' . $required . ' ' . $name . $date_attr . ' placeholder "' . esc_attr($placeholder) . '"]' . "\n";
                        break;
                    case 'checkbox':
                        $options_arr = explode("\n", str_replace("\r", "", $field['options'] ?? ''));
                        $options_str = '';
                        foreach ($options_arr as $opt) {
                            if (trim($opt)) $options_str .= ' "' . esc_attr(trim($opt)) . '"';
                        }
                        $cf7_content .= '                [checkbox' . $required . ' ' . $name . ' use_label_element class:lx_checkbox_grid ' . $options_str . ']' . "\n";
                        break;
                    case 'radio':
                        $options_arr = explode("\n", str_replace("\r", "", $field['options'] ?? ''));
                        $options_str = '';
                        foreach ($options_arr as $opt) {
                            if (trim($opt)) $options_str .= ' "' . esc_attr(trim($opt)) . '"';
                        }
                        $cf7_content .= '                [radio ' . $name . ' use_label_element class:lx_radio_group ' . $options_str . ']' . "\n";
                        break;
                    case 'number':
                        $min = (isset($field['min_value']) && $field['min_value'] !== '') ? ' min:' . $field['min_value'] : '';
                        $max = (isset($field['max_value']) && $field['max_value'] !== '') ? ' max:' . $field['max_value'] : '';
                        $cf7_content .= '                [number' . $required . ' ' . $name . $min . $max . ' placeholder "' . esc_attr($placeholder) . '"]' . "\n";
                        break;
                    case 'product_select':
                        $products = isset($field['product_options']) && is_array($field['product_options']) ? $field['product_options'] : [];
                        
                        $cf7_content .= '                [hidden ' . $name . ' id:' . $name . ']' . "\n";
                        $cf7_content .= '                <div class="lx_product_select_wrap" data-target="#' . $name . '">' . "\n";
                        foreach ($products as $idx => $prod) {
                            $p_img = isset($prod['image']) ? esc_url($prod['image']) : '';
                            $p_name = isset($prod['name']) ? esc_attr($prod['name']) : '';
                            
                            $checked = ($idx === 0) ? ' checked' : ''; // Mặc định chọn cái đầu tiên
                            
                            $cf7_content .= '                    <div class="lx_ps_item">' . "\n";
                            $cf7_content .= '                        <label class="lx_ps_label">' . "\n";
                            $cf7_content .= '                            <input type="radio" name="lx_custom_' . $name . '" value="' . $p_name . '" class="lx_ps_radio"' . $checked . '>' . "\n";
                            $cf7_content .= '                            <span class="lx_ps_radio_custom"></span>' . "\n";
                            
                            $cf7_content .= '                            <div class="lx_ps_info">' . "\n";
                            if ($p_img) {
                                $cf7_content .= '                                <img src="' . $p_img . '" class="lx_ps_img" alt="">' . "\n";
                            }
                            $cf7_content .= '                                <div class="lx_ps_overlay"></div>' . "\n";
                            $cf7_content .= '                            </div>' . "\n";
                            
                            $cf7_content .= '                        </label>' . "\n";
                            $cf7_content .= '                    </div>' . "\n";
                        }
                        $cf7_content .= '                </div>' . "\n";
                        
                        $cf7_content .= '                <script>jQuery(document).ready(function($) {
                            var $wrap = $(".lx_product_select_wrap[data-target=\'#' . $name . '\']");
                            function syncVal() {
                                var val = $wrap.find("input[type=radio]:checked").val();
                                $("#' . $name . '").val(val).trigger("change");
                            }
                            syncVal(); // Init sync
                            $wrap.find("input[type=radio]").on("change", function() {
                                syncVal();
                            });
                        });</script>' . "\n";
                        break;
                    default:
                        $cf7_content .= '                [text' . $required . ' ' . $name . ' placeholder "' . esc_attr($placeholder) . '"]' . "\n";
                        break;
                }

                if ($form_style === 'v3') {
                    $cf7_content .= '            </div>' . "\n";
                    $cf7_content .= '        </div>' . "\n";
                } else {
                    if (!$is_standalone_field) {
                        $cf7_content .= '        </label>' . "\n";
                    }
                }
                $cf7_content .= '    </div>' . "\n\n";
            }
        }
    }

    if (!empty($description)) {
        $cf7_content .= '    <div class="lx_col_12"><p class="lx_form_note lx_wow_item">' . nl2br(esc_html($description)) . '</p></div>' . "\n\n";
    }

    if ($enable_terms && !empty($terms_content)) {
        $cf7_content .= '    <div class="lx_col_12 lx_form_terms_wrap">' . "\n";
        $cf7_content .= '        [acceptance lx_terms class:lx_acceptance] ' . $terms_content . ' [/acceptance]' . "\n";
        $cf7_content .= '    </div>' . "\n\n";
    }


    
    // Thêm các trường ẩn (hidden) để lưu thông tin trang
    $cf7_content .= '    [hidden lx_page_title]' . "\n";
    $cf7_content .= '    [hidden lx_page_url]' . "\n";
    $cf7_content .= '    [hidden lx_page_id]' . "\n\n";
    
    $cf7_content .= '    <div class="lx_col_12">[submit class:lx_wow_item "' . esc_attr($submit_text) . '"]</div>' . "\n\n";
    $cf7_content .= '    [response]' . "\n";
    
    $enable_redirect = lx_form_get_field('lx_form_enable_redirect', $post_id);
    $redirect_url = lx_form_get_field('lx_form_redirect_url', $post_id);
    if ($enable_redirect && !empty($redirect_url)) {
        $cf7_content .= '    <input type="hidden" class="lx_redirect_url" value="' . esc_url($redirect_url) . '" />' . "\n";
    }
    
    $enable_popup = lx_form_get_field('lx_form_enable_success_popup', $post_id);
    if ($enable_popup === '0' || $enable_popup === 0 || $enable_popup === false) {
        $cf7_content .= '    <input type="hidden" class="lx_show_success_popup" value="no" />' . "\n";
    } else {
        $cf7_content .= '    <input type="hidden" class="lx_show_success_popup" value="yes" />' . "\n";
        
        $popup_content = lx_form_get_field('lx_form_success_popup_content', $post_id);
        if (!empty($popup_content)) {
            $popup_content_minified = str_replace(array("\r", "\n"), '', $popup_content);
            $cf7_content .= '    <div class="lx_custom_success_popup_data" style="display:none;">' . $popup_content_minified . '</div>' . "\n";
        }
    }
    
    $cf7_content .= '</div>';

    $linked_cf7_id = get_post_meta($post_id, 'lx_linked_cf7_id', true);
    $cf7_post_data = [
        'post_title'   => '[LX Sync] ' . $post_title,
        'post_content' => $cf7_content,
        'post_status'  => 'publish',
        'post_type'    => 'wpcf7_contact_form',
    ];

    $additional_settings = "acceptance_as_validation: on";
    if ($skip_mail) {
        $additional_settings .= "\nskip_mail: on";
    }

    $domain = 'localhost';
    if (function_exists('home_url')) {
        $parsed_url = parse_url(home_url());
        $domain = isset($parsed_url['host']) ? str_replace('www.', '', $parsed_url['host']) : 'localhost';
    }
    $sender_str = '[_site_title] <wordpress@' . $domain . '>';
    $subject_str = $post_title . ' - [_site_title]';

    $target_cf7_id = 0;
    if ($linked_cf7_id && get_post($linked_cf7_id)) {
        $cf7_post_data['ID'] = $linked_cf7_id;
        wp_update_post($cf7_post_data);
        $target_cf7_id = $linked_cf7_id;
    } else {
        $target_cf7_id = wp_insert_post($cf7_post_data);
        update_post_meta($post_id, 'lx_linked_cf7_id', $target_cf7_id);
    }

    if ($target_cf7_id) {
        update_post_meta($target_cf7_id, '_form', $cf7_content);
        update_post_meta($target_cf7_id, '_additional_settings', $additional_settings);
        
        $mail_meta = get_post_meta($target_cf7_id, '_mail', true);
        if (!is_array($mail_meta)) {
            $mail_meta = [];
        }
        
        // Chỉ ghi đè 3 trường theo đúng yêu cầu
        $mail_meta['subject'] = $subject_str;
        $mail_meta['sender'] = $sender_str;
        $mail_meta['additional_headers'] = '';
        
        update_post_meta($target_cf7_id, '_mail', $mail_meta);

        lx_auto_translate_lx_form_on_save($post_id);
    }
}

/**
 * Add linked CF7 ID to LX Form list columns.
 */
function lx_add_cf7_column($columns) {
    $columns['cf7_shortcode'] = 'CF7 Shortcode';
    $columns['cfdb7_link'] = 'Lead Inbox';
    return $columns;
}

function lx_display_cf7_column($column, $post_id) {
    if ($column === 'cf7_shortcode') {
        $cf7_id = get_post_meta($post_id, 'lx_linked_cf7_id', true);
        if ($cf7_id) {
            echo '<code>[contact-form-7 id="' . $cf7_id . '"]</code>';
        } else {
            echo '<em>Chưa tạo</em>';
        }
    }
    
    if ($column === 'cfdb7_link') {
        $cf7_id = get_post_meta($post_id, 'lx_linked_cf7_id', true);
        if ($cf7_id) {
            $cfdb7_url = admin_url('admin.php?page=lx-kit-lead-inbox&fid=' . $cf7_id);
            echo '<a href="' . esc_url($cfdb7_url) . '" class="button button-small" target="_blank" style="display: inline-flex; align-items: center; gap: 4px; color: #2271b1;"><span class="dashicons dashicons-database" style="font-size: 14px; width: 14px; height: 14px; margin-top:2px;"></span> Xem Lead</a>';
        } else {
            echo '-';
        }
    }
}

/**
 * Add Meta Box to LX Form edit screen for quick access to CF7.
 */
function lx_add_form_meta_box() {
    add_meta_box(
        'lx_form_cf7_link',
        'Liên kết Contact Form 7',
        'lx_render_form_meta_box',
        'lx_form',
        'side',
        'high'
    );

    add_meta_box(
        'lx_form_google_sheet_guide',
        'Hướng dẫn & Mã Google Apps Script',
        'lx_render_google_sheet_guide_meta_box',
        'lx_form',
        'normal',
        'low'
    );
}

function lx_render_google_sheet_guide_meta_box($post) {
    ?>
    <style>
        #lx_form_google_sheet_guide { display: none; }
    </style>
    <div style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif; line-height: 1.5; color: #1d2327;">
        <p style="margin-top: 0; font-size: 14px; font-weight: 600; color: #2c3338;">
            Để tự động lưu dữ liệu điền Form sang Google Sheet, hãy thực hiện theo các bước sau:
        </p>
        
        <ol style="margin-left: 20px; margin-bottom: 20px; font-size: 13px;">
            <li style="margin-bottom: 8px;">Tạo một Google Sheet mới và đổi tên trang tính cần lưu dữ liệu thành <strong>Sheet1</strong>.</li>
            <li style="margin-bottom: 8px;">Trên thanh công cụ, chọn <strong>Tiện ích mở rộng (Extensions)</strong> &rarr; <strong>Apps Script</strong>.</li>
            <li style="margin-bottom: 8px;">Xóa hết mã mặc định rồi sao chép và dán đoạn mã Apps Script động phía dưới vào.</li>
            <li style="margin-bottom: 8px;">Nhấn <strong>Triển khai (Deploy)</strong> &rarr; <strong>Triển khai mới (New deployment)</strong>. Chọn cấu hình là <strong>Ứng dụng web (Web app)</strong>.</li>
            <li style="margin-bottom: 8px;">Thiết lập: <em>Thực thi dưới dạng (Execute as)</em>: <strong>Tôi (Me)</strong> và <em>Ai có quyền truy cập (Who has access)</em>: <strong>Mọi người (Anyone)</strong>.</li>
            <li style="margin-bottom: 8px;">Nhấn <strong>Triển khai</strong>, cấp quyền truy cập nếu được yêu cầu và <strong>Sao chép URL ứng dụng web</strong> dán vào ô cấu hình <strong>Google Sheet App Script URL</strong> bên trên.</li>
        </ol>

        <div style="margin-bottom: 10px; display: flex; align-items: center; justify-content: space-between;">
            <strong style="font-size: 13px;">Mã Google Apps Script (Bản chuẩn khớp định dạng của bạn):</strong>
            <button type="button" class="button button-secondary" id="lx-copy-script-btn" style="display: inline-flex; align-items: center; gap: 4px;">
                <span class="dashicons dashicons-admin-page" style="font-size: 16px; width: 16px; height: 16px; margin-top: 2px;"></span> Sao chép mã
            </button>
        </div>

        <?php
        $keys = [];
        
        $fields = lx_form_get_field('lx_form_fields', $post->ID);
        if (empty($fields) || !is_array($fields)) {
            $fields = [];
            $rows_count = get_post_meta($post->ID, 'lx_form_fields', true);
            if ($rows_count !== '') {
                $rows_count = intval($rows_count);
                for ($i = 0; $i < $rows_count; $i++) {
                    $fields[] = [
                        'label'   => get_post_meta($post->ID, 'lx_form_fields_' . $i . '_label', true),
                        'type'    => get_post_meta($post->ID, 'lx_form_fields_' . $i . '_type', true),
                        'options' => get_post_meta($post->ID, 'lx_form_fields_' . $i . '_options', true),
                    ];
                }
            }
        }

        if (!empty($fields) && is_array($fields)) {
            foreach ($fields as $field) {
                $label = isset($field['label']) ? trim($field['label']) : '';
                if (empty($label)) {
                    continue;
                }
                $type = isset($field['type']) ? $field['type'] : 'text';
                
                if ($type === 'checkbox') {
                    $options_str = isset($field['options']) ? $field['options'] : '';
                    $options_arr = explode("\n", str_replace("\r", "", $options_str));
                    foreach ($options_arr as $opt) {
                        $opt = trim($opt);
                        if (!empty($opt)) {
                            $slug = lx_slugify_vietnamese($opt);
                            if (empty($slug)) {
                                $slug = str_replace('-', '_', sanitize_title($opt));
                            }
                            $keys[] = $slug;
                        }
                    }
                } else {
                    $slug = lx_slugify_vietnamese($label);
                    if (empty($slug)) {
                        $slug = str_replace('-', '_', sanitize_title($label));
                    }
                    $keys[] = $slug;
                }
            }
        }

        // Thêm các trường hệ thống đứng trước "now"
        $keys[] = 'form_id';
        $keys[] = 'form_title';
        $keys[] = 'page_title';
        $keys[] = 'page_url';
        
        $new_row_lines = [];
        foreach ($keys as $k) {
            $new_row_lines[] = "      data." . $k . " || '',";
        }
        $new_row_lines[] = "      now // Thêm cột thời gian gửi";
        $new_row_js = implode("\n", $new_row_lines);
        
        $script_code = 'function doPost(e) {
  try {
    // Lấy dữ liệu từ POST
    var data = e.parameter;

    // Mở Sheet
    var sheet = SpreadsheetApp.getActiveSpreadsheet().getSheetByName(\'Sheet1\');

    // Lấy thời gian Việt Nam
    var now = new Date();

    // Chuẩn bị dữ liệu để thêm
    var newRow = [
' . $new_row_js . '
    ];

    // Thêm dòng vào Sheet
    sheet.appendRow(newRow);

    // Trả về thành công
    return ContentService
      .createTextOutput(JSON.stringify({"result":"success"}))
      .setMimeType(ContentService.MimeType.JSON);

  } catch(error) {
    return ContentService
      .createTextOutput(JSON.stringify({"result":"error", "message": error}))
      .setMimeType(ContentService.MimeType.JSON);
  }
}';
        ?>
        <textarea id="lx-google-apps-script-code" readonly style="width: 100%; height: 280px; font-family: monospace; font-size: 12px; background: #f6f7f7; border: 1px solid #dcdcde; padding: 10px; border-radius: 4px; box-sizing: border-box; resize: vertical;" onclick="this.select();"><?php echo esc_textarea($script_code); ?></textarea>

        <script>
        document.getElementById('lx-copy-script-btn').addEventListener('click', function() {
            var copyText = document.getElementById('lx-google-apps-script-code');
            copyText.select();
            copyText.setSelectionRange(0, 99999);
            navigator.clipboard.writeText(copyText.value).then(function() {
                var btn = document.getElementById('lx-copy-script-btn');
                var originalHtml = btn.innerHTML;
                btn.innerHTML = '<span class="dashicons dashicons-yes" style="font-size: 16px; width: 16px; height: 16px; margin-top: 2px; color: green;"></span> Đã sao chép!';
                btn.style.borderColor = 'green';
                setTimeout(function() {
                    btn.innerHTML = originalHtml;
                    btn.style.borderColor = '';
                }, 2000);
            }).catch(function(err) {
                alert('Không thể sao chép tự động: ' + err);
            });
        });

        jQuery(document).ready(function($) {
            function toggleGoogleSheetGuide() {
                var isEnabled = $('[data-name="lx_form_enable_google_sheet"] input[type="checkbox"]').prop('checked');
                
                if (isEnabled === undefined) {
                    isEnabled = $('input[name="acf[field_lx_form_enable_google_sheet]"]').val() == '1' 
                             || $('input[name="acf[field_lx_form_enable_google_sheet]"]').prop('checked');
                }
                
                if (isEnabled) {
                    $('#lx_form_google_sheet_guide').show();
                } else {
                    $('#lx_form_google_sheet_guide').hide();
                }
            }

            // Chạy khi load trang
            setTimeout(toggleGoogleSheetGuide, 200);

            // Lắng nghe sự kiện thay đổi của trường ACF
            $(document).on('change', '[data-name="lx_form_enable_google_sheet"] input', function() {
                toggleGoogleSheetGuide();
            });
        });
        </script>
    </div>
    <?php
}


function lx_render_form_meta_box($post) {
    $cf7_id = get_post_meta($post->ID, 'lx_linked_cf7_id', true);
    if ($cf7_id && get_post($cf7_id)) {
        $edit_url = admin_url('admin.php?page=wpcf7&post=' . $cf7_id . '&active-tab=mail-panel');
        $cfdb7_url = admin_url('admin.php?page=lx-kit-lead-inbox&fid=' . $cf7_id);
        echo '<p>Form này đã được đồng bộ với CF7.</p>';
        echo '<p><strong>ID:</strong> <code>' . $cf7_id . '</code></p>';
        echo '<p><strong>Shortcode:</strong><br><input type="text" readonly value=\'[contact-form-7 id="' . $cf7_id . '"]\' style="width:100%; font-family:monospace; font-size:11px;"></p>';
        echo '<hr>';
        echo '<a href="' . esc_url($edit_url) . '" class="button button-primary" target="_blank" style="width:100%; text-align:center; margin-bottom: 8px;">Cấu hình Mail & Thông báo →</a>';
        echo '<a href="' . esc_url($cfdb7_url) . '" class="button" target="_blank" style="width:100%; text-align:center; border-color: #2271b1; color: #2271b1;">Xem dữ liệu gửi (Lead Inbox) →</a>';
    } else {
        echo '<p>Chưa có form CF7 nào được tạo. Hãy nhấn <strong>Cập nhật</strong> để hệ thống tự động sinh form.</p>';
    }
}

/**
 * Display notice in CF7 admin to redirect to LX Form.
 */
function lx_cf7_admin_notice() {
    $screen = get_current_screen();
    
    // Check if we are on any CF7 page
    if (!isset($_GET['page']) || strpos($_GET['page'], 'wpcf7') === false) {
        return;
    }

    $cf7_id = isset($_GET['post']) ? intval($_GET['post']) : 0;
    $is_synced = false;
    $edit_url = admin_url('edit.php?post_type=lx_form');
    $title = "Hệ thống Quản lý Form";
    $message = "Hệ thống hiện tại ưu tiên sử dụng <strong>LX Form</strong> để quản lý và tạo form chuyên nghiệp hơn.";
    $button_text = "Đi đến Quản lý LX Form";

    if ($cf7_id) {
        // Try to find the linked LX Form
        $lx_forms = get_posts([
            'post_type' => 'lx_form',
            'meta_key' => 'lx_linked_cf7_id',
            'meta_value' => $cf7_id,
            'posts_per_page' => 1,
            'fields' => 'ids',
            'post_status' => 'any'
        ]);

        if (!empty($lx_forms)) {
            $is_synced = true;
            $lx_form_id = $lx_forms[0];
            $edit_url = get_edit_post_link($lx_form_id);
            $title = "Dừng lại một chút!";
            $message = "Form này đang được <strong>quản lý tập trung</strong> từ <span style='color: #ffb900; font-weight: 700;'>LX Form</span>. <br>Mọi thay đổi trực tiếp tại đây sẽ bị <strong>ghi đè và mất hiệu lực</strong> khi hệ thống cập nhật.";
            $button_text = "Chuyển sang Chỉnh sửa LX Form →";
        }
    }

    // Always show popup on CF7 pages as requested
    ?>
    <div id="lx-form-sync-overlay" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.8); z-index: 999999; display: flex; align-items: center; justify-content: center; backdrop-filter: blur(8px); padding: 20px; box-sizing: border-box;">
        <div style="background: #fff; padding: 40px; border-radius: 20px; max-width: 550px; width: 100%; text-align: center; box-shadow: 0 30px 60px rgba(0,0,0,0.4); border: 1px solid rgba(255,185,0,0.3); position: relative; animation: lxFadeInDown 0.5s ease-out;">
            <div style="width: 80px; height: 80px; background: #fff8e5; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 25px;">
                <span class="dashicons dashicons-<?php echo $is_synced ? 'warning' : 'info'; ?>" style="font-size: 48px; width: 48px; height: 48px; color: #ffb900;"></span>
            </div>
            
            <h2 style="font-size: 28px; font-weight: 700; margin: 0 0 15px; color: #1d2327; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen-Sans, Ubuntu, Cantarell, 'Helvetica Neue', sans-serif;"><?php echo $title; ?></h2>
            
            <p style="font-size: 17px; line-height: 1.6; color: #50575e; margin-bottom: 30px; font-family: inherit;">
                <?php echo $message; ?>
            </p>
            
            <div style="display: flex; flex-direction: column; gap: 12px;">
                <a href="<?php echo esc_url($edit_url); ?>" class="button button-primary" style="background: #ffb900; border: none; color: #000; height: 54px; line-height: 54px; font-size: 18px; font-weight: 700; border-radius: 12px; box-shadow: 0 4px 15px rgba(255,185,0,0.3); transition: all 0.2s ease; text-decoration: none; display: block; width: 100%;">
                    <?php echo $button_text; ?>
                </a>
                
                <button onclick="document.getElementById('lx-form-sync-overlay').style.display='none';" style="background: none; border: none; color: #a7aaad; cursor: pointer; font-size: 14px; text-decoration: underline; margin-top: 10px;">
                    Tôi vẫn muốn tiếp tục (Không khuyến khích)
                </button>
            </div>
        </div>
    </div>
    <style>
        @keyframes lxFadeInDown {
            from { opacity: 0; transform: translateY(-30px); }
            to { opacity: 1; transform: translateY(0); }
        }
        body.wp-admin { overflow: hidden; }
    </style>
    <script>
        document.querySelector('#lx-form-sync-overlay button').addEventListener('click', function() {
            document.body.style.overflow = 'auto';
        });
    </script>
    <?php
}

/**
 * Handle form status changes (Draft/Trash) to remove linked CF7 form.
 */
function lx_handle_form_status_change($new_status, $old_status, $post) {
    if ($post->post_type !== 'lx_form') return;

    if ($new_status === 'trash' || $new_status === 'draft') {
        $linked_cf7_id = get_post_meta($post->ID, 'lx_linked_cf7_id', true);
        if ($linked_cf7_id) {
            wp_delete_post($linked_cf7_id, true);
            delete_post_meta($post->ID, 'lx_linked_cf7_id');
        }
    }
}

/**
 * Handle permanent deletion to remove linked CF7 form.
 */
function lx_delete_linked_cf7($post_id) {
    if (get_post_type($post_id) !== 'lx_form') return;
    
    $linked_cf7_id = get_post_meta($post_id, 'lx_linked_cf7_id', true);
    if ($linked_cf7_id) {
        wp_delete_post($linked_cf7_id, true);
    }
}

/**
 * Tự động điền dữ liệu Page Title, URL, ID vào các trường ẩn khi submit form
 */
add_filter('wpcf7_posted_data', 'lx_populate_hidden_fields_on_submit');
function lx_populate_hidden_fields_on_submit($posted_data) {
    // Lấy ID của bài viết/trang chứa form
    $post_id = isset($_POST['_wpcf7_container_post']) ? intval($_POST['_wpcf7_container_post']) : 0;
    
    // Fallback: lấy từ HTTP_REFERER nếu _wpcf7_container_post không có
    if (!$post_id && !empty($_SERVER['HTTP_REFERER'])) {
        $post_id = url_to_postid($_SERVER['HTTP_REFERER']);
    }
    
    if ($post_id) {
        if (isset($posted_data['lx_page_title'])) {
            $posted_data['lx_page_title'] = get_the_title($post_id);
        }
        if (isset($posted_data['lx_page_url'])) {
            $posted_data['lx_page_url'] = get_permalink($post_id);
        }
        if (isset($posted_data['lx_page_id'])) {
            $posted_data['lx_page_id'] = $post_id;
        }
    } else {
        // Nếu vẫn không lấy được post_id, gán trực tiếp URL referer
        if (isset($posted_data['lx_page_url']) && !empty($_SERVER['HTTP_REFERER'])) {
            $posted_data['lx_page_url'] = $_SERVER['HTTP_REFERER'];
        }
    }
    
    return $posted_data;
}



/**
 * Chuyển đổi tiếng Việt có dấu thành slug không dấu (phục vụ đặt tên cột cho Google Sheet)
 */
function lx_slugify_vietnamese($str) {
    if (empty($str)) {
        return '';
    }
    
    $str = preg_replace("/(à|á|ạ|ả|ã|â|ầ|ấ|ậ|ẩ|ẫ|ă|ằ|ắ|ặ|ẳ|ẵ)/u", 'a', $str);
    $str = preg_replace("/(è|é|ẹ|ẻ|ẽ|ê|ề|ế|ệ|ể|ễ)/u", 'e', $str);
    $str = preg_replace("/(ì|í|ị|ỉ|ĩ)/u", 'i', $str);
    $str = preg_replace("/(ò|ó|ọ|ỏ|õ|ô|ồ|ố|ộ|ổ|ỗ|ơ|ờ|ớ|ợ|ở|ỡ)/u", 'o', $str);
    $str = preg_replace("/(ù|ú|ụ|ủ|ũ|ư|ừ|ứ|ự|ử|ữ)/u", 'u', $str);
    $str = preg_replace("/(ỳ|ý|ỵ|ỷ|ỹ)/u", 'y', $str);
    $str = preg_replace("/(đ)/u", 'd', $str);

    $str = preg_replace("/(À|Á|Ạ|Ả|Ã|Â|Ầ|Ấ|Ậ|Ẩ|Ẫ|Ă|Ằ|Ắ|Ặ|Ẳ|Ẵ)/u", 'A', $str);
    $str = preg_replace("/(È|É|Ẹ|Ẻ|Ẽ|Ê|Ề|Ế|Ệ|Ể|Ễ)/u", 'E', $str);
    $str = preg_replace("/(Ì|Í|Ị|Ỉ|Ĩ)/u", 'I', $str);
    $str = preg_replace("/(Ò|Ó|Ọ|Ỏ|Õ|Ô|Ồ|Ố|Ộ|Ổ|Ỗ|Ơ|Ờ|Ớ|Ợ|Ở|Ỡ)/u", 'O', $str);
    $str = preg_replace("/(Ù|Ú|Ụ|Ủ|Ũ|Ư|Ừ|Ứ|Ự|Ử|Ữ)/u", 'U', $str);
    $str = preg_replace("/(Ỳ|Ý|Ỵ|Ỷ|Ỹ)/u", 'Y', $str);
    $str = preg_replace("/(Đ)/u", 'D', $str);
    
    $str = strtolower($str);
    // Thay thế các ký tự không phải chữ cái/số bằng dấu gạch dưới
    $str = preg_replace('/[^a-z0-9\s_\-]/u', '', $str);
    $str = preg_replace('/[\s-]+/u', '_', $str);
    return trim($str, '_');
}

/**
 * Tự động gửi dữ liệu form tới Google Sheet sau khi form hợp lệ và chuẩn bị gửi mail
 */
add_action('wpcf7_before_send_mail', 'lx_form_submit_to_google_sheet', 10, 3);
function lx_form_submit_to_google_sheet($contact_form, &$abort, $submission) {
    if (!$submission) {
        return;
    }
    
    $cf7_id = $contact_form->id();
    if (!$cf7_id) {
        return;
    }
    
    // Tìm LX Form tương ứng liên kết với CF7 này
    $lx_forms = get_posts([
        'post_type'      => 'lx_form',
        'meta_key'       => 'lx_linked_cf7_id',
        'meta_value'     => $cf7_id,
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'post_status'    => 'any',
    ]);
    
    if (empty($lx_forms)) {
        return;
    }
    
    $lx_form_id = $lx_forms[0];
    
    // Kiểm tra cấu hình kết nối Google Sheet
    $enable_sheet = lx_form_get_field('lx_form_enable_google_sheet', $lx_form_id);
    $google_url   = lx_form_get_field('lx_form_google_sheet_url', $lx_form_id);
    
    if (!$enable_sheet || empty($google_url)) {
        return;
    }
    
    // Dữ liệu thô từ CF7 submission
    $posted_data = $submission->get_posted_data();
    
    // Chuẩn bị payload gửi sang Google Sheet
    $sheet_payload = [];
    
    // 1. Thêm các trường hệ thống
    $sheet_payload['form_id']    = strval($lx_form_id);
    $sheet_payload['form_title'] = get_the_title($lx_form_id) ?: ' ';
    $sheet_payload['page_title'] = isset($posted_data['lx_page_title']) ? strval($posted_data['lx_page_title']) : ' ';
    $sheet_payload['page_url']   = isset($posted_data['lx_page_url']) ? strval($posted_data['lx_page_url']) : ' ';
    $sheet_payload['date_sent']  = current_time('Y-m-d H:i:s');
    
    // 2. Duyệt qua các trường được cấu hình trong LX Form để tự động map
    $fields = lx_form_get_field('lx_form_fields', $lx_form_id);
    if (!empty($fields) && is_array($fields)) {
        foreach ($fields as $field) {
            $label = isset($field['label']) ? trim($field['label']) : '';
            if (empty($label)) {
                continue;
            }
            
            $type = isset($field['type']) ? $field['type'] : 'text';
            $cf7_field_name = 'lx_field_' . sanitize_title($label);
            $clean_key = lx_slugify_vietnamese($label);
            if (empty($clean_key)) {
                $clean_key = str_replace('-', '_', sanitize_title($label));
            }
            
            if ($type === 'checkbox') {
                // Tự động phân rã các option của checkbox thành từng cột riêng biệt
                $options_str = isset($field['options']) ? $field['options'] : '';
                $options_arr = explode("\n", str_replace("\r", "", $options_str));
                
                // Lấy các giá trị người dùng đã tích chọn từ form gửi lên
                $selected_options = isset($posted_data[$cf7_field_name]) ? (array) $posted_data[$cf7_field_name] : [];
                
                foreach ($options_arr as $opt) {
                    $opt = trim($opt);
                    if (empty($opt)) {
                        continue;
                    }
                    
                    $opt_key = lx_slugify_vietnamese($opt);
                    if (empty($opt_key)) {
                        $opt_key = str_replace('-', '_', sanitize_title($opt));
                    }
                    // Nếu người dùng tick chọn option này => 'x', ngược lại => ''
                    if (in_array($opt, $selected_options, true)) {
                        $sheet_payload[$opt_key] = 'x';
                    } else {
                        $sheet_payload[$opt_key] = '';
                    }
                }
            } else {
                // Các trường thường khác
                $val = isset($posted_data[$cf7_field_name]) ? $posted_data[$cf7_field_name] : '';
                $sheet_payload[$clean_key] = $val;
            }
        }
    }
    
    // Debug: log toàn bộ payload trước khi gửi
    write_log($sheet_payload, 'LX Form GS Payload');
    
    // 3. Đảm bảo toàn bộ dữ liệu gửi đi (mảng, số, checkbox,...) đều được chuyển thành dạng string và không bị null/trống
    foreach ($sheet_payload as $key => $value) {
        if (is_array($value)) {
            // Chuyển mảng checkbox/multi-select thành chuỗi ngăn cách bởi dấu phẩy
            $val_str = implode(', ', $value);
        } elseif (is_object($value)) {
            // Đối tượng (nếu có) chuyển thành JSON chuỗi
            $val_str = json_encode($value);
        } else {
            // Ép kiểu các kiểu dữ liệu khác (số, boolean, chuỗi...) thành string
            $val_str = (string) $value;
        }
        
        // Nếu giá trị rỗng hoặc null, chuyển thành chuỗi khoảng trắng " " để tránh lỗi bên Sheet
        if (is_null($value) || $val_str === '') {
            $sheet_payload[$key] = ' ';
        } else {
            $sheet_payload[$key] = $val_str;
        }
    }
    
    // 4. Gửi request dạng POST tới Google Sheet Web App (Google Apps Script luôn trả về 302)
    $response = wp_remote_post($google_url, [
        'method'      => 'POST',
        'timeout'     => 20,
        'body'        => $sheet_payload,
        'sslverify'   => false, // Tránh lỗi SSL nếu môi trường localhost chưa cấu hình
        'redirection' => 0,     // Tắt tự động chuyển hướng để tránh mất payload POST
    ]);
    
    // Kiểm tra xem có chuyển hướng (302/301) không
    $response_code = wp_remote_retrieve_response_code($response);
    if ($response_code === 302 || $response_code === 301) {
        $headers = wp_remote_retrieve_headers($response);
        if (isset($headers['location'])) {
            $redirect_url = $headers['location'];
            // Gửi lại dữ liệu POST đến đường dẫn mới được chuyển hướng
            $response = wp_remote_post($redirect_url, [
                'method'      => 'POST',
                'timeout'     => 20,
                'body'        => $sheet_payload,
                'sslverify'   => false,
            ]);
        }
    }
    
    if (is_wp_error($response)) {
        write_log('Google Sheet sync error: ' . $response->get_error_message(), 'LX Form GS');
    } else {
        $response_body = wp_remote_retrieve_body($response);
        $response_code = wp_remote_retrieve_response_code($response);
        write_log('Google Sheet sync code (' . $response_code . '): ' . $response_body, 'LX Form GS');
    }
}


