<?php
/**
 * LX Kit Pro — Lead Inbox (Contact Form 7 Database)
 *
 * Lưu trữ và quản lý toàn bộ dữ liệu khách hàng gửi từ Contact Form 7 ngay trong LX Kit Pro.
 * Tương thích 100% với cấu trúc bảng `db7_forms` và thư mục `cfdb7_uploads` của CFDB7:
 * - Tự động hiển thị dữ liệu cũ từ CFDB7 nếu đã có sẵn.
 * - Tự động lưu lead mới khi CFDB7 không kích hoạt (tránh trùng lặp nếu CFDB7 đang bật).
 * - Hỗ trợ tìm kiếm, đánh dấu đã đọc/chưa đọc, xóa hàng loạt, xem chi tiết và xuất CSV chuẩn UTF-8.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Kit_Lead_Inbox
{
    /**
     * Singleton instance.
     *
     * @var LX_Kit_Lead_Inbox|null
     */
    private static $instance = null;

    /**
     * Get singleton instance.
     *
     * @return LX_Kit_Lead_Inbox
     */
    public static function get_instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor.
     */
    private function __construct()
    {
        // Capture CF7 submissions only if CFDB7 itself is not active (prevents duplicate inserts).
        add_action('wpcf7_before_send_mail', array($this, 'capture_cf7_submission'), 15);

        if (is_admin()) {
            add_action('admin_init', array($this, 'ensure_storage_ready'));
            add_action('admin_menu', array($this, 'register_admin_menu'), 55);
            add_filter('custom_menu_order', '__return_true', PHP_INT_MAX);
            add_filter('menu_order', array($this, 'position_admin_menu'), PHP_INT_MAX);
            add_action('admin_head', array($this, 'render_sidebar_menu_highlight_css'), 104);
            add_action('admin_post_lx_lead_inbox_export_csv', array($this, 'handle_export_csv'));
        }
    }

    /**
     * Escape string safely in UTF-8.
     *
     * @param mixed $val Raw value.
     * @return string
     */
    private static function esc($val)
    {
        return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Get database table name (compatible with CFDB7 `db7_forms`).
     *
     * @return string
     */
    public static function get_table_name()
    {
        global $wpdb;
        return $wpdb->prefix . 'db7_forms';
    }

    /**
     * Ensure database table and upload directory exist.
     */
    public function ensure_storage_ready()
    {
        global $wpdb;

        $table_name = self::get_table_name();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name)) !== $table_name) {
            $charset_collate = $wpdb->get_charset_collate();
            $sql = "CREATE TABLE {$table_name} (
                form_id bigint(20) NOT NULL AUTO_INCREMENT,
                form_post_id bigint(20) NOT NULL,
                form_value longtext NOT NULL,
                form_date datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
                PRIMARY KEY  (form_id)
            ) {$charset_collate};";

            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            dbDelta($sql);
        }

        $upload_dir  = wp_upload_dir();
        $uploads_dir = trailingslashit($upload_dir['basedir']) . 'cfdb7_uploads';
        if (!file_exists($uploads_dir)) {
            wp_mkdir_p($uploads_dir);
            @file_put_contents($uploads_dir . '/index.php', "<?php\n// Silence is golden.\n");
        }
    }

    /**
     * Capture Contact Form 7 submission when CFDB7 plugin is not active.
     *
     * @param WPCF7_ContactForm $form_tag Contact Form 7 instance.
     */
    public function capture_cf7_submission($form_tag)
    {
        if (function_exists('cfdb7_before_send_mail')) {
            return;
        }

        if (!class_exists('WPCF7_Submission')) {
            return;
        }

        $submission = WPCF7_Submission::get_instance();
        if (!$submission) {
            return;
        }

        $this->ensure_storage_ready();

        global $wpdb;
        $table_name   = self::get_table_name();
        $upload_dir   = wp_upload_dir();
        $uploads_dir  = trailingslashit($upload_dir['basedir']) . 'cfdb7_uploads';
        $contact_form = $submission->get_contact_form();
        $time_now     = time() . bin2hex(random_bytes(5));

        $allowed_tags = array();
        if ($contact_form && method_exists($contact_form, 'scan_form_tags')) {
            foreach ($contact_form->scan_form_tags() as $tag) {
                if (!empty($tag->name)) {
                    $allowed_tags[] = $tag->name;
                }
            }
        }

        $not_allowed_tags = array('g-recaptcha-response');
        $data             = (array) $submission->get_posted_data();
        $files            = (array) $submission->uploaded_files();
        $uploaded_files   = array_keys($_FILES);

        foreach ($files as $file_key => $file) {
            $file_path = is_array($file) ? reset($file) : $file;
            if (empty($file_path) || !file_exists($file_path)) {
                continue;
            }
            @copy($file_path, $uploads_dir . '/' . $time_now . '-' . sanitize_file_name($file_key) . '-' . basename($file_path));
        }

        $form_data = array(
            'cfdb7_status' => 'unread',
        );

        foreach ($data as $key => $val) {
            if (!empty($allowed_tags) && !in_array($key, $allowed_tags, true)) {
                continue;
            }
            if (in_array($key, $not_allowed_tags, true)) {
                continue;
            }

            $clean_key = sanitize_text_field((string) $key);
            if (in_array($key, $uploaded_files, true)) {
                $file      = isset($files[$key]) ? (is_array($files[$key]) ? reset($files[$key]) : $files[$key]) : '';
                $file_name = empty($file) ? '' : ($time_now . '-' . sanitize_file_name($key) . '-' . basename($file));
                $form_data[$clean_key . 'cfdb7_file'] = sanitize_text_field($file_name);
            } else {
                $form_data[$clean_key] = $val;
            }
        }

        $form_data = apply_filters('cfdb7_before_save_data', $form_data);

        $form_post_id = is_object($form_tag) && method_exists($form_tag, 'id') ? (int) $form_tag->id() : 0;

        $wpdb->insert(
            $table_name,
            array(
                'form_post_id' => $form_post_id,
                'form_value'   => serialize($form_data),
                'form_date'    => current_time('Y-m-d H:i:s'),
            ),
            array('%d', '%s', '%s')
        );
    }

    /**
     * Count unread leads across all forms (or for a specific form).
     *
     * @param int $form_post_id Optional form ID.
     * @return int
     */
    public static function get_unread_count($form_post_id = 0)
    {
        global $wpdb;
        $table_name = self::get_table_name();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name)) !== $table_name) {
            return 0;
        }

        $like_unread = '%s:12:"cfdb7_status";s:6:"unread";%';
        if ($form_post_id > 0) {
            return (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$table_name} WHERE form_post_id = %d AND form_value LIKE %s",
                    (int) $form_post_id,
                    $like_unread
                )
            );
        }

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table_name} WHERE form_value LIKE %s",
                $like_unread
            )
        );
    }

    /**
     * Register "Hộp thư" (Lead Inbox) top-level menu right below Contact Form.
     */
    public function register_admin_menu()
    {
        $unread     = self::get_unread_count();
        $menu_title = __('Hộp thư', 'lx-landing');
        if ($unread > 0) {
            $menu_title .= ' <span class="awaiting-mod count-' . $unread . '"><span class="pending-count">' . $unread . '</span></span>';
        }

        add_menu_page(
            __('Hộp thư — Dữ liệu Form liên hệ', 'lx-landing'),
            $menu_title,
            'manage_options',
            'lx-kit-lead-inbox',
            array($this, 'render_page'),
            'dashicons-email-alt',
            31
        );
    }

    /**
     * Position "Hộp thư" menu right below Contact Form in sidebar.
     *
     * @param array $menu_order Current menu order.
     * @return array
     */
    public function position_admin_menu($menu_order)
    {
        if (!is_array($menu_order)) {
            return $menu_order;
        }

        $inbox_slug = 'lx-kit-lead-inbox';
        if (!in_array($inbox_slug, $menu_order, true)) {
            return $menu_order;
        }

        $menu_order = array_values(array_diff($menu_order, array($inbox_slug)));

        $anchor_slugs = array(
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
            array_splice($menu_order, $insert_after + 1, 0, array($inbox_slug));
        } else {
            $menu_order[] = $inbox_slug;
        }

        return $menu_order;
    }

    /**
     * Highlight "Hộp thư" menu in WP Admin sidebar.
     */
    public function render_sidebar_menu_highlight_css()
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        ?>
        <style id="lx-lead-inbox-menu-highlight">
            #adminmenu li#toplevel_page_lx-kit-lead-inbox {
                margin: 4px 8px !important;
                border-radius: 9px !important;
                border-left: 4px solid #fcd34d !important;
                background: linear-gradient(135deg, #0f766e 0%, #0d9488 55%, #0891b2 100%) !important;
                box-shadow: 0 3px 12px rgba(13, 148, 136, 0.34), inset 0 0 0 1px rgba(153, 246, 228, 0.42) !important;
                transition: box-shadow 0.2s ease, filter 0.2s ease;
            }
            #adminmenu li#toplevel_page_lx-kit-lead-inbox > a.menu-top,
            #adminmenu li#toplevel_page_lx-kit-lead-inbox > a.menu-top:hover,
            #adminmenu li#toplevel_page_lx-kit-lead-inbox > a.menu-top:focus {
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
            ul#adminmenu li#toplevel_page_lx-kit-lead-inbox > a.wp-has-current-submenu::after,
            ul#adminmenu li#toplevel_page_lx-kit-lead-inbox > a.current::after {
                display: none !important;
            }
            #adminmenu li#toplevel_page_lx-kit-lead-inbox .wp-menu-image {
                float: none !important;
                width: 22px !important;
                height: 22px !important;
                margin: 0 !important;
                display: inline-flex !important;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
            }
            #adminmenu li#toplevel_page_lx-kit-lead-inbox .wp-menu-image::before {
                color: #fde68a !important;
                padding: 0 !important;
                width: 18px !important;
                height: 18px !important;
                font-size: 18px !important;
                line-height: 18px !important;
            }
            #adminmenu li#toplevel_page_lx-kit-lead-inbox .wp-menu-name {
                flex: 1 1 auto !important;
                min-width: 0;
                padding: 0 !important;
                margin: 0 !important;
                font-weight: 700 !important;
                font-size: 12.5px !important;
                line-height: 1.35 !important;
                color: #ffffff !important;
                display: flex !important;
                align-items: center !important;
                justify-content: space-between !important;
                gap: 6px;
                white-space: nowrap !important;
            }
            #adminmenu li#toplevel_page_lx-kit-lead-inbox:hover,
            #adminmenu li#toplevel_page_lx-kit-lead-inbox.opensub,
            #adminmenu li#toplevel_page_lx-kit-lead-inbox.wp-has-current-submenu,
            #adminmenu li#toplevel_page_lx-kit-lead-inbox.current {
                background: linear-gradient(135deg, #0d9488 0%, #06b6d4 100%) !important;
                border-left-color: #ffffff !important;
                box-shadow: 0 5px 16px rgba(6, 182, 212, 0.42), inset 0 0 0 1px rgba(255, 255, 255, 0.55) !important;
            }
            #adminmenu li#toplevel_page_lx-kit-lead-inbox:hover .wp-menu-image::before,
            #adminmenu li#toplevel_page_lx-kit-lead-inbox.opensub .wp-menu-image::before,
            #adminmenu li#toplevel_page_lx-kit-lead-inbox.wp-has-current-submenu .wp-menu-image::before,
            #adminmenu li#toplevel_page_lx-kit-lead-inbox.current .wp-menu-image::before {
                color: #ffffff !important;
            }
            body.folded #adminmenu li#toplevel_page_lx-kit-lead-inbox {
                margin: 4px 0 !important;
                border-radius: 0 !important;
            }
            body.folded #adminmenu li#toplevel_page_lx-kit-lead-inbox > a.menu-top {
                justify-content: center;
                padding: 8px 0 !important;
            }
            body.folded #adminmenu li#toplevel_page_lx-kit-lead-inbox .wp-menu-name {
                display: none !important;
            }
        </style>
        <?php
    }

    /**
     * Format field key to readable label.
     *
     * @param string $key Raw field key.
     * @return string
     */
    private static function format_field_label($key)
    {
        $label = str_replace(array('cfdb7_file', 'your-'), '', (string) $key);
        $label = str_replace(array('_', '-'), ' ', $label);
        return ucwords(trim($label));
    }

    /**
     * Safely unserialize stored form_value.
     *
     * @param string $raw Serialized string.
     * @return array
     */
    private static function unserialize_value($raw)
    {
        $data = @unserialize((string) $raw, array('allowed_classes' => false));
        return is_array($data) ? $data : array();
    }

    /**
     * Handle bulk actions (read, unread, delete) on submissions list.
     *
     * @param int $fid Form post ID.
     */
    private function process_bulk_actions($fid)
    {
        if (empty($_POST['lx_lead_bulk_nonce']) || !wp_verify_nonce(wp_unslash($_POST['lx_lead_bulk_nonce']), 'lx_lead_bulk_action')) {
            return;
        }
        if (!current_user_can('manage_options')) {
            return;
        }

        $action = '';
        if (!empty($_POST['action']) && $_POST['action'] !== '-1') {
            $action = sanitize_key(wp_unslash($_POST['action']));
        } elseif (!empty($_POST['action2']) && $_POST['action2'] !== '-1') {
            $action = sanitize_key(wp_unslash($_POST['action2']));
        }

        $ids = isset($_POST['lead_ids']) && is_array($_POST['lead_ids']) ? array_map('absint', $_POST['lead_ids']) : array();
        $ids = array_filter($ids);
        if (empty($action) || empty($ids)) {
            return;
        }

        global $wpdb;
        $table_name = self::get_table_name();

        if ($action === 'delete') {
            $upload_dir  = wp_upload_dir();
            $uploads_dir = trailingslashit($upload_dir['basedir']) . 'cfdb7_uploads/';
            foreach ($ids as $id) {
                $row = $wpdb->get_row($wpdb->prepare("SELECT form_value FROM {$table_name} WHERE form_id = %d AND form_post_id = %d", $id, $fid));
                if ($row) {
                    $vals = self::unserialize_value($row->form_value);
                    foreach ($vals as $k => $v) {
                        if (strpos((string) $k, 'cfdb7_file') !== false && !empty($v) && is_string($v)) {
                            $file_path = $uploads_dir . basename($v);
                            if (file_exists($file_path)) {
                                @unlink($file_path);
                            }
                        }
                    }
                    $wpdb->delete($table_name, array('form_id' => $id, 'form_post_id' => $fid), array('%d', '%d'));
                }
            }
        } elseif ($action === 'read' || $action === 'unread') {
            foreach ($ids as $id) {
                $row = $wpdb->get_row($wpdb->prepare("SELECT form_value FROM {$table_name} WHERE form_id = %d AND form_post_id = %d", $id, $fid));
                if ($row) {
                    $vals = self::unserialize_value($row->form_value);
                    $vals['cfdb7_status'] = $action;
                    $wpdb->update(
                        $table_name,
                        array('form_value' => serialize($vals)),
                        array('form_id' => $id, 'form_post_id' => $fid),
                        array('%s'),
                        array('%d', '%d')
                    );
                }
            }
        }
    }

    /**
     * Render Lead Inbox admin page (Forms list / Form submissions / Submission detail).
     */
    public function render_page()
    {
        if (!current_user_can('manage_options')) {
            wp_die(__('Bạn không có quyền truy cập trang này.', 'lx-landing'));
        }

        $fid  = isset($_GET['fid']) ? absint($_GET['fid']) : 0;
        $ufid = isset($_GET['ufid']) ? absint($_GET['ufid']) : 0;

        if ($fid > 0 && $ufid > 0) {
            $this->render_detail_view($fid, $ufid);
            return;
        }

        if ($fid > 0) {
            $this->render_submissions_view($fid);
            return;
        }

        $this->render_forms_list_view();
    }

    /**
     * View 1: List all Contact Form 7 forms with lead counts.
     */
    private function render_forms_list_view()
    {
        global $wpdb;
        $table_name = self::get_table_name();
        $base_url   = admin_url('admin.php?page=lx-kit-lead-inbox');

        $forms = get_posts(array(
            'post_type'      => 'wpcf7_contact_form',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'ID',
            'order'          => 'DESC',
        ));
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline"><?php echo self::esc(__('Lead Inbox — Danh sách Form liên hệ', 'lx-landing')); ?></h1>
            <hr class="wp-header-end">

            <?php if (!class_exists('WPCF7_ContactForm')) : ?>
                <div class="notice notice-warning"><p><?php echo self::esc(__('Plugin Contact Form 7 chưa được kích hoạt. Dưới đây là dữ liệu đã lưu trước đó (nếu có).', 'lx-landing')); ?></p></div>
            <?php endif; ?>

            <table class="wp-list-table widefat fixed striped" style="margin-top:16px;">
                <thead>
                    <tr>
                        <th><?php echo self::esc(__('Tên Form', 'lx-landing')); ?></th>
                        <th style="width:140px;"><?php echo self::esc(__('Tổng số Lead', 'lx-landing')); ?></th>
                        <th style="width:140px;"><?php echo self::esc(__('Chưa đọc', 'lx-landing')); ?></th>
                        <th style="width:160px;"><?php echo self::esc(__('Thao tác', 'lx-landing')); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($forms)) : ?>
                        <tr>
                            <td colspan="4"><?php echo self::esc(__('Chưa có Contact Form 7 nào.', 'lx-landing')); ?></td>
                        </tr>
                    <?php else : ?>
                        <?php foreach ($forms as $form) :
                            $fid         = (int) $form->ID;
                            $total_count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_name} WHERE form_post_id = %d", $fid));
                            $unread      = self::get_unread_count($fid);
                            $view_url    = add_query_arg('fid', $fid, $base_url);
                            ?>
                            <tr>
                                <td>
                                    <strong><a href="<?php echo self::esc($view_url); ?>"><?php echo self::esc($form->post_title ?: ('Form #' . $fid)); ?></a></strong>
                                </td>
                                <td><strong><?php echo $total_count; ?></strong></td>
                                <td>
                                    <?php if ($unread > 0) : ?>
                                        <span style="display:inline-block;padding:2px 8px;border-radius:3px;background:#d9001b;color:#fff;font-size:11.5px;font-weight:700;"><?php echo $unread; ?></span>
                                    <?php else : ?>
                                        <span style="color:#64748b;">0</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="<?php echo self::esc($view_url); ?>" class="button button-primary button-small"><?php echo self::esc(__('Xem Lead', 'lx-landing')); ?></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    /**
     * View 2: List submissions for a specific Contact Form 7 form.
     *
     * @param int $fid Form post ID.
     */
    private function render_submissions_view($fid)
    {
        $this->process_bulk_actions($fid);

        global $wpdb;
        $table_name = self::get_table_name();
        $base_url   = admin_url('admin.php?page=lx-kit-lead-inbox');
        $form_url   = add_query_arg('fid', $fid, $base_url);

        $search   = isset($_REQUEST['s']) ? trim((string) wp_unslash($_REQUEST['s'])) : '';
        $paged    = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
        $per_page = 30;
        $offset   = ($paged - 1) * $per_page;

        if ($search !== '') {
            $like        = '%' . $wpdb->esc_like($search) . '%';
            $total_items = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_name} WHERE form_post_id = %d AND form_value LIKE %s", $fid, $like));
            $rows        = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table_name} WHERE form_post_id = %d AND form_value LIKE %s ORDER BY form_id DESC LIMIT %d OFFSET %d", $fid, $like, $per_page, $offset));
        } else {
            $total_items = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_name} WHERE form_post_id = %d", $fid));
            $rows        = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table_name} WHERE form_post_id = %d ORDER BY form_id DESC LIMIT %d OFFSET %d", $fid, $per_page, $offset));
        }

        // Discover columns from latest submission
        $latest_row = $wpdb->get_row($wpdb->prepare("SELECT form_value FROM {$table_name} WHERE form_post_id = %d ORDER BY form_id DESC LIMIT 1", $fid));
        $dyn_cols   = array();
        if ($latest_row) {
            $sample = self::unserialize_value($latest_row->form_value);
            foreach ($sample as $k => $v) {
                $k = (string) $k;
                if ($k === 'cfdb7_status' || strpos($k, '_') === 0) {
                    continue;
                }
                $dyn_cols[$k] = self::format_field_label($k);
                if (count($dyn_cols) >= 6) {
                    break;
                }
            }
        }

        $export_url = wp_nonce_url(
            add_query_arg(
                array(
                    'action' => 'lx_lead_inbox_export_csv',
                    'fid'    => $fid,
                ),
                admin_url('admin-post.php')
            ),
            'lx_lead_export_' . $fid
        );

        $total_pages = max(1, (int) ceil($total_items / $per_page));
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline">
                <a href="<?php echo self::esc($base_url); ?>" style="text-decoration:none;">&larr;</a>
                <?php echo self::esc(get_the_title($fid) ?: ('Form #' . $fid)); ?>
            </h1>
            <a href="<?php echo esc_url($export_url); ?>" class="page-title-action"><?php echo self::esc(__('Xuất CSV (Excel)', 'lx-landing')); ?></a>
            <hr class="wp-header-end">

            <form method="get" action="<?php echo self::esc(admin_url('admin.php')); ?>" style="margin:12px 0;">
                <input type="hidden" name="page" value="lx-kit-lead-inbox">
                <input type="hidden" name="fid" value="<?php echo (int) $fid; ?>">
                <p class="search-box">
                    <input type="search" name="s" value="<?php echo self::esc($search); ?>" placeholder="<?php echo self::esc(__('Tìm kiếm nội dung lead...', 'lx-landing')); ?>">
                    <button type="submit" class="button"><?php echo self::esc(__('Tìm kiếm', 'lx-landing')); ?></button>
                </p>
            </form>

            <form method="post" action="<?php echo self::esc($form_url); ?>">
                <?php wp_nonce_field('lx_lead_bulk_action', 'lx_lead_bulk_nonce'); ?>
                <div class="tablenav top">
                    <div class="alignleft actions bulkactions">
                        <select name="action">
                            <option value="-1"><?php echo self::esc(__('Hành động hàng loạt', 'lx-landing')); ?></option>
                            <option value="read"><?php echo self::esc(__('Đánh dấu Đã đọc', 'lx-landing')); ?></option>
                            <option value="unread"><?php echo self::esc(__('Đánh dấu Chưa đọc', 'lx-landing')); ?></option>
                            <option value="delete"><?php echo self::esc(__('Xóa', 'lx-landing')); ?></option>
                        </select>
                        <button type="submit" class="button action"><?php echo self::esc(__('Áp dụng', 'lx-landing')); ?></button>
                    </div>
                    <div class="tablenav-pages">
                        <span class="displaying-num"><?php echo (int) $total_items; ?> <?php echo self::esc(__('mục', 'lx-landing')); ?></span>
                        <?php if ($total_pages > 1) : ?>
                            <span class="pagination-links">
                                <?php if ($paged > 1) : ?>
                                    <a class="prev-page button" href="<?php echo self::esc(add_query_arg('paged', $paged - 1, $form_url)); ?>">&lsaquo;</a>
                                <?php endif; ?>
                                <span class="paging-input"><?php echo $paged; ?> / <?php echo $total_pages; ?></span>
                                <?php if ($paged < $total_pages) : ?>
                                    <a class="next-page button" href="<?php echo self::esc(add_query_arg('paged', $paged + 1, $form_url)); ?>">&rsaquo;</a>
                                <?php endif; ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <td class="manage-column column-cb check-column"><input type="checkbox" onclick="jQuery('.lx-lead-cb').prop('checked', this.checked);"></td>
                            <th style="width:105px;"><?php echo self::esc(__('Trạng thái', 'lx-landing')); ?></th>
                            <?php foreach ($dyn_cols as $col_label) : ?>
                                <th><?php echo self::esc($col_label); ?></th>
                            <?php endforeach; ?>
                            <th style="width:155px;"><?php echo self::esc(__('Ngày gửi', 'lx-landing')); ?></th>
                            <th style="width:100px;"><?php echo self::esc(__('Chi tiết', 'lx-landing')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)) : ?>
                            <tr>
                                <td colspan="<?php echo count($dyn_cols) + 4; ?>"><?php echo self::esc(__('Chưa có lead nào.', 'lx-landing')); ?></td>
                            </tr>
                        <?php else : ?>
                            <?php foreach ($rows as $row) :
                                $vals       = self::unserialize_value($row->form_value);
                                $is_unread  = isset($vals['cfdb7_status']) && $vals['cfdb7_status'] === 'unread';
                                $detail_url = add_query_arg(array('fid' => $fid, 'ufid' => (int) $row->form_id), $base_url);
                                ?>
                                <tr style="<?php echo $is_unread ? 'background-color:#f0fdf4;font-weight:600;' : ''; ?>">
                                    <th scope="row" class="check-column">
                                        <input type="checkbox" class="lx-lead-cb" name="lead_ids[]" value="<?php echo (int) $row->form_id; ?>">
                                    </th>
                                    <td>
                                        <?php if ($is_unread) : ?>
                                            <span style="display:inline-block;padding:2px 7px;border-radius:3px;background:#e8faef;border:1px solid #8fd4a9;color:#006b29;font-size:11px;font-weight:700;"><?php echo self::esc(__('Chưa đọc', 'lx-landing')); ?></span>
                                        <?php else : ?>
                                            <span style="color:#64748b;font-size:12px;"><?php echo self::esc(__('Đã đọc', 'lx-landing')); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <?php foreach ($dyn_cols as $col_key => $col_label) :
                                        $cell = isset($vals[$col_key]) ? $vals[$col_key] : '';
                                        if (is_array($cell)) {
                                            $cell = implode(', ', $cell);
                                        }
                                        $cell_str = html_entity_decode((string) $cell, ENT_QUOTES, 'UTF-8');
                                        if (mb_strlen($cell_str) > 80) {
                                            $cell_str = mb_substr($cell_str, 0, 80) . '…';
                                        }
                                        ?>
                                        <td><a href="<?php echo self::esc($detail_url); ?>" style="color:inherit;text-decoration:none;"><?php echo self::esc($cell_str); ?></a></td>
                                    <?php endforeach; ?>
                                    <td><?php echo self::esc($row->form_date); ?></td>
                                    <td><a href="<?php echo self::esc($detail_url); ?>" class="button button-small"><?php echo self::esc(__('Xem', 'lx-landing')); ?></a></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </form>
        </div>
        <?php
    }

    /**
     * View 3: Submission detail view (auto-marks as read).
     *
     * @param int $fid  Form post ID.
     * @param int $ufid Submission ID.
     */
    private function render_detail_view($fid, $ufid)
    {
        global $wpdb;
        $table_name = self::get_table_name();
        $row        = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table_name} WHERE form_post_id = %d AND form_id = %d LIMIT 1", $fid, $ufid));

        if (!$row) {
            wp_die(__('Không tìm thấy dữ liệu lead.', 'lx-landing'));
        }

        $form_data = self::unserialize_value($row->form_value);
        if (isset($form_data['cfdb7_status']) && $form_data['cfdb7_status'] !== 'read') {
            $form_data['cfdb7_status'] = 'read';
            $wpdb->update(
                $table_name,
                array('form_value' => serialize($form_data)),
                array('form_id' => $ufid, 'form_post_id' => $fid),
                array('%s'),
                array('%d', '%d')
            );
        }

        $upload_dir  = wp_upload_dir();
        $uploads_url = trailingslashit($upload_dir['baseurl']) . 'cfdb7_uploads/';
        $back_url    = add_query_arg('fid', $fid, admin_url('admin.php?page=lx-kit-lead-inbox'));
        ?>
        <div class="wrap">
            <h1>
                <a href="<?php echo self::esc($back_url); ?>" class="button" style="margin-right:8px;">&larr; <?php echo self::esc(__('Quay lại', 'lx-landing')); ?></a>
                <?php echo self::esc(get_the_title($fid) ?: ('Form #' . $fid)); ?> — #<?php echo (int) $ufid; ?>
            </h1>

            <div class="lx-lead-detail-card">
                <div class="lx-lead-detail-meta">
                    <?php echo self::esc(__('Thời gian gửi:', 'lx-landing')); ?>
                    <?php echo self::esc($row->form_date); ?>
                </div>

                <table class="widefat striped">
                    <tbody>
                        <?php foreach ($form_data as $key => $val) :
                            $key = (string) $key;
                            if ($key === 'cfdb7_status' || strpos($key, '_') === 0) {
                                continue;
                            }
                            $label = self::format_field_label($key);
                            ?>
                            <tr>
                                <th style="width:220px;font-weight:600;"><?php echo self::esc($label); ?></th>
                                <td>
                                    <?php if (strpos($key, 'cfdb7_file') !== false && !empty($val)) : ?>
                                        <a href="<?php echo self::esc($uploads_url . basename((string) $val)); ?>" target="_blank" rel="noopener">
                                            <?php echo self::esc($val); ?>
                                        </a>
                                    <?php elseif (is_array($val)) : ?>
                                        <?php echo nl2br(self::esc(html_entity_decode(implode(', ', $val), ENT_QUOTES, 'UTF-8'))); ?>
                                    <?php else : ?>
                                        <?php echo nl2br(self::esc(html_entity_decode((string) $val, ENT_QUOTES, 'UTF-8'))); ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
    }

    /**
     * Export submissions of a form to UTF-8 CSV (Excel compatible).
     */
    public function handle_export_csv()
    {
        if (!current_user_can('manage_options')) {
            wp_die(__('Không có quyền thực hiện thao tác này.', 'lx-landing'));
        }

        $fid = isset($_GET['fid']) ? absint($_GET['fid']) : 0;
        if (!$fid || empty($_GET['_wpnonce']) || !wp_verify_nonce(wp_unslash($_GET['_wpnonce']), 'lx_lead_export_' . $fid)) {
            wp_die(__('Yêu cầu không hợp lệ.', 'lx-landing'));
        }

        global $wpdb;
        $table_name = self::get_table_name();
        $rows       = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table_name} WHERE form_post_id = %d ORDER BY form_id DESC", $fid));

        $all_keys = array();
        $parsed   = array();
        foreach ($rows as $row) {
            $vals = self::unserialize_value($row->form_value);
            foreach ($vals as $k => $v) {
                $k = (string) $k;
                if ($k === 'cfdb7_status' || strpos($k, '_') === 0) {
                    continue;
                }
                if (!isset($all_keys[$k])) {
                    $all_keys[$k] = self::format_field_label($k);
                }
            }
            $parsed[] = array(
                'id'   => (int) $row->form_id,
                'date' => (string) $row->form_date,
                'vals' => $vals,
            );
        }

        $filename = 'lx-leads-form-' . $fid . '-' . gmdate('Y-m-d') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");

        $headers = array_merge(array('ID', __('Ngày gửi', 'lx-landing')), array_values($all_keys));
        fputcsv($out, $headers);

        foreach ($parsed as $item) {
            $line = array($item['id'], $item['date']);
            foreach (array_keys($all_keys) as $k) {
                $val = isset($item['vals'][$k]) ? $item['vals'][$k] : '';
                if (is_array($val)) {
                    $val = implode(', ', $val);
                }
                $line[] = html_entity_decode((string) $val, ENT_QUOTES, 'UTF-8');
            }
            fputcsv($out, $line);
        }

        fclose($out);
        exit;
    }
}

LX_Kit_Lead_Inbox::get_instance();
