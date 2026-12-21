<?php

/**
 * Required Plugins Management
 *
 * Displays admin notice when required plugins are missing.
 * Provides a dedicated page to install/activate them.
 *
 * @package lx-landing
 */

/**
 * List of required plugins.
 *
 * @return array
 */
function lx_required_plugins()
{
    return [
        [
            'name' => 'Advanced Custom Fields Pro',
            'slug' => 'advanced-custom-fields-pro',
            'zip_url' => 'https://drive.google.com/uc?export=download&id=1Tie7c317vteS3G_15oAzhSwMXLkvLiH8',
            'optional' => true,
        ],
        [
            'name' => 'All-in-One WP Migration Master',
            'slug' => 'all-in-one-wp-migration-master',
            'zip_url' => 'https://drive.google.com/uc?export=download&id=1kQB2bYkLs1bdq6j5yw3jShsXRgXqoTmI',
            'setup_url' => 'admin.php?page=ai1wm_export',
            'optional' => true,
        ],
        [
            'name' => 'Classic Editor',
            'slug' => 'classic-editor',
        ],
        [
            'name' => 'Advanced Editor Tools',
            'slug' => 'tinymce-advanced',
            'setup_url' => 'options-general.php?page=tinymce-advanced',
            'optional' => true,
        ],
        // contact form 7
        [
            'name' => 'Contact Form 7',
            'slug' => 'contact-form-7',
            'form' => true,
            'setup_url' => 'edit.php?post_type=lx_form',
        ],
        // đa ngôn ngữ
        [
            'name' => 'GTranslate',
            'slug' => 'gtranslate',
            'optional' => true,
            'setup_url' => 'options-general.php?page=gtranslate',
        ],
        [
            'name' => 'Polylang',
            'slug' => 'polylang',
            'lang' => true,
            'setup_url' => 'admin.php?page=mlang_settings',
        ],
        [
            'name' => 'Loco Translate',
            'slug' => 'loco-translate',
            'lang' => true,
            'required_by' => 'polylang',
            'setup_url' => 'admin.php?page=loco-theme',
        ],

        // bảo mật
        [
            'name' => 'Yoast Duplicate Post',
            'slug' => 'duplicate-post',
            'optional' => true,
            'setup_url' => 'options-general.php?page=duplicatepost',
        ],

        [
            'name' => 'Fixed TOC',
            'slug' => 'fixed-toc',
            'zip_url' => 'https://drive.google.com/uc?export=download&id=1-7MkkHi4pTOMXtEzC4t2nK5v_XJT0pp2',
            'setup_url' => 'options-general.php?page=fixedtoc',
            'optional' => true,
        ],
        [
            'name' => 'AddToAny Share Buttons',
            'slug' => 'add-to-any',
            'optional' => true,
            'setup_url' => 'options-general.php?page=addtoany',
        ],
        // plugin active khi golive
        [
            'name' => 'LX Cerber',
            'slug' => 'wp-cerber',
            'zip_url' => 'https://downloads.wpcerber.com/plugin/wp-cerber.zip',
            'optional' => true,
            'setup_url' => 'admin.php?page=cerber-security&tab=main',
        ],

        [
            'name' => 'Yoast SEO',
            'slug' => 'wordpress-seo',
            'golive' => true,
            'setup_url' => 'options-reading.php',
        ],

        [
            'name' => 'Redirection',
            'slug' => 'redirection',
            'optional' => true,
            'setup_url' => 'tools.php?page=redirection.php',
        ],
        [
            'name' => 'LiteSpeed Cache',
            'slug' => 'litespeed-cache',
            'optional' => true,
            'setup_url' => 'admin.php?page=litespeed-toolbox#import_export',
        ],
        [
            'name' => 'Contact Form CFDB7',
            'slug' => 'contact-form-cfdb7',
            'required_by' => 'contact-form-7',
            'form' => true,
            'setup_url' => 'admin.php?page=cfdb7-list.php',
        ],
        [
            'name' => 'WP Mail SMTP',
            'slug' => 'wp-mail-smtp',
            'required_by' => 'contact-form-7',
            'form' => true,
            'setup_url' => 'admin.php?page=wp-mail-smtp',
        ],
        [
            'name' => 'Broken Link Checker',
            'slug' => 'broken-link-checker',
            'optional' => true,
            'setup_url' => 'admin.php?page=blc_local',
        ],
        [
            'name' => 'Easy Table of Contents',
            'slug' => 'easy-table-of-contents',
            'optional' => true,
            'setup_url' => 'options-general.php?page=table-of-contents',
        ],
        [
            'name' => 'UpdraftPlus',
            'slug' => 'updraftplus',
            'optional' => true,
            'setup_url' => 'options-general.php?page=updraftplus',
        ],
        [
            'name' => 'Duplicator',
            'slug' => 'duplicator',
            'optional' => true,
        ],
        [
            'name' => 'Widgets for Google Reviews',
            'slug' => 'wp-reviews-plugin-for-google',
            'optional' => true,
        ],
        [
            'name' => 'Google Site Kit',
            'slug' => 'google-site-kit',
            'optional' => true,
            'setup_url' => 'admin.php?page=googlesitekit-dashboard',
        ],

        // thương mại điện tử
        [
            'name' => 'WooCommerce',
            'slug' => 'woocommerce',
            'woo' => true,
            'setup_url' => 'admin.php?page=wc-settings',
        ],

        [
            'name' => 'VietQR',
            'slug' => 'vietqr',
            'payment' => true,
            'setup_url' => 'admin.php?page=wc-settings&tab=checkout&section=vietqr',
        ],
        [
            'name' => 'SePay',
            'slug' => 'sepay-gateway',
            'payment' => true,
            'setup_url' => 'admin.php?page=wc-settings&tab=checkout&section=sepay',
        ],
    ];
}

/**
 * Helper to check if a plugin file matches the list of allowed plugins.
 *
 * @param string $file Path to the plugin file relative to the plugins directory.
 * @return bool
 */
function lx_is_plugin_allowed($file)
{
    $required = lx_required_plugins();

    // Extract installed plugin slug
    $installed_slug = dirname($file);
    if ($installed_slug === '.') {
        $installed_slug = basename($file, '.php');
    }

    foreach ($required as $plugin) {
        // Direct matching
        if ($installed_slug === $plugin['slug']) {
            return true;
        }


    }

    return false;
}

/**
 * Helper to check if a plugin slug is in the list of allowed plugins.
 *
 * @param string $slug Plugin slug.
 * @return bool
 */
function lx_is_plugin_slug_allowed($slug)
{
    if (empty($slug)) {
        return false;
    }
    $required = lx_required_plugins();
    foreach ($required as $plugin) {
        if ($plugin['slug'] === $slug) {
            return true;
        }
    }
    return false;
}

/**
 * Resolve a plugin ZIP from the configured download button.
 *
 * @param array $plugin Plugin configuration.
 * @return string
 */
function lx_resolve_plugin_download_url($plugin)
{
    $fallback_url = isset($plugin['zip_url']) ? $plugin['zip_url'] : '';
    if (empty($plugin['download_page']) || empty($plugin['download_title'])) {
        return $fallback_url;
    }

    $download_page = $plugin['download_page'];
    $download_title = sanitize_text_field($plugin['download_title']);
    if (strpos($download_page, 'https://') !== 0 || empty($download_title)) {
        return $fallback_url;
    }

    $cache_key = 'lx_plugin_download_' . md5($download_page . '|' . $download_title);
    $cached_url = get_transient($cache_key);
    if (is_string($cached_url) && strpos($cached_url, 'https://github.com/') === 0) {
        return $cached_url;
    }

    $response = wp_remote_get($download_page, [
        'timeout' => 15,
        'headers' => [
            'User-Agent' => 'LX-Landing-Smart-Plugin',
        ],
    ]);

    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        return $fallback_url;
    }

    $html = wp_remote_retrieve_body($response);
    if (empty($html)) {
        return $fallback_url;
    }

    $quoted_title = preg_quote($download_title, '/');
    if (!preg_match('/<a\b[^>]*\btitle=["\']' . $quoted_title . '["\'][^>]*>/i', $html, $button_match)) {
        return $fallback_url;
    }
    if (!preg_match('/\bhref=["\']([^"\']+)["\']/i', $button_match[0], $href_match)) {
        return $fallback_url;
    }

    $download_url = html_entity_decode($href_match[1], ENT_QUOTES, 'UTF-8');
    if (strpos($download_url, 'https://github.com/proelements/proelements/releases/download/') !== 0) {
        return $fallback_url;
    }

    set_transient($cache_key, $download_url, 6 * HOUR_IN_SECONDS);
    return $download_url;
}

/**
 * Check if the current environment is local.
 *
 * @return bool
 */
function lx_is_local()
{
    $siteurl = site_url();
    $host = parse_url($siteurl, PHP_URL_HOST);
    if (function_exists('wp_get_environment_type') && wp_get_environment_type() === 'local') {
        return true;
    }
    if ($host) {
        if (in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            return true;
        }
        if (preg_match('/(?:\.local|\.test|\.localhost|\.dev)$/i', $host)) {
            return true;
        }
    }
    return false;
}

/**
 * Run quick setup for plugins.
 *
 * @return bool|WP_Error
 */
