<?php
/**
 * AJAX Handler for submitting user reviews (persisted as comments)
 *
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('wp_ajax_lx_submit_user_review', 'lx_submit_user_review');
add_action('wp_ajax_nopriv_lx_submit_user_review', 'lx_submit_user_review');

function lx_submit_user_review() {
    $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    $author  = isset($_POST['author']) ? sanitize_text_field($_POST['author']) : '';
    $phone   = isset($_POST['phone']) ? sanitize_text_field($_POST['phone']) : '';
    $email   = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
    $rating  = isset($_POST['rating']) ? intval($_POST['rating']) : 5;
    $content = isset($_POST['content']) ? sanitize_textarea_field($_POST['content']) : '';
    $verified_badge = isset($_POST['verified_badge']) ? sanitize_text_field($_POST['verified_badge']) : '';
    $recommend_text = isset($_POST['recommend_text']) ? sanitize_text_field($_POST['recommend_text']) : '';
    $use_time_val   = isset($_POST['use_time']) ? intval($_POST['use_time']) : 0;
    $use_time       = $use_time_val > 0 ? __('Đã dùng khoảng', 'lx-landing') . ' ' . $use_time_val . ' ' . __('ngày', 'lx-landing') : '';

    if (!$post_id || empty($author) || empty($phone) || empty($email) || empty($use_time) || empty($content)) {
        wp_send_json_error(['message' => 'Vui lòng điền đầy đủ họ tên, số điện thoại, email, số ngày sử dụng và nội dung đánh giá.']);
    }

    if (!is_email($email)) {
        wp_send_json_error(['message' => 'Địa chỉ email không hợp lệ.']);
    }

    $commentdata = [
        'comment_post_ID'      => $post_id,
        'comment_author'       => $author,
        'comment_author_email' => $email,
        'comment_content'      => $content,
        'comment_type'         => 'review',
        'comment_approved'     => 1,
    ];

    $comment_id = wp_insert_comment($commentdata);

    if ($comment_id) {
        update_comment_meta($comment_id, 'lx_rating', $rating);
        update_comment_meta($comment_id, 'lx_phone', $phone);
        update_comment_meta($comment_id, 'lx_use_time', $use_time);

        $image_urls = [];
        if (!empty($_FILES['images'])) {
            require_once(ABSPATH . 'wp-admin/includes/image.php');
            require_once(ABSPATH . 'wp-admin/includes/file.php');
            require_once(ABSPATH . 'wp-admin/includes/media.php');

            $files = $_FILES['images'];
            foreach ($files['name'] as $key => $value) {
                if ($files['name'][$key]) {
                    $file = [
                        'name'     => $files['name'][$key],
                        'type'     => $files['type'][$key],
                        'tmp_name' => $files['tmp_name'][$key],
                        'error'    => $files['error'][$key],
                        'size'     => $files['size'][$key],
                    ];

                    $_FILES['upload_file'] = $file;
                    $attachment_id = media_handle_upload('upload_file', $post_id);

                    if (!is_wp_error($attachment_id)) {
                        $image_urls[] = wp_get_attachment_url($attachment_id);
                    }
                }
            }
            if (!empty($image_urls)) {
                update_comment_meta($comment_id, 'lx_images', $image_urls);
            }
        }

        ob_start();
        ?>
        <div class="lx_rating_item is-visible">
            <div class="user_meta_info">
                <span class="user_name"><?php echo esc_html($author); ?></span>
                <?php if (!empty($verified_badge)) : ?>
                    <span class="verified_purchase">
                        <i class="fa-solid fa-circle-check"></i> <?php echo esc_html($verified_badge); ?>
                    </span>
                <?php endif; ?>
            </div>
            <div class="user_star_rating">
                <?php for ($i = 1; $i <= 5; $i++) : ?>
                    <i class="<?php echo $i <= $rating ? 'fa-solid' : 'fa-regular'; ?> fa-star"></i>
                <?php endfor; ?>
            </div>
            <?php if (!empty($recommend_text)) : ?>
                <div class="recommend_tag">
                    <i class="fa-solid fa-heart"></i> <?php echo esc_html($recommend_text); ?>
                </div>
            <?php endif; ?>
            <p class="review_text"><?php echo esc_html($content); ?></p>
            
            <?php if (!empty($image_urls)) : ?>
                <div class="review_images_gallery">
                    <?php foreach ($image_urls as $url) : ?>
                        <div class="review_image_col">
                            <a class="review_image_thumb" data-fancybox="gallery-user-<?php echo $comment_id; ?>" href="<?php echo esc_url($url); ?>">
                                <img src="<?php echo esc_url($url); ?>" alt="Review photo">
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="review_footer_actions">
                <button type="button" class="helpful_btn">
                    <i class="fa-regular fa-thumbs-up"></i> Hữu ích (<span>0</span>)
                </button>
                <?php if (!empty($use_time)) : ?>
                    <span class="usage_time"><?php echo esc_html($use_time); ?></span>
                <?php endif; ?>
            </div>
        </div>
        <?php
        $html = ob_get_clean();

        wp_send_json_success([
            'html' => $html,
            'message' => 'Cảm ơn bạn đã gửi đánh giá!'
        ]);
    } else {
        wp_send_json_error(['message' => 'Lỗi hệ thống, không thể lưu đánh giá.']);
    }
}


add_action('wp_ajax_lx_increment_review_helpful', 'lx_increment_review_helpful');
add_action('wp_ajax_nopriv_lx_increment_review_helpful', 'lx_increment_review_helpful');

function lx_increment_review_helpful() {
    $comment_id = isset($_POST['comment_id']) ? intval($_POST['comment_id']) : 0;
    if ($comment_id) {
        $count = intval(get_comment_meta($comment_id, 'lx_helpful_count', true) ?: 0);
        $count++;
        update_comment_meta($comment_id, 'lx_helpful_count', $count);
        wp_send_json_success(['count' => $count]);
    }
    wp_send_json_error(['message' => 'ID bình luận không hợp lệ.']);
}
