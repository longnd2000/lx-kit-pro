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
    $has_grab_express    = lx_kit_is_module_enabled('woo_grab_express');

    $has_any_woo = $has_smart_product || $has_smart_order || $has_ai_import || $has_ai_cart
        || $has_wallet || $has_affiliate || $has_flash_sale || $has_global_services
        || $has_tickets || $has_google_login || $has_telegram || $has_vn_enhance || $has_grab_express;

    // Nếu chưa kích hoạt bất kỳ module WooCommerce nào -> ẩn 100%
    if (!$has_any_woo) {
        return;
    }

    $woo_modules = [
        'woo-kit-options.php'          => true,
        'product-card.php'             => true,
        'woo-ui-switcher.php'          => true,
        'lx-woo-core.php'              => true,
        'payment.php'                  => true,
        'telegram-notify.php'          => $has_telegram,
        'google-login.php'             => $has_google_login,
        'global-services.php'          => $has_global_services,
        'flash-sale.php'               => $has_flash_sale && (is_admin() || get_option('options_lx_fs_enable', false)),
        'ai-cart.php'                  => $has_ai_cart && (is_admin() || wp_doing_ajax() || get_option('options_lx_woo_ai_cart_enable', false)),
        'product-views.php'            => $has_smart_product,
        'order-again.php'              => $has_vn_enhance && !function_exists('lx_woo_get_valid_order_again_statuses'),
        'myaccount-orders-enhance.php' => $has_vn_enhance,
        'affiliate.php'                => $has_affiliate && !function_exists('lx_is_affiliate_enabled') && (bool) get_option('options_lx_aff_enable', false),
        'lx-wallet.php'                => $has_wallet && !function_exists('lx_is_wallet_enabled') && (bool) (get_option('options_lx_woo_enable_wallet', false) || get_option('lx_wallet_enabled', 'no') === 'yes'),
        'support-tickets.php'          => $has_tickets && !class_exists('LX_Support_Tickets'),
        'vn-address-3level.php'        => $has_grab_express && !empty(get_option('options_lx_woo_ghtk_enable', 0)),
        'vn-address-2level.php'        => $has_vn_enhance && empty(get_option('options_lx_woo_ghtk_enable', 0)) && !empty(get_option('options_lx_woo_vn_address_2level_enable', 1)),
        'checkout-fields.php'          => $has_vn_enhance,
        'grab-express.php'             => $has_grab_express,
        'ghtk.php'                     => $has_grab_express,
        'shipping-hub.php'             => $has_grab_express,
        'hooks-admin-invoice.php'      => $has_smart_order,
        'admin-lang-tool.php'          => $has_vn_enhance,
        'admin-ai-import-product.php'  => $has_ai_import,
        'admin-orders-dashboard.php'   => $has_smart_order && ((is_admin() || wp_doing_ajax()) && !empty(get_option('options_lx_woo_smart_order_enable', 1))),
        'admin-products-dashboard.php' => $has_smart_product && ((is_admin() || wp_doing_ajax()) && !empty(get_option('options_lx_woo_smart_product_enable', 1))),
        'admin-staff-dashboard.php'    => !class_exists('LX_Admin_Staff_Dashboard'),
        'admin-customers-dashboard.php'=> !class_exists('LX_Admin_Customers_Dashboard'),
        'admin-store-dashboard.php'    => (is_admin() || wp_doing_ajax()) && !class_exists('LX_Admin_Store_Dashboard'),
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

    if (is_admin()) {
        add_filter('custom_menu_order', '__return_true', PHP_INT_MAX);
        add_filter('menu_order', 'lx_kit_pro_position_customers_menu', PHP_INT_MAX);
        add_filter('menu_order', 'lx_kit_pro_position_staff_menu', PHP_INT_MAX);
        add_action('admin_head', 'lx_kit_pro_highlight_customers_menu_css', 103);
        add_action('admin_head', 'lx_kit_pro_highlight_staff_menu_css', 103);
    }

    if ($has_tickets && is_admin()) {
        add_filter('custom_menu_order', '__return_true', PHP_INT_MAX);
        add_filter('menu_order', 'lx_kit_pro_position_support_tickets_menu', PHP_INT_MAX);
        add_action('admin_head', 'lx_kit_pro_highlight_support_tickets_menu_css', 103);
    }

    if (($has_wallet || $has_affiliate || $has_tickets) && !is_admin()) {
        add_action('wp_enqueue_scripts', function () use ($has_wallet, $has_affiliate, $has_tickets) {
            lx_kit_pro_enqueue_myaccount_module_assets($has_wallet, $has_affiliate, $has_tickets);
        }, 30);
    }
}

