<?php
/**
 * LX Kit Pro — Standalone Shared Product Card & Embed Shortcodes
 *
 * Cung cấp 1 component Card Product dùng chung cho toàn bộ plugin LX Kit Pro
 * (Flash Sale, Lưới sản phẩm, Carousel sản phẩm, Single Card),
 * được đóng gói CSS/JS cô lập hoàn toàn (.lx-kit-woo-scope / .lx-kit-pcard)
 * để KHÔNG ảnh hưởng tới bất kỳ UI/CSS theme nào của khách hàng khi cài lẻ.
 *
 * Shortcodes:
 * - [lx_product_card id="123"]
 * - [lx_products type="latest|on_sale|bestseller|featured|flash_sale" columns="4" limit="8" layout="grid|carousel"]
 * - [lx_product_grid ...] (alias của [lx_products])
 * - [lx_flash_sale campaign="" columns="4" limit="12" layout="grid|carousel"]
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Đăng ký CSS & JS cho Card Product (chỉ enqueue khi render shortcode/widget).
 */
function lx_kit_pcard_register_assets()
{
    $css_path = LX_KIT_PRO_PATH . 'assets/css/lx-product-card.css';
    $js_path  = LX_KIT_PRO_PATH . 'assets/js/lx-product-card.js';

    $css_ver = file_exists($css_path) ? (string) filemtime($css_path) : LX_KIT_PRO_VERSION;
    $js_ver  = file_exists($js_path) ? (string) filemtime($js_path) : LX_KIT_PRO_VERSION;

    if (!wp_style_is('lx-kit-product-card', 'registered')) {
        wp_register_style(
            'lx-kit-product-card',
            LX_KIT_PRO_URL . 'assets/css/lx-product-card.css',
            [],
            $css_ver
        );
    }

    if (!wp_script_is('lx-kit-product-card', 'registered')) {
        wp_register_script(
            'lx-kit-product-card',
            LX_KIT_PRO_URL . 'assets/js/lx-product-card.js',
            ['jquery'],
            $js_ver,
            true
        );
    }
}
add_action('wp_enqueue_scripts', 'lx_kit_pcard_register_assets', 20);

/**
 * Nạp CSS/JS của Card Product khi sử dụng (hỗ trợ cả gọi trực tiếp trong shortcode).
 */
function lx_kit_pcard_enqueue_assets()
{
    if (is_admin() && !wp_doing_ajax()) {
        return;
    }

    lx_kit_pcard_register_assets();
    wp_enqueue_style('lx-kit-product-card');
    wp_enqueue_script('lx-kit-product-card');

    static $localized = false;
    if (!$localized) {
        $localized = true;
        wp_localize_script('lx-kit-product-card', 'lxKitPcardData', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('lx_kit_pcard_nonce'),
            'cartUrl' => function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/cart/'),
            'i18n'    => [
                'add'      => __('Thêm vào giỏ', 'lx-landing'),
                'adding'   => __('Đang thêm...', 'lx-landing'),
                'added'    => __('Đã thêm', 'lx-landing'),
                'viewCart' => __('Xem giỏ', 'lx-landing'),
                'ended'    => __('Đã kết thúc', 'lx-landing'),
                'error'    => __('Không thể thêm vào giỏ, vui lòng thử lại.', 'lx-landing'),
            ],
        ]);
    }
}

/**
 * Escape HTML an toàn chuẩn UTF-8.
 *
 * @param mixed $val
 * @return string
 */
function lx_kit_pcard_esc($val)
{
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
}

/**
 * Chuyển đổi chuỗi ngày giờ local WordPress sang timestamp mili-giây cho JS countdown.
 *
 * @param string $datetime_str Định dạng Y-m-d H:i:s
 * @return int
 */
function lx_kit_pcard_datetime_to_ms($datetime_str)
{
    $datetime_str = trim((string) $datetime_str);
    if ($datetime_str === '') {
        return 0;
    }

    if (function_exists('wp_timezone')) {
        try {
            $dt = new DateTimeImmutable($datetime_str, wp_timezone());
            return $dt->getTimestamp() * 1000;
        } catch (Exception $e) {
            // Fallback below
        }
    }

    $ts = strtotime($datetime_str);
    return $ts ? ($ts * 1000) : 0;
}

/**
 * Render 1 Card Product dùng chung, cô lập hoàn toàn khỏi CSS theme.
 *
 * @param int|WC_Product $product_input ID sản phẩm hoặc đối tượng WC_Product.
 * @param array          $args          Tùy chọn hiển thị.
 * @return string
 */
