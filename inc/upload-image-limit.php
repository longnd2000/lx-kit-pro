<?php

/**
 * Image Upload Size Limit & TinyPNG Compression Guide
 *
 * Chặn tải lên các tệp hình ảnh có dung lượng vượt quá 128 KB,
 * đồng thời hiển thị hướng dẫn nén ảnh qua https://tinypng.com/ tại giao diện Upload Media.
 *
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('LX_MAX_IMAGE_UPLOAD_KB')) {
    define('LX_MAX_IMAGE_UPLOAD_KB', 128);
}

if (!defined('LX_MAX_IMAGE_UPLOAD_BYTES')) {
    define('LX_MAX_IMAGE_UPLOAD_BYTES', LX_MAX_IMAGE_UPLOAD_KB * 1024); // 131072 bytes
}

/**
 * Kiểm tra tính năng hạn chế dung lượng ảnh tải lên có đang bật trong LX Kit Pro hay không.
 *
 * @return bool
 */
function lx_is_image_upload_limit_enabled()
{
    if (function_exists('lx_kit_is_module_enabled') && !lx_kit_is_module_enabled('upload_image_limit')) {
        return false;
    }
    $val = function_exists('get_option') ? get_option('options_lx_image_upload_limit_enabled', null) : null;
    if ($val !== null && $val !== '') {
        return ($val === '1' || $val === 1 || $val === true);
    }
    return true;
}

/**
 * Lấy giới hạn dung lượng ảnh tối đa khi upload (mặc định 128 KB = 131072 bytes).
 *
 * @return int
 */
function lx_get_max_image_upload_bytes()
{
    $limit = (int) apply_filters('lx_max_image_upload_bytes', LX_MAX_IMAGE_UPLOAD_BYTES);
    return $limit > 0 ? $limit : LX_MAX_IMAGE_UPLOAD_BYTES;
}

/**
 * Kiểm tra xem tệp đang tải lên có phải là tệp hình ảnh hay không (không chặn PDF/ZIP/tài liệu).
 *
 * @param array $file Mảng thông tin tệp từ $_FILES / prefilter.
 * @return bool
 */
