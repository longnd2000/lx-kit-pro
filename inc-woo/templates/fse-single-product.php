<?php
/**
 * FSE Block Theme Wrapper for LX Kit Pro Single Product Template
 *
 * Dùng khi theme đang kích hoạt là Block Theme (như Twenty Twenty-Five)
 * để giữ nguyên header/footer block của theme nhưng hiển thị template
 * single-product của LX Kit Pro kèm CSS/JS riêng.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

// Tắt lớp tương thích FSE của WooCommerce vì file này render template PHP classic
// (content-single-product.php), tránh bị remove_default_hooks() xóa mất ảnh, tiêu đề, giá và nút mua hàng.
add_filter('woocommerce_disable_compatibility_layer', '__return_true', 99);

$header_html = function_exists('do_blocks') ? do_blocks('<!-- wp:template-part {"slug":"header","tagName":"header"} /-->') : '';
$footer_html = function_exists('do_blocks') ? do_blocks('<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->') : '';
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div class="wp-site-blocks">
    <?php echo $header_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    <main class="lx-woo-fse-main">
        <div class="lx-woo-fse-container woocommerce">
            <?php
            if (function_exists('wc_print_notices')) {
                wc_print_notices();
            }
            while (have_posts()) :
                the_post();
                global $post, $product;
                if (function_exists('wc_setup_product_data')) {
                    $product = wc_setup_product_data($post);
                } elseif (function_exists('wc_get_product')) {
                    $product = wc_get_product(get_the_ID());
                }
                wc_get_template_part('content', 'single-product');
            endwhile;
            ?>
        </div>
    </main>
    <?php echo $footer_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
<?php wp_footer(); ?>
</body>
</html>
