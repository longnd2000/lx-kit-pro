<?php
/**
 * LX Kit Pro — Vietnam 3-Level Address (Tỉnh/Thành phố -> Quận/Huyện -> Xã/Phường -> Địa chỉ cụ thể)
 *
 * Tự động kích hoạt khi bật GHTK để khớp 100% chuẩn địa chỉ 3 cấp của API GHTK.
 * Khi GHTK tắt, hệ thống vẫn dùng vn-address-2level.php như cũ.
 *
 * Ánh xạ trường WooCommerce:
 * - state      = Tỉnh / Thành phố (63 tỉnh/thành)
 * - city       = Quận / Huyện
 * - lx_ward    = Xã / Phường (meta: _billing_lx_ward / _shipping_lx_ward)
 * - address_1  = Địa chỉ cụ thể (số nhà, tên đường...)
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('lx_kit_is_3level_address_active')) {
    /**
     * Kiểm tra chế độ địa chỉ 3 cấp (khi bật GHTK) có đang hoạt động không.
     *
     * @return bool
     */
    function lx_kit_is_3level_address_active()
    {
        return !empty(get_option('options_lx_woo_ghtk_enable', 0));
    }
}

/**
 * Chuẩn hóa tên tỉnh/TP (bỏ tiền tố "Thành phố ", "TP.", "Tỉnh ") để so khớp chéo
 * giữa danh mục 3 cấp ("Thành phố Hà Nội") và 2 cấp ("Hà Nội").
 *
 * @param string $name
 * @return string
 */
function lx_kit_vn3_normalize_province($name)
{
    $n = mb_strtolower(trim((string) $name), 'UTF-8');
    $n = preg_replace('/^(thành phố|tp\.?|tỉnh)\s+/u', '', $n);
    $aliases = [
        'ha noi'          => 'hà nội',
        'ho chi minh'     => 'hồ chí minh',
        'hcm'             => 'hồ chí minh',
        'hai phong'       => 'hải phòng',
        'da nang'         => 'đà nẵng',
        'can tho'         => 'cần thơ',
        'hue'             => 'thừa thiên huế',
        'thua thien hue'  => 'thừa thiên huế',
    ];
    return $aliases[$n] ?? $n;
}

/**
 * Đọc danh sách 63 Tỉnh/Thành phố từ province-3level.json (cached).
 *
 * @return array{options: array<string, string>, map: array<string, string>}
 */
function lx_kit_vn3_get_provinces_data()
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $options = ['' => __('Chọn Tỉnh, thành phố...', 'lx-landing')];
    $map     = [];

    $file = LX_KIT_WOO_PATH . 'json/province-3level.json';
    if (file_exists($file)) {
        $items = json_decode((string) file_get_contents($file), true);
        if (is_array($items)) {
            foreach ($items as $p) {
                if (!empty($p['name']) && isset($p['code'])) {
                    $options[$p['name']] = $p['name'];
                    $map[$p['name']]     = (string) $p['code'];
                }
            }
        }
    }

    $cache = ['options' => $options, 'map' => $map];
    return $cache;
}

/**
 * Đọc toàn bộ cây hành chính 3 cấp từ vn-3level.json (cached trong request).
 *
 * @return array
 */
function lx_kit_vn3_get_full_data()
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $file = LX_KIT_WOO_PATH . 'json/vn-3level.json';
    if (!file_exists($file)) {
        $cache = [];
        return $cache;
    }
    $decoded = json_decode((string) file_get_contents($file), true);
    $cache   = is_array($decoded) ? $decoded : [];
    return $cache;
}

/**
 * Tìm code tỉnh/TP theo tên (chấp nhận cả tên rút gọn lẫn tên đầy đủ).
 *
 * @param string $province_name
 * @return string
 */
function lx_kit_vn3_find_province_code($province_name)
{
    $pdata = lx_kit_vn3_get_provinces_data();
    if (isset($pdata['map'][$province_name])) {
        return $pdata['map'][$province_name];
    }
    $norm = lx_kit_vn3_normalize_province($province_name);
    if ($norm === '') {
        return '';
    }
    foreach ($pdata['map'] as $name => $code) {
        if (lx_kit_vn3_normalize_province($name) === $norm) {
            return $code;
        }
    }
    return '';
}

