<?php
/**
 * LX Woo Shop Hooks
 * 
 * Custom hooks for Shop and Category archives.
 * 
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Add custom WooCommerce body classes
 * 
 * @param array $classes Existing body classes.
 * @return array Modified body classes.
 */
function lx_woo_add_body_classes($classes) {
    if (function_exists('lx_woo_ui_is_woo_page') && !lx_woo_ui_is_woo_page()) {
        return $classes;
    }
    if (class_exists('WooCommerce')) {
        $classes[] = 'lx_landing_woo';

        $layout_style = function_exists('lx_get_field') ? lx_get_field('lx_woo_layout_style', 'option') : (function_exists('get_field') ? get_field('lx_woo_layout_style', 'option') : 'default');
        if (empty($layout_style)) $layout_style = 'default';


        $classes[] = 'lx_landing_woo_' . sanitize_html_class($layout_style);

        if (is_product()) {
            $single_style = function_exists('get_field') ? get_field('lx_woo_single_layout_style', 'option') : 'v2';
            if (empty($single_style) || $single_style === 'default') {
                $single_style = 'v2';
            }
            $classes[] = 'lx_single_layout_' . sanitize_html_class($single_style);

            $show_add_to_cart = function_exists('get_field') ? get_field('lx_woo_single_enable_add_to_cart', 'option') : true;
            if ($show_add_to_cart === false || $show_add_to_cart === 0 || $show_add_to_cart === '0') {
                $classes[] = 'lx_hide_single_add_to_cart';
            }
        }
        $classes[] = 'lx_landing_woo_default';
        if ($layout_style !== 'default') {
            $classes[] = 'lx_landing_woo_' . sanitize_html_class($layout_style);
        }
        
        $classes[] = 'lx_mobile_columns_2';

        // Add UI flags
        if (is_product_category() || is_product_tag() || is_tax('product_brand')) {
            $classes[] = 'lx_is_category_ui';
        } else if (is_shop() && !is_search()) {
            $classes[] = 'lx_is_shop_ui';
        }

        $site_mode = function_exists('lx_get_field') ? lx_get_field('lx_woo_site_mode', 'option') : (function_exists('get_field') ? get_field('lx_woo_site_mode', 'option') : '');
        if ($site_mode === 'b2b') {
            $classes[] = 'lx_woo_site_b2b';
        }
    }
    return $classes;
}
add_filter('body_class', 'lx_woo_add_body_classes', 9999999);

/**
 * Customize Sale Flash Badge to show percentage
 */
add_filter('woocommerce_sale_flash', function($html, $post, $product) {
    if ($product->is_on_sale()) {
        if ($product->is_type('variable')) {
            $available_variations = $product->get_available_variations();
            $max_percentage = 0;
            foreach ($available_variations as $variation) {
                $reg = $variation['display_regular_price'];
                $sale = $variation['display_price'];
                if ($reg > $sale) {
                    $perc = round((($reg - $sale) / $reg) * 100);
                    if ($perc > $max_percentage) { $max_percentage = $perc; }
                }
            }
            return '<span class="onsale">-' . $max_percentage . '%</span>';
        } else {
            $regular = $product->get_regular_price();
            $sale = $product->get_sale_price();
            if ($regular > 0) {
                $percentage = round((($regular - $sale) / $regular) * 100);
                return '<span class="onsale">-' . $percentage . '%</span>';
            }
        }
    }
    return $html;
}, 10, 3);

/**
 * Thêm Container trang Shop
 */
function lx_add_shop_sidebar() {
    if (is_shop() || is_product_category() || is_product_tag()) {
        $layout_style = function_exists('lx_get_field') ? lx_get_field('lx_woo_layout_style', 'option') : (function_exists('get_field') ? get_field('lx_woo_layout_style', 'option') : 'default');
        if (empty($layout_style)) $layout_style = 'default';

        echo '<div class="lx_shop_container">';
        echo '<div class="row">';
        
        if ($layout_style === 'sidebar') {
            echo '<div class="col-xl-3 col-12 lx_shop_sidebar">';
            lx_woo_filter_drawer();
            echo '</div>';
            echo '<div class="col-xl-9 col-12 lx_shop_main_content mb-5 mb-xl-0">';
        } else {
            echo '<div class="col-12 lx_shop_main_content mb-5 mb-xl-0">';
        }

        echo '<div class="lx_shop_main_inner">';
        
        // Hiển thị Breadcrumb và Title
        echo '<div class="lx_shop_header_title_wrap">';
        woocommerce_breadcrumb();
        echo '</div>';
    }
}
add_action('woocommerce_before_main_content', 'lx_add_shop_sidebar', 20);

/**
 * Add Short Description field to Product Category Admin Screen
 */
// 1. Add to the "Add New Category" screen
add_action( 'product_cat_add_form_fields', 'lx_add_category_short_desc_field', 10, 1 );
function lx_add_category_short_desc_field( $taxonomy ) {
    ?>
    <div class="form-field term-short-desc-wrap">
        <label for="mo_ta_ngan"><?php _e( 'Mô tả ngắn', 'lx-landing' ); ?></label>
        <textarea name="mo_ta_ngan" id="mo_ta_ngan" rows="3" cols="40"></textarea>
        <p class="description"><?php _e( 'Mô tả ngắn gọn hiển thị ngay dưới tiêu đề danh mục sản phẩm.', 'lx-landing' ); ?></p>
    </div>
    <?php
}

// 2. Add to the "Edit Category" screen
add_action( 'product_cat_edit_form_fields', 'lx_edit_category_short_desc_field', 10, 2 );
function lx_edit_category_short_desc_field( $term, $taxonomy ) {
    $short_desc = get_term_meta( $term->term_id, 'mo_ta_ngan', true );
    ?>
    <tr class="form-field term-short-desc-wrap">
        <th scope="row" valign="top"><label for="mo_ta_ngan"><?php _e( 'Mô tả ngắn', 'lx-landing' ); ?></label></th>
        <td>
            <textarea name="mo_ta_ngan" id="mo_ta_ngan" rows="3" cols="50" class="large-text"><?php echo esc_textarea( $short_desc ); ?></textarea>
            <p class="description"><?php _e( 'Mô tả ngắn gọn hiển thị ngay dưới tiêu đề danh mục sản phẩm.', 'lx-landing' ); ?></p>
        </td>
    </tr>
    <?php
}

// 3. Save the field
add_action( 'created_product_cat', 'lx_save_category_short_desc_field', 10, 2 );
add_action( 'edited_product_cat', 'lx_save_category_short_desc_field', 10, 2 );
function lx_save_category_short_desc_field( $term_id, $tt_id ) {
    if ( isset( $_POST['mo_ta_ngan'] ) ) {
        update_term_meta( $term_id, 'mo_ta_ngan', wp_kses_post( $_POST['mo_ta_ngan'] ) );
    }
}

/**
 * Render Short Description below the main page title
 */
