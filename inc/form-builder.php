<?php
/**
 * LX Form Builder (CPT lx_form & Native LX_Kit_UI Fields Configuration)
 *
 * Hoạt động độc lập trên mọi theme WordPress (Flatsome, Elementor, LX Landing...)
 * mà không cần ACF Pro.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Đăng ký Custom Post Type lx_form nếu chưa có (tương thích đa theme).
 */
add_action('init', function () {
    if (!class_exists('WPCF7') || post_type_exists('lx_form')) {
        return;
    }

    register_post_type('lx_form', [
        'label'               => __('LX Form', 'lx-landing'),
        'labels'              => [
            'name'          => _x('LX Forms', 'Post Type General Name', 'lx-landing'),
            'singular_name' => _x('LX Form', 'Post Type Singular Name', 'lx-landing'),
            'menu_name'     => __('LX Forms', 'lx-landing'),
            'all_items'     => __('Tất cả Forms', 'lx-landing'),
            'add_new_item'  => __('Thêm Form mới', 'lx-landing'),
            'add_new'       => __('Thêm mới', 'lx-landing'),
            'edit_item'     => __('Chỉnh sửa Form', 'lx-landing'),
        ],
        'supports'            => ['title'],
        'hierarchical'        => false,
        'public'              => false,
        'publicly_queryable'  => false,
        'exclude_from_search' => true,
        'has_archive'         => false,
        'rewrite'             => false,
        'query_var'           => false,
        'show_ui'             => true,
        'show_in_menu'        => true,
        'menu_position'       => 25,
        'menu_icon'           => 'dashicons-feedback',
        'capability_type'     => 'post',
    ]);
}, 15);

/**
 * Chặn truy cập URL frontend trực tiếp của lx_form.
 */
add_action('template_redirect', function () {
    if (is_singular('lx_form')) {
        wp_safe_redirect(home_url('/'), 301);
        exit;
    }
});

/**
 * Shortcode [lx_form id="..." slug="..."] dùng chung trên mọi theme / Elementor / Flatsome.
 */
if (!shortcode_exists('lx_form')) {
    add_shortcode('lx_form', function ($atts) {
        if (!class_exists('WPCF7')) {
            return '';
        }

        $atts = shortcode_atts([
            'id'   => 0,
            'slug' => '',
        ], $atts, 'lx_form');

        $form_id = absint($atts['id']);
        if (!$form_id && !empty($atts['slug'])) {
            $posts = get_posts([
                'name'           => sanitize_title($atts['slug']),
                'post_type'      => 'lx_form',
                'post_status'    => 'publish',
                'posts_per_page' => 1,
                'fields'         => 'ids',
            ]);
            if (!empty($posts)) {
                $form_id = (int) $posts[0];
            }
        }

        if (!$form_id) {
            return '';
        }

        $cf7_id = (int) get_post_meta($form_id, 'lx_linked_cf7_id', true);
        if (!$cf7_id) {
            return '';
        }

        return do_shortcode('[contact-form-7 id="' . $cf7_id . '"]');
    });
}

/**
 * Nạp CSS & JS dùng chung cho LX Form trên mọi theme.
 */
add_action('wp_enqueue_scripts', function () {
    if (!class_exists('WPCF7')) {
        return;
    }

    $css_path = LX_KIT_PRO_PATH . 'assets/css/lx-kit-form.css';
    if (file_exists($css_path)) {
        wp_enqueue_style(
            'lx-kit-form',
            LX_KIT_PRO_URL . 'assets/css/lx-kit-form.css',
            [],
            (string) filemtime($css_path)
        );
    }

    $js_path = LX_KIT_PRO_PATH . 'assets/js/lx-kit-form.js';
    if (file_exists($js_path)) {
        wp_enqueue_script(
            'lx-kit-form',
            LX_KIT_PRO_URL . 'assets/js/lx-kit-form.js',
            ['jquery'],
            (string) filemtime($js_path),
            true
        );
    }
}, 25);

