<?php
/**
 * LX WooCommerce - Contact Form 7 Sales Integration (Bán hàng qua CTF7)
 *
 * Chế độ bán hàng qua Contact Form 7:
 * - Ẩn / chuyển hướng toàn bộ các trang chức năng của WooCommerce (Giỏ hàng, Thanh toán, Cửa hàng, Tài khoản cá nhân...).
 * - Website hiển thị như website giới thiệu / landing page thông thường, chỉ sử dụng Backend để quản lý Sản phẩm và Đơn hàng.
 * - Tích hợp thẻ chọn sản phẩm tự động trong Contact Form 7: [lx_cf7_products your-product]
 * - Tự động tạo đơn hàng WooCommerce khi khách hàng gửi form đăng ký qua Contact Form 7.
 * - Gán nhãn nhận diện đơn hàng tạo từ Contact Form 7 trong trang quản lý đơn hàng.
 *
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * 1. HELPER: Kiểm tra xem chế độ Bán hàng qua Contact Form 7 có đang bật không
 *
 * @return bool
 */
function lx_woo_is_cf7_sales_mode() {
    if (!class_exists('WooCommerce')) {
        return false;
    }
    $mode = function_exists('lx_get_field') ? lx_get_field('lx_woo_site_mode', 'option') : (function_exists('get_field') ? get_field('lx_woo_site_mode', 'option') : get_option('options_lx_woo_site_mode', 'b2c'));
    return ($mode === 'cf7');
}

/**
 * 2. CHUYỂN HƯỚNG CÁC TRANG CHỨC NĂNG CỦA WOOCOMMERCE
 * Khi ở chế độ CF7, chặn truy cập vào giỏ hàng, thanh toán, tài khoản, shop và danh mục sản phẩm
 */
add_action('template_redirect', 'lx_cf7_sales_handle_page_redirects');
function lx_cf7_sales_handle_page_redirects() {
    if (!lx_woo_is_cf7_sales_mode() || is_admin()) {
        return;
    }

    // Chặn Cart, Checkout, My Account, Shop, Product Archives, Product Taxonomies và Tìm kiếm sản phẩm
    if (is_cart() || is_checkout() || is_account_page() || is_shop() || is_post_type_archive('product') || is_product_taxonomy() || (is_search() && isset($_GET['post_type']) && $_GET['post_type'] === 'product')) {
        wp_safe_redirect(home_url('/'), 302);
        exit;
    }
}

// Ẩn hoàn toàn form tìm kiếm sản phẩm trên frontend khi ở chế độ CF7
add_filter('get_product_search_form', 'lx_cf7_sales_disable_product_search_form', 99);
function lx_cf7_sales_disable_product_search_form($form) {
    if (lx_woo_is_cf7_sales_mode()) {
        return '';
    }
    return $form;
}

// Chặn AJAX tìm kiếm sản phẩm khi đang ở chế độ CF7
add_action('wp_ajax_lx_ajax_search_products', 'lx_cf7_sales_block_ajax_search', 1);
add_action('wp_ajax_nopriv_lx_ajax_search_products', 'lx_cf7_sales_block_ajax_search', 1);
function lx_cf7_sales_block_ajax_search() {
    if (lx_woo_is_cf7_sales_mode()) {
        wp_send_json(array('success' => false, 'html' => ''));
    }
}

/**
 * 3. VÔ HIỆU HÓA TÍNH NĂNG MUA HÀNG TRUYỀN THỐNG TRÊN FRONTEND
 */
// Không cho phép mua qua giỏ hàng truyền thống
add_filter('woocommerce_is_purchasable', 'lx_cf7_sales_disable_purchasable', 99, 2);
function lx_cf7_sales_disable_purchasable($purchasable, $product) {
    if (lx_woo_is_cf7_sales_mode() && !is_admin()) {
        return false;
    }
    return $purchasable;
}

// Ẩn nút thêm vào giỏ hàng trong vòng lặp sản phẩm
add_filter('woocommerce_loop_add_to_cart_link', 'lx_cf7_sales_remove_loop_add_to_cart', 99, 3);
function lx_cf7_sales_remove_loop_add_to_cart($html, $product, $args = array()) {
    if (lx_woo_is_cf7_sales_mode()) {
        return '';
    }
    return $html;
}

// Chặn tham số thêm vào giỏ hàng trực tiếp qua URL (?add-to-cart=123)
add_action('init', 'lx_cf7_sales_block_add_to_cart_param');
function lx_cf7_sales_block_add_to_cart_param() {
    if (lx_woo_is_cf7_sales_mode() && !is_admin()) {
        if (isset($_REQUEST['add-to-cart'])) {
            unset($_REQUEST['add-to-cart']);
        }
        if (isset($_GET['add-to-cart'])) {
            unset($_GET['add-to-cart']);
        }
        if (isset($_POST['add-to-cart'])) {
            unset($_POST['add-to-cart']);
        }
    }
}

// Tắt nạp các script giỏ hàng WooCommerce không cần thiết trên Frontend
add_action('wp_enqueue_scripts', 'lx_cf7_sales_dequeue_unneeded_scripts', 99);
function lx_cf7_sales_dequeue_unneeded_scripts() {
    if (lx_woo_is_cf7_sales_mode()) {
        wp_dequeue_script('wc-cart-fragments');
        wp_dequeue_script('wc-add-to-cart');
    }
}

