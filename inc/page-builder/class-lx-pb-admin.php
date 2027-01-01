<?php
/**
 * LX Page Builder — Admin Dashboard, Studio Screen, AJAX Endpoints & WP Page Integration
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_PB_Admin
{
    const NONCE_ACTION = 'lx_pb_nonce';

    public static function init()
    {
        add_action('admin_menu', [__CLASS__, 'register_admin_menus'], 30);
        add_filter('custom_menu_order', '__return_true', PHP_INT_MAX);
        add_filter('menu_order', [__CLASS__, 'position_admin_menu'], PHP_INT_MAX);
        add_action('admin_head', [__CLASS__, 'render_sidebar_menu_highlight_css'], 110);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_admin_assets'], 25);
        add_filter('admin_body_class', [__CLASS__, 'filter_admin_body_class']);

        // Tích hợp vào danh sách Trang (Pages) & màn hình sửa Trang mặc định
        add_filter('page_row_actions', [__CLASS__, 'add_page_row_action'], 10, 2);
        add_filter('manage_pages_columns', [__CLASS__, 'add_pages_column']);
        add_action('manage_pages_custom_column', [__CLASS__, 'render_pages_column'], 10, 2);
        add_action('add_meta_boxes', [__CLASS__, 'register_page_metabox']);
        add_action('save_post_page', [__CLASS__, 'save_page_metabox'], 10, 2);

        // AJAX endpoints
        add_action('wp_ajax_lx_pb_create_page', [__CLASS__, 'ajax_create_page']);
        add_action('wp_ajax_lx_pb_render_preview', [__CLASS__, 'ajax_render_preview']);
        add_action('wp_ajax_lx_pb_save_draft', [__CLASS__, 'ajax_save_draft']);
        add_action('wp_ajax_lx_pb_publish', [__CLASS__, 'ajax_publish']);
        add_action('wp_ajax_lx_pb_restore_revision', [__CLASS__, 'ajax_restore_revision']);
        add_action('wp_ajax_lx_pb_import_json', [__CLASS__, 'ajax_import_json']);
        add_action('wp_ajax_lx_pb_export_json', [__CLASS__, 'ajax_export_json']);
        add_action('wp_ajax_lx_pb_toggle_enabled', [__CLASS__, 'ajax_toggle_enabled']);
        add_action('wp_ajax_lx_pb_save_global_settings', [__CLASS__, 'ajax_save_global_settings']);
        add_action('wp_ajax_lx_pb_save_hf_settings', [__CLASS__, 'ajax_save_hf_settings']);
    }

    /**
     * Đăng ký menu cấp 1 "Page Builder" (đứng ngay dưới "Hộp thư") + màn hình Studio toàn màn hình.
     *
     * @return void
     */
    public static function register_admin_menus()
    {
        add_menu_page(
            __('LX Page Builder', 'lx-landing'),
            __('Page Builder', 'lx-landing'),
            'edit_pages',
            'lx-page-builder',
            [__CLASS__, 'render_dashboard_page'],
            'dashicons-layout',
            32
        );

        // Trang Studio toàn màn hình (parent 'options.php' ẩn khỏi sidebar, tương thích PHP 7.4–8.3)
        add_submenu_page(
            'options.php',
            __('Trình dựng trang — LX Builder', 'lx-landing'),
            __('LX Builder Studio', 'lx-landing'),
            'edit_pages',
            'lx-pb-editor',
            [__CLASS__, 'render_studio_page']
        );
    }

    /**
     * Đặt menu "Page Builder" đứng ngay bên dưới "Hộp thư" trên sidebar WP Admin.
     *
     * @param array $menu_order
     * @return array
     */
    public static function position_admin_menu($menu_order)
    {
        if (!is_array($menu_order)) {
            return $menu_order;
        }

        $slug = 'lx-page-builder';
        if (!in_array($slug, $menu_order, true)) {
            return $menu_order;
        }

        $menu_order = array_values(array_diff($menu_order, [$slug]));

        $anchors = [
            'lx-kit-lead-inbox',
            'lx-support-tickets',
            'lx-staff',
            'lx-customers',
            'admin.php?page=wc-orders',
            'wc-orders',
            'edit.php?post_type=shop_order',
            'edit.php?post_type=product',
            'lx-store-dashboard',
            'lx-kit-pro',
            'index.php',
        ];

        $insert_after = false;
        foreach ($anchors as $anchor) {
            $indices = array_keys($menu_order, $anchor, true);
            if (!empty($indices)) {
                $insert_after = end($indices);
                break;
            }
        }

        if ($insert_after !== false) {
            array_splice($menu_order, $insert_after + 1, 0, [$slug]);
        } else {
            $menu_order[] = $slug;
        }

        return $menu_order;
    }

    /**
     * CSS highlight nổi bật cho menu cấp 1 "Page Builder" (đồng bộ kiểu với Hộp thư & LX Kit Pro).
     *
     * @return void
     */
    public static function render_sidebar_menu_highlight_css()
    {
        if (!current_user_can('edit_pages')) {
            return;
        }
        ?>
        <style id="lx-page-builder-menu-highlight">
            #adminmenu li#toplevel_page_lx-page-builder {
                margin: 4px 8px !important;
                border-radius: 9px !important;
                border-left: 4px solid #93c5fd !important;
                background: linear-gradient(135deg, #0f2d59 0%, #1d3f78 55%, #0284c7 100%) !important;
                box-shadow: 0 3px 12px rgba(29, 63, 120, 0.36), inset 0 0 0 1px rgba(147, 197, 253, 0.42) !important;
                transition: box-shadow 0.2s ease, filter 0.2s ease;
            }
            #adminmenu li#toplevel_page_lx-page-builder > a.menu-top,
            #adminmenu li#toplevel_page_lx-page-builder > a.menu-top:hover,
            #adminmenu li#toplevel_page_lx-page-builder > a.menu-top:focus {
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
            ul#adminmenu li#toplevel_page_lx-page-builder > a.wp-has-current-submenu::after,
            ul#adminmenu li#toplevel_page_lx-page-builder > a.current::after {
                display: none !important;
            }
            #adminmenu li#toplevel_page_lx-page-builder .wp-menu-image {
                float: none !important;
                width: 22px !important;
                height: 22px !important;
                margin: 0 !important;
                display: inline-flex !important;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
            }
            #adminmenu li#toplevel_page_lx-page-builder .wp-menu-image::before {
                color: #bfdbfe !important;
                padding: 0 !important;
                width: 18px !important;
                height: 18px !important;
                font-size: 18px !important;
                line-height: 18px !important;
                filter: drop-shadow(0 1px 3px rgba(147, 197, 253, 0.45));
            }
            #adminmenu li#toplevel_page_lx-page-builder .wp-menu-name {
                flex: 1 1 auto !important;
                min-width: 0;
                padding: 0 !important;
                margin: 0 !important;
                font-weight: 700 !important;
                font-size: 12px !important;
                line-height: 1.3 !important;
                color: #ffffff !important;
                white-space: nowrap !important;
                overflow: hidden;
                text-overflow: ellipsis;
                text-shadow: 0 1px 2px rgba(0, 0, 0, 0.2);
            }
            #adminmenu li#toplevel_page_lx-page-builder:hover,
            #adminmenu li#toplevel_page_lx-page-builder.wp-has-current-submenu,
            #adminmenu li#toplevel_page_lx-page-builder.current {
                background: linear-gradient(135deg, #19427c 0%, #2563eb 55%, #0ea5e9 100%) !important;
                border-left-color: #ffffff !important;
                box-shadow: 0 5px 16px rgba(2, 132, 199, 0.42), inset 0 0 0 1px rgba(255, 255, 255, 0.55) !important;
            }
            #adminmenu li#toplevel_page_lx-page-builder:hover .wp-menu-image::before,
            #adminmenu li#toplevel_page_lx-page-builder.wp-has-current-submenu .wp-menu-image::before,
            #adminmenu li#toplevel_page_lx-page-builder.current .wp-menu-image::before {
                color: #ffffff !important;
            }
            body.folded #adminmenu li#toplevel_page_lx-page-builder {
                margin: 4px 0 !important;
                border-radius: 0 !important;
            }
            body.folded #adminmenu li#toplevel_page_lx-page-builder > a.menu-top {
                justify-content: center;
                padding: 8px 0 !important;
            }
            body.folded #adminmenu li#toplevel_page_lx-page-builder .wp-menu-name {
                display: none !important;
            }
        </style>
        <?php
    }

    /**
     * @return bool
     */
    private static function is_studio_screen()
    {
        return is_admin() && isset($_GET['page']) && $_GET['page'] === 'lx-pb-editor';
    }

    /**
     * @return bool
     */
    private static function is_dashboard_screen()
    {
        return is_admin() && isset($_GET['page']) && $_GET['page'] === 'lx-page-builder';
    }

    /**
     * @param string $classes
     * @return string
     */
    public static function filter_admin_body_class($classes)
    {
        if (self::is_studio_screen()) {
            $classes .= ' lx-pb-studio-body';
        } elseif (self::is_dashboard_screen()) {
            $classes .= ' lx-kit-jp-unified lx-pb-dashboard-body';
        }
        return $classes;
    }

    /**
     * Nạp CSS/JS cho Dashboard, Studio & tiện ích badge/metabox trên màn hình Pages.
     *
     * @param string $hook
     * @return void
     */
    public static function enqueue_admin_assets($hook = '')
    {
        $is_pages_screen = in_array($hook, ['edit.php', 'post.php', 'post-new.php'], true)
            && function_exists('get_current_screen')
            && ($screen = get_current_screen())
            && $screen->post_type === 'page';

        $tokens_path = LX_KIT_PRO_PATH . 'assets/css/lx-page-builder-tokens.css';

        if ($is_pages_screen) {
            if (file_exists($tokens_path)) {
                wp_enqueue_style(
                    'lx-pb-tokens',
                    LX_KIT_PRO_URL . 'assets/css/lx-page-builder-tokens.css',
                    [],
                    (string) filemtime($tokens_path)
                );
            }
            return;
        }

        if (!self::is_studio_screen() && !self::is_dashboard_screen()) {
            return;
        }

        wp_enqueue_style('dashicons');

        $admin_deps = ['dashicons'];
        if (file_exists($tokens_path)) {
            wp_enqueue_style(
                'lx-pb-tokens',
                LX_KIT_PRO_URL . 'assets/css/lx-page-builder-tokens.css',
                [],
                (string) filemtime($tokens_path)
            );
            $admin_deps[] = 'lx-pb-tokens';
        }

        $css_path = LX_KIT_PRO_PATH . 'assets/css/lx-page-builder-admin.css';
        if (file_exists($css_path)) {
            wp_enqueue_style(
                'lx-pb-admin',
                LX_KIT_PRO_URL . 'assets/css/lx-page-builder-admin.css',
                $admin_deps,
                (string) filemtime($css_path)
            );
        }

        if (self::is_dashboard_screen()) {
            wp_enqueue_media();
            wp_enqueue_script('jquery');
            return;
        }

        // Studio toàn màn hình
        $page_id = isset($_GET['page_id']) ? absint($_GET['page_id']) : 0;
        if ($page_id <= 0 || get_post_type($page_id) !== 'page' || !current_user_can('edit_post', $page_id)) {
            return;
        }

        wp_enqueue_media();

        $js_path = LX_KIT_PRO_PATH . 'assets/js/admin/lx-page-builder.js';
        if (file_exists($js_path)) {
            wp_enqueue_script(
                'lx-pb-studio',
                LX_KIT_PRO_URL . 'assets/js/admin/lx-page-builder.js',
                [],
                (string) filemtime($js_path),
                true
            );

            $post         = get_post($page_id);
            $draft        = LX_PB_Storage::get_draft($page_id);
            $has_draft    = LX_PB_Storage::has_unpublished_changes($page_id);
            $is_enabled   = LX_PB_Storage::is_enabled($page_id);
            $preview_url  = add_query_arg([
                'lx_pb_preview' => '1',
                'page_id'       => $page_id,
                '_wpnonce'      => wp_create_nonce('lx_pb_preview_' . $page_id),
            ], home_url('/'));

            wp_localize_script('lx-pb-studio', 'lxPbStudioConfig', [
                'ajaxUrl'         => admin_url('admin-ajax.php'),
                'nonce'           => wp_create_nonce(self::NONCE_ACTION),
                'pageId'          => $page_id,
                'pageTitle'       => $post ? (string) $post->post_title : '',
                'pageStatus'      => $post ? (string) $post->post_status : 'draft',
                'enabled'         => $is_enabled,
                'hasDraft'        => $has_draft,
                'viewUrl'         => get_permalink($page_id),
                'wpEditUrl'       => get_edit_post_link($page_id, 'raw'),
                'dashboardUrl'    => admin_url('admin.php?page=lx-page-builder'),
                'pagesListUrl'    => admin_url('edit.php?post_type=page'),
                'previewUrl'      => $preview_url,
                'canCustomCss'    => current_user_can('unfiltered_html'),
                'document'        => $draft,
                'categories'      => LX_PB_Registry::get_categories(),
                'blocks'          => LX_PB_Registry::export_for_js(),
                'icons'           => LX_PB_Registry::get_icon_presets(),
                'starterLayouts'  => LX_PB_Blocks::get_starter_layouts(),
                'googleFonts'     => LX_PB_Storage::get_google_fonts(),
                'colorPresets'    => LX_PB_Storage::get_color_presets(),
                'globalSettings'  => LX_PB_Storage::get_global_settings(),
                'revisions'       => LX_PB_Storage::get_revisions_summary($page_id),
                'allPages'        => array_slice(LX_PB_Storage::list_pages(), 0, 50),
                'validation'      => LX_PB_Storage::validate_document($draft),
            ]);
        }
    }

    /**
     * Render trang Dashboard LX Kit Pro → Page Builder.
     *
     * @return void
     */
    public static function render_dashboard_page()
    {
        if (!current_user_can('edit_pages')) {
            wp_die(esc_html__('Bạn không có quyền truy cập trang này.', 'lx-landing'));
        }

        $pages           = LX_PB_Storage::list_pages();
        $blocks          = LX_PB_Registry::get_all();
        $starter_layouts = LX_PB_Blocks::get_starter_layouts();
        $global          = LX_PB_Storage::get_global_settings();
        $google_fonts    = LX_PB_Storage::get_google_fonts();
        $color_presets   = LX_PB_Storage::get_color_presets();
        $can_manage_global = current_user_can('manage_options');
        $can_custom_css  = current_user_can('unfiltered_html');
        $req_tab         = isset($_GET['tab']) ? sanitize_key((string) $_GET['tab']) : 'pages';
        $active_tab      = in_array($req_tab, ['pages', 'global', 'header-footer'], true) ? $req_tab : 'pages';
        $hf              = class_exists('LX_PB_Header_Footer') ? LX_PB_Header_Footer::get_settings() : [];
        $header_styles   = class_exists('LX_PB_Header_Footer') ? LX_PB_Header_Footer::get_header_styles() : [];
        $footer_styles   = class_exists('LX_PB_Header_Footer') ? LX_PB_Header_Footer::get_footer_styles() : [];
        $wp_menus        = function_exists('wp_get_nav_menus') ? wp_get_nav_menus(['orderby' => 'name', 'order' => 'ASC']) : [];
        if (!is_array($wp_menus)) {
            $wp_menus = [];
        }
        $enabled_count   = 0;
        $draft_count     = 0;
        foreach ($pages as $p) {
            if (!empty($p['enabled'])) {
                $enabled_count++;
            }
            if (!empty($p['has_draft'])) {
                $draft_count++;
            }
        }
        $nonce = wp_create_nonce(self::NONCE_ACTION);
        $create_btn_html = '<button type="button" class="lx-pb-dash-btn lx-pb-dash-btn--accent" id="lx-pb-open-create-modal">'
            . '<span class="dashicons dashicons-plus-alt2"></span> '
            . esc_html__('Tạo trang mới', 'lx-landing')
            . '</button>';
        ?>
        <div class="lx-ui-wrap lx-pb-dash-wrap">
            <?php if (class_exists('LX_Kit_UI')) : ?>
                <?php LX_Kit_UI::render_shell_header(__('Trình dựng trang Block trực quan', 'lx-landing'), 'lx-page-builder', $create_btn_html); ?>
            <?php else : ?>
                <div class="lx-ui-shell-head">
                    <div class="lx-ui-topbar">
                        <div class="lx-ui-topbar-info">
                            <span class="lx-ui-brand-pill">LX Kit Pro</span>
                            <h1 class="lx-ui-page-title"><?php echo esc_html__('Trình dựng trang Block trực quan', 'lx-landing'); ?></h1>
                        </div>
                        <div class="lx-ui-topbar-actions">
                            <?php echo $create_btn_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="lx-pb-dash-body">
                <nav class="lx-pb-dash-tabs" role="tablist" aria-label="<?php echo esc_attr__('Điều hướng LX Page Builder', 'lx-landing'); ?>">
                    <button type="button" role="tab" class="lx-pb-dash-tab<?php echo $active_tab === 'pages' ? ' is-active' : ''; ?>" data-dash-tab="pages" aria-selected="<?php echo $active_tab === 'pages' ? 'true' : 'false'; ?>">
                        <span class="dashicons dashicons-admin-page"></span>
                        <span><?php echo esc_html__('Danh sách Trang', 'lx-landing'); ?></span>
                    </button>
                    <button type="button" role="tab" class="lx-pb-dash-tab<?php echo $active_tab === 'global' ? ' is-active' : ''; ?>" data-dash-tab="global" aria-selected="<?php echo $active_tab === 'global' ? 'true' : 'false'; ?>">
                        <span class="dashicons dashicons-art"></span>
                        <span><?php echo esc_html__('Cài đặt chung (Màu sắc & Font)', 'lx-landing'); ?></span>
                    </button>
                    <button type="button" role="tab" class="lx-pb-dash-tab<?php echo $active_tab === 'header-footer' ? ' is-active' : ''; ?>" data-dash-tab="header-footer" aria-selected="<?php echo $active_tab === 'header-footer' ? 'true' : 'false'; ?>">
                        <span class="dashicons dashicons-align-wide"></span>
                        <span><?php echo esc_html__('Header & Footer', 'lx-landing'); ?></span>
                    </button>
                </nav>

                <div class="lx-pb-dash-pane<?php echo $active_tab === 'pages' ? ' is-active' : ''; ?>" data-dash-pane="pages">
                <div class="lx-pb-kpi-grid">
                    <div class="lx-pb-kpi-card">
                        <span class="lx-pb-kpi-label"><?php echo esc_html__('Tổng số Trang WP', 'lx-landing'); ?></span>
                        <strong class="lx-pb-kpi-value"><?php echo esc_html((string) count($pages)); ?></strong>
                    </div>
                    <div class="lx-pb-kpi-card">
                        <span class="lx-pb-kpi-label"><?php echo esc_html__('Đang dùng LX Builder', 'lx-landing'); ?></span>
                        <strong class="lx-pb-kpi-value is-emerald"><?php echo esc_html((string) $enabled_count); ?></strong>
                    </div>
                    <div class="lx-pb-kpi-card">
                        <span class="lx-pb-kpi-label"><?php echo esc_html__('Có bản nháp chờ xuất bản', 'lx-landing'); ?></span>
                        <strong class="lx-pb-kpi-value is-amber"><?php echo esc_html((string) $draft_count); ?></strong>
                    </div>
                    <div class="lx-pb-kpi-card">
                        <span class="lx-pb-kpi-label"><?php echo esc_html__('Block đã đăng ký', 'lx-landing'); ?></span>
                        <strong class="lx-pb-kpi-value is-blue"><?php echo esc_html((string) count($blocks)); ?></strong>
                    </div>
                </div>

                <div class="lx-pb-panel">
                    <div class="lx-pb-panel-head">
                        <h2><?php echo esc_html__('Danh sách Trang WordPress', 'lx-landing'); ?></h2>
                        <input type="search" id="lx-pb-dash-search" class="lx-pb-dash-search" placeholder="<?php echo esc_attr__('Tìm theo tiêu đề trang...', 'lx-landing'); ?>" />
                    </div>
                    <div class="lx-pb-table-wrap">
                        <table class="lx-pb-table" id="lx-pb-pages-table">
                            <thead>
                                <tr>
                                    <th><?php echo esc_html__('Tiêu đề Trang', 'lx-landing'); ?></th>
                                    <th><?php echo esc_html__('Trạng thái Builder', 'lx-landing'); ?></th>
                                    <th><?php echo esc_html__('Số Block', 'lx-landing'); ?></th>
                                    <th><?php echo esc_html__('Cập nhật', 'lx-landing'); ?></th>
                                    <th class="is-right"><?php echo esc_html__('Thao tác', 'lx-landing'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($pages)) : ?>
                                    <tr>
                                        <td colspan="5" class="lx-pb-table-empty">
                                            <?php echo esc_html__('Chưa có trang nào. Hãy bấm "Tạo trang mới" để bắt đầu.', 'lx-landing'); ?>
                                        </td>
                                    </tr>
                                <?php else : ?>
                                    <?php foreach ($pages as $p) : ?>
                                        <tr data-title="<?php echo esc_attr(strtolower($p['title'])); ?>">
                                            <td>
                                                <strong><?php echo esc_html($p['title']); ?></strong>
                                                <?php if ($p['status'] !== 'publish') : ?>
                                                    <span class="lx-pb-tag lx-pb-tag--muted"><?php echo esc_html($p['status'] === 'draft' ? 'Nháp WP' : $p['status']); ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($p['enabled']) : ?>
                                                    <span class="lx-pb-tag lx-pb-tag--emerald"><?php echo esc_html__('Đã bật', 'lx-landing'); ?></span>
                                                <?php else : ?>
                                                    <span class="lx-pb-tag lx-pb-tag--muted"><?php echo esc_html__('Trang thường', 'lx-landing'); ?></span>
                                                <?php endif; ?>
                                                <?php if ($p['has_draft']) : ?>
                                                    <span class="lx-pb-tag lx-pb-tag--amber"><?php echo esc_html__('Có bản nháp', 'lx-landing'); ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo $p['enabled'] || $p['block_count'] > 0 ? esc_html((string) $p['block_count']) : '<span class="lx-pb-muted-cell">—</span>'; ?></td>
                                            <td class="lx-pb-muted-cell"><?php echo esc_html(mysql2date('d/m/Y H:i', $p['updated_at'])); ?></td>
                                            <td class="is-right">
                                                <div class="lx-pb-row-actions">
                                                    <a class="lx-pb-dash-btn lx-pb-dash-btn--primary" href="<?php echo esc_url($p['edit_url']); ?>">
                                                        <span class="dashicons dashicons-edit-page"></span>
                                                        <?php echo esc_html__('Mở Builder', 'lx-landing'); ?>
                                                    </a>
                                                    <?php if (!empty($p['wp_edit_url'])) : ?>
                                                        <a class="lx-pb-dash-btn lx-pb-dash-btn--ghost" href="<?php echo esc_url($p['wp_edit_url']); ?>"><?php echo esc_html__('Sửa WP', 'lx-landing'); ?></a>
                                                    <?php endif; ?>
                                                    <?php if (!empty($p['view_url'])) : ?>
                                                        <a class="lx-pb-dash-btn lx-pb-dash-btn--ghost" href="<?php echo esc_url($p['view_url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Xem', 'lx-landing'); ?></a>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="lx-pb-panel">
                    <div class="lx-pb-panel-head">
                        <h2><?php echo esc_html__('Thư viện Block đang sẵn sàng', 'lx-landing'); ?></h2>
                    </div>
                    <div class="lx-pb-blocks-overview">
                        <?php foreach ($blocks as $b) : ?>
                            <div class="lx-pb-block-chip">
                                <span class="dashicons <?php echo esc_attr($b['icon']); ?>"></span>
                                <div>
                                    <strong><?php echo esc_html($b['label']); ?></strong>
                                    <span><?php echo esc_html(count($b['styles']) . ' kiểu • ' . $b['slug']); ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <details class="lx-pb-dev-docs">
                        <summary><?php echo esc_html__('Hướng dẫn cho lập trình viên: Cách đăng ký thêm Block code sẵn riêng của bạn', 'lx-landing'); ?></summary>
                        <pre><code>add_action('lx_kit_pb_register_blocks', function () {
    lx_kit_pb_register_block('custom_banner', [
        'label'    => 'Banner Khuyến Mãi',
        'category' => 'conversion',
        'icon'     => 'dashicons-megaphone',
        'styles'   => ['light' => 'Nền sáng', 'dark' => 'Nền tối'],
        'fields'   => [
            ['name' => 'title', 'label' => 'Tiêu đề', 'type' => 'text', 'required' => true, 'max_length' => 100],
            ['name' => 'image', 'label' => 'Ảnh banner', 'type' => 'image'],
            ['name' => 'btn',   'label' => 'Nút bấm', 'type' => 'link'],
        ],
        'render_callback' => function ($data, $context) {
            return '&lt;div class="lx-pb-container"&gt;&lt;h2&gt;' . esc_html($data['title']) . '&lt;/h2&gt;&lt;/div&gt;';
        },
    ]);
});</code></pre>
                    </details>
                </div>
                </div><!-- /pane: pages -->

                <!-- Pane: Cài đặt chung toàn site (Màu sắc & Google Fonts) -->
                <div class="lx-pb-dash-pane<?php echo $active_tab === 'global' ? ' is-active' : ''; ?>" data-dash-pane="global">
                    <form id="lx-pb-global-form" class="lx-pb-global-form">
                        <div class="lx-pb-global-intro">
                            <strong><?php echo esc_html__('Thứ tự ưu tiên Design System:', 'lx-landing'); ?></strong>
                            <span><?php echo esc_html__('WooCommerce Frontend / Theme → Cài đặt chung toàn site (màn hình này) → Tùy chỉnh riêng từng trang (tab "Kiểu dáng" trong Studio).', 'lx-landing'); ?></span>
                        </div>

                        <div class="lx-pb-global-grid">
                            <!-- Card: Màu sắc toàn site -->
                            <div class="lx-pb-panel">
                                <div class="lx-pb-panel-head">
                                    <h2><?php echo esc_html__('Màu sắc mặc định toàn site', 'lx-landing'); ?></h2>
                                    <span id="lx-pb-g-color-badge" class="lx-pb-settings-badge<?php echo !empty($global['use_custom_colors']) ? ' is-custom' : ''; ?>">
                                        <?php echo !empty($global['use_custom_colors']) ? esc_html__('Đang tùy chỉnh', 'lx-landing') : esc_html__('Theo WooCommerce', 'lx-landing'); ?>
                                    </span>
                                </div>
                                <div class="lx-pb-global-card-body">
                                    <div class="lx-pb-preset-row">
                                        <?php foreach ($color_presets as $pr) : ?>
                                            <button type="button" class="lx-pb-preset-btn"
                                                data-g-preset
                                                data-primary="<?php echo esc_attr($pr['primary']); ?>"
                                                data-accent="<?php echo esc_attr($pr['accent']); ?>"
                                                data-surface="<?php echo esc_attr($pr['surface']); ?>"
                                                data-text="<?php echo esc_attr($pr['text']); ?>">
                                                <span class="lx-pb-preset-dots">
                                                    <span class="lx-pb-preset-dot" data-dot-color="<?php echo esc_attr($pr['primary']); ?>"></span>
                                                    <span class="lx-pb-preset-dot" data-dot-color="<?php echo esc_attr($pr['accent']); ?>"></span>
                                                </span>
                                                <?php echo esc_html($pr['label']); ?>
                                            </button>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="lx-pb-row-2">
                                        <div class="lx-pb-field">
                                            <div class="lx-pb-field-label"><?php echo esc_html__('Màu chính (Primary)', 'lx-landing'); ?></div>
                                            <div class="lx-pb-color-row">
                                                <input type="color" data-g-color-pick="primary_color" value="<?php echo esc_attr($global['primary_color']); ?>" <?php disabled(!$can_manage_global); ?> />
                                                <input type="text" class="lx-pb-input" name="primary_color" value="<?php echo esc_attr($global['primary_color']); ?>" <?php disabled(!$can_manage_global); ?> />
                                            </div>
                                        </div>
                                        <div class="lx-pb-field">
                                            <div class="lx-pb-field-label"><?php echo esc_html__('Màu nhấn (Accent)', 'lx-landing'); ?></div>
                                            <div class="lx-pb-color-row">
                                                <input type="color" data-g-color-pick="accent_color" value="<?php echo esc_attr($global['accent_color']); ?>" <?php disabled(!$can_manage_global); ?> />
                                                <input type="text" class="lx-pb-input" name="accent_color" value="<?php echo esc_attr($global['accent_color']); ?>" <?php disabled(!$can_manage_global); ?> />
                                            </div>
                                        </div>
                                    </div>
                                    <div class="lx-pb-row-2">
                                        <div class="lx-pb-field">
                                            <div class="lx-pb-field-label"><?php echo esc_html__('Nền phụ (Surface)', 'lx-landing'); ?></div>
                                            <div class="lx-pb-color-row">
                                                <input type="color" data-g-color-pick="surface_color" value="<?php echo esc_attr($global['surface_color']); ?>" <?php disabled(!$can_manage_global); ?> />
                                                <input type="text" class="lx-pb-input" name="surface_color" value="<?php echo esc_attr($global['surface_color']); ?>" <?php disabled(!$can_manage_global); ?> />
                                            </div>
                                        </div>
                                        <div class="lx-pb-field">
                                            <div class="lx-pb-field-label"><?php echo esc_html__('Màu chữ chính', 'lx-landing'); ?></div>
                                            <div class="lx-pb-color-row">
                                                <input type="color" data-g-color-pick="text_color" value="<?php echo esc_attr($global['text_color']); ?>" <?php disabled(!$can_manage_global); ?> />
                                                <input type="text" class="lx-pb-input" name="text_color" value="<?php echo esc_attr($global['text_color']); ?>" <?php disabled(!$can_manage_global); ?> />
                                            </div>
                                        </div>
                                    </div>
                                    <input type="hidden" name="use_custom_colors" id="lx-pb-g-use-custom" value="<?php echo !empty($global['use_custom_colors']) ? '1' : '0'; ?>" />
                                    <button type="button" class="lx-pb-btn-sm lx-pb-btn-sm--full" id="lx-pb-g-reset-colors" <?php disabled(!$can_manage_global); ?>>
                                        <?php echo esc_html__('↺ Khôi phục kế thừa màu mặc định WooCommerce / Theme', 'lx-landing'); ?>
                                    </button>
                                </div>
                            </div>

                            <!-- Card: Google Fonts toàn site -->
                            <div class="lx-pb-panel">
                                <div class="lx-pb-panel-head">
                                    <h2><?php echo esc_html__('Font chữ mặc định (Google Fonts)', 'lx-landing'); ?></h2>
                                    <span id="lx-pb-g-font-badge" class="lx-pb-settings-badge<?php echo (!empty($global['body_font']) || !empty($global['heading_font'])) ? ' is-custom' : ''; ?>">
                                        <?php echo (!empty($global['body_font']) || !empty($global['heading_font'])) ? 'Google Fonts' : esc_html__('Theo WooCommerce', 'lx-landing'); ?>
                                    </span>
                                </div>
                                <div class="lx-pb-global-card-body">
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label"><?php echo esc_html__('Font nội dung (Body)', 'lx-landing'); ?></div>
                                        <select class="lx-pb-select" name="body_font" id="lx-pb-g-body-font" <?php disabled(!$can_manage_global); ?>>
                                            <?php foreach ($google_fonts as $fk => $fv) : ?>
                                                <option value="<?php echo esc_attr($fk); ?>" <?php selected($global['body_font'], $fk); ?>>
                                                    <?php echo esc_html($fk !== '' && !empty($fv['note']) ? ($fv['label'] . ' — ' . $fv['note']) : $fv['label']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label"><?php echo esc_html__('Font tiêu đề (H1–H3)', 'lx-landing'); ?></div>
                                        <select class="lx-pb-select" name="heading_font" id="lx-pb-g-head-font" <?php disabled(!$can_manage_global); ?>>
                                            <?php foreach ($google_fonts as $fk => $fv) : ?>
                                                <option value="<?php echo esc_attr($fk); ?>" <?php selected($global['heading_font'], $fk); ?>>
                                                    <?php echo esc_html($fk === '' ? __('Giống Font nội dung / Mặc định', 'lx-landing') : ($fv['label'] . ' — ' . $fv['note'])); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="lx-pb-row-2">
                                        <div class="lx-pb-field">
                                            <div class="lx-pb-field-label"><?php echo esc_html__('Cỡ chữ cơ bản', 'lx-landing'); ?></div>
                                            <select class="lx-pb-select" name="base_font_size" id="lx-pb-g-base-fs" <?php disabled(!$can_manage_global); ?>>
                                                <?php foreach ([0 => 'Mặc định (16px)', 14 => 'Nhỏ (14px)', 15 => 'Gọn (15px)', 16 => 'Chuẩn (16px)', 17 => 'Thoáng (17px)', 18 => 'Lớn (18px)'] as $sv => $sl) : ?>
                                                    <option value="<?php echo esc_attr((string) $sv); ?>" <?php selected((int) $global['base_font_size'], $sv); ?>><?php echo esc_html($sl); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="lx-pb-field">
                                            <div class="lx-pb-field-label"><?php echo esc_html__('Độ đậm tiêu đề', 'lx-landing'); ?></div>
                                            <select class="lx-pb-select" name="heading_weight" id="lx-pb-g-head-w" <?php disabled(!$can_manage_global); ?>>
                                                <?php foreach (['600' => 'Vừa (600)', '700' => 'Đậm (700)', '800' => 'Rất đậm (800)'] as $wv => $wl) : ?>
                                                    <option value="<?php echo esc_attr($wv); ?>" <?php selected($global['heading_weight'], $wv); ?>><?php echo esc_html($wl); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="lx-pb-font-preview">
                                        <div class="lx-pb-font-preview-head" id="lx-pb-g-sample-head"><?php echo esc_html__('Tiêu đề mẫu tiếng Việt 2027', 'lx-landing'); ?></div>
                                        <div class="lx-pb-font-preview-body" id="lx-pb-g-sample-body"><?php echo esc_html__('Nội dung hiển thị rõ dấu tiếng Việt trên Desktop, Tablet và Mobile.', 'lx-landing'); ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Card: Bố cục & Custom CSS -->
                        <div class="lx-pb-panel">
                            <div class="lx-pb-panel-head">
                                <h2><?php echo esc_html__('Bố cục mặc định & Custom CSS toàn hệ thống', 'lx-landing'); ?></h2>
                            </div>
                            <div class="lx-pb-global-card-body">
                                <div class="lx-pb-global-row-3">
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label"><?php echo esc_html__('Độ rộng tối đa (px)', 'lx-landing'); ?></div>
                                        <input type="number" class="lx-pb-input" name="max_width" min="840" max="1600" value="<?php echo esc_attr((string) $global['max_width']); ?>" <?php disabled(!$can_manage_global); ?> />
                                    </div>
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label"><?php echo esc_html__('Bo góc nút (px, thẻ = +4px)', 'lx-landing'); ?></div>
                                        <input type="number" class="lx-pb-input" name="border_radius" min="0" max="28" value="<?php echo esc_attr((string) $global['border_radius']); ?>" <?php disabled(!$can_manage_global); ?> />
                                    </div>
                                </div>
                                <div class="lx-pb-field">
                                    <div class="lx-pb-field-label"><?php echo esc_html__('Custom CSS chung áp dụng cho mọi trang LX Builder', 'lx-landing'); ?></div>
                                    <textarea class="lx-pb-textarea lx-pb-mono-area" name="custom_css" rows="4" placeholder=".lx-pb-block-hero .lx-pb-h1 { letter-spacing: -0.02em; }" <?php disabled(!$can_manage_global || !$can_custom_css); ?>><?php echo esc_textarea($global['custom_css']); ?></textarea>
                                    <?php if (!$can_custom_css) : ?>
                                        <div class="lx-pb-help"><?php echo esc_html__('Chỉ tài khoản có quyền unfiltered_html mới chỉnh sửa được Custom CSS.', 'lx-landing'); ?></div>
                                    <?php endif; ?>
                                </div>
                                <div class="lx-pb-global-footer">
                                    <span id="lx-pb-g-save-msg" class="lx-pb-global-msg"></span>
                                    <?php if ($can_manage_global) : ?>
                                        <button type="submit" class="lx-pb-dash-btn lx-pb-dash-btn--primary" id="lx-pb-g-save-btn">
                                            <span class="dashicons dashicons-saved"></span>
                                            <?php echo esc_html__('Lưu cài đặt chung', 'lx-landing'); ?>
                                        </button>
                                    <?php else : ?>
                                        <span class="lx-pb-muted-cell"><?php echo esc_html__('Chỉ Quản trị viên (manage_options) mới lưu được cài đặt chung.', 'lx-landing'); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </form>
                </div><!-- /pane: global -->

                <!-- Pane: Quản lý Header (Menu) & Footer UI chung -->
                <div class="lx-pb-dash-pane<?php echo $active_tab === 'header-footer' ? ' is-active' : ''; ?>" data-dash-pane="header-footer">
                    <form id="lx-pb-hf-form" class="lx-pb-global-form">
                        <div class="lx-pb-panel">
                            <div class="lx-pb-panel-head">
                                <h2><?php echo esc_html__('Phạm vi áp dụng Header & Footer', 'lx-landing'); ?></h2>
                                <span class="lx-pb-settings-badge is-custom"><?php echo esc_html__('Độc lập • 10 + 10 Styles', 'lx-landing'); ?></span>
                            </div>
                            <div class="lx-pb-global-card-body">
                                <div class="lx-pb-hf-check-grid">
                                    <label class="lx-pb-hf-toggle-card">
                                        <input type="checkbox" name="canvas_enabled" value="1" <?php checked(!empty($hf['canvas_enabled'])); ?> <?php disabled(!$can_manage_global); ?> />
                                        <div>
                                            <strong><?php echo esc_html__('Dùng trên trang Full-width Canvas', 'lx-landing'); ?></strong>
                                            <span><?php echo esc_html__('Tự động bọc Header & Footer LX quanh mọi trang Canvas của Page Builder (khuyên bật khi không dùng theme lx-landing).', 'lx-landing'); ?></span>
                                        </div>
                                    </label>
                                    <label class="lx-pb-hf-toggle-card">
                                        <input type="checkbox" name="global_replace" value="1" <?php checked(!empty($hf['global_replace'])); ?> <?php disabled(!$can_manage_global); ?> />
                                        <div>
                                            <strong><?php echo esc_html__('Thay thế toàn site cho mọi theme', 'lx-landing'); ?></strong>
                                            <span><?php echo esc_html__('Tự chèn Header & Footer LX và ẩn thanh mặc định của theme thường (#masthead / #colophon) trên toàn bộ website.', 'lx-landing'); ?></span>
                                        </div>
                                    </label>
                                </div>
                                <div class="lx-pb-hf-snippets">
                                    <strong><?php echo esc_html__('Shortcode / Hàm nhúng thủ công:', 'lx-landing'); ?></strong>
                                    <code>[lx_header]</code>
                                    <code>[lx_footer]</code>
                                    <code>lx_kit_render_header()</code>
                                    <code>lx_kit_render_footer()</code>
                                </div>
                            </div>
                        </div>

                        <div class="lx-pb-global-grid">
                            <!-- Card: Header / Menu -->
                            <div class="lx-pb-panel">
                                <div class="lx-pb-panel-head">
                                    <h2><?php echo esc_html__('Cấu hình Header & Menu', 'lx-landing'); ?></h2>
                                </div>
                                <div class="lx-pb-global-card-body">
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label"><?php echo esc_html__('Kiểu giao diện Header (10 mẫu)', 'lx-landing'); ?></div>
                                        <select class="lx-pb-select" name="header_style" <?php disabled(!$can_manage_global); ?>>
                                            <?php foreach ($header_styles as $sk => $sl) : ?>
                                                <option value="<?php echo esc_attr($sk); ?>" <?php selected($hf['header_style'] ?? 'style-1', $sk); ?>><?php echo esc_html($sl); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label"><?php echo esc_html__('WP Menu hiển thị', 'lx-landing'); ?></div>
                                        <select class="lx-pb-select" name="header_menu_id" <?php disabled(!$can_manage_global); ?>>
                                            <option value="0"><?php echo esc_html__('Tự động (vị trí primary / menu đầu tiên)', 'lx-landing'); ?></option>
                                            <?php foreach ($wp_menus as $m_item) : ?>
                                                <option value="<?php echo esc_attr((string) $m_item->term_id); ?>" <?php selected((int) ($hf['header_menu_id'] ?? 0), (int) $m_item->term_id); ?>><?php echo esc_html($m_item->name); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label"><?php echo esc_html__('Logo Header (URL hoặc chọn từ Thư viện)', 'lx-landing'); ?></div>
                                        <div class="lx-pb-hf-media-row">
                                            <input type="url" class="lx-pb-input" name="header_logo_url" id="lx-pb-hf-h-logo-url" value="<?php echo esc_attr((string) ($hf['header_logo_url'] ?? '')); ?>" placeholder="https://..." <?php disabled(!$can_manage_global); ?> />
                                            <input type="hidden" name="header_logo_id" id="lx-pb-hf-h-logo-id" value="<?php echo esc_attr((string) ($hf['header_logo_id'] ?? 0)); ?>" />
                                            <button type="button" class="lx-pb-btn-sm" data-hf-media-btn data-target-url="lx-pb-hf-h-logo-url" data-target-id="lx-pb-hf-h-logo-id" <?php disabled(!$can_manage_global); ?>><?php echo esc_html__('Chọn ảnh', 'lx-landing'); ?></button>
                                        </div>
                                    </div>
                                    <div class="lx-pb-row-2">
                                        <div class="lx-pb-field">
                                            <div class="lx-pb-field-label"><?php echo esc_html__('Chiều cao logo (24–96 px)', 'lx-landing'); ?></div>
                                            <input type="number" class="lx-pb-input" name="header_logo_height" min="24" max="96" value="<?php echo esc_attr((string) ($hf['header_logo_height'] ?? 44)); ?>" <?php disabled(!$can_manage_global); ?> />
                                        </div>
                                        <div class="lx-pb-field">
                                            <div class="lx-pb-field-label"><?php echo esc_html__('Số Hotline', 'lx-landing'); ?></div>
                                            <input type="text" class="lx-pb-input" name="header_hotline" value="<?php echo esc_attr((string) ($hf['header_hotline'] ?? '')); ?>" placeholder="0901 234 567" <?php disabled(!$can_manage_global); ?> />
                                        </div>
                                    </div>
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label"><?php echo esc_html__('Nhãn Hotline (dùng cho Style 10)', 'lx-landing'); ?></div>
                                        <input type="text" class="lx-pb-input" name="header_hotline_label" value="<?php echo esc_attr((string) ($hf['header_hotline_label'] ?? '')); ?>" placeholder="Hotline tư vấn" <?php disabled(!$can_manage_global); ?> />
                                    </div>
                                    <div class="lx-pb-row-2">
                                        <div class="lx-pb-field">
                                            <div class="lx-pb-field-label"><?php echo esc_html__('Chữ nút CTA Header', 'lx-landing'); ?></div>
                                            <input type="text" class="lx-pb-input" name="header_cta_text" value="<?php echo esc_attr((string) ($hf['header_cta_text'] ?? '')); ?>" placeholder="Tư vấn ngay" <?php disabled(!$can_manage_global); ?> />
                                        </div>
                                        <div class="lx-pb-field">
                                            <div class="lx-pb-field-label"><?php echo esc_html__('Đường dẫn nút CTA', 'lx-landing'); ?></div>
                                            <input type="text" class="lx-pb-input" name="header_cta_url" value="<?php echo esc_attr((string) ($hf['header_cta_url'] ?? '')); ?>" placeholder="#contact" <?php disabled(!$can_manage_global); ?> />
                                        </div>
                                    </div>
                                    <div class="lx-pb-hf-inline-checks">
                                        <label><input type="checkbox" name="header_sticky" value="1" <?php checked(!empty($hf['header_sticky'])); ?> <?php disabled(!$can_manage_global); ?> /> <?php echo esc_html__('Cố định khi cuộn (Sticky)', 'lx-landing'); ?></label>
                                        <label><input type="checkbox" name="header_show_woo" value="1" <?php checked(!empty($hf['header_show_woo'])); ?> <?php disabled(!$can_manage_global); ?> /> <?php echo esc_html__('Hiện icon Tìm kiếm/Tài khoản/Giỏ hàng Woo', 'lx-landing'); ?></label>
                                        <label><input type="checkbox" name="header_cta_target" value="_blank" <?php checked(($hf['header_cta_target'] ?? '') === '_blank'); ?> <?php disabled(!$can_manage_global); ?> /> <?php echo esc_html__('Mở CTA tab mới', 'lx-landing'); ?></label>
                                    </div>
                                </div>
                            </div>

                            <!-- Card: Footer -->
                            <div class="lx-pb-panel">
                                <div class="lx-pb-panel-head">
                                    <h2><?php echo esc_html__('Cấu hình Footer & Liên hệ', 'lx-landing'); ?></h2>
                                </div>
                                <div class="lx-pb-global-card-body">
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label"><?php echo esc_html__('Kiểu giao diện Footer (10 mẫu)', 'lx-landing'); ?></div>
                                        <select class="lx-pb-select" name="footer_style" <?php disabled(!$can_manage_global); ?>>
                                            <?php foreach ($footer_styles as $fk => $fl) : ?>
                                                <option value="<?php echo esc_attr($fk); ?>" <?php selected($hf['footer_style'] ?? 'style-1', $fk); ?>><?php echo esc_html($fl); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label"><?php echo esc_html__('Logo Footer', 'lx-landing'); ?></div>
                                        <div class="lx-pb-hf-media-row">
                                            <input type="url" class="lx-pb-input" name="footer_logo_url" id="lx-pb-hf-f-logo-url" value="<?php echo esc_attr((string) ($hf['footer_logo_url'] ?? '')); ?>" placeholder="https://..." <?php disabled(!$can_manage_global); ?> />
                                            <input type="hidden" name="footer_logo_id" id="lx-pb-hf-f-logo-id" value="<?php echo esc_attr((string) ($hf['footer_logo_id'] ?? 0)); ?>" />
                                            <button type="button" class="lx-pb-btn-sm" data-hf-media-btn data-target-url="lx-pb-hf-f-logo-url" data-target-id="lx-pb-hf-f-logo-id" <?php disabled(!$can_manage_global); ?>><?php echo esc_html__('Chọn ảnh', 'lx-landing'); ?></button>
                                        </div>
                                    </div>
                                    <div class="lx-pb-row-2">
                                        <div class="lx-pb-field">
                                            <div class="lx-pb-field-label"><?php echo esc_html__('Tên thương hiệu / Công ty', 'lx-landing'); ?></div>
                                            <input type="text" class="lx-pb-input" name="footer_company_name" value="<?php echo esc_attr((string) ($hf['footer_company_name'] ?? '')); ?>" <?php disabled(!$can_manage_global); ?> />
                                        </div>
                                        <div class="lx-pb-field">
                                            <div class="lx-pb-field-label"><?php echo esc_html__('Tên pháp lý (GPKD)', 'lx-landing'); ?></div>
                                            <input type="text" class="lx-pb-input" name="footer_legal_name" value="<?php echo esc_attr((string) ($hf['footer_legal_name'] ?? '')); ?>" <?php disabled(!$can_manage_global); ?> />
                                        </div>
                                    </div>
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label"><?php echo esc_html__('Tiêu đề nổi bật / Slogan Footer', 'lx-landing'); ?></div>
                                        <input type="text" class="lx-pb-input" name="footer_headline" value="<?php echo esc_attr((string) ($hf['footer_headline'] ?? '')); ?>" <?php disabled(!$can_manage_global); ?> />
                                    </div>
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label"><?php echo esc_html__('Mô tả giới thiệu ngắn', 'lx-landing'); ?></div>
                                        <textarea class="lx-pb-textarea" name="footer_about_desc" rows="2" <?php disabled(!$can_manage_global); ?>><?php echo esc_textarea((string) ($hf['footer_about_desc'] ?? '')); ?></textarea>
                                    </div>
                                    <div class="lx-pb-row-2">
                                        <div class="lx-pb-field">
                                            <div class="lx-pb-field-label"><?php echo esc_html__('Chữ nút CTA Footer', 'lx-landing'); ?></div>
                                            <input type="text" class="lx-pb-input" name="footer_cta_text" value="<?php echo esc_attr((string) ($hf['footer_cta_text'] ?? '')); ?>" <?php disabled(!$can_manage_global); ?> />
                                        </div>
                                        <div class="lx-pb-field">
                                            <div class="lx-pb-field-label"><?php echo esc_html__('Link CTA Footer', 'lx-landing'); ?></div>
                                            <input type="text" class="lx-pb-input" name="footer_cta_url" value="<?php echo esc_attr((string) ($hf['footer_cta_url'] ?? '')); ?>" placeholder="#contact" <?php disabled(!$can_manage_global); ?> />
                                        </div>
                                    </div>
                                    <div class="lx-pb-hf-inline-checks">
                                        <label><input type="checkbox" name="footer_show_map" value="1" <?php checked(!empty($hf['footer_show_map'])); ?> <?php disabled(!$can_manage_global); ?> /> <?php echo esc_html__('Hiển thị bản đồ Google Maps', 'lx-landing'); ?></label>
                                        <label><input type="checkbox" name="footer_cta_target" value="_blank" <?php checked(($hf['footer_cta_target'] ?? '') === '_blank'); ?> <?php disabled(!$can_manage_global); ?> /> <?php echo esc_html__('Mở CTA Footer tab mới', 'lx-landing'); ?></label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Card: Chi tiết liên hệ, MXH, Bản đồ, 2 cột liên kết & Bản quyền -->
                        <div class="lx-pb-panel">
                            <div class="lx-pb-panel-head">
                                <h2><?php echo esc_html__('Thông tin Liên hệ, Bản đồ, Mạng xã hội & 2 Cột liên kết Footer', 'lx-landing'); ?></h2>
                            </div>
                            <div class="lx-pb-global-card-body">
                                <div class="lx-pb-global-row-3">
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label"><?php echo esc_html__('Số điện thoại chính', 'lx-landing'); ?></div>
                                        <input type="text" class="lx-pb-input" name="footer_phone" value="<?php echo esc_attr((string) ($hf['footer_phone'] ?? '')); ?>" <?php disabled(!$can_manage_global); ?> />
                                    </div>
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label"><?php echo esc_html__('Email', 'lx-landing'); ?></div>
                                        <input type="email" class="lx-pb-input" name="footer_email" value="<?php echo esc_attr((string) ($hf['footer_email'] ?? '')); ?>" <?php disabled(!$can_manage_global); ?> />
                                    </div>
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label"><?php echo esc_html__('Mã số thuế (MST)', 'lx-landing'); ?></div>
                                        <input type="text" class="lx-pb-input" name="footer_tax_id" value="<?php echo esc_attr((string) ($hf['footer_tax_id'] ?? '')); ?>" <?php disabled(!$can_manage_global); ?> />
                                    </div>
                                </div>
                                <div class="lx-pb-row-2">
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label"><?php echo esc_html__('Địa chỉ', 'lx-landing'); ?></div>
                                        <input type="text" class="lx-pb-input" name="footer_address" value="<?php echo esc_attr((string) ($hf['footer_address'] ?? '')); ?>" <?php disabled(!$can_manage_global); ?> />
                                    </div>
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label"><?php echo esc_html__('Giờ làm việc', 'lx-landing'); ?></div>
                                        <input type="text" class="lx-pb-input" name="footer_hours" value="<?php echo esc_attr((string) ($hf['footer_hours'] ?? '')); ?>" placeholder="T2–T7: 08:00–17:30" <?php disabled(!$can_manage_global); ?> />
                                    </div>
                                </div>
                                <div class="lx-pb-row-2">
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label"><?php echo esc_html__('Google Maps Link (nút mở bản đồ)', 'lx-landing'); ?></div>
                                        <input type="url" class="lx-pb-input" name="footer_maps_url" value="<?php echo esc_attr((string) ($hf['footer_maps_url'] ?? '')); ?>" placeholder="https://maps.google.com/..." <?php disabled(!$can_manage_global); ?> />
                                    </div>
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label"><?php echo esc_html__('Google Maps Embed URL / mã iframe', 'lx-landing'); ?></div>
                                        <input type="text" class="lx-pb-input" name="footer_maps_embed" value="<?php echo esc_attr((string) ($hf['footer_maps_embed'] ?? '')); ?>" placeholder="Để trống sẽ tự tạo từ địa chỉ" <?php disabled(!$can_manage_global); ?> />
                                    </div>
                                </div>

                                <h3 class="lx-pb-hf-subhead"><?php echo esc_html__('Mạng xã hội', 'lx-landing'); ?></h3>
                                <div class="lx-pb-global-row-3">
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label">Facebook URL</div>
                                        <input type="url" class="lx-pb-input" name="footer_facebook" value="<?php echo esc_attr((string) ($hf['footer_facebook'] ?? '')); ?>" <?php disabled(!$can_manage_global); ?> />
                                    </div>
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label">Zalo (SĐT hoặc URL)</div>
                                        <input type="text" class="lx-pb-input" name="footer_zalo" value="<?php echo esc_attr((string) ($hf['footer_zalo'] ?? '')); ?>" <?php disabled(!$can_manage_global); ?> />
                                    </div>
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label">YouTube URL</div>
                                        <input type="url" class="lx-pb-input" name="footer_youtube" value="<?php echo esc_attr((string) ($hf['footer_youtube'] ?? '')); ?>" <?php disabled(!$can_manage_global); ?> />
                                    </div>
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label">TikTok URL</div>
                                        <input type="url" class="lx-pb-input" name="footer_tiktok" value="<?php echo esc_attr((string) ($hf['footer_tiktok'] ?? '')); ?>" <?php disabled(!$can_manage_global); ?> />
                                    </div>
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label">Instagram URL</div>
                                        <input type="url" class="lx-pb-input" name="footer_instagram" value="<?php echo esc_attr((string) ($hf['footer_instagram'] ?? '')); ?>" <?php disabled(!$can_manage_global); ?> />
                                    </div>
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label">Telegram / Threads / Messenger</div>
                                        <input type="url" class="lx-pb-input" name="footer_telegram" value="<?php echo esc_attr((string) ($hf['footer_telegram'] ?? '')); ?>" placeholder="https://t.me/..." <?php disabled(!$can_manage_global); ?> />
                                    </div>
                                </div>

                                <h3 class="lx-pb-hf-subhead"><?php echo esc_html__('2 cột liên kết Footer', 'lx-landing'); ?></h3>
                                <div class="lx-pb-hf-cols-grid">
                                    <?php
                                    $hf_cols = !empty($hf['footer_columns']) && is_array($hf['footer_columns']) ? $hf['footer_columns'] : [['title' => '', 'links' => []], ['title' => '', 'links' => []]];
                                    for ($ci = 0; $ci < 2; $ci++) :
                                        $col_data = $hf_cols[$ci] ?? ['title' => '', 'links' => []];
                                        $c_links  = !empty($col_data['links']) && is_array($col_data['links']) ? $col_data['links'] : [];
                                        ?>
                                        <div class="lx-pb-hf-col-box" data-hf-col="<?php echo (int) $ci; ?>">
                                            <div class="lx-pb-field">
                                                <div class="lx-pb-field-label"><?php echo esc_html(sprintf(__('Tiêu đề cột %d', 'lx-landing'), $ci + 1)); ?></div>
                                                <input type="text" class="lx-pb-input" data-hf-col-title value="<?php echo esc_attr((string) ($col_data['title'] ?? '')); ?>" <?php disabled(!$can_manage_global); ?> />
                                            </div>
                                            <div class="lx-pb-hf-links-list" data-hf-links-list>
                                                <?php foreach ($c_links as $lnk) : ?>
                                                    <div class="lx-pb-hf-link-row" data-hf-link-row>
                                                        <input type="text" class="lx-pb-input" data-hf-lt placeholder="<?php echo esc_attr__('Tên link', 'lx-landing'); ?>" value="<?php echo esc_attr((string) ($lnk['title'] ?? '')); ?>" <?php disabled(!$can_manage_global); ?> />
                                                        <input type="text" class="lx-pb-input" data-hf-lu placeholder="https:// hoặc #..." value="<?php echo esc_attr((string) ($lnk['url'] ?? '')); ?>" <?php disabled(!$can_manage_global); ?> />
                                                        <label class="lx-pb-hf-blank-lbl"><input type="checkbox" data-hf-lg value="_blank" <?php checked(($lnk['target'] ?? '') === '_blank'); ?> <?php disabled(!$can_manage_global); ?> /> _blank</label>
                                                        <button type="button" class="lx-pb-hf-del-link" data-hf-del-link aria-label="Xóa" <?php disabled(!$can_manage_global); ?>>×</button>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                            <?php if ($can_manage_global) : ?>
                                                <button type="button" class="lx-pb-btn-sm" data-hf-add-link><?php echo esc_html__('+ Thêm liên kết', 'lx-landing'); ?></button>
                                            <?php endif; ?>
                                        </div>
                                    <?php endfor; ?>
                                </div>

                                <h3 class="lx-pb-hf-subhead"><?php echo esc_html__('Bản quyền & Huy hiệu Bộ Công Thương', 'lx-landing'); ?></h3>
                                <div class="lx-pb-row-2">
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label"><?php echo esc_html__('Huy hiệu BCT (URL hoặc chọn ảnh)', 'lx-landing'); ?></div>
                                        <div class="lx-pb-hf-media-row">
                                            <input type="url" class="lx-pb-input" name="footer_bct_badge_url" id="lx-pb-hf-bct-url" value="<?php echo esc_attr((string) ($hf['footer_bct_badge_url'] ?? '')); ?>" <?php disabled(!$can_manage_global); ?> />
                                            <input type="hidden" name="footer_bct_badge_id" id="lx-pb-hf-bct-id" value="<?php echo esc_attr((string) ($hf['footer_bct_badge_id'] ?? 0)); ?>" />
                                            <button type="button" class="lx-pb-btn-sm" data-hf-media-btn data-target-url="lx-pb-hf-bct-url" data-target-id="lx-pb-hf-bct-id" <?php disabled(!$can_manage_global); ?>><?php echo esc_html__('Chọn ảnh', 'lx-landing'); ?></button>
                                        </div>
                                    </div>
                                    <div class="lx-pb-field">
                                        <div class="lx-pb-field-label"><?php echo esc_html__('Link xác thực BCT', 'lx-landing'); ?></div>
                                        <input type="url" class="lx-pb-input" name="footer_bct_url" value="<?php echo esc_attr((string) ($hf['footer_bct_url'] ?? '')); ?>" <?php disabled(!$can_manage_global); ?> />
                                    </div>
                                </div>
                                <div class="lx-pb-field">
                                    <div class="lx-pb-field-label"><?php echo esc_html__('Dòng bản quyền (Copyright)', 'lx-landing'); ?></div>
                                    <input type="text" class="lx-pb-input" name="footer_copyright" value="<?php echo esc_attr((string) ($hf['footer_copyright'] ?? '')); ?>" <?php disabled(!$can_manage_global); ?> />
                                </div>

                                <div class="lx-pb-global-footer">
                                    <span id="lx-pb-hf-save-msg" class="lx-pb-global-msg"></span>
                                    <?php if ($can_manage_global) : ?>
                                        <button type="submit" class="lx-pb-dash-btn lx-pb-dash-btn--primary" id="lx-pb-hf-save-btn">
                                            <span class="dashicons dashicons-saved"></span>
                                            <?php echo esc_html__('Lưu cấu hình Header & Footer', 'lx-landing'); ?>
                                        </button>
                                    <?php else : ?>
                                        <span class="lx-pb-muted-cell"><?php echo esc_html__('Chỉ Quản trị viên (manage_options) mới lưu được cấu hình này.', 'lx-landing'); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </form>
                </div><!-- /pane: header-footer -->
            </div>
        </div>

        <div class="lx-pb-dash-modal" id="lx-pb-create-modal" hidden>
            <div class="lx-pb-dash-modal-backdrop" data-close-modal></div>
            <div class="lx-pb-dash-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="lx-pb-create-title">
                <div class="lx-pb-dash-modal-head">
                    <h3 id="lx-pb-create-title"><?php echo esc_html__('Tạo trang mới với LX Builder', 'lx-landing'); ?></h3>
                    <button type="button" class="lx-pb-dash-close" data-close-modal aria-label="Đóng">×</button>
                </div>
                <form id="lx-pb-create-form" class="lx-pb-dash-form">
                    <label class="lx-pb-dash-field">
                        <span><?php echo esc_html__('Tiêu đề trang', 'lx-landing'); ?></span>
                        <input type="text" name="title" required maxlength="150" placeholder="<?php echo esc_attr__('VD: Trang giới thiệu dịch vụ', 'lx-landing'); ?>" />
                    </label>
                    <label class="lx-pb-dash-field">
                        <span><?php echo esc_html__('Bố cục khởi đầu', 'lx-landing'); ?></span>
                        <select name="starter_layout">
                            <option value=""><?php echo esc_html__('Trang trống (tự chọn từng block)', 'lx-landing'); ?></option>
                            <?php foreach ($starter_layouts as $sk => $sv) : ?>
                                <option value="<?php echo esc_attr($sk); ?>"><?php echo esc_html($sv['label'] . ' — ' . $sv['desc']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <div class="lx-pb-dash-form-error" id="lx-pb-create-error" hidden></div>
                    <div class="lx-pb-dash-modal-foot">
                        <button type="button" class="lx-pb-dash-btn lx-pb-dash-btn--ghost" data-close-modal><?php echo esc_html__('Hủy', 'lx-landing'); ?></button>
                        <button type="submit" class="lx-pb-dash-btn lx-pb-dash-btn--primary" id="lx-pb-create-submit"><?php echo esc_html__('Tạo & Mở LX Builder', 'lx-landing'); ?></button>
                    </div>
                </form>
            </div>
        </div>
        <script>
        (function () {
            // Dashboard tabs (Danh sách Trang | Cài đặt chung)
            var dashTabs = document.querySelectorAll('.lx-pb-dash-tab[data-dash-tab]');
            var dashPanes = document.querySelectorAll('.lx-pb-dash-pane[data-dash-pane]');
            function setDashTab(tab) {
                for (var i = 0; i < dashTabs.length; i++) {
                    var act = dashTabs[i].getAttribute('data-dash-tab') === tab;
                    dashTabs[i].classList.toggle('is-active', act);
                    dashTabs[i].setAttribute('aria-selected', act ? 'true' : 'false');
                }
                for (var j = 0; j < dashPanes.length; j++) {
                    dashPanes[j].classList.toggle('is-active', dashPanes[j].getAttribute('data-dash-pane') === tab);
                }
                if (window.history && window.history.replaceState) {
                    var url = new URL(window.location.href);
                    if (tab === 'global' || tab === 'header-footer') url.searchParams.set('tab', tab);
                    else url.searchParams.delete('tab');
                    window.history.replaceState({}, '', url.toString());
                }
            }
            for (var t = 0; t < dashTabs.length; t++) {
                dashTabs[t].addEventListener('click', function () {
                    setDashTab(this.getAttribute('data-dash-tab'));
                });
            }

            // Global settings controls
            var gForm = document.getElementById('lx-pb-global-form');
            var gfCatalog = <?php echo wp_json_encode($google_fonts); ?>;
            var dotEls = document.querySelectorAll('[data-dot-color]');
            for (var d = 0; d < dotEls.length; d++) {
                dotEls[d].style.backgroundColor = dotEls[d].getAttribute('data-dot-color');
            }
            function loadDashFont(name) {
                var e = gfCatalog[name];
                if (!e || !e.family || !/^[A-Za-z0-9 ]+$/.test(e.family)) return;
                var id = 'lx-pb-dash-gf-' + e.family.toLowerCase().replace(/\s+/g, '-');
                if (document.getElementById(id)) return;
                var l = document.createElement('link');
                l.id = id;
                l.rel = 'stylesheet';
                l.href = 'https://fonts.googleapis.com/css2?family=' + encodeURIComponent(e.family).replace(/%20/g, '+') + ':wght@' + e.weights + '&display=swap';
                document.head.appendChild(l);
            }
            if (gForm) {
                var useCustomInput = document.getElementById('lx-pb-g-use-custom');
                var colorBadge = document.getElementById('lx-pb-g-color-badge');
                var fontBadge = document.getElementById('lx-pb-g-font-badge');
                var bodySel = document.getElementById('lx-pb-g-body-font');
                var headSel = document.getElementById('lx-pb-g-head-font');
                var fsSel = document.getElementById('lx-pb-g-base-fs');
                var hwSel = document.getElementById('lx-pb-g-head-w');
                var sHead = document.getElementById('lx-pb-g-sample-head');
                var sBody = document.getElementById('lx-pb-g-sample-body');
                var saveMsg = document.getElementById('lx-pb-g-save-msg');
                var saveBtn = document.getElementById('lx-pb-g-save-btn');

                function setColorFlag(on) {
                    useCustomInput.value = on ? '1' : '0';
                    colorBadge.className = 'lx-pb-settings-badge' + (on ? ' is-custom' : '');
                    colorBadge.textContent = on ? 'Đang tùy chỉnh' : 'Theo WooCommerce';
                }
                function syncSample() {
                    var bf = bodySel.value;
                    var hf = headSel.value || bf;
                    if (bf && gfCatalog[bf]) {
                        loadDashFont(bf);
                        sBody.style.fontFamily = "'" + gfCatalog[bf].family + "', " + gfCatalog[bf].fallback;
                    } else {
                        sBody.style.fontFamily = '';
                    }
                    if (hf && gfCatalog[hf]) {
                        loadDashFont(hf);
                        sHead.style.fontFamily = "'" + gfCatalog[hf].family + "', " + gfCatalog[hf].fallback;
                    } else {
                        sHead.style.fontFamily = '';
                    }
                    sHead.style.fontWeight = hwSel.value || '700';
                    var bfs = parseInt(fsSel.value, 10) || 0;
                    sBody.style.fontSize = bfs ? (Math.max(12, Math.min(18, bfs - 2)) + 'px') : '';
                    var activeGf = !!(bf || headSel.value);
                    fontBadge.className = 'lx-pb-settings-badge' + (activeGf ? ' is-custom' : '');
                    fontBadge.textContent = activeGf ? 'Google Fonts' : 'Theo WooCommerce';
                }
                syncSample();
                [bodySel, headSel, fsSel, hwSel].forEach(function (el) { el.addEventListener('change', syncSample); });

                var pickers = gForm.querySelectorAll('[data-g-color-pick]');
                for (var p = 0; p < pickers.length; p++) {
                    (function (pick) {
                        var field = pick.getAttribute('data-g-color-pick');
                        var txt = gForm.querySelector('input[name="' + field + '"]');
                        pick.addEventListener('input', function () {
                            if (txt) txt.value = pick.value;
                            setColorFlag(true);
                        });
                        if (txt) {
                            txt.addEventListener('input', function () {
                                if (/^#[0-9a-fA-F]{6}$/.test(txt.value.trim())) pick.value = txt.value.trim();
                                setColorFlag(true);
                            });
                        }
                    })(pickers[p]);
                }

                var presetBtns = gForm.querySelectorAll('[data-g-preset]');
                for (var pb = 0; pb < presetBtns.length; pb++) {
                    presetBtns[pb].addEventListener('click', function () {
                        var map = { primary_color: 'data-primary', accent_color: 'data-accent', surface_color: 'data-surface', text_color: 'data-text' };
                        var self = this;
                        Object.keys(map).forEach(function (name) {
                            var val = self.getAttribute(map[name]);
                            var tEl = gForm.querySelector('input[name="' + name + '"]');
                            var pEl = gForm.querySelector('[data-g-color-pick="' + name + '"]');
                            if (tEl && val) tEl.value = val;
                            if (pEl && val) pEl.value = val;
                        });
                        setColorFlag(true);
                    });
                }

                var resetBtn = document.getElementById('lx-pb-g-reset-colors');
                if (resetBtn) {
                    resetBtn.addEventListener('click', function () {
                        var defs = { primary_color: '#1d3f78', accent_color: '#0284c7', surface_color: '#f8fafc', text_color: '#0f172a' };
                        Object.keys(defs).forEach(function (name) {
                            var tEl = gForm.querySelector('input[name="' + name + '"]');
                            var pEl = gForm.querySelector('[data-g-color-pick="' + name + '"]');
                            if (tEl) tEl.value = defs[name];
                            if (pEl) pEl.value = defs[name];
                        });
                        setColorFlag(false);
                    });
                }

                gForm.addEventListener('submit', function (e) {
                    e.preventDefault();
                    if (!saveBtn) return;
                    saveBtn.disabled = true;
                    saveMsg.className = 'lx-pb-global-msg';
                    saveMsg.textContent = 'Đang lưu...';
                    var payload = {
                        use_custom_colors: useCustomInput.value === '1',
                        primary_color: gForm.primary_color.value,
                        accent_color: gForm.accent_color.value,
                        surface_color: gForm.surface_color.value,
                        text_color: gForm.text_color.value,
                        body_font: bodySel.value,
                        heading_font: headSel.value,
                        base_font_size: parseInt(fsSel.value, 10) || 0,
                        heading_weight: hwSel.value,
                        render_mode: 'canvas',
                        max_width: parseInt(gForm.max_width.value, 10) || 1200,
                        border_radius: parseInt(gForm.border_radius.value, 10) || 0,
                        custom_css: gForm.custom_css.value
                    };
                    var fd = new FormData();
                    fd.append('action', 'lx_pb_save_global_settings');
                    fd.append('nonce', <?php echo wp_json_encode($nonce); ?>);
                    fd.append('settings', JSON.stringify(payload));
                    fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd })
                        .then(function (r) { return r.json(); })
                        .then(function (res) {
                            saveBtn.disabled = false;
                            if (res && res.success) {
                                saveMsg.className = 'lx-pb-global-msg is-ok';
                                saveMsg.textContent = (res.data && res.data.message) ? res.data.message : 'Đã lưu cài đặt chung!';
                            } else {
                                saveMsg.className = 'lx-pb-global-msg is-err';
                                saveMsg.textContent = (res && res.data && res.data.message) ? res.data.message : 'Không thể lưu cài đặt chung.';
                            }
                        })
                        .catch(function () {
                            saveBtn.disabled = false;
                            saveMsg.className = 'lx-pb-global-msg is-err';
                            saveMsg.textContent = 'Lỗi kết nối máy chủ.';
                        });
                });
            }

            var hfForm = document.getElementById('lx-pb-hf-form');
            if (hfForm) {
                var hfMsg = document.getElementById('lx-pb-hf-save-msg');
                var hfBtn = document.getElementById('lx-pb-hf-save-btn');
                var mediaBtns = hfForm.querySelectorAll('[data-hf-media-btn]');
                for (var mb = 0; mb < mediaBtns.length; mb++) {
                    mediaBtns[mb].addEventListener('click', function () {
                        if (typeof wp === 'undefined' || !wp.media) return;
                        var urlInput = document.getElementById(this.getAttribute('data-target-url'));
                        var idInput = document.getElementById(this.getAttribute('data-target-id'));
                        var frame = wp.media({ title: 'Chọn ảnh', button: { text: 'Sử dụng ảnh này' }, multiple: false, library: { type: 'image' } });
                        frame.on('select', function () {
                            var att = frame.state().get('selection').first().toJSON();
                            if (urlInput) urlInput.value = att.url || '';
                            if (idInput) idInput.value = att.id || 0;
                        });
                        frame.open();
                    });
                }
                hfForm.addEventListener('click', function (e) {
                    if (e.target.hasAttribute('data-hf-del-link')) {
                        var row = e.target.closest('[data-hf-link-row]');
                        if (row) row.remove();
                        return;
                    }
                    if (e.target.hasAttribute('data-hf-add-link')) {
                        var box = e.target.closest('[data-hf-col]');
                        var list = box ? box.querySelector('[data-hf-links-list]') : null;
                        if (!list || list.children.length >= 10) return;
                        var div = document.createElement('div');
                        div.className = 'lx-pb-hf-link-row';
                        div.setAttribute('data-hf-link-row', '');
                        div.innerHTML = '<input type="text" class="lx-pb-input" data-hf-lt placeholder="Tên link" />'
                            + '<input type="text" class="lx-pb-input" data-hf-lu placeholder="https:// hoặc #..." />'
                            + '<label class="lx-pb-hf-blank-lbl"><input type="checkbox" data-hf-lg value="_blank" /> _blank</label>'
                            + '<button type="button" class="lx-pb-hf-del-link" data-hf-del-link aria-label="Xóa">×</button>';
                        list.appendChild(div);
                    }
                });
                hfForm.addEventListener('submit', function (e) {
                    e.preventDefault();
                    if (!hfBtn) return;
                    hfBtn.disabled = true;
                    hfMsg.className = 'lx-pb-global-msg';
                    hfMsg.textContent = 'Đang lưu...';
                    var cols = [];
                    var colBoxes = hfForm.querySelectorAll('[data-hf-col]');
                    for (var c = 0; c < colBoxes.length; c++) {
                        var cTitleEl = colBoxes[c].querySelector('[data-hf-col-title]');
                        var rows = colBoxes[c].querySelectorAll('[data-hf-link-row]');
                        var links = [];
                        for (var r = 0; r < rows.length; r++) {
                            var lt = rows[r].querySelector('[data-hf-lt]').value.trim();
                            var lu = rows[r].querySelector('[data-hf-lu]').value.trim();
                            var lg = rows[r].querySelector('[data-hf-lg]').checked ? '_blank' : '';
                            if (lt || lu) links.push({ title: lt, url: lu, target: lg });
                        }
                        cols.push({ title: cTitleEl ? cTitleEl.value.trim() : '', links: links });
                    }
                    var payload = {
                        canvas_enabled: hfForm.canvas_enabled.checked,
                        global_replace: hfForm.global_replace.checked,
                        header_style: hfForm.header_style.value,
                        header_menu_id: parseInt(hfForm.header_menu_id.value, 10) || 0,
                        header_logo_url: hfForm.header_logo_url.value,
                        header_logo_id: parseInt(hfForm.header_logo_id.value, 10) || 0,
                        header_logo_height: parseInt(hfForm.header_logo_height.value, 10) || 44,
                        header_hotline: hfForm.header_hotline.value,
                        header_hotline_label: hfForm.header_hotline_label.value,
                        header_cta_text: hfForm.header_cta_text.value,
                        header_cta_url: hfForm.header_cta_url.value,
                        header_cta_target: hfForm.header_cta_target.checked ? '_blank' : '',
                        header_sticky: hfForm.header_sticky.checked,
                        header_show_woo: hfForm.header_show_woo.checked,
                        footer_style: hfForm.footer_style.value,
                        footer_show_map: hfForm.footer_show_map.checked,
                        footer_logo_url: hfForm.footer_logo_url.value,
                        footer_logo_id: parseInt(hfForm.footer_logo_id.value, 10) || 0,
                        footer_company_name: hfForm.footer_company_name.value,
                        footer_legal_name: hfForm.footer_legal_name.value,
                        footer_headline: hfForm.footer_headline.value,
                        footer_about_desc: hfForm.footer_about_desc.value,
                        footer_cta_text: hfForm.footer_cta_text.value,
                        footer_cta_url: hfForm.footer_cta_url.value,
                        footer_cta_target: hfForm.footer_cta_target.checked ? '_blank' : '',
                        footer_phone: hfForm.footer_phone.value,
                        footer_email: hfForm.footer_email.value,
                        footer_tax_id: hfForm.footer_tax_id.value,
                        footer_address: hfForm.footer_address.value,
                        footer_hours: hfForm.footer_hours.value,
                        footer_maps_url: hfForm.footer_maps_url.value,
                        footer_maps_embed: hfForm.footer_maps_embed.value,
                        footer_facebook: hfForm.footer_facebook.value,
                        footer_zalo: hfForm.footer_zalo.value,
                        footer_youtube: hfForm.footer_youtube.value,
                        footer_tiktok: hfForm.footer_tiktok.value,
                        footer_instagram: hfForm.footer_instagram.value,
                        footer_telegram: hfForm.footer_telegram.value,
                        footer_bct_badge_url: hfForm.footer_bct_badge_url.value,
                        footer_bct_badge_id: parseInt(hfForm.footer_bct_badge_id.value, 10) || 0,
                        footer_bct_url: hfForm.footer_bct_url.value,
                        footer_copyright: hfForm.footer_copyright.value,
                        footer_columns: cols
                    };
                    var fd = new FormData();
                    fd.append('action', 'lx_pb_save_hf_settings');
                    fd.append('nonce', <?php echo wp_json_encode($nonce); ?>);
                    fd.append('settings', JSON.stringify(payload));
                    fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd })
                        .then(function (r) { return r.json(); })
                        .then(function (res) {
                            hfBtn.disabled = false;
                            if (res && res.success) {
                                hfMsg.className = 'lx-pb-global-msg is-ok';
                                hfMsg.textContent = (res.data && res.data.message) ? res.data.message : 'Đã lưu Header & Footer!';
                            } else {
                                hfMsg.className = 'lx-pb-global-msg is-err';
                                hfMsg.textContent = (res && res.data && res.data.message) ? res.data.message : 'Không thể lưu cấu hình.';
                            }
                        })
                        .catch(function () {
                            hfBtn.disabled = false;
                            hfMsg.className = 'lx-pb-global-msg is-err';
                            hfMsg.textContent = 'Lỗi kết nối máy chủ.';
                        });
                });
            }

            var search = document.getElementById('lx-pb-dash-search');
            if (search) {
                search.addEventListener('input', function () {
                    var q = search.value.trim().toLowerCase();
                    var rows = document.querySelectorAll('#lx-pb-pages-table tbody tr[data-title]');
                    for (var i = 0; i < rows.length; i++) {
                        rows[i].style.display = (!q || rows[i].getAttribute('data-title').indexOf(q) !== -1) ? '' : 'none';
                    }
                });
            }
            var modal = document.getElementById('lx-pb-create-modal');
            var openBtn = document.getElementById('lx-pb-open-create-modal');
            var form = document.getElementById('lx-pb-create-form');
            var errEl = document.getElementById('lx-pb-create-error');
            var submitBtn = document.getElementById('lx-pb-create-submit');
            function toggle(show) {
                if (!modal) return;
                if (show) {
                    modal.removeAttribute('hidden');
                    var inp = modal.querySelector('input[name="title"]');
                    if (inp) setTimeout(function () { inp.focus(); }, 30);
                } else {
                    modal.setAttribute('hidden', '');
                }
            }
            if (openBtn) openBtn.addEventListener('click', function () { toggle(true); });
            if (modal) {
                var closers = modal.querySelectorAll('[data-close-modal]');
                for (var c = 0; c < closers.length; c++) {
                    closers[c].addEventListener('click', function () { toggle(false); });
                }
            }
            if (form) {
                form.addEventListener('submit', function (e) {
                    e.preventDefault();
                    errEl.setAttribute('hidden', '');
                    submitBtn.disabled = true;
                    var body = new FormData();
                    body.append('action', 'lx_pb_create_page');
                    body.append('nonce', <?php echo wp_json_encode($nonce); ?>);
                    body.append('title', form.title.value);
                    body.append('render_mode', 'canvas');
                    body.append('starter_layout', form.starter_layout.value);
                    fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: body })
                        .then(function (r) { return r.json(); })
                        .then(function (res) {
                            if (res && res.success && res.data && res.data.edit_url) {
                                window.location.href = res.data.edit_url;
                            } else {
                                errEl.textContent = (res && res.data && res.data.message) ? res.data.message : 'Không thể tạo trang mới.';
                                errEl.removeAttribute('hidden');
                                submitBtn.disabled = false;
                            }
                        })
                        .catch(function () {
                            errEl.textContent = 'Lỗi kết nối máy chủ.';
                            errEl.removeAttribute('hidden');
                            submitBtn.disabled = false;
                        });
                });
            }
        })();
        </script>
        <?php
    }

    /**
     * Render giao diện Studio toàn màn hình (Left panel + Right live iframe).
     *
     * @return void
     */
    public static function render_studio_page()
    {
        $page_id = isset($_GET['page_id']) ? absint($_GET['page_id']) : 0;
        if ($page_id <= 0 || get_post_type($page_id) !== 'page') {
            echo '<div class="wrap"><h1>' . esc_html__('Không tìm thấy trang hợp lệ.', 'lx-landing') . '</h1>'
                . '<p><a class="button button-primary" href="' . esc_url(admin_url('admin.php?page=lx-page-builder')) . '">'
                . esc_html__('Quay lại danh sách LX Page Builder', 'lx-landing') . '</a></p></div>';
            return;
        }
        if (!current_user_can('edit_post', $page_id)) {
            wp_die(esc_html__('Bạn không có quyền chỉnh sửa trang này.', 'lx-landing'));
        }

        $studio_template = LX_PB_DIR . 'templates/studio.php';
        if (file_exists($studio_template)) {
            include $studio_template;
        }
    }

    /**
     * Thêm liên kết "Chỉnh sửa với LX Builder" trong danh sách Pages.
     *
     * @param array   $actions
     * @param WP_Post $post
     * @return array
     */
    public static function add_page_row_action($actions, $post)
    {
        if ($post && $post->post_type === 'page' && current_user_can('edit_post', $post->ID)) {
            $url = admin_url('admin.php?page=lx-pb-editor&page_id=' . (int) $post->ID);
            $actions['lx_pb_edit'] = '<a href="' . esc_url($url) . '" class="lx-pb-wp-ui lx-pb-wp-action-link">'
                . esc_html__('Sửa với LX Builder', 'lx-landing') . '</a>';
        }
        return $actions;
    }

    /**
     * @param array $columns
     * @return array
     */
    public static function add_pages_column($columns)
    {
        $columns['lx_pb_status'] = __('LX Builder', 'lx-landing');
        return $columns;
    }

    /**
     * @param string $column
     * @param int    $post_id
     * @return void
     */
    public static function render_pages_column($column, $post_id)
    {
        if ($column !== 'lx_pb_status') {
            return;
        }
        if (!LX_PB_Storage::is_enabled($post_id)) {
            echo '<span class="lx-pb-wp-ui lx-pb-wp-muted">—</span>';
            return;
        }
        $draft = LX_PB_Storage::has_unpublished_changes($post_id);
        echo '<span class="lx-pb-wp-ui lx-pb-wp-badge">Canvas</span>';
        if ($draft) {
            echo ' <span class="lx-pb-wp-ui lx-pb-wp-badge lx-pb-wp-badge--draft">Nháp</span>';
        }
    }

    /**
     * Metabox ở màn hình sửa Page mặc định của WP.
     *
     * @return void
     */
    public static function register_page_metabox()
    {
        add_meta_box(
            'lx_pb_page_metabox',
            __('LX Page Builder', 'lx-landing'),
            [__CLASS__, 'render_page_metabox'],
            'page',
            'side',
            'high'
        );
    }

    /**
     * @param WP_Post $post
     * @return void
     */
    public static function render_page_metabox($post)
    {
        wp_nonce_field('lx_pb_metabox_save', 'lx_pb_metabox_nonce');
        $enabled    = LX_PB_Storage::is_enabled($post->ID);
        $mode       = LX_PB_Storage::get_render_mode($post->ID);
        $has_draft  = LX_PB_Storage::has_unpublished_changes($post->ID);
        $edit_url   = admin_url('admin.php?page=lx-pb-editor&page_id=' . (int) $post->ID);
        $is_new     = ($post->post_status === 'auto-draft');
        ?>
        <div class="lx-pb-wp-ui lx-pb-wp-metabox">
            <?php if ($is_new) : ?>
                <button type="button" class="button button-primary button-large" disabled>
                    <?php echo esc_html__('Mở LX Builder (Xem trực tiếp)', 'lx-landing'); ?>
                </button>
                <div class="lx-pb-wp-note">
                    <?php echo esc_html__('Hãy nhập tiêu đề và bấm "Lưu nháp" hoặc "Đăng" trang trước khi mở LX Builder.', 'lx-landing'); ?>
                </div>
            <?php else : ?>
                <a href="<?php echo esc_url($edit_url); ?>" class="button button-primary button-large lx-pb-wp-metabox-btn">
                    <?php echo esc_html__('Mở LX Builder (Xem trực tiếp)', 'lx-landing'); ?>
                </a>
            <?php endif; ?>
            <?php if ($has_draft) : ?>
                <div class="lx-pb-wp-note lx-pb-wp-note--warning">
                    <?php echo esc_html__('Trang này đang có bản nháp chưa xuất bản.', 'lx-landing'); ?>
                </div>
            <?php endif; ?>
            <label class="lx-pb-wp-check">
                <input type="checkbox" name="lx_pb_enabled" value="1" <?php checked($enabled); ?> />
                <span><?php echo esc_html__('Hiển thị bằng LX Page Builder ngoài site', 'lx-landing'); ?></span>
            </label>
        </div>
        <?php
    }

    /**
     * @param int     $post_id
     * @param WP_Post $post
     * @return void
     */
    public static function save_page_metabox($post_id, $post)
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (!isset($_POST['lx_pb_metabox_nonce']) || !wp_verify_nonce((string) $_POST['lx_pb_metabox_nonce'], 'lx_pb_metabox_save')) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
        $enabled = !empty($_POST['lx_pb_enabled']);
        LX_PB_Storage::set_enabled($post_id, $enabled);
        LX_PB_Storage::set_render_mode($post_id, 'canvas');
    }

    /* ── AJAX Helpers ──────────────────────────────────────────────────── */

    /**
     * @param bool $require_page_id
     * @return int
     */
    private static function authorize_ajax($require_page_id = true)
    {
        if (!check_ajax_referer(self::NONCE_ACTION, 'nonce', false)) {
            wp_send_json_error(['message' => __('Phiên làm việc đã hết hạn. Vui lòng tải lại trang.', 'lx-landing')], 403);
        }
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Bạn cần đăng nhập.', 'lx-landing')], 401);
        }

        if (!$require_page_id) {
            if (!current_user_can('edit_pages')) {
                wp_send_json_error(['message' => __('Bạn không có quyền tạo/sửa trang.', 'lx-landing')], 403);
            }
            return 0;
        }

        $page_id = isset($_POST['page_id']) ? absint($_POST['page_id']) : 0;
        if ($page_id <= 0 || get_post_type($page_id) !== 'page') {
            wp_send_json_error(['message' => __('ID trang không hợp lệ.', 'lx-landing')], 400);
        }
        if (!current_user_can('edit_post', $page_id)) {
            wp_send_json_error(['message' => __('Bạn không có quyền chỉnh sửa trang này.', 'lx-landing')], 403);
        }
        return $page_id;
    }

    /**
     * @return array|null
     */
    private static function read_json_post_field($field = 'document')
    {
        if (!isset($_POST[$field])) {
            return null;
        }
        $raw = wp_unslash((string) $_POST[$field]);
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    public static function ajax_create_page()
    {
        self::authorize_ajax(false);

        $title   = isset($_POST['title']) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : '';
        $mode    = 'canvas';
        $starter = isset($_POST['starter_layout']) ? sanitize_key((string) $_POST['starter_layout']) : '';

        if ($title === '') {
            wp_send_json_error(['message' => __('Vui lòng nhập tiêu đề trang.', 'lx-landing')], 400);
        }

        $page_id = wp_insert_post([
            'post_type'    => 'page',
            'post_status'  => 'draft',
            'post_title'   => $title,
            'post_content' => '',
        ], true);

        if (is_wp_error($page_id)) {
            wp_send_json_error(['message' => $page_id->get_error_message()], 500);
        }

        $doc = LX_PB_Storage::get_empty_document($mode);
        $layouts = LX_PB_Blocks::get_starter_layouts();
        if ($starter !== '' && isset($layouts[$starter]['blocks'])) {
            foreach ($layouts[$starter]['blocks'] as $slug) {
                $inst = LX_PB_Registry::create_block_instance($slug);
                if ($inst) {
                    $doc['blocks'][] = $inst;
                }
            }
        }

        LX_PB_Storage::set_enabled($page_id, true);
        LX_PB_Storage::save_draft($page_id, $doc, current_user_can('unfiltered_html'));

        wp_send_json_success([
            'page_id'  => (int) $page_id,
            'edit_url' => admin_url('admin.php?page=lx-pb-editor&page_id=' . (int) $page_id),
        ]);
    }

    public static function ajax_render_preview()
    {
        $page_id = self::authorize_ajax(true);
        $mode    = isset($_POST['mode']) ? sanitize_key((string) $_POST['mode']) : 'all';

        if ($mode === 'block') {
            $raw_block = self::read_json_post_field('block');
            if (!$raw_block) {
                wp_send_json_error(['message' => __('Thiếu dữ liệu block.', 'lx-landing')], 400);
            }
            $clean = LX_PB_Registry::sanitize_block($raw_block);
            if (!$clean) {
                wp_send_json_error(['message' => __('Loại block không hợp lệ.', 'lx-landing')], 400);
            }
            $index = isset($_POST['index']) ? absint($_POST['index']) : 0;
            wp_send_json_success([
                'block_id' => $clean['id'],
                'html'     => LX_PB_Renderer::render_block($clean, $index, true, $page_id),
            ]);
        }

        $raw_doc = self::read_json_post_field('document');
        if (!$raw_doc) {
            wp_send_json_error(['message' => __('Thiếu dữ liệu trang.', 'lx-landing')], 400);
        }

        $prev = LX_PB_Storage::get_draft($page_id);
        $doc  = LX_PB_Storage::sanitize_document($raw_doc, current_user_can('unfiltered_html'), $prev['settings']['custom_css'] ?? '');

        wp_send_json_success([
            'html' => LX_PB_Renderer::render_blocks_html($doc['blocks'], true, $page_id),
        ]);
    }

    public static function ajax_save_draft()
    {
        $page_id = self::authorize_ajax(true);
        $raw_doc = self::read_json_post_field('document');
        if (!$raw_doc) {
            wp_send_json_error(['message' => __('Dữ liệu bản nháp không hợp lệ.', 'lx-landing')], 400);
        }

        $doc        = LX_PB_Storage::save_draft($page_id, $raw_doc, current_user_can('unfiltered_html'));
        $validation = LX_PB_Storage::validate_document($doc);

        wp_send_json_success([
            'document'   => $doc,
            'has_draft'  => LX_PB_Storage::has_unpublished_changes($page_id),
            'validation' => $validation,
            'saved_at'   => $doc['updated_at'],
            'message'    => __('Đã lưu nháp an toàn.', 'lx-landing'),
        ]);
    }

    public static function ajax_publish()
    {
        $page_id = self::authorize_ajax(true);
        $raw_doc = self::read_json_post_field('document');
        if (!$raw_doc) {
            wp_send_json_error(['message' => __('Dữ liệu xuất bản không hợp lệ.', 'lx-landing')], 400);
        }

        $result = LX_PB_Storage::publish($page_id, $raw_doc, current_user_can('unfiltered_html'));
        if (empty($result['ok'])) {
            wp_send_json_error([
                'message'    => __('Chưa thể xuất bản vì có trường chưa đúng quy tắc nhập liệu.', 'lx-landing'),
                'validation' => $result['errors'] ?? [],
            ], 422);
        }

        // Đồng bộ trạng thái WP Page sang 'publish' nếu trang đang ở draft/pending và user có quyền
        $post_status = (string) get_post_status($page_id);
        $message     = __('Đã xuất bản thành công ra trang thật!', 'lx-landing');
        if (in_array($post_status, ['draft', 'pending'], true)) {
            if (current_user_can('publish_pages')) {
                wp_update_post([
                    'ID'          => $page_id,
                    'post_status' => 'publish',
                ]);
                $post_status = (string) get_post_status($page_id);
            } else {
                $message = __('Đã lưu bản xuất bản Builder. Trang WP đang ở trạng thái Nháp — nhờ quản trị viên duyệt đăng trang.', 'lx-landing');
            }
        }

        wp_send_json_success([
            'document'    => $result['doc'],
            'enabled'     => true,
            'has_draft'   => false,
            'post_status' => $post_status,
            'view_url'    => get_permalink($page_id),
            'revisions'   => $result['revisions'] ?? [],
            'validation'  => [],
            'saved_at'    => $result['doc']['updated_at'],
            'message'     => $message,
        ]);
    }

    public static function ajax_restore_revision()
    {
        $page_id = self::authorize_ajax(true);
        $rev_id  = isset($_POST['revision_id']) ? sanitize_text_field(wp_unslash((string) $_POST['revision_id'])) : '';
        if ($rev_id === '') {
            wp_send_json_error(['message' => __('Thiếu mã phiên bản.', 'lx-landing')], 400);
        }

        $doc = LX_PB_Storage::restore_revision_to_draft($page_id, $rev_id);
        if (!$doc) {
            wp_send_json_error(['message' => __('Không tìm thấy phiên bản cần khôi phục.', 'lx-landing')], 404);
        }

        wp_send_json_success([
            'document'   => $doc,
            'html'       => LX_PB_Renderer::render_blocks_html($doc['blocks'], true, $page_id),
            'has_draft'  => LX_PB_Storage::has_unpublished_changes($page_id),
            'validation' => LX_PB_Storage::validate_document($doc),
            'message'    => __('Đã khôi phục phiên bản về bản Nháp. Kiểm tra lại rồi bấm Xuất bản.', 'lx-landing'),
        ]);
    }

    public static function ajax_import_json()
    {
        $page_id = self::authorize_ajax(true);
        $raw_json = isset($_POST['json']) ? wp_unslash((string) $_POST['json']) : '';

        $parsed = LX_PB_Storage::parse_import_json($raw_json, current_user_can('unfiltered_html'));
        if (empty($parsed['ok'])) {
            wp_send_json_error(['message' => $parsed['error'] ?? __('Import thất bại.', 'lx-landing')], 400);
        }

        $doc = LX_PB_Storage::save_draft($page_id, $parsed['doc'], current_user_can('unfiltered_html'));

        wp_send_json_success([
            'document'   => $doc,
            'html'       => LX_PB_Renderer::render_blocks_html($doc['blocks'], true, $page_id),
            'skipped'    => $parsed['skipped'] ?? [],
            'has_draft'  => LX_PB_Storage::has_unpublished_changes($page_id),
            'validation' => LX_PB_Storage::validate_document($doc),
            'message'    => __('Đã nhập JSON vào bản Nháp.', 'lx-landing'),
        ]);
    }

    public static function ajax_export_json()
    {
        $page_id = self::authorize_ajax(true);
        wp_send_json_success([
            'payload'  => LX_PB_Storage::build_export_payload($page_id),
            'filename' => 'lx-builder-page-' . $page_id . '-' . gmdate('Ymd') . '.json',
        ]);
    }

    public static function ajax_toggle_enabled()
    {
        $page_id = self::authorize_ajax(true);
        $enabled = !empty($_POST['enabled']) && $_POST['enabled'] !== '0';
        LX_PB_Storage::set_enabled($page_id, $enabled);
        wp_send_json_success(['enabled' => $enabled]);
    }

    public static function ajax_save_global_settings()
    {
        if (!check_ajax_referer(self::NONCE_ACTION, 'nonce', false)) {
            wp_send_json_error(['message' => __('Phiên làm việc đã hết hạn. Vui lòng tải lại trang.', 'lx-landing')], 403);
        }
        if (!is_user_logged_in() || !current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Chỉ Quản trị viên mới có quyền lưu cài đặt chung.', 'lx-landing')], 403);
        }
        $raw = self::read_json_post_field('settings');
        if (!$raw) {
            wp_send_json_error(['message' => __('Dữ liệu cài đặt chung không hợp lệ.', 'lx-landing')], 400);
        }

        $saved = LX_PB_Storage::save_global_settings($raw, current_user_can('unfiltered_html'));
        wp_send_json_success([
            'settings' => $saved,
            'message'  => __('Đã lưu cài đặt chung cho toàn bộ LX Page Builder!', 'lx-landing'),
        ]);
    }

    public static function ajax_save_hf_settings()
    {
        if (!check_ajax_referer(self::NONCE_ACTION, 'nonce', false)) {
            wp_send_json_error(['message' => __('Phiên làm việc đã hết hạn. Vui lòng tải lại trang.', 'lx-landing')], 403);
        }
        if (!is_user_logged_in() || !current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Chỉ Quản trị viên mới có quyền lưu cấu hình Header & Footer.', 'lx-landing')], 403);
        }
        if (!class_exists('LX_PB_Header_Footer')) {
            wp_send_json_error(['message' => __('Module Header & Footer chưa sẵn sàng.', 'lx-landing')], 500);
        }
        $raw = self::read_json_post_field('settings');
        if (!$raw) {
            wp_send_json_error(['message' => __('Dữ liệu Header & Footer không hợp lệ.', 'lx-landing')], 400);
        }

        // Giữ nguyên các field phụ không có trên form rút gọn (chi nhánh, ngân hàng/VietQR, phone phụ, linkedin/messenger/threads)
        $current = LX_PB_Header_Footer::get_settings();
        $merged  = array_merge($current, $raw);
        $saved   = LX_PB_Header_Footer::save_settings($merged);

        wp_send_json_success([
            'settings' => $saved,
            'message'  => __('Đã lưu cấu hình Header & Footer thành công!', 'lx-landing'),
        ]);
    }
}
