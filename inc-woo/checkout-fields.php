<?php
/**
 * LX Kit Pro — WooCommerce Checkout Fields Manager (Zero ACF Dependency)
 *
 * Quản lý bật/tắt, bắt buộc/không bắt buộc các trường mặc định trên trang Thanh toán
 * và thêm/sửa/xóa các trường tùy chỉnh (Custom Checkout Fields).
 * Hoạt động độc lập trên mọi theme WooCommerce (Flatsome, Elementor, Underscores, LX Landing...).
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Helper đọc option của Checkout Fields (tương thích cả LX_Kit_Storage lẫn ACF legacy).
 */
function lx_kit_cf_get_opt($key, $default = null)
{
    if (function_exists('lx_kit_get_field')) {
        $val = lx_kit_get_field($key, 'option');
        if ($val !== null && $val !== '') {
            return $val;
        }
    }
    $opt = get_option('options_' . $key, null);
    if ($opt !== null && $opt !== '') {
        return $opt;
    }
    return $default;
}

/**
 * Đăng ký trang cấu hình "Trường Thanh Toán" dưới menu LX Kit Pro.
 */
add_action('lx_kit/init', 'lx_kit_register_checkout_fields_admin_page', 12);
function lx_kit_register_checkout_fields_admin_page()
{
    if (!function_exists('lx_kit_register_options_sub_page') || !function_exists('lx_kit_register_field_group')) {
        return;
    }

    lx_kit_register_options_sub_page([
        'page_title'  => __('Quản lý Trường Thanh Toán (Checkout Fields)', 'lx-landing'),
        'menu_title'  => __('Trường Thanh Toán', 'lx-landing'),
        'parent_slug' => 'lx-kit-pro',
        'menu_slug'   => 'lx-kit-woo-checkout-fields',
        'capability'  => 'manage_woocommerce',
        'position'    => 12,
    ]);

    $fields = [
        [
            'key'           => 'field_lx_woo_checkout_fields_enable',
            'label'         => __('Bật Quản lý Trường Thanh Toán', 'lx-landing'),
            'name'          => 'lx_woo_checkout_fields_enable',
            'type'          => 'true_false',
            'ui'            => 1,
            'ui_on_text'    => __('Bật', 'lx-landing'),
            'ui_off_text'   => __('Tắt', 'lx-landing'),
            'default_value' => 1,
            'instructions'  => __('Khi bật, cấu hình bên dưới sẽ áp dụng trực tiếp lên form Thanh toán (Checkout) của WooCommerce.', 'lx-landing'),
        ],
        [
            'key'           => 'field_lx_woo_checkout_tab_default',
            'label'         => __('1. Các trường mặc định', 'lx-landing'),
            'type'          => 'tab',
            'placement'     => 'top',
        ],
        [
            'key'           => 'field_lx_woo_checkout_show_first_name',
            'label'         => __('Hiển thị: Họ và tên', 'lx-landing'),
            'name'          => 'lx_woo_checkout_show_first_name',
            'type'          => 'true_false',
            'ui'            => 1,
            'default_value' => 1,
        ],
        [
            'key'               => 'field_lx_woo_checkout_required_first_name',
            'label'             => __('Bắt buộc: Họ và tên', 'lx-landing'),
            'name'              => 'lx_woo_checkout_required_first_name',
            'type'              => 'true_false',
            'ui'                => 1,
            'default_value'     => 1,
            'conditional_logic' => [[['field' => 'field_lx_woo_checkout_show_first_name', 'operator' => '==', 'value' => '1']]],
        ],
        [
            'key'           => 'field_lx_woo_checkout_show_phone',
            'label'         => __('Hiển thị: Số điện thoại', 'lx-landing'),
            'name'          => 'lx_woo_checkout_show_phone',
            'type'          => 'true_false',
            'ui'            => 1,
            'default_value' => 1,
        ],
        [
            'key'               => 'field_lx_woo_checkout_required_phone',
            'label'             => __('Bắt buộc: Số điện thoại', 'lx-landing'),
            'name'              => 'lx_woo_checkout_required_phone',
            'type'              => 'true_false',
            'ui'                => 1,
            'default_value'     => 1,
            'conditional_logic' => [[['field' => 'field_lx_woo_checkout_show_phone', 'operator' => '==', 'value' => '1']]],
        ],
        [
            'key'           => 'field_lx_woo_checkout_show_email',
            'label'         => __('Hiển thị: Địa chỉ Email', 'lx-landing'),
            'name'          => 'lx_woo_checkout_show_email',
            'type'          => 'true_false',
            'ui'            => 1,
            'default_value' => 1,
        ],
        [
            'key'               => 'field_lx_woo_checkout_required_email',
            'label'             => __('Bắt buộc: Địa chỉ Email', 'lx-landing'),
            'name'              => 'lx_woo_checkout_required_email',
            'type'              => 'true_false',
            'ui'                => 1,
            'default_value'     => 1,
            'conditional_logic' => [[['field' => 'field_lx_woo_checkout_show_email', 'operator' => '==', 'value' => '1']]],
        ],
        [
            'key'           => 'field_lx_woo_checkout_show_state',
            'label'         => __('Hiển thị: Tỉnh / Thành phố', 'lx-landing'),
            'name'          => 'lx_woo_checkout_show_state',
            'type'          => 'true_false',
            'ui'            => 1,
            'default_value' => 1,
        ],
        [
            'key'               => 'field_lx_woo_checkout_required_state',
            'label'             => __('Bắt buộc: Tỉnh / Thành phố', 'lx-landing'),
            'name'              => 'lx_woo_checkout_required_state',
            'type'              => 'true_false',
            'ui'                => 1,
            'default_value'     => 1,
            'conditional_logic' => [[['field' => 'field_lx_woo_checkout_show_state', 'operator' => '==', 'value' => '1']]],
        ],
        [
            'key'           => 'field_lx_woo_checkout_show_city',
            'label'         => __('Hiển thị: Xã / Phường', 'lx-landing'),
            'name'          => 'lx_woo_checkout_show_city',
            'type'          => 'true_false',
            'ui'            => 1,
            'default_value' => 1,
        ],
        [
            'key'               => 'field_lx_woo_checkout_required_city',
            'label'             => __('Bắt buộc: Xã / Phường', 'lx-landing'),
            'name'              => 'lx_woo_checkout_required_city',
            'type'              => 'true_false',
            'ui'                => 1,
            'default_value'     => 1,
            'conditional_logic' => [[['field' => 'field_lx_woo_checkout_show_city', 'operator' => '==', 'value' => '1']]],
        ],
        [
            'key'           => 'field_lx_woo_checkout_show_address_1',
            'label'         => __('Hiển thị: Địa chỉ cụ thể', 'lx-landing'),
            'name'          => 'lx_woo_checkout_show_address_1',
            'type'          => 'true_false',
            'ui'            => 1,
            'default_value' => 1,
        ],
        [
            'key'               => 'field_lx_woo_checkout_required_address_1',
            'label'             => __('Bắt buộc: Địa chỉ cụ thể', 'lx-landing'),
            'name'              => 'lx_woo_checkout_required_address_1',
            'type'              => 'true_false',
            'ui'                => 1,
            'default_value'     => 1,
            'conditional_logic' => [[['field' => 'field_lx_woo_checkout_show_address_1', 'operator' => '==', 'value' => '1']]],
        ],
        [
            'key'           => 'field_lx_woo_checkout_show_order_notes',
            'label'         => __('Hiển thị: Ghi chú đơn hàng', 'lx-landing'),
            'name'          => 'lx_woo_checkout_show_order_notes',
            'type'          => 'true_false',
            'ui'            => 1,
            'default_value' => 1,
        ],
        [
            'key'       => 'field_lx_woo_checkout_tab_custom',
            'label'     => __('2. Trường tùy chỉnh (Custom Fields)', 'lx-landing'),
            'type'      => 'tab',
            'placement' => 'top',
        ],
        [
            'key'          => 'field_lx_woo_custom_checkout_fields',
            'label'        => __('Danh sách trường bổ sung trên Checkout', 'lx-landing'),
            'name'         => 'lx_woo_custom_checkout_fields',
            'type'         => 'repeater',
            'button_label' => __('+ Thêm trường mới', 'lx-landing'),
            'instructions' => __('Các trường thêm tại đây sẽ hiển thị ở phần Thông tin thanh toán, lưu vào đơn hàng và hiện trong Chi tiết đơn hàng (Admin, Khách hàng, Email).', 'lx-landing'),
            'sub_fields'   => [
                [
                    'key'         => 'field_lx_cf_name',
                    'label'       => __('Mã trường (Key không dấu)', 'lx-landing'),
                    'name'        => 'name',
                    'type'        => 'text',
                    'placeholder' => 'vd: zalo_contact',
                    'required'    => 1,
                ],
                [
                    'key'         => 'field_lx_cf_label',
                    'label'       => __('Nhãn hiển thị (Label)', 'lx-landing'),
                    'name'        => 'label',
                    'type'        => 'text',
                    'placeholder' => 'vd: Số Zalo liên hệ',
                    'required'    => 1,
                ],
                [
                    'key'           => 'field_lx_cf_type',
                    'label'         => __('Loại trường', 'lx-landing'),
                    'name'          => 'type',
                    'type'          => 'select',
                    'default_value' => 'text',
                    'choices'       => [
                        'text'     => __('Văn bản ngắn (Text)', 'lx-landing'),
                        'textarea' => __('Văn bản dài (Textarea)', 'lx-landing'),
                        'tel'      => __('Số điện thoại (Tel)', 'lx-landing'),
                        'email'    => __('Email', 'lx-landing'),
                        'number'   => __('Số (Number)', 'lx-landing'),
                        'select'   => __('Danh sách chọn (Select)', 'lx-landing'),
                        'checkbox' => __('Hộp kiểm (Checkbox)', 'lx-landing'),
                    ],
                ],
                [
                    'key'         => 'field_lx_cf_placeholder',
                    'label'       => __('Gợi ý (Placeholder)', 'lx-landing'),
                    'name'        => 'placeholder',
                    'type'        => 'text',
                    'placeholder' => 'vd: Nhập số Zalo...',
                ],
                [
                    'key'               => 'field_lx_cf_options',
                    'label'             => __('Các lựa chọn (Mỗi dòng 1 giá trị - cho loại Select)', 'lx-landing'),
                    'name'              => 'options',
                    'type'              => 'textarea',
                    'rows'              => 3,
                    'conditional_logic' => [[['field' => 'field_lx_cf_type', 'operator' => '==', 'value' => 'select']]],
                ],
                [
                    'key'           => 'field_lx_cf_required',
                    'label'         => __('Bắt buộc nhập', 'lx-landing'),
                    'name'          => 'required',
                    'type'          => 'true_false',
                    'ui'            => 1,
                    'default_value' => 0,
                ],
            ],
        ],
    ];

    lx_kit_register_field_group([
        'key'      => 'group_lx_kit_woo_checkout_fields',
        'title'    => __('Quản lý Trường Thanh Toán (Checkout Fields)', 'lx-landing'),
        'location' => [[['param' => 'options_page', 'operator' => '==', 'value' => 'lx-kit-woo-checkout-fields']]],
        'fields'   => $fields,
    ]);
}

