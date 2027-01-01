<?php
if (!defined('ABSPATH')) {
    exit;
}

class LX_Admin_SEO_Check {
    public function __construct() {
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        add_action('admin_footer-index.php', [$this, 'render_dashboard_popup']);
        add_action('wp_ajax_lx_seo_check_get', [$this, 'ajax_get']);
        add_action('wp_ajax_lx_seo_check_save', [$this, 'ajax_save']);
        add_action('wp_ajax_lx_seo_check_ai', [$this, 'ajax_ai']);
        add_action('wp_ajax_lx_seo_install_litespeed', [$this, 'ajax_install_litespeed']);
        add_action('wp_ajax_lx_seo_preload_cache', [$this, 'ajax_preload_cache']);
        add_action('wp_ajax_lx_seo_purge_cache', [$this, 'ajax_purge_cache']);
        add_action('wp_ajax_lx_seo_refresh_cache_table', [$this, 'ajax_refresh_cache_table']);
    }

    public function enqueue_admin_assets($hook) {
        if ($hook === 'index.php' && $this->can_manage()) {
            wp_enqueue_media();
        }
    }

    private function can_manage() {
        return current_user_can('manage_options');
    }

    private function homepage_id() {
        $front_id = (int) get_option('page_on_front');
        if (get_option('show_on_front') === 'page' && $front_id > 0) {
            return $front_id;
        }
        return 0;
    }

    private function page_choices() {
        $pages = get_pages([
            'post_status' => ['publish', 'draft', 'private'],
            'sort_column' => 'post_title',
            'sort_order' => 'ASC',
        ]);

        $choices = [];
        foreach ($pages as $page) {
            $choices[] = [
                'id' => (int) $page->ID,
                'title' => get_the_title($page->ID),
                'status' => get_post_status($page->ID),
            ];
        }

        return $choices;
    }

    private function permalink_choices() {
        return [
            '' => 'Mặc định (?p=123)',
            '/%postname%/' => 'Tên bài viết (/sample-post/)',
            '/%category%/%postname%/' => 'Danh mục + tên bài viết',
            '/%year%/%monthnum%/%postname%/' => 'Tháng + tên bài viết',
        ];
    }

    private function is_local_environment() {
        if (function_exists('wp_get_environment_type') && wp_get_environment_type() === 'local') {
            return true;
        }

        $host = strtolower((string) parse_url(home_url(), PHP_URL_HOST));
        if (empty($host) && !empty($_SERVER['HTTP_HOST'])) {
            $host = strtolower(explode(':', (string) $_SERVER['HTTP_HOST'])[0]);
        }

        if (
            $host === 'localhost' ||
            $host === '127.0.0.1' ||
            $host === '::1' ||
            substr($host, -6) === '.local' ||
            substr($host, -5) === '.test' ||
            substr($host, -10) === '.localhost'
        ) {
            return true;
        }

        return false;
    }

    private function get_timezone_options_html($selected_tz = '') {
        if ('' === $selected_tz) {
            $current_offset = get_option('gmt_offset');
            $selected_tz    = get_option('timezone_string');

            if (false !== strpos($selected_tz, 'Etc/GMT')) {
                $selected_tz = '';
            }

            if (empty($selected_tz)) {
                if (0 === (int) $current_offset) {
                    $selected_tz = 'UTC+7';
                } elseif ($current_offset < 0) {
                    $selected_tz = 'UTC' . $current_offset;
                } else {
                    $selected_tz = 'UTC+' . $current_offset;
                }
            }
        }

        return wp_timezone_choice($selected_tz, get_user_locale());
    }

    private function get_language_dropdown_html($selected_locale = null) {
        require_once ABSPATH . 'wp-admin/includes/translation-install.php';

        $languages    = get_available_languages();
        $translations = wp_get_available_translations();

        if (!is_multisite() && defined('WPLANG') && '' !== WPLANG && 'en_US' !== WPLANG && !in_array(WPLANG, $languages, true)) {
            $languages[] = WPLANG;
        }

        if (null === $selected_locale) {
            $selected_locale = get_locale();
            if (!in_array($selected_locale, $languages, true)) {
                $selected_locale = '';
            }
            if (empty($selected_locale) || 'en_US' === $selected_locale) {
                $selected_locale = 'vi';
            }
        }

        return wp_dropdown_languages([
            'name'                        => 'WPLANG',
            'id'                          => 'lx-seo-language',
            'selected'                    => $selected_locale,
            'languages'                   => $languages,
            'translations'                => $translations,
            'show_available_translations' => current_user_can('install_languages') && wp_can_install_language_pack(),
            'echo'                        => false,
        ]);
    }

    private function check_litespeed_cache() {
        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $plugin_file  = 'litespeed-cache/litespeed-cache.php';
        $is_active    = defined('LSCWP_V') || class_exists('\\LiteSpeed\\Core') || is_plugin_active($plugin_file);
        $is_installed = $is_active || file_exists(WP_PLUGIN_DIR . '/' . $plugin_file);

        if ($is_active) {
            $settings_url  = admin_url('admin.php?page=litespeed');
            $actions_html  = '<button type="button" class="lx-seo-action-btn primary" id="lx-seo-btn-preload-cache" title="Tự động nạp trước và tạo cache tĩnh cho tất cả các trang trên website, không phải vào từng trang"><span class="dashicons dashicons-performance" style="font-size:13px;width:13px;height:13px;line-height:13px;"></span> Đặt cache toàn bộ trang</button>';
            $actions_html .= '<button type="button" class="lx-seo-action-btn" id="lx-seo-btn-refresh-cache-left" style="background:#f0fdfa;border-color:#99f6e4;color:#0f766e;" title="Quét kiểm tra và cập nhật danh sách trang đã được cache"><span class="dashicons dashicons-search" style="font-size:13px;width:13px;height:13px;line-height:13px;"></span> Quét kiểm tra</button>';
            $actions_html .= '<button type="button" class="lx-seo-action-btn danger" id="lx-seo-btn-purge-cache" title="Xóa toàn bộ cache LiteSpeed đã lưu"><span class="dashicons dashicons-trash" style="font-size:13px;width:13px;height:13px;line-height:13px;"></span> Xóa cache toàn trang</button>';
            $actions_html .= '<a href="' . esc_url($settings_url) . '" target="_blank" class="lx-seo-action-btn secondary"><span class="dashicons dashicons-admin-settings" style="font-size:13px;width:13px;height:13px;line-height:13px;"></span> Cài đặt LiteSpeed</a>';

            return [
                'key'          => 'litespeed_cache',
                'label'        => 'Tối ưu tốc độ (LiteSpeed Cache)',
                'status'       => 'ok',
                'note'         => 'Tuyệt vời! LiteSpeed Cache đã được kích hoạt, tối ưu bộ nhớ đệm và cải thiện điểm Core Web Vitals cho SEO.',
                'actions_html' => $actions_html,
            ];
        }

        if ($is_installed) {
            $actions_html = '';
            if (current_user_can('activate_plugins')) {
                $actions_html = '<button type="button" class="lx-seo-action-btn primary" id="lx-seo-btn-activate-lscwp"><span class="dashicons dashicons-controls-play" style="font-size:13px;width:13px;height:13px;line-height:13px;"></span> Kích hoạt LiteSpeed ngay</button>';
            }

            return [
                'key'          => 'litespeed_cache',
                'label'        => 'Tối ưu tốc độ (LiteSpeed Cache)',
                'status'       => 'warn',
                'note'         => 'Plugin LiteSpeed Cache đã được cài đặt nhưng chưa được kích hoạt. Hãy kích hoạt để tăng tốc độ website.',
                'actions_html' => $actions_html,
            ];
        }

        $actions_html = '';
        if ($this->can_manage()) {
            $actions_html = '<button type="button" class="lx-seo-action-btn primary" id="lx-seo-btn-install-lscwp"><span class="dashicons dashicons-download" style="font-size:13px;width:13px;height:13px;line-height:13px;"></span> Cài đặt &amp; Kích hoạt ngay</button>';
        }

        return [
            'key'          => 'litespeed_cache',
            'label'        => 'Tối ưu tốc độ (LiteSpeed Cache)',
            'status'       => 'warn',
            'note'         => 'Chưa cài đặt plugin LiteSpeed Cache. Tốc độ tải trang là yếu tố xếp hạng quan trọng của Google, khuyến nghị cài đặt ngay.',
            'actions_html' => $actions_html,
        ];
    }

