<?php
/**
 * LX Woo Order Again (Đặt lại đơn hàng cũ)
 *
 * Cho phép khách hàng đặt lại sản phẩm từ các đơn hàng cũ trong trang Tài khoản
 * (danh sách đơn hàng & chi tiết đơn hàng), tự động kiểm tra trạng thái hợp lệ,
 * tồn kho, tính khả dụng của sản phẩm và hiển thị thông báo tiếng Việt.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Use LX Kit Pro's cross-theme order-again.php template on any WordPress theme (Flatsome, Elementor, LX Landing, etc.).
 *
 * @param string $template      Located template path.
 * @param string $template_name Template relative path.
 * @param string $template_path Template base path.
 * @return string
 */
function lx_woo_locate_order_again_template($template, $template_name, $template_path)
{
    if ($template_name === 'order/order-again.php' && defined('LX_KIT_WOO_PATH')) {
        $plugin_template = LX_KIT_WOO_PATH . 'templates/order/order-again.php';
        if (file_exists($plugin_template)) {
            return $plugin_template;
        }
    }
    return $template;
}
add_filter('woocommerce_locate_template', 'lx_woo_locate_order_again_template', 20, 3);

/**
 * Danh sách trạng thái đơn hàng cho phép đặt lại.
 *
 * @return array
 */
function lx_woo_get_valid_order_again_statuses()
{
    return array('completed');
}

/**
 * Chuẩn hóa danh sách trạng thái đơn hàng hợp lệ cho chức năng Đặt lại (chỉ đơn Đã hoàn thành).
 *
 * @param array $statuses Danh sách trạng thái mặc định.
 * @return array
 */
function lx_woo_filter_valid_order_again_statuses($statuses)
{
    return lx_woo_get_valid_order_again_statuses();
}
add_filter('woocommerce_valid_order_statuses_for_order_again', 'lx_woo_filter_valid_order_again_statuses', 10, 1);

/**
 * Kiểm tra website có đang bật chế độ B2B hoặc chưa khai báo BCT (chặn đặt hàng).
 *
 * @return bool
 */
function lx_woo_order_again_is_blocked_mode()
{
    if (function_exists('lx_woo_is_not_declared_bct_mode') && lx_woo_is_not_declared_bct_mode()) {
        return true;
    }

    $site_mode = '';
    if (function_exists('lx_get_field')) {
        $site_mode = (string) lx_get_field('lx_woo_site_mode', 'option');
    } elseif (function_exists('get_field')) {
        $site_mode = (string) get_field('lx_woo_site_mode', 'option');
    } else {
        $site_mode = (string) get_option('options_lx_woo_site_mode', '');
    }

    return ($site_mode === 'b2b');
}

/**
 * Kiểm tra một dòng sản phẩm trong đơn hàng cũ còn có thể đặt lại hay không.
 *
 * @param WC_Order_Item $item Item trong đơn hàng.
 * @return bool
 */
function lx_woo_is_item_reorderable($item)
{
    if (!is_object($item) || !is_callable(array($item, 'get_product'))) {
        return false;
    }

    $product = $item->get_product();
    if (!($product instanceof WC_Product)) {
        return false;
    }

    // Sản phẩm biến thể chưa có variation_id cụ thể
    if ($product->is_type('variable')) {
        return false;
    }

    if ($product->is_type('variation')) {
        $parent_id = (int) $product->get_parent_id();
        $parent    = $parent_id > 0 ? wc_get_product($parent_id) : false;
        if (!($parent instanceof WC_Product) || $parent->get_status() !== 'publish') {
            return false;
        }
    }

    if ($product->get_status() !== 'publish') {
        return false;
    }

    if (!$product->is_purchasable() || !$product->is_in_stock()) {
        return false;
    }

    return true;
}

/**
 * Kiểm tra đơn hàng có hợp lệ để hiển thị / thực hiện Đặt lại hay không.
 *
 * @param WC_Order|int $order Đơn hàng hoặc ID đơn hàng.
 * @return bool
 */
