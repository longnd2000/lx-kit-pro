<?php

/**
 * Security Scanner (Wordfence Scan replica for Theme)
 *
 * Quét bảo mật toàn diện cho WordPress: Toàn vẹn WordPress Core,
 * Phát hiện mã độc & webshell, Tệp tin nhạy cảm công khai,
 * Lỗ hổng phiên bản, Mật khẩu & Tài khoản, Cấu hình CSDL & Máy chủ.
 *
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Menu "Quét bảo mật" được gộp vào tab của LX Cerber (admin.php?page=lx-cerber&tab=scan).
 * Nếu website chỉ kích hoạt lẻ module security_scanner (không có LX Cerber), tự mở submenu riêng dưới LX Kit Pro.
 */
add_action('admin_menu', 'lx_security_scan_register_standalone_menu', 50);
function lx_security_scan_register_standalone_menu()
{
    if (class_exists('LX_Kit_Cerber')) {
        return;
    }
    add_submenu_page(
        'lx-kit-pro',
        __('Quét bảo mật & Mã độc', 'lx-landing'),
        __('Quét bảo mật', 'lx-landing'),
        'manage_options',
        'lx-security-scan',
        'lx_security_scan_admin_page_render'
    );
}

/**
 * Nạp script & style cho trang quản trị quét bảo mật
 */
function lx_security_scan_enqueue_assets($hook)
{
    $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    $tab  = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
    if ($page !== 'lx-security-scan' && !($page === 'lx-cerber' && $tab === 'scan') && substr((string) $hook, -22) !== '_page_lx-security-scan') {
        return;
    }
    wp_enqueue_script('jquery');
}
add_action('admin_enqueue_scripts', 'lx_security_scan_enqueue_assets');

/**
 * Helper: Lấy danh sách kết quả quét đã lưu
 */
function lx_security_scan_get_stored_data()
{
    $results = get_option('lx_security_scan_results', []);
    if (!is_array($results)) {
        $results = [];
    }

    $cleaned = [];
    $stored_plugin_updates = [];
    $needs_update = false;
    foreach ($results as $item) {
        $loc = isset($item['location']) ? $item['location'] : '';
        $item_id = isset($item['id']) ? $item['id'] : '';
        // Loại bỏ cảnh báo nhận nhầm chính tệp scanner
        if (strpos($loc, 'security-scan.php') !== false || strpos($loc, 'security-scan-filesystem.php') !== false) {
            $needs_update = true;
            continue;
        }
        // Loại bỏ cảnh báo nhận nhầm dummy index.php vô hại trong uploads
        if ((strpos($loc, 'cfdb7_uploads') !== false || strpos($loc, 'wpforms') !== false) && basename($loc) === 'index.php') {
            $full_loc = ABSPATH . $loc;
            if (file_exists($full_loc) && filesize($full_loc) < 150) {
                $needs_update = true;
                continue;
            }
        }
        if ($item_id === 'user_default_admin_exists') {
            $needs_update = true;
            continue;
        }
        if (strpos($item_id, 'vuln_plugin_') === 0) {
            $stored_plugin_updates[] = !empty($loc) ? $loc : ($item['title'] ?? '');
            $needs_update = true;
            continue;
        }
        if ($item_id === 'db_file_edit_enabled') {
            if (defined('DISALLOW_FILE_EDIT') && DISALLOW_FILE_EDIT) {
                $needs_update = true;
                continue;
            }
            $sec_url = admin_url('admin.php?page=lx-cerber&tab=hardening');
            if (($item['action_url'] ?? '') !== $sec_url) {
                $item['location']     = 'LX Kit Pro -> LX Cerber -> Bảo mật website (Chế độ Read-Only)';
                $item['solution']     = __('Vào LX Kit Pro -> LX Cerber -> Bảo mật website và kích hoạt tùy chọn "Chế độ Read-Only (Lock Files & Plugins)".', 'lx-landing');
                $item['action_url']   = $sec_url;
                $item['action_label'] = __('Mở Cài đặt Bảo mật', 'lx-landing');
                $needs_update         = true;
            }
        }
        $cleaned[] = $item;
    }

    if (!empty($stored_plugin_updates)) {
        $plugin_count = count($stored_plugin_updates);
        $cleaned[] = [
            'id'        => 'vuln_plugins_outdated',
            'severity'  => 'warning',
            'category'  => 'Plugin',
            'title'     => sprintf(__('Có %d plugin cần cập nhật phiên bản', 'lx-landing'), $plugin_count),
            'location'  => sprintf(__('%d plugin có bản cập nhật mới', 'lx-landing'), $plugin_count),
            'desc'      => __('Một số plugin đang chạy phiên bản cũ. Việc cập nhật giúp vá lỗ hổng bảo mật và giảm nguy cơ bị tấn công qua các lỗ hổng công khai.', 'lx-landing'),
            'solution'  => __('Kiểm tra danh sách bên dưới và cập nhật plugin tại Plugins hoặc Bảng tin -> Cập nhật.', 'lx-landing'),
            'file_list' => $stored_plugin_updates,
        ];
    }

    if ($needs_update) {
        update_option('lx_security_scan_results', $cleaned);
        $results = $cleaned;
    }

    $last_time = get_option('lx_security_scan_last_time', 0);
    $ignored   = get_option('lx_security_scan_ignored', []);
    if (!is_array($ignored)) {
        $ignored = [];
    }

    return [
        'results'   => $results,
        'last_time' => $last_time,
        'ignored'   => $ignored,
    ];
}

function lx_security_scan_get_stage_keys()
{
    return [
        'spamvertising',
        'spam_ip',
        'blocklist',
        'server',
        'core',
        'filesystem',
        'malware',
        'content',
        'public_files',
        'passwords',
        'vulnerabilities',
        'database',
    ];
}

function lx_security_scan_guess_issue_stage($item)
{
    if (!empty($item['scan_stage'])) {
        return $item['scan_stage'];
    }

    $id = isset($item['id']) ? $item['id'] : '';
    $category = isset($item['category']) ? $item['category'] : '';

    if (strpos($id, 'spamvertising_') === 0 || $category === 'Spamvertising') {
        return 'spamvertising';
    }
    if (strpos($id, 'spam_ip_') === 0 || $category === 'Spam Check') {
        return 'spam_ip';
    }
    if (strpos($id, 'blocklist_') === 0 || $category === 'Blocklist') {
        return 'blocklist';
    }
    if (strpos($id, 'server_') === 0 || in_array($category, ['Máy chủ', 'PHP'], true)) {
        return 'server';
    }
    if (strpos($id, 'core_') === 0 || $category === 'WordPress Core') {
        return 'core';
    }
    if (strpos($id, 'fs_') === 0 || in_array($category, ['Thư mục lạ', 'File lạ Root', 'File lạ Core', 'File lạ wp-content', 'File lạ Themes', 'File lạ Plugins', 'Thư mục lạ Plugins', 'File lạ Uploads', 'Lộ lọt mã nguồn', 'WP Drop-in', 'MU-Plugin', 'Giao diện thừa', 'Cấu hình máy chủ', 'Giám sát Baseline', 'Biến động Baseline', 'File mới (Baseline)', 'File sửa đổi (Baseline)'], true)) {
        return 'filesystem';
    }
    if (strpos($id, 'malware_') === 0 || strpos($category, 'Mã độc') !== false) {
        return 'malware';
    }
    if (strpos($id, 'content_') === 0 || $category === 'Nội dung') {
        return 'content';
    }
    if (strpos($id, 'public_file_') === 0 || strpos($id, 'public_files_') === 0 || $category === 'Lộ lọt tệp tin') {
        return 'public_files';
    }
    if (strpos($id, 'user_') === 0 || $category === 'Tài khoản') {
        return 'passwords';
    }
    if (strpos($id, 'vuln_') === 0 || in_array($category, ['Cập nhật', 'Plugin', 'Giao diện'], true)) {
        return 'vulnerabilities';
    }
    if (strpos($id, 'db_') === 0 || in_array($category, ['CSDL', 'Cấu hình'], true)) {
        return 'database';
    }

    return '';
}

function lx_security_scan_get_stage_issue_counts($results, $ignored = [])
{
    $counts = array_fill_keys(lx_security_scan_get_stage_keys(), 0);
    foreach ($results as $item) {
        $item_id = isset($item['id']) ? $item['id'] : '';
        if ($item_id && in_array($item_id, $ignored, true)) {
            continue;
        }
        $stage = lx_security_scan_guess_issue_stage($item);
        if ($stage && isset($counts[$stage])) {
            $counts[$stage]++;
        }
    }
    return $counts;
}

/**
 * Render trang giao diện Quét Bảo Mật
 */
