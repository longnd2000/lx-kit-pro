<?php
/**
 * Single Product Thumbnails
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/single-product/product-thumbnails.php.
 *
 * @see         https://woocommerce.com/document/template-structure/
 * @package     WooCommerce\Templates
 * @version     9.8.0
 */

defined( 'ABSPATH' ) || exit;

// Note: `wc_get_gallery_image_html` was added in WC 3.3.2 and did not exist prior. This check protects against theme overrides being used on older versions of WC.
if ( ! function_exists( 'wc_get_gallery_image_html' ) ) {
	return;
}

global $product;

if ( ! $product || ! $product instanceof WC_Product ) {
	return;
}

$attachment_ids = $product->get_gallery_image_ids();
$post_thumbnail_id = $product->get_image_id();

$video_iframe = function_exists('get_field') ? get_field('lx_woo_product_gallery_video_iframe') : '';
$video_thumb_id = function_exists('get_field') ? get_field('lx_woo_product_gallery_video_thumb') : '';
$has_video = $video_iframe && $video_thumb_id;

if ( ($attachment_ids || $has_video) && $post_thumbnail_id ) {
    ?>
    <div class="lx_thumb_slider_wrap">
        <div class="lx_thumb_slider">
            <?php
            if ($has_video) {
                echo '<div class="lx_thumb_item lx_thumb_video"><div class="lx_thumb_inner">';
                echo wp_get_attachment_image( $video_thumb_id, 'woocommerce_thumbnail' );
                echo '<div class="lx_thumb_play_btn"><i class="fa-solid fa-play"></i></div>';
                echo '</div></div>';
            }

            // Main image as first thumb
            echo '<div class="lx_thumb_item"><div class="lx_thumb_inner">' . wp_get_attachment_image( $post_thumbnail_id, 'woocommerce_thumbnail' ) . '</div></div>';

            foreach ( $attachment_ids as $attachment_id ) {
                echo '<div class="lx_thumb_item"><div class="lx_thumb_inner">' . wp_get_attachment_image( $attachment_id, 'woocommerce_thumbnail' ) . '</div></div>';
            }
            ?>
        </div>
        <div class="lx_thumb_nav">
            <button class="lx_prev"><i class="fas fa-chevron-left"></i></button>
            <button class="lx_next"><i class="fas fa-chevron-right"></i></button>
        </div>
    </div>
    <?php
}
