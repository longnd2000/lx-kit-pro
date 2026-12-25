<?php
/**
 * WooCommerce Global Side Cart Drawer (Giỏ hàng trượt AJAX)
 *
 * Renders the slide-over cart drawer across frontend pages (except Checkout),
 * synchronizes via WooCommerce fragments, and binds Header / Mobile / Auto-open triggers.
 *
 * @package LXLanding
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Check whether the global Side Cart drawer is enabled in LX Woo Settings.
 *
 * Disabled automatically in non-cart site modes (B2B, CF7, BCT).
 *
 * @return bool
 */
function lx_woo_is_side_cart_enabled() {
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
        ? lx_get_field('lx_woo_enable_side_cart', 'option')
        : (function_exists('get_field') ? get_field('lx_woo_enable_side_cart', 'option') : get_option('options_lx_woo_enable_side_cart', null));

    return ($raw === null || $raw === '') ? true : !($raw === false || $raw === 0 || $raw === '0');
}

/**
 * Check whether Side Cart auto-open and floating FAB button are enabled.
 *
 * @return bool
 */
function lx_woo_is_side_cart_auto_open() {
    $raw = function_exists('lx_get_field')
        ? lx_get_field('lx_woo_side_cart_auto_open', 'option')
        : (function_exists('get_field') ? get_field('lx_woo_side_cart_auto_open', 'option') : get_option('options_lx_woo_side_cart_auto_open', null));

    if ($raw === null || $raw === '') {
        return true;
    }

    return !($raw === false || $raw === 0 || $raw === '0');
}

/**
 * Check whether floating trigger FAB button should be displayed (merged with auto-open setting).
 *
 * @return bool
 */
function lx_woo_is_side_cart_fab_enabled() {
    return lx_woo_is_side_cart_auto_open();
}

/**
 * Render global Side Cart drawer markup in wp_footer.
 */
function lx_woo_render_global_side_cart() {
    if (is_admin() || !lx_woo_is_side_cart_enabled()) {
        return;
    }

    if (function_exists('lx_woo_ui_is_woo_page') && !lx_woo_ui_is_woo_page()) {
        return;
    }

    if (function_exists('is_checkout') && is_checkout()) {
        return;
    }

    if (!function_exists('lx_woo_render_floating_cart_dropdown')) {
        return;
    }

    $auto_open  = lx_woo_is_side_cart_auto_open();
    $in_cta     = function_exists('lx_conv_should_render_side_cart_in_cta') && lx_conv_should_render_side_cart_in_cta();
    $show_fab   = lx_woo_is_side_cart_fab_enabled() && !$in_cta;
    $cart_count = (function_exists('WC') && WC()->cart) ? (int) WC()->cart->get_cart_contents_count() : 0;
    ?>
    <div class="lx_woo_cart_v1_wrap lx_side_cart_global" data-auto-open="<?php echo $auto_open ? '1' : '0'; ?>">
        <?php if ($show_fab) : ?>
            <button type="button"
                    class="lx_woo_cart_trigger"
                    aria-label="<?php echo htmlspecialchars(__('Mở giỏ hàng', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>">
                <i class="fa-solid fa-bag-shopping" aria-hidden="true"></i>
                <span class="lx-cart-count <?php echo ($cart_count > 0) ? 'has-items' : ''; ?>"><?php echo (int) $cart_count; ?></span>
            </button>
        <?php endif; ?>

        <div class="lx_woo_cart_panel_overlay"></div>

        <aside class="lx_woo_cart_panel"
               role="dialog"
               aria-modal="true"
               aria-label="<?php echo htmlspecialchars(__('Giỏ hàng của bạn', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>">
            <div class="lx_woo_cart_panel_content">
                <?php lx_woo_render_floating_cart_dropdown(); ?>
            </div>
        </aside>
    </div>
    <?php
}
add_action('wp_footer', 'lx_woo_render_global_side_cart', 38);

/**
 * Enqueue Side Cart JS on frontend pages.
 */
function lx_woo_enqueue_side_cart_assets() {
    if (is_admin() || !lx_woo_is_side_cart_enabled()) {
        return;
    }

    if (function_exists('lx_woo_ui_is_woo_page') && !lx_woo_ui_is_woo_page()) {
        return;
    }

    if (function_exists('is_checkout') && is_checkout()) {
        return;
    }

    $script_path = LX_WOO_PATH . 'assets/js/side-cart.js';
    $script_url  = LX_WOO_URL . 'assets/js/side-cart.js';
    $version     = file_exists($script_path) ? (string) filemtime($script_path) : CHILD_THEME_VERSION;

    wp_enqueue_script(
        'lx-woo-side-cart',
        $script_url,
        ['jquery'],
        $version,
        true
    );

    wp_localize_script('lx-woo-side-cart', 'lxSideCartData', [
        'ajaxUrl'  => admin_url('admin-ajax.php'),
        'autoOpen' => lx_woo_is_side_cart_auto_open() ? 1 : 0,
    ]);
}
add_action('wp_enqueue_scripts', 'lx_woo_enqueue_side_cart_assets', 114);
