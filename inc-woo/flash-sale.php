<?php
/**
 * Flash Sale System
 * 
 * Handles price overrides, stock limits, and cart validation for Flash Sales.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Get current active Flash Sale data
 * 
 * @return array|false Returns array of flash sale products if active, false otherwise.
 */
function lx_get_active_flash_sale() {
    static $fs_data = null;
    
    if ($fs_data !== null) {
        return $fs_data;
    }
    
    $enable = lx_kit_get_field('lx_fs_enable', 'option');
    if (!$enable) {
        $fs_data = false;
        return $fs_data;
    }

    $campaigns = lx_kit_get_field('lx_fs_campaigns', 'option');
    if (empty($campaigns) || !is_array($campaigns)) {
        $fs_data = false;
        return $fs_data;
    }
    
    $now = current_time('Y-m-d H:i:s');
    $fs_products = [];
    
    foreach ($campaigns as $campaign) {
        $start = $campaign['lx_fs_start_time'] ?? '';
        $end = $campaign['lx_fs_end_time'] ?? '';
        
        if (!$start || !$end) continue;
        
        if ($now >= $start && $now <= $end) {
            $items = $campaign['lx_fs_items'] ?? [];
            if (!empty($items) && is_array($items)) {
                $meta_key = '_lx_fs_sold_qty_' . md5($start . $end);
                foreach ($items as $item) {
                    if (!empty($item['product_id'])) {
                        // If multiple campaigns are active and have the same product, first one applies
                        if (!isset($fs_products[$item['product_id']])) {
                            $fs_products[$item['product_id']] = [
                                'discount_percent' => floatval($item['discount_percent']),
                                'total_qty' => intval($item['total_qty']),
                                'limit_per_user' => intval($item['limit_per_user']),
                                'meta_key' => $meta_key,
                                'start_time' => $start,
                                'end_time' => $end
                            ];
                        }
                    }
                }
            }
        }
    }
    
    $fs_data = empty($fs_products) ? false : $fs_products;
    return $fs_data;
}

/**
 * Override Product Prices
 */
function lx_fs_override_price($price, $product) {
    if (is_admin() && !wp_doing_ajax()) {
        return $price;
    }
    
    // If we've already calculated a mixed price for this cart item, use it.
    $calculated_price = $product->get_meta('_lx_fs_calculated_price');
    if ($calculated_price !== '') {
        return $calculated_price;
    }
    
    $fs_data = lx_get_active_flash_sale();
    if (!$fs_data) {
        return $price;
    }
    
    $check_id = $product->is_type('variation') ? $product->get_parent_id() : $product->get_id();
    
    if (!isset($fs_data[$check_id])) {
        return $price;
    }
    
    $fs_info = $fs_data[$check_id];
    $sold_qty = intval(get_post_meta($check_id, $fs_info['meta_key'], true));
    
    if ($sold_qty >= $fs_info['total_qty']) {
        return $price; // Sold out
    }
    

    
    $regular_price = floatval($product->get_regular_price());
    if (!$regular_price) {
        return $price;
    }
    
    $flash_price = $regular_price * (1 - $fs_info['discount_percent'] / 100);
    return $flash_price;
}
add_filter('woocommerce_product_get_price', 'lx_fs_override_price', 99, 2);
add_filter('woocommerce_product_get_sale_price', 'lx_fs_override_price', 99, 2);
add_filter('woocommerce_product_variation_get_price', 'lx_fs_override_price', 99, 2);
add_filter('woocommerce_product_variation_get_sale_price', 'lx_fs_override_price', 99, 2);

/**
 * Ensure WooCommerce sees the product as "On Sale" during Flash Sale
 */
add_filter('woocommerce_product_is_on_sale', function($is_on_sale, $product) {
    $fs_data = lx_get_active_flash_sale();
    if (!$fs_data) return $is_on_sale;
    
    $check_id = $product->is_type('variation') ? $product->get_parent_id() : $product->get_id();
    if (isset($fs_data[$check_id])) {
        $fs_info = $fs_data[$check_id];
        $sold_qty = intval(get_post_meta($check_id, $fs_info['meta_key'], true));
        if ($sold_qty < $fs_info['total_qty']) {

            return true;
        }
    }
    return $is_on_sale;
}, 99, 2);

