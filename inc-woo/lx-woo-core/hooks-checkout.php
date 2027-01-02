<?php
/**
 * LX Woo Checkout Hooks
 * 
 * Custom hooks and layout modifications for Checkout page.
 * 
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Remove Coupon Form on Checkout Page
 */
remove_action('woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form', 10);

/**
 * Wrap Checkout in lx_section container and handle title/notices
 */
function lx_checkout_wrapper_start() {
    // Check if we are already inside a wrapper to avoid double wrapping
    if (!did_action('lx_before_main_content_done')) {
        echo '<section class="lx_section lx_checkout_section"><div class="container">';
        echo '<div class="lx_checkout_inner">';
        do_action('lx_before_main_content_done');
    }
    $home_url = home_url('/');
    $shop_id  = function_exists('wc_get_page_id') ? (int) wc_get_page_id('shop') : 0;
    $shop_url = $shop_id > 0 ? apply_filters('woocommerce_return_to_shop_redirect', wc_get_page_permalink('shop')) : '';

    echo '<nav class="lx_checkout_breadcrumb" aria-label="' . esc_attr__('Đường dẫn', 'lx-landing') . '">';
    echo '<a href="' . esc_url($home_url) . '">' . esc_html__('Trang chủ', 'lx-landing') . '</a>';
    if ($shop_url !== '') {
        echo '<span class="lx_bc_sep" aria-hidden="true">/</span>';
        echo '<a href="' . esc_url($shop_url) . '">' . esc_html__('Cửa hàng', 'lx-landing') . '</a>';
    }
    echo '<span class="lx_bc_sep" aria-hidden="true">/</span>';
    echo '<span aria-current="page">' . esc_html__('Thanh toán', 'lx-landing') . '</span>';
    echo '</nav>';

    echo '<div class="lx_checkout_heading_row">';
    echo '<h1 class="lx_cart_title">' . esc_html__('Thanh toán', 'lx-landing') . '</h1>';
    if ($shop_url !== '') {
        echo '<a class="lx_checkout_back_link" href="' . esc_url($shop_url) . '"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i><span>' . esc_html__('Tiếp tục mua sắm', 'lx-landing') . '</span></a>';
    }
    echo '</div>';
}
add_action('woocommerce_before_checkout_form', 'lx_checkout_wrapper_start', 5);

/**
 * Print notices inside the checkout box
 */
add_action('woocommerce_checkout_before_customer_details', function() {
    wc_print_notices();
}, 10);

function lx_checkout_wrapper_end() {
    echo '</div></div></section>'; // Close lx_checkout_inner, container, lx_section
}
add_action('woocommerce_after_checkout_form', 'lx_checkout_wrapper_end', 20);

/**
 * Wrap #order_review_heading and #order_review into a single right column container
 * so either the left or right column can stick cleanly based on height.
 */
function lx_checkout_right_col_start() {
    echo '<div class="lx_checkout_right_col" id="lxCheckoutRightCol">';
}
add_action('woocommerce_checkout_before_order_review_heading', 'lx_checkout_right_col_start', 5);

function lx_checkout_right_col_end() {
    echo '</div>';
}
add_action('woocommerce_checkout_after_order_review', 'lx_checkout_right_col_end', 20);

/**
 * Render fixed sticky checkout bar (Total + Place Order CTA) when #place_order is below the viewport.
 */
