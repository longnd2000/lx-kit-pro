<?php
/**
 * Site Disk Quota & Upload Lock Monitor (Excluding SQL)
 *
 * Theo dõi dung lượng ổ đĩa thực tế của website trong thư mục wp-content/* (không tính core/thư mục ngoài cùng cấp wp-config.php và không bao gồm SQL Database),
 * hiển thị thanh tiến trình + cảnh báo trong Trang quản trị (Dashboard, Admin Bar, Media),
 * và tự động tạm khóa chức năng upload ảnh khi đạt giới hạn dung lượng/site.
 *
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('LX_SITE_DISK_QUOTA_BYTES')) {
    define('LX_SITE_DISK_QUOTA_BYTES', 1048576000); // Mặc định 1000 MB (1000 * 1024 * 1024 bytes)
}

if (!defined('LX_DISK_QUOTA_TRANSIENT')) {
    define('LX_DISK_QUOTA_TRANSIENT', 'lx_site_disk_quota_stats_v2');
}

/**
 * Kiểm tra tính năng theo dõi dung lượng Disk có đang bật không.
 */
function lx_is_disk_quota_monitor_enabled()
{
    if (function_exists('lx_kit_is_module_enabled') && !lx_kit_is_module_enabled('disk_quota')) {
        return false;
    }
    $val = function_exists('get_option') ? get_option('options_lx_disk_quota_enabled', null) : null;
    if ($val !== null && $val !== '') {
        return ($val === '1' || $val === 1 || $val === true);
    }
    return true;
}

/**
 * Trả về giới hạn dung lượng lưu trữ tối đa cho mỗi site (bytes).
 * Nếu không đặt hoặc <= 0 thì trả về 0 (chỉ hiển thị dung lượng đang dùng, không giới hạn).
 */
function lx_get_site_disk_quota_limit()
{
    $limit_mb = function_exists('get_option') ? get_option('options_lx_disk_quota_limit_mb', '') : '';
    if (($limit_mb === '' || $limit_mb === false) && function_exists('lx_get_field')) {
        $limit_mb = lx_get_field('lx_disk_quota_limit_mb', 'option');
    }

    if ($limit_mb !== '' && $limit_mb !== false && is_numeric($limit_mb) && (int) $limit_mb > 0) {
        $default_bytes = (int) $limit_mb * 1024 * 1024;
    } else {
        $default_bytes = 0;
    }

    $limit = (int) apply_filters('lx_site_disk_quota_bytes', $default_bytes);
    return $limit > 0 ? $limit : 0;
}

/**
 * Định dạng kích thước byte sang chuỗi dễ đọc theo hệ nhị phân (B, KB, MB, GB).
 */
function lx_format_disk_bytes($bytes, $decimals = 1)
{
    $bytes = max(0, (float) $bytes);
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $pow   = $bytes > 0 ? (int) floor(log($bytes, 1024)) : 0;
    $pow   = min($pow, count($units) - 1);
    $val   = $bytes / pow(1024, $pow);

    if ($pow === 0) {
        return (string) round($val) . ' B';
    }

    $formatted = number_format($val, (int) $decimals, '.', ',');
    if (strpos($formatted, '.') !== false) {
        $formatted = rtrim(rtrim($formatted, '0'), '.');
    }

    return $formatted . ' ' . $units[$pow];
}

/**
 * Quét toàn bộ file thuộc website từ wp-content/* trở đi (không quét ngoài cùng cấp wp-config.php và không bao gồm SQL database).
 */
function lx_scan_site_disk_usage()
{
    $content_root = defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : (ABSPATH . 'wp-content');
    $content_root = wp_normalize_path(untrailingslashit($content_root));

    $uploads_dir  = wp_upload_dir();
    $uploads_root = !empty($uploads_dir['basedir'])
        ? wp_normalize_path(untrailingslashit($uploads_dir['basedir']))
        : ($content_root . '/uploads');

    $plugins_root = defined('WP_PLUGIN_DIR')
        ? wp_normalize_path(untrailingslashit(WP_PLUGIN_DIR))
        : ($content_root . '/plugins');

    $themes_root = wp_normalize_path(untrailingslashit(get_theme_root()));

    $uploads_prefix = $uploads_root . '/';
    $plugins_prefix = $plugins_root . '/';
    $themes_prefix  = $themes_root . '/';

    $breakdown = [
        'uploads'    => 0,
        'themes'     => 0,
        'plugins'    => 0,
        'core_other' => 0,
    ];
    $total_bytes = 0;
    $file_count  = 0;

    if (is_dir($content_root) && class_exists('RecursiveDirectoryIterator')) {
        try {
            $dir_flags = FilesystemIterator::SKIP_DOTS;
            $dir_iter  = new RecursiveDirectoryIterator($content_root, $dir_flags);
            $iterator  = new RecursiveIteratorIterator(
                $dir_iter,
                RecursiveIteratorIterator::SELF_FIRST,
                RecursiveIteratorIterator::CATCH_GET_CHILD
            );

            foreach ($iterator as $file_info) {
                try {
                    if (!$file_info->isFile() || $file_info->isLink()) {
                        continue;
                    }

                    $size = (int) $file_info->getSize();
                    if ($size < 0) {
                        continue;
                    }

                    $total_bytes += $size;
                    $file_count++;

                    $path = wp_normalize_path($file_info->getPathname());

                    if (strpos($path, $uploads_prefix) === 0) {
                        $breakdown['uploads'] += $size;
                    } elseif (strpos($path, $themes_prefix) === 0) {
                        $breakdown['themes'] += $size;
                    } elseif (strpos($path, $plugins_prefix) === 0) {
                        $breakdown['plugins'] += $size;
                    } else {
                        $breakdown['core_other'] += $size;
                    }
                } catch (Exception $e) {
                    continue;
                }
            }
        } catch (Exception $e) {
            // Bỏ qua thư mục không có quyền đọc
        }
    }

    return [
        'used_bytes' => $total_bytes,
        'breakdown'  => $breakdown,
        'file_count' => $file_count,
        'scanned_at' => (int) current_time('timestamp'),
    ];
}

