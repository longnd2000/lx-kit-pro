<?php
/**
 * LX Woo Single Product Hooks
 * 
 * Custom hooks and layout modifications for Single Product pages.
 * 
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Track single product rendering to support shortcodes like [product_page]
 */
add_action('woocommerce_before_single_product', function() {
    $GLOBALS['lx_is_rendering_single_product'] = true;
    $GLOBALS['lx_single_product_rendered'] = true;
});
add_action('woocommerce_after_single_product', function() {
    $GLOBALS['lx_is_rendering_single_product'] = false;
});

/**
 * Append single product layout classes to product wrapper when rendering via shortcodes
 */
add_filter('woocommerce_post_class', function($classes, $product) {
    global $lx_is_rendering_single_product;
    if (!empty($lx_is_rendering_single_product)) {
        $single_style = function_exists('get_field') ? get_field('lx_woo_single_layout_style', 'option') : 'v2';
        if (empty($single_style) || $single_style === 'default') {
            $single_style = 'v2';
        }
        $classes[] = 'lx_single_layout_' . sanitize_html_class($single_style);

        $show_add_to_cart = function_exists('get_field') ? get_field('lx_woo_single_enable_add_to_cart', 'option') : true;
        if ($show_add_to_cart === false || $show_add_to_cart === 0 || $show_add_to_cart === '0') {
            $classes[] = 'lx_hide_single_add_to_cart';
        }
        
        $classes[] = 'single-product';
    }
    return $classes;
}, 10, 2);

/**
 * Render badges on product cards
 */
function lx_woo_display_badges($product_id) {
    echo '<div class="lx_product_badges">';
    
    // Sale Badge
    if (lx_woo_get_sale_percentage($product_id) > 0) {
        echo '<span class="lx_badge lx_badge_sale">-' . lx_woo_get_sale_percentage($product_id) . '%</span>';
    }

    // New Badge
    if (lx_woo_is_new_product($product_id)) {
        echo '<span class="lx_badge lx_badge_new">' . esc_html__('Mới', 'lx-landing') . '</span>';
    }

    echo '</div>';
}
add_action('lx_woo_product_card_image_badge', 'lx_woo_display_badges', 10);

// Hiển thị một breadcrumb gọn gàng trên cùng, phía trên khung sản phẩm (desktop + mobile)
add_action('woocommerce_before_single_product', 'lx_woo_single_top_breadcrumb', 5);
function lx_woo_single_top_breadcrumb() {
    if (is_product()) {
        echo '<div class="lx_single_breadcrumb">';
        woocommerce_breadcrumb();
        echo '</div>';
    }
}

add_action('woocommerce_single_product_summary', 'lx_woo_display_single_sku', 4);
function lx_woo_display_single_sku() {
    global $product;
    if ( ! $product ) {
        return;
    }
    $sku = $product->get_sku();
    $is_variable = $product->is_type('variable');
    
    if ( ! empty( $sku ) || $is_variable ) {
        $display_style = empty($sku) ? 'display: none;' : '';
        ?>
        <div class="lx_single_product_sku" data-parent-sku="<?php echo esc_attr($sku); ?>" style="<?php echo $display_style; ?>">
            <span class="sku_label"><?php esc_html_e('SKU:', 'lx-landing'); ?></span>
            <span class="sku_value"><?php echo esc_html($sku); ?></span>
        </div>
        <?php if ($is_variable) : ?>
            <script>
                jQuery(document).ready(function($) {
                    $(document).on('show_variation', '.variations_form', function(event, variation) {
                        if (variation && variation.sku) {
                            $('.lx_single_product_sku .sku_value').text(variation.sku);
                            $('.lx_single_product_sku').show();
                        } else {
                            var parent_sku = $('.lx_single_product_sku').data('parent-sku');
                            if (parent_sku) {
                                $('.lx_single_product_sku .sku_value').text(parent_sku);
                                $('.lx_single_product_sku').show();
                            } else {
                                $('.lx_single_product_sku').hide();
                            }
                        }
                    });

                    $(document).on('hide_variation', '.variations_form', function() {
                        var parent_sku = $('.lx_single_product_sku').data('parent-sku');
                        if (parent_sku) {
                            $('.lx_single_product_sku .sku_value').text(parent_sku);
                            $('.lx_single_product_sku').show();
                        } else {
                            $('.lx_single_product_sku').hide();
                        }
                    });
                });
            </script>
        <?php endif; ?>
        <?php
    }
}

/**
 * Wrap Short Description in .lx_text_editor class
 */
add_filter('woocommerce_short_description', function($description) {
    if (!$description) return $description;
    return '<div class="lx_text_editor">' . $description . '</div>';
}, 10);

/**
 * Reposition Rating below Title (priority 5) and above Short Description (priority 8)
 */
remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_rating', 10);
add_action('woocommerce_single_product_summary', 'lx_custom_single_rating_and_sales', 6);

function lx_custom_single_rating_and_sales() {
    global $product;
    if ( ! is_a( $product, 'WC_Product' ) ) {
        return;
    }

    $average_rating = $product->get_average_rating();
    $rating_display = $average_rating > 0 ? number_format( $average_rating, 1 ) : '5.0';
    $review_count   = $product->get_review_count();
    
    // Get site mode (B2B check)
    $site_mode = function_exists('lx_get_field') ? lx_get_field('lx_woo_site_mode', 'option') : (function_exists('get_field') ? get_field('lx_woo_site_mode', 'option') : '');
    
    // Get total sales (fallback to 0 if empty)
    $total_sales = (int) get_post_meta( $product->get_id(), 'total_sales', true );
    if ( $total_sales <= 0 ) {
        $total_sales = 0;
    }

    // Get total views
    $total_views = (int) get_post_meta( $product->get_id(), 'lx_product_views', true );
    if ( $total_views <= 0 ) {
        $total_views = 0; // The tracker will handle this
    }

    $reviews_enabled = function_exists('lx_woo_is_reviews_enabled') ? lx_woo_is_reviews_enabled() : (get_option('woocommerce_enable_reviews', 'no') === 'yes');
    ?>
    <div class="lx_single_product_rating_sales">
        <div class="lx_rating_box">
            <span class="lx_rating_num"><?php echo htmlspecialchars( $rating_display, ENT_QUOTES, 'UTF-8' ); ?></span>
            <div class="lx_rating_stars">
                <?php
                // Draw 5 stars
                $stars_val = $average_rating > 0 ? $average_rating : 5;
                for ( $i = 1; $i <= 5; $i++ ) {
                    if ( $stars_val >= $i ) {
                        echo '<i class="fa-solid fa-star filled"></i>';
                    } elseif ( $stars_val > ($i - 1) && $stars_val < $i ) {
                        echo '<i class="fa-solid fa-star-half-stroke filled"></i>';
                    } else {
                        echo '<i class="fa-regular fa-star"></i>';
                    }
                }
                ?>
            </div>
        </div>
        
        <span class="lx_divider">|</span>
        
        <?php if ( $site_mode !== 'b2b' && $site_mode !== 'not_declared_bct' ) : ?>
            <?php if ( $reviews_enabled ) : ?>
                <div class="lx_reviews_box" title="<?php echo htmlspecialchars( __( 'Đánh Giá', 'lx-landing' ), ENT_QUOTES, 'UTF-8' ); ?>">
                    <i class="fa-solid fa-comment-dots"></i>
                    <span class="lx_reviews_num"><?php echo intval( $review_count ); ?></span>
                </div>
                
                <span class="lx_divider">|</span>
            <?php endif; ?>
            
            <div class="lx_sales_box" title="<?php echo htmlspecialchars( __( 'Đã Bán', 'lx-landing' ), ENT_QUOTES, 'UTF-8' ); ?>">
                <i class="fa-solid fa-bag-shopping"></i>
                <span class="lx_sales_num"><?php echo intval( $total_sales ); ?></span>
            </div>
            
            <span class="lx_divider">|</span>
        <?php endif; ?>
        
        <div class="lx_views_box" title="<?php echo htmlspecialchars( __( 'Lượt xem', 'lx-landing' ), ENT_QUOTES, 'UTF-8' ); ?>">
            <i class="fa-solid fa-eye"></i>
            <span class="lx_views_num"><?php echo intval( $total_views ); ?></span>
        </div>
    </div>
    <?php
}

/**
 * Track Product Views
 */
add_action('template_redirect', 'lx_track_product_views');
function lx_track_product_views() {
    if ( is_singular( 'product' ) ) {
        global $post;
        $product_id = $post->ID;
        $cookie_name = 'lx_viewed_' . $product_id;
        
        if ( ! isset( $_COOKIE[$cookie_name] ) ) {
            $views = (int) get_post_meta( $product_id, 'lx_product_views', true );
            $views++;
            update_post_meta( $product_id, 'lx_product_views', $views );

            if ( function_exists( 'lx_record_product_views_period_stats' ) ) {
                lx_record_product_views_period_stats();
            }
            
            if ( ! headers_sent() ) {
                setcookie( $cookie_name, '1', time() + MINUTE_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN );
            }
        }
    }
}

/**
 * Reposition Short Description below Title (priority 5) and above Price (priority 10)
 */
remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_excerpt', 20);
add_action('woocommerce_single_product_summary', 'woocommerce_template_single_excerpt', 8);

/**
 * Remove Default Meta (Category, Tags) from Summary
 */
remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_meta', 40);

/**
 * Force custom single product template
 */