function lx_security_scan_admin_page_render()
{
    $data = lx_security_scan_get_stored_data();
    $results = $data['results'];
    $last_time = $data['last_time'];
    $ignored = $data['ignored'];
    $stage_issue_counts = lx_security_scan_get_stage_issue_counts($results, $ignored);

    $last_time_text = $last_time ? date_i18n('d/m/Y H:i:s', $last_time) : __('Chưa từng quét', 'lx-landing');
    $baseline_data  = function_exists('lx_security_scan_get_baseline') ? lx_security_scan_get_baseline() : null;
    $baseline_text  = ($baseline_data && !empty($baseline_data['created_at']))
        ? date_i18n('d/m/Y H:i', (int) $baseline_data['created_at']) . ' (' . count($baseline_data['files']) . ' ' . __('tệp', 'lx-landing') . ')'
        : __('Chưa thiết lập', 'lx-landing');

    // Phân loại đếm số lượng
    $total_issues = 0;
    $count_critical = 0;
    $count_warning = 0;
    $count_notice = 0;
    $count_ignored = 0;

    foreach ($results as $item) {
        $item_id = isset($item['id']) ? $item['id'] : '';
        if (in_array($item_id, $ignored)) {
            $count_ignored++;
            continue;
        }
        $total_issues++;
        $severity = isset($item['severity']) ? $item['severity'] : 'warning';
        if ($severity === 'critical') {
            $count_critical++;
        } elseif ($severity === 'warning') {
            $count_warning++;
        } else {
            $count_notice++;
        }
    }
?>
    <style>
        /* Security Scanner Admin UI - High Contrast Clean Theme */
        .lx_scan_wrap {
            max-width: 1100px;
            margin: 20px 20px 24px 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
            color: #1e293b;
            box-sizing: border-box;
        }

        .lx_scan_wrap * {
            box-sizing: border-box;
        }

        /* Header Card */
        .lx_scan_header {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 26px 30px;
            margin-bottom: 20px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
            position: relative;
            overflow: hidden;
        }

        .lx_scan_badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 12px;
            border-radius: 999px;
            background: #eff6ff;
            color: #2563eb;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 12px;
            border: 1px solid #bfdbfe;
        }

        .lx_scan_title {
            font-size: 24px;
            font-weight: 700;
            color: #0f172a;
            margin: 0 0 8px 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .lx_scan_title .dashicons {
            color: #2563eb;
            font-size: 26px;
            width: 26px;
            height: 26px;
        }

        .lx_scan_desc {
            font-size: 14px;
            color: #475569;
            margin: 0 0 20px 0;
            line-height: 1.6;
            max-width: 820px;
        }

        /* Top Bar Controls */
        .lx_scan_controls {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding-top: 18px;
            border-top: 1px solid #f1f5f9;
        }

        .lx_scan_actions {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .lx_scan_meta_info {
            display: flex;
            align-items: center;
            gap: 20px;
            font-size: 13px;
            color: #64748b;
        }

        .lx_scan_meta_item {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .lx_scan_meta_item strong {
            color: #0f172a;
            font-weight: 700;
        }

        /* Buttons */
        .lx_scan_btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 9px 18px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            border: 1px solid transparent;
            transition: all 0.2s ease;
            text-decoration: none;
            line-height: 1;
        }

        .lx_scan_btn_primary {
            background: #2563eb;
            color: #ffffff;
            border-color: #1d4ed8;
            box-shadow: 0 1px 2px rgba(37, 99, 235, 0.2);
        }

        .lx_scan_btn_primary:hover {
            background: #1d4ed8;
            color: #ffffff;
        }

        .lx_scan_btn_danger {
            background: #dc2626;
            color: #ffffff;
            border-color: #b91c1c;
        }

        .lx_scan_btn_danger:hover {
            background: #b91c1c;
            color: #ffffff;
        }

        .lx_scan_btn_secondary {
            background: #ffffff;
            color: #334155;
            border-color: #cbd5e1;
        }

        .lx_scan_btn_secondary:hover {
            background: #f8fafc;
            color: #0f172a;
            border-color: #94a3b8;
        }

        .lx_scan_btn:disabled {
            opacity: 0.55;
            cursor: not-allowed;
            pointer-events: none;
        }

        /* Select scan mode */
        .lx_scan_mode_select {
            background: #ffffff;
            color: #1e293b;
            border: 1px solid #cbd5e1;
            padding: 8px 14px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            outline: none;
            transition: border-color 0.2s ease;
        }

        .lx_scan_mode_select:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.2);
        }

        /* Overall Progress Container */
        .lx_scan_progress_wrap {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 20px 24px;
            margin-bottom: 20px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
            display: none;
        }

        .lx_scan_progress_bar_bg {
            height: 10px;
            background: #f1f5f9;
            border-radius: 6px;
            overflow: hidden;
            margin-bottom: 12px;
            position: relative;
        }

        .lx_scan_progress_bar_fill {
            height: 100%;
            width: 0%;
            background: linear-gradient(90deg, #2563eb 0%, #10b981 100%);
            border-radius: 6px;
            transition: width 0.3s ease;
        }

        .lx_scan_progress_text_row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 13px;
            color: #64748b;
        }

        .lx_scan_progress_status {
            color: #0f172a;
            font-weight: 600;
        }

        /* Wordfence Exact 11 Stages Horizontal Stepper */
        .lx_scan_stepper_wrap {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 22px 16px 18px 16px;
            margin-bottom: 20px;
            overflow-x: auto;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }

        .lx_scan_stepper_track {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            position: relative;
            min-width: 1060px;
        }

        .lx_scan_stepper_line {
            position: absolute;
            top: 15px;
            left: 30px;
            right: 30px;
            height: 2px;
            background: #e2e8f0;
            z-index: 1;
        }

        .lx_scan_step_item {
            position: relative;
            z-index: 2;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            flex: 1;
            padding: 0 4px;
        }

        .lx_scan_step_icon {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: #f8fafc;
            border: 2px solid #cbd5e1;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 8px;
            transition: all 0.3s ease;
            font-size: 14px;
            color: #64748b;
        }

        .lx_scan_step_item.active .lx_scan_step_icon {
            border-color: #2563eb;
            background: #2563eb;
            color: #ffffff;
            box-shadow: 0 0 12px rgba(37, 99, 235, 0.45);
            animation: lx_pulse 1.5s infinite;
        }

        .lx_scan_step_item.passed .lx_scan_step_icon {
            border-color: #10b981;
            background: #10b981;
            color: #ffffff;
        }

        .lx_scan_step_item.has_issues .lx_scan_step_icon {
            border-color: #ef4444;
            background: #ef4444;
            color: #ffffff;
        }

        .lx_scan_step_label {
            font-size: 11px;
            font-weight: 600;
            color: #1e293b;
            line-height: 1.35;
            max-width: 82px;
            word-wrap: break-word;
        }

        .lx_scan_step_sub {
            font-size: 10px;
            color: #64748b;
            margin-top: 4px;
            font-weight: 600;
        }

        .lx_scan_step_sub.running {
            color: #2563eb;
        }

        .lx_scan_step_sub.ok {
            color: #10b981;
        }

        .lx_scan_step_sub.warn {
            color: #d97706;
        }

        .lx_scan_step_sub.error {
            color: #ef4444;
        }

        @keyframes lx_pulse {

            0%,
            100% {
                opacity: 1;
            }

            50% {
                opacity: 0.5;
            }
        }

        /* Live Activity Console */
        .lx_scan_console {
            background: #0f172a;
            border: 1px solid #1e293b;
            border-radius: 10px;
            margin-bottom: 20px;
            overflow: hidden;
            display: none;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        .lx_scan_console_bar {
            background: #1e293b;
            padding: 8px 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid #334155;
        }

        .lx_scan_console_dots {
            display: flex;
            gap: 6px;
        }

        .lx_scan_console_dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
        }

        .lx_scan_console_dot_red {
            background: #ef4444;
        }

        .lx_scan_console_dot_yellow {
            background: #f59e0b;
        }

        .lx_scan_console_dot_green {
            background: #10b981;
        }

        .lx_scan_console_title {
            font-size: 12px;
            font-weight: 600;
            color: #94a3b8;
            font-family: monospace;
        }

        .lx_scan_console_body {
            padding: 16px;
            max-height: 240px;
            overflow-y: auto;
            font-family: "SFMono-Regular", Consolas, "Liberation Mono", Menlo, monospace;
            font-size: 12px;
            line-height: 1.6;
            color: #f1f5f9;
        }

        .lx_scan_log_entry {
            margin-bottom: 4px;
            word-break: break-all;
        }

        .lx_scan_log_info {
            color: #38bdf8;
        }

        .lx_scan_log_ok {
            color: #4ade80;
        }

        .lx_scan_log_warn {
            color: #fbbf24;
        }

        .lx_scan_log_crit {
            color: #f87171;
            font-weight: 600;
        }

        /* Stats Cards */
        .lx_scan_stats_row {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 20px;
        }

        @media (max-width: 768px) {
            .lx_scan_stats_row {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        .lx_scan_stat_card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 18px 20px;
            text-align: left;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
        }

        .lx_scan_stat_label {
            font-size: 12px;
            color: #64748b;
            margin-bottom: 8px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 600;
        }

        .lx_scan_stat_val {
            font-size: 30px;
            font-weight: 800;
            color: #0f172a;
            line-height: 1;
        }

        .lx_scan_stat_crit {
            color: #dc2626;
        }

        .lx_scan_stat_warn {
            color: #d97706;
        }

        .lx_scan_stat_notice {
            color: #2563eb;
        }

        .lx_scan_stat_ok {
            color: #16a34a;
        }

        /* Filter Tabs */
        .lx_scan_tabs_nav {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 18px;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 12px;
            flex-wrap: wrap;
        }

        .lx_scan_tab_btn {
            background: #ffffff;
            border: 1px solid #cbd5e1;
            color: #475569;
            padding: 6px 14px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .lx_scan_tab_btn:hover {
            color: #0f172a;
            background: #f8fafc;
            border-color: #94a3b8;
        }

        .lx_scan_tab_btn.active {
            color: #ffffff;
            background: #2563eb;
            border-color: #2563eb;
            box-shadow: 0 1px 2px rgba(37, 99, 235, 0.2);
        }

        /* Issues List Panel */
        .lx_scan_issues_wrap {
            margin-bottom: 32px;
        }

        .lx_scan_empty_issues {
            background: #ffffff;
            border: 1px dashed #cbd5e1;
            border-radius: 12px;
            padding: 48px 24px;
            text-align: center;
            color: #64748b;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
        }

        .lx_scan_empty_icon {
            font-size: 40px;
            color: #10b981;
            margin-bottom: 12px;
        }

        .lx_scan_empty_title {
            font-size: 18px;
            font-weight: 700;
            color: #0f172a;
            margin: 0 0 6px 0;
        }

        .lx_scan_empty_desc {
            font-size: 14px;
            color: #64748b;
            margin: 0;
        }

        /* Issue Card - 1 Lỗi Là 1 Item Độc Lập, Phẳng, Trực Quan */
        .lx_scan_issue_card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-left: 5px solid #cbd5e1;
            border-radius: 8px;
            padding: 18px 22px;
            margin-bottom: 16px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .lx_scan_issue_card:hover {
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.07);
            border-color: #cbd5e1;
        }

        .lx_scan_issue_card.sev_critical {
            border-left-color: #ef4444;
            background: #ffffff;
        }

        .lx_scan_issue_card.sev_warning {
            border-left-color: #f59e0b;
            background: #ffffff;
        }

        .lx_scan_issue_card.sev_notice {
            border-left-color: #3b82f6;
            background: #ffffff;
        }

        .lx_scan_issue_card.is_ignored {
            opacity: 0.6;
            border-left-color: #94a3b8;
            background: #f8fafc;
        }

        .lx_scan_issue_header {
            margin-bottom: 8px;
        }

        .lx_scan_issue_meta_row {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 8px;
        }

        .lx_scan_pill {
            display: inline-flex;
            align-items: center;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            padding: 3px 8px;
            border-radius: 4px;
            letter-spacing: 0.5px;
            line-height: 1.3;
        }

        .lx_scan_pill_critical {
            background: #fee2e2;
            color: #b91c1c;
            border: 1px solid #fca5a5;
        }

        .lx_scan_pill_warning {
            background: #fef3c7;
            color: #b45309;
            border: 1px solid #fde68a;
        }

        .lx_scan_pill_notice {
            background: #dbeafe;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
        }

        .lx_scan_pill_category {
            background: #f1f5f9;
            color: #475569;
            border: 1px solid #e2e8f0;
        }

        .lx_scan_issue_loc_inline {
            display: inline-flex;
            align-items: center;
            font-size: 12px;
            color: #475569;
            font-family: Consolas, "Liberation Mono", Menlo, monospace;
            background: #f8fafc;
            padding: 2px 8px;
            border-radius: 4px;
            border: 1px solid #e2e8f0;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .lx_scan_issue_title {
            font-size: 15.5px;
            font-weight: 700;
            color: #0f172a;
            margin: 0;
            line-height: 1.45;
        }

        .lx_scan_issue_desc {
            font-size: 13.5px;
            color: #334155;
            line-height: 1.55;
            margin: 8px 0 10px 0;
        }

        .lx_scan_file_list {
            max-height: 260px;
            overflow: auto;
            margin: 10px 0;
            padding: 10px 12px 10px 34px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            font: 12px/1.5 Consolas, Monaco, monospace;
            color: #334155;
        }

        .lx_scan_file_list li {
            margin: 2px 0;
            word-break: break-all;
        }

        /* Compact Snippet Preview */
        .lx_scan_snippet_compact {
            display: flex;
            align-items: center;
            gap: 8px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 7px 12px;
            margin: 10px 0;
            font-size: 12px;
            color: #334155;
            overflow: hidden;
        }

        .lx_scan_snippet_tag {
            font-weight: 700;
            color: #64748b;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            white-space: nowrap;
        }

        .lx_scan_snippet_inline {
            font-family: Consolas, "Liberation Mono", Menlo, monospace;
            color: #dc2626;
            background: transparent;
            padding: 0;
            font-size: 12px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            flex: 1;
        }

        /* Inline Solution Callout */
        .lx_scan_issue_solution {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            background: #f0fdf4;
            border: 1px solid #dcfce7;
            border-radius: 6px;
            padding: 10px 14px;
            margin: 10px 0;
            font-size: 13px;
            line-height: 1.5;
            color: #166534;
        }

        .lx_scan_sol_bulb {
            font-size: 15px;
            line-height: 1.2;
            flex-shrink: 0;
        }

        .lx_scan_sol_text strong {
            color: #15803d;
            font-weight: 700;
            margin-right: 4px;
        }

        /* Balanced Action Buttons */
        .lx_scan_issue_bottom {
            display: flex;
            align-items: center;
            justify-content: flex-start;
            gap: 10px;
            margin-top: 14px;
            padding-top: 14px;
            border-top: 1px solid #f1f5f9;
            flex-wrap: wrap;
        }

        .lx_scan_btn_sm {
            height: 34px !important;
            min-height: 34px !important;
            padding: 0 16px !important;
            font-size: 13px !important;
            font-weight: 600 !important;
            line-height: 32px !important;
            border-radius: 6px !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 6px !important;
            white-space: nowrap !important;
            cursor: pointer !important;
            transition: all 0.15s ease-in-out !important;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05) !important;
            text-decoration: none !important;
            box-sizing: border-box !important;
            margin: 0 !important;
        }

        .lx_scan_btn_sm:hover {
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1) !important;
            transform: translateY(-1px);
        }

        .lx_scan_btn_sm .dashicons {
            font-size: 15px !important;
            width: 15px !important;
            height: 15px !important;
            line-height: 15px !important;
            margin: 0 !important;
            vertical-align: middle !important;
        }

        .lx_scan_btn_danger.lx_scan_btn_sm {
            background: #dc2626 !important;
            border: 1px solid #dc2626 !important;
            color: #ffffff !important;
        }

        .lx_scan_btn_danger.lx_scan_btn_sm:hover {
            background: #b91c1c !important;
            border-color: #b91c1c !important;
            color: #ffffff !important;
        }

        .lx_scan_btn_primary.lx_scan_btn_sm {
            background: #2563eb !important;
            border: 1px solid #2563eb !important;
            color: #ffffff !important;
        }

        .lx_scan_btn_primary.lx_scan_btn_sm:hover {
            background: #1d4ed8 !important;
            border-color: #1d4ed8 !important;
            color: #ffffff !important;
        }

        .lx_scan_btn_secondary.lx_scan_btn_sm {
            background: #ffffff !important;
            border: 1px solid #cbd5e1 !important;
            color: #334155 !important;
        }

        .lx_scan_btn_secondary.lx_scan_btn_sm:hover {
            background: #f8fafc !important;
            border-color: #94a3b8 !important;
            color: #0f172a !important;
        }

        .lx-btn-ignore,
        .lx-btn-unignore {
            margin-left: auto !important;
        }

        @media (max-width: 600px) {

            .lx-btn-ignore,
            .lx-btn-unignore {
                margin-left: 0 !important;
            }
        }

        .lx_scan_btn_ok.lx_scan_btn_sm {
            background: #16a34a !important;
            border: 1px solid #16a34a !important;
            color: #ffffff !important;
        }

        .lx_spin {
            animation: lx_spin_anim 0.9s linear infinite !important;
            display: inline-block !important;
        }

        @keyframes lx_spin_anim {
            0% {
                transform: rotate(0deg);
            }

            100% {
                transform: rotate(360deg);
            }
        }

        /* Modal Snippet Viewer */
        .lx_scan_modal_backdrop {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(15, 23, 42, 0.7);
            backdrop-filter: blur(4px);
            z-index: 100000;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .lx_scan_modal {
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            width: 100%;
            max-width: 800px;
            max-height: 85vh;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        }

        .lx_scan_modal_header {
            padding: 16px 20px;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .lx_scan_modal_title {
            font-size: 16px;
            font-weight: 700;
            color: #0f172a;
            margin: 0;
        }

        .lx_scan_modal_close {
            background: transparent;
            border: none;
            color: #64748b;
            font-size: 22px;
            cursor: pointer;
            padding: 0;
            line-height: 1;
        }

        .lx_scan_modal_close:hover {
            color: #0f172a;
        }

        .lx_scan_modal_body {
            padding: 20px;
            overflow-y: auto;
            flex: 1;
        }

        .lx_scan_modal_code {
            background: #0f172a;
            padding: 16px;
            border-radius: 8px;
            font-family: monospace;
            font-size: 12px;
            color: #f8fafc;
            white-space: pre-wrap;
            line-height: 1.5;
            border: 1px solid #1e293b;
            max-height: 500px;
            overflow-y: auto;
        }

        /* Diff Highlighting */
        .lx_diff_line {
            padding: 2px 6px;
            font-family: "SFMono-Regular", Consolas, "Liberation Mono", Menlo, monospace;
            font-size: 12px;
            line-height: 1.45;
            white-space: pre-wrap;
            word-break: break-all;
        }

        .lx_diff_add {
            background: #dcfce7;
            color: #15803d;
            border-left: 3px solid #22c55e;
        }

        .lx_diff_del {
            background: #fee2e2;
            color: #b91c1c;
            border-left: 3px solid #ef4444;
        }

        .lx_diff_context {
            color: #64748b;
        }
    </style>

    <div class="lx_scan_wrap">
        <!-- Header Banner -->
        <div class="lx_scan_header">
            <div class="lx_scan_badge">
                <span class="dashicons dashicons-shield"></span>
                <?php _e('Security Scanner Engine (Độc lập & Tích hợp)', 'lx-landing'); ?>
            </div>
            <h1 class="lx_scan_title">
                <span class="dashicons dashicons-shield" style="font-size: 28px; width: 28px; height: 28px; color: #3b82f6;"></span>
                <?php _e('Quét bảo mật hệ thống (Security Scanner)', 'lx-landing'); ?>
            </h1>
            <p class="lx_scan_desc">
                <?php _e('Rà soát chuyên sâu cho hệ thống ACF Pro + WooCommerce + LX Theme: kiểm tra toàn vẹn WordPress Core, quét ngược thư mục/tệp lạ ngoài chuẩn, giám sát biến động tệp theo mốc an toàn (Baseline FIM), rà soát mã độc webshell 100% LX Theme, bảo vệ Uploads/.htaccess và lỗ hổng cấu hình.', 'lx-landing'); ?>
            </p>

            <div class="lx_scan_controls">
                <div class="lx_scan_actions">
                    <button id="lx-btn-start-scan" class="lx_scan_btn lx_scan_btn_primary">
                        <span class="dashicons dashicons-search" style="margin-top: 2px;"></span>
                        <span><?php _e('Bắt đầu quét mới', 'lx-landing'); ?></span>
                    </button>
                    <button id="lx-btn-stop-scan" class="lx_scan_btn lx_scan_btn_danger" style="display: none;">
                        <span class="dashicons dashicons-no-alt" style="margin-top: 2px;"></span>
                        <span><?php _e('Dừng quét', 'lx-landing'); ?></span>
                    </button>
                    <select id="lx-scan-type" class="lx_scan_mode_select">
                        <option value="standard"><?php _e('Quét Tiêu chuẩn (Standard - Khuyên dùng)', 'lx-landing'); ?></option>
                        <option value="quick"><?php _e('Quét Nhanh (Quick Scan)', 'lx-landing'); ?></option>
                        <option value="high"><?php _e('Quét Sâu Toàn Bộ (High Sensitivity)', 'lx-landing'); ?></option>
                    </select>
                    <button id="lx-btn-save-baseline" class="lx_scan_btn lx_scan_btn_secondary" title="<?php _e('Chụp mốc sạch hiện tại để phát hiện file mới sinh ra hoặc bị sửa đổi ở các lần quét sau', 'lx-landing'); ?>">
                        <span class="dashicons dashicons-lock" style="margin-top: 2px;"></span>
                        <span><?php _e('Chốt mốc Baseline', 'lx-landing'); ?></span>
                    </button>
                    <button id="lx-btn-reset-scan" class="lx_scan_btn lx_scan_btn_secondary" title="<?php _e('Xóa lịch sử kết quả quét', 'lx-landing'); ?>">
                        <span class="dashicons dashicons-trash" style="margin-top: 2px;"></span>
                    </button>
                </div>

                <div class="lx_scan_meta_info">
                    <div class="lx_scan_meta_item">
                        <span class="dashicons dashicons-calendar-alt" style="color: #60a5fa;"></span>
                        <?php _e('Lần quét cuối:', 'lx-landing'); ?>
                        <strong id="lx-meta-last-time"><?php echo $last_time_text; ?></strong>
                    </div>
                    <div class="lx_scan_meta_item">
                        <span class="dashicons dashicons-lock" style="color: #10b981;"></span>
                        <?php _e('Mốc Baseline:', 'lx-landing'); ?>
                        <strong id="lx-meta-baseline"><?php echo htmlspecialchars($baseline_text, ENT_QUOTES, 'UTF-8'); ?></strong>
                    </div>
                    <div class="lx_scan_meta_item">
                        <span class="dashicons dashicons-warning" style="color: #f59e0b;"></span>
                        <?php _e('Vấn đề phát hiện:', 'lx-landing'); ?>
                        <strong id="lx-meta-total-issues"><?php echo $total_issues; ?></strong>
                    </div>
                </div>
            </div>
        </div>

        <!-- Scan Progress & Terminal -->
        <div id="lx-scan-progress-box" class="lx_scan_progress_wrap">
            <div class="lx_scan_progress_bar_bg">
                <div id="lx-scan-bar-fill" class="lx_scan_progress_bar_fill"></div>
            </div>
            <div class="lx_scan_progress_text_row">
                <span id="lx-scan-current-stage" class="lx_scan_progress_status"><?php _e('Chuẩn bị phân tích môi trường...', 'lx-landing'); ?></span>
                <span id="lx-scan-percent-text">0%</span>
            </div>
        </div>

        <!-- Wordfence Exact 11 Stages Horizontal Stepper (Mở khóa 100% Pro & Free) -->
        <div class="lx_scan_stepper_wrap">
            <div class="lx_scan_stepper_track">
                <div class="lx_scan_stepper_line"></div>

                <!-- 1. Spamvertising Checks -->
                <div class="lx_scan_step_item" id="step-spamvertising">
                    <div class="lx_scan_step_icon" id="step-icon-spamvertising">
                        <span class="dashicons dashicons-email-alt"></span>
                    </div>
                    <div class="lx_scan_step_label">Spamvertising Checks</div>
                    <div class="lx_scan_step_sub" id="step-sub-spamvertising"><?php _e('Chờ quét', 'lx-landing'); ?></div>
                </div>

                <!-- 2. Spam Check -->
                <div class="lx_scan_step_item" id="step-spam_ip">
                    <div class="lx_scan_step_icon" id="step-icon-spam_ip">
                        <span class="dashicons dashicons-shield"></span>
                    </div>
                    <div class="lx_scan_step_label">Spam Check</div>
                    <div class="lx_scan_step_sub" id="step-sub-spam_ip"><?php _e('Chờ quét', 'lx-landing'); ?></div>
                </div>

                <!-- 3. Blocklist Check -->
                <div class="lx_scan_step_item" id="step-blocklist">
                    <div class="lx_scan_step_icon" id="step-icon-blocklist">
                        <span class="dashicons dashicons-dismiss"></span>
                    </div>
                    <div class="lx_scan_step_label">Blocklist Check</div>
                    <div class="lx_scan_step_sub" id="step-sub-blocklist"><?php _e('Chờ quét', 'lx-landing'); ?></div>
                </div>

                <!-- 4. Server State -->
                <div class="lx_scan_step_item" id="step-server">
                    <div class="lx_scan_step_icon" id="step-icon-server">
                        <span class="dashicons dashicons-admin-site-alt3"></span>
                    </div>
                    <div class="lx_scan_step_label">Server State</div>
                    <div class="lx_scan_step_sub" id="step-sub-server">Chờ quét</div>
                </div>

                <!-- 5. File Changes -->
                <div class="lx_scan_step_item" id="step-core">
                    <div class="lx_scan_step_icon" id="step-icon-core">
                        <span class="dashicons dashicons-wordpress"></span>
                    </div>
                    <div class="lx_scan_step_label">File Changes</div>
                    <div class="lx_scan_step_sub" id="step-sub-core">Chờ quét</div>
                </div>

                <!-- 6. Thư mục & File lạ (ACF + Woo + LX Theme FIM) -->
                <div class="lx_scan_step_item" id="step-filesystem">
                    <div class="lx_scan_step_icon" id="step-icon-filesystem">
                        <span class="dashicons dashicons-portfolio"></span>
                    </div>
                    <div class="lx_scan_step_label"><?php _e('Thư mục & File lạ', 'lx-landing'); ?></div>
                    <div class="lx_scan_step_sub" id="step-sub-filesystem"><?php _e('Chờ quét', 'lx-landing'); ?></div>
                </div>

                <!-- 6. Malware Scan -->
                <div class="lx_scan_step_item" id="step-malware">
                    <div class="lx_scan_step_icon" id="step-icon-malware">
                        <span class="dashicons dashicons-shield-alt"></span>
                    </div>
                    <div class="lx_scan_step_label">Malware Scan</div>
                    <div class="lx_scan_step_sub" id="step-sub-malware">Chờ quét</div>
                </div>

                <!-- 7. Content Safety -->
                <div class="lx_scan_step_item" id="step-content">
                    <div class="lx_scan_step_icon" id="step-icon-content">
                        <span class="dashicons dashicons-admin-post"></span>
                    </div>
                    <div class="lx_scan_step_label">Content Safety</div>
                    <div class="lx_scan_step_sub" id="step-sub-content">Chờ quét</div>
                </div>

                <!-- 8. Public Files -->
                <div class="lx_scan_step_item" id="step-public_files">
                    <div class="lx_scan_step_icon" id="step-icon-public_files">
                        <span class="dashicons dashicons-media-document"></span>
                    </div>
                    <div class="lx_scan_step_label">Public Files</div>
                    <div class="lx_scan_step_sub" id="step-sub-public_files">Chờ quét</div>
                </div>

                <!-- 9. Password Strength -->
                <div class="lx_scan_step_item" id="step-passwords">
                    <div class="lx_scan_step_icon" id="step-icon-passwords">
                        <span class="dashicons dashicons-admin-users"></span>
                    </div>
                    <div class="lx_scan_step_label">Password Strength</div>
                    <div class="lx_scan_step_sub" id="step-sub-passwords">Chờ quét</div>
                </div>

                <!-- 10. Vulnerability Scan -->
                <div class="lx_scan_step_item" id="step-vulnerabilities">
                    <div class="lx_scan_step_icon" id="step-icon-vulnerabilities">
                        <span class="dashicons dashicons-update"></span>
                    </div>
                    <div class="lx_scan_step_label">Vulnerability Scan</div>
                    <div class="lx_scan_step_sub" id="step-sub-vulnerabilities">Chờ quét</div>
                </div>

                <!-- 11. User & Option Audit -->
                <div class="lx_scan_step_item" id="step-database">
                    <div class="lx_scan_step_icon" id="step-icon-database">
                        <span class="dashicons dashicons-database"></span>
                    </div>
                    <div class="lx_scan_step_label">User & Option Audit</div>
                    <div class="lx_scan_step_sub" id="step-sub-database">Chờ quét</div>
                </div>
            </div>
        </div>

        <!-- Terminal Console Live Stream -->
        <div id="lx-scan-console-box" class="lx_scan_console">
            <div class="lx_scan_console_bar">
                <div class="lx_scan_console_dots">
                    <div class="lx_scan_console_dot lx_scan_console_dot_red"></div>
                    <div class="lx_scan_console_dot lx_scan_console_dot_yellow"></div>
                    <div class="lx_scan_console_dot lx_scan_console_dot_green"></div>
                </div>
                <span class="lx_scan_console_title">lx-security-scan-live.log</span>
                <button id="lx-btn-copy-log" class="lx_scan_btn lx_scan_btn_secondary" style="padding: 2px 8px; font-size: 11px;">
                    <?php _e('Sao chép Log', 'lx-landing'); ?>
                </button>
            </div>
            <div id="lx-scan-console-log" class="lx_scan_console_body"></div>
        </div>

        <!-- Results & Issues Section -->
        <div class="lx_scan_stats_row">
            <div class="lx_scan_stat_card">
                <div class="lx_scan_stat_label"><?php _e('Tổng vấn đề', 'lx-landing'); ?></div>
                <div class="lx_scan_stat_val" id="stat-total-issues"><?php echo $total_issues; ?></div>
            </div>
            <div class="lx_scan_stat_card">
                <div class="lx_scan_stat_label"><?php _e('Nghiêm trọng (Critical)', 'lx-landing'); ?></div>
                <div class="lx_scan_stat_val lx_scan_stat_crit" id="stat-crit-issues"><?php echo $count_critical; ?></div>
            </div>
            <div class="lx_scan_stat_card">
                <div class="lx_scan_stat_label"><?php _e('Cảnh báo (Warning)', 'lx-landing'); ?></div>
                <div class="lx_scan_stat_val lx_scan_stat_warn" id="stat-warn-issues"><?php echo $count_warning; ?></div>
            </div>
            <div class="lx_scan_stat_card">
                <div class="lx_scan_stat_label"><?php _e('Khuyến nghị (Notice)', 'lx-landing'); ?></div>
                <div class="lx_scan_stat_val lx_scan_stat_notice" id="stat-notice-issues"><?php echo $count_notice; ?></div>
            </div>
        </div>

        <!-- Filter Tabs -->
        <div class="lx_scan_tabs_nav">
            <button class="lx_scan_tab_btn active" data-filter="all"><?php _e('Tất cả', 'lx-landing'); ?> (<span id="tab-cnt-all"><?php echo $total_issues; ?></span>)</button>
            <button class="lx_scan_tab_btn" data-filter="critical"><?php _e('Nghiêm trọng', 'lx-landing'); ?> (<span id="tab-cnt-crit"><?php echo $count_critical; ?></span>)</button>
            <button class="lx_scan_tab_btn" data-filter="warning"><?php _e('Cảnh báo', 'lx-landing'); ?> (<span id="tab-cnt-warn"><?php echo $count_warning; ?></span>)</button>
            <button class="lx_scan_tab_btn" data-filter="notice"><?php _e('Khuyến nghị', 'lx-landing'); ?> (<span id="tab-cnt-notice"><?php echo $count_notice; ?></span>)</button>
            <button class="lx_scan_tab_btn" data-filter="ignored"><?php _e('Đã bỏ qua', 'lx-landing'); ?> (<span id="tab-cnt-ignored"><?php echo $count_ignored; ?></span>)</button>
        </div>

        <!-- Issues List Container -->
        <div id="lx-scan-issues-container" class="lx_scan_issues_wrap">
            <?php if (empty($results)) : ?>
                <div class="lx_scan_empty_issues">
                    <div class="dashicons dashicons-shield-alt lx_scan_empty_icon"></div>
                    <h3 class="lx_scan_empty_title"><?php _e('Chưa có dữ liệu quét', 'lx-landing'); ?></h3>
                    <p class="lx_scan_empty_desc"><?php _e('Nhấn nút "Bắt đầu quét mới" để khởi chạy hệ thống rà soát bảo mật toàn diện.', 'lx-landing'); ?></p>
                </div>
            <?php else : ?>
                <?php
                foreach ($results as $item) :
                    $is_item_ignored = in_array($item['id'], $ignored);
                    $sev = isset($item['severity']) ? $item['severity'] : 'warning';
                    $pill_class = 'lx_scan_pill_' . $sev;
                    $card_sev_class = 'sev_' . $sev . ($is_item_ignored ? ' is_ignored' : '');
                ?>
                    <div class="lx_scan_issue_card <?php echo $card_sev_class; ?>" data-id="<?php echo $item['id']; ?>" data-severity="<?php echo $sev; ?>" data-ignored="<?php echo $is_item_ignored ? '1' : '0'; ?>">
                        <div class="lx_scan_issue_header">
                            <div class="lx_scan_issue_meta_row">
                                <span class="lx_scan_pill <?php echo $pill_class; ?>"><?php echo strtoupper($sev); ?></span>
                                <span class="lx_scan_pill lx_scan_pill_category"><?php echo isset($item['category']) ? htmlspecialchars($item['category']) : 'Bảo mật'; ?></span>
                                <?php if (!empty($item['location'])) : ?>
                                    <span class="lx_scan_issue_loc_inline" title="<?php echo htmlspecialchars($item['location'], ENT_QUOTES); ?>">
                                        <span class="dashicons dashicons-location" style="font-size: 13px; width: 13px; height: 13px; margin-right: 3px; vertical-align: -2px;"></span>
                                        <?php echo htmlspecialchars($item['location']); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <h3 class="lx_scan_issue_title"><?php echo htmlspecialchars($item['title']); ?></h3>
                        </div>

                        <div class="lx_scan_issue_desc"><?php echo htmlspecialchars($item['desc']); ?></div>

                        <?php if (!empty($item['file_list']) && is_array($item['file_list'])) : ?>
                            <ol class="lx_scan_file_list">
                                <?php foreach ($item['file_list'] as $listed_file) : ?>
                                    <li><?php echo esc_html($listed_file); ?></li>
                                <?php endforeach; ?>
                            </ol>
                        <?php endif; ?>

                        <?php if (!empty($item['snippet'])) : ?>
                            <div class="lx_scan_snippet_compact">
                                <span class="lx_scan_snippet_tag"><?php _e('Trích đoạn mã:', 'lx-landing'); ?></span>
                                <code class="lx_scan_snippet_inline"><?php echo htmlspecialchars(mb_substr(trim($item['snippet']), 0, 160), ENT_QUOTES, 'UTF-8'); ?>...</code>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($item['solution'])) : ?>
                            <div class="lx_scan_issue_solution">
                                <span class="lx_scan_sol_bulb">💡</span>
                                <div class="lx_scan_sol_text">
                                    <strong><?php _e('Khuyến nghị xử lý:', 'lx-landing'); ?></strong>
                                    <span><?php echo htmlspecialchars($item['solution']); ?></span>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="lx_scan_issue_bottom">
                            <?php if (!empty($item['action_url'])) : ?>
                                <a href="<?php echo htmlspecialchars((string) $item['action_url'], ENT_QUOTES, 'UTF-8'); ?>" class="lx_scan_btn lx_scan_btn_primary lx_scan_btn_sm">
                                    <span class="dashicons dashicons-admin-settings" style="font-size: 13px; width: 13px; height: 13px; margin-right: 3px;"></span>
                                    <?php echo htmlspecialchars(!empty($item['action_label']) ? (string) $item['action_label'] : __('Mở trang cài đặt', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                                </a>
                            <?php endif; ?>

                            <?php if (!empty($item['can_delete_file'])) : ?>
                                <button class="lx_scan_btn lx_scan_btn_danger lx_scan_btn_sm lx-btn-delete-file" data-file="<?php echo htmlspecialchars($item['file_path'] ?? '', ENT_QUOTES); ?>" data-id="<?php echo $item['id']; ?>">
                                    <span class="dashicons dashicons-trash" style="font-size: 13px; width: 13px; height: 13px; margin-right: 3px;"></span>
                                    <?php _e('Xóa tệp ngay', 'lx-landing'); ?>
                                </button>
                            <?php endif; ?>

                            <?php if (!empty($item['can_update_plugin'])) : ?>
                                <button class="lx_scan_btn lx_scan_btn_primary lx_scan_btn_sm lx-btn-update-plugin" data-plugin="<?php echo htmlspecialchars($item['plugin_file'] ?? '', ENT_QUOTES); ?>" data-id="<?php echo $item['id']; ?>" data-name="<?php echo htmlspecialchars($item['plugin_name'] ?? '', ENT_QUOTES); ?>">
                                    <span class="dashicons dashicons-update" style="font-size: 13px; width: 13px; height: 13px; margin-right: 3px;"></span>
                                    <?php _e('Cập nhật plugin ngay', 'lx-landing'); ?>
                                </button>
                            <?php endif; ?>

                            <?php if (!empty($item['can_update_core'])) : ?>
                                <button class="lx_scan_btn lx_scan_btn_primary lx_scan_btn_sm lx-btn-update-core" data-id="<?php echo $item['id']; ?>" data-version="<?php echo htmlspecialchars($item['new_core_version'] ?? '', ENT_QUOTES); ?>">
                                    <span class="dashicons dashicons-wordpress" style="font-size: 13px; width: 13px; height: 13px; margin-right: 3px;"></span>
                                    <?php _e('Cập nhật WordPress ngay', 'lx-landing'); ?>
                                </button>
                            <?php endif; ?>

                            <?php if (!empty($item['quick_fix'])) : ?>
                                <button class="lx_scan_btn lx_scan_btn_primary lx_scan_btn_sm lx-btn-quick-fix" data-fix="<?php echo $item['quick_fix']; ?>" data-id="<?php echo $item['id']; ?>">
                                    <span class="dashicons dashicons-yes-alt" style="font-size: 13px; width: 13px; height: 13px; margin-right: 3px;"></span>
                                    <?php echo !empty($item['quick_fix_label']) ? esc_html($item['quick_fix_label']) : __('Khắc phục tự động', 'lx-landing'); ?>
                                </button>
                            <?php endif; ?>

                            <?php if (!empty($item['can_restore_core'])) : ?>
                                <button class="lx_scan_btn lx_scan_btn_primary lx_scan_btn_sm lx-btn-restore-core" data-file="<?php echo htmlspecialchars($item['relative_path'] ?? '', ENT_QUOTES); ?>" data-id="<?php echo $item['id']; ?>">
                                    <span class="dashicons dashicons-download" style="font-size: 13px; width: 13px; height: 13px; margin-right: 3px;"></span>
                                    <?php _e('Khôi phục tệp gốc WP.org', 'lx-landing'); ?>
                                </button>
                            <?php endif; ?>

                            <?php if (!empty($item['can_view_diff'])) : ?>
                                <button class="lx_scan_btn lx_scan_btn_secondary lx_scan_btn_sm lx-btn-view-diff" data-file="<?php echo htmlspecialchars($item['relative_path'] ?? '', ENT_QUOTES); ?>">
                                    <span class="dashicons dashicons-visibility" style="font-size: 13px; width: 13px; height: 13px; margin-right: 3px;"></span>
                                    <?php _e('So sánh khác biệt (Diff)', 'lx-landing'); ?>
                                </button>
                            <?php endif; ?>

                            <?php if (!empty($item['can_trust_baseline'])) : ?>
                                <button class="lx_scan_btn lx_scan_btn_primary lx_scan_btn_sm lx-btn-trust-file" data-file="<?php echo htmlspecialchars($item['relative_path'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" data-id="<?php echo htmlspecialchars($item['id'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <span class="dashicons dashicons-yes" style="font-size: 13px; width: 13px; height: 13px; margin-right: 3px;"></span>
                                    <?php _e('Tin cậy (Cập nhật mốc)', 'lx-landing'); ?>
                                </button>
                            <?php endif; ?>

                            <?php if (!empty($item['can_inspect_file']) && !empty($item['relative_path'])) : ?>
                                <button class="lx_scan_btn lx_scan_btn_secondary lx_scan_btn_sm lx-btn-inspect-file" data-file="<?php echo htmlspecialchars($item['relative_path'], ENT_QUOTES, 'UTF-8'); ?>" data-title="<?php echo htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <span class="dashicons dashicons-editor-code" style="font-size: 13px; width: 13px; height: 13px; margin-right: 3px;"></span>
                                    <?php _e('Xem mã chi tiết', 'lx-landing'); ?>
                                </button>
                            <?php elseif (!empty($item['snippet'])) : ?>
                                <button class="lx_scan_btn lx_scan_btn_secondary lx_scan_btn_sm lx-btn-view-snippet" data-snippet="<?php echo htmlspecialchars($item['snippet'], ENT_QUOTES); ?>" data-title="<?php echo htmlspecialchars($item['title'], ENT_QUOTES); ?>">
                                    <span class="dashicons dashicons-editor-code" style="font-size: 13px; width: 13px; height: 13px; margin-right: 3px;"></span>
                                    <?php _e('Xem mã chi tiết', 'lx-landing'); ?>
                                </button>
                            <?php endif; ?>

                            <?php if ($is_item_ignored) : ?>
                                <button class="lx_scan_btn lx_scan_btn_secondary lx_scan_btn_sm lx-btn-unignore" data-id="<?php echo $item['id']; ?>">
                                    <?php _e('Hủy bỏ qua', 'lx-landing'); ?>
                                </button>
                            <?php else : ?>
                                <button class="lx_scan_btn lx_scan_btn_secondary lx_scan_btn_sm lx-btn-ignore" data-id="<?php echo $item['id']; ?>">
                                    <?php _e('Bỏ qua', 'lx-landing'); ?>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Snippet Modal Viewer -->
    <div id="lx-snippet-modal" class="lx_scan_modal_backdrop">
        <div class="lx_scan_modal">
            <div class="lx_scan_modal_header">
                <h4 id="lx-modal-title" class="lx_scan_modal_title"><?php _e('Chi tiết mã nguồn nghi vấn', 'lx-landing'); ?></h4>
                <button id="lx-modal-close" class="lx_scan_modal_close">&times;</button>
            </div>
            <div class="lx_scan_modal_body">
                <div id="lx-modal-code" class="lx_scan_modal_code"></div>
            </div>
        </div>
    </div>

    <script>
        jQuery(document).ready(function($) {
            var scanNonce = '<?php echo wp_create_nonce("lx_security_scan_nonce"); ?>';
            var isScanning = false;
            var stopRequested = false;

            var stages = <?php echo wp_json_encode(lx_security_scan_get_stage_keys()); ?>;
            var hasStoredScan = <?php echo $last_time ? 'true' : 'false'; ?>;
            var storedStageIssueCounts = <?php echo wp_json_encode($stage_issue_counts); ?>;

            var accumulatedIssues = [];
            var activeFilter = 'all';

            function encodeIssuesForSave(issues) {
                var json = JSON.stringify(issues);
                return btoa(unescape(encodeURIComponent(json)));
            }

            // DOM Elements
            var $btnStart = $('#lx-btn-start-scan');
            var $btnStop = $('#lx-btn-stop-scan');
            var $btnReset = $('#lx-btn-reset-scan');
            var $progressBox = $('#lx-scan-progress-box');
            var $barFill = $('#lx-scan-bar-fill');
            var $stageText = $('#lx-scan-current-stage');
            var $percentText = $('#lx-scan-percent-text');
            var $consoleBox = $('#lx-scan-console-box');
            var $consoleLog = $('#lx-scan-console-log');
            var $issuesWrap = $('#lx-scan-issues-container');

            function setStageStatus(stageKey, issueCount) {
                var $step = $('#step-' + stageKey);
                var $sub = $('#step-sub-' + stageKey);

                $step.removeClass('active passed has_issues');
                $sub.removeClass('running ok warn error');

                if (issueCount > 0) {
                    $step.addClass('has_issues');
                    $sub.addClass('error').text(issueCount + ' vấn đề');
                } else {
                    $step.addClass('passed');
                    $sub.addClass('ok').text('An toàn');
                }
            }

            function applyStoredStageStatuses() {
                if (!hasStoredScan) {
                    return;
                }

                stages.forEach(function(st) {
                    setStageStatus(st, parseInt(storedStageIssueCounts[st] || 0, 10));
                });
            }

            applyStoredStageStatuses();

            // Log to terminal
            function logMessage(text, type) {
                var now = new Date();
                var timeStr = now.toLocaleTimeString();
                var typeClass = 'lx_scan_log_info';
                var prefix = '[INFO]';

                if (type === 'ok') {
                    typeClass = 'lx_scan_log_ok';
                    prefix = '[OK]';
                } else if (type === 'warn') {
                    typeClass = 'lx_scan_log_warn';
                    prefix = '[WARN]';
                } else if (type === 'crit') {
                    typeClass = 'lx_scan_log_crit';
                    prefix = '[CRITICAL]';
                }

                var html = '<div class="lx_scan_log_entry ' + typeClass + '">' +
                    '<span style="color:#64748b;">[' + timeStr + ']</span> ' +
                    '<strong>' + prefix + '</strong> ' + text +
                    '</div>';
                $consoleLog.append(html);
                $consoleLog.scrollTop($consoleLog[0].scrollHeight);
            }

            // Copy log
            $('#lx-btn-copy-log').on('click', function() {
                var text = $consoleLog.text();
                navigator.clipboard.writeText(text).then(function() {
                    alert('Đã sao chép toàn bộ nhật ký quét vào Clipboard.');
                });
            });

            // Start scan
            $btnStart.on('click', function() {
                if (isScanning) return;
                isScanning = true;
                stopRequested = false;
                accumulatedIssues = [];

                $btnStart.prop('disabled', true).hide();
                $btnStop.show();
                $progressBox.slideDown();
                $consoleBox.slideDown();
                $consoleLog.empty();

                logMessage('Bắt đầu quy trình quét bảo mật Security Scanner Engine (ACF + Woo + LX Theme — 12 giai đoạn chuyên sâu)...', 'info');
                logMessage('Chế độ quét: ' + $('#lx-scan-type').val(), 'info');

                // Reset stepper UI
                stages.forEach(function(st) {
                    $('#step-' + st).removeClass('active passed has_issues');
                    $('#step-sub-' + st).removeClass('running ok warn error').text('Chờ quét');
                });

                runStageStep(0);
            });

            // Stop scan
            $btnStop.on('click', function() {
                if (!isScanning) return;
                stopRequested = true;
                logMessage('Đang yêu cầu dừng quét bảo mật...', 'warn');
                $btnStop.prop('disabled', true).text('Đang dừng...');
            });

            // Sequential stage executor
            function runStageStep(index) {
                if (stopRequested || index >= stages.length) {
                    finishScan();
                    return;
                }

                var stageKey = stages[index];
                var scanType = $('#lx-scan-type').val();
                var percent = Math.round(((index) / stages.length) * 100);

                $barFill.css('width', percent + '%');
                $percentText.text(percent + '%');

                // Update UI for current stage
                $('#step-' + stageKey).addClass('active');
                $('#step-sub-' + stageKey).addClass('running').text('Đang quét...');

                var stageLabels = {
                    'spamvertising': 'Spamvertising Checks (Kiểm tra SPF & DMARC)',
                    'spam_ip': 'Spam Check DNSBL (Kiểm tra IP máy chủ)',
                    'blocklist': 'Blocklist Check (Kiểm tra tên miền Blacklist)',
                    'server': 'Server State (Kiểm tra máy chủ & PHP)',
                    'core': 'File Changes (Toàn vẹn tệp WordPress Core)',
                    'filesystem': 'Thư mục & File lạ (Cấu trúc thư mục, Uploads & Baseline FIM)',
                    'malware': 'Malware Scan (Quét mã độc & Webshell)',
                    'content': 'Content Safety (An toàn nội dung bài viết)',
                    'public_files': 'Public Files (Tệp nhạy cảm công khai)',
                    'passwords': 'Password Strength (Độ mạnh mật khẩu & Quyền)',
                    'vulnerabilities': 'Vulnerability Scan (Quét lỗ hổng phiên bản)',
                    'database': 'User & Option Audit (Kiểm tra CSDL & Tùy chọn)'
                };

                $stageText.text('Đang xử lý: ' + stageLabels[stageKey] + '...');
                logMessage('Bắt đầu ' + stageLabels[stageKey] + '...', 'info');

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'lx_security_scan_stage',
                        nonce: scanNonce,
                        stage: stageKey,
                        scan_type: scanType
                    },
                    success: function(res) {
                        $('#step-' + stageKey).removeClass('active');

                        if (res && res.success) {
                            var issues = res.data.issues || [];
                            var logs = res.data.logs || [];

                            // Append logs
                            logs.forEach(function(l) {
                                logMessage(l.msg, l.type);
                            });

                            // Accumulate issues
                            if (issues.length > 0) {
                                accumulatedIssues = accumulatedIssues.concat(issues);
                                $('#step-' + stageKey).addClass('has_issues');
                                $('#step-sub-' + stageKey).removeClass('running').addClass('error').text(issues.length + ' vấn đề');
                            } else {
                                $('#step-' + stageKey).addClass('passed');
                                $('#step-sub-' + stageKey).removeClass('running').addClass('ok').text('An toàn');
                            }
                        } else {
                            logMessage('Lỗi phản hồi khi quét ' + stageKey + ': ' + (res.data || 'Unknown error'), 'crit');
                            $('#step-sub-' + stageKey).removeClass('running').addClass('error').text('Lỗi');
                        }

                        // Run next stage
                        runStageStep(index + 1);
                    },
                    error: function(xhr, status, err) {
                        logMessage('Lỗi mạng AJAX khi quét ' + stageKey + ': ' + err, 'crit');
                        $('#step-' + stageKey).removeClass('active');
                        $('#step-sub-' + stageKey).removeClass('running').addClass('error').text('Lỗi');
                        runStageStep(index + 1);
                    }
                });
            }

            // Finish scan & persist results
            function finishScan() {
                $barFill.css('width', '100%');
                $percentText.text('100%');
                $stageText.text('Quét hoàn tất!');

                logMessage('Hệ thống đã hoàn thành quy trình quét bảo mật. Tổng cộng ' + accumulatedIssues.length + ' vấn đề được phát hiện.', accumulatedIssues.length > 0 ? 'warn' : 'ok');

                // Save results to DB
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'lx_security_scan_save_results',
                        nonce: scanNonce,
                        issues: encodeIssuesForSave(accumulatedIssues),
                        issues_encoding: 'base64'
                    },
                    success: function(res) {
                        if (res && res.success) {
                            logMessage('Đã lưu dữ liệu kết quả quét vào cơ sở dữ liệu.', 'ok');
                            setTimeout(function() {
                                location.reload();
                            }, 1200);
                        } else {
                            logMessage('Khong the luu ket qua quet. Vui long kiem tra quyen quan tri hoac cau hinh bao mat may chu.', 'crit');
                        }
                    },
                    error: function(xhr) {
                        var statusText = xhr.status ? 'HTTP ' + xhr.status : 'loi khong xac dinh';
                        logMessage('Khong the luu ket qua quet (' + statusText + '). May chu co the dang chan AJAX.', 'crit');
                    }
                });

                isScanning = false;
                $btnStop.hide().prop('disabled', false).text('Dừng quét');
                $btnStart.prop('disabled', false).show();
            }

            // Reset scan data
            $btnReset.on('click', function() {
                if (!confirm('Bạn có chắc chắn muốn xóa toàn bộ lịch sử kết quả quét bảo mật hiện tại?')) {
                    return;
                }
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'lx_security_scan_clear_results',
                        nonce: scanNonce
                    },
                    success: function(res) {
                        location.reload();
                    }
                });
            });

            // Filter tabs
            $('.lx_scan_tab_btn').on('click', function() {
                var filter = $(this).data('filter');
                $('.lx_scan_tab_btn').removeClass('active');
                $(this).addClass('active');
                activeFilter = filter;

                $('.lx_scan_issue_card').each(function() {
                    var $card = $(this);
                    var sev = $card.data('severity');
                    var isIgnored = $card.data('ignored') === 1 || $card.data('ignored') === '1';

                    if (filter === 'all') {
                        if (!isIgnored) {
                            $card.show();
                        } else {
                            $card.hide();
                        }
                    } else if (filter === 'ignored') {
                        if (isIgnored) {
                            $card.show();
                        } else {
                            $card.hide();
                        }
                    } else {
                        if (!isIgnored && sev === filter) {
                            $card.show();
                        } else {
                            $card.hide();
                        }
                    }
                });
            });

            // Save Baseline Snapshot
            $('#lx-btn-save-baseline').on('click', function() {
                if (!confirm('Chốt mốc an toàn (Baseline) theo trạng thái tệp hiện tại?\n\nHệ thống sẽ lưu mã băm MD5 của Root, wp-content, 100% LX Theme và mu-plugins để phát hiện mọi file lạ hoặc chỉnh sửa trái phép ở các lần quét sau.')) {
                    return;
                }
                var $btn = $(this);
                var origHtml = $btn.html();
                $btn.prop('disabled', true).text('Đang chốt mốc...');

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'lx_security_scan_save_baseline',
                        nonce: scanNonce
                    },
                    success: function(res) {
                        $btn.prop('disabled', false).html(origHtml);
                        if (res && res.success) {
                            $('#lx-meta-baseline').text(res.data.time_text + ' (' + res.data.file_count + ' tệp)');
                            alert(res.data.msg);
                            location.reload();
                        } else {
                            alert('Lỗi: ' + (res && res.data ? res.data.msg : 'Không thể chốt mốc Baseline'));
                        }
                    },
                    error: function() {
                        $btn.prop('disabled', false).html(origHtml);
                        alert('Lỗi kết nối khi chốt mốc Baseline.');
                    }
                });
            });

            // Inspect Full File Content Modal
            $(document).on('click', '.lx-btn-inspect-file', function() {
                var relPath = $(this).data('file');
                var title = $(this).data('title') || relPath;
                var $btn = $(this);
                var origHtml = $btn.html();
                $btn.prop('disabled', true).text('Đang đọc tệp...');

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'lx_security_scan_inspect_file',
                        nonce: scanNonce,
                        rel_path: relPath
                    },
                    success: function(res) {
                        $btn.prop('disabled', false).html(origHtml);
                        if (res && res.success) {
                            $('#lx-modal-title').text(title + ' — ' + res.data.rel_path + ' (' + res.data.size + ', ' + res.data.mtime + ')');
                            $('#lx-modal-code').text(res.data.content);
                            $('#lx-snippet-modal').css('display', 'flex');
                        } else {
                            alert('Lỗi: ' + (res && res.data ? res.data.msg : 'Không thể đọc tệp'));
                        }
                    },
                    error: function() {
                        $btn.prop('disabled', false).html(origHtml);
                        alert('Lỗi kết nối khi đọc nội dung tệp.');
                    }
                });
            });

            // Trust single file & update Baseline
            $(document).on('click', '.lx-btn-trust-file', function() {
                var relPath = $(this).data('file');
                var issueId = $(this).data('id');
                var $card = $(this).closest('.lx_scan_issue_card');
                if (!confirm('Xác nhận tệp này an toàn và cập nhật vào mốc Baseline?\n\n' + relPath)) {
                    return;
                }
                var $btn = $(this);
                $btn.prop('disabled', true).text('Đang cập nhật...');

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'lx_security_scan_trust_file',
                        nonce: scanNonce,
                        rel_path: relPath,
                        issue_id: issueId
                    },
                    success: function(res) {
                        if (res && res.success) {
                            $card.fadeOut(function() {
                                location.reload();
                            });
                        } else {
                            $btn.prop('disabled', false).text('Tin cậy (Cập nhật mốc)');
                            alert('Lỗi: ' + (res && res.data ? res.data.msg : 'Không thể cập nhật mốc'));
                        }
                    },
                    error: function() {
                        $btn.prop('disabled', false).text('Tin cậy (Cập nhật mốc)');
                        alert('Lỗi kết nối khi cập nhật Baseline.');
                    }
                });
            });

            // View Snippet Modal
            $(document).on('click', '.lx-btn-view-snippet', function() {
                var title = $(this).data('title');
                var snippet = $(this).data('snippet');
                $('#lx-modal-title').text(title);
                $('#lx-modal-code').text(snippet);
                $('#lx-snippet-modal').css('display', 'flex');
            });

            // View Diff Modal (Wordfence Core Diff Replica)
            $(document).on('click', '.lx-btn-view-diff', function() {
                var relPath = $(this).data('file');
                var $btn = $(this);
                var origHtml = $btn.html();
                $btn.prop('disabled', true).text('Đang tải Diff...');

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'lx_security_scan_view_diff',
                        nonce: scanNonce,
                        rel_path: relPath
                    },
                    success: function(res) {
                        $btn.prop('disabled', false).html(origHtml);
                        if (res && res.success) {
                            $('#lx-modal-title').text('So sánh: WordPress.org (-) vs Tệp cục bộ (+): ' + relPath);
                            $('#lx-modal-code').html(res.data.diff_html);
                            $('#lx-snippet-modal').css('display', 'flex');
                        } else {
                            alert('Lỗi: ' + (res.data ? res.data.msg : 'Không thể lấy dữ liệu so sánh Diff'));
                        }
                    },
                    error: function() {
                        $btn.prop('disabled', false).html(origHtml);
                        alert('Lỗi kết nối khi tải Diff từ máy chủ');
                    }
                });
            });

            $('#lx-modal-close, #lx-snippet-modal').on('click', function(e) {
                if (e.target === this) {
                    $('#lx-snippet-modal').hide();
                }
            });

            // Ignore Issue
            $(document).on('click', '.lx-btn-ignore', function() {
                var id = $(this).data('id');
                var $card = $(this).closest('.lx_scan_issue_card');

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'lx_security_scan_toggle_ignore',
                        nonce: scanNonce,
                        issue_id: id,
                        ignore: 1
                    },
                    success: function(res) {
                        if (res && res.success) {
                            $card.fadeOut(function() {
                                location.reload();
                            });
                        }
                    }
                });
            });

            // Unignore Issue
            $(document).on('click', '.lx-btn-unignore', function() {
                var id = $(this).data('id');
                var $card = $(this).closest('.lx_scan_issue_card');

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'lx_security_scan_toggle_ignore',
                        nonce: scanNonce,
                        issue_id: id,
                        ignore: 0
                    },
                    success: function(res) {
                        if (res && res.success) {
                            $card.fadeOut(function() {
                                location.reload();
                            });
                        }
                    }
                });
            });

            // Delete Suspicious File
            $(document).on('click', '.lx-btn-delete-file', function() {
                var filePath = $(this).data('file');
                var issueId = $(this).data('id');
                var $card = $(this).closest('.lx_scan_issue_card');

                if (!confirm('Bạn có chắc chắn muốn xóa vĩnh viễn tệp tin này?\n\n' + filePath)) {
                    return;
                }

                $(this).prop('disabled', true).text('Đang xóa...');

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'lx_security_scan_delete_file',
                        nonce: scanNonce,
                        file_path: filePath,
                        issue_id: issueId
                    },
                    success: function(res) {
                        if (res && res.success) {
                            alert(res.data.msg);
                            $card.fadeOut(function() {
                                location.reload();
                            });
                        } else {
                            alert('Lỗi: ' + (res.data ? res.data.msg : 'Không thể xóa tệp'));
                        }
                    }
                });
            });

            // Restore Core File
            $(document).on('click', '.lx-btn-restore-core', function() {
                var relPath = $(this).data('file');
                var issueId = $(this).data('id');
                var $card = $(this).closest('.lx_scan_issue_card');

                if (!confirm('Bạn có chắc muốn khôi phục tệp WordPress gốc từ máy chủ WordPress.org?\n\n' + relPath)) {
                    return;
                }

                $(this).prop('disabled', true).text('Đang khôi phục...');

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'lx_security_scan_restore_core',
                        nonce: scanNonce,
                        rel_path: relPath,
                        issue_id: issueId
                    },
                    success: function(res) {
                        if (res && res.success) {
                            alert(res.data.msg);
                            $card.fadeOut(function() {
                                location.reload();
                            });
                        } else {
                            alert('Lỗi: ' + (res.data ? res.data.msg : 'Không thể khôi phục tệp'));
                        }
                    }
                });
            });

            // Quick Fix Action
            $(document).on('click', '.lx-btn-quick-fix', function() {
                var fixType = $(this).data('fix');
                var issueId = $(this).data('id');
                var $button = $(this);
                var $card = $(this).closest('.lx_scan_issue_card');

                var confirmMessage = 'Thực hiện tự động áp dụng bản vá bảo mật cho mục này?';
                if (fixType === 'bulk_delete_public_documents') {
                    confirmMessage = 'Bạn có chắc chắn muốn xóa toàn bộ các tệp .txt, .html và .md được liệt kê trong mục này? Hành động này không thể hoàn tác.';
                } else if (fixType === 'bulk_add_directory_indexes') {
                    confirmMessage = 'Bổ sung file index.php cho toàn bộ các thư mục được liệt kê?';
                }

                if (!confirm(confirmMessage)) {
                    return;
                }

                var workingText = fixType === 'bulk_delete_public_documents' ? 'Đang xóa...' : 'Đang bổ sung...';
                $button.prop('disabled', true).text(workingText);

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'lx_security_scan_quick_fix',
                        nonce: scanNonce,
                        fix_type: fixType,
                        issue_id: issueId
                    },
                    success: function(res) {
                        if (res && res.success) {
                            alert(res.data.msg);
                            $card.fadeOut(function() {
                                location.reload();
                            });
                        } else {
                            alert('Lỗi: ' + (res.data ? res.data.msg : 'Không thể khắc phục tự động'));
                            $button.prop('disabled', false).text('Thử lại');
                        }
                    },
                    error: function() {
                        alert('Không thể kết nối máy chủ để thực hiện thao tác.');
                        $button.prop('disabled', false).text('Thử lại');
                    }
                });
            });

            // Cập nhật Plugin trực tiếp tại chỗ (In-Place Update)
            $(document).on('click', '.lx-btn-update-plugin', function() {
                var pluginFile = $(this).data('plugin');
                var issueId = $(this).data('id');
                var pluginName = $(this).data('name') || 'plugin';
                var $btn = $(this);
                var $card = $btn.closest('.lx_scan_issue_card');

                if (!confirm('Bạn có chắc chắn muốn tải và cập nhật "' + pluginName + '" lên phiên bản mới nhất ngay tại đây?')) {
                    return;
                }

                var origHtml = $btn.html();
                $btn.prop('disabled', true).html('<span class="dashicons dashicons-update lx_spin"></span> Đang cập nhật...');

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'lx_security_scan_update_plugin',
                        nonce: scanNonce,
                        plugin_file: pluginFile,
                        issue_id: issueId
                    },
                    success: function(res) {
                        if (res && res.success) {
                            $btn.removeClass('lx_scan_btn_primary').addClass('lx_scan_btn_ok').html('<span class="dashicons dashicons-yes"></span> Đã cập nhật xong!');
                            setTimeout(function() {
                                $card.slideUp(400, function() {
                                    $(this).remove();
                                    // Giảm số lượng thống kê trên giao diện
                                    var decText = function(sel) {
                                        var $el = $(sel);
                                        if ($el.length) {
                                            var val = parseInt($el.text(), 10);
                                            if (val > 0) $el.text(val - 1);
                                        }
                                    };
                                    decText('#stat-warn-issues');
                                    decText('#stat-total-issues');
                                    decText('#tab-cnt-all');
                                    decText('#tab-cnt-warn');
                                });
                            }, 900);
                        } else {
                            var errMsg = res && res.data && res.data.msg ? res.data.msg : 'Không thể cập nhật plugin.';
                            alert('Lỗi: ' + errMsg);
                            $btn.prop('disabled', false).html(origHtml);
                        }
                    },
                    error: function(xhr, status, err) {
                        alert('Lỗi kết nối máy chủ: ' + err);
                        $btn.prop('disabled', false).html(origHtml);
                    }
                });
            });

            // Cập nhật WordPress Core trực tiếp tại chỗ (In-Place Core Update)
            $(document).on('click', '.lx-btn-update-core', function() {
                var issueId = $(this).data('id');
                var version = $(this).data('version') || '';
                var $btn = $(this);
                var $card = $btn.closest('.lx_scan_issue_card');

                var promptMsg = 'Bạn có chắc chắn muốn nâng cấp WordPress Core lên phiên bản mới nhất' + (version ? ' (v' + version + ')' : '') + ' ngay tại đây?';
                if (!confirm(promptMsg)) {
                    return;
                }

                var origHtml = $btn.html();
                $btn.prop('disabled', true).html('<span class="dashicons dashicons-update lx_spin"></span> Đang nâng cấp WordPress...');

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'lx_security_scan_update_core',
                        nonce: scanNonce,
                        issue_id: issueId
                    },
                    success: function(res) {
                        if (res && res.success) {
                            $btn.removeClass('lx_scan_btn_primary').addClass('lx_scan_btn_ok').html('<span class="dashicons dashicons-yes"></span> Đã nâng cấp WordPress xong!');
                            setTimeout(function() {
                                $card.slideUp(400, function() {
                                    $(this).remove();
                                    var decText = function(sel) {
                                        var $el = $(sel);
                                        if ($el.length) {
                                            var val = parseInt($el.text(), 10);
                                            if (val > 0) $el.text(val - 1);
                                        }
                                    };
                                    decText('#stat-warn-issues');
                                    decText('#stat-total-issues');
                                    decText('#tab-cnt-all');
                                    decText('#tab-cnt-warn');
                                });
                            }, 900);
                        } else {
                            var errMsg = res && res.data && res.data.msg ? res.data.msg : 'Không thể nâng cấp WordPress Core.';
                            alert('Lỗi: ' + errMsg);
                            $btn.prop('disabled', false).html(origHtml);
                        }
                    },
                    error: function(xhr, status, err) {
                        alert('Lỗi kết nối máy chủ: ' + err);
                        $btn.prop('disabled', false).html(origHtml);
                    }
                });
            });
        });
    </script>
