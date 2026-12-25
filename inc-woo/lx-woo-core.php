<?php
/**
 * LX Kit Pro — WooCommerce Core Frontend Modules Loader (migrated from lx-landing)
 *
 * Chỉ nạp khi:
 * 1. WooCommerce đang hoạt động.
 * 2. Người dùng bật "Sử dụng UI Woo LX Kit" (options_lx_woo_ui_enabled = 1).
 * 3. Theme hiện tại KHÔNG phải lx-landing (tránh khai báo trùng hàm nếu theme cũ còn nạp inc-woo/).
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('after_setup_theme', 'lx_kit_pro_load_woo_core', 35);
function lx_kit_pro_load_woo_core()
{
    if (!class_exists('WooCommerce')) {
        return;
    }

    if (!function_exists('lx_woo_ui_is_enabled') || !lx_woo_ui_is_enabled()) {
        return;
    }

    // Nhường quyền nếu theme lx-landing đang tự nạp inc-woo/
    if (function_exists('lx_woo_init_framework')) {
        return;
    }

    if (!defined('LX_WOO_PATH')) {
        define('LX_WOO_PATH', LX_KIT_PRO_PATH . 'inc-woo/lx-woo-core/');
    }
    if (!defined('LX_WOO_URL')) {
        define('LX_WOO_URL', LX_KIT_PRO_URL . 'inc-woo/lx-woo-core/');
    }
    if (!defined('CHILD_THEME_VERSION')) {
        define('CHILD_THEME_VERSION', defined('LX_KIT_PRO_VERSION') ? LX_KIT_PRO_VERSION : '1.0.0');
    }

    $core_modules = [
        'helpers.php'            => true,
        'search.php'             => true,
        'cart.php'               => true,
        'side-cart.php'          => true,
        'quantity-increment.php' => true,
        'variation-swatches.php' => true,
        'promotions.php'         => true,
        'specs.php'              => true,
        'custom-products.php'    => true,
        'quick-buy.php'          => true,
        'quick-view.php'         => true,
        'loop-in-cart-badge.php' => true,
        'loop-swatches.php'      => true,
        'hooks-core.php'         => true,
        'hooks-shop.php'         => true,
        'hooks-single-product.php' => true,
        'hooks-cart.php'         => true,
        'lead-filter.php'        => true,
        'hooks-checkout.php'     => true,
        'shipping.php'           => true,
        'hooks-thankyou.php'     => true,
        'hooks-account.php'      => true,
        'cf7-sales.php'          => true,
        'not-declared-bct.php'   => true,

        // Conditional modules
        'permalinks.php'         => (bool) get_option('options_lx_woo_enable_clean_permalinks', false),
        'reviews-handler.php'    => (bool) get_option('options_lx_woo_enable_reviews', false),
    ];

    foreach ($core_modules as $module => $should_load) {
        if (!$should_load) {
            continue;
        }
        $module_path = LX_WOO_PATH . $module;
        if (file_exists($module_path)) {
            require_once $module_path;
        }
    }
}