add_filter('template_include', function($template) {
    if (is_singular('product')) {
        if (function_exists('wp_is_block_theme') && wp_is_block_theme()) {
            $fse_template = LX_KIT_PRO_PATH . 'inc-woo/templates/fse-single-product.php';
            if (file_exists($fse_template)) {
                return $fse_template;
            }
        }
        $custom_template = LX_KIT_PRO_PATH . 'inc-woo/templates/woocommerce/single-product.php';
        if (file_exists($custom_template)) {
            return $custom_template;
        }
    }
    return $template;
}, 999);

/**
 * Remove Default Related Products
 */
remove_action('woocommerce_after_single_product_summary', 'woocommerce_output_related_products', 20);

/**
 * Force Custom Related Products
 */
function lx_custom_related_products() {
    global $product;
    if ( ! $product ) {
        return;
    }

    $limit = 4;
    $related_ids = wc_get_related_products( $product->get_id(), $limit, $product->get_upsells() );
    
    // Filter visible ones
    $related_posts = array_filter( array_map( 'wc_get_product', $related_ids ), 'wc_products_array_filter_visible' );

    if ( empty( $related_posts ) ) {
        return;
    }

    echo '<div class="lx_shop_container lx_single_product_section lx_related_wrapper">';
    woocommerce_related_products( array(
        'posts_per_page' => 4,
        'columns'        => 4,
        'orderby'        => 'rand', // Hiển thị ngẫu nhiên các sản phẩm cùng chuyên mục
    ) );
    echo '</div>';
}
add_action( 'woocommerce_after_single_product_summary', 'lx_custom_related_products', 20 );

add_filter( 'woocommerce_product_related_products_heading', function() {
    return esc_html__('Sản phẩm liên quan', 'lx-landing');
});

/**
 * Output Related Images Section
 */
function lx_woo_output_related_images_section() {
    global $product;
    if ( ! $product ) {
        return;
    }

    $gallery = function_exists('get_field') ? get_field('lx_related_images_gallery', $product->get_id()) : null;
    if ( empty($gallery) || !is_array($gallery) ) {
        return;
    }

    $title = function_exists('get_field') ? get_field('lx_related_images_title', $product->get_id()) : '';
    if ( empty($title) ) {
        $title = __('Hình ảnh liên quan', 'lx-landing');
    }

    echo '<div class="lx_shop_container lx_single_product_section lx_related_images_section">';
    echo '  <div class="lx_single_product_section_inner">';
    echo '    <h2 class="lx_single_section_heading">' . $title . '</h2>';
    echo '    <div class="lx_related_images_slider">';
    
    foreach ($gallery as $image_id) {
        $img_url = wp_get_attachment_image_url($image_id, 'large');
        if (!$img_url) continue;
        
        echo '      <div class="lx_related_image_item">';
        echo '          <div class="lx_related_image_inner">';
        echo wp_get_attachment_image($image_id, 'large', false, array('class' => 'lx_related_img'));
        echo '          </div>';
        echo '      </div>';
    }
    
    echo '    </div>';
    echo '  </div>';
    echo '</div>';
}
add_action('woocommerce_after_single_product_summary', 'lx_woo_output_related_images_section', 16);

/**
 * Replace Tabs with Detailed Description Box
 */
remove_action('woocommerce_after_single_product_summary', 'woocommerce_output_product_data_tabs', 10);

function lx_woo_output_policies_section() {
    $policies = function_exists('get_field') ? get_field('lx_woo_policies', 'option') : null;

    if (empty($policies) || !is_array($policies)) {
        return;
    }
    ?>
    <div class="lx_shop_container lx_single_product_section lx_policies_wrapper">
        <div class="lx_single_product_section_inner lx_product_policies">
            <?php foreach ($policies as $policy) : ?>
                <?php 
                $icon = isset($policy['icon']) ? $policy['icon'] : '';
                $icon_html = '';
                if (!empty($icon)) {
                    if (strpos(trim($icon), '<svg') === 0) {
                        $icon_html = $icon;
                    } else {
                        $icon_html = '<i class="' . esc_attr($icon) . '" style="font-size: 20px;"></i>';
                    }
                }
                $title = isset($policy['title']) ? $policy['title'] : '';
                $desc = isset($policy['desc']) ? $policy['desc'] : '';
                ?>
                <div class="lx_policy_item">
                    <div class="lx_policy_icon">
                        <?php echo $icon_html; ?>
                    </div>
                    <div class="lx_policy_text">
                        <strong><?php echo esc_html($title); ?></strong>
                        <span><?php echo esc_html($desc); ?></span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
}
add_action('woocommerce_after_single_product_summary', 'lx_woo_output_policies_section', 5);

add_action('wp', function() {
    $single_style = function_exists('get_field') ? get_field('lx_woo_single_layout_style', 'option') : 'v2';
    if (empty($single_style) || $single_style === 'default') {
        $single_style = 'v2';
    }
    if ($single_style === 'v2') {
        remove_action('woocommerce_after_single_product_summary', 'lx_woo_output_policies_section', 5);
        add_action('woocommerce_before_single_product_summary', 'lx_woo_output_policies_section', 25);

        // Technical Specs inside main content bottom (10), Detailed Description outside (10)
        remove_action('woocommerce_after_single_product_summary', 'lx_woo_output_detailed_description', 10);
        add_action('woocommerce_after_single_product_summary', 'lx_woo_output_detailed_description', 10);

        remove_action('lx_product_main_content_bottom', 'lx_auto_render_product_specs', 10);
        add_action('lx_product_main_content_bottom', 'lx_auto_render_product_specs', 10);
    } elseif ($single_style === 'tabs_sidebar') {
        remove_action('woocommerce_after_single_product_summary', 'lx_woo_output_policies_section', 5);
        add_action('woocommerce_before_single_product_summary', 'lx_woo_output_policies_section', 25);

        // Remove default detailed description
        remove_action('woocommerce_after_single_product_summary', 'lx_woo_output_detailed_description', 10);
        remove_action('woocommerce_after_single_product_summary', 'lx_woo_output_detailed_description', 12);

        // Add Tab & Sidebar layout first (10)
        add_action('woocommerce_after_single_product_summary', 'lx_woo_output_tabs_sidebar_layout', 10);

        // Render specs below the summary/above tabs inside main content (10)
        remove_action('lx_product_main_content_bottom', 'lx_auto_render_product_specs', 10);
        add_action('lx_product_main_content_bottom', 'lx_auto_render_product_specs', 10);
    }
});

function lx_woo_output_detailed_description() {
    global $post;
    if (empty($post->post_content)) return;

    echo '<div id="lx-detailed-description" class="lx_single_product_section lx_product_detailed_description">';
    echo '<div class="lx_single_product_section_inner lx_description_container">';
    echo '<h2 class="lx_single_section_heading">' . esc_html__('Mô tả chi tiết', 'lx-landing') . '</h2>';
    
    echo '<div class="lx_description_collapse_wrapper">';
    echo '<div class="lx_description_content lx_text_editor">';
    the_content();
    echo '</div>';
    echo '<div class="lx_description_fade_overlay"></div>';
    echo '</div>'; // .lx_description_collapse_wrapper
    
    echo '<div class="lx_description_toggle_btn_wrap" style="display: none;">';
    echo '<button type="button" class="lx_description_toggle_btn" data-readmore="' . esc_attr__('Xem thêm', 'lx-landing') . '" data-readless="' . esc_attr__('Rút gọn', 'lx-landing') . '">';
    echo '<span>' . esc_html__('Xem thêm', 'lx-landing') . '</span>';
    echo '<i class="fa-solid fa-chevron-down"></i>';
    echo '</button>';
    echo '</div>';
    
    echo '</div>';
    echo '</div>';
}
add_action('woocommerce_after_single_product_summary', 'lx_woo_output_detailed_description', 10);

/**
 * Output Tab & Sidebar single product layout
 */
