<?php
/**
 * WooCommerce Product Loop Quick Swatches
 *
 * Renders compact variation swatches (Color / Image / Button) directly inside
 * variable product cards so shoppers can switch variations (price & image) and
 * add to cart / buy now without navigating to the single product page.
 *
 * @package LXLanding
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Check whether loop Quick Swatches are enabled in LX Woo Settings.
 *
 * Disabled automatically in non-cart site modes (B2B, CF7, BCT).
 *
 * @return bool
 */
function lx_woo_is_loop_swatches_enabled() {
    if (!class_exists('WooCommerce')) {
        return false;
    }

    if (function_exists('lx_woo_is_not_declared_bct_mode') && lx_woo_is_not_declared_bct_mode()) {
        return false;
    }

    $site_mode = function_exists('lx_get_field')
        ? (string) lx_get_field('lx_woo_site_mode', 'option')
        : (function_exists('get_field') ? (string) get_field('lx_woo_site_mode', 'option') : (string) get_option('options_lx_woo_site_mode', 'b2c'));

    if ($site_mode !== '' && $site_mode !== 'b2c') {
        return false;
    }

    $btn_style = function_exists('lx_get_field')
        ? (string) lx_get_field('lx_woo_loop_add_to_cart_style', 'option')
        : (function_exists('get_field') ? (string) get_field('lx_woo_loop_add_to_cart_style', 'option') : (string) get_option('options_lx_woo_loop_add_to_cart_style', 'icon_pill'));

    if ($btn_style === 'hidden') {
        return false;
    }

    $raw = function_exists('lx_get_field')
        ? lx_get_field('lx_woo_enable_loop_swatches', 'option')
        : (function_exists('get_field') ? get_field('lx_woo_enable_loop_swatches', 'option') : get_option('options_lx_woo_enable_loop_swatches', null));

    return ($raw === null || $raw === '') ? true : !($raw === false || $raw === 0 || $raw === '0');
}

/**
 * Escape string safely in UTF-8 without WP default esc_* helpers.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function lx_woo_ls_esc($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Build compact variations payload for a variable product card.
 *
 * @param WC_Product_Variable $product Variable product instance.
 * @return array
 */
function lx_woo_get_loop_variations_payload($product) {
    $raw_variations = $product->get_available_variations();
    if (empty($raw_variations) || !is_array($raw_variations)) {
        return [];
    }

    $payload = [];
    foreach ($raw_variations as $v) {
        $var_id = isset($v['variation_id']) ? (int) $v['variation_id'] : 0;
        if ($var_id <= 0) {
            continue;
        }

        $reg_price  = isset($v['display_regular_price']) ? (float) $v['display_regular_price'] : 0.0;
        $disp_price = isset($v['display_price']) ? (float) $v['display_price'] : 0.0;

        $price_html = !empty($v['price_html']) ? (string) $v['price_html'] : '';
        if ($price_html === '' && $disp_price > 0) {
            if ($reg_price > $disp_price) {
                $price_html = wc_format_sale_price(wc_price($reg_price), wc_price($disp_price));
            } else {
                $price_html = wc_price($disp_price);
            }
        }

        $sale_pct = 0;
        if ($reg_price > 0 && $reg_price > $disp_price && $disp_price > 0) {
            $sale_pct = (int) round((($reg_price - $disp_price) / $reg_price) * 100);
        }

        $image_id  = isset($v['image_id']) ? (int) $v['image_id'] : 0;
        $image_src = '';
        if ($image_id > 0) {
            $thumb_url = wp_get_attachment_image_url($image_id, 'large');
            if ($thumb_url) {
                $image_src = $thumb_url;
            }
        }
        if ($image_src === '' && !empty($v['image']['src'])) {
            $image_src = (string) $v['image']['src'];
        }

        $in_stock = !empty($v['is_in_stock']) && !empty($v['is_purchasable']) && $disp_price > 0;

        $payload[] = [
            'id'         => $var_id,
            'attrs'      => isset($v['attributes']) && is_array($v['attributes']) ? $v['attributes'] : [],
            'price_html' => $price_html,
            'image_src'  => $image_src,
            'in_stock'   => $in_stock,
            'sale_pct'   => $sale_pct,
        ];
    }

    return $payload;
}

