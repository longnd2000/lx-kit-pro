<?php
/**
 * LX Kit Pro — Gợi ý nội dung Mail AI cho Contact Form 7
 *
 * Thêm nút "Tự động tạo Form Mail (Bằng AI)" phía trên khung Message Body
 * trong trang chỉnh sửa Contact Form 7 (có công tắc bật/tắt tại LX Kit Pro > Cài đặt chung).
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_CF7_AI_Mail
{
    public function __construct()
    {
        add_action('admin_footer', [$this, 'inject_admin_scripts']);
        add_action('wp_ajax_lx_cf7_generate_mail', [$this, 'ajax_generate_mail']);
    }

    /**
     * Kiểm tra tính năng gợi ý Mail AI của Contact Form 7 có đang bật không.
     *
     * @return bool
     */
    private function is_enabled()
    {
        if (function_exists('lx_kit_is_module_enabled') && !lx_kit_is_module_enabled('cf7_ai_mail')) {
            return false;
        }
        $val = get_option('options_lx_enable_cf7_ai_mail', null);
        if ($val !== null && $val !== '' && empty($val)) {
            return false;
        }
        return true;
    }

    public function inject_admin_scripts()
    {
        if (!$this->is_enabled()) {
            return;
        }

        if (!isset($_GET['page']) || $_GET['page'] !== 'wpcf7') {
            return;
        }

        $api_keys = function_exists('lx_get_gemini_api_keys') ? lx_get_gemini_api_keys() : [];
        if (empty($api_keys)) {
            $raw      = (string) get_option('options_lx_global_ai_keys', '');
            $api_keys = array_values(array_filter(array_map('trim', preg_split('/[\r\n]+/', $raw))));
        }
        if (empty($api_keys)) {
            return;
        }
        ?>
        <script>
        jQuery(document).ready(function($) {
            setTimeout(function() {
                var $mailBody = $('textarea[name="wpcf7-mail[body]"]');
                if ($mailBody.length === 0) return;

                var btnHtml = '<div style="margin-bottom: 10px;">';
                btnHtml += '<button type="button" id="lx_btn_cf7_ai" class="button button-primary button-large" style="background:#2ecc71; border-color:#27ae60; color:#fff;">✨ <?php echo esc_js(__('Tự động tạo Form Mail (Bằng AI)', 'lx-landing')); ?></button>';
                btnHtml += '<span id="lx_cf7_ai_status" style="margin-left: 10px; font-style: italic; color: #666;"></span>';
                btnHtml += '</div>';

                $mailBody.before(btnHtml);

                $('#lx_btn_cf7_ai').on('click', function(e) {
                    e.preventDefault();

                    var $btn      = $(this);
                    var formTitle = $('#title').val() || 'Form liên hệ';

                    var tags = [];
                    $('#mail-panel .mailtag').each(function() {
                        var tagText = $(this).text().trim();
                        if (tagText && tagText.indexOf('[') === 0) {
                            tags.push(tagText);
                        }
                    });

                    if (tags.length === 0) {
                        alert('<?php echo esc_js(__('Không tìm thấy trường dữ liệu (mail-tags) nào. Hãy tạo các trường ở tab Form trước!', 'lx-landing')); ?>');
                        return;
                    }

                    $btn.attr('disabled', true).text('⏳ <?php echo esc_js(__('Đang nhờ AI soạn thảo (Tự động thử lại nếu lỗi)...', 'lx-landing')); ?>');
                    $('#lx_cf7_ai_status').text('<?php echo esc_js(__('Vui lòng đợi...', 'lx-landing')); ?>');

                    function doGenerate() {
                        $.ajax({
                            url: ajaxurl,
                            type: 'POST',
                            data: {
                                action: 'lx_cf7_generate_mail',
                                nonce: '<?php echo wp_create_nonce('lx_cf7_ai_nonce'); ?>',
                                title: formTitle,
                                tags: JSON.stringify(tags)
                            },
                            success: function(response) {
                                if (response && response.success) {
                                    $btn.attr('disabled', false).text('✨ <?php echo esc_js(__('Tự động tạo Form Mail (Bằng AI)', 'lx-landing')); ?>');
                                    $('#lx_cf7_ai_status').html('<span style="color:green;">✅ <?php echo esc_js(__('Đã tạo thành công!', 'lx-landing')); ?></span>');
                                    $mailBody.val(response.data);
                                    $('input[name="wpcf7-mail[use_html]"]').prop('checked', false);
                                    setTimeout(function() { $('#lx_cf7_ai_status').empty(); }, 3000);
                                } else {
                                    setTimeout(doGenerate, 2000);
                                }
                            },
                            error: function() {
                                setTimeout(doGenerate, 2000);
                            }
                        });
                    }

                    doGenerate();
                });
            }, 1000);
        });
        </script>
        <?php
    }

    public function ajax_generate_mail()
    {
        check_ajax_referer('lx_cf7_ai_nonce', 'nonce');

        if (!current_user_can('wpcf7_edit_contact_forms') && !current_user_can('manage_options')) {
            wp_send_json_error(__('Bạn không có quyền thực hiện thao tác này.', 'lx-landing'));
        }

        if (!$this->is_enabled()) {
            wp_send_json_error(__('Tính năng Gợi ý nội dung Mail AI đang tắt trong LX Kit Pro > Cài đặt chung.', 'lx-landing'));
        }

        $title     = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';
        $tags_json = isset($_POST['tags']) ? wp_unslash($_POST['tags']) : '[]';
        $tags      = json_decode((string) $tags_json, true);

        if (empty($tags) || !is_array($tags)) {
            wp_send_json_error(__('Không có tags nào được gửi lên.', 'lx-landing'));
        }

        $api_keys = function_exists('lx_get_gemini_api_keys') ? lx_get_gemini_api_keys() : [];
        if (empty($api_keys)) {
            wp_send_json_error(__('Chưa cấu hình Gemini API Key. Hãy vào LX Kit Pro > Cài đặt chung để thêm.', 'lx-landing'));
        }

        $models    = function_exists('lx_get_gemini_models') ? lx_get_gemini_models() : [];
        $tags_list = implode(', ', $tags);

        $prompt  = "Bạn là hệ thống xử lý Contact Form 7.\n";
        $prompt .= "Người dùng vừa điền form có tên: \"{$title}\".\n";
        $prompt .= "Đây là các biến (mail-tags) có sẵn:\n{$tags_list}\n\n";
        $prompt .= "YÊU CẦU BẮT BUỘC:\n";
        $prompt .= "- Hãy tạo nội dung email thông báo cực kỳ ĐƠN GIẢN, dạng văn bản thuần túy (plain text), TUYỆT ĐỐI KHÔNG dùng bảng biểu, KHÔNG CSS, KHÔNG màu mè.\n";
        $prompt .= "- Tự suy luận ý nghĩa của từng biến để đặt nhãn tiếng Việt (vd [your-name] -> Họ và tên).\n";
        $prompt .= "- Bắt đầu bằng: \"Thông tin khách hàng đã gửi từ form {$title}:\"\n";
        $prompt .= "- Thêm một dòng phân cách bằng các dấu trừ (-------------------------) ở trên và dưới danh sách thông tin để admin dễ nhìn.\n";
        $prompt .= "- Mỗi trường dữ liệu nằm trên 1 dòng theo format: Nhãn tiếng Việt: [biến]. Ví dụ:\n";
        $prompt .= "-------------------------\n";
        $prompt .= "Họ và tên: [your-name]\nSố điện thoại: [your-phone]\n";
        $prompt .= "-------------------------\n\n";
        $prompt .= "- BẮT BUỘC sử dụng đầy đủ tất cả các biến đã cho.\n";
        $prompt .= "- Nhóm các trường liên quan (ví dụ: Thông tin cá nhân, Nhu cầu/Dịch vụ) lại với nhau và có thể thêm dòng phân cách (---) giữa các nhóm nếu cần.\n";
        $prompt .= "- Chỉ trả về nội dung, không bọc trong markdown, không giải thích gì thêm.";

        $gemini_result = function_exists('lx_gemini_generate_text')
            ? lx_gemini_generate_text($api_keys, [
                'contents' => [['parts' => [['text' => $prompt]]]],
            ], [
                'models'       => $models,
                'timeout'      => 30,
                'max_attempts' => 6,
            ])
            : ['success' => false, 'error' => __('Không tìm thấy hàm xử lý Gemini AI.', 'lx-landing')];

        if (empty($gemini_result['success'])) {
            $err_msg = !empty($gemini_result['error']) ? (string) $gemini_result['error'] : __('Google Gemini không trả về dữ liệu nội dung.', 'lx-landing');
            wp_send_json_error($err_msg);
        }

        $content = (string) ($gemini_result['text'] ?? '');
        $content = preg_replace('/^```(?:html|text)?\s*/i', '', $content);
        $content = preg_replace('/```\s*$/', '', $content);
        $content = trim($content);

        if ($content === '') {
            wp_send_json_error(__('Google Gemini không trả về dữ liệu nội dung.', 'lx-landing'));
        }

        wp_send_json_success($content);
    }
}

new LX_CF7_AI_Mail();
