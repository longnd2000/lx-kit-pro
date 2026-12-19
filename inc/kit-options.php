<?php
/**
 * LX Kit Pro — Dedicated Admin Menu Registration
 *
 * Đăng ký menu cấp 1 riêng biệt "LX Kit Pro" (slug: lx-kit-pro) tách biệt hoàn toàn
 * với "Theme Settings" (theme-settings) của theme LX Landing.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('lx_kit/init', 'lx_kit_pro_register_admin_pages', 5);
function lx_kit_pro_register_admin_pages()
{
    if (!function_exists('lx_kit_register_options_page') || !function_exists('lx_kit_register_options_sub_page')) {
        return;
    }

    // Khi chưa có module nào sử dụng trang Cài đặt chung (VD: chưa kích hoạt Key),
    // hoặc đang mở màn hình ẩn của tác giả (?page=lx-kit-pro&mod=admin),
    // trang chủ lx-kit-pro sẽ do LX_Kit_Pro_License đảm nhiệm.
    if (class_exists('LX_Kit_Pro_License') && LX_Kit_Pro_License::is_author_console_request()) {
        return;
    }
    if (function_exists('lx_kit_has_general_settings') && !lx_kit_has_general_settings()) {
        return;
    }

    lx_kit_register_options_page([
        'page_title' => __('LX Kit Pro', 'lx-landing'),
        'menu_title' => __('LX Kit Pro', 'lx-landing'),
        'menu_slug'  => 'lx-kit-pro',
        'capability' => 'manage_options',
        'redirect'   => false,
        'icon_url'   => 'dashicons-superhero-alt',
        'position'   => 3,
    ]);

    lx_kit_register_options_sub_page([
        'page_title'  => __('Cài đặt LX Kit Pro', 'lx-landing'),
        'menu_title'  => __('Cài đặt chung', 'lx-landing'),
        'parent_slug' => 'lx-kit-pro',
        'menu_slug'   => 'lx-kit-pro',
        'capability'  => 'manage_options',
        'position'    => 0,
    ]);
}