function lx_woo_output_tabs_sidebar_layout() {
    global $post, $product;
    if ( ! is_a( $product, 'WC_Product' ) ) {
        return;
    }

    $product_id = $product->get_id();
    $tabs = array();

    // 1. Default description tab
    if (!empty($post->post_content)) {
        $tabs[] = array(
            'id'      => 'product-description',
            'title'   => __('Chi tiết sản phẩm', 'lx-landing'),
            'content' => apply_filters('the_content', $post->post_content),
        );
    }

    // 2. Custom tabs from ACF repeater
    $custom_tabs = function_exists('get_field') ? get_field('lx_product_custom_tabs', $product_id) : null;
    if (!empty($custom_tabs) && is_array($custom_tabs)) {
        foreach ($custom_tabs as $index => $custom_tab) {
            $title = isset($custom_tab['tab_title']) ? trim($custom_tab['tab_title']) : '';
            $content = isset($custom_tab['tab_content']) ? trim($custom_tab['tab_content']) : '';
            if (!empty($title) && !empty($content)) {
                $tabs[] = array(
                    'id'      => 'lx-custom-tab-' . $index,
                    'title'   => $title,
                    'content' => apply_filters('the_content', $content),
                );
            }
        }
    }

    if (empty($tabs)) {
        return;
    }

    $cf7_shortcode = function_exists('get_field') ? get_field('lx_woo_single_sidebar_cf7', 'option') : '';
    $has_sidebar = !empty($cf7_shortcode);
    $left_col_class = $has_sidebar ? 'col-xl-8 col-md-12' : 'col-xl-12 col-md-12';
    ?>
    <div class="lx_shop_container lx_single_product_section lx_tabs_sidebar_section">
        <div class="row lx_g32">
            <div class="<?php echo $left_col_class; ?>">
                <div class="lx_tabs_wrapper lx_single_product_section_inner">
                    <div class="lx_tabs_nav_wrapper">
                        <button type="button" class="lx_tab_nav_arrow prev" style="display: none;"><i class="fa-solid fa-chevron-left"></i></button>
                        <ul class="lx_tabs_nav">
                            <?php foreach ($tabs as $index => $tab) : ?>
                                <li class="lx_tab_title_item <?php echo $index === 0 ? 'active' : ''; ?>" data-tab="<?php echo esc_attr($tab['id']); ?>">
                                    <?php echo esc_html($tab['title']); ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <button type="button" class="lx_tab_nav_arrow next" style="display: none;"><i class="fa-solid fa-chevron-right"></i></button>
                    </div>
                    <div class="lx_tabs_content">
                        <?php foreach ($tabs as $index => $tab) : ?>
                            <div id="<?php echo esc_attr($tab['id']); ?>" class="lx_tab_content_pane <?php echo $index === 0 ? 'active' : ''; ?>">
                                <div class="lx_description_collapse_wrapper">
                                    <div class="lx_description_content lx_text_editor">
                                        <?php echo $tab['content']; ?>
                                    </div>
                                    <div class="lx_description_fade_overlay"></div>
                                </div>
                                <div class="lx_description_toggle_btn_wrap" style="display: none;">
                                    <button type="button" class="lx_description_toggle_btn" data-readmore="<?php echo esc_attr__('Xem thêm', 'lx-landing'); ?>" data-readless="<?php echo esc_attr__('Rút gọn', 'lx-landing'); ?>">
                                        <span><?php echo esc_html__('Xem thêm', 'lx-landing'); ?></span>
                                        <i class="fa-solid fa-chevron-down"></i>
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php if ($has_sidebar) : ?>
            <div class="col-xl-4 col-md-12">
                <div class="lx_sidebar_cf7_box lx_single_product_section_inner">
                    <div class="lx_sidebar_cf7_header">
                        <h3><?php echo esc_html__('Bạn cần tư vấn?', 'lx-landing'); ?></h3>
                    </div>
                    <div class="lx_sidebar_cf7_body">
                        <?php echo do_shortcode($cf7_shortcode); ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

/**
 * Output Product Video Slider
 */
function lx_woo_output_product_video_slider() {
    $videos = function_exists('get_field') ? get_field('lx_woo_product_videos') : null;
    if (empty($videos) || !is_array($videos)) {
        return;
    }

    $valid_videos = array();
    foreach ($videos as $video) {
        $iframe = isset($video['iframe_code']) ? trim($video['iframe_code']) : '';
        if (!empty($iframe)) {
            $valid_videos[] = $iframe;
        }
    }
    
    if (empty($valid_videos)) {
        return;
    }

    $ratio = get_field('lx_woo_product_video_ratio');
    $ratio_class = ($ratio === '9:16') ? 'ratio-9-16' : 'ratio-16-9';

    if ($ratio === '9:16') {
        $infinite = 'false';
        $desktop_slides = 4;
        $desktop_center = 'false';
        $desktop_padding = "'0px'";
        
        $mobile_slides = 1.5;
        $mobile_center = 'false';
        $mobile_padding = "'0px'";
    } else {
        // 16:9
        $infinite = 'true';
        $desktop_slides = 2;
        $desktop_center = 'true';
        $desktop_padding = "'16.66%'";
        
        $mobile_slides = 1;
        $mobile_center = 'false';
        $mobile_padding = "'0px'";
    }

    $video_title = get_field('lx_woo_product_video_title');
    if (empty($video_title)) {
        $video_title = 'Video Sản Phẩm';
    }

    echo '<div class="lx_shop_container lx_single_product_section lx_video_slider_section">';
    echo '<div class="lx_single_product_section_inner">';
    echo '<h2 class="lx_single_section_heading">' . esc_html($video_title) . '</h2>';
    echo '<div class="lx_product_video_slider ' . esc_attr($ratio_class) . '">';
    
    foreach ($valid_videos as $video_input) {
        $video_id = '';
        
        // Extract YouTube ID from raw URL or iframe code
        if (preg_match('%(?:youtube(?:-nocookie)?\.com/(?:[^/]+/.+/|(?:v|e(?:mbed)?)/|.*[?&]v=|shorts/)|youtu\.be/)([^"&?/\s]{11})%i', $video_input, $matches)) {
            $video_id = $matches[1];
        }

        if (empty($video_id)) {
            continue;
        }

        $video_url = 'https://www.youtube.com/embed/' . $video_id;
        $iframe = '<iframe width="100%" height="100%" src="' . esc_attr($video_url) . '" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>';
        
        echo '<div class="lx_product_video_item">';
        echo '<div class="lx_product_video_item_inner">';
        echo $iframe; 
        
        // Add invisible overlay to open Fancybox
        echo '<a data-fancybox="product-videos" href="' . esc_attr($video_url) . '" class="lx_video_fancybox_overlay" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; z-index: 20; display: block; cursor: pointer;"></a>';
        
        echo '</div>';
        echo '</div>';
    }
    
    echo '</div>'; // .lx_product_video_slider
    echo '</div>'; // .lx_description_container
    echo '</div>'; // .lx_video_slider_section
    
    // Add inline script to initialize slick if there's more than 1 video
    ?>
    <script>
        jQuery(document).ready(function($) {
            var $slider = $('.lx_product_video_slider');
            if ($slider.children().length > 1 && typeof $.fn.slick !== 'undefined') {
                $slider.slick({
                    dots: true,
                    arrows: true,
                    infinite: <?php echo $infinite; ?>,
                    speed: 500,
                    centerMode: <?php echo $desktop_center; ?>,
                    centerPadding: <?php echo $desktop_padding; ?>,
                    slidesToShow: <?php echo $desktop_slides; ?>,
                    slidesToScroll: 1,
                    prevArrow: '<button type="button" class="slick-prev"><i class="fa-solid fa-chevron-left"></i></button>',
                    nextArrow: '<button type="button" class="slick-next"><i class="fa-solid fa-chevron-right"></i></button>',
                    responsive: [
                        {
                            breakpoint: 768,
                            settings: {
                                centerMode: <?php echo $mobile_center; ?>,
                                centerPadding: <?php echo $mobile_padding; ?>,
                                slidesToShow: <?php echo $mobile_slides; ?>
                            }
                        }
                    ]
                });
            }
        });
    </script>
    <?php
}
add_action('woocommerce_after_single_product_summary', 'lx_woo_output_product_video_slider', 13);

/**
 * B2B Mode: Replace Add to Cart form with custom contact buttons
/**
 * Output Single Product Commitments Box (Above action buttons)
 */
function lx_woo_output_single_commitments() {
    $enable = function_exists('lx_get_field') ? lx_get_field('lx_woo_single_enable_commitments', 'option') : (function_exists('get_field') ? get_field('lx_woo_single_enable_commitments', 'option') : 0);

    if (empty($enable)) {
        return;
    }

    $title = function_exists('lx_get_field') ? lx_get_field('lx_woo_single_commitments_title', 'option') : (function_exists('get_field') ? get_field('lx_woo_single_commitments_title', 'option') : '');
    if (empty($title) && $title !== '0') {
        $title = __('Thông tin chung', 'lx-landing');
    }

    $content = function_exists('lx_get_field') ? lx_get_field('lx_woo_single_commitments_content', 'option') : (function_exists('get_field') ? get_field('lx_woo_single_commitments_content', 'option') : '');
    if (empty($content)) {
        $content = '<ul>
            <li>' . __('Hàng chính hãng 100%', 'lx-landing') . '</li>
            <li>' . __('Giá sản phẩm tốt nhất thị trường', 'lx-landing') . '</li>
            <li>' . __('Hậu mãi chu đáo', 'lx-landing') . '</li>
            <li>' . __('Giao hàng nhanh toàn quốc', 'lx-landing') . '</li>
        </ul>';
    }

    ?>
    <div class="lx_single_commitments_box">
        <?php if (!empty($title)) : ?>
            <div class="lx_commitments_box_header">
                <h4 class="lx_commitments_title"><?php echo esc_html($title); ?></h4>
            </div>
        <?php endif; ?>
        
        <div class="lx_commitments_box_body">
            <div class="lx_commitments_list_content lx_text_editor">
                <?php echo wp_kses_post($content); ?>
            </div>
        </div>
    </div>
    <?php
}
add_action('woocommerce_single_product_summary', 'lx_woo_output_single_commitments', 25);

add_action('wp', function() {
    if (!class_exists('WooCommerce') || !function_exists('get_field')) {
        return;
    }

    $mode = get_field('lx_woo_site_mode', 'option');

    if ($mode === 'b2b') {
        // Remove default single product add to cart template
        remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_add_to_cart', 30);
        
        // Add custom B2B buttons template in its place
        add_action('woocommerce_single_product_summary', 'lx_woo_output_b2b_buttons', 30);
    }
});

function lx_woo_output_b2b_buttons() {
    $buttons = function_exists('get_field') ? get_field('lx_woo_b2b_buttons', 'option') : null;

    if (empty($buttons) || !is_array($buttons)) {
        return;
    }

    echo '<div class="lx_b2b_buttons_wrapper">';
    foreach ($buttons as $btn) {
        $title = isset($btn['title']) ? $btn['title'] : '';
        $link = isset($btn['link']) ? $btn['link'] : '#';
        $bg_color = isset($btn['color']) ? $btn['color'] : '#3b82f6';
        $text_color = isset($btn['text_color']) ? $btn['text_color'] : '#ffffff';
        $target = !empty($btn['target']) ? '_blank' : '_self';
        $icon = isset($btn['icon']) ? $btn['icon'] : 'none';

        $style = sprintf(
            'background-color: %s; color: %s; border-color: %s;',
            esc_attr($bg_color),
            esc_attr($text_color),
            esc_attr($bg_color)
        );

        $icon_html = '';
        if (!empty($icon) && $icon !== 'none') {
            $icon_html = sprintf('<i class="%s"></i>', esc_attr($icon));
        }

        echo sprintf(
            '<a href="%s" target="%s" class="lx_b2b_btn" style="%s">%s%s</a>',
            esc_attr($link),
            esc_attr($target),
            $style,
            $icon_html,
            esc_html($title)
        );
    }
    echo '</div>';
}

/**
 * Output product reviews after detailed description
 */
function lx_woo_output_reviews() {
    if ( get_option( 'woocommerce_enable_reviews' ) !== 'yes' ) {
        return;
    }
    
    global $product;
    if ( ! $product || ! comments_open( $product->get_id() ) ) {
        return;
    }
    
    echo '<div class="lx_shop_container lx_single_product_section lx_reviews_section">';
    echo '<div class="lx_single_product_section_inner">';
    
    comments_template();
    
    echo '</div>';
    echo '</div>';
}
add_action('woocommerce_after_single_product_summary', 'lx_woo_output_reviews', 11);

/**
 * Force comments open for all products if WooCommerce reviews are enabled
 */
add_filter( 'comments_open', 'lx_force_product_reviews_open', 10, 2 );
function lx_force_product_reviews_open( $open, $post_id ) {
    if ( get_post_type( $post_id ) === 'product' && wc_reviews_enabled() ) {
        return true;
    }
    return $open;
}

/**
 * Custom review list HTML callback
 */
function lx_woo_custom_review_html( $comment, $args, $depth ) {
    $GLOBALS['comment'] = $comment;
    $rating = intval( get_comment_meta( $comment->comment_ID, 'rating', true ) );
    $verified = wc_review_is_from_verified_owner( $comment->comment_ID );
    
    $star_filled = '<svg class="lx_star_filled lx_star_icon" viewBox="0 0 24 24" width="14" height="14"><path d="M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/></svg>';
    $star_empty = '<svg class="lx_star_empty lx_star_icon" viewBox="0 0 24 24" width="14" height="14"><path d="M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/></svg>';
    ?>
    <li <?php comment_class(); ?> id="li-comment-<?php comment_ID(); ?>" data-rating="<?php echo esc_attr($rating); ?>" style="position: relative;">
        <?php if ( intval( $comment->comment_parent ) > 0 ) : ?>
            <div class="lx_reply_arrow_indicator">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2v10a4 4 0 0 0 4 4h9m-4-5l5 5-5 5"/></svg>
            </div>
        <?php endif; ?>
        <div id="comment-<?php comment_ID(); ?>" class="lx_review_card">
            <div class="lx_review_card_header">
                <strong class="lx_review_card_author"><?php comment_author(); ?></strong>
                <?php if ( $verified ) : ?>
                    <span class="lx_review_card_verified"><svg class="lx_review_verified_icon" viewBox="0 0 24 24" width="14" height="14"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></svg> Đã mua hàng</span>
                <?php endif; ?>
            </div>
            
            <div class="lx_review_card_stars">
                <?php 
                if ( $rating && wc_review_ratings_enabled() ) {
                    $full_stars = $rating;
                    $empty_stars = 5 - $rating;
                    echo str_repeat($star_filled, $full_stars);
                    echo str_repeat($star_empty, $empty_stars);
                }
                ?>
            </div>
            
            <div class="lx_review_card_text">
                <?php comment_text(); ?>
            </div>
        </div>
    <?php
}

/**
 * Helper function to get purchase count of a product by customer (user ID and/or email).
 * Supports completed, processing, and on-hold order statuses, guest checkout email check,
 * and both High-Performance Order Storage (HPOS) and traditional postmeta storage.
 */
function lx_get_product_purchase_count( $product_id, $user_id, $customer_email = '' ) {
    global $wpdb;

    $customer_data = array( $user_id );
    if ( $user_id ) {
        $user = get_user_by( 'id', $user_id );
        if ( isset( $user->user_email ) ) {
            $customer_data[] = $user->user_email;
        }
    }
    if ( is_email( $customer_email ) ) {
        $customer_data[] = $customer_email;
    }
    $customer_data = array_map( 'esc_sql', array_filter( array_unique( $customer_data ) ) );

    if ( count( $customer_data ) === 0 ) {
        return 0;
    }

    $statuses = array( 'completed' );

    // HPOS vs CPT
    if ( class_exists( 'Automattic\WooCommerce\Utilities\OrderUtil' ) && Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
        $hpos_statuses = array_map( function( $status ) {
            return "wc-$status";
        }, $statuses );
        $order_table = Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore::get_orders_table_name();
        $user_id_clause = '';
        if ( $user_id ) {
            $user_id_clause = 'OR o.customer_id = ' . absint( $user_id );
        }
        
        $sql = "
            SELECT COUNT(DISTINCT o.id) FROM $order_table AS o
            INNER JOIN {$wpdb->prefix}woocommerce_order_items AS i ON o.id = i.order_id
            INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS im ON i.order_item_id = im.order_item_id
            WHERE o.status IN ('" . implode( "','", $hpos_statuses ) . "')
            AND im.meta_key IN ('_product_id', '_variation_id' )
            AND im.meta_value = %d
            AND ( o.billing_email IN ('" . implode( "','", $customer_data ) . "') $user_id_clause )
        ";
        $sql = $wpdb->prepare( $sql, $product_id );
        return intval( $wpdb->get_var( $sql ) );
    } else {
        // CPT orders
        $post_statuses = array_map( function( $status ) {
            return "wc-$status";
        }, $statuses );
        
        $sql = "
            SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} AS p
            INNER JOIN {$wpdb->postmeta} AS pm ON p.ID = pm.post_id
            INNER JOIN {$wpdb->prefix}woocommerce_order_items AS i ON p.ID = i.order_id
            INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS im ON i.order_item_id = im.order_item_id
            WHERE p.post_status IN ('" . implode( "','", $post_statuses ) . "') AND p.post_type = 'shop_order'
            AND pm.meta_key IN ( '_billing_email', '_customer_user' )
            AND im.meta_key IN ( '_product_id', '_variation_id' )
            AND im.meta_value = %d
            AND pm.meta_value IN ( '" . implode( "','", $customer_data ) . "' )
        ";
        $sql = $wpdb->prepare( $sql, $product_id );
        return intval( $wpdb->get_var( $sql ) );
    }
}

