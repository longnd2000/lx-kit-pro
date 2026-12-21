<?php
/**
 * Production Website Protection Package Modal
 *
 * Tự động hiển thị popup cảnh báo rủi ro an ninh & gián đoạn hệ thống (WordPress, Plugin, PHP Hosting)
 * sau 30 ngày (1 tháng) kể từ ngày kích hoạt Production (Go-Live Date),
 * đề xuất Gói Hỗ Trợ Bảo Vệ Website toàn diện (1tr/12 tháng hoặc 600k/6 tháng).
 * Khách hàng phải bấm đúng vào checkbox ẩn và nút bỏ qua thì mới được tính tạm ẩn 48 giờ.
 *
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Hiển thị Popup cảnh báo bảo trì trong wp-admin
 */
function lx_render_maintenance_upsell_modal()
{
    // Chỉ chạy trong khu vực quản trị, không chạy trong AJAX hay Cron
    if (!is_admin() || wp_doing_ajax() || wp_doing_cron()) {
        return;
    }

    // Kiểm tra xem khách hàng đã đăng ký gói bảo vệ chưa (Tắt vĩnh viễn)
    $is_subscribed = function_exists('lx_get_field') ? lx_get_field('lx_maintenance_package_active', 'option') : get_option('options_lx_maintenance_package_active');
    if (empty($is_subscribed)) {
        $is_subscribed = get_option('options_lx_maintenance_package_active');
    }
    if (empty($is_subscribed)) {
        $is_subscribed = get_option('lx_maintenance_package_active');
    }

    // Nếu đã đăng ký gói bảo vệ thì không hiển thị popup nữa
    if (!empty($is_subscribed)) {
        return;
    }

    // Lấy ngày kích hoạt Production (Go-Live Date)
    $launch_date = function_exists('lx_get_field') ? lx_get_field('lx_production_launch_date', 'option') : get_option('options_lx_production_launch_date');
    if (empty($launch_date)) {
        $launch_date = get_option('options_lx_production_launch_date');
    }

    // Nếu không có ngày kích hoạt thì không hiển thị
    if (empty($launch_date)) {
        return;
    }

    $should_show = false;
    $launch_timestamp = strtotime($launch_date);
    if ($launch_timestamp && $launch_timestamp <= time()) {
        $days_elapsed = floor((time() - $launch_timestamp) / DAY_IN_SECONDS);
        // Sau 30 ngày (1 tháng)
        if ($days_elapsed >= 30) {
            $should_show = true;
        }
    }

    if (!$should_show) {
        return;
    }

    // Tránh hiển thị đè lên Popup Khóa Lõi chuyên biệt của trang plugins.php khi chế độ disallow_file_mods đang bật
    $sec_options = get_option('lx_security_options', []);
    if (!empty($sec_options['disallow_file_mods']) && $sec_options['disallow_file_mods'] == '1') {
        global $pagenow;
        if ($pagenow === 'plugins.php') {
            return;
        }
    }

    // Nếu có tham số xem thử hoặc reset cookie trên URL thì bỏ qua kiểm tra cookie
    $is_preview = !empty($_GET['lx_preview_maint']) || !empty($_GET['lx_reset_maint']);

    // Nếu đã xác nhận bỏ qua (Cookie còn hiệu lực trong 48 giờ / 2 ngày) thì không hiển thị
    if (!$is_preview && !empty($_COOKIE['lx_website_protect_dismiss'])) {
        return;
    }

    // Lấy thông tin liên hệ từ Security Options (Long Xemer)
    $security_options = get_option('lx_security_options', []);
    $tech_name  = !empty($security_options['tech_support_name']) ? $security_options['tech_support_name'] : 'Long Xemer';
    $tech_phone = !empty($security_options['tech_support_phone']) ? $security_options['tech_support_phone'] : '081 5483 669';
    $tech_zalo  = !empty($security_options['tech_support_zalo']) ? $security_options['tech_support_zalo'] : 'https://zalo.me/0815483669';
    $clean_phone = preg_replace('/[^0-9]/', '', $tech_phone);
    ?>
    <style type="text/css">
        .lx-maint-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(15, 23, 42, 0.82);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            z-index: 999999;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            box-sizing: border-box;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.3s ease, visibility 0.3s ease;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
        }
        .lx-maint-overlay.lx-active {
            opacity: 1;
            visibility: visible;
        }
        .lx-maint-card {
            background: #ffffff;
            width: 100%;
            max-width: 760px;
            max-height: 90vh;
            border-radius: 20px;
            box-shadow: 0 25px 60px -15px rgba(0, 0, 0, 0.45), 0 0 0 1px rgba(255, 255, 255, 0.1);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            position: relative;
            transform: scale(0.92) translateY(20px);
            transition: transform 0.3s cubic-bezier(0.16, 1, 0.3, 1);
            box-sizing: border-box;
        }
        .lx-maint-overlay.lx-active .lx-maint-card {
            transform: scale(1) translateY(0);
        }
        .lx-maint-header {
            background: linear-gradient(135deg, #090d16 0%, #0f172a 50%, #1e293b 100%);
            padding: 28px 32px 22px;
            color: #ffffff;
            position: relative;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            flex-shrink: 0;
        }
        .lx-maint-close {
            position: absolute;
            top: 18px;
            right: 18px;
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.1);
            border: none;
            color: #94a3b8;
            font-size: 22px;
            line-height: 34px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s;
            padding: 0;
        }
        .lx-maint-close:hover {
            background: rgba(255, 255, 255, 0.2);
            color: #ffffff;
            transform: rotate(90deg);
        }
        .lx-maint-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 12px;
            background: rgba(245, 158, 11, 0.15);
            border: 1px solid rgba(245, 158, 11, 0.35);
            border-radius: 20px;
            color: #fbbf24;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 1px;
            text-transform: uppercase;
            margin-bottom: 10px;
        }
        .lx-maint-header h3 {
            margin: 0 0 6px 0;
            font-size: 21px;
            font-weight: 700;
            color: #ffffff;
            line-height: 1.35;
        }
        .lx-maint-header p {
            margin: 0;
            font-size: 13px;
            color: #94a3b8;
            line-height: 1.5;
        }
        .lx-maint-body {
            padding: 24px 32px;
            overflow-y: auto;
            color: #334155;
            font-size: 13.5px;
            line-height: 1.6;
            flex-grow: 1;
        }

        /* Khối cảnh báo rủi ro */
        .lx-maint-danger-box {
            background: #fff5f5;
            border: 1px solid #fecaca;
            border-radius: 14px;
            padding: 18px 20px;
            margin-bottom: 24px;
        }
        .lx-maint-danger-title {
            color: #991b1b;
            font-weight: 700;
            font-size: 13.5px;
            line-height: 1.5;
            margin-bottom: 14px;
            display: flex;
            align-items: flex-start;
            gap: 10px;
        }
        .lx-maint-danger-title svg {
            flex-shrink: 0;
            margin-top: 1px;
        }
        .lx-maint-risk-table {
            background: #ffffff;
            border: 1px solid #fee2e2;
            border-radius: 10px;
            overflow: hidden;
            font-size: 13px;
        }
        .lx-maint-risk-row {
            display: grid;
            grid-template-columns: 215px 1fr;
            border-bottom: 1px solid #f3f4f6;
            transition: background 0.15s ease;
        }
        .lx-maint-risk-row:last-child {
            border-bottom: none;
        }
        .lx-maint-risk-row:not(.lx-maint-risk-head):hover {
            background: #fffafa;
        }
        .lx-maint-risk-head {
            background: #fee2e2;
            color: #991b1b;
            font-weight: 700;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .lx-maint-col-risk {
            padding: 9px 12px;
            color: #b91c1c;
            display: flex;
            align-items: center;
            gap: 7px;
            border-right: 1px solid #f3f4f6;
            font-size: 12.5px;
            font-weight: 700;
        }
        .lx-maint-risk-head .lx-maint-col-risk {
            border-right-color: #fecaca;
            color: #991b1b;
        }
        .lx-risk-icon {
            font-size: 13.5px;
            flex-shrink: 0;
            line-height: 1;
        }
        .lx-maint-col-impact {
            padding: 9px 14px;
            color: #4b5563;
            line-height: 1.5;
            font-size: 12.5px;
        }
        .lx-maint-risk-head .lx-maint-col-impact {
            color: #991b1b;
            font-weight: 700;
        }

        /* Khối gói giải pháp */
        .lx-maint-solution-title {
            text-align: center;
            margin-bottom: 18px;
        }
        .lx-maint-solution-title h4 {
            margin: 0 0 4px 0;
            font-size: 17px;
            font-weight: 700;
            color: #0f172a;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .lx-maint-solution-title p {
            margin: 0;
            font-size: 13px;
            color: #64748b;
        }

        .lx-maint-packages-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            margin-bottom: 22px;
        }
        .lx-maint-package-card {
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 20px 18px;
            background: #f8fafc;
            position: relative;
            display: flex;
            flex-direction: column;
            transition: all 0.2s ease;
        }
        .lx-maint-package-card:hover {
            border-color: #cbd5e1;
            box-shadow: 0 8px 20px rgba(0,0,0,0.05);
        }
        .lx-maint-package-card.lx-popular {
            border: 2px solid #2563eb;
            background: #ffffff;
            box-shadow: 0 10px 25px -5px rgba(37, 99, 235, 0.15);
        }
        .lx-maint-card-ribbon {
            position: absolute;
            top: -11px;
            right: 14px;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #ffffff;
            font-size: 10px;
            font-weight: 700;
            padding: 3px 10px;
            border-radius: 12px;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            box-shadow: 0 2px 6px rgba(37, 99, 235, 0.3);
        }
        .lx-maint-package-name {
            font-size: 15px;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 6px;
        }
        .lx-maint-package-price {
            font-size: 24px;
            font-weight: 800;
            color: #2563eb;
            margin-bottom: 4px;
            display: flex;
            align-items: baseline;
            gap: 4px;
        }
        .lx-maint-package-period {
            font-size: 13px;
            font-weight: 500;
            color: #64748b;
        }
        .lx-maint-package-per-month {
            font-size: 12px;
            color: #059669;
            font-weight: 600;
            margin-bottom: 14px;
            padding-bottom: 12px;
            border-bottom: 1px dashed #e2e8f0;
        }
        .lx-maint-package-features {
            list-style: none;
            margin: 0;
            padding: 0;
            flex-grow: 1;
            font-size: 12.5px;
            color: #334155;
        }
        .lx-maint-package-features li {
            margin-bottom: 8px;
            display: flex;
            align-items: flex-start;
            gap: 6px;
            line-height: 1.45;
        }
        .lx-maint-package-features li svg {
            color: #10b981;
            margin-top: 3px;
            flex-shrink: 0;
        }

        /* Khối hành động liên hệ */
        .lx-maint-actions-box {
            background: #f1f5f9;
            border-radius: 12px;
            padding: 16px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }
        .lx-maint-tech-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .lx-maint-avatar {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 17px;
            flex-shrink: 0;
            box-shadow: 0 4px 10px rgba(37, 99, 235, 0.25);
        }
        .lx-maint-tech-name {
            font-size: 14.5px;
            font-weight: 700;
            color: #0f172a;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .lx-maint-tech-sub {
            font-size: 12px;
            color: #64748b;
        }
        .lx-maint-btn-group {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        .lx-maint-btn-zalo {
            background: #0068ff;
            color: #ffffff !important;
            text-decoration: none !important;
            padding: 10px 16px;
            border-radius: 8px;
            font-size: 13.5px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
            box-shadow: 0 2px 8px rgba(0, 104, 255, 0.3);
        }
        .lx-maint-btn-zalo:hover {
            background: #0056d6;
            color: #ffffff !important;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0, 104, 255, 0.4);
        }
        .lx-maint-btn-phone {
            background: #0f172a;
            color: #ffffff !important;
            text-decoration: none !important;
            padding: 10px 16px;
            border-radius: 8px;
            font-size: 13.5px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s;
        }
        .lx-maint-btn-phone:hover {
            background: #1e293b;
            color: #ffffff !important;
            transform: translateY(-1px);
        }

        /* Footer */
        .lx-maint-footer {
            padding: 16px 32px 20px;
            background: #ffffff;
            border-top: 1px solid #f1f5f9;
            display: flex;
            flex-direction: column;
            gap: 12px;
            flex-shrink: 0;
        }
        .lx-maint-ack-box {
            background: #f8fafc;
            border: 1px dashed #cbd5e1;
            border-radius: 8px;
            padding: 10px 14px;
            transition: all 0.25s ease;
        }
        .lx-maint-ack-box.lx-highlight-alert {
            background: #fef2f2;
            border-color: #ef4444;
            border-style: solid;
            animation: lxShakeAlert 0.4s ease-in-out;
        }
        @keyframes lxShakeAlert {
            0%, 100% { transform: translateX(0); }
            20%, 60% { transform: translateX(-6px); }
            40%, 80% { transform: translateX(6px); }
        }
        .lx-maint-checkbox-label {
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            user-select: none;
            margin: 0;
        }
        .lx-maint-checkbox {
            width: 18px !important;
            height: 18px !important;
            margin: 0 !important;
            cursor: pointer;
            border: 2px solid #94a3b8 !important;
            border-radius: 4px !important;
            accent-color: #2563eb;
            flex-shrink: 0;
        }
        .lx-maint-checkbox-text {
            font-size: 13px;
            font-weight: 500;
            color: #334155;
            line-height: 1.45;
        }
        .lx-maint-footer-actions {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }
        .lx-maint-dismiss-btn {
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            color: #475569;
            padding: 9px 20px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }
        .lx-maint-dismiss-btn:not(:disabled):hover {
            background: #e2e8f0;
            color: #0f172a;
            border-color: #94a3b8;
        }
        .lx-maint-dismiss-btn:disabled,
        .lx-maint-dismiss-btn.lx-disabled {
            opacity: 0.45;
            cursor: not-allowed;
            background: #f1f5f9;
            border-color: #e2e8f0;
            color: #94a3b8;
        }
        .lx-maint-footer-note {
            font-size: 12px;
            color: #94a3b8;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .lx-maint-subscribed-action {
            text-align: center;
            padding-top: 10px;
            margin-top: 4px;
            border-top: 1px dashed #e2e8f0;
        }
        .lx-maint-subscribed-btn {
            background: transparent;
            border: none;
            color: #64748b;
            font-size: 11.5px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 4px;
            transition: all 0.2s;
            text-decoration: underline;
            text-underline-offset: 2px;
        }
        .lx-maint-subscribed-btn:hover {
            color: #059669;
            background: #ecfdf5;
            text-decoration: none;
        }

        @media (max-width: 640px) {
            .lx-maint-risk-head { display: none; }
            .lx-maint-risk-row {
                grid-template-columns: 1fr;
                padding: 10px 12px;
                border-bottom: 1px solid #fee2e2;
            }
            .lx-maint-col-risk {
                padding: 0 0 4px 0;
                border-right: none;
            }
            .lx-maint-col-impact {
                padding: 0;
                font-size: 12px;
            }
            .lx-maint-packages-grid {
                grid-template-columns: 1fr;
            }
            .lx-maint-header { padding: 22px 20px 18px; }
            .lx-maint-body { padding: 18px 20px; }
            .lx-maint-footer { padding: 14px 20px; }
            .lx-maint-footer-actions { flex-direction: column; align-items: stretch; }
            .lx-maint-dismiss-btn { width: 100%; text-align: center; }
            .lx-maint-actions-box { flex-direction: column; align-items: stretch; }
            .lx-maint-btn-group { flex-direction: column; }
        }
    </style>

    <div id="lx-maintenance-modal-overlay" class="lx-maint-overlay" role="dialog" aria-modal="true" aria-labelledby="lx-maint-modal-title">
        <div class="lx-maint-card">
            <!-- Header -->
            <div class="lx-maint-header">
                <button type="button" class="lx-maint-close" id="lx-maint-x-btn" aria-label="<?php echo esc_attr(__('Đóng', 'lx-landing')); ?>">&times;</button>
                <div class="lx-maint-badge">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                    <?php echo __('Hệ Thống Giám Sát • Cảnh Báo An Toàn Website', 'lx-landing'); ?>
                </div>
                <h3 id="lx-maint-modal-title"><?php echo __('Gói Hỗ Trợ Bảo Vệ Website Toàn Diện', 'lx-landing'); ?></h3>
                <p><?php echo __('Chủ động phòng ngừa nguy cơ sập web, xung đột PHP Hosting, mã độc tấn công và bảo vệ an toàn dữ liệu 24/7.', 'lx-landing'); ?></p>
            </div>

            <!-- Body -->
            <div class="lx-maint-body">
                <!-- Cảnh báo vấn đề -->
                <div class="lx-maint-danger-box">
                    <div class="lx-maint-danger-title">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#dc2626" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                        <span><?php echo __('Chỉ một sự cố không được xử lý kịp thời cũng có thể khiến doanh nghiệp mất khách hàng, gián đoạn kinh doanh và phát sinh chi phí khắc phục lớn:', 'lx-landing'); ?></span>
                    </div>

                    <div class="lx-maint-risk-table">
                        <div class="lx-maint-risk-row lx-maint-risk-head">
                            <div class="lx-maint-col-risk"><?php echo __('Nguy cơ tiềm ẩn', 'lx-landing'); ?></div>
                            <div class="lx-maint-col-impact"><?php echo __('Hậu quả thực tế doanh nghiệp phải gánh chịu', 'lx-landing'); ?></div>
                        </div>

                        <!-- 1. Website sập đột ngột -->
                        <div class="lx-maint-risk-row">
                            <div class="lx-maint-col-risk">
                                <span class="lx-risk-icon">⚡</span>
                                <span><?php echo __('Website sập đột ngột', 'lx-landing'); ?></span>
                            </div>
                            <div class="lx-maint-col-impact">
                                <?php echo __('Hosting tự động nâng cấp PHP hoặc lỗi máy chủ khiến khách hàng không thể truy cập, web trắng trang.', 'lx-landing'); ?>
                            </div>
                        </div>

                        <!-- 2. Mất đơn hàng, mất doanh thu -->
                        <div class="lx-maint-risk-row">
                            <div class="lx-maint-col-risk">
                                <span class="lx-risk-icon">🛒</span>
                                <span><?php echo __('Mất đơn hàng, mất doanh thu', 'lx-landing'); ?></span>
                            </div>
                            <div class="lx-maint-col-impact">
                                <?php echo __('Lỗi giỏ hàng, thanh toán hoặc form liên hệ khiến khách đặt hàng thất bại mà chủ website không hề biết.', 'lx-landing'); ?>
                            </div>
                        </div>

                        <!-- 3. Website bị hack, chèn mã độc -->
                        <div class="lx-maint-risk-row">
                            <div class="lx-maint-col-risk">
                                <span class="lx-risk-icon">🛡️</span>
                                <span><?php echo __('Bị hack, chèn mã độc', 'lx-landing'); ?></span>
                            </div>
                            <div class="lx-maint-col-impact">
                                <?php echo __('Khách truy cập có thể bị chuyển hướng sang website lừa đảo, ảnh hưởng nghiêm trọng đến uy tín thương hiệu.', 'lx-landing'); ?>
                            </div>
                        </div>

                        <!-- 4. Mất dữ liệu quan trọng -->
                        <div class="lx-maint-risk-row">
                            <div class="lx-maint-col-risk">
                                <span class="lx-risk-icon">💾</span>
                                <span><?php echo __('Mất dữ liệu quan trọng', 'lx-landing'); ?></span>
                            </div>
                            <div class="lx-maint-col-impact">
                                <?php echo __('Sự cố máy chủ, thao tác nhầm hoặc tấn công có thể làm mất thông tin sản phẩm, khách hàng và đơn hàng.', 'lx-landing'); ?>
                            </div>
                        </div>

                        <!-- 5. Cập nhật gây lỗi toàn bộ website -->
                        <div class="lx-maint-risk-row">
                            <div class="lx-maint-col-risk">
                                <span class="lx-risk-icon">🔄</span>
                                <span><?php echo __('Cập nhật gây lỗi toàn bộ web', 'lx-landing'); ?></span>
                            </div>
                            <div class="lx-maint-col-impact">
                                <?php echo __('WordPress, WooCommerce hoặc Plugin xung đột khiến vỡ giao diện, lỗi chức năng mua hàng.', 'lx-landing'); ?>
                            </div>
                        </div>

                        <!-- 6. Mất khách hàng vào tay đối thủ -->
                        <div class="lx-maint-risk-row">
                            <div class="lx-maint-col-risk">
                                <span class="lx-risk-icon">🏃</span>
                                <span><?php echo __('Mất khách vào tay đối thủ', 'lx-landing'); ?></span>
                            </div>
                            <div class="lx-maint-col-impact">
                                <?php echo __('Website tải chậm, không truy cập được hoặc lỗi trên điện thoại khiến khách hàng mất kiên nhẫn và rời đi.', 'lx-landing'); ?>
                            </div>
                        </div>

                        <!-- 7. Ảnh hưởng SEO và quảng cáo -->
                        <div class="lx-maint-risk-row">
                            <div class="lx-maint-col-risk">
                                <span class="lx-risk-icon">📉</span>
                                <span><?php echo __('Ảnh hưởng SEO & Quảng cáo', 'lx-landing'); ?></span>
                            </div>
                            <div class="lx-maint-col-impact">
                                <?php echo __('Website bị nhiễm mã độc hoặc liên tục gián đoạn làm tụt hạng Google và gây lãng phí ngân sách chạy Ads.', 'lx-landing'); ?>
                            </div>
                        </div>

                        <!-- 8. Không ai xử lý khi xảy ra sự cố -->
                        <div class="lx-maint-risk-row">
                            <div class="lx-maint-col-risk">
                                <span class="lx-risk-icon">⏱️</span>
                                <span><?php echo __('Không ai xử lý ngoài giờ', 'lx-landing'); ?></span>
                            </div>
                            <div class="lx-maint-col-impact">
                                <?php echo __('Website lỗi ban đêm hay cuối tuần không có kỹ thuật viên túc trực hỗ trợ kịp thời khiến gián đoạn kéo dài.', 'lx-landing'); ?>
                            </div>
                        </div>

                        <!-- 9. Tốn kém chi phí thuê kỹ thuật bên ngoài -->
                        <div class="lx-maint-risk-row">
                            <div class="lx-maint-col-risk">
                                <span class="lx-risk-icon">💸</span>
                                <span><?php echo __('Tốn kém thuê kỹ thuật ngoài', 'lx-landing'); ?></span>
                            </div>
                            <div class="lx-maint-col-impact">
                                <?php echo __('Mỗi lần website gặp sự cố lại phải tìm người sửa chữa, thương lượng chi phí đắt đỏ và chờ đợi xử lý.', 'lx-landing'); ?>
                            </div>
                        </div>

                        <!-- 10. Mất thời gian, bỏ lỡ cơ hội kinh doanh -->
                        <div class="lx-maint-risk-row">
                            <div class="lx-maint-col-risk">
                                <span class="lx-risk-icon">⏳</span>
                                <span><?php echo __('Mất thời gian, bỏ lỡ cơ hội', 'lx-landing'); ?></span>
                            </div>
                            <div class="lx-maint-col-impact">
                                <?php echo __('Thay vì tập trung bán hàng, chủ doanh nghiệp phải mất công để ý kiểm tra website mỗi ngày và loay hoay xử lý kỹ thuật.', 'lx-landing'); ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Bảng gói giải pháp -->
                <div class="lx-maint-solution-title">
                    <h4><?php echo __('Giải Pháp: Gói Hỗ Trợ Bảo Vệ & Chăm Sóc Website Toàn Diện', 'lx-landing'); ?></h4>
                    <p><?php echo __('Website được giám sát, bảo vệ an ninh và hỗ trợ kỹ thuật trực tiếp bởi đội ngũ lập trình viên chuyên trách', 'lx-landing'); ?></p>
                </div>

                <div class="lx-maint-packages-grid">
                    <!-- Gói 6 Tháng -->
                    <div class="lx-maint-package-card">
                        <div class="lx-maint-package-name"><?php echo __('Gói Bảo Vệ 6 Tháng', 'lx-landing'); ?></div>
                        <div class="lx-maint-package-price">
                            600.000đ <span class="lx-maint-package-period">/ 6 Tháng</span>
                        </div>
                        <div class="lx-maint-package-per-month"><?php echo __('(100.000đ / tháng — Trải nghiệm bảo vệ chuyên nghiệp)', 'lx-landing'); ?></div>
                        <ul class="lx-maint-package-features">
                            <li>
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                <span><strong>Kiểm tra & nâng cấp định kỳ:</strong> Cập nhật WordPress và Plugin an toàn, ngăn ngừa xung đột phiên bản và lỗi vỡ giao diện.</span>
                            </li>
                            <li>
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                <span><strong>Kiểm tra lỗi & Bảo mật web:</strong> Rà soát lỗi phát sinh, vá lỗ hổng hệ thống và bảo vệ dữ liệu website an toàn 24/7.</span>
                            </li>
                            <li>
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                <span><strong>Hỗ trợ vận hành kỹ thuật:</strong> Đồng hành hỗ trợ trực tiếp qua Zalo/Hotline, giải đáp và xử lý nhanh chóng các sự cố phát sinh.</span>
                            </li>
                            <li>
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                <span><strong>Ngăn chặn tấn công từ kẻ xấu:</strong> Thiết lập lá chắn an ninh, chặn mã độc tống tiền, virus, spam bẩn và botnet dò quét website.</span>
                            </li>
                        </ul>
                    </div>

                    <!-- Gói 12 Tháng -->
                    <div class="lx-maint-package-card lx-popular">
                        <div class="lx-maint-card-ribbon"><?php echo __('Tiết Kiệm 200.000đ • Khuyên Dùng', 'lx-landing'); ?></div>
                        <div class="lx-maint-package-name"><?php echo __('Gói Bảo Vệ 1 Năm (12 Tháng)', 'lx-landing'); ?></div>
                        <div class="lx-maint-package-price">
                            1.000.000đ <span class="lx-maint-package-period">/ 12 Tháng</span>
                        </div>
                        <div class="lx-maint-package-per-month"><?php echo __('(Chỉ ~83.000đ / tháng — Tiết kiệm 200.000đ so với gói 6 tháng)', 'lx-landing'); ?></div>
                        <ul class="lx-maint-package-features">
                            <li>
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                <span><strong>Kiểm tra & nâng cấp định kỳ:</strong> Cập nhật WordPress và Plugin an toàn, ngăn ngừa xung đột phiên bản và lỗi vỡ giao diện.</span>
                            </li>
                            <li>
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                <span><strong>Kiểm tra lỗi & Bảo mật web:</strong> Rà soát lỗi phát sinh, vá lỗ hổng hệ thống và bảo vệ dữ liệu website an toàn 24/7.</span>
                            </li>
                            <li>
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                <span><strong>Hỗ trợ vận hành kỹ thuật:</strong> Đồng hành hỗ trợ trực tiếp qua Zalo/Hotline, giải đáp và xử lý nhanh chóng các sự cố phát sinh.</span>
                            </li>
                            <li>
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                <span><strong>Ngăn chặn tấn công từ kẻ xấu:</strong> Thiết lập lá chắn an ninh, chặn mã độc tống tiền, virus, spam bẩn và botnet dò quét website.</span>
                            </li>
                        </ul>
                    </div>
                </div>

                <!-- Khối liên hệ -->
                <div class="lx-maint-actions-box">
                    <div class="lx-maint-tech-info">
                        <div class="lx-maint-avatar">
                            <?php echo esc_html(mb_substr($tech_name, 0, 1, 'UTF-8')); ?>
                        </div>
                        <div>
                            <div class="lx-maint-tech-name">
                                <?php echo esc_html($tech_name); ?>
                                <span style="background: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 10px;">Tech Lead</span>
                            </div>
                            <div class="lx-maint-tech-sub">
                                <?php echo __('Chuyên viên Kỹ thuật & Quản trị Bảo vệ Website', 'lx-landing'); ?>
                            </div>
                        </div>
                    </div>

                    <div class="lx-maint-btn-group">
                        <?php if (!empty($tech_zalo)) : ?>
                            <a href="<?php echo esc_url($tech_zalo); ?>" target="_blank" rel="noopener noreferrer" class="lx-maint-btn-zalo">
                                <svg width="17" height="17" viewBox="0 0 48 48" fill="none"><path d="M24 4C12.95 4 4 12.51 4 23.01C4 28.99 6.94 34.3 11.56 37.75C11.16 39.81 9.94 42.92 7.74 44.59C7.45 44.81 7.42 45.22 7.67 45.47C7.88 45.68 8.21 45.72 8.46 45.56C12.23 43.19 15.68 41.7 17.51 41.13C19.55 41.71 21.73 42.02 24 42.02C35.05 42.02 44 33.51 44 23.01C44 12.51 35.05 4 24 4Z" fill="#ffffff"/></svg>
                                <span><?php echo __('Đăng Ký Gói Bảo Vệ Website (Zalo)', 'lx-landing'); ?></span>
                            </a>
                        <?php endif; ?>

                        <?php if (!empty($clean_phone)) : ?>
                            <a href="tel:<?php echo esc_attr($clean_phone); ?>" class="lx-maint-btn-phone">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
                                <span><?php echo esc_html($tech_phone); ?></span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="lx-maint-footer">
                <div class="lx-maint-ack-box">
                    <label class="lx-maint-checkbox-label" id="lx-maint-ack-label">
                        <input type="checkbox" id="lx-maint-ack-checkbox" class="lx-maint-checkbox">
                        <span class="lx-maint-checkbox-text">
                            <?php echo __('Tôi đã nắm rõ các thông tin khuyến nghị kỹ thuật trên và xác nhận tạm thời bỏ qua.', 'lx-landing'); ?>
                        </span>
                    </label>
                </div>

                <div class="lx-maint-footer-actions">
                    <button type="button" class="lx-maint-dismiss-btn lx-disabled" id="lx-maint-dismiss-btn" disabled>
                        <?php echo __('Bỏ qua đề xuất này', 'lx-landing'); ?>
                    </button>
                    <div class="lx-maint-footer-note">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2.5"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                        <span><?php echo __('Khiên chắn bảo vệ dữ liệu & Đồng hành an toàn cùng website', 'lx-landing'); ?></span>
                    </div>
                </div>

                <div class="lx-maint-subscribed-action">
                    <button type="button" id="lx-maint-subscribed-btn" class="lx-maint-subscribed-btn">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                        <span><?php echo __('Đã đăng ký gói bảo vệ? Tắt vĩnh viễn popup này', 'lx-landing'); ?></span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script type="text/javascript">
    jQuery(document).ready(function($) {
        var modal = $('#lx-maintenance-modal-overlay');
        if (!modal.length) return;

        var cookieName = 'lx_website_protect_dismiss';
        var ajaxNonce = '<?php echo esc_js(wp_create_nonce('lx_maintenance_action_nonce')); ?>';
        var ajaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';

        function lxGetCookie(name) {
            var nameEQ = name + "=";
            var ca = document.cookie.split(';');
            for (var i = 0; i < ca.length; i++) {
                var c = ca[i];
                while (c.charAt(0) === ' ') c = c.substring(1, c.length);
                if (c.indexOf(nameEQ) === 0) return c.substring(nameEQ.length, c.length);
            }
            return null;
        }

        function lxSetCookie(name, value, days) {
            var expires = "";
            if (days) {
                var date = new Date();
                date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000));
                expires = "; expires=" + date.toUTCString();
            }
            document.cookie = name + "=" + (value || "") + expires + "; path=/; SameSite=Lax";
        }

        var urlParams = new URLSearchParams(window.location.search);
        var isPreview = urlParams.get('lx_preview_maint') === '1' || urlParams.get('lx_reset_maint') === '1';
        if (isPreview) {
            document.cookie = cookieName + "=; expires=Thu, 01 Jan 1970 00:00:00 UTC; path=/;";
        }

        // Kiểm tra cookie: chỉ hiển thị khi chưa có cookie xác nhận bỏ qua (sau 48 giờ cookie tự hết hạn)
        if (isPreview || !lxGetCookie(cookieName)) {
            setTimeout(function() {
                modal.addClass('lx-active');
            }, 600);
        }

        var checkbox = $('#lx-maint-ack-checkbox');
        var dismissBtn = $('#lx-maint-dismiss-btn');
        var ackBox = $('.lx-maint-ack-box');

        // Bắt sự kiện thay đổi checkbox: chỉ khi tick chọn mới kích hoạt nút Bỏ qua
        checkbox.on('change', function() {
            if ($(this).is(':checked')) {
                dismissBtn.prop('disabled', false).removeClass('lx-disabled');
                ackBox.css({
                    'background': '#eff6ff',
                    'border-color': '#93c5fd',
                    'border-style': 'solid'
                });
                ackBox.removeClass('lx-highlight-alert');
            } else {
                dismissBtn.prop('disabled', true).addClass('lx-disabled');
                ackBox.css({
                    'background': '#f8fafc',
                    'border-color': '#cbd5e1',
                    'border-style': 'dashed'
                });
            }
        });

        // Click nút Bỏ qua: PHẢI CÓ CHECKBOX ĐÃ TICK MỚI ĐƯỢC TÍNH VÀ LƯU COOKIE 48 GIỜ (2 NGÀY)
        dismissBtn.on('click', function(e) {
            e.preventDefault();
            if (!checkbox.is(':checked')) {
                ackBox.addClass('lx-highlight-alert');
                setTimeout(function() {
                    ackBox.removeClass('lx-highlight-alert');
                }, 800);
                return;
            }

            // Đã bấm đúng checkbox và nút bỏ qua -> CHÍNH THỨC TÍNH VÀ LƯU VÀO COOKIE 48 GIỜ (2 NGÀY)
            modal.removeClass('lx-active');
            lxSetCookie(cookieName, '1', 2);
        });

        // Click nút "Đã đăng ký gói bảo vệ? Tắt vĩnh viễn"
        $('#lx-maint-subscribed-btn').on('click', function(e) {
            e.preventDefault();
            if (!confirm('Xác nhận khách hàng đã đăng ký Gói Bảo Vệ Website?\n\nPopup này sẽ được đóng vĩnh viễn trên toàn bộ hệ thống.')) {
                return;
            }

            var btn = $(this);
            var originalText = btn.html();
            btn.prop('disabled', true).text('Đang lưu...');

            $.ajax({
                url: ajaxUrl,
                type: 'POST',
                data: {
                    action: 'lx_mark_maintenance_subscribed',
                    nonce: ajaxNonce
                },
                success: function(res) {
                    if (res && res.success) {
                        modal.removeClass('lx-active');
                        lxSetCookie(cookieName, '1', 365);
                        alert(res.data && res.data.message ? res.data.message : 'Đã tắt popup vĩnh viễn!');
                    } else {
                        alert(res && res.data && res.data.message ? res.data.message : 'Có lỗi xảy ra, vui lòng thử lại.');
                        btn.prop('disabled', false).html(originalText);
                    }
                },
                error: function() {
                    alert('Lỗi kết nối máy chủ, vui lòng thử lại.');
                    btn.prop('disabled', false).html(originalText);
                }
            });
        });

        // Khi đóng bằng nút X, click ngoài backdrop hoặc bấm phím ESC:
        // TUYỆT ĐỐI KHÔNG LƯU COOKIE => Lần tải trang tiếp theo SẼ HIỂN THỊ LẠI NGAY LẬP TỨC
        function closeTemporarilyWithoutSaving() {
            modal.removeClass('lx-active');
            // KHÔNG lưu cookie -> sang trang khác hoặc F5 sẽ hiện lại ngay
        }

        $('#lx-maint-x-btn').on('click', function(e) {
            e.preventDefault();
            closeTemporarilyWithoutSaving();
        });

        modal.on('click', function(e) {
            if ($(e.target).is('#lx-maintenance-modal-overlay')) {
                closeTemporarilyWithoutSaving();
            }
        });

        $(document).on('keyup', function(e) {
            if (e.key === 'Escape' && modal.hasClass('lx-active')) {
                closeTemporarilyWithoutSaving();
            }
        });
    });
    </script>
    <?php
}
add_action('admin_footer', 'lx_render_maintenance_upsell_modal');

/**
 * AJAX Handler: Xác nhận khách hàng đã đăng ký gói dịch vụ và tắt popup vĩnh viễn
 */
function lx_ajax_mark_maintenance_subscribed()
{
    check_ajax_referer('lx_maintenance_action_nonce', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Bạn không có quyền thực hiện thao tác này.', 'lx-landing')]);
    }

    update_option('options_lx_maintenance_package_active', 1);
    update_option('lx_maintenance_package_active', 1);

    wp_send_json_success(['message' => __('Đã xác nhận kích hoạt Gói Bảo Vệ Website! Popup đã được tắt vĩnh viễn.', 'lx-landing')]);
}
add_action('wp_ajax_lx_mark_maintenance_subscribed', 'lx_ajax_mark_maintenance_subscribed');

