<?php
/**
 * LX Woo AI Cart Assistant (Giỏ hàng AI)
 *
 * Cho phép khách hàng dán mô tả nhu cầu / danh sách mong muốn vào hộp chat,
 * AI tự động phân tích và gợi ý sản phẩm WooCommerce phù hợp kèm nút
 * thêm trực tiếp vào giỏ hàng thật (hỗ trợ cả sản phẩm đơn giản & biến thể).
 *
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Lấy tùy chọn cấu hình Giỏ hàng AI từ LX Woo Settings.
 *
 * @param string $field_name Tên field ACF.
 * @param mixed  $default    Giá trị mặc định.
 * @return mixed
 */
function lx_ai_cart_get_opt($field_name, $default = null)
{
    if (function_exists('lx_kit_get_field')) {
        $val = lx_kit_get_field($field_name, 'option');
        if ($val !== null && $val !== '' && $val !== []) {
            return $val;
        }
        if ($val === false || $val === 0 || $val === '0') {
            return false;
        }
    }

    return $default;
}

/**
 * Kiểm tra Giỏ hàng AI có được phép hoạt động ở Frontend hay không.
 *
 * @return bool
 */
function lx_ai_cart_is_available()
{
    if (!class_exists('WooCommerce')) {
        return false;
    }

    if (!(bool) lx_ai_cart_get_opt('lx_woo_ai_cart_enable', false)) {
        return false;
    }

    $site_mode = get_option('options_lx_woo_site_mode', 'b2c');
    if (in_array($site_mode, ['cf7', 'not_declared_bct'], true)) {
        return false;
    }

    return true;
}

/**
 * Xóa cache danh mục sản phẩm cho Giỏ hàng AI khi sản phẩm thay đổi.
 */
function lx_ai_cart_clear_catalog_cache($post_id = 0)
{
    if ($post_id && get_post_type($post_id) !== 'product') {
        return;
    }

    global $wpdb;
    if (!isset($wpdb)) {
        return;
    }

    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_lx_ai_cart_catalog_%' OR option_name LIKE '_transient_timeout_lx_ai_cart_catalog_%'");
    delete_option('options_lx_woo_ai_cart_knowledge_text');
}
add_action('save_post_product', 'lx_ai_cart_clear_catalog_cache');
add_action('woocommerce_update_product', 'lx_ai_cart_clear_catalog_cache');
add_action('woocommerce_product_set_stock_status', 'lx_ai_cart_clear_catalog_cache');
add_action('transition_post_status', function ($new_status, $old_status, $post) {
    if ($post && $post->post_type === 'product' && $new_status !== $old_status) {
        lx_ai_cart_clear_catalog_cache($post->ID);
    }
}, 10, 3);
add_action('before_delete_post', 'lx_ai_cart_clear_catalog_cache');

/**
 * Xây dựng dữ liệu danh mục sản phẩm gọn nhẹ (có cache transient) để gửi cho AI.
 *
 * @return array
 */
function lx_ai_cart_get_full_catalog_index()
{
    $lang = function_exists('pll_current_language') ? (string) pll_current_language() : 'default';
    $cache_key = 'lx_ai_cart_catalog_v2_' . sanitize_key($lang);
    $cached = get_transient($cache_key);
    if (is_array($cached)) {
        return $cached;
    }

    $query_args = [
        'post_type'      => 'product',
        'post_status'    => 'publish',
        'posts_per_page' => 250,
        'orderby'        => 'menu_order date',
        'order'          => 'DESC',
        'fields'         => 'ids',
        'no_found_rows'  => true,
    ];

    if (function_exists('pll_current_language') && $lang !== '' && $lang !== 'default') {
        $query_args['lang'] = $lang;
    }

    $product_ids = get_posts($query_args);
    $catalog = [];

    if (!empty($product_ids)) {
        foreach ($product_ids as $pid) {
            $product = wc_get_product($pid);
            if (!$product) {
                continue;
            }
            if ($product->get_catalog_visibility() === 'hidden') {
                continue;
            }
            if (!$product->is_in_stock()) {
                continue;
            }

            $price_raw = (float) $product->get_price();
            $sku = (string) $product->get_sku();

            $cats = wp_get_post_terms($pid, 'product_cat', ['fields' => 'names']);
            $cat_str = (!is_wp_error($cats) && !empty($cats)) ? implode(', ', array_slice($cats, 0, 4)) : '';

            $tags = wp_get_post_terms($pid, 'product_tag', ['fields' => 'names']);
            $tag_str = (!is_wp_error($tags) && !empty($tags)) ? implode(', ', array_slice($tags, 0, 4)) : '';

            $attr_parts = [];
            $attributes = $product->get_attributes();
            if (!empty($attributes)) {
                foreach ($attributes as $attr) {
                    if (!is_object($attr)) {
                        continue;
                    }
                    $attr_label = wc_attribute_label($attr->get_name(), $product);
                    if ($attr->is_taxonomy()) {
                        $terms = wc_get_product_terms($pid, $attr->get_name(), ['fields' => 'names']);
                        if (!empty($terms)) {
                            $attr_parts[] = $attr_label . ': ' . implode('/', array_slice($terms, 0, 5));
                        }
                    } else {
                        $opts = $attr->get_options();
                        if (!empty($opts)) {
                            $attr_parts[] = $attr_label . ': ' . implode('/', array_slice($opts, 0, 5));
                        }
                    }
                    if (count($attr_parts) >= 3) {
                        break;
                    }
                }
            }

            $short_raw = $product->get_short_description();
            if ($short_raw === '') {
                $short_raw = $product->get_description();
            }
            $short_clean = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $short_raw)));
            if (mb_strlen($short_clean, 'UTF-8') > 110) {
                $short_clean = mb_substr($short_clean, 0, 110, 'UTF-8') . '...';
            }

            $entry = [
                'id'    => (int) $pid,
                'name'  => $product->get_name(),
                'price' => $price_raw,
                'type'  => $product->get_type(),
            ];
            if ($sku !== '') {
                $entry['sku'] = $sku;
            }
            if ($cat_str !== '') {
                $entry['cats'] = $cat_str;
            }
            if ($tag_str !== '') {
                $entry['tags'] = $tag_str;
            }
            if (!empty($attr_parts)) {
                $entry['attrs'] = implode('; ', $attr_parts);
            }
            if ($short_clean !== '') {
                $entry['desc'] = $short_clean;
            }

            $catalog[] = $entry;
        }
    }

    set_transient($cache_key, $catalog, 300);

    return $catalog;
}

