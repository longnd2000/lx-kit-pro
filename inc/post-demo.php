<?php
if (!defined('ABSPATH')) exit;

/**
 * LX Post Demo Generator Module
 * Hỗ trợ tạo hàng loạt bài viết / sản phẩm / module demo chất lượng cao
 * Tự động hóa 100%: Tự động phân tích lĩnh vực và tạo danh mục tương ứng
 * Tải ảnh mạng thật chuẩn tỉ lệ và đảm bảo 100% không trùng lặp
 */

class LX_Post_Demo
{
    private $taxonomy_map = [
        'post'           => 'category',
        'product'        => 'product_cat',
        'lx_project'     => 'lx_project_cat',
        'lx_service'     => 'lx_service_cat',
        'lx_faq'         => 'lx_faq_cat',
        'lx_testimonial' => 'lx_testimonial_cat',
        'lx_team'        => 'lx_department',
        'lx_partner'     => 'lx_partner_cat',
        'lx_branch'      => 'lx_city',
        'lx_pricing'     => 'lx_pricing_cat',
        'lx_document'    => 'lx_document_cat',
    ];

    private function get_target_language_name($lang_code)
    {
        $map = [
            'vi' => 'Tiếng Việt (Vietnamese)',
            'en' => 'English (Tiếng Anh)',
            'ja' => 'Japanese (Tiếng Nhật - 日本語)',
            'ko' => 'Korean (Tiếng Hàn - 한국어)',
            'zh' => 'Chinese (Tiếng Trung - 中文)',
            'fr' => 'French (Tiếng Pháp - Français)',
            'de' => 'German (Tiếng Đức - Deutsch)',
            'es' => 'Spanish (Tiếng Tây Ban Nha - Español)',
            'it' => 'Italian (Tiếng Ý - Italiano)',
            'pt' => 'Portuguese (Tiếng Bồ Đào Nha - Português)',
            'th' => 'Thai (Tiếng Thái - ภาษาไทย)',
            'ru' => 'Russian (Tiếng Nga - Русский)',
        ];
        return $map[$lang_code] ?? 'Tiếng Việt (Vietnamese)';
    }

    public function __construct()
    {
        add_action('admin_menu', [$this, 'add_submenu'], 30);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('wp_ajax_lx_post_demo_generate_content', [$this, 'ajax_generate_content']);
        add_action('wp_ajax_lx_post_demo_generate_section', [$this, 'ajax_generate_section']);
        add_action('wp_ajax_lx_post_demo_create_single_post', [$this, 'ajax_create_single_post']);
    }

    public function register_settings()
    {
        // Obsolete setting register
    }

    public function add_submenu()
    {
        add_submenu_page(
            'lx-kit-pro',
            'LX Post Demo',
            'Post Demo',
            'manage_options',
            'lx-post-demo',
            [$this, 'render_admin_page'],
            3
        );
    }

    /**
     * Lấy danh sách toàn bộ Post Type modules được hỗ trợ trong theme
     */
    public function get_supported_modules()
    {
        $modules = [
            'post' => [
                'name'         => 'post',
                'label'        => 'Bài viết Tin tức (post)',
                'taxonomy'     => 'category',
                'has_seo'      => true,
                'has_image'    => true,
                'is_cpt'       => false,
                'is_internal'  => false,
                'placeholder'  => 'Ví dụ: Mỹ phẩm & Chăm sóc da, Thời trang nam, Bất động sản nghỉ dưỡng...',
            ],
        ];

        if (class_exists('WooCommerce')) {
            $modules['product'] = [
                'name'         => 'product',
                'label'        => 'Sản phẩm WooCommerce (product)',
                'taxonomy'     => 'product_cat',
                'has_seo'      => true,
                'has_image'    => true,
                'is_cpt'       => false,
                'is_internal'  => false,
                'placeholder'  => 'Ví dụ: Mỹ phẩm thiên nhiên, Đồ gia dụng thông minh, Phụ kiện điện thoại...',
            ];
        }

        $cpts = [
            'lx_project' => [
                'module'       => 'project',
                'label'        => 'Dự án / Công trình (lx_project)',
                'taxonomy'     => 'lx_project_cat',
                'has_image'    => true,
                'is_internal'  => false,
                'placeholder'  => 'Ví dụ: Thiết kế nội thất biệt thự, Thi công cảnh quan khu nghỉ dưỡng...',
            ],
            'lx_service' => [
                'module'       => 'service',
                'label'        => 'Dịch vụ / Giải pháp (lx_service)',
                'taxonomy'     => 'lx_service_cat',
                'has_image'    => true,
                'is_internal'  => false,
                'placeholder'  => 'Ví dụ: Dịch vụ chăm sóc sắc đẹp, Tư vấn pháp lý doanh nghiệp, Nha khoa thẩm mỹ...',
            ],
            'lx_faq' => [
                'module'       => 'faq',
                'label'        => 'Hỏi đáp / FAQs (lx_faq)',
                'taxonomy'     => 'lx_faq_cat',
                'has_image'    => false,
                'is_internal'  => true,
                'placeholder'  => 'Ví dụ: Chính sách bán hàng & bảo hành, Quy định giao hàng và đổi trả...',
            ],
            'lx_testimonial' => [
                'module'       => 'testimonial',
                'label'        => 'Đánh giá khách hàng (lx_testimonial)',
                'taxonomy'     => 'lx_testimonial_cat',
                'has_image'    => true,
                'is_internal'  => true,
                'placeholder'  => 'Ví dụ: Khách hàng mua căn hộ cao cấp, Phản hồi khách hàng sử dụng mỹ phẩm...',
            ],
            'lx_team' => [
                'module'       => 'team',
                'label'        => 'Đội ngũ nhân sự (lx_team)',
                'taxonomy'     => 'lx_department',
                'has_image'    => true,
                'is_internal'  => true,
                'placeholder'  => 'Ví dụ: Bác sĩ chuyên khoa da liễu, Đội ngũ kỹ sư xây dựng, Luật sư tư vấn...',
            ],
            'lx_partner' => [
                'module'       => 'partner',
                'label'        => 'Đối tác & Thương hiệu (lx_partner)',
                'taxonomy'     => 'lx_partner_cat',
                'has_image'    => true,
                'is_internal'  => true,
                'placeholder'  => 'Ví dụ: Thương hiệu thiết bị cao cấp, Hãng công nghệ đồng hành...',
            ],
            'lx_branch' => [
                'module'       => 'branch',
                'label'        => 'Chi nhánh & Đại lý (lx_branch)',
                'taxonomy'     => 'lx_city',
                'has_image'    => true,
                'is_internal'  => true,
                'placeholder'  => 'Ví dụ: Chuỗi showroom nội thất tại Hà Nội & TP.HCM, Hệ thống phòng khám...',
            ],
            'lx_pricing' => [
                'module'       => 'pricing',
                'label'        => 'Bảng giá / Gói cước (lx_pricing)',
                'taxonomy'     => 'lx_pricing_cat',
                'has_image'    => false,
                'is_internal'  => true,
                'placeholder'  => 'Ví dụ: Bảng giá dịch vụ phòng gym, Gói thiết kế website, Bảng giá khám bệnh...',
            ],
            'lx_document' => [
                'module'       => 'document',
                'label'        => 'Tài liệu / Catalogue (lx_document)',
                'taxonomy'     => 'lx_document_cat',
                'has_image'    => true,
                'is_internal'  => true,
                'placeholder'  => 'Ví dụ: Catalogue thiết bị vệ sinh, Hồ sơ năng lực công ty, Cẩm nang sử dụng...',
            ],
        ];

        foreach ($cpts as $pt_slug => $cpt_info) {
            $is_active = true;
            if (function_exists('lx_is_module_active')) {
                $is_active = lx_is_module_active($cpt_info['module']);
            }
            if ($is_active && (post_type_exists($pt_slug) || did_action('init'))) {
                $modules[$pt_slug] = [
                    'name'         => $pt_slug,
                    'label'        => $cpt_info['label'],
                    'taxonomy'     => $cpt_info['taxonomy'],
                    'has_seo'      => false,
                    'has_image'    => $cpt_info['has_image'],
                    'is_cpt'       => true,
                    'is_internal'  => $cpt_info['is_internal'],
                    'placeholder'  => $cpt_info['placeholder'],
                ];
            }
        }

        // Tùy chọn tạo danh mục độc lập nếu cần
        $modules['category_post'] = [
            'name'         => 'category_post',
            'label'        => 'Tạo Danh mục bài viết độc lập (category_post)',
            'taxonomy'     => 'category',
            'has_seo'      => false,
            'has_image'    => false,
            'is_cpt'       => false,
            'is_internal'  => false,
            'placeholder'  => 'Ví dụ: Thời trang nam, Phong cách sống, Sức khỏe gia đình...',
        ];

        if (class_exists('WooCommerce')) {
            $modules['category_product'] = [
                'name'         => 'category_product',
                'label'        => 'Tạo Danh mục sản phẩm độc lập (category_product)',
                'taxonomy'     => 'product_cat',
                'has_seo'      => false,
                'has_image'    => true,
                'is_cpt'       => false,
                'is_internal'  => false,
                'placeholder'  => 'Ví dụ: Kem dưỡng da, Sữa rửa mặt, Serum phục hồi...',
            ];
        }

        return $modules;
    }

