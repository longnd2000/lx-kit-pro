<?php
/**
 * LX Kit Pro — WooCommerce Extension Modules Loader
 *
 * Nạp các công cụ quản trị WooCommerce và 5 tính năng mở rộng thuộc LX Kit Pro:
 * Đăng nhập Google, Flash Sale, Thông báo Tele, Add-on service, Giỏ hàng AI.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

function lx_kit_pro_woo_init_framework()
{
    if (!class_exists('WooCommerce')) {
        return;
    }

    if (!defined('LX_KIT_WOO_PATH')) {
        define('LX_KIT_WOO_PATH', LX_KIT_PRO_PATH . 'inc-woo/');
    }
    if (!defined('LX_KIT_WOO_URL')) {
        define('LX_KIT_WOO_URL', LX_KIT_PRO_URL . 'inc-woo/');
    }

    $woo_modules = [
        'woo-kit-options.php'          => true,
        'telegram-notify.php'          => true,
        'google-login.php'             => true,
        'global-services.php'          => true,
        'flash-sale.php'               => (is_admin() || get_option('options_lx_fs_enable', false)),
        'ai-cart.php'                  => (is_admin() || wp_doing_ajax() || get_option('options_lx_woo_ai_cart_enable', false)),
        'product-views.php'            => true,
        'hooks-admin-invoice.php'      => true,
        'admin-lang-tool.php'          => true,
        'admin-ai-import-product.php'  => true,
        'admin-orders-dashboard.php'   => (is_admin() || wp_doing_ajax()),
        'admin-products-dashboard.php' => (is_admin() || wp_doing_ajax()),
    ];

    foreach ($woo_modules as $module => $should_load) {
        if (!$should_load) {
            continue;
        }

        $module_path = LX_KIT_WOO_PATH . $module;
        if (file_exists($module_path)) {
            require_once $module_path;
        }
    }
}

add_action('after_setup_theme', 'lx_kit_pro_woo_init_framework', 10);