/**
 * Quét toàn bộ sản phẩm đang bán (ID, Tên, Giá, Danh mục, Mô tả ngắn)
 * và lưu thành Kiến thức Sản phẩm cho AI trong LX Woo Settings.
 *
 * @return array
 */
function lx_ai_cart_build_and_save_knowledge()
{
    lx_ai_cart_clear_catalog_cache();
    $catalog = lx_ai_cart_get_full_catalog_index();

    $lines = [];
    foreach ($catalog as $item) {
        $parts = [
            '[ID: ' . (int) $item['id'] . ']',
            'Tên: ' . $item['name'],
        ];
        if (!empty($item['price']) && (float) $item['price'] > 0) {
            $parts[] = 'Giá: ' . number_format((float) $item['price'], 0, '', '') . 'đ';
        }
        if (!empty($item['cats'])) {
            $parts[] = 'Danh mục: ' . $item['cats'];
        }
        if (!empty($item['sku'])) {
            $parts[] = 'SKU: ' . $item['sku'];
        }
        if (!empty($item['desc'])) {
            $parts[] = 'Mô tả ngắn: ' . $item['desc'];
        }
        $lines[] = implode(' | ', $parts);
    }

    $knowledge_text = implode("\n", $lines);
    $time_str = function_exists('wp_date') ? wp_date('H:i d/m/Y') : date('H:i d/m/Y');

    update_option('options_lx_woo_ai_cart_knowledge_text', $knowledge_text, false);
    update_option('lx_woo_ai_cart_knowledge_meta', [
        'count'      => count($catalog),
        'updated_at' => $time_str,
    ], false);

    return [
        'count'          => count($catalog),
        'knowledge_text' => $knowledge_text,
        'updated_at'     => $time_str,
        'catalog'        => $catalog,
    ];
}

/**
 * AJAX Admin: Đồng bộ Kiến thức Sản phẩm cho Giỏ hàng AI.
 */
add_action('wp_ajax_lx_woo_ai_cart_sync_knowledge', 'lx_ai_cart_ajax_sync_knowledge');
function lx_ai_cart_ajax_sync_knowledge()
{
    check_ajax_referer('lx_woo_ai_cart_sync_nonce', 'nonce');

    if (!current_user_can('edit_theme_options')) {
        wp_send_json_error(['message' => __('Bạn không có quyền thực hiện thao tác này.', 'lx-landing')]);
    }

    if (!class_exists('WooCommerce')) {
        wp_send_json_error(['message' => __('Plugin WooCommerce chưa được kích hoạt.', 'lx-landing')]);
    }

    $result = lx_ai_cart_build_and_save_knowledge();

    wp_send_json_success([
        'count'   => $result['count'],
        'message' => __('Đã đồng bộ ', 'lx-landing') . $result['count'] . __(' sản phẩm vào kiến thức AI lúc ', 'lx-landing') . $result['updated_at'] . '.',
    ]);
}

/**
 * Lọc trước ứng viên sản phẩm phù hợp với câu hỏi nếu danh mục lớn (> 80 sản phẩm).
 *
 * @param string $user_query Câu truy vấn của khách.
 * @param int    $limit      Số ứng viên tối đa gửi cho AI.
 * @return array
 */
