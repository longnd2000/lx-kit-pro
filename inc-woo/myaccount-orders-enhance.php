<?php
/**
 * LX Kit Pro — My Account Orders Actions & Product Review Modal
 *
 * Cross-theme WooCommerce My Account enhancement (Flatsome, Elementor, LX Landing, any theme):
 * - Renders clean action buttons (View, Order Again, Pay, Cancel, Review) via WooCommerce hooks.
 * - Renders a product review selector modal for completed orders when reviews are enabled.
 * - Enqueues self-contained CSS + inline SVG icons so it works on any theme without Font Awesome.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Check whether product reviews are enabled in WooCommerce (and optional LX theme setting).
 *
 * @return bool
 */
function lx_kit_woo_is_reviews_enabled()
{
    if (function_exists('lx_woo_is_reviews_enabled')) {
        return (bool) lx_woo_is_reviews_enabled();
    }

    $acf_val = get_option('options_lx_woo_enable_reviews', null);
    if ($acf_val !== null && $acf_val !== false && $acf_val !== '' && !$acf_val) {
        return false;
    }

    return get_option('woocommerce_enable_reviews', 'no') === 'yes';
}

/**
 * Enqueue cross-theme CSS for My Account Orders actions, Order Again, and Review Modal.
 */
add_action('wp_enqueue_scripts', 'lx_kit_woo_myaccount_enqueue_assets', 30);
function lx_kit_woo_myaccount_enqueue_assets()
{
    if (!function_exists('is_account_page')) {
        return;
    }

    $is_target = is_account_page()
        || (function_exists('is_wc_endpoint_url') && is_wc_endpoint_url('view-order'))
        || (function_exists('is_order_received_page') && is_order_received_page());

    if (!$is_target) {
        return;
    }

    $css_path = LX_KIT_PRO_PATH . 'assets/css/lx-kit-woo-myaccount.css';
    if (file_exists($css_path)) {
        wp_enqueue_style(
            'lx-kit-woo-myaccount',
            LX_KIT_PRO_URL . 'assets/css/lx-kit-woo-myaccount.css',
            array(),
            (string) filemtime($css_path)
        );
    }
}

/**
 * Guard My Account orders query against missing/zero posts_per_page option
 * (otherwise WooCommerce HPOS executes LIMIT 0, 0 and hides all customer orders).
 *
 * @param array $args WooCommerce orders query args.
 * @return array
 */
add_filter('woocommerce_my_account_my_orders_query', 'lx_kit_woo_ensure_orders_query_limit', 20);
function lx_kit_woo_ensure_orders_query_limit($args)
{
    if (!is_array($args)) {
        return $args;
    }

    if (array_key_exists('limit', $args)) {
        if ((int) $args['limit'] === 0) {
            $args['limit'] = 10;
        }
    } elseif ((int) get_option('posts_per_page', 10) <= 0) {
        $args['limit'] = 10;
    }

    return $args;
}

/**
 * Remove duplicate payment/reviews columns if added by other plugins or snippets.
 *
 * @param array $columns Existing My Account orders table columns.
 * @return array
 */
add_filter('woocommerce_account_orders_columns', 'lx_kit_woo_remove_payment_and_reviews_columns', 9999);
function lx_kit_woo_remove_payment_and_reviews_columns($columns)
{
    unset($columns['order-payment']);
    unset($columns['order-reviews']);
    unset($columns['payment']);
    unset($columns['reviews']);
    unset($columns['order-payment-status']);
    unset($columns['order-review']);
    unset($columns['review']);
    return $columns;
}

/**
 * Render My Account orders actions column with Order Again & Product Review modal trigger.
 *
 * @param WC_Order $order Order object.
 */