// Xóa form đặt hàng / nút thêm giỏ hàng mặc định trên trang chi tiết sản phẩm
add_action('wp', 'lx_cf7_sales_clean_single_product_actions', 20);
function lx_cf7_sales_clean_single_product_actions() {
    if (!lx_woo_is_cf7_sales_mode()) {
        return;
    }
    remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_add_to_cart', 30);
    remove_action('woocommerce_simple_add_to_cart', 'woocommerce_simple_add_to_cart', 30);
    remove_action('woocommerce_grouped_add_to_cart', 'woocommerce_grouped_add_to_cart', 30);
    remove_action('woocommerce_variable_add_to_cart', 'woocommerce_variable_add_to_cart', 30);
    remove_action('woocommerce_external_add_to_cart', 'woocommerce_external_add_to_cart', 30);
}

// Gắn class vào thẻ <body> để hỗ trợ CSS tùy biến
add_filter('body_class', 'lx_cf7_sales_body_class');
function lx_cf7_sales_body_class($classes) {
    if (lx_woo_is_cf7_sales_mode()) {
        $classes[] = 'lx_woo_cf7_mode';
    }
    return $classes;
}

/**
 * 4. TÍCH HỢP FORM TAG CONTACT FORM 7: [lx_cf7_products]
 * Cho phép người dùng chèn thẻ chọn sản phẩm tự động trong form
 */
add_action('wpcf7_init', 'lx_cf7_sales_register_form_tags');
function lx_cf7_sales_register_form_tags() {
    if (function_exists('wpcf7_add_form_tag')) {
        wpcf7_add_form_tag(
            array('lx_cf7_products', 'lx_cf7_products*'),
            'lx_cf7_products_tag_handler',
            array('name-attr' => true)
        );
    }
}

/**
 * Hàm render HTML cho form tag [lx_cf7_products]
 */
