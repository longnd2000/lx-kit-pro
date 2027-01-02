<?php
/**
 * Archive template — LX Kit Base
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
        <header style="margin-bottom:24px;">
            <?php the_archive_title('<h1 class="lxkb-page-title">', '</h1>'); ?>
            <?php the_archive_description('<div class="lxkb-post-meta">', '</div>'); ?>
        </header>

        <?php if (have_posts()) : ?>
            <div class="lxkb-post-grid">
                <?php while (have_posts()) : the_post(); ?>
                    <article id="post-<?php the_ID(); ?>" <?php post_class('lxkb-post-card'); ?>>
                        <?php if (has_post_thumbnail()) : ?>
                            <a href="<?php the_permalink(); ?>" class="lxkb-post-thumb">
                                <?php the_post_thumbnail('medium_large'); ?>
                            </a>
                        <?php endif; ?>
                        <div class="lxkb-post-body">
                            <h2 class="lxkb-post-title">
                                <a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
                            </h2>
                            <p class="lxkb-post-meta"><?php echo esc_html(get_the_date()); ?></p>
                            <p class="lxkb-post-excerpt"><?php echo esc_html(wp_trim_words(get_the_excerpt(), 22)); ?></p>
                        </div>
                    </article>
                <?php endwhile; ?>
            </div>

            <nav class="lxkb-pagination" aria-label="<?php esc_attr_e('Phân trang', 'lx-kit-base'); ?>">
                <?php
                echo paginate_links([
                    'prev_text' => '&laquo;',
                    'next_text' => '&raquo;',
                ]);
                ?>
            </nav>
        <?php else : ?>
            <div class="lxkb-empty">
                <h2 class="lxkb-page-title"><?php esc_html_e('Không có nội dung phù hợp', 'lx-kit-base'); ?></h2>
                <a class="lxkb-btn" href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Về trang chủ', 'lx-kit-base'); ?></a>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php
get_footer();