function lx_woo_can_order_again($order)
{
    if (is_numeric($order)) {
        $order = wc_get_order((int) $order);
    }

    if (!($order instanceof WC_Order) || !$order->get_id()) {
        return false;
    }

    if (!is_user_logged_in() || lx_woo_order_again_is_blocked_mode()) {
        return false;
    }

    // Loại trừ đơn nạp / rút ví nội bộ
    if ($order->get_meta('_is_wallet_deposit') === 'yes' || $order->get_meta('_is_wallet_withdrawal') === 'yes') {
        return false;
    }

    if (!current_user_can('order_again', $order->get_id())) {
        return false;
    }

    $valid_statuses = apply_filters('woocommerce_valid_order_statuses_for_order_again', lx_woo_get_valid_order_again_statuses());
    if (!$order->has_status($valid_statuses)) {
        return false;
    }

    $items = $order->get_items();
    if (empty($items)) {
        return false;
    }

    foreach ($items as $item) {
        if (lx_woo_is_item_reorderable($item)) {
            return true;
        }
    }

    return false;
}

/**
 * Tạo URL đặt lại đơn hàng có nonce bảo mật.
 *
 * @param WC_Order $order Đối tượng đơn hàng.
 * @return string
 */
function lx_woo_get_order_again_url($order)
{
    if (!($order instanceof WC_Order) || !$order->get_id()) {
        return '';
    }

    return add_query_arg(
        array(
            'order_again' => $order->get_id(),
            '_wpnonce'    => wp_create_nonce('woocommerce-order_again'),
        ),
        wc_get_cart_url()
    );
}

/**
 * Thêm nút "Đặt lại" vào cột Thao tác trên trang Danh sách đơn hàng (/my-account/orders/).
 *
 * @param array    $actions Danh sách hành động hiện có.
 * @param WC_Order $order   Đối tượng đơn hàng.
 * @return array
 */
function lx_woo_add_order_again_action($actions, $order)
{
    if (!is_account_page() || is_wc_endpoint_url('view-order') || is_order_received_page()) {
        return $actions;
    }

    if (!lx_woo_can_order_again($order)) {
        return $actions;
    }

    $order_again_url = lx_woo_get_order_again_url($order);
    if (empty($order_again_url)) {
        return $actions;
    }

    $order_again_action = array(
        'url'        => $order_again_url,
        'name'       => __('Đặt lại', 'lx-landing'),
        'aria-label' => __('Đặt lại đơn hàng #', 'lx-landing') . $order->get_order_number(),
    );

    $new_actions = array();
    $inserted    = false;

    foreach ($actions as $key => $action) {
        $new_actions[$key] = $action;
        if ($key === 'view') {
            $new_actions['order-again'] = $order_again_action;
            $inserted = true;
        }
    }

    if (!$inserted) {
        $new_actions['order-again'] = $order_again_action;
    }

    return $new_actions;
}
add_filter('woocommerce_my_account_my_orders_actions', 'lx_woo_add_order_again_action', 20, 2);

/**
 * Bảo vệ giỏ hàng hiện tại trước khi WC_Cart_Session chạy nếu đơn hàng cũ không còn sản phẩm khả dụng.
 */
function lx_woo_guard_order_again_request()
{
    if (!isset($_GET['order_again'], $_GET['_wpnonce']) || !is_user_logged_in()) {
        return;
    }

    $nonce_value = wp_unslash($_GET['_wpnonce']);
    if (!wp_verify_nonce($nonce_value, 'woocommerce-order_again')) {
        return;
    }

    $order_id = absint($_GET['order_again']);
    $order    = $order_id > 0 ? wc_get_order($order_id) : false;

    if (!lx_woo_can_order_again($order)) {
        $valid_statuses = apply_filters('woocommerce_valid_order_statuses_for_order_again', lx_woo_get_valid_order_again_statuses());
        if ($order instanceof WC_Order && !$order->has_status($valid_statuses)) {
            $notice_msg = __('Chỉ các đơn hàng đã hoàn thành mới có thể đặt lại.', 'lx-landing');
        } else {
            $notice_msg = __('Đơn hàng này hiện không thể đặt lại vì sản phẩm đã hết hàng hoặc ngừng kinh doanh.', 'lx-landing');
        }
        wc_add_notice($notice_msg, 'error');
        $redirect_url = function_exists('wc_get_account_endpoint_url') ? wc_get_account_endpoint_url('orders') : wc_get_page_permalink('myaccount');
        wp_safe_redirect($redirect_url);
        exit;
    }
}
add_action('wp_loaded', 'lx_woo_guard_order_again_request', 5);