/**
 * Pick the initial variation for a variable product card (matches default_attributes or first in-stock).
 *
 * @param WC_Product_Variable $product    Variable product instance.
 * @param array               $variations Compact variations payload.
 * @return array|null
 */
function lx_woo_resolve_initial_loop_variation($product, $variations) {
    if (empty($variations)) {
        return null;
    }

    $defaults = $product->get_default_attributes();
    if (!empty($defaults) && is_array($defaults)) {
        foreach ($variations as $variation) {
            if (empty($variation['in_stock'])) {
                continue;
            }
            $matched = true;
            foreach ($defaults as $attr_key => $attr_val) {
                $full_key = 'attribute_' . sanitize_title($attr_key);
                $v_val    = isset($variation['attrs'][$full_key]) ? (string) $variation['attrs'][$full_key] : '';
                if ($v_val !== '' && $v_val !== (string) $attr_val) {
                    $matched = false;
                    break;
                }
            }
            if ($matched) {
                return $variation;
            }
        }
    }

    foreach ($variations as $variation) {
        if (!empty($variation['in_stock'])) {
            return $variation;
        }
    }

    return $variations[0];
}

/**
 * Add helper class `lx_has_loop_swatches` to variable product cards when Quick Swatches are active.
 *
 * @param array      $classes Post classes.
 * @param WC_Product $product Product instance.
 * @return array
 */
function lx_woo_loop_swatches_post_class($classes, $product) {
    if (!lx_woo_is_loop_swatches_enabled() || !($product instanceof WC_Product) || !$product->is_type('variable')) {
        return $classes;
    }

    if (!in_array('lx_has_loop_swatches', $classes, true)) {
        $classes[] = 'lx_has_loop_swatches';
    }

    return $classes;
}
add_filter('woocommerce_post_class', 'lx_woo_loop_swatches_post_class', 26, 2);

/**
 * Render Quick Swatches inside `.lx_product_content` on variable product cards.
 */