/**
 * Recalculate cart totals for Flash Sale
 */
add_action('woocommerce_before_calculate_totals', function($cart) {
    if (is_admin() && !wp_doing_ajax()) return;
    if (did_action('woocommerce_before_calculate_totals') >= 2) return;
    
    $fs_data = lx_get_active_flash_sale();
    if (!$fs_data) return;
    
    // Track how many items of each Flash Sale product have used the limit
    $fs_used = [];
    
    foreach ($cart->get_cart() as $cart_item_key => $cart_item) {
        $product = $cart_item['data'];
        $check_id = $product->is_type('variation') ? $product->get_parent_id() : $product->get_id();
        
        if (isset($fs_data[$check_id])) {
            $fs_info = $fs_data[$check_id];
            $sold_qty = intval(get_post_meta($check_id, $fs_info['meta_key'], true));
            $available_fs_qty = max(0, $fs_info['total_qty'] - $sold_qty);
            $limit_per_user = intval($fs_info['limit_per_user']);
            
            $past_purchases = 0;
            if (is_user_logged_in()) {
                $past_purchases = intval(get_user_meta(get_current_user_id(), '_lx_fs_purchased_' . $check_id . '_' . $fs_info['meta_key'], true));
            }
            $remaining_user_limit = max(0, $limit_per_user - $past_purchases);
            
            $max_eligible = min($available_fs_qty, $remaining_user_limit);
            if (!isset($fs_used[$check_id])) $fs_used[$check_id] = 0;
            
            $qty = intval($cart_item['quantity']);
            $regular_price = floatval($product->get_regular_price());
            
            if ($regular_price) {
                $flash_price = $regular_price * (1 - $fs_info['discount_percent'] / 100);
                
                $remaining_eligible = max(0, $max_eligible - $fs_used[$check_id]);
                $eligible_qty = min($qty, $remaining_eligible);
                
                $fs_used[$check_id] += $eligible_qty;
                
                // Store eligible qty for display purposes later
                $product->add_meta_data('_lx_fs_eligible_qty', $eligible_qty, true);
                $product->add_meta_data('_lx_fs_regular_price', $regular_price, true);
                $product->add_meta_data('_lx_fs_flash_price', $flash_price, true);
                
                if ($eligible_qty == $qty) {
                    // All get flash sale price
                    $final_price = $flash_price;
                } elseif ($eligible_qty > 0) {
                    // Mixed
                    $total_price = ($eligible_qty * $flash_price) + (($qty - $eligible_qty) * $regular_price);
                    $final_price = $total_price / $qty; // Do not round here so total price stays mathematically exact
                } else {
                    // None get flash sale price
                    $final_price = $regular_price;
                }
                $product->set_price($final_price);
                $product->add_meta_data('_lx_fs_calculated_price', $final_price, true);
            }
        }
    }
}, 99, 1);

/**
 * Validate Add to Cart
 * We no longer block add to cart if over limit. 
 * The price will be automatically calculated partially at regular price.
 */
add_filter('woocommerce_add_to_cart_validation', function($passed, $product_id, $quantity) {
    return $passed;
}, 10, 3);

/**
 * Validate Update Cart
 */
add_filter('woocommerce_update_cart_validation', function($passed, $cart_item_key, $values, $quantity) {
    return $passed;
}, 10, 4);

/**
 * Save eligible quantity to order line item meta
 */
add_action('woocommerce_checkout_create_order_line_item', function($item, $cart_item_key, $values, $order) {
    if (isset($values['data'])) {
        $product = $values['data'];
        $eligible_qty = $product->get_meta('_lx_fs_eligible_qty');
        if ($eligible_qty !== '') {
            $item->add_meta_data('_lx_fs_eligible_qty', $eligible_qty, true);
        }
    }
}, 10, 4);

/**
 * Record Sold Quantity after Order is Processed
 */