function lx_run_quick_setup_plugins()
{
    if (!function_exists('is_plugin_active')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    $setup_performed = false;

    // 1. Chạy thiết lập cho từng plugin được hỗ trợ nếu đang kích hoạt
    $supported = ['tinymce-advanced', 'fixed-toc', 'add-to-any', 'wp-cerber', 'polylang', 'redirection', 'easy-table-of-contents', 'woocommerce', 'wordpress-seo'];
    foreach ($supported as $slug) {
        $result = lx_run_quick_setup_single_plugin($slug);
        if ($result && !is_wp_error($result)) {
            $setup_performed = true;
        }
    }

    // 2. Tạo trang Home Page và thiết lập làm trang chủ tĩnh (chỉ áp dụng nếu chưa setup trang chủ tĩnh)
    $show_on_front = get_option('show_on_front');
    $page_on_front = get_option('page_on_front');

    if ($show_on_front !== 'page' || empty($page_on_front) || get_post_type($page_on_front) !== 'page' || get_post_status($page_on_front) !== 'publish') {
        $pages = get_posts([
            'post_type' => 'page',
            'title' => 'Home Page',
            'post_status' => 'publish',
            'posts_per_page' => 1,
        ]);

        if (!empty($pages)) {
            $homepage_id = $pages[0]->ID;
        } else {
            $homepage_id = wp_insert_post([
                'post_title' => 'Home Page',
                'post_content' => '',
                'post_status' => 'publish',
                'post_type' => 'page',
            ]);
        }

        if ($homepage_id && !is_wp_error($homepage_id)) {
            update_option('show_on_front', 'page');
            update_option('page_on_front', $homepage_id);
            $setup_performed = true;
        }
    }

    // 3. Cấu hình đường dẫn tĩnh (Permalink) là Post name (/%postname%/)
    $current_permalink = get_option('permalink_structure');
    if ($current_permalink !== '/%postname%/') {
        update_option('permalink_structure', '/%postname%/');
        flush_rewrite_rules();
        $setup_performed = true;
    }

    // 4. Cấu hình WordPress Address (siteurl) và Site Address (home) để luôn sử dụng HTTPS (trừ môi trường local)
    $siteurl = site_url();
    $home = home_url();
    $url_changed = false;

    if (!lx_is_local()) {
        if (strpos($siteurl, 'http://') === 0) {
            $site_url_secure = str_replace('http://', 'https://', $siteurl);
            update_option('siteurl', $site_url_secure);
            $url_changed = true;
        }
        if (strpos($home, 'http://') === 0) {
            $home_secure = str_replace('http://', 'https://', $home);
            update_option('home', $home_secure);
            $url_changed = true;
        }

        if ($url_changed) {
            $setup_performed = true;
        }
    }

    // 5. Cấu hình Hiển thị trên Google (Cho phép công cụ tìm kiếm index)
    if (get_option('blog_public') != '1') {
        update_option('blog_public', '1');
        $setup_performed = true;
    }

    // 6. Cấu hình Menu điều hướng mặc định nếu chưa có
    $menu_slug = lx_setup_default_nav_menu();
    if (!empty($menu_slug)) {
        $setup_performed = true;
    }

    if (!$setup_performed) {
        return new WP_Error('no_plugins_active', __('Không tìm thấy plugin hoặc thiết lập chung nào cần tiến hành thiết lập nhanh.', 'lx-landing'));
    }

    return true;
}

/**
 * Run quick setup for a single plugin.
 *
 * @param string $slug Plugin slug.
 * @return bool|WP_Error
 */
function lx_run_quick_setup_single_plugin($slug)
{
    if (!function_exists('is_plugin_active')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    switch ($slug) {
        case 'tinymce-advanced':
            if (is_plugin_active('tinymce-advanced/tinymce-advanced.php')) {
                $tadv_settings = [
                    'options' => 'menubar,merge_toolbars,advlist,contextmenu,alternative_link,fontsizes',
                    'plugins' => 'table,advlist,contextmenu,anchor,code,insertdatetime,nonbreaking,print,searchreplace,visualblocks,visualchars,wptadv',
                    'toolbar_1' => 'formatselect,bold,italic,underline,blockquote,bullist,numlist,alignleft,aligncenter,alignright,alignjustify,link,unlink,table',
                    'toolbar_2' => '',
                    'toolbar_3' => '',
                    'toolbar_4' => '',
                ];
                update_option('tadv_settings', $tadv_settings);
                return true;
            }
            break;

        case 'fixed-toc':
            if (is_plugin_active('fixed-toc/fixed-toc.php')) {
                $fixed_toc_settings = get_option('fixed_toc');
                if (!is_array($fixed_toc_settings)) {
                    $fixed_toc_settings = [];
                }
                $fixed_toc_settings['general_enable'] = 1;
                $fixed_toc_settings['general_post_types'] = ['post'];
                $fixed_toc_settings['general_h_tags'] = ['h2', 'h3'];
                $fixed_toc_settings['contents_fixed_width'] = 350;
                $fixed_toc_settings['contents_col_exp_init'] = 1;
                $fixed_toc_settings['contents_header_title'] = 'Mục lục';

                $primary_color = get_option('options_lx_primary_color') ?: '#0d6efd';
                $fixed_toc_settings['color_contents_list_hover_link'] = $primary_color;
                $fixed_toc_settings['color_contents_list_active_link_bg'] = $primary_color;
                $fixed_toc_settings['color_target_hint'] = $primary_color;

                update_option('fixed_toc', $fixed_toc_settings);
                return true;
            }
            break;

        case 'add-to-any':
            if (is_plugin_active('add-to-any/add-to-any.php')) {
                $a2a_options = get_option('addtoany_options');
                if (!is_array($a2a_options)) {
                    $a2a_options = [];
                }

                $a2a_options['active_services'] = ['facebook', 'x'];
                $a2a_options['button'] = 'NONE';
                $a2a_options['header'] = 'Chia sẻ:';
                $a2a_options['position'] = 'bottom';
                $a2a_options['display_in_posts'] = '1';
                $a2a_options['display_in_posts_on_front_page'] = '-1';
                $a2a_options['display_in_posts_on_archive_pages'] = '-1';
                $a2a_options['display_in_feed'] = '-1';
                $a2a_options['display_in_excerpts'] = '-1';
                $a2a_options['display_in_pages'] = '-1';
                $a2a_options['display_in_attachments'] = '-1';
                $a2a_options['display_in_cpt_product'] = '-1';

                if (function_exists('get_post_types')) {
                    $cpts = get_post_types(['public' => true, '_builtin' => false]);
                    foreach ($cpts as $cpt) {
                        $a2a_options['display_in_cpt_' . $cpt] = '-1';
                    }
                }

                update_option('addtoany_options', $a2a_options);
                return true;
            }
            break;

        case 'wp-cerber':
            if (is_plugin_active('wp-cerber/wp-cerber.php')) {
                if (empty(get_option('permalink_structure'))) {
                    update_option('permalink_structure', '/%postname%/');
                    flush_rewrite_rules();
                }

                if (!function_exists('cerber_settings_update')) {
                    if (file_exists(WP_PLUGIN_DIR . '/wp-cerber/cerber-settings.php')) {
                        require_once WP_PLUGIN_DIR . '/wp-cerber/cerber-settings.php';
                    }
                    if (file_exists(WP_PLUGIN_DIR . '/wp-cerber/admin/cerber-admin-settings.php')) {
                        require_once WP_PLUGIN_DIR . '/wp-cerber/admin/cerber-admin-settings.php';
                    }
                }

                $cerber_settings = [
                    'attempts' => 5,
                    'period' => 30,
                    'lockout' => 60,
                    'agperiod' => 24,
                    'aglocks' => 2,
                    'aglast' => 4,
                    'limitwhite' => 1,
                    'loginnowp' => 1,
                    'nologinhint' => 1,
                    'nopasshint' => 1,
                    'loginpath' => 'admin',
                    'logindeferred' => 1,
                    'noredirect' => 1,
                    'wplogin' => 1,
                    'subnet' => 1,
                    'proxy' => 0,
                    'cookiepref' => '',
                    'page404' => 1,
                    'cerber_sw_repo' => 1,
                    'cerber_sw_auto' => 1,
                    'log_crb_errors' => 1,
                    'citadel_on' => 1,
                    'cilimit' => 200,
                    'ciperiod' => 15,
                    'ciduration' => 60,
                    'cinotify' => 1,
                    'keeplog' => 90,
                    'keeplog_auth' => 90,
                    'cerberlab' => 1,
                    'usefile' => 1,
                    'ip_extra' => 1,
                    'dateformat' => 'd/m/Y H:i:s',
                    'plain_date' => 1,
                    'admin_locale' => 'en_US',
                    'top_admin_menu' => 0,
                    'no_white_my_ip' => 0,
                    'stopenum' => 1,
                    'stopenum_oembed' => 1,
                    'stopenum_sitemap' => 1,
                    'nouserpages_bylogin' => 1,
                    'adminphp' => 1,
                    'phpnoupl' => 1,
                    'nophperr' => 1,
                    'xmlrpc' => 1,
                    'nofeeds' => 1,
                    'norestuser' => 1,
                    'norestuser_roles' => ['administrator', 'editor'],
                    'norest' => 1,
                    'restauth' => 1,
                    'restroles' => ['administrator', 'editor'],
                    'restwhite' => ['oembed', 'wp-site-health', 'contact-form-7', 'sepay-gateway'],
                    'email' => [],
                    'emailrate' => 12,
                    'notify_above-enabled' => 0,
                    'notify-new-ver' => 0,
                    'notify_plugin_update' => 0,
                    'pbtoken' => '',
                    'enable-report' => 0,
                    'wreports_7' => 0,
                    'monthly_report' => 0,
                ];

                if (function_exists('cerber_settings_update')) {
                    cerber_settings_update($cerber_settings, 'all');
                    if (function_exists('cerber_is_permalink_enabled') && !cerber_is_permalink_enabled() && !empty(get_option('permalink_structure'))) {
                        $stored = get_site_option('cerber_configuration');
                        if (is_array($stored)) {
                            $stored['loginpath'] = 'admin';
                            $stored['loginnowp'] = 1;
                            update_site_option('cerber_configuration', $stored);
                        }
                    }
                } else {
                    $stored = get_site_option('cerber_configuration');
                    if (!is_array($stored)) {
                        $stored = [];
                    }
                    $new_settings = array_merge($stored, $cerber_settings);
                    update_site_option('cerber_configuration', $new_settings);
                }
                return true;
            }
            break;

        case 'polylang':
            if (is_plugin_active('polylang/polylang.php')) {
                $pll_options = get_option('polylang');
                if (is_array($pll_options)) {
                    $pll_options['force_lang'] = 1;
                    $pll_options['hide_default'] = 1;
                    $pll_options['rewrite'] = 1;
                    $pll_options['redirect_lang'] = 1;
                    update_option('polylang', $pll_options);
                }
                return true;
            }
            break;

        case 'redirection':
            if (is_plugin_active('redirection/redirection.php')) {
                if (!class_exists('Red_Database') && file_exists(WP_PLUGIN_DIR . '/redirection/database/database.php')) {
                    require_once WP_PLUGIN_DIR . '/redirection/database/database.php';
                }

                if (class_exists('Red_Database_Status') && class_exists('Red_Database')) {
                    $status = new Red_Database_Status();
                    if ($status->needs_installing()) {
                        $latest = Red_Database::get_latest_database();
                        $latest->install();
                        $status = new Red_Database_Status();
                    }
                    if ($status->needs_updating()) {
                        $database = new Red_Database();
                        $loop = 0;
                        while ($status->needs_updating() && $loop < 30) {
                            $database->apply_upgrade($status);
                            if ($status->is_error()) {
                                break;
                            }
                            $status = new Red_Database_Status();
                            $loop++;
                        }
                    }
                    $status->finish();
                }

                if (class_exists('Red_Options')) {
                    $red_options = Red_Options::get();
                    $red_options['monitor_post'] = 0;
                    $red_options['monitor_types'] = [];
                    $red_options['log_external'] = false;
                    $red_options['log_header'] = false;
                    $red_options['track_hits'] = false;
                    $red_options['ip_logging'] = 0;
                    $red_options['rest_api'] = 0;
                    Red_Options::save($red_options);
                }

                if (!class_exists('Red_WordPressOldSlug_Importer') && file_exists(WP_PLUGIN_DIR . '/redirection/models/importer/wordpress-old-slugs.php')) {
                    if (file_exists(WP_PLUGIN_DIR . '/redirection/models/importer/base.php')) {
                        require_once WP_PLUGIN_DIR . '/redirection/models/importer/base.php';
                    }
                    require_once WP_PLUGIN_DIR . '/redirection/models/importer/wordpress-old-slugs.php';
                }

                if (class_exists('Red_WordPressOldSlug_Importer') && class_exists('Red_Group')) {
                    $groups = Red_Group::get_all();
                    $group_id = !empty($groups) ? $groups[0]['id'] : 1;
                    $importer = new Red_WordPressOldSlug_Importer();
                    $importer->import_plugin($group_id);
                }
                return true;
            }
            break;

        case 'easy-table-of-contents':
            if (is_plugin_active('easy-table-of-contents/easy-table-of-contents.php')) {
                $ez_toc_settings = get_option('ez-toc-settings');
                if (!is_array($ez_toc_settings)) {
                    $ez_toc_settings = [];
                }
                $ez_toc_settings['enabled_post_types'] = [];
                $ez_toc_settings['auto_insert_post_types'] = ['post', 'product'];
                $ez_toc_settings['heading_text'] = 'Mục Lục';
                $ez_toc_settings['visibility_hide_by_default'] = true;
                $ez_toc_settings['visibility_hide_by_device '] = ['mobile', 'desktop'];
                $ez_toc_settings['width'] = '100%';
                $ez_toc_settings['wrapping'] = 'left';
                $ez_toc_settings['toc_wrapping'] = true;
                $ez_toc_settings['heading_levels'] = ['2', '3'];
                $ez_toc_settings['smooth_scroll_offset'] = 70;
                $ez_toc_settings['mobile_smooth_scroll_offset'] = 50;
                update_option('ez-toc-settings', $ez_toc_settings);
                return true;
            }
            break;

        case 'woocommerce':
            if (class_exists('WooCommerce') || is_plugin_active('woocommerce/woocommerce.php')) {
                update_option('woocommerce_coming_soon', 'no');
                update_option('woocommerce_store_pages_only', 'no');
                return true;
            }
            break;


        case 'wordpress-seo':
            if (is_plugin_active('wordpress-seo/wp-seo.php')) {
                $wpseo_titles = get_option('wpseo_titles');
                if (!is_array($wpseo_titles)) {
                    $wpseo_titles = [];
                }

                // Cài đặt tiêu đề SEO mẫu cho toàn bộ các public post types
                $post_types = get_post_types(['public' => true], 'names');
                if (is_array($post_types)) {
                    foreach ($post_types as $post_type) {
                        $wpseo_titles['title-' . $post_type] = '%%title%%';
                    }
                }

                // Cài đặt tiêu đề SEO mẫu cho toàn bộ các danh mục (public taxonomies)
                $taxonomies = get_taxonomies(['public' => true], 'names');
                if (is_array($taxonomies)) {
                    foreach ($taxonomies as $taxonomy) {
                        $wpseo_titles['title-tax-' . $taxonomy] = '%%term_title%%';
                    }
                }

                // Riêng floating elements tắt search (noindex)
                $wpseo_titles['noindex-e-floating-buttons'] = true;
                $wpseo_titles['noindex-tax-product_shipping_class'] = true;

                // Tắt search (noindex) cho Author, Date, Format archives
                $wpseo_titles['noindex-author-wpseo'] = true;
                $wpseo_titles['noindex-archive-wpseo'] = true;
                $wpseo_titles['noindex-tax-post_format'] = true;

                // Tắt hoàn toàn tính năng lưu trữ (disable) trong Yoast SEO để triệt để
                $wpseo_titles['disable-author'] = true;
                $wpseo_titles['disable-date'] = true;
                $wpseo_titles['disable-post_format'] = true;

                update_option('wpseo_titles', $wpseo_titles);

                // Xóa cache của Yoast SEO để UI cập nhật ngay lập tức
                if (class_exists('WPSEO_Options')) {
                    WPSEO_Options::clear_cache();
                }
                if (class_exists('WPSEO_Utils')) {
                    WPSEO_Utils::clear_cache();
                }
                return true;
            }
            break;
    }

    return new WP_Error('plugin_not_active', sprintf(__('Plugin %s chưa được kích hoạt hoặc không hỗ trợ thiết lập nhanh.', 'lx-landing'), $slug));
}

/**
 * Automatically create and configure a default Nav Menu if none exists.
 *
 * @return string The slug of the default menu.
 */
function lx_setup_default_nav_menu()
{
    $menus = wp_get_nav_menus();
    if (!empty($menus)) {
        $first_menu = reset($menus);
        return $first_menu->slug;
    }

    $menu_name = __('Menu chính', 'lx-landing');
    $menu_id = wp_create_nav_menu($menu_name);

    if (is_wp_error($menu_id)) {
        return '';
    }

    // Trang chủ
    wp_update_nav_menu_item($menu_id, 0, [
        'menu-item-title'  => __('Trang chủ', 'lx-landing'),
        'menu-item-url'    => home_url('/'),
        'menu-item-status' => 'publish',
        'menu-item-type'   => 'custom',
    ]);

    // Tin tức (tự động dùng archive mặc định /tin-tuc/)
    $news_url = get_post_type_archive_link('post') ?: home_url('/tin-tuc/');
    wp_update_nav_menu_item($menu_id, 0, [
        'menu-item-title'  => __('Tin tức', 'lx-landing'),
        'menu-item-url'    => $news_url,
        'menu-item-status' => 'publish',
        'menu-item-type'   => 'custom',
    ]);

    // Sản phẩm (nếu có WooCommerce)
    if (class_exists('WooCommerce')) {
        $shop_id  = function_exists('wc_get_page_id') ? wc_get_page_id('shop') : 0;
        $shop_url = ($shop_id > 0) ? get_permalink($shop_id) : home_url('/shop');
        wp_update_nav_menu_item($menu_id, 0, [
            'menu-item-title'  => __('Sản phẩm', 'lx-landing'),
            'menu-item-url'    => $shop_url,
            'menu-item-status' => 'publish',
            'menu-item-type'   => 'custom',
        ]);
    }

    $created_menu = wp_get_nav_menu_object($menu_id);
    return $created_menu ? $created_menu->slug : '';
}

/**
 * Handle custom plugin actions (activate, deactivate, delete, clean_junk) from our custom page.
 */
function lx_handle_plugin_actions()
{
    if (!isset($_GET['page']) || !in_array($_GET['page'], ['lx-kit-pro-plugins', 'lx-landing-plugins'], true)) {
        return;
    }

    if (!isset($_GET['lx_action'])) {
        return;
    }

    $action = $_GET['lx_action'];
    $nonce = isset($_GET['_wpnonce']) ? $_GET['_wpnonce'] : '';

    if ($action === 'clean_junk') {
        if (!wp_verify_nonce($nonce, 'lx_clean_junk_action')) {
            wp_die(__('Yêu cầu bảo mật không hợp lệ.', 'lx-landing'));
        }
    } elseif ($action === 'quick_setup') {
        if (!wp_verify_nonce($nonce, 'lx_quick_setup_action')) {
            wp_die(__('Yêu cầu bảo mật không hợp lệ.', 'lx-landing'));
        }
    } elseif ($action === 'quick_setup_single') {
        $slug = isset($_GET['plugin_slug']) ? sanitize_text_field($_GET['plugin_slug']) : '';
        if (!wp_verify_nonce($nonce, 'lx_quick_setup_single_' . $slug)) {
            wp_die(__('Yêu cầu bảo mật không hợp lệ.', 'lx-landing'));
        }
    } elseif ($action === 'zip_theme') {
        if (!wp_verify_nonce($nonce, 'lx_zip_theme_action')) {
            wp_die(__('Yêu cầu bảo mật không hợp lệ.', 'lx-landing'));
        }
    } else {
        if (!isset($_GET['plugin_file'])) {
            return;
        }
        $plugin = $_GET['plugin_file'];
        if (!wp_verify_nonce($nonce, 'lx_plugin_action_' . $plugin)) {
            wp_die(__('Yêu cầu bảo mật không hợp lệ.', 'lx-landing'));
        }
    }

    if (!current_user_can('manage_options')) {
        wp_die(__('Bạn không có quyền thực hiện hành động này.', 'lx-landing'));
    }

    if (!function_exists('get_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    $redirect_url = admin_url('admin.php?page=lx-kit-pro-plugins');
    $msg = '';

    switch ($action) {
        case 'activate':
            $result = activate_plugin($plugin);
            if (is_wp_error($result)) {
                $msg = 'error_activate';
            } else {
                $msg = 'success_activate';
            }
            break;

        case 'deactivate':
            deactivate_plugins($plugin);
            $msg = 'success_deactivate';
            break;

        case 'delete':
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
            $result = delete_plugins(array($plugin));
            if (is_wp_error($result)) {
                $msg = 'error_delete';
            } else {
                $msg = 'success_delete';
            }
            break;

        case 'clean_junk':
            $all_plugins = get_plugins();
            $junk_plugins = [];

            foreach ($all_plugins as $file => $data) {
                if (!lx_is_plugin_allowed($file)) {
                    $junk_plugins[] = $file;
                }
            }

            if (!empty($junk_plugins)) {
                // Deactivate before deleting
                deactivate_plugins($junk_plugins);

                require_once ABSPATH . 'wp-admin/includes/file.php';
                WP_Filesystem();
                $result = delete_plugins($junk_plugins);

                if (is_wp_error($result)) {
                    $msg = 'error_clean';
                } else {
                    $msg = 'success_clean';
                }
            } else {
                $msg = 'no_junk_found';
            }
            break;

        case 'quick_setup':
            $result = lx_run_quick_setup_plugins();
            if (is_wp_error($result)) {
                $msg = 'error_quick_setup';
            } else {
                $msg = 'success_quick_setup';
            }
            break;

        case 'quick_setup_single':
            $slug = isset($_GET['plugin_slug']) ? sanitize_text_field($_GET['plugin_slug']) : '';
            $result = lx_run_quick_setup_single_plugin($slug);
            if (is_wp_error($result)) {
                $msg = 'error_quick_setup_single&lx_err=' . urlencode($result->get_error_message());
            } else {
                $msg = 'success_quick_setup_single';
            }
            break;

        case 'zip_theme':
            if (!lx_is_local()) {
                wp_die(__('Hành động này chỉ được phép ở môi trường local.', 'lx-landing'));
            }
            $result = lx_zip_theme();
            if (is_wp_error($result)) {
                $msg = 'error_zip_theme';
                $err_message = $result->get_error_message();
                wp_safe_redirect(add_query_arg(array('lx_msg' => $msg, 'lx_err' => urlencode($err_message)), $redirect_url));
                exit;
            }

            if (file_exists($result)) {
                // Set headers to stream ZIP file and force download
                header('Content-Description: File Transfer');
                header('Content-Type: application/zip');
                header('Content-Disposition: attachment; filename="' . basename($result) . '"');
                header('Expires: 0');
                header('Cache-Control: must-revalidate');
                header('Pragma: public');
                header('Content-Length: ' . filesize($result));

                // Clear buffers to avoid corrupted files
                if (ob_get_level()) {
                    ob_end_clean();
                }

                // Read and output file
                readfile($result);

                // Delete the temporary zip file immediately after download/streaming is complete
                @unlink($result);
                exit;
            } else {
                wp_die(__('Không tìm thấy file ZIP đã nén.', 'lx-landing'));
            }
            break;
    }

    wp_safe_redirect(add_query_arg('lx_msg', $msg, $redirect_url));
    exit;
}
add_action('admin_init', 'lx_handle_plugin_actions');

/**
 * Automatically delete dependent plugins when their parent plugin is deleted.
 *
 * @param string $plugin_file Path to the plugin file relative to the plugins directory.
 * @param bool   $deleted     Whether the plugin deletion was successful.
 */
function lx_delete_dependent_plugins($plugin_file, $deleted)
{
    if (!$deleted) {
        return;
    }

    static $deleting = false;
    if ($deleting) {
        return;
    }

    // Extract plugin slug
    $slug = dirname($plugin_file);
    if ($slug === '.') {
        $slug = basename($plugin_file, '.php');
    }

    $required_plugins = lx_required_plugins();
    $dependent_files = [];

    if (!function_exists('get_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $all_plugins = get_plugins();

    foreach ($required_plugins as $req_plugin) {
        if (isset($req_plugin['required_by']) && $req_plugin['required_by'] === $slug) {
            foreach ($all_plugins as $file => $data) {

                // Flexible matching for WooCommerce Quantity Increment
                if ($req_plugin['slug'] === 'quantity-increment-buttons-for-woocommerce') {
                    if (strpos($file, 'quantity-increment-buttons') !== false || strpos($file, 'woocommerce-quantity-increment') !== false) {
                        $dependent_files[] = $file;
                        break;
                    }
                }

                if (strpos($file, $req_plugin['slug'] . '/') === 0 || $file === $req_plugin['slug'] . '.php') {
                    $dependent_files[] = $file;
                    break;
                }
            }
        }
    }

    if (!empty($dependent_files)) {
        $deleting = true;
        require_once ABSPATH . 'wp-admin/includes/file.php';
        WP_Filesystem();
        delete_plugins($dependent_files);
        $deleting = false;
    }
}
add_action('deleted_plugin', 'lx_delete_dependent_plugins', 10, 2);


/**
 * Get the status of each required plugin.
 *
 * @return array  [ 'name', 'slug', 'status' => 'active'|'installed'|'not_installed', 'file' => string|null ]
 */
function lx_get_plugin_statuses()
{
    if (!function_exists('get_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    $all_plugins = get_plugins();
    $required = lx_required_plugins();
    $result = [];

    // First, identify all active plugin slugs to check dependencies
    $active_slugs = [];
    foreach ($all_plugins as $file => $data) {
        if (is_plugin_active($file)) {
            $parts = explode('/', $file);
            if (!empty($parts[0])) {
                $active_slugs[] = $parts[0];
            }
        }
    }

    foreach ($required as $plugin) {
        // Check dependency: If a plugin is required_by another, 
        // it only shows up if that parent plugin is active.
        if (isset($plugin['required_by'])) {
            if (!in_array($plugin['required_by'], $active_slugs)) {
                continue; // Skip this plugin as its dependency is not met
            }
        }

        $found_file = null;
        $status = 'not_installed';

        // Search installed plugins by directory slug
        foreach ($all_plugins as $file => $data) {


            // Flexible matching for Quick Buy Now Button
            if ($plugin['slug'] === 'quick-buy-now-button-for-woocommerce') {
                if (strpos($file, 'quick-buy-now-button') !== false || strpos($file, 'woo-buy-now-button') !== false) {
                    $found_file = $file;
                    $status = is_plugin_active($file) ? 'active' : 'installed';
                    break;
                }
            }

            // Flexible matching for WooCommerce Quantity Increment
            if ($plugin['slug'] === 'quantity-increment-buttons-for-woocommerce') {
                if (strpos($file, 'quantity-increment-buttons') !== false || strpos($file, 'woocommerce-quantity-increment') !== false) {
                    $found_file = $file;
                    $status = is_plugin_active($file) ? 'active' : 'installed';
                    break;
                }
            }

            if (strpos($file, $plugin['slug'] . '/') === 0 || $file === $plugin['slug'] . '.php') {
                $found_file = $file;
                $status = is_plugin_active($file) ? 'active' : 'installed';
                break;
            }
        }

        $result[] = [
            'name' => $plugin['name'],
            'slug' => $plugin['slug'],
            'status' => $status,
            'file' => $found_file,
            'zip_url' => isset($plugin['zip_url']) ? $plugin['zip_url'] : null,
            'external_url' => isset($plugin['external_url']) ? $plugin['external_url'] : null,
            'golive' => isset($plugin['golive']) ? $plugin['golive'] : false,
            'woo' => isset($plugin['woo']) ? $plugin['woo'] : false,
            'lang' => isset($plugin['lang']) ? $plugin['lang'] : false,
            'form' => isset($plugin['form']) ? $plugin['form'] : false,
            'optional' => isset($plugin['optional']) ? $plugin['optional'] : false,
            'payment' => isset($plugin['payment']) ? $plugin['payment'] : false,
            'setup_url' => isset($plugin['setup_url']) ? $plugin['setup_url'] : null,
            'setup_tasks' => isset($plugin['setup_tasks']) ? $plugin['setup_tasks'] : [],
        ];
    }

    return $result;
}

/**
 * Purge cached missing plugins count.
 */
function lx_purge_required_plugins_cache()
{
    delete_transient('lx_missing_required_plugins_cache');
}
add_action('activated_plugin', 'lx_purge_required_plugins_cache');
add_action('deactivated_plugin', 'lx_purge_required_plugins_cache');
add_action('deleted_plugin', 'lx_purge_required_plugins_cache');

/**
 * Show admin notice when required plugins are missing or inactive.
 */
function lx_required_plugins_notice()
{
    // Only show to administrators
    if (!current_user_can('manage_options')) {
        return;
    }

    // Chỉ cảnh báo plugin bắt buộc của theme khi đang dùng theme lx-landing
    if (!defined('CHILD_THEME_DIR')) {
        return;
    }

    $screen = get_current_screen();
    if ($screen && in_array($screen->id, ['lx-kit-pro_page_lx-kit-pro-plugins', 'settings_page_lx-kit-pro-plugins', 'plugins_page_lx-kit-pro-plugins', 'plugins_page_lx-landing-plugins'], true)) {
        lx_purge_required_plugins_cache();
        return;
    }

    $missing_count = get_transient('lx_missing_required_plugins_cache');

    if ($missing_count === false) {
        $statuses = lx_get_plugin_statuses();
        $missing = [];

        foreach ($statuses as $p) {
            // Only check for "Required for theme" plugins (Section 1); ACF Pro has its own dedicated notice
            if ($p['golive'] || $p['woo'] || $p['lang'] || $p['form'] || $p['optional'] || $p['payment'] || $p['slug'] === 'advanced-custom-fields-pro') {
                continue;
            }

            if ($p['status'] !== 'active') {
                $missing[] = $p['name'];
            }
        }

        $missing_count = count($missing);
        set_transient('lx_missing_required_plugins_cache', $missing_count, 12 * HOUR_IN_SECONDS);
    }

    if ($missing_count <= 0) {
        return;
    }

    $count = $missing_count;
    $page_url = admin_url('admin.php?page=lx-kit-pro-plugins');
    ?>
    <div class="notice notice-error is-dismissible">
        <p>
            <strong>⚠️ Warning Theme:</strong>
            <?php printf(
                __('Có %d plugin cần thiết chưa được cài đặt hoặc kích hoạt. Website có thể không hoạt động đúng.', 'lx-landing'),
                $count
            ); ?>
        </p>
        <p>
            <a href="<?php echo $page_url; ?>" class="button button-primary">
                <?php echo __('Xem danh sách & cài đặt ngay', 'lx-landing'); ?>
            </a>
        </p>
    </div>
    <?php
}
add_action('admin_notices', 'lx_required_plugins_notice');

/**
 * Override plugin download URL for plugins with custom zip_url.
 *
 * Hooks into the WordPress Plugin API to redirect the download
 * to our custom ZIP URL instead of WordPress.org.
 */
function lx_override_plugin_api($result, $action, $args)
{
    if ($action !== 'plugin_information') {
        return $result;
    }

    $required = lx_required_plugins();

    foreach ($required as $plugin) {
        if (
            isset($plugin['zip_url'])
            && isset($args->slug)
            && $args->slug === $plugin['slug']
        ) {
            $result = (object) [
                'name' => $plugin['name'],
                'slug' => $plugin['slug'],
                'download_link' => lx_resolve_plugin_download_url($plugin),
                'version' => !empty($plugin['download_page']) ? 'latest' : '1.0',
                'author' => '',
                'sections' => ['description' => $plugin['name']],
            ];
            break;
        }
    }

    return $result;
}
add_filter('plugins_api', 'lx_override_plugin_api', 20, 3);

/**
 * Render setup column contents for a plugin.
 *
 * @param array $p Plugin status array.
 */
function lx_render_plugin_setup_column($p)
{
    $supported = ['tinymce-advanced', 'fixed-toc', 'add-to-any', 'wp-cerber', 'polylang', 'redirection', 'easy-table-of-contents', 'woocommerce', 'wordpress-seo'];
    $has_output = false;

    if ($p['status'] === 'active') {
        $buttons_html = '';

        if (in_array($p['slug'], $supported)) {
            $url = wp_nonce_url(
                admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=quick_setup_single&plugin_slug=' . urlencode($p['slug'])),
                'lx_quick_setup_single_' . $p['slug']
            );
            $buttons_html .= sprintf(
                '<a href="%s" class="ct-setup-btn ct-setup-btn--quick"><span class="dashicons dashicons-admin-settings"></span> %s</a>',
                esc_url($url),
                __('Setup nhanh', 'lx-landing')
            );
            $has_output = true;
        }

        if ($p['setup_url']) {
            $buttons_html .= sprintf(
                '<a href="%s" target="_blank" class="ct-setup-btn ct-setup-btn--config"><span class="dashicons dashicons-admin-generic"></span> %s</a>',
                admin_url($p['setup_url']),
                __('Cấu hình', 'lx-landing')
            );
            $has_output = true;
        }

        if ($has_output) {
            echo '<div class="ct-setup-actions">' . $buttons_html . '</div>';
        }
    }

    if (!$has_output) {
        ?>
        <span style="color: #cbd5e1; font-style: italic; font-size: 12px;"><?php echo __('Trống', 'lx-landing'); ?></span>
        <?php
    }
}

/**
 * Register the required plugins admin page under Plugins menu.
 */
function lx_register_plugins_page()
{
    add_submenu_page(
        'lx-kit-pro',
        __('Smart Plugins', 'lx-landing'),
        __('Smart Plugins', 'lx-landing'),
        'manage_options',
        'lx-kit-pro-plugins',
        'lx_render_plugins_page',
        1
    );
}
add_action('admin_menu', 'lx_register_plugins_page', 30);

add_action('admin_menu', function () {
    global $pagenow;
    if ($pagenow === 'plugins.php' && isset($_GET['page']) && in_array($_GET['page'], ['lx-kit-pro-plugins', 'lx-landing-plugins'], true)) {
        wp_safe_redirect(admin_url('admin.php?page=lx-kit-pro-plugins'));
        exit;
    }
}, 99);

/**
 * Add Smart Plugin link to WordPress Admin Bar
 */
add_action('admin_bar_menu', 'lx_smart_plugin_admin_bar', 100);
function lx_smart_plugin_admin_bar($wp_admin_bar)
{
    if (!current_user_can('manage_options')) {
        return;
    }

    $wp_admin_bar->add_node([
        'id' => 'lx-smart-plugins-link',
        'title' => '<span class="ab-icon dashicons dashicons-admin-plugins" style="top:2px; font-family: dashicons !important;"></span>' . __('Smart Plugin', 'lx-landing'),
        'href' => admin_url('admin.php?page=lx-kit-pro-plugins'),
        'meta' => [
            'title' => __('Quản lý Plugin Tùy Chỉnh', 'lx-landing'),
        ],
    ]);
}


/**
 * Add a quick link button to the Smart Plugin page on the main Plugins page.
 */
function lx_add_smart_plugin_quick_link()
{
    $screen = get_current_screen();
    if ($screen && $screen->id === 'plugins') {
        ?>
        <script>
            jQuery(document).ready(function ($) {
                var btnHtml = '<a href="<?php echo admin_url('admin.php?page=lx-kit-pro-plugins'); ?>" class="button" style="background: #2271b1; color: #fff; border-color: #2271b1; margin-left: 5px; vertical-align: top; height: 30px; line-height: 28px;"><?php _e('Smart Plugin', 'lx-landing'); ?></a>';
                $('.tablenav.top .actions.bulkactions #doaction').after(btnHtml);
                if ($('.wrap h1.wp-heading-inline').length && !$('.wrap .lx-smart-plugins-heading-btn').length) {
                    $('.wrap h1.wp-heading-inline').after(' <a href="<?php echo admin_url('admin.php?page=lx-kit-pro-plugins'); ?>" class="page-title-action lx-smart-plugins-heading-btn" style="background: #2271b1; color: #fff; border-color: #2271b1;"><?php _e('Smart Plugin', 'lx-landing'); ?></a>');
                }
            });
        </script>
        <?php
    }
}
add_action('admin_head', 'lx_add_smart_plugin_quick_link');

/**
 * Enqueue admin styles for the plugins page.
 */
function lx_plugins_page_styles()
{
    $screen = get_current_screen();
    $is_our_page = ($screen && in_array($screen->id, ['lx-kit-pro_page_lx-kit-pro-plugins', 'plugins_page_lx-kit-pro-plugins', 'plugins_page_lx-landing-plugins'], true)) || (isset($_GET['page']) && in_array($_GET['page'], ['lx-kit-pro-plugins', 'lx-landing-plugins'], true));
    if (!$is_our_page) {
        return;
    }

    echo '<style>
        .ct-plugins-wrap { max-width: 1000px; margin-top: 20px; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif; }
        .ct-plugins-wrap .notice { margin: 15px 0 20px 0 !important; width: 100%; box-sizing: border-box; }
        .ct-plugins-header { display: flex; align-items: center; margin-bottom: 24px; }
        .ct-plugins-header h1 { margin: 0; font-size: 23px; font-weight: 600; color: #1d2327; }
        .ct-plugins-header .dashicons { font-size: 26px; width: 26px; height: 26px; color: #2271b1; margin-right: 10px; }
        
        @keyframes lx-spin { 100% { transform: rotate(360deg); } }
        .lx-spin { animation: lx-spin 2s linear infinite; }
        
        @keyframes lx-pulse-shadow {
            0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.6); }
            70% { box-shadow: 0 0 0 15px rgba(16, 185, 129, 0); }
            100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
        }
        
        .ct-plugins-actions { margin-bottom: 30px; display: flex; }
        .ct-btn-massive {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 14px 32px;
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: #fff;
            font-size: 16px;
            font-weight: 600;
            border-radius: 50px;
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            animation: lx-pulse-shadow 2s infinite;
        }
        .ct-btn-massive:hover {
            transform: translateY(-2px);
            animation: none;
            box-shadow: 0 6px 20px rgba(16, 185, 129, 0.6);
            color: #fff;
        }
        .ct-btn-massive .dashicons {
            font-size: 20px;
            width: 20px;
            height: 20px;
            margin-right: 8px;
        }
        .ct-btn-massive.installing {
            animation: none;
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
            pointer-events: none;
            box-shadow: 0 4px 15px rgba(59, 130, 246, 0.4);
        }
        .ct-btn-massive--deactivate {
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            animation: none;
            margin-left: 10px;
        }
        .ct-btn-massive--deactivate:hover {
            background: linear-gradient(135deg, #d97706 0%, #b45309 100%);
            box-shadow: 0 6px 20px rgba(217, 119, 6, 0.6);
            color: #fff;
        }
        .ct-btn-massive--activate {
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
            animation: none;
            margin-left: 10px;
        }
        .ct-btn-massive--activate:hover {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            box-shadow: 0 6px 20px rgba(59, 130, 246, 0.6);
            color: #fff;
        }
        .ct-btn-massive--delete {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            animation: none;
            margin-left: 10px;
        }
        .ct-btn-massive--delete:hover {
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            box-shadow: 0 6px 20px rgba(239, 68, 68, 0.6);
            color: #fff;
        }
        .ct-btn-massive--clean {
            background: linear-gradient(135deg, #4b5563 0%, #1f2937 100%) !important;
            color: #fff !important;
            animation: none !important;
            text-decoration: none !important;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.15) !important;
        }
        .ct-btn-massive--clean:hover {
            background: linear-gradient(135deg, #1f2937 0%, #111827 100%) !important;
            color: #fff !important;
            text-decoration: none !important;
            box-shadow: 0 6px 20px rgba(31, 41, 55, 0.6) !important;
            transform: translateY(-2px);
        }
        
        .ct-summary { margin: 0 0 24px; padding: 16px 20px; border-left: 4px solid #2271b1; background: #fff; box-shadow: 0 1px 2px rgba(0,0,0,.05); border-radius: 4px; border: 1px solid #c3c4c7; border-left-width: 4px; font-size: 14px; }
        .ct-summary--ok { border-left-color: #00a32a; }

        /* Table styles matching screenshot */
        .ct-plugins-table { width: 100%; border-collapse: collapse; font-size: 14px; background: #fff; overflow: hidden; border: 1px solid #000; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06); }
        .ct-plugins-table th { background: #f8fafc; color: #334155; font-weight: 700; font-size: 13px; text-transform: uppercase; letter-spacing: 0.025em; text-align: left; padding: 16px 20px; border: 1px solid #000; }
        .ct-plugins-table td { padding: 16px 20px; text-align: left; border: 1px solid #000; vertical-align: middle; color: #475569; }
        .ct-plugins-table tr { transition: background-color 0.2s ease; }
        .ct-plugins-table tr:hover { background-color: #f1f5f9 !important; }
        .ct-plugins-table tbody tr:nth-child(odd) { background-color: #ffffff; }
        .ct-plugins-table tbody tr:nth-child(even) { background-color: #fdfdfd; }
        
        .ct-plugin-name { color: #3b82f6; font-weight: 500; display: inline-block; }
        
        .ct-badge { font-weight: 500; font-size: 13px; }
        .ct-badge--active { color: #059669; }
        .ct-badge--installed { color: #d97706; }
        .ct-badge--missing { color: #dc2626; }
        
        /* Action buttons matching screenshot (green pills) */
        .ct-btn { display: inline-flex; align-items: center; justify-content: center; padding: 8px 18px; border-radius: 30px; font-size: 13px; font-weight: 600; text-decoration: none; cursor: pointer; transition: all 0.2s ease; border: none; box-shadow: 0 1px 2px rgba(0,0,0,0.05); }
        .ct-btn .dashicons { font-size: 16px; width: 16px; height: 16px; margin-right: 6px; }
        .ct-btn--install { background: #10b981; color: #fff; } /* Green like screenshot */
        .ct-btn--install:hover { background: #059669; color: #fff; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .ct-btn--activate { background: #3b82f6; color: #fff; } /* Blue for activate */
        .ct-btn--activate:hover { background: #2563eb; color: #fff; }
        .ct-btn--deactivate { background: #f59e0b; color: #fff; }
        .ct-btn--deactivate:hover { background: #d97706; color: #fff; }
        .ct-btn--delete { background: #ef4444; color: #fff; }
        .ct-btn--delete:hover { background: #dc2626; color: #fff; }
        .ct-btn--disabled { background: transparent; color: #94a3b8; box-shadow: none; cursor: not-allowed; pointer-events: none; padding-left: 0; }

        /* Custom Setup & Config Buttons in Cài Đặt column */
        .ct-setup-actions {
            display: flex;
            flex-direction: column;
            gap: 6px;
            align-items: flex-start;
        }
        .ct-setup-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            text-decoration: none !important;
            cursor: pointer;
            transition: all 0.2s ease;
            border: 1px solid transparent;
            box-shadow: 0 1px 2px rgba(0,0,0,0.05);
            white-space: nowrap;
        }
        .ct-setup-btn .dashicons {
            font-size: 13px;
            width: 13px;
            height: 13px;
            margin-right: 4px;
        }
        .ct-setup-btn--quick {
            background-color: #ecfdf5;
            color: #059669;
            border-color: #a7f3d0;
        }
        .ct-setup-btn--quick:hover {
            background-color: #10b981;
            color: #fff;
            border-color: #10b981;
            box-shadow: 0 2px 5px rgba(16, 185, 129, 0.3);
        }
        .ct-setup-btn--config {
            background-color: #eff6ff;
            color: #2563eb;
            border-color: #bfdbfe;
        }
        .ct-setup-btn--config:hover {
            background-color: #3b82f6;
            color: #fff;
            border-color: #3b82f6;
            box-shadow: 0 2px 5px rgba(59, 130, 246, 0.3);
        }
    </style>';
}
add_action('admin_head', 'lx_plugins_page_styles');

/**
 * Render the required plugins page.
 */
function lx_render_plugins_page()
{
    if (!current_user_can('manage_options')) {
        wp_die(__('Bạn không có quyền truy cập trang này.', 'lx-landing'));
    }

    $statuses = lx_get_plugin_statuses();
    $required_plugins = array_filter($statuses, function ($p) {
        return !$p['golive'] && !$p['woo'] && !$p['lang'] && !$p['form'] && !$p['optional'] && !$p['payment'];
    });
    $optional_plugins = array_filter($statuses, function ($p) {
        return $p['optional'];
    });
    $golive_plugins = array_filter($statuses, function ($p) {
        return $p['golive'] && !$p['woo'] && !$p['form'];
    });
    $woo_plugins = array_filter($statuses, function ($p) {
        return $p['woo'] && !$p['form'];
    });
    $lang_plugins = array_filter($statuses, function ($p) {
        return $p['lang'] && !$p['form'];
    });
    $form_plugins = array_filter($statuses, function ($p) {
        return $p['form'];
    });
    $payment_plugins = array_filter($statuses, function ($p) {
        return $p['payment'];
    });

    $lx_msg = isset($_GET['lx_msg']) ? $_GET['lx_msg'] : '';
    ?>
    <div class="wrap ct-plugins-wrap">
        <?php
        if ($lx_msg) {
            $msg_text = '';
            $msg_class = 'notice-success';

            switch ($lx_msg) {
                case 'success_activate':
                    $msg_text = __('Plugin đã được kích hoạt thành công.', 'lx-landing');
                    break;
                case 'success_deactivate':
                    $msg_text = __('Plugin đã được vô hiệu hóa.', 'lx-landing');
                    break;
                case 'success_delete':
                    $msg_text = __('Plugin đã được xóa khỏi hệ thống.', 'lx-landing');
                    break;
                case 'error_activate':
                    $msg_text = __('Lỗi khi kích hoạt plugin.', 'lx-landing');
                    $msg_class = 'notice-error';
                    break;
                case 'error_delete':
                    $msg_text = __('Lỗi khi xóa plugin.', 'lx-landing');
                    $msg_class = 'notice-error';
                    break;
                case 'success_clean':
                    $msg_text = __('Đã dọn dẹp toàn bộ plugin rác thành công.', 'lx-landing');
                    break;
                case 'error_clean':
                    $msg_text = __('Lỗi khi dọn dẹp plugin rác.', 'lx-landing');
                    $msg_class = 'notice-error';
                    break;
                case 'no_junk_found':
                    $msg_text = __('Không tìm thấy plugin rác nào trong hệ thống.', 'lx-landing');
                    $msg_class = 'notice-info';
                    break;
                case 'success_quick_setup':
                    $msg_text = __('Thiết lập nhanh các plugin thành công theo quy chuẩn.', 'lx-landing');
                    break;
                case 'success_quick_setup_single':
                    $msg_text = __('Thiết lập nhanh plugin thành công.', 'lx-landing');
                    break;
                case 'error_quick_setup_single':
                    $msg_text = __('Lỗi khi thiết lập nhanh plugin.', 'lx-landing');
                    if (isset($_GET['lx_err'])) {
                        $msg_text .= ' ' . sprintf(__('Chi tiết: %s', 'lx-landing'), sanitize_text_field(urldecode($_GET['lx_err'])));
                    }
                    $msg_class = 'notice-error';
                    break;
                case 'error_quick_setup':
                    $msg_text = __('Không tìm thấy plugin nào được kích hoạt để tiến hành thiết lập nhanh.', 'lx-landing');
                    $msg_class = 'notice-error';
                    break;
                case 'error_zip_theme':
                    $msg_text = __('Lỗi khi đóng gói theme thành file ZIP.', 'lx-landing');
                    if (isset($_GET['lx_err'])) {
                        $msg_text .= ' ' . sprintf(__('Chi tiết: %s', 'lx-landing'), sanitize_text_field(urldecode($_GET['lx_err'])));
                    }
                    $msg_class = 'notice-error';
                    break;
            }

            if ($msg_text) {
                echo '<div class="notice ' . $msg_class . ' is-dismissible" style="margin: 20px 0; max-width: 100%;"><p>' . $msg_text . '</p></div>';
            }
        }
        ?>
        <div class="ct-plugins-header">
            <span class="dashicons dashicons-admin-plugins"></span>
            <h1><?php printf(__('Quản lý Plugin Tùy Chỉnh (%d)', 'lx-landing'), count($statuses)); ?></h1>
        </div>
        <hr class="wp-header-end">

        <div style="margin: 10px 0 25px; display: flex; gap: 10px;">
            <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=clean_junk'), 'lx_clean_junk_action'); ?>"
                class="ct-btn-massive ct-btn-massive--clean" style="padding: 10px 24px; font-size: 14px;"
                onclick="return confirm('<?php echo esc_js(__('HÀNH ĐỘNG NÀY SẼ XÓA TOÀN BỘ CÁC PLUGIN không nằm trong danh sách được phép của theme. Bạn có chắc chắn muốn tiếp tục?', 'lx-landing')); ?>')">
                <span class="dashicons dashicons-trash" style="margin-top: 2px;"></span>
                <?php echo __('Dọn dẹp plugin rác', 'lx-landing'); ?>
            </a>
            <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=quick_setup'), 'lx_quick_setup_action'); ?>"
                class="ct-btn-massive ct-btn-massive--activate"
                style="padding: 10px 24px; font-size: 14px; margin-left: 0; animation: none; background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%); text-decoration: none !important; color: #fff !important;"
                onclick="return confirm('<?php echo esc_js(__('Bạn có chắc chắn muốn thực hiện thiết lập nhanh các plugin theo quy chuẩn chung?', 'lx-landing')); ?>')">
                <span class="dashicons dashicons-admin-settings" style="margin-top: 2px;"></span>
                <?php echo __('Thiết lập nhanh', 'lx-landing'); ?>
            </a>

            <?php if (lx_is_local()): ?>
                <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=zip_theme'), 'lx_zip_theme_action'); ?>"
                    class="ct-btn-massive"
                    style="padding: 10px 24px; font-size: 14px; margin-left: 0; animation: none; background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); text-decoration: none !important; color: #fff !important;"
                    onclick="return confirm('<?php echo esc_js(__('Bạn có chắc chắn muốn nén theme thành file ZIP để đem đi cài đặt?', 'lx-landing')); ?>')">
                    <span class="dashicons dashicons-archive" style="margin-top: 2px;"></span>
                    <?php echo __('Zip theme', 'lx-landing'); ?>
                </a>
            <?php endif; ?>
        </div>

        <!-- Bảng 1: Cài đặt ngay cho theme -->
        <div class="ct-section-title" style="margin: 30px 0 15px; font-size: 18px; font-weight: 600; color: #1d2327;">
            <span><?php echo __('1. Cài đặt ngay cho theme', 'lx-landing'); ?></span>
        </div>
        <div style="margin-bottom: 20px; display: flex; gap: 10px; flex-wrap: wrap;">
            <button id="lx-install-required-btn" class="ct-btn-massive" style="padding: 10px 24px; font-size: 14px;">
                <span class="dashicons dashicons-download" style="margin-top: 2px;"></span>
                <?php echo __('Cài đặt nhanh', 'lx-landing'); ?>
            </button>
            <button id="lx-activate-required-btn" class="ct-btn-massive ct-btn-massive--activate"
                style="padding: 10px 24px; font-size: 14px; margin-left: 0;">
                <span class="dashicons dashicons-controls-play" style="margin-top: 2px;"></span>
                <?php echo __('Kích hoạt nhanh', 'lx-landing'); ?>
            </button>
            <button id="lx-deactivate-required-btn" class="ct-btn-massive ct-btn-massive--deactivate"
                style="padding: 10px 24px; font-size: 14px; margin-left: 0;">
                <span class="dashicons dashicons-no" style="margin-top: 2px;"></span>
                <?php echo __('Tắt nhanh', 'lx-landing'); ?>
            </button>
            <button id="lx-delete-required-btn" class="ct-btn-massive ct-btn-massive--delete"
                style="padding: 10px 24px; font-size: 14px; margin-left: 0;">
                <span class="dashicons dashicons-trash" style="margin-top: 2px;"></span>
                <?php echo __('Xóa nhanh', 'lx-landing'); ?>
            </button>
        </div>

        <div class="ct-plugins-table-wrap" style="margin-bottom: 40px;">
            <table class="ct-plugins-table">
                <thead>
                    <tr>
                        <th style="width:5%">STT</th>
                        <th style="width:30%"><?php echo __('Tên Plugin', 'lx-landing'); ?></th>
                        <th style="width:15%"><?php echo __('Trạng thái', 'lx-landing'); ?></th>
                        <th style="width:20%"><?php echo __('Thao tác', 'lx-landing'); ?></th>
                        <th style="width:20%"><?php echo __('Gỡ bỏ', 'lx-landing'); ?></th>
                        <th style="width:10%"><?php echo __('Cài đặt', 'lx-landing'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php $i = 1;
                    foreach ($required_plugins as $p): ?>
                        <tr class="lx-plugin-item lx-required-item" data-slug="<?php echo esc_attr($p['slug']); ?>"
                            data-status="<?php echo esc_attr($p['status']); ?>">
                            <td><span style="color: #64748b; font-weight: 500;"><?php echo $i++; ?></span></td>
                            <td><span class="ct-plugin-name"><?php echo $p['name']; ?></span></td>
                            <td>
                                <?php if ($p['status'] === 'active'): ?>
                                    <span class="ct-badge ct-badge--active"><?php echo __('Đã kích hoạt', 'lx-landing'); ?></span>
                                <?php elseif ($p['status'] === 'installed'): ?>
                                    <span class="ct-badge ct-badge--installed"><?php echo __('Đã cài đặt', 'lx-landing'); ?></span>
                                <?php else: ?>
                                    <span class="ct-badge ct-badge--missing"><?php echo __('Chưa cài đặt', 'lx-landing'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($p['status'] === 'active'): ?>
                                    <span class="ct-btn ct-btn--disabled"><span class="dashicons dashicons-yes"></span>
                                        <?php echo __('Hoàn tất', 'lx-landing'); ?></span>
                                <?php elseif ($p['status'] === 'installed'): ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=activate&plugin_file=' . urlencode($p['file'])), 'lx_plugin_action_' . $p['file']); ?>"
                                        class="ct-btn ct-btn--activate">
                                        <span class="dashicons dashicons-controls-play"></span>
                                        <?php echo __('Kích hoạt', 'lx-landing'); ?>
                                    </a>
                                <?php else: ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('update.php?action=install-plugin&plugin=' . $p['slug'] . '&_wp_http_referer=' . urlencode(admin_url('admin.php?page=lx-kit-pro-plugins'))), 'install-plugin_' . $p['slug']); ?>"
                                        class="ct-btn ct-btn--install">
                                        <span class="dashicons dashicons-download"></span>
                                        <?php echo __('Cài đặt', 'lx-landing'); ?>
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($p['status'] === 'active'): ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=deactivate&plugin_file=' . urlencode($p['file'])), 'lx_plugin_action_' . $p['file']); ?>"
                                        class="ct-btn ct-btn--deactivate"
                                        onclick="return confirm('<?php echo __('Vô hiệu hóa plugin này?', 'lx-landing'); ?>')">
                                        <span class="dashicons dashicons-controls-pause"></span>
                                        <?php echo __('Tắt', 'lx-landing'); ?>
                                    </a>
                                <?php elseif ($p['status'] === 'installed'): ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=delete&plugin_file=' . urlencode($p['file'])), 'lx_plugin_action_' . $p['file']); ?>"
                                        class="ct-btn ct-btn--delete"
                                        onclick="return confirm('<?php echo __('Xóa plugin này?', 'lx-landing'); ?>')">
                                        <span class="dashicons dashicons-trash"></span> <?php echo __('Xóa', 'lx-landing'); ?>
                                    </a>
                                <?php else: ?>
                                    <span class="ct-btn ct-btn--disabled"><?php echo __('Trống', 'lx-landing'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php lx_render_plugin_setup_column($p); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Bảng 2: Cài đặt khi golive -->
        <div class="ct-section-title" style="margin: 30px 0 15px; font-size: 18px; font-weight: 600; color: #1d2327;">
            <span><?php echo __('2. Cài đặt khi golive', 'lx-landing'); ?></span>
        </div>
        <div style="margin-bottom: 20px; display: flex; gap: 10px; flex-wrap: wrap;">
            <button id="lx-install-golive-btn" class="ct-btn-massive" style="padding: 10px 24px; font-size: 14px;">
                <span class="dashicons dashicons-download" style="margin-top: 2px;"></span>
                <?php echo __('Cài đặt nhanh', 'lx-landing'); ?>
            </button>
            <button id="lx-activate-golive-btn" class="ct-btn-massive ct-btn-massive--activate"
                style="padding: 10px 24px; font-size: 14px; margin-left: 0;">
                <span class="dashicons dashicons-controls-play" style="margin-top: 2px;"></span>
                <?php echo __('Kích hoạt nhanh', 'lx-landing'); ?>
            </button>
            <button id="lx-deactivate-golive-btn" class="ct-btn-massive ct-btn-massive--deactivate"
                style="padding: 10px 24px; font-size: 14px; margin-left: 0;">
                <span class="dashicons dashicons-no" style="margin-top: 2px;"></span>
                <?php echo __('Tắt nhanh', 'lx-landing'); ?>
            </button>
            <button id="lx-delete-golive-btn" class="ct-btn-massive ct-btn-massive--delete"
                style="padding: 10px 24px; font-size: 14px; margin-left: 0;">
                <span class="dashicons dashicons-trash" style="margin-top: 2px;"></span>
                <?php echo __('Xóa nhanh', 'lx-landing'); ?>
            </button>
        </div>

        <div class="ct-plugins-table-wrap">
            <table class="ct-plugins-table">
                <thead>
                    <tr>
                        <th style="width:5%">STT</th>
                        <th style="width:30%"><?php echo __('Tên Plugin', 'lx-landing'); ?></th>
                        <th style="width:15%"><?php echo __('Trạng thái', 'lx-landing'); ?></th>
                        <th style="width:20%"><?php echo __('Thao tác', 'lx-landing'); ?></th>
                        <th style="width:20%"><?php echo __('Gỡ bỏ', 'lx-landing'); ?></th>
                        <th style="width:10%"><?php echo __('Cài đặt', 'lx-landing'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php $i = 1;
                    foreach ($golive_plugins as $p): ?>
                        <tr class="lx-plugin-item lx-golive-item" data-slug="<?php echo esc_attr($p['slug']); ?>"
                            data-status="<?php echo esc_attr($p['status']); ?>">
                            <td><span style="color: #64748b; font-weight: 500;"><?php echo $i++; ?></span></td>
                            <td><span class="ct-plugin-name"><?php echo $p['name']; ?></span></td>
                            <td>
                                <?php if ($p['status'] === 'active'): ?>
                                    <span class="ct-badge ct-badge--active"><?php echo __('Đã kích hoạt', 'lx-landing'); ?></span>
                                <?php elseif ($p['status'] === 'installed'): ?>
                                    <span class="ct-badge ct-badge--installed"><?php echo __('Đã cài đặt', 'lx-landing'); ?></span>
                                <?php else: ?>
                                    <span class="ct-badge ct-badge--missing"><?php echo __('Chưa cài đặt', 'lx-landing'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($p['status'] === 'active'): ?>
                                    <span class="ct-btn ct-btn--disabled"><span class="dashicons dashicons-yes"></span>
                                        <?php echo __('Hoàn tất', 'lx-landing'); ?></span>
                                <?php elseif ($p['status'] === 'installed'): ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=activate&plugin_file=' . urlencode($p['file'])), 'lx_plugin_action_' . $p['file']); ?>"
                                        class="ct-btn ct-btn--activate">
                                        <span class="dashicons dashicons-controls-play"></span>
                                        <?php echo __('Kích hoạt', 'lx-landing'); ?>
                                    </a>
                                <?php else: ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('update.php?action=install-plugin&plugin=' . $p['slug'] . '&_wp_http_referer=' . urlencode(admin_url('admin.php?page=lx-kit-pro-plugins'))), 'install-plugin_' . $p['slug']); ?>"
                                        class="ct-btn ct-btn--install">
                                        <span class="dashicons dashicons-download"></span>
                                        <?php echo __('Cài đặt', 'lx-landing'); ?>
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($p['status'] === 'active'): ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=deactivate&plugin_file=' . urlencode($p['file'])), 'lx_plugin_action_' . $p['file']); ?>"
                                        class="ct-btn ct-btn--deactivate"
                                        onclick="return confirm('<?php echo __('Vô hiệu hóa plugin này?', 'lx-landing'); ?>')">
                                        <span class="dashicons dashicons-controls-pause"></span>
                                        <?php echo __('Tắt', 'lx-landing'); ?>
                                    </a>
                                <?php elseif ($p['status'] === 'installed'): ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=delete&plugin_file=' . urlencode($p['file'])), 'lx_plugin_action_' . $p['file']); ?>"
                                        class="ct-btn ct-btn--delete"
                                        onclick="return confirm('<?php echo __('Xóa plugin này?', 'lx-landing'); ?>')">
                                        <span class="dashicons dashicons-trash"></span> <?php echo __('Xóa', 'lx-landing'); ?>
                                    </a>
                                <?php else: ?>
                                    <span class="ct-btn ct-btn--disabled"><?php echo __('Trống', 'lx-landing'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php lx_render_plugin_setup_column($p); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Bảng 3: Cài đặt cho WooCommerce -->
        <div class="ct-section-title" style="margin: 30px 0 15px; font-size: 18px; font-weight: 600; color: #1d2327;">
            <span><?php echo __('3. Cài đặt cho WooCommerce', 'lx-landing'); ?></span>
        </div>
        <div style="margin-bottom: 20px; display: flex; gap: 10px; flex-wrap: wrap;">
            <button id="lx-install-woo-btn" class="ct-btn-massive" style="padding: 10px 24px; font-size: 14px;">
                <span class="dashicons dashicons-download" style="margin-top: 2px;"></span>
                <?php echo __('Cài đặt nhanh', 'lx-landing'); ?>
            </button>
            <button id="lx-activate-woo-btn" class="ct-btn-massive ct-btn-massive--activate"
                style="padding: 10px 24px; font-size: 14px; margin-left: 0;">
                <span class="dashicons dashicons-controls-play" style="margin-top: 2px;"></span>
                <?php echo __('Kích hoạt nhanh', 'lx-landing'); ?>
            </button>
            <button id="lx-deactivate-woo-btn" class="ct-btn-massive ct-btn-massive--deactivate"
                style="padding: 10px 24px; font-size: 14px; margin-left: 0;">
                <span class="dashicons dashicons-no" style="margin-top: 2px;"></span>
                <?php echo __('Tắt nhanh', 'lx-landing'); ?>
            </button>
            <button id="lx-delete-woo-btn" class="ct-btn-massive ct-btn-massive--delete"
                style="padding: 10px 24px; font-size: 14px; margin-left: 0;">
                <span class="dashicons dashicons-trash" style="margin-top: 2px;"></span>
                <?php echo __('Xóa nhanh', 'lx-landing'); ?>
            </button>
        </div>

        <div class="ct-plugins-table-wrap">
            <table class="ct-plugins-table">
                <thead>
                    <tr>
                        <th style="width:5%">STT</th>
                        <th style="width:30%"><?php echo __('Tên Plugin', 'lx-landing'); ?></th>
                        <th style="width:15%"><?php echo __('Trạng thái', 'lx-landing'); ?></th>
                        <th style="width:20%"><?php echo __('Thao tác', 'lx-landing'); ?></th>
                        <th style="width:20%"><?php echo __('Gỡ bỏ', 'lx-landing'); ?></th>
                        <th style="width:10%"><?php echo __('Cài đặt', 'lx-landing'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php $i = 1;
                    foreach ($woo_plugins as $p): ?>
                        <tr class="lx-plugin-item lx-woo-item" data-slug="<?php echo esc_attr($p['slug']); ?>"
                            data-status="<?php echo esc_attr($p['status']); ?>">
                            <td><span style="color: #64748b; font-weight: 500;"><?php echo $i++; ?></span></td>
                            <td><span class="ct-plugin-name"><?php echo $p['name']; ?></span></td>
                            <td>
                                <?php if ($p['status'] === 'active'): ?>
                                    <span class="ct-badge ct-badge--active"><?php echo __('Đã kích hoạt', 'lx-landing'); ?></span>
                                <?php elseif ($p['status'] === 'installed'): ?>
                                    <span class="ct-badge ct-badge--installed"><?php echo __('Đã cài đặt', 'lx-landing'); ?></span>
                                <?php else: ?>
                                    <span class="ct-badge ct-badge--missing"><?php echo __('Chưa cài đặt', 'lx-landing'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($p['status'] === 'active'): ?>
                                    <span class="ct-btn ct-btn--disabled"><span class="dashicons dashicons-yes"></span>
                                        <?php echo __('Hoàn tất', 'lx-landing'); ?></span>
                                <?php elseif ($p['status'] === 'installed'): ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=activate&plugin_file=' . urlencode($p['file'])), 'lx_plugin_action_' . $p['file']); ?>"
                                        class="ct-btn ct-btn--activate">
                                        <span class="dashicons dashicons-controls-play"></span>
                                        <?php echo __('Kích hoạt', 'lx-landing'); ?>
                                    </a>
                                <?php else: ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('update.php?action=install-plugin&plugin=' . $p['slug'] . '&_wp_http_referer=' . urlencode(admin_url('admin.php?page=lx-kit-pro-plugins'))), 'install-plugin_' . $p['slug']); ?>"
                                        class="ct-btn ct-btn--install">
                                        <span class="dashicons dashicons-download"></span>
                                        <?php echo __('Cài đặt', 'lx-landing'); ?>
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($p['status'] === 'active'): ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=deactivate&plugin_file=' . urlencode($p['file'])), 'lx_plugin_action_' . $p['file']); ?>"
                                        class="ct-btn ct-btn--deactivate"
                                        onclick="return confirm('<?php echo __('Vô hiệu hóa plugin này?', 'lx-landing'); ?>')">
                                        <span class="dashicons dashicons-controls-pause"></span>
                                        <?php echo __('Tắt', 'lx-landing'); ?>
                                    </a>
                                <?php elseif ($p['status'] === 'installed'): ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=delete&plugin_file=' . urlencode($p['file'])), 'lx_plugin_action_' . $p['file']); ?>"
                                        class="ct-btn ct-btn--delete"
                                        onclick="return confirm('<?php echo __('Xóa plugin này?', 'lx-landing'); ?>')">
                                        <span class="dashicons dashicons-trash"></span> <?php echo __('Xóa', 'lx-landing'); ?>
                                    </a>
                                <?php else: ?>
                                    <span class="ct-btn ct-btn--disabled"><?php echo __('Trống', 'lx-landing'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php lx_render_plugin_setup_column($p); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Bảng 4: Cài đặt đa ngôn ngữ -->
        <div class="ct-section-title" style="margin: 30px 0 15px; font-size: 18px; font-weight: 600; color: #1d2327;">
            <span><?php echo __('4. Cài đặt đa ngôn ngữ', 'lx-landing'); ?></span>
        </div>
        <div style="margin-bottom: 20px; display: flex; gap: 10px; flex-wrap: wrap;">
            <button id="lx-install-lang-btn" class="ct-btn-massive" style="padding: 10px 24px; font-size: 14px;">
                <span class="dashicons dashicons-download" style="margin-top: 2px;"></span>
                <?php echo __('Cài đặt nhanh', 'lx-landing'); ?>
            </button>
            <button id="lx-activate-lang-btn" class="ct-btn-massive ct-btn-massive--activate"
                style="padding: 10px 24px; font-size: 14px; margin-left: 0;">
                <span class="dashicons dashicons-controls-play" style="margin-top: 2px;"></span>
                <?php echo __('Kích hoạt nhanh', 'lx-landing'); ?>
            </button>
            <button id="lx-deactivate-lang-btn" class="ct-btn-massive ct-btn-massive--deactivate"
                style="padding: 10px 24px; font-size: 14px; margin-left: 0;">
                <span class="dashicons dashicons-no" style="margin-top: 2px;"></span>
                <?php echo __('Tắt nhanh', 'lx-landing'); ?>
            </button>
            <button id="lx-delete-lang-btn" class="ct-btn-massive ct-btn-massive--delete"
                style="padding: 10px 24px; font-size: 14px; margin-left: 0;">
                <span class="dashicons dashicons-trash" style="margin-top: 2px;"></span>
                <?php echo __('Xóa nhanh', 'lx-landing'); ?>
            </button>
        </div>

        <div class="ct-plugins-table-wrap">
            <table class="ct-plugins-table">
                <thead>
                    <tr>
                        <th style="width:5%">STT</th>
                        <th style="width:30%"><?php echo __('Tên Plugin', 'lx-landing'); ?></th>
                        <th style="width:15%"><?php echo __('Trạng thái', 'lx-landing'); ?></th>
                        <th style="width:20%"><?php echo __('Thao tác', 'lx-landing'); ?></th>
                        <th style="width:20%"><?php echo __('Gỡ bỏ', 'lx-landing'); ?></th>
                        <th style="width:10%"><?php echo __('Cài đặt', 'lx-landing'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php $i = 1;
                    foreach ($lang_plugins as $p): ?>
                        <tr class="lx-plugin-item lx-lang-item" data-slug="<?php echo esc_attr($p['slug']); ?>"
                            data-status="<?php echo esc_attr($p['status']); ?>">
                            <td><span style="color: #64748b; font-weight: 500;"><?php echo $i++; ?></span></td>
                            <td><span class="ct-plugin-name"><?php echo $p['name']; ?></span></td>
                            <td>
                                <?php if ($p['status'] === 'active'): ?>
                                    <span class="ct-badge ct-badge--active"><?php echo __('Đã kích hoạt', 'lx-landing'); ?></span>
                                <?php elseif ($p['status'] === 'installed'): ?>
                                    <span class="ct-badge ct-badge--installed"><?php echo __('Đã cài đặt', 'lx-landing'); ?></span>
                                <?php else: ?>
                                    <span class="ct-badge ct-badge--missing"><?php echo __('Chưa cài đặt', 'lx-landing'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($p['status'] === 'active'): ?>
                                    <span class="ct-btn ct-btn--disabled"><span class="dashicons dashicons-yes"></span>
                                        <?php echo __('Hoàn tất', 'lx-landing'); ?></span>
                                <?php elseif ($p['status'] === 'installed'): ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=activate&plugin_file=' . urlencode($p['file'])), 'lx_plugin_action_' . $p['file']); ?>"
                                        class="ct-btn ct-btn--activate">
                                        <span class="dashicons dashicons-controls-play"></span>
                                        <?php echo __('Kích hoạt', 'lx-landing'); ?>
                                    </a>
                                <?php else: ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('update.php?action=install-plugin&plugin=' . $p['slug'] . '&_wp_http_referer=' . urlencode(admin_url('admin.php?page=lx-kit-pro-plugins'))), 'install-plugin_' . $p['slug']); ?>"
                                        class="ct-btn ct-btn--install">
                                        <span class="dashicons dashicons-download"></span>
                                        <?php echo __('Cài đặt', 'lx-landing'); ?>
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($p['status'] === 'active'): ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=deactivate&plugin_file=' . urlencode($p['file'])), 'lx_plugin_action_' . $p['file']); ?>"
                                        class="ct-btn ct-btn--deactivate"
                                        onclick="return confirm('<?php echo __('Vô hiệu hóa plugin này?', 'lx-landing'); ?>')">
                                        <span class="dashicons dashicons-controls-pause"></span>
                                        <?php echo __('Tắt', 'lx-landing'); ?>
                                    </a>
                                <?php elseif ($p['status'] === 'installed'): ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=delete&plugin_file=' . urlencode($p['file'])), 'lx_plugin_action_' . $p['file']); ?>"
                                        class="ct-btn ct-btn--delete"
                                        onclick="return confirm('<?php echo __('Xóa plugin này?', 'lx-landing'); ?>')">
                                        <span class="dashicons dashicons-trash"></span> <?php echo __('Xóa', 'lx-landing'); ?>
                                    </a>
                                <?php else: ?>
                                    <span class="ct-btn ct-btn--disabled"><?php echo __('Trống', 'lx-landing'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php lx_render_plugin_setup_column($p); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Bảng 5: Cài đặt Form -->
        <div class="ct-section-title" style="margin: 30px 0 15px; font-size: 18px; font-weight: 600; color: #1d2327;">
            <span><?php echo __('5. Cài đặt Form', 'lx-landing'); ?></span>
        </div>
        <div style="margin-bottom: 20px; display: flex; gap: 10px; flex-wrap: wrap;">
            <button id="lx-install-form-btn" class="ct-btn-massive" style="padding: 10px 24px; font-size: 14px;">
                <span class="dashicons dashicons-download" style="margin-top: 2px;"></span>
                <?php echo __('Cài đặt nhanh', 'lx-landing'); ?>
            </button>
            <button id="lx-activate-form-btn" class="ct-btn-massive ct-btn-massive--activate"
                style="padding: 10px 24px; font-size: 14px; margin-left: 0;">
                <span class="dashicons dashicons-controls-play" style="margin-top: 2px;"></span>
                <?php echo __('Kích hoạt nhanh', 'lx-landing'); ?>
            </button>
            <button id="lx-deactivate-form-btn" class="ct-btn-massive ct-btn-massive--deactivate"
                style="padding: 10px 24px; font-size: 14px; margin-left: 0;">
                <span class="dashicons dashicons-no" style="margin-top: 2px;"></span>
                <?php echo __('Tắt nhanh', 'lx-landing'); ?>
            </button>
            <button id="lx-delete-form-btn" class="ct-btn-massive ct-btn-massive--delete"
                style="padding: 10px 24px; font-size: 14px; margin-left: 0;">
                <span class="dashicons dashicons-trash" style="margin-top: 2px;"></span>
                <?php echo __('Xóa nhanh', 'lx-landing'); ?>
            </button>
        </div>

        <div class="ct-plugins-table-wrap">
            <table class="ct-plugins-table">
                <thead>
                    <tr>
                        <th style="width:5%">STT</th>
                        <th style="width:30%"><?php echo __('Tên Plugin', 'lx-landing'); ?></th>
                        <th style="width:15%"><?php echo __('Trạng thái', 'lx-landing'); ?></th>
                        <th style="width:20%"><?php echo __('Thao tác', 'lx-landing'); ?></th>
                        <th style="width:20%"><?php echo __('Gỡ bỏ', 'lx-landing'); ?></th>
                        <th style="width:10%"><?php echo __('Cài đặt', 'lx-landing'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php $i = 1;
                    foreach ($form_plugins as $p): ?>
                        <tr class="lx-plugin-item lx-form-item" data-slug="<?php echo esc_attr($p['slug']); ?>"
                            data-status="<?php echo esc_attr($p['status']); ?>">
                            <td><span style="color: #64748b; font-weight: 500;"><?php echo $i++; ?></span></td>
                            <td><span class="ct-plugin-name"><?php echo $p['name']; ?></span></td>
                            <td>
                                <?php if ($p['status'] === 'active'): ?>
                                    <span class="ct-badge ct-badge--active"><?php echo __('Đã kích hoạt', 'lx-landing'); ?></span>
                                <?php elseif ($p['status'] === 'installed'): ?>
                                    <span class="ct-badge ct-badge--installed"><?php echo __('Đã cài đặt', 'lx-landing'); ?></span>
                                <?php else: ?>
                                    <span class="ct-badge ct-badge--missing"><?php echo __('Chưa cài đặt', 'lx-landing'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($p['status'] === 'active'): ?>
                                    <span class="ct-btn ct-btn--disabled"><span class="dashicons dashicons-yes"></span>
                                        <?php echo __('Hoàn tất', 'lx-landing'); ?></span>
                                <?php elseif ($p['status'] === 'installed'): ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=activate&plugin_file=' . urlencode($p['file'])), 'lx_plugin_action_' . $p['file']); ?>"
                                        class="ct-btn ct-btn--activate">
                                        <span class="dashicons dashicons-controls-play"></span>
                                        <?php echo __('Kích hoạt', 'lx-landing'); ?>
                                    </a>
                                <?php else: ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('update.php?action=install-plugin&plugin=' . $p['slug'] . '&_wp_http_referer=' . urlencode(admin_url('admin.php?page=lx-kit-pro-plugins'))), 'install-plugin_' . $p['slug']); ?>"
                                        class="ct-btn ct-btn--install">
                                        <span class="dashicons dashicons-download"></span>
                                        <?php echo __('Cài đặt', 'lx-landing'); ?>
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($p['status'] === 'active'): ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=deactivate&plugin_file=' . urlencode($p['file'])), 'lx_plugin_action_' . $p['file']); ?>"
                                        class="ct-btn ct-btn--deactivate"
                                        onclick="return confirm('<?php echo __('Vô hiệu hóa plugin này?', 'lx-landing'); ?>')">
                                        <span class="dashicons dashicons-controls-pause"></span>
                                        <?php echo __('Tắt', 'lx-landing'); ?>
                                    </a>
                                <?php elseif ($p['status'] === 'installed'): ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=delete&plugin_file=' . urlencode($p['file'])), 'lx_plugin_action_' . $p['file']); ?>"
                                        class="ct-btn ct-btn--delete"
                                        onclick="return confirm('<?php echo __('Xóa plugin này?', 'lx-landing'); ?>')">
                                        <span class="dashicons dashicons-trash"></span> <?php echo __('Xóa', 'lx-landing'); ?>
                                    </a>
                                <?php else: ?>
                                    <span class="ct-btn ct-btn--disabled"><?php echo __('Trống', 'lx-landing'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php lx_render_plugin_setup_column($p); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Bảng 6: Lựa chọn cài đặt thêm -->
        <div class="ct-section-title" style="margin: 30px 0 15px; font-size: 18px; font-weight: 600; color: #1d2327;">
            <span><?php echo __('6. Lựa chọn cài đặt thêm (Tùy dự án)', 'lx-landing'); ?></span>
        </div>
        <div style="margin-bottom: 20px; display: flex; gap: 10px; flex-wrap: wrap;">
            <button id="lx-install-opt-btn" class="ct-btn-massive" style="padding: 10px 24px; font-size: 14px;">
                <span class="dashicons dashicons-download" style="margin-top: 2px;"></span>
                <?php echo __('Cài đặt nhanh', 'lx-landing'); ?>
            </button>
            <button id="lx-activate-opt-btn" class="ct-btn-massive ct-btn-massive--activate"
                style="padding: 10px 24px; font-size: 14px; margin-left: 0;">
                <span class="dashicons dashicons-controls-play" style="margin-top: 2px;"></span>
                <?php echo __('Kích hoạt nhanh', 'lx-landing'); ?>
            </button>
            <button id="lx-deactivate-opt-btn" class="ct-btn-massive ct-btn-massive--deactivate"
                style="padding: 10px 24px; font-size: 14px; margin-left: 0;">
                <span class="dashicons dashicons-no" style="margin-top: 2px;"></span>
                <?php echo __('Tắt nhanh', 'lx-landing'); ?>
            </button>
            <button id="lx-delete-opt-btn" class="ct-btn-massive ct-btn-massive--delete"
                style="padding: 10px 24px; font-size: 14px; margin-left: 0;">
                <span class="dashicons dashicons-trash" style="margin-top: 2px;"></span>
                <?php echo __('Xóa nhanh', 'lx-landing'); ?>
            </button>
        </div>

        <div class="ct-plugins-table-wrap">
            <table class="ct-plugins-table">
                <thead>
                    <tr>
                        <th style="width:5%">STT</th>
                        <th style="width:30%"><?php echo __('Tên Plugin', 'lx-landing'); ?></th>
                        <th style="width:15%"><?php echo __('Trạng thái', 'lx-landing'); ?></th>
                        <th style="width:20%"><?php echo __('Thao tác', 'lx-landing'); ?></th>
                        <th style="width:20%"><?php echo __('Gỡ bỏ', 'lx-landing'); ?></th>
                        <th style="width:10%"><?php echo __('Cài đặt', 'lx-landing'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php $i = 1;
                    foreach ($optional_plugins as $p): ?>
                        <tr class="lx-plugin-item lx-opt-item" data-slug="<?php echo esc_attr($p['slug']); ?>"
                            data-status="<?php echo esc_attr($p['status']); ?>">
                            <td><span style="color: #64748b; font-weight: 500;"><?php echo $i++; ?></span></td>
                            <td><span class="ct-plugin-name"><?php echo $p['name']; ?></span></td>
                            <td>
                                <?php if ($p['status'] === 'active'): ?>
                                    <span class="ct-badge ct-badge--active"><?php echo __('Đã kích hoạt', 'lx-landing'); ?></span>
                                <?php elseif ($p['status'] === 'installed'): ?>
                                    <span class="ct-badge ct-badge--installed"><?php echo __('Đã cài đặt', 'lx-landing'); ?></span>
                                <?php else: ?>
                                    <span class="ct-badge ct-badge--missing"><?php echo __('Chưa cài đặt', 'lx-landing'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($p['status'] === 'active'): ?>
                                    <span class="ct-btn ct-btn--disabled"><span class="dashicons dashicons-yes"></span>
                                        <?php echo __('Hoàn tất', 'lx-landing'); ?></span>
                                <?php elseif ($p['status'] === 'installed'): ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=activate&plugin_file=' . urlencode($p['file'])), 'lx_plugin_action_' . $p['file']); ?>"
                                        class="ct-btn ct-btn--activate">
                                        <span class="dashicons dashicons-controls-play"></span>
                                        <?php echo __('Kích hoạt', 'lx-landing'); ?>
                                    </a>
                                <?php else: ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('update.php?action=install-plugin&plugin=' . $p['slug'] . '&_wp_http_referer=' . urlencode(admin_url('admin.php?page=lx-kit-pro-plugins'))), 'install-plugin_' . $p['slug']); ?>"
                                        class="ct-btn ct-btn--install">
                                        <span class="dashicons dashicons-download"></span>
                                        <?php echo __('Cài đặt', 'lx-landing'); ?>
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($p['status'] === 'active'): ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=deactivate&plugin_file=' . urlencode($p['file'])), 'lx_plugin_action_' . $p['file']); ?>"
                                        class="ct-btn ct-btn--deactivate"
                                        onclick="return confirm('<?php echo __('Vô hiệu hóa plugin này?', 'lx-landing'); ?>')">
                                        <span class="dashicons dashicons-controls-pause"></span>
                                        <?php echo __('Tắt', 'lx-landing'); ?>
                                    </a>
                                <?php elseif ($p['status'] === 'installed'): ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=delete&plugin_file=' . urlencode($p['file'])), 'lx_plugin_action_' . $p['file']); ?>"
                                        class="ct-btn ct-btn--delete"
                                        onclick="return confirm('<?php echo __('Xóa plugin này?', 'lx-landing'); ?>')">
                                        <span class="dashicons dashicons-trash"></span> <?php echo __('Xóa', 'lx-landing'); ?>
                                    </a>
                                <?php else: ?>
                                    <span class="ct-btn ct-btn--disabled"><?php echo __('Trống', 'lx-landing'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php lx_render_plugin_setup_column($p); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Bảng 7: Plugin thanh toán -->
        <?php if (class_exists('WooCommerce') && !empty($payment_plugins)): ?>
            <div class="ct-section-title" style="margin: 30px 0 15px; font-size: 18px; font-weight: 600; color: #1d2327;">
                <span><?php echo __('7. Plugin thanh toán', 'lx-landing'); ?></span>
            </div>
            <div style="margin-bottom: 20px; display: flex; gap: 10px; flex-wrap: wrap;">
                <button id="lx-install-payment-btn" class="ct-btn-massive" style="padding: 10px 24px; font-size: 14px;">
                    <span class="dashicons dashicons-download" style="margin-top: 2px;"></span>
                    <?php echo __('Cài đặt nhanh', 'lx-landing'); ?>
                </button>
                <button id="lx-activate-payment-btn" class="ct-btn-massive ct-btn-massive--activate"
                    style="padding: 10px 24px; font-size: 14px; margin-left: 0;">
                    <span class="dashicons dashicons-controls-play" style="margin-top: 2px;"></span>
                    <?php echo __('Kích hoạt nhanh', 'lx-landing'); ?>
                </button>
                <button id="lx-deactivate-payment-btn" class="ct-btn-massive ct-btn-massive--deactivate"
                    style="padding: 10px 24px; font-size: 14px; margin-left: 0;">
                    <span class="dashicons dashicons-no" style="margin-top: 2px;"></span>
                    <?php echo __('Tắt nhanh', 'lx-landing'); ?>
                </button>
                <button id="lx-delete-payment-btn" class="ct-btn-massive ct-btn-massive--delete"
                    style="padding: 10px 24px; font-size: 14px; margin-left: 0;">
                    <span class="dashicons dashicons-trash" style="margin-top: 2px;"></span>
                    <?php echo __('Xóa nhanh', 'lx-landing'); ?>
                </button>
            </div>

            <div class="ct-plugins-table-wrap" style="margin-bottom: 40px;">
                <table class="ct-plugins-table">
                    <thead>
                        <tr>
                            <th style="width:5%">STT</th>
                            <th style="width:30%"><?php echo __('Tên Plugin', 'lx-landing'); ?></th>
                            <th style="width:15%"><?php echo __('Trạng thái', 'lx-landing'); ?></th>
                            <th style="width:20%"><?php echo __('Thao tác', 'lx-landing'); ?></th>
                            <th style="width:20%"><?php echo __('Gỡ bỏ', 'lx-landing'); ?></th>
                            <th style="width:10%"><?php echo __('Cài đặt', 'lx-landing'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $i = 1;
                        foreach ($payment_plugins as $p): ?>
                            <tr class="lx-plugin-item lx-payment-item" data-slug="<?php echo esc_attr($p['slug']); ?>"
                                data-status="<?php echo esc_attr($p['status']); ?>">
                                <td><span style="color: #64748b; font-weight: 500;"><?php echo $i++; ?></span></td>
                                <td><span class="ct-plugin-name"><?php echo $p['name']; ?></span></td>
                                <td>
                                    <?php if ($p['status'] === 'active'): ?>
                                        <span class="ct-badge ct-badge--active"><?php echo __('Đã kích hoạt', 'lx-landing'); ?></span>
                                    <?php elseif ($p['status'] === 'installed'): ?>
                                        <span class="ct-badge ct-badge--installed"><?php echo __('Đã cài đặt', 'lx-landing'); ?></span>
                                    <?php else: ?>
                                        <span class="ct-badge ct-badge--missing"><?php echo __('Chưa cài đặt', 'lx-landing'); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($p['status'] === 'active'): ?>
                                        <span class="ct-btn ct-btn--disabled"><span class="dashicons dashicons-yes"></span>
                                            <?php echo __('Hoàn tất', 'lx-landing'); ?></span>
                                    <?php elseif ($p['status'] === 'installed'): ?>
                                        <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=activate&plugin_file=' . urlencode($p['file'])), 'lx_plugin_action_' . $p['file']); ?>"
                                            class="ct-btn ct-btn--activate">
                                            <span class="dashicons dashicons-controls-play"></span>
                                            <?php echo __('Kích hoạt', 'lx-landing'); ?>
                                        </a>
                                    <?php else: ?>
                                        <a href="<?php echo wp_nonce_url(admin_url('update.php?action=install-plugin&plugin=' . $p['slug'] . '&_wp_http_referer=' . urlencode(admin_url('admin.php?page=lx-kit-pro-plugins'))), 'install-plugin_' . $p['slug']); ?>"
                                            class="ct-btn ct-btn--install">
                                            <span class="dashicons dashicons-download"></span>
                                            <?php echo __('Cài đặt', 'lx-landing'); ?>
                                        </a>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($p['status'] === 'active'): ?>
                                        <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=deactivate&plugin_file=' . urlencode($p['file'])), 'lx_plugin_action_' . $p['file']); ?>"
                                            class="ct-btn ct-btn--deactivate"
                                            onclick="return confirm('<?php echo __('Vô hiệu hóa plugin này?', 'lx-landing'); ?>')">
                                            <span class="dashicons dashicons-controls-pause"></span>
                                            <?php echo __('Tắt', 'lx-landing'); ?>
                                        </a>
                                    <?php elseif ($p['status'] === 'installed'): ?>
                                        <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lx-kit-pro-plugins&lx_action=delete&plugin_file=' . urlencode($p['file'])), 'lx_plugin_action_' . $p['file']); ?>"
                                            class="ct-btn ct-btn--delete"
                                            onclick="return confirm('<?php echo __('Xóa plugin này?', 'lx-landing'); ?>')">
                                            <span class="dashicons dashicons-trash"></span> <?php echo __('Xóa', 'lx-landing'); ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="ct-btn ct-btn--disabled"><?php echo __('Trống', 'lx-landing'); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php lx_render_plugin_setup_column($p); ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <script>
        jQuery(document).ready(function ($) {
            function processMassAction($btn, selector, action, confirmMsg, mode = 'not_active') {
                if ($btn.hasClass('installing')) return;

                var plugins = [];
                $(selector).each(function () {
                    var status = $(this).data('status');
                    var slug = $(this).data('slug');
                    if (mode === 'active_only') {
                        if (status === 'active') plugins.push({ slug: slug, row: $(this) });
                    } else if (mode === 'installed_only') {
                        if (status === 'installed') plugins.push({ slug: slug, row: $(this) });
                    } else if (mode === 'exists') {
                        if (status === 'active' || status === 'installed') plugins.push({ slug: slug, row: $(this) });
                    } else if (mode === 'not_installed_only') {
                        if (status === 'not_installed' || status === 'missing') plugins.push({ slug: slug, row: $(this) });
                    } else {
                        if (status !== 'active') plugins.push({ slug: slug, row: $(this) });
                    }
                });

                if (plugins.length === 0) {
                    alert('<?php echo esc_js(__('Không có plugin nào cần xử lý!', 'lx-landing')); ?>');
                    return;
                }

                if (!confirm(confirmMsg)) return;

                // Reverse order for deactivation to turn off core plugins (like WooCommerce) last
                if (action === 'lx_deactivate_plugin') {
                    plugins.reverse();
                }

                $btn.addClass('installing').css('opacity', '0.7');
                var originalText = $btn.html();
                $btn.html('<span class="dashicons dashicons-update-alt lx-spin"></span> <?php echo esc_js(__('Đang xử lý...', 'lx-landing')); ?>');

                var currentIndex = 0;

                function processNextPlugin() {
                    if (currentIndex >= plugins.length) {
                        $btn.removeClass('installing').html('<span class="dashicons dashicons-yes-alt"></span> <?php echo esc_js(__('Xong!', 'lx-landing')); ?>');
                        setTimeout(function () { window.location.reload(); }, 800);
                        return;
                    }

                    var plugin = plugins[currentIndex];
                    var $row = plugin.row;

                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: action,
                            nonce: '<?php echo wp_create_nonce('lx_plugin_install_all'); ?>',
                            slug: plugin.slug
                        },
                        success: function (res) {
                            $row.find('.ct-badge').text('<?php echo __('Xong', 'lx-landing'); ?>').css({ 'color': '#059669', 'font-weight': '600' });
                        },
                        error: function () {
                            $row.find('.ct-badge').text('<?php echo __('Lỗi', 'lx-landing'); ?>').css({ 'color': '#dc2626', 'font-weight': '600' });
                        },
                        complete: function () {
                            currentIndex++;
                            processNextPlugin();
                        }
                    });
                }
                processNextPlugin();
            }

            $('#lx-install-required-btn').on('click', function (e) {
                processMassAction($(this), '.lx-required-item', 'lx_install_activate_plugin', '<?php echo __('Cài đặt tất cả plugin hệ thống còn thiếu?', 'lx-landing'); ?>', 'not_installed_only');
            });
            $('#lx-activate-required-btn').on('click', function (e) {
                processMassAction($(this), '.lx-required-item', 'lx_install_activate_plugin', '<?php echo __('Kích hoạt tất cả plugin hệ thống đã cài?', 'lx-landing'); ?>', 'installed_only');
            });
            $('#lx-deactivate-required-btn').on('click', function (e) {
                processMassAction($(this), '.lx-required-item', 'lx_deactivate_plugin', '<?php echo __('Tắt nhanh tất cả plugin hệ thống?', 'lx-landing'); ?>', 'active_only');
            });
            $('#lx-install-golive-btn').on('click', function (e) {
                processMassAction($(this), '.lx-golive-item', 'lx_install_activate_plugin', '<?php echo __('Cài đặt tất cả plugin GoLive còn thiếu?', 'lx-landing'); ?>', 'not_installed_only');
            });
            $('#lx-activate-golive-btn').on('click', function (e) {
                processMassAction($(this), '.lx-golive-item', 'lx_install_activate_plugin', '<?php echo __('Kích hoạt tất cả plugin GoLive đã cài?', 'lx-landing'); ?>', 'installed_only');
            });
            $('#lx-deactivate-golive-btn').on('click', function (e) {
                processMassAction($(this), '.lx-golive-item', 'lx_deactivate_plugin', '<?php echo __('Tắt nhanh tất cả plugin GoLive?', 'lx-landing'); ?>', 'active_only');
            });
            $('#lx-install-woo-btn').on('click', function (e) {
                processMassAction($(this), '.lx-woo-item', 'lx_install_activate_plugin', '<?php echo __('Cài đặt tất cả plugin WooCommerce còn thiếu?', 'lx-landing'); ?>', 'not_installed_only');
            });
            $('#lx-activate-woo-btn').on('click', function (e) {
                processMassAction($(this), '.lx-woo-item', 'lx_install_activate_plugin', '<?php echo __('Kích hoạt tất cả plugin WooCommerce đã cài?', 'lx-landing'); ?>', 'installed_only');
            });
            $('#lx-deactivate-woo-btn').on('click', function (e) {
                processMassAction($(this), '.lx-woo-item', 'lx_deactivate_plugin', '<?php echo __('Tắt nhanh tất cả plugin WooCommerce?', 'lx-landing'); ?>', 'active_only');
            });
            $('#lx-install-lang-btn').on('click', function (e) {
                processMassAction($(this), '.lx-lang-item', 'lx_install_activate_plugin', '<?php echo __('Cài đặt tất cả plugin Đa ngôn ngữ còn thiếu?', 'lx-landing'); ?>', 'not_installed_only');
            });
            $('#lx-activate-lang-btn').on('click', function (e) {
                processMassAction($(this), '.lx-lang-item', 'lx_install_activate_plugin', '<?php echo __('Kích hoạt tất cả plugin Đa ngôn ngữ đã cài?', 'lx-landing'); ?>', 'installed_only');
            });
            $('#lx-deactivate-lang-btn').on('click', function (e) {
                processMassAction($(this), '.lx-lang-item', 'lx_deactivate_plugin', '<?php echo __('Tắt nhanh tất cả plugin Đa ngôn ngữ?', 'lx-landing'); ?>', 'active_only');
            });
            $('#lx-delete-required-btn').on('click', function (e) {
                processMassAction($(this), '.lx-required-item', 'lx_delete_plugin', '<?php echo __('Xóa tất cả plugin hệ thống đã cài?', 'lx-landing'); ?>', 'exists');
            });
            $('#lx-delete-golive-btn').on('click', function (e) {
                processMassAction($(this), '.lx-golive-item', 'lx_delete_plugin', '<?php echo __('Xóa tất cả plugin GoLive đã cài?', 'lx-landing'); ?>', 'exists');
            });
            $('#lx-delete-woo-btn').on('click', function (e) {
                processMassAction($(this), '.lx-woo-item', 'lx_delete_plugin', '<?php echo __('Xóa tất cả plugin WooCommerce đã cài?', 'lx-landing'); ?>', 'exists');
            });
            $('#lx-delete-lang-btn').on('click', function (e) {
                processMassAction($(this), '.lx-lang-item', 'lx_delete_plugin', '<?php echo __('Xóa tất cả plugin Đa ngôn ngữ đã cài?', 'lx-landing'); ?>', 'exists');
            });
            $('#lx-install-form-btn').on('click', function (e) {
                processMassAction($(this), '.lx-form-item', 'lx_install_activate_plugin', '<?php echo __('Cài đặt tất cả plugin Form còn thiếu?', 'lx-landing'); ?>', 'not_installed_only');
            });
            $('#lx-activate-form-btn').on('click', function (e) {
                processMassAction($(this), '.lx-form-item', 'lx_install_activate_plugin', '<?php echo __('Kích hoạt tất cả plugin Form đã cài?', 'lx-landing'); ?>', 'installed_only');
            });
            $('#lx-deactivate-form-btn').on('click', function (e) {
                processMassAction($(this), '.lx-form-item', 'lx_deactivate_plugin', '<?php echo __('Tắt nhanh tất cả plugin Form?', 'lx-landing'); ?>', 'active_only');
            });
            $('#lx-delete-form-btn').on('click', function (e) {
                processMassAction($(this), '.lx-form-item', 'lx_delete_plugin', '<?php echo __('Xóa tất cả plugin Form đã cài?', 'lx-landing'); ?>', 'exists');
            });
            $('#lx-install-opt-btn').on('click', function (e) {
                processMassAction($(this), '.lx-opt-item', 'lx_install_activate_plugin', '<?php echo __('Cài đặt tất cả plugin Tùy chọn còn thiếu?', 'lx-landing'); ?>', 'not_installed_only');
            });
            $('#lx-activate-opt-btn').on('click', function (e) {
                processMassAction($(this), '.lx-opt-item', 'lx_install_activate_plugin', '<?php echo __('Kích hoạt tất cả plugin Tùy chọn đã cài?', 'lx-landing'); ?>', 'installed_only');
            });
            $('#lx-deactivate-opt-btn').on('click', function (e) {
                processMassAction($(this), '.lx-opt-item', 'lx_deactivate_plugin', '<?php echo __('Tắt nhanh tất cả plugin Tùy chọn?', 'lx-landing'); ?>', 'active_only');
            });
            $('#lx-delete-opt-btn').on('click', function (e) {
                processMassAction($(this), '.lx-opt-item', 'lx_delete_plugin', '<?php echo __('Xóa tất cả plugin Tùy chọn đã cài?', 'lx-landing'); ?>', 'exists');
            });
            $('#lx-install-payment-btn').on('click', function (e) {
                processMassAction($(this), '.lx-payment-item', 'lx_install_activate_plugin', '<?php echo __('Cài đặt tất cả plugin thanh toán còn thiếu?', 'lx-landing'); ?>', 'not_installed_only');
            });
            $('#lx-activate-payment-btn').on('click', function (e) {
                processMassAction($(this), '.lx-payment-item', 'lx_install_activate_plugin', '<?php echo __('Kích hoạt tất cả plugin thanh toán đã cài?', 'lx-landing'); ?>', 'installed_only');
            });
            $('#lx-deactivate-payment-btn').on('click', function (e) {
                processMassAction($(this), '.lx-payment-item', 'lx_deactivate_plugin', '<?php echo __('Tắt nhanh tất cả plugin thanh toán?', 'lx-landing'); ?>', 'active_only');
            });
            $('#lx-delete-payment-btn').on('click', function (e) {
                processMassAction($(this), '.lx-payment-item', 'lx_delete_plugin', '<?php echo __('Xóa tất cả plugin thanh toán đã cài?', 'lx-landing'); ?>', 'exists');
            });
        });
    </script>
    <?php
}

/**
 * AJAX handler to install and activate a single plugin.
 */
function lx_ajax_install_activate_plugin()
{
    check_ajax_referer('lx_plugin_install_all', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error(__('Bạn không có quyền thực hiện hành động này.', 'lx-landing'));
    }

    $slug = isset($_POST['slug']) ? sanitize_text_field($_POST['slug']) : '';
    if (empty($slug)) {
        wp_send_json_error(__('Thiếu slug plugin.', 'lx-landing'));
    }

    require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
    require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';

    // Find plugin in our required list to check for zip_url
    $required_plugins = lx_required_plugins();
    $plugin_config = null;
    foreach ($required_plugins as $p) {
        if ($p['slug'] === $slug) {
            $plugin_config = $p;
            break;
        }
    }

    $plugin_file = false;
    $all_plugins = get_plugins();
    foreach ($all_plugins as $file => $data) {
        if (strpos($file, $slug . '/') === 0 || $file === $slug . '.php') {
            $plugin_file = $file;
            break;
        }

        // Flexible fallback for WooCommerce Quantity Increment
        if ($slug === 'quantity-increment-buttons-for-woocommerce' && (strpos($file, 'quantity-increment-buttons') !== false || strpos($file, 'woocommerce-quantity-increment') !== false)) {
            $plugin_file = $file;
            break;
        }
        // Flexible fallback for Quick Buy Now Button
        if ($slug === 'quick-buy-now-button-for-woocommerce' && (strpos($file, 'quick-buy-now-button') !== false || strpos($file, 'woo-buy-now-button') !== false)) {
            $plugin_file = $file;
            break;
        }
    }

    if (!$plugin_file) {
        $download_link = '';

        if ($plugin_config && !empty($plugin_config['zip_url'])) {
            $download_link = lx_resolve_plugin_download_url($plugin_config);
        } else {
            $api = plugins_api('plugin_information', array(
                'slug' => $slug,
                'fields' => array('sections' => false)
            ));

            if (is_wp_error($api)) {
                wp_send_json_error($api->get_error_message());
            }
            $download_link = $api->download_link;
        }

        if (empty($download_link)) {
            wp_send_json_error(__('Không tìm thấy link tải plugin.', 'lx-landing'));
        }

        if (!WP_Filesystem()) {
            wp_send_json_error(__('Không thể khởi tạo Filesystem.', 'lx-landing'));
        }

        ob_start();
        $skin = new Automatic_Upgrader_Skin();
        $upgrader = new Plugin_Upgrader($skin);
        $result = $upgrader->install($download_link);
        $output = ob_get_clean();

        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        } elseif ($result === false) {
            wp_send_json_error(__('Lỗi khi cài đặt plugin.', 'lx-landing'));
        }

        wp_cache_delete('plugins', 'plugins');
        $all_plugins = get_plugins();
        foreach ($all_plugins as $file => $data) {
            if (strpos($file, $slug . '/') === 0 || $file === $slug . '.php') {
                $plugin_file = $file;
                break;
            }

            // Flexible fallback for WooCommerce Quantity Increment
            if ($slug === 'quantity-increment-buttons-for-woocommerce' && (strpos($file, 'quantity-increment-buttons') !== false || strpos($file, 'woocommerce-quantity-increment') !== false)) {
                $plugin_file = $file;
                break;
            }
            // Flexible fallback for Quick Buy Now Button
            if ($slug === 'quick-buy-now-button-for-woocommerce' && (strpos($file, 'quick-buy-now-button') !== false || strpos($file, 'woo-buy-now-button') !== false)) {
                $plugin_file = $file;
                break;
            }
        }
    }

    if ($plugin_file) {
        if (!is_plugin_active($plugin_file)) {
            $activate = activate_plugin($plugin_file);
            if (is_wp_error($activate)) {
                wp_send_json_error(__('Đã cài đặt nhưng lỗi khi kích hoạt: ', 'lx-landing') . $activate->get_error_message());
            }
        }
        wp_send_json_success(__('Đã cài đặt và kích hoạt thành công!', 'lx-landing'));
    }

    wp_send_json_error(__('Không tìm thấy file plugin sau khi cài đặt.', 'lx-landing'));
}
add_action('wp_ajax_lx_install_activate_plugin', 'lx_ajax_install_activate_plugin');

/**
 * AJAX handler to deactivate a single plugin.
 */
function lx_ajax_deactivate_plugin()
{
    check_ajax_referer('lx_plugin_install_all', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error(__('Bạn không có quyền thực hiện hành động này.', 'lx-landing'));
    }

    $slug = isset($_POST['slug']) ? sanitize_text_field($_POST['slug']) : '';
    if (empty($slug)) {
        wp_send_json_error(__('Thiếu slug plugin.', 'lx-landing'));
    }

    require_once ABSPATH . 'wp-admin/includes/plugin.php';

    $all_plugins = get_plugins();
    $plugin_file = false;
    foreach ($all_plugins as $file => $data) {
        if (strpos($file, $slug . '/') === 0 || $file === $slug . '.php') {
            $plugin_file = $file;
            break;
        }
    }

    if ($plugin_file && is_plugin_active($plugin_file)) {
        deactivate_plugins($plugin_file);
        wp_send_json_success(__('Đã vô hiệu hóa thành công!', 'lx-landing'));
    }

    wp_send_json_error(__('Không tìm thấy plugin hoặc plugin chưa được kích hoạt.', 'lx-landing'));
}
add_action('wp_ajax_lx_deactivate_plugin', 'lx_ajax_deactivate_plugin');

/**
 * AJAX handler to delete a single plugin.
 */
function lx_ajax_delete_plugin()
{
    check_ajax_referer('lx_plugin_install_all', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error(__('Bạn không có quyền thực hiện hành động này.', 'lx-landing'));
    }

    $slug = isset($_POST['slug']) ? sanitize_text_field($_POST['slug']) : '';
    if (empty($slug)) {
        wp_send_json_error(__('Thiếu slug plugin.', 'lx-landing'));
    }

    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';

    $all_plugins = get_plugins();
    $plugin_file = false;
    foreach ($all_plugins as $file => $data) {
        if (strpos($file, $slug . '/') === 0 || $file === $slug . '.php') {
            $plugin_file = $file;
            break;
        }
        // Flexible fallback matching
        if ($slug === 'woocommerce-checkout-field-editor-pro' && strpos($file, 'checkout-field-editor') !== false) {
            $plugin_file = $file;
            break;
        }
        if ($slug === 'quantity-increment-buttons-for-woocommerce' && (strpos($file, 'quantity-increment-buttons') !== false || strpos($file, 'woocommerce-quantity-increment') !== false)) {
            $plugin_file = $file;
            break;
        }
        if ($slug === 'quick-buy-now-button-for-woocommerce' && (strpos($file, 'quick-buy-now-button') !== false || strpos($file, 'woo-buy-now-button') !== false)) {
            $plugin_file = $file;
            break;
        }
    }

    if ($plugin_file) {
        if (is_plugin_active($plugin_file)) {
            deactivate_plugins($plugin_file);
        }

        WP_Filesystem();
        $result = delete_plugins(array($plugin_file));

        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        } else {
            wp_send_json_success(__('Đã xóa thành công!', 'lx-landing'));
        }
    }

    wp_send_json_error(__('Không tìm thấy plugin để xóa.', 'lx-landing'));
}
add_action('wp_ajax_lx_delete_plugin', 'lx_ajax_delete_plugin');

