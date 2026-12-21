<?php
/**
 * LiteSpeed Cache Compatibility Module for ACF Theme
 *
 * Chỉ chứa các hook chuẩn giao tiếp với plugin LiteSpeed Cache (không tự can thiệp tối ưu trùng lặp):
 * 1. Tự động Purge Cache khi lưu ACF Theme Settings (options) hoặc các CPT dùng chung (lx_*).
 * 2. Đăng ký Nonce động của theme qua LiteSpeed ESI (litespeed_esi_nonces) để tránh hết hạn Nonce khi cache dài ngày.
 * 3. Đánh dấu no-cache cho các URL xem trước (AI Preview / Flex Preview / WP Preview).
 *
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * 1. Tự động xóa LiteSpeed Cache thông minh khi lưu ACF Options, CPT dùng chung hoặc Flex Builder Page.
 *
 * @param int|string $post_id
 */
function lx_lscwp_purge_on_acf_save($post_id)
{
    if (!defined('LSCWP_V') && !has_action('litespeed_purge_all')) {
        return;
    }

    // Lưu Theme Settings (options hoặc options_{lang} của Polylang) -> Purge toàn site
    if (is_string($post_id) && strpos($post_id, 'options') === 0) {
        do_action('litespeed_purge_all');
        return;
    }

    $numeric_id = is_numeric($post_id) ? (int) $post_id : 0;
    if ($numeric_id <= 0) {
        return;
    }

    $post_type = get_post_type($numeric_id);
    if (!$post_type) {
        return;
    }

    // Các CPT dùng chung được query hiển thị trên nhiều Landing Page
    $shared_cpts = [
        'lx_faq',
        'lx_service',
        'lx_testimonial',
        'lx_branch',
        'lx_pricing',
        'lx_partner',
        'lx_team',
        'lx_project',
        'lx_event',
        'lx_document',
        'lx_career',
        'lx_form',
    ];

    if (in_array($post_type, $shared_cpts, true)) {
        do_action('litespeed_purge_all');
        return;
    }

    // Trang hoặc bài viết cụ thể -> Purge post đó
    do_action('litespeed_purge_post', $numeric_id);
}
add_action('lx_kit/save_post', 'lx_lscwp_purge_on_acf_save', 99);

/**
 * 2. Đăng ký các Nonce của theme vào LiteSpeed ESI Nonce (tránh lỗi 403 khi trang cache dài ngày).
 *
 * @param array $nonces
 * @return array
 */
function lx_lscwp_register_esi_nonces($nonces)
{
    if (!is_array($nonces)) {
        $nonces = [];
    }

    $theme_nonces = [
        'lx-chatbot-nonce',
        'lx_post_review_nonce',
        'lx_form_nonce',
        'lx_quick_view_nonce',
        'lx_loop_swatches_nonce',
    ];

    foreach ($theme_nonces as $nonce_name) {
        if (!in_array($nonce_name, $nonces, true)) {
            $nonces[] = $nonce_name;
        }
    }

    return $nonces;
}
add_filter('litespeed_esi_nonces', 'lx_lscwp_register_esi_nonces');

/**
 * 3. Chặn LiteSpeed Cache lưu các URL xem trước (AI Preview / Flex Preview / WP Preview).
 */
function lx_lscwp_nocache_for_previews()
{
    if (is_admin() || wp_doing_ajax()) {
        return;
    }

    if (
        (isset($_GET['lx_page_ai_preview']) && $_GET['lx_page_ai_preview'] === '1') ||
        (isset($_GET['lx_flex_preview']) && $_GET['lx_flex_preview'] === '1') ||
        is_preview()
    ) {
        do_action('litespeed_control_set_nocache', 'LX preview mode');
    }
}
add_action('template_redirect', 'lx_lscwp_nocache_for_previews', 1);