/**
 * Filter wc_customer_bought_product to support on-hold status and guest checkout email match
 */
add_filter( 'woocommerce_pre_customer_bought_product', function( $null, $customer_email, $user_id, $product_id ) {
    $count = lx_get_product_purchase_count( $product_id, $user_id, $customer_email );
    return $count > 0 ? true : $null;
}, 10, 4 );

/**
 * Block duplicate reviews at the database/submission level based on purchase count
 */
add_filter( 'preprocess_comment', function( $commentdata ) {
    if ( 'product' === get_post_type( $commentdata['comment_post_ID'] ) && 'review' === $commentdata['comment_type'] ) {
        $user_id = $commentdata['user_id'];
        if ( $user_id && ! user_can( $user_id, 'manage_woocommerce' ) ) {
            $has_reviewed = get_comments( array(
                'user_id' => $user_id,
                'post_id' => $commentdata['comment_post_ID'],
                'status'  => 'any',
                'type'    => 'review',
                'count'   => true,
            ) );
            
            $user = get_user_by( 'id', $user_id );
            $user_email = $user ? $user->user_email : '';
            
            $purchase_count = lx_get_product_purchase_count( $commentdata['comment_post_ID'], $user_id, $user_email );
            
            if ( $has_reviewed >= $purchase_count ) {
                wp_die( esc_html__( 'Bạn đã gửi đủ số lượng đánh giá cho sản phẩm này dựa trên số lần mua hàng.', 'lx-landing' ), '', array( 'response' => 403 ) );
            }
        }
    }
    return $commentdata;
} );

/**
 * Auto-approve reviews from verified owners (customers who purchased the product)
 */
add_filter( 'pre_comment_approved', function( $approved, $commentdata ) {
    $post_id = isset( $commentdata['comment_post_ID'] ) ? absint( $commentdata['comment_post_ID'] ) : 0;
    
    if ( $post_id && 'product' === get_post_type( $post_id ) ) {
        $comment_type = isset( $commentdata['comment_type'] ) ? $commentdata['comment_type'] : '';
        
        if ( 'review' === $comment_type || '' === $comment_type || 'comment' === $comment_type ) {
            $user_id = isset( $commentdata['user_id'] ) ? absint( $commentdata['user_id'] ) : 0;
            $customer_email = isset( $commentdata['comment_author_email'] ) ? $commentdata['comment_author_email'] : '';
            
            if ( function_exists( 'lx_get_product_purchase_count' ) ) {
                $purchase_count = lx_get_product_purchase_count( $post_id, $user_id, $customer_email );
                if ( $purchase_count > 0 ) {
                    return 1; // Auto-approve
                }
            }
        }
    }
    
    return $approved;
}, 10, 2 );

/**
 * Render shop coupons list below flash sale
 */