add_action('woocommerce_my_account_my_orders_column_order-actions', 'lx_kit_woo_render_order_actions_column');
function lx_kit_woo_render_order_actions_column($order)
{
    if (!($order instanceof WC_Order)) {
        return;
    }

    $actions         = wc_get_account_orders_actions($order);
    $order_id        = (int) $order->get_id();
    $reviews_enabled = lx_kit_woo_is_reviews_enabled();

    $review_products = array();
    if ($reviews_enabled && $order->has_status('completed') && $order->get_meta('_is_wallet_deposit') !== 'yes' && $order->get_meta('_is_wallet_withdrawal') !== 'yes') {
        foreach ($order->get_items() as $item) {
            $product = is_callable(array($item, 'get_product')) ? $item->get_product() : false;
            if ($product instanceof WC_Product) {
                $review_products[] = $product;
            }
        }
    }

    $svg_repeat = '<svg viewBox="0 0 512 512" aria-hidden="true" focusable="false"><path d="M463.5 224H472c13.3 0 24-10.7 24-24V72c0-9.7-5.8-18.5-14.8-22.2s-19.3-1.7-26.2 5.2L413.4 96.6c-87.6-86.5-228.7-86.2-315.8 1c-87.5 87.5-87.5 229.3 0 316.8s229.3 87.5 316.8 0c12.5-12.5 12.5-32.8 0-45.3s-32.8-12.5-45.3 0c-62.5 62.5-163.8 62.5-226.3 0s-62.5-163.8 0-226.3c62.2-62.2 162.7-62.5 225.3-1L327 183c-6.9 6.9-8.9 17.2-5.2 26.2s12.5 14.8 22.2 14.8H463.5z"/></svg>';
    $svg_star   = '<svg viewBox="0 0 576 512" aria-hidden="true" focusable="false"><path d="M316.9 18C311.6 7 300.4 0 288.1 0s-23.4 7-28.8 18L195 150.3 51.4 171.5c-12 1.8-22 10.2-25.7 21.7s-.7 24.2 7.9 32.7L137.8 329 113.2 474.7c-2 12 3 24.2 12.9 31.3s23 8 33.8 2.3l128.3-68.5 128.3 68.5c10.8 5.7 23.9 4.9 33.8-2.3s14.9-19.3 12.9-31.3L438.5 329 542.7 225.9c8.6-8.5 11.7-21.2 7.9-32.7s-13.7-19.9-25.7-21.7L381.2 150.3 316.9 18z"/></svg>';

    echo '<div class="lx-order-actions-wrapper">';

    if (!empty($actions)) {
        foreach ($actions as $key => $action) {
            $action_key  = (string) $key;
            $action_name = isset($action['name']) ? (string) $action['name'] : '';
            $aria_label  = !empty($action['aria-label']) ? (string) $action['aria-label'] : $action_name;

            if ($action_key === 'order-again') {
                echo '<a href="' . htmlspecialchars($action['url'], ENT_QUOTES, 'UTF-8') . '" id="lx-order-action-' . htmlspecialchars($action_key, ENT_QUOTES, 'UTF-8') . '-' . $order_id . '" class="woocommerce-button button ' . htmlspecialchars($action_key, ENT_QUOTES, 'UTF-8') . ' lx-has-svg-icon" title="' . htmlspecialchars($action_name, ENT_QUOTES, 'UTF-8') . '" aria-label="' . htmlspecialchars($aria_label, ENT_QUOTES, 'UTF-8') . '">' . $svg_repeat . '</a>';
                continue;
            }

            echo '<a href="' . htmlspecialchars($action['url'], ENT_QUOTES, 'UTF-8') . '" id="lx-order-action-' . htmlspecialchars($action_key, ENT_QUOTES, 'UTF-8') . '-' . $order_id . '" class="woocommerce-button button ' . htmlspecialchars($action_key, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($action_name, ENT_QUOTES, 'UTF-8') . '</a>';
        }
    }

    if (!empty($review_products)) {
        $review_title = __('Đánh giá sản phẩm', 'lx-landing');
        echo '<button type="button" id="lx-order-review-toggle-btn-' . $order_id . '" class="button review lx-order-review-toggle-btn lx-has-svg-icon" data-order-id="' . $order_id . '" title="' . htmlspecialchars($review_title, ENT_QUOTES, 'UTF-8') . '" aria-label="' . htmlspecialchars($review_title, ENT_QUOTES, 'UTF-8') . '">' . $svg_star . '</button>';
    }

    echo '</div>';

    if (!empty($review_products)) {
        ?>
        <div class="lx-order-reviews-modal-data" id="reviews-modal-<?php echo $order_id; ?>" style="display: none;">
            <div class="lx-modal-overlay" id="lx-modal-overlay-<?php echo $order_id; ?>"></div>
            <div class="lx-modal-content">
                <div class="lx-modal-header">
                    <h4><?php echo htmlspecialchars(__('Đánh giá sản phẩm', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></h4>
                    <button type="button" id="lx-modal-close-btn-<?php echo $order_id; ?>" class="lx-modal-close-btn" aria-label="<?php echo htmlspecialchars(__('Đóng', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>">&times;</button>
                </div>
                <div class="lx-modal-body">
                    <ul class="lx-review-products-list">
                        <?php foreach ($review_products as $product) :
                            $image_id   = $product->get_image_id();
                            $image_url  = $image_id ? wp_get_attachment_image_url($image_id, 'thumbnail') : wc_placeholder_img_src();
                            $product_id = (int) $product->get_id();
                            ?>
                            <li class="lx-review-product-item">
                                <div class="lx-review-product-info">
                                    <img src="<?php echo htmlspecialchars($image_url, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($product->get_name(), ENT_QUOTES, 'UTF-8'); ?>" />
                                    <span class="product-name"><?php echo htmlspecialchars($product->get_name(), ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                                <a href="<?php echo htmlspecialchars($product->get_permalink(), ENT_QUOTES, 'UTF-8'); ?>#reviews" id="lx-review-link-btn-<?php echo $order_id; ?>-<?php echo $product_id; ?>" class="button review-link-btn">
                                    <?php echo htmlspecialchars(__('Đánh giá', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
        <?php
    }
}

/**
 * Footer script for toggling the My Account order reviews overlay modal.
 */
add_action('wp_footer', 'lx_kit_woo_myaccount_reviews_modal_script');
function lx_kit_woo_myaccount_reviews_modal_script()
{
    if (!function_exists('is_account_page') || !is_account_page() || !lx_kit_woo_is_reviews_enabled()) {
        return;
    }
    ?>
    <script type="text/javascript">
    jQuery(document).ready(function($) {
        $(document).on('click', '.lx-order-review-toggle-btn', function(e) {
            e.preventDefault();
            var orderId = $(this).data('order-id');
            var $modal = $('#reviews-modal-' + orderId);
            if ($modal.length > 0) {
                if (!$modal.parent().is('body')) {
                    $modal.appendTo('body');
                }
                $modal.css('display', 'flex').hide().fadeIn(200);
                $('body').css('overflow', 'hidden');
            }
        });

        $(document).on('click', '.lx-modal-close-btn, .lx-modal-overlay', function(e) {
            e.preventDefault();
            var $modal = $(this).closest('.lx-order-reviews-modal-data');
            $modal.fadeOut(200, function() {
                $('body').css('overflow', '');
            });
        });
    });
    </script>
    <?php
}
