<?php

/**
 * WP Cerber White-Labeling Module
 * 
 * Rebrands WP Cerber to LX Cerber across WP Admin (menus, submenus, admin bar,
 * plugin list, page titles, and settings views) to present it as a native tool.
 * 
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Rename WP Cerber in Admin Menu and Submenus.
 */
function lx_whitelabel_cerber_admin_menu()
{
    global $menu, $submenu;

    // 1. Rename main menu
    if (!empty($menu)) {
        foreach ($menu as $key => $item) {
            if (isset($item[2]) && strpos($item[2], 'cerber') !== false) {
                $menu[$key][0] = str_ireplace(
                    ['WP Cerber Security', 'WP Cerber', 'Cerber Security'],
                    ['LX Cerber', 'LX Cerber', 'LX Cerber'],
                    $item[0]
                );
            }
        }
    }

    // 2. Rename submenus under cerber-security and users.php
    if (!empty($submenu)) {
        foreach ($submenu as $parent_slug => $items) {
            if (strpos($parent_slug, 'cerber') !== false || $parent_slug === 'users.php') {
                foreach ($items as $sub_key => $sub_item) {
                    if (isset($sub_item[0])) {
                        $submenu[$parent_slug][$sub_key][0] = str_ireplace(
                            ['WP Cerber Security', 'WP Cerber', 'Cerber Security', 'Cerber.Hub'],
                            ['LX Cerber', 'LX Cerber', 'LX Cerber', 'LX Hub'],
                            $sub_item[0]
                        );
                    }
                    if (isset($sub_item[3])) {
                        $submenu[$parent_slug][$sub_key][3] = str_ireplace(
                            ['WP Cerber Security', 'WP Cerber', 'Cerber Security', 'Cerber.Hub'],
                            ['LX Cerber', 'LX Cerber', 'LX Cerber', 'LX Hub'],
                            $sub_item[3]
                        );
                    }
                }
            }
        }
    }
}
add_action('admin_menu', 'lx_whitelabel_cerber_admin_menu', 9999);
add_action('network_admin_menu', 'lx_whitelabel_cerber_admin_menu', 9999);

/**
 * Rename WP Cerber in Admin Bar.
 */
function lx_whitelabel_cerber_admin_bar($wp_admin_bar)
{
    $node = $wp_admin_bar->get_node('cerber_admin');
    if ($node) {
        $node->title = str_ireplace(['WP Cerber', 'Cerber Security'], ['LX Cerber', 'LX Cerber'], $node->title);
        $wp_admin_bar->add_node((array) $node);
    }
}
add_action('admin_bar_menu', 'lx_whitelabel_cerber_admin_bar', 9999);

/**
 * White-label WP Cerber in Plugins list.
 */
function lx_whitelabel_cerber_plugins_list($plugins)
{
    $cerber_file = 'wp-cerber/wp-cerber.php';
    if (isset($plugins[$cerber_file])) {
        $plugins[$cerber_file]['Name']        = 'LX Cerber';
        $plugins[$cerber_file]['Title']       = 'LX Cerber';
        $plugins[$cerber_file]['PluginURI']   = home_url();
        $plugins[$cerber_file]['Author']      = 'LX Studio';
        $plugins[$cerber_file]['AuthorName']  = 'LX Studio';
        $plugins[$cerber_file]['AuthorURI']   = home_url();
        $plugins[$cerber_file]['Description'] = __('Bộ công cụ bảo mật chuyên sâu, chống spam và quét mã độc bảo vệ toàn diện hệ thống website.', 'lx-landing');
    }
    return $plugins;
}
add_filter('all_plugins', 'lx_whitelabel_cerber_plugins_list', 999);

/**
 * Remove external WP Cerber links from plugin row meta.
 */
function lx_whitelabel_cerber_plugin_row_meta($plugin_meta, $plugin_file)
{
    if ($plugin_file === 'wp-cerber/wp-cerber.php') {
        $plugin_meta = array_filter($plugin_meta, function ($meta) {
            return strpos($meta, 'wpcerber.com') === false;
        });
    }
    return $plugin_meta;
}
add_filter('plugin_row_meta', 'lx_whitelabel_cerber_plugin_row_meta', 999, 2);

/**
 * Rename WP Cerber in browser tab title.
 */
function lx_whitelabel_cerber_admin_title($admin_title)
{
    return str_ireplace(['WP Cerber Security', 'WP Cerber', 'Cerber Security'], ['LX Cerber', 'LX Cerber', 'LX Cerber'], $admin_title);
}
add_filter('admin_title', 'lx_whitelabel_cerber_admin_title', 999);

/**
 * Replace WP Cerber references in localized strings.
 */
function lx_whitelabel_cerber_gettext($translated_text, $text, $domain)
{
    if ($domain === 'wp-cerber') {
        return str_ireplace(
            ['WP Cerber Security', 'WP Cerber', 'Cerber Security'],
            ['LX Cerber', 'LX Cerber', 'LX Cerber'],
            $translated_text
        );
    }
    return $translated_text;
}
add_filter('gettext', 'lx_whitelabel_cerber_gettext', 20, 3);
add_filter('ngettext', 'lx_whitelabel_cerber_gettext', 20, 3);

/**
 * Buffer and clean Cerber admin page output on settings screens.
 */
function lx_whitelabel_cerber_output_buffer()
{
    if (!is_admin() || wp_doing_ajax()) {
        return;
    }

    $page = isset($_GET['page']) ? sanitize_text_field($_GET['page']) : '';
    if (strpos($page, 'cerber') !== false && empty($_GET['download']) && empty($_GET['export'])) {
        ob_start(function ($buffer) {
            return str_ireplace(
                ['WP Cerber Security', 'WP Cerber', 'Cerber Security', 'Cerber.Hub'],
                ['LX Cerber', 'LX Cerber', 'LX Cerber', 'LX Hub'],
                $buffer
            );
        });
    }
}
add_action('admin_init', 'lx_whitelabel_cerber_output_buffer', 1);

/**
 * Inject white-label styles and DOM adjustments on Cerber admin pages.
 */
function lx_whitelabel_cerber_admin_styles()
{
    $screen = get_current_screen();
    $page   = isset($_GET['page']) ? sanitize_text_field($_GET['page']) : '';

    if (($screen && strpos($screen->id, 'cerber') !== false) || strpos($page, 'cerber') !== false) {
        ?>
        <style type="text/css">
            /* Hide WP Cerber promotional banners, external links & docs sidebar */
            #crb-blog,
            #crb-admin aside,
            .crb-full-width,
            a[href*="wpcerber.com/pro"],
            a[href*="twitter.com/wpcerber"],
            a[href*="facebook.com/wpcerber"],
            .crb-box#crb-blog {
                display: none !important;
            }
            /* Make main content area clean and full-width */
            #crb-admin-content #crb-main {
                width: 100% !important;
                max-width: 100% !important;
            }
        </style>
        <script type="text/javascript">
            jQuery(document).ready(function($) {
                // Ensure any heading or tab text is clean
                $('#crb-admin h1, #crb-admin .nav-tab, .wrap h1').each(function() {
                    var html = $(this).html();
                    if (html && (html.indexOf('WP Cerber') !== -1 || html.indexOf('Cerber Security') !== -1)) {
                        $(this).html(html.replace(/WP Cerber Security/gi, 'LX Cerber').replace(/WP Cerber/gi, 'LX Cerber').replace(/Cerber Security/gi, 'LX Cerber'));
                    }
                });
            });
        </script>
        <?php
    }
}
add_action('admin_head', 'lx_whitelabel_cerber_admin_styles', 99);
