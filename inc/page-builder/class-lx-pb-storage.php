<?php
/**
 * LX Page Builder — Draft / Published Storage, Revisions, Export & Import
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_PB_Storage
{
    const META_ENABLED     = '_lx_pb_enabled';
    const META_RENDER_MODE = '_lx_pb_render_mode';
    const META_DRAFT       = '_lx_pb_draft';
    const META_PUBLISHED   = '_lx_pb_published';
    const META_REVISIONS   = '_lx_pb_revisions';
    const OPTION_GLOBAL    = 'lx_pb_global_settings';
    const MAX_REVISIONS    = 15;
    const SCHEMA_VERSION   = 1;

    /**
     * Danh sách Google Fonts ưu tiên hỗ trợ đầy đủ tiếng Việt.
     *
     * @return array<string, array{label: string, family: string, weights: string, fallback: string, note: string}>
     */
    public static function get_google_fonts()
    {
        return [
            '' => [
                'label'    => __('Theo WooCommerce / Theme (Mặc định)', 'lx-landing'),
                'family'   => '',
                'weights'  => '',
                'fallback' => '',
                'note'     => 'Tự động kế thừa --lx-primary-font',
            ],
            'Be Vietnam Pro' => [
                'label'    => 'Be Vietnam Pro',
                'family'   => 'Be Vietnam Pro',
                'weights'  => '400;500;600;700;800',
                'fallback' => 'sans-serif',
                'note'     => 'Chuẩn WooCommerce & Tiếng Việt',
            ],
            'Inter' => [
                'label'    => 'Inter',
                'family'   => 'Inter',
                'weights'  => '400;500;600;700;800',
                'fallback' => 'sans-serif',
                'note'     => 'Hiện đại, SaaS / Doanh nghiệp',
            ],
            'Lexend' => [
                'label'    => 'Lexend',
                'family'   => 'Lexend',
                'weights'  => '400;500;600;700;800',
                'fallback' => 'sans-serif',
                'note'     => 'Rất dễ đọc trên mobile',
            ],
            'Plus Jakarta Sans' => [
                'label'    => 'Plus Jakarta Sans',
                'family'   => 'Plus Jakarta Sans',
                'weights'  => '400;500;600;700;800',
                'fallback' => 'sans-serif',
                'note'     => 'Tinh gọn, công nghệ',
            ],
            'Manrope' => [
                'label'    => 'Manrope',
                'family'   => 'Manrope',
                'weights'  => '400;500;600;700;800',
                'fallback' => 'sans-serif',
                'note'     => 'Sắc nét, tối giản',
            ],
            'Roboto' => [
                'label'    => 'Roboto',
                'family'   => 'Roboto',
                'weights'  => '400;500;700',
                'fallback' => 'sans-serif',
                'note'     => 'Phổ thông, ổn định',
            ],
            'Open Sans' => [
                'label'    => 'Open Sans',
                'family'   => 'Open Sans',
                'weights'  => '400;500;600;700',
                'fallback' => 'sans-serif',
                'note'     => 'Thân thiện, rõ ràng',
            ],
            'Noto Sans' => [
                'label'    => 'Noto Sans',
                'family'   => 'Noto Sans',
                'weights'  => '400;500;600;700',
                'fallback' => 'sans-serif',
                'note'     => 'Đa ngôn ngữ, chuẩn Nhật',
            ],
            'Montserrat' => [
                'label'    => 'Montserrat',
                'family'   => 'Montserrat',
                'weights'  => '400;500;600;700;800',
                'fallback' => 'sans-serif',
                'note'     => 'Nổi bật cho tiêu đề',
            ],
            'Nunito' => [
                'label'    => 'Nunito',
                'family'   => 'Nunito',
                'weights'  => '400;500;600;700;800',
                'fallback' => 'sans-serif',
                'note'     => 'Mềm mại, gần gũi',
            ],
            'Quicksand' => [
                'label'    => 'Quicksand',
                'family'   => 'Quicksand',
                'weights'  => '400;500;600;700',
                'fallback' => 'sans-serif',
                'note'     => 'Trẻ trung, giáo dục / mẹ bé',
            ],
            'DM Sans' => [
                'label'    => 'DM Sans',
                'family'   => 'DM Sans',
                'weights'  => '400;500;600;700',
                'fallback' => 'sans-serif',
                'note'     => 'Gọn gàng, landing tối giản',
            ],
            'Source Sans 3' => [
                'label'    => 'Source Sans 3',
                'family'   => 'Source Sans 3',
                'weights'  => '400;500;600;700',
                'fallback' => 'sans-serif',
                'note'     => 'Trung tính, dễ đọc dài',
            ],
            'Lora' => [
                'label'    => 'Lora (Serif)',
                'family'   => 'Lora',
                'weights'  => '400;500;600;700',
                'fallback' => 'serif',
                'note'     => 'Sang trọng, biên tập',
            ],
            'Merriweather' => [
                'label'    => 'Merriweather (Serif)',
                'family'   => 'Merriweather',
                'weights'  => '400;700',
                'fallback' => 'serif',
                'note'     => 'Uy tín, tin tức / luật',
            ],
            'Noto Serif' => [
                'label'    => 'Noto Serif (Serif)',
                'family'   => 'Noto Serif',
                'weights'  => '400;600;700',
                'fallback' => 'serif',
                'note'     => 'Cổ điển, chuẩn đa ngôn ngữ',
            ],
            'Playfair Display' => [
                'label'    => 'Playfair Display (Serif)',
                'family'   => 'Playfair Display',
                'weights'  => '400;600;700',
                'fallback' => 'serif',
                'note'     => 'Cao cấp cho tiêu đề H1/H2',
            ],
        ];
    }

    /**
     * Bảng màu phối sẵn (1 chạm) hài hòa theo chuẩn Woo / Nhật Bản.
     *
     * @return array<int, array{id: string, label: string, primary: string, accent: string, surface: string, text: string}>
     */
    public static function get_color_presets()
    {
        return [
            ['id' => 'woo_navy', 'label' => 'Woo Navy',    'primary' => '#1d3f78', 'accent' => '#0284c7', 'surface' => '#f8fafc', 'text' => '#0f172a'],
            ['id' => 'aiiro',    'label' => 'Aiiro Indigo','primary' => '#0f2d59', 'accent' => '#0066cc', 'surface' => '#edf1f6', 'text' => '#0f172a'],
            ['id' => 'matsuba',  'label' => 'Matsuba',     'primary' => '#0f5c46', 'accent' => '#0d9488', 'surface' => '#f4f9f7', 'text' => '#0f172a'],
            ['id' => 'crimson',  'label' => 'Akane',       'primary' => '#9f2a2a', 'accent' => '#d97706', 'surface' => '#fcf8f7', 'text' => '#1c1917'],
            ['id' => 'sumi',     'label' => 'Sumi Slate',  'primary' => '#1e293b', 'accent' => '#2563eb', 'surface' => '#f6f7f9', 'text' => '#0f172a'],
        ];
    }

    /**
     * Tạo URL Google Fonts CSS2 chỉ cho đúng các font đang dùng trên trang.
     *
     * @param array $settings
     * @return string
     */
    public static function build_google_fonts_url(array $settings)
    {
        $catalog  = self::get_google_fonts();
        $families = [];

        foreach (['body_font', 'heading_font'] as $key) {
            $name = isset($settings[$key]) ? (string) $settings[$key] : '';
            if ($name === '' || !isset($catalog[$name]) || $catalog[$name]['family'] === '') {
                continue;
            }
            $entry = $catalog[$name];
            $param = 'family=' . str_replace(' ', '+', $entry['family']) . ':wght@' . $entry['weights'];
            $families[$name] = $param;
        }

        if (empty($families)) {
            return '';
        }

        return 'https://fonts.googleapis.com/css2?' . implode('&', array_values($families)) . '&display=swap';
    }

    /**
     * Cài đặt mặc định của 1 trang LX Page Builder.
     *
     * @return array
     */
    public static function get_default_settings()
    {
        return [
            'render_mode'       => 'canvas',
            'use_custom_colors' => false,
            'primary_color'     => '#1d3f78',
            'accent_color'      => '#0284c7',
            'surface_color'     => '#f8fafc',
            'text_color'        => '#0f172a',
            'body_font'         => '',
            'heading_font'      => '',
            'base_font_size'    => 0,
            'heading_weight'    => '700',
            'max_width'         => 1200,
            'border_radius'     => 8,
            'custom_css'        => '',
        ];
    }

    /**
     * Đọc cài đặt chung toàn site của LX Page Builder (fallback về get_default_settings()).
     *
     * @return array
     */
    public static function get_global_settings()
    {
        $defaults = self::get_default_settings();
        if (!function_exists('get_option')) {
            return $defaults;
        }
        $raw = get_option(self::OPTION_GLOBAL, []);
        if (!is_array($raw) || empty($raw)) {
            return $defaults;
        }
        return self::sanitize_settings($raw, true, '');
    }

    /**
     * Lưu cài đặt chung toàn site của LX Page Builder.
     *
     * @param array $raw
     * @param bool  $allow_custom_css
     * @return array
     */
    public static function save_global_settings(array $raw, $allow_custom_css = false)
    {
        $prev  = self::get_global_settings();
        $clean = self::sanitize_settings($raw, $allow_custom_css, $prev['custom_css'] ?? '');
        if (function_exists('update_option')) {
            update_option(self::OPTION_GLOBAL, $clean, false);
        }
        return $clean;
    }

    /**
     * Hợp nhất theo đúng thứ tự ưu tiên Design System:
     *   WooCommerce FE / Theme  <  Cài đặt chung (Global)  <  Cài đặt riêng từng trang (Page).
     *
     * @param array $page_settings
     * @return array
     */
    public static function resolve_effective_settings(array $page_settings)
    {
        $global    = self::get_global_settings();
        $effective = $global;
        $effective['render_mode'] = 'canvas';
        if (!empty($page_settings['use_custom_colors'])) {
            $effective['use_custom_colors'] = true;
            foreach (['primary_color', 'accent_color', 'surface_color', 'text_color', 'border_radius'] as $ck) {
                if (isset($page_settings[$ck]) && $page_settings[$ck] !== '') {
                    $effective[$ck] = $page_settings[$ck];
                }
            }
        }
        if (!empty($page_settings['body_font'])) {
            $effective['body_font'] = (string) $page_settings['body_font'];
        }
        if (!empty($page_settings['heading_font'])) {
            $effective['heading_font'] = (string) $page_settings['heading_font'];
        }
        if (!empty($page_settings['base_font_size']) && (int) $page_settings['base_font_size'] > 0) {
            $effective['base_font_size'] = (int) $page_settings['base_font_size'];
        }
        if (!empty($page_settings['heading_weight']) && $page_settings['heading_weight'] !== '700') {
            $effective['heading_weight'] = (string) $page_settings['heading_weight'];
        }
        if (!empty($page_settings['max_width']) && (int) $page_settings['max_width'] !== 1200) {
            $effective['max_width'] = (int) $page_settings['max_width'];
        }

        $g_css = trim((string) ($global['custom_css'] ?? ''));
        $p_css = trim((string) ($page_settings['custom_css'] ?? ''));
        $effective['custom_css'] = trim($g_css . ($g_css !== '' && $p_css !== '' ? "\n" : '') . $p_css);

        return $effective;
    }

    /**
     * Cấu trúc document rỗng chuẩn.
     *
     * @param string $render_mode
     * @return array
     */
    public static function get_empty_document($render_mode = '')
    {
        $settings = self::get_default_settings();
        $global   = self::get_global_settings();
        $settings['render_mode'] = 'canvas';
        $settings['max_width'] = isset($global['max_width']) ? (int) $global['max_width'] : $settings['max_width'];

        return [
            'version'    => self::SCHEMA_VERSION,
            'updated_at' => '',
            'settings'   => $settings,
            'blocks'     => [],
        ];
    }

    /**
     * @param int $page_id
     * @return bool
     */
    public static function is_enabled($page_id)
    {
        $page_id = absint($page_id);
        return $page_id > 0 && get_post_meta($page_id, self::META_ENABLED, true) === '1';
    }

    /**
     * @param int  $page_id
     * @param bool $enabled
     * @return void
     */
    public static function set_enabled($page_id, $enabled)
    {
        $page_id = absint($page_id);
        if ($page_id <= 0) {
            return;
        }
        update_post_meta($page_id, self::META_ENABLED, $enabled ? '1' : '0');
    }

    /**
     * Chế độ hiển thị duy nhất: Full-width Canvas.
     *
     * @param int $page_id
     * @return string
     */
    public static function get_render_mode($page_id)
    {
        return 'canvas';
    }

    /**
     * @param int    $page_id
     * @param string $mode
     * @return void
     */
    public static function set_render_mode($page_id, $mode = 'canvas')
    {
        update_post_meta(absint($page_id), self::META_RENDER_MODE, 'canvas');
    }

    /**
     * Đọc bản Xuất bản (frontend đang chạy).
     *
     * @param int $page_id
     * @return array
     */
    public static function get_published($page_id)
    {
        $page_id = absint($page_id);
        $raw     = get_post_meta($page_id, self::META_PUBLISHED, true);
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return self::normalize_document($decoded, self::get_render_mode($page_id));
            }
        }
        return self::get_empty_document(self::get_render_mode($page_id));
    }

    /**
     * Đọc bản Nháp trong trình dựng (fallback về Published nếu chưa có Draft).
     *
     * @param int $page_id
     * @return array
     */
    public static function get_draft($page_id)
    {
        $page_id = absint($page_id);
        $raw     = get_post_meta($page_id, self::META_DRAFT, true);
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return self::normalize_document($decoded, self::get_render_mode($page_id));
            }
        }
        return self::get_published($page_id);
    }

    /**
     * Kiểm tra trang có thay đổi Nháp chưa Xuất bản không.
     *
     * @param int $page_id
     * @return bool
     */
    public static function has_unpublished_changes($page_id)
    {
        $page_id   = absint($page_id);
        $draft_raw = (string) get_post_meta($page_id, self::META_DRAFT, true);
        if ($draft_raw === '') {
            return false;
        }
        $pub_raw = (string) get_post_meta($page_id, self::META_PUBLISHED, true);
        if ($pub_raw === '') {
            $draft = json_decode($draft_raw, true);
            return is_array($draft) && !empty($draft['blocks']);
        }
        $draft = json_decode($draft_raw, true);
        $pub   = json_decode($pub_raw, true);
        if (!is_array($draft) || !is_array($pub)) {
            return false;
        }
        $cmp_d = ['settings' => $draft['settings'] ?? [], 'blocks' => $draft['blocks'] ?? []];
        $cmp_p = ['settings' => $pub['settings'] ?? [], 'blocks' => $pub['blocks'] ?? []];
        return wp_json_encode($cmp_d) !== wp_json_encode($cmp_p);
    }

    /**
     * Lưu bản Nháp (không ảnh hưởng trang đang live).
     *
     * @param int   $page_id
     * @param array $raw_doc
     * @param bool  $allow_custom_css
     * @return array Document đã sanitize
     */
    public static function save_draft($page_id, array $raw_doc, $allow_custom_css = false)
    {
        $page_id = absint($page_id);
        $prev    = self::get_draft($page_id);
        $doc     = self::sanitize_document($raw_doc, $allow_custom_css, $prev['settings']['custom_css'] ?? '');
        $doc['updated_at'] = current_time('mysql');

        $json = wp_json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        update_post_meta($page_id, self::META_DRAFT, wp_slash($json));
        // Chỉ đồng bộ META_RENDER_MODE ngay khi trang chưa có bản xuất bản (tránh ảnh hưởng trang live)
        if ((string) get_post_meta($page_id, self::META_PUBLISHED, true) === '') {
            self::set_render_mode($page_id, $doc['settings']['render_mode']);
        }

        return $doc;
    }

    /**
     * Validate và Xuất bản (copy sang Published + lưu snapshot revision + bật cờ enabled).
     *
     * @param int   $page_id
     * @param array $raw_doc
     * @param bool  $allow_custom_css
     * @return array{ok: bool, doc?: array, errors?: array, revisions?: array}
     */
    public static function publish($page_id, array $raw_doc, $allow_custom_css = false)
    {
        $page_id = absint($page_id);
        $prev    = self::get_draft($page_id);
        $doc     = self::sanitize_document($raw_doc, $allow_custom_css, $prev['settings']['custom_css'] ?? '');

        $errors = self::validate_document($doc);
        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors];
        }

        $doc['updated_at'] = current_time('mysql');
        $json = wp_json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // Đẩy snapshot cũ (nếu có) vào lịch sử phiên bản trước khi ghi đè
        $prev_pub_raw = (string) get_post_meta($page_id, self::META_PUBLISHED, true);
        if ($prev_pub_raw !== '') {
            $prev_pub = json_decode($prev_pub_raw, true);
            if (is_array($prev_pub) && !empty($prev_pub['blocks'])) {
                self::push_revision($page_id, $prev_pub);
            }
        }

        update_post_meta($page_id, self::META_PUBLISHED, wp_slash($json));
        update_post_meta($page_id, self::META_DRAFT, wp_slash($json));
        self::set_enabled($page_id, true);
        self::set_render_mode($page_id, $doc['settings']['render_mode']);

        return [
            'ok'        => true,
            'doc'       => $doc,
            'revisions' => self::get_revisions_summary($page_id),
        ];
    }

    /**
     * Đọc danh sách lịch sử phiên bản (đầy đủ).
     *
     * @param int $page_id
     * @return array
     */
    public static function get_revisions($page_id)
    {
        $raw = get_post_meta(absint($page_id), self::META_REVISIONS, true);
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        $list = json_decode($raw, true);
        return is_array($list) ? $list : [];
    }

    /**
     * Tóm tắt lịch sử phiên bản trả về Studio JS.
     *
     * @param int $page_id
     * @return array
     */
    public static function get_revisions_summary($page_id)
    {
        $out = [];
        foreach (self::get_revisions($page_id) as $rev) {
            if (!is_array($rev)) {
                continue;
            }
            $out[] = [
                'id'          => (string) ($rev['id'] ?? ''),
                'saved_at'    => (string) ($rev['saved_at'] ?? ''),
                'author'      => (string) ($rev['author'] ?? ''),
                'block_count' => isset($rev['doc']['blocks']) && is_array($rev['doc']['blocks']) ? count($rev['doc']['blocks']) : 0,
            ];
        }
        return $out;
    }

    /**
     * Lưu 1 snapshot vào ring buffer (tối đa MAX_REVISIONS bản).
     *
     * @param int   $page_id
     * @param array $doc
     * @return void
     */
    private static function push_revision($page_id, array $doc)
    {
        $revs = self::get_revisions($page_id);
        $user = function_exists('wp_get_current_user') ? wp_get_current_user() : null;

        array_unshift($revs, [
            'id'       => 'rev_' . time() . '_' . wp_rand(100, 999),
            'saved_at' => !empty($doc['updated_at']) ? (string) $doc['updated_at'] : current_time('mysql'),
            'author'   => ($user && !empty($user->display_name)) ? (string) $user->display_name : 'Admin',
            'doc'      => $doc,
        ]);

        if (count($revs) > self::MAX_REVISIONS) {
            $revs = array_slice($revs, 0, self::MAX_REVISIONS);
        }

        $json = wp_json_encode($revs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        update_post_meta(absint($page_id), self::META_REVISIONS, wp_slash($json));
    }

    /**
     * Khôi phục 1 revision về bản Nháp để admin xem lại trước khi xuất bản.
     *
     * @param int    $page_id
     * @param string $revision_id
     * @return array|null
     */
    public static function restore_revision_to_draft($page_id, $revision_id)
    {
        $revision_id = (string) $revision_id;
        foreach (self::get_revisions($page_id) as $rev) {
            if (($rev['id'] ?? '') === $revision_id && !empty($rev['doc']) && is_array($rev['doc'])) {
                $doc = self::normalize_document($rev['doc'], self::get_render_mode($page_id));
                $doc['updated_at'] = current_time('mysql');
                $json = wp_json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                update_post_meta(absint($page_id), self::META_DRAFT, wp_slash($json));
                return $doc;
            }
        }
        return null;
    }

    /**
     * Kiểm tra toàn bộ validation rules trong document.
     *
     * @param array $doc
     * @return array
     */
    public static function validate_document(array $doc)
    {
        $errors = [];
        $blocks = isset($doc['blocks']) && is_array($doc['blocks']) ? $doc['blocks'] : [];
        foreach ($blocks as $block) {
            if (!is_array($block)) {
                continue;
            }
            $block_errors = LX_PB_Registry::validate_block($block);
            if (!empty($block_errors)) {
                $errors = array_merge($errors, $block_errors);
            }
        }
        return $errors;
    }

    /**
     * Sanitize toàn bộ document từ request POST hoặc JSON Import.
     *
     * @param array  $raw_doc
     * @param bool   $allow_custom_css
     * @param string $existing_custom_css
     * @param array  $skipped_types Output tham chiếu các block type không tồn tại
     * @return array
     */
    public static function sanitize_document(array $raw_doc, $allow_custom_css = false, $existing_custom_css = '', array &$skipped_types = [])
    {
        $settings = self::sanitize_settings(
            isset($raw_doc['settings']) && is_array($raw_doc['settings']) ? $raw_doc['settings'] : [],
            $allow_custom_css,
            $existing_custom_css
        );

        $blocks = [];
        $raw_blocks = isset($raw_doc['blocks']) && is_array($raw_doc['blocks']) ? $raw_doc['blocks'] : [];
        $max_blocks = 80;
        $seen_ids   = [];

        foreach ($raw_blocks as $raw_block) {
            if (count($blocks) >= $max_blocks) {
                break;
            }
            if (!is_array($raw_block) || empty($raw_block['type'])) {
                continue;
            }
            $clean = LX_PB_Registry::sanitize_block($raw_block);
            if ($clean === null) {
                $skipped_types[] = sanitize_key((string) $raw_block['type']);
                continue;
            }
            // Đảm bảo ID block duy nhất trong cùng 1 trang
            if (isset($seen_ids[$clean['id']])) {
                $clean['id'] = 'blk_' . substr(md5(uniqid((string) wp_rand(), true)), 0, 10);
            }
            $seen_ids[$clean['id']] = true;
            $blocks[] = $clean;
        }

        return [
            'version'    => self::SCHEMA_VERSION,
            'updated_at' => isset($raw_doc['updated_at']) ? sanitize_text_field((string) $raw_doc['updated_at']) : '',
            'settings'   => $settings,
            'blocks'     => $blocks,
        ];
    }

    /**
     * Chuẩn hóa document đọc từ DB (không làm mất block đã lưu khi tạm tắt block custom).
     *
     * @param array  $doc
     * @param string $fallback_render_mode
     * @return array
     */
    private static function normalize_document(array $doc, $fallback_render_mode = 'canvas')
    {
        $defaults = self::get_default_settings();
        $defaults['render_mode'] = 'canvas';

        $settings = isset($doc['settings']) && is_array($doc['settings'])
            ? self::sanitize_settings($doc['settings'], true, '')
            : $defaults;

        return [
            'version'    => self::SCHEMA_VERSION,
            'updated_at' => isset($doc['updated_at']) ? (string) $doc['updated_at'] : '',
            'settings'   => array_merge($defaults, $settings),
            'blocks'     => isset($doc['blocks']) && is_array($doc['blocks']) ? array_values($doc['blocks']) : [],
        ];
    }

    /**
     * Sanitize cài đặt cấp trang.
     *
     * @param array  $raw
     * @param bool   $allow_custom_css
     * @param string $existing_custom_css
     * @return array
     */
    public static function sanitize_settings(array $raw, $allow_custom_css = false, $existing_custom_css = '')
    {
        $d = self::get_default_settings();

        $render_mode = 'canvas';

        $primary = !empty($raw['primary_color']) ? LX_PB_Registry::sanitize_color($raw['primary_color']) : '';
        $accent  = !empty($raw['accent_color']) ? LX_PB_Registry::sanitize_color($raw['accent_color']) : '';
        $surface = !empty($raw['surface_color']) ? LX_PB_Registry::sanitize_color($raw['surface_color']) : '';
        $text    = !empty($raw['text_color']) ? LX_PB_Registry::sanitize_color($raw['text_color']) : '';

        $max_width = isset($raw['max_width']) && is_numeric($raw['max_width'])
            ? max(840, min(1600, (int) $raw['max_width']))
            : $d['max_width'];

        $radius = isset($raw['border_radius']) && is_numeric($raw['border_radius'])
            ? max(0, min(28, (int) $raw['border_radius']))
            : $d['border_radius'];

        if ($allow_custom_css) {
            $css = isset($raw['custom_css']) ? (string) $raw['custom_css'] : '';
            $css = self::sanitize_custom_css($css);
        } else {
            $css = self::sanitize_custom_css($existing_custom_css);
        }

        $use_custom = !empty($raw['use_custom_colors']) && $raw['use_custom_colors'] !== '0';

        $font_catalog = self::get_google_fonts();
        $body_font    = isset($raw['body_font']) ? (string) $raw['body_font'] : '';
        if (!isset($font_catalog[$body_font])) {
            $body_font = '';
        }
        $heading_font = isset($raw['heading_font']) ? (string) $raw['heading_font'] : '';
        if (!isset($font_catalog[$heading_font])) {
            $heading_font = '';
        }

        $base_fs = isset($raw['base_font_size']) && is_numeric($raw['base_font_size'])
            ? (int) $raw['base_font_size']
            : 0;
        if ($base_fs !== 0) {
            $base_fs = max(13, min(20, $base_fs));
        }

        $heading_weight = isset($raw['heading_weight']) ? (string) $raw['heading_weight'] : '700';
        if (!in_array($heading_weight, ['600', '700', '800'], true)) {
            $heading_weight = '700';
        }

        return [
            'render_mode'       => $render_mode,
            'use_custom_colors' => $use_custom,
            'primary_color'     => $primary !== '' ? $primary : $d['primary_color'],
            'accent_color'      => $accent !== '' ? $accent : $d['accent_color'],
            'surface_color'     => $surface !== '' ? $surface : $d['surface_color'],
            'text_color'        => $text !== '' ? $text : $d['text_color'],
            'body_font'         => $body_font,
            'heading_font'      => $heading_font,
            'base_font_size'    => $base_fs,
            'heading_weight'    => $heading_weight,
            'max_width'         => $max_width,
            'border_radius'     => $radius,
            'custom_css'        => $css,
        ];
    }

    /**
     * Lọc Custom CSS an toàn (chặn thoát thẻ <style>, javascript:, expression()).
     *
     * @param string $css
     * @return string
     */
    public static function sanitize_custom_css($css)
    {
        $css = trim((string) $css);
        if ($css === '') {
            return '';
        }
        $css = preg_replace('/<\/?\s*style\b[^>]*>/i', '', $css);
        $css = preg_replace('/<\/?\s*script\b[^>]*>/i', '', $css);
        $css = preg_replace('/@import\b/i', '', $css);
        $css = preg_replace('/expression\s*\(/i', '', $css);
        $css = preg_replace('/javascript\s*:/i', '', $css);
        return mb_substr(trim((string) $css), 0, 20000);
    }

    /**
     * Tạo gói Export JSON chuẩn.
     *
     * @param int $page_id
     * @return array
     */
    public static function build_export_payload($page_id)
    {
        $page_id = absint($page_id);
        $post    = get_post($page_id);
        return [
            'generator'   => 'lx-kit-pro-page-builder',
            'version'     => self::SCHEMA_VERSION,
            'exported_at' => current_time('mysql'),
            'page_title'  => $post ? (string) $post->post_title : '',
            'document'    => self::get_draft($page_id),
        ];
    }

    /**
     * Parse & sanitize JSON import.
     *
     * @param string $json_string
     * @param bool   $allow_custom_css
     * @return array{ok: bool, doc?: array, skipped?: array, error?: string}
     */
    public static function parse_import_json($json_string, $allow_custom_css = false)
    {
        if (!is_string($json_string) || strlen($json_string) === 0) {
            return ['ok' => false, 'error' => __('Dữ liệu JSON trống.', 'lx-landing')];
        }
        if (strlen($json_string) > 2 * 1024 * 1024) {
            return ['ok' => false, 'error' => __('File JSON vượt quá giới hạn 2 MB.', 'lx-landing')];
        }

        $decoded = json_decode($json_string, true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'error' => __('File JSON không hợp lệ.', 'lx-landing')];
        }

        $raw_doc = isset($decoded['document']) && is_array($decoded['document']) ? $decoded['document'] : $decoded;
        if (!isset($raw_doc['blocks']) || !is_array($raw_doc['blocks'])) {
            return ['ok' => false, 'error' => __('Không tìm thấy mảng "blocks" trong dữ liệu JSON.', 'lx-landing')];
        }

        $skipped = [];
        $doc = self::sanitize_document($raw_doc, $allow_custom_css, '', $skipped);
        $doc['updated_at'] = current_time('mysql');

        return [
            'ok'      => true,
            'doc'     => $doc,
            'skipped' => array_values(array_unique($skipped)),
        ];
    }

    /**
     * Thống kê các trang WordPress dùng / chưa dùng LX Page Builder.
     *
     * @return array<int, array>
     */
    public static function list_pages()
    {
        $pages = get_posts([
            'post_type'      => 'page',
            'post_status'    => ['publish', 'draft', 'pending', 'private'],
            'posts_per_page' => 200,
            'orderby'        => 'modified',
            'order'          => 'DESC',
        ]);

        $items = [];
        foreach ($pages as $p) {
            $enabled = self::is_enabled($p->ID);
            $draft   = self::get_draft($p->ID);
            $pub     = self::get_published($p->ID);

            $items[] = [
                'id'              => (int) $p->ID,
                'title'           => $p->post_title !== '' ? (string) $p->post_title : __('(Chưa đặt tiêu đề)', 'lx-landing'),
                'status'          => (string) $p->post_status,
                'enabled'         => $enabled,
                'render_mode'     => self::get_render_mode($p->ID),
                'block_count'     => count($draft['blocks']),
                'published_count' => count($pub['blocks']),
                'has_draft'       => self::has_unpublished_changes($p->ID),
                'updated_at'      => (string) ($draft['updated_at'] ?: $p->post_modified),
                'edit_url'        => admin_url('admin.php?page=lx-pb-editor&page_id=' . (int) $p->ID),
                'wp_edit_url'     => get_edit_post_link($p->ID, 'raw'),
                'view_url'        => get_permalink($p->ID),
            ];
        }

        return $items;
    }
}