add_action('woocommerce_archive_description', function() {
    if (is_product_category() || is_product_tag() || is_tax()) {
        $term = get_queried_object();
        if ($term) {
            $short_desc = '';
            // Ưu tiên lấy từ ACF nếu có
            if (function_exists('get_field')) {
                $short_desc = get_field('mo_ta_ngan', $term);
            }
            // Nếu ACF rỗng hoặc không dùng ACF, lấy từ term meta mặc định
            if (empty($short_desc)) {
                $short_desc = get_term_meta($term->term_id, 'mo_ta_ngan', true);
            }
            
            if (!empty($short_desc)) {
                echo '<div class="lx_shop_short_desc">' . wp_kses_post($short_desc) . '</div>';
            }
        }
    }
}, 5);

function lx_close_shop_sidebar() {
    if (is_shop() || is_product_category() || is_product_tag()) {
        echo '</div><!-- /.lx_shop_main_inner -->';
        
        // Render SEO description outside of the main inner white container, but inside the layout col-12
        if (function_exists('lx_display_archive_seo_description')) {
            lx_display_archive_seo_description();
        }
        
        echo '</div><!-- /.col -->';
        echo '</div><!-- /.row -->';
        echo '</div><!-- /.lx_shop_container -->';
    }
}
add_action('woocommerce_after_main_content', 'lx_close_shop_sidebar', 9);

/**
 * Thêm nút mở bộ lọc vào toolbar shop
 */
function lx_woo_filter_button() {
    if (is_shop() || is_product_category() || is_product_tag()) {
        $layout_style = function_exists('lx_get_field') ? lx_get_field('lx_woo_layout_style', 'option') : (function_exists('get_field') ? get_field('lx_woo_layout_style', 'option') : 'default');
        if (empty($layout_style)) $layout_style = 'default';
        $btn_class = ($layout_style === 'sidebar') ? 'lx_filter_toggle_btn d-xl-none' : 'lx_filter_toggle_btn';
        ?>
        <button type="button" class="<?php echo esc_attr($btn_class); ?>">
            <i class="fa-solid fa-sliders"></i>
            <span><?php esc_html_e('Bộ lọc', 'lx-landing'); ?></span>
        </button>
        <?php
    }
}
add_action('woocommerce_before_shop_loop', 'lx_woo_filter_button', 18);

/**
 * Hiển thị bảng lọc Off-canvas ở chân trang
 */
