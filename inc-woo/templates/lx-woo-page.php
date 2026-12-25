<?php
/**
 * Template Name: LX Kit Pro — WooCommerce Page
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

// Tắt lớp tương thích FSE của WooCommerce khi render archive/shop classic PHP
add_filter('woocommerce_disable_compatibility_layer', '__return_true', 99);

ob_start();
if (function_exists('wc_print_notices')) {
    wc_print_notices();
}
if (function_exists('is_shop') && (is_shop() || is_product_taxonomy()) && function_exists('woocommerce_content')) {
    do_action('woocommerce_before_main_content');
    woocommerce_content();
    do_action('woocommerce_after_main_content');
} else {
    while (have_posts()) :
        the_post();
        is_singular('product') ? wc_get_template_part('content', 'single-product') : the_content();
    endwhile;
}
$content = ob_get_clean();

if (function_exists('wp_is_block_theme') && wp_is_block_theme()) :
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
        <?php echo do_blocks('<!-- wp:template-part {"slug":"header","tagName":"header"} /-->'); ?>
        <main class="lx-woo-fse-main"><div class="lx-woo-fse-container woocommerce"><?php echo $content; ?></div></main>
        <?php echo do_blocks('<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->'); ?>
    </div>
    <?php wp_footer(); ?>
    </body>
    </html>
    <?php
    return;
endif;

get_header('shop');
echo '<main class="lx-woo-fse-main"><div class="lx-woo-fse-container woocommerce">' . $content . '</div></main>';
get_footer('shop');
