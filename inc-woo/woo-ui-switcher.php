<?php
/**
 * LX Kit Pro — WooCommerce UI Switcher & Template Installer
 *
 * Quản lý bộ template WooCommerce đóng gói sẵn trong plugin (inc-woo/templates/woocommerce/),
 * cùng CSS/JS riêng (assets/css/lx-woo-ui.css & assets/js/lx-woo-ui.js) chỉ nạp
 * trên các trang thuộc WooCommerce để không ảnh hưởng giao diện theme của khách hàng.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('LX_WOO_UI_MARKER_FILE')) {
    define('LX_WOO_UI_MARKER_FILE', '.lx-kit-woo-ui');
}

/**
 * Kiểm tra trạng thái bật/tắt UI Woo LX Kit.
 * Chỉ trả về true khi option đang bật VÀ theme đang active thực sự đang cài
 * bộ WooCommerce template của LX Kit Pro (có file marker .lx-kit-woo-ui).
 *
 * @return bool
 */
function lx_woo_ui_is_enabled()
{
    if (get_option('options_lx_woo_ui_enabled', '0') !== '1') {
        return false;
    }

    $marker_path = trailingslashit(get_stylesheet_directory()) . 'woocommerce/' . LX_WOO_UI_MARKER_FILE;
    return file_exists($marker_path);
}

/**
 * Khai báo hỗ trợ WooCommerce cho theme nếu đang bật UI Woo LX Kit.
 */
add_action('after_setup_theme', 'lx_woo_ui_ensure_theme_support', 30);
function lx_woo_ui_ensure_theme_support()
{
    if (!lx_woo_ui_is_enabled() || !class_exists('WooCommerce')) {
        return;
    }

    if (!current_theme_supports('woocommerce')) {
        add_theme_support('woocommerce');
    }
    if (!current_theme_supports('wc-product-gallery-zoom')) {
        add_theme_support('wc-product-gallery-zoom');
    }
    if (!current_theme_supports('wc-product-gallery-lightbox')) {
        add_theme_support('wc-product-gallery-lightbox');
    }
    // Single product gallery uses Slick (.lx_main_slider); disable FlexSlider to prevent flexAnimate errors
    add_filter('woocommerce_single_product_flexslider_enabled', '__return_false', 99);
}

/**
 * Xác định trang hiện tại có phải trang thuộc WooCommerce hay không.
 *
 * @return bool
 */
function lx_woo_ui_is_woo_page()
{
    if (!class_exists('WooCommerce')) {
        return false;
    }
    return (function_exists('is_woocommerce') && is_woocommerce())
        || (function_exists('is_cart') && is_cart())
        || (function_exists('is_checkout') && is_checkout())
        || (function_exists('is_account_page') && is_account_page());
}

/**
 * Đăng ký page template riêng "LX Kit Pro — WooCommerce Page" trong trình sửa trang.
 */
add_filter('theme_page_templates', 'lx_woo_ui_register_page_template');
function lx_woo_ui_register_page_template($templates)
{
    if (!lx_woo_ui_is_enabled()) {
        return $templates;
    }
    $templates['lx-kit-woo-page.php'] = __('LX Kit Pro — WooCommerce Page', 'lx-landing');
    return $templates;
}

/**
 * Ưu tiên nạp bộ template WooCommerce / page template riêng của LX Kit Pro
 * khi đang bật UI Woo LX Kit (hỗ trợ cả Classic Theme lẫn Block Theme / FSE).
 */
