<?php
/**
 * WooCommerce Product Quick View
 *
 * Adds a Quick View button to every product card in product loops
 * and renders a lightweight AJAX Quick View modal.
 *
 * @package LXLanding
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Escape string safely in UTF-8 without WP default esc_* helpers.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function lx_qv_esc($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Kiểm tra trạng thái Bật/Tắt tính năng Xem nhanh (LX Woo Settings > UI Template).
 *
 * @return bool
 */
function lx_qv_is_enabled() {
    return true;
}

/**
 * Open thumbnail wrapper in product loop so the Quick View button positions cleanly over the image.
 */
function lx_qv_loop_thumb_wrap_start() {
    global $product;
    if (!($product instanceof WC_Product)) {
        return;
    }
    echo '<div class="lx_loop_thumb_container">';
}
add_action('woocommerce_before_shop_loop_item', 'lx_qv_loop_thumb_wrap_start', 5);

/**
 * Render Quick View button inside the product thumbnail container.
 */
function lx_qv_loop_button() {
    if (!lx_qv_is_enabled()) {
        return;
    }

    global $product;
    if (!($product instanceof WC_Product)) {
        return;
    }

    $product_id   = (int) $product->get_id();
    $product_name = (string) $product->get_name();
    $btn_label    = __('Xem nhanh', 'lx-landing');
    $aria_label   = $btn_label . ' ' . $product_name;

    echo '<button type="button" class="lx_quick_view_btn"'
        . ' data-product-id="' . $product_id . '"'
        . ' aria-label="' . lx_qv_esc($aria_label) . '"'
        . ' title="' . lx_qv_esc($btn_label) . '">'
        . '<i class="fa-regular fa-eye" aria-hidden="true"></i>'
        . '</button>';
}
add_action('woocommerce_before_shop_loop_item_title', 'lx_qv_loop_button', 22);

/**
 * Close thumbnail wrapper in product loop.
 */
function lx_qv_loop_thumb_wrap_end() {
    global $product;
    if (!($product instanceof WC_Product)) {
        return;
    }
    echo '</div>';
}
add_action('woocommerce_before_shop_loop_item_title', 'lx_qv_loop_thumb_wrap_end', 25);

/**
 * Enqueue Quick View script and variation scripts on frontend pages.
 */
function lx_qv_enqueue_assets() {
    if (is_admin() || !class_exists('WooCommerce') || !lx_qv_is_enabled()) {
        return;
    }
    if (function_exists('lx_woo_ui_is_woo_page') && !lx_woo_ui_is_woo_page()) {
        return;
    }

    wp_enqueue_script('wc-add-to-cart-variation');

    $script_path = LX_WOO_PATH . 'assets/js/quick-view.js';
    $script_url  = LX_WOO_URL . 'assets/js/quick-view.js';
    $version     = file_exists($script_path) ? filemtime($script_path) : CHILD_THEME_VERSION;

    $deps = ['jquery', 'wc-add-to-cart-variation'];
    if (wp_script_is('lx-landing-woocommerce-js', 'registered')) {
        $deps[] = 'lx-landing-woocommerce-js';
    } elseif (wp_script_is('lx-kit-woo-ui', 'registered')) {
        $deps[] = 'lx-kit-woo-ui';
    }

    wp_enqueue_script(
        'lx-woo-quick-view',
        $script_url,
        $deps,
        $version,
        true
    );

    $cart_disabled = function_exists('lx_woo_is_cart_page_disabled') && lx_woo_is_cart_page_disabled();
    $checkout_url  = function_exists('wc_get_checkout_url') ? wc_get_checkout_url() : '';

    wp_localize_script('lx-woo-quick-view', 'lxQuickViewData', [
        'ajaxUrl'      => admin_url('admin-ajax.php'),
        'nonce'        => wp_create_nonce('lx_quick_view_nonce'),
        'cartUrl'      => $cart_disabled ? $checkout_url : (function_exists('wc_get_cart_url') ? wc_get_cart_url() : ''),
        'checkoutUrl'  => $checkout_url,
        'i18n'         => [
            'loading'       => __('Đang tải sản phẩm...', 'lx-landing'),
            'loadError'     => __('Không thể tải thông tin sản phẩm. Vui lòng thử lại.', 'lx-landing'),
            'selectOption'  => __('Vui lòng chọn đầy đủ thuộc tính sản phẩm.', 'lx-landing'),
            'adding'        => __('Đang thêm...', 'lx-landing'),
            'added'         => __('Đã thêm vào giỏ hàng', 'lx-landing'),
            'viewCart'      => $cart_disabled ? __('Thanh toán ngay', 'lx-landing') : __('Xem giỏ hàng', 'lx-landing'),
            'addError'      => __('Không thể thêm sản phẩm vào giỏ hàng.', 'lx-landing'),
        ],
    ]);
}
add_action('wp_enqueue_scripts', 'lx_qv_enqueue_assets', 110);

