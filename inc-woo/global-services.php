<?php
/**
 * LX Woo Global Services & Add-on Options
 *
 * Cấu hình danh sách nhóm dịch vụ & tính năng add-on dùng chung tại LX Woo Settings,
 * hỗ trợ bật/tắt áp dụng cho Simple Product và Variable Product,
 * hỗ trợ 2 loại nhóm: Hoặc (chỉ chọn 1) và Và (chọn nhiều),
 * tự động chèn bảng chọn dịch vụ qua PHP Hook, cộng tiền vào giỏ hàng
 * và lưu tên + giá dịch vụ kèm theo vào đơn hàng để đối chiếu hóa đơn.
 *
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Escape string safely in UTF-8.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function lx_woo_gs_esc($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Format WooCommerce price as plain UTF-8 text (for order item meta & reconciliation).
 *
 * @param float $amount Price amount.
 * @return string
 */
function lx_woo_gs_format_money_plain($amount) {
    if (!function_exists('wc_price')) {
        return number_format((float) $amount, 0, ',', '.') . '₫';
    }
    return html_entity_decode(wp_strip_all_tags(wc_price((float) $amount)), ENT_QUOTES, 'UTF-8');
}

/**
 * Check whether Global Services feature is enabled in LX Woo Settings.
 *
 * @return bool
 */
function lx_woo_is_global_services_enabled() {
    $opt = get_option('options_lx_woo_enable_global_services', null);
    if ($opt !== null && $opt !== '') {
        return ($opt === '1' || $opt === 1 || $opt === true);
    }
    if (function_exists('lx_kit_get_field')) {
        return !empty(lx_kit_get_field('lx_woo_enable_global_services', 'option'));
    }
    return false;
}

/**
 * Check whether Global Services applies to Simple Products.
 *
 * @return bool
 */
function lx_woo_is_apply_simple_enabled() {
    if (!lx_woo_is_global_services_enabled()) {
        return false;
    }
    $opt = get_option('options_lx_woo_apply_simple_product', null);
    if ($opt !== null && $opt !== '') {
        return ($opt === '1' || $opt === 1 || $opt === true);
    }
    if (function_exists('lx_kit_get_field')) {
        $val = lx_kit_get_field('lx_woo_apply_simple_product', 'option');
        return ($val === null || $val === '') ? true : !empty($val);
    }
    return true;
}

/**
 * Check whether Global Services applies to Variable Products.
 *
 * @return bool
 */
function lx_woo_is_apply_variable_enabled() {
    if (!lx_woo_is_global_services_enabled()) {
        return false;
    }
    $opt = get_option('options_lx_woo_apply_variable_product', null);
    if ($opt !== null && $opt !== '') {
        return ($opt === '1' || $opt === 1 || $opt === true);
    }
    if (function_exists('lx_kit_get_field')) {
        return !empty(lx_kit_get_field('lx_woo_apply_variable_product', 'option'));
    }
    return false;
}

/**
 * Check whether a given product is eligible for Global Services.
 *
 * @param WC_Product|false|null $product Product instance.
 * @return bool
 */
function lx_woo_is_product_eligible_for_services($product) {
    if (!lx_woo_is_global_services_enabled() || !($product instanceof WC_Product)) {
        return false;
    }

    if ($product->is_type('simple')) {
        return lx_woo_is_apply_simple_enabled();
    }

    if ($product->is_type('variable') || $product->is_type('variation')) {
        return lx_woo_is_apply_variable_enabled();
    }

    return false;
}

/**
 * Normalize and return enabled global service groups and their add-on items.
 *
 * @return array
 */
