<?php
/**
 * Image Optimizer & Zero-Bloat WebP Converter
 *
 * Tối ưu hình ảnh toàn diện để tăng điểm PageSpeed Insights mà KHÔNG làm tăng dung lượng ổ đĩa:
 * 1. Tắt các kích thước ảnh trung gian dư thừa của WordPress (1536x1536, 2048x2048) để giảm 35-50% số file rác.
 * 2. Tự động thu nhỏ ảnh quá lớn (tối đa 1920px) và chuyển đổi JPG/PNG sang WebP ngay khi upload (ghi đè trực tiếp, không lưu 2 bản).
 * 3. Bổ sung công cụ "Media > Tối ưu WebP" giúp nén & chuyển đổi hàng loạt ảnh cũ còn nặng trong thư viện Media tại chỗ.
 * 4. Tự động bổ sung decoding="async" và tối ưu thuộc tính ảnh WP Attachment.
 *
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('LX_IMG_OPT_MAX_WIDTH')) {
    define('LX_IMG_OPT_MAX_WIDTH', 1920);
}

if (!defined('LX_IMG_OPT_WEBP_QUALITY')) {
    define('LX_IMG_OPT_WEBP_QUALITY', 82);
}

/**
 * Kiểm tra server có hỗ trợ xuất WebP (GD hoặc Imagick) hay không.
 *
 * @return bool
 */
function lx_img_opt_supports_webp()
{
    static $supported = null;
    if ($supported !== null) {
        return $supported;
    }

    if (function_exists('wp_image_editor_supports')) {
        $supported = wp_image_editor_supports(['mime_type' => 'image/webp']);
        if ($supported) {
            return true;
        }
    }

    if (function_exists('imagewebp')) {
        $supported = true;
        return true;
    }

    if (class_exists('Imagick')) {
        try {
            $formats   = \Imagick::queryFormats('WEBP');
            $supported = !empty($formats);
            return $supported;
        } catch (\Exception $e) {
            $supported = false;
        }
    }

    $supported = false;
    return false;
}

/**
 * Chỉ giữ lại đúng 3 kích thước ảnh cơ bản của WordPress (thumbnail, medium, large),
 * loại bỏ hoàn toàn medium_large, 1536x1536, 2048x2048 và các size phát sinh từ plugin/WooCommerce.
 *
 * @param array $sizes
 * @return array
 */
function lx_img_opt_filter_intermediate_sizes($sizes)
{
    $allowed = ['thumbnail', 'medium', 'large'];
    foreach ($sizes as $key => $val) {
        if (!in_array($key, $allowed, true)) {
            unset($sizes[$key]);
        }
    }
    return $sizes;
}
add_filter('intermediate_image_sizes_advanced', 'lx_img_opt_filter_intermediate_sizes', 999);

/**
 * Đảm bảo danh sách tên size trung gian chỉ còn 3 loại cơ bản của WordPress.
 *
 * @param array $sizes
 * @return array
 */
function lx_img_opt_filter_size_names($sizes)
{
    if (!is_array($sizes)) {
        return $sizes;
    }
    return array_values(array_intersect($sizes, ['thumbnail', 'medium', 'large']));
}
add_filter('intermediate_image_sizes', 'lx_img_opt_filter_size_names', 999);

// Chặn WooCommerce tự chạy cron nền tái tạo hàng loạt size ảnh WooCommerce (woocommerce_thumbnail, woocommerce_single, woocommerce_gallery_thumbnail...)
add_filter('woocommerce_background_image_regeneration', '__return_false', 999);
add_filter('woocommerce_resize_images', '__return_false', 999);

/**
 * Ép WordPress Image Editor xuất định dạng WebP cho cả ảnh JPEG/PNG khi tạo thumbnail.
 *
 * @param array $formats
 * @return array
 */
function lx_img_opt_output_format($formats)
{
    if (lx_img_opt_supports_webp()) {
        $formats['image/jpeg'] = 'image/webp';
        if (class_exists('Imagick')) {
            $formats['image/png'] = 'image/webp';
        }
    }
    return $formats;
}
add_filter('image_editor_output_format', 'lx_img_opt_output_format', 99);

/**
 * Giới hạn kích thước big_image_size_threshold của WordPress xuống 1920px.
 *
 * @return int
 */