function lx_ai_cart_get_candidates($user_query, $limit = 80)
{
    $catalog = lx_ai_cart_get_full_catalog_index();
    if (count($catalog) <= $limit) {
        return $catalog;
    }

    $normalized_q = mb_strtolower(trim((string) $user_query), 'UTF-8');
    $tokens = array_values(array_filter(preg_split('/[\s,;.\-\/\+\(\)]+/u', $normalized_q), function ($t) {
        return mb_strlen($t, 'UTF-8') >= 2;
    }));

    $scored = [];
    foreach ($catalog as $idx => $item) {
        $haystack = mb_strtolower(
            ($item['name'] ?? '') . ' ' .
            ($item['cats'] ?? '') . ' ' .
            ($item['tags'] ?? '') . ' ' .
            ($item['attrs'] ?? '') . ' ' .
            ($item['desc'] ?? ''),
            'UTF-8'
        );

        $score = 0;
        foreach ($tokens as $tok) {
            if (strpos($haystack, $tok) !== false) {
                $score += 3;
                if (strpos(mb_strtolower($item['name'], 'UTF-8'), $tok) !== false) {
                    $score += 4;
                }
            }
        }

        // Giữ nhẹ thứ tự ưu tiên mặc định
        $scored[] = [
            'score' => $score,
            'idx'   => $idx,
            'item'  => $item,
        ];
    }

    usort($scored, function ($a, $b) {
        if ($a['score'] === $b['score']) {
            return $a['idx'] - $b['idx'];
        }
        return $b['score'] - $a['score'];
    });

    $result = [];
    foreach (array_slice($scored, 0, $limit) as $row) {
        $result[] = $row['item'];
    }

    return $result;
}

/**
 * Tìm kiếm dự phòng bằng từ khóa WooCommerce khi không có API Key hoặc Gemini quá tải.
 *
 * @param string $user_query  Nội dung khách nhập.
 * @param int    $max_results Số lượng tối đa.
 * @return array
 */
function lx_ai_cart_local_fallback_search($user_query, $max_results = 4)
{
    $catalog = lx_ai_cart_get_candidates($user_query, 30);
    $normalized_q = mb_strtolower(trim((string) $user_query), 'UTF-8');
    $tokens = array_values(array_filter(preg_split('/[\s,;.\-\/\+\(\)]+/u', $normalized_q), function ($t) {
        return mb_strlen($t, 'UTF-8') >= 2;
    }));

    $matched = [];
    foreach ($catalog as $item) {
        $haystack = mb_strtolower(
            ($item['name'] ?? '') . ' ' .
            ($item['cats'] ?? '') . ' ' .
            ($item['tags'] ?? '') . ' ' .
            ($item['desc'] ?? ''),
            'UTF-8'
        );
        $hits = 0;
        foreach ($tokens as $tok) {
            if (strpos($haystack, $tok) !== false) {
                $hits++;
            }
        }
        if ($hits > 0) {
            $matched[] = [
                'product_id' => $item['id'],
                'quantity'   => 1,
                'reason'     => __('Phù hợp với từ khóa bạn đang tìm.', 'lx-landing'),
                '_hits'      => $hits,
            ];
        }
    }

    usort($matched, function ($a, $b) {
        return $b['_hits'] - $a['_hits'];
    });

    $items = array_slice($matched, 0, $max_results);
    if (empty($items) && !empty($catalog)) {
        foreach (array_slice($catalog, 0, min(3, $max_results)) as $item) {
            $items[] = [
                'product_id' => $item['id'],
                'quantity'   => 1,
                'reason'     => __('Sản phẩm nổi bật gợi ý cho bạn.', 'lx-landing'),
            ];
        }
        $reply = __('Tôi chưa tìm thấy sản phẩm khớp chính xác 100%, bạn tham khảo qua một vài sản phẩm nổi bật bên dưới nhé:', 'lx-landing');
    } elseif (!empty($items)) {
        $reply = __('Dưới đây là các sản phẩm phù hợp nhất với nhu cầu của bạn:', 'lx-landing');
    } else {
        $reply = __('Hiện cửa hàng chưa có sản phẩm nào phù hợp. Bạn thử mô tả chi tiết hơn nhé!', 'lx-landing');
    }

    return [
        'reply' => $reply,
        'items' => $items,
    ];
}

/**
 * Chuẩn hóa thông tin sản phẩm WooCommerce trả về Frontend (hỗ trợ cả sản phẩm đơn giản & biến thể).
 *
 * @param int    $product_id ID sản phẩm.
 * @param int    $quantity   Số lượng gợi ý.
 * @param string $reason     Lý do AI gợi ý.
 * @return array|null
 */
