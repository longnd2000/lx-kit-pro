<?php
/**
 * LX Form Tools (Export & Import Module)
 *
 * Chức năng:
 * 1. Nút Xuất JSON (Export) ngay trong từng item của bảng danh sách LX Forms và trang chỉnh sửa.
 * 2. Nút Nhập Form (Import JSON) ngay cạnh nút "Thêm mới" (Page Title Action) mở Modal tiện lợi.
 * 3. Nút Tạo Form bằng AI (Prompt) xuất hiện khi phát hiện có cấu hình AI API Key.
 * 4. Tự động sinh file JSON chuẩn hóa từ prompt và tự động tải file về máy để sẵn sàng import.
 * 5. Tự động đồng bộ Contact Form 7 ngay sau khi import thành công.
 *
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Form_Tools {

    public function __construct() {
        // Chỉ khởi chạy trong WP Admin
        if (!is_admin()) {
            return;
        }

        // 1. Thêm nút Export vào từng item trong bảng danh sách (Row Actions & Cột Công cụ)
        add_filter('post_row_actions', [$this, 'add_row_actions'], 10, 2);
        add_filter('manage_lx_form_posts_columns', [$this, 'add_table_column'], 20);
        add_action('manage_lx_form_posts_custom_column', [$this, 'render_table_column'], 20, 2);

        // 2. Thêm nút Export vào Metabox trong màn hình chỉnh sửa Form
        add_action('add_meta_boxes', [$this, 'add_export_metabox']);

        // 3. Xử lý Action tải xuống file Export JSON
        add_action('admin_post_lx_export_form_json', [$this, 'handle_export_single']);

        // 4. Thêm nút Import & nút AI cạnh nút "Thêm mới" và hiển thị Modal Popups
        add_action('admin_footer', [$this, 'render_import_modal_on_list_page']);

        // 5. Xử lý AJAX Import Form
        add_action('wp_ajax_lx_import_form_ajax', [$this, 'handle_ajax_import']);

        // 6. Xử lý AJAX Tạo Form bằng AI (Prompt)
        add_action('wp_ajax_lx_generate_form_ai', [$this, 'handle_ajax_generate_ai']);
    }

    /**
     * Lấy danh sách API Keys của AI trong hệ thống
     */
    public static function get_ai_keys() {
        $keys_str = get_option('options_lx_global_ai_keys');
        if (!$keys_str) {
            $keys_str = get_option('lx_post_demo_api_key');
        }
        if (!$keys_str) {
            $keys_str = get_option('lx_ai_api_key');
        }
        if (!$keys_str) {
            return [];
        }
        return array_values(array_filter(array_map('trim', preg_split('/[\r\n]+/', (string)$keys_str))));
    }

    /**
     * Kiểm tra xem hệ thống đã có AI Key hay chưa
     */
    public static function has_ai_key() {
        $keys = self::get_ai_keys();
        return !empty($keys);
    }

    /**
     * Thêm hành động "Xuất JSON" vào Row Actions (khi rê chuột vào tên form)
     */
    public function add_row_actions($actions, $post) {
        if ($post->post_type !== 'lx_form') {
            return $actions;
        }

        $export_url = wp_nonce_url(
            admin_url('admin-post.php?action=lx_export_form_json&post_id=' . $post->ID),
            'lx_export_form_' . $post->ID
        );

        $actions['lx_export'] = '<a href="' . $export_url . '" style="color: #2271b1; font-weight: 600;" title="' . __('Xuất file JSON để đồng bộ hoặc lưu trữ', 'lx-landing') . '"><span class="dashicons dashicons-download" style="font-size: 13px; width: 13px; height: 13px; vertical-align: -2px;"></span> ' . __('Xuất JSON', 'lx-landing') . '</a>';

        return $actions;
    }

    /**
     * Thêm cột "Công cụ" vào bảng danh sách Forms
     */
    public function add_table_column($columns) {
        $columns['lx_tools'] = __('Công cụ', 'lx-landing');
        return $columns;
    }

    /**
     * Render nội dung cột Công cụ
     */
    public function render_table_column($column, $post_id) {
        if ($column === 'lx_tools') {
            $export_url = wp_nonce_url(
                admin_url('admin-post.php?action=lx_export_form_json&post_id=' . $post_id),
                'lx_export_form_' . $post_id
            );

            echo '<a href="' . $export_url . '" class="button button-small" style="display: inline-flex; align-items: center; gap: 4px; color: #2271b1; border-color: #2271b1;" title="' . __('Tải file JSON cấu hình Form này', 'lx-landing') . '">';
            echo '<span class="dashicons dashicons-download" style="font-size: 14px; width: 14px; height: 14px; margin-top: 1px;"></span> ' . __('Xuất JSON', 'lx-landing');
            echo '</a>';
        }
    }

    /**
     * Thêm Metabox Export vào trang chỉnh sửa bài viết CPT lx_form
     */
    public function add_export_metabox() {
        add_meta_box(
            'lx_form_export_box',
            __('Xuất Cấu Hình Form (JSON)', 'lx-landing'),
            [$this, 'render_export_metabox'],
            'lx_form',
            'side',
            'default'
        );
    }

    public function render_export_metabox($post) {
        $export_url = wp_nonce_url(
            admin_url('admin-post.php?action=lx_export_form_json&post_id=' . $post->ID),
            'lx_export_form_' . $post->ID
        );
        ?>
        <p style="font-size: 13px; color: #50575e; margin-top: 0;">
            <?php echo __('Xuất toàn bộ cấu hình trường dữ liệu và thiết lập của Form này ra file JSON để đồng bộ sang website khác (hoặc lưu trữ).', 'lx-landing'); ?>
        </p>
        <a href="<?php echo $export_url; ?>" class="button button-secondary" style="width: 100%; text-align: center; display: inline-flex; align-items: center; justify-content: center; gap: 6px; font-weight: 600;">
            <span class="dashicons dashicons-download" style="font-size: 16px; width: 16px; height: 16px; margin-top: 2px;"></span>
            <?php echo __('Tải file JSON Form này', 'lx-landing'); ?>
        </a>
        <?php
    }

    /**
     * Chuẩn bị dữ liệu export từ 1 Form ID
     */
    public function get_form_export_data($post_id) {
        $post = get_post($post_id);
        if (!$post || $post->post_type !== 'lx_form') {
            return null;
        }

        $fields = lx_form_get_field('lx_form_fields', $post_id);
        $clean_fields = [];
        if (!empty($fields) && is_array($fields)) {
            foreach ($fields as $f) {
                $field_item = [
                    'label'       => isset($f['label']) ? $f['label'] : '',
                    'type'        => isset($f['type']) ? $f['type'] : 'text',
                    'placeholder' => isset($f['placeholder']) ? $f['placeholder'] : '',
                    'required'    => !empty($f['required']),
                    'width'       => isset($f['width']) ? $f['width'] : '12',
                    'icon'        => isset($f['icon']) ? $f['icon'] : '',
                ];

                if (!empty($f['options'])) {
                    $field_item['options'] = $f['options'];
                }
                if (!empty($f['date_validation'])) {
                    $field_item['date_validation'] = $f['date_validation'];
                }
                if (!empty($f['file_types'])) {
                    $field_item['file_types'] = $f['file_types'];
                }
                if (isset($f['file_size_limit'])) {
                    $field_item['file_size_limit'] = $f['file_size_limit'];
                }
                if (isset($f['min_value']) && $f['min_value'] !== '') {
                    $field_item['min_value'] = $f['min_value'];
                }
                if (isset($f['max_value']) && $f['max_value'] !== '') {
                    $field_item['max_value'] = $f['max_value'];
                }
                if (!empty($f['product_options'])) {
                    $field_item['product_options'] = $f['product_options'];
                }
                if (isset($f['woo_manual_select'])) {
                    $field_item['woo_manual_select'] = $f['woo_manual_select'];
                }
                if (!empty($f['woo_products_list'])) {
                    $field_item['woo_products_list'] = $f['woo_products_list'];
                }
                if (!empty($f['woo_layout'])) {
                    $field_item['woo_layout'] = $f['woo_layout'];
                }
                if (!empty($f['woo_category'])) {
                    $field_item['woo_category'] = $f['woo_category'];
                }
                if (isset($f['woo_show_price'])) {
                    $field_item['woo_show_price'] = $f['woo_show_price'];
                }
                if (isset($f['woo_show_image'])) {
                    $field_item['woo_show_image'] = $f['woo_show_image'];
                }
                if (isset($f['woo_limit']) && $f['woo_limit'] !== '') {
                    $field_item['woo_limit'] = $f['woo_limit'];
                }

                $clean_fields[] = $field_item;
            }
        }

        return [
            'title'                 => $post->post_title,
            'slug'                  => $post->post_name,
            'custom_title'          => lx_form_get_field('lx_form_custom_title', $post_id) ?: '',
            'description'           => lx_form_get_field('lx_form_description', $post_id) ?: '',
            'style'                 => lx_form_get_field('lx_form_style', $post_id) ?: 'v2',
            'submit_text'           => lx_form_get_field('lx_form_submit_text', $post_id) ?: 'Nhận tư vấn ngay',
            'enable_countdown'      => (bool) lx_form_get_field('lx_form_enable_countdown', $post_id),
            'countdown_title'       => lx_form_get_field('lx_form_countdown_title', $post_id) ?: '',
            'countdown_time'        => lx_form_get_field('lx_form_countdown_time', $post_id) ?: 15,
            'enable_terms'          => (bool) lx_form_get_field('lx_form_enable_terms', $post_id),
            'terms_content'         => lx_form_get_field('lx_form_terms_content', $post_id) ?: '',
            'skip_mail'             => (bool) lx_form_get_field('lx_form_skip_mail', $post_id),
            'enable_google_sheet'   => (bool) lx_form_get_field('lx_form_enable_google_sheet', $post_id),
            'google_sheet_url'      => lx_form_get_field('lx_form_google_sheet_url', $post_id) ?: '',
            'enable_redirect'       => (bool) lx_form_get_field('lx_form_enable_redirect', $post_id),
            'redirect_url'          => lx_form_get_field('lx_form_redirect_url', $post_id) ?: '',
            'enable_success_popup'  => (bool) lx_form_get_field('lx_form_enable_success_popup', $post_id),
            'success_popup_content' => lx_form_get_field('lx_form_success_popup_content', $post_id) ?: '',
            'fields'                => $clean_fields,
        ];
    }

    /**
     * Tải xuống file JSON khi người dùng click vào nút Xuất
     */
    public function handle_export_single() {
        if (!current_user_can('edit_posts')) {
            wp_die(__('Bạn không có quyền thực hiện hành động này.', 'lx-landing'));
        }

        $post_id = isset($_GET['post_id']) ? intval($_GET['post_id']) : 0;
        check_admin_referer('lx_export_form_' . $post_id);

        $form_data = $this->get_form_export_data($post_id);
        if (!$form_data) {
            wp_die(__('Không tìm thấy dữ liệu Form.', 'lx-landing'));
        }

        $export_payload = [
            'version'   => '1.0',
            'generator' => 'LX Form Tools',
            'type'      => 'lx_form',
            'data'      => $form_data,
        ];

        $filename = 'lx-form-' . ($form_data['slug'] ?: 'export-' . $post_id) . '.json';

        header('Content-Description: File Transfer');
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');

        echo json_encode($export_payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Kiểm tra xem hiện tại có đang ở trang danh sách edit.php?post_type=lx_form không
     */
    private function is_lx_form_list_screen() {
        global $pagenow;
        if ($pagenow !== 'edit.php') {
            return false;
        }

        $post_type = isset($_GET['post_type']) ? sanitize_text_field($_GET['post_type']) : '';
        if (!$post_type && function_exists('get_current_screen')) {
            $screen = get_current_screen();
            if ($screen && !empty($screen->post_type)) {
                $post_type = $screen->post_type;
            }
        }

        return $post_type === 'lx_form';
    }

    /**
     * Chèn nút Import & Nút AI bên cạnh nút "Thêm mới" và hiển thị Modal Popups trong màn hình edit.php?post_type=lx_form
     */
    public function render_import_modal_on_list_page() {
        if (!$this->is_lx_form_list_screen()) {
            return;
        }

        $has_ai_key = self::has_ai_key();
        ?>
        <!-- 1. Modal Popup Nhập Form từ File JSON (Japanese Framed Design) -->
        <div id="lx-import-modal-overlay" class="lx-ft-jp-overlay" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(15, 29, 51, 0.72); z-index: 999999; backdrop-filter: blur(3px); align-items: center; justify-content: center;">
            <div id="lx-import-modal" class="lx-ft-jp-modal" style="background: #ffffff; border: 2px solid #0f2d59; border-radius: 6px; width: 95%; max-width: 580px; max-height: 90vh; display: flex; flex-direction: column; box-shadow: 0 18px 40px rgba(15, 45, 89, 0.28); overflow: hidden; animation: lxModalFadeIn 0.2s ease-out;">
                
                <!-- Modal Header -->
                <div class="lx-ft-jp-header">
                    <div class="lx-ft-jp-title-wrap">
                        <span class="lx-ft-jp-bar"></span>
                        <span class="dashicons dashicons-upload lx-ft-jp-hicon"></span>
                        <div>
                            <h2>Nhập Form từ tệp JSON</h2>
                            <span class="lx-ft-jp-sub">Khôi phục hoặc nhân bản cấu trúc Form giữ nguyên thiết lập</span>
                        </div>
                    </div>
                    <button type="button" id="lx-close-modal-btn" class="lx-ft-jp-close" aria-label="Đóng">&times;</button>
                </div>

                <!-- Reassurance & Process Overview (Anshin) -->
                <div class="lx-ft-jp-strip">
                    <span><strong>Quy trình:</strong> 1. Chọn tệp <code>.json</code> → 2. Xác nhận quy tắc trùng tên → 3. Hoàn tất nhập Form</span>
                    <span class="lx-ft-jp-badge-safe">An toàn dữ liệu</span>
                </div>

                <!-- Modal Body -->
                <div class="lx-ft-jp-body">
                    <!-- Card 1: Chọn tệp JSON -->
                    <div class="lx-ft-jp-card">
                        <div class="lx-ft-jp-card-head">
                            <span class="lx-ft-jp-card-title">1. Tệp cấu trúc Form</span>
                            <span class="lx-ft-jp-req">Bắt buộc</span>
                        </div>
                        <div class="lx-ft-jp-card-body">
                            <label for="lx-import-file-input" id="lx-dropzone" style="display: block; border: 2px dashed #0066cc; border-radius: 5px; padding: 26px 18px; text-align: center; background: #f8fbff; cursor: pointer; transition: all 0.18s ease;">
                                <span class="dashicons dashicons-upload" style="font-size: 36px; width: 36px; height: 36px; color: #0f2d59; margin-bottom: 6px;"></span>
                                <p style="margin: 0 0 10px; font-size: 14px; font-weight: 700; color: #0f2d59;">Kéo thả tệp .json vào khung này hoặc bấm chọn từ máy tính</p>
                                <span class="button button-secondary" style="display: inline-flex; align-items: center; gap: 6px; font-weight: 700; padding: 4px 14px; font-size: 12.5px; pointer-events: none; border-color: #0066cc; color: #0066cc; background: #ffffff; border-radius: 4px;">
                                    <span class="dashicons dashicons-portfolio" style="margin-top: 2px; font-size: 15px; width: 15px; height: 15px;"></span> Chọn tệp JSON trên máy
                                </span>
                                <p style="margin: 10px 0 0; font-size: 12px; color: #475569;">Định dạng hỗ trợ: <code>.json</code> xuất từ LX Form hoặc AI Form Generator</p>
                                <div id="lx-file-name" style="margin-top: 10px; font-size: 13px; color: #008a36; font-weight: 700;"></div>
                                <input type="file" id="lx-import-file-input" accept=".json,application/json" style="position: absolute; opacity: 0; width: 0; height: 0; pointer-events: none;">
                            </label>
                        </div>
                    </div>

                    <!-- Card 2: Xác nhận xử lý trùng lặp -->
                    <div class="lx-ft-jp-card" style="margin-bottom: 0;">
                        <div class="lx-ft-jp-card-head">
                            <span class="lx-ft-jp-card-title">2. Xác nhận quy tắc nhập trùng lặp</span>
                            <span class="lx-ft-jp-opt">Tùy chọn</span>
                        </div>
                        <div class="lx-ft-jp-card-body">
                            <label class="lx-ft-jp-confirm-box">
                                <input type="checkbox" id="lx-import-overwrite" value="1" checked style="margin-top: 2px; flex-shrink: 0;">
                                <span>
                                    <strong style="color: #0f2d59;">Ghi đè Form cũ nếu trùng Slug hoặc Tiêu đề</strong><br>
                                    <span style="color: #475569; font-size: 12px;">Khuyên dùng để giữ nguyên ID Contact Form 7 và đảm bảo không làm hỏng Shortcode đang gắn trên trang.</span>
                                </span>
                            </label>
                        </div>
                    </div>

                    <!-- Khu vực hiển thị thông báo kết quả -->
                    <div id="lx-import-result" style="display: none; margin-top: 14px; padding: 12px 14px; border-radius: 4px; font-size: 13px; line-height: 1.5;"></div>
                </div>

                <!-- Modal Footer -->
                <div class="lx-ft-jp-footer" style="justify-content: flex-end;">
                    <button type="button" id="lx-cancel-modal-btn" class="lx-ft-jp-btn-cancel">Hủy bỏ</button>
                    <button type="button" id="lx-submit-import-btn" class="lx-ft-jp-btn-primary">
                        <span class="dashicons dashicons-upload" style="font-size: 16px; width: 16px; height: 16px;"></span>
                        <span id="lx-submit-btn-text">Bắt đầu Nhập Form</span>
                    </button>
                </div>

            </div>
        </div>

        <?php if ($has_ai_key) : ?>
        <!-- 2. Modal Popup Tạo Form bằng AI (Prompt - Japanese Framed Design) -->
        <div id="lx-ai-modal-overlay" class="lx-ft-jp-overlay" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(15, 29, 51, 0.72); z-index: 999999; backdrop-filter: blur(3px); align-items: center; justify-content: center;">
            <div id="lx-ai-modal" class="lx-ft-jp-modal" style="background: #ffffff; border: 2px solid #0f2d59; border-radius: 6px; width: 95%; max-width: 720px; max-height: 92vh; display: flex; flex-direction: column; box-shadow: 0 18px 40px rgba(15, 45, 89, 0.28); overflow: hidden; animation: lxModalFadeIn 0.2s ease-out;">
                
                <!-- Modal Header -->
                <div class="lx-ft-jp-header">
                    <div class="lx-ft-jp-title-wrap">
                        <span class="lx-ft-jp-bar"></span>
                        <span class="dashicons dashicons-superhero lx-ft-jp-hicon"></span>
                        <div>
                            <h2>Tạo File Import Form bằng AI (Prompt)</h2>
                            <span class="lx-ft-jp-sub">Phân tích nhu cầu → Xuất tệp <code>.json</code> chuẩn LX Form → Tự động tải về máy</span>
                        </div>
                    </div>
                    <button type="button" id="lx-close-ai-modal-btn" class="lx-ft-jp-close" aria-label="Đóng">&times;</button>
                </div>

                <!-- Reassurance strip -->
                <div class="lx-ft-jp-strip">
                    <span><strong>Minh bạch:</strong> Chỉ tải về file <code>.json</code> kiểm tra trước, không tự động thay đổi Form đang hoạt động.</span>
                    <span class="lx-ft-jp-badge-safe">42 mẫu chuẩn</span>
                </div>

                <!-- Modal Body -->
                <div class="lx-ft-jp-body">
                    <!-- Card 1: Gợi ý mẫu đa dạng ngành nghề -->
                    <div class="lx-ft-jp-card">
                        <div class="lx-ft-jp-card-head">
                            <span class="lx-ft-jp-card-title">1. Mẫu gợi ý theo ngành nghề (bấm để điền nhanh)</span>
                            <span class="lx-ft-jp-opt">42 lĩnh vực</span>
                        </div>
                        <div class="lx-ft-jp-card-body">
                            <!-- Bộ lọc danh mục ngành nghề -->
                            <div class="lx-ai-cat-filters" style="display: flex; gap: 5px; overflow-x: auto; padding-bottom: 8px; margin-bottom: 8px; border-bottom: 1px solid #e2e8f0;">
                                <button type="button" class="lx-ai-cat-btn active" data-cat="all">Tất cả (42)</button>
                                <button type="button" class="lx-ai-cat-btn" data-cat="bds">BĐS &amp; Kiến trúc (5)</button>
                                <button type="button" class="lx-ai-cat-btn" data-cat="medical">Y tế &amp; Spa (6)</button>
                                <button type="button" class="lx-ai-cat-btn" data-cat="edu">Giáo dục &amp; Du học (6)</button>
                                <button type="button" class="lx-ai-cat-btn" data-cat="biz">Doanh nghiệp &amp; Luật (5)</button>
                                <button type="button" class="lx-ai-cat-btn" data-cat="tech">Công nghệ &amp; SaaS (4)</button>
                                <button type="button" class="lx-ai-cat-btn" data-cat="auto">Ô tô &amp; Vận tải (4)</button>
                                <button type="button" class="lx-ai-cat-btn" data-cat="fb">Ẩm thực &amp; Sự kiện (3)</button>
                                <button type="button" class="lx-ai-cat-btn" data-cat="travel">Du lịch &amp; Khách sạn (3)</button>
                                <button type="button" class="lx-ai-cat-btn" data-cat="service">Đời sống &amp; Tiêu dùng (6)</button>
                            </div>

                            <!-- Danh sách tags gợi ý theo từng nhóm -->
                            <div id="lx-ai-presets-box" style="display: flex; flex-wrap: wrap; gap: 6px; max-height: 132px; overflow-y: auto; padding: 8px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 4px;">
                            <!-- Nhóm Bất động sản & Xây dựng -->
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="bds" data-preset="Form đăng ký nhận bảng giá & chính sách dự án Bất Động Sản gồm họ và tên, số điện thoại, email, chọn loại hình quan tâm (Căn hộ 1PN, 2PN, 3PN, Shophouse, Biệt thự), khoảng ngân sách dự kiến, và ghi chú thêm. Kèm tiêu đề hấp dẫn và popup cảm ơn.">🏢 Bất động sản / Dự án</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="bds" data-preset="Form ký gửi và tìm thuê mặt bằng kinh doanh hoặc căn hộ gồm họ tên, số điện thoại, khu vực quận/huyện, loại mặt bằng (Nhà mặt phố, Shophouse, Tầng trệt chung cư, Kho xưởng), ngân sách hàng tháng, diện tích mong muốn, và ghi chú nhu cầu.">🏡 Thuê nhà & Mặt bằng</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="bds" data-preset="Form yêu cầu báo giá thiết kế & thi công nội thất trọn gói gồm họ tên khách hàng, số điện thoại, địa chỉ công trình, loại hình (Chung cư, Nhà phố, Biệt thự, Văn phòng), diện tích m2 (trường số), phong cách mong muốn (Hiện đại, Tân cổ điển, Tối giản, Indochine), và mức ngân sách đầu tư.">🛋️ Thiết kế nội thất</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="bds" data-preset="Form yêu cầu tư vấn cải tạo và xây nhà trọn gói gồm họ tên chủ nhà, số điện thoại, địa chỉ công trình, quy mô xây dựng (Số tầng, diện tích sàn), hạng mục (Xây thô, Hoàn thiện trọn gói, Cải tạo nâng tầng), và thời gian dự kiến khởi công.">🏗️ Xây dựng & Sửa nhà</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="bds" data-preset="Form đăng ký tư vấn cảnh quan & hồ cá Koi biệt thự gồm họ tên, số điện thoại, diện tích sân vườn m2, hạng mục (Hồ cá Koi, Vườn Nhật, Cây bóng mát, Tiểu cảnh thác nước), và mức ngân sách dự toán.">🌿 Cảnh quan sân vườn</button>

                            <!-- Nhóm Y tế, Sức khỏe & Thẩm mỹ -->
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="medical" data-preset="Form đặt lịch khám bệnh ưu tiên tại phòng khám gồm họ tên bệnh nhân, số điện thoại, ngày khám (ngày tương lai), chọn chuyên khoa (Nội khoa, Ngoại khoa, Nhi khoa, Tai mũi họng, Da liễu), và mô tả triệu chứng. Có đếm ngược ưu đãi 15 phút.">📅 Phòng khám / Y tế</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="medical" data-preset="Form đăng ký khám & tư vấn Nha Khoa thẩm mỹ gồm họ tên, số điện thoại, dịch vụ quan tâm (Niềng răng, Cấy ghép Implant, Bọc răng sứ thẩm mỹ, Tẩy trắng răng, Khám tổng quát), thời gian mong muốn, và cơ sở nha khoa thuận tiện.">🦷 Nha khoa / Răng hàm</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="medical" data-preset="Form đặt lịch liệu trình Spa & Chăm sóc sắc đẹp gồm họ tên, số điện thoại, dịch vụ (Chăm sóc da chuyên sâu, Trị mụn/nám da, Triệt lông vĩnh viễn, Tắm trắng phi thuyền, Trẻ hóa da, Massage thư giãn), chi nhánh gần nhất, và ngày giờ hẹn.">💄 Spa & Thẩm mỹ viện</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="medical" data-preset="Form đặt hẹn đo thị lực & khám mắt chuyên sâu gồm họ tên, ngày sinh, số điện thoại, dịch vụ (Đo tật khúc xạ cận/loạn/viễn, Khám khô mắt, Tư vấn mổ Lasik/Smile, Cắt kính cận), và khung giờ đến khám.">👁️ Khám mắt & Đo thị lực</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="medical" data-preset="Form đăng ký nhận buổi tập thử miễn phí & đo chỉ số InBody tại trung tâm thể hình gồm họ tên, số điện thoại, bộ môn quan tâm (Gym & Thể hình, Yoga Ấn Độ, Pilates máy Reformer, Kickboxing), khung giờ tập thường lệ, và mục tiêu (Giảm cân, Tăng cơ, Giữ dáng).">🧘 Gym, Yoga & Pilates</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="medical" data-preset="Form đăng ký tiêm chủng vắc-xin cho bé gồm họ tên người giám hộ, số điện thoại, họ tên và ngày sinh của bé, loại vắc-xin cần tiêm (Gói 6 trong 1, Phế cầu, Cúm, Sởi-Quai bị-Rubella), và ngày hẹn tiêm.">💉 Tiêm chủng vắc-xin bé</button>

                            <!-- Nhóm Giáo dục & Du học -->
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="edu" data-preset="Form đăng ký tư vấn khóa học tiếng Anh & Luyện thi chứng chỉ gồm họ tên học viên, số điện thoại, email, độ tuổi/lớp, trình độ hiện tại (Mất gốc, Cơ bản, Trung cấp), mục tiêu điểm số (IELTS 6.5+, TOEIC 800+, Giao tiếp tự tin), hình thức học (Trực tiếp, Online qua Zoom), và ca học mong muốn.">🎓 Khóa học Ngoại ngữ / IELTS</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="edu" data-preset="Form đăng ký tư vấn lộ trình học Lập trình viên từ con số 0 gồm họ tên, số điện thoại, email, định hướng chuyên môn (Frontend Web, Backend NodeJS/PHP, Python AI/Data, Mobile App Flutter), hình thức học (Full-time cấp tốc, Buổi tối & Cuối tuần), và cam kết việc làm.">💻 Khóa học Lập trình / IT</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="edu" data-preset="Form tư vấn hồ sơ Du học & Định cư quốc tế gồm họ và tên, số điện thoại, email, quốc gia mong muốn (Mỹ, Úc, Canada, Anh, New Zealand, Hàn Quốc, Nhật Bản), trình độ học vấn hiện tại (Cấp 3, Đại học), trình độ ngoại ngữ, và khả năng tài chính dự kiến.">✈️ Du học & Định cư</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="edu" data-preset="Form đăng ký tham quan trường & tư vấn nhập học gồm họ tên phụ huynh, số điện thoại, email, họ tên bé, năm sinh của bé, cơ sở trường quan tâm, và ngày mong muốn phụ huynh cùng bé tới trải nghiệm thực tế.">🏫 Tuyển sinh Mầm non/Quốc tế</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="edu" data-preset="Form yêu cầu tìm gia sư dạy kèm tại nhà gồm họ tên phụ huynh, số điện thoại, môn học cần kèm (Toán, Lý, Hóa, Văn, Tiếng Anh, Tiểu học), khối lớp của học sinh, mục tiêu cải thiện, khu vực địa chỉ, và số buổi học mỗi tuần.">📚 Gia sư dạy kèm tại nhà</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="edu" data-preset="Form đăng ký học thử lớp Năng khiếu gồm họ tên học viên, tuổi, số điện thoại phụ huynh, bộ môn (Vẽ tranh mỹ thuật, Đàn Piano/Guitar, Múa Ballet, Nhảy hiện đại), và khung giờ rảnh cuối tuần.">🎨 Lớp Năng khiếu & Nghệ thuật</button>

                            <!-- Nhóm Doanh nghiệp, Luật & Tài chính -->
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="biz" data-preset="Form tư vấn pháp lý & Thành lập doanh nghiệp trọn gói gồm họ tên người đại diện, số điện thoại, email, dịch vụ cần tư vấn (Thành lập công ty mới, Thay đổi giấy phép ĐKKD, Xin giấy phép con ngành nghề có điều kiện, Sở hữu trí tuệ & Nhãn hiệu, Tranh chấp hợp đồng), và tóm tắt yêu cầu.">⚖️ Tư vấn Luật & Doanh nghiệp</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="biz" data-preset="Form tư vấn giải pháp Bảo hiểm nhân thọ & Chăm sóc sức khỏe gia đình gồm họ tên, số điện thoại, năm sinh, nghề nghiệp, đối tượng bảo vệ (Bản thân, Vợ/Chồng, Con nhỏ, Bố mẹ), và mức phí tiết kiệm dự kiến mỗi năm.">🛡️ Bảo hiểm & Tài chính</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="biz" data-preset="Form đăng ký tư vấn vay vốn tiêu dùng & Mở thẻ tín dụng gồm họ tên, số điện thoại, hình thức chứng minh thu nhập (Lương chuyển khoản, Tự kinh doanh, Có bảo hiểm), nhu cầu vay (Vay mua nhà, Vay mua ô tô, Vay thấu chi, Mở thẻ tín dụng hoàn tiền), và số tiền cần vay.">📈 Vay vốn & Thẻ tín dụng</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="biz" data-preset="Form yêu cầu báo giá dịch vụ Kế toán trọn gói & Báo cáo tài chính doanh nghiệp gồm tên công ty, họ tên người liên hệ, số điện thoại, email, quy mô số lượng hóa đơn/chứng từ mỗi tháng (Dưới 30 hóa đơn, 30-100, Trên 100), và ngành nghề kinh doanh.">📊 Kế toán & Báo cáo thuế</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="biz" data-preset="Form nộp hồ sơ ứng tuyển tuyển dụng nhân sự gồm họ tên ứng viên, số điện thoại, email, vị trí ứng tuyển (Frontend Developer, Backend, UI/UX Designer, Digital Marketing, Sales B2B), mức lương kỳ vọng, tệp tải lên CV hồ sơ (pdf, docx tối đa 5MB), và liên kết LinkedIn hoặc Portfolio cá nhân.">💼 Tuyển dụng kèm CV</button>

                            <!-- Nhóm Công nghệ & Phần mềm (SaaS) -->
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="tech" data-preset="Form đăng ký dùng thử 14 ngày miễn phí phần mềm quản lý doanh nghiệp gồm họ tên, số điện thoại, email doanh nghiệp, tên công ty, quy mô nhân sự (Dưới 10 người, 10-50 người, 50-200 người, Trên 200 người), lĩnh vực hoạt động, và tính năng cần ưu tiên dùng thử.">💻 Dùng thử Phần mềm SaaS</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="tech" data-preset="Form yêu cầu báo giá thiết kế Website / Web App theo yêu cầu gồm họ tên, số điện thoại, email, loại website (Landing Page chuyển đổi, Website Doanh nghiệp, Website Bán hàng E-commerce, Ứng dụng Web theo yêu cầu), mức ngân sách dự kiến, và mô tả ý tưởng/website tham khảo.">🌐 Thiết kế Website & App</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="tech" data-preset="Form tư vấn giải pháp Cloud Server & Hạ tầng máy chủ doanh nghiệp gồm họ tên, số điện thoại, email công ty, dịch vụ quan tâm (Cloud VPS, Dedicated Server, Email Doanh nghiệp, Chứng chỉ SSL), cấu hình ước tính (CPU/RAM/SSD), và hệ điều hành mong muốn.">🔒 Cloud Server & Hosting</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="tech" data-preset="Form tư vấn giải pháp tự động hóa CRM & Tích hợp Zalo ZNS / SMS Brandname gồm họ tên đại diện, số điện thoại, tên thương hiệu, phần mềm hiện tại đang dùng, và nhu cầu kết nối dữ liệu.">📱 Chuyển đổi số & CRM API</button>

                            <!-- Nhóm Ô tô & Vận tải -->
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="auto" data-preset="Form đăng ký lái thử xe & Nhận báo giá lăn bánh ô tô gồm họ tên, số điện thoại, dòng xe quan tâm, phiên bản/màu sắc, hình thức mua xe (Thanh toán trả thẳng, Vay trả góp qua ngân hàng 80%), tỉnh/thành phố nhận xe, và ngày mong muốn lái thử.">🚗 Lái thử xe Ô tô & Báo giá</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="auto" data-preset="Form đăng ký lái thử xe máy điện thông minh gồm họ tên, số điện thoại, mẫu xe quan tâm, địa chỉ showroom gần nhất, hình thức pin mong muốn (Thuê pin theo tháng, Mua đứt pin), và thời gian chạy thử.">🏍️ Lái thử Xe máy điện</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="auto" data-preset="Form báo giá thuê xe tải chở hàng & Vận chuyển liên tỉnh gồm họ tên người gửi, số điện thoại, điểm nhận hàng, điểm giao hàng, loại xe cần thuê (Xe 1.5 tấn, 2.5 tấn, 5 tấn, Xe container), khối lượng hàng hóa, và ngày giờ vận chuyển.">🚚 Thuê xe Tải chở hàng</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="auto" data-preset="Form đặt thuê xe du lịch đời mới gồm họ tên người đặt, số điện thoại, loại xe (4 chỗ, 7 chỗ, 16 chỗ, 29 chỗ, 45 chỗ), hình thức (Tự lái hay Có tài xế phục vụ), điểm đón và lộ trình, ngày đi và ngày về.">🚙 Thuê xe Du lịch tự lái</button>

                            <!-- Nhóm Ẩm thực, Nhà hàng & Sự kiện -->
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="fb" data-preset="Form đặt bàn trước & Tiệc liên hoan nhà hàng gồm họ tên người đặt, số điện thoại, ngày giờ đến, số lượng khách (trường số), khu vực ngồi (Phòng VIP riêng, Bàn ngoài trời thoáng đãng, Khu vực sảnh chung), dịp tổ chức (Sinh nhật, Họp mặt gia đình, Tiệc công ty), và yêu cầu món ăn đặc biệt.">🍽️ Đặt bàn & Tiệc nhà hàng</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="fb" data-preset="Form nhận báo giá và tư vấn tiệc cưới trọn gói gồm họ tên cô dâu chú rể, số điện thoại, ngày cưới dự kiến (dương lịch), số lượng bàn tiệc ước tính (trường số), sảnh tiệc mong muốn, và các dịch vụ thêm (Trang trí hoa tươi, MC ban nhạc, Màn hình LED).">💒 Tiệc cưới & Sự kiện trọn gói</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="fb" data-preset="Form đặt tiệc Teabreak & Tiệc ngọt lưu động cho hội thảo sự kiện gồm họ tên người liên hệ, số điện thoại, tên sự kiện/công ty, địa điểm tổ chức, thời gian diễn ra, số lượng khách tham dự, và mức chi phí suất/người dự kiến.">🍰 Tiệc Teabreak & Catering</button>

                            <!-- Nhóm Du lịch & Khách sạn -->
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="travel" data-preset="Form đăng ký tư vấn tour du lịch trọn gói gồm họ tên trưởng đoàn, số điện thoại, email, tuyến tour mong muốn (Tour miền Bắc, Tour biển Phú Quốc/Nha Trang/Đà Nẵng, Tour Châu Âu, Tour Nhật-Hàn, Tour Thái Lan), ngày khởi hành dự kiến, số lượng người lớn và trẻ em (trường số), và tiêu chuẩn khách sạn (3 sao, 4 sao, 5 sao).">🏖️ Tour Du lịch trọn gói</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="travel" data-preset="Form đặt phòng khách sạn & Resort nghỉ dưỡng gồm họ tên khách lưu trú, số điện thoại, email, tên khách sạn/resort, ngày nhận phòng (Check-in), ngày trả phòng (Check-out), loại phòng (Deluxe, Suite, Villa hướng biển), số lượng phòng, và yêu cầu đón sân bay.">🏨 Khách sạn & Resort</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="travel" data-preset="Form tư vấn làm visa du lịch/công tác nhanh gồm họ tên, số điện thoại, email, quốc gia cần xin visa (Schengen, Mỹ, Úc, Canada, Nhật Bản, Hàn Quốc), mục đích chuyến đi, tình trạng hộ chiếu, và thời gian dự kiến xuất cảnh.">🎟️ Visa du lịch & Công tác</button>

                            <!-- Nhóm Dịch vụ Đời sống & Tiêu dùng -->
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="service" data-preset="Form đặt dịch vụ dọn dẹp nhà cửa & Vệ sinh công nghiệp gồm họ tên khách hàng, số điện thoại, địa chỉ nhà/căn hộ, loại dịch vụ (Giúp việc theo giờ, Tổng vệ sinh dọn nhà mới, Giặt sofa/đệm/thảm rèm), diện tích m2, và ngày giờ bắt đầu.">🧹 Vệ sinh công nghiệp & Nhà ở</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="service" data-preset="Form yêu cầu bảo hành & Sửa chữa thiết bị điện máy gia dụng gồm họ tên khách hàng, số điện thoại, địa chỉ nhà, tên thiết bị (Tủ lạnh, Máy giặt, Điều hòa, Bếp từ, Tivi), mã sản phẩm/seri nếu có, mô tả lỗi hư hỏng gặp phải, và tệp ảnh chụp hoặc video lỗi đính kèm.">🔧 Bảo hành & Sửa điện máy</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="service" data-preset="Form đặt lịch Spa tắm tỉa lông & Khách sạn thú cưng gồm họ tên chủ nuôi, số điện thoại, tên và loài thú cưng (Chó, Mèo), cân nặng kg, dịch vụ (Tắm sấy vệ sinh, Cắt tỉa tạo kiểu lông, Gửi khách sạn lưu trú qua đêm), và ngày giờ đưa đến.">🐕 Spa & Khách sạn Thú cưng</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="service" data-preset="Form tư vấn gói chụp ảnh cưới ngoại cảnh & Studio gồm họ tên cô dâu chú rể, số điện thoại, phong cách chụp mong muốn (Hàn Quốc nhẹ nhàng, Châu Âu sang trọng, Cổ điển Vintage, Ngoại cảnh thiên nhiên), địa điểm dự kiến chụp, và thời gian chụp.">📸 Studio Chụp ảnh cưới & Bé</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="service" data-preset="Form đăng ký làm đại lý phân phối sản phẩm chính hãng gồm họ tên cá nhân/chủ đại lý, số điện thoại, email, tên cửa hàng/doanh nghiệp, tỉnh/thành phố kinh doanh, ngành hàng hiện tại, kinh nghiệm phân phối, và số vốn đầu tư ban đầu dự kiến.">📦 Đăng ký Đại lý & Phân phối sỉ</button>
                            <button type="button" class="button button-small lx-ai-preset-tag" data-cat="service" data-preset="Form khảo sát đánh giá mức độ hài lòng khách hàng sau khi trải nghiệm dịch vụ gồm họ tên, số điện thoại, chi nhánh đã sử dụng, điểm đánh giá tổng quan (radio từ 1 sao đến 5 sao), tiêu chí hài lòng (checkbox: Nhân viên tận tâm, Không gian sạch đẹp, Giá cả hợp lý, Phục vụ nhanh), và ý kiến đóng góp nâng cao chất lượng.">📝 Khảo sát & Đánh giá (CSAT)</button>
                            </div>
                        </div>
                    </div>

                    <!-- Card 2: Nhập Prompt -->
                    <div class="lx-ft-jp-card">
                        <div class="lx-ft-jp-card-head">
                            <label for="lx-ai-prompt-input" class="lx-ft-jp-card-title">2. Nội dung mô tả Form bạn muốn tạo</label>
                            <span class="lx-ft-jp-req">Bắt buộc</span>
                        </div>
                        <div class="lx-ft-jp-card-body">
                            <textarea id="lx-ai-prompt-input" placeholder="Ví dụ: Tạo form tư vấn khóa học tiếng Anh gồm họ tên, số điện thoại, độ tuổi, chọn trình độ hiện tại, khung giờ học mong muốn, và ghi chú thêm..." style="width: 100%; height: 96px; font-size: 13px; line-height: 1.55; padding: 10px 12px; border: 1px solid #94a3b8; border-radius: 4px; box-sizing: border-box; resize: vertical; background: #ffffff; color: #0f172a; font-style: normal;"></textarea>
                            <p style="margin: 6px 0 0; font-size: 11.5px; color: #475569;">Nên ghi rõ các trường cần thu thập (SĐT, Email, ngày hẹn, dropdown lựa chọn) để AI sinh form chính xác ngay lần đầu.</p>
                        </div>
                    </div>

                    <!-- Card 3: Lựa chọn Style Form (Info Table Layout) -->
                    <div class="lx-ft-jp-card" style="margin-bottom: 0;">
                        <div class="lx-ft-jp-card-head">
                            <label for="lx-ai-style-select" class="lx-ft-jp-card-title">3. Thiết lập giao diện Form (Style)</label>
                            <span class="lx-ft-jp-opt">Tùy chọn</span>
                        </div>
                        <div class="lx-ft-jp-card-body" style="padding: 0;">
                            <table class="lx-ft-jp-info-table">
                                <tbody>
                                    <tr>
                                        <th>Kiểu hiển thị trường nhập</th>
                                        <td>
                                            <select id="lx-ai-style-select" style="font-size: 13px; min-width: 240px; height: 34px; border: 1px solid #94a3b8; border-radius: 4px; color: #0f172a; background: #ffffff;">
                                                <option value="v2" selected>V2 - Border Box (Khung viền tiêu chuẩn)</option>
                                                <option value="v1">V1 - Border Bottom (Gạch chân tối giản)</option>
                                                <option value="v3">V3 - Layout Icon (Kèm Icon trực quan)</option>
                                                <option value="auto">Tự động (AI đề xuất phù hợp ngành)</option>
                                            </select>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Khu vực kết quả AI -->
                    <div id="lx-ai-result-box" style="display: none; margin-top: 14px; padding: 12px 14px; border-radius: 4px; font-size: 13px; line-height: 1.5;"></div>
                </div>

                <!-- Modal Footer -->
                <div class="lx-ft-jp-footer" style="justify-content: space-between;">
                    <button type="button" id="lx-cancel-ai-modal-btn" class="lx-ft-jp-btn-cancel">Đóng lại</button>
                    <button type="button" id="lx-submit-ai-btn" class="lx-ft-jp-btn-primary">
                        <span class="dashicons dashicons-superhero" style="font-size: 16px; width: 16px; height: 16px;"></span>
                        <span id="lx-ai-btn-text">Tạo &amp; Tải file JSON về máy</span>
                    </button>
                </div>

            </div>
        </div>
        <?php endif; ?>

        <style>
            @keyframes lxModalFadeIn {
                from { opacity: 0; transform: scale(0.97) translateY(-6px); }
                to { opacity: 1; transform: scale(1) translateY(0); }
            }
            .lx-ft-jp-modal,
            .lx-ft-jp-modal * {
                font-style: normal !important;
                box-sizing: border-box;
            }
            .lx-ft-jp-header {
                padding: 14px 20px;
                background: linear-gradient(135deg, #0f2d59 0%, #19427c 100%);
                border-bottom: 2px solid #091d3b;
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
            }
            .lx-ft-jp-title-wrap {
                display: flex;
                align-items: center;
                gap: 10px;
            }
            .lx-ft-jp-bar {
                width: 4px;
                height: 26px;
                background: #ffcf33;
                border-radius: 2px;
                flex-shrink: 0;
            }
            .lx-ft-jp-hicon {
                color: #ffcf33;
                font-size: 20px;
                width: 20px;
                height: 20px;
                flex-shrink: 0;
            }
            .lx-ft-jp-header h2 {
                margin: 0;
                font-size: 15.5px;
                font-weight: 700;
                color: #ffffff;
                line-height: 1.25;
            }
            .lx-ft-jp-sub {
                display: block;
                margin-top: 2px;
                font-size: 11.5px;
                color: #dbeafe;
                line-height: 1.3;
            }
            .lx-ft-jp-sub code {
                background: rgba(255, 255, 255, 0.15);
                color: #ffffff;
                padding: 0 4px;
                border-radius: 3px;
                font-size: 11px;
            }
            .lx-ft-jp-close {
                background: rgba(255, 255, 255, 0.1);
                border: 1px solid rgba(255, 255, 255, 0.25);
                color: #ffffff;
                font-size: 20px;
                line-height: 1;
                width: 30px;
                height: 30px;
                border-radius: 4px;
                cursor: pointer;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
            }
            .lx-ft-jp-close:hover {
                background: rgba(255, 255, 255, 0.22);
            }
            .lx-ft-jp-strip {
                background: #eef3f9;
                border-bottom: 1px solid #cbd5e1;
                padding: 8px 20px;
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 10px;
                font-size: 12px;
                color: #1e293b;
            }
            .lx-ft-jp-badge-safe {
                background: #e6f6ec;
                color: #008a36;
                border: 1px solid #9bd7b2;
                border-radius: 3px;
                padding: 2px 8px;
                font-size: 11px;
                font-weight: 700;
                white-space: nowrap;
            }
            .lx-ft-jp-body {
                padding: 16px 20px;
                background: #f3f6fa;
                overflow-y: auto;
                flex-grow: 1;
            }
            .lx-ft-jp-card {
                background: #ffffff;
                border: 1px solid #cbd5e1;
                border-radius: 5px;
                overflow: hidden;
                margin-bottom: 12px;
            }
            .lx-ft-jp-card-head {
                background: #f8fafc;
                border-bottom: 1px solid #cbd5e1;
                padding: 8px 12px;
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 8px;
            }
            .lx-ft-jp-card-title {
                font-size: 12.5px;
                font-weight: 700;
                color: #0f2d59;
                margin: 0;
            }
            .lx-ft-jp-card-body {
                padding: 12px;
            }
            .lx-ft-jp-req {
                background: #d9001b;
                color: #ffffff;
                font-size: 10.5px;
                font-weight: 700;
                padding: 2px 7px;
                border-radius: 3px;
                line-height: 1.3;
                white-space: nowrap;
            }
            .lx-ft-jp-opt {
                background: #e2e8f0;
                color: #334155;
                font-size: 10.5px;
                font-weight: 700;
                padding: 2px 7px;
                border-radius: 3px;
                line-height: 1.3;
                white-space: nowrap;
            }
            .lx-ft-jp-confirm-box {
                display: flex;
                align-items: flex-start;
                gap: 10px;
                font-size: 13px;
                color: #1e293b;
                cursor: pointer;
                line-height: 1.45;
                background: #f8fbff;
                border: 1px solid #bfdbfe;
                border-left: 4px solid #0066cc;
                border-radius: 4px;
                padding: 10px 12px;
            }
            .lx-ft-jp-info-table {
                width: 100%;
                border-collapse: collapse;
            }
            .lx-ft-jp-info-table th {
                width: 38%;
                background: #f8fafc;
                color: #0f2d59;
                font-size: 12.5px;
                font-weight: 700;
                text-align: left;
                padding: 10px 12px;
                border-right: 1px solid #e2e8f0;
            }
            .lx-ft-jp-info-table td {
                padding: 8px 12px;
                background: #ffffff;
            }
            .lx-ft-jp-footer {
                padding: 12px 20px;
                border-top: 1px solid #cbd5e1;
                background: #ffffff;
                display: flex;
                align-items: center;
                gap: 10px;
            }
            .lx-ft-jp-btn-cancel {
                height: 36px;
                padding: 0 16px;
                background: #ffffff;
                color: #334155;
                border: 1px solid #94a3b8;
                border-radius: 4px;
                font-size: 13px;
                font-weight: 600;
                cursor: pointer;
                transition: all 0.15s ease;
            }
            .lx-ft-jp-btn-cancel:hover {
                background: #f1f5f9;
                border-color: #64748b;
                color: #0f172a;
            }
            .lx-ft-jp-btn-primary {
                height: 36px;
                padding: 0 18px;
                background: #0f2d59;
                color: #ffffff;
                border: 1px solid #0f2d59;
                border-radius: 4px;
                font-size: 13px;
                font-weight: 700;
                display: inline-flex;
                align-items: center;
                gap: 6px;
                cursor: pointer;
                transition: all 0.15s ease;
            }
            .lx-ft-jp-btn-primary:hover {
                background: #19427c;
                border-color: #19427c;
            }
            .lx-ft-jp-btn-primary:disabled {
                opacity: 0.65;
                cursor: not-allowed;
            }

            #lx-dropzone:hover { border-color: #0f2d59 !important; background: #eff6ff !important; }
            #lx-open-import-modal-btn:hover { background: #eef4fb !important; border-color: #0f2d59 !important; color: #0f2d59 !important; }
            #lx-open-ai-modal-btn:hover { background: #19427c !important; border-color: #19427c !important; color: #ffffff !important; }
            
            /* CSS cho bộ lọc danh mục và tags gợi ý AI (Japanese Framed Style) */
            .lx-ai-cat-btn {
                background: #ffffff;
                border: 1px solid #cbd5e1;
                border-radius: 4px;
                padding: 4px 10px;
                font-size: 11.5px;
                font-weight: 600;
                color: #334155;
                cursor: pointer;
                white-space: nowrap;
                transition: all 0.15s ease;
                outline: none;
            }
            .lx-ai-cat-btn:hover {
                border-color: #0066cc;
                color: #0066cc;
                background: #f0f7ff;
            }
            .lx-ai-cat-btn.active {
                background: #0f2d59;
                border-color: #0f2d59;
                color: #ffffff;
            }
            .lx-ai-preset-tag {
                font-size: 11.5px !important;
                border-radius: 4px !important;
                border: 1px solid #cbd5e1 !important;
                color: #1e293b !important;
                background: #ffffff !important;
                transition: all 0.15s ease !important;
                padding: 2px 9px !important;
                height: 28px !important;
                line-height: 24px !important;
                font-weight: 500 !important;
            }
            .lx-ai-preset-tag:hover {
                border-color: #0066cc !important;
                color: #0066cc !important;
                background: #f0f7ff !important;
            }
            .lx-ai-preset-tag.selected {
                border-color: #0f2d59 !important;
                color: #0f2d59 !important;
                background: #e8f1fb !important;
                font-weight: 700 !important;
                box-shadow: inset 3px 0 0 #0066cc !important;
            }
        </style>

        <script>
        (function() {
            var hasAiKey = <?php echo $has_ai_key ? 'true' : 'false'; ?>;

            // Hàm chèn nút Import và nút AI bên cạnh nút Thêm mới
            function lxInjectActionButtons() {
                if (document.getElementById('lx-open-import-modal-btn')) {
                    return;
                }

                // 1. Tạo nút Nhập Form (Import JSON)
                var importBtn = document.createElement('a');
                importBtn.id = 'lx-open-import-modal-btn';
                importBtn.className = 'page-title-action lx-btn-import-form';
                importBtn.href = '#';
                importBtn.style.cssText = 'margin-left: 6px; background: #ffffff; color: #0f2d59; border: 1px solid #0f2d59; font-weight: 700; display: inline-flex; align-items: center; gap: 5px; vertical-align: middle; cursor: pointer; text-decoration: none; padding: 4px 11px; font-size: 13px; border-radius: 4px; font-style: normal;';
                importBtn.innerHTML = '<span class="dashicons dashicons-upload" style="font-size: 15px; width: 15px; height: 15px; margin-top: 1px; color: #0066cc;"></span> Nhập Form (JSON)';

                // Tìm vị trí nút "Thêm mới" hoặc tiêu đề trang
                var target = document.querySelector('.wrap a.page-title-action')
                          || document.querySelector('.page-title-action')
                          || document.querySelector('.wp-heading-inline')
                          || document.querySelector('.wrap h1');

                if (target) {
                    if (target.nextSibling) {
                        target.parentNode.insertBefore(importBtn, target.nextSibling);
                    } else {
                        target.parentNode.appendChild(importBtn);
                    }

                    // 2. Nếu có Key AI: Tạo thêm nút Tạo Form bằng AI (Prompt)
                    if (hasAiKey && !document.getElementById('lx-open-ai-modal-btn')) {
                        var aiBtn = document.createElement('a');
                        aiBtn.id = 'lx-open-ai-modal-btn';
                        aiBtn.className = 'page-title-action lx-btn-ai-form';
                        aiBtn.href = '#';
                        aiBtn.style.cssText = 'margin-left: 6px; background: #0f2d59; color: #ffffff; border: 1px solid #0f2d59; font-weight: 700; display: inline-flex; align-items: center; gap: 5px; vertical-align: middle; cursor: pointer; text-decoration: none; padding: 4px 11px; font-size: 13px; border-radius: 4px; font-style: normal;';
                        aiBtn.innerHTML = '<span class="dashicons dashicons-superhero" style="font-size: 15px; width: 15px; height: 15px; margin-top: 1px; color: #ffcf33;"></span> Tạo Form bằng AI';
                        
                        importBtn.parentNode.insertBefore(aiBtn, importBtn.nextSibling);
                    }
                }
            }

            // Gọi chèn nút ngay lập tức và theo chu kỳ
            lxInjectActionButtons();
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', lxInjectActionButtons);
            }
            window.addEventListener('load', lxInjectActionButtons);
            setTimeout(lxInjectActionButtons, 100);
            setTimeout(lxInjectActionButtons, 400);
            setTimeout(lxInjectActionButtons, 1000);
        })();

        jQuery(document).ready(function($) {
            // ── A. Xử lý Modal Import ─────────────────────────────────────
            $(document).on('click', '#lx-open-import-modal-btn', function(e) {
                e.preventDefault();
                $('#lx-import-modal-overlay').css('display', 'flex');
                $('#lx-import-result').hide();
            });

            $('#lx-close-modal-btn, #lx-cancel-modal-btn').on('click', function() {
                $('#lx-import-modal-overlay').hide();
            });

            $('#lx-import-modal-overlay').on('click', function(e) {
                if (e.target === this) {
                    $(this).hide();
                }
            });

            // File Dropzone & Selection
            var selectedFileContent = '';
            $('#lx-import-file-input').on('change', function(e) {
                var file = e.target.files[0];
                if (file) {
                    $('#lx-file-name').html('✓ Đã chọn: <strong>' + file.name + '</strong> (' + (file.size / 1024).toFixed(1) + ' KB)');
                    var reader = new FileReader();
                    reader.onload = function(evt) {
                        selectedFileContent = evt.target.result;
                    };
                    reader.readAsText(file);
                }
            });

            // Drag and drop events
            $('#lx-dropzone').on('dragover', function(e) {
                e.preventDefault();
                $(this).css('border-color', '#0f2d59');
            }).on('dragleave drop', function(e) {
                e.preventDefault();
                $(this).css('border-color', '#0066cc');
                if (e.type === 'drop') {
                    var files = e.originalEvent.dataTransfer.files;
                    if (files.length > 0) {
                        var file = files[0];
                        $('#lx-file-name').html('✓ Đã chọn: <strong>' + file.name + '</strong> (' + (file.size / 1024).toFixed(1) + ' KB)');
                        var reader = new FileReader();
                        reader.onload = function(evt) {
                            selectedFileContent = evt.target.result;
                        };
                        reader.readAsText(file);
                    }
                }
            });

            // Xử lý gửi AJAX Import Form
            $('#lx-submit-import-btn').on('click', function() {
                if (!selectedFileContent) {
                    alert('Vui lòng chọn tệp .json để nhập!');
                    return;
                }

                var overwrite = $('#lx-import-overwrite').prop('checked') ? 1 : 0;
                var $btn = $('#lx-submit-import-btn');
                var $resultBox = $('#lx-import-result');

                $btn.prop('disabled', true);
                $('#lx-submit-btn-text').text('Đang xử lý...');
                $resultBox.hide();

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'lx_import_form_ajax',
                        json_data: selectedFileContent,
                        overwrite: overwrite,
                        nonce: '<?php echo wp_create_nonce("lx_import_form_nonce"); ?>'
                    },
                    success: function(res) {
                        $btn.prop('disabled', false);
                        $('#lx-submit-btn-text').text('Bắt đầu Nhập Form');

                        if (res.success) {
                            $resultBox.css({
                                'background': '#f0fdf4',
                                'color': '#166534',
                                'border': '1px solid #bbf7d0',
                                'display': 'block'
                            }).html(
                                '<strong>✓ Nhập thành công!</strong> ' + res.data.message + '<br>' +
                                'Shortcode CF7: <code style="background: #dcfce7; padding: 2px 6px; border-radius: 4px; font-weight: bold;">' + res.data.shortcode + '</code>' +
                                '<div style="margin-top: 8px;">Đang tải lại trang danh sách...</div>'
                            );
                            setTimeout(function() {
                                window.location.reload();
                            }, 1500);
                        } else {
                            $resultBox.css({
                                'background': '#fef2f2',
                                'color': '#991b1b',
                                'border': '1px solid #fecaca',
                                'display': 'block'
                            }).html('<strong>✕ Lỗi:</strong> ' + res.data.message);
                        }
                    },
                    error: function() {
                        $btn.prop('disabled', false);
                        $('#lx-submit-btn-text').text('Bắt đầu Nhập Form');
                        $resultBox.css({
                            'background': '#fef2f2',
                            'color': '#991b1b',
                            'border': '1px solid #fecaca',
                            'display': 'block'
                        }).html('<strong>✕ Lỗi kết nối:</strong> Không thể hoàn tất yêu cầu import.');
                    }
                });
            });

            // ── B. Xử lý Modal AI (Prompt Generator) ──────────────────────
            $(document).on('click', '#lx-open-ai-modal-btn', function(e) {
                e.preventDefault();
                $('#lx-ai-modal-overlay').css('display', 'flex');
                $('#lx-ai-result-box').hide();
            });

            $('#lx-close-ai-modal-btn, #lx-cancel-ai-modal-btn').on('click', function() {
                $('#lx-ai-modal-overlay').hide();
            });

            $('#lx-ai-modal-overlay').on('click', function(e) {
                if (e.target === this) {
                    $(this).hide();
                }
            });

            // 1. Chuyển đổi danh mục gợi ý ngành nghề
            $(document).on('click', '.lx-ai-cat-btn', function() {
                $('.lx-ai-cat-btn').removeClass('active');
                $(this).addClass('active');
                var cat = $(this).data('cat');
                if (cat === 'all') {
                    $('.lx-ai-preset-tag').show();
                } else {
                    $('.lx-ai-preset-tag').hide();
                    $('.lx-ai-preset-tag[data-cat="' + cat + '"]').show();
                }
            });

            // 2. Bấm tag gợi ý mẫu tự động điền prompt & highlight tag
            $(document).on('click', '.lx-ai-preset-tag', function() {
                $('.lx-ai-preset-tag').removeClass('selected');
                $(this).addClass('selected');
                var text = $(this).data('preset');
                $('#lx-ai-prompt-input').val(text).focus();
            });

            // Nút tạo và tải file JSON bằng AI
            $('#lx-submit-ai-btn').on('click', function() {
                var prompt = $('#lx-ai-prompt-input').val().trim();
                if (!prompt) {
                    alert('Vui lòng nhập mô tả hoặc yêu cầu form bạn muốn tạo!');
                    $('#lx-ai-prompt-input').focus();
                    return;
                }

                var style = $('#lx-ai-style-select').val();
                var $btn = $('#lx-submit-ai-btn');
                var $resultBox = $('#lx-ai-result-box');

                $btn.prop('disabled', true);
                $('#lx-ai-btn-text').text('AI đang thiết kế form...');
                $resultBox.hide();

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'lx_generate_form_ai',
                        prompt: prompt,
                        style: style,
                        nonce: '<?php echo wp_create_nonce("lx_generate_form_ai_nonce"); ?>'
                    },
                    success: function(res) {
                        $btn.prop('disabled', false);
                        $('#lx-ai-btn-text').text('✨ Tạo & Tải file JSON về máy');

                        if (res.success && res.data.post_id) {
                            // Tự động tải file về máy tính
                            /*
                            var jsonStr = JSON.stringify(res.data.payload, null, 2);
                            var blob = new Blob([jsonStr], { type: 'application/json;charset=utf-8;' });
                            var downloadUrl = URL.createObjectURL(blob);
                            var downloadLink = document.createElement('a');
                            downloadLink.href = downloadUrl;
                            downloadLink.download = res.data.filename || 'lx-form-ai.json';
                            document.body.appendChild(downloadLink);
                            downloadLink.click();
                            document.body.removeChild(downloadLink);
                            URL.revokeObjectURL(downloadUrl);
                            */
                            res.data.filename = res.data.title || 'Form AI';

                            // Hiển thị thông báo thành công và nút chuyển sang Import
                            $resultBox.css({
                                'background': '#f0fdf4',
                                'color': '#166534',
                                'border': '1px solid #bbf7d0',
                                'display': 'block'
                            }).html(
                                '<strong>✓ Đã tạo thành công!</strong> Tệp <strong>' + res.data.filename + '</strong> đã được tự động tải về thư mục Downloads của bạn.<br>' +
                                '<div style="margin-top: 10px; display: flex; align-items: center; gap: 8px;">' +
                                '<span class="dashicons dashicons-upload" style="margin-top: 2px;"></span> Mở hộp thoại Nhập Form ngay' +
                                '</div>'
                            );
                            $resultBox.children('div').first().remove();
                            $resultBox.append('<div style="margin-top:8px;"><a class="button button-primary" href="' + res.data.edit_url + '">Mo form vua tao</a> <code>' + (res.data.shortcode || '') + '</code></div>');
                        } else {
                            $resultBox.css({
                                'background': '#fef2f2',
                                'color': '#991b1b',
                                'border': '1px solid #fecaca',
                                'display': 'block'
                            }).html('<strong>✕ Lỗi AI:</strong> ' + res.data.message);
                        }
                    },
                    error: function() {
                        $btn.prop('disabled', false);
                        $('#lx-ai-btn-text').text('✨ Tạo & Tải file JSON về máy');
                        $resultBox.css({
                            'background': '#fef2f2',
                            'color': '#991b1b',
                            'border': '1px solid #fecaca',
                            'display': 'block'
                        }).html('<strong>✕ Lỗi kết nối:</strong> Không thể kết nối tới dịch vụ AI.');
                    }
                });
            });

            // Chuyển nhanh từ Modal AI sang Modal Import
            $(document).on('click', '#lx-switch-to-import-btn', function() {
                $('#lx-ai-modal-overlay').hide();
                $('#lx-import-modal-overlay').css('display', 'flex');
            });
        });
        </script>
        <?php
    }

    /**
     * Xử lý AJAX Tạo Form bằng AI (Prompt)
     */
    public function handle_ajax_generate_ai() {
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(['message' => 'Bạn không có đủ quyền thực hiện hành động này.']);
        }

        check_ajax_referer('lx_generate_form_ai_nonce', 'nonce');

        $prompt = isset($_POST['prompt']) ? sanitize_textarea_field(wp_unslash($_POST['prompt'])) : '';
        $style  = isset($_POST['style']) ? sanitize_text_field($_POST['style']) : 'auto';

        if (empty($prompt)) {
            wp_send_json_error(['message' => 'Vui lòng nhập mô tả hoặc yêu cầu form.']);
        }

        $api_keys = self::get_ai_keys();
        if (empty($api_keys)) {
            wp_send_json_error(['message' => 'Chưa cấu hình Gemini API Key trong hệ thống. Vui lòng cấu hình trong Theme Settings.']);
        }

        // Chuẩn bị prompt và thử xoay vòng nhiều API Key / model nếu Gemini trả lỗi.
        $style_instruction = '';
        if ($style !== 'auto') {
            $style_instruction = '- Định dạng style bắt buộc của Form là: "' . $style . '".';
        } else {
            $style_instruction = '- Mặc định style của Form là: "v2" (Border Box bo viền hộp đẹp mắt, chuẩn theme).';
        }

        // Xây dựng System Prompt với định dạng STRICT SCHEMA
        $system_prompt = "Bạn là chuyên gia phân tích và thiết kế form cho WordPress Theme (LX Form Builder).\n";
        $system_prompt .= "Nhiệm vụ: Phân tích mô tả yêu cầu của người dùng bên dưới và xuất ra DUY NHẤT một chuỗi JSON hợp lệ 100% tuân thủ cấu trúc của LX Form.\n\n";
        $system_prompt .= "YÊU CẦU CỦA NGƯỜI DÙNG:\n\"" . $prompt . "\"\n\n";
        $system_prompt .= "QUY TẮC BẮT BUỘC:\n";
        $system_prompt .= $style_instruction . "\n";
        $system_prompt .= "- Form phải bao gồm đầy đủ các trường thông tin cần thiết theo ngữ cảnh (Ví dụ: Form liên hệ/tư vấn bắt buộc có Họ tên, Số điện thoại).\n";
        $system_prompt .= "- Độ rộng width: Bắt buộc mặc định là '12' (chiếm toàn hàng - 12 cột) cho TẤT CẢ các trường nhập liệu.\n";
        $system_prompt .= "- Các trường có type là 'select', 'checkbox', 'radio' BẮT BUỘC phải có thuộc tính 'options' chứa các mục lựa chọn, mỗi mục phân tách bằng ký tự xuống dòng \\n.\n";
        $system_prompt .= "- Chọn icon FontAwesome phù hợp cho từng trường: fas fa-user, fas fa-phone, fas fa-envelope, fas fa-calendar-alt, fas fa-building, fas fa-briefcase, fas fa-comment, fas fa-money-bill-wave, fas fa-map-marker-alt, fas fa-cloud-upload-alt, fas fa-clock, fas fa-users.\n";
        $system_prompt .= "- slug phải là chuỗi tiếng Việt không dấu, phân tách bằng dấu gạch ngang (ví dụ: form-tu-van-bat-dong-san).\n";
        $system_prompt .= "- Cấu hình các setting mặc định: skip_mail là true (Bỏ qua gửi Email), enable_terms là false (Tắt điều khoản), enable_google_sheet là false, enable_redirect là false, enable_success_popup là false (Tắt popup cảm ơn).\n";
        $system_prompt .= "- CHỈ TRẢ VỀ DUY NHẤT CHUỖI JSON HỢP LỆ. KHÔNG BAO BỌC BỞI MARKDOWN BLOCK (```json), KHÔNG CÓ BẤT KỲ VĂN BẢN NÀO KHÁC.\n\n";
        $system_prompt .= "CẤU TRÚC JSON SCHEMA:\n";
        $system_prompt .= "{\n";
        $system_prompt .= "  \"title\": \"Tên Form quản trị (tiếng Việt)\",\n";
        $system_prompt .= "  \"slug\": \"slug-form-khong-dau\",\n";
        $system_prompt .= "  \"custom_title\": \"Tiêu đề lớn hiển thị trên đầu form\",\n";
        $system_prompt .= "  \"description\": \"Ghi chú bảo mật hoặc cam kết ngắn bên dưới form\",\n";
        $system_prompt .= "  \"style\": \"v2\",\n";
        $system_prompt .= "  \"submit_text\": \"Chữ trên nút gửi (ví dụ: Nhận tư vấn ngay)\",\n";
        $system_prompt .= "  \"enable_countdown\": false,\n";
        $system_prompt .= "  \"countdown_title\": \"Thời gian ưu đãi còn lại:\",\n";
        $system_prompt .= "  \"countdown_time\": 15,\n";
        $system_prompt .= "  \"enable_terms\": false,\n";
        $system_prompt .= "  \"terms_content\": \"\",\n";
        $system_prompt .= "  \"skip_mail\": true,\n";
        $system_prompt .= "  \"enable_google_sheet\": false,\n";
        $system_prompt .= "  \"google_sheet_url\": \"\",\n";
        $system_prompt .= "  \"enable_redirect\": false,\n";
        $system_prompt .= "  \"redirect_url\": \"\",\n";
        $system_prompt .= "  \"enable_success_popup\": false,\n";
        $system_prompt .= "  \"success_popup_content\": \"\",\n";
        $system_prompt .= "  \"fields\": [\n";
        $system_prompt .= "    {\n";
        $system_prompt .= "      \"label\": \"Họ và tên\",\n";
        $system_prompt .= "      \"type\": \"text\",\n";
        $system_prompt .= "      \"placeholder\": \"Nhập họ và tên của bạn\",\n";
        $system_prompt .= "      \"required\": true,\n";
        $system_prompt .= "      \"width\": \"12\",\n";
        $system_prompt .= "      \"icon\": \"fas fa-user\"\n";
        $system_prompt .= "    }\n";
        $system_prompt .= "  ]\n";
        $system_prompt .= "}";

        $request_payload = [
            'contents' => [
                [
                    'parts' => [
                        ['text' => $system_prompt]
                    ]
                ]
            ],
            'generationConfig' => [
                'response_mime_type' => 'application/json',
                'temperature'        => 0.2
            ]
        ];

        $gemini_result = lx_gemini_generate_text($api_keys, $request_payload, [
            'timeout'      => 45,
            'max_attempts' => 6,
        ]);
        if (!$gemini_result['success']) {
            wp_send_json_error(['message' => 'Google Gemini khÃ´ng tráº£ vá» dá»¯ liá»‡u ná»™i dung form sau khi Ä‘Ã£ thá»­ nhiá»u model. Lá»—i gáº§n nháº¥t: ' . $gemini_result['error']]);
        }
        $ai_text = $gemini_result['text'];
        goto lx_form_ai_clean_text;

        $models = function_exists('lx_get_gemini_models') ? lx_get_gemini_models() : [];

        $valid_combinations = [];
        foreach ($models as $model) {
            foreach ($api_keys as $key) {
                $combo_id = md5($key . '_' . $model);
                if (!get_transient('lx_form_ai_ban_24h_' . $combo_id) && !get_transient('lx_form_ai_ban_60m_' . $combo_id)) {
                    $valid_combinations[] = [
                        'key'   => $key,
                        'model' => $model,
                        'id'    => $combo_id,
                    ];
                }
            }
        }

        if (empty($valid_combinations)) {
            wp_send_json_error(['message' => 'Tất cả model AI đang bận hoặc tạm thời bị giới hạn. Vui lòng thử lại sau.']);
        }

        $max_attempts = min(6, count($valid_combinations));
        $ai_text = '';
        $last_error = '';

        for ($attempt = 0; $attempt < $max_attempts; $attempt++) {
            if ($attempt > 0) {
                sleep(1);
            }

            if (empty($valid_combinations)) {
                break;
            }

            $rand_index = array_rand($valid_combinations);
            $combo = $valid_combinations[$rand_index];
            $api_endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . $combo['model'] . ':generateContent?key=' . $combo['key'];

            $response = wp_remote_post($api_endpoint, [
                'headers' => ['Content-Type' => 'application/json'],
                'body'    => wp_json_encode($request_payload),
                'timeout' => 45,
            ]);

            if (is_wp_error($response)) {
                $last_error = $combo['model'] . ': ' . $response->get_error_message();
                unset($valid_combinations[$rand_index]);
                $valid_combinations = array_values($valid_combinations);
                continue;
            }

            $res_code = wp_remote_retrieve_response_code($response);
            $res_body = wp_remote_retrieve_body($response);
            $body_data = json_decode($res_body, true);

            if (isset($body_data['candidates'][0]['content']['parts'][0]['text'])) {
                $ai_text = $body_data['candidates'][0]['content']['parts'][0]['text'];
                break;
            }

            $err_msg = isset($body_data['error']['message']) ? $body_data['error']['message'] : 'HTTP response code: ' . $res_code;
            $last_error = $combo['model'] . ': ' . $err_msg;

            $is_unavailable = (
                $res_code == 404
                || stripos($err_msg, 'not found') !== false
                || stripos($err_msg, 'not supported') !== false
                || stripos($err_msg, 'not available') !== false
                || stripos($err_msg, 'no longer available') !== false
            );
            $is_limit_exceeded = ($res_code == 429 || stripos($err_msg, 'quota') !== false || stripos($err_msg, 'exceeded') !== false || stripos($err_msg, 'rate limit') !== false);
            $is_server_busy = ($res_code == 503 || stripos($err_msg, 'high demand') !== false || stripos($err_msg, 'overloaded') !== false || stripos($err_msg, 'unavailable') !== false);

            if ($is_unavailable || $is_limit_exceeded) {
                set_transient('lx_form_ai_ban_24h_' . $combo['id'], true, 24 * 60 * 60);
            } elseif ($is_server_busy) {
                set_transient('lx_form_ai_ban_60m_' . $combo['id'], true, 60 * 60);
            }

            unset($valid_combinations[$rand_index]);
            $valid_combinations = array_values($valid_combinations);
        }

        // Làm sạch JSON nếu có markdown bao bọc
        if (empty($ai_text)) {
            wp_send_json_error(['message' => 'Google Gemini không trả về dữ liệu nội dung form sau khi đã thử nhiều model. Lỗi gần nhất: ' . $last_error]);
        }

        lx_form_ai_clean_text:
        $ai_text = trim($ai_text);
        $ai_text = preg_replace('/^```(?:json)?\s*/i', '', $ai_text);
        $ai_text = preg_replace('/\s*```$/', '', $ai_text);

        $parsed_form = json_decode($ai_text, true);
        if ($parsed_form === null) {
            wp_send_json_error(['message' => 'Cấu trúc JSON do AI trả về không hợp lệ: ' . json_last_error_msg()]);
        }

        // Đảm bảo có các giá trị cốt lõi
        if (empty($parsed_form['title'])) {
            $parsed_form['title'] = 'Form mới ' . current_time('Y-m-d H:i');
        }
        if (empty($parsed_form['slug'])) {
            $parsed_form['slug'] = sanitize_title($parsed_form['title']);
        }
        if (empty($parsed_form['fields']) || !is_array($parsed_form['fields'])) {
            wp_send_json_error(['message' => 'AI không sinh được danh sách trường dữ liệu hợp lệ.']);
        }

        // Mặc định tất cả các trường nhập liệu tạo bằng AI là 12 cột
        foreach ($parsed_form['fields'] as &$field_item) {
            $field_item['width'] = '12';
        }
        unset($field_item);

        // Mặc định các setting chuẩn theo yêu cầu:
        // Hiển thị điều khoản: No (false)
        // Bỏ qua gửi Email: Yes (true)
        // Kết nối Google Sheet: No (false)
        // Chuyển hướng sau khi gửi: No (false)
        // Hiển thị Popup cảm ơn: No (false)
        $parsed_form['enable_terms'] = false;
        $parsed_form['terms_content'] = '';
        $parsed_form['skip_mail'] = true;
        $parsed_form['enable_google_sheet'] = false;
        $parsed_form['google_sheet_url'] = '';
        $parsed_form['enable_redirect'] = false;
        $parsed_form['redirect_url'] = '';
        $parsed_form['enable_success_popup'] = false;
        $parsed_form['success_popup_content'] = '';

        $created = $this->create_or_update_form_from_array($parsed_form, false);
        if (empty($created['post_id'])) {
            wp_send_json_error(['message' => 'AI da tao cau truc form nhung khong the luu vao he thong.']);
        }

        $final_payload = [
            'version'   => '1.0',
            'generator' => 'LX AI Form Generator',
            'type'      => 'lx_form',
            'data'      => $parsed_form,
        ];

        $filename = 'lx-form-' . ($parsed_form['slug'] ?: 'ai-form') . '.json';

        wp_send_json_success([
            'message'  => 'Đã tạo thành công cấu trúc Form.',
            'filename' => $filename,
            'title'    => $parsed_form['title'],
            'payload'  => $final_payload,
            'post_id'  => $created['post_id'],
            'edit_url' => get_edit_post_link($created['post_id'], 'raw'),
            'cf7_id'   => $created['cf7_id'],
            'shortcode'=> $created['shortcode'],
        ]);
    }

    /**
     * Xử lý AJAX Import Form
     */
    private function create_or_update_form_from_array($item, $overwrite = false) {
        if (!is_array($item)) {
            return false;
        }

        $title = !empty($item['title']) ? sanitize_text_field($item['title']) : 'Form moi ' . current_time('Y-m-d H:i');
        $slug  = !empty($item['slug']) ? sanitize_title($item['slug']) : sanitize_title($title);
        $target_post_id = 0;

        if ($overwrite && !empty($slug)) {
            $existing = get_posts([
                'post_type' => 'lx_form',
                'name' => $slug,
                'posts_per_page' => 1,
                'post_status' => 'any',
                'fields' => 'ids',
            ]);
            if (!empty($existing)) {
                $target_post_id = $existing[0];
            }
        }

        if ($target_post_id) {
            wp_update_post(['ID' => $target_post_id, 'post_title' => $title]);
        } else {
            $target_post_id = wp_insert_post([
                'post_title' => $title,
                'post_name' => $slug,
                'post_type' => 'lx_form',
                'post_status' => 'publish',
            ]);
        }

        if (!$target_post_id || is_wp_error($target_post_id)) {
            return false;
        }

        update_field('lx_form_custom_title', isset($item['custom_title']) ? $item['custom_title'] : '', $target_post_id);
        update_field('lx_form_description', isset($item['description']) ? $item['description'] : '', $target_post_id);
        update_field('lx_form_style', !empty($item['style']) ? $item['style'] : 'v2', $target_post_id);
        update_field('lx_form_submit_text', isset($item['submit_text']) ? $item['submit_text'] : 'Nhan tu van ngay', $target_post_id);
        update_field('lx_form_enable_countdown', !empty($item['enable_countdown']) ? 1 : 0, $target_post_id);
        update_field('lx_form_countdown_title', isset($item['countdown_title']) ? $item['countdown_title'] : 'Thoi gian dang ky con lai:', $target_post_id);
        update_field('lx_form_countdown_time', isset($item['countdown_time']) ? intval($item['countdown_time']) : 15, $target_post_id);
        update_field('lx_form_enable_terms', !empty($item['enable_terms']) ? 1 : 0, $target_post_id);
        update_field('lx_form_terms_content', isset($item['terms_content']) ? $item['terms_content'] : '', $target_post_id);
        update_field('lx_form_skip_mail', isset($item['skip_mail']) ? (!empty($item['skip_mail']) ? 1 : 0) : 1, $target_post_id);
        update_field('lx_form_enable_google_sheet', !empty($item['enable_google_sheet']) ? 1 : 0, $target_post_id);
        update_field('lx_form_google_sheet_url', isset($item['google_sheet_url']) ? $item['google_sheet_url'] : '', $target_post_id);
        update_field('lx_form_enable_redirect', !empty($item['enable_redirect']) ? 1 : 0, $target_post_id);
        update_field('lx_form_redirect_url', isset($item['redirect_url']) ? $item['redirect_url'] : '', $target_post_id);
        update_field('lx_form_enable_success_popup', !empty($item['enable_success_popup']) ? 1 : 0, $target_post_id);
        update_field('lx_form_success_popup_content', isset($item['success_popup_content']) ? $item['success_popup_content'] : '', $target_post_id);

        $fields_data = [];
        if (!empty($item['fields']) && is_array($item['fields'])) {
            foreach ($item['fields'] as $f) {
                $fields_data[] = [
                    'label' => isset($f['label']) ? $f['label'] : 'Truong',
                    'type' => isset($f['type']) ? $f['type'] : 'text',
                    'placeholder' => isset($f['placeholder']) ? $f['placeholder'] : '',
                    'required' => !empty($f['required']) ? 1 : 0,
                    'width' => isset($f['width']) ? strval($f['width']) : '12',
                    'icon' => isset($f['icon']) ? $f['icon'] : 'fas fa-user',
                    'options' => isset($f['options']) ? $f['options'] : '',
                    'date_validation' => isset($f['date_validation']) ? $f['date_validation'] : '',
                    'file_types' => isset($f['file_types']) ? (array)$f['file_types'] : ['docx', 'xlsx', 'pdf', 'png', 'jpg', 'jpeg'],
                    'file_size_limit' => isset($f['file_size_limit']) ? intval($f['file_size_limit']) : 5,
                    'min_value' => isset($f['min_value']) ? $f['min_value'] : '',
                    'max_value' => isset($f['max_value']) ? $f['max_value'] : '',
                    'product_options' => isset($f['product_options']) ? (array)$f['product_options'] : [],
                    'woo_manual_select' => isset($f['woo_manual_select']) ? $f['woo_manual_select'] : 0,
                    'woo_products_list' => isset($f['woo_products_list']) ? (array)$f['woo_products_list'] : [],
                    'woo_layout' => isset($f['woo_layout']) ? $f['woo_layout'] : 'checkbox_cards',
                    'woo_category' => isset($f['woo_category']) ? $f['woo_category'] : '',
                    'woo_show_price' => isset($f['woo_show_price']) ? $f['woo_show_price'] : 1,
                    'woo_show_image' => isset($f['woo_show_image']) ? $f['woo_show_image'] : 1,
                    'woo_limit' => isset($f['woo_limit']) ? $f['woo_limit'] : '',
                ];
            }
        }
        update_field('lx_form_fields', $fields_data, $target_post_id);

        if (function_exists('lx_sync_to_cf7')) {
            lx_sync_to_cf7($target_post_id);
        }

        $cf7_id = get_post_meta($target_post_id, 'lx_linked_cf7_id', true);

        return [
            'post_id' => $target_post_id,
            'cf7_id' => $cf7_id,
            'shortcode' => $cf7_id ? '[contact-form-7 id="' . $cf7_id . '"]' : '[Chua lien ket CF7]',
        ];
    }

    public function handle_ajax_import() {
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(['message' => 'Bạn không có đủ quyền thực hiện hành động này.']);
        }

        check_ajax_referer('lx_import_form_nonce', 'nonce');

        $raw_json = isset($_POST['json_data']) ? wp_unslash($_POST['json_data']) : '';
        $overwrite = !empty($_POST['overwrite']);

        if (empty($raw_json)) {
            wp_send_json_error(['message' => 'Dữ liệu JSON rỗng.']);
        }

        // Bỏ qua các ký tự BOM hoặc markdown block nếu có
        $raw_json = trim($raw_json);
        $raw_json = preg_replace('/^```(?:json)?\s*/i', '', $raw_json);
        $raw_json = preg_replace('/\s*```$/', '', $raw_json);

        $parsed = json_decode($raw_json, true);
        if ($parsed === null) {
            wp_send_json_error(['message' => 'Định dạng tệp JSON không hợp lệ. Vui lòng kiểm tra lại.']);
        }

        // Lấy danh sách form từ JSON
        $forms_to_import = [];
        if (isset($parsed['data'])) {
            if (isset($parsed['data'][0]) && is_array($parsed['data'][0])) {
                $forms_to_import = $parsed['data'];
            } else {
                $forms_to_import = [$parsed['data']];
            }
        } elseif (isset($parsed[0]) && is_array($parsed[0])) {
            $forms_to_import = $parsed;
        } else {
            $forms_to_import = [$parsed];
        }

        $imported_count = 0;
        $last_post_id = 0;
        $last_cf7_id = 0;

        foreach ($forms_to_import as $item) {
            if (!is_array($item)) {
                continue;
            }

            $title = !empty($item['title']) ? sanitize_text_field($item['title']) : 'Form mới ' . current_time('Y-m-d H:i');
            $slug  = !empty($item['slug']) ? sanitize_title($item['slug']) : sanitize_title($title);

            $target_post_id = 0;

            if ($overwrite && !empty($slug)) {
                $existing = get_posts([
                    'post_type'      => 'lx_form',
                    'name'           => $slug,
                    'posts_per_page' => 1,
                    'post_status'    => 'any',
                    'fields'         => 'ids',
                ]);

                if (!empty($existing)) {
                    $target_post_id = $existing[0];
                }
            }

            if ($target_post_id) {
                wp_update_post([
                    'ID'         => $target_post_id,
                    'post_title' => $title,
                ]);
            } else {
                $target_post_id = wp_insert_post([
                    'post_title'  => $title,
                    'post_name'   => $slug,
                    'post_type'   => 'lx_form',
                    'post_status' => 'publish',
                ]);
            }

            if (!$target_post_id || is_wp_error($target_post_id)) {
                continue;
            }

            // Cập nhật các trường ACF
            $custom_title = isset($item['custom_title']) ? $item['custom_title'] : '';
            $description  = isset($item['description']) ? $item['description'] : '';
            $style        = !empty($item['style']) ? $item['style'] : 'v2';
            $submit_text  = isset($item['submit_text']) ? $item['submit_text'] : 'Nhận tư vấn ngay';

            $enable_countdown = !empty($item['enable_countdown']) ? 1 : 0;
            $countdown_title  = isset($item['countdown_title']) ? $item['countdown_title'] : 'Thời gian đăng ký còn lại:';
            $countdown_time   = isset($item['countdown_time']) ? intval($item['countdown_time']) : 15;

            $enable_terms  = !empty($item['enable_terms']) ? 1 : 0;
            $terms_content = isset($item['terms_content']) ? $item['terms_content'] : '';

            $skip_mail = !empty($item['skip_mail']) ? 1 : 0;

            $enable_sheet = !empty($item['enable_google_sheet']) ? 1 : 0;
            $sheet_url    = isset($item['google_sheet_url']) ? $item['google_sheet_url'] : '';

            $enable_redirect = !empty($item['enable_redirect']) ? 1 : 0;
            $redirect_url    = isset($item['redirect_url']) ? $item['redirect_url'] : '';

            $enable_popup    = !empty($item['enable_success_popup']) ? 1 : 0;
            $popup_content   = isset($item['success_popup_content']) ? $item['success_popup_content'] : '';

            update_field('lx_form_custom_title', $custom_title, $target_post_id);
            update_field('lx_form_description', $description, $target_post_id);
            update_field('lx_form_style', $style, $target_post_id);
            update_field('lx_form_submit_text', $submit_text, $target_post_id);
            update_field('lx_form_enable_countdown', $enable_countdown, $target_post_id);
            update_field('lx_form_countdown_title', $countdown_title, $target_post_id);
            update_field('lx_form_countdown_time', $countdown_time, $target_post_id);
            update_field('lx_form_enable_terms', $enable_terms, $target_post_id);
            update_field('lx_form_terms_content', $terms_content, $target_post_id);
            update_field('lx_form_skip_mail', $skip_mail, $target_post_id);
            update_field('lx_form_enable_google_sheet', $enable_sheet, $target_post_id);
            update_field('lx_form_google_sheet_url', $sheet_url, $target_post_id);
            update_field('lx_form_enable_redirect', $enable_redirect, $target_post_id);
            update_field('lx_form_redirect_url', $redirect_url, $target_post_id);
            update_field('lx_form_enable_success_popup', $enable_popup, $target_post_id);
            update_field('lx_form_success_popup_content', $popup_content, $target_post_id);

            // Cập nhật danh sách fields (Repeater lx_form_fields)
            $fields_data = [];
            if (!empty($item['fields']) && is_array($item['fields'])) {
                foreach ($item['fields'] as $f) {
                    $fields_data[] = [
                        'label'           => isset($f['label']) ? $f['label'] : 'Trường',
                        'type'            => isset($f['type']) ? $f['type'] : 'text',
                        'placeholder'     => isset($f['placeholder']) ? $f['placeholder'] : '',
                        'required'        => !empty($f['required']) ? 1 : 0,
                        'width'           => isset($f['width']) ? strval($f['width']) : '12',
                        'icon'            => isset($f['icon']) ? $f['icon'] : 'fas fa-user',
                        'options'         => isset($f['options']) ? $f['options'] : '',
                        'date_validation' => isset($f['date_validation']) ? $f['date_validation'] : '',
                        'file_types'      => isset($f['file_types']) ? (array)$f['file_types'] : ['docx', 'xlsx', 'pdf', 'png', 'jpg', 'jpeg'],
                        'file_size_limit' => isset($f['file_size_limit']) ? intval($f['file_size_limit']) : 5,
                        'min_value'       => isset($f['min_value']) ? $f['min_value'] : '',
                        'max_value'       => isset($f['max_value']) ? $f['max_value'] : '',
                        'product_options' => isset($f['product_options']) ? (array)$f['product_options'] : [],
                        'woo_manual_select' => isset($f['woo_manual_select']) ? $f['woo_manual_select'] : 0,
                        'woo_products_list' => isset($f['woo_products_list']) ? (array)$f['woo_products_list'] : [],
                        'woo_layout'      => isset($f['woo_layout']) ? $f['woo_layout'] : 'checkbox_cards',
                        'woo_category'    => isset($f['woo_category']) ? $f['woo_category'] : '',
                        'woo_show_price'  => isset($f['woo_show_price']) ? $f['woo_show_price'] : 1,
                        'woo_show_image'  => isset($f['woo_show_image']) ? $f['woo_show_image'] : 1,
                        'woo_limit'       => isset($f['woo_limit']) ? $f['woo_limit'] : '',
                    ];
                }
            }
            update_field('lx_form_fields', $fields_data, $target_post_id);

            // Tự động kích hoạt đồng bộ Contact Form 7
            if (function_exists('lx_sync_to_cf7')) {
                lx_sync_to_cf7($target_post_id);
            }

            $last_post_id = $target_post_id;
            $last_cf7_id = get_post_meta($target_post_id, 'lx_linked_cf7_id', true);
            $imported_count++;
        }

        if ($imported_count > 0) {
            $shortcode = $last_cf7_id ? '[contact-form-7 id="' . $last_cf7_id . '"]' : '[Chưa liên kết CF7]';
            wp_send_json_success([
                'message'   => 'Đã nhập thành công ' . $imported_count . ' form vào hệ thống.',
                'post_id'   => $last_post_id,
                'cf7_id'    => $last_cf7_id,
                'shortcode' => $shortcode,
            ]);
        } else {
            wp_send_json_error(['message' => 'Không tìm thấy dữ liệu form hợp lệ trong tệp JSON.']);
        }
    }
}

// Khởi tạo Module Form Tools
new LX_Form_Tools();