add_action('lx_kit/init', function() {
    if (!class_exists('WPCF7') || !function_exists('lx_kit_register_field_group')) {
        return;
    }
    
    lx_kit_register_field_group([
        'key' => 'group_lx_form_builder',
        'title' => 'Cấu hình Form',
        'fields' => [
            [
                'key' => 'field_lx_form_custom_title',
                'label' => 'Tiêu đề hiển thị trên Form',
                'name' => 'lx_form_custom_title',
                'type' => 'text',
                'placeholder' => 'Ví dụ: Nhận tư vấn 1 - 1 Miễn phí',
            ],
            [
                'key' => 'field_lx_form_description',
                'label' => 'Ghi chú dưới form',
                'name' => 'lx_form_description',
                'type' => 'textarea',
                'rows' => 2,
            ],
            [
                'key' => 'field_lx_form_style',
                'label' => 'Style Form',
                'name' => 'lx_form_style',
                'type' => 'select',
                'choices' => [
                    'v1' => 'V1 (Border Bottom)',
                    'v2' => 'V2 (Border Box)',
                    'v3' => 'V3 (Layout Icon)',
                ],
                'default_value' => 'v1',
            ],
            [
                'key' => 'field_lx_form_auto_translate',
                'label' => 'Tự động dịch Messages CF7 khi lưu?',
                'name' => 'lx_form_auto_translate',
                'type' => 'true_false',
                'instructions' => 'Sau khi LX Form đồng bộ sang Contact Form 7, hệ thống chỉ tự động dịch các nội dung trong tab Messages của CF7. Không dịch label, placeholder hoặc options của form.',
                'ui' => 1,
                'default_value' => 0,
            ],
            [
                'key' => 'field_lx_form_language',
                'label' => 'Ngôn ngữ dịch Messages CF7',
                'name' => 'lx_form_language',
                'type' => 'select',
                'choices' => [
                    'vi' => 'Tiếng Việt',
                    'en' => 'Tiếng Anh',
                    'ko' => 'Tiếng Hàn',
                    'ja' => 'Tiếng Nhật',
                    'zh-CN' => 'Tiếng Trung giản thể',
                    'zh-TW' => 'Tiếng Trung phồn thể',
                    'km' => 'Tiếng Khmer',
                    'lo' => 'Tiếng Lào',
                    'th' => 'Tiếng Thái',
                    'id' => 'Tiếng Indonesia',
                    'ms' => 'Tiếng Mã Lai',
                    'fr' => 'Tiếng Pháp',
                    'de' => 'Tiếng Đức',
                    'ru' => 'Tiếng Nga',
                    'es' => 'Tiếng Tây Ban Nha',
                    'it' => 'Tiếng Ý',
                    'pt' => 'Tiếng Bồ Đào Nha',
                    'nl' => 'Tiếng Hà Lan',
                    'ar' => 'Tiếng Ả Rập',
                    'hi' => 'Tiếng Hindi',
                ],
                'default_value' => 'vi',
                'conditional_logic' => [
                    [
                        [
                            'field' => 'field_lx_form_auto_translate',
                            'operator' => '==',
                            'value' => '1',
                        ],
                    ],
                ],
            ],
            [
                'key' => 'field_lx_form_submit_text',
                'label' => 'Chữ trên nút gửi',
                'name' => 'lx_form_submit_text',
                'type' => 'text',
                'default_value' => 'Nhận tư vấn ngay',
            ],
            [
                'key' => 'field_lx_form_enable_countdown',
                'label' => 'Sử dụng đếm ngược?',
                'name' => 'lx_form_enable_countdown',
                'type' => 'true_false',
                'ui' => 1,
                'default_value' => 0,
            ],
            [
                'key' => 'field_lx_form_countdown_title',
                'label' => 'Tiêu đề đếm ngược',
                'name' => 'lx_form_countdown_title',
                'type' => 'text',
                'default_value' => 'Thời gian đăng ký còn lại:',
                'conditional_logic' => [
                    [
                        [
                            'field' => 'field_lx_form_enable_countdown',
                            'operator' => '==',
                            'value' => '1',
                        ],
                    ],
                ],
            ],
            [
                'key' => 'field_lx_form_countdown_time',
                'label' => 'Số phút đếm ngược',
                'name' => 'lx_form_countdown_time',
                'type' => 'number',
                'instructions' => 'Nhập số phút đếm ngược còn lại để hối thúc khách mua hàng (ví dụ: 15).',
                'default_value' => 15,
                'min' => 1,
                'conditional_logic' => [
                    [
                        [
                            'field' => 'field_lx_form_enable_countdown',
                            'operator' => '==',
                            'value' => '1',
                        ],
                    ],
                ],
            ],
            [
                'key' => 'field_lx_form_fields',
                'label' => 'Danh sách các trường',
                'name' => 'lx_form_fields',
                'type' => 'repeater',
                'layout' => 'block',
                'button_label' => 'Thêm trường mới',
                'sub_fields' => array_merge([
                    [
                        'key' => 'field_lx_field_label',
                        'label' => 'Nhãn trường (Label)',
                        'name' => 'label',
                        'type' => 'text',
                        'required' => 1,
                    ],
                    [
                        'key' => 'field_lx_field_icon',
                        'label' => 'Icon hiển thị',
                        'name' => 'icon',
                        'type' => 'select',
                        'choices' => [
                            'fas fa-user' => 'Họ tên (User)',
                            'fas fa-phone' => 'Số điện thoại (Phone)',
                            'fas fa-envelope' => 'Email',
                            'fas fa-building' => 'Công ty (Building)',
                            'fas fa-briefcase' => 'Chức vụ (Briefcase)',
                            'fas fa-calendar-alt' => 'Ngày tháng (Calendar)',
                            'fas fa-clock' => 'Thời gian (Clock)',
                            'fas fa-map-marker-alt' => 'Địa điểm (Map)',
                            'fas fa-globe' => 'Website/Quốc gia (Globe)',
                            'fas fa-users' => 'Số người (Users)',
                            'fas fa-hashtag' => 'Số lượng/STT (Hashtag)',
                            'fas fa-money-bill-wave' => 'Ngân sách/Giá (Money)',
                            'fas fa-concierge-bell' => 'Dịch vụ (Service)',
                            'fas fa-edit' => 'Nội dung (Edit)',
                            'fas fa-comment' => 'Lời nhắn (Comment)',
                            'fas fa-cloud-upload-alt' => 'Tải lên (Upload)',
                            'fas fa-link' => 'Liên kết (Link)',
                            'fas fa-venus-mars' => 'Giới tính (Gender)',
                            'fas fa-info-circle' => 'Thông tin thêm (Info)',
                            'fas fa-lock' => 'Mật khẩu (Lock)',
                        ],
                        'default_value' => 'fas fa-user',
                        'conditional_logic' => [
                            [
                                [
                                    'field' => 'field_lx_form_style',
                                    'operator' => '==',
                                    'value' => 'v3',
                                ],
                            ],
                        ],
                    ],
                    [
                        'key' => 'field_lx_field_type',
                        'label' => 'Loại trường',
                        'name' => 'type',
                        'type' => 'select',
                        'choices' => array_merge(
                            [
                                'text' => 'Văn bản (Text)',
                                'tel' => 'Số điện thoại (Tel)',
                                'email' => 'Email',
                                'date' => 'Ngày tháng (Date)',
                                'select' => 'Danh sách thả (Select)',
                                'checkbox' => 'Hộp kiểm (Checkbox)',
                                'radio' => 'Nút chọn (Radio)',
                                'number' => 'Trường số (Number)',
                                'file' => 'Tải lên tệp (File)',
                                'textarea' => 'Đoạn văn (Textarea)',
                                'product_select' => 'Chọn sản phẩm (Radio + Ảnh - Thủ công)',
                            ],
                            class_exists('WooCommerce') ? [
                                'woo_products' => 'Sản phẩm WooCommerce (Tên + Giá + Bán hàng CTF7)',
                            ] : []
                        ),
                        'default_value' => 'text',
                    ],
                    [
                        'key' => 'field_lx_field_placeholder',
                        'label' => 'Gợi ý (Placeholder)',
                        'name' => 'placeholder',
                        'type' => 'text',
                    ],
                    [
                        'key' => 'field_lx_field_required',
                        'label' => 'Bắt buộc?',
                        'name' => 'required',
                        'type' => 'true_false',
                        'ui' => 1,
                    ],
                    [
                        'key' => 'field_lx_field_width',
                        'label' => 'Độ rộng',
                        'name' => 'width',
                        'type' => 'select',
                        'choices' => [
                            '12' => '12 Cột (Đầy đủ)',
                            '6' => '6 Cột (Một nửa)',
                        ],
                        'default_value' => '12',
                        'conditional_logic' => [
                            [
                                [
                                    'field' => 'field_lx_form_style',
                                    'operator' => '!=',
                                    'value' => 'v3',
                                ],
                            ],
                        ],
                    ],
                    [
                        'key' => 'field_lx_field_date_validation',
                        'label' => 'Cài đặt ngày',
                        'name' => 'date_validation',
                        'type' => 'select',
                        'choices' => [
                            '' => 'Tất cả',
                            'future' => 'Bắt đầu từ hiện tại',
                            'over_18' => 'Trên 18 tuổi',
                        ],
                        'default_value' => '',
                        'conditional_logic' => [
                            [
                                [
                                    'field' => 'field_lx_field_type',
                                    'operator' => '==',
                                    'value' => 'date',
                                ],
                            ],
                        ],
                    ],
                    [
                        'key' => 'field_lx_field_file_types',
                        'label' => 'Định dạng tệp cho phép',
                        'name' => 'file_types',
                        'type' => 'checkbox',
                        'choices' => [
                            'docx' => 'DOCX',
                            'xlsx' => 'XLSX',
                            'pdf' => 'PDF',
                            'png' => 'PNG',
                            'jpg' => 'JPG',
                            'jpeg' => 'JPEG',
                            'zip' => 'ZIP',
                        ],
                        'default_value' => ['docx', 'xlsx', 'pdf', 'png', 'jpg', 'jpeg'],
                        'layout' => 'horizontal',
                        'conditional_logic' => [
                            [
                                [
                                    'field' => 'field_lx_field_type',
                                    'operator' => '==',
                                    'value' => 'file',
                                ],
                            ],
                        ],
                    ],
                    [
                        'key' => 'field_lx_field_file_size',
                        'label' => 'Giới hạn dung lượng (MB)',
                        'name' => 'file_size_limit',
                        'type' => 'number',
                        'default_value' => 5,
                        'append' => 'MB',
                        'conditional_logic' => [
                            [
                                [
                                    'field' => 'field_lx_field_type',
                                    'operator' => '==',
                                    'value' => 'file',
                                ],
                            ],
                        ],
                    ],
                    [
                        'key' => 'field_lx_field_min',
                        'label' => 'Giá trị nhỏ nhất (Min)',
                        'name' => 'min_value',
                        'type' => 'number',
                        'conditional_logic' => [
                            [
                                [
                                    'field' => 'field_lx_field_type',
                                    'operator' => '==',
                                    'value' => 'number',
                                ],
                            ],
                        ],
                    ],
                    [
                        'key' => 'field_lx_field_max',
                        'label' => 'Giá trị lớn nhất (Max)',
                        'name' => 'max_value',
                        'type' => 'number',
                        'conditional_logic' => [
                            [
                                [
                                    'field' => 'field_lx_field_type',
                                    'operator' => '==',
                                    'value' => 'number',
                                ],
                            ],
                        ],
                    ],
                    [
                        'key' => 'field_lx_field_options',
                        'label' => 'Các tùy chọn (Mỗi dòng một mục)',
                        'name' => 'options',
                        'type' => 'textarea',
                        'conditional_logic' => [
                            [
                                [
                                    'field' => 'field_lx_field_type',
                                    'operator' => '==',
                                    'value' => 'select',
                                ],
                            ],
                            [
                                [
                                    'field' => 'field_lx_field_type',
                                    'operator' => '==',
                                    'value' => 'checkbox',
                                ],
                            ],
                            [
                                [
                                    'field' => 'field_lx_field_type',
                                    'operator' => '==',
                                    'value' => 'radio',
                                ],
                            ],
                        ],
                    ],
                    [
                        'key' => 'field_lx_field_product_options',
                        'label' => 'Danh sách sản phẩm',
                        'name' => 'product_options',
                        'type' => 'repeater',
                        'conditional_logic' => [
                            [
                                [
                                    'field' => 'field_lx_field_type',
                                    'operator' => '==',
                                    'value' => 'product_select',
                                ],
                            ],
                        ],
                        'layout' => 'table',
                        'button_label' => 'Thêm sản phẩm',
                        'sub_fields' => [
                            [
                                'key' => 'field_lx_field_po_image',
                                'label' => 'Ảnh',
                                'name' => 'image',
                                'type' => 'image',
                                'return_format' => 'url',
                            ],
                            [
                                'key' => 'field_lx_field_po_name',
                                'label' => 'Tên (Sẽ lưu khi gửi)',
                                'name' => 'name',
                                'type' => 'text',
                            ],
                        ],
                    ],
                ], class_exists('WooCommerce') ? [
                    [
                        'key' => 'field_lx_field_woo_manual_select',
                        'label' => 'Lựa chọn sản phẩm mong muốn',
                        'name' => 'woo_manual_select',
                        'type' => 'true_false',
                        'instructions' => 'Gạt bật để chọn các sản phẩm mong muốn, gạt tắt để lấy sản phẩm tự động',
                        'ui' => 1,
                        'ui_on_text' => 'Chọn cụ thể',
                        'ui_off_text' => 'Tự động',
                        'default_value' => 0,
                        'conditional_logic' => [
                            [
                                [
                                    'field' => 'field_lx_field_type',
                                    'operator' => '==',
                                    'value' => 'woo_products',
                                ],
                            ],
                        ],
                    ],
                    [
                        'key' => 'field_lx_field_woo_products_list',
                        'label' => 'Danh sách sản phẩm mong muốn',
                        'name' => 'woo_products_list',
                        'type' => 'post_object',
                        'post_type' => ['product'],
                        'taxonomy' => [],
                        'allow_null' => 0,
                        'multiple' => 1,
                        'return_format' => 'id',
                        'ui' => 1,
                        'instructions' => 'Chọn các sản phẩm WooCommerce bạn muốn hiển thị trong danh sách chọn.',
                        'conditional_logic' => [
                            [
                                [
                                    'field' => 'field_lx_field_type',
                                    'operator' => '==',
                                    'value' => 'woo_products',
                                ],
                                [
                                    'field' => 'field_lx_field_woo_manual_select',
                                    'operator' => '==',
                                    'value' => '1',
                                ],
                            ],
                        ],
                    ],
                    [
                        'key' => 'field_lx_field_woo_show_price',
                        'label' => 'Hiển thị giá sản phẩm?',
                        'name' => 'woo_show_price',
                        'type' => 'true_false',
                        'ui' => 1,
                        'default_value' => 1,
                        'conditional_logic' => [
                            [
                                [
                                    'field' => 'field_lx_field_type',
                                    'operator' => '==',
                                    'value' => 'woo_products',
                                ],
                            ],
                        ],
                    ],
                    [
                        'key' => 'field_lx_field_woo_limit',
                        'label' => 'Giới hạn số sản phẩm hiển thị',
                        'name' => 'woo_limit',
                        'type' => 'number',
                        'placeholder' => 'Để trống nếu lấy tất cả',
                        'conditional_logic' => [
                            [
                                [
                                    'field' => 'field_lx_field_type',
                                    'operator' => '==',
                                    'value' => 'woo_products',
                                ],
                                [
                                    'field' => 'field_lx_field_woo_manual_select',
                                    'operator' => '!=',
                                    'value' => '1',
                                ],
                            ],
                        ],
                    ],
                ] : []),
            ],
            [
                'key' => 'field_lx_form_enable_terms',
                'label' => 'Hiển thị điều khoản?',
                'name' => 'lx_form_enable_terms',
                'type' => 'true_false',
                'ui' => 1,
                'default_value' => 0,
            ],
            [
                'key' => 'field_lx_form_terms_content',
                'label' => 'Nội dung điều khoản',
                'name' => 'lx_form_terms_content',
                'type' => 'wysiwyg',
                'tabs' => 'visual',
                'toolbar' => 'basic',
                'media_upload' => 0,
                'conditional_logic' => [
                    [
                        [
                            'field' => 'field_lx_form_enable_terms',
                            'operator' => '==',
                            'value' => '1',
                        ],
                    ],
                ],
            ],
            [
                'key' => 'field_lx_form_skip_mail',
                'label' => 'Bỏ qua gửi Email?',
                'name' => 'lx_form_skip_mail',
                'type' => 'true_false',
                'instructions' => 'Nếu bật (Yes), hệ thống sẽ cấu hình skip_mail: on và không gửi email thông báo khi có người điền form.',
                'ui' => 1,
                'default_value' => 1,
            ],
            [
                'key' => 'field_lx_form_enable_google_sheet',
                'label' => 'Kết nối Google Sheet?',
                'name' => 'lx_form_enable_google_sheet',
                'type' => 'true_false',
                'instructions' => 'Bật tính năng này để gửi dữ liệu form tới Google Sheet.',
                'ui' => 1,
                'default_value' => 0,
            ],
            [
                'key' => 'field_lx_form_google_sheet_url',
                'label' => 'Google Sheet App Script URL',
                'name' => 'lx_form_google_sheet_url',
                'type' => 'text',
                'placeholder' => 'https://script.google.com/macros/s/.../exec',
                'instructions' => 'Nhập đường dẫn Web App URL của Google Apps Script.',
                'conditional_logic' => [
                    [
                        [
                            'field' => 'field_lx_form_enable_google_sheet',
                            'operator' => '==',
                            'value' => '1',
                        ],
                    ],
                ],
            ],
            [
                'key' => 'field_lx_form_enable_redirect',
                'label' => 'Chuyển hướng sau khi gửi?',
                'name' => 'lx_form_enable_redirect',
                'type' => 'true_false',
                'instructions' => 'Bật tính năng này để chuyển hướng người dùng sang trang khác sau khi gửi form thành công.',
                'ui' => 1,
                'default_value' => 0,
            ],
            [
                'key' => 'field_lx_form_redirect_url',
                'label' => 'URL Chuyển hướng',
                'name' => 'lx_form_redirect_url',
                'type' => 'text',
                'placeholder' => 'https://...',
                'instructions' => 'Nhập đường link trang muốn chuyển hướng đến (ví dụ: Trang Cảm ơn).',
                'conditional_logic' => [
                    [
                        [
                            'field' => 'field_lx_form_enable_redirect',
                            'operator' => '==',
                            'value' => '1',
                        ],
                    ],
                ],
            ],
            [
                'key' => 'field_lx_form_enable_success_popup',
                'label' => 'Hiển thị Popup cảm ơn?',
                'name' => 'lx_form_enable_success_popup',
                'type' => 'true_false',
                'instructions' => 'Bật tính năng này để hiển thị một Pop-up cảm ơn',
                'ui' => 1,
                'default_value' => 0,
            ],
            [
                'key' => 'field_lx_form_success_popup_content',
                'label' => 'Nội dung Popup cảm ơn',
                'name' => 'lx_form_success_popup_content',
                'type' => 'wysiwyg',
                'tabs' => 'all',
                'toolbar' => 'full',
                'media_upload' => 1,
                'instructions' => 'Để trống sẽ dùng nội dung mặc định. Bạn có thể chèn text, hình ảnh hoặc icon vào đây.',
                'conditional_logic' => [
                    [
                        [
                            'field' => 'field_lx_form_enable_success_popup',
                            'operator' => '==',
                            'value' => '1',
                        ],
                    ],
                ],
            ],
        ],
        'location' => [
            [
                [
                    'param' => 'post_type',
                    'operator' => '==',
                    'value' => 'lx_form',
                ],
            ],
        ],
    ]);
});