function lx_ai_cart_format_product_item($product_id, $quantity = 1, $reason = '')
{
    $product = wc_get_product($product_id);
    if (!$product || $product->get_status() !== 'publish' || !$product->is_visible()) {
        return null;
    }

    $qty = max(1, min(99, (int) $quantity));
    $image_id = $product->get_image_id();
    $image_url = $image_id ? wp_get_attachment_image_url($image_id, 'woocommerce_thumbnail') : '';
    if (!$image_url) {
        $image_url = wc_placeholder_img_src('woocommerce_thumbnail');
    }

    $currency_symbol = function_exists('get_woocommerce_currency_symbol')
        ? html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8')
        : '₫';

    $price_num = (float) $product->get_price();
    $price_formatted = $price_num > 0
        ? number_format($price_num, 0, ',', '.') . ' ' . $currency_symbol
        : __('Liên hệ', 'lx-landing');

    $is_variable = $product->is_type('variable');
    $is_simple   = $product->is_type('simple');
    $can_direct  = $is_simple && $product->is_purchasable() && $product->is_in_stock() && $price_num > 0;

    $variations_data = [];
    if ($is_variable && $product->is_purchasable() && $product->is_in_stock()) {
        $available_vars = $product->get_available_variations();
        foreach (array_slice($available_vars, 0, 25) as $var) {
            if (empty($var['variation_id']) || empty($var['is_in_stock']) || empty($var['is_purchasable'])) {
                continue;
            }
            $label_parts = [];
            if (!empty($var['attributes']) && is_array($var['attributes'])) {
                foreach ($var['attributes'] as $attr_key => $attr_val) {
                    if ($attr_val === '') {
                        continue;
                    }
                    $tax_name = str_replace('attribute_', '', $attr_key);
                    if (taxonomy_exists($tax_name)) {
                        $term = get_term_by('slug', $attr_val, $tax_name);
                        $label_parts[] = $term ? $term->name : $attr_val;
                    } else {
                        $label_parts[] = $attr_val;
                    }
                }
            }
            $var_price = isset($var['display_price']) ? (float) $var['display_price'] : $price_num;
            $variations_data[] = [
                'variation_id' => (int) $var['variation_id'],
                'label'        => !empty($label_parts) ? implode(' / ', $label_parts) : ('#' . (int) $var['variation_id']),
                'price_text'   => $var_price > 0 ? (number_format($var_price, 0, ',', '.') . ' ' . $currency_symbol) : $price_formatted,
                'attributes'   => !empty($var['attributes']) ? $var['attributes'] : [],
            ];
        }
        if (!empty($variations_data)) {
            $can_direct = true;
            $price_formatted = $variations_data[0]['price_text'];
        }
    }

    return [
        'id'           => (int) $product->get_id(),
        'name'         => $product->get_name(),
        'permalink'    => $product->get_permalink(),
        'image'        => $image_url,
        'price_text'   => $price_formatted,
        'type'         => $product->get_type(),
        'quantity'     => $qty,
        'reason'       => trim((string) $reason),
        'can_add'      => $can_direct,
        'variations'   => $variations_data,
    ];
}

/**
 * AJAX: Nhận mong muốn của khách hàng và gọi AI gợi ý sản phẩm WooCommerce.
 */
add_action('wp_ajax_lx_ai_cart_suggest', 'lx_ai_cart_ajax_suggest');
add_action('wp_ajax_nopriv_lx_ai_cart_suggest', 'lx_ai_cart_ajax_suggest');

