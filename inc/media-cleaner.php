<?php

/**
 * Media Cleaner & Library Optimizer
 *
 * Quét chuyên sâu toàn bộ hệ sinh thái WordPress, ACF Pro (Code-Only & DB),
 * WooCommerce (Gallery, Variation, Danh mục, Đánh giá), Yoast SEO và Options
 * để phát hiện chính xác media không sử dụng trong DB và tệp mồ côi trên Disk.
 *
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Register Media Cleaner sub-menu page.
 */
/**
 * Đăng ký submenu hợp nhất Tối ưu & Dọn dẹp Media dưới LX Kit Pro (sau khi LX_Kit_UI đăng ký menu cha ở priority 25).
 */
function lx_media_cleaner_add_admin_menu()
{
    add_submenu_page(
        'lx-kit-pro',
        __('Tối ưu & Dọn dẹp Media', 'lx-landing'),
        __('Tối ưu & Dọn dẹp Media', 'lx-landing'),
        'manage_options',
        'lx-media-cleaner',
        'lx_media_cleaner_admin_page_render',
        8
    );
}
add_action('admin_menu', 'lx_media_cleaner_add_admin_menu', 30);

/**
 * Chuyển hướng URL cũ dưới menu Thư viện sang trang hợp nhất mới trong LX Kit Pro.
 */
function lx_media_cleaner_legacy_redirect()
{
    if (!is_admin() || !isset($_GET['page'])) {
        return;
    }
    global $pagenow;
    if ($pagenow !== 'upload.php') {
        return;
    }
    $page = sanitize_key(wp_unslash($_GET['page']));
    if ($page === 'lx-media-cleaner') {
        wp_safe_redirect(admin_url('admin.php?page=lx-media-cleaner'));
        exit;
    }
    if ($page === 'lx-image-optimizer') {
        wp_safe_redirect(admin_url('admin.php?page=lx-media-cleaner#lx-img-opt-card'));
        exit;
    }
}
add_action('admin_menu', 'lx_media_cleaner_legacy_redirect', 99);

/**
 * Enqueue jQuery for the Media Cleaner admin page.
 */
function lx_media_cleaner_enqueue_assets($hook)
{
    if ((!isset($_GET['page']) || $_GET['page'] !== 'lx-media-cleaner') && substr((string) $hook, -22) !== '_page_lx-media-cleaner') {
        return;
    }
    wp_enqueue_script('jquery');
}
add_action('admin_enqueue_scripts', 'lx_media_cleaner_enqueue_assets');

/**
 * Kiểm tra xem Elementor có đang thực sự kích hoạt hay không.
 *
 * @return bool
 */
function lx_media_cleaner_is_elementor_active()
{
    return defined('ELEMENTOR_VERSION') || did_action('elementor/loaded') || class_exists('\Elementor\Plugin');
}

/**
 * Đường dẫn file cache tạm trong thư mục temp của hệ thống (tránh vượt max_allowed_packet của MySQL).
 *
 * @return string
 */
function lx_media_cleaner_get_cache_file_path()
{
    $temp_dir = function_exists('get_temp_dir') ? get_temp_dir() : sys_get_temp_dir();
    $temp_dir = rtrim(wp_normalize_path($temp_dir), '/');
    $blog_id  = function_exists('get_current_blog_id') ? get_current_blog_id() : 1;
    $hash     = md5(ABSPATH . '|' . $blog_id . '|' . wp_salt('auth'));

    return $temp_dir . '/lx-media-cleaner-cache-' . $blog_id . '-' . $hash . '.json';
}

/**
 * Lưu dữ liệu chỉ mục quét vào file temp (fallback sang transient nếu thư mục temp không ghi được).
 *
 * @param array $data
 * @return bool
 */
function lx_media_cleaner_save_cache($data)
{
    $cache_file = lx_media_cleaner_get_cache_file_path();
    $json       = wp_json_encode($data);

    if ($json !== false && @file_put_contents($cache_file, $json) !== false) {
        delete_transient('lx_media_cleaner_scan_cache');
        delete_transient('lx_media_cleaner_used_ids');
        delete_transient('lx_media_cleaner_used_strings');
        return true;
    }

    // Fallback transient nếu không ghi được file temp
    set_transient('lx_media_cleaner_scan_cache', $data, HOUR_IN_SECONDS);
    return true;
}

/**
 * Đọc dữ liệu chỉ mục quét đã cache.
 *
 * @return array|false
 */
function lx_media_cleaner_load_cache()
{
    $cache_file = lx_media_cleaner_get_cache_file_path();
    if (file_exists($cache_file) && (time() - @filemtime($cache_file)) < HOUR_IN_SECONDS) {
        $raw = @file_get_contents($cache_file);
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && isset($decoded['ids']) && isset($decoded['strings'])) {
                return $decoded;
            }
        }
    }

    $transient = get_transient('lx_media_cleaner_scan_cache');
    if (is_array($transient) && isset($transient['ids']) && isset($transient['strings'])) {
        return $transient;
    }

    return false;
}

/**
 * Render administrative dashboard page markup.
 */
