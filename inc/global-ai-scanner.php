<?php
/**
 * Global AI Knowledge Scanner
 *
 * Gom dữ liệu thực tế trên toàn website (Thông tin doanh nghiệp, Trang & Flex Modules,
 * Sản phẩm WooCommerce, Dịch vụ/Bảng giá/FAQ/Chi nhánh CPT, Bài viết & Menu),
 * sau đó gửi qua AI lọc 1 lượt để chắt lọc thành Kiến thức nền cốt lõi (System Prompt)
 * dùng chung cho toàn bộ AI trong hệ thống.
 *
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Trích xuất đệ quy văn bản có nghĩa từ dữ liệu ACF (Flex Module Builder / Meta).
 * Bỏ qua URL, mã màu hex, tên style kỹ thuật, shortcode và ID ảnh.
 *
 * @param mixed $data      Dữ liệu cần trích xuất.
 * @param array $collected Mảng tích lũy chuỗi văn bản.
 * @param int   $depth     Độ sâu hiện tại.
 */
function lx_global_ai_extract_text_recursive($data, &$collected, $depth = 0)
{
    if ($depth > 6 || count($collected) > 250) {
        return;
    }

    if (is_array($data)) {
        $skip_keys = [
            'acf_fc_layout', 'style', 'enabled', 'section_id', 'bg_color', 'text_color',
            'image', 'avatar', 'gallery', 'icon', 'shortcode', 'cf7_shortcode', 'target',
            'url', 'video_url', 'map_embed', 'button_style', 'columns', 'layout',
        ];
        foreach ($data as $key => $val) {
            if (is_string($key) && in_array($key, $skip_keys, true)) {
                continue;
            }
            lx_global_ai_extract_text_recursive($val, $collected, $depth + 1);
        }
        return;
    }

    if (!is_string($data) && !is_numeric($data)) {
        return;
    }

    if (is_numeric($data)) {
        return;
    }

    $text = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $data)));
    if ($text === '' || mb_strlen($text, 'UTF-8') < 4) {
        return;
    }

    // Bỏ qua URL, hex color, style slug, fa-icon class, shortcode
    if (
        preg_match('/^(https?:\/\/|#|fa[srb]?\s|style-\d+|\[.+\]$)/i', $text) ||
        preg_match('/^[a-z0-9_\-]+$/i', $text)
    ) {
        return;
    }

    if (mb_strlen($text, 'UTF-8') > 260) {
        $text = mb_substr($text, 0, 260, 'UTF-8') . '...';
    }

    if (!in_array($text, $collected, true)) {
        $collected[] = $text;
    }
}

/**
 * Thu thập dữ liệu thô toàn website theo từng nhóm nguồn tin cậy.
 *
 * @return array{raw_text:string,stats:array}
 */
