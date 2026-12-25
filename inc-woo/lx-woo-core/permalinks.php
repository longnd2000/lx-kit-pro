<?php
/**
 * LX WooCommerce Custom Permalinks Handler
 * 
 * Removes the default "/product/" and "/product-category/" bases from WooCommerce URLs
 * dynamically without creating heavy rewrite rules. Provides priority routing for
 * standard pages/posts and handles automatic 301 redirects from old URLs for SEO.
 * Controlled by the option toggle in LX Woo Settings.
 * 
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Check if the clean permalinks setting is enabled in ACF options.
 */
function child_theme_permalinks_is_enabled() {
    $enable = get_option('options_lx_woo_enable_clean_permalinks');
    return ($enable === null || $enable === '') ? false : (bool)$enable;
}

// Only register the filters and redirects if the option is enabled
if (child_theme_permalinks_is_enabled()) {
    
    // ---------------------------------------------------------
    // 1. FILTER URL GENERATION (LINK REWRITING)
    // ---------------------------------------------------------

    /**
     * Remove the product base (e.g. /product/) from the generated single product URL.
     */
    add_filter('post_type_link', 'child_theme_remove_product_slug', 99, 2);
    
    /**
     * Remove the category base (e.g. /product-category/) from the generated product category URL.
     */
    add_filter('term_link', 'child_theme_remove_product_cat_slug', 99, 3);


    // ---------------------------------------------------------
    // 2. DYNAMIC REQUEST RESOLUTION (PARSING REQUEST)
    // ---------------------------------------------------------

    /**
     * Intercept root-level requests and route them to WooCommerce products or categories
     * if they match. Gives priority to standard pages/posts and standard categories.
     */
    add_filter('request', 'child_theme_resolve_woo_permalinks', 9999);


    // ---------------------------------------------------------
    // 3. SEO 301 REDIRECTS FOR OLD URL STRUCTURE
    // ---------------------------------------------------------

    /**
     * Perform automatic 301 redirect if user hits a URL with the old base prefixes.
     */
    add_action('template_redirect', 'child_theme_redirect_old_woo_permalinks');
}

/**
 * Remove the product base (e.g. /product/) from the generated single product URL.
 */
function child_theme_remove_product_slug($post_link, $post) {
    if ('product' === $post->post_type && 'publish' === $post->post_status) {
        $permalinks = get_option('woocommerce_permalinks');
        $product_base = isset($permalinks['product_base']) && !empty($permalinks['product_base']) 
            ? trim($permalinks['product_base'], '/') 
            : 'product';
        
        $home_url = home_url('/');
        $post_link = str_replace($home_url . $product_base . '/', $home_url, $post_link);
    }
    return $post_link;
}

/**
 * Remove the category base (e.g. /product-category/) from the generated product category URL.
 */
function child_theme_remove_product_cat_slug($termlink, $term, $taxonomy) {
    if ('product_cat' === $taxonomy) {
        $permalinks = get_option('woocommerce_permalinks');
        $category_base = isset($permalinks['category_base']) && !empty($permalinks['category_base']) 
            ? trim($permalinks['category_base'], '/') 
            : 'product-category';
        
        $home_url = home_url('/');
        $termlink = str_replace($home_url . $category_base . '/', $home_url, $termlink);
    }
    return $termlink;
}

/**
 * Intercept root-level requests and route them to WooCommerce products or categories.
 */
function child_theme_resolve_woo_permalinks($query_vars) {
    if (is_admin()) {
        return $query_vars;
    }

    $slug = '';
    if (isset($query_vars['pagename']) && !empty($query_vars['pagename'])) {
        $slug = $query_vars['pagename'];
    } elseif (isset($query_vars['name']) && !empty($query_vars['name'])) {
        $slug = $query_vars['name'];
    } elseif (isset($query_vars['attachment']) && !empty($query_vars['attachment'])) {
        $slug = $query_vars['attachment'];
    }

    if (!empty($slug)) {
        $slug = trim($slug, '/');
        $slug_segments = explode('/', $slug);
        $last_segment = end($slug_segments);

        global $wpdb;

        // A. Priority 1: Check if a standard WordPress Post or Page exists with this slug
        $has_post_or_page = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM $wpdb->posts WHERE post_name = %s AND post_type IN ('post', 'page') AND post_status = 'publish' LIMIT 1",
            $last_segment
        ));
        if ($has_post_or_page) {
            return $query_vars; // Do not hijack, let WordPress resolve to standard page/post
        }

        // B. Priority 2: Check if a standard blog Category exists with this slug
        $has_post_category = get_term_by('slug', $last_segment, 'category');
        if ($has_post_category && !is_wp_error($has_post_category)) {
            return $query_vars; // Do not hijack, let WordPress resolve to blog category
        }

        // C. Priority 3: Check if it matches a WooCommerce Product Category
        $term = get_term_by('slug', $last_segment, 'product_cat');
        if ($term && !is_wp_error($term)) {
            $query_vars = array(
                'product_cat' => $term->slug,
                'taxonomy'    => 'product_cat',
                'term'        => $term->slug
            );
            return $query_vars;
        }

        // D. Priority 4: Check if it matches a WooCommerce Product
        $post_id = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM $wpdb->posts WHERE post_name = %s AND post_type = 'product' AND post_status = 'publish' LIMIT 1",
            $last_segment
        ));
        if ($post_id) {
            $query_vars = array(
                'product'   => $last_segment,
                'post_type' => 'product',
                'name'      => $last_segment
            );
            return $query_vars;
        }
    }

    return $query_vars;
}

/**
 * Perform automatic 301 redirect if user hits a URL with the old base prefixes.
 */
function child_theme_redirect_old_woo_permalinks() {
    if (is_admin()) {
        return;
    }

    // Get the current path without query parameters
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $query = parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY);

    // Get site subfolder prefix (if WP is installed in a subdirectory)
    $site_path = parse_url(home_url(), PHP_URL_PATH);
    $site_path = $site_path ? rtrim($site_path, '/') : '';

    // Remove site subfolder prefix if present in request path
    $relative_path = $path;
    if (!empty($site_path) && strpos($path, $site_path) === 0) {
        $relative_path = substr($path, strlen($site_path));
    }

    // Retrieve WooCommerce permalinks settings
    $permalinks = get_option('woocommerce_permalinks');
    $product_base = isset($permalinks['product_base']) && !empty($permalinks['product_base']) 
        ? trim($permalinks['product_base'], '/') 
        : 'product';
    $category_base = isset($permalinks['category_base']) && !empty($permalinks['category_base']) 
        ? trim($permalinks['category_base'], '/') 
        : 'product-category';

    $redirect = false;
    $new_relative_path = '';

    // Check for old product URL base
    if (preg_match('/^\/' . preg_quote($product_base, '/') . '\/(.+)$/', $relative_path, $matches)) {
        $new_relative_path = '/' . $matches[1];
        $redirect = true;
    }
    // Check for old product category URL base
    elseif (preg_match('/^\/' . preg_quote($category_base, '/') . '\/(.+)$/', $relative_path, $matches)) {
        $new_relative_path = '/' . $matches[1];
        $redirect = true;
    }

    if ($redirect && !empty($new_relative_path)) {
        $new_url = home_url($new_relative_path);
        if (!empty($query)) {
            $new_url .= '?' . $query;
        }
        
        wp_redirect($new_url, 301);
        exit();
    }
}
