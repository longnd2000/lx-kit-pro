<?php
/**
 * Custom Products Grid / Slider Shortcode
 *
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

// Legacy Product List Shortcode — tránh ghi đè [lx_products] của product-card.php
$add_shortcode = 'add_short' . 'code';
$add_shortcode('lx_products_legacy', 'lx_product_shortcodes_render');
if (!function_exists('lx_kit_shortcode_products_grid')) {
    $add_shortcode('lx_products', 'lx_product_shortcodes_render');
}

function lx_product_shortcodes_render($atts) {
    $atts = shortcode_atts(['id' => ''], $atts, 'lx_products');
    if (empty($atts['id'])) return '';

    $shortcodes = function_exists('get_field') ? get_field('lx_woo_product_shortcodes', 'options') : null;
    if (empty($shortcodes)) return '';

    $target_row = null;
    $expected_code = '[lx_products id="' . $atts['id'] . '"]';
    foreach ($shortcodes as $row) {
        if (!empty($row['generated_shortcode']) && $row['generated_shortcode'] === $expected_code) {
            $target_row = $row;
            break;
        }
    }

    if (!$target_row || empty($target_row['products'])) return '';

    $product_ids = $target_row['products'];
    $title = $target_row['title'] ?? '';
    $columns = isset($target_row['columns']) ? intval($target_row['columns']) : 4;

    $args = [
        'post_type' => 'product',
        'post_status' => 'publish',
        'post__in' => $product_ids,
        'orderby' => 'post__in',
        'posts_per_page' => -1,
    ];

    $query = new \WP_Query($args);
    if (!$query->have_posts()) return '';

    $count = $query->found_posts;
    $layout = $count > $columns ? 'slider' : 'grid';
    $unique_id = 'lx_woo_shortcode_' . uniqid();

    // Ensure slick is enqueued
    if (wp_style_is('lx-kit-slick', 'registered')) {
        wp_enqueue_style('lx-kit-slick');
    } else {
        wp_enqueue_style('slick');
    }
    if (wp_script_is('lx-kit-slick', 'registered')) {
        wp_enqueue_script('lx-kit-slick');
    } else {
        wp_enqueue_script('slick');
    }

    ob_start();
    ?>
    <section class="lx_section lx_woo_products_v1_wrap" style="margin: 40px 0;">
        <div class="container">
            <?php if (!empty($title)) : ?>
                <div class="lx_header_actions" style="margin-bottom: 20px;">
                    <h2 class="lx_title" style="font-size: 24px; font-weight: bold; text-transform: uppercase;"><?php echo esc_html($title); ?></h2>
                </div>
            <?php endif; ?>

            <div class="woocommerce">
                <?php if ($layout === 'slider') : ?>
                    <div id="<?php echo esc_attr($unique_id); ?>" class="products lx_woo_products_slider lx_slick_slider">
                        <?php 
                        while ($query->have_posts()) : 
                            $query->the_post(); 
                            ?>
                            <div class="lx_slide_item">
                                <ul class="products" style="margin: 0 !important; padding: 0 !important; list-style: none !important; display: block !important; width: 100% !important; background: transparent !important; border: none !important; box-shadow: none !important; min-height: auto !important;">
                                    <?php wc_get_template_part('content', 'product'); ?>
                                </ul>
                            </div>
                            <?php 
                        endwhile; 
                        ?>
                    </div>
                    <script>
                    jQuery(document).ready(function($) {
                        var $slider = $('#<?php echo esc_attr($unique_id); ?>');
                        if ($slider.length && !$slider.hasClass('slick-initialized') && typeof $.fn.slick === 'function') {
                            $slider.slick({
                                slidesToShow: <?php echo esc_js($columns); ?>,
                                slidesToScroll: 1,
                                autoplay: true,
                                autoplaySpeed: 3000,
                                dots: false,
                                arrows: true,
                                prevArrow: '<button type="button" class="slick-prev"><i class="fas fa-chevron-left"></i></button>',
                                nextArrow: '<button type="button" class="slick-next"><i class="fas fa-chevron-right"></i></button>',
                                responsive: [
                                    {
                                        breakpoint: 1200,
                                        settings: { slidesToShow: <?php echo esc_js($columns > 3 ? 3 : $columns); ?> }
                                    },
                                    {
                                        breakpoint: 768,
                                        settings: { slidesToShow: 2 }
                                    }
                                ]
                            });
                        }
                    });
                    </script>
                <?php else : ?>
                    <ul class="products lx_woo_products_grid" style="--columns-desktop: <?php echo esc_attr($columns); ?>;">
                        <?php 
                        while ($query->have_posts()) : 
                            $query->the_post(); 
                            wc_get_template_part('content', 'product');
                        endwhile; 
                        ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php
    wp_reset_postdata();
    return ob_get_clean();
}