function lx_render_product_coupons_list() {
    global $product;
    if ( ! is_a( $product, 'WC_Product' ) ) {
        return;
    }

    // Query WooCommerce coupons
    $coupon_posts = get_posts( array(
        'post_type'      => 'shop_coupon',
        'post_status'    => 'publish',
        'posts_per_page' => 10,
        'orderby'        => 'meta_value_num',
        'meta_key'       => 'coupon_amount',
        'order'          => 'ASC',
    ) );

    $coupons = [];
    foreach ( $coupon_posts as $coupon_post ) {
        $coupon = new WC_Coupon( $coupon_post->ID );
        
        // Exclude expired
        $expiry_date = $coupon->get_date_expires();
        if ( $expiry_date && $expiry_date->getTimestamp() < time() ) {
            continue;
        }

        // Exclude if usage limit is reached globally
        if ( $coupon->get_usage_limit() > 0 && $coupon->get_usage_count() >= $coupon->get_usage_limit() ) {
            continue;
        }

        // Exclude if usage limit is reached per user/email
        $limit_per_user = $coupon->get_usage_limit_per_user();
        if ( $limit_per_user > 0 ) {
            $used_by = $coupon->get_used_by();
            $usage_count = 0;

            $user_id = get_current_user_id();
            $email = '';
            if ( is_user_logged_in() ) {
                $user = wp_get_current_user();
                $email = isset( $user->user_email ) ? $user->user_email : '';
            } elseif ( WC()->customer && WC()->customer->get_billing_email() ) {
                $email = WC()->customer->get_billing_email();
            }

            if ( is_array( $used_by ) ) {
                foreach ( $used_by as $used ) {
                    if ( is_user_logged_in() && (string) $used === (string) $user_id ) {
                        $usage_count++;
                    } elseif ( ! empty( $email ) && strtolower( $used ) === strtolower( $email ) ) {
                        $usage_count++;
                    }
                }
            }

            if ( $usage_count >= $limit_per_user ) {
                continue;
            }
        }

        // Limit to current product if product restrictions are set
        $product_ids = $coupon->get_product_ids();
        if ( ! empty( $product_ids ) && ! in_array( $product->get_id(), $product_ids ) ) {
            continue;
        }
        
        $excluded_product_ids = $coupon->get_excluded_product_ids();
        if ( ! empty( $excluded_product_ids ) && in_array( $product->get_id(), $excluded_product_ids ) ) {
            continue;
        }

        $code   = $coupon->get_code();
        $amount = $coupon->get_amount();
        $type   = $coupon->get_discount_type();
        
        // Format label
        $label = '';
        if ( $type === 'percent' ) {
            $label = 'Giảm ' . $amount . '%';
        } else {
            if ( $amount >= 1000 ) {
                $label = 'Giảm ' . ( $amount / 1000 ) . 'kđ';
            } else {
                $label = 'Giảm ' . number_format($amount) . 'đ';
            }
        }

        $coupons[] = [
            'code'   => $code,
            'label'  => $label,
            'amount' => $amount,
        ];
    }

    if ( empty( $coupons ) ) {
        return;
    }
    ?>
    <div class="lx_shop_coupons_container">
        <div class="lx_coupons_list">
            <?php foreach ( $coupons as $c ) : ?>
                <div class="lx_coupon_ticket" data-code="<?php echo esc_attr( $c['code'] ); ?>" onclick="lxCopyCoupon(this)" title="Click để sao chép mã">
                    <span class="lx_coupon_label"><?php echo esc_html( $c['label'] ); ?></span>
                    <span class="lx_coupon_tooltip">Sao chép</span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    
    <script>
    function lxCopyCoupon(element) {
        var code = element.getAttribute('data-code');
        var tempInput = document.createElement('input');
        tempInput.value = code;
        document.body.appendChild(tempInput);
        tempInput.select();
        document.execCommand('copy');
        document.body.removeChild(tempInput);
        
        var tooltip = element.querySelector('.lx_coupon_tooltip');
        tooltip.textContent = 'Đã chép!';
        tooltip.classList.add('active');
        
        setTimeout(function() {
            tooltip.textContent = 'Sao chép';
            tooltip.classList.remove('active');
        }, 1500);
    }
    </script>
    <?php
}
add_action( 'woocommerce_single_product_summary', 'lx_render_product_coupons_list', 25 );

/**
 * Customize WooCommerce Cart Totals Coupon Label
 */
add_filter( 'woocommerce_cart_totals_coupon_label', function( $label, $coupon ) {
    // If wc_cart_totals_coupon_label is called with $echo = false, it's for attributes like data-title. Return plain text.
    $backtrace = debug_backtrace( 0, 5 );
    foreach ( $backtrace as $step ) {
        if ( isset( $step['function'] ) && $step['function'] === 'wc_cart_totals_coupon_label' ) {
            if ( isset( $step['args'][1] ) && $step['args'][1] === false ) {
                return esc_html__( 'Mã giảm giá:', 'lx-landing' ) . ' ' . $coupon->get_code();
            }
        }
    }
    
    return esc_html__( 'Mã giảm giá:', 'lx-landing' ) . ' <span class="lx_cart_coupon_code">' . esc_html( $coupon->get_code() ) . '</span>';
}, 20, 2 );

/**
 * Customize WooCommerce Cart Totals Coupon HTML (Replace [Xóa] text with FontAwesome trash icon)
 */
add_filter( 'woocommerce_cart_totals_coupon_html', function( $coupon_html, $coupon, $discount_amount_html ) {
    $remove_url = add_query_arg(
        array(
            'remove_coupon' => urlencode( $coupon->get_code() ),
        ),
        defined( 'WOOCOMMERCE_CHECKOUT' ) ? wc_get_checkout_url() : wc_get_cart_url()
    );
    
    $remove_link = sprintf(
        '<a href="%s" class="woocommerce-remove-coupon" data-coupon="%s" style="margin-left: 8px; text-decoration: none; display: inline-flex; align-items: center; vertical-align: middle;" title="%s"><i class="fa-regular fa-trash-can" style="color: #ef4444; font-size: 14px;"></i></a>',
        esc_url( $remove_url ),
        esc_attr( $coupon->get_code() ),
        esc_attr__( 'Xóa', 'lx-landing' )
    );
    
    return '<span class="lx_coupon_discount_amount">' . $discount_amount_html . '</span>' . $remove_link;
}, 20, 3 );

/**
 * Render Upsell products as "Mua kèm Deal Sốc" below Add to Cart form.
 */
function lx_woo_output_upsells_deal_soc() {
    global $product;
    if ( ! is_a( $product, 'WC_Product' ) ) {
        return;
    }

    $upsell_ids = $product->get_upsells();
    if ( empty( $upsell_ids ) ) {
        return;
    }

    ?>
    <div class="lx_upsells_deal_soc_wrapper">
        <h4 class="lx_upsells_deal_soc_title"><?php esc_html_e('Mua kèm ưu đãi', 'lx-landing'); ?></h4>
        <div class="lx_upsells_deal_soc_list">
            <?php foreach ( $upsell_ids as $upsell_id ) : 
                $upsell_product = wc_get_product( $upsell_id );
                if ( ! $upsell_product || ! $upsell_product->is_visible() ) {
                    continue;
                }
                
                $image_id  = $upsell_product->get_image_id();
                $image_url = $image_id ? wp_get_attachment_image_url( $image_id, 'thumbnail' ) : wc_placeholder_img_src();
                $title     = $upsell_product->get_name();
                
                $percentage = 0;
                if ( $upsell_product->is_on_sale() ) {
                    $reg_price  = floatval( $upsell_product->get_regular_price() );
                    $sale_price = floatval( $upsell_product->get_sale_price() );
                    if ( $reg_price > 0 && $sale_price > 0 ) {
                        $percentage = round( ( ( $reg_price - $sale_price ) / $reg_price ) * 100 );
                    }
                }
                
                $active_price  = $upsell_product->get_price();
                $regular_price = $upsell_product->get_regular_price();
                ?>
                <div class="lx_upsell_item">
                    <div class="lx_upsell_image_wrapper">
                        <img src="<?php echo $image_url; ?>" alt="<?php echo $title; ?>" />
                        <?php if ( $percentage > 0 ) : ?>
                            <span class="lx_upsell_discount_badge">-<?php echo $percentage; ?>%</span>
                        <?php endif; ?>
                    </div>
                    <div class="lx_upsell_info">
                        <div class="lx_upsell_title"><?php echo $title; ?></div>
                        <div class="lx_upsell_price_box">
                            <?php if ( $upsell_product->is_on_sale() && ! empty( $regular_price ) ) : ?>
                                <span class="lx_upsell_reg_price"><?php echo wc_price( $regular_price ); ?></span>
                            <?php endif; ?>
                            <span class="lx_upsell_active_price"><?php echo wc_price( $active_price ); ?></span>
                        </div>
                    </div>
                    <div class="lx_upsell_action">
                        <button type="button" class="lx_upsell_buy_btn" data-product-id="<?php echo $upsell_id; ?>">Mua kèm</button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
}
add_action( 'woocommerce_after_add_to_cart_form', 'lx_woo_output_upsells_deal_soc', 15 );

/**
 * Handle AJAX add-to-cart for linked upsell products enqueued in footer.
 */