<?php
}

// ─────────────────────────────────────────────────────────────────────────────
// AJAX HANDLERS
// ─────────────────────────────────────────────────────────────────────────────

/**
 * AJAX: Xử lý chạy từng Stage quét
 */
function lx_security_scan_ajax_stage()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(__('Bạn không có quyền thực hiện thao tác này.', 'lx-landing'));
    }

    $nonce = isset($_POST['nonce']) ? $_POST['nonce'] : '';
    if (!wp_verify_nonce($nonce, 'lx_security_scan_nonce')) {
        wp_send_json_error(__('Phiên làm việc đã hết hạn.', 'lx-landing'));
    }

    $stage = isset($_POST['stage']) ? sanitize_text_field($_POST['stage']) : '';
    $scan_type = isset($_POST['scan_type']) ? sanitize_text_field($_POST['scan_type']) : 'standard';

    $issues = [];
    $logs   = [];

    switch ($stage) {
        case 'spamvertising':
            $res = lx_security_scan_stage_spamvertising();
            $issues = $res['issues'];
            $logs   = $res['logs'];
            break;

        case 'spam_ip':
            $res = lx_security_scan_stage_spam_ip();
            $issues = $res['issues'];
            $logs   = $res['logs'];
            break;

        case 'blocklist':
            $res = lx_security_scan_stage_blocklist();
            $issues = $res['issues'];
            $logs   = $res['logs'];
            break;

        case 'server':
            $res = lx_security_scan_stage_server();
            $issues = $res['issues'];
            $logs   = $res['logs'];
            break;

        case 'core':
            $res = lx_security_scan_stage_core($scan_type);
            $issues = $res['issues'];
            $logs   = $res['logs'];
            break;

        case 'filesystem':
            if (function_exists('lx_security_scan_stage_filesystem')) {
                $res = lx_security_scan_stage_filesystem($scan_type);
                $issues = $res['issues'];
                $logs   = $res['logs'];
            }
            break;

        case 'public_files':
            $res = lx_security_scan_stage_public_files();
            $issues = $res['issues'];
            $logs   = $res['logs'];
            break;

        case 'malware':
            $res = lx_security_scan_stage_malware($scan_type);
            $issues = $res['issues'];
            $logs   = $res['logs'];
            break;

        case 'content':
            $res = lx_security_scan_stage_content();
            $issues = $res['issues'];
            $logs   = $res['logs'];
            break;

        case 'passwords':
            $res = lx_security_scan_stage_passwords();
            $issues = $res['issues'];
            $logs   = $res['logs'];
            break;

        case 'vulnerabilities':
            $res = lx_security_scan_stage_vulnerabilities();
            $issues = $res['issues'];
            $logs   = $res['logs'];
            break;

        case 'database':
            $res = lx_security_scan_stage_database();
            $issues = $res['issues'];
            $logs   = $res['logs'];
            break;

        default:
            wp_send_json_error(__('Giai đoạn quét không hợp lệ.', 'lx-landing'));
            break;
    }

    foreach ($issues as $idx => $issue) {
        if (empty($issues[$idx]['scan_stage'])) {
            $issues[$idx]['scan_stage'] = $stage;
        }
    }

    wp_send_json_success([
        'issues' => $issues,
        'logs'   => $logs,
    ]);
}
add_action('wp_ajax_lx_security_scan_stage', 'lx_security_scan_ajax_stage');

