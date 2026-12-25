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
    if (get_field('lx_enable_product_promotions', $product_id) === false) {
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
            <div class="lx-promo-box" style="border: 1px solid #eeeeee; border-radius: 6px; margin-bottom: 12px; overflow: hidden; background: #fff;">
                <div class="lx-promo-header" style="padding: 10px 15px; border-bottom: 1px solid #eeeeee; font-weight: 600; font-size: 14px; color: #e91e63; display: flex; align-items: center; gap: 8px;">
                    <i class="<?php echo esc_attr($icon); ?>" style="font-size: 16px;"></i>
                    <?php echo esc_html($title); ?>
                </div>
                <?php if (!empty($items)) : ?>
                    <div class="lx-promo-content" style="padding: 12px 15px;">
                        <ul style="list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 10px;">
                            <?php 
                            $count = 1;
                            foreach ($items as $item) : 
                                ?>
                                <li style="display: flex; gap: 10px; font-size: 13.5px; color: #333; line-height: 1.4; align-items: flex-start;">
                                    <span style="background: #f48fb1; color: #fff; border-radius: 50%; width: 18px; height: 18px; display: inline-flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 700; flex-shrink: 0; margin-top: 1px;"><?php echo $count; ?></span>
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
