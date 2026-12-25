<?php
/**
 * Lost password form
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/myaccount/form-lost-password.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @see https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 9.2.0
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
				do_action( 'woocommerce_before_lost_password_form' ); 
				?>

				<div class="lx_form_panel active">
					<div class="lx_login_header">
						<div class="lx_icon_top">
							<i class="fas fa-lock-open"></i>
						</div>
						<h2><?php esc_html_e( 'Quên mật khẩu', 'lx-landing' ); ?></h2>
						<p><?php echo apply_filters( 'woocommerce_lost_password_message', esc_html__( 'Vui lòng nhập địa chỉ email của bạn. Bạn sẽ nhận được một liên kết để tạo mật khẩu mới qua email.', 'lx-landing' ) ); ?></p><?php // @codingStandardsIgnoreLine ?>
					</div>

					<form method="post" class="woocommerce-ResetPassword lost_reset_password">

						<div class="lx_form_group">
							<label for="user_login"><?php esc_html_e( 'Địa chỉ Email', 'lx-landing' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span><span class="screen-reader-text"><?php esc_html_e( 'Required', 'lx-landing' ); ?></span></label>
							<div class="lx_input_wrapper">
								<i class="fas fa-envelope"></i>
								<input class="woocommerce-Input woocommerce-Input--text input-text" type="text" name="user_login" id="user_login" autocomplete="username" placeholder="Nhập email của bạn..." required aria-required="true" />
							</div>
						</div>

						<?php do_action( 'woocommerce_lostpassword_form' ); ?>

						<div class="lx_submit_row">
							<input type="hidden" name="wc_reset_password" value="true" />
							<button type="submit" class="woocommerce-Button button<?php echo esc_attr( wc_wp_theme_get_element_class_name( 'button' ) ? ' ' . wc_wp_theme_get_element_class_name( 'button' ) : '' ); ?>" value="<?php esc_attr_e( 'Reset password', 'lx-landing' ); ?>"><?php esc_html_e( 'ĐẶT LẠI MẬT KHẨU', 'lx-landing' ); ?></button>
						</div>

						<div class="lx_form_switch">
							<a href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>"><?php esc_html_e( 'Quay lại Đăng nhập', 'lx-landing' ); ?></a>
						</div>

						<?php wp_nonce_field( 'lost_password', 'woocommerce-lost-password-nonce' ); ?>

					</form>
				</div>

			</div>

		</div>
	</div>
</section>

<?php
do_action( 'woocommerce_after_lost_password_form' );