function lx_woo_render_loop_swatches() {
    if (!lx_woo_is_loop_swatches_enabled()) {
        return;
    }

    global $product;
    if (!($product instanceof WC_Product) || !$product->is_type('variable')) {
        return;
    }

    $attributes = $product->get_variation_attributes();
    $variations = lx_woo_get_loop_variations_payload($product);
    if (empty($attributes) || empty($variations)) {
        return;
    }

    $initial_var    = lx_woo_resolve_initial_loop_variation($product, $variations);
    $initial_attrs  = ($initial_var && isset($initial_var['attrs'])) ? $initial_var['attrs'] : [];
    $initial_var_id = ($initial_var && isset($initial_var['id'])) ? (int) $initial_var['id'] : 0;
    $product_id     = (int) $product->get_id();
    $variations_json = wp_json_encode($variations);
    if (!$variations_json) {
        $variations_json = '[]';
    }

    $rows_html = [];
    foreach ($attributes as $attribute_name => $options) {
        if (empty($options) || !is_array($options)) {
            continue;
        }

        $attr_key   = 'attribute_' . sanitize_title($attribute_name);
        $attr_label = wc_attribute_label($attribute_name, $product);

        $selected_val = isset($initial_attrs[$attr_key]) ? (string) $initial_attrs[$attr_key] : '';
        $items_data   = [];

        if (taxonomy_exists($attribute_name)) {
            $terms = wc_get_product_terms($product_id, $attribute_name, ['fields' => 'all']);
            if (is_array($terms)) {
                foreach ($terms as $term) {
                    if (!in_array($term->slug, $options, true)) {
                        continue;
                    }
                    $items_data[] = [
                        'value' => (string) $term->slug,
                        'label' => (string) apply_filters('woocommerce_variation_option_name', $term->name, $term, $attribute_name, $product),
                    ];
                }
            }
        } else {
            foreach ($options as $option) {
                $option_str = (string) $option;
                $items_data[] = [
                    'value' => $option_str,
                    'label' => (string) apply_filters('woocommerce_variation_option_name', $option_str, null, $attribute_name, $product),
                ];
            }
        }

        if (empty($items_data)) {
            continue;
        }

        if ($selected_val === '' && !empty($items_data[0]['value'])) {
            $selected_val = (string) $items_data[0]['value'];
        }

        ob_start();
        ?>
        <div class="lx_loop_swatch_row" data-attribute-name="<?php echo lx_woo_ls_esc($attr_key); ?>">
            <select class="lx_loop_swatch_select"
                    name="<?php echo lx_woo_ls_esc($attr_key); ?>"
                    aria-label="<?php echo lx_woo_ls_esc($attr_label); ?>"
                    title="<?php echo lx_woo_ls_esc($attr_label); ?>">
                <?php foreach ($items_data as $item) :
                    $val_esc   = lx_woo_ls_esc($item['value']);
                    $label_esc = lx_woo_ls_esc($item['label']);
                    $is_sel    = ($selected_val !== '' && $selected_val === $item['value']);
                    ?>
                    <option value="<?php echo $val_esc; ?>"<?php echo $is_sel ? ' selected="selected"' : ''; ?>><?php echo $label_esc; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php
        $rows_html[] = ob_get_clean();
    }

    if (empty($rows_html)) {
        return;
    }

    $wrap_cls = 'lx_loop_swatches' . (count($rows_html) === 1 ? ' is-single-attr' : '');
    ?>
    <div class="<?php echo lx_woo_ls_esc($wrap_cls); ?>"
         data-product-id="<?php echo $product_id; ?>"
         data-selected-variation="<?php echo $initial_var_id; ?>"
         data-variations="<?php echo lx_woo_ls_esc($variations_json); ?>">
        <?php echo implode('', $rows_html); ?>
        <div class="lx_loop_swatch_notice" role="status" aria-live="polite"></div>
    </div>
    <?php
}
add_action('woocommerce_after_shop_loop_item_title', 'lx_woo_render_loop_swatches', 18);

/**
 * Enqueue Quick Swatches script on frontend pages.
 */
function lx_woo_enqueue_loop_swatches_assets() {
    if (is_admin() || !lx_woo_is_loop_swatches_enabled()) {
        return;
    }

    $script_path = LX_WOO_PATH . 'assets/js/loop-swatches.js';
    $script_url  = LX_WOO_URL . 'assets/js/loop-swatches.js';
    $version     = file_exists($script_path) ? (string) filemtime($script_path) : CHILD_THEME_VERSION;

    wp_enqueue_script(
        'lx-woo-loop-swatches',
        $script_url,
        ['jquery'],
        $version,
        true
    );

    wp_localize_script('lx-woo-loop-swatches', 'lxLoopSwatchesData', [
        'ajaxUrl'     => admin_url('admin-ajax.php'),
        'nonce'       => wp_create_nonce('lx_loop_swatches_nonce'),
        'checkoutUrl' => function_exists('wc_get_checkout_url') ? wc_get_checkout_url() : '',
        'i18n'        => [
            'selectOption' => __('Vui lòng chọn biến thể còn hàng.', 'lx-landing'),
            'outOfStock'   => __('Biến thể này tạm hết hàng.', 'lx-landing'),
            'addError'     => __('Không thể thêm sản phẩm vào giỏ.', 'lx-landing'),
        ],
    ]);
}
add_action('wp_enqueue_scripts', 'lx_woo_enqueue_loop_swatches_assets', 113);

/**
 * Handle AJAX Add to Cart / Quick Buy for a selected variation from a product card.
 */