/**
 * Render Quick View modal shell in footer.
 */
function lx_qv_render_modal_shell() {
    if (!class_exists('WooCommerce') || !lx_qv_is_enabled()) {
        return;
    }
    if (function_exists('lx_woo_ui_is_woo_page') && !lx_woo_ui_is_woo_page()) {
        return;
    }
    $close_label = __('Đóng', 'lx-landing');
    ?>
    <div class="modal fade lx_qv_modal" id="lxQuickViewModal" tabindex="-1" role="dialog" aria-labelledby="lxQuickViewModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
            <div class="modal-content">
                <button type="button" class="lx_qv_close" data-dismiss="modal" aria-label="<?php echo lx_qv_esc($close_label); ?>">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
                <div class="modal-body lx_qv_modal_body" id="lxQuickViewBody"></div>
            </div>
        </div>
    </div>
    <?php
}
add_action('wp_footer', 'lx_qv_render_modal_shell', 40);

/**
 * Calculate product sale percentage for Quick View badge.
 *
 * @param WC_Product $product Product instance.
 * @return int
 */
function lx_qv_get_sale_percentage($product) {
    if (!$product || !$product->is_on_sale()) {
        return 0;
    }

    if ($product->is_type('variable')) {
        $max_pct    = 0;
        $variations = $product->get_available_variations();
        foreach ($variations as $variation) {
            $reg  = isset($variation['display_regular_price']) ? (float) $variation['display_regular_price'] : 0;
            $sale = isset($variation['display_price']) ? (float) $variation['display_price'] : 0;
            if ($reg > 0 && $reg > $sale) {
                $pct = (int) round((($reg - $sale) / $reg) * 100);
                if ($pct > $max_pct) {
                    $max_pct = $pct;
                }
            }
        }
        return $max_pct;
    }

    $regular = (float) $product->get_regular_price();
    $sale    = (float) $product->get_sale_price();
    if ($regular > 0 && $regular > $sale) {
        return (int) round((($regular - $sale) / $regular) * 100);
    }

    return 0;
}

/**
 * Build gallery image IDs list (main image first, then unique gallery images).
 *
 * @param WC_Product $product Product instance.
 * @return array
 */
function lx_qv_get_gallery_image_ids($product) {
    $ids     = [];
    $main_id = (int) $product->get_image_id();
    if ($main_id > 0) {
        $ids[] = $main_id;
    }

    $gallery_ids = $product->get_gallery_image_ids();
    if (is_array($gallery_ids)) {
        foreach ($gallery_ids as $gid) {
            $gid = (int) $gid;
            if ($gid > 0 && !in_array($gid, $ids, true)) {
                $ids[] = $gid;
            }
        }
    }

    return $ids;
}

/**
 * Render Quick View modal inner HTML for a product.
 */