    public function render_admin_page()
    {
        $api_keys_str = get_option('options_lx_global_ai_keys');
        if (!$api_keys_str) {
            $api_keys_str = get_option('lx_post_demo_api_key');
        }
        $api_keys = array_values(array_filter(array_map('trim', preg_split('/[\r\n]+/', (string)$api_keys_str))));
        $has_api_key = !empty($api_keys);

        $supported_modules = $this->get_supported_modules();

?>
        <div class="wrap" style="max-width: 1400px; margin-top: 20px; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, 'Open Sans', 'Helvetica Neue', sans-serif;">
            <h1 style="font-size: 26px; font-weight: 700; color: #111; margin-bottom: 5px; display: flex; align-items: center; gap: 8px;">
                LX Post Demo
            </h1>
            <p style="color: #666; font-size: 14px; margin-bottom: 20px;">
                Tạo demo tự động hoàn toàn: Tự động phân tích lĩnh vực, tự động tạo danh mục tương ứng & tải ảnh mạng thật không trùng lặp.
            </p>

            <div style="display: flex; flex-wrap: wrap; gap: 30px;">
                <!-- Left Column -->
                <div style="flex: 1; min-width: 360px; max-width: 520px;">
                    <!-- API Key Warning -->
                    <?php if (!$has_api_key) : ?>
                        <div class="notice notice-warning inline" style="padding: 15px; border-radius: 6px; border-left-width: 4px; margin-bottom: 20px;">
                            <p style="margin: 0; font-size: 14px; font-weight: 500; color: #7d5a00;">
                                ⚠️ <strong>Chưa cấu hình API Key:</strong> Vui lòng cấu hình Gemini API Key tại phần <a href="<?php echo admin_url('admin.php?page=lx-kit-pro'); ?>" style="font-weight: 700; text-decoration: underline;">Cấu hình AI (LX Kit Pro)</a>.
                            </p>
                        </div>
                    <?php endif; ?>

                    <div class="card" style="background: #fff; padding: 25px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0,0,0,0.04); border: 1px solid #e5e5e5; margin-bottom: 20px; max-width: 100%;">
                        <h2 style="font-size: 18px; font-weight: 600; color: #222; margin-top: 0; margin-bottom: 20px; border-bottom: 1px solid #f0f0f0; padding-bottom: 10px;">
                            Cấu hình tạo Demo tự động
                        </h2>

                        <form id="lx_post_demo_form">
                            <!-- Banner thông báo tự động hóa 100% -->
                            <div style="margin-bottom: 20px; background: #f0fdf4; border: 1px solid #bbf7d0; padding: 12px 14px; border-radius: 6px; font-size: 13px; color: #166534; display: flex; align-items: flex-start; gap: 10px; line-height: 1.5;">
                                <span style="font-size: 18px; line-height: 1;">⚡</span>
                                <div>
                                    <strong style="display: block; font-size: 13px; margin-bottom: 2px;">Tự động tạo danh mục 100%</strong>
                                    Hệ thống AI sẽ tự động phân tích lĩnh vực mong muốn, chia nhánh và tự động tạo mới các Danh mục tương ứng chuẩn xác. Khách hàng không cần phải tạo hay chọn danh mục thủ công.
                                </div>
                            </div>

                            <div style="margin-bottom: 20px;">
                                <label style="display: block; font-weight: 600; margin-bottom: 8px; font-size: 14px; color: #333;">* Loại dữ liệu (Post Type / Module)</label>
                                <select id="lx_demo_post_type" style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px; height: auto;" <?php disabled(!$has_api_key); ?>>
                                    <?php
                                    foreach ($supported_modules as $slug => $mod) {
                                        echo '<option value="' . esc_attr($slug) . '">' . esc_html($mod['label']) . '</option>';
                                    }
                                    ?>
                                </select>
                            </div>

                            <div style="margin-bottom: 20px;">
                                <label style="display: block; font-weight: 600; margin-bottom: 8px; font-size: 14px; color: #333;">* Lĩnh vực / Chủ đề mong muốn</label>
                                <input type="text" id="lx_demo_subject" placeholder="Ví dụ: Mỹ phẩm chăm sóc da, Phụ kiện điện thoại..." style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px; box-sizing: border-box;" required <?php disabled(!$has_api_key); ?>>
                                <p class="description" style="margin-top: 5px; color: #777; font-size: 12px;">
                                    Chỉ cần nhập tên ngành nghề, thương hiệu hoặc chủ đề. AI sẽ tự động xây dựng bài viết, danh mục và ảnh tương ứng.
                                </p>
                            </div>

                            <div style="margin-bottom: 20px;">
                                <label style="display: block; font-weight: 600; margin-bottom: 8px; font-size: 14px; color: #333;">* Ngôn ngữ nội dung (Language)</label>
                                <select id="lx_demo_language" style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px; height: auto;" <?php disabled(!$has_api_key); ?>>
                                    <option value="vi" selected>🇻🇳 Tiếng Việt (Vietnamese - Mặc định)</option>
                                    <option value="en">🇬🇧 English (Tiếng Anh)</option>
                                    <option value="ja">🇯🇵 Japanese (Tiếng Nhật - 日本語)</option>
                                    <option value="ko">🇰🇷 Korean (Tiếng Hàn - 한국어)</option>
                                    <option value="zh">🇨🇳 Chinese (Tiếng Trung - 中文)</option>
                                    <option value="fr">🇫🇷 French (Tiếng Pháp - Français)</option>
                                    <option value="de">🇩🇪 German (Tiếng Đức - Deutsch)</option>
                                    <option value="es">🇪🇸 Spanish (Tiếng Tây Ban Nha - Español)</option>
                                    <option value="it">🇮🇹 Italian (Tiếng Ý - Italiano)</option>
                                    <option value="pt">🇵🇹 Portuguese (Tiếng Bồ Đào Nha - Português)</option>
                                    <option value="th">🇹🇭 Thai (Tiếng Thái - ภาษาไทย)</option>
                                    <option value="ru">🇷🇺 Russian (Tiếng Nga - Русский)</option>
                                </select>
                                <p class="description" style="margin-top: 5px; color: #777; font-size: 12px;">
                                    AI sẽ tạo toàn bộ tiêu đề, danh mục, mô tả và nội dung 100% theo ngôn ngữ bạn chọn.
                                </p>
                            </div>

                            <div style="margin-bottom: 20px;" id="lx_mode_wrap">
                                <label style="display: block; font-weight: 600; margin-bottom: 8px; font-size: 14px; color: #333;">* Chế độ tạo nội dung</label>
                                <select id="lx_demo_generation_mode" style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px; height: auto;" <?php disabled(!$has_api_key); ?>>
                                    <option value="quick">Tạo nhanh nội dung thực tế (Nội dung 300 - 500 từ theo ngôn ngữ đã chọn, tạo cực nhanh)</option>
                                    <option value="seo_optimized">Bài viết chuẩn SEO chuyên sâu (Tự động viết theo dàn ý H2, 1000 - 1500 từ)</option>
                                </select>
                                <p id="lx_demo_mode_desc" class="description" style="margin-top: 5px; color: #666; font-size: 12px;">
                                    Tạo nhanh nội dung thực tế: AI viết bài hoàn chỉnh 300 - 500 từ theo đúng ngôn ngữ đã chọn, dùng được ngay trên website thật, tạo siêu nhanh chỉ 1-2s/bài.
                                </p>
                            </div>

                            <div style="margin-bottom: 20px;" id="lx_status_wrap">
                                <label style="display: block; font-weight: 600; margin-bottom: 8px; font-size: 14px; color: #333;">* Trạng thái bài viết</label>
                                <select id="lx_demo_post_status" style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px; height: auto;" <?php disabled(!$has_api_key); ?>>
                                    <option value="publish">Công bố (Publish)</option>
                                    <option value="draft">Bản nháp (Draft)</option>
                                </select>
                            </div>

                            <div style="margin-bottom: 25px;">
                                <label id="lx_demo_post_count_label" style="display: block; font-weight: 600; margin-bottom: 8px; font-size: 14px; color: #333;">* Số lượng tạo (1 - 20)</label>
                                <input type="number" id="lx_demo_post_count" min="1" max="20" value="5" style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px; box-sizing: border-box;" required <?php disabled(!$has_api_key); ?>>
                            </div>

                            <div>
                                <button type="submit" id="lx_btn_generate_posts" class="button button-primary button-large" style="height: 48px; padding: 0 28px; font-size: 15px; font-weight: 600; border-radius: 6px; background: #2271b1; border-color: #2271b1; display: inline-flex; align-items: center; gap: 8px;" <?php disabled(!$has_api_key); ?>>
                                    <span>⚡ Bắt đầu tạo Demo tự động</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div> <!-- End Left Column -->

                <!-- Right Column -->
                <div style="flex: 2; min-width: 420px;">
                    <!-- Live Status Logs Panel -->
                    <div class="card" id="lx_demo_logs_card" style="background: #1e1e1e; color: #2ecc71; padding: 25px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0,0,0,0.15); border: 1px solid #333; margin-bottom: 20px; display: none; max-width: 100%;">
                        <h3 style="margin-top: 0; margin-bottom: 15px; font-size: 16px; font-weight: 600; color: #aaa; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 1px solid #333; padding-bottom: 12px; display: flex; justify-content: space-between; align-items: center;">
                            Tiến trình tạo Demo tự động
                            <span class="spinner" id="lx_demo_spinner" style="float: none; margin: 0; background-color: #2ecc71; border-radius: 50%;"></span>
                        </h3>
                        <div id="lx_demo_logs" style="font-family: 'Courier New', Courier, monospace; font-size: 15px; line-height: 1.8; max-height: 340px; overflow-y: auto;"></div>
                    </div>

                    <!-- Results Card -->
                    <div class="card" id="lx_demo_results_card" style="background: #fff; padding: 25px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0,0,0,0.04); border: 1px solid #e5e5e5; display: none; max-width: 100%;">
                        <h3 style="font-size: 18px; font-weight: 600; color: #222; margin-top: 0; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 1px solid #f0f0f0;">
                            Danh sách dữ liệu demo đã tạo thành công
                        </h3>
                        <table class="wp-list-table widefat fixed striped" style="box-shadow: none; border: 1px solid #f0f0f0;">
                            <thead>
                                <tr>
                                    <th scope="col" style="font-weight: 600; width: 70px;">ID</th>
                                    <th scope="col" style="font-weight: 600; width: 75px;">Ảnh</th>
                                    <th scope="col" style="font-weight: 600;">Tiêu đề bài viết / Mục</th>
                                    <th scope="col" style="font-weight: 600; width: 170px;">Danh mục tự động</th>
                                    <th scope="col" style="font-weight: 600; width: 130px;">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody id="lx_demo_results_tbody"></tbody>
                        </table>
                    </div>
                </div> <!-- End Right Column -->
            </div> <!-- End Flex Container -->
        </div>

        <script>
            var lxDemoApiKeysCount = <?php echo count($api_keys); ?>;
            var lxSupportedModules = <?php echo json_encode($supported_modules); ?>;

            jQuery(document).ready(function($) {
                var globalStartTime = 0;
                var currentKeyIndex = 0;
                var currentModelIndex = 0;
                var lxDetailedTitles = [];

                // Quản lý Key & Model hạn mức
                function banKeyModel(keyIndex, modelIndex) {
                    var banKey = 'lx_ban_' + keyIndex + '_' + modelIndex;
                    localStorage.setItem(banKey, Date.now());
                }

                function tempBanKeyModel(keyIndex, modelIndex) {
                    var tempBanKey = 'lx_temp_ban_' + keyIndex + '_' + modelIndex;
                    localStorage.setItem(tempBanKey, Date.now());
                }

                function isKeyModelBanned(keyIndex, modelIndex) {
                    var banKey = 'lx_ban_' + keyIndex + '_' + modelIndex;
                    var bannedTime = localStorage.getItem(banKey);
                    if (bannedTime) {
                        var elapsed = Date.now() - parseInt(bannedTime);
                        if (elapsed < 86400000) {
                            return true;
                        } else {
                            localStorage.removeItem(banKey);
                        }
                    }

                    var tempBanKey = 'lx_temp_ban_' + keyIndex + '_' + modelIndex;
                    var tempBannedTime = localStorage.getItem(tempBanKey);
                    if (tempBannedTime) {
                        var elapsedTemp = Date.now() - parseInt(tempBannedTime);
                        if (elapsedTemp < 3600000) {
                            return true;
                        } else {
                            localStorage.removeItem(tempBanKey);
                        }
                    }
                    return false;
                }

                function moveToNextValidKeyModel() {
                    var totalModels = 5;
                    var attempts = 0;
                    var maxAttempts = Math.max(1, lxDemoApiKeysCount) * totalModels;

                    while (attempts < maxAttempts) {
                        currentKeyIndex++;
                        if (currentKeyIndex >= lxDemoApiKeysCount) {
                            currentKeyIndex = 0;
                            currentModelIndex++;
                        }
                        if (currentModelIndex >= totalModels) {
                            currentModelIndex = 0;
                        }

                        if (!isKeyModelBanned(currentKeyIndex, currentModelIndex)) {
                            return true;
                        }
                        attempts++;
                    }
                    return false;
                }

                var $form = $('#lx_post_demo_form');
                var $submitBtn = $('#lx_btn_generate_posts');
                var $logsCard = $('#lx_demo_logs_card');
                var $logs = $('#lx_demo_logs');
                var $spinner = $('#lx_demo_spinner');
                var $resultsCard = $('#lx_demo_results_card');
                var $tbody = $('#lx_demo_results_tbody');
                var $postTypeSelect = $('#lx_demo_post_type');
                var $generationModeSelect = $('#lx_demo_generation_mode');
                var $postCountInput = $('#lx_demo_post_count');
                var $postCountLabel = $('#lx_demo_post_count_label');
                var $subjectInput = $('#lx_demo_subject');

                function updatePostTypeView() {
                    var pt = $postTypeSelect.val();
                    var mod = lxSupportedModules[pt] || {};
                    var isSeoSupported = !!mod.has_seo;

                    if (mod.placeholder) {
                        $subjectInput.attr('placeholder', mod.placeholder);
                    }

                    if (isSeoSupported) {
                        $('#lx_mode_wrap').show();
                        $('#lx_status_wrap').show();
                        $generationModeSelect.val('quick').trigger('change');
                        $postCountInput.attr('min', 1).attr('max', 20).val(5);
                        $postCountLabel.text('* Số lượng bài viết (1 - 20)');
                    } else if (pt === 'category_post' || pt === 'category_product') {
                        $('#lx_mode_wrap').hide();
                        $('#lx_status_wrap').hide();
                        $generationModeSelect.val('quick');
                        $postCountInput.attr('min', 1).attr('max', 20).val(5);
                        $postCountLabel.text('* Số lượng danh mục cần tạo (1 - 20)');
                    } else {
                        $('#lx_mode_wrap').hide();
                        $('#lx_status_wrap').show();
                        $generationModeSelect.val('quick');
                        $postCountInput.attr('min', 1).attr('max', 20).val(5);
                        $postCountLabel.text('* Số lượng mục demo cần tạo (1 - 20)');
                    }
                }

                $postTypeSelect.on('change', updatePostTypeView);
                updatePostTypeView();

                $generationModeSelect.on('change', function() {
                    var mode = $(this).val();
                    var pt = $postTypeSelect.val();
                    var mod = lxSupportedModules[pt] || {};
                    if (mod.has_seo) {
                        if (mode === 'seo_optimized') {
                            $postCountLabel.text('* Số lượng bài viết chuẩn SEO (1 - 20)');
                            $('#lx_demo_mode_desc').text('Chế độ chuẩn SEO: AI sẽ lên dàn ý H2 chi tiết, viết từng phần mở bài, thân bài, kết bài (1000 - 1500 từ) tối ưu từ khóa.');
                        } else {
                            $postCountLabel.text('* Số lượng bài viết tạo nhanh (1 - 20)');
                            $('#lx_demo_mode_desc').text('Chế độ tạo nhanh: AI viết bài hoàn chỉnh 300 - 500 từ theo ngôn ngữ đã chọn, dùng được ngay trên website thật, tạo siêu nhanh chỉ 1-2s/bài.');
                        }
                    }
                });

                $form.on('submit', function(e) {
                    e.preventDefault();

                    var subject = $subjectInput.val().trim();
                    var postType = $postTypeSelect.val();
                    var postStatus = $('#lx_demo_post_status').val();
                    var postCount = parseInt($postCountInput.val()) || 5;
                    var generationMode = $generationModeSelect.val();
                    var language = $('#lx_demo_language').val() || 'vi';
                    var languageText = $('#lx_demo_language option:selected').text();
                    var mod = lxSupportedModules[postType] || {};

                    if (!subject) {
                        alert('Vui lòng nhập Lĩnh vực / Chủ đề mong muốn!');
                        $subjectInput.focus();
                        return;
                    }

                    localStorage.setItem('lx_demo_next_time', Date.now() + 60000);

                    globalStartTime = Date.now();
                    currentKeyIndex = 0;
                    currentModelIndex = 0;

                    if (isKeyModelBanned(currentKeyIndex, currentModelIndex)) {
                        if (!moveToNextValidKeyModel()) {
                            alert('Tất cả các API Key và Model đều đã hết hạn mức trong hôm nay. Vui lòng quay lại sau 24h.');
                            return;
                        }
                    }

                    lxDetailedTitles = [];
                    $logsCard.fadeIn(200);
                    $resultsCard.hide();
                    $tbody.empty();
                    $logs.empty();
                    $spinner.addClass('is-active');
                    updateCountdown();

                    logMessage('🚀 Bắt đầu quá trình tạo Demo tự động hoàn toàn...');
                    logMessage('🌐 Ngôn ngữ xuất bản: <strong>' + languageText + '</strong>');
                    logMessage('🤖 Đang kết nối tới Google Gemini AI để phân tích lĩnh vực: "' + subject + '"...');
                    logMessage('📂 AI sẽ tự động phân loại và lập danh sách các chuyên mục phù hợp cho [' + (mod.label || postType) + ']...');
                    generateTitlesWithRetry(subject, postType, postStatus, postCount, generationMode, language);
                });

                function updateCountdown() {
                    var nextTime = localStorage.getItem('lx_demo_next_time');
                    var isProcessing = $spinner.hasClass('is-active');

                    if (nextTime) {
                        var remaining = Math.ceil((nextTime - Date.now()) / 1000);
                        if (remaining > 0) {
                            var btnText = isProcessing ? 'Đang tạo (' + remaining + 's)...' : 'Vui lòng chờ (' + remaining + 's)...';
                            $submitBtn.attr('disabled', true).text(btnText);
                            return;
                        } else {
                            localStorage.removeItem('lx_demo_next_time');
                        }
                    }

                    if (isProcessing) {
                        $submitBtn.attr('disabled', true).text('Đang xử lý...');
                    } else {
                        var hasApiKey = <?php echo $has_api_key ? 'true' : 'false'; ?>;
                        if (hasApiKey) {
                            $submitBtn.removeAttr('disabled').text('⚡ Bắt đầu tạo Demo tự động');
                        }
                    }
                }

                setInterval(updateCountdown, 1000);
                updateCountdown();

                function generateTitlesWithRetry(subject, postType, postStatus, postCount, generationMode, language, keyRetryCount) {
                    keyRetryCount = keyRetryCount || 0;
                    language = language || 'vi';
                    var mod = lxSupportedModules[postType] || {};

                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'lx_post_demo_generate_content',
                            nonce: '<?php echo wp_create_nonce("lx_post_demo_nonce"); ?>',
                            subject: subject,
                            post_type: postType,
                            post_count: postCount,
                            generation_mode: generationMode,
                            language: language,
                            api_key_index: currentKeyIndex
                        },
                        success: function(response) {
                            if (response.success) {
                                var articles = response.data;
                                logMessage('✓ Đã nhận được kế hoạch ' + articles.length + ' mục từ AI kèm danh mục tương ứng.');

                                if (postType === 'category_post' || postType === 'category_product') {
                                    logMessage('Bắt đầu khởi tạo các danh mục...');
                                } else if (mod.has_seo && generationMode === 'seo_optimized') {
                                    logMessage('Bắt đầu quy trình viết bài chuẩn SEO (chia nhỏ viết từng H2 chuyên sâu)...');
                                } else {
                                    logMessage('Bắt đầu tạo bài viết với nội dung thực tế (dùng được ngay) & tải ảnh mạng...');
                                }

                                if (articles.length > 0) {
                                    createPostSequential(articles, 0, postType, postStatus, subject, generationMode, language);
                                } else {
                                    logError('Không nhận được dữ liệu hợp lệ từ AI. Vui lòng thử lại.');
                                    finishProcess();
                                }
                            } else {
                                handleGenerateError(response.data);
                            }
                        },
                        error: function(xhr, status, error) {
                            handleGenerateError(error);
                        }
                    });

                    function handleGenerateError(errorMsg) {
                        var isServerBusy = (errorMsg.toString().indexOf('high demand') !== -1 || errorMsg.toString().indexOf('503') !== -1 || errorMsg.toString().indexOf('overloaded') !== -1);
                        var isLimitExceeded = (errorMsg.toString().toLowerCase().indexOf('quota') !== -1 || errorMsg.toString().toLowerCase().indexOf('exceeded') !== -1 || errorMsg.toString().indexOf('429') !== -1);

                        if (isServerBusy && !isLimitExceeded) {
                            tempBanKeyModel(currentKeyIndex, currentModelIndex);
                            var hasNext = moveToNextValidKeyModel();
                            if (hasNext) {
                                $logs.append('<p style="margin: 4px 0; color: #f39c12;">⚠️ Server Google quá tải. Tạm đổi Key/Model khác...</p>');
                                $logs.scrollTop($logs[0].scrollHeight);
                            } else {
                                logError('Lỗi hệ thống AI: Tất cả các Key/Model đều quá tải. Vui lòng thử lại sau.');
                                finishProcess();
                                return;
                            }
                        } else {
                            if (isLimitExceeded) {
                                banKeyModel(currentKeyIndex, currentModelIndex);
                            }

                            var hasNext = moveToNextValidKeyModel();
                            if (hasNext) {
                                logError('Lỗi: ' + errorMsg + '. Đang đổi sang Key/Model khác...');
                            } else {
                                logError('Lỗi: Tất cả các API Key đều đã hết hạn mức Quota trong hôm nay.');
                                finishProcess();
                                return;
                            }
                        }

                        setTimeout(function() {
                            generateTitlesWithRetry(subject, postType, postStatus, postCount, generationMode, language, keyRetryCount);
                        }, 2000);
                    }
                }