function lx_is_image_file_upload($file)
{
    $name = isset($file['name']) ? strtolower((string) $file['name']) : '';
    $type = isset($file['type']) ? strtolower((string) $file['type']) : '';

    if ($type !== '' && strpos($type, 'image/') === 0) {
        return true;
    }

    if ($name !== '') {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $image_exts = ['jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'avif', 'svg', 'bmp', 'ico', 'heic', 'heif', 'tiff', 'tif'];
        if (in_array($ext, $image_exts, true)) {
            return true;
        }
    }

    return false;
}

/**
 * Tạo nội dung thông báo lỗi khi ảnh vượt quá 128 KB kèm hướng dẫn nén qua TinyPNG.
 *
 * @param string $filename
 * @param int    $size_bytes
 * @param int    $max_bytes
 * @return string
 */
function lx_get_image_upload_limit_error_message($filename, $size_bytes, $max_bytes)
{
    $max_kb  = (int) round($max_bytes / 1024);
    $file_kb = round($size_bytes / 1024, 1);

    $msg = __('Ảnh ', 'lx-landing');
    if ($filename !== '') {
        $msg .= '"' . $filename . '" ';
    }
    $msg .= '(' . $file_kb . ' KB) '
        . __('vượt quá giới hạn cho phép tối đa ', 'lx-landing')
        . $max_kb . ' KB. '
        . __('Vui lòng nén ảnh trước tại https://tinypng.com/ rồi tải lên lại.', 'lx-landing');

    return $msg;
}

/**
 * Chặn upload hình ảnh vượt quá 128 KB (áp dụng cho WP Media, ACF, Gutenberg, Form...).
 *
 * @param array $file
 * @return array
 */
function lx_limit_uploaded_image_size($file)
{
    if (!lx_is_image_upload_limit_enabled()) {
        return $file;
    }

    if (!is_array($file) || !empty($file['error'])) {
        return $file;
    }

    if (!lx_is_image_file_upload($file)) {
        return $file;
    }

    $max_bytes  = lx_get_max_image_upload_bytes();
    $size_bytes = isset($file['size']) ? max(0, (int) $file['size']) : 0;

    if ($size_bytes === 0 && !empty($file['tmp_name']) && file_exists($file['tmp_name'])) {
        $size_bytes = (int) filesize($file['tmp_name']);
    }

    if ($size_bytes > $max_bytes) {
        $filename      = isset($file['name']) ? (string) $file['name'] : '';
        $file['error'] = lx_get_image_upload_limit_error_message($filename, $size_bytes, $max_bytes);
    }

    return $file;
}
add_filter('wp_handle_upload_prefilter', 'lx_limit_uploaded_image_size', 5);
add_filter('wp_handle_sideload_prefilter', 'lx_limit_uploaded_image_size', 5);

/**
 * Chặn upload ảnh vượt quá 128 KB qua WordPress REST API (/wp/v2/media).
 *
 * @param mixed           $result
 * @param WP_REST_Server  $server
 * @param WP_REST_Request $request
 * @return mixed
 */
function lx_limit_rest_uploaded_image_size($result, $server, $request)
{
    if (!lx_is_image_upload_limit_enabled()) {
        return $result;
    }

    if (!is_object($request) || !method_exists($request, 'get_method') || !method_exists($request, 'get_route')) {
        return $result;
    }

    if ($request->get_method() !== 'POST' || strpos((string) $request->get_route(), '/wp/v2/media') === false) {
        return $result;
    }

    $max_bytes = lx_get_max_image_upload_bytes();
    $files     = $request->get_file_params();

    if (!empty($files) && is_array($files)) {
        foreach ($files as $file) {
            if (!is_array($file) || !lx_is_image_file_upload($file)) {
                continue;
            }
            $size_bytes = isset($file['size']) ? max(0, (int) $file['size']) : 0;
            if ($size_bytes === 0 && !empty($file['tmp_name']) && file_exists($file['tmp_name'])) {
                $size_bytes = (int) filesize($file['tmp_name']);
            }
            if ($size_bytes > $max_bytes) {
                $filename = isset($file['name']) ? (string) $file['name'] : '';
                return new WP_Error(
                    'lx_image_size_exceeded',
                    lx_get_image_upload_limit_error_message($filename, $size_bytes, $max_bytes),
                    ['status' => 400]
                );
            }
        }
    }

    // Trường hợp tải lên dạng raw binary qua header Content-Disposition + Content-Type
    $content_type = strtolower((string) $request->get_header('content-type'));
    if ($content_type !== '' && strpos($content_type, 'image/') === 0) {
        $body = $request->get_body();
        $size_bytes = is_string($body) ? strlen($body) : 0;
        if ($size_bytes > $max_bytes) {
            return new WP_Error(
                'lx_image_size_exceeded',
                lx_get_image_upload_limit_error_message('', $size_bytes, $max_bytes),
                ['status' => 400]
            );
        }
    }

    return $result;
}
add_filter('rest_pre_dispatch', 'lx_limit_rest_uploaded_image_size', 15, 3);

/**
 * CSS cho khung hướng dẫn nén ảnh TinyPNG trong trình upload Media Admin.
 */
function lx_render_image_limit_admin_styles()
{
    if (!is_admin() || !current_user_can('upload_files') || !lx_is_image_upload_limit_enabled()) {
        return;
    }
?>
    <style id="lx-image-upload-limit-styles">
        .lx-img-limit-banner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            background: #f0f9ff;
            border: 1px solid #bae6fd;
            border-left: 4px solid #0284c7;
            border-radius: 6px;
            padding: 10px 14px;
            margin: 10px 0 14px 0;
            font-size: 13px;
            line-height: 1.5;
            color: #0c4a6e;
            text-align: left;
        }

        .lx-img-limit-banner-text {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            flex: 1 1 280px;
        }

        .lx-img-limit-banner-text .dashicons {
            color: #0284c7;
            font-size: 18px;
            width: 18px;
            height: 18px;
            margin-top: 2px;
            flex-shrink: 0;
        }

        .lx-img-limit-tinypng-btn {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: #0284c7;
            color: #ffffff !important;
            text-decoration: none !important;
            padding: 6px 12px;
            border-radius: 5px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
            flex-shrink: 0;
        }

        .lx-img-limit-tinypng-btn:hover {
            background: #0369a1;
            color: #ffffff !important;
        }

        .lx-img-limit-tinypng-btn .dashicons {
            font-size: 14px;
            width: 14px;
            height: 14px;
            line-height: 14px;
        }

        .lx-img-limit-inline-link {
            display: inline-block;
            margin-top: 4px;
            color: #0284c7;
            font-weight: 600;
            text-decoration: underline;
        }
    </style>
<?php
}
add_action('admin_head', 'lx_render_image_limit_admin_styles', 99);

/**
 * Hiển thị hướng dẫn nén ảnh qua https://tinypng.com/ trên trang thêm Media (media-new.php / upload.php).
 */
