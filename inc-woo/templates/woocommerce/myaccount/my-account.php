<?php
/**
 * My Account page
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/myaccount/my-account.php.
 *
 * @see     https://docs.woocommerce.com/document/template-structure/
 * @package WooCommerce/Templates
 * @version 3.5.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * My Account navigation.
 *
 * @since 2.6.0
 */
do_action( 'woocommerce_before_account_navigation' );
?>

<section class="lx_section lx_account_main_section">
	<div class="container">
		
		<div class="lx_account_container">
			<div class="lx_account_sidebar">
				<div class="lx_account_header_title">
					<h1><?php the_title(); ?></h1>
				</div>
				<?php do_action( 'woocommerce_account_navigation' ); ?>
			</div>

			<div class="lx_account_content">
				<?php do_action( 'woocommerce_after_account_navigation' ); ?>
				
				<div class="woocommerce-MyAccount-content">
					<?php
						/**
						 * My Account content.
						 *
						 * @since 2.6.0
						 */
						do_action( 'woocommerce_account_content' );
					?>
				</div>
			</div>
		</div>
		
	</div>
</section>

<?php
/**
 * Deprecated list of action hooks.
 *
 * @since 2.6.0
 */
do_action( 'woocommerce_after_my_account' );