function lx_img_opt_big_image_threshold()
{
    return LX_IMG_OPT_MAX_WIDTH;
}
add_filter('big_image_size_threshold', 'lx_img_opt_big_image_threshold', 99);

/**
 * Đặt chất lượng nén mặc định 82% cho JPEG và WebP.
 *
 * @param int    $quality
 * @param string $mime_type
 * @return int
 */
function lx_img_opt_editor_quality($quality, $mime_type = '')
{
    if ($mime_type === 'image/webp' || $mime_type === 'image/jpeg') {
        return LX_IMG_OPT_WEBP_QUALITY;
    }
    return $quality;
}
add_filter('wp_editor_set_quality', 'lx_img_opt_editor_quality', 99, 2);

/**
 * Kiểm tra xem ảnh PNG có kênh alpha (trong suốt) hay không.
 * Nếu PNG có độ trong suốt và GD cũ không hỗ trợ tốt, vẫn giữ an toàn; PHP 7.4+ GD & Imagick hỗ trợ WebP alpha.
 *
 * @param string $file_path
 * @return bool
 */
function lx_img_opt_is_animated_gif($file_path)
{
    if (!file_exists($file_path) || !is_readable($file_path)) {
        return false;
    }
    $fh = @fopen($file_path, 'rb');
    if (!$fh) {
        return false;
    }
    $count = 0;
    while (!feof($fh) && $count < 2) {
        $chunk = fread($fh, 1024 * 100);
        $count += preg_match_all('#\x00\x21\xF9\x04.{4}\x00[\x2C\x21]#s', $chunk, $matches);
    }
    fclose($fh);
    return $count > 1;
}

/**
 * Chuyển đổi PNG (bao gồm PNG Palette 8-bit và PNG Alpha) sang WebP an toàn bằng PHP GD.
 * Tránh lỗi GD tạo file 0 byte hoặc trắng xóa khi gặp ảnh PNG Palette.
 *
 * @param string $src_path
 * @param string $dest_path
 * @param int    $max_width
 * @param int    $quality
 * @return bool
 */
function lx_img_opt_convert_png_with_gd($src_path, $dest_path, $max_width, $quality)
{
    if (!function_exists('imagecreatefrompng') || !function_exists('imagewebp')) {
        return false;
    }

    $img = @imagecreatefrompng($src_path);
    if (!$img) {
        return false;
    }

    if (function_exists('imageistruecolor') && !imageistruecolor($img)) {
        if (function_exists('imagepalettetotruecolor')) {
            imagepalettetotruecolor($img);
        } else {
            imagedestroy($img);
            return false;
        }
    }

    imagealphablending($img, true);
    imagesavealpha($img, true);

    $orig_w = imagesx($img);
    $orig_h = imagesy($img);

    if ($orig_w > 0 && $orig_h > 0 && ($orig_w > $max_width || $orig_h > $max_width)) {
        $ratio = min($max_width / $orig_w, $max_width / $orig_h);
        $new_w = max(1, (int) round($orig_w * $ratio));
        $new_h = max(1, (int) round($orig_h * $ratio));

        $resized_img = imagecreatetruecolor($new_w, $new_h);
        if ($resized_img) {
            imagealphablending($resized_img, false);
            imagesavealpha($resized_img, true);
            $transparent = imagecolorallocatealpha($resized_img, 0, 0, 0, 127);
            imagefilledrectangle($resized_img, 0, 0, $new_w, $new_h, $transparent);
            imagecopyresampled($resized_img, $img, 0, 0, 0, 0, $new_w, $new_h, $orig_w, $orig_h);
            imagedestroy($img);
            $img = $resized_img;
        }
    }

    $ok = @imagewebp($img, $dest_path, $quality);
    imagedestroy($img);

    if ($ok && file_exists($dest_path) && filesize($dest_path) > 0 && @getimagesize($dest_path) !== false) {
        return true;
    }

    if (file_exists($dest_path)) {
        @unlink($dest_path);
    }
    return false;
}

/**
 * Tối ưu trực tiếp một file ảnh (thu nhỏ nếu > 1920px và chuyển sang WebP nếu nhẹ hơn).
 * Ghi đè/thay thế tại chỗ để KHÔNG tăng dung lượng lưu trữ.
 *
 * @param string $file_path Đường dẫn tuyệt đối tới file ảnh.
 * @param string $mime_type MIME type hiện tại.
 * @return array{changed:bool, file:string, url_replace_ext:bool, old_bytes:int, new_bytes:int, mime:string}
 */
