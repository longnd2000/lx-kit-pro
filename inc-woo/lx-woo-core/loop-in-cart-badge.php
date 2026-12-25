<?php
/**
 * WooCommerce Product Loop "In Cart" Badge
 *
 * Displays an "Đã có trong giỏ" badge with quantity and highlights the product card
 * border when the product is currently in the WooCommerce cart. Synchronizes
 * dynamically via WooCommerce cart fragments (cache & AJAX compatible).
 *
 * @package LXLanding
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Check whether the loop "In Cart" badge feature is enabled in LX Woo Settings.
 *
 * Disabled automatically in non-cart site modes (B2B, CF7, BCT).
 *
 * @return bool
 */
function lx_woo_is_in_cart_badge_enabled() {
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

    $raw = function_exists('lx_get_field')
        ? lx_get_field('lx_woo_enable_in_cart_badge', 'option')
        : (function_exists('get_field') ? get_field('lx_woo_enable_in_cart_badge', 'option') : get_option('options_lx_woo_enable_in_cart_badge', null));

    return ($raw === null || $raw === '') ? true : !($raw === false || $raw === 0 || $raw === '0');
}

/**
 * Build a map of [product_id => total_qty] from the current WooCommerce cart.
 *
 * Sums quantities across variations under their parent product_id.
 *
 * @return array
 */
function lx_woo_get_cart_product_qty_map() {
    $map = [];

    if (!function_exists('WC') || !WC()->cart) {
        return $map;
    }

    foreach (WC()->cart->get_cart() as $cart_item) {
        $pid = isset($cart_item['product_id']) ? (int) $cart_item['product_id'] : 0;
        $qty = isset($cart_item['quantity']) ? (int) $cart_item['quantity'] : 0;

        if ($pid > 0 && $qty > 0) {
            if (!isset($map[$pid])) {
                $map[$pid] = 0;
            }
            $map[$pid] += $qty;
        }
    }

    return $map;
}

/**
 * Get the current cart quantity for a given product ID.
 *
 * @param int $product_id Product ID.
 * @return int
 */
function lx_woo_get_product_cart_qty($product_id) {
    $product_id = (int) $product_id;
    if ($product_id <= 0) {
        return 0;
    }

    $map = lx_woo_get_cart_product_qty_map();
    return isset($map[$product_id]) ? (int) $map[$product_id] : 0;
}

/**
 * Add `lx-in-cart` class to product loop items currently in the cart.
 *
 * @param array      $classes Existing post classes.
 * @param WC_Product $product Product instance.
 * @return array
 */
function lx_woo_loop_in_cart_post_class($classes, $product) {
    if (!lx_woo_is_in_cart_badge_enabled() || !($product instanceof WC_Product)) {
        return $classes;
    }

    $qty = lx_woo_get_product_cart_qty($product->get_id());
    if ($qty > 0 && !in_array('lx-in-cart', $classes, true)) {
        $classes[] = 'lx-in-cart';
    }

    return $classes;
}
add_filter('woocommerce_post_class', 'lx_woo_loop_in_cart_post_class', 25, 2);

/**
 * Render the "Đã có trong giỏ" badge inside the product card content (above action buttons).
 */
function lx_woo_render_loop_in_cart_badge() {
    if (!lx_woo_is_in_cart_badge_enabled()) {
        return;
    }

    global $product;
    if (!($product instanceof WC_Product)) {
        return;
    }

    $product_id = (int) $product->get_id();
    $qty        = lx_woo_get_product_cart_qty($product_id);
    $is_in_cart = ($qty > 0);
    $label_text = $is_in_cart
        ? __('Đã có trong giỏ', 'lx-landing') . ' (' . $qty . ')'
        : '';
    ?>
    <div class="lx_in_cart_badge<?php echo $is_in_cart ? ' is-active' : ''; ?>"
         data-product-id="<?php echo (int) $product_id; ?>"
         aria-hidden="<?php echo $is_in_cart ? 'false' : 'true'; ?>">
        <i class="fa-solid fa-bag-shopping" aria-hidden="true"></i>
        <span class="lx_in_cart_badge_text"><?php echo htmlspecialchars($label_text, ENT_QUOTES, 'UTF-8'); ?></span>
    </div>
    <?php
}
add_action('woocommerce_after_shop_loop_item_title', 'lx_woo_render_loop_in_cart_badge', 20);

/**
 * Build the hidden JSON script tag holding the live cart product-quantity map.
 *
 * @return string
 */
function lx_woo_get_cart_qty_map_script_html() {
    $json = wp_json_encode(lx_woo_get_cart_product_qty_map());
    if (!$json || $json === '[]') {
        $json = '{}';
    }
    return '<script type="application/json" class="lx-cart-product-qty-map">' . $json . '</script>';
}

/**
 * Output the initial cart product-quantity map in the footer.
 */
function lx_woo_render_cart_qty_map_footer() {
    if (is_admin() || !lx_woo_is_in_cart_badge_enabled()) {
        return;
    }

    echo lx_woo_get_cart_qty_map_script_html();
}
add_action('wp_footer', 'lx_woo_render_cart_qty_map_footer', 35);

/**
 * Include the cart product-quantity map in WooCommerce AJAX cart fragments.
 *
 * @param array $fragments Existing fragments.
 * @return array
 */
function lx_woo_in_cart_badge_fragments($fragments) {
    if (!lx_woo_is_in_cart_badge_enabled()) {
        return $fragments;
    }

    $fragments['script.lx-cart-product-qty-map'] = lx_woo_get_cart_qty_map_script_html();
    return $fragments;
}
add_filter('woocommerce_add_to_cart_fragments', 'lx_woo_in_cart_badge_fragments');

/**
 * Enqueue frontend sync script for loop "In Cart" badges.
 */
function lx_woo_enqueue_in_cart_badge_assets() {
    if (is_admin() || !lx_woo_is_in_cart_badge_enabled()) {
        return;
    }

    $script_path = LX_WOO_PATH . 'assets/js/loop-in-cart-badge.js';
    $script_url  = LX_WOO_URL . 'assets/js/loop-in-cart-badge.js';
    $version     = file_exists($script_path) ? (string) filemtime($script_path) : CHILD_THEME_VERSION;

    wp_enqueue_script(
        'lx-woo-loop-in-cart-badge',
        $script_url,
        ['jquery'],
        $version,
        true
    );

    wp_localize_script('lx-woo-loop-in-cart-badge', 'lxInCartBadgeData', [
        'i18n' => [
            'inCart' => __('Đã có trong giỏ', 'lx-landing'),
        ],
    ]);
}
add_action('wp_enqueue_scripts', 'lx_woo_enqueue_in_cart_badge_assets', 112);