function lx_cf7_products_tag_handler($tag) {
    if (!class_exists('WPCF7_FormTag')) {
        return '';
    }

    $tag = new WPCF7_FormTag($tag);
    if (empty($tag->name)) {
        return '';
    }

    $class = wpcf7_form_controls_class($tag->type, 'wpcf7-select lx_cf7_product_select');
    if ($tag->is_required()) {
        $class .= ' wpcf7-validates-as-required';
    }

    $atts = array();
    $atts['class'] = $tag->get_class_option($class);
    $atts['id'] = $tag->get_id_option();
    $atts['name'] = $tag->name;
    $atts['aria-invalid'] = 'false';

    // Xử lý các options cấu hình từ tag
    $first_label   = '-- ' . __('Chọn sản phẩm', 'lx-landing') . ' --';
    $include_price = true;
    $layout        = 'checkbox_cards';
    $category      = '';
    $orderby       = 'title';
    $order         = 'ASC';
    $default_id    = 0;
    $limit         = -1;
    $include_ids   = array();

    if (!empty($tag->options) && is_array($tag->options)) {
        foreach ($tag->options as $option) {
            if (strpos($option, 'first_option:') === 0) {
                $first_label = trim(str_replace('first_option:', '', $option), '"\'');
            } elseif (strpos($option, 'category:') === 0 || strpos($option, 'cat:') === 0) {
                $category = str_replace(array('category:', 'cat:'), '', $option);
            } elseif (strpos($option, 'include:') === 0 || strpos($option, 'ids:') === 0) {
                $raw_ids = str_replace(array('include:', 'ids:'), '', $option);
                $include_ids = array_filter(array_map('intval', explode(',', $raw_ids)));
            } elseif ($option === 'no_price') {
                $include_price = false;
            } elseif ($option === 'no_image') {
                $show_image = false;
            } elseif (strpos($option, 'layout:') === 0) {
                $layout = str_replace('layout:', '', $option);
            } elseif (strpos($option, 'type:') === 0) {
                $t = str_replace('type:', '', $option);
                if ($t === 'checkbox') $layout = 'checkbox_cards';
                elseif ($t === 'radio') $layout = 'radio_cards';
                else $layout = $t;
            } elseif (strpos($option, 'limit:') === 0) {
                $limit = intval(str_replace('limit:', '', $option));
            } elseif (strpos($option, 'orderby:') === 0) {
                $orderby = str_replace('orderby:', '', $option);
            } elseif (strpos($option, 'order:') === 0) {
                $order = strtoupper(str_replace('order:', '', $option));
            } elseif (strpos($option, 'default:') === 0) {
                $default_id = intval(str_replace('default:', '', $option));
            }
        }
    }

    // Tự động chọn sản phẩm nếu đang ở trang chi tiết sản phẩm hoặc có query param ?product_id=
    if (!$default_id && is_singular('product')) {
        $default_id = get_the_ID();
    } elseif (!$default_id && isset($_GET['product_id'])) {
        $default_id = intval($_GET['product_id']);
    }

    // Truy vấn danh sách sản phẩm WooCommerce
    $query_args = array(
        'post_type'      => 'product',
        'post_status'    => 'publish',
        'posts_per_page' => $limit > 0 ? $limit : -1,
        'orderby'        => $orderby,
        'order'          => $order,
    );

    if (!empty($include_ids)) {
        $query_args['post__in']       = $include_ids;
        $query_args['orderby']        = 'post__in';
        $query_args['posts_per_page'] = count($include_ids);
    } elseif (!empty($category)) {
        $query_args['tax_query'] = array(
            array(
                'taxonomy' => 'product_cat',
                'field'    => 'slug',
                'terms'    => explode(',', $category),
            ),
        );
    }

    $products = get_posts($query_args);

    // Xử lý dạng hiển thị: Thẻ sản phẩm (Cards) cho Checkbox hoặc Radio
    if ($layout === 'checkbox_cards' || $layout === 'radio_cards') {
        $is_radio   = ($layout === 'radio_cards');
        $input_type = $is_radio ? 'radio' : 'checkbox';
        $input_name = $is_radio ? $tag->name : $tag->name . '[]';

        $wrapper_class = 'lx_woo_product_cards layout_grid';
        if (!empty($atts['class'])) {
            $wrapper_class .= ' ' . $atts['class'];
        }

        $html = '<div class="' . esc_attr($wrapper_class) . '"' . (!empty($atts['id']) ? ' id="' . esc_attr($atts['id']) . '"' : '') . '>';

        if (!empty($products)) {
            foreach ($products as $post) {
                $product = wc_get_product($post->ID);
                if (!$product) {
                    continue;
                }

                $p_id = $product->get_id();
                $is_selected = ($default_id === $p_id);
                $input_id = $tag->name . '_' . $p_id;

                $price_html = '';
                if ($include_price) {
                    $price_html = $product->get_price_html();
                }

                $checked_attr = $is_selected ? ' checked="checked"' : '';
                $item_class   = 'lx_woo_pc_item' . ($is_selected ? ' is_selected' : '');

                $html .= '<div class="' . esc_attr($item_class) . '">';
                $html .= '<input type="' . esc_attr($input_type) . '" name="' . esc_attr($input_name) . '" id="' . esc_attr($input_id) . '" value="' . esc_attr($p_id) . '" class="lx_woo_pc_input"' . $checked_attr . '>';
                $html .= '<label for="' . esc_attr($input_id) . '" class="lx_woo_pc_label">';
                $html .= '<span class="lx_woo_pc_box ' . ($is_radio ? 'is_radio' : '') . '"><i class="fa-solid fa-check"></i></span>';
                $html .= '<div class="lx_woo_pc_content">';
                $html .= '<span class="lx_woo_pc_title">' . esc_html($product->get_name()) . '</span>';
                if (!empty($price_html)) {
                    $html .= '<span class="lx_woo_pc_price">' . $price_html . '</span>';
                }
                $html .= '</div>';
                $html .= '</label>';
                $html .= '</div>';
            }
        } else {
            $html .= '<p class="lx_woo_no_products">' . esc_html__('Hiện chưa có sản phẩm nào.', 'lx-landing') . '</p>';
        }

        $html .= '</div>';

        return '<div class="wpcf7-form-control-wrap" data-name="' . esc_attr($tag->name) . '">' . $html . '</div>';
    }

    // Mặc định: Hiển thị dạng thẻ <select> dropdown
    $html = '<select ' . wpcf7_format_atts($atts) . '>';
    if (!empty($first_label)) {
        $html .= '<option value="">' . esc_html($first_label) . '</option>';
    }

    if (!empty($products)) {
        foreach ($products as $post) {
            $product = wc_get_product($post->ID);
            if (!$product) {
                continue;
            }

            $title = $product->get_name();
            $price_text = '';
            if ($include_price && $product->get_price() !== '') {
                if ($product->is_on_sale() && method_exists($product, 'get_sale_price') && $product->get_sale_price() !== '' && $product->get_regular_price() !== '') {
                    $sale_fmt    = wp_strip_all_tags(wc_price($product->get_sale_price()));
                    $regular_fmt = wp_strip_all_tags(wc_price($product->get_regular_price()));
                    $price_text  = ' (' . $sale_fmt . ' - Giảm từ ' . $regular_fmt . ')';
                } else {
                    $price_text  = ' (' . wp_strip_all_tags(wc_price($product->get_price())) . ')';
                }
            }

            $selected = ($default_id === $product->get_id()) ? ' selected="selected"' : '';
            $html .= '<option value="' . esc_attr($product->get_id()) . '" data-price="' . esc_attr($product->get_price()) . '"' . $selected . '>';
            $html .= esc_html($title . $price_text);
            $html .= '</option>';
        }
    }

    $html .= '</select>';

    return '<span class="wpcf7-form-control-wrap" data-name="' . esc_attr($tag->name) . '">' . $html . '</span>';
}

/**
 * Validate cho trường [lx_cf7_products*] nếu là bắt buộc
 */
add_filter('wpcf7_validate_lx_cf7_products', 'lx_cf7_products_validation_filter', 10, 2);
add_filter('wpcf7_validate_lx_cf7_products*', 'lx_cf7_products_validation_filter', 10, 2);
function lx_cf7_products_validation_filter($result, $tag) {
    if (!class_exists('WPCF7_FormTag')) {
        return $result;
    }

    $tag = new WPCF7_FormTag($tag);
    $name = $tag->name;
    $value = isset($_POST[$name]) ? $_POST[$name] : '';

    $is_empty = false;
    if (is_array($value)) {
        $filtered = array_filter($value);
        $is_empty = empty($filtered);
    } else {
        $is_empty = (trim((string)$value) === '');
    }

    if ($tag->is_required() && $is_empty) {
        $result->invalidate($tag, wpcf7_get_message('invalid_required'));
    }

    return $result;
}

/**
 * Shortcode thay thế [lx_cf7_products_select] để dùng ngoài CF7 hoặc linh hoạt
 */
