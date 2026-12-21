<?php
/**
 * Auto Update Plugins Module
 *
 * Tự động cập nhật các plugin và chặn thông báo cập nhật cho các plugin đặc thù.
 * 
 * @package Child_Theme
 */

/**
 * Disable update notifications for specific custom plugins.
 *
 * @param object $value Update plugins transient object.
 * @return object Modified update plugins transient object.
 */
function lx_disable_specific_plugin_updates($value)
{
    if (isset($value) && is_object($value)) {
        // Advanced Custom Fields PRO
        if (isset($value->response['advanced-custom-fields-pro/acf.php'])) {
            unset($value->response['advanced-custom-fields-pro/acf.php']);
        }
    }
    return $value;
}
add_filter('site_transient_update_plugins', 'lx_disable_specific_plugin_updates');

/**
 * Filter to enable automatic updates for all plugins except ACF Pro.
 *
 * @param bool   $update Whether to enable automatic updates for the plugin.
 * @param object $item   The plugin update object.
 * @return bool True to auto-update, false to skip.
 */
function lx_auto_update_plugins($update, $item)
{
    // Skip auto-updating for Advanced Custom Fields Pro
    if (isset($item->slug) && $item->slug === 'advanced-custom-fields-pro') {
        return false;
    }

    if (isset($item->plugin) && strpos($item->plugin, 'advanced-custom-fields-pro/') === 0) {
        return false;
    }

    return true;
}
add_filter('auto_update_plugin', 'lx_auto_update_plugins', 10, 2);

/**
 * Filter to enable automatic updates for all themes.
 */
add_filter('auto_update_theme', '__return_true');