function lx_woo_upsell_deal_soc_script() {
    if ( ! is_product() && empty($GLOBALS['lx_single_product_rendered']) ) {
        return;
    }
    ?>
    <script type="text/javascript">
    jQuery(document).ready(function($) {
        $(document).on('click', '.lx_upsell_buy_btn', function(e) {
            e.preventDefault();
            var $btn = $(this);
            if ($btn.hasClass('loading') || $btn.hasClass('added')) {
                return;
            }
            
            var product_id = $btn.data('product-id');
            if (!product_id) return;
            
            $btn.addClass('loading').text('Đang thêm...');
            
            $.ajax({
                type: 'POST',
                url: typeof wc_add_to_cart_params !== 'undefined' 
                    ? wc_add_to_cart_params.wc_ajax_url.toString().replace('%%endpoint%%', 'add_to_cart') 
                    : '/?wc-ajax=add_to_cart',
                data: {
                    product_id: product_id,
                    quantity: 1
                },
                success: function(response) {
                    if (response.error && response.product_url) {
                        window.location.href = response.product_url;
                        return;
                    }
                    
                    $(document.body).trigger('added_to_cart', [response.fragments, response.cart_hash, $btn]);
                    
                    $btn.removeClass('loading').addClass('added').text('Đã thêm');
                    setTimeout(function() {
                        $btn.removeClass('added').text('Mua kèm');
                    }, 2000);
                },
                error: function() {
                    $btn.removeClass('loading').text('Lỗi!');
                    setTimeout(function() {
                        $btn.text('Mua kèm');
                    }, 2000);
                }
            });
        });
    });
    </script>
    <?php
}
add_action( 'wp_footer', 'lx_woo_upsell_deal_soc_script', 32 );

/**
 * Remove default WooCommerce upsell display from the bottom of single product summary
 */
remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_upsell_display', 15 );

/**
 * Handle sticky cart form scroll trigger.
 */
function lx_woo_sticky_purchase_bar_script() {
    if ( ! is_product() && empty($GLOBALS['lx_single_product_rendered']) ) {
        return;
    }
    
    global $product;
    if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
        return;
    }
    if ( empty( $product->get_price() ) || $product->get_price() == 0 ) {
        return;
    }

    $product_name = $product->get_name();
    $product_price_html = $product->get_price_html();
    
    $product_image_id = $product->get_image_id();
    $product_image_url = $product_image_id ? wp_get_attachment_image_url( $product_image_id, 'thumbnail' ) : wc_placeholder_img_src();
    ?>
    <div class="lx_mobile_sticky_buy_bar">
        <div class="lx_mobile_sticky_product_info">
            <img src="<?php echo esc_url($product_image_url); ?>" alt="<?php echo esc_attr($product_name); ?>" class="lx_mobile_sticky_thumb" />
            <div class="lx_mobile_sticky_details">
                <h4 class="lx_mobile_sticky_title"><?php echo esc_html($product_name); ?></h4>
                <div class="lx_mobile_sticky_price"><?php echo $product_price_html; ?></div>
            </div>
        </div>
        <button type="button" class="lx_mobile_sticky_buy_btn"><?php esc_html_e('Mua ngay', 'lx-landing'); ?></button>
    </div>

    <script type="text/javascript">
    jQuery(document).ready(function($) {
        var $cartForm = $('form.cart');
        if ($cartForm.length === 0) {
            return;
        }

        var $mobileStickyBar = $('.lx_mobile_sticky_buy_bar');
        if ($mobileStickyBar.length === 0) {
            return;
        }

        var formOffsetTop = $cartForm.offset().top;
        var formHeight = $cartForm.outerHeight();

        function checkMobileSticky() {
            if ($(window).width() >= 1200) {
                $mobileStickyBar.removeClass('is-visible');
                return;
            }
            var scrollTop = $(window).scrollTop();
            var triggerPoint = formOffsetTop + formHeight + 20;

            if (scrollTop > triggerPoint) {
                $mobileStickyBar.addClass('is-visible');
            } else {
                $mobileStickyBar.removeClass('is-visible');
            }
        }

        function updateFormOffset() {
            if ($(window).width() < 1200) {
                formOffsetTop = $cartForm.offset().top;
                formHeight = $cartForm.outerHeight();
                checkMobileSticky();
            } else {
                $mobileStickyBar.removeClass('is-visible');
            }
        }

        $(window).on('resize.lxMobileStickyCart load.lxMobileStickyCart', updateFormOffset);
        $(window).on('scroll.lxMobileStickyCart', checkMobileSticky);

        // Click handler to scroll to cart form
        $(document).on('click', '.lx_mobile_sticky_buy_btn', function(e) {
            e.preventDefault();
            var targetScroll = $cartForm.offset().top - 100;
            $('html, body').animate({
                scrollTop: targetScroll
            }, 600);
            
            // Highlight/flash the form for a visual cue
            $cartForm.addClass('lx_highlight_form');
            setTimeout(function() {
                $cartForm.removeClass('lx_highlight_form');
            }, 1500);
        });
    });
    </script>
    <?php
}
add_action( 'wp_footer', 'lx_woo_sticky_purchase_bar_script', 32 );

/**
 * Output Recently Viewed Products on Single Product Page
 */
function lx_woo_output_recently_viewed_products() {
    if ( ! is_product() && empty($GLOBALS['lx_single_product_rendered']) ) {
        return;
    }
    
    $viewed_products = ! empty( $_COOKIE['woocommerce_recently_viewed'] ) ? explode( '|', wp_unslash( $_COOKIE['woocommerce_recently_viewed'] ) ) : array();
    if ( empty( $viewed_products ) ) {
        return;
    }
    
    global $post;
    
    // Exclude current product
    if ( ( $key = array_search( $post->ID, $viewed_products ) ) !== false ) {
        unset( $viewed_products[$key] );
    }
    
    if ( empty( $viewed_products ) ) {
        return;
    }
    
    $args = array(
        'post_type'      => 'product',
        'post_status'    => 'publish',
        'posts_per_page' => 8,
        'post__in'       => $viewed_products,
        'orderby'        => 'post__in',
    );
    
    $query = new WP_Query( $args );
    
    if ( $query->have_posts() ) {
        echo '<div class="lx_shop_container lx_single_product_section lx_recently_viewed_wrapper" style="margin-top: 40px;">';
        echo '<div class="lx_single_product_section_inner">';
        echo '<h2 class="lx_single_section_heading">' . esc_html__('Sản phẩm đã xem', 'lx-landing') . '</h2>';
        echo '<div class="woocommerce">';
        echo '<div class="products lx_woo_products_slider lx_slick_slider" data-columns="4" data-arrows="yes" data-dots="no">';
        
        while ( $query->have_posts() ) {
            $query->the_post();
            echo '<div class="lx_slide_item">';
            echo '<ul class="products">';
            wc_get_template_part( 'content', 'product' );
            echo '</ul>';
            echo '</div>';
        }
        
        echo '</div>';
        echo '</div>';
        echo '</div>';
        echo '</div>';
        
        wp_reset_postdata();
        
        // Ensure slick slider is initialized
        ?>
        <script>
            jQuery(document).ready(function($) {
                var $slider = $('.lx_recently_viewed_wrapper .lx_woo_products_slider');
                if ($slider.length && typeof $.fn.slick === 'function' && !$slider.hasClass('slick-initialized')) {
                    var columns = parseInt($slider.data('columns')) || 4;
                    var showArrows = $slider.data('arrows') === 'yes';
                    var showDots = $slider.data('dots') === 'yes';
                    
                    $slider.slick({
                        slidesToShow: columns,
                        slidesToScroll: 1,
                        autoplay: false,
                        adaptiveHeight: false,
                        dots: showDots,
                        arrows: showArrows,
                        prevArrow: '<button type="button" class="slick-prev" aria-label="Trước"><i class="fas fa-chevron-left" aria-hidden="true"></i></button>',
                        nextArrow: '<button type="button" class="slick-next" aria-label="Tiếp"><i class="fas fa-chevron-right" aria-hidden="true"></i></button>',
                        responsive: [
                            {
                                breakpoint: 1200,
                                settings: {
                                    slidesToShow: 3
                                }
                            },
                            {
                                breakpoint: 768,
                                settings: {
                                    slidesToShow: 2
                                }
                            },
                            {
                                breakpoint: 576,
                                settings: {
                                    slidesToShow: 2
                                }
                            }
                        ]
                    });
                }
            });
        </script>
        <?php
    }
}
add_action( 'woocommerce_after_single_product_summary', 'lx_woo_output_recently_viewed_products', 25 );

/**
 * Track Product View for Recently Viewed Products
 * WooCommerce by default only tracks if the core widget is active. We force tracking here.
 */
function lx_woo_track_product_view() {
    if ( ! is_singular( 'product' ) ) {
        return;
    }

    global $post;

    if ( empty( $_COOKIE['woocommerce_recently_viewed'] ) ) {
        $viewed_products = array();
    } else {
        $viewed_products = wp_parse_id_list( (array) explode( '|', wp_unslash( $_COOKIE['woocommerce_recently_viewed'] ) ) );
    }

    $keys = array_flip( $viewed_products );

    if ( isset( $keys[ $post->ID ] ) ) {
        unset( $viewed_products[ $keys[ $post->ID ] ] );
    }

    $viewed_products[] = $post->ID;

    if ( count( $viewed_products ) > 15 ) {
        array_shift( $viewed_products );
    }

    wc_setcookie( 'woocommerce_recently_viewed', implode( '|', $viewed_products ) );
}
add_action( 'template_redirect', 'lx_woo_track_product_view', 20 );

/**
 * Add review images file input below the comment textarea field
 */
