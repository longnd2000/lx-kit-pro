<?php
/**
 * WordPress Local Reset Tool (Xóa trắng WP biến thành WP mới tinh)
 *
 * Dùng cho môi trường phát triển/local dùng chung 1 source code cho nhiều dự án:
 * - Xóa toàn bộ bài viết, trang, CPT, postmeta/ACF, danh mục, bình luận, bảng plugin.
 * - Xóa toàn bộ Theme Settings / ACF Options / Plugin Options (trừ cấu hình lõi để site & admin hoạt động).
 * - Xóa toàn bộ file ảnh & thư mục trong wp-content/uploads/.
 * - Giữ nguyên toàn bộ tài khoản người dùng (wp_users, wp_usermeta) để đăng nhập lại Admin bình thường.
 *
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Render nội dung khối Reset WordPress trong Theme Settings > Cài đặt chung.
 *
 * @return string
 */
function lx_get_wp_reset_settings_html()
{
    $html  = '<div class="lx-wp-reset-box" style="background:#fff5f5;border:1px solid #fecaca;border-radius:8px;padding:16px 20px;max-width:760px;">';
    $html .= '<p style="margin:0 0 10px;color:#991b1b;font-weight:700;font-size:14px;">' . htmlspecialchars(__('Cảnh báo: Hành động này sẽ xóa vĩnh viễn toàn bộ dữ liệu dự án hiện tại!', 'lx-landing'), ENT_QUOTES, 'UTF-8') . '</p>';
    $html .= '<div style="display:flex;flex-wrap:wrap;gap:16px;margin-bottom:14px;font-size:13px;line-height:1.5;">';
    $html .= '<div style="flex:1;min-width:260px;">';
    $html .= '<strong style="color:#b91c1c;display:block;margin-bottom:4px;">' . htmlspecialchars(__('Sẽ bị XÓA SẠCH:', 'lx-landing'), ENT_QUOTES, 'UTF-8') . '</strong>';
    $html .= '<ul style="margin:0;padding-left:18px;color:#7f1d1d;">';
    $html .= '<li>' . htmlspecialchars(__('Tất cả Bài viết, Trang, Sản phẩm, CPT & Post Meta (ACF, SEO, Flex Builder)', 'lx-landing'), ENT_QUOTES, 'UTF-8') . '</li>';
    $html .= '<li>' . htmlspecialchars(__('Tất cả Danh mục, Thẻ, Menu & Bình luận', 'lx-landing'), ENT_QUOTES, 'UTF-8') . '</li>';
    $html .= '<li>' . htmlspecialchars(__('Toàn bộ cài đặt Theme Settings, LX Woo Settings & Options plugin', 'lx-landing'), ENT_QUOTES, 'UTF-8') . '</li>';
    $html .= '<li>' . htmlspecialchars(__('Dữ liệu trong các bảng mở rộng của plugin (CFDB7, WooCommerce, Yoast...)', 'lx-landing'), ENT_QUOTES, 'UTF-8') . '</li>';
    $html .= '<li>' . htmlspecialchars(__('Toàn bộ file ảnh & media trong thư mục wp-content/uploads/', 'lx-landing'), ENT_QUOTES, 'UTF-8') . '</li>';
    $html .= '</ul>';
    $html .= '</div>';
    $html .= '<div style="flex:1;min-width:240px;">';
    $html .= '<strong style="color:#15803d;display:block;margin-bottom:4px;">' . htmlspecialchars(__('Sẽ được GIỮ LẠI:', 'lx-landing'), ENT_QUOTES, 'UTF-8') . '</strong>';
    $html .= '<ul style="margin:0;padding-left:18px;color:#166534;">';
    $html .= '<li>' . htmlspecialchars(__('Toàn bộ tài khoản & mật khẩu Admin/User hiện có (đăng nhập lại bình thường)', 'lx-landing'), ENT_QUOTES, 'UTF-8') . '</li>';
    $html .= '<li>' . htmlspecialchars(__('URL website (siteurl, home) & phân quyền User Roles', 'lx-landing'), ENT_QUOTES, 'UTF-8') . '</li>';
    $html .= '<li>' . htmlspecialchars(__('Theme hiện tại (lx-landing) & các Plugin đang kích hoạt', 'lx-landing'), ENT_QUOTES, 'UTF-8') . '</li>';
    $html .= '</ul>';
    $html .= '</div>';
    $html .= '</div>';
    $html .= '<button type="button" id="lx_open_wp_reset_modal_btn" class="button" style="background:#dc2626;border-color:#b91c1c;color:#fff;font-weight:600;height:38px;padding:0 18px;border-radius:6px;">' . htmlspecialchars(__('Xóa trắng & Cài mới WordPress', 'lx-landing'), ENT_QUOTES, 'UTF-8') . '</button>';
    $html .= '</div>';

    return $html;
}