add_filter('template_include', 'lx_woo_ui_force_single_product_template', 99);
function lx_woo_ui_force_single_product_template($template)
{
    if (!lx_woo_ui_is_enabled() || !class_exists('WooCommerce')) {
        return $template;
    }

    if (is_singular('product')) {
        $is_block = function_exists('wp_is_block_theme') && wp_is_block_theme();
        if ($is_block) {
            $fse_tpl = LX_KIT_PRO_PATH . 'inc-woo/templates/fse-single-product.php';
            if (file_exists($fse_tpl)) {
                return $fse_tpl;
            }
        }
        $classic_tpl = LX_KIT_PRO_PATH . 'inc-woo/templates/woocommerce/single-product.php';
        if (file_exists($classic_tpl)) {
            return $classic_tpl;
        }
    }

    $is_selected_tpl = is_page() && get_page_template_slug(get_queried_object_id()) === 'lx-kit-woo-page.php';
    $is_woo_screen   = (function_exists('is_shop') && (is_shop() || is_product_taxonomy()))
        || (function_exists('is_cart') && is_cart())
        || (function_exists('is_checkout') && is_checkout())
        || (function_exists('is_account_page') && is_account_page());

    if ($is_selected_tpl || $is_woo_screen) {
        $woo_page_tpl = LX_KIT_PRO_PATH . 'inc-woo/templates/lx-woo-page.php';
        if (file_exists($woo_page_tpl)) {
            return $woo_page_tpl;
        }
    }

    return $template;
}

add_filter('woocommerce_locate_template', 'lx_woo_ui_locate_plugin_template', 20, 3);
function lx_woo_ui_locate_plugin_template($template, $template_name, $template_path)
{
    if (!lx_woo_ui_is_enabled()) {
        return $template;
    }

    $plugin_tpl = LX_KIT_PRO_PATH . 'inc-woo/templates/woocommerce/' . ltrim((string) $template_name, '/');
    if (file_exists($plugin_tpl)) {
        return $plugin_tpl;
    }

    return $template;
}

/**
 * Thêm class body riêng trên các trang WooCommerce khi bật UI Woo LX Kit.
 * Bao gồm lx_landing_woo và lx_landing_woo_default để nhận toàn bộ CSS Woo của lx-landing.
 */
add_filter('body_class', 'lx_woo_ui_add_body_class', 20);
function lx_woo_ui_add_body_class($classes)
{
    if (lx_woo_ui_is_enabled() && lx_woo_ui_is_woo_page()) {
        $classes[] = 'lx-woo-ui-active';
        $classes[] = 'lx_landing_woo';
        $classes[] = 'lx_landing_woo_default';
    }
    return $classes;
}

/**
 * Chỉ nạp CSS/JS UI Woo LX Kit trên các trang thuộc WooCommerce.
 * Chạy ở priority 9999 để luôn in SAU CSS của theme & WooCommerce gốc.
 */
