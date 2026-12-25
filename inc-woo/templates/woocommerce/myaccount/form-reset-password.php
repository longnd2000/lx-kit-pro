<?php
/**
 * Lost password reset form.
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/myaccount/form-reset-password.php.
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
				do_action( 'woocommerce_before_reset_password_form' ); 
				?>

				<div class="lx_form_panel active">
					<div class="lx_login_header">
						<div class="lx_icon_top">
							<i class="fas fa-key"></i>
						</div>
						<h2><?php esc_html_e( 'Đặt lại mật khẩu', 'lx-landing' ); ?></h2>
						<p><?php echo apply_filters( 'woocommerce_reset_password_message', esc_html__( 'Vui lòng nhập mật khẩu mới của bạn bên dưới để hoàn tất quá trình khôi phục tài khoản.', 'lx-landing' ) ); ?></p>
					</div>

					<form method="post" class="woocommerce-ResetPassword lost_reset_password">

						<div class="lx_form_group">
							<label for="password_1"><?php esc_html_e( 'Mật khẩu mới', 'lx-landing' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span><span class="screen-reader-text"><?php esc_html_e( 'Required', 'lx-landing' ); ?></span></label>
							<div class="lx_input_wrapper">
								<i class="fas fa-lock"></i>
								<input type="password" class="woocommerce-Input woocommerce-Input--text input-text" name="password_1" id="password_1" autocomplete="new-password" placeholder="Nhập mật khẩu mới..." required aria-required="true" />
								<span class="lx_show_password" onclick="lx_toggle_password(this)"><i class="fas fa-eye"></i></span>
							</div>
						</div>

						<div class="lx_form_group">
							<label for="password_2"><?php esc_html_e( 'Xác nhận mật khẩu mới', 'lx-landing' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span><span class="screen-reader-text"><?php esc_html_e( 'Required', 'lx-landing' ); ?></span></label>
							<div class="lx_input_wrapper">
								<i class="fas fa-lock"></i>
								<input type="password" class="woocommerce-Input woocommerce-Input--text input-text" name="password_2" id="password_2" autocomplete="new-password" placeholder="Nhập lại mật khẩu mới..." required aria-required="true" />
								<span class="lx_show_password" onclick="lx_toggle_password(this)"><i class="fas fa-eye"></i></span>
							</div>
						</div>

						<input type="hidden" name="reset_key" value="<?php echo esc_attr( $args['key'] ); ?>" />
						<input type="hidden" name="reset_login" value="<?php echo esc_attr( $args['login'] ); ?>" />

						<?php do_action( 'woocommerce_resetpassword_form' ); ?>

						<div class="lx_submit_row">
							<input type="hidden" name="wc_reset_password" value="true" />
							<button type="submit" class="woocommerce-Button button<?php echo esc_attr( wc_wp_theme_get_element_class_name( 'button' ) ? ' ' . wc_wp_theme_get_element_class_name( 'button' ) : '' ); ?>" value="<?php esc_attr_e( 'Save', 'lx-landing' ); ?>"><?php esc_html_e( 'CẬP NHẬT MẬT KHẨU', 'lx-landing' ); ?></button>
						</div>

						<?php wp_nonce_field( 'reset_password', 'woocommerce-reset-password-nonce' ); ?>

					</form>
				</div>

			</div>

		</div>
	</div>
</section>

<script>
function lx_toggle_password(el) {
    var wrapper = el.closest('.lx_input_wrapper');
    var input = wrapper.querySelector('input');
    var icon = el.querySelector('i');
    
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
    }
}
</script>

<?php
do_action( 'woocommerce_after_reset_password_form' );

