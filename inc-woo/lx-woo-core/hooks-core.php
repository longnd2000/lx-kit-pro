<?php
/**
 * LX Woo Core Hooks
 * 
 * Clean up and restyle default WooCommerce behavior.
 * 
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Remove default WooCommerce Breadcrumbs
 */
remove_action('woocommerce_before_main_content', 'woocommerce_breadcrumb', 20);

/**
 * Remove default WooCommerce Sidebar
 */
remove_action('woocommerce_sidebar', 'woocommerce_get_sidebar', 10);

/**
 * Update WooCommerce Wrapper to use theme containers
 */
remove_action('woocommerce_before_main_content', 'woocommerce_output_content_wrapper', 10);
remove_action('woocommerce_after_main_content', 'woocommerce_output_content_wrapper_end', 10);

add_action('woocommerce_before_main_content', function() {
    echo '<section class="lx_section"><div class="container">';
}, 10);

add_action('woocommerce_after_main_content', function() {
    echo '</div></section>';
}, 10);

add_filter('woocommerce_get_price_html', function($price, $product) {
    if (empty($product->get_price()) || $product->get_price() == 0) {
        if (function_exists('get_field')) {
            $mode = get_field('lx_woo_site_mode', 'option');
            $hide_contact = get_field('lx_woo_b2b_hide_contact_text', 'option');
            if ($mode === 'b2b' && $hide_contact && (!is_product() || $product->get_id() !== get_queried_object_id())) {
                return '';
            }
        }

        $contact_phone = function_exists('lx_get_field') ? lx_get_field('lx_woo_contact_phone', 'option') : (function_exists('get_field') ? get_field('lx_woo_contact_phone', 'option') : '');
        $show_phone_loop = function_exists('lx_get_field') ? lx_get_field('lx_woo_show_contact_phone_loop', 'option') : (function_exists('get_field') ? get_field('lx_woo_show_contact_phone_loop', 'option') : 0);
        
        $is_single = is_product() && $product->get_id() === get_queried_object_id();
        
        // Hiển thị sđt ở trang chi tiết của chính sản phẩm đó (dưới dạng link gọi), hoặc ở danh sách sản phẩm (dạng text cùng dòng)
        if (!empty($contact_phone) && ($is_single || $show_phone_loop)) {
            if ($is_single) {
                return '<span class="lx_contact_price">' . esc_html__('Liên Hệ', 'lx-landing') . ': <a href="tel:' . esc_attr(preg_replace('/\s+/', '', $contact_phone)) . '">' . esc_html($contact_phone) . '</a></span>';
            } else {
                return '<span class="lx_contact_price">' . esc_html__('Liên Hệ', 'lx-landing') . ': ' . esc_html($contact_phone) . '</span>';
            }
        }
        return '<span class="lx_contact_price">' . esc_html__('Liên Hệ', 'lx-landing') . '</span>';
    }
    return $price;
}, 10, 2);

/**
 * Không cho phép đặt hàng (không thể mua) nếu giá bằng 0 hoặc trống
 */
add_filter('woocommerce_is_purchasable', function($purchasable, $product) {
    if (empty($product->get_price()) || $product->get_price() == 0) {
        return false;
    }
    return $purchasable;
}, 10, 2);


/**
 * B2B Mode Logic
 */

// Add body class when B2B mode is enabled
add_filter('body_class', function($classes) {
    if (class_exists('WooCommerce') && function_exists('get_field')) {
        $mode = get_field('lx_woo_site_mode', 'option');
        if ($mode === 'b2b') {
            $classes[] = 'lx_woo_b2b_mode';
        }
    }
    return $classes;
});

// Block cart and checkout pages in B2B mode (except order-received / thankyou page)
add_action('template_redirect', function() {
    if (!class_exists('WooCommerce') || !function_exists('get_field')) {
        return;
    }

    $mode = get_field('lx_woo_site_mode', 'option');
    if ($mode !== 'b2b') {
        return;
    }

    if (is_cart() || (is_checkout() && !is_wc_endpoint_url('order-received') && !is_wc_endpoint_url('order-pay'))) {
        wp_redirect(home_url());
        exit;
    }
});

/**
 * Register custom WooCommerce Order Status: Delivering (Đang giao hàng)
 */
add_action('init', 'lx_register_delivering_order_status');
function lx_register_delivering_order_status() {
    register_post_status('wc-delivering', array(
        'label'                     => _x('Đang giao hàng', 'Order status', 'lx-landing'),
        'public'                    => true,
        'exclude_from_search'       => false,
        'show_in_admin_all_list'    => true,
        'show_in_admin_status_list' => true,
        'label_count'               => _n_noop('Đang giao hàng <span class="count">(%s)</span>', 'Đang giao hàng <span class="count">(%s)</span>', 'lx-landing')
    ));
}

/**
 * Add custom status to WooCommerce order statuses list (after Processing)
 */
add_filter('wc_order_statuses', 'lx_add_delivering_to_order_statuses');
function lx_add_delivering_to_order_statuses($order_statuses) {
    $new_statuses = array();
    foreach ($order_statuses as $key => $status) {
        $new_statuses[$key] = $status;
        if ('wc-processing' === $key) {
            $new_statuses['wc-delivering'] = _x('Đang giao hàng', 'Order status', 'lx-landing');
        }
    }
    return $new_statuses;
}

/**
 * Add custom status to Bulk Actions dropdown in Orders list
 */
