<?php
/**
 * Single post template — LX Kit Base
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
        <?php while (have_posts()) : the_post(); ?>
            <article id="post-<?php the_ID(); ?>" <?php post_class('lxkb-article'); ?>>
                <h1 class="lxkb-page-title"><?php the_title(); ?></h1>
                <p class="lxkb-post-meta">
                    <?php echo esc_html(get_the_date()); ?>
                    &middot;
                    <?php echo esc_html(get_the_author()); ?>
                </p>

                <?php if (has_post_thumbnail()) : ?>
                    <div class="lxkb-article-thumb">
                        <?php the_post_thumbnail('large'); ?>
                    </div>
                <?php endif; ?>

                <div class="lxkb-entry-content">
                    <?php the_content(); ?>
                </div>

                <?php
                wp_link_pages([
                    'before' => '<nav class="lxkb-pagination">',
                    'after'  => '</nav>',
                ]);
                ?>

                <nav class="lxkb-article-nav" aria-label="<?php esc_attr_e('Điều hướng bài viết', 'lx-kit-base'); ?>">
                    <span><?php previous_post_link('&larr; %link'); ?></span>
                    <span><?php next_post_link('%link &rarr;'); ?></span>
                </nav>
            </article>
        <?php endwhile; ?>
    </div>
</main>
<?php
get_footer();
