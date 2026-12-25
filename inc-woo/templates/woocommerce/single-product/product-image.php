<?php
/**
 * Single Product Image
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/single-product/product-image.php.
 *
 * @see     https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 10.5.0
 */

defined( 'ABSPATH' ) || exit;

// Note: `wc_get_gallery_image_html` was added in WC 3.3.2 and did not exist prior. This check protects against theme overrides being used on older versions of WC.
if ( ! function_exists( 'wc_get_gallery_image_html' ) ) {
	return;
}

global $product;

$columns           = apply_filters( 'woocommerce_product_thumbnails_columns', 4 );
$post_thumbnail_id = $product->get_image_id();
$wrapper_classes   = apply_filters(
	'woocommerce_single_product_image_gallery_classes',
	array(
		'woocommerce-product-gallery',
		'woocommerce-product-gallery--' . ( $post_thumbnail_id ? 'with-images' : 'without-images' ),
		'woocommerce-product-gallery--columns-' . absint( $columns ),
		'images',
		'lx_product_gallery'
	)
);
?>
<div class="<?php echo esc_attr( implode( ' ', array_map( 'sanitize_html_class', $wrapper_classes ) ) ); ?>" data-columns="<?php echo esc_attr( $columns ); ?>" style="opacity: 0; transition: opacity .25s ease-in-out;">
	<div class="lx_gallery_container">
        <figure class="woocommerce-product-gallery__wrapper lx_main_slider">
            <?php
            $video_iframe = function_exists('get_field') ? get_field('lx_woo_product_gallery_video_iframe') : '';
            $video_thumb_id = function_exists('get_field') ? get_field('lx_woo_product_gallery_video_thumb') : '';
            
            if ($video_iframe && $video_thumb_id) {
                $video_thumb_url = wp_get_attachment_image_url($video_thumb_id, 'woocommerce_single');
                echo '<div class="lx_main_slide lx_slide_video" data-iframe="' . esc_attr($video_iframe) . '">';
                echo '  <div class="lx_video_gallery_item">';
                echo '      <img src="' . esc_url($video_thumb_url) . '" alt="Video thumbnail" class="wp-post-image" />';
                echo '      <div class="lx_gallery_play_btn"><i class="fa-solid fa-play"></i></div>';
                echo '      <div class="lx_gallery_video_wrapper" style="display:none;"></div>';
                echo '  </div>';
                echo '</div>';
            }

            if ( $post_thumbnail_id ) {
                $html = wc_get_gallery_image_html( $post_thumbnail_id, true );
            } else {
                $html  = '<div class="woocommerce-product-gallery__image--placeholder">';
                $html .= sprintf( '<img src="%s" alt="%s" class="wp-post-image" />', esc_url( wc_placeholder_img_src( 'woocommerce_single' ) ), esc_html__( 'Awaiting product image', 'lx-landing' ) );
                $html .= '</div>';
            }

            echo '<div class="lx_main_slide">' . apply_filters( 'woocommerce_single_product_image_thumbnail_html', $html, $post_thumbnail_id ) . '</div>';

            // Add gallery images to the main slider
            $attachment_ids = $product->get_gallery_image_ids();
            if ( $attachment_ids && $post_thumbnail_id ) {
                foreach ( $attachment_ids as $attachment_id ) {
                    echo '<div class="lx_main_slide">' . apply_filters( 'woocommerce_single_product_image_thumbnail_html', wc_get_gallery_image_html( $attachment_id ), $attachment_id ) . '</div>';
                }
            }
            ?>
        </figure>
        
        <?php do_action( 'woocommerce_product_thumbnails' ); ?>
    </div>
</div>

<!-- Custom Popup Modal for Product Gallery -->
<div class="lx_gallery_custom_modal" style="display: none;">
    <div class="lx_gallery_custom_modal_overlay"></div>
    <div class="lx_gallery_custom_modal_content">
        <button class="lx_gallery_custom_modal_close">&times;</button>
        <div class="lx_gallery_custom_modal_body"></div>
    </div>
</div>
