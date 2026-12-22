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
        'order-again.php'              => true,
        'myaccount-orders-enhance.php' => true,
        'affiliate.php'                => (bool) get_option('options_lx_aff_enable', false),
        'lx-wallet.php'                => (bool) (get_option('options_lx_woo_enable_wallet', false) || get_option('lx_wallet_enabled', 'no') === 'yes'),
        'support-tickets.php'          => true,
        'vn-address-2level.php'        => !empty(get_option('options_lx_woo_vn_address_2level_enable', 0)),
        'hooks-admin-invoice.php'      => true,
        'admin-lang-tool.php'          => true,
        'admin-ai-import-product.php'  => true,
        'admin-orders-dashboard.php'   => ((is_admin() || wp_doing_ajax()) && !empty(get_option('options_lx_woo_smart_order_enable', 0))),
        'admin-products-dashboard.php' => ((is_admin() || wp_doing_ajax()) && !empty(get_option('options_lx_woo_smart_product_enable', 0))),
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
