<?php
/**
 * LX Kit Pro — Native Admin UI System (Options Pages, Tabs, Meta Boxes & Field Renderer)
 *
 * Hệ thống giao diện quản trị độc lập 100%, không phụ thuộc ACF Pro, Bootstrap hay SCSS.
 * Dùng WordPress Core API (add_menu_page, add_meta_box, wp.media, wp-color-picker, jQuery).
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Kit_UI
{
    private static $options_pages    = [];
    private static $options_subpages = [];
    private static $field_groups     = [];
    private static $extra_fields     = [];
    private static $validation_errors = [];
    private static $initialized      = false;
    private static $fa_modal_printed = false;

    /**
     * Khởi tạo các hook hệ thống.
     */
    public static function init()
    {
        if (self::$initialized) {
            return;
        }
        self::$initialized = true;

        add_action('init', [__CLASS__, 'trigger_kit_init'], 20);
        add_action('admin_menu', [__CLASS__, 'register_admin_menus'], 25);
        add_action('admin_init', [__CLASS__, 'handle_options_save'], 20);
        add_action('add_meta_boxes', [__CLASS__, 'register_meta_boxes'], 20);
        add_action('save_post', [__CLASS__, 'handle_metabox_save'], 20, 2);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_admin_assets'], 20);
        add_filter('admin_body_class', [__CLASS__, 'add_unified_body_class']);
        add_action('admin_footer', [__CLASS__, 'render_standalone_quick_nav']);
        add_action('wp_ajax_lx_kit_search_posts', [__CLASS__, 'ajax_search_posts']);
    }

    /**
     * Kích hoạt hook lx_kit/init để các module đăng ký Options Pages & Field Groups.
     */
    public static function trigger_kit_init()
    {
        do_action('lx_kit/init');
    }

    /**
     * Đăng ký Options Page cấp 1.
     *
     * @param array $args
     */
    public static function add_options_page($args)
    {
        $slug = isset($args['menu_slug']) ? (string) $args['menu_slug'] : '';
        if ($slug === '') {
            return;
        }

        if (!empty($args['parent_slug'])) {
            self::add_options_sub_page($args);
            return;
        }

        self::$options_pages[$slug] = wp_parse_args($args, [
            'page_title' => 'LX Kit Pro',
            'menu_title' => 'LX Kit Pro',
            'menu_slug'  => $slug,
            'capability' => 'edit_theme_options',
            'redirect'   => true,
            'icon_url'   => 'dashicons-admin-customizer',
            'position'   => 60,
        ]);
    }

    /**
     * Đăng ký Options Subpage.
     *
     * @param array $args
     */
    public static function add_options_sub_page($args)
    {
        $slug = isset($args['menu_slug']) ? (string) $args['menu_slug'] : '';
        if ($slug === '') {
            return;
        }

        self::$options_subpages[$slug] = wp_parse_args($args, [
            'page_title'  => $slug,
            'menu_title'  => $slug,
            'parent_slug' => 'theme-settings',
            'menu_slug'   => $slug,
            'capability'  => 'edit_theme_options',
            'position'    => null,
        ]);
    }

    /**
     * Đăng ký Field Group (hỗ trợ cả options_page và post_type).
     *
     * @param array $group
     */
    public static function add_field_group($group)
    {
        if (!is_array($group) || empty($group['key'])) {
            return;
        }
        $key = (string) $group['key'];
        if (isset($group['fields']) && is_array($group['fields'])) {
            LX_Kit_Storage::register_fields($group['fields']);
        }
        self::$field_groups[$key] = $group;
    }

    /**
     * Thêm 1 field động vào group đã đăng ký.
     *
     * @param string $group_key
     * @param array  $field
     */
    public static function add_field_to_group($group_key, $field)
    {
        if (!is_array($field) || empty($field['key'])) {
            return;
        }
        LX_Kit_Storage::register_fields([$field]);
        if (isset(self::$field_groups[$group_key])) {
            self::$field_groups[$group_key]['fields'][] = $field;
        } else {
            self::$extra_fields[$group_key][] = $field;
        }
    }

    /**
     * Ghi nhận lỗi validation trước khi lưu.
     *
     * @param string $input_key
     * @param string $message
     */
    public static function add_validation_error($input_key, $message)
    {
        self::$validation_errors[(string) $input_key] = (string) $message;
    }

    /**
     * Lấy danh sách Field Groups khớp với Location (options_page hoặc post_type).
     *
     * @param string $param 'options_page' | 'post_type'
     * @param string $value
     * @return array
     */
    public static function get_groups_for($param, $value)
    {
        $matched = [];
        foreach (self::$field_groups as $key => $group) {
            if (isset($group['active']) && !$group['active']) {
                continue;
            }
            $locations = isset($group['location']) && is_array($group['location']) ? $group['location'] : [];
            $is_match  = false;
            foreach ($locations as $or_group) {
                if (!is_array($or_group)) {
                    continue;
                }
                $all_ok = true;
                foreach ($or_group as $rule) {
                    $r_param = $rule['param'] ?? '';
                    $r_op    = $rule['operator'] ?? '==';
                    $r_val   = $rule['value'] ?? '';
                    if ($r_param !== $param) {
                        $all_ok = false;
                        break;
                    }
                    $eq = ((string) $r_val === (string) $value);
                    if (($r_op === '==' && !$eq) || ($r_op === '!=' && $eq)) {
                        $all_ok = false;
                        break;
                    }
                }
                if ($all_ok && !empty($or_group)) {
                    $is_match = true;
                    break;
                }
            }
            if ($is_match) {
                if (!empty(self::$extra_fields[$key])) {
                    $group['fields'] = array_merge($group['fields'] ?? [], self::$extra_fields[$key]);
                }
                $matched[] = $group;
            }
        }

        usort($matched, function ($a, $b) {
            return ((int) ($a['menu_order'] ?? 0)) <=> ((int) ($b['menu_order'] ?? 0));
        });

        return $matched;
    }

    /**
     * Đăng ký Menu & Submenu vào WP Admin.
     */
    public static function register_admin_menus()
    {
        foreach (self::$options_pages as $slug => $page) {
            $first_sub = '';
            foreach (self::$options_subpages as $sub_slug => $sub) {
                if (($sub['parent_slug'] ?? '') === $slug) {
                    $first_sub = $sub_slug;
                    break;
                }
            }

            $callback = function () use ($slug, $first_sub, $page) {
                $target_slug = (!empty($page['redirect']) && $first_sub !== '') ? $first_sub : $slug;
                self::render_options_page($target_slug);
            };

            add_menu_page(
                $page['page_title'],
                $page['menu_title'],
                $page['capability'],
                $slug,
                $callback,
                $page['icon_url'],
                $page['position']
            );
        }

        $removed_dup_parents = [];
        foreach (self::$options_subpages as $sub_slug => $sub) {
            $parent_slug = (string) ($sub['parent_slug'] ?? '');
            $is_same_as_parent = ($sub_slug === $parent_slug && isset(self::$options_pages[$parent_slug]));
            $sub_callback = $is_same_as_parent
                ? ''
                : function () use ($sub_slug) {
                    self::render_options_page($sub_slug);
                };

            add_submenu_page(
                $parent_slug,
                $sub['page_title'],
                $sub['menu_title'],
                $sub['capability'],
                $sub_slug,
                $sub_callback,
                isset($sub['position']) ? $sub['position'] : null
            );

            // Nếu parent có redirect=true, bỏ mục submenu trùng lặp đầu tiên nếu khác tên
            if (isset(self::$options_pages[$parent_slug]) && !empty(self::$options_pages[$parent_slug]['redirect']) && !isset($removed_dup_parents[$parent_slug])) {
                $removed_dup_parents[$parent_slug] = true;
                remove_submenu_page($parent_slug, $parent_slug);
            }
        }
    }

    /**
     * Lấy cấu hình 1 trang Options theo slug.
     */
    private static function get_page_config($slug)
    {
        if (isset(self::$options_subpages[$slug])) {
            return self::$options_subpages[$slug];
        }
        if (isset(self::$options_pages[$slug])) {
            return self::$options_pages[$slug];
        }
        return null;
    }

    /**
     * Xác định request hiện tại có thuộc màn hình Options Page của LX Kit Pro không.
     */
    private static function is_our_options_screen()
    {
        if (!is_admin() || !isset($_GET['page'])) {
            return false;
        }
        $page = sanitize_key((string) $_GET['page']);
        return isset(self::$options_pages[$page]) || isset(self::$options_subpages[$page]);
    }

    /**
     * Trả về danh sách các slug trang con thuộc LX Kit Pro (cả LX_Kit_UI lẫn custom standalone).
     *
     * @return bool
     */
    private static function is_any_lx_kit_admin_page()
    {
        if (!is_admin() || !isset($_GET['page'])) {
            return false;
        }
        $page = sanitize_key((string) $_GET['page']);
        if (self::is_our_options_screen()) {
            return true;
        }
        global $submenu;
        if (!empty($submenu['lx-kit-pro']) && is_array($submenu['lx-kit-pro'])) {
            foreach ($submenu['lx-kit-pro'] as $item) {
                if (isset($item[2]) && sanitize_key((string) $item[2]) === $page) {
                    return true;
                }
            }
        }
        $known = [
            'lx-kit-pro',
            'lx-kit-pro-license',
            'lx-media-cleaner',
            'lx-activity-log',
            'lx-woo-lang-tool',
            'wp-headers-and-footers',
            'lx-cerber',
            'lx-kit-pro-updater',
            'smart-translate',
            'lx-kit-lead-inbox',
            'lx-support-tickets',
            'lx-customers',
            'lx-staff',
            'lx-page-builder',
        ];
        return in_array($page, $known, true);
    }

    /**
     * Gắn body class để áp dụng hệ thống giao diện Nhật đồng nhất cho toàn bộ LX Kit Pro.
     *
     * @param string $classes Body classes.
     * @return string
     */
    public static function add_unified_body_class($classes)
    {
        if (self::is_any_lx_kit_admin_page()) {
            $classes .= ' lx-kit-jp-unified';
            if (!self::is_our_options_screen()) {
                $classes .= ' lx-kit-jp-standalone';
            }
        }
        return $classes;
    }

    /**
     * Nạp CSS & JS cho các màn hình Options Pages và Meta Boxes của LX Kit UI.
     */
    public static function enqueue_admin_assets($hook)
    {
        $is_options_ui = self::is_our_options_screen();
        $is_any_lx     = self::is_any_lx_kit_admin_page();
        $load_ui       = $is_options_ui;

        if (!$load_ui && in_array($hook, ['post.php', 'post-new.php'], true)) {
            $screen = function_exists('get_current_screen') ? get_current_screen() : null;
            if ($screen && !empty($screen->post_type)) {
                $groups = self::get_groups_for('post_type', $screen->post_type);
                if (!empty($groups)) {
                    $load_ui = true;
                }
            }
        }

        // Luôn nạp stylesheet hệ thống UI Nhật cho các trang standalone thuộc LX Kit Pro
        if (!$load_ui && $is_any_lx) {
            $css_path = LX_KIT_PRO_PATH . 'assets/css/lx-kit-admin-ui.css';
            if (file_exists($css_path)) {
                wp_enqueue_style(
                    'lx-kit-admin-ui',
                    LX_KIT_PRO_URL . 'assets/css/lx-kit-admin-ui.css',
                    [],
                    (string) filemtime($css_path)
                );
            }
            return;
        }

        if (!$load_ui) {
            return;
        }

        wp_enqueue_media();
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script('wp-color-picker');
        wp_enqueue_script('jquery-ui-sortable');

        $s2_css_path = LX_KIT_PRO_PATH . 'assets/vendor/select2/select2.css';
        $s2_js_path  = LX_KIT_PRO_PATH . 'assets/vendor/select2/select2.full.min.js';

        if (file_exists($s2_css_path)) {
            wp_enqueue_style(
                'lx-kit-select2',
                LX_KIT_PRO_URL . 'assets/vendor/select2/select2.css',
                [],
                (string) filemtime($s2_css_path)
            );
        } elseif (wp_style_is('selectWoo', 'registered')) {
            wp_enqueue_style('selectWoo');
        } elseif (wp_style_is('select2', 'registered')) {
            wp_enqueue_style('select2');
        }

        $s2_js_handle = '';
        if (wp_script_is('selectWoo', 'registered')) {
            wp_enqueue_script('selectWoo');
            $s2_js_handle = 'selectWoo';
        } elseif (wp_script_is('select2', 'registered')) {
            wp_enqueue_script('select2');
            $s2_js_handle = 'select2';
        } elseif (file_exists($s2_js_path)) {
            wp_enqueue_script(
                'lx-kit-select2',
                LX_KIT_PRO_URL . 'assets/vendor/select2/select2.full.min.js',
                ['jquery'],
                (string) filemtime($s2_js_path),
                true
            );
            $s2_js_handle = 'lx-kit-select2';
        }

        wp_enqueue_style(
            'font-awesome-free',
            'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css',
            [],
            '6.4.2'
        );

        $fp_css_path = LX_KIT_PRO_PATH . 'assets/vendor/flatpickr/flatpickr.min.css';
        $fp_js_path  = LX_KIT_PRO_PATH . 'assets/vendor/flatpickr/flatpickr.min.js';
        $fp_vn_path  = LX_KIT_PRO_PATH . 'assets/vendor/flatpickr/vn.js';
        $fp_js_handle = '';

        if (file_exists($fp_css_path)) {
            wp_enqueue_style(
                'lx-kit-flatpickr',
                LX_KIT_PRO_URL . 'assets/vendor/flatpickr/flatpickr.min.css',
                [],
                (string) filemtime($fp_css_path)
            );
        }
        if (file_exists($fp_js_path)) {
            wp_enqueue_script(
                'lx-kit-flatpickr',
                LX_KIT_PRO_URL . 'assets/vendor/flatpickr/flatpickr.min.js',
                [],
                (string) filemtime($fp_js_path),
                true
            );
            $fp_js_handle = 'lx-kit-flatpickr';
            if (file_exists($fp_vn_path)) {
                wp_enqueue_script(
                    'lx-kit-flatpickr-vn',
                    LX_KIT_PRO_URL . 'assets/vendor/flatpickr/vn.js',
                    ['lx-kit-flatpickr'],
                    (string) filemtime($fp_vn_path),
                    true
                );
                $fp_js_handle = 'lx-kit-flatpickr-vn';
            }
        }

        $css_path = LX_KIT_PRO_PATH . 'assets/css/lx-kit-admin-ui.css';
        if (file_exists($css_path)) {
            $css_deps = ['wp-color-picker'];
            if (wp_style_is('lx-kit-select2', 'enqueued')) {
                $css_deps[] = 'lx-kit-select2';
            }
            if (wp_style_is('lx-kit-flatpickr', 'enqueued')) {
                $css_deps[] = 'lx-kit-flatpickr';
            }
            wp_enqueue_style(
                'lx-kit-admin-ui',
                LX_KIT_PRO_URL . 'assets/css/lx-kit-admin-ui.css',
                $css_deps,
                (string) filemtime($css_path)
            );
        }

        $js_path = LX_KIT_PRO_PATH . 'assets/js/admin/lx-kit-admin-ui.js';
        if (file_exists($js_path)) {
            $deps = ['jquery', 'jquery-ui-sortable', 'wp-color-picker'];
            if ($s2_js_handle !== '') {
                $deps[] = $s2_js_handle;
            }
            if ($fp_js_handle !== '') {
                $deps[] = $fp_js_handle;
            }

            wp_enqueue_script(
                'lx-kit-admin-ui',
                LX_KIT_PRO_URL . 'assets/js/admin/lx-kit-admin-ui.js',
                $deps,
                (string) filemtime($js_path),
                true
            );

            $json_path = LX_KIT_PRO_PATH . 'assets/data/fontawesome-icons.json';
            $ver_json  = file_exists($json_path) ? (string) filemtime($json_path) : '6.4.2';

            wp_localize_script('lx-kit-admin-ui', 'lxKitUiData', [
                'ajaxUrl'      => admin_url('admin-ajax.php'),
                'searchNonce'  => wp_create_nonce('lx_kit_search_posts_nonce'),
                'faJsonUrl'    => LX_KIT_PRO_URL . 'assets/data/fontawesome-icons.json?v=' . $ver_json,
                'i18n'         => [
                    'chooseImage'   => __('Chọn hình ảnh', 'lx-landing'),
                    'chooseGallery' => __('Chọn thư viện ảnh', 'lx-landing'),
                    'chooseFile'    => __('Chọn tệp', 'lx-landing'),
                    'confirmRemove' => __('Bạn có chắc muốn xóa dòng này?', 'lx-landing'),
                    'searchPosts'   => __('Gõ để tìm bài viết / sản phẩm...', 'lx-landing'),
                    'searching'     => __('Đang tìm...', 'lx-landing'),
                    'noResults'     => __('Không tìm thấy kết quả phù hợp.', 'lx-landing'),
                ],
            ]);
        }

        add_action('admin_footer', [__CLASS__, 'render_fa_modal_html'], 99);
    }

    /**
     * In HTML Modal chọn Icon FontAwesome dùng chung (1 lần duy nhất ở footer).
     */
    public static function render_fa_modal_html()
    {
        if (self::$fa_modal_printed) {
            return;
        }
        self::$fa_modal_printed = true;
        ?>
        <div id="lxKitFaModal" class="lx-ui-modal" role="dialog" aria-modal="true" aria-hidden="true">
            <div class="lx-ui-modal-backdrop"></div>
            <div class="lx-ui-modal-dialog">
                <div class="lx-ui-modal-header">
                    <h3>
                        <i class="fa-solid fa-icons"></i>
                        <?php echo __('Chọn Icon FontAwesome 6 Free', 'lx-landing'); ?>
                        <span id="lxKitFaCountBadge" class="lx-ui-badge"></span>
                    </h3>
                    <button type="button" class="lx-ui-modal-close" aria-label="<?php echo htmlspecialchars(__('Đóng', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>">&times;</button>
                </div>
                <div class="lx-ui-modal-toolbar">
                    <input type="search" id="lxKitFaSearchInput" placeholder="<?php echo htmlspecialchars(__('Tìm theo tên hoặc từ khóa tiếng Anh (vd: phone, star, check, cart, rocket...)', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>" autocomplete="off" />
                    <div class="lx-ui-fa-filters">
                        <button type="button" class="lx-ui-fa-tab is-active" data-style="all"><?php echo __('Tất cả', 'lx-landing'); ?></button>
                        <button type="button" class="lx-ui-fa-tab" data-style="solid">Solid</button>
                        <button type="button" class="lx-ui-fa-tab" data-style="regular">Regular</button>
                        <button type="button" class="lx-ui-fa-tab" data-style="brands">Brands</button>
                    </div>
                </div>
                <div class="lx-ui-modal-body">
                    <div id="lxKitFaGrid" class="lx-ui-fa-grid"></div>
                    <div id="lxKitFaEmpty" class="lx-ui-fa-empty" style="display:none;">
                        <?php echo __('Không tìm thấy icon phù hợp.', 'lx-landing'); ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render màn hình Options Page chuẩn LX Kit Pro.
     *
     * @param string $page_slug
     */
    public static function render_options_page($page_slug)
    {
        $cfg = self::get_page_config($page_slug);
        if (!$cfg) {
            return;
        }

        $cap = !empty($cfg['capability']) ? (string) $cfg['capability'] : 'edit_theme_options';
        if (!current_user_can($cap)) {
            wp_die(__('Bạn không có quyền truy cập trang cấu hình này.', 'lx-landing'));
        }

        $groups = self::get_groups_for('options_page', $page_slug);
        $saved  = isset($_GET['lx_saved']) && $_GET['lx_saved'] === '1';

        $err_transient_key = 'lx_kit_val_errors_' . get_current_user_id();
        $errors            = get_transient($err_transient_key);
        if (is_array($errors) && !empty($errors)) {
            delete_transient($err_transient_key);
        } else {
            $errors = [];
        }
        ?>
        <div class="wrap lx-ui-wrap">
            <?php
            $save_btn_html = '<button type="submit" form="lx-ui-options-form" class="lx-ui-save-btn">'
                . '<span class="dashicons dashicons-saved"></span>'
                . '<span>' . __('Lưu thay đổi', 'lx-landing') . '</span>'
                . '</button>';
            self::render_shell_header((string) $cfg['page_title'], $page_slug, $save_btn_html);
            ?>
            <hr class="wp-header-end" />

            <?php do_action('lx_kit/options_page_before_form', $page_slug); ?>

            <form id="lx-ui-options-form" method="post" action="" class="lx-ui-options-form" novalidate>
                <?php wp_nonce_field('lx_kit_save_options_' . $page_slug, 'lx_kit_save_options_nonce'); ?>
                <input type="hidden" name="lx_kit_page_slug" value="<?php echo htmlspecialchars($page_slug, ENT_QUOTES, 'UTF-8'); ?>" />
                <input type="hidden" name="lx_kit_screen" value="options" />

                <?php if ($saved) : ?>
                    <div class="lx-ui-alert lx-ui-alert--success">
                        <span class="dashicons dashicons-yes-alt"></span>
                        <span><?php echo __('Đã lưu cấu hình thành công.', 'lx-landing'); ?></span>
                    </div>
                <?php endif; ?>

                <?php if (!empty($errors)) : ?>
                    <div class="lx-ui-alert lx-ui-alert--error">
                        <span class="dashicons dashicons-warning"></span>
                        <div>
                            <?php foreach ($errors as $err_msg) : ?>
                                <div><?php echo htmlspecialchars((string) $err_msg, ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php
                if (empty($groups)) {
                    echo '<div class="lx-ui-card"><div class="lx-ui-card-body"><p>' . __('Chưa có cấu hình nào cho trang này.', 'lx-landing') . '</p></div></div>';
                } else {
                    foreach ($groups as $group) {
                        self::render_field_group_card($group, 'options');
                    }
                }
                ?>

                <div class="lx-ui-bottom-bar">
                    <span class="lx-ui-bottom-hint">
                        <span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
                        <?php echo __('Vui lòng kiểm tra kỹ thông số trước khi lưu — thay đổi sẽ áp dụng ngay trên hệ thống.', 'lx-landing'); ?>
                    </span>
                    <button type="submit" class="lx-ui-save-btn">
                        <span class="dashicons dashicons-saved"></span>
                        <span><?php echo __('Lưu thay đổi', 'lx-landing'); ?></span>
                    </button>
                </div>
            </form>
        </div>
        <?php
    }

    /**
     * Render thanh điều hướng nhanh phân nhóm kiểu Nhật (dùng chung cho toàn bộ LX Kit Pro).
     *
     * @param string $active_slug Slug trang hiện tại.
     */
    public static function render_quick_nav_bar($active_slug = '')
    {
        global $submenu, $menu;
        if (empty($submenu['lx-kit-pro']) || !is_array($submenu['lx-kit-pro'])) {
            return;
        }

        $available = [];
        foreach ($submenu['lx-kit-pro'] as $item) {
            if (!isset($item[2])) {
                continue;
            }
            $slug = (string) $item[2];
            $available[$slug] = wp_strip_all_tags((string) ($item[0] ?? $slug));
        }

        // Bổ sung các trang top-level độc lập thuộc hệ sinh thái LX Kit Pro (nếu đang bật)
        $top_level_extras = [
            'lx-kit-lead-inbox'  => 'Hộp thư Lead',
            'lx-support-tickets' => 'Hỗ trợ Ticket',
            'lx-customers'       => 'Khách hàng',
            'lx-staff'           => 'Nhân viên',
        ];
        if (is_array($menu)) {
            foreach ($menu as $m_item) {
                if (isset($m_item[2]) && isset($top_level_extras[(string) $m_item[2]])) {
                    $m_slug = (string) $m_item[2];
                    $available[$m_slug] = $top_level_extras[$m_slug];
                }
            }
        }

        if (empty($available)) {
            return;
        }

        $short_labels = [
            'lx-kit-pro'                 => 'Cài đặt chung',
            'lx-kit-pro-license'         => 'Bản quyền',
            'lx-media-cleaner'           => 'Tối ưu Media',
            'lx-activity-log'            => 'Nhật ký',
            'lx-kit-pro-updater'         => 'Cập nhật',
            'lx-kit-woo-checkout-fields' => 'Trường TT',
            'lx-kit-woo-flash-sale'      => 'Flash Sale',
            'lx-kit-woo-telegram'        => 'Telegram',
            'lx-kit-woo-global-services' => 'Add-on',
            'lx-kit-woo-ai-cart'         => 'Giỏ hàng AI',
            'lx-kit-woo-extended'        => 'Woo Mở rộng',
            'lx-kit-woo-shipping'        => 'Vận chuyển',
            'lx-kit-woo-grab-express'    => 'Vận chuyển',
            'lx-woo-lang-tool'           => 'Ngôn ngữ Woo',
            'lx-kit-chatbot'             => 'Chatbot AI',
            'lx-kit-floating-contacts'   => 'Liên hệ nổi',
            'lx-kit-cookie-consent'      => 'Cookie',
            'lx-kit-woo-google-login'    => 'Google Login',
            'lx-kit-zalo-login'          => 'Zalo Login',
            'lx-page-builder'            => 'Page Builder',
            'smart-translate'            => 'Translate',
            'wp-headers-and-footers'     => 'Header/Footer',
            'lx-cerber'                  => 'LX Cerber',
            'lx-kit-lead-inbox'          => 'Hộp thư Lead',
            'lx-support-tickets'         => 'Hỗ trợ Ticket',
            'lx-customers'               => 'Khách hàng',
            'lx-staff'                   => 'Nhân viên',
        ];

        $groups_def = [
            'system'   => ['label' => 'Hệ thống', 'slugs' => ['lx-kit-pro', 'lx-kit-pro-license', 'lx-media-cleaner', 'lx-activity-log', 'lx-kit-pro-updater']],
            'woo'      => ['label' => 'WooCommerce', 'slugs' => ['lx-kit-woo-checkout-fields', 'lx-kit-woo-flash-sale', 'lx-kit-woo-telegram', 'lx-kit-woo-global-services', 'lx-kit-woo-ai-cart', 'lx-kit-woo-extended', 'lx-kit-woo-shipping', 'lx-kit-woo-grab-express', 'lx-woo-lang-tool', 'lx-support-tickets', 'lx-customers', 'lx-staff']],
            'growth'   => ['label' => 'Chuyển đổi & AI', 'slugs' => ['lx-page-builder', 'lx-kit-chatbot', 'lx-kit-floating-contacts', 'lx-kit-cookie-consent', 'lx-kit-woo-google-login', 'lx-kit-zalo-login', 'smart-translate', 'lx-kit-lead-inbox']],
            'security' => ['label' => 'Bảo mật & Code', 'slugs' => ['wp-headers-and-footers', 'lx-cerber']],
        ];

        $used = [];
        $rendered_groups = [];
        foreach ($groups_def as $g_key => $g_info) {
            $links = [];
            foreach ($g_info['slugs'] as $slug) {
                if (isset($available[$slug])) {
                    $used[$slug] = true;
                    $links[] = [
                        'slug'  => $slug,
                        'label' => isset($short_labels[$slug]) ? $short_labels[$slug] : $available[$slug],
                    ];
                }
            }
            if (!empty($links)) {
                $rendered_groups[$g_key] = [
                    'label' => $g_info['label'],
                    'links' => $links,
                ];
            }
        }

        // Thêm các module khác (nếu có plugin/addon mở rộng sau này)
        $extra = [];
        foreach ($available as $slug => $lbl) {
            if (!isset($used[$slug])) {
                $extra[] = ['slug' => $slug, 'label' => isset($short_labels[$slug]) ? $short_labels[$slug] : $lbl];
            }
        }
        if (!empty($extra)) {
            $rendered_groups['other'] = ['label' => 'Khác', 'links' => $extra];
        }
        $search_items = [];
        $active_group_label = '';
        $active_page_label  = '';
        foreach ($rendered_groups as $g_key => $grp) {
            foreach ($grp['links'] as $lnk) {
                $is_act = ($lnk['slug'] === $active_slug);
                if ($is_act) {
                    $active_group_label = $grp['label'];
                    $active_page_label  = $lnk['label'];
                }
                $search_items[] = [
                    'slug'   => $lnk['slug'],
                    'label'  => $lnk['label'],
                    'group'  => $grp['label'],
                    'gkey'   => $g_key,
                    'url'    => admin_url('admin.php?page=' . $lnk['slug']),
                    'active' => $is_act,
                ];
            }
        }
        ?>
        <nav class="lx-ui-quicknav" aria-label="<?php echo htmlspecialchars(__('Điều hướng nhanh LX Kit Pro', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>" data-lx-qn>
            <div class="lx-ui-qn-groups">
                <?php foreach ($rendered_groups as $g_key => $grp) :
                    $has_active = false;
                    foreach ($grp['links'] as $chk) {
                        if ($chk['slug'] === $active_slug) {
                            $has_active = true;
                            break;
                        }
                    }
                    $count = count($grp['links']);
                ?>
                    <div class="lx-ui-qn-dd is-<?php echo htmlspecialchars($g_key, ENT_QUOTES, 'UTF-8'); ?><?php echo $has_active ? ' is-current-group' : ''; ?>" data-lx-qn-dd>
                        <button type="button" class="lx-ui-qn-trigger" aria-expanded="false" aria-haspopup="menu">
                            <span class="lx-ui-qn-dot" aria-hidden="true"></span>
                            <span class="lx-ui-qn-trigger-label"><?php echo htmlspecialchars($grp['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="lx-ui-qn-count"><?php echo (int) $count; ?></span>
                            <span class="dashicons dashicons-arrow-down-alt2 lx-ui-qn-caret" aria-hidden="true"></span>
                        </button>
                        <div class="lx-ui-qn-menu" role="menu" hidden>
                            <div class="lx-ui-qn-menu-head">
                                <span><?php echo htmlspecialchars($grp['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <span><?php echo (int) $count; ?> <?php echo htmlspecialchars(__('chức năng', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="lx-ui-qn-menu-list">
                                <?php foreach ($grp['links'] as $lnk) :
                                    $is_act = ($lnk['slug'] === $active_slug);
                                    $href   = admin_url('admin.php?page=' . $lnk['slug']);
                                ?>
                                    <a href="<?php echo htmlspecialchars($href, ENT_QUOTES, 'UTF-8'); ?>" role="menuitem" class="lx-ui-qn-item<?php echo $is_act ? ' is-active' : ''; ?>">
                                        <span><?php echo htmlspecialchars($lnk['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php if ($is_act) : ?>
                                            <span class="lx-ui-qn-here"><?php echo htmlspecialchars(__('Đang mở', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php endif; ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="lx-ui-qn-right">
                <?php if ($active_page_label !== '') : ?>
                    <span class="lx-ui-qn-current" title="<?php echo htmlspecialchars($active_group_label . ' › ' . $active_page_label, ENT_QUOTES, 'UTF-8'); ?>">
                        <span class="lx-ui-qn-current-k"><?php echo htmlspecialchars(__('Đang xem:', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
                        <strong><?php echo htmlspecialchars($active_page_label, ENT_QUOTES, 'UTF-8'); ?></strong>
                    </span>
                <?php endif; ?>
                <div class="lx-ui-qn-search-wrap" data-lx-qn-search-wrap>
                    <span class="dashicons dashicons-search lx-ui-qn-search-icon" aria-hidden="true"></span>
                    <input type="search" class="lx-ui-qn-search" placeholder="<?php echo htmlspecialchars(__('Tìm chức năng...', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?php echo htmlspecialchars(__('Tìm chức năng LX Kit Pro', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>" autocomplete="off" data-lx-qn-search />
                    <div class="lx-ui-qn-results" role="listbox" hidden data-lx-qn-results></div>
                </div>
            </div>
        </nav>
        <script>
        (function () {
            if (window.__lxUiQnBound) return;
            window.__lxUiQnBound = true;
            var items = <?php echo wp_json_encode($search_items); ?>;

            function closeAllMenus(except) {
                var openDds = document.querySelectorAll('.lx-ui-qn-dd.is-open');
                for (var i = 0; i < openDds.length; i++) {
                    if (openDds[i] === except) continue;
                    openDds[i].classList.remove('is-open');
                    var btn = openDds[i].querySelector('.lx-ui-qn-trigger');
                    var menu = openDds[i].querySelector('.lx-ui-qn-menu');
                    if (btn) btn.setAttribute('aria-expanded', 'false');
                    if (menu) menu.setAttribute('hidden', '');
                }
            }

            function closeAllSearch() {
                var boxes = document.querySelectorAll('[data-lx-qn-results]');
                for (var i = 0; i < boxes.length; i++) {
                    boxes[i].setAttribute('hidden', '');
                }
            }

            function esc(str) {
                return String(str || '').replace(/[&<>"']/g, function (c) {
                    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
                });
            }

            function normalize(str) {
                var s = String(str || '').toLowerCase();
                if (s.normalize) s = s.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
                return s.replace(/đ/g, 'd');
            }

            document.addEventListener('click', function (e) {
                var trigger = e.target.closest ? e.target.closest('.lx-ui-qn-trigger') : null;
                if (trigger) {
                    e.preventDefault();
                    e.stopPropagation();
                    var dd = trigger.closest('.lx-ui-qn-dd');
                    var menu = dd ? dd.querySelector('.lx-ui-qn-menu') : null;
                    if (!dd || !menu) return;
                    var willOpen = !dd.classList.contains('is-open');
                    closeAllMenus(dd);
                    closeAllSearch();
                    dd.classList.toggle('is-open', willOpen);
                    trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                    if (willOpen) menu.removeAttribute('hidden');
                    else menu.setAttribute('hidden', '');
                    return;
                }
                if (!e.target.closest || !e.target.closest('.lx-ui-qn-dd')) {
                    closeAllMenus(null);
                }
                if (!e.target.closest || !e.target.closest('[data-lx-qn-search-wrap]')) {
                    closeAllSearch();
                }
            });

            document.addEventListener('input', function (e) {
                if (!e.target || !e.target.hasAttribute || !e.target.hasAttribute('data-lx-qn-search')) return;
                var wrap = e.target.closest('[data-lx-qn-search-wrap]');
                var box = wrap ? wrap.querySelector('[data-lx-qn-results]') : null;
                if (!box) return;
                closeAllMenus(null);
                var q = normalize(e.target.value.trim());
                var matched = items.filter(function (it) {
                    if (!q) return true;
                    return normalize(it.label).indexOf(q) !== -1 || normalize(it.group).indexOf(q) !== -1 || normalize(it.slug).indexOf(q) !== -1;
                }).slice(0, 12);

                if (!matched.length) {
                    box.innerHTML = '<div class="lx-ui-qn-empty">Không tìm thấy chức năng phù hợp.</div>';
                } else {
                    var html = '';
                    for (var i = 0; i < matched.length; i++) {
                        var it = matched[i];
                        html += '<a href="' + esc(it.url) + '" role="option" class="lx-ui-qn-res-item' + (it.active ? ' is-active' : '') + '">'
                            + '<span class="lx-ui-qn-res-name">' + esc(it.label) + '</span>'
                            + '<span class="lx-ui-qn-res-grp is-' + esc(it.gkey) + '">' + esc(it.group) + '</span>'
                            + '</a>';
                    }
                    box.innerHTML = html;
                }
                box.removeAttribute('hidden');
            });

            document.addEventListener('focusin', function (e) {
                if (e.target && e.target.hasAttribute && e.target.hasAttribute('data-lx-qn-search')) {
                    e.target.dispatchEvent(new Event('input', { bubbles: true }));
                }
            });

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {
                    closeAllMenus(null);
                    closeAllSearch();
                }
            });
        })();
        </script>
        <?php
    }

    /**
     * Render khung header hợp nhất chuẩn LX Kit Pro (Topbar navy + Quick-Jump 4 nhóm).
     * Quy tắc chung: MỌI trang con thuộc LX Kit Pro đều dùng duy nhất header này.
     *
     * @param string $title        Tiêu đề trang.
     * @param string $active_slug  Slug trang hiện tại.
     * @param string $actions_html HTML nút thao tác bên phải (tùy chọn).
     */
    public static function render_shell_header($title, $active_slug = '', $actions_html = '')
    {
        ?>
        <div class="lx-ui-shell-head">
            <div class="lx-ui-topbar">
                <div class="lx-ui-topbar-info">
                    <span class="lx-ui-brand-pill">LX Kit Pro</span>
                    <h1 class="lx-ui-page-title"><?php echo htmlspecialchars((string) $title, ENT_QUOTES, 'UTF-8'); ?></h1>
                </div>
                <div class="lx-ui-topbar-actions">
                    <?php echo $actions_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
            </div>
            <?php self::render_quick_nav_bar($active_slug); ?>
        </div>
        <?php
    }

    /**
     * Lấy tiêu đề hiển thị chuẩn cho trang standalone dựa trên submenu LX Kit Pro.
     *
     * @param string $page_slug Slug trang hiện tại.
     * @return string
     */
    private static function resolve_standalone_page_title($page_slug)
    {
        global $submenu;
        if (!empty($submenu['lx-kit-pro']) && is_array($submenu['lx-kit-pro'])) {
            foreach ($submenu['lx-kit-pro'] as $item) {
                if (isset($item[2]) && sanitize_key((string) $item[2]) === $page_slug) {
                    $label = trim(wp_strip_all_tags((string) ($item[0] ?? '')));
                    if ($label !== '') {
                        return $label;
                    }
                }
            }
        }
        $wp_title = trim(wp_strip_all_tags((string) get_admin_page_title()));
        return $wp_title !== '' ? $wp_title : 'LX Kit Pro';
    }

    /**
     * Chèn khung header hợp nhất (Topbar navy + Quick-Jump) lên đầu MỌI trang standalone LX Kit Pro.
     */
    public static function render_standalone_quick_nav()
    {
        if (!self::is_any_lx_kit_admin_page() || self::is_our_options_screen()) {
            return;
        }
        $active_slug = isset($_GET['page']) ? sanitize_key((string) $_GET['page']) : '';
        $page_title  = self::resolve_standalone_page_title($active_slug);

        echo '<div id="lx-ui-standalone-nav-holder" style="display:none;">';
        self::render_shell_header($page_title, $active_slug, '');
        echo '</div>';
        ?>
        <script>
        (function() {
            var holder = document.getElementById('lx-ui-standalone-nav-holder');
            var shell = holder ? holder.querySelector('.lx-ui-shell-head') : null;
            var bodyContent = document.getElementById('wpbody-content');
            var wrap = bodyContent ? bodyContent.querySelector(':scope > .wrap, :scope > div[class*="-wrap"]') : null;
            var target = wrap || bodyContent;

            if (wrap && wrap.querySelector(':scope > .lx-ui-shell-head')) {
                if (holder && holder.parentNode) {
                    holder.parentNode.removeChild(holder);
                }
                return;
            }

            if (shell && target) {
                // Nếu trang có sẵn H1 gốc của WP và nút .page-title-action thì chuyển nút lên topbar rồi ẩn H1 cũ (tránh lặp 2 tiêu đề)
                if (wrap) {
                    var actionsSlot = shell.querySelector('.lx-ui-topbar-actions');
                    var titleEl = shell.querySelector('.lx-ui-page-title');

                    // Support Tickets custom header (.lx-adm-tk-head)
                    var tkHead = wrap.querySelector(':scope > .lx-adm-tk-head');
                    if (tkHead) {
                        var tkActions = tkHead.querySelector('.lx-adm-tk-head-actions');
                        if (tkActions && actionsSlot) {
                            actionsSlot.appendChild(tkActions);
                        }
                        var tkH1 = tkHead.querySelector('h1');
                        if (tkH1 && titleEl) {
                            var tkTxt = (tkH1.textContent || '').replace(/\s+/g, ' ').trim();
                            if (tkTxt) { titleEl.textContent = tkTxt; }
                        }
                        tkHead.style.display = 'none';
                    }

                    var origActions = wrap.querySelectorAll(':scope > a.page-title-action, :scope > button.page-title-action');
                    if (origActions.length && actionsSlot) {
                        origActions.forEach(function(btn) {
                            actionsSlot.appendChild(btn);
                        });
                    }
                    var origH1 = wrap.querySelector(':scope > h1, :scope > h1.wp-heading-inline');
                    if (origH1) {
                        // Lead Inbox detail/submissions back link inside H1 -> preserve inside topbar actions
                        var backLink = origH1.querySelector('a');
                        if (backLink && actionsSlot && backLink.getAttribute('href')) {
                            var backBtn = backLink.cloneNode(true);
                            backBtn.className = 'lx-ui-back-btn';
                            var rawBackTxt = (backBtn.textContent || '').replace(/\s+/g, ' ').trim();
                            backBtn.textContent = rawBackTxt === '←' ? '← Danh sách Form' : rawBackTxt;
                            actionsSlot.insertBefore(backBtn, actionsSlot.firstChild);
                            backLink.remove();
                        }
                        var h1Text = (origH1.textContent || '')
                            .replace(/[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}\u{FE0F}]/gu, '')
                            .replace(/\s+/g, ' ')
                            .trim();
                        if (h1Text && titleEl && h1Text.length <= 60) {
                            titleEl.textContent = h1Text;
                        }
                        origH1.classList.add('lx-ui-hidden-orig-h1');
                    }
                }
                target.insertBefore(shell, target.firstChild);
            }

            if (holder && holder.parentNode) {
                holder.parentNode.removeChild(holder);
            }
        })();
        </script>
        <?php
    }

    /**
     * Render 1 Field Group (hỗ trợ tự động chia Tab nếu trong fields có type => 'tab').
     *
     * @param array      $group
     * @param string|int $post_id
     * @param bool       $is_metabox
     */
    public static function render_field_group_card($group, $post_id, $is_metabox = false)
    {
        $fields = isset($group['fields']) && is_array($group['fields']) ? $group['fields'] : [];
        if (empty($fields)) {
            return;
        }

        // Tách thành các Tab nếu phát hiện field type => 'tab'
        $tabs       = [];
        $current_tab = ['label' => '', 'fields' => []];
        $has_tabs   = false;

        foreach ($fields as $f) {
            if (($f['type'] ?? '') === 'tab') {
                $has_tabs = true;
                if (!empty($current_tab['fields']) || $current_tab['label'] !== '') {
                    $tabs[] = $current_tab;
                }
                $current_tab = [
                    'label'  => (string) ($f['label'] ?? __('Chung', 'lx-landing')),
                    'fields' => [],
                ];
            } else {
                $current_tab['fields'][] = $f;
            }
        }
        if (!empty($current_tab['fields']) || $current_tab['label'] !== '') {
            $tabs[] = $current_tab;
        }

        if (!$is_metabox) : ?>
            <div class="lx-ui-card" data-group-key="<?php echo htmlspecialchars((string) ($group['key'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                <?php if (!empty($group['title'])) : ?>
                    <div class="lx-ui-card-header">
                        <h2><?php echo htmlspecialchars((string) $group['title'], ENT_QUOTES, 'UTF-8'); ?></h2>
                    </div>
                <?php endif; ?>
                <div class="lx-ui-card-body">
        <?php endif;

        if ($has_tabs && count($tabs) > 1) : ?>
            <div class="lx-ui-tabs-wrap">
                <div class="lx-ui-tabs-nav" role="tablist">
                    <?php foreach ($tabs as $idx => $tab) : ?>
                        <button type="button"
                                class="lx-ui-tab-btn<?php echo $idx === 0 ? ' is-active' : ''; ?>"
                                data-tab-index="<?php echo (int) $idx; ?>"
                                role="tab">
                            <?php echo htmlspecialchars($tab['label'] !== '' ? $tab['label'] : ('Tab ' . ($idx + 1)), ENT_QUOTES, 'UTF-8'); ?>
                        </button>
                    <?php endforeach; ?>
                </div>
                <div class="lx-ui-tabs-panels">
                    <?php foreach ($tabs as $idx => $tab) : ?>
                        <div class="lx-ui-tab-panel<?php echo $idx === 0 ? ' is-active' : ''; ?>" data-tab-index="<?php echo (int) $idx; ?>">
                            <?php self::render_fields_list($tab['fields'], $post_id); ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php else : ?>
            <?php self::render_fields_list($fields, $post_id); ?>
        <?php endif;

        if (!$is_metabox) : ?>
                </div>
            </div>
        <?php endif;
    }

    /**
     * Render danh sách các fields trong 1 khối/tab.
     *
     * @param array      $fields
     * @param string|int $post_id
     */
    private static function render_fields_list($fields, $post_id)
    {
        echo '<div class="lx-ui-fields-list">';
        foreach ($fields as $field) {
            if (!is_array($field) || ($field['type'] ?? '') === 'tab') {
                continue;
            }
            $field = self::prepare_field($field, $post_id);
            self::render_single_field($field, $post_id);
        }
        echo '</div>';
    }

    /**
     * Chuẩn bị field qua các filter load_field & prepare_field, đồng thời nạp giá trị hiện tại.
     *
     * @param array      $field
     * @param string|int $post_id
     * @param mixed      $override_value
     * @param string     $input_name_prefix
     * @return array
     */
    private static function prepare_field($field, $post_id, $override_value = '__lx_fetch__', $input_name_prefix = 'lx_kit_fields')
    {
        $key  = (string) ($field['key'] ?? '');
        $name = (string) ($field['name'] ?? '');
        $type = (string) ($field['type'] ?? 'text');

        if ($override_value === '__lx_fetch__' && $name !== '') {
            $val = LX_Kit_Storage::get_field($name, $post_id, $field);
            if ($val === null && array_key_exists('default_value', $field)) {
                $val = $field['default_value'];
            }
            $field['value'] = $val;
        } elseif ($override_value !== '__lx_fetch__') {
            $field['value'] = $override_value;
        }

        if ($key !== '') {
            $field = apply_filters('lx_kit/load_field/key=' . $key, $field);
        }
        if ($name !== '') {
            $field = apply_filters('lx_kit/load_field/name=' . $name, $field);
        }
        if ($type !== '') {
            $field = apply_filters('lx_kit/load_field/type=' . $type, $field);
        }

        if ($key !== '') {
            $field = apply_filters('lx_kit/prepare_field/key=' . $key, $field);
        }
        if ($name !== '') {
            $field = apply_filters('lx_kit/prepare_field/name=' . $name, $field);
        }

        $field['_input_name'] = $input_name_prefix . '[' . ($key !== '' ? $key : $name) . ']';
        return $field;
    }

    /**
     * Render 1 field row hoàn chỉnh.
     *
     * @param array      $field
     * @param string|int $post_id
     * @param bool       $is_sub
     */
    private static function render_single_field($field, $post_id, $is_sub = false)
    {
        $key          = (string) ($field['key'] ?? '');
        $name         = (string) ($field['name'] ?? '');
        $type         = (string) ($field['type'] ?? 'text');
        $label        = (string) ($field['label'] ?? '');
        $instructions = (string) ($field['instructions'] ?? '');
        $required     = !empty($field['required']);
        $cond         = !empty($field['conditional_logic']) ? wp_json_encode($field['conditional_logic']) : '';

        $full_width_types = ['repeater', 'group', 'wysiwyg', 'message'];
        $is_full          = in_array($type, $full_width_types, true);

        $row_classes = 'lx-ui-field lx-ui-field--' . sanitize_html_class($type);
        if ($is_full) {
            $row_classes .= ' lx-ui-field--full';
        }
        if ($is_sub) {
            $row_classes .= ' lx-ui-field--sub';
        }
        ?>
        <div class="<?php echo htmlspecialchars($row_classes, ENT_QUOTES, 'UTF-8'); ?>"
             data-field-key="<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>"
             data-field-name="<?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?>"
             data-field-type="<?php echo htmlspecialchars($type, ENT_QUOTES, 'UTF-8'); ?>"
             <?php echo $cond !== '' ? 'data-lx-cond="' . htmlspecialchars($cond, ENT_QUOTES, 'UTF-8') . '"' : ''; ?>>

            <?php if ($type !== 'message' && $label !== '') : ?>
                <div class="lx-ui-field-label">
                    <label>
                        <?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?>
                        <?php if ($required) : ?><span class="lx-ui-req">*</span><?php endif; ?>
                    </label>
                    <?php if ($instructions !== '') : ?>
                        <div class="lx-ui-field-desc"><?php echo $instructions; ?></div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="lx-ui-field-input">
                <?php self::render_field_control($field, $post_id); ?>
                <?php if ($type === 'message' && $instructions !== '') : ?>
                    <div class="lx-ui-field-desc"><?php echo $instructions; ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Render control HTML cho từng loại field.
     */
    private static function render_field_control($field, $post_id)
    {
        $type        = (string) ($field['type'] ?? 'text');
        $key         = (string) ($field['key'] ?? '');
        $name        = (string) ($field['name'] ?? '');
        $input_name  = (string) ($field['_input_name'] ?? ('lx_kit_fields[' . $key . ']'));
        $value       = $field['value'] ?? ($field['default_value'] ?? '');
        $placeholder = (string) ($field['placeholder'] ?? '');
        $readonly    = !empty($field['readonly']) ? ' readonly="readonly"' : '';
        $append      = (string) ($field['append'] ?? '');
        $prepend     = (string) ($field['prepend'] ?? '');

        switch ($type) {
            case 'message':
                if (!empty($field['label'])) {
                    echo '<div class="lx-ui-msg-title">' . htmlspecialchars((string) $field['label'], ENT_QUOTES, 'UTF-8') . '</div>';
                }
                echo '<div class="lx-ui-msg-body">' . (string) ($field['message'] ?? '') . '</div>';
                break;

            case 'date_picker':
            case 'date_time_picker':
                $is_dt  = ($type === 'date_time_picker');
                $raw_dt = trim((string) $value);
                $db_dt  = '';
                if ($raw_dt !== '') {
                    $norm = str_replace('T', ' ', $raw_dt);
                    if ($is_dt) {
                        if (preg_match('/^(\d{4}-\d{2}-\d{2})\s+(\d{2}:\d{2})(?::(\d{2}))?/', $norm, $m)) {
                            $db_dt = $m[1] . ' ' . $m[2] . ':' . (isset($m[3]) && $m[3] !== '' ? $m[3] : '00');
                        } elseif (preg_match('/^(\d{4}-\d{2}-\d{2})$/', $norm, $m)) {
                            $db_dt = $m[1] . ' 00:00:00';
                        } else {
                            $db_dt = $raw_dt;
                        }
                    } else {
                        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $norm, $m)) {
                            $db_dt = $m[1];
                        } else {
                            $db_dt = $raw_dt;
                        }
                    }
                }
                $fp_mode = $is_dt ? 'datetime' : 'date';
                $fp_ph   = $placeholder !== '' ? $placeholder : ($is_dt ? 'dd/mm/yyyy HH:MM:SS' : 'dd/mm/yyyy');
                echo '<div class="lx-ui-datetime-wrap">';
                echo '<div class="lx-ui-datetime-field">';
                echo '<span class="lx-ui-datetime-icon dashicons dashicons-calendar-alt" aria-hidden="true"></span>';
                echo '<input type="text" class="lx-ui-input lx-ui-flatpickr" data-fp-mode="' . $fp_mode . '" name="' . htmlspecialchars($input_name, ENT_QUOTES, 'UTF-8') . '" value="' . htmlspecialchars($db_dt, ENT_QUOTES, 'UTF-8') . '" placeholder="' . htmlspecialchars($fp_ph, ENT_QUOTES, 'UTF-8') . '" autocomplete="off"' . $readonly . ' />';
                echo '</div>';
                echo '<button type="button" class="button lx-ui-datetime-clear"' . ($db_dt !== '' ? '' : ' style="display:none;"') . '>' . __('Xóa', 'lx-landing') . '</button>';
                echo '</div>';
                break;

            case 'text':
            case 'email':
            case 'url':
            case 'password':
            case 'number':
                $html_type = 'text';
                if ($type === 'email') {
                    $html_type = 'email';
                } elseif ($type === 'url') {
                    $html_type = 'url';
                } elseif ($type === 'password') {
                    $html_type = 'password';
                } elseif ($type === 'number') {
                    $html_type = 'number';
                }
                $extra_attrs = '';
                if ($type === 'number') {
                    if (isset($field['min'])) {
                        $extra_attrs .= ' min="' . htmlspecialchars((string) $field['min'], ENT_QUOTES, 'UTF-8') . '"';
                    }
                    if (isset($field['max'])) {
                        $extra_attrs .= ' max="' . htmlspecialchars((string) $field['max'], ENT_QUOTES, 'UTF-8') . '"';
                    }
                    if (isset($field['step'])) {
                        $extra_attrs .= ' step="' . htmlspecialchars((string) $field['step'], ENT_QUOTES, 'UTF-8') . '"';
                    }
                }
                echo '<div class="lx-ui-input-group">';
                if ($prepend !== '') {
                    echo '<span class="lx-ui-input-addon">' . htmlspecialchars($prepend, ENT_QUOTES, 'UTF-8') . '</span>';
                }
                echo '<input type="' . $html_type . '" class="lx-ui-input" name="' . htmlspecialchars($input_name, ENT_QUOTES, 'UTF-8') . '" value="' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '" placeholder="' . htmlspecialchars($placeholder, ENT_QUOTES, 'UTF-8') . '"' . $readonly . $extra_attrs . ' />';
                if ($append !== '') {
                    echo '<span class="lx-ui-input-addon">' . htmlspecialchars($append, ENT_QUOTES, 'UTF-8') . '</span>';
                }
                echo '</div>';
                break;

            case 'textarea':
                $rows = isset($field['rows']) ? max(2, (int) $field['rows']) : 4;
                echo '<textarea class="lx-ui-textarea" rows="' . $rows . '" name="' . htmlspecialchars($input_name, ENT_QUOTES, 'UTF-8') . '" placeholder="' . htmlspecialchars($placeholder, ENT_QUOTES, 'UTF-8') . '"' . $readonly . '>' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '</textarea>';
                break;

            case 'wysiwyg':
            case 'editor':
            case 'editor_content':
                $editor_id = preg_replace('/[^a-zA-Z0-9_]/', '_', $input_name);
                if (strpos($input_name, '[') !== false && substr_count($input_name, '[') > 1) {
                    $rows = 5;
                    echo '<textarea class="lx-ui-textarea" rows="' . $rows . '" name="' . htmlspecialchars($input_name, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '</textarea>';
                } else {
                    wp_editor((string) $value, $editor_id, [
                        'textarea_name' => $input_name,
                        'textarea_rows' => 7,
                        'media_buttons' => true,
                    ]);
                }
                break;

            case 'true_false':
                $checked = (!empty($value) && $value !== '0' && $value !== 'false');
                $on_txt  = !empty($field['ui_on_text']) ? (string) $field['ui_on_text'] : __('Bật', 'lx-landing');
                $off_txt = !empty($field['ui_off_text']) ? (string) $field['ui_off_text'] : __('Tắt', 'lx-landing');
                $msg     = !empty($field['message']) ? (string) $field['message'] : '';
                ?>
                <div class="lx-ui-switch-row">
                    <label class="lx-ui-switch">
                        <input type="hidden" name="<?php echo htmlspecialchars($input_name, ENT_QUOTES, 'UTF-8'); ?>" value="0" />
                        <input type="checkbox"
                               class="lx-ui-switch-input"
                               name="<?php echo htmlspecialchars($input_name, ENT_QUOTES, 'UTF-8'); ?>"
                               value="1"<?php echo $checked ? ' checked="checked"' : ''; ?> />
                        <span class="lx-ui-switch-slider"></span>
                        <span class="lx-ui-switch-text" data-on="<?php echo htmlspecialchars($on_txt, ENT_QUOTES, 'UTF-8'); ?>" data-off="<?php echo htmlspecialchars($off_txt, ENT_QUOTES, 'UTF-8'); ?>">
                            <?php echo htmlspecialchars($checked ? $on_txt : $off_txt, ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    </label>
                    <?php if ($msg !== '') : ?>
                        <span class="lx-ui-switch-msg"><?php echo $msg; ?></span>
                    <?php endif; ?>
                </div>
                <?php
                break;

            case 'select':
                $choices  = isset($field['choices']) && is_array($field['choices']) ? $field['choices'] : [];
                $multiple = !empty($field['multiple']);
                $is_ui    = !empty($field['ui']) || $multiple || count($choices) > 12;
                $sel_vals = $multiple ? (is_array($value) ? array_map('strval', $value) : []) : [(string) $value];
                $sel_name = $multiple ? ($input_name . '[]') : $input_name;
                $cls         = 'lx-ui-select' . ($is_ui ? ' lx-ui-select2' : '');
                $placeholder = !empty($field['placeholder']) ? (string) $field['placeholder'] : '';
                $allow_clear = (!$multiple && !empty($field['allow_null'])) ? '1' : '0';

                if ($multiple) {
                    echo '<input type="hidden" name="' . htmlspecialchars($input_name, ENT_QUOTES, 'UTF-8') . '" value="" />';
                }
                echo '<select class="' . $cls . '" name="' . htmlspecialchars($sel_name, ENT_QUOTES, 'UTF-8') . '" data-placeholder="' . htmlspecialchars($placeholder, ENT_QUOTES, 'UTF-8') . '" data-allow-clear="' . $allow_clear . '"' . ($multiple ? ' multiple="multiple"' : '') . '>';
                if (!empty($field['allow_null']) && !$multiple) {
                    $null_lbl = !empty($field['placeholder']) ? (string) $field['placeholder'] : __('-- Chọn --', 'lx-landing');
                    echo '<option value="">' . htmlspecialchars($null_lbl, ENT_QUOTES, 'UTF-8') . '</option>';
                }
                foreach ($choices as $c_val => $c_lbl) {
                    $is_sel = in_array((string) $c_val, $sel_vals, true);
                    echo '<option value="' . htmlspecialchars((string) $c_val, ENT_QUOTES, 'UTF-8') . '"' . ($is_sel ? ' selected="selected"' : '') . '>' . htmlspecialchars((string) $c_lbl, ENT_QUOTES, 'UTF-8') . '</option>';
                }
                echo '</select>';
                break;

            case 'checkbox':
                $choices = isset($field['choices']) && is_array($field['choices']) ? $field['choices'] : [];
                $vals    = is_array($value) ? array_map('strval', $value) : [];
                echo '<input type="hidden" name="' . htmlspecialchars($input_name, ENT_QUOTES, 'UTF-8') . '" value="" />';
                echo '<div class="lx-ui-checkbox-list">';
                foreach ($choices as $c_val => $c_lbl) {
                    $is_chk = in_array((string) $c_val, $vals, true);
                    echo '<label class="lx-ui-checkbox-item">';
                    echo '<input type="checkbox" name="' . htmlspecialchars($input_name, ENT_QUOTES, 'UTF-8') . '[]" value="' . htmlspecialchars((string) $c_val, ENT_QUOTES, 'UTF-8') . '"' . ($is_chk ? ' checked="checked"' : '') . ' /> ';
                    echo '<span>' . htmlspecialchars((string) $c_lbl, ENT_QUOTES, 'UTF-8') . '</span>';
                    echo '</label>';
                }
                echo '</div>';
                break;

            case 'color_picker':
                $def_color = (string) ($field['default_value'] ?? '#1d3f78');
                echo '<input type="text" class="lx-ui-color-picker" name="' . htmlspecialchars($input_name, ENT_QUOTES, 'UTF-8') . '" value="' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '" data-default-color="' . htmlspecialchars($def_color, ENT_QUOTES, 'UTF-8') . '" />';
                break;

            case 'image':
                $att_id = 0;
                $url    = '';
                if (is_array($value) && !empty($value['ID'])) {
                    $att_id = (int) $value['ID'];
                    $url    = (string) ($value['url'] ?? wp_get_attachment_image_url($att_id, 'medium'));
                } elseif (is_numeric($value) && (int) $value > 0) {
                    $att_id = (int) $value;
                    $url    = (string) wp_get_attachment_image_url($att_id, 'medium');
                }
                ?>
                <div class="lx-ui-media-wrap">
                    <input type="hidden" class="lx-ui-media-id" name="<?php echo htmlspecialchars($input_name, ENT_QUOTES, 'UTF-8'); ?>" value="<?php echo (int) $att_id; ?>" />
                    <div class="lx-ui-media-preview<?php echo $url !== '' ? ' has-media' : ''; ?>">
                        <?php if ($url !== '') : ?>
                            <img src="<?php echo htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); ?>" alt="" />
                        <?php endif; ?>
                    </div>
                    <div class="lx-ui-media-actions">
                        <button type="button" class="button lx-ui-media-pick"><?php echo __('Chọn ảnh', 'lx-landing'); ?></button>
                        <button type="button" class="button lx-ui-media-clear"<?php echo $att_id > 0 ? '' : ' style="display:none;"'; ?>><?php echo __('Xóa ảnh', 'lx-landing'); ?></button>
                    </div>
                </div>
                <?php
                break;

            case 'file':
                $att_id   = 0;
                $filename = '';
                $url      = '';
                if (is_array($value) && !empty($value['ID'])) {
                    $att_id   = (int) $value['ID'];
                    $url      = (string) ($value['url'] ?? '');
                    $filename = (string) ($value['filename'] ?? basename($url));
                } elseif (is_numeric($value) && (int) $value > 0) {
                    $att_id   = (int) $value;
                    $url      = (string) wp_get_attachment_url($att_id);
                    $filename = basename((string) get_attached_file($att_id));
                }
                ?>
                <div class="lx-ui-file-wrap">
                    <input type="hidden" class="lx-ui-file-id" name="<?php echo htmlspecialchars($input_name, ENT_QUOTES, 'UTF-8'); ?>" value="<?php echo (int) $att_id; ?>" />
                    <span class="lx-ui-file-name"><?php echo $filename !== '' ? htmlspecialchars($filename, ENT_QUOTES, 'UTF-8') : __('Chưa chọn tệp nào', 'lx-landing'); ?></span>
                    <button type="button" class="button lx-ui-file-pick"><?php echo __('Chọn tệp', 'lx-landing'); ?></button>
                    <button type="button" class="button lx-ui-file-clear"<?php echo $att_id > 0 ? '' : ' style="display:none;"'; ?>><?php echo __('Gỡ tệp', 'lx-landing'); ?></button>
                </div>
                <?php
                break;

            case 'gallery':
                $ids = [];
                if (is_array($value)) {
                    foreach ($value as $v) {
                        if (is_array($v) && !empty($v['ID'])) {
                            $ids[] = (int) $v['ID'];
                        } elseif (is_numeric($v) && (int) $v > 0) {
                            $ids[] = (int) $v;
                        }
                    }
                }
                ?>
                <div class="lx-ui-gallery-wrap">
                    <input type="hidden" class="lx-ui-gallery-ids" name="<?php echo htmlspecialchars($input_name, ENT_QUOTES, 'UTF-8'); ?>" value="<?php echo htmlspecialchars(implode(',', $ids), ENT_QUOTES, 'UTF-8'); ?>" />
                    <div class="lx-ui-gallery-grid">
                        <?php foreach ($ids as $gid) :
                            $gurl = wp_get_attachment_image_url($gid, 'thumbnail');
                            if (!$gurl) continue;
                            ?>
                            <div class="lx-ui-gallery-item" data-id="<?php echo (int) $gid; ?>">
                                <img src="<?php echo htmlspecialchars($gurl, ENT_QUOTES, 'UTF-8'); ?>" alt="" />
                                <button type="button" class="lx-ui-gallery-remove" title="<?php echo htmlspecialchars(__('Xóa ảnh', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>">&times;</button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="button lx-ui-gallery-add"><?php echo __('Thêm ảnh vào thư viện', 'lx-landing'); ?></button>
                </div>
                <?php
                break;

            case 'link':
                $link_arr = is_array($value) ? $value : ['title' => '', 'url' => (is_string($value) ? $value : ''), 'target' => ''];
                $l_title  = (string) ($link_arr['title'] ?? '');
                $l_url    = (string) ($link_arr['url'] ?? '');
                $l_target = !empty($link_arr['target']) ? '_blank' : '';
                ?>
                <div class="lx-ui-link-wrap">
                    <input type="text" class="lx-ui-input" name="<?php echo htmlspecialchars($input_name, ENT_QUOTES, 'UTF-8'); ?>[title]" value="<?php echo htmlspecialchars($l_title, ENT_QUOTES, 'UTF-8'); ?>" placeholder="<?php echo htmlspecialchars(__('Nhãn nút (VD: Xem chi tiết)', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>" />
                    <input type="text" class="lx-ui-input" name="<?php echo htmlspecialchars($input_name, ENT_QUOTES, 'UTF-8'); ?>[url]" value="<?php echo htmlspecialchars($l_url, ENT_QUOTES, 'UTF-8'); ?>" placeholder="<?php echo htmlspecialchars(__('URL hoặc #anchor', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>" />
                    <label class="lx-ui-link-target">
                        <input type="checkbox" name="<?php echo htmlspecialchars($input_name, ENT_QUOTES, 'UTF-8'); ?>[target]" value="_blank"<?php echo $l_target === '_blank' ? ' checked="checked"' : ''; ?> />
                        <span><?php echo __('Mở tab mới', 'lx-landing'); ?></span>
                    </label>
                </div>
                <?php
                break;

            case 'lx_fa_icon':
                $val_str  = trim((string) $value);
                $has_icon = ($val_str !== '' && $val_str !== 'none');
                ?>
                <div class="lx-ui-fa-wrap">
                    <span class="lx-ui-fa-preview<?php echo $has_icon ? ' has-icon' : ''; ?>">
                        <?php if ($has_icon) : ?>
                            <i class="<?php echo htmlspecialchars($val_str, ENT_QUOTES, 'UTF-8'); ?>" aria-hidden="true"></i>
                        <?php else : ?>
                            <span>—</span>
                        <?php endif; ?>
                    </span>
                    <input type="text" class="lx-ui-input lx-ui-fa-input" name="<?php echo htmlspecialchars($input_name, ENT_QUOTES, 'UTF-8'); ?>" value="<?php echo htmlspecialchars($val_str, ENT_QUOTES, 'UTF-8'); ?>" placeholder="<?php echo htmlspecialchars($placeholder !== '' ? $placeholder : 'fa-solid fa-star', ENT_QUOTES, 'UTF-8'); ?>" />
                    <button type="button" class="button lx-ui-fa-pick"><?php echo __('Chọn Icon', 'lx-landing'); ?></button>
                    <button type="button" class="button lx-ui-fa-clear"<?php echo $has_icon ? '' : ' style="display:none;"'; ?>><?php echo __('Bỏ chọn', 'lx-landing'); ?></button>
                </div>
                <?php
                break;

            case 'post_object':
            case 'relationship':
                $is_multi   = ($type === 'relationship') || !empty($field['multiple']);
                $post_types = isset($field['post_type']) ? (array) $field['post_type'] : ['post'];
                $sel_ids    = [];
                if (is_array($value)) {
                    foreach ($value as $v) {
                        $id = is_object($v) && isset($v->ID) ? (int) $v->ID : (int) $v;
                        if ($id > 0) $sel_ids[] = $id;
                    }
                } elseif (is_numeric($value) && (int) $value > 0) {
                    $sel_ids[] = (int) $value;
                } elseif (is_object($value) && isset($value->ID)) {
                    $sel_ids[] = (int) $value->ID;
                }
                $ph_text = $placeholder !== '' ? $placeholder : __('Tìm bài viết / sản phẩm để thêm...', 'lx-landing');
                $sel_name = $is_multi ? ($input_name . '[]') : $input_name;
                $allow_clear = (!$is_multi) ? '1' : '0';

                if ($is_multi) {
                    echo '<input type="hidden" name="' . htmlspecialchars($input_name, ENT_QUOTES, 'UTF-8') . '" value="" />';
                }
                echo '<select class="lx-ui-select lx-ui-select2-ajax"'
                    . ' name="' . htmlspecialchars($sel_name, ENT_QUOTES, 'UTF-8') . '"'
                    . ' data-post-types="' . htmlspecialchars(implode(',', $post_types), ENT_QUOTES, 'UTF-8') . '"'
                    . ' data-placeholder="' . htmlspecialchars($ph_text, ENT_QUOTES, 'UTF-8') . '"'
                    . ' data-allow-clear="' . $allow_clear . '"'
                    . ($is_multi ? ' multiple="multiple"' : '')
                    . '>';
                if (!$is_multi) {
                    echo '<option value=""></option>';
                }
                foreach ($sel_ids as $sid) {
                    $stitle = html_entity_decode((string) get_the_title($sid), ENT_QUOTES, 'UTF-8');
                    if ($stitle === '') {
                        $stitle = '#' . $sid;
                    }
                    echo '<option value="' . (int) $sid . '" selected="selected">' . htmlspecialchars($stitle . ' (#' . (int) $sid . ')', ENT_QUOTES, 'UTF-8') . '</option>';
                }
                echo '</select>';
                break;

            case 'group':
                $sub_fields = isset($field['sub_fields']) && is_array($field['sub_fields']) ? $field['sub_fields'] : [];
                $group_vals = is_array($value) ? $value : [];
                echo '<div class="lx-ui-group-box">';
                foreach ($sub_fields as $sub) {
                    if (!is_array($sub)) continue;
                    $sn      = (string) ($sub['name'] ?? '');
                    $sub_val = array_key_exists($sn, $group_vals) ? $group_vals[$sn] : ($sub['default_value'] ?? '');
                    $sub_prep = self::prepare_field($sub, $post_id, $sub_val, $input_name);
                    self::render_single_field($sub_prep, $post_id, true);
                }
                echo '</div>';
                break;

            case 'repeater':
                $sub_fields = isset($field['sub_fields']) && is_array($field['sub_fields']) ? $field['sub_fields'] : [];
                $rows       = is_array($value) ? array_values($value) : [];
                $btn_label  = !empty($field['button_label']) ? (string) $field['button_label'] : __('Thêm dòng', 'lx-landing');
                $layout     = (isset($field['layout']) && $field['layout'] === 'table') ? 'table' : 'row';
                $tpl_token  = '__LX_ROW_' . substr(md5($input_name), 0, 6) . '__';
                ?>
                <div class="lx-ui-repeater lx-ui-repeater--<?php echo $layout; ?>" data-layout="<?php echo $layout; ?>" data-token="<?php echo htmlspecialchars($tpl_token, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="<?php echo htmlspecialchars($input_name, ENT_QUOTES, 'UTF-8'); ?>" value="" />
                    <?php if ($layout === 'table') : ?>
                        <div class="lx-ui-repeater-table-wrap">
                            <table class="lx-ui-repeater-table">
                                <thead>
                                    <tr>
                                        <th class="lx-ui-rep-col-num">#</th>
                                        <?php foreach ($sub_fields as $sub) :
                                            if (!is_array($sub)) continue;
                                            $sub_type = (string) ($sub['type'] ?? '');
                                            $col_cls  = ($sub_type === 'number') ? 'lx-ui-rep-col-numinput' : 'lx-ui-rep-col-main';
                                            ?>
                                            <th class="<?php echo $col_cls; ?>">
                                                <?php echo htmlspecialchars((string) ($sub['label'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                                                <?php if (!empty($sub['required'])) : ?><span class="lx-ui-req">*</span><?php endif; ?>
                                            </th>
                                        <?php endforeach; ?>
                                        <th class="lx-ui-rep-col-act"></th>
                                    </tr>
                                </thead>
                                <tbody class="lx-ui-repeater-rows">
                                    <?php foreach ($rows as $r_idx => $row_data) : ?>
                                        <?php self::render_repeater_table_row($sub_fields, $post_id, $input_name, (string) $r_idx, is_array($row_data) ? $row_data : []); ?>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <template class="lx-ui-repeater-tpl">
                            <?php self::render_repeater_table_row($sub_fields, $post_id, $input_name, $tpl_token, []); ?>
                        </template>
                    <?php else : ?>
                        <div class="lx-ui-repeater-rows">
                            <?php foreach ($rows as $r_idx => $row_data) : ?>
                                <?php self::render_repeater_row($sub_fields, $post_id, $input_name, (string) $r_idx, is_array($row_data) ? $row_data : []); ?>
                            <?php endforeach; ?>
                        </div>
                        <template class="lx-ui-repeater-tpl">
                            <?php self::render_repeater_row($sub_fields, $post_id, $input_name, $tpl_token, []); ?>
                        </template>
                    <?php endif; ?>
                    <div class="lx-ui-repeater-footer">
                        <button type="button" class="button button-primary lx-ui-repeater-add">
                            <span class="dashicons dashicons-plus-alt2"></span>
                            <?php echo htmlspecialchars($btn_label, ENT_QUOTES, 'UTF-8'); ?>
                        </button>
                    </div>
                </div>
                <?php
                break;

            default:
                echo '<input type="text" class="lx-ui-input" name="' . htmlspecialchars($input_name, ENT_QUOTES, 'UTF-8') . '" value="' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '" />';
                break;
        }
    }

    /**
     * Render 1 dòng dạng bảng ngang (layout => 'table') trong Repeater.
     */
    private static function render_repeater_table_row($sub_fields, $post_id, $parent_input_name, $row_idx, $row_data)
    {
        $row_prefix = $parent_input_name . '[' . $row_idx . ']';
        $display_no = is_numeric($row_idx) ? ((int) $row_idx + 1) : '#';
        ?>
        <tr class="lx-ui-repeater-row">
            <td class="lx-ui-rep-col-num">
                <div class="lx-ui-rep-num-cell">
                    <span class="lx-ui-repeater-handle dashicons dashicons-menu" title="<?php echo htmlspecialchars(__('Kéo để sắp xếp', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>"></span>
                    <span class="lx-ui-repeater-num">#<?php echo htmlspecialchars((string) $display_no, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
            </td>
            <?php foreach ($sub_fields as $sub) :
                if (!is_array($sub)) continue;
                $sn       = (string) ($sub['name'] ?? '');
                $sub_val  = array_key_exists($sn, $row_data) ? $row_data[$sn] : ($sub['default_value'] ?? '');
                $sub_prep = self::prepare_field($sub, $post_id, $sub_val, $row_prefix);
                $sub_key  = (string) ($sub['key'] ?? '');
                $sub_type = (string) ($sub['type'] ?? 'text');
                ?>
                <td class="lx-ui-field-input" data-field-key="<?php echo htmlspecialchars($sub_key, ENT_QUOTES, 'UTF-8'); ?>" data-field-name="<?php echo htmlspecialchars($sn, ENT_QUOTES, 'UTF-8'); ?>" data-field-type="<?php echo htmlspecialchars($sub_type, ENT_QUOTES, 'UTF-8'); ?>">
                    <?php self::render_field_control($sub_prep, $post_id); ?>
                </td>
            <?php endforeach; ?>
            <td class="lx-ui-rep-col-act">
                <button type="button" class="lx-ui-repeater-remove" title="<?php echo htmlspecialchars(__('Xóa dòng', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>">&times;</button>
            </td>
        </tr>
        <?php
    }

    /**
     * Render 1 dòng trong Repeater.
     */
    private static function render_repeater_row($sub_fields, $post_id, $parent_input_name, $row_idx, $row_data)
    {
        $row_prefix = $parent_input_name . '[' . $row_idx . ']';
        $display_no = is_numeric($row_idx) ? ((int) $row_idx + 1) : '#';
        ?>
        <div class="lx-ui-repeater-row">
            <div class="lx-ui-repeater-row-head">
                <span class="lx-ui-repeater-handle dashicons dashicons-menu" title="<?php echo htmlspecialchars(__('Kéo để sắp xếp', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>"></span>
                <span class="lx-ui-repeater-num">#<?php echo htmlspecialchars((string) $display_no, ENT_QUOTES, 'UTF-8'); ?></span>
                <div class="lx-ui-repeater-row-actions">
                    <button type="button" class="lx-ui-repeater-toggle" title="<?php echo htmlspecialchars(__('Thu gọn / Mở rộng', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>"><span class="dashicons dashicons-arrow-up-alt2"></span></button>
                    <button type="button" class="lx-ui-repeater-remove" title="<?php echo htmlspecialchars(__('Xóa dòng', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>">&times;</button>
                </div>
            </div>
            <div class="lx-ui-repeater-row-body">
                <?php foreach ($sub_fields as $sub) :
                    if (!is_array($sub)) continue;
                    $sn       = (string) ($sub['name'] ?? '');
                    $sub_val  = array_key_exists($sn, $row_data) ? $row_data[$sn] : ($sub['default_value'] ?? '');
                    $sub_prep = self::prepare_field($sub, $post_id, $sub_val, $row_prefix);
                    self::render_single_field($sub_prep, $post_id, true);
                endforeach; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Lưu dữ liệu từ Options Page.
     */
    public static function handle_options_save()
    {
        if (!is_admin() || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }
        if (empty($_POST['lx_kit_save_options_nonce']) || empty($_POST['lx_kit_page_slug'])) {
            return;
        }

        $page_slug = sanitize_key((string) $_POST['lx_kit_page_slug']);
        if (!wp_verify_nonce((string) $_POST['lx_kit_save_options_nonce'], 'lx_kit_save_options_' . $page_slug)) {
            wp_die(__('Phiên làm việc không hợp lệ. Vui lòng tải lại trang.', 'lx-landing'));
        }

        $cfg = self::get_page_config($page_slug);
        $cap = ($cfg && !empty($cfg['capability'])) ? (string) $cfg['capability'] : 'edit_theme_options';
        if (!current_user_can($cap)) {
            wp_die(__('Bạn không có quyền thực hiện thao tác này.', 'lx-landing'));
        }

        self::$validation_errors = [];
        do_action('lx_kit/validate_save', 'options');

        if (!empty(self::$validation_errors)) {
            set_transient('lx_kit_val_errors_' . get_current_user_id(), self::$validation_errors, 60);
            wp_safe_redirect(add_query_arg(['page' => $page_slug], admin_url('admin.php')));
            exit;
        }

        $submitted = isset($_POST['lx_kit_fields']) && is_array($_POST['lx_kit_fields'])
            ? wp_unslash($_POST['lx_kit_fields'])
            : [];

        $groups = self::get_groups_for('options_page', $page_slug);
        foreach ($groups as $group) {
            $fields = isset($group['fields']) && is_array($group['fields']) ? $group['fields'] : [];
            self::save_fields_collection($fields, $submitted, 'options');
        }

        do_action('lx_kit/save_post', 'options');

        wp_safe_redirect(add_query_arg(['page' => $page_slug, 'lx_saved' => '1'], admin_url('admin.php')));
        exit;
    }

    /**
     * Đăng ký Meta Boxes cho CPT / Product từ các Field Groups.
     */
    public static function register_meta_boxes($post_type)
    {
        $groups = self::get_groups_for('post_type', $post_type);
        if (empty($groups)) {
            return;
        }

        foreach ($groups as $group) {
            $box_id   = 'lx_kit_box_' . sanitize_key((string) $group['key']);
            $title    = !empty($group['title']) ? (string) $group['title'] : __('Cấu hình mở rộng', 'lx-landing');
            $position = isset($group['position']) ? (string) $group['position'] : 'normal';
            $context  = ($position === 'side') ? 'side' : 'normal';

            add_meta_box(
                $box_id,
                $title,
                function ($post) use ($group) {
                    static $nonce_done = false;
                    if (!$nonce_done) {
                        $nonce_done = true;
                        wp_nonce_field('lx_kit_save_metabox', 'lx_kit_metabox_nonce');
                    }
                    echo '<div class="lx-ui-metabox-wrap">';
                    self::render_field_group_card($group, (int) $post->ID, true);
                    echo '</div>';
                },
                $post_type,
                $context,
                'default'
            );
        }
    }

    /**
     * Lưu Meta Box khi cập nhật Post / Product / CPT.
     */
    public static function handle_metabox_save($post_id, $post)
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
            return;
        }
        if (empty($_POST['lx_kit_metabox_nonce']) || !wp_verify_nonce((string) $_POST['lx_kit_metabox_nonce'], 'lx_kit_save_metabox')) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        $post_type = is_object($post) && !empty($post->post_type) ? (string) $post->post_type : get_post_type($post_id);
        $groups    = self::get_groups_for('post_type', $post_type);
        if (empty($groups)) {
            return;
        }

        $submitted = isset($_POST['lx_kit_fields']) && is_array($_POST['lx_kit_fields'])
            ? wp_unslash($_POST['lx_kit_fields'])
            : [];

        foreach ($groups as $group) {
            $fields = isset($group['fields']) && is_array($group['fields']) ? $group['fields'] : [];
            self::save_fields_collection($fields, $submitted, (int) $post_id);
        }

        do_action('lx_kit/save_post', (int) $post_id);
    }

    /**
     * Đệ quy lưu các field (lọc bỏ tab/message và xử lý repeater/group).
     */
    private static function save_fields_collection($fields, $submitted, $target)
    {
        foreach ($fields as $field) {
            if (!is_array($field)) {
                continue;
            }
            $type = (string) ($field['type'] ?? '');
            $key  = (string) ($field['key'] ?? '');
            $name = (string) ($field['name'] ?? '');

            if ($type === 'tab' || $type === 'message' || $name === '') {
                continue;
            }

            $lookup = ($key !== '' && array_key_exists($key, $submitted)) ? $key : $name;
            if (!array_key_exists($lookup, $submitted)) {
                continue;
            }

            $raw_val = self::sanitize_submitted_value($submitted[$lookup], $field);
            LX_Kit_Storage::update_field($name, $raw_val, $target, $field);
        }
    }

    /**
     * Làm sạch dữ liệu POST theo kiểu field (chuyển key sub_field về name cho repeater/group).
     */
    private static function sanitize_submitted_value($raw_val, $field)
    {
        $type = (string) ($field['type'] ?? 'text');

        if ($type === 'repeater' && !empty($field['sub_fields'])) {
            if (!is_array($raw_val)) {
                return [];
            }
            $clean_rows = [];
            foreach ($raw_val as $rk => $row) {
                if (!is_array($row) || strpos((string) $rk, '__LX_ROW_') === 0) {
                    continue;
                }
                $clean_row = [];
                foreach ($field['sub_fields'] as $sub) {
                    if (!is_array($sub) || empty($sub['name'])) {
                        continue;
                    }
                    $sk = (string) ($sub['key'] ?? '');
                    $sn = (string) $sub['name'];
                    $lk = ($sk !== '' && array_key_exists($sk, $row)) ? $sk : $sn;
                    if (array_key_exists($lk, $row)) {
                        $clean_row[$sn] = self::sanitize_submitted_value($row[$lk], $sub);
                    }
                }
                $clean_rows[] = $clean_row;
            }
            return $clean_rows;
        }

        if ($type === 'group' && !empty($field['sub_fields'])) {
            $raw_group   = is_array($raw_val) ? $raw_val : [];
            $clean_group = [];
            foreach ($field['sub_fields'] as $sub) {
                if (!is_array($sub) || empty($sub['name'])) {
                    continue;
                }
                $sk = (string) ($sub['key'] ?? '');
                $sn = (string) $sub['name'];
                $lk = ($sk !== '' && array_key_exists($sk, $raw_group)) ? $sk : $sn;
                if (array_key_exists($lk, $raw_group)) {
                    $clean_group[$sn] = self::sanitize_submitted_value($raw_group[$lk], $sub);
                }
            }
            return $clean_group;
        }

        if ($type === 'select' && !empty($field['multiple'])) {
            return is_array($raw_val) ? array_values(array_filter(array_map('strval', $raw_val), function ($v) { return $v !== ''; })) : [];
        }

        if ($type === 'checkbox') {
            return is_array($raw_val) ? array_values(array_filter(array_map('strval', $raw_val), function ($v) { return $v !== ''; })) : [];
        }

        if ($type === 'relationship' || ($type === 'post_object' && !empty($field['multiple']))) {
            return is_array($raw_val) ? array_values(array_filter(array_map('intval', $raw_val))) : [];
        }

        if ($type === 'post_object') {
            return is_array($raw_val) ? (int) reset($raw_val) : (int) $raw_val;
        }

        if ($type === 'date_time_picker') {
            $raw_dt = trim((string) $raw_val);
            if ($raw_dt === '') {
                return '';
            }
            $norm = str_replace('T', ' ', $raw_dt);
            if (preg_match('/^(\d{4}-\d{2}-\d{2})\s+(\d{2}:\d{2})(?::(\d{2}))?/', $norm, $m)) {
                return $m[1] . ' ' . $m[2] . ':' . (isset($m[3]) && $m[3] !== '' ? $m[3] : '00');
            }
            return sanitize_text_field($raw_dt);
        }

        if ($type === 'link') {
            $arr = is_array($raw_val) ? $raw_val : [];
            return [
                'title'  => isset($arr['title']) ? sanitize_text_field((string) $arr['title']) : '',
                'url'    => isset($arr['url']) ? trim((string) $arr['url']) : '',
                'target' => !empty($arr['target']) ? '_blank' : '',
            ];
        }

        return $raw_val;
    }

    /**
     * AJAX tìm bài viết / sản phẩm cho trường Relationship / Post Object.
     */
    public static function ajax_search_posts()
    {
        check_ajax_referer('lx_kit_search_posts_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error([]);
        }

        $q          = isset($_POST['q']) ? sanitize_text_field(wp_unslash($_POST['q'])) : '';
        $post_types = isset($_POST['post_types']) ? array_filter(array_map('sanitize_key', explode(',', (string) $_POST['post_types']))) : ['post'];

        $args = [
            'post_type'      => !empty($post_types) ? $post_types : ['post'],
            'post_status'    => ['publish', 'draft', 'private'],
            'posts_per_page' => 20,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ];
        if ($q !== '' && ctype_digit($q)) {
            $args['p'] = (int) $q;
        } elseif ($q !== '') {
            $args['s'] = $q;
        }

        $posts = get_posts($args);
        $items = [];
        foreach ($posts as $p) {
            $items[] = [
                'id'    => (int) $p->ID,
                'title' => html_entity_decode((string) get_the_title($p->ID), ENT_QUOTES, 'UTF-8'),
                'type'  => (string) $p->post_type,
            ];
        }

        wp_send_json_success(['items' => $items]);
    }
}

LX_Kit_UI::init();

// ── Global Helper Functions cho toàn bộ hệ thống LX Kit Pro ──────────────
function lx_kit_register_options_page($args)
{
    LX_Kit_UI::add_options_page($args);
}

function lx_kit_register_options_sub_page($args)
{
    LX_Kit_UI::add_options_sub_page($args);
}

function lx_kit_register_field_group($group)
{
    LX_Kit_UI::add_field_group($group);
}

function lx_kit_add_field_to_group($group_key, $field)
{
    LX_Kit_UI::add_field_to_group($group_key, $field);
}

function lx_kit_add_validation_error($input_key, $message)
{
    LX_Kit_UI::add_validation_error($input_key, $message);
}