/**
 * Hiển thị thông báo sau khi Reset thành công.
 */
add_action('admin_notices', 'lx_wp_reset_admin_notice');
function lx_wp_reset_admin_notice()
{
    if (!current_user_can('manage_options')) {
        return;
    }

    if (isset($_GET['lx_wp_reset']) && $_GET['lx_wp_reset'] === 'success') {
        echo '<div class="notice notice-success is-dismissible"><p><strong>' .
            htmlspecialchars(__('WordPress đã được xóa trắng và cài đặt lại như mới!', 'lx-landing'), ENT_QUOTES, 'UTF-8') .
            '</strong> ' .
            htmlspecialchars(__('Toàn bộ dữ liệu cũ và file ảnh đã được dọn sạch. Tài khoản đăng nhập của bạn vẫn được giữ nguyên.', 'lx-landing'), ENT_QUOTES, 'UTF-8') .
            '</p></div>';
    }
}

/**
 * Render Modal xác nhận 2 lớp + JS xử lý AJAX ở trang Theme Settings > Cài đặt chung.
 */
add_action('admin_footer', 'lx_wp_reset_admin_modal_and_js');
function lx_wp_reset_admin_modal_and_js()
{
    if (!current_user_can('manage_options')) {
        return;
    }

    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    $page   = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
    if ($page !== 'theme-settings-general' && (!$screen || strpos($screen->id, 'theme-settings-general') === false)) {
        return;
    }

    $nonce        = wp_create_nonce('lx_wp_reset_nonce');
    $redirect_url = admin_url('admin.php?page=theme-settings-general&lx_wp_reset=success');
    ?>
    <div id="lx_wp_reset_modal" style="display:none;position:fixed;inset:0;z-index:100050;background:rgba(15,23,42,0.68);align-items:center;justify-content:center;padding:16px;">
        <div style="background:#fff;border-radius:10px;max-width:480px;width:100%;padding:24px;box-shadow:0 20px 50px rgba(0,0,0,0.28);font-family:inherit;">
            <h2 style="margin:0 0 10px;font-size:18px;color:#b91c1c;display:flex;align-items:center;gap:8px;">
                <span class="dashicons dashicons-warning" style="font-size:22px;width:22px;height:22px;color:#dc2626;"></span>
                <?php echo htmlspecialchars(__('Xác nhận xóa trắng WordPress', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
            </h2>
            <p style="margin:0 0 14px;font-size:13px;line-height:1.5;color:#334155;">
                <?php echo htmlspecialchars(__('Toàn bộ bài viết, trang, sản phẩm, field meta, cài đặt Theme Settings và tất cả hình ảnh trong wp-content/uploads/ sẽ bị xóa vĩnh viễn.', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
            </p>
            <label style="display:flex;align-items:flex-start;gap:8px;margin-bottom:14px;font-size:13px;color:#1e293b;cursor:pointer;">
                <input type="checkbox" id="lx_wp_reset_confirm_check" style="margin-top:3px;">
                <span><?php echo htmlspecialchars(__('Tôi hiểu hành động này không thể hoàn tác và muốn đưa WordPress về trạng thái mới tinh (giữ lại tài khoản đăng nhập).', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
            </label>
            <div style="margin-bottom:16px;">
                <label for="lx_wp_reset_confirm_input" style="display:block;font-size:13px;font-weight:600;color:#1e293b;margin-bottom:6px;">
                    <?php echo htmlspecialchars(__('Nhập chính xác chữ RESET để xác nhận:', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                </label>
                <input type="text" id="lx_wp_reset_confirm_input" autocomplete="off" placeholder="RESET" style="width:100%;height:38px;padding:0 12px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;font-weight:600;letter-spacing:1px;">
            </div>
            <div id="lx_wp_reset_status" style="display:none;margin-bottom:12px;font-size:13px;font-weight:500;"></div>
            <div style="display:flex;justify-content:flex-end;gap:10px;">
                <button type="button" id="lx_wp_reset_cancel_btn" class="button" style="height:36px;padding:0 16px;">
                    <?php echo htmlspecialchars(__('Hủy bỏ', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                </button>
                <button type="button" id="lx_wp_reset_execute_btn" class="button" disabled style="background:#dc2626;border-color:#b91c1c;color:#fff;font-weight:600;height:36px;padding:0 16px;opacity:0.5;cursor:not-allowed;">
                    <?php echo htmlspecialchars(__('Xác nhận xóa trắng ngay', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                </button>
            </div>
        </div>
    </div>

    <script type="text/javascript">
    jQuery(document).ready(function($) {
        var $modal   = $('#lx_wp_reset_modal');
        var $check   = $('#lx_wp_reset_confirm_check');
        var $input   = $('#lx_wp_reset_confirm_input');
        var $execBtn = $('#lx_wp_reset_execute_btn');
        var $cancel  = $('#lx_wp_reset_cancel_btn');
        var $status  = $('#lx_wp_reset_status');

        function syncExecuteState() {
            var isChecked = $check.is(':checked');
            var isTyped   = $.trim($input.val()).toUpperCase() === 'RESET';
            var ready     = isChecked && isTyped;

            $execBtn.prop('disabled', !ready).css({
                opacity: ready ? '1' : '0.5',
                cursor: ready ? 'pointer' : 'not-allowed'
            });
        }

        $(document).on('click', '#lx_open_wp_reset_modal_btn', function(e) {
            e.preventDefault();
            $check.prop('checked', false);
            $input.val('');
            $status.hide().text('');
            $cancel.prop('disabled', false);
            syncExecuteState();
            $modal.css('display', 'flex');
            setTimeout(function() { $input.focus(); }, 60);
        });

        $cancel.on('click', function() {
            $modal.hide();
        });

        $modal.on('click', function(e) {
            if (e.target === this && !$execBtn.data('running')) {
                $modal.hide();
            }
        });

        $check.on('change', syncExecuteState);
        $input.on('input keyup', syncExecuteState);

        $execBtn.on('click', function() {
            if ($execBtn.prop('disabled') || $execBtn.data('running')) {
                return;
            }

            $execBtn.data('running', true).prop('disabled', true).css('opacity', '0.6');
            $cancel.prop('disabled', true);
            $status.show().css('color', '#475569').text('<?php echo htmlspecialchars(__('Đang xóa dữ liệu database và dọn sạch thư mục uploads...', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>');

            $.post(ajaxurl, {
                action: 'lx_reset_wordpress',
                nonce: '<?php echo htmlspecialchars($nonce, ENT_QUOTES, 'UTF-8'); ?>',
                confirm_text: $.trim($input.val())
            }, function(res) {
                if (res && res.success) {
                    $status.css('color', '#15803d').text('<?php echo htmlspecialchars(__('Xóa trắng thành công! Đang tải lại trang...', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>');
                    window.location.href = (res.data && res.data.redirect) ? res.data.redirect : '<?php echo htmlspecialchars($redirect_url, ENT_QUOTES, 'UTF-8'); ?>';
                } else {
                    var msg = (res && res.data && res.data.message) ? res.data.message : '<?php echo htmlspecialchars(__('Có lỗi xảy ra khi reset WordPress.', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>';
                    $status.css('color', '#dc2626').text(msg);
                    $execBtn.data('running', false);
                    $cancel.prop('disabled', false);
                    syncExecuteState();
                }
            }).fail(function() {
                $status.css('color', '#dc2626').text('<?php echo htmlspecialchars(__('Không thể kết nối máy chủ hoặc quá thời gian xử lý.', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>');
                $execBtn.data('running', false);
                $cancel.prop('disabled', false);
                syncExecuteState();
            });
        });
    });
    </script>
    <?php
}

/**
 * Xóa đệ quy toàn bộ file và thư mục con bên trong thư mục uploads (giữ lại thư mục gốc uploads/).
 *
 * @param string $dir Đường dẫn thư mục cần dọn sạch.
 * @return int Số file/thư mục đã xóa.
 */
function lx_wp_reset_clear_directory($dir)
{
    if (!is_string($dir) || $dir === '' || !is_dir($dir)) {
        return 0;
    }

    $deleted = 0;
    $items   = @scandir($dir);
    if (!is_array($items)) {
        return 0;
    }

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path) && !is_link($path)) {
            $deleted += lx_wp_reset_clear_directory($path);
            if (@rmdir($path)) {
                $deleted++;
            }
        } else {
            if (@unlink($path)) {
                $deleted++;
            }
        }
    }

    return $deleted;
}

/**
 * AJAX Handler: Thực thi xóa trắng WordPress về trạng thái mới tinh (giữ lại tài khoản).
 */
add_action('wp_ajax_lx_reset_wordpress', 'lx_ajax_reset_wordpress');
function lx_ajax_reset_wordpress()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Bạn không có quyền thực hiện thao tác này.', 'lx-landing')], 403);
    }

    if (!check_ajax_referer('lx_wp_reset_nonce', 'nonce', false)) {
        wp_send_json_error(['message' => __('Phiên làm việc đã hết hạn, vui lòng tải lại trang và thử lại.', 'lx-landing')], 403);
    }

    $confirm_text = isset($_POST['confirm_text']) ? strtoupper(trim(sanitize_text_field(wp_unslash($_POST['confirm_text'])))) : '';
    if ($confirm_text !== 'RESET') {
        wp_send_json_error(['message' => __('Vui lòng nhập chính xác chữ RESET để xác nhận.', 'lx-landing')], 400);
    }

    global $wpdb;

    if (function_exists('set_time_limit')) {
        @set_time_limit(0);
    }

    $current_user_id = get_current_user_id();
    $prefix          = $wpdb->prefix;

    // 1. Lưu lại các option cốt lõi để site, phân quyền và theme/plugin vẫn hoạt động bình thường
    $preserved_option_names = [
        'siteurl',
        'home',
        'template',
        'stylesheet',
        'active_plugins',
        $prefix . 'user_roles',
        'admin_email',
        'db_version',
        'initial_db_version',
        'WPLANG',
        'timezone_string',
        'gmt_offset',
        'date_format',
        'time_format',
        'start_of_week',
        'blog_charset',
        'permalink_structure',
        'users_can_register',
        'default_role',
    ];

    $placeholders    = implode(',', array_fill(0, count($preserved_option_names), '%s'));
    $preserved_query = $wpdb->prepare(
        "SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name IN ({$placeholders})",
        $preserved_option_names
    );
    $preserved_rows  = $wpdb->get_results($preserved_query, ARRAY_A);

    // 2. Tắt kiểm tra khóa ngoại tạm thời để truncate sạch mọi bảng
    $wpdb->query('SET FOREIGN_KEY_CHECKS = 0');

    $core_truncate_tables = [
        $wpdb->posts,
        $wpdb->postmeta,
        $wpdb->comments,
        $wpdb->commentmeta,
        $wpdb->terms,
        $wpdb->term_taxonomy,
        $wpdb->term_relationships,
        $wpdb->termmeta,
        $wpdb->links,
    ];

    // Thu thập thêm toàn bộ bảng custom có cùng table prefix (WooCommerce, CFDB7, Yoast, Action Scheduler, LX...)
    $like_prefix = $wpdb->esc_like($prefix) . '%';
    $all_tables  = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $like_prefix));

    $skip_tables = [
        $wpdb->users,
        $wpdb->usermeta,
        $wpdb->options,
    ];

    $tables_to_truncate = $core_truncate_tables;
    if (is_array($all_tables)) {
        foreach ($all_tables as $table_name) {
            if (in_array($table_name, $skip_tables, true) || in_array($table_name, $tables_to_truncate, true)) {
                continue;
            }
            $tables_to_truncate[] = $table_name;
        }
    }

    foreach ($tables_to_truncate as $table_name) {
        if (!empty($table_name)) {
            $wpdb->query("TRUNCATE TABLE `{$table_name}`");
        }
    }

    // 3. Làm sạch hoàn toàn bảng wp_options và khôi phục các option cốt lõi
    $wpdb->query("TRUNCATE TABLE `{$wpdb->options}`");

    $restored_names = [];
    if (is_array($preserved_rows)) {
        foreach ($preserved_rows as $row) {
            if (empty($row['option_name'])) {
                continue;
            }
            $wpdb->insert(
                $wpdb->options,
                [
                    'option_name'  => $row['option_name'],
                    'option_value' => $row['option_value'],
                    'autoload'     => !empty($row['autoload']) ? $row['autoload'] : 'yes',
                ],
                ['%s', '%s', '%s']
            );
            $restored_names[$row['option_name']] = true;
        }
    }

    // Khởi tạo lại các option mặc định của một WordPress mới tinh
    $fresh_defaults = [
        'blogname'                      => __('WordPress Mới', 'lx-landing'),
        'blogdescription'               => '',
        'show_on_front'                 => 'posts',
        'page_on_front'                 => '0',
        'page_for_posts'                => '0',
        'default_category'              => '1',
        'uploads_use_yearmonth_folders' => '1',
        'blog_public'                   => '1',
        'cron'                          => serialize([]),
    ];

    foreach ($fresh_defaults as $opt_name => $opt_val) {
        if (!isset($restored_names[$opt_name])) {
            $wpdb->insert(
                $wpdb->options,
                [
                    'option_name'  => $opt_name,
                    'option_value' => $opt_val,
                    'autoload'     => ($opt_name === 'cron') ? 'no' : 'yes',
                ],
                ['%s', '%s', '%s']
            );
        }
    }

    // Đảm bảo danh mục mặc định (ID = 1) tồn tại để WordPress không lỗi khi tạo bài viết mới
    $wpdb->insert(
        $wpdb->terms,
        [
            'term_id'    => 1,
            'name'       => __('Chưa phân loại', 'lx-landing'),
            'slug'       => 'chua-phan-loai',
            'term_group' => 0,
        ],
        ['%d', '%s', '%s', '%d']
    );
    $wpdb->insert(
        $wpdb->term_taxonomy,
        [
            'term_taxonomy_id' => 1,
            'term_id'          => 1,
            'taxonomy'         => 'category',
            'description'      => '',
            'parent'           => 0,
            'count'            => 0,
        ],
        ['%d', '%d', '%s', '%s', '%d', '%d']
    );

    // Đảm bảo User Roles tồn tại nếu trước đó bị thiếu trong wp_options
    if (!isset($restored_names[$prefix . 'user_roles'])) {
        if (!function_exists('populate_roles')) {
            require_once ABSPATH . 'wp-admin/includes/schema.php';
        }
        if (function_exists('populate_roles')) {
            populate_roles();
        }
    }

    $wpdb->query('SET FOREIGN_KEY_CHECKS = 1');

    // 4. Xóa toàn bộ file ảnh & thư mục trong wp-content/uploads/
    $upload_dir = wp_upload_dir();
    $basedir    = isset($upload_dir['basedir']) ? $upload_dir['basedir'] : '';
    if ($basedir !== '' && is_dir($basedir) && strpos(str_replace('\\', '/', $basedir), '/uploads') !== false) {
        lx_wp_reset_clear_directory($basedir);
        @file_put_contents($basedir . DIRECTORY_SEPARATOR . 'index.php', "<?php\n// Silence is golden.\n");
    }

    // 5. Xóa cache, flush rewrite rules và giữ phiên đăng nhập hiện tại
    wp_cache_flush();
    if (function_exists('flush_rewrite_rules')) {
        flush_rewrite_rules(false);
    }

    if ($current_user_id > 0) {
        wp_set_auth_cookie($current_user_id, true);
    }

    wp_send_json_success([
        'message'  => __('WordPress đã được xóa trắng thành công.', 'lx-landing'),
        'redirect' => admin_url('admin.php?page=theme-settings-general&lx_wp_reset=success'),
    ]);
}
