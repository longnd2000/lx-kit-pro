<?php

/**
 * Smart Translate
 *
 * Force-translate any hardcoded text on the frontend using ACF + Polylang.
 * Works everywhere: theme templates, sections, shortcodes, plugin output, etc.
 *
 * Technique: Output Buffering (ob_start) captures the entire HTML page,
 * then str_replace swaps text before the browser receives it.
 *
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

// ── 1. Register Custom Options Sub-page ───────────────────────────────────

add_action('lx_kit/init', function () {
    if (!function_exists('lx_kit_register_options_sub_page')) {
        return;
    }

    lx_kit_register_options_sub_page([
        'page_title'  => __('Smart Translate', 'lx-landing'),
        'menu_title'  => __('Smart Translate', 'lx-landing'),
        'menu_slug'   => 'smart-translate',
        'parent_slug' => 'lx-kit-pro',
        'capability'  => 'manage_options',
        'position'    => 9,
    ]);
}, 20);

/**
 * Chuyển hướng URL cũ (tools.php?page=smart-translate) sang trang mới trong LX Kit Pro.
 */
function lx_smart_translate_legacy_redirect()
{
    if (!is_admin() || !isset($_GET['page'])) {
        return;
    }
    global $pagenow;
    if ($pagenow === 'tools.php' && sanitize_key(wp_unslash($_GET['page'])) === 'smart-translate') {
        wp_safe_redirect(admin_url('admin.php?page=smart-translate'));
        exit;
    }
}
add_action('admin_menu', 'lx_smart_translate_legacy_redirect', 99);

// ── 2. Register Custom Fields ─────────────────────────────────────────────

add_action('lx_kit/init', 'lx_smart_translate_register_fields', 25);
function lx_smart_translate_register_fields()
{
    if (!function_exists('lx_kit_register_field_group')) {
        return;
    }

    $translation_sub_fields = [];

    // Source text field
    $translation_sub_fields[] = [
        'key'         => 'field_lx_st_original_text',
        'label'       => __('Text gốc (tìm & thay thế)', 'lx-landing'),
        'name'        => 'original_text',
        'type'        => 'text',
        'required'    => 1,
        'instructions' => __('Copy chính xác đoạn text bạn muốn dịch từ website.', 'lx-landing'),
    ];

    // Check if Polylang is active and has languages
    $polylang_active = function_exists('pll_languages_list');
    $languages = $polylang_active ? pll_languages_list(['fields' => 'slug']) : [];

    if ($polylang_active && !empty($languages)) {
        $lang_names = pll_languages_list(['fields' => 'name']);
        $lang_map = array_combine($languages, $lang_names);

        // Translation fields for each language
        foreach ($lang_map as $slug => $name) {
            $translation_sub_fields[] = [
                'key'          => 'field_lx_st_trans_' . $slug,
                'label'        => $name . ' (' . strtoupper($slug) . ')',
                'name'         => 'translation_' . $slug,
                'type'         => 'text',
                'instructions' => __('Để trống = giữ nguyên text gốc.', 'lx-landing'),
            ];
        }
    } else {
        // Polylang is not active: show a single replacement text field
        $translation_sub_fields[] = [
            'key'          => 'field_lx_st_trans_default',
            'label'        => __('Nội dung thay thế (Replacement)', 'lx-landing'),
            'name'         => 'replacement_text',
            'type'          => 'text',
            'instructions' => __('Nhập text thay thế (để trống = giữ nguyên text gốc).', 'lx-landing'),
        ];
    }

    // Force Output Buffer toggle
    $translation_sub_fields[] = [
        'key'           => 'field_lx_st_force_ob',
        'label'         => __('Dịch chuyên sâu (HTML)', 'lx-landing'),
        'name'          => 'force_ob',
        'type'          => 'true_false',
        'default_value' => 0,
        'ui'            => 1,
        'ui_on_text'    => 'ON',
        'ui_off_text'   => 'OFF',
        'instructions'  => __('Bật nếu text không dịch được bằng cách thông thường.', 'lx-landing'),
    ];

    // Enable/disable toggle
    $translation_sub_fields[] = [
        'key'           => 'field_lx_st_row_enabled',
        'label'         => __('Kích hoạt', 'lx-landing'),
        'name'          => 'row_enabled',
        'type'          => 'true_false',
        'default_value' => 1,
        'ui'            => 1,
        'ui_on_text'    => 'ON',
        'ui_off_text'   => 'OFF',
    ];

    lx_kit_register_field_group([
        'key'    => 'group_lx_smart_translate',
        'title'  => __('📝 Bảng dịch thông minh', 'lx-landing'),
        'fields' => [
            // Instructions message
            [
                'key'     => 'field_lx_st_instructions',
                'label'   => '',
                'name'    => '',
                'type'    => 'message',
                'message' => '<div style="background:#f0f6fc;border-left:4px solid #0d6efd;padding:12px 16px;border-radius:4px;margin-bottom:8px;">'
                    . '<strong>💡 Hướng dẫn:</strong><br>'
                    . '1. <strong>Text gốc</strong>: Copy chính xác text "cứng đầu" từ website<br>'
                    . '2. Nhập nội dung thay thế vào ô ngôn ngữ tương ứng. <strong>Để trống = giữ nguyên text gốc</strong><br>'
                    . '3. Bật/tắt từng dòng bằng nút <strong>Kích hoạt</strong><br>'
                    . '<em>⚡ Hoạt động mọi nơi: theme templates, sections, shortcodes, plugins...</em>'
                    . '</div>',
                'new_lines' => '',
                'esc_html'  => 0,
            ],

            // Repeater
            [
                'key'          => 'field_lx_st_translations',
                'label'        => __('Danh sách dịch', 'lx-landing'),
                'name'         => 'lx_st_translations',
                'type'         => 'repeater',
                'layout'       => 'block',
                'button_label' => __('+ Thêm bản dịch mới', 'lx-landing'),
                'min'          => 0,
                'max'          => 200,
                'collapsed'    => 'field_lx_st_original_text',
                'sub_fields'   => $translation_sub_fields,
            ],
        ],
        'location' => [
            [
                [
                    'param'    => 'options_page',
                    'operator' => '==',
                    'value'    => 'smart-translate',
                ],
            ],
        ],
        'menu_order'            => 10,
        'position'              => 'normal',
        'style'                 => 'default',
        'label_placement'       => 'top',
        'instruction_placement' => 'field',
    ]);
}