function lx_global_ai_collect_site_data()
{
    $sections = [];
    $stats = [
        'pages'    => 0,
        'products' => 0,
        'cpts'     => 0,
        'posts'    => 0,
    ];

    $lang = function_exists('pll_current_language') ? (string) pll_current_language() : '';

    // 1. Thông tin Website & Doanh nghiệp
    $site_lines = [];
    $site_name = trim((string) get_bloginfo('name'));
    $site_desc = trim((string) get_bloginfo('description'));
    if ($site_name !== '') {
        $site_lines[] = '- Tên website: ' . $site_name;
    }
    if ($site_desc !== '') {
        $site_lines[] = '- Mô tả website (Tagline): ' . $site_desc;
    }
    if (function_exists('lx_get_company_info')) {
        $company = lx_get_company_info();
        $company_map = [
            'Tên doanh nghiệp' => $company['name'] ?? '',
            'Slogan'           => $company['slogan'] ?? '',
            'Hotline'          => $company['hotline'] ?? '',
            'Email'            => $company['email'] ?? '',
            'Địa chỉ'          => $company['address'] ?? '',
            'Giờ mở cửa'       => $company['hours'] ?? '',
            'Giới thiệu ngắn'  => $company['description'] ?? '',
        ];
        foreach ($company_map as $label => $val) {
            $clean = trim(wp_strip_all_tags((string) $val));
            if ($clean !== '') {
                $site_lines[] = '- ' . $label . ': ' . $clean;
            }
        }
    }
    if (!empty($site_lines)) {
        $sections[] = "[THÔNG TIN DOANH NGHIỆP & WEBSITE]\n" . implode("\n", $site_lines);
    }

    // 2. Menu điều hướng chính
    $menus = wp_get_nav_menus();
    if (!empty($menus) && !is_wp_error($menus)) {
        $menu_items = wp_get_nav_menu_items($menus[0]->term_id);
        if (!empty($menu_items)) {
            $labels = [];
            foreach ($menu_items as $m_item) {
                if (!empty($m_item->title)) {
                    $labels[] = trim(wp_strip_all_tags($m_item->title));
                }
                if (count($labels) >= 25) {
                    break;
                }
            }
            if (!empty($labels)) {
                $sections[] = "[CẤU TRÚC MENU CHÍNH]\n" . implode(' | ', array_unique($labels));
            }
        }
    }

    // 3. Các Trang (ưu tiên Trang chủ trước) + Flex Module Builder
    $front_id = (int) get_option('page_on_front');
    $page_args = [
        'post_type'      => 'page',
        'post_status'    => 'publish',
        'posts_per_page' => 15,
        'orderby'        => 'menu_order date',
        'order'          => 'ASC',
    ];
    if ($lang !== '') {
        $page_args['lang'] = $lang;
    }
    $pages = get_posts($page_args);
    if ($front_id > 0 && !empty($pages)) {
        usort($pages, function ($a, $b) use ($front_id) {
            if ((int) $a->ID === $front_id) {
                return -1;
            }
            if ((int) $b->ID === $front_id) {
                return 1;
            }
            return 0;
        });
    }

    $page_blocks = [];
    foreach ($pages as $page) {
        $slug = (string) $page->post_name;
        if (in_array($slug, ['cart', 'gio-hang', 'checkout', 'thanh-toan', 'my-account', 'tai-khoan'], true)) {
            continue;
        }
        $stats['pages']++;
        $texts = [];
        $content_clean = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags(strip_shortcodes((string) $page->post_content))));
        if ($content_clean !== '') {
            if (mb_strlen($content_clean, 'UTF-8') > 600) {
                $content_clean = mb_substr($content_clean, 0, 600, 'UTF-8') . '...';
            }
            $texts[] = $content_clean;
        }
        if (function_exists('lx_kit_get_field')) {
            $flex_data = lx_kit_get_field('lx_flex_sections', $page->ID);
            if (!empty($flex_data)) {
                lx_global_ai_extract_text_recursive($flex_data, $texts);
            }
        }
        if (!empty($texts)) {
            $prefix = ((int) $page->ID === $front_id) ? '[Trang chủ] ' : '';
            $joined = implode(' | ', array_slice($texts, 0, 25));
            $page_blocks[] = '- ' . $prefix . $page->post_title . ': ' . $joined;
        }
    }
    if (!empty($page_blocks)) {
        $sections[] = "[NỘI DUNG CÁC TRANG & LANDING]\n" . implode("\n", $page_blocks);
    }

    // 4. Sản phẩm WooCommerce (nếu có)
    if (class_exists('WooCommerce')) {
        $woo_lines = [];
        $prod_cats = get_terms([
            'taxonomy'   => 'product_cat',
            'hide_empty' => true,
            'number'     => 20,
        ]);
        if (!is_wp_error($prod_cats) && !empty($prod_cats)) {
            $cat_names = [];
            foreach ($prod_cats as $cat) {
                if ($cat->slug !== 'uncategorized' && $cat->slug !== 'chua-phan-loai') {
                    $cat_names[] = $cat->name;
                }
            }
            if (!empty($cat_names)) {
                $woo_lines[] = '- Danh mục sản phẩm: ' . implode(', ', $cat_names);
            }
        }

        $prod_args = [
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => 40,
            'orderby'        => 'menu_order date',
            'order'          => 'DESC',
        ];
        if ($lang !== '') {
            $prod_args['lang'] = $lang;
        }
        $products = get_posts($prod_args);
        foreach ($products as $p) {
            $product = wc_get_product($p->ID);
            if (!$product) {
                continue;
            }
            $stats['products']++;
            $price_raw = (float) $product->get_price();
            $price_txt = $price_raw > 0 ? (number_format($price_raw, 0, ',', '.') . 'đ') : 'Liên hệ';
            $short = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $product->get_short_description())));
            if (mb_strlen($short, 'UTF-8') > 120) {
                $short = mb_substr($short, 0, 120, 'UTF-8') . '...';
            }
            $woo_lines[] = '- SP: ' . $product->get_name() . ' (' . $price_txt . ')' . ($short !== '' ? ' — ' . $short : '');
        }
        if (!empty($woo_lines)) {
            $sections[] = "[SẢN PHẨM WOOCOMMERCE]\n" . implode("\n", $woo_lines);
        }
    }

    // 5. Custom Post Types (Dịch vụ, Bảng giá, Dự án, FAQ, Chi nhánh...)
    $cpt_map = [
        'lx_service'     => 'Dịch vụ',
        'lx_pricing'     => 'Bảng giá / Gói cước',
        'lx_project'     => 'Dự án',
        'lx_faq'         => 'Câu hỏi thường gặp',
        'lx_branch'      => 'Chi nhánh / Showroom',
        'lx_event'       => 'Sự kiện',
        'lx_career'      => 'Tuyển dụng',
        'lx_testimonial' => 'Đánh giá khách hàng',
        'lx_partner'     => 'Đối tác',
        'lx_team'        => 'Đội ngũ',
    ];
    $cpt_lines = [];
    foreach ($cpt_map as $pt => $pt_label) {
        if (!post_type_exists($pt)) {
            continue;
        }
        $pt_args = [
            'post_type'      => $pt,
            'post_status'    => 'publish',
            'posts_per_page' => 12,
        ];
        if ($lang !== '') {
            $pt_args['lang'] = $lang;
        }
        $items = get_posts($pt_args);
        if (empty($items)) {
            continue;
        }
        $item_summaries = [];
        foreach ($items as $it) {
            $stats['cpts']++;
            $desc = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) ($it->post_excerpt ?: $it->post_content))));
            if (mb_strlen($desc, 'UTF-8') > 120) {
                $desc = mb_substr($desc, 0, 120, 'UTF-8') . '...';
            }
            $item_summaries[] = $it->post_title . ($desc !== '' ? ' (' . $desc . ')' : '');
        }
        $cpt_lines[] = '- ' . $pt_label . ': ' . implode('; ', $item_summaries);
    }
    if (!empty($cpt_lines)) {
        $sections[] = "[DỊCH VỤ & DỮ LIỆU CHUYÊN MỤC]\n" . implode("\n", $cpt_lines);
    }

    // 6. Bài viết & Chuyên mục tin tức
    $post_cats = get_terms([
        'taxonomy'   => 'category',
        'hide_empty' => true,
        'number'     => 15,
    ]);
    $blog_lines = [];
    if (!is_wp_error($post_cats) && !empty($post_cats)) {
        $cnames = [];
        foreach ($post_cats as $c) {
            if ($c->slug !== 'uncategorized' && $c->slug !== 'chua-phan-loai') {
                $cnames[] = $c->name;
            }
        }
        if (!empty($cnames)) {
            $blog_lines[] = '- Chuyên mục tin tức: ' . implode(', ', $cnames);
        }
    }
    $post_args = [
        'post_type'      => 'post',
        'post_status'    => 'publish',
        'posts_per_page' => 12,
    ];
    if ($lang !== '') {
        $post_args['lang'] = $lang;
    }
    $blog_posts = get_posts($post_args);
    foreach ($blog_posts as $bp) {
        $stats['posts']++;
        $excerpt = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) ($bp->post_excerpt ?: $bp->post_content))));
        if (mb_strlen($excerpt, 'UTF-8') > 100) {
            $excerpt = mb_substr($excerpt, 0, 100, 'UTF-8') . '...';
        }
        $blog_lines[] = '- Bài viết: ' . $bp->post_title . ($excerpt !== '' ? ' — ' . $excerpt : '');
    }
    if (!empty($blog_lines)) {
        $sections[] = "[TIN TỨC & CHỦ ĐỀ NỘI DUNG]\n" . implode("\n", $blog_lines);
    }

    $raw_text = implode("\n\n", $sections);
    if (mb_strlen($raw_text, 'UTF-8') > 24000) {
        $raw_text = mb_substr($raw_text, 0, 24000, 'UTF-8');
    }

    return [
        'raw_text' => $raw_text,
        'stats'    => $stats,
    ];
}