add_shortcode('lx_cf7_products_select', 'lx_cf7_products_shortcode_handler');
function lx_cf7_products_shortcode_handler($atts) {
    if (!class_exists('WooCommerce')) {
        return '';
    }

    $a = shortcode_atts(array(
        'name'          => 'your-product',
        'id'            => '',
        'class'         => 'wpcf7-select lx_cf7_product_select',
        'category'      => '',
        'include'       => '',
        'ids'           => '',
        'first_option'  => '-- ' . __('Chọn sản phẩm', 'lx-landing') . ' --',
        'include_price' => 'yes',
        'orderby'       => 'title',
        'order'         => 'ASC',
        'default'       => 0,
    ), $atts);

    $default_id = intval($a['default']);
    if (!$default_id && is_singular('product')) {
        $default_id = get_the_ID();
    } elseif (!$default_id && isset($_GET['product_id'])) {
        $default_id = intval($_GET['product_id']);
    }

    $query_args = array(
        'post_type'      => 'product',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => $a['orderby'],
        'order'          => $a['order'],
    );

    $raw_include = !empty($a['include']) ? $a['include'] : $a['ids'];
    if (!empty($raw_include)) {
        $inc_arr = array_filter(array_map('intval', explode(',', $raw_include)));
        if (!empty($inc_arr)) {
            $query_args['post__in']       = $inc_arr;
            $query_args['orderby']        = 'post__in';
            $query_args['posts_per_page'] = count($inc_arr);
        }
    } elseif (!empty($a['category'])) {
        $query_args['tax_query'] = array(
            array(
                'taxonomy' => 'product_cat',
                'field'    => 'slug',
                'terms'    => explode(',', $a['category']),
            ),
        );
    }

    $products = get_posts($query_args);

    $html = '<select name="' . esc_attr($a['name']) . '" class="' . esc_attr($a['class']) . '"' . (!empty($a['id']) ? ' id="' . esc_attr($a['id']) . '"' : '') . '>';
    if (!empty($a['first_option'])) {
        $html .= '<option value="">' . esc_html($a['first_option']) . '</option>';
    }

    foreach ($products as $post) {
        $product = wc_get_product($post->ID);
        if (!$product) continue;

        $title = $product->get_name();
        $price_text = '';
        if ($a['include_price'] === 'yes' && $product->get_price() !== '') {
            if ($product->is_on_sale() && method_exists($product, 'get_sale_price') && $product->get_sale_price() !== '' && $product->get_regular_price() !== '') {
                $sale_fmt    = wp_strip_all_tags(wc_price($product->get_sale_price()));
                $regular_fmt = wp_strip_all_tags(wc_price($product->get_regular_price()));
                $price_text  = ' (' . $sale_fmt . ' - Giảm từ ' . $regular_fmt . ')';
            } else {
                $price_text  = ' (' . wp_strip_all_tags(wc_price($product->get_price())) . ')';
            }
        }

        $selected = ($default_id === $product->get_id()) ? ' selected="selected"' : '';
        $html .= '<option value="' . esc_attr($product->get_id()) . '" data-price="' . esc_attr($product->get_price()) . '"' . $selected . '>';
        $html .= esc_html($title . $price_text);
        $html .= '</option>';
    }

    $html .= '</select>';
    return $html;
}

/**
 * Thêm nút tạo thẻ [lx_cf7_products] vào thanh công cụ của Contact Form 7 Admin
 */
add_action('wpcf7_admin_init', 'lx_cf7_register_tag_generator', 55);
function lx_cf7_register_tag_generator() {
    if (function_exists('wpcf7_add_tag_generator')) {
        wpcf7_add_tag_generator(
            'lx_cf7_products',
            __('Sản phẩm WooCommerce', 'lx-landing'),
            'lx-cf7-tg-pane-products',
            'lx_cf7_tag_generator_products_pane'
        );
    }
}