/**
 * Lấy danh sách Quận/Huyện theo Tỉnh/TP (cho Admin dropdown & server validation).
 *
 * @param string $province_name
 * @return array<string, string>
 */
function lx_kit_vn3_get_districts_for_province($province_name)
{
    $choices = ['' => __('Chọn Quận, huyện...', 'lx-landing')];
    $code    = lx_kit_vn3_find_province_code($province_name);
    if ($code === '') {
        return $choices;
    }
    $full = lx_kit_vn3_get_full_data();
    if (!empty($full[$code]['districts']) && is_array($full[$code]['districts'])) {
        foreach ($full[$code]['districts'] as $d) {
            if (!empty($d['name'])) {
                $choices[$d['name']] = $d['name'];
            }
        }
    }
    return $choices;
}

/**
 * Lấy danh sách Xã/Phường theo Tỉnh/TP và Quận/Huyện.
 *
 * @param string $province_name
 * @param string $district_name
 * @return array<string, string>
 */
function lx_kit_vn3_get_wards_for_district($province_name, $district_name)
{
    $choices = ['' => __('Chọn Xã, phường...', 'lx-landing')];
    $p_code  = lx_kit_vn3_find_province_code($province_name);
    if ($p_code === '' || trim((string) $district_name) === '') {
        return $choices;
    }
    $full = lx_kit_vn3_get_full_data();
    if (empty($full[$p_code]['districts']) || !is_array($full[$p_code]['districts'])) {
        return $choices;
    }
    $target = mb_strtolower(trim((string) $district_name), 'UTF-8');
    foreach ($full[$p_code]['districts'] as $d) {
        if (!empty($d['name']) && mb_strtolower(trim((string) $d['name']), 'UTF-8') === $target) {
            if (!empty($d['wards']) && is_array($d['wards'])) {
                foreach ($d['wards'] as $w) {
                    if (!empty($w['name'])) {
                        $choices[$w['name']] = $w['name'];
                    }
                }
            }
            break;
        }
    }
    return $choices;
}

/**
 * Khởi tạo hook địa chỉ 3 cấp khi GHTK được bật.
 */
function lx_kit_vn3_bootstrap()
{
    if (!lx_kit_is_3level_address_active()) {
        return;
    }

    add_filter('woocommerce_states', 'lx_kit_vn3_override_wc_states', 100001);
    add_filter('woocommerce_get_country_locale', 'lx_kit_vn3_override_country_locale', 100001);
    add_filter('woocommerce_default_address_fields', 'lx_kit_vn3_default_address_fields', 100001);
    add_filter('woocommerce_checkout_fields', 'lx_kit_vn3_checkout_fields', 100001);
    add_filter('woocommerce_countries_allowed_countries', 'lx_kit_vn3_lock_allowed_countries', 100001);
    add_filter('woocommerce_countries_shipping_countries', 'lx_kit_vn3_lock_allowed_countries', 100001);
    add_filter('default_checkout_billing_country', 'lx_kit_vn3_default_country', 100001);
    add_filter('default_checkout_shipping_country', 'lx_kit_vn3_default_country', 100001);
    add_filter('woocommerce_checkout_posted_data', 'lx_kit_vn3_force_posted_country', 100001);

    // Đồng bộ Xã/Phường vào session, package hash và order meta
    add_action('woocommerce_checkout_update_order_review', 'lx_kit_vn3_sync_ward_session', 5);
    add_filter('woocommerce_cart_shipping_packages', 'lx_kit_vn3_append_ward_to_packages', 10);
    add_action('woocommerce_checkout_create_order', 'lx_kit_vn3_save_order_ward', 15, 2);
    add_action('woocommerce_checkout_update_user_meta', 'lx_kit_vn3_save_checkout_user_ward', 15, 2);
    add_action('woocommerce_customer_save_address', 'lx_kit_vn3_save_account_ward', 15, 2);

    // Hiển thị Xã/Phường trong địa chỉ đã format & Admin Order
    add_filter('woocommerce_order_formatted_billing_address', 'lx_kit_vn3_format_order_billing_address', 20, 2);
    add_filter('woocommerce_order_formatted_shipping_address', 'lx_kit_vn3_format_order_shipping_address', 20, 2);

    // JS liên kết Tỉnh/TP -> Quận/Huyện -> Xã/Phường
    add_action('wp_footer', 'lx_kit_vn3_address_cascade_script', 98);
}
add_action('plugins_loaded', 'lx_kit_vn3_bootstrap', 25);
// Đảm bảo vẫn chạy nếu file được require sau plugins_loaded (trong after_setup_theme)
if (did_action('plugins_loaded')) {
    lx_kit_vn3_bootstrap();
}