function lx_ai_cart_ajax_suggest()
{
    if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'lx-ai-cart-nonce')) {
        wp_send_json_error(['message' => __('Phiên làm việc đã hết hạn, vui lòng tải lại trang.', 'lx-landing')]);
    }

    if (!lx_ai_cart_is_available()) {
        wp_send_json_error(['message' => __('Tính năng Giỏ hàng AI hiện đang tạm tắt.', 'lx-landing')]);
    }

    $user_message = isset($_POST['message']) ? sanitize_textarea_field(wp_unslash($_POST['message'])) : '';
    $user_message = trim($user_message);
    if ($user_message === '') {
        wp_send_json_error(['message' => __('Vui lòng nhập mong muốn hoặc sản phẩm bạn đang tìm.', 'lx-landing')]);
    }

    $history_raw = isset($_POST['history']) ? wp_unslash($_POST['history']) : '[]';
    $history = json_decode($history_raw, true);
    if (!is_array($history)) {
        $history = [];
    }

    $max_results = (int) lx_ai_cart_get_opt('lx_woo_ai_cart_max_results', 3);
    if ($max_results < 1) {
        $max_results = 3;
    } elseif ($max_results > 8) {
        $max_results = 8;
    }

    $candidates = lx_ai_cart_get_candidates($user_message, 120);
    $saved_knowledge = trim((string) lx_ai_cart_get_opt('lx_woo_ai_cart_knowledge_text', ''));
    if ($saved_knowledge === '' && !empty($candidates)) {
        $synced = lx_ai_cart_build_and_save_knowledge();
        $saved_knowledge = $synced['knowledge_text'];
    }

    if (empty($candidates) && $saved_knowledge === '') {
        wp_send_json_success([
            'reply' => __('Hiện tại cửa hàng chưa có sản phẩm nào đang mở bán để gợi ý.', 'lx-landing'),
            'items' => [],
        ]);
    }

    $api_keys = function_exists('lx_get_gemini_api_keys') ? lx_get_gemini_api_keys() : [];
    $ai_parsed = null;

    if (!empty($api_keys) && function_exists('lx_gemini_generate_text')) {
        $knowledge_block = $saved_knowledge !== ''
            ? $saved_knowledge
            : wp_json_encode($candidates, JSON_UNESCAPED_UNICODE);
        $currency_code = function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'VND';

        $instruction = "VAI TRÒ: Bạn là Trợ lý Giỏ hàng AI thông minh của cửa hàng WooCommerce.\n" .
            "NHIỆM VỤ: Đọc mong muốn/danh sách nhu cầu của khách hàng và đối chiếu với KIẾN THỨC SẢN PHẨM HIỆN CÓ (đơn vị tiền tệ: " . $currency_code . ") để chọn ra tối đa " . $max_results . " sản phẩm phù hợp nhất.\n" .
            "QUY TẮC BẮT BUỘC:\n" .
            "1. CHỈ sử dụng `product_id` (ID số nguyên) có thật trong KIẾN THỨC SẢN PHẨM bên dưới. Tuyệt đối KHÔNG bịa đặt ID, KHÔNG tự bịa ngành hàng hoặc nhắc tới sản phẩm không có trong danh sách.\n" .
            "2. Hiểu ngữ nghĩa và từ đồng nghĩa tiếng Việt/tiếng Anh (ví dụ: 'cà phê' khớp với Robusta, Arabica, Espresso, Pha Phin, Pour Over; 'bàn phím' khớp với Keyboard; 'chăm sóc da' khớp với Máy xông hơi mặt...).\n" .
            "3. Nếu khách nêu rõ số lượng (ví dụ: 2 cái, 3 hộp), điền đúng `quantity` tương ứng (mặc định là 1).\n" .
            "4. Nếu khách nêu ngân sách hoặc yêu cầu cụ thể (màu sắc, kích cỡ, công dụng, đối tượng), ưu tiên sản phẩm khớp nhất.\n" .
            "5. Trả về DUY NHẤT một JSON object hợp lệ (không bọc trong markdown ```json, không thêm chữ bên ngoài JSON) theo cấu trúc:\n" .
            "{\"reply\":\"Câu trả lời ngắn gọn, thân thiện bằng tiếng Việt (tối đa 2 câu).\",\"items\":[{\"product_id\":123,\"quantity\":1,\"reason\":\"Lý do ngắn gọn dưới 18 từ\"}]}\n" .
            "6. Nếu không có sản phẩm nào khớp hoàn toàn, hãy thông báo lịch sự và chỉ gợi ý danh mục/sản phẩm THỰC SỰ CÓ trong KIẾN THỨC SẢN PHẨM bên dưới.\n\n" .
            "KIẾN THỨC SẢN PHẨM HIỆN CÓ:\n" . $knowledge_block;

        $contents = [];
        $recent_history = array_slice($history, -4);
        foreach ($recent_history as $msg) {
            if (empty($msg['content'])) {
                continue;
            }
            $role = (isset($msg['role']) && $msg['role'] === 'bot') ? 'model' : 'user';
            $contents[] = [
                'role'  => $role,
                'parts' => [['text' => sanitize_textarea_field((string) $msg['content'])]],
            ];
        }
        $contents[] = [
            'role'  => 'user',
            'parts' => [['text' => $user_message]],
        ];

        $models = function_exists('lx_get_gemini_models') ? lx_get_gemini_models() : [];
        $gemini_res = lx_gemini_generate_text($api_keys, [
            'systemInstruction' => [
                'parts' => [['text' => $instruction]],
            ],
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => 0.3,
            ],
        ], [
            'models'                   => $models,
            'timeout'                  => 30,
            'max_attempts'             => 5,
            'require_global_knowledge' => false,
            'use_global_context'       => false,
        ]);

        if (!empty($gemini_res['success']) && !empty($gemini_res['text'])) {
            $raw = trim((string) $gemini_res['text']);
            $raw = preg_replace('/^```(?:json)?\s*/i', '', $raw);
            $raw = preg_replace('/\s*```$/', '', $raw);
            $decoded = json_decode($raw, true);
            if (!is_array($decoded) && preg_match('/\{[\s\S]*\}/', $raw, $matches)) {
                $decoded = json_decode($matches[0], true);
            }
            if (is_array($decoded) && isset($decoded['reply'])) {
                $ai_parsed = $decoded;
            }
        }
    }

    if ($ai_parsed === null) {
        $ai_parsed = lx_ai_cart_local_fallback_search($user_message, $max_results);
    }

    $formatted_items = [];
    $seen_ids = [];
    if (!empty($ai_parsed['items']) && is_array($ai_parsed['items'])) {
        foreach ($ai_parsed['items'] as $entry) {
            if (count($formatted_items) >= $max_results) {
                break;
            }
            $pid = isset($entry['product_id']) ? (int) $entry['product_id'] : 0;
            if ($pid <= 0 || isset($seen_ids[$pid])) {
                continue;
            }
            $qty = isset($entry['quantity']) ? (int) $entry['quantity'] : 1;
            $reason = isset($entry['reason']) ? sanitize_text_field((string) $entry['reason']) : '';
            $item_data = lx_ai_cart_format_product_item($pid, $qty, $reason);
            if ($item_data !== null) {
                $seen_ids[$pid] = true;
                $formatted_items[] = $item_data;
            }
        }
    }

    $reply_text = isset($ai_parsed['reply']) ? sanitize_textarea_field((string) $ai_parsed['reply']) : '';
    if ($reply_text === '') {
        $reply_text = !empty($formatted_items)
            ? __('Đây là những sản phẩm phù hợp nhất với nhu cầu của bạn:', 'lx-landing')
            : __('Tôi chưa tìm thấy sản phẩm khớp với mô tả. Bạn thử nhập thêm chi tiết nhé!', 'lx-landing');
    }

    wp_send_json_success([
        'reply' => $reply_text,
        'items' => $formatted_items,
    ]);
}