/**
 * Kiểm tra tính năng Quản lý Trường Thanh Toán có đang bật không.
 */
function lx_kit_cf_is_enabled()
{
    $enabled = lx_kit_cf_get_opt('lx_woo_checkout_fields_enable', 1);
    return !empty($enabled);
}

/**
 * Áp dụng cấu hình trường Checkout lên WooCommerce.
 */
add_filter('woocommerce_checkout_fields', 'lx_kit_cf_apply_checkout_fields', 99998);
function lx_kit_cf_apply_checkout_fields($fields)
{
    if (!lx_kit_cf_is_enabled()) {
        return $fields;
    }

    $show_first_name = (bool) lx_kit_cf_get_opt('lx_woo_checkout_show_first_name', 1);
    $req_first_name  = (bool) lx_kit_cf_get_opt('lx_woo_checkout_required_first_name', 1);

    $show_phone      = (bool) lx_kit_cf_get_opt('lx_woo_checkout_show_phone', 1);
    $req_phone       = (bool) lx_kit_cf_get_opt('lx_woo_checkout_required_phone', 1);

    $show_email      = (bool) lx_kit_cf_get_opt('lx_woo_checkout_show_email', 1);
    $req_email       = (bool) lx_kit_cf_get_opt('lx_woo_checkout_required_email', 1);

    $show_state      = (bool) lx_kit_cf_get_opt('lx_woo_checkout_show_state', 1);
    $req_state       = (bool) lx_kit_cf_get_opt('lx_woo_checkout_required_state', 1);

    $show_city       = (bool) lx_kit_cf_get_opt('lx_woo_checkout_show_city', 1);
    $req_city        = (bool) lx_kit_cf_get_opt('lx_woo_checkout_required_city', 1);

    $show_address_1  = (bool) lx_kit_cf_get_opt('lx_woo_checkout_show_address_1', 1);
    $req_address_1   = (bool) lx_kit_cf_get_opt('lx_woo_checkout_required_address_1', 1);

    $show_notes      = (bool) lx_kit_cf_get_opt('lx_woo_checkout_show_order_notes', 1);

    if ($show_first_name && isset($fields['billing']['billing_first_name'])) {
        $fields['billing']['billing_first_name']['label']       = __('Họ và tên', 'lx-landing');
        $fields['billing']['billing_first_name']['placeholder'] = __('Nhập họ và tên', 'lx-landing');
        $fields['billing']['billing_first_name']['class']       = ['form-row-wide'];
        $fields['billing']['billing_first_name']['priority']    = 10;
        $fields['billing']['billing_first_name']['required']    = $req_first_name;
    } else {
        unset($fields['billing']['billing_first_name']);
    }
    unset($fields['billing']['billing_last_name'], $fields['billing']['billing_company']);

    if ($show_phone && isset($fields['billing']['billing_phone'])) {
        $fields['billing']['billing_phone']['label']       = __('Số điện thoại', 'lx-landing');
        $fields['billing']['billing_phone']['placeholder'] = __('Nhập số điện thoại', 'lx-landing');
        $fields['billing']['billing_phone']['class']       = ['form-row-wide'];
        $fields['billing']['billing_phone']['priority']    = 20;
        $fields['billing']['billing_phone']['required']    = $req_phone;
    } else {
        unset($fields['billing']['billing_phone']);
    }

    if ($show_email && isset($fields['billing']['billing_email'])) {
        $fields['billing']['billing_email']['label']       = __('Địa chỉ email', 'lx-landing');
        $fields['billing']['billing_email']['placeholder'] = __('Nhập địa chỉ email', 'lx-landing');
        $fields['billing']['billing_email']['class']       = ['form-row-wide'];
        $fields['billing']['billing_email']['priority']    = 30;
        $fields['billing']['billing_email']['required']    = $req_email;
    } else {
        unset($fields['billing']['billing_email']);
    }

    if ($show_state) {
        if (isset($fields['billing']['billing_state'])) {
            $fields['billing']['billing_state']['required'] = $req_state;
        }
    } else {
        unset($fields['billing']['billing_state']);
    }

    if ($show_city) {
        if (isset($fields['billing']['billing_city'])) {
            $fields['billing']['billing_city']['required'] = $req_city;
        }
    } else {
        unset($fields['billing']['billing_city']);
    }

    if ($show_address_1 && isset($fields['billing']['billing_address_1'])) {
        $fields['billing']['billing_address_1']['required'] = $req_address_1;
    } else {
        unset($fields['billing']['billing_address_1']);
    }

    if (!$show_notes && isset($fields['order']['order_comments'])) {
        unset($fields['order']['order_comments']);
    }

    // Thêm Custom Checkout Fields
    $custom_fields = lx_kit_cf_get_opt('lx_woo_custom_checkout_fields', []);
    if (is_array($custom_fields) && !empty($custom_fields)) {
        $priority = 80;
        foreach ($custom_fields as $cf) {
            if (empty($cf['name'])) {
                continue;
            }
            $clean_name = sanitize_title($cf['name']);
            $field_key  = (strpos($clean_name, 'billing_') === 0) ? $clean_name : 'billing_lx_cf_' . $clean_name;
            $type       = !empty($cf['type']) ? sanitize_key($cf['type']) : 'text';

            $field_data = [
                'type'        => $type,
                'label'       => !empty($cf['label']) ? esc_html($cf['label']) : '',
                'placeholder' => !empty($cf['placeholder']) ? esc_html($cf['placeholder']) : '',
                'required'    => !empty($cf['required']),
                'class'       => ['form-row-wide'],
                'priority'    => $priority++,
            ];

            if ($type === 'select' && !empty($cf['options'])) {
                $lines   = explode("\n", str_replace("\r", '', (string) $cf['options']));
                $choices = ['' => __('Chọn...', 'lx-landing')];
                foreach ($lines as $line) {
                    $line = trim($line);
                    if ($line !== '') {
                        $choices[$line] = $line;
                    }
                }
                $field_data['options'] = $choices;
            }

            $fields['billing'][$field_key] = $field_data;
        }
    }

    return $fields;
}