/**
 * Lấy thống kê dung lượng lưu trữ (có cache transient 15 phút để đảm bảo tốc độ Admin).
 */
function lx_get_site_disk_quota_stats($force_refresh = false)
{
    $cached = $force_refresh ? false : get_transient(LX_DISK_QUOTA_TRANSIENT);
    if (!is_array($cached) || !isset($cached['used_bytes'])) {
        $cached = lx_scan_site_disk_usage();
        set_transient(LX_DISK_QUOTA_TRANSIENT, $cached, 15 * MINUTE_IN_SECONDS);
    }

    $limit_bytes     = lx_get_site_disk_quota_limit();
    $has_limit       = ($limit_bytes > 0);
    $used_bytes      = max(0, (int) $cached['used_bytes']);
    $remaining_bytes = $has_limit ? max(0, $limit_bytes - $used_bytes) : 0;
    $raw_percent     = $has_limit ? round(($used_bytes / $limit_bytes) * 100, 1) : 0;
    $percent         = $has_limit ? min(100, max(0, $raw_percent)) : 0;
    $is_locked       = ($has_limit && $used_bytes >= $limit_bytes);

    if (!$has_limit) {
        $status = 'unlimited';
    } elseif ($is_locked) {
        $status = 'locked';
    } elseif ($raw_percent >= 90) {
        $status = 'critical';
    } elseif ($raw_percent >= 75) {
        $status = 'warning';
    } else {
        $status = 'normal';
    }

    return [
        'has_limit'       => $has_limit,
        'used_bytes'      => $used_bytes,
        'limit_bytes'     => $limit_bytes,
        'remaining_bytes' => $remaining_bytes,
        'percent'         => $percent,
        'raw_percent'     => $raw_percent,
        'status'          => $status,
        'is_locked'       => $is_locked,
        'breakdown'       => isset($cached['breakdown']) && is_array($cached['breakdown']) ? $cached['breakdown'] : [
            'uploads'    => 0,
            'themes'     => 0,
            'plugins'    => 0,
            'core_other' => 0,
        ],
        'file_count'      => isset($cached['file_count']) ? (int) $cached['file_count'] : 0,
        'scanned_at'      => isset($cached['scanned_at']) ? (int) $cached['scanned_at'] : (int) current_time('timestamp'),
    ];
}

/**
 * Xóa cache thống kê dung lượng khi có thay đổi trong thư viện Media.
 */
function lx_invalidate_disk_quota_cache()
{
    delete_transient(LX_DISK_QUOTA_TRANSIENT);
}
add_action('add_attachment', 'lx_invalidate_disk_quota_cache');
add_action('delete_attachment', 'lx_invalidate_disk_quota_cache');

/**
 * Kiểm tra xem tệp đang upload có phải là hình ảnh hoặc đi qua trình upload Media hay không.
 */