// ── 3. Frontend: Output Buffer Translation Engine ─────────────────────────

/**
 * Get the translation map for the current language.
 * Returns an array of ['search' => 'replace'] pairs.
 *
 * @return array
 */
function lx_smart_translate_get_map(): array
{
    static $map = null;

    if ($map !== null) {
        return $map;
    }

    $map = [];

    if (!function_exists('lx_kit_get_field')) {
        return $map;
    }

    $rows = lx_kit_get_field('lx_st_translations', 'option');

    if (empty($rows) || !is_array($rows)) {
        return $map;
    }

    $polylang_active = function_exists('pll_current_language');
    $current_lang = $polylang_active ? pll_current_language('slug') : '';

    foreach ($rows as $row) {
        // Skip disabled rows or rows with force_ob enabled (handled by Output Buffer)
        if (empty($row['row_enabled']) || !empty($row['force_ob'])) {
            continue;
        }

        $original = $row['original_text'] ?? '';

        if (empty($original)) {
            continue;
        }

        // Get translation
        if ($polylang_active && !empty($current_lang)) {
            $translation_key = 'translation_' . $current_lang;
            $translation     = $row[$translation_key] ?? '';
        } else {
            $translation     = $row['replacement_text'] ?? '';
        }

        if (!empty($translation)) {
            $map[$original] = $translation;
        }
    }

    return $map;
}

/**
 * Hook into WordPress gettext filter.
 * This only affects text output via __() and _e() — safe for post content.
 *
 * @param string $translation  Translated text (by WP/Polylang).
 * @param string $text         Original untranslated text.
 * @param string $domain       Text domain.
 * @return string
 */
add_filter('gettext', 'lx_smart_translate_gettext', 20, 3);
function lx_smart_translate_gettext(string $translation, string $text, string $domain): string
{
    $map = lx_smart_translate_get_map();

    if (empty($map)) {
        return $translation;
    }

    // Check if the original text or the already-translated text matches
    if (isset($map[$text])) {
        return $map[$text];
    }

    if (isset($map[$translation])) {
        return $map[$translation];
    }

    return $translation;
}

/**
 * Get the translation map for stubborn texts via Output Buffer.
 * Returns an array of ['search' => 'replace'] pairs.
 *
 * @return array
 */
function lx_smart_translate_get_ob_map(): array
{
    static $ob_map = null;

    if ($ob_map !== null) {
        return $ob_map;
    }

    $ob_map = [];

    if (!function_exists('lx_kit_get_field')) {
        return $ob_map;
    }

    $rows = lx_kit_get_field('lx_st_translations', 'option');

    if (empty($rows) || !is_array($rows)) {
        return $ob_map;
    }

    $polylang_active = function_exists('pll_current_language');
    $current_lang = $polylang_active ? pll_current_language('slug') : '';

    foreach ($rows as $row) {
        // Skip disabled rows or rows WITHOUT force_ob
        if (empty($row['row_enabled']) || empty($row['force_ob'])) {
            continue;
        }

        $original = $row['original_text'] ?? '';

        if (empty($original)) {
            continue;
        }

        // Get translation
        if ($polylang_active && !empty($current_lang)) {
            $translation_key = 'translation_' . $current_lang;
            $translation     = $row[$translation_key] ?? '';
        } else {
            $translation     = $row['replacement_text'] ?? '';
        }

        if (!empty($translation)) {
            $ob_map[$original] = $translation;
        }
    }

    return $ob_map;
}

/**
 * Start Output Buffering on the frontend.
 */
add_action('template_redirect', 'lx_smart_translate_ob_start');
function lx_smart_translate_ob_start() {
    // Only buffer frontend page requests (exclude WP Admin, AJAX, REST)
    if (is_admin() || (defined('DOING_AJAX') && DOING_AJAX) || (defined('REST_REQUEST') && REST_REQUEST)) {
        return;
    }
    ob_start('lx_smart_translate_ob_callback');
}

/**
 * Output Buffer callback to replace stubborn HTML texts.
 *
 * @param string $html Full page HTML.
 * @return string Modified HTML.
 */
function lx_smart_translate_ob_callback($html) {
    if (empty($html)) {
        return $html;
    }

    $ob_map = lx_smart_translate_get_ob_map();

    if (empty($ob_map)) {
        return $html;
    }

    // Replace all stubborn texts in the HTML output
    return str_replace(array_keys($ob_map), array_values($ob_map), $html);
}