add_action('wp_enqueue_scripts', 'lx_woo_ui_enqueue_frontend_assets', 9999);
function lx_woo_ui_enqueue_frontend_assets()
{
    if (is_admin() || !lx_woo_ui_is_enabled() || !lx_woo_ui_is_woo_page()) {
        return;
    }

    // Đọc hệ thống màu/font/bo góc từ cài đặt chung LX Page Builder (nếu bật use_custom_colors),
    // fallback về đúng bộ token chuẩn WooCommerce/LX (#1d3f78, #0284c7, #f8fafc, #0f172a).
    $pb_global = (class_exists('LX_PB_Storage') && method_exists('LX_PB_Storage', 'get_global_settings'))
        ? LX_PB_Storage::get_global_settings()
        : [];
    $use_custom = !empty($pb_global['use_custom_colors']);

    // Tải Google Font theo cấu hình hệ thống (mặc định Be Vietnam Pro đầy đủ dấu tiếng Việt)
    $font_url = '';
    $body_font_stack = '"Be Vietnam Pro", "Hiragino Kaku Gothic ProN", "Hiragino Sans", "Yu Gothic Medium", "Noto Sans JP", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
    if (class_exists('LX_PB_Storage') && !empty($pb_global)) {
        $custom_font_url = LX_PB_Storage::build_google_fonts_url($pb_global);
        if ($custom_font_url !== '') {
            $font_url = $custom_font_url;
        }
        $catalog   = LX_PB_Storage::get_google_fonts();
        $body_name = isset($pb_global['body_font']) ? (string) $pb_global['body_font'] : '';
        if ($body_name !== '' && isset($catalog[$body_name]) && !empty($catalog[$body_name]['family'])) {
            $body_font_stack = "'" . $catalog[$body_name]['family'] . "', " . $catalog[$body_name]['fallback'];
        }
    }
    if ($font_url === '') {
        $font_url = 'https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&display=swap';
    }
    if (!wp_style_is('lx-kit-woo-system-font', 'enqueued')) {
        wp_enqueue_style('lx-kit-woo-system-font', $font_url, [], null);
    }

    // Đảm bảo có FontAwesome 6 cho các icon trong template Woo (giỏ hàng, đăng nhập, video gallery, mũi tên...)
    if (!wp_style_is('font-awesome-free', 'enqueued')
        && !wp_style_is('font-awesome', 'enqueued')
        && !wp_style_is('fontawesome', 'enqueued')
        && !wp_style_is('lx-kit-fontawesome', 'enqueued')) {
        wp_enqueue_style(
            'lx-kit-fontawesome',
            'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css',
            [],
            '6.4.2'
        );
    }

    $bs4_path = LX_KIT_PRO_PATH . 'assets/css/lx-woo-bs4-grid.css';
    if (file_exists($bs4_path)) {
        wp_enqueue_style(
            'lx-kit-woo-bs4-grid',
            LX_KIT_PRO_URL . 'assets/css/lx-woo-bs4-grid.css',
            [],
            (string) filemtime($bs4_path)
        );
    }

    $css_path = LX_KIT_PRO_PATH . 'assets/css/lx-woo-ui.css';
    if (file_exists($css_path)) {
        $css_deps = [];
        foreach (['woocommerce-layout', 'woocommerce-smallscreen', 'woocommerce-general', 'global-styles', 'lx-kit-woo-bs4-grid'] as $dep_handle) {
            if (wp_style_is($dep_handle, 'enqueued') || wp_style_is($dep_handle, 'registered')) {
                $css_deps[] = $dep_handle;
            }
        }
        wp_enqueue_style(
            'lx-kit-woo-ui',
            LX_KIT_PRO_URL . 'assets/css/lx-woo-ui.css',
            $css_deps,
            (string) filemtime($css_path)
        );
    }

    $jp_css_path = LX_KIT_PRO_PATH . 'assets/css/lx-woo-jp-minimal.css';
    if (file_exists($jp_css_path)) {
        wp_enqueue_style(
            'lx-kit-woo-jp-minimal',
            LX_KIT_PRO_URL . 'assets/css/lx-woo-jp-minimal.css',
            wp_style_is('lx-kit-woo-ui', 'enqueued') ? ['lx-kit-woo-ui'] : $css_deps,
            (string) filemtime($jp_css_path)
        );

        // Đồng bộ biến màu/font/bo góc từ cài đặt chung toàn site xuống CSS Woo & Header/Footer
        $def_primary = '#1d3f78';
        $def_accent  = '#0284c7';
        $def_surface = '#f8fafc';
        $def_text    = '#0f172a';
        $def_radius  = 8;
        $def_max_w   = 1280;

        $sanitize_c = static function ($val, $fallback) {
            if (class_exists('LX_PB_Registry') && method_exists('LX_PB_Registry', 'sanitize_color')) {
                $clean = LX_PB_Registry::sanitize_color((string) $val);
                if ($clean !== '') {
                    return $clean;
                }
            }
            return preg_match('/^#[0-9a-fA-F]{3,6}$/', (string) $val) ? (string) $val : $fallback;
        };

        $t_primary = $use_custom ? $sanitize_c($pb_global['primary_color'] ?? '', $def_primary) : $def_primary;
        $t_accent  = $use_custom ? $sanitize_c($pb_global['accent_color'] ?? '', $def_accent) : $def_accent;
        $t_surface = $use_custom ? $sanitize_c($pb_global['surface_color'] ?? '', $def_surface) : $def_surface;
        $t_text    = $use_custom ? $sanitize_c($pb_global['text_color'] ?? '', $def_text) : $def_text;
        $t_radius  = $use_custom ? max(0, min(20, (int) ($pb_global['border_radius'] ?? $def_radius))) : $def_radius;
        $t_max_w   = !empty($pb_global['max_width']) ? max(960, min(1600, (int) $pb_global['max_width'])) : $def_max_w;
        $t_rad_crd = min(24, $t_radius + 4);

        $token_css = sprintf(
            ':root, html body.lx_landing_woo.lx-woo-ui-active {'
            . '--primary:%1$s;'
            . '--secondary:%2$s;'
            . '--info:%2$s;'
            . '--surface-soft:%3$s;'
            . '--heading-color:%4$s;'
            . '--content:color-mix(in srgb, %4$s 82%%, #475569);'
            . '--lx-primary-font:%5$s;'
            . '--font-main:%5$s;'
            . '--radius-btn:%6$dpx;'
            . '--radius-input:%6$dpx;'
            . '--radius-card:%7$dpx;'
            . '--lx-pb-primary:%1$s;'
            . '--lx-pb-accent:%2$s;'
            . '--lx-pb-surface:%3$s;'
            . '--lx-pb-text:%4$s;'
            . '--lx-pb-max-w:%8$dpx;'
            . '--lx-hf-primary:%1$s;'
            . '--lx-hf-primary-dark:color-mix(in srgb, %1$s 86%%, #000000);'
            . '--lx-hf-primary-soft:color-mix(in srgb, %1$s 8%%, #ffffff);'
            . '--lx-hf-heading:%4$s;'
            . '--lx-hf-font:%5$s;'
            . '--lx-hf-radius-btn:%6$dpx;'
            . '--lx-hf-radius-card:%7$dpx;'
            . '--lx-hf-max-w:%8$dpx;'
            . '--jp-max-w:%8$dpx;'
            . '}',
            $t_primary,
            $t_accent,
            $t_surface,
            $t_text,
            $body_font_stack,
            $t_radius,
            $t_rad_crd,
            $t_max_w
        );
        wp_add_inline_style('lx-kit-woo-jp-minimal', $token_css);
    }

    $slick_css_path = LX_KIT_PRO_PATH . 'assets/vendor/slick/slick.css';
    $slick_js_path  = LX_KIT_PRO_PATH . 'assets/vendor/slick/slick.min.js';
    $js_deps        = ['jquery'];

    if (file_exists($slick_css_path) && !wp_style_is('lx-kit-slick', 'enqueued') && !wp_style_is('slick', 'enqueued')) {
        wp_enqueue_style(
            'lx-kit-slick',
            LX_KIT_PRO_URL . 'assets/vendor/slick/slick.css',
            [],
            (string) filemtime($slick_css_path)
        );
    }
    if (file_exists($slick_js_path) && !wp_script_is('lx-landing-slick-js', 'enqueued') && !wp_script_is('slick', 'enqueued')) {
        wp_enqueue_script(
            'lx-kit-slick',
            LX_KIT_PRO_URL . 'assets/vendor/slick/slick.min.js',
            ['jquery'],
            (string) filemtime($slick_js_path),
            true
        );
        $js_deps[] = 'lx-kit-slick';
    }

    $js_path = LX_KIT_PRO_PATH . 'assets/js/lx-woo-ui.js';
    if (file_exists($js_path)) {
        wp_enqueue_script(
            'lx-kit-woo-ui',
            LX_KIT_PRO_URL . 'assets/js/lx-woo-ui.js',
            $js_deps,
            (string) filemtime($js_path),
            true
        );

        // Cung cấp biến lxMainData cho woocommerce.js (tránh lỗi undefined trên theme khách)
        wp_localize_script('lx-kit-woo-ui', 'lxMainData', [
            'ajaxUrl'     => admin_url('admin-ajax.php'),
            'homeUrl'     => home_url('/'),
            'cartUrl'     => function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/cart/'),
            'checkoutUrl' => function_exists('wc_get_checkout_url') ? wc_get_checkout_url() : home_url('/checkout/'),
            'nonce'       => wp_create_nonce('lx_woo_ui_nonce'),
        ]);
    }
}