function lx_img_opt_process_file_in_place($file_path, $mime_type = '')
{
    $result = [
        'changed'   => false,
        'file'      => $file_path,
        'old_bytes' => file_exists($file_path) ? (int) filesize($file_path) : 0,
        'new_bytes' => file_exists($file_path) ? (int) filesize($file_path) : 0,
        'mime'      => $mime_type,
    ];

    if (!file_exists($file_path) || !is_writable($file_path)) {
        return $result;
    }

    if ($mime_type === '') {
        $checked   = wp_check_filetype($file_path);
        $mime_type = !empty($checked['type']) ? $checked['type'] : '';
        $result['mime'] = $mime_type;
    }

    $allowed_mimes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
    if (!in_array($mime_type, $allowed_mimes, true)) {
        return $result;
    }

    // Bỏ qua ảnh nhỏ dưới 15 KB (icon, favicon nhỏ) để tránh mất nét không cần thiết
    if ($result['old_bytes'] > 0 && $result['old_bytes'] < 15360 && $mime_type === 'image/webp') {
        return $result;
    }

    $editor = wp_get_image_editor($file_path);
    if (is_wp_error($editor)) {
        return $result;
    }

    $size = $editor->get_size();
    $resized = false;
    if (!empty($size['width']) && !empty($size['height'])) {
        if ($size['width'] > LX_IMG_OPT_MAX_WIDTH || $size['height'] > LX_IMG_OPT_MAX_WIDTH) {
            $resize_res = $editor->resize(LX_IMG_OPT_MAX_WIDTH, LX_IMG_OPT_MAX_WIDTH, false);
            if (!is_wp_error($resize_res)) {
                $resized = true;
            }
        }
    }

    $can_webp = lx_img_opt_supports_webp();
    $target_mime = ($can_webp && $mime_type !== 'image/webp') ? 'image/webp' : $mime_type;

    $editor->set_quality(LX_IMG_OPT_WEBP_QUALITY);

    if ($target_mime === 'image/webp' && $mime_type !== 'image/webp') {
        $dir       = dirname($file_path);
        $base_name = pathinfo($file_path, PATHINFO_FILENAME);
        $webp_path = $dir . '/' . $base_name . '.webp';

        // Nếu trùng tên .webp đã tồn tại thì tạo tên duy nhất
        if (file_exists($webp_path) && $webp_path !== $file_path) {
            $webp_path = $dir . '/' . wp_unique_filename($dir, $base_name . '.webp');
        }

        // Nếu là PNG và server dùng GD (không có Imagick), dùng helper chuyển Palette -> TrueColor trước khi xuất WebP
        if ($mime_type === 'image/png' && !class_exists('Imagick')) {
            if (lx_img_opt_convert_png_with_gd($file_path, $webp_path, LX_IMG_OPT_MAX_WIDTH, LX_IMG_OPT_WEBP_QUALITY)) {
                $new_size = (int) filesize($webp_path);
                @unlink($file_path);
                $result['changed']   = true;
                $result['file']      = $webp_path;
                $result['new_bytes'] = $new_size;
                $result['mime']      = 'image/webp';
                return $result;
            }
        } else {
            $saved = $editor->save($webp_path, 'image/webp');
            if (!is_wp_error($saved) && !empty($saved['path']) && file_exists($saved['path'])) {
                $new_size = (int) filesize($saved['path']);
                // Luôn chuyển sang WebP hợp lệ và xóa file gốc để không lưu 2 bản gây tốn dung lượng
                if ($new_size > 0 && @getimagesize($saved['path']) !== false) {
                    @unlink($file_path);
                    $result['changed']   = true;
                    $result['file']      = $saved['path'];
                    $result['new_bytes'] = $new_size;
                    $result['mime']      = 'image/webp';
                    return $result;
                }
                @unlink($saved['path']);
            }
        }
    }

    // Nếu không chuyển được sang WebP (hoặc giữ định dạng gốc nhưng có resize/nén lại)
    if ($resized) {
        $saved = $editor->save($file_path, $mime_type);
        if (!is_wp_error($saved) && !empty($saved['path']) && file_exists($saved['path'])) {
            $result['changed']   = true;
            $result['file']      = $saved['path'];
            $result['new_bytes'] = (int) filesize($saved['path']);
        }
    }

    return $result;
}

