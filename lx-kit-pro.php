<?php
/**
 * Plugin Name:       LX Kit Pro
 * Plugin URI:        https://github.com/longnd2000
 * Description:       Bộ công cụ hỗ trợ & mở rộng toàn diện cho WordPress & WooCommerce (Bảo mật, Quét mã độc, Quản lý Đơn hàng & Sản phẩm, Smart Plugin, Post Demo, Smart Translate, AI Tools, Menu Admin Nổi Bật). Không can thiệp giao diện UI của theme, độc lập không cần ACF Pro, tương thích Flatsome, Elementor và LX Landing.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            longnd2000
 * Author URI:        https://github.com/longnd2000
 * License:           GNU General Public License v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('LX_KIT_PRO_ACTIVE')) {
    define('LX_KIT_PRO_ACTIVE', true);
}

if (!defined('LX_KIT_PRO_VERSION')) {
    define('LX_KIT_PRO_VERSION', '1.0.0');
}

if (!defined('LX_KIT_PRO_FILE')) {
    define('LX_KIT_PRO_FILE', __FILE__);
}

if (!defined('LX_KIT_PRO_BASENAME')) {
    define('LX_KIT_PRO_BASENAME', plugin_basename(__FILE__));
}

if (!defined('LX_KIT_PRO_PATH')) {
    define('LX_KIT_PRO_PATH', plugin_dir_path(__FILE__));
}

if (!defined('LX_KIT_PRO_URL')) {
    define('LX_KIT_PRO_URL', plugin_dir_url(__FILE__));
}

if (!defined('WP_MEMORY_LIMIT')) {
    define('WP_MEMORY_LIMIT', '256M');
}

if (!defined('WP_MAX_MEMORY_LIMIT')) {
    define('WP_MAX_MEMORY_LIMIT', '512M');
}

// ── 1. Native Storage & Custom UI System (Zero ACF Dependency) ──────────
require_once LX_KIT_PRO_PATH . 'inc/ui-system/class-lx-kit-storage.php';
require_once LX_KIT_PRO_PATH . 'inc/ui-system/class-lx-kit-ui.php';

// ── 2. Load Extension Modules (inc/) ────────────────────────────────────
if (file_exists(LX_KIT_PRO_PATH . 'inc/index.php')) {
    require_once LX_KIT_PRO_PATH . 'inc/index.php';
}

// ── 3. Load WooCommerce Admin/Backend Modules (inc-woo/) ────────────────
if (file_exists(LX_KIT_PRO_PATH . 'inc-woo/main.php')) {
    require_once LX_KIT_PRO_PATH . 'inc-woo/main.php';
}

/**
 * Flush rewrite rules khi kích hoạt plugin.
 */
function lx_kit_pro_activate()
{
    update_option('lx_kit_pro_flush_rewrite', 1);
    if (get_option('lx_kit_pro_plugin_password_md5', '') === '') {
        update_option('lx_kit_pro_plugin_password_md5', '7a0826ff511fa1160a10410f7a02157f', false);
    }
    if (class_exists('LX_Kit_Lead_Inbox')) {
        LX_Kit_Lead_Inbox::get_instance()->ensure_storage_ready();
    }
}
register_activation_hook(__FILE__, 'lx_kit_pro_activate');

/**
 * Dọn lịch cron tự cập nhật khi hủy kích hoạt plugin.
 */
function lx_kit_pro_deactivate()
{
    if (function_exists('wp_clear_scheduled_hook')) {
        wp_clear_scheduled_hook('lx_kit_pro_auto_update_cron');
    }
}
register_deactivation_hook(__FILE__, 'lx_kit_pro_deactivate');

add_action('init', 'lx_kit_pro_maybe_flush_rewrites', 99);
function lx_kit_pro_maybe_flush_rewrites()
{
    if (get_option('lx_kit_pro_flush_rewrite')) {
        delete_option('lx_kit_pro_flush_rewrite');
        flush_rewrite_rules();
    }
}

/**
 * Liên kết nhanh ở màn hình Plugins.
 */
function lx_kit_pro_plugin_action_links($links)
{
    $custom   = [];
    $license_slug = (function_exists('lx_kit_has_general_settings') && lx_kit_has_general_settings())
        ? 'lx-kit-pro-license'
        : 'lx-kit-pro';

    $custom[] = '<a href="' . htmlspecialchars(admin_url('admin.php?page=' . $license_slug), ENT_QUOTES, 'UTF-8') . '">' . __('Bản quyền', 'lx-landing') . '</a>';

    if (function_exists('lx_kit_has_general_settings') && lx_kit_has_general_settings()) {
        $custom[] = '<a href="' . htmlspecialchars(admin_url('admin.php?page=lx-kit-pro'), ENT_QUOTES, 'UTF-8') . '">' . __('Cài đặt', 'lx-landing') . '</a>';
    }
    if (function_exists('lx_kit_is_module_enabled') && lx_kit_is_module_enabled('dev_maintenance_tools')) {
        $custom[] = '<a href="' . htmlspecialchars(admin_url('admin.php?page=lx-kit-pro-plugins'), ENT_QUOTES, 'UTF-8') . '">' . __('Smart Plugins', 'lx-landing') . '</a>';
    }
    return array_merge($custom, $links);
}
add_filter('plugin_action_links_' . LX_KIT_PRO_BASENAME, 'lx_kit_pro_plugin_action_links');
