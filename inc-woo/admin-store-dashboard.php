<?php
/**
 * LX Woo Store Executive Statistics & Dashboard
 *
 * Trang Thống kê / Dashboard tổng hợp toàn bộ dữ liệu của cửa hàng:
 * - Doanh thu, đơn hàng, AOV, tỉ lệ hoàn thành, biểu đồ xu hướng theo ngày, kênh & trạng thái.
 * - Sản phẩm, tồn kho (còn/sắp hết/hết hàng), lượt xem sản phẩm, danh mục & mã giảm giá.
 * - Phương thức thanh toán & giao dịch Payment Gateway.
 * - Khách hàng (tổng, mới, quay lại, VIP, top chi tiêu).
 * - Hệ sinh thái mở rộng: Nhân viên & nhật ký chăm sóc, Ví điện tử, Affiliate, Hỗ trợ Ticket, Lead Inbox, Flash Sale.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Admin_Store_Dashboard
{
    const MENU_SLUG = 'lx-store-dashboard';
    const NONCE_KEY = 'lx_store_dashboard_nonce';

    /**
     * Singleton instance.
     *
     * @var LX_Admin_Store_Dashboard|null
     */
    private static $instance = null;

    /**
     * Per-request table existence cache.
     *
     * @var array<string, bool>
     */
    private static $table_exists_cache = array();

    /**
     * Get singleton instance.
     *
     * @return LX_Admin_Store_Dashboard
     */
    public static function get_instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor: register menu, assets, and AJAX handlers.
     */
    private function __construct()
    {
        if (!is_admin()) {
            return;
        }

        add_action('admin_menu', array($this, 'register_admin_menu'), 55);
        add_filter('custom_menu_order', '__return_true', PHP_INT_MAX);
        add_filter('menu_order', array($this, 'position_dashboard_menu'), PHP_INT_MAX);
        add_action('admin_head', array($this, 'render_sidebar_menu_highlight_css'), 101);
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));

        add_action('wp_ajax_lx_store_dashboard_data', array($this, 'ajax_dashboard_data'));
        add_action('wp_ajax_lx_store_dashboard_export_csv', array($this, 'ajax_export_csv'));
    }

    /**
     * Safe HTML escape helper (UTF-8).
     *
     * @param mixed $value Input value.
     * @return string
     */
    public static function esc($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Format currency as plain clean string.
     *
     * @param float $amount Amount.
     * @return string
     */
    private function format_money_plain($amount)
    {
        if (function_exists('wc_price')) {
            return trim(html_entity_decode(wp_strip_all_tags(wc_price((float) $amount)), ENT_QUOTES, 'UTF-8'));
        }
        return number_format((float) $amount, 0, ',', '.') . '₫';
    }

    /**
     * Check whether WooCommerce HPOS custom orders table is active.
     *
     * @return bool
     */
    private function is_hpos_enabled()
    {
        if (
            class_exists('Automattic\\WooCommerce\\Utilities\\OrderUtil')
            && method_exists('Automattic\\WooCommerce\\Utilities\\OrderUtil', 'custom_orders_table_usage_is_enabled')
        ) {
            return \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        }
        return false;
    }

    /**
     * Check if a database table exists (cached per request).
     *
     * @param string $table_name Full table name with prefix.
     * @return bool
     */
    private function table_exists($table_name)
    {
        if (isset(self::$table_exists_cache[$table_name])) {
            return self::$table_exists_cache[$table_name];
        }
        global $wpdb;
        $found = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name)) === $table_name);
        self::$table_exists_cache[$table_name] = $found;
        return $found;
    }

    /**
     * Register top-level "Thống kê" menu.
     */
    public function register_admin_menu()
    {
        if (!class_exists('WooCommerce') || !current_user_can('manage_woocommerce')) {
            return;
        }

        add_menu_page(
            __('Thống kê Cửa hàng', 'lx-landing'),
            __('Thống kê', 'lx-landing'),
            'manage_woocommerce',
            self::MENU_SLUG,
            array($this, 'render_admin_page'),
            'dashicons-chart-area',
            '55.4'
        );
    }

    /**
     * Position "Thống kê" right below "LX Kit Pro" in WP Admin sidebar.
     *
     * @param array $menu_order Current menu order.
     * @return array
     */
    public function position_dashboard_menu($menu_order)
    {
        if (!is_array($menu_order) || !in_array(self::MENU_SLUG, $menu_order, true)) {
            return $menu_order;
        }

        $menu_order = array_values(array_diff($menu_order, array(self::MENU_SLUG)));
        $anchors    = array('lx-kit-pro', 'index.php');

        $inserted = false;
        foreach ($anchors as $anchor) {
            $idx = array_search($anchor, $menu_order, true);
            if ($idx !== false) {
                array_splice($menu_order, (int) $idx + 1, 0, array(self::MENU_SLUG));
                $inserted = true;
                break;
            }
        }
        if (!$inserted) {
            array_unshift($menu_order, self::MENU_SLUG);
        }

        return $menu_order;
    }

    /**
     * Highlight "Thống kê" menu item in WP Admin sidebar cleanly.
     */
    public function render_sidebar_menu_highlight_css()
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        ?>
        <style id="lx-store-dashboard-menu-highlight">
            #adminmenu li#toplevel_page_lx-store-dashboard {
                margin: 4px 8px !important;
                border-radius: 9px !important;
                border-left: 4px solid #93c5fd !important;
                background: linear-gradient(135deg, #0f2d59 0%, #1e3a5f 60%, #1d4ed8 100%) !important;
                box-shadow: 0 3px 12px rgba(15, 45, 89, 0.34), inset 0 0 0 1px rgba(191, 219, 254, 0.38) !important;
                transition: box-shadow 0.2s ease, filter 0.2s ease;
            }
            #adminmenu li#toplevel_page_lx-store-dashboard > a.menu-top,
            #adminmenu li#toplevel_page_lx-store-dashboard > a.menu-top:hover,
            #adminmenu li#toplevel_page_lx-store-dashboard > a.menu-top:focus {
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
            ul#adminmenu li#toplevel_page_lx-store-dashboard > a.wp-has-current-submenu::after,
            ul#adminmenu li#toplevel_page_lx-store-dashboard > a.current::after {
                display: none !important;
            }
            #adminmenu li#toplevel_page_lx-store-dashboard .wp-menu-image {
                float: none !important;
                width: 22px !important;
                height: 22px !important;
                margin: 0 !important;
                display: inline-flex !important;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
            }
            #adminmenu li#toplevel_page_lx-store-dashboard .wp-menu-image::before {
                color: #bfdbfe !important;
                padding: 0 !important;
                width: 18px !important;
                height: 18px !important;
                font-size: 18px !important;
                line-height: 18px !important;
            }
            #adminmenu li#toplevel_page_lx-store-dashboard .wp-menu-name {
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
            #adminmenu li#toplevel_page_lx-store-dashboard .wp-menu-name::after {
                content: "BI";
                display: inline-flex;
                align-items: center;
                justify-content: center;
                padding: 1px 4px;
                border-radius: 4px;
                background: rgba(255, 255, 255, 0.2);
                border: 1px solid rgba(255, 255, 255, 0.4);
                color: #ffffff;
                font-size: 9px;
                font-weight: 800;
                line-height: 1.2;
                flex-shrink: 0;
            }
            #adminmenu li#toplevel_page_lx-store-dashboard:hover,
            #adminmenu li#toplevel_page_lx-store-dashboard.current {
                background: linear-gradient(135deg, #1e3a5f 0%, #2563eb 100%) !important;
                border-left-color: #ffffff !important;
            }
            #adminmenu li#toplevel_page_lx-store-dashboard:hover .wp-menu-image::before,
            #adminmenu li#toplevel_page_lx-store-dashboard.current .wp-menu-image::before {
                color: #ffffff !important;
            }
            body.folded #adminmenu li#toplevel_page_lx-store-dashboard {
                margin: 4px 0 !important;
                border-radius: 0 !important;
            }
            body.folded #adminmenu li#toplevel_page_lx-store-dashboard > a.menu-top {
                justify-content: center;
                padding: 8px 0 !important;
            }
            body.folded #adminmenu li#toplevel_page_lx-store-dashboard .wp-menu-name,
            body.folded #adminmenu li#toplevel_page_lx-store-dashboard .wp-menu-name::after {
                display: none !important;
            }
        </style>
        <?php
    }

    /**
     * Enqueue CSS & JS only on Store Dashboard screen.
     *
     * @param string $hook Current admin hook.
     */
    public function enqueue_assets($hook)
    {
        if (strpos((string) $hook, self::MENU_SLUG) === false || !current_user_can('manage_woocommerce')) {
            return;
        }

        $css_rel = 'assets/css/admin-store-dashboard.css';
        $js_rel  = 'assets/js/admin/admin-store-dashboard.js';

        wp_enqueue_style(
            'lx-store-dashboard-font',
            'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap',
            array(),
            null
        );

        if (file_exists(LX_KIT_PRO_PATH . $css_rel)) {
            wp_enqueue_style(
                'lx-admin-store-dashboard',
                LX_KIT_PRO_URL . $css_rel,
                array('lx-store-dashboard-font'),
                (string) filemtime(LX_KIT_PRO_PATH . $css_rel)
            );
        }

        if (file_exists(LX_KIT_PRO_PATH . $js_rel)) {
            wp_enqueue_script(
                'lx-admin-store-dashboard',
                LX_KIT_PRO_URL . $js_rel,
                array('jquery'),
                (string) filemtime(LX_KIT_PRO_PATH . $js_rel),
                true
            );

            wp_localize_script('lx-admin-store-dashboard', 'lxStoreDashConfig', array(
                'ajaxUrl'    => admin_url('admin-ajax.php'),
                'nonce'      => wp_create_nonce(self::NONCE_KEY),
                'currency'   => html_entity_decode(wp_strip_all_tags(get_woocommerce_currency_symbol()), ENT_QUOTES, 'UTF-8'),
                'ordersBase' => $this->is_hpos_enabled() ? admin_url('admin.php?page=wc-orders') : admin_url('edit.php?post_type=shop_order'),
                'exportBase' => add_query_arg(array(
                    'action'   => 'lx_store_dashboard_export_csv',
                    'security' => wp_create_nonce(self::NONCE_KEY),
                ), admin_url('admin-ajax.php')),
                'i18n'       => array(
                    'noData'       => __('Chưa có dữ liệu trong khoảng thời gian đã chọn.', 'lx-landing'),
                    'errorGeneric' => __('Không thể tải dữ liệu thống kê, vui lòng thử lại.', 'lx-landing'),
                    'refreshed'    => __('Đã cập nhật số liệu thống kê cửa hàng.', 'lx-landing'),
                    'selectDates'  => __('Vui lòng chọn đủ Từ ngày và Đến ngày.', 'lx-landing'),
                ),
            ));
        }
    }

    /**
     * Resolve period date boundaries and previous comparison period.
     *
     * @param string $period    Period slug.
     * @param string $date_from Optional YYYY-MM-DD.
     * @param string $date_to   Optional YYYY-MM-DD.
     * @return array
     */
    private function resolve_period_range($period, $date_from = '', $date_to = '')
    {
        $tz          = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
        $now         = new DateTimeImmutable('now', $tz);
        $today_start = $now->setTime(0, 0, 0);
        $today_end   = $now->setTime(23, 59, 59);
        $prev_start  = null;
        $prev_end    = null;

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
                        $tmp       = $date_from;
                        $date_from = $date_to;
                        $date_to   = $tmp;
                    }
                    $start      = new DateTimeImmutable($date_from . ' 00:00:00', $tz);
                    $end        = new DateTimeImmutable($date_to . ' 23:59:59', $tz);
                    $days       = max(1, (int) $start->diff($end)->days + 1);
                    $prev_start = $start->modify('-' . $days . ' days');
                    $prev_end   = $start->modify('-1 second');
                    $label      = $start->format('d/m/Y') . ' – ' . $end->format('d/m/Y');
                } else {
                    $period     = '30days';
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
     * Calculate percentage delta between current and previous periods.
     *
     * @param float $current  Current value.
     * @param float $previous Previous value.
     * @return array|null
     */
    private function calc_delta($current, $previous)
    {
        if ($previous <= 0 && $current <= 0) {
            return null;
        }
        if ($previous <= 0 && $current > 0) {
            return array('direction' => 'up', 'text' => '+100%');
        }
        $pct     = (($current - $previous) / $previous) * 100;
        $rounded = round(abs($pct), 1);
        return array(
            'direction' => $pct >= 0 ? 'up' : 'down',
            'text'      => ($pct >= 0 ? '+' : '-') . $rounded . '%',
        );
    }

    /**
     * Build complete Store Dashboard payload across all store modules.
     *
     * @param string $period    Period key.
     * @param string $date_from Optional start YYYY-MM-DD.
     * @param string $date_to   Optional end YYYY-MM-DD.
     * @return array
     */
    public function get_dashboard_data($period = '30days', $date_from = '', $date_to = '')
    {
        $range = $this->resolve_period_range($period, $date_from, $date_to);

        $orders_data    = $this->collect_orders_analytics($range);
        $products_data  = $this->collect_products_analytics($orders_data['validOrderIds'], $range);
        $customers_data = $this->collect_customers_analytics($range);
        $gateway_data   = $this->collect_gateway_analytics($range);
        $ecosystem_data = $this->collect_ecosystem_analytics($range);

        $alerts = array();
        $unseen_orders = function_exists('lx_get_orders_unread_count') ? (int) lx_get_orders_unread_count() : 0;
        if ($unseen_orders > 0) {
            $alerts[] = array(
                'label' => sprintf(__('%d đơn mới chưa xem', 'lx-landing'), $unseen_orders),
                'url'   => $this->is_hpos_enabled() ? admin_url('admin.php?page=wc-orders') : admin_url('edit.php?post_type=shop_order'),
                'level' => 'urgent',
            );
        }
        if ($orders_data['snapshot']['needAction'] > 0) {
            $alerts[] = array(
                'label' => sprintf(__('%d đơn chờ xử lý', 'lx-landing'), $orders_data['snapshot']['needAction']),
                'url'   => add_query_arg('status', 'wc-processing', $this->is_hpos_enabled() ? admin_url('admin.php?page=wc-orders') : admin_url('edit.php?post_type=shop_order')),
                'level' => 'warn',
            );
        }
        if ($orders_data['snapshot']['grabFailed'] > 0) {
            $alerts[] = array(
                'label' => sprintf(__('%d đơn giao thất bại', 'lx-landing'), $orders_data['snapshot']['grabFailed']),
                'url'   => add_query_arg('status', 'wc-grab-failed', admin_url('admin.php?page=wc-orders')),
                'level' => 'urgent',
            );
        }
        if ($products_data['inventory']['outofstock'] > 0) {
            $alerts[] = array(
                'label' => sprintf(__('%d SP hết hàng', 'lx-landing'), $products_data['inventory']['outofstock']),
                'url'   => add_query_arg('stock_status', 'outofstock', admin_url('edit.php?post_type=product')),
                'level' => 'urgent',
            );
        }
        if ($products_data['inventory']['lowStock'] > 0) {
            $alerts[] = array(
                'label' => sprintf(__('%d SP sắp hết', 'lx-landing'), $products_data['inventory']['lowStock']),
                'url'   => add_query_arg('stock_status', 'lowstock', admin_url('edit.php?post_type=product')),
                'level' => 'warn',
            );
        }
        if (!empty($ecosystem_data['tickets']['enabled']) && $ecosystem_data['tickets']['unreadAdmin'] > 0) {
            $alerts[] = array(
                'label' => sprintf(__('%d ticket chưa đọc', 'lx-landing'), $ecosystem_data['tickets']['unreadAdmin']),
                'url'   => admin_url('admin.php?page=lx-support-tickets'),
                'level' => 'warn',
            );
        }
        if (!empty($ecosystem_data['wallet']['enabled']) && $ecosystem_data['wallet']['pendingRequests'] > 0) {
            $alerts[] = array(
                'label' => sprintf(__('%d yêu cầu ví chờ duyệt', 'lx-landing'), $ecosystem_data['wallet']['pendingRequests']),
                'url'   => admin_url('admin.php?page=lx-wallet'),
                'level' => 'warn',
            );
        }
        if (!empty($ecosystem_data['leads']['enabled']) && $ecosystem_data['leads']['unread'] > 0) {
            $alerts[] = array(
                'label' => sprintf(__('%d form Lead mới', 'lx-landing'), $ecosystem_data['leads']['unread']),
                'url'   => admin_url('admin.php?page=lx-kit-lead-inbox'),
                'level' => 'warn',
            );
        }

        return array(
            'period'      => $range['period'],
            'periodLabel' => $range['label'],
            'generatedAt' => wp_date('H:i:s · d/m/Y'),
            'alerts'      => $alerts,
            'orders'      => $orders_data,
            'products'    => $products_data,
            'customers'   => $customers_data,
            'gateway'     => $gateway_data,
            'ecosystem'   => $ecosystem_data,
        );
    }

    /**
     * Collect full Orders, Revenue, Chart, Channels, Statuses, Coupons & Recent Orders.
     *
     * @param array $range Resolved date range.
     * @return array
     */
    private function collect_orders_analytics(array $range)
    {
        global $wpdb;

        $tz        = $range['tz'];
        $utc_tz    = new DateTimeZone('UTC');
        $start_gmt = $range['start'] ? $range['start']->setTimezone($utc_tz)->format('Y-m-d H:i:s') : '';
        $end_gmt   = $range['end']->setTimezone($utc_tz)->format('Y-m-d H:i:s');

        $today_start_gmt = (new DateTimeImmutable('now', $tz))->setTime(0, 0, 0)->setTimezone($utc_tz)->format('Y-m-d H:i:s');
        $revenue_slugs   = array('processing', 'delivering', 'grab-shipping', 'completed', 'grab-delivered');

        $rows          = array();
        $prev_revenue  = 0.0;
        $prev_orders   = 0;
        $today_orders  = 0;
        $all_time_rev  = 0.0;
        $all_time_cnt  = 0;
        $snapshot      = array('needAction' => 0, 'delivering' => 0, 'grabFailed' => 0);
        $vat_count     = 0;
        $paid_count    = 0;
        $discount_sum  = 0.0;
        $shipping_sum  = 0.0;
        $tax_sum       = 0.0;

        if ($this->is_hpos_enabled()) {
            $orders_table = $wpdb->prefix . 'wc_orders';
            $op_table     = $wpdb->prefix . 'wc_order_operational_data';
            $meta_table   = $wpdb->prefix . 'wc_orders_meta';
            $addr_table   = $wpdb->prefix . 'wc_order_addresses';

            $where  = "o.type = 'shop_order' AND o.status NOT IN ('trash','auto-draft','wc-checkout-draft')";
            $params = array();
            if ($start_gmt !== '') {
                $where   .= ' AND o.date_created_gmt >= %s AND o.date_created_gmt <= %s';
                $params[] = $start_gmt;
                $params[] = $end_gmt;
            }

            $sql = "SELECT o.id, o.status, o.total_amount, o.tax_amount, o.date_created_gmt,
                           o.payment_method, o.payment_method_title, o.customer_id, o.billing_email,
                           op.created_via, op.date_paid_gmt, op.discount_total_amount, op.shipping_total_amount,
                           CONCAT(COALESCE(ba.first_name, ''), ' ', COALESCE(ba.last_name, '')) AS buyer_name
                    FROM {$orders_table} o
                    LEFT JOIN {$op_table} op ON op.order_id = o.id
                    LEFT JOIN {$addr_table} ba ON (ba.order_id = o.id AND ba.address_type = 'billing')
                    WHERE {$where}
                    ORDER BY o.date_created_gmt ASC";

            $rows = !empty($params) ? $wpdb->get_results($wpdb->prepare($sql, $params)) : $wpdb->get_results($sql);

            // Global live shop snapshots (independent of selected period)
            $snap_rows = $wpdb->get_results(
                "SELECT status, COUNT(*) AS cnt, COALESCE(SUM(total_amount), 0) AS amt
                 FROM {$orders_table}
                 WHERE type = 'shop_order' AND status NOT IN ('trash','auto-draft','wc-checkout-draft')
                 GROUP BY status"
            );
            if (is_array($snap_rows)) {
                foreach ($snap_rows as $sr) {
                    $clean = strpos((string) $sr->status, 'wc-') === 0 ? substr((string) $sr->status, 3) : (string) $sr->status;
                    $cnt   = (int) $sr->cnt;
                    $all_time_cnt += $cnt;
                    if (in_array($clean, $revenue_slugs, true)) {
                        $all_time_rev += (float) $sr->amt;
                    }
                    if (in_array($clean, array('pending', 'on-hold', 'processing'), true)) {
                        $snapshot['needAction'] += $cnt;
                    }
                    if (in_array($clean, array('delivering', 'grab-shipping'), true)) {
                        $snapshot['delivering'] += $cnt;
                    }
                    if ($clean === 'grab-failed') {
                        $snapshot['grabFailed'] += $cnt;
                    }
                }
            }

            $today_orders = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$orders_table} WHERE type = 'shop_order' AND status NOT IN ('trash','auto-draft','wc-checkout-draft') AND date_created_gmt >= %s",
                $today_start_gmt
            ));

            if ($range['prev_start'] && $range['prev_end']) {
                $p_start_gmt = $range['prev_start']->setTimezone($utc_tz)->format('Y-m-d H:i:s');
                $p_end_gmt   = $range['prev_end']->setTimezone($utc_tz)->format('Y-m-d H:i:s');
                $prev_row    = $wpdb->get_row($wpdb->prepare(
                    "SELECT COUNT(*) AS cnt,
                            COALESCE(SUM(CASE WHEN status IN ('wc-processing','wc-delivering','wc-grab-shipping','wc-completed','wc-grab-delivered') THEN total_amount ELSE 0 END), 0) AS rev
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

            // Count VAT orders in period
            $vat_where  = "o.type = 'shop_order' AND o.status NOT IN ('trash','auto-draft','wc-checkout-draft') AND m.meta_key IN ('_lx_billing_invoice_enable','_billing_lx_invoice_enable','_lx_invoice_enable') AND m.meta_value = '1'";
            $vat_params = array();
            if ($start_gmt !== '') {
                $vat_where   .= ' AND o.date_created_gmt >= %s AND o.date_created_gmt <= %s';
                $vat_params[] = $start_gmt;
                $vat_params[] = $end_gmt;
            }
            $vat_sql   = "SELECT COUNT(DISTINCT o.id) FROM {$orders_table} o INNER JOIN {$meta_table} m ON m.order_id = o.id WHERE {$vat_where}";
            $vat_count = (int) (!empty($vat_params) ? $wpdb->get_var($wpdb->prepare($vat_sql, $vat_params)) : $wpdb->get_var($vat_sql));
        } else {
            $args = array(
                'limit'  => -1,
                'type'   => 'shop_order',
                'status' => array_keys(wc_get_order_statuses()),
            );
            if ($range['start']) {
                $args['date_created'] = $range['start']->format('Y-m-d') . '...' . $range['end']->format('Y-m-d');
            }
            $today_ymd_str = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
            foreach (wc_get_orders($args) as $wc_order) {
                $r                        = new stdClass();
                $r->id                    = $wc_order->get_id();
                $r->status                = 'wc-' . $wc_order->get_status();
                $r->total_amount          = (float) $wc_order->get_total();
                $r->tax_amount            = (float) $wc_order->get_total_tax();
                $r->discount_total_amount = (float) $wc_order->get_discount_total();
                $r->shipping_total_amount = (float) $wc_order->get_shipping_total();
                $r->date_created_gmt      = $wc_order->get_date_created() ? $wc_order->get_date_created()->setTimezone($utc_tz)->format('Y-m-d H:i:s') : gmdate('Y-m-d H:i:s');
                $r->date_paid_gmt         = $wc_order->get_date_paid() ? $wc_order->get_date_paid()->setTimezone($utc_tz)->format('Y-m-d H:i:s') : null;
                $r->payment_method        = $wc_order->get_payment_method();
                $r->payment_method_title  = $wc_order->get_payment_method_title();
                $r->created_via           = $wc_order->get_created_via();
                $r->customer_id           = $wc_order->get_customer_id();
                $r->billing_email         = $wc_order->get_billing_email();
                $r->buyer_name            = trim($wc_order->get_formatted_billing_full_name());
                $rows[]                   = $r;

                $st_clean = $wc_order->get_status();
                if (in_array($st_clean, $revenue_slugs, true)) {
                    $all_time_rev += $r->total_amount;
                }
                if (in_array($st_clean, array('pending', 'on-hold', 'processing'), true)) {
                    $snapshot['needAction']++;
                }
                if (in_array($st_clean, array('delivering', 'grab-shipping'), true)) {
                    $snapshot['delivering']++;
                }
                if ($st_clean === 'grab-failed') {
                    $snapshot['grabFailed']++;
                }
                if ($wc_order->get_date_created() && $wc_order->get_date_created()->setTimezone($tz)->format('Y-m-d') === $today_ymd_str) {
                    $today_orders++;
                }
                if (function_exists('lx_get_order_invoice_meta') && lx_get_order_invoice_meta($wc_order, 'invoice_enable') === '1') {
                    $vat_count++;
                }
            }
            $all_time_cnt = count($rows);
        }

        $total_orders      = count($rows);
        $gross_revenue     = 0.0;
        $completed_revenue = 0.0;
        $delivering_amount = 0.0;
        $pending_amount    = 0.0;
        $cancelled_amount  = 0.0;

        $status_map    = array();
        $channel_map   = array();
        $payment_map   = array();
        $daily_map     = array();
        $valid_ids     = array();
        $all_period_ids = array();

        $channel_labels = array(
            'checkout'          => __('Website Checkout', 'lx-landing'),
            'contact_form_7'    => __('Form Contact Form 7', 'lx-landing'),
            'quote_form'        => __('Form báo giá', 'lx-landing'),
            'quick_checkout'    => __('Mua nhanh', 'lx-landing'),
            'my_account_wallet' => __('Ví tài khoản', 'lx-landing'),
            'admin'             => __('Tạo thủ công (Admin)', 'lx-landing'),
            'rest-api'          => __('REST API', 'lx-landing'),
        );

        foreach ($rows as $r) {
            $status_key = strpos((string) $r->status, 'wc-') === 0 ? substr((string) $r->status, 3) : (string) $r->status;
            $amount     = (float) $r->total_amount;
            $is_rev     = in_array($status_key, $revenue_slugs, true);
            $oid        = (int) $r->id;

            $all_period_ids[] = $oid;
            if (!empty($r->date_paid_gmt) || in_array($status_key, array('completed', 'grab-delivered'), true)) {
                $paid_count++;
            }

            if ($is_rev) {
                $gross_revenue += $amount;
                $discount_sum  += (float) ($r->discount_total_amount ?? 0);
                $shipping_sum  += (float) ($r->shipping_total_amount ?? 0);
                $tax_sum       += (float) ($r->tax_amount ?? 0);
                $valid_ids[]    = $oid;
            }
            if (in_array($status_key, array('completed', 'grab-delivered'), true)) {
                $completed_revenue += $amount;
            }
            if (in_array($status_key, array('delivering', 'grab-shipping'), true)) {
                $delivering_amount += $amount;
            }
            if (in_array($status_key, array('pending', 'on-hold'), true)) {
                $pending_amount += $amount;
            }
            if (in_array($status_key, array('cancelled', 'refunded', 'failed', 'grab-failed'), true)) {
                $cancelled_amount += $amount;
            }

            // Status breakdown
            if (!isset($status_map[$status_key])) {
                $status_map[$status_key] = array(
                    'slug'   => $status_key,
                    'label'  => function_exists('wc_get_order_status_name') ? wc_get_order_status_name($status_key) : $status_key,
                    'count'  => 0,
                    'amount' => 0.0,
                    'url'    => add_query_arg('status', 'wc-' . $status_key, $this->is_hpos_enabled() ? admin_url('admin.php?page=wc-orders') : admin_url('edit.php?post_type=shop_order')),
                );
            }
            $status_map[$status_key]['count']++;
            $status_map[$status_key]['amount'] += $amount;

            // Channel breakdown
            $via = trim((string) ($r->created_via ?? ''));
            if ($via === '') {
                $via = 'checkout';
            }
            if (!isset($channel_map[$via])) {
                $channel_map[$via] = array(
                    'key'     => $via,
                    'label'   => isset($channel_labels[$via]) ? $channel_labels[$via] : ucfirst($via),
                    'orders'  => 0,
                    'revenue' => 0.0,
                );
            }
            $channel_map[$via]['orders']++;
            if ($is_rev) {
                $channel_map[$via]['revenue'] += $amount;
            }

            // Payment breakdown
            $pay_key = trim((string) $r->payment_method);
            if ($pay_key === '' && $via === 'contact_form_7') {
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
            if ($is_rev) {
                $payment_map[$pay_key]['revenue'] += $amount;
            }

            // Daily bucket
            $dt_local = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $r->date_created_gmt, $utc_tz);
            $day_key  = $dt_local ? $dt_local->setTimezone($tz)->format('Y-m-d') : substr((string) $r->date_created_gmt, 0, 10);
            if (!isset($daily_map[$day_key])) {
                $daily_map[$day_key] = array(
                    'date'    => $day_key,
                    'label'   => $dt_local ? $dt_local->setTimezone($tz)->format('d/m') : $day_key,
                    'revenue' => 0.0,
                    'orders'  => 0,
                );
            }
            $daily_map[$day_key]['orders']++;
            if ($is_rev) {
                $daily_map[$day_key]['revenue'] += $amount;
            }
        }

        // Fill continuous daily chart series (up to 31 days) or last 30 active buckets
        $chart_series = array();
        if ($range['start']) {
            $day_diff = (int) $range['start']->diff($range['end'])->days;
            if ($day_diff <= 31) {
                $cursor    = $range['start']->setTime(0, 0, 0);
                $limit_end = $range['end']->setTime(0, 0, 0);
                while ($cursor <= $limit_end) {
                    $k              = $cursor->format('Y-m-d');
                    $chart_series[] = isset($daily_map[$k]) ? $daily_map[$k] : array(
                        'date'    => $k,
                        'label'   => $cursor->format('d/m'),
                        'revenue' => 0.0,
                        'orders'  => 0,
                    );
                    $cursor = $cursor->modify('+1 day');
                }
            } else {
                $chart_series = array_values(array_slice($daily_map, -30));
            }
        } else {
            $chart_series = array_values(array_slice($daily_map, -30));
        }

        $statuses_list = array_values($status_map);
        usort($statuses_list, function ($a, $b) {
            return $b['count'] <=> $a['count'];
        });
        foreach ($statuses_list as &$st) {
            $st['amountFmt'] = $this->format_money_plain($st['amount']);
            $st['percent']   = $total_orders > 0 ? round(($st['count'] / $total_orders) * 100, 1) : 0;
        }
        unset($st);

        $channels_list = array_values($channel_map);
        usort($channels_list, function ($a, $b) {
            return $b['orders'] <=> $a['orders'];
        });
        foreach ($channels_list as &$ch) {
            $ch['revenueFmt'] = $this->format_money_plain($ch['revenue']);
            $ch['percent']    = $total_orders > 0 ? round(($ch['orders'] / $total_orders) * 100, 1) : 0;
        }
        unset($ch);

        $payments_list = array_values($payment_map);
        usort($payments_list, function ($a, $b) {
            return $b['orders'] <=> $a['orders'];
        });
        foreach ($payments_list as &$pm) {
            $pm['revenueFmt'] = $this->format_money_plain($pm['revenue']);
            $pm['percent']    = $total_orders > 0 ? round(($pm['orders'] / $total_orders) * 100, 1) : 0;
        }
        unset($pm);

        // Coupons used in period
        $coupons = $this->collect_coupons_usage($valid_ids);

        // Recent orders (last 8 overall or in period, desc)
        $recent_raw = array_slice(array_reverse($rows), 0, 8);
        $recent     = array();
        foreach ($recent_raw as $rr) {
            $st_slug   = strpos((string) $rr->status, 'wc-') === 0 ? substr((string) $rr->status, 3) : (string) $rr->status;
            $dt_local  = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $rr->date_created_gmt, $utc_tz);
            $buyer_str = trim((string) ($rr->buyer_name ?? ''));
            if ($buyer_str === '') {
                $buyer_str = __('Khách vãng lai', 'lx-landing');
            }
            $recent[] = array(
                'id'          => (int) $rr->id,
                'buyer'       => $buyer_str,
                'status'      => $st_slug,
                'statusLabel' => function_exists('wc_get_order_status_name') ? wc_get_order_status_name($st_slug) : $st_slug,
                'totalFmt'    => $this->format_money_plain((float) $rr->total_amount),
                'date'        => $dt_local ? $dt_local->setTimezone($tz)->format('d/m · H:i') : '',
                'payment'     => trim((string) $rr->payment_method_title) ?: __('Khác', 'lx-landing'),
                'editUrl'     => $this->is_hpos_enabled()
                    ? admin_url('admin.php?page=wc-orders&action=edit&id=' . (int) $rr->id)
                    : admin_url('post.php?post=' . (int) $rr->id . '&action=edit'),
            );
        }

        $completed_cnt = isset($status_map['completed']) ? $status_map['completed']['count'] : 0;
        $completed_cnt += isset($status_map['grab-delivered']) ? $status_map['grab-delivered']['count'] : 0;
        $delivering_cnt = isset($status_map['delivering']) ? $status_map['delivering']['count'] : 0;
        $delivering_cnt += isset($status_map['grab-shipping']) ? $status_map['grab-shipping']['count'] : 0;
        $pending_cnt = (isset($status_map['pending']) ? $status_map['pending']['count'] : 0)
            + (isset($status_map['on-hold']) ? $status_map['on-hold']['count'] : 0)
            + (isset($status_map['processing']) ? $status_map['processing']['count'] : 0);
        $cancelled_cnt = (isset($status_map['cancelled']) ? $status_map['cancelled']['count'] : 0)
            + (isset($status_map['refunded']) ? $status_map['refunded']['count'] : 0)
            + (isset($status_map['failed']) ? $status_map['failed']['count'] : 0)
            + (isset($status_map['grab-failed']) ? $status_map['grab-failed']['count'] : 0);

        $valid_cnt       = count($valid_ids);
        $aov             = $valid_cnt > 0 ? ($gross_revenue / $valid_cnt) : 0.0;
        $completion_rate = $total_orders > 0 ? round(($completed_cnt / $total_orders) * 100, 1) : 0.0;
        $paid_rate       = $total_orders > 0 ? round(($paid_count / $total_orders) * 100, 1) : 0.0;

        return array(
            'kpis'          => array(
                'grossRevenue'        => $gross_revenue,
                'grossRevenueFmt'     => $this->format_money_plain($gross_revenue),
                'completedRevenueFmt' => $this->format_money_plain($completed_revenue),
                'deliveringAmountFmt' => $this->format_money_plain($delivering_amount),
                'pendingAmountFmt'    => $this->format_money_plain($pending_amount),
                'cancelledAmountFmt'  => $this->format_money_plain($cancelled_amount),
                'discountFmt'         => $this->format_money_plain($discount_sum),
                'shippingFmt'         => $this->format_money_plain($shipping_sum),
                'taxFmt'              => $this->format_money_plain($tax_sum),
                'allTimeRevenueFmt'   => $this->format_money_plain($all_time_rev),
                'allTimeOrders'       => $all_time_cnt,
                'revenueDelta'        => $this->calc_delta($gross_revenue, $prev_revenue),
                'totalOrders'         => $total_orders,
                'todayOrders'         => $today_orders,
                'ordersDelta'         => $this->calc_delta($total_orders, $prev_orders),
                'aovFmt'              => $this->format_money_plain($aov),
                'completionRate'      => $completion_rate,
                'paidCount'           => $paid_count,
                'paidRate'            => $paid_rate,
                'vatCount'            => $vat_count,
                'pendingCount'        => $pending_cnt,
                'deliveringCount'     => $delivering_cnt,
                'completedCount'      => $completed_cnt,
                'cancelledCount'      => $cancelled_cnt,
            ),
            'snapshot'      => $snapshot,
            'chart'         => $chart_series,
            'statuses'      => $statuses_list,
            'channels'      => $channels_list,
            'payments'      => array_slice($payments_list, 0, 8),
            'coupons'       => $coupons,
            'recentOrders'  => $recent,
            'validOrderIds' => $valid_ids,
        );
    }

    /**
     * Aggregate coupon usage across valid orders in period.
     *
     * @param array $order_ids Valid order IDs.
     * @return array
     */
    private function collect_coupons_usage(array $order_ids)
    {
        if (empty($order_ids)) {
            return array('totalDiscountFmt' => $this->format_money_plain(0), 'items' => array());
        }
        global $wpdb;
        $items_table = $wpdb->prefix . 'woocommerce_order_items';
        $meta_table  = $wpdb->prefix . 'woocommerce_order_itemmeta';
        $ids         = array_map('absint', array_slice($order_ids, 0, 1000));
        $in_clause   = implode(',', array_fill(0, count($ids), '%d'));

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT oi.order_item_name AS code,
                    COUNT(DISTINCT oi.order_id) AS uses_cnt,
                    COALESCE(SUM(CAST(oim.meta_value AS DECIMAL(18,2))), 0) AS disc_amt
             FROM {$items_table} oi
             LEFT JOIN {$meta_table} oim ON (oim.order_item_id = oi.order_item_id AND oim.meta_key = 'discount_amount')
             WHERE oi.order_item_type = 'coupon'
               AND oi.order_id IN ({$in_clause})
             GROUP BY oi.order_item_name
             ORDER BY uses_cnt DESC, disc_amt DESC
             LIMIT 6",
            $ids
        ));

        $total_disc = 0.0;
        $list       = array();
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $amt = (float) $row->disc_amt;
                $total_disc += $amt;
                $list[] = array(
                    'code'        => strtoupper((string) $row->code),
                    'uses'        => (int) $row->uses_cnt,
                    'discountFmt' => $this->format_money_plain($amt),
                );
            }
        }

        return array(
            'totalDiscountFmt' => $this->format_money_plain($total_disc),
            'items'            => $list,
        );
    }

    /**
     * Collect Inventory, Product Views, Best Sellers, Top Viewed, Low Stock & Categories.
     *
     * @param array $valid_order_ids Valid order IDs in period.
     * @param array $range           Resolved date range.
     * @return array
     */
    private function collect_products_analytics(array $valid_order_ids, array $range)
    {
        global $wpdb;

        $posts_tbl  = $wpdb->posts;
        $meta_tbl   = $wpdb->postmeta;
        $lookup_tbl = $wpdb->prefix . 'wc_product_meta_lookup';
        $has_lookup = $this->table_exists($lookup_tbl);
        $low_thresh = (int) get_option('woocommerce_notify_low_stock_amount', 2);

        $inv = array(
            'total'      => 0,
            'published'  => 0,
            'draft'      => 0,
            'instock'    => 0,
            'lowStock'   => 0,
            'outofstock' => 0,
            'totalUnits' => 0,
        );

        $status_counts = $wpdb->get_results(
            "SELECT post_status, COUNT(*) AS cnt
             FROM {$posts_tbl}
             WHERE post_type = 'product' AND post_status IN ('publish','draft','pending','private')
             GROUP BY post_status"
        );
        if (is_array($status_counts)) {
            foreach ($status_counts as $sc) {
                $c = (int) $sc->cnt;
                $inv['total'] += $c;
                if ($sc->post_status === 'publish') {
                    $inv['published'] += $c;
                } else {
                    $inv['draft'] += $c;
                }
            }
        }

        $low_stock_list = array();
        if ($has_lookup) {
            $stock_row = $wpdb->get_row($wpdb->prepare(
                "SELECT
                    SUM(CASE WHEN l.stock_status = 'instock' THEN 1 ELSE 0 END) AS instock_cnt,
                    SUM(CASE WHEN l.stock_status = 'outofstock' THEN 1 ELSE 0 END) AS outofstock_cnt,
                    SUM(CASE WHEN l.stock_status = 'instock'
                              AND l.stock_quantity IS NOT NULL
                              AND l.stock_quantity > 0
                              AND l.stock_quantity <= COALESCE(NULLIF((SELECT CAST(pm_lsa.meta_value AS SIGNED) FROM {$meta_tbl} pm_lsa WHERE pm_lsa.post_id = p.ID AND pm_lsa.meta_key = '_low_stock_amount' LIMIT 1), 0), %d)
                        THEN 1 ELSE 0 END) AS low_stock_cnt,
                    COALESCE(SUM(CASE WHEN l.stock_quantity IS NOT NULL AND l.stock_quantity > 0 THEN l.stock_quantity ELSE 0 END), 0) AS total_units
                 FROM {$posts_tbl} p
                 INNER JOIN {$lookup_tbl} l ON l.product_id = p.ID
                 WHERE p.post_type = 'product' AND p.post_status IN ('publish','draft','pending','private')",
                $low_thresh
            ));
            if ($stock_row) {
                $inv['instock']    = (int) $stock_row->instock_cnt;
                $inv['outofstock'] = (int) $stock_row->outofstock_cnt;
                $inv['lowStock']   = (int) $stock_row->low_stock_cnt;
                $inv['totalUnits'] = (int) $stock_row->total_units;
            }

            $alert_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT p.ID, p.post_title, l.stock_status, l.stock_quantity, l.sku
                 FROM {$posts_tbl} p
                 INNER JOIN {$lookup_tbl} l ON l.product_id = p.ID
                 WHERE p.post_type = 'product'
                   AND p.post_status IN ('publish','draft','pending','private')
                   AND (
                       l.stock_status = 'outofstock'
                       OR (l.stock_status = 'instock' AND l.stock_quantity IS NOT NULL AND l.stock_quantity > 0 AND l.stock_quantity <= %d)
                   )
                 ORDER BY (l.stock_status = 'outofstock') DESC, l.stock_quantity ASC, p.post_date DESC
                 LIMIT 8",
                $low_thresh
            ));
            if (is_array($alert_rows)) {
                foreach ($alert_rows as $ar) {
                    $low_stock_list[] = array(
                        'id'          => (int) $ar->ID,
                        'name'        => html_entity_decode((string) $ar->post_title, ENT_QUOTES, 'UTF-8'),
                        'sku'         => (string) $ar->sku,
                        'stockStatus' => (string) $ar->stock_status,
                        'stockQty'    => $ar->stock_quantity !== null ? (int) $ar->stock_quantity : null,
                        'editUrl'     => (string) get_edit_post_link((int) $ar->ID, 'raw'),
                    );
                }
            }
        }

        // Views stats (from product-views.php)
        $views_stats = function_exists('lx_get_product_views_stats')
            ? lx_get_product_views_stats()
            : array(
                'total_views'      => 0,
                'viewed_products'  => 0,
                'avg_views'        => 0,
                'views_today'      => 0,
                'views_7d'         => 0,
                'views_this_month' => 0,
                'month_trend'      => 'flat',
                'month_badge'      => '0%',
            );

        // Top viewed products
        $top_viewed = array();
        $v_rows = $wpdb->get_results(
            "SELECT p.ID, p.post_title, CAST(pm.meta_value AS UNSIGNED) AS views,
                    COALESCE((SELECT CAST(pm_s.meta_value AS UNSIGNED) FROM {$meta_tbl} pm_s WHERE pm_s.post_id = p.ID AND pm_s.meta_key = 'total_sales' LIMIT 1), 0) AS total_sales
             FROM {$posts_tbl} p
             INNER JOIN {$meta_tbl} pm ON (pm.post_id = p.ID AND pm.meta_key = 'lx_product_views')
             WHERE p.post_type = 'product' AND p.post_status IN ('publish','draft','pending','private')
               AND CAST(pm.meta_value AS UNSIGNED) > 0
             ORDER BY views DESC, p.post_date DESC
             LIMIT 8"
        );
        if (is_array($v_rows)) {
            foreach ($v_rows as $vr) {
                $top_viewed[] = array(
                    'id'         => (int) $vr->ID,
                    'name'       => html_entity_decode((string) $vr->post_title, ENT_QUOTES, 'UTF-8'),
                    'views'      => (int) $vr->views,
                    'totalSales' => (int) $vr->total_sales,
                    'editUrl'    => (string) get_edit_post_link((int) $vr->ID, 'raw'),
                    'viewUrl'    => (string) get_permalink((int) $vr->ID),
                );
            }
        }

        // Top best-selling products in period
        $top_selling  = array();
        $total_units_sold = 0;
        if (!empty($valid_order_ids)) {
            $items_table  = $wpdb->prefix . 'woocommerce_order_items';
            $itemmeta_tbl = $wpdb->prefix . 'woocommerce_order_itemmeta';
            $ids          = array_map('absint', array_slice($valid_order_ids, 0, 1000));
            $in_clause    = implode(',', array_fill(0, count($ids), '%d'));

            $raw_items = $wpdb->get_results($wpdb->prepare(
                "SELECT
                    MAX(oi.order_item_name) AS product_name,
                    COALESCE(MAX(CASE WHEN oim.meta_key = '_product_id' THEN oim.meta_value END), 0) AS product_id,
                    SUM(CAST(COALESCE(CASE WHEN oim.meta_key = '_qty' THEN oim.meta_value END, 0) AS DECIMAL(12,2))) AS total_qty,
                    SUM(CAST(COALESCE(CASE WHEN oim.meta_key = '_line_total' THEN oim.meta_value END, 0) AS DECIMAL(18,2))) AS total_sales
                 FROM {$items_table} oi
                 INNER JOIN {$itemmeta_tbl} oim ON oim.order_item_id = oi.order_item_id
                 WHERE oi.order_item_type = 'line_item'
                   AND oi.order_id IN ({$in_clause})
                   AND oim.meta_key IN ('_product_id', '_qty', '_line_total')
                 GROUP BY oi.order_item_id",
                $ids
            ));

            $grouped = array();
            if (is_array($raw_items)) {
                foreach ($raw_items as $ri) {
                    $pid = (int) $ri->product_id;
                    $qty = (int) $ri->total_qty;
                    $rev = (float) $ri->total_sales;
                    $total_units_sold += $qty;
                    $key = $pid > 0 ? 'p_' . $pid : 'n_' . md5((string) $ri->product_name);
                    if (!isset($grouped[$key])) {
                        $grouped[$key] = array(
                            'id'      => $pid,
                            'name'    => html_entity_decode((string) $ri->product_name, ENT_QUOTES, 'UTF-8'),
                            'qty'     => 0,
                            'revenue' => 0.0,
                        );
                    }
                    $grouped[$key]['qty']     += $qty;
                    $grouped[$key]['revenue'] += $rev;
                }
            }

            usort($grouped, function ($a, $b) {
                if ($b['qty'] === $a['qty']) {
                    return $b['revenue'] <=> $a['revenue'];
                }
                return $b['qty'] <=> $a['qty'];
            });

            foreach (array_slice($grouped, 0, 8) as $item) {
                $item['revenueFmt'] = $this->format_money_plain($item['revenue']);
                $item['editUrl']    = $item['id'] > 0 ? (string) get_edit_post_link($item['id'], 'raw') : '';
                $item['ordersUrl']  = add_query_arg(array(
                    'page'          => 'wc-orders',
                    's'             => $item['name'],
                    'search-filter' => 'products',
                ), admin_url('admin.php'));
                $top_selling[] = $item;
            }
        }

        // Top Categories (product count + total views per category)
        $categories = array();
        $cat_rows   = $wpdb->get_results(
            "SELECT t.term_id, t.name, t.slug,
                    COUNT(DISTINCT p.ID) AS prod_cnt,
                    COALESCE(SUM(CAST(pm.meta_value AS UNSIGNED)), 0) AS cat_views
             FROM {$wpdb->terms} t
             INNER JOIN {$wpdb->term_taxonomy} tt ON (tt.term_id = t.term_id AND tt.taxonomy = 'product_cat')
             LEFT JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
             LEFT JOIN {$posts_tbl} p ON (p.ID = tr.object_id AND p.post_type = 'product' AND p.post_status = 'publish')
             LEFT JOIN {$meta_tbl} pm ON (pm.post_id = p.ID AND pm.meta_key = 'lx_product_views')
             GROUP BY t.term_id, t.name, t.slug
             HAVING prod_cnt > 0
             ORDER BY prod_cnt DESC, cat_views DESC
             LIMIT 7"
        );
        if (is_array($cat_rows)) {
            foreach ($cat_rows as $cr) {
                $categories[] = array(
                    'id'       => (int) $cr->term_id,
                    'name'     => html_entity_decode((string) $cr->name, ENT_QUOTES, 'UTF-8'),
                    'count'    => (int) $cr->prod_cnt,
                    'views'    => (int) $cr->cat_views,
                    'listUrl'  => add_query_arg(array('post_type' => 'product', 'product_cat' => $cr->slug), admin_url('edit.php')),
                );
            }
        }

        return array(
            'inventory'      => $inv,
            'totalUnitsSold' => $total_units_sold,
            'views'          => $views_stats,
            'topSelling'     => $top_selling,
            'topViewed'      => $top_viewed,
            'lowStockItems'  => $low_stock_list,
            'categories'     => $categories,
        );
    }

    /**
     * Collect Customer KPIs, Segmentation, Top Spenders & Wallet total.
     *
     * @param array $range Resolved date range.
     * @return array
     */
    private function collect_customers_analytics(array $range)
    {
        global $wpdb;

        $cap_key = $wpdb->prefix . 'capabilities';
        $utc_tz  = new DateTimeZone('UTC');

        $cust_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT u.ID, u.user_registered, u.display_name, u.user_email,
                    MAX(CASE WHEN m_lock.meta_key = '_lx_account_locked' THEN m_lock.meta_value END) AS is_locked,
                    MAX(CASE WHEN m_phone.meta_key = 'billing_phone' THEN m_phone.meta_value END) AS phone,
                    MAX(CASE WHEN m_wal.meta_key = '_lx_wallet_balance' THEN m_wal.meta_value END) AS wallet_bal
             FROM {$wpdb->users} u
             INNER JOIN {$wpdb->usermeta} cap ON (cap.user_id = u.ID AND cap.meta_key = %s)
             LEFT JOIN {$wpdb->usermeta} m_lock ON (m_lock.user_id = u.ID AND m_lock.meta_key = '_lx_account_locked')
             LEFT JOIN {$wpdb->usermeta} m_phone ON (m_phone.user_id = u.ID AND m_phone.meta_key = 'billing_phone')
             LEFT JOIN {$wpdb->usermeta} m_wal ON (m_wal.user_id = u.ID AND m_wal.meta_key = '_lx_wallet_balance')
             WHERE cap.meta_value LIKE %s
               AND cap.meta_value NOT LIKE %s
               AND cap.meta_value NOT LIKE %s
             GROUP BY u.ID, u.user_registered, u.display_name, u.user_email",
            $cap_key,
            '%"customer"%',
            '%"administrator"%',
            '%"shop_manager"%'
        ));

        $total_customers = 0;
        $new_in_period   = 0;
        $locked_count    = 0;
        $wallet_total    = 0.0;
        $cust_map        = array();

        $start_utc_str = $range['start'] ? $range['start']->setTimezone($utc_tz)->format('Y-m-d H:i:s') : '';
        $end_utc_str   = $range['end']->setTimezone($utc_tz)->format('Y-m-d H:i:s');

        if (is_array($cust_rows)) {
            foreach ($cust_rows as $cr) {
                $total_customers++;
                if ((string) $cr->is_locked === 'yes') {
                    $locked_count++;
                }
                $wallet_total += (float) ($cr->wallet_bal ?? 0);
                $reg = (string) $cr->user_registered;
                if ($start_utc_str === '' || ($reg >= $start_utc_str && $reg <= $end_utc_str)) {
                    $new_in_period++;
                }
                $cust_map[(int) $cr->ID] = array(
                    'id'    => (int) $cr->ID,
                    'name'  => trim((string) $cr->display_name) ?: (string) $cr->user_email,
                    'email' => (string) $cr->user_email,
                    'phone' => (string) ($cr->phone ?? ''),
                );
            }
        }

        // Order-derived customer stats (registered + guest buyers)
        $lifetime_buyers = array();
        $period_buyers   = array();

        if ($this->is_hpos_enabled()) {
            $orders_table = $wpdb->prefix . 'wc_orders';
            $addr_table   = $wpdb->prefix . 'wc_order_addresses';

            $o_rows = $wpdb->get_results(
                "SELECT o.id, o.customer_id, o.billing_email, o.total_amount, o.date_created_gmt,
                        CONCAT(COALESCE(ba.first_name, ''), ' ', COALESCE(ba.last_name, '')) AS buyer_name,
                        ba.phone AS buyer_phone
                 FROM {$orders_table} o
                 LEFT JOIN {$addr_table} ba ON (ba.order_id = o.id AND ba.address_type = 'billing')
                 WHERE o.type = 'shop_order'
                   AND o.status IN ('wc-processing','wc-delivering','wc-grab-shipping','wc-completed','wc-grab-delivered')"
            );

            if (is_array($o_rows)) {
                foreach ($o_rows as $or) {
                    $cid   = (int) $or->customer_id;
                    $email = strtolower(trim((string) $or->billing_email));
                    $phone = preg_replace('/[^0-9]/', '', (string) ($or->buyer_phone ?? ''));
                    $key   = $cid > 0 ? 'u:' . $cid : ($phone !== '' ? 'p:' . $phone : ($email !== '' ? 'e:' . $email : 'o:' . (int) $or->id));
                    $name  = ($cid > 0 && isset($cust_map[$cid])) ? $cust_map[$cid]['name'] : (trim((string) $or->buyer_name) ?: ($email ?: __('Khách vãng lai', 'lx-landing')));
                    $amt   = (float) $or->total_amount;

                    if (!isset($lifetime_buyers[$key])) {
                        $lifetime_buyers[$key] = array(
                            'id'     => $cid,
                            'name'   => $name,
                            'phone'  => $phone ?: ($cid > 0 && isset($cust_map[$cid]) ? $cust_map[$cid]['phone'] : ''),
                            'email'  => $email ?: ($cid > 0 && isset($cust_map[$cid]) ? $cust_map[$cid]['email'] : ''),
                            'orders' => 0,
                            'spent'  => 0.0,
                        );
                    }
                    $lifetime_buyers[$key]['orders']++;
                    $lifetime_buyers[$key]['spent'] += $amt;

                    $dt_gmt = (string) $or->date_created_gmt;
                    if ($start_utc_str === '' || ($dt_gmt >= $start_utc_str && $dt_gmt <= $end_utc_str)) {
                        if (!isset($period_buyers[$key])) {
                            $period_buyers[$key] = array(
                                'id'     => $cid,
                                'name'   => $name,
                                'phone'  => $lifetime_buyers[$key]['phone'],
                                'email'  => $lifetime_buyers[$key]['email'],
                                'orders' => 0,
                                'spent'  => 0.0,
                            );
                        }
                        $period_buyers[$key]['orders']++;
                        $period_buyers[$key]['spent'] += $amt;
                    }
                }
            }
        }

        $buyers_cnt = 0;
        $repeat_cnt = 0;
        $vip_cnt    = 0;
        $one_time   = 0;
        foreach ($lifetime_buyers as $k => $lb) {
            if (strpos($k, 'u:') === 0) {
                $buyers_cnt++;
            }
            if ($lb['orders'] >= 2) {
                $repeat_cnt++;
            } else {
                $one_time++;
            }
            if ($lb['spent'] >= 5000000 || $lb['orders'] >= 3) {
                $vip_cnt++;
            }
        }
        $no_orders_cnt = max(0, $total_customers - $buyers_cnt);

        $format_top = function ($list) {
            $arr = array_values($list);
            usort($arr, function ($a, $b) {
                if ($b['spent'] === $a['spent']) {
                    return $b['orders'] <=> $a['orders'];
                }
                return $b['spent'] <=> $a['spent'];
            });
            $top = array_slice($arr, 0, 7);
            foreach ($top as &$item) {
                $item['spentFmt'] = $this->format_money_plain($item['spent']);
                $item['url']      = admin_url('admin.php?page=lx-customers');
            }
            return $top;
        };

        return array(
            'totalCustomers' => $total_customers,
            'newInPeriod'    => $new_in_period,
            'buyersCount'    => count($lifetime_buyers),
            'repeatCount'    => $repeat_cnt,
            'vipCount'       => $vip_cnt,
            'oneTimeCount'   => $one_time,
            'noOrdersCount'  => $no_orders_cnt,
            'lockedCount'    => $locked_count,
            'walletTotalFmt' => $this->format_money_plain($wallet_total),
            'topLifetime'    => $format_top($lifetime_buyers),
            'topPeriod'      => $format_top($period_buyers),
        );
    }

    /**
     * Collect Payment Gateway transactions breakdown from wp_lx_payment_transactions.
     *
     * @param array $range Resolved date range.
     * @return array
     */
    private function collect_gateway_analytics(array $range)
    {
        global $wpdb;
        $tx_table = $wpdb->prefix . 'lx_payment_transactions';
        if (!$this->table_exists($tx_table)) {
            return array('enabled' => false, 'total' => 0, 'paidAmountFmt' => $this->format_money_plain(0), 'byStatus' => array());
        }

        $where  = '1=1';
        $params = array();
        if ($range['start']) {
            $where   .= ' AND created_at >= %s AND created_at <= %s';
            $params[] = $range['start']->format('Y-m-d H:i:s');
            $params[] = $range['end']->format('Y-m-d H:i:s');
        }

        $sql  = "SELECT payment_status, COUNT(*) AS cnt, COALESCE(SUM(amount), 0) AS amt FROM {$tx_table} WHERE {$where} GROUP BY payment_status";
        $rows = !empty($params) ? $wpdb->get_results($wpdb->prepare($sql, $params)) : $wpdb->get_results($sql);

        $total       = 0;
        $paid_amount = 0.0;
        $by_status   = array();
        $labels      = class_exists('LX_Payment_Status_Manager') ? LX_Payment_Status_Manager::get_statuses() : array();

        if (is_array($rows)) {
            foreach ($rows as $r) {
                $st   = (string) $r->payment_status;
                $cnt  = (int) $r->cnt;
                $amt  = (float) $r->amt;
                $total += $cnt;
                if ($st === 'paid') {
                    $paid_amount += $amt;
                }
                $by_status[] = array(
                    'status'    => $st,
                    'label'     => isset($labels[$st]['label']) ? $labels[$st]['label'] : ucfirst($st),
                    'color'     => isset($labels[$st]['badge_color']) ? $labels[$st]['badge_color'] : '#64748b',
                    'count'     => $cnt,
                    'amountFmt' => $this->format_money_plain($amt),
                );
            }
        }

        return array(
            'enabled'       => true,
            'total'         => $total,
            'paidAmountFmt' => $this->format_money_plain($paid_amount),
            'byStatus'      => $by_status,
        );
    }

    /**
     * Collect data across all store extension modules: Staff, Wallet, Affiliate, Tickets, Leads, Flash Sale.
     *
     * @param array $range Resolved date range.
     * @return array
     */
    private function collect_ecosystem_analytics(array $range)
    {
        global $wpdb;

        // 1. Staff & Care Logs
        $staff_data = array(
            'enabled'    => class_exists('LX_Admin_Staff_Dashboard'),
            'total'      => 0,
            'accepting'  => 0,
            'careLogs'   => 0,
            'topStaff'   => array(),
        );
        if ($staff_data['enabled']) {
            $staff_opts = LX_Admin_Staff_Dashboard::get_staff_options(false);
            $staff_data['total'] = count($staff_opts);
            foreach ($staff_opts as $so) {
                if (!empty($so['accepting'])) {
                    $staff_data['accepting']++;
                }
            }
            $care_tbl = LX_Admin_Staff_Dashboard::get_care_logs_table();
            if ($this->table_exists($care_tbl)) {
                $care_where  = '1=1';
                $care_params = array();
                if ($range['start']) {
                    $care_where  .= ' AND created_at >= %s AND created_at <= %s';
                    $care_params[] = $range['start']->format('Y-m-d H:i:s');
                    $care_params[] = $range['end']->format('Y-m-d H:i:s');
                }
                $care_sql = "SELECT staff_id, staff_name, COUNT(*) AS cnt FROM {$care_tbl} WHERE {$care_where} GROUP BY staff_id, staff_name ORDER BY cnt DESC LIMIT 5";
                $c_rows   = !empty($care_params) ? $wpdb->get_results($wpdb->prepare($care_sql, $care_params)) : $wpdb->get_results($care_sql);
                if (is_array($c_rows)) {
                    foreach ($c_rows as $cr) {
                        $staff_data['careLogs'] += (int) $cr->cnt;
                        $staff_data['topStaff'][] = array(
                            'id'    => (int) $cr->staff_id,
                            'name'  => (string) $cr->staff_name,
                            'count' => (int) $cr->cnt,
                        );
                    }
                }
            }
        }

        // 2. Wallet
        $wallet_tbl  = $wpdb->prefix . 'lx_wallet_transactions';
        $wallet_data = array(
            'enabled'         => function_exists('lx_is_wallet_enabled') && lx_is_wallet_enabled() && $this->table_exists($wallet_tbl),
            'totalBalanceFmt' => $this->format_money_plain(0),
            'depositFmt'      => $this->format_money_plain(0),
            'spentFmt'        => $this->format_money_plain(0),
            'pendingRequests' => 0,
            'txCount'         => 0,
        );
        if ($wallet_data['enabled']) {
            $tot_bal = (float) $wpdb->get_var("SELECT COALESCE(SUM(CAST(meta_value AS DECIMAL(19,4))), 0) FROM {$wpdb->usermeta} WHERE meta_key = '_lx_wallet_balance'");
            $wallet_data['totalBalanceFmt'] = $this->format_money_plain($tot_bal);
            $wallet_data['pendingRequests'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wallet_tbl} WHERE status = 'pending'");

            $w_where  = '1=1';
            $w_params = array();
            if ($range['start']) {
                $w_where  .= ' AND created_at >= %s AND created_at <= %s';
                $w_params[] = $range['start']->format('Y-m-d H:i:s');
                $w_params[] = $range['end']->format('Y-m-d H:i:s');
            }
            $w_sql  = "SELECT type, status, COUNT(*) AS cnt, COALESCE(SUM(amount), 0) AS amt FROM {$wallet_tbl} WHERE {$w_where} GROUP BY type, status";
            $w_rows = !empty($w_params) ? $wpdb->get_results($wpdb->prepare($w_sql, $w_params)) : $wpdb->get_results($w_sql);
            $dep_sum = 0.0;
            $pay_sum = 0.0;
            if (is_array($w_rows)) {
                foreach ($w_rows as $wr) {
                    $wallet_data['txCount'] += (int) $wr->cnt;
                    if (in_array($wr->status, array('approved', 'completed'), true)) {
                        if ($wr->type === 'deposit') {
                            $dep_sum += (float) $wr->amt;
                        } elseif ($wr->type === 'payment') {
                            $pay_sum += abs((float) $wr->amt);
                        }
                    }
                }
            }
            $wallet_data['depositFmt'] = $this->format_money_plain($dep_sum);
            $wallet_data['spentFmt']   = $this->format_money_plain($pay_sum);
        }

        // 3. Affiliate
        $aff_data = array(
            'enabled'        => function_exists('lx_is_affiliate_enabled') && lx_is_affiliate_enabled(),
            'partners'       => 0,
            'clicks'         => 0,
            'referredOrders' => 0,
            'balanceFmt'     => $this->format_money_plain(0),
            'withdrawnFmt'   => $this->format_money_plain(0),
        );
        if ($aff_data['enabled']) {
            $aff_rows = $wpdb->get_results(
                "SELECT user_id,
                        MAX(CASE WHEN meta_key = '_lx_aff_clicks' THEN CAST(meta_value AS UNSIGNED) END) AS clicks,
                        MAX(CASE WHEN meta_key = '_lx_aff_total_orders' THEN CAST(meta_value AS UNSIGNED) END) AS orders,
                        MAX(CASE WHEN meta_key = '_lx_aff_balance' THEN CAST(meta_value AS DECIMAL(18,2)) END) AS bal,
                        MAX(CASE WHEN meta_key = '_lx_aff_withdrawn' THEN CAST(meta_value AS DECIMAL(18,2)) END) AS wdr
                 FROM {$wpdb->usermeta}
                 WHERE meta_key IN ('_lx_aff_code','_lx_aff_clicks','_lx_aff_total_orders','_lx_aff_balance','_lx_aff_withdrawn')
                 GROUP BY user_id
                 HAVING MAX(CASE WHEN meta_key = '_lx_aff_code' THEN meta_value END) IS NOT NULL"
            );
            $bal_sum = 0.0;
            $wdr_sum = 0.0;
            if (is_array($aff_rows)) {
                $aff_data['partners'] = count($aff_rows);
                foreach ($aff_rows as $ar) {
                    $aff_data['clicks']         += (int) ($ar->clicks ?? 0);
                    $aff_data['referredOrders'] += (int) ($ar->orders ?? 0);
                    $bal_sum                    += (float) ($ar->bal ?? 0);
                    $wdr_sum                    += (float) ($ar->wdr ?? 0);
                }
            }
            $aff_data['balanceFmt']   = $this->format_money_plain($bal_sum);
            $aff_data['withdrawnFmt'] = $this->format_money_plain($wdr_sum);
        }

        // 4. Support Tickets
        $tk_tbl  = $wpdb->prefix . 'lx_support_tickets';
        $tk_data = array(
            'enabled'     => function_exists('lx_woo_is_tickets_enabled') && lx_woo_is_tickets_enabled() && $this->table_exists($tk_tbl),
            'total'       => 0,
            'open'        => 0,
            'closed'      => 0,
            'unreadAdmin' => 0,
        );
        if ($tk_data['enabled']) {
            $tk_rows = $wpdb->get_results("SELECT status, unread_admin, COUNT(*) AS cnt FROM {$tk_tbl} GROUP BY status, unread_admin");
            if (is_array($tk_rows)) {
                foreach ($tk_rows as $tr) {
                    $c = (int) $tr->cnt;
                    $tk_data['total'] += $c;
                    if (in_array($tr->status, array('closed', 'resolved'), true)) {
                        $tk_data['closed'] += $c;
                    } else {
                        $tk_data['open'] += $c;
                    }
                    if ((int) $tr->unread_admin === 1) {
                        $tk_data['unreadAdmin'] += $c;
                    }
                }
            }
        }

        // 5. Lead Inbox (CFDB7)
        $db7_tbl   = $wpdb->prefix . 'db7_forms';
        $lead_data = array(
            'enabled' => $this->table_exists($db7_tbl),
            'total'   => 0,
            'unread'  => 0,
        );
        if ($lead_data['enabled']) {
            $lead_data['total'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$db7_tbl}");
            $lead_data['unread'] = class_exists('LX_Lead_Inbox') && method_exists('LX_Lead_Inbox', 'get_unread_count')
                ? (int) LX_Lead_Inbox::get_unread_count()
                : (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$db7_tbl} WHERE form_value LIKE %s", '%s:12:"cfdb7_status";s:6:"unread";%'));
        }

        // 6. Flash Sale
        $fs_active = function_exists('lx_get_active_flash_sale') ? lx_get_active_flash_sale() : null;
        $fs_data   = array(
            'enabled'   => function_exists('lx_kit_is_module_enabled') && lx_kit_is_module_enabled('woo_flash_sale') && (bool) get_option('options_lx_fs_enable', false),
            'running'   => !empty($fs_active),
            'itemCount' => (!empty($fs_active['items']) && is_array($fs_active['items'])) ? count($fs_active['items']) : 0,
        );

        return array(
            'staff'     => $staff_data,
            'wallet'    => $wallet_data,
            'affiliate' => $aff_data,
            'tickets'   => $tk_data,
            'leads'     => $lead_data,
            'flashSale' => $fs_data,
        );
    }

    /**
     * AJAX: Return refreshed Store Dashboard payload.
     */
    public function ajax_dashboard_data()
    {
        check_ajax_referer(self::NONCE_KEY, 'security');
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => __('Bạn không có quyền truy cập.', 'lx-landing')), 403);
        }

        $period    = isset($_POST['period']) ? sanitize_key(wp_unslash($_POST['period'])) : '30days';
        $date_from = isset($_POST['date_from']) ? sanitize_text_field(wp_unslash($_POST['date_from'])) : '';
        $date_to   = isset($_POST['date_to']) ? sanitize_text_field(wp_unslash($_POST['date_to'])) : '';

        wp_send_json_success($this->get_dashboard_data($period, $date_from, $date_to));
    }

    /**
     * Prevent CSV formula injection.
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
     * AJAX: Export summary store report as UTF-8 BOM CSV.
     */
    public function ajax_export_csv()
    {
        check_ajax_referer(self::NONCE_KEY, 'security');
        if (!current_user_can('manage_woocommerce')) {
            wp_die(self::esc(__('Bạn không có quyền xuất báo cáo.', 'lx-landing')));
        }

        $period    = isset($_GET['period']) ? sanitize_key(wp_unslash($_GET['period'])) : '30days';
        $date_from = isset($_GET['date_from']) ? sanitize_text_field(wp_unslash($_GET['date_from'])) : '';
        $date_to   = isset($_GET['date_to']) ? sanitize_text_field(wp_unslash($_GET['date_to'])) : '';

        $data     = $this->get_dashboard_data($period, $date_from, $date_to);
        $filename = 'bao-cao-cua-hang-' . sanitize_file_name($period) . '-' . wp_date('Ymd-His') . '.csv';

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");

        $put = function ($row) use ($out) {
            fputcsv($out, array_map(array($this, 'sanitize_csv_cell'), $row));
        };

        $k = $data['orders']['kpis'];
        $p = $data['products'];
        $c = $data['customers'];

        $put(array(__('BÁO CÁO THỐNG KÊ CỬA HÀNG', 'lx-landing'), $data['periodLabel'], $data['generatedAt']));
        $put(array(''));
        $put(array(__('CHỈ SỐ TỔNG QUAN', 'lx-landing'), __('GIÁ TRỊ', 'lx-landing'), __('GHI CHÚ', 'lx-landing')));
        $put(array(__('Doanh thu ước tính trong kỳ', 'lx-landing'), $k['grossRevenueFmt'], ''));
        $put(array(__('Thực thu hoàn thành', 'lx-landing'), $k['completedRevenueFmt'], ''));
        $put(array(__('Tổng đơn hàng trong kỳ', 'lx-landing'), $k['totalOrders'], sprintf(__('Hôm nay: %d', 'lx-landing'), $k['todayOrders'])));
        $put(array(__('Giá trị TB / đơn (AOV)', 'lx-landing'), $k['aovFmt'], ''));
        $put(array(__('Tỉ lệ hoàn thành', 'lx-landing'), $k['completionRate'] . '%', ''));
        $put(array(__('Tổng sản phẩm', 'lx-landing'), $p['inventory']['total'], sprintf(__('Còn hàng: %d | Sắp hết: %d | Hết: %d', 'lx-landing'), $p['inventory']['instock'], $p['inventory']['lowStock'], $p['inventory']['outofstock'])));
        $put(array(__('Tổng lượt xem sản phẩm', 'lx-landing'), $p['views']['total_views'], sprintf(__('Tháng này: %d', 'lx-landing'), $p['views']['views_this_month'])));
        $put(array(__('Tổng khách hàng', 'lx-landing'), $c['totalCustomers'], sprintf(__('Mới trong kỳ: %d | Quay lại: %d', 'lx-landing'), $c['newInPeriod'], $c['repeatCount'])));

        if (!empty($data['products']['topSelling'])) {
            $put(array(''));
            $put(array(__('TOP SẢN PHẨM BÁN CHẠY', 'lx-landing'), __('SỐ LƯỢNG', 'lx-landing'), __('DOANH THU', 'lx-landing')));
            foreach ($data['products']['topSelling'] as $ts) {
                $put(array($ts['name'], $ts['qty'], $ts['revenueFmt']));
            }
        }

        if (!empty($data['orders']['payments'])) {
            $put(array(''));
            $put(array(__('PHƯƠNG THỨC THANH TOÁN', 'lx-landing'), __('SỐ ĐƠN', 'lx-landing'), __('DOANH THU', 'lx-landing')));
            foreach ($data['orders']['payments'] as $pm) {
                $put(array($pm['label'], $pm['orders'], $pm['revenueFmt']));
            }
        }

        fclose($out);
        exit;
    }

    /**
     * Render Store Statistics & Executive Dashboard page.
     */
    public function render_admin_page()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(self::esc(__('Bạn không có quyền truy cập trang này.', 'lx-landing')));
        }

        $initial = $this->get_dashboard_data('30days');
        $orders_url = $this->is_hpos_enabled() ? admin_url('admin.php?page=wc-orders') : admin_url('edit.php?post_type=shop_order');
        ?>
        <div class="wrap lx-sd-wrap" id="lx-store-dashboard-app"
             data-initial="<?php echo self::esc(wp_json_encode($initial, JSON_UNESCAPED_UNICODE)); ?>">

            <!-- Top Header Banner & Command Dock (Japanese Kakaku / Yahoo BI Style) -->
            <header class="lx-sd-header">
                <div class="lx-sd-header-banner">
                    <div class="lx-sd-title-block">
                        <span class="lx-sd-banner-bar"></span>
                        <div class="lx-sd-banner-icon">
                            <span class="dashicons dashicons-chart-area"></span>
                        </div>
                        <div class="lx-sd-title-text">
                            <div class="lx-sd-title-row">
                                <h1 class="wp-heading-inline"><?php echo self::esc(__('Thống kê & Điều hành Cửa hàng', 'lx-landing')); ?></h1>
                                <span class="lx-sd-period-badge" id="lx-sd-period-badge"><?php echo self::esc($initial['periodLabel']); ?></span>
                                <span class="lx-sd-live-pill"><?php echo self::esc($this->is_hpos_enabled() ? __('HPOS Sync', 'lx-landing') : __('WC Standard', 'lx-landing')); ?></span>
                            </div>
                            <div class="lx-sd-sub-meta">
                                <span><?php echo self::esc(__('Cập nhật lúc:', 'lx-landing')); ?> <strong id="lx-sd-generated-at"><?php echo self::esc($initial['generatedAt']); ?></strong></span>
                                <span class="lx-sd-dot-sep">|</span>
                                <span><?php echo self::esc(__('Toàn bộ dữ liệu được tổng hợp trực tiếp từ đơn hàng, kho, khách hàng & phân hệ mở rộng', 'lx-landing')); ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="lx-sd-actions">
                        <button type="button" id="lx-sd-refresh" class="lx-sd-btn lx-sd-btn-banner" title="<?php echo self::esc(__('Làm mới toàn bộ số liệu', 'lx-landing')); ?>">
                            <span class="dashicons dashicons-update"></span>
                            <span><?php echo self::esc(__('Làm mới', 'lx-landing')); ?></span>
                        </button>
                        <a href="#" id="lx-sd-export-csv" class="lx-sd-btn lx-sd-btn-banner-green" title="<?php echo self::esc(__('Xuất báo cáo CSV', 'lx-landing')); ?>">
                            <span class="dashicons dashicons-download"></span>
                            <span><?php echo self::esc(__('Xuất CSV', 'lx-landing')); ?></span>
                        </a>
                        <button type="button" id="lx-sd-print" class="lx-sd-btn lx-sd-btn-banner" title="<?php echo self::esc(__('In hoặc xuất PDF', 'lx-landing')); ?>">
                            <span class="dashicons dashicons-printer"></span>
                            <span><?php echo self::esc(__('In báo cáo', 'lx-landing')); ?></span>
                        </button>
                    </div>
                </div>

                <div class="lx-sd-header-dock">
                    <nav class="lx-sd-quick-links" aria-label="<?php echo self::esc(__('Lối tắt phân hệ', 'lx-landing')); ?>">
                        <span class="lx-sd-dock-label"><?php echo self::esc(__('Phân hệ:', 'lx-landing')); ?></span>
                        <a href="<?php echo self::esc($orders_url); ?>"><span class="dashicons dashicons-cart"></span><?php echo self::esc(__('Đơn hàng', 'lx-landing')); ?></a>
                        <a href="<?php echo self::esc(admin_url('edit.php?post_type=product')); ?>"><span class="dashicons dashicons-products"></span><?php echo self::esc(__('Sản phẩm', 'lx-landing')); ?></a>
                        <?php if (class_exists('LX_Admin_Customers_Dashboard')) : ?>
                            <a href="<?php echo self::esc(admin_url('admin.php?page=lx-customers')); ?>"><span class="dashicons dashicons-groups"></span><?php echo self::esc(__('Khách hàng', 'lx-landing')); ?></a>
                        <?php endif; ?>
                        <?php if (class_exists('LX_Admin_Staff_Dashboard') && current_user_can('manage_options')) : ?>
                            <a href="<?php echo self::esc(admin_url('admin.php?page=lx-staff')); ?>"><span class="dashicons dashicons-businessperson"></span><?php echo self::esc(__('Nhân viên', 'lx-landing')); ?></a>
                        <?php endif; ?>
                        <?php if (post_type_exists('shop_coupon')) : ?>
                            <a href="<?php echo self::esc(admin_url('edit.php?post_type=shop_coupon')); ?>"><span class="dashicons dashicons-tickets-alt"></span><?php echo self::esc(__('Mã giảm giá', 'lx-landing')); ?></a>
                        <?php endif; ?>
                    </nav>

                    <div class="lx-sd-header-controls">
                        <div class="lx-sd-period-tabs" role="tablist" aria-label="<?php echo self::esc(__('Kỳ thống kê', 'lx-landing')); ?>">
                            <button type="button" class="lx-sd-period-btn" data-period="today"><?php echo self::esc(__('Hôm nay', 'lx-landing')); ?></button>
                            <button type="button" class="lx-sd-period-btn" data-period="7days"><?php echo self::esc(__('7 ngày', 'lx-landing')); ?></button>
                            <button type="button" class="lx-sd-period-btn is-active" data-period="30days"><?php echo self::esc(__('30 ngày', 'lx-landing')); ?></button>
                            <button type="button" class="lx-sd-period-btn" data-period="this_month"><?php echo self::esc(__('Tháng này', 'lx-landing')); ?></button>
                            <button type="button" class="lx-sd-period-btn" data-period="last_month"><?php echo self::esc(__('Tháng trước', 'lx-landing')); ?></button>
                            <button type="button" class="lx-sd-period-btn" data-period="all"><?php echo self::esc(__('Tất cả', 'lx-landing')); ?></button>
                            <button type="button" class="lx-sd-period-btn" data-period="custom"><?php echo self::esc(__('Tùy chọn', 'lx-landing')); ?></button>
                        </div>

                        <div class="lx-sd-custom-range" id="lx-sd-custom-range" style="display:none;">
                            <input type="date" id="lx-sd-date-from" aria-label="<?php echo self::esc(__('Từ ngày', 'lx-landing')); ?>">
                            <span>&rarr;</span>
                            <input type="date" id="lx-sd-date-to" aria-label="<?php echo self::esc(__('Đến ngày', 'lx-landing')); ?>">
                            <button type="button" id="lx-sd-apply-custom" class="lx-sd-btn lx-sd-btn-primary"><?php echo self::esc(__('Áp dụng', 'lx-landing')); ?></button>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Instant Operations Pulse Strip (Ichimoku Ryouzen) -->
            <section class="lx-sd-pulse-bar" aria-label="<?php echo self::esc(__('Chỉ số hiệu suất nhanh', 'lx-landing')); ?>">
                <div class="lx-sd-pulse-item">
                    <span class="lx-sd-pulse-lbl"><?php echo self::esc(__('Giá trị TB / đơn (AOV)', 'lx-landing')); ?></span>
                    <strong class="lx-sd-pulse-val" id="lx-sd-pulse-aov">—</strong>
                </div>
                <div class="lx-sd-pulse-item">
                    <span class="lx-sd-pulse-lbl"><?php echo self::esc(__('Tỉ lệ hoàn thành đơn', 'lx-landing')); ?></span>
                    <strong class="lx-sd-pulse-val is-green" id="lx-sd-pulse-rate">—</strong>
                </div>
                <div class="lx-sd-pulse-item">
                    <span class="lx-sd-pulse-lbl"><?php echo self::esc(__('Tỉ lệ đã thanh toán', 'lx-landing')); ?></span>
                    <strong class="lx-sd-pulse-val is-blue" id="lx-sd-pulse-paid">—</strong>
                </div>
                <div class="lx-sd-pulse-item">
                    <span class="lx-sd-pulse-lbl"><?php echo self::esc(__('Phí vận chuyển & Thuế kỳ', 'lx-landing')); ?></span>
                    <strong class="lx-sd-pulse-val" id="lx-sd-pulse-ship">—</strong>
                </div>
                <div class="lx-sd-pulse-item">
                    <span class="lx-sd-pulse-lbl"><?php echo self::esc(__('Đơn xuất hóa đơn VAT', 'lx-landing')); ?></span>
                    <strong class="lx-sd-pulse-val is-navy" id="lx-sd-pulse-vat">—</strong>
                </div>
            </section>

            <!-- Operational Alerts Strip -->
            <div id="lx-sd-alerts-strip" class="lx-sd-alerts-strip" style="display:none;"></div>

            <div id="lx-sd-body" class="lx-sd-body">
                <!-- Band 1: 6 Color-Coded Core KPI Bento Cards -->
                <section class="lx-sd-kpi-grid" aria-label="<?php echo self::esc(__('Chỉ số tổng quan cửa hàng', 'lx-landing')); ?>">
                    <div class="lx-sd-kpi-card is-accent-navy">
                        <div class="lx-sd-kpi-head">
                            <span class="lx-sd-kpi-title-wrap">
                                <span class="lx-sd-kpi-ico"><span class="dashicons dashicons-chart-line"></span></span>
                                <span class="lx-sd-kpi-label"><?php echo self::esc(__('Doanh thu ước tính', 'lx-landing')); ?></span>
                            </span>
                            <span class="lx-sd-delta" id="lx-sd-rev-delta"></span>
                        </div>
                        <div class="lx-sd-kpi-val" id="lx-sd-kpi-rev">—</div>
                        <div class="lx-sd-kpi-sub" id="lx-sd-kpi-rev-sub">—</div>
                    </div>

                    <a href="<?php echo self::esc($orders_url); ?>" class="lx-sd-kpi-card is-accent-blue">
                        <div class="lx-sd-kpi-head">
                            <span class="lx-sd-kpi-title-wrap">
                                <span class="lx-sd-kpi-ico"><span class="dashicons dashicons-cart"></span></span>
                                <span class="lx-sd-kpi-label"><?php echo self::esc(__('Đơn hàng trong kỳ', 'lx-landing')); ?></span>
                            </span>
                            <span class="lx-sd-delta" id="lx-sd-ord-delta"></span>
                        </div>
                        <div class="lx-sd-kpi-val" id="lx-sd-kpi-orders">—</div>
                        <div class="lx-sd-kpi-sub" id="lx-sd-kpi-orders-sub">—</div>
                    </a>

                    <a href="<?php echo self::esc(admin_url('edit.php?post_type=product')); ?>" class="lx-sd-kpi-card is-accent-green">
                        <div class="lx-sd-kpi-head">
                            <span class="lx-sd-kpi-title-wrap">
                                <span class="lx-sd-kpi-ico"><span class="dashicons dashicons-products"></span></span>
                                <span class="lx-sd-kpi-label"><?php echo self::esc(__('Sản phẩm & Kho', 'lx-landing')); ?></span>
                            </span>
                            <span class="lx-sd-pill" id="lx-sd-stock-pill"></span>
                        </div>
                        <div class="lx-sd-kpi-val" id="lx-sd-kpi-products">—</div>
                        <div class="lx-sd-kpi-sub" id="lx-sd-kpi-products-sub">—</div>
                    </a>

                    <a href="<?php echo self::esc(admin_url('edit.php?post_type=product')); ?>" class="lx-sd-kpi-card is-accent-cyan">
                        <div class="lx-sd-kpi-head">
                            <span class="lx-sd-kpi-title-wrap">
                                <span class="lx-sd-kpi-ico"><span class="dashicons dashicons-visibility"></span></span>
                                <span class="lx-sd-kpi-label"><?php echo self::esc(__('Lượt xem sản phẩm', 'lx-landing')); ?></span>
                            </span>
                            <span class="lx-sd-delta" id="lx-sd-views-delta"></span>
                        </div>
                        <div class="lx-sd-kpi-val" id="lx-sd-kpi-views">—</div>
                        <div class="lx-sd-kpi-sub" id="lx-sd-kpi-views-sub">—</div>
                    </a>

                    <a href="<?php echo self::esc(admin_url('admin.php?page=lx-customers')); ?>" class="lx-sd-kpi-card is-accent-amber">
                        <div class="lx-sd-kpi-head">
                            <span class="lx-sd-kpi-title-wrap">
                                <span class="lx-sd-kpi-ico"><span class="dashicons dashicons-groups"></span></span>
                                <span class="lx-sd-kpi-label"><?php echo self::esc(__('Khách hàng', 'lx-landing')); ?></span>
                            </span>
                            <span class="lx-sd-pill" id="lx-sd-vip-pill"></span>
                        </div>
                        <div class="lx-sd-kpi-val" id="lx-sd-kpi-custs">—</div>
                        <div class="lx-sd-kpi-sub" id="lx-sd-kpi-custs-sub">—</div>
                    </a>

                    <div class="lx-sd-kpi-card is-accent-red">
                        <div class="lx-sd-kpi-head">
                            <span class="lx-sd-kpi-title-wrap">
                                <span class="lx-sd-kpi-ico"><span class="dashicons dashicons-awards"></span></span>
                                <span class="lx-sd-kpi-label" id="lx-sd-kpi-extra-label"><?php echo self::esc(__('Doanh thu tích lũy', 'lx-landing')); ?></span>
                            </span>
                            <span class="lx-sd-pill" id="lx-sd-extra-pill"></span>
                        </div>
                        <div class="lx-sd-kpi-val" id="lx-sd-kpi-extra">—</div>
                        <div class="lx-sd-kpi-sub" id="lx-sd-kpi-extra-sub">—</div>
                    </div>
                </section>

                <!-- Band 2: Revenue Trend Chart (2fr) + Order Status & Channels (1fr) -->
                <section class="lx-sd-grid-2-1">
                    <div class="lx-sd-panel">
                        <div class="lx-sd-panel-head is-head-navy">
                            <div class="lx-sd-panel-title-wrap">
                                <span class="lx-sd-head-bar"></span>
                                <span class="dashicons dashicons-analytics lx-sd-head-ico"></span>
                                <div>
                                    <h2><?php echo self::esc(__('Xu hướng Doanh thu & Đơn hàng', 'lx-landing')); ?></h2>
                                    <span class="lx-sd-panel-sub" id="lx-sd-chart-sub"><?php echo self::esc($initial['periodLabel']); ?></span>
                                </div>
                            </div>
                            <div class="lx-sd-chart-head-right">
                                <div class="lx-sd-chart-stats">
                                    <span class="lx-sd-mini-badge" id="lx-sd-chart-peak"></span>
                                    <span class="lx-sd-mini-badge is-soft" id="lx-sd-chart-avg"></span>
                                </div>
                                <div class="lx-sd-seg">
                                    <button type="button" class="lx-sd-seg-btn is-active" data-chart-metric="revenue"><?php echo self::esc(__('Doanh thu', 'lx-landing')); ?></button>
                                    <button type="button" class="lx-sd-seg-btn" data-chart-metric="orders"><?php echo self::esc(__('Số đơn', 'lx-landing')); ?></button>
                                </div>
                            </div>
                        </div>
                        <div class="lx-sd-panel-body">
                            <div id="lx-sd-svg-chart" class="lx-sd-svg-chart"></div>
                            <div class="lx-sd-chart-foot" id="lx-sd-chart-foot"></div>
                        </div>
                    </div>

                    <div class="lx-sd-panel">
                        <div class="lx-sd-panel-head is-head-blue">
                            <div class="lx-sd-panel-title-wrap">
                                <span class="lx-sd-head-bar"></span>
                                <span class="dashicons dashicons-chart-pie lx-sd-head-ico"></span>
                                <h2><?php echo self::esc(__('Cơ cấu Đơn hàng', 'lx-landing')); ?></h2>
                            </div>
                            <div class="lx-sd-seg">
                                <button type="button" class="lx-sd-seg-btn is-active" data-ord-tab="statuses"><?php echo self::esc(__('Trạng thái', 'lx-landing')); ?></button>
                                <button type="button" class="lx-sd-seg-btn" data-ord-tab="channels"><?php echo self::esc(__('Nguồn đơn', 'lx-landing')); ?></button>
                            </div>
                        </div>
                        <div class="lx-sd-panel-body">
                            <div class="lx-sd-tab-body is-active" data-ord-pane="statuses">
                                <div id="lx-sd-statuses-bar"></div>
                                <div id="lx-sd-statuses-list"></div>
                            </div>
                            <div class="lx-sd-tab-body" data-ord-pane="channels">
                                <div id="lx-sd-channels-bar"></div>
                                <div id="lx-sd-channels-list"></div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Band 3: Products, Categories/Coupons & Payments (3 columns) -->
                <section class="lx-sd-grid-3">
                    <div class="lx-sd-panel">
                        <div class="lx-sd-panel-head is-head-green">
                            <div class="lx-sd-panel-title-wrap">
                                <span class="lx-sd-head-bar"></span>
                                <span class="dashicons dashicons-star-filled lx-sd-head-ico"></span>
                                <h2><?php echo self::esc(__('Sản phẩm & Kho', 'lx-landing')); ?></h2>
                            </div>
                            <div class="lx-sd-seg">
                                <button type="button" class="lx-sd-seg-btn is-active" data-prod-tab="selling"><?php echo self::esc(__('Bán chạy', 'lx-landing')); ?></button>
                                <button type="button" class="lx-sd-seg-btn" data-prod-tab="viewed"><?php echo self::esc(__('Xem nhiều', 'lx-landing')); ?></button>
                                <button type="button" class="lx-sd-seg-btn" data-prod-tab="stock"><?php echo self::esc(__('Tồn kho', 'lx-landing')); ?></button>
                            </div>
                        </div>
                        <div class="lx-sd-panel-body">
                            <div class="lx-sd-tab-body is-active" data-prod-pane="selling" id="lx-sd-prod-selling"></div>
                            <div class="lx-sd-tab-body" data-prod-pane="viewed" id="lx-sd-prod-viewed"></div>
                            <div class="lx-sd-tab-body" data-prod-pane="stock" id="lx-sd-prod-stock"></div>
                        </div>
                    </div>

                    <div class="lx-sd-panel">
                        <div class="lx-sd-panel-head is-head-amber">
                            <div class="lx-sd-panel-title-wrap">
                                <span class="lx-sd-head-bar"></span>
                                <span class="dashicons dashicons-tag lx-sd-head-ico"></span>
                                <h2><?php echo self::esc(__('Danh mục & Mã giảm giá', 'lx-landing')); ?></h2>
                            </div>
                            <span class="lx-sd-panel-pill" id="lx-sd-coupon-total"></span>
                        </div>
                        <div class="lx-sd-panel-body">
                            <div id="lx-sd-categories-list" class="lx-sd-subblock"></div>
                            <div id="lx-sd-coupons-list" class="lx-sd-subblock"></div>
                        </div>
                    </div>

                    <div class="lx-sd-panel">
                        <div class="lx-sd-panel-head is-head-navy">
                            <div class="lx-sd-panel-title-wrap">
                                <span class="lx-sd-head-bar"></span>
                                <span class="dashicons dashicons-shield-alt lx-sd-head-ico"></span>
                                <h2><?php echo self::esc(__('Thanh toán & Gateway', 'lx-landing')); ?></h2>
                            </div>
                            <span class="lx-sd-panel-pill is-green" id="lx-sd-paid-summary"></span>
                        </div>
                        <div class="lx-sd-panel-body">
                            <div id="lx-sd-payments-bar"></div>
                            <div id="lx-sd-payments-list" class="lx-sd-subblock"></div>
                            <div id="lx-sd-gateway-summary" class="lx-sd-subblock"></div>
                        </div>
                    </div>
                </section>

                <!-- Band 4: Top Customers, Recent Orders & Ecosystem Modules (3 columns) -->
                <section class="lx-sd-grid-3">
                    <div class="lx-sd-panel">
                        <div class="lx-sd-panel-head is-head-amber">
                            <div class="lx-sd-panel-title-wrap">
                                <span class="lx-sd-head-bar"></span>
                                <span class="dashicons dashicons-id lx-sd-head-ico"></span>
                                <h2><?php echo self::esc(__('Khách hàng tiêu biểu', 'lx-landing')); ?></h2>
                            </div>
                            <div class="lx-sd-seg">
                                <button type="button" class="lx-sd-seg-btn is-active" data-cust-tab="period"><?php echo self::esc(__('Trong kỳ', 'lx-landing')); ?></button>
                                <button type="button" class="lx-sd-seg-btn" data-cust-tab="lifetime"><?php echo self::esc(__('Tích lũy', 'lx-landing')); ?></button>
                            </div>
                        </div>
                        <div class="lx-sd-panel-body">
                            <div id="lx-sd-cust-segments" class="lx-sd-cust-segments"></div>
                            <div class="lx-sd-tab-body is-active" data-cust-pane="period" id="lx-sd-cust-period"></div>
                            <div class="lx-sd-tab-body" data-cust-pane="lifetime" id="lx-sd-cust-lifetime"></div>
                        </div>
                    </div>

                    <div class="lx-sd-panel">
                        <div class="lx-sd-panel-head is-head-blue">
                            <div class="lx-sd-panel-title-wrap">
                                <span class="lx-sd-head-bar"></span>
                                <span class="dashicons dashicons-list-view lx-sd-head-ico"></span>
                                <h2><?php echo self::esc(__('Đơn hàng mới nhất', 'lx-landing')); ?></h2>
                            </div>
                            <a href="<?php echo self::esc($orders_url); ?>" class="lx-sd-panel-link"><?php echo self::esc(__('Xem tất cả →', 'lx-landing')); ?></a>
                        </div>
                        <div class="lx-sd-panel-body lx-sd-panel-body-flush">
                            <div id="lx-sd-recent-orders"></div>
                        </div>
                    </div>

                    <div class="lx-sd-panel">
                        <div class="lx-sd-panel-head is-head-green">
                            <div class="lx-sd-panel-title-wrap">
                                <span class="lx-sd-head-bar"></span>
                                <span class="dashicons dashicons-admin-plugins lx-sd-head-ico"></span>
                                <h2><?php echo self::esc(__('Vận hành & Mở rộng', 'lx-landing')); ?></h2>
                            </div>
                            <span class="lx-sd-panel-pill"><?php echo self::esc(__('Hệ sinh thái', 'lx-landing')); ?></span>
                        </div>
                        <div class="lx-sd-panel-body">
                            <div id="lx-sd-ecosystem"></div>
                        </div>
                    </div>
                </section>
            </div>

            <div id="lx-sd-toast-wrap" class="lx-sd-toast-wrap" aria-live="polite"></div>
        </div>
        <?php
    }
}

LX_Admin_Store_Dashboard::get_instance();