/**
 * Kiểm tra thêm điều kiện publish & is_purchasable khi WooCommerce nạp lại từng sản phẩm từ đơn cũ.
 *
 * @param bool  $passed       Trạng thái hợp lệ hiện tại.
 * @param int   $product_id   ID sản phẩm.
 * @param int   $quantity     Số lượng.
 * @param int   $variation_id ID biến thể.
 * @param array $variations   Thuộc tính biến thể.
 * @return bool
 */
function lx_woo_validate_order_again_item($passed, $product_id, $quantity, $variation_id = 0, $variations = array())
{
    if (!$passed || !isset($_GET['order_again'])) {
        return $passed;
    }

    $target_id = $variation_id ? (int) $variation_id : (int) $product_id;
    $product   = wc_get_product($target_id);
    if (!($product instanceof WC_Product)) {
        return false;
    }

    if ($product->get_status() !== 'publish' || !$product->is_purchasable() || !$product->is_in_stock()) {
        return false;
    }

    if ($product->is_type('variation')) {
        $parent = wc_get_product($product->get_parent_id());
        if (!($parent instanceof WC_Product) || $parent->get_status() !== 'publish') {
            return false;
        }
    }

    return true;
}
add_filter('woocommerce_add_to_cart_validation', 'lx_woo_validate_order_again_item', 20, 5);

/**
 * Khôi phục danh sách Dịch vụ dùng chung (Global Services) đã lưu trên item đơn hàng cũ.
 *
 * @param WC_Order_Item_Product $item    Dòng sản phẩm trong đơn hàng cũ.
 * @param WC_Product            $product Đối tượng sản phẩm/biến thể hiện tại.
 * @return array
 */
function lx_woo_resolve_order_again_global_services($item, $product)
{
    if (!($item instanceof WC_Order_Item_Product) || !($product instanceof WC_Product)) {
        return array();
    }

    if (!function_exists('lx_woo_is_global_services_enabled') || !lx_woo_is_global_services_enabled()) {
        return array();
    }

    if (!function_exists('lx_woo_is_product_eligible_for_services') || !lx_woo_is_product_eligible_for_services($product)) {
        return array();
    }

    $saved_services = $item->get_meta('_lx_services_data', true);
    if (empty($saved_services) || !is_array($saved_services)) {
        return array();
    }

    $active_groups = function_exists('lx_woo_get_service_groups') ? lx_woo_get_service_groups() : array();
    if (empty($active_groups) || !is_array($active_groups)) {
        return array();
    }

    $restored_items  = array();
    $services_total  = 0.0;
    $seen_item_keys  = array();
    $seen_or_groups  = array();

    foreach ($saved_services as $srv) {
        if (!is_array($srv)) {
            continue;
        }

        $saved_group_code  = isset($srv['group_code']) ? sanitize_key($srv['group_code']) : '';
        $saved_item_code   = isset($srv['item_code']) ? sanitize_key($srv['item_code']) : '';
        $saved_group_title = isset($srv['group_title']) ? trim((string) $srv['group_title']) : '';
        $saved_item_name   = isset($srv['item_name']) ? trim((string) $srv['item_name']) : '';

        $matched_group = null;
        $matched_item  = null;

        if ($saved_group_code !== '' && $saved_item_code !== '' && isset($active_groups[$saved_group_code]['items'][$saved_item_code])) {
            $matched_group = $active_groups[$saved_group_code];
            $matched_item  = $active_groups[$saved_group_code]['items'][$saved_item_code];
        } elseif ($saved_item_name !== '') {
            // Dự phòng khớp theo tiêu đề nhóm + tên dịch vụ nếu mã code đã thay đổi
            foreach ($active_groups as $grp) {
                if ($saved_group_title !== '' && isset($grp['title']) && $grp['title'] !== $saved_group_title) {
                    continue;
                }
                if (!empty($grp['items']) && is_array($grp['items'])) {
                    foreach ($grp['items'] as $itm) {
                        if (isset($itm['name']) && $itm['name'] === $saved_item_name) {
                            $matched_group = $grp;
                            $matched_item  = $itm;
                            break 2;
                        }
                    }
                }
            }
        }

        if (!is_array($matched_group) || !is_array($matched_item)) {
            continue;
        }

        $group_code = $matched_group['code'];
        $item_code  = $matched_item['code'];
        $group_type = isset($matched_group['type']) ? $matched_group['type'] : 'and';

        if ($group_type === 'or') {
            if (!empty($seen_or_groups[$group_code])) {
                continue;
            }
            $seen_or_groups[$group_code] = true;
        }

        $unique_key = $group_code . '::' . $item_code;
        if (!empty($seen_item_keys[$unique_key])) {
            continue;
        }
        $seen_item_keys[$unique_key] = true;

        $price = isset($matched_item['price']) ? (float) $matched_item['price'] : 0.0;
        $services_total += $price;

        $restored_items[] = array(
            'group_code'  => $group_code,
            'group_title' => $matched_group['title'],
            'item_code'   => $item_code,
            'item_name'   => $matched_item['name'],
            'item_price'  => $price,
        );
    }

    if (empty($restored_items)) {
        return array();
    }

    return array(
        'items'               => $restored_items,
        'services_total'      => (float) $services_total,
        'base_price_snapshot' => (float) $product->get_price(),
    );
}

