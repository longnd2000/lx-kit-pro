<?php
/**
 * LX Woo Admin Orders Command Center
 *
 * Làm mới toàn diện trang danh sách đơn hàng (admin.php?page=wc-orders):
 * - Khu vực Báo cáo & Phân tích doanh thu trực quan (KPI cards, biểu đồ SVG theo ngày, top sản phẩm, thanh toán).
 * - Nâng cấp cột hiển thị bảng đơn hàng (Sản phẩm, SĐT gọi/Zalo/Copy, Đổi trạng thái nhanh 1 chạm, Nguồn đơn, VAT).
 * - Bộ lọc nâng cao (Khoảng ngày, Phương thức thanh toán, Đơn có VAT/Ghi chú/CF7) + Xuất CSV chuẩn Excel.
 * - Drawer "Xem chi tiết nhanh" đa năng bên phải (Tổng quan, Sản phẩm & Tồn kho, Ghi chú, Lịch sử khách hàng, Nhật ký).
 *
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Admin_Orders_Dashboard
{
    /**
     * Singleton instance.
     *
     * @var LX_Admin_Orders_Dashboard|null
     */
    private static $instance = null;

    /**
     * Per-request cache for customer order counts.
     *
     * @var array
     */
    private static $customer_count_cache = array();

    /**
     * Get singleton instance.
     *
     * @return LX_Admin_Orders_Dashboard
     */
    public static function get_instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor: register admin hooks & AJAX handlers.
     */
    public function __construct()
    {
        if (!is_admin()) {
            return;
        }

        // Assets & Report UI Mount
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('admin_menu', array($this, 'register_smart_orders_menu'), 100);
        add_filter('custom_menu_order', '__return_true', PHP_INT_MAX - 1);
        add_filter('menu_order', array($this, 'position_smart_orders_menu'), PHP_INT_MAX - 1);
        add_action('admin_head', array($this, 'render_sidebar_menu_highlight_css'), 102);
        add_action('admin_footer', array($this, 'render_dashboard_and_drawer'));
        add_action('admin_footer', array($this, 'render_edit_back_button'));
        add_action('current_screen', array($this, 'maybe_mark_edit_order_seen'));
        add_action('wp_ajax_lx_print_order', array($this, 'maybe_mark_print_order_seen'), 1);
        add_filter('handle_bulk_actions-woocommerce_page_wc-orders', array($this, 'mark_bulk_orders_seen'), 5, 3);
        add_filter('handle_bulk_actions-edit-shop_order', array($this, 'mark_bulk_orders_seen'), 5, 3);

        // HPOS ListTable Columns & Default Hidden Columns
        add_filter('woocommerce_shop_order_list_table_columns', array($this, 'customize_columns'), 999);
        add_filter('manage_woocommerce_page_wc-orders_columns', array($this, 'customize_columns'), 999);
        add_filter('manage_edit-shop_order_columns', array($this, 'customize_columns'), 999);
        add_filter('woocommerce_shop_order_list_table_sortable_columns', array($this, 'customize_sortable_columns'), 999);
        add_filter('manage_woocommerce_page_wc-orders_sortable_columns', array($this, 'customize_sortable_columns'), 999);
        add_filter('manage_edit-shop_order_sortable_columns', array($this, 'customize_sortable_columns'), 999);
        add_filter('default_hidden_columns', array($this, 'customize_default_hidden_columns'), 999, 2);

        // Render Custom Columns & Enhance Built-in Order Number / Status / Date Columns
        add_action('woocommerce_shop_order_list_table_custom_column', array($this, 'render_custom_column'), 10, 2);
        add_action('manage_shop_order_posts_custom_column', array($this, 'render_legacy_custom_column'), 10, 2);
        add_filter('woocommerce_admin_order_date_format', array($this, 'format_order_date_vn'));

        // Extra Table Filters & Query Modifications
        add_action('woocommerce_order_list_table_restrict_manage_orders', array($this, 'render_extra_filters'), 20, 2);
        add_action('restrict_manage_posts', array($this, 'render_legacy_extra_filters'), 20);
        add_filter('woocommerce_order_list_table_prepare_items_query_args', array($this, 'apply_hpos_query_filters'), 20);
        add_filter('woocommerce_orders_table_query_clauses', array($this, 'apply_hpos_query_clauses'), 20, 3);

        // AJAX Endpoints
        add_action('wp_ajax_lx_orders_report_data', array($this, 'ajax_report_data'));
        add_action('wp_ajax_lx_orders_quick_detail', array($this, 'ajax_quick_detail'));
        add_action('wp_ajax_lx_orders_quick_status', array($this, 'ajax_quick_status'));
        add_action('wp_ajax_lx_orders_quick_update_info', array($this, 'ajax_quick_update_info'));
        add_action('wp_ajax_lx_orders_toggle_paid', array($this, 'ajax_toggle_paid'));
        add_action('wp_ajax_lx_orders_search_customers', array($this, 'ajax_search_customers'));
        add_action('wp_ajax_lx_orders_add_note', array($this, 'ajax_add_note'));
        add_action('wp_ajax_lx_orders_assign_staff', array($this, 'ajax_assign_staff'));
        add_action('wp_ajax_lx_orders_add_care_log', array($this, 'ajax_add_care_log'));
        add_action('wp_ajax_lx_orders_export_csv', array($this, 'ajax_export_csv'));
        add_action('wp_ajax_lx_orders_live_check', array($this, 'ajax_live_check'));
        add_action('wp_ajax_lx_orders_mark_seen', array($this, 'ajax_mark_seen'));
    }

    /**
     * Check whether Smart Order statistics & report bar is enabled (follows master Smart Order toggle).
     *
     * @return bool
     */
    private function is_stats_enabled()
    {
        return filter_var(get_option('options_lx_woo_smart_order_enable', 1), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Check whether Smart Order live polling is enabled (follows master Smart Order toggle).
     *
     * @return bool
     */
    private function is_live_enabled()
    {
        return filter_var(get_option('options_lx_woo_smart_order_enable', 1), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Format order date column in Vietnamese standard dd/mm/YYYY.
     *
     * @param string $format Default format.
     * @return string
     */
    public function format_order_date_vn($format)
    {
        return 'd/m/Y';
    }

    /**
     * Safe HTML escape helper (UTF-8).
     *
     * @param mixed $value Input string.
     * @return string
     */
    public static function esc($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Check if current admin screen is the Orders List screen (HPOS or legacy CPT).
     *
     * @return bool
     */
    private function is_orders_list_screen()
    {
        global $pagenow;

        $page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
        $action = isset($_GET['action']) ? sanitize_text_field(wp_unslash($_GET['action'])) : '';

        // HPOS orders list: admin.php?page=wc-orders (and not edit/new)
        if ($pagenow === 'admin.php' && $page === 'wc-orders' && !in_array($action, array('edit', 'new'), true)) {
            return true;
        }

        // Legacy CPT orders list: edit.php?post_type=shop_order
        $post_type = isset($_GET['post_type']) ? sanitize_text_field(wp_unslash($_GET['post_type'])) : '';
        if ($pagenow === 'edit.php' && $post_type === 'shop_order') {
            return true;
        }

        return false;
    }

    /**
     * Check if current admin screen is the Order Edit / New screen (HPOS or legacy CPT).
     *
     * @return bool
     */
    private function is_orders_edit_screen()
    {
        global $pagenow;

        $page   = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
        $action = isset($_GET['action']) ? sanitize_text_field(wp_unslash($_GET['action'])) : '';

        if ($pagenow === 'admin.php' && $page === 'wc-orders' && in_array($action, array('edit', 'new'), true)) {
            return true;
        }

        if ($pagenow === 'post.php' && $action === 'edit') {
            $post_id = isset($_GET['post']) ? absint($_GET['post']) : 0;
            if ($post_id && get_post_type($post_id) === 'shop_order') {
                return true;
            }
        }

        if ($pagenow === 'post-new.php') {
            $post_type = isset($_GET['post_type']) ? sanitize_text_field(wp_unslash($_GET['post_type'])) : '';
            if ($post_type === 'shop_order') {
                return true;
            }
        }

        return false;
    }

    /**
     * Render "Back to Orders List" button on Order Edit / New screen.
     */
    public function render_edit_back_button()
    {
        if (!$this->is_orders_edit_screen() || !current_user_can('edit_shop_orders')) {
            return;
        }

        $back_url = $this->is_hpos_enabled()
            ? admin_url('admin.php?page=wc-orders')
            : admin_url('edit.php?post_type=shop_order');

        $referer = wp_get_referer();
        if ($referer && (strpos($referer, 'page=wc-orders') !== false || strpos($referer, 'post_type=shop_order') !== false) && strpos($referer, 'action=edit') === false && strpos($referer, 'action=new') === false) {
            $back_url = $referer;
        }
        ?>
        <style id="lx-ord-edit-back-css">
            .lx-ord-edit-back-btn {
                display: inline-flex;
                align-items: center;
                gap: 4px;
                margin-left: 8px;
                padding: 5px 12px;
                border: 1px solid #cbd5e1;
                border-radius: 6px;
                background: #ffffff;
                color: #0f2b48;
                font-size: 12.5px;
                font-weight: 600;
                line-height: 1.4;
                text-decoration: none;
                vertical-align: middle;
                position: relative;
                top: -3px;
                transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
            }
            .lx-ord-edit-back-btn:hover {
                background: #f1f5f9;
                border-color: #94a3b8;
                color: #1D3F78;
            }
            .lx-ord-edit-back-btn .dashicons {
                font-size: 15px;
                width: 15px;
                height: 15px;
                line-height: 15px;
                margin: 0;
            }
        </style>
        <a href="<?php echo self::esc($back_url); ?>" id="lx-ord-edit-back-btn" class="lx-ord-edit-back-btn">
            <span class="dashicons dashicons-arrow-left-alt2"></span>
            <span><?php echo self::esc(__('Quay lại danh sách đơn hàng', 'lx-landing')); ?></span>
        </a>
        <script>
        (function() {
            var btn = document.getElementById('lx-ord-edit-back-btn');
            var wrap = document.querySelector('#wpbody-content > .wrap');
            if (!btn || !wrap) {
                return;
            }
            var anchor = wrap.querySelector(':scope > a.page-title-action') || wrap.querySelector(':scope > h1.wp-heading-inline');
            if (anchor && anchor.parentNode) {
                anchor.parentNode.insertBefore(btn, anchor.nextSibling);
            }
        })();
        </script>
        <?php
    }

    /**
     * Enqueue admin CSS & JS only on Orders list screen.
     */
    public function enqueue_assets()
    {
        if (!$this->is_orders_list_screen() || !current_user_can('edit_shop_orders')) {
            return;
        }

        $css_path = LX_KIT_PRO_PATH . 'assets/css/admin-orders.css';
        $js_path  = LX_KIT_PRO_PATH . 'assets/js/admin/admin-orders.js';

        $css_ver = file_exists($css_path) ? (string) filemtime($css_path) : '1.0.0';
        $js_ver  = file_exists($js_path) ? (string) filemtime($js_path) : '1.0.0';

        if (file_exists($css_path)) {
            wp_enqueue_style('lx-admin-orders-font', 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap', array(), null);
            wp_enqueue_style('lx-admin-orders', LX_KIT_PRO_URL . 'assets/css/admin-orders.css', array('lx-admin-orders-font'), $css_ver);
        }

        if (file_exists($js_path)) {
            wp_enqueue_script('lx-admin-orders', LX_KIT_PRO_URL . 'assets/js/admin/admin-orders.js', array('jquery', 'selectWoo'), $js_ver, true);

            $status_list = array();
            $group_order = array('general' => 0, 'shipping' => 1, 'payment' => 2);
            foreach (wc_get_order_statuses() as $slug => $label) {
                $clean_slug = strpos($slug, 'wc-') === 0 ? substr($slug, 3) : $slug;
                $group      = $this->classify_order_status_group($clean_slug);
                $status_list[] = array(
                    'slug'  => $clean_slug,
                    'label' => $label,
                    'group' => $group,
                    'order' => isset($group_order[$group]) ? $group_order[$group] : 0,
                );
            }
            usort($status_list, function ($a, $b) {
                return ($a['order'] <=> $b['order']);
            });

            $snapshot = $this->get_latest_order_snapshot_meta();

            wp_localize_script('lx-admin-orders', 'lxOrdersConfig', array(
                'ajaxUrl'           => admin_url('admin-ajax.php'),
                'nonce'             => wp_create_nonce('lx_orders_dashboard_nonce'),
                'statuses'          => $status_list,
                'hasInvoice'        => function_exists('lx_is_order_invoice_enabled') ? lx_is_order_invoice_enabled() : false,
                'currency'          => html_entity_decode(wp_strip_all_tags(get_woocommerce_currency_symbol()), ENT_QUOTES, 'UTF-8'),
                'searchHint'        => __('Tìm theo mã đơn, tên khách, SĐT, email, sản phẩm...', 'lx-landing'),
                'liveCheckInterval' => 10000,
                'statsEnabled'      => $this->is_stats_enabled(),
                'liveEnabled'       => $this->is_live_enabled(),
                'initialSnapshot'   => $snapshot,
                'unreadCount'       => function_exists('lx_get_orders_unread_count') ? lx_get_orders_unread_count() : 0,
                'criticalStatuses'  => array('cancelled', 'failed', 'refunded', 'grab-failed', 'pay-failed', 'pay-cancelled', 'pay-refunded', 'pay-expired'),
                'exportBase'        => add_query_arg(array(
                    'action'   => 'lx_orders_export_csv',
                    'security' => wp_create_nonce('lx_orders_dashboard_nonce'),
                ), admin_url('admin-ajax.php')),
                'i18n'              => array(
                    'loading'         => __('Đang tải dữ liệu đơn hàng, vui lòng chờ giây lát...', 'lx-landing'),
                    'errorGeneric'    => __('Rất tiếc, đã xảy ra lỗi khi xử lý yêu cầu. Vui lòng kiểm tra lại và thử lại.', 'lx-landing'),
                    'statusUpdated'   => __('Đã cập nhật trạng thái đơn hàng thành công.', 'lx-landing'),
                    'noteAdded'       => __('Đã lưu ghi chú vào đơn hàng.', 'lx-landing'),
                    'copied'          => __('Đã sao chép thông tin đơn hàng vào bộ nhớ tạm.', 'lx-landing'),
                    'emptyNote'       => __('Vui lòng nhập nội dung ghi chú trước khi lưu.', 'lx-landing'),
                    'noOrders'        => __('Hiện không có đơn hàng nào trong khoảng thời gian đã chọn.', 'lx-landing'),
                    'liveActive'      => __('Live 10s', 'lx-landing'),
                    'livePaused'      => __('Tạm dừng', 'lx-landing'),
                    'refreshed'       => __('Đã làm mới bảng đơn hàng và số liệu báo cáo.', 'lx-landing'),
                    'newOrderSingular'=> __('Có đơn hàng mới vừa về', 'lx-landing'),
                    'newOrdersMulti'  => __('Có đơn hàng mới vừa về', 'lx-landing'),
                ),
            ));
        }
    }

    /**
     * Customize order list table columns.
     *
     * @param array $columns Existing columns.
     * @return array
     */
    public function customize_columns($columns)
    {
        $new_columns = array();

        if (isset($columns['cb'])) {
            $new_columns['cb'] = $columns['cb'];
        }

        $new_columns['lx_order_number']  = __('Đơn hàng', 'lx-landing');
        $new_columns['lx_customer']      = __('Khách & Giao nhận', 'lx-landing');
        $new_columns['order_status']     = __('Trạng thái', 'lx-landing');
        $new_columns['lx_order_summary'] = __('Sản phẩm & Tổng tiền', 'lx-landing');

        // Preserve any 3rd-party columns before actions, except replaced/redundant ones.
        $skip = array('cb', 'order_number', 'lx_order_number', 'order_date', 'order_status', 'order_total', 'wc_actions', 'lx_actions', 'lx_order_items', 'lx_order_summary', 'billing_address', 'shipping_address');
        foreach ($columns as $key => $label) {
            if (!in_array($key, $skip, true) && !isset($new_columns[$key])) {
                $new_columns[$key] = $label;
            }
        }

        // Always place Quick Actions as the last visible column
        $new_columns['lx_actions'] = __('Thao tác', 'lx-landing');

        // Keep hidden-by-default WC columns available in Screen Options.
        if (isset($columns['billing_address'])) {
            $new_columns['billing_address'] = $columns['billing_address'];
        }
        if (isset($columns['shipping_address'])) {
            $new_columns['shipping_address'] = $columns['shipping_address'];
        }

        return $new_columns;
    }

    /**
     * Unhide action column by default and hide redundant raw address / origin columns.
     *
     * @param array     $hidden Hidden column IDs.
     * @param WP_Screen $screen Current screen object.
     * @return array
     */
    public function customize_default_hidden_columns($hidden, $screen)
    {
        if (!$screen || !isset($screen->id)) {
            return $hidden;
        }

        $target_screens = array('woocommerce_page_wc-orders', 'edit-shop_order');
        if (function_exists('wc_get_page_screen_id')) {
            $target_screens[] = wc_get_page_screen_id('shop-order');
        }

        if (!in_array($screen->id, $target_screens, true)) {
            return $hidden;
        }

        $hidden = array_diff($hidden, array('wc_actions', 'lx_actions', 'lx_customer', 'lx_order_summary', 'lx_order_number'));
        foreach (array('billing_address', 'shipping_address', 'origin') as $redundant) {
            if (!in_array($redundant, $hidden, true)) {
                $hidden[] = $redundant;
            }
        }

        return array_values($hidden);
    }

    /**
     * Lấy slug menu Đơn hàng (HPOS hoặc CPT cổ điển).
     *
     * @return string
     */
    private function get_orders_menu_slug()
    {
        if (
            class_exists('Automattic\\WooCommerce\\Utilities\\OrderUtil')
            && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
        ) {
            return 'admin.php?page=wc-orders';
        }
        return 'edit.php?post_type=shop_order';
    }

    /**
     * Đăng ký menu cấp 1 "Đơn hàng" dưới "Sản phẩm" khi Smart Order đang bật.
     */
    public function register_smart_orders_menu()
    {
        if (!class_exists('WooCommerce') || !current_user_can('edit_shop_orders')) {
            return;
        }

        global $menu;
        $orders_slug = $this->get_orders_menu_slug();

        if (is_array($menu)) {
            foreach ($menu as $k => $item) {
                if (isset($item[2]) && in_array($item[2], array($orders_slug, 'wc-orders', 'admin.php?page=wc-orders', 'edit.php?post_type=shop_order'), true)) {
                    if (isset($menu[$k][4])) {
                        if (strpos($menu[$k][4], 'lx-smart-order-menu') === false) {
                            $menu[$k][4] .= ' lx-smart-order-menu';
                        }
                    } else {
                        $menu[$k][4] = 'lx-smart-order-menu';
                    }
                    return;
                }
            }
        }

        add_menu_page(
            __('Đơn hàng', 'lx-landing'),
            __('Đơn hàng', 'lx-landing'),
            'edit_shop_orders',
            $orders_slug,
            '',
            'dashicons-clipboard',
            '55.56'
        );

        if (is_array($menu)) {
            foreach ($menu as $k => $item) {
                if (isset($item[2]) && $item[2] === $orders_slug) {
                    $menu[$k][4] = trim((isset($menu[$k][4]) ? $menu[$k][4] : '') . ' lx-smart-order-menu');
                    break;
                }
            }
        }
    }

    /**
     * Đặt menu "Đơn hàng" lên nhóm đầu dưới "Sản phẩm" / "Thống kê" / "LX Kit Pro".
     *
     * @param array $menu_order Thứ tự menu hiện tại.
     * @return array
     */
    public function position_smart_orders_menu($menu_order)
    {
        if (!is_array($menu_order)) {
            return $menu_order;
        }

        $orders_slug = $this->get_orders_menu_slug();
        $candidates  = array_unique(array($orders_slug, 'admin.php?page=wc-orders', 'wc-orders', 'edit.php?post_type=shop_order'));
        $found_slug  = '';
        foreach ($candidates as $cand) {
            if (in_array($cand, $menu_order, true)) {
                $found_slug = $cand;
                break;
            }
        }

        if ($found_slug === '') {
            return $menu_order;
        }

        $menu_order = array_values(array_diff($menu_order, array($found_slug)));
        foreach (array('edit.php?post_type=product', 'lx-store-dashboard', 'lx-kit-pro', 'index.php') as $anchor) {
            $indices = array_keys($menu_order, $anchor, true);
            if (!empty($indices)) {
                $anchor_idx = end($indices);
                array_splice($menu_order, $anchor_idx + 1, 0, array($found_slug));
                return $menu_order;
            }
        }

        $menu_order[] = $found_slug;
        return $menu_order;
    }

    /**
     * CSS làm nổi bật menu "Đơn hàng" trong sidebar WP Admin khi Smart Order đang bật.
     */
    public function render_sidebar_menu_highlight_css()
    {
        if (!current_user_can('edit_shop_orders')) {
            return;
        }
        ?>
        <style id="lx-smart-order-menu-highlight">
            #adminmenu li.lx-smart-order-menu {
                margin: 4px 8px !important;
                border-radius: 9px !important;
                border-left: 4px solid #fda4af !important;
                background: linear-gradient(135deg, #be123c 0%, #e11d48 55%, #ea580c 100%) !important;
                box-shadow: 0 3px 12px rgba(225, 29, 72, 0.34), inset 0 0 0 1px rgba(254, 205, 211, 0.42) !important;
                transition: box-shadow 0.2s ease, filter 0.2s ease;
            }
            #adminmenu li.lx-smart-order-menu > a.menu-top,
            #adminmenu li.lx-smart-order-menu > a.menu-top:hover,
            #adminmenu li.lx-smart-order-menu > a.menu-top:focus {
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
            ul#adminmenu li.lx-smart-order-menu > a.wp-has-current-submenu::after,
            ul#adminmenu li.lx-smart-order-menu > a.current::after {
                display: none !important;
            }
            #adminmenu li.lx-smart-order-menu .wp-menu-image {
                float: none !important;
                width: 22px !important;
                height: 22px !important;
                margin: 0 !important;
                display: inline-flex !important;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
            }
            #adminmenu li.lx-smart-order-menu .wp-menu-image::before {
                color: #fecdd3 !important;
                padding: 0 !important;
                width: 18px !important;
                height: 18px !important;
                font-size: 18px !important;
                line-height: 18px !important;
            }
            #adminmenu li.lx-smart-order-menu .wp-menu-name {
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
            #adminmenu li.lx-smart-order-menu .wp-menu-name::after {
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
            #adminmenu li.lx-smart-order-menu:hover,
            #adminmenu li.lx-smart-order-menu.opensub,
            #adminmenu li.lx-smart-order-menu.wp-has-current-submenu,
            #adminmenu li.lx-smart-order-menu.current,
            body.woocommerce_page_wc-orders #adminmenu li.lx-smart-order-menu,
            body.post-type-shop_order #adminmenu li.lx-smart-order-menu {
                background: linear-gradient(135deg, #e11d48 0%, #f97316 100%) !important;
                border-left-color: #ffffff !important;
                box-shadow: 0 5px 16px rgba(249, 115, 22, 0.42), inset 0 0 0 1px rgba(255, 255, 255, 0.55) !important;
            }
            #adminmenu li.lx-smart-order-menu:hover .wp-menu-image::before,
            #adminmenu li.lx-smart-order-menu.opensub .wp-menu-image::before,
            #adminmenu li.lx-smart-order-menu.wp-has-current-submenu .wp-menu-image::before,
            #adminmenu li.lx-smart-order-menu.current .wp-menu-image::before,
            body.woocommerce_page_wc-orders #adminmenu li.lx-smart-order-menu .wp-menu-image::before,
            body.post-type-shop_order #adminmenu li.lx-smart-order-menu .wp-menu-image::before {
                color: #ffffff !important;
            }
            body.folded #adminmenu li.lx-smart-order-menu {
                margin: 4px 0 !important;
                border-radius: 0 !important;
            }
            body.folded #adminmenu li.lx-smart-order-menu > a.menu-top {
                justify-content: center;
                padding: 8px 0 !important;
            }
            body.folded #adminmenu li.lx-smart-order-menu .wp-menu-name,
            body.folded #adminmenu li.lx-smart-order-menu .wp-menu-name::after {
                display: none !important;
            }
        </style>
        <?php
    }

    /**
     * Legacy CPT column hook wrapper.
     *
     * @param string $column_name Column key.
     * @param int    $post_id     Order post ID.
     */
    public function render_legacy_custom_column($column_name, $post_id)
    {
        $order = wc_get_order($post_id);
        if ($order) {
            $this->render_custom_column($column_name, $order);
        }
    }

    /**
     * Render custom columns on HPOS/Legacy Orders table.
     *
     * @param string   $column_name Column key.
     * @param WC_Order $order       Order instance.
     */
    public function render_custom_column($column_name, $order)
    {
        if (!$order || !($order instanceof WC_Order)) {
            return;
        }

        switch ($column_name) {
            case 'lx_order_number':
                $this->render_order_number_column($order);
                break;

            case 'lx_customer':
                $this->render_customer_contact_column($order);
                break;

            case 'lx_order_summary':
                $this->render_order_summary_column($order);
                break;

            case 'lx_actions':
                $this->render_actions_column($order);
                break;
        }
    }

    /**
     * Keep Order Number column sortable by ID even without native edit link.
     *
     * @param array $columns Sortable columns.
     * @return array
     */
    public function customize_sortable_columns($columns)
    {
        if (!is_array($columns)) {
            $columns = array();
        }
        $columns['lx_order_number'] = 'ID';
        return $columns;
    }

    /**
     * Render plain non-clickable Order Number + Customer Name cell (prevents accidental row click navigation).
     *
     * @param WC_Order $order Order object.
     */
    private function render_order_number_column(WC_Order $order)
    {
        $buyer = trim((string) $order->get_formatted_billing_full_name());
        if ($buyer === '' && $order->get_billing_company()) {
            $buyer = trim((string) $order->get_billing_company());
        }
        if ($buyer === '' && $order->get_customer_id()) {
            $user = get_user_by('id', $order->get_customer_id());
            if ($user) {
                $buyer = (string) $user->display_name;
            }
        }
        $buyer     = apply_filters('woocommerce_admin_order_buyer_name', $buyer, $order);
        $is_unseen = function_exists('lx_is_order_unseen') && lx_is_order_unseen($order);
        $is_cf7    = ($order->get_created_via() === 'contact_form_7');
        $is_quote  = ($order->get_created_via() === 'quote_form' || $order->get_meta('_lx_is_quote_order') === 'yes');
        $is_wallet = ($order->get_created_via() === 'my_account_wallet' || $order->get_meta('_is_wallet_deposit') === 'yes' || $order->get_meta('_is_wallet_withdrawal') === 'yes');
        $cust_cnt  = $this->get_customer_orders_count(
            (int) $order->get_customer_id(),
            trim((string) $order->get_billing_email()),
            trim((string) $order->get_billing_phone())
        );

        $dt        = $order->get_date_created();
        $time_str  = '';
        $date_str  = '';
        $rel_str   = '';
        if ($dt) {
            $tz       = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
            $local_dt = clone $dt;
            $local_dt->setTimezone($tz);
            $date_str = $local_dt->format('d/m/Y');
            $time_str = $local_dt->format('H:i');
            $diff_sec = max(0, time() - $dt->getTimestamp());
            if ($diff_sec < 3600) {
                $rel_str = max(1, (int) floor($diff_sec / 60)) . ' phút trước';
            } elseif ($diff_sec < 86400) {
                $rel_str = (int) floor($diff_sec / 3600) . ' giờ trước';
            } elseif ($diff_sec < 86400 * 30) {
                $rel_str = (int) floor($diff_sec / 86400) . ' ngày trước';
            }
        }

        $source_label = '';
        if ($is_quote) {
            $source_label = __('Báo giá', 'lx-landing');
        } elseif ($is_cf7) {
            $source_label = __('Form CF7', 'lx-landing');
        } elseif ($is_wallet) {
            $source_label = __('Ví điện tử', 'lx-landing');
        } elseif ($order->get_created_via() === 'checkout') {
            $source_label = __('Website', 'lx-landing');
        } elseif ($order->get_created_via() === 'admin') {
            $source_label = __('Tạo tay', 'lx-landing');
        }
        ?>
        <div class="lx-ord-number-cell no-link<?php echo $is_unseen ? ' is-unseen' : ''; ?>" data-order-id="<?php echo self::esc($order->get_id()); ?>" data-unseen="<?php echo $is_unseen ? '1' : '0'; ?>">
            <div class="lx-jp-order-top">
                <span class="lx-jp-order-id">#<?php echo self::esc($order->get_order_number()); ?></span>
                <?php if ($is_unseen) : ?>
                    <span class="lx-ord-unseen-badge" title="<?php echo self::esc(__('Đơn hàng mới chưa xem', 'lx-landing')); ?>">
                        <span class="lx-ord-unseen-dot"></span><?php echo self::esc(__('Mới', 'lx-landing')); ?>
                    </span>
                <?php endif; ?>
                <?php if ($source_label !== '' && $order->get_created_via() !== 'checkout') : ?>
                    <span class="lx-jp-src-tag<?php echo $is_cf7 ? ' is-cf7' : ($is_quote ? ' is-quote' : ''); ?>"><?php echo self::esc($source_label); ?></span>
                <?php endif; ?>
            </div>

            <div class="lx-jp-order-buyer<?php echo $buyer === '' ? ' lx-ord-muted' : ''; ?>">
                <span><?php echo self::esc($buyer !== '' ? $buyer : __('Khách vãng lai', 'lx-landing')); ?></span>
                <?php if ($cust_cnt >= 2) : ?>
                    <span class="lx-jp-repeat-inline" title="<?php echo self::esc(sprintf(__('Khách quen đã đặt %d đơn hàng', 'lx-landing'), $cust_cnt)); ?>">&middot; <?php echo self::esc(sprintf(__('%d đơn', 'lx-landing'), $cust_cnt)); ?></span>
                <?php endif; ?>
            </div>

            <?php if ($date_str !== '') : ?>
                <div class="lx-jp-order-time" title="<?php echo self::esc($rel_str); ?>">
                    <span><?php echo self::esc($date_str . ' · ' . $time_str); ?></span>
                </div>
            <?php endif; ?>

            <?php
            $assigned_staff_name = trim((string) $order->get_meta('_lx_assigned_staff_name'));
            $handled_by_name     = trim((string) $order->get_meta('_lx_handled_by_name'));
            if ($assigned_staff_name !== '' || $handled_by_name !== '') :
                $staff_parts = array();
                if ($assigned_staff_name !== '') {
                    $staff_parts[] = __('NV:', 'lx-landing') . ' ' . $assigned_staff_name;
                }
                if ($handled_by_name !== '') {
                    $staff_parts[] = __('Xử lý:', 'lx-landing') . ' ' . $handled_by_name;
                }
            ?>
                <div class="lx-ord-staff-meta">
                    <span class="lx-ord-staff-inline"><?php echo self::esc(implode(' · ', $staff_parts)); ?></span>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Render Contact, Badges, Payment, Address Summary, and Customer Note column.
     *
     * @param WC_Order $order Order object.
     */
    private function render_customer_contact_column(WC_Order $order)
    {
        $order_id  = $order->get_id();
        $phone     = trim((string) $order->get_billing_phone());
        $is_cf7    = ($order->get_created_via() === 'contact_form_7');
        $is_quote  = ($order->get_created_via() === 'quote_form' || $order->get_meta('_lx_is_quote_order') === 'yes');

        $pay_title = trim((string) $order->get_payment_method_title());
        if ($pay_title === '') {
            if ($is_quote) {
                $pay_title = __('Form báo giá', 'lx-landing');
            } else {
                $pay_title = $is_cf7
                    ? __('Form CF7', 'lx-landing')
                    : __('Chưa chọn TT', 'lx-landing');
            }
        }

        // Capture native WooCommerce Order Attribution "Origin" column output
        ob_start();
        if ($this->is_hpos_enabled()) {
            $screen_id = function_exists('wc_get_page_screen_id') ? wc_get_page_screen_id('shop-order') : 'woocommerce_page_wc-orders';
            do_action('manage_' . $screen_id . '_custom_column', 'origin', $order);
        } else {
            do_action('manage_shop_order_posts_custom_column', 'origin', $order_id);
        }
        $origin_label = trim(wp_strip_all_tags(ob_get_clean()));
        $unknown_labels = array('', 'Unknown', __('Unknown', 'woocommerce'), 'Không hiểu', 'Không rõ');
        if (in_array($origin_label, $unknown_labels, true)) {
            $deposit_source = trim((string) $order->get_meta('_lx_deposit_source'));
            if ($deposit_source !== '') {
                $origin_label = $deposit_source;
            } elseif ($is_quote) {
                $origin_label = __('Form báo giá', 'lx-landing');
            } elseif ($order->get_created_via() === 'my_account_wallet' || $order->get_meta('_is_wallet_deposit') === 'yes' || $order->get_meta('_is_wallet_withdrawal') === 'yes') {
                $origin_label = __('Trang cá nhân', 'lx-landing');
            } else {
                $origin_label = 'N/A';
            }
        }

        $addr_parts = array_filter(array(
            trim((string) ($order->get_shipping_address_1() ? $order->get_shipping_address_1() : $order->get_billing_address_1())),
            trim((string) ($order->get_shipping_city() ? $order->get_shipping_city() : $order->get_billing_city())),
            trim((string) ($order->get_shipping_state() ? $order->get_shipping_state() : $order->get_billing_state())),
        ));
        $compact_address = !empty($addr_parts) ? implode(', ', $addr_parts) : '';
        $email           = trim((string) $order->get_billing_email());
        $cust_note       = trim((string) $order->get_customer_note());
        $has_vat         = function_exists('lx_get_order_invoice_meta') && (lx_get_order_invoice_meta($order, 'invoice_enable') === '1');
        $ship_method     = trim((string) $order->get_shipping_method());
        $phone_clean     = preg_replace('/[^0-9]/', '', $phone);
        ?>
        <div class="lx-ord-payship-cell lx-jp-contact-cell" data-order-id="<?php echo self::esc($order_id); ?>">
            <div class="lx-jp-info-row">
                <span class="lx-jp-row-k"><?php echo self::esc(__('Liên hệ', 'lx-landing')); ?></span>
                <div class="lx-jp-row-v">
                    <?php if ($phone !== '') : ?>
                        <a href="tel:<?php echo self::esc($phone_clean); ?>" class="lx-jp-phone-link"><?php echo self::esc($phone); ?></a>
                        <button type="button" class="lx-ord-micro-action lx-copy-text-btn" data-copy="<?php echo self::esc($phone); ?>" title="<?php echo self::esc(__('Sao chép số điện thoại', 'lx-landing')); ?>" aria-label="<?php echo self::esc(__('Sao chép SĐT', 'lx-landing')); ?>">
                            <span class="dashicons dashicons-admin-page"></span>
                        </button>
                        <?php if (strlen($phone_clean) >= 9) : ?>
                            <a href="https://zalo.me/<?php echo self::esc($phone_clean); ?>" target="_blank" rel="noopener noreferrer" class="lx-ord-zalo-link">Zalo</a>
                        <?php endif; ?>
                    <?php else : ?>
                        <span class="lx-ord-muted"><?php echo self::esc(__('Chưa có SĐT', 'lx-landing')); ?></span>
                    <?php endif; ?>
                    <?php if ($email !== '') : ?>
                        <span class="lx-jp-email" title="<?php echo self::esc($email); ?>"><?php echo self::esc($email); ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="lx-jp-info-row">
                <span class="lx-jp-row-k"><?php echo self::esc(__('Địa chỉ', 'lx-landing')); ?></span>
                <div class="lx-jp-row-v">
                    <?php if ($compact_address !== '') : ?>
                        <span class="lx-jp-addr-full" title="<?php echo self::esc($compact_address); ?>"><?php echo self::esc($compact_address); ?></span>
                    <?php else : ?>
                        <span class="lx-ord-muted"><?php echo self::esc(__('Chưa có địa chỉ', 'lx-landing')); ?></span>
                    <?php endif; ?>
                    <?php if ($ship_method !== '') : ?>
                        <span class="lx-ord-carrier-tag"><?php echo self::esc($ship_method); ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="lx-jp-info-row">
                <span class="lx-jp-row-k"><?php echo self::esc(__('Thanh toán', 'lx-landing')); ?></span>
                <div class="lx-jp-row-v lx-jp-contact-pay">
                    <span class="lx-ord-pay-method"><?php echo self::esc($pay_title); ?></span>
                    <?php
                    if (class_exists('LX_Payment_Status_Manager')) :
                        $pay_summary = class_exists('LX_Payment_Service')
                            ? LX_Payment_Service::instance()->get_order_payment_summary($order_id)
                            : null;
                        $p_type   = $pay_summary ? $pay_summary['payment_type'] : LX_Payment_Status_Manager::classify_payment_type($order->get_payment_method());
                        $p_status = $pay_summary ? $pay_summary['payment_status'] : ($order->is_paid() ? LX_Payment_Status_Manager::STATUS_PAID : LX_Payment_Status_Manager::STATUS_PENDING);
                        $p_label  = LX_Payment_Status_Manager::get_label($p_status);
                        $p_color  = LX_Payment_Status_Manager::get_badge_color($p_status);
                        $p_gw_method = ($pay_summary && !empty($pay_summary['payment_method'])) ? strtoupper((string) $pay_summary['payment_method']) : '';
                    ?>
                        <?php if ($p_type === LX_Payment_Status_Manager::TYPE_ONLINE) : ?>
                            <span class="lx-ord-pay-status-badge status-pay-<?php echo self::esc($p_status); ?>" style="--lx-pay-dot:<?php echo self::esc($p_color); ?>;" title="<?php echo self::esc(($p_gw_method ? $p_gw_method . ' · ' : '') . $p_status); ?>">
                                <?php echo self::esc($p_label); ?>
                            </span>
                        <?php elseif ($p_type === LX_Payment_Status_Manager::TYPE_COD) : ?>
                            <span class="lx-ord-pay-simple-state <?php echo $order->is_paid() ? 'is-done' : 'is-wait'; ?>">
                                <?php echo self::esc($order->is_paid() ? __('Đã thu hộ', 'lx-landing') : __('Chưa thu hộ', 'lx-landing')); ?>
                            </span>
                        <?php else : ?>
                            <span class="lx-ord-pay-simple-state <?php echo $order->is_paid() ? 'is-done' : 'is-wait'; ?>">
                                <?php echo self::esc($order->is_paid() ? __('Đã xác nhận CK', 'lx-landing') : __('Chờ xác nhận CK', 'lx-landing')); ?>
                            </span>
                        <?php endif; ?>
                    <?php else : ?>
                        <span class="lx-ord-pay-simple-state <?php echo $order->is_paid() ? 'is-done' : 'is-wait'; ?>">
                            <?php echo self::esc($order->is_paid() ? __('Đã TT', 'lx-landing') : __('Chưa TT', 'lx-landing')); ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($has_vat || $cust_note !== '') : ?>
                <div class="lx-jp-extra-flags">
                    <?php if ($has_vat) : ?>
                        <span class="lx-ord-tag lx-ord-tag-vat">VAT</span>
                    <?php endif; ?>
                    <?php if ($cust_note !== '') : ?>
                        <span class="lx-jp-note-preview" title="<?php echo self::esc($cust_note); ?>">
                            <strong><?php echo self::esc(__('Ghi chú:', 'lx-landing')); ?></strong> <?php echo self::esc($cust_note); ?>
                        </span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Render Products List, Pricing Breakdown & Order Total column (replaces old order_total).
     *
     * @param WC_Order $order Order object.
     */
    private function render_order_summary_column(WC_Order $order)
    {
        $items          = $order->get_items();
        $subtotal       = (float) $order->get_subtotal();
        $shipping_total = (float) $order->get_shipping_total();
        $discount_total = (float) $order->get_discount_total();
        $tax_total      = (float) $order->get_total_tax();
        $total          = (float) $order->get_total();
        $is_paid        = $order->is_paid();

        $product_items = array();
        $total_qty     = 0;
        foreach ($items as $item) {
            if ($item instanceof WC_Order_Item_Product) {
                $product_items[] = $item;
                $total_qty += max(1, (int) $item->get_quantity());
            }
        }
        $show_limit = 3;
        $visible_items = array_slice($product_items, 0, $show_limit);
        $extra_cnt     = max(0, count($product_items) - $show_limit);
        ?>
        <div class="lx-ord-summary-cell">
            <?php if (!empty($visible_items)) : ?>
                <div class="lx-ord-sum-items">
                    <?php foreach ($visible_items as $p_item) :
                        $p_qty   = max(1, (int) $p_item->get_quantity());
                        $p_name  = html_entity_decode((string) $p_item->get_name(), ENT_QUOTES, 'UTF-8');
                        $p_total = (float) $p_item->get_total();
                    ?>
                        <div class="lx-ord-sum-item" title="<?php echo self::esc($p_name); ?>">
                            <span class="lx-ord-sum-name"><?php echo self::esc($p_name); ?></span>
                            <span class="lx-ord-sum-calc">
                                <span class="lx-ord-sum-formula">&times;<?php echo (int) $p_qty; ?></span>
                                <span class="lx-ord-sum-line-total"><?php echo self::esc($this->format_money_plain($p_total)); ?></span>
                            </span>
                        </div>
                    <?php endforeach; ?>
                    <?php if ($extra_cnt > 0) : ?>
                        <div class="lx-jp-sum-more-row">
                            <span class="lx-jp-sum-more"><?php echo self::esc(sprintf(__('+ %d sản phẩm khác (tổng %d SP)', 'lx-landing'), $extra_cnt, $total_qty)); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            <?php else : ?>
                <?php
                $is_wallet_wd  = ($order->get_meta('_is_wallet_withdrawal') === 'yes');
                $is_wallet_dep = ($order->get_meta('_is_wallet_deposit') === 'yes');
                if ($is_wallet_wd) :
                ?>
                    <div class="lx-ord-sum-item"><span class="lx-ord-sum-name"><?php echo self::esc(__('Rút tiền từ Ví điện tử', 'lx-landing')); ?></span></div>
                <?php elseif ($is_wallet_dep) : ?>
                    <div class="lx-ord-sum-item"><span class="lx-ord-sum-name"><?php echo self::esc(__('Nạp tiền vào Ví điện tử', 'lx-landing')); ?></span></div>
                <?php else : ?>
                    <div class="lx-ord-muted"><?php echo self::esc(__('Không có sản phẩm', 'lx-landing')); ?></div>
                <?php endif; ?>
            <?php endif; ?>

            <div class="lx-ord-sum-footer">
                <?php if ($shipping_total > 0 || $discount_total > 0 || $tax_total > 0) : ?>
                    <div class="lx-ord-sum-meta">
                        <span><?php echo self::esc(__('Tạm tính:', 'lx-landing') . ' ' . $this->format_money_plain($subtotal)); ?></span>
                        <?php if ($shipping_total > 0) : ?>
                            <span>&middot; <?php echo self::esc(__('Ship:', 'lx-landing') . ' ' . $this->format_money_plain($shipping_total)); ?></span>
                        <?php endif; ?>
                        <?php if ($discount_total > 0) : ?>
                            <span class="is-discount">&middot; <?php echo self::esc(__('Giảm:', 'lx-landing') . ' -' . $this->format_money_plain($discount_total)); ?></span>
                        <?php endif; ?>
                        <?php if ($tax_total > 0) : ?>
                            <span>&middot; <?php echo self::esc(__('Thuế:', 'lx-landing') . ' ' . $this->format_money_plain($tax_total)); ?></span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <div class="lx-ord-sum-total-row">
                    <span class="lx-ord-sum-total-label">
                        <?php echo self::esc(__('Tổng cộng', 'lx-landing')); ?>
                        <?php if ($is_paid) : ?>
                            <span class="lx-ord-paid-tag"><?php echo self::esc(__('Đã TT', 'lx-landing')); ?></span>
                        <?php else : ?>
                            <span class="lx-jp-unpaid-tag"><?php echo self::esc(__('Chưa TT', 'lx-landing')); ?></span>
                        <?php endif; ?>
                    </span>
                    <strong class="lx-ord-sum-total-val"><?php echo self::esc($this->format_money_plain($total)); ?></strong>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render rich Quick Actions column.
     *
     * @param WC_Order $order Order object.
     */
    private function render_actions_column(WC_Order $order)
    {
        $order_id     = $order->get_id();
        $edit_url     = $order->get_edit_order_url();
        $has_invoice  = function_exists('lx_is_order_invoice_enabled') && lx_is_order_invoice_enabled();
        $print_url    = $has_invoice
            ? wp_nonce_url(admin_url('admin-ajax.php?action=lx_print_order&order_id=' . $order_id . '&format=print'), 'lx_print_order_' . $order_id, 'security')
            : '';

        $copy_summary = $this->build_order_copy_text($order);
        $is_paid      = $order->is_paid();
        $is_unseen    = function_exists('lx_is_order_unseen') && lx_is_order_unseen($order);
        $next_action  = $this->get_next_status_action($order->get_status());
        ?>
        <div class="lx-ord-actions-cell lx-jp-actions-row"
            data-order-id="<?php echo self::esc($order_id); ?>"
            data-unseen="<?php echo $is_unseen ? '1' : '0'; ?>"
            data-copy="<?php echo self::esc($copy_summary); ?>"
            data-print-url="<?php echo self::esc($print_url); ?>"
            data-edit-url="<?php echo self::esc($edit_url); ?>"
            data-paid="<?php echo $is_paid ? '1' : '0'; ?>"
            data-next-status="<?php echo $next_action ? self::esc($next_action['status']) : ''; ?>"
            data-next-label="<?php echo $next_action ? self::esc($next_action['label']) : ''; ?>"
            data-next-icon="<?php echo $next_action ? self::esc($next_action['icon']) : ''; ?>">
            <button type="button" class="lx-ord-btn lx-ord-btn-detail lx-btn-quick-detail" data-order-id="<?php echo self::esc($order_id); ?>" title="<?php echo self::esc(__('Xem nhanh chi tiết đơn hàng', 'lx-landing')); ?>">
                <span class="dashicons dashicons-visibility"></span>
                <span><?php echo self::esc(__('Xem', 'lx-landing')); ?></span>
            </button>
            <button type="button" class="lx-ord-icon-single lx-btn-more-actions" data-order-id="<?php echo self::esc($order_id); ?>" title="<?php echo self::esc(__('Thao tác khác', 'lx-landing')); ?>" aria-label="<?php echo self::esc(__('Thao tác khác', 'lx-landing')); ?>">
                <span class="dashicons dashicons-ellipsis"></span>
            </button>
        </div>
        <?php
    }

    /**
     * Get the recommended next workflow status for 1-click advance.
     *
     * @param string $current_status Current order status without wc-.
     * @return array|null
     */
    private function get_next_status_action($current_status)
    {
        $statuses = wc_get_order_statuses();
        $has_delivering = isset($statuses['wc-delivering']);

        if (in_array($current_status, array('pending', 'on-hold'), true)) {
            return array(
                'status' => 'processing',
                'label'  => __('Xác nhận', 'lx-landing'),
                'title'  => __('Chuyển sang Đang xử lý', 'lx-landing'),
                'icon'   => 'dashicons-yes',
            );
        }

        if ($current_status === 'processing') {
            if ($has_delivering) {
                return array(
                    'status' => 'delivering',
                    'label'  => __('Giao hàng', 'lx-landing'),
                    'title'  => __('Chuyển sang Đang giao hàng', 'lx-landing'),
                    'icon'   => 'dashicons-car',
                );
            }
            return array(
                'status' => 'completed',
                'label'  => __('Hoàn tất', 'lx-landing'),
                'title'  => __('Chuyển sang Hoàn thành', 'lx-landing'),
                'icon'   => 'dashicons-yes-alt',
            );
        }

        if ($current_status === 'delivering') {
            return array(
                'status' => 'completed',
                'label'  => __('Hoàn tất', 'lx-landing'),
                'title'  => __('Chuyển sang Hoàn thành', 'lx-landing'),
                'icon'   => 'dashicons-yes-alt',
            );
        }

        return null;
    }

    /**
     * Build a clean plain-text shipping summary for 1-click copy.
     *
     * @param WC_Order $order Order object.
     * @return string
     */
    private function build_order_copy_text(WC_Order $order)
    {
        $name = trim($order->get_formatted_shipping_full_name());
        if ($name === '') {
            $name = trim($order->get_formatted_billing_full_name());
        }
        if ($name === '') {
            $name = __('Khách vãng lai', 'lx-landing');
        }

        $phone = $order->get_shipping_phone() ? $order->get_shipping_phone() : $order->get_billing_phone();
        $addr  = wp_strip_all_tags(str_replace(array('<br/>', '<br />', '<br>'), ', ', $order->get_formatted_shipping_address()));
        if (trim($addr) === '') {
            $addr = wp_strip_all_tags(str_replace(array('<br/>', '<br />', '<br>'), ', ', $order->get_formatted_billing_address()));
        }

        $item_lines = array();
        foreach ($order->get_items() as $item) {
            $item_lines[] = '- ' . $item->get_name() . ' x' . $item->get_quantity();
        }

        $total_plain = html_entity_decode(wp_strip_all_tags(wc_price($order->get_total(), array('currency' => $order->get_currency()))), ENT_QUOTES, 'UTF-8');
        $pay_title   = $order->get_payment_method_title() ? $order->get_payment_method_title() : __('Chưa xác định', 'lx-landing');

        $lines = array(
            __('Đơn hàng #', 'lx-landing') . $order->get_order_number(),
            __('Khách:', 'lx-landing') . ' ' . $name . ($phone ? ' - ' . $phone : ''),
            __('Địa chỉ:', 'lx-landing') . ' ' . ($addr ? $addr : __('Chưa có', 'lx-landing')),
            __('Sản phẩm:', 'lx-landing'),
            implode("\n", $item_lines),
            __('Tổng tiền:', 'lx-landing') . ' ' . $total_plain . ' (' . $pay_title . ')',
        );

        $note = trim((string) $order->get_customer_note());
        if ($note !== '') {
            $lines[] = __('Ghi chú:', 'lx-landing') . ' ' . $note;
        }

        return implode("\n", $lines);
    }

    /**
     * Render extra filter controls in HPOS ListTable tablenav.
     *
     * @param string $order_type Order type.
     * @param string $which      'top' or 'bottom'.
     */
    public function render_extra_filters($order_type, $which = 'top')
    {
        if ($order_type !== 'shop_order' || $which !== 'top') {
            return;
        }

        $this->render_filter_inputs();
    }

    /**
     * Render extra filter controls for legacy edit.php?post_type=shop_order.
     *
     * @param string $post_type Post type.
     */
    public function render_legacy_extra_filters($post_type)
    {
        if ($post_type !== 'shop_order') {
            return;
        }

        $this->render_filter_inputs();
    }

    /**
     * Output custom filter controls (Payment Method, Special Tags, Date From/To, Reset).
     */
    private function render_filter_inputs()
    {
        $selected_status   = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : '';
        $selected_cust     = isset($_GET['lx_customer_key']) ? sanitize_text_field(wp_unslash($_GET['lx_customer_key'])) : '';
        $selected_pay      = isset($_GET['lx_payment_method']) ? sanitize_text_field(wp_unslash($_GET['lx_payment_method'])) : '';
        $selected_pay_type = isset($_GET['lx_payment_type']) ? sanitize_key(wp_unslash($_GET['lx_payment_type'])) : '';
        $selected_pay_stat = isset($_GET['lx_payment_status']) ? sanitize_key(wp_unslash($_GET['lx_payment_status'])) : '';
        $selected_special  = isset($_GET['lx_special_filter']) ? sanitize_key(wp_unslash($_GET['lx_special_filter'])) : '';
        $selected_staff    = isset($_GET['lx_assigned_staff']) ? sanitize_text_field(wp_unslash($_GET['lx_assigned_staff'])) : '';
        $date_from         = isset($_GET['lx_date_from']) ? sanitize_text_field(wp_unslash($_GET['lx_date_from'])) : '';
        $date_to           = isset($_GET['lx_date_to']) ? sanitize_text_field(wp_unslash($_GET['lx_date_to'])) : '';
        $staff_options     = class_exists('LX_Admin_Staff_Dashboard') ? LX_Admin_Staff_Dashboard::get_staff_options(false) : array();

        $cust_label = $selected_cust !== '' ? $this->resolve_customer_key_label($selected_cust) : '';

        $wc_statuses = function_exists('wc_get_order_statuses') ? wc_get_order_statuses() : array();
        $gateways = array();
        if (function_exists('WC') && WC()->payment_gateways) {
            foreach (WC()->payment_gateways->payment_gateways() as $gw) {
                $gateways[$gw->id] = $gw->get_title() ? $gw->get_title() : $gw->id;
            }
        }
        $payment_statuses = class_exists('LX_Payment_Status_Manager') ? LX_Payment_Status_Manager::get_statuses() : array();
        $active_tags      = array();
        if ($selected_status !== '' && $selected_status !== 'all') {
            $active_tags[] = __('Trạng thái:', 'lx-landing') . ' ' . (isset($wc_statuses[$selected_status]) ? $wc_statuses[$selected_status] : $selected_status);
        }
        if ($selected_pay_type !== '') {
            $active_tags[] = __('Loại TT:', 'lx-landing') . ' ' . strtoupper($selected_pay_type);
        }
        if ($selected_pay_stat !== '' && isset($payment_statuses[$selected_pay_stat])) {
            $active_tags[] = __('Gateway:', 'lx-landing') . ' ' . $payment_statuses[$selected_pay_stat]['label'];
        }
        if ($selected_pay !== '' && isset($gateways[$selected_pay])) {
            $active_tags[] = __('Phương thức:', 'lx-landing') . ' ' . $gateways[$selected_pay];
        }
        if ($selected_cust !== '' && $cust_label !== '') {
            $active_tags[] = __('Khách:', 'lx-landing') . ' ' . $cust_label;
        }
        if ($selected_special !== '') {
            $spec_labels = array(
                'has_vat'  => __('Có hóa đơn VAT', 'lx-landing'),
                'has_note' => __('Có ghi chú khách', 'lx-landing'),
                'from_cf7' => __('Từ Contact Form 7', 'lx-landing'),
            );
            $active_tags[] = isset($spec_labels[$selected_special]) ? $spec_labels[$selected_special] : $selected_special;
        }
        if ($date_from !== '' || $date_to !== '') {
            $active_tags[] = __('Ngày:', 'lx-landing') . ' ' . ($date_from ? $date_from : '...') . ' → ' . ($date_to ? $date_to : '...');
        }
        if ($selected_staff === 'unassigned') {
            $active_tags[] = __('NV:', 'lx-landing') . ' ' . __('Chưa phân công', 'lx-landing');
        } elseif (is_numeric($selected_staff) && (int) $selected_staff > 0) {
            $st_lbl = '#' . (int) $selected_staff;
            foreach ($staff_options as $so) {
                if ((int) $so['id'] === (int) $selected_staff) {
                    $st_lbl = $so['name'];
                    break;
                }
            }
            $active_tags[] = __('NV:', 'lx-landing') . ' ' . $st_lbl;
        }
        ?>
        <?php
        $selected_month      = isset($_GET['m']) ? sanitize_text_field(wp_unslash($_GET['m'])) : '';
        $has_advanced_filter = (!empty($active_tags) || ($selected_month !== '' && $selected_month !== '0'));
        $active_filter_count = count($active_tags) + (($selected_month !== '' && $selected_month !== '0') ? 1 : 0);
        ?>
        <div id="lx-jp-filters-wrap" class="lx-jp-filters-wrap<?php echo $has_advanced_filter ? ' is-open' : ''; ?>" data-active-count="<?php echo (int) $active_filter_count; ?>">
        <div class="lx-jp-filters-panel" aria-label="<?php echo self::esc(__('Bộ lọc đơn hàng nâng cao', 'lx-landing')); ?>">
            <div class="lx-jp-filter-field">
                <label class="lx-jp-filter-label" for="lx-filter-order-status"><?php echo self::esc(__('Trạng thái đơn', 'lx-landing')); ?></label>
                <select name="status" id="lx-filter-order-status" class="lx-ord-filter-select">
                    <option value="all"><?php echo self::esc(__('Tất cả trạng thái', 'lx-landing')); ?></option>
                    <?php foreach ($wc_statuses as $st_slug => $st_label) : ?>
                        <option value="<?php echo self::esc($st_slug); ?>" <?php selected($selected_status, $st_slug); ?>>
                            <?php echo self::esc($st_label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="lx-jp-filter-field">
                <label class="lx-jp-filter-label" for="lx-customer-smart-filter"><?php echo self::esc(__('Khách hàng', 'lx-landing')); ?></label>
                <select name="lx_customer_key" id="lx-customer-smart-filter" class="lx-ord-customer-select" data-placeholder="<?php echo self::esc(__('Tên, SĐT hoặc Email...', 'lx-landing')); ?>">
                    <?php if ($selected_cust !== '' && $cust_label !== '') : ?>
                        <option value="<?php echo self::esc($selected_cust); ?>" selected="selected"><?php echo self::esc($cust_label); ?></option>
                    <?php endif; ?>
                </select>
            </div>

            <div class="lx-jp-filter-field">
                <label class="lx-jp-filter-label" for="lx-filter-payment-type"><?php echo self::esc(__('Loại thanh toán', 'lx-landing')); ?></label>
                <select name="lx_payment_type" id="lx-filter-payment-type" class="lx-ord-filter-select">
                    <option value=""><?php echo self::esc(__('Tất cả loại', 'lx-landing')); ?></option>
                    <option value="online" <?php selected($selected_pay_type, 'online'); ?>><?php echo self::esc(__('Online', 'lx-landing')); ?></option>
                    <option value="cod" <?php selected($selected_pay_type, 'cod'); ?>><?php echo self::esc(__('COD', 'lx-landing')); ?></option>
                    <option value="offline" <?php selected($selected_pay_type, 'offline'); ?>><?php echo self::esc(__('Offline / CK', 'lx-landing')); ?></option>
                </select>
            </div>

            <?php if (!empty($payment_statuses)) : ?>
            <div class="lx-jp-filter-field">
                <label class="lx-jp-filter-label" for="lx-filter-payment-status"><?php echo self::esc(__('Trạng thái Gateway', 'lx-landing')); ?></label>
                <select name="lx_payment_status" id="lx-filter-payment-status" class="lx-ord-filter-select">
                    <option value=""><?php echo self::esc(__('Tất cả trạng thái', 'lx-landing')); ?></option>
                    <?php foreach ($payment_statuses as $ps_code => $ps_meta) : ?>
                        <option value="<?php echo self::esc($ps_code); ?>" <?php selected($selected_pay_stat, $ps_code); ?>>
                            <?php echo self::esc($ps_meta['label']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <div class="lx-jp-filter-field">
                <label class="lx-jp-filter-label" for="lx-filter-payment"><?php echo self::esc(__('Phương thức TT', 'lx-landing')); ?></label>
                <select name="lx_payment_method" id="lx-filter-payment" class="lx-ord-filter-select">
                    <option value=""><?php echo self::esc(__('Tất cả cổng', 'lx-landing')); ?></option>
                    <?php foreach ($gateways as $gw_id => $gw_title) : ?>
                        <option value="<?php echo self::esc($gw_id); ?>" <?php selected($selected_pay, $gw_id); ?>>
                            <?php echo self::esc($gw_title); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="lx-jp-filter-field">
                <label class="lx-jp-filter-label" for="lx-filter-special"><?php echo self::esc(__('Điều kiện đặc biệt', 'lx-landing')); ?></label>
                <select name="lx_special_filter" id="lx-filter-special" class="lx-ord-filter-select">
                    <option value=""><?php echo self::esc(__('Không giới hạn', 'lx-landing')); ?></option>
                    <option value="has_vat" <?php selected($selected_special, 'has_vat'); ?>><?php echo self::esc(__('Có hóa đơn VAT', 'lx-landing')); ?></option>
                    <option value="has_note" <?php selected($selected_special, 'has_note'); ?>><?php echo self::esc(__('Có ghi chú khách', 'lx-landing')); ?></option>
                    <option value="from_cf7" <?php selected($selected_special, 'from_cf7'); ?>><?php echo self::esc(__('Từ Contact Form 7', 'lx-landing')); ?></option>
                </select>
            </div>

            <?php if (!empty($staff_options)) : ?>
            <div class="lx-jp-filter-field">
                <label class="lx-jp-filter-label" for="lx-filter-staff"><?php echo self::esc(__('Nhân viên phụ trách', 'lx-landing')); ?></label>
                <select name="lx_assigned_staff" id="lx-filter-staff" class="lx-ord-filter-select">
                    <option value=""><?php echo self::esc(__('Tất cả nhân viên', 'lx-landing')); ?></option>
                    <option value="unassigned" <?php selected($selected_staff, 'unassigned'); ?>><?php echo self::esc(__('Chưa phân công', 'lx-landing')); ?></option>
                    <?php foreach ($staff_options as $so) : ?>
                        <option value="<?php echo (int) $so['id']; ?>" <?php selected($selected_staff, (string) $so['id']); ?>>
                            <?php echo self::esc($so['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <div class="lx-jp-filter-field lx-jp-filter-field-date">
                <label class="lx-jp-filter-label"><?php echo self::esc(__('Khoảng ngày đặt', 'lx-landing')); ?></label>
                <span class="lx-ord-date-range-wrap" title="<?php echo self::esc(__('Lọc theo khoảng ngày tạo đơn', 'lx-landing')); ?>">
                    <input type="date" name="lx_date_from" value="<?php echo self::esc($date_from); ?>" class="lx-ord-date-input" aria-label="<?php echo self::esc(__('Từ ngày', 'lx-landing')); ?>">
                    <span class="lx-ord-date-sep">&rarr;</span>
                    <input type="date" name="lx_date_to" value="<?php echo self::esc($date_to); ?>" class="lx-ord-date-input" aria-label="<?php echo self::esc(__('Đến ngày', 'lx-landing')); ?>">
                </span>
            </div>

            <?php
            $has_custom_filter = (!empty($active_tags) || !empty($_GET['s']) || !empty($_GET['m']) || !empty($_GET['status']));
            if ($has_custom_filter) :
                $reset_url = admin_url('admin.php?page=wc-orders');
            ?>
                <a href="<?php echo self::esc($reset_url); ?>" class="lx-ord-reset-btn" title="<?php echo self::esc(__('Xóa tất cả bộ lọc', 'lx-landing')); ?>">
                    <span class="dashicons dashicons-no-alt"></span>
                    <span><?php echo self::esc(__('Xóa lọc', 'lx-landing')); ?></span>
                </a>
            <?php endif; ?>
        </div>
        </div>

        <?php if (!empty($active_tags)) : ?>
            <div class="lx-jp-active-filters" role="status">
                <span class="lx-jp-active-label"><?php echo self::esc(__('Đang lọc:', 'lx-landing')); ?></span>
                <?php foreach ($active_tags as $tag_txt) : ?>
                    <span class="lx-jp-active-chip"><?php echo self::esc($tag_txt); ?></span>
                <?php endforeach; ?>
                <a href="<?php echo self::esc(admin_url('admin.php?page=wc-orders')); ?>" class="lx-jp-active-clear"><?php echo self::esc(__('Xóa lọc', 'lx-landing')); ?></a>
            </div>
        <?php endif;
    }

    /**
     * Resolve human-readable label for selected lx_customer_key filter.
     *
     * @param string $key Encoded key (u:|p:|e:|n:).
     * @return string
     */
    private function resolve_customer_key_label($key)
    {
        if (strpos($key, 'u:') === 0) {
            $uid  = absint(substr($key, 2));
            $user = $uid ? get_user_by('id', $uid) : false;
            if ($user) {
                return trim($user->display_name) . ' (' . $user->user_email . ')';
            }
            return __('Khách hàng #', 'lx-landing') . $uid;
        }
        if (strpos($key, 'p:') === 0) {
            return __('SĐT: ', 'lx-landing') . substr($key, 2);
        }
        if (strpos($key, 'e:') === 0) {
            return substr($key, 2);
        }
        if (strpos($key, 'n:') === 0) {
            return substr($key, 2);
        }
        return $key;
    }

    /**
     * Apply custom filters to HPOS wc_get_orders query args.
     *
     * @param array $query_args Query args passed to wc_get_orders.
     * @return array
     */
    public function apply_hpos_query_filters($query_args)
    {
        $cust_key       = isset($_GET['lx_customer_key']) ? sanitize_text_field(wp_unslash($_GET['lx_customer_key'])) : '';
        $pay_method     = isset($_GET['lx_payment_method']) ? sanitize_text_field(wp_unslash($_GET['lx_payment_method'])) : '';
        $pay_type       = isset($_GET['lx_payment_type']) ? sanitize_key(wp_unslash($_GET['lx_payment_type'])) : '';
        $pay_status     = isset($_GET['lx_payment_status']) ? sanitize_key(wp_unslash($_GET['lx_payment_status'])) : '';
        $special_filter = isset($_GET['lx_special_filter']) ? sanitize_key(wp_unslash($_GET['lx_special_filter'])) : '';
        $staff_filter   = isset($_GET['lx_assigned_staff']) ? sanitize_text_field(wp_unslash($_GET['lx_assigned_staff'])) : '';
        $date_from      = isset($_GET['lx_date_from']) ? sanitize_text_field(wp_unslash($_GET['lx_date_from'])) : '';
        $date_to        = isset($_GET['lx_date_to']) ? sanitize_text_field(wp_unslash($_GET['lx_date_to'])) : '';

        if ($cust_key !== '') {
            if (strpos($cust_key, 'u:') === 0) {
                $uid = absint(substr($cust_key, 2));
                if ($uid > 0) {
                    $query_args['customer_id'] = $uid;
                }
            } elseif (strpos($cust_key, 'e:') === 0) {
                $email = sanitize_email(substr($cust_key, 2));
                if ($email !== '') {
                    $query_args['billing_email'] = $email;
                }
            } elseif (strpos($cust_key, 'p:') === 0 || strpos($cust_key, 'n:') === 0) {
                $query_args['lx_customer_key'] = $cust_key;
            }
        }

        if ($pay_method !== '') {
            $query_args['payment_method'] = $pay_method;
        }

        if ($pay_type !== '' && in_array($pay_type, array('online', 'cod', 'offline'), true)) {
            $query_args['lx_payment_type'] = $pay_type;
        }

        if ($pay_status !== '' && class_exists('LX_Payment_Status_Manager') && LX_Payment_Status_Manager::is_valid($pay_status)) {
            $query_args['lx_payment_status'] = $pay_status;
        }

        // Validate YYYY-MM-DD dates
        $valid_from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from) ? $date_from : '';
        $valid_to   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to) ? $date_to : '';

        if ($valid_from !== '' && $valid_to !== '') {
            if ($valid_from > $valid_to) {
                $tmp = $valid_from;
                $valid_from = $valid_to;
                $valid_to = $tmp;
            }
            $query_args['date_created'] = $valid_from . '...' . $valid_to;
        } elseif ($valid_from !== '') {
            $query_args['date_created'] = '>=' . $valid_from;
        } elseif ($valid_to !== '') {
            $query_args['date_created'] = '<=' . $valid_to;
        }

        if ($special_filter === 'from_cf7') {
            $query_args['created_via'] = 'contact_form_7';
        } elseif ($special_filter === 'has_vat') {
            $meta_query = isset($query_args['meta_query']) && is_array($query_args['meta_query']) ? $query_args['meta_query'] : array();
            $meta_query[] = array(
                'relation' => 'OR',
                array(
                    'key'     => '_lx_billing_invoice_enable',
                    'value'   => '1',
                    'compare' => '=',
                ),
                array(
                    'key'     => '_billing_lx_invoice_enable',
                    'value'   => '1',
                    'compare' => '=',
                ),
            );
            $query_args['meta_query'] = $meta_query;
        } elseif ($special_filter === 'has_note') {
            $query_args['lx_has_customer_note'] = true;
        }

        if ($staff_filter === 'unassigned') {
            $query_args['lx_assigned_staff'] = 'unassigned';
        } elseif (is_numeric($staff_filter) && (int) $staff_filter > 0) {
            $query_args['lx_assigned_staff'] = (int) $staff_filter;
        }

        return $query_args;
    }

    /**
     * Filter HPOS SQL clauses for customer_note and phone/name customer key checks.
     *
     * @param array  $clauses    SQL clauses.
     * @param object $query      OrdersTableQuery instance.
     * @param array  $query_args Query args.
     * @return array
     */
    public function apply_hpos_query_clauses($clauses, $query, $query_args)
    {
        global $wpdb;
        $orders_table = $wpdb->prefix . 'wc_orders';
        $addr_table   = $wpdb->prefix . 'wc_order_addresses';
        $meta_table   = $wpdb->prefix . 'wc_orders_meta';
        $op_table     = $wpdb->prefix . 'wc_order_operational_data';

        if (!empty($query_args['lx_payment_type'])) {
            $ptype = strtolower((string) $query_args['lx_payment_type']);
            $cod_methods    = array('cod', 'cash_on_delivery');
            $online_methods = array('vnpay', 'momo', 'zalopay', 'stripe', 'mock', 'lx_wallet', 'onepay', 'paypal', 'payos', 'sepay');
            if (class_exists('LX_Payment_Service')) {
                $type_map = LX_Payment_Service::instance()->get_registry()->get_type_map();
                foreach ($type_map as $gw_id => $gw_type) {
                    if ($gw_type === 'online' && !in_array($gw_id, $online_methods, true)) {
                        $online_methods[] = $gw_id;
                    } elseif ($gw_type === 'cod' && !in_array($gw_id, $cod_methods, true)) {
                        $cod_methods[] = $gw_id;
                    }
                }
            }

            $no_type_meta = "NOT EXISTS (SELECT 1 FROM {$meta_table} lx_pt_any WHERE lx_pt_any.order_id = {$orders_table}.id AND lx_pt_any.meta_key = '_lx_payment_type' AND lx_pt_any.meta_value <> '')";
            $exact_type   = $wpdb->prepare(
                "EXISTS (SELECT 1 FROM {$meta_table} lx_pt WHERE lx_pt.order_id = {$orders_table}.id AND lx_pt.meta_key = '_lx_payment_type' AND lx_pt.meta_value = %s)",
                $ptype
            );

            $cod_in    = implode(',', array_map(function ($m) use ($wpdb) { return $wpdb->prepare('%s', $m); }, $cod_methods));
            $online_in = implode(',', array_map(function ($m) use ($wpdb) { return $wpdb->prepare('%s', $m); }, $online_methods));

            if ($ptype === 'cod') {
                $fallback = "LOWER({$orders_table}.payment_method) IN ({$cod_in})";
            } elseif ($ptype === 'online') {
                $fallback = "LOWER({$orders_table}.payment_method) IN ({$online_in})";
            } else {
                $fallback = "LOWER({$orders_table}.payment_method) NOT IN ({$cod_in}, {$online_in})";
            }

            $clauses['where'] .= " AND ({$exact_type} OR ({$no_type_meta} AND {$fallback}))";
        }

        if (!empty($query_args['lx_payment_status']) && class_exists('LX_Payment_Status_Manager')) {
            $pstatus = LX_Payment_Status_Manager::normalize((string) $query_args['lx_payment_status']);
            if ($pstatus !== null) {
                // Strictly restrict Payment Gateway status filter to ONLINE payment gateway orders only (never leak COD / Offline).
                $online_methods = $this->get_online_gateway_ids();
                $online_in      = implode(',', array_map(function ($m) use ($wpdb) { return $wpdb->prepare('%s', $m); }, $online_methods));
                $tx_table       = $wpdb->prefix . 'lx_payment_transactions';
                $has_tx_table   = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tx_table)) === $tx_table);

                $is_online_cond = "(
                    EXISTS (SELECT 1 FROM {$meta_table} lx_on_m WHERE lx_on_m.order_id = {$orders_table}.id AND lx_on_m.meta_key = '_lx_payment_type' AND lx_on_m.meta_value = 'online')
                    " . ($has_tx_table ? "OR EXISTS (SELECT 1 FROM {$tx_table} lx_on_tx WHERE lx_on_tx.order_id = {$orders_table}.id AND lx_on_tx.payment_type = 'online')" : '') . "
                    OR (
                        NOT EXISTS (SELECT 1 FROM {$meta_table} lx_on_none WHERE lx_on_none.order_id = {$orders_table}.id AND lx_on_none.meta_key = '_lx_payment_type' AND lx_on_none.meta_value <> '')
                        AND LOWER({$orders_table}.payment_method) IN ({$online_in})
                    )
                )";

                $exact_stat = $wpdb->prepare(
                    "EXISTS (SELECT 1 FROM {$meta_table} lx_ps WHERE lx_ps.order_id = {$orders_table}.id AND lx_ps.meta_key = '_lx_payment_status' AND lx_ps.meta_value = %s)",
                    $pstatus
                );
                $no_stat_meta = "NOT EXISTS (SELECT 1 FROM {$meta_table} lx_ps_any WHERE lx_ps_any.order_id = {$orders_table}.id AND lx_ps_any.meta_key = '_lx_payment_status' AND lx_ps_any.meta_value <> '')";

                switch ($pstatus) {
                    case 'paid':
                        $fallback_stat = "EXISTS (SELECT 1 FROM {$op_table} lx_op WHERE lx_op.order_id = {$orders_table}.id AND lx_op.date_paid_gmt IS NOT NULL)";
                        break;
                    case 'pending':
                        $fallback_stat = "NOT EXISTS (SELECT 1 FROM {$op_table} lx_op WHERE lx_op.order_id = {$orders_table}.id AND lx_op.date_paid_gmt IS NOT NULL) AND {$orders_table}.status NOT IN ('wc-refunded','wc-cancelled','wc-failed')";
                        break;
                    case 'refunded':
                        $fallback_stat = "{$orders_table}.status = 'wc-refunded'";
                        break;
                    case 'cancelled':
                        $fallback_stat = "{$orders_table}.status = 'wc-cancelled'";
                        break;
                    case 'failed':
                        $fallback_stat = "{$orders_table}.status = 'wc-failed'";
                        break;
                    default:
                        $fallback_stat = '1=0';
                        break;
                }

                $clauses['where'] .= " AND {$is_online_cond} AND ({$exact_stat} OR ({$no_stat_meta} AND {$fallback_stat}))";
            }
        }

        if (!empty($query_args['lx_has_customer_note'])) {
            $clauses['where'] .= " AND {$orders_table}.customer_note IS NOT NULL AND TRIM({$orders_table}.customer_note) <> ''";
        }

        if (!empty($query_args['lx_assigned_staff'])) {
            if ($query_args['lx_assigned_staff'] === 'unassigned') {
                $clauses['where'] .= " AND NOT EXISTS (SELECT 1 FROM {$meta_table} lx_as WHERE lx_as.order_id = {$orders_table}.id AND lx_as.meta_key = '_lx_assigned_staff_id' AND CAST(lx_as.meta_value AS UNSIGNED) > 0)";
            } else {
                $clauses['where'] .= $wpdb->prepare(
                    " AND EXISTS (SELECT 1 FROM {$meta_table} lx_as WHERE lx_as.order_id = {$orders_table}.id AND lx_as.meta_key = '_lx_assigned_staff_id' AND CAST(lx_as.meta_value AS UNSIGNED) = %d)",
                    absint($query_args['lx_assigned_staff'])
                );
            }
        }

        if (!empty($query_args['lx_customer_key'])) {
            $ckey = (string) $query_args['lx_customer_key'];
            if (strpos($ckey, 'p:') === 0) {
                $phone = substr($ckey, 2);
                $clauses['where'] .= $wpdb->prepare(
                    " AND EXISTS (SELECT 1 FROM {$addr_table} lx_a WHERE lx_a.order_id = {$orders_table}.id AND lx_a.address_type = 'billing' AND TRIM(lx_a.phone) = %s)",
                    $phone
                );
            } elseif (strpos($ckey, 'n:') === 0) {
                $name = substr($ckey, 2);
                $clauses['where'] .= $wpdb->prepare(
                    " AND EXISTS (SELECT 1 FROM {$addr_table} lx_a WHERE lx_a.order_id = {$orders_table}.id AND lx_a.address_type = 'billing' AND TRIM(CONCAT_WS(' ', NULLIF(TRIM(lx_a.first_name), ''), NULLIF(TRIM(lx_a.last_name), ''))) = %s)",
                    $name
                );
            }
        }

        return $clauses;
    }

    /**
     * Get cached order count for a customer (by customer_id, email, or phone).
     *
     * @param int    $customer_id Registered user ID.
     * @param string $email       Billing email.
     * @param string $phone       Billing phone.
     * @return int
     */
    private function get_customer_orders_count($customer_id, $email, $phone)
    {
        $cache_key = $customer_id . '|' . strtolower($email) . '|' . preg_replace('/[^0-9]/', '', $phone);
        if ($cache_key === '0||') {
            return 1;
        }
        if (isset(self::$customer_count_cache[$cache_key])) {
            return self::$customer_count_cache[$cache_key];
        }

        global $wpdb;
        $count = 1;

        if ($this->is_hpos_enabled()) {
            $orders_table = $wpdb->prefix . 'wc_orders';
            $addr_table   = $wpdb->prefix . 'wc_order_addresses';
            $or_parts     = array();
            $params       = array();

            if ($customer_id > 0) {
                $or_parts[] = 'o.customer_id = %d';
                $params[]   = $customer_id;
            }
            if ($email !== '') {
                $or_parts[] = 'o.billing_email = %s';
                $params[]   = $email;
            }
            if ($phone !== '') {
                $or_parts[] = 'a.phone = %s';
                $params[]   = $phone;
            }

            if (!empty($or_parts)) {
                $where_or = implode(' OR ', $or_parts);
                $sql = "SELECT COUNT(DISTINCT o.id) FROM {$orders_table} o LEFT JOIN {$addr_table} a ON a.order_id = o.id AND a.address_type = 'billing' WHERE o.type = 'shop_order' AND o.status NOT IN ('trash', 'auto-draft', 'wc-checkout-draft') AND ({$where_or})";
                $count = (int) $wpdb->get_var($wpdb->prepare($sql, $params));
            }
        } else {
            if ($customer_id > 0) {
                $count = count(wc_get_orders(array('customer_id' => $customer_id, 'limit' => 20, 'return' => 'ids')));
            } elseif ($email !== '') {
                $count = count(wc_get_orders(array('billing_email' => $email, 'limit' => 20, 'return' => 'ids')));
            }
        }

        self::$customer_count_cache[$cache_key] = max(1, $count);
        return self::$customer_count_cache[$cache_key];
    }

    /**
     * Check whether HPOS custom orders table is active.
     *
     * @return bool
     */
    private function is_hpos_enabled()
    {
        if (class_exists('Automattic\WooCommerce\Utilities\OrderUtil') && method_exists('Automattic\WooCommerce\Utilities\OrderUtil', 'custom_orders_table_usage_is_enabled')) {
            return \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        }
        return false;
    }

    /**
     * Resolve start/end DateTimeImmutable objects in site timezone for a period key.
     *
     * @param string $period    today|7days|30days|this_month|last_month|all|custom.
     * @param string $date_from Optional YYYY-MM-DD.
     * @param string $date_to   Optional YYYY-MM-DD.
     * @return array
     */
    private function resolve_period_range($period, $date_from = '', $date_to = '')
    {
        $tz  = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
        $now = new DateTimeImmutable('now', $tz);
        $today_start = $now->setTime(0, 0, 0);
        $today_end   = $now->setTime(23, 59, 59);

        $start = null;
        $end   = $today_end;
        $prev_start = null;
        $prev_end   = null;
        $label = __('30 ngày qua', 'lx-landing');

        switch ($period) {
            case 'today':
                $start      = $today_start;
                $end        = $today_end;
                $prev_start = $today_start->modify('-1 day');
                $prev_end   = $today_end->modify('-1 day');
                $label      = __('Hôm nay', 'lx-landing');
                break;

            case '7days':
                $start      = $today_start->modify('-6 days');
                $end        = $today_end;
                $prev_start = $start->modify('-7 days');
                $prev_end   = $start->modify('-1 second');
                $label      = __('7 ngày qua', 'lx-landing');
                break;

            case 'this_month':
                $start      = $today_start->setDate((int) $now->format('Y'), (int) $now->format('m'), 1);
                $end        = $today_end;
                $prev_start = $start->modify('-1 month');
                $prev_end   = $start->modify('-1 second');
                $label      = __('Tháng này', 'lx-landing');
                break;

            case 'last_month':
                $first_this = $today_start->setDate((int) $now->format('Y'), (int) $now->format('m'), 1);
                $start      = $first_this->modify('-1 month');
                $end        = $first_this->modify('-1 second');
                $prev_start = $start->modify('-1 month');
                $prev_end   = $start->modify('-1 second');
                $label      = __('Tháng trước', 'lx-landing');
                break;

            case 'all':
                $start = null;
                $end   = $today_end;
                $label = __('Toàn thời gian', 'lx-landing');
                break;

            case 'custom':
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to)) {
                    if ($date_from > $date_to) {
                        $tmp = $date_from;
                        $date_from = $date_to;
                        $date_to = $tmp;
                    }
                    $start = new DateTimeImmutable($date_from . ' 00:00:00', $tz);
                    $end   = new DateTimeImmutable($date_to . ' 23:59:59', $tz);
                    $days  = max(1, (int) $start->diff($end)->days + 1);
                    $prev_start = $start->modify('-' . $days . ' days');
                    $prev_end   = $start->modify('-1 second');
                    $label = $start->format('d/m/Y') . ' – ' . $end->format('d/m/Y');
                } else {
                    $period = '30days';
                    $start      = $today_start->modify('-29 days');
                    $end        = $today_end;
                    $prev_start = $start->modify('-30 days');
                    $prev_end   = $start->modify('-1 second');
                    $label      = __('30 ngày qua', 'lx-landing');
                }
                break;

            case '30days':
            default:
                $period     = '30days';
                $start      = $today_start->modify('-29 days');
                $end        = $today_end;
                $prev_start = $start->modify('-30 days');
                $prev_end   = $start->modify('-1 second');
                $label      = __('30 ngày qua', 'lx-landing');
                break;
        }

        return array(
            'period'     => $period,
            'label'      => $label,
            'start'      => $start,
            'end'        => $end,
            'prev_start' => $prev_start,
            'prev_end'   => $prev_end,
            'tz'         => $tz,
        );
    }

    /**
     * Build complete Analytics Report Payload for the Orders Dashboard.
     *
     * @param string $period    Period key.
     * @param string $date_from Optional start date.
     * @param string $date_to   Optional end date.
     * @return array
     */
    public function get_report_data($period = '30days', $date_from = '', $date_to = '')
    {
        global $wpdb;

        $range   = $this->resolve_period_range($period, $date_from, $date_to);
        $tz      = $range['tz'];
        $utc_tz  = new DateTimeZone('UTC');
        $start_gmt = $range['start'] ? $range['start']->setTimezone($utc_tz)->format('Y-m-d H:i:s') : '';
        $end_gmt   = $range['end']->setTimezone($utc_tz)->format('Y-m-d H:i:s');

        $revenue_statuses  = array('wc-processing', 'wc-delivering', 'wc-completed');
        $pending_statuses  = array('wc-pending', 'wc-on-hold');
        $excluded_statuses = array('trash', 'auto-draft', 'wc-checkout-draft');
        $cancel_statuses   = array('wc-cancelled', 'wc-refunded', 'wc-failed');

        $orders_rows = array();
        $prev_revenue = 0.0;
        $prev_orders  = 0;
        $today_orders = 0;

        $today_start_gmt = (new DateTimeImmutable('now', $tz))->setTime(0, 0, 0)->setTimezone($utc_tz)->format('Y-m-d H:i:s');

        if ($this->is_hpos_enabled()) {
            $orders_table = $wpdb->prefix . 'wc_orders';
            $op_table     = $wpdb->prefix . 'wc_order_operational_data';

            $where = "o.type = 'shop_order' AND o.status NOT IN ('trash','auto-draft','wc-checkout-draft')";
            $params = array();
            if ($start_gmt !== '') {
                $where .= ' AND o.date_created_gmt >= %s AND o.date_created_gmt <= %s';
                $params[] = $start_gmt;
                $params[] = $end_gmt;
            }

            $sql = "SELECT o.id, o.status, o.total_amount, o.date_created_gmt, o.payment_method, o.payment_method_title, op.created_via
                    FROM {$orders_table} o
                    LEFT JOIN {$op_table} op ON op.order_id = o.id
                    WHERE {$where}
                    ORDER BY o.date_created_gmt ASC";

            $orders_rows = !empty($params) ? $wpdb->get_results($wpdb->prepare($sql, $params)) : $wpdb->get_results($sql);

            // Today orders count (overall shop snapshot)
            $today_orders = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$orders_table} WHERE type = 'shop_order' AND status NOT IN ('trash','auto-draft','wc-checkout-draft') AND date_created_gmt >= %s",
                $today_start_gmt
            ));

            // Previous period comparison
            if ($range['prev_start'] && $range['prev_end']) {
                $p_start_gmt = $range['prev_start']->setTimezone($utc_tz)->format('Y-m-d H:i:s');
                $p_end_gmt   = $range['prev_end']->setTimezone($utc_tz)->format('Y-m-d H:i:s');
                $prev_row = $wpdb->get_row($wpdb->prepare(
                    "SELECT COUNT(*) AS cnt, COALESCE(SUM(CASE WHEN status IN ('wc-processing','wc-delivering','wc-completed') THEN total_amount ELSE 0 END), 0) AS rev
                     FROM {$orders_table}
                     WHERE type = 'shop_order' AND status NOT IN ('trash','auto-draft','wc-checkout-draft') AND date_created_gmt >= %s AND date_created_gmt <= %s",
                    $p_start_gmt,
                    $p_end_gmt
                ));
                if ($prev_row) {
                    $prev_orders  = (int) $prev_row->cnt;
                    $prev_revenue = (float) $prev_row->rev;
                }
            }
        } else {
            // Fallback for non-HPOS sites using wc_get_orders
            $args = array(
                'limit'  => -1,
                'type'   => 'shop_order',
                'status' => array_keys(wc_get_order_statuses()),
            );
            if ($range['start']) {
                $args['date_created'] = $range['start']->format('Y-m-d') . '...' . $range['end']->format('Y-m-d');
            }
            $wc_orders = wc_get_orders($args);
            foreach ($wc_orders as $wc_order) {
                $row = new stdClass();
                $row->id                   = $wc_order->get_id();
                $row->status               = 'wc-' . $wc_order->get_status();
                $row->total_amount         = (float) $wc_order->get_total();
                $row->date_created_gmt     = $wc_order->get_date_created() ? $wc_order->get_date_created()->setTimezone($utc_tz)->format('Y-m-d H:i:s') : gmdate('Y-m-d H:i:s');
                $row->payment_method       = $wc_order->get_payment_method();
                $row->payment_method_title = $wc_order->get_payment_method_title();
                $row->created_via          = $wc_order->get_created_via();
                $orders_rows[] = $row;
            }
        }

        // Aggregate KPIs, daily buckets, status breakdown, payment breakdown
        $total_orders      = count($orders_rows);
        $gross_revenue     = 0.0;
        $completed_revenue = 0.0;
        $delivering_amount = 0.0;
        $pending_amount    = 0.0;

        $status_counts = array(
            'pending'    => 0,
            'on-hold'    => 0,
            'processing' => 0,
            'delivering' => 0,
            'completed'  => 0,
            'cancelled'  => 0,
            'refunded'   => 0,
            'failed'     => 0,
        );

        $daily_map     = array();
        $payment_map   = array();
        $valid_order_ids = array();

        foreach ($orders_rows as $r) {
            $status_key = strpos($r->status, 'wc-') === 0 ? substr($r->status, 3) : $r->status;
            $amount     = (float) $r->total_amount;

            if (isset($status_counts[$status_key])) {
                $status_counts[$status_key]++;
            } else {
                $status_counts[$status_key] = 1;
            }

            if (in_array($r->status, $revenue_statuses, true) || in_array($status_key, array('processing', 'delivering', 'completed'), true)) {
                $gross_revenue += $amount;
                $valid_order_ids[] = (int) $r->id;
            }
            if ($status_key === 'completed') {
                $completed_revenue += $amount;
            }
            if ($status_key === 'delivering') {
                $delivering_amount += $amount;
            }
            if (in_array($status_key, array('pending', 'on-hold'), true)) {
                $pending_amount += $amount;
            }

            // Daily bucket in site timezone
            $dt_local = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $r->date_created_gmt, $utc_tz);
            $day_key  = $dt_local ? $dt_local->setTimezone($tz)->format('Y-m-d') : substr($r->date_created_gmt, 0, 10);
            if (!isset($daily_map[$day_key])) {
                $daily_map[$day_key] = array(
                    'date'    => $day_key,
                    'label'   => $dt_local ? $dt_local->setTimezone($tz)->format('d/m') : $day_key,
                    'revenue' => 0.0,
                    'orders'  => 0,
                );
            }
            $daily_map[$day_key]['orders']++;
            if (in_array($status_key, array('processing', 'delivering', 'completed'), true)) {
                $daily_map[$day_key]['revenue'] += $amount;
            }

            // Payment method breakdown
            $pay_key = trim((string) $r->payment_method);
            if ($pay_key === '' && $r->created_via === 'contact_form_7') {
                $pay_key   = 'cf7';
                $pay_label = __('Form Contact Form 7', 'lx-landing');
            } elseif ($pay_key === '') {
                $pay_key   = 'other';
                $pay_label = __('Khác / Tạo tay', 'lx-landing');
            } else {
                $pay_label = trim((string) $r->payment_method_title) !== '' ? trim((string) $r->payment_method_title) : strtoupper($pay_key);
            }

            if (!isset($payment_map[$pay_key])) {
                $payment_map[$pay_key] = array(
                    'key'     => $pay_key,
                    'label'   => $pay_label,
                    'orders'  => 0,
                    'revenue' => 0.0,
                );
            }
            $payment_map[$pay_key]['orders']++;
            if (in_array($status_key, array('processing', 'delivering', 'completed'), true)) {
                $payment_map[$pay_key]['revenue'] += $amount;
            }
        }

        // Fill missing days for bounded short/medium periods (up to 31 days) so chart is continuous
        $chart_series = array();
        if ($range['start']) {
            $day_diff = (int) $range['start']->diff($range['end'])->days;
            if ($day_diff <= 31) {
                $cursor = $range['start']->setTime(0, 0, 0);
                $limit_end = $range['end']->setTime(0, 0, 0);
                while ($cursor <= $limit_end) {
                    $k = $cursor->format('Y-m-d');
                    if (isset($daily_map[$k])) {
                        $chart_series[] = $daily_map[$k];
                    } else {
                        $chart_series[] = array(
                            'date'    => $k,
                            'label'   => $cursor->format('d/m'),
                            'revenue' => 0.0,
                            'orders'  => 0,
                        );
                    }
                    $cursor = $cursor->modify('+1 day');
                }
            } else {
                $chart_series = array_values(array_slice($daily_map, -14));
            }
        } else {
            // 'all' time -> last 14 active days or last 14 days
            $chart_series = array_values(array_slice($daily_map, -14));
        }

        // Sort payment methods by orders desc
        usort($payment_map, function ($a, $b) {
            return $b['orders'] <=> $a['orders'];
        });

        // Top 5 best-selling products in period
        $top_products = $this->get_top_products_for_orders($valid_order_ids, 5);

        $need_action_count = $status_counts['pending'] + $status_counts['on-hold'] + $status_counts['processing'];
        $delivering_count  = $status_counts['delivering'];
        $completed_count   = $status_counts['completed'];
        $cancelled_count   = $status_counts['cancelled'] + $status_counts['refunded'] + $status_counts['failed'];

        $valid_order_count = count($valid_order_ids);
        $aov               = $valid_order_count > 0 ? ($gross_revenue / $valid_order_count) : 0.0;
        $completion_rate   = $total_orders > 0 ? round(($completed_count / $total_orders) * 100, 1) : 0.0;

        $revenue_delta = $this->calc_percent_delta($gross_revenue, $prev_revenue);
        $orders_delta  = $this->calc_percent_delta($total_orders, $prev_orders);

        return array(
            'period'      => $range['period'],
            'periodLabel' => $range['label'],
            'kpis'        => array(
                'grossRevenue'         => $gross_revenue,
                'grossRevenueFmt'      => $this->format_money_plain($gross_revenue),
                'completedRevenue'     => $completed_revenue,
                'completedRevenueFmt'  => $this->format_money_plain($completed_revenue),
                'revenueDelta'         => $revenue_delta,
                'totalOrders'          => $total_orders,
                'todayOrders'          => $today_orders,
                'ordersDelta'          => $orders_delta,
                'needActionCount'      => $need_action_count,
                'pendingHoldCount'     => $status_counts['pending'] + $status_counts['on-hold'],
                'processingCount'      => $status_counts['processing'],
                'pendingAmountFmt'     => $this->format_money_plain($pending_amount),
                'deliveringCount'      => $delivering_count,
                'deliveringAmountFmt'  => $this->format_money_plain($delivering_amount),
                'completedCount'       => $completed_count,
                'cancelledCount'       => $cancelled_count,
                'completionRate'       => $completion_rate,
                'aovFmt'               => $this->format_money_plain($aov),
            ),
            'chart'       => $chart_series,
            'payments'    => array_map(function ($item) use ($total_orders) {
                $item['revenueFmt'] = $this->format_money_plain($item['revenue']);
                $item['percent']    = $total_orders > 0 ? round(($item['orders'] / $total_orders) * 100) : 0;
                return $item;
            }, array_slice($payment_map, 0, 5)),
            'topProducts' => $top_products,
        );
    }

    /**
     * Calculate percentage delta between current and previous period.
     *
     * @param float $current  Current value.
     * @param float $previous Previous value.
     * @return array|null
     */
    private function calc_percent_delta($current, $previous)
    {
        if ($previous <= 0 && $current <= 0) {
            return null;
        }
        if ($previous <= 0 && $current > 0) {
            return array(
                'direction' => 'up',
                'text'      => '+100%',
            );
        }
        $pct = (($current - $previous) / $previous) * 100;
        $rounded = round(abs($pct), 1);
        return array(
            'direction' => $pct >= 0 ? 'up' : 'down',
            'text'      => ($pct >= 0 ? '+' : '-') . $rounded . '%',
        );
    }

    /**
     * Get Top N products by quantity & revenue across a list of order IDs.
     *
     * @param array $order_ids Valid order IDs.
     * @param int   $limit     Max products.
     * @return array
     */
    private function get_top_products_for_orders($order_ids, $limit = 5)
    {
        if (empty($order_ids)) {
            return array();
        }

        global $wpdb;
        $items_table = $wpdb->prefix . 'woocommerce_order_items';
        $meta_table  = $wpdb->prefix . 'woocommerce_order_itemmeta';

        // Cap IDs for safe IN clause
        $order_ids = array_map('absint', array_slice($order_ids, 0, 1000));
        $placeholders = implode(',', array_fill(0, count($order_ids), '%d'));

        $sql = "SELECT
                    MAX(oi.order_item_name) AS product_name,
                    COALESCE(MAX(CASE WHEN oim.meta_key = '_product_id' THEN oim.meta_value END), 0) AS product_id,
                    SUM(CAST(COALESCE(CASE WHEN oim.meta_key = '_qty' THEN oim.meta_value END, 0) AS DECIMAL(12,2))) AS total_qty,
                    SUM(CAST(COALESCE(CASE WHEN oim.meta_key = '_line_total' THEN oim.meta_value END, 0) AS DECIMAL(18,2))) AS total_sales
                FROM {$items_table} oi
                INNER JOIN {$meta_table} oim ON oim.order_item_id = oi.order_item_id
                WHERE oi.order_item_type = 'line_item'
                  AND oi.order_id IN ({$placeholders})
                  AND oim.meta_key IN ('_product_id', '_qty', '_line_total')
                GROUP BY oi.order_item_id";

        $raw_items = $wpdb->get_results($wpdb->prepare($sql, $order_ids));
        if (empty($raw_items)) {
            return array();
        }

        $grouped = array();
        foreach ($raw_items as $row) {
            $pid = (int) $row->product_id;
            $key = $pid > 0 ? 'p_' . $pid : 'n_' . md5((string) $row->product_name);
            if (!isset($grouped[$key])) {
                $grouped[$key] = array(
                    'product_id' => $pid,
                    'name'       => $row->product_name,
                    'qty'        => 0,
                    'revenue'    => 0.0,
                );
            }
            $grouped[$key]['qty']     += (int) $row->total_qty;
            $grouped[$key]['revenue'] += (float) $row->total_sales;
        }

        usort($grouped, function ($a, $b) {
            if ($b['qty'] === $a['qty']) {
                return $b['revenue'] <=> $a['revenue'];
            }
            return $b['qty'] <=> $a['qty'];
        });

        $top = array_slice($grouped, 0, $limit);
        foreach ($top as &$item) {
            $item['revenueFmt'] = $this->format_money_plain($item['revenue']);
            $item['searchUrl']  = add_query_arg(array(
                'page'          => 'wc-orders',
                's'             => $item['name'],
                'search-filter' => 'products',
            ), admin_url('admin.php'));
        }

        return $top;
    }

    /**
     * Format currency as plain clean string (without HTML tags).
     *
     * @param float $amount Amount.
     * @return string
     */
    private function format_money_plain($amount)
    {
        return html_entity_decode(wp_strip_all_tags(wc_price((float) $amount)), ENT_QUOTES, 'UTF-8');
    }

    /**
     * Render Report Bar Container + Slide-over Drawer HTML in footer and position cleanly inside .wrap.
     */
    public function render_dashboard_and_drawer()
    {
        if (!$this->is_orders_list_screen() || !current_user_can('edit_shop_orders')) {
            return;
        }

        $stats_enabled = $this->is_stats_enabled();
        $live_enabled  = $this->is_live_enabled();

        $initial_period = '30days';
        $initial_report = array(
            'periodLabel' => '',
            'kpis'        => array(),
        );
        if ($stats_enabled) {
            $initial_report = $this->get_report_data($initial_period);
            if (empty($initial_report['kpis']['totalOrders'])) {
                $all_report = $this->get_report_data('all');
                if (!empty($all_report['kpis']['totalOrders'])) {
                    $initial_period = 'all';
                    $initial_report = $all_report;
                }
            }
        }
        $kpis            = $initial_report['kpis'];
        $base_orders_url = admin_url('admin.php?page=wc-orders');
        $unread_count    = function_exists('lx_get_orders_unread_count') ? lx_get_orders_unread_count() : 0;
        ?>
        <div id="lx-orders-dashboard" class="lx-orders-dashboard" data-initial-report="<?php echo $stats_enabled ? self::esc(wp_json_encode($initial_report, JSON_UNESCAPED_UNICODE)) : ''; ?>">
            <div class="lx-ord-top-bar">
                <div class="lx-ord-top-left">
                    <span class="lx-ord-brand-title">
                        <span class="lx-ord-brand-bar"></span>
                        <span class="dashicons dashicons-clipboard lx-ord-brand-ico"></span>
                        <span><?php echo self::esc($stats_enabled ? __('Trung tâm Quản lý & Báo cáo Đơn hàng', 'lx-landing') : __('Quản lý đơn hàng', 'lx-landing')); ?></span>
                    </span>
                    <?php if ($stats_enabled) : ?>
                        <div class="lx-ord-period-tabs" role="tablist" aria-label="<?php echo self::esc(__('Khoảng thời gian báo cáo', 'lx-landing')); ?>">
                            <button type="button" class="lx-ord-period-btn" data-period="today"><?php echo self::esc(__('Hôm nay', 'lx-landing')); ?></button>
                            <button type="button" class="lx-ord-period-btn" data-period="7days"><?php echo self::esc(__('7 ngày', 'lx-landing')); ?></button>
                            <button type="button" class="lx-ord-period-btn<?php echo $initial_period === '30days' ? ' is-active' : ''; ?>" data-period="30days"><?php echo self::esc(__('30 ngày', 'lx-landing')); ?></button>
                            <button type="button" class="lx-ord-period-btn" data-period="this_month"><?php echo self::esc(__('Tháng này', 'lx-landing')); ?></button>
                            <button type="button" class="lx-ord-period-btn" data-period="last_month"><?php echo self::esc(__('Tháng trước', 'lx-landing')); ?></button>
                            <button type="button" class="lx-ord-period-btn<?php echo $initial_period === 'all' ? ' is-active' : ''; ?>" data-period="all"><?php echo self::esc(__('Tất cả', 'lx-landing')); ?></button>
                            <button type="button" class="lx-ord-period-btn" id="lx-report-custom-toggle" data-period="custom"><?php echo self::esc(__('Tùy chọn', 'lx-landing')); ?></button>
                        </div>
                        <div class="lx-ord-custom-period" id="lx-report-custom-wrap" style="display:none;">
                            <input type="date" id="lx-report-date-from" class="lx-ord-mini-date" aria-label="<?php echo self::esc(__('Báo cáo từ ngày', 'lx-landing')); ?>">
                            <span>&rarr;</span>
                            <input type="date" id="lx-report-date-to" class="lx-ord-mini-date" aria-label="<?php echo self::esc(__('Báo cáo đến ngày', 'lx-landing')); ?>">
                            <button type="button" id="lx-report-apply-custom" class="lx-ord-btn-apply"><?php echo self::esc(__('Áp dụng', 'lx-landing')); ?></button>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="lx-ord-top-right">
                    <?php if ($live_enabled) : ?>
                        <div class="lx-ord-live-group">
                            <button type="button" id="lx-orders-live-toggle" class="lx-ord-live-pill is-on" aria-pressed="true" title="<?php echo self::esc(__('Tự động kiểm tra và tải đơn mới mỗi 10 giây (không cần F5)', 'lx-landing')); ?>">
                                <span class="lx-ord-live-dot" aria-hidden="true"></span>
                                <span id="lx-orders-live-label"><?php echo self::esc(__('Live 10s', 'lx-landing')); ?></span>
                            </button>
                            <button type="button" id="lx-orders-sound-toggle" class="lx-ord-ctl-btn lx-ord-ctl-icon is-active" aria-pressed="true" title="<?php echo self::esc(__('Bật / Tắt chuông báo đơn mới', 'lx-landing')); ?>">
                                <span class="dashicons dashicons-bell"></span>
                            </button>
                            <button type="button" id="lx-orders-manual-refresh" class="lx-ord-ctl-btn lx-ord-ctl-icon" title="<?php echo self::esc(__('Làm mới bảng đơn hàng & báo cáo ngay', 'lx-landing')); ?>">
                                <span class="dashicons dashicons-update"></span>
                            </button>
                        </div>
                    <?php endif; ?>

                    <button type="button" id="lx-orders-mark-all-seen" class="lx-ord-ctl-btn lx-ord-mark-all-btn<?php echo $unread_count > 0 ? '' : ' is-hidden'; ?>" title="<?php echo self::esc(__('Đánh dấu tất cả đơn hàng chờ xử lý là đã xem', 'lx-landing')); ?>">
                        <span class="dashicons dashicons-yes-alt"></span>
                        <span><?php echo self::esc(__('Đã xem hết', 'lx-landing')); ?> (<span id="lx-orders-unseen-count-pill"><?php echo (int) $unread_count; ?></span>)</span>
                    </button>

                    <a href="#" id="lx-orders-export-csv-btn" class="lx-ord-ctl-btn lx-ord-export-btn" title="<?php echo self::esc(__('Xuất danh sách đơn hàng đang lọc ra file Excel CSV', 'lx-landing')); ?>">
                        <span class="dashicons dashicons-download"></span>
                        <span><?php echo self::esc(__('Xuất CSV', 'lx-landing')); ?></span>
                    </a>

                    <?php if ($stats_enabled) : ?>
                        <button type="button" id="lx-orders-toggle-charts" class="lx-ord-ctl-btn" aria-expanded="false" title="<?php echo self::esc(__('Hiện / Ẩn biểu đồ chi tiết', 'lx-landing')); ?>">
                            <span class="dashicons dashicons-chart-line"></span>
                            <span><?php echo self::esc(__('Biểu đồ', 'lx-landing')); ?></span>
                        </button>

                        <button type="button" id="lx-orders-toggle-panel" class="lx-ord-ctl-btn lx-ord-ctl-icon" aria-expanded="true" title="<?php echo self::esc(__('Thu gọn / Mở rộng báo cáo', 'lx-landing')); ?>">
                            <span class="dashicons dashicons-arrow-up-alt2"></span>
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <div id="lx-orders-live-banner" class="lx-ord-live-banner is-hidden" role="status" aria-live="polite">
                <div class="lx-ord-live-banner-text">
                    <span class="dashicons dashicons-megaphone"></span>
                    <span id="lx-orders-live-banner-msg"></span>
                </div>
                <div class="lx-ord-live-banner-actions">
                    <button type="button" id="lx-orders-apply-pending" class="lx-ord-btn lx-ord-btn-next">
                        <?php echo self::esc(__('Cập nhật bảng ngay', 'lx-landing')); ?>
                    </button>
                    <button type="button" id="lx-orders-dismiss-banner" class="lx-ord-btn" aria-label="<?php echo self::esc(__('Ẩn thông báo', 'lx-landing')); ?>">
                        <?php echo self::esc(__('Để sau', 'lx-landing')); ?>
                    </button>
                </div>
            </div>

            <?php if ($stats_enabled) : ?>
            <div id="lx-orders-report-body" class="lx-ord-report-body">
                <?php
                $need_act_cnt = isset($kpis['needActionCount']) ? (int) $kpis['needActionCount'] : 0;
                $wc_notice_stats = $this->get_wc_order_status_counts();
                $grab_fail_cnt = isset($wc_notice_stats['by_status']['grab-failed']) ? (int) $wc_notice_stats['by_status']['grab-failed'] : 0;
                $failed_cnt    = isset($wc_notice_stats['by_status']['failed']) ? (int) $wc_notice_stats['by_status']['failed'] : 0;
                if ($unread_count > 0 || $need_act_cnt > 0 || $grab_fail_cnt > 0 || $failed_cnt > 0) :
                ?>
                    <div class="lx-jp-notice-strip" role="region" aria-label="<?php echo self::esc(__('Thông báo vận hành', 'lx-landing')); ?>">
                        <span class="lx-jp-notice-badge"><?php echo self::esc(__('Cần chú ý', 'lx-landing')); ?></span>
                        <div class="lx-jp-notice-items">
                            <?php if ($unread_count > 0) : ?>
                                <a href="<?php echo self::esc($base_orders_url); ?>" class="lx-jp-notice-link is-urgent">
                                    <?php echo self::esc(sprintf(__('%d đơn mới', 'lx-landing'), $unread_count)); ?>
                                </a>
                            <?php endif; ?>
                            <?php if ($need_act_cnt > 0) : ?>
                                <a href="<?php echo self::esc(add_query_arg('status', 'wc-processing', $base_orders_url)); ?>" class="lx-jp-notice-link is-warn">
                                    <?php echo self::esc(sprintf(__('%d chờ xử lý', 'lx-landing'), $need_act_cnt)); ?>
                                </a>
                            <?php endif; ?>
                            <?php if ($grab_fail_cnt > 0) : ?>
                                <a href="<?php echo self::esc(add_query_arg('status', 'wc-grab-failed', $base_orders_url)); ?>" class="lx-jp-notice-link is-urgent">
                                    <?php echo self::esc(sprintf(__('%d giao thất bại', 'lx-landing'), $grab_fail_cnt)); ?>
                                </a>
                            <?php endif; ?>
                            <?php if ($failed_cnt > 0) : ?>
                                <a href="<?php echo self::esc(add_query_arg('status', 'wc-failed', $base_orders_url)); ?>" class="lx-jp-notice-link is-urgent">
                                    <?php echo self::esc(sprintf(__('%d thất bại', 'lx-landing'), $failed_cnt)); ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Bento KPI Grid (Japanese Color-Coded Bento Box Layout) -->
                <div class="lx-ord-kpi-grid">
                    <div class="lx-ord-kpi-card lx-kpi-revenue">
                        <div class="lx-kpi-head">
                            <span class="lx-kpi-title-wrap">
                                <span class="lx-kpi-ico"><span class="dashicons dashicons-chart-line"></span></span>
                                <span class="lx-kpi-label"><?php echo self::esc(__('Doanh thu ước tính', 'lx-landing')); ?></span>
                            </span>
                            <span class="lx-kpi-delta" id="lx-kpi-rev-delta"></span>
                        </div>
                        <div class="lx-kpi-value" id="lx-kpi-gross-rev"><?php echo self::esc($kpis['grossRevenueFmt']); ?></div>
                        <div class="lx-kpi-sub">
                            <?php echo self::esc(__('Thực thu hoàn thành:', 'lx-landing')); ?>
                            <strong id="lx-kpi-comp-rev"><?php echo self::esc($kpis['completedRevenueFmt']); ?></strong>
                        </div>
                    </div>

                    <a href="<?php echo self::esc($base_orders_url); ?>" class="lx-ord-kpi-card lx-kpi-orders">
                        <div class="lx-kpi-head">
                            <span class="lx-kpi-title-wrap">
                                <span class="lx-kpi-ico"><span class="dashicons dashicons-cart"></span></span>
                                <span class="lx-kpi-label"><?php echo self::esc(__('Tổng đơn hàng', 'lx-landing')); ?></span>
                            </span>
                            <span class="lx-kpi-delta" id="lx-kpi-ord-delta"></span>
                        </div>
                        <div class="lx-kpi-value" id="lx-kpi-total-orders"><?php echo self::esc($kpis['totalOrders']); ?></div>
                        <div class="lx-kpi-sub">
                            <?php echo self::esc(__('Hôm nay:', 'lx-landing')); ?>
                            <strong id="lx-kpi-today-orders"><?php echo self::esc($kpis['todayOrders']); ?></strong>
                            &middot; <?php echo self::esc(__('TB:', 'lx-landing')); ?>
                            <strong id="lx-kpi-aov"><?php echo self::esc($kpis['aovFmt']); ?></strong>
                        </div>
                    </a>

                    <a href="<?php echo self::esc(add_query_arg('status', 'wc-processing', $base_orders_url)); ?>" class="lx-ord-kpi-card lx-kpi-action">
                        <div class="lx-kpi-head">
                            <span class="lx-kpi-title-wrap">
                                <span class="lx-kpi-ico"><span class="dashicons dashicons-warning"></span></span>
                                <span class="lx-kpi-label"><?php echo self::esc(__('Cần xử lý ngay', 'lx-landing')); ?></span>
                            </span>
                            <span class="lx-kpi-pill is-warn"><?php echo self::esc(__('Ưu tiên', 'lx-landing')); ?></span>
                        </div>
                        <div class="lx-kpi-value" id="lx-kpi-need-action"><?php echo self::esc($kpis['needActionCount']); ?></div>
                        <div class="lx-kpi-sub">
                            <span id="lx-kpi-processing"><?php echo self::esc($kpis['processingCount']); ?></span> <?php echo self::esc(__('đang xử lý', 'lx-landing')); ?>
                            &middot;
                            <span id="lx-kpi-pending"><?php echo self::esc($kpis['pendingHoldCount']); ?></span> <?php echo self::esc(__('chờ TT', 'lx-landing')); ?>
                        </div>
                    </a>

                    <a href="<?php echo self::esc(add_query_arg('status', 'wc-delivering', $base_orders_url)); ?>" class="lx-ord-kpi-card lx-kpi-delivering">
                        <div class="lx-kpi-head">
                            <span class="lx-kpi-title-wrap">
                                <span class="lx-kpi-ico"><span class="dashicons dashicons-migrate"></span></span>
                                <span class="lx-kpi-label"><?php echo self::esc(__('Đang giao hàng', 'lx-landing')); ?></span>
                            </span>
                            <span class="lx-kpi-pill is-info"><?php echo self::esc(__('Vận chuyển', 'lx-landing')); ?></span>
                        </div>
                        <div class="lx-kpi-value" id="lx-kpi-delivering"><?php echo self::esc($kpis['deliveringCount']); ?></div>
                        <div class="lx-kpi-sub">
                            <?php echo self::esc(__('Giá trị đang giao:', 'lx-landing')); ?>
                            <strong id="lx-kpi-delivering-amt"><?php echo self::esc($kpis['deliveringAmountFmt']); ?></strong>
                        </div>
                    </a>

                    <a href="<?php echo self::esc(add_query_arg('status', 'wc-completed', $base_orders_url)); ?>" class="lx-ord-kpi-card lx-kpi-completed">
                        <div class="lx-kpi-head">
                            <span class="lx-kpi-title-wrap">
                                <span class="lx-kpi-ico"><span class="dashicons dashicons-yes-alt"></span></span>
                                <span class="lx-kpi-label"><?php echo self::esc(__('Hoàn thành', 'lx-landing')); ?></span>
                            </span>
                            <span class="lx-kpi-pill is-ok" id="lx-kpi-comp-rate"><?php echo self::esc($kpis['completionRate']); ?>%</span>
                        </div>
                        <div class="lx-kpi-value" id="lx-kpi-completed"><?php echo self::esc($kpis['completedCount']); ?></div>
                        <div class="lx-kpi-sub">
                            <?php echo self::esc(__('Hủy / Hoàn:', 'lx-landing')); ?>
                            <strong id="lx-kpi-cancelled"><?php echo self::esc($kpis['cancelledCount']); ?></strong>
                        </div>
                    </a>
                </div>

                <!-- Visual Charts & Breakdowns Row (Collapsed by default to keep Orders table above the fold) -->
                <div id="lx-orders-charts-row" class="lx-ord-charts-grid is-hidden">
                    <div class="lx-ord-panel lx-ord-chart-panel">
                        <div class="lx-ord-panel-head is-head-navy">
                            <div class="lx-ord-panel-title-wrap">
                                <span class="lx-ord-head-bar"></span>
                                <span class="dashicons dashicons-analytics lx-ord-head-ico"></span>
                                <div>
                                    <h3><?php echo self::esc(__('Biểu đồ xu hướng theo ngày', 'lx-landing')); ?></h3>
                                    <span class="lx-ord-panel-sub" id="lx-chart-period-label"><?php echo self::esc($initial_report['periodLabel']); ?></span>
                                </div>
                            </div>
                            <div class="lx-ord-chart-head-right">
                                <span class="lx-ord-mini-badge" id="lx-ord-chart-peak"></span>
                                <span class="lx-ord-mini-badge is-soft" id="lx-ord-chart-avg"></span>
                                <div class="lx-ord-chart-switch">
                                    <button type="button" class="lx-chart-metric-btn is-active" data-metric="revenue"><?php echo self::esc(__('Doanh thu', 'lx-landing')); ?></button>
                                    <button type="button" class="lx-chart-metric-btn" data-metric="orders"><?php echo self::esc(__('Số đơn', 'lx-landing')); ?></button>
                                </div>
                            </div>
                        </div>
                        <div class="lx-ord-panel-body">
                            <div id="lx-orders-svg-chart" class="lx-ord-svg-chart"></div>
                        </div>
                    </div>

                    <div class="lx-ord-panel lx-ord-breakdown-panel">
                        <div class="lx-ord-panel-head is-head-blue">
                            <div class="lx-ord-panel-title-wrap">
                                <span class="lx-ord-head-bar"></span>
                                <span class="dashicons dashicons-shield-alt lx-ord-head-ico"></span>
                                <h3><?php echo self::esc(__('Phương thức thanh toán', 'lx-landing')); ?></h3>
                            </div>
                        </div>
                        <div class="lx-ord-panel-body">
                            <div id="lx-orders-payment-bar"></div>
                            <div id="lx-orders-payment-list" class="lx-ord-payment-list"></div>
                        </div>
                    </div>

                    <div class="lx-ord-panel lx-ord-top-panel">
                        <div class="lx-ord-panel-head is-head-green">
                            <div class="lx-ord-panel-title-wrap">
                                <span class="lx-ord-head-bar"></span>
                                <span class="dashicons dashicons-star-filled lx-ord-head-ico"></span>
                                <h3><?php echo self::esc(__('Top sản phẩm bán chạy', 'lx-landing')); ?></h3>
                            </div>
                        </div>
                        <div class="lx-ord-panel-body">
                            <div id="lx-orders-top-products" class="lx-ord-top-list"></div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Slide-Over Quick Detail Drawer -->
        <div id="lx-order-drawer" class="lx-ord-drawer" aria-hidden="true">
            <div class="lx-ord-drawer-backdrop"></div>
            <div class="lx-ord-drawer-panel" role="dialog" aria-modal="true" aria-labelledby="lx-drawer-title">
                <div class="lx-ord-drawer-header">
                    <div class="lx-ord-drawer-title-wrap">
                        <div class="lx-ord-drawer-nav">
                            <button type="button" id="lx-drawer-prev" class="lx-ord-nav-btn" title="<?php echo self::esc(__('Đơn trước trong danh sách', 'lx-landing')); ?>">
                                <span class="dashicons dashicons-arrow-left-alt2"></span>
                            </button>
                            <button type="button" id="lx-drawer-next" class="lx-ord-nav-btn" title="<?php echo self::esc(__('Đơn tiếp theo trong danh sách', 'lx-landing')); ?>">
                                <span class="dashicons dashicons-arrow-right-alt2"></span>
                            </button>
                        </div>
                        <div>
                            <div class="lx-ord-drawer-top-meta">
                                <h2 id="lx-drawer-title"><?php echo self::esc(__('Chi tiết đơn hàng', 'lx-landing')); ?></h2>
                                <span id="lx-drawer-status-badge" class="lx-ord-status-badge"></span>
                                <span id="lx-drawer-source-badge" class="lx-ord-source-badge"></span>
                            </div>
                            <div id="lx-drawer-subtitle" class="lx-ord-drawer-subtitle"></div>
                        </div>
                    </div>
                    <button type="button" id="lx-drawer-close" class="lx-ord-drawer-close" aria-label="<?php echo self::esc(__('Đóng', 'lx-landing')); ?>">
                        <span class="dashicons dashicons-no-alt"></span>
                    </button>
                </div>

                <div class="lx-ord-drawer-toolbar" id="lx-drawer-toolbar">
                    <div class="lx-ord-drawer-status-ctl">
                        <label for="lx-drawer-status-select"><?php echo self::esc(__('Trạng thái:', 'lx-landing')); ?></label>
                        <select id="lx-drawer-status-select"></select>
                        <button type="button" id="lx-drawer-status-save" class="button button-primary button-small">
                            <?php echo self::esc(__('Cập nhật', 'lx-landing')); ?>
                        </button>
                    </div>
                    <div class="lx-ord-drawer-quick-links">
                        <a href="#" id="lx-drawer-print-btn" target="_blank" class="button button-small" title="<?php echo self::esc(__('In hóa đơn', 'lx-landing')); ?>">
                            <span class="dashicons dashicons-printer"></span>
                            <?php echo self::esc(__('In', 'lx-landing')); ?>
                        </a>
                        <button type="button" id="lx-drawer-copy-btn" class="button button-small" title="<?php echo self::esc(__('Sao chép thông tin giao hàng', 'lx-landing')); ?>">
                            <span class="dashicons dashicons-admin-page"></span>
                            <?php echo self::esc(__('Copy', 'lx-landing')); ?>
                        </button>
                        <a href="#" id="lx-drawer-edit-btn" class="button button-small" title="<?php echo self::esc(__('Mở trang sửa đơn hàng đầy đủ', 'lx-landing')); ?>">
                            <span class="dashicons dashicons-edit"></span>
                            <?php echo self::esc(__('Sửa', 'lx-landing')); ?>
                        </a>
                    </div>
                </div>

                <div class="lx-ord-drawer-tabs" role="tablist">
                    <button type="button" class="lx-drawer-tab is-active" data-tab="overview"><?php echo self::esc(__('Tổng quan & Sản phẩm', 'lx-landing')); ?></button>
                    <button type="button" class="lx-drawer-tab" data-tab="notes">
                        <?php echo self::esc(__('Ghi chú xử lý', 'lx-landing')); ?>
                        <span class="lx-tab-count" id="lx-drawer-notes-count">0</span>
                    </button>
                    <button type="button" class="lx-drawer-tab" data-tab="history">
                        <?php echo self::esc(__('Lịch sử khách & Log', 'lx-landing')); ?>
                        <span class="lx-tab-count" id="lx-drawer-history-count">0</span>
                    </button>
                    <button type="button" class="lx-drawer-tab" data-tab="vietqr">
                        <?php echo self::esc(__('QR thanh toán', 'lx-landing')); ?>
                    </button>
                </div>

                <div class="lx-ord-drawer-body" id="lx-drawer-body">
                    <div class="lx-ord-drawer-loading">
                        <span class="spinner is-active"></span>
                        <span><?php echo self::esc(__('Đang tải chi tiết đơn hàng...', 'lx-landing')); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <div id="lx-status-popover" class="lx-ord-status-popover" aria-hidden="true"></div>
        <div id="lx-more-actions-popover" class="lx-ord-more-popover" aria-hidden="true"></div>
        <div id="lx-orders-toast-wrap" class="lx-ord-toast-wrap" aria-live="polite"></div>

        <div id="lx-orders-screen-loader" class="lx-ord-screen-loader" role="status" aria-live="assertive" aria-hidden="true">
            <div class="lx-ord-screen-loader-card">
                <span class="lx-ord-screen-loader-spinner" aria-hidden="true"></span>
                <span class="lx-ord-screen-loader-text"><?php echo self::esc(__('Đang cập nhật trạng thái đơn hàng...', 'lx-landing')); ?></span>
            </div>
        </div>

        <div id="lx-orders-sticky-alert" class="lx-ord-sticky-alert" role="dialog" aria-modal="true" aria-labelledby="lx-sticky-alert-title" aria-hidden="true">
            <div class="lx-sticky-alert-backdrop"></div>
            <div class="lx-sticky-alert-card">
                <div class="lx-sticky-alert-head">
                    <div class="lx-sticky-alert-title-wrap">
                        <span class="lx-sticky-alert-icon dashicons dashicons-megaphone" aria-hidden="true"></span>
                        <div>
                            <strong id="lx-sticky-alert-title"></strong>
                            <div class="lx-sticky-alert-sub" id="lx-sticky-alert-sub"></div>
                        </div>
                    </div>
                    <button type="button" id="lx-sticky-alert-close" class="lx-sticky-alert-close" aria-label="<?php echo self::esc(__('Đóng thông báo', 'lx-landing')); ?>" title="<?php echo self::esc(__('Đóng thông báo', 'lx-landing')); ?>">
                        <span class="dashicons dashicons-no-alt"></span>
                    </button>
                </div>
                <div id="lx-sticky-alert-list" class="lx-sticky-alert-list"></div>
                <div class="lx-sticky-alert-foot">
                    <span class="lx-sticky-alert-hint">
                        <?php echo self::esc(__('Click ra ngoài nền tối hoặc bấm phím bất kỳ để đóng thông báo', 'lx-landing')); ?>
                    </span>
                    <button type="button" id="lx-sticky-alert-done" class="lx-sticky-alert-done-btn">
                        <?php echo self::esc(__('Đã xem & Tiếp tục', 'lx-landing')); ?>
                    </button>
                </div>
            </div>
        </div>

        <?php
        $today_ymd   = wp_date('Y-m-d');
        $q_status    = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : '';
        $q_pay_type  = isset($_GET['lx_payment_type']) ? sanitize_key(wp_unslash($_GET['lx_payment_type'])) : '';
        $q_pay_stat  = isset($_GET['lx_payment_status']) ? sanitize_key(wp_unslash($_GET['lx_payment_status'])) : '';
        $q_special   = isset($_GET['lx_special_filter']) ? sanitize_key(wp_unslash($_GET['lx_special_filter'])) : '';
        $q_from      = isset($_GET['lx_date_from']) ? sanitize_text_field(wp_unslash($_GET['lx_date_from'])) : '';
        $q_to        = isset($_GET['lx_date_to']) ? sanitize_text_field(wp_unslash($_GET['lx_date_to'])) : '';
        $is_all_tab  = ($q_status === '' || $q_status === 'all') && $q_pay_type === '' && $q_pay_stat === '' && $q_special === '' && $q_from === '' && $q_to === '';

        $quick_links = array(
            array(
                'label'  => __('Tất cả', 'lx-landing'),
                'url'    => $base_orders_url,
                'active' => $is_all_tab,
                'cls'    => '',
            ),
            array(
                'label'  => __('Đang xử lý', 'lx-landing'),
                'url'    => add_query_arg('status', 'wc-processing', $base_orders_url),
                'active' => ($q_status === 'wc-processing' || $q_status === 'processing'),
                'cls'    => '',
            ),
            array(
                'label'  => __('Đang giao', 'lx-landing'),
                'url'    => add_query_arg('status', 'wc-delivering', $base_orders_url),
                'active' => ($q_status === 'wc-delivering' || $q_status === 'delivering'),
                'cls'    => '',
            ),
            array(
                'label'  => __('Hoàn thành', 'lx-landing'),
                'url'    => add_query_arg('status', 'wc-completed', $base_orders_url),
                'active' => ($q_status === 'wc-completed' || $q_status === 'completed'),
                'cls'    => '',
            ),
            array(
                'label'  => __('Giao thất bại', 'lx-landing'),
                'url'    => add_query_arg('status', 'wc-grab-failed', $base_orders_url),
                'active' => ($q_status === 'wc-grab-failed' || $q_status === 'grab-failed'),
                'cls'    => 'is-warn-tab',
            ),
            array(
                'label'  => __('Có VAT', 'lx-landing'),
                'url'    => add_query_arg('lx_special_filter', 'has_vat', $base_orders_url),
                'active' => ($q_special === 'has_vat'),
                'cls'    => '',
            ),
            array(
                'label'  => __('Hôm nay', 'lx-landing'),
                'url'    => add_query_arg(array('lx_date_from' => $today_ymd, 'lx_date_to' => $today_ymd), $base_orders_url),
                'active' => ($q_from === $today_ymd && $q_to === $today_ymd),
                'cls'    => '',
            ),
        );
        ?>
        <div id="lx-ord-quick-tags" class="lx-jp-quick-tags" aria-label="<?php echo self::esc(__('Lọc nhanh theo trạng thái', 'lx-landing')); ?>">
            <?php foreach ($quick_links as $ql) : ?>
                <a href="<?php echo self::esc($ql['url']); ?>" class="lx-jp-qt-pill<?php echo $ql['cls'] ? ' ' . self::esc($ql['cls']) : ''; ?><?php echo $ql['active'] ? ' is-active' : ''; ?>">
                    <?php echo self::esc($ql['label']); ?>
                </a>
            <?php endforeach; ?>
        </div>

        <script>
        (function() {
            function placeBars() {
                var dash = document.getElementById('lx-orders-dashboard');
                var headerEnd = document.querySelector('#wpbody-content .wrap > hr.wp-header-end');
                if (dash && headerEnd && headerEnd.parentNode) {
                    headerEnd.parentNode.insertBefore(dash, headerEnd.nextSibling);
                }
            }
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', placeBars);
            } else {
                placeBars();
            }
        })();
        </script>
        <?php
    }

    /**
     * Collect all known online payment gateway IDs (built-in + registered adapters).
     *
     * @return string[]
     */
    private function get_online_gateway_ids()
    {
        $online_methods = array('vnpay', 'momo', 'zalopay', 'stripe', 'mock', 'lx_wallet', 'onepay', 'paypal', 'payos', 'sepay');
        if (class_exists('LX_Payment_Service')) {
            $type_map = LX_Payment_Service::instance()->get_registry()->get_type_map();
            foreach ($type_map as $gw_id => $gw_type) {
                if ($gw_type === 'online' && !in_array($gw_id, $online_methods, true)) {
                    $online_methods[] = $gw_id;
                }
            }
        }
        return $online_methods;
    }

    /**
     * Count online payment gateway orders grouped by canonical Payment Gateway status.
     * Excludes COD and Offline orders strictly.
     *
     * @return array{total: int, by_status: array<string, int>}
     */
    private function get_online_gateway_status_counts()
    {
        $counts = array();
        if (class_exists('LX_Payment_Status_Manager')) {
            foreach (LX_Payment_Status_Manager::get_status_codes() as $code) {
                $counts[$code] = 0;
            }
        }
        $total = 0;

        if (!$this->is_hpos_enabled()) {
            return array('total' => $total, 'by_status' => $counts);
        }

        global $wpdb;
        $orders_table = $wpdb->prefix . 'wc_orders';
        $meta_table   = $wpdb->prefix . 'wc_orders_meta';
        $op_table     = $wpdb->prefix . 'wc_order_operational_data';
        $tx_table     = $wpdb->prefix . 'lx_payment_transactions';
        $has_tx_table = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tx_table)) === $tx_table);

        $online_methods = $this->get_online_gateway_ids();
        $online_in      = implode(',', array_map(function ($m) use ($wpdb) { return $wpdb->prepare('%s', $m); }, $online_methods));

        $tx_select = $has_tx_table
            ? "(SELECT COUNT(*) FROM {$tx_table} lx_tx WHERE lx_tx.order_id = o.id AND lx_tx.payment_type = 'online')"
            : '0';

        $sql = "SELECT
                    o.id,
                    o.status,
                    LOWER(o.payment_method) AS payment_method,
                    op.date_paid_gmt,
                    (SELECT m1.meta_value FROM {$meta_table} m1 WHERE m1.order_id = o.id AND m1.meta_key = '_lx_payment_type' LIMIT 1) AS lx_type,
                    (SELECT m2.meta_value FROM {$meta_table} m2 WHERE m2.order_id = o.id AND m2.meta_key = '_lx_payment_status' LIMIT 1) AS lx_status,
                    {$tx_select} AS online_tx_cnt
                FROM {$orders_table} o
                LEFT JOIN {$op_table} op ON op.order_id = o.id
                WHERE o.type = 'shop_order'
                  AND o.status NOT IN ('trash', 'auto-draft', 'wc-checkout-draft')";

        $rows = $wpdb->get_results($sql);
        if (!is_array($rows)) {
            return array('total' => $total, 'by_status' => $counts);
        }

        foreach ($rows as $row) {
            $lx_type   = trim((string) ($row->lx_type ?? ''));
            $is_online = ($lx_type === 'online')
                || ((int) ($row->online_tx_cnt ?? 0) > 0)
                || ($lx_type === '' && in_array((string) $row->payment_method, $online_methods, true));

            if (!$is_online) {
                continue;
            }

            $total++;
            $lx_status = class_exists('LX_Payment_Status_Manager')
                ? LX_Payment_Status_Manager::normalize((string) ($row->lx_status ?? ''))
                : null;

            if ($lx_status === null) {
                if (!empty($row->date_paid_gmt)) {
                    $lx_status = 'paid';
                } elseif ($row->status === 'wc-refunded') {
                    $lx_status = 'refunded';
                } elseif ($row->status === 'wc-cancelled') {
                    $lx_status = 'cancelled';
                } elseif ($row->status === 'wc-failed') {
                    $lx_status = 'failed';
                } else {
                    $lx_status = 'pending';
                }
            }

            if (isset($counts[$lx_status])) {
                $counts[$lx_status]++;
            }
        }

        return array('total' => $total, 'by_status' => $counts);
    }

    /**
     * Classify a clean WC order status slug into 'general', 'shipping', or 'payment'.
     *
     * @param string $clean_slug Order status slug without 'wc-' prefix.
     * @return string 'general'|'shipping'|'payment'
     */
    private function classify_order_status_group($clean_slug)
    {
        $slug = strtolower(trim((string) $clean_slug));
        if (strpos($slug, 'wc-') === 0) {
            $slug = substr($slug, 3);
        }

        if (
            (class_exists('LX_Payment_Order_Statuses') && LX_Payment_Order_Statuses::is_payment_wc_status($slug))
            || strpos($slug, 'pay-') === 0
        ) {
            return 'payment';
        }

        $shipping_exact = array('delivering', 'grab-shipping', 'grab-delivered', 'grab-failed');
        if (
            in_array($slug, $shipping_exact, true)
            || strpos($slug, 'grab-') === 0
            || strpos($slug, 'ship-') === 0
            || strpos($slug, 'delivery-') === 0
            || strpos($slug, 'ghn-') === 0
            || strpos($slug, 'ghtk-') === 0
        ) {
            return 'shipping';
        }

        return 'general';
    }

    /**
     * Count orders by WooCommerce order status for the General & Shipping rows.
     *
     * @return array{total: int, by_status: array<string, int>}
     */
    private function get_wc_order_status_counts()
    {
        $counts = array();
        foreach (wc_get_order_statuses() as $slug => $label) {
            $clean          = strpos($slug, 'wc-') === 0 ? substr($slug, 3) : $slug;
            $counts[$clean] = 0;
        }
        $total = 0;

        if ($this->is_hpos_enabled()) {
            global $wpdb;
            $orders_table = $wpdb->prefix . 'wc_orders';
            $rows = $wpdb->get_results(
                "SELECT status, COUNT(*) AS cnt
                 FROM {$orders_table}
                 WHERE type = 'shop_order'
                   AND status NOT IN ('trash', 'auto-draft')
                 GROUP BY status"
            );
            if (is_array($rows)) {
                foreach ($rows as $row) {
                    $clean = strpos((string) $row->status, 'wc-') === 0 ? substr((string) $row->status, 3) : (string) $row->status;
                    $cnt   = (int) $row->cnt;
                    if (isset($counts[$clean])) {
                        $counts[$clean] = $cnt;
                    }
                    if ($clean !== 'checkout-draft') {
                        $total += $cnt;
                    }
                }
            }
        }

        return array('total' => $total, 'by_status' => $counts);
    }

    /**
     * Render compact 3-row grouped status strip: Chung | Giao hàng | Gateway.
     *
     * @return string
     */
    private function render_gateway_status_bar_html()
    {
        $wc_statuses = wc_get_order_statuses();
        $wc_stats    = $this->get_wc_order_status_counts();
        $base_url    = admin_url('admin.php?page=wc-orders');

        $cur_wc_status = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : '';
        $cur_wc_clean  = strpos($cur_wc_status, 'wc-') === 0 ? substr($cur_wc_status, 3) : $cur_wc_status;
        $cur_pay_type  = isset($_GET['lx_payment_type']) ? sanitize_key(wp_unslash($_GET['lx_payment_type'])) : '';
        $cur_pay_stat  = isset($_GET['lx_payment_status']) ? sanitize_key(wp_unslash($_GET['lx_payment_status'])) : '';

        $general_items  = array();
        $shipping_items = array();
        foreach ($wc_statuses as $slug => $label) {
            $clean = strpos($slug, 'wc-') === 0 ? substr($slug, 3) : $slug;
            $grp   = $this->classify_order_status_group($clean);
            if ($grp === 'general') {
                $general_items[$clean] = $label;
            } elseif ($grp === 'shipping') {
                $shipping_items[$clean] = $label;
            }
        }

        $is_all_orders = ($cur_wc_clean === '' || $cur_wc_clean === 'all') && $cur_pay_type === '' && $cur_pay_stat === '';

        $gw_stats    = class_exists('LX_Payment_Status_Manager') ? $this->get_online_gateway_status_counts() : array('total' => 0, 'by_status' => array());
        $gw_statuses = class_exists('LX_Payment_Status_Manager') ? LX_Payment_Status_Manager::get_statuses() : array();
        $all_gw_url  = add_query_arg(array('lx_payment_type' => 'online'), $base_url);
        $is_all_gw   = ($cur_pay_type === 'online' && $cur_pay_stat === '');

        $gw_short_labels = array(
            'initiated'          => 'Khởi tạo',
            'pending'            => 'Chờ TT',
            'processing'         => 'Đang xử lý',
            'paid'               => 'Đã TT',
            'failed'             => 'Thất bại',
            'cancelled'          => 'Đã hủy',
            'expired'            => 'Hết hạn',
            'partially_refunded' => 'Hoàn 1 phần',
            'refunded'           => 'Đã hoàn',
        );

        $wc_colors = array(
            'pending'        => '#9ca3af',
            'processing'     => '#2563eb',
            'on-hold'        => '#d97706',
            'completed'      => '#16a34a',
            'cancelled'      => '#dc2626',
            'refunded'       => '#7c3aed',
            'failed'         => '#dc2626',
            'checkout-draft' => '#9ca3af',
            'delivering'     => '#0284c7',
            'grab-shipping'  => '#0284c7',
            'grab-delivered' => '#16a34a',
            'grab-failed'    => '#dc2626',
        );

        $urgent_slugs = array('cancelled', 'failed', 'grab-failed', 'expired');
        ob_start();
        ?>
        <div id="lx-gateway-status-bar" class="lx-ord-gw-bar lx-ord-grouped-bar" aria-label="<?php echo self::esc(__('Lọc theo nhóm trạng thái đơn hàng', 'lx-landing')); ?>">
            <div class="lx-ord-grp-row" data-group="general">
                <span class="lx-ord-gw-bar-label is-grp-general"><?php echo self::esc(__('Đơn hàng', 'lx-landing')); ?></span>
                <div class="lx-ord-gw-pills">
                    <a href="<?php echo self::esc($base_url); ?>" class="lx-ord-gw-pill<?php echo $is_all_orders ? ' is-active' : ''; ?><?php echo ((int) $wc_stats['total'] === 0) ? ' is-zero' : ' has-count'; ?>">
                        <span><?php echo self::esc(__('Tất cả', 'lx-landing')); ?></span>
                        <span class="lx-ord-gw-count"><?php echo (int) $wc_stats['total']; ?></span>
                    </a>
                    <?php foreach ($general_items as $clean => $label) :
                        $cnt       = isset($wc_stats['by_status'][$clean]) ? (int) $wc_stats['by_status'][$clean] : 0;
                        $is_active = ($cur_wc_clean === $clean && $cur_pay_stat === '');
                        $is_urgent = ($cnt > 0 && in_array($clean, $urgent_slugs, true));
                        $url       = add_query_arg(array('status' => 'wc-' . $clean), $base_url);
                        $color     = isset($wc_colors[$clean]) ? $wc_colors[$clean] : '#64748b';
                    ?>
                        <a href="<?php echo self::esc($url); ?>"
                           class="lx-ord-gw-pill<?php echo $is_active ? ' is-active' : ''; ?><?php echo $cnt > 0 ? ' has-count' : ' is-zero'; ?><?php echo $is_urgent ? ' is-urgent' : ''; ?>"
                           style="--lx-gw-color: <?php echo self::esc($color); ?>;">
                            <span class="lx-ord-gw-dot"></span>
                            <span><?php echo self::esc($label); ?></span>
                            <span class="lx-ord-gw-count"><?php echo $cnt; ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php if (!empty($shipping_items)) : ?>
            <div class="lx-ord-grp-row" data-group="shipping">
                <span class="lx-ord-gw-bar-label is-grp-shipping"><?php echo self::esc(__('Giao hàng', 'lx-landing')); ?></span>
                <div class="lx-ord-gw-pills">
                    <?php foreach ($shipping_items as $clean => $label) :
                        $cnt       = isset($wc_stats['by_status'][$clean]) ? (int) $wc_stats['by_status'][$clean] : 0;
                        $is_active = ($cur_wc_clean === $clean && $cur_pay_stat === '');
                        $is_urgent = ($cnt > 0 && in_array($clean, $urgent_slugs, true));
                        $url       = add_query_arg(array('status' => 'wc-' . $clean), $base_url);
                        $color     = isset($wc_colors[$clean]) ? $wc_colors[$clean] : '#0284c7';
                    ?>
                        <a href="<?php echo self::esc($url); ?>"
                           class="lx-ord-gw-pill<?php echo $is_active ? ' is-active' : ''; ?><?php echo $cnt > 0 ? ' has-count' : ' is-zero'; ?><?php echo $is_urgent ? ' is-urgent' : ''; ?>"
                           style="--lx-gw-color: <?php echo self::esc($color); ?>;">
                            <span class="lx-ord-gw-dot"></span>
                            <span><?php echo self::esc($label); ?></span>
                            <span class="lx-ord-gw-count"><?php echo $cnt; ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($gw_statuses)) : ?>
            <div class="lx-ord-grp-row" data-group="payment">
                <span class="lx-ord-gw-bar-label is-grp-payment"><?php echo self::esc(__('Gateway', 'lx-landing')); ?></span>
                <div class="lx-ord-gw-pills">
                    <a href="<?php echo self::esc($all_gw_url); ?>" class="lx-ord-gw-pill<?php echo $is_all_gw ? ' is-active' : ''; ?><?php echo ((int) $gw_stats['total'] === 0) ? ' is-zero' : ' has-count'; ?>">
                        <span><?php echo self::esc(__('Tất cả', 'lx-landing')); ?></span>
                        <span class="lx-ord-gw-count"><?php echo (int) $gw_stats['total']; ?></span>
                    </a>
                    <?php foreach ($gw_statuses as $code => $meta) :
                        $cnt       = isset($gw_stats['by_status'][$code]) ? (int) $gw_stats['by_status'][$code] : 0;
                        $is_active = ($cur_pay_stat === $code);
                        $is_urgent = ($cnt > 0 && in_array($code, $urgent_slugs, true));
                        $url       = add_query_arg(array('lx_payment_type' => 'online', 'lx_payment_status' => $code), $base_url);
                        $label     = isset($gw_short_labels[$code]) ? $gw_short_labels[$code] : $meta['label'];
                        $color     = (string) $meta['badge_color'];
                    ?>
                        <a href="<?php echo self::esc($url); ?>"
                           class="lx-ord-gw-pill<?php echo $is_active ? ' is-active' : ''; ?><?php echo $cnt > 0 ? ' has-count' : ' is-zero'; ?><?php echo $is_urgent ? ' is-urgent' : ''; ?>"
                           style="--lx-gw-color: <?php echo self::esc($color); ?>;"
                           title="<?php echo self::esc($meta['label'] . ' (' . $code . ')'); ?>">
                            <span class="lx-ord-gw-dot"></span>
                            <span><?php echo self::esc($label); ?></span>
                            <span class="lx-ord-gw-count"><?php echo $cnt; ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * AJAX: Return refreshed report analytics for selected period.
     */
    public function ajax_report_data()
    {
        check_ajax_referer('lx_orders_dashboard_nonce', 'security');
        if (!current_user_can('edit_shop_orders')) {
            wp_send_json_error(array('message' => __('Bạn không có quyền truy cập.', 'lx-landing')), 403);
        }

        $period    = isset($_POST['period']) ? sanitize_key(wp_unslash($_POST['period'])) : '30days';
        $date_from = isset($_POST['date_from']) ? sanitize_text_field(wp_unslash($_POST['date_from'])) : '';
        $date_to   = isset($_POST['date_to']) ? sanitize_text_field(wp_unslash($_POST['date_to'])) : '';

        $data = $this->get_report_data($period, $date_from, $date_to);
        wp_send_json_success($data);
    }

    /**
     * AJAX: Fetch comprehensive quick-detail payload for an order.
     */
    public function ajax_quick_detail()
    {
        check_ajax_referer('lx_orders_dashboard_nonce', 'security');
        if (!current_user_can('edit_shop_orders')) {
            wp_send_json_error(array('message' => __('Bạn không có quyền xem đơn hàng.', 'lx-landing')), 403);
        }

        $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
        $order    = $order_id ? wc_get_order($order_id) : false;

        if (!$order) {
            wp_send_json_error(array('message' => __('Không tìm thấy đơn hàng.', 'lx-landing')), 404);
        }

        if (function_exists('lx_mark_order_as_seen')) {
            lx_mark_order_as_seen($order_id);
        }

        $currency = $order->get_currency();
        $tz       = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');

        $created_dt = $order->get_date_created();
        $paid_dt    = $order->get_date_paid();
        $comp_dt    = $order->get_date_completed();

        $billing_name = trim($order->get_formatted_billing_full_name());
        if ($billing_name === '') {
            $billing_name = __('Khách vãng lai', 'lx-landing');
        }
        $shipping_name = trim($order->get_formatted_shipping_full_name());
        if ($shipping_name === '') {
            $shipping_name = $billing_name;
        }

        $phone       = trim((string) $order->get_billing_phone());
        $ship_phone  = trim((string) $order->get_shipping_phone());
        $active_phone = $ship_phone !== '' ? $ship_phone : $phone;
        $phone_clean = preg_replace('/[^0-9]/', '', $active_phone);

        $email       = trim((string) $order->get_billing_email());
        $customer_id = (int) $order->get_customer_id();

        $billing_addr = wp_strip_all_tags(str_replace(array('<br/>', '<br />', '<br>'), ', ', $order->get_formatted_billing_address()));
        $shipping_addr = wp_strip_all_tags(str_replace(array('<br/>', '<br />', '<br>'), ', ', $order->get_formatted_shipping_address()));
        if (trim($shipping_addr) === '') {
            $shipping_addr = $billing_addr;
        }

        // Items + current product stock
        $items_data = array();
        foreach ($order->get_items() as $item) {
            $product   = is_callable(array($item, 'get_product')) ? $item->get_product() : false;
            $qty       = (int) $item->get_quantity();
            $subtotal  = (float) $item->get_subtotal();
            $total     = (float) $item->get_total();
            $unit      = $qty > 0 ? ($subtotal / $qty) : 0;

            $thumb_url = '';
            $sku       = '';
            $stock_txt = '';
            $edit_link = '';

            if ($product) {
                $sku = (string) $product->get_sku();
                if ($product->get_image_id()) {
                    $img = wp_get_attachment_image_src($product->get_image_id(), 'thumbnail');
                    if ($img) {
                        $thumb_url = $img[0];
                    }
                }
                if ($product->managing_stock()) {
                    $stock_qty = $product->get_stock_quantity();
                    $stock_txt = __('Tồn kho:', 'lx-landing') . ' ' . ($stock_qty !== null ? $stock_qty : 0);
                } elseif ($product->is_in_stock()) {
                    $stock_txt = __('Còn hàng', 'lx-landing');
                } else {
                    $stock_txt = __('Hết hàng', 'lx-landing');
                }
                $parent_id = $product->is_type('variation') ? $product->get_parent_id() : $product->get_id();
                $edit_link = get_edit_post_link($parent_id, 'raw');
            }

            if (empty($thumb_url) && function_exists('wc_placeholder_img_src')) {
                $thumb_url = wc_placeholder_img_src('thumbnail');
            }

            $meta_parts = array();
            foreach ($item->get_formatted_meta_data('') as $meta) {
                $meta_parts[] = wp_strip_all_tags($meta->display_key . ': ' . $meta->display_value);
            }

            $items_data[] = array(
                'name'       => $item->get_name(),
                'sku'        => $sku,
                'qty'        => $qty,
                'unitPrice'  => html_entity_decode(wp_strip_all_tags(wc_price($unit, array('currency' => $currency))), ENT_QUOTES, 'UTF-8'),
                'total'      => html_entity_decode(wp_strip_all_tags(wc_price($total, array('currency' => $currency))), ENT_QUOTES, 'UTF-8'),
                'thumb'      => $thumb_url,
                'meta'       => implode(' | ', $meta_parts),
                'stock'      => $stock_txt,
                'editUrl'    => $edit_link ? $edit_link : '',
            );
        }

        // VAT invoice info
        $vat_enabled = function_exists('lx_get_order_invoice_meta') && (lx_get_order_invoice_meta($order, 'invoice_enable') === '1');
        $vat_info    = null;
        if ($vat_enabled) {
            $vat_info = array(
                'companyName'    => lx_get_order_invoice_meta($order, 'company_name'),
                'taxCode'        => lx_get_order_invoice_meta($order, 'tax_code'),
                'companyAddress' => lx_get_order_invoice_meta($order, 'company_address'),
                'companyEmail'   => lx_get_order_invoice_meta($order, 'company_email'),
                'companyPhone'   => lx_get_order_invoice_meta($order, 'company_phone'),
            );
        }

        // CF7 Source info
        $created_via = $order->get_created_via();
        $cf7_info    = null;
        if ($created_via === 'contact_form_7') {
            $cf7_info = array(
                'formTitle' => (string) $order->get_meta('_cf7_form_title'),
                'formId'    => (int) $order->get_meta('_cf7_form_id'),
                'formNotes' => (string) $order->get_meta('_cf7_form_notes'),
            );
        }

        // Custom Checkout fields from ACF options
        $custom_fields = array();
        if (function_exists('lx_kit_get_field')) {
            $cf_defs = lx_kit_get_field('lx_woo_custom_checkout_fields', 'option');
            if (is_array($cf_defs)) {
                foreach ($cf_defs as $cf) {
                    if (empty($cf['name'])) {
                        continue;
                    }
                    $clean_name = sanitize_title($cf['name']);
                    $field_key  = (strpos($clean_name, 'billing_') === 0) ? $clean_name : 'billing_lx_cf_' . $clean_name;
                    $val        = $order->get_meta('_' . $field_key);
                    if ($val !== '') {
                        if (isset($cf['type']) && $cf['type'] === 'checkbox') {
                            $val = ($val === '1') ? __('Có', 'lx-landing') : __('Không', 'lx-landing');
                        }
                        $custom_fields[] = array(
                            'label' => isset($cf['label']) ? $cf['label'] : $cf['name'],
                            'value' => $val,
                        );
                    }
                }
            }
        }

        // Order Notes
        $notes_data = $this->get_formatted_order_notes($order_id);

        // Customer order history (excluding current order)
        $customer_history = $this->get_customer_order_history($order_id, $customer_id, $email, $phone);

        // Activity log entries if table exists
        $activity_logs = $this->get_order_activity_logs($order_id);

        $has_invoice = function_exists('lx_is_order_invoice_enabled') && lx_is_order_invoice_enabled();
        $print_url   = $has_invoice
            ? add_query_arg(array(
                'action'   => 'lx_print_order',
                'order_id' => $order_id,
                'format'   => 'print',
                'security' => wp_create_nonce('lx_print_order_' . $order_id),
            ), admin_url('admin-ajax.php'))
            : '';
        $map_url = trim((string) $shipping_addr) !== ''
            ? 'https://maps.google.com/maps?q=' . rawurlencode($shipping_addr)
            : '';

        $created_via_labels = array(
            'checkout'          => __('Website Checkout', 'lx-landing'),
            'contact_form_7'    => __('Form CF7', 'lx-landing'),
            'quote_form'        => __('Form báo giá', 'lx-landing'),
            'my_account_wallet' => __('Trang cá nhân', 'lx-landing'),
            'quick_checkout'    => __('Mua nhanh', 'lx-landing'),
            'admin'             => __('Tạo trong Admin', 'lx-landing'),
            'rest-api'          => __('REST API', 'lx-landing'),
        );
        $via_label = isset($created_via_labels[$created_via]) ? $created_via_labels[$created_via] : ($created_via ? $created_via : __('Website', 'lx-landing'));

        $order_total_raw = (float) $order->get_total();
        $qr_add_info     = 'thanhtoan ' . $order_id;
        $qr_url          = function_exists('lx_generate_vietqr_url')
            ? lx_generate_vietqr_url($order_total_raw, $qr_add_info, 'compact2')
            : '';
        $company_info    = function_exists('lx_get_company_info') ? lx_get_company_info() : array();

        $payload = array(
            'id'           => $order_id,
            'orderNumber'  => $order->get_order_number(),
            'status'       => $order->get_status(),
            'statusLabel'  => wc_get_order_status_name($order->get_status()),
            'createdVia'   => $created_via,
            'viaLabel'     => $via_label,
            'dateCreated'  => $created_dt ? $created_dt->setTimezone($tz)->format('d/m/Y H:i') : '',
            'datePaid'     => $paid_dt ? $paid_dt->setTimezone($tz)->format('d/m/Y H:i') : '',
            'dateCompleted'=> $comp_dt ? $comp_dt->setTimezone($tz)->format('d/m/Y H:i') : '',
            'isPaid'       => $order->is_paid(),
            'paymentSummary' => class_exists('LX_Payment_Service') ? LX_Payment_Service::instance()->get_order_payment_summary($order_id) : null,
            'editUrl'      => $order->get_edit_order_url(),
            'printUrl'     => $print_url,
            'copyText'     => $this->build_order_copy_text($order),
            'customer'     => array(
                'id'              => $customer_id,
                'billingName'     => $billing_name,
                'shippingName'    => $shipping_name,
                'phone'           => $active_phone,
                'phoneClean'      => $phone_clean,
                'zaloPhone'       => function_exists('lx_woo_format_zalo_phone') ? lx_woo_format_zalo_phone($active_phone) : $phone_clean,
                'phoneCarrier'    => (string) ($order->get_meta('_lx_phone_carrier') ? $order->get_meta('_lx_phone_carrier') : (function_exists('lx_woo_detect_vn_carrier') ? lx_woo_detect_vn_carrier($active_phone) : '')),
                'leadQuality'     => (string) $order->get_meta('_lx_lead_quality'),
                'leadLabel'       => (string) $order->get_meta('_lx_lead_label'),
                'leadScore'       => (string) $order->get_meta('_lx_lead_score'),
                'leadReasons'     => (string) $order->get_meta('_lx_lead_reasons'),
                'email'           => $email,
                'billingAddress'  => $billing_addr,
                'shippingAddress' => $shipping_addr,
                'addressLine1'    => trim((string) ($order->get_shipping_address_1() ? $order->get_shipping_address_1() : $order->get_billing_address_1())),
                'city'            => trim((string) ($order->get_shipping_city() ? $order->get_shipping_city() : $order->get_billing_city())),
                'state'           => trim((string) ($order->get_shipping_state() ? $order->get_shipping_state() : $order->get_billing_state())),
                'mapUrl'          => $map_url,
                'ordersCount'     => $customer_history['totalCount'],
                'totalSpent'      => $this->format_money_plain($customer_history['totalSpent']),
            ),
            'customerNote' => trim((string) $order->get_customer_note()),
            'vatInfo'      => $vat_info,
            'cf7Info'      => $cf7_info,
            'customFields' => $custom_fields,
            'items'        => $items_data,
            'totals'       => array(
                'subtotal'      => html_entity_decode(wp_strip_all_tags(wc_price($order->get_subtotal(), array('currency' => $currency))), ENT_QUOTES, 'UTF-8'),
                'discount'      => (float) $order->get_discount_total() > 0 ? html_entity_decode(wp_strip_all_tags(wc_price($order->get_discount_total(), array('currency' => $currency))), ENT_QUOTES, 'UTF-8') : '',
                'coupons'       => $order->get_coupon_codes(),
                'shipping'      => (float) $order->get_shipping_total() > 0 ? html_entity_decode(wp_strip_all_tags(wc_price($order->get_shipping_total(), array('currency' => $currency))), ENT_QUOTES, 'UTF-8') : __('Miễn phí / 0đ', 'lx-landing'),
                'shippingMethod'=> $order->get_shipping_method(),
                'tax'           => (float) $order->get_total_tax() > 0 ? html_entity_decode(wp_strip_all_tags(wc_price($order->get_total_tax(), array('currency' => $currency))), ENT_QUOTES, 'UTF-8') : '',
                'total'         => html_entity_decode(wp_strip_all_tags(wc_price($order->get_total(), array('currency' => $currency))), ENT_QUOTES, 'UTF-8'),
                'paymentMethod' => $order->get_payment_method_title() ? $order->get_payment_method_title() : __('Chưa xác định', 'lx-landing'),
                'transactionId' => (string) $order->get_transaction_id(),
            ),
            'notes'        => $notes_data,
            'history'      => $customer_history['orders'],
            'activityLogs' => $activity_logs,
            'careLogs'     => class_exists('LX_Admin_Staff_Dashboard') ? LX_Admin_Staff_Dashboard::get_order_care_logs($order_id, 30) : array(),
            'staffAssign'  => array(
                'assignedStaffId'   => (int) $order->get_meta('_lx_assigned_staff_id'),
                'assignedStaffName' => (string) $order->get_meta('_lx_assigned_staff_name'),
                'handledById'       => (int) $order->get_meta('_lx_handled_by_id'),
                'handledByName'     => (string) $order->get_meta('_lx_handled_by_name'),
                'handledAt'         => (string) $order->get_meta('_lx_handled_at'),
                'staffList'         => class_exists('LX_Admin_Staff_Dashboard') ? LX_Admin_Staff_Dashboard::get_staff_options(false) : array(),
            ),
            'unreadCount'  => function_exists('lx_get_orders_unread_count') ? lx_get_orders_unread_count() : 0,
            'tech'         => array(
                'ip'        => (string) $order->get_customer_ip_address(),
                'userAgent' => (string) $order->get_customer_user_agent(),
            ),
            'vietqr'       => array(
                'url'         => $qr_url,
                'amount'      => $order_total_raw,
                'amountText'  => html_entity_decode(wp_strip_all_tags(wc_price($order_total_raw, array('currency' => $currency))), ENT_QUOTES, 'UTF-8'),
                'addInfo'     => $qr_add_info,
                'bankName'    => isset($company_info['bank_name']) ? (string) $company_info['bank_name'] : '',
                'bankAccount' => isset($company_info['bank_account']) ? (string) $company_info['bank_account'] : '',
                'bankOwner'   => isset($company_info['bank_owner']) ? (string) $company_info['bank_owner'] : '',
            ),
        );

        wp_send_json_success($payload);
    }

    /**
     * Get formatted order notes list.
     *
     * @param int $order_id Order ID.
     * @return array
     */
    private function get_formatted_order_notes($order_id)
    {
        $raw_notes = wc_get_order_notes(array('order_id' => $order_id));
        $tz        = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
        $list      = array();

        foreach ($raw_notes as $note) {
            $date_str = '';
            if (!empty($note->date_created) && $note->date_created instanceof WC_DateTime) {
                $date_str = $note->date_created->setTimezone($tz)->format('d/m/Y H:i');
            }
            $list[] = array(
                'id'           => (int) $note->id,
                'date'         => $date_str,
                'author'       => $note->added_by ? $note->added_by : __('Hệ thống', 'lx-landing'),
                'content'      => wp_strip_all_tags($note->content),
                'customerNote' => !empty($note->customer_note),
            );
        }

        return $list;
    }

    /**
     * Get customer order history & lifetime stats (matching user ID, email, or phone).
     *
     * @param int    $current_order_id Current order ID.
     * @param int    $customer_id      User ID.
     * @param string $email            Billing email.
     * @param string $phone            Billing phone.
     * @return array
     */
    private function get_customer_order_history($current_order_id, $customer_id, $email, $phone)
    {
        global $wpdb;
        $tz          = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
        $other_orders = array();
        $total_count  = 1;
        $total_spent  = 0.0;

        if ($this->is_hpos_enabled()) {
            $orders_table = $wpdb->prefix . 'wc_orders';
            $addr_table   = $wpdb->prefix . 'wc_order_addresses';

            $or_parts = array();
            $params   = array();
            if ($customer_id > 0) {
                $or_parts[] = 'o.customer_id = %d';
                $params[]   = $customer_id;
            }
            if ($email !== '') {
                $or_parts[] = 'o.billing_email = %s';
                $params[]   = $email;
            }
            if ($phone !== '') {
                $or_parts[] = 'a.phone = %s';
                $params[]   = $phone;
            }

            if (!empty($or_parts)) {
                $where_or = implode(' OR ', $or_parts);
                $sql = "SELECT DISTINCT o.id
                        FROM {$orders_table} o
                        LEFT JOIN {$addr_table} a ON a.order_id = o.id AND a.address_type = 'billing'
                        WHERE o.type = 'shop_order'
                          AND o.status NOT IN ('trash','auto-draft','wc-checkout-draft')
                          AND ({$where_or})
                        ORDER BY o.id DESC
                        LIMIT 25";
                $ids = $wpdb->get_col($wpdb->prepare($sql, $params));

                if (!empty($ids)) {
                    $total_count = count($ids);
                    foreach ($ids as $oid) {
                        $o = wc_get_order((int) $oid);
                        if (!$o) {
                            continue;
                        }
                        if (in_array($o->get_status(), array('processing', 'delivering', 'completed'), true)) {
                            $total_spent += (float) $o->get_total();
                        }
                        if ((int) $oid !== (int) $current_order_id && count($other_orders) < 8) {
                            $dt = $o->get_date_created();
                            $other_orders[] = array(
                                'id'          => $o->get_id(),
                                'orderNumber' => $o->get_order_number(),
                                'date'        => $dt ? $dt->setTimezone($tz)->format('d/m/Y H:i') : '',
                                'status'      => $o->get_status(),
                                'statusLabel' => wc_get_order_status_name($o->get_status()),
                                'total'       => $this->format_money_plain($o->get_total()),
                            );
                        }
                    }
                }
            }
        }

        return array(
            'totalCount' => $total_count,
            'totalSpent' => $total_spent,
            'orders'     => $other_orders,
        );
    }

    /**
     * Get activity log records for this order if lx_activity_log exists.
     *
     * @param int $order_id Order ID.
     * @return array
     */
    private function get_order_activity_logs($order_id)
    {
        if (!function_exists('lx_activity_log_table_name')) {
            return array();
        }

        global $wpdb;
        $table = lx_activity_log_table_name();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return array();
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT user_id, message, ip_address, created_at FROM {$table} WHERE object_type = 'shop_order' AND object_id = %d ORDER BY id DESC LIMIT 15",
            $order_id
        ));

        $logs = array();
        foreach ($rows as $row) {
            $user = $row->user_id ? get_userdata((int) $row->user_id) : false;
            $logs[] = array(
                'time'    => get_date_from_gmt($row->created_at, 'd/m/Y H:i'),
                'user'    => $user ? $user->display_name : __('Hệ thống', 'lx-landing'),
                'message' => $row->message,
                'ip'      => $row->ip_address,
            );
        }
        return $logs;
    }

    /**
     * AJAX: Update order status quickly from table row or drawer.
     */
    public function ajax_quick_status()
    {
        check_ajax_referer('lx_orders_dashboard_nonce', 'security');
        if (!current_user_can('edit_shop_orders')) {
            wp_send_json_error(array('message' => __('Bạn không có quyền cập nhật đơn hàng.', 'lx-landing')), 403);
        }

        $order_id   = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
        $new_status = isset($_POST['status']) ? sanitize_key(wp_unslash($_POST['status'])) : '';
        $new_status = strpos($new_status, 'wc-') === 0 ? substr($new_status, 3) : $new_status;

        $order = $order_id ? wc_get_order($order_id) : false;
        if (!$order) {
            wp_send_json_error(array('message' => __('Đơn hàng không tồn tại.', 'lx-landing')), 404);
        }

        $valid_statuses = wc_get_order_statuses();
        if (!isset($valid_statuses['wc-' . $new_status])) {
            wp_send_json_error(array('message' => __('Trạng thái không hợp lệ.', 'lx-landing')), 400);
        }

        // If switching to one of the 9 Payment Gateway statuses, enforce transition rules & keep canonical meta synced.
        if (class_exists('LX_Payment_Order_Statuses') && LX_Payment_Order_Statuses::is_payment_wc_status($new_status)) {
            $canonical_target = LX_Payment_Order_Statuses::wc_slug_to_payment_status($new_status);
            $cur_pay_status   = (string) $order->get_meta('_lx_payment_status', true);
            $pay_method       = strtolower(trim((string) $order->get_payment_method()));
            $pay_type         = class_exists('LX_Payment_Service')
                ? LX_Payment_Service::instance()->classify_payment_type($pay_method)
                : LX_Payment_Status_Manager::classify_payment_type($pay_method);

            if ($cur_pay_status !== '' && $canonical_target !== null && $cur_pay_status !== $canonical_target) {
                $eval = LX_Payment_Status_Manager::evaluate_transition($cur_pay_status, $canonical_target, array(
                    'verified'   => true,
                    'source'     => LX_Payment_Status_Manager::SOURCE_ADMIN,
                    'event_type' => in_array($canonical_target, array('refunded', 'partially_refunded'), true)
                        ? ($canonical_target === 'refunded' ? LX_Payment_Status_Manager::EVENT_REFUND : LX_Payment_Status_Manager::EVENT_PARTIAL_REFUND)
                        : LX_Payment_Status_Manager::EVENT_STATUS_UPDATE,
                ));
                if (!$eval['allowed']) {
                    wp_send_json_error(array('message' => $eval['message']), 422);
                }
            }

            if ($canonical_target !== null) {
                $order->update_meta_data('_lx_payment_status', $canonical_target);
                if ($pay_type === LX_Payment_Status_Manager::TYPE_ONLINE || (string) $order->get_meta('_lx_payment_type', true) === 'online') {
                    $order->update_meta_data('_lx_payment_type', LX_Payment_Status_Manager::TYPE_ONLINE);
                }
            }
        }

        $order->update_status($new_status, __('Cập nhật nhanh từ danh sách đơn hàng.', 'lx-landing'), true);
        $order->save();
        if (function_exists('lx_mark_order_as_seen')) {
            lx_mark_order_as_seen($order_id);
        }

        $next_action = $this->get_next_status_action($new_status);

        wp_send_json_success(array(
            'orderId'     => $order_id,
            'status'      => $new_status,
            'statusLabel' => wc_get_order_status_name($new_status),
            'nextAction'  => $next_action,
            'notes'       => $this->get_formatted_order_notes($order_id),
            'unreadCount' => function_exists('lx_get_orders_unread_count') ? lx_get_orders_unread_count() : 0,
        ));
    }

    /**
     * AJAX: Quick-edit customer, phone, address, and customer note directly from Drawer.
     */
    public function ajax_quick_update_info()
    {
        check_ajax_referer('lx_orders_dashboard_nonce', 'security');
        if (!current_user_can('edit_shop_orders')) {
            wp_send_json_error(array('message' => __('Bạn không có quyền sửa đơn hàng.', 'lx-landing')), 403);
        }

        $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
        $order    = $order_id ? wc_get_order($order_id) : false;
        if (!$order) {
            wp_send_json_error(array('message' => __('Đơn hàng không tồn tại.', 'lx-landing')), 404);
        }

        $full_name = isset($_POST['full_name']) ? sanitize_text_field(wp_unslash($_POST['full_name'])) : '';
        $phone     = isset($_POST['phone']) ? sanitize_text_field(wp_unslash($_POST['phone'])) : '';
        $email     = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $address_1 = isset($_POST['address_1']) ? sanitize_text_field(wp_unslash($_POST['address_1'])) : '';
        $city      = isset($_POST['city']) ? sanitize_text_field(wp_unslash($_POST['city'])) : '';
        $note      = isset($_POST['customer_note']) ? sanitize_textarea_field(wp_unslash($_POST['customer_note'])) : '';

        if ($full_name !== '') {
            $parts = preg_split('/\s+/', trim($full_name), 2);
            $first = isset($parts[0]) ? $parts[0] : '';
            $last  = isset($parts[1]) ? $parts[1] : '';
            $order->set_billing_first_name($first);
            $order->set_billing_last_name($last);
            $order->set_shipping_first_name($first);
            $order->set_shipping_last_name($last);
        }

        $order->set_billing_phone($phone);
        $order->set_shipping_phone($phone);

        if ($email !== '' || isset($_POST['email'])) {
            $order->set_billing_email($email);
        }

        $order->set_billing_address_1($address_1);
        $order->set_shipping_address_1($address_1);
        $order->set_billing_city($city);
        $order->set_shipping_city($city);
        $order->set_customer_note($note);

        $order->add_order_note(__('Cập nhật nhanh thông tin khách hàng / giao nhận từ bảng đơn hàng.', 'lx-landing'), 0, true);
        $order->save();
        if (class_exists('LX_Admin_Staff_Dashboard')) {
            LX_Admin_Staff_Dashboard::record_order_handler(
                $order,
                'info_update',
                __('Cập nhật nhanh thông tin khách hàng / địa chỉ / ghi chú đơn hàng.', 'lx-landing')
            );
        }
        if (function_exists('lx_mark_order_as_seen')) {
            lx_mark_order_as_seen($order_id);
        }

        // Build compact display values for immediate table row sync
        $compact_parts = array_filter(array($address_1, $city, trim((string) $order->get_shipping_state())));
        $compact_addr  = implode(', ', $compact_parts);

        wp_send_json_success(array(
            'orderId'        => $order_id,
            'fullName'       => trim($order->get_formatted_billing_full_name()),
            'phone'          => $phone,
            'phoneClean'     => preg_replace('/[^0-9]/', '', $phone),
            'zaloPhone'      => function_exists('lx_woo_format_zalo_phone') ? lx_woo_format_zalo_phone($phone) : preg_replace('/[^0-9]/', '', $phone),
            'compactAddress' => $compact_addr,
            'customerNote'   => $note,
            'copyText'       => $this->build_order_copy_text($order),
            'unreadCount'    => function_exists('lx_get_orders_unread_count') ? lx_get_orders_unread_count() : 0,
        ));
    }

    /**
     * AJAX: Toggle Paid / Unpaid state with 1 click.
     */
    public function ajax_toggle_paid()
    {
        check_ajax_referer('lx_orders_dashboard_nonce', 'security');
        if (!current_user_can('edit_shop_orders')) {
            wp_send_json_error(array('message' => __('Bạn không có quyền cập nhật thanh toán.', 'lx-landing')), 403);
        }

        $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
        $order    = $order_id ? wc_get_order($order_id) : false;
        if (!$order) {
            wp_send_json_error(array('message' => __('Đơn hàng không tồn tại.', 'lx-landing')), 404);
        }

        $mark_paid = !empty($_POST['paid']);
        $pay_method = strtolower(trim((string) $order->get_payment_method()));
        $pay_type   = class_exists('LX_Payment_Service')
            ? LX_Payment_Service::instance()->classify_payment_type($pay_method)
            : (class_exists('LX_Payment_Status_Manager') ? LX_Payment_Status_Manager::classify_payment_type($pay_method) : ($pay_method === 'cod' ? 'cod' : 'offline'));

        // Protect verified online paid transactions from being reverted to pending/unpaid.
        if (!$mark_paid && class_exists('LX_Payment_Service')) {
            $paid_tx = LX_Payment_Service::instance()->get_paid_transaction($order_id);
            if ($paid_tx !== null && $paid_tx['payment_type'] === 'online' && LX_Payment_Status_Manager::is_paid_status($paid_tx['payment_status'])) {
                wp_send_json_error(array(
                    'message' => __('Không thể chuyển giao dịch online đã xác thực ngược về chưa thanh toán. Vui lòng ghi nhận sự kiện hoàn tiền riêng.', 'lx-landing'),
                ), 422);
            }
        }

        if ($mark_paid) {
            $order->set_date_paid(time());
            if (class_exists('LX_Payment_Status_Manager')) {
                $order->update_meta_data('_lx_payment_type', $pay_type);
                $order->update_meta_data('_lx_payment_method', $pay_method);
                if ($pay_type === LX_Payment_Status_Manager::TYPE_ONLINE) {
                    $order->update_meta_data('_lx_payment_status', LX_Payment_Status_Manager::STATUS_PAID);
                }
            }
            $order->add_order_note(__('Xác nhận đã thu tiền / thanh toán (thao tác nhanh).', 'lx-landing'), 0, true);
        } else {
            $order->set_date_paid(null);
            if (class_exists('LX_Payment_Status_Manager')) {
                $order->update_meta_data('_lx_payment_type', $pay_type);
                $order->update_meta_data('_lx_payment_method', $pay_method);
                if ($pay_type === LX_Payment_Status_Manager::TYPE_ONLINE) {
                    $order->update_meta_data('_lx_payment_status', LX_Payment_Status_Manager::STATUS_PENDING);
                }
            }
            $order->add_order_note(__('Đặt lại trạng thái chưa thanh toán (thao tác nhanh).', 'lx-landing'), 0, true);
        }
        $order->save();
        if (class_exists('LX_Admin_Staff_Dashboard')) {
            LX_Admin_Staff_Dashboard::record_order_handler(
                $order,
                'payment_toggle',
                $mark_paid
                    ? __('Xác nhận đơn hàng đã thanh toán.', 'lx-landing')
                    : __('Đặt lại trạng thái chưa thanh toán.', 'lx-landing')
            );
        }
        if (function_exists('lx_mark_order_as_seen')) {
            lx_mark_order_as_seen($order_id);
        }

        $tz      = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
        $paid_dt = $order->get_date_paid();

        wp_send_json_success(array(
            'orderId'     => $order_id,
            'isPaid'      => $order->is_paid(),
            'paidLabel'   => $order->is_paid() ? __('Đã TT', 'lx-landing') : __('Chưa TT', 'lx-landing'),
            'datePaid'    => $paid_dt ? $paid_dt->setTimezone($tz)->format('d/m/Y H:i') : '',
            'unreadCount' => function_exists('lx_get_orders_unread_count') ? lx_get_orders_unread_count() : 0,
        ));
    }

    /**
     * AJAX: Search customers across all orders (name, phone, email) for Select2 filter.
     */
    public function ajax_search_customers()
    {
        check_ajax_referer('lx_orders_dashboard_nonce', 'security');
        if (!current_user_can('edit_shop_orders')) {
            wp_send_json_error(array('message' => __('Không có quyền.', 'lx-landing')), 403);
        }

        global $wpdb;
        $term    = isset($_GET['q']) ? trim(sanitize_text_field(wp_unslash($_GET['q']))) : '';
        $results = array();

        if ($this->is_hpos_enabled()) {
            $orders_table = $wpdb->prefix . 'wc_orders';
            $addr_table   = $wpdb->prefix . 'wc_order_addresses';

            $where  = "o.type = 'shop_order' AND o.status NOT IN ('trash','auto-draft','wc-checkout-draft')";
            $params = array();

            if ($term !== '') {
                $like = '%' . $wpdb->esc_like($term) . '%';
                $where .= " AND (
                    CONCAT_WS(' ', NULLIF(TRIM(a.first_name), ''), NULLIF(TRIM(a.last_name), '')) LIKE %s
                    OR a.phone LIKE %s
                    OR o.billing_email LIKE %s
                    OR a.email LIKE %s
                )";
                $params = array($like, $like, $like, $like);
            }

            $sql = "SELECT
                        o.customer_id,
                        TRIM(CONCAT_WS(' ', NULLIF(TRIM(a.first_name), ''), NULLIF(TRIM(a.last_name), ''))) AS full_name,
                        TRIM(COALESCE(a.phone, '')) AS phone,
                        TRIM(COALESCE(NULLIF(o.billing_email, ''), a.email, '')) AS email,
                        COUNT(DISTINCT o.id) AS order_count,
                        MAX(o.id) AS latest_order_id
                    FROM {$orders_table} o
                    LEFT JOIN {$addr_table} a ON a.order_id = o.id AND a.address_type = 'billing'
                    WHERE {$where}
                    GROUP BY o.customer_id, full_name, phone, email
                    ORDER BY latest_order_id DESC
                    LIMIT 20";

            $rows = !empty($params) ? $wpdb->get_results($wpdb->prepare($sql, $params)) : $wpdb->get_results($sql);

            $seen_keys = array();
            foreach ($rows as $row) {
                $cid   = (int) $row->customer_id;
                $name  = trim((string) $row->full_name);
                $phone = trim((string) $row->phone);
                $email = trim((string) $row->email);

                if ($name === '' && $phone === '' && $email === '') {
                    continue;
                }

                if ($cid > 0) {
                    $key = 'u:' . $cid;
                } elseif ($phone !== '') {
                    $key = 'p:' . $phone;
                } elseif ($email !== '') {
                    $key = 'e:' . $email;
                } else {
                    $key = 'n:' . $name;
                }

                if (isset($seen_keys[$key])) {
                    continue;
                }
                $seen_keys[$key] = true;

                $display_name = $name !== '' ? $name : ($phone !== '' ? $phone : $email);
                $label_parts  = array($display_name);
                if ($phone !== '' && $phone !== $display_name) {
                    $label_parts[] = $phone;
                } elseif ($email !== '' && $email !== $display_name) {
                    $label_parts[] = $email;
                }

                $results[] = array(
                    'id'         => $key,
                    'text'       => implode(' · ', $label_parts),
                    'name'       => $display_name,
                    'phone'      => $phone,
                    'email'      => $email,
                    'orderCount' => (int) $row->order_count,
                );
            }
        }

        wp_send_json(array('results' => $results));
    }

    /**
     * AJAX: Add an internal or customer note directly from the Quick Detail Drawer.
     */
    public function ajax_add_note()
    {
        check_ajax_referer('lx_orders_dashboard_nonce', 'security');
        if (!current_user_can('edit_shop_orders')) {
            wp_send_json_error(array('message' => __('Bạn không có quyền thêm ghi chú.', 'lx-landing')), 403);
        }

        $order_id         = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
        $note_content     = isset($_POST['note']) ? sanitize_textarea_field(wp_unslash($_POST['note'])) : '';
        $is_customer_note = !empty($_POST['is_customer_note']);

        $order = $order_id ? wc_get_order($order_id) : false;
        if (!$order) {
            wp_send_json_error(array('message' => __('Đơn hàng không tồn tại.', 'lx-landing')), 404);
        }
        if (trim($note_content) === '') {
            wp_send_json_error(array('message' => __('Nội dung ghi chú không được để trống.', 'lx-landing')), 400);
        }

        $order->add_order_note($note_content, $is_customer_note ? 1 : 0, true);
        if (class_exists('LX_Admin_Staff_Dashboard')) {
            LX_Admin_Staff_Dashboard::record_order_handler(
                $order,
                'care_note',
                ($is_customer_note ? __('[Gửi khách] ', 'lx-landing') : __('[Nội bộ] ', 'lx-landing')) . $note_content
            );
        }
        if (function_exists('lx_mark_order_as_seen')) {
            lx_mark_order_as_seen($order_id);
        }

        wp_send_json_success(array(
            'notes'       => $this->get_formatted_order_notes($order_id),
            'careLogs'    => class_exists('LX_Admin_Staff_Dashboard') ? LX_Admin_Staff_Dashboard::get_order_care_logs($order_id, 30) : array(),
            'unreadCount' => function_exists('lx_get_orders_unread_count') ? lx_get_orders_unread_count() : 0,
        ));
    }

    /**
     * AJAX: Assign or change staff member on an order and log it.
     */
    public function ajax_assign_staff()
    {
        check_ajax_referer('lx_orders_dashboard_nonce', 'security');
        if (!current_user_can('edit_shop_orders')) {
            wp_send_json_error(array('message' => __('Bạn không có quyền phân công đơn hàng.', 'lx-landing')), 403);
        }

        $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
        $staff_id = isset($_POST['staff_id']) ? absint($_POST['staff_id']) : 0;
        $order    = $order_id ? wc_get_order($order_id) : false;
        if (!$order) {
            wp_send_json_error(array('message' => __('Đơn hàng không tồn tại.', 'lx-landing')), 404);
        }

        if (!class_exists('LX_Admin_Staff_Dashboard') || !LX_Admin_Staff_Dashboard::assign_staff_to_order($order, $staff_id, get_current_user_id())) {
            wp_send_json_error(array('message' => __('Không thể phân công nhân viên.', 'lx-landing')), 400);
        }

        wp_send_json_success(array(
            'assignedStaffId'   => (int) $order->get_meta('_lx_assigned_staff_id'),
            'assignedStaffName' => (string) $order->get_meta('_lx_assigned_staff_name'),
            'careLogs'          => LX_Admin_Staff_Dashboard::get_order_care_logs($order_id, 30),
        ));
    }

    /**
     * AJAX: Record an explicit order care log (call, follow-up, shipping check, etc.).
     */
    public function ajax_add_care_log()
    {
        check_ajax_referer('lx_orders_dashboard_nonce', 'security');
        if (!current_user_can('edit_shop_orders')) {
            wp_send_json_error(array('message' => __('Bạn không có quyền ghi nhận chăm sóc.', 'lx-landing')), 403);
        }

        $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
        $note     = isset($_POST['note']) ? sanitize_textarea_field(wp_unslash($_POST['note'])) : '';
        $order    = $order_id ? wc_get_order($order_id) : false;
        if (!$order) {
            wp_send_json_error(array('message' => __('Đơn hàng không tồn tại.', 'lx-landing')), 404);
        }
        if (trim($note) === '') {
            wp_send_json_error(array('message' => __('Vui lòng nhập nội dung chăm sóc / xử lý.', 'lx-landing')), 400);
        }

        if (class_exists('LX_Admin_Staff_Dashboard')) {
            LX_Admin_Staff_Dashboard::record_order_handler($order, 'care_note', $note, get_current_user_id());
        }

        wp_send_json_success(array(
            'handledByName' => (string) $order->get_meta('_lx_handled_by_name'),
            'handledAt'     => (string) $order->get_meta('_lx_handled_at'),
            'careLogs'      => class_exists('LX_Admin_Staff_Dashboard') ? LX_Admin_Staff_Dashboard::get_order_care_logs($order_id, 30) : array(),
        ));
    }

    /**
     * AJAX: Stream UTF-8 BOM CSV export matching current filters.
     */
    public function ajax_export_csv()
    {
        if (!isset($_GET['security']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['security'])), 'lx_orders_dashboard_nonce')) {
            wp_die(self::esc(__('Yêu cầu bảo mật không hợp lệ.', 'lx-landing')));
        }
        if (!current_user_can('edit_shop_orders')) {
            wp_die(self::esc(__('Bạn không có quyền xuất dữ liệu đơn hàng.', 'lx-landing')));
        }

        $query_args = array(
            'limit'   => 1000,
            'type'    => 'shop_order',
            'orderby' => 'date',
            'order'   => 'DESC',
        );

        $status = isset($_GET['status']) ? sanitize_text_field(wp_unslash($_GET['status'])) : '';
        if ($status !== '' && $status !== 'all') {
            $query_args['status'] = $status;
        } else {
            $query_args['status'] = array_keys(wc_get_order_statuses());
        }

        if (!empty($_GET['s'])) {
            $query_args['s'] = sanitize_text_field(wp_unslash($_GET['s']));
            if (!empty($_GET['search-filter'])) {
                $query_args['search_filter'] = sanitize_text_field(wp_unslash($_GET['search-filter']));
            }
        }

        $query_args = $this->apply_hpos_query_filters($query_args);
        $orders     = wc_get_orders($query_args);

        $filename = 'don-hang-' . gmdate('Ymd-His') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        // UTF-8 BOM for Microsoft Excel
        fwrite($out, "\xEF\xBB\xBF");

        fputcsv($out, array(
            __('Mã đơn', 'lx-landing'),
            __('Ngày đặt', 'lx-landing'),
            __('Trạng thái', 'lx-landing'),
            __('Nguồn đơn', 'lx-landing'),
            __('Khách hàng', 'lx-landing'),
            __('Số điện thoại', 'lx-landing'),
            __('Email', 'lx-landing'),
            __('Địa chỉ giao hàng', 'lx-landing'),
            __('Sản phẩm', 'lx-landing'),
            __('Tổng SL', 'lx-landing'),
            __('Tạm tính', 'lx-landing'),
            __('Phí vận chuyển', 'lx-landing'),
            __('Giảm giá', 'lx-landing'),
            __('Tổng tiền', 'lx-landing'),
            __('Thanh toán', 'lx-landing'),
            __('Ghi chú khách', 'lx-landing'),
            __('Xuất VAT', 'lx-landing'),
        ));

        $tz = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');

        foreach ($orders as $order) {
            if (!($order instanceof WC_Order)) {
                continue;
            }
            $dt   = $order->get_date_created();
            $name = trim($order->get_formatted_billing_full_name());
            if ($name === '') {
                $name = __('Khách vãng lai', 'lx-landing');
            }
            $addr = wp_strip_all_tags(str_replace(array('<br/>', '<br />', '<br>'), ', ', $order->get_formatted_shipping_address()));
            if (trim($addr) === '') {
                $addr = wp_strip_all_tags(str_replace(array('<br/>', '<br />', '<br>'), ', ', $order->get_formatted_billing_address()));
            }

            $prod_parts = array();
            $total_qty  = 0;
            foreach ($order->get_items() as $item) {
                $q = (int) $item->get_quantity();
                $total_qty += $q;
                $prod_parts[] = $item->get_name() . ' (x' . $q . ')';
            }

            $has_vat = (function_exists('lx_get_order_invoice_meta') && lx_get_order_invoice_meta($order, 'invoice_enable') === '1');
            $vat_txt = $has_vat ? (lx_get_order_invoice_meta($order, 'company_name') . ' - MST: ' . lx_get_order_invoice_meta($order, 'tax_code')) : '';

            $row = array(
                '#' . $order->get_order_number(),
                $dt ? $dt->setTimezone($tz)->format('d/m/Y H:i') : '',
                wc_get_order_status_name($order->get_status()),
                $order->get_created_via(),
                $name,
                $order->get_billing_phone(),
                $order->get_billing_email(),
                $addr,
                implode(' | ', $prod_parts),
                $total_qty,
                $order->get_subtotal(),
                $order->get_shipping_total(),
                $order->get_discount_total(),
                $order->get_total(),
                $order->get_payment_method_title(),
                $order->get_customer_note(),
                $vat_txt,
            );

            fputcsv($out, array_map(array($this, 'sanitize_csv_cell'), $row));
        }

        fclose($out);
        exit;
    }

    /**
     * Prevent CSV formula injection in spreadsheet tools.
     *
     * @param mixed $value Cell value.
     * @return string
     */
    private function sanitize_csv_cell($value)
    {
        $str = (string) $value;
        if ($str !== '' && in_array($str[0], array('=', '+', '-', '@', "\t", "\r"), true)) {
            return "'" . $str;
        }
        return $str;
    }

    /**
     * Query lightweight snapshot metadata (max order ID, total valid orders, latest update timestamp)
     * across both HPOS and Legacy post storage.
     *
     * @return array
     */
    private function get_latest_order_snapshot_meta()
    {
        global $wpdb;

        $max_id       = 0;
        $total_count  = 0;
        $last_updated = '';

        if ($this->is_hpos_enabled()) {
            $orders_table = $wpdb->prefix . 'wc_orders';
            $row          = $wpdb->get_row(
                "SELECT COALESCE(MAX(id), 0) AS max_id,
                        COUNT(*) AS total_count,
                        COALESCE(MAX(date_updated_gmt), '') AS last_updated
                 FROM {$orders_table}
                 WHERE type = 'shop_order'
                   AND status NOT IN ('trash', 'auto-draft', 'wc-checkout-draft')"
            );
            if ($row) {
                $max_id       = (int) $row->max_id;
                $total_count  = (int) $row->total_count;
                $last_updated = (string) $row->last_updated;
            }
        } else {
            $row = $wpdb->get_row(
                "SELECT COALESCE(MAX(ID), 0) AS max_id,
                        COUNT(*) AS total_count,
                        COALESCE(MAX(post_modified_gmt), '') AS last_updated
                 FROM {$wpdb->posts}
                 WHERE post_type = 'shop_order'
                   AND post_status NOT IN ('trash', 'auto-draft', 'wc-checkout-draft')"
            );
            if ($row) {
                $max_id       = (int) $row->max_id;
                $total_count  = (int) $row->total_count;
                $last_updated = (string) $row->last_updated;
            }
        }

        return array(
            'maxId'      => $max_id,
            'totalCount' => $total_count,
            'signature'  => md5($max_id . '|' . $total_count . '|' . $last_updated),
        );
    }

    /**
     * Lightweight AJAX polling endpoint to detect incoming/updated orders in real time without full page reload.
     */
    public function ajax_live_check()
    {
        check_ajax_referer('lx_orders_dashboard_nonce', 'security');
        if (!current_user_can('edit_shop_orders')) {
            wp_send_json_error(array('message' => __('Không có quyền truy cập.', 'lx-landing')), 403);
        }

        global $wpdb;

        $since_id = isset($_REQUEST['since_id']) ? absint(wp_unslash($_REQUEST['since_id'])) : 0;
        $meta     = $this->get_latest_order_snapshot_meta();
        $new_list = array();

        if ($since_id > 0 && $meta['maxId'] > $since_id) {
            if ($this->is_hpos_enabled()) {
                $orders_table = $wpdb->prefix . 'wc_orders';
                $new_ids      = $wpdb->get_col(
                    $wpdb->prepare(
                        "SELECT id FROM {$orders_table}
                         WHERE type = 'shop_order'
                           AND status NOT IN ('trash', 'auto-draft', 'wc-checkout-draft')
                           AND id > %d
                         ORDER BY id DESC
                         LIMIT 5",
                        $since_id
                    )
                );
            } else {
                $new_ids = $wpdb->get_col(
                    $wpdb->prepare(
                        "SELECT ID FROM {$wpdb->posts}
                         WHERE post_type = 'shop_order'
                           AND post_status NOT IN ('trash', 'auto-draft', 'wc-checkout-draft')
                           AND ID > %d
                         ORDER BY ID DESC
                         LIMIT 5",
                        $since_id
                    )
                );
            }

            if (!empty($new_ids)) {
                $new_ids = array_map('intval', $new_ids);
                $tz      = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
                foreach ($new_ids as $oid) {
                    $order = wc_get_order($oid);
                    if (!$order || !($order instanceof WC_Order)) {
                        continue;
                    }
                    $cust_name = trim($order->get_formatted_billing_full_name());
                    if ($cust_name === '') {
                        $cust_name = __('Khách vãng lai', 'lx-landing');
                    }

                    $items_payload = array();
                    foreach ($order->get_items() as $item) {
                        if (!($item instanceof WC_Order_Item_Product)) {
                            continue;
                        }
                        $qty        = max(1, (int) $item->get_quantity());
                        $line_total = (float) $item->get_total();
                        $unit_price = $qty > 0 ? ((float) $item->get_subtotal() / $qty) : 0.0;
                        $items_payload[] = array(
                            'name'         => html_entity_decode((string) $item->get_name(), ENT_QUOTES, 'UTF-8'),
                            'qty'          => $qty,
                            'unitPriceFmt' => $this->format_money_plain($unit_price),
                            'lineTotalFmt' => $this->format_money_plain($line_total),
                        );
                    }

                    $dt             = $order->get_date_created();
                    $created_at     = $dt ? $dt->setTimezone($tz)->format('H:i · d/m/Y') : current_time('H:i · d/m/Y');
                    $shipping_total = (float) $order->get_shipping_total();
                    $discount_total = (float) $order->get_discount_total();

                    $new_list[] = array(
                        'id'            => $oid,
                        'number'        => $order->get_order_number(),
                        'customer'      => $cust_name,
                        'phone'         => trim((string) $order->get_billing_phone()),
                        'status'        => $order->get_status(),
                        'statusLabel'   => wc_get_order_status_name($order->get_status()),
                        'viaLabel'      => $order->get_created_via(),
                        'paymentMethod' => trim((string) $order->get_payment_method_title()),
                        'createdAt'     => $created_at,
                        'subtotalFmt'   => $this->format_money_plain($order->get_subtotal()),
                        'shippingFmt'   => $shipping_total > 0 ? $this->format_money_plain($shipping_total) : __('Miễn phí', 'lx-landing'),
                        'discountFmt'   => $discount_total > 0 ? $this->format_money_plain($discount_total) : '',
                        'totalFmt'      => $this->format_money_plain($order->get_total()),
                        'customerNote'  => trim((string) $order->get_customer_note()),
                        'items'         => $items_payload,
                    );
                }
            }
        }

        wp_send_json_success(array(
            'maxId'       => $meta['maxId'],
            'totalCount'  => $meta['totalCount'],
            'signature'   => $meta['signature'],
            'newOrders'   => $new_list,
            'unreadCount' => function_exists('lx_get_orders_unread_count') ? lx_get_orders_unread_count() : 0,
            'checkedAt'   => current_time('H:i:s'),
        ));
    }

    /**
     * Mark order as seen when opened directly on the Order Edit screen.
     */
    public function maybe_mark_edit_order_seen()
    {
        if (!$this->is_orders_edit_screen() || !current_user_can('edit_shop_orders')) {
            return;
        }
        $order_id = 0;
        if (isset($_GET['id'])) {
            $order_id = absint($_GET['id']);
        } elseif (isset($_GET['post'])) {
            $order_id = absint($_GET['post']);
        }
        if ($order_id > 0 && function_exists('lx_mark_order_as_seen')) {
            lx_mark_order_as_seen($order_id);
        }
    }

    /**
     * Mark order as seen when invoice print action is triggered.
     */
    public function maybe_mark_print_order_seen()
    {
        if (!current_user_can('edit_shop_orders')) {
            return;
        }
        $order_id = isset($_REQUEST['order_id']) ? absint($_REQUEST['order_id']) : 0;
        if ($order_id > 0 && function_exists('lx_mark_order_as_seen')) {
            lx_mark_order_as_seen($order_id);
        }
    }

    /**
     * Mark selected orders as seen when any bulk action runs in WP Admin.
     */
    public function mark_bulk_orders_seen($redirect_to, $doaction, $order_ids)
    {
        if (is_array($order_ids) && function_exists('lx_mark_order_as_seen')) {
            foreach ($order_ids as $oid) {
                lx_mark_order_as_seen($oid);
            }
        }
        return $redirect_to;
    }

    /**
     * AJAX: Mark one order, multiple orders, or all pending/processing/on-hold orders as seen.
     */
    public function ajax_mark_seen()
    {
        check_ajax_referer('lx_orders_dashboard_nonce', 'security');
        if (!current_user_can('edit_shop_orders')) {
            wp_send_json_error(array('message' => __('Không có quyền truy cập.', 'lx-landing')), 403);
        }

        $mode = isset($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : '';
        if ($mode === 'all') {
            if (function_exists('lx_mark_all_orders_as_seen')) {
                lx_mark_all_orders_as_seen();
            }
            wp_send_json_success(array(
                'mode'        => 'all',
                'unreadCount' => function_exists('lx_get_orders_unread_count') ? lx_get_orders_unread_count() : 0,
            ));
        }

        $order_ids = array();
        if (!empty($_POST['order_id'])) {
            $order_ids[] = absint($_POST['order_id']);
        }
        if (!empty($_POST['order_ids']) && is_array($_POST['order_ids'])) {
            foreach ($_POST['order_ids'] as $oid) {
                $oid = absint($oid);
                if ($oid > 0) {
                    $order_ids[] = $oid;
                }
            }
        }
        $order_ids = array_values(array_unique(array_filter($order_ids)));

        if (function_exists('lx_mark_order_as_seen')) {
            foreach ($order_ids as $oid) {
                lx_mark_order_as_seen($oid);
            }
        }

        wp_send_json_success(array(
            'markedIds'   => $order_ids,
            'unreadCount' => function_exists('lx_get_orders_unread_count') ? lx_get_orders_unread_count() : 0,
        ));
    }
}

LX_Admin_Orders_Dashboard::get_instance();