/**
 * Sao chép đệ quy 1 thư mục.
 *
 * @param string $src Đường dẫn nguồn.
 * @param string $dst Đường dẫn đích.
 * @return bool
 */
function lx_woo_ui_copy_dir($src, $dst)
{
    $src = rtrim((string) $src, '/\\');
    $dst = rtrim((string) $dst, '/\\');

    if (!is_dir($src)) {
        return false;
    }
    if (!is_dir($dst) && !wp_mkdir_p($dst)) {
        return false;
    }

    $items = @scandir($src);
    if (!is_array($items)) {
        return false;
    }

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $from = $src . DIRECTORY_SEPARATOR . $item;
        $to   = $dst . DIRECTORY_SEPARATOR . $item;
        if (is_dir($from)) {
            if (!lx_woo_ui_copy_dir($from, $to)) {
                return false;
            }
        } else {
            if (!@copy($from, $to)) {
                return false;
            }
        }
    }

    return true;
}

/**
 * Xóa đệ quy 1 thư mục (chỉ dùng cho thư mục có marker .lx-kit-woo-ui).
 *
 * @param string $dir Đường dẫn thư mục.
 * @return bool
 */
function lx_woo_ui_delete_dir($dir)
{
    if (!is_dir($dir)) {
        return true;
    }
    $items = @scandir($dir);
    if (!is_array($items)) {
        return false;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path)) {
            if (!lx_woo_ui_delete_dir($path)) {
                return false;
            }
        } else {
            if (!@unlink($path)) {
                return false;
            }
        }
    }
    return @rmdir($dir);
}