/**
 * Nạp CSS cơ bản cho Ví của tôi, Chương trình AFF và Hỗ trợ Ticket trên My Account (tương thích mọi theme).
 */
function lx_kit_pro_enqueue_myaccount_module_assets($has_wallet = false, $has_affiliate = false, $has_tickets = false)
{
    if (!function_exists('is_account_page') || !is_account_page()) {
        return;
    }

    $map = array(
        'lx-wallet-frontend'    => $has_wallet ? 'assets/css/lx-wallet-frontend.css' : '',
        'lx-affiliate-frontend' => $has_affiliate ? 'assets/css/lx-affiliate-frontend.css' : '',
        'lx-tickets-frontend'   => $has_tickets ? 'assets/css/lx-tickets-frontend.css' : '',
    );

    foreach ($map as $handle => $rel_path) {
        if ($rel_path === '') {
            continue;
        }
        $full_path = LX_KIT_PRO_PATH . $rel_path;
        if (file_exists($full_path)) {
            wp_enqueue_style(
                $handle,
                LX_KIT_PRO_URL . $rel_path,
                array(),
                (string) filemtime($full_path)
            );
        }
    }
}

/**
 * Đặt menu "Hỗ trợ Ticket" ngay dưới "Đơn hàng" (hoặc dưới "Sản phẩm" nếu không có Đơn hàng).
 *
 * @param array $menu_order Thứ tự menu hiện tại.
 * @return array
 */
function lx_kit_pro_position_support_tickets_menu($menu_order)
{
    if (!is_array($menu_order)) {
        return $menu_order;
    }

    $ticket_slug = 'lx-support-tickets';
    if (!in_array($ticket_slug, $menu_order, true)) {
        return $menu_order;
    }

    $menu_order = array_values(array_diff($menu_order, array($ticket_slug)));

    $anchor_slugs = array(
        'lx-staff',
        'lx-customers',
        'admin.php?page=wc-orders',
        'wc-orders',
        'edit.php?post_type=shop_order',
        'edit.php?post_type=product',
        'lx-store-dashboard',
        'lx-kit-pro',
        'index.php',
    );

    $insert_after = false;
    foreach ($anchor_slugs as $anchor) {
        $indices = array_keys($menu_order, $anchor, true);
        if (!empty($indices)) {
            $insert_after = end($indices);
            break;
        }
    }

    if ($insert_after !== false) {
        array_splice($menu_order, $insert_after + 1, 0, array($ticket_slug));
    } else {
        $menu_order[] = $ticket_slug;
    }

    return $menu_order;
}

/**
 * CSS làm nổi bật menu "Hỗ trợ Ticket" trong sidebar WP Admin.
 */
