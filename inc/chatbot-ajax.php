<?php
/**
 * Trợ lý AI Tư vấn 24/7 - Tư vấn & Thu Lead qua Popup Form Contact
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('wp_ajax_lx_chatbot_send', 'lx_chatbot_ajax_handler');
add_action('wp_ajax_nopriv_lx_chatbot_send', 'lx_chatbot_ajax_handler');

/**
 * Làm sạch HTML trả về từ AI trước khi gửi ra giao diện chat.
 */
function lx_chatbot_sanitize_reply_html($html)
{
    $html = trim((string) $html);
    if ($html === '') {
        return '';
    }

    $allowed_tags = '<p><br><ul><ol><li><strong><b><em><i><a><span>';
    $clean = strip_tags($html, $allowed_tags);
    $clean = preg_replace('/\son[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean);
    $clean = preg_replace('/href\s*=\s*(["\'])\s*javascript:[^"\']*\1/i', 'href="#"', $clean);

    return trim($clean);
}

/**
 * Trích xuất JSON object từ phản hồi text của Gemini.
 */
function lx_chatbot_parse_ai_json($text)
{
    $raw = trim((string) $text);
    $raw = preg_replace('/^```(?:json)?\s*/i', '', $raw);
    $raw = preg_replace('/\s*```$/', '', $raw);

    $decoded = json_decode($raw, true);
    if (is_array($decoded) && isset($decoded['reply'])) {
        return $decoded;
    }

    $start = strpos($raw, '{');
    $end   = strrpos($raw, '}');
    if ($start !== false && $end !== false && $end > $start) {
        $slice   = substr($raw, $start, $end - $start + 1);
        $decoded = json_decode($slice, true);
        if (is_array($decoded) && isset($decoded['reply'])) {
            return $decoded;
        }
    }

    return null;
}

/**
 * Nhận diện tín hiệu thu Lead (SĐT, Email, từ khóa cần tư vấn/báo giá) từ tin nhắn khách.
 */
function lx_chatbot_detect_lead_signals($user_text)
{
    $text_lower = mb_strtolower((string) $user_text, 'UTF-8');
    $phone      = '';
    $email      = '';

    if (preg_match('/(?:\+?84|0)(?:3|5|7|8|9)[0-9\s.\-]{8,11}/', (string) $user_text, $m)) {
        $digits = preg_replace('/[^0-9]/', '', $m[0]);
        if (strpos($digits, '84') === 0 && strlen($digits) >= 11) {
            $digits = '0' . substr($digits, 2);
        }
        if (strlen($digits) >= 9 && strlen($digits) <= 11) {
            $phone = $digits;
        }
    }

    if (preg_match('/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', (string) $user_text, $em)) {
        $email = sanitize_email($em[0]);
    }

    $intent_keywords = [
        'đăng ký tư vấn',
        'tư vấn ngay',
        'tư vấn thêm',
        'tư vấn cho',
        'nhận báo giá',
        'báo giá',
        'chi phí',
        'gửi thông tin',
        'để lại thông tin',
        'liên hệ lại',
        'gọi lại',
        'hẹn lịch',
        'đặt lịch',
        'triển khai',
        'đăng ký ngay',
    ];

    $has_intent = ($phone !== '' || $email !== '');
    if (!$has_intent) {
        foreach ($intent_keywords as $kw) {
            if (mb_strpos($text_lower, $kw, 0, 'UTF-8') !== false) {
                $has_intent = true;
                break;
            }
        }
    }

    return [
        'has_intent' => $has_intent,
        'phone'      => $phone,
        'email'      => $email,
    ];
}

/**
 * AJAX: Xử lý hội thoại Trợ lý AI tư vấn 24/7 & kích hoạt Popup Form thu Lead.
 */
function lx_chatbot_ajax_handler()
{
    if (!isset($_POST['nonce']) || !wp_verify_nonce(wp_unslash($_POST['nonce']), 'lx-chatbot-nonce')) {
        wp_send_json_error(__('Xác thực thất bại.', 'lx-landing'));
    }

    $history_json = isset($_POST['history']) ? wp_unslash($_POST['history']) : '[]';
    $history      = json_decode($history_json, true);

    if (!is_array($history) || empty($history)) {
        wp_send_json_error(__('Lỗi dữ liệu tin nhắn.', 'lx-landing'));
    }

    $api_keys = function_exists('lx_get_gemini_api_keys') ? lx_get_gemini_api_keys() : [];
    if (empty($api_keys)) {
        $api_keys_raw = (string) get_option('options_lx_global_ai_keys', '');
        $api_keys     = array_values(array_filter(array_map('trim', explode("\n", $api_keys_raw))));
    }

    if (empty($api_keys)) {
        wp_send_json_error(__('Hệ thống đang quá tải hoặc chưa cấu hình API Key.', 'lx-landing'));
    }

    $system_prompt = function_exists('lx_get_global_ai_knowledge')
        ? lx_get_global_ai_knowledge()
        : trim((string) get_option('options_lx_global_ai_system_prompt', ''));

    if ($system_prompt === '') {
        wp_send_json_error(__('Hệ thống AI chưa được cấu hình Kiến thức nền. Bạn vui lòng nhắn trực tiếp qua Hotline/Zalo để được tư vấn nhanh nhất nhé!', 'lx-landing'));
    }

    $last_user_msg = '';
    for ($i = count($history) - 1; $i >= 0; $i--) {
        if (isset($history[$i]['role']) && $history[$i]['role'] === 'user' && !empty($history[$i]['content'])) {
            $last_user_msg = sanitize_textarea_field((string) $history[$i]['content']);
            break;
        }
    }

    $lead_popup_enabled = function_exists('lx_chatbot_is_lead_popup_enabled') ? lx_chatbot_is_lead_popup_enabled() : false;
    $services_items     = function_exists('lx_chatbot_get_services_context') ? lx_chatbot_get_services_context() : [];

    $services_block = '';
    if (!empty($services_items)) {
        $lines = [];
        foreach ($services_items as $srv) {
            $line = '- [' . $srv['type'] . '] ' . $srv['title'];
            if (!empty($srv['price'])) {
                $line .= ' | Giá tham khảo: ' . $srv['price'];
            }
            if (!empty($srv['summary'])) {
                $line .= ' | ' . $srv['summary'];
            }
            $lines[] = $line;
        }
        $services_block = "\n\n=== DỊCH VỤ & BẢNG GIÁ THAM KHẢO TRÊN WEBSITE ===\n" . implode("\n", $lines);
    }

    $lead_instruction = '';
    if ($lead_popup_enabled) {
        $lead_instruction =
            "4. CHỦ ĐỘNG THU LEAD & MỞ POPUP FORM GIỮA MÀN HÌNH: Khi khách hàng hỏi báo giá, cần tư vấn chuyên sâu, đặt lịch, đăng ký dịch vụ, hoặc đã cung cấp thông tin liên hệ (tên/SĐT/email), hãy đặt `show_lead_popup: true` để hệ thống chủ động mở Popup Form đăng ký tư vấn giữa màn hình, đồng thời mời khách xác nhận nhanh trên form vừa mở.\n" .
            "5. TRÍCH XUẤT THÔNG TIN KHÁCH HÀNG: Nếu trong cuộc trò chuyện khách đã nêu tên, số điện thoại, email hoặc nhu cầu cụ thể, hãy trích xuất đầy đủ vào `extracted_lead` (`name`, `phone`, `email`, `need`) để tự động điền sẵn lên Popup Form.\n" .
            "6. ĐỊNH DẠNG PHẢN HỒI BẮT BUỘC: Trả về DUY NHẤT 1 JSON object hợp lệ (KHÔNG bọc ```json, KHÔNG thêm chữ bên ngoài JSON) theo cấu trúc:\n" .
            "{\"reply\":\"Nội dung tư vấn HTML gọn đẹp (chỉ dùng <p>, <br>, <ul>, <li>, <strong>, không dùng Markdown)\",\"show_lead_popup\":false,\"extracted_lead\":{\"name\":\"\",\"phone\":\"\",\"email\":\"\",\"need\":\"\"},\"quick_replies\":[\"Gợi ý 1\",\"Gợi ý 2\"]}";
    } else {
        $lead_instruction =
            "4. MỤC TIÊU TƯ VẤN: Khi khách hàng quan tâm sâu hoặc cần báo giá, hãy mời họ liên hệ qua Hotline, Zalo hoặc Form liên hệ để được hỗ trợ nhanh nhất.\n" .
            "5. ĐỊNH DẠNG (BẮT BUỘC): Trình bày văn bản bằng mã HTML thuần (dùng <ul>, <li>, <strong>, <br>). KHÔNG dùng Markdown. KHÔNG bọc trong block code (```html).";
    }

    $sales_persona = "ĐÓNG VAI: Bạn là Trợ lý AI tư vấn 24/7 chuyên nghiệp cho website dịch vụ / doanh nghiệp (không phải website giỏ hàng).\n" .
        "NGUYÊN TẮC GIAO TIẾP (BẮT BUỘC TUÂN THỦ):\n" .
        "1. Trả lời đúng trọng tâm câu hỏi dựa trên Kiến thức nền doanh nghiệp và Dịch vụ/Bảng giá hiện có, tuyệt đối không bịa đặt thông tin không có trong dữ liệu.\n" .
        "2. Giọng điệu chuyên nghiệp, thân thiện, dạ thưa lịch sự, ngắn gọn dễ đọc.\n" .
        "3. Tư vấn giải pháp sát nhu cầu khách hàng; nếu cần khảo sát hoặc báo giá chi tiết, khéo léo dẫn dắt sang bước đăng ký tư vấn 1-1.\n" .
        $lead_instruction .
        $services_block;

    $contents = [];
    foreach ($history as $msg) {
        if (!is_array($msg) || !isset($msg['content'])) {
            continue;
        }
        $role = (isset($msg['role']) && $msg['role'] === 'bot') ? 'model' : 'user';
        $text = sanitize_textarea_field((string) $msg['content']);
        if ($text === '') {
            continue;
        }
        $contents[] = [
            'role'  => $role,
            'parts' => [['text' => $text]],
        ];
    }

    if (empty($contents)) {
        wp_send_json_error(__('Lỗi dữ liệu tin nhắn.', 'lx-landing'));
    }

    $models        = function_exists('lx_get_gemini_models') ? lx_get_gemini_models() : [];
    $gemini_result = lx_gemini_generate_text($api_keys, [
        'systemInstruction' => [
            'parts' => [['text' => $sales_persona . "\n\n" . $system_prompt]],
        ],
        'contents'          => $contents,
        'generationConfig'  => [
            'temperature' => 0.4,
        ],
    ], [
        'models'       => $models,
        'timeout'      => 30,
        'max_attempts' => 6,
    ]);

    if (empty($gemini_result['success'])) {
        wp_send_json_error(__('Dạ, hiện tại hệ thống AI đang xử lý nhiều yêu cầu nên phản hồi chậm. Bạn vui lòng bấm nút "Tư vấn ngay" hoặc nhắn qua Zalo để được hỗ trợ ngay nhé!', 'lx-landing'));
    }

    $raw_text = trim((string) $gemini_result['text']);
    $raw_text = preg_replace('/^```(?:html|json)?\s*/i', '', $raw_text);
    $raw_text = preg_replace('/\s*```$/', '', $raw_text);

    if (!$lead_popup_enabled) {
        wp_send_json_success([
            'reply'           => lx_chatbot_sanitize_reply_html($raw_text),
            'show_lead_popup' => false,
            'extracted_lead'  => [],
            'quick_replies'   => [],
        ]);
    }

    $parsed  = lx_chatbot_parse_ai_json($raw_text);
    $signals = lx_chatbot_detect_lead_signals($last_user_msg);

    if ($parsed === null) {
        wp_send_json_success([
            'reply'           => lx_chatbot_sanitize_reply_html($raw_text),
            'show_lead_popup' => $signals['has_intent'],
            'extracted_lead'  => [
                'name'  => '',
                'phone' => $signals['phone'],
                'email' => $signals['email'],
                'need'  => '',
            ],
            'quick_replies'   => [],
        ]);
    }

    $reply_html = lx_chatbot_sanitize_reply_html(isset($parsed['reply']) ? $parsed['reply'] : '');
    if ($reply_html === '') {
        $reply_html = __('Dạ, tôi đã ghi nhận nhu cầu của bạn. Mời bạn hoàn tất nhanh thông tin trên popup để chuyên viên liên hệ tư vấn chi tiết nhé!', 'lx-landing');
    }

    $lead_raw       = (isset($parsed['extracted_lead']) && is_array($parsed['extracted_lead'])) ? $parsed['extracted_lead'] : [];
    $extracted_lead = [
        'name'  => isset($lead_raw['name']) ? sanitize_text_field((string) $lead_raw['name']) : '',
        'phone' => isset($lead_raw['phone']) ? sanitize_text_field((string) $lead_raw['phone']) : '',
        'email' => isset($lead_raw['email']) ? sanitize_email((string) $lead_raw['email']) : '',
        'need'  => isset($lead_raw['need']) ? sanitize_textarea_field((string) $lead_raw['need']) : '',
    ];

    if ($extracted_lead['phone'] === '' && $signals['phone'] !== '') {
        $extracted_lead['phone'] = $signals['phone'];
    }
    if ($extracted_lead['email'] === '' && $signals['email'] !== '') {
        $extracted_lead['email'] = $signals['email'];
    }

    $show_lead_popup = !empty($parsed['show_lead_popup']) || $signals['has_intent'] || ($extracted_lead['phone'] !== '') || ($extracted_lead['email'] !== '');

    $quick_replies = [];
    if (!empty($parsed['quick_replies']) && is_array($parsed['quick_replies'])) {
        foreach ($parsed['quick_replies'] as $qr) {
            $qr_text = trim(sanitize_text_field((string) $qr));
            if ($qr_text !== '') {
                $quick_replies[] = $qr_text;
            }
            if (count($quick_replies) >= 3) {
                break;
            }
        }
    }

    wp_send_json_success([
        'reply'           => $reply_html,
        'show_lead_popup' => (bool) $show_lead_popup,
        'extracted_lead'  => $extracted_lead,
        'quick_replies'   => $quick_replies,
    ]);
}
