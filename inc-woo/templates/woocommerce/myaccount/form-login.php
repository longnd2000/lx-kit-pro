<?php
/**
 * Login Form
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/myaccount/form-login.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @see     https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 9.9.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

$reg_enabled = ( 'yes' === get_option( 'woocommerce_enable_myaccount_registration' ) );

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

<?php
$is_registering = isset( $_POST['register'] ) ? true : false;
?>

				<!-- Login Form -->
				<div id="lx_login_form" class="lx_form_panel <?php echo $is_registering ? '' : 'active'; ?>" style="<?php echo $is_registering ? 'display: none;' : 'display: block;'; ?>">
					<div class="lx_login_header">
						<div class="lx_icon_top">
							<i class="fas fa-lock"></i>
						</div>
						<h2><?php esc_html_e( 'Đăng nhập', 'lx-landing' ); ?></h2>
						<p><?php esc_html_e( 'Chào mừng bạn quay trở lại!', 'lx-landing' ); ?></p>
					</div>

					<form class="woocommerce-form woocommerce-form-login login" method="post" novalidate>
						<?php do_action( 'woocommerce_login_form_start' ); ?>

						<div class="lx_form_group">
							<label for="username"><?php esc_html_e( 'Địa chỉ Email', 'lx-landing' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span><span class="screen-reader-text"><?php esc_html_e( 'Required', 'lx-landing' ); ?></span></label>
							<div class="lx_input_wrapper">
								<i class="fas fa-envelope"></i>
								<input type="email" class="input-text" name="username" id="username" autocomplete="username" value="<?php echo ( ! empty( $_POST['username'] ) && is_string( $_POST['username'] ) ) ? esc_attr( wp_unslash( $_POST['username'] ) ) : ''; ?>" placeholder="Nhập địa chỉ email của bạn" required aria-required="true" />
							</div>
						</div>

						<div class="lx_form_group">
							<label for="password"><?php esc_html_e( 'Mật khẩu', 'lx-landing' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span><span class="screen-reader-text"><?php esc_html_e( 'Required', 'lx-landing' ); ?></span></label>
							<div class="lx_input_wrapper">
								<i class="fas fa-lock"></i>
								<input class="input-text" type="password" name="password" id="password" autocomplete="current-password" placeholder="Nhập mật khẩu" required aria-required="true" />
								<span class="lx_show_password" onclick="lx_toggle_password(this)"><i class="fas fa-eye"></i></span>
							</div>
						</div>

						<?php do_action( 'woocommerce_login_form' ); ?>

						<div class="lx_login_meta">
							<label class="lx_rememberme">
								<input name="rememberme" type="checkbox" id="rememberme" value="forever" /> <span><?php esc_html_e( 'Ghi nhớ đăng nhập', 'lx-landing' ); ?></span>
							</label>
							<a href="<?php echo esc_url( wp_lostpassword_url() ); ?>" class="lx_lost_password"><?php esc_html_e( 'Quên mật khẩu?', 'lx-landing' ); ?></a>
						</div>

						<div class="lx_submit_row">
							<?php wp_nonce_field( 'woocommerce-login', 'woocommerce-login-nonce' ); ?>
							<?php if ( ! empty( $_GET['redirect'] ) ) : ?>
								<input type="hidden" name="redirect" value="<?php echo esc_url( wp_unslash( $_GET['redirect'] ) ); ?>" />
							<?php endif; ?>
							<button type="submit" class="woocommerce-Button woocommerce-button button<?php echo esc_attr( wc_wp_theme_get_element_class_name( 'button' ) ? ' ' . wc_wp_theme_get_element_class_name( 'button' ) : '' ); ?> woocommerce-form-login__submit" name="login" value="Login"><?php esc_html_e( 'ĐĂNG NHẬP', 'lx-landing' ); ?></button>
						</div>

						<?php if ( $reg_enabled ) : ?>
							<div class="lx_form_switch">
								<span><?php esc_html_e( 'Chưa có tài khoản?', 'lx-landing' ); ?></span>
								<a href="#" onclick="lx_toggle_form('register'); return false;"><?php esc_html_e( 'Đăng ký ngay', 'lx-landing' ); ?></a>
							</div>
						<?php endif; ?>

						<?php do_action( 'woocommerce_login_form_end' ); ?>
					</form>
				</div>

				<!-- Register Form -->
				<?php if ( $reg_enabled ) : ?>
					<div id="lx_register_form" class="lx_form_panel <?php echo $is_registering ? 'active' : ''; ?>" style="<?php echo $is_registering ? 'display: block;' : 'display: none;'; ?>">
						<div class="lx_login_header">
							<div class="lx_icon_top">
								<i class="fas fa-user-plus"></i>
							</div>
							<h2><?php esc_html_e( 'Đăng ký', 'lx-landing' ); ?></h2>
							<p><?php esc_html_e( 'Tạo tài khoản mới để trải nghiệm dịch vụ tốt nhất.', 'lx-landing' ); ?></p>
						</div>

						<form method="post" class="woocommerce-form woocommerce-form-register register" <?php do_action( 'woocommerce_register_form_tag' ); ?> novalidate>
							<?php do_action( 'woocommerce_register_form_start' ); ?>

							<div class="lx_form_group">
								<label for="reg_billing_first_name"><?php esc_html_e( 'Họ Tên', 'lx-landing' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span><span class="screen-reader-text"><?php esc_html_e( 'Required', 'lx-landing' ); ?></span></label>
								<div class="lx_input_wrapper">
									<i class="fas fa-user"></i>
									<input type="text" class="input-text" name="billing_first_name" id="reg_billing_first_name" value="<?php echo ( ! empty( $_POST['billing_first_name'] ) && is_string( $_POST['billing_first_name'] ) ) ? esc_attr( wp_unslash( $_POST['billing_first_name'] ) ) : ''; ?>" placeholder="Nhập họ và tên của bạn" required aria-required="true" />
								</div>
							</div>

							<div class="lx_form_group">
								<label for="reg_billing_phone"><?php esc_html_e( 'Số điện thoại', 'lx-landing' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span><span class="screen-reader-text"><?php esc_html_e( 'Required', 'lx-landing' ); ?></span></label>
								<div class="lx_input_wrapper">
									<i class="fas fa-phone"></i>
									<input type="tel" class="input-text" name="billing_phone" id="reg_billing_phone" value="<?php echo ( ! empty( $_POST['billing_phone'] ) && is_string( $_POST['billing_phone'] ) ) ? esc_attr( wp_unslash( $_POST['billing_phone'] ) ) : ''; ?>" placeholder="Nhập số điện thoại của bạn" required aria-required="true" />
								</div>
							</div>

							<div class="lx_form_group">
								<label for="reg_email"><?php esc_html_e( 'Địa chỉ Email', 'lx-landing' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span><span class="screen-reader-text"><?php esc_html_e( 'Required', 'lx-landing' ); ?></span></label>
								<div class="lx_input_wrapper">
									<i class="fas fa-envelope"></i>
									<input type="email" class="input-text" name="email" id="reg_email" autocomplete="email" value="<?php echo ( ! empty( $_POST['email'] ) && is_string( $_POST['email'] ) ) ? esc_attr( wp_unslash( $_POST['email'] ) ) : ''; ?>" placeholder="Nhập địa chỉ email của bạn" required aria-required="true" />
								</div>
							</div>

							<?php do_action( 'lx_woocommerce_register_form_before_password' ); ?>

							<div class="lx_form_group">
								<label for="reg_password"><?php esc_html_e( 'Mật khẩu', 'lx-landing' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span><span class="screen-reader-text"><?php esc_html_e( 'Required', 'lx-landing' ); ?></span></label>
								<div class="lx_input_wrapper">
									<i class="fas fa-lock"></i>
									<input type="password" class="input-text" name="password" id="reg_password" autocomplete="new-password" placeholder="Nhập mật khẩu" required aria-required="true" />
									<span class="lx_show_password" onclick="lx_toggle_password(this)"><i class="fas fa-eye"></i></span>
								</div>
							</div>

							<div class="lx_form_group">
								<label for="reg_password_confirm"><?php esc_html_e( 'Xác nhận mật khẩu', 'lx-landing' ); ?>&nbsp;<span class="required" aria-hidden="true">*</span><span class="screen-reader-text"><?php esc_html_e( 'Required', 'lx-landing' ); ?></span></label>
								<div class="lx_input_wrapper">
									<i class="fas fa-lock"></i>
									<input type="password" class="input-text" name="password_confirm" id="reg_password_confirm" autocomplete="new-password" placeholder="Xác nhận lại mật khẩu" required aria-required="true" />
									<span class="lx_show_password" onclick="lx_toggle_password(this)"><i class="fas fa-eye"></i></span>
								</div>
							</div>

							<?php do_action( 'woocommerce_register_form' ); ?>

							<div class="lx_submit_row">
								<?php wp_nonce_field( 'woocommerce-register', 'woocommerce-register-nonce' ); ?>
								<?php if ( ! empty( $_GET['redirect'] ) ) : ?>
									<input type="hidden" name="redirect" value="<?php echo esc_url( wp_unslash( $_GET['redirect'] ) ); ?>" />
								<?php endif; ?>
								<button type="submit" class="woocommerce-Button woocommerce-button button<?php echo esc_attr( wc_wp_theme_get_element_class_name( 'button' ) ? ' ' . wc_wp_theme_get_element_class_name( 'button' ) : '' ); ?> woocommerce-form-register__submit" name="register" value="Register"><?php esc_html_e( 'ĐĂNG KÝ NGAY', 'lx-landing' ); ?></button>
							</div>

							<div class="lx_form_switch">
								<span><?php esc_html_e( 'Đã có tài khoản?', 'lx-landing' ); ?></span>
								<a href="#" onclick="lx_toggle_form('login'); return false;"><?php esc_html_e( 'Đăng nhập', 'lx-landing' ); ?></a>
							</div>

							<?php do_action( 'woocommerce_register_form_end' ); ?>
						</form>
					</div>
				<?php endif; ?>

			</div>

		</div>
	</div>
</section>

<script>
function lx_toggle_form(type) {
	var loginForm = document.getElementById('lx_login_form');
	var registerForm = document.getElementById('lx_register_form');
	
	if (type === 'register') {
		loginForm.classList.remove('active');
		loginForm.style.display = 'none';
		if (registerForm) {
			registerForm.classList.add('active');
			registerForm.style.display = 'block';
		}
	} else {
		if (registerForm) {
			registerForm.classList.remove('active');
			registerForm.style.display = 'none';
		}
		loginForm.classList.add('active');
		loginForm.style.display = 'block';
	}
}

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

<?php do_action( 'woocommerce_after_customer_login_form' ); ?>