function lx_kit_vn3_override_wc_states($states)
{
    $data      = lx_kit_vn3_get_provinces_data();
    $vn_states = $data['options'];
    unset($vn_states['']);
    if (!empty($vn_states)) {
        $states['VN'] = $vn_states;
    }
    return $states;
}

function lx_kit_vn3_override_country_locale($locale)
{
    if (!is_array($locale)) {
        $locale = [];
    }
    if (!isset($locale['VN']) || !is_array($locale['VN'])) {
        $locale['VN'] = [];
    }

    $locale['VN']['state'] = [
        'required' => true,
        'hidden'   => false,
        'label'    => __('Tỉnh, thành phố', 'lx-landing'),
        'priority' => 40,
    ];
    $locale['VN']['city'] = [
        'required' => true,
        'hidden'   => false,
        'label'    => __('Quận, huyện', 'lx-landing'),
        'priority' => 50,
    ];
    $locale['VN']['lx_ward'] = [
        'required' => true,
        'hidden'   => false,
        'label'    => __('Xã, phường', 'lx-landing'),
        'priority' => 55,
    ];
    $locale['VN']['address_1'] = [
        'required' => true,
        'hidden'   => false,
        'label'    => __('Địa chỉ cụ thể', 'lx-landing'),
        'priority' => 60,
    ];
    $locale['VN']['address_2'] = [
        'required' => false,
        'hidden'   => true,
    ];
    $locale['VN']['postcode'] = [
        'required' => false,
        'hidden'   => true,
    ];

    return $locale;
}

function lx_kit_vn3_default_address_fields($fields)
{
    $data = lx_kit_vn3_get_provinces_data();

    if (isset($fields['state'])) {
        $fields['state']['type']        = 'select';
        $fields['state']['options']     = $data['options'];
        $fields['state']['label']       = __('Tỉnh, thành phố', 'lx-landing');
        $fields['state']['placeholder'] = __('Chọn Tỉnh, thành phố...', 'lx-landing');
        $fields['state']['required']    = true;
        $fields['state']['priority']    = 40;
        $fields['state']['class']       = ['form-row-wide', 'address-field', 'update_totals_on_change'];
    }

    if (isset($fields['city'])) {
        $fields['city']['type']        = 'select';
        $fields['city']['options']     = ['' => __('Chọn Quận, huyện...', 'lx-landing')];
        $fields['city']['label']       = __('Quận, huyện', 'lx-landing');
        $fields['city']['placeholder'] = __('Chọn Quận, huyện...', 'lx-landing');
        $fields['city']['required']    = true;
        $fields['city']['priority']    = 50;
        $fields['city']['class']       = ['form-row-wide', 'address-field', 'update_totals_on_change'];
    }

    $fields['lx_ward'] = [
        'type'        => 'select',
        'options'     => ['' => __('Chọn Xã, phường...', 'lx-landing')],
        'label'       => __('Xã, phường', 'lx-landing'),
        'placeholder' => __('Chọn Xã, phường...', 'lx-landing'),
        'required'    => true,
        'priority'    => 55,
        'class'       => ['form-row-wide', 'address-field', 'update_totals_on_change'],
    ];

    if (isset($fields['address_1'])) {
        $fields['address_1']['label']       = __('Địa chỉ cụ thể', 'lx-landing');
        $fields['address_1']['placeholder'] = __('Số nhà, tên đường, tòa nhà...', 'lx-landing');
        $fields['address_1']['required']    = true;
        $fields['address_1']['priority']    = 60;
        $fields['address_1']['class']       = ['form-row-wide', 'address-field', 'update_totals_on_change'];
    }

    unset($fields['address_2'], $fields['postcode']);

    return $fields;
}

