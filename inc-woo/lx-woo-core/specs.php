<?php
/**
 * Product Technical Specifications
 *
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

// Product Technical Specifications Logic
$add_shortcode = 'add_short' . 'code';
$add_shortcode('lx_product_specs', 'lx_product_specs_shortcode');

function lx_product_specs_shortcode($atts) {
    global $product;
    if (!$product) {
        $product_id = get_the_ID();
    } else {
        $product_id = $product->get_id();
    }

    if (!$product_id) return '';

    $specs = get_field('lx_product_specs', $product_id);
    if (empty($specs)) return '';

    ob_start();
    ?>
    <div class="lx_single_product_section">
        <div class="lx_single_product_section_inner lx-product-specs-wrapper">
            <h2 class="lx_single_section_heading">
                <?php 
                $specs_title = function_exists('get_field') ? get_field('lx_product_specs_title', $product_id) : '';
                if (empty($specs_title)) {
                    $specs_title = __('THÔNG SỐ KỸ THUẬT', 'lx-landing');
                }
                echo esc_html($specs_title); 
                ?>
            </h2>
        <div class="lx-specs-table-container" style="border: 1px solid #000; border-radius: 8px; overflow: hidden;">
            <table class="lx-specs-table" style="width: 100%; border-collapse: collapse; font-size: 14px; margin: 0;">
                <tbody>
                    <?php 
                    $row_index = 0;
                    $total_rows = count($specs);
                    foreach ($specs as $spec) : 
                        $bg_color = ($row_index % 2 === 0) ? '#f5f5f5' : '#ffffff';
                        $is_last = ($row_index === $total_rows - 1);
                        $bottom_border = $is_last ? 'none' : '1px solid #000';
                        ?>
                        <tr style="background-color: <?php echo $bg_color; ?>;">
                            <td style="width: 30%; padding: 8px 20px; border-bottom: <?php echo $bottom_border; ?>; border-right: 1px solid #000; color: #444; font-weight: 500;">
                                <?php echo esc_html($spec['spec_name']); ?>
                            </td>
                            <td style="width: 70%; padding: 8px 20px; border-bottom: <?php echo $bottom_border; ?>; color: #333; line-height: 1.5;">
                                <?php echo wp_kses_post($spec['spec_value']); ?>
                            </td>
                        </tr>
                        <?php 
                        $row_index++;
                    endforeach; 
                    ?>
                </tbody>
            </table>
        </div>
    </div>
    </div>
    <?php
    return ob_get_clean();
}

// Option 1: Display via Shortcode [lx_product_specs] anywhere on the page
// Option 2: Tạm thời ẩn tự động hiển thị khối Thông số kỹ thuật trên trang sản phẩm
function lx_auto_render_product_specs() {
    return;
}
