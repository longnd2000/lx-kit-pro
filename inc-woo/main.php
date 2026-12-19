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

    if (!function_exists('lx_kit_is_module_enabled')) {
        return;
    }

    if (!defined('LX_KIT_WOO_PATH')) {
        define('LX_KIT_WOO_PATH', LX_KIT_PRO_PATH . 'inc-woo/');
    }
    if (!defined('LX_KIT_WOO_URL')) {
        define('LX_KIT_WOO_URL', LX_KIT_PRO_URL . 'inc-woo/');
    }

    $has_smart_product   = lx_kit_is_module_enabled('woo_smart_product');
    $has_smart_order     = lx_kit_is_module_enabled('woo_smart_order');
    $has_ai_import       = lx_kit_is_module_enabled('woo_ai_import');
    $has_ai_cart         = lx_kit_is_module_enabled('woo_ai_cart');
    $has_wallet          = lx_kit_is_module_enabled('woo_wallet');
    $has_affiliate       = lx_kit_is_module_enabled('woo_affiliate');
    $has_flash_sale      = lx_kit_is_module_enabled('woo_flash_sale');
    $has_global_services = lx_kit_is_module_enabled('woo_global_services');
    $has_tickets         = lx_kit_is_module_enabled('woo_support_tickets');
    $has_google_login    = lx_kit_is_module_enabled('woo_google_login');
    $has_telegram        = lx_kit_is_module_enabled('woo_telegram');
    $has_vn_enhance      = lx_kit_is_module_enabled('woo_vn_enhance');

    $has_any_woo = $has_smart_product || $has_smart_order || $has_ai_import || $has_ai_cart
        || $has_wallet || $has_affiliate || $has_flash_sale || $has_global_services
        || $has_tickets || $has_google_login || $has_telegram || $has_vn_enhance;

    // Nếu chưa kích hoạt bất kỳ module WooCommerce nào -> ẩn 100%
    if (!$has_any_woo) {
        return;
    }

    $woo_modules = [
        'woo-kit-options.php'          => true,
        'telegram-notify.php'          => $has_telegram,
        'google-login.php'             => $has_google_login,
        'global-services.php'          => $has_global_services,
        'flash-sale.php'               => $has_flash_sale && (is_admin() || get_option('options_lx_fs_enable', false)),
        'ai-cart.php'                  => $has_ai_cart && (is_admin() || wp_doing_ajax() || get_option('options_lx_woo_ai_cart_enable', false)),
        'product-views.php'            => $has_smart_product,
        'order-again.php'              => $has_vn_enhance,
        'myaccount-orders-enhance.php' => $has_vn_enhance,
        'affiliate.php'                => $has_affiliate && (bool) get_option('options_lx_aff_enable', false),
        'lx-wallet.php'                => $has_wallet && (bool) (get_option('options_lx_woo_enable_wallet', false) || get_option('lx_wallet_enabled', 'no') === 'yes'),
        'support-tickets.php'          => $has_tickets,
        'vn-address-2level.php'        => $has_vn_enhance && !empty(get_option('options_lx_woo_vn_address_2level_enable', 0)),
        'hooks-admin-invoice.php'      => $has_smart_order,
        'admin-lang-tool.php'          => $has_vn_enhance,
        'admin-ai-import-product.php'  => $has_ai_import,
        'admin-orders-dashboard.php'   => $has_smart_order && ((is_admin() || wp_doing_ajax()) && !empty(get_option('options_lx_woo_smart_order_enable', 0))),
        'admin-products-dashboard.php' => $has_smart_product && ((is_admin() || wp_doing_ajax()) && !empty(get_option('options_lx_woo_smart_product_enable', 0))),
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
