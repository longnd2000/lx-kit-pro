<?php
/**
 * LX Page Builder — Frontend Full-Width Canvas Template & Preview Shell
 *
 * Giữ nguyên Header/Footer thực tế của theme hiện tại (Flatsome, Hello, LX Landing, Twenty Twenty...),
 * ẩn title và sidebar mặc định để hiển thị trọn vẹn các khối Block.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

$use_lx_hf = class_exists('LX_PB_Header_Footer') && LX_PB_Header_Footer::should_render_on_canvas();

if ($use_lx_hf) {
    LX_PB_Header_Footer::enqueue_assets();
    ?>
    <!doctype html>
    <html <?php language_attributes(); ?>>
    <head>
        <meta charset="<?php bloginfo('charset'); ?>">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <?php wp_head(); ?>
    </head>
    <body <?php body_class('lx-pb-canvas-own-hf'); ?>>
    <?php
    if (function_exists('wp_body_open')) {
        wp_body_open();
    }
    lx_kit_render_header();
} else {
    get_header();
}

if (LX_PB_Renderer::is_preview_mode()) {
    $pb_page_id = LX_PB_Renderer::get_preview_page_id();
    $pb_doc     = LX_PB_Renderer::get_preview_document();
    $pb_mode    = isset($pb_doc['settings']['render_mode']) && $pb_doc['settings']['render_mode'] === 'content' ? 'content' : 'canvas';
    ?>
    <main id="lx-pb-main" class="lx-pb-main lx-pb-main--<?php echo esc_attr($pb_mode); ?> lx-pb-is-preview" role="main">
        <?php echo LX_PB_Renderer::render_document(is_array($pb_doc) ? $pb_doc : LX_PB_Storage::get_empty_document(), [
            'preview' => true,
            'page_id' => $pb_page_id,
        ]); ?>
    </main>
    <?php
} else {
    $pb_page_id = (int) get_queried_object_id();
    $pb_doc     = LX_PB_Storage::get_published($pb_page_id);
    ?>
    <main id="lx-pb-main" class="lx-pb-main lx-pb-main--canvas" role="main">
        <?php echo LX_PB_Renderer::render_document($pb_doc, [
            'preview' => false,
            'page_id' => $pb_page_id,
        ]); ?>
    </main>
    <?php
}

if ($use_lx_hf) {
    lx_kit_render_footer();
    wp_footer();
    ?>
    </body>
    </html>
    <?php
} else {
    get_footer();
}