function lx_add_review_images_field($comment_field) {
    if (is_product() || !empty($GLOBALS['lx_single_product_rendered'])) {
        $image_field = '<div class="lx_review_images_field">';
        $image_field .= '<span class="lx_upload_label">' . __('Thêm ảnh sản phẩm (tối đa 3 ảnh):', 'lx-landing') . '</span>';
        $image_field .= '<div class="lx_review_image_upload_wrapper">';
        $image_field .= '<div class="lx_review_image_previews"></div>';
        $image_field .= '<label for="lx_review_images" class="lx_review_image_upload_btn">';
        $image_field .= '<span class="lx_plus_icon">+</span>';
        $image_field .= '</label>';
        $image_field .= '<input type="file" id="lx_review_images" name="lx_review_images[]" multiple accept="image/*" style="display: none;" />';
        $image_field .= '</div>';
        $image_field .= '</div>';

        // Add jQuery script to handle preview, deletion and limiting to 3 files
        $image_field .= '<script type="text/javascript">
            jQuery(document).ready(function($) {
                var selectedFiles = [];
                var $input = $("#lx_review_images");
                var $previews = $(".lx_review_image_previews");
                var $uploadBtn = $(".lx_review_image_upload_btn");
                
                // Dynamically find parent form and set enctype
                var $form = $input.closest("form");
                if ($form.length) {
                    $form.attr("enctype", "multipart/form-data");
                    $form.on("submit", function() {
                        $form.attr("enctype", "multipart/form-data");
                    });
                }

                $input.on("change", function(e) {
                    var files = e.target.files;
                    if (!files.length) return;

                    var remaining = 3 - selectedFiles.length;
                    var countToAdd = Math.min(files.length, remaining);

                    for (var i = 0; i < countToAdd; i++) {
                        var file = files[i];
                        selectedFiles.push(file);
                        
                        (function(f) {
                            var reader = new FileReader();
                            reader.onload = function(e) {
                                var previewHtml = \'<div class="lx_review_image_preview_item" data-name="\' + f.name + \'"><img src="\' + e.target.result + \'" /><span class="lx_review_image_remove"><i class="fa-solid fa-xmark"></i></span></div>\';
                                $previews.append(previewHtml);
                            };
                            reader.readAsDataURL(f);
                        })(file);
                    }

                    // Reset the file input so the same file can be chosen again
                    updateFileInput();
                });

                $(document).on("click", ".lx_review_image_remove", function() {
                    var $item = $(this).closest(".lx_review_image_preview_item");
                    var name = $item.attr("data-name");
                    
                    selectedFiles = selectedFiles.filter(function(file) {
                        return file.name !== name;
                    });

                    $item.remove();
                    updateFileInput();
                });

                function updateFileInput() {
                    if (window.DataTransfer) {
                        var dataTransfer = new DataTransfer();
                        selectedFiles.forEach(function(file) {
                            dataTransfer.items.add(file);
                        });
                        $input[0].files = dataTransfer.files;
                    }

                    if (selectedFiles.length >= 3) {
                        $uploadBtn.hide();
                    } else {
                        $uploadBtn.show();
                    }
                }
            });
        </script>';

        $comment_field .= $image_field;
    }
    return $comment_field;
}
add_filter('comment_form_field_comment', 'lx_add_review_images_field', 10, 1);

/**
 * Add enctype="multipart/form-data" to comment form using jQuery and comment_form_defaults filter
 */
function lx_add_review_form_enctype() {
    if (is_product() || !empty($GLOBALS['lx_single_product_rendered'])) {
        ?>
        <script type="text/javascript">
            jQuery(document).ready(function($) {
                var $form = $('#commentform');
                if ($form.length) {
                    $form.attr('enctype', 'multipart/form-data');
                }
            });
        </script>
        <?php
    }
}
add_action('comment_form_start', 'lx_add_review_form_enctype', 10);

function lx_add_review_form_enctype_defaults($defaults) {
    if (is_product() || !empty($GLOBALS['lx_single_product_rendered'])) {
        if (!isset($defaults['form_attributes'])) {
            $defaults['form_attributes'] = array();
        }
        $defaults['form_attributes']['enctype'] = 'multipart/form-data';
    }
    return $defaults;
}
add_filter('comment_form_defaults', 'lx_add_review_form_enctype_defaults', 10, 1);

/**
 * Handle review images upload and save to media library on comment submission
 */
function lx_save_review_images($comment_id, $comment_approved, $commentdata) {
    $post_id = $commentdata['comment_post_ID'];
    if (get_post_type($post_id) !== 'product') {
        return;
    }

    if (!empty($_FILES['lx_review_images'])) {
        $files = $_FILES['lx_review_images'];
        $uploaded_ids = array();

        require_once(ABSPATH . 'wp-admin/includes/image.php');
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        require_once(ABSPATH . 'wp-admin/includes/media.php');

        $count = count($files['name']);
        $limit = min($count, 3);

        for ($i = 0; $i < $limit; $i++) {
            if ($files['error'][$i] !== UPLOAD_ERR_OK) {
                continue;
            }

            $file = array(
                'name'     => $files['name'][$i],
                'type'     => $files['type'][$i],
                'tmp_name' => $files['tmp_name'][$i],
                'error'    => $files['error'][$i],
                'size'     => $files['size'][$i],
            );

            $file_type = wp_check_filetype($file['name']);
            if (strpos($file_type['type'], 'image/') !== 0) {
                continue;
            }

            $upload_overrides = array('test_form' => false);
            $movefile = wp_handle_upload($file, $upload_overrides);

            if ($movefile && !isset($movefile['error'])) {
                $filename = $movefile['file'];
                $attachment = array(
                    'post_mime_type' => $movefile['type'],
                    'post_title'     => preg_replace('/\.[^.]+$/', '', basename($filename)),
                    'post_content'   => '',
                    'post_status'    => 'inherit'
                );

                $attach_id = wp_insert_attachment($attachment, $filename, $post_id);

                if (!is_wp_error($attach_id)) {
                    $attach_data = wp_generate_attachment_metadata($attach_id, $filename);
                    wp_update_attachment_metadata($attach_id, $attach_data);

                    $uploaded_ids[] = $attach_id;
                }
            }
        }

        if (!empty($uploaded_ids)) {
            update_comment_meta($comment_id, 'lx_review_images', $uploaded_ids);
        }
    }
}
add_action('comment_post', 'lx_save_review_images', 10, 3);

/**
 * Display review images under the comment text
 */
function lx_display_review_images($comment_text, $comment) {
    if (!$comment) {
        return $comment_text;
    }

    $post_id = $comment->comment_post_ID;
    if (get_post_type($post_id) !== 'product') {
        return $comment_text;
    }

    $image_ids = get_comment_meta($comment->comment_ID, 'lx_review_images', true);
    if (!empty($image_ids) && is_array($image_ids)) {
        $images_html = '<div class="lx_review_uploaded_images">';
        foreach ($image_ids as $img_id) {
            $img_url = wp_get_attachment_image_url($img_id, 'large');
            $thumb_url = wp_get_attachment_image_url($img_id, 'thumbnail');
            if ($img_url) {
                $images_html .= '<a href="' . $img_url . '" data-fancybox="review-gallery-' . $comment->comment_ID . '" class="lx_review_uploaded_image_link">';
                $images_html .= '<img src="' . $thumb_url . '" alt="review-image" class="lx_review_uploaded_image_thumb" />';
                $images_html .= '</a>';
            }
        }
        $images_html .= '</div>';
        $comment_text .= $images_html;
    }

    return $comment_text;
}
add_filter('comment_text', 'lx_display_review_images', 10, 2);

/**
 * Mobile-specific Layout Reordering (17 items)
 */
add_action('wp', 'lx_reorder_single_product_mobile_layout', 999);
function lx_reorder_single_product_mobile_layout() {
    if ( ! wp_is_mobile() ) {
        return;
    }

    // 1. Breadcrumb: Hide default desktop breadcrumb on mobile
    remove_action('woocommerce_single_product_summary', 'woocommerce_breadcrumb', 4);

    // 2. Product Images: Move BELOW Rating (6) and ABOVE Promotions (7)
    remove_action('woocommerce_before_single_product_summary', 'woocommerce_show_product_images', 20);
    add_action('woocommerce_single_product_summary', 'lx_woo_mobile_wrapped_product_images', 6);

    // 3. Flash sale: Move below Title (Title is priority 5)
    remove_action('woocommerce_single_product_summary', 'lx_render_product_flash_sale_countdown', 5);
    if (function_exists('lx_render_product_flash_sale_countdown')) {
        add_action('woocommerce_single_product_summary', 'lx_render_product_flash_sale_countdown', 5);
    }

    // 6. Điểm nổi bật: Move between Rating (6) and Price (10)
    remove_action('woocommerce_single_product_summary', 'lx_render_product_promotions_hook', 25);
    add_action('woocommerce_single_product_summary', 'lx_render_product_promotions_hook', 7);

    // Note for 8, 9, 10, 11 (Biến thể, Số lượng, Deal Sốc, Nút Mua):
    // We move Deal Sốc to be inside the cart form area BEFORE the add to cart button.
    remove_action('woocommerce_after_add_to_cart_form', 'lx_woo_output_upsells_deal_soc', 15);
    add_action('woocommerce_before_add_to_cart_button', 'lx_woo_output_upsells_deal_soc', 10);

    // 14. Tóm tắt sản phẩm (Excerpt): Removed mobile reordering to prevent description jumping down below reviews.
    // remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_excerpt', 8);
    // add_action('woocommerce_after_single_product_summary', 'woocommerce_template_single_excerpt', 12);

    // 15. Mô tả chi tiết: Keep at default priority 10
    remove_action('woocommerce_after_single_product_summary', 'lx_woo_output_detailed_description', 10);
    remove_action('woocommerce_after_single_product_summary', 'lx_woo_output_detailed_description', 12);
    add_action('woocommerce_after_single_product_summary', 'lx_woo_output_detailed_description', 10);

    // Ensure Product Specs (Thông số) are inside main content bottom on mobile (10)
    remove_action('woocommerce_after_single_product_summary', 'lx_auto_render_product_specs', 10);
    remove_action('woocommerce_after_single_product_summary', 'lx_auto_render_product_specs', 12);
    remove_action('woocommerce_after_single_product_summary', 'lx_auto_render_product_specs', 13);
    remove_action('lx_product_main_content_bottom', 'lx_auto_render_product_specs', 10);
    add_action('lx_product_main_content_bottom', 'lx_auto_render_product_specs', 10);

    // Move Video Slider below Specs (13)
    remove_action('woocommerce_after_single_product_summary', 'lx_woo_output_product_video_slider', 13);
    add_action('woocommerce_after_single_product_summary', 'lx_woo_output_product_video_slider', 14);

    // Ensure FAQs are below Video (14)
    remove_action('woocommerce_after_single_product_summary', 'lx_woo_output_product_faqs', 14);
    add_action('woocommerce_after_single_product_summary', 'lx_woo_output_product_faqs', 15);
}

