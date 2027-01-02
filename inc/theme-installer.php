<?php
/**
 * LX Kit Pro — Bundled Base Theme Installer
 *
 * Tự động sao chép theme nền `lx-kit-base` từ plugin sang `wp-content/themes/lx-kit-base/`
 * khi kích hoạt plugin (chỉ copy khi thư mục đích CHƯA tồn tại để không bao giờ ghi đè
 * code tùy chỉnh của lập trình viên). Hiển thị thông báo 1-click để kích hoạt an toàn.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('LX_KIT_BASE_THEME_SLUG')) {
    define('LX_KIT_BASE_THEME_SLUG', 'lx-kit-base');
}

/**
 * Sao chép đệ quy thư mục theme đóng gói sang wp-content/themes/lx-kit-base/.
 *
 * @param string $src
 * @param string $dst
 * @return bool
 */
function lx_kit_copy_dir_recursive($src, $dst)
{
    if (!is_dir($src)) {
        return false;
    }

    if (!is_dir($dst) && !wp_mkdir_p($dst)) {
        return false;
    }

    $items = @scandir($src);
    if ($items === false) {
        return false;
    }

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $from = $src . DIRECTORY_SEPARATOR . $item;
        $to   = $dst . DIRECTORY_SEPARATOR . $item;

        if (is_dir($from)) {
            if (!lx_kit_copy_dir_recursive($from, $to)) {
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
 * Cài theme nền lx-kit-base vào wp-content/themes/ nếu chưa tồn tại.
 * Không tự switch_theme() để tránh làm ảnh hưởng website đang chạy theme khác.
 *
 * @return bool True nếu theme đã sẵn sàng trong wp-content/themes/lx-kit-base/.
 */
function lx_kit_maybe_install_base_theme()
{
    $src = LX_KIT_PRO_PATH . 'theme/' . LX_KIT_BASE_THEME_SLUG;
    $dst = trailingslashit(get_theme_root()) . LX_KIT_BASE_THEME_SLUG;

    // Không ghi đè nếu dev đã có thư mục theme này — vẫn đảm bảo /woocommerce/ được đồng bộ nếu chưa có marker
    if (is_dir($dst) && file_exists($dst . '/style.css')) {
        lx_kit_maybe_sync_woo_ui_to_base_theme();
        return true;
    }

    if (!is_dir($src) || !file_exists($src . '/style.css')) {
        return false;
    }

    $ok = lx_kit_copy_dir_recursive($src, $dst);
    if ($ok && function_exists('wp_clean_themes_cache')) {
        wp_clean_themes_cache();
    }

    if ($ok) {
        lx_kit_maybe_sync_woo_ui_to_base_theme();
    }

    return $ok;
}

/**
 * Tự động đồng bộ bộ template WooCommerce (`inc-woo/templates/woocommerce/`) + marker `.lx-kit-woo-ui`
 * sang `wp-content/themes/lx-kit-base/woocommerce/` (chỉ copy khi chưa có marker để không ghi đè code dev).
 *
 * @return bool
 */
function lx_kit_maybe_sync_woo_ui_to_base_theme()
{
    $dst_theme = trailingslashit(get_theme_root()) . LX_KIT_BASE_THEME_SLUG;
    if (!is_dir($dst_theme) || !file_exists($dst_theme . '/style.css')) {
        return false;
    }

    $dst_woo = $dst_theme . '/woocommerce';
    $marker  = $dst_woo . '/.lx-kit-woo-ui';
    if (file_exists($marker)) {
        return true;
    }

    $src_woo = LX_KIT_PRO_PATH . 'inc-woo/templates/woocommerce';
    if (!is_dir($src_woo)) {
        return false;
    }

    if (!lx_kit_copy_dir_recursive($src_woo, $dst_woo)) {
        return false;
    }

    @file_put_contents($marker, 'Installed by LX Kit Pro at ' . gmdate('Y-m-d H:i:s') . "\n");
    return true;
}

add_action('after_switch_theme', function () {
    if (get_stylesheet() === LX_KIT_BASE_THEME_SLUG) {
        lx_kit_maybe_sync_woo_ui_to_base_theme();
    }
});

/**
 * Xử lý hành động 1-click kích hoạt hoặc ẩn thông báo gợi ý theme nền.
 */
add_action('admin_init', 'lx_kit_handle_base_theme_notice_actions');
function lx_kit_handle_base_theme_notice_actions()
{
    if (!is_admin() || !current_user_can('switch_themes')) {
        return;
    }

    if (isset($_GET['lx_kit_dismiss_base_theme']) && $_GET['lx_kit_dismiss_base_theme'] === '1') {
        check_admin_referer('lx_kit_dismiss_base_theme_nonce');
        update_user_meta(get_current_user_id(), 'lx_kit_base_theme_notice_dismissed', 1);
        wp_safe_redirect(remove_query_arg(['lx_kit_dismiss_base_theme', '_wpnonce']));
        exit;
    }

    if (isset($_GET['lx_kit_activate_base_theme']) && $_GET['lx_kit_activate_base_theme'] === '1') {
        check_admin_referer('lx_kit_activate_base_theme_nonce');
        if (lx_kit_maybe_install_base_theme()) {
            switch_theme(LX_KIT_BASE_THEME_SLUG);
            wp_safe_redirect(admin_url('themes.php?activated=true'));
            exit;
        }
    }
}

/**
 * Hiển thị thông báo 1-click trong WP Admin khi lx-kit-base chưa được kích hoạt.
 */
add_action('admin_notices', 'lx_kit_render_base_theme_notice');
function lx_kit_render_base_theme_notice()
{
    if (!current_user_can('switch_themes')) {
        return;
    }

    $active_slug = get_stylesheet();
    if ($active_slug === LX_KIT_BASE_THEME_SLUG) {
        return;
    }

    if (get_user_meta(get_current_user_id(), 'lx_kit_base_theme_notice_dismissed', true)) {
        return;
    }

    $activate_url = wp_nonce_url(
        admin_url('index.php?lx_kit_activate_base_theme=1'),
        'lx_kit_activate_base_theme_nonce'
    );
    $dismiss_url = wp_nonce_url(
        add_query_arg('lx_kit_dismiss_base_theme', '1'),
        'lx_kit_dismiss_base_theme_nonce'
    );
    ?>
    <div class="notice notice-info" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;padding:12px 16px;border-left-color:#0f5c46;">
        <div style="font-size:13.5px;color:#1e293b;line-height:1.5;">
            <strong><?php esc_html_e('LX Kit Base Theme đã sẵn sàng:', 'lx-landing'); ?></strong>
            <?php esc_html_e('Theme nền siêu nhẹ (không Bootstrap, tối ưu tốc độ & dễ tùy chỉnh trong assets/css/custom.css và inc/custom.php).', 'lx-landing'); ?>
        </div>
        <div style="display:flex;align-items:center;gap:8px;flex-shrink:0;">
            <a href="<?php echo esc_url($activate_url); ?>" class="button button-primary" style="background:#0f5c46;border-color:#0f5c46;">
                <?php esc_html_e('Kích hoạt LX Kit Base', 'lx-landing'); ?>
            </a>
            <a href="<?php echo esc_url($dismiss_url); ?>" class="button">
                <?php esc_html_e('Để sau', 'lx-landing'); ?>
            </a>
        </div>
    </div>
    <?php
}