function lx_kit_pro_highlight_support_tickets_menu_css()
{
    if (!current_user_can('manage_woocommerce')) {
        return;
    }
    ?>
    <style id="lx-support-tickets-menu-highlight">
        #adminmenu li#toplevel_page_lx-support-tickets {
            margin: 4px 8px !important;
            border-radius: 9px !important;
            border-left: 4px solid #c4b5fd !important;
            background: linear-gradient(135deg, #6d28d9 0%, #7c3aed 55%, #4f46e5 100%) !important;
            box-shadow: 0 3px 12px rgba(109, 40, 217, 0.34), inset 0 0 0 1px rgba(221, 214, 254, 0.42) !important;
            transition: box-shadow 0.2s ease, filter 0.2s ease;
        }
        #adminmenu li#toplevel_page_lx-support-tickets > a.menu-top,
        #adminmenu li#toplevel_page_lx-support-tickets > a.menu-top:hover,
        #adminmenu li#toplevel_page_lx-support-tickets > a.menu-top:focus {
            display: flex !important;
            align-items: center !important;
            gap: 6px;
            border-radius: 7px !important;
            padding: 7px 9px !important;
            min-height: 36px;
            background: transparent !important;
            box-shadow: none !important;
            color: #ffffff !important;
            box-sizing: border-box;
        }
        ul#adminmenu li#toplevel_page_lx-support-tickets > a.wp-has-current-submenu::after,
        ul#adminmenu li#toplevel_page_lx-support-tickets > a.current::after {
            display: none !important;
        }
        #adminmenu li#toplevel_page_lx-support-tickets .wp-menu-image {
            float: none !important;
            width: 22px !important;
            height: 22px !important;
            margin: 0 !important;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        #adminmenu li#toplevel_page_lx-support-tickets .wp-menu-image::before {
            color: #ddd6fe !important;
            padding: 0 !important;
            width: 18px !important;
            height: 18px !important;
            font-size: 18px !important;
            line-height: 18px !important;
        }
        #adminmenu li#toplevel_page_lx-support-tickets .wp-menu-name {
            flex: 1 1 auto !important;
            min-width: 0;
            padding: 0 !important;
            margin: 0 !important;
            font-weight: 700 !important;
            font-size: 12px !important;
            line-height: 1.3 !important;
            color: #ffffff !important;
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            gap: 4px;
            white-space: nowrap !important;
            overflow: hidden;
        }
        #adminmenu li#toplevel_page_lx-support-tickets .wp-menu-name::after {
            content: "S";
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 16px;
            height: 16px;
            padding: 0;
            border-radius: 4px;
            background: rgba(255, 255, 255, 0.24);
            border: 1px solid rgba(255, 255, 255, 0.45);
            color: #ffffff;
            font-size: 9.5px;
            font-weight: 800;
            line-height: 1;
            flex-shrink: 0;
        }
        #adminmenu li#toplevel_page_lx-support-tickets:hover,
        #adminmenu li#toplevel_page_lx-support-tickets.opensub,
        #adminmenu li#toplevel_page_lx-support-tickets.wp-has-current-submenu,
        #adminmenu li#toplevel_page_lx-support-tickets.current {
            background: linear-gradient(135deg, #7c3aed 0%, #6366f1 100%) !important;
            border-left-color: #ffffff !important;
            box-shadow: 0 5px 16px rgba(99, 102, 241, 0.42), inset 0 0 0 1px rgba(255, 255, 255, 0.55) !important;
        }
        #adminmenu li#toplevel_page_lx-support-tickets:hover .wp-menu-image::before,
        #adminmenu li#toplevel_page_lx-support-tickets.opensub .wp-menu-image::before,
        #adminmenu li#toplevel_page_lx-support-tickets.wp-has-current-submenu .wp-menu-image::before,
        #adminmenu li#toplevel_page_lx-support-tickets.current .wp-menu-image::before {
            color: #ffffff !important;
        }
        body.folded #adminmenu li#toplevel_page_lx-support-tickets {
            margin: 4px 0 !important;
            border-radius: 0 !important;
        }
        body.folded #adminmenu li#toplevel_page_lx-support-tickets > a.menu-top {
            justify-content: center;
            padding: 8px 0 !important;
        }
        body.folded #adminmenu li#toplevel_page_lx-support-tickets .wp-menu-name,
        body.folded #adminmenu li#toplevel_page_lx-support-tickets .wp-menu-name::after {
            display: none !important;
        }
    </style>
    <?php
}