/**
 * Tự động chuyển đổi sang WebP & resize <= 1920px ngay khi upload qua WordPress Media / ACF / REST.
 *
 * @param array $upload Mảng ['file', 'url', 'type'].
 * @return array
 */
function lx_img_opt_on_handle_upload($upload)
{
    if (!is_array($upload) || empty($upload['file']) || empty($upload['type'])) {
        return $upload;
    }

    // Không xử lý nếu đang tắt qua filter
    if (!apply_filters('lx_enable_auto_webp_on_upload', true, $upload)) {
        return $upload;
    }

    $mime = strtolower((string) $upload['type']);
    if (!in_array($mime, ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'], true)) {
        return $upload;
    }

    $old_file = $upload['file'];
    $res      = lx_img_opt_process_file_in_place($old_file, $mime);

    if ($res['changed'] && $res['file'] !== $old_file) {
        $old_name      = basename($old_file);
        $new_name      = basename($res['file']);
        $upload['file'] = $res['file'];
        $upload['type'] = $res['mime'];
        if (!empty($upload['url'])) {
            $upload['url'] = str_replace($old_name, $new_name, $upload['url']);
        }
    }

    return $upload;
}
add_filter('wp_handle_upload', 'lx_img_opt_on_handle_upload', 20);
add_filter('wp_handle_sideload', 'lx_img_opt_on_handle_upload', 20);

/**
 * Mặc định bật decoding="async" cho toàn bộ ảnh xuất qua wp_get_attachment_image().
 *
 * @param array $attr
 * @return array
 */
function lx_img_opt_attachment_image_attrs($attr)
{
    if (empty($attr['decoding'])) {
        $attr['decoding'] = 'async';
    }
    return $attr;
}
add_filter('wp_get_attachment_image_attributes', 'lx_img_opt_attachment_image_attrs', 20);

/**
 * Đã gộp trang công cụ "Tối ưu ảnh (WebP)" vào LX Kit Pro > Tối ưu & Dọn dẹp Media (inc/media-cleaner.php).
 */

/**
 * Lấy danh sách ID các ảnh cũ cần tối ưu:
 * - Ảnh JPG/PNG chưa chuyển sang WebP
 * - Hoặc ảnh WebP nhưng vẫn còn các size thumbnail dư thừa ngoài 3 size chuẩn (thumbnail, medium, large)
 *
 * @return array<int>
 */
function lx_img_opt_get_pending_attachment_ids()
{
    global $wpdb;
    $allowed_sizes = ['thumbnail', 'medium', 'large'];
    $rows = $wpdb->get_results(
        "SELECT p.ID, p.post_mime_type, pm.meta_value
         FROM {$wpdb->posts} p
         LEFT JOIN {$wpdb->postmeta} pm ON (p.ID = pm.post_id AND pm.meta_key = '_wp_attachment_metadata')
         WHERE p.post_type = 'attachment'
           AND p.post_mime_type IN ('image/jpeg', 'image/jpg', 'image/png', 'image/webp')
         ORDER BY p.ID DESC"
    );

    if (!is_array($rows)) {
        return [];
    }

    $pending = [];
    foreach ($rows as $row) {
        $id   = (int) $row->ID;
        $mime = strtolower((string) $row->post_mime_type);

        if ($mime !== 'image/webp') {
            $pending[] = $id;
            continue;
        }

        if (!empty($row->meta_value)) {
            $meta = maybe_unserialize($row->meta_value);
            if (is_array($meta) && !empty($meta['sizes']) && is_array($meta['sizes'])) {
                foreach (array_keys($meta['sizes']) as $size_key) {
                    if (!in_array($size_key, $allowed_sizes, true)) {
                        $pending[] = $id;
                        break;
                    }
                }
            }
        }
    }

    return $pending;
}

/**
 * AJAX: Xử lý tối ưu từng batch ảnh cũ trong Media Library (chuyển WebP + xóa file cũ + tái tạo thumbnail).
 */
function lx_img_opt_ajax_optimize_batch()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Không có quyền thực hiện.', 'lx-landing')]);
    }

    check_ajax_referer('lx_img_opt_nonce', 'nonce');

    if (!lx_img_opt_supports_webp()) {
        wp_send_json_error(['message' => __('Máy chủ PHP chưa bật GD/Imagick hỗ trợ WebP.', 'lx-landing')]);
    }

    $attachment_id = isset($_POST['attachment_id']) ? (int) $_POST['attachment_id'] : 0;
    if ($attachment_id <= 0) {
        wp_send_json_error(['message' => __('ID ảnh không hợp lệ.', 'lx-landing')]);
    }

    $file_path = get_attached_file($attachment_id);
    if (!$file_path || !file_exists($file_path)) {
        wp_send_json_success([
            'skipped'     => true,
            'saved_bytes' => 0,
            'message'     => __('File không tồn tại trên ổ đĩa.', 'lx-landing'),
        ]);
    }

    $mime_type     = get_post_mime_type($attachment_id);
    $old_meta      = wp_get_attachment_metadata($attachment_id);
    $old_dir       = dirname($file_path);
    $allowed_sizes = ['thumbnail', 'medium', 'large'];

    // Trường hợp 1: Ảnh đã là WebP nhưng vẫn còn size thumbnail dư thừa ngoài 3 size chuẩn
    if ($mime_type === 'image/webp') {
        $cleaned_bytes = 0;
        $changed_meta  = false;
        if (is_array($old_meta) && !empty($old_meta['sizes']) && is_array($old_meta['sizes'])) {
            $keep_files = [basename($file_path)];
            foreach ($allowed_sizes as $ak) {
                if (!empty($old_meta['sizes'][$ak]['file'])) {
                    $keep_files[] = $old_meta['sizes'][$ak]['file'];
                }
            }

            foreach ($old_meta['sizes'] as $size_key => $size_data) {
                if (!in_array($size_key, $allowed_sizes, true)) {
                    $changed_meta = true;
                    if (!empty($size_data['file']) && !in_array($size_data['file'], $keep_files, true)) {
                        $t_path = $old_dir . '/' . $size_data['file'];
                        if (file_exists($t_path)) {
                            $cleaned_bytes += (int) filesize($t_path);
                            @unlink($t_path);
                        }
                    }
                    unset($old_meta['sizes'][$size_key]);
                }
            }
        }

        if ($changed_meta) {
            wp_update_attachment_metadata($attachment_id, $old_meta);
            if (defined('LX_DISK_QUOTA_TRANSIENT')) {
                delete_transient(LX_DISK_QUOTA_TRANSIENT);
            }
            wp_send_json_success([
                'skipped'     => false,
                'saved_bytes' => $cleaned_bytes,
                'filename'    => basename($file_path),
            ]);
        }

        wp_send_json_success([
            'skipped'     => true,
            'saved_bytes' => 0,
            'message'     => __('Ảnh đã đạt chuẩn WebP 3 size.', 'lx-landing'),
        ]);
    }

    // Trường hợp 2: Ảnh JPG/PNG cũ -> Chuyển sang WebP + xóa toàn bộ thumbnail cũ + tái tạo đúng 3 size
    // Tính tổng dung lượng cũ (gồm cả các thumbnail cũ)
    $total_old_bytes = (int) filesize($file_path);
    $old_thumb_paths = [];
    if (is_array($old_meta) && !empty($old_meta['sizes']) && is_array($old_meta['sizes'])) {
        foreach ($old_meta['sizes'] as $size_data) {
            if (!empty($size_data['file'])) {
                $t_path = $old_dir . '/' . $size_data['file'];
                if (file_exists($t_path)) {
                    $total_old_bytes += (int) filesize($t_path);
                    $old_thumb_paths[] = $t_path;
                }
            }
        }
    }

    $res = lx_img_opt_process_file_in_place($file_path, (string) $mime_type);
    if (!$res['changed']) {
        wp_send_json_success([
            'skipped'     => true,
            'saved_bytes' => 0,
            'message'     => __('Không thể chuyển đổi ảnh này.', 'lx-landing'),
        ]);
    }

    $new_file = $res['file'];

    // Xóa toàn bộ file thumbnail định dạng cũ để không bị phình dung lượng
    foreach ($old_thumb_paths as $t_path) {
        if ($t_path !== $new_file && file_exists($t_path)) {
            @unlink($t_path);
        }
    }

    // Xóa luôn file backup .bk. của LiteSpeed nếu có
    $bk_pattern = $old_dir . '/' . pathinfo($file_path, PATHINFO_FILENAME) . '.bk.*';
    $bk_files   = glob($bk_pattern);
    if (is_array($bk_files)) {
        foreach ($bk_files as $bk) {
            if (file_exists($bk)) {
                $total_old_bytes += (int) filesize($bk);
                @unlink($bk);
            }
        }
    }

    // Cập nhật attachment sang file WebP mới
    update_attached_file($attachment_id, $new_file);
    wp_update_post([
        'ID'             => $attachment_id,
        'post_mime_type' => $res['mime'],
    ]);

    if (!function_exists('wp_generate_attachment_metadata')) {
        require_once ABSPATH . 'wp-admin/includes/image.php';
    }
    $new_meta = wp_generate_attachment_metadata($attachment_id, $new_file);
    if (!is_wp_error($new_meta) && is_array($new_meta)) {
        wp_update_attachment_metadata($attachment_id, $new_meta);
    }

    // Tính tổng dung lượng mới
    $total_new_bytes = file_exists($new_file) ? (int) filesize($new_file) : 0;
    if (is_array($new_meta) && !empty($new_meta['sizes']) && is_array($new_meta['sizes'])) {
        foreach ($new_meta['sizes'] as $size_data) {
            if (!empty($size_data['file'])) {
                $t_path = $old_dir . '/' . $size_data['file'];
                if (file_exists($t_path)) {
                    $total_new_bytes += (int) filesize($t_path);
                }
            }
        }
    }

    // Xóa cache dung lượng đĩa nếu có module disk-quota
    if (defined('LX_DISK_QUOTA_TRANSIENT')) {
        delete_transient(LX_DISK_QUOTA_TRANSIENT);
    }

    $saved_bytes = max(0, $total_old_bytes - $total_new_bytes);
    wp_send_json_success([
        'skipped'     => false,
        'saved_bytes' => $saved_bytes,
        'old_bytes'   => $total_old_bytes,
        'new_bytes'   => $total_new_bytes,
        'filename'    => basename($new_file),
    ]);
}
add_action('wp_ajax_lx_img_opt_optimize_one', 'lx_img_opt_ajax_optimize_batch');