function lx_cf7_tag_generator_products_pane($contact_form, $args = '') {
    $args = wp_parse_args($args, array());
    ?>
    <div class="control-box">
        <fieldset>
            <legend><?php echo esc_html(__('Tạo trường chọn sản phẩm WooCommerce tự động', 'lx-landing')); ?></legend>
            <table class="form-table">
                <tbody>
                    <tr>
                        <th scope="row"><?php echo esc_html(__('Kiểu trường', 'lx-landing')); ?></th>
                        <td>
                            <label><input type="checkbox" name="required" /> <?php echo esc_html(__('Bắt buộc chọn', 'lx-landing')); ?></label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="<?php echo esc_attr($args['content'] . '-layout'); ?>"><?php echo esc_html(__('Kiểu hiển thị (Layout)', 'lx-landing')); ?></label></th>
                        <td>
                            <select name="layout" class="option" id="<?php echo esc_attr($args['content'] . '-layout'); ?>">
                                <option value="checkbox_cards"><?php echo esc_html(__('Danh sách thẻ gọn (Chọn nhiều sản phẩm - Checkbox)', 'lx-landing')); ?></option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="<?php echo esc_attr($args['content'] . '-name'); ?>"><?php echo esc_html(__('Tên trường (Name)', 'lx-landing')); ?></label></th>
                        <td>
                            <input type="text" name="name" class="tg-name oneline" id="<?php echo esc_attr($args['content'] . '-name'); ?>" value="your-product" />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="<?php echo esc_attr($args['content'] . '-category'); ?>"><?php echo esc_html(__('Lọc theo danh mục (Slug)', 'lx-landing')); ?></label></th>
                        <td>
                            <input type="text" name="category" class="oneline option" id="<?php echo esc_attr($args['content'] . '-category'); ?>" placeholder="Để trống nếu lấy tất cả" />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="<?php echo esc_attr($args['content'] . '-first-option'); ?>"><?php echo esc_html(__('Nhãn tùy chọn đầu tiên', 'lx-landing')); ?></label></th>
                        <td>
                            <input type="text" name="first_option" class="oneline option" id="<?php echo esc_attr($args['content'] . '-first-option'); ?>" value="-- Chọn sản phẩm --" />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html(__('Hiển thị giá', 'lx-landing')); ?></th>
                        <td>
                            <label><input type="checkbox" name="no_price" class="option" value="no_price" /> <?php echo esc_html(__('Ẩn giá sản phẩm', 'lx-landing')); ?></label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="<?php echo esc_attr($args['content'] . '-id'); ?>"><?php echo esc_html(__('Thuộc tính ID', 'lx-landing')); ?></label></th>
                        <td>
                            <input type="text" name="id" class="idvalue oneline option" id="<?php echo esc_attr($args['content'] . '-id'); ?>" />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="<?php echo esc_attr($args['content'] . '-class'); ?>"><?php echo esc_html(__('Thuộc tính Class', 'lx-landing')); ?></label></th>
                        <td>
                            <input type="text" name="class" class="classvalue oneline option" id="<?php echo esc_attr($args['content'] . '-class'); ?>" />
                        </td>
                    </tr>
                </tbody>
            </table>
        </fieldset>
    </div>
    <div class="insert-box">
        <input type="text" name="lx_cf7_products" class="tag code" readonly="readonly" onfocus="this.select()" />
        <div class="submitbox">
            <input type="button" class="button button-primary insert-tag" value="<?php echo esc_attr(__('Chèn thẻ', 'contact-form-7')); ?>" />
        </div>
        <br class="clear" />
    </div>
    <?php
}

/**
 * 5. TỰ ĐỘNG TẠO ĐƠN HÀNG WOOCOMMERCE KHI GỬI FORM CONTACT FORM 7
 */