function lx_qv_ajax_get_product() {
    check_ajax_referer('lx_quick_view_nonce', 'security');

    if (!class_exists('WooCommerce') || !lx_qv_is_enabled()) {
        wp_send_json_error(['message' => __('Tính năng xem nhanh đang tạm tắt.', 'lx-landing')]);
    }

    $product_id = isset($_POST['product_id']) ? (int) $_POST['product_id'] : 0;
    if ($product_id <= 0) {
        wp_send_json_error(['message' => __('Sản phẩm không hợp lệ.', 'lx-landing')]);
    }

    $product = wc_get_product($product_id);
    if (!($product instanceof WC_Product) || get_post_status($product_id) !== 'publish' || post_password_required($product_id)) {
        wp_send_json_error(['message' => __('Không tìm thấy sản phẩm.', 'lx-landing')]);
    }

    global $post;
    $original_post    = $post;
    $original_product = isset($GLOBALS['product']) ? $GLOBALS['product'] : null;

    $post               = get_post($product_id);
    $GLOBALS['product'] = $product;
    setup_postdata($post);

    $title       = $product->get_name();
    $permalink   = $product->get_permalink();
    $sku         = $product->get_sku();
    $in_stock    = $product->is_in_stock();
    $sale_pct    = lx_qv_get_sale_percentage($product);
    $image_ids   = lx_qv_get_gallery_image_ids($product);
    $main_img_id = !empty($image_ids) ? $image_ids[0] : 0;

    $main_src = $main_img_id > 0
        ? wp_get_attachment_image_url($main_img_id, 'large')
        : wc_placeholder_img_src('large');
    $main_alt = $main_img_id > 0
        ? get_post_meta($main_img_id, '_wp_attachment_image_alt', true)
        : $title;
    if (empty($main_alt)) {
        $main_alt = $title;
    }

    $rating_count = (int) $product->get_rating_count();
    $avg_rating   = (float) $product->get_average_rating();
    $total_sales  = (int) get_post_meta($product_id, 'total_sales', true);

    $raw_short_desc = $product->get_short_description();
    $short_desc_html = '';
    if (!empty($raw_short_desc)) {
        $filtered_desc = apply_filters('woocommerce_short_description', $raw_short_desc);
        if (strpos($filtered_desc, 'lx_text_editor') === false) {
            $short_desc_html = '<div class="lx_text_editor">' . $filtered_desc . '</div>';
        } else {
            $short_desc_html = $filtered_desc;
        }
    }

    $site_mode = function_exists('lx_get_field')
        ? lx_get_field('lx_woo_site_mode', 'option')
        : (function_exists('get_field') ? get_field('lx_woo_site_mode', 'option') : 'b2c');

    $show_add_to_cart = function_exists('lx_get_field')
        ? lx_get_field('lx_woo_single_enable_add_to_cart', 'option')
        : (function_exists('get_field') ? get_field('lx_woo_single_enable_add_to_cart', 'option') : true);
    $allow_cart_ui = ($show_add_to_cart !== false && $show_add_to_cart !== 0 && $show_add_to_cart !== '0');

    // Prevent upsell deal block from rendering inside Quick View variable form
    if (function_exists('lx_woo_output_upsells_deal_soc')) {
        remove_action('woocommerce_after_add_to_cart_form', 'lx_woo_output_upsells_deal_soc', 15);
        remove_action('woocommerce_before_add_to_cart_button', 'lx_woo_output_upsells_deal_soc', 15);
    }

    ob_start();
    ?>
    <div class="lx_qv_grid" data-product-id="<?php echo $product_id; ?>" data-product-type="<?php echo lx_qv_esc($product->get_type()); ?>">
        <!-- Gallery Column -->
        <div class="lx_qv_gallery_col">
            <div class="lx_qv_main_img_wrap">
                <?php if ($sale_pct > 0) : ?>
                    <span class="lx_qv_sale_badge">-<?php echo (int) $sale_pct; ?>%</span>
                <?php endif; ?>
                <img
                    src="<?php echo lx_qv_esc($main_src); ?>"
                    alt="<?php echo lx_qv_esc($main_alt); ?>"
                    class="lx_qv_main_img"
                    data-default-src="<?php echo lx_qv_esc($main_src); ?>"
                    data-default-alt="<?php echo lx_qv_esc($main_alt); ?>"
                />
            </div>

            <?php if (count($image_ids) > 1) : ?>
                <div class="lx_qv_thumbs">
                    <?php foreach ($image_ids as $idx => $img_id) :
                        $thumb_src = wp_get_attachment_image_url($img_id, 'thumbnail');
                        $full_src  = wp_get_attachment_image_url($img_id, 'large');
                        if (!$thumb_src || !$full_src) {
                            continue;
                        }
                        $thumb_alt = get_post_meta($img_id, '_wp_attachment_image_alt', true);
                        if (empty($thumb_alt)) {
                            $thumb_alt = $title;
                        }
                        ?>
                        <button
                            type="button"
                            class="lx_qv_thumb_btn<?php echo $idx === 0 ? ' is-active' : ''; ?>"
                            data-full-src="<?php echo lx_qv_esc($full_src); ?>"
                            data-alt="<?php echo lx_qv_esc($thumb_alt); ?>"
                            aria-label="<?php echo lx_qv_esc(__('Xem ảnh sản phẩm', 'lx-landing')); ?>"
                        >
                            <img src="<?php echo lx_qv_esc($thumb_src); ?>" alt="<?php echo lx_qv_esc($thumb_alt); ?>" />
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Summary Column -->
        <div class="lx_qv_summary_col">
            <div class="lx_qv_meta_row">
                <span class="lx_qv_stock_badge <?php echo $in_stock ? 'is-in-stock' : 'is-out-stock'; ?>"
                    data-default-in-stock="<?php echo $in_stock ? '1' : '0'; ?>"
                    data-in-stock-label="<?php echo lx_qv_esc(__('Còn hàng', 'lx-landing')); ?>"
                    data-out-stock-label="<?php echo lx_qv_esc(__('Hết hàng', 'lx-landing')); ?>">
                    <?php echo lx_qv_esc($in_stock ? __('Còn hàng', 'lx-landing') : __('Hết hàng', 'lx-landing')); ?>
                </span>
                <?php if (!empty($sku) || $product->is_type('variable')) : ?>
                    <span class="lx_qv_sku<?php echo empty($sku) ? ' d-none' : ''; ?>" data-default-sku="<?php echo lx_qv_esc($sku); ?>">
                        <?php echo lx_qv_esc(__('SKU', 'lx-landing')); ?>: <strong class="lx_qv_sku_val"><?php echo lx_qv_esc($sku); ?></strong>
                    </span>
                <?php endif; ?>
            </div>

            <h3 class="lx_qv_title" id="lxQuickViewModalTitle">
                <a href="<?php echo lx_qv_esc($permalink); ?>"><?php echo lx_qv_esc($title); ?></a>
            </h3>

            <?php if ($rating_count > 0 || $total_sales > 0) : ?>
                <div class="lx_qv_rating_row">
                    <?php if ($rating_count > 0) :
                        $width_pct = ($avg_rating / 5) * 100;
                        ?>
                        <div class="star-rating" role="img" aria-label="<?php echo lx_qv_esc($avg_rating); ?>">
                            <span style="width:<?php echo lx_qv_esc($width_pct); ?>%"></span>
                        </div>
                        <span class="lx_qv_rating_text"><?php echo lx_qv_esc(number_format($avg_rating, 1) . ' (' . $rating_count . ')'); ?></span>
                    <?php endif; ?>
                    <?php if ($rating_count > 0 && $total_sales > 0) : ?>
                        <span class="lx_qv_meta_sep">|</span>
                    <?php endif; ?>
                    <?php if ($total_sales > 0) : ?>
                        <span class="lx_qv_sold_text"><?php echo lx_qv_esc(__('Đã bán', 'lx-landing') . ' ' . $total_sales); ?></span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="lx_qv_price" data-default-price="<?php echo lx_qv_esc($product->get_price_html()); ?>">
                <?php echo $product->get_price_html(); ?>
            </div>

            <?php if (!empty($short_desc_html)) : ?>
                <div class="lx_qv_short_desc">
                    <?php echo $short_desc_html; ?>
                </div>
            <?php endif; ?>

            <div class="lx_qv_actions_box">
                <?php
                if ($site_mode === 'b2b') {
                    if (function_exists('lx_woo_output_b2b_buttons')) {
                        lx_woo_output_b2b_buttons();
                    }
                } elseif ($site_mode !== 'cf7' && $site_mode !== 'not_declared_bct' && $allow_cart_ui) {
                    if ($product->is_type('variable') && $product->is_in_stock()) {
                        woocommerce_variable_add_to_cart();
                    } elseif ($product->is_type('simple') && $product->is_purchasable() && $in_stock) {
                        $max_qty = $product->get_max_purchase_quantity();
                        $min_qty = $product->get_min_purchase_quantity();
                        $sold_individually = $product->is_sold_individually();
                        ?>
                        <form class="cart lx_qv_simple_cart_form" action="<?php echo lx_qv_esc($permalink); ?>" method="post">
                            <?php do_action('woocommerce_before_add_to_cart_button'); ?>
                            <?php if (!$sold_individually) : ?>
                                <div class="lx-quantity-wrapper">
                                    <span class="lx-qty-label"><?php echo lx_qv_esc(__('Số lượng:', 'lx-landing')); ?></span>
                                    <?php
                                    woocommerce_quantity_input([
                                        'min_value'   => $min_qty,
                                        'max_value'   => $max_qty > 0 ? $max_qty : '',
                                        'input_value' => $min_qty,
                                    ], $product, true);
                                    ?>
                                </div>
                            <?php else : ?>
                                <input type="hidden" name="quantity" value="1" class="qty" />
                            <?php endif; ?>

                            <div class="lx_qv_btn_group">
                                <button type="submit" name="add-to-cart" value="<?php echo $product_id; ?>" class="single_add_to_cart_button button alt lx_qv_add_to_cart_btn">
                                    <i class="fa-solid fa-cart-plus" aria-hidden="true"></i>
                                    <span><?php echo lx_qv_esc(__('Thêm vào giỏ', 'lx-landing')); ?></span>
                                </button>
                                <button type="button" class="button lx-quick-buy-btn lx_qv_buy_now_btn" data-product-id="<?php echo $product_id; ?>">
                                    <i class="fa-solid fa-bolt" aria-hidden="true"></i>
                                    <span><?php echo lx_qv_esc(__('Mua ngay', 'lx-landing')); ?></span>
                                </button>
                            </div>
                        </form>
                        <?php
                    } elseif ($product->is_type('external')) {
                        $ext_url  = $product->add_to_cart_url();
                        $ext_text = $product->single_add_to_cart_text();
                        ?>
                        <a href="<?php echo lx_qv_esc($ext_url); ?>" class="lx_qv_primary_link_btn" target="_blank" rel="noopener noreferrer">
                            <span><?php echo lx_qv_esc($ext_text); ?></span>
                            <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                        </a>
                        <?php
                    }
                }
                ?>

                <div class="lx_qv_feedback d-none" role="status" aria-live="polite"></div>

                <a href="<?php echo lx_qv_esc($permalink); ?>" class="lx_qv_detail_link">
                    <span><?php echo lx_qv_esc(__('Xem chi tiết sản phẩm', 'lx-landing')); ?></span>
                    <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                </a>
            </div>
        </div>
    </div>
    <?php
    $html = ob_get_clean();

    // Restore globals cleanly
    $post = $original_post;
    if ($original_product !== null) {
        $GLOBALS['product'] = $original_product;
    }
    wp_reset_postdata();

    wp_send_json_success(['html' => $html]);
}
add_action('wp_ajax_lx_quick_view_product', 'lx_qv_ajax_get_product');
add_action('wp_ajax_nopriv_lx_quick_view_product', 'lx_qv_ajax_get_product');