/**
 * AJAX: Lưu kết quả quét vào DB
 */
function lx_security_scan_ajax_save_results()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error();
    }
    check_ajax_referer('lx_security_scan_nonce', 'nonce');

    $raw_issues = isset($_POST['issues']) ? wp_unslash($_POST['issues']) : '[]';
    $encoding = isset($_POST['issues_encoding']) ? sanitize_key(wp_unslash($_POST['issues_encoding'])) : '';

    if ($encoding === 'base64') {
        $decoded_issues = base64_decode($raw_issues, true);
        $raw_issues = $decoded_issues !== false ? $decoded_issues : '[]';
    }

    $issues = json_decode($raw_issues, true);
    if (!is_array($issues)) {
        $issues = [];
    }

    update_option('lx_security_scan_results', $issues);
    update_option('lx_security_scan_last_time', time());

    wp_send_json_success();
}
add_action('wp_ajax_lx_security_scan_save_results', 'lx_security_scan_ajax_save_results');

/**
 * AJAX: Xóa toàn bộ kết quả quét
 */
function lx_security_scan_ajax_clear_results()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error();
    }
    check_ajax_referer('lx_security_scan_nonce', 'nonce');

    delete_option('lx_security_scan_results');
    delete_option('lx_security_scan_last_time');

    wp_send_json_success();
}
add_action('wp_ajax_lx_security_scan_clear_results', 'lx_security_scan_ajax_clear_results');

/**
 * AJAX: Bỏ qua / Hủy bỏ qua vấn đề
 */
function lx_security_scan_ajax_toggle_ignore()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error();
    }
    check_ajax_referer('lx_security_scan_nonce', 'nonce');

    $issue_id = isset($_POST['issue_id']) ? sanitize_text_field($_POST['issue_id']) : '';
    $ignore   = isset($_POST['ignore']) ? intval($_POST['ignore']) : 0;

    $ignored = get_option('lx_security_scan_ignored', []);
    if (!is_array($ignored)) {
        $ignored = [];
    }

    if ($ignore && !in_array($issue_id, $ignored)) {
        $ignored[] = $issue_id;
    } elseif (!$ignore) {
        $ignored = array_values(array_diff($ignored, [$issue_id]));
    }

    update_option('lx_security_scan_ignored', $ignored);
    wp_send_json_success();
}
add_action('wp_ajax_lx_security_scan_toggle_ignore', 'lx_security_scan_ajax_toggle_ignore');

/**
 * AJAX: Xóa tệp tin nghi vấn
 */
function lx_security_scan_ajax_delete_file()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['msg' => __('Không đủ quyền hạn.', 'lx-landing')]);
    }
    check_ajax_referer('lx_security_scan_nonce', 'nonce');

    $file_path = isset($_POST['file_path']) ? wp_unslash($_POST['file_path']) : '';
    $issue_id  = isset($_POST['issue_id']) ? sanitize_text_field($_POST['issue_id']) : '';

    $real_file = realpath($file_path);
    $real_root = realpath(ABSPATH);

    // Kiểm tra an toàn: File phải nằm trong thư mục WordPress và không phải là wp-config.php
    if (!$real_file || strpos($real_file, $real_root) !== 0) {
        wp_send_json_error(['msg' => __('Đường dẫn tệp không an toàn hoặc nằm ngoài WordPress.', 'lx-landing')]);
    }

    $basename = basename($real_file);
    if ($basename === 'wp-config.php' || $basename === 'index.php' && $real_file === realpath(ABSPATH . 'index.php')) {
        wp_send_json_error(['msg' => __('Không thể xóa tệp hệ thống cốt lõi.', 'lx-landing')]);
    }

    if (!is_writable($real_file)) {
        wp_send_json_error(['msg' => __('Tệp không có quyền ghi để xóa.', 'lx-landing')]);
    }

    if (@unlink($real_file)) {
        // Cập nhật kết quả lưu trữ
        lx_security_scan_remove_issue_from_stored($issue_id);
        wp_send_json_success(['msg' => __('Đã xóa tệp tin thành công.', 'lx-landing')]);
    } else {
        wp_send_json_error(['msg' => __('Xóa tệp thất bại. Vui lòng kiểm tra quyền hệ thống tập tin.', 'lx-landing')]);
    }
}
add_action('wp_ajax_lx_security_scan_delete_file', 'lx_security_scan_ajax_delete_file');

/**
 * AJAX: Khôi phục tệp WordPress Core từ svn.wordpress.org
 */
function lx_security_scan_ajax_restore_core()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['msg' => __('Không đủ quyền hạn.', 'lx-landing')]);
    }
    check_ajax_referer('lx_security_scan_nonce', 'nonce');

    $rel_path = isset($_POST['rel_path']) ? sanitize_text_field($_POST['rel_path']) : '';
    $issue_id = isset($_POST['issue_id']) ? sanitize_text_field($_POST['issue_id']) : '';

    if (empty($rel_path)) {
        wp_send_json_error(['msg' => __('Đường dẫn tệp không hợp lệ.', 'lx-landing')]);
    }

    global $wp_version;
    $target_file = ABSPATH . $rel_path;

    // Không cho phép khôi phục wp-config.php qua core svn
    if (strpos($rel_path, 'wp-config') !== false || strpos($rel_path, 'wp-content') !== false) {
        wp_send_json_error(['msg' => __('Chỉ cho phép khôi phục tệp cốt lõi WordPress.', 'lx-landing')]);
    }

    $svn_url = 'https://core.svn.wordpress.org/tags/' . $wp_version . '/' . $rel_path;
    $response = wp_remote_get($svn_url, ['timeout' => 20]);

    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        wp_send_json_error(['msg' => __('Không thể tải tệp gốc từ kho WordPress.org.', 'lx-landing')]);
    }

    $content = wp_remote_retrieve_body($response);
    if (empty($content)) {
        wp_send_json_error(['msg' => __('Nội dung tệp tải về rỗng.', 'lx-landing')]);
    }

    // Ghi đè tệp gốc
    if (@file_put_contents($target_file, $content)) {
        lx_security_scan_remove_issue_from_stored($issue_id);
        wp_send_json_success(['msg' => __('Đã khôi phục tệp gốc WordPress thành công từ kho chính thức.', 'lx-landing')]);
    } else {
        wp_send_json_error(['msg' => __('Không có quyền ghi vào tệp để khôi phục.', 'lx-landing')]);
    }
}
add_action('wp_ajax_lx_security_scan_restore_core', 'lx_security_scan_ajax_restore_core');

/**
 * AJAX: So sánh khác biệt giữa tệp WordPress Core gốc và tệp hiện tại (Wordfence Diff)
 */
function lx_security_scan_ajax_view_diff()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['msg' => __('Không đủ quyền hạn.', 'lx-landing')]);
    }
    check_ajax_referer('lx_security_scan_nonce', 'nonce');

    $rel_path = isset($_POST['rel_path']) ? sanitize_text_field($_POST['rel_path']) : '';
    if (empty($rel_path)) {
        wp_send_json_error(['msg' => __('Đường dẫn tệp không hợp lệ.', 'lx-landing')]);
    }

    $local_path = ABSPATH . $rel_path;
    if (!file_exists($local_path)) {
        wp_send_json_error(['msg' => __('Tệp tin không tồn tại trên máy chủ cục bộ.', 'lx-landing')]);
    }

    global $wp_version;
    $svn_url = 'https://core.svn.wordpress.org/tags/' . $wp_version . '/' . $rel_path;
    $response = wp_remote_get($svn_url, ['timeout' => 20]);

    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        wp_send_json_error(['msg' => __('Không thể tải tệp gốc từ kho WordPress.org để so sánh.', 'lx-landing')]);
    }

    $original_content = wp_remote_retrieve_body($response);
    $local_content    = @file_get_contents($local_path);

    // Tính toán diff từng dòng
    $orig_lines  = explode("\n", str_replace("\r\n", "\n", $original_content));
    $local_lines = explode("\n", str_replace("\r\n", "\n", $local_content));

    $diff_html = '';
    $max_lines = max(count($orig_lines), count($local_lines));

    for ($i = 0; $i < $max_lines; $i++) {
        $o = isset($orig_lines[$i]) ? $orig_lines[$i] : null;
        $l = isset($local_lines[$i]) ? $local_lines[$i] : null;

        if ($o === $l) {
            $diff_html .= '<div class="lx_diff_line lx_diff_context">  ' . htmlspecialchars($l, ENT_QUOTES) . '</div>';
        } else {
            if ($o !== null) {
                $diff_html .= '<div class="lx_diff_line lx_diff_del">- ' . htmlspecialchars($o, ENT_QUOTES) . '</div>';
            }
            if ($l !== null) {
                $diff_html .= '<div class="lx_diff_line lx_diff_add">+ ' . htmlspecialchars($l, ENT_QUOTES) . '</div>';
            }
        }
    }

    wp_send_json_success(['diff_html' => $diff_html]);
}
add_action('wp_ajax_lx_security_scan_view_diff', 'lx_security_scan_ajax_view_diff');

/**
 * AJAX: Áp dụng bản vá tự động (Quick Fix)
 */
function lx_security_scan_ajax_quick_fix()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['msg' => __('Không đủ quyền hạn.', 'lx-landing')]);
    }
    check_ajax_referer('lx_security_scan_nonce', 'nonce');

    $fix_type = isset($_POST['fix_type']) ? sanitize_text_field($_POST['fix_type']) : '';
    $issue_id = isset($_POST['issue_id']) ? sanitize_text_field($_POST['issue_id']) : '';

    if ($fix_type === 'protect_uploads') {
        $uploads_dir = wp_upload_dir();
        $htaccess_path = $uploads_dir['basedir'] . '/.htaccess';
        $content = "# Chặn thực thi mã PHP trong thư mục Uploads (Apache 2.2 & 2.4 / LiteSpeed)\n"
            . "<FilesMatch \"\\.(?i:php|phtml|php3|php4|php5|php7|php8|phps|phar|pht|shtml|cgi|pl|py|sh)\$\">\n"
            . "    <IfModule mod_authz_core.c>\n"
            . "        Require all denied\n"
            . "    </IfModule>\n"
            . "    <IfModule !mod_authz_core.c>\n"
            . "        Order Allow,Deny\n"
            . "        Deny from all\n"
            . "    </IfModule>\n"
            . "</FilesMatch>\n";
        if (@file_put_contents($htaccess_path, $content, LOCK_EX) !== false) {
            lx_security_scan_remove_issue_from_stored($issue_id);
            wp_send_json_success(['msg' => __('Đã tạo tệp bảo vệ .htaccess trong uploads thành công!', 'lx-landing')]);
        } else {
            wp_send_json_error(['msg' => __('Không thể tạo tệp .htaccess trong thư mục uploads.', 'lx-landing')]);
        }
    } elseif ($fix_type === 'create_baseline_snapshot') {
        if (!function_exists('lx_security_scan_save_baseline')) {
            wp_send_json_error(['msg' => __('Module Baseline chưa được nạp.', 'lx-landing')]);
        }
        $snapshot = lx_security_scan_save_baseline();
        lx_security_scan_remove_issue_from_stored($issue_id);
        wp_send_json_success([
            'msg' => __('Đã chốt mốc an toàn (Baseline) thành công cho ', 'lx-landing') . count($snapshot['files']) . __(' tệp và ', 'lx-landing') . count($snapshot['dirs']) . __(' thư mục!', 'lx-landing'),
        ]);
    } elseif ($fix_type === 'bulk_delete_public_documents') {
        $results = get_option('lx_security_scan_results', []);
        $file_paths = [];

        foreach ($results as $result) {
            if (($result['id'] ?? '') === $issue_id && ($result['quick_fix'] ?? '') === 'bulk_delete_public_documents') {
                $file_paths = is_array($result['file_paths'] ?? null) ? $result['file_paths'] : [];
                break;
            }
        }

        if (empty($file_paths)) {
            wp_send_json_error(['msg' => __('Không tìm thấy danh sách tệp hợp lệ từ kết quả quét.', 'lx-landing')]);
        }

        $real_root = realpath(ABSPATH);
        $root = $real_root ? wp_normalize_path(untrailingslashit($real_root)) : '';
        $themes_root = realpath(WP_CONTENT_DIR . '/themes');
        $themes_root = $themes_root ? wp_normalize_path(untrailingslashit($themes_root)) : '';
        $plugins_root = realpath(WP_PLUGIN_DIR);
        $plugins_root = $plugins_root ? wp_normalize_path(untrailingslashit($plugins_root)) : '';
        $deleted = 0;
        $failed = [];

        foreach ($file_paths as $file_path) {
            $real_file = realpath($file_path);
            if (!$real_file) {
                continue;
            }

            $normalized_file = wp_normalize_path($real_file);
            $extension = strtolower(pathinfo($real_file, PATHINFO_EXTENSION));
            $inside_root = $root && strpos($normalized_file, $root . '/') === 0;
            $inside_themes = $themes_root && strpos($normalized_file, $themes_root . '/') === 0;
            $inside_plugins = $plugins_root && strpos($normalized_file, $plugins_root . '/') === 0;
            $plugin_file_is_too_deep = false;

            if ($inside_plugins) {
                $relative_plugin_file = substr($normalized_file, strlen($plugins_root) + 1);
                $plugin_file_is_too_deep = substr_count($relative_plugin_file, '/') > 1;
            }

            if (!$inside_root || $inside_themes || $plugin_file_is_too_deep || !in_array($extension, ['txt', 'html', 'md'], true)) {
                $failed[] = lx_security_scan_relative_path($real_file);
                continue;
            }

            if (is_writable($real_file) && @unlink($real_file)) {
                $deleted++;
            } else {
                $failed[] = lx_security_scan_relative_path($real_file);
            }
        }

        if (!empty($failed)) {
            wp_send_json_error([
                'msg' => sprintf(
                    __('Đã xóa %1$d tệp, nhưng không thể xóa %2$d tệp do quyền ghi hoặc kiểm tra an toàn.', 'lx-landing'),
                    $deleted,
                    count($failed)
                ),
            ]);
        }

        lx_security_scan_remove_issue_from_stored($issue_id);
        wp_send_json_success([
            'msg' => sprintf(__('Đã xóa hàng loạt %d tệp .txt, .html và .md thành công.', 'lx-landing'), $deleted),
        ]);
    } elseif ($fix_type === 'bulk_add_directory_indexes') {
        $results = get_option('lx_security_scan_results', []);
        $target_directories = [];

        foreach ($results as $result) {
            if (($result['id'] ?? '') === $issue_id && ($result['quick_fix'] ?? '') === 'bulk_add_directory_indexes') {
                $target_directories = is_array($result['directory_paths'] ?? null) ? $result['directory_paths'] : [];
                break;
            }
        }

        if (empty($target_directories)) {
            wp_send_json_error(['msg' => __('Không tìm thấy danh sách thư mục hợp lệ từ kết quả quét.', 'lx-landing')]);
        }

        $created = 0;
        $already_exists = 0;
        $failed = 0;
        $content = "<?php\n// Silence is golden.\n";

        foreach ($target_directories as $target_directory) {
            $target_directory = realpath($target_directory);
            if (!$target_directory || !is_dir($target_directory) || !lx_security_scan_is_protected_directory($target_directory)) {
                $failed++;
                continue;
            }

            $index_path = trailingslashit($target_directory) . 'index.php';
            if (file_exists($index_path)) {
                $already_exists++;
                continue;
            }

            if (@file_put_contents($index_path, $content, LOCK_EX) !== false) {
                $created++;
            } else {
                $failed++;
            }
        }

        if ($failed > 0) {
            wp_send_json_error([
                'msg' => sprintf(
                    __('Đã tạo %1$d tệp index.php, bỏ qua %2$d thư mục đã có và có %3$d thư mục không thể ghi.', 'lx-landing'),
                    $created,
                    $already_exists,
                    $failed
                ),
            ]);
        }

        lx_security_scan_remove_issue_from_stored($issue_id);
        wp_send_json_success([
            'msg' => sprintf(__('Đã bổ sung %d tệp index.php để bảo vệ các thư mục.', 'lx-landing'), $created),
        ]);
    } elseif ($fix_type === 'add_directory_index') {
        $results = get_option('lx_security_scan_results', []);
        $target_directory = '';

        foreach ($results as $result) {
            if (($result['id'] ?? '') === $issue_id && ($result['quick_fix'] ?? '') === 'add_directory_index') {
                $target_directory = $result['directory_path'] ?? '';
                break;
            }
        }

        $target_directory = $target_directory ? realpath($target_directory) : false;
        if (!$target_directory || !is_dir($target_directory) || !lx_security_scan_is_protected_directory($target_directory)) {
            wp_send_json_error(['msg' => __('Thư mục cần bảo vệ không hợp lệ hoặc không còn tồn tại.', 'lx-landing')]);
        }

        $index_path = trailingslashit($target_directory) . 'index.php';
        if (file_exists($index_path)) {
            lx_security_scan_remove_issue_from_stored($issue_id);
            wp_send_json_success(['msg' => __('Thư mục này đã có tệp index.php.', 'lx-landing')]);
        }

        $content = "<?php\n// Silence is golden.\n";
        if (@file_put_contents($index_path, $content, LOCK_EX) !== false) {
            lx_security_scan_remove_issue_from_stored($issue_id);
            wp_send_json_success(['msg' => __('Đã bổ sung tệp index.php để ngăn duyệt cấu trúc thư mục.', 'lx-landing')]);
        }

        wp_send_json_error(['msg' => __('Không thể tạo tệp index.php. Vui lòng kiểm tra quyền ghi của thư mục.', 'lx-landing')]);
    } elseif ($fix_type === 'delete_debug_log') {
        $log_file = WP_CONTENT_DIR . '/debug.log';
        $content_dir = realpath(WP_CONTENT_DIR);
        $real_log_file = realpath($log_file);

        if (!$real_log_file || !$content_dir || strpos(wp_normalize_path($real_log_file), wp_normalize_path($content_dir) . '/') !== 0) {
            lx_security_scan_remove_issue_from_stored($issue_id);
            wp_send_json_success(['msg' => __('Tệp debug.log không còn tồn tại.', 'lx-landing')]);
        }

        if (!is_writable($real_log_file)) {
            @chmod($real_log_file, 0664);
        }

        clearstatcache(true, $real_log_file);
        if (@unlink($real_log_file)) {
            lx_security_scan_remove_issue_from_stored($issue_id);
            wp_send_json_success(['msg' => __('Đã xóa tệp debug.log thành công!', 'lx-landing')]);
        }

        if (@file_put_contents($real_log_file, '', LOCK_EX) !== false) {
            lx_security_scan_remove_issue_from_stored($issue_id);
            wp_send_json_success(['msg' => __('Không thể xóa vật lý vì máy chủ đang giữ tệp, nhưng đã làm trống debug.log. Nếu WP_DEBUG_LOG còn bật, WordPress có thể tự tạo lại tệp này.', 'lx-landing')]);
        }

        wp_send_json_error(['msg' => __('Không thể xóa hoặc làm trống tệp debug.log. Vui lòng kiểm tra quyền ghi của wp-content/debug.log.', 'lx-landing')]);
    } elseif ($fix_type === 'disable_wp_debug') {
        $config_file = ABSPATH . 'wp-config.php';
        if (!file_exists($config_file)) {
            $parent_config = dirname(ABSPATH) . '/wp-config.php';
            if (file_exists($parent_config)) {
                $config_file = $parent_config;
            }
        }

        if (!file_exists($config_file) || !is_readable($config_file)) {
            wp_send_json_error(['msg' => __('Không tìm thấy hoặc không đọc được wp-config.php.', 'lx-landing')]);
        }

        if (!is_writable($config_file)) {
            @chmod($config_file, 0664);
        }

        if (!is_writable($config_file)) {
            wp_send_json_error(['msg' => __('wp-config.php hiện không cho phép ghi. Vui lòng tắt WP_DEBUG thủ công trong tệp này.', 'lx-landing')]);
        }

        $config = file_get_contents($config_file);
        if ($config === false) {
            wp_send_json_error(['msg' => __('Không thể đọc nội dung wp-config.php.', 'lx-landing')]);
        }

        $replacements = [
            'WP_DEBUG'         => 'false',
            'WP_DEBUG_LOG'     => 'false',
            'WP_DEBUG_DISPLAY' => 'false',
            'SCRIPT_DEBUG'     => 'false',
        ];

        foreach ($replacements as $constant => $value) {
            $pattern = "/define\s*\(\s*(['\"])" . preg_quote($constant, '/') . "\\1\s*,\s*[^)]*\)\s*;/i";
            $line = "define( '" . $constant . "', " . $value . " );";
            if (preg_match($pattern, $config)) {
                $config = preg_replace($pattern, $line, $config);
            } elseif ($constant === 'WP_DEBUG') {
                $config = preg_replace("/\/\*\s*That's all, stop editing!.*?\*\//i", $line . "\n\n$0", $config, 1);
            }
        }

        if (@file_put_contents($config_file, $config, LOCK_EX) === false) {
            wp_send_json_error(['msg' => __('Không thể ghi lại wp-config.php.', 'lx-landing')]);
        }

        $log_file = WP_CONTENT_DIR . '/debug.log';
        if (file_exists($log_file)) {
            @unlink($log_file);
            if (file_exists($log_file)) {
                @file_put_contents($log_file, '', LOCK_EX);
            }
        }

        lx_security_scan_remove_issue_from_stored($issue_id);
        lx_security_scan_remove_issue_from_stored('public_file_debug_log');
        wp_send_json_success(['msg' => __('Đã tắt WP_DEBUG/WP_DEBUG_LOG trong wp-config.php và xử lý debug.log.', 'lx-landing')]);
    } elseif ($fix_type === 'disable_registration') {
        update_option('users_can_register', '0');
        lx_security_scan_remove_issue_from_stored($issue_id);
        wp_send_json_success(['msg' => __('Đã tắt tính năng cho phép thành viên tự do đăng ký!', 'lx-landing')]);
    } elseif ($fix_type === 'enable_cerber_antispam') {
        $cfg = get_option('cerber_configuration', []);
        if (is_array($cfg)) {
            $cfg['botscomm'] = 1;
            $cfg['botsreg']  = 1;
            $cfg['botsany']  = 1;
            $cfg['spamcomm'] = 1;
            update_option('cerber_configuration', $cfg);
        }
        lx_security_scan_remove_issue_from_stored($issue_id);
        wp_send_json_success(['msg' => __('Đã kích hoạt toàn bộ công cụ chống Spam Bot của WP Cerber thành công!', 'lx-landing')]);
    } elseif ($fix_type === 'enable_cerber_lab') {
        $cfg = get_option('cerber_configuration', []);
        if (is_array($cfg)) {
            $cfg['cerberlab'] = 1;
            update_option('cerber_configuration', $cfg);
        }
        lx_security_scan_remove_issue_from_stored($issue_id);
        wp_send_json_success(['msg' => __('Đã bật mạng lưới tình báo đám mây Cerber Lab thành công!', 'lx-landing')]);
    } else {
        wp_send_json_error(['msg' => __('Hành động khắc phục không hợp lệ.', 'lx-landing')]);
    }
}
add_action('wp_ajax_lx_security_scan_quick_fix', 'lx_security_scan_ajax_quick_fix');