    private function get_cached_pages() {
        global $wpdb;

        $items = [];
        $urls_seen = [];

        // 1. Kiểm tra bảng thực tế của LiteSpeed Cache trong database
        $table_url  = $wpdb->prefix . 'litespeed_url';
        $table_file = $wpdb->prefix . 'litespeed_url_file';
        $has_table  = ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_url)) === $table_url);

        if ($has_table) {
            $rows = $wpdb->get_results("
                SELECT u.id, u.url, MIN(f.filename) as sample_file, MIN(f.type) as file_type
                FROM {$table_url} u
                LEFT JOIN {$table_file} f ON f.url_id = u.id
                GROUP BY u.id, u.url
                ORDER BY u.id DESC
            ");

            if (!empty($rows)) {
                $front_id   = (int) get_option('page_on_front');
                $home_clean = untrailingslashit(home_url('/'));

                foreach ($rows as $r) {
                    $url = $r->url;
                    $url_clean = untrailingslashit($url);
                    if (isset($urls_seen[$url_clean])) {
                        continue;
                    }
                    $urls_seen[$url_clean] = true;

                    $title = '';
                    $type  = 'Trang';

                    if ($url_clean === $home_clean || $url_clean . '/' === home_url('/')) {
                        $title = 'Trang chủ' . ($front_id ? ' (' . get_the_title($front_id) . ')' : '');
                        $type  = 'Trang chủ';
                    } else {
                        $post_id = url_to_postid($url);
                        if ($post_id) {
                            $title = get_the_title($post_id);
                            $ptype = get_post_type($post_id);
                            if ($ptype === 'page') {
                                $type = 'Trang tĩnh';
                            } elseif ($ptype === 'post') {
                                $type = 'Bài viết';
                            } elseif ($ptype === 'product') {
                                $type = 'Sản phẩm';
                            } else {
                                $type = ucfirst($ptype);
                            }
                        } else {
                            $parsed = parse_url($url);
                            $path   = trim($parsed['path'] ?? '', '/');
                            $title  = !empty($path) ? '/' . $path : $url;
                            $type   = 'Đường dẫn';
                        }
                    }

                    $mtime = 0;
                    if (!empty($r->sample_file)) {
                        $subdir   = ((int) $r->file_type === 1) ? 'css' : 'js';
                        $ext      = ((int) $r->file_type === 1) ? '.css' : '.js';
                        $filepath = WP_CONTENT_DIR . '/litespeed/' . $subdir . '/' . $r->sample_file . $ext;
                        if (file_exists($filepath)) {
                            $mtime = filemtime($filepath);
                        }
                    }

                    $items[] = [
                        'url'       => $url,
                        'title'     => $title,
                        'type'      => $type,
                        'status'    => 'cached',
                        'time'      => $mtime ?: time(),
                        'time_text' => $mtime ? date_i18n('d/m/Y H:i:s', $mtime) : 'Đã nạp',
                    ];
                }
            }
        }

        // 2. Bổ sung các trang từ lần nạp preload thủ công (nếu chưa có trong danh sách)
        $saved = get_option('lx_lscwp_cached_pages', []);
        if (is_array($saved) && !empty($saved)) {
            foreach ($saved as $s) {
                $u_clean = untrailingslashit($s['url'] ?? '');
                if (!empty($u_clean) && !isset($urls_seen[$u_clean])) {
                    $urls_seen[$u_clean] = true;
                    $items[] = $s;
                }
            }
        }

        return $items;
    }

    private function get_last_cached_time($cached_pages = null) {
        $last_cached = get_option('lx_lscwp_last_cached_time', '');
        if (empty($last_cached)) {
            if ($cached_pages === null) {
                $cached_pages = $this->get_cached_pages();
            }
            if (!empty($cached_pages)) {
                $max_t = 0;
                foreach ($cached_pages as $cp) {
                    if (!empty($cp['time']) && $cp['time'] > $max_t) {
                        $max_t = $cp['time'];
                    }
                }
                if ($max_t > 0) {
                    $last_cached = date_i18n('d/m/Y H:i:s', $max_t);
                }
            }
        }
        return $last_cached;
    }

    private function get_data() {
        $home_id = $this->homepage_id();
        $site_icon_id = (int) get_option('site_icon');

        $current_offset = get_option('gmt_offset');
        $tzstring       = get_option('timezone_string');
        if (false !== strpos($tzstring, 'Etc/GMT')) {
            $tzstring = '';
        }
        if (empty($tzstring)) {
            if (0 === (int) $current_offset) {
                $tzstring = 'UTC+7';
            } elseif ($current_offset < 0) {
                $tzstring = 'UTC' . $current_offset;
            } else {
                $tzstring = 'UTC+' . $current_offset;
            }
        }

        $locale    = get_locale();
        $languages = get_available_languages();
        if (!in_array($locale, $languages, true)) {
            $locale = '';
        }
        if (empty($locale) || 'en_US' === $locale) {
            $locale = 'vi';
        }

        $cached_pages = $this->get_cached_pages();

        $data = [
            'site_title'       => get_option('blogname'),
            'tagline'          => get_option('blogdescription'),
            'language'         => $locale,
            'timezone'         => $tzstring,
            'site_icon_id'     => $site_icon_id,
            'site_icon_url'    => $site_icon_id ? get_site_icon_url(64) : '',
            'blog_public'      => (string) get_option('blog_public'),
            'show_on_front'    => get_option('show_on_front'),
            'page_on_front'    => (int) get_option('page_on_front'),
            'homepage_id'      => $home_id,
            'homepage_title'   => $home_id ? get_the_title($home_id) : '',
            'homepage_edit'    => $home_id ? get_edit_post_link($home_id, '') : '',
            'page_choices'     => $this->page_choices(),
            'permalink'        => get_option('permalink_structure'),
            'permalink_choices'=> $this->permalink_choices(),
            'yoast_installed'  => defined('WPSEO_VERSION'),
            'litespeed_active' => defined('LSCWP_V') || class_exists('\\LiteSpeed\\Core'),
            'home_focuskw'     => $home_id ? get_post_meta($home_id, '_yoast_wpseo_focuskw', true) : '',
            'home_seo_title'   => $home_id ? get_post_meta($home_id, '_yoast_wpseo_title', true) : '',
            'home_metadesc'    => $home_id ? get_post_meta($home_id, '_yoast_wpseo_metadesc', true) : '',
            'home_thumb_id'    => $home_id ? (int) get_post_thumbnail_id($home_id) : 0,
            'home_thumb_url'   => $home_id && get_post_thumbnail_id($home_id) ? get_the_post_thumbnail_url($home_id, 'thumbnail') : '',
            'home_url'         => home_url('/'),
            'nonce'            => wp_create_nonce('lx_seo_check_nonce'),
            'checks'           => [],
            'cached_pages'     => $cached_pages,
            'last_cached_time' => $this->get_last_cached_time($cached_pages),
        ];

        $generic_words = ['just another wordpress site', 'website', 'home', 'trang chu', 'demo', 'test', 'landing page', 'mot trang web su dung wordpress'];
        $title_ok = strlen(trim($data['site_title'])) >= 3 && !in_array(strtolower(trim($data['site_title'])), $generic_words, true);
        $tagline_ok = strlen(trim($data['tagline'])) >= 12 && !in_array(strtolower(trim($data['tagline'])), $generic_words, true);

        $actual_lang = (string) get_option('WPLANG');
        $actual_tz   = (string) get_option('timezone_string');
        $actual_gmt  = get_option('gmt_offset');

        $is_saved_vn_tz   = ($actual_tz === 'Asia/Ho_Chi_Minh' || $actual_tz === 'UTC+7' || (int) $actual_gmt === 7);
        $is_saved_vn_lang = ($actual_lang === 'vi' || get_locale() === 'vi');
        $is_vn_optimized  = $is_saved_vn_tz && $is_saved_vn_lang;

        if ($is_vn_optimized) {
            $market_status = 'ok';
            $market_note   = 'Rất tốt! Website đã cài đặt chuẩn ngôn ngữ Tiếng Việt và múi giờ Việt Nam (+07:00).';
        } else {
            $market_status = 'warn';
            $market_note   = 'Khuyến nghị: Chuyển sang Tiếng Việt và múi giờ +7 (hệ thống đã tự động chọn sẵn gợi ý, hãy nhấn Lưu cấu hình SEO để kích hoạt).';
        }

        // Đánh giá chi tiết SEO On-Page Trang chủ
        $home_title     = trim((string) $data['home_seo_title']);
        $home_desc      = trim((string) $data['home_metadesc']);
        $home_focuskw   = trim((string) $data['home_focuskw']);
        $home_title_len = mb_strlen($home_title);
        $home_desc_len  = mb_strlen($home_desc);
        $has_thumb      = !empty($data['home_thumb_id']);

        $home_issues = [];
        if (!$home_id) {
            $home_issues[] = 'Chưa thiết lập trang chủ tĩnh';
        }
        if (empty($home_focuskw)) {
            $home_issues[] = 'Chưa có từ khóa chính';
        }
        if ($home_title_len === 0) {
            $home_issues[] = 'Chưa có tiêu đề SEO';
        } elseif ($home_title_len > 60) {
            $home_issues[] = "Tiêu đề SEO quá dài ({$home_title_len}/60 ký tự)";
        } elseif ($home_title_len < 30) {
            $home_issues[] = "Tiêu đề SEO quá ngắn ({$home_title_len}/60 ký tự)";
        }

        if ($home_desc_len === 0) {
            $home_issues[] = 'Chưa có mô tả Meta';
        } elseif ($home_desc_len > 160) {
            $over_desc = $home_desc_len - 160;
            $home_issues[] = "Mô tả Meta quá dài ({$home_desc_len}/160 ký tự - vượt {$over_desc} ký tự)";
        } elseif ($home_desc_len < 80) {
            $home_issues[] = "Mô tả Meta quá ngắn ({$home_desc_len}/160 ký tự)";
        }

        if (!$has_thumb) {
            $home_issues[] = 'Chưa có ảnh đại diện chia sẻ';
        }

        if (empty($home_issues)) {
            $home_status = 'ok';
            $home_note   = "Rất tốt! Tiêu đề ({$home_title_len}/60) và mô tả ({$home_desc_len}/160) đạt chuẩn độ dài Google, đầy đủ từ khóa và ảnh đại diện.";
        } else {
            $home_status = 'warn';
            $home_note   = 'Cần tối ưu On-Page: ' . implode(', ', $home_issues) . '.';
        }

        $is_ssl   = is_ssl() || strpos(home_url(), 'https://') === 0;
        $is_local = $this->is_local_environment();

        if ($is_ssl) {
            $ssl_status = 'ok';
            $ssl_note   = 'Website đang chạy giao thức bảo mật HTTPS an toàn.';
        } elseif ($is_local) {
            $ssl_status = 'ok';
            $ssl_note   = 'Môi trường Localhost (mặc định đạt chuẩn khi phát triển nội bộ, hãy cài đặt chứng chỉ SSL khi lên tên miền chính thức).';
        } else {
            $ssl_status = 'warn';
            $ssl_note   = 'Website chưa kích hoạt HTTPS, nên cài đặt chứng chỉ SSL để Google ưu tiên xếp hạng.';
        }

        $data['checks'] = [
            [
                'key'    => 'identity',
                'label'  => 'Tên website & Khẩu hiệu',
                'status' => ($title_ok && $tagline_ok) ? 'ok' : 'warn',
                'note'   => ($title_ok && $tagline_ok) ? 'Đã có tên thương hiệu và khẩu hiệu rõ ràng, không bị chung chung.' : 'Cần bổ sung khẩu hiệu thể hiện rõ ngành nghề, dịch vụ hoặc giá trị cốt lõi.',
            ],
            [
                'key'    => 'market',
                'label'  => 'Ngôn ngữ & Múi giờ chuẩn',
                'status' => $market_status,
                'note'   => $market_note,
            ],
            [
                'key'    => 'icon',
                'label'  => 'Biểu tượng Favicon',
                'status' => $site_icon_id ? 'ok' : 'warn',
                'note'   => $site_icon_id ? 'Đã có biểu tượng Favicon hiển thị trên tab trình duyệt và kết quả Google.' : 'Chưa có biểu tượng website (khuyến nghị tải lên ảnh vuông 512x512 px).',
            ],
            [
                'key'    => 'homepage',
                'label'  => 'SEO On-Page Trang chủ',
                'status' => $home_status,
                'note'   => $home_note,
            ],
            [
                'key'    => 'visibility',
                'label'  => 'Trạng thái Lập chỉ mục Google',
                'status' => $data['blog_public'] === '1' ? 'ok' : 'bad',
                'note'   => $data['blog_public'] === '1' ? 'Rất tốt! Google và các công cụ tìm kiếm được phép thu thập dữ liệu và xếp hạng.' : 'CẢNH BÁO: Website đang chặn Google index, cần mở ngay khi bàn giao hoặc chạy thật!',
            ],
            [
                'key'    => 'permalink',
                'label'  => 'Đường dẫn tĩnh thân thiện (URL)',
                'status' => get_option('permalink_structure') ? 'ok' : 'warn',
                'note'   => get_option('permalink_structure') ? 'Cấu trúc liên kết tĩnh đã tối ưu chuẩn SEO, ngắn gọn và dễ hiểu.' : 'Nên cài đặt cấu trúc permalink dạng Tiêu đề bài viết (/sample-post/).',
            ],
            [
                'key'    => 'ssl',
                'label'  => 'Chứng chỉ bảo mật HTTPS (SSL)',
                'status' => $ssl_status,
                'note'   => $ssl_note,
            ],
            $this->check_litespeed_cache(),
        ];

        return $data;
    }

    public function ajax_get() {
        ob_start();
        if (!check_ajax_referer('lx_seo_check_nonce', 'nonce', false)) {
            ob_end_clean();
            wp_send_json_error('Phiên làm việc đã hết hạn. Vui lòng tải lại trang.');
        }
        if (!$this->can_manage()) {
            ob_end_clean();
            wp_send_json_error('Permission denied.');
        }
        $data = $this->get_data();
        ob_end_clean();
        wp_send_json_success($data);
    }

    public function ajax_save() {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        ob_start();

        if (!check_ajax_referer('lx_seo_check_nonce', 'nonce', false)) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            wp_send_json_error('Phiên làm việc đã hết hạn. Vui lòng tải lại trang.');
        }
        if (!$this->can_manage()) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            wp_send_json_error('Permission denied.');
        }

        try {
            if (isset($_POST['site_title'])) {
                $site_title = sanitize_text_field(wp_unslash($_POST['site_title']));
                if ($site_title !== (string) get_option('blogname')) {
                    update_option('blogname', $site_title);
                }
            }

            if (isset($_POST['tagline'])) {
                $tagline = sanitize_text_field(wp_unslash($_POST['tagline']));
                if ($tagline !== (string) get_option('blogdescription')) {
                    update_option('blogdescription', $tagline);
                }
            }

            if (isset($_POST['language'])) {
                $lang = sanitize_text_field(wp_unslash($_POST['language']));
                $cur_lang = (string) get_option('WPLANG');
                if ($lang !== $cur_lang) {
                    if (!empty($lang) && current_user_can('install_languages')) {
                        $available = get_available_languages();
                        if (!in_array($lang, $available, true) && function_exists('wp_can_install_language_pack') && wp_can_install_language_pack()) {
                            require_once ABSPATH . 'wp-admin/includes/translation-install.php';
                            $downloaded = wp_download_language_pack($lang);
                            if ($downloaded) {
                                $lang = $downloaded;
                            }
                        }
                    }
                    update_option('WPLANG', $lang);
                    unset($GLOBALS['locale']);
                }
            }

            if (isset($_POST['timezone'])) {
                $tz = sanitize_text_field(wp_unslash($_POST['timezone']));
                $cur_tz  = (string) get_option('timezone_string');
                $cur_gmt = (string) get_option('gmt_offset');
                if (!empty($tz) && preg_match('/^UTC[+-]/', $tz)) {
                    $gmt_offset = preg_replace('/UTC\+?/', '', $tz);
                    if ($cur_gmt !== (string) $gmt_offset || $cur_tz !== '') {
                        update_option('gmt_offset', $gmt_offset);
                        update_option('timezone_string', '');
                    }
                } elseif (in_array($tz, timezone_identifiers_list(DateTimeZone::ALL_WITH_BC), true)) {
                    if ($cur_tz !== $tz || $cur_gmt !== '') {
                        update_option('timezone_string', $tz);
                        update_option('gmt_offset', '');
                    }
                }
            }

            if (isset($_POST['blog_public'])) {
                $bp = !empty($_POST['blog_public']) ? '1' : '0';
                if ($bp !== (string) get_option('blog_public')) {
                    update_option('blog_public', $bp);
                }
            }

            $show_on_front = sanitize_text_field(wp_unslash($_POST['show_on_front'] ?? ''));
            $page_on_front = isset($_POST['page_on_front']) ? (int) $_POST['page_on_front'] : 0;
            $cur_show = (string) get_option('show_on_front');
            $cur_page = (int) get_option('page_on_front');

            if ($show_on_front === 'posts') {
                if ($cur_show !== 'posts') {
                    update_option('show_on_front', 'posts');
                }
            } elseif ($show_on_front === 'page' && $page_on_front > 0 && get_post_type($page_on_front) === 'page') {
                if ($cur_show !== 'page') {
                    update_option('show_on_front', 'page');
                }
                if ($cur_page !== $page_on_front) {
                    update_option('page_on_front', $page_on_front);
                }
            }

            $permalink = sanitize_text_field(wp_unslash($_POST['permalink'] ?? ''));
            $cur_permalink = (string) get_option('permalink_structure');
            if (array_key_exists($permalink, $this->permalink_choices()) && $permalink !== $cur_permalink) {
                update_option('permalink_structure', $permalink);
                flush_rewrite_rules(false);
            }

            if (isset($_POST['site_icon_id'])) {
                $site_icon_id = (int) $_POST['site_icon_id'];
                if ($site_icon_id > 0) {
                    update_option('site_icon', $site_icon_id);
                } else {
                    delete_option('site_icon');
                }
            }

            $home_id = $this->homepage_id();
            if (!$home_id && $cur_page > 0) {
                $home_id = $cur_page;
            }

            if ($home_id) {
                if (isset($_POST['home_focuskw'])) {
                    update_post_meta($home_id, '_yoast_wpseo_focuskw', sanitize_text_field(wp_unslash($_POST['home_focuskw'])));
                }
                if (isset($_POST['home_seo_title'])) {
                    update_post_meta($home_id, '_yoast_wpseo_title', sanitize_text_field(wp_unslash($_POST['home_seo_title'])));
                }
                if (isset($_POST['home_metadesc'])) {
                    update_post_meta($home_id, '_yoast_wpseo_metadesc', sanitize_textarea_field(wp_unslash($_POST['home_metadesc'])));
                }
                if (isset($_POST['home_thumb_id'])) {
                    $thumb_id = (int) $_POST['home_thumb_id'];
                    if ($thumb_id > 0) {
                        set_post_thumbnail($home_id, $thumb_id);
                    } else {
                        delete_post_thumbnail($home_id);
                    }
                }
            }

            $data = $this->get_data();
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            wp_send_json_success($data);
        } catch (\Throwable $e) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            wp_send_json_error('Lỗi khi lưu: ' . $e->getMessage());
        }
    }

    private function extract_homepage_content($home_id = 0) {
        if (function_exists('lx_extract_post_ai_context')) {
            return lx_extract_post_ai_context($home_id, [
                'include_company'         => true,
                'include_recent_if_empty' => true,
                'max_chars'               => 3800,
            ]);
        }
        return $home_id ? mb_substr(wp_strip_all_tags((string) get_post_field('post_content', $home_id)), 0, 3800, 'UTF-8') : '';
    }

    public function ajax_ai() {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        ob_start();

        if (!check_ajax_referer('lx_seo_check_nonce', 'nonce', false)) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            wp_send_json_error('Phiên làm việc đã hết hạn. Vui lòng tải lại trang.');
        }
        if (!$this->can_manage()) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            wp_send_json_error('Permission denied.');
        }

        try {
            if (function_exists('lx_get_gemini_api_keys')) {
                $api_keys = lx_get_gemini_api_keys();
            } else {
                $keys_str = get_option('options_lx_global_ai_keys', '');
                if (!$keys_str) {
                    $keys_str = get_option('lx_post_demo_api_key', '');
                }
                if (!$keys_str) {
                    $keys_str = get_option('lx_ai_api_key', '');
                }
                $api_keys = array_values(array_filter(array_map('trim', preg_split('/[\r\n]+/', (string) $keys_str))));
            }

            if (empty($api_keys) || !function_exists('lx_gemini_generate_text')) {
                while (ob_get_level() > 0) {
                    ob_end_clean();
                }
                wp_send_json_error('Chưa cấu hình Gemini API Key tại Theme Settings > Cài đặt chung.');
            }

            $show_on_front = isset($_POST['show_on_front']) ? sanitize_text_field(wp_unslash($_POST['show_on_front'])) : '';
            $req_page_id   = isset($_POST['page_id']) ? (int) $_POST['page_id'] : 0;

            if ($show_on_front === 'posts') {
                $home_id = 0;
            } elseif ($req_page_id > 0 && get_post_type($req_page_id) === 'page') {
                $home_id = $req_page_id;
            } else {
                $home_id = $this->homepage_id();
            }

            $content = $this->extract_homepage_content($home_id);

            $field            = isset($_POST['field']) ? sanitize_text_field(wp_unslash($_POST['field'])) : 'all';
            $context_brand    = isset($_POST['brand']) ? sanitize_text_field(wp_unslash($_POST['brand'])) : (string) get_option('blogname');
            $context_tagline  = isset($_POST['tagline']) ? sanitize_text_field(wp_unslash($_POST['tagline'])) : (string) get_option('blogdescription');
            $context_kw       = isset($_POST['focuskw']) ? sanitize_text_field(wp_unslash($_POST['focuskw'])) : '';
            $context_seo_title = isset($_POST['seo_title']) ? sanitize_text_field(wp_unslash($_POST['seo_title'])) : '';
            $context_metadesc = isset($_POST['metadesc']) ? sanitize_textarea_field(wp_unslash($_POST['metadesc'])) : '';

            $context_block  = "THÔNG TIN HIỆN TẠI:\n";
            $context_block .= "- Thương hiệu / Tên website: " . ($context_brand !== '' ? $context_brand : '(chưa có)') . "\n";
            $context_block .= "- Khẩu hiệu (Tagline): " . ($context_tagline !== '' ? $context_tagline : '(chưa có)') . "\n";
            if ($context_kw !== '') {
                $context_block .= "- Từ khóa chính đã nhập: {$context_kw}\n";
            }
            if ($context_seo_title !== '') {
                $context_block .= "- Tiêu đề SEO hiện tại: {$context_seo_title}\n";
            }
            if ($context_metadesc !== '') {
                $context_block .= "- Mô tả Meta hiện tại: {$context_metadesc}\n";
            }
            $context_block .= "\nNỘI DUNG TRANG CHỦ (Flex Modules & Doanh nghiệp):\n" . ($content !== '' ? $content : '(Chưa có nội dung chi tiết trên trang chủ)');

            if ($field === 'focuskw') {
                $prompt = "Bạn là chuyên gia SEO tại Việt Nam. Dựa trên ngữ cảnh website dưới đây, hãy gợi ý 1 cụm từ khóa chính (focus keyword) tiếng Việt ngắn gọn (2-5 từ), đúng ý định tìm kiếm của khách hàng tiềm năng.\nTrả về DUY NHẤT JSON hợp lệ: {\"focuskw\": \"từ khóa chính\"}.\n\n" . $context_block;
            } elseif ($field === 'seo_title') {
                $prompt = "Bạn là chuyên gia SEO tại Việt Nam. Dựa trên ngữ cảnh website dưới đây, hãy viết 1 Tiêu đề SEO trang chủ tiếng Việt hấp dẫn, tỷ lệ click (CTR) cao, có chứa từ khóa chính (nếu đã có) và tên thương hiệu.\nYÊU CẦU BẮT BUỘC: Tổng độ dài từ 45 đến 58 ký tự (TUYỆT ĐỐI không vượt quá 60 ký tự).\nTrả về DUY NHẤT JSON hợp lệ: {\"seo_title\": \"Tiêu đề SEO\"}.\n\n" . $context_block;
            } elseif ($field === 'metadesc') {
                $prompt = "Bạn là chuyên gia SEO tại Việt Nam. Dựa trên ngữ cảnh website dưới đây, hãy viết 1 Mô tả Meta (Meta Description) tiếng Việt thuyết phục, chứa từ khóa chính và lời kêu gọi hành động (CTA) tự nhiên.\nYÊU CẦU BẮT BUỘC: Tổng độ dài từ 130 đến 155 ký tự (TUYỆT ĐỐI không vượt quá 160 ký tự).\nTrả về DUY NHẤT JSON hợp lệ: {\"metadesc\": \"Mô tả Meta\"}.\n\n" . $context_block;
            } elseif ($field === 'site_title') {
                $prompt = "Bạn là chuyên gia thương hiệu. Dựa trên ngữ cảnh website dưới đây, hãy gợi ý Tên website / Thương hiệu ngắn gọn, chuyên nghiệp bằng tiếng Việt.\nTrả về DUY NHẤT JSON hợp lệ: {\"site_title\": \"Tên thương hiệu\"}.\n\n" . $context_block;
            } elseif ($field === 'tagline') {
                $prompt = "Bạn là chuyên gia Copywriting. Dựa trên ngữ cảnh website dưới đây, hãy gợi ý 1 Khẩu hiệu (Tagline) tiếng Việt ấn tượng, nêu bật lĩnh vực/giá trị cốt lõi, độ dài dưới 55 ký tự.\nTrả về DUY NHẤT JSON hợp lệ: {\"tagline\": \"Khẩu hiệu\"}.\n\n" . $context_block;
            } else {
                $prompt = "Bạn là chuyên gia SEO & Thương hiệu tại Việt Nam. Dựa trên ngữ cảnh website dưới đây, hãy gợi ý đồng bộ toàn bộ 5 trường tiếng Việt chuẩn SEO:\n"
                    . "- site_title: Tên website / Thương hiệu ngắn gọn, chuyên nghiệp\n"
                    . "- tagline: Khẩu hiệu (Tagline) ấn tượng dưới 55 ký tự\n"
                    . "- focuskw: 1 cụm từ khóa chính (2-5 từ) sát với sản phẩm/dịch vụ cốt lõi\n"
                    . "- seo_title: Tiêu đề SEO hấp dẫn chứa từ khóa chính, BẮT BUỘC dài từ 45 đến 58 ký tự (<= 60 ký tự)\n"
                    . "- metadesc: Mô tả Meta có từ khóa chính + CTA tự nhiên, BẮT BUỘC dài từ 130 đến 155 ký tự (<= 160 ký tự)\n"
                    . "Trả về DUY NHẤT JSON hợp lệ với đủ 5 key: site_title, tagline, focuskw, seo_title, metadesc.\n\n" . $context_block;
            }

            $result = lx_gemini_generate_text($api_keys, [
                'contents' => [[
                    'parts' => [['text' => $prompt]],
                ]],
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                    'temperature'      => 0.7,
                ],
            ], [
                'timeout'                  => 35,
                'max_attempts'             => 6,
                'use_global_context'       => true,
                'require_global_knowledge' => false,
            ]);

            if (empty($result['success'])) {
                while (ob_get_level() > 0) {
                    ob_end_clean();
                }
                wp_send_json_error(!empty($result['error']) ? $result['error'] : 'AI không trả về kết quả.');
            }

            $text = trim((string) $result['text']);
            $text = preg_replace('/^```(?:json)?\s*/i', '', $text);
            $text = preg_replace('/\s*```$/i', '', $text);
            $text = trim($text);

            $json = json_decode($text, true);
            if (!is_array($json) && preg_match('/\{[\s\S]*\}/', $text, $matches)) {
                $json = json_decode($matches[0], true);
            }

            if (!is_array($json)) {
                while (ob_get_level() > 0) {
                    ob_end_clean();
                }
                wp_send_json_error('AI trả về JSON không hợp lệ: ' . $text);
            }

            $clean = [];
            foreach (['site_title', 'tagline', 'focuskw', 'seo_title'] as $k) {
                if (isset($json[$k]) && is_string($json[$k])) {
                    $clean[$k] = sanitize_text_field($json[$k]);
                }
            }
            if (isset($json['metadesc']) && is_string($json['metadesc'])) {
                $clean['metadesc'] = sanitize_textarea_field($json['metadesc']);
            }

            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            wp_send_json_success($clean);
        } catch (\Throwable $e) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            wp_send_json_error('Lỗi xử lý AI: ' . $e->getMessage());
        }
    }

    public function ajax_install_litespeed() {
        check_ajax_referer('lx_seo_check_nonce', 'nonce');
        if (!$this->can_manage()) {
            wp_send_json_error('Bạn không có quyền quản lý plugin.');
        }

        require_once ABSPATH . 'wp-admin/includes/plugin.php';

        $plugin_file = 'litespeed-cache/litespeed-cache.php';

        // Nếu đã có file thì kích hoạt ngay
        if (file_exists(WP_PLUGIN_DIR . '/' . $plugin_file)) {
            $result = activate_plugin($plugin_file);
            if (is_wp_error($result)) {
                wp_send_json_error('Kích hoạt thất bại: ' . $result->get_error_message());
            }
            wp_send_json_success([
                'message' => 'Đã kích hoạt LiteSpeed Cache thành công!',
                'data'    => $this->get_data(),
            ]);
        }

        if (!function_exists('WP_Filesystem')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        WP_Filesystem();

        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

        $api = plugins_api('plugin_information', [
            'slug'   => 'litespeed-cache',
            'fields' => ['sections' => false],
        ]);

        if (is_wp_error($api)) {
            wp_send_json_error('Không tìm thấy plugin LiteSpeed Cache trên WordPress.org: ' . $api->get_error_message());
        }

        $skin      = new Automatic_Upgrader_Skin();
        $upgrader  = new Plugin_Upgrader($skin);
        $installed = $upgrader->install($api->download_link);

        if (is_wp_error($installed)) {
            wp_send_json_error('Lỗi khi tải hoặc giải nén: ' . $installed->get_error_message());
        } elseif ($installed === false) {
            wp_send_json_error('Cài đặt LiteSpeed Cache thất bại.');
        }

        wp_cache_delete('plugins', 'plugins');

        $activate_result = activate_plugin($plugin_file);
        if (is_wp_error($activate_result)) {
            wp_send_json_error('Đã tải plugin thành công nhưng chưa kích hoạt được: ' . $activate_result->get_error_message());
        }

        wp_send_json_success([
            'message' => 'Đã cài đặt & kích hoạt LiteSpeed Cache thành công!',
            'data'    => $this->get_data(),
        ]);
    }

    public function ajax_preload_cache() {
        check_ajax_referer('lx_seo_check_nonce', 'nonce');
        if (!$this->can_manage()) {
            wp_send_json_error('Permission denied.');
        }

        @set_time_limit(120);

        // Danh sách toàn bộ các mục cần đặt cache
        $items_to_crawl = [];
        $front_id = (int) get_option('page_on_front');
        $items_to_crawl[] = [
            'url'   => home_url('/'),
            'title' => 'Trang chủ' . ($front_id ? ' (' . get_the_title($front_id) . ')' : ''),
            'type'  => 'Trang chủ',
        ];

        // 1. Toàn bộ Trang tĩnh (Pages)
        $pages = get_pages([
            'post_status' => 'publish',
            'sort_column' => 'post_title',
            'sort_order'  => 'ASC',
            'number'      => 50,
        ]);
        if (!empty($pages)) {
            foreach ($pages as $p) {
                if ((int) $p->ID === $front_id) {
                    continue;
                }
                $permalink = get_permalink($p->ID);
                if ($permalink) {
                    $items_to_crawl[] = [
                        'url'   => $permalink,
                        'title' => get_the_title($p->ID),
                        'type'  => 'Trang tĩnh',
                    ];
                }
            }
        }

        // 2. Toàn bộ Bài viết (Posts)
        $posts = get_posts([
            'post_type'   => 'post',
            'post_status' => 'publish',
            'numberposts' => 20,
        ]);
        if (!empty($posts)) {
            foreach ($posts as $p) {
                $permalink = get_permalink($p->ID);
                if ($permalink) {
                    $items_to_crawl[] = [
                        'url'   => $permalink,
                        'title' => get_the_title($p->ID),
                        'type'  => 'Bài viết',
                    ];
                }
            }
        }

        // 3. Sản phẩm WooCommerce (nếu có)
        if (post_type_exists('product')) {
            $products = get_posts([
                'post_type'   => 'product',
                'post_status' => 'publish',
                'numberposts' => 20,
            ]);
            if (!empty($products)) {
                foreach ($products as $pr) {
                    $permalink = get_permalink($pr->ID);
                    if ($permalink) {
                        $items_to_crawl[] = [
                            'url'   => $permalink,
                            'title' => get_the_title($pr->ID),
                            'type'  => 'Sản phẩm',
                        ];
                    }
                }
            }
        }

        $total_urls     = count($items_to_crawl);
        $success_count  = 0;
        $cached_records = [];
        $now_ts         = time();
        $now_text       = current_time('d/m/Y H:i:s');

        // Kích hoạt crawler LiteSpeed nếu có
        do_action('litespeed_crawl_all');

        // Gửi requests trực tiếp tới từng trang để LiteSpeed web server sinh sẵn cache
        foreach ($items_to_crawl as $idx => $it) {
            $url = $it['url'];
            $is_blocking = ($idx < 30);
            $res = wp_remote_get($url, [
                'timeout'     => 3,
                'blocking'    => $is_blocking,
                'sslverify'   => false,
                'headers'     => [
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) LX-Cache-Preload/1.0',
                ],
            ]);

            $is_ok = (!is_wp_error($res) || !$is_blocking);
            if ($is_ok) {
                $success_count++;
            }

            $cached_records[] = [
                'url'       => $url,
                'title'     => $it['title'],
                'type'      => $it['type'],
                'status'    => $is_ok ? 'cached' : 'error',
                'time'      => $now_ts,
                'time_text' => $now_text,
            ];
        }

        update_option('lx_lscwp_cached_pages', $cached_records);
        update_option('lx_lscwp_last_cached_time', $now_text);

        wp_send_json_success([
            'total'            => $total_urls,
            'success'          => $success_count,
            'cached_pages'     => $cached_records,
            'last_cached_time' => $now_text,
            'message'          => 'Đã đặt cache thành công cho ' . $success_count . '/' . $total_urls . ' trang trên website! Khách truy cập trang nào cũng tải tức thì.',
        ]);
    }

    public function ajax_purge_cache() {
        check_ajax_referer('lx_seo_check_nonce', 'nonce');
        if (!$this->can_manage()) {
            wp_send_json_error('Permission denied.');
        }

        if (class_exists('\\LiteSpeed\\Purge')) {
            \LiteSpeed\Purge::purge_all();
        }
        do_action('litespeed_purge_all');

        global $wpdb;
        $table_url  = $wpdb->prefix . 'litespeed_url';
        $table_file = $wpdb->prefix . 'litespeed_url_file';
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_url)) === $table_url) {
            $wpdb->query("TRUNCATE TABLE {$table_url}");
        }
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_file)) === $table_file) {
            $wpdb->query("TRUNCATE TABLE {$table_file}");
        }

        delete_option('lx_lscwp_cached_pages');
        delete_option('lx_lscwp_last_cached_time');

        wp_send_json_success([
            'cached_pages'     => [],
            'last_cached_time' => '',
            'message'          => 'Đã xóa sạch toàn bộ cache của website thành công!',
        ]);
    }

    public function ajax_refresh_cache_table() {
        check_ajax_referer('lx_seo_check_nonce', 'nonce');
        if (!$this->can_manage()) {
            wp_send_json_error('Permission denied.');
        }

        $cached_pages = $this->get_cached_pages();
        $last_cached  = $this->get_last_cached_time($cached_pages);
        $total        = count($cached_pages);

        wp_send_json_success([
            'cached_pages'     => $cached_pages,
            'last_cached_time' => $last_cached,
            'total'            => $total,
            'message'          => $total > 0
                ? 'Đã quét xong: Tìm thấy ' . $total . ' trang đang được lưu trong bộ nhớ đệm cache!'
                : 'Chưa có trang nào được cache. Bạn có thể bấm "Đặt cache toàn bộ trang" để nạp ngay.',
        ]);
    }

    public function render_dashboard_popup() {
        if (!$this->can_manage()) {
            return;
        }
        wp_enqueue_media();
        $nonce = wp_create_nonce('lx_seo_check_nonce');
        ?>
        <style>
            /* ── LX SEO Quick Check — Japanese Minimalist Design System (--lx-jp-*) ── */
            #lx-seo-check-btn,
            #lx-seo-check-modal {
                --lx-seo-bg:            var(--lx-jp-bg, #edf1f6);
                --lx-seo-surface:       var(--lx-jp-surface, #ffffff);
                --lx-seo-surface-sub:   var(--lx-jp-surface-sub, #f8fafc);
                --lx-seo-navy:          var(--lx-jp-navy, #0f2d59);
                --lx-seo-navy-hover:    var(--lx-jp-navy-hover, #19427c);
                --lx-seo-navy-soft:     var(--lx-jp-navy-soft, #e8f1fb);
                --lx-seo-gold:          var(--lx-jp-gold, #ffcf33);
                --lx-seo-blue:          var(--lx-jp-blue, #0066cc);
                --lx-seo-blue-bg:       var(--lx-jp-blue-bg, #eff6ff);
                --lx-seo-blue-border:   var(--lx-jp-blue-border, #9ec5ed);
                --lx-seo-green:         var(--lx-jp-green, #008a36);
                --lx-seo-green-hover:   #006f2b;
                --lx-seo-green-bg:      var(--lx-jp-green-bg, #e6f6ec);
                --lx-seo-green-border:  var(--lx-jp-green-border, #9bd7b2);
                --lx-seo-orange:        var(--lx-jp-orange, #b45309);
                --lx-seo-orange-bg:     var(--lx-jp-orange-bg, #fffbeb);
                --lx-seo-orange-border: var(--lx-jp-orange-border, #fcd34d);
                --lx-seo-red:           var(--lx-jp-red, #d9001b);
                --lx-seo-red-bg:        var(--lx-jp-red-bg, #fef2f2);
                --lx-seo-red-border:    var(--lx-jp-red-border, #fca5a5);
                --lx-seo-border:        var(--lx-jp-border, #cbd5e1);
                --lx-seo-border-strong: var(--lx-jp-border-strong, #94a3b8);
                --lx-seo-grid:          var(--lx-jp-grid, #e2e8f0);
                --lx-seo-text:          var(--lx-jp-text, #0f172a);
                --lx-seo-text-sub:      var(--lx-jp-text-sub, #334155);
                --lx-seo-text-muted:    var(--lx-jp-text-muted, #475569);
                --lx-seo-font:          "Inter", "Segoe UI", system-ui, -apple-system, Roboto, "Noto Sans", "Hiragino Sans", sans-serif;
            }

            #lx-seo-check-btn {
                margin-left: 12px;
                background: var(--lx-seo-navy);
                border: 1px solid var(--lx-seo-navy);
                color: #ffffff;
                font-family: var(--lx-seo-font);
                font-weight: 600;
                font-size: 12.5px;
                padding: 5px 13px;
                border-radius: 5px;
                display: inline-flex;
                align-items: center;
                gap: 6px;
                box-shadow: none;
                cursor: pointer;
                transition: background-color 0.14s ease, border-color 0.14s ease;
                vertical-align: middle;
            }
            #lx-seo-check-btn:hover {
                background: var(--lx-seo-navy-hover);
                border-color: var(--lx-seo-navy-hover);
                color: #ffffff;
            }
            #lx-seo-check-btn .dashicons {
                font-size: 16px;
                width: 16px;
                height: 16px;
                line-height: 16px;
                color: var(--lx-seo-gold);
            }

            #lx-seo-check-modal {
                display: none;
                position: fixed;
                z-index: 99990;
                inset: 0;
                background: rgba(15, 23, 42, 0.48);
                backdrop-filter: blur(2px);
                -webkit-backdrop-filter: blur(2px);
                font-family: var(--lx-seo-font);
                -webkit-font-smoothing: antialiased;
            }
            #lx-seo-check-modal *,
            #lx-seo-check-modal *::before,
            #lx-seo-check-modal *::after {
                box-sizing: border-box;
                font-style: normal;
            }
            .lx-seo-modal-panel {
                position: absolute;
                inset: 22px;
                max-width: 1220px;
                max-height: 860px;
                margin: auto;
                background: var(--lx-seo-surface);
                border: 2px solid var(--lx-seo-navy);
                border-radius: 6px;
                box-shadow: 0 20px 50px rgba(15, 23, 42, 0.22);
                display: flex;
                flex-direction: column;
                overflow: hidden;
                color: var(--lx-seo-text);
            }

            /* Header — Crisp White Command Strip with Navy Accent */
            .lx-seo-modal-head {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 16px;
                padding: 14px 20px;
                border-bottom: 1px solid var(--lx-seo-border);
                background: var(--lx-seo-surface);
            }
            .lx-seo-title-group {
                display: flex;
                align-items: center;
                gap: 12px;
                min-width: 0;
            }
            .lx-seo-head-icon {
                width: 38px;
                height: 38px;
                border-radius: 6px;
                background: var(--lx-seo-navy);
                color: var(--lx-seo-gold);
                display: flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
                border: 1px solid var(--lx-seo-navy);
            }
            .lx-seo-head-icon svg {
                width: 20px;
                height: 20px;
                fill: currentColor;
            }
            .lx-seo-title-group h2 {
                margin: 0 0 2px;
                font-size: 17px;
                line-height: 1.3;
                font-weight: 700;
                color: var(--lx-seo-navy);
            }
            .lx-seo-title-group p {
                margin: 0;
                color: var(--lx-seo-text-muted);
                font-size: 12.5px;
                line-height: 1.45;
            }
            .lx-seo-head-actions {
                display: flex;
                align-items: center;
                gap: 8px;
                flex-shrink: 0;
            }
            .lx-seo-view-site {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                height: 34px;
                padding: 0 12px;
                font-size: 12px;
                font-weight: 600;
                color: var(--lx-seo-navy);
                background: var(--lx-seo-surface);
                border: 1px solid var(--lx-seo-border);
                border-radius: 5px;
                text-decoration: none;
                transition: background-color 0.14s ease, border-color 0.14s ease;
            }
            .lx-seo-view-site:hover {
                background: var(--lx-seo-navy-soft);
                border-color: var(--lx-seo-navy);
                color: var(--lx-seo-navy);
            }
            #lx-seo-close {
                border: 1px solid var(--lx-seo-border);
                background: var(--lx-seo-surface);
                color: var(--lx-seo-text-muted);
                width: 34px;
                height: 34px;
                border-radius: 5px;
                cursor: pointer;
                font-size: 20px;
                line-height: 1;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                transition: background-color 0.14s ease, color 0.14s ease, border-color 0.14s ease;
            }
            #lx-seo-close:hover {
                background: var(--lx-seo-red-bg);
                border-color: var(--lx-seo-red-border);
                color: var(--lx-seo-red);
            }

            /* Body — Calm Washi Slate Backdrop */
            .lx-seo-modal-body {
                padding: 18px 20px;
                overflow: hidden;
                display: grid;
                grid-template-columns: 348px minmax(0, 1fr);
                gap: 18px;
                background: var(--lx-seo-bg);
                flex: 1;
                min-height: 0;
            }
            .lx-seo-col-left, .lx-seo-col-right {
                overflow-y: auto;
                padding-right: 4px;
            }
            .lx-seo-col-left::-webkit-scrollbar,
            .lx-seo-col-right::-webkit-scrollbar {
                width: 6px;
            }
            .lx-seo-col-left::-webkit-scrollbar-thumb,
            .lx-seo-col-right::-webkit-scrollbar-thumb {
                background: var(--lx-seo-border-strong);
                border-radius: 3px;
            }

            /* Score Card — Flat Framed Aiiro Navy */
            .lx-seo-score-box {
                background: var(--lx-seo-navy);
                border: 1px solid var(--lx-seo-navy);
                border-radius: 6px;
                padding: 18px;
                color: #ffffff;
                margin-bottom: 16px;
            }
            .lx-seo-score-top {
                display: flex;
                align-items: center;
                justify-content: space-between;
                margin-bottom: 12px;
                gap: 8px;
            }
            .lx-seo-score-tag {
                font-size: 12px;
                font-weight: 600;
                color: #dbeafe;
                display: flex;
                align-items: center;
                gap: 6px;
            }
            #lx-seo-refresh-btn {
                background: rgba(255, 255, 255, 0.12);
                border: 1px solid rgba(255, 255, 255, 0.24);
                color: #ffffff;
                font-size: 11.5px;
                font-weight: 600;
                padding: 4px 10px;
                border-radius: 4px;
                cursor: pointer;
                display: inline-flex;
                align-items: center;
                gap: 4px;
                transition: background-color 0.14s ease;
            }
            #lx-seo-refresh-btn:hover {
                background: rgba(255, 255, 255, 0.22);
                color: #ffffff;
            }
            .lx-seo-score-main {
                display: flex;
                align-items: baseline;
                gap: 6px;
                margin-bottom: 12px;
            }
            .lx-seo-score-number {
                font-size: 36px;
                font-weight: 700;
                line-height: 1;
                color: var(--lx-seo-gold);
                font-variant-numeric: tabular-nums;
            }
            .lx-seo-score-total {
                font-size: 15px;
                color: #bfdbfe;
                font-weight: 600;
                font-variant-numeric: tabular-nums;
            }
            .lx-seo-score-badge {
                margin-left: auto;
                font-size: 11px;
                font-weight: 600;
                padding: 3px 9px;
                border-radius: 4px;
                background: rgba(255, 255, 255, 0.14);
                border: 1px solid rgba(255, 255, 255, 0.24);
                color: #ffffff;
            }
            .lx-seo-bar-wrap {
                background: rgba(255, 255, 255, 0.16);
                height: 6px;
                border-radius: 3px;
                overflow: hidden;
                margin-bottom: 10px;
            }
            .lx-seo-bar-fill {
                height: 100%;
                width: 0%;
                background: var(--lx-seo-gold);
                border-radius: 3px;
                transition: width 0.45s ease;
            }
            .lx-seo-score-advice {
                margin: 0;
                font-size: 12px;
                line-height: 1.5;
                color: #e2e8f0;
            }

            /* Checklist */
            .lx-seo-section-sub {
                font-size: 12px;
                font-weight: 700;
                color: var(--lx-seo-text-sub);
                margin: 0 0 10px;
                padding-bottom: 6px;
                border-bottom: 1px solid var(--lx-seo-border);
                display: flex;
                align-items: center;
                justify-content: space-between;
            }
            .lx-seo-check-list {
                margin: 0;
                padding: 0;
                list-style: none;
                display: flex;
                flex-direction: column;
                gap: 8px;
            }
            .lx-seo-check-list li {
                padding: 12px 14px;
                border: 1px solid var(--lx-seo-border);
                border-radius: 6px;
                background: var(--lx-seo-surface);
                transition: border-color 0.14s ease;
            }
            .lx-seo-check-list li:hover {
                border-color: var(--lx-seo-border-strong);
            }
            .lx-seo-check-head {
                display: flex;
                align-items: center;
                gap: 9px;
                margin-bottom: 5px;
            }
            .lx-seo-check-icon {
                width: 20px;
                height: 20px;
                border-radius: 4px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                font-size: 11px;
                font-weight: 700;
                flex-shrink: 0;
                border: 1px solid transparent;
            }
            .lx-seo-check-icon.ok   { background: var(--lx-seo-green-bg); color: var(--lx-seo-green); border-color: var(--lx-seo-green-border); }
            .lx-seo-check-icon.warn { background: var(--lx-seo-orange-bg); color: var(--lx-seo-orange); border-color: var(--lx-seo-orange-border); }
            .lx-seo-check-icon.bad  { background: var(--lx-seo-red-bg); color: var(--lx-seo-red); border-color: var(--lx-seo-red-border); }
            .lx-seo-check-list strong {
                font-size: 12.5px;
                color: var(--lx-seo-text);
                flex: 1;
            }
            .lx-seo-pill {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                border-radius: 4px;
                padding: 2px 7px;
                font-size: 11px;
                font-weight: 600;
                line-height: 1.25;
                border: 1px solid transparent;
            }
            .lx-seo-pill.ok   { background: var(--lx-seo-green-bg); color: var(--lx-seo-green); border-color: var(--lx-seo-green-border); }
            .lx-seo-pill.warn { background: var(--lx-seo-orange-bg); color: var(--lx-seo-orange); border-color: var(--lx-seo-orange-border); }
            .lx-seo-pill.bad  { background: var(--lx-seo-red-bg); color: var(--lx-seo-red); border-color: var(--lx-seo-red-border); }
            .lx-seo-check-list p {
                margin: 0;
                color: var(--lx-seo-text-muted);
                font-size: 12px;
                line-height: 1.5;
                padding-left: 29px;
            }
            .lx-seo-check-list p a {
                color: var(--lx-seo-blue);
                text-decoration: underline;
                font-weight: 600;
                margin-left: 4px;
            }
            .lx-seo-check-list p a:hover {
                color: var(--lx-seo-navy);
                text-decoration: none;
            }
            .lx-seo-check-actions {
                margin-top: 9px;
                padding-left: 29px;
                display: flex;
                flex-wrap: wrap;
                gap: 6px;
                align-items: center;
            }
            .lx-seo-action-btn {
                display: inline-flex;
                align-items: center;
                gap: 5px;
                font-size: 11.5px;
                font-weight: 600;
                padding: 5px 10px;
                border-radius: 4px;
                cursor: pointer;
                text-decoration: none !important;
                line-height: 1.3;
                transition: background-color 0.14s ease, border-color 0.14s ease;
                border: 1px solid transparent;
            }
            .lx-seo-action-btn.primary {
                background: var(--lx-seo-navy);
                color: #ffffff !important;
                border-color: var(--lx-seo-navy);
            }
            .lx-seo-action-btn.primary:hover {
                background: var(--lx-seo-navy-hover);
                color: #ffffff !important;
            }
            .lx-seo-action-btn.secondary {
                background: var(--lx-seo-surface);
                color: var(--lx-seo-text-sub) !important;
                border-color: var(--lx-seo-border);
            }
            .lx-seo-action-btn.secondary:hover {
                background: var(--lx-seo-surface-sub);
                border-color: var(--lx-seo-border-strong);
                color: var(--lx-seo-text) !important;
            }
            .lx-seo-action-btn.danger {
                background: var(--lx-seo-red-bg);
                color: var(--lx-seo-red) !important;
                border-color: var(--lx-seo-red-border);
            }
            .lx-seo-action-btn.danger:hover {
                background: #fee2e2;
                color: #991b1b !important;
            }
            .lx-seo-action-btn:disabled,
            .lx-seo-action-btn.is-loading {
                opacity: 0.65 !important;
                cursor: wait !important;
                pointer-events: none;
            }
            .lx-seo-cache-table-scroll::-webkit-scrollbar { width: 5px; }
            .lx-seo-cache-table-scroll::-webkit-scrollbar-thumb { background: var(--lx-seo-border-strong); border-radius: 3px; }
            .lx-seo-cache-table tbody tr:hover { background: var(--lx-seo-surface-sub); }

            /* Google SERP Preview — Framed Japanese Card */
            .lx-seo-preview-card {
                background: var(--lx-seo-surface);
                border: 1px solid var(--lx-seo-border);
                border-radius: 6px;
                padding: 16px 18px;
                margin-bottom: 14px;
            }
            .lx-seo-preview-header {
                display: flex;
                align-items: center;
                justify-content: space-between;
                margin-bottom: 12px;
                padding-bottom: 9px;
                border-bottom: 1px solid var(--lx-seo-grid);
            }
            .lx-seo-preview-title {
                margin: 0;
                font-size: 13px;
                font-weight: 700;
                color: var(--lx-seo-navy);
                display: flex;
                align-items: center;
                gap: 6px;
            }
            .lx-seo-sim-badge {
                font-size: 11px;
                font-weight: 600;
                color: var(--lx-seo-navy);
                background: var(--lx-seo-navy-soft);
                border: 1px solid var(--lx-seo-blue-border);
                padding: 2px 8px;
                border-radius: 4px;
            }
            .lx-seo-google-box {
                background: var(--lx-seo-surface-sub);
                border: 1px solid var(--lx-seo-grid);
                border-radius: 5px;
                padding: 12px 14px;
            }
            .lx-seo-google-meta {
                display: flex;
                align-items: center;
                gap: 8px;
                margin-bottom: 4px;
            }
            .lx-seo-google-fav {
                width: 18px;
                height: 18px;
                border-radius: 4px;
                background: var(--lx-seo-grid);
                object-fit: cover;
                flex-shrink: 0;
            }
            .lx-seo-google-site {
                font-size: 12px;
                color: #202124;
                font-weight: 600;
            }
            .lx-seo-google-url {
                font-size: 11px;
                color: #5f6368;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }
            .lx-seo-google-title {
                font-size: 16.5px;
                line-height: 1.35;
                color: #1a0dab;
                font-weight: 600;
                margin-bottom: 4px;
                word-break: break-word;
                cursor: pointer;
            }
            .lx-seo-google-title:hover { text-decoration: underline; }
            .lx-seo-google-desc {
                font-size: 13px;
                line-height: 1.5;
                color: #4d5156;
                margin: 0;
                word-break: break-word;
            }

            /* Form Cards — Framed Grids (明確な区切り) */
            .lx-seo-card {
                background: var(--lx-seo-surface);
                border: 1px solid var(--lx-seo-border);
                border-radius: 6px;
                padding: 18px;
                margin-bottom: 14px;
            }
            .lx-seo-card-header {
                display: flex;
                align-items: center;
                justify-content: space-between;
                margin-bottom: 14px;
                padding-bottom: 9px;
                border-bottom: 1px solid var(--lx-seo-grid);
            }
            .lx-seo-card-title {
                margin: 0;
                font-size: 14px;
                font-weight: 700;
                color: var(--lx-seo-navy);
                display: flex;
                align-items: center;
                gap: 7px;
            }
            .lx-seo-form-grid {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 14px;
            }
            .lx-seo-field {
                display: flex;
                flex-direction: column;
                gap: 6px;
                min-width: 0;
            }
            .lx-seo-field.full { grid-column: 1 / -1; }
            .lx-seo-field-label-row {
                display: flex;
                align-items: center;
                justify-content: space-between;
                flex-wrap: wrap;
                gap: 6px;
            }
            .lx-seo-field-ai-btn {
                display: inline-flex;
                align-items: center;
                gap: 4px;
                background: var(--lx-seo-blue-bg);
                border: 1px solid var(--lx-seo-blue-border);
                color: var(--lx-seo-navy);
                font-size: 11px;
                font-weight: 600;
                padding: 1px 8px;
                height: 22px;
                line-height: 20px;
                border-radius: 4px;
                cursor: pointer;
                transition: background-color 0.14s ease, color 0.14s ease, border-color 0.14s ease;
                box-shadow: none;
                flex-shrink: 0;
            }
            .lx-seo-field-ai-btn:hover {
                background: var(--lx-seo-navy);
                color: #ffffff;
                border-color: var(--lx-seo-navy);
            }
            .lx-seo-field-ai-btn:hover .dashicons { color: #ffffff; }
            .lx-seo-field-ai-btn.is-loading,
            .lx-seo-field-ai-btn:disabled {
                background: var(--lx-seo-blue-bg) !important;
                border-color: var(--lx-seo-blue-border) !important;
                color: var(--lx-seo-navy) !important;
                opacity: 0.85 !important;
                cursor: wait !important;
                pointer-events: none;
                box-shadow: none !important;
            }
            .lx-seo-field-ai-btn .dashicons {
                font-size: 12px;
                width: 12px;
                height: 12px;
                line-height: 12px;
                color: inherit;
            }
            .lx-seo-spinner {
                display: inline-block;
                width: 11px;
                height: 11px;
                border: 2px solid rgba(15, 45, 89, 0.22);
                border-top-color: var(--lx-seo-navy);
                border-radius: 50%;
                animation: lxSeoSpin 0.75s linear infinite;
                box-sizing: border-box;
                vertical-align: middle;
                flex-shrink: 0;
            }
            .lx-seo-spinner.white {
                border-color: rgba(255, 255, 255, 0.3);
                border-top-color: #ffffff;
            }
            .lx-seo-field label {
                font-weight: 600;
                color: var(--lx-seo-text-sub);
                font-size: 12.5px;
            }
            .lx-seo-char-counter {
                font-size: 11px;
                font-weight: 600;
                color: var(--lx-seo-text-muted);
                font-variant-numeric: tabular-nums;
            }
            .lx-seo-char-counter.good { color: var(--lx-seo-green); }
            .lx-seo-char-counter.warning { color: var(--lx-seo-orange); }
            .lx-seo-help {
                color: var(--lx-seo-text-muted);
                font-size: 11.5px;
                line-height: 1.45;
                display: flex;
                align-items: center;
                flex-wrap: wrap;
                gap: 6px;
            }
            .lx-seo-trim-btn {
                font-size: 11px !important;
                padding: 1px 8px !important;
                height: 22px !important;
                line-height: 20px !important;
                border-radius: 4px !important;
                color: var(--lx-seo-red) !important;
                border-color: var(--lx-seo-red-border) !important;
                background: var(--lx-seo-red-bg) !important;
                font-weight: 600 !important;
                cursor: pointer !important;
                display: inline-flex !important;
                align-items: center !important;
                gap: 3px !important;
                box-shadow: none !important;
            }
            .lx-seo-trim-btn:hover {
                background: #fee2e2 !important;
                color: #991b1b !important;
            }
            .lx-seo-field input[type=text],
            .lx-seo-field select,
            .lx-seo-field textarea {
                width: 100%;
                max-width: 100% !important;
                border: 1px solid var(--lx-seo-border);
                border-radius: 5px;
                min-height: 36px;
                padding: 7px 11px;
                box-shadow: none;
                background-color: var(--lx-seo-surface);
                font-size: 13px;
                color: var(--lx-seo-text);
                font-family: inherit;
                transition: border-color 0.14s ease, box-shadow 0.14s ease;
            }
            .lx-seo-field select {
                appearance: none;
                -webkit-appearance: none;
                padding-right: 32px;
                background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 20 20' fill='none'%3E%3Cpath d='M6 8l4 4 4-4' stroke='%23475569' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E") !important;
                background-repeat: no-repeat !important;
                background-position: right 10px center !important;
                background-size: 16px 16px !important;
                cursor: pointer;
            }
            .lx-seo-field select:disabled {
                background-color: var(--lx-seo-surface-sub) !important;
                color: var(--lx-seo-text-muted) !important;
                border-color: var(--lx-seo-grid) !important;
                cursor: not-allowed;
            }
            .lx-seo-field select optgroup { font-weight: 600; color: var(--lx-seo-text-sub); }
            .lx-seo-field select option { font-weight: 400; color: var(--lx-seo-text); }
            .lx-seo-field textarea {
                min-height: 82px;
                resize: vertical;
                line-height: 1.55;
            }
            .lx-seo-field input[type=text]:focus,
            .lx-seo-field select:focus,
            .lx-seo-field textarea:focus {
                border-color: var(--lx-seo-navy);
                box-shadow: 0 0 0 2px rgba(15, 45, 89, 0.14);
                outline: 0;
            }

            /* Media Row & Preview Box */
            .lx-seo-media-row {
                display: grid;
                grid-template-columns: 88px minmax(0, 1fr) auto;
                gap: 14px;
                align-items: center;
                background: var(--lx-seo-surface-sub);
                border: 1px solid var(--lx-seo-grid);
                border-radius: 5px;
                padding: 12px 14px;
            }
            .lx-seo-media-preview-box {
                width: 88px;
                height: 60px;
                border: 1px solid var(--lx-seo-border);
                border-radius: 5px;
                background: #f1f5f9;
                display: flex;
                align-items: center;
                justify-content: center;
                overflow: hidden;
                position: relative;
                flex-shrink: 0;
            }
            .lx-seo-media-preview-box.icon-style {
                width: 54px;
                height: 54px;
                border-radius: 6px;
            }
            .lx-seo-preview {
                width: 100%;
                height: 100%;
                object-fit: cover;
                display: block;
            }
            .lx-seo-preview-empty {
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                gap: 2px;
                color: var(--lx-seo-border-strong);
                font-size: 11px;
                line-height: 1.2;
                text-align: center;
                width: 100%;
                height: 100%;
                padding: 4px;
                background: var(--lx-seo-surface-sub);
            }
            .lx-seo-preview-empty .dashicons {
                font-size: 20px;
                width: 20px;
                height: 20px;
                color: var(--lx-seo-border-strong);
            }
            .lx-seo-preview-empty span:last-child {
                font-size: 10px;
                color: var(--lx-seo-text-muted);
                white-space: nowrap;
            }
            .lx-seo-media-meta {
                min-width: 0;
                color: var(--lx-seo-text-muted);
                font-size: 12px;
                line-height: 1.5;
            }
            .lx-seo-media-meta strong {
                display: block;
                color: var(--lx-seo-text);
                font-size: 12.5px;
                margin-bottom: 2px;
            }
            .lx-seo-media-meta a {
                color: var(--lx-seo-blue);
                text-decoration: none;
                font-weight: 600;
                display: inline-block;
                margin-top: 3px;
            }
            .lx-seo-media-meta a:hover { text-decoration: underline; }
            .lx-seo-media-actions {
                display: flex;
                align-items: center;
                gap: 6px;
            }
            .lx-seo-media-actions .button {
                border-radius: 5px;
                font-size: 12px;
                font-weight: 600;
                display: inline-flex;
                align-items: center;
                gap: 4px;
                height: 32px;
                line-height: 30px;
                padding: 0 12px;
            }
            .lx-seo-media-actions .button-primary {
                background: var(--lx-seo-navy);
                border-color: var(--lx-seo-navy);
                color: #ffffff;
            }
            .lx-seo-media-actions .button-primary:hover {
                background: var(--lx-seo-navy-hover);
                border-color: var(--lx-seo-navy-hover);
                color: #ffffff;
            }
            .lx-seo-media-actions .button-link-delete {
                color: var(--lx-seo-red);
                text-decoration: none;
                cursor: pointer;
                border: 1px solid var(--lx-seo-red-border);
                background: var(--lx-seo-red-bg);
                padding: 0 10px;
                border-radius: 5px;
                height: 32px;
                line-height: 30px;
                font-size: 12px;
                font-weight: 600;
                display: inline-flex;
                align-items: center;
                gap: 4px;
            }
            .lx-seo-media-actions .button-link-delete:hover {
                background: #fee2e2;
                color: #991b1b;
            }
            .lx-seo-hidden-id { display: none !important; }
            .media-modal-backdrop { z-index: 159900 !important; }
            .media-modal { z-index: 160000 !important; }

            /* Index Toggle Box */
            .lx-seo-toggle-card {
                padding: 14px 16px;
                border-radius: 6px;
                border: 1px solid var(--lx-seo-green-border);
                background: var(--lx-seo-green-bg);
                transition: background-color 0.2s ease, border-color 0.2s ease;
                display: flex;
                align-items: flex-start;
                gap: 12px;
                cursor: pointer;
            }
            .lx-seo-toggle-card.blocked {
                border-color: var(--lx-seo-red-border);
                background: var(--lx-seo-red-bg);
            }
            .lx-seo-switch {
                position: relative;
                display: inline-block;
                width: 42px;
                height: 22px;
                flex-shrink: 0;
                margin-top: 2px;
            }
            .lx-seo-switch input { opacity: 0; width: 0; height: 0; }
            .lx-seo-slider {
                position: absolute;
                cursor: pointer;
                inset: 0;
                background-color: var(--lx-seo-border-strong);
                transition: 0.2s ease;
                border-radius: 22px;
            }
            .lx-seo-slider:before {
                position: absolute;
                content: "";
                height: 16px;
                width: 16px;
                left: 3px;
                bottom: 3px;
                background-color: #ffffff;
                transition: 0.2s ease;
                border-radius: 50%;
            }
            .lx-seo-switch input:checked + .lx-seo-slider {
                background-color: var(--lx-seo-green);
            }
            .lx-seo-switch input:checked + .lx-seo-slider:before {
                transform: translateX(20px);
            }
            .lx-seo-toggle-content { flex: 1; }
            .lx-seo-toggle-title {
                display: block;
                font-size: 13.5px;
                font-weight: 700;
                color: var(--lx-seo-green);
                margin-bottom: 2px;
            }
            .lx-seo-toggle-card.blocked .lx-seo-toggle-title { color: var(--lx-seo-red); }
            .lx-seo-toggle-desc {
                display: block;
                font-size: 12px;
                line-height: 1.45;
                color: var(--lx-seo-text-muted);
            }

            /* Footer Actions — Calm & Clear */
            .lx-seo-actions {
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 12px 20px;
                border-top: 1px solid var(--lx-seo-border);
                background: var(--lx-seo-surface);
                gap: 14px;
            }
            .lx-seo-status-wrap {
                display: flex;
                align-items: center;
                gap: 8px;
                min-width: 0;
            }
            .lx-seo-status {
                font-weight: 600;
                font-size: 12.5px;
                color: var(--lx-seo-text-sub);
                display: inline-flex;
                align-items: center;
                gap: 6px;
            }
            .lx-seo-btns-group {
                display: flex;
                align-items: center;
                gap: 8px;
            }
            #lx-seo-ai {
                background: var(--lx-seo-navy);
                border: 1px solid var(--lx-seo-navy);
                color: #ffffff;
                font-weight: 600;
                font-size: 12.5px;
                height: 36px;
                padding: 0 15px;
                border-radius: 5px;
                cursor: pointer;
                display: inline-flex;
                align-items: center;
                gap: 6px;
                box-shadow: none;
                transition: background-color 0.14s ease, border-color 0.14s ease;
            }
            #lx-seo-ai:hover {
                background: var(--lx-seo-navy-hover);
                border-color: var(--lx-seo-navy-hover);
                color: #ffffff;
            }
            #lx-seo-save {
                background: var(--lx-seo-green);
                border: 1px solid var(--lx-seo-green);
                color: #ffffff;
                font-weight: 700;
                font-size: 12.5px;
                height: 36px;
                padding: 0 18px;
                border-radius: 5px;
                cursor: pointer;
                display: inline-flex;
                align-items: center;
                gap: 6px;
                box-shadow: none;
                transition: background-color 0.14s ease, border-color 0.14s ease;
            }
            #lx-seo-save:hover {
                background: var(--lx-seo-green-hover);
                border-color: var(--lx-seo-green-hover);
                color: #ffffff;
            }
            #lx-seo-save:disabled,
            #lx-seo-save.is-loading {
                opacity: 0.78 !important;
                cursor: wait !important;
                pointer-events: none;
            }

            @media (max-width: 1024px) {
                .lx-seo-modal-panel {
                    inset: 10px;
                    max-height: calc(100vh - 20px);
                }
                .lx-seo-modal-body {
                    grid-template-columns: 1fr;
                    overflow-y: auto;
                }
                .lx-seo-col-left, .lx-seo-col-right {
                    overflow-y: visible;
                    padding-right: 0;
                }
                .lx-seo-form-grid { grid-template-columns: 1fr; }
                .lx-seo-media-row { grid-template-columns: 60px minmax(0, 1fr); }
                .lx-seo-media-row .button { grid-column: 1 / -1; }
            }
            @keyframes lxSeoSpin {
                0% { transform: rotate(0deg); }
                100% { transform: rotate(360deg); }
            }
        </style>

        <div id="lx-seo-check-modal" aria-hidden="true">
            <div class="lx-seo-modal-panel" role="dialog" aria-modal="true">
                <!-- Header -->
                <div class="lx-seo-modal-head">
                    <div class="lx-seo-title-group">
                        <div class="lx-seo-head-icon">
                            <svg viewBox="0 0 24 24"><path d="M15.5 14h-.79l-.28-.27C15.41 12.59 16 11.11 16 9.5 16 5.91 13.09 3 9.5 3S3 5.91 3 9.5 5.91 16 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z"/></svg>
                        </div>
                        <div>
                            <h2>Kiểm tra & Tối ưu SEO Nhanh</h2>
                            <p>Rà soát sức khỏe On-Page, nhận diện thương hiệu và trạng thái Google Index cho website.</p>
                        </div>
                    </div>
                    <div class="lx-seo-head-actions">
                        <a id="lx-seo-head-viewsite" href="<?php echo esc_url(home_url('/')); ?>" target="_blank" class="lx-seo-view-site">
                            <span class="dashicons dashicons-external"></span> Xem trang chủ
                        </a>
                        <button type="button" id="lx-seo-close" aria-label="Đóng popup">×</button>
                    </div>
                </div>

                <!-- Body -->
                <div class="lx-seo-modal-body">
                    <!-- Left: Audit & Health -->
                    <div class="lx-seo-col-left">
                        <div class="lx-seo-score-box">
                            <div class="lx-seo-score-top">
                                <span class="lx-seo-score-tag">
                                    <span class="dashicons dashicons-dashboard" style="font-size:14px;width:14px;height:14px;line-height:14px;"></span>
                                    Sức khỏe SEO
                                </span>
                                <button type="button" id="lx-seo-refresh-btn">
                                    <span class="dashicons dashicons-update" style="font-size:12px;width:12px;height:12px;line-height:12px;"></span> Quét lại
                                </button>
                            </div>
                            <div class="lx-seo-score-main">
                                <span class="lx-seo-score-number" id="lx-seo-score-num">--</span>
                                <span class="lx-seo-score-total">/100</span>
                                <span class="lx-seo-score-badge" id="lx-seo-score-badge">Đang quét</span>
                            </div>
                            <div class="lx-seo-bar-wrap">
                                <div class="lx-seo-bar-fill" id="lx-seo-score-bar"></div>
                            </div>
                            <p class="lx-seo-score-advice" id="lx-seo-score-advice">Đang kiểm tra các tiêu chí SEO quan trọng...</p>
                        </div>

                        <div class="lx-seo-section-sub">
                            <span>Chi tiết đánh giá On-Page</span>
                            <span id="lx-seo-count-badge" style="font-size:11px;color:#0f766e;font-weight:700;"></span>
                        </div>
                        <ul class="lx-seo-check-list" id="lx-seo-check-list"></ul>
                    </div>

                    <!-- Right: Quick Settings -->
                    <div class="lx-seo-col-right">
                        <!-- Card 0: Core WordPress SEO Settings -->
                        <div class="lx-seo-card">
                            <div class="lx-seo-card-header">
                                <h3 class="lx-seo-card-title">
                                    <span class="dashicons dashicons-admin-settings" style="color:#0f766e;"></span>
                                    0. Cấu hình nền tảng SEO
                                </h3>
                            </div>
                            <div class="lx-seo-form-grid">
                                <div class="lx-seo-field">
                                    <label for="lx-seo-show-front">Kiểu trang chủ</label>
                                    <select id="lx-seo-show-front">
                                        <option value="page">Dùng một trang tĩnh làm trang chủ</option>
                                        <option value="posts">Hiển thị bài viết mới nhất</option>
                                    </select>
                                    <span class="lx-seo-help">Nên dùng trang chủ tĩnh để tối ưu SEO cho landing page hoặc website doanh nghiệp.</span>
                                </div>

                                <div class="lx-seo-field">
                                    <label for="lx-seo-page-front">Trang chủ đang dùng</label>
                                    <select id="lx-seo-page-front"></select>
                                    <span class="lx-seo-help">Chọn trang sẽ được đồng bộ vào Settings → Reading.</span>
                                </div>

                                <div class="lx-seo-field full">
                                    <label for="lx-seo-permalink">Cấu trúc đường dẫn tĩnh</label>
                                    <select id="lx-seo-permalink"></select>
                                    <span class="lx-seo-help">Khuyến nghị dùng “Tên bài viết” để URL ngắn gọn, dễ đọc và thân thiện SEO.</span>
                                </div>
                            </div>
                        </div>

                        <!-- Google SERP Snippet Preview -->
                        <div class="lx-seo-preview-card">
                            <div class="lx-seo-preview-header">
                                <h3 class="lx-seo-preview-title">
                                    <span class="dashicons dashicons-search" style="color:#0f766e;"></span>
                                    Xem trước trên Google (SERP Preview)
                                </h3>
                                <span class="lx-seo-sim-badge">Mô phỏng thực tế</span>
                            </div>
                            <div class="lx-seo-google-box">
                                <div class="lx-seo-google-meta">
                                    <img class="lx-seo-google-fav" id="lx-seo-google-fav" src="<?php echo esc_url(get_site_icon_url(32)); ?>" alt="Favicon">
                                    <span class="lx-seo-google-site" id="lx-seo-google-site"><?php echo esc_html(get_option('blogname')); ?></span>
                                    <span class="lx-seo-google-url" id="lx-seo-google-url"><?php echo esc_html(home_url('/')); ?></span>
                                </div>
                                <div class="lx-seo-google-title" id="lx-seo-google-title">Tiêu đề trang chủ hiển thị trên Google</div>
                                <p class="lx-seo-google-desc" id="lx-seo-google-desc">Đoạn mô tả ngắn gọn về thương hiệu hoặc sản phẩm dịch vụ của bạn sẽ xuất hiện tại đây khi người dùng tìm kiếm trên Google.</p>
                            </div>
                        </div>

                        <!-- Card 1: Homepage SEO -->
                        <div class="lx-seo-card">
                            <div class="lx-seo-card-header">
                                <h3 class="lx-seo-card-title">
                                    <span class="dashicons dashicons-admin-post" style="color:#0f766e;"></span>
                                    1. Tối ưu On-Page Trang chủ
                                </h3>
                            </div>
                            <div class="lx-seo-form-grid">
                                <div class="lx-seo-field">
                                    <div class="lx-seo-field-label-row">
                                        <label for="lx-seo-home-focuskw">Từ khóa chính trang chủ</label>
                                        <button type="button" class="lx-seo-field-ai-btn" data-ai-field="focuskw" title="AI Gemini gợi ý từ khóa chính">
                                            <span class="dashicons dashicons-superhero"></span> AI gợi ý
                                        </button>
                                    </div>
                                    <input id="lx-seo-home-focuskw" type="text" placeholder="Ví dụ: thiết kế nội thất, máy lọc nước...">
                                    <span class="lx-seo-help">Từ khóa trọng tâm muốn người dùng tìm thấy trang chủ.</span>
                                </div>

                                <div class="lx-seo-field">
                                    <div class="lx-seo-field-label-row">
                                        <label for="lx-seo-home-title">Tiêu đề SEO trang chủ</label>
                                        <div style="display:flex;align-items:center;gap:6px;">
                                            <span class="lx-seo-char-counter" id="lx-seo-title-count">0 / 60 ký tự</span>
                                            <button type="button" class="lx-seo-field-ai-btn" data-ai-field="seo_title" title="AI Gemini gợi ý tiêu đề SEO chuẩn 40-60 ký tự">
                                                <span class="dashicons dashicons-superhero"></span> AI gợi ý
                                            </button>
                                        </div>
                                    </div>
                                    <input id="lx-seo-home-title" type="text" placeholder="Tiêu đề hấp dẫn, chứa từ khóa chính">
                                    <div class="lx-seo-help" id="lx-seo-title-help">Khuyến nghị từ 40 - 60 ký tự để không bị Google cắt cụt.</div>
                                </div>

                                <div class="lx-seo-field full">
                                    <div class="lx-seo-field-label-row">
                                        <label for="lx-seo-home-desc">Mô tả Meta trang chủ</label>
                                        <div style="display:flex;align-items:center;gap:6px;">
                                            <span class="lx-seo-char-counter" id="lx-seo-desc-count">0 / 160 ký tự</span>
                                            <button type="button" class="lx-seo-field-ai-btn" data-ai-field="metadesc" title="AI Gemini gợi ý mô tả Meta chuẩn 120-160 ký tự">
                                                <span class="dashicons dashicons-superhero"></span> AI gợi ý
                                            </button>
                                        </div>
                                    </div>
                                    <textarea id="lx-seo-home-desc" rows="3" placeholder="Tóm tắt ngắn gọn thế mạnh, ưu đãi hoặc dịch vụ nổi bật của website..."></textarea>
                                    <div class="lx-seo-help" id="lx-seo-desc-help">Khuyến nghị từ 120 - 160 ký tự, có lời kêu gọi hành động thu hút click.</div>
                                </div>

                                <div class="lx-seo-field full">
                                    <label>Ảnh đại diện chia sẻ (Facebook & Zalo)</label>
                                    <div class="lx-seo-media-row">
                                        <div class="lx-seo-media-preview-box" id="lx-seo-thumb-box">
                                            <img class="lx-seo-preview" id="lx-seo-thumb-preview" src="" alt="Xem trước ảnh đại diện" style="display:none;">
                                            <div class="lx-seo-preview-empty" id="lx-seo-thumb-empty">
                                                <span class="dashicons dashicons-format-image"></span>
                                                <span>Chưa có ảnh</span>
                                            </div>
                                        </div>
                                        <div class="lx-seo-media-meta">
                                            <strong id="lx-seo-thumb-label">Chưa có ảnh chia sẻ</strong>
                                            <span>Kích thước khuyến nghị: 1200 x 630 px.</span>
                                            <input class="lx-seo-hidden-id" id="lx-seo-thumb-id" type="number" min="0">
                                            <span id="lx-seo-home-sync-note">Ảnh này sẽ được đồng bộ trực tiếp làm Featured Image của trang chủ.</span>
                                        </div>
                                        <div class="lx-seo-media-actions">
                                            <button type="button" class="button button-primary" data-media-target="thumb">
                                                <span class="dashicons dashicons-upload" style="font-size:15px;width:15px;height:15px;line-height:15px;"></span>
                                                <span class="lx-seo-media-btn-text">Chọn ảnh</span>
                                            </button>
                                            <button type="button" class="button-link-delete" data-media-remove="thumb" id="lx-seo-thumb-remove" style="display:none;">
                                                <span class="dashicons dashicons-trash" style="font-size:15px;width:15px;height:15px;line-height:15px;"></span>
                                                Xóa
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Card 2: Brand Identity -->
                        <div class="lx-seo-card">
                            <div class="lx-seo-card-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
                                <h3 class="lx-seo-card-title">
                                    <span class="dashicons dashicons-admin-site-alt3" style="color:#0f766e;"></span>
                                    2. Nhận diện Thương hiệu & Vùng miền
                                </h3>
                                <button type="button" class="button button-small" id="lx-seo-apply-vn-btn" style="border-radius:6px;font-size:11px;font-weight:600;color:#0f766e;border-color:#99f6e4;background:#f0fdfa;">
                                    <span class="dashicons dashicons-admin-site" style="font-size:13px;width:13px;height:13px;line-height:13px;margin-right:2px;vertical-align:text-bottom;"></span>
                                    Gợi ý chuẩn VN (Tiếng Việt & +7)
                                </button>
                            </div>
                            <div class="lx-seo-form-grid">
                                <div class="lx-seo-field">
                                    <div class="lx-seo-field-label-row">
                                        <label for="lx-seo-site-title">Tên website / Thương hiệu</label>
                                        <button type="button" class="lx-seo-field-ai-btn" data-ai-field="site_title" title="AI Gemini gợi ý tên thương hiệu">
                                            <span class="dashicons dashicons-superhero"></span> AI gợi ý
                                        </button>
                                    </div>
                                    <input id="lx-seo-site-title" type="text" placeholder="Tên thương hiệu doanh nghiệp">
                                </div>

                                <div class="lx-seo-field">
                                    <div class="lx-seo-field-label-row">
                                        <label for="lx-seo-tagline">Khẩu hiệu (Tagline)</label>
                                        <button type="button" class="lx-seo-field-ai-btn" data-ai-field="tagline" title="AI Gemini gợi ý khẩu hiệu">
                                            <span class="dashicons dashicons-superhero"></span> AI gợi ý
                                        </button>
                                    </div>
                                    <input id="lx-seo-tagline" type="text" placeholder="Slogan hoặc lĩnh vực hoạt động">
                                </div>

                                <div class="lx-seo-field">
                                    <label for="lx-seo-language">Ngôn ngữ website</label>
                                    <?php echo $this->get_language_dropdown_html(); ?>
                                    <span class="lx-seo-help">Đồng bộ với Cài đặt Tổng quan (General Settings) của WordPress.</span>
                                </div>

                                <div class="lx-seo-field">
                                    <label for="lx-seo-timezone">Múi giờ</label>
                                    <select id="lx-seo-timezone" name="timezone_string">
                                        <?php echo $this->get_timezone_options_html(); ?>
                                    </select>
                                    <span class="lx-seo-help">Thị trường Việt Nam nên dùng Asia/Ho_Chi_Minh hoặc UTC+7.</span>
                                </div>

                                <div class="lx-seo-field full">
                                    <label>Biểu tượng Favicon (Site Icon)</label>
                                    <div class="lx-seo-media-row">
                                        <div class="lx-seo-media-preview-box icon-style" id="lx-seo-icon-box">
                                            <img class="lx-seo-preview icon-style" id="lx-seo-icon-preview" src="" alt="Xem trước Favicon" style="display:none;">
                                            <div class="lx-seo-preview-empty icon-style" id="lx-seo-icon-empty">
                                                <span class="dashicons dashicons-admin-site-alt3"></span>
                                                <span>Chưa có icon</span>
                                            </div>
                                        </div>
                                        <div class="lx-seo-media-meta">
                                            <strong id="lx-seo-icon-label">Chưa chọn ảnh</strong>
                                            <span>Hiển thị trên tab trình duyệt. Khuyến nghị ảnh vuông 512 x 512 px.</span>
                                            <input class="lx-seo-hidden-id" id="lx-seo-icon-id" type="number" min="0">
                                        </div>
                                        <div class="lx-seo-media-actions">
                                            <button type="button" class="button button-primary" data-media-target="icon">
                                                <span class="dashicons dashicons-upload" style="font-size:15px;width:15px;height:15px;line-height:15px;"></span>
                                                <span class="lx-seo-media-btn-text">Chọn Favicon</span>
                                            </button>
                                            <button type="button" class="button-link-delete" data-media-remove="icon" id="lx-seo-icon-remove" style="display:none;">
                                                <span class="dashicons dashicons-trash" style="font-size:15px;width:15px;height:15px;line-height:15px;"></span>
                                                Xóa
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Card 3: LiteSpeed Cache -->
                        <div class="lx-seo-card" id="lx-seo-card-litespeed">
                            <div class="lx-seo-card-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
                                <h3 class="lx-seo-card-title">
                                    <span class="dashicons dashicons-performance" style="color:#0f766e;"></span>
                                    3. Tối ưu Tốc độ &amp; Bộ nhớ đệm (LiteSpeed Cache)
                                </h3>
                                <span class="lx-seo-sim-badge" id="lx-seo-lscwp-status-badge" style="background:#dcfce7;color:#15803d;font-weight:700;">
                                    <?php echo (defined('LSCWP_V') || class_exists('\\LiteSpeed\\Core')) ? 'Đang hoạt động' : 'Chưa kích hoạt'; ?>
                                </span>
                            </div>
                            <div class="lx-seo-lscwp-body">
                                <p style="margin:0 0 14px;color:#64748b;font-size:12.5px;line-height:1.5;">
                                    LiteSpeed Cache tự động nén HTML và tạo bản sao tĩnh cho các trang trên website, giúp giảm thời gian phản hồi máy chủ (TTFB) và tối ưu điểm Core Web Vitals của Google.
                                </p>
                                <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
                                    <button type="button" class="button button-primary" id="lx-seo-r-preload-btn" style="background:#0f766e;border-color:#0d9488;color:#ffffff;font-weight:600;display:inline-flex;align-items:center;gap:6px;height:34px;line-height:32px;border-radius:6px;cursor:pointer;">
                                        <span class="dashicons dashicons-performance" style="font-size:15px;width:15px;height:15px;line-height:15px;"></span>
                                        <span>Đặt cache toàn bộ trang</span>
                                    </button>
                                    <button type="button" class="button" id="lx-seo-r-refresh-btn" style="background:#f0fdfa;border-color:#99f6e4;color:#0f766e;font-weight:600;display:inline-flex;align-items:center;gap:6px;height:34px;line-height:32px;border-radius:6px;cursor:pointer;">
                                        <span class="dashicons dashicons-search" style="font-size:15px;width:15px;height:15px;line-height:15px;"></span>
                                        <span>Quét kiểm tra trang đã cache</span>
                                    </button>
                                    <button type="button" class="button" id="lx-seo-r-purge-btn" style="background:#ffffff;border-color:#fecaca;color:#b91c1c;font-weight:600;display:inline-flex;align-items:center;gap:6px;height:34px;line-height:32px;border-radius:6px;cursor:pointer;">
                                        <span class="dashicons dashicons-trash" style="font-size:15px;width:15px;height:15px;line-height:15px;"></span>
                                        <span>Xóa cache toàn trang</span>
                                    </button>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=litespeed')); ?>" target="_blank" class="button" style="color:#475569;border-color:#cbd5e1;font-weight:600;display:inline-flex;align-items:center;gap:6px;height:34px;line-height:32px;border-radius:6px;text-decoration:none;">
                                        <span class="dashicons dashicons-admin-settings" style="font-size:15px;width:15px;height:15px;line-height:15px;"></span>
                                        <span>Cài đặt LiteSpeed</span>
                                    </a>
                                </div>
                                <div style="margin-top:12px;padding:10px 12px;background:#f0fdfa;border:1px dashed #99f6e4;border-radius:8px;font-size:11.5px;color:#0f766e;line-height:1.5;">
                                    <strong>Cơ chế tối ưu:</strong><br>
                                    • <strong>Mặc định:</strong> Khi khách vào trang nào thì LiteSpeed sẽ tự động lưu cache trang đó và hiển thị tại danh sách bên dưới.<br>
                                    • <strong>Chủ động (1 click):</strong> Bấm <em>"Đặt cache toàn bộ trang"</em> để tự động nạp trước cho toàn bộ website, khách vào trang nào cũng tải tức thì.<br>
                                    • <strong>Kiểm tra:</strong> Bấm <em>"Quét kiểm tra trang đã cache"</em> để hệ thống rà soát và cập nhật danh sách các trang đang có cache thực tế.
                                </div>

                                <!-- Bảng danh sách toàn bộ trang đã cache (Kiểu Super Cache) -->
                                <div class="lx-seo-cache-viewer-wrap" style="margin-top: 14px; border: 1px solid #e2e8f0; border-radius: 10px; background: #ffffff; overflow: hidden;">
                                    <div style="background: #f8fafc; padding: 10px 14px; border-bottom: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
                                        <div style="display: flex; align-items: center; gap: 8px;">
                                            <span class="dashicons dashicons-media-spreadsheet" style="color: #0f766e; font-size: 16px; width: 16px; height: 16px; line-height: 16px;"></span>
                                            <strong style="font-size: 12.5px; color: #0f172a;">Danh sách trang đã tạo cache tĩnh</strong>
                                            <span id="lx-seo-cached-count-badge" style="background: #ccfbf1; color: #0f766e; font-size: 11px; font-weight: 700; padding: 1px 8px; border-radius: 999px;">0 trang</span>
                                        </div>
                                        <div style="font-size: 11px; color: #64748b; display: flex; align-items: center; gap: 10px;">
                                            <span>Lần nạp gần nhất: <span id="lx-seo-cached-last-time" style="font-weight: 600; color: #0f172a;">--</span></span>
                                            <button type="button" id="lx-seo-btn-refresh-cache-table" title="Quét kiểm tra lại các trang đã được cache" style="border: 1px solid #cbd5e1; background: #ffffff; color: #0f766e; font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 5px; cursor: pointer; display: inline-flex; align-items: center; gap: 4px;">
                                                <span class="dashicons dashicons-update" style="font-size:12px;width:12px;height:12px;line-height:12px;"></span> Quét kiểm tra
                                            </button>
                                        </div>
                                    </div>
                                    <div class="lx-seo-cache-table-scroll" style="max-height: 220px; overflow-y: auto;">
                                        <table class="lx-seo-cache-table" style="width: 100%; border-collapse: collapse; font-size: 12px; text-align: left;">
                                            <thead>
                                                <tr style="background: #f1f5f9; color: #475569; position: sticky; top: 0; z-index: 2;">
                                                    <th style="padding: 8px 12px; font-weight: 600; border-bottom: 1px solid #e2e8f0;">Trang / Đường dẫn</th>
                                                    <th style="padding: 8px 10px; font-weight: 600; border-bottom: 1px solid #e2e8f0; width: 85px;">Phân loại</th>
                                                    <th style="padding: 8px 10px; font-weight: 600; border-bottom: 1px solid #e2e8f0; width: 140px;">Thời gian cache</th>
                                                    <th style="padding: 8px 10px; font-weight: 600; border-bottom: 1px solid #e2e8f0; width: 85px; text-align: center;">Trạng thái</th>
                                                </tr>
                                            </thead>
                                            <tbody id="lx-seo-cache-table-body">
                                                <!-- Dynamic rows from JS -->
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Card 4: Index Status -->
                        <div class="lx-seo-card" style="padding:16px;">
                            <label class="lx-seo-toggle-card" id="lx-seo-toggle-card" for="lx-seo-blog-public">
                                <span class="lx-seo-switch">
                                    <input id="lx-seo-blog-public" type="checkbox">
                                    <span class="lx-seo-slider"></span>
                                </span>
                                <span class="lx-seo-toggle-content">
                                    <span class="lx-seo-toggle-title" id="lx-seo-toggle-title">Cho phép công cụ tìm kiếm index website</span>
                                    <span class="lx-seo-toggle-desc" id="lx-seo-toggle-desc">Đang bật: Google được phép thu thập dữ liệu và đưa website lên kết quả tìm kiếm.</span>
                                </span>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Footer -->
                <div class="lx-seo-actions">
                    <div class="lx-seo-status-wrap">
                        <span class="lx-seo-status" id="lx-seo-status"></span>
                    </div>
                    <div class="lx-seo-btns-group">
                        <button type="button" id="lx-seo-ai">
                            <span class="dashicons dashicons-superhero-alt" style="font-size:16px;width:16px;height:16px;line-height:16px;"></span>
                            AI Gợi ý nội dung (Gemini)
                        </button>
                        <button type="button" id="lx-seo-save">
                            <span class="dashicons dashicons-saved" style="font-size:16px;width:16px;height:16px;line-height:16px;"></span>
                            Lưu cấu hình SEO
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <script>
        jQuery(function($){
            var nonce = <?php echo wp_json_encode($nonce); ?>;
            var $modal = $('#lx-seo-check-modal');
            var homeUrl = <?php echo wp_json_encode(home_url('/')); ?>;

            if (!$('#lx-seo-check-btn').length) {
                $('.wrap h1').first().append(' <button type="button" id="lx-seo-check-btn"><span class="dashicons dashicons-search"></span> Kiểm tra SEO nhanh</button>');
            }

            function status(text, color, icon){
                var $st = $('#lx-seo-status');
                if (!text) {
                    $st.html('').removeAttr('style');
                    return;
                }
                var iconHtml = '';
                if (icon === 'spinner') {
                    iconHtml = '<span class="lx-seo-spinner" style="margin-right:6px;width:13px;height:13px;border-width:2px;vertical-align:-1px;"></span> ';
                } else if (icon === 'ok') {
                    iconHtml = '<span class="dashicons dashicons-yes-alt" style="color:#16a34a;"></span> ';
                } else if (icon === 'error') {
                    iconHtml = '<span class="dashicons dashicons-warning" style="color:#dc2626;"></span> ';
                }
                $st.html(iconHtml + text).css('color', color || '#0f172a');
            }

            var currentChecks = [];

            // Realtime character counter & dynamic feedback
            function updateTitleCounter(skipAudit){
                var val = $('#lx-seo-home-title').val() || '';
                var len = val.length;
                var $c = $('#lx-seo-title-count');
                var $h = $('#lx-seo-title-help');
                $c.text(len + ' / 60 ký tự');
                $c.removeClass('good warning danger');

                if (len > 60) {
                    $c.addClass('danger');
                    var over = len - 60;
                    $h.html('<span style="color:#dc2626;font-weight:600;">⚠️ Đang vượt quá ' + over + ' ký tự (' + len + '/60). Google có thể cắt bớt phần đuôi tiêu đề.</span>');
                } else if (len >= 40 && len <= 60) {
                    $c.addClass('good');
                    $h.html('<span style="color:#16a34a;font-weight:600;">✓ Độ dài lý tưởng (' + len + '/60 ký tự) - Hiển thị trọn vẹn trên mọi thiết bị.</span>');
                } else if (len > 0 && len < 40) {
                    $c.addClass('warning');
                    $h.html('<span style="color:#d97706;font-weight:500;">⚡ Tiêu đề hơi ngắn (' + len + '/60 ký tự). Nên bổ sung thêm từ khóa chính hoặc thương hiệu.</span>');
                } else {
                    $h.text('Khuyến nghị từ 40 - 60 ký tự để không bị Google cắt cụt.');
                }

                updateGooglePreview();
                if (skipAudit !== true && typeof reEvaluateHomepageItem === 'function') {
                    reEvaluateHomepageItem();
                }
            }

            function updateDescCounter(skipAudit){
                var val = $('#lx-seo-home-desc').val() || '';
                var len = val.length;
                var $c = $('#lx-seo-desc-count');
                var $h = $('#lx-seo-desc-help');
                $c.text(len + ' / 160 ký tự');
                $c.removeClass('good warning danger');

                if (len > 160) {
                    $c.addClass('danger');
                    var over = len - 160;
                    $h.html('<span style="color:#dc2626;font-weight:600;">⚠️ Đang vượt quá ' + over + ' ký tự (' + len + '/160). Google sẽ tự động cắt cụt (...) trên kết quả tìm kiếm.</span> <button type="button" class="button button-small lx-seo-trim-btn" id="lx-seo-trim-desc">✂️ Rút gọn về 160 ký tự</button>');
                } else if (len >= 120 && len <= 160) {
                    $c.addClass('good');
                    $h.html('<span style="color:#16a34a;font-weight:600;">✓ Độ dài lý tưởng (' + len + '/160 ký tự) - Hiển thị đầy đủ, không bị cắt cụt trên Google.</span>');
                } else if (len > 0 && len < 120) {
                    $c.addClass('warning');
                    $h.html('<span style="color:#d97706;font-weight:500;">⚡ Hơi ngắn (' + len + '/160 ký tự). Khuyến nghị từ 120 - 160 ký tự để truyền tải đủ thông điệp và lời kêu gọi hành động.</span>');
                } else {
                    $h.text('Khuyến nghị từ 120 - 160 ký tự, có lời kêu gọi hành động thu hút click.');
                }

                updateGooglePreview();
                if (skipAudit !== true && typeof reEvaluateHomepageItem === 'function') {
                    reEvaluateHomepageItem();
                }
            }

            function updateGooglePreview(){
                var siteTitle = $('#lx-seo-site-title').val() || 'Tên website';
                var tagline = $('#lx-seo-tagline').val() || '';
                var seoTitle = $('#lx-seo-home-title').val();
                var seoDesc = $('#lx-seo-home-desc').val();

                $('#lx-seo-google-site').text(siteTitle);
                
                var titleText = (seoTitle && seoTitle.trim()) ? seoTitle.trim() : (siteTitle + (tagline ? ' - ' + tagline : ''));
                if (titleText.length > 60) {
                    titleText = titleText.substring(0, 58) + '...';
                }
                $('#lx-seo-google-title').text(titleText);

                var descText = (seoDesc && seoDesc.trim()) ? seoDesc.trim() : 'Đoạn mô tả ngắn gọn về website sẽ hiển thị tại đây khi người dùng tìm kiếm trên Google...';
                if (descText.length > 160) {
                    descText = descText.substring(0, 157) + '...';
                }
                $('#lx-seo-google-desc').text(descText);
            }

            function renderChecklistAndScore(checks){
                checks = checks || [];
                var total = checks.length;
                var okCount = 0;
                var warnCount = 0;
                var badCount = 0;
                var html = '';

                checks.forEach(function(item){
                    var statusClass = item.status;
                    var statusLabel = 'Đạt chuẩn';
                    var iconText = '✓';

                    if (item.status === 'ok') {
                        okCount++;
                        statusLabel = 'Đạt chuẩn';
                        iconText = '✓';
                    } else if (item.status === 'warn') {
                        warnCount++;
                        statusLabel = 'Cần lưu ý';
                        iconText = '!';
                    } else {
                        badCount++;
                        statusLabel = 'Chưa đạt';
                        iconText = '✕';
                    }

                    html += '<li>';
                    html += '  <div class="lx-seo-check-head">';
                    html += '    <span class="lx-seo-check-icon ' + statusClass + '">' + iconText + '</span>';
                    html += '    <strong>' + item.label + '</strong>';
                    html += '    <span class="lx-seo-pill ' + statusClass + '">' + statusLabel + '</span>';
                    html += '  </div>';
                    html += '  <p>' + item.note + '</p>';
                    if (item.actions_html) {
                        html += '  <div class="lx-seo-check-actions">' + item.actions_html + '</div>';
                    }
                    html += '</li>';
                });

                $('#lx-seo-check-list').html(html);

                var score = total > 0 ? Math.round((okCount / total) * 100) : 0;
                $('#lx-seo-score-num').text(score);
                $('#lx-seo-score-bar').css('width', score + '%');
                $('#lx-seo-count-badge').text(okCount + '/' + total + ' tiêu chí');

                var $badge = $('#lx-seo-score-badge');
                var $advice = $('#lx-seo-score-advice');

                if (score >= 85) {
                    $badge.text('Tối ưu rất tốt').css({'background':'rgba(16, 185, 129, 0.2)', 'color':'#34d399'});
                    $advice.text('Website đã đáp ứng hầu hết các tiêu chuẩn SEO quan trọng, sẵn sàng cho xếp hạng tìm kiếm.');
                } else if (score >= 60) {
                    $badge.text('Khá ổn').css({'background':'rgba(245, 158, 11, 0.2)', 'color':'#fbbf24'});
                    $advice.text('Một số mục cần hoàn thiện thêm để giúp Google và người dùng hiểu rõ trang của bạn hơn.');
                } else {
                    $badge.text('Cần cải thiện').css({'background':'rgba(239, 68, 68, 0.2)', 'color':'#f87171'});
                    $advice.text('Cần thiết lập ngay từ khóa chính, tiêu đề SEO và đảm bảo website không bị chặn index.');
                }
            }

            function reEvaluateHomepageItem(){
                if (!currentChecks || !currentChecks.length) {
                    return;
                }
                var title = ($('#lx-seo-home-title').val() || '').trim();
                var desc = ($('#lx-seo-home-desc').val() || '').trim();
                var focuskw = ($('#lx-seo-home-focuskw').val() || '').trim();
                var thumbId = parseInt($('#lx-seo-thumb-id').val(), 10) || 0;

                var issues = [];
                if (!focuskw) {
                    issues.push('Chưa có từ khóa chính');
                }
                if (!title) {
                    issues.push('Chưa có tiêu đề SEO');
                } else if (title.length > 60) {
                    issues.push('Tiêu đề SEO quá dài (' + title.length + '/60 ký tự)');
                } else if (title.length < 30) {
                    issues.push('Tiêu đề SEO quá ngắn (' + title.length + '/60 ký tự)');
                }

                if (!desc) {
                    issues.push('Chưa có mô tả Meta');
                } else if (desc.length > 160) {
                    issues.push('Mô tả Meta quá dài (' + desc.length + '/160 ký tự - vượt ' + (desc.length - 160) + ' ký tự)');
                } else if (desc.length < 80) {
                    issues.push('Mô tả Meta quá ngắn (' + desc.length + '/160 ký tự)');
                }

                if (!thumbId) {
                    issues.push('Chưa có ảnh đại diện chia sẻ');
                }

                for (var i = 0; i < currentChecks.length; i++) {
                    if (currentChecks[i].key === 'homepage') {
                        if (issues.length === 0) {
                            currentChecks[i].status = 'ok';
                            currentChecks[i].note = 'Rất tốt! Tiêu đề (' + title.length + '/60) và mô tả (' + desc.length + '/160) đạt chuẩn độ dài Google, đầy đủ từ khóa và ảnh đại diện.';
                        } else {
                            currentChecks[i].status = 'warn';
                            currentChecks[i].note = 'Cần tối ưu On-Page: ' + issues.join(', ') + '.';
                        }
                        break;
                    }
                }

                renderChecklistAndScore(currentChecks);
            }

            function updateToggleCard(isPublic){
                var $card = $('#lx-seo-toggle-card');
                var $title = $('#lx-seo-toggle-title');
                var $desc = $('#lx-seo-toggle-desc');

                if (isPublic) {
                    $card.removeClass('blocked');
                    $title.text('Cho phép công cụ tìm kiếm index website');
                    $desc.text('Đang bật: Google được phép thu thập dữ liệu và đưa website lên kết quả tìm kiếm.');
                } else {
                    $card.addClass('blocked');
                    $title.text('CẢNH BÁO: Đang chặn công cụ tìm kiếm index!');
                    $desc.text('Website đang ngăn chặn Google thu thập dữ liệu. Người dùng sẽ không thể tìm thấy trang trên Google.');
                }
            }

            function fillSelectOptions($select, choices, selectedValue, emptyLabel){
                var html = '';
                if (emptyLabel) {
                    html += '<option value="">' + emptyLabel + '</option>';
                }

                if (Array.isArray(choices)) {
                    choices.forEach(function(item){
                        var label = item.title || item.label || '';
                        if (item.status && item.status !== 'publish') {
                            label += ' (' + item.status + ')';
                        }
                        html += '<option value="' + item.id + '">' + label + '</option>';
                    });
                } else {
                    $.each(choices || {}, function(value, label){
                        html += '<option value="' + value + '">' + label + '</option>';
                    });
                }

                $select.html(html).val(String(selectedValue || ''));
            }

            function updateHomepageMode(){
                var isStatic = $('#lx-seo-show-front').val() === 'page';
                $('#lx-seo-page-front').prop('disabled', !isStatic);
                $('#lx-seo-page-front').closest('.lx-seo-field').css('opacity', isStatic ? 1 : 0.55);
            }

            function renderCachedPagesTable(pages, lastTime) {
                pages = pages || [];
                var $tbody = $('#lx-seo-cache-table-body');
                var $countBadge = $('#lx-seo-cached-count-badge');
                var $lastTime = $('#lx-seo-cached-last-time');

                $countBadge.text(pages.length + ' trang');
                $lastTime.text(lastTime || 'Chưa thực hiện');

                if (!pages.length) {
                    $tbody.html('<tr><td colspan="4" style="text-align:center;padding:24px;color:#94a3b8;font-size:12px;"><span class="dashicons dashicons-info" style="font-size:18px;vertical-align:-4px;margin-right:4px;"></span> Chưa có trang nào được đặt cache. Hãy bấm <strong>"Đặt cache toàn bộ trang"</strong> ở trên để nạp sẵn cache tĩnh cho toàn bộ website.</td></tr>');
                    return;
                }

                var html = '';
                pages.forEach(function(item){
                    var typeBg = '#f1f5f9';
                    var typeColor = '#475569';
                    if (item.type === 'Trang chủ') {
                        typeBg = '#ccfbf1';
                        typeColor = '#0f766e';
                    } else if (item.type === 'Trang tĩnh') {
                        typeBg = '#eff6ff';
                        typeColor = '#2563eb';
                    } else if (item.type === 'Bài viết') {
                        typeBg = '#faf5ff';
                        typeColor = '#7e22ce';
                    } else if (item.type === 'Sản phẩm') {
                        typeBg = '#fff7ed';
                        typeColor = '#c2410c';
                    }

                    var isCached = (item.status === 'cached');
                    var statusHtml = isCached 
                        ? '<span style="background:#dcfce7;color:#15803d;padding:2px 7px;border-radius:4px;font-weight:700;font-size:10.5px;display:inline-block;">✓ Đã cache</span>'
                        : '<span style="background:#fee2e2;color:#b91c1c;padding:2px 7px;border-radius:4px;font-weight:700;font-size:10.5px;display:inline-block;">✕ Lỗi</span>';

                    var urlPath = item.url;
                    try {
                        var urlObj = new URL(item.url);
                        urlPath = urlObj.pathname;
                    } catch(e){}

                    html += '<tr style="border-bottom:1px solid #f1f5f9;transition:background 0.15s ease;">';
                    html += '  <td style="padding:8px 12px;vertical-align:middle;">';
                    html += '    <a href="' + item.url + '" target="_blank" style="color:#0f766e;font-weight:600;text-decoration:none;display:block;margin-bottom:2px;">' + (item.title || 'Không tên') + '</a>';
                    html += '    <span style="color:#94a3b8;font-size:11px;word-break:break-all;">' + urlPath + '</span>';
                    html += '  </td>';
                    html += '  <td style="padding:8px 10px;vertical-align:middle;">';
                    html += '    <span style="background:' + typeBg + ';color:' + typeColor + ';padding:2px 8px;border-radius:4px;font-size:11px;font-weight:600;display:inline-block;">' + item.type + '</span>';
                    html += '  </td>';
                    html += '  <td style="padding:8px 10px;vertical-align:middle;color:#475569;font-size:11.5px;white-space:nowrap;">';
                    html += '    <span class="dashicons dashicons-clock" style="font-size:13px;width:13px;height:13px;line-height:13px;vertical-align:-1px;color:#94a3b8;margin-right:2px;"></span>' + (item.time_text || '--');
                    html += '  </td>';
                    html += '  <td style="padding:8px 10px;vertical-align:middle;text-align:center;">' + statusHtml + '</td>';
                    html += '</tr>';
                });

                $tbody.html(html);
            }

            function fill(data){
                if (data && data.nonce) {
                    nonce = data.nonce;
                }
                fillSelectOptions($('#lx-seo-page-front'), data.page_choices || [], data.page_on_front || data.homepage_id || '', 'Chọn trang chủ');
                fillSelectOptions($('#lx-seo-permalink'), data.permalink_choices || {}, data.permalink || '', '');
                $('#lx-seo-show-front').val(data.show_on_front === 'posts' ? 'posts' : 'page');
                updateHomepageMode();

                $('#lx-seo-site-title').val(data.site_title || '');
                $('#lx-seo-tagline').val(data.tagline || '');
                var langVal = (data.language !== undefined && data.language !== '' && data.language !== 'en_US') ? data.language : 'vi';
                $('#lx-seo-language').val(langVal);

                var tzVal = (data.timezone && data.timezone !== 'UTC+0') ? data.timezone : 'UTC+7';
                $('#lx-seo-timezone').val(tzVal);
                $('#lx-seo-icon-id').val(data.site_icon_id || 0);

                if (data.site_icon_url) {
                    $('#lx-seo-icon-preview').attr('src', data.site_icon_url).show();
                    $('#lx-seo-icon-empty').hide();
                    $('#lx-seo-icon-remove').show();
                    $('#lx-seo-google-fav').attr('src', data.site_icon_url);
                    $('[data-media-target="icon"] .lx-seo-media-btn-text').text('Đổi Favicon');
                } else {
                    $('#lx-seo-icon-preview').removeAttr('src').hide();
                    $('#lx-seo-icon-empty').show();
                    $('#lx-seo-icon-remove').hide();
                    $('[data-media-target="icon"] .lx-seo-media-btn-text').text('Chọn Favicon');
                }

                $('#lx-seo-home-focuskw').val(data.home_focuskw || '');
                $('#lx-seo-home-title').val(data.home_seo_title || '');
                $('#lx-seo-home-desc').val(data.home_metadesc || '');
                $('#lx-seo-thumb-id').val(data.home_thumb_id || 0);

                if (data.home_thumb_url) {
                    $('#lx-seo-thumb-preview').attr('src', data.home_thumb_url).show();
                    $('#lx-seo-thumb-empty').hide();
                    $('#lx-seo-thumb-remove').show();
                    $('[data-media-target="thumb"] .lx-seo-media-btn-text').text('Đổi ảnh');
                } else {
                    $('#lx-seo-thumb-preview').removeAttr('src').hide();
                    $('#lx-seo-thumb-empty').show();
                    $('#lx-seo-thumb-remove').hide();
                    $('[data-media-target="thumb"] .lx-seo-media-btn-text').text('Chọn ảnh');
                }

                var isPublic = (data.blog_public === '1');
                $('#lx-seo-blog-public').prop('checked', isPublic);
                updateToggleCard(isPublic);

                $('#lx-seo-icon-label').text(data.site_icon_id ? 'Đã chọn Favicon (ID #' + data.site_icon_id + ')' : 'Chưa chọn biểu tượng website');
                $('#lx-seo-thumb-label').text(data.home_thumb_id ? 'Đã chọn ảnh đại diện (ID #' + data.home_thumb_id + ')' : 'Chưa có ảnh chia sẻ');

                if (data.home_url) {
                    $('#lx-seo-google-url').text(data.home_url);
                }

                if (data.litespeed_active) {
                    $('#lx-seo-lscwp-status-badge').text('Đang hoạt động').css({'background':'#dcfce7','color':'#15803d'});
                } else {
                    $('#lx-seo-lscwp-status-badge').text('Chưa kích hoạt').css({'background':'#fef3c7','color':'#b45309'});
                }

                renderCachedPagesTable(data.cached_pages || [], data.last_cached_time || '');

                // Checklist & Scoring
                currentChecks = data.checks || [];
                renderChecklistAndScore(currentChecks);

                updateTitleCounter(true);
                updateDescCounter(true);
                updateGooglePreview();
            }

            function loadData(){
                $('#lx-seo-save').prop('disabled', true);
                status('Đang quét và kiểm tra dữ liệu...', '#0f766e', 'spinner');
                $.post(ajaxurl, {action:'lx_seo_check_get', nonce:nonce}, function(res){
                    $('#lx-seo-save').prop('disabled', false);
                    if (res.success) {
                        fill(res.data);
                        status('');
                    } else {
                        status(res.data || 'Không thể tải dữ liệu kiểm tra SEO.', '#b91c1c', 'error');
                    }
                }).fail(function(){
                    $('#lx-seo-save').prop('disabled', false);
                    status('Lỗi kết nối máy chủ khi tải dữ liệu.', '#b91c1c', 'error');
                });
            }

            // Input Listeners
            $('#lx-seo-home-title').on('input', updateTitleCounter);
            $('#lx-seo-home-desc').on('input', updateDescCounter);
            $('#lx-seo-home-focuskw').on('input', function(){
                reEvaluateHomepageItem();
            });
            $('#lx-seo-site-title, #lx-seo-tagline').on('input', updateGooglePreview);

            // Trim description button
            $(document).on('click', '#lx-seo-trim-desc', function(e){
                e.preventDefault();
                var currentDesc = ($('#lx-seo-home-desc').val() || '').trim();
                if (currentDesc.length > 160) {
                    var trimmed = currentDesc.substring(0, 160);
                    var lastSpace = trimmed.lastIndexOf(' ');
                    if (lastSpace > 130) {
                        trimmed = trimmed.substring(0, lastSpace);
                    }
                    $('#lx-seo-home-desc').val(trimmed.trim());
                    updateDescCounter();
                }
            });

            $('#lx-seo-blog-public').on('change', function(){
                updateToggleCard($(this).is(':checked'));
            });

            $('#lx-seo-show-front').on('change', updateHomepageMode);

            $('#lx-seo-apply-vn-btn').on('click', function(){
                $('#lx-seo-language').val('vi');
                $('#lx-seo-timezone').val('UTC+7');
                status('Đã chọn gợi ý Tiếng Việt & múi giờ +7. Hãy nhấn "Lưu cấu hình SEO" để áp dụng!', '#0f766e', 'ok');
                setTimeout(function(){ status(''); }, 3500);
            });

            // Modal Triggering
            $(document).on('click', '#lx-seo-check-btn', function(){
                $modal.show().attr('aria-hidden', 'false');
                loadData();
            });

            $('#lx-seo-refresh-btn').on('click', function(){
                loadData();
            });

            $('#lx-seo-close').on('click', function(){
                $modal.hide().attr('aria-hidden', 'true');
            });

            $modal.on('click', function(e){
                if (e.target === this) {
                    $modal.hide().attr('aria-hidden', 'true');
                }
            });

            $(document).on('keydown', function(e){
                if (e.keyCode === 27 && $modal.is(':visible')) {
                    $modal.hide().attr('aria-hidden', 'true');
                }
            });

            // Media Uploader
            var mediaFrames = {};

            $(document).on('click', '[data-media-target]', function(e){
                e.preventDefault();
                var target = $(this).data('media-target');
                var frameTitle = (target === 'icon') ? 'Chọn biểu tượng Favicon' : 'Chọn ảnh đại diện trang chủ';

                if (typeof wp === 'undefined' || typeof wp.media === 'undefined') {
                    alert('Thư viện Media WordPress chưa tải xong. Vui lòng tải lại trang.');
                    return;
                }

                if (mediaFrames[target]) {
                    mediaFrames[target].open();
                    return;
                }

                mediaFrames[target] = wp.media({
                    title: frameTitle,
                    button: { text: 'Sử dụng ảnh này' },
                    multiple: false,
                    library: { type: 'image' }
                });

                mediaFrames[target].on('select', function(){
                    var selection = mediaFrames[target].state().get('selection').first();
                    if (!selection) return;
                    var item = selection.toJSON();

                    var thumbUrl = (item.sizes && item.sizes.thumbnail) ? item.sizes.thumbnail.url : item.url;
                    var fullUrl = (item.sizes && item.sizes.large) ? item.sizes.large.url : ((item.sizes && item.sizes.medium) ? item.sizes.medium.url : item.url);

                    if (target === 'icon') {
                        $('#lx-seo-icon-id').val(item.id);
                        $('#lx-seo-icon-preview').attr('src', thumbUrl).show();
                        $('#lx-seo-icon-empty').hide();
                        $('#lx-seo-icon-remove').show();
                        $('#lx-seo-google-fav').attr('src', thumbUrl);
                        $('#lx-seo-icon-label').text('Đã chọn Favicon (ID #' + item.id + ')');
                        $('[data-media-target="icon"] .lx-seo-media-btn-text').text('Đổi Favicon');
                    }
                    if (target === 'thumb') {
                        $('#lx-seo-thumb-id').val(item.id);
                        $('#lx-seo-thumb-preview').attr('src', fullUrl).show();
                        $('#lx-seo-thumb-empty').hide();
                        $('#lx-seo-thumb-remove').show();
                        $('#lx-seo-thumb-label').text('Đã chọn ảnh đại diện (ID #' + item.id + ')');
                        $('[data-media-target="thumb"] .lx-seo-media-btn-text').text('Đổi ảnh');
                        reEvaluateHomepageItem();
                    }
                });

                mediaFrames[target].open();
            });

            // Media Remover
            $(document).on('click', '[data-media-remove]', function(e){
                e.preventDefault();
                var target = $(this).data('media-remove');

                if (target === 'icon') {
                    $('#lx-seo-icon-id').val(0);
                    $('#lx-seo-icon-preview').removeAttr('src').hide();
                    $('#lx-seo-icon-empty').show();
                    $('#lx-seo-icon-remove').hide();
                    $('#lx-seo-google-fav').attr('src', '');
                    $('#lx-seo-icon-label').text('Chưa chọn biểu tượng website');
                    $('[data-media-target="icon"] .lx-seo-media-btn-text').text('Chọn Favicon');
                }
                if (target === 'thumb') {
                    $('#lx-seo-thumb-id').val(0);
                    $('#lx-seo-thumb-preview').removeAttr('src').hide();
                    $('#lx-seo-thumb-empty').show();
                    $('#lx-seo-thumb-remove').hide();
                    $('#lx-seo-thumb-label').text('Chưa có ảnh chia sẻ');
                    $('[data-media-target="thumb"] .lx-seo-media-btn-text').text('Chọn ảnh');
                    reEvaluateHomepageItem();
                }
            });

            // Save SEO
            $('#lx-seo-save').on('click', function(){
                var $btn = $(this);
                if ($btn.hasClass('is-loading') || $btn.prop('disabled')) {
                    return;
                }
                var origBtnHtml = $btn.html();
                $btn.addClass('is-loading').prop('disabled', true);
                $btn.html('<span class="lx-seo-spinner white" style="margin-right:6px;"></span> Đang lưu...');
                status('Đang lưu cấu hình SEO...', '#0f766e', 'spinner');

                $.post(ajaxurl, {
                    action: 'lx_seo_check_save',
                    nonce: nonce,
                    site_title: $('#lx-seo-site-title').val(),
                    tagline: $('#lx-seo-tagline').val(),
                    language: $('#lx-seo-language').val(),
                    timezone: $('#lx-seo-timezone').val(),
                    show_on_front: $('#lx-seo-show-front').val(),
                    page_on_front: $('#lx-seo-page-front').val(),
                    permalink: $('#lx-seo-permalink').val(),
                    site_icon_id: $('#lx-seo-icon-id').val(),
                    home_focuskw: $('#lx-seo-home-focuskw').val(),
                    home_seo_title: $('#lx-seo-home-title').val(),
                    home_metadesc: $('#lx-seo-home-desc').val(),
                    home_thumb_id: $('#lx-seo-thumb-id').val(),
                    blog_public: $('#lx-seo-blog-public').is(':checked') ? 1 : 0
                }, function(res){
                    $btn.removeClass('is-loading').prop('disabled', false).html(origBtnHtml);
                    if (res && res.success) {
                        fill(res.data);
                        status('Đã lưu cấu hình SEO thành công!', '#15803d', 'ok');
                        setTimeout(function(){ status(''); }, 4000);
                    } else {
                        var err = (res && res.data) ? res.data : 'Không thể lưu dữ liệu SEO.';
                        status(err, '#b91c1c', 'error');
                    }
                }).fail(function(xhr){
                    $btn.removeClass('is-loading').prop('disabled', false).html(origBtnHtml);
                    var errMsg = 'Lỗi kết nối máy chủ khi lưu.';
                    if (xhr) {
                        if (xhr.status === 403) {
                            errMsg = 'Phiên làm việc đã hết hạn (403). Vui lòng tải lại trang.';
                        } else if (xhr.status === 500) {
                            errMsg = 'Máy chủ phản hồi lỗi (500). Vui lòng thử lại.';
                        } else if (xhr.responseJSON && xhr.responseJSON.data) {
                            errMsg = xhr.responseJSON.data;
                        } else if (xhr.responseText) {
                            try {
                                var parsed = JSON.parse(xhr.responseText);
                                if (parsed && parsed.data) errMsg = parsed.data;
                            } catch(e){}
                        }
                    }
                    status(errMsg, '#b91c1c', 'error');
                });
            });

            // Individual AI Suggestion per field
            function resetFieldAiBtn($button) {
                $button.removeClass('is-loading').prop('disabled', false).html('<span class="dashicons dashicons-superhero"></span> AI gợi ý');
            }

            $(document).on('click', '.lx-seo-field-ai-btn', function(e){
                e.preventDefault();
                var $btn = $(this);
                if ($btn.hasClass('is-loading') || $btn.prop('disabled')) {
                    return;
                }
                var field = $btn.data('ai-field');

                var fieldNames = {
                    focuskw: 'Từ khóa chính',
                    seo_title: 'Tiêu đề SEO',
                    metadesc: 'Mô tả Meta',
                    site_title: 'Tên thương hiệu',
                    tagline: 'Khẩu hiệu'
                };
                var fieldLabel = fieldNames[field] || 'mục này';

                $btn.addClass('is-loading').prop('disabled', true).html('<span class="lx-seo-spinner"></span> Đang tạo...');
                status('AI Gemini đang tạo gợi ý cho ' + fieldLabel + '...', '#4f46e5', 'spinner');

                $.post(ajaxurl, {
                    action: 'lx_seo_check_ai',
                    nonce: nonce,
                    field: field,
                    brand: $('#lx-seo-site-title').val(),
                    tagline: $('#lx-seo-tagline').val(),
                    focuskw: $('#lx-seo-home-focuskw').val(),
                    seo_title: $('#lx-seo-home-title').val(),
                    metadesc: $('#lx-seo-home-desc').val(),
                    show_on_front: $('#lx-seo-show-front').val(),
                    page_id: $('#lx-seo-page-front').val()
                }, function(res){
                    resetFieldAiBtn($btn);
                    if (!res.success) {
                        status(res.data || 'AI chưa tạo được gợi ý.', '#b91c1c', 'error');
                        return;
                    }

                    if (field === 'focuskw' && res.data.focuskw) {
                        $('#lx-seo-home-focuskw').val(res.data.focuskw);
                        if (typeof reEvaluateHomepageItem === 'function') reEvaluateHomepageItem();
                    } else if (field === 'seo_title' && res.data.seo_title) {
                        $('#lx-seo-home-title').val(res.data.seo_title);
                        updateTitleCounter();
                    } else if (field === 'metadesc' && res.data.metadesc) {
                        $('#lx-seo-home-desc').val(res.data.metadesc);
                        updateDescCounter();
                    } else if (field === 'site_title' && res.data.site_title) {
                        $('#lx-seo-site-title').val(res.data.site_title);
                        updateGooglePreview();
                    } else if (field === 'tagline' && res.data.tagline) {
                        $('#lx-seo-tagline').val(res.data.tagline);
                        updateGooglePreview();
                    }

                    status('Đã cập nhật gợi ý AI cho ' + fieldLabel + '!', '#15803d', 'ok');
                    setTimeout(function(){ status(''); }, 3500);
                }).fail(function(){
                    resetFieldAiBtn($btn);
                    status('Lỗi kết nối khi gọi AI.', '#b91c1c', 'error');
                });
            });

            // Global AI Suggestion
            $('#lx-seo-ai').on('click', function(){
                var $btn = $(this);
                if ($btn.hasClass('is-loading') || $btn.prop('disabled')) {
                    return;
                }
                var origBtnHtml = $btn.html();
                $btn.addClass('is-loading').prop('disabled', true).html('<span class="lx-seo-spinner white" style="margin-right:6px;"></span> Đang tạo toàn bộ...');
                status('AI Gemini đang phân tích nội dung trang chủ và gợi ý toàn bộ...', '#4f46e5', 'spinner');

                $.post(ajaxurl, {
                    action: 'lx_seo_check_ai',
                    nonce: nonce,
                    field: 'all',
                    brand: $('#lx-seo-site-title').val(),
                    tagline: $('#lx-seo-tagline').val(),
                    focuskw: $('#lx-seo-home-focuskw').val(),
                    seo_title: $('#lx-seo-home-title').val(),
                    metadesc: $('#lx-seo-home-desc').val(),
                    show_on_front: $('#lx-seo-show-front').val(),
                    page_id: $('#lx-seo-page-front').val()
                }, function(res){
                    $btn.removeClass('is-loading').prop('disabled', false).html(origBtnHtml);
                    if (!res.success) {
                        status(res.data || 'AI chưa tạo được nội dung gợi ý.', '#b91c1c', 'error');
                        return;
                    }
                    if (res.data.site_title) $('#lx-seo-site-title').val(res.data.site_title);
                    if (res.data.tagline) $('#lx-seo-tagline').val(res.data.tagline);
                    if (res.data.focuskw) $('#lx-seo-home-focuskw').val(res.data.focuskw);
                    if (res.data.seo_title) $('#lx-seo-home-title').val(res.data.seo_title);
                    if (res.data.metadesc) $('#lx-seo-home-desc').val(res.data.metadesc);

                    updateTitleCounter();
                    updateDescCounter();
                    updateGooglePreview();

                    status('Đã tự động điền gợi ý từ AI! Nhấn "Lưu cấu hình SEO" để áp dụng.', '#15803d', 'ok');
                }).fail(function(){
                    $btn.removeClass('is-loading').prop('disabled', false).html(origBtnHtml);
                    status('Lỗi kết nối khi gọi AI.', '#b91c1c', 'error');
                });
            });

            // LiteSpeed Cache Actions
            $(document).on('click', '#lx-seo-btn-install-lscwp, #lx-seo-btn-activate-lscwp', function(e){
                e.preventDefault();
                var $b = $(this);
                if ($b.hasClass('is-loading') || $b.prop('disabled')) return;
                var origText = $b.html();
                $b.addClass('is-loading').prop('disabled', true).html('<span class="lx-seo-spinner" style="width:12px;height:12px;border-width:2px;vertical-align:-1px;margin-right:4px;"></span> Đang xử lý...');
                status('Đang tải và cài đặt plugin LiteSpeed Cache từ WordPress.org...', '#0f766e', 'spinner');

                $.post(ajaxurl, {
                    action: 'lx_seo_install_litespeed',
                    nonce: nonce
                }, function(res){
                    $b.removeClass('is-loading').prop('disabled', false).html(origText);
                    if (res && res.success) {
                        status(res.data.message || 'Đã cài đặt & kích hoạt LiteSpeed Cache thành công!', '#15803d', 'ok');
                        if (res.data.data) {
                            fill(res.data.data);
                        }
                    } else {
                        var err = (res && res.data) ? res.data : 'Không thể cài đặt LiteSpeed Cache.';
                        status(err, '#b91c1c', 'error');
                    }
                }).fail(function(){
                    $b.removeClass('is-loading').prop('disabled', false).html(origText);
                    status('Lỗi kết nối khi cài đặt LiteSpeed Cache.', '#b91c1c', 'error');
                });
            });

            $(document).on('click', '#lx-seo-btn-preload-cache, #lx-seo-r-preload-btn', function(e){
                e.preventDefault();
                var $allBtns = $('#lx-seo-btn-preload-cache, #lx-seo-r-preload-btn');
                if ($allBtns.hasClass('is-loading')) return;
                $allBtns.addClass('is-loading').prop('disabled', true);
                var $btn = $(this);
                var origText = $btn.html();
                $btn.html('<span class="lx-seo-spinner" style="width:12px;height:12px;border-width:2px;vertical-align:-1px;margin-right:4px;"></span> Đang đặt cache...');
                status('Đang quét và đặt cache toàn bộ các trang trên website...', '#0f766e', 'spinner');

                $.post(ajaxurl, {
                    action: 'lx_seo_preload_cache',
                    nonce: nonce
                }, function(res){
                    $allBtns.removeClass('is-loading').prop('disabled', false);
                    $btn.html(origText);
                    if (res && res.success) {
                        var msg = (res.data && res.data.message) ? res.data.message : 'Đã đặt cache toàn bộ trang thành công!';
                        status(msg, '#15803d', 'ok');
                        if (res.data && res.data.cached_pages) {
                            renderCachedPagesTable(res.data.cached_pages, res.data.last_cached_time);
                        }
                    } else {
                        var err = (res && res.data) ? res.data : 'Lỗi khi đặt cache toàn trang.';
                        status(err, '#b91c1c', 'error');
                    }
                }).fail(function(){
                    $allBtns.removeClass('is-loading').prop('disabled', false);
                    $btn.html(origText);
                    status('Lỗi kết nối khi đặt cache toàn bộ trang.', '#b91c1c', 'error');
                });
            });

            $(document).on('click', '#lx-seo-btn-purge-cache, #lx-seo-r-purge-btn', function(e){
                e.preventDefault();
                var $allBtns = $('#lx-seo-btn-purge-cache, #lx-seo-r-purge-btn');
                if ($allBtns.hasClass('is-loading')) return;
                $allBtns.addClass('is-loading').prop('disabled', true);
                var $btn = $(this);
                var origText = $btn.html();
                $btn.html('<span class="lx-seo-spinner" style="width:12px;height:12px;border-width:2px;vertical-align:-1px;margin-right:4px;"></span> Đang xóa...');
                status('Đang xóa toàn bộ cache LiteSpeed...', '#0f766e', 'spinner');

                $.post(ajaxurl, {
                    action: 'lx_seo_purge_cache',
                    nonce: nonce
                }, function(res){
                    $allBtns.removeClass('is-loading').prop('disabled', false);
                    $btn.html(origText);
                    if (res && res.success) {
                        var msg = (typeof res.data === 'string') ? res.data : (res.data && res.data.message ? res.data.message : 'Đã xóa toàn bộ cache website thành công!');
                        status(msg, '#15803d', 'ok');
                        renderCachedPagesTable([], '');
                    } else {
                        var err = (res && res.data) ? res.data : 'Lỗi khi xóa cache.';
                        status(err, '#b91c1c', 'error');
                    }
                }).fail(function(){
                    $allBtns.removeClass('is-loading').prop('disabled', false);
                    $btn.html(origText);
                    status('Lỗi kết nối khi xóa cache.', '#b91c1c', 'error');
                });
            });

            $(document).on('click', '#lx-seo-btn-refresh-cache-left, #lx-seo-r-refresh-btn, #lx-seo-btn-refresh-cache-table', function(e){
                e.preventDefault();
                var $allBtns = $('#lx-seo-btn-refresh-cache-left, #lx-seo-r-refresh-btn, #lx-seo-btn-refresh-cache-table');
                if ($allBtns.hasClass('is-loading')) return;
                $allBtns.addClass('is-loading').prop('disabled', true);
                var $btn = $(this);
                var origText = $btn.html();
                $btn.html('<span class="lx-seo-spinner" style="width:12px;height:12px;border-width:2px;vertical-align:-1px;margin-right:4px;"></span> Đang quét...');
                status('Đang quét kiểm tra danh sách các trang đã được LiteSpeed lưu cache...', '#0f766e', 'spinner');

                $.post(ajaxurl, {
                    action: 'lx_seo_refresh_cache_table',
                    nonce: nonce
                }, function(res){
                    $allBtns.removeClass('is-loading').prop('disabled', false);
                    $btn.html(origText);
                    if (res && res.success) {
                        var msg = (res.data && res.data.message) ? res.data.message : 'Đã quét xong trạng thái cache!';
                        status(msg, '#15803d', 'ok');
                        if (res.data) {
                            renderCachedPagesTable(res.data.cached_pages || [], res.data.last_cached_time || '');
                        }
                    } else {
                        var err = (res && res.data) ? res.data : 'Lỗi khi quét kiểm tra cache.';
                        status(err, '#b91c1c', 'error');
                    }
                }).fail(function(){
                    $allBtns.removeClass('is-loading').prop('disabled', false);
                    $btn.html(origText);
                    status('Lỗi kết nối khi quét kiểm tra cache.', '#b91c1c', 'error');
                });
            });
        });
        </script>
        <?php
    }
}

new LX_Admin_SEO_Check();