/**
 * Handle AJAX Add to Cart from Quick View (supports simple & variable products).
 */
function lx_qv_ajax_add_to_cart() {
    check_ajax_referer('lx_quick_view_nonce', 'security');

    if (!class_exists('WooCommerce') || !lx_qv_is_enabled() || !function_exists('WC') || !WC()->cart) {
        wp_send_json_error(['message' => __('Giỏ hàng hoặc tính năng xem nhanh chưa sẵn sàng.', 'lx-landing')]);
    }

    $product_id   = isset($_POST['product_id']) ? (int) $_POST['product_id'] : 0;
    $variation_id = isset($_POST['variation_id']) ? (int) $_POST['variation_id'] : 0;
    $quantity     = isset($_POST['quantity']) ? max(1, (int) $_POST['quantity']) : 1;

    if ($product_id <= 0) {
        wp_send_json_error(['message' => __('Sản phẩm không hợp lệ.', 'lx-landing')]);
    }

    $product = wc_get_product($product_id);
    if (!($product instanceof WC_Product)) {
        wp_send_json_error(['message' => __('Không tìm thấy sản phẩm.', 'lx-landing')]);
    }

    $variations = [];
    if ($product->is_type('variable')) {
        if ($variation_id <= 0) {
            wp_send_json_error(['message' => __('Vui lòng chọn biến thể sản phẩm.', 'lx-landing')]);
        }
        foreach ($_POST as $key => $val) {
            if (strpos((string) $key, 'attribute_') === 0) {
                $variations[sanitize_text_field(wp_unslash($key))] = sanitize_text_field(wp_unslash($val));
            }
        }
    }

    $passed_validation = apply_filters('woocommerce_add_to_cart_validation', true, $product_id, $quantity, $variation_id, $variations);
    if (!$passed_validation) {
        $errors = wc_get_notices('error');
        wc_clear_notices();
        $err_msg = !empty($errors) && isset($errors[0]['notice'])
            ? wp_strip_all_tags($errors[0]['notice'])
            : __('Không thể thêm sản phẩm vào giỏ hàng.', 'lx-landing');
        wp_send_json_error(['message' => $err_msg]);
    }

    $cart_item_key = WC()->cart->add_to_cart($product_id, $quantity, $variation_id, $variations);
    if (!$cart_item_key) {
        $errors = wc_get_notices('error');
        wc_clear_notices();
        $err_msg = !empty($errors) && isset($errors[0]['notice'])
            ? wp_strip_all_tags($errors[0]['notice'])
            : __('Không thể thêm sản phẩm vào giỏ hàng.', 'lx-landing');
        wp_send_json_error(['message' => $err_msg]);
    }

    do_action('woocommerce_ajax_added_to_cart', $product_id);

    ob_start();
    woocommerce_mini_cart();
    $mini_cart = ob_get_clean();

    $fragments = apply_filters(
        'woocommerce_add_to_cart_fragments',
        [
            'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini_cart . '</div>',
        ]
    );

    wp_send_json_success([
        'fragments' => $fragments,
        'cart_hash' => WC()->cart->get_cart_hash(),
        'message'   => __('Đã thêm sản phẩm vào giỏ hàng.', 'lx-landing'),
    ]);
}
add_action('wp_ajax_lx_quick_view_add_to_cart', 'lx_qv_ajax_add_to_cart');
add_action('wp_ajax_nopriv_lx_quick_view_add_to_cart', 'lx_qv_ajax_add_to_cart');
