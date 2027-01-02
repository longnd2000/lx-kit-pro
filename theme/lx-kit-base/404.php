<?php
/**
 * 404 template — LX Kit Base
 *
 * @package LXKitBase
 */

if (!defined('ABSPATH')) {
    exit;
}

get_header();
?>
<main id="primary" class="lxkb-main site-main">
    <div class="lxkb-container lxkb-content-wrap">
        <div class="lxkb-empty">
            <h1 class="lxkb-page-title">404</h1>
            <p style="margin:0 0 20px;color:var(--lxkb-muted);">
                <?php esc_html_e('Trang bạn tìm không tồn tại hoặc đã được di chuyển.', 'lx-kit-base'); ?>
            </p>
            <a class="lxkb-btn" href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Về trang chủ', 'lx-kit-base'); ?></a>
        </div>
    </div>
</main>
<?php
get_footer();