function lx_media_cleaner_admin_page_render()
{
    global $wpdb;
    $elementor_active     = lx_media_cleaner_is_elementor_active();
    $has_legacy_elementor = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_data' LIMIT 1") > 0;
?>
    <style>
        /* Media Cleaner Admin Dashboard Stylesheet */
        .lx-cleaner-wrap {
            max-width: 1080px;
            margin-top: 24px;
            margin-right: 24px;
            margin-bottom: 24px;
            margin-left: 0px;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
            color: #f8fafc;
        }

        .lx-cleaner-header {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            border: 1px solid #334155;
            border-radius: 12px;
            padding: 28px 32px;
            margin-bottom: 24px;
            box-shadow: 0px 4px 20px rgba(0, 0, 0, 0.15);
        }

        .lx-cleaner-title {
            font-size: 26px;
            font-weight: 700;
            color: #ffffff;
            margin-bottom: 8px;
        }

        .lx-cleaner-desc {
            font-size: 14px;
            color: #94a3b8;
            line-height: 1.5;
            margin-bottom: 20px;
        }

        .lx-cleaner-options {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            margin-bottom: 20px;
            padding: 14px 16px;
            background: rgba(15, 23, 42, 0.65);
            border: 1px solid #334155;
            border-radius: 8px;
        }

        .lx-cleaner-option-item {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: #e2e8f0;
            cursor: pointer;
            margin: 0;
        }

        .lx-cleaner-option-item input[type="checkbox"] {
            margin: 0;
            width: 16px;
            height: 16px;
        }

        .lx-cleaner-stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 20px;
            margin-bottom: 24px;
        }

        .lx-cleaner-stat-card {
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 12px;
            padding: 20px 24px;
            box-shadow: 0px 4px 6px rgba(0, 0, 0, 0.05);
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }

        .lx-cleaner-stat-card:hover {
            border-color: #10b981;
            box-shadow: 0px 4px 12px rgba(16, 185, 129, 0.15);
        }

        .lx-cleaner-stat-label {
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            color: #94a3b8;
            margin-bottom: 8px;
        }

        .lx-cleaner-stat-value {
            font-size: 28px;
            font-weight: 700;
            color: #ffffff;
        }

        .lx-cleaner-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 24px;
            font-size: 14px;
            font-weight: 600;
            border-radius: 8px;
            border: 1px solid transparent;
            cursor: pointer;
            text-decoration: none;
            transition: opacity 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .lx-cleaner-btn-primary {
            background: #10b981;
            color: #ffffff;
        }

        .lx-cleaner-btn-primary:hover {
            opacity: 0.92;
            box-shadow: 0px 0px 12px rgba(16, 185, 129, 0.3);
        }

        .lx-cleaner-btn-danger {
            background: #ef4444;
            color: #ffffff;
        }

        .lx-cleaner-btn-danger:hover {
            opacity: 0.92;
            box-shadow: 0px 0px 12px rgba(239, 68, 68, 0.3);
        }

        .lx-cleaner-btn-secondary {
            background: #334155;
            color: #ffffff;
            border-color: #475569;
        }

        .lx-cleaner-btn-secondary:hover {
            border-color: #64748b;
            color: #ffffff;
            box-shadow: 0px 0px 12px rgba(100, 116, 139, 0.2);
        }

        .lx-cleaner-btn:disabled {
            opacity: 0.45;
            cursor: not-allowed;
            box-shadow: none !important;
        }

        .lx-cleaner-progress-section {
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 12px;
            padding: 20px 24px;
            margin-bottom: 24px;
        }

        .lx-cleaner-progress-bar-wrap {
            height: 14px;
            background: #0f172a;
            border-radius: 8px;
            overflow: hidden;
            margin-bottom: 12px;
            position: relative;
            border: 1px solid #334155;
        }

        .lx-cleaner-progress-bar-inner {
            height: 100%;
            width: 0%;
            background: linear-gradient(90deg, #10b981 0%, #059669 100%);
            border-radius: 8px;
            transition: width 0.3s ease;
        }

        .lx-cleaner-progress-status {
            display: flex;
            justify-content: space-between;
            font-size: 14px;
            color: #94a3b8;
            margin-bottom: 8px;
        }

        .lx-cleaner-log {
            background: #0f172a;
            border: 1px solid #334155;
            border-radius: 8px;
            padding: 14px 16px;
            font-family: monospace;
            font-size: 12px;
            color: #10B981;
            max-height: 180px;
            overflow-y: auto;
            margin-top: 12px;
        }

        .lx-cleaner-log-item {
            margin-bottom: 4px;
            line-height: 1.45;
        }

        .lx-cleaner-log-item.error {
            color: #ef4444;
        }

        .lx-cleaner-log-item.success {
            color: #10b981;
        }

        .lx-cleaner-log-item.info {
            color: #38bdf8;
        }

        .lx-cleaner-tabs-nav {
            display: flex;
            border-bottom: 1px solid #334155;
            margin-bottom: 20px;
            gap: 8px;
        }

        .lx-cleaner-tab-link {
            padding: 12px 24px;
            background: none;
            border: none;
            border-bottom: 3px solid transparent;
            color: #64748b;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: color 0.2s ease, border-color 0.2s ease;
        }

        .lx-cleaner-tab-link:hover {
            color: #0f172a;
        }

        .lx-cleaner-tab-link.active {
            color: #10b981;
            border-bottom-color: #10b981;
        }

        .lx-cleaner-tab-content {
            display: none;
        }

        .lx-cleaner-tab-content.active {
            display: block;
        }

        .lx-cleaner-results-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 16px;
            background: #1e293b;
            padding: 16px 20px;
            border-radius: 8px;
            border: 1px solid #334155;
        }

        .lx-cleaner-toolbar-left {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
        }

        .lx-cleaner-search-input {
            background: #0f172a;
            border: 1px solid #475569;
            border-radius: 6px;
            color: #f8fafc;
            padding: 6px 12px;
            font-size: 13px;
            min-width: 220px;
        }

        .lx-cleaner-search-input::placeholder {
            color: #64748b;
        }

        .lx-cleaner-selected-info {
            font-size: 13px;
            color: #cbd5e1;
        }

        .lx-cleaner-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));
            gap: 16px;
            max-height: 620px;
            overflow-y: auto;
            padding: 4px;
        }

        .lx-cleaner-card {
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 8px;
            padding: 12px;
            position: relative;
            display: flex;
            flex-direction: column;
            gap: 8px;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .lx-cleaner-card:hover {
            border-color: #475569;
            box-shadow: 0px 4px 10px rgba(0, 0, 0, 0.2);
        }

        .lx-cleaner-card-checkbox {
            position: absolute;
            top: 8px;
            left: 8px;
            z-index: 10;
            width: 18px;
            height: 18px;
            cursor: pointer;
        }

        .lx-cleaner-card-preview {
            width: 100%;
            height: 120px;
            background: #0f172a;
            border-radius: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        .lx-cleaner-card-preview img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }

        .lx-cleaner-card-preview .lx-icon-placeholder {
            font-size: 32px;
            color: #475569;
        }

        .lx-cleaner-card-info {
            font-size: 12px;
            color: #94a3b8;
            word-break: break-all;
        }

        .lx-cleaner-card-title {
            font-size: 13px;
            font-weight: 600;
            color: #ffffff;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-bottom: 2px;
        }

        .lx-cleaner-card-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            color: #94a3b8;
            font-size: 11px;
        }

        .lx-cleaner-card-links {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-top: 1px solid #334155;
            padding-top: 8px;
            margin-top: auto;
            font-size: 11px;
        }

        .lx-cleaner-card-links a {
            color: #38bdf8;
            text-decoration: none;
        }

        .lx-cleaner-card-links a:hover {
            text-decoration: underline;
        }

        .lx-cleaner-list {
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 8px;
            max-height: 620px;
            overflow-y: auto;
        }

        .lx-cleaner-list-header {
            display: grid;
            grid-template-columns: 40px 1fr 120px 100px;
            padding: 12px 16px;
            background: #0f172a;
            border-bottom: 1px solid #334155;
            font-weight: 600;
            font-size: 13px;
            color: #ffffff;
        }

        .lx-cleaner-list-row {
            display: grid;
            grid-template-columns: 40px 1fr 120px 100px;
            padding: 12px 16px;
            border-bottom: 1px solid #334155;
            align-items: center;
            font-size: 13px;
            color: #e2e8f0;
            transition: background-color 0.2s ease;
        }

        .lx-cleaner-list-row:hover {
            background-color: rgba(255, 255, 255, 0.02);
        }

        .lx-cleaner-list-row:last-child {
            border-bottom: none;
        }

        .lx-cleaner-warning-box {
            background: rgba(239, 68, 68, 0.1);
            border: 1px solid rgba(239, 68, 68, 0.25);
            border-radius: 8px;
            padding: 16px 20px;
            margin-bottom: 24px;
            color: #b91c1c;
            font-size: 13px;
            line-height: 1.5;
            display: flex;
            align-items: flex-start;
            gap: 12px;
        }

        .lx-cleaner-warning-box .dashicons {
            font-size: 20px;
            width: 20px;
            height: 20px;
            margin-top: 2px;
        }

        .lx-cleaner-no-results {
            padding: 48px 16px;
            text-align: center;
            color: #94a3b8;
            font-size: 14px;
            grid-column: 1 / -1;
        }

        .lx-cleaner-no-results .dashicons {
            font-size: 48px;
            width: 48px;
            height: 48px;
            margin-bottom: 12px;
            color: #64748b;
        }
    </style>

    <div class="lx-cleaner-wrap">
        <?php if (function_exists('lx_img_opt_render_panel_content')) : ?>
            <div id="lx-img-opt-section" style="margin-bottom: 24px;">
                <?php lx_img_opt_render_panel_content(); ?>
            </div>
        <?php endif; ?>

        <div class="lx-cleaner-warning-box">
            <span class="dashicons dashicons-warning"></span>
            <div>
                <strong><?php echo htmlspecialchars(__('KHUYẾN CÁO QUAN TRỌNG:', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></strong>
                <p style="margin: 4px 0 0 0;"><?php echo htmlspecialchars(__('Hãy đảm bảo bạn đã sao lưu Cơ sở dữ liệu và thư mục wp-content/uploads/ trước khi xóa vĩnh viễn dữ liệu.', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></p>
            </div>
        </div>

        <div class="lx-cleaner-header">
            <div class="lx-cleaner-title"><?php echo htmlspecialchars(__('Tối ưu hóa Thư viện & Dọn dẹp Media (ACF + WooCommerce)', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></div>
            <div class="lx-cleaner-desc">
                <?php echo htmlspecialchars(__('Hệ thống quét chuyên sâu toàn bộ ACF Code-Only (Clone, Repeater, Group, Gallery, WYSIWYG, Options), WooCommerce (Ảnh đại diện, Gallery nhiều ảnh, Danh mục, Biến thể, Đánh giá sản phẩm), Term Meta, Comment Meta, User Meta và kiểm tra tệp mồ côi trên ổ đĩa.', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
            </div>

            <div class="lx-cleaner-options">
                <label class="lx-cleaner-option-item">
                    <input type="checkbox" id="lx-opt-protect-trash" checked />
                    <span><?php echo htmlspecialchars(__('Bảo vệ ảnh trong bài viết/sản phẩm ở Thùng rác (Trash)', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
                </label>
            </div>

            <button id="lx-cleaner-btn-scan" class="lx-cleaner-btn lx-cleaner-btn-primary">
                <span class="dashicons dashicons-search" style="margin-top: 2px;"></span>
                <?php echo htmlspecialchars(__('Bắt đầu phân tích hệ thống', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
            </button>
        </div>

        <div class="lx-cleaner-stats-grid">
            <div class="lx-cleaner-stat-card">
                <div class="lx-cleaner-stat-label"><?php echo htmlspecialchars(__('Tổng tệp Media trong DB', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="lx-cleaner-stat-value" id="lx-stat-total-media">-</div>
            </div>
            <div class="lx-cleaner-stat-card" style="border-left: 4px solid #ef4444;">
                <div class="lx-cleaner-stat-label"><?php echo htmlspecialchars(__('Media không sử dụng (DB)', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="lx-cleaner-stat-value" id="lx-stat-unused-media">-</div>
            </div>
            <div class="lx-cleaner-stat-card" style="border-left: 4px solid #f59e0b;">
                <div class="lx-cleaner-stat-label"><?php echo htmlspecialchars(__('Tệp tin mồ côi (Disk)', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="lx-cleaner-stat-value" id="lx-stat-orphan-media">-</div>
            </div>
        </div>

        <div class="lx-cleaner-progress-section">
            <div class="lx-cleaner-progress-status">
                <span class="lx-cleaner-progress-text"><?php echo htmlspecialchars(__('Đang chuẩn bị...', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
                <span class="lx-cleaner-progress-percent">0%</span>
            </div>
            <div class="lx-cleaner-progress-bar-wrap">
                <div class="lx-cleaner-progress-bar-inner"></div>
            </div>
            <div class="lx-cleaner-log"></div>
        </div>

        <div class="lx-cleaner-tabs-nav">
            <button type="button" class="lx-cleaner-tab-link active" data-tab="unused"><?php echo htmlspecialchars(__('Media không sử dụng trong DB', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></button>
            <button type="button" class="lx-cleaner-tab-link" data-tab="orphans"><?php echo htmlspecialchars(__('Tệp mồ côi trên Disk', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></button>
        </div>

        <div id="lx-tab-unused" class="lx-cleaner-tab-content active">
            <div class="lx-cleaner-results-actions">
                <div class="lx-cleaner-toolbar-left">
                    <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; color: #ffffff;">
                        <input type="checkbox" id="lx-select-all-unused" style="width: 18px; height: 18px;" />
                        <strong><?php echo htmlspecialchars(__('Chọn tất cả', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></strong>
                    </label>
                    <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; color: #ffffff;">
                        <input type="checkbox" id="lx-select-webp-unused" style="width: 18px; height: 18px;" />
                        <strong><?php echo htmlspecialchars(__('Chỉ chọn ảnh .webp', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></strong>
                    </label>
                    <input type="text" id="lx-filter-unused" class="lx-cleaner-search-input" placeholder="<?php echo htmlspecialchars(__('Lọc theo tên file hoặc tiêu đề...', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>" />
                    <span class="lx-cleaner-selected-info" id="lx-unused-selected-info"></span>
                </div>
                <button type="button" id="lx-cleaner-btn-delete-unused" class="lx-cleaner-btn lx-cleaner-btn-danger" disabled>
                    <span class="dashicons dashicons-trash" style="margin-top: 2px;"></span>
                    <?php echo htmlspecialchars(__('Xóa mục đã chọn', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                </button>
            </div>
            <div class="lx-cleaner-grid" id="lx-unused-grid">
                <div class="lx-cleaner-no-results">
                    <span class="dashicons dashicons-info"></span>
                    <p><?php echo htmlspecialchars(__('Nhấn "Bắt đầu phân tích hệ thống" để tìm kiếm media không sử dụng.', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></p>
                </div>
            </div>
        </div>

        <div id="lx-tab-orphans" class="lx-cleaner-tab-content">
            <div class="lx-cleaner-results-actions">
                <div class="lx-cleaner-toolbar-left">
                    <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; color: #ffffff;">
                        <input type="checkbox" id="lx-select-all-orphans" style="width: 18px; height: 18px;" />
                        <strong><?php echo htmlspecialchars(__('Chọn tất cả', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></strong>
                    </label>
                    <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; color: #ffffff;">
                        <input type="checkbox" id="lx-select-webp-orphans" style="width: 18px; height: 18px;" />
                        <strong><?php echo htmlspecialchars(__('Chỉ chọn ảnh .webp', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></strong>
                    </label>
                    <input type="text" id="lx-filter-orphans" class="lx-cleaner-search-input" placeholder="<?php echo htmlspecialchars(__('Lọc theo đường dẫn file...', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>" />
                    <span class="lx-cleaner-selected-info" id="lx-orphans-selected-info"></span>
                </div>
                <button type="button" id="lx-cleaner-btn-delete-orphans" class="lx-cleaner-btn lx-cleaner-btn-danger" disabled>
                    <span class="dashicons dashicons-trash" style="margin-top: 2px;"></span>
                    <?php echo htmlspecialchars(__('Xóa mục đã chọn', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                </button>
            </div>
            <div class="lx-cleaner-list" id="lx-orphans-list">
                <div class="lx-cleaner-no-results">
                    <span class="dashicons dashicons-info"></span>
                    <p><?php echo htmlspecialchars(__('Nhấn "Bắt đầu phân tích hệ thống" để quét các tệp tin mồ côi.', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></p>
                </div>
            </div>
        </div>
    </div>

    <script>
        jQuery(document).ready(function($) {
            const lxCleanerData = {
                nonceScan: '<?php echo wp_create_nonce("lx_media_cleaner_scan_nonce"); ?>',
                nonceDelete: '<?php echo wp_create_nonce("lx_media_cleaner_delete_nonce"); ?>',
                adminEditBase: '<?php echo htmlspecialchars(admin_url("post.php?action=edit&post="), ENT_QUOTES, "UTF-8"); ?>'
            };

            let state = {
                scanning: false,
                deleting: false,
                totalAttachments: 0,
                batchSize: 100,
                unusedAttachments: [],
                orphanFiles: [],
                selectedUnused: [],
                selectedOrphans: [],
                deletedUnusedCount: 0,
                deletedOrphansCount: 0
            };

            const $scanBtn = $('#lx-cleaner-btn-scan');
            const $delUnusedBtn = $('#lx-cleaner-btn-delete-unused');
            const $delOrphansBtn = $('#lx-cleaner-btn-delete-orphans');
            const $progressBar = $('.lx-cleaner-progress-bar-inner');
            const $progressSection = $('.lx-cleaner-progress-section');
            const $progressText = $('.lx-cleaner-progress-text');
            const $progressPercent = $('.lx-cleaner-progress-percent');
            const $log = $('.lx-cleaner-log');

            const $statTotalMedia = $('#lx-stat-total-media');
            const $statUnusedMedia = $('#lx-stat-unused-media');
            const $statOrphanMedia = $('#lx-stat-orphan-media');

            const $unusedGrid = $('#lx-unused-grid');
            const $orphansList = $('#lx-orphans-list');

            $progressSection.hide();
            updateUIStates();

            function escapeHtml(str) {
                if (str === null || str === undefined) return '';
                return String(str)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            function log(message, type = '') {
                const time = new Date().toLocaleTimeString();
                const typeClass = type ? ` ${type}` : '';
                $log.append(`<div class="lx-cleaner-log-item${typeClass}">[${escapeHtml(time)}] ${escapeHtml(message)}</div>`);
                $log.scrollTop($log[0].scrollHeight);
            }

            $('.lx-cleaner-tab-link').on('click', function(e) {
                e.preventDefault();
                const tabId = $(this).data('tab');
                $('.lx-cleaner-tab-link').removeClass('active');
                $(this).addClass('active');
                $('.lx-cleaner-tab-content').removeClass('active');
                $(`#lx-tab-${tabId}`).addClass('active');
            });

            function setProgress(percentage, text) {
                const safePct = Math.max(0, Math.min(100, percentage));
                $progressBar.css('width', `${safePct}%`);
                $progressPercent.text(`${Math.round(safePct)}%`);
                if (text) $progressText.text(text);
            }

            function resetScan() {
                state.unusedAttachments = [];
                state.orphanFiles = [];
                state.selectedUnused = [];
                state.selectedOrphans = [];
                $unusedGrid.empty();
                $orphansList.empty();
                $('#lx-select-all-unused').prop('checked', false);
                $('#lx-select-webp-unused').prop('checked', false);
                $('#lx-select-all-orphans').prop('checked', false);
                $('#lx-select-webp-orphans').prop('checked', false);
                $('#lx-filter-unused').val('');
                $('#lx-filter-orphans').val('');
                $statUnusedMedia.text('-');
                $statOrphanMedia.text('-');
            }

            // Main Scan Controller
            $scanBtn.on('click', function(e) {
                e.preventDefault();
                if (state.scanning || state.deleting) return;

                const protectTrash = $('#lx-opt-protect-trash').is(':checked') ? 1 : 0;

                state.scanning = true;
                resetScan();
                updateUIStates();
                $progressSection.fadeIn(250);
                $log.empty();

                log('Khởi tạo phân tích hệ thống (WordPress + ACF + WooCommerce)...', 'success');
                setProgress(5, 'Đang thu thập dữ liệu tham chiếu từ DB...');

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'lx_media_cleaner_start_scan',
                        protect_trash: protectTrash,
                        scan_elementor: 0,
                        security: lxCleanerData.nonceScan
                    },
                    success: function(response) {
                        if (response.success) {
                            state.totalAttachments = parseInt(response.data.total, 10) || 0;
                            state.batchSize = parseInt(response.data.batch_size, 10) || 100;
                            $statTotalMedia.text(state.totalAttachments);

                            const stats = response.data.stats || {};
                            log(`Đã lập chỉ mục: ${stats.acf_groups || 0} nhóm ACF (${stats.acf_media_fields || 0} trường media/gallery), ${stats.used_ids || 0} ID đang dùng.`, 'info');
                            log(`Phạm vi quét: ${state.totalAttachments} tệp Media trong thư viện.`, 'success');

                            if (state.totalAttachments === 0) {
                                scanOrphansStep();
                            } else {
                                scanAttachmentsBatchStep(0);
                            }
                        } else {
                            log(`Lỗi khởi động quét: ${response.data || 'Không xác định'}`, 'error');
                            state.scanning = false;
                            updateUIStates();
                        }
                    },
                    error: function() {
                        log('Lỗi kết nối máy chủ khi bắt đầu quét.', 'error');
                        state.scanning = false;
                        updateUIStates();
                    }
                });
            });

            function scanAttachmentsBatchStep(offset) {
                const percent = 5 + (offset / state.totalAttachments) * 65;
                setProgress(percent, `Đang đối chiếu Media trong DB: ${offset}/${state.totalAttachments}`);

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'lx_media_cleaner_scan_attachments_batch',
                        offset: offset,
                        security: lxCleanerData.nonceScan
                    },
                    success: function(response) {
                        if (response.success) {
                            if (response.data.unused && response.data.unused.length > 0) {
                                state.unusedAttachments = state.unusedAttachments.concat(response.data.unused);
                            }

                            const nextOffset = offset + state.batchSize;
                            if (nextOffset < state.totalAttachments) {
                                scanAttachmentsBatchStep(nextOffset);
                            } else {
                                log(`Đối chiếu DB hoàn tất. Tìm thấy ${state.unusedAttachments.length} media không sử dụng.`, 'success');
                                scanOrphansStep();
                            }
                        } else {
                            log(`Lỗi khi quét batch tại offset ${offset}: ${response.data}`, 'error');
                            scanOrphansStep();
                        }
                    },
                    error: function() {
                        log(`Lỗi mạng tại batch offset ${offset}. Bỏ qua batch này...`, 'error');
                        const nextOffset = offset + state.batchSize;
                        if (nextOffset < state.totalAttachments) {
                            scanAttachmentsBatchStep(nextOffset);
                        } else {
                            scanOrphansStep();
                        }
                    }
                });
            }

            function scanOrphansStep() {
                setProgress(75, 'Đang quét tệp mồ côi (orphans) trên thư mục uploads...');
                log('Bắt đầu so khớp tệp tin vật lý trên Disk với DB & nội dung...', 'info');

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'lx_media_cleaner_scan_orphans',
                        clean_webp: 0,
                        security: lxCleanerData.nonceScan
                    },
                    success: function(response) {
                        if (response.success) {
                            state.orphanFiles = response.data.orphans || [];
                            const protectedCount = parseInt(response.data.protected_in_content || 0, 10);
                            if (protectedCount > 0) {
                                log(`Đã tự động bảo vệ ${protectedCount} file ngoài Media Library nhưng vẫn đang được nhúng URL trong nội dung/ACF.`, 'info');
                            }
                            log(`So khớp Disk hoàn tất. Tìm thấy ${state.orphanFiles.length} tệp mồ côi trên Disk.`, 'success');
                            setProgress(100, 'Hoàn tất phân tích!');
                            renderResults();
                        } else {
                            log(`Lỗi khi quét tệp mồ côi: ${response.data}`, 'error');
                            setProgress(100, 'Quét hoàn tất với lỗi.');
                            renderResults();
                        }
                    },
                    error: function() {
                        log('Lỗi kết nối khi quét tệp mồ côi.', 'error');
                        setProgress(100, 'Quét hoàn tất với lỗi.');
                        renderResults();
                    },
                    complete: function() {
                        state.scanning = false;
                        updateUIStates();
                    }
                });
            }

            function renderUnusedList() {
                $statUnusedMedia.text(`${state.unusedAttachments.length} (${formatBytes(sumBytes(state.unusedAttachments))})`);
                $unusedGrid.empty();

                if (state.unusedAttachments.length === 0) {
                    $unusedGrid.html(`
                        <div class="lx-cleaner-no-results">
                            <span class="dashicons dashicons-yes-alt"></span>
                            <p>Tuyệt vời! Không tìm thấy media nào không sử dụng.</p>
                        </div>
                    `);
                    return;
                }

                const keyword = ($('#lx-filter-unused').val() || '').trim().toLowerCase();
                let rendered = 0;

                state.unusedAttachments.forEach(function(item) {
                    const haystack = `${item.title || ''} ${item.filename || ''} ${item.rel_file || ''}`.toLowerCase();
                    if (keyword && haystack.indexOf(keyword) === -1) {
                        return;
                    }
                    rendered++;

                    const isWebp = /\.webp$/i.test(item.rel_file || item.filename || '');
                    const previewHtml = item.is_image && item.url ?
                        `<img src="${escapeHtml(item.url)}" alt="${escapeHtml(item.title)}" loading="lazy" />` :
                        `<span class="dashicons dashicons-media-default lx-icon-placeholder"></span>`;

                    const card = `
                        <div class="lx-cleaner-card" id="lx-unused-card-${item.id}">
                            <input type="checkbox" class="lx-cleaner-card-checkbox lx-unused-checkbox" data-id="${item.id}" data-bytes="${item.size_bytes || 0}" data-is-webp="${isWebp ? 1 : 0}" />
                            <div class="lx-cleaner-card-preview">${previewHtml}</div>
                            <div class="lx-cleaner-card-title" title="${escapeHtml(item.title)}">${escapeHtml(item.title || '(Không tiêu đề)')}</div>
                            <div class="lx-cleaner-card-info" title="${escapeHtml(item.rel_file)}">${escapeHtml(item.filename)}</div>
                            <div class="lx-cleaner-card-meta">
                                <span>#${item.id} • ${escapeHtml(item.date)}</span>
                                <span>${escapeHtml(item.size)}</span>
                            </div>
                            <div class="lx-cleaner-card-links">
                                <a href="${lxCleanerData.adminEditBase}${item.id}" target="_blank">Chi tiết WP</a>
                                ${item.url ? `<a href="${escapeHtml(item.url)}" target="_blank">Xem tệp</a>` : ''}
                            </div>
                        </div>
                    `;
                    $unusedGrid.append(card);
                });

                if (rendered === 0) {
                    $unusedGrid.html(`
                        <div class="lx-cleaner-no-results">
                            <span class="dashicons dashicons-search"></span>
                            <p>Không có mục nào khớp với từ khóa lọc.</p>
                        </div>
                    `);
                }
            }

            function renderOrphansList() {
                $statOrphanMedia.text(`${state.orphanFiles.length} (${formatBytes(sumBytes(state.orphanFiles))})`);
                $orphansList.empty();

                if (state.orphanFiles.length === 0) {
                    $orphansList.html(`
                        <div class="lx-cleaner-no-results">
                            <span class="dashicons dashicons-yes-alt"></span>
                            <p>Tuyệt vời! Không phát hiện tệp mồ côi nào trên thư mục uploads.</p>
                        </div>
                    `);
                    return;
                }

                const listHeader = `
                    <div class="lx-cleaner-list-header">
                        <div></div>
                        <div>Đường dẫn tệp tin</div>
                        <div>Dung lượng</div>
                        <div>Hành động</div>
                    </div>
                `;
                $orphansList.append(listHeader);

                const keyword = ($('#lx-filter-orphans').val() || '').trim().toLowerCase();
                let rendered = 0;

                state.orphanFiles.forEach(function(item, idx) {
                    if (keyword && (item.rel_path || '').toLowerCase().indexOf(keyword) === -1) {
                        return;
                    }
                    rendered++;
                    const isWebp = !!item.is_webp || /\.webp$/i.test(item.rel_path || '');
                    const webpBadge = isWebp ?
                        '<span style="display:inline-block;margin-left:6px;padding:2px 6px;border-radius:4px;font-size:10px;font-weight:700;background:#dbeafe;color:#1e40af;vertical-align:middle;">WEBP</span>' :
                        '';
                    const row = `
                        <div class="lx-cleaner-list-row" id="lx-orphan-row-${idx}">
                            <div>
                                <input type="checkbox" class="lx-orphan-checkbox" data-path="${escapeHtml(item.path)}" data-index="${idx}" data-bytes="${item.size_bytes || 0}" data-is-webp="${isWebp ? 1 : 0}" />
                            </div>
                            <div style="word-break: break-all;" title="${escapeHtml(item.path)}">${escapeHtml(item.rel_path)}${webpBadge}</div>
                            <div>${escapeHtml(item.size)}</div>
                            <div>
                                ${item.url ? `<a href="${escapeHtml(item.url)}" target="_blank" class="lx-cleaner-btn lx-cleaner-btn-secondary" style="padding: 6px 12px; font-size: 11px; margin: 0; line-height: 1;"><span class="dashicons dashicons-visibility" style="font-size: 14px; width: 14px; height: 14px; margin-right: 2px;"></span> Xem</a>` : ''}
                            </div>
                        </div>
                    `;
                    $orphansList.append(row);
                });

                if (rendered === 0) {
                    $orphansList.append(`
                        <div class="lx-cleaner-no-results">
                            <span class="dashicons dashicons-search"></span>
                            <p>Không có tệp mồ côi nào khớp với từ khóa lọc.</p>
                        </div>
                    `);
                }
            }

            function renderResults() {
                renderUnusedList();
                renderOrphansList();
                updateUIStates();
            }

            $('#lx-filter-unused').on('input', function() {
                $('#lx-select-all-unused').prop('checked', false);
                $('#lx-select-webp-unused').prop('checked', false);
                renderUnusedList();
                updateUIStates();
            });

            $('#lx-filter-orphans').on('input', function() {
                $('#lx-select-all-orphans').prop('checked', false);
                $('#lx-select-webp-orphans').prop('checked', false);
                renderOrphansList();
                updateUIStates();
            });

            // Deletion handlers: Unused Attachments
            $delUnusedBtn.on('click', function(e) {
                e.preventDefault();
                if (state.deleting || state.scanning) return;

                state.selectedUnused = [];
                $('.lx-unused-checkbox:checked').each(function() {
                    state.selectedUnused.push(parseInt($(this).data('id'), 10));
                });

                if (state.selectedUnused.length === 0) {
                    alert('Vui lòng chọn ít nhất một media để xóa.');
                    return;
                }

                if (!confirm(`Bạn có chắc chắn muốn xóa vĩnh viễn ${state.selectedUnused.length} mục media đã chọn? Hành động này không thể hoàn tác!`)) {
                    return;
                }

                state.deleting = true;
                state.deletedUnusedCount = 0;
                updateUIStates();
                $progressSection.fadeIn(250);
                setProgress(0, 'Đang tiến hành xóa media không sử dụng...');
                log(`Bắt đầu xóa ${state.selectedUnused.length} media không sử dụng trong DB...`);

                deleteUnusedBatchStep(0);
            });

            function deleteUnusedBatchStep(index) {
                const batch = state.selectedUnused.slice(index, index + 20);
                if (batch.length === 0) {
                    log(`Hoàn tất! Đã xóa ${state.deletedUnusedCount}/${state.selectedUnused.length} media khỏi hệ thống.`, 'success');
                    setProgress(100, 'Xóa hoàn tất!');
                    state.deleting = false;
                    state.totalAttachments = Math.max(0, state.totalAttachments - state.deletedUnusedCount);
                    $statTotalMedia.text(state.totalAttachments);
                    $('#lx-select-all-unused').prop('checked', false);
                    $('#lx-select-webp-unused').prop('checked', false);
                    renderUnusedList();
                    updateUIStates();
                    return;
                }

                const percent = (index / state.selectedUnused.length) * 100;
                setProgress(percent, `Đang xóa media: ${index}/${state.selectedUnused.length}`);

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'lx_media_cleaner_delete_unused_batch',
                        ids: batch,
                        security: lxCleanerData.nonceDelete
                    },
                    success: function(response) {
                        if (response.success) {
                            const deletedIds = (response.data && Array.isArray(response.data.deleted_ids)) ?
                                response.data.deleted_ids.map(x => parseInt(x, 10)) :
                                batch;
                            state.deletedUnusedCount += deletedIds.length;
                            state.unusedAttachments = state.unusedAttachments.filter(item => deletedIds.indexOf(item.id) === -1);
                            deletedIds.forEach(id => $(`#lx-unused-card-${id}`).css('opacity', 0.25));
                            log(`Đã xóa ${deletedIds.length} media (ID: ${deletedIds.join(', ')}).`);
                        } else {
                            log(`Lỗi khi xóa batch media: ${response.data}`, 'error');
                        }
                        deleteUnusedBatchStep(index + 20);
                    },
                    error: function() {
                        log('Lỗi mạng khi thực hiện xóa batch. Tiếp tục batch tiếp theo...', 'error');
                        deleteUnusedBatchStep(index + 20);
                    }
                });
            }

            // Delete orphans handlers
            $delOrphansBtn.on('click', function(e) {
                e.preventDefault();
                if (state.deleting || state.scanning) return;

                state.selectedOrphans = [];
                $('.lx-orphan-checkbox:checked').each(function() {
                    state.selectedOrphans.push({
                        path: String($(this).data('path')),
                        index: parseInt($(this).data('index'), 10)
                    });
                });

                if (state.selectedOrphans.length === 0) {
                    alert('Vui lòng chọn ít nhất một tệp để xóa.');
                    return;
                }

                if (!confirm(`Bạn có chắc chắn muốn xóa vĩnh viễn ${state.selectedOrphans.length} tệp mồ côi trên disk? Hành động này không thể phục hồi!`)) {
                    return;
                }

                state.deleting = true;
                state.deletedOrphansCount = 0;
                updateUIStates();
                $progressSection.fadeIn(250);
                setProgress(0, 'Đang tiến hành xóa tệp mồ côi trên disk...');
                log(`Bắt đầu xóa ${state.selectedOrphans.length} tệp tin mồ côi...`);

                deleteOrphansBatchStep(0);
            });

            function deleteOrphansBatchStep(index) {
                const batch = state.selectedOrphans.slice(index, index + 50);
                if (batch.length === 0) {
                    log(`Hoàn tất! Đã xóa ${state.deletedOrphansCount}/${state.selectedOrphans.length} tệp mồ côi.`, 'success');
                    setProgress(100, 'Xóa hoàn tất!');
                    state.deleting = false;
                    $('#lx-select-all-orphans').prop('checked', false);
                    $('#lx-select-webp-orphans').prop('checked', false);
                    renderOrphansList();
                    updateUIStates();
                    return;
                }

                const percent = (index / state.selectedOrphans.length) * 100;
                setProgress(percent, `Đang xóa tệp mồ côi: ${index}/${state.selectedOrphans.length}`);

                const paths = batch.map(item => item.path);

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'lx_media_cleaner_delete_orphans_batch',
                        paths: paths,
                        security: lxCleanerData.nonceDelete
                    },
                    success: function(response) {
                        if (response.success) {
                            const deletedPaths = (response.data && Array.isArray(response.data.deleted_paths)) ?
                                response.data.deleted_paths :
                                paths;
                            state.deletedOrphansCount += deletedPaths.length;
                            state.orphanFiles = state.orphanFiles.filter(o => deletedPaths.indexOf(o.path) === -1);
                            batch.forEach(item => {
                                if (deletedPaths.indexOf(item.path) !== -1) {
                                    $(`#lx-orphan-row-${item.index}`).css('opacity', 0.25);
                                }
                            });
                            log(`Đã xóa ${deletedPaths.length} tệp mồ côi trên disk.`);
                        } else {
                            log(`Lỗi khi xóa tệp mồ côi: ${response.data}`, 'error');
                        }
                        deleteOrphansBatchStep(index + 50);
                    },
                    error: function() {
                        log('Lỗi kết nối khi xóa tệp mồ côi. Tiếp tục batch tiếp theo...', 'error');
                        deleteOrphansBatchStep(index + 50);
                    }
                });
            }

            // Checkbox events
            function syncUnusedHeaderCheckboxes() {
                const total = $('.lx-unused-checkbox').length;
                const checked = $('.lx-unused-checkbox:checked').length;
                $('#lx-select-all-unused').prop('checked', total > 0 && checked === total);

                const totalWebp = $('.lx-unused-checkbox[data-is-webp="1"]').length;
                const checkedWebp = $('.lx-unused-checkbox[data-is-webp="1"]:checked').length;
                $('#lx-select-webp-unused').prop('checked', totalWebp > 0 && checkedWebp === totalWebp);
            }

            $('#lx-select-all-unused').on('change', function() {
                const checked = $(this).prop('checked');
                $('.lx-unused-checkbox').prop('checked', checked);
                syncUnusedHeaderCheckboxes();
                updateUIStates();
            });

            $('#lx-select-webp-unused').on('change', function() {
                const checked = $(this).prop('checked');
                $('.lx-unused-checkbox[data-is-webp="1"]').prop('checked', checked);
                syncUnusedHeaderCheckboxes();
                updateUIStates();
            });

            function syncOrphanHeaderCheckboxes() {
                const total = $('.lx-orphan-checkbox').length;
                const checked = $('.lx-orphan-checkbox:checked').length;
                $('#lx-select-all-orphans').prop('checked', total > 0 && checked === total);

                const totalWebp = $('.lx-orphan-checkbox[data-is-webp="1"]').length;
                const checkedWebp = $('.lx-orphan-checkbox[data-is-webp="1"]:checked').length;
                $('#lx-select-webp-orphans').prop('checked', totalWebp > 0 && checkedWebp === totalWebp);
            }

            $('#lx-select-all-orphans').on('change', function() {
                const checked = $(this).prop('checked');
                $('.lx-orphan-checkbox').prop('checked', checked);
                syncOrphanHeaderCheckboxes();
                updateUIStates();
            });

            $('#lx-select-webp-orphans').on('change', function() {
                const checked = $(this).prop('checked');
                $('.lx-orphan-checkbox[data-is-webp="1"]').prop('checked', checked);
                syncOrphanHeaderCheckboxes();
                updateUIStates();
            });

            $(document).on('change', '.lx-unused-checkbox', function() {
                syncUnusedHeaderCheckboxes();
                updateUIStates();
            });

            $(document).on('change', '.lx-orphan-checkbox', function() {
                syncOrphanHeaderCheckboxes();
                updateUIStates();
            });

            function sumBytes(arr) {
                return arr.reduce((acc, curr) => acc + (curr.size_bytes || 0), 0);
            }

            function formatBytes(bytes, decimals = 2) {
                if (!bytes || bytes <= 0) return '0 Bytes';
                const k = 1024;
                const dm = decimals < 0 ? 0 : decimals;
                const sizes = ['Bytes', 'KB', 'MB', 'GB'];
                const i = Math.floor(Math.log(bytes) / Math.log(k));
                return parseFloat((bytes / Math.pow(k, i)).toFixed(dm)) + ' ' + sizes[i];
            }

            function updateUIStates() {
                let unusedCheckedCount = 0;
                let unusedCheckedBytes = 0;
                $('.lx-unused-checkbox:checked').each(function() {
                    unusedCheckedCount++;
                    unusedCheckedBytes += parseInt($(this).data('bytes'), 10) || 0;
                });

                let orphansCheckedCount = 0;
                let orphansCheckedBytes = 0;
                $('.lx-orphan-checkbox:checked').each(function() {
                    orphansCheckedCount++;
                    orphansCheckedBytes += parseInt($(this).data('bytes'), 10) || 0;
                });

                $('#lx-unused-selected-info').text(
                    unusedCheckedCount > 0 ? `Đã chọn ${unusedCheckedCount} mục (${formatBytes(unusedCheckedBytes)})` : ''
                );
                $('#lx-orphans-selected-info').text(
                    orphansCheckedCount > 0 ? `Đã chọn ${orphansCheckedCount} tệp (${formatBytes(orphansCheckedBytes)})` : ''
                );

                $scanBtn.prop('disabled', state.scanning || state.deleting);
                $delUnusedBtn.prop('disabled', state.scanning || state.deleting || unusedCheckedCount === 0);
                $delOrphansBtn.prop('disabled', state.scanning || state.deleting || orphansCheckedCount === 0);
            }
        });
    </script>
<?php
}

/**
 * Tự động khám phá toàn bộ trường ACF (Code-Only PHP + DB), bao gồm Clone, Repeater, Group, Flexible Content.
 *
 * @return array{
 *     media_regexes: string[],
 *     media_field_keys: array<string, bool>,
 *     acf_groups_count: int,
 *     acf_media_fields_count: int
 * }
 */
function lx_media_cleaner_discover_acf_fields()
{
    global $wpdb;

    $media_patterns    = [];
    $media_field_keys  = [];
    $acf_groups_count  = 0;
    $media_field_count = 0;

    $walk_fields = function ($fields, $prefix_parts = []) use (&$walk_fields, &$media_patterns, &$media_field_keys, &$media_field_count) {
        if (!is_array($fields)) {
            return;
        }

        foreach ($fields as $field) {
            if (!is_array($field)) {
                continue;
            }

            $type = isset($field['type']) ? (string) $field['type'] : '';
            $name = isset($field['name']) ? (string) $field['name'] : '';
            $key  = isset($field['key']) ? (string) $field['key'] : '';

            if (in_array($type, ['image', 'file', 'gallery'], true) && $name !== '') {
                $media_field_count++;
                if ($key !== '') {
                    $media_field_keys[$key] = true;
                }

                // Tạo pattern khớp với postmeta/options (hỗ trợ repeater/group lồng nhau và hậu tố Polylang _en...)
                $regex_parts = [];
                foreach ($prefix_parts as $part) {
                    if ($part === '*') {
                        $regex_parts[] = '\d+';
                    } else {
                        $regex_parts[] = preg_quote($part, '/');
                    }
                }
                $regex_parts[] = preg_quote($name, '/');
                $pattern       = implode('_', $regex_parts) . '(?:_[a-z]{2,5})?';
                $media_patterns[$pattern] = true;
            }

            if (!empty($field['sub_fields']) && is_array($field['sub_fields'])) {
                $next_parts = $prefix_parts;
                if ($name !== '') {
                    $next_parts[] = $name;
                }
                if (in_array($type, ['repeater', 'flexible_content'], true)) {
                    $next_parts[] = '*';
                }
                $walk_fields($field['sub_fields'], $next_parts);
            }

            if ($type === 'flexible_content' && !empty($field['layouts']) && is_array($field['layouts'])) {
                foreach ($field['layouts'] as $layout) {
                    if (!empty($layout['sub_fields']) && is_array($layout['sub_fields'])) {
                        $next_parts = $prefix_parts;
                        if ($name !== '') {
                            $next_parts[] = $name;
                        }
                        $next_parts[] = '*';
                        $walk_fields($layout['sub_fields'], $next_parts);
                    }
                }
            }
        }
    };

    // 1. ACF Runtime API (quét toàn bộ Code-Only Local Field Groups + DB Field Groups + Clone đã mở rộng)
    if (function_exists('acf_get_field_groups') && function_exists('acf_get_fields')) {
        $groups = acf_get_field_groups();
        if (is_array($groups)) {
            $acf_groups_count = count($groups);
            foreach ($groups as $group) {
                $fields = acf_get_fields($group);
                if (is_array($fields)) {
                    $walk_fields($fields, []);
                }
            }
        }
    }

    // 2. Fallback từ DB nếu có trường ACF tạo qua giao diện Admin cũ (post_type = acf-field)
    $db_acf_fields = $wpdb->get_results("SELECT post_name, post_excerpt, post_content FROM {$wpdb->posts} WHERE post_type = 'acf-field'");
    if (is_array($db_acf_fields)) {
        foreach ($db_acf_fields as $row) {
            $content = maybe_unserialize($row->post_content);
            if (is_array($content) && isset($content['type']) && in_array($content['type'], ['image', 'file', 'gallery'], true)) {
                if (!empty($row->post_name)) {
                    $media_field_keys[(string) $row->post_name] = true;
                }
                if (!empty($row->post_excerpt)) {
                    $p = '(?:.+_)?' . preg_quote((string) $row->post_excerpt, '/');
                    $media_patterns[$p] = true;
                }
            }
        }
    }

    // Gom các regex nhỏ thành batch regex ~40 pattern mỗi nhóm để tối ưu tốc độ preg_match
    $pattern_list  = array_keys($media_patterns);
    $media_regexes = [];
    if (!empty($pattern_list)) {
        foreach (array_chunk($pattern_list, 40) as $chunk) {
            $media_regexes[] = '/^(?:' . implode('|', $chunk) . ')$/';
        }
    }

    return [
        'media_regexes'          => $media_regexes,
        'media_field_keys'       => $media_field_keys,
        'acf_groups_count'       => $acf_groups_count,
        'acf_media_fields_count' => $media_field_count,
    ];
}

/**
 * Kiểm tra xem một tên meta_key có thuộc danh sách trường media ACF hay không.
 *
 * @param string $meta_key
 * @param array  $acf_info
 * @return bool
 */
function lx_media_cleaner_is_acf_media_key($meta_key, $acf_info)
{
    if ($meta_key === '' || empty($acf_info['media_regexes'])) {
        return false;
    }

    foreach ($acf_info['media_regexes'] as $regex) {
        if (preg_match($regex, $meta_key)) {
            return true;
        }
    }

    return false;
}

/**
 * Trích xuất toàn bộ Attachment ID từ giá trị đơn, chuỗi phân cách dấu phẩy, mảng serialize hoặc JSON.
 *
 * @param mixed $val
 * @param array $used_ids
 */
function lx_media_cleaner_extract_ids_from_value($val, &$used_ids)
{
    if ($val === '' || $val === null || $val === false) {
        return;
    }

    if (is_int($val)) {
        if ($val > 0) {
            $used_ids[$val] = true;
        }
        return;
    }

    if (is_string($val)) {
        $trimmed = trim($val);
        if ($trimmed === '') {
            return;
        }

        // 1. Chuỗi số nguyên đơn (ID trực tiếp)
        if (ctype_digit($trimmed)) {
            $id = (int) $trimmed;
            if ($id > 0) {
                $used_ids[$id] = true;
            }
            return;
        }

        // 2. Danh sách phân cách dấu phẩy (WooCommerce _product_image_gallery: "101,102,103")
        if (preg_match('/^[0-9]+(?:\s*,\s*[0-9]+)+$/', $trimmed)) {
            $parts = explode(',', $trimmed);
            foreach ($parts as $part) {
                $id = (int) trim($part);
                if ($id > 0) {
                    $used_ids[$id] = true;
                }
            }
            return;
        }

        // 3. Serialized array (ACF Gallery: a:2:{i:0;s:3:"101";...})
        if (strpos($trimmed, 'a:') === 0 || strpos($trimmed, 'i:') === 0 || strpos($trimmed, 's:') === 0) {
            $unserialized = @maybe_unserialize($trimmed);
            if (is_array($unserialized)) {
                lx_media_cleaner_extract_ids_from_value($unserialized, $used_ids);
                return;
            }
        }

        // 4. JSON array/object
        if ($trimmed[0] === '[' || $trimmed[0] === '{') {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                lx_media_cleaner_extract_ids_from_value($decoded, $used_ids);
                return;
            }
        }

        return;
    }

    if (is_array($val)) {
        foreach ($val as $k => $v) {
            if (is_array($v)) {
                lx_media_cleaner_extract_ids_from_value($v, $used_ids);
            } elseif (is_int($v) && $v > 0) {
                $used_ids[$v] = true;
            } elseif (is_string($v) && ctype_digit(trim($v))) {
                $id = (int) trim($v);
                if ($id > 0) {
                    $used_ids[$id] = true;
                }
            }
        }
    }
}

/**
 * Trích xuất Attachment ID (wp-image-ID, Gutenberg block, shortcode gallery) và token đường dẫn media từ văn bản/HTML/JSON.
 *
 * @param string $text
 * @param array  $used_ids
 * @param array  $token_map
 */
function lx_media_cleaner_extract_tokens_and_ids_from_text($text, &$used_ids, &$token_map)
{
    if (!is_string($text) || $text === '') {
        return;
    }

    // Chuẩn hóa dấu \/ trong JSON / Gutenberg / Elementor
    if (strpos($text, '\\/') !== false) {
        $text = str_replace('\\/', '/', $text);
    }

    // 1. Classic Editor & Gutenberg: class="wp-image-123"
    if (strpos($text, 'wp-image-') !== false && preg_match_all('/\bwp-image-(\d+)\b/', $text, $m_wp_img)) {
        foreach ($m_wp_img[1] as $raw_id) {
            $id = (int) $raw_id;
            if ($id > 0) {
                $used_ids[$id] = true;
            }
        }
    }

    // 2. Gutenberg blocks: <!-- wp:image {"id":123...} -->, wp:cover, wp:media-text, wp:gallery, wp:file, wp:audio, wp:video
    if (strpos($text, '<!-- wp:') !== false && preg_match_all('/<!--\s+wp:(?:image|media-text|cover|gallery|file|audio|video)\s+\{[^}]*"id"\s*:\s*(\d+)/', $text, $m_gb)) {
        foreach ($m_gb[1] as $raw_id) {
            $id = (int) $raw_id;
            if ($id > 0) {
                $used_ids[$id] = true;
            }
        }
    }

    // 3. Shortcode [gallery ids="12,34,56"] hoặc [gallery link="file" ids="12,34"]
    if (stripos($text, 'ids=') !== false && preg_match_all('/\bids=["\']([0-9,\s]+)["\']/', $text, $m_gal)) {
        foreach ($m_gal[1] as $id_list) {
            lx_media_cleaner_extract_ids_from_value($id_list, $used_ids);
        }
    }

    // 4. Trích xuất đường dẫn/URL file media (hỗ trợ cả khoảng trắng trong tên file khi nằm trong quotes)
    $ext_regex = 'jpe?g|png|gif|webp|avif|svg|bmp|tiff?|ico|pdf|mp4|webm|mov|m4v|mp3|wav|ogg|m4a|zip|rar|7z|docx?|xlsx?|pptx?|csv|txt';
    if (preg_match_all('/(?:https?:)?\/\/[^"\'<>\r\n]+\.(?:' . $ext_regex . ')(?:\?[^"\'<>\s]*)?/i', $text, $m_urls)) {
        foreach ($m_urls[0] as $url) {
            $clean = preg_replace('/\?.*$/', '', $url);
            $token_map[$clean] = true;
            if (strpos($clean, '%') !== false) {
                $decoded = rawurldecode($clean);
                $token_map[$decoded] = true;
            }
        }
    }

    // Bắt thêm đường dẫn tương đối kiểu 2026/10/ten-file.jpg hoặc ten-file.jpg
    if (preg_match_all('/[a-zA-Z0-9_.\/%\-]+\.(?:' . $ext_regex . ')/i', $text, $m_rel)) {
        foreach ($m_rel[0] as $rel) {
            $token_map[$rel] = true;
            if (strpos($rel, '%') !== false) {
                $token_map[rawurldecode($rel)] = true;
            }
        }
    }

    // Bắt các đường dẫn bên trong dấu nháy kép/đơn phòng trường hợp tên file có dấu cách hoặc tiếng Việt
    if (preg_match_all('/["\']([^"\'\r\n]{3,240}\.(?:' . $ext_regex . '))["\']/i', $text, $m_quoted)) {
        foreach ($m_quoted[1] as $q_val) {
            $token_map[$q_val] = true;
            if (strpos($q_val, '%') !== false) {
                $token_map[rawurldecode($q_val)] = true;
            }
        }
    }
}

/**
 * Thu thập toàn bộ tham chiếu media đang được sử dụng trên toàn hệ thống.
 *
 * @param array $options ['protect_trash' => bool, 'scan_elementor' => bool]
 * @return array{ids: array<int, bool>, strings: string, stats: array}
 */
function lx_media_cleaner_gather_used_references($options = [])
{
    global $wpdb;

    $protect_trash  = isset($options['protect_trash']) ? (bool) $options['protect_trash'] : true;
    $scan_elementor = isset($options['scan_elementor']) ? (bool) $options['scan_elementor'] : lx_media_cleaner_is_elementor_active();

    $used_ids  = [];
    $token_map = [];

    // Tập trạng thái bài viết được bảo vệ
    $allowed_statuses = ['publish', 'draft', 'private', 'future', 'pending', 'wc-pending', 'wc-processing', 'wc-on-hold', 'wc-completed'];
    if ($protect_trash) {
        $allowed_statuses[] = 'trash';
    }
    $statuses_in = "'" . implode("','", array_map('esc_sql', $allowed_statuses)) . "'";

    // Loại trừ post_type không phải nội dung thực tế
    $excluded_types = ['attachment', 'revision'];
    if (!$scan_elementor) {
        $excluded_types[] = 'elementor_library';
    }
    $excluded_types_in = "'" . implode("','", array_map('esc_sql', $excluded_types)) . "'";

    // ── 1. Khám phá toàn bộ ACF Fields (Code-Only + DB) ─────────────────────────
    $acf_info         = lx_media_cleaner_discover_acf_fields();
    $acf_key_lookup   = $acf_info['media_field_keys'];

    // Tìm các meta_key có dòng tham chiếu ACF (_meta_key => field_xxx) thuộc loại image/file/gallery
    $acf_ref_meta_keys = [];
    if (!empty($acf_key_lookup)) {
        $ref_rows = $wpdb->get_results("SELECT DISTINCT meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key LIKE '\_%' AND meta_value LIKE '%field_%'");
        if (is_array($ref_rows)) {
            foreach ($ref_rows as $r) {
                $val = (string) $r->meta_value;
                $matched = isset($acf_key_lookup[$val]);
                if (!$matched) {
                    // Hỗ trợ key dạng Clone: field_tpl_clone_field_h01_image
                    foreach ($acf_key_lookup as $fk => $_unused) {
                        if (substr($val, -strlen($fk)) === $fk) {
                            $matched = true;
                            break;
                        }
                    }
                }
                if ($matched && strlen($r->meta_key) > 1) {
                    $acf_ref_meta_keys[substr($r->meta_key, 1)] = true;
                }
            }
        }
    }

    // ── 2. Quét wp_posts (post_content & post_excerpt) ──────────────────────────
    $post_rows = $wpdb->get_results("
        SELECT post_content, post_excerpt
        FROM {$wpdb->posts}
        WHERE post_type NOT IN ({$excluded_types_in})
          AND post_status IN ({$statuses_in})
    ");
    if (is_array($post_rows)) {
        foreach ($post_rows as $row) {
            lx_media_cleaner_extract_tokens_and_ids_from_text($row->post_content, $used_ids, $token_map);
            lx_media_cleaner_extract_tokens_and_ids_from_text($row->post_excerpt, $used_ids, $token_map);
        }
    }

    // ── 3. Quét wp_postmeta (WooCommerce, ACF, Yoast SEO, WYSIWYG, Repeater, Gallery...) ─
    $ignored_postmeta_keys = [
        '_wp_attached_file',
        '_wp_attachment_metadata',
        '_wp_attachment_backup_sizes',
        '_wp_attachment_image_alt',
        '_edit_lock',
        '_edit_last',
        '_wp_old_slug',
        '_wp_trash_meta_status',
        '_wp_trash_meta_time',
    ];
    if (!$scan_elementor) {
        $ignored_postmeta_keys[] = '_elementor_data';
        $ignored_postmeta_keys[] = '_elementor_page_settings';
        $ignored_postmeta_keys[] = '_elementor_css';
    }
    $ignored_pm_in = "'" . implode("','", array_map('esc_sql', $ignored_postmeta_keys)) . "'";

    $explicit_id_meta_keys = [
        '_thumbnail_id'                  => true,
        '_product_image_gallery'         => true,
        '_yoast_wpseo_opengraph-image-id' => true,
        '_yoast_wpseo_twitter-image-id'  => true,
    ];

    $meta_keywords = ['image', 'img', 'photo', 'logo', 'banner', 'avatar', 'icon', 'attachment', 'file', 'gallery', 'media', 'thumb', 'picture', 'pic', 'background', 'bg', 'anh', 'hinh', 'tep', 'doc', 'pdf', 'slide'];
    $non_id_suffix_regex = '/_(width|height|size|count|order|limit|price|stock|weight|length|enabled|enable|toggle|show|hide|ratio|style|padding|margin|radius)$/i';

    $postmeta_rows = $wpdb->get_results("
        SELECT pm.meta_key, pm.meta_value
        FROM {$wpdb->postmeta} pm
        INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
        WHERE p.post_type NOT IN ({$excluded_types_in})
          AND p.post_status IN ({$statuses_in})
          AND pm.meta_value != ''
          AND pm.meta_key NOT IN ({$ignored_pm_in})
          AND pm.meta_key NOT LIKE '_oembed_%'
    ");

    if (is_array($postmeta_rows)) {
        foreach ($postmeta_rows as $pm) {
            $mkey = (string) $pm->meta_key;
            $mval = (string) $pm->meta_value;

            // Bỏ qua các dòng ACF tham chiếu key nội bộ (_field_name => field_xxx)
            if ($mkey !== '' && $mkey[0] === '_' && strpos($mval, 'field_') === 0) {
                continue;
            }

            $is_known_media_key = isset($explicit_id_meta_keys[$mkey])
                || isset($acf_ref_meta_keys[$mkey])
                || lx_media_cleaner_is_acf_media_key($mkey, $acf_info);

            if ($is_known_media_key) {
                lx_media_cleaner_extract_ids_from_value($mval, $used_ids);
            } elseif (ctype_digit(trim($mval)) && !preg_match($non_id_suffix_regex, $mkey)) {
                $lower_key = strtolower($mkey);
                foreach ($meta_keywords as $kw) {
                    if (strpos($lower_key, $kw) !== false) {
                        $id = (int) trim($mval);
                        if ($id > 0) {
                            $used_ids[$id] = true;
                        }
                        break;
                    }
                }
            }

            // Quét toàn bộ nội dung chữ / HTML / JSON / Serialize (bao gồm ACF WYSIWYG, textarea, _downloadable_files...)
            lx_media_cleaner_extract_tokens_and_ids_from_text($mval, $used_ids, $token_map);
        }
    }

    // ── 4. Quét wp_termmeta & wp_term_taxonomy (WooCommerce Danh mục, Brand, Variation Swatches, ACF Term) ─
    $termmeta_rows = $wpdb->get_results("SELECT meta_key, meta_value FROM {$wpdb->termmeta} WHERE meta_value != ''");
    if (is_array($termmeta_rows)) {
        foreach ($termmeta_rows as $tm) {
            $mkey = (string) $tm->meta_key;
            $mval = (string) $tm->meta_value;

            if ($mkey !== '' && $mkey[0] === '_' && strpos($mval, 'field_') === 0) {
                continue;
            }

            $is_term_media_key = in_array($mkey, ['thumbnail_id', 'product_attribute_image', 'swatch_image'], true)
                || lx_media_cleaner_is_acf_media_key($mkey, $acf_info);

            if ($is_term_media_key) {
                lx_media_cleaner_extract_ids_from_value($mval, $used_ids);
            } elseif (ctype_digit(trim($mval)) && !preg_match($non_id_suffix_regex, $mkey)) {
                $lower_key = strtolower($mkey);
                foreach ($meta_keywords as $kw) {
                    if (strpos($lower_key, $kw) !== false) {
                        $id = (int) trim($mval);
                        if ($id > 0) {
                            $used_ids[$id] = true;
                        }
                        break;
                    }
                }
            }

            lx_media_cleaner_extract_tokens_and_ids_from_text($mval, $used_ids, $token_map);
        }
    }

    $term_descs = $wpdb->get_col("SELECT description FROM {$wpdb->term_taxonomy} WHERE description != ''");
    if (is_array($term_descs)) {
        foreach ($term_descs as $desc) {
            lx_media_cleaner_extract_tokens_and_ids_from_text($desc, $used_ids, $token_map);
        }
    }

    // ── 5. Quét wp_commentmeta & wp_comments (Ảnh đánh giá sản phẩm WooCommerce: lx_review_images, lx_images) ─
    $commentmeta_rows = $wpdb->get_results("
        SELECT cm.meta_key, cm.meta_value
        FROM {$wpdb->commentmeta} cm
        INNER JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id
        WHERE c.comment_approved NOT IN ('trash', 'spam')
          AND cm.meta_value != ''
    ");
    if (is_array($commentmeta_rows)) {
        foreach ($commentmeta_rows as $cm) {
            $mkey = (string) $cm->meta_key;
            $mval = (string) $cm->meta_value;

            if ($mkey === 'lx_review_images' || lx_media_cleaner_is_acf_media_key($mkey, $acf_info)) {
                lx_media_cleaner_extract_ids_from_value($mval, $used_ids);
            }
            lx_media_cleaner_extract_tokens_and_ids_from_text($mval, $used_ids, $token_map);
        }
    }

    $comment_contents = $wpdb->get_col("SELECT comment_content FROM {$wpdb->comments} WHERE comment_approved NOT IN ('trash', 'spam') AND comment_content != ''");
    if (is_array($comment_contents)) {
        foreach ($comment_contents as $c_content) {
            lx_media_cleaner_extract_tokens_and_ids_from_text($c_content, $used_ids, $token_map);
        }
    }

    // ── 6. Quét wp_usermeta (Avatar tùy chỉnh, ACF User Profile) ──────────────────
    $usermeta_rows = $wpdb->get_results("
        SELECT meta_key, meta_value
        FROM {$wpdb->usermeta}
        WHERE meta_value != ''
          AND meta_key NOT IN ('session_tokens', 'wp_capabilities', 'wp_user-settings', 'wp_user-settings-time')
          AND meta_key NOT LIKE 'closedpostboxes_%'
          AND meta_key NOT LIKE 'metaboxhidden_%'
          AND meta_key NOT LIKE 'meta-box-order_%'
    ");
    if (is_array($usermeta_rows)) {
        foreach ($usermeta_rows as $um) {
            $mkey = (string) $um->meta_key;
            $mval = (string) $um->meta_value;

            if ($mkey !== '' && $mkey[0] === '_' && strpos($mval, 'field_') === 0) {
                continue;
            }

            if (lx_media_cleaner_is_acf_media_key($mkey, $acf_info) || stripos($mkey, 'avatar') !== false) {
                lx_media_cleaner_extract_ids_from_value($mval, $used_ids);
            }
            lx_media_cleaner_extract_tokens_and_ids_from_text($mval, $used_ids, $token_map);
        }
    }

    // ── 7. Quét wp_options (Site Icon, Custom Logo, Woo Placeholder, Theme Options ACF, Widgets, Yoast SEO) ─
    $site_icon = get_option('site_icon');
    if ($site_icon && is_numeric($site_icon)) {
        $used_ids[intval($site_icon)] = true;
    }
    $custom_logo = get_theme_mod('custom_logo');
    if ($custom_logo && is_numeric($custom_logo)) {
        $used_ids[intval($custom_logo)] = true;
    }
    $woo_placeholder = get_option('woocommerce_placeholder_image');
    if ($woo_placeholder && is_numeric($woo_placeholder)) {
        $used_ids[intval($woo_placeholder)] = true;
    }

    $option_rows = $wpdb->get_results("
        SELECT option_name, option_value
        FROM {$wpdb->options}
        WHERE option_value != ''
          AND option_name NOT LIKE '_transient_%'
          AND option_name NOT LIKE '_site_transient_%'
          AND option_name NOT LIKE 'lx_media_cleaner_%'
          AND option_name NOT IN ('cron', 'rewrite_rules')
    ");

    if (is_array($option_rows)) {
        foreach ($option_rows as $opt) {
            $oname = (string) $opt->option_name;
            $oval  = (string) $opt->option_value;

            // Bỏ qua dòng tham chiếu ACF nội bộ (_options_xxx => field_xxx)
            if (strpos($oname, '_options_') === 0 && strpos($oval, 'field_') === 0) {
                continue;
            }

            // ACF Options Page (options_{field_name})
            if (strpos($oname, 'options_') === 0) {
                $acf_opt_key = substr($oname, 8);
                if (lx_media_cleaner_is_acf_media_key($acf_opt_key, $acf_info)) {
                    lx_media_cleaner_extract_ids_from_value($oval, $used_ids);
                } elseif (ctype_digit(trim($oval)) && !preg_match($non_id_suffix_regex, $acf_opt_key)) {
                    $lower_key = strtolower($acf_opt_key);
                    foreach ($meta_keywords as $kw) {
                        if (strpos($lower_key, $kw) !== false) {
                            $id = (int) trim($oval);
                            if ($id > 0) {
                                $used_ids[$id] = true;
                            }
                            break;
                        }
                    }
                }
            }

            // Widgets Media Image / Gallery / Theme Mods / Yoast SEO Social
            if (strpos($oname, 'widget_') === 0 || strpos($oname, 'theme_mods_') === 0 || strpos($oname, 'wpseo') === 0) {
                $unserialized = @maybe_unserialize($oval);
                if (is_array($unserialized)) {
                    $extract_widget_ids = function ($arr) use (&$extract_widget_ids, &$used_ids) {
                        foreach ($arr as $k => $v) {
                            if (is_array($v)) {
                                $extract_widget_ids($v);
                            } elseif (in_array((string) $k, ['attachment_id', 'custom_logo', 'og_default_image_id', 'company_logo_id', 'person_logo_id'], true) && is_numeric($v) && (int) $v > 0) {
                                $used_ids[(int) $v] = true;
                            } elseif ((string) $k === 'ids' && (is_string($v) || is_array($v))) {
                                lx_media_cleaner_extract_ids_from_value($v, $used_ids);
                            }
                        }
                    };
                    $extract_widget_ids($unserialized);
                }
            }

            lx_media_cleaner_extract_tokens_and_ids_from_text($oval, $used_ids, $token_map);
        }
    }

    // Tổng hợp chuỗi token đã khử trùng lặp (nhỏ gọn, cực nhanh khi strpos)
    $used_strings = implode("\n", array_keys($token_map));

    $result = [
        'ids'     => $used_ids,
        'strings' => $used_strings,
        'stats'   => [
            'acf_groups'       => $acf_info['acf_groups_count'],
            'acf_media_fields' => $acf_info['acf_media_fields_count'],
            'used_ids'         => count($used_ids),
            'token_count'      => count($token_map),
        ],
    ];

    lx_media_cleaner_save_cache($result);

    return $result;
}

/**
 * Mã hóa từng phần của đường dẫn tương đối theo chuẩn URL (xử lý tên file có dấu cách / tiếng Việt).
 *
 * @param string $rel_path
 * @return string
 */
function lx_media_cleaner_url_encode_path($rel_path)
{
    $segments = explode('/', $rel_path);
    $encoded  = array_map('rawurlencode', $segments);
    return implode('/', $encoded);
}

/**
 * Kiểm tra một Attachment trong DB có đang được sử dụng hay không (hỗ trợ -scaled, -rotated, original_image, sizes, WebP/AVIF).
 *
 * @param int    $id
 * @param string $rel_file
 * @param mixed  $meta
 * @param array  $used_ids
 * @param string $used_strings
 * @return bool
 */
function lx_media_cleaner_is_attachment_used($id, $rel_file, $meta, &$used_ids, &$used_strings)
{
    if (isset($used_ids[$id])) {
        return true;
    }

    $rel_file_norm = wp_normalize_path((string) $rel_file);
    if ($rel_file_norm === '') {
        return true; // Attachment lỗi metadata, giữ an toàn không xóa
    }

    $dirname         = dirname($rel_file_norm);
    $basename        = basename($rel_file_norm);
    $filename_wo_ext = pathinfo($rel_file_norm, PATHINFO_FILENAME);

    $candidates   = [];
    $candidates[] = $rel_file_norm;

    // Đường dẫn gốc không gồm -scaled hoặc -rotated (WP 5.3+)
    $base_wo_scaled = preg_replace('/-(scaled|rotated)$/', '', $filename_wo_ext);
    $has_dir        = ($dirname !== '.' && $dirname !== '');
    $prefix_path    = $has_dir ? ($dirname . '/' . $base_wo_scaled) : $base_wo_scaled;

    if ($has_dir) {
        $candidates[] = $dirname . '/' . $base_wo_scaled . '.';
        $candidates[] = $dirname . '/' . $filename_wo_ext . '.';

        if (is_array($meta)) {
            if (!empty($meta['original_image'])) {
                $candidates[] = $dirname . '/' . $meta['original_image'];
            }
            if (!empty($meta['sizes']) && is_array($meta['sizes'])) {
                foreach ($meta['sizes'] as $size_info) {
                    if (!empty($size_info['file'])) {
                        $candidates[] = $dirname . '/' . $size_info['file'];
                    }
                }
            }
            if (!empty($meta['sources']) && is_array($meta['sources'])) {
                foreach ($meta['sources'] as $source_info) {
                    if (!empty($source_info['file'])) {
                        $candidates[] = $dirname . '/' . $source_info['file'];
                    }
                }
            }
        }
    } else {
        $candidates[] = $basename;
        if (strlen($base_wo_scaled) > 3) {
            $candidates[] = $base_wo_scaled . '.';
        }
        if (is_array($meta) && !empty($meta['sizes']) && is_array($meta['sizes'])) {
            foreach ($meta['sizes'] as $size_info) {
                if (!empty($size_info['file'])) {
                    $candidates[] = $size_info['file'];
                }
            }
        }
    }

    foreach ($candidates as $needle) {
        if ($needle === '') {
            continue;
        }
        if (strpos($used_strings, $needle) !== false) {
            return true;
        }
        $encoded = lx_media_cleaner_url_encode_path($needle);
        if ($encoded !== $needle && strpos($used_strings, $encoded) !== false) {
            return true;
        }
    }

    // Khớp chính xác biến thể thumbnail/edited (-300x200.jpg, -scaled.jpg, -e17000000.jpg) mà không dính nhầm file khác (vd: other-2.jpg)
    if ($has_dir || strlen($base_wo_scaled) > 3) {
        $boundary = $has_dir ? '(?:^|[^a-zA-Z0-9_.\-/])' : '(?:^|[^a-zA-Z0-9_-])';
        $regex_variants = [$prefix_path];
        $encoded_prefix = lx_media_cleaner_url_encode_path($prefix_path);
        if ($encoded_prefix !== $prefix_path) {
            $regex_variants[] = $encoded_prefix;
        }
        foreach ($regex_variants as $rv) {
            $thumb_regex = '~' . $boundary . preg_quote($rv, '~') . '(?:-\d+x\d+|-(?:scaled|rotated|e\d+)(?:-\d+x\d+)?)\.[a-z0-9]{2,5}~i';
            if (preg_match($thumb_regex, $used_strings)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Tính tổng dung lượng thực tế có thể giải phóng của một Attachment (file chính + sizes + original_image + webp/avif).
 *
 * @param string $main_file
 * @param mixed  $meta
 * @param mixed  $backup_sizes
 * @return int
 */
function lx_media_cleaner_calculate_attachment_bytes($main_file, $meta, $backup_sizes = null)
{
    if (empty($main_file)) {
        return 0;
    }

    $paths = [];
    $norm_main = wp_normalize_path($main_file);
    $paths[$norm_main] = true;

    $dir = dirname($norm_main);
    if (is_array($meta)) {
        if (!empty($meta['original_image'])) {
            $paths[wp_normalize_path($dir . '/' . $meta['original_image'])] = true;
        }
        if (!empty($meta['sizes']) && is_array($meta['sizes'])) {
            foreach ($meta['sizes'] as $size) {
                if (!empty($size['file'])) {
                    $paths[wp_normalize_path($dir . '/' . $size['file'])] = true;
                }
            }
        }
        if (!empty($meta['sources']) && is_array($meta['sources'])) {
            foreach ($meta['sources'] as $src) {
                if (!empty($src['file'])) {
                    $paths[wp_normalize_path($dir . '/' . $src['file'])] = true;
                }
            }
        }
    }

    if (is_array($backup_sizes)) {
        foreach ($backup_sizes as $bsize) {
            if (!empty($bsize['file'])) {
                $paths[wp_normalize_path($dir . '/' . $bsize['file'])] = true;
            }
        }
    }

    $total = 0;
    foreach (array_keys($paths) as $p) {
        if (file_exists($p) && is_file($p)) {
            $total += (int) filesize($p);
        }
        // Kiểm tra thêm bản copy .webp / .avif (EWWW / LiteSpeed)
        foreach ([$p . '.webp', $p . '.avif'] as $opt_p) {
            if (file_exists($opt_p) && is_file($opt_p)) {
                $total += (int) filesize($opt_p);
            }
        }
    }

    return $total;
}

/**
 * Ajax start scan initialization.
 */
function lx_media_cleaner_start_scan_handler()
{
    check_ajax_referer('lx_media_cleaner_scan_nonce', 'security');

    if (!current_user_can('manage_options')) {
        wp_send_json_error(__('Quyền truy cập bị từ chối.', 'lx-landing'));
    }

    global $wpdb;

    $protect_trash  = isset($_POST['protect_trash']) ? (intval($_POST['protect_trash']) === 1) : true;
    $scan_elementor = isset($_POST['scan_elementor']) ? (intval($_POST['scan_elementor']) === 1) : lx_media_cleaner_is_elementor_active();

    $refs  = lx_media_cleaner_gather_used_references([
        'protect_trash'  => $protect_trash,
        'scan_elementor' => $scan_elementor,
    ]);
    $total = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment'");

    wp_send_json_success([
        'total'      => intval($total),
        'batch_size' => 100,
        'stats'      => $refs['stats'],
    ]);
}
add_action('wp_ajax_lx_media_cleaner_start_scan', 'lx_media_cleaner_start_scan_handler');

/**
 * Ajax batch scan attachments.
 */
function lx_media_cleaner_scan_attachments_batch_handler()
{
    check_ajax_referer('lx_media_cleaner_scan_nonce', 'security');

    if (!current_user_can('manage_options')) {
        wp_send_json_error(__('Quyền truy cập bị từ chối.', 'lx-landing'));
    }

    global $wpdb;

    $offset = isset($_POST['offset']) ? intval($_POST['offset']) : 0;
    $limit  = 100;

    $cache = lx_media_cleaner_load_cache();
    if ($cache === false) {
        $cache = lx_media_cleaner_gather_used_references();
    }

    $used_ids     = $cache['ids'];
    $used_strings = $cache['strings'];

    $attachments = $wpdb->get_results($wpdb->prepare(
        "SELECT ID, post_title, post_date, post_mime_type FROM {$wpdb->posts} WHERE post_type = 'attachment' ORDER BY ID DESC LIMIT %d, %d",
        $offset,
        $limit
    ));

    // Nạp sẵn meta cho cả batch trong 1 query thay vì N*3 queries
    $batch_ids = [];
    if (is_array($attachments)) {
        foreach ($attachments as $att) {
            $batch_ids[] = intval($att->ID);
        }
    }

    $meta_map = [];
    if (!empty($batch_ids)) {
        $ids_in    = implode(',', $batch_ids);
        $meta_rows = $wpdb->get_results("
            SELECT post_id, meta_key, meta_value
            FROM {$wpdb->postmeta}
            WHERE post_id IN ({$ids_in})
              AND meta_key IN ('_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes')
        ");
        if (is_array($meta_rows)) {
            foreach ($meta_rows as $mr) {
                $pid = intval($mr->post_id);
                if (!isset($meta_map[$pid])) {
                    $meta_map[$pid] = [];
                }
                $meta_map[$pid][$mr->meta_key] = maybe_unserialize($mr->meta_value);
            }
        }
    }

    $uploads_dir = wp_get_upload_dir();
    $basedir     = wp_normalize_path($uploads_dir['basedir']);
    $unused      = [];

    if (is_array($attachments)) {
        foreach ($attachments as $att) {
            $id           = intval($att->ID);
            $att_meta     = isset($meta_map[$id]) ? $meta_map[$id] : [];
            $rel_file     = isset($att_meta['_wp_attached_file']) ? (string) $att_meta['_wp_attached_file'] : '';
            $wp_meta      = isset($att_meta['_wp_attachment_metadata']) ? $att_meta['_wp_attachment_metadata'] : [];
            $backup_sizes = isset($att_meta['_wp_attachment_backup_sizes']) ? $att_meta['_wp_attachment_backup_sizes'] : null;

            if ($rel_file === '') {
                continue;
            }

            if (lx_media_cleaner_is_attachment_used($id, $rel_file, $wp_meta, $used_ids, $used_strings)) {
                continue;
            }

            $main_file     = $basedir . '/' . ltrim(wp_normalize_path($rel_file), '/');
            $size_bytes    = lx_media_cleaner_calculate_attachment_bytes($main_file, $wp_meta, $backup_sizes);
            $size_readable = $size_bytes > 0 ? size_format($size_bytes) : '0 KB';
            $is_image      = strpos((string) $att->post_mime_type, 'image/') === 0;

            $unused[] = [
                'id'         => $id,
                'title'      => $att->post_title,
                'filename'   => basename(wp_normalize_path($rel_file)),
                'rel_file'   => wp_normalize_path($rel_file),
                'url'        => wp_get_attachment_url($id),
                'is_image'   => $is_image,
                'date'       => date('Y-m-d', strtotime($att->post_date)),
                'size'       => $size_readable,
                'size_bytes' => $size_bytes,
            ];
        }
    }

    wp_send_json_success([
        'unused' => $unused,
    ]);
}
add_action('wp_ajax_lx_media_cleaner_scan_attachments_batch', 'lx_media_cleaner_scan_attachments_batch_handler');

/**
 * Helper to recursively list files in a folder.
 */
function lx_media_cleaner_get_files_recursively($dir)
{
    $files = [];
    if (!is_dir($dir)) {
        return $files;
    }

    try {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $fileinfo) {
            if ($fileinfo->isFile()) {
                $files[] = wp_normalize_path($fileinfo->getRealPath());
            }
        }
    } catch (Exception $e) {
        // Bỏ qua lỗi quyền truy cập thư mục nếu có
    }

    return $files;
}

/**
 * Ajax scan orphans on disk.
 */
function lx_media_cleaner_scan_orphans_handler()
{
    check_ajax_referer('lx_media_cleaner_scan_nonce', 'security');

    if (!current_user_can('manage_options')) {
        wp_send_json_error(__('Quyền truy cập bị từ chối.', 'lx-landing'));
    }

    global $wpdb;

    $uploads_dir = wp_get_upload_dir();
    $basedir     = rtrim(wp_normalize_path($uploads_dir['basedir']), '/');
    $is_windows  = (strncasecmp(PHP_OS, 'WIN', 3) === 0);

    // Lấy dữ liệu tham chiếu chuỗi từ cache để bảo vệ file không có trong Media Library nhưng đang nhúng URL trong bài viết/ACF
    $cache = lx_media_cleaner_load_cache();
    if ($cache === false) {
        $cache = lx_media_cleaner_gather_used_references();
    }
    $used_strings = $cache['strings'];

    // Truy vấn 1 lần toàn bộ metadata của attachments (thay thế 2N+1 queries)
    $db_files       = [];
    $db_files_lower = [];

    $register_db_file = function ($abs_path) use (&$db_files, &$db_files_lower, $is_windows) {
        $norm = wp_normalize_path($abs_path);
        $db_files[$norm] = true;
        if ($is_windows) {
            $db_files_lower[strtolower($norm)] = true;
        }
    };

    $meta_rows = $wpdb->get_results("
        SELECT pm.post_id, pm.meta_key, pm.meta_value
        FROM {$wpdb->postmeta} pm
        INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
        WHERE p.post_type = 'attachment'
          AND pm.meta_key IN ('_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes')
    ");

    $att_data = [];
    if (is_array($meta_rows)) {
        foreach ($meta_rows as $mr) {
            $pid = intval($mr->post_id);
            if (!isset($att_data[$pid])) {
                $att_data[$pid] = [];
            }
            $att_data[$pid][$mr->meta_key] = maybe_unserialize($mr->meta_value);
        }
    }

    foreach ($att_data as $pid => $data) {
        $rel_file = isset($data['_wp_attached_file']) ? ltrim(wp_normalize_path((string) $data['_wp_attached_file']), '/') : '';
        if ($rel_file === '') {
            continue;
        }

        $main_file = $basedir . '/' . $rel_file;
        $register_db_file($main_file);
        $base_dir = dirname($main_file);

        $meta = isset($data['_wp_attachment_metadata']) ? $data['_wp_attachment_metadata'] : null;
        if (is_array($meta)) {
            if (!empty($meta['file'])) {
                $register_db_file($basedir . '/' . ltrim(wp_normalize_path((string) $meta['file']), '/'));
            }
            // Bảo vệ ảnh gốc của ảnh -scaled / -rotated (WordPress 5.3+)
            if (!empty($meta['original_image'])) {
                $register_db_file($base_dir . '/' . $meta['original_image']);
            }
            if (!empty($meta['sizes']) && is_array($meta['sizes'])) {
                foreach ($meta['sizes'] as $size) {
                    if (!empty($size['file'])) {
                        $register_db_file($base_dir . '/' . $size['file']);
                    }
                }
            }
            if (!empty($meta['sources']) && is_array($meta['sources'])) {
                foreach ($meta['sources'] as $source) {
                    if (!empty($source['file'])) {
                        $register_db_file($base_dir . '/' . $source['file']);
                    }
                }
            }
        }

        // Bảo vệ ảnh backup khi chỉnh sửa (crop/rotate) trong WP Media Editor
        $backup_sizes = isset($data['_wp_attachment_backup_sizes']) ? $data['_wp_attachment_backup_sizes'] : null;
        if (is_array($backup_sizes)) {
            foreach ($backup_sizes as $bsize) {
                if (!empty($bsize['file'])) {
                    $register_db_file($base_dir . '/' . $bsize['file']);
                }
            }
        }
    }

    $is_in_db_files = function ($path) use (&$db_files, &$db_files_lower, $is_windows) {
        if (isset($db_files[$path])) {
            return true;
        }
        if ($is_windows && isset($db_files_lower[strtolower($path)])) {
            return true;
        }
        return false;
    };

    $clean_webp = isset($_POST['clean_webp']) && intval($_POST['clean_webp']) === 1;

    $disk_files           = lx_media_cleaner_get_files_recursively($basedir);
    $orphans              = [];
    $protected_in_content = 0;
    $webp_count           = 0;
    $ignored_basenames    = ['.htaccess', 'index.php', 'web.config', '.DS_Store', 'Thumbs.db'];

    foreach ($disk_files as $file) {
        $basename = basename($file);
        if (in_array($basename, $ignored_basenames, true) || strpos($basename, '.') === 0) {
            continue;
        }

        $normalized = wp_normalize_path($file);
        $rel_path   = ltrim(substr($normalized, strlen($basedir)), '/');
        $ext        = strtolower(pathinfo($normalized, PATHINFO_EXTENSION));

        // Chỉ quét file ở gốc uploads hoặc bên trong thư mục năm 4 chữ số (vd: 2026/10/...), hoặc webp-express khi dọn WebP
        $is_allowed = (strpos($rel_path, '/') === false)
            || (preg_match('/^[0-9]{4}\//', $rel_path) === 1)
            || ($clean_webp && $ext === 'webp' && strpos($rel_path, 'webp-express/') === 0);
        if (!$is_allowed) {
            continue;
        }

        if ($is_in_db_files($normalized)) {
            continue;
        }

        // Kiểm tra bản tối ưu hóa .webp / .avif của file đã đăng ký trong DB (EWWW, LiteSpeed, Imagify...)
        $is_optimized_copy = false;
        if (($ext === 'webp' && !$clean_webp) || $ext === 'avif') {
            $stripped_path = substr($normalized, 0, - (strlen($ext) + 1));
            if ($is_in_db_files($stripped_path)) {
                $is_optimized_copy = true;
            } else {
                $possible_extensions = ['.jpg', '.jpeg', '.png', '.gif', '.JPG', '.JPEG', '.PNG', '.GIF'];
                foreach ($possible_extensions as $p_ext) {
                    if ($is_in_db_files($stripped_path . $p_ext)) {
                        $is_optimized_copy = true;
                        break;
                    }
                }
            }
        }

        if ($is_optimized_copy) {
            continue;
        }

        // Bảo vệ nếu file trên disk (chưa có attachment DB) vẫn đang được nhúng URL trực tiếp trong nội dung/ACF/Options
        $encoded_rel = lx_media_cleaner_url_encode_path($rel_path);
        if (strpos($used_strings, $rel_path) !== false || ($encoded_rel !== $rel_path && strpos($used_strings, $encoded_rel) !== false)) {
            $protected_in_content++;
            continue;
        }

        $size_bytes = file_exists($normalized) ? (int) filesize($normalized) : 0;
        $is_webp    = ($ext === 'webp');
        if ($is_webp) {
            $webp_count++;
        }

        $orphans[] = [
            'path'       => $normalized,
            'rel_path'   => $rel_path,
            'url'        => rtrim($uploads_dir['baseurl'], '/') . '/' . $rel_path,
            'size'       => size_format($size_bytes),
            'size_bytes' => $size_bytes,
            'is_webp'    => $is_webp,
        ];
    }

    wp_send_json_success([
        'orphans'              => $orphans,
        'protected_in_content' => $protected_in_content,
        'webp_count'           => $webp_count,
    ]);
}
add_action('wp_ajax_lx_media_cleaner_scan_orphans', 'lx_media_cleaner_scan_orphans_handler');

/**
 * Ajax delete unused attachments in batch.
 */
function lx_media_cleaner_delete_unused_batch_handler()
{
    check_ajax_referer('lx_media_cleaner_delete_nonce', 'security');

    if (!current_user_can('manage_options')) {
        wp_send_json_error(__('Quyền truy cập bị từ chối.', 'lx-landing'));
    }

    $ids = isset($_POST['ids']) && is_array($_POST['ids']) ? array_map('intval', $_POST['ids']) : [];
    if (empty($ids)) {
        wp_send_json_error(__('Không có ID để xóa.', 'lx-landing'));
    }

    $deleted_ids = [];
    $failed_ids  = [];

    foreach ($ids as $id) {
        if ($id <= 0 || get_post_type($id) !== 'attachment') {
            $failed_ids[] = $id;
            continue;
        }

        // Ghi nhận danh sách file vật lý trước khi xóa để dọn luôn bản .webp/.avif sót lại
        $companion_candidates = [];
        $main_file            = get_attached_file($id);
        $meta                 = wp_get_attachment_metadata($id);

        if (!empty($main_file)) {
            $norm_main = wp_normalize_path($main_file);
            $dir       = dirname($norm_main);
            $companion_candidates[] = $norm_main;
            if (is_array($meta)) {
                if (!empty($meta['original_image'])) {
                    $companion_candidates[] = wp_normalize_path($dir . '/' . $meta['original_image']);
                }
                if (!empty($meta['sizes']) && is_array($meta['sizes'])) {
                    foreach ($meta['sizes'] as $size) {
                        if (!empty($size['file'])) {
                            $companion_candidates[] = wp_normalize_path($dir . '/' . $size['file']);
                        }
                    }
                }
            }
        }

        $deleted = wp_delete_attachment($id, true);
        if ($deleted) {
            $deleted_ids[] = $id;
            foreach ($companion_candidates as $cf) {
                foreach ([$cf . '.webp', $cf . '.avif'] as $opt_cf) {
                    if (file_exists($opt_cf) && is_file($opt_cf)) {
                        @unlink($opt_cf);
                    }
                }
            }
        } else {
            $failed_ids[] = $id;
        }
    }

    wp_send_json_success([
        'deleted_ids' => $deleted_ids,
        'failed_ids'  => $failed_ids,
    ]);
}
add_action('wp_ajax_lx_media_cleaner_delete_unused_batch', 'lx_media_cleaner_delete_unused_batch_handler');

/**
 * Ajax delete orphan files in batch.
 */
function lx_media_cleaner_delete_orphans_batch_handler()
{
    check_ajax_referer('lx_media_cleaner_delete_nonce', 'security');

    if (!current_user_can('manage_options')) {
        wp_send_json_error(__('Quyền truy cập bị từ chối.', 'lx-landing'));
    }

    $paths = isset($_POST['paths']) && is_array($_POST['paths']) ? $_POST['paths'] : [];
    if (empty($paths)) {
        wp_send_json_error(__('Không có đường dẫn tệp tin để xóa.', 'lx-landing'));
    }

    $uploads_dir   = wp_get_upload_dir();
    $basedir       = rtrim(wp_normalize_path($uploads_dir['basedir']), '/');
    $real_basedir  = realpath($basedir);
    $basedir_check = $real_basedir !== false ? rtrim(wp_normalize_path($real_basedir), '/') . '/' : $basedir . '/';

    $ignored_basenames = ['.htaccess', 'index.php', 'web.config', '.DS_Store', 'Thumbs.db'];
    $deleted_paths     = [];
    $failed_paths      = [];

    foreach ($paths as $file_path) {
        $raw_norm  = wp_normalize_path(wp_unslash((string) $file_path));
        $real_file = realpath($raw_norm);
        if ($real_file === false || !is_file($real_file)) {
            $failed_paths[] = $raw_norm;
            continue;
        }

        $real_norm = wp_normalize_path($real_file);
        $basename  = basename($real_norm);

        // Chống path traversal tuyệt đối & bảo vệ file hệ thống
        if (strpos($real_norm, $basedir_check) !== 0) {
            $failed_paths[] = $raw_norm;
            continue;
        }
        if (in_array($basename, $ignored_basenames, true) || strpos($basename, '.') === 0) {
            $failed_paths[] = $raw_norm;
            continue;
        }

        $rel_path   = ltrim(substr($real_norm, strlen($basedir_check)), '/');
        $is_allowed = (strpos($rel_path, '/') === false) || (preg_match('/^[0-9]{4}\//', $rel_path) === 1);
        if (!$is_allowed) {
            $failed_paths[] = $raw_norm;
            continue;
        }

        if (@unlink($real_norm)) {
            $deleted_paths[] = $raw_norm;
        } else {
            $failed_paths[] = $raw_norm;
        }
    }

    wp_send_json_success([
        'deleted_paths' => $deleted_paths,
        'failed_paths'  => $failed_paths,
    ]);
}
add_action('wp_ajax_lx_media_cleaner_delete_orphans_batch', 'lx_media_cleaner_delete_orphans_batch_handler');