function lx_kit_render_product_card($product_input, $args = [])
{
    if (!function_exists('wc_get_product')) {
        return '';
    }

    $product = ($product_input instanceof WC_Product)
        ? $product_input
        : wc_get_product((int) $product_input);

    if (!$product || $product->get_status() !== 'publish') {
        return '';
    }

    lx_kit_pcard_enqueue_assets();

    $defaults = [
        'show_category'       => true,
        'show_rating'         => true,
        'show_add_to_cart'    => true,
        'show_progress'       => false,
        'show_discount_badge' => true,
        'fs_info'             => null,
        'card_class'          => '',
    ];
    $args = wp_parse_args($args, $defaults);

    $product_id = (int) $product->get_id();
    $permalink  = (string) get_permalink($product_id);
    $title      = (string) $product->get_name();
    $is_simple  = $product->is_type('simple');
    $is_var     = $product->is_type('variable');
    $in_stock   = $product->is_in_stock();

    // Tự động nhận diện Flash Sale nếu chưa truyền fs_info
    $fs_info = is_array($args['fs_info']) ? $args['fs_info'] : null;
    if ($fs_info === null && function_exists('lx_get_active_flash_sale')) {
        $active_fs = lx_get_active_flash_sale();
        if (is_array($active_fs) && isset($active_fs[$product_id])) {
            $fs_info = $active_fs[$product_id];
            $fs_info['sold_qty'] = (int) get_post_meta($product_id, $fs_info['meta_key'], true);
        }
    }

    $has_fs_active = false;
    $fs_sold       = 0;
    $fs_total      = 0;
    $fs_discount   = 0;
    $fs_sold_out   = false;

    if (is_array($fs_info) && !empty($fs_info['total_qty'])) {
        $fs_total    = max(0, (int) $fs_info['total_qty']);
        $fs_sold     = isset($fs_info['sold_qty'])
            ? max(0, (int) $fs_info['sold_qty'])
            : (!empty($fs_info['meta_key']) ? max(0, (int) get_post_meta($product_id, $fs_info['meta_key'], true)) : 0);
        $fs_discount = isset($fs_info['discount_percent']) ? (float) $fs_info['discount_percent'] : 0;
        $fs_sold_out = ($fs_total > 0 && $fs_sold >= $fs_total);
        $user_limit_reached = function_exists('lx_fs_user_has_reached_limit') && lx_fs_user_has_reached_limit($product_id, $fs_info);
        $has_fs_active = $in_stock && !$fs_sold_out && !$user_limit_reached && $fs_discount > 0;
    }

    // Hình ảnh sản phẩm (có fallback placeholder của WooCommerce)
    $thumb_id  = (int) $product->get_image_id();
    $thumb_url = $thumb_id ? wp_get_attachment_image_url($thumb_id, 'woocommerce_thumbnail') : '';
    if (!$thumb_url && $thumb_id) {
        $thumb_url = wp_get_attachment_image_url($thumb_id, 'medium');
    }
    if (!$thumb_url && function_exists('wc_placeholder_img_src')) {
        $thumb_url = wc_placeholder_img_src('woocommerce_thumbnail');
    }
    $thumb_alt = $thumb_id ? (string) get_post_meta($thumb_id, '_wp_attachment_image_alt', true) : '';
    if ($thumb_alt === '') {
        $thumb_alt = $title;
    }

    // Danh mục đầu tiên (bỏ qua "Chưa phân loại" / uncategorized)
    $cat_name = '';
    if (!empty($args['show_category'])) {
        $terms = get_the_terms($product_id, 'product_cat');
        if (!is_wp_error($terms) && !empty($terms)) {
            $default_cat_id = (int) get_option('default_product_cat', 0);
            foreach ($terms as $term) {
                if (!$term || !isset($term->name)) {
                    continue;
                }
                $slug = isset($term->slug) ? strtolower((string) $term->slug) : '';
                if (($default_cat_id > 0 && (int) $term->term_id === $default_cat_id)
                    || strpos($slug, 'uncategorized') === 0
                    || strpos($slug, 'chua-phan-loai') === 0) {
                    continue;
                }
                $cat_name = (string) $term->name;
                break;
            }
        }
    }

    // Tính giá hiển thị & % giảm giá
    $price_main_html = '';
    $price_old_html  = '';
    $discount_pct    = 0;

    if ($is_var) {
        $min_price = (float) $product->get_variation_price('min', true);
        $max_price = (float) $product->get_variation_price('max', true);
        $min_reg   = (float) $product->get_variation_regular_price('min', true);

        if ($min_price > 0) {
            if ($max_price > $min_price) {
                $price_main_html = wc_price($min_price) . ' <span class="lx-kit-pcard__price-sep">–</span> ' . wc_price($max_price);
            } else {
                $price_main_html = wc_price($min_price);
                if ($min_reg > $min_price) {
                    $price_old_html = wc_price($min_reg);
                    $discount_pct   = (int) round((($min_reg - $min_price) / $min_reg) * 100);
                }
            }
        } else {
            $price_main_html = '<span class="lx-kit-pcard__price-contact">' . lx_kit_pcard_esc(__('Liên hệ', 'lx-landing')) . '</span>';
        }
        if ($has_fs_active) {
            $discount_pct = (int) round($fs_discount);
        }
    } else {
        $regular_price = (float) $product->get_regular_price();
        $active_price  = $product->get_price() !== '' ? (float) $product->get_price() : 0.0;

        // Nếu đang preview trong admin & sản phẩm đang nằm trong Flash Sale
        if ($has_fs_active && $regular_price > 0 && is_admin()) {
            $active_price = $regular_price * (1 - $fs_discount / 100);
        }

        if ($active_price > 0) {
            $price_main_html = wc_price($active_price);
            if ($regular_price > $active_price) {
                $price_old_html = wc_price($regular_price);
                $discount_pct   = (int) round((($regular_price - $active_price) / $regular_price) * 100);
            }
        } elseif ($regular_price > 0) {
            $price_main_html = wc_price($regular_price);
        } else {
            $price_main_html = '<span class="lx-kit-pcard__price-contact">' . lx_kit_pcard_esc(__('Liên hệ', 'lx-landing')) . '</span>';
        }

        if ($has_fs_active && $discount_pct <= 0) {
            $discount_pct = (int) round($fs_discount);
        }
    }

    // Đánh giá & Lượt bán
    $rating_avg   = (float) $product->get_average_rating();
    $rating_count = (int) $product->get_rating_count();
    $total_sales  = (int) $product->get_total_sales();

    // Thanh tiến trình Flash Sale
    $show_progress = !empty($args['show_progress']) && is_array($fs_info) && $fs_total > 0;
    $progress_pct  = 0;
    if ($show_progress) {
        $progress_pct = min(100, max(0, (int) round(($fs_sold / $fs_total) * 100)));
        if ($fs_sold > 0 && $progress_pct < 8) {
            $progress_pct = 8;
        }
    }

    $extra_cls = trim((string) $args['card_class']);
    $card_cls  = 'lx-kit-pcard'
        . ($has_fs_active ? ' is-flash-sale' : '')
        . (!$in_stock ? ' is-out-of-stock' : '')
        . ($extra_cls !== '' ? ' ' . $extra_cls : '');

    ob_start();
    ?>
    <article class="<?php echo lx_kit_pcard_esc($card_cls); ?>" data-product-id="<?php echo $product_id; ?>">
        <div class="lx-kit-pcard__media">
            <a class="lx-kit-pcard__thumb-link" href="<?php echo esc_url($permalink); ?>" aria-label="<?php echo lx_kit_pcard_esc($title); ?>">
                <?php if ($thumb_url) : ?>
                    <img class="lx-kit-pcard__thumb" src="<?php echo esc_url($thumb_url); ?>" alt="<?php echo lx_kit_pcard_esc($thumb_alt); ?>" loading="lazy" />
                <?php endif; ?>
            </a>

            <div class="lx-kit-pcard__badges">
                <?php if (!empty($args['show_discount_badge']) && $discount_pct > 0) : ?>
                    <?php if ($has_fs_active) : ?>
                        <span class="lx-kit-pcard__badge is-flash">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M13 2L4 14h7l-1 8 10-12h-7l1-8z"/></svg>
                            <span>-<?php echo (int) $discount_pct; ?>%</span>
                        </span>
                    <?php else : ?>
                        <span class="lx-kit-pcard__badge is-sale">-<?php echo (int) $discount_pct; ?>%</span>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if (!$in_stock) : ?>
                    <span class="lx-kit-pcard__badge is-soldout"><?php echo lx_kit_pcard_esc(__('Hết hàng', 'lx-landing')); ?></span>
                <?php elseif ($fs_sold_out && $show_progress) : ?>
                    <span class="lx-kit-pcard__badge is-soldout"><?php echo lx_kit_pcard_esc(__('Hết suất Sale', 'lx-landing')); ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="lx-kit-pcard__body">
            <?php if ($cat_name !== '') : ?>
                <div class="lx-kit-pcard__cat"><?php echo lx_kit_pcard_esc($cat_name); ?></div>
            <?php endif; ?>

            <h3 class="lx-kit-pcard__title">
                <a class="lx-kit-pcard__title-link" href="<?php echo esc_url($permalink); ?>"><?php echo lx_kit_pcard_esc($title); ?></a>
            </h3>

            <?php if (!empty($args['show_rating']) && ($rating_count > 0 || $total_sales > 0)) : ?>
                <div class="lx-kit-pcard__meta">
                    <?php if ($rating_count > 0) : ?>
                        <span class="lx-kit-pcard__rating" title="<?php echo lx_kit_pcard_esc(sprintf(__('%s / 5 sao', 'lx-landing'), number_format($rating_avg, 1))); ?>">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="#f59e0b" aria-hidden="true"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                            <span><?php echo lx_kit_pcard_esc(number_format($rating_avg, 1)); ?></span>
                            <span class="lx-kit-pcard__rating-cnt">(<?php echo (int) $rating_count; ?>)</span>
                        </span>
                    <?php endif; ?>
                    <?php if ($total_sales > 0) : ?>
                        <span class="lx-kit-pcard__sold-stat"><?php echo lx_kit_pcard_esc(sprintf(__('Đã bán %d', 'lx-landing'), $total_sales)); ?></span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="lx-kit-pcard__price-row">
                <span class="lx-kit-pcard__price-current"><?php echo wp_kses_post($price_main_html); ?></span>
                <?php if ($price_old_html !== '') : ?>
                    <del class="lx-kit-pcard__price-old"><?php echo wp_kses_post($price_old_html); ?></del>
                <?php endif; ?>
            </div>

            <?php if ($show_progress) : ?>
                <div class="lx-kit-pcard__progress-wrap">
                    <div class="lx-kit-pcard__progress-bar<?php echo $fs_sold_out ? ' is-soldout' : ''; ?>">
                        <span class="lx-kit-pcard__progress-fill<?php echo $progress_pct >= 80 ? ' is-hot' : ''; ?>" style="width: <?php echo (int) $progress_pct; ?>%;"></span>
                        <span class="lx-kit-pcard__progress-text">
                            <?php if ($fs_sold_out) : ?>
                                <?php echo lx_kit_pcard_esc(__('Đã hết suất Flash Sale', 'lx-landing')); ?>
                            <?php else : ?>
                                <?php echo lx_kit_pcard_esc(sprintf(__('Đã bán %d/%d', 'lx-landing'), min($fs_sold, $fs_total), $fs_total)); ?>
                            <?php endif; ?>
                        </span>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($args['show_add_to_cart'])) : ?>
                <div class="lx-kit-pcard__actions">
                    <?php if ($is_simple && $product->is_purchasable() && $in_stock) : ?>
                        <button type="button"
                                class="lx-kit-pcard__btn lx-kit-add-to-cart-btn"
                                data-product-id="<?php echo $product_id; ?>"
                                data-quantity="1">
                            <svg class="lx-kit-pcard__btn-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                            <span class="lx-kit-pcard__btn-label"><?php echo lx_kit_pcard_esc(__('Thêm vào giỏ', 'lx-landing')); ?></span>
                        </button>
                        <a class="lx-kit-pcard__cart-link" href="<?php echo esc_url(function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/cart/')); ?>" style="display:none;">
                            <?php echo lx_kit_pcard_esc(__('Xem giỏ →', 'lx-landing')); ?>
                        </a>
                    <?php elseif (!$in_stock) : ?>
                        <a href="<?php echo esc_url($permalink); ?>" class="lx-kit-pcard__btn is-secondary is-disabled">
                            <span><?php echo lx_kit_pcard_esc(__('Hết hàng', 'lx-landing')); ?></span>
                        </a>
                    <?php else : ?>
                        <a href="<?php echo esc_url($permalink); ?>" class="lx-kit-pcard__btn is-secondary">
                            <span><?php echo lx_kit_pcard_esc($is_var ? __('Chọn phân loại', 'lx-landing') : __('Xem chi tiết', 'lx-landing')); ?></span>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </article>
    <?php
    return ob_get_clean();
}

