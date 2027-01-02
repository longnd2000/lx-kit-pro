<?php
/**
 * LX Kit Pro — Vietnam 2-Level Address (Tỉnh/Thành phố -> Xã/Phường -> Địa chỉ cụ thể)
 *
 * Tự động chuyển đổi các trường địa chỉ WooCommerce (Thanh toán & Sổ địa chỉ Tài khoản)
 * sang hệ thống hành chính cấp 2 mới của Việt Nam, tương thích trực tiếp với
 * Flatsome, Elementor, LX Landing và mọi theme WooCommerce chuẩn.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

// Khi bật GHTK -> hệ thống chuyển sang địa chỉ 3 cấp (vn-address-3level.php) để khớp API GHTK 100%
if (!empty(get_option('options_lx_woo_ghtk_enable', 0))) {
    return;
}

/**
 * Đọc danh sách Tỉnh/Thành phố từ province.json (cached theo request).
 *
 * @return array [ 'options' => [name => name], 'map' => [name => code] ]
 */
function lx_kit_vn_get_provinces_data()
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $options = array('' => __('Chọn Tỉnh, thành phố...', 'lx-landing'));
    $map     = array();

    $province_file = LX_KIT_WOO_PATH . 'json/province.json';
    if (file_exists($province_file)) {
        $provinces = json_decode((string) file_get_contents($province_file), true);
        if (is_array($provinces)) {
            foreach ($provinces as $p) {
                if (!empty($p['name']) && !empty($p['code'])) {
                    $options[$p['name']] = $p['name'];
                    $map[$p['name']]     = (string) $p['code'];
                }
            }
        }
    }

    $cache = array(
        'options' => $options,
        'map'     => $map,
    );
    return $cache;
}

/**
 * Ghi đè danh sách Tỉnh/Thành phố cho quốc gia VN trong WooCommerce
 * để country-select.js của WooCommerce/Flatsome/Elementor nhận diện đúng ngay lập tức.
 */
add_filter('woocommerce_states', 'lx_kit_vn_override_wc_states', 99999);
function lx_kit_vn_override_wc_states($states)
{
    $data = lx_kit_vn_get_provinces_data();
    $vn_states = $data['options'];
    unset($vn_states['']);
    $states['VN'] = $vn_states;
    return $states;
}

/**
 * Ghi đè locale mặc định của VN trong WooCommerce (mặc định WC ẩn trường state của VN)
 * để address-i18n.js hiển thị đúng Tỉnh/Thành phố -> Xã/Phường -> Địa chỉ cụ thể.
 */
add_filter('woocommerce_get_country_locale', 'lx_kit_vn_override_country_locale', 99999);
function lx_kit_vn_override_country_locale($locale)
{
    if (!is_array($locale)) {
        $locale = array();
    }
    if (!isset($locale['VN']) || !is_array($locale['VN'])) {
        $locale['VN'] = array();
    }

    $locale['VN']['state'] = array(
        'required' => true,
        'hidden'   => false,
        'label'    => __('Tỉnh, thành phố', 'lx-landing'),
        'priority' => 40,
    );
    $locale['VN']['city'] = array(
        'required' => true,
        'hidden'   => false,
        'label'    => __('Xã, phường', 'lx-landing'),
        'priority' => 50,
    );
    $locale['VN']['address_1'] = array(
        'required' => true,
        'hidden'   => false,
        'label'    => __('Địa chỉ cụ thể', 'lx-landing'),
        'priority' => 60,
    );
    $locale['VN']['address_2'] = array(
        'required' => false,
        'hidden'   => true,
    );
    $locale['VN']['postcode'] = array(
        'required' => false,
        'hidden'   => true,
    );

    return $locale;
}

/**
 * Chuẩn hóa cấu trúc trường địa chỉ mặc định (áp dụng cho cả Checkout & My Account).
 */