/**
 * AJAX: Cập nhật trực tiếp Plugin tại chỗ qua WordPress Plugin_Upgrader API
 */
function lx_security_scan_ajax_update_plugin()
{
    if (!current_user_can('update_plugins')) {
        wp_send_json_error(['msg' => __('Bạn không có quyền hạn cập nhật plugin trên hệ thống.', 'lx-landing')]);
    }
    check_ajax_referer('lx_security_scan_nonce', 'nonce');

    $plugin_file = isset($_POST['plugin_file']) ? sanitize_text_field($_POST['plugin_file']) : '';
    $issue_id    = isset($_POST['issue_id']) ? sanitize_text_field($_POST['issue_id']) : '';

    if (empty($plugin_file)) {
        wp_send_json_error(['msg' => __('Tệp định danh plugin không hợp lệ.', 'lx-landing')]);
    }

    require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/misc.php';

    // Tạo skin im lặng không in HTML trực tiếp ra luồng AJAX
    $skin = new Automatic_Upgrader_Skin();
    $upgrader = new Plugin_Upgrader($skin);

    // Kích hoạt nâng cấp
    $result = $upgrader->upgrade($plugin_file);

    if (is_wp_error($result)) {
        wp_send_json_error(['msg' => $result->get_error_message()]);
    } elseif ($result === false) {
        $errors = $skin->get_errors();
        $msg = !empty($errors) && is_wp_error($errors) ? $errors->get_error_message() : __('Không thể nâng cấp plugin (có thể do thiếu gói cài đặt tự động từ nhà phát hành).', 'lx-landing');
        wp_send_json_error(['msg' => $msg]);
    }

    // Xóa vấn đề khỏi danh sách kết quả quét đã lưu
    if (!empty($issue_id)) {
        lx_security_scan_remove_issue_from_stored($issue_id);
    }

    // Làm mới danh sách cập nhật của WordPress
    wp_update_plugins();

    wp_send_json_success(['msg' => __('Đã cập nhật plugin thành công lên phiên bản mới nhất!', 'lx-landing')]);
}
add_action('wp_ajax_lx_security_scan_update_plugin', 'lx_security_scan_ajax_update_plugin');

/**
 * AJAX: Cập nhật trực tiếp WordPress Core tại chỗ qua Core_Upgrader API
 */
function lx_security_scan_ajax_update_core()
{
    if (!current_user_can('update_core')) {
        wp_send_json_error(['msg' => __('Bạn không có quyền nâng cấp phiên bản WordPress Core.', 'lx-landing')]);
    }
    check_ajax_referer('lx_security_scan_nonce', 'nonce');

    $issue_id = isset($_POST['issue_id']) ? sanitize_text_field($_POST['issue_id']) : '';

    require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/misc.php';
    require_once ABSPATH . 'wp-admin/includes/update.php';

    wp_version_check();
    $core_updates = get_core_updates();
    if (empty($core_updates) || !isset($core_updates[0]->response) || $core_updates[0]->response !== 'upgrade') {
        wp_send_json_error(['msg' => __('Không tìm thấy gói cập nhật WordPress Core khả dụng.', 'lx-landing')]);
    }

    $skin = new Automatic_Upgrader_Skin();
    $upgrader = new Core_Upgrader($skin);

    // Tiến hành nâng cấp WordPress Core
    $result = $upgrader->upgrade($core_updates[0]);

    if (is_wp_error($result)) {
        wp_send_json_error(['msg' => $result->get_error_message()]);
    } elseif ($result === false) {
        $errors = $skin->get_errors();
        $msg = !empty($errors) && is_wp_error($errors) ? $errors->get_error_message() : __('Nâng cấp WordPress Core không thành công.', 'lx-landing');
        wp_send_json_error(['msg' => $msg]);
    }

    // Xóa vấn đề khỏi danh sách kết quả quét đã lưu
    if (!empty($issue_id)) {
        lx_security_scan_remove_issue_from_stored($issue_id);
    }

    // Làm mới danh sách cập nhật core
    wp_version_check();

    wp_send_json_success(['msg' => __('Đã nâng cấp WordPress Core thành công lên phiên bản mới nhất!', 'lx-landing')]);
}
add_action('wp_ajax_lx_security_scan_update_core', 'lx_security_scan_ajax_update_core');

/**
 * Helper: Trích xuất dữ liệu bảo mật từ WP Cerber Security
 */
function lx_security_scan_get_cerber_insights()
{
    global $wpdb;

    $cerber_installed = defined('CERBER_VER') || file_exists(WP_PLUGIN_DIR . '/wp-cerber/wp-cerber.php');
    $log_table = $wpdb->get_var("SHOW TABLES LIKE 'cerber_log'") ?: $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}cerber_log'");
    $blocks_table = $wpdb->get_var("SHOW TABLES LIKE 'cerber_blocks'") ?: $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}cerber_blocks'");
    $acl_table = $wpdb->get_var("SHOW TABLES LIKE 'cerber_acl'") ?: $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}cerber_acl'");
    $traffic_table = $wpdb->get_var("SHOW TABLES LIKE 'cerber_traffic'") ?: $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}cerber_traffic'");

    $cfg = get_option('cerber_configuration', []);
    if (!is_array($cfg)) {
        $cfg = [];
    }

    $spam_count = 0;
    $lockouts_count = 0;
    if ($log_table) {
        $spam_count = intval($wpdb->get_var("SELECT COUNT(*) FROM {$log_table} WHERE activity IN (15, 16, 17)"));
        $lockouts_count = intval($wpdb->get_var("SELECT COUNT(*) FROM {$log_table} WHERE activity IN (10, 11)"));
    }

    $active_blocks_count = 0;
    if ($blocks_table) {
        $active_blocks_count = intval($wpdb->get_var("SELECT COUNT(*) FROM {$blocks_table}"));
    }

    $blacklisted_ips = 0;
    $whitelisted_ips = 0;
    if ($acl_table) {
        $blacklisted_ips = intval($wpdb->get_var("SELECT COUNT(*) FROM {$acl_table} WHERE tag = 'B'"));
        $whitelisted_ips = intval($wpdb->get_var("SELECT COUNT(*) FROM {$acl_table} WHERE tag = 'W'"));
    }

    $bots_traffic_count = 0;
    if ($traffic_table) {
        $bots_traffic_count = intval($wpdb->get_var("SELECT COUNT(*) FROM {$traffic_table} WHERE is_bot = 1"));
    }

    return [
        'is_available'        => $cerber_installed || !empty($log_table),
        'config'              => $cfg,
        'spam_count'          => $spam_count,
        'lockouts_count'      => $lockouts_count,
        'active_blocks_count' => $active_blocks_count,
        'blacklisted_ips'     => $blacklisted_ips,
        'whitelisted_ips'     => $whitelisted_ips,
        'bots_traffic_count'  => $bots_traffic_count,
        'botscomm'            => isset($cfg['botscomm']) ? intval($cfg['botscomm']) : 0,
        'botsreg'             => isset($cfg['botsreg']) ? intval($cfg['botsreg']) : 0,
        'botsany'             => isset($cfg['botsany']) ? intval($cfg['botsany']) : 0,
        'citadel_on'          => isset($cfg['citadel_on']) ? intval($cfg['citadel_on']) : 0,
        'cerberlab'           => isset($cfg['cerberlab']) ? intval($cfg['cerberlab']) : 0,
    ];
}

/**
 * Helper: Xóa 1 issue khỏi DB kết quả lưu trữ
 */
function lx_security_scan_remove_issue_from_stored($issue_id)
{
    $results = get_option('lx_security_scan_results', []);
    if (!is_array($results)) {
        return;
    }
    $filtered = [];
    foreach ($results as $item) {
        if (isset($item['id']) && $item['id'] === $issue_id) {
            continue;
        }
        $filtered[] = $item;
    }
    update_option('lx_security_scan_results', $filtered);
}

// ─────────────────────────────────────────────────────────────────────────────
// STAGE SCANNERS IMPLEMENTATION (11/11 STAGES - ĐÃ MỞ KHÓA TOÀN BỘ TÍNH NĂNG PRO)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Stage Pro 1: Spamvertising Checks (Kiểm tra chiến dịch phát tán Spamvertising, SPF/DMARC & WP Cerber Anti-Spam)
 */
function lx_security_scan_stage_spamvertising()
{
    $issues = [];
    $logs   = [];

    $domain = parse_url(home_url(), PHP_URL_HOST);
    $logs[] = ['msg' => 'Rà soát nguy cơ bị lợi dụng phát tán Spamvertising đối với tên miền ' . $domain . '...', 'type' => 'info'];

    $is_local_domain = in_array($domain, ['localhost', '127.0.0.1', '::1']) || preg_match('/\.(local|test|dev|internal)$/i', $domain);

    // 1. Kiểm tra bản ghi SPF và DMARC trong DNS
    $spf_found   = false;
    $dmarc_found = false;

    if (!$is_local_domain && function_exists('dns_get_record')) {
        $txt_records = @dns_get_record($domain, DNS_TXT);
        if (is_array($txt_records)) {
            foreach ($txt_records as $rec) {
                if (isset($rec['txt']) && stripos($rec['txt'], 'v=spf1') !== false) {
                    $spf_found = true;
                }
            }
        }

        $dmarc_records = @dns_get_record('_dmarc.' . $domain, DNS_TXT);
        if (is_array($dmarc_records)) {
            foreach ($dmarc_records as $rec) {
                if (isset($rec['txt']) && stripos($rec['txt'], 'v=DMARC1') !== false) {
                    $dmarc_found = true;
                }
            }
        }

        if (!$spf_found) {
            $issues[] = [
                'id'       => 'spamvertising_missing_spf',
                'severity' => 'warning',
                'category' => 'Spamvertising',
                'title'    => __('Tên miền thiếu bản ghi SPF (Nguy cơ bị giả mạo Spamvertising)', 'lx-landing'),
                'location' => 'DNS TXT: ' . $domain,
                'desc'     => __('Không có bản ghi SPF, kẻ phát tán thư rác có thể mạo danh tên miền của bạn để gửi hàng triệu email lừa đảo (Spamvertising), khiến tên miền bị các bộ lọc thư hủy hoại uy tín.', 'lx-landing'),
                'solution' => __('Cấu hình bản ghi TXT `v=spf1 ... ~all` tại nhà quản lý DNS tên miền của bạn.', 'lx-landing'),
            ];
            $logs[] = ['msg' => 'Cảnh báo: Tên miền chưa cấu hình bản ghi bảo vệ SPF!', 'type' => 'warn'];
        } else {
            $logs[] = ['msg' => 'Bản ghi SPF hợp lệ đã được thiết lập bảo vệ tên miền khỏi giả mạo email.', 'type' => 'ok'];
        }
    } else {
        $logs[] = ['msg' => 'Môi trường phát triển nội bộ (' . $domain . '): Bỏ qua kiểm tra DNS công khai.', 'type' => 'info'];
    }

    // 2. Rà soát xem có đoạn mã nào gọi hàm mail() thô trái phép hoặc gửi mail spam ẩn trong theme không
    $logs[] = ['msg' => 'Rà soát các script gửi thư rác tự động ngầm (Mass Mailer scripts)...', 'type' => 'info'];
    $theme_dir = get_stylesheet_directory();
    $php_files = lx_security_scan_find_files_by_extensions($theme_dir, ['php'], 100);
    $mailer_found = false;

    foreach ($php_files as $f) {
        $c = @file_get_contents($f);
        if ($c && preg_match('/(?:mail\s*\([^)]*base64_decode|function\s+smtp_send_mass)/i', $c)) {
            $mailer_found = true;
            $issues[] = [
                'id'              => 'spamvertising_mailer_' . md5($f),
                'severity'        => 'critical',
                'category'        => 'Spamvertising',
                'title'           => __('Phát hiện công cụ gửi thư rác ngầm (Mass Mailer)', 'lx-landing'),
                'location'        => str_replace(ABSPATH, '', $f),
                'desc'            => __('Tệp này chứa đoạn mã gửi thư hàng loạt có dấu hiệu mã độc lén phát tán email rác từ máy chủ.', 'lx-landing'),
                'solution'        => __('Xóa hoặc cô lập tệp tin ngay lập tức.', 'lx-landing'),
                'snippet'         => substr($c, 0, 300),
                'file_path'       => $f,
                'can_delete_file' => false,
            ];
            $logs[] = ['msg' => 'Báo động: Phát hiện script gửi thư rác trong ' . basename($f), 'type' => 'crit'];
        }
    }

    if (!$mailer_found) {
        $logs[] = ['msg' => 'Không phát hiện công cụ gửi thư rác ngầm nào trong mã nguồn giao diện.', 'type' => 'ok'];
    }

    // 3. Tích hợp dữ liệu bảo mật từ WP Cerber (Anti-Spam & Bot Inspection)
    $cerber = lx_security_scan_get_cerber_insights();
    if ($cerber['is_available']) {
        $logs[] = ['msg' => 'Tích hợp WP Cerber: Đang phân tích động cơ bảo vệ chống Spam bot...', 'type' => 'info'];

        if ($cerber['botsany'] === 0 || $cerber['botscomm'] === 0) {
            $issues[] = [
                'id'        => 'cerber_antispam_disabled',
                'severity'  => 'warning',
                'category'  => 'Spamvertising / WP Cerber',
                'title'     => __('Chưa kích hoạt cơ chế chống Spam bot của WP Cerber (Nguy cơ Spamvertising)', 'lx-landing'),
                'location'  => 'WP Cerber -> Antispam Engine',
                'desc'      => __('Hệ thống WP Cerber đang hoạt động nhưng tính năng Bot Detection Engine cho Form và Bình luận đang bị tắt. Kẻ xấu có thể dùng bot tự động gửi hàng triệu form rác để phát tán mã độc hoặc backlink SEO đen.', 'lx-landing'),
                'solution'  => __('Kích hoạt tính năng Anti-spam query inspection trong WP Cerber hoặc bấm "Khắc phục tự động" để bật ngay.', 'lx-landing'),
                'quick_fix' => 'enable_cerber_antispam',
            ];
            $logs[] = ['msg' => 'Cảnh báo: Tính năng chống Spam bot cho Form/Comment của WP Cerber đang bị tắt!', 'type' => 'warn'];
        } else {
            $logs[] = ['msg' => 'WP Cerber Anti-Spam Engine: Đang bảo vệ và chặn bot spam Form/Bình luận.', 'type' => 'ok'];
        }

        if ($cerber['spam_count'] > 0) {
            $logs[] = ['msg' => 'WP Cerber Log: Đã phát hiện và ngăn chặn thành công ' . $cerber['spam_count'] . ' đợt gửi spam độc hại.', 'type' => 'ok'];
        } else {
            $logs[] = ['msg' => 'WP Cerber Log: Chưa ghi nhận cuộc tấn công spam form nguy hại nào đang xảy ra.', 'type' => 'ok'];
        }
    }

    return ['issues' => $issues, 'logs' => $logs];
}

/**
 * Stage Pro 2: Spam Check (Kiểm tra IP máy chủ phát tán Spam qua DNSBL/RBL & WP Cerber IP Lockouts)
 */
