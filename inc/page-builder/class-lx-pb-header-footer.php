<?php
/**
 * LX Page Builder — Standalone Header (Menu) & Footer UI Module
 *
 * Quản lý tập trung Header (10 styles) & Footer (10 styles) dùng chung cho toàn site
 * và trang Canvas của LX Page Builder. Độc lập 100%, không cần ACF Pro hay theme lx-landing.
 * Tự động đọc fallback từ option `options_lx_header_*` / `options_lx_footer_*` cũ nếu có.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_PB_Header_Footer
{
    const OPTION_KEY = 'lx_pb_header_footer_settings';

    /** @var bool */
    private static $assets_enqueued = false;

    /** @var bool */
    private static $global_header_rendered = false;

    /** @var bool */
    private static $global_footer_rendered = false;

    public static function init()
    {
        add_shortcode('lx_header', [__CLASS__, 'shortcode_header']);
        add_shortcode('lx_footer', [__CLASS__, 'shortcode_footer']);

        add_action('wp_enqueue_scripts', [__CLASS__, 'maybe_enqueue_global_assets'], 28);
        add_filter('body_class', [__CLASS__, 'filter_body_class']);
        add_action('wp_body_open', [__CLASS__, 'maybe_render_global_header'], 5);
        add_action('wp_footer', [__CLASS__, 'maybe_render_global_footer'], 5);
    }

    /**
     * Danh sách 10 kiểu Header chuẩn hóa (clone từ lx-landing).
     *
     * @return array<string, string>
     */
    public static function get_header_styles()
    {
        return [
            'style-1'  => __('Style 1 — Chuẩn hiện đại (Logo trái, Menu giữa, CTA phải)', 'lx-landing'),
            'style-2'  => __('Style 2 — Gọn căn phải (Logo trái, Menu & CTA đẩy phải)', 'lx-landing'),
            'style-3'  => __('Style 3 — Hai tầng Topbar (Hotline/Email/MXH + Thanh chính)', 'lx-landing'),
            'style-4'  => __('Style 4 — Thẻ nổi bo tròn Pill (Floating Rounded Navbar)', 'lx-landing'),
            'style-5'  => __('Style 5 — Thanh tìm kiếm trung tâm 2 tầng (E-commerce)', 'lx-landing'),
            'style-6'  => __('Style 6 — Nền thương hiệu đậm Primary', 'lx-landing'),
            'style-7'  => __('Style 7 — Logo chính giữa đối xứng (Editorial / Boutique)', 'lx-landing'),
            'style-8'  => __('Style 8 — Mảnh mai viền đáy tối giản', 'lx-landing'),
            'style-9'  => __('Style 9 — Kính mờ Glassmorphism', 'lx-landing'),
            'style-10' => __('Style 10 — Kép chuyển đổi Hotline nổi bật', 'lx-landing'),
        ];
    }

    /**
     * Danh sách 10 kiểu Footer chuẩn hóa (clone từ lx-landing).
     *
     * @return array<string, string>
     */
    public static function get_footer_styles()
    {
        return [
            'style-1'  => __('Style 1 — Doanh nghiệp chuẩn 4 cột (Navy Classic)', 'lx-landing'),
            'style-2'  => __('Style 2 — Banner CTA nổi trên đỉnh (Conversion Overlap)', 'lx-landing'),
            'style-3'  => __('Style 3 — E-commerce & Niềm tin mua sắm (Trust & VietQR)', 'lx-landing'),
            'style-4'  => __('Style 4 — Sáng thoáng hiện đại (Clean SaaS Light)', 'lx-landing'),
            'style-5'  => __('Style 5 — Nền thương hiệu đậm Primary (Brand Bold)', 'lx-landing'),
            'style-6'  => __('Style 6 — Chuẩn Việt Nam (Thông tin GPKD/MST + Bản đồ & Chi nhánh)', 'lx-landing'),
            'style-7'  => __('Style 7 — Chia đôi bất đối xứng (Split Conversion & Contact)', 'lx-landing'),
            'style-8'  => __('Style 8 — Tối giản siêu gọn 2 hàng (Ultra-Minimal Compact)', 'lx-landing'),
            'style-9'  => __('Style 9 — Tạp chí & Editorial (Headline lớn thoáng)', 'lx-landing'),
            'style-10' => __('Style 10 — Bento Grid bo tròn hiện đại (Modular Cards)', 'lx-landing'),
        ];
    }

    /**
     * Đọc helper option ACF cũ (nếu có) khi chưa lưu vào `lx_pb_header_footer_settings`.
     *
     * @param string $key
     * @param mixed  $default
     * @return mixed
     */
    private static function read_legacy_option($key, $default = '')
    {
        $val = get_option('options_' . $key, null);
        if ($val !== null && $val !== '') {
            return $val;
        }
        return $default;
    }

    /**
     * Trích xuất URL logo từ option ACF cũ (attachment ID hoặc array hoặc URL).
     *
     * @param mixed $raw
     * @return array{id:int,url:string}
     */
    private static function parse_legacy_logo($raw)
    {
        if (is_numeric($raw) && (int) $raw > 0) {
            $id  = (int) $raw;
            $url = function_exists('wp_get_attachment_image_url') ? (string) wp_get_attachment_image_url($id, 'full') : '';
            return ['id' => $id, 'url' => $url];
        }
        if (is_array($raw) && !empty($raw['url'])) {
            return [
                'id'  => isset($raw['ID']) ? (int) $raw['ID'] : (isset($raw['id']) ? (int) $raw['id'] : 0),
                'url' => (string) $raw['url'],
            ];
        }
        if (is_string($raw) && preg_match('/^https?:\/\//i', trim($raw))) {
            return ['id' => 0, 'url' => trim($raw)];
        }
        return ['id' => 0, 'url' => ''];
    }

    /**
     * Giá trị mặc định (ưu tiên kế thừa dữ liệu `lx-landing` cũ & `lx_get_company_info()`).
     *
     * @return array
     */
    public static function get_defaults()
    {
        $company = function_exists('lx_get_company_info') ? lx_get_company_info() : [];
        if (!is_array($company)) {
            $company = [];
        }
        $site_name = (string) (!empty($company['name']) ? $company['name'] : get_bloginfo('name'));
        $shop_url  = (class_exists('WooCommerce') && function_exists('wc_get_page_permalink')) ? (string) wc_get_page_permalink('shop') : '#products';

        $legacy_h_logo = self::parse_legacy_logo(self::read_legacy_option('lx_header_logo', ''));
        $legacy_f_logo = self::parse_legacy_logo(self::read_legacy_option('lx_footer_logo', ''));
        $legacy_h_btn  = self::read_legacy_option('lx_header_btn', []);
        $legacy_f_cta  = self::read_legacy_option('lx_footer_cta', []);

        $h_style = (string) self::read_legacy_option('lx_header_menu_style', 'style-1');
        $legacy_style_map = ['' => 'style-1', 'auto' => 'style-1', 'woo' => 'style-1', 'classic' => 'style-1', 'right' => 'style-2'];
        $h_style = $legacy_style_map[$h_style] ?? $h_style;
        if (!isset(self::get_header_styles()[$h_style])) {
            $h_style = 'style-1';
        }

        $f_style = (string) self::read_legacy_option('lx_footer_style', 'style-1');
        if (!isset(self::get_footer_styles()[$f_style])) {
            $f_style = 'style-1';
        }

        $default_cols = [
            [
                'title' => __('Liên kết nhanh', 'lx-landing'),
                'links' => [
                    ['title' => __('Trang chủ', 'lx-landing'), 'url' => home_url('/'), 'target' => ''],
                    ['title' => __('Cửa hàng', 'lx-landing'), 'url' => $shop_url, 'target' => ''],
                    ['title' => __('Sản phẩm nổi bật', 'lx-landing'), 'url' => '#products', 'target' => ''],
                    ['title' => __('Liên hệ tư vấn', 'lx-landing'), 'url' => '#contact', 'target' => ''],
                ],
            ],
            [
                'title' => __('Hỗ trợ khách hàng', 'lx-landing'),
                'links' => [
                    ['title' => __('Chính sách bảo hành', 'lx-landing'), 'url' => '#faq', 'target' => ''],
                    ['title' => __('Chính sách đổi trả', 'lx-landing'), 'url' => '#faq', 'target' => ''],
                    ['title' => __('Hướng dẫn thanh toán', 'lx-landing'), 'url' => '#pricing', 'target' => ''],
                    ['title' => __('Câu hỏi thường gặp', 'lx-landing'), 'url' => '#faq', 'target' => ''],
                ],
            ],
        ];

        $h_logo_height = (int) self::read_legacy_option('lx_header_logo_height', 44);
        if ($h_logo_height < 24 || $h_logo_height > 96) {
            $h_logo_height = 44;
        }

        $h_sticky_raw = get_option('options_lx_header_sticky', null);
        $h_sticky     = ($h_sticky_raw === null || $h_sticky_raw === '') ? true : (bool) $h_sticky_raw;

        $h_cta_text   = is_array($legacy_h_btn) && !empty($legacy_h_btn['title']) ? (string) $legacy_h_btn['title'] : (string) self::read_legacy_option('lx_header_btn_text', __('Tư vấn ngay', 'lx-landing'));
        $h_cta_url    = is_array($legacy_h_btn) && !empty($legacy_h_btn['url']) ? (string) $legacy_h_btn['url'] : (string) self::read_legacy_option('lx_header_btn_link', '#contact');
        $h_cta_target = is_array($legacy_h_btn) && !empty($legacy_h_btn['target']) ? (string) $legacy_h_btn['target'] : '';

        $f_cta_text   = is_array($legacy_f_cta) && !empty($legacy_f_cta['title']) ? (string) $legacy_f_cta['title'] : (string) self::read_legacy_option('lx_footer_cta_text', '');
        $f_cta_url    = is_array($legacy_f_cta) && !empty($legacy_f_cta['url']) ? (string) $legacy_f_cta['url'] : (string) self::read_legacy_option('lx_footer_cta_link', '');
        $f_cta_target = is_array($legacy_f_cta) && !empty($legacy_f_cta['target']) ? (string) $legacy_f_cta['target'] : '';

        $company_socials = !empty($company['socials']) && is_array($company['socials']) ? $company['socials'] : [];

        return [
            'canvas_enabled'        => true,
            'global_replace'        => false,

            // Header
            'header_style'          => $h_style,
            'header_menu_id'        => (int) self::read_legacy_option('lx_header_wp_menu', 0),
            'header_logo_id'        => $legacy_h_logo['id'],
            'header_logo_url'       => $legacy_h_logo['url'] ?: (string) ($company['logo_url'] ?? ''),
            'header_logo_height'    => $h_logo_height,
            'header_sticky'         => $h_sticky,
            'header_hotline_label'  => (string) self::read_legacy_option('lx_header_hotline_label', __('Hotline tư vấn', 'lx-landing')),
            'header_hotline'        => (string) self::read_legacy_option('lx_header_hotline', (string) ($company['hotline'] ?? '')),
            'header_cta_text'       => $h_cta_text,
            'header_cta_url'        => $h_cta_url,
            'header_cta_target'     => $h_cta_target === '_blank' ? '_blank' : '',
            'header_show_woo'       => true,

            // Footer
            'footer_style'          => $f_style,
            'footer_show_map'       => (bool) self::read_legacy_option('lx_footer_show_map', false),
            'footer_logo_id'        => $legacy_f_logo['id'],
            'footer_logo_url'       => $legacy_f_logo['url'] ?: (string) ($company['logo_url'] ?? ''),
            'footer_company_name'   => $site_name,
            'footer_legal_name'     => (string) ($company['legal_name'] ?? ''),
            'footer_about_desc'     => (string) self::read_legacy_option('lx_footer_about_desc', (string) ($company['short_desc'] ?? ($company['slogan'] ?? get_bloginfo('description')))),
            'footer_headline'       => (string) self::read_legacy_option('lx_footer_headline', (string) ($company['slogan'] ?? '')),
            'footer_cta_text'       => $f_cta_text,
            'footer_cta_url'        => $f_cta_url,
            'footer_cta_target'     => $f_cta_target === '_blank' ? '_blank' : '',
            'footer_address'        => (string) self::read_legacy_option('lx_footer_company_address', (string) ($company['address'] ?? '')),
            'footer_phone'          => (string) self::read_legacy_option('lx_footer_company_phone', (string) ($company['hotline'] ?? '')),
            'footer_phone_secondary'=> (string) ($company['phone_secondary'] ?? ''),
            'footer_email'          => (string) self::read_legacy_option('lx_footer_company_email', (string) ($company['email'] ?? '')),
            'footer_hours'          => (string) self::read_legacy_option('lx_footer_working_hours', (string) ($company['hours'] ?? '')),
            'footer_tax_id'         => (string) ($company['tax_id'] ?? ''),
            'footer_maps_url'       => (string) ($company['maps_url'] ?? ''),
            'footer_maps_embed'     => (string) ($company['maps_embed'] ?? ''),
            'footer_bct_url'        => (string) ($company['bct_url'] ?? ''),
            'footer_bct_badge_id'   => 0,
            'footer_bct_badge_url'  => (string) ($company['bct_badge_url'] ?? ''),
            'footer_bank_name'      => (string) ($company['bank_name'] ?? ''),
            'footer_bank_account'   => (string) ($company['bank_account'] ?? ''),
            'footer_bank_owner'     => (string) ($company['bank_owner'] ?? ''),
            'footer_bank_qr_url'    => (string) ($company['bank_qr'] ?? ''),
            'footer_facebook'       => (string) self::read_legacy_option('lx_footer_facebook', (string) ($company_socials['facebook'] ?? '')),
            'footer_zalo'           => (string) self::read_legacy_option('lx_footer_zalo', (string) ($company['zalo'] ?? '')),
            'footer_youtube'        => (string) self::read_legacy_option('lx_footer_youtube', (string) ($company_socials['youtube'] ?? '')),
            'footer_tiktok'         => (string) self::read_legacy_option('lx_footer_tiktok', (string) ($company_socials['tiktok'] ?? '')),
            'footer_instagram'      => (string) ($company_socials['instagram'] ?? ''),
            'footer_linkedin'       => (string) ($company_socials['linkedin'] ?? ''),
            'footer_messenger'      => (string) ($company_socials['messenger'] ?? ''),
            'footer_telegram'       => (string) ($company_socials['telegram'] ?? ''),
            'footer_threads'        => (string) ($company_socials['threads'] ?? ''),
            'footer_copyright'      => (string) self::read_legacy_option('lx_footer_copyright', '&copy; ' . date('Y') . ' ' . $site_name . '. All rights reserved.'),
            'footer_columns'        => $default_cols,
            'footer_branches'       => !empty($company['branches']) && is_array($company['branches']) ? array_values($company['branches']) : [],
        ];
    }

    /**
     * Lấy cấu hình Header & Footer đã merge mặc định.
     *
     * @return array
     */
    public static function get_settings()
    {
        $defaults = self::get_defaults();
        $saved    = get_option(self::OPTION_KEY, []);
        if (!is_array($saved) || empty($saved)) {
            return $defaults;
        }
        return self::sanitize_settings(array_merge($defaults, $saved));
    }

    /**
     * Lưu cấu hình Header & Footer đã được sanitize chặt chẽ.
     *
     * @param array $raw
     * @return array
     */
    public static function save_settings(array $raw)
    {
        $clean = self::sanitize_settings($raw);
        update_option(self::OPTION_KEY, $clean, false);
        return $clean;
    }

    /**
     * Sanitize URL an toàn cho link menu/footer (hỗ trợ #anchor, /path, http(s), tel:, mailto:).
     *
     * @param mixed $raw
     * @return string
     */
    public static function sanitize_link_url($raw)
    {
        $url = trim((string) $raw);
        if ($url === '') {
            return '';
        }
        if (strpos($url, '#') === 0) {
            return '#' . preg_replace('/[^a-zA-Z0-9_-]/', '', substr($url, 1));
        }
        if (strpos($url, '/') === 0 && strpos($url, '//') !== 0) {
            return sanitize_text_field($url);
        }
        if (preg_match('/^(tel|mailto):/i', $url)) {
            return sanitize_text_field($url);
        }
        return esc_url_raw($url, ['http', 'https']);
    }

    /**
     * Chuẩn hóa Zalo URL từ số điện thoại hoặc đường dẫn.
     *
     * @param string $raw
     * @return string
     */
    public static function format_zalo_url($raw)
    {
        $val = trim((string) $raw);
        if ($val === '') {
            return '';
        }
        if (function_exists('lx_format_zalo_url')) {
            return (string) lx_format_zalo_url($val);
        }
        if (preg_match('/^https?:\/\//i', $val)) {
            return esc_url_raw($val, ['http', 'https']);
        }
        $digits = preg_replace('/[^0-9]/', '', $val);
        return $digits !== '' ? 'https://zalo.me/' . $digits : '';
    }

    /**
     * Trích xuất src an toàn từ URL hoặc mã `<iframe src="...">` Google Maps.
     *
     * @param string $raw
     * @return string
     */
    public static function extract_iframe_src($raw)
    {
        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return '';
        }
        if (function_exists('lx_flex_extract_iframe_src')) {
            return (string) lx_flex_extract_iframe_src($trimmed);
        }
        $candidate = '';
        if (preg_match('/^https?:\/\/\S+$/i', $trimmed)) {
            $candidate = $trimmed;
        } elseif (preg_match('/<iframe[^>]+src\s*=\s*["\']([^"\']+)["\']/i', $trimmed, $m)) {
            $candidate = trim($m[1]);
        }
        if ($candidate === '') {
            return '';
        }
        $clean = esc_url_raw($candidate, ['https', 'http']);
        return $clean;
    }

    /**
     * Sanitize toàn bộ settings Header & Footer.
     *
     * @param array $raw
     * @return array
     */
    public static function sanitize_settings(array $raw)
    {
        $header_styles = self::get_header_styles();
        $footer_styles = self::get_footer_styles();

        $h_style = isset($raw['header_style']) ? sanitize_key((string) $raw['header_style']) : 'style-1';
        if (!isset($header_styles[$h_style])) {
            $h_style = 'style-1';
        }
        $f_style = isset($raw['footer_style']) ? sanitize_key((string) $raw['footer_style']) : 'style-1';
        if (!isset($footer_styles[$f_style])) {
            $f_style = 'style-1';
        }

        $logo_h = isset($raw['header_logo_height']) ? (int) $raw['header_logo_height'] : 44;
        $logo_h = max(24, min(96, $logo_h));

        // 2 cột liên kết Footer (tối đa 2 cột, mỗi cột tối đa 10 link)
        $cols = [];
        if (isset($raw['footer_columns']) && is_array($raw['footer_columns'])) {
            foreach (array_slice($raw['footer_columns'], 0, 2) as $col) {
                if (!is_array($col)) {
                    continue;
                }
                $c_title = sanitize_text_field((string) ($col['title'] ?? ''));
                $c_links = [];
                if (!empty($col['links']) && is_array($col['links'])) {
                    foreach (array_slice($col['links'], 0, 10) as $lnk) {
                        if (!is_array($lnk)) {
                            continue;
                        }
                        $lt = sanitize_text_field((string) ($lnk['title'] ?? ''));
                        $lu = self::sanitize_link_url($lnk['url'] ?? '');
                        $lg = (!empty($lnk['target']) && $lnk['target'] === '_blank') ? '_blank' : '';
                        if ($lt === '' && $lu === '') {
                            continue;
                        }
                        $c_links[] = [
                            'title'  => $lt,
                            'url'    => $lu !== '' ? $lu : '#',
                            'target' => $lg,
                        ];
                    }
                }
                $cols[] = [
                    'title' => $c_title,
                    'links' => $c_links,
                ];
            }
        }
        while (count($cols) < 2) {
            $cols[] = ['title' => '', 'links' => []];
        }

        // Branches (giữ cho Style 6)
        $branches = [];
        if (isset($raw['footer_branches']) && is_array($raw['footer_branches'])) {
            foreach (array_slice($raw['footer_branches'], 0, 12) as $br) {
                if (!is_array($br)) {
                    continue;
                }
                $bn = sanitize_text_field((string) ($br['branch_name'] ?? ($br['name'] ?? '')));
                $ba = sanitize_text_field((string) ($br['branch_address'] ?? ($br['address'] ?? '')));
                $bp = sanitize_text_field((string) ($br['branch_phone'] ?? ($br['phone'] ?? '')));
                $bm = self::sanitize_link_url($br['branch_map_url'] ?? ($br['map_url'] ?? ''));
                if ($bn === '' && $ba === '') {
                    continue;
                }
                $branches[] = [
                    'branch_name'    => $bn,
                    'branch_address' => $ba,
                    'branch_phone'   => $bp,
                    'branch_map_url' => $bm,
                ];
            }
        }

        $safe_text_area = function ($val) {
            return wp_kses((string) $val, [
                'a'      => ['href' => true, 'target' => true, 'rel' => true],
                'strong' => [],
                'b'      => [],
                'em'     => [],
                'br'     => [],
                'span'   => [],
            ]);
        };

        $maps_embed_src = self::extract_iframe_src((string) ($raw['footer_maps_embed'] ?? ''));

        return [
            'canvas_enabled'         => !array_key_exists('canvas_enabled', $raw) || !empty($raw['canvas_enabled']),
            'global_replace'         => !empty($raw['global_replace']),

            // Header
            'header_style'           => $h_style,
            'header_menu_id'         => isset($raw['header_menu_id']) ? absint($raw['header_menu_id']) : 0,
            'header_logo_id'         => isset($raw['header_logo_id']) ? absint($raw['header_logo_id']) : 0,
            'header_logo_url'        => esc_url_raw((string) ($raw['header_logo_url'] ?? ''), ['http', 'https']),
            'header_logo_height'     => $logo_h,
            'header_sticky'          => !array_key_exists('header_sticky', $raw) || !empty($raw['header_sticky']),
            'header_hotline_label'   => sanitize_text_field((string) ($raw['header_hotline_label'] ?? '')),
            'header_hotline'         => sanitize_text_field((string) ($raw['header_hotline'] ?? '')),
            'header_cta_text'        => sanitize_text_field((string) ($raw['header_cta_text'] ?? '')),
            'header_cta_url'         => self::sanitize_link_url($raw['header_cta_url'] ?? ''),
            'header_cta_target'      => (!empty($raw['header_cta_target']) && $raw['header_cta_target'] === '_blank') ? '_blank' : '',
            'header_show_woo'        => !array_key_exists('header_show_woo', $raw) || !empty($raw['header_show_woo']),

            // Footer
            'footer_style'           => $f_style,
            'footer_show_map'        => !empty($raw['footer_show_map']),
            'footer_logo_id'         => isset($raw['footer_logo_id']) ? absint($raw['footer_logo_id']) : 0,
            'footer_logo_url'        => esc_url_raw((string) ($raw['footer_logo_url'] ?? ''), ['http', 'https']),
            'footer_company_name'    => sanitize_text_field((string) ($raw['footer_company_name'] ?? '')),
            'footer_legal_name'      => sanitize_text_field((string) ($raw['footer_legal_name'] ?? '')),
            'footer_about_desc'      => $safe_text_area($raw['footer_about_desc'] ?? ''),
            'footer_headline'        => sanitize_text_field((string) ($raw['footer_headline'] ?? '')),
            'footer_cta_text'        => sanitize_text_field((string) ($raw['footer_cta_text'] ?? '')),
            'footer_cta_url'         => self::sanitize_link_url($raw['footer_cta_url'] ?? ''),
            'footer_cta_target'      => (!empty($raw['footer_cta_target']) && $raw['footer_cta_target'] === '_blank') ? '_blank' : '',
            'footer_address'         => sanitize_text_field((string) ($raw['footer_address'] ?? '')),
            'footer_phone'           => sanitize_text_field((string) ($raw['footer_phone'] ?? '')),
            'footer_phone_secondary' => sanitize_text_field((string) ($raw['footer_phone_secondary'] ?? '')),
            'footer_email'           => sanitize_email((string) ($raw['footer_email'] ?? '')),
            'footer_hours'           => sanitize_text_field((string) ($raw['footer_hours'] ?? '')),
            'footer_tax_id'          => sanitize_text_field((string) ($raw['footer_tax_id'] ?? '')),
            'footer_maps_url'        => esc_url_raw((string) ($raw['footer_maps_url'] ?? ''), ['http', 'https']),
            'footer_maps_embed'      => $maps_embed_src,
            'footer_bct_url'         => esc_url_raw((string) ($raw['footer_bct_url'] ?? ''), ['http', 'https']),
            'footer_bct_badge_id'    => isset($raw['footer_bct_badge_id']) ? absint($raw['footer_bct_badge_id']) : 0,
            'footer_bct_badge_url'   => esc_url_raw((string) ($raw['footer_bct_badge_url'] ?? ''), ['http', 'https']),
            'footer_bank_name'       => sanitize_text_field((string) ($raw['footer_bank_name'] ?? '')),
            'footer_bank_account'    => sanitize_text_field((string) ($raw['footer_bank_account'] ?? '')),
            'footer_bank_owner'      => sanitize_text_field((string) ($raw['footer_bank_owner'] ?? '')),
            'footer_bank_qr_url'     => esc_url_raw((string) ($raw['footer_bank_qr_url'] ?? ''), ['http', 'https']),
            'footer_facebook'        => esc_url_raw((string) ($raw['footer_facebook'] ?? ''), ['http', 'https']),
            'footer_zalo'            => sanitize_text_field((string) ($raw['footer_zalo'] ?? '')),
            'footer_youtube'         => esc_url_raw((string) ($raw['footer_youtube'] ?? ''), ['http', 'https']),
            'footer_tiktok'          => esc_url_raw((string) ($raw['footer_tiktok'] ?? ''), ['http', 'https']),
            'footer_instagram'       => esc_url_raw((string) ($raw['footer_instagram'] ?? ''), ['http', 'https']),
            'footer_linkedin'        => esc_url_raw((string) ($raw['footer_linkedin'] ?? ''), ['http', 'https']),
            'footer_messenger'       => esc_url_raw((string) ($raw['footer_messenger'] ?? ''), ['http', 'https']),
            'footer_telegram'        => esc_url_raw((string) ($raw['footer_telegram'] ?? ''), ['http', 'https']),
            'footer_threads'         => esc_url_raw((string) ($raw['footer_threads'] ?? ''), ['http', 'https']),
            'footer_copyright'       => $safe_text_area($raw['footer_copyright'] ?? ''),
            'footer_columns'         => $cols,
            'footer_branches'        => $branches,
        ];
    }

    /**
     * Có nên dùng LX Header/Footer thay cho get_header()/get_footer() ở trang Canvas không.
     *
     * @return bool
     */
    public static function should_render_on_canvas()
    {
        $s = self::get_settings();
        return !empty($s['canvas_enabled']);
    }

    /**
     * Kiểm tra chế độ ghi đè Header/Footer toàn site (trừ Canvas vì Canvas render trực tiếp).
     *
     * @return bool
     */
    public static function is_global_replace_active()
    {
        if (is_admin()) {
            return false;
        }
        $s = self::get_settings();
        if (empty($s['global_replace'])) {
            return false;
        }
        if (class_exists('LX_PB_Renderer') && LX_PB_Renderer::is_preview_mode()) {
            return false;
        }
        $page_id = class_exists('LX_PB_Renderer') ? LX_PB_Renderer::get_active_frontend_page_id() : 0;
        if ($page_id > 0 && !empty($s['canvas_enabled'])) {
            return false;
        }
        return true;
    }

    /**
     * Nạp CSS/JS cần thiết cho Header & Footer (tự động tránh nạp trùng).
     *
     * @param bool $force
     * @return void
     */
    public static function enqueue_assets($force = false)
    {
        if (self::$assets_enqueued && !$force) {
            return;
        }
        self::$assets_enqueued = true;

        if (!wp_style_is('font-awesome', 'enqueued') && !wp_style_is('fontawesome', 'enqueued') && !wp_style_is('lx-fa6', 'enqueued')) {
            wp_enqueue_style(
                'lx-pb-fa6',
                'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css',
                [],
                '6.4.2'
            );
        }

        $deps = [];
        $tokens_path = LX_KIT_PRO_PATH . 'assets/css/lx-page-builder-tokens.css';
        if (file_exists($tokens_path)) {
            wp_enqueue_style(
                'lx-pb-tokens',
                LX_KIT_PRO_URL . 'assets/css/lx-page-builder-tokens.css',
                [],
                (string) filemtime($tokens_path)
            );
            $deps[] = 'lx-pb-tokens';
        }

        $css_path = LX_KIT_PRO_PATH . 'assets/css/lx-pb-header-footer.css';
        if (file_exists($css_path)) {
            wp_enqueue_style(
                'lx-pb-hf-style',
                LX_KIT_PRO_URL . 'assets/css/lx-pb-header-footer.css',
                $deps,
                (string) filemtime($css_path)
            );
        }

        $js_path = LX_KIT_PRO_PATH . 'assets/js/lx-pb-header-footer.js';
        if (file_exists($js_path)) {
            wp_enqueue_script(
                'lx-pb-hf-script',
                LX_KIT_PRO_URL . 'assets/js/lx-pb-header-footer.js',
                [],
                (string) filemtime($js_path),
                true
            );
        }
    }

    public static function maybe_enqueue_global_assets()
    {
        if (self::is_global_replace_active()) {
            self::enqueue_assets();
        }
    }

    public static function filter_body_class($classes)
    {
        if (self::is_global_replace_active()) {
            $classes[] = 'lx-hf-global-replace';
        }
        return $classes;
    }

    public static function maybe_render_global_header()
    {
        if (self::$global_header_rendered || !self::is_global_replace_active()) {
            return;
        }
        self::$global_header_rendered = true;
        echo self::render_header();
    }

    public static function maybe_render_global_footer()
    {
        if (self::$global_footer_rendered || !self::is_global_replace_active()) {
            return;
        }
        self::$global_footer_rendered = true;
        echo self::render_footer();
    }

    /**
     * Render HTML Header (tự động nạp assets).
     *
     * @param array $overrides
     * @return string
     */
    public static function render_header(array $overrides = [])
    {
        self::enqueue_assets();
        $hf_settings = array_merge(self::get_settings(), $overrides);
        $valid_styles = array_keys(self::get_header_styles());
        if (isset($_GET['lx_header_style'])) {
            $qs = sanitize_key(wp_unslash((string) $_GET['lx_header_style']));
            if (in_array($qs, $valid_styles, true)) {
                $hf_settings['header_style'] = $qs;
            }
        }
        if (!in_array($hf_settings['header_style'], $valid_styles, true)) {
            $hf_settings['header_style'] = 'style-1';
        }

        $tpl = LX_PB_DIR . 'templates/header.php';
        if (!file_exists($tpl)) {
            return '';
        }
        ob_start();
        include $tpl;
        return (string) ob_get_clean();
    }

    /**
     * Render HTML Footer (tự động nạp assets).
     *
     * @param array $overrides
     * @return string
     */
    public static function render_footer(array $overrides = [])
    {
        self::enqueue_assets();
        $hf_settings = array_merge(self::get_settings(), $overrides);
        $valid_styles = array_keys(self::get_footer_styles());
        if (isset($_GET['lx_footer_style'])) {
            $qs = sanitize_key(wp_unslash((string) $_GET['lx_footer_style']));
            if (in_array($qs, $valid_styles, true)) {
                $hf_settings['footer_style'] = $qs;
            }
        }
        if (isset($_GET['lx_footer_map'])) {
            $hf_settings['footer_show_map'] = ($_GET['lx_footer_map'] === '1');
        }
        if (!in_array($hf_settings['footer_style'], $valid_styles, true)) {
            $hf_settings['footer_style'] = 'style-1';
        }

        $tpl = LX_PB_DIR . 'templates/footer.php';
        if (!file_exists($tpl)) {
            return '';
        }
        ob_start();
        include $tpl;
        return (string) ob_get_clean();
    }

    public static function shortcode_header($atts = [])
    {
        $atts = shortcode_atts(['style' => ''], is_array($atts) ? $atts : []);
        $ov   = $atts['style'] !== '' ? ['header_style' => sanitize_key($atts['style'])] : [];
        return self::render_header($ov);
    }

    public static function shortcode_footer($atts = [])
    {
        $atts = shortcode_atts(['style' => ''], is_array($atts) ? $atts : []);
        $ov   = $atts['style'] !== '' ? ['footer_style' => sanitize_key($atts['style'])] : [];
        return self::render_footer($ov);
    }
}

if (!function_exists('lx_kit_render_header')) {
    /**
     * Helper công khai render Header LX Kit Pro cho mọi theme.
     *
     * @param array $overrides
     * @return void
     */
    function lx_kit_render_header(array $overrides = [])
    {
        echo LX_PB_Header_Footer::render_header($overrides);
    }
}

if (!function_exists('lx_kit_render_footer')) {
    /**
     * Helper công khai render Footer LX Kit Pro cho mọi theme.
     *
     * @param array $overrides
     * @return void
     */
    function lx_kit_render_footer(array $overrides = [])
    {
        echo LX_PB_Header_Footer::render_footer($overrides);
    }
}