add_filter('woocommerce_enable_order_notes_field', 'lx_kit_cf_toggle_order_notes', 999);
function lx_kit_cf_toggle_order_notes($enabled)
{
    if (!lx_kit_cf_is_enabled()) {
        return $enabled;
    }
    return (bool) lx_kit_cf_get_opt('lx_woo_checkout_show_order_notes', 1);
}

/**
 * Đồng bộ option WooCommerce Checkout Phone (hỗ trợ cả Checkout Block & Classic).
 */
add_filter('pre_option_woocommerce_checkout_phone_field', 'lx_kit_cf_sync_wc_phone_option', 999);
function lx_kit_cf_sync_wc_phone_option($pre)
{
    if (!lx_kit_cf_is_enabled()) {
        return $pre;
    }
    $show_phone = (bool) lx_kit_cf_get_opt('lx_woo_checkout_show_phone', 1);
    if (!$show_phone) {
        return 'hidden';
    }
    $req_phone = (bool) lx_kit_cf_get_opt('lx_woo_checkout_required_phone', 1);
    return $req_phone ? 'required' : 'optional';
}

/**
 * Đồng bộ required/label cho billing_phone trên cả woocommerce_billing_fields.
 */
add_filter('woocommerce_billing_fields', 'lx_kit_cf_sync_billing_fields', 99998, 2);
function lx_kit_cf_sync_billing_fields($fields, $country = '')
{
    if (!lx_kit_cf_is_enabled()) {
        return $fields;
    }
    $show_phone = (bool) lx_kit_cf_get_opt('lx_woo_checkout_show_phone', 1);
    $req_phone  = (bool) lx_kit_cf_get_opt('lx_woo_checkout_required_phone', 1);

    if ($show_phone && isset($fields['billing_phone'])) {
        $fields['billing_phone']['label']       = __('Số điện thoại', 'lx-landing');
        $fields['billing_phone']['placeholder'] = __('Nhập số điện thoại', 'lx-landing');
        $fields['billing_phone']['required']    = $req_phone;
    } elseif (!$show_phone) {
        unset($fields['billing_phone']);
    }

    return $fields;
}