function lx_render_image_limit_pre_upload_notice()
{
    if (!is_admin() || !current_user_can('upload_files') || !lx_is_image_upload_limit_enabled()) {
        return;
    }

    $max_kb = (int) round(lx_get_max_image_upload_bytes() / 1024);
?>
    <div class="lx-img-limit-banner" id="lx-img-limit-static-guide">
        <div class="lx-img-limit-banner-text">
            <span class="dashicons dashicons-images-alt2"></span>
            <div>
                <strong><?php echo htmlspecialchars(__('Quy định dung lượng ảnh: Tối đa ', 'lx-landing') . $max_kb . __(' KB / ảnh.', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></strong>
                <?php echo htmlspecialchars(__('Để website tải nhanh và tiết kiệm dung lượng lưu trữ, vui lòng nén ảnh qua TinyPNG trước khi tải lên.', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
            </div>
        </div>
        <a href="https://tinypng.com/" target="_blank" rel="noopener noreferrer" class="lx-img-limit-tinypng-btn">
            <?php echo htmlspecialchars(__('Nén ảnh tại TinyPNG.com', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
            <span class="dashicons dashicons-external"></span>
        </a>
    </div>
<?php
}
add_action('pre-upload-ui', 'lx_render_image_limit_pre_upload_notice', 5);

/**
 * Tự động chèn hướng dẫn TinyPNG vào popup Media Modal (ACF, Gutenberg, WooCommerce...) và gắn link bấm vào thông báo lỗi.
 */
function lx_render_image_limit_admin_scripts()
{
    if (!is_admin() || !current_user_can('upload_files') || !lx_is_image_upload_limit_enabled()) {
        return;
    }

    $max_kb     = (int) round(lx_get_max_image_upload_bytes() / 1024);
    $title_text = __('Quy định dung lượng ảnh: Tối đa ', 'lx-landing') . $max_kb . ' KB / ảnh.';
    $desc_text  = __('Vui lòng nén ảnh qua TinyPNG trước khi tải lên để đảm bảo tốc độ và không bị chặn.', 'lx-landing');
    $btn_text   = __('Nén ảnh tại TinyPNG.com', 'lx-landing');
?>
    <script>
        (function($) {
            var guideData = {
                title: <?php echo json_encode($title_text); ?>,
                desc: <?php echo json_encode($desc_text); ?>,
                btn: <?php echo json_encode($btn_text); ?>
            };

            function createGuideBanner() {
                var $wrap = $('<div class="lx-img-limit-banner lx-img-limit-modal-guide"></div>');
                var $left = $('<div class="lx-img-limit-banner-text"><span class="dashicons dashicons-images-alt2"></span><div><strong></strong> <span></span></div></div>');
                $left.find('strong').text(guideData.title);
                $left.find('span:last').text(guideData.desc);

                var $btn = $('<a href="https://tinypng.com/" target="_blank" rel="noopener noreferrer" class="lx-img-limit-tinypng-btn"><span></span><span class="dashicons dashicons-external"></span></a>');
                $btn.find('span:first').text(guideData.btn);

                $wrap.append($left).append($btn);
                return $wrap;
            }

            function attachModalGuide($container) {
                if (!$container || !$container.length) return;
                if ($container.find('.lx-img-limit-banner').length === 0 && $container.closest('#plupload-upload-ui').find('#lx-img-limit-static-guide').length === 0) {
                    $container.prepend(createGuideBanner());
                }
            }

            function linkifyTinyPngErrors($root) {
                $root.find('.error-div, .upload-error-message, .media-uploader-status .upload-error').each(function() {
                    var $el = $(this);
                    if ($el.data('lxTinypngLinked')) return;
                    var txt = $el.text() || '';
                    if (txt.indexOf('tinypng.com') !== -1) {
                        $el.data('lxTinypngLinked', true);
                        $el.append('<div><a href="https://tinypng.com/" target="_blank" rel="noopener noreferrer" class="lx-img-limit-inline-link">' + guideData.btn + ' &rarr;</a></div>');
                    }
                });
            }

            $(document).ready(function() {
                $('.media-frame .uploader-inline').each(function() {
                    attachModalGuide($(this));
                });

                if (typeof MutationObserver !== 'undefined') {
                    var observer = new MutationObserver(function(mutations) {
                        mutations.forEach(function(m) {
                            if (!m.addedNodes) return;
                            m.addedNodes.forEach(function(node) {
                                if (node.nodeType !== 1) return;
                                var $node = $(node);
                                if ($node.hasClass('uploader-inline')) {
                                    attachModalGuide($node);
                                } else {
                                    $node.find('.uploader-inline').each(function() {
                                        attachModalGuide($(this));
                                    });
                                }
                                linkifyTinyPngErrors($node.parent());
                            });
                        });
                    });
                    observer.observe(document.body, {
                        childList: true,
                        subtree: true
                    });
                }
            });
        })(jQuery);
    </script>
<?php
}
add_action('admin_footer', 'lx_render_image_limit_admin_scripts', 99);