/**
 * Đặt menu "Khách hàng" ngay dưới "Hỗ trợ Ticket" (hoặc dưới "Đơn hàng"/"Sản phẩm" nếu tắt Ticket).
 *
 * @param array $menu_order Thứ tự menu hiện tại.
 * @return array
 */
function lx_kit_pro_position_customers_menu($menu_order)
{
    if (!is_array($menu_order)) {
        return $menu_order;
    }

    $customer_slug = 'lx-customers';
    if (!in_array($customer_slug, $menu_order, true)) {
        return $menu_order;
    }

    $menu_order = array_values(array_diff($menu_order, array($customer_slug)));

    $anchor_slugs = array(
        'admin.php?page=wc-orders',
        'wc-orders',
        'edit.php?post_type=shop_order',
        'edit.php?post_type=product',
        'lx-store-dashboard',
        'lx-kit-pro',
        'index.php',
    );

    $insert_after = false;
    foreach ($anchor_slugs as $anchor) {
        $indices = array_keys($menu_order, $anchor, true);
        if (!empty($indices)) {
            $insert_after = end($indices);
            break;
        }
    }

    if ($insert_after !== false) {
        array_splice($menu_order, $insert_after + 1, 0, array($customer_slug));
    } else {
        $menu_order[] = $customer_slug;
    }

    return $menu_order;
}

/**
 * CSS làm nổi bật menu "Khách hàng" trong sidebar WP Admin.
 */
function lx_kit_pro_highlight_customers_menu_css()
{
    if (!current_user_can('manage_woocommerce')) {
        return;
    }
    ?>
    <style id="lx-customers-menu-highlight">
        #adminmenu li#toplevel_page_lx-customers {
            margin: 4px 8px !important;
            border-radius: 9px !important;
            border-left: 4px solid #5eead4 !important;
            background: linear-gradient(135deg, #0f766e 0%, #0d9488 55%, #0284c7 100%) !important;
            box-shadow: 0 3px 12px rgba(13, 148, 136, 0.34), inset 0 0 0 1px rgba(153, 246, 228, 0.42) !important;
            transition: box-shadow 0.2s ease, filter 0.2s ease;
        }
        #adminmenu li#toplevel_page_lx-customers > a.menu-top,
        #adminmenu li#toplevel_page_lx-customers > a.menu-top:hover,
        #adminmenu li#toplevel_page_lx-customers > a.menu-top:focus {
            display: flex !important;
            align-items: center !important;
            gap: 6px;
            border-radius: 7px !important;
            padding: 7px 9px !important;
            min-height: 36px;
            background: transparent !important;
            box-shadow: none !important;
            color: #ffffff !important;
            box-sizing: border-box;
        }
        ul#adminmenu li#toplevel_page_lx-customers > a.wp-has-current-submenu::after,
        ul#adminmenu li#toplevel_page_lx-customers > a.current::after {
            display: none !important;
        }
        #adminmenu li#toplevel_page_lx-customers .wp-menu-image {
            float: none !important;
            width: 22px !important;
            height: 22px !important;
            margin: 0 !important;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        #adminmenu li#toplevel_page_lx-customers .wp-menu-image::before {
            color: #ccfbf1 !important;
            padding: 0 !important;
            width: 18px !important;
            height: 18px !important;
            font-size: 18px !important;
            line-height: 18px !important;
        }
        #adminmenu li#toplevel_page_lx-customers .wp-menu-name {
            flex: 1 1 auto !important;
            min-width: 0;
            padding: 0 !important;
            margin: 0 !important;
            font-weight: 700 !important;
            font-size: 12px !important;
            line-height: 1.3 !important;
            color: #ffffff !important;
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            gap: 4px;
            white-space: nowrap !important;
            overflow: hidden;
        }
        #adminmenu li#toplevel_page_lx-customers .wp-menu-name::after {
            content: "S";
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 16px;
            height: 16px;
            padding: 0;
            border-radius: 4px;
            background: rgba(255, 255, 255, 0.24);
            border: 1px solid rgba(255, 255, 255, 0.45);
            color: #ffffff;
            font-size: 9.5px;
            font-weight: 800;
            line-height: 1;
            flex-shrink: 0;
        }
        #adminmenu li#toplevel_page_lx-customers:hover,
        #adminmenu li#toplevel_page_lx-customers.opensub,
        #adminmenu li#toplevel_page_lx-customers.wp-has-current-submenu,
        #adminmenu li#toplevel_page_lx-customers.current {
            background: linear-gradient(135deg, #0d9488 0%, #0ea5e9 100%) !important;
            border-left-color: #ffffff !important;
            box-shadow: 0 5px 16px rgba(14, 165, 233, 0.42), inset 0 0 0 1px rgba(255, 255, 255, 0.55) !important;
        }
        #adminmenu li#toplevel_page_lx-customers:hover .wp-menu-image::before,
        #adminmenu li#toplevel_page_lx-customers.opensub .wp-menu-image::before,
        #adminmenu li#toplevel_page_lx-customers.wp-has-current-submenu .wp-menu-image::before,
        #adminmenu li#toplevel_page_lx-customers.current .wp-menu-image::before {
            color: #ffffff !important;
        }
        body.folded #adminmenu li#toplevel_page_lx-customers {
            margin: 4px 0 !important;
            border-radius: 0 !important;
        }
        body.folded #adminmenu li#toplevel_page_lx-customers > a.menu-top {
            justify-content: center;
            padding: 8px 0 !important;
        }
        body.folded #adminmenu li#toplevel_page_lx-customers .wp-menu-name,
        body.folded #adminmenu li#toplevel_page_lx-customers .wp-menu-name::after {
            display: none !important;
        }
    </style>
    <?php
}