/**
 * Render lưới hoặc carousel các Card Product dùng chung.
 *
 * @param array $items Danh sách WC_Product hoặc ['product' => WC_Product|int, 'fs_info' => array].
 * @param array $args  Tùy chọn grid/carousel và card.
 * @return string
 */
function lx_kit_render_product_grid($items, $args = [])
{
    if (empty($items) || !is_array($items)) {
        return '';
    }

    lx_kit_pcard_enqueue_assets();

    $defaults = [
        'columns'             => 4,
        'columns_tablet'      => 3,
        'columns_mobile'      => 2,
        'layout'              => 'grid', // 'grid' | 'carousel'
        'show_category'       => true,
        'show_rating'         => true,
        'show_add_to_cart'    => true,
        'show_progress'       => false,
        'show_discount_badge' => true,
        'wrap_scope'          => true,
        'grid_class'          => '',
    ];
    $args = wp_parse_args($args, $defaults);

    $cols_desktop = max(1, min(6, (int) $args['columns']));
    $cols_tablet  = max(1, min(4, (int) $args['columns_tablet']));
    $cols_mobile  = max(1, min(3, (int) $args['columns_mobile']));
    $layout       = ($args['layout'] === 'carousel') ? 'carousel' : 'grid';

    $cards_html = '';
    foreach ($items as $entry) {
        $prod_obj = $entry;
        $fs_info  = null;
        if (is_array($entry) && isset($entry['product'])) {
            $prod_obj = $entry['product'];
            $fs_info  = isset($entry['fs_info']) ? $entry['fs_info'] : null;
        }
        $cards_html .= lx_kit_render_product_card($prod_obj, [
            'show_category'       => $args['show_category'],
            'show_rating'         => $args['show_rating'],
            'show_add_to_cart'    => $args['show_add_to_cart'],
            'show_progress'       => $args['show_progress'],
            'show_discount_badge' => $args['show_discount_badge'],
            'fs_info'             => $fs_info,
        ]);
    }

    if ($cards_html === '') {
        return '';
    }

    $style_vars = sprintf(
        '--lx-pc-cols:%d;--lx-pc-cols-tablet:%d;--lx-pc-cols-mobile:%d;',
        $cols_desktop,
        $cols_tablet,
        $cols_mobile
    );

    $container_cls = 'lx-kit-pgrid lx-kit-pgrid--' . $layout
        . ($args['grid_class'] !== '' ? ' ' . trim((string) $args['grid_class']) : '');

    ob_start();
    if (!empty($args['wrap_scope'])) {
        echo '<div class="lx-kit-woo-scope">';
    }
    ?>
    <div class="lx-kit-pgrid-outer<?php echo $layout === 'carousel' ? ' is-carousel' : ''; ?>" style="<?php echo lx_kit_pcard_esc($style_vars); ?>">
        <?php if ($layout === 'carousel') : ?>
            <button type="button" class="lx-kit-pgrid-nav is-prev" aria-label="<?php echo lx_kit_pcard_esc(__('Trước', 'lx-landing')); ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
            </button>
        <?php endif; ?>

        <div class="<?php echo lx_kit_pcard_esc($container_cls); ?>">
            <?php echo $cards_html; ?>
        </div>

        <?php if ($layout === 'carousel') : ?>
            <button type="button" class="lx-kit-pgrid-nav is-next" aria-label="<?php echo lx_kit_pcard_esc(__('Tiếp', 'lx-landing')); ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
            </button>
        <?php endif; ?>
    </div>
    <?php
    if (!empty($args['wrap_scope'])) {
        echo '</div>';
    }
    return ob_get_clean();
}