add_filter('lx_kit/load_field/name=lx_form_language', function($field) {
    $field['choices'] = [
        'en'    => 'English (Tiếng Anh)',
        'vi'    => 'Vietnamese (Tiếng Việt)',
        'ko'    => 'Korean (Tiếng Hàn)',
        'ja'    => 'Japanese (Tiếng Nhật)',
        'zh-CN' => 'Chinese Simplified (Tiếng Trung giản thể)',
        'zh-TW' => 'Chinese Traditional (Tiếng Trung phồn thể)',
        'km'    => 'Khmer (Tiếng Campuchia)',
        'lo'    => 'Lao (Tiếng Lào)',
        'th'    => 'Thai (Tiếng Thái)',
        'id'    => 'Indonesian (Tiếng Indonesia)',
        'ms'    => 'Malay (Tiếng Mã Lai)',
        'fr'    => 'French (Tiếng Pháp)',
        'de'    => 'German (Tiếng Đức)',
        'ru'    => 'Russian (Tiếng Nga)',
        'es'    => 'Spanish (Tiếng Tây Ban Nha)',
        'it'    => 'Italian (Tiếng Ý)',
        'pt'    => 'Portuguese (Tiếng Bồ Đào Nha)',
        'nl'    => 'Dutch (Tiếng Hà Lan)',
        'ar'    => 'Arabic (Tiếng Ả Rập)',
        'hi'    => 'Hindi (Tiếng Hindi)',
    ];

    return $field;
});

/**
 * Ẩn lựa chọn trường woo_products khi WooCommerce chưa được cài đặt / kích hoạt
 */
add_filter('lx_kit/load_field/key=field_lx_field_type', function($field) {
    if (!class_exists('WooCommerce') && isset($field['choices']['woo_products'])) {
        unset($field['choices']['woo_products']);
    }
    return $field;
});