add_action('woocommerce_checkout_order_processed', function($order_id) {
    $fs_data = lx_get_active_flash_sale();
    if (!$fs_data) return;
    
    $order = wc_get_order($order_id);
    if (!$order) return;
    
    if ($order->get_meta('_lx_fs_recorded')) return; // Already recorded
    
    $recorded_items = [];
    
    foreach ($order->get_items() as $item_id => $item) {
        $product = $item->get_product();
        if (!$product) continue;
        
        $product_id = $product->is_type('variation') ? $product->get_parent_id() : $product->get_id();
        
        if (isset($fs_data[$product_id])) {
            $fs_info = $fs_data[$product_id];
            $sold_qty = intval(get_post_meta($product_id, $fs_info['meta_key'], true));
            
            if ($sold_qty < $fs_info['total_qty']) {
                $eligible_qty = $item->get_meta('_lx_fs_eligible_qty');
                
                if ($eligible_qty !== '') {
                    $qty_to_deduct = intval($eligible_qty);
                } else {
                    $qty_to_deduct = intval($item->get_quantity());
                }

                if ($qty_to_deduct > 0) {
                    update_post_meta($product_id, $fs_info['meta_key'], $sold_qty + $qty_to_deduct);
                    
                    if ($order->get_user_id()) {
                        $user_id = $order->get_user_id();
                        $past_purchases = intval(get_user_meta($user_id, '_lx_fs_purchased_' . $product_id . '_' . $fs_info['meta_key'], true));
                        update_user_meta($user_id, '_lx_fs_purchased_' . $product_id . '_' . $fs_info['meta_key'], $past_purchases + $qty_to_deduct);
                    }
                    
                    // Track this info in order meta for refunds/cancellations
                    $recorded_items[$product_id] = [
                        'qty' => $qty_to_deduct,
                        'meta_key' => $fs_info['meta_key']
                    ];
                }
            }
        }
    }
    
    if (!empty($recorded_items)) {
        $order->update_meta_data('_lx_fs_recorded', $recorded_items);
        $order->save_meta_data();
    }
}, 10, 1);

/**
 * Format Cart Item Price for Mixed Flash Sale
 */
add_filter('woocommerce_cart_item_price', function($price_html, $cart_item, $cart_item_key) {
    if (isset($cart_item['data'])) {
        $product = $cart_item['data'];
        $eligible_qty = $product->get_meta('_lx_fs_eligible_qty');
        
        if ($eligible_qty !== '') {
            $eligible_qty = intval($eligible_qty);
            $qty = intval($cart_item['quantity']);
            
            if ($eligible_qty > 0 && $eligible_qty < $qty) {
                $flash_price = $product->get_meta('_lx_fs_flash_price');
                $regular_price = $product->get_meta('_lx_fs_regular_price');
                $normal_qty = $qty - $eligible_qty;
                
                $html = '<div class="lx-fs-mixed-price" style="font-size: 0.9em; line-height: 1.4;">';
                $html .= sprintf('<div>%d x %s <span style="font-size: 0.8em; color: #d81b60;">(Flash Sale)</span></div>', $eligible_qty, wc_price($flash_price));
                $html .= sprintf('<div>%d x %s <span style="font-size: 0.8em; color: #666;">(Giá thường)</span></div>', $normal_qty, wc_price($regular_price));
                $html .= '</div>';
                return $html;
            }
        }
    }
    return $price_html;
}, 10, 3);

/**
 * Restore Sold Quantity if Order is Cancelled or Refunded
 */
function lx_fs_restore_sold_qty($order_id) {
    $order = wc_get_order($order_id);
    if (!$order) return;
    
    $recorded_items = $order->get_meta('_lx_fs_recorded');
    if (!empty($recorded_items) && is_array($recorded_items)) {
        foreach ($recorded_items as $product_id => $data) {
            $meta_key = $data['meta_key'];
            $qty = $data['qty'];
            
            $current_sold = intval(get_post_meta($product_id, $meta_key, true));
            update_post_meta($product_id, $meta_key, max(0, $current_sold - $qty));
            
            if ($order->get_user_id()) {
                $user_id = $order->get_user_id();
                $past_purchases = intval(get_user_meta($user_id, '_lx_fs_purchased_' . $product_id . '_' . $meta_key, true));
                update_user_meta($user_id, '_lx_fs_purchased_' . $product_id . '_' . $meta_key, max(0, $past_purchases - $qty));
            }
        }
        $order->delete_meta_data('_lx_fs_recorded');
        $order->save_meta_data();
    }
}
add_action('woocommerce_order_status_cancelled', 'lx_fs_restore_sold_qty');
add_action('woocommerce_order_status_refunded', 'lx_fs_restore_sold_qty');
add_action('woocommerce_order_status_failed', 'lx_fs_restore_sold_qty');