/**
 * Shortcode [lx_product_card id="123"] — Nhúng 1 card sản phẩm đơn lẻ ở bất kỳ đâu.
 */
add_shortcode('lx_product_card', 'lx_kit_shortcode_single_product_card');
function lx_kit_shortcode_single_product_card($atts)
{
    if (!class_exists('WooCommerce')) {
        return '';
    }

    $atts = shortcode_atts([
        'id'                  => 0,
        'show_category'       => '1',
        'show_rating'         => '1',
        'show_add_to_cart'    => '1',
        'show_progress'       => '0',
        'show_discount_badge' => '1',
    ], $atts, 'lx_product_card');

    $pid = absint($atts['id']);
    if ($pid <= 0) {
        return '';
    }

    $card = lx_kit_render_product_card($pid, [
        'show_category'       => ($atts['show_category'] !== '0'),
        'show_rating'         => ($atts['show_rating'] !== '0'),
        'show_add_to_cart'    => ($atts['show_add_to_cart'] !== '0'),
        'show_progress'       => ($atts['show_progress'] === '1'),
        'show_discount_badge' => ($atts['show_discount_badge'] !== '0'),
    ]);

    if ($card === '') {
        return '';
    }

    return '<div class="lx-kit-woo-scope lx-kit-pcard-single-wrap">' . $card . '</div>';
}