function lx_checkout_render_sticky_bar() {
    if (!function_exists('is_checkout') || !is_checkout() || is_wc_endpoint_url('order-received') || is_wc_endpoint_url('order-pay')) {
        return;
    }
    if (!function_exists('WC') || !WC()->cart || WC()->cart->is_empty()) {
        return;
    }

    $total_html = WC()->cart->get_total();
    ?>
    <div id="lxCheckoutStickyBar" class="lx_checkout_sticky_bar" aria-hidden="true">
        <div class="container">
            <div class="lx_checkout_sticky_inner">
                <div class="lx_checkout_sticky_summary">
                    <span class="lx_checkout_sticky_label">
                        <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                        <span><?php echo htmlspecialchars(__('Tổng thanh toán', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
                    </span>
                    <strong class="lx_checkout_sticky_total" id="lxCheckoutStickyTotal"><?php echo $total_html; ?></strong>
                </div>
                <button type="button" class="lx_checkout_sticky_btn" id="lxCheckoutStickySubmit">
                    <span class="lx_checkout_sticky_btn_text"><?php echo htmlspecialchars(__('Đặt hàng ngay', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
                    <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                </button>
            </div>
        </div>
    </div>
    <?php
}
add_action('woocommerce_after_checkout_form', 'lx_checkout_render_sticky_bar', 25);

/**
 * Script synchronizing sticky checkout bar visibility, live total, and submit action.
 */
function lx_checkout_sticky_bar_script() {
    if (!function_exists('is_checkout') || !is_checkout() || is_wc_endpoint_url('order-received') || is_wc_endpoint_url('order-pay')) {
        return;
    }
    ?>
    <script type="text/javascript">
    jQuery(document).ready(function($) {
        var $bar = $('#lxCheckoutStickyBar');
        if (!$bar.length) {
            return;
        }

        var $stickyTotal = $('#lxCheckoutStickyTotal');
        var $stickyBtn   = $('#lxCheckoutStickySubmit');
        var $leftCol     = $('#customer_details');
        var $rightCol    = $('#lxCheckoutRightCol');
        var rafPending   = false;
        var stickyRaf    = false;

        function getStickyTopOffset() {
            var adminH = 0;
            var $adminBar = $('#wpadminbar');
            if ($adminBar.length && $adminBar.is(':visible') && $adminBar.css('position') === 'fixed') {
                adminH = $adminBar.outerHeight() || 0;
            }

            var $header = $('header.lx_site_header.lx_sticky_header, .lx_sticky_header, header.lx_site_header, header.site-header').first();
            if ($header.length && $header.is(':visible')) {
                var headerPos = $header.css('position');
                if (headerPos === 'fixed' || headerPos === 'sticky' || $header.hasClass('lx_sticky_header')) {
                    var cssTop = parseFloat($header.css('top'));
                    var stuckTop = isNaN(cssTop) ? 0 : Math.max(0, cssTop);
                    var headerH = $header.outerHeight(true) || $header.outerHeight() || 0;
                    return Math.max(adminH, stuckTop) + headerH + 20;
                }
            }

            return adminH + 24;
        }

        function syncCheckoutStickyColumn() {
            stickyRaf = false;
            if (!$leftCol.length || !$rightCol.length) {
                return;
            }

            $leftCol.removeClass('is-sticky-col').css('top', '');
            $rightCol.removeClass('is-sticky-col').css('top', '');

            if (window.innerWidth < 1200) {
                return;
            }

            var leftH  = $leftCol.outerHeight() || 0;
            var rightH = $rightCol.outerHeight() || 0;

            if (Math.abs(leftH - rightH) < 24) {
                return;
            }

            var $shortCol = (leftH < rightH) ? $leftCol : $rightCol;
            var shortH    = Math.min(leftH, rightH);
            var baseTop   = getStickyTopOffset();
            var topVal    = baseTop;

            if (shortH + baseTop + 24 > window.innerHeight) {
                topVal = window.innerHeight - shortH - 24;
            }

            $shortCol.addClass('is-sticky-col').css('top', Math.round(topVal) + 'px');
        }

        function scheduleStickyColumnSync() {
            if (stickyRaf) {
                return;
            }
            stickyRaf = true;
            window.requestAnimationFrame(syncCheckoutStickyColumn);
        }

        function syncStickyTotal() {
            var $orderTotalTd = $('.woocommerce-checkout-review-order-table tr.order-total td').first();
            if ($orderTotalTd.length) {
                $stickyTotal.html($orderTotalTd.html());
            }
        }

        function updateStickyBarVisibility() {
            rafPending = false;
            var $placeOrder = $('#place_order');
            if (!$placeOrder.length) {
                $bar.removeClass('is-visible').attr('aria-hidden', 'true');
                return;
            }

            var rect = $placeOrder[0].getBoundingClientRect();
            var inView = (rect.width > 0 || rect.height > 0) && rect.top < (window.innerHeight - 12) && rect.bottom > 40;

            if (inView) {
                $bar.removeClass('is-visible').attr('aria-hidden', 'true');
            } else {
                $bar.addClass('is-visible').attr('aria-hidden', 'false');
            }
        }

        function scheduleVisibilityCheck() {
            if (rafPending) {
                return;
            }
            rafPending = true;
            window.requestAnimationFrame(updateStickyBarVisibility);
        }

        function setStickySubmitting(submitting) {
            $stickyBtn.prop('disabled', !!submitting).toggleClass('is-loading', !!submitting);
        }

        syncStickyTotal();
        updateStickyBarVisibility();
        syncCheckoutStickyColumn();

        $(window).on('load.lxCheckoutSticky resize.lxCheckoutSticky', function() {
            scheduleVisibilityCheck();
            scheduleStickyColumnSync();
        });
        $(window).on('scroll.lxCheckoutSticky', scheduleVisibilityCheck);

        if (window.ResizeObserver && $leftCol.length && $rightCol.length) {
            var colObserver = new window.ResizeObserver(function() {
                scheduleStickyColumnSync();
                scheduleVisibilityCheck();
            });
            colObserver.observe($leftCol[0]);
            colObserver.observe($rightCol[0]);
        }

        function forceUnblockCheckout() {
            var $form = $('form.checkout');
            if ($form.length) {
                $form.removeClass('processing');
                if ($.fn.unblock) {
                    $form.unblock({ fadeOut: 0 });
                }
                $form.find('> .blockUI').stop(true, true).remove();
                $form.removeData('blockUI.isBlocked');
            }
            var $parts = $('#order_review, .woocommerce-checkout-payment, .woocommerce-checkout-review-order-table');
            if ($parts.length && $.fn.unblock) {
                $parts.unblock({ fadeOut: 0 });
            }
            setStickySubmitting(false);
        }

        $(document.body).on('updated_checkout payment_method_selected', function() {
            syncStickyTotal();
            setStickySubmitting(false);
            setTimeout(function() {
                syncCheckoutStickyColumn();
                updateStickyBarVisibility();
            }, 40);
        });

        // WooCommerce calls triggerHandler('checkout_place_order'), which does NOT bubble to document.body.
        $('form.checkout').on('checkout_place_order', function() {
            setStickySubmitting(true);
        });

        $(document.body).on('checkout_error', function() {
            forceUnblockCheckout();
            setTimeout(updateStickyBarVisibility, 60);
        });

        // Failsafe: guarantee checkout unblocks whenever wc-ajax=checkout completes without a redirect success.
        $(document).ajaxComplete(function(event, xhr, settings) {
            if (!settings || !settings.url || settings.url.indexOf('wc-ajax=checkout') === -1) {
                return;
            }
            var json = xhr && xhr.responseJSON;
            if (!json && xhr && typeof xhr.responseText === 'string') {
                try {
                    var m = xhr.responseText.match(/\{"result[\s\S]*\}/);
                    json = JSON.parse(m ? m[0] : xhr.responseText);
                } catch (e) {
                    json = null;
                }
            }
            if (json && json.result === 'success') {
                return;
            }
            setTimeout(function() {
                forceUnblockCheckout();
                updateStickyBarVisibility();
            }, 20);
        });

        $stickyBtn.on('click', function(e) {
            e.preventDefault();
            var $form = $('form.checkout');
            if ($stickyBtn.prop('disabled') || $form.is('.processing')) {
                return;
            }
            var $placeOrder = $('#place_order');
            if ($placeOrder.length) {
                $placeOrder.trigger('click');
            } else if ($form.length) {
                $form.trigger('submit');
            }
        });
    });
    </script>
    <?php
}
add_action('wp_footer', 'lx_checkout_sticky_bar_script', 96);

/**
 * Add product images to WooCommerce Checkout order review
 */
function lx_checkout_product_image($name, $cart_item, $cart_item_key) {
    if (!is_checkout()) {
        return $name;
    }
    
    $_product = apply_filters('woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key);
    $thumbnail = $_product->get_image([60, 60]); // Get small thumbnail
    $clean_name = $_product->get_name();
    
    $quantity = $cart_item['quantity'];
    
    $qty_html = sprintf(
        '<div class="lx_checkout_qty_edit" data-item-key="%s">
            <button type="button" class="qty_btn minus">-</button>
            <input type="number" class="qty_input" value="%d" min="1" step="1" />
            <button type="button" class="qty_btn plus">+</button>
        </div>',
        esc_attr($cart_item_key),
        intval($quantity)
    );
    
    $image_html = '<div class="lx_checkout_product_image">' . $thumbnail . '</div>';
    $subtotal_html = apply_filters('woocommerce_cart_item_subtotal', WC()->cart->get_product_subtotal($_product, $cart_item['quantity']), $cart_item, $cart_item_key);
    
    return '<div class="lx_checkout_product_item">' . 
                $image_html . 
                '<div class="lx_checkout_product_info">' . 
                    '<div class="lx_checkout_product_name">' . $clean_name . '</div>' . 
                    '<div class="lx_checkout_product_subtotal">' . $subtotal_html . '</div>' . 
                    $qty_html . 
                '</div>' . 
           '</div>';
}
add_filter('woocommerce_cart_item_name', 'lx_checkout_product_image', 10, 3);

/**
 * AJAX update cart item quantity in checkout
 */
add_action('wp_ajax_lx_update_cart_quantity', 'lx_update_cart_quantity');
add_action('wp_ajax_nopriv_lx_update_cart_quantity', 'lx_update_cart_quantity');
function lx_update_cart_quantity() {
    $item_key = isset($_POST['item_key']) ? sanitize_text_field($_POST['item_key']) : '';
    $quantity = isset($_POST['quantity']) ? intval($_POST['quantity']) : 1;
    
    if (empty($item_key)) {
        wp_send_json_error(array('message' => __('Mã sản phẩm không hợp lệ.', 'lx-landing')));
    }
    
    if ($quantity <= 0) {
        WC()->cart->remove_cart_item($item_key);
    } else {
        WC()->cart->set_quantity($item_key, $quantity);
    }
    
    WC()->cart->calculate_totals();
    wp_send_json_success();
}

/**
 * Customize WooCommerce Checkout Fields
 */
function lx_custom_checkout_fields($fields) {
    $has_acf = function_exists('get_field');

    $show_first_name = $has_acf ? (get_field('lx_woo_checkout_show_first_name', 'option') !== null ? (bool) get_field('lx_woo_checkout_show_first_name', 'option') : true) : true;
    $required_first_name = $has_acf ? (get_field('lx_woo_checkout_required_first_name', 'option') !== null ? (bool) get_field('lx_woo_checkout_required_first_name', 'option') : true) : true;

    $show_phone = $has_acf ? (get_field('lx_woo_checkout_show_phone', 'option') !== null ? (bool) get_field('lx_woo_checkout_show_phone', 'option') : false) : false;
    $required_phone = $has_acf ? (get_field('lx_woo_checkout_required_phone', 'option') !== null ? (bool) get_field('lx_woo_checkout_required_phone', 'option') : true) : true;

    $show_email = $has_acf ? (get_field('lx_woo_checkout_show_email', 'option') !== null ? (bool) get_field('lx_woo_checkout_show_email', 'option') : true) : true;
    $required_email = $has_acf ? (get_field('lx_woo_checkout_required_email', 'option') !== null ? (bool) get_field('lx_woo_checkout_required_email', 'option') : true) : true;

    $show_state = $has_acf ? (get_field('lx_woo_checkout_show_state', 'option') !== null ? (bool) get_field('lx_woo_checkout_show_state', 'option') : false) : false;
    $required_state = $has_acf ? (get_field('lx_woo_checkout_required_state', 'option') !== null ? (bool) get_field('lx_woo_checkout_required_state', 'option') : true) : true;

    $show_city = $has_acf ? (get_field('lx_woo_checkout_show_city', 'option') !== null ? (bool) get_field('lx_woo_checkout_show_city', 'option') : false) : false;
    $required_city = $has_acf ? (get_field('lx_woo_checkout_required_city', 'option') !== null ? (bool) get_field('lx_woo_checkout_required_city', 'option') : true) : true;

    $show_address_1 = $has_acf ? (get_field('lx_woo_checkout_show_address_1', 'option') !== null ? (bool) get_field('lx_woo_checkout_show_address_1', 'option') : true) : true;
    $required_address_1 = $has_acf ? (get_field('lx_woo_checkout_required_address_1', 'option') !== null ? (bool) get_field('lx_woo_checkout_required_address_1', 'option') : true) : true;

    $show_order_notes = $has_acf ? (get_field('lx_woo_checkout_show_order_notes', 'option') !== null ? (bool) get_field('lx_woo_checkout_show_order_notes', 'option') : false) : false;

    // 1. Họ và tên
    if ($show_first_name) {
        $fields['billing']['billing_first_name']['label'] = esc_html__('Họ và tên', 'lx-landing');
        $fields['billing']['billing_first_name']['placeholder'] = esc_html__('Nhập họ và tên', 'lx-landing');
        $fields['billing']['billing_first_name']['class'] = array('form-row-wide');
        $fields['billing']['billing_first_name']['priority'] = 10;
        $fields['billing']['billing_first_name']['required'] = $required_first_name;
    } else {
        unset($fields['billing']['billing_first_name']);
    }
    unset($fields['billing']['billing_last_name']);
    
    // 2. Số điện thoại
    if ($show_phone) {
        $fields['billing']['billing_phone']['label'] = esc_html__('Số điện thoại', 'lx-landing');
        $fields['billing']['billing_phone']['placeholder'] = esc_html__('Nhập số điện thoại', 'lx-landing');
        $fields['billing']['billing_phone']['class'] = array('form-row-wide');
        $fields['billing']['billing_phone']['priority'] = 20;
        $fields['billing']['billing_phone']['required'] = $required_phone;
    } else {
        unset($fields['billing']['billing_phone']);
    }
    
    // 3. Email
    if ($show_email) {
        $fields['billing']['billing_email']['label'] = esc_html__('Địa chỉ email', 'lx-landing');
        $fields['billing']['billing_email']['placeholder'] = esc_html__('Nhập địa chỉ email', 'lx-landing');
        $fields['billing']['billing_email']['class'] = array('form-row-wide');
        $fields['billing']['billing_email']['priority'] = 30;
        $fields['billing']['billing_email']['required'] = $required_email;
    } else {
        unset($fields['billing']['billing_email']);
    }
    
    // Đọc dữ liệu từ file JSON
    $province_file = LX_KIT_PRO_PATH . 'inc-woo/json/province.json';
    $ward_file = LX_KIT_PRO_PATH . 'inc-woo/json/ward.json';
    
    $province_options = array('' => esc_html__('Chọn Tỉnh, thành phố...', 'lx-landing'));
    $ward_options = array('' => esc_html__('Chọn Xã, phường...', 'lx-landing'));
    
    if (file_exists($province_file)) {
        $provinces = json_decode(file_get_contents($province_file), true);
        if (is_array($provinces)) {
            foreach ($provinces as $p) {
                $province_options[$p['name']] = $p['name'];
            }
        }
    }
 
    // 4. Tỉnh/Thành phố
    if ($show_state && isset($fields['billing']['billing_state'])) {
        $fields['billing']['billing_state']['type'] = 'select';
        $fields['billing']['billing_state']['options'] = $province_options;
        $fields['billing']['billing_state']['label'] = esc_html__('Tỉnh, thành phố', 'lx-landing');
        $fields['billing']['billing_state']['priority'] = 40;
        $fields['billing']['billing_state']['class'] = array('form-row-wide');
        $fields['billing']['billing_state']['required'] = $required_state;
    } else {
        unset($fields['billing']['billing_state']);
    }
    
    // 5. Xã, phường
    if ($show_city && isset($fields['billing']['billing_city'])) {
        $fields['billing']['billing_city']['type'] = 'select';
        $fields['billing']['billing_city']['options'] = $ward_options;
        $fields['billing']['billing_city']['label'] = esc_html__('Xã, phường', 'lx-landing');
        $fields['billing']['billing_city']['priority'] = 50;
        $fields['billing']['billing_city']['class'] = array('form-row-wide');
        $fields['billing']['billing_city']['required'] = $required_city;
    } else {
        unset($fields['billing']['billing_city']);
    }
    
    // Bỏ Căn hộ, dãy phòng (billing_address_2)
    if (isset($fields['billing']['billing_address_2'])) {
        unset($fields['billing']['billing_address_2']);
    }
    
    // 6. Địa chỉ cụ thể
    if ($show_address_1) {
        $fields['billing']['billing_address_1']['label'] = esc_html__('Địa chỉ', 'lx-landing');
        $fields['billing']['billing_address_1']['placeholder'] = esc_html__('Nhập địa chỉ cụ thể. Số nhà, tên đường...', 'lx-landing');
        $fields['billing']['billing_address_1']['class'] = array('form-row-wide');
        $fields['billing']['billing_address_1']['priority'] = 70;
        $fields['billing']['billing_address_1']['required'] = $required_address_1;
    } else {
        unset($fields['billing']['billing_address_1']);
    }
    
    // Remove unnecessary fields
    unset($fields['billing']['billing_company']);
    unset($fields['billing']['billing_postcode']);
    unset($fields['billing']['billing_country']);

    if (!$show_order_notes && isset($fields['order']['order_comments'])) {
        unset($fields['order']['order_comments']);
    }

    // Add Invoice fields if enabled in settings
    if (function_exists('get_field') && get_field('lx_woo_enable_invoice', 'option')) {
        $is_required = isset($_POST['billing_lx_invoice_enable']) && $_POST['billing_lx_invoice_enable'] == '1';

        $fields['billing']['billing_lx_invoice_enable'] = array(
            'type'        => 'checkbox',
            'label'       => __('Tôi muốn xuất hóa đơn', 'lx-landing'),
            'required'    => false,
            'class'       => array('form-row-wide', 'lx-invoice-checkbox'),
            'priority'    => 200,
        );
        $fields['billing']['billing_lx_company_name'] = array(
            'type'        => 'text',
            'label'       => __('Tên công ty', 'lx-landing'),
            'placeholder' => __('Nhập tên công ty', 'lx-landing'),
            'required'    => $is_required,
            'class'       => array('form-row-wide', 'lx-invoice-field'),
            'priority'    => 201,
        );
        $fields['billing']['billing_lx_tax_code'] = array(
            'type'        => 'text',
            'label'       => __('Mã số thuế', 'lx-landing'),
            'placeholder' => __('Nhập mã số thuế', 'lx-landing'),
            'required'    => $is_required,
            'class'       => array('form-row-wide', 'lx-invoice-field'),
            'priority'    => 202,
        );
        $fields['billing']['billing_lx_company_address'] = array(
            'type'        => 'text',
            'label'       => __('Địa chỉ xuất hóa đơn', 'lx-landing'),
            'placeholder' => __('Nhập địa chỉ xuất hóa đơn', 'lx-landing'),
            'required'    => $is_required,
            'class'       => array('form-row-wide', 'lx-invoice-field'),
            'priority'    => 203,
        );
        $fields['billing']['billing_lx_company_email'] = array(
            'type'        => 'email',
            'label'       => __('Email nhận hóa đơn', 'lx-landing'),
            'placeholder' => __('Nhập email nhận hóa đơn', 'lx-landing'),
            'required'    => $is_required,
            'class'       => array('form-row-wide', 'lx-invoice-field'),
            'priority'    => 204,
        );
        $fields['billing']['billing_lx_company_phone'] = array(
            'type'        => 'tel',
            'label'       => __('Số điện thoại', 'lx-landing'),
            'placeholder' => __('Nhập số điện thoại', 'lx-landing'),
            'required'    => $is_required,
            'class'       => array('form-row-wide', 'lx-invoice-field'),
            'priority'    => 205,
        );
    }

    // Add custom checkout fields if configured
    if (function_exists('get_field')) {
        $custom_checkout_fields = get_field('lx_woo_custom_checkout_fields', 'option');
        if (is_array($custom_checkout_fields)) {
            $priority = 80;
            foreach ($custom_checkout_fields as $cf) {
                if (empty($cf['name'])) {
                    continue;
                }
                $clean_name = sanitize_title($cf['name']);
                $field_key = (strpos($clean_name, 'billing_') === 0) ? $clean_name : 'billing_lx_cf_' . $clean_name;

                $field_data = array(
                    'type'        => !empty($cf['type']) ? $cf['type'] : 'text',
                    'label'       => !empty($cf['label']) ? esc_html($cf['label']) : '',
                    'placeholder' => !empty($cf['placeholder']) ? esc_html($cf['placeholder']) : '',
                    'required'    => !empty($cf['required']),
                    'class'       => array('form-row-wide'),
                    'priority'    => $priority++,
                );

                if ($cf['type'] === 'select' && !empty($cf['options'])) {
                    $options_lines = explode("\n", str_replace("\r", "", $cf['options']));
                    $choices = array('' => __('Chọn', 'lx-landing') . ' ' . $cf['label'] . '...');
                    foreach ($options_lines as $line) {
                        $line = trim($line);
                        if (!empty($line)) {
                            $choices[$line] = $line;
                        }
                    }
                    $field_data['options'] = $choices;
                }

                $fields['billing'][$field_key] = $field_data;
            }
        }
    }
 
    return $fields;
}
if (!get_option('options_lx_woo_vn_address_2level_enable', 1)) {
    add_filter('woocommerce_checkout_fields', 'lx_custom_checkout_fields', 9999);
}

/**
 * Default Checkout country to VN since billing_country is hidden.
 */
function lx_default_checkout_billing_country($country) {
    return 'VN';
}
add_filter('default_checkout_billing_country', 'lx_default_checkout_billing_country', 99);

/**
 * Hide WooCommerce Order Notes block unless explicitly enabled in LX Woo Settings.
 */
function lx_filter_enable_order_notes_field($enabled) {
    if (!function_exists('get_field')) {
        return false;
    }
    $val = get_field('lx_woo_checkout_show_order_notes', 'option');
    return ($val !== null) ? (bool) $val : false;
}
add_filter('woocommerce_enable_order_notes_field', 'lx_filter_enable_order_notes_field', 99);

/**
 * Guest/customer browser autofill is always enabled by default on Checkout.
 *
 * @return bool
 */
function lx_woo_is_guest_autofill_enabled() {
    return true;
}

/**
 * AJAX Load Wards based on Province in Checkout
 */
function lx_checkout_location_script() {
    if (!is_checkout()) return;
    if (function_exists('lx_kit_is_3level_address_active') && lx_kit_is_3level_address_active()) return;

    // Output custom styles for Invoice Fields inline to ensure compatibility
    if (function_exists('get_field') && get_field('lx_woo_enable_invoice', 'option')) {
        ?>
        <style>
        #billing_lx_invoice_enable_field {
            margin-top: 15px !important;
            margin-bottom: 20px !important;
            background: none !important;
            padding: 0 !important;
            border: none !important;
            display: block !important;
        }
        #billing_lx_invoice_enable_field label.checkbox {
            display: flex !important;
            align-items: center !important;
            gap: 12px !important;
            cursor: pointer !important;
            font-weight: 700 !important;
            font-size: 15px !important;
            color: #334155 !important;
            text-transform: none !important;
            letter-spacing: normal !important;
            margin: 0 !important;
            padding: 0 !important;
            width: 100% !important;
        }
        #billing_lx_invoice_enable_field label.checkbox input[type="checkbox"] {
            margin: 0 !important;
            width: auto !important;
            height: auto !important;
            transform: scale(1.3) !important;
            accent-color: var(--primary, #0d6efd) !important;
            cursor: pointer !important;
            float: none !important;
            position: static !important;
            flex-shrink: 0 !important;
        }
        form.checkout #billing_lx_company_name_field,
        form.checkout #billing_lx_tax_code_field,
        form.checkout #billing_lx_company_address_field,
        form.checkout #billing_lx_company_email_field,
        form.checkout #billing_lx_company_phone_field {
            display: none !important;
        }
        form.checkout.lx-show-invoice-fields #billing_lx_company_name_field,
        form.checkout.lx-show-invoice-fields #billing_lx_tax_code_field,
        form.checkout.lx-show-invoice-fields #billing_lx_company_address_field,
        form.checkout.lx-show-invoice-fields #billing_lx_company_email_field,
        form.checkout.lx-show-invoice-fields #billing_lx_company_phone_field {
            display: block !important;
        }
        form.checkout #billing_lx_company_name_field label::after,
        form.checkout #billing_lx_tax_code_field label::after,
        form.checkout #billing_lx_company_address_field label::after,
        form.checkout #billing_lx_company_email_field label::after,
        form.checkout #billing_lx_company_phone_field label::after {
            content: " *";
            color: #e74c3c !important;
            font-weight: bold !important;
        }
        #billing_lx_invoice_enable_field .optional,
        #billing_lx_company_name_field .optional,
        #billing_lx_tax_code_field .optional,
        #billing_lx_company_address_field .optional,
        #billing_lx_company_email_field .optional,
        #billing_lx_company_phone_field .optional {
            display: none !important;
        }
        </style>
        <?php
    }
 
    $province_file = LX_KIT_PRO_PATH . 'inc-woo/json/province.json';
    $province_map = array();
    if (file_exists($province_file)) {
        $provinces = json_decode(file_get_contents($province_file), true);
        if (is_array($provinces)) {
            foreach ($provinces as $p) {
                $province_map[$p['name']] = $p['code'];
            }
        }
    }
    
    $ward_json_url = LX_KIT_PRO_URL . 'inc-woo/json/ward.json';
    
    // Lấy giá trị đã lưu của khách hàng (Ưu tiên user meta để đảm bảo chính xác nhất 100%)
    $current_user_id = get_current_user_id();
    $saved_province = '';
    $saved_ward = '';
    
    if ($current_user_id) {
        $saved_province = get_user_meta($current_user_id, 'billing_state', true);
        $saved_ward = get_user_meta($current_user_id, 'billing_city', true);
    }
    // Fallback nếu khách chưa đăng nhập nhưng có session
    if (empty($saved_province)) {
        $saved_province = WC()->checkout()->get_value('billing_state');
    }
    if (empty($saved_ward)) {
        $saved_ward = WC()->checkout()->get_value('billing_city');
    }
    $guest_autofill_enabled = lx_woo_is_guest_autofill_enabled();
    ?>
    <script>
    jQuery(document).ready(function($) {
        var provinceMap = <?php echo json_encode($province_map); ?>;
        var wardJsonUrl = '<?php echo esc_url($ward_json_url); ?>';
        var savedProvince = <?php echo json_encode($saved_province); ?>;
        var savedWard = <?php echo json_encode($saved_ward); ?>;
        var guestAutofillEnabled = <?php echo $guest_autofill_enabled ? 'true' : 'false'; ?>;
        var LS_CUSTOMER_KEY = 'lx_qc_customer_data';
        var allWards = null;

        function readStoredCustomer() {
            if (!guestAutofillEnabled) return {};
            try {
                var parsed = JSON.parse(localStorage.getItem(LS_CUSTOMER_KEY) || '{}');
                return (parsed && typeof parsed === 'object') ? parsed : {};
            } catch (e) {
                return {};
            }
        }

        function saveStoredCustomerFromCheckout() {
            if (!guestAutofillEnabled) return;
            var data = readStoredCustomer();
            var $name    = $('#billing_first_name');
            var $phone   = $('#billing_phone');
            var $email   = $('#billing_email');
            var $state   = $('#billing_state');
            var $city    = $('#billing_city');
            var $address = $('#billing_address_1');

            if ($name.length)    data.name    = $.trim($name.val() || '');
            if ($phone.length)   data.phone   = $.trim($phone.val() || '');
            if ($email.length)   data.email   = $.trim($email.val() || '');
            if ($state.length)   data.state   = $.trim($state.val() || '');
            if ($city.length)    data.city    = $.trim($city.val() || '');
            if ($address.length) data.address = $.trim($address.val() || '');

            try {
                localStorage.setItem(LS_CUSTOMER_KEY, JSON.stringify(data));
            } catch (e) {}
        }

        if (guestAutofillEnabled) {
            var storedCustomer = readStoredCustomer();
            if (!savedProvince && storedCustomer.state) {
                savedProvince = storedCustomer.state;
            }
            if (!savedWard && storedCustomer.city) {
                savedWard = storedCustomer.city;
            }

            // Điền tự động các trường văn bản nếu hiện tại đang trống (không ghi đè dữ liệu sẵn có)
            if ($('#billing_first_name').length && !$.trim($('#billing_first_name').val()) && storedCustomer.name) {
                $('#billing_first_name').val(storedCustomer.name);
            }
            if ($('#billing_phone').length && !$.trim($('#billing_phone').val()) && storedCustomer.phone) {
                $('#billing_phone').val(storedCustomer.phone);
            }
            if ($('#billing_email').length && !$.trim($('#billing_email').val()) && storedCustomer.email) {
                $('#billing_email').val(storedCustomer.email);
            }
            if ($('#billing_address_1').length && !$.trim($('#billing_address_1').val()) && storedCustomer.address) {
                $('#billing_address_1').val(storedCustomer.address);
            }

            var lxAutofillSaveTimer = null;
            $(document.body).on(
                'input change',
                'form.checkout #billing_first_name, form.checkout #billing_phone, form.checkout #billing_email, form.checkout #billing_state, form.checkout #billing_city, form.checkout #billing_address_1',
                function(e, source) {
                    if (source === 'lx_auto') return;
                    clearTimeout(lxAutofillSaveTimer);
                    lxAutofillSaveTimer = setTimeout(saveStoredCustomerFromCheckout, 200);
                }
            );

            $(document.body).on('checkout_place_order', 'form.checkout', function() {
                saveStoredCustomerFromCheckout();
            });
        }
        
        // Cần init select2 nếu theme/plugin khác chưa làm
        function initSelect2() {
            var opts = { width: '100%' };
            var $state = $('#billing_state');
            var $city = $('#billing_city');
            if (!$state.length && !$city.length) {
                return;
            }
            
            if ($.fn.selectWoo) {
                if ($state.length && !$state.hasClass('select2-hidden-accessible')) $state.selectWoo(opts);
                if ($city.length && !$city.hasClass('select2-hidden-accessible')) $city.selectWoo(opts);
            } else if ($.fn.select2) {
                if ($state.length && !$state.hasClass('select2-hidden-accessible')) $state.select2(opts);
                if ($city.length && !$city.hasClass('select2-hidden-accessible')) $city.select2(opts);
            }
        }
        
        initSelect2();
 
        // Hàm đổ danh sách Xã/phường
        function populateWards(provinceVal, provinceText) {
            var $ward = $('#billing_city');
            // Cố gắng giữ lại giá trị đã nhập ở DOM (nếu có) phòng trường hợp user vừa nhập
            var currentWard = savedWard || $ward.val() || $ward.attr('data-saved-value') || '';
            
            $ward.empty().append('<option value="">Chọn Xã, phường...</option>');
            
            // Tìm mã code của Tỉnh (Thử theo Value trước, sau đó theo Text, case-insensitive)
            var provinceCode = provinceMap[provinceVal];
            
            if (!provinceCode && provinceText) {
                $.each(provinceMap, function(name, code) {
                    if (name.toLowerCase() === provinceText.toLowerCase()) {
                        provinceCode = code;
                    }
                });
            }
            if (!provinceCode && provinceVal) {
                $.each(provinceMap, function(name, code) {
                    if (name.toLowerCase() === provinceVal.toLowerCase()) {
                        provinceCode = code;
                    }
                });
            }

            if (!provinceCode) {
                $ward.val('').trigger('change', ['lx_auto']);
                return;
            }
            
            function renderOptions() {
                var options = '';
                var found = false;
                $.each(allWards, function(key, w) {
                    if (w.parent_code == provinceCode) {
                        options += '<option value="' + w.name + '">' + w.name + '</option>';
                        if (currentWard && currentWard.toLowerCase() === w.name.toLowerCase()) {
                            found = true;
                        }
                    }
                });
                $ward.append(options);
                
                // Đợi 1 chút để DOM và Select2 kịp vẽ ra các thẻ option
                setTimeout(function() {
                    // Chỉ set lại giá trị nếu Xã/Phường đó thực sự tồn tại trong Tỉnh mới
                    if (currentWard && found) {
                        $ward.val(currentWard).trigger('change', ['lx_auto']);
                    } else {
                        $ward.val('').trigger('change', ['lx_auto']);
                    }
                }, 100);
            }
            
            if (allWards === null) {
                $ward.prop('disabled', true);
                $.getJSON(wardJsonUrl, function(data) {
                    allWards = data;
                    renderOptions();
                    $ward.prop('disabled', false);
                });
            } else {
                renderOptions();
            }
        }
        
        // Bắt sự kiện bằng event delegation để không bị mất khi Woo AJAX load lại form
        $(document.body).on('change', '#billing_state', function(e, source) {
            // Nếu không phải do JS tự động trigger (source !== 'lx_auto'), thì đó là do người dùng tự click đổi
            if (source !== 'lx_auto') {
                savedWard = '';
                $('#billing_city').removeAttr('data-saved-value');
            }
            var val = $(this).val() || '';
            var text = $(this).find('option:selected').text() || '';
            populateWards(val, text.trim());
        });
        
        // Lưu tạm giá trị ward mỗi khi nó thay đổi
        $(document.body).on('change', '#billing_city', function(e, source) {
            if ($(this).val()) {
                $(this).attr('data-saved-value', $(this).val());
                if (source !== 'lx_auto') {
                    savedWard = $(this).val();
                }
            }
        });
 
        // Ép buộc trigger điền Tỉnh ngay lập tức để Xã tự động chạy theo
        function forceAutofill() {
            var $province = $('#billing_state');
            if (!$province.length) {
                return;
            }
            var valToSet = $province.val() || savedProvince || $province.attr('data-saved-value');
            if (valToSet) {
                var foundVal = '';
                $province.find('option').each(function() {
                    if ($(this).val().toLowerCase() === valToSet.toLowerCase() || $(this).text().toLowerCase() === valToSet.toLowerCase()) {
                        foundVal = $(this).val();
                        return false;
                    }
                });
                
                if (foundVal !== '') {
                    $province.val(foundVal).trigger('change', ['lx_auto']);
                } else {
                    $province.append(new Option(valToSet, valToSet, true, true)).trigger('change', ['lx_auto']);
                }
            }
        }
        
        // Chạy lúc WooCommerce load xong checkout (hoặc reload qua AJAX)
        $(document.body).on('updated_checkout', function() {
            // Delay để tránh xung đột với các hàm xử lý nội bộ của WooCommerce
            setTimeout(function() {
                initSelect2();
                forceAutofill();
            }, 300);
        });
        
        // Chạy lần đầu nếu update_checkout bị trễ
        setTimeout(function() {
            initSelect2();
            forceAutofill();
        }, 500);

        // Helper to update checkout quantities via AJAX
        function lx_ajax_update_checkout_qty(itemKey, quantity) {
            if ($.fn.block) {
                $('.woocommerce-checkout-payment, .woocommerce-checkout-review-order-table').block({
                    message: null,
                    overlayCSS: {
                        background: '#fff',
                        opacity: 0.6
                    }
                });
            }
            
            $.ajax({
                type: 'POST',
                url: wc_checkout_params.ajax_url,
                data: {
                    action: 'lx_update_cart_quantity',
                    item_key: itemKey,
                    quantity: quantity
                },
                success: function(response) {
                    $(document.body).trigger('update_checkout');
                },
                error: function() {
                    $(document.body).trigger('update_checkout');
                }
            });
        }

        // ── Quantity Editor Buttons Click ────────────────────────────────
        $(document.body).on('click', '.lx_checkout_qty_edit .qty_btn', function(e) {
            e.preventDefault();
            var $btn = $(this);
            var $wrap = $btn.closest('.lx_checkout_qty_edit');
            var $input = $wrap.find('.qty_input');
            var currentQty = parseInt($input.val()) || 1;
            var itemKey = $wrap.attr('data-item-key');
            var isPlus = $btn.hasClass('plus');
            var newQty = isPlus ? currentQty + 1 : currentQty - 1;
            
            if (newQty < 1) {
                var uniqueItems = $('.lx_checkout_qty_edit').length;
                if (uniqueItems > 1) {
                    if (confirm('Bạn muốn xóa sản phẩm này khỏi đơn hàng?')) {
                        newQty = 0;
                    } else {
                        return;
                    }
                } else {
                    alert('Đơn hàng phải có tối thiểu 1 sản phẩm.');
                    return;
                }
            }
            
            $input.val(newQty);
            lx_ajax_update_checkout_qty(itemKey, newQty);
        });

        // ── Quantity Editor Input Change ──────────────────────────────────
        $(document.body).on('change', '.lx_checkout_qty_edit .qty_input', function(e) {
            var $input = $(this);
            var $wrap = $input.closest('.lx_checkout_qty_edit');
            var itemKey = $wrap.attr('data-item-key');
            var rawVal = $input.val();
            var newQty = parseInt(rawVal);
            
            if (isNaN(newQty)) {
                newQty = 1;
                $input.val(1);
            }
            
            if (newQty < 1) {
                var uniqueItems = $('.lx_checkout_qty_edit').length;
                if (uniqueItems > 1) {
                    if (confirm('Bạn muốn xóa sản phẩm này khỏi đơn hàng?')) {
                        newQty = 0;
                    } else {
                        newQty = 1;
                        $input.val(1);
                    }
                } else {
                    alert('Đơn hàng phải có tối thiểu 1 sản phẩm.');
                    newQty = 1;
                    $input.val(1);
                }
            }
            
            lx_ajax_update_checkout_qty(itemKey, newQty);
        });
    });
    </script>
    <?php
}
if (!get_option('options_lx_woo_vn_address_2level_enable', 1)) {
    add_action('wp_footer', 'lx_checkout_location_script', 9999);
} else {
    // Khi bật Địa chỉ cấp 2 VN từ plugin, chỉ nạp handler AJAX +/- số lượng ở Checkout
    add_action('wp_footer', function() {
        if (!function_exists('is_checkout') || !is_checkout() || is_wc_endpoint_url('order-received') || is_wc_endpoint_url('order-pay')) {
            return;
        }
        ?>
        <script>
        jQuery(function($) {
            function lx_ajax_update_checkout_qty(itemKey, quantity) {
                if (typeof wc_checkout_params === 'undefined') {
                    return;
                }
                if ($.fn.block) {
                    $('.woocommerce-checkout-payment, .woocommerce-checkout-review-order-table').block({
                        message: null,
                        overlayCSS: { background: '#fff', opacity: 0.6 }
                    });
                }
                $.ajax({
                    type: 'POST',
                    url: wc_checkout_params.ajax_url,
                    data: { action: 'lx_update_cart_quantity', item_key: itemKey, quantity: quantity },
                    complete: function() { $(document.body).trigger('update_checkout'); }
                });
            }
            $(document.body).on('click', '.lx_checkout_qty_edit .qty_btn', function(e) {
                e.preventDefault();
                var $wrap = $(this).closest('.lx_checkout_qty_edit');
                var $input = $wrap.find('.qty_input');
                var currentQty = parseInt($input.val(), 10) || 1;
                var itemKey = $wrap.attr('data-item-key');
                var newQty = $(this).hasClass('plus') ? currentQty + 1 : currentQty - 1;
                if (newQty < 1) {
                    if ($('.lx_checkout_qty_edit').length > 1) {
                        if (!confirm('Bạn muốn xóa sản phẩm này khỏi đơn hàng?')) return;
                        newQty = 0;
                    } else {
                        alert('Đơn hàng phải có tối thiểu 1 sản phẩm.');
                        return;
                    }
                }
                $input.val(newQty);
                lx_ajax_update_checkout_qty(itemKey, newQty);
            });
            $(document.body).on('change', '.lx_checkout_qty_edit .qty_input', function() {
                var $input = $(this);
                var itemKey = $input.closest('.lx_checkout_qty_edit').attr('data-item-key');
                var newQty = parseInt($input.val(), 10);
                if (isNaN(newQty) || newQty < 1) {
                    newQty = 1;
                    $input.val(1);
                }
                lx_ajax_update_checkout_qty(itemKey, newQty);
            });
        });
        </script>
        <?php
    }, 9999);
}

/**
 * Đè danh sách tỉnh thành mặc định của WooCommerce bằng file JSON
 * Giúp vượt qua bước xác thực (validation) Tỉnh/Thành phố khi đặt hàng
 */
function lx_override_woocommerce_states($states) {
    if (function_exists('lx_kit_is_3level_address_active') && lx_kit_is_3level_address_active()) {
        return $states;
    }
    $province_file = LX_KIT_PRO_PATH . 'inc-woo/json/province.json';
    $custom_states = array();
    
    if (file_exists($province_file)) {
        $provinces = json_decode(file_get_contents($province_file), true);
        if (is_array($provinces)) {
            foreach ($provinces as $p) {
                // Key và Value đều là tên tỉnh để khớp với tuỳ chọn đã tạo
                $custom_states[$p['name']] = $p['name'];
            }
        }
    }
    
    if (!empty($custom_states)) {
        // Cập nhật cho VN và cả US (phòng trường hợp web đang cấu hình mặc định là US)
        $states['VN'] = $custom_states;
        $states['US'] = $custom_states;
    }
    
    return $states;
}
if (!get_option('options_lx_woo_vn_address_2level_enable', 1)) {
    add_filter('woocommerce_states', 'lx_override_woocommerce_states');
}

/**
 * Chuyển hiển thị địa chỉ thành hàng ngang cách nhau bằng dấu phẩy
 */
function lx_format_address_horizontal($address) {
    // Thay thế các thẻ xuống dòng bằng dấu phẩy và khoảng trắng
    $address = str_replace(array('<br/>', '<br>', '<br />', "\n"), ', ', $address);
    // Loại bỏ dấu phẩy thừa nếu có nhiều thẻ br liên tiếp
    $address = preg_replace('/(,\s*)+/', ', ', $address);
    return '<p class="woocommerce-customer-details--address">' . trim($address, ', ') . '</p>';
}
add_filter('woocommerce_order_get_formatted_billing_address', 'lx_format_address_horizontal', 10, 1);
add_filter('woocommerce_order_get_formatted_shipping_address', 'lx_format_address_horizontal', 10, 1);



/**
 * Save Invoice fields to Order Meta
 */
function lx_save_invoice_fields($order_id, $data) {
    $order = wc_get_order($order_id);
    if (!$order) {
        return;
    }

    $invoice_enable = isset($_POST['billing_lx_invoice_enable']) ? '1' : '0';
    $order->update_meta_data('_lx_billing_invoice_enable', $invoice_enable);
    
    if ($invoice_enable === '1') {
        if (isset($_POST['billing_lx_company_name'])) {
            $order->update_meta_data('_lx_billing_company_name', sanitize_text_field($_POST['billing_lx_company_name']));
        }
        if (isset($_POST['billing_lx_tax_code'])) {
            $order->update_meta_data('_lx_billing_tax_code', sanitize_text_field($_POST['billing_lx_tax_code']));
        }
        if (isset($_POST['billing_lx_company_address'])) {
            $order->update_meta_data('_lx_billing_company_address', sanitize_text_field($_POST['billing_lx_company_address']));
        }
        if (isset($_POST['billing_lx_company_email'])) {
            $order->update_meta_data('_lx_billing_company_email', sanitize_email($_POST['billing_lx_company_email']));
        }
        if (isset($_POST['billing_lx_company_phone'])) {
            $order->update_meta_data('_lx_billing_company_phone', sanitize_text_field($_POST['billing_lx_company_phone']));
        }
    }
    $order->save();
}
add_action('woocommerce_checkout_update_order_meta', 'lx_save_invoice_fields', 10, 2);

/**
 * Save Custom Checkout fields to Order Meta
 */
function lx_save_custom_checkout_fields($order_id, $data) {
    $order = wc_get_order($order_id);
    if (!$order) {
        return;
    }

    if (function_exists('get_field')) {
        $custom_checkout_fields = get_field('lx_woo_custom_checkout_fields', 'option');
        if (is_array($custom_checkout_fields)) {
            foreach ($custom_checkout_fields as $cf) {
                if (empty($cf['name'])) {
                    continue;
                }
                $clean_name = sanitize_title($cf['name']);
                $field_key = (strpos($clean_name, 'billing_') === 0) ? $clean_name : 'billing_lx_cf_' . $clean_name;

                if (isset($_POST[$field_key])) {
                    $value = sanitize_text_field($_POST[$field_key]);
                    $order->update_meta_data('_' . $field_key, $value);
                } elseif ($cf['type'] === 'checkbox') {
                    $order->update_meta_data('_' . $field_key, '0');
                }
            }
        }
    }
    $order->save();
}
add_action('woocommerce_checkout_update_order_meta', 'lx_save_custom_checkout_fields', 10, 2);

/**
 * Display Custom Checkout fields in WooCommerce Admin Order page
 */
function lx_display_custom_checkout_fields_admin($order) {
    if (function_exists('get_field')) {
        $custom_checkout_fields = get_field('lx_woo_custom_checkout_fields', 'option');
        if (is_array($custom_checkout_fields) && !empty($custom_checkout_fields)) {
            $has_value = false;
            foreach ($custom_checkout_fields as $cf) {
                $clean_name = sanitize_title($cf['name']);
                $field_key = (strpos($clean_name, 'billing_') === 0) ? $clean_name : 'billing_lx_cf_' . $clean_name;
                $value = $order->get_meta('_' . $field_key);
                if ($value !== '') {
                    $has_value = true;
                    break;
                }
            }

            if ($has_value) {
                echo '<div class="clear" style="clear:both;"></div>';
                echo '<div style="margin-top: 20px; border-top: 1px solid #eee; padding-top: 20px;">';
                echo '<h3><strong style="color: #0d6efd;">' . __('Thông tin bổ sung', 'lx-landing') . '</strong></h3>';
                echo '<p>';
                foreach ($custom_checkout_fields as $cf) {
                    $clean_name = sanitize_title($cf['name']);
                    $field_key = (strpos($clean_name, 'billing_') === 0) ? $clean_name : 'billing_lx_cf_' . $clean_name;
                    $value = $order->get_meta('_' . $field_key);
                    if ($value !== '') {
                        $display_value = $value;
                        if ($cf['type'] === 'checkbox') {
                            $display_value = ($value === '1') ? __('Có', 'lx-landing') : __('Không', 'lx-landing');
                        }
                        echo '<strong>' . esc_html($cf['label']) . ':</strong> ' . esc_html($display_value) . '<br>';
                    }
                }
                echo '</p>';
                echo '</div>';
            }
        }
    }
}
add_action('woocommerce_admin_order_data_after_billing_address', 'lx_display_custom_checkout_fields_admin', 11, 1);

/**
 * Display Custom Checkout fields in Customer Order Details page (Thank you & View Order)
 */
function lx_display_custom_checkout_fields_order_details($order) {
    if (function_exists('get_field')) {
        $custom_checkout_fields = get_field('lx_woo_custom_checkout_fields', 'option');
        if (is_array($custom_checkout_fields) && !empty($custom_checkout_fields)) {
            $has_value = false;
            foreach ($custom_checkout_fields as $cf) {
                $clean_name = sanitize_title($cf['name']);
                $field_key = (strpos($clean_name, 'billing_') === 0) ? $clean_name : 'billing_lx_cf_' . $clean_name;
                $value = $order->get_meta('_' . $field_key);
                if ($value !== '') {
                    $has_value = true;
                    break;
                }
            }

            if ($has_value) {
                ?>
                <section class="lx-custom-checkout-details" style="margin-top: 32px; margin-bottom: 32px; background: #f8fafc; padding: 24px; border-radius: 12px; border: 1px solid #e2e8f0; max-width: 700px; margin-left: auto; margin-right: auto; text-align: left;">
                    <h2 class="lx-custom-checkout-title" style="font-size: 20px; font-weight: 800; text-transform: uppercase; color: #1e293b; margin-bottom: 16px; border-bottom: 2px solid var(--primary, #0d6efd); padding-bottom: 8px; display: inline-block;">
                        <?php _e('Thông tin bổ sung', 'lx-landing'); ?>
                    </h2>
                    <table class="lx-custom-checkout-table" style="width: 100%; border: none; margin: 0; border-collapse: collapse;">
                        <tbody>
                            <?php 
                            foreach ($custom_checkout_fields as $cf) {
                                $clean_name = sanitize_title($cf['name']);
                                $field_key = (strpos($clean_name, 'billing_') === 0) ? $clean_name : 'billing_lx_cf_' . $clean_name;
                                $value = $order->get_meta('_' . $field_key);
                                if ($value !== '') {
                                    $display_value = $value;
                                    if ($cf['type'] === 'checkbox') {
                                        $display_value = ($value === '1') ? __('Có', 'lx-landing') : __('Không', 'lx-landing');
                                    }
                                    ?>
                                    <tr style="border-bottom: 1px dashed #e2e8f0;">
                                        <th style="padding: 8px 0; border: none; font-weight: 700; width: 30%; text-align: left; color: #475569;"><?php echo esc_html($cf['label']); ?>:</th>
                                        <td style="padding: 8px 0; border: none; text-align: left; color: #1e293b;"><?php echo esc_html($display_value); ?></td>
                                    </tr>
                                    <?php
                                }
                            }
                            ?>
                        </tbody>
                    </table>
                </section>
                <?php
            }
        }
    }
}
add_action('woocommerce_order_details_after_customer_details', 'lx_display_custom_checkout_fields_order_details', 11, 1);

/**
 * Display Custom Checkout fields in Order Emails
 */
function lx_display_custom_checkout_fields_email($order, $sent_to_admin, $plain_text, $email) {
    if ($plain_text) {
        return;
    }
    
    if (function_exists('get_field')) {
        $custom_checkout_fields = get_field('lx_woo_custom_checkout_fields', 'option');
        if (is_array($custom_checkout_fields) && !empty($custom_checkout_fields)) {
            $has_value = false;
            foreach ($custom_checkout_fields as $cf) {
                $clean_name = sanitize_title($cf['name']);
                $field_key = (strpos($clean_name, 'billing_') === 0) ? $clean_name : 'billing_lx_cf_' . $clean_name;
                $value = $order->get_meta('_' . $field_key);
                if ($value !== '') {
                    $has_value = true;
                    break;
                }
            }

            if ($has_value) {
                ?>
                <div style="margin-bottom: 30px; background-color: #f8fafc; padding: 20px; border-radius: 8px; border: 1px solid #e2e8f0; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif;">
                    <h2 style="font-size: 18px; font-weight: 700; color: #1e293b; margin: 0 0 15px 0; border-bottom: 2px solid #0d6efd; padding-bottom: 5px; display: inline-block;">
                        <?php esc_html_e('Thông tin bổ sung', 'lx-landing'); ?>
                    </h2>
                    <table cellspacing="0" cellpadding="8" style="width: 100%; border: none; margin: 0; font-size: 14px;">
                        <tbody>
                            <?php
                            foreach ($custom_checkout_fields as $cf) {
                                $clean_name = sanitize_title($cf['name']);
                                $field_key = (strpos($clean_name, 'billing_') === 0) ? $clean_name : 'billing_lx_cf_' . $clean_name;
                                $value = $order->get_meta('_' . $field_key);
                                if ($value !== '') {
                                    $display_value = $value;
                                    if ($cf['type'] === 'checkbox') {
                                        $display_value = ($value === '1') ? __('Có', 'lx-landing') : __('Không', 'lx-landing');
                                    }
                                    ?>
                                    <tr>
                                        <th scope="row" style="text-align: left; font-weight: bold; color: #475569; padding: 6px 0; border: none; width: 35%;"><?php echo esc_html($cf['label']); ?>:</th>
                                        <td style="text-align: left; color: #1e293b; padding: 6px 0; border: none;"><?php echo esc_html($display_value); ?></td>
                                    </tr>
                                    <?php
                                }
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
                <?php
            }
        }
    }
}
add_action('woocommerce_email_after_order_table', 'lx_display_custom_checkout_fields_email', 11, 4);

/**
 * Helper to get order invoice meta, supporting both prefix keys
 */
function lx_get_order_invoice_meta($order, $key) {
    if (is_numeric($order)) {
        $order = wc_get_order($order);
    }
    if (!$order) {
        return '';
    }
    $val = $order->get_meta('_lx_billing_' . $key);
    if (empty($val)) {
        $val = $order->get_meta('_billing_lx_' . $key);
    }
    return $val;
}

/**
 * Display Invoice Info in WooCommerce Admin Order page
 */
function lx_display_invoice_info_admin($order) {
    $invoice_enable = lx_get_order_invoice_meta($order, 'invoice_enable');
    if ($invoice_enable === '1') {
        echo '<div class="clear" style="clear:both;"></div>';
        echo '<div style="margin-top: 20px; border-top: 1px solid #eee; padding-top: 20px;">';
        echo '<h3><strong style="color: #0d6efd;">' . __('Thông tin xuất hóa đơn', 'lx-landing') . '</strong></h3>';
        echo '<p>';
        echo '<strong>' . __('Tên công ty', 'lx-landing') . ':</strong> ' . esc_html(lx_get_order_invoice_meta($order, 'company_name')) . '<br>';
        echo '<strong>' . __('Mã số thuế', 'lx-landing') . ':</strong> ' . esc_html(lx_get_order_invoice_meta($order, 'tax_code')) . '<br>';
        echo '<strong>' . __('Địa chỉ', 'lx-landing') . ':</strong> ' . esc_html(lx_get_order_invoice_meta($order, 'company_address')) . '<br>';
        echo '<strong>' . __('Email nhận HĐ', 'lx-landing') . ':</strong> ' . esc_html(lx_get_order_invoice_meta($order, 'company_email')) . '<br>';
        echo '<strong>' . __('Số điện thoại', 'lx-landing') . ':</strong> ' . esc_html(lx_get_order_invoice_meta($order, 'company_phone')) . '<br>';
        echo '</p>';
        echo '</div>';
    }
}
add_action('woocommerce_admin_order_data_after_billing_address', 'lx_display_invoice_info_admin', 10, 1);

/**
 * Display Invoice Info in Customer Order Details page (Thank you & View Order)
 */
function lx_display_invoice_info_order_details($order) {
    $invoice_enable = lx_get_order_invoice_meta($order, 'invoice_enable');
    if ($invoice_enable === '1') {
        ?>
        <section class="lx-invoice-details" style="margin-top: 32px; margin-bottom: 32px; background: #f8fafc; padding: 24px; border-radius: 12px; border: 1px solid #e2e8f0; max-width: 700px; margin-left: auto; margin-right: auto; text-align: left;">
            <h2 class="lx-invoice-title" style="font-size: 20px; font-weight: 800; text-transform: uppercase; color: #1e293b; margin-bottom: 16px; border-bottom: 2px solid var(--primary, #0d6efd); padding-bottom: 8px; display: inline-block;">
                <?php _e('Thông tin xuất hóa đơn', 'lx-landing'); ?>
            </h2>
            <table class="lx-invoice-table" style="width: 100%; border: none; margin: 0; border-collapse: collapse;">
                <tbody>
                    <tr style="border-bottom: 1px dashed #e2e8f0;">
                        <th style="padding: 8px 0; border: none; font-weight: 700; width: 30%; text-align: left; color: #475569;"><?php _e('Tên công ty', 'lx-landing'); ?>:</th>
                        <td style="padding: 8px 0; border: none; text-align: left; color: #1e293b;"><?php echo lx_get_order_invoice_meta($order, 'company_name'); ?></td>
                    </tr>
                    <tr style="border-bottom: 1px dashed #e2e8f0;">
                        <th style="padding: 8px 0; border: none; font-weight: 700; text-align: left; color: #475569;"><?php _e('Mã số thuế', 'lx-landing'); ?>:</th>
                        <td style="padding: 8px 0; border: none; text-align: left; color: #1e293b;"><?php echo lx_get_order_invoice_meta($order, 'tax_code'); ?></td>
                    </tr>
                    <tr style="border-bottom: 1px dashed #e2e8f0;">
                        <th style="padding: 8px 0; border: none; font-weight: 700; text-align: left; color: #475569;"><?php _e('Địa chỉ xuất hóa đơn', 'lx-landing'); ?>:</th>
                        <td style="padding: 8px 0; border: none; text-align: left; color: #1e293b;"><?php echo lx_get_order_invoice_meta($order, 'company_address'); ?></td>
                    </tr>
                    <tr style="border-bottom: 1px dashed #e2e8f0;">
                        <th style="padding: 8px 0; border: none; font-weight: 700; text-align: left; color: #475569;"><?php _e('Email nhận hóa đơn', 'lx-landing'); ?>:</th>
                        <td style="padding: 8px 0; border: none; text-align: left; color: #1e293b;"><a href="mailto:<?php echo lx_get_order_invoice_meta($order, 'company_email'); ?>" style="color: var(--primary, #0d6efd); text-decoration: none;"><?php echo lx_get_order_invoice_meta($order, 'company_email'); ?></a></td>
                    </tr>
                    <tr>
                        <th style="padding: 8px 0; border: none; font-weight: 700; text-align: left; color: #475569;"><?php _e('Số điện thoại', 'lx-landing'); ?>:</th>
                        <td style="padding: 8px 0; border: none; text-align: left; color: #1e293b;"><?php echo lx_get_order_invoice_meta($order, 'company_phone'); ?></td>
                    </tr>
                </tbody>
            </table>
        </section>
        <?php
    }
}
add_action('woocommerce_order_details_after_customer_details', 'lx_display_invoice_info_order_details', 10, 1);

/**
 * Display Invoice Info in Order Emails
 */
function lx_display_invoice_info_email($order, $sent_to_admin, $plain_text, $email) {
    if ($plain_text) {
        return;
    }
    
    $invoice_enable = lx_get_order_invoice_meta($order, 'invoice_enable');
    if ($invoice_enable === '1') {
        ?>
        <div style="margin-bottom: 30px; background-color: #f8fafc; padding: 20px; border-radius: 8px; border: 1px solid #e2e8f0; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif;">
            <h2 style="font-size: 18px; font-weight: 700; color: #1e293b; margin: 0 0 15px 0; border-bottom: 2px solid #0d6efd; padding-bottom: 5px; display: inline-block;">
                <?php esc_html_e('Thông tin xuất hóa đơn', 'lx-landing'); ?>
            </h2>
            <table cellspacing="0" cellpadding="8" style="width: 100%; border: none; margin: 0; font-size: 14px;">
                <tbody>
                    <tr>
                        <th scope="row" style="text-align: left; font-weight: bold; color: #475569; padding: 6px 0; border: none; width: 35%;"><?php esc_html_e('Tên công ty', 'lx-landing'); ?>:</th>
                        <td style="text-align: left; color: #1e293b; padding: 6px 0; border: none;"><?php echo esc_html(lx_get_order_invoice_meta($order, 'company_name')); ?></td>
                    </tr>
                    <tr>
                        <th scope="row" style="text-align: left; font-weight: bold; color: #475569; padding: 6px 0; border: none;"><?php esc_html_e('Mã số thuế', 'lx-landing'); ?>:</th>
                        <td style="text-align: left; color: #1e293b; padding: 6px 0; border: none;"><?php echo esc_html(lx_get_order_invoice_meta($order, 'tax_code')); ?></td>
                    </tr>
                    <tr>
                        <th scope="row" style="text-align: left; font-weight: bold; color: #475569; padding: 6px 0; border: none;"><?php esc_html_e('Địa chỉ xuất hóa đơn', 'lx-landing'); ?>:</th>
                        <td style="text-align: left; color: #1e293b; padding: 6px 0; border: none;"><?php echo esc_html(lx_get_order_invoice_meta($order, 'company_address')); ?></td>
                    </tr>
                    <tr>
                        <th scope="row" style="text-align: left; font-weight: bold; color: #475569; padding: 6px 0; border: none;"><?php esc_html_e('Email nhận hóa đơn', 'lx-landing'); ?>:</th>
                        <td style="text-align: left; color: #1e293b; padding: 6px 0; border: none;"><?php echo esc_html(lx_get_order_invoice_meta($order, 'company_email')); ?></td>
                    </tr>
                    <tr>
                        <th scope="row" style="text-align: left; font-weight: bold; color: #475569; padding: 6px 0; border: none;"><?php esc_html_e('Số điện thoại', 'lx-landing'); ?>:</th>
                        <td style="text-align: left; color: #1e293b; padding: 6px 0; border: none;"><?php echo esc_html(lx_get_order_invoice_meta($order, 'company_phone')); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <?php
    }
}
add_action('woocommerce_email_after_order_table', 'lx_display_invoice_info_email', 10, 4);

// Vietnamese phone validation & lead scoring are handled in inc-woo/lead-filter.php.

/**
 * Automatically create user account on checkout if it doesn't exist.
 * 
 * @param int      $order_id    Order ID.
 * @param array    $posted_data Posted checkout fields data.
 * @param WC_Order $order       Order object.
 */
function lx_auto_create_user_on_checkout($order_id, $posted_data, $order) {
    if (!$order) {
        return;
    }

    // 1. If user is already logged in, do nothing
    if ($order->get_customer_id() > 0) {
        return;
    }

    // 2. Get billing email from order
    $email = $order->get_billing_email();
    if (empty($email)) {
        return;
    }

    // 3. Check if user already exists
    $user = get_user_by('email', $email);
    if ($user) {
        // DO NOT link the order to the existing user if they are checking out as a guest.
        // Linking it would force WooCommerce to require a login on the Thank You page.
        // Let it remain a guest order (customer_id = 0).
        return;
    }

    // 4. Create new customer
    // Use email address directly as the username since login via username is not allowed
    $username = $email;

    // Set password to the billing phone number (digits only) as requested
    $phone = preg_replace('/[^0-9]/', '', $order->get_billing_phone());
    $password = $phone;
    if (empty($password) || strlen($password) < 6) {
        $password = wp_generate_password(8, false);
    }

    // Temporarily disable WooCommerce new account email to prevent duplicate
    add_filter('woocommerce_email_enabled_customer_new_account', '__return_false', 99);

    // Create the customer with our chosen password
    $user_id = wc_create_new_customer($email, $username, $password);

    // Re-enable WooCommerce new account email filter
    remove_filter('woocommerce_email_enabled_customer_new_account', '__return_false', 99);

    if (!is_wp_error($user_id)) {
        // Associate the order with the new customer ID
        $order->set_customer_id($user_id);
        $order->save();

        // Send the new account email manually, passing the password we defined and triggering the password display
        $email_class = WC()->mailer()->emails['WC_Email_Customer_New_Account'];
        if ($email_class) {
            $email_class->trigger($user_id, $password, true);
        }

        // Automatically log the new user in
        wp_clear_auth_cookie();
        wp_set_current_user($user_id);
        wp_set_auth_cookie($user_id);

        // Copy billing info from order to user meta for future use
        update_user_meta($user_id, 'billing_first_name', $order->get_billing_first_name());
        update_user_meta($user_id, 'billing_phone', $order->get_billing_phone());
        update_user_meta($user_id, 'billing_state', $order->get_billing_state());
        update_user_meta($user_id, 'billing_city', $order->get_billing_city());
        update_user_meta($user_id, 'billing_address_1', $order->get_billing_address_1());
    }
}
add_action('woocommerce_checkout_order_processed', 'lx_auto_create_user_on_checkout', 10, 3);

/**
 * Inject clear username and password block into the new account email.
 * 
 * @param string   $email_heading Email heading.
 * @param WC_Email $email         Email object.
 */
function lx_add_credentials_to_new_account_email($email_heading, $email) {
    if ($email && $email->id === 'customer_new_account') {
        $user_pass = isset($email->user_pass) ? $email->user_pass : '';
        $user_login = isset($email->user_login) ? $email->user_login : '';
        $user_email = isset($email->user_email) ? $email->user_email : '';
        
        if (empty($user_email) && !empty($user_login)) {
            $user = get_user_by('login', $user_login);
            if ($user) {
                $user_email = $user->user_email;
            }
        }
        $display_login = !empty($user_email) ? $user_email : $user_login;
        
        if (!empty($user_login) && !empty($user_pass)) {
            echo '<div style="margin: 0 0 20px 0; padding: 15px; border: 1px dashed #0d6efd; background-color: #f8fafc; border-radius: 8px; font-family: sans-serif;">';
            echo '<h3 style="margin: 0 0 10px 0; color: #0d6efd; font-size: 16px;">🔑 Thông tin đăng nhập tài khoản của bạn:</h3>';
            echo '<p style="margin: 5px 0; font-size: 14px; color: #1e293b;"><strong>Tên đăng nhập (Email):</strong> <span style="background-color: #e2e8f0; padding: 2px 6px; border-radius: 4px; font-family: monospace;">' . $display_login . '</span></p>';
            echo '<p style="margin: 5px 0; font-size: 14px; color: #1e293b;"><strong>Mật khẩu (Password):</strong> <span style="background-color: #e2e8f0; padding: 2px 6px; border-radius: 4px; font-family: monospace;">' . $user_pass . '</span></p>';
            echo '<p style="margin: 10px 0 0 0; font-size: 12px; color: #64748b; font-style: italic;">* Vui lòng lưu lại thông tin này để đăng nhập và kiểm tra trạng thái đơn hàng của bạn.</p>';
            echo '</div>';
        }
    }
}
add_action('woocommerce_email_header', 'lx_add_credentials_to_new_account_email', 20, 2);

/**
 * Add "Xem thông tin thanh toán & QR" button to My Account View Order page at the top of the order details.
 * 
 * @param WC_Order|int $order Order object or ID.
 */
function lx_add_thankyou_link_to_view_order($order) {
    if (!is_wc_endpoint_url('view-order')) {
        return;
    }
    
    if (!$order instanceof WC_Order) {
        $order = wc_get_order($order);
    }
    
    if (!$order) {
        return;
    }
    
    // Hide button if the order is already paid/completed
    $payment_method = $order->get_payment_method();
    $status         = $order->get_status();
    
    $is_paid = false;
    if ( $status === 'completed' ) {
        $is_paid = true;
    } elseif ( $status === 'processing' ) {
        // For Cash on Delivery (COD), status is processing but customer hasn't paid cash yet (paid on delivery)
        if ( $payment_method !== 'cod' ) {
            $is_paid = true;
        }
    }
    
    // Also hide for cancelled or refunded orders
    $is_inactive = in_array( $status, array( 'cancelled', 'refunded' ), true );
    
    if ( $is_paid || $is_inactive ) {
        return;
    }
    
    $thankyou_url = $order->get_checkout_order_received_url();
    $order_id     = (int) $order->get_id();
    
    echo '<p class="lx_view_thankyou_wrap">';
    echo '<a href="' . $thankyou_url . '" id="lx-btn-thankyou-' . $order_id . '" class="button lx_btn_thankyou">';
    echo '<i class="fa-solid fa-qrcode"></i> ';
    echo 'Quay Lại Trang Thanh Toán';
    echo '</a>';
    echo '</p>';
}
add_action('woocommerce_order_details_before_order_table', 'lx_add_thankyou_link_to_view_order', 10, 1);

/**
 * Filter WooCommerce checkout privacy policy text with the custom setting from LX Woo Settings
 */
add_filter('woocommerce_get_privacy_policy_text', function($text, $type) {
    if ($type === 'checkout' && function_exists('get_field')) {
        $custom_text = get_field('lx_woo_checkout_privacy_text', 'option');
        
        // If option exists but is saved empty, or if it is explicitly empty, do not show any text at all
        if ($custom_text !== null && $custom_text !== false) {
            $clean_text = trim(strip_tags($custom_text));
            if ($clean_text === '') {
                return '';
            }
        }
        
        if (!empty($custom_text)) {
            // Support WooCommerce standard [privacy_policy] placeholder linking to policy page
            $privacy_policy_page_id = wc_privacy_policy_page_id();
            $privacy_policy_link    = $privacy_policy_page_id ? '<a href="' . esc_url(get_permalink($privacy_policy_page_id)) . '" class="woocommerce-privacy-policy-link" target="_blank">' . esc_html__('chính sách riêng tư', 'lx-landing') . '</a>' : '';
            
            $custom_text = str_replace('[privacy_policy]', $privacy_policy_link, $custom_text);
            return wp_kses_post(do_shortcode($custom_text));
        }
    }
    return $text;
}, 20, 2);

/**
 * Render inline coupon input and available coupon tickets in checkout order review.
 */
function lx_checkout_coupon_form_inline() {
    $coupon_posts = get_posts( array(
        'post_type'      => 'shop_coupon',
        'post_status'    => 'publish',
        'posts_per_page' => 12,
        'orderby'        => 'meta_value_num',
        'meta_key'       => 'coupon_amount',
        'order'          => 'ASC',
    ) );

    $coupons = array();
    foreach ( $coupon_posts as $coupon_post ) {
        $coupon = new WC_Coupon( $coupon_post->ID );
        
        $expiry_date = $coupon->get_date_expires();
        if ( $expiry_date && $expiry_date->getTimestamp() < time() ) {
            continue;
        }

        // Exclude if usage limit is reached globally
        if ( $coupon->get_usage_limit() > 0 && $coupon->get_usage_count() >= $coupon->get_usage_limit() ) {
            continue;
        }

        // Exclude if usage limit is reached per user/email
        $limit_per_user = $coupon->get_usage_limit_per_user();
        if ( $limit_per_user > 0 ) {
            $used_by = $coupon->get_used_by();
            $usage_count = 0;

            $user_id = get_current_user_id();
            $email = '';
            if ( is_user_logged_in() ) {
                $user = wp_get_current_user();
                $email = isset( $user->user_email ) ? $user->user_email : '';
            } elseif ( WC()->customer && WC()->customer->get_billing_email() ) {
                $email = WC()->customer->get_billing_email();
            }

            if ( is_array( $used_by ) ) {
                foreach ( $used_by as $used ) {
                    if ( is_user_logged_in() && (string) $used === (string) $user_id ) {
                        $usage_count++;
                    } elseif ( ! empty( $email ) && strtolower( $used ) === strtolower( $email ) ) {
                        $usage_count++;
                    }
                }
            }

            if ( $usage_count >= $limit_per_user ) {
                continue;
            }
        }

        $code   = $coupon->get_code();
        $amount = $coupon->get_amount();
        $type   = $coupon->get_discount_type();
        
        $label = '';
        if ( $type === 'percent' ) {
            $label = 'Giảm ' . $amount . '%';
        } else {
            if ( $amount >= 1000 ) {
                $label = 'Giảm ' . ( $amount / 1000 ) . 'kđ';
            } else {
                $label = 'Giảm ' . number_format($amount) . 'đ';
            }
        }

        $coupons[] = array(
            'code'   => $code,
            'label'  => $label,
            'amount' => $amount,
        );
    }

    if ( empty( $coupons ) ) {
        return;
    }

    $applied_coupons = WC()->cart->get_applied_coupons();
    ?>
    <tr class="lx_checkout_coupon_row">
        <td colspan="2">
            <div class="lx_checkout_coupon_wrapper">
                <div class="lx_checkout_coupons_list">
                    <?php foreach ( $coupons as $c ) : 
                        $is_applied = in_array( strtolower($c['code']), array_map('strtolower', $applied_coupons) );
                        $class = $is_applied ? 'lx_checkout_coupon_ticket applied' : 'lx_checkout_coupon_ticket';
                        $title = $is_applied ? 'Mã đã áp dụng' : 'Click để áp dụng mã';
                        ?>
                        <div class="<?php echo $class; ?>" data-code="<?php echo $c['code']; ?>" title="<?php echo $title; ?>">
                            <span class="lx_coupon_label"><?php echo $c['label']; ?></span>
                            <?php if ($is_applied) : ?>
                                <span class="lx_coupon_applied_badge"><i class="fa-solid fa-circle-check"></i></span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="lx_checkout_coupon_message_container"></div>
            </div>
        </td>
    </tr>
    <?php
}
add_action( 'woocommerce_review_order_before_order_total', 'lx_checkout_coupon_form_inline' );

/**
 * Handle checkout coupon application via AJAX enqueued in footer
 */
function lx_checkout_coupon_script() {
    if ( ! is_checkout() || is_wc_endpoint_url( 'order-received' ) ) {
        return;
    }
    ?>
    <script type="text/javascript">
    jQuery(document).ready(function($) {
        var pending_notice = '';

        // Handle input button click
        $(document).on('click', '#lx_apply_checkout_coupon_btn', function(e) {
            e.preventDefault();
            var coupon_code = $('#lx_checkout_coupon_code').val().trim();
            if (!coupon_code) return;
            lx_apply_checkout_coupon(coupon_code);
        });

        // Handle input Enter keypress
        $(document).on('keypress', '#lx_checkout_coupon_code', function(e) {
            if (e.which === 13) {
                e.preventDefault();
                var coupon_code = $(this).val().trim();
                if (!coupon_code) return;
                lx_apply_checkout_coupon(coupon_code);
            }
        });

        // Handle ticket click
        $(document).on('click', '.lx_checkout_coupon_ticket:not(.applied)', function(e) {
            e.preventDefault();
            var coupon_code = $(this).data('code');
            if (!coupon_code) return;
            lx_apply_checkout_coupon(coupon_code);
        });

        function lx_apply_checkout_coupon(coupon_code) {
            var $checkout_form = $('form.checkout');
            if ($checkout_form.length === 0) {
                return;
            }
            
            var $review_order = $('#order_review');
            if ($review_order.length) {
                $review_order.block({
                    message: null,
                    overlayCSS: {
                        background: '#fff',
                        opacity: 0.6
                    }
                });
            }

            $.ajax({
                type: 'POST',
                url: wc_checkout_params.wc_ajax_url.toString().replace('%%endpoint%%', 'apply_coupon'),
                data: {
                    security: wc_checkout_params.apply_coupon_nonce,
                    coupon_code: coupon_code
                },
                success: function(response) {
                    pending_notice = response;
                    
                    // Trigger update checkout to refresh totals and the review table
                    $('body').trigger('update_checkout');
                },
                complete: function() {
                    if ($review_order.length) {
                        $review_order.unblock();
                    }
                }
            });
        }

        $(document).on('updated_checkout', function() {
            if (pending_notice) {
                $('.lx_checkout_coupon_message_container').html(pending_notice);
                pending_notice = '';
                
                // Remove main/top checkout notices if they are duplicate
                $('form.checkout').prev('.woocommerce-NoticeGroup, .woocommerce-error, .woocommerce-message').remove();
            }
        });
    });
    </script>
    <?php
}
add_action( 'wp_footer', 'lx_checkout_coupon_script', 32 );

/**
 * Require login to checkout if enabled in settings
 */
function lx_require_login_to_checkout() {
    if (is_checkout() && !is_user_logged_in() && !is_wc_endpoint_url('order-received') && !is_wc_endpoint_url('order-pay')) {
        if (function_exists('get_field') && get_field('lx_woo_require_login_checkout', 'option')) {
            $myaccount_url = wc_get_page_permalink('myaccount');
            
            // Add custom notice
            wc_add_notice(__('Vui lòng đăng nhập để tiến hành thanh toán.', 'lx-landing'), 'error');
            
            wp_safe_redirect($myaccount_url);
            exit;
        }
    }
}
add_action('template_redirect', 'lx_require_login_to_checkout');

/**
 * Dynamically disable guest checkout in WooCommerce if the require login checkout option is active
 */
add_filter('option_woocommerce_enable_guest_checkout', function($value) {
    if (function_exists('get_field') && get_field('lx_woo_require_login_checkout', 'option')) {
        return 'no';
    }
    return $value;
});

// --- SePay Payment Reminders ---
add_action( 'woocommerce_checkout_order_processed', 'sepay_schedule_payment_reminders', 10, 3 );
function sepay_schedule_payment_reminders( $order_id, $posted_data, $order ) {
    if ( $order->get_payment_method() === 'sepay' ) {
        wp_schedule_single_event( time() + 30 * MINUTE_IN_SECONDS, 'sepay_payment_reminder_event', array( $order_id, 1 ) );
        wp_schedule_single_event( time() + 60 * MINUTE_IN_SECONDS, 'sepay_payment_reminder_event', array( $order_id, 2 ) );
        wp_schedule_single_event( time() + 90 * MINUTE_IN_SECONDS, 'sepay_payment_reminder_event', array( $order_id, 3 ) );
    }
}

add_action( 'sepay_payment_reminder_event', 'sepay_send_payment_reminder_email', 10, 2 );
function sepay_send_payment_reminder_email( $order_id, $reminder_count ) {
    $order = wc_get_order( $order_id );
    if ( ! $order ) {
        return;
    }

    if ( $order->has_status( array( 'pending', 'on-hold' ) ) ) {
        $to = $order->get_billing_email();
        $subject = 'Nhắc nhở thanh toán cho đơn hàng #' . $order->get_order_number();
        
        $message = '<p>Chào ' . $order->get_billing_first_name() . ',</p>';
        $message .= '<p>Đơn hàng #' . $order->get_order_number() . ' của bạn (đặt lúc ' . wc_format_datetime( $order->get_date_created() ) . ') vẫn chưa được thanh toán.</p>';
        $message .= '<p>Vui lòng hoàn tất thanh toán để đơn hàng nhanh chóng đến tay bạn nhé!</p>';
        $message .= '<p>Tổng tiền: ' . wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ) . '</p>';
        $message .= '<p>Bạn có thể xem lại thông tin và thanh toán tại đây:</p>';
        $message .= '<div style="margin: 25px 0; text-align: center;">';
        $message .= '<a href="' . esc_url( $order->get_checkout_order_received_url() ) . '" style="background-color: #16a34a; color: #ffffff; padding: 15px 35px; font-size: 16px; font-weight: 700; text-decoration: none; border-radius: 8px; display: inline-block;">THANH TOÁN ĐƠN HÀNG NGAY</a>';
        $message .= '</div>';
        $message .= '<p>Trân trọng!</p>';
        
        $mailer = WC()->mailer();
        $email_heading = 'Nhắc nhở thanh toán (Lần ' . $reminder_count . ')';
        $wrapped_message = $mailer->wrap_message( $email_heading, $message );
        $wc_email = new WC_Email();
        
        // Send email in HTML format
        $headers = "Content-Type: text/html\r\n";
        
        $wc_email->send( $to, $subject, $wrapped_message, $headers, '' );
    }
}

// =========================================================================
// Telegram Notifications được quản lý tập trung tại plugin LX Kit Pro (inc-woo/telegram-notify.php).