function lx_woo_filter_drawer() {
    if (!class_exists('WooCommerce')) {
        return;
    }
    

    $current_cats = isset($_GET['filter_cat']) ? (array) $_GET['filter_cat'] : array();
    $current_cats = array_map('sanitize_text_field', $current_cats);
    if ( empty( $current_cats ) && is_product_category() ) {
        $current_term = get_queried_object();
        if ( $current_term && ! is_wp_error( $current_term ) ) {
            $current_cats = array( $current_term->slug );
        }
    }
    $current_tags = isset($_GET['product_tag']) ? (array) $_GET['product_tag'] : array();
    $min_price = isset($_GET['min_price']) ? sanitize_text_field($_GET['min_price']) : '';
    $max_price = isset($_GET['max_price']) ? sanitize_text_field($_GET['max_price']) : '';
    $search_query = isset($_GET['key']) ? sanitize_text_field($_GET['key']) : '';
    
    // Get absolute min and max prices from product catalog
    global $wpdb;
    $prices = $wpdb->get_row( "
        SELECT MIN( CAST( meta_value AS DECIMAL(10,2) ) ) as min_price, MAX( CAST( meta_value AS DECIMAL(10,2) ) ) as max_price
        FROM {$wpdb->postmeta}
        WHERE meta_key = '_price' AND meta_value > 0
    " );
    $db_min_price = $prices ? floor($prices->min_price) : 0;
    $db_max_price = $prices ? ceil($prices->max_price) : 0;
    
    // Fallback if no prices found
    if ($db_max_price <= $db_min_price) {
        $db_max_price = 1000000;
    }

    $current_min = $min_price !== '' ? intval($min_price) : $db_min_price;
    $current_max = $max_price !== '' ? intval($max_price) : $db_max_price;

    $min_placeholder = $db_min_price > 0 ? number_format($db_min_price, 0, ',', '.') : __('Từ', 'lx-landing');
    $max_placeholder = $db_max_price > 0 ? number_format($db_max_price, 0, ',', '.') : __('Đến', 'lx-landing');

    // Get all product categories
    $categories = get_terms( array(
        'taxonomy'   => 'product_cat',
        'hide_empty' => true,
    ) );

    // Get all product tags
    $tags = get_terms( array(
        'taxonomy'   => 'product_tag',
        'hide_empty' => true,
    ) );
    ?>
    <div class="lx_filter_backdrop"></div>
    <div class="lx_shop_filter_drawer">
        <?php
        $layout_style = function_exists('lx_get_field') ? lx_get_field('lx_woo_layout_style', 'option') : (function_exists('get_field') ? get_field('lx_woo_layout_style', 'option') : 'default');
        if (empty($layout_style)) $layout_style = 'default';
        $header_class = ($layout_style === 'sidebar') ? 'lx_filter_drawer_header d-flex d-lg-none' : 'lx_filter_drawer_header';
        ?>
        <div class="lx_filter_drawer_header">
            <?php $filter_title = __('Bộ lọc', 'lx-landing'); ?>
            <h3><i class="fa-solid fa-sliders" style="margin-right: 8px; color: var(--primary, #0d6efd);"></i><?php echo esc_html($filter_title); ?></h3>
            <button type="button" class="lx_filter_drawer_close" aria-label="Đóng bộ lọc"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="lx_filter_drawer_body">
            <?php
            $form_action = get_permalink(wc_get_page_id('shop'));
            ?>
            <form method="get" action="<?php echo $form_action; ?>" class="lx_filter_form">
                
                <!-- Search block removed -->
                
                <!-- Categories -->
                <?php if (!empty($categories) && !is_wp_error($categories)) : ?>
                    <div class="lx_filter_group">
                        <h4><?php esc_html_e('Danh mục', 'lx-landing'); ?></h4>
                        <div class="lx_filter_categories_list">
                            <?php foreach ($categories as $cat) : 
                                $is_checked = in_array($cat->slug, $current_cats, true);
                            ?>
                                <label class="lx_cat_radio_label">
                                    <input type="checkbox" name="filter_cat[]" value="<?php echo $cat->slug; ?>" <?php checked($is_checked); ?> />
                                    <span class="cat-checkbox-box"></span>
                                    <span class="cat-name"><?php echo $cat->name; ?></span>
                                    <span class="cat-count"><?php echo $cat->count; ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
                <!-- Tags (Removed visual UI, only preserve active query tag in hidden input if on tag archive) -->
                <?php if (is_product_tag() && !is_shop()) : 
                    $current_term = get_queried_object();
                    if ($current_term && !is_wp_error($current_term)) :
                ?>
                    <input type="hidden" name="product_tag[]" value="<?php echo esc_attr($current_term->slug); ?>" />
                <?php 
                    endif;
                endif; ?>
                
                <!-- Attributes -->
                <?php
                if (function_exists('get_field')) {
                    $selected_attributes = get_field('lx_woo_filter_attributes', 'option');
                    if (!empty($selected_attributes) && is_array($selected_attributes)) {
                        foreach ($selected_attributes as $attr_slug) {
                            $attr_terms = get_terms([
                                'taxonomy' => $attr_slug,
                                'hide_empty' => true,
                            ]);
                            
                            if (!empty($attr_terms) && !is_wp_error($attr_terms)) {
                                $clean_slug = str_replace('pa_', '', $attr_slug);
                                $filter_name = 'filter_' . $clean_slug;
                                
                                $current_attr_values = isset($_GET[$filter_name]) ? wc_clean(wp_unslash($_GET[$filter_name])) : '';
                                if (is_array($current_attr_values)) {
                                    $current_attr_values = $current_attr_values[0]; // If it was array, take first
                                }
                                
                                $attr_label = wc_attribute_label($attr_slug);
                                ?>
                                <div class="lx_filter_group">
                                    <h4><?php echo esc_html($attr_label); ?></h4>
                                    <div class="lx_filter_categories_list">
                                        <label class="lx_cat_radio_label">
                                            <input type="radio" name="<?php echo esc_attr($filter_name); ?>" value="" <?php checked(empty($current_attr_values)); ?> />
                                            <span class="cat-radio-circle"></span>
                                            <span class="cat-name"><?php echo esc_html__('Tất cả', 'lx-landing') . ' ' . strtolower($attr_label); ?></span>
                                        </label>
                                        <?php foreach ($attr_terms as $term) : 
                                            $is_checked = ($term->slug === $current_attr_values);
                                        ?>
                                            <label class="lx_cat_radio_label">
                                                <input type="radio" name="<?php echo esc_attr($filter_name); ?>" value="<?php echo esc_attr($term->slug); ?>" <?php checked($is_checked); ?> />
                                                <span class="cat-radio-circle"></span>
                                                <span class="cat-name"><?php echo esc_html($term->name); ?></span>
                                                <span class="cat-count"><?php echo esc_html($term->count); ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <?php
                            }
                        }
                    }
                }
                ?>
                
                                <!-- Price Range Radio (Removed) -->
                        <input type="hidden" name="min_price" id="lx_hidden_min_price" value="<?php echo esc_attr($min_price); ?>" />
                        <input type="hidden" name="max_price" id="lx_hidden_max_price" value="<?php echo esc_attr($max_price); ?>" />
                <script>
                document.addEventListener('DOMContentLoaded', function() {
                    var form = document.querySelector('.lx_filter_form');
                    if (form) {
                        var submitForm = function() {
                            var checkedRange = form.querySelector('input[name="price_range"]:checked');
                            var minInput = document.getElementById('lx_hidden_min_price');
                            var maxInput = document.getElementById('lx_hidden_max_price');
                            
                            if (checkedRange && checkedRange.value) {
                                var parts = checkedRange.value.split('-');
                                minInput.value = (parts[0] > 0) ? parts[0] : '';
                                maxInput.value = (parts[1] < 999999999) ? parts[1] : '';
                                minInput.disabled = (minInput.value === '');
                                maxInput.disabled = (maxInput.value === '');
                            } else {
                                minInput.value = '';
                                maxInput.value = '';
                                minInput.disabled = true;
                                maxInput.disabled = true;
                            }
                            
                            // Temporarily disable price_range radios so they don't appear in the URL query string
                            form.querySelectorAll('input[name="price_range"]').forEach(function(r) {
                                r.disabled = true;
                            });
                            
                            form.submit();
                        };

                        // Auto submit on input change
                        form.querySelectorAll('input').forEach(function(input) {
                            input.addEventListener('change', function() {
                                submitForm();
                            });
                        });

                        form.addEventListener('submit', function(e) {
                            e.preventDefault();
                            submitForm();
                        });
                    }
                });
                </script>
                
                <!-- WooCommerce default order sorting preservation if any -->
                <?php if (isset($_GET['orderby'])) : ?>
                    <input type="hidden" name="orderby" value="<?php echo sanitize_text_field($_GET['orderby']); ?>" />
                <?php endif; ?>
            </form>
            
            <?php
            // Output Most Viewed Products Widget
            lx_woo_most_viewed_sidebar_widget();
            ?>
        </div>
    </div>
    <?php
}

/**
 * Hiển thị widget sản phẩm xem nhiều nhất ở sidebar
 */
function lx_woo_most_viewed_sidebar_widget() {
    if (!class_exists('WooCommerce')) {
        return;
    }

    // Only display when layout style is 'sidebar'
    $layout_style = function_exists('lx_get_field') ? lx_get_field('lx_woo_layout_style', 'option') : (function_exists('get_field') ? get_field('lx_woo_layout_style', 'option') : 'default');
    if (empty($layout_style)) $layout_style = 'default';
    if ($layout_style !== 'sidebar') {
        return;
    }

    // Query most viewed products
    $query = new WP_Query([
        'post_type'      => 'product',
        'posts_per_page' => 5,
        'meta_key'       => 'lx_product_views',
        'orderby'        => 'meta_value_num',
        'order'          => 'DESC',
        'post_status'    => 'publish',
    ]);

    if (!$query->have_posts()) {
        // Fallback to popularity (total sales)
        $query = new WP_Query([
            'post_type'      => 'product',
            'posts_per_page' => 5,
            'meta_key'       => 'total_sales',
            'orderby'        => 'meta_value_num',
            'order'          => 'DESC',
            'post_status'    => 'publish',
        ]);
    }

    if (!$query->have_posts()) {
        // Ultimate fallback to newest products
        $query = new WP_Query([
            'post_type'      => 'product',
            'posts_per_page' => 5,
            'orderby'        => 'date',
            'order'          => 'DESC',
            'post_status'    => 'publish',
        ]);
    }

    if ($query->have_posts()) :
        ?>
        <div class="lx_filter_group lx_most_viewed_group">
            <h4><?php esc_html_e('Xem nhiều nhất', 'lx-landing'); ?></h4>
            <div class="lx_most_viewed_products_list">
                <?php while ($query->have_posts()) : $query->the_post(); 
                    global $product;
                    $product = wc_get_product(get_the_ID());
                    if (!$product) continue;
                ?>
                    <div class="lx_most_viewed_item">
                        <a href="<?php the_permalink(); ?>" class="lx_most_viewed_title" title="<?php the_title_attribute(); ?>">
                            <?php the_title(); ?>
                        </a>
                        <div class="lx_most_viewed_price">
                            <?php echo $product->get_price_html(); ?>
                        </div>
                    </div>
                <?php endwhile; wp_reset_postdata(); ?>
            </div>
        </div>
        <?php
    endif;
}

add_action('wp_footer', function() {
    $layout_style = function_exists('lx_get_field') ? lx_get_field('lx_woo_layout_style', 'option') : (function_exists('get_field') ? get_field('lx_woo_layout_style', 'option') : 'default');
    if (empty($layout_style)) $layout_style = 'default';
    
    if ($layout_style === 'default') {
        lx_woo_filter_drawer();
    }
});

/**
 * Thiết lập số cột hiển thị sản phẩm
 */
add_filter('loop_shop_columns', function() {
    $layout_style = function_exists('lx_get_field') ? lx_get_field('lx_woo_layout_style', 'option') : (function_exists('get_field') ? get_field('lx_woo_layout_style', 'option') : 'default');
    if (empty($layout_style)) $layout_style = 'default';
    return ($layout_style === 'sidebar') ? 3 : 4;
}, 999);

/**
 * Thiết lập số sản phẩm hiển thị trên một trang là 12
 * và xử lý bộ lọc giá + tìm kiếm tên sản phẩm trên trang Shop
 * Sử dụng param 'key' thay vì 's' để tránh xung đột với WP search
 */
add_action( 'pre_get_posts', function ( $query ) {
    if ( is_admin() || ! $query->is_main_query() ) {
        return;
    }

    // Trang shop / archive
    if ( is_shop() || is_product_category() || is_product_tag() ) {
        $layout_style = function_exists('lx_get_field') ? lx_get_field('lx_woo_layout_style', 'option') : (function_exists('get_field') ? get_field('lx_woo_layout_style', 'option') : 'default');
        if (empty($layout_style)) $layout_style = 'default';
        $posts_per_page = (empty($layout_style) || $layout_style === 'default') ? 12 : 9;
        $query->set( 'posts_per_page', $posts_per_page );

        // Tìm kiếm sản phẩm theo tên với param custom 'key'
        if ( ! empty( $_GET['key'] ) ) {
            $query->set( 's', sanitize_text_field( $_GET['key'] ) );
        }

        // Xử lý bộ lọc giá custom (min_price, max_price)
        $meta_query = $query->get( 'meta_query' );
        if ( ! is_array( $meta_query ) ) {
            $meta_query = array();
        }

        $min_price = isset( $_GET['min_price'] ) ? floatval( $_GET['min_price'] ) : '';
        $max_price = isset( $_GET['max_price'] ) ? floatval( $_GET['max_price'] ) : '';

        if ( $min_price !== '' && $min_price > 0 ) {
            $meta_query[] = array(
                'key'     => '_price',
                'value'   => $min_price,
                'compare' => '>=',
                'type'    => 'NUMERIC',
            );
        }

        if ( $max_price !== '' && $max_price > 0 ) {
            $meta_query[] = array(
                'key'     => '_price',
                'value'   => $max_price,
                'compare' => '<=',
                'type'    => 'NUMERIC',
            );
        }

        if ( ! empty( $meta_query ) ) {
            $query->set( 'meta_query', $meta_query );
        }

        // Xử lý bộ lọc tags (product_tag) khi truyền dạng array (checkbox)
        if ( ! empty( $_GET['product_tag'] ) ) {
            $tags_filter = (array) $_GET['product_tag'];
            $tags_filter = array_map('sanitize_text_field', $tags_filter);
            
            $tax_query = $query->get( 'tax_query' );
            if ( ! is_array( $tax_query ) ) {
                $tax_query = array();
            }
            
            $tax_query[] = array(
                'taxonomy' => 'product_tag',
                'field'    => 'slug',
                'terms'    => $tags_filter,
                'operator' => 'IN',
            );
            
            $query->set( 'tax_query', $tax_query );
        }

        // Xử lý bộ lọc danh mục (product_cat) khi truyền dạng array (checkbox)
        if ( ! empty( $_GET['filter_cat'] ) ) {
            $cat_filter = (array) $_GET['filter_cat'];
            $cat_filter = array_filter(array_map('sanitize_text_field', $cat_filter));
            
            if ( ! empty( $cat_filter ) ) {
                $tax_query = $query->get( 'tax_query' );
                if ( ! is_array( $tax_query ) ) {
                    $tax_query = array();
                }
                
                $tax_query[] = array(
                    'taxonomy' => 'product_cat',
                    'field'    => 'slug',
                    'terms'    => $cat_filter,
                    'operator' => 'IN',
                );
                
                $query->set( 'tax_query', $tax_query );
            }
        }
    }
}, 999 );

/**
 * Đổi tiêu đề trang Shop.
 */
add_filter('woocommerce_page_title', function($page_title) {
    if (is_shop()) {
        return esc_html__('Cửa hàng', 'lx-landing');
    }
    return $page_title;
});

/**
 * Chuẩn hóa breadcrumb WooCommerce.
 */
add_filter('woocommerce_get_breadcrumb', function($crumbs, $breadcrumb) {
    if (is_woocommerce() && (is_product_category() || is_product_tag() || is_product())) {
            $shop_page_id = wc_get_page_id('shop');
            if ($shop_page_id && $shop_page_id !== -1) {
                $shop_url = get_permalink($shop_page_id);
                $shop_title = get_the_title($shop_page_id) ?: __('Cửa hàng', 'lx-landing');
                
                $has_shop = false;
                foreach ($crumbs as $crumb) {
                    if ($crumb[1] === $shop_url || $crumb[0] === $shop_title) {
                        $has_shop = true;
                        break;
                    }
                }
                
                if (!$has_shop && count($crumbs) >= 1) {
                    $shop_crumb = array($shop_title, $shop_url);
                    array_splice($crumbs, 1, 0, array($shop_crumb));
                }
            }
    }
    return $crumbs;
}, 10, 2);

/**
 * Bọc các nút (Add to cart, Buy now) vào một thẻ div để dễ dàng CSS đè lên ảnh
 */
/**
 * Customize Loop Buy Buttons: Place Add to Cart below price and hide Buy Now button
 */
add_action('init', function() {
    // 1. Remove standard loop buttons globally from their default position
    remove_action('woocommerce_after_shop_loop_item', 'woocommerce_template_loop_add_to_cart', 10);
    remove_action('woocommerce_after_shop_loop_item', 'wc_buy_now_button_loop', 10);

    if (function_exists('get_field')) {
        // If B2B mode is enabled, do not add back the Add to cart button
        $mode = get_field('lx_woo_site_mode', 'option');
        if ($mode === 'b2b') {
            add_action('woocommerce_after_shop_loop_item_title', 'lx_woo_b2b_loop_contact_btn', 23);
            return;
        }
        if ($mode === 'not_declared_bct' || $mode === 'cf7') {
            return;
        }
        
        // Respect the new UI Template setting to toggle Add to Cart button
        $btn_style = function_exists('get_field') ? (get_field('lx_woo_loop_add_to_cart_style', 'option') ?: 'icon_pill') : 'icon_pill';
        if ($btn_style === 'hidden') {
            return;
        }
    }

    // 2. Chỉ hiển thị duy nhất nút "Thêm giỏ hàng" (có icon giỏ hàng)
    add_action('woocommerce_after_shop_loop_item_title', 'lx_woo_loop_btn_wrapper_start', 21);
    add_action('woocommerce_after_shop_loop_item_title', 'woocommerce_template_loop_add_to_cart', 23);
    add_action('woocommerce_after_shop_loop_item_title', 'lx_woo_loop_btn_wrapper_end', 24);

}, 20);

/**
 * Render B2B loop contact button
 */
if (!function_exists('lx_woo_b2b_loop_contact_btn')) {
    function lx_woo_b2b_loop_contact_btn() {
        if (function_exists('get_field')) {
            $show_read_more = get_field('lx_woo_b2b_show_read_more', 'option');
            if ($show_read_more === false || $show_read_more === '0' || $show_read_more === 0) {
                return;
            }
        }
        global $product;
        if (!$product) return;
        
        $link = $product->get_permalink();
        $btn_text = __('Xem thêm', 'lx-landing');
        
        echo '<div class="lx_loop_buttons_wrap" style="width: 100%; display: flex; justify-content: center; margin-top: auto; padding-top: 10px;">';
        echo '<a href="' . esc_url($link) . '" class="lx_b2b_loop_contact_btn" style="width: 100% !important;"><span>' . esc_html($btn_text) . '</span><i class="fa-solid fa-arrow-right"></i></a>';
        echo '</div>';
    }
}

/**
 * Customize Add to Cart button text or icon in Product Loop
 */
add_filter('woocommerce_loop_add_to_cart_link', function($link, $product, $args) {
    if (empty($product->get_price()) || $product->get_price() == 0) {
        return '';
    }

    $product_id = (int) $product->get_id();
    $in_cart_qty = function_exists('lx_woo_get_product_cart_qty') ? lx_woo_get_product_cart_qty($product_id) : 0;
    $is_in_cart = $in_cart_qty > 0;

    $class = esc_attr(isset($args['class']) ? $args['class'] : 'button');
    $class .= ' lx-loop-atc-btn';
    if ($is_in_cart) {
        $class .= ' is-in-cart';
    }

    $add_to_cart_url = $product->add_to_cart_url();
    $attributes = isset($args['attributes']) ? wc_implode_html_attributes($args['attributes']) : '';
    $icon_class = $is_in_cart ? 'fa-solid fa-check' : 'fa-solid fa-cart-shopping';
    $btn_text   = $is_in_cart ? __('Đã thêm', 'lx-landing') : __('Thêm vào giỏ', 'lx-landing');

    return sprintf(
        '<a href="%s" data-quantity="%s" data-product_id="%d" class="%s" %s><i class="%s" aria-hidden="true"></i> <span>%s</span></a>',
        esc_url($add_to_cart_url),
        esc_attr(isset($args['quantity']) ? $args['quantity'] : 1),
        $product_id,
        $class,
        $attributes,
        esc_attr($icon_class),
        esc_html($btn_text)
    );
}, 10, 3);

/**
 * Add Quick Buy button below the Add to Cart button in shop loop
 */
function lx_add_quick_buy_loop_button() {
    global $product;
    if (!$product) return;
    if (empty($product->get_price()) || $product->get_price() == 0) return;
    
    $btn_style = function_exists('get_field') ? (get_field('lx_woo_loop_add_to_cart_style', 'option') ?: 'icon_pill') : 'icon_pill';
    if ($btn_style === 'hidden') return;
    
    $qb_text = __('Mua ngay', 'lx-landing');
        
        // $btn_style already defined above, but if needed again:
        $btn_style = function_exists('get_field') ? (get_field('lx_woo_loop_add_to_cart_style', 'option') ?: 'icon_pill') : 'icon_pill';
        if ($btn_style === 'icon_pill') {
            $qb_class = 'button lx-quick-buy-btn-loop lx_quick_buy_btn_loop_pill';
        } elseif ($btn_style === 'two_buttons') {
            $qb_class = 'button lx-quick-buy-btn-loop lx_quick_buy_btn_two_btns';
        } else {
            $qb_class = 'button lx-quick-buy-btn-loop';
        }
        
        if ($product->is_type('simple')) {
            $in_cart = false;
            if ($product->is_sold_individually() && !empty(WC()->cart)) {
                foreach (WC()->cart->get_cart() as $cart_item) {
                    if ($cart_item['product_id'] == $product->get_id()) {
                        $in_cart = true;
                        break;
                    }
                }
            }
            
            if ($in_cart) {
                $qb_url = wc_get_checkout_url();
            } else {
                $qb_args = ['add-to-cart' => $product->get_id(), 'lx_quick_buy' => '1'];
                $qb_url = add_query_arg($qb_args, wc_get_checkout_url());
            }
        } else {
            $qb_url = $product->get_permalink();
        }
        
        if ($btn_style === 'two_buttons' || $btn_style === 'button') {
            // Class covers the styling in CSS
            $inline_style = '';
        } else {
            $inline_style = 'margin-top: auto; display: flex !important; align-items: center !important; justify-content: center !important; border-radius: 99px; background-color: var(--primary, #0d6efd); color: #fff; border: none; text-align: center !important; padding: 0 16px !important; width: 100%;';
        }
        
        if (!empty($inline_style)) {
            echo sprintf(
                '<a href="%s" class="%s" style="%s">%s</a>',
                esc_url($qb_url),
                esc_attr($qb_class),
                $inline_style,
                esc_html($qb_text)
            );
        } else {
            echo sprintf(
                '<a href="%s" class="%s">%s</a>',
                esc_url($qb_url),
                esc_attr($qb_class),
                esc_html($qb_text)
            );
        }
}

/**
 * Wrapper for icon_pill and two_buttons layout to guarantee perfect horizontal alignment
 */
function lx_woo_loop_btn_wrapper_start() {
    global $product;
    if ($product && (empty($product->get_price()) || $product->get_price() == 0)) {
        return;
    }
    if (function_exists('get_field')) {
        $btn_style = function_exists('get_field') ? (get_field('lx_woo_loop_add_to_cart_style', 'option') ?: 'icon_pill') : 'icon_pill';
        if ($btn_style === 'hidden') return;
        
        if ($btn_style === 'button') {
            echo '<div class="lx_vertical_buttons_wrapper">';
        } elseif ($btn_style === 'two_buttons') {
            echo '<div class="lx_two_buttons_wrapper">';
        } else {
            // Mặc định (icon_pill)
            echo '<div class="lx_default_buttons_wrapper">';
        }
    }
}

function lx_woo_loop_btn_wrapper_end() {
    global $product;
    if ($product && (empty($product->get_price()) || $product->get_price() == 0)) {
        return;
    }
    if (function_exists('get_field')) {
        $btn_style = function_exists('get_field') ? (get_field('lx_woo_loop_add_to_cart_style', 'option') ?: 'icon_pill') : 'icon_pill';
        if ($btn_style !== 'hidden') {
            echo '</div>';
        }
    }
}

/**
 * Bọc tiêu đề và giá sản phẩm vào một thẻ div content
 */
add_action('woocommerce_shop_loop_item_title', function() {
    echo '<div class="lx_product_content">';
}, 5);



add_action('woocommerce_after_shop_loop_item_title', function() {
    echo '</div>';
}, 30);

/**
 * Bọc thanh công cụ (Result count & Ordering) vào một div để dễ CSS
 */
function lx_open_shop_toolbar() {
    echo '<div class="lx_shop_toolbar">';
}
add_action('woocommerce_before_shop_loop', 'lx_open_shop_toolbar', 15);

function lx_close_shop_toolbar() {
    echo '</div>';
}
add_action('woocommerce_before_shop_loop', 'lx_close_shop_toolbar', 35);

/**
 * Remove Result Count & Custom Sorting Options
 */
add_action('init', function() {
    remove_action('woocommerce_before_shop_loop', 'woocommerce_result_count', 20);
    remove_action('woocommerce_before_shop_loop', 'woocommerce_catalog_ordering', 30);
}, 99);
add_action('woocommerce_before_shop_loop', 'lx_custom_catalog_ordering', 30);

add_filter( 'woocommerce_default_catalog_orderby', function() {
    return 'date';
});

function lx_custom_catalog_ordering() {
    $site_mode = function_exists('lx_get_field') ? lx_get_field('lx_woo_site_mode', 'option') : (function_exists('get_field') ? get_field('lx_woo_site_mode', 'option') : '');
    if ($site_mode === 'b2b') {
        return;
    }

    $orderby = isset( $_GET['orderby'] ) ? wc_clean( wp_unslash( $_GET['orderby'] ) ) : apply_filters( 'woocommerce_default_catalog_orderby', get_option( 'woocommerce_default_catalog_orderby', 'date' ) );

    $options = array(
        'date'       => 'Mới nhất',
        'popularity' => 'Bán chạy',
        'price'      => 'Giá thấp',
        'price-desc' => 'Giá cao',
    );
    
    if (!is_shop() || is_product_category() || is_product_tag() || is_search()) {
        unset($options['date']);
        unset($options['popularity']);
    }

    // Nếu tùy chọn mặc định không nằm trong 3 nút này, ép nó về 'date' để luôn có 1 nút được active
    if ( ! array_key_exists( $orderby, $options ) ) {
        $orderby = 'date';
    }

    ?>
    <div class="lx_custom_sort">
        <div class="lx_sort_buttons">
            <?php foreach ( $options as $id => $name ) : 
                $is_active = ( $orderby === $id );
                $url = add_query_arg( 'orderby', $id );
            ?>
                <a href="<?php echo esc_url( $url ); ?>" class="lx_sort_btn <?php echo $is_active ? 'active' : ''; ?>">
                    <?php echo esc_html( $name ); ?>
                    <?php if ( $is_active ) : ?>
                        <i class="fa-solid fa-check"></i>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
}

/**
 * Đổi thẻ tiêu đề sản phẩm từ h2 sang h3 để tối ưu SEO
 */
add_action('init', function() {
    remove_action( 'woocommerce_shop_loop_item_title', 'woocommerce_template_loop_product_title', 10 );
}, 99);
function lx_change_product_title_tag() {
    echo '<h3 class="woocommerce-loop-product__title">' . esc_html(get_the_title()) . '</h3>';
}
add_action( 'woocommerce_shop_loop_item_title', 'lx_change_product_title_tag', 10 );

// Không cần template_include nữa vì đã dùng param 'key' thay cho 's'
// Trang shop luôn giữ nguyên template archive-product


/**
 * Move WooCommerce archive description from top to bottom and wrap in a toggleable container (Xem thêm/Rút gọn)
 */
// 1. Remove the default top description
add_action('init', function() {
    remove_action('woocommerce_archive_description', 'woocommerce_taxonomy_archive_description', 10);
    remove_action('woocommerce_archive_description', 'woocommerce_product_archive_description', 10);
}, 99);

// 2. Render SEO description function (called directly in lx_close_shop_sidebar)

function lx_get_archive_seo_description() {
    $description = '';
    
    if (is_product_category() || is_product_tag() || is_tax()) {
        $description = term_description();
    } elseif (is_shop()) {
        $shop_page_id = wc_get_page_id('shop');
        if ($shop_page_id > 0) {
            $description = get_post_field('post_content', $shop_page_id);
            $description = apply_filters('the_content', $description);
        }
    }
    
    return trim($description);
}

function lx_display_archive_seo_description() {
    if (!(is_shop() || is_product_category() || is_product_tag() || is_tax('product_brand'))) {
        return;
    }
    
    $description = lx_get_archive_seo_description();
    if (empty($description)) {
        return;
    }
    
    ?>
    <div class="lx_seo_description_section">
        <h2 class="lx_seo_title"><?php esc_html_e('Chi tiết', 'lx-landing'); ?></h2>
        <div class="lx_seo_description_content lx_text_editor" id="lx_seo_content">
            <?php echo $description; ?>
            <div class="lx_seo_description_overlay" id="lx_seo_overlay"></div>
        </div>
        <button type="button" class="lx_seo_description_toggle_btn" id="lx_seo_toggle_btn"><?php _e('Xem thêm', 'lx-landing'); ?></button>
    </div>
    
    <script>
        jQuery(document).ready(function($) {
            var $content = $('#lx_seo_content');
            var $btn = $('#lx_seo_toggle_btn');
            var $overlay = $('#lx_seo_overlay');
            
            // Check if the scrollHeight is greater than visible height
            if ($content[0].scrollHeight > 185) {
                $btn.show();
            } else {
                $overlay.hide();
            }
            
            $btn.on('click', function() {
                if ($content.hasClass('expanded')) {
                    $content.removeClass('expanded');
                    $btn.text('<?php _e('Xem thêm', 'lx-landing'); ?>');
                    // Scroll smoothly to section top if user collapse it
                    $('html, body').animate({
                        scrollTop: $('.lx_seo_description_section').offset().top - 100
                    }, 300);
                } else {
                    $content.addClass('expanded');
                    $btn.text('<?php _e('Rút gọn', 'lx-landing'); ?>');
                }
            });
        });
    </script>
    <?php
}

/**
 * Support V2 layout for product items
 */
// 1. Add class lx_woo_loop_v2 to product items in loop when selected
add_filter('woocommerce_post_class', function($classes, $product) {
    $loop_layout = function_exists('get_field') ? get_field('lx_woo_loop_layout_style', 'option') : 'v2';
    if (empty($loop_layout) || $loop_layout === 'default') {
        $loop_layout = 'v2';
    }
    if ($loop_layout === 'v2') {
        $classes[] = 'lx_woo_loop_v2';
    }
    return $classes;
}, 20, 2);

// 2. Output rating average and rating count text on V2 loop layout
add_action('init', function() {
    $loop_layout = function_exists('get_field') ? get_field('lx_woo_loop_layout_style', 'option') : 'v2';
    if (empty($loop_layout) || $loop_layout === 'default') {
        $loop_layout = 'v2';
    }
    if ($loop_layout === 'v2') {
        remove_action('woocommerce_after_shop_loop_item_title', 'woocommerce_template_loop_rating', 5);
    }
}, 99);

add_action('woocommerce_after_shop_loop_item_title', 'lx_woo_loop_rating_count_text', 12);
function lx_woo_loop_rating_count_text() {
    global $product;
    if (!$product) {
        return;
    }
    
    $reviews_enabled = function_exists('lx_woo_is_reviews_enabled') ? lx_woo_is_reviews_enabled() : (get_option('woocommerce_enable_reviews', 'no') === 'yes');
    $rating_count    = $product->get_rating_count();
    $total_sales     = (int) get_post_meta( $product->get_id(), 'total_sales', true );
    
    if ($rating_count <= 0 && $total_sales <= 0) {
        return;
    }
    
    // Wrap rating and sales together so they form a single left column
    echo '<div class="lx_loop_meta_wrap">';
    
    if ($rating_count > 0) {
        $average      = $product->get_average_rating();
        $display_avg  = $average ?: 5.0;
        $width_percent = ($display_avg / 5) * 100;
        
        echo '<div class="star-rating" role="img" aria-label="' . esc_attr($display_avg) . '"><span style="width:' . esc_attr($width_percent) . '%"><strong class="rating">' . esc_html($display_avg) . '</strong></span></div>';
    }
    
    echo '<div class="lx_loop_texts_row" style="display: flex; flex-direction: row; flex-wrap: wrap; align-items: center; gap: 6px;">';
    
    if ($reviews_enabled && $rating_count > 0) {
        echo '<div class="lx_loop_rating_count_text">';
        echo number_format($display_avg, 1) . ' / ' . $rating_count . ' ' . _n('đánh giá', 'đánh giá', $rating_count, 'lx-landing');
        echo '</div>';
    }
    
    if ($reviews_enabled && $rating_count > 0 && $total_sales > 0) {
        echo '<span style="color: #ccc; font-size: 12px; margin-top: -2px;">|</span>';
    }
    
    if ($total_sales > 0) {
        echo '<div class="lx_loop_sales_count_text" style="margin-top: 0;">';
        echo 'Đã bán ' . esc_html($total_sales);
        echo '</div>';
    }
    
    echo '</div>'; // End lx_loop_texts_row
    
    echo '</div>'; // End meta wrap
}

/**
 * Helper function: Check if a product is currently in active Flash Sale (natively on sale with stock tracking)
 */
function lx_is_product_in_flashsale($product_id) {
    $product = wc_get_product($product_id);
    if (!$product) {
        return false;
    }
    
    // Must be natively on sale
    if (!$product->is_on_sale()) {
        return false;
    }
    
    // Must manage stock
    if (!$product->managing_stock()) {
        return false;
    }
    
    $stock = $product->get_stock_quantity();
    if ($stock <= 0) {
        return false;
    }
    
    return true;
}

/**
 * Output Flash Sale progress bar in the product loop
 */
add_action('woocommerce_after_shop_loop_item_title', 'lx_woo_loop_flashsale_progressbar', 12);
function lx_woo_loop_flashsale_progressbar() {
    global $product;
    if (!$product) return;
    
    if (!function_exists('lx_get_active_flash_sale')) return;
    $fs_data = lx_get_active_flash_sale();
    if (!$fs_data) return;
    
    $check_id = $product->is_type('variation') ? $product->get_parent_id() : $product->get_id();
    if (!isset($fs_data[$check_id])) return;
    
    $fs_info = $fs_data[$check_id];
    
    $total_qty = intval($fs_info['total_qty']);
    $sold_qty = intval(get_post_meta($check_id, $fs_info['meta_key'], true));
    
    $user_exhausted = false;
    if (is_user_logged_in()) {
        $past_purchases = intval(get_user_meta(get_current_user_id(), '_lx_fs_purchased_' . $check_id . '_' . $fs_info['meta_key'], true));
        if ($past_purchases >= intval($fs_info['limit_per_user'])) {
            $user_exhausted = true;
        }
    }
    
    if ($user_exhausted) {
        $percent = 100;
        $text = esc_html__( 'Đã đạt giới hạn mua', 'lx-landing' );
    } else {
        $percent = 85; // User requested fixed 85% fill
        $text = esc_html__( 'Ưu đãi giá sốc', 'lx-landing' );
    }
    
    echo '<div class="lx_flashsale_bar_wrapper">';
    echo '<div class="lx_flashsale_progress_container">';
    echo '<div class="lx_flashsale_progress_fill" style="width: ' . esc_attr($percent) . '%;"></div>';
    echo '<span class="lx_flashsale_progress_text">';
    echo '<i class="fa-solid fa-bolt-lightning lx_flashsale_icon"></i>';
    echo '<span>' . $text . '</span>';
    echo '</span>';
    echo '</div>';
    echo '</div>';
}

/**
 * Reset flash sale initial total when product is updated and sale ends
 */
add_action('woocommerce_update_product', 'lx_reset_flash_sale_total_initial', 10, 1);
function lx_reset_flash_sale_total_initial($product_id) {
    $product = wc_get_product($product_id);
    if ($product && !$product->is_on_sale()) {
        delete_post_meta($product_id, 'lx_flashsale_total_initial');
    }
}




/**
 * Hiển thị 12 sản phẩm trên mỗi trang
 */
add_filter('loop_shop_per_page', function($cols) {
    return 12;
}, 9999);

add_action('woocommerce_product_query', function($q) {
    if ($q->is_main_query()) {
        $q->set('posts_per_page', 12);
    }
}, 9999);

/**
 * Thay đổi icon nút phân trang (Next/Prev)
 */
add_filter('woocommerce_pagination_args', function($args) {
    $args['prev_text'] = '<i class="fa-solid fa-arrow-left-long"></i>';
    $args['next_text'] = '<i class="fa-solid fa-arrow-right-long"></i>';
    return $args;
});
/**
 * Override default product loop thumbnail to support Custom Main Image & Hover Image via ACF
 */
add_action('init', function() {
    remove_action('woocommerce_before_shop_loop_item_title', 'woocommerce_template_loop_product_thumbnail', 10);
    
    // Override default product loop link to add aria-label for accessibility (Google PageSpeed)
    remove_action('woocommerce_before_shop_loop_item', 'woocommerce_template_loop_product_link_open', 10);
    remove_action('woocommerce_after_shop_loop_item', 'woocommerce_template_loop_product_link_close', 5);
}, 99);
add_action('woocommerce_before_shop_loop_item_title', 'lx_custom_loop_product_thumbnail', 10);

// Bọc link riêng cho ảnh (mở trước ảnh, đóng sau ảnh)
add_action('woocommerce_before_shop_loop_item', 'lx_template_loop_product_link_open', 10);
add_action('woocommerce_before_shop_loop_item_title', 'lx_template_loop_product_link_close', 20);

// Bọc link riêng cho tiêu đề và giá (mở trước tiêu đề, đóng sau giá và trước nút bấm)
add_action('woocommerce_shop_loop_item_title', 'lx_template_loop_product_link_open', 6);
add_action('woocommerce_after_shop_loop_item_title', 'lx_template_loop_product_link_close', 10);

function lx_template_loop_product_link_open() {
    global $product;
    if (!$product) return;
    $link = apply_filters( 'woocommerce_loop_product_link', $product->get_permalink(), $product );
    
    $target = '';
    if (function_exists('get_field')) {
        $enable_redirect = get_field('lx_redirect_toggle', $product->get_id());
        if ($enable_redirect) {
            $target = ' target="_blank"';
        }
    }
    
    echo '<a href="' . esc_url( $link ) . '" class="woocommerce-LoopProduct-link woocommerce-loop-product__link" aria-label="' . esc_attr($product->get_name()) . '"' . $target . '>';
}

function lx_template_loop_product_link_close() {
    echo '</a>';
}

function lx_custom_loop_product_thumbnail() {
    global $product;
    if (!$product) return;

    $enable_hover_val = get_post_meta($product->get_id(), 'lx_enable_hover_image', true);
    $enable_hover = ($enable_hover_val === '') ? false : (bool) $enable_hover_val;

    $main_id = false;
    $hover_id = false;

    if ($enable_hover) {
        $main_id = function_exists('get_field') ? get_field('lx_custom_main_image', $product->get_id()) : false;
        $hover_id = function_exists('get_field') ? get_field('lx_custom_hover_image', $product->get_id()) : false;

        if (!$main_id) {
            $main_id = $product->get_image_id();
        }
        
        if (!$hover_id) {
            $gallery_ids = $product->get_gallery_image_ids();
            if (!empty($gallery_ids)) {
                $hover_id = $gallery_ids[0];
            }
        }
    } else {
        $main_id = $product->get_image_id();
    }

    $main_img = $main_id ? wp_get_attachment_image($main_id, 'woocommerce_thumbnail', false, ['class' => 'lx_main_img attachment-woocommerce_thumbnail size-woocommerce_thumbnail']) : wc_placeholder_img('woocommerce_thumbnail');
    
    $hover_img = '';
    if ($enable_hover && $hover_id) {
        $hover_img = wp_get_attachment_image($hover_id, 'woocommerce_thumbnail', false, ['class' => 'lx_hover_img attachment-woocommerce_thumbnail size-woocommerce_thumbnail']);
    }

    echo '<div class="lx_product_thumbnail_wrapper' . ($hover_img ? ' has-hover' : '') . '">';
    echo $main_img;
    if ($hover_img) {
        echo $hover_img;
    }
    $show = function_exists('lx_get_field') ? lx_get_field('lx_woo_show_free_consultation', 'option') : (function_exists('get_field') ? get_field('lx_woo_show_free_consultation', 'option') : false);
    if ($show) {
        echo '<span class="lx_loop_badge_free_consultation">' . esc_html__('Tư Vấn Miễn Phí', 'lx-landing') . '</span>';
    }
    echo '</div>';
}



/**
 * Validate Custom Registration Fields
 */

/**
 * Validate Custom Registration Fields
 */
add_action('woocommerce_register_post', 'lx_custom_registration_validation', 10, 3);
function lx_custom_registration_validation($username, $email, $validation_errors) {
    // 1. Validate Name
    if (isset($_POST['billing_first_name']) && empty($_POST['billing_first_name'])) {
        $validation_errors->add('billing_first_name_error', __('Vui lòng nhập Họ Tên.', 'lx-landing'));
    }
    
    // 2. Validate Phone
    if (isset($_POST['billing_phone'])) {
        $phone = sanitize_text_field($_POST['billing_phone']);
        if (empty($phone)) {
            $validation_errors->add('billing_phone_error', __('Vui lòng nhập Số điện thoại.', 'lx-landing'));
        } elseif (!preg_match('/^(0|\+84)(3|5|7|8|9)[0-9]{8}$/', $phone)) {
            $validation_errors->add('billing_phone_invalid', __('Số điện thoại không đúng định dạng.', 'lx-landing'));
        }
    }
    
    // 3. Validate Email
    if (isset($_POST['email'])) {
        $em = sanitize_email($_POST['email']);
        if (empty($em)) {
            $validation_errors->add('email_error', __('Vui lòng nhập Địa chỉ Email.', 'lx-landing'));
        } elseif (!is_email($em)) {
            $validation_errors->add('email_invalid', __('Địa chỉ Email không đúng định dạng.', 'lx-landing'));
        }
    }
    
    // 4. Validate Password
    if (isset($_POST['password']) && isset($_POST['password_confirm'])) {
        $pass = $_POST['password'];
        if (empty($pass)) {
            $validation_errors->add('password_error', __('Vui lòng nhập Mật khẩu.', 'lx-landing'));
        } elseif (strlen($pass) < 6) {
            $validation_errors->add('password_length', __('Mật khẩu phải có ít nhất 6 ký tự.', 'lx-landing'));
        } elseif ($_POST['password'] !== $_POST['password_confirm']) {
            $validation_errors->add('password_mismatch', __('Mật khẩu xác nhận không khớp.', 'lx-landing'));
        }
    }
}

/**
 * Save Custom Registration Fields
 */
add_action('woocommerce_created_customer', 'lx_custom_registration_save', 10, 1);
function lx_custom_registration_save($customer_id) {
    if (isset($_POST['billing_first_name'])) {
        $full_name = sanitize_text_field($_POST['billing_first_name']);
        $name_parts = explode(' ', $full_name);
        $last_name = array_pop($name_parts);
        $first_name = implode(' ', $name_parts);
        if (empty($first_name)) {
            $first_name = $last_name;
            $last_name = '';
        }
        update_user_meta($customer_id, 'first_name', $first_name);
        update_user_meta($customer_id, 'last_name', $last_name);
        update_user_meta($customer_id, 'billing_first_name', $first_name);
        update_user_meta($customer_id, 'billing_last_name', $last_name);
    }
    if (isset($_POST['billing_phone'])) {
        update_user_meta($customer_id, 'billing_phone', sanitize_text_field($_POST['billing_phone']));
    }
}

/**
 * Inject dynamic CSS for Shop Grid Columns
 */
add_action('wp_head', 'lx_woo_inject_grid_columns_css', 99);
function lx_woo_inject_grid_columns_css() {
    echo "<style>
        :root {
            --lx-woo-cols-tablet: 3;
            --lx-woo-cols-mobile: 2;
        }
    </style>";
}

/**
 * Force course products to be sold individually (max quantity 1)
 */
add_filter('woocommerce_is_sold_individually', 'lx_force_course_sold_individually', 10, 2);
function lx_force_course_sold_individually($sold_individually, $product) {
    if ($product && $product->get_sku() === 'lx_dummy_course_product') {
        return true;
    }
    return $sold_individually;
}

/**
 * Remove 'View Cart' button from the add to cart message globally
 */
add_filter('wc_add_to_cart_message_html', 'lx_remove_view_cart_button', 10, 2);
function lx_remove_view_cart_button($message, $products) {
    return preg_replace('/<a[^>]*class="[^"]*wc-forward[^"]*"[^>]*>.*?<\/a>/i', '', $message);
}

/**
 * Redirect back to the current page instead of the single product page
 * when WooCommerce AJAX add to cart fails (e.g. product sold individually).
 */
add_filter('woocommerce_cart_redirect_after_error', 'lx_cart_redirect_after_error_to_referer', 10, 2);
function lx_cart_redirect_after_error_to_referer($url, $product_id) {
    if (wp_get_referer()) {
        return wp_get_referer();
    }
    return $url;
}

/**
 * Force WooCommerce to use 'large' image size for product archives/loops for maximum sharpness
 */
add_filter('single_product_archive_thumbnail_size', function($size) {
    return 'large';
});

/**
 * Add image size recommendation to product edit screen
 */
add_action('admin_head', function() {
    $screen = get_current_screen();
    if ($screen && in_array($screen->id, ['product', 'post'])) {
        echo '<style>
            #postimagediv .inside::after,
            #woocommerce-product-images .inside::after {
                content: "Kích thước từ 1000 x 1000 (px) trở lên. Ảnh tỉ lệ 1 : 1.";
                display: block;
                color: #d63638;
                font-weight: 700;
                font-size: 14px;
                margin-top: 15px;
                padding: 10px;
                background: #fcf0f1;
                border: 1px dashed #d63638;
                border-radius: 4px;
                text-align: center;
            }
        </style>';
    }
});