function lx_woo_get_service_groups() {
    if (!lx_woo_is_global_services_enabled()) {
        return [];
    }

    $raw_groups = function_exists('lx_kit_get_field')
        ? lx_kit_get_field('lx_woo_service_groups', 'option')
        : [];

    if (empty($raw_groups) || !is_array($raw_groups)) {
        return [];
    }

    $groups = [];
    foreach ($raw_groups as $g_idx => $raw_group) {
        if (!is_array($raw_group)) {
            continue;
        }
        $group_enabled = isset($raw_group['group_enabled']) ? !empty($raw_group['group_enabled']) : true;
        if (!$group_enabled) {
            continue;
        }

        $group_title = isset($raw_group['group_title']) ? trim((string) $raw_group['group_title']) : '';
        if ($group_title === '') {
            continue;
        }

        $group_code = isset($raw_group['group_code']) ? trim((string) $raw_group['group_code']) : '';
        if ($group_code === '' || strpos($group_code, 'Tự động') !== false) {
            $group_code = 'grp_' . substr(md5($g_idx . '_' . $group_title), 0, 8);
        } else {
            $group_code = sanitize_key($group_code);
        }

        $raw_type = isset($raw_group['group_type']) ? (string) $raw_group['group_type'] : 'and';
        $group_type = ($raw_type === 'or' || $raw_type === 'radio') ? 'or' : 'and';
        $group_required = !empty($raw_group['group_required']);
        $group_desc = isset($raw_group['group_desc']) ? trim((string) $raw_group['group_desc']) : '';

        $raw_items = isset($raw_group['group_items']) && is_array($raw_group['group_items']) ? $raw_group['group_items'] : [];
        $items = [];
        foreach ($raw_items as $i_idx => $raw_item) {
            if (!is_array($raw_item)) {
                continue;
            }
            $item_enabled = isset($raw_item['item_enabled']) ? !empty($raw_item['item_enabled']) : true;
            if (!$item_enabled) {
                continue;
            }

            $item_name = isset($raw_item['item_name']) ? trim((string) $raw_item['item_name']) : '';
            if ($item_name === '') {
                continue;
            }

            $item_code = isset($raw_item['item_code']) ? trim((string) $raw_item['item_code']) : '';
            if ($item_code === '' || strpos($item_code, 'Tự động') !== false) {
                $item_code = 'srv_' . substr(md5($group_code . '_' . $i_idx . '_' . $item_name), 0, 8);
            } else {
                $item_code = sanitize_key($item_code);
            }

            $item_price = isset($raw_item['item_price']) && is_numeric($raw_item['item_price'])
                ? max(0.0, (float) $raw_item['item_price'])
                : 0.0;

            $items[$item_code] = [
                'code'       => $item_code,
                'name'       => $item_name,
                'price'      => $item_price,
                'desc'       => isset($raw_item['item_desc']) ? trim((string) $raw_item['item_desc']) : '',
                'is_default' => !empty($raw_item['item_default']),
            ];
        }

        if (empty($items)) {
            continue;
        }

        $groups[$group_code] = [
            'code'     => $group_code,
            'title'    => $group_title,
            'desc'     => $group_desc,
            'type'     => $group_type,
            'required' => $group_required,
            'items'    => $items,
        ];
    }

    return $groups;
}

/**
 * Make group_code and item_code readonly in ACF Admin UI.
 */
function lx_woo_gs_prepare_readonly_code_field($field) {
    if (!isset($field['key'])) {
        return $field;
    }
    $key = (string) $field['key'];
    if (strpos($key, 'field_lx_woo_sg_code') === 0 || strpos($key, 'field_lx_woo_si_code') === 0) {
        $field['readonly'] = true;
        $field['placeholder'] = __('Tự động tạo khi lưu...', 'lx-landing');
    }
    return $field;
}
add_filter('lx_kit/load_field/name=group_code', 'lx_woo_gs_prepare_readonly_code_field');
add_filter('lx_kit/load_field/name=item_code', 'lx_woo_gs_prepare_readonly_code_field');

/**
 * Auto-generate unique group_code / item_code when saving LX Woo Settings.
 */
function lx_woo_gs_generate_code_value($value, $post_id, $field) {
    if (!isset($field['key'])) {
        return $value;
    }
    $key = (string) $field['key'];
    $val = trim((string) $value);

    if (strpos($key, 'field_lx_woo_sg_code') === 0) {
        if ($val === '' || strpos($val, 'Tự động') !== false) {
            return 'grp_' . substr(md5(uniqid((string) wp_rand(), true)), 0, 8);
        }
        return sanitize_key($val);
    }

    if (strpos($key, 'field_lx_woo_si_code') === 0) {
        if ($val === '' || strpos($val, 'Tự động') !== false) {
            return 'srv_' . substr(md5(uniqid((string) wp_rand(), true)), 0, 8);
        }
        return sanitize_key($val);
    }

    return $value;
}
add_filter('lx_kit/update_value/name=group_code', 'lx_woo_gs_generate_code_value', 10, 3);
add_filter('lx_kit/update_value/name=item_code', 'lx_woo_gs_generate_code_value', 10, 3);

