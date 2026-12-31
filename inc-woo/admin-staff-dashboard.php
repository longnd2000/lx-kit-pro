<?php
/**
 * LX Woo Admin Staff Management, Auto-Assignment & Order Care Logs
 *
 * - Tạo role riêng `lx_staff` (Nhân viên CSKH) tách biệt với User mặc định của WP (`users.php`).
 * - Menu riêng "Nhân viên" nằm ngay dưới menu "Khách hàng".
 * - Quy tắc tự phân công đơn giản (Xoay vòng / Ít khách nhất / Ít đơn đang xử lý nhất):
 *   + Tự phân công chăm sóc khách hàng khi đăng ký hoặc chạy phân công hàng loạt.
 *   + Tự động gắn nhân viên chăm sóc của khách hàng vào đơn hàng khi phát sinh đơn mới.
 * - Ghi nhận người xử lý & lưu nhật ký chăm sóc đơn hàng vào bảng riêng `lx_order_care_logs`.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Admin_Staff_Dashboard
{
    const MENU_SLUG       = 'lx-staff';
    const ROLE_SLUG       = 'lx_staff';
    const ROLE_VER_OPT    = 'lx_staff_role_version';
    const ROLE_VER        = '1.0.0';
    const DB_VER_OPT      = 'lx_order_care_logs_db_ver';
    const DB_VER          = '1.0.0';
    const TABLE_CARE_LOGS = 'lx_order_care_logs';
    const OPT_ASSIGN      = 'lx_staff_assign_settings';
    const NONCE_KEY       = 'lx_staff_dashboard_nonce';

    const META_TITLE     = '_lx_staff_title';
    const META_PHONE     = 'billing_phone';
    const META_ACCEPTING = '_lx_staff_accepting';
    const META_LOCK      = '_lx_account_locked';
    const META_NOTE      = '_lx_staff_admin_note';

    const CUST_META_STAFF    = '_lx_assigned_staff_id';
    const CUST_META_AT       = '_lx_assigned_at';
    const CUST_META_BY       = '_lx_assigned_by';

    const ORD_META_STAFF_ID   = '_lx_assigned_staff_id';
    const ORD_META_STAFF_NAME = '_lx_assigned_staff_name';
    const ORD_META_ASSIGN_AT  = '_lx_assigned_at';
    const ORD_META_HANDLER_ID = '_lx_handled_by_id';
    const ORD_META_HANDLER_NM = '_lx_handled_by_name';
    const ORD_META_HANDLER_AT = '_lx_handled_at';

    /**
     * Singleton instance.
     *
     * @var LX_Admin_Staff_Dashboard|null
     */
    private static $instance = null;

    /**
     * Guard against duplicate order auto-assignment in same request.
     *
     * @var array<int, bool>
     */
    private static $assigned_orders_guard = array();

    /**
     * Guard against duplicate status change logging in same request.
     *
     * @var array<string, bool>
     */
    private static $status_log_guard = array();

    /**
     * Get singleton instance.
     *
     * @return LX_Admin_Staff_Dashboard
     */
    public static function get_instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor: register role, DB table, assignment hooks, handler logging hooks, and admin UI.
     */
    private function __construct()
    {
        add_action('init', array($this, 'ensure_role_and_table'), 5);
        add_filter('authenticate', array($this, 'block_locked_staff_login'), 30, 3);

        // Auto-assignment hooks
        add_action('user_register', array($this, 'maybe_auto_assign_new_customer'), 25);
        add_action('woocommerce_checkout_order_created', array($this, 'maybe_auto_assign_order_object'), 20, 1);
        add_action('woocommerce_store_api_checkout_order_processed', array($this, 'maybe_auto_assign_order_object'), 20, 1);
        add_action('woocommerce_new_order', array($this, 'maybe_auto_assign_order_id'), 20, 2);

        // Automatic handler tracking on WC status changes
        add_action('woocommerce_order_status_changed', array($this, 'log_order_status_change'), 20, 4);

        if (!is_admin()) {
            return;
        }

        add_action('admin_menu', array($this, 'register_admin_menu'), 62);
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));

        // Admin AJAX endpoints
        add_action('wp_ajax_lx_staff_list', array($this, 'ajax_list_staff'));
        add_action('wp_ajax_lx_staff_detail', array($this, 'ajax_staff_detail'));
        add_action('wp_ajax_lx_staff_save', array($this, 'ajax_save_staff'));
        add_action('wp_ajax_lx_staff_toggle_accepting', array($this, 'ajax_toggle_accepting'));
        add_action('wp_ajax_lx_staff_toggle_lock', array($this, 'ajax_toggle_lock'));
        add_action('wp_ajax_lx_staff_delete', array($this, 'ajax_delete_staff'));
        add_action('wp_ajax_lx_staff_save_rules', array($this, 'ajax_save_rules'));
        add_action('wp_ajax_lx_staff_batch_auto_assign', array($this, 'ajax_batch_auto_assign'));
        add_action('wp_ajax_lx_staff_care_logs', array($this, 'ajax_list_care_logs'));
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
     * Ensure `lx_staff` role and `lx_order_care_logs` table exist.
     */
    public function ensure_role_and_table()
    {
        if (get_option(self::ROLE_VER_OPT) !== self::ROLE_VER || !get_role(self::ROLE_SLUG)) {
            $caps = array(
                'read'                       => true,
                'view_admin_dashboard'       => true,
                'manage_woocommerce'         => true,
                'edit_shop_orders'           => true,
                'read_shop_order'            => true,
                'edit_others_shop_orders'    => true,
                'edit_published_shop_orders' => true,
                'read_private_shop_orders'   => true,
                'publish_shop_orders'        => true,
                'read_product'               => true,
                'edit_products'              => true,
                'read_private_products'      => true,
            );
            remove_role(self::ROLE_SLUG);
            add_role(self::ROLE_SLUG, __('Nhân viên', 'lx-landing'), $caps);
            update_option(self::ROLE_VER_OPT, self::ROLE_VER, true);
        }

        if (get_option(self::DB_VER_OPT) !== self::DB_VER) {
            self::create_tables();
            update_option(self::DB_VER_OPT, self::DB_VER, true);
        }
    }

    /**
     * Create order care logs table.
     */
    public static function create_tables()
    {
        global $wpdb;
        $table_name      = self::get_care_logs_table();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table_name} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_id bigint(20) unsigned NOT NULL DEFAULT 0,
            customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
            staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
            staff_name varchar(191) NOT NULL DEFAULT '',
            action_type varchar(50) NOT NULL DEFAULT 'care_note',
            note text NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY order_id (order_id),
            KEY customer_id (customer_id),
            KEY staff_id (staff_id),
            KEY action_type (action_type),
            KEY created_at (created_at)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    /**
     * Get care logs table name.
     *
     * @return string
     */
    public static function get_care_logs_table()
    {
        global $wpdb;
        return $wpdb->prefix . self::TABLE_CARE_LOGS;
    }

    /**
     * Ensure care log table exists before read/write.
     *
     * @return bool
     */
    private static function ensure_care_table_ready()
    {
        global $wpdb;
        $table = self::get_care_logs_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            self::create_tables();
        }
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }

    /**
     * Protected roles never treated as staff records.
     *
     * @return array
     */
    private static function get_protected_roles()
    {
        return array('administrator', 'shop_manager', 'editor', 'author', 'contributor');
    }

    /**
     * Verify a user is strictly a pure `lx_staff` member.
     *
     * @param WP_User|int $user User object or ID.
     * @return WP_User|null
     */
    public static function get_pure_staff($user)
    {
        if (is_numeric($user)) {
            $user = get_userdata((int) $user);
        }
        if (!($user instanceof WP_User) || $user->ID <= 0) {
            return null;
        }
        $roles = is_array($user->roles) ? $user->roles : array();
        if (!in_array(self::ROLE_SLUG, $roles, true)) {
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
     * Verify a user is a pure `customer`.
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
     * Check whether HPOS custom orders table is active.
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
     * Block login for locked `lx_staff` accounts.
     *
     * @param WP_User|WP_Error|null $user     User or error.
     * @param string                $username Login.
     * @param string                $password Password.
     * @return WP_User|WP_Error|null
     */
    public function block_locked_staff_login($user, $username, $password)
    {
        if ($user instanceof WP_User && self::get_pure_staff($user)) {
            if (get_user_meta($user->ID, self::META_LOCK, true) === 'yes') {
                return new WP_Error(
                    'lx_staff_locked',
                    __('Tài khoản nhân viên của bạn hiện đang tạm khóa. Vui lòng liên hệ quản trị viên.', 'lx-landing')
                );
            }
        }
        return $user;
    }

    /**
     * Get auto-assignment settings with safe defaults.
     *
     * @return array
     */
    public static function get_assign_settings()
    {
        $saved = get_option(self::OPT_ASSIGN, array());
        if (!is_array($saved)) {
            $saved = array();
        }
        $defaults = array(
            'enabled'            => 1,
            'mode'               => 'round_robin',
            'assign_on_register' => 1,
            'assign_on_order'    => 1,
            'last_staff_id'      => 0,
        );
        $merged = array_merge($defaults, $saved);
        if (!in_array($merged['mode'], array('round_robin', 'least_customers', 'least_orders'), true)) {
            $merged['mode'] = 'round_robin';
        }
        $merged['enabled']            = !empty($merged['enabled']) ? 1 : 0;
        $merged['assign_on_register'] = !empty($merged['assign_on_register']) ? 1 : 0;
        $merged['assign_on_order']    = !empty($merged['assign_on_order']) ? 1 : 0;
        $merged['last_staff_id']      = absint($merged['last_staff_id']);

        return $merged;
    }

    /**
     * Get compact list of all staff members (for dropdowns in Customers & Orders).
     *
     * @param bool $only_accepting Only active & accepting staff.
     * @return array<int, array>
     */
    public static function get_staff_options($only_accepting = false)
    {
        $users = get_users(array(
            'role'     => self::ROLE_SLUG,
            'role__not_in' => self::get_protected_roles(),
            'orderby'  => 'ID',
            'order'    => 'ASC',
            'number'   => 200,
        ));

        $list = array();
        foreach ($users as $u) {
            if (!self::get_pure_staff($u)) {
                continue;
            }
            $is_locked    = (get_user_meta($u->ID, self::META_LOCK, true) === 'yes');
            $accepting    = (get_user_meta($u->ID, self::META_ACCEPTING, true) !== '0');
            if ($only_accepting && ($is_locked || !$accepting)) {
                continue;
            }
            $list[] = array(
                'id'        => (int) $u->ID,
                'name'      => self::resolve_user_display_name($u),
                'username'  => (string) $u->user_login,
                'title'     => (string) get_user_meta($u->ID, self::META_TITLE, true),
                'accepting' => $accepting,
                'locked'    => $is_locked,
            );
        }

        return $list;
    }

    /**
     * Resolve readable display name for any WP user.
     *
     * @param WP_User|int $user User object or ID.
     * @return string
     */
    public static function resolve_user_display_name($user)
    {
        if (is_numeric($user)) {
            $user = get_userdata((int) $user);
        }
        if (!($user instanceof WP_User)) {
            return '';
        }
        $fn   = trim((string) get_user_meta($user->ID, 'first_name', true));
        $ln   = trim((string) get_user_meta($user->ID, 'last_name', true));
        $name = trim($fn . ' ' . $ln);
        if ($name === '') {
            $name = trim((string) $user->display_name);
        }
        return $name !== '' ? $name : (string) $user->user_login;
    }

    /**
     * Pick an eligible `lx_staff` user ID based on the configured simple assignment rule.
     *
     * @param string|null $mode Optional override mode.
     * @return int Staff user ID or 0 if no eligible staff.
     */
    public static function pick_staff_for_assignment($mode = null)
    {
        $candidates = self::get_staff_options(true);
        if (empty($candidates)) {
            return 0;
        }

        $settings = self::get_assign_settings();
        $rule     = $mode !== null ? $mode : $settings['mode'];
        $ids      = array_column($candidates, 'id');

        if ($rule === 'least_customers') {
            $cust_counts = self::get_batch_customer_counts($ids);
            usort($candidates, function ($a, $b) use ($cust_counts) {
                $ca = isset($cust_counts[$a['id']]) ? $cust_counts[$a['id']] : 0;
                $cb = isset($cust_counts[$b['id']]) ? $cust_counts[$b['id']] : 0;
                if ($ca !== $cb) {
                    return $ca <=> $cb;
                }
                return $a['id'] <=> $b['id'];
            });
            $chosen = (int) $candidates[0]['id'];
        } elseif ($rule === 'least_orders') {
            $ord_counts = self::get_batch_open_order_counts($ids);
            usort($candidates, function ($a, $b) use ($ord_counts) {
                $oa = isset($ord_counts[$a['id']]) ? $ord_counts[$a['id']] : 0;
                $ob = isset($ord_counts[$b['id']]) ? $ord_counts[$b['id']] : 0;
                if ($oa !== $ob) {
                    return $oa <=> $ob;
                }
                return $a['id'] <=> $b['id'];
            });
            $chosen = (int) $candidates[0]['id'];
        } else {
            // Round-robin: pick next staff ID greater than last_staff_id, wrapping around
            $last_id = (int) $settings['last_staff_id'];
            $chosen  = (int) $ids[0];
            foreach ($ids as $sid) {
                if ((int) $sid > $last_id) {
                    $chosen = (int) $sid;
                    break;
                }
            }
        }

        $settings['last_staff_id'] = $chosen;
        update_option(self::OPT_ASSIGN, $settings, false);

        return $chosen;
    }

    /**
     * Assign a staff member to care for a customer.
     *
     * @param int $customer_id Customer user ID.
     * @param int $staff_id    Staff user ID (0 to unassign).
     * @param int $assigned_by Actor user ID (0 = Auto).
     * @return bool
     */
    public static function assign_staff_to_customer($customer_id, $staff_id, $assigned_by = 0)
    {
        $customer_id = absint($customer_id);
        $staff_id    = absint($staff_id);
        $customer    = self::get_pure_customer($customer_id);
        if (!$customer) {
            return false;
        }

        if ($staff_id <= 0) {
            delete_user_meta($customer_id, self::CUST_META_STAFF);
            delete_user_meta($customer_id, self::CUST_META_AT);
            delete_user_meta($customer_id, self::CUST_META_BY);
            return true;
        }

        $staff = self::get_pure_staff($staff_id);
        if (!$staff) {
            return false;
        }

        update_user_meta($customer_id, self::CUST_META_STAFF, $staff_id);
        update_user_meta($customer_id, self::CUST_META_AT, current_time('mysql'));
        update_user_meta($customer_id, self::CUST_META_BY, absint($assigned_by));
        return true;
    }

    /**
     * Assign a staff member to an order and write a care log entry.
     *
     * @param WC_Order|int $order    Order object or ID.
     * @param int          $staff_id Staff user ID (0 to unassign).
     * @param int          $actor_id Actor user ID (0 = Auto).
     * @param string       $reason   Optional log note.
     * @return bool
     */
    public static function assign_staff_to_order($order, $staff_id, $actor_id = 0, $reason = '')
    {
        if (is_numeric($order) && function_exists('wc_get_order')) {
            $order = wc_get_order(absint($order));
        }
        if (!($order instanceof WC_Order)) {
            return false;
        }

        $order_id    = $order->get_id();
        $customer_id = (int) $order->get_customer_id();
        $staff_id    = absint($staff_id);

        if ($staff_id <= 0) {
            $order->delete_meta_data(self::ORD_META_STAFF_ID);
            $order->delete_meta_data(self::ORD_META_STAFF_NAME);
            $order->delete_meta_data(self::ORD_META_ASSIGN_AT);
            $order->save_meta_data();
            self::add_care_log($order_id, 'reassigned', __('Gỡ phân công nhân viên khỏi đơn hàng.', 'lx-landing'), $actor_id, $customer_id);
            return true;
        }

        $staff = get_userdata($staff_id);
        if (!$staff) {
            return false;
        }

        $old_staff_id = (int) $order->get_meta(self::ORD_META_STAFF_ID);
        $staff_name   = self::resolve_user_display_name($staff);

        $order->update_meta_data(self::ORD_META_STAFF_ID, $staff_id);
        $order->update_meta_data(self::ORD_META_STAFF_NAME, $staff_name);
        $order->update_meta_data(self::ORD_META_ASSIGN_AT, current_time('mysql'));
        $order->save_meta_data();

        $action_type = ($old_staff_id > 0 && $old_staff_id !== $staff_id) ? 'reassigned' : 'assigned';
        $log_note    = $reason !== ''
            ? $reason
            : sprintf(
                $action_type === 'reassigned'
                    ? __('Chuyển đơn hàng sang nhân viên %s phụ trách.', 'lx-landing')
                    : __('Phân công đơn hàng cho nhân viên %s.', 'lx-landing'),
                $staff_name
            );

        self::add_care_log($order_id, $action_type, $log_note, $actor_id > 0 ? $actor_id : $staff_id, $customer_id);

        return true;
    }

    /**
     * Record the handler (person processing/caring for the order) and save a care log.
     *
     * @param WC_Order|int $order       Order object or ID.
     * @param string       $action_type status_change|payment_toggle|info_update|care_note|assigned|reassigned.
     * @param string       $note        Readable description of action.
     * @param int          $actor_id    User ID of handler (defaults to current user).
     */
    public static function record_order_handler($order, $action_type, $note, $actor_id = 0)
    {
        if (is_numeric($order) && function_exists('wc_get_order')) {
            $order = wc_get_order(absint($order));
        }
        if (!($order instanceof WC_Order)) {
            return;
        }

        $actor_id = $actor_id > 0 ? absint($actor_id) : get_current_user_id();
        if ($actor_id <= 0) {
            return;
        }

        $actor      = get_userdata($actor_id);
        $actor_name = $actor ? self::resolve_user_display_name($actor) : ('#' . $actor_id);
        $order_id   = $order->get_id();

        $order->update_meta_data(self::ORD_META_HANDLER_ID, $actor_id);
        $order->update_meta_data(self::ORD_META_HANDLER_NM, $actor_name);
        $order->update_meta_data(self::ORD_META_HANDLER_AT, current_time('mysql'));

        // If order still had no assigned staff and actor is `lx_staff`, auto-bind them too
        if (!(int) $order->get_meta(self::ORD_META_STAFF_ID) && self::get_pure_staff($actor)) {
            $order->update_meta_data(self::ORD_META_STAFF_ID, $actor_id);
            $order->update_meta_data(self::ORD_META_STAFF_NAME, $actor_name);
            $order->update_meta_data(self::ORD_META_ASSIGN_AT, current_time('mysql'));
        }

        $order->save_meta_data();

        self::add_care_log($order_id, $action_type, $note, $actor_id, (int) $order->get_customer_id());

        if ($action_type === 'status_change') {
            self::$status_log_guard[$order_id] = true;
        }
    }

    /**
     * Write an entry into `lx_order_care_logs` (and mirror to lx_activity_log if active).
     *
     * @param int    $order_id    Order ID.
     * @param string $action_type Action slug.
     * @param string $note        Log message.
     * @param int    $staff_id    Actor / assigned staff user ID.
     * @param int    $customer_id Customer user ID.
     * @return int Inserted log ID.
     */
    public static function add_care_log($order_id, $action_type, $note, $staff_id = 0, $customer_id = 0)
    {
        if (!self::ensure_care_table_ready()) {
            return 0;
        }

        global $wpdb;
        $table      = self::get_care_logs_table();
        $staff_id   = absint($staff_id);
        $staff_name = __('Hệ thống (Tự động)', 'lx-landing');
        if ($staff_id > 0) {
            $resolved   = self::resolve_user_display_name($staff_id);
            $staff_name = $resolved !== '' ? $resolved : ('#' . $staff_id);
        }

        $wpdb->insert(
            $table,
            array(
                'order_id'    => absint($order_id),
                'customer_id' => absint($customer_id),
                'staff_id'    => $staff_id,
                'staff_name'  => sanitize_text_field($staff_name),
                'action_type' => sanitize_key($action_type),
                'note'        => sanitize_textarea_field((string) $note),
                'created_at'  => current_time('mysql'),
            ),
            array('%d', '%d', '%d', '%s', '%s', '%s', '%s')
        );

        $log_id = (int) $wpdb->insert_id;

        if (function_exists('lx_activity_log_write')) {
            lx_activity_log_write('order_care_' . sanitize_key($action_type), 'Đơn #' . absint($order_id) . ': ' . $note, array(
                'object_type' => 'shop_order',
                'object_id'   => absint($order_id),
                'user_id'     => $staff_id,
            ));
        }

        return $log_id;
    }

    /**
     * Human-readable labels for order care action types.
     *
     * @return array<string, string>
     */
    public static function get_action_type_labels()
    {
        return array(
            'assigned'       => __('Phân công', 'lx-landing'),
            'reassigned'     => __('Chuyển NV', 'lx-landing'),
            'status_change'  => __('Đổi trạng thái', 'lx-landing'),
            'payment_toggle' => __('Thanh toán', 'lx-landing'),
            'info_update'    => __('Cập nhật TT', 'lx-landing'),
            'care_note'      => __('Chăm sóc đơn', 'lx-landing'),
        );
    }

    /**
     * Get care logs for a single order.
     *
     * @param int $order_id Order ID.
     * @param int $limit    Max rows.
     * @return array
     */
    public static function get_order_care_logs($order_id, $limit = 30)
    {
        if (!self::ensure_care_table_ready()) {
            return array();
        }
        global $wpdb;
        $table  = self::get_care_logs_table();
        $labels = self::get_action_type_labels();

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, staff_id, staff_name, action_type, note, created_at
             FROM {$table}
             WHERE order_id = %d
             ORDER BY id DESC
             LIMIT %d",
            absint($order_id),
            absint($limit)
        ));

        $list = array();
        if (is_array($rows)) {
            foreach ($rows as $r) {
                $atype = (string) $r->action_type;
                $list[] = array(
                    'id'          => (int) $r->id,
                    'staffId'     => (int) $r->staff_id,
                    'staffName'   => (string) $r->staff_name,
                    'actionType'  => $atype,
                    'actionLabel' => isset($labels[$atype]) ? $labels[$atype] : $atype,
                    'note'        => (string) $r->note,
                    'time'        => mysql2date('d/m/Y H:i', $r->created_at),
                );
            }
        }
        return $list;
    }

    /**
     * Hook: Auto-assign staff when a new `customer` registers.
     *
     * @param int $user_id Newly registered user ID.
     */
    public function maybe_auto_assign_new_customer($user_id)
    {
        $customer = self::get_pure_customer($user_id);
        if (!$customer) {
            return;
        }
        $settings = self::get_assign_settings();
        if (empty($settings['enabled']) || empty($settings['assign_on_register'])) {
            return;
        }
        if ((int) get_user_meta($user_id, self::CUST_META_STAFF, true) > 0) {
            return;
        }

        $staff_id = self::pick_staff_for_assignment($settings['mode']);
        if ($staff_id > 0) {
            self::assign_staff_to_customer($user_id, $staff_id, 0);
        }
    }

    /**
     * Hook wrapper for `woocommerce_new_order`.
     *
     * @param int           $order_id Order ID.
     * @param WC_Order|null $order    Order object.
     */
    public function maybe_auto_assign_order_id($order_id, $order = null)
    {
        if (!($order instanceof WC_Order) && function_exists('wc_get_order')) {
            $order = wc_get_order(absint($order_id));
        }
        if ($order instanceof WC_Order) {
            $this->maybe_auto_assign_order_object($order);
        }
    }

    /**
     * Auto-assign staff to a new order:
     * 1) Prioritize the staff already assigned to the customer profile (or previous order with same phone/email).
     * 2) Otherwise pick via configured simple rule and bind to both order and customer profile.
     *
     * @param WC_Order $order Order instance.
     */
    public function maybe_auto_assign_order_object($order)
    {
        if (!($order instanceof WC_Order)) {
            return;
        }

        $order_id = $order->get_id();
        if ($order_id <= 0 || isset(self::$assigned_orders_guard[$order_id])) {
            return;
        }
        self::$assigned_orders_guard[$order_id] = true;

        if ($order->get_type() !== 'shop_order') {
            return;
        }
        if ($order->get_meta('_is_wallet_deposit') === 'yes' || $order->get_meta('_is_wallet_withdrawal') === 'yes') {
            return;
        }
        if ((int) $order->get_meta(self::ORD_META_STAFF_ID) > 0) {
            return;
        }

        $customer_id = (int) $order->get_customer_id();
        $staff_id    = 0;
        $reason      = '';

        // 1. Check customer's assigned staff
        if ($customer_id > 0) {
            $assigned = (int) get_user_meta($customer_id, self::CUST_META_STAFF, true);
            if ($assigned > 0 && self::get_pure_staff($assigned) && get_user_meta($assigned, self::META_LOCK, true) !== 'yes') {
                $staff_id = $assigned;
                $reason   = __('Tự động gắn nhân viên đang phụ trách khách hàng vào đơn mới.', 'lx-landing');
            }
        }

        // 2. Guest/fallback continuity check by phone or email
        if ($staff_id <= 0) {
            $staff_id = $this->find_previous_staff_for_contact(
                trim((string) $order->get_billing_phone()),
                trim((string) $order->get_billing_email())
            );
            if ($staff_id > 0) {
                $reason = __('Tự động gắn nhân viên từng phụ trách SĐT/Email khách hàng này.', 'lx-landing');
            }
        }

        // 3. Auto-assign by configured rule if enabled
        $settings = self::get_assign_settings();
        if ($staff_id <= 0 && !empty($settings['enabled']) && !empty($settings['assign_on_order'])) {
            $staff_id = self::pick_staff_for_assignment($settings['mode']);
            if ($staff_id > 0) {
                $mode_labels = array(
                    'round_robin'     => __('Xoay vòng', 'lx-landing'),
                    'least_customers' => __('Ít khách nhất', 'lx-landing'),
                    'least_orders'    => __('Ít đơn nhất', 'lx-landing'),
                );
                $mlabel = isset($mode_labels[$settings['mode']]) ? $mode_labels[$settings['mode']] : $settings['mode'];
                $reason = sprintf(__('Tự động phân công đơn mới theo quy tắc %s.', 'lx-landing'), $mlabel);
            }
        }

        if ($staff_id > 0) {
            self::assign_staff_to_order($order, $staff_id, 0, $reason);

            // Sync back to registered customer profile if customer didn't have an assigned staff yet
            if ($customer_id > 0 && !(int) get_user_meta($customer_id, self::CUST_META_STAFF, true)) {
                self::assign_staff_to_customer($customer_id, $staff_id, 0);
            }
        }
    }

    /**
     * Find previously assigned active staff from recent order with matching billing phone/email.
     *
     * @param string $phone Billing phone.
     * @param string $email Billing email.
     * @return int
     */
    private function find_previous_staff_for_contact($phone, $email)
    {
        if (($phone === '' && $email === '') || !function_exists('wc_get_orders')) {
            return 0;
        }
        $args = array(
            'limit'      => 5,
            'orderby'    => 'date',
            'order'      => 'DESC',
            'type'       => 'shop_order',
            'meta_query' => array(
                array(
                    'key'     => self::ORD_META_STAFF_ID,
                    'value'   => '0',
                    'compare' => '>',
                ),
            ),
        );
        if ($email !== '') {
            $args['billing_email'] = $email;
        } elseif ($phone !== '') {
            $args['billing_phone'] = $phone;
        }

        $orders = wc_get_orders($args);
        foreach ($orders as $prev) {
            if (!($prev instanceof WC_Order)) {
                continue;
            }
            $sid = (int) $prev->get_meta(self::ORD_META_STAFF_ID);
            if ($sid > 0 && self::get_pure_staff($sid) && get_user_meta($sid, self::META_LOCK, true) !== 'yes') {
                return $sid;
            }
        }
        return 0;
    }

    /**
     * Hook: Record handler & log when order status changes in admin/AJAX.
     *
     * @param int      $order_id   Order ID.
     * @param string   $old_status Old status.
     * @param string   $new_status New status.
     * @param WC_Order $order      Order object.
     */
    public function log_order_status_change($order_id, $old_status, $new_status, $order = null)
    {
        $order_id = absint($order_id);
        if ($order_id <= 0 || isset(self::$status_log_guard[$order_id])) {
            return;
        }
        if (!is_admin() && !wp_doing_ajax()) {
            return;
        }
        $actor_id = get_current_user_id();
        if ($actor_id <= 0) {
            return;
        }
        if (!($order instanceof WC_Order) && function_exists('wc_get_order')) {
            $order = wc_get_order($order_id);
        }
        if (!($order instanceof WC_Order)) {
            return;
        }

        $old_lbl = function_exists('wc_get_order_status_name') ? wc_get_order_status_name($old_status) : $old_status;
        $new_lbl = function_exists('wc_get_order_status_name') ? wc_get_order_status_name($new_status) : $new_status;

        self::record_order_handler(
            $order,
            'status_change',
            sprintf(__('Đổi trạng thái đơn từ "%1$s" sang "%2$s".', 'lx-landing'), $old_lbl, $new_lbl),
            $actor_id
        );
    }

    /**
     * Register top-level "Nhân viên" menu right below "Khách hàng".
     */
    public function register_admin_menu()
    {
        if (!class_exists('WooCommerce') || !current_user_can('manage_options')) {
            return;
        }

        add_menu_page(
            __('Quản lý nhân viên', 'lx-landing'),
            __('Nhân viên', 'lx-landing'),
            'manage_options',
            self::MENU_SLUG,
            array($this, 'render_admin_page'),
            'dashicons-businessman',
            '55.59'
        );
    }

    /**
     * Enqueue CSS & JS on Staff management screen.
     *
     * @param string $hook Current hook.
     */
    public function enqueue_assets($hook)
    {
        if (strpos((string) $hook, self::MENU_SLUG) === false || !current_user_can('manage_options')) {
            return;
        }

        $css_rel = 'assets/css/admin-staff.css';
        $js_rel  = 'assets/js/admin/admin-staff.js';

        if (file_exists(LX_KIT_PRO_PATH . $css_rel)) {
            wp_enqueue_style(
                'lx-admin-staff',
                LX_KIT_PRO_URL . $css_rel,
                array(),
                (string) filemtime(LX_KIT_PRO_PATH . $css_rel)
            );
        }

        if (file_exists(LX_KIT_PRO_PATH . $js_rel)) {
            wp_enqueue_script(
                'lx-admin-staff',
                LX_KIT_PRO_URL . $js_rel,
                array('jquery'),
                (string) filemtime(LX_KIT_PRO_PATH . $js_rel),
                true
            );

            wp_localize_script('lx-admin-staff', 'lxStaffConfig', array(
                'ajaxUrl'      => admin_url('admin-ajax.php'),
                'nonce'        => wp_create_nonce(self::NONCE_KEY),
                'customersUrl' => admin_url('admin.php?page=lx-customers'),
                'ordersBase'   => self::is_hpos_enabled() ? admin_url('admin.php?page=wc-orders') : admin_url('edit.php?post_type=shop_order'),
                'i18n'         => array(
                    'empty'         => __('Chưa có nhân viên nào phù hợp.', 'lx-landing'),
                    'emptyLogs'     => __('Chưa có nhật ký xử lý đơn hàng nào.', 'lx-landing'),
                    'errorGeneric'  => __('Có lỗi xảy ra, vui lòng thử lại.', 'lx-landing'),
                    'saved'         => __('Đã lưu thông tin nhân viên.', 'lx-landing'),
                    'created'       => __('Đã tạo tài khoản nhân viên mới.', 'lx-landing'),
                    'deleted'       => __('Đã xóa tài khoản nhân viên.', 'lx-landing'),
                    'rulesSaved'    => __('Đã lưu quy tắc tự phân công.', 'lx-landing'),
                    'confirmDelete' => __('Xóa nhân viên này? Các đơn hàng và log cũ vẫn được giữ lại.', 'lx-landing'),
                    'copied'        => __('Đã sao chép vào bộ nhớ tạm.', 'lx-landing'),
                ),
            ));
        }
    }

    /**
     * Guard admin AJAX requests (manage_options only).
     */
    private function guard_ajax()
    {
        check_ajax_referer(self::NONCE_KEY, 'security');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Bạn không có quyền thực hiện thao tác này.', 'lx-landing')), 403);
        }
    }

    /**
     * Batch count assigned customers per staff ID.
     *
     * @param array $staff_ids Staff user IDs.
     * @return array<int, int>
     */
    private static function get_batch_customer_counts(array $staff_ids)
    {
        $staff_ids = array_values(array_filter(array_map('absint', $staff_ids)));
        if (empty($staff_ids)) {
            return array();
        }
        global $wpdb;
        $cap_key      = $wpdb->prefix . 'capabilities';
        $placeholders = implode(',', array_fill(0, count($staff_ids), '%d'));

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT CAST(m.meta_value AS UNSIGNED) AS sid, COUNT(DISTINCT m.user_id) AS cnt
             FROM {$wpdb->usermeta} m
             INNER JOIN {$wpdb->usermeta} cap ON cap.user_id = m.user_id AND cap.meta_key = %s AND cap.meta_value LIKE %s
             WHERE m.meta_key = %s AND CAST(m.meta_value AS UNSIGNED) IN ({$placeholders})
             GROUP BY sid",
            array_merge(array($cap_key, '%"' . $wpdb->esc_like('customer') . '"%', self::CUST_META_STAFF), $staff_ids)
        ));

        $map = array_fill_keys($staff_ids, 0);
        if (is_array($rows)) {
            foreach ($rows as $r) {
                $map[(int) $r->sid] = (int) $r->cnt;
            }
        }
        return $map;
    }

    /**
     * Batch count open orders (`pending`, `on-hold`, `processing`, `delivering`) per staff ID.
     *
     * @param array $staff_ids Staff user IDs.
     * @return array<int, int>
     */
    private static function get_batch_open_order_counts(array $staff_ids)
    {
        $staff_ids = array_values(array_filter(array_map('absint', $staff_ids)));
        if (empty($staff_ids)) {
            return array();
        }
        global $wpdb;
        $placeholders = implode(',', array_fill(0, count($staff_ids), '%d'));
        $open_in      = "'wc-pending','wc-on-hold','wc-processing','wc-delivering','wc-grab-shipping'";
        $map          = array_fill_keys($staff_ids, 0);

        if (self::is_hpos_enabled()) {
            $orders_table = $wpdb->prefix . 'wc_orders';
            $meta_table   = $wpdb->prefix . 'wc_orders_meta';
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $orders_table)) !== $orders_table) {
                return $map;
            }
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT CAST(m.meta_value AS UNSIGNED) AS sid, COUNT(DISTINCT o.id) AS cnt
                 FROM {$orders_table} o
                 INNER JOIN {$meta_table} m ON m.order_id = o.id AND m.meta_key = %s
                 WHERE o.type = 'shop_order'
                   AND o.status IN ({$open_in})
                   AND CAST(m.meta_value AS UNSIGNED) IN ({$placeholders})
                 GROUP BY sid",
                array_merge(array(self::ORD_META_STAFF_ID), $staff_ids)
            ));
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT CAST(pm.meta_value AS UNSIGNED) AS sid, COUNT(DISTINCT p.ID) AS cnt
                 FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
                 WHERE p.post_type = 'shop_order'
                   AND p.post_status IN ({$open_in})
                   AND CAST(pm.meta_value AS UNSIGNED) IN ({$placeholders})
                 GROUP BY sid",
                array_merge(array(self::ORD_META_STAFF_ID), $staff_ids)
            ));
        }

        if (is_array($rows)) {
            foreach ($rows as $r) {
                $map[(int) $r->sid] = (int) $r->cnt;
            }
        }
        return $map;
    }

    /**
     * Batch count handled orders & care log entries per staff ID.
     *
     * @param array $staff_ids Staff user IDs.
     * @return array<int, array>
     */
    private static function get_batch_care_stats(array $staff_ids)
    {
        $staff_ids = array_values(array_filter(array_map('absint', $staff_ids)));
        $map       = array();
        foreach ($staff_ids as $sid) {
            $map[$sid] = array('logs' => 0, 'orders' => 0);
        }
        if (empty($staff_ids) || !self::ensure_care_table_ready()) {
            return $map;
        }
        global $wpdb;
        $table        = self::get_care_logs_table();
        $placeholders = implode(',', array_fill(0, count($staff_ids), '%d'));

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT staff_id, COUNT(*) AS log_cnt, COUNT(DISTINCT order_id) AS ord_cnt
             FROM {$table}
             WHERE staff_id IN ({$placeholders})
             GROUP BY staff_id",
            $staff_ids
        ));
        if (is_array($rows)) {
            foreach ($rows as $r) {
                $map[(int) $r->staff_id] = array(
                    'logs'   => (int) $r->log_cnt,
                    'orders' => (int) $r->ord_cnt,
                );
            }
        }
        return $map;
    }

    /**
     * Count customers who currently have no assigned staff.
     *
     * @return int
     */
    public static function count_unassigned_customers()
    {
        global $wpdb;
        $cap_key = $wpdb->prefix . 'capabilities';

        $clauses = array("cap.meta_key = %s", "cap.meta_value LIKE %s");
        $params  = array(self::CUST_META_STAFF, $cap_key, '%"' . $wpdb->esc_like('customer') . '"%');
        foreach (self::get_protected_roles() as $protected) {
            $clauses[] = 'cap.meta_value NOT LIKE %s';
            $params[]  = '%"' . $wpdb->esc_like($protected) . '"%';
        }
        $where_cap = implode(' AND ', $clauses);

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT u.ID)
             FROM {$wpdb->users} u
             INNER JOIN {$wpdb->usermeta} cap ON cap.user_id = u.ID
             LEFT JOIN {$wpdb->usermeta} st ON st.user_id = u.ID AND st.meta_key = %s
             WHERE {$where_cap}
               AND (st.meta_value IS NULL OR st.meta_value = '' OR st.meta_value = '0')",
            array_merge(array(self::CUST_META_STAFF), array_slice($params, 1))
        ));
    }

    /**
     * Build KPI summary and filtered staff rows.
     *
     * @param array $args Search/filter args.
     * @return array
     */
    private function query_staff(array $args = array())
    {
        $search = isset($args['search']) ? strtolower(trim(sanitize_text_field((string) $args['search']))) : '';
        $filter = isset($args['filter']) ? sanitize_key((string) $args['filter']) : 'all';

        $users = get_users(array(
            'role'         => self::ROLE_SLUG,
            'role__not_in' => self::get_protected_roles(),
            'orderby'      => 'ID',
            'order'        => 'DESC',
            'number'       => 500,
        ));

        $pure_users = array();
        $ids        = array();
        foreach ($users as $u) {
            if (self::get_pure_staff($u)) {
                $pure_users[] = $u;
                $ids[]        = (int) $u->ID;
            }
        }

        $cust_counts = self::get_batch_customer_counts($ids);
        $open_orders = self::get_batch_open_order_counts($ids);
        $care_stats  = self::get_batch_care_stats($ids);

        $tz           = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
        $total_staff  = count($pure_users);
        $accepting_n  = 0;
        $total_custs  = 0;
        $total_logs   = 0;
        $items        = array();

        foreach ($pure_users as $u) {
            $uid       = (int) $u->ID;
            $name      = self::resolve_user_display_name($u);
            $phone     = trim((string) get_user_meta($uid, self::META_PHONE, true));
            $title     = trim((string) get_user_meta($uid, self::META_TITLE, true));
            $note      = trim((string) get_user_meta($uid, self::META_NOTE, true));
            $is_locked = (get_user_meta($uid, self::META_LOCK, true) === 'yes');
            $accepting = (get_user_meta($uid, self::META_ACCEPTING, true) !== '0');

            $cc = isset($cust_counts[$uid]) ? $cust_counts[$uid] : 0;
            $oo = isset($open_orders[$uid]) ? $open_orders[$uid] : 0;
            $cs = isset($care_stats[$uid]) ? $care_stats[$uid] : array('logs' => 0, 'orders' => 0);

            if (!$is_locked && $accepting) {
                $accepting_n++;
            }
            $total_custs += $cc;
            $total_logs  += $cs['logs'];

            if ($filter === 'accepting' && ($is_locked || !$accepting)) {
                continue;
            }
            if ($filter === 'paused' && ($is_locked || $accepting)) {
                continue;
            }
            if ($filter === 'locked' && !$is_locked) {
                continue;
            }

            if ($search !== '') {
                $hay = strtolower($uid . ' ' . $name . ' ' . $u->user_login . ' ' . $u->user_email . ' ' . $phone . ' ' . $title);
                if (strpos($hay, $search) === false) {
                    continue;
                }
            }

            $reg_dt   = date_create_immutable_from_format('Y-m-d H:i:s', (string) $u->user_registered, new DateTimeZone('UTC'));
            $reg_date = $reg_dt ? $reg_dt->setTimezone($tz)->format('d/m/Y') : '';
            $reg_time = $reg_dt ? $reg_dt->setTimezone($tz)->format('H:i') : '';

            $items[] = array(
                'id'             => $uid,
                'avatar'         => get_avatar_url($uid, array('size' => 72)),
                'fullName'       => $name,
                'username'       => (string) $u->user_login,
                'email'          => (string) $u->user_email,
                'phone'          => $phone,
                'title'          => $title !== '' ? $title : __('Nhân viên CSKH', 'lx-landing'),
                'rawTitle'       => $title,
                'adminNote'      => $note,
                'isLocked'       => $is_locked,
                'accepting'      => $accepting,
                'customersCount' => $cc,
                'openOrders'     => $oo,
                'handledOrders'  => $cs['orders'],
                'careLogsCount'  => $cs['logs'],
                'regDate'        => $reg_date,
                'regTime'        => $reg_time,
            );
        }

        return array(
            'items' => $items,
            'kpis'  => array(
                'totalStaff'         => $total_staff,
                'acceptingStaff'     => $accepting_n,
                'assignedCustomers'  => $total_custs,
                'totalCareLogs'      => $total_logs,
                'unassignedCustomers'=> self::count_unassigned_customers(),
            ),
        );
    }

    /**
     * AJAX: List staff + KPIs + rules.
     */
    public function ajax_list_staff()
    {
        $this->guard_ajax();
        $search = isset($_POST['search']) ? wp_unslash($_POST['search']) : '';
        $filter = isset($_POST['filter']) ? wp_unslash($_POST['filter']) : 'all';

        $data = $this->query_staff(array('search' => $search, 'filter' => $filter));
        $data['rules'] = self::get_assign_settings();
        wp_send_json_success($data);
    }

    /**
     * AJAX: Staff detail drawer (profile, assigned customers, recent care logs).
     */
    public function ajax_staff_detail()
    {
        $this->guard_ajax();
        $user_id = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
        $user    = self::get_pure_staff($user_id);
        if (!$user) {
            wp_send_json_error(array('message' => __('Không tìm thấy nhân viên hợp lệ.', 'lx-landing')), 404);
        }

        $customers = array();
        $cust_users = get_users(array(
            'role'       => 'customer',
            'meta_key'   => self::CUST_META_STAFF,
            'meta_value' => $user_id,
            'number'     => 30,
            'orderby'    => 'ID',
            'order'      => 'DESC',
        ));
        foreach ($cust_users as $cu) {
            $customers[] = array(
                'id'    => (int) $cu->ID,
                'name'  => self::resolve_user_display_name($cu),
                'phone' => (string) get_user_meta($cu->ID, 'billing_phone', true),
                'email' => (string) $cu->user_email,
            );
        }

        $logs = array();
        if (self::ensure_care_table_ready()) {
            global $wpdb;
            $table  = self::get_care_logs_table();
            $labels = self::get_action_type_labels();
            $rows   = $wpdb->get_results($wpdb->prepare(
                "SELECT id, order_id, action_type, note, created_at FROM {$table} WHERE staff_id = %d ORDER BY id DESC LIMIT 25",
                $user_id
            ));
            foreach ($rows as $r) {
                $atype  = (string) $r->action_type;
                $logs[] = array(
                    'id'          => (int) $r->id,
                    'orderId'     => (int) $r->order_id,
                    'actionType'  => $atype,
                    'actionLabel' => isset($labels[$atype]) ? $labels[$atype] : $atype,
                    'note'        => (string) $r->note,
                    'time'        => mysql2date('d/m/Y H:i', $r->created_at),
                );
            }
        }

        wp_send_json_success(array(
            'staff' => array(
                'id'        => $user_id,
                'avatar'    => get_avatar_url($user_id, array('size' => 96)),
                'fullName'  => self::resolve_user_display_name($user),
                'username'  => (string) $user->user_login,
                'email'     => (string) $user->user_email,
                'phone'     => (string) get_user_meta($user_id, self::META_PHONE, true),
                'title'     => (string) get_user_meta($user_id, self::META_TITLE, true),
                'accepting' => (get_user_meta($user_id, self::META_ACCEPTING, true) !== '0'),
                'isLocked'  => (get_user_meta($user_id, self::META_LOCK, true) === 'yes'),
                'adminNote' => (string) get_user_meta($user_id, self::META_NOTE, true),
            ),
            'customers' => $customers,
            'logs'      => $logs,
        ));
    }

    /**
     * AJAX: Create or update a pure `lx_staff` member.
     */
    public function ajax_save_staff()
    {
        $this->guard_ajax();

        $user_id   = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
        $full_name = isset($_POST['full_name']) ? sanitize_text_field(wp_unslash($_POST['full_name'])) : '';
        $email     = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $phone     = isset($_POST['phone']) ? sanitize_text_field(wp_unslash($_POST['phone'])) : '';
        $title     = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';
        $accepting = !empty($_POST['accepting']) ? '1' : '0';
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
            $existing = self::get_pure_staff($user_id);
            if (!$existing) {
                wp_send_json_error(array('message' => __('Không tìm thấy nhân viên hợp lệ.', 'lx-landing')), 404);
            }
            $email_owner = email_exists($email);
            if ($email_owner && (int) $email_owner !== $user_id) {
                wp_send_json_error(array('message' => __('Email này đã thuộc về tài khoản khác.', 'lx-landing')), 409);
            }

            $update = array(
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
                $update['user_pass'] = $password;
            }
            $res = wp_update_user($update);
            if (is_wp_error($res)) {
                wp_send_json_error(array('message' => $res->get_error_message()), 400);
            }
        } else {
            if (email_exists($email)) {
                wp_send_json_error(array('message' => __('Email này đã được sử dụng trong hệ thống.', 'lx-landing')), 409);
            }
            $email_parts = explode('@', $email);
            $base_login  = sanitize_user('nv_' . $email_parts[0], true);
            if ($base_login === '' || $base_login === 'nv_') {
                $base_login = 'nhanvien';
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
                'role'         => self::ROLE_SLUG,
            ));
            if (is_wp_error($created)) {
                wp_send_json_error(array('message' => $created->get_error_message()), 400);
            }
            $user_id = (int) $created;
        }

        update_user_meta($user_id, self::META_PHONE, $phone);
        update_user_meta($user_id, self::META_TITLE, $title);
        update_user_meta($user_id, self::META_ACCEPTING, $accepting);
        update_user_meta($user_id, self::META_NOTE, $note);

        wp_send_json_success(array('userId' => $user_id));
    }

    /**
     * AJAX: Toggle whether staff receives auto-assignments.
     */
    public function ajax_toggle_accepting()
    {
        $this->guard_ajax();
        $user_id   = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
        $accepting = !empty($_POST['accepting']) ? '1' : '0';
        if (!self::get_pure_staff($user_id)) {
            wp_send_json_error(array('message' => __('Nhân viên không hợp lệ.', 'lx-landing')), 404);
        }
        update_user_meta($user_id, self::META_ACCEPTING, $accepting);
        wp_send_json_success(array('accepting' => ($accepting === '1')));
    }

    /**
     * AJAX: Lock or unlock a staff account.
     */
    public function ajax_toggle_lock()
    {
        $this->guard_ajax();
        $user_id = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
        $lock    = !empty($_POST['lock']);
        if (!self::get_pure_staff($user_id)) {
            wp_send_json_error(array('message' => __('Nhân viên không hợp lệ.', 'lx-landing')), 404);
        }

        if ($lock) {
            update_user_meta($user_id, self::META_LOCK, 'yes');
            if (class_exists('WP_Session_Tokens')) {
                WP_Session_Tokens::get_instance($user_id)->destroy_all();
            }
        } else {
            delete_user_meta($user_id, self::META_LOCK);
        }
        wp_send_json_success(array('isLocked' => $lock));
    }

    /**
     * AJAX: Delete a pure staff account.
     */
    public function ajax_delete_staff()
    {
        $this->guard_ajax();
        $user_id = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
        if ($user_id === get_current_user_id() || !self::get_pure_staff($user_id)) {
            wp_send_json_error(array('message' => __('Không thể xóa tài khoản này.', 'lx-landing')), 400);
        }

        require_once ABSPATH . 'wp-admin/includes/user.php';
        if (!wp_delete_user($user_id)) {
            wp_send_json_error(array('message' => __('Xóa nhân viên thất bại.', 'lx-landing')), 500);
        }

        // Clear customer assignments pointing to deleted staff so they can be reassigned
        global $wpdb;
        $wpdb->delete($wpdb->usermeta, array('meta_key' => self::CUST_META_STAFF, 'meta_value' => (string) $user_id));

        wp_send_json_success(array('userId' => $user_id));
    }

    /**
     * AJAX: Save simple auto-assignment rules.
     */
    public function ajax_save_rules()
    {
        $this->guard_ajax();
        $current = self::get_assign_settings();
        $mode    = isset($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : 'round_robin';
        if (!in_array($mode, array('round_robin', 'least_customers', 'least_orders'), true)) {
            $mode = 'round_robin';
        }

        $updated = array(
            'enabled'            => !empty($_POST['enabled']) ? 1 : 0,
            'mode'               => $mode,
            'assign_on_register' => !empty($_POST['assign_on_register']) ? 1 : 0,
            'assign_on_order'    => !empty($_POST['assign_on_order']) ? 1 : 0,
            'last_staff_id'      => (int) $current['last_staff_id'],
        );
        update_option(self::OPT_ASSIGN, $updated, false);

        wp_send_json_success(array('rules' => $updated));
    }

    /**
     * AJAX: Auto-assign all unassigned customers according to the active rule.
     */
    public function ajax_batch_auto_assign()
    {
        $this->guard_ajax();
        $candidates = self::get_staff_options(true);
        if (empty($candidates)) {
            wp_send_json_error(array('message' => __('Chưa có nhân viên nào đang bật nhận khách.', 'lx-landing')), 400);
        }

        global $wpdb;
        $cap_key = $wpdb->prefix . 'capabilities';
        $clauses = array("cap.meta_key = %s", "cap.meta_value LIKE %s");
        $params  = array(self::CUST_META_STAFF, $cap_key, '%"' . $wpdb->esc_like('customer') . '"%');
        foreach (self::get_protected_roles() as $protected) {
            $clauses[] = 'cap.meta_value NOT LIKE %s';
            $params[]  = '%"' . $wpdb->esc_like($protected) . '"%';
        }
        $where_cap = implode(' AND ', $clauses);

        $unassigned_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT u.ID
             FROM {$wpdb->users} u
             INNER JOIN {$wpdb->usermeta} cap ON cap.user_id = u.ID
             LEFT JOIN {$wpdb->usermeta} st ON st.user_id = u.ID AND st.meta_key = %s
             WHERE {$where_cap}
               AND (st.meta_value IS NULL OR st.meta_value = '' OR st.meta_value = '0')
             ORDER BY u.ID ASC
             LIMIT 500",
            array_merge(array(self::CUST_META_STAFF), array_slice($params, 1))
        ));

        $settings = self::get_assign_settings();
        $assigned = 0;
        foreach ((array) $unassigned_ids as $cid) {
            $sid = self::pick_staff_for_assignment($settings['mode']);
            if ($sid > 0 && self::assign_staff_to_customer((int) $cid, $sid, get_current_user_id())) {
                $assigned++;
            }
        }

        wp_send_json_success(array(
            'assigned'   => $assigned,
            'unassigned' => self::count_unassigned_customers(),
        ));
    }

    /**
     * AJAX: List order care logs across the system (filterable by staff, action_type, search).
     */
    public function ajax_list_care_logs()
    {
        $this->guard_ajax();
        if (!self::ensure_care_table_ready()) {
            wp_send_json_success(array('items' => array(), 'total' => 0, 'paged' => 1, 'totalPages' => 1));
        }

        global $wpdb;
        $table       = self::get_care_logs_table();
        $staff_id    = isset($_POST['staff_id']) ? absint($_POST['staff_id']) : 0;
        $action_type = isset($_POST['action_type']) ? sanitize_key(wp_unslash($_POST['action_type'])) : '';
        $search      = isset($_POST['search']) ? trim(sanitize_text_field(wp_unslash($_POST['search']))) : '';
        $paged       = isset($_POST['paged']) ? max(1, absint($_POST['paged'])) : 1;
        $per_page    = 25;

        $where  = array('1=1');
        $params = array();

        if ($staff_id > 0) {
            $where[]  = 'staff_id = %d';
            $params[] = $staff_id;
        }
        if ($action_type !== '') {
            $where[]  = 'action_type = %s';
            $params[] = $action_type;
        }
        if ($search !== '') {
            $like = '%' . $wpdb->esc_like($search) . '%';
            if (preg_match('/^#?(\d+)$/', $search, $m)) {
                $where[]  = '(order_id = %d OR note LIKE %s OR staff_name LIKE %s)';
                $params[] = (int) $m[1];
                $params[] = $like;
                $params[] = $like;
            } else {
                $where[]  = '(note LIKE %s OR staff_name LIKE %s)';
                $params[] = $like;
                $params[] = $like;
            }
        }

        $where_sql   = implode(' AND ', $where);
        $count_sql   = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
        $total_items = (int) (!empty($params) ? $wpdb->get_var($wpdb->prepare($count_sql, $params)) : $wpdb->get_var($count_sql));
        $total_pages = max(1, (int) ceil($total_items / $per_page));
        $paged       = min($paged, $total_pages);
        $offset      = ($paged - 1) * $per_page;

        $list_sql = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
        $rows     = $wpdb->get_results($wpdb->prepare($list_sql, array_merge($params, array($per_page, $offset))));
        $labels   = self::get_action_type_labels();
        $use_hpos = self::is_hpos_enabled();

        $items = array();
        if (is_array($rows)) {
            foreach ($rows as $r) {
                $oid    = (int) $r->order_id;
                $atype  = (string) $r->action_type;
                $cust_name = '';
                if ((int) $r->customer_id > 0) {
                    $cust_name = self::resolve_user_display_name((int) $r->customer_id);
                }
                $items[] = array(
                    'id'           => (int) $r->id,
                    'orderId'      => $oid,
                    'orderUrl'     => $oid > 0 ? ($use_hpos ? admin_url('admin.php?page=wc-orders&action=edit&id=' . $oid) : admin_url('post.php?post=' . $oid . '&action=edit')) : '',
                    'customerId'   => (int) $r->customer_id,
                    'customerName' => $cust_name,
                    'staffId'      => (int) $r->staff_id,
                    'staffName'    => (string) $r->staff_name,
                    'actionType'   => $atype,
                    'actionLabel'  => isset($labels[$atype]) ? $labels[$atype] : $atype,
                    'note'         => (string) $r->note,
                    'time'         => mysql2date('d/m/Y H:i', $r->created_at),
                );
            }
        }

        wp_send_json_success(array(
            'items'      => $items,
            'total'      => $total_items,
            'paged'      => $paged,
            'totalPages' => $total_pages,
        ));
    }

    /**
     * Render Staff Management admin page.
     */
    public function render_admin_page()
    {
        if (!current_user_can('manage_options')) {
            wp_die(self::esc(__('Bạn không có quyền truy cập trang này.', 'lx-landing')));
        }

        $initial = $this->query_staff();
        $rules   = self::get_assign_settings();
        $kpis    = $initial['kpis'];
        ?>
        <div class="wrap lx-stf-wrap" id="lx-staff-app"
             data-initial="<?php echo self::esc(wp_json_encode(array('items' => $initial['items'], 'kpis' => $kpis, 'rules' => $rules), JSON_UNESCAPED_UNICODE)); ?>">
            <h1 class="wp-heading-inline"><?php echo self::esc(__('Quản lý Nhân viên & Phân công', 'lx-landing')); ?></h1>
            <button type="button" class="page-title-action lx-stf-add-trigger" id="lx-stf-open-add">
                + <?php echo self::esc(__('Thêm nhân viên', 'lx-landing')); ?>
            </button>

            <!-- KPI Cards -->
            <div class="lx-stf-kpi-grid">
                <div class="lx-stf-kpi-card">
                    <div class="lx-stf-kpi-label"><?php echo self::esc(__('Tổng nhân viên (Role riêng)', 'lx-landing')); ?></div>
                    <div class="lx-stf-kpi-value" id="lx-stf-kpi-total"><?php echo (int) $kpis['totalStaff']; ?></div>
                    <div class="lx-stf-kpi-sub"><?php echo self::esc(__('Tách biệt với User mặc định WP', 'lx-landing')); ?></div>
                </div>
                <div class="lx-stf-kpi-card">
                    <div class="lx-stf-kpi-label"><?php echo self::esc(__('Đang nhận phân công', 'lx-landing')); ?></div>
                    <div class="lx-stf-kpi-value is-green" id="lx-stf-kpi-accepting"><?php echo (int) $kpis['acceptingStaff']; ?></div>
                    <div class="lx-stf-kpi-sub"><?php echo self::esc(__('Sẵn sàng nhận khách & đơn mới', 'lx-landing')); ?></div>
                </div>
                <div class="lx-stf-kpi-card">
                    <div class="lx-stf-kpi-label"><?php echo self::esc(__('Khách đang phụ trách', 'lx-landing')); ?></div>
                    <div class="lx-stf-kpi-value is-blue" id="lx-stf-kpi-custs"><?php echo (int) $kpis['assignedCustomers']; ?></div>
                    <div class="lx-stf-kpi-sub">
                        <?php echo self::esc(__('Chưa phân công:', 'lx-landing')); ?>
                        <strong id="lx-stf-kpi-unassigned"><?php echo (int) $kpis['unassignedCustomers']; ?></strong>
                    </div>
                </div>
                <div class="lx-stf-kpi-card">
                    <div class="lx-stf-kpi-label"><?php echo self::esc(__('Nhật ký xử lý đơn hàng', 'lx-landing')); ?></div>
                    <div class="lx-stf-kpi-value is-navy" id="lx-stf-kpi-logs"><?php echo (int) $kpis['totalCareLogs']; ?></div>
                    <div class="lx-stf-kpi-sub"><?php echo self::esc(__('Lượt xử lý & chăm sóc đã ghi nhận', 'lx-landing')); ?></div>
                </div>
            </div>

            <!-- Auto-assignment Rules Bar -->
            <div class="lx-stf-rules-card">
                <div class="lx-stf-rules-head">
                    <div>
                        <h3><?php echo self::esc(__('Quy tắc Tự phân công Chăm sóc Khách hàng & Đơn hàng', 'lx-landing')); ?></h3>
                        <p><?php echo self::esc(__('Tự động gán nhân viên cho khách mới và tự động gắn nhân viên đang chăm sóc vào đơn hàng khi khách phát sinh đơn mới.', 'lx-landing')); ?></p>
                    </div>
                    <button type="button" class="button lx-stf-btn-outline" id="lx-stf-batch-assign-btn">
                        <span class="dashicons dashicons-randomize"></span>
                        <span><?php echo self::esc(__('Phân công ngay khách chưa có NV', 'lx-landing')); ?> (<span id="lx-stf-unassigned-badge"><?php echo (int) $kpis['unassignedCustomers']; ?></span>)</span>
                    </button>
                </div>
                <form id="lx-stf-rules-form" class="lx-stf-rules-grid">
                    <label class="lx-stf-check">
                        <input type="checkbox" id="lx-rule-enabled" <?php checked($rules['enabled'], 1); ?>>
                        <span><strong><?php echo self::esc(__('Bật tự động phân công', 'lx-landing')); ?></strong></span>
                    </label>

                    <div class="lx-stf-rule-field">
                        <label for="lx-rule-mode"><?php echo self::esc(__('Quy tắc chia:', 'lx-landing')); ?></label>
                        <select id="lx-rule-mode" class="lx-stf-select">
                            <option value="round_robin" <?php selected($rules['mode'], 'round_robin'); ?>><?php echo self::esc(__('Xoay vòng lần lượt (Round-Robin)', 'lx-landing')); ?></option>
                            <option value="least_customers" <?php selected($rules['mode'], 'least_customers'); ?>><?php echo self::esc(__('Nhân viên ít khách nhất', 'lx-landing')); ?></option>
                            <option value="least_orders" <?php selected($rules['mode'], 'least_orders'); ?>><?php echo self::esc(__('Nhân viên ít đơn đang xử lý nhất', 'lx-landing')); ?></option>
                        </select>
                    </div>

                    <label class="lx-stf-check">
                        <input type="checkbox" id="lx-rule-on-reg" <?php checked($rules['assign_on_register'], 1); ?>>
                        <span><?php echo self::esc(__('Phân công khi khách đăng ký mới', 'lx-landing')); ?></span>
                    </label>

                    <label class="lx-stf-check">
                        <input type="checkbox" id="lx-rule-on-order" <?php checked($rules['assign_on_order'], 1); ?>>
                        <span><?php echo self::esc(__('Tự gắn vào đơn hàng mới', 'lx-landing')); ?></span>
                    </label>

                    <button type="submit" class="button button-primary" id="lx-rule-save-btn"><?php echo self::esc(__('Lưu quy tắc', 'lx-landing')); ?></button>
                </form>
            </div>

            <!-- Main Tabs -->
            <div class="lx-stf-tabs">
                <button type="button" class="lx-stf-tab is-active" data-tab="staff"><?php echo self::esc(__('Danh sách Nhân viên', 'lx-landing')); ?></button>
                <button type="button" class="lx-stf-tab" data-tab="logs"><?php echo self::esc(__('Nhật ký xử lý & Chăm sóc đơn hàng', 'lx-landing')); ?></button>
            </div>

            <!-- Panel 1: Staff List -->
            <div class="lx-stf-card lx-stf-panel is-active" data-panel="staff">
                <div class="lx-stf-toolbar">
                    <div class="lx-stf-toolbar-left">
                        <div class="lx-stf-search-box">
                            <span class="dashicons dashicons-search"></span>
                            <input type="search" id="lx-stf-search" placeholder="<?php echo self::esc(__('Tìm theo tên, SĐT, email, chức vụ...', 'lx-landing')); ?>">
                        </div>
                        <select id="lx-stf-filter" class="lx-stf-select">
                            <option value="all"><?php echo self::esc(__('Tất cả nhân viên', 'lx-landing')); ?></option>
                            <option value="accepting"><?php echo self::esc(__('Đang nhận phân công', 'lx-landing')); ?></option>
                            <option value="paused"><?php echo self::esc(__('Tạm dừng nhận mới', 'lx-landing')); ?></option>
                            <option value="locked"><?php echo self::esc(__('Đang tạm khóa', 'lx-landing')); ?></option>
                        </select>
                    </div>
                    <button type="button" class="button lx-stf-btn-outline" id="lx-stf-refresh" title="<?php echo self::esc(__('Làm mới', 'lx-landing')); ?>">
                        <span class="dashicons dashicons-update"></span>
                    </button>
                </div>

                <div class="lx-stf-table-wrap">
                    <table class="lx-stf-table">
                        <thead>
                            <tr>
                                <th><?php echo self::esc(__('Nhân viên', 'lx-landing')); ?></th>
                                <th><?php echo self::esc(__('Liên hệ', 'lx-landing')); ?></th>
                                <th><?php echo self::esc(__('Khách phụ trách', 'lx-landing')); ?></th>
                                <th><?php echo self::esc(__('Đơn hàng & Xử lý', 'lx-landing')); ?></th>
                                <th><?php echo self::esc(__('Nhận phân công', 'lx-landing')); ?></th>
                                <th><?php echo self::esc(__('Ngày tạo', 'lx-landing')); ?></th>
                                <th class="col-actions"><?php echo self::esc(__('Thao tác', 'lx-landing')); ?></th>
                            </tr>
                        </thead>
                        <tbody id="lx-stf-tbody"></tbody>
                    </table>
                </div>
            </div>

            <!-- Panel 2: Care Logs -->
            <div class="lx-stf-card lx-stf-panel" data-panel="logs" style="display:none;">
                <div class="lx-stf-toolbar">
                    <div class="lx-stf-toolbar-left">
                        <div class="lx-stf-search-box">
                            <span class="dashicons dashicons-search"></span>
                            <input type="search" id="lx-log-search" placeholder="<?php echo self::esc(__('Tìm theo #mã đơn, nội dung chăm sóc...', 'lx-landing')); ?>">
                        </div>
                        <select id="lx-log-staff" class="lx-stf-select">
                            <option value="0"><?php echo self::esc(__('Tất cả nhân viên', 'lx-landing')); ?></option>
                        </select>
                        <select id="lx-log-type" class="lx-stf-select">
                            <option value=""><?php echo self::esc(__('Mọi loại thao tác', 'lx-landing')); ?></option>
                            <?php foreach (self::get_action_type_labels() as $k => $lbl) : ?>
                                <option value="<?php echo self::esc($k); ?>"><?php echo self::esc($lbl); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="button" class="button lx-stf-btn-outline" id="lx-log-refresh" title="<?php echo self::esc(__('Làm mới', 'lx-landing')); ?>">
                        <span class="dashicons dashicons-update"></span>
                    </button>
                </div>

                <div class="lx-stf-table-wrap">
                    <table class="lx-stf-table">
                        <thead>
                            <tr>
                                <th><?php echo self::esc(__('Thời gian', 'lx-landing')); ?></th>
                                <th><?php echo self::esc(__('Đơn hàng', 'lx-landing')); ?></th>
                                <th><?php echo self::esc(__('Người xử lý', 'lx-landing')); ?></th>
                                <th><?php echo self::esc(__('Loại thao tác', 'lx-landing')); ?></th>
                                <th><?php echo self::esc(__('Nội dung xử lý / Chăm sóc', 'lx-landing')); ?></th>
                            </tr>
                        </thead>
                        <tbody id="lx-log-tbody"></tbody>
                    </table>
                </div>

                <div class="lx-stf-footer">
                    <div id="lx-log-showing"></div>
                    <div class="lx-stf-pagination" id="lx-log-pagination"></div>
                </div>
            </div>

            <div class="lx-stf-toast-wrap" id="lx-stf-toast-wrap"></div>

            <!-- Slide-over Staff Detail Drawer -->
            <div class="lx-stf-drawer-backdrop" id="lx-stf-drawer-backdrop"></div>
            <aside class="lx-stf-drawer" id="lx-stf-drawer" aria-hidden="true">
                <div class="lx-stf-drawer-head">
                    <div class="lx-stf-drawer-user">
                        <img src="" alt="" id="lx-stf-dr-avatar" class="lx-stf-drawer-avatar">
                        <div>
                            <h2 id="lx-stf-dr-name"></h2>
                            <div class="lx-stf-drawer-sub" id="lx-stf-dr-sub"></div>
                        </div>
                    </div>
                    <button type="button" class="lx-stf-drawer-close" id="lx-stf-dr-close">&times;</button>
                </div>

                <div class="lx-stf-drawer-tabs">
                    <button type="button" class="lx-stf-dr-tab is-active" data-tab="profile"><?php echo self::esc(__('Hồ sơ & Sửa nhanh', 'lx-landing')); ?></button>
                    <button type="button" class="lx-stf-dr-tab" data-tab="customers"><?php echo self::esc(__('Khách phụ trách', 'lx-landing')); ?></button>
                    <button type="button" class="lx-stf-dr-tab" data-tab="logs"><?php echo self::esc(__('Log xử lý', 'lx-landing')); ?></button>
                </div>

                <div class="lx-stf-drawer-body">
                    <div class="lx-stf-dr-panel is-active" data-panel="profile">
                        <form id="lx-stf-dr-form" class="lx-stf-form">
                            <input type="hidden" id="lx-stf-dr-id" value="0">
                            <div class="lx-stf-form-grid">
                                <div class="lx-stf-field">
                                    <label for="lx-stf-dr-fullname"><?php echo self::esc(__('Họ và tên', 'lx-landing')); ?></label>
                                    <input type="text" id="lx-stf-dr-fullname" required>
                                </div>
                                <div class="lx-stf-field">
                                    <label for="lx-stf-dr-phone"><?php echo self::esc(__('Số điện thoại', 'lx-landing')); ?></label>
                                    <input type="text" id="lx-stf-dr-phone">
                                </div>
                                <div class="lx-stf-field">
                                    <label for="lx-stf-dr-email"><?php echo self::esc(__('Email', 'lx-landing')); ?></label>
                                    <input type="email" id="lx-stf-dr-email" required>
                                </div>
                                <div class="lx-stf-field">
                                    <label for="lx-stf-dr-title"><?php echo self::esc(__('Chức vụ / Bộ phận', 'lx-landing')); ?></label>
                                    <input type="text" id="lx-stf-dr-title" placeholder="VD: CSKH, Sale Online">
                                </div>
                                <div class="lx-stf-field is-full">
                                    <label class="lx-stf-check">
                                        <input type="checkbox" id="lx-stf-dr-accepting" checked>
                                        <span><?php echo self::esc(__('Tham gia nhận tự phân công khách hàng & đơn hàng mới', 'lx-landing')); ?></span>
                                    </label>
                                </div>
                                <div class="lx-stf-field is-full">
                                    <label for="lx-stf-dr-password"><?php echo self::esc(__('Đặt mật khẩu mới (để trống nếu giữ nguyên)', 'lx-landing')); ?></label>
                                    <input type="password" id="lx-stf-dr-password" autocomplete="new-password">
                                </div>
                                <div class="lx-stf-field is-full">
                                    <label for="lx-stf-dr-note"><?php echo self::esc(__('Ghi chú nội bộ', 'lx-landing')); ?></label>
                                    <textarea id="lx-stf-dr-note" rows="3"></textarea>
                                </div>
                            </div>
                            <div class="lx-stf-form-actions">
                                <button type="submit" class="button button-primary" id="lx-stf-dr-save"><?php echo self::esc(__('Lưu thay đổi', 'lx-landing')); ?></button>
                                <button type="button" class="button" id="lx-stf-dr-lock"></button>
                                <button type="button" class="button lx-stf-btn-danger" id="lx-stf-dr-delete"><?php echo self::esc(__('Xóa nhân viên', 'lx-landing')); ?></button>
                            </div>
                        </form>
                    </div>

                    <div class="lx-stf-dr-panel" data-panel="customers" style="display:none;">
                        <div id="lx-stf-dr-customers-list" class="lx-stf-dr-list"></div>
                    </div>

                    <div class="lx-stf-dr-panel" data-panel="logs" style="display:none;">
                        <div id="lx-stf-dr-logs-list" class="lx-stf-dr-list"></div>
                    </div>
                </div>
            </aside>

            <!-- Add Staff Modal -->
            <div class="lx-stf-modal-overlay" id="lx-stf-add-modal" aria-hidden="true">
                <div class="lx-stf-modal">
                    <div class="lx-stf-modal-head">
                        <h3><?php echo self::esc(__('Thêm nhân viên mới', 'lx-landing')); ?></h3>
                        <button type="button" class="lx-stf-modal-close" id="lx-stf-add-close">&times;</button>
                    </div>
                    <form id="lx-stf-add-form" class="lx-stf-form">
                        <div class="lx-stf-form-grid">
                            <div class="lx-stf-field">
                                <label for="lx-stf-add-fullname"><?php echo self::esc(__('Họ và tên *', 'lx-landing')); ?></label>
                                <input type="text" id="lx-stf-add-fullname" required>
                            </div>
                            <div class="lx-stf-field">
                                <label for="lx-stf-add-phone"><?php echo self::esc(__('Số điện thoại', 'lx-landing')); ?></label>
                                <input type="text" id="lx-stf-add-phone">
                            </div>
                            <div class="lx-stf-field">
                                <label for="lx-stf-add-email"><?php echo self::esc(__('Email *', 'lx-landing')); ?></label>
                                <input type="email" id="lx-stf-add-email" required>
                            </div>
                            <div class="lx-stf-field">
                                <label for="lx-stf-add-title"><?php echo self::esc(__('Chức vụ', 'lx-landing')); ?></label>
                                <input type="text" id="lx-stf-add-title" placeholder="VD: Nhân viên CSKH">
                            </div>
                            <div class="lx-stf-field is-full">
                                <label for="lx-stf-add-password"><?php echo self::esc(__('Mật khẩu (để trống để tự sinh)', 'lx-landing')); ?></label>
                                <input type="password" id="lx-stf-add-password" autocomplete="new-password">
                            </div>
                            <div class="lx-stf-field is-full">
                                <label class="lx-stf-check">
                                    <input type="checkbox" id="lx-stf-add-accepting" checked>
                                    <span><?php echo self::esc(__('Tham gia nhận tự phân công ngay', 'lx-landing')); ?></span>
                                </label>
                            </div>
                        </div>
                        <div class="lx-stf-modal-foot">
                            <button type="button" class="button" id="lx-stf-add-cancel"><?php echo self::esc(__('Hủy', 'lx-landing')); ?></button>
                            <button type="submit" class="button button-primary" id="lx-stf-add-submit"><?php echo self::esc(__('Tạo nhân viên', 'lx-landing')); ?></button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }
}

LX_Admin_Staff_Dashboard::get_instance();