function lx_security_scan_stage_spam_ip()
{
    $issues = [];
    $logs   = [];

    $domain = parse_url(home_url(), PHP_URL_HOST);
    $server_ip = isset($_SERVER['SERVER_ADDR']) && filter_var($_SERVER['SERVER_ADDR'], FILTER_VALIDATE_IP)
        ? $_SERVER['SERVER_ADDR']
        : gethostbyname($domain);

    $logs[] = ['msg' => 'Kiểm tra IP máy chủ (' . $server_ip . ') trong các hệ thống Danh sách Đen (DNSBL Spam Lists)...', 'type' => 'info'];

    $is_local_ip = in_array($server_ip, ['127.0.0.1', '::1']) || strpos($server_ip, '192.168.') === 0 || strpos($server_ip, '10.') === 0 || strpos($server_ip, '172.') === 0;

    if (!filter_var($server_ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || $is_local_ip) {
        $logs[] = ['msg' => 'IP máy chủ là mạng nội bộ (' . $server_ip . '). Khai thác thêm dữ liệu bảo vệ IP từ WP Cerber...', 'type' => 'info'];
    } else {
        // Đảo ngược IP: 1.2.3.4 -> 4.3.2.1
        $ip_parts = explode('.', $server_ip);
        $reversed_ip = implode('.', array_reverse($ip_parts));

        $blacklists = [
            'zen.spamhaus.org'        => 'Spamhaus Zen (Spam, Exploits, Policy)',
            'bl.spamcop.net'          => 'SpamCop Blocking List',
            'b.barracudacentral.org'  => 'Barracuda Reputation Network',
        ];

        $listed_count = 0;
        foreach ($blacklists as $dnsbl => $name) {
            $query = $reversed_ip . '.' . $dnsbl;
            $result = @gethostbyname($query);

            if ($result !== $query && strpos($result, '127.') === 0) {
                $listed_count++;
                $issues[] = [
                    'id'       => 'spam_ip_' . md5($dnsbl),
                    'severity' => 'critical',
                    'category' => 'Danh sách đen IP',
                    'title'    => __('IP máy chủ bị đưa vào danh sách đen phát tán Spam: ' . $name, 'lx-landing'),
                    'location' => $server_ip . ' (' . $dnsbl . ')',
                    'desc'     => __('Địa chỉ IP của website đang bị các tổ chức bảo mật quốc tế đánh dấu là nguồn phát tán thư rác hoặc mã độc.', 'lx-landing'),
                    'solution' => __('Liên hệ nhà cung cấp dịch vụ máy chủ/hosting để yêu cầu gỡ bỏ IP khỏi ' . $name . ' hoặc đổi địa chỉ IP sạch.', 'lx-landing'),
                ];
                $logs[] = ['msg' => 'CẢNH BÁO: IP ' . $server_ip . ' bị liệt vào danh sách đen ' . $name . '!', 'type' => 'crit'];
            }
        }

        if ($listed_count === 0) {
            $logs[] = ['msg' => 'IP máy chủ (' . $server_ip . ') sạch, không bị blacklist bởi Spamhaus, SpamCop hay Barracuda.', 'type' => 'ok'];
        }
    }

    // Tích hợp dữ liệu IP từ WP Cerber (cerber_blocks & cerber_log)
    $cerber = lx_security_scan_get_cerber_insights();
    if ($cerber['is_available']) {
        $logs[] = ['msg' => 'Tích hợp WP Cerber: Quét dữ liệu khóa IP vi phạm (Lockouts) và tường lửa...', 'type' => 'info'];

        if ($cerber['lockouts_count'] > 0) {
            $logs[] = ['msg' => 'WP Cerber: Ghi nhận tổng cộng ' . $cerber['lockouts_count'] . ' lần khóa IP vi phạm (Lockouts) do dò quét mật khẩu.', 'type' => 'ok'];
        }

        if ($cerber['active_blocks_count'] > 0) {
            $issues[] = [
                'id'       => 'cerber_active_blocks',
                'severity' => 'notice',
                'category' => 'Danh sách đen IP',
                'title'    => __('WP Cerber đang chặn ' . $cerber['active_blocks_count'] . ' địa chỉ IP tấn công vào website', 'lx-landing'),
                'location' => 'Bảng dữ liệu cerber_blocks',
                'desc'     => __('Hệ thống tường lửa WP Cerber đã tự động khóa và cách ly ' . $cerber['active_blocks_count'] . ' địa chỉ IP đang cố tình dò quét cổng hoặc đăng nhập trái phép.', 'lx-landing'),
                'solution' => __('Xem chi tiết danh sách IP đang bị khóa tại menu "LX Cerber -> Khóa (Lockouts)".', 'lx-landing'),
            ];
            $logs[] = ['msg' => 'WP Cerber: Đang có ' . $cerber['active_blocks_count'] . ' IP độc hại bị chặn trực tiếp bởi tường lửa.', 'type' => 'warn'];
        } else {
            $logs[] = ['msg' => 'WP Cerber: Không có IP nào đang bị khóa khẩn cấp trong bảng blocks.', 'type' => 'ok'];
        }

        if ($cerber['citadel_on'] === 1) {
            $logs[] = ['msg' => 'WP Cerber Citadel Mode: Chế độ phòng thủ nâng cao đang được bật sẵn sàng.', 'type' => 'ok'];
        }
    }

    return ['issues' => $issues, 'logs' => $logs];
}

/**
 * Stage Pro 3: Blocklist Check (Kiểm tra tên miền trên Spamhaus DBL, Google Safe Browsing & WP Cerber ACL)
 */
function lx_security_scan_stage_blocklist()
{
    $issues = [];
    $logs   = [];

    $domain = parse_url(home_url(), PHP_URL_HOST);
    $logs[] = ['msg' => 'Kiểm tra tên miền ' . $domain . ' trên các tổ chức Danh sách đen Domain (Domain Blocklist / Safe Browsing)...', 'type' => 'info'];

    $is_local_domain = in_array($domain, ['localhost', '127.0.0.1', '::1']) || preg_match('/\.(local|test|dev|internal)$/i', $domain);

    if (!$is_local_domain) {
        // 1. Kiểm tra Spamhaus DBL (Domain Blocklist)
        $dbl_query = $domain . '.dbl.spamhaus.org';
        $result = @gethostbyname($dbl_query);

        if ($result !== $dbl_query && strpos($result, '127.') === 0) {
            $issues[] = [
                'id'       => 'blocklist_spamhaus_dbl',
                'severity' => 'critical',
                'category' => 'Domain Blocklist',
                'title'    => __('Tên miền website bị liệt vào danh sách đen Spamhaus DBL', 'lx-landing'),
                'location' => $domain . ' -> dbl.spamhaus.org',
                'desc'     => __('Tên miền của bạn đang bị đánh dấu là phát tán lừa đảo (phishing), botnet hoặc phần mềm độc hại.', 'lx-landing'),
                'solution' => __('Truy cập https://check.spamhaus.org/ để kiểm tra chi tiết và gửi yêu cầu gỡ bỏ tên miền.', 'lx-landing'),
            ];
            $logs[] = ['msg' => 'BÁO ĐỘNG ĐỎ: Tên miền bị liệt vào Spamhaus Domain Blocklist!', 'type' => 'crit'];
        } else {
            $logs[] = ['msg' => 'Tên miền ' . $domain . ' hoàn toàn sạch trên Spamhaus DBL.', 'type' => 'ok'];
        }

        // 2. Kiểm tra Google Safe Browsing Transparency report
        $response = wp_remote_get('https://transparencyreport.google.com/safe-browsing/search?url=' . urlencode($domain), [
            'timeout'    => 8,
            'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
        ]);

        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
            $body = wp_remote_retrieve_body($response);
            if (stripos($body, 'unsafe') !== false && stripos($body, 'malware') !== false) {
                $issues[] = [
                    'id'       => 'blocklist_google_safebrowsing',
                    'severity' => 'critical',
                    'category' => 'Domain Blocklist',
                    'title'    => __('Tên miền có thể đang bị Google Safe Browsing cảnh báo nguy hiểm', 'lx-landing'),
                    'location' => $domain,
                    'desc'     => __('Google có thể đang hiển thị màn hình đỏ cảnh báo người dùng khi truy cập vào website của bạn.', 'lx-landing'),
                    'solution' => __('Kiểm tra Google Search Console mục "Vấn đề bảo mật" và yêu cầu Google xem xét lại.', 'lx-landing'),
                ];
                $logs[] = ['msg' => 'Cảnh báo: Google Safe Browsing phát hiện dấu hiệu bất thường trên tên miền.', 'type' => 'crit'];
            } else {
                $logs[] = ['msg' => 'Trạng thái Google Safe Browsing: Tên miền không bị khóa.', 'type' => 'ok'];
            }
        } else {
            $logs[] = ['msg' => 'Hoàn tất kiểm tra danh sách đen tên miền.', 'type' => 'ok'];
        }
    } else {
        $logs[] = ['msg' => 'Môi trường localhost (' . $domain . '): Khai thác danh sách kiểm soát truy cập (Access List) từ WP Cerber...', 'type' => 'info'];
    }

    // 3. Tích hợp dữ liệu kiểm soát Access List từ WP Cerber (cerber_acl & cerberlab)
    $cerber = lx_security_scan_get_cerber_insights();
    if ($cerber['is_available']) {
        $logs[] = ['msg' => 'Tích hợp WP Cerber: Kiểm tra Danh sách Đen nội bộ (cerber_acl) và Cerber Lab Intelligence...', 'type' => 'info'];

        $logs[] = ['msg' => 'WP Cerber ACL: Đang quản lý ' . $cerber['blacklisted_ips'] . ' IP/dải mạng trong Danh sách Đen và ' . $cerber['whitelisted_ips'] . ' IP trong Danh sách Trắng.', 'type' => 'ok'];

        if ($cerber['cerberlab'] === 0) {
            $issues[] = [
                'id'        => 'cerber_lab_disabled',
                'severity'  => 'notice',
                'category'  => 'Domain Blocklist',
                'title'     => __('Chưa kết nối mạng lưới tình báo đám mây Cerber Lab (Global Blocklist Intelligence)', 'lx-landing'),
                'location'  => 'WP Cerber -> Main Settings -> Cerber Lab',
                'desc'      => __('Cerber Lab giúp website đồng bộ dữ liệu IP độc hại và botnet thời gian thực từ mạng lưới bảo mật toàn cầu của WP Cerber.', 'lx-landing'),
                'solution'  => __('Bật tính năng "Cerber Lab" trong cài đặt WP Cerber hoặc bấm "Khắc phục tự động".', 'lx-landing'),
                'quick_fix' => 'enable_cerber_lab',
            ];
            $logs[] = ['msg' => 'Khuyến nghị: Nên bật Cerber Lab để cập nhật danh sách đen IP toàn cầu tự động.', 'type' => 'warn'];
        } else {
            $logs[] = ['msg' => 'Cerber Lab Cloud Intelligence: Đang kết nối và đồng bộ dữ liệu đe dọa toàn cầu.', 'type' => 'ok'];
        }
    }

    return ['issues' => $issues, 'logs' => $logs];
}

/**
 * Stage 4: Kiểm tra máy chủ & Môi trường PHP (Server State)
 */
function lx_security_scan_stage_server()
{
    $issues = [];
    $logs   = [];

    // PHP Version
    $php_version = phpversion();
    $logs[] = ['msg' => 'Kiểm tra phiên bản PHP hiện tại: ' . $php_version, 'type' => 'info'];
    if (version_compare($php_version, '7.4', '<')) {
        $issues[] = [
            'id'       => 'php_version_eol',
            'severity' => 'critical',
            'category' => 'Máy chủ',
            'title'    => __('Phiên bản PHP đã lỗi thời và không còn nhận bản vá bảo mật', 'lx-landing'),
            'location' => 'PHP ' . $php_version,
            'desc'     => __('Website đang chạy trên phiên bản PHP quá cũ, chứa nhiều lỗ hổng thực thi mã từ xa nguy hiểm.', 'lx-landing'),
            'solution' => __('Liên hệ nhà cung cấp Hosting để nâng cấp lên PHP 7.4 trở lên (khuyến nghị PHP 8.1+).', 'lx-landing'),
        ];
        $logs[] = ['msg' => 'Phiên bản PHP ' . $php_version . ' đã hết vòng đời hỗ trợ!', 'type' => 'crit'];
    } elseif (version_compare($php_version, '8.0', '<')) {
        $issues[] = [
            'id'       => 'php_version_notice',
            'severity' => 'notice',
            'category' => 'Máy chủ',
            'title'    => __('Khuyến nghị nâng cấp lên PHP 8.x', 'lx-landing'),
            'location' => 'PHP ' . $php_version,
            'desc'     => __('Phiên bản PHP 7.x đã ngừng nhận hỗ trợ chính thức. PHP 8.x mang lại hiệu năng cao và bảo mật vượt trội hơn.', 'lx-landing'),
            'solution' => __('Nâng cấp lên PHP 8.1 hoặc PHP 8.2 khi có thể.', 'lx-landing'),
        ];
        $logs[] = ['msg' => 'PHP 7.4 đang hoạt động tốt nhưng khuyến nghị nâng cấp PHP 8.x.', 'type' => 'ok'];
    } else {
        $logs[] = ['msg' => 'Phiên bản PHP đạt chuẩn an toàn: ' . $php_version, 'type' => 'ok'];
    }

    // Memory Limit
    $memory_limit = ini_get('memory_limit');
    $logs[] = ['msg' => 'Giới hạn RAM máy chủ (memory_limit): ' . $memory_limit, 'type' => 'info'];
    $mem_bytes = wp_convert_hr_to_bytes($memory_limit);
    if ($mem_bytes > 0 && $mem_bytes < 128 * 1024 * 1024) {
        $issues[] = [
            'id'       => 'server_memory_low',
            'severity' => 'notice',
            'category' => 'Máy chủ',
            'title'    => __('Giới hạn bộ nhớ RAM PHP thấp hơn 128MB', 'lx-landing'),
            'location' => 'memory_limit = ' . $memory_limit,
            'desc'     => __('Bộ nhớ RAM dưới 128MB có thể khiến website bị quá tải hoặc treo khi quét bảo mật và xử lý tác vụ nền.', 'lx-landing'),
            'solution' => __('Tăng memory_limit lên tối thiểu 256M trong php.ini hoặc wp-config.php.', 'lx-landing'),
        ];
    }

    // SSL / HTTPS
    $is_ssl = is_ssl();
    $site_host = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
    $is_localhost = $site_host === 'localhost'
        || $site_host === '::1'
        || preg_match('/^127(?:\.\d{1,3}){3}$/', $site_host);

    if ($is_localhost) {
        $logs[] = ['msg' => 'Bỏ qua kiểm tra HTTPS vì website đang chạy trên localhost (' . $site_host . ').', 'type' => 'info'];
    } elseif (!$is_ssl) {
        $issues[] = [
            'id'       => 'server_ssl_inactive',
            'severity' => 'warning',
            'category' => 'Kết nối',
            'title'    => __('Trang web không chạy trên giao thức bảo mật HTTPS / SSL', 'lx-landing'),
            'location' => get_site_url(),
            'desc'     => __('Dữ liệu người dùng và mật khẩu đăng nhập gửi qua HTTP thường có nguy cơ bị nghe lén (Man-in-the-middle).', 'lx-landing'),
            'solution' => __('Kích hoạt chứng chỉ SSL và cài đặt chuyển hướng bắt buộc toàn bộ sang HTTPS.', 'lx-landing'),
        ];
        $logs[] = ['msg' => 'Cảnh báo: Website chưa kích hoạt SSL (HTTPS)!', 'type' => 'warn'];
    } else {
        $logs[] = ['msg' => 'Giao thức HTTPS / SSL đang hoạt động bảo mật.', 'type' => 'ok'];
    }

    // Display errors
    $display_errors = ini_get('display_errors');
    if ($display_errors && $display_errors !== '0' && strtolower($display_errors) !== 'off') {
        $issues[] = [
            'id'       => 'server_display_errors',
            'severity' => 'warning',
            'category' => 'Máy chủ',
            'title'    => __('Hiển thị lỗi PHP đang được bật (display_errors)', 'lx-landing'),
            'location' => 'php.ini -> display_errors',
            'desc'     => __('display_errors cho phép người dùng thấy các thông báo lỗi nội bộ, làm lộ đường dẫn tệp máy chủ và cấu trúc CSDL.', 'lx-landing'),
            'solution' => __('Thiết lập display_errors = Off trong php.ini hoặc đặt WP_DEBUG_DISPLAY = false trong wp-config.php.', 'lx-landing'),
        ];
        $logs[] = ['msg' => 'Cảnh báo: display_errors đang bật làm lộ thông tin hệ thống.', 'type' => 'warn'];
    }

    // Uploads execution protection (.htaccess check)
    $uploads = wp_upload_dir();
    $htaccess_uploads = $uploads['basedir'] . '/.htaccess';
    $logs[] = ['msg' => 'Kiểm tra bảo vệ thực thi mã trong thư mục wp-content/uploads/...', 'type' => 'info'];

    if (!file_exists($htaccess_uploads)) {
        $issues[] = [
            'id'        => 'uploads_no_htaccess',
            'severity'  => 'warning',
            'category'  => 'Uploads',
            'title'     => __('Thư mục Uploads chưa có tệp chặn thực thi tệp PHP (.htaccess)', 'lx-landing'),
            'location'  => $uploads['basedir'],
            'desc'      => __('Kẻ tấn công nếu khai thác được lỗi upload file có thể tải webshell vào uploads và kích hoạt thực thi trực tiếp.', 'lx-landing'),
            'solution'  => __('Tạo tệp .htaccess trong thư mục uploads để cấm hoàn toàn quyền thực thi tệp tin có đuôi .php.', 'lx-landing'),
            'quick_fix' => 'protect_uploads',
        ];
        $logs[] = ['msg' => 'Thư mục Uploads chưa có .htaccess ngăn chặn thực thi tệp tin PHP.', 'type' => 'warn'];
    } else {
        $logs[] = ['msg' => 'Đã phát hiện .htaccess bảo vệ trong thư mục Uploads.', 'type' => 'ok'];
    }

    // Kiểm tra Directory Listing (Duyệt danh sách tệp) trong uploads
    $uploads_test = wp_remote_get($uploads['baseurl'], ['timeout' => 5]);
    if (!is_wp_error($uploads_test) && wp_remote_retrieve_response_code($uploads_test) === 200) {
        $body = wp_remote_retrieve_body($uploads_test);
        if (stripos($body, 'Index of') !== false || stripos($body, '<title>Index of') !== false) {
            $issues[] = [
                'id'       => 'server_directory_listing',
                'severity' => 'warning',
                'category' => 'Máy chủ',
                'title'    => __('Thư mục Uploads đang bật chế độ duyệt danh sách tệp (Directory Listing)', 'lx-landing'),
                'location' => $uploads['baseurl'],
                'desc'     => __('Chế độ Directory Listing cho phép bất kỳ ai cũng có thể xem và tải về toàn bộ danh sách tệp tin media trong website.', 'lx-landing'),
                'solution' => __('Thêm chỉ thị `Options -Indexes` vào tệp .htaccess ở thư mục gốc website.', 'lx-landing'),
            ];
            $logs[] = ['msg' => 'Cảnh báo: Directory Listing đang bật trên thư mục uploads!', 'type' => 'warn'];
        }
    }

    // Kiểm tra đọc trực tiếp tệp wp-config.php từ web
    $config_test = wp_remote_get(home_url('/wp-config.php'), ['timeout' => 5]);
    if (!is_wp_error($config_test) && wp_remote_retrieve_response_code($config_test) === 200) {
        $body = wp_remote_retrieve_body($config_test);
        if (stripos($body, 'DB_NAME') !== false || stripos($body, 'DB_PASSWORD') !== false) {
            $issues[] = [
                'id'       => 'server_wp_config_readable',
                'severity' => 'critical',
                'category' => 'Máy chủ',
                'title'    => __('CỰC KỲ NGUY HIỂM: Tệp wp-config.php có thể đọc trực tiếp từ trình duyệt', 'lx-landing'),
                'location' => home_url('/wp-config.php'),
                'desc'     => __('Tệp wp-config.php không được trình thông dịch PHP xử lý mà trả về dạng văn bản thô, làm lộ hoàn toàn mật khẩu kết nối CSDL!', 'lx-landing'),
                'solution' => __('Kiểm tra ngay cấu hình máy chủ Web (Apache/Nginx/LiteSpeed) để cấm truy cập tệp cấu hình.', 'lx-landing'),
            ];
            $logs[] = ['msg' => 'BÁO ĐỘNG ĐỎ: Tệp wp-config.php bị đọc trực tiếp từ web!', 'type' => 'crit'];
        }
    }

    return ['issues' => $issues, 'logs' => $logs];
}

/**
 * Stage 2: Toàn vẹn WordPress Core (Wordfence Core File Integrity)
 */
function lx_security_scan_stage_core($scan_type)
{
    $issues = [];
    $logs   = [];

    global $wp_version;
    $locale = get_locale();

    $logs[] = ['msg' => 'Lấy danh sách mã băm Checksums chính thức từ WordPress.org cho v' . $wp_version . '...', 'type' => 'info'];

    $transient_key = 'lx_core_checksums_' . md5($wp_version . '_' . $locale);
    $checksums = get_transient($transient_key);

    if (empty($checksums)) {
        $api_url = 'https://api.wordpress.org/core/checksums/1.0/?version=' . $wp_version . '&locale=' . $locale;
        $response = wp_remote_get($api_url, ['timeout' => 15]);

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            // Fallback en_US
            $api_url = 'https://api.wordpress.org/core/checksums/1.0/?version=' . $wp_version . '&locale=en_US';
            $response = wp_remote_get($api_url, ['timeout' => 15]);
        }

        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
            $body = json_decode(wp_remote_retrieve_body($response), true);
            if (isset($body['checksums']) && is_array($body['checksums'])) {
                $checksums = $body['checksums'];
                set_transient($transient_key, $checksums, 12 * HOUR_IN_SECONDS);
            }
        }
    }

    if (empty($checksums)) {
        $logs[] = ['msg' => 'Không thể kết nối API WordPress.org lấy Checksums (máy chủ ngoại tuyến hoặc timeout). Bỏ qua so khớp core.', 'type' => 'warn'];
        return ['issues' => $issues, 'logs' => $logs];
    }

    $logs[] = ['msg' => 'Đã tải thành công ' . count($checksums) . ' mã băm tệp WordPress Core. Bắt đầu so khớp...', 'type' => 'info'];

    $scanned_count = 0;
    $modified_count = 0;
    $cleanup_excluded_count = 0;

    foreach ($checksums as $rel_file => $expected_hash) {
        // Bỏ qua wp-content
        if (strpos($rel_file, 'wp-content') === 0) {
            continue;
        }

        $full_path = ABSPATH . $rel_file;

        // Các tệp tài liệu này thuộc rule dọn dẹp Public Files. Nếu đã xóa chủ động,
        // không báo nhầm là WordPress Core bị thiếu và không đề nghị khôi phục lại.
        $extension = strtolower(pathinfo($rel_file, PATHINFO_EXTENSION));
        if (!file_exists($full_path) && in_array($extension, ['txt', 'html', 'md'], true)) {
            $cleanup_excluded_count++;
            continue;
        }

        $scanned_count++;

        if (!file_exists($full_path)) {
            // Tệp core bị thiếu
            $issues[] = [
                'id'            => 'core_missing_' . md5($rel_file),
                'severity'      => 'warning',
                'category'      => 'WP Core',
                'title'         => __('Tệp WordPress Core bị thiếu hoặc đã bị xóa', 'lx-landing'),
                'location'      => $rel_file,
                'desc'          => __('Tệp cốt lõi của WordPress không tồn tại trên máy chủ, có thể ảnh hưởng đến tính ổn định của hệ thống.', 'lx-landing'),
                'solution'      => __('Nhấn nút "Khôi phục tệp gốc WP.org" để tải lại tệp chuẩn từ kho lưu trữ chính thức.', 'lx-landing'),
                'can_restore_core' => true,
                'relative_path' => $rel_file,
            ];
            continue;
        }

        // Tính MD5
        $actual_hash = md5_file($full_path);
        if ($actual_hash !== $expected_hash) {
            $modified_count++;
            $issues[] = [
                'id'            => 'core_modified_' . md5($rel_file),
                'severity'      => 'critical',
                'category'      => 'WP Core',
                'title'         => __('Tệp cốt lõi WordPress Core đã bị chỉnh sửa (MD5 sai lệch)', 'lx-landing'),
                'location'      => $rel_file,
                'desc'          => __('Nội dung của tệp không khớp với phiên bản phát hành chuẩn từ WordPress.org. Có khả năng cao tệp đã bị tin tặc chèn mã độc cửa sau (backdoor/trojan).', 'lx-landing'),
                'solution'      => __('Kiểm tra nội dung tệp bằng nút "So sánh khác biệt (Diff)" và nhấn "Khôi phục tệp gốc WP.org" để đưa tệp về trạng thái sạch ban đầu.', 'lx-landing'),
                'can_restore_core' => true,
                'can_view_diff' => true,
                'relative_path' => $rel_file,
                'file_path'     => $full_path,
                'can_delete_file' => false,
            ];
            $logs[] = ['msg' => 'Phát hiện tệp Core bị sửa đổi: ' . $rel_file, 'type' => 'crit'];
        }
    }

    if ($modified_count === 0) {
        $logs[] = ['msg' => 'Tất cả ' . $scanned_count . ' tệp WordPress Core hoàn toàn nguyên bản và khớp mã băm Checksums.', 'type' => 'ok'];
    } else {
        $logs[] = ['msg' => 'Tìm thấy ' . $modified_count . ' tệp Core bị chỉnh sửa nội dung!', 'type' => 'crit'];
    }

    if ($cleanup_excluded_count > 0) {
        $logs[] = [
            'msg' => 'Đã bỏ qua ' . $cleanup_excluded_count . ' tệp Core .txt/.html/.md bị thiếu vì thuộc rule dọn dẹp tệp công khai.',
            'type' => 'info',
        ];
    }

    return ['issues' => $issues, 'logs' => $logs];
}

/**
 * Stage 3: Tệp tin nhạy cảm công khai (Public Sensitive Files)
 */