/**
 * Enqueue frontend JS for global services interactive pricing & validation.
 */
function lx_woo_gs_enqueue_frontend_assets() {
    if (is_admin() || !lx_woo_is_global_services_enabled()) {
        return;
    }

    if (function_exists('lx_kit_pro_enqueue_frontend_css')) {
        lx_kit_pro_enqueue_frontend_css();
    }

    $script_path = LX_KIT_WOO_PATH . 'assets/js/global-services.js';
    $script_url  = LX_KIT_WOO_URL . 'assets/js/global-services.js';
    $version     = file_exists($script_path) ? filemtime($script_path) : LX_KIT_PRO_VERSION;

    wp_enqueue_script(
        'lx-woo-global-services',
        $script_url,
        ['jquery'],
        $version,
        true
    );

    $currency_symbol = function_exists('get_woocommerce_currency_symbol')
        ? html_entity_decode(wp_strip_all_tags(get_woocommerce_currency_symbol()), ENT_QUOTES, 'UTF-8')
        : '₫';

    wp_localize_script('lx-woo-global-services', 'lxGlobalServicesData', [
        'currencySymbol' => $currency_symbol,
        'currencyPos'    => get_option('woocommerce_currency_pos', 'right'),
        'thousandSep'    => function_exists('wc_get_price_thousand_separator') ? wc_get_price_thousand_separator() : '.',
        'decimalSep'     => function_exists('wc_get_price_decimal_separator') ? wc_get_price_decimal_separator() : ',',
        'decimals'       => function_exists('wc_get_price_decimals') ? (int) wc_get_price_decimals() : 0,
        'freeLabel'      => __('Miễn phí', 'lx-landing'),
        'requiredMsg'    => __('Vui lòng chọn dịch vụ bắt buộc:', 'lx-landing'),
    ]);
}
add_action('wp_enqueue_scripts', 'lx_woo_gs_enqueue_frontend_assets', 110);

/**
 * Render global service groups & add-ons table inside add-to-cart form for eligible products.
 */