function lx_kit_vn3_checkout_fields($fields)
{
    $data = lx_kit_vn3_get_provinces_data();

    foreach (['billing', 'shipping'] as $section) {
        if (empty($fields[$section]) || !is_array($fields[$section])) {
            continue;
        }

        if (!isset($fields[$section][$section . '_state']) || !is_array($fields[$section][$section . '_state'])) {
            $fields[$section][$section . '_state'] = [];
        }
        $fields[$section][$section . '_state']['type']        = 'select';
        $fields[$section][$section . '_state']['options']     = $data['options'];
        $fields[$section][$section . '_state']['label']       = __('Tỉnh, thành phố', 'lx-landing');
        $fields[$section][$section . '_state']['placeholder'] = __('Chọn Tỉnh, thành phố...', 'lx-landing');
        $fields[$section][$section . '_state']['required']    = true;
        $fields[$section][$section . '_state']['priority']    = 40;
        $fields[$section][$section . '_state']['class']       = ['form-row-wide', 'address-field', 'update_totals_on_change'];

        if (!isset($fields[$section][$section . '_city']) || !is_array($fields[$section][$section . '_city'])) {
            $fields[$section][$section . '_city'] = [];
        }
        $fields[$section][$section . '_city']['type']        = 'select';
        $fields[$section][$section . '_city']['options']     = ['' => __('Chọn Quận, huyện...', 'lx-landing')];
        $fields[$section][$section . '_city']['label']       = __('Quận, huyện', 'lx-landing');
        $fields[$section][$section . '_city']['placeholder'] = __('Chọn Quận, huyện...', 'lx-landing');
        $fields[$section][$section . '_city']['required']    = true;
        $fields[$section][$section . '_city']['priority']    = 50;
        $fields[$section][$section . '_city']['class']       = ['form-row-wide', 'address-field', 'update_totals_on_change'];

        $fields[$section][$section . '_lx_ward'] = [
            'type'        => 'select',
            'options'     => ['' => __('Chọn Xã, phường...', 'lx-landing')],
            'label'       => __('Xã, phường', 'lx-landing'),
            'placeholder' => __('Chọn Xã, phường...', 'lx-landing'),
            'required'    => true,
            'priority'    => 55,
            'class'       => ['form-row-wide', 'address-field', 'update_totals_on_change'],
        ];

        if (isset($fields[$section][$section . '_address_1'])) {
            $fields[$section][$section . '_address_1']['label']       = __('Địa chỉ cụ thể', 'lx-landing');
            $fields[$section][$section . '_address_1']['placeholder'] = __('Số nhà, tên đường, tòa nhà...', 'lx-landing');
            $fields[$section][$section . '_address_1']['required']    = true;
            $fields[$section][$section . '_address_1']['priority']    = 60;
            $fields[$section][$section . '_address_1']['class']       = ['form-row-wide', 'address-field', 'update_totals_on_change'];
        }

        unset($fields[$section][$section . '_address_2'], $fields[$section][$section . '_postcode']);
    }

    return $fields;
}

function lx_kit_vn3_lock_allowed_countries($countries)
{
    return ['VN' => __('Việt Nam', 'lx-landing')];
}

function lx_kit_vn3_default_country($country)
{
    return 'VN';
}

function lx_kit_vn3_force_posted_country($data)
{
    if (is_array($data)) {
        $data['billing_country'] = 'VN';
        if (isset($data['shipping_country'])) {
            $data['shipping_country'] = 'VN';
        }
    }
    return $data;
}

/**
 * Đồng bộ Xã/Phường từ AJAX update_order_review vào WC Session để GHTK & Grab đọc đúng ward.
 */
