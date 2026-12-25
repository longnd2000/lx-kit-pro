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
 * Kiểm tra user hiện tại đã dùng hết lượt mua Flash Sale cho sản phẩm này chưa.
 *
 * @param int   $product_id ID sản phẩm gốc.
 * @param array $fs_info    Thông tin Flash Sale của sản phẩm.
 * @return bool
 */
function lx_fs_user_has_reached_limit($product_id, $fs_info) {
    if (!is_user_logged_in()) {
        return false;
    }
    $limit_per_user = intval($fs_info['limit_per_user'] ?? 0);
    if ($limit_per_user <= 0) {
        return false;
    }
    $meta_key = $fs_info['meta_key'] ?? '';
    $past_purchases = $meta_key !== ''
        ? intval(get_user_meta(get_current_user_id(), '_lx_fs_purchased_' . (int) $product_id . '_' . $meta_key, true))
        : 0;
    return $past_purchases >= $limit_per_user;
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

    if (lx_fs_user_has_reached_limit($check_id, $fs_info)) {
        return $price; // User đã dùng hết lượt Flash Sale -> hiển thị giá gốc đồng bộ với giỏ hàng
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
        if ($sold_qty < $fs_info['total_qty'] && !lx_fs_user_has_reached_limit($check_id, $fs_info)) {
            return true;
        }
    }
    return $is_on_sale;
}, 99, 2);

/**
 * Ưu tiên hiển thị số suất Flash Sale còn lại thay cho tổng tồn kho khi sản phẩm đang chạy Flash Sale.
 */