/**
 * Shortcode [lx_products] / [lx_product_grid] — Nhúng lưới/carousel sản phẩm dùng chung.
 */
add_shortcode('lx_products', 'lx_kit_shortcode_products_grid');
add_shortcode('lx_product_grid', 'lx_kit_shortcode_products_grid');
function lx_kit_shortcode_products_grid($atts)
{
    if (!class_exists('WooCommerce') || !function_exists('wc_get_products')) {
        return '';
    }

    $atts = shortcode_atts([
        'title'               => '',
        'ids'                 => '',
        'category'            => '',
        'type'                => 'latest', // latest | featured | on_sale | bestseller | flash_sale
        'limit'               => '8',
        'columns'             => '4',
        'columns_tablet'      => '3',
        'columns_mobile'      => '2',
        'layout'              => 'grid', // grid | carousel
        'orderby'             => 'date', // date | price | price_desc | popularity | rating | rand
        'show_category'       => '1',
        'show_rating'         => '1',
        'show_add_to_cart'    => '1',
        'show_progress'       => '0',
        'show_discount_badge' => '1',
        'empty_text'          => '',
    ], $atts, 'lx_products');

    $limit   = max(1, min(48, (int) $atts['limit']));
    $type    = sanitize_key((string) $atts['type']);
    $orderby = sanitize_key((string) $atts['orderby']);

    // Nếu chọn type="flash_sale", lấy trực tiếp danh sách sản phẩm đang Flash Sale
    if ($type === 'flash_sale') {
        return lx_kit_shortcode_flash_sale([
            'limit'               => $limit,
            'columns'             => $atts['columns'],
            'columns_tablet'      => $atts['columns_tablet'],
            'columns_mobile'      => $atts['columns_mobile'],
            'layout'              => $atts['layout'],
            'title'               => $atts['title'],
            'show_category'       => $atts['show_category'],
            'show_rating'         => $atts['show_rating'],
            'show_add_to_cart'    => $atts['show_add_to_cart'],
            'show_progress'       => ($atts['show_progress'] !== '0') ? '1' : '0',
            'hide_when_empty'     => $atts['empty_text'] === '' ? '1' : '0',
            'empty_text'          => $atts['empty_text'],
        ]);
    }

    $query_args = [
        'status' => 'publish',
        'limit'  => $limit,
        'return' => 'objects',
    ];

    if (trim((string) $atts['ids']) !== '') {
        $ids = array_values(array_filter(array_map('absint', explode(',', (string) $atts['ids']))));
        if (!empty($ids)) {
            $query_args['include'] = $ids;
            $query_args['orderby'] = 'post__in';
            $query_args['limit']   = count($ids);
        }
    }

    if (trim((string) $atts['category']) !== '') {
        $cats = array_values(array_filter(array_map('trim', explode(',', (string) $atts['category']))));
        if (!empty($cats)) {
            $slugs = [];
            foreach ($cats as $c) {
                if (is_numeric($c)) {
                    $term = get_term((int) $c, 'product_cat');
                    if ($term && !is_wp_error($term)) {
                        $slugs[] = $term->slug;
                    }
                } else {
                    $slugs[] = sanitize_title($c);
                }
            }
            if (!empty($slugs)) {
                $query_args['category'] = $slugs;
            }
        }
    }

    if ($type === 'featured') {
        $query_args['featured'] = true;
    } elseif ($type === 'on_sale') {
        $sale_ids = function_exists('wc_get_product_ids_on_sale') ? wc_get_product_ids_on_sale() : [];
        if (empty($sale_ids)) {
            return $atts['empty_text'] !== '' ? '<div class="lx-kit-woo-scope"><p class="lx-kit-pgrid-empty">' . lx_kit_pcard_esc($atts['empty_text']) . '</p></div>' : '';
        }
        $query_args['include'] = !empty($query_args['include'])
            ? array_values(array_intersect($query_args['include'], $sale_ids))
            : $sale_ids;
        if (empty($query_args['include'])) {
            return $atts['empty_text'] !== '' ? '<div class="lx-kit-woo-scope"><p class="lx-kit-pgrid-empty">' . lx_kit_pcard_esc($atts['empty_text']) . '</p></div>' : '';
        }
    } elseif ($type === 'bestseller') {
        $query_args['orderby'] = 'meta_value_num';
        $query_args['meta_key'] = 'total_sales';
        $query_args['order']   = 'DESC';
    }

    if (empty($query_args['orderby'])) {
        switch ($orderby) {
            case 'price':
                $query_args['orderby'] = 'price';
                $query_args['order']   = 'ASC';
                break;
            case 'price_desc':
                $query_args['orderby'] = 'price';
                $query_args['order']   = 'DESC';
                break;
            case 'popularity':
                $query_args['orderby'] = 'popularity';
                break;
            case 'rating':
                $query_args['orderby'] = 'rating';
                break;
            case 'rand':
                $query_args['orderby'] = 'rand';
                break;
            default:
                $query_args['orderby'] = 'date';
                $query_args['order']   = 'DESC';
                break;
        }
    }

    $products = wc_get_products($query_args);
    if (empty($products)) {
        return $atts['empty_text'] !== ''
            ? '<div class="lx-kit-woo-scope"><p class="lx-kit-pgrid-empty">' . lx_kit_pcard_esc($atts['empty_text']) . '</p></div>'
            : '';
    }

    lx_kit_pcard_enqueue_assets();

    $grid_html = lx_kit_render_product_grid($products, [
        'columns'             => (int) $atts['columns'],
        'columns_tablet'      => (int) $atts['columns_tablet'],
        'columns_mobile'      => (int) $atts['columns_mobile'],
        'layout'              => $atts['layout'],
        'show_category'       => ($atts['show_category'] !== '0'),
        'show_rating'         => ($atts['show_rating'] !== '0'),
        'show_add_to_cart'    => ($atts['show_add_to_cart'] !== '0'),
        'show_progress'       => ($atts['show_progress'] === '1'),
        'show_discount_badge' => ($atts['show_discount_badge'] !== '0'),
        'wrap_scope'          => false,
    ]);

    if ($grid_html === '') {
        return '';
    }

    ob_start();
    ?>
    <section class="lx-kit-woo-scope lx-kit-products-section">
        <?php if (trim((string) $atts['title']) !== '') : ?>
            <div class="lx-kit-section-head">
                <h2 class="lx-kit-section-title"><?php echo lx_kit_pcard_esc($atts['title']); ?></h2>
            </div>
        <?php endif; ?>
        <?php echo $grid_html; ?>
    </section>
    <?php
    return ob_get_clean();
}

