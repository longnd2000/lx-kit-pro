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
add_filter('woocommerce_states', 'lx_kit_vn_override_wc_states', 999);
function lx_kit_vn_override_wc_states($states)
{
    $data = lx_kit_vn_get_provinces_data();
    $vn_states = $data['options'];
    unset($vn_states['']);
    $states['VN'] = $vn_states;
    return $states;
}

/**
 * Chuẩn hóa cấu trúc trường địa chỉ mặc định (áp dụng cho cả Checkout & My Account).
 */
add_filter('woocommerce_default_address_fields', 'lx_kit_vn_default_address_fields', 999);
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
        $fields['city']['class']       = array('form-row-wide', 'address-field');
    }

    if (isset($fields['address_1'])) {
        $fields['address_1']['label']       = __('Địa chỉ cụ thể', 'lx-landing');
        $fields['address_1']['placeholder'] = __('Số nhà, tên đường, tòa nhà...', 'lx-landing');
        $fields['address_1']['required']    = true;
        $fields['address_1']['priority']    = 60;
        $fields['address_1']['class']       = array('form-row-wide', 'address-field');
    }

    unset($fields['address_2'], $fields['postcode']);

    return $fields;
}

/**
 * Áp dụng chuẩn địa chỉ cấp 2 cho trang Thanh toán (Checkout - Billing & Shipping).
 */
add_filter('woocommerce_checkout_fields', 'lx_kit_vn_checkout_fields', 999);
function lx_kit_vn_checkout_fields($fields)
{
    $data = lx_kit_vn_get_provinces_data();

    foreach (array('billing', 'shipping') as $section) {
        if (empty($fields[$section]) || !is_array($fields[$section])) {
            continue;
        }

        if (isset($fields[$section][$section . '_state'])) {
            $fields[$section][$section . '_state']['type']     = 'select';
            $fields[$section][$section . '_state']['options']  = $data['options'];
            $fields[$section][$section . '_state']['label']    = __('Tỉnh, thành phố', 'lx-landing');
            $fields[$section][$section . '_state']['required'] = true;
            $fields[$section][$section . '_state']['priority'] = 40;
            $fields[$section][$section . '_state']['class']    = array('form-row-wide', 'address-field');
        }

        if (isset($fields[$section][$section . '_city'])) {
            $fields[$section][$section . '_city']['type']     = 'select';
            $fields[$section][$section . '_city']['options']  = array('' => __('Chọn Xã, phường...', 'lx-landing'));
            $fields[$section][$section . '_city']['label']    = __('Xã, phường', 'lx-landing');
            $fields[$section][$section . '_city']['required'] = true;
            $fields[$section][$section . '_city']['priority'] = 50;
            $fields[$section][$section . '_city']['class']    = array('form-row-wide', 'address-field');
        }

        if (isset($fields[$section][$section . '_address_1'])) {
            $fields[$section][$section . '_address_1']['label']       = __('Địa chỉ cụ thể', 'lx-landing');
            $fields[$section][$section . '_address_1']['placeholder'] = __('Số nhà, tên đường, tòa nhà...', 'lx-landing');
            $fields[$section][$section . '_address_1']['required']    = true;
            $fields[$section][$section . '_address_1']['priority']    = 60;
            $fields[$section][$section . '_address_1']['class']       = array('form-row-wide', 'address-field');
        }

        unset($fields[$section][$section . '_address_2'], $fields[$section][$section . '_postcode']);
    }

    return $fields;
}

/**
 * Đảm bảo quốc gia mặc định là VN khi chưa chọn.
 */
add_filter('default_checkout_billing_country', 'lx_kit_vn_default_country', 20);
add_filter('default_checkout_shipping_country', 'lx_kit_vn_default_country', 20);
function lx_kit_vn_default_country($country)
{
    return empty($country) ? 'VN' : $country;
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
                $ward.val('').trigger('change', ['lx_auto']);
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
                    $ward.val(matched || '').trigger('change', ['lx_auto']);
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
                var matchedVal = '';
                $state.find('option').each(function () {
                    if ($(this).val().toLowerCase() === valToSet.toLowerCase() || $(this).text().toLowerCase() === valToSet.toLowerCase()) {
                        matchedVal = $(this).val();
                        return false;
                    }
                });
                if (matchedVal) {
                    $state.val(matchedVal).trigger('change', ['lx_auto']);
                }
            }
        }

        $(document).ready(function () {
            bindSection('billing');
            bindSection('shipping');

            syncInitialSection('billing');
            syncInitialSection('shipping');

            $(document.body).on('updated_checkout country_to_state_changed', function () {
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