function lx_woo_ajax_loop_add_variation_to_cart() {
    check_ajax_referer('lx_loop_swatches_nonce', 'security');

    if (!class_exists('WooCommerce') || !lx_woo_is_loop_swatches_enabled() || !function_exists('WC') || !WC()->cart) {
        wp_send_json_error(['message' => __('Giỏ hàng chưa sẵn sàng.', 'lx-landing')]);
    }

    $product_id   = isset($_POST['product_id']) ? (int) $_POST['product_id'] : 0;
    $variation_id = isset($_POST['variation_id']) ? (int) $_POST['variation_id'] : 0;
    $quantity     = isset($_POST['quantity']) ? max(1, (int) $_POST['quantity']) : 1;
    $is_quick_buy = !empty($_POST['quick_buy']);

    if ($product_id <= 0 || $variation_id <= 0) {
        wp_send_json_error(['message' => __('Vui lòng chọn đầy đủ biến thể sản phẩm.', 'lx-landing')]);
    }

    $product   = wc_get_product($product_id);
    $variation = wc_get_product($variation_id);
    if (!($product instanceof WC_Product) || !($variation instanceof WC_Product_Variation) || (int) $variation->get_parent_id() !== $product_id) {
        wp_send_json_error(['message' => __('Biến thể sản phẩm không hợp lệ.', 'lx-landing')]);
    }

    if (!$variation->is_purchasable() || !$variation->is_in_stock()) {
        wp_send_json_error(['message' => __('Biến thể này hiện đã hết hàng.', 'lx-landing')]);
    }

    $variations = [];
    foreach ($_POST as $key => $val) {
        if (strpos((string) $key, 'attribute_') === 0) {
            $variations[sanitize_text_field(wp_unslash($key))] = sanitize_text_field(wp_unslash($val));
        }
    }

    // Fill any single/any-value attribute from the variation itself if missing
    $var_attrs = $variation->get_variation_attributes();
    foreach ($var_attrs as $attr_key => $attr_val) {
        if (empty($variations[$attr_key]) && $attr_val !== '') {
            $variations[$attr_key] = $attr_val;
        }
    }

    $passed_validation = apply_filters('woocommerce_add_to_cart_validation', true, $product_id, $quantity, $variation_id, $variations);
    if (!$passed_validation) {
        $errors = wc_get_notices('error');
        wc_clear_notices();
        $err_msg = !empty($errors) && isset($errors[0]['notice'])
            ? wp_strip_all_tags($errors[0]['notice'])
            : __('Không thể thêm sản phẩm vào giỏ hàng.', 'lx-landing');
        wp_send_json_error(['message' => $err_msg]);
    }

    $cart_item_key = WC()->cart->add_to_cart($product_id, $quantity, $variation_id, $variations);
    if (!$cart_item_key) {
        $errors = wc_get_notices('error');
        wc_clear_notices();
        $err_msg = !empty($errors) && isset($errors[0]['notice'])
            ? wp_strip_all_tags($errors[0]['notice'])
            : __('Không thể thêm sản phẩm vào giỏ hàng.', 'lx-landing');
        wp_send_json_error(['message' => $err_msg]);
    }

    do_action('woocommerce_ajax_added_to_cart', $product_id);

    if ($is_quick_buy && WC()->session) {
        $notices = WC()->session->get('wc_notices', []);
        if (is_array($notices) && !empty($notices['success'])) {
            unset($notices['success']);
            WC()->session->set('wc_notices', $notices);
        }
    }

    ob_start();
    woocommerce_mini_cart();
    $mini_cart = ob_get_clean();

    $fragments = apply_filters(
        'woocommerce_add_to_cart_fragments',
        [
            'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini_cart . '</div>',
        ]
    );

    wp_send_json_success([
        'fragments'   => $fragments,
        'cart_hash'   => WC()->cart->get_cart_hash(),
        'checkoutUrl' => function_exists('wc_get_checkout_url') ? wc_get_checkout_url() : '',
    ]);
}
add_action('wp_ajax_lx_loop_add_variation_to_cart', 'lx_woo_ajax_loop_add_variation_to_cart');
add_action('wp_ajax_nopriv_lx_loop_add_variation_to_cart', 'lx_woo_ajax_loop_add_variation_to_cart');