function lx_woo_gs_render_product_options() {
    if (!lx_woo_is_global_services_enabled()) {
        return;
    }

    $site_mode = function_exists('lx_kit_get_field')
        ? lx_kit_get_field('lx_woo_site_mode', 'option')
        : get_option('options_lx_woo_site_mode', 'b2c');

    if ($site_mode === 'b2b' || $site_mode === 'cf7') {
        return;
    }

    global $product;
    if (!lx_woo_is_product_eligible_for_services($product) || !$product->is_purchasable() || !$product->is_in_stock()) {
        return;
    }

    $groups = lx_woo_get_service_groups();
    if (empty($groups)) {
        return;
    }

    $box_title = function_exists('lx_kit_get_field')
        ? lx_kit_get_field('lx_woo_services_box_title', 'option')
        : '';
    $box_title = trim((string) $box_title);
    if ($box_title === '') {
        $box_title = __('Tùy chọn dịch vụ kèm theo', 'lx-landing');
    }

    $box_subtitle = function_exists('lx_kit_get_field')
        ? lx_kit_get_field('lx_woo_services_box_subtitle', 'option')
        : '';
    $box_subtitle = is_string($box_subtitle) ? trim($box_subtitle) : '';

    $base_price = (float) $product->get_price();
    $initial_addons_total = 0.0;
    ?>
    <div class="lx_global_services_box"
        data-base-price="<?php echo lx_woo_gs_esc($base_price); ?>"
        data-default-base-price="<?php echo lx_woo_gs_esc($base_price); ?>"
        data-product-id="<?php echo (int) $product->get_id(); ?>">
        <input type="hidden" name="lx_services_submitted" value="1" />

        <div class="lx_srv_box_header">
            <h4 class="lx_srv_box_title">
                <i class="fa-solid fa-layer-group" aria-hidden="true"></i>
                <span><?php echo lx_woo_gs_esc($box_title); ?></span>
            </h4>
            <?php if ($box_subtitle !== '') : ?>
                <div class="lx_srv_box_subtitle lx_text_editor"><?php echo $box_subtitle; ?></div>
            <?php endif; ?>
        </div>

        <div class="lx_srv_groups">
            <?php foreach ($groups as $group_code => $group) :
                $is_or       = ($group['type'] === 'or');
                $is_required = !empty($group['required']);
                $has_default_or = false;

                // Ensure at most one default is pre-selected for "Hoặc" (single-choice) groups
                $selected_codes = [];
                foreach ($group['items'] as $item_code => $item) {
                    if (!empty($item['is_default'])) {
                        if ($is_or) {
                            if (!$has_default_or) {
                                $selected_codes[] = $item_code;
                                $has_default_or = true;
                            }
                        } else {
                            $selected_codes[] = $item_code;
                        }
                    }
                }
                if ($is_required && empty($selected_codes)) {
                    $first_code = array_key_first($group['items']);
                    if ($first_code !== null) {
                        $selected_codes[] = $first_code;
                    }
                }

                $has_selected_in_group = !empty($selected_codes);
                ?>
                <div class="lx_srv_group is-collapsed"
                    data-group-code="<?php echo lx_woo_gs_esc($group_code); ?>"
                    data-group-title="<?php echo lx_woo_gs_esc($group['title']); ?>"
                    data-group-type="<?php echo lx_woo_gs_esc($group['type']); ?>"
                    data-required="<?php echo $is_required ? '1' : '0'; ?>">

                    <div class="lx_srv_group_head">
                        <div class="lx_srv_group_title_wrap">
                            <span class="lx_srv_group_title">
                                <?php echo lx_woo_gs_esc($group['title']); ?>
                                <?php if ($is_required) : ?>
                                    <span class="lx_srv_required_star" aria-hidden="true">*</span>
                                <?php endif; ?>
                            </span>
                        </div>
                        <div class="lx_srv_group_actions">
                            <button type="button" class="lx_srv_group_toggle" aria-expanded="false" aria-label="<?php echo lx_woo_gs_esc(__('Mở rộng / Thu gọn nhóm', 'lx-landing')); ?>">
                                <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>

                    <div class="lx_srv_group_selected_summary<?php echo $has_selected_in_group ? '' : ' d-none'; ?>"></div>

                    <div class="lx_srv_group_body">
                        <?php if ($group['desc'] !== '') : ?>
                            <div class="lx_srv_group_desc"><?php echo lx_woo_gs_esc($group['desc']); ?></div>
                        <?php endif; ?>

                        <div class="lx_srv_items">
                            <?php foreach ($group['items'] as $item_code => $item) :
                                $is_checked = in_array($item_code, $selected_codes, true);
                                if ($is_checked) {
                                    $initial_addons_total += (float) $item['price'];
                                }
                                $input_name = $is_or
                                    ? 'lx_services[' . $group_code . ']'
                                    : 'lx_services[' . $group_code . '][]';
                                $price_text = $item['price'] > 0
                                    ? '+' . lx_woo_gs_format_money_plain($item['price'])
                                    : __('Miễn phí', 'lx-landing');
                                ?>
                                <label class="lx_srv_item<?php echo $is_checked ? ' is-selected' : ''; ?><?php echo $is_or ? ' is-radio' : ' is-checkbox'; ?>">
                                    <input
                                        type="<?php echo $is_or ? 'radio' : 'checkbox'; ?>"
                                        class="lx_srv_input"
                                        name="<?php echo lx_woo_gs_esc($input_name); ?>"
                                        value="<?php echo lx_woo_gs_esc($item_code); ?>"
                                        data-price="<?php echo lx_woo_gs_esc((float) $item['price']); ?>"
                                        <?php echo $is_checked ? 'checked="checked"' : ''; ?>
                                    />
                                    <span class="lx_srv_indicator" aria-hidden="true"></span>
                                    <span class="lx_srv_item_info">
                                        <span class="lx_srv_item_name"><?php echo lx_woo_gs_esc($item['name']); ?></span>
                                        <?php if ($item['desc'] !== '') : ?>
                                            <span class="lx_srv_item_desc"><?php echo lx_woo_gs_esc($item['desc']); ?></span>
                                        <?php endif; ?>
                                    </span>
                                    <span class="lx_srv_item_price<?php echo $item['price'] <= 0 ? ' is-free' : ''; ?>">
                                        <?php echo lx_woo_gs_esc($price_text); ?>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="lx_srv_error d-none" role="alert"></div>

        <div class="lx_srv_summary">
            <div class="lx_srv_summary_row">
                <span><?php echo lx_woo_gs_esc(__('Giá gốc sản phẩm:', 'lx-landing')); ?></span>
                <span class="lx_srv_base_price"><?php echo lx_woo_gs_esc(lx_woo_gs_format_money_plain($base_price)); ?></span>
            </div>
            <div class="lx_srv_summary_row">
                <span><?php echo lx_woo_gs_esc(__('Dịch vụ kèm theo:', 'lx-landing')); ?></span>
                <span class="lx_srv_addons_price"><?php echo lx_woo_gs_esc('+' . lx_woo_gs_format_money_plain($initial_addons_total)); ?></span>
            </div>
            <div class="lx_srv_summary_row is-total">
                <span><?php echo lx_woo_gs_esc(__('Đơn giá tạm tính:', 'lx-landing')); ?></span>
                <strong class="lx_srv_unit_total"><?php echo lx_woo_gs_esc(lx_woo_gs_format_money_plain($base_price + $initial_addons_total)); ?></strong>
            </div>
        </div>
    </div>
    <?php
}
add_action('woocommerce_before_add_to_cart_button', 'lx_woo_gs_render_product_options', 5);