add_filter('bulk_actions-edit-shop_order', 'lx_add_delivering_to_bulk_actions'); // Legacy Order table
add_filter('bulk_actions-woocommerce_page_wc-orders', 'lx_add_delivering_to_bulk_actions'); // HPOS Order table
function lx_add_delivering_to_bulk_actions($bulk_actions) {
    $bulk_actions['mark_delivering'] = __('Đổi sang Đang giao hàng', 'lx-landing');
    return $bulk_actions;
}

/**
 * Handle custom bulk action for transition to Delivering status
 */
add_filter('handle_bulk_actions-edit-shop_order', 'lx_handle_delivering_bulk_action', 10, 3);
add_filter('handle_bulk_actions-woocommerce_page_wc-orders', 'lx_handle_delivering_bulk_action', 10, 3);
function lx_handle_delivering_bulk_action($redirect_to, $action, $ids) {
    if ('mark_delivering' !== $action) {
        return $redirect_to;
    }

    $changed = 0;
    foreach ($ids as $id) {
        $order = wc_get_order($id);
        if ($order) {
            $order->update_status('delivering', __('Trạng thái đơn hàng được thay đổi hàng loạt.', 'lx-landing'));
            $changed++;
        }
    }

    $redirect_to = add_query_arg(array(
        'marked_delivering' => $changed
    ), $redirect_to);

    return $redirect_to;
}

/**
 * Show notice after bulk action execution
 */
add_action('admin_notices', 'lx_delivering_bulk_action_admin_notice');
function lx_delivering_bulk_action_admin_notice() {
    if (empty($_REQUEST['marked_delivering'])) {
        return;
    }

    $count = intval($_REQUEST['marked_delivering']);
    printf(
        '<div class="updated notice is-dismissible"><p>' . 
        _n('%s đơn hàng đã được đổi trạng thái sang Đang giao hàng.', '%s đơn hàng đã được đổi trạng thái sang Đang giao hàng.', $count, 'lx-landing') . 
        '</p></div>', 
        $count
    );
}

/**
 * Add inline CSS to color the "Đang giao hàng" status badge in Admin order tables
 */
add_action('admin_head', 'lx_add_delivering_order_status_css');
function lx_add_delivering_order_status_css() {
    echo '<style>
        /* Modern WC Admin badge styling */
        .wc-order-status.status-delivering,
        mark.order-status.status-delivering {
            background-color: #e0f2fe !important;
            color: #0369a1 !important;
        }
    </style>';
}

/**
 * Add Copy Coupon Code Button inside the Code column
 */
add_action('admin_footer', function() {
    $screen = get_current_screen();
    if ($screen && $screen->id === 'edit-shop_coupon') {
        ?>
        <style>
        .lx-copy-coupon-btn { 
            background: transparent; 
            border: 1px solid transparent; 
            color: #8c8f94; 
            cursor: pointer; 
            padding: 2px 4px; 
            display: inline-flex; 
            align-items: center; 
            justify-content: center; 
            margin-left: 6px; 
            vertical-align: middle; 
            border-radius: 4px; 
            transition: all 0.2s ease; 
        }
        .lx-copy-coupon-btn:hover { 
            background: #f6f7f7; 
            border-color: #c3c4c7;
            color: #2271b1; 
        }
        .lx-copy-coupon-btn:active {
            background: #f0f0f1;
            transform: scale(0.95);
        }
        .lx-copy-coupon-btn:focus { 
            outline: none; 
            box-shadow: 0 0 0 1px #2271b1; 
        }
        .lx-copy-coupon-btn .dashicons { 
            font-size: 16px; 
            width: 16px; 
            height: 16px; 
            margin: 0; 
        }
        </style>
        <script>
        jQuery(document).ready(function($) {
            $('tr.type-shop_coupon').each(function() {
                var $titleEl = $(this).find('.row-title');
                if ($titleEl.length) {
                    var code = $titleEl.text().trim();
                    var $btn = $('<button>', {
                        type: 'button',
                        class: 'lx-copy-coupon-btn',
                        title: 'Copy mã: ' + code,
                        html: '<span class="dashicons dashicons-admin-page"></span>'
                    });
                    
                    $btn.on('click', function(e) {
                        e.preventDefault();
                        
                        var $tempInput = $('<input>').css({position: 'absolute', left: '-1000px', top: '-1000px'}).val(code).appendTo('body').select();
                        document.execCommand('copy');
                        $tempInput.remove();
                        
                        var $icon = $(this).find('.dashicons');
                        $icon.removeClass('dashicons-admin-page').addClass('dashicons-yes-alt').css('color', '#10b981');
                        
                        setTimeout(function() {
                            $icon.removeClass('dashicons-yes-alt').addClass('dashicons-admin-page').css('color', '');
                        }, 1500);
                    });
                    
                    $titleEl.after($btn);
                }
            });
        });
        </script>
        <?php
    }
});

/**
 * Thay đổi ký tự tiền tệ đ -> VNĐ
 */
add_filter('woocommerce_currency_symbol', 'lx_change_existing_currency_symbol', 10, 2);
function lx_change_existing_currency_symbol($currency_symbol, $currency) {
    if ($currency === 'VND' && get_option('options_lx_enable_vnd_currency')) {
        return 'VNĐ';
    }
    return $currency_symbol;
}

/**
 * Disable automatic password generation on WooCommerce registration to let users choose their passwords.
 */
function lx_woo_disable_registration_password_generation()
{
    if (get_option('woocommerce_registration_generate_password') === 'yes') {
        update_option('woocommerce_registration_generate_password', 'no');
    }
}
add_action('init', 'lx_woo_disable_registration_password_generation');