add_action('wpcf7_before_send_mail', 'lx_cf7_sales_create_order_from_form', 10, 3);
function lx_cf7_sales_create_order_from_form($contact_form, &$abort, $submission) {
    if (!class_exists('WooCommerce')) {
        return;
    }

    if (!$submission && class_exists('WPCF7_Submission')) {
        $submission = WPCF7_Submission::get_instance();
    }

    if (!$submission) {
        return;
    }

    $posted_data = $submission->get_posted_data();
    if (empty($posted_data) || !is_array($posted_data)) {
        return;
    }

    // 1. Tìm thông tin Sản phẩm đã chọn (hỗ trợ cả 1 sản phẩm lẫn nhiều sản phẩm)
    $consumed_keys         = array();
    $selected_products_raw = array();
    $product_keys = array(
        'lx_cf7_products', 'your-product', 'product', 'product_id', 
        'san-pham', 'san_pham', 'sanpham', 'chosen_product', 'select-product'
    );

    // A. Kiểm tra các key thông thường
    foreach ($product_keys as $k) {
        if (!empty($posted_data[$k])) {
            $val = $posted_data[$k];
            if (is_array($val)) {
                $selected_products_raw = array_merge($selected_products_raw, $val);
            } else {
                $selected_products_raw[] = $val;
            }
            $consumed_keys[] = $k;
            break;
        }
    }

    // B. Nếu chưa tìm thấy, kiểm tra xem có field nào từ lx_form không (bắt đầu bằng lx_field_)
    if (empty($selected_products_raw)) {
        foreach ($posted_data as $k => $val) {
            if (strpos($k, 'lx_field_') === 0 && !empty($val)) {
                $vals = is_array($val) ? $val : array($val);
                $is_product_field = false;
                foreach ($vals as $single_v) {
                    if (is_numeric($single_v) && intval($single_v) > 0 && get_post_type(intval($single_v)) === 'product') {
                        $is_product_field = true;
                        break;
                    }
                }
                if ($is_product_field) {
                    $selected_products_raw = array_merge($selected_products_raw, $vals);
                    $consumed_keys[] = $k;
                    break;
                }
            }
        }
    }

    // C. Phân tích các sản phẩm tìm được thành đối tượng WC_Product
    $products_to_add = array();
    foreach ($selected_products_raw as $raw_val) {
        $p = null;
        if (is_numeric($raw_val) && intval($raw_val) > 0) {
            $p = wc_get_product(intval($raw_val));
        } elseif (preg_match('/^\s*(\d+)/', (string)$raw_val, $m)) {
            $p = wc_get_product(intval($m[1]));
        } else {
            $found = get_posts(array(
                'post_type'   => 'product',
                'title'       => trim((string)$raw_val),
                'post_status' => 'publish',
                'numberposts' => 1,
            ));
            if (!empty($found)) {
                $p = wc_get_product($found[0]->ID);
            }
            if (!$p) {
                $sku_id = wc_get_product_id_by_sku(trim((string)$raw_val));
                if ($sku_id) {
                    $p = wc_get_product($sku_id);
                }
            }
        }
        if ($p instanceof WC_Product) {
            $products_to_add[] = $p;
        }
    }

    // D. Nếu vẫn chưa có sản phẩm, kiểm tra container post nếu gửi từ trang chi tiết sản phẩm
    if (empty($products_to_add) && !empty($_POST['_wpcf7_container_post'])) {
        $container_id = intval($_POST['_wpcf7_container_post']);
        if ($container_id > 0 && get_post_type($container_id) === 'product') {
            $p = wc_get_product($container_id);
            if ($p) {
                $products_to_add[] = $p;
            }
        }
    }

    // Nếu không xác định được sản phẩm nào, không tạo đơn hàng (để tránh tạo đơn rác cho form liên hệ chung)
    if (empty($products_to_add)) {
        return;
    }

    // 2. Tìm số lượng đặt mua
    $quantity = 1;
    $qty_keys = array('your-quantity', 'quantity', 'so-luong', 'so_luong', 'qty', 'number');
    foreach ($posted_data as $k => $val) {
        if (in_array($k, $consumed_keys)) continue;
        $k_clean = str_replace(array('lx_field_', '-', '_'), '', strtolower($k));
        if (in_array($k, $qty_keys) || strpos($k_clean, 'soluong') !== false || $k_clean === 'qty') {
            $raw_qty = is_array($val) ? reset($val) : $val;
            if (intval($raw_qty) > 0) {
                $quantity = intval($raw_qty);
                $consumed_keys[] = $k;
                break;
            }
        }
    }

    // 3. Tìm thông tin khách hàng (Họ tên, SĐT, Email, Địa chỉ)
    // Họ tên
    $customer_name = '';
    $name_keys = array('your-name', 'name', 'ho-ten', 'hoten', 'ho_ten', 'full-name', 'fullname', 'customer_name', 'billing_first_name');
    foreach ($posted_data as $k => $val) {
        if (in_array($k, $consumed_keys)) continue;
        $k_clean = str_replace(array('lx_field_', '-', '_'), '', strtolower($k));
        if (in_array($k, $name_keys) || strpos($k_clean, 'hovaten') !== false || strpos($k_clean, 'hoten') !== false || $k_clean === 'name' || $k_clean === 'fullname') {
            $customer_name = sanitize_text_field(is_array($val) ? reset($val) : $val);
            $consumed_keys[] = $k;
            break;
        }
    }

    // Số điện thoại
    $customer_phone = '';
    $phone_keys = array('your-phone', 'phone', 'so-dien-thoai', 'sdt', 'tel', 'your-tel', 'billing_phone');
    foreach ($posted_data as $k => $val) {
        if (in_array($k, $consumed_keys)) continue;
        $k_clean = str_replace(array('lx_field_', '-', '_'), '', strtolower($k));
        if (in_array($k, $phone_keys) || strpos($k_clean, 'sodienthoai') !== false || strpos($k_clean, 'phone') !== false || strpos($k_clean, 'tel') !== false || strpos($k_clean, 'sdt') !== false) {
            $customer_phone = sanitize_text_field(is_array($val) ? reset($val) : $val);
            $consumed_keys[] = $k;
            break;
        }
    }

    // Email
    $customer_email = '';
    $email_keys = array('your-email', 'email', 'mail', 'billing_email');
    foreach ($posted_data as $k => $val) {
        if (in_array($k, $consumed_keys)) continue;
        $k_clean = str_replace(array('lx_field_', '-', '_'), '', strtolower($k));
        if (in_array($k, $email_keys) || strpos($k_clean, 'email') !== false || $k_clean === 'mail') {
            $customer_email = sanitize_email(is_array($val) ? reset($val) : $val);
            $consumed_keys[] = $k;
            break;
        }
    }

    // Địa chỉ nhận hàng
    $customer_address = '';
    $address_keys = array('your-address', 'address', 'dia-chi', 'diachi', 'dia_chi', 'billing_address_1');
    foreach ($posted_data as $k => $val) {
        if (in_array($k, $consumed_keys)) continue;
        $k_clean = str_replace(array('lx_field_', '-', '_'), '', strtolower($k));
        if (in_array($k, $address_keys) || strpos($k_clean, 'diachi') !== false || strpos($k_clean, 'address') !== false) {
            $customer_address = sanitize_text_field(is_array($val) ? reset($val) : $val);
            $consumed_keys[] = $k;
            break;
        }
    }

    // 4. Gom tất cả các thông tin ở các field khác thành 1 message note
    $field_labels = array();
    if ($contact_form) {
        $cf7_id = $contact_form->id();
        $lx_forms = get_posts(array(
            'post_type'      => 'lx_form',
            'meta_key'       => 'lx_linked_cf7_id',
            'meta_value'     => $cf7_id,
            'posts_per_page' => 1,
            'post_status'    => 'any',
        ));
        if (!empty($lx_forms)) {
            $lx_fields = function_exists('get_field') ? get_field('lx_form_fields', $lx_forms[0]->ID) : array();
            if (!empty($lx_fields) && is_array($lx_fields)) {
                foreach ($lx_fields as $f) {
                    if (!empty($f['label'])) {
                        $slug = sanitize_title($f['label']);
                        $field_labels['lx_field_' . $slug] = $f['label'];
                    }
                }
            }
        }

        if (empty($field_labels)) {
            $tags = $contact_form->scan_form_tags();
            if (!empty($tags)) {
                foreach ($tags as $tag) {
                    if (!empty($tag->name) && !empty($tag->labels)) {
                        $field_labels[$tag->name] = reset($tag->labels);
                    }
                }
            }
        }
    }

    $ignored_keys = array('_wpcf7', 'cfdb7_status', 'g-recaptcha-response', 'lx_show_success_popup', 'lx_page_id');
    $other_notes  = array();
    $page_title   = '';
    $page_url     = '';

    foreach ($posted_data as $k => $val) {
        if (in_array($k, $consumed_keys)) {
            continue;
        }
        if (in_array($k, $ignored_keys)) {
            continue;
        }
        if (strpos($k, '_wpcf7') === 0 || strpos($k, '_') === 0) {
            continue;
        }

        if ($k === 'lx_page_title') {
            $page_title = is_array($val) ? reset($val) : $val;
            continue;
        }
        if ($k === 'lx_page_url') {
            $page_url = is_array($val) ? reset($val) : $val;
            continue;
        }

        $val_str = is_array($val) ? implode(', ', $val) : trim((string)$val);
        if ($val_str === '') {
            continue;
        }

        $label = isset($field_labels[$k]) ? $field_labels[$k] : '';
        if (empty($label)) {
            $clean_k = str_replace(array('lx_field_', 'your-'), '', $k);
            $clean_k = str_replace(array('-', '_'), ' ', $clean_k);
            $label = mb_convert_case($clean_k, MB_CASE_TITLE, "UTF-8");
        }

        $other_notes[] = $label . ': ' . $val_str;
    }

    // Xử lý tệp đính kèm nếu có
    if ($submission && method_exists($submission, 'uploaded_files')) {
        $uploaded = $submission->uploaded_files();
        if (!empty($uploaded) && is_array($uploaded)) {
            foreach ($uploaded as $f_key => $f_path) {
                if (empty($f_path)) continue;
                $file_name = is_array($f_path) ? basename(reset($f_path)) : basename($f_path);
                if (!empty($file_name)) {
                    $label = isset($field_labels[$f_key]) ? $field_labels[$f_key] : '';
                    if (empty($label)) {
                        $clean_k = str_replace(array('lx_field_', 'your-'), '', $f_key);
                        $clean_k = str_replace(array('-', '_'), ' ', $clean_k);
                        $label = mb_convert_case($clean_k, MB_CASE_TITLE, "UTF-8");
                    }
                    $other_notes[] = $label . ': ' . $file_name;
                }
            }
        }
    }

    if (!empty($page_title) || !empty($page_url)) {
        if (!empty($page_title) && !empty($page_url)) {
            $other_notes[] = __('Trang gửi:', 'lx-landing') . ' ' . $page_title . ' (' . $page_url . ')';
        } elseif (!empty($page_title)) {
            $other_notes[] = __('Trang gửi:', 'lx-landing') . ' ' . $page_title;
        } else {
            $other_notes[] = __('URL trang gửi:', 'lx-landing') . ' ' . $page_url;
        }
    }

    $message_note = implode("\n", $other_notes);

    // 5. Khởi tạo Đơn hàng WooCommerce
    try {
        $order = wc_create_order();
        if (!$order || is_wp_error($order)) {
            return;
        }

        // Thêm tất cả sản phẩm đã chọn vào đơn hàng
        foreach ($products_to_add as $prod) {
            $order->add_product($prod, $quantity);
        }

        // Thiết lập địa chỉ thanh toán và giao hàng
        $address = array(
            'first_name' => !empty($customer_name) ? $customer_name : __('Khách đăng ký form', 'lx-landing'),
            'phone'      => $customer_phone,
            'email'      => $customer_email,
            'address_1'  => $customer_address,
        );

        $order->set_address($address, 'billing');
        $order->set_address($address, 'shipping');

        // Thiết lập ghi chú của khách hàng từ message note đã gom
        if (!empty($message_note)) {
            $order->set_customer_note($message_note);
            $order->update_meta_data('_cf7_form_notes', $message_note);
        }

        // Tính toán tổng tiền
        $order->calculate_totals();

        // Lấy trạng thái mặc định được cấu hình trong Theme Settings
        $order_status = function_exists('get_field') ? get_field('lx_woo_cf7_order_status', 'option') : 'processing';
        if (empty($order_status)) {
            $order_status = 'processing';
        }

        $form_title = $contact_form ? $contact_form->title() : 'Contact Form 7';
        $form_id    = $contact_form ? $contact_form->id() : 0;

        // Lưu thông tin nguồn tạo đơn
        $order->set_created_via('contact_form_7');
        $order->update_meta_data('_cf7_form_id', $form_id);
        $order->update_meta_data('_cf7_form_title', $form_title);

        $order->add_order_note(sprintf(
            __('Đơn hàng được tạo tự động từ Contact Form 7: "%s" (ID Form: %d).', 'lx-landing'),
            $form_title,
            $form_id
        ));

        if (!empty($message_note)) {
            $order->add_order_note(__('Thông tin form gửi:', 'lx-landing') . "\n" . $message_note);
        }

        $order->update_status($order_status);
        $order->save();

        // Lưu mã submit và định dạng mã đơn hàng Book-CTF7-{id submit}
        $submit_id = $order->get_id();
        $order->update_meta_data('_cf7_submit_id', $submit_id);
        $order->update_meta_data('_cf7_order_number', 'Book-CTF7-' . $submit_id);
        $order->save();

        // Lưu order vào biến Global để hỗ trợ các thẻ Mail Tags
        $GLOBALS['lx_cf7_last_created_order'] = $order;

        // Tự động thay thế các thẻ đặc biệt trong nội dung Email CF7 nếu có
        if ($contact_form) {
            $mail = $contact_form->prop('mail');
            if (!empty($mail) && is_array($mail)) {
                $order_num_str   = (string)$order->get_order_number();
                $order_total_str = strip_tags(wc_price($order->get_total()));
                
                $items_desc = array();
                foreach ($products_to_add as $prod) {
                    $items_desc[] = $prod->get_name() . ' x ' . $quantity;
                }
                $order_items_str = implode(', ', $items_desc);

                $search_tags  = array('[order_id]', '[_order_id]', '[order_total]', '[_order_total]', '[order_product]', '[_order_product]');
                $replace_tags = array($order_num_str, $order_num_str, $order_total_str, $order_total_str, $order_items_str, $order_items_str);

                if (!empty($mail['body'])) {
                    $mail['body'] = str_replace($search_tags, $replace_tags, $mail['body']);
                }
                if (!empty($mail['subject'])) {
                    $mail['subject'] = str_replace($search_tags, $replace_tags, $mail['subject']);
                }
                $contact_form->set_properties(array('mail' => $mail));
            }
        }

    } catch (Exception $e) {
        if (function_exists('write_log')) {
            write_log('Error creating order from CF7: ' . $e->getMessage());
        }
    }
}