function lx_kit_vn3_sync_ward_session($post_data_raw)
{
    if (!function_exists('WC') || !WC()->session) {
        return;
    }
    $parsed = [];
    if (is_string($post_data_raw) && $post_data_raw !== '') {
        parse_str($post_data_raw, $parsed);
    }
    $use_shipping = !empty($parsed['ship_to_different_address']);
    $billing_ward = isset($parsed['billing_lx_ward']) ? sanitize_text_field($parsed['billing_lx_ward']) : '';
    $shipping_ward = isset($parsed['shipping_lx_ward']) ? sanitize_text_field($parsed['shipping_lx_ward']) : '';
    $active_ward = $use_shipping ? ($shipping_ward !== '' ? $shipping_ward : $billing_ward) : $billing_ward;

    WC()->session->set('lx_billing_ward', $billing_ward);
    WC()->session->set('lx_shipping_ward', $shipping_ward);
    WC()->session->set('lx_active_ward', $active_ward);
}

/**
 * Đính kèm ward vào shipping package để WooCommerce tự tính lại phí khi khách đổi Xã/Phường.
 */
function lx_kit_vn3_append_ward_to_packages($packages)
{
    if (!is_array($packages)) {
        return $packages;
    }
    $ward = '';
    if (function_exists('WC') && WC()->session) {
        $ward = (string) WC()->session->get('lx_active_ward', '');
    }
    if ($ward === '' && is_user_logged_in()) {
        $uid  = get_current_user_id();
        $ward = (string) (get_user_meta($uid, 'shipping_lx_ward', true) ?: get_user_meta($uid, 'billing_lx_ward', true));
    }
    foreach ($packages as $i => $pkg) {
        $packages[$i]['destination']['lx_ward'] = $ward;
    }
    return $packages;
}

/**
 * Lưu Xã/Phường vào Order Meta khi đặt hàng (tương thích HPOS).
 */
function lx_kit_vn3_save_order_ward(WC_Order $order, $data)
{
    $b_ward = isset($_POST['billing_lx_ward']) ? sanitize_text_field(wp_unslash($_POST['billing_lx_ward'])) : '';
    $use_ship = !empty($_POST['ship_to_different_address']);
    $s_ward = $use_ship
        ? (isset($_POST['shipping_lx_ward']) ? sanitize_text_field(wp_unslash($_POST['shipping_lx_ward'])) : '')
        : $b_ward;

    if ($b_ward !== '') {
        $order->update_meta_data('_billing_lx_ward', $b_ward);
    }
    if ($s_ward !== '') {
        $order->update_meta_data('_shipping_lx_ward', $s_ward);
    }
}

/**
 * Lưu Xã/Phường vào User Meta khi đặt hàng.
 */
function lx_kit_vn3_save_checkout_user_ward($customer_id, $data)
{
    if (!$customer_id) {
        return;
    }
    if (isset($_POST['billing_lx_ward'])) {
        update_user_meta($customer_id, 'billing_lx_ward', sanitize_text_field(wp_unslash($_POST['billing_lx_ward'])));
    }
    if (isset($_POST['shipping_lx_ward']) && !empty($_POST['ship_to_different_address'])) {
        update_user_meta($customer_id, 'shipping_lx_ward', sanitize_text_field(wp_unslash($_POST['shipping_lx_ward'])));
    } elseif (isset($_POST['billing_lx_ward'])) {
        update_user_meta($customer_id, 'shipping_lx_ward', sanitize_text_field(wp_unslash($_POST['billing_lx_ward'])));
    }
}

/**
 * Lưu Xã/Phường từ trang Sổ địa chỉ Tài khoản.
 */
function lx_kit_vn3_save_account_ward($user_id, $address_type)
{
    $key = $address_type . '_lx_ward';
    if ($user_id && isset($_POST[$key])) {
        update_user_meta($user_id, $key, sanitize_text_field(wp_unslash($_POST[$key])));
    }
}

/**
 * Chèn Xã/Phường vào chuỗi địa chỉ hiển thị của đơn hàng (Billing & Shipping).
 */
