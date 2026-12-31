<?php
/**
 * LX Woo Admin Customers Management Dashboard
 *
 * Quản lý khách hàng tách biệt hoàn toàn với danh sách User mặc định của WordPress:
 * - Menu riêng "Khách hàng" nằm ngay dưới "Hỗ trợ Ticket".
 * - Chỉ hiển thị & thao tác trên tài khoản vai trò Khách hàng (customer), không lẫn với
 *   Quản trị viên, Quản lý cửa hàng hay các role hệ thống khác.
 * - Tự động tách khách hàng khỏi màn hình Thành viên mặc định (users.php) để tránh rối.
 * - Bảng dữ liệu hiện đại: tìm kiếm đa trường (tên, SĐT, email, địa chỉ), lọc phân loại,
 *   KPI tổng quan, Drawer xem/sửa chi tiết, lịch sử đơn hàng, ví/ticket/affiliate,
 *   khóa/mở khóa tài khoản, đặt lại mật khẩu, thêm mới và xuất CSV.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Admin_Customers_Dashboard
{
    const MENU_SLUG  = 'lx-customers';
    const NONCE_KEY  = 'lx_customers_dashboard_nonce';
    const META_LOCK  = '_lx_account_locked';
    const META_NOTE  = '_lx_customer_admin_note';

    /**
     * Singleton instance.
     *
     * @var LX_Admin_Customers_Dashboard|null
     */
    private static $instance = null;

    /**
     * Get singleton instance.
     *
     * @return LX_Admin_Customers_Dashboard
     */
    public static function get_instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor: register admin hooks, WP Users separation, login lock check, and AJAX endpoints.
     */
    private function __construct()
    {
        // Chặn đăng nhập đối với tài khoản khách hàng đang bị tạm khóa
        add_filter('authenticate', array($this, 'block_locked_customer_login'), 30, 3);

        if (!is_admin()) {
            return;
        }

        add_action('admin_menu', array($this, 'register_admin_menu'), 61);
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));

        // Tách biệt Khách hàng khỏi màn hình User mặc định của WP (users.php)
        add_action('pre_get_users', array($this, 'exclude_customers_from_default_users_list'));
        add_filter('views_users', array($this, 'adjust_default_users_views'));
        add_action('admin_notices', array($this, 'render_default_users_separation_notice'));

        // AJAX Endpoints
        add_action('wp_ajax_lx_customers_list', array($this, 'ajax_list_customers'));
        add_action('wp_ajax_lx_customers_detail', array($this, 'ajax_customer_detail'));
        add_action('wp_ajax_lx_customers_save', array($this, 'ajax_save_customer'));
        add_action('wp_ajax_lx_customers_toggle_lock', array($this, 'ajax_toggle_lock'));
        add_action('wp_ajax_lx_customers_send_reset', array($this, 'ajax_send_password_reset'));
        add_action('wp_ajax_lx_customers_delete', array($this, 'ajax_delete_customer'));
        add_action('wp_ajax_lx_customers_bulk', array($this, 'ajax_bulk_action'));
        add_action('wp_ajax_lx_customers_export_csv', array($this, 'ajax_export_csv'));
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
     * Roles considered staff/system roles (never mixed into customer list or modified as customers).
     *
     * @return array
     */
    private static function get_protected_roles()
    {
        return array('administrator', 'shop_manager', 'editor', 'author', 'contributor');
    }

    /**
     * Verify a WP_User is strictly a customer (has 'customer' role and no staff/system roles).
     *
     * @param WP_User|int $user User object or ID.
     * @return WP_User|null
     */
    private static function get_pure_customer($user)
    {
        if (is_numeric($user)) {
            $user = get_userdata((int) $user);
        }
        if (!($user instanceof WP_User) || $user->ID <= 0) {
            return null;
        }
        $roles = is_array($user->roles) ? $user->roles : array();
        if (!in_array('customer', $roles, true)) {
            return null;
        }
        foreach (self::get_protected_roles() as $protected) {
            if (in_array($protected, $roles, true)) {
                return null;
            }
        }
        return $user;
    }

    /**
     * Check whether HPOS custom orders table is enabled.
     *
     * @return bool
     */
    private static function is_hpos_enabled()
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
     * Format currency as plain clean string (without HTML tags).
     *
     * @param float $amount Amount.
     * @return string
     */
    private static function format_money_plain($amount)
    {
        if (function_exists('wc_price')) {
            return trim(html_entity_decode(wp_strip_all_tags(wc_price((float) $amount)), ENT_QUOTES, 'UTF-8'));
        }
        return number_format((float) $amount, 0, ',', '.') . 'đ';
    }

    /**
     * Format phone for Zalo link (digits only).
     *
     * @param string $phone Raw phone.
     * @return string
     */
    private static function format_zalo_phone($phone)
    {
        if (function_exists('lx_woo_format_zalo_phone')) {
            return lx_woo_format_zalo_phone($phone);
        }
        $digits = preg_replace('/[^0-9]/', '', (string) $phone);
        if (strpos($digits, '84') === 0 && strlen($digits) >= 11) {
            $digits = '0' . substr($digits, 2);
        }
        return $digits;
    }

    /**
     * Check if Wallet module is active.
     *
     * @return bool
     */
    private static function has_wallet_module()
    {
        return function_exists('lx_is_wallet_enabled') && lx_is_wallet_enabled() && class_exists('LX_Wallet_Core');
    }

    /**
     * Check if Support Tickets module is active.
     *
     * @return bool
     */
    private static function has_tickets_module()
    {
        return function_exists('lx_woo_is_tickets_enabled') && lx_woo_is_tickets_enabled() && class_exists('LX_Support_Tickets');
    }

    /**
     * Check if Affiliate module is active.
     *
     * @return bool
     */
    private static function has_affiliate_module()
    {
        return function_exists('lx_is_affiliate_enabled') && lx_is_affiliate_enabled();
    }

    /**
     * Block login when a customer account is locked by admin.
     *
     * @param WP_User|WP_Error|null $user     Authenticated user or error.
     * @param string                $username Username.
     * @param string                $password Password.
     * @return WP_User|WP_Error|null
     */
    public function block_locked_customer_login($user, $username, $password)
    {
        if ($user instanceof WP_User && self::get_pure_customer($user)) {
            if (get_user_meta($user->ID, self::META_LOCK, true) === 'yes') {
                return new WP_Error(
                    'lx_customer_locked',
                    __('Tài khoản khách hàng của bạn hiện đang tạm khóa. Vui lòng liên hệ quản trị viên để được hỗ trợ.', 'lx-landing')
                );
            }
        }
        return $user;
    }

    /**
     * Register top-level "Khách hàng" menu below "Hỗ trợ Ticket".
     */
    public function register_admin_menu()
    {
        if (!class_exists('WooCommerce') || !current_user_can('manage_woocommerce')) {
            return;
        }

        add_menu_page(
            __('Quản lý khách hàng', 'lx-landing'),
            __('Khách hàng', 'lx-landing'),
            'manage_woocommerce',
            self::MENU_SLUG,
            array($this, 'render_admin_page'),
            'dashicons-groups',
            '55.58'
        );
    }

    /**
     * Exclude 'customer' role from default WP Users screen (users.php) when viewing All users
     * so staff/system roles are never mixed with store customers.
     *
     * @param WP_User_Query $query User query instance.
     */
    public function exclude_customers_from_default_users_list($query)
    {
        global $pagenow;
        if (!is_admin() || $pagenow !== 'users.php') {
            return;
        }

        // Only filter the default WP_Users_List_Table query when no explicit ?role= is selected
        if (!empty($_GET['role'])) {
            return;
        }
        if ($query->get('lx_skip_customer_filter')) {
            return;
        }
        $role_in = $query->get('role__in');
        $role    = $query->get('role');
        if (!empty($role) || !empty($role_in)) {
            return;
        }

        $not_in = $query->get('role__not_in');
        if (!is_array($not_in)) {
            $not_in = $not_in !== '' ? array($not_in) : array();
        }
        foreach (array('customer', 'lx_staff') as $sep_role) {
            if (!in_array($sep_role, $not_in, true)) {
                $not_in[] = $sep_role;
            }
        }
        $query->set('role__not_in', $not_in);
    }

    /**
     * Update role view tabs on users.php: adjust "All" count and link "Customer" & "Staff" directly.
     *
     * @param array $views Role filter links.
     * @return array
     */
    public function adjust_default_users_views($views)
    {
        if (!is_array($views) || !current_user_can('manage_woocommerce')) {
            return $views;
        }

        $counts         = count_users();
        $total_users    = isset($counts['total_users']) ? (int) $counts['total_users'] : 0;
        $avail_roles    = isset($counts['avail_roles']) && is_array($counts['avail_roles']) ? $counts['avail_roles'] : array();
        $customer_cnt   = isset($avail_roles['customer']) ? (int) $avail_roles['customer'] : 0;
        $staff_role_cnt = isset($avail_roles['lx_staff']) ? (int) $avail_roles['lx_staff'] : 0;
        $system_cnt     = max(0, $total_users - $customer_cnt - $staff_role_cnt);

        if (isset($views['all'])) {
            $all_label = sprintf(
                __('Tài khoản hệ thống <span class="count">(%s)</span>', 'lx-landing'),
                number_format_i18n($system_cnt)
            );
            $is_current = empty($_GET['role']);
            $views['all'] = sprintf(
                '<a href="%s"%s>%s</a>',
                esc_url(admin_url('users.php')),
                $is_current ? ' class="current" aria-current="page"' : '',
                $all_label
            );
        }

        if (isset($views['customer'])) {
            $views['customer'] = sprintf(
                '<a href="%s">%s <span class="count">(%s)</span> &#8599;</a>',
                esc_url(admin_url('admin.php?page=' . self::MENU_SLUG)),
                esc_html__('Khách hàng', 'lx-landing'),
                number_format_i18n($customer_cnt)
            );
        }

        if (isset($views['lx_staff']) && current_user_can('manage_options')) {
            $views['lx_staff'] = sprintf(
                '<a href="%s">%s <span class="count">(%s)</span> &#8599;</a>',
                esc_url(admin_url('admin.php?page=lx-staff')),
                esc_html__('Nhân viên', 'lx-landing'),
                number_format_i18n($staff_role_cnt)
            );
        }

        return $views;
    }

    /**
     * Show helpful notice on default WP Users screen linking to Customer & Staff pages.
     */
    public function render_default_users_separation_notice()
    {
        global $pagenow;
        if ($pagenow !== 'users.php' || !current_user_can('manage_woocommerce')) {
            return;
        }
        $customers_url = admin_url('admin.php?page=' . self::MENU_SLUG);
        $staff_url     = admin_url('admin.php?page=lx-staff');
        ?>
        <div class="notice notice-info" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:10px 14px;border-left-color:#0d9488;">
            <p style="margin:0;">
                <strong><?php echo self::esc(__('Tách biệt Khách hàng, Nhân viên & Tài khoản hệ thống:', 'lx-landing')); ?></strong>
                <?php echo self::esc(__('Danh sách bên dưới chỉ hiển thị các tài khoản quản trị/hệ thống của WordPress. Khách hàng (Customer) và Nhân viên (lx_staff) được quản lý riêng biệt.', 'lx-landing')); ?>
            </p>
            <span style="display:inline-flex;gap:8px;flex-wrap:wrap;">
                <a href="<?php echo self::esc($customers_url); ?>" class="button button-primary" style="background:#0d9488;border-color:#0f766e;">
                    <?php echo self::esc(__('Quản lý Khách hàng →', 'lx-landing')); ?>
                </a>
                <?php if (current_user_can('manage_options')) : ?>
                    <a href="<?php echo self::esc($staff_url); ?>" class="button">
                        <?php echo self::esc(__('Quản lý Nhân viên →', 'lx-landing')); ?>
                    </a>
                <?php endif; ?>
            </span>
        </div>
        <?php
    }

    /**
     * Enqueue CSS & JS only on Customers screen.
     *
     * @param string $hook Current admin page hook.
     */
    public function enqueue_assets($hook)
    {
        if (strpos((string) $hook, self::MENU_SLUG) === false || !current_user_can('manage_woocommerce')) {
            return;
        }

        $css_rel = 'assets/css/admin-customers.css';
        $js_rel  = 'assets/js/admin/admin-customers.js';

        if (file_exists(LX_KIT_PRO_PATH . $css_rel)) {
            wp_enqueue_style(
                'lx-admin-customers',
                LX_KIT_PRO_URL . $css_rel,
                array(),
                (string) filemtime(LX_KIT_PRO_PATH . $css_rel)
            );
        }

        if (file_exists(LX_KIT_PRO_PATH . $js_rel)) {
            wp_enqueue_script(
                'lx-admin-customers',
                LX_KIT_PRO_URL . $js_rel,
                array('jquery'),
                (string) filemtime(LX_KIT_PRO_PATH . $js_rel),
                true
            );

            $provinces = array();
            if (function_exists('lx_kit_vn_get_provinces_data')) {
                $pdata     = lx_kit_vn_get_provinces_data();
                $provinces = isset($pdata['options']) && is_array($pdata['options']) ? array_values(array_filter(array_keys($pdata['options']))) : array();
            }

            $staff_list = class_exists('LX_Admin_Staff_Dashboard') ? LX_Admin_Staff_Dashboard::get_staff_options(false) : array();

            wp_localize_script('lx-admin-customers', 'lxCustomersConfig', array(
                'ajaxUrl'      => admin_url('admin-ajax.php'),
                'nonce'        => wp_create_nonce(self::NONCE_KEY),
                'hasWallet'    => self::has_wallet_module(),
                'hasTickets'   => self::has_tickets_module(),
                'hasAffiliate' => self::has_affiliate_module(),
                'staffList'    => $staff_list,
                'canAssign'    => current_user_can('manage_woocommerce'),
                'ordersBase'   => self::is_hpos_enabled() ? admin_url('admin.php?page=wc-orders') : admin_url('edit.php?post_type=shop_order'),
                'ticketsUrl'   => admin_url('admin.php?page=lx-support-tickets'),
                'walletUrl'    => admin_url('admin.php?page=lx-wallet-stats&tab=users'),
                'provinces'    => $provinces,
                'exportBase'   => add_query_arg(array(
                    'action'   => 'lx_customers_export_csv',
                    'security' => wp_create_nonce(self::NONCE_KEY),
                ), admin_url('admin-ajax.php')),
                'i18n'         => array(
                    'loading'         => __('Đang tải danh sách khách hàng...', 'lx-landing'),
                    'empty'           => __('Chưa tìm thấy khách hàng nào phù hợp với bộ lọc.', 'lx-landing'),
                    'errorGeneric'    => __('Có lỗi xảy ra, vui lòng thử lại.', 'lx-landing'),
                    'copied'          => __('Đã sao chép vào bộ nhớ tạm.', 'lx-landing'),
                    'saved'           => __('Đã lưu thông tin khách hàng.', 'lx-landing'),
                    'created'         => __('Đã tạo tài khoản khách hàng mới.', 'lx-landing'),
                    'lockedMsg'       => __('Đã tạm khóa tài khoản khách hàng.', 'lx-landing'),
                    'unlockedMsg'     => __('Đã mở khóa tài khoản khách hàng.', 'lx-landing'),
                    'resetSent'       => __('Đã gửi email đặt lại mật khẩu cho khách hàng.', 'lx-landing'),
                    'deleted'         => __('Đã xóa tài khoản khách hàng.', 'lx-landing'),
                    'confirmDelete'   => __('Bạn có chắc chắn muốn xóa khách hàng này? Các đơn hàng cũ vẫn được giữ nguyên để đảm bảo dữ liệu kế toán.', 'lx-landing'),
                    'confirmBulkDel'  => __('Bạn có chắc chắn muốn xóa các khách hàng đã chọn? Đơn hàng cũ vẫn được giữ nguyên.', 'lx-landing'),
                    'confirmReset'    => __('Gửi email đặt lại mật khẩu tới khách hàng này?', 'lx-landing'),
                    'selectRowsFirst' => __('Vui lòng chọn ít nhất một khách hàng trước khi thao tác.', 'lx-landing'),
                    'requiredFields'  => __('Vui lòng nhập đầy đủ Họ tên hoặc Email hợp lệ.', 'lx-landing'),
                ),
            ));
        }
    }

    /**
     * Guard admin AJAX requests.
     */
    private function guard_ajax()
    {
        check_ajax_referer(self::NONCE_KEY, 'security');
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => __('Bạn không có quyền truy cập.', 'lx-landing')), 403);
        }
    }

    /**
     * Build parameterized SQL condition restricting cap_alias to pure 'customer' role.
     *
     * @param string $alias Table alias for wp_usermeta capabilities row.
     * @return array{sql: string, params: array}
     */
    private static function build_pure_customer_cap_sql($alias = 'cap')
    {
        global $wpdb;
        $cap_key = $wpdb->prefix . 'capabilities';
        $clauses = array("{$alias}.meta_key = %s", "{$alias}.meta_value LIKE %s");
        $params  = array($cap_key, '%"' . $wpdb->esc_like('customer') . '"%');

        foreach (self::get_protected_roles() as $protected) {
            $clauses[] = "{$alias}.meta_value NOT LIKE %s";
            $params[]  = '%"' . $wpdb->esc_like($protected) . '"%';
        }

        return array(
            'sql'    => implode(' AND ', $clauses),
            'params' => $params,
        );
    }

    /**
     * Build SQL WHERE clause & joins for querying pure 'customer' accounts.
     * Excludes any staff/system roles so customer list never mixes with admins/managers.
     *
     * @param string $search  Search term (name, email, phone, address, username, ID).
     * @param string $source  all|website|zalo|google.
     * @param string $segment all|vip|repeat|new_buyer|no_orders|locked|new_month.
     * @return array{join: string, where: string, params: array}
     */
    private function build_customer_filter_sql($search, $source, $segment, $staff_filter = 'all')
    {
        global $wpdb;
        $cap_sql = self::build_pure_customer_cap_sql('cap');

        $joins = array(
            "INNER JOIN {$wpdb->usermeta} cap ON cap.user_id = u.ID",
            "LEFT JOIN {$wpdb->usermeta} m_phone ON m_phone.user_id = u.ID AND m_phone.meta_key = 'billing_phone'",
            "LEFT JOIN {$wpdb->usermeta} m_fn ON m_fn.user_id = u.ID AND m_fn.meta_key = 'billing_first_name'",
            "LEFT JOIN {$wpdb->usermeta} m_ln ON m_ln.user_id = u.ID AND m_ln.meta_key = 'billing_last_name'",
            "LEFT JOIN {$wpdb->usermeta} m_addr ON m_addr.user_id = u.ID AND m_addr.meta_key = 'billing_address_1'",
            "LEFT JOIN {$wpdb->usermeta} m_city ON m_city.user_id = u.ID AND m_city.meta_key = 'billing_city'",
            "LEFT JOIN {$wpdb->usermeta} m_state ON m_state.user_id = u.ID AND m_state.meta_key = 'billing_state'",
            "LEFT JOIN {$wpdb->usermeta} m_src ON m_src.user_id = u.ID AND m_src.meta_key = 'sign_in_with'",
            "LEFT JOIN {$wpdb->usermeta} m_lock ON m_lock.user_id = u.ID AND m_lock.meta_key = %s",
            "LEFT JOIN {$wpdb->usermeta} m_staff ON m_staff.user_id = u.ID AND m_staff.meta_key = '_lx_assigned_staff_id'",
        );

        $wheres = array($cap_sql['sql']);
        $params = array_merge(array(self::META_LOCK), $cap_sql['params']);

        if ($search !== '') {
            $like    = '%' . $wpdb->esc_like($search) . '%';
            $id_cond = '';
            if (preg_match('/^#?(\d+)$/', $search, $m)) {
                $id_cond  = ' OR u.ID = %d';
                $id_param = (int) $m[1];
            }
            $wheres[] = "(
                u.user_login LIKE %s
                OR u.user_email LIKE %s
                OR u.display_name LIKE %s
                OR m_phone.meta_value LIKE %s
                OR CONCAT_WS(' ', NULLIF(TRIM(m_fn.meta_value), ''), NULLIF(TRIM(m_ln.meta_value), '')) LIKE %s
                OR m_addr.meta_value LIKE %s
                OR m_city.meta_value LIKE %s
                OR m_state.meta_value LIKE %s
                {$id_cond}
            )";
            array_push($params, $like, $like, $like, $like, $like, $like, $like, $like);
            if ($id_cond !== '') {
                $params[] = $id_param;
            }
        }

        if ($source === 'zalo') {
            $wheres[] = "m_src.meta_value = 'zalo'";
        } elseif ($source === 'google') {
            $wheres[] = "m_src.meta_value = 'google'";
        } elseif ($source === 'website') {
            $wheres[] = "(m_src.meta_value IS NULL OR m_src.meta_value NOT IN ('zalo', 'google'))";
        }

        if ($segment === 'locked') {
            $wheres[] = "m_lock.meta_value = 'yes'";
        } elseif ($segment === 'new_month') {
            $tz          = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
            $month_start = (new DateTimeImmutable('first day of this month 00:00:00', $tz))
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d H:i:s');
            $wheres[]    = 'u.user_registered >= %s';
            $params[]    = $month_start;
        }

        if ($staff_filter === 'unassigned') {
            $wheres[] = "(m_staff.meta_value IS NULL OR m_staff.meta_value = '' OR m_staff.meta_value = '0')";
        } elseif (is_numeric($staff_filter) && (int) $staff_filter > 0) {
            $wheres[] = 'CAST(m_staff.meta_value AS UNSIGNED) = %d';
            $params[] = (int) $staff_filter;
        }

        return array(
            'join'   => implode("\n", $joins),
            'where'  => implode(' AND ', $wheres),
            'params' => $params,
        );
    }

    /**
     * Batch-fetch order stats (order_count, total_spent, last_order_id, last_order_date) for a list of customer IDs.
     * Excludes wallet deposit/withdrawal orders so purchase metrics reflect real purchases.
     *
     * @param array $user_ids Customer user IDs.
     * @return array<int, array>
     */
    private function get_batch_order_stats(array $user_ids)
    {
        $user_ids = array_values(array_filter(array_map('absint', $user_ids)));
        if (empty($user_ids)) {
            return array();
        }

        global $wpdb;
        $stats = array();
        foreach ($user_ids as $uid) {
            $stats[$uid] = array(
                'orders_count'    => 0,
                'total_spent'     => 0.0,
                'last_order_id'   => 0,
                'last_order_date' => '',
            );
        }

        $placeholders  = implode(',', array_fill(0, count($user_ids), '%d'));
        $spent_statuses = array('wc-processing', 'wc-delivering', 'wc-completed', 'wc-grab-shipping', 'wc-grab-delivered');
        $spent_in       = "'" . implode("','", array_map('esc_sql', $spent_statuses)) . "'";

        if (self::is_hpos_enabled()) {
            $orders_table = $wpdb->prefix . 'wc_orders';
            $meta_table   = $wpdb->prefix . 'wc_orders_meta';

            $sql = "SELECT
                        o.customer_id AS uid,
                        COUNT(DISTINCT o.id) AS orders_count,
                        COALESCE(SUM(CASE WHEN o.status IN ({$spent_in}) THEN o.total_amount ELSE 0 END), 0) AS total_spent,
                        MAX(o.id) AS last_order_id,
                        MAX(o.date_created_gmt) AS last_order_date
                    FROM {$orders_table} o
                    WHERE o.type = 'shop_order'
                      AND o.status NOT IN ('trash', 'auto-draft', 'wc-checkout-draft')
                      AND o.customer_id IN ({$placeholders})
                      AND NOT EXISTS (
                          SELECT 1 FROM {$meta_table} wm
                          WHERE wm.order_id = o.id
                            AND wm.meta_key IN ('_is_wallet_deposit', '_is_wallet_withdrawal')
                            AND wm.meta_value = 'yes'
                      )
                    GROUP BY o.customer_id";
            $rows = $wpdb->get_results($wpdb->prepare($sql, $user_ids));
        } else {
            $sql = "SELECT
                        CAST(pm_cust.meta_value AS UNSIGNED) AS uid,
                        COUNT(DISTINCT p.ID) AS orders_count,
                        COALESCE(SUM(CASE WHEN p.post_status IN ({$spent_in}) THEN CAST(COALESCE(pm_tot.meta_value, 0) AS DECIMAL(18,2)) ELSE 0 END), 0) AS total_spent,
                        MAX(p.ID) AS last_order_id,
                        MAX(p.post_date_gmt) AS last_order_date
                    FROM {$wpdb->posts} p
                    INNER JOIN {$wpdb->postmeta} pm_cust ON pm_cust.post_id = p.ID AND pm_cust.meta_key = '_customer_user'
                    LEFT JOIN {$wpdb->postmeta} pm_tot ON pm_tot.post_id = p.ID AND pm_tot.meta_key = '_order_total'
                    WHERE p.post_type = 'shop_order'
                      AND p.post_status NOT IN ('trash', 'auto-draft', 'wc-checkout-draft')
                      AND CAST(pm_cust.meta_value AS UNSIGNED) IN ({$placeholders})
                      AND NOT EXISTS (
                          SELECT 1 FROM {$wpdb->postmeta} pm_w
                          WHERE pm_w.post_id = p.ID
                            AND pm_w.meta_key IN ('_is_wallet_deposit', '_is_wallet_withdrawal')
                            AND pm_w.meta_value = 'yes'
                      )
                    GROUP BY uid";
            $rows = $wpdb->get_results($wpdb->prepare($sql, $user_ids));
        }

        if (is_array($rows)) {
            foreach ($rows as $row) {
                $uid = (int) $row->uid;
                if (isset($stats[$uid])) {
                    $stats[$uid] = array(
                        'orders_count'    => (int) $row->orders_count,
                        'total_spent'     => (float) $row->total_spent,
                        'last_order_id'   => (int) $row->last_order_id,
                        'last_order_date' => (string) $row->last_order_date,
                    );
                }
            }
        }

        return $stats;
    }

    /**
     * Batch-fetch Support Ticket stats per customer ID if tickets table exists.
     *
     * @param array $user_ids Customer user IDs.
     * @return array<int, array>
     */
    private function get_batch_ticket_stats(array $user_ids)
    {
        if (!self::has_tickets_module() || empty($user_ids)) {
            return array();
        }
        global $wpdb;
        $table = $wpdb->prefix . LX_Support_Tickets::TABLE_TICKETS;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return array();
        }

        $placeholders = implode(',', array_fill(0, count($user_ids), '%d'));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT user_id, COUNT(*) AS total_tickets, SUM(CASE WHEN status <> 'closed' THEN 1 ELSE 0 END) AS open_tickets, SUM(unread_admin) AS unread_tickets
             FROM {$table}
             WHERE user_id IN ({$placeholders})
             GROUP BY user_id",
            $user_ids
        ));

        $map = array();
        if (is_array($rows)) {
            foreach ($rows as $r) {
                $map[(int) $r->user_id] = array(
                    'total'  => (int) $r->total_tickets,
                    'open'   => (int) $r->open_tickets,
                    'unread' => (int) $r->unread_tickets,
                );
            }
        }
        return $map;
    }

    /**
     * Get global KPI summary for all pure customers.
     *
     * @return array
     */
    private function get_kpi_summary()
    {
        global $wpdb;
        $cap_sql    = self::build_pure_customer_cap_sql('cap');
        $base_where = $cap_sql['sql'];
        $cap_params = $cap_sql['params'];

        $total_customers = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT u.ID) FROM {$wpdb->users} u INNER JOIN {$wpdb->usermeta} cap ON cap.user_id = u.ID WHERE {$base_where}",
            $cap_params
        ));

        $tz          = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
        $month_start = (new DateTimeImmutable('first day of this month 00:00:00', $tz))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');

        $new_this_month = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT u.ID) FROM {$wpdb->users} u INNER JOIN {$wpdb->usermeta} cap ON cap.user_id = u.ID WHERE {$base_where} AND u.user_registered >= %s",
            array_merge($cap_params, array($month_start))
        ));

        $locked_count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT u.ID) FROM {$wpdb->users} u INNER JOIN {$wpdb->usermeta} cap ON cap.user_id = u.ID INNER JOIN {$wpdb->usermeta} lk ON lk.user_id = u.ID AND lk.meta_key = %s AND lk.meta_value = 'yes' WHERE {$base_where}",
            array_merge(array(self::META_LOCK), $cap_params)
        ));

        // Aggregate buyers & total spent across pure customers
        $spent_statuses = array('wc-processing', 'wc-delivering', 'wc-completed', 'wc-grab-shipping', 'wc-grab-delivered');
        $spent_in       = "'" . implode("','", array_map('esc_sql', $spent_statuses)) . "'";
        $buyers_count   = 0;
        $repeat_count   = 0;
        $total_revenue  = 0.0;

        if (self::is_hpos_enabled()) {
            $orders_table = $wpdb->prefix . 'wc_orders';
            $meta_table   = $wpdb->prefix . 'wc_orders_meta';
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $orders_table)) === $orders_table) {
                $row = $wpdb->get_row($wpdb->prepare(
                    "SELECT
                        COUNT(*) AS buyers_count,
                        SUM(CASE WHEN t.cnt >= 2 THEN 1 ELSE 0 END) AS repeat_count,
                        COALESCE(SUM(t.spent), 0) AS total_revenue
                     FROM (
                        SELECT o.customer_id,
                               COUNT(DISTINCT o.id) AS cnt,
                               COALESCE(SUM(CASE WHEN o.status IN ({$spent_in}) THEN o.total_amount ELSE 0 END), 0) AS spent
                        FROM {$orders_table} o
                        INNER JOIN {$wpdb->usermeta} cap ON cap.user_id = o.customer_id
                        WHERE {$base_where}
                          AND o.type = 'shop_order'
                          AND o.status NOT IN ('trash', 'auto-draft', 'wc-checkout-draft')
                          AND NOT EXISTS (
                              SELECT 1 FROM {$meta_table} wm
                              WHERE wm.order_id = o.id
                                AND wm.meta_key IN ('_is_wallet_deposit', '_is_wallet_withdrawal')
                                AND wm.meta_value = 'yes'
                          )
                        GROUP BY o.customer_id
                     ) t",
                    $cap_params
                ));
                if ($row) {
                    $buyers_count  = (int) $row->buyers_count;
                    $repeat_count  = (int) $row->repeat_count;
                    $total_revenue = (float) $row->total_revenue;
                }
            }
        } else {
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT
                    COUNT(*) AS buyers_count,
                    SUM(CASE WHEN t.cnt >= 2 THEN 1 ELSE 0 END) AS repeat_count,
                    COALESCE(SUM(t.spent), 0) AS total_revenue
                 FROM (
                    SELECT CAST(pm_cust.meta_value AS UNSIGNED) AS cid,
                           COUNT(DISTINCT p.ID) AS cnt,
                           COALESCE(SUM(CASE WHEN p.post_status IN ({$spent_in}) THEN CAST(COALESCE(pm_tot.meta_value, 0) AS DECIMAL(18,2)) ELSE 0 END), 0) AS spent
                    FROM {$wpdb->posts} p
                    INNER JOIN {$wpdb->postmeta} pm_cust ON pm_cust.post_id = p.ID AND pm_cust.meta_key = '_customer_user'
                    LEFT JOIN {$wpdb->postmeta} pm_tot ON pm_tot.post_id = p.ID AND pm_tot.meta_key = '_order_total'
                    INNER JOIN {$wpdb->usermeta} cap ON cap.user_id = CAST(pm_cust.meta_value AS UNSIGNED)
                    WHERE {$base_where}
                      AND p.post_type = 'shop_order'
                      AND p.post_status NOT IN ('trash', 'auto-draft', 'wc-checkout-draft')
                      AND NOT EXISTS (
                          SELECT 1 FROM {$wpdb->postmeta} pm_w
                          WHERE pm_w.post_id = p.ID
                            AND pm_w.meta_key IN ('_is_wallet_deposit', '_is_wallet_withdrawal')
                            AND pm_w.meta_value = 'yes'
                      )
                    GROUP BY cid
                 ) t",
                $cap_params
            ));
            if ($row) {
                $buyers_count  = (int) $row->buyers_count;
                $repeat_count  = (int) $row->repeat_count;
                $total_revenue = (float) $row->total_revenue;
            }
        }

        $total_wallet = 0.0;
        if (self::has_wallet_module()) {
            $total_wallet = (float) $wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(CAST(wm.meta_value AS DECIMAL(18,2))), 0)
                 FROM {$wpdb->usermeta} wm
                 INNER JOIN {$wpdb->usermeta} cap ON cap.user_id = wm.user_id
                 WHERE wm.meta_key = '_lx_wallet_balance' AND {$base_where}",
                $cap_params
            ));
        }

        return array(
            'totalCustomers'  => $total_customers,
            'newThisMonth'    => $new_this_month,
            'buyersCount'     => $buyers_count,
            'repeatCount'     => $repeat_count,
            'lockedCount'     => $locked_count,
            'totalRevenue'    => $total_revenue,
            'totalRevenueFmt' => self::format_money_plain($total_revenue),
            'totalWallet'     => $total_wallet,
            'totalWalletFmt'  => self::format_money_plain($total_wallet),
        );
    }

    /**
     * Query paginated & filtered customer rows with order/wallet/ticket/affiliate enrichment.
     *
     * @param array $args Filter & pagination arguments.
     * @return array
     */
    private function query_customers(array $args)
    {
        global $wpdb;

        $search       = isset($args['search']) ? trim(sanitize_text_field((string) $args['search'])) : '';
        $source       = isset($args['source']) ? sanitize_key((string) $args['source']) : 'all';
        $segment      = isset($args['segment']) ? sanitize_key((string) $args['segment']) : 'all';
        $staff_filter = isset($args['staff_id']) ? sanitize_text_field((string) $args['staff_id']) : 'all';
        $sort         = isset($args['sort']) ? sanitize_key((string) $args['sort']) : 'newest';
        $paged        = isset($args['paged']) ? max(1, (int) $args['paged']) : 1;
        $per_page     = isset($args['per_page']) ? max(1, min(100, (int) $args['per_page'])) : 20;

        $sql_parts = $this->build_customer_filter_sql($search, $source, $segment, $staff_filter);

        // If sorting by order metrics or filtering by purchase segment (vip, repeat, new_buyer, no_orders),
        // fetch matching IDs and join/filter with order stats cleanly.
        $needs_order_stats_first = in_array($segment, array('vip', 'repeat', 'new_buyer', 'no_orders'), true)
            || in_array($sort, array('spent_desc', 'orders_desc', 'last_order_desc'), true);

        $order_by_sql = 'u.ID DESC';
        if ($sort === 'name_asc') {
            $order_by_sql = "COALESCE(NULLIF(TRIM(CONCAT_WS(' ', NULLIF(TRIM(m_fn.meta_value), ''), NULLIF(TRIM(m_ln.meta_value), ''))), ''), NULLIF(TRIM(u.display_name), ''), u.user_login) ASC, u.ID DESC";
        }

        if ($needs_order_stats_first) {
            $id_sql = "SELECT DISTINCT u.ID, u.user_registered, u.display_name, u.user_login
                       FROM {$wpdb->users} u
                       {$sql_parts['join']}
                       WHERE {$sql_parts['where']}
                       ORDER BY u.ID DESC";
            $all_rows = !empty($sql_parts['params'])
                ? $wpdb->get_results($wpdb->prepare($id_sql, $sql_parts['params']))
                : $wpdb->get_results($id_sql);

            $all_ids = array_map(function ($r) {
                return (int) $r->ID;
            }, is_array($all_rows) ? $all_rows : array());

            $all_order_stats = array();
            // Chunk in batches of 500 for safe SQL IN clause
            foreach (array_chunk($all_ids, 500) as $chunk) {
                $all_order_stats += $this->get_batch_order_stats($chunk);
            }

            // Filter by purchase segment
            $filtered_ids = array();
            foreach ($all_ids as $uid) {
                $st = isset($all_order_stats[$uid]) ? $all_order_stats[$uid] : array('orders_count' => 0, 'total_spent' => 0.0, 'last_order_id' => 0, 'last_order_date' => '');
                if ($segment === 'vip' && !($st['total_spent'] >= 5000000 || $st['orders_count'] >= 3)) {
                    continue;
                } elseif ($segment === 'repeat' && $st['orders_count'] < 2) {
                    continue;
                } elseif ($segment === 'new_buyer' && $st['orders_count'] !== 1) {
                    continue;
                } elseif ($segment === 'no_orders' && $st['orders_count'] > 0) {
                    continue;
                }
                $filtered_ids[] = $uid;
            }

            // Sort by requested order metric
            if ($sort === 'spent_desc') {
                usort($filtered_ids, function ($a, $b) use ($all_order_stats) {
                    $cmp = ($all_order_stats[$b]['total_spent'] ?? 0) <=> ($all_order_stats[$a]['total_spent'] ?? 0);
                    return $cmp !== 0 ? $cmp : ($b <=> $a);
                });
            } elseif ($sort === 'orders_desc') {
                usort($filtered_ids, function ($a, $b) use ($all_order_stats) {
                    $cmp = ($all_order_stats[$b]['orders_count'] ?? 0) <=> ($all_order_stats[$a]['orders_count'] ?? 0);
                    return $cmp !== 0 ? $cmp : ($b <=> $a);
                });
            } elseif ($sort === 'last_order_desc') {
                usort($filtered_ids, function ($a, $b) use ($all_order_stats) {
                    $da = (string) ($all_order_stats[$a]['last_order_date'] ?? '');
                    $db = (string) ($all_order_stats[$b]['last_order_date'] ?? '');
                    $cmp = strcmp($db, $da);
                    return $cmp !== 0 ? $cmp : ($b <=> $a);
                });
            }

            $total_items = count($filtered_ids);
            $total_pages = max(1, (int) ceil($total_items / $per_page));
            $paged       = min($paged, $total_pages);
            $offset      = ($paged - 1) * $per_page;
            $page_ids    = array_slice($filtered_ids, $offset, $per_page);
            $order_stats = array_intersect_key($all_order_stats, array_flip($page_ids));
        } else {
            $count_sql = "SELECT COUNT(DISTINCT u.ID)
                          FROM {$wpdb->users} u
                          {$sql_parts['join']}
                          WHERE {$sql_parts['where']}";
            $total_items = (int) (!empty($sql_parts['params'])
                ? $wpdb->get_var($wpdb->prepare($count_sql, $sql_parts['params']))
                : $wpdb->get_var($count_sql));

            $total_pages = max(1, (int) ceil($total_items / $per_page));
            $paged       = min($paged, $total_pages);
            $offset      = ($paged - 1) * $per_page;

            $list_sql = "SELECT DISTINCT u.ID
                         FROM {$wpdb->users} u
                         {$sql_parts['join']}
                         WHERE {$sql_parts['where']}
                         ORDER BY {$order_by_sql}
                         LIMIT %d OFFSET %d";
            $list_params = array_merge($sql_parts['params'], array($per_page, $offset));
            $page_ids    = array_map('intval', $wpdb->get_col($wpdb->prepare($list_sql, $list_params)));
            $order_stats = $this->get_batch_order_stats($page_ids);
        }

        $ticket_stats = $this->get_batch_ticket_stats($page_ids);
        $has_wallet   = self::has_wallet_module();
        $has_tickets  = self::has_tickets_module();
        $has_aff      = self::has_affiliate_module();
        $tz           = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
        $orders_base  = self::is_hpos_enabled() ? admin_url('admin.php?page=wc-orders') : admin_url('edit.php?post_type=shop_order');

        $items = array();
        foreach ($page_ids as $uid) {
            $user = get_userdata($uid);
            if (!$user) {
                continue;
            }

            $meta        = get_user_meta($uid);
            $first_name  = isset($meta['billing_first_name'][0]) ? trim((string) $meta['billing_first_name'][0]) : '';
            $last_name   = isset($meta['billing_last_name'][0]) ? trim((string) $meta['billing_last_name'][0]) : '';
            $full_name   = trim($first_name . ' ' . $last_name);
            if ($full_name === '') {
                $wp_fn     = isset($meta['first_name'][0]) ? trim((string) $meta['first_name'][0]) : '';
                $wp_ln     = isset($meta['last_name'][0]) ? trim((string) $meta['last_name'][0]) : '';
                $full_name = trim($wp_fn . ' ' . $wp_ln);
            }
            if ($full_name === '') {
                $full_name = trim((string) $user->display_name);
            }
            if ($full_name === '') {
                $full_name = (string) $user->user_login;
            }

            $phone      = isset($meta['billing_phone'][0]) ? trim((string) $meta['billing_phone'][0]) : '';
            $zalo_phone = self::format_zalo_phone($phone);
            $address_1  = isset($meta['billing_address_1'][0]) ? trim((string) $meta['billing_address_1'][0]) : '';
            $city       = isset($meta['billing_city'][0]) ? trim((string) $meta['billing_city'][0]) : '';
            $state      = isset($meta['billing_state'][0]) ? trim((string) $meta['billing_state'][0]) : '';
            $addr_parts = array_filter(array($address_1, $city, $state));
            $address    = implode(', ', $addr_parts);

            $sign_in_with = isset($meta['sign_in_with'][0]) ? strtolower(trim((string) $meta['sign_in_with'][0])) : '';
            $source_label = __('Website', 'lx-landing');
            $source_key   = 'website';
            if ($sign_in_with === 'zalo') {
                $source_label = 'Zalo';
                $source_key   = 'zalo';
            } elseif ($sign_in_with === 'google') {
                $source_label = 'Google';
                $source_key   = 'google';
            }

            $is_locked  = (isset($meta[self::META_LOCK][0]) && $meta[self::META_LOCK][0] === 'yes');
            $admin_note = isset($meta[self::META_NOTE][0]) ? trim((string) $meta[self::META_NOTE][0]) : '';

            $ost          = isset($order_stats[$uid]) ? $order_stats[$uid] : array('orders_count' => 0, 'total_spent' => 0.0, 'last_order_id' => 0, 'last_order_date' => '');
            $orders_count = (int) $ost['orders_count'];
            $total_spent  = (float) $ost['total_spent'];

            $tier_key   = 'no_orders';
            $tier_label = __('Chưa mua', 'lx-landing');
            if ($total_spent >= 5000000 || $orders_count >= 3) {
                $tier_key   = 'vip';
                $tier_label = __('Khách VIP', 'lx-landing');
            } elseif ($orders_count >= 2) {
                $tier_key   = 'repeat';
                $tier_label = __('Khách quen', 'lx-landing');
            } elseif ($orders_count === 1) {
                $tier_key   = 'new';
                $tier_label = __('Khách mới', 'lx-landing');
            }

            $reg_dt     = date_create_immutable_from_format('Y-m-d H:i:s', (string) $user->user_registered, new DateTimeZone('UTC'));
            $reg_date   = $reg_dt ? $reg_dt->setTimezone($tz)->format('d/m/Y') : '';
            $reg_time   = $reg_dt ? $reg_dt->setTimezone($tz)->format('H:i') : '';
            $reg_rel    = '';
            if ($reg_dt) {
                $diff = max(0, time() - $reg_dt->getTimestamp());
                if ($diff < 3600) {
                    $reg_rel = max(1, (int) floor($diff / 60)) . ' phút trước';
                } elseif ($diff < 86400) {
                    $reg_rel = (int) floor($diff / 3600) . ' giờ trước';
                } elseif ($diff < 86400 * 30) {
                    $reg_rel = (int) floor($diff / 86400) . ' ngày trước';
                }
            }

            $last_order_date_fmt = '';
            if (!empty($ost['last_order_date']) && $ost['last_order_date'] !== '0000-00-00 00:00:00') {
                $ldt = date_create_immutable_from_format('Y-m-d H:i:s', (string) $ost['last_order_date'], new DateTimeZone('UTC'));
                if ($ldt) {
                    $last_order_date_fmt = $ldt->setTimezone($tz)->format('d/m/Y');
                }
            }

            $wallet_balance = $has_wallet ? (float) get_user_meta($uid, '_lx_wallet_balance', true) : 0.0;
            $tk_info        = ($has_tickets && isset($ticket_stats[$uid])) ? $ticket_stats[$uid] : array('total' => 0, 'open' => 0, 'unread' => 0);
            $aff_code       = $has_aff ? (string) get_user_meta($uid, '_lx_aff_code', true) : '';
            $aff_balance    = $has_aff ? (float) get_user_meta($uid, '_lx_aff_balance', true) : 0.0;

            $orders_url = self::is_hpos_enabled()
                ? add_query_arg(array('lx_customer_key' => 'u:' . $uid), $orders_base)
                : add_query_arg(array('_customer_user' => $uid), $orders_base);

            $assigned_staff_id   = isset($meta['_lx_assigned_staff_id'][0]) ? absint($meta['_lx_assigned_staff_id'][0]) : 0;
            $assigned_staff_name = '';
            if ($assigned_staff_id > 0) {
                $assigned_staff_name = class_exists('LX_Admin_Staff_Dashboard')
                    ? LX_Admin_Staff_Dashboard::resolve_user_display_name($assigned_staff_id)
                    : '';
                if ($assigned_staff_name === '') {
                    $assigned_staff_id = 0;
                }
            }

            $items[] = array(
                'id'               => $uid,
                'avatar'           => get_avatar_url($uid, array('size' => 72)),
                'fullName'         => $full_name,
                'username'         => (string) $user->user_login,
                'email'            => (string) $user->user_email,
                'phone'            => $phone,
                'zaloPhone'        => $zalo_phone,
                'address'          => $address,
                'sourceKey'        => $source_key,
                'sourceLabel'      => $source_label,
                'isLocked'         => $is_locked,
                'tierKey'          => $tier_key,
                'tierLabel'        => $tier_label,
                'ordersCount'      => $orders_count,
                'totalSpent'       => $total_spent,
                'totalSpentFmt'    => self::format_money_plain($total_spent),
                'lastOrderId'      => (int) $ost['last_order_id'],
                'lastOrderDate'    => $last_order_date_fmt,
                'ordersUrl'        => $orders_url,
                'assignedStaffId'  => $assigned_staff_id,
                'assignedStaffName'=> $assigned_staff_name,
                'walletBalance'    => $wallet_balance,
                'walletBalanceFmt' => self::format_money_plain($wallet_balance),
                'ticketsTotal'     => (int) $tk_info['total'],
                'ticketsOpen'      => (int) $tk_info['open'],
                'ticketsUnread'    => (int) $tk_info['unread'],
                'affCode'          => $aff_code,
                'affBalanceFmt'    => self::format_money_plain($aff_balance),
                'hasAdminNote'     => ($admin_note !== ''),
                'adminNoteSnippet' => $admin_note !== '' ? mb_substr($admin_note, 0, 50, 'UTF-8') : '',
                'regDate'          => $reg_date,
                'regTime'          => $reg_time,
                'regRel'           => $reg_rel,
            );
        }

        return array(
            'items'      => $items,
            'total'      => $total_items,
            'paged'      => $paged,
            'perPage'    => $per_page,
            'totalPages' => $total_pages,
        );
    }

    /**
     * AJAX: Return paginated customers & refreshed KPI summary.
     */
    public function ajax_list_customers()
    {
        $this->guard_ajax();

        $args = array(
            'search'   => isset($_POST['search']) ? wp_unslash($_POST['search']) : '',
            'source'   => isset($_POST['source']) ? wp_unslash($_POST['source']) : 'all',
            'segment'  => isset($_POST['segment']) ? wp_unslash($_POST['segment']) : 'all',
            'staff_id' => isset($_POST['staff_id']) ? wp_unslash($_POST['staff_id']) : 'all',
            'sort'     => isset($_POST['sort']) ? wp_unslash($_POST['sort']) : 'newest',
            'paged'    => isset($_POST['paged']) ? absint($_POST['paged']) : 1,
            'per_page' => 20,
        );

        $result = $this->query_customers($args);
        $kpis   = $this->get_kpi_summary();

        wp_send_json_success(array(
            'list' => $result,
            'kpis' => $kpis,
        ));
    }

    /**
     * AJAX: Return full detail for slide-over drawer (profile, orders, tickets, wallet, affiliate).
     */
    public function ajax_customer_detail()
    {
        $this->guard_ajax();

        $user_id = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
        $user    = self::get_pure_customer($user_id);
        if (!$user) {
            wp_send_json_error(array('message' => __('Không tìm thấy khách hàng hợp lệ.', 'lx-landing')), 404);
        }

        $meta       = get_user_meta($user_id);
        $first_name = isset($meta['billing_first_name'][0]) ? trim((string) $meta['billing_first_name'][0]) : '';
        $last_name  = isset($meta['billing_last_name'][0]) ? trim((string) $meta['billing_last_name'][0]) : '';
        $full_name  = trim($first_name . ' ' . $last_name);
        if ($full_name === '') {
            $full_name = trim((string) $user->display_name);
        }

        $tz     = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
        $reg_dt = date_create_immutable_from_format('Y-m-d H:i:s', (string) $user->user_registered, new DateTimeZone('UTC'));

        $zalo_id = isset($meta['_lx_zalo_user_id'][0]) ? (string) $meta['_lx_zalo_user_id'][0] : '';
        $sign_in = isset($meta['sign_in_with'][0]) ? strtolower(trim((string) $meta['sign_in_with'][0])) : '';

        // Recent orders (up to 15)
        $order_stats = $this->get_batch_order_stats(array($user_id));
        $ost         = isset($order_stats[$user_id]) ? $order_stats[$user_id] : array('orders_count' => 0, 'total_spent' => 0.0);

        $orders = array();
        if (function_exists('wc_get_orders')) {
            $wc_orders = wc_get_orders(array(
                'customer_id' => $user_id,
                'limit'       => 15,
                'orderby'     => 'date',
                'order'       => 'DESC',
                'type'        => 'shop_order',
            ));
            foreach ($wc_orders as $o) {
                if (!($o instanceof WC_Order)) {
                    continue;
                }
                if ($o->get_meta('_is_wallet_deposit') === 'yes' || $o->get_meta('_is_wallet_withdrawal') === 'yes') {
                    continue;
                }
                $odt = $o->get_date_created();
                $orders[] = array(
                    'id'          => $o->get_id(),
                    'orderNumber' => $o->get_order_number(),
                    'date'        => $odt ? $odt->setTimezone($tz)->format('d/m/Y H:i') : '',
                    'status'      => $o->get_status(),
                    'statusLabel' => wc_get_order_status_name($o->get_status()),
                    'total'       => self::format_money_plain($o->get_total()),
                    'payment'     => $o->get_payment_method_title(),
                    'editUrl'     => self::is_hpos_enabled()
                        ? admin_url('admin.php?page=wc-orders&action=edit&id=' . $o->get_id())
                        : admin_url('post.php?post=' . $o->get_id() . '&action=edit'),
                );
            }
        }

        // Support tickets (up to 10)
        $tickets = array();
        if (self::has_tickets_module()) {
            global $wpdb;
            $t_table = $wpdb->prefix . LX_Support_Tickets::TABLE_TICKETS;
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t_table)) === $t_table) {
                $t_rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT id, ticket_code, subject, status, priority, updated_at FROM {$t_table} WHERE user_id = %d ORDER BY updated_at DESC LIMIT 10",
                    $user_id
                ));
                $status_labels = array(
                    'open'     => __('Chờ phản hồi', 'lx-landing'),
                    'answered' => __('Đã phản hồi', 'lx-landing'),
                    'closed'   => __('Đã đóng', 'lx-landing'),
                );
                foreach ($t_rows as $tr) {
                    $tickets[] = array(
                        'id'          => (int) $tr->id,
                        'code'        => (string) $tr->ticket_code,
                        'subject'     => (string) $tr->subject,
                        'status'      => (string) $tr->status,
                        'statusLabel' => isset($status_labels[$tr->status]) ? $status_labels[$tr->status] : $tr->status,
                        'updatedAt'   => mysql2date('d/m/Y H:i', $tr->updated_at),
                    );
                }
            }
        }

        // Wallet info & recent transactions
        $wallet = null;
        if (self::has_wallet_module()) {
            global $wpdb;
            $w_table = $wpdb->prefix . 'lx_wallet_transactions';
            $w_txs   = array();
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $w_table)) === $w_table) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT id, type, amount, status, note, created_at FROM {$w_table} WHERE user_id = %d ORDER BY id DESC LIMIT 10",
                    $user_id
                ));
                foreach ($rows as $r) {
                    $w_txs[] = array(
                        'id'        => (int) $r->id,
                        'type'      => (string) $r->type,
                        'amountFmt' => self::format_money_plain($r->amount),
                        'status'    => (string) $r->status,
                        'note'      => wp_strip_all_tags((string) $r->note),
                        'date'      => mysql2date('d/m/Y H:i', $r->created_at),
                    );
                }
            }
            $wallet = array(
                'balance'    => LX_Wallet_Core::get_balance($user_id),
                'balanceFmt' => self::format_money_plain(LX_Wallet_Core::get_balance($user_id)),
                'txs'        => $w_txs,
            );
        }

        // Affiliate info
        $affiliate = null;
        if (self::has_affiliate_module()) {
            $affiliate = array(
                'code'             => (string) get_user_meta($user_id, '_lx_aff_code', true),
                'balanceFmt'       => self::format_money_plain((float) get_user_meta($user_id, '_lx_aff_balance', true)),
                'totalSalesFmt'    => self::format_money_plain((float) get_user_meta($user_id, '_lx_aff_total_sales', true)),
                'successfulOrders' => (int) get_user_meta($user_id, '_lx_aff_successful_orders', true),
                'clicks'           => (int) get_user_meta($user_id, '_lx_aff_clicks', true),
            );
        }

        $phone      = isset($meta['billing_phone'][0]) ? trim((string) $meta['billing_phone'][0]) : '';
        $orders_url = self::is_hpos_enabled()
            ? add_query_arg(array('lx_customer_key' => 'u:' . $user_id), admin_url('admin.php?page=wc-orders'))
            : add_query_arg(array('_customer_user' => $user_id), admin_url('edit.php?post_type=shop_order'));

        wp_send_json_success(array(
            'customer' => array(
                'id'            => $user_id,
                'avatar'        => get_avatar_url($user_id, array('size' => 96)),
                'fullName'      => $full_name,
                'username'      => (string) $user->user_login,
                'email'         => (string) $user->user_email,
                'phone'         => $phone,
                'zaloPhone'     => self::format_zalo_phone($phone),
                'address1'      => isset($meta['billing_address_1'][0]) ? (string) $meta['billing_address_1'][0] : '',
                'city'          => isset($meta['billing_city'][0]) ? (string) $meta['billing_city'][0] : '',
                'state'         => isset($meta['billing_state'][0]) ? (string) $meta['billing_state'][0] : '',
                'adminNote'     => isset($meta[self::META_NOTE][0]) ? (string) $meta[self::META_NOTE][0] : '',
                'isLocked'      => (isset($meta[self::META_LOCK][0]) && $meta[self::META_LOCK][0] === 'yes'),
                'source'        => $sign_in !== '' ? $sign_in : 'website',
                'zaloId'        => $zalo_id,
                'registeredAt'  => $reg_dt ? $reg_dt->setTimezone($tz)->format('d/m/Y H:i') : '',
                'ordersCount'     => (int) $ost['orders_count'],
                'totalSpentFmt'   => self::format_money_plain($ost['total_spent']),
                'ordersUrl'       => $orders_url,
                'assignedStaffId' => isset($meta['_lx_assigned_staff_id'][0]) ? absint($meta['_lx_assigned_staff_id'][0]) : 0,
            ),
            'orders'    => $orders,
            'tickets'   => $tickets,
            'wallet'    => $wallet,
            'affiliate' => $affiliate,
        ));
    }

    /**
     * AJAX: Create new customer OR update an existing pure customer.
     */
    public function ajax_save_customer()
    {
        $this->guard_ajax();

        $user_id   = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
        $full_name = isset($_POST['full_name']) ? sanitize_text_field(wp_unslash($_POST['full_name'])) : '';
        $email     = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $phone     = isset($_POST['phone']) ? sanitize_text_field(wp_unslash($_POST['phone'])) : '';
        $address_1 = isset($_POST['address_1']) ? sanitize_text_field(wp_unslash($_POST['address_1'])) : '';
        $city      = isset($_POST['city']) ? sanitize_text_field(wp_unslash($_POST['city'])) : '';
        $state     = isset($_POST['state']) ? sanitize_text_field(wp_unslash($_POST['state'])) : '';
        $note      = isset($_POST['admin_note']) ? sanitize_textarea_field(wp_unslash($_POST['admin_note'])) : '';
        $password  = isset($_POST['password']) ? (string) wp_unslash($_POST['password']) : '';

        if ($email === '' || !is_email($email)) {
            wp_send_json_error(array('message' => __('Địa chỉ Email không hợp lệ.', 'lx-landing')), 400);
        }

        if ($full_name === '') {
            $parts     = explode('@', $email);
            $full_name = sanitize_text_field($parts[0]);
        }

        $name_parts = preg_split('/\s+/', trim($full_name), 2);
        $first_name = isset($name_parts[0]) ? $name_parts[0] : $full_name;
        $last_name  = isset($name_parts[1]) ? $name_parts[1] : '';

        if ($user_id > 0) {
            $existing = self::get_pure_customer($user_id);
            if (!$existing) {
                wp_send_json_error(array('message' => __('Không tìm thấy tài khoản khách hàng hợp lệ.', 'lx-landing')), 404);
            }

            $email_owner = email_exists($email);
            if ($email_owner && (int) $email_owner !== $user_id) {
                wp_send_json_error(array('message' => __('Email này đã thuộc về một tài khoản khác.', 'lx-landing')), 409);
            }

            $update_data = array(
                'ID'           => $user_id,
                'user_email'   => $email,
                'display_name' => $full_name,
                'first_name'   => $first_name,
                'last_name'    => $last_name,
            );
            if ($password !== '') {
                if (strlen($password) < 6) {
                    wp_send_json_error(array('message' => __('Mật khẩu mới cần tối thiểu 6 ký tự.', 'lx-landing')), 400);
                }
                $update_data['user_pass'] = $password;
            }

            $res = wp_update_user($update_data);
            if (is_wp_error($res)) {
                wp_send_json_error(array('message' => $res->get_error_message()), 400);
            }
        } else {
            if (email_exists($email)) {
                wp_send_json_error(array('message' => __('Email này đã được đăng ký trong hệ thống.', 'lx-landing')), 409);
            }

            $email_parts = explode('@', $email);
            $base_login  = sanitize_user($email_parts[0], true);
            if ($base_login === '') {
                $base_login = 'khachhang';
            }
            $username = $base_login;
            $suffix   = 1;
            while (username_exists($username)) {
                $username = $base_login . $suffix;
                $suffix++;
            }

            if ($password === '') {
                $password = wp_generate_password(12, true, false);
            } elseif (strlen($password) < 6) {
                wp_send_json_error(array('message' => __('Mật khẩu cần tối thiểu 6 ký tự.', 'lx-landing')), 400);
            }

            $created = wp_insert_user(array(
                'user_login'   => $username,
                'user_pass'    => $password,
                'user_email'   => $email,
                'display_name' => $full_name,
                'nickname'     => $full_name,
                'first_name'   => $first_name,
                'last_name'    => $last_name,
                'role'         => 'customer',
            ));

            if (is_wp_error($created)) {
                wp_send_json_error(array('message' => $created->get_error_message()), 400);
            }
            $user_id = (int) $created;
        }

        update_user_meta($user_id, 'billing_first_name', $first_name);
        update_user_meta($user_id, 'billing_last_name', $last_name);
        update_user_meta($user_id, 'billing_email', $email);
        update_user_meta($user_id, 'billing_phone', $phone);
        update_user_meta($user_id, 'billing_address_1', $address_1);
        update_user_meta($user_id, 'billing_city', $city);
        update_user_meta($user_id, 'billing_state', $state);
        update_user_meta($user_id, self::META_NOTE, $note);

        if (isset($_POST['assigned_staff_id']) && class_exists('LX_Admin_Staff_Dashboard')) {
            $req_staff_id = absint($_POST['assigned_staff_id']);
            if ($req_staff_id > 0) {
                LX_Admin_Staff_Dashboard::assign_staff_to_customer($user_id, $req_staff_id, get_current_user_id());
            } elseif ((string) $_POST['assigned_staff_id'] === '0') {
                LX_Admin_Staff_Dashboard::assign_staff_to_customer($user_id, 0, get_current_user_id());
            }
        }

        wp_send_json_success(array('userId' => $user_id));
    }

    /**
     * AJAX: Lock or unlock a customer account.
     */
    public function ajax_toggle_lock()
    {
        $this->guard_ajax();

        $user_id = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
        $lock    = !empty($_POST['lock']);

        $user = self::get_pure_customer($user_id);
        if (!$user) {
            wp_send_json_error(array('message' => __('Không tìm thấy khách hàng hợp lệ.', 'lx-landing')), 404);
        }

        if ($lock) {
            update_user_meta($user_id, self::META_LOCK, 'yes');
            if (class_exists('WP_Session_Tokens')) {
                WP_Session_Tokens::get_instance($user_id)->destroy_all();
            }
        } else {
            delete_user_meta($user_id, self::META_LOCK);
        }

        wp_send_json_success(array(
            'userId'   => $user_id,
            'isLocked' => $lock,
        ));
    }

    /**
     * AJAX: Send password reset email to a customer.
     */
    public function ajax_send_password_reset()
    {
        $this->guard_ajax();

        $user_id = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
        $user    = self::get_pure_customer($user_id);
        if (!$user) {
            wp_send_json_error(array('message' => __('Không tìm thấy khách hàng hợp lệ.', 'lx-landing')), 404);
        }

        $res = retrieve_password($user->user_login);
        if (is_wp_error($res)) {
            wp_send_json_error(array('message' => $res->get_error_message()), 400);
        }

        wp_send_json_success(array('userId' => $user_id));
    }

    /**
     * AJAX: Delete a single pure customer account (preserving historical Woo orders).
     */
    public function ajax_delete_customer()
    {
        $this->guard_ajax();

        $user_id = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
        if ($user_id === get_current_user_id()) {
            wp_send_json_error(array('message' => __('Không thể tự xóa tài khoản đang đăng nhập.', 'lx-landing')), 400);
        }

        $user = self::get_pure_customer($user_id);
        if (!$user) {
            wp_send_json_error(array('message' => __('Không tìm thấy khách hàng hợp lệ hoặc tài khoản thuộc vai trò hệ thống.', 'lx-landing')), 404);
        }

        require_once ABSPATH . 'wp-admin/includes/user.php';
        $deleted = wp_delete_user($user_id);
        if (!$deleted) {
            wp_send_json_error(array('message' => __('Không thể xóa tài khoản khách hàng.', 'lx-landing')), 500);
        }

        wp_send_json_success(array('userId' => $user_id));
    }

    /**
     * AJAX: Execute bulk actions (lock, unlock, delete) on selected customers.
     */
    public function ajax_bulk_action()
    {
        $this->guard_ajax();

        $bulk_action = isset($_POST['bulk_action']) ? sanitize_key(wp_unslash($_POST['bulk_action'])) : '';
        $ids         = isset($_POST['user_ids']) && is_array($_POST['user_ids']) ? array_map('absint', $_POST['user_ids']) : array();
        $ids         = array_values(array_unique(array_filter($ids)));
        $staff_id    = isset($_POST['staff_id']) ? absint($_POST['staff_id']) : 0;

        if (empty($ids) || !in_array($bulk_action, array('lock', 'unlock', 'delete', 'assign_staff'), true)) {
            wp_send_json_error(array('message' => __('Hành động hoặc danh sách khách hàng không hợp lệ.', 'lx-landing')), 400);
        }

        if ($bulk_action === 'delete') {
            require_once ABSPATH . 'wp-admin/includes/user.php';
        }

        $current_uid = get_current_user_id();
        $processed   = 0;

        foreach ($ids as $uid) {
            if ($uid === $current_uid) {
                continue;
            }
            $user = self::get_pure_customer($uid);
            if (!$user) {
                continue;
            }

            if ($bulk_action === 'lock') {
                update_user_meta($uid, self::META_LOCK, 'yes');
                if (class_exists('WP_Session_Tokens')) {
                    WP_Session_Tokens::get_instance($uid)->destroy_all();
                }
                $processed++;
            } elseif ($bulk_action === 'unlock') {
                delete_user_meta($uid, self::META_LOCK);
                $processed++;
            } elseif ($bulk_action === 'assign_staff' && class_exists('LX_Admin_Staff_Dashboard')) {
                if (LX_Admin_Staff_Dashboard::assign_staff_to_customer($uid, $staff_id, get_current_user_id())) {
                    $processed++;
                }
            } elseif ($bulk_action === 'delete') {
                if (wp_delete_user($uid)) {
                    $processed++;
                }
            }
        }

        wp_send_json_success(array(
            'processed' => $processed,
            'action'    => $bulk_action,
        ));
    }

    /**
     * AJAX: Export filtered customers to UTF-8 BOM CSV.
     */
    public function ajax_export_csv()
    {
        if (!isset($_GET['security']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['security'])), self::NONCE_KEY)) {
            wp_die(self::esc(__('Yêu cầu bảo mật không hợp lệ.', 'lx-landing')));
        }
        if (!current_user_can('manage_woocommerce')) {
            wp_die(self::esc(__('Bạn không có quyền xuất dữ liệu khách hàng.', 'lx-landing')));
        }

        $args = array(
            'search'   => isset($_GET['search']) ? wp_unslash($_GET['search']) : '',
            'source'   => isset($_GET['source']) ? wp_unslash($_GET['source']) : 'all',
            'segment'  => isset($_GET['segment']) ? wp_unslash($_GET['segment']) : 'all',
            'staff_id' => isset($_GET['staff_id']) ? wp_unslash($_GET['staff_id']) : 'all',
            'sort'     => isset($_GET['sort']) ? wp_unslash($_GET['sort']) : 'newest',
            'paged'    => 1,
            'per_page' => 1000,
        );

        $data  = $this->query_customers($args);
        $items = isset($data['items']) ? $data['items'] : array();

        $selected_ids = array();
        if (!empty($_GET['ids'])) {
            $selected_ids = array_filter(array_map('absint', explode(',', sanitize_text_field(wp_unslash($_GET['ids'])))));
        }

        $filename = 'khach-hang-' . gmdate('Ymd-His') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");

        $headers = array(
            __('ID', 'lx-landing'),
            __('Họ và tên', 'lx-landing'),
            __('Username', 'lx-landing'),
            __('Email', 'lx-landing'),
            __('Số điện thoại', 'lx-landing'),
            __('Địa chỉ', 'lx-landing'),
            __('Nguồn', 'lx-landing'),
            __('Phân loại', 'lx-landing'),
            __('Nhân viên phụ trách', 'lx-landing'),
            __('Số đơn hàng', 'lx-landing'),
            __('Tổng chi tiêu', 'lx-landing'),
            __('Trạng thái', 'lx-landing'),
            __('Ngày tham gia', 'lx-landing'),
        );
        if (self::has_wallet_module()) {
            $headers[] = __('Số dư ví', 'lx-landing');
        }
        fputcsv($out, $headers);

        foreach ($items as $item) {
            if (!empty($selected_ids) && !in_array((int) $item['id'], $selected_ids, true)) {
                continue;
            }
            $row = array(
                $item['id'],
                $item['fullName'],
                $item['username'],
                $item['email'],
                $item['phone'] !== '' ? "'" . $item['phone'] : '',
                $item['address'],
                $item['sourceLabel'],
                $item['tierLabel'],
                $item['assignedStaffName'] !== '' ? $item['assignedStaffName'] : __('Chưa phân công', 'lx-landing'),
                $item['ordersCount'],
                $item['totalSpentFmt'],
                $item['isLocked'] ? __('Đang tạm khóa', 'lx-landing') : __('Hoạt động', 'lx-landing'),
                trim($item['regDate'] . ' ' . $item['regTime']),
            );
            if (self::has_wallet_module()) {
                $row[] = $item['walletBalanceFmt'];
            }
            fputcsv($out, $row);
        }

        fclose($out);
        exit;
    }

    /**
     * Render Customer Management admin page.
     */
    public function render_admin_page()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(self::esc(__('Bạn không có quyền truy cập trang này.', 'lx-landing')));
        }

        $kpis         = $this->get_kpi_summary();
        $has_wallet   = self::has_wallet_module();
        $has_tickets  = self::has_tickets_module();
        $has_aff      = self::has_affiliate_module();
        $staff_list   = class_exists('LX_Admin_Staff_Dashboard') ? LX_Admin_Staff_Dashboard::get_staff_options(false) : array();
        $initial_list = $this->query_customers(array('paged' => 1, 'per_page' => 20));
        ?>
        <div class="wrap lx-cust-wrap" id="lx-customers-app"
             data-initial="<?php echo self::esc(wp_json_encode(array('list' => $initial_list, 'kpis' => $kpis), JSON_UNESCAPED_UNICODE)); ?>">
            <h1 class="wp-heading-inline"><?php echo self::esc(__('Quản lý Khách hàng', 'lx-landing')); ?></h1>
            <button type="button" class="page-title-action lx-cust-add-trigger" id="lx-cust-open-add">
                + <?php echo self::esc(__('Thêm khách hàng', 'lx-landing')); ?>
            </button>

            <!-- KPI Summary Grid -->
            <div class="lx-cust-kpi-grid">
                <button type="button" class="lx-cust-kpi-card is-active" data-segment="all">
                    <div class="lx-cust-kpi-label"><?php echo self::esc(__('Tổng khách hàng', 'lx-landing')); ?></div>
                    <div class="lx-cust-kpi-value" id="lx-kpi-total"><?php echo number_format_i18n($kpis['totalCustomers']); ?></div>
                    <div class="lx-cust-kpi-sub"><?php echo self::esc(__('Tách biệt hoàn toàn với User WP', 'lx-landing')); ?></div>
                </button>

                <button type="button" class="lx-cust-kpi-card" data-segment="new_month">
                    <div class="lx-cust-kpi-label"><?php echo self::esc(__('Khách mới tháng này', 'lx-landing')); ?></div>
                    <div class="lx-cust-kpi-value is-blue" id="lx-kpi-new-month"><?php echo number_format_i18n($kpis['newThisMonth']); ?></div>
                    <div class="lx-cust-kpi-sub"><?php echo self::esc(__('Đăng ký trong tháng hiện tại', 'lx-landing')); ?></div>
                </button>

                <button type="button" class="lx-cust-kpi-card" data-segment="repeat">
                    <div class="lx-cust-kpi-label"><?php echo self::esc(__('Khách đã mua / Quay lại', 'lx-landing')); ?></div>
                    <div class="lx-cust-kpi-value is-green">
                        <span id="lx-kpi-buyers"><?php echo number_format_i18n($kpis['buyersCount']); ?></span>
                        <span class="lx-cust-kpi-sep">/</span>
                        <span id="lx-kpi-repeat"><?php echo number_format_i18n($kpis['repeatCount']); ?></span>
                    </div>
                    <div class="lx-cust-kpi-sub"><?php echo self::esc(__('Có đơn hàng / Từ 2 đơn trở lên', 'lx-landing')); ?></div>
                </button>

                <div class="lx-cust-kpi-card is-static">
                    <div class="lx-cust-kpi-label"><?php echo self::esc(__('Tổng doanh thu khách hàng', 'lx-landing')); ?></div>
                    <div class="lx-cust-kpi-value is-navy" id="lx-kpi-revenue"><?php echo self::esc($kpis['totalRevenueFmt']); ?></div>
                    <div class="lx-cust-kpi-sub">
                        <?php if ($has_wallet) : ?>
                            <?php echo self::esc(__('Tổng ví:', 'lx-landing')); ?>
                            <strong id="lx-kpi-wallet"><?php echo self::esc($kpis['totalWalletFmt']); ?></strong>
                        <?php else : ?>
                            <?php echo self::esc(__('Đơn hàng hợp lệ đã ghi nhận', 'lx-landing')); ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Main Card: Toolbar + Table + Pagination -->
            <div class="lx-cust-card">
                <div class="lx-cust-toolbar">
                    <div class="lx-cust-toolbar-left">
                        <div class="lx-cust-search-box">
                            <span class="dashicons dashicons-search"></span>
                            <input type="search" id="lx-cust-search" placeholder="<?php echo self::esc(__('Tìm theo tên, SĐT, email, địa chỉ, #ID...', 'lx-landing')); ?>">
                        </div>

                        <select id="lx-cust-segment" class="lx-cust-select" aria-label="<?php echo self::esc(__('Phân loại khách hàng', 'lx-landing')); ?>">
                            <option value="all"><?php echo self::esc(__('Tất cả phân loại', 'lx-landing')); ?></option>
                            <option value="vip"><?php echo self::esc(__('Khách VIP (>= 5tr hoặc >= 3 đơn)', 'lx-landing')); ?></option>
                            <option value="repeat"><?php echo self::esc(__('Khách quen (>= 2 đơn)', 'lx-landing')); ?></option>
                            <option value="new_buyer"><?php echo self::esc(__('Khách mới (1 đơn)', 'lx-landing')); ?></option>
                            <option value="no_orders"><?php echo self::esc(__('Chưa phát sinh đơn (0 đơn)', 'lx-landing')); ?></option>
                            <option value="new_month"><?php echo self::esc(__('Đăng ký trong tháng', 'lx-landing')); ?></option>
                            <option value="locked"><?php echo self::esc(__('Đang tạm khóa', 'lx-landing')); ?></option>
                        </select>

                        <select id="lx-cust-source" class="lx-cust-select" aria-label="<?php echo self::esc(__('Nguồn đăng ký', 'lx-landing')); ?>">
                            <option value="all"><?php echo self::esc(__('Mọi nguồn đăng ký', 'lx-landing')); ?></option>
                            <option value="website"><?php echo self::esc(__('Website', 'lx-landing')); ?></option>
                            <option value="zalo"><?php echo self::esc(__('Zalo', 'lx-landing')); ?></option>
                            <option value="google"><?php echo self::esc(__('Google', 'lx-landing')); ?></option>
                        </select>

                        <select id="lx-cust-staff-filter" class="lx-cust-select" aria-label="<?php echo self::esc(__('Nhân viên phụ trách', 'lx-landing')); ?>">
                            <option value="all"><?php echo self::esc(__('Mọi nhân viên phụ trách', 'lx-landing')); ?></option>
                            <option value="unassigned"><?php echo self::esc(__('Chưa phân công NV', 'lx-landing')); ?></option>
                            <?php foreach ($staff_list as $st_opt) : ?>
                                <option value="<?php echo (int) $st_opt['id']; ?>"><?php echo self::esc($st_opt['name']); ?></option>
                            <?php endforeach; ?>
                        </select>

                        <select id="lx-cust-sort" class="lx-cust-select" aria-label="<?php echo self::esc(__('Sắp xếp', 'lx-landing')); ?>">
                            <option value="newest"><?php echo self::esc(__('Mới đăng ký nhất', 'lx-landing')); ?></option>
                            <option value="spent_desc"><?php echo self::esc(__('Chi tiêu cao nhất', 'lx-landing')); ?></option>
                            <option value="orders_desc"><?php echo self::esc(__('Nhiều đơn hàng nhất', 'lx-landing')); ?></option>
                            <option value="last_order_desc"><?php echo self::esc(__('Đặt hàng gần đây nhất', 'lx-landing')); ?></option>
                            <option value="name_asc"><?php echo self::esc(__('Tên A → Z', 'lx-landing')); ?></option>
                        </select>
                    </div>

                    <div class="lx-cust-toolbar-right">
                        <div class="lx-cust-bulk-wrap" id="lx-cust-bulk-wrap" style="display:none;">
                            <span class="lx-cust-bulk-count"><strong id="lx-cust-selected-num">0</strong> <?php echo self::esc(__('đã chọn', 'lx-landing')); ?></span>
                            <select id="lx-cust-bulk-action" class="lx-cust-select">
                                <option value=""><?php echo self::esc(__('Thao tác hàng loạt...', 'lx-landing')); ?></option>
                                <option value="assign_staff"><?php echo self::esc(__('Phân công nhân viên', 'lx-landing')); ?></option>
                                <option value="export"><?php echo self::esc(__('Xuất CSV đã chọn', 'lx-landing')); ?></option>
                                <option value="lock"><?php echo self::esc(__('Tạm khóa tài khoản', 'lx-landing')); ?></option>
                                <option value="unlock"><?php echo self::esc(__('Mở khóa tài khoản', 'lx-landing')); ?></option>
                                <option value="delete"><?php echo self::esc(__('Xóa tài khoản', 'lx-landing')); ?></option>
                            </select>
                            <select id="lx-cust-bulk-staff" class="lx-cust-select" style="display:none;" aria-label="<?php echo self::esc(__('Chọn nhân viên phân công', 'lx-landing')); ?>">
                                <option value="0"><?php echo self::esc(__('— Gỡ phân công —', 'lx-landing')); ?></option>
                                <?php foreach ($staff_list as $st_opt) : ?>
                                    <option value="<?php echo (int) $st_opt['id']; ?>"><?php echo self::esc($st_opt['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" class="button" id="lx-cust-bulk-apply"><?php echo self::esc(__('Áp dụng', 'lx-landing')); ?></button>
                        </div>

                        <a href="#" class="button lx-cust-btn-outline" id="lx-cust-export-csv">
                            <span class="dashicons dashicons-download"></span>
                            <span><?php echo self::esc(__('Xuất CSV', 'lx-landing')); ?></span>
                        </a>
                        <button type="button" class="button lx-cust-btn-outline" id="lx-cust-refresh" title="<?php echo self::esc(__('Làm mới danh sách', 'lx-landing')); ?>">
                            <span class="dashicons dashicons-update"></span>
                        </button>
                    </div>
                </div>

                <div class="lx-cust-table-wrap">
                    <table class="lx-cust-table" aria-label="<?php echo self::esc(__('Danh sách khách hàng', 'lx-landing')); ?>">
                        <thead>
                            <tr>
                                <th class="col-cb"><input type="checkbox" id="lx-cust-check-all" aria-label="<?php echo self::esc(__('Chọn tất cả', 'lx-landing')); ?>"></th>
                                <th class="col-customer"><?php echo self::esc(__('Khách hàng', 'lx-landing')); ?></th>
                                <th class="col-contact"><?php echo self::esc(__('Liên hệ & Địa chỉ', 'lx-landing')); ?></th>
                                <th class="col-orders"><?php echo self::esc(__('Đơn hàng & Chi tiêu', 'lx-landing')); ?></th>
                                <?php if ($has_wallet || $has_tickets || $has_aff) : ?>
                                    <th class="col-ecosystem"><?php echo self::esc(__('Ví / Ticket / AFF', 'lx-landing')); ?></th>
                                <?php endif; ?>
                                <th class="col-date"><?php echo self::esc(__('Ngày tham gia', 'lx-landing')); ?></th>
                                <th class="col-actions"><?php echo self::esc(__('Thao tác', 'lx-landing')); ?></th>
                            </tr>
                        </thead>
                        <tbody id="lx-cust-tbody">
                            <tr>
                                <td colspan="<?php echo ($has_wallet || $has_tickets || $has_aff) ? '7' : '6'; ?>" class="lx-cust-empty">
                                    <?php echo self::esc(__('Đang tải dữ liệu...', 'lx-landing')); ?>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="lx-cust-footer">
                    <div class="lx-cust-showing" id="lx-cust-showing"></div>
                    <div class="lx-cust-pagination" id="lx-cust-pagination"></div>
                </div>
            </div>

            <!-- Toast Container -->
            <div class="lx-cust-toast-wrap" id="lx-cust-toast-wrap"></div>

            <!-- Slide-over Customer Detail / Quick Edit Drawer -->
            <div class="lx-cust-drawer-backdrop" id="lx-cust-drawer-backdrop"></div>
            <aside class="lx-cust-drawer" id="lx-cust-drawer" aria-hidden="true">
                <div class="lx-cust-drawer-head">
                    <div class="lx-cust-drawer-user">
                        <img src="" alt="" id="lx-dr-avatar" class="lx-cust-drawer-avatar">
                        <div>
                            <h2 id="lx-dr-name"></h2>
                            <div class="lx-cust-drawer-sub" id="lx-dr-sub"></div>
                        </div>
                    </div>
                    <button type="button" class="lx-cust-drawer-close" id="lx-dr-close" aria-label="<?php echo self::esc(__('Đóng', 'lx-landing')); ?>">&times;</button>
                </div>

                <div class="lx-cust-drawer-tabs" role="tablist">
                    <button type="button" class="lx-cust-dr-tab is-active" data-tab="profile"><?php echo self::esc(__('Hồ sơ & Chỉnh sửa', 'lx-landing')); ?></button>
                    <button type="button" class="lx-cust-dr-tab" data-tab="orders"><?php echo self::esc(__('Đơn hàng', 'lx-landing')); ?> <span class="lx-dr-tab-cnt" id="lx-dr-orders-cnt">0</span></button>
                    <?php if ($has_wallet || $has_tickets || $has_aff) : ?>
                        <button type="button" class="lx-cust-dr-tab" data-tab="ecosystem"><?php echo self::esc(__('Ví & Hỗ trợ', 'lx-landing')); ?></button>
                    <?php endif; ?>
                </div>

                <div class="lx-cust-drawer-body">
                    <div class="lx-cust-dr-loading" id="lx-dr-loading" style="display:none;">
                        <span class="spinner is-active"></span>
                        <span><?php echo self::esc(__('Đang tải hồ sơ khách hàng...', 'lx-landing')); ?></span>
                    </div>

                    <!-- Tab 1: Profile & Quick Edit -->
                    <div class="lx-cust-dr-panel is-active" data-panel="profile">
                        <div class="lx-cust-dr-stats-row">
                            <div class="lx-cust-dr-stat">
                                <span><?php echo self::esc(__('Số đơn hàng', 'lx-landing')); ?></span>
                                <strong id="lx-dr-stat-orders">0</strong>
                            </div>
                            <div class="lx-cust-dr-stat">
                                <span><?php echo self::esc(__('Tổng chi tiêu', 'lx-landing')); ?></span>
                                <strong id="lx-dr-stat-spent">0đ</strong>
                            </div>
                            <div class="lx-cust-dr-stat">
                                <span><?php echo self::esc(__('Trạng thái', 'lx-landing')); ?></span>
                                <strong id="lx-dr-stat-status"><?php echo self::esc(__('Hoạt động', 'lx-landing')); ?></strong>
                            </div>
                        </div>

                        <form id="lx-dr-edit-form" class="lx-cust-form">
                            <input type="hidden" id="lx-dr-user-id" value="0">
                            <div class="lx-cust-form-grid">
                                <div class="lx-cust-field">
                                    <label for="lx-dr-fullname"><?php echo self::esc(__('Họ và tên', 'lx-landing')); ?></label>
                                    <input type="text" id="lx-dr-fullname" required>
                                </div>
                                <div class="lx-cust-field">
                                    <label for="lx-dr-phone"><?php echo self::esc(__('Số điện thoại', 'lx-landing')); ?></label>
                                    <input type="text" id="lx-dr-phone" placeholder="09xx xxx xxx">
                                </div>
                                <div class="lx-cust-field is-full">
                                    <label for="lx-dr-email"><?php echo self::esc(__('Email', 'lx-landing')); ?></label>
                                    <input type="email" id="lx-dr-email" required>
                                </div>
                                <div class="lx-cust-field">
                                    <label for="lx-dr-state"><?php echo self::esc(__('Tỉnh / Thành phố', 'lx-landing')); ?></label>
                                    <input type="text" id="lx-dr-state" list="lx-cust-provinces-datalist">
                                </div>
                                <div class="lx-cust-field">
                                    <label for="lx-dr-city"><?php echo self::esc(__('Quận / Huyện / Xã / Phường', 'lx-landing')); ?></label>
                                    <input type="text" id="lx-dr-city">
                                </div>
                                <div class="lx-cust-field is-full">
                                    <label for="lx-dr-address1"><?php echo self::esc(__('Địa chỉ chi tiết', 'lx-landing')); ?></label>
                                    <input type="text" id="lx-dr-address1">
                                </div>
                                <div class="lx-cust-field is-full">
                                    <label for="lx-dr-staff"><?php echo self::esc(__('Nhân viên chăm sóc / phụ trách', 'lx-landing')); ?></label>
                                    <select id="lx-dr-staff" class="lx-cust-select" style="width:100%;">
                                        <option value="0"><?php echo self::esc(__('— Chưa phân công —', 'lx-landing')); ?></option>
                                        <?php foreach ($staff_list as $st_opt) : ?>
                                            <option value="<?php echo (int) $st_opt['id']; ?>"><?php echo self::esc($st_opt['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="lx-cust-field is-full">
                                    <label for="lx-dr-password"><?php echo self::esc(__('Đặt mật khẩu mới (để trống nếu giữ nguyên)', 'lx-landing')); ?></label>
                                    <input type="password" id="lx-dr-password" autocomplete="new-password" placeholder="<?php echo self::esc(__('Tối thiểu 6 ký tự...', 'lx-landing')); ?>">
                                </div>
                                <div class="lx-cust-field is-full">
                                    <label for="lx-dr-note"><?php echo self::esc(__('Ghi chú CSKH nội bộ', 'lx-landing')); ?></label>
                                    <textarea id="lx-dr-note" rows="3" placeholder="<?php echo self::esc(__('Ví dụ: Khách hay nhận hàng giờ hành chính, ưu tiên giao nhanh...', 'lx-landing')); ?>"></textarea>
                                </div>
                            </div>

                            <div class="lx-cust-form-actions">
                                <button type="submit" class="button button-primary" id="lx-dr-save-btn"><?php echo self::esc(__('Lưu thay đổi', 'lx-landing')); ?></button>
                                <button type="button" class="button" id="lx-dr-reset-pw-btn"><?php echo self::esc(__('Gửi email đặt lại MK', 'lx-landing')); ?></button>
                                <button type="button" class="button" id="lx-dr-lock-btn"></button>
                                <button type="button" class="button lx-cust-btn-danger" id="lx-dr-delete-btn"><?php echo self::esc(__('Xóa khách hàng', 'lx-landing')); ?></button>
                            </div>
                        </form>
                    </div>

                    <!-- Tab 2: Order History -->
                    <div class="lx-cust-dr-panel" data-panel="orders">
                        <div class="lx-cust-dr-orders-head">
                            <span><?php echo self::esc(__('Đơn hàng gần đây', 'lx-landing')); ?></span>
                            <a href="#" target="_blank" id="lx-dr-all-orders-link" class="button button-small"><?php echo self::esc(__('Mở trong Quản lý Đơn hàng →', 'lx-landing')); ?></a>
                        </div>
                        <div id="lx-dr-orders-list" class="lx-cust-dr-list"></div>
                    </div>

                    <!-- Tab 3: Ecosystem (Wallet, Tickets, Affiliate) -->
                    <?php if ($has_wallet || $has_tickets || $has_aff) : ?>
                    <div class="lx-cust-dr-panel" data-panel="ecosystem">
                        <div id="lx-dr-ecosystem-body"></div>
                    </div>
                    <?php endif; ?>
                </div>
            </aside>

            <!-- Add Customer Modal -->
            <div class="lx-cust-modal-overlay" id="lx-cust-add-modal" aria-hidden="true">
                <div class="lx-cust-modal">
                    <div class="lx-cust-modal-head">
                        <h3><?php echo self::esc(__('Thêm khách hàng mới', 'lx-landing')); ?></h3>
                        <button type="button" class="lx-cust-modal-close" id="lx-cust-add-close">&times;</button>
                    </div>
                    <form id="lx-cust-add-form" class="lx-cust-form">
                        <div class="lx-cust-form-grid">
                            <div class="lx-cust-field">
                                <label for="lx-add-fullname"><?php echo self::esc(__('Họ và tên *', 'lx-landing')); ?></label>
                                <input type="text" id="lx-add-fullname" required>
                            </div>
                            <div class="lx-cust-field">
                                <label for="lx-add-phone"><?php echo self::esc(__('Số điện thoại', 'lx-landing')); ?></label>
                                <input type="text" id="lx-add-phone" placeholder="09xx xxx xxx">
                            </div>
                            <div class="lx-cust-field is-full">
                                <label for="lx-add-email"><?php echo self::esc(__('Email *', 'lx-landing')); ?></label>
                                <input type="email" id="lx-add-email" required>
                            </div>
                            <div class="lx-cust-field">
                                <label for="lx-add-state"><?php echo self::esc(__('Tỉnh / Thành phố', 'lx-landing')); ?></label>
                                <input type="text" id="lx-add-state" list="lx-cust-provinces-datalist">
                            </div>
                            <div class="lx-cust-field">
                                <label for="lx-add-city"><?php echo self::esc(__('Xã / Phường', 'lx-landing')); ?></label>
                                <input type="text" id="lx-add-city">
                            </div>
                            <div class="lx-cust-field is-full">
                                <label for="lx-add-address1"><?php echo self::esc(__('Địa chỉ chi tiết', 'lx-landing')); ?></label>
                                <input type="text" id="lx-add-address1">
                            </div>
                            <div class="lx-cust-field is-full">
                                <label for="lx-add-staff"><?php echo self::esc(__('Nhân viên chăm sóc (để trống để tự phân công)', 'lx-landing')); ?></label>
                                <select id="lx-add-staff" class="lx-cust-select" style="width:100%;">
                                    <option value=""><?php echo self::esc(__('— Tự động phân công theo quy tắc —', 'lx-landing')); ?></option>
                                    <?php foreach ($staff_list as $st_opt) : ?>
                                        <option value="<?php echo (int) $st_opt['id']; ?>"><?php echo self::esc($st_opt['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="lx-cust-field is-full">
                                <label for="lx-add-password"><?php echo self::esc(__('Mật khẩu (để trống để tự sinh)', 'lx-landing')); ?></label>
                                <input type="password" id="lx-add-password" autocomplete="new-password" placeholder="<?php echo self::esc(__('Tối thiểu 6 ký tự...', 'lx-landing')); ?>">
                            </div>
                            <div class="lx-cust-field is-full">
                                <label for="lx-add-note"><?php echo self::esc(__('Ghi chú CSKH', 'lx-landing')); ?></label>
                                <textarea id="lx-add-note" rows="2"></textarea>
                            </div>
                        </div>
                        <div class="lx-cust-modal-foot">
                            <button type="button" class="button" id="lx-cust-add-cancel"><?php echo self::esc(__('Hủy', 'lx-landing')); ?></button>
                            <button type="submit" class="button button-primary" id="lx-cust-add-submit"><?php echo self::esc(__('Tạo khách hàng', 'lx-landing')); ?></button>
                        </div>
                    </form>
                </div>
            </div>

            <datalist id="lx-cust-provinces-datalist"></datalist>
        </div>
        <?php
    }
}

LX_Admin_Customers_Dashboard::get_instance();