/**
 * Đặt menu "Nhân viên" ngay dưới menu "Khách hàng".
 *
 * @param array $menu_order Thứ tự menu hiện tại.
 * @return array
 */
function lx_kit_pro_position_staff_menu($menu_order)
{
    if (!is_array($menu_order)) {
        return $menu_order;
    }

    $staff_slug = 'lx-staff';
    if (!in_array($staff_slug, $menu_order, true)) {
        return $menu_order;
    }

    $menu_order = array_values(array_diff($menu_order, array($staff_slug)));

    $anchor_slugs = array(
        'lx-customers',
        'admin.php?page=wc-orders',
        'wc-orders',
        'edit.php?post_type=shop_order',
        'edit.php?post_type=product',
        'lx-store-dashboard',
        'lx-kit-pro',
        'index.php',
    );

    $insert_after = false;
    foreach ($anchor_slugs as $anchor) {
        $indices = array_keys($menu_order, $anchor, true);
        if (!empty($indices)) {
            $insert_after = end($indices);
            break;
        }
    }

    if ($insert_after !== false) {
        array_splice($menu_order, $insert_after + 1, 0, array($staff_slug));
    } else {
        $menu_order[] = $staff_slug;
    }

    return $menu_order;
}

/**
 * CSS làm nổi bật menu "Nhân viên" trong sidebar WP Admin.
 */
