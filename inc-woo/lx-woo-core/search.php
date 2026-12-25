<?php
/**
 * AJAX Live Search & Query Customizations
 *
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Live search products via AJAX
 */
add_action('wp_ajax_lx_ajax_search_products', 'lx_ajax_search_products');
add_action('wp_ajax_nopriv_lx_ajax_search_products', 'lx_ajax_search_products');

function lx_ajax_search_products() {
    global $wpdb;
    $search_query = isset($_POST['query']) ? sanitize_text_field(stripslashes($_POST['query'])) : '';
    
    if (empty($search_query)) {
        wp_send_json_error(array('message' => 'Empty query'));
    }
    
    // Split the query into words (max 5 to prevent performance issues)
    $words = array_filter(explode(' ', $search_query), function($w) { 
        return mb_strlen(trim($w)) > 0; 
    });
    if (empty($words)) {
        $words = array($search_query);
    }
    $words = array_slice($words, 0, 5);

    $where_parts = array();
    $relevance_parts = array();
    $args = array();

    // Helper function to create case variations for exact binary matching
    $get_binary_likes = function($col, $term) use (&$args, $wpdb) {
        $term_lower = mb_strtolower($term, 'UTF-8');
        $term_cap   = mb_convert_case($term, MB_CASE_TITLE, 'UTF-8');
        $term_upper = mb_strtoupper($term, 'UTF-8');
        
        $likes = array();
        foreach (array($term_lower, $term_cap, $term_upper) as $variation) {
            $likes[] = "($col LIKE BINARY %s)";
            array_push($args, '%' . $wpdb->esc_like($variation) . '%');
        }
        return "(" . implode(' OR ', $likes) . ")";
    };

    // 1. Build the RELEVANCE score logic
    foreach ($words as $word) {
        $title_match = $get_binary_likes('p.post_title', $word);
        $excerpt_match = $get_binary_likes('p.post_excerpt', $word);
        $content_match = $get_binary_likes('p.post_content', $word);
        
        $relevance_parts[] = "($title_match * 20 + $excerpt_match * 5 + $content_match * 2)";
    }
    
    $exact_title_match = $get_binary_likes('p.post_title', $search_query);
    $exact_excerpt_match = $get_binary_likes('p.post_excerpt', $search_query);
    $exact_content_match = $get_binary_likes('p.post_content', $search_query);
    
    $relevance_sql = implode(' + ', $relevance_parts) . " + ($exact_title_match * 200) + ($exact_excerpt_match * 50) + ($exact_content_match * 10)";
    
    // 2. Build the WHERE clause (match ANY of the words)
    // But we use the binary variations to ensure accent accuracy!
    foreach ($words as $word) {
        $title_match = $get_binary_likes('p.post_title', $word);
        $excerpt_match = $get_binary_likes('p.post_excerpt', $word);
        $content_match = $get_binary_likes('p.post_content', $word);
        
        $where_parts[] = "($title_match OR $excerpt_match OR $content_match)";
    }
    $where_sql = implode(' OR ', $where_parts);

    // 3. Determine the minimum relevance threshold based on word count
    $word_count = count($words);
    if ($word_count === 1) {
        $min_relevance = 20; // Chỉ hiện nếu khớp tiêu đề (20) hoặc mô tả ngắn (55)
    } elseif ($word_count === 2) {
        $min_relevance = 40; // Yêu cầu khớp cả 2 từ ở tiêu đề (40), hoặc chính xác cụm ở mô tả ngắn (60)
    } else {
        $min_relevance = 50; // Yêu cầu khớp nhiều từ ở tiêu đề
    }

    $sql = "
        SELECT p.ID, MAX(" . $relevance_sql . ") as relevance
        FROM {$wpdb->posts} p
        WHERE p.post_type = 'product' 
        AND p.post_status = 'publish'
        AND (" . $where_sql . ")
        GROUP BY p.ID
        HAVING relevance >= %d
        ORDER BY relevance DESC, p.post_date DESC
        LIMIT 10
    ";
    array_push($args, $min_relevance);
    
    $prepared_sql = $wpdb->prepare($sql, ...$args);
    $product_ids_with_relevance = $wpdb->get_results($prepared_sql);
    $results = array();
    
    if (!empty($product_ids_with_relevance)) {
        foreach ($product_ids_with_relevance as $row) {
            $pid = $row->ID;
            $product = wc_get_product($pid);
            if ($product) {
                $results[] = array(
                    'id'             => $product->get_id(),
                    'title'          => get_the_title($pid),
                    'url'            => get_permalink($pid),
                    'image'          => get_the_post_thumbnail_url($pid, 'thumbnail') ?: wc_placeholder_img_src(),
                    'price'          => $product->get_price_html(),
                    'type'           => $product->get_type(),
                    'is_purchasable' => $product->is_purchasable() && $product->is_in_stock(),
                );
            }
        }
    }
    
    wp_send_json_success($results);
}