/**
 * AJAX: Thêm 1 hoặc nhiều sản phẩm từ Giỏ hàng AI vào giỏ WooCommerce thật.
 */
add_action('wp_ajax_lx_ai_cart_add_items', 'lx_ai_cart_ajax_add_items');
add_action('wp_ajax_nopriv_lx_ai_cart_add_items', 'lx_ai_cart_ajax_add_items');

function lx_ai_cart_ajax_add_items()
{
    if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'lx-ai-cart-nonce')) {
        wp_send_json_error(['message' => __('Xác thực thất bại, vui lòng thử lại.', 'lx-landing')]);
    }

    if (!lx_ai_cart_is_available() || !function_exists('WC') || !WC()->cart) {
        wp_send_json_error(['message' => __('Giỏ hàng hiện không khả dụng.', 'lx-landing')]);
    }

    $items_raw = isset($_POST['items']) ? wp_unslash($_POST['items']) : '[]';
    $items = is_string($items_raw) ? json_decode($items_raw, true) : $items_raw;

    if (!is_array($items) || empty($items)) {
        wp_send_json_error(['message' => __('Chưa có sản phẩm nào được chọn.', 'lx-landing')]);
    }

    $added_count = 0;
    $failed_names = [];

    foreach ($items as $req) {
        $product_id   = isset($req['product_id']) ? absint($req['product_id']) : 0;
        $variation_id = isset($req['variation_id']) ? absint($req['variation_id']) : 0;
        $quantity     = isset($req['quantity']) ? max(1, min(99, absint($req['quantity']))) : 1;

        if ($product_id <= 0) {
            continue;
        }

        $product = wc_get_product($product_id);
        if (!$product) {
            continue;
        }

        $variation_attrs = [];
        if ($variation_id > 0 && $product->is_type('variable')) {
            $var_obj = wc_get_product($variation_id);
            if ($var_obj && $var_obj->is_type('variation')) {
                $variation_attrs = $var_obj->get_variation_attributes();
            }
        }

        $passed_validation = apply_filters('woocommerce_add_to_cart_validation', true, $product_id, $quantity, $variation_id, $variation_attrs);
        if (!$passed_validation) {
            $failed_names[] = $product->get_name();
            continue;
        }

        $cart_key = WC()->cart->add_to_cart($product_id, $quantity, $variation_id, $variation_attrs);
        if ($cart_key) {
            $added_count += $quantity;
        } else {
            $failed_names[] = $product->get_name();
        }
    }

    if ($added_count === 0) {
        $err_msg = !empty($failed_names)
            ? __('Không thể thêm trực tiếp sản phẩm: ', 'lx-landing') . implode(', ', $failed_names) . __('. Vui lòng xem chi tiết sản phẩm để chọn tùy chọn bắt buộc.', 'lx-landing')
            : __('Không thể thêm sản phẩm vào giỏ hàng.', 'lx-landing');
        wp_send_json_error(['message' => $err_msg]);
    }

    WC()->cart->calculate_totals();
    $fragments = apply_filters('woocommerce_add_to_cart_fragments', []);

    wp_send_json_success([
        'added_count'   => $added_count,
        'failed_names'  => $failed_names,
        'cart_count'    => WC()->cart->get_cart_contents_count(),
        'cart_subtotal' => wp_strip_all_tags(WC()->cart->get_cart_subtotal()),
        'cart_url'      => wc_get_cart_url(),
        'checkout_url'  => wc_get_checkout_url(),
        'cart_hash'     => WC()->cart->get_cart_hash(),
        'fragments'     => $fragments,
    ]);
}

/**
 * Nạp JS cho Giỏ hàng AI ở Frontend.
 */