                function createPostSequential(articles, index, postType, postStatus, subject, generationMode, language) {
                    language = language || 'vi';
                    if (index >= articles.length) {
                        var mod = lxSupportedModules[postType] || {};
                        var totalTimeMs = Date.now() - globalStartTime;
                        var totalTimeSec = Math.floor(totalTimeMs / 1000);
                        var totalMins = Math.floor(totalTimeSec / 60);
                        var totalSecs = totalTimeSec % 60;

                        logMessage('<strong>🎉 HOÀN THÀNH TỰ ĐỘNG! Đã tạo thành công ' + articles.length + ' mục cho module [' + (mod.label || postType) + '].</strong>');
                        logMessage('<strong>⏱️ Tổng thời gian: ' + totalMins + ' phút ' + totalSecs + ' giây.</strong>');

                        $resultsCard.fadeIn(300);
                        finishProcess();
                        return;
                    }

                    writePostWithRetry(articles, index, postType, postStatus, subject, generationMode, language, 0);
                }

                function writePostWithRetry(articles, index, postType, postStatus, subject, generationMode, language, keyRetryCount, preGeneratedContent, preGeneratedExcerpt) {
                    keyRetryCount = keyRetryCount || 0;
                    language = language || 'vi';
                    var article = articles[index];
                    var mod = lxSupportedModules[postType] || {};
                    var isSeoSupported = !!mod.has_seo;

                    // Chỉ chạy SEO viết từng H2 cho post và product khi ở chế độ seo_optimized
                    if (isSeoSupported && generationMode === 'seo_optimized' && typeof preGeneratedContent === 'undefined') {
                        logMessage('Đang lên dàn ý & viết nội dung bài ' + (index + 1) + '/' + articles.length + ': "' + article.title + '"...');
                        generateSeoSections(articles, index, postType, postStatus, subject, generationMode, language);
                        return;
                    }

                    var targetCatName = article.category || subject;
                    logMessage('Đang khởi tạo mục ' + (index + 1) + '/' + articles.length + ': "' + article.title + '"...');
                    logMessage(' 📁 Tự động kiểm tra/tạo danh mục: "<strong>' + targetCatName + '</strong>"...');

                    if (mod.has_image) {
                        logMessage(' 🖼️ Đang tải ảnh mạng thật chuẩn tỉ lệ (chống trùng lặp tuyệt đối)...');
                    }

                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'lx_post_demo_create_single_post',
                            nonce: '<?php echo wp_create_nonce("lx_post_demo_nonce"); ?>',
                            title: article.title,
                            image_keyword: article.image_keyword || '',
                            post_type: postType,
                            post_status: postStatus,
                            subject: subject,
                            generation_mode: generationMode,
                            language: language,
                            api_key_index: currentKeyIndex,
                            model_index: currentModelIndex,
                            previous_titles: JSON.stringify(lxDetailedTitles),
                            pre_generated_content: preGeneratedContent || '',
                            pre_generated_excerpt: preGeneratedExcerpt || '',
                            cpt_data: JSON.stringify(article)
                        },
                        success: function(response) {
                            if (response.success) {
                                var post = response.data;
                                var catNotice = post.category_name ? ' | Danh mục: <strong>' + post.category_name + '</strong>' + (post.created_new_term ? ' (Mới tạo)' : '') : '';
                                logMessage('<span style="color: #2ecc71;">✓ Tạo thành công ID: ' + post.id + catNotice + '</span>');

                                if (post.title) {
                                    lxDetailedTitles.push(post.title);
                                }

                                var imgHtml = post.image_url ? '<img src="' + post.image_url + '" style="width: 50px; height: 50px; object-fit: cover; border-radius: 4px; display: block;" />' : '<span style="color: #999;">-</span>';

                                var actionHtml = '<a href="' + post.edit_url + '" class="button button-small" target="_blank">Sửa</a>';
                                if (post.view_url && !post.is_internal) {
                                    actionHtml += ' <a href="' + post.view_url + '" class="button button-small" target="_blank">Xem</a>';
                                }

                                var catBadgeHtml = post.category_name ? '<span style="background: #ecfdf5; color: #047857; padding: 2px 8px; border-radius: 4px; font-size: 12px; font-weight: 500;">📁 ' + post.category_name + '</span>' : '<span style="color: #999;">-</span>';

                                var rowHtml = '<tr>' +
                                    '<td>' + post.id + '</td>' +
                                    '<td>' + imgHtml + '</td>' +
                                    '<td><strong>' + post.title + '</strong></td>' +
                                    '<td>' + catBadgeHtml + '</td>' +
                                    '<td>' + actionHtml + '</td>' +
                                    '</tr>';
                                $tbody.append(rowHtml);

                                createPostSequential(articles, index + 1, postType, postStatus, subject, generationMode, language);
                            } else {
                                handlePostError(response.data);
                            }
                        },
                        error: function(xhr, status, error) {
                            handlePostError(error);
                        }
                    });

                    function handlePostError(errorMsg) {
                        var isServerBusy = (errorMsg.toString().indexOf('high demand') !== -1 || errorMsg.toString().indexOf('503') !== -1 || errorMsg.toString().indexOf('overloaded') !== -1);
                        var isLimitExceeded = (errorMsg.toString().toLowerCase().indexOf('quota') !== -1 || errorMsg.toString().toLowerCase().indexOf('exceeded') !== -1 || errorMsg.toString().indexOf('429') !== -1);

                        if (isServerBusy && !isLimitExceeded) {
                            tempBanKeyModel(currentKeyIndex, currentModelIndex);
                            var hasNext = moveToNextValidKeyModel();
                            if (hasNext) {
                                $logs.append('<p style="margin: 4px 0; color: #f39c12;">⚠️ Server quá tải. Đang thử lại Key khác...</p>');
                                $logs.scrollTop($logs[0].scrollHeight);
                            } else {
                                logError('Lỗi tạo mục ' + (index + 1) + '. Bỏ qua và chuyển sang mục kế tiếp...');
                                createPostSequential(articles, index + 1, postType, postStatus, subject, generationMode, language);
                                return;
                            }
                        } else {
                            if (isLimitExceeded) {
                                banKeyModel(currentKeyIndex, currentModelIndex);
                            }

                            var hasNext = moveToNextValidKeyModel();
                            if (hasNext) {
                                logError('Lỗi mục ' + (index + 1) + ': ' + errorMsg + '. Đang đổi Key/Model khác...');
                            } else {
                                logError('Bỏ qua mục ' + (index + 1) + ' do lỗi: ' + errorMsg);
                                createPostSequential(articles, index + 1, postType, postStatus, subject, generationMode, language);
                                return;
                            }
                        }

                        setTimeout(function() {
                            writePostWithRetry(articles, index, postType, postStatus, subject, generationMode, language, keyRetryCount, preGeneratedContent, preGeneratedExcerpt);
                        }, 2000);
                    }
                }

                // Sinh nội dung theo từng thẻ H2 chuẩn SEO (Dành riêng cho post & product)
                function generateSeoSections(articles, index, postType, postStatus, subject, generationMode, language) {
                    language = language || 'vi';
                    var article = articles[index];
                    var outlines = article.outlines || [];
                    if (!outlines || outlines.length === 0) {
                        writePostWithRetry(articles, index, postType, postStatus, subject, generationMode, language, 0, "<p>Content is being updated...</p>");
                        return;
                    }

                    var fullContent = '';
                    var shortDesc = '';

                    var sectionsToProcess = [{
                        type: 'intro',
                        title: 'Mở bài'
                    }];
                    if (postType === 'product') {
                        sectionsToProcess.push({
                            type: 'short_desc',
                            title: 'Mô tả ngắn'
                        });
                    }
                    for (var i = 0; i < outlines.length; i++) {
                        sectionsToProcess.push({
                            type: 'body',
                            title: outlines[i]
                        });
                    }
                    sectionsToProcess.push({
                        type: 'outro',
                        title: 'Kết luận'
                    });

                    function processSection(sectionIndex, sectionKeyRetry) {
                        sectionKeyRetry = sectionKeyRetry || 0;
                        if (sectionIndex >= sectionsToProcess.length) {
                            writePostWithRetry(articles, index, postType, postStatus, subject, generationMode, language, 0, fullContent, shortDesc);
                            return;
                        }

                        var sec = sectionsToProcess[sectionIndex];
                        var h2Title = sec.title;
                        var secType = sec.type;

                        if (secType === 'intro') {
                            logMessage(' + Đang viết phần Mở bài (Intro)...');
                        } else if (secType === 'short_desc') {
                            logMessage(' + Đang viết phần Mô tả ngắn (Short Description)...');
                        } else if (secType === 'outro') {
                            logMessage(' + Đang viết phần Kết bài (Outro)...');
                        } else {
                            logMessage(' + Đang viết nội dung H2: "' + h2Title + '"...');
                        }

                        $.ajax({
                            url: ajaxurl,
                            type: 'POST',
                            data: {
                                action: 'lx_post_demo_generate_section',
                                nonce: '<?php echo wp_create_nonce("lx_post_demo_nonce"); ?>',
                                subject: subject,
                                post_title: article.title,
                                h2_title: h2Title,
                                section_type: secType,
                                language: language,
                                api_key_index: currentKeyIndex,
                                model_index: currentModelIndex
                            },
                            success: function(response) {
                                if (response.success) {
                                    if (secType === 'short_desc') {
                                        shortDesc = response.data;
                                    } else {
                                        fullContent += response.data + "\n\n";
                                    }
                                    processSection(sectionIndex + 1, 0);
                                } else {
                                    handleSectionError(response.data, sectionIndex, sectionKeyRetry);
                                }
                            },
                            error: function(xhr, status, error) {
                                handleSectionError(error, sectionIndex, sectionKeyRetry);
                            }
                        });
                    }

                    function handleSectionError(errorMsg, sectionIndex, sectionKeyRetry) {
                        var isServerBusy = (errorMsg.toString().indexOf('high demand') !== -1 || errorMsg.toString().indexOf('503') !== -1 || errorMsg.toString().indexOf('overloaded') !== -1);
                        var isLimitExceeded = (errorMsg.toString().toLowerCase().indexOf('quota') !== -1 || errorMsg.toString().toLowerCase().indexOf('exceeded') !== -1 || errorMsg.toString().indexOf('429') !== -1);

                        if (isServerBusy && !isLimitExceeded) {
                            tempBanKeyModel(currentKeyIndex, currentModelIndex);
                            var hasNext = moveToNextValidKeyModel();
                            if (hasNext) {
                                $logs.append('<p style="margin: 4px 0; color: #f39c12;">⚠️ Server quá tải. Đang thử lại Key khác...</p>');
                                $logs.scrollTop($logs[0].scrollHeight);
                            } else {
                                logError('Bỏ qua phần ' + (sectionIndex + 1) + ' do quá tải...');
                                processSection(sectionIndex + 1, 0);
                                return;
                            }
                        } else {
                            if (isLimitExceeded) {
                                banKeyModel(currentKeyIndex, currentModelIndex);
                            }
                            var hasNext = moveToNextValidKeyModel();
                            if (!hasNext) {
                                logError('Bỏ qua phần ' + (sectionIndex + 1) + ' do hết quota...');
                                processSection(sectionIndex + 1, 0);
                                return;
                            }
                        }
                        setTimeout(function() {
                            processSection(sectionIndex, sectionKeyRetry);
                        }, 2000);
                    }

                    processSection(0, 0);
                }

                function logMessage(msg) {
                    $logs.append('<p style="margin: 4px 0;">' + msg + '</p>');
                    $logs.scrollTop($logs[0].scrollHeight);
                }

                function logError(msg) {
                    $logs.append('<p style="margin: 4px 0; color: #e74c3c;">' + msg + '</p>');
                    $logs.scrollTop($logs[0].scrollHeight);
                }

                function finishProcess() {
                    $spinner.removeClass('is-active');
                    updateCountdown();
                }
            });
        </script>