/**
 * Parse and validate selected services from request data against server configuration.
 *
 * @param array $groups Enabled service groups.
 * @param array $request Request array (typically $_REQUEST).
 * @param bool  $use_defaults_if_not_submitted Whether to apply default selections when form wasn't submitted (e.g. shop loop add).
 * @return array{selected_items: array, services_total: float, missing_required_groups: array}
 */
function lx_woo_gs_parse_request_selection($groups, $request, $use_defaults_if_not_submitted = true) {
    $selected_items = [];
    $services_total = 0.0;
    $missing_required_groups = [];

    if (empty($groups) || !is_array($groups)) {
        return [
            'selected_items'          => $selected_items,
            'services_total'          => $services_total,
            'missing_required_groups' => $missing_required_groups,
        ];
    }

    $is_form_submitted = !empty($request['lx_services_submitted']);
    $posted_services = isset($request['lx_services']) && is_array($request['lx_services']) ? $request['lx_services'] : [];

    foreach ($groups as $group_code => $group) {
        $group_chosen = [];

        if ($is_form_submitted) {
            if (isset($posted_services[$group_code])) {
                $raw_val = $posted_services[$group_code];
                $raw_codes = is_array($raw_val) ? $raw_val : [$raw_val];
                $raw_codes = array_map('sanitize_key', array_map('wp_unslash', $raw_codes));

                foreach ($group['items'] as $item_code => $item) {
                    if (in_array($item_code, $raw_codes, true)) {
                        $group_chosen[] = $item;
                        if ($group['type'] === 'or') {
                            break;
                        }
                    }
                }
            }
        } elseif ($use_defaults_if_not_submitted) {
            foreach ($group['items'] as $item_code => $item) {
                if (!empty($item['is_default'])) {
                    $group_chosen[] = $item;
                    if ($group['type'] === 'or') {
                        break;
                    }
                }
            }
            if (!empty($group['required']) && empty($group_chosen) && !empty($group['items'])) {
                $first_item = reset($group['items']);
                if (is_array($first_item)) {
                    $group_chosen[] = $first_item;
                }
            }
        }

        if (!empty($group['required']) && empty($group_chosen)) {
            $missing_required_groups[] = $group['title'];
        }

        foreach ($group_chosen as $chosen_item) {
            $price = (float) $chosen_item['price'];
            $services_total += $price;
            $selected_items[] = [
                'group_code'  => $group['code'],
                'group_title' => $group['title'],
                'item_code'   => $chosen_item['code'],
                'item_name'   => $chosen_item['name'],
                'item_price'  => $price,
            ];
        }
    }

    return [
        'selected_items'          => $selected_items,
        'services_total'          => $services_total,
        'missing_required_groups' => $missing_required_groups,
    ];
}