/**
 * Shortcode [lx_flash_sale] — Hiển thị khu vực Flash Sale độc lập (Header đếm ngược + Card Product dùng chung).
 */
add_shortcode('lx_flash_sale', 'lx_kit_shortcode_flash_sale');
function lx_kit_shortcode_flash_sale($atts)
{
    if (!class_exists('WooCommerce') || !function_exists('wc_get_product')) {
        return '';
    }

    $atts = shortcode_atts([
        'campaign'            => '', // Số thứ tự chiến dịch (1, 2...) hoặc tên chiến dịch; để trống = tự lấy đang chạy
        'title'               => '',
        'limit'               => '12',
        'columns'             => '4',
        'columns_tablet'      => '3',
        'columns_mobile'      => '2',
        'layout'              => 'grid', // grid | carousel
        'show_timer'          => '1',
        'show_progress'       => '1',
        'show_category'       => '1',
        'show_rating'         => '1',
        'show_add_to_cart'    => '1',
        'show_discount_badge' => '1',
        'hide_when_empty'     => '1',
        'empty_text'          => '',
    ], $atts, 'lx_flash_sale');

    $empty_out = '';
    if ($atts['hide_when_empty'] === '0' && trim((string) $atts['empty_text']) !== '') {
        lx_kit_pcard_enqueue_assets();
        $empty_out = '<div class="lx-kit-woo-scope"><p class="lx-kit-pgrid-empty">' . lx_kit_pcard_esc($atts['empty_text']) . '</p></div>';
    }

    if (!function_exists('lx_fs_get_active_campaigns_detailed')) {
        return $empty_out;
    }

    $active_campaigns = lx_fs_get_active_campaigns_detailed();
    if (empty($active_campaigns)) {
        return $empty_out;
    }

    $campaign_filter = trim((string) $atts['campaign']);
    $selected_campaign = null;

    if ($campaign_filter !== '' && strtolower($campaign_filter) !== 'all') {
        if (is_numeric($campaign_filter)) {
            $target_idx = (int) $campaign_filter;
            foreach ($active_campaigns as $c) {
                if ((int) $c['index'] === $target_idx) {
                    $selected_campaign = $c;
                    break;
                }
            }
        } else {
            foreach ($active_campaigns as $c) {
                if (mb_stripos($c['name'], $campaign_filter) !== false) {
                    $selected_campaign = $c;
                    break;
                }
            }
        }
        if ($selected_campaign === null) {
            return $empty_out;
        }
    } else {
        $selected_campaign = reset($active_campaigns);
    }

    $limit      = max(1, min(48, (int) $atts['limit']));
    $items_data = [];
    $seen_pids  = [];

    $source_campaigns = ($campaign_filter === '' || strtolower($campaign_filter) === 'all')
        ? $active_campaigns
        : [$selected_campaign];

    foreach ($source_campaigns as $camp) {
        if (empty($camp['items']) || !is_array($camp['items'])) {
            continue;
        }
        foreach ($camp['items'] as $fs_item) {
            $pid = (int) ($fs_item['product_id'] ?? 0);
            if ($pid <= 0 || isset($seen_pids[$pid])) {
                continue;
            }
            $product = wc_get_product($pid);
            if (!$product || $product->get_status() !== 'publish') {
                continue;
            }
            $seen_pids[$pid] = true;
            $items_data[] = [
                'product' => $product,
                'fs_info' => $fs_item,
            ];
            if (count($items_data) >= $limit) {
                break 2;
            }
        }
    }

    if (empty($items_data)) {
        return $empty_out;
    }

    lx_kit_pcard_enqueue_assets();

    $heading = trim((string) $atts['title']);
    if ($heading === '') {
        $heading = !empty($selected_campaign['name']) ? (string) $selected_campaign['name'] : __('FLASH SALE', 'lx-landing');
    }
    $end_ms     = (int) ($selected_campaign['end_timestamp_ms'] ?? 0);
    $show_timer = ($atts['show_timer'] !== '0') && ($end_ms > 0);

    $grid_html = lx_kit_render_product_grid($items_data, [
        'columns'             => (int) $atts['columns'],
        'columns_tablet'      => (int) $atts['columns_tablet'],
        'columns_mobile'      => (int) $atts['columns_mobile'],
        'layout'              => $atts['layout'],
        'show_category'       => ($atts['show_category'] !== '0'),
        'show_rating'         => ($atts['show_rating'] !== '0'),
        'show_add_to_cart'    => ($atts['show_add_to_cart'] !== '0'),
        'show_progress'       => ($atts['show_progress'] !== '0'),
        'show_discount_badge' => ($atts['show_discount_badge'] !== '0'),
        'wrap_scope'          => false,
    ]);

    ob_start();
    ?>
    <section class="lx-kit-woo-scope lx-kit-fs-section">
        <div class="lx-kit-fs-header">
            <div class="lx-kit-fs-header__left">
                <span class="lx-kit-fs-header__bolt" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M13 2L4 14h7l-1 8 10-12h-7l1-8z"/></svg>
                </span>
                <div class="lx-kit-fs-header__titles">
                    <h2 class="lx-kit-fs-header__title"><?php echo lx_kit_pcard_esc($heading); ?></h2>
                    <span class="lx-kit-fs-header__tag"><?php echo lx_kit_pcard_esc(__('Đang diễn ra', 'lx-landing')); ?></span>
                </div>
            </div>

            <?php if ($show_timer) : ?>
                <div class="lx-kit-fs-countdown" data-endtime="<?php echo lx_kit_pcard_esc($end_ms); ?>">
                    <span class="lx-kit-fs-countdown__label"><?php echo lx_kit_pcard_esc(__('Kết thúc sau', 'lx-landing')); ?></span>
                    <div class="lx-kit-fs-countdown__boxes">
                        <span class="lx-kit-fs-box" data-unit="days" style="display:none;">00</span>
                        <span class="lx-kit-fs-sep" data-sep="days" style="display:none;">:</span>
                        <span class="lx-kit-fs-box" data-unit="hours">00</span>
                        <span class="lx-kit-fs-sep">:</span>
                        <span class="lx-kit-fs-box" data-unit="mins">00</span>
                        <span class="lx-kit-fs-sep">:</span>
                        <span class="lx-kit-fs-box" data-unit="secs">00</span>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="lx-kit-fs-body">
            <?php echo $grid_html; ?>
        </div>
    </section>
    <?php
    return ob_get_clean();
}