// Add sale end date to variation data for JS
add_filter('woocommerce_available_variation', 'lx_add_sale_end_to_variation', 10, 3);
function lx_add_sale_end_to_variation($data, $product, $variation) {
    $fs_data = lx_get_active_flash_sale();
    $parent_id = $product->get_id();
    
    if ($fs_data && isset($fs_data[$parent_id])) {
        $fs_end_str = isset($fs_data[$parent_id]['end_time']) ? $fs_data[$parent_id]['end_time'] : '';
        $data['sale_end_timestamp'] = $fs_end_str ? strtotime($fs_end_str) * 1000 : false;
        return $data;
    }

    if ($variation->is_on_sale()) {
        $sale_end = $variation->get_date_on_sale_to();
        if ($sale_end) {
            $data['sale_end_timestamp'] = $sale_end->getTimestamp() * 1000;
        } else {
            $data['sale_end_timestamp'] = false;
        }
    } else {
        $data['sale_end_timestamp'] = false;
    }
    return $data;
}

// Display flash sale countdown banner
add_action('woocommerce_single_product_summary', 'lx_render_product_flash_sale_countdown', 5);
function lx_render_product_flash_sale_countdown() {
    global $product;
    if (!$product) return;

    $is_variable = $product->is_type('variable');
    $end_timestamp = 0;
    $default_timestamp = 0;
    $show_banner = false;

    $fs_data = lx_get_active_flash_sale();
    $check_id = $product->is_type('variation') ? $product->get_parent_id() : $product->get_id();
    $is_flash_sale = ($fs_data && isset($fs_data[$check_id]));

    $progress_html = '';
    if ($is_flash_sale) {
        $fs_info = $fs_data[$check_id];
        $fs_end_str = isset($fs_info['end_time']) ? $fs_info['end_time'] : '';
        $end_timestamp = $fs_end_str ? strtotime($fs_end_str) * 1000 : 0;
        $default_timestamp = $end_timestamp;
        $show_banner = true;
        // Bỏ phần hiển thị thanh tiến trình và số lượng đã bán theo yêu cầu của user
    } else {
        if (!$is_variable) {
            if (!$product->is_on_sale()) return;
            $sale_end = $product->get_date_on_sale_to();
            if (!$sale_end) return;
            $end_timestamp = $sale_end->getTimestamp() * 1000;
            $show_banner = true;
        } else {
            $variation_ids = $product->get_children();
            $min_timestamp = null;
            $now = time() * 1000;
            
            foreach ($variation_ids as $variation_id) {
                $variation = wc_get_product($variation_id);
                if ($variation && $variation->is_on_sale()) {
                    $sale_end = $variation->get_date_on_sale_to();
                    if ($sale_end) {
                        $ts = $sale_end->getTimestamp() * 1000;
                        if ($ts > $now) {
                            if ($min_timestamp === null || $ts < $min_timestamp) {
                                $min_timestamp = $ts;
                            }
                        }
                    }
                }
            }
            
            if ($min_timestamp) {
                $end_timestamp = $min_timestamp;
                $default_timestamp = $min_timestamp;
                $show_banner = true;
            }
        }
    }
    
    if (!$show_banner) {
        return; // No sale active, do nothing
    }
    
    $banner_radius = $progress_html ? '6px 6px 0 0' : '6px';
    ?>
    <div class="lx-flash-sale-wrapper">
        <div class="lx-flash-sale-banner" data-default-endtime="<?php echo esc_attr($default_timestamp); ?>" style="background: linear-gradient(90deg, #6a1b9a 0%, #d81b60 100%); border-radius: <?php echo esc_attr($banner_radius); ?>; padding: 10px 15px; display: flex; justify-content: space-between; align-items: center; color: #fff; font-weight: 700; font-size: 14px; <?php echo $progress_html ? '' : 'margin-bottom: 12px;'; ?>">
            <div class="lx-fs-title" style="display: flex; align-items: center; gap: 6px;">
                <i class="fa-solid fa-bolt" style="color: #ffeb3b;"></i>
                <span>FLASH SALE</span>
            </div>
            <div class="lx-fs-countdown" style="display: flex; align-items: center; gap: 8px;">
                <span style="font-size: 13px; font-weight: 500; margin-right: 5px;">Kết thúc sau</span>
                <div class="lx-fs-timer" data-endtime="<?php echo esc_attr($end_timestamp); ?>" style="display: flex; gap: 4px;">
                    <span class="fs-days" style="background: #fff; color: #d81b60; padding: 2px 6px; border-radius: 4px; font-size: 13px; min-width: 24px; text-align: center;">00</span> :
                    <span class="fs-hours" style="background: #fff; color: #d81b60; padding: 2px 6px; border-radius: 4px; font-size: 13px; min-width: 24px; text-align: center;">00</span> :
                    <span class="fs-mins" style="background: #fff; color: #d81b60; padding: 2px 6px; border-radius: 4px; font-size: 13px; min-width: 24px; text-align: center;">00</span> :
                    <span class="fs-secs" style="background: #fff; color: #d81b60; padding: 2px 6px; border-radius: 4px; font-size: 13px; min-width: 24px; text-align: center;">00</span>
                </div>
            </div>
        </div>
        <?php echo $progress_html; ?>
    </div>
    <script>
        jQuery(document).ready(function($) {
            var $banner = $('.lx-flash-sale-banner');
            if ($banner.length === 0) return;
            var $timer = $banner.find('.lx-fs-timer');
            var defaultEndTime = parseInt($banner.attr('data-default-endtime')) || 0;
            var countdownInterval;
            
            function updateTimer() {
                var endTime = parseInt($timer.attr('data-endtime'));
                if (!endTime) return;
                
                var now = new Date().getTime();
                var distance = endTime - now;
                
                if (distance < 0) {
                    $timer.html("<span style='font-size: 13px; background: #fff; color: #d81b60; padding: 2px 6px; border-radius: 4px;'>Đã kết thúc</span>");
                    clearInterval(countdownInterval);
                    return;
                }
                
                var days = Math.floor(distance / (1000 * 60 * 60 * 24));
                var hours = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                var minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
                var seconds = Math.floor((distance % (1000 * 60)) / 1000);
                
                $timer.find('.fs-days').text(days < 10 ? '0' + days : days);
                $timer.find('.fs-hours').text(hours < 10 ? '0' + hours : hours);
                $timer.find('.fs-mins').text(minutes < 10 ? '0' + minutes : minutes);
                $timer.find('.fs-secs').text(seconds < 10 ? '0' + seconds : seconds);
            }
            
            function startCountdown() {
                clearInterval(countdownInterval);
                if ($timer.find('.fs-days').length === 0) {
                     $timer.html('<span class="fs-days" style="background: #fff; color: #d81b60; padding: 2px 6px; border-radius: 4px; font-size: 13px; min-width: 24px; text-align: center;">00</span> : <span class="fs-hours" style="background: #fff; color: #d81b60; padding: 2px 6px; border-radius: 4px; font-size: 13px; min-width: 24px; text-align: center;">00</span> : <span class="fs-mins" style="background: #fff; color: #d81b60; padding: 2px 6px; border-radius: 4px; font-size: 13px; min-width: 24px; text-align: center;">00</span> : <span class="fs-secs" style="background: #fff; color: #d81b60; padding: 2px 6px; border-radius: 4px; font-size: 13px; min-width: 24px; text-align: center;">00</span>');
                }
                updateTimer();
                countdownInterval = setInterval(updateTimer, 1000);
            }

            if ($banner.is(':visible') && parseInt($timer.attr('data-endtime')) > 0) {
                startCountdown();
            }
            
            $('.variations_form').on('show_variation', function(event, variation) {
                if (variation.sale_end_timestamp) {
                    $timer.attr('data-endtime', variation.sale_end_timestamp);
                    $banner.css('display', 'flex');
                    startCountdown();
                } else {
                    $banner.hide();
                    clearInterval(countdownInterval);
                }
            });
            
            $('.variations_form').on('hide_variation reset_data', function() {
                if (defaultEndTime > 0) {
                    $timer.attr('data-endtime', defaultEndTime);
                    $banner.css('display', 'flex');
                    startCountdown();
                } else {
                    $banner.hide();
                    clearInterval(countdownInterval);
                }
            });
        });
    </script>
    <?php
}

