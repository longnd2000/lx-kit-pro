<?php
/**
 * LX Woo Modern Product Management Dashboard
 *
 * Nâng cấp toàn diện trang Danh sách sản phẩm (edit.php?post_type=product) thành
 * Product Management Dashboard chuẩn SaaS:
 * - 6 KPI cards thống kê nhanh có khả năng click lọc tức thì.
 * - Hệ thống tìm kiếm đa trường (Tên, SKU, ID, Barcode, Từ khóa) & bộ lọc nâng cao (AND/OR, lưu bộ lọc, filter chips).
 * - Bảng dữ liệu hiện đại + 4 chế độ hiển thị (List, Grid, Pricing, Inventory) + tùy chỉnh/sắp xếp cột.
 * - Inline Editing trực tiếp (Tên, SKU, Giá bán, Giá KM, Tồn kho, Danh mục, Trạng thái, Nổi bật).
 * - Drawer Sửa nhanh (bao gồm cả Biến thể), Bulk Actions có bước xem trước & xác nhận, và Mini POS / Tạo đơn nhanh.
 *
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Admin_Products_Dashboard
{
    /**
     * Singleton instance.
     *
     * @var LX_Admin_Products_Dashboard|null
     */
    private static $instance = null;

    /**
     * Active SQL query context for posts_clauses filter.
     *
     * @var array|null
     */
    private $active_query_context = null;

    /**
     * Get singleton instance.
     *
     * @return LX_Admin_Products_Dashboard
     */
    public static function get_instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor: register admin screen and AJAX hooks.
     */
    public function __construct()
    {
        if (!is_admin()) {
            return;
        }

        add_filter('admin_body_class', array($this, 'add_admin_body_class'));
        add_filter('default_hidden_columns', array($this, 'customize_default_hidden_columns'), 999, 2);
        add_action('pre_get_posts', array($this, 'apply_custom_admin_filters'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
        add_filter('custom_menu_order', '__return_true', PHP_INT_MAX - 2);
        add_filter('menu_order', array($this, 'position_smart_products_menu'), PHP_INT_MAX - 2);
        add_action('admin_head', array($this, 'render_sidebar_menu_highlight_css'), 101);
        add_action('admin_footer-edit.php', array($this, 'render_quick_stats_bar'));
        add_action('admin_footer', array($this, 'render_edit_back_button'));

        // AJAX Endpoints
        add_action('wp_ajax_lx_prd_list', array($this, 'ajax_list_products'));
        add_action('wp_ajax_lx_prd_inline_update', array($this, 'ajax_inline_update'));
        add_action('wp_ajax_lx_prd_get_detail', array($this, 'ajax_get_detail'));
        add_action('wp_ajax_lx_prd_save_detail', array($this, 'ajax_save_detail'));
        add_action('wp_ajax_lx_prd_duplicate', array($this, 'ajax_duplicate'));
        add_action('wp_ajax_lx_prd_delete', array($this, 'ajax_delete'));
        add_action('wp_ajax_lx_prd_bulk_preview', array($this, 'ajax_bulk_preview'));
        add_action('wp_ajax_lx_prd_bulk_execute', array($this, 'ajax_bulk_execute'));
        add_action('wp_ajax_lx_prd_save_prefs', array($this, 'ajax_save_prefs'));
        add_action('wp_ajax_lx_prd_pos_search_customers', array($this, 'ajax_pos_search_customers'));
        add_action('wp_ajax_lx_prd_pos_create_order', array($this, 'ajax_pos_create_order'));
    }

    /**
     * Safe HTML escape helper (UTF-8).
     *
     * @param mixed $value Input string.
     * @return string
     */
    public static function esc($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Check if current screen is the Products List screen.
     *
     * @return bool
     */
    private function is_products_list_screen()
    {
        global $pagenow;
        $post_type = isset($_GET['post_type']) ? sanitize_key(wp_unslash($_GET['post_type'])) : '';
        return ($pagenow === 'edit.php' && $post_type === 'product');
    }

    /**
     * Check if user explicitly requested Classic WP List Table mode.
     *
     * @return bool
     */
    private function is_classic_mode()
    {
        return isset($_GET['lx_classic']) && $_GET['lx_classic'] === '1';
    }

    /**
     * Check if current screen is Product Edit / New screen.
     *
     * @return bool
     */
    private function is_product_edit_screen()
    {
        global $pagenow;
        $action = isset($_GET['action']) ? sanitize_key(wp_unslash($_GET['action'])) : '';

        if ($pagenow === 'post.php' && $action === 'edit') {
            $post_id = isset($_GET['post']) ? absint($_GET['post']) : 0;
            if ($post_id && get_post_type($post_id) === 'product') {
                return true;
            }
        }

        if ($pagenow === 'post-new.php') {
            $post_type = isset($_GET['post_type']) ? sanitize_key(wp_unslash($_GET['post_type'])) : '';
            if ($post_type === 'product') {
                return true;
            }
        }

        return false;
    }

    /**
     * Add body class when Modern Product Dashboard is active.
     *
     * @param string $classes Existing body classes.
     * @return string
     */
    public function add_admin_body_class($classes)
    {
        if ($this->is_products_list_screen() && !$this->is_classic_mode() && current_user_can('edit_products')) {
            $classes .= ' lx-products-modern-active';
        }
        return $classes;
    }

    /**
     * Cấu hình các cột hiển thị mặc định trên trang Danh sách sản phẩm gốc
     * khi Smart Product được kích hoạt.
     *
     * @param array     $hidden Danh sách cột ẩn mặc định.
     * @param WP_Screen $screen Screen hiện tại.
     * @return array
     */
    public function customize_default_hidden_columns($hidden, $screen)
    {
        if (!$screen || !isset($screen->id) || $screen->id !== 'edit-product') {
            return $hidden;
        }

        if (!is_array($hidden)) {
            $hidden = array();
        }

        $visible_cols = array(
            'thumb',
            'is_in_stock',
            'price',
            'featured',
            'lx_product_views',
            'lx_product_sales',
            'date',
        );
        $hidden = array_diff($hidden, $visible_cols);

        $default_hidden_cols = array(
            'sku',
            'global_unique_id',
            'product_cat',
            'product_tag',
            'taxonomy-product_brand',
            'product_brand',
            'wpseo-score',
            'wpseo-score-readability',
            'wpseo-title',
            'wpseo-metadesc',
            'wpseo-focuskw',
            'wpseo-links',
            'wpseo-linked',
        );

        foreach ($default_hidden_cols as $col) {
            if (!in_array($col, $hidden, true)) {
                $hidden[] = $col;
            }
        }

        return array_values($hidden);
    }

    /**
     * CSS làm nổi bật menu "Sản phẩm" trong sidebar WP Admin khi Smart Product đang bật.
     */
    public function position_smart_products_menu($menu_order)
    {
        if (!is_array($menu_order)) {
            return $menu_order;
        }

        $product_slug = 'edit.php?post_type=product';
        if (!in_array($product_slug, $menu_order, true)) {
            return $menu_order;
        }

        $menu_order = array_values(array_diff($menu_order, array($product_slug)));
        foreach (array('lx-store-dashboard', 'lx-kit-pro', 'index.php') as $anchor) {
            $idx = array_search($anchor, $menu_order, true);
            if ($idx !== false) {
                array_splice($menu_order, (int) $idx + 1, 0, array($product_slug));
                return $menu_order;
            }
        }

        $menu_order[] = $product_slug;
        return $menu_order;
    }

    /**
     * CSS làm nổi bật menu "Sản phẩm" trong sidebar WP Admin khi Smart Product đang bật.
     */
    public function render_sidebar_menu_highlight_css()
    {
        if (!current_user_can('edit_products')) {
            return;
        }
        ?>
        <style id="lx-smart-product-menu-highlight">
            #adminmenu li#menu-posts-product {
                margin: 4px 8px !important;
                border-radius: 9px !important;
                border-left: 4px solid #38bdf8 !important;
                background: linear-gradient(135deg, #1d4ed8 0%, #2563eb 55%, #0284c7 100%) !important;
                box-shadow: 0 3px 12px rgba(37, 99, 235, 0.35), inset 0 0 0 1px rgba(147, 197, 253, 0.4) !important;
                transition: box-shadow 0.2s ease, filter 0.2s ease;
            }
            #adminmenu li#menu-posts-product > a.menu-top,
            #adminmenu li#menu-posts-product > a.menu-top:hover,
            #adminmenu li#menu-posts-product > a.menu-top:focus {
                display: flex !important;
                align-items: center !important;
                gap: 6px;
                border-radius: 7px !important;
                padding: 7px 9px !important;
                min-height: 36px;
                background: transparent !important;
                box-shadow: none !important;
                color: #ffffff !important;
                box-sizing: border-box;
            }
            ul#adminmenu li#menu-posts-product > a.wp-has-current-submenu::after,
            ul#adminmenu li#menu-posts-product > a.current::after {
                display: none !important;
            }
            #adminmenu li#menu-posts-product .wp-menu-image {
                float: none !important;
                width: 22px !important;
                height: 22px !important;
                margin: 0 !important;
                display: inline-flex !important;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
            }
            #adminmenu li#menu-posts-product .wp-menu-image::before {
                color: #bae6fd !important;
                padding: 0 !important;
                width: 18px !important;
                height: 18px !important;
                font-size: 18px !important;
                line-height: 18px !important;
            }
            #adminmenu li#menu-posts-product .wp-menu-name {
                flex: 1 1 auto !important;
                min-width: 0;
                padding: 0 !important;
                margin: 0 !important;
                font-weight: 700 !important;
                font-size: 12px !important;
                line-height: 1.3 !important;
                color: #ffffff !important;
                display: flex !important;
                align-items: center !important;
                justify-content: space-between !important;
                gap: 4px;
                white-space: nowrap !important;
                overflow: hidden;
            }
            #adminmenu li#menu-posts-product .wp-menu-name::after {
                content: "S";
                display: inline-flex;
                align-items: center;
                justify-content: center;
                width: 16px;
                height: 16px;
                padding: 0;
                border-radius: 4px;
                background: rgba(255, 255, 255, 0.24);
                border: 1px solid rgba(255, 255, 255, 0.45);
                color: #ffffff;
                font-size: 9.5px;
                font-weight: 800;
                line-height: 1;
                flex-shrink: 0;
            }
            #adminmenu li#menu-posts-product:hover,
            #adminmenu li#menu-posts-product.opensub,
            #adminmenu li#menu-posts-product.wp-has-current-submenu,
            #adminmenu li#menu-posts-product.current {
                background: linear-gradient(135deg, #2563eb 0%, #0ea5e9 100%) !important;
                border-left-color: #ffffff !important;
                box-shadow: 0 5px 16px rgba(14, 165, 233, 0.42), inset 0 0 0 1px rgba(255, 255, 255, 0.55) !important;
            }
            #adminmenu li#menu-posts-product:hover .wp-menu-image::before,
            #adminmenu li#menu-posts-product.opensub .wp-menu-image::before,
            #adminmenu li#menu-posts-product.wp-has-current-submenu .wp-menu-image::before,
            #adminmenu li#menu-posts-product.current .wp-menu-image::before {
                color: #ffffff !important;
            }
            @media screen and (min-width: 961px) {
                body:not(.folded) #adminmenu li#menu-posts-product.wp-has-current-submenu .wp-submenu,
                body:not(.folded) #adminmenu li#menu-posts-product.wp-menu-open .wp-submenu {
                    width: 100% !important;
                    min-width: 0 !important;
                    max-width: 100% !important;
                    left: 0 !important;
                    margin: 0 !important;
                    padding: 6px 0 !important;
                    box-sizing: border-box !important;
                    border-radius: 0 0 8px 8px !important;
                    background-color: rgba(15, 23, 42, 0.94) !important;
                }
                body:not(.folded) #adminmenu li#menu-posts-product.wp-has-current-submenu .wp-submenu a,
                body:not(.folded) #adminmenu li#menu-posts-product.wp-menu-open .wp-submenu a {
                    padding: 5px 10px !important;
                }
            }
            body.folded #adminmenu li#menu-posts-product {
                margin: 4px 0 !important;
                border-radius: 0 !important;
            }
            body.folded #adminmenu li#menu-posts-product > a.menu-top {
                justify-content: center;
                padding: 8px 0 !important;
            }
            body.folded #adminmenu li#menu-posts-product .wp-menu-name,
            body.folded #adminmenu li#menu-posts-product .wp-menu-name::after {
                display: none !important;
            }
        </style>
        <?php
    }

    /**
     * Trả về danh sách ID sản phẩm cha đang có giảm giá (gồm cả biến thể).
     *
     * @return int[]
     */
    private function get_on_sale_parent_ids()
    {
        if (!function_exists('wc_get_product_ids_on_sale')) {
            return array();
        }
        $sale_ids   = wc_get_product_ids_on_sale();
        $parent_ids = array();
        foreach ($sale_ids as $sid) {
            $pid = (int) wp_get_post_parent_id($sid);
            $tid = $pid > 0 ? $pid : (int) $sid;
            if ($tid > 0) {
                $status = get_post_status($tid);
                if (in_array($status, array('publish', 'draft', 'pending', 'private', 'future'), true)) {
                    $parent_ids[] = $tid;
                }
            }
        }
        return array_values(array_unique($parent_ids));
    }

    /**
     * Hỗ trợ lọc sản phẩm đang giảm giá (lx_on_sale=1) từ thẻ KPI / lọc nhanh.
     *
     * @param WP_Query $query Query hiện tại.
     */
    public function apply_custom_admin_filters($query)
    {
        if (!is_admin() || !$query->is_main_query() || !function_exists('get_current_screen')) {
            return;
        }
        $screen = get_current_screen();
        if (!$screen || $screen->id !== 'edit-product') {
            return;
        }
        if (isset($_GET['lx_on_sale']) && $_GET['lx_on_sale'] === '1') {
            $parent_ids = $this->get_on_sale_parent_ids();
            $query->set('post__in', !empty($parent_ids) ? $parent_ids : array(0));
        }
    }

    /**
     * Render thanh điều khiển Nhật gọn + 6 KPI cards + script gom card bảng sản phẩm.
     */
    public function render_quick_stats_bar()
    {
        if (!$this->is_products_list_screen() || !current_user_can('edit_products')) {
            return;
        }

        $kpis          = $this->get_kpi_stats();
        $base_url      = admin_url('edit.php?post_type=product');
        $cur_status    = isset($_GET['post_status']) ? sanitize_key(wp_unslash($_GET['post_status'])) : '';
        $cur_stock     = isset($_GET['stock_status']) ? sanitize_key(wp_unslash($_GET['stock_status'])) : '';
        $cur_on_sale   = (isset($_GET['lx_on_sale']) && $_GET['lx_on_sale'] === '1');
        $cur_orderby   = isset($_GET['orderby']) ? sanitize_key(wp_unslash($_GET['orderby'])) : '';
        $is_sorted_v   = ($cur_orderby === 'lx_product_views');
        $is_all_active = ($cur_status === '' && $cur_stock === '' && !$cur_on_sale);

        $view_stats = function_exists('lx_get_product_views_stats') ? lx_get_product_views_stats() : null;
        $sort_most  = add_query_arg(array('orderby' => 'lx_product_views', 'order' => 'desc'), $base_url);
        $sort_order = add_query_arg(array('orderby' => 'menu_order title', 'order' => 'asc'), $base_url);

        $cards = array(
            array(
                'label'  => __('Tổng sản phẩm', 'lx-landing'),
                'value'  => number_format_i18n((int) $kpis['total']),
                'url'    => $base_url,
                'active' => $is_all_active,
                'tone'   => 'navy',
                'icon'   => 'dashicons-products',
            ),
            array(
                'label'  => __('Đang bán', 'lx-landing'),
                'value'  => number_format_i18n((int) $kpis['publish']),
                'url'    => add_query_arg('post_status', 'publish', $base_url),
                'active' => ($cur_status === 'publish'),
                'tone'   => 'green',
                'icon'   => 'dashicons-yes-alt',
            ),
            array(
                'label'  => __('Bản nháp', 'lx-landing'),
                'value'  => number_format_i18n((int) $kpis['draft']),
                'url'    => add_query_arg('post_status', 'draft', $base_url),
                'active' => ($cur_status === 'draft'),
                'tone'   => 'slate',
                'icon'   => 'dashicons-edit-page',
            ),
            array(
                'label'  => __('Đang giảm giá', 'lx-landing'),
                'value'  => number_format_i18n((int) $kpis['on_sale']),
                'url'    => add_query_arg('lx_on_sale', '1', $base_url),
                'active' => $cur_on_sale,
                'tone'   => 'purple',
                'icon'   => 'dashicons-tag',
            ),
            array(
                'label'  => __('Sắp hết hàng', 'lx-landing'),
                'value'  => number_format_i18n((int) $kpis['low_stock']),
                'url'    => add_query_arg('stock_status', 'lowstock', $base_url),
                'active' => ($cur_stock === 'lowstock'),
                'tone'   => 'orange',
                'icon'   => 'dashicons-warning',
            ),
            array(
                'label'  => __('Hết hàng', 'lx-landing'),
                'value'  => number_format_i18n((int) $kpis['outofstock']),
                'url'    => add_query_arg('stock_status', 'outofstock', $base_url),
                'active' => ($cur_stock === 'outofstock'),
                'tone'   => 'red',
                'icon'   => 'dashicons-dismiss',
            ),
        );

        $has_filter = (
            $cur_status !== '' || $cur_stock !== '' || $cur_on_sale
            || !empty($_GET['s']) || !empty($_GET['product_cat']) || !empty($_GET['product_type'])
            || !empty($_GET['catalog_visibility']) || !empty($_GET['seo_filter']) || !empty($_GET['readability_filter'])
            || !empty($_GET['product_brand']) || $is_sorted_v
        );
        ?>
        <div id="lx-prd-dashboard" class="lx-prd-jp-dash" style="display:none;">
            <div class="lx-prd-jp-topbar">
                <div class="lx-prd-jp-top-left">
                    <span class="lx-prd-jp-brand"><?php echo self::esc(__('Quản lý sản phẩm', 'lx-landing')); ?></span>
                    <?php if (is_array($view_stats)) : ?>
                        <div class="lx-prd-jp-view-pills" title="<?php echo self::esc(__('Thống kê nhanh lượt xem sản phẩm', 'lx-landing')); ?>">
                            <span class="lx-prd-vp">
                                <?php echo self::esc(__('Tổng xem:', 'lx-landing')); ?>
                                <strong><?php echo self::esc(number_format_i18n((int) $view_stats['total_views'])); ?></strong>
                            </span>
                            <span class="lx-prd-vp">
                                <?php echo self::esc(__('Hôm nay:', 'lx-landing')); ?>
                                <strong><?php echo self::esc(number_format_i18n((int) $view_stats['views_today'])); ?></strong>
                            </span>
                            <span class="lx-prd-vp">
                                <?php echo self::esc(__('Tháng này:', 'lx-landing')); ?>
                                <strong><?php echo self::esc(number_format_i18n((int) $view_stats['views_this_month'])); ?></strong>
                                <?php if (!empty($view_stats['month_badge'])) : ?>
                                    <span class="lx-prd-vp-trend is-<?php echo self::esc($view_stats['month_trend']); ?>"><?php echo self::esc($view_stats['month_badge']); ?></span>
                                <?php endif; ?>
                            </span>
                            <?php if (!empty($view_stats['top_product']['title'])) :
                                $top_href = !empty($view_stats['top_product']['edit_url']) ? $view_stats['top_product']['edit_url'] : $view_stats['top_product']['view_url'];
                            ?>
                                <a href="<?php echo self::esc($top_href); ?>" class="lx-prd-vp is-top" title="<?php echo self::esc($view_stats['top_product']['title'] . ' (' . (int) $view_stats['top_product']['views'] . ' lượt xem)'); ?>">
                                    ★ <?php echo self::esc(mb_strimwidth((string) $view_stats['top_product']['title'], 0, 26, '...')); ?>
                                    <strong>(<?php echo (int) $view_stats['top_product']['views']; ?>)</strong>
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="lx-prd-jp-top-right">
                    <a href="<?php echo self::esc($is_sorted_v ? $base_url : $sort_most); ?>" class="lx-prd-top-btn<?php echo $is_sorted_v ? ' is-gold' : ''; ?>">
                        <span class="dashicons dashicons-chart-bar"></span>
                        <span><?php echo self::esc($is_sorted_v ? __('Bỏ xếp lượt xem', 'lx-landing') : __('Xem nhiều nhất', 'lx-landing')); ?></span>
                    </a>
                    <a href="<?php echo self::esc($sort_order); ?>" class="lx-prd-top-btn" title="<?php echo self::esc(__('Kéo thả sắp xếp thứ tự sản phẩm', 'lx-landing')); ?>">
                        <span class="dashicons dashicons-sort"></span>
                        <span><?php echo self::esc(__('Sắp xếp', 'lx-landing')); ?></span>
                    </a>
                    <button type="button" id="lx-prd-toggle-kpis" class="lx-prd-top-btn lx-prd-top-icon" aria-expanded="true" aria-label="<?php echo self::esc(__('Thu gọn / Mở rộng thống kê', 'lx-landing')); ?>" title="<?php echo self::esc(__('Thu gọn / Mở rộng thống kê', 'lx-landing')); ?>">
                        <span class="dashicons dashicons-arrow-up-alt2"></span>
                    </button>
                </div>
            </div>

            <div id="lx-prd-native-kpis" class="lx-prd-native-kpis">
                <?php foreach ($cards as $card) : ?>
                    <a href="<?php echo self::esc($card['url']); ?>" class="lx-prd-nkpi-card is-<?php echo self::esc($card['tone']); ?><?php echo $card['active'] ? ' is-active' : ''; ?>">
                        <span class="lx-prd-nkpi-icon"><span class="dashicons <?php echo self::esc($card['icon']); ?>" aria-hidden="true"></span></span>
                        <span class="lx-prd-nkpi-body">
                            <span class="lx-prd-nkpi-label"><?php echo self::esc($card['label']); ?></span>
                            <span class="lx-prd-nkpi-value"><?php echo self::esc($card['value']); ?></span>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <div id="lx-prd-quick-tags" class="lx-prd-qt-bar" style="display:none;" aria-label="<?php echo self::esc(__('Lối tắt lọc nhanh sản phẩm', 'lx-landing')); ?>">
            <span class="lx-prd-qt-label"><?php echo self::esc(__('Lọc nhanh:', 'lx-landing')); ?></span>
            <a href="<?php echo self::esc($base_url); ?>" class="lx-prd-qt-pill<?php echo $is_all_active ? ' is-navy-active' : ' is-slate'; ?>"><?php echo self::esc(__('Tất cả', 'lx-landing')); ?> (<?php echo (int) $kpis['total']; ?>)</a>
            <a href="<?php echo self::esc(add_query_arg('post_status', 'publish', $base_url)); ?>" class="lx-prd-qt-pill is-green<?php echo $cur_status === 'publish' ? ' is-current' : ''; ?>"><?php echo self::esc(__('Đang bán', 'lx-landing')); ?> (<?php echo (int) $kpis['publish']; ?>)</a>
            <a href="<?php echo self::esc(add_query_arg('post_status', 'draft', $base_url)); ?>" class="lx-prd-qt-pill is-slate<?php echo $cur_status === 'draft' ? ' is-current' : ''; ?>"><?php echo self::esc(__('Bản nháp', 'lx-landing')); ?> (<?php echo (int) $kpis['draft']; ?>)</a>
            <a href="<?php echo self::esc(add_query_arg('lx_on_sale', '1', $base_url)); ?>" class="lx-prd-qt-pill is-purple<?php echo $cur_on_sale ? ' is-current' : ''; ?>"><?php echo self::esc(__('Giảm giá', 'lx-landing')); ?> (<?php echo (int) $kpis['on_sale']; ?>)</a>
            <a href="<?php echo self::esc(add_query_arg('stock_status', 'lowstock', $base_url)); ?>" class="lx-prd-qt-pill is-orange<?php echo $cur_stock === 'lowstock' ? ' is-current' : ''; ?>"><?php echo self::esc(__('Sắp hết', 'lx-landing')); ?> (<?php echo (int) $kpis['low_stock']; ?>)</a>
            <a href="<?php echo self::esc(add_query_arg('stock_status', 'outofstock', $base_url)); ?>" class="lx-prd-qt-pill is-red<?php echo $cur_stock === 'outofstock' ? ' is-current' : ''; ?>"><?php echo self::esc(__('Hết hàng', 'lx-landing')); ?> (<?php echo (int) $kpis['outofstock']; ?>)</a>
        </div>

        <script>
        (function() {
            var hasActiveFilter = <?php echo $has_filter ? 'true' : 'false'; ?>;
            var resetUrl = <?php echo wp_json_encode($base_url); ?>;

            function mountProductsUX() {
                var dash = document.getElementById('lx-prd-dashboard');
                var wrap = document.querySelector('#wpbody-content > .wrap');
                if (!dash || !wrap) { return; }

                // 1. Mount compact Japanese Navy dashboard above the table card
                var headerEnd = wrap.querySelector(':scope > hr.wp-header-end') || wrap.querySelector(':scope > ul.subsubsub');
                if (headerEnd && headerEnd.parentNode) {
                    if (headerEnd.tagName === 'HR') {
                        headerEnd.parentNode.insertBefore(dash, headerEnd.nextSibling);
                    } else {
                        headerEnd.parentNode.insertBefore(dash, headerEnd);
                    }
                    dash.style.display = 'block';
                }

                // Restore collapse state (default expanded for Japanese Anshin UX)
                var toggleBtn = document.getElementById('lx-prd-toggle-kpis');
                if (toggleBtn) {
                    try {
                        if (window.localStorage.getItem('lx_prd_panel_collapsed') === '1') {
                            dash.classList.add('is-collapsed');
                            toggleBtn.setAttribute('aria-expanded', 'false');
                        }
                        toggleBtn.addEventListener('click', function() {
                            var collapsed = dash.classList.toggle('is-collapsed');
                            toggleBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
                            window.localStorage.setItem('lx_prd_panel_collapsed', collapsed ? '1' : '0');
                        });
                    } catch (e) {}
                }

                // 2. Wrap form#posts-filter into unified .lx-prd-table-card
                var form = document.getElementById('posts-filter');
                if (!form || wrap.querySelector('.lx-prd-table-card')) { return; }

                var card = document.createElement('div');
                card.className = 'lx-prd-table-card';
                var headBar = document.createElement('div');
                headBar.className = 'lx-prd-table-head-bar';

                form.parentNode.insertBefore(card, form);

                // Move search box into headBar & add helpful Vietnamese placeholder
                var searchBox = form.querySelector(':scope > p.search-box');
                if (searchBox) {
                    var sInput = searchBox.querySelector('input[type="search"]');
                    if (sInput) {
                        sInput.setAttribute('form', 'posts-filter');
                        if (!sInput.getAttribute('placeholder')) {
                            sInput.setAttribute('placeholder', 'Tìm theo tên sản phẩm, SKU, ID...');
                        }
                    }
                    var sBtn = searchBox.querySelector('input[type="submit"], button');
                    if (sBtn) {
                        sBtn.setAttribute('form', 'posts-filter');
                    }
                    headBar.appendChild(searchBox);
                }

                // Move quick-filter tags beside search box
                var qt = document.getElementById('lx-prd-quick-tags');
                if (qt) {
                    qt.style.display = 'flex';
                    headBar.appendChild(qt);
                }

                card.appendChild(headBar);
                card.appendChild(form);

                // 3. Reorganize .tablenav.top into clean Filter Bento Panel + Bulk/Pagination Row
                var topNav = form.querySelector('.tablenav.top');
                if (topNav) {
                    var bulkBox = topNav.querySelector(':scope > .alignleft.actions.bulkactions');
                    var filterBoxes = topNav.querySelectorAll(':scope > .alignleft.actions:not(.bulkactions)');
                    var pagesBox = topNav.querySelector(':scope > .tablenav-pages');

                    // Deduplicate English "Bulk edit ↗︎" option in BOTH top & bottom bulk selectors
                    ['#bulk-action-selector-top', '#bulk-action-selector-bottom'].forEach(function(selQ) {
                        var bulkSel = form.querySelector(selQ);
                        if (!bulkSel) { return; }
                        for (var bi = bulkSel.options.length - 1; bi >= 0; bi--) {
                            var optTxt = (bulkSel.options[bi].text || '').trim();
                            if (/^Bulk edit/i.test(optTxt)) {
                                bulkSel.remove(bi);
                            }
                        }
                    });

                    // Build structured Filter Bento Panel
                    var filterPanel = document.createElement('div');
                    filterPanel.className = 'lx-prd-filter-panel';

                    var labelMap = {
                        'product_cat': 'Danh mục',
                        'product_type': 'Loại SP',
                        'stock_status': 'Tồn kho',
                        'catalog_visibility': 'Hiển thị',
                        'seo_filter': 'Điểm SEO',
                        'readability_filter': 'Độ dễ đọc',
                        'product_brand': 'Thương hiệu'
                    };

                    var submitBtn = null;
                    filterBoxes.forEach(function(box) {
                        var selects = Array.prototype.slice.call(box.querySelectorAll('select'));
                        selects.forEach(function(sel) {
                            // Auto-hide empty brand dropdown (only 1 placeholder option)
                            if (sel.id === 'product_brand' && sel.options.length <= 1) {
                                sel.style.display = 'none';
                                return;
                            }
                            // Fix truncated / English option labels (match by id OR name)
                            var fKey = sel.name || sel.id || '';
                            if (sel.options.length > 0) {
                                var firstOpt = sel.options[0];
                                if (fKey === 'stock_status' || sel.id === 'stock_status') { firstOpt.text = 'Tất cả tồn kho'; }
                                else if (fKey === 'catalog_visibility' || sel.id === 'catalog_visibility') { firstOpt.text = 'Tất cả hiển thị'; }
                                else if (fKey === 'product_type' || sel.id === 'dropdown_product_type') { firstOpt.text = 'Tất cả loại SP'; }
                                else if (fKey === 'seo_filter' || sel.id === 'wpseo-filter') { firstOpt.text = 'Tất cả điểm SEO'; }
                                else if (fKey === 'readability_filter' || sel.id === 'wpseo-readability-filter') { firstOpt.text = 'Tất cả độ đọc'; }
                            }
                            for (var oi = 0; oi < sel.options.length; oi++) {
                                if (sel.options[oi].text && sel.options[oi].text.indexOf('Not analyzed') !== -1) {
                                    sel.options[oi].text = sel.options[oi].text.replace('Not analyzed', 'Chưa phân tích');
                                }
                            }

                            var field = document.createElement('div');
                            field.className = 'lx-prd-filter-field';
                            var lbl = document.createElement('label');
                            lbl.className = 'lx-prd-filter-label';
                            if (sel.id) {
                                lbl.setAttribute('for', sel.id);
                            }
                            lbl.textContent = labelMap[sel.name] || labelMap[sel.id] || 'Lọc';
                            field.appendChild(lbl);
                            field.appendChild(sel);
                            filterPanel.appendChild(field);
                        });
                        var sub = box.querySelector('input[type="submit"], #post-query-submit');
                        if (sub) {
                            sub.value = 'Áp dụng lọc';
                            submitBtn = sub;
                        }
                        box.style.display = 'none';
                    });

                    if (submitBtn) {
                        filterPanel.appendChild(submitBtn);
                    }
                    if (hasActiveFilter) {
                        var resetLink = document.createElement('a');
                        resetLink.href = resetUrl;
                        resetLink.className = 'lx-prd-reset-btn';
                        resetLink.innerHTML = '<span class="dashicons dashicons-no-alt"></span><span>Xóa lọc</span>';
                        filterPanel.appendChild(resetLink);
                    }

                    // Build clean Bulk Actions (left) + Pagination/Count (right) row
                    var bpRow = document.createElement('div');
                    bpRow.className = 'lx-prd-bulk-page-row';
                    if (bulkBox) { bpRow.appendChild(bulkBox); }
                    if (pagesBox) { bpRow.appendChild(pagesBox); }

                    topNav.insertBefore(filterPanel, topNav.firstChild);
                    topNav.appendChild(bpRow);
                }

                // 4. Wrap table in horizontal scroll container
                var table = form.querySelector('table.wp-list-table');
                if (table && !table.parentNode.classList.contains('lx-prd-table-scroll')) {
                    var scroller = document.createElement('div');
                    scroller.className = 'lx-prd-table-scroll';
                    table.parentNode.insertBefore(scroller, table);
                    scroller.appendChild(table);
                }

                // 5. Enrich Name cell cleanly (strip raw pipe "|" inside .id span, surface Biến thể & SKU badges from inline WC data)
                if (table) {
                    table.querySelectorAll('tbody tr').forEach(function(tr) {
                        var idSpan = tr.querySelector('.row-actions > span.id');
                        if (idSpan) {
                            idSpan.textContent = (idSpan.textContent || '').replace(/\s*\|\s*$/, '').replace(/^ID:\s*/i, '#');
                        }
                        var strongEl = tr.querySelector('th.column-name > strong');
                        var inlineWc = tr.querySelector('div[id^="woocommerce_inline_"]');
                        if (strongEl && inlineWc && !strongEl.querySelector('.lx-prd-inline-meta')) {
                            var pTypeEl = inlineWc.querySelector('.product_type');
                            var skuEl = inlineWc.querySelector('.sku');
                            var pType = pTypeEl ? (pTypeEl.textContent || '').trim() : '';
                            var sku = skuEl ? (skuEl.textContent || '').trim() : '';
                            if (pType === 'variable') {
                                var vBadge = document.createElement('span');
                                vBadge.className = 'lx-prd-inline-meta is-var';
                                vBadge.textContent = 'Biến thể';
                                strongEl.appendChild(vBadge);
                            }
                            if (sku) {
                                var sBadge = document.createElement('span');
                                sBadge.className = 'lx-prd-inline-meta is-sku';
                                sBadge.textContent = 'SKU: ' + sku;
                                strongEl.appendChild(sBadge);
                            }
                        }
                    });
                }
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', mountProductsUX);
            } else {
                mountProductsUX();
            }
        })();
        </script>
        <?php
    }

    /**
     * Render "Back to Products Dashboard" button on Product Edit / New screen,
     * and "Mở Modern Dashboard" toggle button when in Classic mode.
     */
    public function render_edit_back_button()
    {
        if (!$this->is_product_edit_screen() || !current_user_can('edit_products')) {
            return;
        }

        $back_url = admin_url('edit.php?post_type=product');
        $referer  = wp_get_referer();
        if ($referer && strpos($referer, 'post_type=product') !== false && strpos($referer, 'action=edit') === false) {
            $back_url = $referer;
        }
        ?>
        <style id="lx-prd-edit-back-css">
            .lx-prd-edit-back-btn {
                display: inline-flex;
                align-items: center;
                gap: 4px;
                margin-left: 8px;
                padding: 5px 12px;
                border: 1px solid #cbd5e1;
                border-radius: 6px;
                background: #ffffff;
                color: #0f2b48;
                font-size: 12.5px;
                font-weight: 600;
                line-height: 1.4;
                text-decoration: none;
                vertical-align: middle;
                position: relative;
                top: -3px;
                transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
            }
            .lx-prd-edit-back-btn:hover {
                background: #f1f5f9;
                border-color: #94a3b8;
                color: #1D3F78;
            }
            .lx-prd-edit-back-btn .dashicons {
                font-size: 15px;
                width: 15px;
                height: 15px;
                line-height: 15px;
                margin: 0;
            }
        </style>
        <a href="<?php echo self::esc($back_url); ?>" id="lx-prd-edit-back-btn" class="lx-prd-edit-back-btn">
            <span class="dashicons dashicons-arrow-left-alt2"></span>
            <span><?php echo self::esc(__('Quay lại danh sách sản phẩm', 'lx-landing')); ?></span>
        </a>
        <script>
        (function() {
            var btn = document.getElementById('lx-prd-edit-back-btn');
            var wrap = document.querySelector('#wpbody-content > .wrap');
            if (!btn || !wrap) {
                return;
            }
            var anchor = wrap.querySelector(':scope > a.page-title-action') || wrap.querySelector(':scope > h1.wp-heading-inline');
            if (anchor && anchor.parentNode) {
                anchor.parentNode.insertBefore(btn, anchor.nextSibling);
            }
        })();
        </script>
        <?php
    }

    /**
     * Enqueue CSS on native Products List screen.
     */
    public function enqueue_assets()
    {
        if (!$this->is_products_list_screen() || !current_user_can('edit_products')) {
            return;
        }

        $css_path = LX_KIT_PRO_PATH . 'assets/css/admin-products.css';
        $css_ver  = file_exists($css_path) ? (string) filemtime($css_path) : '1.0.0';

        if (file_exists($css_path)) {
            wp_enqueue_style('lx-admin-products-font', 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap', array(), null);
            wp_enqueue_style('lx-admin-products', LX_KIT_PRO_URL . 'assets/css/admin-products.css?t=' . $css_ver, array('lx-admin-products-font'), null);
        }
    }

    /**
     * Get default user preferences for Products Dashboard.
     *
     * @return array
     */
    private function get_default_user_prefs()
    {
        return array(
            'viewMode'     => 'list',
            'perPage'      => 20,
            'savedFilters' => array(),
        );
    }

    /**
     * Load sanitized user preferences from user_meta.
     *
     * @return array
     */
    private function get_user_prefs()
    {
        $defaults = $this->get_default_user_prefs();
        $user_id  = get_current_user_id();
        if (!$user_id) {
            return $defaults;
        }

        $saved = get_user_meta($user_id, 'lx_prd_user_prefs', true);
        if (!is_array($saved)) {
            return $defaults;
        }

        $prefs = $defaults;
        if (isset($saved['viewMode']) && in_array($saved['viewMode'], array('list', 'grid'), true)) {
            $prefs['viewMode'] = $saved['viewMode'];
        }
        if (isset($saved['perPage'])) {
            $pp = absint($saved['perPage']);
            if (in_array($pp, array(10, 20, 50, 100), true)) {
                $prefs['perPage'] = $pp;
            }
        }
        if (!empty($saved['savedFilters']) && is_array($saved['savedFilters'])) {
            $prefs['savedFilters'] = array_values($saved['savedFilters']);
        }

        return $prefs;
    }

    /**
     * Get hierarchical flat list of terms for a taxonomy.
     *
     * @param string $taxonomy Taxonomy name.
     * @return array
     */
    private function get_hierarchical_terms($taxonomy)
    {
        if (!taxonomy_exists($taxonomy)) {
            return array();
        }

        $terms = get_terms(array(
            'taxonomy'   => $taxonomy,
            'hide_empty' => false,
            'orderby'    => 'name',
            'order'      => 'ASC',
        ));

        if (is_wp_error($terms) || empty($terms)) {
            return array();
        }

        $by_parent = array();
        foreach ($terms as $t) {
            $by_parent[(int) $t->parent][] = $t;
        }

        $flat = array();
        $walk = function ($parent_id, $depth) use (&$walk, &$by_parent, &$flat) {
            if (empty($by_parent[$parent_id])) {
                return;
            }
            foreach ($by_parent[$parent_id] as $term) {
                $flat[] = array(
                    'id'     => (int) $term->term_id,
                    'name'   => html_entity_decode($term->name, ENT_QUOTES, 'UTF-8'),
                    'parent' => (int) $term->parent,
                    'depth'  => $depth,
                    'count'  => (int) $term->count,
                );
                $walk((int) $term->term_id, $depth + 1);
            }
        };
        $walk(0, 0);

        return $flat;
    }

    /**
     * Get enabled WooCommerce payment gateways + POS cash option.
     *
     * @return array
     */
    private function get_payment_options()
    {
        $options = array(
            array('id' => 'pos_cash', 'title' => __('Tiền mặt tại quầy (POS)', 'lx-landing')),
            array('id' => 'cod', 'title' => __('Thanh toán khi nhận hàng (COD)', 'lx-landing')),
            array('id' => 'bacs', 'title' => __('Chuyển khoản ngân hàng', 'lx-landing')),
        );

        if (function_exists('WC') && WC()->payment_gateways()) {
            $gateways = WC()->payment_gateways->get_available_payment_gateways();
            if (!empty($gateways)) {
                $existing_ids = array('pos_cash');
                $custom_list  = array($options[0]);
                foreach ($gateways as $gw_id => $gw) {
                    $existing_ids[] = $gw_id;
                    $custom_list[] = array(
                        'id'    => $gw_id,
                        'title' => wp_strip_all_tags($gw->get_title()),
                    );
                }
                return $custom_list;
            }
        }

        return $options;
    }

    /**
     * Get global WooCommerce low stock threshold.
     *
     * @return int
     */
    private function get_global_low_stock_threshold()
    {
        $val = (int) get_option('woocommerce_notify_low_stock_amount', 2);
        return max(1, $val);
    }

    /**
     * Compute 6 quick KPI stats directly via optimized SQL.
     *
     * @return array
     */
    public function get_kpi_stats()
    {
        global $wpdb;

        $posts_tbl  = $wpdb->posts;
        $lookup_tbl = $wpdb->prefix . 'wc_product_meta_lookup';
        $meta_tbl   = $wpdb->postmeta;
        $threshold  = $this->get_global_low_stock_threshold();

        // Status breakdown (non-trash + trash)
        $status_rows = $wpdb->get_results(
            "SELECT post_status, COUNT(*) AS cnt
             FROM {$posts_tbl}
             WHERE post_type = 'product'
               AND post_status IN ('publish','draft','pending','private','future','trash')
             GROUP BY post_status"
        );

        $counts = array(
            'publish' => 0,
            'draft'   => 0,
            'pending' => 0,
            'private' => 0,
            'future'  => 0,
            'trash'   => 0,
        );
        if (is_array($status_rows)) {
            foreach ($status_rows as $row) {
                if (isset($counts[$row->post_status])) {
                    $counts[$row->post_status] = (int) $row->cnt;
                }
            }
        }

        $total_active = $counts['publish'] + $counts['draft'] + $counts['pending'] + $counts['private'] + $counts['future'];

        // Stock & Sale stats from wc_product_meta_lookup (accurate for active non-trash products)
        $stock_row = $wpdb->get_row($wpdb->prepare(
            "SELECT
                SUM(CASE WHEN l.stock_status = 'outofstock' THEN 1 ELSE 0 END) AS outofstock_cnt,
                SUM(CASE WHEN l.onsale = 1 THEN 1 ELSE 0 END) AS onsale_cnt,
                SUM(CASE WHEN l.stock_status = 'instock'
                          AND l.stock_quantity IS NOT NULL
                          AND l.stock_quantity > 0
                          AND l.stock_quantity <= COALESCE(NULLIF((SELECT CAST(pm_lsa.meta_value AS SIGNED) FROM {$meta_tbl} pm_lsa WHERE pm_lsa.post_id = p.ID AND pm_lsa.meta_key = '_low_stock_amount' LIMIT 1), 0), %d)
                     THEN 1 ELSE 0 END) AS low_stock_cnt
             FROM {$posts_tbl} p
             INNER JOIN {$lookup_tbl} l ON l.product_id = p.ID
             WHERE p.post_type = 'product'
               AND p.post_status IN ('publish','draft','pending','private','future')",
            $threshold
        ));

        $views_stats = function_exists('lx_get_product_views_stats') ? lx_get_product_views_stats() : array(
            'total_products'   => $total_active,
            'total_views'      => 0,
            'viewed_products'  => 0,
            'avg_views'        => 0,
            'views_today'      => 0,
            'views_7d'         => 0,
            'views_this_month' => 0,
            'views_prev_month' => 0,
            'month_diff'       => 0,
            'month_trend'      => 'flat',
            'month_badge'      => '0%',
            'top_product'      => null,
        );

        return array(
            'total'            => $total_active,
            'publish'          => $counts['publish'],
            'draft'            => $counts['draft'],
            'pending'          => $counts['pending'],
            'private'          => $counts['private'],
            'trash'            => $counts['trash'],
            'low_stock'        => $stock_row ? (int) $stock_row->low_stock_cnt : 0,
            'outofstock'       => $stock_row ? (int) $stock_row->outofstock_cnt : 0,
            'on_sale'          => count($this->get_on_sale_parent_ids()),
            'total_views'      => (int) $views_stats['total_views'],
            'viewed_products'  => (int) $views_stats['viewed_products'],
            'avg_views'        => (float) $views_stats['avg_views'],
            'views_today'      => (int) $views_stats['views_today'],
            'views_7d'         => (int) $views_stats['views_7d'],
            'views_this_month' => (int) $views_stats['views_this_month'],
            'views_prev_month' => (int) $views_stats['views_prev_month'],
            'month_trend'      => (string) $views_stats['month_trend'],
            'month_badge'      => (string) $views_stats['month_badge'],
            'top_product'      => $views_stats['top_product'],
        );
    }

    /**
     * Sanitize incoming filter parameters from request or initial load.
     *
     * @param array $raw Raw input parameters.
     * @return array
     */
    private function sanitize_query_params($raw)
    {
        $prefs = $this->get_user_prefs();

        $per_page = isset($raw['per_page']) ? absint($raw['per_page']) : $prefs['perPage'];
        if (!in_array($per_page, array(10, 20, 50, 100), true)) {
            $per_page = 20;
        }

        $allowed_orderby = array('modified', 'date', 'title', 'sku', 'price', 'sale_price', 'stock', 'views', 'total_sales', 'id');
        $orderby = isset($raw['orderby']) ? sanitize_key($raw['orderby']) : 'modified';
        if (!in_array($orderby, $allowed_orderby, true)) {
            $orderby = 'modified';
        }

        $order = isset($raw['order']) ? strtoupper(sanitize_key($raw['order'])) : 'DESC';
        if (!in_array($order, array('ASC', 'DESC'), true)) {
            $order = 'DESC';
        }

        $status = isset($raw['status']) ? sanitize_key($raw['status']) : 'all';
        if (!in_array($status, array('all', 'publish', 'draft', 'pending', 'private', 'future', 'trash'), true)) {
            $status = 'all';
        }

        $stock_state = isset($raw['stock_state']) ? sanitize_key($raw['stock_state']) : 'all';
        if (!in_array($stock_state, array('all', 'instock', 'low_stock', 'outofstock', 'onbackorder'), true)) {
            $stock_state = 'all';
        }

        $featured = isset($raw['featured']) ? sanitize_text_field(wp_unslash($raw['featured'])) : '';
        if (!in_array($featured, array('', '1', '0'), true)) {
            $featured = '';
        }

        $on_sale = isset($raw['on_sale']) ? sanitize_text_field(wp_unslash($raw['on_sale'])) : '';
        if (!in_array($on_sale, array('', '1', '0'), true)) {
            $on_sale = '';
        }

        $filter_logic = isset($raw['filter_logic']) ? strtoupper(sanitize_key($raw['filter_logic'])) : 'AND';
        if (!in_array($filter_logic, array('AND', 'OR'), true)) {
            $filter_logic = 'AND';
        }

        $category = isset($raw['category']) ? absint($raw['category']) : 0;
        $brand    = isset($raw['brand']) ? absint($raw['brand']) : 0;

        $product_type = isset($raw['product_type']) ? sanitize_key($raw['product_type']) : '';
        $valid_types  = array_keys(wc_get_product_types());
        if ($product_type !== '' && !in_array($product_type, $valid_types, true)) {
            $product_type = '';
        }

        $has_image = isset($raw['has_image']) ? sanitize_key($raw['has_image']) : '';
        if (!in_array($has_image, array('', 'yes', 'no'), true)) {
            $has_image = '';
        }

        $has_desc = isset($raw['has_desc']) ? sanitize_key($raw['has_desc']) : '';
        if (!in_array($has_desc, array('', 'yes', 'no'), true)) {
            $has_desc = '';
        }

        $has_sku = isset($raw['has_sku']) ? sanitize_key($raw['has_sku']) : '';
        if (!in_array($has_sku, array('', 'yes', 'no'), true)) {
            $has_sku = '';
        }

        $price_min = (isset($raw['price_min']) && $raw['price_min'] !== '') ? (string) floatval($raw['price_min']) : '';
        $price_max = (isset($raw['price_max']) && $raw['price_max'] !== '') ? (string) floatval($raw['price_max']) : '';
        $stock_min = (isset($raw['stock_min']) && $raw['stock_min'] !== '') ? (string) intval($raw['stock_min']) : '';
        $stock_max = (isset($raw['stock_max']) && $raw['stock_max'] !== '') ? (string) intval($raw['stock_max']) : '';

        $date_regex = '/^\d{4}-\d{2}-\d{2}$/';
        $created_from  = (isset($raw['created_from']) && preg_match($date_regex, $raw['created_from'])) ? $raw['created_from'] : '';
        $created_to    = (isset($raw['created_to']) && preg_match($date_regex, $raw['created_to'])) ? $raw['created_to'] : '';
        $modified_from = (isset($raw['modified_from']) && preg_match($date_regex, $raw['modified_from'])) ? $raw['modified_from'] : '';
        $modified_to   = (isset($raw['modified_to']) && preg_match($date_regex, $raw['modified_to'])) ? $raw['modified_to'] : '';

        $search = isset($raw['search']) ? trim(sanitize_text_field(wp_unslash($raw['search']))) : '';

        return array(
            'page'          => max(1, isset($raw['page']) ? absint($raw['page']) : 1),
            'per_page'      => $per_page,
            'orderby'       => $orderby,
            'order'         => $order,
            'search'        => $search,
            'status'        => $status,
            'stock_state'   => $stock_state,
            'featured'      => $featured,
            'on_sale'       => $on_sale,
            'filter_logic'  => $filter_logic,
            'category'      => $category,
            'brand'         => $brand,
            'product_type'  => $product_type,
            'price_min'     => $price_min,
            'price_max'     => $price_max,
            'stock_min'     => $stock_min,
            'stock_max'     => $stock_max,
            'has_image'     => $has_image,
            'has_desc'      => $has_desc,
            'has_sku'       => $has_sku,
            'created_from'  => $created_from,
            'created_to'    => $created_to,
            'modified_from' => $modified_from,
            'modified_to'   => $modified_to,
        );
    }

    /**
     * Server-side paginated product query compatible with HPOS, WC Lookup Table,
     * Polylang, and complex AND/OR filter combinations.
     *
     * @param array $raw_params Filter & pagination params.
     * @return array
     */
    public function query_products($raw_params = array())
    {
        $params = $this->sanitize_query_params($raw_params);

        $post_status = $params['status'] === 'all'
            ? array('publish', 'draft', 'pending', 'private', 'future')
            : array($params['status']);

        $query_args = array(
            'post_type'      => 'product',
            'post_status'    => $post_status,
            'posts_per_page' => $params['per_page'],
            'paged'          => $params['page'],
            'no_found_rows'  => false,
            'fields'         => 'ids',
        );

        // Respect Polylang active admin language if present
        if (function_exists('pll_current_language')) {
            $lang = isset($_REQUEST['lang']) ? sanitize_key(wp_unslash($_REQUEST['lang'])) : '';
            if ($lang !== '' && $lang !== 'all') {
                $query_args['lang'] = $lang;
            }
        }

        // Attach temporary posts_clauses filter strictly scoped to this query
        $this->active_query_context = $params;
        add_filter('posts_clauses', array($this, 'filter_product_query_clauses'), 99, 2);
        $wp_query = new WP_Query($query_args);
        remove_filter('posts_clauses', array($this, 'filter_product_query_clauses'), 99);
        $this->active_query_context = null;

        $product_ids = !empty($wp_query->posts) ? array_map('absint', $wp_query->posts) : array();
        $total       = (int) $wp_query->found_posts;
        $total_pages = max(1, (int) $wp_query->max_num_pages);

        // Prime term & meta caches in batch for fast rendering of 20-100 rows
        if (!empty($product_ids)) {
            _prime_post_caches($product_ids, true, true);
        }

        $items = array();
        foreach ($product_ids as $pid) {
            $product = wc_get_product($pid);
            if ($product && ($product instanceof WC_Product)) {
                $items[] = $this->format_product_row($product);
            }
        }

        return array(
            'items'      => $items,
            'total'      => $total,
            'page'       => $params['page'],
            'perPage'    => $params['per_page'],
            'totalPages' => $total_pages,
            'query'      => $params,
        );
    }

    /**
     * Build SQL JOIN, WHERE, GROUPBY, ORDERBY clauses for advanced product filtering & sorting.
     *
     * @param array    $clauses SQL clauses.
     * @param WP_Query $query   Query object.
     * @return array
     */
    public function filter_product_query_clauses($clauses, $query)
    {
        if ($this->active_query_context === null || $query->get('post_type') !== 'product') {
            return $clauses;
        }

        global $wpdb;
        $p          = $this->active_query_context;
        $posts_tbl  = $wpdb->posts;
        $lookup_tbl = $wpdb->prefix . 'wc_product_meta_lookup';
        $meta_tbl   = $wpdb->postmeta;
        $tr_tbl     = $wpdb->term_relationships;
        $tt_tbl     = $wpdb->term_taxonomy;
        $t_tbl      = $wpdb->terms;
        $threshold  = $this->get_global_low_stock_threshold();

        // Join lookup table once
        if (strpos($clauses['join'], $lookup_tbl) === false) {
            $clauses['join'] .= " LEFT JOIN {$lookup_tbl} lx_pml ON lx_pml.product_id = {$posts_tbl}.ID ";
        }

        // 1. Primary Search (Name, SKU, Product ID, Barcode/GTIN, Description, Variation SKU/Barcode)
        if ($p['search'] !== '') {
            $raw_search = $p['search'];
            $like       = '%' . $wpdb->esc_like($raw_search) . '%';
            $search_ors = array(
                $wpdb->prepare("{$posts_tbl}.post_title LIKE %s", $like),
                $wpdb->prepare("{$posts_tbl}.post_excerpt LIKE %s", $like),
                $wpdb->prepare("{$posts_tbl}.post_content LIKE %s", $like),
                $wpdb->prepare("lx_pml.sku LIKE %s", $like),
                $wpdb->prepare("lx_pml.global_unique_id LIKE %s", $like),
                $wpdb->prepare(
                    "EXISTS (SELECT 1 FROM {$meta_tbl} lx_bm WHERE lx_bm.post_id = {$posts_tbl}.ID AND lx_bm.meta_key IN ('_barcode','_ean','_gtin','_upc') AND lx_bm.meta_value LIKE %s)",
                    $like
                ),
                $wpdb->prepare(
                    "EXISTS (
                        SELECT 1 FROM {$posts_tbl} lx_var
                        INNER JOIN {$lookup_tbl} lx_vpml ON lx_vpml.product_id = lx_var.ID
                        WHERE lx_var.post_parent = {$posts_tbl}.ID
                          AND lx_var.post_type = 'product_variation'
                          AND (lx_vpml.sku LIKE %s OR lx_vpml.global_unique_id LIKE %s)
                    )",
                    $like,
                    $like
                ),
            );

            $numeric_id = ltrim($raw_search, '# ');
            if (ctype_digit($numeric_id) && (int) $numeric_id > 0) {
                $search_ors[] = $wpdb->prepare("{$posts_tbl}.ID = %d", (int) $numeric_id);
            }

            $clauses['where'] .= ' AND (' . implode(' OR ', $search_ors) . ') ';
        }

        // 2. Stock State Filter
        if ($p['stock_state'] === 'instock') {
            $clauses['where'] .= " AND lx_pml.stock_status = 'instock' ";
        } elseif ($p['stock_state'] === 'outofstock') {
            $clauses['where'] .= " AND lx_pml.stock_status = 'outofstock' ";
        } elseif ($p['stock_state'] === 'onbackorder') {
            $clauses['where'] .= " AND lx_pml.stock_status = 'onbackorder' ";
        } elseif ($p['stock_state'] === 'low_stock') {
            $clauses['where'] .= $wpdb->prepare(
                " AND lx_pml.stock_status = 'instock'
                  AND lx_pml.stock_quantity IS NOT NULL
                  AND lx_pml.stock_quantity > 0
                  AND lx_pml.stock_quantity <= COALESCE(NULLIF((SELECT CAST(lx_pm_lsa.meta_value AS SIGNED) FROM {$meta_tbl} lx_pm_lsa WHERE lx_pm_lsa.post_id = {$posts_tbl}.ID AND lx_pm_lsa.meta_key = '_low_stock_amount' LIMIT 1), 0), %d) ",
                $threshold
            );
        }

        // 3. Featured Filter
        if ($p['featured'] === '1' || $p['featured'] === '0') {
            $feat_sql = "EXISTS (
                SELECT 1 FROM {$tr_tbl} lx_ftr
                INNER JOIN {$tt_tbl} lx_ftt ON lx_ftt.term_taxonomy_id = lx_ftr.term_taxonomy_id AND lx_ftt.taxonomy = 'product_visibility'
                INNER JOIN {$t_tbl} lx_ft ON lx_ft.term_id = lx_ftt.term_id AND lx_ft.slug = 'featured'
                WHERE lx_ftr.object_id = {$posts_tbl}.ID
            )";
            $clauses['where'] .= ($p['featured'] === '1') ? " AND {$feat_sql} " : " AND NOT {$feat_sql} ";
        }

        // 4. On Sale Filter
        if ($p['on_sale'] === '1') {
            $clauses['where'] .= ' AND lx_pml.onsale = 1 ';
        } elseif ($p['on_sale'] === '0') {
            $clauses['where'] .= ' AND (lx_pml.onsale = 0 OR lx_pml.onsale IS NULL) ';
        }

        // 5. Combinable Product Info Filters (AND / OR)
        $info_conds = array();

        if ($p['category'] > 0) {
            $cat_ids = get_term_children($p['category'], 'product_cat');
            if (is_wp_error($cat_ids) || !is_array($cat_ids)) {
                $cat_ids = array();
            }
            $cat_ids[] = $p['category'];
            $cat_ids   = array_values(array_unique(array_map('absint', $cat_ids)));
            $cat_in    = implode(',', $cat_ids);
            $info_conds[] = "EXISTS (
                SELECT 1 FROM {$tr_tbl} lx_ctr
                INNER JOIN {$tt_tbl} lx_ctt ON lx_ctt.term_taxonomy_id = lx_ctr.term_taxonomy_id AND lx_ctt.taxonomy = 'product_cat'
                WHERE lx_ctr.object_id = {$posts_tbl}.ID AND lx_ctt.term_id IN ({$cat_in})
            )";
        }

        if ($p['brand'] > 0 && taxonomy_exists('product_brand')) {
            $brand_ids = get_term_children($p['brand'], 'product_brand');
            if (is_wp_error($brand_ids) || !is_array($brand_ids)) {
                $brand_ids = array();
            }
            $brand_ids[] = $p['brand'];
            $brand_ids   = array_values(array_unique(array_map('absint', $brand_ids)));
            $brand_in    = implode(',', $brand_ids);
            $info_conds[] = "EXISTS (
                SELECT 1 FROM {$tr_tbl} lx_btr
                INNER JOIN {$tt_tbl} lx_btt ON lx_btt.term_taxonomy_id = lx_btr.term_taxonomy_id AND lx_btt.taxonomy = 'product_brand'
                WHERE lx_btr.object_id = {$posts_tbl}.ID AND lx_btt.term_id IN ({$brand_in})
            )";
        }

        if ($p['product_type'] !== '') {
            $info_conds[] = $wpdb->prepare(
                "EXISTS (
                    SELECT 1 FROM {$tr_tbl} lx_ttr
                    INNER JOIN {$tt_tbl} lx_ttt ON lx_ttt.term_taxonomy_id = lx_ttr.term_taxonomy_id AND lx_ttt.taxonomy = 'product_type'
                    INNER JOIN {$t_tbl} lx_tt ON lx_tt.term_id = lx_ttt.term_id AND lx_tt.slug = %s
                    WHERE lx_ttr.object_id = {$posts_tbl}.ID
                )",
                $p['product_type']
            );
        }

        if ($p['price_min'] !== '' || $p['price_max'] !== '') {
            $price_parts = array();
            if ($p['price_min'] !== '') {
                $price_parts[] = $wpdb->prepare('lx_pml.max_price >= %f', (float) $p['price_min']);
            }
            if ($p['price_max'] !== '') {
                $price_parts[] = $wpdb->prepare('lx_pml.min_price <= %f', (float) $p['price_max']);
            }
            if (!empty($price_parts)) {
                $info_conds[] = '(' . implode(' AND ', $price_parts) . ')';
            }
        }

        if ($p['stock_min'] !== '' || $p['stock_max'] !== '') {
            $stock_parts = array('lx_pml.stock_quantity IS NOT NULL');
            if ($p['stock_min'] !== '') {
                $stock_parts[] = $wpdb->prepare('lx_pml.stock_quantity >= %d', (int) $p['stock_min']);
            }
            if ($p['stock_max'] !== '') {
                $stock_parts[] = $wpdb->prepare('lx_pml.stock_quantity <= %d', (int) $p['stock_max']);
            }
            $info_conds[] = '(' . implode(' AND ', $stock_parts) . ')';
        }

        if ($p['has_image'] === 'yes') {
            $info_conds[] = "EXISTS (SELECT 1 FROM {$meta_tbl} lx_img WHERE lx_img.post_id = {$posts_tbl}.ID AND lx_img.meta_key = '_thumbnail_id' AND lx_img.meta_value <> '' AND lx_img.meta_value <> '0')";
        } elseif ($p['has_image'] === 'no') {
            $info_conds[] = "NOT EXISTS (SELECT 1 FROM {$meta_tbl} lx_img WHERE lx_img.post_id = {$posts_tbl}.ID AND lx_img.meta_key = '_thumbnail_id' AND lx_img.meta_value <> '' AND lx_img.meta_value <> '0')";
        }

        if ($p['has_desc'] === 'yes') {
            $info_conds[] = "(TRIM({$posts_tbl}.post_content) <> '' OR TRIM({$posts_tbl}.post_excerpt) <> '')";
        } elseif ($p['has_desc'] === 'no') {
            $info_conds[] = "(TRIM({$posts_tbl}.post_content) = '' AND TRIM({$posts_tbl}.post_excerpt) = '')";
        }

        if ($p['has_sku'] === 'yes') {
            $info_conds[] = "(lx_pml.sku IS NOT NULL AND TRIM(lx_pml.sku) <> '')";
        } elseif ($p['has_sku'] === 'no') {
            $info_conds[] = "(lx_pml.sku IS NULL OR TRIM(lx_pml.sku) = '')";
        }

        if ($p['created_from'] !== '' || $p['created_to'] !== '') {
            $c_parts = array();
            if ($p['created_from'] !== '') {
                $c_parts[] = $wpdb->prepare("{$posts_tbl}.post_date >= %s", $p['created_from'] . ' 00:00:00');
            }
            if ($p['created_to'] !== '') {
                $c_parts[] = $wpdb->prepare("{$posts_tbl}.post_date <= %s", $p['created_to'] . ' 23:59:59');
            }
            if (!empty($c_parts)) {
                $info_conds[] = '(' . implode(' AND ', $c_parts) . ')';
            }
        }

        if ($p['modified_from'] !== '' || $p['modified_to'] !== '') {
            $m_parts = array();
            if ($p['modified_from'] !== '') {
                $m_parts[] = $wpdb->prepare("{$posts_tbl}.post_modified >= %s", $p['modified_from'] . ' 00:00:00');
            }
            if ($p['modified_to'] !== '') {
                $m_parts[] = $wpdb->prepare("{$posts_tbl}.post_modified <= %s", $p['modified_to'] . ' 23:59:59');
            }
            if (!empty($m_parts)) {
                $info_conds[] = '(' . implode(' AND ', $m_parts) . ')';
            }
        }

        if (!empty($info_conds)) {
            $glue = ($p['filter_logic'] === 'OR') ? ' OR ' : ' AND ';
            $clauses['where'] .= ' AND (' . implode($glue, $info_conds) . ') ';
        }

        // 6. Sorting
        $dir = ($p['order'] === 'ASC') ? 'ASC' : 'DESC';
        switch ($p['orderby']) {
            case 'title':
                $clauses['orderby'] = "{$posts_tbl}.post_title {$dir}, {$posts_tbl}.ID DESC";
                break;
            case 'id':
                $clauses['orderby'] = "{$posts_tbl}.ID {$dir}";
                break;
            case 'date':
                $clauses['orderby'] = "{$posts_tbl}.post_date {$dir}, {$posts_tbl}.ID DESC";
                break;
            case 'sku':
                $clauses['orderby'] = "lx_pml.sku {$dir}, {$posts_tbl}.ID DESC";
                break;
            case 'price':
                $clauses['orderby'] = "COALESCE(lx_pml.min_price, 0) {$dir}, {$posts_tbl}.ID DESC";
                break;
            case 'sale_price':
                $clauses['orderby'] = "COALESCE((SELECT CAST(NULLIF(lx_pm_sp.meta_value, '') AS DECIMAL(19,4)) FROM {$meta_tbl} lx_pm_sp WHERE lx_pm_sp.post_id = {$posts_tbl}.ID AND lx_pm_sp.meta_key = '_sale_price' LIMIT 1), 0) {$dir}, {$posts_tbl}.ID DESC";
                break;
            case 'stock':
                $clauses['orderby'] = "COALESCE(lx_pml.stock_quantity, -1) {$dir}, {$posts_tbl}.ID DESC";
                break;
            case 'views':
                $clauses['orderby'] = "COALESCE((SELECT CAST(NULLIF(lx_pm_vw.meta_value, '') AS UNSIGNED) FROM {$meta_tbl} lx_pm_vw WHERE lx_pm_vw.post_id = {$posts_tbl}.ID AND lx_pm_vw.meta_key = 'lx_product_views' LIMIT 1), 0) {$dir}, {$posts_tbl}.ID DESC";
                break;
            case 'total_sales':
                $clauses['orderby'] = "COALESCE((SELECT CAST(NULLIF(lx_pm_ts.meta_value, '') AS UNSIGNED) FROM {$meta_tbl} lx_pm_ts WHERE lx_pm_ts.post_id = {$posts_tbl}.ID AND lx_pm_ts.meta_key = 'total_sales' LIMIT 1), lx_pml.total_sales, 0) {$dir}, {$posts_tbl}.ID DESC";
                break;
            case 'modified':
            default:
                $clauses['orderby'] = "{$posts_tbl}.post_modified {$dir}, {$posts_tbl}.ID DESC";
                break;
        }

        return $clauses;
    }

    /**
     * Format money plain text cleanly.
     *
     * @param float|string $amount Amount.
     * @return string
     */
    private function format_money_plain($amount)
    {
        if ($amount === '' || $amount === null) {
            return '';
        }
        return html_entity_decode(wp_strip_all_tags(wc_price((float) $amount)), ENT_QUOTES, 'UTF-8');
    }

    /**
     * Read product barcode via WC CRUD global_unique_id or fallback barcode meta.
     *
     * @param WC_Product $product Product instance.
     * @return string
     */
    private function get_product_barcode(WC_Product $product)
    {
        if (method_exists($product, 'get_global_unique_id')) {
            $guid = (string) $product->get_global_unique_id();
            if ($guid !== '') {
                return $guid;
            }
        }
        foreach (array('_barcode', '_ean', '_gtin', '_upc') as $key) {
            $val = (string) $product->get_meta($key);
            if ($val !== '') {
                return $val;
            }
        }
        return '';
    }

    /**
     * Format single WC_Product into clean lightweight JSON row DTO.
     *
     * @param WC_Product $product Product object.
     * @return array
     */
    private function format_product_row(WC_Product $product)
    {
        $id       = $product->get_id();
        $type     = $product->get_type();
        $is_var   = ($type === 'variable');
        $image_id = (int) $product->get_image_id();
        $thumb    = '';

        if ($image_id > 0) {
            $src = wp_get_attachment_image_src($image_id, 'thumbnail');
            if ($src && !empty($src[0])) {
                $thumb = $src[0];
            }
        }
        if ($thumb === '' && function_exists('wc_placeholder_img_src')) {
            $thumb = wc_placeholder_img_src('thumbnail');
        }

        $type_labels = array(
            'simple'   => __('Đơn giản', 'lx-landing'),
            'variable' => __('Biến thể', 'lx-landing'),
            'grouped'  => __('Nhóm', 'lx-landing'),
            'external' => __('Ngoài', 'lx-landing'),
        );
        $type_label = isset($type_labels[$type]) ? $type_labels[$type] : $type;

        $variation_count = 0;
        $min_price       = '';
        $max_price       = '';
        if ($is_var && method_exists($product, 'get_children')) {
            $children        = $product->get_children();
            $variation_count = is_array($children) ? count($children) : 0;
            $min_price       = (string) $product->get_variation_price('min', false);
            $max_price       = (string) $product->get_variation_price('max', false);
        }

        $regular_price = (string) $product->get_regular_price();
        $sale_price    = (string) $product->get_sale_price();
        $active_price  = (string) $product->get_price();
        $on_sale       = $product->is_on_sale();
        $sale_percent  = 0;

        if ($on_sale && !$is_var && (float) $regular_price > 0 && $sale_price !== '' && (float) $sale_price < (float) $regular_price) {
            $sale_percent = (int) round((((float) $regular_price - (float) $sale_price) / (float) $regular_price) * 100);
        }

        $price_display = '';
        if ($is_var) {
            if ($min_price !== '' && $max_price !== '') {
                $price_display = ($min_price === $max_price)
                    ? $this->format_money_plain($min_price)
                    : $this->format_money_plain($min_price) . ' – ' . $this->format_money_plain($max_price);
            } else {
                $price_display = __('Chưa đặt giá', 'lx-landing');
            }
        } else {
            $price_display = ($regular_price !== '') ? $this->format_money_plain($regular_price) : '';
        }

        // Stock calculations
        $manage_stock     = (bool) $product->get_manage_stock();
        $stock_qty        = $product->get_stock_quantity();
        $stock_status     = $product->get_stock_status();
        $low_threshold    = (int) $product->get_low_stock_amount();
        $effective_thresh = $low_threshold > 0 ? $low_threshold : $this->get_global_low_stock_threshold();

        $is_low_stock = false;
        if ($stock_status === 'instock' && $manage_stock && $stock_qty !== null && (int) $stock_qty > 0 && (int) $stock_qty <= $effective_thresh) {
            $is_low_stock = true;
        }

        if ($stock_status === 'outofstock') {
            $stock_badge = 'out-of-stock';
            $stock_label = __('Hết hàng', 'lx-landing');
        } elseif ($stock_status === 'onbackorder') {
            $stock_badge = 'backorder';
            $stock_label = $manage_stock && $stock_qty !== null
                ? __('Đặt trước', 'lx-landing') . ' (' . (int) $stock_qty . ')'
                : __('Đặt trước', 'lx-landing');
        } elseif ($is_low_stock) {
            $stock_badge = 'low-stock';
            $stock_label = __('Sắp hết', 'lx-landing') . ' · ' . (int) $stock_qty;
        } elseif ($manage_stock && $stock_qty !== null) {
            $stock_badge = 'in-stock';
            $stock_label = __('Còn hàng', 'lx-landing') . ' · ' . (int) $stock_qty;
        } else {
            $stock_badge = 'unlimited';
            $stock_label = __('Còn hàng', 'lx-landing');
        }

        // Categories & Brands
        $cat_ids    = $product->get_category_ids();
        $categories = array();
        if (!empty($cat_ids)) {
            $terms = get_terms(array(
                'taxonomy'   => 'product_cat',
                'include'    => $cat_ids,
                'hide_empty' => false,
            ));
            if (!is_wp_error($terms)) {
                foreach ($terms as $t) {
                    $categories[] = array(
                        'id'   => (int) $t->term_id,
                        'name' => html_entity_decode($t->name, ENT_QUOTES, 'UTF-8'),
                    );
                }
            }
        }

        $brand_ids = array();
        $brands    = array();
        if (taxonomy_exists('product_brand')) {
            $b_terms = wp_get_post_terms($id, 'product_brand');
            if (!is_wp_error($b_terms)) {
                foreach ($b_terms as $bt) {
                    $brand_ids[] = (int) $bt->term_id;
                    $brands[]    = array(
                        'id'   => (int) $bt->term_id,
                        'name' => html_entity_decode($bt->name, ENT_QUOTES, 'UTF-8'),
                    );
                }
            }
        }

        $status        = $product->get_status();
        $status_labels = array(
            'publish' => __('Đang bán', 'lx-landing'),
            'draft'   => __('Bản nháp', 'lx-landing'),
            'pending' => __('Chờ duyệt', 'lx-landing'),
            'private' => __('Riêng tư', 'lx-landing'),
            'future'  => __('Hẹn giờ', 'lx-landing'),
            'trash'   => __('Thùng rác', 'lx-landing'),
        );
        $status_label = isset($status_labels[$status]) ? $status_labels[$status] : $status;

        $tz           = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
        $date_mod     = $product->get_date_modified();
        $date_created = $product->get_date_created();

        $has_desc = (trim(wp_strip_all_tags($product->get_description())) !== '' || trim(wp_strip_all_tags($product->get_short_description())) !== '');

        return array(
            'id'              => $id,
            'name'            => html_entity_decode((string) $product->get_name(), ENT_QUOTES, 'UTF-8'),
            'sku'             => (string) $product->get_sku(),
            'barcode'         => $this->get_product_barcode($product),
            'type'            => $type,
            'typeLabel'       => $type_label,
            'isVariable'      => $is_var,
            'variationCount'  => $variation_count,
            'imageId'         => $image_id,
            'hasImage'        => $image_id > 0,
            'hasDesc'         => $has_desc,
            'thumbUrl'        => $thumb,
            'regularPrice'    => $regular_price,
            'regularPriceFmt' => $price_display,
            'salePrice'       => $sale_price,
            'salePriceFmt'    => ($sale_price !== '') ? $this->format_money_plain($sale_price) : '',
            'activePrice'     => $active_price,
            'activePriceFmt'  => ($active_price !== '') ? $this->format_money_plain($active_price) : '',
            'onSale'          => $on_sale,
            'salePercent'     => $sale_percent,
            'manageStock'     => $manage_stock,
            'stockQuantity'   => $stock_qty !== null ? (int) $stock_qty : null,
            'stockStatus'     => $stock_status,
            'stockLabel'      => $stock_label,
            'stockBadge'      => $stock_badge,
            'isInStock'       => (bool) $product->is_in_stock(),
            'isLowStock'      => $is_low_stock,
            'lowStockAmount'  => $low_threshold > 0 ? (string) $low_threshold : '',
            'totalSales'      => (int) $product->get_total_sales(),
            'views'           => function_exists('lx_get_product_views') ? lx_get_product_views($id) : 0,
            'categories'      => $categories,
            'categoryIds'     => array_map('intval', $cat_ids),
            'brands'          => $brands,
            'brandIds'        => $brand_ids,
            'status'          => $status,
            'statusLabel'     => $status_label,
            'featured'        => (bool) $product->get_featured(),
            'dateModified'    => $date_mod ? $date_mod->setTimezone($tz)->format('d/m/Y H:i') : '',
            'dateCreated'     => $date_created ? $date_created->setTimezone($tz)->format('d/m/Y H:i') : '',
            'editUrl'         => get_edit_post_link($id, 'raw'),
            'viewUrl'         => get_permalink($id),
            'canEdit'         => current_user_can('edit_post', $id),
            'canDelete'       => current_user_can('delete_post', $id),
        );
    }

    /**
     * Render Product Dashboard Mount Container & Modals/Drawers in footer.
     */
    public function render_dashboard_shell()
    {
        if (!$this->is_products_list_screen() || $this->is_classic_mode() || !current_user_can('edit_products')) {
            return;
        }

        $prefs        = $this->get_user_prefs();
        $initial_kpis = $this->get_kpi_stats();
        $initial_list = $this->query_products(array(
            'page'     => 1,
            'per_page' => $prefs['perPage'],
        ));

        $config = array(
            'ajaxUrl'           => admin_url('admin-ajax.php'),
            'nonce'             => wp_create_nonce('lx_products_dashboard_nonce'),
            'classicUrl'        => add_query_arg('lx_classic', '1'),
            'newProductUrl'     => admin_url('post-new.php?post_type=product'),
            'ordersUrl'         => admin_url('admin.php?page=wc-orders'),
            'currency'          => html_entity_decode(wp_strip_all_tags(get_woocommerce_currency_symbol()), ENT_QUOTES, 'UTF-8'),
            'currencyPos'       => get_option('woocommerce_currency_pos', 'right'),
            'lowStockThreshold' => $this->get_global_low_stock_threshold(),
            'categories'        => $this->get_hierarchical_terms('product_cat'),
            'brands'            => $this->get_hierarchical_terms('product_brand'),
            'hasBrands'         => taxonomy_exists('product_brand'),
            'productTypes'      => array(
                'simple'   => __('Đơn giản (Simple)', 'lx-landing'),
                'variable' => __('Biến thể (Variable)', 'lx-landing'),
                'grouped'  => __('Nhóm (Grouped)', 'lx-landing'),
                'external' => __('Liên kết ngoài (External)', 'lx-landing'),
            ),
            'statuses'          => array(
                'publish' => __('Đang kinh doanh', 'lx-landing'),
                'draft'   => __('Bản nháp', 'lx-landing'),
                'pending' => __('Chờ duyệt', 'lx-landing'),
                'private' => __('Riêng tư', 'lx-landing'),
                'trash'   => __('Thùng rác', 'lx-landing'),
            ),
            'stockStatuses'     => array(
                'instock'     => __('Còn hàng', 'lx-landing'),
                'outofstock'  => __('Hết hàng', 'lx-landing'),
                'onbackorder' => __('Cho đặt trước', 'lx-landing'),
            ),
            'paymentGateways'   => $this->get_payment_options(),
            'shippingEnabled'   => function_exists('lx_woo_is_shipping_enabled') ? lx_woo_is_shipping_enabled() : false,
            'shippingFee'       => function_exists('lx_woo_get_shipping_fee') ? (float) lx_woo_get_shipping_fee() : 0.0,
            'canEditOrders'     => current_user_can('edit_shop_orders'),
            'canDuplicate'      => current_user_can(apply_filters('woocommerce_duplicate_product_capability', 'manage_woocommerce')) || current_user_can('edit_products'),
            'userPrefs'         => $prefs,
            'initialStats'      => $initial_kpis,
            'initialList'       => $initial_list,
            'i18n'              => array(
                'loading'          => __('Đang tải sản phẩm...', 'lx-landing'),
                'saving'           => __('Đang lưu...', 'lx-landing'),
                'saved'            => __('Đã lưu thay đổi.', 'lx-landing'),
                'errorGeneric'     => __('Có lỗi xảy ra, vui lòng thử lại.', 'lx-landing'),
                'saleMustLower'    => __('Giá khuyến mãi phải nhỏ hơn giá bán thường.', 'lx-landing'),
                'invalidPrice'     => __('Giá không hợp lệ.', 'lx-landing'),
                'emptyName'        => __('Tên sản phẩm không được để trống.', 'lx-landing'),
                'duplicated'       => __('Đã nhân bản sản phẩm.', 'lx-landing'),
                'trashed'          => __('Đã chuyển sản phẩm vào thùng rác.', 'lx-landing'),
                'restored'         => __('Đã khôi phục sản phẩm.', 'lx-landing'),
                'deletedPerm'      => __('Đã xóa vĩnh viễn sản phẩm.', 'lx-landing'),
                'posAdded'         => __('Đã thêm sản phẩm vào đơn hàng nhanh.', 'lx-landing'),
                'posOrderCreated'  => __('Đã tạo đơn hàng mới thành công.', 'lx-landing'),
                'copied'           => __('Đã sao chép.', 'lx-landing'),
            ),
        );
        ?>
        <div id="lx-prd-app" class="lx-prd-app" data-config="<?php echo self::esc(wp_json_encode($config, JSON_UNESCAPED_UNICODE)); ?>">
            <div class="lx-prd-boot-loading">
                <span class="spinner is-active"></span>
                <span><?php echo self::esc(__('Đang khởi tạo Product Management Dashboard...', 'lx-landing')); ?></span>
            </div>
        </div>

        <script>
        (function() {
            var app = document.getElementById('lx-prd-app');
            var wrap = document.querySelector('#wpbody-content > .wrap');
            if (!app || !wrap) {
                return;
            }
            var anchor = wrap.querySelector(':scope > hr.wp-header-end') || wrap.querySelector(':scope > h1.wp-heading-inline');
            if (anchor && anchor.parentNode) {
                anchor.parentNode.insertBefore(app, anchor.nextSibling);
            } else {
                wrap.appendChild(app);
            }
        })();
        </script>
        <?php
    }

    /**
     * Verify AJAX nonce and edit_products capability.
     */
    private function authorize_ajax()
    {
        check_ajax_referer('lx_products_dashboard_nonce', 'security');
        if (!current_user_can('edit_products')) {
            wp_send_json_error(array('message' => __('Bạn không có quyền quản lý sản phẩm.', 'lx-landing')), 403);
        }
    }

    /**
     * AJAX: List products with server-side filters, sorting, pagination & refreshed stats.
     */
    public function ajax_list_products()
    {
        $this->authorize_ajax();

        $raw_params    = isset($_POST['filters']) && is_array($_POST['filters']) ? wp_unslash($_POST['filters']) : array();
        $include_stats = !empty($_POST['include_stats']);

        $result = $this->query_products($raw_params);
        if ($include_stats) {
            $result['stats'] = $this->get_kpi_stats();
        }

        wp_send_json_success($result);
    }

    /**
     * AJAX: Inline update single product field via WooCommerce CRUD API.
     */
    public function ajax_inline_update()
    {
        $this->authorize_ajax();

        $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
        $field      = isset($_POST['field']) ? sanitize_key(wp_unslash($_POST['field'])) : '';
        $raw_value  = isset($_POST['value']) ? wp_unslash($_POST['value']) : '';

        if (!$product_id || !current_user_can('edit_post', $product_id)) {
            wp_send_json_error(array('message' => __('Bạn không có quyền chỉnh sửa sản phẩm này.', 'lx-landing')), 403);
        }

        $product = wc_get_product($product_id);
        if (!$product || !($product instanceof WC_Product)) {
            wp_send_json_error(array('message' => __('Không tìm thấy sản phẩm.', 'lx-landing')), 404);
        }

        try {
            switch ($field) {
                case 'name':
                    $name = trim(sanitize_text_field((string) $raw_value));
                    if ($name === '') {
                        wp_send_json_error(array('message' => __('Tên sản phẩm không được để trống.', 'lx-landing')), 400);
                    }
                    $product->set_name($name);
                    break;

                case 'sku':
                    $sku = trim(sanitize_text_field((string) $raw_value));
                    $product->set_sku($sku);
                    break;

                case 'barcode':
                    $barcode = trim(sanitize_text_field((string) $raw_value));
                    if (method_exists($product, 'set_global_unique_id')) {
                        $product->set_global_unique_id($barcode);
                    } else {
                        $product->update_meta_data('_barcode', $barcode);
                    }
                    break;

                case 'regular_price':
                    if ($product->is_type('variable')) {
                        wp_send_json_error(array('message' => __('Sản phẩm biến thể cần chỉnh giá theo từng biến thể trong Sửa nhanh.', 'lx-landing')), 400);
                    }
                    $price_str = trim((string) $raw_value);
                    if ($price_str === '') {
                        $product->set_regular_price('');
                        $product->set_sale_price('');
                    } else {
                        $clean = wc_format_decimal($price_str);
                        if (!is_numeric($clean) || (float) $clean < 0) {
                            wp_send_json_error(array('message' => __('Giá bán không hợp lệ.', 'lx-landing')), 400);
                        }
                        $sale = $product->get_sale_price();
                        if ($sale !== '' && (float) $sale >= (float) $clean) {
                            $product->set_sale_price('');
                        }
                        $product->set_regular_price($clean);
                    }
                    break;

                case 'sale_price':
                    if ($product->is_type('variable')) {
                        wp_send_json_error(array('message' => __('Sản phẩm biến thể cần chỉnh giá theo từng biến thể trong Sửa nhanh.', 'lx-landing')), 400);
                    }
                    $sale_str = trim((string) $raw_value);
                    if ($sale_str === '') {
                        $product->set_sale_price('');
                    } else {
                        $clean_sale = wc_format_decimal($sale_str);
                        if (!is_numeric($clean_sale) || (float) $clean_sale < 0) {
                            wp_send_json_error(array('message' => __('Giá khuyến mãi không hợp lệ.', 'lx-landing')), 400);
                        }
                        $reg = $product->get_regular_price();
                        if ($reg !== '' && (float) $clean_sale >= (float) $reg) {
                            wp_send_json_error(array('message' => __('Giá khuyến mãi phải nhỏ hơn giá bán thường.', 'lx-landing')), 400);
                        }
                        $product->set_sale_price($clean_sale);
                    }
                    break;

                case 'stock_quantity':
                    $qty_str = trim((string) $raw_value);
                    if ($qty_str === '') {
                        $product->set_manage_stock(false);
                        $product->set_stock_quantity(null);
                    } else {
                        if (!is_numeric($qty_str)) {
                            wp_send_json_error(array('message' => __('Số lượng tồn kho không hợp lệ.', 'lx-landing')), 400);
                        }
                        $qty = (int) $qty_str;
                        $product->set_manage_stock(true);
                        $product->set_stock_quantity($qty);
                        if ($product->get_backorders() === 'no') {
                            $product->set_stock_status($qty > 0 ? 'instock' : 'outofstock');
                        }
                    }
                    break;

                case 'manage_stock':
                    $enable = ($raw_value === '1' || $raw_value === 1 || $raw_value === true || $raw_value === 'true');
                    $product->set_manage_stock($enable);
                    if ($enable && $product->get_stock_quantity() === null) {
                        $product->set_stock_quantity(0);
                    }
                    break;

                case 'stock_status':
                    $st = sanitize_key((string) $raw_value);
                    if (!in_array($st, array('instock', 'outofstock', 'onbackorder'), true)) {
                        wp_send_json_error(array('message' => __('Trạng thái kho không hợp lệ.', 'lx-landing')), 400);
                    }
                    $product->set_stock_status($st);
                    break;

                case 'low_stock_amount':
                    $lsa_str = trim((string) $raw_value);
                    $product->set_low_stock_amount($lsa_str === '' ? '' : max(0, (int) $lsa_str));
                    break;

                case 'categories':
                    $cat_ids = is_array($raw_value) ? array_values(array_unique(array_filter(array_map('absint', $raw_value)))) : array();
                    $product->set_category_ids($cat_ids);
                    break;

                case 'status':
                    $new_status = sanitize_key((string) $raw_value);
                    if (!in_array($new_status, array('publish', 'draft', 'pending', 'private'), true)) {
                        wp_send_json_error(array('message' => __('Trạng thái sản phẩm không hợp lệ.', 'lx-landing')), 400);
                    }
                    if ($new_status === 'publish' && !current_user_can('publish_products')) {
                        wp_send_json_error(array('message' => __('Bạn không có quyền xuất bản sản phẩm.', 'lx-landing')), 403);
                    }
                    $product->set_status($new_status);
                    break;

                case 'featured':
                    $is_feat = ($raw_value === '1' || $raw_value === 1 || $raw_value === true || $raw_value === 'true');
                    $product->set_featured($is_feat);
                    break;

                default:
                    wp_send_json_error(array('message' => __('Trường chỉnh sửa không được hỗ trợ.', 'lx-landing')), 400);
            }

            $product->save();
            wc_delete_product_transients($product_id);
        } catch (WC_Data_Exception $e) {
            wp_send_json_error(array('message' => $e->getMessage()), 400);
        } catch (Exception $e) {
            wp_send_json_error(array('message' => $e->getMessage()), 500);
        }

        $refreshed = wc_get_product($product_id);
        wp_send_json_success(array(
            'product' => $this->format_product_row($refreshed),
            'stats'   => $this->get_kpi_stats(),
        ));
    }

    /**
     * AJAX: Load full product detail + variations for Quick Edit Drawer.
     */
    public function ajax_get_detail()
    {
        $this->authorize_ajax();

        $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
        if (!$product_id || !current_user_can('edit_post', $product_id)) {
            wp_send_json_error(array('message' => __('Bạn không có quyền xem sản phẩm này.', 'lx-landing')), 403);
        }

        $product = wc_get_product($product_id);
        if (!$product || !($product instanceof WC_Product)) {
            wp_send_json_error(array('message' => __('Không tìm thấy sản phẩm.', 'lx-landing')), 404);
        }

        $tz        = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
        $sale_from = $product->get_date_on_sale_from();
        $sale_to   = $product->get_date_on_sale_to();

        $row = $this->format_product_row($product);
        $row['slug']             = $product->get_slug();
        $row['shortDescription'] = $product->get_short_description();
        $row['description']      = $product->get_description();
        $row['backorders']       = $product->get_backorders();
        $row['soldIndividually'] = (bool) $product->get_sold_individually();
        $row['saleFrom']         = $sale_from ? $sale_from->setTimezone($tz)->format('Y-m-d') : '';
        $row['saleTo']           = $sale_to ? $sale_to->setTimezone($tz)->format('Y-m-d') : '';

        $variations = array();
        if ($product->is_type('variable')) {
            foreach ($product->get_children() as $var_id) {
                $var = wc_get_product($var_id);
                if (!$var || !($var instanceof WC_Product_Variation)) {
                    continue;
                }
                $var_img_id = (int) $var->get_image_id();
                $var_thumb  = '';
                if ($var_img_id > 0) {
                    $src = wp_get_attachment_image_src($var_img_id, 'thumbnail');
                    if ($src && !empty($src[0])) {
                        $var_thumb = $src[0];
                    }
                }
                if ($var_thumb === '') {
                    $var_thumb = $row['thumbUrl'];
                }

                $attr_labels = array();
                foreach ($var->get_attributes() as $attr_key => $attr_val) {
                    if ($attr_val === '') {
                        $attr_labels[] = wc_attribute_label(str_replace('attribute_', '', $attr_key), $product) . ': ' . __('Bất kỳ', 'lx-landing');
                    } else {
                        $term = taxonomy_exists($attr_key) ? get_term_by('slug', $attr_val, $attr_key) : false;
                        $attr_labels[] = $term ? $term->name : $attr_val;
                    }
                }

                $variations[] = array(
                    'id'            => $var->get_id(),
                    'label'         => !empty($attr_labels) ? implode(' / ', $attr_labels) : ('#' . $var->get_id()),
                    'sku'           => (string) $var->get_sku(),
                    'regularPrice'  => (string) $var->get_regular_price(),
                    'salePrice'     => (string) $var->get_sale_price(),
                    'manageStock'   => (bool) $var->get_manage_stock(),
                    'stockQuantity' => $var->get_stock_quantity() !== null ? (int) $var->get_stock_quantity() : '',
                    'stockStatus'   => $var->get_stock_status(),
                    'isInStock'     => (bool) $var->is_in_stock(),
                    'thumbUrl'      => $var_thumb,
                );
            }
        }
        $row['variations'] = $variations;

        wp_send_json_success(array('product' => $row));
    }

    /**
     * AJAX: Save full Quick Edit Drawer changes via WooCommerce CRUD API.
     */
    public function ajax_save_detail()
    {
        $this->authorize_ajax();

        $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
        if (!$product_id || !current_user_can('edit_post', $product_id)) {
            wp_send_json_error(array('message' => __('Bạn không có quyền chỉnh sửa sản phẩm này.', 'lx-landing')), 403);
        }

        $product = wc_get_product($product_id);
        if (!$product || !($product instanceof WC_Product)) {
            wp_send_json_error(array('message' => __('Không tìm thấy sản phẩm.', 'lx-landing')), 404);
        }

        $data = isset($_POST['data']) && is_array($_POST['data']) ? wp_unslash($_POST['data']) : array();

        try {
            if (isset($data['name'])) {
                $name = trim(sanitize_text_field((string) $data['name']));
                if ($name === '') {
                    wp_send_json_error(array('message' => __('Tên sản phẩm không được để trống.', 'lx-landing')), 400);
                }
                $product->set_name($name);
            }

            if (isset($data['slug'])) {
                $slug = sanitize_title((string) $data['slug']);
                if ($slug !== '') {
                    $product->set_slug($slug);
                }
            }

            if (isset($data['sku'])) {
                $product->set_sku(trim(sanitize_text_field((string) $data['sku'])));
            }

            if (isset($data['barcode'])) {
                $barcode = trim(sanitize_text_field((string) $data['barcode']));
                if (method_exists($product, 'set_global_unique_id')) {
                    $product->set_global_unique_id($barcode);
                } else {
                    $product->update_meta_data('_barcode', $barcode);
                }
            }

            if (isset($data['status'])) {
                $st = sanitize_key((string) $data['status']);
                if (in_array($st, array('publish', 'draft', 'pending', 'private'), true)) {
                    if ($st === 'publish' && !current_user_can('publish_products')) {
                        wp_send_json_error(array('message' => __('Bạn không có quyền xuất bản sản phẩm.', 'lx-landing')), 403);
                    }
                    $product->set_status($st);
                }
            }

            if (isset($data['featured'])) {
                $product->set_featured(!empty($data['featured']) && $data['featured'] !== '0' && $data['featured'] !== 'false');
            }

            if (isset($data['imageId'])) {
                $img_id = absint($data['imageId']);
                $product->set_image_id($img_id > 0 ? $img_id : '');
            }

            if (isset($data['categoryIds']) && is_array($data['categoryIds'])) {
                $product->set_category_ids(array_values(array_unique(array_filter(array_map('absint', $data['categoryIds'])))));
            }

            if (isset($data['shortDescription'])) {
                $product->set_short_description(wp_kses_post((string) $data['shortDescription']));
            }

            if (isset($data['description'])) {
                $product->set_description(wp_kses_post((string) $data['description']));
            }

            if (!$product->is_type('variable')) {
                $reg_str  = isset($data['regularPrice']) ? trim((string) $data['regularPrice']) : (string) $product->get_regular_price();
                $sale_str = isset($data['salePrice']) ? trim((string) $data['salePrice']) : (string) $product->get_sale_price();

                $reg_clean  = $reg_str === '' ? '' : wc_format_decimal($reg_str);
                $sale_clean = $sale_str === '' ? '' : wc_format_decimal($sale_str);

                if ($reg_clean !== '' && (!is_numeric($reg_clean) || (float) $reg_clean < 0)) {
                    wp_send_json_error(array('message' => __('Giá bán không hợp lệ.', 'lx-landing')), 400);
                }
                if ($sale_clean !== '' && (!is_numeric($sale_clean) || (float) $sale_clean < 0)) {
                    wp_send_json_error(array('message' => __('Giá khuyến mãi không hợp lệ.', 'lx-landing')), 400);
                }
                if ($reg_clean !== '' && $sale_clean !== '' && (float) $sale_clean >= (float) $reg_clean) {
                    wp_send_json_error(array('message' => __('Giá khuyến mãi phải nhỏ hơn giá bán thường.', 'lx-landing')), 400);
                }

                $product->set_regular_price($reg_clean);
                $product->set_sale_price($sale_clean);

                if (isset($data['saleFrom'])) {
                    $sf = trim((string) $data['saleFrom']);
                    $product->set_date_on_sale_from($sf !== '' ? $sf . ' 00:00:00' : '');
                }
                if (isset($data['saleTo'])) {
                    $st_date = trim((string) $data['saleTo']);
                    $product->set_date_on_sale_to($st_date !== '' ? $st_date . ' 23:59:59' : '');
                }
            }

            if (isset($data['backorders'])) {
                $bo = sanitize_key((string) $data['backorders']);
                if (in_array($bo, array('no', 'notify', 'yes'), true)) {
                    $product->set_backorders($bo);
                }
            }

            if (isset($data['manageStock'])) {
                $ms = !empty($data['manageStock']) && $data['manageStock'] !== '0' && $data['manageStock'] !== 'false';
                $product->set_manage_stock($ms);
                if ($ms && isset($data['stockQuantity']) && $data['stockQuantity'] !== '') {
                    $qty = (int) $data['stockQuantity'];
                    $product->set_stock_quantity($qty);
                    if ($product->get_backorders() === 'no') {
                        $product->set_stock_status($qty > 0 ? 'instock' : 'outofstock');
                    }
                } elseif (!$ms) {
                    $product->set_stock_quantity(null);
                    if (isset($data['stockStatus'])) {
                        $ss = sanitize_key((string) $data['stockStatus']);
                        if (in_array($ss, array('instock', 'outofstock', 'onbackorder'), true)) {
                            $product->set_stock_status($ss);
                        }
                    }
                }
            } elseif (isset($data['stockStatus'])) {
                $ss = sanitize_key((string) $data['stockStatus']);
                if (in_array($ss, array('instock', 'outofstock', 'onbackorder'), true)) {
                    $product->set_stock_status($ss);
                }
            }

            if (isset($data['lowStockAmount'])) {
                $lsa = trim((string) $data['lowStockAmount']);
                $product->set_low_stock_amount($lsa === '' ? '' : max(0, (int) $lsa));
            }

            $product->save();

            // Brands taxonomy (via wp_set_object_terms, not postmeta)
            if (taxonomy_exists('product_brand') && isset($data['brandIds']) && is_array($data['brandIds'])) {
                wp_set_object_terms($product_id, array_values(array_filter(array_map('absint', $data['brandIds']))), 'product_brand');
            }

            // Update variations if variable product
            if ($product->is_type('variable') && !empty($data['variations']) && is_array($data['variations'])) {
                foreach ($data['variations'] as $var_input) {
                    if (!is_array($var_input) || empty($var_input['id'])) {
                        continue;
                    }
                    $var_id = absint($var_input['id']);
                    $var    = wc_get_product($var_id);
                    if (!$var || !($var instanceof WC_Product_Variation) || (int) $var->get_parent_id() !== $product_id) {
                        continue;
                    }
                    if (isset($var_input['sku'])) {
                        $var->set_sku(trim(sanitize_text_field((string) $var_input['sku'])));
                    }
                    if (isset($var_input['regularPrice'])) {
                        $vr = trim((string) $var_input['regularPrice']);
                        $var->set_regular_price($vr === '' ? '' : wc_format_decimal($vr));
                    }
                    if (isset($var_input['salePrice'])) {
                        $vs = trim((string) $var_input['salePrice']);
                        $var->set_sale_price($vs === '' ? '' : wc_format_decimal($vs));
                    }
                    if (isset($var_input['manageStock'])) {
                        $vms = !empty($var_input['manageStock']) && $var_input['manageStock'] !== '0' && $var_input['manageStock'] !== 'false';
                        $var->set_manage_stock($vms);
                        if ($vms && isset($var_input['stockQuantity']) && $var_input['stockQuantity'] !== '') {
                            $vqty = (int) $var_input['stockQuantity'];
                            $var->set_stock_quantity($vqty);
                            $var->set_stock_status($vqty > 0 ? 'instock' : 'outofstock');
                        }
                    }
                    if (isset($var_input['stockStatus']) && in_array($var_input['stockStatus'], array('instock', 'outofstock', 'onbackorder'), true)) {
                        if (!$var->get_manage_stock()) {
                            $var->set_stock_status($var_input['stockStatus']);
                        }
                    }
                    $var->save();
                }
                WC_Product_Variable::sync($product_id);
            }

            wc_delete_product_transients($product_id);
        } catch (WC_Data_Exception $e) {
            wp_send_json_error(array('message' => $e->getMessage()), 400);
        } catch (Exception $e) {
            wp_send_json_error(array('message' => $e->getMessage()), 500);
        }

        $refreshed = wc_get_product($product_id);
        wp_send_json_success(array(
            'product' => $this->format_product_row($refreshed),
            'stats'   => $this->get_kpi_stats(),
        ));
    }

    /**
     * AJAX: Duplicate a product using WooCommerce's native WC_Admin_Duplicate_Product.
     */
    public function ajax_duplicate()
    {
        $this->authorize_ajax();

        $dupe_cap = apply_filters('woocommerce_duplicate_product_capability', 'manage_woocommerce');
        if (!current_user_can($dupe_cap) && !current_user_can('edit_products')) {
            wp_send_json_error(array('message' => __('Bạn không có quyền nhân bản sản phẩm.', 'lx-landing')), 403);
        }

        $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
        $product    = $product_id ? wc_get_product($product_id) : false;
        if (!$product || !($product instanceof WC_Product)) {
            wp_send_json_error(array('message' => __('Không tìm thấy sản phẩm để nhân bản.', 'lx-landing')), 404);
        }

        if (!class_exists('WC_Admin_Duplicate_Product') && defined('WC_ABSPATH')) {
            include_once WC_ABSPATH . 'includes/admin/class-wc-admin-duplicate-product.php';
        }
        if (!class_exists('WC_Admin_Duplicate_Product')) {
            wp_send_json_error(array('message' => __('Không thể nạp công cụ nhân bản WooCommerce.', 'lx-landing')), 500);
        }

        $duplicator = new WC_Admin_Duplicate_Product();
        $duplicate  = $duplicator->product_duplicate($product);
        if (!$duplicate || is_wp_error($duplicate)) {
            wp_send_json_error(array('message' => __('Nhân bản sản phẩm thất bại.', 'lx-landing')), 500);
        }

        do_action('woocommerce_product_duplicate', $duplicate, $product);

        wp_send_json_success(array(
            'product' => $this->format_product_row($duplicate),
            'stats'   => $this->get_kpi_stats(),
        ));
    }

    /**
     * AJAX: Trash, Restore, or Permanently Delete a product.
     */
    public function ajax_delete()
    {
        $this->authorize_ajax();

        $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
        $mode       = isset($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : 'trash';

        if (!$product_id || !current_user_can('delete_post', $product_id)) {
            wp_send_json_error(array('message' => __('Bạn không có quyền xóa sản phẩm này.', 'lx-landing')), 403);
        }

        if ($mode === 'restore') {
            $res = wp_untrash_post($product_id);
            if (!$res) {
                wp_send_json_error(array('message' => __('Không thể khôi phục sản phẩm.', 'lx-landing')), 500);
            }
        } else {
            $product = wc_get_product($product_id);
            if (!$product) {
                wp_send_json_error(array('message' => __('Sản phẩm không tồn tại.', 'lx-landing')), 404);
            }
            $force = ($mode === 'force');
            $product->delete($force);
        }

        wp_send_json_success(array(
            'stats' => $this->get_kpi_stats(),
        ));
    }

    /**
     * Compute proposed price/stock/status changes for a product under a bulk action.
     *
     * @param WC_Product $product Product instance.
     * @param string     $action  Bulk action key.
     * @param array      $payload Action payload.
     * @return array
     */
    private function compute_bulk_change(WC_Product $product, $action, $payload)
    {
        $id     = $product->get_id();
        $is_var = $product->is_type('variable');

        $row = array(
            'id'         => $id,
            'name'       => $product->get_name(),
            'sku'        => (string) $product->get_sku(),
            'before'     => '',
            'after'      => '',
            'willSkip'   => false,
            'skipReason' => '',
        );

        switch ($action) {
            case 'set_status':
                $target = isset($payload['status']) ? sanitize_key($payload['status']) : '';
                $labels = array('publish' => __('Đang bán', 'lx-landing'), 'draft' => __('Bản nháp', 'lx-landing'), 'pending' => __('Chờ duyệt', 'lx-landing'), 'private' => __('Riêng tư', 'lx-landing'));
                $row['before'] = isset($labels[$product->get_status()]) ? $labels[$product->get_status()] : $product->get_status();
                $row['after']  = isset($labels[$target]) ? $labels[$target] : $target;
                if (!isset($labels[$target])) {
                    $row['willSkip']   = true;
                    $row['skipReason'] = __('Trạng thái không hợp lệ', 'lx-landing');
                }
                break;

            case 'set_categories':
                $cat_mode = isset($payload['catMode']) ? sanitize_key($payload['catMode']) : 'replace';
                $cat_ids  = isset($payload['categoryIds']) && is_array($payload['categoryIds']) ? array_map('absint', $payload['categoryIds']) : array();
                $old_ids  = $product->get_category_ids();
                $row['before'] = count($old_ids) . ' ' . __('danh mục', 'lx-landing');
                if ($cat_mode === 'add') {
                    $new_ids = array_values(array_unique(array_merge($old_ids, $cat_ids)));
                } elseif ($cat_mode === 'remove') {
                    $new_ids = array_values(array_diff($old_ids, $cat_ids));
                } else {
                    $new_ids = $cat_ids;
                }
                $row['after'] = count($new_ids) . ' ' . __('danh mục', 'lx-landing');
                break;

            case 'set_price':
                if ($is_var) {
                    $row['before']     = __('Biến thể', 'lx-landing');
                    $row['after']      = __('Bỏ qua', 'lx-landing');
                    $row['willSkip']   = true;
                    $row['skipReason'] = __('Sản phẩm biến thể chỉnh giá theo từng biến thể', 'lx-landing');
                    break;
                }
                $price_target = isset($payload['priceTarget']) ? sanitize_key($payload['priceTarget']) : 'regular_price';
                $new_val      = isset($payload['priceValue']) ? trim((string) $payload['priceValue']) : '';
                $cur_reg      = $product->get_regular_price();
                $cur_sale     = $product->get_sale_price();

                if ($price_target === 'clear_sale') {
                    $row['before'] = $cur_sale !== '' ? $this->format_money_plain($cur_sale) : __('Không có KM', 'lx-landing');
                    $row['after']  = __('Xóa giá KM', 'lx-landing');
                } elseif ($price_target === 'sale_price') {
                    $row['before'] = $cur_sale !== '' ? $this->format_money_plain($cur_sale) : __('Chưa có', 'lx-landing');
                    $clean         = $new_val === '' ? '' : wc_format_decimal($new_val);
                    $row['after']  = $clean !== '' ? $this->format_money_plain($clean) : __('Xóa giá KM', 'lx-landing');
                    if ($clean !== '' && $cur_reg !== '' && (float) $clean >= (float) $cur_reg) {
                        $row['willSkip']   = true;
                        $row['skipReason'] = __('Giá KM >= Giá bán', 'lx-landing');
                    }
                } else {
                    $row['before'] = $cur_reg !== '' ? $this->format_money_plain($cur_reg) : __('Chưa đặt', 'lx-landing');
                    $clean         = $new_val === '' ? '' : wc_format_decimal($new_val);
                    $row['after']  = $clean !== '' ? $this->format_money_plain($clean) : __('Trống', 'lx-landing');
                }
                break;

            case 'adjust_price':
                if ($is_var) {
                    $row['before']     = __('Biến thể', 'lx-landing');
                    $row['after']      = __('Bỏ qua', 'lx-landing');
                    $row['willSkip']   = true;
                    $row['skipReason'] = __('Sản phẩm biến thể chỉnh giá theo từng biến thể', 'lx-landing');
                    break;
                }
                $target_field = isset($payload['adjustTarget']) ? sanitize_key($payload['adjustTarget']) : 'regular_price';
                $direction    = isset($payload['adjustDir']) ? sanitize_key($payload['adjustDir']) : 'increase';
                $unit         = isset($payload['adjustUnit']) ? sanitize_key($payload['adjustUnit']) : 'percent';
                $amount       = isset($payload['adjustValue']) ? (float) $payload['adjustValue'] : 0.0;
                $round_k      = !empty($payload['roundThousand']);

                $base = ($target_field === 'sale_price') ? (float) $product->get_sale_price() : (float) $product->get_regular_price();
                if ($base <= 0) {
                    $row['before']     = __('Chưa có giá', 'lx-landing');
                    $row['after']      = __('Bỏ qua', 'lx-landing');
                    $row['willSkip']   = true;
                    $row['skipReason'] = __('Sản phẩm chưa có giá gốc tương ứng', 'lx-landing');
                    break;
                }

                $delta = ($unit === 'percent') ? ($base * ($amount / 100.0)) : $amount;
                $next  = ($direction === 'decrease') ? max(0.0, $base - $delta) : ($base + $delta);
                if ($round_k && $next > 0) {
                    $next = round($next / 1000) * 1000;
                } else {
                    $next = round($next, wc_get_price_decimals());
                }

                $row['before'] = $this->format_money_plain($base);
                $row['after']  = $this->format_money_plain($next);
                $row['computedPrice'] = $next;

                if ($target_field === 'sale_price' && $next >= (float) $product->get_regular_price()) {
                    $row['willSkip']   = true;
                    $row['skipReason'] = __('Giá KM sau điều chỉnh >= Giá bán', 'lx-landing');
                }
                break;

            case 'set_stock':
                $stock_mode = isset($payload['stockMode']) ? sanitize_key($payload['stockMode']) : 'set_qty';
                $qty_val    = isset($payload['stockQty']) ? (int) $payload['stockQty'] : 0;
                $cur_qty    = $product->get_stock_quantity();
                $cur_txt    = $product->get_manage_stock() && $cur_qty !== null ? (string) (int) $cur_qty : $product->get_stock_status();
                $row['before'] = $cur_txt;

                if ($stock_mode === 'status_only') {
                    $st = isset($payload['stockStatus']) ? sanitize_key($payload['stockStatus']) : 'instock';
                    $row['after'] = $st;
                } else {
                    $base_q = ($cur_qty !== null) ? (int) $cur_qty : 0;
                    if ($stock_mode === 'add_qty') {
                        $next_q = max(0, $base_q + $qty_val);
                    } elseif ($stock_mode === 'sub_qty') {
                        $next_q = max(0, $base_q - $qty_val);
                    } else {
                        $next_q = max(0, $qty_val);
                    }
                    $row['after']       = (string) $next_q . ' (' . ($next_q > 0 ? __('Còn hàng', 'lx-landing') : __('Hết hàng', 'lx-landing')) . ')';
                    $row['computedQty'] = $next_q;
                }
                break;

            case 'set_featured':
                $enable = !empty($payload['featured']);
                $row['before'] = $product->get_featured() ? __('Nổi bật', 'lx-landing') : __('Thường', 'lx-landing');
                $row['after']  = $enable ? __('Nổi bật', 'lx-landing') : __('Thường', 'lx-landing');
                break;

            case 'duplicate':
                $row['before'] = $product->get_sku() ? $product->get_sku() : ('#' . $id);
                $row['after']  = __('Tạo bản sao (Nháp)', 'lx-landing');
                break;

            case 'trash':
                $row['before'] = $product->get_status();
                $row['after']  = __('Thùng rác', 'lx-landing');
                break;

            case 'restore':
                $row['before'] = __('Thùng rác', 'lx-landing');
                $row['after']  = __('Khôi phục', 'lx-landing');
                break;

            case 'delete_perm':
                $row['before'] = $product->get_status();
                $row['after']  = __('Xóa vĩnh viễn', 'lx-landing');
                break;
        }

        return $row;
    }

    /**
     * AJAX: Preview scope and before/after values of a Bulk Action before executing.
     */
    public function ajax_bulk_preview()
    {
        $this->authorize_ajax();

        $ids     = isset($_POST['product_ids']) && is_array($_POST['product_ids']) ? array_values(array_unique(array_filter(array_map('absint', wp_unslash($_POST['product_ids']))))) : array();
        $action  = isset($_POST['bulk_action']) ? sanitize_key(wp_unslash($_POST['bulk_action'])) : '';
        $payload = isset($_POST['payload']) && is_array($_POST['payload']) ? wp_unslash($_POST['payload']) : array();

        if (empty($ids)) {
            wp_send_json_error(array('message' => __('Vui lòng chọn ít nhất 1 sản phẩm.', 'lx-landing')), 400);
        }

        $preview_rows = array();
        $affected     = 0;
        $skipped      = 0;

        foreach ($ids as $pid) {
            $product = wc_get_product($pid);
            if (!$product) {
                $skipped++;
                continue;
            }
            $row = $this->compute_bulk_change($product, $action, $payload);
            if (!empty($row['willSkip'])) {
                $skipped++;
            } else {
                $affected++;
            }
            if (count($preview_rows) < 25) {
                $preview_rows[] = $row;
            }
        }

        wp_send_json_success(array(
            'totalSelected' => count($ids),
            'affectedCount' => $affected,
            'skippedCount'  => $skipped,
            'rows'          => $preview_rows,
        ));
    }

    /**
     * AJAX: Execute confirmed Bulk Action using WooCommerce CRUD APIs.
     */
    public function ajax_bulk_execute()
    {
        $this->authorize_ajax();

        $ids     = isset($_POST['product_ids']) && is_array($_POST['product_ids']) ? array_values(array_unique(array_filter(array_map('absint', wp_unslash($_POST['product_ids']))))) : array();
        $action  = isset($_POST['bulk_action']) ? sanitize_key(wp_unslash($_POST['bulk_action'])) : '';
        $payload = isset($_POST['payload']) && is_array($_POST['payload']) ? wp_unslash($_POST['payload']) : array();

        if (empty($ids)) {
            wp_send_json_error(array('message' => __('Vui lòng chọn ít nhất 1 sản phẩm.', 'lx-landing')), 400);
        }

        if ($action === 'duplicate' && count($ids) > 25) {
            wp_send_json_error(array('message' => __('Chỉ có thể nhân bản tối đa 25 sản phẩm mỗi lượt để đảm bảo tốc độ.', 'lx-landing')), 400);
        }

        $duplicator = null;
        if ($action === 'duplicate') {
            if (!class_exists('WC_Admin_Duplicate_Product') && defined('WC_ABSPATH')) {
                include_once WC_ABSPATH . 'includes/admin/class-wc-admin-duplicate-product.php';
            }
            if (class_exists('WC_Admin_Duplicate_Product')) {
                $duplicator = new WC_Admin_Duplicate_Product();
            }
        }

        $updated = 0;
        $skipped = 0;
        $errors  = array();

        foreach ($ids as $pid) {
            if (in_array($action, array('trash', 'delete_perm'), true)) {
                if (!current_user_can('delete_post', $pid)) {
                    $skipped++;
                    continue;
                }
            } elseif (!current_user_can('edit_post', $pid)) {
                $skipped++;
                continue;
            }

            $product = wc_get_product($pid);
            if (!$product || !($product instanceof WC_Product)) {
                $skipped++;
                continue;
            }

            $calc = $this->compute_bulk_change($product, $action, $payload);
            if (!empty($calc['willSkip'])) {
                $skipped++;
                continue;
            }

            try {
                switch ($action) {
                    case 'set_status':
                        $target = sanitize_key($payload['status']);
                        if ($target === 'publish' && !current_user_can('publish_products')) {
                            $skipped++;
                            continue 2;
                        }
                        $product->set_status($target);
                        $product->save();
                        break;

                    case 'set_categories':
                        $cat_mode = isset($payload['catMode']) ? sanitize_key($payload['catMode']) : 'replace';
                        $cat_ids  = isset($payload['categoryIds']) && is_array($payload['categoryIds']) ? array_map('absint', $payload['categoryIds']) : array();
                        $old_ids  = $product->get_category_ids();
                        if ($cat_mode === 'add') {
                            $new_ids = array_values(array_unique(array_merge($old_ids, $cat_ids)));
                        } elseif ($cat_mode === 'remove') {
                            $new_ids = array_values(array_diff($old_ids, $cat_ids));
                        } else {
                            $new_ids = $cat_ids;
                        }
                        $product->set_category_ids($new_ids);
                        $product->save();
                        break;

                    case 'set_price':
                        $price_target = isset($payload['priceTarget']) ? sanitize_key($payload['priceTarget']) : 'regular_price';
                        $new_val      = isset($payload['priceValue']) ? trim((string) $payload['priceValue']) : '';
                        if ($price_target === 'clear_sale') {
                            $product->set_sale_price('');
                        } elseif ($price_target === 'sale_price') {
                            $clean = $new_val === '' ? '' : wc_format_decimal($new_val);
                            $product->set_sale_price($clean);
                        } else {
                            $clean = $new_val === '' ? '' : wc_format_decimal($new_val);
                            if ($clean !== '' && $product->get_sale_price() !== '' && (float) $product->get_sale_price() >= (float) $clean) {
                                $product->set_sale_price('');
                            }
                            $product->set_regular_price($clean);
                        }
                        $product->save();
                        break;

                    case 'adjust_price':
                        $target_field = isset($payload['adjustTarget']) ? sanitize_key($payload['adjustTarget']) : 'regular_price';
                        $next_price   = wc_format_decimal($calc['computedPrice']);
                        if ($target_field === 'sale_price') {
                            $product->set_sale_price($next_price);
                        } else {
                            if ($product->get_sale_price() !== '' && (float) $product->get_sale_price() >= (float) $next_price) {
                                $product->set_sale_price('');
                            }
                            $product->set_regular_price($next_price);
                        }
                        $product->save();
                        break;

                    case 'set_stock':
                        $stock_mode = isset($payload['stockMode']) ? sanitize_key($payload['stockMode']) : 'set_qty';
                        if ($stock_mode === 'status_only') {
                            $st = sanitize_key($payload['stockStatus']);
                            if (in_array($st, array('instock', 'outofstock', 'onbackorder'), true)) {
                                $product->set_manage_stock(false);
                                $product->set_stock_status($st);
                            }
                        } else {
                            $next_q = (int) $calc['computedQty'];
                            $product->set_manage_stock(true);
                            $product->set_stock_quantity($next_q);
                            if ($product->get_backorders() === 'no') {
                                $product->set_stock_status($next_q > 0 ? 'instock' : 'outofstock');
                            }
                        }
                        $product->save();
                        break;

                    case 'set_featured':
                        $product->set_featured(!empty($payload['featured']));
                        $product->save();
                        break;

                    case 'duplicate':
                        if ($duplicator) {
                            $dup = $duplicator->product_duplicate($product);
                            if ($dup && !is_wp_error($dup)) {
                                do_action('woocommerce_product_duplicate', $dup, $product);
                            }
                        }
                        break;

                    case 'trash':
                        $product->delete(false);
                        break;

                    case 'restore':
                        wp_untrash_post($pid);
                        break;

                    case 'delete_perm':
                        $product->delete(true);
                        break;
                }

                wc_delete_product_transients($pid);
                $updated++;
            } catch (Exception $e) {
                $errors[] = '#' . $pid . ': ' . $e->getMessage();
            }
        }

        wp_send_json_success(array(
            'updatedCount' => $updated,
            'skippedCount' => $skipped,
            'errors'       => $errors,
            'stats'        => $this->get_kpi_stats(),
        ));
    }

    /**
     * AJAX: Save user dashboard preferences (view mode, columns, perPage, saved filters).
     */
    public function ajax_save_prefs()
    {
        $this->authorize_ajax();

        $user_id = get_current_user_id();
        if (!$user_id) {
            wp_send_json_error(array('message' => __('Phiên đăng nhập không hợp lệ.', 'lx-landing')), 403);
        }

        $current = $this->get_user_prefs();
        $incoming = isset($_POST['prefs']) && is_array($_POST['prefs']) ? wp_unslash($_POST['prefs']) : array();

        if (isset($incoming['viewMode']) && in_array($incoming['viewMode'], array('list', 'grid'), true)) {
            $current['viewMode'] = $incoming['viewMode'];
        }
        if (isset($incoming['perPage'])) {
            $pp = absint($incoming['perPage']);
            if (in_array($pp, array(10, 20, 50, 100), true)) {
                $current['perPage'] = $pp;
            }
        }
        if (isset($incoming['savedFilters'])) {
            $clean_filters = array();
            if (is_array($incoming['savedFilters'])) {
                foreach (array_slice($incoming['savedFilters'], 0, 20) as $sf) {
                    if (!is_array($sf) || empty($sf['name']) || empty($sf['id'])) {
                        continue;
                    }
                    $clean_filters[] = array(
                        'id'      => sanitize_key($sf['id']),
                        'name'    => sanitize_text_field($sf['name']),
                        'filters' => isset($sf['filters']) && is_array($sf['filters']) ? $this->sanitize_query_params($sf['filters']) : array(),
                    );
                }
            }
            $current['savedFilters'] = $clean_filters;
        }

        update_user_meta($user_id, 'lx_prd_user_prefs', $current);

        wp_send_json_success(array(
            'prefs' => $this->get_user_prefs(),
        ));
    }

    /**
     * AJAX: Search existing WooCommerce customers (WP Users + HPOS/Legacy orders) for Quick Order / POS.
     */
    public function ajax_pos_search_customers()
    {
        $this->authorize_ajax();
        if (!current_user_can('edit_shop_orders')) {
            wp_send_json_error(array('message' => __('Bạn không có quyền xem khách hàng.', 'lx-landing')), 403);
        }

        global $wpdb;
        $term    = isset($_POST['q']) ? trim(sanitize_text_field(wp_unslash($_POST['q']))) : '';
        $results = array();
        $seen    = array();

        $push_result = function ($entry) use (&$results, &$seen) {
            $cid   = (int) $entry['customerId'];
            $name  = trim((string) $entry['name']);
            $phone = trim((string) $entry['phone']);
            $email = trim((string) $entry['email']);
            if ($name === '' && $phone === '' && $email === '') {
                return;
            }
            if ($cid > 0) {
                $key = 'u:' . $cid;
            } elseif ($phone !== '') {
                $key = 'p:' . preg_replace('/\s+/', '', $phone);
            } elseif ($email !== '') {
                $key = 'e:' . strtolower($email);
            } else {
                $key = 'n:' . strtolower($name);
            }
            if (isset($seen[$key])) {
                return;
            }
            $seen[$key] = true;
            $entry['name'] = $name !== '' ? $name : ($phone !== '' ? $phone : $email);
            $results[]     = $entry;
        };

        // 1. Search from WooCommerce Orders (HPOS or Legacy) so guest + registered buyers with history appear first
        $is_hpos = class_exists('Automattic\WooCommerce\Utilities\OrderUtil')
            && method_exists('Automattic\WooCommerce\Utilities\OrderUtil', 'custom_orders_table_usage_is_enabled')
            && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

        if ($is_hpos) {
            $orders_tbl = $wpdb->prefix . 'wc_orders';
            $addr_tbl   = $wpdb->prefix . 'wc_order_addresses';
            $where      = "o.type = 'shop_order' AND o.status NOT IN ('trash','auto-draft','wc-checkout-draft')";
            $params     = array();

            if ($term !== '') {
                $like   = '%' . $wpdb->esc_like($term) . '%';
                $where .= " AND (
                    CONCAT_WS(' ', NULLIF(TRIM(a.first_name), ''), NULLIF(TRIM(a.last_name), '')) LIKE %s
                    OR a.phone LIKE %s
                    OR o.billing_email LIKE %s
                    OR a.email LIKE %s
                )";
                $params = array($like, $like, $like, $like);
            }

            $sql = "SELECT
                        o.customer_id,
                        TRIM(CONCAT_WS(' ', NULLIF(TRIM(a.first_name), ''), NULLIF(TRIM(a.last_name), ''))) AS full_name,
                        TRIM(COALESCE(a.phone, '')) AS phone,
                        TRIM(COALESCE(NULLIF(o.billing_email, ''), a.email, '')) AS email,
                        TRIM(CONCAT_WS(', ', NULLIF(TRIM(a.address_1), ''), NULLIF(TRIM(a.city), ''), NULLIF(TRIM(a.state), ''))) AS address,
                        COUNT(DISTINCT o.id) AS order_count,
                        MAX(o.id) AS latest_order_id
                    FROM {$orders_tbl} o
                    LEFT JOIN {$addr_tbl} a ON a.order_id = o.id AND a.address_type = 'billing'
                    WHERE {$where}
                    GROUP BY o.customer_id, full_name, phone, email, address
                    ORDER BY latest_order_id DESC
                    LIMIT 15";

            $rows = !empty($params) ? $wpdb->get_results($wpdb->prepare($sql, $params)) : $wpdb->get_results($sql);
            if (is_array($rows)) {
                foreach ($rows as $row) {
                    $push_result(array(
                        'customerId' => (int) $row->customer_id,
                        'name'       => $row->full_name,
                        'phone'      => $row->phone,
                        'email'      => $row->email,
                        'address'    => $row->address,
                        'orderCount' => (int) $row->order_count,
                    ));
                }
            }
        } else {
            $order_args = array(
                'limit'   => 30,
                'type'    => 'shop_order',
                'orderby' => 'ID',
                'order'   => 'DESC',
            );
            $recent_orders = wc_get_orders($order_args);
            foreach ($recent_orders as $ro) {
                if (!($ro instanceof WC_Order)) {
                    continue;
                }
                $fn   = trim($ro->get_formatted_billing_full_name());
                $ph   = trim((string) $ro->get_billing_phone());
                $em   = trim((string) $ro->get_billing_email());
                $addr = implode(', ', array_filter(array(
                    trim((string) $ro->get_billing_address_1()),
                    trim((string) $ro->get_billing_city()),
                    trim((string) $ro->get_billing_state()),
                )));
                if ($term !== '') {
                    $haystack = mb_strtolower($fn . ' ' . $ph . ' ' . $em, 'UTF-8');
                    if (mb_strpos($haystack, mb_strtolower($term, 'UTF-8')) === false) {
                        continue;
                    }
                }
                $push_result(array(
                    'customerId' => (int) $ro->get_customer_id(),
                    'name'       => $fn,
                    'phone'      => $ph,
                    'email'      => $em,
                    'address'    => $addr,
                    'orderCount' => 1,
                ));
                if (count($results) >= 15) {
                    break;
                }
            }
        }

        // 2. Also include registered WordPress / WooCommerce users (even those with 0 orders)
        if (count($results) < 15) {
            $user_args = array(
                'number'  => 15,
                'orderby' => 'ID',
                'order'   => 'DESC',
            );
            if ($term !== '') {
                $user_args['search']         = '*' . $term . '*';
                $user_args['search_columns'] = array('user_login', 'user_nicename', 'user_email', 'display_name');
            }
            $users = get_users($user_args);
            foreach ($users as $u) {
                if (!($u instanceof WP_User)) {
                    continue;
                }
                $cust = new WC_Customer($u->ID);
                $full = trim($cust->get_billing_first_name() . ' ' . $cust->get_billing_last_name());
                if ($full === '') {
                    $full = $u->display_name;
                }
                $addr = implode(', ', array_filter(array(
                    trim((string) $cust->get_billing_address_1()),
                    trim((string) $cust->get_billing_city()),
                    trim((string) $cust->get_billing_state()),
                )));
                $push_result(array(
                    'customerId' => (int) $u->ID,
                    'name'       => $full,
                    'phone'      => (string) $cust->get_billing_phone(),
                    'email'      => (string) ($cust->get_billing_email() ? $cust->get_billing_email() : $u->user_email),
                    'address'    => $addr,
                    'orderCount' => (int) $cust->get_order_count(),
                ));
                if (count($results) >= 15) {
                    break;
                }
            }
        }

        wp_send_json_success(array('customers' => $results));
    }

    /**
     * AJAX: Create a genuine WooCommerce Order (HPOS-compatible) from Quick Order / POS Drawer.
     */
    public function ajax_pos_create_order()
    {
        $this->authorize_ajax();
        if (!current_user_can('edit_shop_orders')) {
            wp_send_json_error(array('message' => __('Bạn không có quyền tạo đơn hàng.', 'lx-landing')), 403);
        }

        $items_input    = isset($_POST['items']) && is_array($_POST['items']) ? wp_unslash($_POST['items']) : array();
        $customer_id    = isset($_POST['customer_id']) ? absint($_POST['customer_id']) : 0;
        $customer_name  = isset($_POST['customer_name']) ? sanitize_text_field(wp_unslash($_POST['customer_name'])) : '';
        $customer_phone = isset($_POST['customer_phone']) ? sanitize_text_field(wp_unslash($_POST['customer_phone'])) : '';
        $customer_email = isset($_POST['customer_email']) ? sanitize_email(wp_unslash($_POST['customer_email'])) : '';
        $address        = isset($_POST['address']) ? sanitize_text_field(wp_unslash($_POST['address'])) : '';
        $payment_method = isset($_POST['payment_method']) ? sanitize_key(wp_unslash($_POST['payment_method'])) : 'pos_cash';
        $order_status   = isset($_POST['order_status']) ? sanitize_key(wp_unslash($_POST['order_status'])) : 'processing';
        $note           = isset($_POST['note']) ? sanitize_textarea_field(wp_unslash($_POST['note'])) : '';
        $include_ship   = !isset($_POST['include_shipping']) || (string) $_POST['include_shipping'] === '1' || (string) $_POST['include_shipping'] === 'true';

        if (empty($items_input)) {
            wp_send_json_error(array('message' => __('Đơn hàng chưa có sản phẩm nào.', 'lx-landing')), 400);
        }

        if (trim($customer_name) === '' && $customer_id <= 0) {
            wp_send_json_error(array('message' => __('Vui lòng nhập tên hoặc chọn khách hàng.', 'lx-landing')), 400);
        }

        if (!in_array($order_status, array('pending', 'processing', 'completed', 'on-hold'), true)) {
            $order_status = 'processing';
        }

        try {
            $order = wc_create_order(array(
                'status'      => 'pending',
                'customer_id' => $customer_id > 0 ? $customer_id : 0,
                'created_via' => 'lx_pos_quick',
            ));

            if (is_wp_error($order) || !($order instanceof WC_Order)) {
                wp_send_json_error(array('message' => __('Không thể khởi tạo đơn hàng WooCommerce.', 'lx-landing')), 500);
            }

            $added_items = 0;
            foreach ($items_input as $entry) {
                $pid    = isset($entry['productId']) ? absint($entry['productId']) : 0;
                $var_id = isset($entry['variationId']) ? absint($entry['variationId']) : 0;
                $qty    = isset($entry['qty']) ? max(1, absint($entry['qty'])) : 1;
                $prod   = $pid ? wc_get_product($pid) : false;
                if (!$prod || !($prod instanceof WC_Product)) {
                    continue;
                }
                if ($prod->is_type('variable')) {
                    if ($var_id > 0) {
                        $var_prod = wc_get_product($var_id);
                        if ($var_prod && ($var_prod instanceof WC_Product_Variation) && (int) $var_prod->get_parent_id() === $pid) {
                            $prod = $var_prod;
                        }
                    } else {
                        $children = $prod->get_children();
                        if (!empty($children)) {
                            $var_prod = wc_get_product((int) $children[0]);
                            if ($var_prod) {
                                $prod = $var_prod;
                            }
                        }
                    }
                }
                if (!$prod->is_in_stock()) {
                    $order->delete(true);
                    wp_send_json_error(array(
                        'message' => __('Sản phẩm đã hết hàng, không thể tạo đơn: ', 'lx-landing') . $prod->get_name(),
                    ), 400);
                }
                $order->add_product($prod, $qty);
                $added_items++;
            }

            if ($added_items === 0) {
                $order->delete(true);
                wp_send_json_error(array('message' => __('Không có sản phẩm hợp lệ để thêm vào đơn hàng.', 'lx-landing')), 400);
            }

            $name_parts = preg_split('/\s+/', trim($customer_name));
            $first_name = !empty($name_parts) ? array_shift($name_parts) : __('Khách lẻ', 'lx-landing');
            $last_name  = !empty($name_parts) ? implode(' ', $name_parts) : '';

            $order->set_billing_first_name($first_name);
            $order->set_billing_last_name($last_name);
            $order->set_billing_phone($customer_phone);
            if ($customer_email !== '' && is_email($customer_email)) {
                $order->set_billing_email($customer_email);
            }
            if ($address !== '') {
                $order->set_billing_address_1($address);
                $order->set_shipping_first_name($first_name);
                $order->set_shipping_last_name($last_name);
                $order->set_shipping_address_1($address);
            }

            $payment_titles = array();
            foreach ($this->get_payment_options() as $opt) {
                $payment_titles[$opt['id']] = $opt['title'];
            }
            $order->set_payment_method($payment_method);
            $order->set_payment_method_title(isset($payment_titles[$payment_method]) ? $payment_titles[$payment_method] : $payment_method);

            if ($note !== '') {
                $order->set_customer_note($note);
            }

            if ($include_ship && function_exists('lx_woo_is_shipping_enabled') && lx_woo_is_shipping_enabled() && function_exists('lx_woo_get_shipping_fee')) {
                $shipping_fee = (float) lx_woo_get_shipping_fee();
                if ($shipping_fee > 0 && class_exists('WC_Order_Item_Shipping')) {
                    $shipping_item = new WC_Order_Item_Shipping();
                    $shipping_item->set_method_title(__('Phí vận chuyển', 'lx-landing'));
                    $shipping_item->set_method_id('lx_shipping');
                    $shipping_item->set_total($shipping_fee);
                    $order->add_item($shipping_item);
                }
            }

            $order->calculate_totals();
            $order->update_status($order_status, __('Tạo nhanh từ Product Dashboard / POS.', 'lx-landing'), true);
            $order->save();

            wp_send_json_success(array(
                'orderId'     => $order->get_id(),
                'orderNumber' => $order->get_order_number(),
                'totalFmt'    => $this->format_money_plain($order->get_total()),
                'editUrl'     => $order->get_edit_order_url(),
                'stats'       => $this->get_kpi_stats(),
            ));
        } catch (Exception $e) {
            wp_send_json_error(array('message' => $e->getMessage()), 500);
        }
    }
}

LX_Admin_Products_Dashboard::get_instance();