function lx_security_scan_stage_public_files()
{
    $issues = [];
    $logs   = [];

    $checks = [
        // Backup / Config Files
        'wp-config.php.bak' => ['sev' => 'critical', 'title' => 'Tệp sao lưu cấu hình wp-config.php.bak công khai'],
        'wp-config.old'     => ['sev' => 'critical', 'title' => 'Tệp sao lưu cấu hình wp-config.old công khai'],
        'wp-config.php~'    => ['sev' => 'critical', 'title' => 'Tệp tạm của trình soạn thảo wp-config.php~ công khai'],
        'wp-config.txt'     => ['sev' => 'critical', 'title' => 'Tệp văn bản wp-config.txt công khai'],
        // Env files
        '.env'              => ['sev' => 'critical', 'title' => 'Tệp biến môi trường .env công khai chứa thông tin bí mật'],
        '.env.local'        => ['sev' => 'critical', 'title' => 'Tệp biến môi trường .env.local công khai'],
        '.env.production'   => ['sev' => 'critical', 'title' => 'Tệp biến môi trường .env.production công khai'],
        // Git repo
        '.git/config'       => ['sev' => 'critical', 'title' => 'Thư mục Git (.git/config) lộ lọt ra môi trường web'],
        '.git/HEAD'         => ['sev' => 'critical', 'title' => 'Thư mục Git (.git/HEAD) lộ lọt ra môi trường web'],
        // SQL Dumps
        'dump.sql'          => ['sev' => 'critical', 'title' => 'Tệp xuất cơ sở dữ liệu dump.sql công khai'],
        'backup.sql'        => ['sev' => 'critical', 'title' => 'Tệp sao lưu cơ sở dữ liệu backup.sql công khai'],
        'database.sql'      => ['sev' => 'critical', 'title' => 'Tệp xuất cơ sở dữ liệu database.sql công khai'],
        'db.sql'            => ['sev' => 'critical', 'title' => 'Tệp sao lưu cơ sở dữ liệu db.sql công khai'],
        // Adminer / Phpinfo
        'phpinfo.php'       => ['sev' => 'warning',  'title' => 'Tệp hiển thị cấu hình phpinfo.php đang tồn tại'],
        'adminer.php'       => ['sev' => 'critical', 'title' => 'Công cụ quản lý CSDL Adminer (adminer.php) công khai'],
        // Readme WP version exposure
        'readme.html'       => ['sev' => 'notice',   'title' => 'Tệp readme.html mặc định làm lộ phiên bản WordPress'],
    ];

    $logs[] = ['msg' => 'Bắt đầu kiểm tra các tệp tin cấu hình và sao lưu nhạy cảm có nguy cơ bị lộ...', 'type' => 'info'];

    foreach ($checks as $file => $info) {
        $path = ABSPATH . $file;
        if (file_exists($path)) {
            $issues[] = [
                'id'              => 'public_file_' . md5($file),
                'severity'        => $info['sev'],
                'category'        => 'Lộ lọt tệp tin',
                'title'           => $info['title'],
                'location'        => $file,
                'desc'            => __('Tệp này nằm trong thư mục gốc và có thể bị bất kỳ ai tải về trực tiếp từ trình duyệt, làm lộ thông tin kết nối CSDL và mã nguồn.', 'lx-landing'),
                'solution'        => __('Xóa ngay tệp này hoặc chặn truy cập trực tiếp bằng tệp .htaccess.', 'lx-landing'),
                'can_delete_file' => true,
                'file_path'       => $path,
            ];
            $logs[] = ['msg' => 'Phát hiện tệp tin nguy hiểm: ' . $file, 'type' => 'crit'];
        }
    }

    // Kiểm tra debug.log trong wp-content
    $debug_log = WP_CONTENT_DIR . '/debug.log';
    if (file_exists($debug_log) && filesize($debug_log) > 0) {
        $size_kb = round(filesize($debug_log) / 1024, 1);
        $issues[] = [
            'id'              => 'public_file_debug_log',
            'severity'        => 'warning',
            'category'        => 'Lộ lọt tệp tin',
            'title'           => __('Tệp ghi nhật ký gỡ lỗi debug.log đang tồn tại (' . $size_kb . ' KB)', 'lx-landing'),
            'location'        => 'wp-content/debug.log',
            'desc'            => __('Tệp debug.log thường chứa thông tin chi tiết về lỗi PHP, truy vấn SQL và đôi khi cả mật khẩu hoặc token truy cập.', 'lx-landing'),
            'solution'        => __('Xóa tệp debug.log và tắt ghi log công khai nếu không cần thiết.', 'lx-landing'),
            'can_delete_file' => true,
            'file_path'       => $debug_log,
            'quick_fix'       => 'delete_debug_log',
        ];
        $logs[] = ['msg' => 'Phát hiện tệp debug.log trong thư mục wp-content (' . $size_kb . ' KB)', 'type' => 'warn'];
    }

    // Tìm toàn bộ tệp tài liệu có thể truy cập công khai, ngoại trừ mã nguồn theme.
    $document_files = lx_security_scan_find_public_document_files();
    if (!empty($document_files)) {
        $document_file_list = array_map('lx_security_scan_relative_path', $document_files);
        $issues[] = [
            'id'              => 'public_documents_bulk',
            'severity'        => 'notice',
            'category'        => 'Tệp tài liệu công khai',
            'title'           => sprintf(__('Phát hiện %d tệp .txt, .html hoặc .md ngoài thư mục themes', 'lx-landing'), count($document_files)),
            'location'        => sprintf(__('%d tệp', 'lx-landing'), count($document_files)),
            'desc'            => __('Các tệp dưới đây có thể bị truy cập trực tiếp và làm lộ ghi chú kỹ thuật, phiên bản hoặc thông tin cấu trúc hệ thống.', 'lx-landing'),
            'solution'        => __('Kiểm tra danh sách và dùng nút xóa hàng loạt nếu các tệp này không cần công khai.', 'lx-landing'),
            'file_list'       => $document_file_list,
            'file_paths'      => array_values($document_files),
            'quick_fix'       => 'bulk_delete_public_documents',
            'quick_fix_label' => __('Xóa toàn bộ file trong danh sách', 'lx-landing'),
        ];
    }
    $logs[] = ['msg' => 'Đã tìm thấy ' . count($document_files) . ' tệp .txt/.html/.md ngoài thư mục themes.', 'type' => empty($document_files) ? 'ok' : 'warn'];

    // Mỗi thư mục được chỉ định cần có index.php để tránh lộ danh sách tệp khi directory listing bật.
    $missing_indexes = lx_security_scan_find_directories_missing_index();
    if (!empty($missing_indexes)) {
        $missing_index_list = array_map('lx_security_scan_relative_path', $missing_indexes);
        $issues[] = [
            'id'              => 'missing_directory_indexes_bulk',
            'severity'        => 'warning',
            'category'        => 'Bảo vệ thư mục',
            'title'           => sprintf(__('Phát hiện %d thư mục chưa có tệp index.php bảo vệ', 'lx-landing'), count($missing_indexes)),
            'location'        => sprintf(__('%d thư mục', 'lx-landing'), count($missing_indexes)),
            'desc'            => __('Các thư mục dưới đây chưa có index.php và có thể bị lộ danh sách tệp nếu máy chủ cho phép directory listing.', 'lx-landing'),
            'solution'        => __('Bổ sung tệp index.php an toàn cho toàn bộ danh sách để ngăn truy cập cấu trúc thư mục.', 'lx-landing'),
            'file_list'       => $missing_index_list,
            'directory_paths' => array_values($missing_indexes),
            'quick_fix'       => 'bulk_add_directory_indexes',
            'quick_fix_label' => __('Bổ sung index.php cho tất cả', 'lx-landing'),
        ];
    }
    $logs[] = ['msg' => 'Phát hiện ' . count($missing_indexes) . ' thư mục chưa có index.php bảo vệ.', 'type' => empty($missing_indexes) ? 'ok' : 'warn'];

    if (empty($issues)) {
        $logs[] = ['msg' => 'Không phát hiện tệp tin nhạy cảm hay bản sao lưu lộ lọt.', 'type' => 'ok'];
    }

    return ['issues' => $issues, 'logs' => $logs];
}

/**
 * Chuẩn hóa đường dẫn tuyệt đối thành đường dẫn hiển thị tương đối với WordPress.
 */
function lx_security_scan_relative_path($path)
{
    $root = wp_normalize_path(untrailingslashit(ABSPATH));
    $path = wp_normalize_path($path);

    if ($path === $root) {
        return '/';
    }

    return ltrim(str_replace($root, '', $path), '/');
}

/**
 * Tìm các tệp txt/html/md trong toàn bộ WordPress, bỏ qua toàn bộ wp-content/themes.
 */
function lx_security_scan_find_public_document_files()
{
    $found = [];
    $root = realpath(ABSPATH);
    $themes_root = realpath(WP_CONTENT_DIR . '/themes');
    $plugins_root = realpath(WP_PLUGIN_DIR);
    $themes_root = $themes_root ? wp_normalize_path(untrailingslashit($themes_root)) : '';
    $plugins_root = $plugins_root ? wp_normalize_path(untrailingslashit($plugins_root)) : '';

    if (!$root || !is_readable($root)) {
        return $found;
    }

    try {
        $directory = new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS);
        $filter = new RecursiveCallbackFilterIterator($directory, function ($current) use ($themes_root, $plugins_root) {
            if (!$current->isDir()) {
                return true;
            }

            $current_path = wp_normalize_path(untrailingslashit($current->getPathname()));
            if ($themes_root && $current_path === $themes_root) {
                return false;
            }

            // Trong plugins chỉ đi vào thư mục của từng plugin, không duyệt các thư mục sâu hơn.
            if ($plugins_root && strpos($current_path, $plugins_root . '/') === 0) {
                $relative_plugin_path = substr($current_path, strlen($plugins_root) + 1);
                if (strpos($relative_plugin_path, '/') !== false) {
                    return false;
                }
            }

            return true;
        });
        $iterator = new RecursiveIteratorIterator($filter);

        foreach ($iterator as $file) {
            if ($file->isFile() && in_array(strtolower($file->getExtension()), ['txt', 'html', 'md'], true)) {
                $found[] = $file->getPathname();
            }
        }
    } catch (UnexpectedValueException $e) {
        // Bỏ qua thư mục không đủ quyền đọc và giữ lại các kết quả đã tìm được.
    }

    return $found;
}

/**
 * Trả về các thư mục thuộc phạm vi bảo vệ nhưng chưa có index.php.
 */
function lx_security_scan_find_directories_missing_index()
{
    $uploads    = wp_upload_dir();
    $upload_dir = isset($uploads['basedir']) ? $uploads['basedir'] : (WP_CONTENT_DIR . '/uploads');

    $directories = [
        ABSPATH,
        ABSPATH . 'wp-admin',
        WP_CONTENT_DIR,
        ABSPATH . 'wp-includes',
        $upload_dir,
        WP_PLUGIN_DIR,
        WP_CONTENT_DIR . '/themes',
    ];

    // Bổ sung bảo vệ các thư mục con cấp 1 trực tiếp trong wp-content/uploads/ (năm, wpcf7_uploads, cfdb7_uploads, woocommerce_uploads...)
    if (is_dir($upload_dir) && is_readable($upload_dir)) {
        $sub_entries = @scandir($upload_dir);
        if (is_array($sub_entries)) {
            foreach ($sub_entries as $sub) {
                if ($sub === '.' || $sub === '..' || strpos($sub, '.') === 0) {
                    continue;
                }
                $sub_path = rtrim($upload_dir, '/\\') . DIRECTORY_SEPARATOR . $sub;
                if (is_dir($sub_path)) {
                    $directories[] = $sub_path;
                }
            }
        }
    }

    $missing = [];
    foreach (array_unique($directories) as $directory) {
        $real_directory = realpath($directory);
        if ($real_directory && is_dir($real_directory) && !file_exists(trailingslashit($real_directory) . 'index.php')) {
            $missing[] = $real_directory;
        }
    }

    return $missing;
}

/**
 * Chỉ cho phép Quick Fix ghi index.php vào đúng phạm vi đã được quét.
 */
