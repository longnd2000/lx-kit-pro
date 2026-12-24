<?php
/**
 * LX Kit Pro — Zalo Login Admin Settings & Error Log Viewer
 *
 * Đăng ký menu con "Đăng nhập Zalo" trong LX Kit Pro (Zero ACF Pro),
 * cấu hình App ID, App Secret, Callback URI, chính sách tài khoản và nhật ký lỗi an toàn.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Zalo_Admin
{
    const PAGE_SLUG = 'lx-kit-zalo-login';

    public static function init()
    {
        add_action('lx_kit/init', [__CLASS__, 'register_settings_page'], 32);
        add_action('lx_kit/options_page_after_form', [__CLASS__, 'render_logs_panel']);
        add_action('admin_post_lx_zalo_clear_logs', [__CLASS__, 'handle_clear_logs']);
    }

    /**
     * Đăng ký subpage "Đăng nhập Zalo" và nhóm trường cấu hình.
     */
    public static function register_settings_page()
    {
        if (!function_exists('lx_kit_register_options_sub_page') || !function_exists('lx_kit_register_field_group')) {
            return;
        }

        lx_kit_register_options_sub_page([
            'page_title'  => __('Đăng nhập bằng Zalo (OAuth 2.0)', 'lx-landing'),
            'menu_title'  => __('Đăng nhập Zalo', 'lx-landing'),
            'parent_slug' => 'lx-kit-pro',
            'menu_slug'   => self::PAGE_SLUG,
            'capability'  => 'manage_options',
            'position'    => 14,
        ]);

        $callback_uri  = LX_Zalo_OAuth_Controller::get_callback_uri();
        $is_https_site = is_ssl() && stripos($callback_uri, 'https://') === 0;

        $https_notice = '';
        if (!$is_https_site) {
            $https_notice = '<div style="margin-bottom:12px;padding:10px 12px;border-radius:6px;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;">'
                . '<strong>' . esc_html__('Cảnh báo HTTPS:', 'lx-landing') . '</strong> '
                . esc_html__('Website hoặc Callback URI hiện chưa sử dụng HTTPS. Zalo OAuth yêu cầu HTTPS trên môi trường production.', 'lx-landing')
                . '</div>';
        }

        $instructions_html = $https_notice
            . '<ol style="margin-top:0;padding-left:18px;line-height:1.6;">'
            . '<li>' . __('Truy cập trực tiếp trang quản lý ứng dụng: <a href="https://developers.zalo.me/apps" target="_blank" rel="noopener noreferrer">https://developers.zalo.me/apps</a> (tài liệu tham khảo: <a href="https://developers.zalo.me/docs/social-api/tham-khao/user-access-token-v4" target="_blank" rel="noopener noreferrer">User Access Token v4</a>).', 'lx-landing') . '</li>'
            . '<li>' . __('Tạo ứng dụng mới, khai báo tên miền website và xác nhận ứng dụng được cấp quyền sử dụng tính năng Đăng nhập Zalo.', 'lx-landing') . '</li>'
            . '<li>' . __('Tại mục cấu hình <strong>Callback URL / Redirect URI</strong> trên Zalo Developers, dán chính xác địa chỉ cố định sau:', 'lx-landing')
            . '<br><code style="display:inline-block;margin:6px 0;background:#fff;border:1px solid #cbd5e1;padding:5px 10px;border-radius:5px;color:#0f172a;font-weight:600;user-select:all;">'
            . esc_html($callback_uri)
            . '</code></li>'
            . '<li>' . __('Sao chép <strong>App ID</strong> và <strong>App Secret</strong> vào các ô cấu hình ở trên. App Secret chỉ được dùng ở phía máy chủ, không bao giờ đưa ra frontend.', 'lx-landing') . '</li>'
            . '<li>' . __('<strong>Lưu ý:</strong> Zalo Login (xác thực OAuth) và Zalo Official Account (OA) là hai sản phẩm khác nhau; không mặc định phải mua gói OA trả phí để dùng Đăng nhập Zalo.', 'lx-landing') . '</li>'
            . '<li>' . __('Chèn nút ở bất kỳ đâu bằng Shortcode <code>[lx_zalo_login]</code> hoặc Gutenberg Block <strong>Đăng nhập bằng Zalo</strong>.', 'lx-landing') . '</li>'
            . '</ol>';

        lx_kit_register_field_group([
            'key'        => 'group_lx_kit_zalo_login',
            'title'      => __('1. Cấu hình Đăng nhập bằng Zalo (OAuth 2.0 + PKCE)', 'lx-landing'),
            'menu_order' => 0,
            'location'   => [[['param' => 'options_page', 'operator' => '==', 'value' => self::PAGE_SLUG]]],
            'fields'     => [
                [
                    'key'           => 'field_lx_zalo_enable',
                    'label'         => __('Bật đăng nhập bằng Zalo', 'lx-landing'),
                    'name'          => 'lx_zalo_enable',
                    'type'          => 'true_false',
                    'ui'            => 1,
                    'default_value' => 0,
                    'message'       => __('Kích hoạt luồng OAuth 2.0 với Zalo và hiển thị nút "Đăng nhập bằng Zalo" trên form Đăng nhập / Đăng ký WooCommerce & My Account.', 'lx-landing'),
                ],
                [
                    'key'               => 'field_lx_zalo_app_id',
                    'label'             => __('Zalo App ID', 'lx-landing'),
                    'name'              => 'lx_zalo_app_id',
                    'type'              => 'text',
                    'instructions'      => __('Nhập App ID được cấp trong trang quản lý ứng dụng tại <a href="https://developers.zalo.me/apps" target="_blank" rel="noopener noreferrer">developers.zalo.me/apps</a>.', 'lx-landing'),
                    'conditional_logic' => [[['field' => 'field_lx_zalo_enable', 'operator' => '==', 'value' => '1']]],
                ],
                [
                    'key'               => 'field_lx_zalo_app_secret',
                    'label'             => __('Zalo App Secret', 'lx-landing'),
                    'name'              => 'lx_zalo_app_secret',
                    'type'              => 'password',
                    'instructions'      => __('Khóa bí mật ứng dụng (chỉ lưu và sử dụng ở backend trong header secret_key).', 'lx-landing'),
                    'conditional_logic' => [[['field' => 'field_lx_zalo_enable', 'operator' => '==', 'value' => '1']]],
                ],
                [
                    'key'               => 'field_lx_zalo_hide_default_login_form',
                    'label'             => __('Ẩn form đăng nhập mặc định của WooCommerce', 'lx-landing'),
                    'name'              => 'lx_woo_hide_default_login_form',
                    'type'              => 'true_false',
                    'ui'                => 1,
                    'default_value'     => 0,
                    'message'           => __('Ẩn ô nhập tài khoản/mật khẩu và form đăng ký mặc định của WooCommerce, chỉ giữ lại nút đăng nhập Zalo / Google.', 'lx-landing'),
                    'conditional_logic' => [[['field' => 'field_lx_zalo_enable', 'operator' => '==', 'value' => '1']]],
                ],
                [
                    'key'     => 'field_lx_zalo_instructions',
                    'label'   => __('Hướng dẫn tích hợp & Bảo mật', 'lx-landing'),
                    'name'    => '',
                    'type'    => 'message',
                    'message' => $instructions_html,
                ],
            ],
        ]);

        // Nhóm 2: Xác thực quyền sở hữu Domain (chỉ dùng thẻ Meta cho đơn giản)
        lx_kit_register_field_group([
            'key'        => 'group_lx_kit_zalo_site_verification',
            'title'      => __('2. Xác thực quyền sở hữu Domain (Thẻ Meta)', 'lx-landing'),
            'menu_order' => 1,
            'location'   => [[['param' => 'options_page', 'operator' => '==', 'value' => self::PAGE_SLUG]]],
            'fields'     => [
                [
                    'key'          => 'field_lx_zalo_site_verification',
                    'label'        => __('Thẻ Meta xác thực Zalo', 'lx-landing'),
                    'name'         => 'lx_zalo_site_verification',
                    'type'         => 'text',
                    'placeholder'  => '<meta name="zalo-platform-site-verification" content="FzA13lpp22u6vuyvpSqw0pt1wGBHjpjKDJCo" />',
                    'instructions' => __('Copy nguyên thẻ <code>&lt;meta name="zalo-platform-site-verification" content="..." /&gt;</code> từ mục <strong>Thêm thẻ meta</strong> trên Zalo Developers dán vào đây và bấm <strong>Lưu thay đổi</strong>. Plugin tự chèn lên đầu <code>&lt;head&gt;</code> trang chủ.', 'lx-landing'),
                ],
            ],
        ]);
    }

    /**
     * Hiển thị bảng Nhật ký lỗi Zalo OAuth (đã che giấu token/secret) ngay dưới form cài đặt.
     *
     * @param string $page_slug
     */
    public static function render_logs_panel($page_slug)
    {
        if ($page_slug !== self::PAGE_SLUG || !current_user_can('manage_options')) {
            return;
        }

        $logs      = LX_Zalo_Logger::get_logs();
        $clear_url = wp_nonce_url(admin_url('admin-post.php?action=lx_zalo_clear_logs'), 'lx_zalo_clear_logs_nonce');
        $cleared   = isset($_GET['lx_zalo_logs_cleared']) && $_GET['lx_zalo_logs_cleared'] === '1';
        ?>
        <div style="margin-top:24px;background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:20px;box-shadow:0 1px 2px rgba(15,23,42,.04);">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:12px;">
                <div>
                    <h2 style="margin:0;font-size:15px;color:#0f172a;"><?php echo esc_html__('Nhật ký sự kiện & lỗi Zalo OAuth (Tối đa 50 dòng gần nhất)', 'lx-landing'); ?></h2>
                    <p style="margin:4px 0 0;font-size:12.5px;color:#64748b;">
                        <?php echo esc_html__('Tự động che giấu access_token, refresh_token, code_verifier và App Secret.', 'lx-landing'); ?>
                    </p>
                </div>
                <?php if (!empty($logs)) : ?>
                    <a href="<?php echo esc_url($clear_url); ?>" class="button" onclick="return confirm('<?php echo esc_js(__('Xóa toàn bộ nhật ký Zalo Login?', 'lx-landing')); ?>');">
                        <?php echo esc_html__('Xóa nhật ký', 'lx-landing'); ?>
                    </a>
                <?php endif; ?>
            </div>

            <?php if ($cleared) : ?>
                <div style="margin-bottom:12px;padding:8px 12px;border-radius:6px;background:#f0fdf4;border:1px solid #bbf7d0;color:#166534;font-size:13px;">
                    <?php echo esc_html__('Đã xóa nhật ký lỗi Zalo Login.', 'lx-landing'); ?>
                </div>
            <?php endif; ?>

            <?php if (empty($logs)) : ?>
                <p style="margin:0;color:#64748b;font-size:13px;"><?php echo esc_html__('Chưa có sự kiện lỗi nào được ghi nhận.', 'lx-landing'); ?></p>
            <?php else : ?>
                <div style="overflow-x:auto;">
                    <table class="widefat striped" style="border:1px solid #e2e8f0;">
                        <thead>
                            <tr>
                                <th style="width:150px;"><?php echo esc_html__('Thời gian', 'lx-landing'); ?></th>
                                <th style="width:80px;"><?php echo esc_html__('Mức độ', 'lx-landing'); ?></th>
                                <th style="width:150px;"><?php echo esc_html__('Mã sự kiện', 'lx-landing'); ?></th>
                                <th><?php echo esc_html__('Nội dung & Chi tiết', 'lx-landing'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($logs as $row) : ?>
                                <tr>
                                    <td><code><?php echo esc_html((string) ($row['time'] ?? '')); ?></code></td>
                                    <td><strong><?php echo esc_html(strtoupper((string) ($row['level'] ?? 'error'))); ?></strong></td>
                                    <td><code><?php echo esc_html((string) ($row['code'] ?? '')); ?></code></td>
                                    <td>
                                        <div><?php echo esc_html((string) ($row['message'] ?? '')); ?></div>
                                        <?php if (!empty($row['context']) && is_array($row['context'])) : ?>
                                            <small style="color:#64748b;word-break:break-all;"><?php echo esc_html((string) wp_json_encode($row['context'])); ?></small>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Xử lý xóa nhật ký lỗi từ màn hình cấu hình Admin.
     */
    public static function handle_clear_logs()
    {
        if (!current_user_can('manage_options')) {
            wp_die(__('Bạn không có quyền thực hiện thao tác này.', 'lx-landing'));
        }
        check_admin_referer('lx_zalo_clear_logs_nonce');
        LX_Zalo_Logger::clear_logs();

        wp_safe_redirect(add_query_arg([
            'page'                 => self::PAGE_SLUG,
            'lx_zalo_logs_cleared' => '1',
        ], admin_url('admin.php')));
        exit;
    }
}