add_filter('woocommerce_get_availability_text', function($availability, $product) {
    if (is_admin() && !wp_doing_ajax()) {
        return $availability;
    }
    if (!$product || !$product->is_in_stock()) {
        return $availability;
    }

    $fs_data = lx_get_active_flash_sale();
    if (!$fs_data) {
        return $availability;
    }

    $check_id = $product->is_type('variation') ? $product->get_parent_id() : $product->get_id();
    if (!isset($fs_data[$check_id])) {
        return $availability;
    }

    $fs_info      = $fs_data[$check_id];
    $total_qty    = intval($fs_info['total_qty'] ?? 0);
    $sold_qty     = !empty($fs_info['meta_key']) ? intval(get_post_meta($check_id, $fs_info['meta_key'], true)) : 0;
    $remaining_fs = max(0, $total_qty - $sold_qty);

    if ($remaining_fs <= 0) {
        return $availability;
    }

    if (lx_fs_user_has_reached_limit($check_id, $fs_info)) {
        return __('Đã hết lượt mua giá Flash Sale (áp dụng giá gốc)', 'lx-landing');
    }

    $display_qty = $remaining_fs;
    if ($product->managing_stock() && $product->get_stock_quantity() !== null) {
        $display_qty = min($remaining_fs, max(0, (int) $product->get_stock_quantity()));
    }

    if ($display_qty <= 0) {
        return $availability;
    }

    return sprintf(__('Còn %d suất Flash Sale', 'lx-landing'), $display_qty);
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
                $product->add_meta_data('_lx_fs_discount_percent', floatval($fs_info['discount_percent']), true);
                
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
 * Gán nhãn & thông tin đối chiếu giá Flash Sale vào từng dòng sản phẩm của đơn hàng.
 */
add_action('woocommerce_checkout_create_order_line_item', function($item, $cart_item_key, $values, $order) {
    if (!isset($values['data'])) {
        return;
    }

    $product      = $values['data'];
    $eligible_qty = $product->get_meta('_lx_fs_eligible_qty');
    if ($eligible_qty === '') {
        return;
    }

    $eligible_qty = intval($eligible_qty);
    $item->add_meta_data('_lx_fs_eligible_qty', $eligible_qty, true);

    if ($eligible_qty <= 0) {
        return;
    }

    $total_qty        = intval($values['quantity'] ?? $item->get_quantity());
    $regular_price    = floatval($product->get_meta('_lx_fs_regular_price'));
    $flash_price      = floatval($product->get_meta('_lx_fs_flash_price'));
    $discount_percent = floatval($product->get_meta('_lx_fs_discount_percent'));

    $label = 'Flash Sale';
    if ($discount_percent > 0) {
        $label .= ' (-' . (fmod($discount_percent, 1.0) == 0.0 ? intval($discount_percent) : $discount_percent) . '%)';
    }
    if ($total_qty > $eligible_qty) {
        $label .= sprintf(' — %d/%d SP', $eligible_qty, $total_qty);
    }

    $fmt_money = function ($amount) {
        if (function_exists('wc_price')) {
            return html_entity_decode(wp_strip_all_tags(wc_price($amount)), ENT_QUOTES, 'UTF-8');
        }
        return number_format($amount, 0, ',', '.') . '₫';
    };

    // Visible meta để hiển thị trực tiếp trong trang Đơn hàng, Email, Hóa đơn & trang Tài khoản
    $item->add_meta_data(__('Chương trình', 'lx-landing'), $label, true);
    if ($regular_price > 0) {
        $item->add_meta_data(__('Giá gốc', 'lx-landing'), $fmt_money($regular_price), true);
    }
    if ($flash_price > 0) {
        $item->add_meta_data(__('Giá Flash Sale', 'lx-landing'), $fmt_money($flash_price), true);
    }

    // Hidden meta phục vụ đối chiếu / thống kê
    $item->add_meta_data('_lx_fs_applied', '1', true);
    if ($discount_percent > 0) {
        $item->add_meta_data('_lx_fs_discount_percent', $discount_percent, true);
    }
    if ($regular_price > 0) {
        $item->add_meta_data('_lx_fs_regular_price', $regular_price, true);
    }
    if ($flash_price > 0) {
        $item->add_meta_data('_lx_fs_flash_price', $flash_price, true);
    }

    if ($order && is_object($order)) {
        $order->update_meta_data('_lx_fs_has_flash_sale', '1');
    }
}, 10, 4);

/**
 * Ẩn các meta key kỹ thuật _lx_fs_* khỏi bảng chi tiết đơn hàng Admin (vì đã có nhãn tiếng Việt).
 */
add_filter('woocommerce_hidden_order_itemmeta', function($hidden_meta) {
    $keys = [
        '_lx_fs_eligible_qty',
        '_lx_fs_applied',
        '_lx_fs_discount_percent',
        '_lx_fs_regular_price',
        '_lx_fs_flash_price',
    ];
    foreach ($keys as $k) {
        if (!in_array($k, $hidden_meta, true)) {
            $hidden_meta[] = $k;
        }
    }
    return $hidden_meta;
}, 20);

/**
 * Chuyển đổi tên key & giá trị kỹ thuật _lx_fs_* sang tiếng Việt nếu có nơi gọi get_formatted_meta_data('').
 */
add_filter('woocommerce_order_item_display_meta_key', function($display_key, $meta, $item) {
    $map = [
        '_lx_fs_eligible_qty'     => __('Số lượng áp dụng Flash Sale', 'lx-landing'),
        '_lx_fs_applied'          => __('Áp dụng Flash Sale', 'lx-landing'),
        '_lx_fs_discount_percent' => __('Mức giảm Flash Sale', 'lx-landing'),
        '_lx_fs_regular_price'    => __('Giá gốc (đối chiếu)', 'lx-landing'),
        '_lx_fs_flash_price'      => __('Giá Flash Sale (đối chiếu)', 'lx-landing'),
    ];
    if (isset($map[$meta->key])) {
        return $map[$meta->key];
    }
    return $display_key;
}, 20, 3);

add_filter('woocommerce_order_item_display_meta_value', function($display_value, $meta, $item) {
    if ($meta->key === '_lx_fs_applied') {
        return ($meta->value === '1' || $meta->value === 1) ? __('Có', 'lx-landing') : __('Không', 'lx-landing');
    }
    if ($meta->key === '_lx_fs_discount_percent' && is_numeric($meta->value)) {
        $pct = (float) $meta->value;
        return '-' . (fmod($pct, 1.0) == 0.0 ? intval($pct) : $pct) . '%';
    }
    if (($meta->key === '_lx_fs_regular_price' || $meta->key === '_lx_fs_flash_price') && is_numeric($meta->value) && function_exists('wc_price')) {
        return html_entity_decode(wp_strip_all_tags(wc_price((float) $meta->value)), ENT_QUOTES, 'UTF-8');
    }
    return $display_value;
}, 20, 3);

/**
 * Ghi nhận số lượng đã bán & ghi chú đối chiếu Flash Sale khi đơn hàng được tạo
 * (hỗ trợ cả Classic Checkout và WooCommerce Block Checkout).
 *
 * @param int|WC_Order $order_or_id ID đơn hàng hoặc đối tượng WC_Order.
 */
function lx_fs_process_order_recorded($order_or_id) {
    $fs_data = lx_get_active_flash_sale();
    if (!$fs_data) return;

    $order = ($order_or_id instanceof WC_Order) ? $order_or_id : wc_get_order($order_or_id);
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
            $remaining_fs_qty = max(0, intval($fs_info['total_qty']) - $sold_qty);

            if ($remaining_fs_qty > 0) {
                $eligible_qty = $item->get_meta('_lx_fs_eligible_qty');

                if ($eligible_qty !== '') {
                    $qty_to_deduct = intval($eligible_qty);
                } else {
                    $qty_to_deduct = intval($item->get_quantity());
                }

                // Chống trừ lố vượt quá tổng suất Flash Sale khi có đơn đặt sát nhau
                $qty_to_deduct = min(max(0, $qty_to_deduct), $remaining_fs_qty);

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
        $order->update_meta_data('_lx_fs_has_flash_sale', '1');
        $order->save_meta_data();

        $note_lines = [__('Đơn hàng có áp dụng Flash Sale:', 'lx-landing')];
        foreach ($order->get_items() as $it) {
            if ($it->get_meta('_lx_fs_applied') === '1') {
                $prog = (string) $it->get_meta(__('Chương trình', 'lx-landing'));
                $reg  = (string) $it->get_meta(__('Giá gốc', 'lx-landing'));
                $fs   = (string) $it->get_meta(__('Giá Flash Sale', 'lx-landing'));
                $qty  = (int) $it->get_meta('_lx_fs_eligible_qty');
                $note_lines[] = sprintf(
                    '• %s (%s, SL: %d) — Giá gốc: %s → Giá FS: %s',
                    $it->get_name(),
                    $prog ?: 'Flash Sale',
                    $qty,
                    $reg ?: '—',
                    $fs ?: '—'
                );
            }
        }
        if (count($note_lines) > 1) {
            $order->add_order_note(implode("\n", $note_lines));
        }
    }
}
add_action('woocommerce_checkout_order_processed', 'lx_fs_process_order_recorded', 10, 1);
add_action('woocommerce_store_api_checkout_order_processed', 'lx_fs_process_order_recorded', 10, 1);

/**
 * Hiển thị badge nhận diện đơn có Flash Sale trong trang chi tiết đơn hàng Admin.
 */
add_action('woocommerce_admin_order_data_after_order_details', function($order) {
    if (!$order || $order->get_meta('_lx_fs_has_flash_sale') !== '1') {
        return;
    }
    echo '<p class="form-field form-field-wide" style="margin-top:12px;">'
        . '<span style="display:inline-flex;align-items:center;gap:6px;padding:5px 10px;border-radius:6px;background:#fff1f2;border:1px solid #fecdd3;color:#be123c;font-weight:700;font-size:12px;">'
        . '⚡ ' . htmlspecialchars(__('ĐƠN HÀNG CÓ ÁP DỤNG FLASH SALE', 'lx-landing'), ENT_QUOTES, 'UTF-8')
        . '</span>'
        . '</p>';
});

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
        $data['sale_end_timestamp'] = $fs_end_str
            ? (function_exists('lx_kit_pcard_datetime_to_ms') ? lx_kit_pcard_datetime_to_ms($fs_end_str) : strtotime($fs_end_str) * 1000)
            : false;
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
        $sold_qty = !empty($fs_info['meta_key']) ? intval(get_post_meta($check_id, $fs_info['meta_key'], true)) : 0;
        $total_qty = intval($fs_info['total_qty'] ?? 0);
        if ($total_qty > 0 && $sold_qty >= $total_qty) {
            return; // Đã hết suất Flash Sale
        }
        if (lx_fs_user_has_reached_limit($check_id, $fs_info)) {
            $limit_per_user = intval($fs_info['limit_per_user'] ?? 0);
            ?>
            <div class="lx-flash-sale-limit-notice" style="background:#fffbeb;border:1px solid #fde68a;color:#92400e;border-radius:8px;padding:10px 14px;margin-bottom:12px;font-size:13px;line-height:1.45;font-weight:500;">
                <?php echo htmlspecialchars(sprintf(__('Bạn đã dùng hết lượt mua giá Flash Sale cho sản phẩm này (tối đa %d suất/tài khoản). Đơn tiếp theo sẽ được tính theo giá gốc.', 'lx-landing'), $limit_per_user), ENT_QUOTES, 'UTF-8'); ?>
            </div>
            <?php
            return;
        }
        $fs_end_str = isset($fs_info['end_time']) ? $fs_info['end_time'] : '';
        $end_timestamp = $fs_end_str
            ? (function_exists('lx_kit_pcard_datetime_to_ms') ? lx_kit_pcard_datetime_to_ms($fs_end_str) : strtotime($fs_end_str) * 1000)
            : 0;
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

/**
 * Tự động mở lại trạng thái còn hàng & nâng tồn kho tối thiểu theo số suất Flash Sale
 * nếu sản phẩm đang hết hàng hoặc tồn kho nhỏ hơn số suất còn lại (KHÔNG động vào sale_price).
 *
 * @param array $campaigns Danh sách chiến dịch Flash Sale.
 * @return int Số sản phẩm đã được cập nhật tồn kho.
 */
function lx_fs_sync_stock_for_campaigns($campaigns) {
    if (!is_array($campaigns) || empty($campaigns)) {
        return 0;
    }

    $now     = current_time('Y-m-d H:i:s');
    $updated = 0;

    foreach ($campaigns as $campaign) {
        $start = isset($campaign['lx_fs_start_time']) ? trim((string) $campaign['lx_fs_start_time']) : '';
        $end   = isset($campaign['lx_fs_end_time']) ? trim((string) $campaign['lx_fs_end_time']) : '';

        // Bỏ qua chiến dịch đã kết thúc
        if ($end !== '' && $end < $now) {
            continue;
        }

        $items = isset($campaign['lx_fs_items']) && is_array($campaign['lx_fs_items']) ? $campaign['lx_fs_items'] : [];
        if (empty($items)) {
            continue;
        }

        $meta_key = ($start !== '' && $end !== '') ? ('_lx_fs_sold_qty_' . md5($start . $end)) : '';

        foreach ($items as $item) {
            $pid       = isset($item['product_id']) ? (int) $item['product_id'] : 0;
            $total_qty = isset($item['total_qty']) ? (int) $item['total_qty'] : 0;
            if ($pid <= 0 || $total_qty <= 0) {
                continue;
            }

            $sold_qty     = $meta_key !== '' ? intval(get_post_meta($pid, $meta_key, true)) : 0;
            $remaining_fs = max(0, $total_qty - $sold_qty);
            if ($remaining_fs <= 0) {
                continue;
            }

            $product = wc_get_product($pid);
            if (!$product || !$product->is_type('simple')) {
                continue;
            }

            $changed = false;
            if ($product->managing_stock()) {
                $current_stock = (int) $product->get_stock_quantity();
                if ($current_stock < $remaining_fs) {
                    $product->set_stock_quantity($remaining_fs);
                    $changed = true;
                }
                if (!$product->is_in_stock()) {
                    $product->set_stock_status('instock');
                    $changed = true;
                }
            } elseif (!$product->is_in_stock()) {
                $product->set_stock_status('instock');
                $changed = true;
            }

            if ($changed) {
                $product->save();
                $updated++;
            }
        }
    }

    return $updated;
}

add_action('lx_kit/save_post', 'lx_fs_sync_stock_on_save', 22);
function lx_fs_sync_stock_on_save($post_id) {
    if ($post_id !== 'options') {
        return;
    }
    if (!isset($_POST['lx_kit_page_slug']) || $_POST['lx_kit_page_slug'] !== 'lx-kit-woo-flash-sale') {
        return;
    }
    if (!lx_kit_get_field('lx_fs_enable', 'option')) {
        return;
    }

    $campaigns = lx_kit_get_field('lx_fs_campaigns', 'option');
    lx_fs_sync_stock_for_campaigns($campaigns);
}

/**
 * Lấy danh sách các chiến dịch Flash Sale đang hoạt động kèm chi tiết sản phẩm & đã bán.
 *
 * @return array
 */
function lx_fs_get_active_campaigns_detailed() {
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $enable = lx_kit_get_field('lx_fs_enable', 'option');
    if (!$enable) {
        $cached = [];
        return $cached;
    }

    $campaigns = lx_kit_get_field('lx_fs_campaigns', 'option');
    if (empty($campaigns) || !is_array($campaigns)) {
        $cached = [];
        return $cached;
    }

    $now    = current_time('Y-m-d H:i:s');
    $result = [];

    foreach ($campaigns as $idx => $campaign) {
        $start = isset($campaign['lx_fs_start_time']) ? trim((string) $campaign['lx_fs_start_time']) : '';
        $end   = isset($campaign['lx_fs_end_time']) ? trim((string) $campaign['lx_fs_end_time']) : '';
        if ($start === '' || $end === '') {
            continue;
        }
        if ($now < $start || $now > $end) {
            continue;
        }

        $items = isset($campaign['lx_fs_items']) && is_array($campaign['lx_fs_items']) ? $campaign['lx_fs_items'] : [];
        if (empty($items)) {
            continue;
        }

        $meta_key    = '_lx_fs_sold_qty_' . md5($start . $end);
        $clean_items = [];
        foreach ($items as $item) {
            $pid = isset($item['product_id']) ? (int) $item['product_id'] : 0;
            if ($pid <= 0) {
                continue;
            }
            $clean_items[] = [
                'product_id'       => $pid,
                'discount_percent' => isset($item['discount_percent']) ? (float) $item['discount_percent'] : 0.0,
                'total_qty'        => isset($item['total_qty']) ? (int) $item['total_qty'] : 0,
                'limit_per_user'   => isset($item['limit_per_user']) ? (int) $item['limit_per_user'] : 0,
                'sold_qty'         => (int) get_post_meta($pid, $meta_key, true),
                'meta_key'         => $meta_key,
                'start_time'       => $start,
                'end_time'         => $end,
            ];
        }

        if (!empty($clean_items)) {
            $end_ms = function_exists('lx_kit_pcard_datetime_to_ms')
                ? lx_kit_pcard_datetime_to_ms($end)
                : (strtotime($end) ? strtotime($end) * 1000 : 0);

            $result[] = [
                'index'            => (int) $idx + 1,
                'name'             => !empty($campaign['campaign_name']) ? (string) $campaign['campaign_name'] : sprintf(__('Flash Sale #%d', 'lx-landing'), (int) $idx + 1),
                'start_time'       => $start,
                'end_time'         => $end,
                'end_timestamp_ms' => $end_ms,
                'meta_key'         => $meta_key,
                'items'            => $clean_items,
            ];
        }
    }

    $cached = $result;
    return $cached;
}

/**
 * JS/CSS xử lý nút "Thêm hàng loạt xuống bảng bên dưới" trong mỗi chiến dịch Flash Sale.
 */
add_action('admin_footer', 'lx_fs_quick_render_admin_js');
function lx_fs_quick_render_admin_js() {
    if (!isset($_GET['page']) || $_GET['page'] !== 'lx-kit-woo-flash-sale') {
        return;
    }
    ?>
    <style>
        .lx-fs-quick-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
        }
        .wp-core-ui .lx-fs-quick-render-btn.button-primary {
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 6px;
            height: 36px;
            min-height: 36px;
            padding: 0 14px;
            line-height: 1 !important;
            border-radius: 8px;
            font-weight: 600;
        }
        .wp-core-ui .lx-fs-quick-render-btn.button-primary .dashicons {
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            width: 16px !important;
            height: 16px !important;
            font-size: 16px !important;
            line-height: 1 !important;
            margin: 0 !important;
            padding: 0 !important;
        }
        .lx-fs-quick-msg {
            font-size: 13px;
            font-weight: 500;
        }
        .lx-fs-quick-msg.is-ok {
            color: #166534;
        }
        .lx-fs-quick-msg.is-err {
            color: #dc2626;
        }
        .lx-fs-camp-sc {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-right: 8px;
        }
        .lx-fs-camp-sc code {
            display: inline-flex;
            align-items: center;
            padding: 3px 8px;
            border-radius: 6px;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #1d4ed8;
            font-size: 12px;
            font-weight: 600;
            line-height: 1.2;
        }
        .wp-core-ui .lx-fs-camp-sc-copy.button-small {
            min-height: 26px;
            height: 26px;
            line-height: 24px;
            padding: 0 8px;
            font-size: 11.5px;
            font-weight: 600;
            border-radius: 6px;
        }
    </style>
    <script>
        jQuery(function ($) {
            function syncCampaignShortcodes() {
                var $rows = $('[data-field-key="field_lx_fs_campaigns"] > .lx-ui-field-input > .lx-ui-repeater > .lx-ui-repeater-rows > .lx-ui-repeater-row');
                $rows.each(function (idx) {
                    var num = idx + 1;
                    var sc = '[lx_flash_sale campaign="' + num + '"]';
                    var $head = $(this).children('.lx-ui-repeater-row-head');
                    var $box = $head.children('.lx-fs-camp-sc');
                    if (!$box.length) {
                        $box = $(
                            '<span class="lx-fs-camp-sc">' +
                                '<code class="lx-fs-camp-sc-code"></code>' +
                                '<button type="button" class="button button-small lx-fs-camp-sc-copy"><?php echo esc_js(__('Copy', 'lx-landing')); ?></button>' +
                            '</span>'
                        );
                        $head.children('.lx-ui-repeater-row-actions').before($box);
                    }
                    $box.find('.lx-fs-camp-sc-code').text(sc);
                    $box.find('.lx-fs-camp-sc-copy').attr('data-shortcode', sc);
                });
            }

            syncCampaignShortcodes();

            $(document).on('click', '[data-field-key="field_lx_fs_campaigns"] > .lx-ui-field-input > .lx-ui-repeater > .lx-ui-repeater-footer .lx-ui-repeater-add, .lx-ui-repeater-remove', function () {
                setTimeout(syncCampaignShortcodes, 30);
            });

            $(document).on('sortupdate', '[data-field-key="field_lx_fs_campaigns"] > .lx-ui-field-input > .lx-ui-repeater > .lx-ui-repeater-rows', function () {
                setTimeout(syncCampaignShortcodes, 30);
            });

            $(document).on('click', '.lx-fs-camp-sc-copy', function (e) {
                e.preventDefault();
                var $btn = $(this);
                var sc = $btn.attr('data-shortcode') || '';
                if (!sc) return;

                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(sc);
                } else {
                    var $tmp = $('<textarea>').val(sc).appendTo('body').select();
                    document.execCommand('copy');
                    $tmp.remove();
                }

                var orig = $btn.text();
                $btn.text('<?php echo esc_js(__('Đã copy!', 'lx-landing')); ?>');
                setTimeout(function () {
                    $btn.text(orig);
                }, 1400);
            });

            $(document).on('click', '.lx-fs-quick-render-btn', function (e) {
                e.preventDefault();
                var $btn = $(this);
                var $campaignRow = $btn.closest('.lx-ui-repeater-row');
                var $quickGroup = $btn.closest('.lx-ui-group-box');
                var $msg = $btn.siblings('.lx-fs-quick-msg');

                var $prodSelect = $quickGroup.find('[data-field-key="field_lx_fs_quick_products"] select').first();
                var selected = [];
                if ($prodSelect.length && typeof $prodSelect.select2 === 'function') {
                    selected = $prodSelect.select2('data') || [];
                } else if ($prodSelect.length) {
                    $prodSelect.find('option:selected').each(function () {
                        selected.push({ id: $(this).val(), text: $(this).text() });
                    });
                }

                selected = selected.filter(function (item) {
                    return item && item.id && String(item.id) !== '';
                });

                if (!selected.length) {
                    $msg.removeClass('is-ok').addClass('is-err').text('<?php echo esc_js(__('Vui lòng chọn ít nhất 1 sản phẩm trước khi thêm.', 'lx-landing')); ?>');
                    return;
                }

                var discount = $quickGroup.find('[data-field-key="field_lx_fs_quick_discount"] input').val() || '';
                var qty = $quickGroup.find('[data-field-key="field_lx_fs_quick_qty"] input').val() || '';
                var limit = $quickGroup.find('[data-field-key="field_lx_fs_quick_limit"] input').val() || '';

                var $itemsRep = $campaignRow.find('[data-field-key="field_lx_fs_items"] .lx-ui-repeater').first();
                if (!$itemsRep.length) {
                    return;
                }

                var token = $itemsRep.data('token');
                var $rows = $itemsRep.find('.lx-ui-repeater-rows').first();
                var tplHtml = $itemsRep.children('template.lx-ui-repeater-tpl').html() || '';

                // Thu thập ID sản phẩm đã có trong bảng để tránh trùng
                var existingIds = {};
                $rows.find('[data-field-key="field_lx_fs_product"] select').each(function () {
                    var v = String($(this).val() || '');
                    if (v !== '') {
                        existingIds[v] = true;
                    }
                });

                var addedCount = 0;
                var skippedCount = 0;

                selected.forEach(function (item, idx) {
                    var pid = String(item.id);
                    if (existingIds[pid]) {
                        skippedCount++;
                        return;
                    }
                    existingIds[pid] = true;

                    var nextIdx = 'r' + Date.now() + '_' + idx + '_' + Math.floor(Math.random() * 1000);
                    var rowHtml = tplHtml.split(token).join(nextIdx);
                    var $newRow = $(rowHtml);

                    var $itemSel = $newRow.find('[data-field-key="field_lx_fs_product"] select').first();
                    if ($itemSel.length) {
                        var opt = new Option(item.text || ('#' + pid), pid, true, true);
                        $itemSel.append(opt).val(pid);
                    }
                    if (discount !== '') {
                        $newRow.find('[data-field-key="field_lx_fs_discount"] input').val(discount);
                    }
                    if (qty !== '') {
                        $newRow.find('[data-field-key="field_lx_fs_qty"] input').val(qty);
                    }
                    if (limit !== '') {
                        $newRow.find('[data-field-key="field_lx_fs_limit"] input').val(limit);
                    }

                    $rows.append($newRow);
                    if (typeof window.lxKitInitSelect2 === 'function') {
                        window.lxKitInitSelect2($newRow);
                    }
                    addedCount++;
                });

                // Đánh lại số thứ tự các dòng trong bảng
                $rows.children('.lx-ui-repeater-row').each(function (i) {
                    $(this).find('.lx-ui-repeater-num').first().text('#' + (i + 1));
                });

                // Reset khu vực thêm nhanh sau khi đã render xuống bảng
                $prodSelect.val(null).trigger('change');
                $quickGroup.find('[data-field-key="field_lx_fs_quick_discount"] input').val('');
                $quickGroup.find('[data-field-key="field_lx_fs_quick_qty"] input').val('');
                $quickGroup.find('[data-field-key="field_lx_fs_quick_limit"] input').val('');

                var statusText = '<?php echo esc_js(__('Đã render ', 'lx-landing')); ?>' + addedCount + '<?php echo esc_js(__(' sản phẩm vào bảng bên dưới.', 'lx-landing')); ?>';
                if (skippedCount > 0) {
                    statusText += ' (<?php echo esc_js(__('bỏ qua ', 'lx-landing')); ?>' + skippedCount + '<?php echo esc_js(__(' SP đã có', 'lx-landing')); ?>)';
                }
                if (addedCount > 0) {
                    statusText += ' <?php echo esc_js(__('Bấm Lưu thay đổi để lưu lại.', 'lx-landing')); ?>';
                }
                $msg.removeClass('is-err').addClass('is-ok').text(statusText);
            });
        });
    </script>
    <?php
}