<?php
    }

    /**
     * AJAX 1: Lập kế hoạch nội dung demo qua Google Gemini AI (Tự động kèm danh mục tương ứng)
     */
    public function ajax_generate_content()
    {
        check_ajax_referer('lx_post_demo_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Quyền truy cập không hợp lệ.');
        }

        $subject = sanitize_text_field($_POST['subject'] ?? '');
        $post_type = sanitize_text_field($_POST['post_type'] ?? 'post');
        $post_count = isset($_POST['post_count']) ? intval($_POST['post_count']) : 5;
        $generation_mode = sanitize_text_field($_POST['generation_mode'] ?? 'quick');
        $language = sanitize_text_field($_POST['language'] ?? 'vi');
        $target_lang_name = $this->get_target_language_name($language);

        if ($post_count < 1) $post_count = 1;
        if ($post_count > 20) $post_count = 20;

        $api_keys_str = get_option('options_lx_global_ai_keys');
        if (!$api_keys_str) {
            $api_keys_str = get_option('lx_post_demo_api_key');
        }
        $api_keys = array_values(array_filter(array_map('trim', preg_split('/[\r\n]+/', (string)$api_keys_str))));

        $key_index = isset($_POST['api_key_index']) ? intval($_POST['api_key_index']) : 0;
        if (isset($api_keys[$key_index])) {
            $api_key = $api_keys[$key_index];
        } elseif (!empty($api_keys)) {
            $api_key = $api_keys[0];
        } else {
            wp_send_json_error('Thiếu Gemini API Key. Vui lòng cấu hình API Key trong Theme Settings.');
        }

        // Xây dựng Prompt tương thích theo từng loại Post Type / Module, BẮT BUỘC có trường 'category' và tuân thủ ngôn ngữ
        $prompt = "Bạn là chuyên gia lập kế hoạch nội dung và kiến trúc website doanh nghiệp đa ngôn ngữ.\n";
        $prompt .= "Chủ đề / Lĩnh vực chính: \"{$subject}\".\n";
        $prompt .= "QUY TẮC BẮT BUỘC VỀ NGÔN NGỮ: Toàn bộ tiêu đề (title), danh mục (category), mô tả tóm tắt (excerpt), nội dung chi tiết (content), câu hỏi/trả lời, đánh giá, thông số... BẮT BUỘC PHẢI ĐƯỢC VIẾT 100% BẰNG NGÔN NGỮ: {$target_lang_name}.\n";
        $prompt .= "Riêng trường 'image_keyword' BẮT BUỘC viết bằng tiếng Anh cực kỳ ngắn gọn (1-3 từ) để tìm ảnh minh họa trên kho ảnh quốc tế Unsplash/LoremFlickr.\n";

        if ($post_type === 'category_post' || $post_type === 'category_product') {
            $tax_name = ($post_type === 'category_post') ? 'category' : 'product_cat';
            $existing_terms = get_terms(['taxonomy' => $tax_name, 'fields' => 'names', 'hide_empty' => false]);
            $existing_list = '';
            if (!is_wp_error($existing_terms) && !empty($existing_terms)) {
                $existing_list = "CÁC DANH MỤC ĐÃ TỒN TẠI: " . implode(', ', $existing_terms) . ".\n";
            }
            $prompt .= $existing_list;
            $prompt .= "Hãy gợi ý đúng {$post_count} tên danh mục chuyên ngành cực kỳ ngắn gọn (1-4 từ).\n";
            $prompt .= "Kết quả trả về bắt buộc là một chuỗi JSON array gồm {$post_count} phần tử. Cấu trúc:\n";
            $prompt .= "[ {\"title\": \"Tên danh mục\", \"image_keyword\": \"Từ khóa tiếng Anh ngắn gọn về danh mục này\"} ]\n";
        } elseif ($post_type === 'product') {
            $prompt .= "Hãy gợi ý đúng {$post_count} sản phẩm cụ thể có thật trên thị trường thuộc lĩnh vực trên. ĐỒNG THỜI tự động phân loại mỗi sản phẩm vào 1 danh mục sản phẩm (category) phù hợp.\n";
            $prompt .= "Ví dụ nếu chủ đề là mỹ phẩm: sản phẩm 'Serum phục hồi B5 La Roche-Posay' -> category: 'Serum dưỡng da', 'Kem chống nắng Anessa' -> category: 'Kem chống nắng'...\n";
            $prompt .= "Kết quả trả về bắt buộc là một chuỗi JSON array gồm {$post_count} phần tử. Cấu trúc:\n";
            if ($generation_mode === 'seo_optimized') {
                $prompt .= "[ {\"title\": \"Tên sản phẩm cụ thể\", \"category\": \"Tên danh mục sản phẩm phù hợp (1-4 từ)\", \"image_keyword\": \"Từ khóa tiếng Anh ngắn để tìm ảnh\", \"outlines\": [\"Tiêu đề H2 số 1\", \"Tiêu đề H2 số 2\", \"Tiêu đề H2 số 3\", \"Tiêu đề H2 số 4\"]} ]\n";
                $prompt .= "Lưu ý: outlines là mảng gồm đúng 4 tiêu đề H2 chi tiết cho sản phẩm này. Bắt buộc có ít nhất 1 tiêu đề chứa từ khóa \"{$subject}\".\n";
            } else {
                $prompt .= "[ {\"title\": \"Tên sản phẩm cụ thể\", \"category\": \"Tên danh mục sản phẩm phù hợp (1-4 từ)\", \"excerpt\": \"<ul><li>Điểm nổi bật 1</li><li>Điểm nổi bật 2</li><li>Điểm nổi bật 3</li></ul>\", \"content\": \"<h2>Mô tả sản phẩm</h2><p>Giới thiệu chi tiết thực tế về sản phẩm bằng {$target_lang_name} (150-250 từ)...</p><h3>Ưu điểm nổi bật</h3><ul><li>Đặc điểm 1</li><li>Đặc điểm 2</li></ul><h3>Hướng dẫn sử dụng</h3><p>Hướng dẫn sử dụng và bảo quản...</p>\", \"image_keyword\": \"Từ khóa tiếng Anh ngắn để tìm ảnh\"} ]\n";
                $prompt .= "QUAN TRỌNG: content và excerpt phải là nội dung thực tế bằng {$target_lang_name} có nghĩa, sử dụng được ngay trên web bán hàng thật, TUYỆT ĐỐI KHÔNG dùng chữ giả Lorem Ipsum.\n";
            }
        } elseif ($post_type === 'post') {
            $prompt .= "Hãy lập kế hoạch gồm đúng {$post_count} tiêu đề bài viết xoay quanh chủ đề \"{$subject}\". ĐỒNG THỜI tự động phân loại mỗi bài vào 1 chuyên mục bài viết (category) phù hợp.\n";
            $prompt .= "Ví dụ: 'Top 5 cách dưỡng da mùa hanh khô' -> category: 'Kinh nghiệm làm đẹp' hoặc 'Chăm sóc da'...\n";
            $prompt .= "Tiêu đề không chứa ký tự đặc biệt như hai chấm, gạch ngang, chỉ dùng chữ cái và số.\n";
            $prompt .= "Kết quả trả về bắt buộc là một chuỗi JSON array gồm {$post_count} phần tử. Cấu trúc:\n";
            if ($generation_mode === 'seo_optimized') {
                $prompt .= "[ {\"title\": \"Tiêu đề bài viết chuẩn SEO\", \"category\": \"Tên chuyên mục phù hợp (1-4 từ)\", \"image_keyword\": \"Từ khóa tiếng Anh ngắn để tìm ảnh\", \"outlines\": [\"Tiêu đề H2 số 1\", \"Tiêu đề H2 số 2\", \"Tiêu đề H2 số 3\", \"Tiêu đề H2 số 4\"]} ]\n";
                $prompt .= "Lưu ý: outlines là mảng gồm đúng 4 tiêu đề H2 chi tiết. Bắt buộc có ít nhất 1 tiêu đề chứa từ khóa \"{$subject}\". Không đánh số 1. 2. ở đầu tiêu đề.\n";
            } else {
                $prompt .= "[ {\"title\": \"Tiêu đề bài viết thực tế\", \"category\": \"Tên chuyên mục phù hợp (1-4 từ)\", \"excerpt\": \"Tóm tắt bài viết 1-2 câu súc tích bằng {$target_lang_name} (30-50 từ)\", \"content\": \"<h2>Tổng quan</h2><p>Đoạn mở đầu giới thiệu chủ đề bằng {$target_lang_name} (60-90 từ)...</p><h2>Nội dung hữu ích</h2><p>Phân tích chia sẻ kiến thức và kinh nghiệm thực tế bằng {$target_lang_name} (120-180 từ)...</p><ul><li>Lời khuyên 1</li><li>Lời khuyên 2</li></ul><h2>Lời kết</h2><p>Đoạn kết luận súc tích...</p>\", \"image_keyword\": \"Từ khóa tiếng Anh ngắn để tìm ảnh\"} ]\n";
                $prompt .= "QUAN TRỌNG: content và excerpt phải là bài viết bằng {$target_lang_name} thực tế hoàn chỉnh (250-400 từ), mạch lạc, đọc hiểu tốt để đăng lên website thật được ngay, TUYỆT ĐỐI KHÔNG dùng chữ giả Lorem Ipsum.\n";
            }
        } elseif ($post_type === 'lx_faq') {
            $prompt .= "Hãy gợi ý đúng {$post_count} câu hỏi thường gặp (FAQ) thực tế kèm câu trả lời giải đáp chi tiết (khoảng 50-90 từ) cho khách hàng xoay quanh chủ đề trên, kèm tên nhóm hỏi đáp (category).\n";
            $prompt .= "Kết quả trả về bắt buộc là một chuỗi JSON array gồm {$post_count} phần tử. Cấu trúc:\n";
            $prompt .= "[ {\"title\": \"Câu hỏi thắc mắc...?\", \"category\": \"Nhóm câu hỏi (Ví dụ: Chính sách bán hàng / Bảo hành / Vận chuyển)\", \"answer\": \"Câu trả lời chi tiết và tận tình...\"} ]\n";
        } elseif ($post_type === 'lx_testimonial') {
            $prompt .= "Hãy gợi ý đúng {$post_count} đánh giá khách hàng (Testimonials) thực tế và tích cực xoay quanh chủ đề trên, kèm phân nhóm khách hàng (category).\n";
            $prompt .= "Kết quả trả về bắt buộc là một chuỗi JSON array gồm {$post_count} phần tử. Cấu trúc:\n";
            $prompt .= "[ {\"title\": \"Họ và tên khách hàng (phù hợp theo ngôn ngữ {$target_lang_name})\", \"category\": \"Nhóm khách hàng\", \"content\": \"Lời nhận xét chân thực, khen ngợi chất lượng và dịch vụ (50-80 từ bằng {$target_lang_name})\", \"position\": \"Chức vụ hoặc khu vực sống\", \"rating\": 5, \"product\": \"Tên sản phẩm/dịch vụ đã dùng\", \"image_keyword\": \"smiling person portrait face\"} ]\n";
        } elseif ($post_type === 'lx_project') {
            $prompt .= "Hãy gợi ý đúng {$post_count} dự án hoặc công trình tiêu biểu đã hoàn thành liên quan đến chủ đề trên, kèm hạng mục dự án (category).\n";
            $prompt .= "Kết quả trả về bắt buộc là một chuỗi JSON array gồm {$post_count} phần tử. Cấu trúc:\n";
            $prompt .= "[ {\"title\": \"Tên dự án cụ thể\", \"category\": \"Hạng mục công trình (Ví dụ: Thiết kế biệt thự / Nội thất căn hộ / Cảnh quan nghỉ dưỡng)\", \"desc\": \"Mô tả tổng quan về quy mô và điểm nhấn dự án (70-100 từ)\", \"client\": \"Tên chủ đầu tư / khách hàng\", \"location\": \"Địa điểm\", \"year\": \"2026\", \"area\": \"Quy mô (Ví dụ: 450m2 - 3 Tầng)\", \"image_keyword\": \"modern architecture interior building house\"} ]\n";
        } elseif ($post_type === 'lx_service') {
            $prompt .= "Hãy gợi ý đúng {$post_count} gói dịch vụ / giải pháp chuyên nghiệp liên quan đến chủ đề trên, kèm nhóm dịch vụ (category).\n";
            $prompt .= "Kết quả trả về bắt buộc là một chuỗi JSON array gồm {$post_count} phần tử. Cấu trúc:\n";
            $prompt .= "[ {\"title\": \"Tên dịch vụ cụ thể\", \"category\": \"Nhóm dịch vụ (Ví dụ: Chăm sóc da chuyên sâu / Dịch vụ Spa / Tư vấn thiết kế)\", \"desc\": \"Mô tả chi tiết giải pháp và lợi ích mang lại cho khách hàng (70-100 từ)\", \"price_text\": \"Giá tham khảo (Ví dụ: Chỉ từ 2.000.000đ / Buổi hoặc Liên hệ báo giá)\", \"features\": [\"Điểm nổi bật 1\", \"Điểm nổi bật 2\", \"Điểm nổi bật 3\"], \"image_keyword\": \"professional business service consulting\"} ]\n";
        } elseif ($post_type === 'lx_team') {
            $prompt .= "Hãy gợi ý đúng {$post_count} nhân sự chủ chốt / chuyên gia đầu ngành trong lĩnh vực trên, kèm phòng ban/chuyên khoa (category).\n";
            $prompt .= "Kết quả trả về bắt buộc là một chuỗi JSON array gồm {$post_count} phần tử. Cấu trúc:\n";
            $prompt .= "[ {\"title\": \"Họ và tên chuyên gia (Kèm học vị, phù hợp theo ngôn ngữ {$target_lang_name})\", \"category\": \"Phòng ban / Chuyên khoa\", \"bio\": \"Tiểu sử tóm tắt và năng lực chuyên môn (60-90 từ bằng {$target_lang_name})\", \"position\": \"Chức vụ (Ví dụ: Trưởng bộ phận Kỹ thuật / Chuyên gia cao cấp)\", \"degree\": \"Học vị / Bằng cấp\", \"experience\": \"10+ years experience\", \"image_keyword\": \"professional businessman doctor portrait\"} ]\n";
        } elseif ($post_type === 'lx_partner') {
            $prompt .= "Hãy gợi ý đúng {$post_count} đối tác chiến lược hoặc thương hiệu nổi tiếng hợp tác trong lĩnh vực trên, kèm phân loại đối tác (category).\n";
            $prompt .= "Kết quả trả về bắt buộc là một chuỗi JSON array gồm {$post_count} phần tử. Cấu trúc:\n";
            $prompt .= "[ {\"title\": \"Tên thương hiệu đối tác (Ví dụ: Panasonic, Samsung, Daikin, VinFast...)\", \"category\": \"Phân loại đối tác (Ví dụ: Đối tác chiến lược / Nhà cung cấp vật tư / Đối tác phân phối)\", \"desc\": \"Mô tả ngắn gọn quan hệ hợp tác\", \"partner_type\": \"strategic\", \"image_keyword\": \"brand logo minimal corporate company\"} ]\n";
        } elseif ($post_type === 'lx_branch') {
            $prompt .= "Hãy gợi ý đúng {$post_count} chi nhánh showroom / cửa hàng tại các thành phố lớn (phù hợp theo ngôn ngữ {$target_lang_name}), kèm Tỉnh/Thành phố (category).\n";
            $prompt .= "Kết quả trả về bắt buộc là một chuỗi JSON array gồm {$post_count} phần tử. Cấu trúc:\n";
            $prompt .= "[ {\"title\": \"Tên chi nhánh\", \"category\": \"Tỉnh thành\", \"desc\": \"Mô tả cơ sở vật chất và tiếp đón khách hàng\", \"address\": \"Địa chỉ đầy đủ, cụ thể\", \"hotline\": \"1900 6868\", \"hours\": \"08:00 - 21:00\", \"image_keyword\": \"modern store showroom office building interior\"} ]\n";
        } elseif ($post_type === 'lx_pricing') {
            $prompt .= "Hãy gợi ý đúng {$post_count} gói bảng giá cước từ cơ bản đến cao cấp cho chủ đề trên, kèm nhóm bảng giá (category).\n";
            $prompt .= "Kết quả trả về bắt buộc là một chuỗi JSON array gồm {$post_count} phần tử. Cấu trúc:\n";
            $prompt .= "[ {\"title\": \"Tên gói cước (Ví dụ: Gói Cơ Bản / Gói Nâng Cao / Gói Doanh Nghiệp)\", \"category\": \"Nhóm bảng giá (Ví dụ: Gói cá nhân / Gói doanh nghiệp / Gói VIP)\", \"price\": \"Giá hiển thị (Ví dụ: 990.000đ)\", \"original_price\": \"1.490.000đ\", \"period\": \"/tháng\", \"badge\": \"Khuyên dùng\", \"is_featured\": 1, \"features\": [\"Tính năng nổi bật 1\", \"Tính năng nổi bật 2\", \"Tính năng nổi bật 3\", \"Hỗ trợ 24/7\"]} ]\n";
        } elseif ($post_type === 'lx_document') {
            $prompt .= "Hãy gợi ý đúng {$post_count} tài liệu / catalogue / cẩm nang hữu ích tải về cho chủ đề trên, kèm danh mục tài liệu (category).\n";
            $prompt .= "Kết quả trả về bắt buộc là một chuỗi JSON array gồm {$post_count} phần tử. Cấu trúc:\n";
            $prompt .= "[ {\"title\": \"Tên tài liệu / Catalogue\", \"category\": \"Danh mục tài liệu (Ví dụ: Catalogue sản phẩm / Hồ sơ năng lực / Cẩm nang kỹ thuật)\", \"desc\": \"Tóm tắt nội dung chính của tài liệu (50-80 từ)\", \"format\": \"PDF - 32 Trang\", \"file_size\": \"14.5 MB\", \"image_keyword\": \"book catalog brochure document cover\"} ]\n";
        } else {
            $prompt .= "Hãy gợi ý đúng {$post_count} tiêu đề demo liên quan đến chủ đề trên, kèm danh mục (category).\n";
            $prompt .= "Kết quả trả về bắt buộc là một chuỗi JSON array gồm {$post_count} phần tử. Cấu trúc:\n";
            $prompt .= "[ {\"title\": \"Tiêu đề demo\", \"category\": \"Tên danh mục phù hợp\", \"desc\": \"Mô tả ngắn gọn\", \"image_keyword\": \"business technology\"} ]\n";
        }

        $prompt .= "\nTUYỆT ĐỐI KHÔNG bọc JSON trong bất kỳ thẻ markdown nào ngoài JSON thuần. Không giải thích gì thêm.";

        $available_models = function_exists('lx_get_gemini_models') ? lx_get_gemini_models() : [];
        $selected_model = $available_models[array_rand($available_models)];

        $gemini_result = lx_gemini_generate_text($api_keys, [
            'contents' => [
                ['parts' => [['text' => $prompt]]],
            ],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
            ],
        ], [
            'models'       => $available_models,
            'timeout'      => 90,
            'max_attempts' => 6,
        ]);
        if (!$gemini_result['success']) {
            wp_send_json_error($gemini_result['error'] ?: 'AI khÃ´ng tráº£ vá» dá»¯ liá»‡u.');
        }
        $text = $gemini_result['text'];
        goto lx_post_demo_parse_articles;

        /*
        $section_models = array_values(array_unique(array_merge([$selected_model], $available_models)));
        $gemini_result = lx_gemini_generate_text($api_keys, [
            'contents' => [
                [ 'parts' => [ ['text' => $prompt] ] ],
            ],
        ], [
            'models'       => $section_models,
            'timeout'      => 90,
            'max_attempts' => 6,
        ]);
        if (!$gemini_result['success']) {
            wp_send_json_error($gemini_result['error'] ?: 'KhÃ´ng cÃ³ ná»™i dung tráº£ vá».');
        }
        $content = $gemini_result['text'];
        goto lx_post_demo_clean_section;
        */

        /*
        $section_models = array_values(array_unique(array_merge([$selected_model], $available_models)));
        $gemini_result = lx_gemini_generate_text($api_keys, [
            'contents' => [
                [ 'parts' => [ ['text' => $prompt] ] ],
            ],
        ], [
            'models'       => $section_models,
            'timeout'      => 90,
            'max_attempts' => 6,
        ]);
        if (!$gemini_result['success']) {
            wp_send_json_error($gemini_result['error'] ?: 'Khong co noi dung tra ve.');
        }
        $content = $gemini_result['text'];
        goto lx_post_demo_clean_section;
        */

        $response = wp_remote_post('https://generativelanguage.googleapis.com/v1beta/models/' . $selected_model . ':generateContent?key=' . $api_key, [
            'headers' => ['Content-Type' => 'application/json'],
            'body'    => json_encode([
                'contents' => [
                    ['parts' => [['text' => $prompt]]]
                ],
                'generationConfig' => [
                    'responseMimeType' => 'application/json'
                ]
            ]),
            'timeout' => 90,
        ]);

        if (is_wp_error($response)) {
            wp_send_json_error($response->get_error_message());
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (isset($body['error'])) {
            wp_send_json_error('Lỗi Gemini API: ' . ($body['error']['message'] ?? 'Không rõ lỗi.'));
        }

        $text = $body['candidates'][0]['content']['parts'][0]['text'] ?? '';
        if (empty($text)) {
            wp_send_json_error('AI không trả về dữ liệu.');
        }

        lx_post_demo_parse_articles:
        $text = preg_replace('/^```(?:json|html)?\s*/i', '', $text);
        $text = preg_replace('/```\s*$/', '', $text);
        $text = trim($text);

        // Tự động sửa JSON nếu bị đứt đoạn cuối
        if (!empty($text) && substr($text, -1) !== ']') {
            $last_brace = strrpos($text, '}');
            if ($last_brace !== false) {
                $text = substr($text, 0, $last_brace + 1) . ']';
            } else {
                $text .= ']';
            }
        }

        $articles = json_decode($text, true);
        if (!is_array($articles)) {
            $json_start = strpos($text, '[');
            $json_end = strrpos($text, ']');
            if ($json_start !== false && $json_end !== false) {
                $parsed_json = substr($text, $json_start, $json_end - $json_start + 1);
                $articles = json_decode($parsed_json, true);
            }
        }

        if (!is_array($articles) || count($articles) === 0) {
            wp_send_json_error('Không thể phân tích dữ liệu JSON từ AI.');
        }

        wp_send_json_success($articles);
    }

    /**
     * AJAX 2: Viết từng mục thẻ H2 chuẩn SEO (Dành riêng cho post & product)
     */
    public function ajax_generate_section()
    {
        check_ajax_referer('lx_post_demo_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Quyền truy cập không hợp lệ.');
        }

        $subject = sanitize_text_field($_POST['subject'] ?? '');
        $post_title = sanitize_text_field($_POST['post_title'] ?? '');
        $h2_title = sanitize_text_field($_POST['h2_title'] ?? '');
        $section_type = sanitize_text_field($_POST['section_type'] ?? 'body');
        $language = sanitize_text_field($_POST['language'] ?? 'vi');
        $target_lang_name = $this->get_target_language_name($language);

        $api_keys_str = get_option('options_lx_global_ai_keys');
        if (!$api_keys_str) {
            $api_keys_str = get_option('lx_post_demo_api_key');
        }
        $api_keys = array_values(array_filter(array_map('trim', preg_split('/[\r\n]+/', (string)$api_keys_str))));

        $key_index = isset($_POST['api_key_index']) ? intval($_POST['api_key_index']) : 0;
        if (isset($api_keys[$key_index])) {
            $api_key = $api_keys[$key_index];
        } elseif (!empty($api_keys)) {
            $api_key = $api_keys[0];
        } else {
            wp_send_json_error('Thiếu Gemini API Key.');
        }

        $model_index = isset($_POST['model_index']) ? intval($_POST['model_index']) : 0;
        $available_models = function_exists('lx_get_gemini_models') ? lx_get_gemini_models() : [];
        if (!isset($available_models[$model_index])) {
            $model_index = 0;
        }
        $selected_model = $available_models[$model_index];
        $section_models = array_values(array_unique(array_merge([$selected_model], $available_models)));

        $prompt = "Bạn là chuyên gia viết nội dung website am hiểu sâu sắc về SEO.\n";
        $prompt .= "YÊU CẦU BẮT BUỘC VỀ NGÔN NGỮ: Bài viết PHẢI ĐƯỢC VIẾT 100% BẰNG NGÔN NGỮ: {$target_lang_name}.\n";

        if ($section_type === 'intro') {
            $prompt .= "Hãy viết phần MỞ BÀI cho bài viết có tiêu đề chính: \"{$post_title}\", thuộc chủ đề: \"{$subject}\".\n";
            $prompt .= "YÊU CẦU: Dài 100 - 150 từ, chứa nguyên văn từ khóa \"{$subject}\" và BÔI ĐẬM bằng thẻ <strong>. Chỉ dùng thẻ <p>, không dùng thẻ H2, H3. Trả về duy nhất mã HTML.\n";
        } elseif ($section_type === 'short_desc') {
            $prompt .= "Hãy viết phần MÔ TẢ NGẮN (Short Description) cho sản phẩm có tên: \"{$post_title}\", thuộc chủ đề: \"{$subject}\".\n";
            $prompt .= "YÊU CẦU: Trình bày ở dạng danh sách (<ul> và <li>), nêu 3 - 5 điểm nổi bật, chứa từ khóa \"{$subject}\" bôi đậm bằng thẻ <strong>. Trả về duy nhất mã HTML.\n";
        } elseif ($section_type === 'outro') {
            $prompt .= "Hãy viết phần KẾT BÀI cho bài viết có tiêu đề chính: \"{$post_title}\", thuộc chủ đề: \"{$subject}\".\n";
            $prompt .= "YÊU CẦU: Dài 100 - 150 từ, chứa từ khóa \"{$subject}\" bôi đậm bằng thẻ <strong>. Chỉ dùng thẻ <p>. Trả về duy nhất mã HTML.\n";
        } else {
            $prompt .= "Hãy viết nội dung cho MỘT mục thẻ H2 có tiêu đề là: \"{$h2_title}\"\n";
            $prompt .= "Đây là một phần của bài viết có tiêu đề chính: \"{$post_title}\", thuộc chủ đề: \"{$subject}\".\n";
            $prompt .= "YÊU CẦU: Độ dài 250 - 300 từ. Cấu trúc linh hoạt có thể kèm H3, danh sách (<ul><li>) hoặc bảng nếu phù hợp. Bắt đầu ngay dưới H2 luôn có đoạn mô tả <p>. Không đánh số 1. 2. ở đầu tiêu đề. Trả về duy nhất mã HTML của mục này.\n";
        }

        $gemini_result = lx_gemini_generate_text($api_keys, [
            'contents' => [
                ['parts' => [['text' => $prompt]]],
            ],
        ], [
            'models'       => $section_models,
            'timeout'      => 90,
            'max_attempts' => 6,
        ]);
        if (!$gemini_result['success']) {
            wp_send_json_error($gemini_result['error'] ?: 'Khong co noi dung tra ve.');
        }
        $content = $gemini_result['text'];
        goto lx_post_demo_clean_section;

        $response = wp_remote_post('https://generativelanguage.googleapis.com/v1beta/models/' . $selected_model . ':generateContent?key=' . $api_key, [
            'headers' => ['Content-Type' => 'application/json'],
            'body'    => json_encode([
                'contents' => [
                    ['parts' => [['text' => $prompt]]]
                ]
            ]),
            'timeout' => 90,
        ]);

        if (is_wp_error($response)) {
            wp_send_json_error($response->get_error_message());
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (isset($body['error'])) {
            wp_send_json_error($body['error']['message'] ?? 'Lỗi Gemini API.');
        }

        $content = $body['candidates'][0]['content']['parts'][0]['text'] ?? '';
        if (empty($content)) {
            wp_send_json_error('Không có nội dung trả về.');
        }

        lx_post_demo_clean_section:
        $content = preg_replace('/^```(?:html|json)?\s*/i', '', $content);
        $content = preg_replace('/```\s*$/', '', $content);
        $content = trim($content);

        if ($section_type === 'intro' || $section_type === 'outro') {
            $content = '<em>' . $content . '</em>';
        }

        wp_send_json_success($content);
    }

    /**
     * Tải ảnh thật trên mạng và đảm bảo 100% không trùng lặp
     */
    private function download_unique_web_image($keyword, $post_type, $post_id = 0, $title = '')
    {
        require_once(ABSPATH . 'wp-admin/includes/media.php');
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        require_once(ABSPATH . 'wp-admin/includes/image.php');

        $width = 1000;
        $height = 650;
        $fallback_kw = 'technology,business';

        switch ($post_type) {
            case 'product':
            case 'category_product':
                $width = 1000;
                $height = 1000;
                $fallback_kw = 'product,goods,gadget';
                break;
            case 'lx_testimonial':
                $width = 600;
                $height = 600;
                $fallback_kw = 'portrait,face,person';
                break;
            case 'lx_team':
                $width = 800;
                $height = 800;
                $fallback_kw = 'portrait,doctor,professional,expert';
                break;
            case 'lx_partner':
                $width = 600;
                $height = 400;
                $fallback_kw = 'brand,logo,corporate,abstract';
                break;
            case 'lx_document':
                $width = 700;
                $height = 950;
                $fallback_kw = 'catalog,magazine,book,document';
                break;
            case 'lx_branch':
                $width = 1000;
                $height = 650;
                $fallback_kw = 'showroom,store,office,building';
                break;
            case 'lx_project':
                $width = 1000;
                $height = 650;
                $fallback_kw = 'architecture,building,interior,house';
                break;
            case 'lx_service':
                $width = 1000;
                $height = 650;
                $fallback_kw = 'service,consulting,business,solution';
                break;
            default:
                $width = 1000;
                $height = 650;
                $fallback_kw = 'technology,lifestyle,business';
                break;
        }

        $search_kw = !empty($keyword) ? trim($keyword) : $fallback_kw;
        $search_kw = preg_replace('/[^a-zA-Z0-9,\s]/', '', $search_kw);
        $search_kw = preg_replace('/\s+/', ',', trim($search_kw));
        if (empty($search_kw)) {
            $search_kw = $fallback_kw;
        }

        $downloaded_hashes = get_transient('lx_post_demo_downloaded_hashes');
        if (!is_array($downloaded_hashes)) {
            $downloaded_hashes = [];
        }

        $featured_image_id = 0;
        $tmp = false;
        $file_hash = '';
        $is_duplicate = true;

        // 1. Nguồn LoremFlickr theo từ khóa + lock ngẫu nhiên
        $lock_id = rand(10000, 99999999);
        $flickr_url = "https://loremflickr.com/{$width}/{$height}/{$search_kw}?lock={$lock_id}";
        $tmp = download_url($flickr_url, 15);

        if (!is_wp_error($tmp) && file_exists($tmp) && filesize($tmp) > 1024) {
            $file_hash = md5_file($tmp);
            if (!in_array($file_hash, $downloaded_hashes)) {
                $is_duplicate = false;
            } else {
                @unlink($tmp);
            }
        } elseif (!is_wp_error($tmp) && file_exists($tmp)) {
            @unlink($tmp);
        }

        // 2. Fallback Picsum Photos với Seed độc nhất (Ảnh Unsplash chất lượng cao)
        if ($is_duplicate) {
            for ($attempt = 0; $attempt < 3; $attempt++) {
                $unique_seed = 'lx_' . $post_id . '_' . microtime(true) . '_' . rand(1000, 99999);
                $picsum_url = "https://picsum.photos/seed/{$unique_seed}/{$width}/{$height}";
                $tmp = download_url($picsum_url, 15);

                if (!is_wp_error($tmp) && file_exists($tmp) && filesize($tmp) > 1024) {
                    $file_hash = md5_file($tmp);
                    if (!in_array($file_hash, $downloaded_hashes)) {
                        $is_duplicate = false;
                        break;
                    }
                    @unlink($tmp);
                } elseif (!is_wp_error($tmp) && file_exists($tmp)) {
                    @unlink($tmp);
                }
            }
        }

        if (!is_wp_error($tmp) && file_exists($tmp) && !$is_duplicate) {
            $downloaded_hashes[] = $file_hash;
            if (count($downloaded_hashes) > 600) {
                $downloaded_hashes = array_slice($downloaded_hashes, -600);
            }
            set_transient('lx_post_demo_downloaded_hashes', $downloaded_hashes, 2 * HOUR_IN_SECONDS);

            $safe_name = sanitize_title($title ? $title : $search_kw);
            if (empty($safe_name)) $safe_name = 'demo-image';
            $filename = $safe_name . '-' . time() . '-' . rand(100, 999) . '.jpg';

            $file_array = [
                'name'     => $filename,
                'tmp_name' => $tmp,
            ];

            $attachment_id = media_handle_sideload($file_array, $post_id);
            if (!is_wp_error($attachment_id)) {
                $featured_image_id = $attachment_id;
                if (!empty($title)) {
                    update_post_meta($featured_image_id, '_wp_attachment_image_alt', $title);
                }
            } else {
                @unlink($tmp);
            }
        }

        return $featured_image_id;
    }

    /**
     * AJAX 3: Khởi tạo từng bài viết / sản phẩm / item CPT
     * TỰ ĐỘNG TẠO VÀ GÁN DANH MỤC TƯƠNG ỨNG CHO TỪNG ITEM
     */
    public function ajax_create_single_post()
    {
        check_ajax_referer('lx_post_demo_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Quyền truy cập không hợp lệ.');
        }

        $title = sanitize_text_field($_POST['title'] ?? '');
        $image_keyword = sanitize_text_field($_POST['image_keyword'] ?? '');
        $post_type = sanitize_text_field($_POST['post_type'] ?? 'post');
        $post_status = sanitize_text_field($_POST['post_status'] ?? 'publish');
        $subject = sanitize_text_field($_POST['subject'] ?? '');
        $generation_mode = sanitize_text_field($_POST['generation_mode'] ?? 'demo');

        $cpt_data = [];
        if (!empty($_POST['cpt_data'])) {
            $raw_cpt = wp_unslash($_POST['cpt_data']);
            $decoded = json_decode($raw_cpt, true);
            if (is_array($decoded)) {
                $cpt_data = $decoded;
            }
        }

        $supported_modules = $this->get_supported_modules();
        $current_mod = $supported_modules[$post_type] ?? [];
        $is_internal = !empty($current_mod['is_internal']);

        // ── 1. Xử lý tạo Category độc lập (nếu người dùng chọn category_*) ───
        if ($post_type === 'category_post' || $post_type === 'category_product') {
            $tax_name = ($post_type === 'category_post') ? 'category' : 'product_cat';
            $content = "<h2>Giới thiệu về " . $title . "</h2>\n<p>Cung cấp các sản phẩm và giải pháp " . $title . " uy tín, chất lượng hàng đầu theo chủ đề " . $subject . ".</p>";

            $term = wp_insert_term($title, $tax_name, ['description' => $content]);
            $term_id = 0;
            if (is_wp_error($term)) {
                if (isset($term->error_data['term_exists'])) {
                    $term_id = $term->error_data['term_exists'];
                    wp_update_term($term_id, $tax_name, ['description' => $content]);
                } else {
                    wp_send_json_error('Lỗi tạo danh mục: ' . $term->get_error_message());
                }
            } else {
                $term_id = $term['term_id'];
            }

            $image_url = '';
            if ($post_type === 'category_product') {
                $featured_image_id = $this->download_unique_web_image($image_keyword, $post_type, 0, $title);
                if ($featured_image_id) {
                    update_term_meta($term_id, 'thumbnail_id', $featured_image_id);
                    $image_url = wp_get_attachment_image_url($featured_image_id, 'thumbnail');
                }
            }

            wp_send_json_success([
                'id'            => $term_id,
                'title'         => $title,
                'category_name' => $title,
                'image_url'     => $image_url,
                'module_label'  => $current_mod['label'] ?? 'Danh mục',
                'is_internal'   => false,
                'edit_url'      => admin_url("term.php?taxonomy={$tax_name}&tag_ID={$term_id}"),
                'view_url'      => get_term_link((int)$term_id, $tax_name)
            ]);
        }

        // ── 2. Chuẩn bị nội dung bài viết ──────────────────────────────────
        $content = '';
        $excerpt = '';

        if ($post_type === 'post' || $post_type === 'product') {
            if ($generation_mode === 'seo_optimized') {
                $content = wp_unslash($_POST['pre_generated_content'] ?? '');
                $excerpt = wp_unslash($_POST['pre_generated_excerpt'] ?? '');
            } else {
                $content = !empty($cpt_data['content']) ? wp_unslash($cpt_data['content']) : '';
                $excerpt = !empty($cpt_data['excerpt']) ? wp_unslash($cpt_data['excerpt']) : '';

                // Fallback nếu AI trả về thiếu content: Viết nội dung thực tế bằng tiếng Việt, KHÔNG DÙNG LOREM IPSUM
                if (empty($content)) {
                    $content = "<h2>Giới thiệu về " . $title . "</h2>\n";
                    $content .= "<p>Trong lĩnh vực " . $subject . ", " . $title . " là một trong những lựa chọn tiêu biểu nhận được sự quan tâm và đánh giá cao nhờ chất lượng đảm bảo cùng tính ứng dụng thực tiễn vượt trội.</p>\n";
                    $content .= "<h3>Ưu điểm và giá trị nổi bật</h3>\n";
                    $content .= "<ul>\n";
                    $content .= "<li>Thiết kế thông minh, đáp ứng các tiêu chuẩn khắt khe về độ bền và tính tiện dụng.</li>\n";
                    $content .= "<li>Được sản xuất và kiểm định kỹ lưỡng, mang lại trải nghiệm tiện nghi và hiệu quả cao cho người dùng.</li>\n";
                    $content .= "<li>Dịch vụ hỗ trợ chuyên nghiệp, bảo hành uy tín và đồng hành dài lâu cùng quý khách hàng.</li>\n";
                    $content .= "</ul>\n";
                    $content .= "<h3>Tổng kết</h3>\n";
                    $content .= "<p>Với những ưu điểm nổi trội trên, " . $title . " chắc chắn là giải pháp đáng tin cậy mang lại sự hài lòng cho người dùng quan tâm đến " . $subject . ".</p>";
                }

                if (empty($excerpt)) {
                    if ($post_type === 'product') {
                        $excerpt = "<ul><li>Cam kết chất lượng chính hãng và độ bền cao</li><li>Thiết kế hiện đại, tối ưu trải nghiệm sử dụng</li><li>Bảo hành chu đáo và hỗ trợ kỹ thuật tận tâm</li></ul>";
                    } else {
                        $excerpt = "Khám phá chi tiết về " . $title . " với những thông tin hữu ích và giá trị thực tế hàng đầu trong lĩnh vực " . $subject . ".";
                    }
                }
            }
        } elseif ($post_type === 'lx_faq') {
            $answer = !empty($cpt_data['answer']) ? $cpt_data['answer'] : 'Chúng tôi cam kết hỗ trợ tối đa mọi yêu cầu của quý khách với chính sách minh bạch và nhanh chóng nhất.';
            $content = "<p>" . $answer . "</p>";
        } elseif ($post_type === 'lx_testimonial') {
            $feedback = !empty($cpt_data['content']) ? $cpt_data['content'] : 'Tôi vô cùng hài lòng về chất lượng dịch vụ và thái độ hỗ trợ chuyên nghiệp của đội ngũ.';
            $content = "<p>" . $feedback . "</p>";
        } elseif ($post_type === 'lx_team') {
            $bio = !empty($cpt_data['bio']) ? $cpt_data['bio'] : 'Chuyên gia giàu kinh nghiệm trong lĩnh vực, luôn tận tâm mang đến giải pháp tối ưu nhất cho khách hàng.';
            $content = "<p>" . $bio . "</p>";
        } else {
            $desc = !empty($cpt_data['desc']) ? $cpt_data['desc'] : 'Thông tin chi tiết về ' . $title . ' được cập nhật đầy đủ và chuẩn xác.';
            $content = "<p>" . $desc . "</p>";
            $excerpt = $desc;
        }

        // Tạo bài viết
        $post_data = [
            'post_title'   => $title,
            'post_content' => $content,
            'post_status'  => $post_status,
            'post_type'    => $post_type,
            'post_excerpt' => $excerpt,
        ];

        $post_id = wp_insert_post($post_data);
        if (is_wp_error($post_id)) {
            wp_send_json_error('Lỗi khi lưu bài viết: ' . $post_id->get_error_message());
        }

        // ── 3. TỰ ĐỘNG TẠO VÀ GÁN DANH MỤC TƯƠNG ỨNG ─────────────────────────
        $taxonomy = $this->taxonomy_map[$post_type] ?? '';
        $target_cat_name = !empty($cpt_data['category']) ? trim($cpt_data['category']) : $subject;
        $created_new_term = false;
        $assigned_cat_name = '';

        if (!empty($taxonomy) && taxonomy_exists($taxonomy) && !empty($target_cat_name)) {
            $term_id = 0;
            // Kiểm tra term đã tồn tại chưa
            $existing_term = term_exists($target_cat_name, $taxonomy);
            if ($existing_term) {
                $term_id = is_array($existing_term) ? (int)$existing_term['term_id'] : (int)$existing_term;
                $assigned_cat_name = $target_cat_name;
            } else {
                // Tự động khởi tạo term mới trong taxonomy
                $new_term = wp_insert_term($target_cat_name, $taxonomy, [
                    'description' => 'Chuyên mục ' . $target_cat_name . ' được khởi tạo tự động theo chủ đề ' . $subject . '.',
                ]);
                if (!is_wp_error($new_term) && isset($new_term['term_id'])) {
                    $term_id = (int)$new_term['term_id'];
                    $created_new_term = true;
                    $assigned_cat_name = $target_cat_name;

                    // Nếu là danh mục sản phẩm WooCommerce, tự động tải ảnh đại diện cho danh mục mới
                    if ($taxonomy === 'product_cat') {
                        $cat_thumb_id = $this->download_unique_web_image($target_cat_name, 'category_product', 0, $target_cat_name);
                        if ($cat_thumb_id) {
                            update_term_meta($term_id, 'thumbnail_id', $cat_thumb_id);
                        }
                    }
                }
            }

            if ($term_id > 0) {
                wp_set_object_terms($post_id, (int)$term_id, $taxonomy);
            }
        }

        // ── 4. Tự động điền ACF Fields chuyên biệt theo CPT ─────────────────
        if (function_exists('lx_kit_update_field')) {
            switch ($post_type) {
                case 'lx_faq':
                    lx_kit_update_field('lx_faq_is_featured', rand(0, 1), $post_id);
                    lx_kit_update_field('lx_faq_button', ['title' => 'Xem hướng dẫn chi tiết', 'url' => '#', 'target' => ''], $post_id);
                    break;

                case 'lx_testimonial':
                    lx_kit_update_field('lx_testimonial_position', !empty($cpt_data['position']) ? $cpt_data['position'] : 'Khách hàng thân thiết', $post_id);
                    lx_kit_update_field('lx_testimonial_rating', !empty($cpt_data['rating']) ? (string)$cpt_data['rating'] : '5', $post_id);
                    lx_kit_update_field('lx_testimonial_product', !empty($cpt_data['product']) ? $cpt_data['product'] : $subject, $post_id);
                    break;

                case 'lx_project':
                    lx_kit_update_field('lx_project_client', !empty($cpt_data['client']) ? $cpt_data['client'] : 'Tập đoàn ' . $subject, $post_id);
                    lx_kit_update_field('lx_project_location', !empty($cpt_data['location']) ? $cpt_data['location'] : 'Hà Nội', $post_id);
                    lx_kit_update_field('lx_project_year', !empty($cpt_data['year']) ? $cpt_data['year'] : '2026', $post_id);
                    lx_kit_update_field('lx_project_area', !empty($cpt_data['area']) ? $cpt_data['area'] : '450m2 - 3 Tầng', $post_id);
                    lx_kit_update_field('lx_project_testimonial', 'Chúng tôi hoàn toàn tin tưởng và đánh giá rất cao năng lực triển khai thực tế của đơn vị.', $post_id);
                    lx_kit_update_field('lx_project_specs', [
                        ['spec_label' => 'Quy mô diện tích', 'spec_value' => !empty($cpt_data['area']) ? $cpt_data['area'] : 'Tiêu chuẩn cao cấp'],
                        ['spec_label' => 'Phong cách thiết kế', 'spec_value' => 'Hiện đại & Sang trọng'],
                        ['spec_label' => 'Thời gian thi công', 'spec_value' => '3 tháng']
                    ], $post_id);
                    break;

                case 'lx_service':
                    $service_icons = ['fa-solid fa-award', 'fa-solid fa-star', 'fa-solid fa-shield-halved', 'fa-solid fa-bolt', 'fa-solid fa-gears', 'fa-solid fa-chart-line', 'fa-solid fa-handshake', 'fa-solid fa-check-circle'];
                    lx_kit_update_field('lx_service_icon_type', 'fontawesome', $post_id);
                    lx_kit_update_field('lx_service_icon_class', $service_icons[array_rand($service_icons)], $post_id);
                    lx_kit_update_field('lx_service_price_text', !empty($cpt_data['price_text']) ? $cpt_data['price_text'] : 'Chỉ từ 2.000.000đ', $post_id);
                    lx_kit_update_field('lx_service_btn', ['title' => 'Tư vấn ngay', 'url' => '#contact', 'target' => ''], $post_id);
                    $features_raw = !empty($cpt_data['features']) && is_array($cpt_data['features']) ? $cpt_data['features'] : ['Cam kết chất lượng chuẩn quốc tế', 'Đội ngũ chuyên nghiệp giàu kinh nghiệm', 'Bảo hành và hỗ trợ 24/7'];
                    $features_repeater = [];
                    foreach ($features_raw as $feat) {
                        $features_repeater[] = ['feature_item' => $feat];
                    }
                    lx_kit_update_field('lx_service_features', $features_repeater, $post_id);
                    break;

                case 'lx_team':
                    lx_kit_update_field('lx_team_position', !empty($cpt_data['position']) ? $cpt_data['position'] : 'Chuyên gia cao cấp', $post_id);
                    lx_kit_update_field('lx_team_degree', !empty($cpt_data['degree']) ? $cpt_data['degree'] : 'Thạc sĩ chuyên ngành', $post_id);
                    lx_kit_update_field('lx_team_experience', !empty($cpt_data['experience']) ? $cpt_data['experience'] : '10+ năm kinh nghiệm', $post_id);
                    lx_kit_update_field('lx_team_phone', '090' . rand(1000000, 9999999), $post_id);
                    lx_kit_update_field('lx_team_zalo', 'https://zalo.me', $post_id);
                    lx_kit_update_field('lx_team_facebook', 'https://facebook.com', $post_id);
                    break;

                case 'lx_partner':
                    lx_kit_update_field('lx_partner_website', 'https://brand-domain.com', $post_id);
                    lx_kit_update_field('lx_partner_type', !empty($cpt_data['partner_type']) ? $cpt_data['partner_type'] : 'strategic', $post_id);
                    lx_kit_update_field('lx_partner_featured', 1, $post_id);
                    break;

                case 'lx_branch':
                    lx_kit_update_field('lx_branch_is_headquarter', 0, $post_id);
                    lx_kit_update_field('lx_branch_address', !empty($cpt_data['address']) ? $cpt_data['address'] : 'Số ' . rand(10, 200) . ' Phố Huế, Hà Nội', $post_id);
                    lx_kit_update_field('lx_branch_hotline', !empty($cpt_data['hotline']) ? $cpt_data['hotline'] : '1900 ' . rand(1000, 9999), $post_id);
                    lx_kit_update_field('lx_branch_email', 'contact@branch.vn', $post_id);
                    lx_kit_update_field('lx_branch_hours', !empty($cpt_data['hours']) ? $cpt_data['hours'] : '08:00 - 21:00 (Thứ 2 - Chủ Nhật)', $post_id);
                    break;

                case 'lx_pricing':
                    lx_kit_update_field('lx_pricing_price', !empty($cpt_data['price']) ? $cpt_data['price'] : '990.000đ', $post_id);
                    lx_kit_update_field('lx_pricing_original_price', !empty($cpt_data['original_price']) ? $cpt_data['original_price'] : '1.490.000đ', $post_id);
                    lx_kit_update_field('lx_pricing_period', !empty($cpt_data['period']) ? $cpt_data['period'] : '/tháng', $post_id);
                    lx_kit_update_field('lx_pricing_badge', !empty($cpt_data['badge']) ? $cpt_data['badge'] : '', $post_id);
                    lx_kit_update_field('lx_pricing_is_featured', !empty($cpt_data['is_featured']) ? 1 : 0, $post_id);
                    lx_kit_update_field('lx_pricing_btn', ['title' => 'Đăng ký ngay', 'url' => '#order', 'target' => ''], $post_id);
                    $pricing_features_raw = !empty($cpt_data['features']) && is_array($cpt_data['features']) ? $cpt_data['features'] : ['Hỗ trợ kỹ thuật 24/7', 'Tùy biến thương hiệu riêng', 'Miễn phí cập nhật trọn đời'];
                    $pricing_repeater = [];
                    foreach ($pricing_features_raw as $pf) {
                        $pricing_repeater[] = ['feature_text' => $pf, 'feature_included' => 1];
                    }
                    lx_kit_update_field('lx_pricing_features', $pricing_repeater, $post_id);
                    break;

                case 'lx_document':
                    lx_kit_update_field('lx_document_format', !empty($cpt_data['format']) ? $cpt_data['format'] : 'PDF - 32 Trang', $post_id);
                    lx_kit_update_field('lx_document_file_size', !empty($cpt_data['file_size']) ? $cpt_data['file_size'] : rand(5, 25) . '.' . rand(1, 9) . ' MB', $post_id);
                    lx_kit_update_field('lx_document_require_form', 0, $post_id);
                    break;
            }
        }

        // Cấu hình giá WooCommerce nếu là sản phẩm
        if ($post_type === 'product') {
            $random_price = rand(100, 2000) * 1000;
            update_post_meta($post_id, '_regular_price', $random_price);
            if (rand(0, 1)) {
                $discount = rand(10, min(100, ($random_price / 1000) - 10)) * 1000;
                $sale_price = $random_price - $discount;
                update_post_meta($post_id, '_sale_price', $sale_price);
                update_post_meta($post_id, '_price', $sale_price);
            } else {
                update_post_meta($post_id, '_price', $random_price);
            }
            update_post_meta($post_id, '_stock_status', 'instock');
            update_post_meta($post_id, '_manage_stock', 'no');
            wp_set_object_terms($post_id, 'simple', 'product_type');
        }

        // ── 5. Tải ảnh mạng thật & Chống trùng lặp ─────────────────────────
        $featured_image_id = 0;
        $has_image = !empty($current_mod['has_image']);

        if ($has_image && (!empty($title) || !empty($image_keyword))) {
            $featured_image_id = $this->download_unique_web_image($image_keyword, $post_type, $post_id, $title);
            if ($featured_image_id) {
                set_post_thumbnail($post_id, $featured_image_id);
            }
        }

        $image_url = '';
        if ($featured_image_id) {
            $image_url = wp_get_attachment_image_url($featured_image_id, 'thumbnail');
        }

        wp_send_json_success([
            'id'               => $post_id,
            'title'            => $title,
            'category_name'    => $assigned_cat_name,
            'created_new_term' => $created_new_term,
            'image_url'        => $image_url,
            'module_label'     => $current_mod['label'] ?? $post_type,
            'is_internal'      => $is_internal,
            'edit_url'         => get_edit_post_link($post_id, 'raw'),
            'view_url'         => get_permalink($post_id)
        ]);
    }
}

new LX_Post_Demo();
