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

/**
 * CSS luôn làm nổi bật menu "LX Kit Pro" trên mọi theme & mọi trạng thái License
 * (kể cả khi chưa kích hoạt License Key hoặc khi tắt Menu Admin Nổi Bật).
 */
function lx_kit_pro_always_highlight_menu_css()
{
    ?>
    <style id="lx-kit-pro-menu-standout">
        #adminmenu li.toplevel_page_lx-kit-pro {
            position: relative;
            margin: 6px 8px !important;
            border-radius: 10px !important;
            border-left: 4px solid #fde047 !important;
            background: linear-gradient(135deg, #059669 0%, #0d9488 52%, #0284c7 100%) !important;
            box-shadow: 0 4px 14px rgba(5, 150, 105, 0.38), inset 0 0 0 1px rgba(167, 243, 208, 0.45) !important;
            transition: transform 0.18s ease, box-shadow 0.2s ease, filter 0.2s ease !important;
        }
        #adminmenu li.toplevel_page_lx-kit-pro > a.menu-top,
        #adminmenu li.toplevel_page_lx-kit-pro > a.menu-top:hover,
        #adminmenu li.toplevel_page_lx-kit-pro > a.menu-top:focus {
            display: flex !important;
            align-items: center !important;
            gap: 8px;
            border-radius: 8px !important;
            padding: 8px 10px !important;
            min-height: 38px;
            background: transparent !important;
            box-shadow: none !important;
            box-sizing: border-box;
            color: #ffffff !important;
        }
        ul#adminmenu li.toplevel_page_lx-kit-pro > a.wp-has-current-submenu::after,
        ul#adminmenu li.toplevel_page_lx-kit-pro > a.current::after {
            display: none !important;
        }
        #adminmenu li.toplevel_page_lx-kit-pro .wp-menu-image {
            float: none !important;
            width: 22px !important;
            height: 22px !important;
            margin: 0 !important;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        #adminmenu li.toplevel_page_lx-kit-pro .wp-menu-image::before {
            color: #fde047 !important;
            padding: 0 !important;
            width: 18px !important;
            height: 18px !important;
            font-size: 18px !important;
            line-height: 18px !important;
            filter: drop-shadow(0 1px 4px rgba(250, 204, 21, 0.5));
            transition: transform 0.2s ease, color 0.2s ease;
        }
        #adminmenu li.toplevel_page_lx-kit-pro .wp-menu-name {
            flex: 1 1 auto !important;
            min-width: 0;
            padding: 0 !important;
            margin: 0 !important;
            font-weight: 700 !important;
            font-size: 11.5px !important;
            line-height: 1.3 !important;
            letter-spacing: 0.01em;
            color: #ffffff !important;
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            gap: 4px;
            white-space: nowrap !important;
            overflow: hidden;
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.25);
        }
        #adminmenu li.toplevel_page_lx-kit-pro .wp-menu-name::after {
            content: "PRO";
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 2px 4px;
            border-radius: 3px;
            background: linear-gradient(135deg, #fef08a 0%, #facc15 100%);
            color: #064e3b;
            font-size: 8px;
            font-weight: 800;
            line-height: 1;
            letter-spacing: 0.03em;
            flex-shrink: 0;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.22);
        }
        #adminmenu li.toplevel_page_lx-kit-pro:hover,
        #adminmenu li.toplevel_page_lx-kit-pro.opensub,
        #adminmenu li.toplevel_page_lx-kit-pro.wp-has-current-submenu,
        #adminmenu li.toplevel_page_lx-kit-pro.current {
            background: linear-gradient(135deg, #10b981 0%, #06b6d4 55%, #0ea5e9 100%) !important;
            border-left-color: #ffffff !important;
            box-shadow: 0 6px 18px rgba(14, 165, 233, 0.45), inset 0 0 0 1px rgba(255, 255, 255, 0.6) !important;
        }
        #adminmenu li.toplevel_page_lx-kit-pro:hover .wp-menu-image::before,
        #adminmenu li.toplevel_page_lx-kit-pro.opensub .wp-menu-image::before,
        #adminmenu li.toplevel_page_lx-kit-pro.wp-has-current-submenu .wp-menu-image::before,
        #adminmenu li.toplevel_page_lx-kit-pro.current .wp-menu-image::before {
            color: #ffffff !important;
            transform: scale(1.08);
        }
        @media screen and (min-width: 961px) {
            body:not(.folded) #adminmenu li.toplevel_page_lx-kit-pro.wp-has-current-submenu .wp-submenu,
            body:not(.folded) #adminmenu li.toplevel_page_lx-kit-pro.wp-menu-open .wp-submenu {
                width: 100% !important;
                min-width: 0 !important;
                max-width: 100% !important;
                left: 0 !important;
                margin: 0 !important;
                padding: 6px 0 !important;
                box-sizing: border-box !important;
                border-radius: 0 0 8px 8px !important;
                background-color: rgba(15, 23, 42, 0.94) !important;
            }
            body:not(.folded) #adminmenu li.toplevel_page_lx-kit-pro.wp-has-current-submenu .wp-submenu a,
            body:not(.folded) #adminmenu li.toplevel_page_lx-kit-pro.wp-menu-open .wp-submenu a {
                padding: 5px 10px !important;
            }
        }
        body.folded #adminmenu li.toplevel_page_lx-kit-pro {
            margin: 4px 0 !important;
            border-radius: 0 !important;
        }
        body.folded #adminmenu li.toplevel_page_lx-kit-pro > a.menu-top {
            justify-content: center;
            padding: 8px 0 !important;
        }
        body.folded #adminmenu li.toplevel_page_lx-kit-pro .wp-menu-name,
        body.folded #adminmenu li.toplevel_page_lx-kit-pro .wp-menu-name::after {
            display: none !important;
        }
    </style>
    <?php
}
add_action('admin_head', 'lx_kit_pro_always_highlight_menu_css', 100);