/**
 * Pass through add-to-cart validation without blocking; selected options are saved separately.
 */
function lx_woo_gs_validate_add_to_cart($passed, $product_id, $quantity, $variation_id = 0, $variations = []) {
    return $passed;
}
add_filter('woocommerce_add_to_cart_validation', 'lx_woo_gs_validate_add_to_cart', 20, 5);

/**
 * Attach selected service names & prices to cart item data.
 */
function lx_woo_gs_add_cart_item_data($cart_item_data, $product_id, $variation_id) {
    if (!lx_woo_is_global_services_enabled()) {
        return $cart_item_data;
    }

    $target_id = ($variation_id > 0) ? (int) $variation_id : (int) $product_id;
    $product = wc_get_product($target_id);
    if (!lx_woo_is_product_eligible_for_services($product)) {
        return $cart_item_data;
    }

    $groups = lx_woo_get_service_groups();
    if (empty($groups)) {
        return $cart_item_data;
    }

    $parsed = lx_woo_gs_parse_request_selection($groups, $_REQUEST, true);
    if (!empty($parsed['selected_items'])) {
        $cart_item_data['lx_global_services'] = [
            'items'               => $parsed['selected_items'],
            'services_total'      => (float) $parsed['services_total'],
            'base_price_snapshot' => (float) $product->get_price(),
        ];
    }

    return $cart_item_data;
}
add_filter('woocommerce_add_cart_item_data', 'lx_woo_gs_add_cart_item_data', 20, 3);

/**
 * Restore global services data from WooCommerce session.
 */
function lx_woo_gs_get_cart_item_from_session($cart_item, $values, $key) {
    if (isset($values['lx_global_services']) && is_array($values['lx_global_services'])) {
        $cart_item['lx_global_services'] = $values['lx_global_services'];
    }
    return $cart_item;
}
add_filter('woocommerce_get_cart_item_from_session', 'lx_woo_gs_get_cart_item_from_session', 20, 3);

/**
 * Add selected services total to cart item unit price (runs after Flash Sale priority 99).
 */
function lx_woo_gs_calculate_cart_item_totals($cart) {
    if (is_admin() && !wp_doing_ajax()) {
        return;
    }
    if (!lx_woo_is_global_services_enabled() || !($cart instanceof WC_Cart)) {
        return;
    }

    foreach ($cart->get_cart() as $cart_item_key => $cart_item) {
        if (empty($cart_item['lx_global_services']['items']) || !isset($cart_item['data']) || !($cart_item['data'] instanceof WC_Product)) {
            continue;
        }

        $product = $cart_item['data'];
        $fs_price = $product->get_meta('_lx_fs_calculated_price');

        if ($fs_price !== '') {
            $base_price = (float) $fs_price;
        } else {
            $stored_base = $product->get_meta('_lx_gs_base_price');
            if ($stored_base !== '') {
                $base_price = (float) $stored_base;
            } else {
                $base_price = (float) $product->get_price();
                $product->add_meta_data('_lx_gs_base_price', $base_price, true);
            }
        }

        $services_total = isset($cart_item['lx_global_services']['services_total'])
            ? (float) $cart_item['lx_global_services']['services_total']
            : 0.0;

        $product->add_meta_data('_lx_gs_resolved_base_price', $base_price, true);
        $product->set_price($base_price + $services_total);

        if (isset($cart->cart_contents[$cart_item_key]['lx_global_services'])) {
            $cart->cart_contents[$cart_item_key]['lx_global_services']['base_price_snapshot'] = $base_price;
        }
    }
}
add_action('woocommerce_before_calculate_totals', 'lx_woo_gs_calculate_cart_item_totals', 110, 1);

/**
 * Display selected services and base price in Cart, Mini Cart and Checkout item data.
 */