/**
 * 6. HỖ TRỢ CÁC THẺ SPECIAL MAIL TAGS CHO CONTACT FORM 7
 * Cho phép dùng [order_id], [order_total], [order_product], [order_link] trong cấu hình Email của CF7
 */
add_filter('wpcf7_special_mail_tags', 'lx_cf7_order_special_mail_tags', 10, 3);
function lx_cf7_order_special_mail_tags($output, $name, $html) {
    if (!isset($GLOBALS['lx_cf7_last_created_order'])) {
        return $output;
    }

    $order = $GLOBALS['lx_cf7_last_created_order'];
    if (!$order instanceof WC_Order) {
        return $output;
    }

    if ($name === 'order_id' || $name === '_order_id') {
        return $order->get_order_number();
    }
    if ($name === 'order_total' || $name === '_order_total') {
        return strip_tags(wc_price($order->get_total()));
    }
    if ($name === 'order_product' || $name === '_order_product') {
        $items = array();
        foreach ($order->get_items() as $item) {
            $items[] = $item->get_name() . ' x ' . $item->get_quantity();
        }
        return implode(', ', $items);
    }
    if ($name === 'order_link' || $name === '_order_link') {
        return admin_url('post.php?post=' . $order->get_id() . '&action=edit');
    }

    return $output;
}