function lx_is_image_or_media_upload($file)
{
    $name = isset($file['name']) ? strtolower((string) $file['name']) : '';
    $type = isset($file['type']) ? strtolower((string) $file['type']) : '';

    if (strpos($type, 'image/') === 0) {
        return true;
    }

    if ($name !== '') {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $image_exts = ['jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'avif', 'svg', 'bmp', 'ico', 'heic', 'heif', 'tiff', 'tif'];
        if (in_array($ext, $image_exts, true)) {
            return true;
        }
    }

    global $pagenow;
    if (in_array($pagenow, ['async-upload.php', 'media-new.php', 'upload.php'], true)) {
        return true;
    }

    if (defined('REST_REQUEST') && REST_REQUEST && isset($_SERVER['REQUEST_URI'])) {
        if (strpos((string) $_SERVER['REQUEST_URI'], '/wp/v2/media') !== false) {
            return true;
        }
    }

    return false;
}

/**
 * Chặn upload hình ảnh / Media khi dung lượng website đã đạt giới hạn 1 GB.
 */
function lx_block_upload_when_disk_quota_exceeded($file)
{
    if (!lx_is_disk_quota_monitor_enabled() || !lx_is_image_or_media_upload($file)) {
        return $file;
    }

    $stats = lx_get_site_disk_quota_stats();
    if (empty($stats['has_limit'])) {
        return $file;
    }
    $incoming_size = isset($file['size']) ? max(0, (int) $file['size']) : 0;

    if ($stats['is_locked']) {
        $file['error'] = __('Đã đạt giới hạn dung lượng lưu trữ ', 'lx-landing')
            . lx_format_disk_bytes($stats['limit_bytes'], 0)
            . __(' (đang dùng ', 'lx-landing')
            . lx_format_disk_bytes($stats['used_bytes'])
            . __('). Chức năng upload ảnh tạm thời bị khóa, vui lòng dọn dẹp Media hoặc liên hệ kỹ thuật.', 'lx-landing');
        return $file;
    }

    if ($incoming_size > 0 && ($stats['used_bytes'] + $incoming_size) > $stats['limit_bytes']) {
        $file['error'] = __('Dung lượng tệp vượt quá phần trống còn lại của site (chỉ còn ', 'lx-landing')
            . lx_format_disk_bytes($stats['remaining_bytes'])
            . __(' / giới hạn ', 'lx-landing')
            . lx_format_disk_bytes($stats['limit_bytes'], 0)
            . __('). Vui lòng nén ảnh nhỏ hơn hoặc dọn dẹp Media.', 'lx-landing');
    }

    return $file;
}
add_filter('wp_handle_upload_prefilter', 'lx_block_upload_when_disk_quota_exceeded', 1);
add_filter('wp_handle_sideload_prefilter', 'lx_block_upload_when_disk_quota_exceeded', 1);

/**
 * Chặn tải lên qua REST API (/wp/v2/media) khi đạt giới hạn 1 GB.
 */
function lx_block_rest_media_when_disk_quota_exceeded($result, $server, $request)
{
    if (!lx_is_disk_quota_monitor_enabled() || !is_object($request) || !method_exists($request, 'get_method') || !method_exists($request, 'get_route')) {
        return $result;
    }

    if ($request->get_method() === 'POST' && strpos((string) $request->get_route(), '/wp/v2/media') !== false) {
        $stats = lx_get_site_disk_quota_stats();
        if (!empty($stats['has_limit']) && !empty($stats['is_locked'])) {
            return new WP_Error(
                'lx_disk_quota_locked',
                __('Website đã đạt giới hạn dung lượng lưu trữ ', 'lx-landing')
                    . lx_format_disk_bytes($stats['limit_bytes'], 0)
                    . __('. Chức năng upload ảnh đang tạm khóa.', 'lx-landing'),
                ['status' => 403]
            );
        }
    }

    return $result;
}
add_filter('rest_pre_dispatch', 'lx_block_rest_media_when_disk_quota_exceeded', 10, 3);

/**
 * AJAX làm mới số liệu dung lượng ổ đĩa (quét lại tức thời).
 */
function lx_ajax_refresh_disk_quota()
{
    if (!current_user_can('upload_files')) {
        wp_send_json_error(['message' => __('Bạn không có quyền thực hiện thao tác này.', 'lx-landing')], 403);
    }

    check_ajax_referer('lx_disk_quota_refresh', 'nonce');

    $stats = lx_get_site_disk_quota_stats(true);
    wp_send_json_success([
        'has_limit'           => !empty($stats['has_limit']),
        'used_formatted'      => lx_format_disk_bytes($stats['used_bytes']),
        'limit_formatted'     => !empty($stats['has_limit']) ? lx_format_disk_bytes($stats['limit_bytes'], 0) : __('Không giới hạn', 'lx-landing'),
        'remaining_formatted' => !empty($stats['has_limit']) ? lx_format_disk_bytes($stats['remaining_bytes']) : __('Không giới hạn', 'lx-landing'),
        'raw_percent'         => $stats['raw_percent'],
        'status'              => $stats['status'],
        'is_locked'           => $stats['is_locked'],
    ]);
}
add_action('wp_ajax_lx_refresh_disk_quota', 'lx_ajax_refresh_disk_quota');

/**
 * Trả về nhãn và màu sắc theo mức sử dụng dung lượng.
 */
function lx_get_disk_quota_visual_meta($stats)
{
    if (empty($stats['has_limit'])) {
        return [
            'badge_text' => __('Không giới hạn', 'lx-landing'),
            'bar_color'  => '#10b981',
            'accent'     => '#059669',
            'bg_soft'    => '#ecfdf5',
            'border'     => '#a7f3d0',
            'text_color' => '#065f46',
        ];
    }

    if (!empty($stats['is_locked'])) {
        return [
            'badge_text' => __('Đạt giới hạn — Khóa upload ảnh', 'lx-landing'),
            'bar_color'  => '#ef4444',
            'accent'     => '#dc2626',
            'bg_soft'    => '#fef2f2',
            'border'     => '#fecaca',
            'text_color' => '#991b1b',
        ];
    }

    if ($stats['status'] === 'critical') {
        return [
            'badge_text' => __('Sắp chạm giới hạn', 'lx-landing'),
            'bar_color'  => '#f97316',
            'accent'     => '#ea580c',
            'bg_soft'    => '#fff7ed',
            'border'     => '#fed7aa',
            'text_color' => '#9a3412',
        ];
    }

    if ($stats['status'] === 'warning') {
        return [
            'badge_text' => __('Dung lượng cao', 'lx-landing'),
            'bar_color'  => '#f59e0b',
            'accent'     => '#d97706',
            'bg_soft'    => '#fffbeb',
            'border'     => '#fde68a',
            'text_color' => '#92400e',
        ];
    }

    return [
        'badge_text' => __('Hoạt động ổn định', 'lx-landing'),
        'bar_color'  => '#10b981',
        'accent'     => '#059669',
        'bg_soft'    => '#ecfdf5',
        'border'     => '#a7f3d0',
        'text_color' => '#065f46',
    ];
}

/**
 * Thêm class trạng thái khóa vào body WP Admin để đồng bộ khóa UI upload ảnh.
 */
function lx_disk_quota_admin_body_class($classes)
{
    if (!is_admin() || !lx_is_disk_quota_monitor_enabled()) {
        return $classes;
    }

    $stats = lx_get_site_disk_quota_stats();
    if (!empty($stats['has_limit']) && !empty($stats['is_locked'])) {
        $classes .= ' lx-disk-quota-locked';
    }

    return $classes;
}
add_filter('admin_body_class', 'lx_disk_quota_admin_body_class');

/**
 * Hiển thị thanh đo nhanh dung lượng Disk trên Admin Bar (chỉ trong wp-admin).
 */
function lx_add_disk_quota_admin_bar_node($wp_admin_bar)
{
    if (!is_admin() || !lx_is_disk_quota_monitor_enabled() || !current_user_can('upload_files') || !is_object($wp_admin_bar)) {
        return;
    }

    $stats     = lx_get_site_disk_quota_stats();
    $visual    = lx_get_disk_quota_visual_meta($stats);
    $has_limit = !empty($stats['has_limit']);
    $used_str  = lx_format_disk_bytes($stats['used_bytes']);

    if ($has_limit) {
        $limit_str   = lx_format_disk_bytes($stats['limit_bytes'], 0);
        $pct_str     = (string) $stats['raw_percent'] . '%';
        $bar_width   = (string) $stats['percent'] . '%';
        $tooltip     = __('Dung lượng lưu trữ website: ', 'lx-landing') . $used_str . ' / ' . $limit_str;
        $label_text  = 'Disk: ' . $used_str . ' / ' . $limit_str . ' (' . $pct_str . ')';
        $bar_html    = '<span class="lx-ab-disk-bar"><span class="lx-ab-disk-fill" style="width:' . htmlspecialchars($bar_width, ENT_QUOTES, 'UTF-8') . ';background:' . htmlspecialchars($visual['bar_color'], ENT_QUOTES, 'UTF-8') . ';"></span></span>';
    } else {
        $tooltip     = __('Dung lượng website đang dùng: ', 'lx-landing') . $used_str . __(' (Không giới hạn)', 'lx-landing');
        $label_text  = 'Disk: ' . $used_str;
        $bar_html    = '';
    }

    $title_html = '<span class="lx-ab-disk-wrap" title="' . htmlspecialchars($tooltip, ENT_QUOTES, 'UTF-8') . '">'
        . '<span class="lx-ab-disk-dot" style="background:' . htmlspecialchars($visual['bar_color'], ENT_QUOTES, 'UTF-8') . ';"></span>'
        . '<span class="lx-ab-disk-text">' . htmlspecialchars($label_text, ENT_QUOTES, 'UTF-8') . '</span>'
        . $bar_html
        . '</span>';

    $wp_admin_bar->add_node([
        'id'    => 'lx-disk-quota-bar',
        'title' => $title_html,
        'href'  => admin_url('index.php#lx_disk_quota_widget'),
        'meta'  => [
            'class' => 'lx-ab-disk-node' . (!empty($stats['is_locked']) ? ' is-locked' : ''),
        ],
    ]);
}
add_action('admin_bar_menu', 'lx_add_disk_quota_admin_bar_node', 95);

/**
 * Đăng ký Widget hiển thị mức độ sử dụng Disk ngay đầu Trang quản trị (Dashboard).
 */
function lx_register_disk_quota_dashboard_widget()
{
    if (!lx_is_disk_quota_monitor_enabled() || !current_user_can('upload_files')) {
        return;
    }

    wp_add_dashboard_widget(
        'lx_disk_quota_widget',
        __('Dung lượng lưu trữ Website', 'lx-landing'),
        'lx_render_disk_quota_dashboard_widget',
        null,
        null,
        'normal',
        'high'
    );
}
add_action('wp_dashboard_setup', 'lx_register_disk_quota_dashboard_widget', 10);

/**
 * Render nội dung Widget Dung lượng lưu trữ trên Dashboard.
 */
function lx_render_disk_quota_dashboard_widget()
{
    $stats     = lx_get_site_disk_quota_stats();
    $visual    = lx_get_disk_quota_visual_meta($stats);
    $has_limit = !empty($stats['has_limit']);

    $used_str      = lx_format_disk_bytes($stats['used_bytes']);
    $limit_str     = $has_limit ? lx_format_disk_bytes($stats['limit_bytes'], 0) : '';
    $remaining_str = $has_limit ? lx_format_disk_bytes($stats['remaining_bytes']) : '';
    $pct_display   = (string) $stats['raw_percent'] . '%';
    $bar_width     = (string) $stats['percent'] . '%';
    $scanned_str   = date_i18n('H:i d/m/Y', $stats['scanned_at']);

    $breakdown   = $stats['breakdown'];
    $cleaner_url = admin_url('admin.php?page=lx-media-cleaner');
    ?>
    <div class="lx-disk-widget" id="lx-disk-widget-box">
        <div class="lx-disk-top-row">
            <div>
                <div class="lx-disk-numbers">
                    <strong><?php echo htmlspecialchars($used_str, ENT_QUOTES, 'UTF-8'); ?></strong>
                    <?php if ($has_limit) : ?>
                        <span> / <?php echo htmlspecialchars($limit_str, ENT_QUOTES, 'UTF-8'); ?></span>
                        <span class="lx-disk-pct">(<?php echo htmlspecialchars($pct_display, ENT_QUOTES, 'UTF-8'); ?>)</span>
                    <?php else : ?>
                        <span class="lx-disk-pct"><?php echo htmlspecialchars(__('(Đang sử dụng)', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php endif; ?>
                </div>
                <div class="lx-disk-sub">
                    <?php
                    if (!$has_limit) {
                        echo htmlspecialchars(__('Chế độ không đặt hạn mức tối đa (theo dõi thư mục wp-content).', 'lx-landing'), ENT_QUOTES, 'UTF-8');
                    } elseif ($stats['is_locked']) {
                        echo htmlspecialchars(__('Không còn dung lượng trống (Giới hạn ', 'lx-landing') . $limit_str . __('/site).', 'lx-landing'), ENT_QUOTES, 'UTF-8');
                    } else {
                        echo htmlspecialchars(__('Còn trống ', 'lx-landing') . $remaining_str . __(' · Giới hạn ', 'lx-landing') . $limit_str . __(' / site', 'lx-landing'), ENT_QUOTES, 'UTF-8');
                    }
                    ?>
                </div>
            </div>
            <span class="lx-disk-status-pill" style="background:<?php echo htmlspecialchars($visual['bg_soft'], ENT_QUOTES, 'UTF-8'); ?>;color:<?php echo htmlspecialchars($visual['text_color'], ENT_QUOTES, 'UTF-8'); ?>;border-color:<?php echo htmlspecialchars($visual['border'], ENT_QUOTES, 'UTF-8'); ?>;">
                <?php echo htmlspecialchars($visual['badge_text'], ENT_QUOTES, 'UTF-8'); ?>
            </span>
        </div>

        <?php if ($has_limit) : ?>
            <div class="lx-disk-progress-track" role="progressbar" aria-valuenow="<?php echo htmlspecialchars((string) $stats['percent'], ENT_QUOTES, 'UTF-8'); ?>" aria-valuemin="0" aria-valuemax="100">
                <div class="lx-disk-progress-fill" style="width:<?php echo htmlspecialchars($bar_width, ENT_QUOTES, 'UTF-8'); ?>;background:<?php echo htmlspecialchars($visual['bar_color'], ENT_QUOTES, 'UTF-8'); ?>;"></div>
            </div>
        <?php endif; ?>

        <?php if ($stats['is_locked']) : ?>
            <div class="lx-disk-lock-alert">
                <span class="dashicons dashicons-lock"></span>
                <div>
                    <strong><?php echo htmlspecialchars(__('Chức năng upload ảnh đang tạm khóa!', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></strong>
                    <?php echo htmlspecialchars(__('Website đã chạm ngưỡng ', 'lx-landing') . $limit_str . __('. Hãy xóa ảnh không dùng hoặc tệp rác để mở khóa upload trở lại.', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                </div>
            </div>
        <?php elseif ($stats['raw_percent'] >= 85) : ?>
            <div class="lx-disk-warn-alert">
                <span class="dashicons dashicons-warning"></span>
                <div>
                    <?php echo htmlspecialchars(__('Dung lượng sắp đạt giới hạn ', 'lx-landing') . $limit_str . __('. Khi đạt 100%, hệ thống sẽ tự động tạm khóa tải ảnh mới.', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="lx-disk-breakdown-grid">
            <div class="lx-disk-breakdown-item">
                <span class="lx-disk-bk-label"><?php echo htmlspecialchars(__('Thư viện (Uploads)', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
                <strong class="lx-disk-bk-val"><?php echo htmlspecialchars(lx_format_disk_bytes($breakdown['uploads']), ENT_QUOTES, 'UTF-8'); ?></strong>
            </div>
            <div class="lx-disk-breakdown-item">
                <span class="lx-disk-bk-label"><?php echo htmlspecialchars(__('Giao diện (Themes)', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
                <strong class="lx-disk-bk-val"><?php echo htmlspecialchars(lx_format_disk_bytes($breakdown['themes']), ENT_QUOTES, 'UTF-8'); ?></strong>
            </div>
            <div class="lx-disk-breakdown-item">
                <span class="lx-disk-bk-label"><?php echo htmlspecialchars(__('Plugins', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
                <strong class="lx-disk-bk-val"><?php echo htmlspecialchars(lx_format_disk_bytes($breakdown['plugins']), ENT_QUOTES, 'UTF-8'); ?></strong>
            </div>
            <div class="lx-disk-breakdown-item">
                <span class="lx-disk-bk-label"><?php echo htmlspecialchars(__('Khác (wp-content)', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
                <strong class="lx-disk-bk-val"><?php echo htmlspecialchars(lx_format_disk_bytes($breakdown['core_other']), ENT_QUOTES, 'UTF-8'); ?></strong>
            </div>
        </div>

        <div class="lx-disk-footer">
            <span class="lx-disk-updated">
                <?php echo htmlspecialchars(__('Cập nhật: ', 'lx-landing') . $scanned_str, ENT_QUOTES, 'UTF-8'); ?>
            </span>
            <div class="lx-disk-actions">
                <button type="button" class="button button-small lx-disk-refresh-trigger">
                    <span class="dashicons dashicons-update"></span>
                    <?php echo htmlspecialchars(__('Quét lại', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                </button>
                <?php if (current_user_can('manage_options')) : ?>
                    <a href="<?php echo htmlspecialchars($cleaner_url, ENT_QUOTES, 'UTF-8'); ?>" class="button button-small button-primary">
                        <?php echo htmlspecialchars(__('Dọn dẹp Media', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
}

/**
 * Hiển thị thanh mức độ sử dụng Disk & cảnh báo giới hạn tại Trang quản trị và Thư viện Media.
 */
function lx_render_disk_quota_admin_notices()
{
    if (!lx_is_disk_quota_monitor_enabled() || !current_user_can('upload_files')) {
        return;
    }

    global $pagenow;
    $stats     = lx_get_site_disk_quota_stats();
    $visual    = lx_get_disk_quota_visual_meta($stats);
    $has_limit = !empty($stats['has_limit']);

    $is_dashboard = ($pagenow === 'index.php');
    $is_media     = in_array($pagenow, ['upload.php', 'media-new.php'], true);
    $should_alert = ($has_limit && ($stats['is_locked'] || $stats['raw_percent'] >= 85));

    // Luôn hiển thị trên Dashboard, trang Media, hoặc mọi trang Admin khi chạm ngưỡng cảnh báo (>=85%) / khóa (100%)
    if (!$is_dashboard && !$is_media && !$should_alert) {
        return;
    }

    $used_str  = lx_format_disk_bytes($stats['used_bytes']);
    $limit_str = $has_limit ? lx_format_disk_bytes($stats['limit_bytes'], 0) : '';
    $pct_str   = (string) $stats['raw_percent'] . '%';
    $bar_width = (string) $stats['percent'] . '%';

    $notice_class = 'lx-disk-quota-notice';
    if (!$has_limit) {
        $headline = __('Dung lượng website đang dùng: ', 'lx-landing') . $used_str;
        $desc     = __('Chế độ không đặt hạn mức tối đa — thống kê dung lượng thực tế trong wp-content (không bao gồm SQL).', 'lx-landing');
    } elseif ($stats['is_locked']) {
        $notice_class .= ' is-locked';
        $headline = __('ĐÃ ĐẠT GIỚI HẠN DUNG LƯỢNG (', 'lx-landing') . $limit_str . __(') — TẠM KHÓA UPLOAD ẢNH', 'lx-landing');
        $desc     = __('Website đang sử dụng ', 'lx-landing') . $used_str . ' / ' . $limit_str . __('. Chức năng tải lên hình ảnh tạm thời bị khóa để bảo vệ hệ thống.', 'lx-landing');
    } elseif ($stats['raw_percent'] >= 85) {
        $notice_class .= ' is-warning';
        $headline = __('CẢNH BÁO GIỚI HẠN SỬ DỤNG DUNG LƯỢNG (', 'lx-landing') . $pct_str . ')';
        $desc     = __('Website đã dùng ', 'lx-landing') . $used_str . ' / ' . $limit_str . __('. Khi đạt 100%, chức năng upload ảnh sẽ tự động tạm khóa.', 'lx-landing');
    } else {
        $headline = __('Mức sử dụng dung lượng website: ', 'lx-landing') . $used_str . ' / ' . $limit_str . ' (' . $pct_str . ')';
        $desc     = __('Giới hạn ', 'lx-landing') . $limit_str . __(' cho mỗi site. Hiện còn trống ', 'lx-landing') . lx_format_disk_bytes($stats['remaining_bytes']) . '.';
    }
    ?>
    <div class="notice <?php echo htmlspecialchars($notice_class, ENT_QUOTES, 'UTF-8'); ?>" style="border-left-color:<?php echo htmlspecialchars($visual['bar_color'], ENT_QUOTES, 'UTF-8'); ?>;">
        <div class="lx-disk-notice-inner">
            <div class="lx-disk-notice-main">
                <div class="lx-disk-notice-title" style="color:<?php echo htmlspecialchars($visual['text_color'], ENT_QUOTES, 'UTF-8'); ?>;">
                    <span class="dashicons <?php echo $stats['is_locked'] ? 'dashicons-lock' : ($should_alert ? 'dashicons-warning' : 'dashicons-database'); ?>"></span>
                    <strong><?php echo htmlspecialchars($headline, ENT_QUOTES, 'UTF-8'); ?></strong>
                </div>
                <p class="lx-disk-notice-desc"><?php echo htmlspecialchars($desc, ENT_QUOTES, 'UTF-8'); ?></p>
                <?php if ($has_limit) : ?>
                    <div class="lx-disk-progress-track lx-disk-progress-track--sm">
                        <div class="lx-disk-progress-fill" style="width:<?php echo htmlspecialchars($bar_width, ENT_QUOTES, 'UTF-8'); ?>;background:<?php echo htmlspecialchars($visual['bar_color'], ENT_QUOTES, 'UTF-8'); ?>;"></div>
                    </div>
                <?php endif; ?>
            </div>
            <div class="lx-disk-notice-actions">
                <button type="button" class="button button-small lx-disk-refresh-trigger">
                    <span class="dashicons dashicons-update"></span>
                    <?php echo htmlspecialchars(__('Quét lại', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                </button>
                <?php if (current_user_can('manage_options')) : ?>
                    <a href="<?php echo htmlspecialchars(admin_url('admin.php?page=lx-media-cleaner'), ENT_QUOTES, 'UTF-8'); ?>" class="button button-small <?php echo $should_alert ? 'button-primary' : 'button-secondary'; ?>">
                        <?php echo htmlspecialchars(__('Dọn dẹp Media', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
}
add_action('admin_notices', 'lx_render_disk_quota_admin_notices', 5);

/**
 * CSS giao diện thanh hiển thị Disk, Widget Dashboard, Admin Bar và khóa UI upload ảnh.
 */
function lx_render_disk_quota_admin_styles()
{
    if (!lx_is_disk_quota_monitor_enabled() || !current_user_can('upload_files')) {
        return;
    }
    ?>
    <style id="lx-disk-quota-styles">
        /* Admin Bar Pill */
        #wpadminbar #wp-admin-bar-lx-disk-quota-bar > .ab-item {
            display: flex !important;
            align-items: center !important;
            height: 32px !important;
        }
        #wpadminbar .lx-ab-disk-wrap {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 12px;
            line-height: 1;
        }
        #wpadminbar .lx-ab-disk-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            flex-shrink: 0;
        }
        #wpadminbar .lx-ab-disk-bar {
            display: inline-block;
            width: 52px;
            height: 6px;
            background: rgba(255, 255, 255, 0.18);
            border-radius: 99px;
            overflow: hidden;
        }
        #wpadminbar .lx-ab-disk-fill {
            display: block;
            height: 100%;
            border-radius: 99px;
        }
        #wpadminbar #wp-admin-bar-lx-disk-quota-bar.is-locked > .ab-item {
            background: rgba(220, 38, 38, 0.28) !important;
            color: #fecaca !important;
        }

        /* Notice Banner */
        .notice.lx-disk-quota-notice {
            padding: 12px 16px;
            border-left-width: 4px;
            border-radius: 6px;
            background: #ffffff;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.06);
        }
        .notice.lx-disk-quota-notice.is-locked {
            background: #fef2f2;
        }
        .notice.lx-disk-quota-notice.is-warning {
            background: #fffbeb;
        }
        .lx-disk-notice-inner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }
        .lx-disk-notice-main {
            flex: 1 1 360px;
            min-width: 0;
        }
        .lx-disk-notice-title {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            margin-bottom: 4px;
        }
        .lx-disk-notice-title .dashicons {
            font-size: 17px;
            width: 17px;
            height: 17px;
        }
        .lx-disk-notice-desc {
            margin: 0 0 8px 0 !important;
            padding: 0 !important;
            color: #475569;
            font-size: 12px;
        }
        .lx-disk-notice-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-shrink: 0;
        }

        /* Dashboard Widget — Unified Japanese Navy Style */
        #lx_disk_quota_widget,
        #lx_disk_quota_dashboard_widget {
            border: 1px solid #cbd4e1;
            border-top: 3px solid #0f2d59;
            border-radius: 5px;
            overflow: hidden;
        }
        #lx_disk_quota_widget .postbox-header,
        #lx_disk_quota_dashboard_widget .postbox-header {
            background: #eef3f9;
            border-bottom: 1px solid #cbd4e1;
        }
        #lx_disk_quota_widget .postbox-header h2,
        #lx_disk_quota_dashboard_widget .postbox-header h2 {
            color: #0f2d59;
            font-weight: 700;
        }
        .lx-disk-widget {
            padding-top: 4px;
            font-family: "Segoe UI", system-ui, -apple-system, Roboto, sans-serif;
        }
        .lx-disk-top-row {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 12px;
        }
        .lx-disk-numbers {
            font-size: 13.5px;
            color: #374151;
            line-height: 1.4;
        }
        .lx-disk-numbers strong {
            font-size: 20px;
            font-weight: 800;
            color: #0f2d59;
            font-variant-numeric: tabular-nums;
        }
        .lx-disk-pct {
            font-weight: 700;
            color: #0f2d59;
            margin-left: 4px;
        }
        .lx-disk-sub {
            font-size: 12px;
            color: #5b6472;
            margin-top: 2px;
        }
        .lx-disk-status-pill {
            display: inline-flex;
            align-items: center;
            padding: 3px 9px;
            border-radius: 4px;
            border: 1px solid transparent;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }
        .lx-disk-breakdown-item {
            background: #f5f8fc;
            border: 1px solid #cbd4e1;
            border-radius: 4px;
            padding: 7px 10px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }
        .lx-disk-bk-label {
            font-size: 12px;
            color: #475569;
            font-weight: 600;
        }
        .lx-disk-bk-val {
            font-size: 12px;
            font-weight: 700;
            color: #0f2d59;
            font-variant-numeric: tabular-nums;
        }
        .lx-disk-widget .lx-disk-actions .button-secondary,
        .lx-disk-widget .lx-disk-actions .button:not(.button-primary) {
            background: #ffffff !important;
            border-color: #aebacf !important;
            color: #0f2d59 !important;
            border-radius: 4px !important;
            font-weight: 700 !important;
        }
        .lx-disk-widget .lx-disk-actions .button-secondary:hover,
        .lx-disk-widget .lx-disk-actions .button:not(.button-primary):hover {
            background: #eef5fc !important;
            border-color: #0066cc !important;
        }
        .lx-disk-widget .lx-disk-actions .button-primary {
            background: #0066cc !important;
            border-color: #0052a3 !important;
            color: #ffffff !important;
            border-radius: 4px !important;
            font-weight: 700 !important;
            text-shadow: none !important;
        }
        .lx-disk-widget .lx-disk-actions .button-primary:hover {
            background: #0f2d59 !important;
            border-color: #0f2d59 !important;
        }
        .lx-disk-progress-track {
            width: 100%;
            height: 12px;
            background: #e2e8f0;
            border-radius: 99px;
            overflow: hidden;
            margin-bottom: 12px;
        }
        .lx-disk-progress-track--sm {
            height: 8px;
            margin-bottom: 0;
            max-width: 520px;
        }
        .lx-disk-progress-fill {
            height: 100%;
            border-radius: 99px;
            transition: width 0.3s ease;
        }
        .lx-disk-lock-alert,
        .lx-disk-warn-alert {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            padding: 10px 12px;
            border-radius: 6px;
            font-size: 12px;
            line-height: 1.5;
            margin-bottom: 12px;
        }
        .lx-disk-lock-alert {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #991b1b;
        }
        .lx-disk-warn-alert {
            background: #fffbeb;
            border: 1px solid #fde68a;
            color: #92400e;
        }
        .lx-disk-breakdown-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 8px;
            margin-bottom: 12px;
        }
        .lx-disk-breakdown-item {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 8px 10px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }
        .lx-disk-bk-label {
            font-size: 12px;
            color: #64748b;
        }
        .lx-disk-bk-val {
            font-size: 12px;
            color: #0f172a;
        }
        .lx-disk-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            flex-wrap: wrap;
            padding-top: 8px;
            border-top: 1px solid #f1f5f9;
        }
        .lx-disk-updated {
            font-size: 11px;
            color: #64748b;
        }
        .lx-disk-actions {
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .lx-disk-refresh-trigger {
            display: inline-flex !important;
            align-items: center !important;
            gap: 4px;
        }
        .lx-disk-refresh-trigger .dashicons {
            font-size: 14px;
            width: 14px;
            height: 14px;
            line-height: 14px;
        }
        .lx-disk-refresh-trigger.is-loading .dashicons {
            animation: lx-disk-spin 0.9s linear infinite;
        }
        @keyframes lx-disk-spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        /* Khóa giao diện Upload Media khi đạt 1 GB */
        body.lx-disk-quota-locked #plupload-upload-ui .drag-drop-area,
        body.lx-disk-quota-locked .media-frame .uploader-inline .uploader-inline-content {
            opacity: 0.4 !important;
            pointer-events: none !important;
            user-select: none !important;
        }
        .lx-disk-modal-lock-banner {
            display: flex;
            align-items: center;
            gap: 10px;
            background: #fef2f2;
            border: 1px solid #fca5a5;
            color: #991b1b;
            border-radius: 6px;
            padding: 12px 16px;
            margin: 12px 0;
            font-size: 13px;
            font-weight: 600;
            text-align: left;
        }

        @media screen and (max-width: 782px) {
            #wpadminbar #wp-admin-bar-lx-disk-quota-bar {
                display: none !important;
            }
            .lx-disk-breakdown-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
    <?php
}
add_action('admin_head', 'lx_render_disk_quota_admin_styles', 99);

/**
 * Script xử lý nút Quét lại dung lượng và khóa UI Media Uploader khi đạt giới hạn 1 GB.
 */
function lx_render_disk_quota_admin_scripts()
{
    if (!lx_is_disk_quota_monitor_enabled() || !current_user_can('upload_files')) {
        return;
    }

    $stats     = lx_get_site_disk_quota_stats();
    $limit_str = !empty($stats['has_limit']) ? lx_format_disk_bytes($stats['limit_bytes'], 0) : '';
    $nonce     = wp_create_nonce('lx_disk_quota_refresh');
    $lock_msg  = __('Đã đạt giới hạn ', 'lx-landing') . $limit_str . __(' dung lượng website. Chức năng upload ảnh tạm thời bị khóa — vui lòng dọn dẹp Media trước khi tải ảnh mới.', 'lx-landing');
    ?>
    <script>
    (function($) {
        $(document).on('click', '.lx-disk-refresh-trigger', function(e) {
            e.preventDefault();
            var $btn = $(this);
            if ($btn.prop('disabled')) return;

            $btn.prop('disabled', true).addClass('is-loading');

            $.post(ajaxurl, {
                action: 'lx_refresh_disk_quota',
                nonce: <?php echo json_encode($nonce); ?>
            }).done(function(res) {
                if (res && res.success) {
                    window.location.reload();
                } else {
                    $btn.prop('disabled', false).removeClass('is-loading');
                    alert('Không thể quét lại dung lượng. Vui lòng thử lại.');
                }
            }).fail(function() {
                $btn.prop('disabled', false).removeClass('is-loading');
                alert('Lỗi kết nối khi quét lại dung lượng.');
            });
        });

        <?php if (!empty($stats['is_locked'])) : ?>
        var lockMsg = <?php echo json_encode($lock_msg); ?>;

        function applyMediaLockBanner($container) {
            if (!$container || !$container.length) return;
            if ($container.find('.lx-disk-modal-lock-banner').length === 0) {
                var $banner = $('<div class="lx-disk-modal-lock-banner"><span class="dashicons dashicons-lock"></span><span></span></div>');
                $banner.find('span:last').text(lockMsg);
                $container.prepend($banner);
            }
            $container.find('input[type="file"]').prop('disabled', true);
        }

        $(document).ready(function() {
            applyMediaLockBanner($('#plupload-upload-ui'));
            $('.media-frame .uploader-inline').each(function() {
                applyMediaLockBanner($(this));
            });

            if (typeof MutationObserver !== 'undefined') {
                var observer = new MutationObserver(function(mutations) {
                    mutations.forEach(function(m) {
                        if (!m.addedNodes) return;
                        m.addedNodes.forEach(function(node) {
                            if (node.nodeType !== 1) return;
                            var $node = $(node);
                            if ($node.hasClass('uploader-inline')) {
                                applyMediaLockBanner($node);
                            } else {
                                $node.find('.uploader-inline').each(function() {
                                    applyMediaLockBanner($(this));
                                });
                            }
                        });
                    });
                });
                observer.observe(document.body, { childList: true, subtree: true });
            }
        });
        <?php endif; ?>
    })(jQuery);
    </script>
    <?php
}
add_action('admin_footer', 'lx_render_disk_quota_admin_scripts', 99);
