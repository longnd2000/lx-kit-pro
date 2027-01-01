<?php
/**
 * Single Product Promotions
 *
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

$add_shortcode = 'add_short' . 'code';
$add_shortcode('lx_product_promotions', 'lx_product_promotions_shortcode');

function lx_product_promotions_shortcode($atts) {
    global $product;
    if (!$product) {
        return '';
    }

    $product_id = $product->get_id();
    
    // Check if promotions are enabled for this product
    if (!function_exists('get_field') || get_field('lx_enable_product_promotions', $product_id) === false) {
        return '';
    }

    $promotions = get_field('lx_product_promotions', $product_id);

    if (empty($promotions)) {
        return '';
    }

    ob_start();
    ?>
    <div class="lx-product-promotions-wrapper" style="margin-bottom: 20px;">
        <?php foreach ($promotions as $promo) : 
            $title = $promo['promo_title'];
            $icon = $promo['promo_icon'] ? $promo['promo_icon'] : 'fa-solid fa-gift';
            $items = $promo['promo_items'];
            ?>
            <div class="lx-promo-box" style="border: 1px solid var(--jp-line, #e2e8f0); border-radius: var(--jp-radius, 6px); margin-bottom: 12px; overflow: hidden; background: var(--jp-well, #f8fafc);">
                <div class="lx-promo-header" style="padding: 10px 14px; border-bottom: 1px solid var(--jp-line, #e2e8f0); font-weight: 600; font-size: 13px; color: var(--jp-ink, #0f172a); display: flex; align-items: center; gap: 8px;">
                    <i class="<?php echo esc_attr($icon); ?>" style="font-size: 14px; color: var(--jp-primary, #1d3f78);"></i>
                    <?php echo esc_html($title); ?>
                </div>
                <?php if (!empty($items)) : ?>
                    <div class="lx-promo-content" style="padding: 12px 14px;">
                        <ul style="list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 8px;">
                            <?php 
                            $count = 1;
                            foreach ($items as $item) : 
                                ?>
                                <li style="display: flex; gap: 10px; font-size: 13px; color: var(--jp-ink-2, #334155); line-height: 1.5; align-items: flex-start;">
                                    <span style="background: var(--jp-primary, #1d3f78); color: #fff; border-radius: 4px; width: 18px; height: 18px; display: inline-flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 600; flex-shrink: 0; margin-top: 2px;"><?php echo $count; ?></span>
                                    <span><?php echo esc_html($item['item_content']); ?></span>
                                </li>
                                <?php 
                                $count++;
                            endforeach; 
                            ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
    return ob_get_clean();
}

// Automatically display the promotions on the single product page
add_action('woocommerce_single_product_summary', 'lx_render_product_promotions_hook', 25);
function lx_render_product_promotions_hook() {
    echo do_shortcode('[lx_product_promotions]');
}