function lx_woo_gs_display_cart_item_data($item_data, $cart_item) {
    if (empty($cart_item['lx_global_services']['items']) || !is_array($cart_item['lx_global_services']['items'])) {
        return $item_data;
    }

    $base_price = isset($cart_item['lx_global_services']['base_price_snapshot'])
        ? (float) $cart_item['lx_global_services']['base_price_snapshot']
        : 0.0;

    if ($base_price <= 0 && isset($cart_item['data']) && $cart_item['data'] instanceof WC_Product) {
        $resolved = $cart_item['data']->get_meta('_lx_gs_resolved_base_price');
        if ($resolved !== '') {
            $base_price = (float) $resolved;
        }
    }

    if ($base_price > 0) {
        $item_data[] = [
            'key'     => __('Giá gốc SP', 'lx-landing'),
            'value'   => lx_woo_gs_format_money_plain($base_price),
            'display' => lx_woo_gs_format_money_plain($base_price),
        ];
    }

    foreach ($cart_item['lx_global_services']['items'] as $srv) {
        $group_title = isset($srv['group_title']) ? (string) $srv['group_title'] : '';
        $item_name   = isset($srv['item_name']) ? (string) $srv['item_name'] : '';
        $item_price  = isset($srv['item_price']) ? (float) $srv['item_price'] : 0.0;

        $label = $group_title !== '' ? ($group_title . ' — ' . $item_name) : $item_name;
        $val   = $item_price > 0
            ? ('+' . lx_woo_gs_format_money_plain($item_price))
            : __('Miễn phí', 'lx-landing');

        $item_data[] = [
            'key'     => '+ ' . $label,
            'value'   => $val,
            'display' => $val,
        ];
    }

    return $item_data;
}
add_filter('woocommerce_get_item_data', 'lx_woo_gs_display_cart_item_data', 20, 2);

/**
 * Save base unit price and attached service names + prices to Order Line Item Meta
 * for WooCommerce Order Admin, Emails, Account View Order, and Invoice Reconciliation.
 */
function lx_woo_gs_save_order_line_item_meta($item, $cart_item_key, $values, $order) {
    if (empty($values['lx_global_services']['items']) || !is_array($values['lx_global_services']['items'])) {
        return;
    }

    $base_price = 0.0;
    if (isset($values['data']) && $values['data'] instanceof WC_Product) {
        $resolved = $values['data']->get_meta('_lx_gs_resolved_base_price');
        if ($resolved !== '') {
            $base_price = (float) $resolved;
        }
    }
    if ($base_price <= 0 && isset($values['lx_global_services']['base_price_snapshot'])) {
        $base_price = (float) $values['lx_global_services']['base_price_snapshot'];
    }

    $services_total = isset($values['lx_global_services']['services_total'])
        ? (float) $values['lx_global_services']['services_total']
        : 0.0;
    $services_items = $values['lx_global_services']['items'];

    // Structured hidden meta for programmatic invoice rendering & reconciliation
    $item->add_meta_data('_lx_base_unit_price', $base_price, true);
    $item->add_meta_data('_lx_services_total', $services_total, true);
    $item->add_meta_data('_lx_services_data', $services_items, true);

    // Human-readable meta for WooCommerce Admin Orders, Emails, Thank You & Account View Order
    $item->add_meta_data(__('Giá gốc sản phẩm', 'lx-landing'), lx_woo_gs_format_money_plain($base_price), true);

    foreach ($services_items as $srv) {
        $group_title = isset($srv['group_title']) ? (string) $srv['group_title'] : '';
        $item_name   = isset($srv['item_name']) ? (string) $srv['item_name'] : '';
        $item_price  = isset($srv['item_price']) ? (float) $srv['item_price'] : 0.0;

        $meta_key = '+ ' . ($group_title !== '' ? ($group_title . ' — ' . $item_name) : $item_name);
        $meta_val = $item_price > 0
            ? ('+' . lx_woo_gs_format_money_plain($item_price))
            : __('Miễn phí', 'lx-landing');

        $item->add_meta_data($meta_key, $meta_val, false);
    }
}
add_action('woocommerce_checkout_create_order_line_item', 'lx_woo_gs_save_order_line_item_meta', 20, 4);