function lx_ai_cart_enqueue_assets()
{
    if (is_admin() || !lx_ai_cart_is_available()) {
        return;
    }

    if (function_exists('lx_kit_pro_enqueue_frontend_css')) {
        lx_kit_pro_enqueue_frontend_css();
    }

    $js_path = LX_KIT_PRO_PATH . 'assets/js/ai-cart.js';
    $js_ver  = file_exists($js_path) ? (string) filemtime($js_path) : LX_KIT_PRO_VERSION;

    wp_enqueue_script(
        'lx-ai-cart',
        LX_KIT_PRO_URL . 'assets/js/ai-cart.js',
        ['jquery'],
        $js_ver,
        true
    );

    if (!wp_script_is('lx-landing-voice-search-js', 'enqueued') && !wp_script_is('lx-kit-voice-search', 'enqueued')) {
        $voice_js_path = LX_KIT_PRO_PATH . 'assets/js/voice-search.js';
        if (file_exists($voice_js_path)) {
            wp_enqueue_script(
                'lx-kit-voice-search',
                LX_KIT_PRO_URL . 'assets/js/voice-search.js',
                ['jquery'],
                (string) filemtime($voice_js_path),
                true
            );
        }
    }

    $is_spotlight_page = (is_front_page() || is_home() || (function_exists('is_shop') && is_shop()));
    $is_checkout_flow  = (function_exists('is_cart') && is_cart()) || (function_exists('is_checkout') && is_checkout());

    wp_localize_script('lx-ai-cart', 'lx_ai_cart_vars', [
        'ajax_url'          => admin_url('admin-ajax.php'),
        'nonce'             => wp_create_nonce('lx-ai-cart-nonce'),
        'cart_url'          => function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/cart/'),
        'checkout_url'      => function_exists('wc_get_checkout_url') ? wc_get_checkout_url() : home_url('/checkout/'),
        'is_spotlight_page' => ($is_spotlight_page && !$is_checkout_flow) ? 1 : 0,
        'is_checkout_flow'  => $is_checkout_flow ? 1 : 0,
        'i18n'         => [
            'add_btn'       => __('Thêm vào giỏ', 'lx-landing'),
            'adding_btn'    => __('Đang thêm...', 'lx-landing'),
            'added_btn'     => __('Đã thêm', 'lx-landing'),
            'add_all_btn'   => __('Thêm tất cả vào giỏ', 'lx-landing'),
            'view_detail'   => __('Xem chi tiết', 'lx-landing'),
            'view_cart'     => __('Xem giỏ hàng', 'lx-landing'),
            'checkout_now'  => __('Thanh toán', 'lx-landing'),
            'error_generic' => __('Không thể kết nối máy chủ, vui lòng thử lại.', 'lx-landing'),
        ],
    ]);
}
add_action('wp_enqueue_scripts', 'lx_ai_cart_enqueue_assets', 115);

/**
 * Render HTML nút giọng nói cho Giỏ hàng AI (ưu tiên helper của theme lx-landing nếu có).
 *
 * @return string
 */
function lx_ai_cart_get_voice_button_html()
{
    if (function_exists('lx_get_voice_search_button_html')) {
        return lx_get_voice_search_button_html('lx_voice_search_btn--ai-cart');
    }

    $label = __('Tìm kiếm bằng giọng nói', 'lx-landing');

    return '<button type="button" class="lx_voice_search_btn lx_voice_search_btn--ai-cart" aria-pressed="false" aria-label="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '" title="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '">'
        . '<i class="fa-solid fa-microphone" aria-hidden="true"></i>'
        . '</button>';
}

/**
 * Render phần ruột hộp chat Giỏ hàng AI (dùng chung cho cả Floating Drawer & Shortcode).
 *
 * @param string $context 'floating' hoặc 'inline'.
 * @return string
 */
