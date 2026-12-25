<?php
/**
 * WooCommerce Cart Dropdowns & AJAX Updates
 *
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * AJAX update cart quantity from header mini cart
 */
add_action('wp_ajax_lx_ajax_update_cart_qty', 'lx_ajax_update_cart_qty');
add_action('wp_ajax_nopriv_lx_ajax_update_cart_qty', 'lx_ajax_update_cart_qty');

function lx_ajax_update_cart_qty() {
    if (!function_exists('WC') || !WC()->cart) {
        wp_send_json_error();
    }

    $cart_item_key = isset($_POST['cart_item_key']) ? sanitize_text_field($_POST['cart_item_key']) : '';
    $qty           = isset($_POST['qty']) ? intval($_POST['qty']) : 1;

    if ($cart_item_key === '') {
        wp_send_json_error();
    }

    $updated = ($qty <= 0)
        ? WC()->cart->remove_cart_item($cart_item_key)
        : WC()->cart->set_quantity($cart_item_key, $qty);

    if ($updated) {
        WC()->cart->calculate_totals();
        // Return WC fragments to update all elements
        WC_AJAX::get_refreshed_fragments();
    }

    wp_send_json_error();
}

/**
 * Render mini cart dropdown HTML
 */
function lx_woo_render_mini_cart_dropdown() {
    if (!class_exists('WooCommerce')) {
        return;
    }
    
    $cart = WC()->cart;
    $cart_items = $cart->get_cart();
    $cart_count = $cart->get_cart_contents_count();
    ?>
    <div class="lx_mini_cart_dropdown">
        <?php if (!empty($cart_items)) : ?>
            <ul class="lx_mini_cart_list">
                <?php foreach ($cart_items as $cart_item_key => $cart_item) : 
                    $_product   = apply_filters('woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key);
                    $product_id = apply_filters('woocommerce_cart_item_product_id', $cart_item['product_id'], $cart_item, $cart_item_key);
                    
                    if ($_product && $_product->exists() && $cart_item['quantity'] > 0 && apply_filters('woocommerce_cart_item_visible', true, $cart_item, $cart_item_key)) :
                        $product_permalink = apply_filters('woocommerce_cart_item_permalink', $_product->is_visible() ? $_product->get_permalink($cart_item) : '', $cart_item, $cart_item_key);
                        $thumbnail = apply_filters('woocommerce_cart_item_thumbnail', $_product->get_image('thumbnail'), $cart_item, $cart_item_key);
                        $product_price = apply_filters('woocommerce_cart_item_price', WC()->cart->get_product_price($_product), $cart_item, $cart_item_key);
                        ?>
                        <li class="lx_mini_cart_item" data-cart-item-key="<?php echo esc_attr($cart_item_key); ?>">
                            <div class="lx_mini_cart_img">
                                <?php if (!$product_permalink) : ?>
                                    <?php echo $thumbnail; ?>
                                <?php else : ?>
                                    <a href="<?php echo esc_url($product_permalink); ?>">
                                        <?php echo $thumbnail; ?>
                                    </a>
                                <?php endif; ?>
                            </div>
                            <div class="lx_mini_cart_info">
                                <span class="lx_mini_cart_title">
                                    <?php 
                                    $item_name = $_product->get_name();
                                    $item_name = apply_filters('woocommerce_cart_item_name', $item_name, $cart_item, $cart_item_key);
                                    
                                    if (!$product_permalink) : ?>
                                        <?php echo wp_kses_post($item_name); ?>
                                    <?php else : ?>
                                        <a href="<?php echo esc_url($product_permalink); ?>">
                                            <?php echo wp_kses_post($item_name); ?>
                                        </a>
                                    <?php endif; ?>
                                </span>
                                <span class="lx_mini_cart_price"><?php echo $product_price; ?></span>
                                <?php echo wc_get_formatted_cart_item_data($cart_item); ?>
                                
                                <div class="lx_mini_cart_qty_wrapper">
                                    <button type="button" class="lx_qty_btn lx_qty_minus">-</button>
                                    <input type="number" class="lx_qty_input" value="<?php echo esc_attr($cart_item['quantity']); ?>" min="1" step="1" readonly />
                                    <button type="button" class="lx_qty_btn lx_qty_plus">+</button>
                                </div>
                            </div>
                        </li>
                        <?php
                    endif;
                endforeach; ?>
            </ul>
            <div class="lx_mini_cart_footer">
                <div class="lx_mini_cart_total">
                    <span><?php esc_html_e('Tổng cộng:', 'lx-landing'); ?></span>
                    <strong><?php echo $cart->get_cart_subtotal(); ?></strong>
                </div>
                <div class="lx_mini_cart_actions">
                    <a href="<?php echo esc_url(wc_get_checkout_url()); ?>" class="button checkout wc-forward" style="display: block; width: 100%; text-align: center;">
                        <?php esc_html_e('Thanh toán ngay', 'lx-landing'); ?>
                    </a>
                </div>
            </div>
        <?php else : ?>
            <div class="lx_mini_cart_empty">
                <i class="fa-solid fa-bag-shopping"></i>
                <p><?php esc_html_e('Giỏ hàng trống.', 'lx-landing'); ?></p>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Render floating cart dropdown HTML
 */
function lx_woo_render_floating_cart_dropdown() {
    if (!class_exists('WooCommerce')) {
        return;
    }
    
    $cart = WC()->cart;
    $cart_items = $cart->get_cart();
    $cart_count = $cart->get_cart_contents_count();
    ?>
    <div class="lx_floating_cart_dropdown">
        <div class="lx_woo_cart_panel_header">
            <h4><span class="lx_cart_title_text"><?php esc_html_e('Giỏ hàng của bạn', 'lx-landing'); ?></span> (<span class="lx_cart_count_text"><?php echo $cart_count; ?></span> <?php esc_html_e('sản phẩm', 'lx-landing'); ?>)</h4>
            <button class="lx_woo_cart_close"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="lx_woo_cart_panel_content_inner">
            <?php if (!empty($cart_items)) : ?>
                <ul class="lx_mini_cart_list">
                    <?php foreach ($cart_items as $cart_item_key => $cart_item) : 
                        $_product   = apply_filters('woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key);
                        $product_id = apply_filters('woocommerce_cart_item_product_id', $cart_item['product_id'], $cart_item, $cart_item_key);
                        
                        if ($_product && $_product->exists() && $cart_item['quantity'] > 0 && apply_filters('woocommerce_cart_item_visible', true, $cart_item, $cart_item_key)) :
                            $product_permalink = apply_filters('woocommerce_cart_item_permalink', $_product->is_visible() ? $_product->get_permalink($cart_item) : '', $cart_item, $cart_item_key);
                            $thumbnail = apply_filters('woocommerce_cart_item_thumbnail', $_product->get_image('thumbnail'), $cart_item, $cart_item_key);
                            
                            // Prices
                            $price_html = '';
                            $has_services = !empty($cart_item['lx_global_services']['services_total']);
                            if ($_product->is_on_sale() && !$has_services) {
                                $price_html .= '<del>' . wc_price($_product->get_regular_price()) . '</del> ';
                                $price_html .= '<ins>' . wc_price($_product->get_sale_price()) . '</ins>';
                            } else {
                                $price_html .= '<ins>' . wc_price($_product->get_price()) . '</ins>';
                            }

                            // Savings
                            $savings = 0;
                            if ($_product->is_on_sale() && !$has_services) {
                                $savings = (float) $_product->get_regular_price() - (float) $_product->get_sale_price();
                            }
                            ?>
                            <li class="lx_mini_cart_item" data-cart-item-key="<?php echo esc_attr($cart_item_key); ?>">
                                <div class="lx_mini_cart_img">
                                    <?php if (!$product_permalink) : ?>
                                        <?php echo $thumbnail; ?>
                                    <?php else : ?>
                                        <a href="<?php echo esc_url($product_permalink); ?>">
                                            <?php echo $thumbnail; ?>
                                        </a>
                                    <?php endif; ?>
                                </div>
                                <div class="lx_mini_cart_info">
                                    <div class="lx_mini_cart_header">
                                        <h5 class="lx_mini_cart_title">
                                            <?php 
                                            $item_name = $_product->get_name();
                                            $item_name = apply_filters('woocommerce_cart_item_name', $item_name, $cart_item, $cart_item_key);
                                            
                                            if (!$product_permalink) : ?>
                                                <?php echo wp_kses_post($item_name); ?>
                                            <?php else : ?>
                                                <a href="<?php echo esc_url($product_permalink); ?>">
                                                    <?php echo wp_kses_post($item_name); ?>
                                                </a>
                                            <?php endif; ?>
                                        </h5>
                                        <div class="lx_mini_cart_price_row">
                                            <div class="lx_mini_cart_price"><?php echo $price_html; ?></div>
                                            <?php if ($savings > 0) : ?>
                                                <span class="lx_save_badge"><span class="lx_save_text"><?php esc_html_e('Tiết kiệm', 'lx-landing'); ?></span> <?php echo wc_price($savings); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <?php echo wc_get_formatted_cart_item_data($cart_item); ?>
                                    
                                    <div class="lx_mini_cart_actions_row">
                                        <div class="lx_mini_cart_qty_wrapper">
                                            <button type="button" class="lx_qty_btn lx_qty_minus" aria-label="<?php echo htmlspecialchars(__('Giảm số lượng', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>">-</button>
                                            <input type="number" class="lx_qty_input" value="<?php echo esc_attr($cart_item['quantity']); ?>" min="1" step="1" readonly />
                                            <button type="button" class="lx_qty_btn lx_qty_plus" aria-label="<?php echo htmlspecialchars(__('Tăng số lượng', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>">+</button>
                                        </div>
                                        <div class="lx_mini_cart_remove_row">
                                            <button type="button" class="lx_mini_cart_remove" data-cart-item-key="<?php echo htmlspecialchars($cart_item_key, ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?php echo htmlspecialchars(__('Xóa sản phẩm', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>">
                                                <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                                                <span><?php echo htmlspecialchars(__('Xóa', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </li>
                            <?php
                        endif;
                    endforeach; ?>
                </ul>
            <?php else :
                $shop_id  = function_exists('wc_get_page_id') ? (int) wc_get_page_id('shop') : 0;
                $shop_url = $shop_id > 0 ? get_permalink($shop_id) : home_url('/shop/');
                ?>
                <div class="lx_mini_cart_empty">
                    <i class="fa-solid fa-bag-shopping"></i>
                    <p><?php echo htmlspecialchars(__('Giỏ hàng của bạn đang trống.', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></p>
                    <a href="<?php echo htmlspecialchars($shop_url, ENT_QUOTES, 'UTF-8'); ?>" class="lx_btn lx_btn_primary lx_side_cart_shop_btn">
                        <?php echo htmlspecialchars(__('Xem sản phẩm ngay', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                    </a>
                </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($cart_items)) : ?>
            <div class="lx_mini_cart_footer">
                <div class="lx_mini_cart_total">
                    <span class="lx_subtotal_label"><?php esc_html_e('Tổng cộng', 'lx-landing'); ?></span>
                    <strong class="lx_subtotal_amount"><?php echo $cart->get_cart_subtotal(); ?></strong>
                </div>
                <div class="lx_mini_cart_notice">
                    <p class="lx_notice_text"><?php esc_html_e('Phí vận chuyển, thuế và mã giảm giá được tính ở trang thanh toán.', 'lx-landing'); ?></p>
                </div>
                <div class="lx_mini_cart_btn_group">
                    <a href="<?php echo esc_url(wc_get_checkout_url()); ?>" class="lx_btn lx_btn_primary checkout wc-forward">
                        <span class="lx_checkout_text"><?php esc_html_e('Thanh toán ngay', 'lx-landing'); ?></span>
                        <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Hide "Cart updated" message on cart page to avoid noise when auto-updating
 */
add_filter('woocommerce_add_success', 'lx_hide_cart_update_message');
add_filter('woocommerce_add_notice', 'lx_hide_cart_update_message');
function lx_hide_cart_update_message($message) {
    $clean_msg = strtolower(strip_tags($message));
    if (strpos($clean_msg, 'cập nhật') !== false || strpos($clean_msg, 'updated') !== false) {
        return false;
    }
    return $message;
}
