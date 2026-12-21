<?php
/**
 * Admin activity log.
 *
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

function lx_activity_log_table_name() {
    global $wpdb;

    return $wpdb->prefix . 'lx_activity_log';
}

function lx_activity_log_install() {
    global $wpdb;

    $schema_version = '1.0.0';
    if (get_option('lx_activity_log_schema_version') === $schema_version) {
        return;
    }

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $table_name = lx_activity_log_table_name();
    $charset_collate = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE {$table_name} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        event varchar(100) NOT NULL,
        object_type varchar(50) NOT NULL DEFAULT '',
        object_id bigint(20) unsigned NOT NULL DEFAULT 0,
        user_id bigint(20) unsigned NOT NULL DEFAULT 0,
        severity varchar(20) NOT NULL DEFAULT 'info',
        message text NOT NULL,
        context longtext NULL,
        ip_address varchar(45) NOT NULL DEFAULT '',
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY event (event),
        KEY object_type (object_type),
        KEY user_id (user_id),
        KEY created_at (created_at)
    ) {$charset_collate};";

    dbDelta($sql);
    update_option('lx_activity_log_schema_version', $schema_version, false);
}
add_action('init', 'lx_activity_log_install', 5);

function lx_activity_log_get_ip() {
    if (empty($_SERVER['REMOTE_ADDR'])) {
        return '';
    }

    return sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']));
}

function lx_activity_log_write($event, $message, $args = array()) {
    global $wpdb;

    $defaults = array(
        'object_type' => '',
        'object_id'   => 0,
        'user_id'     => get_current_user_id(),
        'severity'    => 'info',
        'context'     => array(),
    );
    $args = wp_parse_args($args, $defaults);

    $wpdb->insert(
        lx_activity_log_table_name(),
        array(
            'event'       => sanitize_key($event),
            'object_type' => sanitize_key($args['object_type']),
            'object_id'   => absint($args['object_id']),
            'user_id'     => absint($args['user_id']),
            'severity'    => sanitize_key($args['severity']),
            'message'     => sanitize_text_field($message),
            'context'     => empty($args['context']) ? '' : wp_json_encode($args['context'], JSON_UNESCAPED_UNICODE),
            'ip_address'  => lx_activity_log_get_ip(),
            'created_at'  => current_time('mysql', true),
        ),
        array('%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s')
    );
}

function lx_activity_log_escape($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function lx_activity_log_user_login($user_login, $user) {
    lx_activity_log_write('user_login', 'Đăng nhập thành công: ' . $user_login, array(
        'object_type' => 'user',
        'object_id'   => $user->ID,
        'user_id'     => $user->ID,
    ));
}
add_action('wp_login', 'lx_activity_log_user_login', 10, 2);

function lx_activity_log_user_logout() {
    $user = wp_get_current_user();
    lx_activity_log_write('user_logout', 'Đăng xuất: ' . $user->user_login, array(
        'object_type' => 'user',
        'object_id'   => $user->ID,
        'user_id'     => $user->ID,
    ));
}
add_action('wp_logout', 'lx_activity_log_user_logout');

function lx_activity_log_login_failed($username) {
    lx_activity_log_write('login_failed', 'Đăng nhập thất bại: ' . sanitize_user($username), array(
        'severity' => 'warning',
    ));
}
add_action('wp_login_failed', 'lx_activity_log_login_failed');

function lx_activity_log_user_register($user_id) {
    $user = get_userdata($user_id);
    if (!$user) {
        return;
    }

    lx_activity_log_write('user_created', 'Tạo tài khoản: ' . $user->user_login, array(
        'object_type' => 'user',
        'object_id'   => $user_id,
    ));
}
add_action('user_register', 'lx_activity_log_user_register');

function lx_activity_log_profile_update($user_id, $old_user_data) {
    $user = get_userdata($user_id);
    if (!$user) {
        return;
    }

    lx_activity_log_write('user_updated', 'Cập nhật tài khoản: ' . $user->user_login, array(
        'object_type' => 'user',
        'object_id'   => $user_id,
    ));
}
add_action('profile_update', 'lx_activity_log_profile_update', 10, 2);

function lx_activity_log_deleted_user($user_id, $reassign, $user) {
    $username = $user instanceof WP_User ? $user->user_login : '#' . $user_id;
    lx_activity_log_write('user_deleted', 'Xóa tài khoản: ' . $username, array(
        'object_type' => 'user',
        'object_id'   => $user_id,
        'severity'    => 'warning',
    ));
}
add_action('deleted_user', 'lx_activity_log_deleted_user', 10, 3);

function lx_activity_log_post_saved($post_id, $post, $update) {
    if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id) || $post->post_status === 'auto-draft') {
        return;
    }

    $post_type = get_post_type_object($post->post_type);
    if (!$post_type || !$post_type->public) {
        return;
    }

    $action = $update ? 'Cập nhật' : 'Tạo mới';
    lx_activity_log_write($update ? 'content_updated' : 'content_created', $action . ' ' . $post_type->labels->singular_name . ': ' . $post->post_title, array(
        'object_type' => $post->post_type,
        'object_id'   => $post_id,
        'context'     => array('status' => $post->post_status),
    ));
}
add_action('save_post', 'lx_activity_log_post_saved', 20, 3);

function lx_activity_log_post_deleted($post_id, $post) {
    if (wp_is_post_revision($post_id)) {
        return;
    }

    lx_activity_log_write('content_deleted', 'Xóa nội dung: ' . $post->post_title, array(
        'object_type' => $post->post_type,
        'object_id'   => $post_id,
        'severity'    => 'warning',
    ));
}
add_action('before_delete_post', 'lx_activity_log_post_deleted', 10, 2);

function lx_activity_log_comment_created($comment_id, $comment_approved, $comment_data) {
    lx_activity_log_write('comment_created', 'Có bình luận mới từ ' . $comment_data['comment_author'], array(
        'object_type' => 'comment',
        'object_id'   => $comment_id,
        'context'     => array('approved' => $comment_approved),
    ));
}
add_action('comment_post', 'lx_activity_log_comment_created', 10, 3);

function lx_activity_log_comment_status($new_status, $old_status, $comment) {
    lx_activity_log_write('comment_status', 'Đổi trạng thái bình luận từ ' . $old_status . ' sang ' . $new_status, array(
        'object_type' => 'comment',
        'object_id'   => $comment->comment_ID,
        'context'     => array('old_status' => $old_status, 'new_status' => $new_status),
    ));
}
add_action('transition_comment_status', 'lx_activity_log_comment_status', 10, 3);

function lx_activity_log_plugin_activated($plugin) {
    lx_activity_log_write('plugin_activated', 'Kích hoạt plugin: ' . $plugin, array('object_type' => 'plugin'));
}
add_action('activated_plugin', 'lx_activity_log_plugin_activated');

function lx_activity_log_plugin_deactivated($plugin) {
    lx_activity_log_write('plugin_deactivated', 'Tắt plugin: ' . $plugin, array(
        'object_type' => 'plugin',
        'severity'    => 'warning',
    ));
}
add_action('deactivated_plugin', 'lx_activity_log_plugin_deactivated');

function lx_activity_log_theme_switched($new_name, $new_theme, $old_theme) {
    lx_activity_log_write('theme_switched', 'Đổi giao diện từ ' . $old_theme->get('Name') . ' sang ' . $new_name, array(
        'object_type' => 'theme',
        'severity'    => 'warning',
    ));
}
add_action('switch_theme', 'lx_activity_log_theme_switched', 10, 3);

function lx_activity_log_upgrade_complete($upgrader, $options) {
    if (empty($options['action']) || $options['action'] !== 'update' || empty($options['type'])) {
        return;
    }

    $type = sanitize_key($options['type']);
    $labels = array(
        'core'   => 'WordPress',
        'plugin' => 'plugin',
        'theme'  => 'giao diện',
    );
    $label = isset($labels[$type]) ? $labels[$type] : $type;
    $items = array();

    if (!empty($options['plugins'])) {
        $items = array_map('sanitize_text_field', (array) $options['plugins']);
    } elseif (!empty($options['themes'])) {
        $items = array_map('sanitize_text_field', (array) $options['themes']);
    }

    $message = 'Cập nhật ' . $label;
    if ($items) {
        $message .= ': ' . implode(', ', $items);
    }

    lx_activity_log_write('system_updated', $message, array(
        'object_type' => $type,
        'context'     => array('items' => $items),
    ));
}
add_action('upgrader_process_complete', 'lx_activity_log_upgrade_complete', 10, 2);

function lx_activity_log_order_status($order_id, $old_status, $new_status) {
    lx_activity_log_write('order_status', 'Đơn hàng #' . $order_id . ': ' . $old_status . ' → ' . $new_status, array(
        'object_type' => 'shop_order',
        'object_id'   => $order_id,
        'context'     => array('old_status' => $old_status, 'new_status' => $new_status),
    ));
}
add_action('woocommerce_order_status_changed', 'lx_activity_log_order_status', 10, 3);

function lx_activity_log_schedule_cleanup() {
    if (!wp_next_scheduled('lx_activity_log_daily_cleanup')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'lx_activity_log_daily_cleanup');
    }
}
add_action('init', 'lx_activity_log_schedule_cleanup');

function lx_activity_log_cleanup_old_entries() {
    global $wpdb;

    $cutoff = gmdate('Y-m-d H:i:s', time() - (30 * DAY_IN_SECONDS));
    $wpdb->query($wpdb->prepare(
        'DELETE FROM ' . lx_activity_log_table_name() . ' WHERE created_at < %s',
        $cutoff
    ));
}
add_action('lx_activity_log_daily_cleanup', 'lx_activity_log_cleanup_old_entries');

function lx_activity_log_admin_menu() {
    add_submenu_page(
        'lx-kit-pro',
        __('Nhật ký hoạt động', 'lx-landing'),
        __('Nhật ký hoạt động', 'lx-landing'),
        'manage_options',
        'lx-activity-log',
        'lx_activity_log_admin_page',
        10
    );
}
add_action('admin_menu', 'lx_activity_log_admin_menu', 30);

function lx_activity_log_legacy_redirect() {
    if (!is_admin() || !isset($_GET['page'])) {
        return;
    }
    global $pagenow;
    if ($pagenow === 'index.php' && sanitize_key(wp_unslash($_GET['page'])) === 'lx-activity-log') {
        wp_safe_redirect(admin_url('admin.php?page=lx-activity-log'));
        exit;
    }
}
add_action('admin_menu', 'lx_activity_log_legacy_redirect', 99);

function lx_activity_log_event_labels() {
    return array(
        'user_login'         => 'Đăng nhập',
        'user_logout'        => 'Đăng xuất',
        'login_failed'       => 'Đăng nhập thất bại',
        'user_created'       => 'Tạo tài khoản',
        'user_updated'       => 'Cập nhật tài khoản',
        'user_deleted'       => 'Xóa tài khoản',
        'content_created'    => 'Tạo nội dung',
        'content_updated'    => 'Cập nhật nội dung',
        'content_deleted'    => 'Xóa nội dung',
        'comment_created'    => 'Bình luận mới',
        'comment_status'     => 'Trạng thái bình luận',
        'plugin_activated'   => 'Kích hoạt plugin',
        'plugin_deactivated' => 'Tắt plugin',
        'theme_switched'     => 'Đổi giao diện',
        'system_updated'     => 'Cập nhật hệ thống',
        'order_status'       => 'Trạng thái đơn hàng',
    );
}

function lx_activity_log_admin_page() {
    if (!current_user_can('manage_options')) {
        wp_die(__('Bạn không có quyền truy cập trang này.', 'lx-landing'));
    }

    global $wpdb;

    $table_name = lx_activity_log_table_name();
    $per_page = 25;
    $current_page = max(1, isset($_GET['paged']) ? absint($_GET['paged']) : 1);
    $selected_event = isset($_GET['event']) ? sanitize_key(wp_unslash($_GET['event'])) : '';
    $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
    $where = array('1=1');
    $values = array();

    if ($selected_event !== '') {
        $where[] = 'event = %s';
        $values[] = $selected_event;
    }
    if ($search !== '') {
        $where[] = '(message LIKE %s OR ip_address LIKE %s)';
        $like = '%' . $wpdb->esc_like($search) . '%';
        $values[] = $like;
        $values[] = $like;
    }

    $where_sql = implode(' AND ', $where);
    $count_sql = "SELECT COUNT(*) FROM {$table_name} WHERE {$where_sql}";
    $total_items = (int) $wpdb->get_var($values ? $wpdb->prepare($count_sql, $values) : $count_sql);
    $offset = ($current_page - 1) * $per_page;
    $query_values = array_merge($values, array($per_page, $offset));
    $rows_sql = "SELECT * FROM {$table_name} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
    $rows = $wpdb->get_results($wpdb->prepare($rows_sql, $query_values));
    $total_pages = max(1, (int) ceil($total_items / $per_page));
    $event_labels = lx_activity_log_event_labels();
    ?>
    <div class="wrap">
        <h1><?php echo lx_activity_log_escape(__('Nhật ký hoạt động', 'lx-landing')); ?></h1>
        <p><?php echo lx_activity_log_escape(__('Theo dõi các thay đổi quan trọng trên website. Nhật ký quá 30 ngày được tự động xóa mỗi ngày.', 'lx-landing')); ?></p>

        <?php if (isset($_GET['deleted'])) : ?>
            <div class="notice notice-success is-dismissible"><p><?php echo lx_activity_log_escape(__('Đã xóa nhật ký thành công.', 'lx-landing')); ?></p></div>
        <?php endif; ?>

        <form method="get" action="<?php echo lx_activity_log_escape(admin_url('admin.php')); ?>">
            <input type="hidden" name="page" value="lx-activity-log">
            <select name="event">
                <option value=""><?php echo lx_activity_log_escape(__('Tất cả sự kiện', 'lx-landing')); ?></option>
                <?php foreach ($event_labels as $event => $label) : ?>
                    <option value="<?php echo lx_activity_log_escape($event); ?>" <?php selected($selected_event, $event); ?>><?php echo lx_activity_log_escape($label); ?></option>
                <?php endforeach; ?>
            </select>
            <input type="search" name="s" value="<?php echo lx_activity_log_escape($search); ?>" placeholder="Tìm nội dung hoặc IP">
            <button type="submit" class="button"><?php echo lx_activity_log_escape(__('Lọc', 'lx-landing')); ?></button>
        </form>

        <form method="post" action="<?php echo lx_activity_log_escape(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="lx_activity_log_delete">
            <?php wp_nonce_field('lx_activity_log_delete'); ?>
            <p>
                <button type="submit" name="delete_type" value="expired" class="button"><?php echo lx_activity_log_escape(__('Xóa log quá 30 ngày', 'lx-landing')); ?></button>
                <button type="submit" name="delete_type" value="all" class="button button-secondary"><?php echo lx_activity_log_escape(__('Xóa toàn bộ log', 'lx-landing')); ?></button>
            </p>
        </form>

        <table class="widefat fixed striped">
            <thead>
                <tr>
                    <th><?php echo lx_activity_log_escape(__('Thời gian', 'lx-landing')); ?></th>
                    <th><?php echo lx_activity_log_escape(__('Người dùng', 'lx-landing')); ?></th>
                    <th><?php echo lx_activity_log_escape(__('Sự kiện', 'lx-landing')); ?></th>
                    <th><?php echo lx_activity_log_escape(__('Nội dung', 'lx-landing')); ?></th>
                    <th><?php echo lx_activity_log_escape(__('Đối tượng', 'lx-landing')); ?></th>
                    <th><?php echo lx_activity_log_escape(__('IP', 'lx-landing')); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows) : ?>
                    <tr><td colspan="6"><?php echo lx_activity_log_escape(__('Chưa có nhật ký hoạt động.', 'lx-landing')); ?></td></tr>
                <?php else : ?>
                    <?php foreach ($rows as $row) : ?>
                        <?php $user = $row->user_id ? get_userdata($row->user_id) : false; ?>
                        <tr>
                            <td><?php echo lx_activity_log_escape(get_date_from_gmt($row->created_at, 'd/m/Y H:i:s')); ?></td>
                            <td><?php echo lx_activity_log_escape($user ? $user->display_name : 'Khách/Hệ thống'); ?></td>
                            <td><?php echo lx_activity_log_escape(isset($event_labels[$row->event]) ? $event_labels[$row->event] : $row->event); ?></td>
                            <td><?php echo lx_activity_log_escape($row->message); ?></td>
                            <td><?php echo lx_activity_log_escape($row->object_type . ($row->object_id ? ' #' . $row->object_id : '')); ?></td>
                            <td><?php echo lx_activity_log_escape($row->ip_address); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <?php if ($total_pages > 1) : ?>
            <div class="tablenav"><div class="tablenav-pages">
                <?php echo paginate_links(array(
                    'base'      => add_query_arg('paged', '%#%'),
                    'format'    => '',
                    'current'   => $current_page,
                    'total'     => $total_pages,
                    'prev_text' => '‹',
                    'next_text' => '›',
                )); ?>
            </div></div>
        <?php endif; ?>
    </div>
    <?php
}

function lx_activity_log_delete_handler() {
    if (!current_user_can('manage_options')) {
        wp_die(__('Bạn không có quyền thực hiện thao tác này.', 'lx-landing'));
    }

    check_admin_referer('lx_activity_log_delete');

    global $wpdb;
    $delete_type = isset($_POST['delete_type']) ? sanitize_key(wp_unslash($_POST['delete_type'])) : '';
    if ($delete_type === 'all') {
        $wpdb->query('DELETE FROM ' . lx_activity_log_table_name());
    } elseif ($delete_type === 'expired') {
        lx_activity_log_cleanup_old_entries();
    }

    wp_safe_redirect(add_query_arg(array('page' => 'lx-activity-log', 'deleted' => 1), admin_url('admin.php')));
    exit;
}
add_action('admin_post_lx_activity_log_delete', 'lx_activity_log_delete_handler');
