<?php
/**
 * Page template — LX Kit Base
 *
 * Tự nhận diện trang được LX Kit Pro / WooCommerce bọc container sẵn để không nhân đôi padding.
 *
 * @package LXKitBase
 */

if (!defined('ABSPATH')) {
    exit;
}

get_header();

$is_woo_page = function_exists('is_woocommerce') && (is_woocommerce() || is_cart() || is_checkout() || is_account_page());
$is_pb_page  = false;
if (!$is_woo_page && is_singular('page')) {
    $page_id = get_queried_object_id();
    $post    = $page_id ? get_post($page_id) : null;
    if ($page_id && (get_post_meta($page_id, '_lx_pb_enabled', true) || ($post && strpos((string) $post->post_content, 'lx_pb_') !== false))) {
        $is_pb_page = true;
    }
}
?>
<main id="primary" class="lxkb-main site-main<?php echo $is_woo_page ? ' lx-woo-fse-main' : ''; ?>">
    <?php while (have_posts()) : the_post(); ?>
        <?php if ($is_woo_page) : ?>
            <div class="lx-woo-fse-container woocommerce">
                <?php the_content(); ?>
            </div>
        <?php elseif ($is_pb_page || is_front_page()) : ?>
            <?php the_content(); ?>
        <?php else : ?>
            <div class="lxkb-container lxkb-content-wrap">
                <h1 class="lxkb-page-title"><?php the_title(); ?></h1>
                <div class="lxkb-entry-content">
                    <?php the_content(); ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endwhile; ?>
</main>
<?php
get_footer();