/**
 * Lưu giá trị các trường tùy chỉnh vào Order Meta khi đặt hàng.
 */
add_action('woocommerce_checkout_update_order_meta', 'lx_kit_cf_save_custom_fields', 20, 2);
function lx_kit_cf_save_custom_fields($order_id, $data = [])
{
    if (function_exists('lx_save_custom_checkout_fields')) {
        return; // Theme LX Landing đã xử lý
    }
    if (!lx_kit_cf_is_enabled()) {
        return;
    }
    $order = wc_get_order($order_id);
    if (!$order) {
        return;
    }
    $custom_fields = lx_kit_cf_get_opt('lx_woo_custom_checkout_fields', []);
    if (!is_array($custom_fields) || empty($custom_fields)) {
        return;
    }
    foreach ($custom_fields as $cf) {
        if (empty($cf['name'])) {
            continue;
        }
        $clean_name = sanitize_title($cf['name']);
        $field_key  = (strpos($clean_name, 'billing_') === 0) ? $clean_name : 'billing_lx_cf_' . $clean_name;
        if (isset($_POST[$field_key])) {
            $order->update_meta_data('_' . $field_key, sanitize_text_field(wp_unslash($_POST[$field_key])));
        } elseif (!empty($cf['type']) && $cf['type'] === 'checkbox') {
            $order->update_meta_data('_' . $field_key, '0');
        }
    }
    $order->save();
}

