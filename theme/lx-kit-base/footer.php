<?php
/**
 * Footer template — LX Kit Base
 *
 * #colophon đóng vai trò dự phòng chuẩn ngữ nghĩa.
 * Khi bật Header/Footer của LX Kit Pro, plugin tự render footer qua wp_footer()
 * và tự ẩn #colophon qua class .lx-hf-global-replace.
 *
 * @package LXKitBase
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
    <footer id="colophon" class="lxkb-footer site-footer" role="contentinfo">
        <div class="lxkb-container">
            &copy; <?php echo esc_html(wp_date('Y')); ?> <?php bloginfo('name'); ?>
        </div>
    </footer>
</div><!-- #page -->
<?php wp_footer(); ?>
</body>
</html>
