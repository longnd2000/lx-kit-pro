<?php
/**
 * LX Kit Pro — Zalo Login UI, Shortcode, Block & WooCommerce Integration
 *
 * Hiển thị nút "Đăng nhập bằng Zalo", xử lý shortcode [lx_zalo_login],
 * Gutenberg block lx-kit-pro/zalo-login, tích hợp WooCommerce My Account,
 * wp-login.php, hồ sơ người dùng và màn hình hoàn tất liên kết tài khoản.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Zalo_UI
{
    /**
     * Lưu thông báo tạm thời cho request hiện tại (tránh tiêu thụ cookie nhiều lần).
     *
     * @var array|null
     */
    private static $current_notice = null;
    private static $notice_printed = false;

    public static function init()
    {
        add_action('init', [__CLASS__, 'register_shortcode_and_block']);
        add_action('wp_head', [__CLASS__, 'render_site_verification_meta'], 1);
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_frontend_assets'], 25);
        add_action('enqueue_block_editor_assets', [__CLASS__, 'enqueue_block_editor_assets']);

        // Chỉ tích hợp WooCommerce (Đăng nhập / Đăng ký & My Account), giống Google Login
        add_action('woocommerce_before_customer_login_form', [__CLASS__, 'render_notice_banner']);
        add_action('woocommerce_before_my_account', [__CLASS__, 'render_notice_banner']);
        add_action('woocommerce_login_form_start', [__CLASS__, 'render_woo_login_button'], 15);
        add_action('woocommerce_register_form_start', [__CLASS__, 'render_woo_login_button'], 15);
        add_action('woocommerce_after_edit_account_form', [__CLASS__, 'render_woo_account_link_box']);
        add_action('woocommerce_account_dashboard', [__CLASS__, 'render_woo_account_link_box'], 25);
    }

    /**
     * Xuất thẻ meta xác thực quyền sở hữu domain Zalo ở đầu <head> (kể cả khi chưa bật nút Login).
     */
    public static function render_site_verification_meta()
    {
        $code = LX_Zalo_OAuth_Controller::get_site_verification_code();
        if ($code === '') {
            return;
        }
        echo '<meta name="zalo-platform-site-verification" content="' . esc_attr($code) . '" />' . "\n";
    }

    /**
     * Lấy thông báo của phiên hiện tại (mỗi request chỉ đọc cookie 1 lần).
     *
     * @return array|null
     */
    private static function get_notice()
    {
        if (self::$current_notice === null) {
            $notice               = LX_Zalo_OAuth_Controller::consume_notice();
            self::$current_notice = is_array($notice) ? $notice : [];
        }
        return !empty(self::$current_notice) ? self::$current_notice : null;
    }

    /**
     * Nạp stylesheet cho nút và giao diện Zalo Login.
     */
    public static function enqueue_frontend_assets()
    {
        if (!LX_Zalo_OAuth_Controller::is_enabled()) {
            return;
        }
        $css_rel  = 'assets/css/lx-zalo-login.css';
        $css_path = LX_KIT_PRO_PATH . $css_rel;
        if (file_exists($css_path)) {
            wp_enqueue_style(
                'lx-zalo-login',
                LX_KIT_PRO_URL . $css_rel,
                [],
                (string) filemtime($css_path)
            );
        }
    }

    /**
     * Đăng ký Shortcode [lx_zalo_login] và Gutenberg Block lx-kit-pro/zalo-login.
     */
    public static function register_shortcode_and_block()
    {
        add_shortcode('lx_zalo_login', [__CLASS__, 'shortcode_callback']);

        if (function_exists('register_block_type')) {
            register_block_type('lx-kit-pro/zalo-login', [
                'attributes'      => [
                    'buttonText'         => ['type' => 'string', 'default' => ''],
                    'redirectTo'         => ['type' => 'string', 'default' => ''],
                    'align'              => ['type' => 'string', 'default' => 'center'],
                    'hideWhenLoggedIn'   => ['type' => 'boolean', 'default' => true],
                ],
                'render_callback' => [__CLASS__, 'render_gutenberg_block'],
            ]);
        }
    }

    /**
     * Đăng ký script nhẹ cho trình soạn thảo Block Editor (không cần build step).
     */
    public static function enqueue_block_editor_assets()
    {
        if (!function_exists('register_block_type')) {
            return;
        }

        wp_register_script(
            'lx-zalo-login-block-editor',
            '',
            ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components'],
            LX_KIT_PRO_VERSION,
            true
        );

        $default_label = self::get_button_label();
        $inline_js     = '
            (function(blocks, element, blockEditor, components) {
                if (!blocks || !element) return;
                var el = element.createElement;
                var InspectorControls = blockEditor ? blockEditor.InspectorControls : null;
                var PanelBody = components ? components.PanelBody : null;
                var TextControl = components ? components.TextControl : null;
                var ToggleControl = components ? components.ToggleControl : null;
                blocks.registerBlockType("lx-kit-pro/zalo-login", {
                    title: "Đăng nhập bằng Zalo",
                    icon: "admin-users",
                    category: "widgets",
                    attributes: {
                        buttonText: { type: "string", default: "" },
                        redirectTo: { type: "string", default: "" },
                        align: { type: "string", default: "center" },
                        hideWhenLoggedIn: { type: "boolean", default: true }
                    },
                    edit: function(props) {
                        var attrs = props.attributes;
                        var label = attrs.buttonText || ' . wp_json_encode($default_label) . ';
                        var controls = InspectorControls ? el(InspectorControls, {},
                            el(PanelBody, { title: "Cấu hình nút Zalo Login", initialOpen: true },
                                el(TextControl, {
                                    label: "Nhãn nút",
                                    value: attrs.buttonText,
                                    placeholder: ' . wp_json_encode($default_label) . ',
                                    onChange: function(val) { props.setAttributes({ buttonText: val }); }
                                }),
                                el(TextControl, {
                                    label: "URL chuyển hướng sau đăng nhập",
                                    value: attrs.redirectTo,
                                    placeholder: "Để trống để dùng mặc định",
                                    onChange: function(val) { props.setAttributes({ redirectTo: val }); }
                                }),
                                el(ToggleControl, {
                                    label: "Ẩn khi đã đăng nhập",
                                    checked: !!attrs.hideWhenLoggedIn,
                                    onChange: function(val) { props.setAttributes({ hideWhenLoggedIn: val }); }
                                })
                            )
                        ) : null;
                        return el(element.Fragment, {}, controls,
                            el("div", {
                                style: {
                                    padding: "12px 16px",
                                    borderRadius: "8px",
                                    background: "#0068FF",
                                    color: "#ffffff",
                                    fontWeight: 600,
                                    textAlign: "center",
                                    fontFamily: "sans-serif"
                                }
                            }, label)
                        );
                    },
                    save: function() { return null; }
                });
            })(window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components);
        ';

        wp_enqueue_script('lx-zalo-login-block-editor');
        wp_add_inline_script('lx-zalo-login-block-editor', $inline_js);
    }

    /**
     * Render callback cho Gutenberg Block lx-kit-pro/zalo-login.
     */
    public static function render_gutenberg_block($attributes)
    {
        $atts = [
            'text'                => isset($attributes['buttonText']) ? (string) $attributes['buttonText'] : '',
            'redirect'            => isset($attributes['redirectTo']) ? (string) $attributes['redirectTo'] : '',
            'hide_when_logged_in' => isset($attributes['hideWhenLoggedIn']) && !$attributes['hideWhenLoggedIn'] ? 'no' : 'yes',
        ];
        return self::shortcode_callback($atts);
    }

    /**
     * Shortcode [lx_zalo_login].
     */
    public static function shortcode_callback($atts = [])
    {
        if (!LX_Zalo_OAuth_Controller::is_enabled()) {
            return '';
        }

        $atts = shortcode_atts([
            'text'                => '',
            'redirect'            => '',
            'class'               => '',
            'show_separator'      => 'no',
            'hide_when_logged_in' => 'yes',
        ], $atts, 'lx_zalo_login');

        if ($atts['hide_when_logged_in'] === 'yes' && is_user_logged_in()) {
            return '';
        }

        self::enqueue_frontend_assets();

        $out = '';
        if (!self::$notice_printed) {
            $notice = self::get_notice();
            if ($notice) {
                self::$notice_printed = true;
                $out                 .= self::build_notice_html($notice);
            }
        }

        $out .= self::build_button_html([
            'text'           => (string) $atts['text'],
            'redirect'       => (string) $atts['redirect'],
            'extra_class'    => (string) $atts['class'],
            'show_separator' => ($atts['show_separator'] === 'yes'),
        ]);

        return $out;
    }

    /**
     * Hiển thị nút Zalo trên form Đăng nhập / Đăng ký WooCommerce.
     */
    public static function render_woo_login_button()
    {
        if (!LX_Zalo_OAuth_Controller::is_enabled()) {
            return;
        }

        self::enqueue_frontend_assets();

        $redirect = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : '';
        $hide_sep = function_exists('lx_kit_woo_should_hide_default_login') && lx_kit_woo_should_hide_default_login();
        echo self::build_button_html([
            'redirect'       => $redirect,
            'show_separator' => !$hide_sep,
        ]);
    }

    /**
     * Hiển thị thông báo lỗi/hủy/thành công trên WooCommerce My Account.
     */
    public static function render_notice_banner()
    {
        $notice = self::get_notice();
        if ($notice && !self::$notice_printed) {
            self::$notice_printed = true;
            echo self::build_notice_html($notice);
        }
    }

    /**
     * Hiển thị khung Liên kết / Hủy liên kết tài khoản Zalo trong WooCommerce My Account.
     */
    public static function render_woo_account_link_box()
    {
        if (!is_user_logged_in() || !LX_Zalo_OAuth_Controller::is_enabled()) {
            return;
        }

        // Tránh lặp lại hai lần trên cùng trang nếu cả dashboard và edit-account cùng render
        static $rendered = false;
        if ($rendered) {
            return;
        }
        $rendered = true;

        self::enqueue_frontend_assets();

        $user_id      = get_current_user_id();
        $zalo_info    = LX_Zalo_User_Mapper::get_user_zalo_info($user_id);
        $zalo_phone   = LX_Zalo_User_Mapper::get_user_phone($user_id);
        $current_url  = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/');
        $user         = get_userdata($user_id);
        $has_email    = $user && trim((string) $user->user_email) !== '';
        ?>
        <div class="lx-zalo-account-card">
            <div class="lx-zalo-account-card__head">
                <?php echo self::get_zalo_svg_icon('lx-zalo-account-card__icon'); ?>
                <div>
                    <h3 class="lx-zalo-account-card__title"><?php echo esc_html__('Liên kết tài khoản Zalo', 'lx-landing'); ?></h3>
                    <p class="lx-zalo-account-card__desc">
                        <?php echo esc_html__('Đăng nhập nhanh và bảo mật bằng tài khoản Zalo của bạn.', 'lx-landing'); ?>
                    </p>
                </div>
            </div>

            <?php if ($zalo_info) : ?>
                <div class="lx-zalo-account-card__linked">
                    <div class="lx-zalo-account-card__profile">
                        <div>
                            <strong><?php echo esc_html($zalo_info['name'] !== '' ? $zalo_info['name'] : __('Đã liên kết Zalo', 'lx-landing')); ?></strong>
                            <div class="lx-zalo-account-card__meta">
                                <?php echo esc_html__('Mã liên kết:', 'lx-landing'); ?>
                                <code><?php echo esc_html(self::mask_zalo_id($zalo_info['id'])); ?></code>
                                <?php if ($zalo_phone !== '') : ?>
                                    <span style="margin:0 6px;color:#cbd5e1;">|</span>
                                    <?php echo esc_html__('SĐT:', 'lx-landing'); ?>
                                    <strong><?php echo esc_html($zalo_phone); ?></strong>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php if ($has_email) : ?>
                        <a href="<?php echo esc_url(LX_Zalo_OAuth_Controller::get_unlink_url($current_url)); ?>"
                           class="lx-zalo-btn-unlink"
                           onclick="return confirm('<?php echo esc_js(__('Bạn có chắc muốn hủy liên kết tài khoản Zalo này?', 'lx-landing')); ?>');">
                            <?php echo esc_html__('Hủy liên kết Zalo', 'lx-landing'); ?>
                        </a>
                    <?php else : ?>
                        <span class="lx-zalo-account-card__warn">
                            <?php echo esc_html__('Vui lòng cập nhật Email ở mục Chi tiết tài khoản trước khi hủy liên kết.', 'lx-landing'); ?>
                        </span>
                    <?php endif; ?>
                </div>
            <?php else : ?>
                <div class="lx-zalo-account-card__action">
                    <a href="<?php echo esc_url(LX_Zalo_OAuth_Controller::get_start_url($current_url, 'link')); ?>" class="lx-btn-zalo-login lx-btn-zalo-login--compact">
                        <?php echo self::get_zalo_svg_icon('lx-zalo-icon'); ?>
                        <span><?php echo esc_html__('Liên kết tài khoản Zalo', 'lx-landing'); ?></span>
                    </a>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Render trang nhập lại số Zalo xác thực sau khi đăng nhập Zalo lần đầu (lưu vào billing_phone).
     */
    public static function render_phone_completion_page(WP_User $user, $redirect_to, $error_msg = '', $prefill_phone = '')
    {
        self::enqueue_frontend_assets();
        $site_name = get_bloginfo('name');
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo('charset'); ?>" />
            <meta name="viewport" content="width=device-width, initial-scale=1" />
            <title><?php echo esc_html__('Xác thực số Zalo', 'lx-landing') . ' - ' . esc_html($site_name); ?></title>
            <?php wp_head(); ?>
        </head>
        <body class="lx-zalo-complete-body">
            <main class="lx-zalo-complete-wrap">
                <div class="lx-zalo-complete-card">
                    <div class="lx-zalo-complete-card__header">
                        <div class="lx-zalo-complete-card__avatar lx-zalo-complete-card__avatar--placeholder">
                            <?php echo self::get_zalo_svg_icon('lx-zalo-icon'); ?>
                        </div>
                        <h1><?php echo esc_html__('Xác thực số điện thoại Zalo', 'lx-landing'); ?></h1>
                        <p>
                            <?php
                            echo sprintf(
                                esc_html__('Xin chào %s! Vui lòng nhập lại số Zalo của bạn để hoàn tất xác thực tài khoản và hỗ trợ đơn hàng.', 'lx-landing'),
                                '<strong>' . esc_html($user->display_name !== '' ? $user->display_name : $user->user_login) . '</strong>'
                            );
                            ?>
                        </p>
                    </div>

                    <?php if ($error_msg !== '') : ?>
                        <div class="lx-zalo-notice lx-zalo-notice--error" role="alert">
                            <?php echo esc_html($error_msg); ?>
                        </div>
                    <?php endif; ?>

                    <form method="post" class="lx-zalo-complete-form">
                        <?php wp_nonce_field('lx_zalo_save_phone_' . $user->ID, 'lx_zalo_phone_nonce'); ?>
                        <input type="hidden" name="redirect_to" value="<?php echo esc_attr($redirect_to); ?>" />

                        <label class="lx-zalo-field">
                            <span><?php echo esc_html__('Nhập lại số Zalo xác thực', 'lx-landing'); ?> <span class="lx-zalo-required" aria-hidden="true">*</span></span>
                            <input type="tel"
                                   name="zalo_phone"
                                   value="<?php echo esc_attr($prefill_phone); ?>"
                                   required
                                   aria-required="true"
                                   autofocus
                                   inputmode="tel"
                                   autocomplete="tel"
                                   placeholder="0912345678" />
                        </label>
                        <button type="submit" class="lx-btn-zalo-login">
                            <?php echo esc_html__('Xác thực & Tiếp tục', 'lx-landing'); ?>
                        </button>
                    </form>
                </div>
            </main>
            <?php wp_footer(); ?>
        </body>
        </html>
        <?php
    }

    /**
     * Render HTML nút Đăng nhập bằng Zalo.
     */
    public static function build_button_html(array $args = [])
    {
        $text           = !empty($args['text']) ? (string) $args['text'] : self::get_button_label();
        $redirect       = isset($args['redirect']) ? (string) $args['redirect'] : '';
        $extra_class    = !empty($args['extra_class']) ? ' ' . sanitize_html_class($args['extra_class']) : '';
        $show_separator = !empty($args['show_separator']);
        $auth_url       = LX_Zalo_OAuth_Controller::get_start_url($redirect, 'login');

        ob_start();
        ?>
        <div class="lx_zalo_login_wrap<?php echo esc_attr($extra_class); ?>">
            <a href="<?php echo esc_url($auth_url); ?>" class="lx-btn-zalo-login" rel="nofollow">
                <?php echo self::get_zalo_svg_icon('lx-zalo-icon'); ?>
                <span><?php echo esc_html($text); ?></span>
            </a>
            <?php if ($show_separator) : ?>
                <p class="lx_zalo_separator"><span><?php echo esc_html__('Hoặc', 'lx-landing'); ?></span></p>
            <?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    private static function build_notice_html(array $notice)
    {
        $type = in_array($notice['type'] ?? 'notice', ['success', 'error', 'notice'], true) ? $notice['type'] : 'notice';
        return '<div class="lx-zalo-notice lx-zalo-notice--' . esc_attr($type) . '" role="alert">'
            . esc_html((string) ($notice['message'] ?? ''))
            . '</div>';
    }

    private static function get_button_label()
    {
        return __('Đăng nhập bằng Zalo', 'lx-landing');
    }

    private static function mask_zalo_id($zalo_id)
    {
        $len = strlen($zalo_id);
        if ($len <= 6) {
            return $zalo_id;
        }
        return substr($zalo_id, 0, 3) . str_repeat('*', max(3, $len - 6)) . substr($zalo_id, -3);
    }

    /**
     * SVG biểu tượng Zalo nội tuyến (không phụ thuộc ảnh ngoài).
     */
    public static function get_zalo_svg_icon($class = 'lx-zalo-icon')
    {
        return '<svg class="' . esc_attr($class) . '" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" aria-hidden="true">'
            . '<rect width="48" height="48" rx="12" fill="#0068FF"/>'
            . '<path fill="#FFFFFF" d="M24.2 9C15.1 9 8 15.1 8 22.8c0 4.4 2.3 8.4 6 11-.2 1.9-.9 4.1-2.2 5.7-.3.4 0 1 .5.9 2.9-.4 5.9-1.6 7.8-2.9 1.3.3 2.7.5 4.1.5 9.1 0 16.2-6.1 16.2-13.8C40.4 15.1 33.3 9 24.2 9zm-8.5 18.2h-5.2c-.6 0-1-.4-1-1 0-.3.1-.5.3-.7l4.2-5.4h-3.6c-.5 0-.9-.4-.9-.9s.4-.9.9-.9h5.3c.6 0 1 .4 1 1 0 .3-.1.5-.3.7l-4.2 5.4h3.5c.5 0 .9.4.9.9s-.4.9-.9.9zm6.2 0c-.5 0-.9-.4-.9-.9v-.3c-.6.4-1.3.6-2.1.6-1.8 0-3.2-1.5-3.2-3.4s1.4-3.4 3.2-3.4c.8 0 1.5.2 2.1.6v-.1c0-.5.4-.9.9-.9s.9.4.9.9v6c0 .5-.4.9-.9.9zm3.6 0c-.5 0-.9-.4-.9-.9v-9.2c0-.5.4-.9.9-.9s.9.4.9.9v9.2c0 .5-.4.9-.9.9zm5.8.1c-1.9 0-3.4-1.5-3.4-3.4s1.5-3.4 3.4-3.4 3.4 1.5 3.4 3.4-1.5 3.4-3.4 3.4z"/>'
            . '<circle cx="18.9" cy="23.2" r="1.6" fill="#0068FF"/>'
            . '<circle cx="31.3" cy="23.9" r="1.6" fill="#0068FF"/>'
            . '</svg>';
    }
}