add_filter('woocommerce_default_address_fields', 'lx_kit_vn_default_address_fields', 99999);
function lx_kit_vn_default_address_fields($fields)
{
    $data = lx_kit_vn_get_provinces_data();

    if (isset($fields['state'])) {
        $fields['state']['type']        = 'select';
        $fields['state']['options']     = $data['options'];
        $fields['state']['label']       = __('Tỉnh, thành phố', 'lx-landing');
        $fields['state']['placeholder'] = __('Chọn Tỉnh, thành phố...', 'lx-landing');
        $fields['state']['required']    = true;
        $fields['state']['priority']    = 40;
        $fields['state']['class']       = array('form-row-wide', 'address-field', 'update_totals_on_change');
    }

    if (isset($fields['city'])) {
        $fields['city']['type']        = 'select';
        $fields['city']['options']     = array('' => __('Chọn Xã, phường...', 'lx-landing'));
        $fields['city']['label']       = __('Xã, phường', 'lx-landing');
        $fields['city']['placeholder'] = __('Chọn Xã, phường...', 'lx-landing');
        $fields['city']['required']    = true;
        $fields['city']['priority']    = 50;
        $fields['city']['class']       = array('form-row-wide', 'address-field', 'update_totals_on_change');
    }

    if (isset($fields['address_1'])) {
        $fields['address_1']['label']       = __('Địa chỉ cụ thể', 'lx-landing');
        $fields['address_1']['placeholder'] = __('Số nhà, tên đường, tòa nhà...', 'lx-landing');
        $fields['address_1']['required']    = true;
        $fields['address_1']['priority']    = 60;
        $fields['address_1']['class']       = array('form-row-wide', 'address-field', 'update_totals_on_change');
    }

    unset($fields['address_2'], $fields['postcode']);

    return $fields;
}

/**
 * Áp dụng chuẩn địa chỉ cấp 2 cho trang Thanh toán (Checkout - Billing & Shipping).
 */
add_filter('woocommerce_checkout_fields', 'lx_kit_vn_checkout_fields', 99999);
function lx_kit_vn_checkout_fields($fields)
{
    $data = lx_kit_vn_get_provinces_data();

    foreach (array('billing', 'shipping') as $section) {
        if (empty($fields[$section]) || !is_array($fields[$section])) {
            continue;
        }

        if (!isset($fields[$section][$section . '_state']) || !is_array($fields[$section][$section . '_state'])) {
            $fields[$section][$section . '_state'] = array();
        }
        $fields[$section][$section . '_state']['type']        = 'select';
        $fields[$section][$section . '_state']['options']     = $data['options'];
        $fields[$section][$section . '_state']['label']       = __('Tỉnh, thành phố', 'lx-landing');
        $fields[$section][$section . '_state']['placeholder'] = __('Chọn Tỉnh, thành phố...', 'lx-landing');
        $fields[$section][$section . '_state']['required']    = true;
        $fields[$section][$section . '_state']['priority']    = 40;
        $fields[$section][$section . '_state']['class']       = array('form-row-wide', 'address-field', 'update_totals_on_change');

        if (!isset($fields[$section][$section . '_city']) || !is_array($fields[$section][$section . '_city'])) {
            $fields[$section][$section . '_city'] = array();
        }
        $fields[$section][$section . '_city']['type']        = 'select';
        $fields[$section][$section . '_city']['options']     = array('' => __('Chọn Xã, phường...', 'lx-landing'));
        $fields[$section][$section . '_city']['label']       = __('Xã, phường', 'lx-landing');
        $fields[$section][$section . '_city']['placeholder'] = __('Chọn Xã, phường...', 'lx-landing');
        $fields[$section][$section . '_city']['required']    = true;
        $fields[$section][$section . '_city']['priority']    = 50;
        $fields[$section][$section . '_city']['class']       = array('form-row-wide', 'address-field', 'update_totals_on_change');

        if (isset($fields[$section][$section . '_address_1'])) {
            $fields[$section][$section . '_address_1']['label']       = __('Địa chỉ cụ thể', 'lx-landing');
            $fields[$section][$section . '_address_1']['placeholder'] = __('Số nhà, tên đường, tòa nhà...', 'lx-landing');
            $fields[$section][$section . '_address_1']['required']    = true;
            $fields[$section][$section . '_address_1']['priority']    = 60;
            $fields[$section][$section . '_address_1']['class']       = array('form-row-wide', 'address-field', 'update_totals_on_change');
        }

        unset($fields[$section][$section . '_address_2'], $fields[$section][$section . '_postcode']);
    }

    return $fields;
}