/**
 * Extend native WooCommerce search to include Fuzzy Search (Tự động tách từ), Product Tags and SKUs
 * This ensures that hitting Enter from the search bar gives the same smart results as live search.
 */
add_action('pre_get_posts', 'lx_extend_woo_native_search');
function lx_extend_woo_native_search($query) {
    if (!is_admin() && $query->is_main_query() && $query->is_search() && (isset($_GET['post_type']) && $_GET['post_type'] === 'product')) {
        add_filter('posts_join', 'lx_search_join');
        add_filter('posts_search', 'lx_woo_fuzzy_search', 500, 2);
        add_filter('posts_groupby', 'lx_search_groupby');
        add_filter('posts_orderby', 'lx_woo_fuzzy_orderby', 500, 2);
    }
}

function lx_search_join($join) {
    global $wpdb;
    $join .= " LEFT JOIN {$wpdb->postmeta} pm ON {$wpdb->posts}.ID = pm.post_id ";
    return $join;
}

function lx_woo_fuzzy_search($search, $query) {
    global $wpdb;
    $search_query = get_search_query();
    if (empty($search_query)) return $search;

    $words = array_filter(explode(' ', $search_query), function($w) { 
        return mb_strlen(trim($w)) > 0; 
    });
    if (empty($words)) {
        $words = array($search_query);
    }
    $words = array_slice($words, 0, 5);

    $search_parts = '';
    $searchand = '';
    foreach ($words as $word) {
        $like = esc_sql('%' . $wpdb->esc_like($word) . '%');
        $search_parts .= $searchand . "({$wpdb->posts}.post_title LIKE '{$like}' OR {$wpdb->posts}.post_content LIKE '{$like}' OR {$wpdb->posts}.post_excerpt LIKE '{$like}' OR pm.meta_value LIKE '{$like}')";
        $searchand = ' OR ';
    }
    
    if (!empty($search_parts)) {
        $search = " AND ({$search_parts}) ";
        if (!is_user_logged_in()) {
            $search .= " AND ({$wpdb->posts}.post_password = '') ";
        }
    }
    
    return $search;
}

function lx_woo_fuzzy_orderby($orderby, $query) {
    global $wpdb;
    $search_query = get_search_query();
    if (empty($search_query)) return $orderby;

    $words = array_filter(explode(' ', $search_query), function($w) { 
        return mb_strlen(trim($w)) > 0; 
    });
    if (empty($words)) $words = array($search_query);
    $words = array_slice($words, 0, 5);
    
    $relevance_parts = array();
    foreach ($words as $word) {
        $like = esc_sql('%' . $wpdb->esc_like($word) . '%');
        $relevance_parts[] = "({$wpdb->posts}.post_title LIKE '{$like}') * 6 + ({$wpdb->posts}.post_excerpt LIKE '{$like}') * 3 + ({$wpdb->posts}.post_content LIKE '{$like}') + (pm.meta_value LIKE '{$like}')";
    }
    
    $exact_like = esc_sql('%' . $wpdb->esc_like($search_query) . '%');
    $relevance_sql = implode(' + ', $relevance_parts) . " + ({$wpdb->posts}.post_title LIKE '{$exact_like}') * 15";
    
    if (empty($orderby)) {
        $orderby = "MAX({$relevance_sql}) DESC";
    } else {
        $orderby = "MAX({$relevance_sql}) DESC, " . $orderby;
    }
    return $orderby;
}

function lx_search_groupby($groupby) {
    global $wpdb;
    $groupby_id = "{$wpdb->posts}.ID";
    if (!is_search() || strpos($groupby, $groupby_id) !== false) return $groupby;
    
    if (empty($groupby)) {
        $groupby = $groupby_id;
    } else {
        $groupby .= ", " . $groupby_id;
    }
    return $groupby;
}
