<?php
/**
 * No Category Base
 *
 * Removes the '/category/' prefix from category URLs natively.
 * Fully compatible with WPML/Polylang and supports custom pagination bases.
 * Derived from the official "No Category Base (WPML)" plugin.
 *
 * @package Child_Theme
 */

// Init permastruct modifications.
add_action('init', 'child_theme_no_category_base_permastruct');

// Rewrite rules adjustments.
add_filter('category_rewrite_rules', 'child_theme_no_category_base_rewrite_rules');

// Add query variable for redirect handling.
add_filter('query_vars', 'child_theme_no_category_base_query_vars');

// Handle redirection early during the request hook.
add_filter('request', 'child_theme_no_category_base_request');

// Refresh rules when categories change.
add_action('created_category', 'child_theme_no_category_base_refresh_rules');
add_action('delete_category', 'child_theme_no_category_base_refresh_rules');
add_action('edited_category', 'child_theme_no_category_base_refresh_rules');

// Flush rules on theme switch.
add_action('after_switch_theme', 'child_theme_no_category_base_refresh_rules');

/**
 * Update the category permastruct dynamically.
 * Removes the requirement to manually filter category links.
 */
function child_theme_no_category_base_permastruct() {
    global $wp_rewrite;
    global $wp_version;

    if (version_compare($wp_version, '3.4', '>=')) {
        $wp_rewrite->extra_permastructs['category']['struct'] = '%category%';
    } else {
        $wp_rewrite->extra_permastructs['category'][0] = '%category%';
    }
}

/**
 * Regenerate category rewrite rules without category base.
 *
 * @param array $category_rewrite Category rewrite rules.
 * @return array
 */
function child_theme_no_category_base_rewrite_rules($category_rewrite) {
    global $wp_rewrite;
    $category_rewrite = array();

    // Check if WPML (or Polylang mimicking WPML) is active.
    if (class_exists('Sitepress')) {
        global $sitepress;
        // Temporarily disable language filtering to fetch all categories.
        remove_filter('terms_clauses', array($sitepress, 'terms_clauses'));
        $categories = get_categories(array('hide_empty' => false));
        add_filter('terms_clauses', array($sitepress, 'terms_clauses'), 10, 4);
    } else {
        $categories = get_categories(array('hide_empty' => false, 'parent' => 0));
    }

    foreach ($categories as $category) {
        $category_nicename = $category->slug;

        if ($category->parent == $category->cat_ID) {
            $category->parent = 0;
        } elseif ($category->parent != 0) {
            $category_nicename = get_category_parents($category->parent, false, '/', true) . $category_nicename;
        }

        $category_rewrite["({$category_nicename}(?:/.+)?)/(?:feed/)?(feed|rdf|rss|rss2|atom)/?$"] = 'index.php?category_name=$matches[1]&feed=$matches[2]';
        $category_rewrite["({$category_nicename}(?:/.+)?)/{$wp_rewrite->pagination_base}/?([0-9]{1,})/?$"] = 'index.php?category_name=$matches[1]&paged=$matches[2]';
        $category_rewrite["({$category_nicename}(?:/.+)?)/?$"] = 'index.php?category_name=$matches[1]';
    }

    // Redirect support from Old Category Base.
    $old_category_base = get_option('category_base') ? get_option('category_base') : 'category';
    $old_category_base = trim($old_category_base, '/');
    $category_rewrite[$old_category_base . '/(.*)$'] = 'index.php?category_redirect=$matches[1]';

    return $category_rewrite;
}

/**
 * Register 'category_redirect' query var.
 *
 * @param array $public_query_vars Public query variables.
 * @return array
 */
function child_theme_no_category_base_query_vars($public_query_vars) {
    $public_query_vars[] = 'category_redirect';
    return $public_query_vars;
}

/**
 * Handle redirections early during the request analysis.
 *
 * @param array $query_vars Current query variables.
 * @return array
 */
function child_theme_no_category_base_request($query_vars) {
    if (isset($query_vars['category_redirect'])) {
        $catlink = trailingslashit(home_url()) . user_trailingslashit($query_vars['category_redirect'], 'category');
        status_header(301);
        header("Location: $catlink");
        exit();
    }
    return $query_vars;
}

/**
 * Refresh rewrite rules.
 */
function child_theme_no_category_base_refresh_rules() {
    global $wp_rewrite;
    $wp_rewrite->flush_rules();
}
