<?php
/**
 * LX Kit Pro — Offline Signed License Manager & Module Entitlement Gate
 *
 * Cơ chế bản quyền bằng chữ ký số Ed25519 (tích hợp sẵn trong plugin):
 * - Ban đầu khi chưa nhập License Key: 100% module chức năng bị ẩn hoàn toàn
 *   (chỉ hiển thị trang Bản quyền & Cập nhật Plugin).
 * - Khi nhập Key hợp lệ: chỉ các module được bật trong Key mới được nạp & hiển thị.
 * - Màn hình quản lý & cấp Key ẩn dành riêng cho tác giả tại:
 *   /wp-admin/admin.php?page=lx-kit-pro&mod=admin
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('LX_KIT_PRO_LICENSE_PUBLIC_KEY')) {
    define('LX_KIT_PRO_LICENSE_PUBLIC_KEY', 'YJZdDmkFEq/8OQ1EWZxlB/237GvGsDWub2WI//wR8GA=');
}

if (!defined('LX_KIT_PRO_LICENSE_SECRET_KEY')) {
    define('LX_KIT_PRO_LICENSE_SECRET_KEY', '0nY4lr731yTQF60/7mWz8NRdrjM3/KpLxBvwvUmeeBZgll0OaQUSr/w5DURZnGUH/bfsa8awNa5vZYj//BHwYA==');
}

class LX_Kit_Pro_License
{
    const OPTION_LICENSE_KEY         = 'lx_kit_pro_license_key';
    const OPTION_ISSUED_LIST         = 'lx_kit_pro_author_issued_keys';
    const OPTION_PLUGIN_PASSWORD_MD5  = 'lx_kit_pro_plugin_password_md5';
    const DEFAULT_PLUGIN_PASSWORD_MD5 = '7a0826ff511fa1160a10410f7a02157f';
    const COOKIE_AUTHOR_UNLOCK       = 'lx_kit_pro_author_unlock';
    const AUTHOR_SESSION_TTL         = 7200;
    const NEAR_EXPIRY_DAYS           = 7;
    const RENEWAL_ZALO_PHONE         = '0815483669';
    const KEY_PREFIX                 = 'LXKP1';
    const MENU_SLUG                  = 'lx-kit-pro-license';

    /**
     * @var self|null
     */
    private static $instance = null;

    /**
     * Cached verification result for current request.
     *
     * @var array|null
     */
    private $verified_cache = null;

    /**
     * @return self
     */
    public static function get_instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        add_action('admin_menu', [$this, 'register_parent_menu'], 20);
        add_action('admin_menu', [$this, 'register_admin_menus'], 26);
        add_action('admin_init', [$this, 'handle_form_actions']);
        add_action('admin_notices', [$this, 'render_unlicensed_admin_notice']);
        add_action('admin_footer', [$this, 'render_expiry_renewal_popup']);
        add_action('wp_footer', [$this, 'render_expiry_renewal_popup']);
        add_action('lx_kit/options_page_before_form', [$this, 'render_quick_license_bar']);
    }

    /**
     * Kiểm tra request hiện tại có phải truy cập ẩn của tác giả (?page=lx-kit-pro&mod=admin) không.
     *
     * @return bool
     */
    public static function is_author_console_request()
    {
        if (!is_admin()) {
            return false;
        }
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        $mod  = isset($_GET['mod']) ? sanitize_key(wp_unslash($_GET['mod'])) : '';
        if ($page === 'lx-kit-pro' && $mod === 'admin') {
            return true;
        }
        if (isset($_POST['lx_author_console_post']) && $_POST['lx_author_console_post'] === '1') {
            return true;
        }
        return false;
    }

    /**
     * Lấy mã MD5 mật khẩu plugin đang lưu.
     *
     * @return string
     */
    public static function get_plugin_password_hash()
    {
        $hash = (string) get_option(self::OPTION_PLUGIN_PASSWORD_MD5, '');
        if ($hash === '') {
            $hash = self::DEFAULT_PLUGIN_PASSWORD_MD5;
            update_option(self::OPTION_PLUGIN_PASSWORD_MD5, $hash, false);
        }
        return strtolower($hash);
    }

    /**
     * Kiểm tra phiên mở khóa màn hình &mod=admin của người dùng hiện tại.
     *
     * @return bool
     */
    public static function is_author_console_unlocked()
    {
        $user_id = get_current_user_id();
        if ($user_id <= 0 || empty($_COOKIE[self::COOKIE_AUTHOR_UNLOCK])) {
            return false;
        }
        $token = sanitize_text_field(wp_unslash($_COOKIE[self::COOKIE_AUTHOR_UNLOCK]));
        if ($token === '') {
            return false;
        }
        $data = get_transient('lx_kit_author_unlock_' . $user_id . '_' . md5($token));
        if (!is_array($data) || empty($data['pw_hash'])) {
            return false;
        }
        return hash_equals(self::get_plugin_password_hash(), (string) $data['pw_hash']);
    }

    /**
     * Lưu phiên mở khóa màn hình &mod=admin vào HttpOnly cookie + transient.
     */
    private static function set_author_console_unlocked()
    {
        $user_id = get_current_user_id();
        if ($user_id <= 0) {
            return;
        }
        $token = wp_generate_password(40, false, false);
        set_transient('lx_kit_author_unlock_' . $user_id . '_' . md5($token), [
            'pw_hash' => self::get_plugin_password_hash(),
            'time'    => time(),
        ], self::AUTHOR_SESSION_TTL);

        $secure   = is_ssl();
        $httponly = true;
        $expire   = time() + self::AUTHOR_SESSION_TTL;
        if (!headers_sent()) {
            setcookie(self::COOKIE_AUTHOR_UNLOCK, $token, $expire, ADMIN_COOKIE_PATH, COOKIE_DOMAIN, $secure, $httponly);
        }
        $_COOKIE[self::COOKIE_AUTHOR_UNLOCK] = $token;
    }

    /**
     * Xóa phiên mở khóa màn hình &mod=admin.
     */
    private static function clear_author_console_unlock()
    {
        $user_id = get_current_user_id();
        if ($user_id > 0 && !empty($_COOKIE[self::COOKIE_AUTHOR_UNLOCK])) {
            $token = sanitize_text_field(wp_unslash($_COOKIE[self::COOKIE_AUTHOR_UNLOCK]));
            delete_transient('lx_kit_author_unlock_' . $user_id . '_' . md5($token));
        }
        if (!headers_sent()) {
            setcookie(self::COOKIE_AUTHOR_UNLOCK, '', time() - HOUR_IN_SECONDS, ADMIN_COOKIE_PATH, COOKIE_DOMAIN, is_ssl(), true);
        }
        unset($_COOKIE[self::COOKIE_AUTHOR_UNLOCK]);
    }

    /**
     * Danh mục toàn bộ module có thể cấp phép trong LX Kit Pro.
     *
     * @return array<string, array>
     */
    public static function get_module_catalog()
    {
        return [
            // ── Nhóm 1: Hệ thống & Tối ưu ──────────────────────────
            'admin_optimizer' => [
                'label'                => 'Tối ưu & Tăng tốc WP Admin',
                'group'                => 'Hệ thống & Tối ưu',
                'tier'                 => 'pro',
                'desc'                 => 'Kiểm soát Heartbeat, dọn Dashboard, giới hạn Autosave/Revision, ẩn thông báo rác.',
                'has_settings_on_main' => false,
                'admin_url'            => '',
            ],
            'admin_menu_ui' => [
                'label'                => 'Menu Admin Nổi Bật & Chuẩn hóa Editor',
                'group'                => 'Hệ thống & Tối ưu',
                'tier'                 => 'pro',
                'desc'                 => 'Tách menu nổi bật (Đơn hàng, Inbox, Mở rộng), QR Code và khóa bố cục editor.',
                'has_settings_on_main' => false,
                'admin_url'            => '',
            ],
            'cf7_auto_translate' => [
                'label'                => 'Dịch tự động Contact Form 7 (Tab Thông báo)',
                'group'                => 'Hệ thống & Tối ưu',
                'tier'                 => 'pro',
                'desc'                 => 'Bật/tắt nút Dịch Auto thông báo Contact Form 7 sang 20+ ngôn ngữ.',
                'has_settings_on_main' => true,
                'admin_url'            => 'admin.php?page=lx-kit-pro',
            ],
            'cookie_consent' => [
                'label'                => 'Thông báo Đồng ý điều khoản Cookie',
                'group'                => 'Hệ thống & Tối ưu',
                'tier'                 => 'pro',
                'desc'                 => 'Hiển thị popup đồng ý điều khoản Cookie ở góc dưới màn hình cho khách truy cập.',
                'has_settings_on_main' => false,
                'admin_url'            => 'admin.php?page=lx-kit-cookie-consent',
            ],
            'disk_quota' => [
                'label'                => 'Theo dõi dung lượng lưu trữ (Disk Monitor)',
                'group'                => 'Hệ thống & Tối ưu',
                'tier'                 => 'pro',
                'desc'                 => 'Hiển thị dung lượng wp-content trên Admin Bar, Dashboard & đặt hạn mức khóa upload.',
                'has_settings_on_main' => true,
                'admin_url'            => 'admin.php?page=lx-kit-pro',
            ],
            'upload_image_limit' => [
                'label'                => 'Hạn chế dung lượng ảnh tải lên (128KB)',
                'group'                => 'Hệ thống & Tối ưu',
                'tier'                 => 'pro',
                'desc'                 => 'Chặn tải lên ảnh vượt quá 128 KB kèm hướng dẫn nén TinyPNG trong Media.',
                'has_settings_on_main' => true,
                'admin_url'            => 'admin.php?page=lx-kit-pro',
            ],
            'media_optimizer' => [
                'label'                => 'Tối ưu Ảnh WebP & Dọn dẹp Media mồ côi',
                'group'                => 'Hệ thống & Tối ưu',
                'tier'                 => 'pro',
                'desc'                 => 'Tự nén WebP khi upload, chuyển đổi hàng loạt và quét xóa ảnh rác không dùng.',
                'has_settings_on_main' => false,
                'admin_url'            => 'admin.php?page=lx-media-cleaner',
            ],
            'custom_code_litespeed' => [
                'label'                => 'Custom Code (Header/Footer) & LiteSpeed Tools',
                'group'                => 'Hệ thống & Tối ưu',
                'tier'                 => 'pro',
                'desc'                 => 'Chèn mã Header/Body/Footer, Unfiltered HTML, tương thích & nhập cấu hình LiteSpeed Cache.',
                'has_settings_on_main' => false,
                'admin_url'            => 'admin.php?page=wp-headers-and-footers',
            ],
            'dev_maintenance_tools' => [
                'label'                => 'Theme Zipper, Auto Update & Bảo trì',
                'group'                => 'Hệ thống & Tối ưu',
                'tier'                 => 'pro',
                'desc'                 => 'Nén theme sạch, tự cập nhật plugin & nhắc bảo trì website.',
                'has_settings_on_main' => false,
                'admin_url'            => '',
            ],
            'zalo_login' => [
                'label'                => 'Đăng nhập bằng Zalo (OAuth 2.0 & PKCE)',
                'group'                => 'Hệ thống & Tối ưu',
                'tier'                 => 'pro',
                'desc'                 => 'Đăng nhập / đăng ký và liên kết tài khoản WordPress & WooCommerce qua Zalo OAuth v4 (PKCE), shortcode & block.',
                'has_settings_on_main' => false,
                'admin_url'            => 'admin.php?page=lx-kit-zalo-login',
            ],

            // ── Nhóm 2: Bảo mật & Giám sát ─────────────────────────
            'security_cerber' => [
                'label'                => 'LX Cerber, Bảo mật Hệ thống & Activity Log',
                'group'                => 'Bảo mật & Giám sát',
                'tier'                 => 'pro',
                'desc'                 => 'Tường lửa đăng nhập, Anti-Spam, nhật ký hoạt động, phiên đăng nhập & khóa file read-only.',
                'has_settings_on_main' => false,
                'admin_url'            => 'admin.php?page=lx-cerber',
            ],
            'security_scanner' => [
                'label'                => 'Quét Mã Độc & Giám sát File (FIM)',
                'group'                => 'Bảo mật & Giám sát',
                'tier'                 => 'pro',
                'desc'                 => 'Quét mã độc chuyên sâu, đối chiếu checksum WordPress Core và giám sát thay đổi file bất thường.',
                'has_settings_on_main' => false,
                'admin_url'            => 'admin.php?page=lx-security-scan',
            ],

            // ── Nhóm 3: AI, SEO & Nội dung ─────────────────────────
            'global_ai' => [
                'label'                => 'AI Dùng chung & Quét Kiến thức nền Website',
                'group'                => 'AI, SEO & Nội dung',
                'tier'                 => 'pro',
                'desc'                 => 'Quản lý Gemini API Keys và tự động quét toàn bộ website tạo System Prompt cho toàn bộ AI.',
                'has_settings_on_main' => true,
                'admin_url'            => 'admin.php?page=lx-kit-pro',
            ],
            'seo_tools' => [
                'label'                => 'Kiểm tra SEO Admin, Yoast AI & No Category Base',
                'group'                => 'AI, SEO & Nội dung',
                'tier'                 => 'pro',
                'desc'                 => 'Checklist SEO trên Dashboard, tạo Title/Meta Yoast bằng AI và bỏ /category/ khỏi URL.',
                'has_settings_on_main' => false,
                'admin_url'            => 'index.php',
            ],
            'smart_translate' => [
                'label'                => 'Smart Translate (Dịch cứng đa ngôn ngữ)',
                'group'                => 'AI, SEO & Nội dung',
                'tier'                 => 'pro',
                'desc'                 => 'Thay thế & dịch trực tiếp mọi đoạn text hardcoded trên frontend, tương thích Polylang.',
                'has_settings_on_main' => false,
                'admin_url'            => 'admin.php?page=smart-translate',
            ],
            'page_builder' => [
                'label'                => 'LX Page Builder (Trình dựng trang Block trực quan)',
                'group'                => 'AI, SEO & Nội dung',
                'tier'                 => 'pro',
                'desc'                 => 'Dựng trang WP mặc định theo khối Block code sẵn với bảng nhập liệu bên trái và khung xem trước trực tiếp bên phải.',
                'has_settings_on_main' => false,
                'admin_url'            => 'admin.php?page=lx-page-builder',
            ],

            // ── Nhóm 4: Form & Thu Lead ────────────────────────────
            'form_lead_inbox' => [
                'label'                => 'Form Builder & Hộp thư Lead Inbox',
                'group'                => 'Form & Thu Lead',
                'tier'                 => 'pro',
                'desc'                 => 'Tạo form đồng bộ Contact Form 7, lưu trữ dữ liệu Lead vào database & xuất CSV.',
                'has_settings_on_main' => false,
                'admin_url'            => 'admin.php?page=lx-kit-lead-inbox',
            ],
            'cf7_ai_mail' => [
                'label'                => 'Gợi ý nội dung Mail AI Contact Form 7',
                'group'                => 'Form & Thu Lead',
                'tier'                 => 'pro',
                'desc'                 => 'Tự động tạo mẫu email trả lời/thông báo bằng AI ngay trong màn hình sửa Contact Form 7.',
                'has_settings_on_main' => true,
                'admin_url'            => 'admin.php?page=lx-kit-pro',
            ],
            'chatbot_conversion' => [
                'label'                => 'Chatbot AI Tư vấn 24/7 & Nút Liên hệ Nổi',
                'group'                => 'Form & Thu Lead',
                'tier'                 => 'pro',
                'desc'                 => 'Trợ lý AI tư vấn theo kiến thức website, thu Lead tự động và bộ nút liên hệ nổi đa kênh.',
                'has_settings_on_main' => false,
                'admin_url'            => 'admin.php?page=lx-kit-chatbot',
            ],

            // ── Nhóm 5: WooCommerce Mở rộng ────────────────────────
            'woo_smart_product' => [
                'label'                => 'Woo: Smart Product (Dashboard Sản phẩm & Mini POS)',
                'group'                => 'WooCommerce Mở rộng',
                'tier'                 => 'pro',
                'desc'                 => 'Quản lý sản phẩm SaaS, sửa nhanh inline, sửa biến thể trong drawer, thống kê lượt xem & Mini POS.',
                'has_settings_on_main' => true,
                'admin_url'            => 'edit.php?post_type=product',
            ],
            'woo_smart_order' => [
                'label'                => 'Woo: Smart Order (Đơn hàng, Live Order & Hóa đơn)',
                'group'                => 'WooCommerce Mở rộng',
                'tier'                 => 'pro',
                'desc'                 => 'Command Center đơn hàng, KPI doanh thu, cập nhật đơn mới Live 10s, xuất CSV & in hóa đơn.',
                'has_settings_on_main' => true,
                'admin_url'            => 'admin.php?page=wc-orders',
            ],
            'woo_ai_import' => [
                'label'                => 'Woo: Import Sản phẩm bằng AI',
                'group'                => 'WooCommerce Mở rộng',
                'tier'                 => 'pro',
                'desc'                 => 'Tạo sản phẩm WooCommerce chuẩn SEO hàng loạt bằng Gemini AI từ mô tả/link.',
                'has_settings_on_main' => false,
                'admin_url'            => 'edit.php?post_type=product',
            ],
            'woo_ai_cart' => [
                'label'                => 'Woo: Giỏ hàng AI (AI Cart Assistant)',
                'group'                => 'WooCommerce Mở rộng',
                'tier'                 => 'pro',
                'desc'                 => 'Khách dán nhu cầu vào hộp chat, AI tự gợi ý sản phẩm phù hợp & thêm thẳng vào giỏ hàng.',
                'has_settings_on_main' => false,
                'admin_url'            => 'admin.php?page=lx-kit-woo-ai-cart',
            ],
            'woo_wallet' => [
                'label'                => 'Woo: Ví điện tử & Nạp tiền VietQR',
                'group'                => 'WooCommerce Mở rộng',
                'tier'                 => 'pro',
                'desc'                 => 'Ví nội bộ trong My Account, nạp tiền VietQR, thanh toán đơn hàng và lịch sử giao dịch.',
                'has_settings_on_main' => true,
                'admin_url'            => 'admin.php?page=lx-kit-pro',
            ],
            'woo_affiliate' => [
                'label'                => 'Woo: Affiliate (Tiếp thị liên kết)',
                'group'                => 'WooCommerce Mở rộng',
                'tier'                 => 'pro',
                'desc'                 => 'Link giới thiệu, theo dõi lượt click/đơn hàng, tính hoa hồng tự động và quản lý rút tiền.',
                'has_settings_on_main' => true,
                'admin_url'            => 'admin.php?page=lx-kit-pro',
            ],
            'woo_flash_sale' => [
                'label'                => 'Woo: Chiến dịch Flash Sale',
                'group'                => 'WooCommerce Mở rộng',
                'tier'                 => 'pro',
                'desc'                 => 'Tạo chiến dịch giảm giá theo khung giờ, giới hạn số lượng & đồng hồ đếm ngược.',
                'has_settings_on_main' => false,
                'admin_url'            => 'admin.php?page=lx-kit-woo-flash-sale',
            ],
            'woo_global_services' => [
                'label'                => 'Woo: Add-on Service (Dịch vụ kèm sản phẩm)',
                'group'                => 'WooCommerce Mở rộng',
                'tier'                 => 'pro',
                'desc'                 => 'Bảng dịch vụ mua kèm (chọn 1 / chọn nhiều), tự cộng tiền vào giỏ hàng và lưu vào đơn.',
                'has_settings_on_main' => false,
                'admin_url'            => 'admin.php?page=lx-kit-woo-global-services',
            ],
            'woo_support_tickets' => [
                'label'                => 'Woo: Ticket Hỗ trợ Khách hàng',
                'group'                => 'WooCommerce Mở rộng',
                'tier'                 => 'pro',
                'desc'                 => 'Hệ thống Ticket trao đổi giữa khách hàng đã mua và quản trị viên ngay trong My Account.',
                'has_settings_on_main' => true,
                'admin_url'            => 'admin.php?page=lx-support-tickets',
            ],
            'woo_google_login' => [
                'label'                => 'Woo: Đăng nhập Google (One Tap & OAuth)',
                'group'                => 'WooCommerce Mở rộng',
                'tier'                 => 'pro',
                'desc'                 => 'Đăng nhập / đăng ký nhanh bằng Google trên form Tài khoản và Google One Tap.',
                'has_settings_on_main' => false,
                'admin_url'            => 'admin.php?page=lx-kit-woo-google-login',
            ],
            'woo_telegram' => [
                'label'                => 'Woo: Thông báo Đơn hàng & Lead qua Telegram',
                'group'                => 'WooCommerce Mở rộng',
                'tier'                 => 'pro',
                'desc'                 => 'Gửi tin nhắn Telegram tức thì khi có đơn hàng mới hoặc Lead tư vấn.',
                'has_settings_on_main' => false,
                'admin_url'            => 'admin.php?page=lx-kit-woo-telegram',
            ],
            'woo_vn_enhance' => [
                'label'                => 'Woo: Địa chỉ VN 2 cấp, Đặt lại đơn & Ngôn ngữ Woo',
                'group'                => 'WooCommerce Mở rộng',
                'tier'                 => 'pro',
                'desc'                 => 'Địa chỉ hành chính 2 cấp (Tỉnh/TP - Xã/Phường), nút Đặt lại đơn, Đánh giá đơn và dịch Woo.',
                'has_settings_on_main' => true,
                'admin_url'            => 'admin.php?page=lx-kit-pro',
            ],
            'woo_grab_express' => [
                'label'                => 'Woo: Vận chuyển (GrabExpress & GHTK)',
                'group'                => 'WooCommerce Mở rộng',
                'tier'                 => 'pro',
                'desc'                 => 'Tích hợp 2 nhà vận chuyển: GrabExpress (giao nội thành gần cửa hàng kèm khung giờ) và GHTK (toàn quốc & nội thành, địa chỉ 3 cấp).',
                'has_settings_on_main' => false,
                'admin_url'            => 'admin.php?page=lx-kit-woo-shipping',
            ],
        ];
    }

    /**
     * Các gói chọn nhanh trong màn hình cấp Key của tác giả.
     *
     * @return array<string, array>
     */
    public static function get_module_presets()
    {
        $catalog  = self::get_module_catalog();
        $all_mods = array_keys($catalog);

        return [
            'pro_all' => [
                'label'   => 'Tất cả gói PRO',
                'modules' => $all_mods,
            ],
            'ai' => [
                'label'   => 'Gói AI Suite',
                'modules' => ['global_ai', 'chatbot_conversion', 'seo_tools', 'cf7_ai_mail', 'woo_ai_cart', 'woo_ai_import'],
            ],
            'security' => [
                'label'   => 'Gói Bảo Mật Toàn Diện',
                'modules' => ['security_cerber', 'security_scanner'],
            ],
            'woo_pro' => [
                'label'   => 'Gói WooCommerce Pro',
                'modules' => [
                    'woo_smart_product', 'woo_smart_order', 'woo_ai_import', 'woo_ai_cart',
                    'woo_wallet', 'woo_affiliate', 'woo_flash_sale', 'woo_global_services',
                    'woo_support_tickets', 'woo_google_login', 'zalo_login', 'woo_telegram', 'woo_vn_enhance', 'woo_grab_express',
                ],
            ],
        ];
    }

    /**
     * Nạp thư viện Sodium (dùng ext-sodium nếu có, fallback sodium_compat có sẵn trong WP Core).
     *
     * @return bool
     */
    private static function ensure_sodium_loaded()
    {
        if (function_exists('sodium_crypto_sign_verify_detached') && function_exists('sodium_crypto_sign_detached')) {
            return true;
        }
        $compat = ABSPATH . WPINC . '/sodium_compat/autoload.php';
        if (file_exists($compat)) {
            require_once $compat;
        }
        return function_exists('sodium_crypto_sign_verify_detached') && function_exists('sodium_crypto_sign_detached');
    }

    private static function base64url_encode($data)
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base64url_decode($input)
    {
        $input = strtr((string) $input, '-_', '+/');
        $pad   = strlen($input) % 4;
        if ($pad > 0) {
            $input .= str_repeat('=', 4 - $pad);
        }
        return base64_decode($input, true);
    }

    /**
     * Chuẩn hóa tên miền (bỏ protocol, port, đường dẫn và tiền tố www.).
     *
     * @param string $url_or_domain
     * @return string
     */
    public static function normalize_domain($url_or_domain)
    {
        $raw = trim((string) $url_or_domain);
        if ($raw === '') {
            return '';
        }

        if (strpos($raw, '://') === false) {
            $raw = 'http://' . $raw;
        }

        $host = function_exists('wp_parse_url') ? wp_parse_url($raw, PHP_URL_HOST) : parse_url($raw, PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            return '';
        }

        $host = strtolower(trim($host, " .\t\n\r"));
        if (strpos($host, 'www.') === 0) {
            $host = substr($host, 4);
        }

        return $host;
    }

    /**
     * Lấy tên miền chuẩn hóa của website hiện tại.
     *
     * @return string
     */
    public static function get_current_domain()
    {
        return self::normalize_domain(home_url('/'));
    }

    /**
     * Ký tạo License Key mới (dành cho màn hình ẩn &mod=admin).
     *
     * @param string $license_id
     * @param string $domain
     * @param array  $modules
     * @param int    $expires_at
     * @return string|WP_Error
     */
    public static function sign_license($license_id, $domain, array $modules, $expires_at = 0)
    {
        if (!self::ensure_sodium_loaded()) {
            return new WP_Error('no_sodium', __('Máy chủ không hỗ trợ ký chữ ký số Ed25519.', 'lx-landing'));
        }

        $domain = self::normalize_domain($domain);
        if ($domain === '') {
            return new WP_Error('invalid_domain', __('Tên miền không hợp lệ.', 'lx-landing'));
        }

        $catalog       = self::get_module_catalog();
        $clean_modules = [];
        foreach ($modules as $slug) {
            $slug = sanitize_key((string) $slug);
            if ($slug !== '' && isset($catalog[$slug])) {
                $clean_modules[$slug] = $slug;
            }
        }

        if ($license_id === '') {
            try {
                $rand = strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
            } catch (Throwable $e) {
                $rand = strtoupper(substr(md5(uniqid('', true)), 0, 5));
            }
            $license_id = 'LX-' . gmdate('ymd') . '-' . $rand;
        }

        $payload = [
            'v'   => 1,
            'id'  => sanitize_text_field((string) $license_id),
            'd'   => $domain,
            'm'   => array_values($clean_modules),
            'iat' => time(),
            'exp' => max(0, (int) $expires_at),
        ];

        $json = wp_json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return new WP_Error('json_error', __('Không thể mã hóa dữ liệu License.', 'lx-landing'));
        }

        $secret = base64_decode((string) LX_KIT_PRO_LICENSE_SECRET_KEY, true);
        if (!is_string($secret) || strlen($secret) !== 64) {
            return new WP_Error('invalid_secret', __('Private Key không hợp lệ.', 'lx-landing'));
        }

        $payload_b64 = self::base64url_encode($json);
        $sig         = sodium_crypto_sign_detached($payload_b64, $secret);
        $sig_b64     = self::base64url_encode($sig);

        return self::KEY_PREFIX . '.' . $payload_b64 . '.' . $sig_b64;
    }

    /**
     * Giải mã & xác thực chuỗi License Key bằng Ed25519 Public Key.
     *
     * @param string $raw_key
     * @param bool   $skip_domain_check Chỉ dùng khi tác giả soi key của domain khác trong &mod=admin
     * @return array{valid:bool, status:string, message:string, license_id:string, domain:string, modules:array, issued_at:int, expires_at:int}
     */
    public function verify_key($raw_key, $skip_domain_check = false)
    {
        $result = [
            'valid'      => false,
            'status'     => 'missing',
            'message'    => __('Chưa nhập License Key.', 'lx-landing'),
            'license_id' => '',
            'domain'     => '',
            'modules'    => [],
            'issued_at'  => 0,
            'expires_at' => 0,
        ];

        $raw_key = trim((string) preg_replace('/\s+/', '', (string) $raw_key));
        if ($raw_key === '') {
            return $result;
        }

        $parts = explode('.', $raw_key);
        if (count($parts) !== 3 || $parts[0] !== self::KEY_PREFIX) {
            $result['status']  = 'invalid_format';
            $result['message'] = __('Định dạng License Key không hợp lệ.', 'lx-landing');
            return $result;
        }

        if (!self::ensure_sodium_loaded()) {
            $result['status']  = 'crypto_unavailable';
            $result['message'] = __('Máy chủ không hỗ trợ xác thực chữ ký số Ed25519.', 'lx-landing');
            return $result;
        }

        $pub_key = base64_decode((string) LX_KIT_PRO_LICENSE_PUBLIC_KEY, true);
        if (!is_string($pub_key) || strlen($pub_key) !== 32) {
            $result['status']  = 'invalid_public_key';
            $result['message'] = __('Public Key cấu hình trong plugin không hợp lệ.', 'lx-landing');
            return $result;
        }

        $payload_b64 = $parts[1];
        $sig         = self::base64url_decode($parts[2]);
        $payload_raw = self::base64url_decode($payload_b64);

        if ($sig === false || strlen($sig) !== 64 || $payload_raw === false) {
            $result['status']  = 'invalid_signature';
            $result['message'] = __('License Key bị hỏng hoặc sai chữ ký.', 'lx-landing');
            return $result;
        }

        $sig_ok = false;
        try {
            $sig_ok = sodium_crypto_sign_verify_detached($sig, $payload_b64, $pub_key);
        } catch (Throwable $e) {
            $sig_ok = false;
        }

        if (!$sig_ok) {
            $result['status']  = 'invalid_signature';
            $result['message'] = __('License Key không hợp lệ hoặc đã bị chỉnh sửa.', 'lx-landing');
            return $result;
        }

        $payload = json_decode($payload_raw, true);
        if (!is_array($payload) || (int) ($payload['v'] ?? 0) !== 1) {
            $result['status']  = 'invalid_payload';
            $result['message'] = __('Dữ liệu bên trong License Key không hợp lệ.', 'lx-landing');
            return $result;
        }

        $key_domain     = self::normalize_domain((string) ($payload['d'] ?? ''));
        $current_domain = self::get_current_domain();
        $issued_at      = isset($payload['iat']) ? (int) $payload['iat'] : 0;
        $expires_at     = isset($payload['exp']) ? (int) $payload['exp'] : 0;
        $license_id     = isset($payload['id']) ? sanitize_text_field((string) $payload['id']) : '';

        $catalog       = self::get_module_catalog();
        $raw_modules   = isset($payload['m']) && is_array($payload['m']) ? $payload['m'] : [];
        $valid_modules = [];
        foreach ($raw_modules as $slug) {
            $slug = sanitize_key((string) $slug);
            if ($slug !== '' && isset($catalog[$slug])) {
                $valid_modules[$slug] = $slug;
            }
        }
        $valid_modules = array_values($valid_modules);

        $result['license_id'] = $license_id;
        $result['domain']     = $key_domain;
        $result['modules']    = $valid_modules;
        $result['issued_at']  = $issued_at;
        $result['expires_at'] = $expires_at;

        if (!$skip_domain_check && ($key_domain === '' || $key_domain !== $current_domain)) {
            $result['status']  = 'domain_mismatch';
            $result['message'] = sprintf(
                __('Key này được cấp riêng cho tên miền "%1$s". Website hiện tại là "%2$s".', 'lx-landing'),
                $key_domain !== '' ? $key_domain : '—',
                $current_domain !== '' ? $current_domain : '—'
            );
            return $result;
        }

        if (!$skip_domain_check && $expires_at > 0 && time() > $expires_at) {
            $result['status']  = 'expired';
            $result['message'] = sprintf(
                __('License Key đã hết hạn vào ngày %s. Vui lòng liên hệ gia hạn.', 'lx-landing'),
                wp_date('d/m/Y H:i', $expires_at)
            );
            return $result;
        }

        $result['valid']   = true;
        $result['status']  = 'active';
        $result['message'] = __('Bản quyền hợp lệ và đang hoạt động.', 'lx-landing');
        return $result;
    }

    /**
     * Lấy trạng thái License hiện tại đã lưu trong DB (cache trong request).
     *
     * @param bool $force_refresh
     * @return array
     */
    public function get_status($force_refresh = false)
    {
        if (!$force_refresh && $this->verified_cache !== null) {
            return $this->verified_cache;
        }

        $saved_key = (string) get_option(self::OPTION_LICENSE_KEY, '');
        $this->verified_cache = $this->verify_key($saved_key);
        return $this->verified_cache;
    }

    /**
     * Kiểm tra một module cụ thể có được mở khóa bởi License Key hay không.
     *
     * @param string $module_slug
     * @return bool
     */
    public function is_module_enabled($module_slug)
    {
        $status = $this->get_status();
        if (empty($status['valid'])) {
            return false;
        }
        return in_array((string) $module_slug, $status['modules'], true);
    }

    /**
     * Lấy danh sách slug các module đang được mở khóa.
     *
     * @return array
     */
    public function get_enabled_modules()
    {
        $status = $this->get_status();
        return !empty($status['valid']) ? $status['modules'] : [];
    }

    /**
     * Kiểm tra có ít nhất 1 module đang hiển thị cấu hình trên trang Cài đặt chung (lx-kit-pro) hay không.
     *
     * @return bool
     */
    public function has_general_settings()
    {
        $enabled = $this->get_enabled_modules();
        if (empty($enabled)) {
            return false;
        }
        $catalog = self::get_module_catalog();
        $ai_mods = ['global_ai', 'seo_tools', 'cf7_ai_mail', 'form_lead_inbox', 'chatbot_conversion', 'woo_ai_cart', 'woo_ai_import'];

        foreach ($enabled as $slug) {
            if (!empty($catalog[$slug]['has_settings_on_main']) || in_array($slug, $ai_mods, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Đăng ký menu cấp 1 "LX Kit Pro" sớm (priority 20 — TRƯỚC LX_Kit_UI ở priority 25)
     * khi chưa có trang Cài đặt chung hoặc đang ở màn hình ẩn &mod=admin.
     * Nhờ đó mọi submenu bán lẻ (Google Login, Zalo Login, Cookie, Flash Sale, Telegram, Smart Translate...)
     * đều gắn đúng vào parent menu đã tồn tại và tạo URL admin.php?page=... hợp lệ.
     */
    public function register_parent_menu()
    {
        if (self::is_author_console_request()) {
            add_menu_page(
                __('LX Kit Pro — Quản trị License', 'lx-landing'),
                __('LX Kit Pro', 'lx-landing'),
                'manage_options',
                'lx-kit-pro',
                [$this, 'render_author_console'],
                'dashicons-superhero-alt',
                3
            );

            if (!$this->has_general_settings()) {
                add_submenu_page(
                    'lx-kit-pro',
                    __('Bản quyền LX Kit Pro', 'lx-landing'),
                    __('Bản quyền', 'lx-landing'),
                    'manage_options',
                    'lx-kit-pro',
                    [$this, 'render_author_console'],
                    0
                );
            }
            return;
        }

        if (!$this->has_general_settings()) {
            add_menu_page(
                __('LX Kit Pro — Bản quyền', 'lx-landing'),
                __('LX Kit Pro', 'lx-landing'),
                'manage_options',
                'lx-kit-pro',
                [$this, 'render_license_page'],
                'dashicons-superhero-alt',
                3
            );

            add_submenu_page(
                'lx-kit-pro',
                __('Bản quyền LX Kit Pro', 'lx-landing'),
                __('Bản quyền (Nhập Key)', 'lx-landing'),
                'manage_options',
                'lx-kit-pro',
                [$this, 'render_license_page'],
                0
            );
        }
    }

    /**
     * Đăng ký submenu "Bản quyền (Nhập Key)" (priority 26 — SAU khi LX_Kit_UI đăng ký menu cha ở priority 25).
     */
    public function register_admin_menus()
    {
        if ($this->has_general_settings()) {
            add_submenu_page(
                'lx-kit-pro',
                __('Bản quyền & Nhập Key', 'lx-landing'),
                __('Bản quyền (Nhập Key)', 'lx-landing'),
                'manage_options',
                self::MENU_SLUG,
                [$this, 'render_license_page'],
                1
            );
        }
    }

    /**
     * Hiển thị thông báo nhắc nhập License Key ở Dashboard / Plugins khi chưa kích hoạt.
     */
    public function render_unlicensed_admin_notice()
    {
        if (!current_user_can('manage_options') || self::is_author_console_request()) {
            return;
        }

        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        if (in_array($page, ['lx-kit-pro', self::MENU_SLUG], true)) {
            return;
        }

        global $pagenow;
        if (!in_array($pagenow, ['index.php', 'plugins.php'], true)) {
            return;
        }

        $status = $this->get_status();
        if (!empty($status['valid'])) {
            return;
        }

        $license_url = admin_url('admin.php?page=' . ($this->has_general_settings() ? self::MENU_SLUG : 'lx-kit-pro'));
        echo '<div class="notice notice-warning is-dismissible"><p>';
        echo '<strong>' . esc_html__('LX Kit Pro:', 'lx-landing') . '</strong> ';
        echo esc_html__('Plugin chưa được kích hoạt License Key (các chức năng đang tạm ẩn).', 'lx-landing') . ' ';
        echo '<a href="' . esc_url($license_url) . '" class="button button-primary button-small" style="margin-left:8px;">'
            . esc_html__('Nhập License Key ngay', 'lx-landing') . '</a>';
        echo '</p></div>';
    }

    /**
     * Hiển thị popup cảnh báo liên tục trong WP Admin khi License sắp hết hạn hoặc đã hết hạn.
     */
    public function render_expiry_renewal_popup()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $is_test_preview = (
            self::is_author_console_request()
            && self::is_author_console_unlocked()
            && isset($_GET['test_expiry_popup'])
            && $_GET['test_expiry_popup'] === '1'
        );

        if (self::is_author_console_request() && !$is_test_preview) {
            return;
        }

        if ($is_test_preview) {
            $live_status    = $this->get_status();
            $is_expired     = false;
            $is_near_expiry = true;
            $exp            = time() + (3 * DAY_IN_SECONDS);
            $active_slugs   = !empty($live_status['modules']) ? (array) $live_status['modules'] : [];
        } else {
            $status         = $this->get_status();
            $exp            = (int) ($status['expires_at'] ?? 0);
            $is_expired     = ($status['status'] === 'expired');
            $is_near_expiry = (!empty($status['valid']) && $exp > 0 && ($exp - time()) <= (self::NEAR_EXPIRY_DAYS * DAY_IN_SECONDS));
            $active_slugs   = !empty($status['modules']) ? (array) $status['modules'] : [];
        }

        if (!$is_expired && !$is_near_expiry) {
            return;
        }

        $days_left   = $exp > 0 ? max(0, (int) ceil(($exp - time()) / DAY_IN_SECONDS)) : 0;
        $exp_date    = $exp > 0 ? wp_date('d/m/Y H:i', $exp) : '';
        $is_frontend = !is_admin();

        // Trên giao diện FE: chỉ hiển thị thông báo gia hạn chung chung, không lộ tên plugin hay danh sách chức năng
        if ($is_frontend) {
            $fe_title = $is_expired
                ? __('Bản quyền hệ thống đã hết hạn', 'lx-landing')
                : sprintf(__('Bản quyền hệ thống sắp hết hạn (còn %d ngày)', 'lx-landing'), $days_left);
            $fe_desc = $is_expired
                ? __('Dịch vụ bản quyền của website đã hết hạn. Vui lòng gia hạn để duy trì hoạt động ổn định và tránh gián đoạn.', 'lx-landing')
                : __('Dịch vụ bản quyền của website sắp hết hạn. Vui lòng gia hạn sớm để duy trì hoạt động ổn định và tránh gián đoạn.', 'lx-landing');
            ?>
            <style id="lx-license-expiry-fe-css">
                #lx-sys-renew-banner {
                    position: fixed;
                    right: 16px;
                    bottom: 16px;
                    z-index: 999995;
                    width: calc(100% - 32px);
                    max-width: 380px;
                    padding: 14px 16px;
                    background: #ffffff;
                    border: 1px solid #fecaca;
                    border-left: 4px solid #dc2626;
                    border-radius: 10px;
                    box-shadow: 0 12px 32px rgba(15, 23, 42, 0.18);
                    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
                    color: #1e293b;
                    font-size: 13px;
                    line-height: 1.5;
                    box-sizing: border-box;
                }
                .lx-sys-renew-top {
                    display: flex;
                    align-items: flex-start;
                    justify-content: space-between;
                    gap: 10px;
                    margin-bottom: 4px;
                }
                .lx-sys-renew-title {
                    margin: 0;
                    font-size: 13.5px;
                    font-weight: 700;
                    color: #b91c1c;
                    line-height: 1.35;
                }
                .lx-sys-renew-close {
                    background: transparent;
                    border: 0;
                    color: #64748b;
                    font-size: 18px;
                    line-height: 1;
                    padding: 0 2px;
                    cursor: pointer;
                    flex-shrink: 0;
                }
                .lx-sys-renew-close:hover {
                    color: #0f172a;
                }
                .lx-sys-renew-desc {
                    margin: 0 0 8px;
                    color: #475569;
                    font-size: 12.5px;
                }
                .lx-sys-renew-meta {
                    font-size: 12px;
                    color: #64748b;
                    margin-bottom: 10px;
                }
                .lx-sys-renew-link {
                    display: inline-flex;
                    align-items: center;
                    padding: 6px 12px;
                    border-radius: 6px;
                    background: #dc2626;
                    color: #ffffff !important;
                    font-size: 12.5px;
                    font-weight: 600;
                    text-decoration: none !important;
                }
                .lx-sys-renew-link:hover {
                    background: #b91c1c;
                    color: #ffffff !important;
                }
            </style>
            <div id="lx-sys-renew-banner" role="status" aria-live="polite" style="display:none;">
                <div class="lx-sys-renew-top">
                    <p class="lx-sys-renew-title"><?php echo esc_html($fe_title); ?></p>
                    <button type="button" class="lx-sys-renew-close" id="lx-sys-renew-close" aria-label="<?php echo esc_attr__('Đóng', 'lx-landing'); ?>">&times;</button>
                </div>
                <p class="lx-sys-renew-desc"><?php echo esc_html($fe_desc); ?></p>
                <?php if ($exp_date !== '') : ?>
                    <div class="lx-sys-renew-meta">
                        <?php echo sprintf(esc_html__('Thời điểm hết hạn: %s', 'lx-landing'), '<strong>' . esc_html($exp_date) . '</strong>'); ?>
                    </div>
                <?php endif; ?>
                <a href="<?php echo esc_url(admin_url()); ?>" class="lx-sys-renew-link">
                    <?php echo esc_html__('Kiểm tra & gia hạn', 'lx-landing'); ?>
                </a>
            </div>
            <script>
            (function() {
                var box = document.getElementById('lx-sys-renew-banner');
                var btn = document.getElementById('lx-sys-renew-close');
                var snoozeKey = 'lx_kit_expiry_snooze_until';
                var snoozeMs = 2 * 60 * 60 * 1000;
                function isSnoozed() {
                    if (document.cookie.indexOf('lx_kit_expiry_snooze=1') !== -1) return true;
                    try {
                        var until = parseInt(localStorage.getItem(snoozeKey) || '0', 10);
                        if (until && Date.now() < until) return true;
                    } catch (e) {}
                    return false;
                }
                if (box && !isSnoozed()) {
                    box.style.display = 'block';
                }
                if (btn && box) {
                    btn.addEventListener('click', function() {
                        box.style.display = 'none';
                        document.cookie = 'lx_kit_expiry_snooze=1; path=/; max-age=7200';
                        try { localStorage.setItem(snoozeKey, String(Date.now() + snoozeMs)); } catch (e) {}
                    });
                }
            })();
            </script>
            <?php
            return;
        }

        // Nhóm danh sách module đang sử dụng theo catalog để khách hàng nắm rõ các tính năng bị ảnh hưởng (chỉ hiển thị trong WP Admin)
        $catalog        = self::get_module_catalog();
        $grouped_mods   = [];
        $active_total   = 0;
        $pro_total      = 0;
        foreach ($active_slugs as $slug) {
            $slug = (string) $slug;
            if (!isset($catalog[$slug])) {
                continue;
            }
            $meta  = $catalog[$slug];
            $group = !empty($meta['group']) ? (string) $meta['group'] : __('Khác', 'lx-landing');
            $grouped_mods[$group][] = [
                'label' => (string) $meta['label'],
                'tier'  => 'pro',
            ];
            $active_total++;
            $pro_total++;
        }

        $zalo_phone  = self::RENEWAL_ZALO_PHONE;
        $zalo_url    = 'https://zalo.me/' . $zalo_phone;
        $license_url = admin_url('admin.php?page=' . ($this->has_general_settings() ? self::MENU_SLUG : 'lx-kit-pro'));

        $headline = $is_expired
            ? __('Bản quyền LX Kit Pro đã hết hạn!', 'lx-landing')
            : sprintf(__('Bản quyền LX Kit Pro sắp hết hạn (còn %d ngày)!', 'lx-landing'), $days_left);
        ?>
        <style id="lx-license-expiry-popup-css">
            #lx-license-expiry-backdrop {
                position: fixed;
                inset: 0;
                z-index: 999995;
                background: rgba(15, 23, 42, 0.68);
                backdrop-filter: blur(3px);
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 16px;
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            }
            #lx-license-expiry-modal {
                position: relative;
                width: 100%;
                max-width: 600px;
                max-height: 92vh;
                display: flex;
                flex-direction: column;
                background: #ffffff;
                border-radius: 16px;
                border: 1px solid #fecaca;
                box-shadow: 0 24px 60px rgba(15, 23, 42, 0.35);
                overflow: hidden;
                animation: lxExpiryPopIn 0.22s ease-out;
            }
            @keyframes lxExpiryPopIn {
                from { opacity: 0; transform: scale(0.95); }
                to { opacity: 1; transform: scale(1); }
            }
            .lx-exp-head {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                padding: 15px 20px;
                background: linear-gradient(135deg, #b91c1c 0%, #dc2626 55%, #ea580c 100%);
                color: #ffffff;
                flex-shrink: 0;
            }
            .lx-exp-head-left {
                display: flex;
                align-items: center;
                gap: 10px;
            }
            .lx-exp-head h2 {
                margin: 0;
                font-size: 17px;
                font-weight: 700;
                color: #ffffff;
                line-height: 1.3;
            }
            .lx-exp-close {
                background: rgba(255, 255, 255, 0.18);
                border: none;
                color: #ffffff;
                width: 30px;
                height: 30px;
                border-radius: 999px;
                font-size: 18px;
                line-height: 1;
                cursor: pointer;
                flex-shrink: 0;
            }
            .lx-exp-close:hover {
                background: rgba(255, 255, 255, 0.32);
            }
            .lx-exp-body {
                padding: 16px 20px 18px;
                color: #1e293b;
                font-size: 13px;
                line-height: 1.55;
                overflow-y: auto;
            }
            .lx-exp-warn-box {
                padding: 12px 14px;
                border-radius: 10px;
                background: #fef2f2;
                border: 1px solid #fecaca;
                color: #991b1b;
                margin-bottom: 14px;
            }
            .lx-exp-modules-box {
                margin-bottom: 14px;
                border: 1px solid #e2e8f0;
                border-radius: 10px;
                background: #f8fafc;
                overflow: hidden;
            }
            .lx-exp-modules-head {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 8px;
                padding: 9px 12px;
                background: #f1f5f9;
                border-bottom: 1px solid #e2e8f0;
                font-size: 12.5px;
                font-weight: 700;
                color: #0f172a;
            }
            .lx-exp-modules-head-left {
                display: flex;
                align-items: center;
                gap: 6px;
            }
            .lx-exp-modules-head-left .dashicons {
                width: 16px;
                height: 16px;
                font-size: 16px;
                color: #2563eb;
            }
            .lx-exp-modules-badge {
                flex-shrink: 0;
                padding: 2px 8px;
                border-radius: 999px;
                background: #dbeafe;
                color: #1d4ed8;
                font-size: 11px;
                font-weight: 700;
            }
            .lx-exp-modules-list {
                max-height: 176px;
                overflow-y: auto;
                padding: 10px 12px;
                display: flex;
                flex-direction: column;
                gap: 10px;
            }
            .lx-exp-mod-group-title {
                font-size: 11px;
                font-weight: 700;
                text-transform: uppercase;
                letter-spacing: 0.3px;
                color: #64748b;
                margin-bottom: 5px;
            }
            .lx-exp-mod-chips {
                display: flex;
                flex-wrap: wrap;
                gap: 5px;
            }
            .lx-exp-mod-chip {
                display: inline-flex;
                align-items: center;
                gap: 5px;
                padding: 3px 8px;
                border-radius: 6px;
                background: #ffffff;
                border: 1px solid #e2e8f0;
                color: #334155;
                font-size: 11.5px;
                line-height: 1.35;
                font-weight: 500;
            }
            .lx-exp-mod-chip.is-pro {
                border-color: #bfdbfe;
                background: #eff6ff;
                color: #1e40af;
            }
            .lx-exp-mod-dot {
                width: 6px;
                height: 6px;
                border-radius: 50%;
                background: #94a3b8;
                flex-shrink: 0;
            }
            .lx-exp-mod-chip.is-pro .lx-exp-mod-dot {
                background: #2563eb;
            }
            .lx-exp-plans {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 10px;
                margin-bottom: 14px;
            }
            @media (max-width: 500px) {
                .lx-exp-plans { grid-template-columns: 1fr; }
            }
            .lx-exp-plan {
                padding: 12px 14px;
                border-radius: 10px;
                border: 1px solid #e2e8f0;
                background: #f8fafc;
            }
            .lx-exp-plan.is-best {
                border-color: #2563eb;
                background: #eff6ff;
            }
            .lx-exp-plan-title {
                font-size: 12.5px;
                font-weight: 700;
                color: #475569;
                margin-bottom: 4px;
            }
            .lx-exp-plan.is-best .lx-exp-plan-title {
                color: #1d4ed8;
            }
            .lx-exp-plan-price {
                font-size: 20px;
                font-weight: 800;
                color: #0f172a;
            }
            .lx-exp-plan-sub {
                font-size: 11.5px;
                color: #64748b;
                margin-top: 2px;
            }
            .lx-exp-actions {
                display: flex;
                flex-wrap: wrap;
                gap: 8px;
            }
            .lx-exp-btn-zalo {
                flex: 1 1 auto;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 6px;
                padding: 10px 16px;
                border-radius: 8px;
                background: #0068ff;
                color: #ffffff !important;
                font-size: 13.5px;
                font-weight: 700;
                text-decoration: none;
            }
            .lx-exp-btn-zalo:hover {
                background: #0054cc;
            }
            .lx-exp-btn-copy,
            .lx-exp-btn-key {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                padding: 10px 14px;
                border-radius: 8px;
                border: 1px solid #cbd5e1;
                background: #ffffff;
                color: #0f172a !important;
                font-size: 13px;
                font-weight: 600;
                cursor: pointer;
                text-decoration: none;
            }
            .lx-exp-btn-copy:hover,
            .lx-exp-btn-key:hover {
                background: #f1f5f9;
            }
        </style>

        <div id="lx-license-expiry-backdrop" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr($headline); ?>"<?php echo $is_test_preview ? '' : ' style="display:none;"'; ?>>
            <div id="lx-license-expiry-modal">
                <div class="lx-exp-head">
                    <div class="lx-exp-head-left">
                        <span class="dashicons dashicons-warning" style="font-size:24px;width:24px;height:24px;"></span>
                        <h2><?php echo esc_html($headline); ?></h2>
                    </div>
                    <button type="button" class="lx-exp-close" id="lx-exp-close-btn" title="<?php echo esc_attr__('Đóng', 'lx-landing'); ?>">&times;</button>
                </div>
                <div class="lx-exp-body">
                    <div class="lx-exp-warn-box">
                        <div style="font-weight:700;margin-bottom:6px;font-size:14px;">
                            <?php echo esc_html__('Cảnh báo rủi ro bảo mật & gián đoạn hệ thống:', 'lx-landing'); ?>
                        </div>
                        <p style="margin:0 0 8px;">
                            <?php echo esc_html__('Trong thời đại AI tự động hóa, các hệ thống bot tấn công dò mật khẩu (Brute-Force), rà quét lỗ hổng plugin, chèn mã độc và spam form hoạt động liên tục 24/7 từ xa — chỉ một sơ hở nhỏ cũng có thể khiến website bị chiếm quyền, mất dữ liệu đơn hàng hoặc tụt thứ hạng Google.', 'lx-landing'); ?>
                        </p>
                        <p style="margin:0;">
                            <?php echo esc_html__('LX Kit Pro đang đóng vai trò lá chắn tự động bảo vệ website của bạn từ xa (tường lửa đăng nhập, khóa IP tấn công, giám sát & quét mã độc, bảo vệ file hệ thống và các công cụ vận hành bán hàng). Khi hết hạn, toàn bộ lớp khiên bảo vệ và tiện ích Pro sẽ ngừng hoạt động — hãy gia hạn ngay (chỉ ~1.400đ/ngày) để website luôn an toàn và ổn định.', 'lx-landing'); ?>
                        </p>
                        <?php if ($exp_date !== '') : ?>
                            <div style="margin-top:8px;font-size:12.5px;">
                                <?php echo sprintf(esc_html__('Thời điểm hết hạn: %s', 'lx-landing'), '<strong>' . esc_html($exp_date) . '</strong>'); ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($active_total > 0) : ?>
                        <div class="lx-exp-modules-box">
                            <div class="lx-exp-modules-head">
                                <div class="lx-exp-modules-head-left">
                                    <span class="dashicons dashicons-screenoptions"></span>
                                    <span>
                                        <?php
                                        echo esc_html(
                                            $is_expired
                                                ? sprintf(__('Các chức năng đang bị tạm ngừng (%d chức năng):', 'lx-landing'), $active_total)
                                                : sprintf(__('Các chức năng đang sử dụng sẽ bị gián đoạn (%d chức năng):', 'lx-landing'), $active_total)
                                        );
                                        ?>
                                    </span>
                                </div>
                                <?php if ($pro_total > 0) : ?>
                                    <span class="lx-exp-modules-badge"><?php echo sprintf(esc_html__('%d Pro', 'lx-landing'), $pro_total); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="lx-exp-modules-list">
                                <?php foreach ($grouped_mods as $group_name => $items) : ?>
                                    <div class="lx-exp-mod-group">
                                        <div class="lx-exp-mod-group-title">
                                            <?php echo esc_html($group_name); ?> (<?php echo (int) count($items); ?>)
                                        </div>
                                        <div class="lx-exp-mod-chips">
                                            <?php foreach ($items as $mod_item) : ?>
                                                <span class="lx-exp-mod-chip<?php echo $mod_item['tier'] === 'pro' ? ' is-pro' : ''; ?>">
                                                    <span class="lx-exp-mod-dot" aria-hidden="true"></span>
                                                    <span><?php echo esc_html($mod_item['label']); ?></span>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="lx-exp-plans">
                        <div class="lx-exp-plan">
                            <div class="lx-exp-plan-title"><?php echo esc_html__('Gói gia hạn 6 tháng', 'lx-landing'); ?></div>
                            <div class="lx-exp-plan-price">299.000đ</div>
                            <div class="lx-exp-plan-sub"><?php echo esc_html__('~49.800đ / tháng — Đầy đủ bảo mật & tính năng', 'lx-landing'); ?></div>
                        </div>
                        <div class="lx-exp-plan is-best">
                            <div class="lx-exp-plan-title"><?php echo esc_html__('Gói gia hạn 1 năm (Tiết kiệm)', 'lx-landing'); ?></div>
                            <div class="lx-exp-plan-price">499.000đ</div>
                            <div class="lx-exp-plan-sub"><?php echo esc_html__('~1.400đ / ngày — Tiết kiệm 99.000đ', 'lx-landing'); ?></div>
                        </div>
                    </div>

                    <div class="lx-exp-actions">
                        <a href="<?php echo esc_url($zalo_url); ?>" target="_blank" rel="noopener noreferrer" class="lx-exp-btn-zalo">
                            <?php echo sprintf(esc_html__('Liên hệ Zalo gia hạn: %s', 'lx-landing'), esc_html($zalo_phone)); ?>
                        </a>
                        <button type="button" class="lx-exp-btn-copy" id="lx-exp-copy-zalo" data-phone="<?php echo esc_attr($zalo_phone); ?>">
                            <?php echo esc_html__('Copy SĐT', 'lx-landing'); ?>
                        </button>
                        <a href="<?php echo esc_url($license_url); ?>" class="lx-exp-btn-key">
                            <?php echo esc_html__('Nhập Key', 'lx-landing'); ?>
                        </a>
                    </div>
                </div>
            </div>
        </div>
        <script>
        (function() {
            var isTest   = <?php echo $is_test_preview ? 'true' : 'false'; ?>;
            var backdrop = document.getElementById('lx-license-expiry-backdrop');
            var closeBtn = document.getElementById('lx-exp-close-btn');
            var copyBtn  = document.getElementById('lx-exp-copy-zalo');
            var snoozeKey = 'lx_kit_expiry_snooze_until';
            var snoozeMs  = 2 * 60 * 60 * 1000;

            function isSnoozed() {
                if (isTest) return false;
                if (document.cookie.indexOf('lx_kit_expiry_snooze=1') !== -1) {
                    return true;
                }
                try {
                    var until = parseInt(localStorage.getItem(snoozeKey) || '0', 10);
                    if (until && Date.now() < until) {
                        return true;
                    }
                } catch (e) {}
                return false;
            }

            function setSnooze() {
                if (isTest) return;
                document.cookie = 'lx_kit_expiry_snooze=1; path=/; max-age=7200';
                try {
                    localStorage.setItem(snoozeKey, String(Date.now() + snoozeMs));
                } catch (e) {}
            }

            if (backdrop && !isSnoozed()) {
                backdrop.style.display = 'flex';
            }

            if (closeBtn && backdrop) {
                closeBtn.addEventListener('click', function() {
                    backdrop.style.display = 'none';
                    setSnooze();
                });
            }
            if (copyBtn) {
                copyBtn.addEventListener('click', function() {
                    var phone = copyBtn.getAttribute('data-phone') || '';
                    if (!phone) return;
                    if (navigator.clipboard && window.isSecureContext) {
                        navigator.clipboard.writeText(phone);
                    } else {
                        var tmp = document.createElement('input');
                        tmp.value = phone;
                        document.body.appendChild(tmp);
                        tmp.select();
                        try { document.execCommand('copy'); } catch (e) {}
                        document.body.removeChild(tmp);
                    }
                    copyBtn.textContent = '<?php echo esc_js(__('Đã copy!', 'lx-landing')); ?>';
                    setTimeout(function() {
                        copyBtn.textContent = '<?php echo esc_js(__('Copy SĐT', 'lx-landing')); ?>';
                    }, 1800);
                });
            }
        })();
        </script>
        <?php
    }

    /**
     * Thanh trạng thái Bản quyền & ô nhập Key nhanh ngay trên đầu trang Cài đặt chung (admin.php?page=lx-kit-pro).
     *
     * @param string $page_slug
     */
    public function render_quick_license_bar($page_slug)
    {
        if ($page_slug !== 'lx-kit-pro' || !current_user_can('manage_options')) {
            return;
        }

        $status      = $this->get_status();
        $saved_key   = (string) get_option(self::OPTION_LICENSE_KEY, '');
        $catalog     = self::get_module_catalog();
        $license_url = admin_url('admin.php?page=' . self::MENU_SLUG);
        $exp_label   = !empty($status['expires_at'])
            ? wp_date('d/m/Y', (int) $status['expires_at'])
            : __('Vĩnh viễn', 'lx-landing');
        ?>
        <div style="background:#fff;border:1px solid #cbd5e1;border-left:4px solid #2563eb;border-radius:8px;padding:12px 16px;margin:14px 0;box-shadow:0 1px 2px rgba(0,0,0,.03);">
            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;">
                <div style="font-size:13px;color:#1e293b;">
                    <strong style="color:#0f172a;"><?php echo esc_html__('Bản quyền LX Kit Pro:', 'lx-landing'); ?></strong>
                    <span style="color:#15803d;font-weight:600;">
                        <?php echo sprintf(esc_html__('Đang mở %1$d / %2$d chức năng', 'lx-landing'), count($status['modules']), count($catalog)); ?>
                    </span>
                    <span style="color:#94a3b8;margin:0 6px;">|</span>
                    <span><?php echo esc_html__('Tên miền:', 'lx-landing'); ?> <strong><?php echo esc_html($status['domain']); ?></strong></span>
                    <span style="color:#94a3b8;margin:0 6px;">|</span>
                    <span><?php echo esc_html__('Hạn:', 'lx-landing'); ?> <strong><?php echo esc_html($exp_label); ?></strong></span>
                </div>
                <div style="display:flex;gap:8px;align-items:center;">
                    <button type="button" class="button button-secondary button-small" onclick="var el=document.getElementById('lx-quick-license-form-box');el.style.display=(el.style.display==='none'?'block':'none');">
                        <?php echo esc_html__('Nhập / Đổi License Key', 'lx-landing'); ?>
                    </button>
                    <a href="<?php echo esc_url($license_url); ?>" class="button button-small">
                        <?php echo esc_html__('Chi tiết Bản quyền', 'lx-landing'); ?>
                    </a>
                </div>
            </div>

            <div id="lx-quick-license-form-box" style="display:none;margin-top:12px;padding-top:12px;border-top:1px solid #e2e8f0;">
                <form method="post" action="" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                    <?php wp_nonce_field('lx_kit_pro_license_nonce', '_lx_license_nonce'); ?>
                    <input type="text" name="lx_license_key" value="<?php echo esc_attr($saved_key); ?>" placeholder="Dán mã License Key LXKP1... vào đây" class="regular-text code" style="flex:1;min-width:280px;" />
                    <button type="submit" name="lx_kit_pro_activate_license" value="1" class="button button-primary">
                        <?php echo esc_html__('Kích hoạt Key mới', 'lx-landing'); ?>
                    </button>
                    <button type="submit" name="lx_kit_pro_deactivate_license" value="1" class="button button-link-delete" onclick="return confirm('<?php echo esc_js(__('Gỡ License Key sẽ ẩn toàn bộ chức năng trên website này. Tiếp tục?', 'lx-landing')); ?>');">
                        <?php echo esc_html__('Gỡ Key', 'lx-landing'); ?>
                    </button>
                </form>
            </div>
        </div>
        <?php
    }

    /**
     * Xử lý submit form ở cả màn hình khách hàng (Bản quyền) và màn hình tác giả (?mod=admin).
     */
    public function handle_form_actions()
    {
        if (!is_admin() || !current_user_can('manage_options')) {
            return;
        }

        global $pagenow;
        if ($pagenow === 'admin.php' && isset($_GET['page']) && $_GET['page'] === self::MENU_SLUG && !$this->has_general_settings()) {
            wp_safe_redirect(admin_url('admin.php?page=lx-kit-pro'));
            exit;
        }

        // ── 0. Mở khóa / Khóa phiên màn hình &mod=admin ──
        if (isset($_POST['lx_author_unlock_submit'])) {
            check_admin_referer('lx_kit_pro_author_unlock_nonce', '_lx_author_unlock_nonce');
            $console_url = admin_url('admin.php?page=lx-kit-pro&mod=admin');
            $entered_pw  = isset($_POST['lx_plugin_password']) ? (string) wp_unslash($_POST['lx_plugin_password']) : '';

            if ($entered_pw !== '' && hash_equals(self::get_plugin_password_hash(), md5($entered_pw))) {
                self::set_author_console_unlocked();
            } else {
                set_transient('lx_kit_author_flash_' . get_current_user_id(), [
                    'type'    => 'error',
                    'message' => __('Mật khẩu plugin không chính xác.', 'lx-landing'),
                ], 60);
            }
            wp_safe_redirect($console_url);
            exit;
        }

        if (isset($_POST['lx_author_lock_session'])) {
            check_admin_referer('lx_kit_pro_author_console_nonce', '_lx_author_nonce');
            self::clear_author_console_unlock();
            wp_safe_redirect(admin_url('admin.php?page=lx-kit-pro&mod=admin'));
            exit;
        }

        // ── 1. Tác giả (?page=lx-kit-pro&mod=admin): Tạo Key / Áp dụng cho site / Mật khẩu / Xóa lịch sử ──
        if (isset($_POST['lx_author_action'])) {
            check_admin_referer('lx_kit_pro_author_console_nonce', '_lx_author_nonce');
            $action      = sanitize_key(wp_unslash($_POST['lx_author_action']));
            $console_url = admin_url('admin.php?page=lx-kit-pro&mod=admin');

            if (!self::is_author_console_unlocked()) {
                set_transient('lx_kit_author_flash_' . get_current_user_id(), [
                    'type'    => 'error',
                    'message' => __('Phiên đã hết hạn. Vui lòng nhập mật khẩu plugin để tiếp tục.', 'lx-landing'),
                ], 60);
                wp_safe_redirect($console_url);
                exit;
            }

            if ($action === 'update_plugin_password') {
                $new_pw     = isset($_POST['new_plugin_password']) ? trim((string) wp_unslash($_POST['new_plugin_password'])) : '';
                $confirm_pw = isset($_POST['confirm_plugin_password']) ? trim((string) wp_unslash($_POST['confirm_plugin_password'])) : '';

                if ($new_pw === '') {
                    set_transient('lx_kit_author_flash_' . get_current_user_id(), [
                        'type'    => 'error',
                        'message' => __('Vui lòng nhập mật khẩu mới.', 'lx-landing'),
                    ], 60);
                    wp_safe_redirect($console_url);
                    exit;
                }
                if ($confirm_pw !== '' && $new_pw !== $confirm_pw) {
                    set_transient('lx_kit_author_flash_' . get_current_user_id(), [
                        'type'    => 'error',
                        'message' => __('Mật khẩu xác nhận không khớp.', 'lx-landing'),
                    ], 60);
                    wp_safe_redirect($console_url);
                    exit;
                }

                $new_md5 = md5($new_pw);
                update_option(self::OPTION_PLUGIN_PASSWORD_MD5, $new_md5, false);
                self::set_author_console_unlocked();
                set_transient('lx_kit_author_flash_' . get_current_user_id(), [
                    'type'    => 'success',
                    'message' => sprintf(__('Đã cập nhật mật khẩu plugin (MD5: %s).', 'lx-landing'), $new_md5),
                ], 60);
                wp_safe_redirect($console_url);
                exit;
            }

            if ($action === 'reset_plugin_password') {
                $def_md5 = self::DEFAULT_PLUGIN_PASSWORD_MD5;
                update_option(self::OPTION_PLUGIN_PASSWORD_MD5, $def_md5, false);
                self::set_author_console_unlocked();
                set_transient('lx_kit_author_flash_' . get_current_user_id(), [
                    'type'    => 'success',
                    'message' => sprintf(__('Đã khôi phục mật khẩu mặc định (MD5: %s).', 'lx-landing'), $def_md5),
                ], 60);
                wp_safe_redirect($console_url);
                exit;
            }

            if ($action === 'generate' || $action === 'apply_here') {
                $edit_id          = isset($_POST['edit_id']) ? sanitize_text_field(wp_unslash($_POST['edit_id'])) : '';
                $customer_name    = isset($_POST['customer_name']) ? sanitize_text_field(wp_unslash($_POST['customer_name'])) : '';
                $customer_contact = isset($_POST['customer_contact']) ? sanitize_text_field(wp_unslash($_POST['customer_contact'])) : '';
                $raw_domain       = ($action === 'apply_here') ? self::get_current_domain() : (isset($_POST['domain']) ? wp_unslash($_POST['domain']) : '');
                $domain           = self::normalize_domain($raw_domain);
                $duration         = isset($_POST['duration']) ? sanitize_key(wp_unslash($_POST['duration'])) : 'lifetime';
                $custom_date      = isset($_POST['custom_expires_date']) ? sanitize_text_field(wp_unslash($_POST['custom_expires_date'])) : '';
                $modules          = isset($_POST['modules']) && is_array($_POST['modules']) ? array_map('sanitize_key', wp_unslash($_POST['modules'])) : [];
                $note             = isset($_POST['note']) ? sanitize_textarea_field(wp_unslash($_POST['note'])) : '';

                if ($domain === '') {
                    set_transient('lx_kit_author_flash_' . get_current_user_id(), [
                        'type'    => 'error',
                        'message' => __('Vui lòng nhập Tên miền hợp lệ (VD: khachhang.com).', 'lx-landing'),
                    ], 60);
                    wp_safe_redirect($console_url);
                    exit;
                }

                if ($action === 'generate' && empty($modules)) {
                    set_transient('lx_kit_author_flash_' . get_current_user_id(), [
                        'type'    => 'error',
                        'message' => __('Vui lòng tích bật ít nhất 1 chức năng trước khi tạo Key.', 'lx-landing'),
                    ], 60);
                    wp_safe_redirect($console_url);
                    exit;
                }

                $expires_at = $this->calculate_expires_at($duration, $custom_date);
                $license_id = $edit_id !== '' ? $edit_id : '';
                $signed_key = self::sign_license($license_id, $domain, $modules, $expires_at);

                if (is_wp_error($signed_key)) {
                    set_transient('lx_kit_author_flash_' . get_current_user_id(), [
                        'type'    => 'error',
                        'message' => $signed_key->get_error_message(),
                    ], 60);
                    wp_safe_redirect($console_url);
                    exit;
                }

                $decoded = $this->verify_key($signed_key, true);
                $final_id = !empty($decoded['license_id']) ? $decoded['license_id'] : ('LX-' . gmdate('ymd'));

                // Lưu vào lịch sử các Key đã cấp
                $issued = get_option(self::OPTION_ISSUED_LIST, []);
                if (!is_array($issued)) {
                    $issued = [];
                }
                $issued[$final_id] = [
                    'license_id'       => $final_id,
                    'customer_name'    => $customer_name,
                    'customer_contact' => $customer_contact,
                    'domain'           => $domain,
                    'modules'          => $decoded['modules'],
                    'expires_at'       => $expires_at,
                    'license_key'      => $signed_key,
                    'note'             => $note,
                    'updated_at'       => current_time('mysql'),
                ];
                update_option(self::OPTION_ISSUED_LIST, $issued, false);

                // Nếu bấm "Áp dụng trực tiếp cho Website này" (hoặc tích chọn tự kích hoạt khi trùng domain)
                $also_apply = ($action === 'apply_here') || (!empty($_POST['activate_on_this_site']) && $domain === self::get_current_domain());
                if ($also_apply) {
                    if (empty($modules)) {
                        delete_option(self::OPTION_LICENSE_KEY);
                    } else {
                        update_option(self::OPTION_LICENSE_KEY, $signed_key, false);
                    }
                    update_option('lx_kit_pro_flush_rewrite', 1);
                    $this->verified_cache = null;
                }

                set_transient('lx_kit_author_flash_' . get_current_user_id(), [
                    'type'        => 'success',
                    'message'     => $also_apply
                        ? sprintf(__('Đã tạo Key và áp dụng trực tiếp %1$d chức năng cho website %2$s.', 'lx-landing'), count($decoded['modules']), $domain)
                        : sprintf(__('Đã tạo License Key cho tên miền %1$s (%2$d chức năng).', 'lx-landing'), $domain, count($decoded['modules'])),
                    'created_key' => $signed_key,
                    'domain'      => $domain,
                    'count'       => count($decoded['modules']),
                ], 120);

                wp_safe_redirect($console_url);
                exit;
            }
        }

        // Xóa 1 key khỏi lịch sử trong &mod=admin
        if (self::is_author_console_request() && isset($_GET['lx_del_lic'], $_GET['_wpnonce'])) {
            if (!self::is_author_console_unlocked()) {
                wp_safe_redirect(admin_url('admin.php?page=lx-kit-pro&mod=admin'));
                exit;
            }
            $del_id = sanitize_text_field(wp_unslash($_GET['lx_del_lic']));
            if (wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'lx_author_del_' . $del_id)) {
                $issued = get_option(self::OPTION_ISSUED_LIST, []);
                if (is_array($issued) && isset($issued[$del_id])) {
                    unset($issued[$del_id]);
                    update_option(self::OPTION_ISSUED_LIST, $issued, false);
                }
                set_transient('lx_kit_author_flash_' . get_current_user_id(), [
                    'type'    => 'info',
                    'message' => __('Đã xóa bản ghi License khỏi danh sách.', 'lx-landing'),
                ], 60);
            }
            wp_safe_redirect(admin_url('admin.php?page=lx-kit-pro&mod=admin'));
            exit;
        }

        // ── 2. Khách hàng: Kích hoạt / Gỡ License Key ──
        if (isset($_POST['lx_kit_pro_deactivate_license'])) {
            check_admin_referer('lx_kit_pro_license_nonce', '_lx_license_nonce');
            delete_option(self::OPTION_LICENSE_KEY);
            update_option('lx_kit_pro_flush_rewrite', 1);
            $this->verified_cache = null;

            wp_safe_redirect(add_query_arg([
                'page'       => 'lx-kit-pro',
                'lx_lic_msg' => 'deactivated',
            ], admin_url('admin.php')));
            exit;
        }

        if (isset($_POST['lx_kit_pro_activate_license'])) {
            check_admin_referer('lx_kit_pro_license_nonce', '_lx_license_nonce');
            $raw_key = isset($_POST['lx_license_key']) ? trim((string) wp_unslash($_POST['lx_license_key'])) : '';
            $raw_key = (string) preg_replace('/\s+/', '', $raw_key);

            $check = $this->verify_key($raw_key);
            if (!$check['valid']) {
                set_transient('lx_kit_license_notice_' . get_current_user_id(), [
                    'type'    => 'error',
                    'message' => $check['message'],
                ], 60);

                $target_page = $this->has_general_settings() ? self::MENU_SLUG : 'lx-kit-pro';
                wp_safe_redirect(add_query_arg(['page' => $target_page], admin_url('admin.php')));
                exit;
            }

            update_option(self::OPTION_LICENSE_KEY, $raw_key, false);
            update_option('lx_kit_pro_flush_rewrite', 1);
            $this->verified_cache = $check;

            set_transient('lx_kit_license_notice_' . get_current_user_id(), [
                'type'    => 'success',
                'message' => sprintf(
                    __('Kích hoạt thành công! Đã mở khóa %1$d chức năng cho tên miền %2$s.', 'lx-landing'),
                    count($check['modules']),
                    $check['domain']
                ),
            ], 60);

            $target_page = $this->has_general_settings() ? self::MENU_SLUG : 'lx-kit-pro';
            wp_safe_redirect(add_query_arg(['page' => $target_page], admin_url('admin.php')));
            exit;
        }
    }

    private function calculate_expires_at($duration, $custom_date)
    {
        $now = time();
        switch ($duration) {
            case '7d':
                return strtotime('+7 days', $now);
            case '1m':
                return strtotime('+1 month', $now);
            case '3m':
                return strtotime('+3 months', $now);
            case '6m':
                return strtotime('+6 months', $now);
            case '1y':
                return strtotime('+1 year', $now);
            case '2y':
                return strtotime('+2 years', $now);
            case 'custom':
                if ($custom_date !== '') {
                    $ts = strtotime($custom_date . ' 23:59:59');
                    if ($ts && $ts > 0) {
                        return $ts;
                    }
                }
                return 0;
            case 'lifetime':
            default:
                return 0;
        }
    }

    /**
     * Giao diện Cấp Key & Bật/Tắt Module ẩn của tác giả (/wp-admin/admin.php?page=lx-kit-pro&mod=admin).
     */
    public function render_author_console()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $catalog        = self::get_module_catalog();
        $presets        = self::get_module_presets();
        $current_domain = self::get_current_domain();
        $site_status    = $this->get_status(true);
        $console_url    = admin_url('admin.php?page=lx-kit-pro&mod=admin');

        $grouped = [];
        foreach ($catalog as $slug => $item) {
            $grouped[$item['group']][$slug] = $item;
        }

        $issued = get_option(self::OPTION_ISSUED_LIST, []);
        if (!is_array($issued)) {
            $issued = [];
        }
        $issued_list = array_reverse(array_values($issued));

        // Nạp dữ liệu nếu bấm "Sửa / Bật thêm" từ danh sách đã cấp
        $edit_id = isset($_GET['edit_lic']) ? sanitize_text_field(wp_unslash($_GET['edit_lic'])) : '';
        $editing = ($edit_id !== '' && isset($issued[$edit_id])) ? $issued[$edit_id] : null;

        $val_domain   = $editing ? $editing['domain'] : $current_domain;
        $val_name     = $editing ? ($editing['customer_name'] ?? '') : '';
        $val_contact  = $editing ? ($editing['customer_contact'] ?? '') : '';
        $val_note     = $editing ? ($editing['note'] ?? '') : '';
        $val_modules  = $editing ? (array) ($editing['modules'] ?? []) : ($site_status['valid'] ? $site_status['modules'] : []);
        $val_exp      = $editing ? (int) ($editing['expires_at'] ?? 0) : 0;
        $val_exp_date = $val_exp > 0 ? gmdate('Y-m-d', $val_exp) : '';
        $val_duration = $editing ? ($val_exp > 0 ? 'custom' : 'lifetime') : '3m';

        $flash_key = 'lx_kit_author_flash_' . get_current_user_id();
        $flash     = get_transient($flash_key);
        if (is_array($flash)) {
            delete_transient($flash_key);
        } else {
            $flash = null;
        }

        if (!self::is_author_console_unlocked()) {
            ?>
            <div style="max-width:460px;margin:60px auto;background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:28px;box-shadow:0 10px 30px rgba(15,23,42,.08);font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;">
                <div style="display:flex;align-items:center;gap:12px;margin-bottom:12px;">
                    <span class="dashicons dashicons-lock" style="font-size:28px;width:28px;height:28px;color:#2563eb;"></span>
                    <h1 style="margin:0;font-size:20px;font-weight:700;color:#0f172a;"><?php echo esc_html__('Xác thực Mật khẩu Plugin', 'lx-landing'); ?></h1>
                </div>
                <p style="margin:0 0 18px;color:#64748b;font-size:13.5px;line-height:1.5;">
                    <?php echo esc_html__('Vui lòng nhập mật khẩu plugin để truy cập bảng điều khiển tác giả (&mod=admin).', 'lx-landing'); ?>
                </p>
                <?php if ($flash) : ?>
                    <div class="notice notice-<?php echo esc_attr($flash['type']); ?>" style="margin:0 0 14px 0;">
                        <p><?php echo esc_html($flash['message']); ?></p>
                    </div>
                <?php endif; ?>
                <form method="post" action="<?php echo esc_url($console_url); ?>">
                    <?php wp_nonce_field('lx_kit_pro_author_unlock_nonce', '_lx_author_unlock_nonce'); ?>
                    <input type="hidden" name="lx_author_console_post" value="1" />
                    <label for="lx_plugin_password_input" style="display:block;font-weight:600;font-size:13px;color:#1e293b;margin-bottom:6px;">
                        <?php echo esc_html__('Mật khẩu Plugin', 'lx-landing'); ?>
                    </label>
                    <div style="display:flex;gap:8px;margin-bottom:16px;">
                        <input type="password" id="lx_plugin_password_input" name="lx_plugin_password" required autofocus autocomplete="current-password" style="flex:1;padding:9px 12px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;" placeholder="••••••" />
                        <button type="button" class="button" id="lx-ac-toggle-pw" style="padding:0 12px;"><?php echo esc_html__('Hiện', 'lx-landing'); ?></button>
                    </div>
                    <button type="submit" name="lx_author_unlock_submit" value="1" class="button button-primary button-large" style="width:100%;height:40px;font-weight:600;">
                        <?php echo esc_html__('Mở khóa &mod=admin', 'lx-landing'); ?>
                    </button>
                </form>
            </div>
            <script>
            jQuery(function($) {
                $('#lx-ac-toggle-pw').on('click', function() {
                    var $inp = $('#lx_plugin_password_input');
                    var isPw = $inp.attr('type') === 'password';
                    $inp.attr('type', isPw ? 'text' : 'password');
                    $(this).text(isPw ? '<?php echo esc_js(__('Ẩn', 'lx-landing')); ?>' : '<?php echo esc_js(__('Hiện', 'lx-landing')); ?>');
                });
            });
            </script>
            <?php
            return;
        }

        $plugin_pw_md5 = self::get_plugin_password_hash();

        // Soi nhanh key nếu vừa submit form soi key
        $inspect_raw = isset($_POST['lx_inspect_key_input']) ? trim((string) wp_unslash($_POST['lx_inspect_key_input'])) : '';
        $inspected   = $inspect_raw !== '' ? $this->verify_key($inspect_raw, true) : null;
        ?>
        <style>
            .lx-ac-wrap { max-width: 1240px; margin: 20px 20px 40px 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
            .lx-ac-card { background:#fff; border:1px solid #e2e8f0; border-radius:12px; padding:22px; box-shadow:0 1px 3px rgba(0,0,0,.04); margin-bottom:20px; }
            .lx-ac-grid-2 { display:grid; grid-template-columns:repeat(auto-fit, minmax(230px, 1fr)); gap:14px; }
            .lx-ac-field label { display:block; font-weight:600; color:#1e293b; margin-bottom:6px; font-size:13px; }
            .lx-ac-field input[type="text"], .lx-ac-field input[type="password"], .lx-ac-field input[type="date"], .lx-ac-field select, .lx-ac-field textarea { width:100%; padding:8px 10px; border:1px solid #cbd5e1; border-radius:8px; font-size:13.5px; }
            .lx-ac-group { border:1px solid #e2e8f0; border-radius:10px; padding:14px 16px; margin-bottom:14px; background:#f8fafc; }
            .lx-ac-group h3 { margin:0 0 12px 0; font-size:14px; font-weight:700; color:#0f172a; display:flex; justify-content:space-between; align-items:center; }
            .lx-ac-mod-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(265px, 1fr)); gap:10px; }
            .lx-ac-mod-item { display:flex; gap:10px; align-items:flex-start; background:#fff; border:1px solid #e2e8f0; border-radius:8px; padding:10px 12px; cursor:pointer; transition:all .15s; }
            .lx-ac-mod-item:hover { border-color:#93c5fd; }
            .lx-ac-mod-item.is-checked { border-color:#2563eb; background:#eff6ff; }
            .lx-ac-mod-item input[type="checkbox"] { margin-top:3px; flex-shrink:0; }
            .lx-ac-mod-name { font-weight:600; font-size:13px; color:#0f172a; line-height:1.35; }
            .lx-ac-mod-desc { font-size:11.5px; color:#64748b; margin-top:3px; line-height:1.35; }
            .lx-ac-preset-bar { display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin-bottom:14px; padding:10px 14px; background:#f1f5f9; border-radius:8px; }
            .lx-ac-pill { display:inline-block; padding:2px 8px; border-radius:999px; font-size:11px; font-weight:600; background:#e0f2fe; color:#0369a1; margin:2px 3px 2px 0; }
            .lx-ac-result { background:#f0fdf4; border:2px solid #22c55e; border-radius:12px; padding:18px 20px; margin-bottom:20px; }
        </style>

        <div class="lx-ac-wrap">
            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:16px;">
                <div>
                    <h1 style="margin:0;display:flex;align-items:center;gap:10px;font-size:23px;font-weight:700;color:#0f172a;">
                        <span class="dashicons dashicons-unlock" style="font-size:28px;width:28px;height:28px;color:#2563eb;"></span>
                        <?php echo esc_html__('LX Kit Pro — Quản lý Module & Cấp License Key', 'lx-landing'); ?>
                    </h1>
                    <p style="margin:4px 0 0;color:#64748b;font-size:13px;">
                        <?php echo esc_html__('Trang quản trị ẩn của tác giả. Tích bật các chức năng khách đã thanh toán để tạo Key hoặc kích hoạt trực tiếp cho website này.', 'lx-landing'); ?>
                    </p>
                </div>
                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                    <a href="<?php echo esc_url(add_query_arg('test_expiry_popup', '1', $console_url)); ?>" class="button button-secondary">
                        <?php echo esc_html__('Test Popup Gia hạn', 'lx-landing'); ?>
                    </a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=' . ($this->has_general_settings() ? self::MENU_SLUG : 'lx-kit-pro'))); ?>" class="button button-secondary">
                        <?php echo esc_html__('Mở trang Nhập Key của Khách →', 'lx-landing'); ?>
                    </a>
                    <form method="post" action="<?php echo esc_url($console_url); ?>" style="margin:0;">
                        <?php wp_nonce_field('lx_kit_pro_author_console_nonce', '_lx_author_nonce'); ?>
                        <input type="hidden" name="lx_author_console_post" value="1" />
                        <button type="submit" name="lx_author_lock_session" value="1" class="button"><?php echo esc_html__('Khóa phiên', 'lx-landing'); ?></button>
                    </form>
                    <div style="padding:8px 14px;border-radius:10px;background:#fff;border:1px solid #e2e8f0;font-size:12.5px;">
                        <?php echo esc_html__('Website hiện tại:', 'lx-landing'); ?>
                        <strong><?php echo esc_html($current_domain); ?></strong> —
                        <?php if ($site_status['valid']) : ?>
                            <span style="color:#15803d;font-weight:700;"><?php echo sprintf(esc_html__('Đang mở %d module', 'lx-landing'), count($site_status['modules'])); ?></span>
                        <?php else : ?>
                            <span style="color:#64748b;font-weight:600;"><?php echo esc_html__('Đang ẩn 100%', 'lx-landing'); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <?php if ($flash) : ?>
                <div class="notice notice-<?php echo esc_attr($flash['type']); ?> is-dismissible" style="margin:0 0 16px 0;">
                    <p><?php echo esc_html($flash['message']); ?></p>
                </div>
                <?php if (!empty($flash['created_key'])) : ?>
                    <div class="lx-ac-result">
                        <div style="font-weight:700;font-size:15px;color:#15803d;margin-bottom:8px;">
                            <?php echo sprintf(esc_html__('License Key cho tên miền %1$s (%2$d chức năng):', 'lx-landing'), esc_html($flash['domain']), (int) $flash['count']); ?>
                        </div>
                        <textarea id="lx-ac-created-key" rows="3" readonly class="large-text code" style="background:#fff;font-size:12.5px;border-radius:8px;"><?php echo esc_textarea($flash['created_key']); ?></textarea>
                        <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:10px;">
                            <button type="button" class="button button-primary" id="lx-ac-copy-key"><?php echo esc_html__('Copy License Key', 'lx-landing'); ?></button>
                            <button type="button" class="button button-secondary" id="lx-ac-copy-msg" data-domain="<?php echo esc_attr($flash['domain']); ?>"><?php echo esc_html__('Copy tin nhắn hướng dẫn gửi khách (Zalo)', 'lx-landing'); ?></button>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <!-- Form tích chọn Module & Cấp Key -->
            <div class="lx-ac-card">
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:16px;">
                    <h2 style="margin:0;font-size:17px;color:#0f172a;">
                        <?php echo $editing
                            ? sprintf(esc_html__('Sửa / Nâng cấp Module cho: %s', 'lx-landing'), esc_html($val_domain))
                            : esc_html__('Tích chọn Chức năng & Cấp License Key', 'lx-landing'); ?>
                    </h2>
                    <?php if ($editing) : ?>
                        <a href="<?php echo esc_url($console_url); ?>" class="button button-secondary"><?php echo esc_html__('Tạo Key mới', 'lx-landing'); ?></a>
                    <?php endif; ?>
                </div>

                <form method="post" action="<?php echo esc_url($console_url); ?>">
                    <?php wp_nonce_field('lx_kit_pro_author_console_nonce', '_lx_author_nonce'); ?>
                    <input type="hidden" name="lx_author_console_post" value="1" />
                    <input type="hidden" name="edit_id" value="<?php echo $editing ? esc_attr($editing['license_id']) : ''; ?>" />

                    <div class="lx-ac-grid-2" style="margin-bottom:16px;">
                        <div class="lx-ac-field">
                            <label for="lx_ac_domain"><?php echo esc_html__('Tên miền khách hàng (Bắt buộc)', 'lx-landing'); ?></label>
                            <div style="display:flex;gap:6px;">
                                <input type="text" id="lx_ac_domain" name="domain" required value="<?php echo esc_attr($val_domain); ?>" placeholder="khachhang.com" />
                                <button type="button" class="button" id="lx-ac-fill-current" data-domain="<?php echo esc_attr($current_domain); ?>"><?php echo esc_html__('Site này', 'lx-landing'); ?></button>
                            </div>
                        </div>
                        <div class="lx-ac-field">
                            <label for="lx_ac_customer_name"><?php echo esc_html__('Tên khách hàng (Tùy chọn)', 'lx-landing'); ?></label>
                            <input type="text" id="lx_ac_customer_name" name="customer_name" value="<?php echo esc_attr($val_name); ?>" placeholder="VD: Anh Minh - Shop Thời Trang" />
                        </div>
                        <div class="lx-ac-field">
                            <label for="lx_ac_customer_contact"><?php echo esc_html__('Zalo / SĐT / Email', 'lx-landing'); ?></label>
                            <input type="text" id="lx_ac_customer_contact" name="customer_contact" value="<?php echo esc_attr($val_contact); ?>" placeholder="VD: 0987xxxxxx" />
                        </div>
                        <div class="lx-ac-field">
                            <label for="lx_ac_duration"><?php echo esc_html__('Thời hạn sử dụng', 'lx-landing'); ?></label>
                            <select id="lx_ac_duration" name="duration">
                                <option value="3m" <?php selected($val_duration, '3m'); ?>><?php echo esc_html__('3 Tháng (Bảo hành miễn phí mặc định)', 'lx-landing'); ?></option>
                                <option value="6m" <?php selected($val_duration, '6m'); ?>><?php echo esc_html__('6 Tháng (299.000đ)', 'lx-landing'); ?></option>
                                <option value="1y" <?php selected($val_duration, '1y'); ?>><?php echo esc_html__('1 Năm (499.000đ — ~1.400đ/ngày)', 'lx-landing'); ?></option>
                                <option value="2y" <?php selected($val_duration, '2y'); ?>><?php echo esc_html__('2 Năm', 'lx-landing'); ?></option>
                                <option value="1m" <?php selected($val_duration, '1m'); ?>><?php echo esc_html__('1 Tháng', 'lx-landing'); ?></option>
                                <option value="7d" <?php selected($val_duration, '7d'); ?>><?php echo esc_html__('Dùng thử 7 ngày', 'lx-landing'); ?></option>
                                <option value="lifetime" <?php selected($val_duration, 'lifetime'); ?>><?php echo esc_html__('Vĩnh viễn (Lifetime)', 'lx-landing'); ?></option>
                                <option value="custom" <?php selected($val_duration, 'custom'); ?>><?php echo esc_html__('Chọn ngày cụ thể...', 'lx-landing'); ?></option>
                            </select>
                            <input type="date" id="lx_ac_custom_date" name="custom_expires_date" value="<?php echo esc_attr($val_exp_date); ?>" style="margin-top:8px;<?php echo $val_duration === 'custom' ? '' : 'display:none;'; ?>" />
                        </div>
                    </div>

                    <div class="lx-ac-preset-bar">
                        <strong style="font-size:12.5px;color:#334155;margin-right:4px;"><?php echo esc_html__('Chọn nhanh:', 'lx-landing'); ?></strong>
                        <button type="button" class="button button-small" id="lx-ac-select-all"><?php echo esc_html__('Bật tất cả', 'lx-landing'); ?></button>
                        <button type="button" class="button button-small" id="lx-ac-clear-all"><?php echo esc_html__('Tắt hết', 'lx-landing'); ?></button>
                        <?php foreach ($presets as $preset) : ?>
                            <button type="button" class="button button-small lx-ac-preset-btn" data-modules="<?php echo esc_attr(wp_json_encode($preset['modules'])); ?>">
                                + <?php echo esc_html($preset['label']); ?>
                            </button>
                        <?php endforeach; ?>
                        <span id="lx-ac-counter" style="margin-left:auto;font-weight:700;font-size:12.5px;color:#2563eb;">
                            <?php echo sprintf(esc_html__('Đã chọn: %1$d / %2$d chức năng', 'lx-landing'), count($val_modules), count($catalog)); ?>
                        </span>
                    </div>

                    <?php foreach ($grouped as $group_name => $items) : ?>
                        <div class="lx-ac-group">
                            <h3>
                                <span><?php echo esc_html($group_name); ?></span>
                                <button type="button" class="button-link lx-ac-group-toggle" style="font-size:12px;text-decoration:none;"><?php echo esc_html__('Chọn / Bỏ nhóm này', 'lx-landing'); ?></button>
                            </h3>
                            <div class="lx-ac-mod-grid">
                                <?php foreach ($items as $slug => $item) : ?>
                                    <?php $checked = in_array($slug, $val_modules, true); ?>
                                    <label class="lx-ac-mod-item <?php echo $checked ? 'is-checked' : ''; ?>">
                                        <input type="checkbox" class="lx-ac-mod-cb" name="modules[]" value="<?php echo esc_attr($slug); ?>" <?php checked($checked); ?> />
                                        <div style="flex:1;min-width:0;">
                                            <div class="lx-ac-mod-name" style="display:flex;align-items:flex-start;justify-content:space-between;gap:6px;">
                                                <span><?php echo esc_html($item['label']); ?></span>
                                                <span style="flex-shrink:0;padding:1px 6px;border-radius:4px;font-size:10px;font-weight:700;letter-spacing:.3px;background:#fef3c7;color:#b45309;">
                                                    PRO
                                                </span>
                                            </div>
                                            <div class="lx-ac-mod-desc"><?php echo esc_html($item['desc']); ?></div>
                                        </div>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <div class="lx-ac-field" style="margin-bottom:14px;">
                        <label for="lx_ac_note"><?php echo esc_html__('Ghi chú', 'lx-landing'); ?></label>
                        <input type="text" id="lx_ac_note" name="note" value="<?php echo esc_attr($val_note); ?>" placeholder="VD: Đã thanh toán gói AI + Woo Smart Order" />
                    </div>

                    <label style="display:inline-flex;align-items:center;gap:6px;margin-bottom:16px;font-size:13px;color:#334155;">
                        <input type="checkbox" name="activate_on_this_site" value="1" />
                        <?php echo sprintf(esc_html__('Tự động kích hoạt Key ngay nếu tên miền khớp với website này (%s)', 'lx-landing'), esc_html($current_domain)); ?>
                    </label>

                    <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:center;">
                        <button type="submit" name="lx_author_action" value="generate" class="button button-primary button-hero" style="font-weight:700;">
                            <?php echo $editing
                                ? esc_html__('Cập nhật & Cấp lại License Key', 'lx-landing')
                                : esc_html__('Tạo License Key', 'lx-landing'); ?>
                        </button>
                        <button type="submit" name="lx_author_action" value="apply_here" class="button button-secondary button-hero">
                            <?php echo sprintf(esc_html__('Áp dụng nhanh cho site này (%s)', 'lx-landing'), esc_html($current_domain)); ?>
                        </button>
                    </div>
                </form>
            </div>

            <!-- Danh sách Key đã cấp gần đây -->
            <div class="lx-ac-card">
                <h2 style="margin:0 0 14px;font-size:17px;color:#0f172a;">
                    <?php echo sprintf(esc_html__('Danh sách Key đã cấp trên trang này (%d)', 'lx-landing'), count($issued_list)); ?>
                </h2>
                <?php if (empty($issued_list)) : ?>
                    <p style="color:#64748b;margin:0;"><?php echo esc_html__('Chưa có key nào được tạo từ bảng điều khiển này.', 'lx-landing'); ?></p>
                <?php else : ?>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th style="width:170px;"><?php echo esc_html__('Khách hàng & Mã ID', 'lx-landing'); ?></th>
                                <th style="width:150px;"><?php echo esc_html__('Tên miền', 'lx-landing'); ?></th>
                                <th><?php echo esc_html__('Các module đã bật', 'lx-landing'); ?></th>
                                <th style="width:110px;"><?php echo esc_html__('Hạn dùng', 'lx-landing'); ?></th>
                                <th style="width:190px;"><?php echo esc_html__('Thao tác', 'lx-landing'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($issued_list as $row) : ?>
                                <?php
                                $exp      = (int) ($row['expires_at'] ?? 0);
                                $is_exp   = ($exp > 0 && time() > $exp);
                                $edit_url = add_query_arg(['page' => 'lx-kit-pro', 'mod' => 'admin', 'edit_lic' => $row['license_id']], admin_url('admin.php'));
                                $del_url  = wp_nonce_url(add_query_arg(['page' => 'lx-kit-pro', 'mod' => 'admin', 'lx_del_lic' => $row['license_id']], admin_url('admin.php')), 'lx_author_del_' . $row['license_id']);
                                ?>
                                <tr>
                                    <td>
                                        <strong><?php echo esc_html(!empty($row['customer_name']) ? $row['customer_name'] : __('(Chưa đặt tên)', 'lx-landing')); ?></strong>
                                        <?php if (!empty($row['customer_contact'])) : ?>
                                            <div style="font-size:12px;color:#475569;"><?php echo esc_html($row['customer_contact']); ?></div>
                                        <?php endif; ?>
                                        <code style="font-size:11px;"><?php echo esc_html($row['license_id']); ?></code>
                                    </td>
                                    <td>
                                        <strong><?php echo esc_html($row['domain']); ?></strong>
                                        <div style="font-size:11px;color:#64748b;"><?php echo esc_html((string) ($row['updated_at'] ?? '')); ?></div>
                                    </td>
                                    <td>
                                        <?php foreach ((array) ($row['modules'] ?? []) as $mslug) : ?>
                                            <span class="lx-ac-pill"><?php echo esc_html($catalog[$mslug]['label'] ?? $mslug); ?></span>
                                        <?php endforeach; ?>
                                    </td>
                                    <td>
                                        <?php if ($exp === 0) : ?>
                                            <span style="color:#15803d;font-weight:600;"><?php echo esc_html__('Vĩnh viễn', 'lx-landing'); ?></span>
                                        <?php elseif ($is_exp) : ?>
                                            <span style="color:#dc2626;font-weight:600;"><?php echo esc_html(wp_date('d/m/Y', $exp)); ?></span>
                                        <?php else : ?>
                                            <span style="color:#0369a1;font-weight:600;"><?php echo esc_html(wp_date('d/m/Y', $exp)); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                            <button type="button" class="button button-small button-primary lx-ac-copy-row" data-key="<?php echo esc_attr($row['license_key']); ?>"><?php echo esc_html__('Copy Key', 'lx-landing'); ?></button>
                                            <a href="<?php echo esc_url($edit_url); ?>" class="button button-small"><?php echo esc_html__('Sửa', 'lx-landing'); ?></a>
                                            <a href="<?php echo esc_url($del_url); ?>" class="button button-small button-link-delete" onclick="return confirm('<?php echo esc_js(__('Xóa bản ghi này?', 'lx-landing')); ?>');"><?php echo esc_html__('Xóa', 'lx-landing'); ?></a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <!-- Khối soi / kiểm tra nhanh License Key -->
            <div class="lx-ac-card">
                <h2 style="margin:0 0 12px;font-size:16px;color:#0f172a;"><?php echo esc_html__('Soi / Kiểm tra nhanh nội dung Key', 'lx-landing'); ?></h2>
                <form method="post" action="<?php echo esc_url($console_url); ?>">
                    <textarea name="lx_inspect_key_input" rows="2" class="large-text code" placeholder="LXKP1...."><?php echo esc_textarea($inspect_raw); ?></textarea>
                    <p style="margin-bottom:0;"><button type="submit" class="button"><?php echo esc_html__('Kiểm tra Key', 'lx-landing'); ?></button></p>
                </form>
                <?php if ($inspected !== null) : ?>
                    <div style="margin-top:14px;padding-top:14px;border-top:1px solid #f1f5f9;">
                        <?php if (!$inspected['valid']) : ?>
                            <strong style="color:#dc2626;"><?php echo esc_html($inspected['message']); ?></strong>
                        <?php else : ?>
                            <p style="margin:0 0 6px;"><strong style="color:#15803d;"><?php echo esc_html__('CHỮ KÝ HỢP LỆ', 'lx-landing'); ?></strong> — ID: <code><?php echo esc_html($inspected['license_id']); ?></code> | Domain: <strong><?php echo esc_html($inspected['domain']); ?></strong> | Hạn: <strong><?php echo $inspected['expires_at'] > 0 ? esc_html(wp_date('d/m/Y H:i', $inspected['expires_at'])) : esc_html__('Vĩnh viễn', 'lx-landing'); ?></strong></p>
                            <div>
                                <?php foreach ($inspected['modules'] as $mslug) : ?>
                                    <span class="lx-ac-pill"><?php echo esc_html($catalog[$mslug]['label'] ?? $mslug); ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Khối Mật khẩu Plugin (MD5) -->
            <div class="lx-ac-card">
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px;">
                    <h2 style="margin:0;font-size:16px;color:#0f172a;display:flex;align-items:center;gap:8px;">
                        <span class="dashicons dashicons-shield-alt" style="color:#059669;"></span>
                        <?php echo esc_html__('Mật khẩu Plugin (Mã hóa MD5)', 'lx-landing'); ?>
                    </h2>
                    <span style="font-size:12px;color:#475569;background:#f1f5f9;padding:4px 10px;border-radius:999px;">
                        <?php echo esc_html__('Lưu trữ dạng MD5 Hash', 'lx-landing'); ?>
                    </span>
                </div>
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:16px;padding:10px 14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;">
                    <span style="font-size:13px;font-weight:600;color:#334155;"><?php echo esc_html__('Mã MD5 đang lưu:', 'lx-landing'); ?></span>
                    <code id="lx-ac-pw-md5" style="font-size:13px;padding:3px 8px;background:#fff;border:1px solid #cbd5e1;border-radius:6px;user-select:all;"><?php echo esc_html($plugin_pw_md5); ?></code>
                    <button type="button" class="button button-small lx-ac-copy-row" data-key="<?php echo esc_attr($plugin_pw_md5); ?>"><?php echo esc_html__('Copy MD5', 'lx-landing'); ?></button>
                </div>
                <form method="post" action="<?php echo esc_url($console_url); ?>" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
                    <?php wp_nonce_field('lx_kit_pro_author_console_nonce', '_lx_author_nonce'); ?>
                    <input type="hidden" name="lx_author_console_post" value="1" />
                    <div class="lx-ac-field" style="flex:1 1 220px;">
                        <label for="lx_new_plugin_password"><?php echo esc_html__('Mật khẩu mới (tự mã hóa MD5 khi lưu)', 'lx-landing'); ?></label>
                        <input type="password" id="lx_new_plugin_password" name="new_plugin_password" autocomplete="new-password" placeholder="<?php echo esc_attr__('Nhập mật khẩu mới...', 'lx-landing'); ?>" />
                    </div>
                    <div class="lx-ac-field" style="flex:1 1 220px;">
                        <label for="lx_confirm_plugin_password"><?php echo esc_html__('Xác nhận mật khẩu mới', 'lx-landing'); ?></label>
                        <input type="password" id="lx_confirm_plugin_password" name="confirm_plugin_password" autocomplete="new-password" placeholder="<?php echo esc_attr__('Nhập lại mật khẩu mới...', 'lx-landing'); ?>" />
                    </div>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;">
                        <button type="submit" name="lx_author_action" value="update_plugin_password" class="button button-primary"><?php echo esc_html__('Đổi mật khẩu', 'lx-landing'); ?></button>
                        <button type="submit" name="lx_author_action" value="reset_plugin_password" class="button" onclick="return confirm('<?php echo esc_js(__('Khôi phục mật khẩu mặc định?', 'lx-landing')); ?>');"><?php echo esc_html__('Khôi phục mặc định', 'lx-landing'); ?></button>
                    </div>
                </form>
            </div>
        </div>

        <script>
        jQuery(function($) {
            var totalMods = $('.lx-ac-mod-cb').length;
            function updateCounter() {
                var checked = $('.lx-ac-mod-cb:checked').length;
                $('#lx-ac-counter').text('<?php echo esc_js(__('Đã chọn:', 'lx-landing')); ?> ' + checked + ' / ' + totalMods + ' <?php echo esc_js(__('chức năng', 'lx-landing')); ?>');
                $('.lx-ac-mod-cb').each(function() {
                    $(this).closest('.lx-ac-mod-item').toggleClass('is-checked', this.checked);
                });
            }
            $(document).on('change', '.lx-ac-mod-cb', updateCounter);

            $('#lx-ac-select-all').on('click', function() { $('.lx-ac-mod-cb').prop('checked', true); updateCounter(); });
            $('#lx-ac-clear-all').on('click', function() { $('.lx-ac-mod-cb').prop('checked', false); updateCounter(); });
            $('.lx-ac-preset-btn').on('click', function() {
                var mods = $(this).data('modules') || [];
                $.each(mods, function(_, slug) { $('.lx-ac-mod-cb[value="' + slug + '"]').prop('checked', true); });
                updateCounter();
            });
            $('.lx-ac-group-toggle').on('click', function() {
                var $cbs = $(this).closest('.lx-ac-group').find('.lx-ac-mod-cb');
                $cbs.prop('checked', $cbs.length !== $cbs.filter(':checked').length);
                updateCounter();
            });
            $('#lx_ac_duration').on('change', function() {
                $('#lx_ac_custom_date').toggle($(this).val() === 'custom');
            });
            $('#lx-ac-fill-current').on('click', function() {
                $('#lx_ac_domain').val($(this).data('domain'));
            });

            function copyVal(text, $btn, doneLabel) {
                var old = $btn.text();
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(function() {
                        $btn.text(doneLabel);
                        setTimeout(function() { $btn.text(old); }, 1800);
                    });
                }
            }
            $('#lx-ac-copy-key').on('click', function() {
                copyVal($('#lx-ac-created-key').val(), $(this), '<?php echo esc_js(__('Đã copy Key!', 'lx-landing')); ?>');
            });
            $('#lx-ac-copy-msg').on('click', function() {
                var domain = $(this).data('domain');
                var key = $('#lx-ac-created-key').val();
                var msg = "Mã kích hoạt LX Kit Pro cho website " + domain + ":\n\n"
                    + key + "\n\n"
                    + "Hướng dẫn kích hoạt:\n"
                    + "1. Đăng nhập quản trị WordPress\n"
                    + "2. Vào menu LX Kit Pro → Bản quyền\n"
                    + "3. Dán mã trên vào ô License Key rồi bấm 'Kích hoạt bản quyền'.";
                copyVal(msg, $(this), '<?php echo esc_js(__('Đã copy hướng dẫn!', 'lx-landing')); ?>');
            });
            $(document).on('click', '.lx-ac-copy-row', function() {
                copyVal($(this).data('key'), $(this), '<?php echo esc_js(__('Đã copy!', 'lx-landing')); ?>');
            });
        });
        </script>
        <?php
    }

    /**
     * Render trang Bản quyền dành cho khách hàng.
     */
    public function render_license_page()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $status         = $this->get_status(true);
        $saved_key      = (string) get_option(self::OPTION_LICENSE_KEY, '');
        $current_domain = self::get_current_domain();
        $catalog        = self::get_module_catalog();

        $notice_key = 'lx_kit_license_notice_' . get_current_user_id();
        $notice     = get_transient($notice_key);
        if (is_array($notice)) {
            delete_transient($notice_key);
        } else {
            $notice = null;
        }

        if (isset($_GET['lx_lic_msg']) && $_GET['lx_lic_msg'] === 'deactivated') {
            $notice = [
                'type'    => 'info',
                'message' => __('Đã gỡ License Key. Toàn bộ chức năng trả phí đã được ẩn.', 'lx-landing'),
            ];
        }

        $grouped = [];
        foreach ($catalog as $slug => $item) {
            $grouped[$item['group']][$slug] = $item;
        }

        $is_active = !empty($status['valid']);
        $badge_bg  = $is_active ? '#dcfce7' : ($status['status'] === 'missing' ? '#f1f5f9' : '#fee2e2');
        $badge_fg  = $is_active ? '#15803d' : ($status['status'] === 'missing' ? '#475569' : '#b91c1c');
        $badge_txt = $is_active
            ? __('Đang hoạt động', 'lx-landing')
            : ($status['status'] === 'missing' ? __('Chưa kích hoạt', 'lx-landing') : __('Không hợp lệ / Hết hạn', 'lx-landing'));
        ?>
        <div class="wrap" style="max-width: 1360px; margin-top: 14px;">
            <div style="display:flex;align-items:center;justify-content:flex-end;gap:10px;margin-bottom:12px;">
                <span style="padding:5px 12px;border-radius:4px;font-size:12px;font-weight:700;background:<?php echo esc_attr($badge_bg); ?>;color:<?php echo esc_attr($badge_fg); ?>;border:1px solid rgba(15,23,42,0.08);">
                    <?php echo esc_html($badge_txt); ?>
                </span>
            </div>

            <?php if ($notice) : ?>
                <div class="notice notice-<?php echo esc_attr($notice['type']); ?> is-dismissible" style="margin:0 0 18px 0;">
                    <p><?php echo esc_html($notice['message']); ?></p>
                </div>
            <?php endif; ?>

            <?php if (!$is_active && $saved_key !== '' && !$notice) : ?>
                <div class="notice notice-error" style="margin:0 0 18px 0;">
                    <p><?php echo esc_html($status['message']); ?></p>
                </div>
            <?php endif; ?>

            <div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:24px;box-shadow:0 1px 3px rgba(0,0,0,.04);margin-bottom:20px;">
                <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;padding:12px 16px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;margin-bottom:18px;">
                    <div>
                        <div style="font-size:12px;color:#64748b;text-transform:uppercase;font-weight:600;letter-spacing:.4px;">
                            <?php echo esc_html__('Tên miền website này (gửi cho kỹ thuật để cấp Key)', 'lx-landing'); ?>
                        </div>
                        <code id="lx-current-domain-code" style="display:inline-block;margin-top:4px;font-size:15px;font-weight:700;color:#0f172a;background:transparent;padding:0;"><?php echo esc_html($current_domain); ?></code>
                    </div>
                    <button type="button" id="lx-copy-domain-btn" class="button button-secondary">
                        <?php echo esc_html__('Copy tên miền', 'lx-landing'); ?>
                    </button>
                </div>

                <form method="post" action="">
                    <?php wp_nonce_field('lx_kit_pro_license_nonce', '_lx_license_nonce'); ?>
                    <label for="lx_license_key" style="display:block;font-weight:600;color:#1e293b;margin-bottom:8px;">
                        <?php echo esc_html__('Nhập License Key', 'lx-landing'); ?>
                    </label>
                    <textarea id="lx_license_key" name="lx_license_key" rows="3" class="large-text code" style="font-size:13px;padding:10px 12px;border-radius:8px;" placeholder="LXKP1...."><?php echo esc_textarea($saved_key); ?></textarea>
                    <p class="description" style="margin-top:6px;">
                        <?php echo esc_html__('Dán mã License Key được cung cấp rồi bấm "Kích hoạt bản quyền". Chỉ những tính năng bạn đã thanh toán mới tự động hiển thị.', 'lx-landing'); ?>
                    </p>

                    <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-top:16px;">
                        <button type="submit" name="lx_kit_pro_activate_license" value="1" class="button button-primary button-large" style="font-weight:600;">
                            <?php echo $is_active ? esc_html__('Cập nhật License Key mới', 'lx-landing') : esc_html__('Kích hoạt bản quyền', 'lx-landing'); ?>
                        </button>
                        <?php if ($saved_key !== '') : ?>
                            <button type="submit" name="lx_kit_pro_deactivate_license" value="1" class="button button-link-delete" onclick="return confirm('<?php echo esc_js(__('Gỡ License Key sẽ ẩn toàn bộ tính năng trả phí trên website này. Tiếp tục?', 'lx-landing')); ?>');">
                                <?php echo esc_html__('Gỡ Key khỏi website', 'lx-landing'); ?>
                            </button>
                        <?php endif; ?>
                    </div>
                </form>

                <?php if ($is_active) : ?>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-top:20px;padding-top:18px;border-top:1px solid #f1f5f9;">
                        <div>
                            <span style="font-size:12px;color:#64748b;display:block;"><?php echo esc_html__('Mã bản quyền', 'lx-landing'); ?></span>
                            <strong style="color:#0f172a;"><?php echo esc_html($status['license_id'] ?: '—'); ?></strong>
                        </div>
                        <div>
                            <span style="font-size:12px;color:#64748b;display:block;"><?php echo esc_html__('Tên miền được cấp', 'lx-landing'); ?></span>
                            <strong style="color:#0f172a;"><?php echo esc_html($status['domain']); ?></strong>
                        </div>
                        <div>
                            <span style="font-size:12px;color:#64748b;display:block;"><?php echo esc_html__('Thời hạn sử dụng', 'lx-landing'); ?></span>
                            <strong style="color:#15803d;">
                                <?php echo $status['expires_at'] > 0 ? esc_html(wp_date('d/m/Y', $status['expires_at'])) : esc_html__('Vĩnh viễn', 'lx-landing'); ?>
                            </strong>
                        </div>
                        <div>
                            <span style="font-size:12px;color:#64748b;display:block;"><?php echo esc_html__('Số chức năng đã mở', 'lx-landing'); ?></span>
                            <strong style="color:#2563eb;"><?php echo (int) count($status['modules']); ?> / <?php echo (int) count($catalog); ?></strong>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($is_active) : ?>
                <div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:24px;box-shadow:0 1px 3px rgba(0,0,0,.04);">
                    <h2 style="margin:0 0 14px;font-size:16px;color:#0f172a;">
                        <?php echo esc_html__('Các chức năng đã kích hoạt trên website', 'lx-landing'); ?>
                    </h2>
                    <?php if (empty($status['modules'])) : ?>
                        <p style="color:#64748b;margin:0;"><?php echo esc_html__('Key hiện tại chưa bật chức năng nào.', 'lx-landing'); ?></p>
                    <?php else : ?>
                        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(270px,1fr));gap:12px;">
                            <?php foreach ($grouped as $group_name => $items) : ?>
                                <?php foreach ($items as $slug => $item) : ?>
                                    <?php if (!in_array($slug, $status['modules'], true)) continue; ?>
                                    <div style="border:1px solid #bbf7d0;background:#f0fdf4;border-radius:10px;padding:14px;">
                                        <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;margin-bottom:4px;">
                                            <span style="font-size:11px;font-weight:700;color:#15803d;text-transform:uppercase;">
                                                <?php echo esc_html($group_name); ?>
                                            </span>
                                            <span style="padding:1px 6px;border-radius:4px;font-size:10px;font-weight:700;background:#fef3c7;color:#b45309;">
                                                PRO
                                            </span>
                                        </div>
                                        <div style="font-size:14px;font-weight:700;color:#0f172a;margin-bottom:4px;">
                                            <?php echo esc_html($item['label']); ?>
                                        </div>
                                        <div style="font-size:12.5px;color:#475569;line-height:1.45;">
                                            <?php echo esc_html($item['desc']); ?>
                                        </div>
                                        <?php
                                        $target_admin_url = (string) ($item['admin_url'] ?? '');
                                        if ($slug === 'security_scanner' && in_array('security_cerber', $status['modules'], true)) {
                                            $target_admin_url = 'admin.php?page=lx-cerber&tab=scan';
                                        }
                                        ?>
                                        <?php if ($target_admin_url !== '') : ?>
                                            <div style="margin-top:10px;">
                                                <a href="<?php echo esc_url(admin_url($target_admin_url)); ?>" class="button button-small">
                                                    <?php echo esc_html__('Mở cấu hình →', 'lx-landing'); ?>
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php else : ?>
                <div style="background:#fff;border:1px dashed #cbd5e1;border-radius:12px;padding:24px;text-align:center;color:#64748b;">
                    <p style="margin:0;font-size:14px;">
                        <?php echo esc_html__('Tất cả chức năng nâng cao hiện đang được ẩn. Vui lòng nhập License Key để mở khóa các chức năng bạn đã đăng ký.', 'lx-landing'); ?>
                    </p>
                </div>
            <?php endif; ?>
        </div>

        <script>
        (function() {
            var btn = document.getElementById('lx-copy-domain-btn');
            var code = document.getElementById('lx-current-domain-code');
            if (!btn || !code) return;
            btn.addEventListener('click', function() {
                var text = code.textContent.trim();
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(function() {
                        btn.textContent = '<?php echo esc_js(__('Đã copy!', 'lx-landing')); ?>';
                        setTimeout(function() { btn.textContent = '<?php echo esc_js(__('Copy tên miền', 'lx-landing')); ?>'; }, 1800);
                    });
                }
            });
        })();
        </script>
        <?php
    }
}

LX_Kit_Pro_License::get_instance();

/**
 * Helper toàn cục kiểm tra module có được phép chạy theo License Key hay không.
 *
 * @param string $module_slug
 * @return bool
 */
function lx_kit_is_module_enabled($module_slug)
{
    return LX_Kit_Pro_License::get_instance()->is_module_enabled($module_slug);
}

/**
 * Helper kiểm tra trang Cài đặt chung (lx-kit-pro) có module nào đang mở hay không.
 *
 * @return bool
 */
function lx_kit_has_general_settings()
{
    return LX_Kit_Pro_License::get_instance()->has_general_settings();
}
