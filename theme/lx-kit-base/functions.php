<?php
/**
 * LX Kit Base — Theme Functions
 *
 * Theme nền siêu nhẹ tối ưu tốc độ, không Bootstrap, không jQuery thừa.
 * Dev muốn thêm hook/shortcode/chức năng riêng hãy viết vào file: inc/custom.php
 * Dev muốn viết thêm CSS hãy viết vào file: assets/css/custom.css
 *
 * @package LXKitBase
 */

if (!defined('ABSPATH')) {
    exit;
}

define('LXKB_VERSION', '1.0.0');

/**
 * Khai báo các tính năng chuẩn WordPress & WooCommerce.
 */
function lxkb_setup()
{
    load_theme_textdomain('lx-kit-base', get_template_directory() . '/languages');

    add_theme_support('automatic-feed-links');
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('responsive-embeds');
    add_theme_support('custom-logo', [
        'height'      => 60,
        'width'       => 220,
        'flex-height' => true,
        'flex-width'  => true,
    ]);
    add_theme_support('html5', [
        'search-form',
        'comment-form',
        'comment-list',
        'gallery',
        'caption',
        'style',
        'script',
    ]);

    // Hỗ trợ WooCommerce sạch (để LX Kit Pro tự quản lý UI Woo mà không xung đột)
    add_theme_support('woocommerce');
    add_theme_support('wc-product-gallery-zoom');
    add_theme_support('wc-product-gallery-lightbox');
    add_theme_support('wc-product-gallery-slider');

    register_nav_menus([
        'primary' => __('Menu chính', 'lx-kit-base'),
        'footer'  => __('Menu chân trang', 'lx-kit-base'),
    ]);
}
add_action('after_setup_theme', 'lxkb_setup');

/**
 * Nạp CSS lõi siêu nhẹ và custom.css dành cho dev tùy chỉnh.
 */
function lxkb_enqueue_assets()
{
    $style_path  = get_template_directory() . '/style.css';
    $style_ver   = file_exists($style_path) ? (string) filemtime($style_path) : LXKB_VERSION;
    wp_enqueue_style('lx-kit-base-style', get_stylesheet_uri(), [], $style_ver);

    $custom_rel  = '/assets/css/custom.css';
    $custom_path = get_template_directory() . $custom_rel;
    if (file_exists($custom_path)) {
        wp_enqueue_style(
            'lx-kit-base-custom',
            get_template_directory_uri() . $custom_rel,
            ['lx-kit-base-style'],
            (string) filemtime($custom_path)
        );
    }
}
add_action('wp_enqueue_scripts', 'lxkb_enqueue_assets', 10);

/**
 * Kiểm tra trang hiện tại có phải trang dựng bằng LX Page Builder hoặc trang WooCommerce đặc biệt không
 * (để bỏ padding/khung thừa khi LX Kit Pro đã tự bọc container riêng).
 */
function lxkb_is_plugin_managed_page()
{
    if (function_exists('is_woocommerce') && (is_woocommerce() || is_cart() || is_checkout() || is_account_page())) {
        return true;
    }

    if (is_singular('page')) {
        $page_id = get_queried_object_id();
        if ($page_id && get_post_meta($page_id, '_lx_pb_enabled', true)) {
            return true;
        }
        $post = get_post($page_id);
        if ($post && strpos((string) $post->post_content, 'lx_pb_') !== false) {
            return true;
        }
    }

    return false;
}

/**
 * Nạp file tùy chỉnh riêng cho dev (không bị ảnh hưởng khi cập nhật plugin LX Kit Pro).
 */
$lxkb_custom_php = get_template_directory() . '/inc/custom.php';
if (file_exists($lxkb_custom_php)) {
    require_once $lxkb_custom_php;
}
