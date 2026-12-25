<?php
/**
 * View Order
 *
 * Shows the details of a particular order on the account page.
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/myaccount/view-order.php.
 *
 * @package WooCommerce\Templates
 * @version 10.6.0
 */

defined( 'ABSPATH' ) || exit;

$notes       = $order->get_customer_order_notes();
$orders_url  = wc_get_account_endpoint_url( 'orders' );
$status_slug = $order->get_status();
?>
<div class="lx_view_order_header">
	<a href="<?php echo esc_url( $orders_url ); ?>" class="lx_btn_back_orders">
		<i class="fa-solid fa-arrow-left"></i> <?php esc_html_e( 'Quay lại danh sách đơn hàng', 'lx-landing' ); ?>
	</a>
</div>

<p class="lx_order_status_summary order-status-<?php echo esc_attr( $status_slug ); ?>">
<?php
echo wp_kses_post(
	apply_filters(
		'woocommerce_order_details_status',
		sprintf(
			/* translators: 1: order number 2: order date 3: order status */
			esc_html__( 'Order #%1$s was placed on %2$s and is currently %3$s.', 'woocommerce' ),
			'<mark class="order-number">' . $order->get_order_number() . '</mark>',
			'<mark class="order-date">' . wc_format_datetime( $order->get_date_created() ) . '</mark>',
			'<mark class="order-status status-' . esc_attr( $status_slug ) . '">' . wc_get_order_status_name( $status_slug ) . '</mark>'
		),
		$order
	)
);
?>
</p>

<?php if ( $notes ) : ?>
	<h2><?php esc_html_e( 'Order updates', 'woocommerce' ); ?></h2>
	<ol class="woocommerce-OrderUpdates commentlist notes">
		<?php foreach ( $notes as $note ) : ?>
		<li class="woocommerce-OrderUpdate comment note">
			<div class="woocommerce-OrderUpdate-inner comment_container">
				<div class="woocommerce-OrderUpdate-text comment-text">
					<p class="woocommerce-OrderUpdate-meta meta"><?php echo date_i18n( esc_html__( 'l jS \o\f F Y, h:ia', 'woocommerce' ), strtotime( $note->comment_date ) ); ?></p>
					<div class="woocommerce-OrderUpdate-description description">
						<?php echo wp_kses_post( wpautop( wptexturize( $note->comment_content ) ) ); ?>
					</div>
					<div class="clear"></div>
				</div>
				<div class="clear"></div>
			</div>
		</li>
		<?php endforeach; ?>
	</ol>
<?php endif; ?>

<?php do_action( 'woocommerce_view_order', $order_id ); ?>
