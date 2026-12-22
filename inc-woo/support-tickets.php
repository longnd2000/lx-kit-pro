<?php
/**
 * LX Woo Customer Support Tickets (My Account Chat & Admin Inbox)
 *
 * Tính năng trao đổi dạng ticket giữa khách hàng và chủ shop trong My Account:
 * - Chọn sản phẩm đã mua (xác minh quyền sở hữu đơn hàng ở server) hoặc hỏi chung.
 * - Giới hạn ký tự nghiêm ngặt (tiêu đề <= 120, tin nhắn <= 500) cả client & server.
 * - Bảo mật đa lớp: chỉ plain-text (chống XSS), prepared SQL + bảng riêng,
 *   CSRF nonce, chống IDOR, giới hạn tần suất (rate-limit/anti-spam/chống trùng lặp).
 *
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Support_Tickets
{
    const ENDPOINT = 'support-tickets';
    const DB_VERSION = '1.1.0';
    const TABLE_TICKETS = 'lx_support_tickets';
    const TABLE_MESSAGES = 'lx_support_messages';

    const MAX_MESSAGE_LEN = 500;
    const MIN_MESSAGE_LEN = 2;
    const MAX_RAW_BYTES = 8192;

    const COOLDOWN_SECONDS = 5;
    const RATE_MSG_LIMIT = 15;
    const RATE_MSG_WINDOW = 600;
    const RATE_TICKET_LIMIT = 5;
    const RATE_TICKET_WINDOW = 3600;
    const MAX_OPEN_TICKETS = 10;
    const MAX_MESSAGES_PER_TICKET = 100;

    /**
     * Singleton instance.
     *
     * @var LX_Support_Tickets|null
     */
    private static $instance = null;

    /**
     * Get singleton instance.
     *
     * @return LX_Support_Tickets
     */
    public static function get_instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Safe HTML escape helper (UTF-8).
     *
     * @param mixed $value Input string.
     * @return string
     */
    public static function e($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Register all hooks.
     */
    public function __construct()
    {
        // Database & Rewrite Endpoint
        add_action('init', array($this, 'init_endpoint_and_db'), 10);
        add_filter('woocommerce_get_query_vars', array($this, 'add_query_vars'));

        // My Account Menu & Content
        add_filter('woocommerce_account_menu_items', array($this, 'add_account_menu_item'), 105);
        add_action('woocommerce_account_' . self::ENDPOINT . '_endpoint', array($this, 'render_account_endpoint'));
        add_action('woocommerce_account_dashboard', array($this, 'render_dashboard_quick_strip'), 15);

        // Frontend Assets
        add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_assets'), 30);

        // Customer AJAX Handlers (Logged-in users only, NO nopriv)
        add_action('wp_ajax_lx_ticket_list', array($this, 'ajax_customer_list'));
        add_action('wp_ajax_lx_ticket_detail', array($this, 'ajax_customer_detail'));
        add_action('wp_ajax_lx_ticket_create', array($this, 'ajax_customer_create'));
        add_action('wp_ajax_lx_ticket_reply', array($this, 'ajax_customer_reply'));
        add_action('wp_ajax_lx_ticket_close', array($this, 'ajax_customer_close'));

        // Admin Menu, Assets & AJAX Handlers
        if (is_admin()) {
            add_action('admin_menu', array($this, 'add_admin_menu'), 60);
            add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
            add_action('wp_ajax_lx_admin_ticket_list', array($this, 'ajax_admin_list'));
            add_action('wp_ajax_lx_admin_ticket_detail', array($this, 'ajax_admin_detail'));
            add_action('wp_ajax_lx_admin_ticket_reply', array($this, 'ajax_admin_reply'));
            add_action('wp_ajax_lx_admin_ticket_status', array($this, 'ajax_admin_status'));
            add_action('wp_ajax_lx_admin_ticket_live_check', array($this, 'ajax_admin_live_check'));
        }
    }

    /**
     * Preset ticket categories with built-in priority for admin triage.
     *
     * @return array
     */
    public static function get_categories()
    {
        return array(
            'order_issue' => array(
                'label'          => __('Đơn hàng / Giao nhận', 'lx-landing'),
                'icon'           => 'fa-solid fa-truck-fast',
                'priority'       => 'high',
                'priority_label' => __('Ưu tiên cao', 'lx-landing'),
            ),
            'warranty_return' => array(
                'label'          => __('Bảo hành / Đổi trả', 'lx-landing'),
                'icon'           => 'fa-solid fa-rotate-left',
                'priority'       => 'high',
                'priority_label' => __('Ưu tiên cao', 'lx-landing'),
            ),
            'payment_invoice' => array(
                'label'          => __('Thanh toán / Hóa đơn', 'lx-landing'),
                'icon'           => 'fa-solid fa-file-invoice-dollar',
                'priority'       => 'high',
                'priority_label' => __('Ưu tiên cao', 'lx-landing'),
            ),
            'usage_guide' => array(
                'label'          => __('Hướng dẫn sử dụng', 'lx-landing'),
                'icon'           => 'fa-solid fa-book-open',
                'priority'       => 'normal',
                'priority_label' => __('Bình thường', 'lx-landing'),
            ),
            'product_consult' => array(
                'label'          => __('Tư vấn sản phẩm', 'lx-landing'),
                'icon'           => 'fa-solid fa-circle-info',
                'priority'       => 'normal',
                'priority_label' => __('Bình thường', 'lx-landing'),
            ),
            'other' => array(
                'label'          => __('Yêu cầu khác', 'lx-landing'),
                'icon'           => 'fa-regular fa-comment-dots',
                'priority'       => 'low',
                'priority_label' => __('Thấp', 'lx-landing'),
            ),
        );
    }

    /**
     * Get full table names.
     *
     * @return array
     */
    private function get_tables()
    {
        global $wpdb;
        return array(
            'tickets'  => $wpdb->prefix . self::TABLE_TICKETS,
            'messages' => $wpdb->prefix . self::TABLE_MESSAGES,
        );
    }

    /**
     * Register My Account endpoint & create custom tables once.
     */
    public function init_endpoint_and_db()
    {
        add_rewrite_endpoint(self::ENDPOINT, EP_ROOT | EP_PAGES);

        if (!get_option('lx_flushed_support_tickets_endpoint')) {
            flush_rewrite_rules(false);
            update_option('lx_flushed_support_tickets_endpoint', 1);
        }

        if (get_option('lx_support_tickets_db_version') !== self::DB_VERSION) {
            $this->create_tables();
        }
    }

    /**
     * Create custom tables for tickets and messages.
     */
    private function create_tables()
    {
        global $wpdb;
        $tables = $this->get_tables();
        $charset_collate = $wpdb->get_charset_collate();

        $sql_tickets = "CREATE TABLE {$tables['tickets']} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            ticket_code varchar(24) NOT NULL DEFAULT '',
            user_id bigint(20) unsigned NOT NULL,
            order_id bigint(20) unsigned NOT NULL DEFAULT 0,
            product_id bigint(20) unsigned NOT NULL DEFAULT 0,
            product_name varchar(255) NOT NULL DEFAULT '',
            category varchar(40) NOT NULL DEFAULT 'other',
            priority varchar(20) NOT NULL DEFAULT 'normal',
            subject varchar(160) NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'open',
            unread_user tinyint(1) unsigned NOT NULL DEFAULT 0,
            unread_admin tinyint(1) unsigned NOT NULL DEFAULT 1,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY ticket_code (ticket_code),
            KEY user_status (user_id, status),
            KEY status_updated (status, updated_at),
            KEY priority_status (priority, status),
            KEY unread_admin (unread_admin)
        ) $charset_collate;";

        $sql_messages = "CREATE TABLE {$tables['messages']} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            ticket_id bigint(20) unsigned NOT NULL,
            sender_type varchar(20) NOT NULL DEFAULT 'customer',
            sender_id bigint(20) unsigned NOT NULL,
            message text NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY ticket_created (ticket_id, created_at)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql_tickets);
        dbDelta($sql_messages);

        update_option('lx_support_tickets_db_version', self::DB_VERSION);
    }

    /**
     * Register WooCommerce query var.
     *
     * @param array $vars Query vars.
     * @return array
     */
    public function add_query_vars($vars)
    {
        $vars[self::ENDPOINT] = self::ENDPOINT;
        return $vars;
    }

    /**
     * Insert Support Ticket link into My Account sidebar navigation.
     *
     * @param array $items Menu items.
     * @return array
     */
    public function add_account_menu_item($items)
    {
        $label = __('Hỗ trợ Ticket', 'lx-landing');
        $new_items = array();
        $inserted = false;

        foreach ($items as $key => $value) {
            if ($key === 'customer-logout') {
                $new_items[self::ENDPOINT] = $label;
                $inserted = true;
            }
            $new_items[$key] = $value;
        }

        if (!$inserted) {
            $new_items[self::ENDPOINT] = $label;
        }

        return $new_items;
    }

    /**
     * Static per-request cache for customer unread ticket counts.
     *
     * @var array
     */
    private static $customer_unread_cache = array();

    /**
     * Public helper to get unread shop replies for a customer (cached per request).
     *
     * @param int $user_id Customer ID (defaults to current logged-in user).
     * @return int
     */
    public static function get_unread_count_for_user($user_id = 0)
    {
        $uid = $user_id > 0 ? (int) $user_id : get_current_user_id();
        if ($uid <= 0) {
            return 0;
        }
        return self::get_instance()->get_customer_unread_count($uid);
    }

    /**
     * Count unread shop replies for a customer.
     *
     * @param int $user_id Customer ID.
     * @return int
     */
    private function get_customer_unread_count($user_id)
    {
        $user_id = (int) $user_id;
        if ($user_id <= 0) {
            return 0;
        }
        if (isset(self::$customer_unread_cache[$user_id])) {
            return self::$customer_unread_cache[$user_id];
        }

        global $wpdb;
        $tables = $this->get_tables();
        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tables['tickets']));
        if ($exists !== $tables['tickets']) {
            self::$customer_unread_cache[$user_id] = 0;
            return 0;
        }

        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$tables['tickets']} WHERE user_id = %d AND unread_user = 1",
            $user_id
        ));
        self::$customer_unread_cache[$user_id] = $count;
        return $count;
    }

    /**
     * Count unread customer tickets/replies for admin badge.
     *
     * @return int
     */
    private function get_admin_unread_count()
    {
        global $wpdb;
        $tables = $this->get_tables();
        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tables['tickets']));
        if ($exists !== $tables['tickets']) {
            return 0;
        }
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tables['tickets']} WHERE unread_admin = 1");
    }

    /**
     * Render compact support strip on My Account Dashboard.
     */
    public function render_dashboard_quick_strip()
    {
        if (!is_user_logged_in()) {
            return;
        }

        $user_id = get_current_user_id();
        $unread = $this->get_customer_unread_count($user_id);
        $ticket_url = wc_get_endpoint_url(self::ENDPOINT);
        ?>
        <div class="lx_dashboard_ticket_strip">
            <div class="lx_ticket_strip_info">
                <div class="lx_ticket_strip_icon">
                    <i class="fa-solid fa-comments"></i>
                </div>
                <div class="lx_ticket_strip_text">
                    <h4>
                        <?php echo self::e(__('Hỗ trợ sản phẩm đã mua', 'lx-landing')); ?>
                        <?php if ($unread > 0) : ?>
                            <span class="lx_ticket_unread_pill"><?php echo (int) $unread . ' ' . self::e(__('phản hồi mới', 'lx-landing')); ?></span>
                        <?php endif; ?>
                    </h4>
                    <p><?php echo self::e(__('Gửi câu hỏi hoặc trao đổi trực tiếp với chủ shop về đơn hàng và sản phẩm bạn đã mua.', 'lx-landing')); ?></p>
                </div>
            </div>
            <a href="<?php echo self::e($ticket_url); ?>" class="lx_ticket_strip_btn">
                <?php echo self::e(__('Mở Ticket hỗ trợ', 'lx-landing')); ?>
                <i class="fa-solid fa-arrow-right"></i>
            </a>
        </div>
        <?php
    }

    /**
     * Enqueue frontend JS only on the support-tickets endpoint.
     */
    public function enqueue_frontend_assets()
    {
        if (!function_exists('is_account_page') || !is_account_page()) {
            return;
        }
        if (!function_exists('is_wc_endpoint_url') || !is_wc_endpoint_url(self::ENDPOINT)) {
            return;
        }
        if (!is_user_logged_in()) {
            return;
        }

        $js_rel = 'assets/js/support-tickets.js';
        $js_path = LX_KIT_PRO_PATH . $js_rel;
        if (!file_exists($js_path)) {
            return;
        }

        if (wp_style_is('select2', 'registered')) {
            wp_enqueue_style('select2');
        }

        $deps = array('jquery');
        if (wp_script_is('selectWoo', 'registered')) {
            wp_enqueue_script('selectWoo');
            $deps[] = 'selectWoo';
        } elseif (wp_script_is('select2', 'registered')) {
            wp_enqueue_script('select2');
            $deps[] = 'select2';
        }

        wp_enqueue_script(
            'lx-support-tickets-js',
            LX_KIT_PRO_URL . $js_rel,
            $deps,
            (string) filemtime($js_path),
            true
        );

        wp_localize_script('lx-support-tickets-js', 'lxTicketConfig', array(
            'ajaxUrl'       => admin_url('admin-ajax.php'),
            'nonce'         => wp_create_nonce('lx_ticket_customer_nonce'),
            'maxMessageLen' => self::MAX_MESSAGE_LEN,
            'minMessageLen' => self::MIN_MESSAGE_LEN,
            'i18n'          => array(
                'loading'          => __('Đang tải...', 'lx-landing'),
                'emptyList'        => __('Bạn chưa có ticket hỗ trợ nào.', 'lx-landing'),
                'loadError'        => __('Không thể tải dữ liệu. Vui lòng thử lại.', 'lx-landing'),
                'categoryRequired' => __('Vui lòng chọn loại yêu cầu cần xử lý.', 'lx-landing'),
                'messageRequired'  => __('Nội dung cần từ 2 đến 500 ký tự.', 'lx-landing'),
                'confirmClose'     => __('Bạn chắc chắn muốn đóng ticket này? Sau khi đóng sẽ không thể gửi thêm tin nhắn.', 'lx-landing'),
                'shopLabel'        => __('Chủ shop', 'lx-landing'),
                'customerLabel'    => __('Bạn', 'lx-landing'),
                'generalSupport'   => __('Hỗ trợ chung', 'lx-landing'),
                'statusOpen'       => __('Chờ phản hồi', 'lx-landing'),
                'statusAnswered'   => __('Đã phản hồi', 'lx-landing'),
                'statusClosed'     => __('Đã đóng', 'lx-landing'),
                'closedNotice'     => __('Ticket đã được đóng. Nếu cần hỗ trợ thêm, vui lòng tạo ticket mới.', 'lx-landing'),
                'orderPrefix'      => __('Đơn #', 'lx-landing'),
                'searchPlaceholder'=> __('Tìm theo tên sản phẩm hoặc mã đơn...', 'lx-landing'),
                'noResults'        => __('Không tìm thấy sản phẩm đã mua phù hợp', 'lx-landing'),
                'sending'          => __('Đang gửi...', 'lx-landing'),
                'sendBtn'          => __('Gửi tin nhắn', 'lx-landing'),
                'createBtn'        => __('Gửi yêu cầu', 'lx-landing'),
            ),
        ));
    }

    /**
     * Get distinct products purchased by the current customer grouped by order.
     * Excludes wallet deposit/withdrawal synthetic orders and cancelled/failed/trash orders.
     *
     * @param int $user_id Customer ID.
     * @return array
     */
    private function get_customer_purchased_groups($user_id)
    {
        $user_id = (int) $user_id;
        if ($user_id <= 0 || !function_exists('wc_get_orders')) {
            return array();
        }

        $orders = wc_get_orders(array(
            'customer_id' => $user_id,
            'status'      => array('completed', 'processing', 'on-hold'),
            'limit'       => 50,
            'orderby'     => 'date',
            'order'       => 'DESC',
        ));

        if (empty($orders)) {
            return array();
        }

        $groups = array();

        foreach ($orders as $order) {
            if (!($order instanceof WC_Order)) {
                continue;
            }
            if ((int) $order->get_user_id() !== $user_id) {
                continue;
            }
            if ($order->get_meta('_is_wallet_deposit') === 'yes' || $order->get_meta('_is_wallet_withdrawal') === 'yes') {
                continue;
            }

            $order_id = (int) $order->get_id();
            $order_number = (string) $order->get_order_number();
            $date_obj = $order->get_date_created();
            $order_date = $date_obj ? $date_obj->date_i18n('d/m/Y') : '';
            $status_name = function_exists('wc_get_order_status_name') ? (string) wc_get_order_status_name($order->get_status()) : (string) $order->get_status();

            $order_items = array();
            $seen_products = array();

            foreach ($order->get_items() as $item) {
                if (!($item instanceof WC_Order_Item_Product)) {
                    continue;
                }
                $variation_id = (int) $item->get_variation_id();
                $product_id = $variation_id > 0 ? $variation_id : (int) $item->get_product_id();
                if ($product_id <= 0 || isset($seen_products[$product_id])) {
                    continue;
                }
                $seen_products[$product_id] = true;

                $product = $item->get_product();
                $thumb = wc_placeholder_img_src('thumbnail');
                if ($product && $product->get_image_id()) {
                    $img_url = wp_get_attachment_image_url($product->get_image_id(), 'thumbnail');
                    if ($img_url) {
                        $thumb = $img_url;
                    }
                }

                $clean_name = html_entity_decode(wp_strip_all_tags((string) $item->get_name()), ENT_QUOTES, 'UTF-8');

                $order_items[] = array(
                    'key'          => $order_id . ':' . $product_id,
                    'order_id'     => $order_id,
                    'order_number' => $order_number,
                    'order_date'   => $order_date,
                    'product_id'   => $product_id,
                    'product_name' => $clean_name,
                    'thumb'        => $thumb,
                );
            }

            if (!empty($order_items)) {
                $groups[] = array(
                    'order_id'     => $order_id,
                    'order_number' => $order_number,
                    'order_date'   => $order_date,
                    'status_name'  => $status_name,
                    'items'        => $order_items,
                );
            }
        }

        return $groups;
    }

    /**
     * Server-side ownership verification for a purchased product/order pair.
     *
     * @param int $user_id    Customer ID.
     * @param int $order_id   Order ID (0 for general inquiry).
     * @param int $product_id Product/Variation ID (0 for general inquiry).
     * @return array|WP_Error
     */
    private function verify_customer_purchase($user_id, $order_id, $product_id)
    {
        $user_id = (int) $user_id;
        $order_id = (int) $order_id;
        $product_id = (int) $product_id;

        if ($order_id === 0 && $product_id === 0) {
            return array(
                'order_id'     => 0,
                'product_id'   => 0,
                'product_name' => '',
            );
        }

        if ($order_id <= 0 || $product_id <= 0) {
            return new WP_Error('invalid_product', __('Thông tin sản phẩm đã mua không hợp lệ.', 'lx-landing'));
        }

        $order = wc_get_order($order_id);
        if (!$order || (int) $order->get_user_id() !== $user_id) {
            return new WP_Error('forbidden_order', __('Bạn không có quyền chọn đơn hàng này.', 'lx-landing'));
        }

        if (!in_array($order->get_status(), array('completed', 'processing', 'on-hold'), true)) {
            return new WP_Error('invalid_order_status', __('Trạng thái đơn hàng không hợp lệ để tạo ticket.', 'lx-landing'));
        }

        if ($order->get_meta('_is_wallet_deposit') === 'yes' || $order->get_meta('_is_wallet_withdrawal') === 'yes') {
            return new WP_Error('invalid_order_type', __('Đơn hàng này không hỗ trợ hỏi đáp sản phẩm.', 'lx-landing'));
        }

        foreach ($order->get_items() as $item) {
            if (!($item instanceof WC_Order_Item_Product)) {
                continue;
            }
            $item_product_id = (int) $item->get_product_id();
            $item_variation_id = (int) $item->get_variation_id();
            if ($product_id === $item_product_id || ($item_variation_id > 0 && $product_id === $item_variation_id)) {
                $clean_name = html_entity_decode(wp_strip_all_tags((string) $item->get_name()), ENT_QUOTES, 'UTF-8');
                return array(
                    'order_id'     => $order_id,
                    'product_id'   => $product_id,
                    'product_name' => mb_substr($clean_name, 0, 240, 'UTF-8'),
                );
            }
        }

        return new WP_Error('product_not_in_order', __('Sản phẩm được chọn không nằm trong đơn hàng này.', 'lx-landing'));
    }

    /**
     * Strictly sanitize plain-text user input and reject oversized/invalid payloads.
     *
     * @param mixed $raw       Raw input from request.
     * @param bool  $multiline Allow single/double newlines.
     * @return string|WP_Error
     */
    private function sanitize_plain_text($raw, $multiline = false)
    {
        if (!is_string($raw)) {
            return new WP_Error('invalid_type', __('Dữ liệu gửi lên không hợp lệ.', 'lx-landing'));
        }

        if (strlen($raw) > self::MAX_RAW_BYTES) {
            return new WP_Error('payload_too_large', __('Nội dung vượt quá dung lượng cho phép.', 'lx-landing'));
        }

        $text = wp_unslash($raw);
        $text = wp_check_invalid_utf8($text, true);
        $text = str_replace("\0", '', $text);
        $text = wp_strip_all_tags($text, false);

        // Strip ASCII control characters (keep \n and \r when multiline)
        if ($multiline) {
            $text = str_replace(array("\r\n", "\r"), "\n", $text);
            $text = preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', $text);
            $text = preg_replace("/\n{3,}/", "\n\n", $text);
        } else {
            $text = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $text);
            $text = preg_replace('/\s+/u', ' ', $text);
        }

        // Remove invisible zero-width & bidi override characters
        $text = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{FEFF}]/u', '', (string) $text);
        $text = trim((string) $text);

        return $text;
    }

    /**
     * Validate text length (UTF-8 character count).
     *
     * @param string $text    Sanitized text.
     * @param int    $min_len Minimum length.
     * @param int    $max_len Maximum length.
     * @param string $label   Field label in Vietnamese.
     * @return true|WP_Error
     */
    private function validate_length($text, $min_len, $max_len, $label)
    {
        $len = mb_strlen($text, 'UTF-8');
        if ($len < $min_len) {
            return new WP_Error(
                'too_short',
                $label . ' ' . __('cần tối thiểu', 'lx-landing') . ' ' . (int) $min_len . ' ' . __('ký tự.', 'lx-landing')
            );
        }
        if ($len > $max_len) {
            return new WP_Error(
                'too_long',
                $label . ' ' . __('không được vượt quá', 'lx-landing') . ' ' . (int) $max_len . ' ' . __('ký tự.', 'lx-landing')
            );
        }
        return true;
    }

    /**
     * Enforce per-user rate limits, cooldown, open ticket cap and duplicate detection.
     *
     * @param int    $user_id Customer ID.
     * @param string $action  'create' or 'reply'.
     * @param string $body    Message body for duplicate check.
     * @return true|WP_Error
     */
    private function check_customer_rate_limit($user_id, $action, $body = '')
    {
        $user_id = (int) $user_id;

        // 1. Cooldown between consecutive messages
        $cooldown_key = 'lx_tk_cd_' . $user_id;
        if (get_transient($cooldown_key)) {
            return new WP_Error('rate_cooldown', __('Bạn thao tác hơi nhanh, vui lòng đợi vài giây rồi thử lại.', 'lx-landing'));
        }

        // 2. Duplicate message spam guard (within 60s)
        if ($body !== '') {
            $dup_key = 'lx_tk_dup_' . $user_id;
            $body_hash = md5($body);
            if (get_transient($dup_key) === $body_hash) {
                return new WP_Error('duplicate_message', __('Bạn vừa gửi nội dung tương tự. Vui lòng chờ shop phản hồi.', 'lx-landing'));
            }
        }

        // 3. Message burst limit (15 msgs / 10 minutes)
        $msg_win_key = 'lx_tk_mw_' . $user_id;
        $msg_count = (int) get_transient($msg_win_key);
        if ($msg_count >= self::RATE_MSG_LIMIT) {
            return new WP_Error('rate_msg_limit', __('Bạn đã gửi quá nhiều tin nhắn trong thời gian ngắn. Vui lòng thử lại sau ít phút.', 'lx-landing'));
        }

        // 4. Ticket creation limit & max open tickets
        if ($action === 'create') {
            $tk_win_key = 'lx_tk_cw_' . $user_id;
            $tk_count = (int) get_transient($tk_win_key);
            if ($tk_count >= self::RATE_TICKET_LIMIT) {
                return new WP_Error('rate_ticket_limit', __('Bạn đã tạo tối đa số ticket cho phép trong 1 giờ. Vui lòng thử lại sau.', 'lx-landing'));
            }

            global $wpdb;
            $tables = $this->get_tables();
            $active_count = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$tables['tickets']} WHERE user_id = %d AND status != 'closed'",
                $user_id
            ));
            if ($active_count >= self::MAX_OPEN_TICKETS) {
                return new WP_Error('too_many_open_tickets', __('Bạn đang có nhiều ticket chưa đóng. Vui lòng đóng bớt ticket cũ trước khi tạo mới.', 'lx-landing'));
            }
        }

        return true;
    }

    /**
     * Record rate limit counters after a successful write.
     *
     * @param int    $user_id Customer ID.
     * @param string $action  'create' or 'reply'.
     * @param string $body    Message body.
     */
    private function record_customer_rate_limit($user_id, $action, $body = '')
    {
        $user_id = (int) $user_id;
        set_transient('lx_tk_cd_' . $user_id, 1, self::COOLDOWN_SECONDS);

        if ($body !== '') {
            set_transient('lx_tk_dup_' . $user_id, md5($body), 60);
        }

        $msg_win_key = 'lx_tk_mw_' . $user_id;
        $msg_count = (int) get_transient($msg_win_key);
        set_transient($msg_win_key, $msg_count + 1, self::RATE_MSG_WINDOW);

        if ($action === 'create') {
            $tk_win_key = 'lx_tk_cw_' . $user_id;
            $tk_count = (int) get_transient($tk_win_key);
            set_transient($tk_win_key, $tk_count + 1, self::RATE_TICKET_WINDOW);
        }
    }

    /**
     * Verify POST method & customer authentication + nonce.
     *
     * @param bool $require_post Whether POST is required.
     * @return int Current user ID.
     */
    private function guard_customer_ajax($require_post = true)
    {
        if ($require_post && (!isset($_SERVER['REQUEST_METHOD']) || strtoupper($_SERVER['REQUEST_METHOD']) !== 'POST')) {
            wp_send_json_error(array('message' => __('Phương thức không hợp lệ.', 'lx-landing')), 405);
        }

        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => __('Vui lòng đăng nhập để sử dụng tính năng này.', 'lx-landing')), 401);
        }

        if (!check_ajax_referer('lx_ticket_customer_nonce', 'nonce', false)) {
            wp_send_json_error(array('message' => __('Phiên làm việc đã hết hạn. Vui lòng tải lại trang.', 'lx-landing')), 403);
        }

        return get_current_user_id();
    }

    /**
     * Format ticket row for JSON response (plain values; JS escapes before rendering).
     *
     * @param object $row          DB row.
     * @param string $last_message Last message preview.
     * @return array
     */
    private function format_ticket_item($row, $last_message = '')
    {
        $thumb = '';
        if ((int) $row->product_id > 0 && function_exists('wc_get_product')) {
            $product = wc_get_product((int) $row->product_id);
            if ($product && $product->get_image_id()) {
                $url = wp_get_attachment_image_url($product->get_image_id(), 'thumbnail');
                if ($url) {
                    $thumb = $url;
                }
            }
            if (!$thumb) {
                $thumb = wc_placeholder_img_src('thumbnail');
            }
        }

        $categories = self::get_categories();
        $cat_slug = isset($row->category) ? (string) $row->category : 'other';
        $priority = isset($row->priority) ? (string) $row->priority : 'normal';
        $priority_label = isset($categories[$cat_slug]['priority_label'])
            ? (string) $categories[$cat_slug]['priority_label']
            : ($priority === 'high' ? __('Ưu tiên cao', 'lx-landing') : ($priority === 'low' ? __('Thấp', 'lx-landing') : __('Bình thường', 'lx-landing')));

        return array(
            'id'             => (int) $row->id,
            'ticket_code'    => (string) $row->ticket_code,
            'order_id'       => (int) $row->order_id,
            'product_id'     => (int) $row->product_id,
            'product_name'   => (string) $row->product_name,
            'product_thumb'  => (string) $thumb,
            'category'       => $cat_slug,
            'priority'       => $priority,
            'priority_label' => $priority_label,
            'subject'        => (string) $row->subject,
            'status'         => (string) $row->status,
            'unread_user'    => (int) $row->unread_user,
            'unread_admin'   => (int) $row->unread_admin,
            'last_message'   => $last_message !== '' ? mb_substr($last_message, 0, 90, 'UTF-8') : '',
            'created_at'     => mysql2date('d/m/Y H:i', $row->created_at),
            'updated_at'     => mysql2date('d/m/Y H:i', $row->updated_at),
        );
    }

    /**
     * Render frontend My Account Support Tickets UI.
     */
    public function render_account_endpoint()
    {
        if (!is_user_logged_in()) {
            return;
        }

        $user_id = get_current_user_id();
        $purchased_groups = $this->get_customer_purchased_groups($user_id);
        ?>
        <div class="lx_tickets_app" id="lx_tickets_app">
            <div class="lx_tickets_header">
                <div class="lx_tickets_title_wrap">
                    <h2><?php echo self::e(__('Hỗ trợ & Trao đổi Ticket', 'lx-landing')); ?></h2>
                    <p><?php echo self::e(__('Chọn sản phẩm đã mua để hỏi đáp trực tiếp với chủ shop.', 'lx-landing')); ?></p>
                </div>
                <button type="button" class="lx_tk_btn lx_tk_btn_primary" id="lx_tk_btn_open_create">
                    <i class="fa-solid fa-plus"></i>
                    <span><?php echo self::e(__('Tạo ticket mới', 'lx-landing')); ?></span>
                </button>
            </div>

            <!-- View 1: Ticket List -->
            <div class="lx_tickets_view lx_tickets_list_view is-active" id="lx_tk_view_list">
                <div class="lx_tickets_toolbar">
                    <div class="lx_tickets_filters" id="lx_tk_filters">
                        <button type="button" class="lx_tk_filter_btn is-active" data-status="all"><?php echo self::e(__('Tất cả', 'lx-landing')); ?></button>
                        <button type="button" class="lx_tk_filter_btn" data-status="open"><?php echo self::e(__('Chờ phản hồi', 'lx-landing')); ?></button>
                        <button type="button" class="lx_tk_filter_btn" data-status="answered"><?php echo self::e(__('Đã phản hồi', 'lx-landing')); ?></button>
                        <button type="button" class="lx_tk_filter_btn" data-status="closed"><?php echo self::e(__('Đã đóng', 'lx-landing')); ?></button>
                    </div>
                    <button type="button" class="lx_tk_btn lx_tk_btn_ghost" id="lx_tk_btn_refresh" title="<?php echo self::e(__('Làm mới', 'lx-landing')); ?>">
                        <i class="fa-solid fa-rotate-right"></i>
                    </button>
                </div>

                <div class="lx_tickets_list" id="lx_tk_list_container">
                    <div class="lx_tk_loading"><?php echo self::e(__('Đang tải danh sách ticket...', 'lx-landing')); ?></div>
                </div>
            </div>

            <!-- View 2: Create New Ticket -->
            <div class="lx_tickets_view lx_tickets_create_view" id="lx_tk_view_create">
                <div class="lx_tk_subhead">
                    <button type="button" class="lx_tk_back_btn js-lx-tk-back">
                        <i class="fa-solid fa-arrow-left"></i>
                        <span><?php echo self::e(__('Danh sách ticket', 'lx-landing')); ?></span>
                    </button>
                    <h3><?php echo self::e(__('Gửi yêu cầu hỗ trợ mới', 'lx-landing')); ?></h3>
                </div>

                <form id="lx_tk_create_form" class="lx_tk_form" novalidate>
                    <div class="lx_tk_field">
                        <label for="lx_tk_product_select"><?php echo self::e(__('Sản phẩm đã mua cần hỏi', 'lx-landing')); ?></label>
                        <select id="lx_tk_product_select" name="purchased_item" class="lx_tk_input lx_tk_select2">
                            <?php if (!empty($purchased_groups)) : ?>
                                <?php foreach ($purchased_groups as $group) : ?>
                                    <?php
                                    $group_label = __('Đơn #', 'lx-landing') . $group['order_number'] . ' — ' . $group['order_date'];
                                    if ($group['status_name'] !== '') {
                                        $group_label .= ' (' . $group['status_name'] . ')';
                                    }
                                    ?>
                                    <optgroup label="<?php echo self::e($group_label); ?>">
                                        <?php foreach ($group['items'] as $item) : ?>
                                            <option
                                                value="<?php echo self::e($item['key']); ?>"
                                                data-order-id="<?php echo (int) $item['order_id']; ?>"
                                                data-product-id="<?php echo (int) $item['product_id']; ?>"
                                                data-thumb="<?php echo self::e($item['thumb']); ?>"
                                                data-name="<?php echo self::e($item['product_name']); ?>"
                                                data-order-label="<?php echo self::e(__('Đơn #', 'lx-landing') . $item['order_number'] . ' (' . $item['order_date'] . ')'); ?>">
                                                <?php echo self::e($item['product_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            <optgroup label="<?php echo self::e(__('Khác', 'lx-landing')); ?>">
                                <option value="0:0" data-order-id="0" data-product-id="0" data-thumb="" data-name="" data-order-label="">
                                    <?php echo self::e(__('Hỗ trợ chung (không gắn sản phẩm)', 'lx-landing')); ?>
                                </option>
                            </optgroup>
                        </select>
                        <div class="lx_tk_selected_preview" id="lx_tk_selected_preview" style="display:none;">
                            <img src="" alt="" id="lx_tk_preview_img" />
                            <div class="lx_tk_preview_meta">
                                <strong id="lx_tk_preview_name"></strong>
                                <span id="lx_tk_preview_order"></span>
                            </div>
                        </div>
                    </div>

                    <div class="lx_tk_field">
                        <label><?php echo self::e(__('Loại yêu cầu cần xử lý', 'lx-landing')); ?> <span class="required">*</span></label>
                        <div class="lx_tk_category_grid" id="lx_tk_category_group" role="radiogroup" aria-label="<?php echo self::e(__('Loại yêu cầu cần xử lý', 'lx-landing')); ?>">
                            <?php foreach (self::get_categories() as $cat_key => $cat_info) : ?>
                                <label class="lx_tk_cat_pill">
                                    <input type="radio" name="ticket_category" value="<?php echo self::e($cat_key); ?>" />
                                    <span class="lx_tk_cat_pill_inner">
                                        <i class="<?php echo self::e($cat_info['icon']); ?>"></i>
                                        <span><?php echo self::e($cat_info['label']); ?></span>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="lx_tk_field">
                        <div class="lx_tk_label_row">
                            <label for="lx_tk_message"><?php echo self::e(__('Nội dung trao đổi', 'lx-landing')); ?> <span class="required">*</span></label>
                            <span class="lx_tk_counter" id="lx_tk_message_counter">0/<?php echo (int) self::MAX_MESSAGE_LEN; ?></span>
                        </div>
                        <textarea
                            id="lx_tk_message"
                            name="message"
                            class="lx_tk_input lx_tk_textarea"
                            rows="4"
                            maxlength="<?php echo (int) self::MAX_MESSAGE_LEN; ?>"
                            placeholder="<?php echo self::e(__('Nhập câu hỏi của bạn (văn bản thuần, tối đa 500 ký tự)...', 'lx-landing')); ?>"
                            required
                        ></textarea>
                    </div>

                    <div class="lx_tk_alert" id="lx_tk_create_alert" style="display:none;"></div>

                    <div class="lx_tk_form_actions">
                        <button type="button" class="lx_tk_btn lx_tk_btn_ghost js-lx-tk-back"><?php echo self::e(__('Hủy', 'lx-landing')); ?></button>
                        <button type="submit" class="lx_tk_btn lx_tk_btn_primary" id="lx_tk_create_submit">
                            <i class="fa-solid fa-paper-plane"></i>
                            <span><?php echo self::e(__('Gửi yêu cầu', 'lx-landing')); ?></span>
                        </button>
                    </div>
                </form>
            </div>

            <!-- View 3: Chat Thread -->
            <div class="lx_tickets_view lx_tickets_chat_view" id="lx_tk_view_chat">
                <div class="lx_tk_chat_topbar">
                    <button type="button" class="lx_tk_back_btn js-lx-tk-back">
                        <i class="fa-solid fa-arrow-left"></i>
                        <span><?php echo self::e(__('Danh sách', 'lx-landing')); ?></span>
                    </button>
                    <div class="lx_tk_chat_actions">
                        <button type="button" class="lx_tk_btn lx_tk_btn_ghost lx_tk_btn_sm" id="lx_tk_chat_refresh" title="<?php echo self::e(__('Tải tin nhắn mới', 'lx-landing')); ?>">
                            <i class="fa-solid fa-rotate-right"></i>
                        </button>
                        <button type="button" class="lx_tk_btn lx_tk_btn_danger_outline lx_tk_btn_sm" id="lx_tk_btn_close_ticket">
                            <i class="fa-solid fa-lock"></i>
                            <span><?php echo self::e(__('Đóng ticket', 'lx-landing')); ?></span>
                        </button>
                    </div>
                </div>

                <div class="lx_tk_chat_meta" id="lx_tk_chat_meta"></div>

                <div class="lx_tk_messages_box" id="lx_tk_messages_box"></div>

                <div class="lx_tk_alert" id="lx_tk_reply_alert" style="display:none;"></div>

                <form id="lx_tk_reply_form" class="lx_tk_reply_form" novalidate>
                    <div class="lx_tk_reply_input_wrap">
                        <textarea
                            id="lx_tk_reply_input"
                            class="lx_tk_input lx_tk_textarea"
                            rows="3"
                            maxlength="<?php echo (int) self::MAX_MESSAGE_LEN; ?>"
                            placeholder="<?php echo self::e(__('Nhập phản hồi cho chủ shop (tối đa 500 ký tự)...', 'lx-landing')); ?>"
                        ></textarea>
                        <div class="lx_tk_reply_footer">
                            <span class="lx_tk_counter" id="lx_tk_reply_counter">0/<?php echo (int) self::MAX_MESSAGE_LEN; ?></span>
                            <button type="submit" class="lx_tk_btn lx_tk_btn_primary" id="lx_tk_reply_submit">
                                <i class="fa-solid fa-paper-plane"></i>
                                <span><?php echo self::e(__('Gửi tin nhắn', 'lx-landing')); ?></span>
                            </button>
                        </div>
                    </div>
                </form>

                <div class="lx_tk_closed_banner" id="lx_tk_closed_banner" style="display:none;"></div>
            </div>
        </div>
        <?php
    }

    /**
     * AJAX: List customer's own tickets.
     */
    public function ajax_customer_list()
    {
        $user_id = $this->guard_customer_ajax(true);
        global $wpdb;
        $tables = $this->get_tables();

        $status = isset($_POST['status']) ? sanitize_key($_POST['status']) : 'all';
        $allowed = array('all', 'open', 'answered', 'closed');
        if (!in_array($status, $allowed, true)) {
            $status = 'all';
        }

        if ($status === 'all') {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$tables['tickets']} WHERE user_id = %d ORDER BY updated_at DESC LIMIT 50",
                $user_id
            ));
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$tables['tickets']} WHERE user_id = %d AND status = %s ORDER BY updated_at DESC LIMIT 50",
                $user_id,
                $status
            ));
        }

        $items = array();
        if (!empty($rows)) {
            $ticket_ids = array_map(function ($r) {
                return (int) $r->id;
            }, $rows);
            $placeholders = implode(',', array_fill(0, count($ticket_ids), '%d'));
            $last_msgs_raw = $wpdb->get_results($wpdb->prepare(
                "SELECT m1.ticket_id, m1.message
                 FROM {$tables['messages']} m1
                 INNER JOIN (
                    SELECT ticket_id, MAX(id) AS max_id
                    FROM {$tables['messages']}
                    WHERE ticket_id IN ($placeholders)
                    GROUP BY ticket_id
                 ) m2 ON m1.id = m2.max_id",
                $ticket_ids
            ));
            $last_map = array();
            foreach ($last_msgs_raw as $m) {
                $last_map[(int) $m->ticket_id] = (string) $m->message;
            }

            foreach ($rows as $row) {
                $preview = isset($last_map[(int) $row->id]) ? $last_map[(int) $row->id] : '';
                $items[] = $this->format_ticket_item($row, $preview);
            }
        }

        wp_send_json_success(array(
            'tickets' => $items,
            'unread'  => $this->get_customer_unread_count($user_id),
        ));
    }

    /**
     * AJAX: Load single ticket thread for customer (IDOR checked).
     */
    public function ajax_customer_detail()
    {
        $user_id = $this->guard_customer_ajax(true);
        $ticket_id = isset($_POST['ticket_id']) ? absint($_POST['ticket_id']) : 0;
        if ($ticket_id <= 0) {
            wp_send_json_error(array('message' => __('Ticket không hợp lệ.', 'lx-landing')), 400);
        }

        global $wpdb;
        $tables = $this->get_tables();

        $ticket = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$tables['tickets']} WHERE id = %d AND user_id = %d LIMIT 1",
            $ticket_id,
            $user_id
        ));

        if (!$ticket) {
            wp_send_json_error(array('message' => __('Không tìm thấy ticket.', 'lx-landing')), 404);
        }

        if ((int) $ticket->unread_user === 1) {
            $wpdb->update(
                $tables['tickets'],
                array('unread_user' => 0),
                array('id' => $ticket_id, 'user_id' => $user_id),
                array('%d'),
                array('%d', '%d')
            );
            $ticket->unread_user = 0;
            unset(self::$customer_unread_cache[$user_id]);
        }

        $messages_raw = $wpdb->get_results($wpdb->prepare(
            "SELECT id, sender_type, message, created_at FROM {$tables['messages']} WHERE ticket_id = %d ORDER BY id ASC LIMIT %d",
            $ticket_id,
            self::MAX_MESSAGES_PER_TICKET
        ));

        $messages = array();
        foreach ($messages_raw as $msg) {
            $messages[] = array(
                'id'          => (int) $msg->id,
                'sender_type' => (string) $msg->sender_type,
                'message'     => (string) $msg->message,
                'created_at'  => mysql2date('d/m/Y H:i', $msg->created_at),
            );
        }

        wp_send_json_success(array(
            'ticket'   => $this->format_ticket_item($ticket),
            'messages' => $messages,
            'unread'   => $this->get_customer_unread_count($user_id),
        ));
    }

    /**
     * AJAX: Create new ticket (strictly sanitized, whitelisted category/priority, length-capped, rate-limited, purchase-verified).
     */
    public function ajax_customer_create()
    {
        $user_id = $this->guard_customer_ajax(true);

        $categories = self::get_categories();
        $category = isset($_POST['category']) ? sanitize_key(wp_unslash($_POST['category'])) : '';
        if ($category === '' || !isset($categories[$category])) {
            wp_send_json_error(array('message' => __('Vui lòng chọn loại yêu cầu cần xử lý.', 'lx-landing')), 400);
        }

        $subject = (string) $categories[$category]['label'];
        $priority = (string) $categories[$category]['priority'];

        $message = $this->sanitize_plain_text(isset($_POST['message']) ? $_POST['message'] : '', true);
        if (is_wp_error($message)) {
            wp_send_json_error(array('message' => $message->get_error_message()), 400);
        }
        $msg_check = $this->validate_length($message, self::MIN_MESSAGE_LEN, self::MAX_MESSAGE_LEN, __('Nội dung', 'lx-landing'));
        if (is_wp_error($msg_check)) {
            wp_send_json_error(array('message' => $msg_check->get_error_message()), 400);
        }

        $rate_check = $this->check_customer_rate_limit($user_id, 'create', $message);
        if (is_wp_error($rate_check)) {
            wp_send_json_error(array('message' => $rate_check->get_error_message()), 429);
        }

        $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
        $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
        $purchase = $this->verify_customer_purchase($user_id, $order_id, $product_id);
        if (is_wp_error($purchase)) {
            wp_send_json_error(array('message' => $purchase->get_error_message()), 403);
        }

        global $wpdb;
        $tables = $this->get_tables();
        $now = current_time('mysql');

        $inserted = $wpdb->insert(
            $tables['tickets'],
            array(
                'ticket_code'  => 'TK-TEMP',
                'user_id'      => $user_id,
                'order_id'     => (int) $purchase['order_id'],
                'product_id'   => (int) $purchase['product_id'],
                'product_name' => (string) $purchase['product_name'],
                'category'     => $category,
                'priority'     => $priority,
                'subject'      => $subject,
                'status'       => 'open',
                'unread_user'  => 0,
                'unread_admin' => 1,
                'created_at'   => $now,
                'updated_at'   => $now,
            ),
            array('%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s')
        );

        if (!$inserted) {
            wp_send_json_error(array('message' => __('Không thể tạo ticket lúc này. Vui lòng thử lại.', 'lx-landing')), 500);
        }

        $ticket_id = (int) $wpdb->insert_id;
        $ticket_code = 'TK-' . str_pad((string) $ticket_id, 5, '0', STR_PAD_LEFT);
        $wpdb->update(
            $tables['tickets'],
            array('ticket_code' => $ticket_code),
            array('id' => $ticket_id),
            array('%s'),
            array('%d')
        );

        $msg_inserted = $wpdb->insert(
            $tables['messages'],
            array(
                'ticket_id'   => $ticket_id,
                'sender_type' => 'customer',
                'sender_id'   => $user_id,
                'message'     => $message,
                'created_at'  => $now,
            ),
            array('%d', '%s', '%d', '%s', '%s')
        );

        if (!$msg_inserted) {
            $wpdb->delete($tables['tickets'], array('id' => $ticket_id), array('%d'));
            wp_send_json_error(array('message' => __('Không thể lưu tin nhắn. Vui lòng thử lại.', 'lx-landing')), 500);
        }

        $this->record_customer_rate_limit($user_id, 'create', $message);

        wp_send_json_success(array(
            'ticket_id'   => $ticket_id,
            'ticket_code' => $ticket_code,
            'message'     => __('Đã gửi ticket hỗ trợ thành công!', 'lx-landing'),
        ));
    }

    /**
     * AJAX: Customer replies to an existing ticket.
     */
    public function ajax_customer_reply()
    {
        $user_id = $this->guard_customer_ajax(true);
        $ticket_id = isset($_POST['ticket_id']) ? absint($_POST['ticket_id']) : 0;
        if ($ticket_id <= 0) {
            wp_send_json_error(array('message' => __('Ticket không hợp lệ.', 'lx-landing')), 400);
        }

        $message = $this->sanitize_plain_text(isset($_POST['message']) ? $_POST['message'] : '', true);
        if (is_wp_error($message)) {
            wp_send_json_error(array('message' => $message->get_error_message()), 400);
        }
        $msg_check = $this->validate_length($message, self::MIN_MESSAGE_LEN, self::MAX_MESSAGE_LEN, __('Nội dung', 'lx-landing'));
        if (is_wp_error($msg_check)) {
            wp_send_json_error(array('message' => $msg_check->get_error_message()), 400);
        }

        $rate_check = $this->check_customer_rate_limit($user_id, 'reply', $message);
        if (is_wp_error($rate_check)) {
            wp_send_json_error(array('message' => $rate_check->get_error_message()), 429);
        }

        global $wpdb;
        $tables = $this->get_tables();

        $ticket = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$tables['tickets']} WHERE id = %d AND user_id = %d LIMIT 1",
            $ticket_id,
            $user_id
        ));

        if (!$ticket) {
            wp_send_json_error(array('message' => __('Không tìm thấy ticket.', 'lx-landing')), 404);
        }

        if ($ticket->status === 'closed') {
            wp_send_json_error(array('message' => __('Ticket đã đóng, không thể gửi thêm tin nhắn.', 'lx-landing')), 400);
        }

        $msg_total = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$tables['messages']} WHERE ticket_id = %d",
            $ticket_id
        ));
        if ($msg_total >= self::MAX_MESSAGES_PER_TICKET) {
            wp_send_json_error(array('message' => __('Ticket đã đạt giới hạn tin nhắn. Vui lòng tạo ticket mới.', 'lx-landing')), 400);
        }

        $now = current_time('mysql');
        $inserted = $wpdb->insert(
            $tables['messages'],
            array(
                'ticket_id'   => $ticket_id,
                'sender_type' => 'customer',
                'sender_id'   => $user_id,
                'message'     => $message,
                'created_at'  => $now,
            ),
            array('%d', '%s', '%d', '%s', '%s')
        );

        if (!$inserted) {
            wp_send_json_error(array('message' => __('Không thể gửi tin nhắn. Vui lòng thử lại.', 'lx-landing')), 500);
        }

        $wpdb->update(
            $tables['tickets'],
            array(
                'status'       => 'open',
                'unread_user'  => 0,
                'unread_admin' => 1,
                'updated_at'   => $now,
            ),
            array('id' => $ticket_id, 'user_id' => $user_id),
            array('%s', '%d', '%d', '%s'),
            array('%d', '%d')
        );

        $this->record_customer_rate_limit($user_id, 'reply', $message);

        wp_send_json_success(array(
            'item' => array(
                'id'          => (int) $wpdb->insert_id,
                'sender_type' => 'customer',
                'message'     => $message,
                'created_at'  => mysql2date('d/m/Y H:i', $now),
            ),
        ));
    }

    /**
     * AJAX: Customer closes their own ticket.
     */
    public function ajax_customer_close()
    {
        $user_id = $this->guard_customer_ajax(true);
        $ticket_id = isset($_POST['ticket_id']) ? absint($_POST['ticket_id']) : 0;
        if ($ticket_id <= 0) {
            wp_send_json_error(array('message' => __('Ticket không hợp lệ.', 'lx-landing')), 400);
        }

        global $wpdb;
        $tables = $this->get_tables();

        $ticket = $wpdb->get_row($wpdb->prepare(
            "SELECT id, status FROM {$tables['tickets']} WHERE id = %d AND user_id = %d LIMIT 1",
            $ticket_id,
            $user_id
        ));

        if (!$ticket) {
            wp_send_json_error(array('message' => __('Không tìm thấy ticket.', 'lx-landing')), 404);
        }

        $wpdb->update(
            $tables['tickets'],
            array(
                'status'       => 'closed',
                'unread_user'  => 0,
                'updated_at'   => current_time('mysql'),
            ),
            array('id' => $ticket_id, 'user_id' => $user_id),
            array('%s', '%d', '%s'),
            array('%d', '%d')
        );

        wp_send_json_success(array('status' => 'closed'));
    }

    // =========================================================================
    // WP ADMIN (SHOP OWNER INBOX)
    // =========================================================================

    /**
     * Add "Hỗ trợ Ticket" submenu under LX Kit Pro.
     */
    public function add_admin_menu()
    {
        $unread = $this->get_admin_unread_count();
        $menu_title = __('Hỗ trợ Ticket', 'lx-landing');
        if ($unread > 0) {
            $menu_title .= ' <span class="awaiting-mod lx-tickets-menu-badge count-' . (int) $unread . '"><span class="pending-count">' . (int) $unread . '</span></span>';
        }

        add_menu_page(
            __('Hỗ trợ Ticket khách hàng', 'lx-landing'),
            $menu_title,
            'manage_woocommerce',
            'lx-support-tickets',
            array($this, 'render_admin_page'),
            'dashicons-format-chat',
            '55.57'
        );
    }

    /**
     * Enqueue admin script only on our Tickets page.
     *
     * @param string $hook Current admin page hook.
     */
    public function enqueue_admin_assets($hook)
    {
        if (strpos((string) $hook, 'lx-support-tickets') === false) {
            return;
        }

        $js_rel = 'assets/js/admin/admin-tickets.js';
        $js_path = LX_KIT_PRO_PATH . $js_rel;
        if (!file_exists($js_path)) {
            return;
        }

        wp_enqueue_script(
            'lx-admin-tickets-js',
            LX_KIT_PRO_URL . $js_rel,
            array('jquery'),
            (string) filemtime($js_path),
            true
        );

        wp_localize_script('lx-admin-tickets-js', 'lxAdminTicketsConfig', array(
            'ajaxUrl'           => admin_url('admin-ajax.php'),
            'nonce'             => wp_create_nonce('lx_ticket_admin_nonce'),
            'maxMessageLen'     => self::MAX_MESSAGE_LEN,
            'minMessageLen'     => self::MIN_MESSAGE_LEN,
            'liveCheckInterval' => 8000,
            'initialSnapshot'   => $this->get_admin_live_snapshot(),
            'i18n'              => array(
                'emptyList'      => __('Chưa có ticket nào phù hợp.', 'lx-landing'),
                'loadError'      => __('Không thể tải dữ liệu.', 'lx-landing'),
                'selectPrompt'   => __('Chọn một ticket ở cột bên trái để xem nội dung và phản hồi.', 'lx-landing'),
                'messageInvalid' => __('Nội dung phản hồi cần từ 2 đến 500 ký tự.', 'lx-landing'),
                'statusOpen'     => __('Chờ phản hồi', 'lx-landing'),
                'statusAnswered' => __('Đã phản hồi', 'lx-landing'),
                'statusClosed'   => __('Đã đóng', 'lx-landing'),
                'shopLabel'      => __('Chủ shop', 'lx-landing'),
                'generalSupport' => __('Hỗ trợ chung', 'lx-landing'),
                'closeBtn'       => __('Đóng ticket', 'lx-landing'),
                'reopenBtn'      => __('Mở lại ticket', 'lx-landing'),
                'liveActive'     => __('Live 8s', 'lx-landing'),
                'livePaused'     => __('Tạm dừng', 'lx-landing'),
                'refreshed'      => __('Đã làm mới danh sách ticket.', 'lx-landing'),
            ),
        ));
    }

    /**
     * Render Admin Inbox HTML & scoped styles.
     */
    public function render_admin_page()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(self::e(__('Bạn không có quyền truy cập trang này.', 'lx-landing')));
        }
        ?>
        <style>
            .lx-adm-tk-wrap { margin: 16px 20px 0 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
            .lx-adm-tk-head { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 16px; }
            .lx-adm-tk-head h1 { margin: 0; font-size: 22px; font-weight: 700; color: #0f172a; }
            .lx-adm-tk-head-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
            .lx-adm-tk-live-pill { display: inline-flex; align-items: center; gap: 7px; height: 32px; padding: 0 12px; border-radius: 99px; border: 1px solid #cbd5e1; background: #fff; color: #475569; font-size: 12px; font-weight: 600; cursor: pointer; }
            .lx-adm-tk-live-pill.is-on { border-color: #86efac; background: #f0fdf4; color: #166534; }
            .lx-adm-tk-live-dot { width: 8px; height: 8px; border-radius: 50%; background: #94a3b8; }
            .lx-adm-tk-live-pill.is-on .lx-adm-tk-live-dot { background: #16a34a; animation: lxTkPulse 1.6s infinite; }
            .lx-adm-tk-icon-btn { display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; padding: 0 !important; border-radius: 6px; border: 1px solid #cbd5e1; background: #fff; color: #64748b; cursor: pointer; }
            .lx-adm-tk-icon-btn.is-active { border-color: #93c5fd; background: #eff6ff; color: #1d4ed8; }
            .lx-adm-tk-refresh-btn { display: inline-flex !important; align-items: center !important; justify-content: center; gap: 6px; height: 32px !important; min-height: 32px !important; padding: 0 12px !important; line-height: 1 !important; }
            .lx-adm-tk-refresh-btn .dashicons { width: 16px; height: 16px; font-size: 16px; line-height: 16px; margin: 0 !important; }
            .lx-adm-tk-refresh-btn.is-spinning .dashicons { animation: lxTkSpin 0.8s linear infinite; }
            .lx-adm-tk-toast-wrap { position: fixed; right: 20px; bottom: 20px; z-index: 99999; display: flex; flex-direction: column; gap: 8px; pointer-events: none; }
            .lx-adm-tk-toast { display: flex; align-items: center; gap: 8px; padding: 10px 14px; border-radius: 8px; background: #0f172a; color: #fff; font-size: 13px; font-weight: 600; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.2); pointer-events: auto; }
            .lx-adm-tk-toast.is-success { background: #065f46; }
            .lx-adm-tk-toast.is-info { background: #1e40af; }
            .lx-adm-tk-pinned { display: none; margin-bottom: 14px; border: 1px solid #93c5fd; border-left: 4px solid #1d4ed8; border-radius: 10px; background: #eff6ff; padding: 12px 16px; box-shadow: 0 4px 14px rgba(29, 78, 216, 0.08); }
            .lx-adm-tk-pinned.is-visible { display: block; }
            .lx-adm-tk-pinned-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 8px; }
            .lx-adm-tk-pinned-title { display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 700; color: #1e3a8a; }
            .lx-adm-tk-pinned-title .dashicons { color: #ef4444; font-size: 18px; width: 18px; height: 18px; }
            .lx-adm-tk-pinned-clear { border: 1px solid #bfdbfe; background: #fff; color: #1e40af; border-radius: 6px; padding: 4px 10px; font-size: 12px; font-weight: 600; cursor: pointer; }
            .lx-adm-tk-pinned-clear:hover { background: #dbeafe; }
            .lx-adm-tk-pinned-list { display: flex; flex-direction: column; gap: 6px; }
            .lx-adm-tk-pinned-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 8px 10px; border-radius: 8px; background: #fff; border: 1px solid #dbeafe; font-size: 12px; }
            .lx-adm-tk-pinned-info { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; color: #0f172a; min-width: 0; }
            .lx-adm-tk-pinned-info strong { color: #1d4ed8; }
            .lx-adm-tk-pinned-snippet { color: #475569; }
            .lx-adm-tk-pinned-open { flex-shrink: 0; border: none; background: #1d4ed8; color: #fff; border-radius: 6px; padding: 5px 10px; font-size: 12px; font-weight: 600; cursor: pointer; }
            .lx-adm-tk-pinned-open:hover { background: #1e40af; }
            @keyframes lxTkSpin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
            @keyframes lxTkPulse { 0% { opacity: 1; } 50% { opacity: 0.4; } 100% { opacity: 1; } }
            .lx-adm-tk-board { display: grid; grid-template-columns: 360px 1fr; gap: 16px; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; min-height: 620px; box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04); }
            .lx-adm-tk-sidebar { border-right: 1px solid #e2e8f0; display: flex; flex-direction: column; background: #f8fafc; }
            .lx-adm-tk-controls { padding: 12px; border-bottom: 1px solid #e2e8f0; background: #fff; display: flex; flex-direction: column; gap: 8px; }
            .lx-adm-tk-search { width: 100%; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 13px; }
            .lx-adm-tk-tabs { display: flex; gap: 6px; flex-wrap: wrap; }
            .lx-adm-tk-tab { border: 1px solid #e2e8f0; background: #f8fafc; color: #475569; border-radius: 6px; padding: 5px 10px; font-size: 12px; font-weight: 600; cursor: pointer; }
            .lx-adm-tk-tab.is-active { background: #1d3f78; border-color: #1d3f78; color: #fff; }
            .lx-adm-tk-list { flex: 1; overflow-y: auto; max-height: 540px; }
            .lx-adm-tk-item { padding: 12px 14px; border-bottom: 1px solid #e2e8f0; cursor: pointer; background: #fff; transition: background 0.15s ease; }
            .lx-adm-tk-item:hover { background: #f1f5f9; }
            .lx-adm-tk-item.is-active { background: #eff6ff; border-left: 3px solid #1d3f78; }
            .lx-adm-tk-item-top { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 4px; }
            .lx-adm-tk-code { font-size: 11px; font-weight: 700; color: #64748b; }
            .lx-adm-tk-badge { font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 99px; }
            .lx-adm-tk-badge.is-open { background: #fef3c7; color: #92400e; }
            .lx-adm-tk-badge.is-answered { background: #dcfce7; color: #166534; }
            .lx-adm-tk-badge.is-closed { background: #e2e8f0; color: #475569; }
            .lx-adm-tk-prio { font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 99px; }
            .lx-adm-tk-prio.is-high { background: #fee2e2; color: #b91c1c; }
            .lx-adm-tk-prio.is-normal { background: #e0f2fe; color: #0369a1; }
            .lx-adm-tk-prio.is-low { background: #f1f5f9; color: #475569; }
            .lx-adm-tk-select { width: 100%; padding: 6px 10px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 12px; background: #fff; }
            .lx-adm-tk-subject { font-size: 13px; font-weight: 700; color: #0f172a; margin-bottom: 4px; display: flex; align-items: center; gap: 6px; }
            .lx-adm-tk-dot { width: 8px; height: 8px; border-radius: 50%; background: #ef4444; flex-shrink: 0; }
            .lx-adm-tk-submeta { font-size: 12px; color: #64748b; display: flex; justify-content: space-between; gap: 8px; }
            .lx-adm-tk-main { display: flex; flex-direction: column; background: #fff; }
            .lx-adm-tk-empty { flex: 1; display: flex; align-items: center; justify-content: center; color: #64748b; font-size: 14px; padding: 24px; text-align: center; }
            .lx-adm-tk-detail-head { padding: 16px 20px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap; background: #f8fafc; }
            .lx-adm-tk-detail-title { margin: 0 0 6px; font-size: 16px; font-weight: 700; color: #0f172a; }
            .lx-adm-tk-detail-meta { font-size: 12px; color: #475569; display: flex; flex-wrap: wrap; gap: 12px; }
            .lx-adm-tk-detail-meta a { color: #1d3f78; text-decoration: none; font-weight: 600; }
            .lx-adm-tk-messages { flex: 1; overflow-y: auto; max-height: 390px; padding: 20px; display: flex; flex-direction: column; gap: 12px; background: #f8fafc; }
            .lx-adm-tk-msg { max-width: 78%; padding: 10px 14px; border-radius: 12px; font-size: 13px; line-height: 1.5; }
            .lx-adm-tk-msg.is-customer { align-self: flex-start; background: #fff; border: 1px solid #e2e8f0; color: #0f172a; }
            .lx-adm-tk-msg.is-shop { align-self: flex-end; background: #1d3f78; color: #fff; }
            .lx-adm-tk-msg-head { font-size: 11px; opacity: 0.78; margin-bottom: 4px; display: flex; justify-content: space-between; gap: 12px; }
            .lx-adm-tk-msg-body { white-space: pre-wrap; word-break: break-word; }
            .lx-adm-tk-reply-box { padding: 14px 20px; border-top: 1px solid #e2e8f0; background: #fff; }
            .lx-adm-tk-reply-box textarea { width: 100%; border: 1px solid #cbd5e1; border-radius: 8px; padding: 10px 12px; font-size: 13px; resize: vertical; }
            .lx-adm-tk-reply-foot { margin-top: 8px; display: flex; justify-content: space-between; align-items: center; }
            .lx-adm-tk-counter { font-size: 12px; color: #64748b; }
            @media (max-width: 960px) { .lx-adm-tk-board { grid-template-columns: 1fr; } .lx-adm-tk-sidebar { border-right: none; border-bottom: 1px solid #e2e8f0; max-height: 320px; } }
        </style>
        <div class="wrap lx-adm-tk-wrap">
            <div class="lx-adm-tk-head">
                <h1><?php echo self::e(__('Hỗ trợ Ticket khách hàng', 'lx-landing')); ?></h1>
                <div class="lx-adm-tk-head-actions">
                    <button type="button" class="lx-adm-tk-live-pill is-on" id="lx_adm_tk_live_toggle" aria-pressed="true" title="<?php echo self::e(__('Tự động kiểm tra ticket/tin nhắn mới', 'lx-landing')); ?>">
                        <span class="lx-adm-tk-live-dot"></span>
                        <span id="lx_adm_tk_live_label"><?php echo self::e(__('Live 8s', 'lx-landing')); ?></span>
                    </button>
                    <button type="button" class="lx-adm-tk-icon-btn is-active" id="lx_adm_tk_sound_toggle" aria-pressed="true" title="<?php echo self::e(__('Bật/tắt âm báo ticket mới', 'lx-landing')); ?>">
                        <span class="dashicons dashicons-megaphone"></span>
                    </button>
                    <button type="button" class="button lx-adm-tk-refresh-btn" id="lx_adm_tk_refresh">
                        <span class="dashicons dashicons-update"></span>
                        <span><?php echo self::e(__('Làm mới', 'lx-landing')); ?></span>
                    </button>
                </div>
            </div>
            <div class="lx-adm-tk-toast-wrap" id="lx_adm_tk_toast_wrap"></div>

            <div class="lx-adm-tk-pinned" id="lx_adm_tk_pinned_alert" role="status" aria-live="polite">
                <div class="lx-adm-tk-pinned-head">
                    <div class="lx-adm-tk-pinned-title">
                        <span class="dashicons dashicons-bell"></span>
                        <span id="lx_adm_tk_pinned_heading"></span>
                    </div>
                    <button type="button" class="lx-adm-tk-pinned-clear" id="lx_adm_tk_pinned_clear">
                        <?php echo self::e(__('Đã xem hết', 'lx-landing')); ?>
                    </button>
                </div>
                <div class="lx-adm-tk-pinned-list" id="lx_adm_tk_pinned_list"></div>
            </div>

            <div class="lx-adm-tk-board">
                <div class="lx-adm-tk-sidebar">
                    <div class="lx-adm-tk-controls">
                        <input type="search" id="lx_adm_tk_search" class="lx-adm-tk-search" placeholder="<?php echo self::e(__('Tìm mã ticket, tên khách, sản phẩm...', 'lx-landing')); ?>" />
                        <select id="lx_adm_tk_category" class="lx-adm-tk-select">
                            <option value="all"><?php echo self::e(__('Tất cả loại yêu cầu', 'lx-landing')); ?></option>
                            <?php foreach (self::get_categories() as $cat_key => $cat_info) : ?>
                                <option value="<?php echo self::e($cat_key); ?>"><?php echo self::e($cat_info['label'] . ' (' . $cat_info['priority_label'] . ')'); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="lx-adm-tk-tabs" id="lx_adm_tk_tabs">
                            <button type="button" class="lx-adm-tk-tab is-active" data-status="all"><?php echo self::e(__('Tất cả', 'lx-landing')); ?></button>
                            <button type="button" class="lx-adm-tk-tab" data-status="open"><?php echo self::e(__('Chờ phản hồi', 'lx-landing')); ?></button>
                            <button type="button" class="lx-adm-tk-tab" data-status="answered"><?php echo self::e(__('Đã phản hồi', 'lx-landing')); ?></button>
                            <button type="button" class="lx-adm-tk-tab" data-status="closed"><?php echo self::e(__('Đã đóng', 'lx-landing')); ?></button>
                        </div>
                    </div>
                    <div class="lx-adm-tk-list" id="lx_adm_tk_list"></div>
                </div>

                <div class="lx-adm-tk-main" id="lx_adm_tk_main">
                    <div class="lx-adm-tk-empty" id="lx_adm_tk_empty">
                        <?php echo self::e(__('Chọn một ticket ở cột bên trái để xem nội dung và phản hồi.', 'lx-landing')); ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Guard admin AJAX requests.
     */
    private function guard_admin_ajax()
    {
        if (!isset($_SERVER['REQUEST_METHOD']) || strtoupper($_SERVER['REQUEST_METHOD']) !== 'POST') {
            wp_send_json_error(array('message' => __('Phương thức không hợp lệ.', 'lx-landing')), 405);
        }
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => __('Không có quyền truy cập.', 'lx-landing')), 403);
        }
        if (!check_ajax_referer('lx_ticket_admin_nonce', 'nonce', false)) {
            wp_send_json_error(array('message' => __('Nonce không hợp lệ.', 'lx-landing')), 403);
        }
    }

    /**
     * Admin AJAX: List tickets.
     */
    public function ajax_admin_list()
    {
        $this->guard_admin_ajax();
        global $wpdb;
        $tables = $this->get_tables();

        $status = isset($_POST['status']) ? sanitize_key($_POST['status']) : 'all';
        $category = isset($_POST['category']) ? sanitize_key($_POST['category']) : 'all';
        $search = isset($_POST['search']) ? sanitize_text_field(wp_unslash($_POST['search'])) : '';
        if (!in_array($status, array('all', 'open', 'answered', 'closed'), true)) {
            $status = 'all';
        }

        $categories = self::get_categories();
        if ($category !== 'all' && !isset($categories[$category])) {
            $category = 'all';
        }

        $where = array('1=1');
        $params = array();

        if ($status !== 'all') {
            $where[] = 't.status = %s';
            $params[] = $status;
        }

        if ($category !== 'all') {
            $where[] = 't.category = %s';
            $params[] = $category;
        }

        if ($search !== '') {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $where[] = '(t.ticket_code LIKE %s OR t.subject LIKE %s OR t.product_name LIKE %s OR u.display_name LIKE %s OR u.user_email LIKE %s)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $sql = "SELECT t.*, u.display_name AS customer_name, u.user_email AS customer_email
                FROM {$tables['tickets']} t
                LEFT JOIN {$wpdb->users} u ON u.ID = t.user_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY t.unread_admin DESC, FIELD(t.priority, 'high', 'normal', 'low') ASC, t.updated_at DESC
                LIMIT 80";

        $rows = !empty($params) ? $wpdb->get_results($wpdb->prepare($sql, $params)) : $wpdb->get_results($sql);
        $items = array();

        foreach ($rows as $row) {
            $item = $this->format_ticket_item($row);
            $item['customer_name'] = (string) ($row->customer_name ? $row->customer_name : __('Khách hàng', 'lx-landing'));
            $item['customer_email'] = (string) ($row->customer_email ? $row->customer_email : '');
            $items[] = $item;
        }

        wp_send_json_success(array('tickets' => $items));
    }

    /**
     * Admin AJAX: Ticket detail + messages.
     */
    public function ajax_admin_detail()
    {
        $this->guard_admin_ajax();
        $ticket_id = isset($_POST['ticket_id']) ? absint($_POST['ticket_id']) : 0;
        if ($ticket_id <= 0) {
            wp_send_json_error(array('message' => __('Ticket không hợp lệ.', 'lx-landing')), 400);
        }

        global $wpdb;
        $tables = $this->get_tables();

        $ticket = $wpdb->get_row($wpdb->prepare(
            "SELECT t.*, u.display_name AS customer_name, u.user_email AS customer_email
             FROM {$tables['tickets']} t
             LEFT JOIN {$wpdb->users} u ON u.ID = t.user_id
             WHERE t.id = %d LIMIT 1",
            $ticket_id
        ));

        if (!$ticket) {
            wp_send_json_error(array('message' => __('Không tìm thấy ticket.', 'lx-landing')), 404);
        }

        if ((int) $ticket->unread_admin === 1) {
            $wpdb->update(
                $tables['tickets'],
                array('unread_admin' => 0),
                array('id' => $ticket_id),
                array('%d'),
                array('%d')
            );
            $ticket->unread_admin = 0;
        }

        $messages_raw = $wpdb->get_results($wpdb->prepare(
            "SELECT id, sender_type, message, created_at FROM {$tables['messages']} WHERE ticket_id = %d ORDER BY id ASC LIMIT %d",
            $ticket_id,
            self::MAX_MESSAGES_PER_TICKET
        ));

        $messages = array();
        foreach ($messages_raw as $msg) {
            $messages[] = array(
                'id'          => (int) $msg->id,
                'sender_type' => (string) $msg->sender_type,
                'message'     => (string) $msg->message,
                'created_at'  => mysql2date('d/m/Y H:i', $msg->created_at),
            );
        }

        $detail = $this->format_ticket_item($ticket);
        $detail['customer_name'] = (string) ($ticket->customer_name ? $ticket->customer_name : __('Khách hàng', 'lx-landing'));
        $detail['customer_email'] = (string) ($ticket->customer_email ? $ticket->customer_email : '');
        $detail['order_edit_url'] = ((int) $ticket->order_id > 0) ? admin_url('admin.php?page=wc-orders&action=edit&id=' . (int) $ticket->order_id) : '';
        $detail['product_edit_url'] = ((int) $ticket->product_id > 0) ? get_edit_post_link((int) $ticket->product_id, 'raw') : '';

        wp_send_json_success(array(
            'ticket'   => $detail,
            'messages' => $messages,
        ));
    }

    /**
     * Admin AJAX: Shop owner replies to ticket.
     */
    public function ajax_admin_reply()
    {
        $this->guard_admin_ajax();
        $ticket_id = isset($_POST['ticket_id']) ? absint($_POST['ticket_id']) : 0;
        if ($ticket_id <= 0) {
            wp_send_json_error(array('message' => __('Ticket không hợp lệ.', 'lx-landing')), 400);
        }

        $message = $this->sanitize_plain_text(isset($_POST['message']) ? $_POST['message'] : '', true);
        if (is_wp_error($message)) {
            wp_send_json_error(array('message' => $message->get_error_message()), 400);
        }
        $msg_check = $this->validate_length($message, self::MIN_MESSAGE_LEN, self::MAX_MESSAGE_LEN, __('Nội dung', 'lx-landing'));
        if (is_wp_error($msg_check)) {
            wp_send_json_error(array('message' => $msg_check->get_error_message()), 400);
        }

        global $wpdb;
        $tables = $this->get_tables();

        $ticket = $wpdb->get_row($wpdb->prepare(
            "SELECT id, status FROM {$tables['tickets']} WHERE id = %d LIMIT 1",
            $ticket_id
        ));
        if (!$ticket) {
            wp_send_json_error(array('message' => __('Không tìm thấy ticket.', 'lx-landing')), 404);
        }

        $now = current_time('mysql');
        $inserted = $wpdb->insert(
            $tables['messages'],
            array(
                'ticket_id'   => $ticket_id,
                'sender_type' => 'shop',
                'sender_id'   => get_current_user_id(),
                'message'     => $message,
                'created_at'  => $now,
            ),
            array('%d', '%s', '%d', '%s', '%s')
        );

        if (!$inserted) {
            wp_send_json_error(array('message' => __('Không thể lưu phản hồi.', 'lx-landing')), 500);
        }

        $wpdb->update(
            $tables['tickets'],
            array(
                'status'       => 'answered',
                'unread_user'  => 1,
                'unread_admin' => 0,
                'updated_at'   => $now,
            ),
            array('id' => $ticket_id),
            array('%s', '%d', '%d', '%s'),
            array('%d')
        );

        wp_send_json_success(array(
            'item' => array(
                'id'          => (int) $wpdb->insert_id,
                'sender_type' => 'shop',
                'message'     => $message,
                'created_at'  => mysql2date('d/m/Y H:i', $now),
            ),
        ));
    }

    /**
     * Admin AJAX: Close or reopen ticket.
     */
    public function ajax_admin_status()
    {
        $this->guard_admin_ajax();
        $ticket_id = isset($_POST['ticket_id']) ? absint($_POST['ticket_id']) : 0;
        $status = isset($_POST['status']) ? sanitize_key($_POST['status']) : '';

        if ($ticket_id <= 0 || !in_array($status, array('open', 'answered', 'closed'), true)) {
            wp_send_json_error(array('message' => __('Tham số không hợp lệ.', 'lx-landing')), 400);
        }

        global $wpdb;
        $tables = $this->get_tables();

        $wpdb->update(
            $tables['tickets'],
            array(
                'status'       => $status,
                'unread_admin' => 0,
                'updated_at'   => current_time('mysql'),
            ),
            array('id' => $ticket_id),
            array('%s', '%d', '%s'),
            array('%d')
        );

        wp_send_json_success(array('status' => $status));
    }

    /**
     * Lightweight snapshot metadata for realtime admin polling.
     *
     * @return array
     */
    private function get_admin_live_snapshot()
    {
        global $wpdb;
        $tables = $this->get_tables();

        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tables['tickets']));
        if ($exists !== $tables['tickets']) {
            return array(
                'maxTicketId' => 0,
                'maxMsgId'    => 0,
                'unreadCount' => 0,
                'signature'   => 'empty',
            );
        }

        $ticket_row = $wpdb->get_row(
            "SELECT COALESCE(MAX(id), 0) AS max_id, COALESCE(SUM(unread_admin), 0) AS unread_count, COALESCE(MAX(updated_at), '') AS last_updated
             FROM {$tables['tickets']}"
        );
        $max_msg_id = (int) $wpdb->get_var("SELECT COALESCE(MAX(id), 0) FROM {$tables['messages']}");

        $max_ticket_id = $ticket_row ? (int) $ticket_row->max_id : 0;
        $unread_count = $ticket_row ? (int) $ticket_row->unread_count : 0;
        $last_updated = $ticket_row ? (string) $ticket_row->last_updated : '';

        return array(
            'maxTicketId' => $max_ticket_id,
            'maxMsgId'    => $max_msg_id,
            'unreadCount' => $unread_count,
            'signature'   => md5($max_ticket_id . '|' . $max_msg_id . '|' . $unread_count . '|' . $last_updated),
        );
    }

    /**
     * Admin AJAX: Lightweight live-check polling to detect new tickets or incoming customer messages.
     */
    public function ajax_admin_live_check()
    {
        $this->guard_admin_ajax();
        global $wpdb;
        $tables = $this->get_tables();

        $since_msg_id = isset($_POST['since_msg_id']) ? absint($_POST['since_msg_id']) : 0;
        $snapshot = $this->get_admin_live_snapshot();
        $incoming = array();

        if ($since_msg_id > 0 && $snapshot['maxMsgId'] > $since_msg_id) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT m.id AS msg_id, m.ticket_id, m.message, t.ticket_code, t.subject, u.display_name AS customer_name
                 FROM {$tables['messages']} m
                 INNER JOIN {$tables['tickets']} t ON t.id = m.ticket_id
                 LEFT JOIN {$wpdb->users} u ON u.ID = t.user_id
                 WHERE m.id > %d AND m.sender_type = 'customer'
                 ORDER BY m.id DESC
                 LIMIT 5",
                $since_msg_id
            ));

            foreach ($rows as $r) {
                $incoming[] = array(
                    'msg_id'        => (int) $r->msg_id,
                    'ticket_id'     => (int) $r->ticket_id,
                    'ticket_code'   => (string) $r->ticket_code,
                    'subject'       => (string) $r->subject,
                    'customer_name' => (string) ($r->customer_name ? $r->customer_name : __('Khách hàng', 'lx-landing')),
                    'snippet'       => mb_substr((string) $r->message, 0, 60, 'UTF-8'),
                );
            }
        }

        wp_send_json_success(array(
            'maxTicketId' => $snapshot['maxTicketId'],
            'maxMsgId'    => $snapshot['maxMsgId'],
            'unreadCount' => $snapshot['unreadCount'],
            'signature'   => $snapshot['signature'],
            'incoming'    => $incoming,
        ));
    }
}

if (!function_exists('lx_woo_is_tickets_enabled')) {
    /**
     * Kiểm tra công tắc bật/tắt tính năng Ticket hỗ trợ (mặc định tắt).
     *
     * @return bool
     */
    function lx_woo_is_tickets_enabled()
    {
        $opt = get_option('options_lx_woo_enable_tickets', null);
        if ($opt !== null && $opt !== '') {
            return (int) $opt === 1;
        }
        if (function_exists('lx_get_field')) {
            return (bool) lx_get_field('lx_woo_enable_tickets', 'option');
        }
        return false;
    }
}

if (lx_woo_is_tickets_enabled()) {
    LX_Support_Tickets::get_instance();
}