function lx_kit_vn3_format_order_billing_address($address, $order)
{
    if (!$order instanceof WC_Order || !is_array($address)) {
        return $address;
    }
    $ward = trim((string) $order->get_meta('_billing_lx_ward'));
    if ($ward !== '' && !empty($address['address_1']) && stripos($address['address_1'], $ward) === false) {
        $address['address_1'] .= ', ' . $ward;
    }
    return $address;
}

function lx_kit_vn3_format_order_shipping_address($address, $order)
{
    if (!$order instanceof WC_Order || !is_array($address)) {
        return $address;
    }
    $ward = trim((string) $order->get_meta('_shipping_lx_ward'));
    if ($ward === '') {
        $ward = trim((string) $order->get_meta('_billing_lx_ward'));
    }
    if ($ward !== '' && !empty($address['address_1']) && stripos($address['address_1'], $ward) === false) {
        $address['address_1'] .= ', ' . $ward;
    }
    return $address;
}

/**
 * Helper đọc Xã/Phường của một đơn hàng (tự fallback billing -> shipping).
 *
 * @param WC_Order $order
 * @param string   $prefer 'shipping'|'billing'
 * @return string
 */
function lx_kit_vn3_get_order_ward(WC_Order $order, $prefer = 'shipping')
{
    $primary   = $prefer === 'billing' ? '_billing_lx_ward' : '_shipping_lx_ward';
    $secondary = $prefer === 'billing' ? '_shipping_lx_ward' : '_billing_lx_ward';
    $ward = trim((string) $order->get_meta($primary));
    if ($ward === '') {
        $ward = trim((string) $order->get_meta($secondary));
    }
    return $ward;
}

/**
 * Helper đọc Xã/Phường từ WooCommerce shipping package.
 *
 * @param array $package
 * @return string
 */
function lx_kit_vn3_get_package_ward(array $package)
{
    $ward = trim((string) ($package['destination']['lx_ward'] ?? ''));
    if ($ward === '' && function_exists('WC') && WC()->session) {
        $ward = trim((string) WC()->session->get('lx_active_ward', ''));
    }
    return $ward;
}

/**
 * JS liên kết 3 cấp: Tỉnh/TP -> Quận/Huyện -> Xã/Phường cho Checkout & My Account.
 */
