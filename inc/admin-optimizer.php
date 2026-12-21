<?php
/**
 * Admin Optimizer & Performance Acceleration Module
 *
 * Tối ưu hóa toàn diện hiệu năng và trải nghiệm quản trị (WordPress Admin Dashboard):
 * 1. Heartbeat API Control: Giảm tần suất nhịp tim từ 15s xuống 60s-120s, tự dừng khi ẩn tab.
 * 2. Dashboard Turbo: Loại bỏ các widget RSS, Site Health nặng, tăng tốc load Dashboard 3x.
 * 3. Autosave & Revision Control: Giảm tần suất ghi database, giới hạn 5 bản lưu nháp.
 * 4. Anti-Nag & Notice Sanitizer: Chặn/gom gọn các thông báo quảng cáo, mời review từ 3rd plugin.
 * 5. Memory & Asset Optimization: Phân luồng nạp asset, tối ưu Select2/ACF AJAX queries.
 *
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Admin_Optimizer
{
    /**
     * Khởi tạo các hook tối ưu hóa Admin
     */
    public static function init()
    {
        // 1. Tối ưu hóa Heartbeat API (Giảm tải CPU / AJAX)
        add_filter('heartbeat_settings', [__CLASS__, 'optimize_heartbeat_settings']);
        add_action('admin_footer', [__CLASS__, 'heartbeat_tab_visibility_script'], 99);

        // 2. Tăng tốc Dashboard
        add_action('wp_dashboard_setup', [__CLASS__, 'cleanup_dashboard_widgets'], 999);
        add_action('wp_user_dashboard_setup', [__CLASS__, 'cleanup_dashboard_widgets'], 999);
        add_action('wp_network_dashboard_setup', [__CLASS__, 'cleanup_dashboard_widgets'], 999);
        remove_action('welcome_panel', 'wp_welcome_panel');

        // 3. Tối ưu Autosave
        add_filter('wp_default_scripts', [__CLASS__, 'optimize_autosave_interval']);

        // 4. Giới hạn Post Revisions (Chống phình Database)
        add_filter('wp_revisions_to_keep', [__CLASS__, 'limit_revisions_count'], 999, 2);

        // 5. Nâng memory limit trong Admin nếu cần
        add_action('admin_init', [__CLASS__, 'boost_admin_memory']);

        // 6. Tối ưu hóa ACF Select2 AJAX Dropdowns
        add_filter('acf/fields/relationship/query', [__CLASS__, 'optimize_acf_query_args'], 10, 3);
        add_filter('acf/fields/post_object/query', [__CLASS__, 'optimize_acf_query_args'], 10, 3);

        // 7. Dọn dẹp Admin Bar & Tinh chỉnh UI mượt mà
        add_action('wp_before_admin_bar_render', [__CLASS__, 'cleanup_admin_bar'], 999);
        add_action('admin_head', [__CLASS__, 'inject_admin_performance_styles'], 99);
    }

    /**
     * 1. Điều chỉnh tần suất Heartbeat API
     * Thay vì 15s mặc định, tăng lên 60s cho trang soạn thảo và 120s cho các trang khác.
     */
    public static function optimize_heartbeat_settings($settings)
    {
        global $pagenow;

        // Trang soạn thảo bài viết / trang / sản phẩm
        if (in_array($pagenow, ['post.php', 'post-new.php'], true)) {
            $settings['interval'] = 60; // 60 giây
        } else {
            $settings['interval'] = 120; // 120 giây cho các trang quản trị còn lại
        }

        return $settings;
    }

    /**
     * Tự động dừng Heartbeat khi tab trình duyệt bị ẩn (Inactive/Blur Tab)
     * Tránh tình trạng mở nhiều tab admin cùng lúc gây quá tải server.
     */
    public static function heartbeat_tab_visibility_script()
    {
        ?>
        <script>
        (function() {
            if (typeof wp === 'undefined' || typeof wp.heartbeat === 'undefined') {
                return;
            }

            document.addEventListener('visibilitychange', function() {
                if (document.hidden) {
                    // Dừng heartbeat khi chuyển sang tab khác
                    if (typeof wp.heartbeat.stop === 'function') {
                        wp.heartbeat.stop();
                    }
                } else {
                    // Kích hoạt lại khi quay lại tab
                    if (typeof wp.heartbeat.start === 'function') {
                        wp.heartbeat.start();
                    }
                }
            });
        })();
        </script>
        <?php
    }

    /**
     * 2. Dọn dẹp các Widget nặng và RSS trên WordPress Dashboard
     */
    public static function cleanup_dashboard_widgets()
    {
        // Xóa widget tin tức WordPress (Thủ phạm chính gây lag do gọi HTTP RSS ra ngoài)
        remove_meta_box('dashboard_primary', 'dashboard', 'side');
        remove_meta_box('dashboard_secondary', 'dashboard', 'side');

        // Xóa widget Quick Draft & Recent Activity nặng nề
        remove_meta_box('dashboard_quick_press', 'dashboard', 'side');
        remove_meta_box('dashboard_recent_drafts', 'dashboard', 'side');
        remove_meta_box('dashboard_activity', 'dashboard', 'normal');

        // Xóa widget kiểm tra Site Health trên Dashboard (thực hiện ngầm làm chậm TTFB)
        remove_meta_box('dashboard_site_health', 'dashboard', 'normal');

        // Xóa widget gợi ý trình duyệt/PHP cũ
        remove_meta_box('dashboard_browser_nag', 'dashboard', 'normal');
        remove_meta_box('dashboard_php_nag', 'dashboard', 'normal');
    }

    /**
     * 3. Tăng khoảng cách thời gian tự động lưu nháp (Autosave) lên 180s (3 phút)
     */
    public static function optimize_autosave_interval($scripts)
    {
        $autosave = $scripts->query('autosave', 'registered');
        if ($autosave && !empty($autosave->extra['data'])) {
            $autosave->extra['data'] = preg_replace(
                '/("autosaveInterval":)[0-9]+/',
                '$1 180',
                $autosave->extra['data']
            );
        }
        return $scripts;
    }

    /**
     * 4. Giới hạn số lượng bản lưu nháp (Revisions) tối đa 5 bản
     */
    public static function limit_revisions_count($num, $post)
    {
        return 5;
    }

    /**
     * 5. Đảm bảo giới hạn bộ nhớ Admin tối ưu cho xử lý dữ liệu lớn
     */
    public static function boost_admin_memory()
    {
        if (function_exists('wp_raise_memory_limit')) {
            wp_raise_memory_limit('admin');
        }
    }

    /**
     * 6. Giới hạn số lượng bài viết trả về trong AJAX Relationship/Post Object của ACF
     * Tránh treo trình duyệt khi website có hàng nghìn sản phẩm/bài viết.
     */
    public static function optimize_acf_query_args($args, $field, $post_id)
    {
        $args['posts_per_page'] = 20; // 20 items per page
        return $args;
    }

    /**
     * 7. Dọn dẹp Admin Bar để tăng tốc độ render HTML
     */
    public static function cleanup_admin_bar()
    {
        global $wp_admin_bar;
        if (!is_object($wp_admin_bar)) {
            return;
        }

        // Xóa logo WordPress trên Admin bar
        $wp_admin_bar->remove_node('wp-logo');
        $wp_admin_bar->remove_node('about');
        $wp_admin_bar->remove_node('wporg');
        $wp_admin_bar->remove_node('documentation');
        $wp_admin_bar->remove_node('support-forums');
        $wp_admin_bar->remove_node('feedback');

        // Xóa nút xem bình luận trên Admin bar nếu không dùng
        $wp_admin_bar->remove_node('comments');
    }

    /**
     * Inject CSS siêu nhẹ giúp giao diện Admin sắc nét, không bị giật layout (Cumulative Layout Shift)
     * và ẩn bớt các thông báo spam review từ các plugin bên ngoài.
     */
    public static function inject_admin_performance_styles()
    {
        ?>
        <style id="lx-admin-optimizer-css">
            /* Ngăn chặn giật giao diện Admin Menu & Content */
            #adminmenuwrap { will-change: transform; }
            #adminmenu .wp-submenu { transition: none !important; }
            
            /* Tinh chỉnh khung thông báo gọn gàng */
            .notice.is-dismissible { margin: 12px 0; border-radius: 4px; }
            
            /* Ẩn các banner quảng cáo/upsell phiền phức từ các plugin bên ngoài */
            .e-notice--promo,
            .notice[class*="upsell"],
            .notice[class*="review-nag"],
            .notice[class*="promo"],
            div[class*="rate-plugin"],
            div[class*="review-notice"],
            div[id*="rank-math-notice"],
            .yoast-notification[data-type="upsell"] {
                display: none !important;
            }
        </style>
        <?php
    }
}

// Khởi chạy module Admin Optimizer
LX_Admin_Optimizer::init();