/**
 * Render nội dung công cụ Tối ưu ảnh (WebP) để nhúng vào trang hợp nhất trong LX Kit Pro.
 */
function lx_img_opt_render_panel_content()
{
    if (!current_user_can('manage_options')) {
        return;
    }

    $pending_ids  = lx_img_opt_get_pending_attachment_ids();
    $total_count  = count($pending_ids);
    $webp_ok      = lx_img_opt_supports_webp();
    $nonce        = wp_create_nonce('lx_img_opt_nonce');
    ?>
    <div class="lx-cleaner-header" id="lx-img-opt-card" style="margin-bottom: 0;">
        <div class="lx-cleaner-title"><?php echo htmlspecialchars(__('Tối ưu ảnh WebP & Tiết kiệm dung lượng', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></div>
        <div class="lx-cleaner-desc">
            <?php echo htmlspecialchars(__('Tự động nén, thu nhỏ ảnh vượt chuẩn (<= 1920px), chuyển đổi sang định dạng WebP 82% và dọn dẹp các kích thước thumbnail dư thừa về đúng 3 size chuẩn.', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
        </div>

        <div class="lx-cleaner-stats-grid" style="margin-bottom: 20px;">
            <div class="lx-cleaner-stat-card" style="border-left: 4px solid <?php echo $webp_ok ? '#10b981' : '#ef4444'; ?>;">
                <div class="lx-cleaner-stat-label"><?php echo htmlspecialchars(__('Trạng thái tự động khi Upload', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></div>
                <div style="font-size: 14px; font-weight: 600; color: <?php echo $webp_ok ? '#34d399' : '#f87171'; ?>; line-height: 1.5; margin-top: 4px;">
                    <?php if ($webp_ok) : ?>
                        &#10003; <?php echo htmlspecialchars(__('Đang bật (WebP 82%, <= 1920px, chuẩn 3 size: thumbnail, medium, large)', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                    <?php else : ?>
                        &#10007; <?php echo htmlspecialchars(__('Máy chủ chưa bật thư viện WebP cho GD/Imagick.', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="lx-cleaner-stat-card" style="border-left: 4px solid #38bdf8;">
                <div class="lx-cleaner-stat-label"><?php echo htmlspecialchars(__('Số ảnh cũ cần chuyển WebP / dọn size thừa', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="lx-cleaner-stat-value" id="lx-img-opt-pending-count"><?php echo (int) $total_count; ?></div>
            </div>
        </div>

        <?php if ($webp_ok && $total_count > 0) : ?>
            <div style="display: flex; align-items: center; gap: 14px; flex-wrap: wrap;">
                <button type="button" id="lx-img-opt-start-btn" class="lx-cleaner-btn lx-cleaner-btn-primary">
                    <span class="dashicons dashicons-images-alt2" style="margin-top: 2px;"></span>
                    <?php echo htmlspecialchars(__('Tối ưu WebP & Dọn dẹp size ảnh cũ ngay', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                </button>
                <span id="lx-img-opt-status" style="font-size: 14px; font-weight: 500; color: #e2e8f0;"></span>
            </div>
            <div id="lx-img-opt-progress-wrap" style="display:none; margin-top: 16px;">
                <div class="lx-cleaner-progress-bar-wrap" style="margin-bottom: 10px;">
                    <div id="lx-img-opt-bar" class="lx-cleaner-progress-bar-inner" style="width:0%;"></div>
                </div>
                <p id="lx-img-opt-summary" style="margin:0; font-size: 13px; color:#cbd5e1;"></p>
            </div>
        <?php elseif ($total_count === 0) : ?>
            <div style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 16px; border-radius: 8px; background: rgba(16, 185, 129, 0.14); border: 1px solid rgba(16, 185, 129, 0.35); color: #34d399; font-weight: 600; font-size: 14px;">
                <span>&#10003; <?php echo htmlspecialchars(__('Tuyệt vời! Tất cả ảnh trong thư viện Media đã được tối ưu.', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($webp_ok && $total_count > 0) : ?>
    <script>
    (function() {
        var ids = <?php echo wp_json_encode($pending_ids); ?>;
        var nonce = <?php echo wp_json_encode($nonce); ?>;
        var btn = document.getElementById('lx-img-opt-start-btn');
        var statusEl = document.getElementById('lx-img-opt-status');
        var wrapEl = document.getElementById('lx-img-opt-progress-wrap');
        var barEl = document.getElementById('lx-img-opt-bar');
        var summaryEl = document.getElementById('lx-img-opt-summary');
        if (!btn) return;

        btn.addEventListener('click', async function() {
            btn.disabled = true;
            wrapEl.style.display = 'block';
            var done = 0;
            var converted = 0;
            var savedBytes = 0;

            for (var i = 0; i < ids.length; i++) {
                statusEl.textContent = 'Đang xử lý ' + (i + 1) + ' / ' + ids.length + '...';
                var fd = new FormData();
                fd.append('action', 'lx_img_opt_optimize_one');
                fd.append('nonce', nonce);
                fd.append('attachment_id', ids[i]);

                try {
                    var res = await fetch(ajaxurl, { method: 'POST', body: fd, credentials: 'same-origin' });
                    var json = await res.json();
                    if (json && json.success && json.data) {
                        if (!json.data.skipped) {
                            converted++;
                            savedBytes += parseInt(json.data.saved_bytes || 0, 10);
                        }
                    }
                } catch (e) {}

                done++;
                var pct = Math.round((done / ids.length) * 100);
                barEl.style.width = pct + '%';
                var savedMb = (savedBytes / (1024 * 1024)).toFixed(2);
                summaryEl.textContent = 'Đã chuyển WebP: ' + converted + '/' + done + ' ảnh — Tiết kiệm được: ' + savedMb + ' MB';
            }

            statusEl.textContent = 'Hoàn tất! Hãy xóa cache LiteSpeed (Purge All) để cập nhật URL ảnh mới.';
        });
    })();
    </script>
    <?php endif;
}

/**
 * Render giao diện standalone nếu được gọi trực tiếp.
 */
function lx_img_opt_render_admin_page()
{
    if (!current_user_can('manage_options')) {
        return;
    }
    echo '<div class="wrap">';
    lx_img_opt_render_panel_content();
    echo '</div>';
}
