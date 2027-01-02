<?php
/**
 * Header template — LX Kit Base
 *
 * #masthead đóng vai trò dự phòng chuẩn ngữ nghĩa.
 * Khi bật Header/Footer của LX Kit Pro, plugin tự render header qua wp_body_open()
 * và tự ẩn #masthead qua class .lx-hf-global-replace.
 *
 * @package LXKitBase
 */

if (!defined('ABSPATH')) {
    exit;
}
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div id="page" class="lxkb-site site">
    <a class="skip-link screen-reader-text" href="#primary"><?php esc_html_e('Chuyển đến nội dung chính', 'lx-kit-base'); ?></a>

    <header id="masthead" class="lxkb-header site-header" role="banner">
        <div class="lxkb-container lxkb-header-inner">
            <a class="lxkb-brand" href="<?php echo esc_url(home_url('/')); ?>" rel="home">
                <?php if (has_custom_logo()) : ?>
                    <?php the_custom_logo(); ?>
                <?php else : ?>
                    <span><?php bloginfo('name'); ?></span>
                <?php endif; ?>
            </a>

            <?php if (has_nav_menu('primary')) : ?>
                <nav class="lxkb-nav" aria-label="<?php esc_attr_e('Menu chính', 'lx-kit-base'); ?>">
                    <?php
                    wp_nav_menu([
                        'theme_location' => 'primary',
                        'container'      => false,
                        'menu_class'     => 'lxkb-menu',
                        'depth'          => 2,
                        'fallback_cb'    => false,
                    ]);
                    ?>
                </nav>
            <?php endif; ?>
        </div>
    </header>
