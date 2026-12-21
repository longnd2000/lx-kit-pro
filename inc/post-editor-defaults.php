<?php
/**
 * Post, Product & Order Editor Defaults & Lock Rules
 *
 * Chuẩn hóa giao diện và ràng buộc nhập liệu mặc định trong wp-admin:
 * - Với 'post' (Bài viết):
 *   1. Chặn kéo thả, thu gọn & sắp xếp lại vị trí các box, cố định theo bố cục mặc định.
 *   2. Bắt buộc nhập Tiêu đề và Ảnh đại diện (nếu box đang hiển thị) với viền đỏ & cảnh báo đỏ.
 *   3. Khóa cứng Tùy chọn màn hình (2 cột, editor_expand = on, chỉ hiện Danh mục & Ảnh đại diện).
 * - Với 'product' (Sản phẩm):
 *   1. Chặn kéo thả, thu gọn và cố định thứ tự các box (Product Settings nằm cuối).
 *   2. Bắt buộc nhập Tên sản phẩm và Ảnh sản phẩm (nếu box đang hiển thị) với viền đỏ & cảnh báo đỏ.
 *   3. Khóa cứng Tùy chọn màn hình theo mặc định (2 cột, editor_expand = off, ẩn Thương hiệu, Thẻ, Đường dẫn).
 * - Với 'woocommerce_page_wc-orders' & 'shop_order' (Đơn hàng):
 *   Chặn kéo thả, thu gọn, cố định thứ tự và khóa Tùy chọn màn hình (chỉ hiện Đơn hàng hành động, Đơn hàng dữ liệu, Mặt hàng, Xuất Hóa Đơn, Đơn hàng ghi chú).
 *
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Post_Editor_Defaults
{
    /**
     * Cấu hình mặc định cố định theo từng màn hình (post, product, order).
     */
    private static function get_screen_configs()
    {
        $order_config = [
            'enforce_visibility' => true,
            'visible' => [
                'woocommerce-order-actions',
                'woocommerce-order-data',
                'woocommerce-order-items',
                'lx_order_invoice_box',
                'woocommerce-order-notes',
            ],
            'hidden' => [
                'woocommerce-order-downloads',
                'order_custom',
                'postcustom',
                'woocommerce-order-source-data',
                'woocommerce-customer-history',
            ],
            'order' => [
                'acf_after_title' => '',
                'side'            => 'woocommerce-order-actions,lx_order_invoice_box,woocommerce-order-notes',
                'normal'          => 'woocommerce-order-data,woocommerce-order-items',
                'advanced'        => '',
            ],
            'layout'        => 2,
            'editor_expand' => null,
            'lock_drag'     => true,
            'lock_collapse' => true,
            'validate_req'  => false,
            'sticky_publish'=> true,
        ];

        $lock_only_config = [
            'enforce_visibility' => false,
            'visible'            => [],
            'hidden'             => [],
            'order'              => [],
            'layout'             => 2,
            'editor_expand'      => null,
            'lock_drag'          => true,
            'lock_collapse'      => true,
            'validate_req'       => false,
            'sticky_publish'     => true,
        ];

        return [
            'post' => [
                'enforce_visibility' => true,
                'visible' => ['submitdiv', 'categorydiv', 'postimagediv'],
                'hidden'  => [
                    'revisionsdiv',
                    'postexcerpt',
                    'trackbacksdiv',
                    'commentstatusdiv',
                    'commentsdiv',
                    'slugdiv',
                    'authordiv',
                    'post_qr_code',
                    'tagsdiv-post_tag',
                    'ewww-disable-resize-metabox',
                ],
                'order' => [
                    'acf_after_title' => '',
                    'side'            => 'submitdiv,categorydiv,postimagediv',
                    'normal'          => '',
                    'advanced'        => '',
                ],
                'layout'        => 2,
                'editor_expand' => 'on',
                'lock_drag'     => true,
                'lock_collapse' => true,
                'validate_req'  => true,
                'sticky_publish'=> true,
            ],
            'product' => [
                'enforce_visibility' => true,
                'visible' => [
                    'submitdiv',
                    'product_catdiv',
                    'postimagediv',
                    'woocommerce-product-images',
                    'woocommerce-product-data',
                    'postexcerpt',
                    'acf-group_lx_product_settings',
                ],
                'hidden' => [
                    'product_branddiv',
                    'tagsdiv-product_tag',
                    'slugdiv',
                ],
                'order' => [
                    'acf_after_title' => '',
                    'side'            => 'submitdiv,product_catdiv,postimagediv,woocommerce-product-images',
                    'normal'          => 'woocommerce-product-data,postexcerpt,acf-group_lx_product_settings',
                    'advanced'        => '',
                ],
                'layout'        => 2,
                'editor_expand' => 'off',
                'lock_drag'     => true,
                'lock_collapse' => true,
                'validate_req'  => true,
                'sticky_publish'=> true,
            ],
            'woocommerce_page_wc-orders' => $order_config,
            'shop_order'                 => $order_config,
            'page'                       => $lock_only_config,
            'lx_service'                 => $lock_only_config,
            'lx_project'                 => $lock_only_config,
            'lx_event'                   => $lock_only_config,
            'lx_career'                  => $lock_only_config,
            'lx_pricing'                 => $lock_only_config,
            'lx_faq'                     => $lock_only_config,
            'lx_testimonial'             => $lock_only_config,
            'lx_partner'                 => $lock_only_config,
            'lx_team'                    => $lock_only_config,
            'lx_form'                    => $lock_only_config,
        ];
    }

    /**
     * Khởi tạo hooks.
     */
    public static function init()
    {
        $configs = self::get_screen_configs();
        foreach ($configs as $pt => $cfg) {
            if (!empty($cfg['enforce_visibility'])) {
                add_filter("get_user_option_metaboxhidden_{$pt}", function ($result) use ($pt) {
                    return self::get_locked_hidden_metaboxes($pt);
                }, 999);

                add_filter("get_user_option_screen_layout_{$pt}", function ($result) use ($pt) {
                    $all = self::get_screen_configs();
                    return $all[$pt]['layout'];
                }, 999);
            }

            if (!empty($cfg['lock_collapse'])) {
                add_filter("get_user_option_closedpostboxes_{$pt}", function ($result) {
                    return [];
                }, 999);
            }

            if (!empty($cfg['order'])) {
                add_filter("get_user_option_meta-box-order_{$pt}", function ($result) use ($pt) {
                    $all = self::get_screen_configs();
                    return $all[$pt]['order'];
                }, 999);
            }
        }

        add_filter('default_hidden_meta_boxes', [__CLASS__, 'filter_screen_hidden_metaboxes'], 999, 2);
        add_filter('hidden_meta_boxes', [__CLASS__, 'filter_screen_hidden_metaboxes'], 999, 2);
        add_filter('wp_editor_expand', [__CLASS__, 'filter_editor_expand'], 999, 2);
        add_filter('get_user_option_user-settings', [__CLASS__, 'filter_user_settings'], 999);
        add_filter('enter_title_here', [__CLASS__, 'filter_enter_title_here'], 999, 2);

        // Chặn AJAX lưu thay đổi Tùy chọn màn hình / vị trí box
        add_action('wp_ajax_closed-postboxes', [__CLASS__, 'lock_ajax_closed_postboxes'], 1);
        add_action('wp_ajax_meta-box-order', [__CLASS__, 'lock_ajax_meta_box_order'], 1);

        // Đồng bộ usermeta về mặc định khi mở trang sửa/tạo
        add_action('admin_init', [__CLASS__, 'enforce_screen_defaults']);

        // CSS & JS cho màn hình post/product và sticky nút Lưu/Xuất bản toàn bộ wp-admin
        add_action('admin_head', [__CLASS__, 'render_admin_styles']);
        add_action('admin_print_footer_scripts', [__CLASS__, 'render_admin_scripts'], 999);

        // Safeguard phía server cho 'post'
        add_filter('wp_insert_post_data', [__CLASS__, 'validate_post_before_save'], 10, 2);
        add_filter('redirect_post_location', [__CLASS__, 'add_validation_error_query_arg'], 10, 2);
        add_action('admin_notices', [__CLASS__, 'render_server_validation_notice']);
    }

    /**
     * Xác định key màn hình hiện tại (post, product, shop_order hoặc woocommerce_page_wc-orders khi edit/new).
     */
    private static function detect_current_post_type()
    {
        if (function_exists('get_current_screen')) {
            $screen = get_current_screen();
            if ($screen) {
                if ($screen->id === 'woocommerce_page_wc-orders') {
                    $action = isset($_GET['action']) ? sanitize_key($_GET['action']) : '';
                    return in_array($action, ['edit', 'new'], true) ? 'woocommerce_page_wc-orders' : '';
                }
                if ($screen->base === 'post' && !empty($screen->post_type)) {
                    return $screen->post_type;
                }
            }
        }

        global $pagenow;
        if ($pagenow === 'admin.php') {
            $page   = isset($_GET['page']) ? sanitize_key($_GET['page']) : '';
            $action = isset($_GET['action']) ? sanitize_key($_GET['action']) : '';
            if ($page === 'wc-orders' && in_array($action, ['edit', 'new'], true)) {
                return 'woocommerce_page_wc-orders';
            }
            return '';
        }

        if (!in_array($pagenow, ['post.php', 'post-new.php'], true)) {
            return '';
        }

        $post_type = isset($_GET['post_type']) ? sanitize_key($_GET['post_type']) : '';
        if (empty($post_type) && !empty($_GET['post'])) {
            $post_type = get_post_type((int) $_GET['post']);
        } elseif (empty($post_type) && $pagenow === 'post-new.php') {
            $post_type = 'post';
        }

        return (string) $post_type;
    }

    /**
     * Lấy cấu hình cho post type hiện tại nếu có quản lý.
     */
    private static function get_current_config()
    {
        $pt = self::detect_current_post_type();
        $configs = self::get_screen_configs();
        if ($pt && isset($configs[$pt])) {
            return [$pt, $configs[$pt]];
        }
        return ['', null];
    }

    /**
     * Lấy danh sách đầy đủ box bị ẩn cho một post type (mặc định + mọi box phụ ngoài danh sách cho phép).
     */
    private static function get_locked_hidden_metaboxes($post_type)
    {
        global $wp_meta_boxes;

        $configs = self::get_screen_configs();
        if (!isset($configs[$post_type])) {
            return [];
        }

        $visible = $configs[$post_type]['visible'];
        $hidden  = $configs[$post_type]['hidden'];

        if (!empty($wp_meta_boxes[$post_type]) && is_array($wp_meta_boxes[$post_type])) {
            foreach ($wp_meta_boxes[$post_type] as $priorities) {
                if (!is_array($priorities)) {
                    continue;
                }
                foreach ($priorities as $boxes) {
                    if (!is_array($boxes)) {
                        continue;
                    }
                    foreach ($boxes as $box_id => $box_data) {
                        if ($box_data === false) {
                            continue;
                        }
                        if (!in_array($box_id, $visible, true) && !in_array($box_id, $hidden, true)) {
                            $hidden[] = $box_id;
                        }
                    }
                }
            }
        }

        return array_values(array_diff($hidden, $visible));
    }

    public static function filter_screen_hidden_metaboxes($hidden, $screen)
    {
        $configs = self::get_screen_configs();
        if ($screen && isset($configs[$screen->id]) && !empty($configs[$screen->id]['enforce_visibility'])) {
            return self::get_locked_hidden_metaboxes($screen->id);
        }
        return $hidden;
    }

    public static function filter_editor_expand($expand, $post_type)
    {
        $configs = self::get_screen_configs();
        if (isset($configs[$post_type]) && !empty($configs[$post_type]['editor_expand'])) {
            return ($configs[$post_type]['editor_expand'] === 'on');
        }
        return $expand;
    }

    /**
     * Ép editor_expand trong chuỗi user-settings theo cấu hình của post/product.
     */
    public static function filter_user_settings($settings)
    {
        list($pt, $cfg) = self::get_current_config();
        if (!$cfg || empty($cfg['editor_expand'])) {
            return $settings;
        }

        parse_str(is_string($settings) ? $settings : '', $parsed);
        $parsed['editor_expand'] = $cfg['editor_expand'];
        return build_query($parsed);
    }

    /**
     * Chặn AJAX lưu danh sách box ẩn/mở, luôn ghi lại mặc định.
     */
    public static function lock_ajax_closed_postboxes()
    {
        $page = isset($_POST['page']) ? sanitize_key($_POST['page']) : '';
        $configs = self::get_screen_configs();
        if (!isset($configs[$page])) {
            return;
        }

        check_ajax_referer('closedpostboxes', 'closedpostboxesnonce');

        $user_id = get_current_user_id();
        if ($user_id) {
            update_user_meta($user_id, "closedpostboxes_{$page}", []);
            if (!empty($configs[$page]['enforce_visibility'])) {
                update_user_meta($user_id, "metaboxhidden_{$page}", $configs[$page]['hidden']);
            }
        }

        wp_die('1');
    }

    /**
     * Chặn AJAX lưu số cột layout (và thứ tự box nếu có khóa), luôn ghi lại mặc định.
     */
    public static function lock_ajax_meta_box_order()
    {
        $page = isset($_POST['page']) ? sanitize_key($_POST['page']) : '';
        $configs = self::get_screen_configs();
        if (!isset($configs[$page])) {
            return;
        }

        check_ajax_referer('meta-box-order');

        $user_id = get_current_user_id();
        if ($user_id && empty($configs[$page]['lock_drag'])) {
            if (!empty($configs[$page]['order'])) {
                update_user_meta($user_id, "meta-box-order_{$page}", $configs[$page]['order']);
            } elseif (!empty($_POST['order']) && is_array($_POST['order'])) {
                update_user_meta($user_id, "meta-box-order_{$page}", $_POST['order']);
            }
            update_user_meta($user_id, "screen_layout_{$page}", $configs[$page]['layout']);
        } elseif ($user_id && !empty($configs[$page]['order'])) {
            update_user_meta($user_id, "meta-box-order_{$page}", $configs[$page]['order']);
            update_user_meta($user_id, "screen_layout_{$page}", $configs[$page]['layout']);
        }

        wp_send_json_success();
    }

    /**
     * Reset usermeta về mặc định mỗi lần truy cập màn hình chỉnh sửa post/product.
     */
    public static function enforce_screen_defaults()
    {
        list($pt, $cfg) = self::get_current_config();
        if (!$cfg) {
            return;
        }

        $user_id = get_current_user_id();
        if (!$user_id) {
            return;
        }

        if (!empty($cfg['enforce_visibility'])) {
            update_user_meta($user_id, "metaboxhidden_{$pt}", $cfg['hidden']);
            update_user_meta($user_id, "screen_layout_{$pt}", $cfg['layout']);
        }
        if (!empty($cfg['lock_collapse'])) {
            update_user_meta($user_id, "closedpostboxes_{$pt}", []);
        }
        if (!empty($cfg['order'])) {
            update_user_meta($user_id, "meta-box-order_{$pt}", $cfg['order']);
        }

        if (!empty($cfg['editor_expand']) && function_exists('get_user_setting') && function_exists('set_user_setting')) {
            if (get_user_setting('editor_expand', 'on') !== $cfg['editor_expand']) {
                set_user_setting('editor_expand', $cfg['editor_expand']);
            }
        }
    }

    /**
     * CSS sticky nút Xuất bản/Lưu (toàn wp-admin) và khóa giao diện/validate (post & product).
     */
    public static function render_admin_styles()
    {
        list($pt, $cfg) = self::get_current_config();
        ?>
        <style id="lx-post-editor-defaults-css">
            #lx-order-publishing-action {
                display: inline-flex;
                align-items: center;
                flex-shrink: 0;
            }
            #publishing-action.lx-publish-btn-sticky,
            #poststuff #publishing-action.lx-publish-btn-sticky,
            #lx-order-publishing-action.lx-publish-btn-sticky,
            #poststuff #lx-order-publishing-action.lx-publish-btn-sticky {
                position: fixed !important;
                float: none !important;
                z-index: 999 !important;
                display: inline-flex !important;
                align-items: center !important;
                gap: 6px !important;
                background-color: #ffffff !important;
                padding: 8px 10px !important;
                border: 1px solid #b5b7bb !important;
                border-radius: 6px !important;
                box-shadow: 0 12px 30px rgba(0, 0, 0, 0.18), 0 4px 10px rgba(0, 0, 0, 0.10) !important;
                transition: box-shadow 0.2s ease !important;
            }
            #publishing-action.lx-publish-btn-sticky .spinner,
            #poststuff #publishing-action.lx-publish-btn-sticky .spinner {
                float: none !important;
                margin: 0 !important;
            }
            #lx-publish-btn-spacer {
                display: none;
                float: right;
            }
            #lx-publish-btn-spacer.is-active {
                display: block;
            }
            <?php if ($cfg && !empty($cfg['lock_drag'])): ?>
            #poststuff .postbox .hndle,
            #poststuff .postbox .postbox-header h2 {
                cursor: default !important;
            }
            #poststuff .postbox .handle-order-higher,
            #poststuff .postbox .handle-order-lower {
                display: none !important;
            }
            #poststuff .meta-box-sortables.empty-container {
                border: none !important;
                min-height: 0 !important;
            }
            <?php endif; ?>

            <?php if (!empty($cfg['lock_collapse'])): ?>
            /* Chặn thu gọn metabox trên cả Bài viết và Sản phẩm */
            #poststuff .postbox .handlediv,
            #poststuff .postbox .toggle-indicator {
                display: none !important;
            }
            #poststuff .postbox.closed .inside {
                display: block !important;
            }
            <?php if (empty($cfg['lock_drag'])): ?>
            #poststuff .postbox .hndle,
            #poststuff .postbox .postbox-header h2 {
                cursor: move;
            }
            <?php endif; ?>
            <?php endif; ?>

            <?php if (!empty($cfg['validate_req'])): ?>
            #titlewrap .lx-required-star,
            #postimagediv .postbox-header h2 .lx-required-star {
                color: #d63638;
                font-weight: 700;
                margin-left: 4px;
            }
            #title.lx-field-error {
                border: 2px solid #d63638 !important;
                box-shadow: 0 0 0 1px #d63638 !important;
                background-color: #fff8f8 !important;
            }
            #postimagediv.lx-field-error {
                border: 2px solid #d63638 !important;
                box-shadow: 0 0 0 1px #d63638 !important;
            }
            #postimagediv.lx-field-error .postbox-header {
                background-color: #fff2f2 !important;
                border-bottom-color: #d63638 !important;
            }
            .lx-required-warning {
                color: #d63638;
                background-color: #fff2f2;
                border-left: 3px solid #d63638;
                padding: 8px 10px;
                margin-top: 8px;
                font-size: 13px;
                font-weight: 600;
                line-height: 1.4;
                border-radius: 2px;
            }
            <?php endif; ?>
        </style>
        <?php
    }

    /**
     * JS sticky nút Xuất bản/Lưu (toàn wp-admin) và khóa editor/validate (post & product).
     */
    public static function render_admin_scripts()
    {
        list($pt, $cfg) = self::get_current_config();
        ?>
        <script id="lx-post-editor-defaults-js">
        jQuery(function($) {
            <?php if ($cfg && !empty($cfg['editor_expand'])): ?>
            // Luôn giữ editor_expand theo mặc định của post type
            var lockedExpand = <?php echo wp_json_encode($cfg['editor_expand']); ?>;
            if (typeof setUserSetting === 'function') {
                setUserSetting('editor_expand', lockedExpand);
            }
            $('#editor-expand-toggle').on('change', function() {
                if (typeof setUserSetting === 'function') {
                    setUserSetting('editor_expand', lockedExpand);
                }
            });
            <?php endif; ?>

            <?php if (!empty($cfg['lock_collapse'])): ?>
            // Chặn thu gọn / đóng mở các metabox trên cả Bài viết và Sản phẩm
            function lockCollapseBoxes() {
                $('#poststuff .postbox').removeClass('closed');
                $('#poststuff .postbox .handlediv').attr('aria-expanded', 'true');
                $('.postbox .hndle, .postbox .handlediv').off('click.postboxes');
            }

            if (window.postboxes) {
                var origAddToggles = window.postboxes.add_postbox_toggles;
                if (typeof origAddToggles === 'function' && !origAddToggles.__lxLocked) {
                    window.postboxes.add_postbox_toggles = function() {
                        origAddToggles.apply(this, arguments);
                        lockCollapseBoxes();
                    };
                    window.postboxes.add_postbox_toggles.__lxLocked = true;
                }
                window.postboxes.handle_click = function() {};
            }

            lockCollapseBoxes();
            $(window).on('load', lockCollapseBoxes);
            setTimeout(lockCollapseBoxes, 100);
            setTimeout(lockCollapseBoxes, 500);
            <?php endif; ?>

            <?php if (!empty($cfg['lock_drag'])): ?>
            // Chặn hoàn toàn kéo thả thay đổi vị trí các metabox (hủy sortable sau khi postbox.js khởi tạo)
            function disableMetaboxSortables() {
                $('.meta-box-sortables').each(function() {
                    var $el = $(this);
                    if ($el.data('ui-sortable') || $el.hasClass('ui-sortable')) {
                        try {
                            $el.sortable('destroy');
                        } catch (err) {
                            $el.sortable('disable');
                        }
                    }
                    $el.off('mousedown.sortable touchstart.sortable');
                });
                $('#poststuff .postbox .hndle, #poststuff .postbox .postbox-header').css('cursor', 'default');
            }

            if (window.postboxes) {
                var origPostboxesInit = window.postboxes.init;
                if (typeof origPostboxesInit === 'function' && !origPostboxesInit.__lxLocked) {
                    window.postboxes.init = function() {
                        origPostboxesInit.apply(this, arguments);
                        disableMetaboxSortables();
                    };
                    window.postboxes.init.__lxLocked = true;
                }
                window.postboxes.save_order = function() {};
                window.postboxes.handleOrder = function() {};
            }

            disableMetaboxSortables();
            $(window).on('load', disableMetaboxSortables);
            setTimeout(disableMetaboxSortables, 100);
            setTimeout(disableMetaboxSortables, 500);
            <?php endif; ?>

            <?php if (!empty($cfg['validate_req'])): ?>
            // Validate bắt buộc Tiêu đề/Tên và Ảnh đại diện
            var isProduct = <?php echo wp_json_encode($pt === 'product'); ?>;
            var titlePlaceholder = isProduct ? 'Nhập tên sản phẩm (bắt buộc)' : 'Nhập tiêu đề bài viết (bắt buộc)';
            var titleReqMsg      = isProduct ? 'Vui lòng nhập tên sản phẩm (bắt buộc).' : 'Vui lòng nhập tiêu đề bài viết (bắt buộc).';
            var titleErrItem     = isProduct ? 'Thiếu <strong>Tên sản phẩm</strong>.' : 'Thiếu <strong>Tiêu đề bài viết</strong>.';
            var thumbReqMsg      = isProduct ? 'Vui lòng chọn Ảnh sản phẩm cho sản phẩm (bắt buộc).' : 'Vui lòng chọn Ảnh đại diện (Featured Image) cho bài viết.';
            var thumbErrItem     = isProduct ? 'Thiếu <strong>Ảnh sản phẩm</strong>.' : 'Thiếu <strong>Ảnh đại diện (Featured Image)</strong>.';
            var noticeHeading    = isProduct ? 'Không thể lưu/xuất bản sản phẩm:' : 'Không thể lưu/xuất bản bài viết:';

            var $titleInput  = $('#title');
            var $titleWrap   = $('#titlewrap');
            var $titlePrompt = $('#title-prompt-text');
            var $thumbBox    = $('#postimagediv');

            // Dùng label #title-prompt-text gốc của WP thay vì gắn thêm placeholder gây đè 2 lớp chữ
            if ($titlePrompt.length) {
                $titlePrompt.text(titlePlaceholder);
                $titleInput.removeAttr('placeholder');
            } else if ($titleInput.length && !$titleInput.attr('placeholder')) {
                $titleInput.attr('placeholder', titlePlaceholder);
            }

            if ($thumbBox.length) {
                var $thumbHeading = $thumbBox.find('.postbox-header h2, h2.hndle').first();
                if ($thumbHeading.length && !$thumbHeading.find('.lx-required-star').length) {
                    $thumbHeading.append('<span class="lx-required-star" title="Bắt buộc">*</span>');
                }
            }

            function clearTitleError() {
                $titleInput.removeClass('lx-field-error');
                $titleWrap.next('.lx-required-warning').remove();
            }

            function clearThumbError() {
                $thumbBox.removeClass('lx-field-error');
                $thumbBox.find('.lx-required-warning').remove();
            }

            function hasValidThumbnail() {
                if (!$thumbBox.length || !$thumbBox.is(':visible') || $thumbBox.hasClass('hide-if-js')) {
                    return true;
                }
                var val = parseInt($('#_thumbnail_id').val(), 10);
                return !isNaN(val) && val > 0;
            }

            function showTopNotice(messages) {
                $('#lx-post-validation-notice').remove();
                var html = '<div id="lx-post-validation-notice" class="notice notice-error is-dismissible"><p><strong>' + noticeHeading + '</strong></p><ul style="margin: 4px 0 8px 18px; list-style: disc;">';
                $.each(messages, function(_, msg) {
                    html += '<li>' + msg + '</li>';
                });
                html += '</ul></div>';

                var $anchor = $('.wp-header-end').first();
                if ($anchor.length) {
                    $anchor.after(html);
                } else {
                    $('#poststuff').before(html);
                }
            }

            $titleInput.on('input keyup change', function() {
                if ($.trim($titleInput.val()) !== '') {
                    clearTitleError();
                    if (!$thumbBox.hasClass('lx-field-error')) {
                        $('#lx-post-validation-notice').remove();
                    }
                }
            });

            if ($thumbBox.length && typeof MutationObserver !== 'undefined') {
                var thumbObserver = new MutationObserver(function() {
                    if (hasValidThumbnail()) {
                        clearThumbError();
                        if (!$titleInput.hasClass('lx-field-error')) {
                            $('#lx-post-validation-notice').remove();
                        }
                    }
                });
                thumbObserver.observe($thumbBox[0], { childList: true, subtree: true, attributes: true });
            }

            $(document).on('change', '#_thumbnail_id', function() {
                if (hasValidThumbnail()) {
                    clearThumbError();
                }
            });

            var allowPreviewSubmit = false;
            $('#post-preview').on('click', function() {
                allowPreviewSubmit = true;
                setTimeout(function() { allowPreviewSubmit = false; }, 1000);
            });

            $('#post').on('submit', function(e) {
                if (allowPreviewSubmit) {
                    return true;
                }

                var activeEl = document.activeElement;
                if (activeEl && $(activeEl).closest('#delete-action').length) {
                    return true;
                }

                clearTitleError();
                clearThumbError();

                var errors = [];
                var $firstErrorEl = null;

                if ($.trim($titleInput.val()) === '') {
                    $titleInput.addClass('lx-field-error');
                    $titleWrap.after('<div class="lx-required-warning">' + titleReqMsg + '</div>');
                    errors.push(titleErrItem);
                    $firstErrorEl = $titleInput;
                }

                if (!hasValidThumbnail()) {
                    $thumbBox.addClass('lx-field-error');
                    $thumbBox.find('.inside').append('<div class="lx-required-warning">' + thumbReqMsg + '</div>');
                    errors.push(thumbErrItem);
                    if (!$firstErrorEl) {
                        $firstErrorEl = $thumbBox;
                    }
                }

                if (errors.length > 0) {
                    e.preventDefault();
                    e.stopImmediatePropagation();

                    $('#publish, #save-post').removeClass('disabled button-disabled button-primary-disabled').prop('disabled', false);
                    $('#publishing-action .spinner, #save-action .spinner').removeClass('is-active');

                    showTopNotice(errors);

                    if ($firstErrorEl && $firstErrorEl.length) {
                        $('html, body').animate({
                            scrollTop: Math.max(0, $firstErrorEl.offset().top - 80)
                        }, 250);
                        if ($firstErrorEl.is($titleInput)) {
                            $titleInput.trigger('focus');
                        }
                    }
                    return false;
                }

                return true;
            });
            <?php endif; ?>

            // Sticky nút Xuất bản / Lưu (#publishing-action hoặc nút Cập nhật đơn hàng) trên mọi màn hình wp-admin
            var $pubAction = $('#publishing-action').first();
            if (!$pubAction.length) {
                var $orderSaveBtn = $('#woocommerce-order-actions .save_order').first();
                if ($orderSaveBtn.length) {
                    $orderSaveBtn.wrap('<div id="lx-order-publishing-action"></div>');
                    $pubAction = $('#lx-order-publishing-action');
                }
            }
            var $sideWrap  = $('#side-sortables');
            var $alignRef  = $sideWrap.length ? $sideWrap : $pubAction.closest('.postbox, #submitdiv, form');
            if ($pubAction.length && $alignRef.length) {
                var $spacer = $('<div id="lx-publish-btn-spacer"></div>').insertBefore($pubAction);

                function resetStickyPublish() {
                    $pubAction.removeClass('lx-publish-btn-sticky').css({ top: '', right: '' });
                    $spacer.removeClass('is-active').css({ width: '', height: '' });
                }

                function updateStickyPublish() {
                    if (window.innerWidth <= 850 || !$pubAction.is(':visible')) {
                        resetStickyPublish();
                        return;
                    }

                    var adminBarH = $('#wpadminbar').length ? $('#wpadminbar').outerHeight() : 0;
                    var topOffset = adminBarH + 14;
                    var btnW = $pubAction.outerWidth();
                    var btnH = $pubAction.outerHeight();

                    var refRect   = $alignRef[0].getBoundingClientRect();
                    var rightPos  = Math.max(16, document.documentElement.clientWidth - refRect.right);
                    var anchorEl  = $spacer.hasClass('is-active') ? $spacer[0] : $pubAction[0];
                    var anchorTop = anchorEl.getBoundingClientRect().top;

                    if (anchorTop <= topOffset) {
                        var maxTop = topOffset;
                        var $footer = $('#wpfooter');
                        if ($footer.length) {
                            var footerTop = $footer[0].getBoundingClientRect().top;
                            var limitTop = footerTop - btnH - 24;
                            if (limitTop < maxTop) {
                                maxTop = limitTop;
                            }
                        }

                        if (!$spacer.hasClass('is-active')) {
                            $spacer.css({ width: btnW + 'px', height: btnH + 'px' }).addClass('is-active');
                        }
                        $pubAction.addClass('lx-publish-btn-sticky').css({
                            top: maxTop + 'px',
                            right: rightPos + 'px'
                        });
                    } else {
                        resetStickyPublish();
                    }
                }

                $(window).on('scroll.lxStickyPublish resize.lxStickyPublish', updateStickyPublish);
                $(document).on('wp-collapse-menu.lxStickyPublish', function() {
                    setTimeout(updateStickyPublish, 50);
                });
                updateStickyPublish();
            }
        });
        </script>
        <?php
    }

    /**
     * Kiểm tra post type có bật validate bắt buộc hay không.
     */
    private static function is_validation_enabled_for_type($post_type)
    {
        $configs = self::get_screen_configs();
        return ($post_type && isset($configs[$post_type]) && !empty($configs[$post_type]['validate_req']));
    }

    /**
     * Chốt chặn phía server: không cho xuất bản bài viết/sản phẩm nếu thiếu Tiêu đề/Tên hoặc Ảnh đại diện.
     */
    public static function validate_post_before_save($data, $postarr)
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return $data;
        }
        if (defined('REST_REQUEST') && REST_REQUEST) {
            return $data;
        }
        if (wp_doing_cron()) {
            return $data;
        }
        $pt = isset($data['post_type']) ? $data['post_type'] : '';
        if (!self::is_validation_enabled_for_type($pt)) {
            return $data;
        }
        if (!in_array($data['post_status'], ['publish', 'future', 'private'], true)) {
            return $data;
        }
        if (!is_admin() || !isset($_POST['post_ID'])) {
            return $data;
        }

        $missing_title = (trim((string) $data['post_title']) === '');
        $missing_thumb = false;

        if (post_type_supports($pt, 'thumbnail')) {
            $thumb_id = isset($_POST['_thumbnail_id']) ? (int) $_POST['_thumbnail_id'] : (int) get_post_thumbnail_id((int) ($postarr['ID'] ?? 0));
            if ($thumb_id <= 0) {
                $missing_thumb = true;
            }
        }

        if ($missing_title || $missing_thumb) {
            $data['post_status'] = 'draft';
            set_transient('lx_post_required_err_' . get_current_user_id(), [
                'type'  => $pt,
                'title' => $missing_title,
                'thumb' => $missing_thumb,
            ], 60);
        }

        return $data;
    }

    /**
     * Gắn cờ lỗi vào URL redirect sau khi lưu.
     */
    public static function add_validation_error_query_arg($location, $post_id)
    {
        $pt = get_post_type($post_id);
        if (!self::is_validation_enabled_for_type($pt)) {
            return $location;
        }
        $err = get_transient('lx_post_required_err_' . get_current_user_id());
        if (!empty($err)) {
            $location = add_query_arg('lx_post_req_err', '1', $location);
        }
        return $location;
    }

    /**
     * Đồng bộ text gợi ý tiêu đề ngay từ server để tránh đè 2 lớp chữ với #title-prompt-text.
     */
    public static function filter_enter_title_here($title, $post)
    {
        if (!is_object($post) || empty($post->post_type)) {
            return $title;
        }
        if ($post->post_type === 'product') {
            return 'Nhập tên sản phẩm (bắt buộc)';
        }
        if ($post->post_type === 'post') {
            return 'Nhập tiêu đề bài viết (bắt buộc)';
        }
        return $title;
    }

    /**
     * Hiển thị thông báo lỗi phía trên nếu server chặn xuất bản.
     */
    public static function render_server_validation_notice()
    {
        list($pt, $cfg) = self::get_current_config();
        if (!$cfg || empty($cfg['validate_req']) || empty($_GET['lx_post_req_err'])) {
            return;
        }
        $err = get_transient('lx_post_required_err_' . get_current_user_id());
        delete_transient('lx_post_required_err_' . get_current_user_id());
        if (empty($err)) {
            return;
        }
        $is_product = ($pt === 'product');
        $msgs = [];
        if (!empty($err['title'])) {
            $msgs[] = $is_product ? 'Tên sản phẩm là bắt buộc.' : 'Tiêu đề bài viết là bắt buộc.';
        }
        if (!empty($err['thumb'])) {
            $msgs[] = $is_product ? 'Ảnh sản phẩm là bắt buộc.' : 'Ảnh đại diện (Featured Image) là bắt buộc.';
        }
        if (empty($msgs)) {
            return;
        }
        $label = $is_product ? 'Sản phẩm' : 'Bài viết';
        echo '<div class="notice notice-error is-dismissible"><p><strong>' . esc_html($label) . ' được lưu ở trạng thái Nháp vì thiếu thông tin bắt buộc:</strong> ' . esc_html(implode(' ', $msgs)) . '</p></div>';
    }
}

LX_Post_Editor_Defaults::init();
