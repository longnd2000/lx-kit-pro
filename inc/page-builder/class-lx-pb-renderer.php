<?php
/**
 * LX Page Builder — Frontend Renderer, Canvas/Content Modes & Live Preview Endpoint
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_PB_Renderer
{
    /** @var bool */
    private static $is_preview_request = false;

    /** @var int */
    private static $preview_page_id = 0;

    /** @var array|null */
    private static $preview_doc = null;

    public static function init()
    {
        add_action('template_redirect', [__CLASS__, 'maybe_handle_preview_request'], 1);
        add_filter('template_include', [__CLASS__, 'maybe_use_canvas_template'], 99);
        add_filter('the_content', [__CLASS__, 'maybe_replace_content'], 20);
        add_filter('body_class', [__CLASS__, 'filter_body_class']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_frontend_assets'], 30);
    }

    /**
     * Kiểm tra request hiện tại có phải iframe Preview của LX Page Builder không.
     *
     * @return bool
     */
    public static function is_preview_mode()
    {
        return self::$is_preview_request;
    }

    /**
     * @return int
     */
    public static function get_preview_page_id()
    {
        return self::$preview_page_id;
    }

    /**
     * @return array|null
     */
    public static function get_preview_document()
    {
        return self::$preview_doc;
    }

    /**
     * Xác định page hiện tại có đang dùng LX Page Builder ở frontend hay không.
     *
     * @return int Page ID hoặc 0
     */
    public static function get_active_frontend_page_id()
    {
        if (is_admin()) {
            return 0;
        }
        if (self::$is_preview_request && self::$preview_page_id > 0) {
            return self::$preview_page_id;
        }
        if (!is_singular('page')) {
            return 0;
        }
        $page_id = (int) get_queried_object_id();
        return ($page_id > 0 && LX_PB_Storage::is_enabled($page_id)) ? $page_id : 0;
    }

    /**
     * Xử lý endpoint iframe xem trực tiếp: /?lx_pb_preview=1&page_id=XX&_wpnonce=YY
     *
     * @return void
     */
    public static function maybe_handle_preview_request()
    {
        if (is_admin() || !isset($_GET['lx_pb_preview']) || $_GET['lx_pb_preview'] !== '1') {
            return;
        }

        $page_id = isset($_GET['page_id']) ? absint($_GET['page_id']) : 0;
        $nonce   = isset($_GET['_wpnonce']) ? (string) $_GET['_wpnonce'] : '';

        if (!is_user_logged_in() || $page_id <= 0 || get_post_type($page_id) !== 'page') {
            status_header(403);
            wp_die(esc_html__('Không thể mở khung xem trước cho trang này.', 'lx-landing'), 403);
        }

        if (!current_user_can('edit_post', $page_id)) {
            status_header(403);
            wp_die(esc_html__('Bạn không có quyền chỉnh sửa trang này.', 'lx-landing'), 403);
        }

        if (!wp_verify_nonce($nonce, 'lx_pb_preview_' . $page_id)) {
            status_header(403);
            wp_die(esc_html__('Phiên xem trước đã hết hạn. Vui lòng tải lại trình dựng trang.', 'lx-landing'), 403);
        }

        self::$is_preview_request = true;
        self::$preview_page_id    = $page_id;
        self::$preview_doc        = LX_PB_Storage::get_draft($page_id);

        show_admin_bar(false);
        add_filter('show_admin_bar', '__return_false', 999);
        nocache_headers();
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }

        // Gọi enqueue trước khi xuất template
        self::enqueue_frontend_assets(true);

        $template = LX_PB_DIR . 'templates/canvas-template.php';
        if (file_exists($template)) {
            include $template;
            exit;
        }
    }

    /**
     * Dùng Canvas template full-width khi trang bật LX Builder ở chế độ `canvas`.
     *
     * @param string $template
     * @return string
     */
    public static function maybe_use_canvas_template($template)
    {
        if (self::$is_preview_request) {
            return $template;
        }
        $page_id = self::get_active_frontend_page_id();
        if ($page_id <= 0) {
            return $template;
        }
        $canvas = LX_PB_DIR . 'templates/canvas-template.php';
        return file_exists($canvas) ? $canvas : $template;
    }

    /**
     * Giữ filter tương thích ngược (LX Builder chỉ dùng chế độ Canvas).
     *
     * @param string $content
     * @return string
     */
    public static function maybe_replace_content($content)
    {
        return $content;
    }

    /**
     * @param array $classes
     * @return array
     */
    public static function filter_body_class($classes)
    {
        $page_id = self::get_active_frontend_page_id();
        if ($page_id > 0) {
            $classes[] = 'lx-pb-page';
            $classes[] = 'lx-pb-mode-canvas';
            if (self::$is_preview_request) {
                $classes[] = 'lx-pb-is-preview';
            }
        }
        return $classes;
    }

    /**
     * Chỉ nạp CSS/JS frontend trên trang thực sự dùng LX Page Builder hoặc trong Preview.
     *
     * @param bool $force
     * @return void
     */
    public static function enqueue_frontend_assets($force = false)
    {
        if (!$force && self::get_active_frontend_page_id() <= 0) {
            return;
        }

        wp_enqueue_style('dashicons');

        if (class_exists('LX_PB_Header_Footer') && LX_PB_Header_Footer::should_render_on_canvas()) {
            LX_PB_Header_Footer::enqueue_assets();
        }

        $page_id = self::get_active_frontend_page_id();
        $active_doc = null;
        if (self::$is_preview_request && is_array(self::$preview_doc)) {
            $active_doc = self::$preview_doc;
        } elseif ($page_id > 0) {
            $active_doc = LX_PB_Storage::get_published($page_id);
        }
        if (is_array($active_doc) && !empty($active_doc['settings'])) {
            $eff_settings = LX_PB_Storage::resolve_effective_settings($active_doc['settings']);
            $gf_url = LX_PB_Storage::build_google_fonts_url($eff_settings);
            if ($gf_url !== '') {
                wp_enqueue_style('lx-pb-google-fonts', $gf_url, [], null);
            }
        }

        $tokens_path = LX_KIT_PRO_PATH . 'assets/css/lx-page-builder-tokens.css';
        $frontend_deps = ['dashicons'];
        if (file_exists($tokens_path)) {
            wp_enqueue_style(
                'lx-pb-tokens',
                LX_KIT_PRO_URL . 'assets/css/lx-page-builder-tokens.css',
                [],
                (string) filemtime($tokens_path)
            );
            $frontend_deps[] = 'lx-pb-tokens';
        }

        $css_path = LX_KIT_PRO_PATH . 'assets/css/lx-page-builder-frontend.css';
        if (file_exists($css_path)) {
            wp_enqueue_style(
                'lx-pb-frontend',
                LX_KIT_PRO_URL . 'assets/css/lx-page-builder-frontend.css',
                $frontend_deps,
                (string) filemtime($css_path)
            );
        }

        $js_path = LX_KIT_PRO_PATH . 'assets/js/lx-page-builder-frontend.js';
        if (file_exists($js_path)) {
            wp_enqueue_script(
                'lx-pb-frontend',
                LX_KIT_PRO_URL . 'assets/js/lx-page-builder-frontend.js',
                [],
                (string) filemtime($js_path),
                true
            );
            wp_localize_script('lx-pb-frontend', 'lxPbPreviewConfig', [
                'isPreview' => self::$is_preview_request,
                'pageId'    => self::$preview_page_id,
                'origin'    => home_url(),
            ]);
        }
    }

    /**
     * Chuyển settings của trang thành chuỗi CSS custom properties an toàn.
     * Mặc định (use_custom_colors = false): KHÔNG ghi đè inline màu/bo góc để `.lx-pb-root`
     * kế thừa trực tiếp --primary, --info, --heading-color, --lx-primary-font, --radius-btn/card
     * từ WooCommerce Frontend (`lx-woo-ui.css`) và theme đang hoạt động!
     *
     * @param array $settings
     * @return string
     */
    public static function build_css_vars(array $settings)
    {
        $d    = LX_PB_Storage::get_default_settings();
        $vars = [
            '--lx-pb-max-w' => max(840, min(1600, (int) ($settings['max_width'] ?? $d['max_width']))) . 'px',
        ];

        if (!empty($settings['use_custom_colors'])) {
            $rad = max(0, min(28, (int) ($settings['border_radius'] ?? $d['border_radius'])));
            $vars['--lx-pb-primary']     = LX_PB_Registry::sanitize_color($settings['primary_color'] ?? '') ?: $d['primary_color'];
            $vars['--lx-pb-accent']      = LX_PB_Registry::sanitize_color($settings['accent_color'] ?? '') ?: $d['accent_color'];
            $vars['--lx-pb-surface']     = LX_PB_Registry::sanitize_color($settings['surface_color'] ?? '') ?: $d['surface_color'];
            $vars['--lx-pb-text']        = LX_PB_Registry::sanitize_color($settings['text_color'] ?? '') ?: $d['text_color'];
            $vars['--lx-pb-radius']      = $rad . 'px';
            $vars['--lx-pb-radius-btn']  = $rad . 'px';
            $vars['--lx-pb-radius-card'] = min(24, $rad + 4) . 'px';
        }

        $font_catalog = LX_PB_Storage::get_google_fonts();
        $body_font    = isset($settings['body_font']) ? (string) $settings['body_font'] : '';
        $heading_font = isset($settings['heading_font']) ? (string) $settings['heading_font'] : '';
        if ($body_font !== '' && isset($font_catalog[$body_font]) && $font_catalog[$body_font]['family'] !== '') {
            $vars['--lx-pb-font-sans'] = "'" . $font_catalog[$body_font]['family'] . "', " . $font_catalog[$body_font]['fallback'];
        }
        if ($heading_font !== '' && isset($font_catalog[$heading_font]) && $font_catalog[$heading_font]['family'] !== '') {
            $vars['--lx-pb-font-heading'] = "'" . $font_catalog[$heading_font]['family'] . "', " . $font_catalog[$heading_font]['fallback'];
        } elseif ($body_font !== '' && isset($font_catalog[$body_font]) && $font_catalog[$body_font]['family'] !== '') {
            $vars['--lx-pb-font-heading'] = $vars['--lx-pb-font-sans'];
        }
        $base_fs = isset($settings['base_font_size']) ? (int) $settings['base_font_size'] : 0;
        if ($base_fs >= 13 && $base_fs <= 20) {
            $vars['--lx-pb-base-fs'] = $base_fs . 'px';
        }
        $hw = isset($settings['heading_weight']) ? (string) $settings['heading_weight'] : '';
        if (in_array($hw, ['600', '700', '800'], true) && $hw !== '700') {
            $vars['--lx-pb-heading-fw'] = $hw;
        }

        $parts = [];
        foreach ($vars as $k => $v) {
            $parts[] = $k . ':' . $v;
        }
        return implode(';', $parts);
    }

    /**
     * Render toàn bộ document (CSS vars + optional custom CSS + tất cả block).
     *
     * @param array $doc
     * @param array $args ['preview' => bool, 'page_id' => int, 'include_wrapper' => bool]
     * @return string
     */
    public static function render_document(array $doc, array $args = [])
    {
        $is_preview      = !empty($args['preview']);
        $page_id         = !empty($args['page_id']) ? absint($args['page_id']) : 0;
        $include_wrapper = !array_key_exists('include_wrapper', $args) || !empty($args['include_wrapper']);

        $raw_settings = isset($doc['settings']) && is_array($doc['settings']) ? $doc['settings'] : LX_PB_Storage::get_default_settings();
        $settings     = LX_PB_Storage::resolve_effective_settings($raw_settings);
        $blocks       = isset($doc['blocks']) && is_array($doc['blocks']) ? $doc['blocks'] : [];
        $custom_css   = LX_PB_Storage::sanitize_custom_css((string) ($settings['custom_css'] ?? ''));

        $inner = self::render_blocks_html($blocks, $is_preview, $page_id);

        if (!$include_wrapper) {
            return $inner;
        }

        $mode  = 'canvas';
        $style = self::build_css_vars($settings);

        $html = '';
        if ($custom_css !== '' || $is_preview) {
            $html .= '<style id="lx-pb-custom-css">' . $custom_css . '</style>';
        }
        $mount_id = $is_preview ? ' id="lx-pb-preview-mount"' : '';
        $html .= '<div' . $mount_id . ' class="lx-pb-root lx-pb-root--' . esc_attr($mode) . ($is_preview ? ' lx-pb-is-preview' : '') . '" style="' . esc_attr($style) . '">';
        $html .= $inner;
        $html .= '</div>';

        return $html;
    }

    /**
     * Render danh sách các section block (dùng chung cho full render và AJAX preview).
     *
     * @param array $blocks
     * @param bool  $is_preview
     * @param int   $page_id
     * @return string
     */
    public static function render_blocks_html(array $blocks, $is_preview = false, $page_id = 0)
    {
        if (empty($blocks)) {
            if (!$is_preview) {
                return '';
            }
            return '<div class="lx-pb-empty-canvas" data-lx-pb-empty>'
                . '<div class="lx-pb-empty-card">'
                . '<span class="dashicons dashicons-layout" aria-hidden="true"></span>'
                . '<h3>' . esc_html__('Trang chưa có khối nội dung nào', 'lx-landing') . '</h3>'
                . '<p>' . esc_html__('Thêm block từ bảng bên trái hoặc chọn nhanh 1 bố cục mẫu để bắt đầu.', 'lx-landing') . '</p>'
                . '<button type="button" class="lx-pb-btn lx-pb-btn--primary" data-lx-pb-open-library>'
                . esc_html__('+ Thêm Block đầu tiên', 'lx-landing')
                . '</button>'
                . '</div></div>';
        }

        $html = '';
        foreach ($blocks as $index => $block) {
            if (!is_array($block)) {
                continue;
            }
            $html .= self::render_block($block, (int) $index, $is_preview, $page_id);
        }
        return $html;
    }

    /**
     * Render 1 block duy nhất (cũng dùng cho AJAX single-block patch preview).
     *
     * @param array $block
     * @param int   $index
     * @param bool  $is_preview
     * @param int   $page_id
     * @return string
     */
    public static function render_block(array $block, $index = 0, $is_preview = false, $page_id = 0)
    {
        $enabled = !isset($block['enabled']) || !empty($block['enabled']);
        if (!$enabled && !$is_preview) {
            return '';
        }

        $type = isset($block['type']) ? sanitize_key((string) $block['type']) : '';
        $def  = LX_PB_Registry::get($type);

        if (!$def) {
            if (!$is_preview) {
                return '';
            }
            $missing_id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($block['id'] ?? ('missing_' . $index)));
            return '<section class="lx-pb-section lx-pb-missing-block" data-pb-id="' . esc_attr($missing_id) . '" data-pb-type="' . esc_attr($type) . '" data-pb-label="' . esc_attr($type) . '">'
                . '<div class="lx-pb-container"><div class="lx-pb-missing-inner">'
                . esc_html(sprintf(__('Block "%s" chưa được đăng ký trong hệ thống.', 'lx-landing'), $type))
                . '</div></div></section>';
        }

        $id     = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($block['id'] ?? ('blk_' . $index)));
        $style  = isset($block['style']) && isset($def['styles'][$block['style']]) ? (string) $block['style'] : $def['default_style'];
        $design = LX_PB_Registry::sanitize_design(isset($block['design']) ? $block['design'] : []);
        $data   = isset($block['data']) && is_array($block['data']) ? $block['data'] : [];
        $label  = !empty($block['label']) ? (string) $block['label'] : (string) $def['label'];

        $classes = [
            'lx-pb-section',
            'lx-pb-block-' . $type,
            'lx-pb-style-' . $style,
            'lx-pb-bg-' . $design['bg'],
            'lx-pb-pt-' . $design['padding_top'],
            'lx-pb-pb-' . $design['padding_bottom'],
        ];
        if (!$enabled) {
            $classes[] = 'lx-pb-is-hidden';
        }
        if ($design['css_class'] !== '') {
            $classes[] = $design['css_class'];
        }

        $attrs = ' class="' . esc_attr(implode(' ', $classes)) . '"';
        if ($design['anchor_id'] !== '') {
            $attrs .= ' id="' . esc_attr($design['anchor_id']) . '"';
        }
        if ($design['bg'] === 'custom' && $design['bg_custom'] !== '') {
            $attrs .= ' style="background-color:' . esc_attr($design['bg_custom']) . ';"';
        }
        $attrs .= ' data-pb-id="' . esc_attr($id) . '"';
        $attrs .= ' data-pb-type="' . esc_attr($type) . '"';
        $attrs .= ' data-pb-style="' . esc_attr($style) . '"';
        $attrs .= ' data-pb-index="' . esc_attr((string) $index) . '"';

        if ($is_preview) {
            $attrs .= ' data-pb-label="' . esc_attr($label) . '"';
            $attrs .= ' data-pb-hidden="' . ($enabled ? '0' : '1') . '"';
        }

        $context = [
            'id'      => $id,
            'type'    => $type,
            'style'   => $style,
            'index'   => $index,
            'design'  => $design,
            'preview' => $is_preview,
            'page_id' => $page_id,
            'block'   => $block,
        ];

        $body = '';
        if (!empty($def['render_callback']) && is_callable($def['render_callback'])) {
            ob_start();
            $returned = call_user_func($def['render_callback'], $data, $context);
            $buffered = ob_get_clean();
            $body     = (is_string($returned) && $returned !== '') ? $returned : (string) $buffered;
        } elseif (!empty($def['template']) && file_exists($def['template'])) {
            ob_start();
            include $def['template'];
            $body = (string) ob_get_clean();
        }

        $overlay = '';
        if ($is_preview) {
            $overlay = '<div class="lx-pb-preview-chrome" aria-hidden="true">'
                . '<span class="lx-pb-chrome-label">' . esc_html($label) . (!$enabled ? ' · ' . esc_html__('Đang ẩn', 'lx-landing') : '') . '</span>'
                . '<span class="lx-pb-chrome-actions">'
                . '<button type="button" data-pb-act="move-up" title="' . esc_attr__('Đưa lên', 'lx-landing') . '">↑</button>'
                . '<button type="button" data-pb-act="move-down" title="' . esc_attr__('Đưa xuống', 'lx-landing') . '">↓</button>'
                . '<button type="button" data-pb-act="duplicate" title="' . esc_attr__('Nhân bản', 'lx-landing') . '">⧉</button>'
                . '<button type="button" data-pb-act="delete" title="' . esc_attr__('Xóa', 'lx-landing') . '">×</button>'
                . '</span></div>';
        }

        return '<section' . $attrs . '>' . $overlay . $body . '</section>';
    }
}