function lx_kit_vn3_address_cascade_script()
{
    if (!function_exists('is_checkout') || !function_exists('is_account_page')) {
        return;
    }
    if (!is_checkout() && !is_account_page()) {
        return;
    }

    $pdata    = lx_kit_vn3_get_provinces_data();
    $json_url = LX_KIT_WOO_URL . 'json/vn-3level.json';
    $uid      = get_current_user_id();

    $saved = [
        'billing' => [
            'state' => $uid ? (string) get_user_meta($uid, 'billing_state', true) : '',
            'city'  => $uid ? (string) get_user_meta($uid, 'billing_city', true) : '',
            'ward'  => $uid ? (string) get_user_meta($uid, 'billing_lx_ward', true) : '',
        ],
        'shipping' => [
            'state' => $uid ? (string) get_user_meta($uid, 'shipping_state', true) : '',
            'city'  => $uid ? (string) get_user_meta($uid, 'shipping_city', true) : '',
            'ward'  => $uid ? (string) get_user_meta($uid, 'shipping_lx_ward', true) : '',
        ],
    ];

    if (function_exists('WC') && WC()->checkout()) {
        foreach (['billing', 'shipping'] as $sec) {
            if ($saved[$sec]['state'] === '') {
                $saved[$sec]['state'] = (string) WC()->checkout()->get_value($sec . '_state');
            }
            if ($saved[$sec]['city'] === '') {
                $saved[$sec]['city'] = (string) WC()->checkout()->get_value($sec . '_city');
            }
            if ($saved[$sec]['ward'] === '' && WC()->session) {
                $saved[$sec]['ward'] = (string) WC()->session->get('lx_' . $sec . '_ward', '');
            }
        }
    }
    ?>
    <script type="text/javascript">
    (function ($) {
        'use strict';

        var provinceMap = <?php echo wp_json_encode($pdata['map'], JSON_UNESCAPED_UNICODE); ?>;
        var treeUrl = <?php echo wp_json_encode($json_url); ?>;
        var saved = <?php echo wp_json_encode($saved, JSON_UNESCAPED_UNICODE); ?>;

        var fullTree = null;
        var loading = false;
        var queue = [];

        function loadTree(cb) {
            if (fullTree !== null) {
                cb(fullTree);
                return;
            }
            queue.push(cb);
            if (loading) return;
            loading = true;
            $.getJSON(treeUrl, function (data) {
                fullTree = data || {};
                loading = false;
                while (queue.length) {
                    queue.shift()(fullTree);
                }
            }).fail(function () {
                loading = false;
            });
        }

        function normProv(s) {
            s = $.trim(String(s || '').toLowerCase());
            s = s.replace(/^(thành phố|tp\.?|tỉnh)\s+/i, '');
            var alias = {
                'ha noi': 'hà nội',
                'ho chi minh': 'hồ chí minh',
                'hcm': 'hồ chí minh',
                'hai phong': 'hải phòng',
                'da nang': 'đà nẵng',
                'can tho': 'cần thơ'
            };
            return alias[s] || s;
        }

        function findProvCode(val, text) {
            if (val && provinceMap[val]) return provinceMap[val];
            var target = normProv(text || val);
            if (!target) return '';
            var found = '';
            $.each(provinceMap, function (name, code) {
                if (normProv(name) === target) {
                    found = code;
                    return false;
                }
            });
            return found;
        }

        function initSelect($el) {
            if (!$el.length || $el.hasClass('select2-hidden-accessible')) return;
            var opts = { width: '100%' };
            var $parent = $el.closest('.woocommerce-input-wrapper, .form-row');
            if ($parent.length) {
                $parent.css('position', 'relative');
                opts.dropdownParent = $parent;
            }
            if ($el.closest('#customer_details, .woocommerce-EditAccountForm, .woocommerce-address-fields').length) {
                delete opts.dropdownParent;
            }
            if ($.fn.selectWoo) {
                $el.selectWoo(opts);
            } else if ($.fn.select2) {
                $el.select2(opts);
            }
        }

        function populateWards(prefix, provCode, districtName, keepSaved) {
            var $ward = $('#' + prefix + '_lx_ward');
            if (!$ward.length) return;
            initSelect($ward);

            var targetWard = keepSaved ? (saved[prefix].ward || $ward.val() || $ward.attr('data-saved-value') || '') : '';
            $ward.empty().append('<option value=""><?php echo esc_js(__('Chọn Xã, phường...', 'lx-landing')); ?></option>');

            if (!provCode || !districtName) {
                $ward.val('').trigger('change.select2');
                return;
            }

            loadTree(function (tree) {
                var pObj = tree[provCode];
                if (!pObj || !pObj.districts) return;
                var dLower = $.trim(String(districtName)).toLowerCase();
                var wards = [];
                $.each(pObj.districts, function (_, d) {
                    if ($.trim(String(d.name || '')).toLowerCase() === dLower) {
                        wards = d.wards || [];
                        return false;
                    }
                });

                var html = '';
                var matched = '';
                $.each(wards, function (_, w) {
                    var safe = $('<div/>').text(w.name).html();
                    html += '<option value="' + safe + '">' + safe + '</option>';
                    if (targetWard && targetWard.toLowerCase() === String(w.name).toLowerCase()) {
                        matched = w.name;
                    }
                });
                $ward.append(html).prop('disabled', false);
                setTimeout(function () {
                    $ward.val(matched || '').trigger('change.select2');
                    if (matched) {
                        saved[prefix].ward = matched;
                    }
                }, 40);
            });
        }

        function populateDistricts(prefix, provVal, provText, keepSaved) {
            var $dist = $('#' + prefix + '_city');
            var $ward = $('#' + prefix + '_lx_ward');
            if (!$dist.length) return;
            initSelect($dist);
            if ($ward.length) initSelect($ward);

            var targetDist = keepSaved ? (saved[prefix].city || $dist.val() || $dist.attr('data-saved-value') || '') : '';
            var provCode = findProvCode(provVal, provText);

            $dist.empty().append('<option value=""><?php echo esc_js(__('Chọn Quận, huyện...', 'lx-landing')); ?></option>');
            if ($ward.length) {
                $ward.empty().append('<option value=""><?php echo esc_js(__('Chọn Xã, phường...', 'lx-landing')); ?></option>').val('').trigger('change.select2');
            }

            if (!provCode) {
                $dist.val('').trigger('change.select2');
                return;
            }

            $dist.prop('disabled', true);
            loadTree(function (tree) {
                var pObj = tree[provCode];
                var html = '';
                var matched = '';
                if (pObj && pObj.districts) {
                    $.each(pObj.districts, function (_, d) {
                        var safe = $('<div/>').text(d.name).html();
                        html += '<option value="' + safe + '">' + safe + '</option>';
                        if (targetDist && targetDist.toLowerCase() === String(d.name).toLowerCase()) {
                            matched = d.name;
                        }
                    });
                }
                $dist.append(html).prop('disabled', false);
                setTimeout(function () {
                    $dist.val(matched || '').trigger('change.select2');
                    if (matched) {
                        saved[prefix].city = matched;
                        populateWards(prefix, provCode, matched, keepSaved);
                    }
                }, 40);
            });
        }

        function bindSection(prefix) {
            $(document.body).on('change', '#' + prefix + '_state', function (e, source) {
                var keep = (source === 'lx_auto');
                if (!keep) {
                    saved[prefix].city = '';
                    saved[prefix].ward = '';
                    $('#' + prefix + '_city').removeAttr('data-saved-value');
                    $('#' + prefix + '_lx_ward').removeAttr('data-saved-value');
                }
                var val = $(this).val() || '';
                var text = $.trim($(this).find('option:selected').text() || '');
                populateDistricts(prefix, val, text, keep);
                if (!keep) {
                    $(document.body).trigger('update_checkout');
                }
            });

            $(document.body).on('change', '#' + prefix + '_city', function (e, source) {
                var keep = (source === 'lx_auto');
                var val = $(this).val() || '';
                if (!keep) {
                    saved[prefix].ward = '';
                    $('#' + prefix + '_lx_ward').removeAttr('data-saved-value');
                }
                if (val) {
                    $(this).attr('data-saved-value', val);
                    if (!keep) saved[prefix].city = val;
                }
                var provVal = $('#' + prefix + '_state').val() || '';
                var provText = $.trim($('#' + prefix + '_state option:selected').text() || '');
                var provCode = findProvCode(provVal, provText);
                populateWards(prefix, provCode, val, keep);
                if (!keep) {
                    $(document.body).trigger('update_checkout');
                }
            });

            $(document.body).on('change', '#' + prefix + '_lx_ward', function () {
                var val = $(this).val() || '';
                if (val) {
                    $(this).attr('data-saved-value', val);
                    saved[prefix].ward = val;
                }
                $(document.body).trigger('update_checkout');
            });
        }

        function syncInitial(prefix) {
            var $state = $('#' + prefix + '_state');
            if (!$state.length) return;
            initSelect($state);
            initSelect($('#' + prefix + '_city'));
            initSelect($('#' + prefix + '_lx_ward'));

            var valToSet = $state.val() || saved[prefix].state || '';
            if (valToSet) {
                var targetNorm = normProv(valToSet);
                var matchedVal = '';
                var matchedText = '';
                $state.find('option').each(function () {
                    var v = $(this).val();
                    if (!v) return;
                    if (v.toLowerCase() === valToSet.toLowerCase() || normProv(v) === targetNorm) {
                        matchedVal = v;
                        matchedText = $(this).text();
                        return false;
                    }
                });
                if (matchedVal) {
                    $state.val(matchedVal).trigger('change.select2');
                    populateDistricts(prefix, matchedVal, $.trim(matchedText), true);
                }
            }
        }

        $(document).ready(function () {
            bindSection('billing');
            bindSection('shipping');
            syncInitial('billing');
            syncInitial('shipping');

            $(document.body).on('country_to_state_changed', function () {
                setTimeout(function () {
                    syncInitial('billing');
                    syncInitial('shipping');
                }, 80);
            });
        });
    })(jQuery);
    </script>
    <?php
}