/**
 * Thêm nhanh hàng loạt sản phẩm & đồng bộ lịch Flash Sale WooCommerce khi lưu trang cài đặt.
 */
add_action('lx_kit/save_post', 'lx_fs_quick_add_backend_process', 20);
function lx_fs_quick_add_backend_process($post_id) {
    if ($post_id !== 'options') {
        return;
    }
    if (!isset($_POST['lx_kit_page_slug']) || $_POST['lx_kit_page_slug'] !== 'lx-kit-woo-flash-sale') {
        return;
    }

    $campaigns    = lx_kit_get_field('lx_fs_campaigns', 'option');
    $needs_update = false;

    if (is_array($campaigns)) {
        foreach ($campaigns as &$campaign) {
            if (isset($campaign['_quick_group']) && !empty($campaign['_quick_group']['_quick_products'])) {
                $products = $campaign['_quick_group']['_quick_products'];
                $discount = $campaign['_quick_group']['_quick_discount'] ?? '';
                $qty      = $campaign['_quick_group']['_quick_qty'] ?? '';
                $limit    = $campaign['_quick_group']['_quick_limit'] ?? '';

                if (!isset($campaign['lx_fs_items']) || !is_array($campaign['lx_fs_items'])) {
                    $campaign['lx_fs_items'] = [];
                }

                if (!is_array($products)) {
                    $products = [$products];
                }

                foreach ($products as $pid) {
                    $pid = (int) $pid;
                    if ($pid <= 0) {
                        continue;
                    }
                    $campaign['lx_fs_items'][] = [
                        'product_id'       => $pid,
                        'discount_percent' => $discount,
                        'total_qty'        => $qty,
                        'limit_per_user'   => $limit,
                    ];
                }

                $campaign['_quick_group']['_quick_products'] = [];
                $campaign['_quick_group']['_quick_discount'] = '';
                $campaign['_quick_group']['_quick_qty']      = '';
                $campaign['_quick_group']['_quick_limit']    = '';

                $needs_update = true;
            }
        }
        unset($campaign);

        if ($needs_update) {
            lx_kit_update_field('lx_fs_campaigns', $campaigns, 'options');
        }
    }
}

