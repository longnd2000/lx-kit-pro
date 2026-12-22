<?php
/**
 * Order again button
 *
 * Cross-theme WooCommerce template provided by LX Kit Pro.
 *
 * @see https://woocommerce.com/document/template-structure/
 * @package LXKitPro
 * @version 7.8.0
 */

defined('ABSPATH') || exit;

if (function_exists('lx_woo_can_order_again') && !lx_woo_can_order_again($order)) {
    return;
}

$raw_order_again_url = function_exists('lx_woo_get_order_again_url')
    ? lx_woo_get_order_again_url($order)
    : html_entity_decode((string) $order_again_url, ENT_QUOTES, 'UTF-8');

$btn_class = isset($wp_button_class) ? (string) $wp_button_class : '';
?>

<p class="order-again">
	<a href="<?php echo htmlspecialchars($raw_order_again_url, ENT_QUOTES, 'UTF-8'); ?>" class="button<?php echo htmlspecialchars($btn_class, ENT_QUOTES, 'UTF-8'); ?> lx-btn-order-again">
		<?php echo htmlspecialchars(__('Đặt lại đơn hàng', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
	</a>
</p>