/**
 * Đồng bộ toàn bộ tùy chọn (Dịch vụ dùng chung & cart item data) từ đơn cũ sang giỏ hàng khi Đặt lại.
 *
 * @param array                 $cart_item_data Dữ liệu bổ sung của cart item.
 * @param WC_Order_Item_Product $item           Dòng sản phẩm trong đơn cũ.
 * @param WC_Order              $order          Đơn hàng cũ.
 * @return array
 */
function lx_woo_restore_order_again_cart_item_data($cart_item_data, $item, $order)
{
    if (!($item instanceof WC_Order_Item_Product)) {
        return $cart_item_data;
    }

    $product = $item->get_product();
    if (!($product instanceof WC_Product)) {
        return $cart_item_data;
    }

    $restored_services = lx_woo_resolve_order_again_global_services($item, $product);
    if (!empty($restored_services['items'])) {
        $cart_item_data['lx_global_services'] = $restored_services;
    }

    return $cart_item_data;
}
add_filter('woocommerce_order_again_cart_item_data', 'lx_woo_restore_order_again_cart_item_data', 20, 3);

/**
 * Đồng bộ thuộc tính biến thể & giới hạn số lượng đặt lại theo tồn kho hiện tại.
 *
 * @param array  $cart_item Dữ liệu item trong giỏ.
 * @param string $cart_id   Cart item key.
 * @return array
 */
function lx_woo_clamp_order_again_item_stock($cart_item, $cart_id)
{
    if (empty($cart_item['data']) || !($cart_item['data'] instanceof WC_Product)) {
        return $cart_item;
    }

    $product = $cart_item['data'];

    // Bổ sung đầy đủ thuộc tính biến thể còn thiếu nếu đơn cũ lưu thiếu meta thuộc tính
    if (!empty($cart_item['variation_id']) && $product instanceof WC_Product_Variation) {
        if (!isset($cart_item['variation']) || !is_array($cart_item['variation'])) {
            $cart_item['variation'] = array();
        }
        $var_attrs = $product->get_variation_attributes();
        if (is_array($var_attrs)) {
            foreach ($var_attrs as $attr_key => $attr_val) {
                if ($attr_val !== '' && (!isset($cart_item['variation'][$attr_key]) || $cart_item['variation'][$attr_key] === '')) {
                    $cart_item['variation'][$attr_key] = $attr_val;
                }
            }
        }
    }

    if ($product->managing_stock() && !$product->backorders_allowed()) {
        $stock_qty = $product->get_stock_quantity();
        if ($stock_qty !== null && $stock_qty > 0 && isset($cart_item['quantity']) && (int) $cart_item['quantity'] > (int) $stock_qty) {
            $cart_item['quantity'] = (int) $stock_qty;
            if (!isset($GLOBALS['lx_woo_order_again_clamped_items']) || !is_array($GLOBALS['lx_woo_order_again_clamped_items'])) {
                $GLOBALS['lx_woo_order_again_clamped_items'] = array();
            }
            $GLOBALS['lx_woo_order_again_clamped_items'][] = $product->get_name();
        }
    }

    return $cart_item;
}
add_filter('woocommerce_add_order_again_cart_item', 'lx_woo_clamp_order_again_item_stock', 10, 2);