add_action('lx_kit/save_post', 'lx_fs_sync_schedule_backend_process', 21);
function lx_fs_sync_schedule_backend_process($post_id) {
    if ($post_id !== 'options') {
        return;
    }
    if (!isset($_POST['lx_kit_page_slug']) || $_POST['lx_kit_page_slug'] !== 'lx-kit-woo-flash-sale') {
        return;
    }

    $enable = lx_kit_get_field('lx_fs_enable', 'option');
    if (!$enable) {
        return;
    }

    $campaigns = lx_kit_get_field('lx_fs_campaigns', 'option');
    if (is_array($campaigns)) {
        foreach ($campaigns as $campaign) {
            $start_time = isset($campaign['lx_fs_start_time']) ? $campaign['lx_fs_start_time'] : '';
            $end_time   = isset($campaign['lx_fs_end_time']) ? $campaign['lx_fs_end_time'] : '';

            $start_ts = !empty($start_time) ? strtotime($start_time) : '';
            $end_ts   = !empty($end_time) ? strtotime($end_time) : '';

            if (isset($campaign['lx_fs_items']) && is_array($campaign['lx_fs_items'])) {
                foreach ($campaign['lx_fs_items'] as $item) {
                    $pid      = isset($item['product_id']) ? (int) $item['product_id'] : 0;
                    $discount = isset($item['discount_percent']) ? (int) $item['discount_percent'] : 0;

                    if ($pid > 0) {
                        $product = wc_get_product($pid);
                        if ($product && $product->is_type('simple')) {
                            $regular_price = (float) $product->get_regular_price();
                            if ($regular_price > 0 && $discount > 0 && $discount < 100) {
                                $sale_price = $regular_price * (1 - ($discount / 100));
                                $product->set_sale_price($sale_price);
                                $product->set_date_on_sale_from($start_ts ? $start_ts : '');
                                $product->set_date_on_sale_to($end_ts ? $end_ts : '');
                                $product->save();
                            }
                        }
                    }
                }
            }
        }
    }
}
