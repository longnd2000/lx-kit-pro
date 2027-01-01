<?php
/**
 * LX Page Builder — 8 Standalone Pre-coded Blocks & Starter Page Layouts
 *
 * Tự chứa CSS, không phụ thuộc theme hay ACF Pro. Có thể mở rộng thêm bất kỳ
 * block nào khác qua hook `lx_kit_pb_register_blocks` + hàm `lx_kit_pb_register_block()`.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_PB_Blocks
{
    public static function init()
    {
        add_action('lx_kit_pb_register_blocks', [__CLASS__, 'register_builtin_blocks'], 10);
    }

    /**
     * Render thẻ <a> chuẩn cho field link.
     *
     * @param mixed  $link
     * @param string $class
     * @return string
     */
    public static function render_link($link, $class = 'lx-pb-btn lx-pb-btn--primary')
    {
        if (!is_array($link)) {
            return '';
        }
        $text = trim((string) ($link['text'] ?? ''));
        $url  = trim((string) ($link['url'] ?? ''));
        if ($text === '' || $url === '') {
            return '';
        }
        $attrs = ' class="' . esc_attr($class) . '" href="' . esc_url($url) . '"';
        if (!empty($link['new_tab'])) {
            $attrs .= ' target="_blank" rel="noopener noreferrer"';
        }
        return '<a' . $attrs . '>' . esc_html($text) . '</a>';
    }

    /**
     * Render thẻ <img> hoặc placeholder sạch trong chế độ Preview (ẩn trên frontend live).
     *
     * @param mixed  $image
     * @param string $alt_fallback
     * @param string $class
     * @param string $placeholder_label
     * @param bool   $is_preview
     * @return string
     */
    public static function render_image($image, $alt_fallback = '', $class = '', $placeholder_label = 'Chưa chọn ảnh minh họa', $is_preview = true)
    {
        $id  = is_array($image) ? absint($image['id'] ?? 0) : 0;
        $url = is_array($image) ? trim((string) ($image['url'] ?? '')) : '';
        $alt = is_array($image) ? trim((string) ($image['alt'] ?? '')) : '';
        if ($alt === '') {
            $alt = (string) $alt_fallback;
        }

        if ($id > 0 && function_exists('wp_get_attachment_image')) {
            $html = wp_get_attachment_image($id, 'large', false, [
                'class'    => $class,
                'alt'      => $alt,
                'loading'  => 'lazy',
                'decoding' => 'async',
            ]);
            if ($html !== '') {
                return $html;
            }
        }

        if ($url !== '') {
            return '<img class="' . esc_attr($class) . '" src="' . esc_url($url) . '" alt="' . esc_attr($alt) . '" loading="lazy" decoding="async" />';
        }

        if (!$is_preview) {
            return '';
        }

        return '<div class="lx-pb-img-placeholder" aria-hidden="true">'
            . '<span class="dashicons dashicons-format-image"></span>'
            . '<span>' . esc_html($placeholder_label) . '</span>'
            . '</div>';
    }

    /**
     * Header chung của section (eyebrow + title + desc).
     *
     * @param array  $data
     * @param string $align 'center' | 'left'
     * @return string
     */
    public static function render_section_header(array $data, $align = 'center')
    {
        $eyebrow = trim((string) ($data['eyebrow'] ?? ''));
        $title   = trim((string) ($data['title'] ?? ''));
        $desc    = trim((string) ($data['desc'] ?? ''));

        if ($eyebrow === '' && $title === '' && $desc === '') {
            return '';
        }

        $cls = 'lx-pb-section-head lx-pb-section-head--' . ($align === 'left' ? 'left' : 'center');
        $html = '<div class="' . esc_attr($cls) . '">';
        if ($eyebrow !== '') {
            $html .= '<span class="lx-pb-eyebrow">' . esc_html($eyebrow) . '</span>';
        }
        if ($title !== '') {
            $html .= '<h2 class="lx-pb-h2">' . esc_html($title) . '</h2>';
        }
        if ($desc !== '') {
            $html .= '<p class="lx-pb-lead">' . nl2br(esc_html($desc)) . '</p>';
        }
        $html .= '</div>';
        return $html;
    }

    /**
     * Đăng ký 8 block mặc định tự chứa CSS.
     *
     * @return void
     */
    public static function register_builtin_blocks()
    {
        // 1. HERO BANNER
        lx_kit_pb_register_block('hero', [
            'label'         => __('Hero Banner', 'lx-landing'),
            'category'      => 'hero',
            'icon'          => 'dashicons-cover-image',
            'order'         => 10,
            'description'   => __('Khối mở đầu trang gồm tiêu đề H1, mô tả, 2 nút CTA, ảnh và điểm cam kết.', 'lx-landing'),
            'default_style' => 'split',
            'default_design' => ['bg' => 'white', 'bg_custom' => '', 'padding_top' => 'xl', 'padding_bottom' => 'xl', 'anchor_id' => '', 'css_class' => ''],
            'styles'        => [
                'split'    => __('Chia 2 cột (Nội dung + Ảnh)', 'lx-landing'),
                'centered' => __('Căn giữa nổi bật', 'lx-landing'),
                'dark'     => __('Nền tối tương phản cao', 'lx-landing'),
            ],
            'fields' => [
                [
                    'name'        => 'badge',
                    'label'       => __('Nhãn nhỏ phía trên (Badge)', 'lx-landing'),
                    'type'        => 'text',
                    'max_length'  => 60,
                    'default'     => 'Giải pháp website trọn gói',
                    'placeholder' => 'VD: Ra mắt phiên bản mới',
                ],
                [
                    'name'       => 'title',
                    'label'      => __('Tiêu đề chính (H1)', 'lx-landing'),
                    'type'       => 'text',
                    'required'   => true,
                    'max_length' => 120,
                    'default'    => 'Xây dựng trang web chuyên nghiệp nhanh gấp 3 lần',
                ],
                [
                    'name'       => 'subtitle',
                    'label'      => __('Mô tả ngắn', 'lx-landing'),
                    'type'       => 'textarea',
                    'rows'       => 3,
                    'max_length' => 360,
                    'default'    => 'Thiết kế chuẩn SEO, tối ưu tốc độ tải trang và dễ dàng chỉnh sửa nội dung trực tiếp ngay trong WordPress mà không cần cài thêm builder nặng nề.',
                ],
                [
                    'name'    => 'primary_btn',
                    'label'   => __('Nút CTA chính', 'lx-landing'),
                    'type'    => 'link',
                    'default' => ['text' => 'Nhận tư vấn miễn phí', 'url' => '#pricing', 'new_tab' => false],
                ],
                [
                    'name'    => 'secondary_btn',
                    'label'   => __('Nút CTA phụ', 'lx-landing'),
                    'type'    => 'link',
                    'default' => ['text' => 'Xem tính năng', 'url' => '#features', 'new_tab' => false],
                ],
                [
                    'name'    => 'image',
                    'label'   => __('Ảnh minh họa', 'lx-landing'),
                    'type'    => 'image',
                    'help'    => __('Khuyên dùng tỉ lệ 4:3 (1200×900px) hoặc 16:9.', 'lx-landing'),
                    'default' => ['id' => 0, 'url' => '', 'alt' => ''],
                ],
                [
                    'name'             => 'highlights',
                    'label'            => __('Điểm cam kết nổi bật', 'lx-landing'),
                    'type'             => 'repeater',
                    'max_items'        => 6,
                    'button_label'     => __('+ Thêm cam kết', 'lx-landing'),
                    'item_title_field' => 'text',
                    'default'          => [
                        ['text' => 'Triển khai nhanh trong 3–5 ngày'],
                        ['text' => 'Không phụ thuộc bên thứ ba'],
                        ['text' => 'Hỗ trợ kỹ thuật trọn gói'],
                    ],
                    'fields' => [
                        ['name' => 'text', 'label' => __('Nội dung', 'lx-landing'), 'type' => 'text', 'required' => true, 'max_length' => 80],
                    ],
                ],
            ],
            'render_callback' => [__CLASS__, 'render_hero'],
        ]);

        // 2. FEATURES
        lx_kit_pb_register_block('features', [
            'label'          => __('Tính năng & Lợi ích', 'lx-landing'),
            'category'       => 'content',
            'icon'           => 'dashicons-grid-view',
            'order'          => 20,
            'description'    => __('Hiển thị 2–8 điểm mạnh, tính năng hoặc quy trình làm việc.', 'lx-landing'),
            'default_style'  => 'grid',
            'default_design' => ['bg' => 'muted', 'bg_custom' => '', 'padding_top' => 'lg', 'padding_bottom' => 'lg', 'anchor_id' => 'features', 'css_class' => ''],
            'styles'         => [
                'grid'       => __('Lưới thẻ có icon', 'lx-landing'),
                'horizontal' => __('Danh sách ngang đánh số', 'lx-landing'),
                'minimal'    => __('Tối giản viền mảnh', 'lx-landing'),
            ],
            'fields' => [
                ['name' => 'eyebrow', 'label' => __('Nhãn mục', 'lx-landing'), 'type' => 'text', 'max_length' => 50, 'default' => 'Điểm khác biệt'],
                ['name' => 'title', 'label' => __('Tiêu đề', 'lx-landing'), 'type' => 'text', 'required' => true, 'max_length' => 110, 'default' => 'Tất cả tính năng doanh nghiệp cần để tăng trưởng'],
                ['name' => 'desc', 'label' => __('Mô tả', 'lx-landing'), 'type' => 'textarea', 'rows' => 2, 'max_length' => 280, 'default' => 'Tối ưu trải nghiệm người dùng, quản trị đơn giản và dễ mở rộng theo từng giai đoạn.'],
                [
                    'name'    => 'columns',
                    'label'   => __('Số cột trên Desktop', 'lx-landing'),
                    'type'    => 'select',
                    'default' => '3',
                    'choices' => ['2' => '2 cột', '3' => '3 cột', '4' => '4 cột'],
                ],
                [
                    'name'             => 'items',
                    'label'            => __('Danh sách tính năng', 'lx-landing'),
                    'type'             => 'repeater',
                    'min_items'        => 1,
                    'max_items'        => 8,
                    'button_label'     => __('+ Thêm tính năng', 'lx-landing'),
                    'item_title_field' => 'title',
                    'default'          => [
                        ['icon' => 'dashicons-performance', 'title' => 'Tải trang siêu nhanh', 'desc' => 'Mã HTML/CSS gọn nhẹ, không nạp thư viện thừa, tối ưu Core Web Vitals.'],
                        ['icon' => 'dashicons-shield-alt', 'title' => 'An toàn & ổn định', 'desc' => 'Kiểm soát chặt quyền chỉnh sửa và tự động làm sạch toàn bộ dữ liệu đầu vào.'],
                        ['icon' => 'dashicons-smartphone', 'title' => 'Chuẩn mọi thiết bị', 'desc' => 'Tự động căn chỉnh mượt mà trên Desktop, Tablet và điện thoại di động.'],
                    ],
                    'fields' => [
                        ['name' => 'icon', 'label' => __('Biểu tượng', 'lx-landing'), 'type' => 'icon', 'default' => 'dashicons-star-filled'],
                        ['name' => 'title', 'label' => __('Tiêu đề mục', 'lx-landing'), 'type' => 'text', 'required' => true, 'max_length' => 80],
                        ['name' => 'desc', 'label' => __('Mô tả ngắn', 'lx-landing'), 'type' => 'textarea', 'rows' => 2, 'max_length' => 220],
                    ],
                ],
            ],
            'render_callback' => [__CLASS__, 'render_features'],
        ]);

        // 3. ABOUT SPLIT
        lx_kit_pb_register_block('about_split', [
            'label'          => __('Giới thiệu 2 cột', 'lx-landing'),
            'category'       => 'content',
            'icon'           => 'dashicons-align-pull-right',
            'order'          => 30,
            'description'    => __('Nội dung chi tiết kết hợp ảnh minh họa, gạch đầu dòng và nút CTA.', 'lx-landing'),
            'default_style'  => 'image_right',
            'default_design' => ['bg' => 'white', 'bg_custom' => '', 'padding_top' => 'lg', 'padding_bottom' => 'lg', 'anchor_id' => 'about', 'css_class' => ''],
            'styles'         => [
                'image_right' => __('Nội dung trái — Ảnh phải', 'lx-landing'),
                'image_left'  => __('Ảnh trái — Nội dung phải', 'lx-landing'),
            ],
            'fields' => [
                ['name' => 'eyebrow', 'label' => __('Nhãn mục', 'lx-landing'), 'type' => 'text', 'max_length' => 50, 'default' => 'Về chúng tôi'],
                ['name' => 'title', 'label' => __('Tiêu đề', 'lx-landing'), 'type' => 'text', 'required' => true, 'max_length' => 110, 'default' => 'Đồng hành xây dựng hạ tầng số bền vững'],
                ['name' => 'content', 'label' => __('Nội dung chi tiết', 'lx-landing'), 'type' => 'wysiwyg', 'default' => '<p>Chúng tôi thiết kế hệ thống web thực dụng, tập trung vào khả năng chuyển đổi và vận hành lâu dài cho đội ngũ doanh nghiệp.</p>'],
                ['name' => 'image', 'label' => __('Ảnh minh họa', 'lx-landing'), 'type' => 'image', 'default' => ['id' => 0, 'url' => '', 'alt' => '']],
                ['name' => 'badge_text', 'label' => __('Nhãn nổi trên ảnh (tùy chọn)', 'lx-landing'), 'type' => 'text', 'max_length' => 40, 'default' => '100+ dự án triển khai'],
                [
                    'name'             => 'bullets',
                    'label'            => __('Gạch đầu dòng nổi bật', 'lx-landing'),
                    'type'             => 'repeater',
                    'max_items'        => 8,
                    'button_label'     => __('+ Thêm ý', 'lx-landing'),
                    'item_title_field' => 'text',
                    'default'          => [
                        ['text' => 'Quy trình rõ ràng, bàn giao đúng tiến độ'],
                        ['text' => 'Tùy biến linh hoạt theo nhận diện thương hiệu'],
                        ['text' => 'Bảo trì và cập nhật định kỳ hàng năm'],
                    ],
                    'fields' => [
                        ['name' => 'text', 'label' => __('Nội dung', 'lx-landing'), 'type' => 'text', 'required' => true, 'max_length' => 100],
                    ],
                ],
                ['name' => 'button', 'label' => __('Nút xem thêm', 'lx-landing'), 'type' => 'link', 'default' => ['text' => 'Liên hệ tư vấn', 'url' => '#cta', 'new_tab' => false]],
            ],
            'render_callback' => [__CLASS__, 'render_about_split'],
        ]);

        // 4. STATS
        lx_kit_pb_register_block('stats', [
            'label'          => __('Chỉ số & Thành tựu', 'lx-landing'),
            'category'       => 'social',
            'icon'           => 'dashicons-chart-bar',
            'order'          => 40,
            'description'    => __('Hiển thị 1–6 con số nổi bật chứng minh năng lực và uy tín.', 'lx-landing'),
            'default_style'  => 'band_dark',
            'default_design' => ['bg' => 'primary', 'bg_custom' => '', 'padding_top' => 'md', 'padding_bottom' => 'md', 'anchor_id' => 'stats', 'css_class' => ''],
            'styles'         => [
                'band_dark' => __('Dải ngang nổi bật', 'lx-landing'),
                'cards'     => __('Thẻ lưới sáng', 'lx-landing'),
                'bordered'  => __('Vạch chia tối giản', 'lx-landing'),
            ],
            'fields' => [
                ['name' => 'title', 'label' => __('Tiêu đề (tùy chọn)', 'lx-landing'), 'type' => 'text', 'max_length' => 100, 'default' => 'Con số tạo nên niềm tin'],
                ['name' => 'desc', 'label' => __('Mô tả (tùy chọn)', 'lx-landing'), 'type' => 'textarea', 'rows' => 2, 'max_length' => 220, 'default' => ''],
                [
                    'name'             => 'items',
                    'label'            => __('Các chỉ số', 'lx-landing'),
                    'type'             => 'repeater',
                    'min_items'        => 1,
                    'max_items'        => 6,
                    'button_label'     => __('+ Thêm chỉ số', 'lx-landing'),
                    'item_title_field' => 'label',
                    'default'          => [
                        ['value' => '150+', 'label' => 'Website đã bàn giao', 'note' => 'Đa ngành nghề'],
                        ['value' => '99.9%', 'label' => 'Tỷ lệ hoạt động ổn định', 'note' => 'Giám sát 24/7'],
                        ['value' => '3×', 'label' => 'Nhanh hơn builder truyền thống', 'note' => 'Gọn nhẹ mã nguồn'],
                        ['value' => '5 năm', 'label' => 'Kinh nghiệm triển khai', 'note' => 'WordPress & Woo'],
                    ],
                    'fields' => [
                        ['name' => 'value', 'label' => __('Con số', 'lx-landing'), 'type' => 'text', 'required' => true, 'max_length' => 20],
                        ['name' => 'label', 'label' => __('Nhãn', 'lx-landing'), 'type' => 'text', 'required' => true, 'max_length' => 60],
                        ['name' => 'note', 'label' => __('Ghi chú nhỏ', 'lx-landing'), 'type' => 'text', 'max_length' => 50],
                    ],
                ],
            ],
            'render_callback' => [__CLASS__, 'render_stats'],
        ]);

        // 5. PRICING
        lx_kit_pb_register_block('pricing', [
            'label'          => __('Bảng giá dịch vụ', 'lx-landing'),
            'category'       => 'conversion',
            'icon'           => 'dashicons-money-alt',
            'order'          => 50,
            'description'    => __('So sánh 1–4 gói dịch vụ hoặc giải pháp thuê bao hàng năm.', 'lx-landing'),
            'default_style'  => 'cards',
            'default_design' => ['bg' => 'muted', 'bg_custom' => '', 'padding_top' => 'lg', 'padding_bottom' => 'lg', 'anchor_id' => 'pricing', 'css_class' => ''],
            'styles'         => [
                'cards'   => __('Thẻ so sánh nổi bật', 'lx-landing'),
                'compact' => __('Bố cục gọn tối giản', 'lx-landing'),
            ],
            'fields' => [
                ['name' => 'eyebrow', 'label' => __('Nhãn mục', 'lx-landing'), 'type' => 'text', 'max_length' => 50, 'default' => 'Bảng giá minh bạch'],
                ['name' => 'title', 'label' => __('Tiêu đề', 'lx-landing'), 'type' => 'text', 'required' => true, 'max_length' => 110, 'default' => 'Chọn gói phù hợp cho dự án của bạn'],
                ['name' => 'desc', 'label' => __('Mô tả', 'lx-landing'), 'type' => 'textarea', 'rows' => 2, 'max_length' => 240, 'default' => 'Chi phí rõ ràng hàng năm, không phát sinh phí bản quyền bên thứ ba.'],
                [
                    'name'             => 'plans',
                    'label'            => __('Danh sách gói', 'lx-landing'),
                    'type'             => 'repeater',
                    'min_items'        => 1,
                    'max_items'        => 4,
                    'button_label'     => __('+ Thêm gói giá', 'lx-landing'),
                    'item_title_field' => 'name',
                    'default'          => [
                        [
                            'name'          => 'Cơ bản',
                            'price'         => '2.900.000đ',
                            'period'        => '/ năm',
                            'desc'          => 'Phù hợp trang giới thiệu doanh nghiệp nhỏ.',
                            'features_text' => "Tối đa 5 trang Builder\nBộ block chuẩn Responsive\nCập nhật bảo mật định kỳ",
                            'button_text'   => 'Chọn gói Cơ bản',
                            'button_url'    => '#cta',
                            'featured'      => false,
                            'badge'         => '',
                        ],
                        [
                            'name'          => 'Chuyên nghiệp',
                            'price'         => '5.900.000đ',
                            'period'        => '/ năm',
                            'desc'          => 'Tối ưu nhất cho doanh nghiệp tăng trưởng.',
                            'features_text' => "Không giới hạn trang Builder\nĐầy đủ block nâng cao\nLưu nháp & lịch sử phiên bản\nHỗ trợ kỹ thuật ưu tiên",
                            'button_text'   => 'Đăng ký ngay',
                            'button_url'    => '#cta',
                            'featured'      => true,
                            'badge'         => 'Phổ biến nhất',
                        ],
                        [
                            'name'          => 'Doanh nghiệp',
                            'price'         => 'Liên hệ',
                            'period'        => 'theo nhu cầu',
                            'desc'          => 'Thiết kế block riêng theo nhận diện thương hiệu.',
                            'features_text' => "Code thêm block tùy chỉnh\nTích hợp CRM / Zalo / AI\nSLA hỗ trợ riêng 1-1",
                            'button_text'   => 'Nhận báo giá',
                            'button_url'    => '#cta',
                            'featured'      => false,
                            'badge'         => '',
                        ],
                    ],
                    'fields' => [
                        ['name' => 'name', 'label' => __('Tên gói', 'lx-landing'), 'type' => 'text', 'required' => true, 'max_length' => 60],
                        ['name' => 'price', 'label' => __('Giá hiển thị', 'lx-landing'), 'type' => 'text', 'required' => true, 'max_length' => 40],
                        ['name' => 'period', 'label' => __('Chu kỳ', 'lx-landing'), 'type' => 'text', 'max_length' => 30, 'default' => '/ năm'],
                        ['name' => 'desc', 'label' => __('Mô tả ngắn', 'lx-landing'), 'type' => 'text', 'max_length' => 140],
                        ['name' => 'features_text', 'label' => __('Quyền lợi (mỗi dòng 1 ý)', 'lx-landing'), 'type' => 'textarea', 'rows' => 4],
                        ['name' => 'button_text', 'label' => __('Nhãn nút', 'lx-landing'), 'type' => 'text', 'max_length' => 40, 'default' => 'Đăng ký'],
                        ['name' => 'button_url', 'label' => __('Đường dẫn nút', 'lx-landing'), 'type' => 'url', 'default' => '#cta'],
                        ['name' => 'featured', 'label' => __('Đánh dấu gói nổi bật', 'lx-landing'), 'type' => 'toggle', 'default' => false],
                        ['name' => 'badge', 'label' => __('Nhãn nổi bật', 'lx-landing'), 'type' => 'text', 'max_length' => 30],
                    ],
                ],
            ],
            'render_callback' => [__CLASS__, 'render_pricing'],
        ]);

        // 6. TESTIMONIALS
        lx_kit_pb_register_block('testimonials', [
            'label'          => __('Đánh giá khách hàng', 'lx-landing'),
            'category'       => 'social',
            'icon'           => 'dashicons-format-quote',
            'order'          => 60,
            'description'    => __('Trình bày nhận xét, sao đánh giá và chân dung khách hàng.', 'lx-landing'),
            'default_style'  => 'grid',
            'default_design' => ['bg' => 'white', 'bg_custom' => '', 'padding_top' => 'lg', 'padding_bottom' => 'lg', 'anchor_id' => 'testimonials', 'css_class' => ''],
            'styles'         => [
                'grid'     => __('Lưới thẻ đánh giá', 'lx-landing'),
                'featured' => __('Trích dẫn nổi bật', 'lx-landing'),
            ],
            'fields' => [
                ['name' => 'eyebrow', 'label' => __('Nhãn mục', 'lx-landing'), 'type' => 'text', 'max_length' => 50, 'default' => 'Khách hàng nói gì'],
                ['name' => 'title', 'label' => __('Tiêu đề', 'lx-landing'), 'type' => 'text', 'required' => true, 'max_length' => 110, 'default' => 'Được tin dùng bởi các doanh nghiệp thực tế'],
                [
                    'name'             => 'items',
                    'label'            => __('Danh sách đánh giá', 'lx-landing'),
                    'type'             => 'repeater',
                    'min_items'        => 1,
                    'max_items'        => 6,
                    'button_label'     => __('+ Thêm đánh giá', 'lx-landing'),
                    'item_title_field' => 'author',
                    'default'          => [
                        ['quote' => 'Đội marketing tự cập nhật landing page chỉ trong 10 phút, không cần đợi kỹ thuật hỗ trợ nữa.', 'author' => 'Nguyễn Minh Anh', 'role' => 'Trưởng phòng Marketing', 'rating' => 5, 'avatar' => ['id' => 0, 'url' => '', 'alt' => '']],
                        ['quote' => 'Trang tải rất nhanh và ổn định. Chi phí trọn gói hàng năm tiết kiệm hơn nhiều so với mua nhiều plugin lẻ.', 'author' => 'Trần Quốc Bảo', 'role' => 'Giám đốc vận hành', 'rating' => 5, 'avatar' => ['id' => 0, 'url' => '', 'alt' => '']],
                    ],
                    'fields' => [
                        ['name' => 'quote', 'label' => __('Nội dung nhận xét', 'lx-landing'), 'type' => 'textarea', 'required' => true, 'rows' => 3, 'max_length' => 320],
                        ['name' => 'author', 'label' => __('Tên khách hàng', 'lx-landing'), 'type' => 'text', 'required' => true, 'max_length' => 70],
                        ['name' => 'role', 'label' => __('Chức vụ / Công ty', 'lx-landing'), 'type' => 'text', 'max_length' => 80],
                        ['name' => 'rating', 'label' => __('Số sao (1–5)', 'lx-landing'), 'type' => 'range', 'min' => 1, 'max' => 5, 'step' => 1, 'default' => 5, 'unit' => '★'],
                        ['name' => 'avatar', 'label' => __('Ảnh đại diện', 'lx-landing'), 'type' => 'image', 'default' => ['id' => 0, 'url' => '', 'alt' => '']],
                    ],
                ],
            ],
            'render_callback' => [__CLASS__, 'render_testimonials'],
        ]);

        // 7. FAQ ACCORDION
        lx_kit_pb_register_block('faq', [
            'label'          => __('Câu hỏi thường gặp (FAQ)', 'lx-landing'),
            'category'       => 'content',
            'icon'           => 'dashicons-editor-help',
            'order'          => 70,
            'description'    => __('Danh sách câu hỏi thu gọn / mở rộng mượt mà, giải đáp băn khoăn khách hàng.', 'lx-landing'),
            'default_style'  => 'accordion',
            'default_design' => ['bg' => 'muted', 'bg_custom' => '', 'padding_top' => 'lg', 'padding_bottom' => 'lg', 'anchor_id' => 'faq', 'css_class' => ''],
            'styles'         => [
                'accordion' => __('1 cột căn giữa', 'lx-landing'),
                'two_col'   => __('Tiêu đề trái — Accordion phải', 'lx-landing'),
            ],
            'fields' => [
                ['name' => 'eyebrow', 'label' => __('Nhãn mục', 'lx-landing'), 'type' => 'text', 'max_length' => 50, 'default' => 'Giải đáp thắc mắc'],
                ['name' => 'title', 'label' => __('Tiêu đề', 'lx-landing'), 'type' => 'text', 'required' => true, 'max_length' => 110, 'default' => 'Câu hỏi thường gặp'],
                ['name' => 'desc', 'label' => __('Mô tả ngắn', 'lx-landing'), 'type' => 'textarea', 'rows' => 2, 'max_length' => 240, 'default' => 'Những thông tin quan trọng trước khi bắt đầu triển khai.'],
                [
                    'name'             => 'items',
                    'label'            => __('Danh sách câu hỏi', 'lx-landing'),
                    'type'             => 'repeater',
                    'min_items'        => 1,
                    'max_items'        => 12,
                    'button_label'     => __('+ Thêm câu hỏi', 'lx-landing'),
                    'item_title_field' => 'question',
                    'default'          => [
                        ['question' => 'Tôi có cần cài Elementor hay ACF Pro không?', 'answer' => 'Không. LX Page Builder hoạt động hoàn toàn độc lập ngay trong LX Kit Pro, không cần cài thêm plugin trả phí bên thứ ba.'],
                        ['question' => 'Khi đang sửa nháp có ảnh hưởng trang đang chạy không?', 'answer' => 'Không. Dữ liệu Lưu nháp tách biệt hoàn toàn với bản Xuất bản. Trang thật chỉ cập nhật khi bạn bấm Xuất bản.'],
                        ['question' => 'Có thể bổ sung thêm khối block code riêng sau này không?', 'answer' => 'Hoàn toàn được. Bạn chỉ cần gọi hàm lx_kit_pb_register_block() trong hook lx_kit_pb_register_blocks là block mới sẽ xuất hiện ngay trong trình dựng.'],
                    ],
                    'fields' => [
                        ['name' => 'question', 'label' => __('Câu hỏi', 'lx-landing'), 'type' => 'text', 'required' => true, 'max_length' => 160],
                        ['name' => 'answer', 'label' => __('Câu trả lời', 'lx-landing'), 'type' => 'textarea', 'required' => true, 'rows' => 3, 'max_length' => 600],
                    ],
                ],
            ],
            'render_callback' => [__CLASS__, 'render_faq'],
        ]);

        // 8. CTA BANNER
        lx_kit_pb_register_block('cta_banner', [
            'label'          => __('Kêu gọi hành động (CTA)', 'lx-landing'),
            'category'       => 'conversion',
            'icon'           => 'dashicons-megaphone',
            'order'          => 80,
            'description'    => __('Khối chốt chuyển đổi nổi bật ở cuối trang với nút hành động chính/phụ.', 'lx-landing'),
            'default_style'  => 'gradient',
            'default_design' => ['bg' => 'white', 'bg_custom' => '', 'padding_top' => 'lg', 'padding_bottom' => 'xl', 'anchor_id' => 'cta', 'css_class' => ''],
            'styles'         => [
                'gradient'   => __('Dải màu thương hiệu', 'lx-landing'),
                'card_light' => __('Khung sáng có viền', 'lx-landing'),
                'split_dark' => __('Nền tối 2 cột', 'lx-landing'),
            ],
            'fields' => [
                ['name' => 'eyebrow', 'label' => __('Nhãn nhỏ', 'lx-landing'), 'type' => 'text', 'max_length' => 50, 'default' => 'Sẵn sàng bắt đầu?'],
                ['name' => 'title', 'label' => __('Tiêu đề chính', 'lx-landing'), 'type' => 'text', 'required' => true, 'max_length' => 110, 'default' => 'Nâng cấp trang web của bạn ngay hôm nay'],
                ['name' => 'desc', 'label' => __('Mô tả ngắn', 'lx-landing'), 'type' => 'textarea', 'rows' => 2, 'max_length' => 260, 'default' => 'Liên hệ để được tư vấn cấu trúc trang phù hợp và nhận bản demo trực quan trong ngày.'],
                ['name' => 'primary_btn', 'label' => __('Nút hành động chính', 'lx-landing'), 'type' => 'link', 'default' => ['text' => 'Liên hệ ngay', 'url' => '#top', 'new_tab' => false]],
                ['name' => 'secondary_btn', 'label' => __('Nút hành động phụ', 'lx-landing'), 'type' => 'link', 'default' => ['text' => 'Gọi tư vấn', 'url' => 'tel:0900000000', 'new_tab' => false]],
                ['name' => 'note', 'label' => __('Ghi chú cam kết phía dưới', 'lx-landing'), 'type' => 'text', 'max_length' => 120, 'default' => 'Không ràng buộc hợp đồng dài hạn • Hỗ trợ kỹ thuật 1-1'],
            ],
            'render_callback' => [__CLASS__, 'render_cta_banner'],
        ]);
    }

    /**
     * Starter layout presets cho trang trống (chỉ dùng 8 block dựng sẵn).
     *
     * @return array<string, array>
     */
    public static function get_starter_layouts()
    {
        return [
            'landing_service' => [
                'label'  => __('Landing Dịch vụ trọn gói', 'lx-landing'),
                'desc'   => __('Hero → Tính năng → Số liệu → Bảng giá → Đánh giá → FAQ → CTA', 'lx-landing'),
                'blocks' => ['hero', 'features', 'stats', 'pricing', 'testimonials', 'faq', 'cta_banner'],
            ],
            'company_about' => [
                'label'  => __('Trang Giới thiệu Doanh nghiệp', 'lx-landing'),
                'desc'   => __('Hero → Giới thiệu 2 cột → Thành tựu → Tính năng → Đánh giá → CTA', 'lx-landing'),
                'blocks' => ['hero', 'about_split', 'stats', 'features', 'testimonials', 'cta_banner'],
            ],
            'quick_promo' => [
                'label'  => __('Trang Chiến dịch ngắn gọn', 'lx-landing'),
                'desc'   => __('Hero → Điểm nổi bật → Bảng giá → CTA', 'lx-landing'),
                'blocks' => ['hero', 'features', 'pricing', 'cta_banner'],
            ],
        ];
    }

    /* ── Block Render Callbacks ────────────────────────────────────────── */

    public static function render_hero(array $data, array $context)
    {
        $badge      = trim((string) ($data['badge'] ?? ''));
        $title      = trim((string) ($data['title'] ?? ''));
        $subtitle   = trim((string) ($data['subtitle'] ?? ''));
        $btn1       = self::render_link($data['primary_btn'] ?? [], $context['style'] === 'dark' ? 'lx-pb-btn lx-pb-btn--accent' : 'lx-pb-btn lx-pb-btn--primary');
        $btn2       = self::render_link($data['secondary_btn'] ?? [], $context['style'] === 'dark' ? 'lx-pb-btn lx-pb-btn--ghost-light' : 'lx-pb-btn lx-pb-btn--outline');
        $highlights = is_array($data['highlights'] ?? null) ? $data['highlights'] : [];
        $has_media  = is_array($data['image'] ?? null) && (!empty($data['image']['url']) || !empty($data['image']['id']));
        $is_preview = !empty($context['preview']);
        $show_media = ($context['style'] !== 'centered' && ($has_media || $is_preview)) || ($context['style'] === 'centered' && $has_media);

        ob_start();
        ?>
        <div class="lx-pb-container">
            <div class="lx-pb-hero-grid lx-pb-hero-grid--<?php echo esc_attr($context['style']); ?><?php echo !$show_media ? ' lx-pb-hero-grid--no-media' : ''; ?>">
                <div class="lx-pb-hero-content">
                    <?php if ($badge !== '') : ?>
                        <span class="lx-pb-pill"><?php echo esc_html($badge); ?></span>
                    <?php endif; ?>
                    <?php if ($title !== '') : ?>
                        <h1 class="lx-pb-h1"><?php echo esc_html($title); ?></h1>
                    <?php endif; ?>
                    <?php if ($subtitle !== '') : ?>
                        <p class="lx-pb-hero-subtitle"><?php echo nl2br(esc_html($subtitle)); ?></p>
                    <?php endif; ?>
                    <?php if ($btn1 !== '' || $btn2 !== '') : ?>
                        <div class="lx-pb-btn-group"><?php echo $btn1 . $btn2; ?></div>
                    <?php endif; ?>
                    <?php if (!empty($highlights)) : ?>
                        <ul class="lx-pb-hero-highlights">
                            <?php foreach ($highlights as $h) :
                                $ht = trim((string) ($h['text'] ?? ''));
                                if ($ht === '') {
                                    continue;
                                }
                                ?>
                                <li><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><span><?php echo esc_html($ht); ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
                <?php if ($show_media) : ?>
                    <div class="lx-pb-hero-media">
                        <?php echo self::render_image($data['image'] ?? [], $title, 'lx-pb-hero-img', 'Chọn ảnh Hero ở bảng bên trái', $is_preview); ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function render_features(array $data, array $context)
    {
        $cols  = in_array((string) ($data['columns'] ?? '3'), ['2', '3', '4'], true) ? (string) $data['columns'] : '3';
        $items = is_array($data['items'] ?? null) ? $data['items'] : [];

        ob_start();
        ?>
        <div class="lx-pb-container">
            <?php echo self::render_section_header($data, 'center'); ?>
            <div class="lx-pb-features-grid lx-pb-features-grid--<?php echo esc_attr($context['style']); ?> lx-pb-cols-<?php echo esc_attr($cols); ?>">
                <?php foreach ($items as $idx => $item) :
                    $icon  = LX_PB_Registry::sanitize_dashicon((string) ($item['icon'] ?? 'dashicons-star-filled'));
                    $title = trim((string) ($item['title'] ?? ''));
                    $desc  = trim((string) ($item['desc'] ?? ''));
                    ?>
                    <article class="lx-pb-feature-card">
                        <?php if ($context['style'] === 'horizontal') : ?>
                            <span class="lx-pb-feature-num"><?php echo esc_html(str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT)); ?></span>
                        <?php else : ?>
                            <div class="lx-pb-feature-icon"><span class="dashicons <?php echo esc_attr($icon); ?>" aria-hidden="true"></span></div>
                        <?php endif; ?>
                        <div class="lx-pb-feature-body">
                            <?php if ($title !== '') : ?>
                                <h3 class="lx-pb-h3"><?php echo esc_html($title); ?></h3>
                            <?php endif; ?>
                            <?php if ($desc !== '') : ?>
                                <p class="lx-pb-card-text"><?php echo nl2br(esc_html($desc)); ?></p>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function render_about_split(array $data, array $context)
    {
        $eyebrow    = trim((string) ($data['eyebrow'] ?? ''));
        $title      = trim((string) ($data['title'] ?? ''));
        $content    = (string) ($data['content'] ?? '');
        $badge_text = trim((string) ($data['badge_text'] ?? ''));
        $bullets    = is_array($data['bullets'] ?? null) ? $data['bullets'] : [];
        $btn        = self::render_link($data['button'] ?? [], 'lx-pb-btn lx-pb-btn--primary');
        $is_preview = !empty($context['preview']);
        $has_media  = is_array($data['image'] ?? null) && (!empty($data['image']['url']) || !empty($data['image']['id']));
        $show_media = $has_media || $is_preview;

        ob_start();
        ?>
        <div class="lx-pb-container">
            <div class="lx-pb-about-grid lx-pb-about-grid--<?php echo esc_attr($context['style']); ?><?php echo !$show_media ? ' lx-pb-about-grid--no-media' : ''; ?>">
                <div class="lx-pb-about-content">
                    <?php if ($eyebrow !== '') : ?>
                        <span class="lx-pb-eyebrow"><?php echo esc_html($eyebrow); ?></span>
                    <?php endif; ?>
                    <?php if ($title !== '') : ?>
                        <h2 class="lx-pb-h2"><?php echo esc_html($title); ?></h2>
                    <?php endif; ?>
                    <?php if (trim(wp_strip_all_tags($content)) !== '') : ?>
                        <div class="lx-pb-prose"><?php echo wp_kses_post($content); ?></div>
                    <?php endif; ?>
                    <?php if (!empty($bullets)) : ?>
                        <ul class="lx-pb-check-list">
                            <?php foreach ($bullets as $b) :
                                $bt = trim((string) ($b['text'] ?? ''));
                                if ($bt === '') {
                                    continue;
                                }
                                ?>
                                <li><span class="dashicons dashicons-yes" aria-hidden="true"></span><span><?php echo esc_html($bt); ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <?php if ($btn !== '') : ?>
                        <div class="lx-pb-btn-group"><?php echo $btn; ?></div>
                    <?php endif; ?>
                </div>
                <?php if ($show_media) : ?>
                    <div class="lx-pb-about-media">
                        <?php echo self::render_image($data['image'] ?? [], $title, 'lx-pb-about-img', 'Chọn ảnh giới thiệu', $is_preview); ?>
                        <?php if ($badge_text !== '') : ?>
                            <div class="lx-pb-floating-badge"><?php echo esc_html($badge_text); ?></div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function render_stats(array $data, array $context)
    {
        $items = is_array($data['items'] ?? null) ? $data['items'] : [];
        $count = max(1, min(4, count($items)));

        ob_start();
        ?>
        <div class="lx-pb-container">
            <?php echo self::render_section_header(['eyebrow' => '', 'title' => $data['title'] ?? '', 'desc' => $data['desc'] ?? ''], 'center'); ?>
            <div class="lx-pb-stats-grid lx-pb-stats-grid--<?php echo esc_attr($context['style']); ?> lx-pb-cols-<?php echo esc_attr((string) $count); ?>">
                <?php foreach ($items as $item) : ?>
                    <div class="lx-pb-stat-item">
                        <div class="lx-pb-stat-value"><?php echo esc_html((string) ($item['value'] ?? '')); ?></div>
                        <div class="lx-pb-stat-label"><?php echo esc_html((string) ($item['label'] ?? '')); ?></div>
                        <?php if (!empty($item['note'])) : ?>
                            <div class="lx-pb-stat-note"><?php echo esc_html((string) $item['note']); ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function render_pricing(array $data, array $context)
    {
        $plans = is_array($data['plans'] ?? null) ? $data['plans'] : [];
        $count = max(1, min(4, count($plans)));

        ob_start();
        ?>
        <div class="lx-pb-container">
            <?php echo self::render_section_header($data, 'center'); ?>
            <div class="lx-pb-pricing-grid lx-pb-pricing-grid--<?php echo esc_attr($context['style']); ?> lx-pb-cols-<?php echo esc_attr((string) $count); ?>">
                <?php foreach ($plans as $plan) :
                    $is_featured = !empty($plan['featured']);
                    $badge       = trim((string) ($plan['badge'] ?? ''));
                    $features    = array_filter(array_map('trim', preg_split('/\r?\n/', (string) ($plan['features_text'] ?? ''))));
                    $btn_text    = trim((string) ($plan['button_text'] ?? ''));
                    $btn_url     = trim((string) ($plan['button_url'] ?? ''));
                    ?>
                    <article class="lx-pb-price-card<?php echo $is_featured ? ' is-featured' : ''; ?>">
                        <?php if ($badge !== '') : ?>
                            <span class="lx-pb-price-badge"><?php echo esc_html($badge); ?></span>
                        <?php endif; ?>
                        <h3 class="lx-pb-price-name"><?php echo esc_html((string) ($plan['name'] ?? '')); ?></h3>
                        <div class="lx-pb-price-amount">
                            <span class="lx-pb-price-num"><?php echo esc_html((string) ($plan['price'] ?? '')); ?></span>
                            <?php if (!empty($plan['period'])) : ?>
                                <span class="lx-pb-price-period"><?php echo esc_html((string) $plan['period']); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($plan['desc'])) : ?>
                            <p class="lx-pb-price-desc"><?php echo esc_html((string) $plan['desc']); ?></p>
                        <?php endif; ?>
                        <?php if (!empty($features)) : ?>
                            <ul class="lx-pb-price-features">
                                <?php foreach ($features as $feat) : ?>
                                    <li><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><span><?php echo esc_html($feat); ?></span></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <?php if ($btn_text !== '' && $btn_url !== '') : ?>
                            <a class="lx-pb-btn lx-pb-btn--block <?php echo $is_featured ? 'lx-pb-btn--primary' : 'lx-pb-btn--outline'; ?>" href="<?php echo esc_url($btn_url); ?>">
                                <?php echo esc_html($btn_text); ?>
                            </a>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function render_testimonials(array $data, array $context)
    {
        $items = is_array($data['items'] ?? null) ? $data['items'] : [];
        $count = max(1, min(3, count($items)));

        ob_start();
        ?>
        <div class="lx-pb-container">
            <?php echo self::render_section_header($data, 'center'); ?>
            <div class="lx-pb-quotes-grid lx-pb-quotes-grid--<?php echo esc_attr($context['style']); ?> lx-pb-cols-<?php echo esc_attr((string) $count); ?>">
                <?php foreach ($items as $item) :
                    $rating = max(1, min(5, (int) ($item['rating'] ?? 5)));
                    $author = trim((string) ($item['author'] ?? ''));
                    $role   = trim((string) ($item['role'] ?? ''));
                    $avatar = is_array($item['avatar'] ?? null) ? $item['avatar'] : [];
                    $has_av = !empty($avatar['url']) || !empty($avatar['id']);
                    $initial = $author !== '' ? mb_strtoupper(mb_substr($author, 0, 1)) : 'K';
                    ?>
                    <article class="lx-pb-quote-card">
                        <div class="lx-pb-stars" aria-label="<?php echo esc_attr($rating . ' trên 5 sao'); ?>">
                            <?php echo esc_html(str_repeat('★', $rating) . str_repeat('☆', 5 - $rating)); ?>
                        </div>
                        <blockquote class="lx-pb-quote-text">“<?php echo nl2br(esc_html((string) ($item['quote'] ?? ''))); ?>”</blockquote>
                        <div class="lx-pb-quote-author">
                            <?php if ($has_av) : ?>
                                <?php echo self::render_image($avatar, $author, 'lx-pb-avatar-img', ''); ?>
                            <?php else : ?>
                                <span class="lx-pb-avatar-fallback" aria-hidden="true"><?php echo esc_html($initial); ?></span>
                            <?php endif; ?>
                            <div>
                                <div class="lx-pb-author-name"><?php echo esc_html($author); ?></div>
                                <?php if ($role !== '') : ?>
                                    <div class="lx-pb-author-role"><?php echo esc_html($role); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function render_faq(array $data, array $context)
    {
        $items = is_array($data['items'] ?? null) ? $data['items'] : [];
        $is_two_col = ($context['style'] === 'two_col');

        ob_start();
        ?>
        <div class="lx-pb-container">
            <div class="lx-pb-faq-wrap <?php echo $is_two_col ? 'lx-pb-faq-wrap--two-col' : 'lx-pb-faq-wrap--single'; ?>">
                <?php echo self::render_section_header($data, $is_two_col ? 'left' : 'center'); ?>
                <div class="lx-pb-accordion" data-lx-pb-accordion>
                    <?php foreach ($items as $idx => $item) :
                        $is_open = ($idx === 0);
                        $ans_id  = esc_attr($context['id'] . '_faq_' . $idx);
                        ?>
                        <div class="lx-pb-faq-item<?php echo $is_open ? ' is-open' : ''; ?>">
                            <button type="button" class="lx-pb-faq-trigger" aria-expanded="<?php echo $is_open ? 'true' : 'false'; ?>" aria-controls="<?php echo $ans_id; ?>">
                                <span><?php echo esc_html((string) ($item['question'] ?? '')); ?></span>
                                <span class="lx-pb-faq-icon" aria-hidden="true"></span>
                            </button>
                            <div class="lx-pb-faq-panel" id="<?php echo $ans_id; ?>"<?php echo $is_open ? '' : ' hidden'; ?>>
                                <div class="lx-pb-faq-answer"><?php echo nl2br(esc_html((string) ($item['answer'] ?? ''))); ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function render_cta_banner(array $data, array $context)
    {
        $eyebrow = trim((string) ($data['eyebrow'] ?? ''));
        $title   = trim((string) ($data['title'] ?? ''));
        $desc    = trim((string) ($data['desc'] ?? ''));
        $note    = trim((string) ($data['note'] ?? ''));
        $is_dark = in_array($context['style'], ['gradient', 'split_dark'], true);

        $btn1 = self::render_link($data['primary_btn'] ?? [], $is_dark ? 'lx-pb-btn lx-pb-btn--light' : 'lx-pb-btn lx-pb-btn--primary');
        $btn2 = self::render_link($data['secondary_btn'] ?? [], $is_dark ? 'lx-pb-btn lx-pb-btn--ghost-light' : 'lx-pb-btn lx-pb-btn--outline');

        ob_start();
        ?>
        <div class="lx-pb-container">
            <div class="lx-pb-cta-box lx-pb-cta-box--<?php echo esc_attr($context['style']); ?>">
                <div class="lx-pb-cta-text">
                    <?php if ($eyebrow !== '') : ?>
                        <span class="lx-pb-cta-eyebrow"><?php echo esc_html($eyebrow); ?></span>
                    <?php endif; ?>
                    <?php if ($title !== '') : ?>
                        <h2 class="lx-pb-cta-title"><?php echo esc_html($title); ?></h2>
                    <?php endif; ?>
                    <?php if ($desc !== '') : ?>
                        <p class="lx-pb-cta-desc"><?php echo nl2br(esc_html($desc)); ?></p>
                    <?php endif; ?>
                    <?php if ($note !== '') : ?>
                        <p class="lx-pb-cta-note"><?php echo esc_html($note); ?></p>
                    <?php endif; ?>
                </div>
                <?php if ($btn1 !== '' || $btn2 !== '') : ?>
                    <div class="lx-pb-btn-group lx-pb-cta-actions"><?php echo $btn1 . $btn2; ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}