/**
 * Render giao diện nút "Sử dụng UI Woo LX Kit" trong trang admin Woo Mở rộng.
 *
 * @return string
 */
function lx_woo_ui_get_admin_panel_html()
{
    if (!is_admin() || !isset($_GET['page']) || $_GET['page'] !== 'lx-kit-woo-extended') {
        return '';
    }

    $theme      = wp_get_theme();
    $theme_dir  = get_stylesheet_directory();
    $theme_name = $theme ? $theme->get('Name') : basename($theme_dir);
    $theme_slug = get_stylesheet();
    $target_dir = trailingslashit($theme_dir) . 'woocommerce';
    $has_marker = file_exists(trailingslashit($target_dir) . LX_WOO_UI_MARKER_FILE);
    $meta       = get_option('lx_woo_ui_backup_meta', []);
    $bk_name    = (is_array($meta) && ($meta['theme'] ?? '') === $theme_slug && !empty($meta['backup_dir']))
        ? (string) $meta['backup_dir']
        : '';
    $bk_exists  = ($bk_name !== '' && is_dir(trailingslashit($theme_dir) . $bk_name));
    $is_active  = lx_woo_ui_is_enabled() && $has_marker;

    ob_start();
    ?>
    <div class="lx-woo-ui-switcher-box">
        <div class="lx-woo-ui-status-line">
            <span class="lx-woo-ui-pill <?php echo $is_active ? 'is-on' : 'is-off'; ?>">
                <?php echo htmlspecialchars($is_active ? __('Đang dùng UI Woo LX Kit', 'lx-landing') : __('Đang dùng UI Woo của theme', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
            </span>
            <span class="lx-woo-ui-theme-info">
                <?php echo htmlspecialchars(sprintf(__('Theme đang active: %s (%s)', 'lx-landing'), $theme_name, $theme_slug), ENT_QUOTES, 'UTF-8'); ?>
                <?php if ($bk_exists) : ?>
                    — <?php echo htmlspecialchars(sprintf(__('Bản sao lưu: %s', 'lx-landing'), $bk_name), ENT_QUOTES, 'UTF-8'); ?>
                <?php endif; ?>
            </span>
        </div>

        <p class="lx-woo-ui-desc">
            <?php echo htmlspecialchars(__('Khi bấm nút bên dưới, hệ thống tự tìm thư mục woocommerce của theme đang kích hoạt, đổi tên thành woocommerce_bk (không ghi đè bản backup cũ), sau đó nạp bộ template WooCommerce của LX Kit Pro kèm CSS/JS riêng (chỉ áp dụng trên các trang WooCommerce).', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
        </p>

        <div class="lx-woo-ui-actions">
            <button type="button" id="lx_woo_ui_apply_btn" class="button button-primary">
                <?php echo htmlspecialchars($is_active ? __('Cập nhật lại UI Woo LX Kit', 'lx-landing') : __('Sử dụng UI Woo LX Kit', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
            </button>
            <?php if ($has_marker || $bk_exists) : ?>
                <button type="button" id="lx_woo_ui_restore_btn" class="button">
                    <?php echo htmlspecialchars(__('Khôi phục UI Woo của theme gốc', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                </button>
            <?php endif; ?>
            <span class="spinner" id="lx_woo_ui_spinner" style="float:none;margin:0 4px;"></span>
        </div>
        <div id="lx_woo_ui_msg" class="lx-woo-ui-msg" style="display:none;"></div>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * AJAX: Áp dụng UI Woo LX Kit (backup theme/woocommerce -> woocommerce_bk & copy template mới).
 */
add_action('wp_ajax_lx_woo_ui_apply', 'lx_woo_ui_ajax_apply');
function lx_woo_ui_ajax_apply()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Bạn không có quyền thực hiện thao tác này.', 'lx-landing')]);
    }
    if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'lx_woo_ui_switcher_nonce')) {
        wp_send_json_error(['message' => __('Phiên làm việc không hợp lệ, vui lòng tải lại trang.', 'lx-landing')]);
    }

    $source_dir = LX_KIT_PRO_PATH . 'inc-woo/templates/woocommerce';
    if (!is_dir($source_dir)) {
        wp_send_json_error(['message' => __('Không tìm thấy bộ template WooCommerce nguồn trong plugin LX Kit Pro.', 'lx-landing')]);
    }

    $theme_dir  = rtrim(get_stylesheet_directory(), '/\\');
    $theme_slug = get_stylesheet();
    $target_dir = $theme_dir . DIRECTORY_SEPARATOR . 'woocommerce';
    $marker     = $target_dir . DIRECTORY_SEPARATOR . LX_WOO_UI_MARKER_FILE;

    $meta    = get_option('lx_woo_ui_backup_meta', []);
    $bk_name = (is_array($meta) && ($meta['theme'] ?? '') === $theme_slug && !empty($meta['backup_dir']))
        ? (string) $meta['backup_dir']
        : '';

    if (is_dir($target_dir)) {
        if (file_exists($marker)) {
            // Đang là bản của LX Kit Pro -> xóa để cập nhật bản mới nhất
            if (!lx_woo_ui_delete_dir($target_dir)) {
                wp_send_json_error(['message' => __('Không thể làm mới thư mục woocommerce hiện tại (kiểm tra quyền ghi).', 'lx-landing')]);
            }
        } else {
            // Thư mục gốc của theme -> backup sang woocommerce_bk (không ghi đè backup cũ)
            $new_bk_name = 'woocommerce_bk';
            if (file_exists($theme_dir . DIRECTORY_SEPARATOR . $new_bk_name)) {
                $new_bk_name = 'woocommerce_bk_' . date('Ymd_His');
            }
            $new_bk_path = $theme_dir . DIRECTORY_SEPARATOR . $new_bk_name;
            if (!@rename($target_dir, $new_bk_path)) {
                wp_send_json_error(['message' => __('Không thể đổi tên thư mục woocommerce sang ' . $new_bk_name . ' (kiểm tra quyền ghi).', 'lx-landing')]);
            }
            $bk_name = $new_bk_name;
        }
    }

    if (!lx_woo_ui_copy_dir($source_dir, $target_dir)) {
        // Khôi phục backup ngay nếu copy lỗi
        if ($bk_name !== '' && is_dir($theme_dir . DIRECTORY_SEPARATOR . $bk_name) && !is_dir($target_dir)) {
            @rename($theme_dir . DIRECTORY_SEPARATOR . $bk_name, $target_dir);
        }
        wp_send_json_error(['message' => __('Không thể sao chép bộ template WooCommerce sang theme hiện tại.', 'lx-landing')]);
    }

    // Đánh dấu thư mục thuộc LX Kit Pro
    @file_put_contents(
        $target_dir . DIRECTORY_SEPARATOR . LX_WOO_UI_MARKER_FILE,
        "Installed by LX Kit Pro at " . current_time('Y-m-d H:i:s') . "\n"
    );

    update_option('options_lx_woo_ui_enabled', '1', false);
    update_option('lx_woo_ui_backup_meta', [
        'theme'      => $theme_slug,
        'backup_dir' => $bk_name,
        'applied_at' => current_time('Y-m-d H:i:s'),
    ], false);

    $msg = $bk_name !== ''
        ? sprintf(__('Đã áp dụng UI Woo LX Kit thành công! Thư mục gốc đã được sao lưu thành <code>%s</code>.', 'lx-landing'), htmlspecialchars($bk_name, ENT_QUOTES, 'UTF-8'))
        : __('Đã áp dụng UI Woo LX Kit thành công!', 'lx-landing');

    wp_send_json_success(['message' => $msg]);
}

/**
 * AJAX: Khôi phục thư mục woocommerce_bk về lại theme gốc.
 */
add_action('wp_ajax_lx_woo_ui_restore', 'lx_woo_ui_ajax_restore');
function lx_woo_ui_ajax_restore()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Bạn không có quyền thực hiện thao tác này.', 'lx-landing')]);
    }
    if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'lx_woo_ui_switcher_nonce')) {
        wp_send_json_error(['message' => __('Phiên làm việc không hợp lệ, vui lòng tải lại trang.', 'lx-landing')]);
    }

    $theme_dir  = rtrim(get_stylesheet_directory(), '/\\');
    $theme_slug = get_stylesheet();
    $target_dir = $theme_dir . DIRECTORY_SEPARATOR . 'woocommerce';
    $marker     = $target_dir . DIRECTORY_SEPARATOR . LX_WOO_UI_MARKER_FILE;

    if (is_dir($target_dir)) {
        if (!file_exists($marker)) {
            wp_send_json_error(['message' => __('Thư mục woocommerce hiện tại không do LX Kit Pro cài đặt nên không thể tự xóa.', 'lx-landing')]);
        }
        if (!lx_woo_ui_delete_dir($target_dir)) {
            wp_send_json_error(['message' => __('Không thể xóa thư mục woocommerce của LX Kit Pro.', 'lx-landing')]);
        }
    }

    $meta    = get_option('lx_woo_ui_backup_meta', []);
    $bk_name = (is_array($meta) && ($meta['theme'] ?? '') === $theme_slug && !empty($meta['backup_dir']))
        ? (string) $meta['backup_dir']
        : '';

    $restored = false;
    if ($bk_name !== '') {
        $bk_path = $theme_dir . DIRECTORY_SEPARATOR . $bk_name;
        if (is_dir($bk_path)) {
            $restored = @rename($bk_path, $target_dir);
        }
    }

    update_option('options_lx_woo_ui_enabled', '0', false);
    delete_option('lx_woo_ui_backup_meta');

    $msg = $restored
        ? sprintf(__('Đã khôi phục thư mục gốc từ <code>%s</code> về <code>woocommerce</code> và tắt UI Woo LX Kit.', 'lx-landing'), htmlspecialchars($bk_name, ENT_QUOTES, 'UTF-8'))
        : __('Đã gỡ UI Woo LX Kit và tắt CSS/JS riêng.', 'lx-landing');

    wp_send_json_success(['message' => $msg]);
}

/**
 * CSS/JS cho nút chuyển đổi UI Woo LX Kit tại trang Woo Mở rộng.
 */
add_action('admin_footer', 'lx_woo_ui_admin_footer_js');
function lx_woo_ui_admin_footer_js()
{
    if (!isset($_GET['page']) || $_GET['page'] !== 'lx-kit-woo-extended') {
        return;
    }
    ?>
    <style>
        .lx-woo-ui-switcher-box {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .lx-woo-ui-status-line {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
        }
        .lx-woo-ui-pill {
            display: inline-flex;
            align-items: center;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
        }
        .lx-woo-ui-pill.is-on {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #86efac;
        }
        .lx-woo-ui-pill.is-off {
            background: #f1f5f9;
            color: #475569;
            border: 1px solid #cbd5e1;
        }
        .lx-woo-ui-theme-info {
            font-size: 13px;
            color: #334155;
        }
        .lx-woo-ui-desc {
            margin: 0;
            font-size: 13px;
            color: #475569;
            line-height: 1.5;
        }
        .lx-woo-ui-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
        }
        .lx-woo-ui-msg {
            padding: 10px 14px;
            border-radius: 8px;
            font-size: 13px;
        }
        .lx-woo-ui-msg.is-ok {
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            color: #166534;
        }
        .lx-woo-ui-msg.is-err {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #991b1b;
        }
    </style>
    <script>
        jQuery(function ($) {
            function setBusy(busy) {
                $('#lx_woo_ui_apply_btn, #lx_woo_ui_restore_btn').prop('disabled', busy);
                $('#lx_woo_ui_spinner').toggleClass('is-active', busy);
            }

            $('#lx_woo_ui_apply_btn').on('click', function (e) {
                e.preventDefault();
                if (!window.confirm('<?php echo esc_js(__('Sao lưu thư mục woocommerce hiện tại thành woocommerce_bk và cài UI Woo LX Kit vào theme đang active?', 'lx-landing')); ?>')) {
                    return;
                }
                setBusy(true);
                $('#lx_woo_ui_msg').hide().removeClass('is-ok is-err');

                $.post(ajaxurl, {
                    action: 'lx_woo_ui_apply',
                    nonce: '<?php echo wp_create_nonce('lx_woo_ui_switcher_nonce'); ?>'
                }, function (res) {
                    setBusy(false);
                    if (res && res.success) {
                        $('#lx_woo_ui_msg').addClass('is-ok').html((res.data.message || '') + ' <?php echo esc_js(__('Đang tải lại trang...', 'lx-landing')); ?>').show();
                        setTimeout(function () { window.location.reload(); }, 900);
                    } else {
                        var err = (res && res.data && res.data.message) ? res.data.message : '<?php echo esc_js(__('Thao tác thất bại.', 'lx-landing')); ?>';
                        $('#lx_woo_ui_msg').addClass('is-err').text(err).show();
                    }
                }).fail(function () {
                    setBusy(false);
                    $('#lx_woo_ui_msg').addClass('is-err').text('<?php echo esc_js(__('Không thể kết nối máy chủ.', 'lx-landing')); ?>').show();
                });
            });

            $('#lx_woo_ui_restore_btn').on('click', function (e) {
                e.preventDefault();
                if (!window.confirm('<?php echo esc_js(__('Khôi phục lại thư mục woocommerce gốc của theme từ bản backup và tắt UI Woo LX Kit?', 'lx-landing')); ?>')) {
                    return;
                }
                setBusy(true);
                $('#lx_woo_ui_msg').hide().removeClass('is-ok is-err');

                $.post(ajaxurl, {
                    action: 'lx_woo_ui_restore',
                    nonce: '<?php echo wp_create_nonce('lx_woo_ui_switcher_nonce'); ?>'
                }, function (res) {
                    setBusy(false);
                    if (res && res.success) {
                        $('#lx_woo_ui_msg').addClass('is-ok').html((res.data.message || '') + ' <?php echo esc_js(__('Đang tải lại trang...', 'lx-landing')); ?>').show();
                        setTimeout(function () { window.location.reload(); }, 900);
                    } else {
                        var err = (res && res.data && res.data.message) ? res.data.message : '<?php echo esc_js(__('Khôi phục thất bại.', 'lx-landing')); ?>';
                        $('#lx_woo_ui_msg').addClass('is-err').text(err).show();
                    }
                }).fail(function () {
                    setBusy(false);
                    $('#lx_woo_ui_msg').addClass('is-err').text('<?php echo esc_js(__('Không thể kết nối máy chủ.', 'lx-landing')); ?>').show();
                });
            });
        });
    </script>
    <?php
}