/**
 * 7. ĐỊNH DẠNG TÊN ĐƠN HÀNG KHI ĐẶT QUA CONTACT FORM 7: Book-CTF7-{id submit}
 */
add_filter('woocommerce_order_number', 'lx_cf7_format_order_number', 10, 2);
function lx_cf7_format_order_number($order_number, $order) {
    if ($order && $order->get_created_via() === 'contact_form_7') {
        $custom = $order->get_meta('_cf7_order_number');
        if (!empty($custom)) {
            return $custom;
        }
        $submit_id = $order->get_meta('_cf7_submit_id');
        if (empty($submit_id)) {
            $submit_id = $order->get_id();
        }
        return 'Book-CTF7-' . $submit_id;
    }
    return $order_number;
}

// Hỗ trợ tìm kiếm đơn hàng theo mã Book-CTF7
add_filter('woocommerce_order_table_search_query_meta_keys', 'lx_cf7_order_search_meta_keys');
add_filter('woocommerce_shop_order_search_fields', 'lx_cf7_order_search_meta_keys');
function lx_cf7_order_search_meta_keys($keys) {
    if (!is_array($keys)) {
        $keys = array();
    }
    $keys[] = '_cf7_order_number';
    return $keys;
}

// Hiển thị chi tiết form tạo đơn trong trang chi tiết đơn hàng admin
add_action('woocommerce_admin_order_data_after_order_details', 'lx_cf7_display_order_source_details');
function lx_cf7_display_order_source_details($order) {
    if (!$order) {
        return;
    }
    $created_via = $order->get_created_via();
    if ($created_via === 'contact_form_7') {
        $form_title = $order->get_meta('_cf7_form_title');
        $form_id    = $order->get_meta('_cf7_form_id');
        $form_notes = $order->get_meta('_cf7_form_notes');
        ?>
        <p class="form-field form-field-wide" style="padding: 10px; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 6px; margin-top: 10px;">
            <strong style="color: #15803d;"><?php _e('Nguồn đơn:', 'lx-landing'); ?></strong>
            <span><?php _e('Tạo tự động từ Contact Form 7', 'lx-landing'); ?></span>
            <?php if (!empty($form_title)) : ?>
                <br><span style="font-size: 12px; color: #64748b;"><?php echo sprintf(__('Form: "%s" (ID: %d)', 'lx-landing'), esc_html($form_title), intval($form_id)); ?></span>
            <?php endif; ?>
            <?php if (!empty($form_notes)) : ?>
                <br><strong style="font-size: 12px; color: #15803d; display: inline-block; margin-top: 6px;"><?php _e('Thông tin bổ sung:', 'lx-landing'); ?></strong>
                <br><span style="font-size: 12px; color: #334155; white-space: pre-line;"><?php echo esc_html($form_notes); ?></span>
            <?php endif; ?>
        </p>
        <?php
    }
}