/**
 * AJAX Thêm vào giỏ hàng từ Card Product dùng chung.
 */
add_action('wp_ajax_lx_kit_pcard_add_to_cart', 'lx_kit_pcard_ajax_add_to_cart');
add_action('wp_ajax_nopriv_lx_kit_pcard_add_to_cart', 'lx_kit_pcard_ajax_add_to_cart');
function lx_kit_pcard_ajax_add_to_cart()
{
    if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'lx_kit_pcard_nonce')) {
        wp_send_json_error(['message' => __('Phiên làm việc không hợp lệ.', 'lx-landing')]);
    }

    if (!class_exists('WooCommerce') || !function_exists('WC') || !WC()->cart) {
        wp_send_json_error(['message' => __('Giỏ hàng hiện không khả dụng.', 'lx-landing')]);
    }

    $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
    $quantity   = isset($_POST['quantity']) ? max(1, min(99, absint($_POST['quantity']))) : 1;

    if ($product_id <= 0) {
        wp_send_json_error(['message' => __('Sản phẩm không hợp lệ.', 'lx-landing')]);
    }

    $product = wc_get_product($product_id);
    if (!$product || !$product->is_type('simple') || !$product->is_purchasable() || !$product->is_in_stock()) {
        wp_send_json_error(['message' => __('Sản phẩm không thể thêm trực tiếp vào giỏ hàng.', 'lx-landing')]);
    }

    $passed = apply_filters('woocommerce_add_to_cart_validation', true, $product_id, $quantity);
    if (!$passed) {
        wp_send_json_error(['message' => __('Không đạt điều kiện thêm vào giỏ hàng.', 'lx-landing')]);
    }

    $cart_key = WC()->cart->add_to_cart($product_id, $quantity);
    if (!$cart_key) {
        wp_send_json_error(['message' => __('Không thể thêm sản phẩm vào giỏ hàng.', 'lx-landing')]);
    }

    WC()->cart->calculate_totals();
    $fragments = apply_filters('woocommerce_add_to_cart_fragments', []);

    wp_send_json_success([
        'product_id' => $product_id,
        'cart_count' => WC()->cart->get_cart_contents_count(),
        'cart_hash'  => WC()->cart->get_cart_hash(),
        'cart_url'   => wc_get_cart_url(),
        'fragments'  => $fragments,
    ]);
}
