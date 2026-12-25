<?php
/**
 * Lost password confirmation text.
 *
 * @package WooCommerce/Templates
 * @version 3.9.0
 */

defined( 'ABSPATH' ) || exit;

?>

<section class="lx_section lx_login_register_section">
	<div class="container">
		<div class="lx_login_container">

			<div class="lx_login_card_wrapper">
				
				<?php 
				/**
				 * Moving WooCommerce notices inside the card
				 */
				do_action( 'woocommerce_before_customer_login_form' ); 
				?>

				<div class="lx_form_panel active lx_confirmation_panel">
					<div class="lx_login_header">
						<div class="lx_icon_top lx_success">
							<i class="fas fa-check-circle"></i>
						</div>
						<h2><?php esc_html_e( 'Đã gửi yêu cầu!', 'lx-landing' ); ?></h2>
						<div class="lx_confirmation_message">
							<?php echo apply_filters( 'woocommerce_lost_password_confirmation_message', esc_html__( 'Một email đặt lại mật khẩu đã được gửi đến địa chỉ email cho tài khoản của bạn, nhưng có thể mất vài phút để xuất hiện trong hộp thư đến của bạn. Vui lòng đợi ít nhất 10 phút trước khi thử một lần nữa.', 'lx-landing' ) ); ?>
						</div>
					</div>

					<div class="lx_submit_row">
						<a href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>" class="button"><?php esc_html_e( 'QUAY LẠI ĐĂNG NHẬP', 'lx-landing' ); ?></a>
					</div>
				</div>

			</div>

		</div>
	</div>
</section>