function lx_ai_cart_render_box_html($context = 'floating')
{
    $title       = (string) lx_ai_cart_get_opt('lx_woo_ai_cart_title', __('Giỏ hàng AI', 'lx-landing'));
    $welcome     = (string) lx_ai_cart_get_opt('lx_woo_ai_cart_welcome_msg', __('Xin chào! Hãy mô tả nhu cầu hoặc dán danh sách sản phẩm bạn đang tìm, tôi sẽ gợi ý đúng món phù hợp để bạn thêm vào giỏ ngay.', 'lx-landing'));
    $placeholder = (string) lx_ai_cart_get_opt('lx_woo_ai_cart_placeholder', __('Dán mong muốn của bạn (VD: Cần tìm 2 món quà tặng sinh nhật dưới 500k...)', 'lx-landing'));

    ob_start();
    ?>
    <div class="lx_ai_cart_box lx_ai_cart_box--<?php echo htmlspecialchars($context, ENT_QUOTES, 'UTF-8'); ?>" data-context="<?php echo htmlspecialchars($context, ENT_QUOTES, 'UTF-8'); ?>">
        <div class="lx_ai_cart_header">
            <div class="lx_ai_cart_header_info">
                <span class="lx_ai_cart_badge_icon"><i class="fa-solid fa-wand-magic-sparkles"></i></span>
                <div class="lx_ai_cart_header_text">
                    <h4 class="lx_ai_cart_title"><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></h4>
                    <span class="lx_ai_cart_subtitle"><?php echo htmlspecialchars(__('Tìm nhanh & thêm vào giỏ', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
            </div>
            <?php if ($context === 'floating') : ?>
                <button type="button" class="lx_ai_cart_close" aria-label="<?php echo htmlspecialchars(__('Đóng', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            <?php endif; ?>
        </div>

        <div class="lx_ai_cart_messages">
            <div class="lx_ai_cart_msg lx_ai_cart_msg--bot">
                <div class="lx_ai_cart_msg_bubble"><?php echo htmlspecialchars(trim($welcome), ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
        </div>

        <div class="lx_ai_cart_footer">
            <div class="lx_ai_cart_status_bar" style="display: none;"></div>
            <form class="lx_ai_cart_form">
                <textarea class="lx_ai_cart_input" name="lx_ai_cart_message" rows="1" placeholder="<?php echo htmlspecialchars($placeholder, ENT_QUOTES, 'UTF-8'); ?>" required></textarea>
                <?php echo lx_ai_cart_get_voice_button_html(); ?>
                <button type="submit" class="lx_ai_cart_submit" aria-label="<?php echo htmlspecialchars(__('Tìm sản phẩm', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>">
                    <i class="fa-solid fa-paper-plane"></i>
                </button>
            </form>
        </div>
        <?php if ($context === 'floating') : ?>
            <div class="lx_ai_cart_dismiss_bar">
                <label class="lx_ai_cart_dont_show">
                    <input type="checkbox" class="lx_ai_cart_dont_show_cb">
                    <span><?php echo htmlspecialchars(__('Không hiển thị lại khi vào trang', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
                </label>
                <button type="button" class="lx_ai_cart_dismiss_btn">
                    <?php echo htmlspecialchars(__('Đóng', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>
                </button>
            </div>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Shortcode [lx_ai_cart] để nhúng Giỏ hàng AI vào bất kỳ trang/block nào.
 */
add_shortcode('lx_ai_cart', 'lx_ai_cart_shortcode_handler');
function lx_ai_cart_shortcode_handler()
{
    if (!lx_ai_cart_is_available()) {
        return '';
    }

    return '<div class="lx_ai_cart_inline_wrap">' . lx_ai_cart_render_box_html('inline') . '</div>';
}

/**
 * Render nút nổi Giỏ hàng AI cố định bên phải, giữa màn hình ở wp_footer.
 */
add_action('wp_footer', 'lx_ai_cart_render_floating_widget', 35);
function lx_ai_cart_render_floating_widget()
{
    if (is_admin() || !lx_ai_cart_is_available()) {
        return;
    }

    $title       = (string) lx_ai_cart_get_opt('lx_woo_ai_cart_title', __('Giỏ hàng AI', 'lx-landing'));
    $mascot_file = LX_KIT_PRO_PATH . 'assets/images/ai-robot-mascot.png';
    $mascot_url  = file_exists($mascot_file) ? (LX_KIT_PRO_URL . 'assets/images/ai-robot-mascot.png') : '';
    ?>
    <div class="lx_ai_cart_floating_wrap" id="lxAiCartFloating">
        <div class="lx_ai_cart_backdrop" aria-hidden="true"></div>
        <button type="button" class="lx_ai_cart_fab" aria-expanded="false" aria-label="<?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?>">
            <?php if ($mascot_url !== '') : ?>
                <span class="lx_ai_cart_fab_mascot" aria-hidden="true">
                    <img src="<?php echo htmlspecialchars($mascot_url, ENT_QUOTES, 'UTF-8'); ?>" alt="">
                </span>
            <?php else : ?>
                <i class="fa-solid fa-robot" aria-hidden="true"></i>
            <?php endif; ?>
            <span class="lx_ai_cart_fab_label"><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></span>
        </button>
        <div class="lx_ai_cart_drawer" aria-hidden="true">
            <?php if ($mascot_url !== '') : ?>
                <div class="lx_ai_cart_mascot_stage" aria-hidden="true">
                    <span class="lx_ai_cart_mascot_aura"></span>
                    <span class="lx_ai_cart_sparkle is-1">✦</span>
                    <span class="lx_ai_cart_sparkle is-2">✦</span>
                    <span class="lx_ai_cart_sparkle is-3">★</span>
                    <div class="lx_ai_cart_mascot_avatar">
                        <img src="<?php echo htmlspecialchars($mascot_url, ENT_QUOTES, 'UTF-8'); ?>" alt="">
                    </div>
                    <span class="lx_ai_cart_mascot_shadow"></span>
                </div>
            <?php endif; ?>
            <?php echo lx_ai_cart_render_box_html('floating'); ?>
        </div>
    </div>
    <?php
}