function lx_kit_pro_highlight_staff_menu_css()
{
    if (!current_user_can('manage_options')) {
        return;
    }
    ?>
    <style id="lx-staff-menu-highlight">
        #adminmenu li#toplevel_page_lx-staff {
            margin: 4px 8px !important;
            border-radius: 9px !important;
            border-left: 4px solid #a5b4fc !important;
            background: linear-gradient(135deg, #1e3a8a 0%, #3730a3 55%, #4338ca 100%) !important;
            box-shadow: 0 3px 12px rgba(55, 48, 163, 0.34), inset 0 0 0 1px rgba(199, 210, 254, 0.42) !important;
            transition: box-shadow 0.2s ease, filter 0.2s ease;
        }
        #adminmenu li#toplevel_page_lx-staff > a.menu-top,
        #adminmenu li#toplevel_page_lx-staff > a.menu-top:hover,
        #adminmenu li#toplevel_page_lx-staff > a.menu-top:focus {
            display: flex !important;
            align-items: center !important;
            gap: 6px;
            border-radius: 7px !important;
            padding: 7px 9px !important;
            min-height: 36px;
            background: transparent !important;
            box-shadow: none !important;
            color: #ffffff !important;
            box-sizing: border-box;
        }
        ul#adminmenu li#toplevel_page_lx-staff > a.wp-has-current-submenu::after,
        ul#adminmenu li#toplevel_page_lx-staff > a.current::after {
            display: none !important;
        }
        #adminmenu li#toplevel_page_lx-staff .wp-menu-image {
            float: none !important;
            width: 22px !important;
            height: 22px !important;
            margin: 0 !important;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        #adminmenu li#toplevel_page_lx-staff .wp-menu-image::before {
            color: #c7d2fe !important;
            padding: 0 !important;
            width: 18px !important;
            height: 18px !important;
            font-size: 18px !important;
            line-height: 18px !important;
        }
        #adminmenu li#toplevel_page_lx-staff .wp-menu-name {
            flex: 1 1 auto !important;
            min-width: 0;
            padding: 0 !important;
            margin: 0 !important;
            font-weight: 700 !important;
            font-size: 12px !important;
            line-height: 1.3 !important;
            color: #ffffff !important;
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            gap: 4px;
            white-space: nowrap !important;
            overflow: hidden;
        }
        #adminmenu li#toplevel_page_lx-staff .wp-menu-name::after {
            content: "S";
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 16px;
            height: 16px;
            padding: 0;
            border-radius: 4px;
            background: rgba(255, 255, 255, 0.24);
            border: 1px solid rgba(255, 255, 255, 0.45);
            color: #ffffff;
            font-size: 9.5px;
            font-weight: 800;
            line-height: 1;
            flex-shrink: 0;
        }
        #adminmenu li#toplevel_page_lx-staff:hover,
        #adminmenu li#toplevel_page_lx-staff.opensub,
        #adminmenu li#toplevel_page_lx-staff.wp-has-current-submenu,
        #adminmenu li#toplevel_page_lx-staff.current {
            background: linear-gradient(135deg, #3730a3 0%, #4f46e5 100%) !important;
            border-left-color: #ffffff !important;
            box-shadow: 0 5px 16px rgba(79, 70, 229, 0.42), inset 0 0 0 1px rgba(255, 255, 255, 0.55) !important;
        }
        #adminmenu li#toplevel_page_lx-staff:hover .wp-menu-image::before,
        #adminmenu li#toplevel_page_lx-staff.opensub .wp-menu-image::before,
        #adminmenu li#toplevel_page_lx-staff.wp-has-current-submenu .wp-menu-image::before,
        #adminmenu li#toplevel_page_lx-staff.current .wp-menu-image::before {
            color: #ffffff !important;
        }
        body.folded #adminmenu li#toplevel_page_lx-staff {
            margin: 4px 0 !important;
            border-radius: 0 !important;
        }
        body.folded #adminmenu li#toplevel_page_lx-staff > a.menu-top {
            justify-content: center;
            padding: 8px 0 !important;
        }
        body.folded #adminmenu li#toplevel_page_lx-staff .wp-menu-name,
        body.folded #adminmenu li#toplevel_page_lx-staff .wp-menu-name::after {
            display: none !important;
        }
    </style>
    <?php
}

add_action('after_setup_theme', 'lx_kit_pro_woo_init_framework', 20);