/**
 * Hiển thị Custom Checkout Fields trong Admin Order, Chi tiết đơn hàng & Email.
 */
add_action('woocommerce_admin_order_data_after_billing_address', 'lx_kit_cf_display_admin_order', 12, 1);
function lx_kit_cf_display_admin_order($order)
{
    if (function_exists('lx_display_custom_checkout_fields_admin')) {
        return;
    }
    if (!$order instanceof WC_Order) {
        return;
    }
    $custom_fields = lx_kit_cf_get_opt('lx_woo_custom_checkout_fields', []);
    if (!is_array($custom_fields) || empty($custom_fields)) {
        return;
    }
    $rows = [];
    foreach ($custom_fields as $cf) {
        if (empty($cf['name'])) {
            continue;
        }
        $clean_name = sanitize_title($cf['name']);
        $field_key  = (strpos($clean_name, 'billing_') === 0) ? $clean_name : 'billing_lx_cf_' . $clean_name;
        $val        = $order->get_meta('_' . $field_key);
        if ($val !== '') {
            $display = (!empty($cf['type']) && $cf['type'] === 'checkbox')
                ? ($val === '1' ? __('Có', 'lx-landing') : __('Không', 'lx-landing'))
                : $val;
            $rows[] = ['label' => $cf['label'] ?? $clean_name, 'value' => $display];
        }
    }
    if (empty($rows)) {
        return;
    }
    echo '<div style="margin-top:16px;border-top:1px solid #eee;padding-top:12px;">';
    echo '<h3 style="margin:0 0 8px;color:#0d6efd;">' . esc_html__('Thông tin bổ sung', 'lx-landing') . '</h3><p>';
    foreach ($rows as $r) {
        echo '<strong>' . esc_html($r['label']) . ':</strong> ' . esc_html($r['value']) . '<br>';
    }
    echo '</p></div>';
}