/**
 * Cố định Quốc gia/Khu vực là Việt Nam (VN) và không cho thay đổi.
 */
add_filter('woocommerce_countries_allowed_countries', 'lx_kit_vn_lock_allowed_countries', 99999);
add_filter('woocommerce_countries_shipping_countries', 'lx_kit_vn_lock_allowed_countries', 99999);
function lx_kit_vn_lock_allowed_countries($countries)
{
    return array('VN' => __('Việt Nam', 'lx-landing'));
}

add_filter('default_checkout_billing_country', 'lx_kit_vn_default_country', 99999);
add_filter('default_checkout_shipping_country', 'lx_kit_vn_default_country', 99999);
function lx_kit_vn_default_country($country)
{
    return 'VN';
}

add_filter('woocommerce_checkout_posted_data', 'lx_kit_vn_force_posted_country', 99999);
function lx_kit_vn_force_posted_country($data)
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
 * Nạp JS xử lý liên kết Tỉnh/Thành phố -> Xã/Phường cho Billing & Shipping
 * trên trang Checkout và My Account Edit Address.
 */
add_action('wp_footer', 'lx_kit_vn_address_cascade_script', 99);
function lx_kit_vn_address_cascade_script()
{
    if (!function_exists('is_checkout') || !function_exists('is_account_page')) {
        return;
    }
    if (!is_checkout() && !is_account_page()) {
        return;
    }

    $data          = lx_kit_vn_get_provinces_data();
    $province_map  = $data['map'];
    $ward_json_url = LX_KIT_WOO_URL . 'json/ward.json';

    $uid           = get_current_user_id();
    $saved_billing_state  = $uid ? (string) get_user_meta($uid, 'billing_state', true) : '';
    $saved_billing_city   = $uid ? (string) get_user_meta($uid, 'billing_city', true) : '';
    $saved_shipping_state = $uid ? (string) get_user_meta($uid, 'shipping_state', true) : '';
    $saved_shipping_city  = $uid ? (string) get_user_meta($uid, 'shipping_city', true) : '';

    if (function_exists('WC') && WC()->checkout()) {
        if ($saved_billing_state === '') {
            $saved_billing_state = (string) WC()->checkout()->get_value('billing_state');
        }
        if ($saved_billing_city === '') {
            $saved_billing_city = (string) WC()->checkout()->get_value('billing_city');
        }
        if ($saved_shipping_state === '') {
            $saved_shipping_state = (string) WC()->checkout()->get_value('shipping_state');
        }
        if ($saved_shipping_city === '') {
            $saved_shipping_city = (string) WC()->checkout()->get_value('shipping_city');
        }
    }
    ?>
    <script type="text/javascript">
    (function ($) {
        'use strict';

        var provinceMap = <?php echo wp_json_encode($province_map, JSON_UNESCAPED_UNICODE); ?>;
        var wardJsonUrl = <?php echo wp_json_encode($ward_json_url); ?>;
        var savedValues = {
            billing: {
                state: <?php echo wp_json_encode($saved_billing_state, JSON_UNESCAPED_UNICODE); ?>,
                city:  <?php echo wp_json_encode($saved_billing_city, JSON_UNESCAPED_UNICODE); ?>
            },
            shipping: {
                state: <?php echo wp_json_encode($saved_shipping_state, JSON_UNESCAPED_UNICODE); ?>,
                city:  <?php echo wp_json_encode($saved_shipping_city, JSON_UNESCAPED_UNICODE); ?>
            }
        };
        var allWards = null;
        var loadingWards = false;
        var pendingCallbacks = [];

        function loadWards(cb) {
            if (allWards !== null) {
                cb(allWards);
                return;
            }
            pendingCallbacks.push(cb);
            if (loadingWards) {
                return;
            }
            loadingWards = true;
            $.getJSON(wardJsonUrl, function (data) {
                allWards = data || {};
                loadingWards = false;
                while (pendingCallbacks.length) {
                    var fn = pendingCallbacks.shift();
                    fn(allWards);
                }
            }).fail(function () {
                loadingWards = false;
            });
        }

        function findProvinceCode(val, text) {
            if (val && provinceMap[val]) {
                return provinceMap[val];
            }
            var target = (text || val || '').toLowerCase().trim();
            if (!target) {
                return '';
            }
            var found = '';
            $.each(provinceMap, function (name, code) {
                if (name.toLowerCase() === target) {
                    found = code;
                    return false;
                }
            });
            return found;
        }

        function initSelectWidget($el) {
            if (!$el.length || $el.hasClass('select2-hidden-accessible')) {
                return;
            }
            var opts = { width: '100%' };
            var $parent = $el.closest('.woocommerce-input-wrapper, .form-row');
            if ($parent.length) {
                $parent.css('position', 'relative');
                opts.dropdownParent = $parent;
            }
            if ($el.closest('#customer_details, .woocommerce-EditAccountForm, .woocommerce-address-fields').length) {
                // Prevent Select2 document-relative top offset bug inside nested relative wrappers
                delete opts.dropdownParent;
            }
            if ($.fn.selectWoo) {
                $el.selectWoo(opts);
            } else if ($.fn.select2) {
                $el.select2(opts);
            }
        }

        function populateWards(prefix, provinceVal, provinceText) {
            var $ward = $('#' + prefix + '_city');
            if (!$ward.length) {
                return;
            }
            initSelectWidget($ward);

            var currentWard = savedValues[prefix].city || $ward.val() || $ward.attr('data-saved-value') || '';
            var provinceCode = findProvinceCode(provinceVal, provinceText);

            $ward.empty().append('<option value="">Chọn Xã, phường...</option>');

            if (!provinceCode) {
                $ward.val('').trigger('change.select2');
                return;
            }

            $ward.prop('disabled', true);
            loadWards(function (wards) {
                var options = '';
                var matched = '';
                $.each(wards, function (key, w) {
                    if (String(w.parent_code) === String(provinceCode)) {
                        var safeName = $('<div/>').text(w.name).html();
                        options += '<option value="' + safeName + '">' + safeName + '</option>';
                        if (currentWard && currentWard.toLowerCase() === String(w.name).toLowerCase()) {
                            matched = w.name;
                        }
                    }
                });
                $ward.append(options).prop('disabled', false);

                setTimeout(function () {
                    $ward.val(matched || '').trigger('change.select2');
                    if (matched && $('form.checkout').length) {
                        $(document.body).trigger('update_checkout');
                    }
                }, 60);
            });
        }

        function bindSection(prefix) {
            $(document.body).on('change', '#' + prefix + '_state', function (e, source) {
                if (source !== 'lx_auto') {
                    savedValues[prefix].city = '';
                    $('#' + prefix + '_city').removeAttr('data-saved-value');
                }
                var val = $(this).val() || '';
                var text = $(this).find('option:selected').text() || '';
                populateWards(prefix, val, text.trim());
            });

            $(document.body).on('change', '#' + prefix + '_city', function (e, source) {
                var val = $(this).val() || '';
                if (val) {
                    $(this).attr('data-saved-value', val);
                    if (source !== 'lx_auto') {
                        savedValues[prefix].city = val;
                    }
                }
            });
        }

        function syncInitialSection(prefix) {
            var $state = $('#' + prefix + '_state');
            if (!$state.length) {
                return;
            }
            initSelectWidget($state);
            initSelectWidget($('#' + prefix + '_city'));

            var valToSet = $state.val() || savedValues[prefix].state || $state.attr('data-saved-value') || '';
            if (valToSet) {
                var matchedVal  = '';
                var matchedText = '';
                $state.find('option').each(function () {
                    if ($(this).val().toLowerCase() === valToSet.toLowerCase() || $(this).text().toLowerCase() === valToSet.toLowerCase()) {
                        matchedVal  = $(this).val();
                        matchedText = $(this).text();
                        return false;
                    }
                });
                if (matchedVal) {
                    $state.val(matchedVal).trigger('change.select2');
                    populateWards(prefix, matchedVal, $.trim(matchedText));
                }
            }
        }

        $(document).ready(function () {
            bindSection('billing');
            bindSection('shipping');

            syncInitialSection('billing');
            syncInitialSection('shipping');

            $(document.body).on('country_to_state_changed', function () {
                setTimeout(function () {
                    syncInitialSection('billing');
                    syncInitialSection('shipping');
                }, 80);
            });
        });
    })(jQuery);
    </script>
    <?php
}