/**
 * AJAX Admin: Quét toàn bộ dữ liệu website và lọc qua AI 1 lượt để sinh Kiến thức nền cốt lõi.
 */
add_action('wp_ajax_lx_scan_global_ai_knowledge', 'lx_ajax_scan_global_ai_knowledge');
function lx_ajax_scan_global_ai_knowledge()
{
    check_ajax_referer('lx_scan_global_ai_nonce', 'nonce');

    if (!current_user_can('edit_theme_options')) {
        wp_send_json_error(['message' => __('Bạn không có quyền thực hiện thao tác này.', 'lx-landing')]);
    }

    $posted_keys_raw = isset($_POST['api_keys']) ? sanitize_textarea_field(wp_unslash($_POST['api_keys'])) : '';
    $api_keys = array_values(array_filter(array_map('trim', preg_split('/[\r\n]+/', $posted_keys_raw))));
    if (empty($api_keys) && function_exists('lx_get_gemini_api_keys')) {
        $api_keys = lx_get_gemini_api_keys();
    }

    if (empty($api_keys)) {
        wp_send_json_error(['message' => __('Chưa có Gemini API Key. Vui lòng nhập ít nhất 1 API Key ở ô phía trên trước khi quét.', 'lx-landing')]);
    }

    if (!function_exists('lx_gemini_generate_text')) {
        wp_send_json_error(['message' => __('Không tìm thấy bộ xử lý Gemini AI trong hệ thống.', 'lx-landing')]);
    }

    $collected = lx_global_ai_collect_site_data();
    $raw_text  = $collected['raw_text'];
    $stats     = $collected['stats'];

    if (trim($raw_text) === '') {
        wp_send_json_error(['message' => __('Website chưa có đủ dữ liệu công khai (trang, sản phẩm, dịch vụ hoặc thông tin doanh nghiệp) để quét.', 'lx-landing')]);
    }

    $distill_instruction = "VAI TRÒ: Bạn là Chuyên gia Phân tích Thương hiệu & Kiến trúc Dữ liệu AI.\n" .
        "NHIỆM VỤ: Đọc toàn bộ dữ liệu thô thu thập từ website bên dưới và CHẮT LỌC thành bản KIẾN THỨC NỀN CỐT LÕI (Core System Prompt) ngắn gọn, chính xác, súc tích để làm nền tảng cho mọi AI trên hệ thống (Chatbot tư vấn, Viết bài SEO, Viết nội dung Landing Page, Tạo Form).\n\n" .
        "YÊU CẦU ĐẦU RA (BẮT BUỘC TUÂN THỦ):\n" .
        "1. Chỉ giữ lại dữ kiện thật có trong dữ liệu quét được, TUYỆT ĐỐI KHÔNG bịa đặt số liệu, giá cả, địa chỉ hay chính sách.\n" .
        "2. Loại bỏ dữ liệu rác, chữ demo vô nghĩa (ví dụ: Test 123, Lorem ipsum...), menu lặp lại.\n" .
        "3. Trình bày bằng văn bản thuần (plain text) gạch đầu dòng rõ ràng, độ dài khoảng 250–550 từ, chia theo các mục:\n" .
        "- Thương hiệu & Lĩnh vực cốt lõi:\n" .
        "- Sản phẩm / Dịch vụ chủ lực & Giá tham khảo:\n" .
        "- Đối tượng khách hàng mục tiêu:\n" .
        "- Thế mạnh nổi bật (USP) & Chính sách cam kết:\n" .
        "- Thông tin liên hệ & Kênh hỗ trợ:\n" .
        "- Giọng văn thương hiệu (Tone of Voice):\n" .
        "4. Không bọc trong block code ``` và không thêm lời mở đầu/kết thúc dư thừa.";

    $models = function_exists('lx_get_gemini_models') ? lx_get_gemini_models() : [];
    $result = lx_gemini_generate_text($api_keys, [
        'systemInstruction' => [
            'parts' => [['text' => $distill_instruction]],
        ],
        'contents' => [
            [
                'role'  => 'user',
                'parts' => [['text' => "DỮ LIỆU QUÉT TỪ WEBSITE:\n\n" . $raw_text]],
            ],
        ],
        'generationConfig' => [
            'temperature' => 0.2,
        ],
    ], [
        'models'                   => $models,
        'timeout'                  => 45,
        'max_attempts'             => 6,
        'require_global_knowledge' => false,
        'use_global_context'       => false,
    ]);

    if (empty($result['success']) || trim((string) $result['text']) === '') {
        $err = !empty($result['error']) ? $result['error'] : __('AI đang bận hoặc API Key gặp lỗi, vui lòng thử lại sau.', 'lx-landing');
        wp_send_json_error(['message' => $err]);
    }

    $distilled = trim((string) $result['text']);
    $distilled = preg_replace('/^```[a-z]*\s*/i', '', $distilled);
    $distilled = preg_replace('/\s*```$/', '', $distilled);
    $distilled = trim($distilled);

    if (function_exists('lx_kit_update_field')) {
        lx_kit_update_field('lx_global_ai_system_prompt', $distilled, 'option');
    } else {
        update_option('options_lx_global_ai_system_prompt', $distilled);
    }

    $summary_msg = __('Đã quét ', 'lx-landing') .
        (int) $stats['pages'] . __(' trang, ', 'lx-landing') .
        (int) $stats['products'] . __(' sản phẩm, ', 'lx-landing') .
        (int) $stats['cpts'] . __(' mục dịch vụ/CPT, ', 'lx-landing') .
        (int) $stats['posts'] . __(' bài viết và tổng hợp kiến thức cốt lõi thành công.', 'lx-landing');

    wp_send_json_success([
        'knowledge' => $distilled,
        'message'   => $summary_msg,
    ]);
}