add_action('woocommerce_order_details_after_customer_details', 'lx_kit_cf_display_order_details', 12, 1);
function lx_kit_cf_display_order_details($order)
{
    if (function_exists('lx_display_custom_checkout_fields_order_details')) {
        return;
    }
    if (!$order instanceof WC_Order) {
        return;
    }
    $custom_fields = lx_kit_cf_get_opt('lx_woo_custom_checkout_fields', []);
    if (!is_array($custom_fields) || empty($custom_fields)) {
        return;
    }
    $rows = [];
    foreach ($custom_fields as $cf) {
        if (empty($cf['name'])) {
            continue;
        }
        $clean_name = sanitize_title($cf['name']);
        $field_key  = (strpos($clean_name, 'billing_') === 0) ? $clean_name : 'billing_lx_cf_' . $clean_name;
        $val        = $order->get_meta('_' . $field_key);
        if ($val !== '') {
            $display = (!empty($cf['type']) && $cf['type'] === 'checkbox')
                ? ($val === '1' ? __('Có', 'lx-landing') : __('Không', 'lx-landing'))
                : $val;
            $rows[] = ['label' => $cf['label'] ?? $clean_name, 'value' => $display];
        }
    }
    if (empty($rows)) {
        return;
    }
    echo '<section style="margin:24px 0;padding:18px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc;">';
    echo '<h2 style="margin:0 0 12px;font-size:17px;">' . esc_html__('Thông tin bổ sung', 'lx-landing') . '</h2>';
    echo '<table class="shop_table" style="width:100%;margin:0;"><tbody>';
    foreach ($rows as $r) {
        echo '<tr><th style="width:35%;text-align:left;">' . esc_html($r['label']) . '</th><td>' . esc_html($r['value']) . '</td></tr>';
    }
    echo '</tbody></table></section>';
}