// 16. FAQs: Render globally (desktop & mobile) BELOW Specs (12) and ABOVE Reviews (15)
add_action('woocommerce_after_single_product_summary', 'lx_woo_output_product_faqs', 14);

/**
 * Output Product FAQs using lx_faqs_v1 template structure
 */
function lx_woo_output_product_faqs() {
    global $product;
    if (!$product) return;
    
    $faqs = function_exists('get_field') ? get_field('lx_product_faqs', $product->get_id()) : null;
    if (empty($faqs) || !is_array($faqs)) return;
    ?>
    <div class="lx_single_product_section lx-product-faqs-wrapper">
        <div class="lx_single_product_section_inner">
            <h2 class="lx_single_section_heading">Câu hỏi thường gặp</h2>
            <section class="lx_section lx_faqs lx_faqs_v1" style="padding: 0;">
                <div class="lx_faq_accordion">
                    <?php foreach ($faqs as $idx => $item) : ?>
                        <div class="lx_faq_item">
                            <div class="lx_faq_header" role="button" tabindex="0" aria-expanded="false">
                                <span class="lx_faq_question lx_wow_item"><?php echo esc_html($item['question']); ?></span>
                                <span class="lx_faq_icon">
                                    <i class="fa-solid fa-plus"></i>
                                    <i class="fa-solid fa-minus"></i>
                                </span>
                            </div>
                            <div class="lx_faq_content_wrapper">
                                <div class="lx_faq_body">
                                    <div class="lx_text_editor">
                                        <?php echo wp_kses_post($item['answer']); ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>
    </div>
    <?php
}

/**
 * Output product images wrapped in its gallery wrapper for mobile reordering.
 */
function lx_woo_mobile_wrapped_product_images() {
    echo '<div class="lx_gallery_col_wrapper lx_gallery_col_wrapper_mobile">';
    woocommerce_show_product_images();
    echo '</div>';
}

add_action('woocommerce_before_add_to_cart_quantity', 'lx_woo_qty_wrapper_open', 1);
function lx_woo_qty_wrapper_open() {
    echo '<div class="lx-quantity-wrapper"><span class="lx-qty-label">Số lượng:</span>';
}

add_action('woocommerce_after_add_to_cart_quantity', 'lx_woo_qty_wrapper_close', 99);
function lx_woo_qty_wrapper_close() {
    echo '</div>';
}

/**
 * Handle Variation UI logic:
 * 1. Move variation price to replace main price.
 * 2. Auto-select first variation.
 */
add_action('wp_footer', 'lx_custom_variation_scripts', 99);
function lx_custom_variation_scripts() {
    if ( ! is_product() && empty($GLOBALS['lx_single_product_rendered']) ) return;
    ?>
    <script type="text/javascript">
    jQuery(document).ready(function($) {
        var $form = $('.variations_form');
        if ($form.length > 0) {
            
            // 1. Move variation price, sale badge & mobile sticky price to main summary
            var $saleBadges = $('.lx_gallery_col_wrapper span.onsale, .lx_product_gallery span.onsale');
            var $stickyPrice = $('.lx_mobile_sticky_buy_bar .lx_mobile_sticky_price');
            if ($stickyPrice.length && !$stickyPrice.data('original-price')) {
                $stickyPrice.data('original-price', $stickyPrice.html());
            }

            $form.on('show_variation', function(event, variation) {
                if (variation.price_html) {
                    var $mainPrice = $('.summary > .price').first();
                    if ($mainPrice.length) {
                        if (!$mainPrice.data('original-price')) {
                            $mainPrice.data('original-price', $mainPrice.html());
                        }
                        var $parsed = $('<div>').html(variation.price_html);
                        var innerHtml = $parsed.find('.price').length ? $parsed.find('.price').first().html() : variation.price_html;
                        $mainPrice.html(innerHtml);
                    }
                    if ($stickyPrice.length) {
                        $stickyPrice.html(innerHtml);
                    }
                }
                if ($saleBadges.length) {
                    var isVarSale = (parseFloat(variation.display_regular_price) > parseFloat(variation.display_price));
                    if (isVarSale) {
                        var pct = Math.round(((variation.display_regular_price - variation.display_price) / variation.display_regular_price) * 100);
                        if (pct > 0) {
                            $saleBadges.text('-' + pct + '%');
                        }
                        $saleBadges.removeClass('is-hidden-variation-sale');
                    } else {
                        $saleBadges.addClass('is-hidden-variation-sale');
                    }
                }
            });
            
            // Restore main price & sale badge when variation is cleared
            $form.on('hide_variation', function() {
                var $mainPrice = $('.summary > .price').first();
                if ($mainPrice.length && $mainPrice.data('original-price')) {
                    $mainPrice.html($mainPrice.data('original-price'));
                }
                if ($stickyPrice.length && $stickyPrice.data('original-price')) {
                    $stickyPrice.html($stickyPrice.data('original-price'));
                }
                if ($saleBadges.length) {
                    $saleBadges.removeClass('is-hidden-variation-sale');
                }
            });
            
            // 2. Auto-select first variation if none is selected
            setTimeout(function() {
                var hasSelection = false;
                $form.find('select').each(function() {
                    if ($(this).val() !== '') hasSelection = true;
                });
                
                if (!hasSelection) {
                    // Try to click the first swatch/button if available
                    var $swatches = $form.find('.vi-wpvs-option-wrap, .swatch, .tawcvs-swatch, .wvs-item, .variable-item');
                    if ($swatches.length > 0) {
                        $form.find('.variations .value').each(function() {
                            $(this).find('.vi-wpvs-option-wrap, .swatch, .tawcvs-swatch, .wvs-item, .variable-item').not('.disabled, .selected').first().trigger('click');
                        });
                    } else {
                        // Otherwise select first option in select dropdowns
                        $form.find('select').each(function() {
                            var $options = $(this).find('option');
                            if ($options.length > 1) { 
                                $(this).val($options.eq(1).attr('value')).trigger('change');
                            }
                        });
                    }
                }
            }, 100);
        }
    });
    </script>
    <?php
}

/**
 * Force WooCommerce to use full image size for single product gallery main image
 */
add_filter('woocommerce_gallery_image_size', function($size) {
    return 'full';
});

// ── Product Redirect Logic ────────────────────────────────────
add_filter('post_type_link', 'lx_product_redirect_permalink', 10, 2);
function lx_product_redirect_permalink($permalink, $post) {
    if ($post->post_type !== 'product') {
        return $permalink;
    }
    
    if (function_exists('get_field')) {
        $enable_redirect = get_field('lx_redirect_toggle', $post->ID);
        if ($enable_redirect) {
            $redirect_url = get_field('lx_redirect_url', $post->ID);
            if (!empty($redirect_url)) {
                return $redirect_url;
            }
        }
    }
    
    return $permalink;
}

add_action('template_redirect', 'lx_product_redirect_frontend');
function lx_product_redirect_frontend() {
    if (is_product()) {
        $product_id = get_queried_object_id();
        if (function_exists('get_field')) {
            $enable_redirect = get_field('lx_redirect_toggle', $product_id);
            if ($enable_redirect) {
                $redirect_url = get_field('lx_redirect_url', $product_id);
                if (!empty($redirect_url)) {
                    wp_redirect($redirect_url, 301);
                    exit;
                }
            }
        }
    }
}

/**
 * Render PDF documents on WooCommerce single product summary page
 */
function lx_render_pdf_documents_button() {
    global $product;
    if (!$product) {
        return;
    }
    
    $product_id = $product->get_id();
    $pdf_docs = function_exists('get_field') ? get_field('lx_tai_lieu_tai_xuong', $product_id) : null;
    
    if (empty($pdf_docs) || !is_array($pdf_docs)) {
        return;
    }
    
    echo '<div class="lx_pdf_documents_container">';
    foreach ($pdf_docs as $doc) {
        $file = isset($doc['file']) ? $doc['file'] : null;
        
        if (empty($file)) {
            continue;
        }
        
        $file_url = is_array($file) ? $file['url'] : $file;
        $display_title = is_array($file) && !empty($file['title']) ? $file['title'] : (is_array($file) && !empty($file['filename']) ? $file['filename'] : __('Tải tài liệu PDF', 'lx-landing'));
        
        echo sprintf(
            '<a href="%s" target="_blank" class="lx_pdf_doc_item" rel="noopener noreferrer" data-tooltip="%s"><i class="fa-solid fa-file-pdf"></i></a>',
            $file_url,
            $display_title
        );
    }
    echo '</div>';
}
add_action('woocommerce_single_product_summary', 'lx_render_pdf_documents_button', 35);