function lx_security_scan_is_protected_directory($directory)
{
    $directory  = wp_normalize_path(untrailingslashit($directory));
    $uploads    = wp_upload_dir();
    $upload_dir = isset($uploads['basedir']) ? $uploads['basedir'] : (WP_CONTENT_DIR . '/uploads');

    $exact = array_filter(array_map('realpath', [
        ABSPATH,
        ABSPATH . 'wp-admin',
        WP_CONTENT_DIR,
        ABSPATH . 'wp-includes',
        $upload_dir,
        WP_PLUGIN_DIR,
        WP_CONTENT_DIR . '/themes',
    ]));

    foreach ($exact as $allowed) {
        if ($directory === wp_normalize_path(untrailingslashit($allowed))) {
            return true;
        }
    }

    // Cho phép thư mục con cấp 1 nằm trực tiếp bên trong uploads
    $real_upload = realpath($upload_dir);
    if ($real_upload) {
        $norm_upload = wp_normalize_path(untrailingslashit($real_upload));
        if (strpos($directory, $norm_upload . '/') === 0) {
            $rel_sub = substr($directory, strlen($norm_upload) + 1);
            if ($rel_sub !== '' && strpos($rel_sub, '/') === false && strpos($rel_sub, '..') === false) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Stage 4: Mã độc, Webshell & Tệp PHP bất thường trong Uploads
 */
function lx_security_scan_stage_malware($scan_type)
{
    $issues = [];
    $logs   = [];

    $logs[] = ['msg' => 'Bắt đầu quét thư mục Uploads tìm tệp thực thi PHP trái phép...', 'type' => 'info'];

    // 1. Quét tệp PHP trong uploads
    $uploads = wp_upload_dir();
    $uploads_dir = $uploads['basedir'];

    if (is_dir($uploads_dir)) {
        $php_in_uploads = lx_security_scan_find_files_by_extensions($uploads_dir, ['php', 'phtml', 'php3', 'php4', 'php5', 'phps', 'phar', 'suspected']);
        if (!empty($php_in_uploads)) {
            foreach ($php_in_uploads as $p_file) {
                $raw_content = is_readable($p_file) ? @file_get_contents($p_file) : '';
                // Kiểm tra tệp index.php giả lập chống duyệt thư mục chuẩn của WP/plugin (ví dụ: <?php // Silence is golden.)
                $stripped = trim(strip_tags(preg_replace('/\/\*.*?\*\/|\/\/.*?(\n|\r)/s', '', $raw_content)));
                $is_dummy_index = (basename($p_file) === 'index.php' || basename($p_file) === 'index.html')
                    && strlen($raw_content) < 150
                    && empty($stripped);
                if ($is_dummy_index) {
                    continue; // Tệp an toàn chỉ có tác dụng chặn duyệt thư mục
                }

                $snippet = substr($raw_content, 0, 400);
                $issues[] = [
                    'id'              => 'malware_upload_php_' . md5($p_file),
                    'severity'        => 'critical',
                    'category'        => 'Mã độc Webshell',
                    'title'           => __('Phát hiện tệp thực thi PHP nguy hiểm trong thư mục Uploads', 'lx-landing'),
                    'location'        => str_replace(ABSPATH, '', $p_file),
                    'desc'            => __('Thư mục Uploads chỉ được dùng để lưu trữ hình ảnh/media. Sự xuất hiện của tệp PHP ở đây là dấu hiệu 99% của webshell hoặc mã độc cửa sau do tin tặc tải lên.', 'lx-landing'),
                    'solution'        => __('Nhấn nút "Xóa tệp ngay" để loại bỏ nguy cơ bị chiếm quyền điều khiển website.', 'lx-landing'),
                    'can_delete_file' => true,
                    'file_path'       => $p_file,
                    'snippet'         => $snippet,
                ];
                $logs[] = ['msg' => 'PHÁT HIỆN TỆP PHP TRONG UPLOADS: ' . basename($p_file), 'type' => 'crit'];
            }
        } else {
            $logs[] = ['msg' => 'Thư mục Uploads an toàn: Không có tệp PHP nào.', 'type' => 'ok'];
        }
    }

    // 2. Quét chữ ký mã độc trong Theme hiện tại (quét đủ 100% toàn bộ tệp PHP của LX Theme)
    $theme_dir = get_stylesheet_directory();
    $logs[] = ['msg' => 'Quét toàn bộ mã nguồn Theme (' . basename($theme_dir) . ') tìm mẫu chữ ký backdoor & obfuscation...', 'type' => 'info'];

    $theme_php_files = lx_security_scan_find_files_by_extensions($theme_dir, ['php', 'phtml', 'phar'], 2500);
    $suspicious_patterns = [
        'eval_base64' => [
            'pattern' => '/eval\s*\(\s*(?:base64_decode|gzinflate|gzuncompress|str_rot13)\s*\(/i',
            'desc'    => 'Sử dụng hàm eval() kết hợp giải mã base64/gzinflate để thực thi mã ẩn',
        ],
        'post_eval'   => [
            'pattern' => '/eval\s*\(\s*\$_(?:POST|GET|REQUEST|COOKIE|SERVER)\s*\[/i',
            'desc'    => 'Nhận lệnh trực tiếp từ biến $_POST/$_GET/$_REQUEST để thực thi qua hàm eval()',
        ],
        'cmd_exec'    => [
            'pattern' => '/(?:passthru|shell_exec|system|popen|proc_open|exec)\s*\(\s*\$_(?:POST|GET|REQUEST)/i',
            'desc'    => 'Thực thi lệnh shell hệ điều hành trực tiếp từ yêu cầu HTTP',
        ],
        'preg_eval'   => [
            'pattern' => '/preg_replace\s*\(\s*[\'"]\/.*\/e[\'"]/i',
            'desc'    => 'Lỗ hổng thực thi mã độc qua preg_replace với modifier /e',
        ],
        'webshell_sig' => [
            'pattern' => '/(?:wso_version|FilesMan|b374k|c99shell|r57shell|Alfa\s+Team|FoxWSO|IndoXploit|AnonSec|mar\s+shell)/i',
            'desc'    => 'Chứa tên định danh của bộ công cụ Webshell phổ biến',
        ],
        'wp_vcd'      => [
            'pattern' => '/(?:wp-vcd|wp-feed\.php|class\.theme-modules\.php|\$install_hash|pw_title|wpcache_)/i',
            'desc'    => 'Chữ ký của mã độc lây nhiễm tự động WP-VCD (phổ biến nhất trên WordPress)',
        ],
        'hex_obfuscation' => [
            'pattern' => '/(?:\\\\x65\\\\x76\\\\x61\\\\x6c|\\\\x73\\\\x79\\\\x73\\\\x74\\\\x65\\\\x6d|\\\\x61\\\\x73\\\\x73\\\\x65\\\\x72\\\\x74)/i',
            'desc'    => 'Mã hóa dạng chuỗi Hex nhằm né tránh bộ lọc bảo mật',
        ],
        'backdoor_user_create' => [
            'pattern' => '/(?:wp_create_user|add_user)\s*\([^)]*administrator[^)]*\)/i',
            'desc'    => 'Đoạn mã tự động tạo tài khoản quản trị viên cửa sau (Backdoor Admin)',
        ],
        'dynamic_func_exec' => [
            'pattern' => '/\$\w+\s*=\s*[\'"](?:assert|system|exec|passthru|shell_exec)[\'"]\s*;\s*\$\w+\s*\(/i',
            'desc'    => 'Kỹ thuật gán hàm động để thực thi lệnh ẩn danh (Dynamic Function Call)',
        ],
        'malicious_uploader' => [
            'pattern' => '/move_uploaded_file\s*\([^,]+,\s*[^)]*\.(?:php|phtml|phar)[\'"]\)/i',
            'desc'    => 'Đoạn mã cho phép tải trực tiếp tệp tin PHP lên máy chủ mà không lọc đuôi tệp',
        ],
        'remote_inclusion' => [
            'pattern' => '/(?:include|require|include_once|require_once)\s*\(?\s*[\'"](?:data:|php:\/\/input|https?:\/\/)/i',
            'desc'    => 'Lỗ hổng Remote File Inclusion (RFI) hoặc nhúng luồng dữ liệu tùy ý (php://input)',
        ],
        'call_user_func_input' => [
            'pattern' => '/call_user_func(?:_array)?\s*\(\s*\$_(?:POST|GET|REQUEST|COOKIE)\s*\[/i',
            'desc'    => 'Gọi hàm thực thi động trực tiếp từ tham số HTTP (Backdoor call_user_func)',
        ],
        'remote_file_write_php' => [
            'pattern' => '/file_put_contents\s*\([^,]*\.(?:php|phtml|phar)[\'"]?\s*,\s*(?:\$_(?:POST|GET|REQUEST)|base64_decode|file_get_contents\s*\(\s*[\'"]https?:\/\/)/i',
            'desc'    => 'Tự động tải hoặc ghi mã độc trực tiếp thành tệp PHP (Dropper / Webshell Installer)',
        ],
        'chr_obfuscation' => [
            'pattern' => '/chr\s*\(\s*\d+\s*\)\s*\.\s*chr\s*\(\s*\d+\s*\)\s*\.\s*chr\s*\(\s*\d+\s*\)\s*\.\s*chr\s*\(\s*\d+\s*\)/i',
            'desc'    => 'Kỹ thuật ghép nhiều hàm chr() liên tiếp để che giấu tên hàm/URL độc hại',
        ],
        'strrev_obfuscation' => [
            'pattern' => '/strrev\s*\(\s*[\'"](?:lave|tressa|metsys|edoceb_46esab|etalfnizg)[\'"]\s*\)/i',
            'desc'    => 'Đảo ngược chuỗi bằng strrev() để che giấu lệnh eval/system/base64_decode',
        ],
    ];

    $malware_count = 0;
    foreach ($theme_php_files as $t_file) {
        // Bỏ qua chính tệp scanner chứa định nghĩa chữ ký quét
        if (strpos($t_file, 'security-scan.php') !== false || strpos($t_file, 'security-scan-filesystem.php') !== false) {
            continue;
        }

        $content = @file_get_contents($t_file);
        if (empty($content)) {
            continue;
        }

        foreach ($suspicious_patterns as $key => $pat) {
            if (preg_match($pat['pattern'], $content, $matches, PREG_OFFSET_CAPTURE)) {
                $offset = $matches[0][1];
                $start = max(0, $offset - 100);
                $snippet = substr($content, $start, 350);

                $malware_count++;
                $issues[] = [
                    'id'              => 'malware_theme_' . md5($t_file . $key),
                    'severity'        => 'critical',
                    'category'        => 'Mã độc Webshell',
                    'title'           => __('Phát hiện mẫu mã độc / Webshell trong Theme: ' . $key, 'lx-landing'),
                    'location'        => str_replace(ABSPATH, '', $t_file),
                    'desc'            => $pat['desc'],
                    'solution'        => __('Kiểm tra đoạn mã trong tệp và loại bỏ nếu đây là mã độc chèn trái phép.', 'lx-landing'),
                    'snippet'         => $snippet,
                    'file_path'       => $t_file,
                    'can_delete_file' => false,
                ];
                $logs[] = ['msg' => 'Phát hiện nghi vấn mã độc trong: ' . basename($t_file) . ' (' . $key . ')', 'type' => 'crit'];
            }
        }
    }

    if ($malware_count === 0) {
        $logs[] = ['msg' => 'Đã quét ' . count($theme_php_files) . ' tệp trong theme: Không phát hiện chữ ký mã độc webshell.', 'type' => 'ok'];
    }

    // 3. Quét chữ ký mã độc trong Plugins (ưu tiên tệp mới chỉnh sửa gần đây)
    if ($scan_type === 'standard' || $scan_type === 'high') {
        $logs[] = ['msg' => 'Quét mã nguồn các Plugin (ưu tiên tệp sửa đổi gần đây) tìm mẫu chữ ký backdoor...', 'type' => 'info'];
        $max_plugin_files = ($scan_type === 'high') ? 2500 : 800;
        $plugin_files = lx_security_scan_find_files_by_extensions(WP_PLUGIN_DIR, ['php', 'phtml', 'phar'], $max_plugin_files, true);

        $plugin_malware_count = 0;
        foreach ($plugin_files as $pl_file) {
            // Bỏ qua các plugin bảo mật chứa định nghĩa chữ ký mã độc
            if (strpos($pl_file, 'wordfence') !== false || strpos($pl_file, 'wp-cerber') !== false) {
                continue;
            }

            $content = @file_get_contents($pl_file);
            if (empty($content)) {
                continue;
            }

            foreach ($suspicious_patterns as $key => $pat) {
                if (preg_match($pat['pattern'], $content, $matches, PREG_OFFSET_CAPTURE)) {
                    $offset = $matches[0][1];
                    $start = max(0, $offset - 100);
                    $snippet = substr($content, $start, 350);

                    $plugin_malware_count++;
                    $issues[] = [
                        'id'              => 'malware_plugin_' . md5($pl_file . $key),
                        'severity'        => 'critical',
                        'category'        => 'Mã độc Plugin',
                        'title'           => __('Phát hiện mẫu mã độc / Webshell trong Plugin: ' . $key, 'lx-landing'),
                        'location'        => str_replace(ABSPATH, '', $pl_file),
                        'desc'            => $pat['desc'],
                        'solution'        => __('Kiểm tra tệp tin của plugin hoặc gỡ bỏ và cài lại plugin từ nguồn chính thức.', 'lx-landing'),
                        'snippet'         => $snippet,
                        'file_path'       => $pl_file,
                        'can_delete_file' => false,
                    ];
                    $logs[] = ['msg' => 'Phát hiện mã độc trong Plugin: ' . basename($pl_file) . ' (' . $key . ')', 'type' => 'crit'];
                }
            }
        }

        if ($plugin_malware_count === 0) {
            $logs[] = ['msg' => 'Đã quét ' . count($plugin_files) . ' tệp plugins: Không phát hiện mẫu mã độc.', 'type' => 'ok'];
        }
    }

    // 4. Quét tệp backdoor phổ biến tại thư mục gốc (Root ABSPATH)
    $rogue_root_files = [
        'wso.php',
        'alfa.php',
        'c99.php',
        'r57.php',
        'b374k.php',
        'mar.php',
        'bypass.php',
        'shell.php',
        'up.php',
        'uploader.php',
        'test.php',
        'wp-feed.php',
        'wp-tmp.php',
        'wp-vcd.php',
        'class-wp-cache.php',
        '1.php',
        '2.php',
        'x.php',
        'sym.php',
        'mad.php'
    ];
    foreach ($rogue_root_files as $rf) {
        $rf_path = ABSPATH . $rf;
        if (file_exists($rf_path)) {
            $snippet = '';
            if (is_readable($rf_path)) {
                $snippet = substr(@file_get_contents($rf_path), 0, 350);
            }
            $issues[] = [
                'id'              => 'malware_root_' . md5($rf),
                'severity'        => 'critical',
                'category'        => 'Mã độc Root',
                'title'           => __('Phát hiện tệp tin webshell/cửa sau nghi vấn ở thư mục gốc: ' . $rf, 'lx-landing'),
                'location'        => $rf,
                'desc'            => __('Tệp này không thuộc về mã nguồn WordPress chuẩn và mang tên của các công cụ backdoor/webshell phổ biến.', 'lx-landing'),
                'solution'        => __('Nhấn nút "Xóa tệp ngay" để ngăn chặn tin tặc truy cập trực tiếp vào máy chủ.', 'lx-landing'),
                'snippet'         => $snippet,
                'file_path'       => $rf_path,
                'can_delete_file' => true,
            ];
            $logs[] = ['msg' => 'BÁO ĐỘNG: Phát hiện tệp cửa sau ở thư mục gốc: ' . $rf, 'type' => 'crit'];
        }
    }

    // 5. Quét thư mục mu-plugins (nếu có)
    if (defined('WPMU_PLUGIN_DIR') && is_dir(WPMU_PLUGIN_DIR)) {
        $mu_files = lx_security_scan_find_files_by_extensions(WPMU_PLUGIN_DIR, ['php'], 50);
        foreach ($mu_files as $mu_file) {
            $content = @file_get_contents($mu_file);
            if (empty($content)) {
                continue;
            }
            foreach ($suspicious_patterns as $key => $pat) {
                if (preg_match($pat['pattern'], $content, $matches, PREG_OFFSET_CAPTURE)) {
                    $offset = $matches[0][1];
                    $start = max(0, $offset - 100);
                    $snippet = substr($content, $start, 350);
                    $issues[] = [
                        'id'              => 'malware_mu_' . md5($mu_file . $key),
                        'severity'        => 'critical',
                        'category'        => 'Mã độc MU-Plugin',
                        'title'           => __('Phát hiện mã độc trong Must-Use Plugin: ' . $key, 'lx-landing'),
                        'location'        => str_replace(ABSPATH, '', $mu_file),
                        'desc'            => $pat['desc'],
                        'solution'        => __('Kiểm tra và xóa tệp mu-plugin này vì mu-plugins tự động kích hoạt trước mọi plugin khác.', 'lx-landing'),
                        'snippet'         => $snippet,
                        'file_path'       => $mu_file,
                        'can_delete_file' => true,
                    ];
                    $logs[] = ['msg' => 'Phát hiện mã độc trong mu-plugin: ' . basename($mu_file), 'type' => 'crit'];
                }
            }
        }
    }

    return ['issues' => $issues, 'logs' => $logs];
}

/**
 * Stage 5: An toàn nội dung (Content Safety)
 */
function lx_security_scan_stage_content()
{
    $issues = [];
    $logs   = [];

    global $wpdb;
    $logs[] = ['msg' => 'Rà soát bài viết và trang để tìm iframe ẩn hoặc liên kết chuyển hướng độc hại...', 'type' => 'info'];

    // Lấy 150 bài viết gần nhất
    $posts = $wpdb->get_results("SELECT ID, post_title, post_content, post_type FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('post', 'page') ORDER BY ID DESC LIMIT 150");

    $found_in_content = 0;
    if (!empty($posts)) {
        foreach ($posts as $p) {
            $content = $p->post_content;

            // 1. Kiểm tra iframe ẩn
            if (preg_match('/<iframe[^>]+(?:style=[\'"][^\'"]*display\s*:\s*none|width=[\'"]0[\'"]|height=[\'"]0[\'"])[^>]*>/i', $content, $m)) {
                $found_in_content++;
                $issues[] = [
                    'id'       => 'content_hidden_iframe_' . $p->ID,
                    'severity' => 'critical',
                    'category' => 'Nội dung',
                    'title'    => __('Phát hiện thẻ iframe ẩn nghi vấn trong bài viết #' . $p->ID, 'lx-landing'),
                    'location' => $p->post_title . ' (ID: ' . $p->ID . ')',
                    'desc'     => __('Thẻ iframe bị ẩn thường được kẻ tấn công dùng để lén chèn trang web độc hại, đào tiền ảo hoặc cướp cookie người dùng.', 'lx-landing'),
                    'solution' => __('Mở bài viết để chỉnh sửa và xóa ngay thẻ iframe ẩn này.', 'lx-landing'),
                    'snippet'  => $m[0],
                ];
                $logs[] = ['msg' => 'Phát hiện iframe ẩn trong bài viết: ' . $p->post_title, 'type' => 'crit'];
            }

            // 2. Kiểm tra script tải ngoài từ HTTP không an toàn
            if (preg_match('/<script[^>]+src=[\'"]http:\/\/[^\'"]+[\'"][^>]*>/i', $content, $m_sc)) {
                $found_in_content++;
                $issues[] = [
                    'id'       => 'content_insecure_script_' . $p->ID,
                    'severity' => 'warning',
                    'category' => 'Nội dung',
                    'title'    => __('Chứa đoạn script tải từ nguồn ngoài không bảo mật (HTTP)', 'lx-landing'),
                    'location' => $p->post_title . ' (ID: ' . $p->ID . ')',
                    'desc'     => __('Tải JavaScript qua giao thức HTTP thường có nguy cơ bị tấn công giả mạo hoặc chặn dữ liệu.', 'lx-landing'),
                    'solution' => __('Thay thế liên kết bằng HTTPS hoặc xóa mã script nếu không rõ nguồn gốc.', 'lx-landing'),
                    'snippet'  => $m_sc[0],
                ];
            }
        }
    }

    if ($found_in_content === 0) {
        $logs[] = ['msg' => 'Nội dung các bài viết & trang được kiểm tra hoàn toàn sạch sẽ.', 'type' => 'ok'];
    }

    return ['issues' => $issues, 'logs' => $logs];
}

/**
 * Stage 6: Mật khẩu & Tài khoản người dùng (Password & Users)
 */
function lx_security_scan_stage_passwords()
{
    $issues = [];
    $logs   = [];

    $logs[] = ['msg' => 'Kiểm tra mật khẩu mạnh cho toàn bộ tài khoản Quản trị viên (Administrator) và thiết lập đăng ký...', 'type' => 'info'];

    // 1. Kiểm tra mật khẩu mạnh nhất cho toàn bộ tài khoản Administrator (giữ nguyên tên user admin, chỉ bắt buộc mật khẩu mạnh)
    $admin_users   = get_users(['role' => 'administrator']);
    $common_weaks  = ['admin', '123456', '12345678', '123456789', 'password', 'admin123', 'admin@123', 'qwerty', '111111', '123123', 'abc123', 'root', '1234567890'];
    foreach ($admin_users as $au) {
        $login     = (string) $au->user_login;
        $hash      = (string) $au->user_pass;
        $edit_link = get_edit_user_link($au->ID);
        $is_weak   = false;

        $check_list = array_unique(array_merge([$login, $login . '123', $login . '@123'], $common_weaks));
        foreach ($check_list as $cand) {
            if (wp_check_password($cand, $hash, $au->ID)) {
                $is_weak = true;
                break;
            }
        }

        if ($is_weak) {
            $issues[] = [
                'id'           => 'user_admin_weak_password_' . $au->ID,
                'severity'     => 'critical',
                'category'     => 'Tài khoản',
                'title'        => sprintf(__('Tài khoản quản trị "%s" đang sử dụng mật khẩu yếu', 'lx-landing'), $login),
                'location'     => 'User: ' . $login . ' (ID: ' . $au->ID . ')',
                'desc'         => __('Tài khoản Quản trị viên (Administrator) có mật khẩu dễ đoán rất dễ bị dò tìm tự động (Brute-Force).', 'lx-landing'),
                'solution'     => __('Bắt buộc đổi sang mật khẩu nâng cao loại mạnh nhất (tối thiểu 12 ký tự, gồm chữ HOA, chữ thường, số và ký tự đặc biệt).', 'lx-landing'),
                'action_url'   => $edit_link ? ($edit_link . '#password') : admin_url('profile.php#password'),
                'action_label' => __('Đổi mật khẩu mạnh ngay', 'lx-landing'),
            ];
            $logs[] = ['msg' => sprintf('Cảnh báo nghiêm trọng: Tài khoản quản trị "%s" đang dùng mật khẩu yếu!', $login), 'type' => 'crit'];
        } else {
            $verified = get_user_meta($au->ID, '_lx_strong_pw_verified', true);
            if ($verified === '1') {
                $logs[] = ['msg' => sprintf('Tốt: Tài khoản quản trị "%s" đã đạt chuẩn mật khẩu mạnh nhất.', $login), 'type' => 'ok'];
            } else {
                $issues[] = [
                    'id'           => 'user_admin_verify_strong_pw_' . $au->ID,
                    'severity'     => ($login === 'admin') ? 'warning' : 'notice',
                    'category'     => 'Tài khoản',
                    'title'        => sprintf(__('Tài khoản quản trị "%s" cần xác nhận mật khẩu nâng cao mạnh nhất', 'lx-landing'), $login),
                    'location'     => 'User: ' . $login . ' (ID: ' . $au->ID . ')',
                    'desc'         => __('Tất cả tài khoản Administrator (bao gồm tài khoản mặc định "admin") phải sử dụng mật khẩu tối thiểu 12 ký tự gồm chữ HOA, chữ thường, số và ký tự đặc biệt.', 'lx-landing'),
                    'solution'     => __('Cập nhật mật khẩu nâng cao loại mạnh nhất trong hồ sơ tài khoản (hoặc đăng nhập lại để hệ thống tự xác thực độ mạnh).', 'lx-landing'),
                    'action_url'   => $edit_link ? ($edit_link . '#password') : admin_url('profile.php#password'),
                    'action_label' => __('Cập nhật mật khẩu mạnh', 'lx-landing'),
                ];
                $logs[] = ['msg' => sprintf('Lưu ý: Tài khoản quản trị "%s" chưa được xác nhận đạt chuẩn mật khẩu mạnh nhất.', $login), 'type' => 'warn'];
            }
        }
    }

    // 2. Kiểm tra users_can_register
    $can_register = get_option('users_can_register');
    $default_role = get_option('default_role');

    if ($can_register) {
        if ($default_role === 'administrator' || $default_role === 'editor') {
            $issues[] = [
                'id'        => 'user_reg_admin_role',
                'severity'  => 'critical',
                'category'  => 'Tài khoản',
                'title'     => __('Lỗ hổng nghiêm trọng: Đăng ký thành viên tự do với quyền ' . $default_role, 'lx-landing'),
                'location'  => 'Cài đặt -> Tổng quan (users_can_register)',
                'desc'      => __('Bất kỳ người dùng vãng lai nào cũng có thể tự tạo tài khoản và nắm quyền quản trị website!', 'lx-landing'),
                'solution'  => __('Tắt tính năng đăng ký thành viên hoặc chuyển vai trò mặc định về Subscriber (Thành viên).', 'lx-landing'),
                'quick_fix' => 'disable_registration',
            ];
            $logs[] = ['msg' => 'NGUY HIỂM: users_can_register đang bật với vai trò mặc định là ' . $default_role, 'type' => 'crit'];
        } else {
            $issues[] = [
                'id'        => 'user_reg_open_notice',
                'severity'  => 'notice',
                'category'  => 'Tài khoản',
                'title'     => __('Tính năng cho phép thành viên tự do đăng ký đang được bật', 'lx-landing'),
                'location'  => 'Cài đặt -> Tổng quan',
                'desc'      => __('Nếu website không phải là sàn thương mại hay mạng xã hội, bạn nên tắt tính năng này để tránh tài khoản spam.', 'lx-landing'),
                'solution'  => __('Tắt "Ai cũng có thể đăng ký" nếu không sử dụng.', 'lx-landing'),
                'quick_fix' => 'disable_registration',
            ];
            $logs[] = ['msg' => 'Lưu ý: Website đang mở cho phép người ngoài tự đăng ký.', 'type' => 'warn'];
        }
    } else {
        $logs[] = ['msg' => 'Tính năng đăng ký tự do đang được khóa an toàn.', 'type' => 'ok'];
    }

    // 3. Đếm số lượng quản trị viên
    $logs[] = ['msg' => 'Tổng số tài khoản có quyền Quản trị viên (Administrator): ' . count($admin_users), 'type' => 'info'];
    if (count($admin_users) > 5) {
        $issues[] = [
            'id'       => 'user_too_many_admins',
            'severity' => 'notice',
            'category' => 'Tài khoản',
            'title'    => __('Có nhiều hơn 5 tài khoản mang quyền Quản trị viên (' . count($admin_users) . ' tài khoản)', 'lx-landing'),
            'location' => 'Thành viên -> Quản trị viên',
            'desc'     => __('Càng nhiều tài khoản quản trị thì nguy cơ bị rò rỉ thông tin đăng nhập càng tăng.', 'lx-landing'),
            'solution' => __('Rà soát lại danh sách thành viên và hạ cấp các tài khoản không cần quyền quản trị.', 'lx-landing'),
        ];
    }

    return ['issues' => $issues, 'logs' => $logs];
}

/**
 * Stage 7: Quét lỗ hổng phiên bản (Vulnerabilities & Updates)
 */
function lx_security_scan_stage_vulnerabilities()
{
    $issues = [];
    $logs   = [];

    $logs[] = ['msg' => 'Kiểm tra phiên bản WordPress Core, Plugins và Themes...', 'type' => 'info'];

    // 1. Core update check
    $cur_wp = get_bloginfo('version');
    wp_version_check();
    $core_updates = get_core_updates();
    if (!empty($core_updates) && isset($core_updates[0]->response) && $core_updates[0]->response === 'upgrade') {
        $new_wp = $core_updates[0]->current;
        $issues[] = [
            'id'               => 'vuln_wp_core_outdated',
            'severity'         => 'warning',
            'category'         => 'Cập nhật',
            'title'            => __('WordPress Core có phiên bản mới (' . $new_wp . ') cần cập nhật', 'lx-landing'),
            'location'         => 'WordPress ' . $cur_wp . ' -> ' . $new_wp,
            'desc'             => __('Các bản phát hành WordPress mới thường kèm theo các bản vá bảo mật quan trọng chống lại các lỗ hổng đã được công bố rộng rãi.', 'lx-landing'),
            'solution'         => __('Cập nhật WordPress lên phiên bản mới nhất tại Bảng tin -> Cập nhật.', 'lx-landing'),
            'can_update_core'  => true,
            'new_core_version' => $new_wp,
        ];
        $logs[] = ['msg' => 'WordPress Core đang ở v' . $cur_wp . ', có phiên bản mới v' . $new_wp, 'type' => 'warn'];
    } else {
        $logs[] = ['msg' => 'WordPress Core đang ở phiên bản mới nhất (v' . $cur_wp . ').', 'type' => 'ok'];
    }

    // 2. Plugins update check
    wp_update_plugins();
    $plugin_updates = get_plugin_updates();
    if (!empty($plugin_updates)) {
        $plugin_update_list = [];
        foreach ($plugin_updates as $file => $data) {
            $new_ver = isset($data->update->new_version) ? $data->update->new_version : '';
            $plugin_update_list[] = $data->Name . ' (' . $data->Version . ' -> ' . $new_ver . ')';
        }

        $plugin_count = count($plugin_updates);
        $logs[] = ['msg' => 'Tìm thấy ' . $plugin_count . ' plugin có bản cập nhật mới.', 'type' => 'warn'];
        $issues[] = [
            'id'        => 'vuln_plugins_outdated',
            'severity'  => 'warning',
            'category'  => 'Plugin',
            'title'     => sprintf(__('Có %d plugin cần cập nhật phiên bản', 'lx-landing'), $plugin_count),
            'location'  => sprintf(__('%d plugin có bản cập nhật mới', 'lx-landing'), $plugin_count),
            'desc'      => __('Một số plugin đang chạy phiên bản cũ. Việc cập nhật giúp vá lỗ hổng bảo mật và giảm nguy cơ bị tấn công qua các lỗ hổng công khai.', 'lx-landing'),
            'solution'  => __('Kiểm tra danh sách bên dưới và cập nhật plugin tại Plugins hoặc Bảng tin -> Cập nhật.', 'lx-landing'),
            'file_list' => $plugin_update_list,
        ];
    } else {
        $logs[] = ['msg' => 'Tất cả các plugin đang cài đặt đều ở phiên bản mới nhất.', 'type' => 'ok'];
    }

    // 3. Themes update check
    wp_update_themes();
    $theme_updates = get_theme_updates();
    if (!empty($theme_updates)) {
        foreach ($theme_updates as $slug => $t_obj) {
            $issues[] = [
                'id'       => 'vuln_theme_' . md5($slug),
                'severity' => 'notice',
                'category' => 'Giao diện',
                'title'    => __('Giao diện "' . $t_obj->get('Name') . '" có bản cập nhật mới', 'lx-landing'),
                'location' => $t_obj->get('Name') . ' (' . $t_obj->get('Version') . ')',
                'desc'     => __('Cập nhật giao diện để nhận các tính năng mới và các bản vá lỗi.', 'lx-landing'),
                'solution' => __('Nâng cấp giao diện tại Giao diện -> Giao diện.', 'lx-landing'),
            ];
        }
    }

    return ['issues' => $issues, 'logs' => $logs];
}

/**
 * Stage 8: CSDL & Cấu hình tùy chọn (Database & Options Audit)
 */
function lx_security_scan_stage_database()
{
    $issues = [];
    $logs   = [];

    global $wpdb;
    $logs[] = ['msg' => 'Kiểm tra cấu hình CSDL, tiền tố bảng và các hằng số bảo mật...', 'type' => 'info'];

    // 1. Kiểm tra DISALLOW_FILE_EDIT
    if (!defined('DISALLOW_FILE_EDIT') || !DISALLOW_FILE_EDIT) {
        $issues[] = [
            'id'           => 'db_file_edit_enabled',
            'severity'     => 'warning',
            'category'     => 'Cấu hình',
            'title'        => __('Trình chỉnh sửa tệp Theme/Plugin trong trang quản trị đang bật', 'lx-landing'),
            'location'     => 'LX Kit Pro -> LX Cerber -> Bảo mật website (Chế độ Read-Only)',
            'desc'         => __('Nếu tài khoản quản trị bị lộ, tin tặc có thể vào menu "Sửa tệp giao diện" để chèn trực tiếp mã độc vào website.', 'lx-landing'),
            'solution'     => __('Vào LX Kit Pro -> LX Cerber -> Bảo mật website và kích hoạt tùy chọn "Chế độ Read-Only (Lock Files & Plugins)".', 'lx-landing'),
            'action_url'   => admin_url('admin.php?page=lx-cerber&tab=hardening'),
            'action_label' => __('Mở Cài đặt Bảo mật', 'lx-landing'),
        ];
        $logs[] = ['msg' => 'Cảnh báo: Chế độ Read-Only (DISALLOW_FILE_EDIT) chưa được bật tại Cài đặt -> Bảo mật.', 'type' => 'warn'];
    } else {
        $logs[] = ['msg' => 'Trình sửa tệp trực tuyến đã bị khóa an toàn (Chế độ Read-Only / DISALLOW_FILE_EDIT).', 'type' => 'ok'];
    }

    if ((defined('WP_DEBUG') && WP_DEBUG) || (defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) || (defined('WP_DEBUG_DISPLAY') && WP_DEBUG_DISPLAY)) {
        $issues[] = [
            'id'              => 'db_wp_debug_enabled',
            'severity'        => 'warning',
            'category'        => 'Cấu hình',
            'title'           => __('Chế độ gỡ lỗi WordPress đang được bật', 'lx-landing'),
            'location'        => 'wp-config.php -> WP_DEBUG / WP_DEBUG_LOG',
            'desc'            => __('WP_DEBUG hoặc WP_DEBUG_LOG đang bật có thể khiến WordPress liên tục tạo lại wp-content/debug.log và ghi thông tin lỗi nhạy cảm.', 'lx-landing'),
            'solution'        => __('Tắt WP_DEBUG, WP_DEBUG_LOG và WP_DEBUG_DISPLAY trên website production, sau đó xóa hoặc làm trống debug.log.', 'lx-landing'),
            'quick_fix'       => 'disable_wp_debug',
            'quick_fix_label' => __('Tắt debug trong wp-config.php', 'lx-landing'),
        ];
        $logs[] = ['msg' => 'Cảnh báo: WP_DEBUG/WP_DEBUG_LOG đang bật, debug.log có thể tự tạo lại sau khi xóa.', 'type' => 'warn'];
    } else {
        $logs[] = ['msg' => 'Chế độ gỡ lỗi WordPress đang tắt.', 'type' => 'ok'];
    }

    // 2. Kiểm tra table prefix
    $prefix = $wpdb->prefix;
    if ($prefix === 'wp_') {
        $issues[] = [
            'id'       => 'db_default_prefix',
            'severity' => 'notice',
            'category' => 'CSDL',
            'title'    => __('Cơ sở dữ liệu sử dụng tiền tố mặc định "wp_"', 'lx-landing'),
            'location' => '$table_prefix = \'wp_\'',
            'desc'     => __('Tiền tố mặc định "wp_" dễ bị các công cụ tự động khai thác lỗ hổng SQL Injection đoán tên bảng.', 'lx-landing'),
            'solution' => __('Đổi tiền tố bảng sang ký tự ngẫu nhiên (ví dụ: lx9x_) để gia tăng lớp phòng vệ.', 'lx-landing'),
        ];
        $logs[] = ['msg' => 'Lưu ý: Tiền tố bảng cơ sở dữ liệu đang dùng mặc định (wp_).', 'type' => 'warn'];
    } else {
        $logs[] = ['msg' => 'Tiền tố bảng CSDL tùy chỉnh an toàn: ' . $prefix, 'type' => 'ok'];
    }

    // 3. Kiểm tra siteurl vs home
    $siteurl = get_option('siteurl');
    $home    = get_option('home');
    if ($siteurl !== $home) {
        $issues[] = [
            'id'       => 'db_url_mismatch',
            'severity' => 'notice',
            'category' => 'Cấu hình',
            'title'    => __('Địa chỉ WordPress (siteurl) khác với Địa chỉ Trang web (home)', 'lx-landing'),
            'location' => 'siteurl: ' . $siteurl . ' | home: ' . $home,
            'desc'     => __('Nếu không cố ý cấu hình chạy WordPress trong thư mục phụ, sự sai lệch này có thể gây lỗi điều hướng.', 'lx-landing'),
            'solution' => __('Kiểm tra lại cấu hình tại Cài đặt -> Tổng quan.', 'lx-landing'),
        ];
    } else {
        $logs[] = ['msg' => 'Địa chỉ trang web và URL WordPress đồng nhất.', 'type' => 'ok'];
    }

    return ['issues' => $issues, 'logs' => $logs];
}

/**
 * Helper: Tìm kiếm tệp đệ quy theo định dạng mở rộng
 */
function lx_security_scan_find_files_by_extensions($dir, $extensions, $max_files = 300, $prioritize_recent = false)
{
    $found = [];
    if (!is_dir($dir) || !is_readable($dir)) {
        return $found;
    }

    try {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $pathname = $file->getPathname();
                // Luôn bỏ qua các tệp scanner chứa bộ chữ ký mã độc
                if (strpos($pathname, 'security-scan.php') !== false || strpos($pathname, 'security-scan-filesystem.php') !== false) {
                    continue;
                }

                $ext = strtolower($file->getExtension());
                if (in_array($ext, $extensions, true)) {
                    if ($prioritize_recent) {
                        $found[$pathname] = (int) $file->getMTime();
                    } else {
                        $found[] = $pathname;
                        if (count($found) >= $max_files) {
                            break;
                        }
                    }
                }
            }
        }
    } catch (Exception $e) {
        // Bỏ qua lỗi permission
    }

    if ($prioritize_recent) {
        arsort($found, SORT_NUMERIC);
        $found = array_slice(array_keys($found), 0, $max_files);
    }

    return $found;
}