/**
 * Chuẩn hóa thông báo tiếng Việt sau khi đặt lại đơn hàng cũ.
 *
 * @param int   $order_id    ID đơn hàng cũ.
 * @param array $order_items Danh sách item của đơn cũ.
 * @param array $cart        Mảng giỏ hàng mới.
 */
function lx_woo_handle_ordered_again_notices($order_id, $order_items, &$cart)
{
    $order = wc_get_order((int) $order_id);
    if (!($order instanceof WC_Order)) {
        return;
    }

    $GLOBALS['lx_woo_order_again_active_order'] = $order;

    add_filter('woocommerce_add_success', 'lx_woo_translate_order_again_success_notice', 20);
    add_filter('woocommerce_add_error', 'lx_woo_translate_order_again_error_notice', 20);

    if (!empty($GLOBALS['lx_woo_order_again_clamped_items']) && is_array($GLOBALS['lx_woo_order_again_clamped_items'])) {
        $clamped_names = array_unique($GLOBALS['lx_woo_order_again_clamped_items']);
        wc_add_notice(
            __('Số lượng một số sản phẩm đã được điều chỉnh theo tồn kho hiện có: ', 'lx-landing') . implode(', ', $clamped_names) . '.',
            'notice'
        );
        unset($GLOBALS['lx_woo_order_again_clamped_items']);
    }
}
add_action('woocommerce_ordered_again', 'lx_woo_handle_ordered_again_notices', 10, 3);

/**
 * Việt hóa thông báo thêm giỏ hàng thành công khi đặt lại đơn cũ.
 *
 * @param string $message Nội dung thông báo mặc định.
 * @return string
 */
function lx_woo_translate_order_again_success_notice($message)
{
    if (empty($GLOBALS['lx_woo_order_again_active_order']) || !($GLOBALS['lx_woo_order_again_active_order'] instanceof WC_Order)) {
        return $message;
    }

    $order        = $GLOBALS['lx_woo_order_again_active_order'];
    $order_number = $order->get_order_number();

    remove_filter('woocommerce_add_success', 'lx_woo_translate_order_again_success_notice', 20);
    remove_filter('woocommerce_add_error', 'lx_woo_translate_order_again_error_notice', 20);
    unset($GLOBALS['lx_woo_order_again_active_order']);

    return __('Đã thêm sản phẩm từ đơn hàng #', 'lx-landing') . $order_number . __(' vào giỏ hàng.', 'lx-landing');
}

/**
 * Việt hóa thông báo sản phẩm không khả dụng khi đặt lại đơn cũ.
 *
 * @param string $message Nội dung thông báo lỗi mặc định.
 * @return string
 */
function lx_woo_translate_order_again_error_notice($message)
{
    if (empty($GLOBALS['lx_woo_order_again_active_order']) || !($GLOBALS['lx_woo_order_again_active_order'] instanceof WC_Order)) {
        return $message;
    }

    $count = 1;
    if (preg_match('/\d+/', (string) $message, $matches)) {
        $count = (int) $matches[0];
    }

    remove_filter('woocommerce_add_error', 'lx_woo_translate_order_again_error_notice', 20);

    return $count . __(' sản phẩm trong đơn hàng cũ hiện không khả dụng nên chưa được thêm vào giỏ hàng.', 'lx-landing');
}
