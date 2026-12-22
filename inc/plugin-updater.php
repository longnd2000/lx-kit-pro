<?php
/**
 * LX Kit Pro — Self Auto-Updater (GitHub Releases & Custom JSON Manifest)
 *
 * Tự động kiểm tra và cập nhật plugin LX Kit Pro trên tất cả website khách hàng
 * qua WordPress Update API, kèm Cron cập nhật ngầm và giao diện quản lý riêng.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

class LX_Kit_Pro_Updater
{
    const DEFAULT_GITHUB_REPO = 'longnd2000/lx-kit-pro';
    const OPTION_SETTINGS     = 'lx_kit_pro_updater_settings';
    const OPTION_STATUS       = 'lx_kit_pro_updater_status';
    const TRANSIENT_CACHE     = 'lx_kit_pro_remote_release_cache';
    const TRANSIENT_LOCK      = 'lx_kit_pro_self_updating_lock';
    const CRON_HOOK           = 'lx_kit_pro_auto_update_cron';
    const MENU_SLUG           = 'lx-kit-pro-updater';
    const CACHE_TTL           = 21600; // 6 hours in seconds

    /**
     * @var self|null
     */
    private static $instance = null;

    /**
     * @var bool Flag nội bộ đánh dấu đang tự cập nhật LX Kit Pro để bỏ qua DISALLOW_FILE_MODS có kiểm soát.
     */
    private static $is_updating_self = false;

    /**
     * @var string|null
     */
    private $current_version = null;

    /**
     * Khởi tạo singleton.
     *
     * @return self
     */
    public static function get_instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        // WordPress core update integration
        add_filter('pre_set_site_transient_update_plugins', [$this, 'inject_update']);
        add_filter('site_transient_update_plugins', [$this, 'ensure_cached_update'], 20);
        add_filter('plugins_api', [$this, 'filter_plugin_info'], 20, 3);
        add_filter('auto_update_plugin', [$this, 'filter_auto_update'], 20, 2);
        add_filter('upgrader_pre_download', [$this, 'handle_private_github_download'], 10, 3);
        add_filter('upgrader_source_selection', [$this, 'fix_source_directory'], 10, 4);
        add_action('upgrader_process_complete', [$this, 'on_upgrade_complete'], 10, 2);

        // Allow self-update even when DISALLOW_FILE_MODS is active in LX Security
        add_filter('file_mod_allowed', [$this, 'allow_self_update_file_mods'], 20, 2);
        add_filter('map_meta_cap', [$this, 'allow_self_update_caps'], 100, 4);

        // Scheduled background auto-update
        add_action('init', [$this, 'ensure_cron_scheduled']);
        add_action(self::CRON_HOOK, [$this, 'run_scheduled_auto_update']);

        // Admin UI, notices & AJAX
        add_action('admin_menu', [$this, 'register_admin_submenu'], 60);
        add_action('admin_init', [$this, 'handle_admin_actions']);
        add_action('admin_notices', [$this, 'render_update_admin_notice']);
        add_filter('plugin_action_links_' . $this->get_plugin_basename(), [$this, 'add_plugin_action_links'], 20);
        add_action('wp_ajax_lx_kit_pro_check_update', [$this, 'ajax_check_update']);
        add_action('wp_ajax_lx_kit_pro_run_update', [$this, 'ajax_run_update']);
    }

    /**
     * Lấy basename của plugin (ví dụ: lx-kit-pro/lx-kit-pro.php).
     *
     * @return string
     */
    public function get_plugin_basename()
    {
        return defined('LX_KIT_PRO_BASENAME') ? LX_KIT_PRO_BASENAME : plugin_basename(dirname(__DIR__) . '/lx-kit-pro.php');
    }

    /**
     * Lấy thư mục / slug của plugin (ví dụ: lx-kit-pro).
     *
     * @return string
     */
    public function get_plugin_slug()
    {
        $dir = dirname($this->get_plugin_basename());
        return ($dir && $dir !== '.') ? $dir : 'lx-kit-pro';
    }

    /**
     * Lấy đường dẫn file chính của plugin.
     *
     * @return string
     */
    public function get_plugin_file()
    {
        return defined('LX_KIT_PRO_FILE') ? LX_KIT_PRO_FILE : dirname(__DIR__) . '/lx-kit-pro.php';
    }

    /**
     * Lấy phiên bản đang cài đặt từ plugin header (luôn đồng bộ với màn hình Plugins).
     *
     * @return string
     */
    public function get_current_version()
    {
        if ($this->current_version !== null) {
            return $this->current_version;
        }

        $file = $this->get_plugin_file();
        if (file_exists($file)) {
            if (!function_exists('get_file_data')) {
                require_once ABSPATH . 'wp-includes/functions.php';
            }
            $data = get_file_data($file, ['Version' => 'Version']);
            if (!empty($data['Version'])) {
                $this->current_version = $this->normalize_version($data['Version']);
                return $this->current_version;
            }
        }

        $this->current_version = defined('LX_KIT_PRO_VERSION') ? $this->normalize_version(LX_KIT_PRO_VERSION) : '1.0.0';
        return $this->current_version;
    }

    /**
     * Chuẩn hóa chuỗi phiên bản (bỏ tiền tố v/V).
     *
     * @param string $version
     * @return string
     */
    public function normalize_version($version)
    {
        return ltrim(trim((string) $version), "vV \t\n\r\0\x0B");
    }

    /**
     * Lấy cấu hình updater hiện tại.
     *
     * @return array
     */
    public function get_config()
    {
        $saved = get_option(self::OPTION_SETTINGS, []);
        if (!is_array($saved)) {
            $saved = [];
        }

        $defaults = [
            'auto_update'  => '1',
            'source_mode'  => 'github_release', // github_release | json_manifest
            'github_repo'  => self::DEFAULT_GITHUB_REPO,
            'github_token' => '',
            'manifest_url' => '',
        ];

        $config = wp_parse_args($saved, $defaults);

        if (defined('LX_KIT_PRO_GITHUB_REPO') && is_string(LX_KIT_PRO_GITHUB_REPO) && trim(LX_KIT_PRO_GITHUB_REPO) !== '') {
            $config['github_repo'] = trim(LX_KIT_PRO_GITHUB_REPO);
        }

        if (defined('LX_KIT_PRO_GITHUB_TOKEN') && is_string(LX_KIT_PRO_GITHUB_TOKEN) && trim(LX_KIT_PRO_GITHUB_TOKEN) !== '') {
            $config['github_token'] = trim(LX_KIT_PRO_GITHUB_TOKEN);
            $config['token_from_constant'] = true;
        } else {
            $config['token_from_constant'] = false;
        }

        if (defined('LX_KIT_PRO_UPDATE_MANIFEST_URL') && is_string(LX_KIT_PRO_UPDATE_MANIFEST_URL) && trim(LX_KIT_PRO_UPDATE_MANIFEST_URL) !== '') {
            $config['manifest_url'] = trim(LX_KIT_PRO_UPDATE_MANIFEST_URL);
            $config['source_mode']  = 'json_manifest';
        }

        $config['github_repo'] = $this->sanitize_github_repo($config['github_repo']);
        if ($config['github_repo'] === '') {
            $config['github_repo'] = self::DEFAULT_GITHUB_REPO;
        }

        $config['auto_update'] = ($config['auto_update'] === '0' || $config['auto_update'] === false || $config['auto_update'] === 0) ? '0' : '1';
        $config['source_mode'] = ($config['source_mode'] === 'json_manifest') ? 'json_manifest' : 'github_release';

        return apply_filters('lx_kit_pro_updater_config', $config);
    }

    /**
     * Làm sạch tên repo dạng owner/repo (hỗ trợ nhập full URL GitHub).
     *
     * @param string $repo
     * @return string
     */
    private function sanitize_github_repo($repo)
    {
        $repo = trim((string) $repo);
        if (preg_match('#github\.com/([^/]+/[^/]+?)(?:\.git|/.*)?$#i', $repo, $m)) {
            $repo = $m[1];
        }
        $repo = trim($repo, "/ \t\n\r");
        if (!preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $repo)) {
            return '';
        }
        return $repo;
    }

    /**
     * Tạo headers HTTP phù hợp khi gọi GitHub hoặc server update.
     *
     * @param string $token
     * @param string $accept
     * @return array
     */
    private function build_http_headers($token = '', $accept = 'application/json')
    {
        $headers = [
            'User-Agent' => 'LX-Kit-Pro-Updater/' . $this->get_current_version() . '; ' . home_url('/'),
            'Accept'     => $accept,
        ];
        if ($token !== '') {
            $headers['Authorization'] = 'Bearer ' . $token;
        }
        return $headers;
    }

    /**
     * Lấy thông tin bản phát hành mới nhất từ nguồn đã cấu hình (có cache 6 giờ).
     *
     * @param bool $force Bỏ qua cache để kiểm tra ngay.
     * @return array|WP_Error
     */
    public function get_remote_release($force = false)
    {
        $config    = $this->get_config();
        $cache_key = self::TRANSIENT_CACHE . '_' . md5($config['source_mode'] . '|' . $config['github_repo'] . '|' . $config['manifest_url']);

        if (!$force) {
            $cached = get_transient($cache_key);
            if (is_array($cached) && !empty($cached['version']) && !empty($cached['download_url'])) {
                return $cached;
            }
        }

        if ($config['source_mode'] === 'json_manifest') {
            $release = $this->fetch_from_json_manifest($config);
        } else {
            $release = $this->fetch_from_github_release($config);
        }

        $status = get_option(self::OPTION_STATUS, []);
        if (!is_array($status)) {
            $status = [];
        }
        $status['last_checked_at'] = current_time('mysql');

        if (is_wp_error($release)) {
            $status['last_check_error'] = $release->get_error_message();
            update_option(self::OPTION_STATUS, $status, false);
            return $release;
        }

        $status['last_check_error']   = '';
        $status['latest_version']     = $release['version'];
        $status['latest_published']   = $release['last_updated'];
        update_option(self::OPTION_STATUS, $status, false);

        set_transient($cache_key, $release, self::CACHE_TTL);
        return $release;
    }

    /**
     * Đọc cache mà KHÔNG gọi HTTP (an toàn cho site_transient_update_plugins).
     *
     * @return array|null
     */
    private function get_cached_release_only()
    {
        $config    = $this->get_config();
        $cache_key = self::TRANSIENT_CACHE . '_' . md5($config['source_mode'] . '|' . $config['github_repo'] . '|' . $config['manifest_url']);
        $cached    = get_transient($cache_key);
        return (is_array($cached) && !empty($cached['version']) && !empty($cached['download_url'])) ? $cached : null;
    }

    /**
     * Xóa toàn bộ cache bản phát hành từ xa.
     */
    public function clear_release_cache()
    {
        global $wpdb;
        if (isset($wpdb)) {
            $like = $wpdb->esc_like('_transient_' . self::TRANSIENT_CACHE) . '%';
            $like_timeout = $wpdb->esc_like('_transient_timeout_' . self::TRANSIENT_CACHE) . '%';
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                $like,
                $like_timeout
            ));
        }
        wp_clean_plugins_cache(true);
    }

    /**
     * Lấy thông tin từ GitHub Releases API (kèm fallback qua HTML redirect nếu API bị rate limit).
     *
     * @param array $config
     * @return array|WP_Error
     */
    private function fetch_from_github_release($config)
    {
        $repo    = $config['github_repo'];
        $token   = isset($config['github_token']) ? (string) $config['github_token'] : '';
        $api_url = 'https://api.github.com/repos/' . $repo . '/releases/latest';

        $response = wp_remote_get($api_url, [
            'timeout' => 15,
            'headers' => $this->build_http_headers($token, 'application/vnd.github+json'),
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('lx_updater_http_error', sprintf(__('Không thể kết nối GitHub: %s', 'lx-landing'), $response->get_error_message()));
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $raw  = wp_remote_retrieve_body($response);

        // Nếu bị GitHub API rate-limit (403/429) trên repo public -> fallback sang redirect releases/latest (không giới hạn API)
        if (in_array($code, [403, 429], true) && $token === '') {
            $fallback = $this->fetch_github_release_via_redirect($repo);
            if (!is_wp_error($fallback)) {
                return $fallback;
            }
        }

        if ($code === 404) {
            return new WP_Error('lx_updater_no_release', __('Repository chưa có GitHub Release nào hoặc repo đang để Private chưa nhập Token.', 'lx-landing'));
        }

        if ($code !== 200) {
            $err_json = json_decode($raw, true);
            $msg = is_array($err_json) && !empty($err_json['message']) ? $err_json['message'] : ('HTTP ' . $code);
            return new WP_Error('lx_updater_api_error', sprintf(__('Lỗi GitHub API (%s)', 'lx-landing'), $msg));
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['tag_name'])) {
            return new WP_Error('lx_updater_invalid_response', __('Phản hồi GitHub Release không hợp lệ.', 'lx-landing'));
        }

        $version = $this->normalize_version($data['tag_name']);
        if ($version === '') {
            return new WP_Error('lx_updater_invalid_version', __('Tag của Release không chứa số phiên bản hợp lệ.', 'lx-landing'));
        }

        $download_url = '';
        if (!empty($data['assets']) && is_array($data['assets'])) {
            foreach ($data['assets'] as $asset) {
                $asset_name = isset($asset['name']) ? strtolower((string) $asset['name']) : '';
                if (substr($asset_name, -4) !== '.zip') {
                    continue;
                }
                if ($token !== '' && !empty($asset['url'])) {
                    $download_url = (string) $asset['url'];
                } elseif (!empty($asset['browser_download_url'])) {
                    $download_url = (string) $asset['browser_download_url'];
                }
                if (strpos($asset_name, 'lx-kit-pro') !== false) {
                    break;
                }
            }
        }

        if ($download_url === '' && !empty($data['zipball_url'])) {
            $download_url = (string) $data['zipball_url'];
        }

        if ($download_url === '') {
            return new WP_Error('lx_updater_no_package', __('Không tìm thấy gói ZIP tải về trong GitHub Release.', 'lx-landing'));
        }

        $changelog_md = !empty($data['body']) ? (string) $data['body'] : '';
        $published_at = !empty($data['published_at']) ? gmdate('Y-m-d H:i:s', strtotime($data['published_at'])) : '';

        return [
            'version'          => $version,
            'download_url'     => $download_url,
            'homepage'         => !empty($data['html_url']) ? (string) $data['html_url'] : 'https://github.com/' . $repo,
            'requires'         => '6.0',
            'tested'           => get_bloginfo('version'),
            'requires_php'     => '7.4',
            'last_updated'     => $published_at,
            'description_html' => '<p>' . esc_html__('Bộ công cụ hỗ trợ & mở rộng toàn diện cho WordPress & WooCommerce (LX Kit Pro).', 'lx-landing') . '</p>',
            'changelog_html'   => $this->format_markdown_changelog($changelog_md, $version),
            'source'           => 'github_release',
        ];
    }

    /**
     * Fallback đọc tag mới nhất qua HTTP 302 redirect của GitHub Releases (không tốn API quota).
     *
     * @param string $repo
     * @return array|WP_Error
     */
    private function fetch_github_release_via_redirect($repo)
    {
        $url = 'https://github.com/' . $repo . '/releases/latest';
        $res = wp_remote_get($url, [
            'timeout'     => 15,
            'redirection' => 0,
            'headers'     => $this->build_http_headers('', 'text/html'),
        ]);

        if (is_wp_error($res)) {
            return $res;
        }

        $code     = (int) wp_remote_retrieve_response_code($res);
        $location = wp_remote_retrieve_header($res, 'location');

        if (!in_array($code, [301, 302], true) || !is_string($location)) {
            return new WP_Error('lx_updater_redirect_fail', __('Không thể đọc release mới nhất qua redirect.', 'lx-landing'));
        }

        if (!preg_match('#/releases/tag/([^/?\#]+)#', $location, $m)) {
            return new WP_Error('lx_updater_redirect_parse_fail', __('Không tìm thấy tag phiên bản từ GitHub.', 'lx-landing'));
        }

        $tag     = rawurldecode($m[1]);
        $version = $this->normalize_version($tag);
        if ($version === '') {
            return new WP_Error('lx_updater_invalid_version', __('Tag phiên bản không hợp lệ.', 'lx-landing'));
        }

        // Thử ưu tiên file release asset chuẩn lx-kit-pro.zip; nếu không tồn tại sẽ dùng archive tag zip
        $asset_url = 'https://github.com/' . $repo . '/releases/download/' . rawurlencode($tag) . '/lx-kit-pro.zip';
        $head      = wp_remote_head($asset_url, ['timeout' => 10, 'redirection' => 3]);
        $head_code = !is_wp_error($head) ? (int) wp_remote_retrieve_response_code($head) : 0;

        $download_url = ($head_code === 200)
            ? $asset_url
            : 'https://github.com/' . $repo . '/archive/refs/tags/' . rawurlencode($tag) . '.zip';

        return [
            'version'          => $version,
            'download_url'     => $download_url,
            'homepage'         => 'https://github.com/' . $repo . '/releases/tag/' . rawurlencode($tag),
            'requires'         => '6.0',
            'tested'           => get_bloginfo('version'),
            'requires_php'     => '7.4',
            'last_updated'     => '',
            'description_html' => '<p>' . esc_html__('Bộ công cụ hỗ trợ & mở rộng toàn diện cho WordPress & WooCommerce (LX Kit Pro).', 'lx-landing') . '</p>',
            'changelog_html'   => '<p>' . sprintf(esc_html__('Phiên bản %s phát hành trên GitHub Releases.', 'lx-landing'), esc_html($version)) . '</p>',
            'source'           => 'github_redirect',
        ];
    }

    /**
     * Lấy thông tin cập nhật từ URL JSON Manifest (update.json).
     *
     * @param array $config
     * @return array|WP_Error
     */
    private function fetch_from_json_manifest($config)
    {
        $url = isset($config['manifest_url']) ? trim((string) $config['manifest_url']) : '';
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return new WP_Error('lx_updater_invalid_manifest', __('URL file JSON Manifest (update.json) chưa hợp lệ.', 'lx-landing'));
        }

        $token    = isset($config['github_token']) ? (string) $config['github_token'] : '';
        $host     = strtolower((string) parse_url($url, PHP_URL_HOST));
        $use_auth = in_array($host, ['api.github.com', 'raw.githubusercontent.com', 'github.com'], true) ? $token : '';

        $response = wp_remote_get($url, [
            'timeout' => 15,
            'headers' => $this->build_http_headers($use_auth, 'application/json'),
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('lx_updater_http_error', sprintf(__('Không thể tải Manifest JSON: %s', 'lx-landing'), $response->get_error_message()));
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            return new WP_Error('lx_updater_manifest_http', sprintf(__('Manifest JSON trả về HTTP %d.', 'lx-landing'), $code));
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($data) || empty($data['version']) || empty($data['download_url'])) {
            return new WP_Error('lx_updater_manifest_invalid', __('File update.json thiếu trường version hoặc download_url.', 'lx-landing'));
        }

        $version      = $this->normalize_version($data['version']);
        $download_url = esc_url_raw((string) $data['download_url']);
        if ($download_url === '') {
            return new WP_Error('lx_updater_manifest_url', __('download_url trong update.json không hợp lệ.', 'lx-landing'));
        }

        $sections    = isset($data['sections']) && is_array($data['sections']) ? $data['sections'] : [];
        $description = !empty($sections['description'])
            ? wp_kses_post((string) $sections['description'])
            : '<p>' . esc_html__('Bộ công cụ hỗ trợ & mở rộng toàn diện cho WordPress & WooCommerce (LX Kit Pro).', 'lx-landing') . '</p>';
        $changelog   = !empty($sections['changelog'])
            ? wp_kses_post((string) $sections['changelog'])
            : $this->format_markdown_changelog((string) ($data['changelog'] ?? ''), $version);

        return [
            'version'          => $version,
            'download_url'     => $download_url,
            'homepage'         => !empty($data['homepage']) ? esc_url_raw((string) $data['homepage']) : 'https://github.com/' . $config['github_repo'],
            'requires'         => !empty($data['requires']) ? sanitize_text_field((string) $data['requires']) : '6.0',
            'tested'           => !empty($data['tested']) ? sanitize_text_field((string) $data['tested']) : get_bloginfo('version'),
            'requires_php'     => !empty($data['requires_php']) ? sanitize_text_field((string) $data['requires_php']) : '7.4',
            'last_updated'     => !empty($data['last_updated']) ? sanitize_text_field((string) $data['last_updated']) : '',
            'description_html' => $description,
            'changelog_html'   => $changelog,
            'source'           => 'json_manifest',
        ];
    }

    /**
     * Chuyển đổi Markdown release notes đơn giản sang HTML an toàn cho popup chi tiết WordPress.
     *
     * @param string $markdown
     * @param string $version
     * @return string
     */
    private function format_markdown_changelog($markdown, $version)
    {
        $markdown = trim((string) $markdown);
        if ($markdown === '') {
            return '<p>' . sprintf(esc_html__('Cập nhật phiên bản %s.', 'lx-landing'), esc_html($version)) . '</p>';
        }

        $lines = preg_split('/\r\n|\r|\n/', $markdown);
        $html  = '';
        $in_ul = false;

        foreach ($lines as $line) {
            $trim = trim($line);
            if ($trim === '') {
                if ($in_ul) {
                    $html .= '</ul>';
                    $in_ul = false;
                }
                continue;
            }

            if (preg_match('/^#{1,4}\s+(.+)$/', $trim, $m)) {
                if ($in_ul) {
                    $html .= '</ul>';
                    $in_ul = false;
                }
                $html .= '<h4>' . esc_html($m[1]) . '</h4>';
            } elseif (preg_match('/^[-*]\s+(.+)$/', $trim, $m)) {
                if (!$in_ul) {
                    $html .= '<ul>';
                    $in_ul = true;
                }
                $html .= '<li>' . esc_html($m[1]) . '</li>';
            } else {
                if ($in_ul) {
                    $html .= '</ul>';
                    $in_ul = false;
                }
                $html .= '<p>' . esc_html($trim) . '</p>';
            }
        }

        if ($in_ul) {
            $html .= '</ul>';
        }

        return $html;
    }

    /**
     * Tạo object chuẩn cho transient update_plugins của WordPress.
     *
     * @param array $release
     * @return stdClass
     */
    private function build_transient_item($release)
    {
        return (object) [
            'id'            => $this->get_plugin_basename(),
            'slug'          => $this->get_plugin_slug(),
            'plugin'        => $this->get_plugin_basename(),
            'new_version'   => $release['version'],
            'url'           => $release['homepage'],
            'package'       => $release['download_url'],
            'icons'         => [],
            'banners'       => [],
            'tested'        => $release['tested'],
            'requires_php'  => $release['requires_php'],
            'requires'      => $release['requires'],
            'compatibility' => new stdClass(),
        ];
    }

    /**
     * Filter pre_set_site_transient_update_plugins: Đưa bản cập nhật LX Kit Pro vào hệ thống update WP.
     *
     * @param mixed $transient
     * @return mixed
     */
    public function inject_update($transient)
    {
        if (!is_object($transient)) {
            $transient = new stdClass();
        }
        if (empty($transient->checked) || !is_array($transient->checked)) {
            return $transient;
        }

        $release = $this->get_remote_release(false);
        if (is_wp_error($release) || empty($release['version'])) {
            return $transient;
        }

        return $this->apply_release_to_transient($transient, $release);
    }

    /**
     * Filter site_transient_update_plugins: Bảo đảm dữ liệu từ cache luôn có mặt trên mọi trang admin.
     *
     * @param mixed $transient
     * @return mixed
     */
    public function ensure_cached_update($transient)
    {
        if (!is_object($transient)) {
            return $transient;
        }

        $basename = $this->get_plugin_basename();
        if (isset($transient->response[$basename]) || isset($transient->no_update[$basename])) {
            return $transient;
        }

        $release = $this->get_cached_release_only();
        if (!$release) {
            return $transient;
        }

        return $this->apply_release_to_transient($transient, $release);
    }

    /**
     * Gắn thông tin release vào transient->response hoặc transient->no_update.
     *
     * @param object $transient
     * @param array  $release
     * @return object
     */
    private function apply_release_to_transient($transient, $release)
    {
        $basename        = $this->get_plugin_basename();
        $current_version = $this->get_current_version();
        $item            = $this->build_transient_item($release);

        if (!isset($transient->response) || !is_array($transient->response)) {
            $transient->response = [];
        }
        if (!isset($transient->no_update) || !is_array($transient->no_update)) {
            $transient->no_update = [];
        }

        if (version_compare($release['version'], $current_version, '>')) {
            $transient->response[$basename] = $item;
            unset($transient->no_update[$basename]);
        } else {
            $transient->no_update[$basename] = $item;
            unset($transient->response[$basename]);
        }

        return $transient;
    }

    /**
     * Filter plugins_api: Hiển thị popup "Xem chi tiết phiên bản" ngay trong wp-admin/plugins.php.
     *
     * @param mixed  $result
     * @param string $action
     * @param object $args
     * @return mixed
     */
    public function filter_plugin_info($result, $action, $args)
    {
        if ($action !== 'plugin_information' || !is_object($args) || empty($args->slug)) {
            return $result;
        }

        if ($args->slug !== $this->get_plugin_slug()) {
            return $result;
        }

        $release = $this->get_remote_release(false);
        if (is_wp_error($release)) {
            return $result;
        }

        return (object) [
            'name'           => 'LX Kit Pro',
            'slug'           => $this->get_plugin_slug(),
            'version'        => $release['version'],
            'author'         => '<a href="https://github.com/longnd2000">longnd2000</a>',
            'author_profile' => 'https://github.com/longnd2000',
            'homepage'       => $release['homepage'],
            'requires'       => $release['requires'],
            'tested'         => $release['tested'],
            'requires_php'   => $release['requires_php'],
            'last_updated'   => $release['last_updated'],
            'download_link'  => $release['download_url'],
            'sections'       => [
                'description' => $release['description_html'],
                'changelog'   => $release['changelog_html'],
            ],
        ];
    }

    /**
     * Filter auto_update_plugin: Tuân theo cấu hình bật/tắt tự động cập nhật của LX Kit Pro.
     *
     * @param bool|null $update
     * @param object    $item
     * @return bool|null
     */
    public function filter_auto_update($update, $item)
    {
        $basename = $this->get_plugin_basename();
        $slug     = $this->get_plugin_slug();

        $is_self = (isset($item->plugin) && $item->plugin === $basename)
            || (isset($item->slug) && $item->slug === $slug);

        if (!$is_self) {
            return $update;
        }

        $config = $this->get_config();
        return ($config['auto_update'] === '1');
    }

    /**
     * Xử lý tải gói từ GitHub API (Private Repo Token hoặc Release Asset API URL) tránh lỗi redirect S3 400.
     *
     * @param bool|string|WP_Error $reply
     * @param string               $package
     * @param object               $upgrader
     * @return bool|string|WP_Error
     */
    public function handle_private_github_download($reply, $package, $upgrader)
    {
        if ($reply !== false || !is_string($package) || $package === '') {
            return $reply;
        }

        $config = $this->get_config();
        $token  = isset($config['github_token']) ? (string) $config['github_token'] : '';
        $host   = strtolower((string) parse_url($package, PHP_URL_HOST));

        if (!in_array($host, ['api.github.com', 'github.com', 'raw.githubusercontent.com'], true)) {
            return $reply;
        }

        // Chỉ can thiệp khi cần Auth token hoặc khi tải qua GitHub API URL (zipball / release asset API)
        $is_api_github = ($host === 'api.github.com');
        if ($token === '' && !$is_api_github) {
            return $reply;
        }

        // Xác minh đang tải gói cho LX Kit Pro (tránh can thiệp plugin khác)
        $is_our_upgrade = self::$is_updating_self;
        if (!$is_our_upgrade && is_object($upgrader) && isset($upgrader->skin->plugin) && $upgrader->skin->plugin === $this->get_plugin_basename()) {
            $is_our_upgrade = true;
        }
        if (!$is_our_upgrade) {
            $cached = $this->get_cached_release_only();
            if ($cached && isset($cached['download_url']) && $cached['download_url'] === $package) {
                $is_our_upgrade = true;
            }
        }
        if (!$is_our_upgrade) {
            return $reply;
        }

        $accept = ($is_api_github && strpos($package, '/releases/assets/') !== false)
            ? 'application/octet-stream'
            : 'application/vnd.github+json';

        // Gọi bước 1 với redirection = 0 để lấy pre-signed URL sạch từ Location (nếu GitHub trả 302)
        $res = wp_remote_get($package, [
            'timeout'     => 60,
            'redirection' => 0,
            'headers'     => $this->build_http_headers($token, $accept),
        ]);

        if (is_wp_error($res)) {
            return $res;
        }

        $code = (int) wp_remote_retrieve_response_code($res);
        if (in_array($code, [301, 302, 303, 307, 308], true)) {
            $redirect_url = wp_remote_retrieve_header($res, 'location');
            if (!is_string($redirect_url) || $redirect_url === '') {
                return new WP_Error('lx_updater_redirect_empty', __('GitHub không trả về URL tải gói hợp lệ.', 'lx-landing'));
            }
            return download_url($redirect_url);
        }

        if ($code === 200) {
            $tmp = wp_tempnam($package);
            if (!$tmp) {
                return new WP_Error('lx_updater_tmp_failed', __('Không thể tạo file tạm để tải bản cập nhật.', 'lx-landing'));
            }
            $written = file_put_contents($tmp, wp_remote_retrieve_body($res));
            if ($written === false || $written === 0) {
                @unlink($tmp);
                return new WP_Error('lx_updater_write_failed', __('Không thể ghi gói cập nhật vào file tạm.', 'lx-landing'));
            }
            return $tmp;
        }

        return new WP_Error('lx_updater_download_http', sprintf(__('Tải gói cập nhật GitHub thất bại (HTTP %d).', 'lx-landing'), $code));
    }

    /**
     * Đổi tên thư mục giải nén (vd: longnd2000-lx-kit-pro-abc123/) về đúng thư mục plugin hiện tại (lx-kit-pro/).
     *
     * @param string      $source
     * @param string      $remote_source
     * @param WP_Upgrader $upgrader
     * @param array       $hook_extra
     * @return string|WP_Error
     */
    public function fix_source_directory($source, $remote_source, $upgrader, $hook_extra)
    {
        global $wp_filesystem;

        if (is_wp_error($source) || !$wp_filesystem) {
            return $source;
        }

        $target_slug = $this->get_plugin_slug();
        $main_file   = basename($this->get_plugin_file());

        $is_target = false;
        if (isset($hook_extra['plugin']) && $hook_extra['plugin'] === $this->get_plugin_basename()) {
            $is_target = true;
        } elseif (isset($hook_extra['type'], $hook_extra['action']) && $hook_extra['type'] === 'plugin' && $hook_extra['action'] === 'install') {
            $is_target = $wp_filesystem->exists(trailingslashit($source) . $main_file);
        }

        if (!$is_target) {
            return $source;
        }

        $source_dir = trailingslashit($source);

        // Nếu zip bị bọc thêm 1 thư mục con bên trong, tự động đi vào thư mục chứa file chính
        if (!$wp_filesystem->exists($source_dir . $main_file)) {
            $entries = $wp_filesystem->dirlist($source_dir);
            $nested  = '';
            if (is_array($entries)) {
                foreach ($entries as $entry_name => $entry_info) {
                    if (isset($entry_info['type']) && $entry_info['type'] === 'd') {
                        $candidate = $source_dir . trailingslashit($entry_name);
                        if ($wp_filesystem->exists($candidate . $main_file)) {
                            $nested = $candidate;
                            break;
                        }
                    }
                }
            }
            if ($nested !== '') {
                $source_dir = $nested;
            } else {
                return new WP_Error(
                    'lx_updater_invalid_package',
                    sprintf(__('Gói cập nhật không hợp lệ: không tìm thấy file %s.', 'lx-landing'), $main_file)
                );
            }
        }

        $corrected = trailingslashit($remote_source) . trailingslashit($target_slug);
        if (untrailingslashit($source_dir) === untrailingslashit($corrected)) {
            return $source_dir;
        }

        if ($wp_filesystem->exists($corrected)) {
            $wp_filesystem->delete($corrected, true);
        }

        if (!$wp_filesystem->move($source_dir, $corrected, true)) {
            return new WP_Error(
                'lx_updater_rename_failed',
                __('Không thể chuẩn hóa tên thư mục plugin khi giải nén bản cập nhật.', 'lx-landing')
            );
        }

        return $corrected;
    }

    /**
     * Dọn cache và ghi log sau khi cập nhật hoàn tất.
     *
     * @param WP_Upgrader $upgrader
     * @param array       $options
     */
    public function on_upgrade_complete($upgrader, $options)
    {
        if (empty($options['action']) || $options['action'] !== 'update' || empty($options['type']) || $options['type'] !== 'plugin') {
            return;
        }

        $basename = $this->get_plugin_basename();
        $plugins  = !empty($options['plugins']) ? (array) $options['plugins'] : [];
        if (isset($options['plugin'])) {
            $plugins[] = $options['plugin'];
        }

        if (!in_array($basename, $plugins, true)) {
            return;
        }

        $this->current_version = null;
        $this->clear_release_cache();

        $status = get_option(self::OPTION_STATUS, []);
        if (!is_array($status)) {
            $status = [];
        }
        $status['last_updated_at']      = current_time('mysql');
        $status['last_updated_version'] = $this->get_current_version();
        $status['last_update_error']    = '';
        update_option(self::OPTION_STATUS, $status, false);
    }

    /**
     * Kiểm tra xem request hiện tại có phải thao tác cập nhật chính LX Kit Pro hay không.
     *
     * @return bool
     */
    private function is_self_update_request()
    {
        if (self::$is_updating_self) {
            return true;
        }

        if (wp_doing_ajax()) {
            $action = isset($_REQUEST['action']) ? sanitize_text_field(wp_unslash($_REQUEST['action'])) : '';
            if (in_array($action, ['lx_kit_pro_run_update', 'lx_kit_pro_check_update'], true)) {
                return true;
            }
        }

        global $pagenow;
        $is_update_php = ($pagenow === 'update.php') || (isset($_SERVER['SCRIPT_NAME']) && substr((string) $_SERVER['SCRIPT_NAME'], -10) === 'update.php');
        if ($is_update_php) {
            $update_action = isset($_REQUEST['action']) ? sanitize_text_field(wp_unslash($_REQUEST['action'])) : '';
            $plugin_param  = isset($_REQUEST['plugin']) ? sanitize_text_field(wp_unslash($_REQUEST['plugin'])) : '';
            if ($update_action === 'upgrade-plugin' && $plugin_param === $this->get_plugin_basename()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Cho phép file_mod_allowed chỉ trong phạm vi tự cập nhật LX Kit Pro (vượt qua khóa DISALLOW_FILE_MODS an toàn).
     *
     * @param bool   $allowed
     * @param string $context
     * @return bool
     */
    public function allow_self_update_file_mods($allowed, $context = '')
    {
        if ($this->is_self_update_request()) {
            return true;
        }
        return $allowed;
    }

    /**
     * Cấp quyền update_plugins cho Admin khi đang cập nhật chính LX Kit Pro qua update.php hoặc trang Updater.
     */
    public function allow_self_update_caps($caps, $cap, $user_id, $args)
    {
        if (!in_array($cap, ['update_plugins', 'activate_plugins'], true)) {
            return $caps;
        }

        if (!defined('DISALLOW_FILE_MODS') || !DISALLOW_FILE_MODS) {
            return $caps;
        }

        static $guard = false;
        if ($guard) {
            return $caps;
        }
        $guard = true;

        if ($this->is_self_update_request()) {
            $user = get_userdata($user_id);
            if ($user && !empty($user->allcaps['manage_options'])) {
                $guard = false;
                return ['exist'];
            }
        }

        $guard = false;
        return $caps;
    }

    /**
     * Đảm bảo WP-Cron tự động kiểm tra & cập nhật luôn được lên lịch.
     */
    public function ensure_cron_scheduled()
    {
        $config = $this->get_config();
        if ($config['auto_update'] !== '1') {
            $timestamp = wp_next_scheduled(self::CRON_HOOK);
            if ($timestamp) {
                wp_unschedule_event($timestamp, self::CRON_HOOK);
            }
            return;
        }

        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + 300, 'twicedaily', self::CRON_HOOK);
        }
    }

    /**
     * Cron Job chạy ngầm: Kiểm tra và tự động cập nhật LX Kit Pro nếu có bản mới.
     */
    public function run_scheduled_auto_update()
    {
        $config = $this->get_config();
        if ($config['auto_update'] !== '1') {
            return;
        }

        $release = $this->get_remote_release(true);
        if (is_wp_error($release) || empty($release['version'])) {
            return;
        }

        $current = $this->get_current_version();
        $remote  = $release['version'];
        if (!version_compare($remote, $current, '>')) {
            return;
        }

        // Chống lặp vô hạn nếu release tag trên GitHub quên tăng Version trong file lx-kit-pro.php
        $status = get_option(self::OPTION_STATUS, []);
        if (
            is_array($status)
            && !empty($status['last_attempted_remote_version'])
            && $status['last_attempted_remote_version'] === $remote
            && !empty($status['last_attempted_from_version'])
            && $status['last_attempted_from_version'] === $current
            && !empty($status['last_attempted_ts'])
            && (time() - (int) $status['last_attempted_ts']) < DAY_IN_SECONDS
        ) {
            return;
        }

        $this->execute_self_upgrade(false);
    }

    /**
     * Thực thi nâng cấp LX Kit Pro tại chỗ qua Plugin_Upgrader của WordPress.
     *
     * @param bool $force_check
     * @return array{success:bool,updated:bool,message:string,from:string,to:string}
     */
    public function execute_self_upgrade($force_check = true)
    {
        $current_version = $this->get_current_version();

        if (get_transient(self::TRANSIENT_LOCK)) {
            return [
                'success' => false,
                'updated' => false,
                'message' => __('Tiến trình cập nhật đang chạy ở luồng khác, vui lòng đợi vài giây.', 'lx-landing'),
                'from'    => $current_version,
                'to'      => $current_version,
            ];
        }

        $release = $this->get_remote_release($force_check);
        if (is_wp_error($release)) {
            return [
                'success' => false,
                'updated' => false,
                'message' => $release->get_error_message(),
                'from'    => $current_version,
                'to'      => $current_version,
            ];
        }

        $remote_version = $release['version'];
        if (!version_compare($remote_version, $current_version, '>')) {
            return [
                'success' => true,
                'updated' => false,
                'message' => sprintf(__('LX Kit Pro đang ở phiên bản mới nhất (%s).', 'lx-landing'), $current_version),
                'from'    => $current_version,
                'to'      => $current_version,
            ];
        }

        set_transient(self::TRANSIENT_LOCK, 1, 5 * MINUTE_IN_SECONDS);
        self::$is_updating_self = true;

        $attempt_status = get_option(self::OPTION_STATUS, []);
        if (!is_array($attempt_status)) {
            $attempt_status = [];
        }
        $attempt_status['last_attempted_remote_version'] = $remote_version;
        $attempt_status['last_attempted_from_version']   = $current_version;
        $attempt_status['last_attempted_ts']             = time();
        update_option(self::OPTION_STATUS, $attempt_status, false);

        try {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/misc.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

            $basename   = $this->get_plugin_basename();
            $was_active = is_plugin_active($basename);

            // Đảm bảo site_transient_update_plugins có gói mới nhất trước khi gọi Plugin_Upgrader::upgrade()
            $transient = get_site_transient('update_plugins');
            $transient = $this->apply_release_to_transient(is_object($transient) ? $transient : new stdClass(), $release);
            set_site_transient('update_plugins', $transient);

            $skin     = new Automatic_Upgrader_Skin();
            $upgrader = new Plugin_Upgrader($skin);
            $result   = $upgrader->upgrade($basename);

            if (is_wp_error($result)) {
                $err_msg = $result->get_error_message();
                $this->record_update_error($err_msg);
                return [
                    'success' => false,
                    'updated' => false,
                    'message' => $err_msg,
                    'from'    => $current_version,
                    'to'      => $remote_version,
                ];
            }

            if ($result === false) {
                $errors  = method_exists($skin, 'get_errors') ? $skin->get_errors() : null;
                $err_msg = ($errors && is_wp_error($errors) && $errors->has_errors())
                    ? $errors->get_error_message()
                    : __('Cập nhật thất bại (không thể ghi file plugin — kiểm tra quyền thư mục wp-content/plugins).', 'lx-landing');
                $this->record_update_error($err_msg);
                return [
                    'success' => false,
                    'updated' => false,
                    'message' => $err_msg,
                    'from'    => $current_version,
                    'to'      => $remote_version,
                ];
            }

            if ($was_active && !is_plugin_active($basename)) {
                activate_plugin($basename, '', false, true);
            }

            $status = get_option(self::OPTION_STATUS, []);
            if (!is_array($status)) {
                $status = [];
            }
            $status['last_updated_at']      = current_time('mysql');
            $status['last_updated_from']    = $current_version;
            $status['last_updated_version'] = $remote_version;
            $status['last_update_error']    = '';
            update_option(self::OPTION_STATUS, $status, false);

            return [
                'success' => true,
                'updated' => true,
                'message' => sprintf(__('Đã cập nhật LX Kit Pro thành công từ v%1$s lên v%2$s.', 'lx-landing'), $current_version, $remote_version),
                'from'    => $current_version,
                'to'      => $remote_version,
            ];
        } finally {
            self::$is_updating_self = false;
            delete_transient(self::TRANSIENT_LOCK);
        }
    }

    /**
     * Lưu thông báo lỗi cập nhật gần nhất.
     *
     * @param string $message
     */
    private function record_update_error($message)
    {
        $status = get_option(self::OPTION_STATUS, []);
        if (!is_array($status)) {
            $status = [];
        }
        $status['last_update_error']    = sanitize_text_field((string) $message);
        $status['last_update_error_at'] = current_time('mysql');
        update_option(self::OPTION_STATUS, $status, false);
    }

    /**
     * Thêm link nhanh ở màn hình Plugins.
     *
     * @param array $links
     * @return array
     */
    public function add_plugin_action_links($links)
    {
        $url = admin_url('admin.php?page=' . self::MENU_SLUG);
        $links[] = '<a href="' . esc_url($url) . '">' . esc_html__('Cập nhật', 'lx-landing') . '</a>';
        return $links;
    }

    /**
     * Hiển thị thông báo ở wp-admin nếu có bản cập nhật mới chưa cài.
     */
    public function render_update_admin_notice()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        if ($page === self::MENU_SLUG) {
            return;
        }

        $release = $this->get_cached_release_only();
        if (!$release || empty($release['version'])) {
            return;
        }

        $current = $this->get_current_version();
        if (!version_compare($release['version'], $current, '>')) {
            return;
        }

        $update_page_url = admin_url('admin.php?page=' . self::MENU_SLUG);
        echo '<div class="notice notice-info is-dismissible"><p>';
        echo '<strong>' . esc_html__('LX Kit Pro', 'lx-landing') . ':</strong> ';
        echo sprintf(
            esc_html__('Đã có phiên bản mới %1$s (hiện tại: %2$s).', 'lx-landing'),
            '<code>v' . esc_html($release['version']) . '</code>',
            '<code>v' . esc_html($current) . '</code>'
        );
        echo ' <a href="' . esc_url($update_page_url) . '" class="button button-primary button-small" style="margin-left:8px;">'
            . esc_html__('Xem & Cập nhật ngay', 'lx-landing') . '</a>';
        echo '</p></div>';
    }

    /**
     * Đăng ký menu con "Cập nhật Plugin" dưới LX Kit Pro.
     */
    public function register_admin_submenu()
    {
        add_submenu_page(
            'lx-kit-pro',
            __('Cập nhật LX Kit Pro', 'lx-landing'),
            __('Cập nhật Plugin', 'lx-landing'),
            'manage_options',
            self::MENU_SLUG,
            [$this, 'render_admin_page']
        );
    }

    /**
     * Xử lý lưu form cài đặt trang Cập nhật Plugin.
     */
    public function handle_admin_actions()
    {
        if (!is_admin() || !current_user_can('manage_options')) {
            return;
        }

        if (empty($_POST['lx_kit_pro_save_updater_settings'])) {
            return;
        }

        check_admin_referer('lx_kit_pro_updater_settings_nonce', '_lx_updater_nonce');

        $current = get_option(self::OPTION_SETTINGS, []);
        if (!is_array($current)) {
            $current = [];
        }

        $auto_update  = !empty($_POST['auto_update']) ? '1' : '0';
        $source_mode  = isset($_POST['source_mode']) && $_POST['source_mode'] === 'json_manifest' ? 'json_manifest' : 'github_release';
        $github_repo  = isset($_POST['github_repo']) ? $this->sanitize_github_repo(wp_unslash($_POST['github_repo'])) : '';
        $manifest_url = isset($_POST['manifest_url']) ? esc_url_raw(trim((string) wp_unslash($_POST['manifest_url']))) : '';

        if ($github_repo === '') {
            $github_repo = self::DEFAULT_GITHUB_REPO;
        }

        $github_token = isset($current['github_token']) ? (string) $current['github_token'] : '';
        if (!empty($_POST['clear_github_token'])) {
            $github_token = '';
        } elseif (isset($_POST['github_token'])) {
            $posted_token = trim((string) wp_unslash($_POST['github_token']));
            if ($posted_token !== '') {
                $github_token = sanitize_text_field($posted_token);
            }
        }

        update_option(self::OPTION_SETTINGS, [
            'auto_update'  => $auto_update,
            'source_mode'  => $source_mode,
            'github_repo'  => $github_repo,
            'github_token' => $github_token,
            'manifest_url' => $manifest_url,
        ], false);

        $this->clear_release_cache();
        $this->ensure_cron_scheduled();

        wp_safe_redirect(add_query_arg([
            'page'    => self::MENU_SLUG,
            'updated' => '1',
        ], admin_url('admin.php')));
        exit;
    }

    /**
     * AJAX: Kiểm tra phiên bản mới từ nguồn cập nhật.
     */
    public function ajax_check_update()
    {
        check_ajax_referer('lx_kit_pro_updater_ajax', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Bạn không có quyền thực hiện thao tác này.', 'lx-landing')], 403);
        }

        $this->clear_release_cache();
        $release = $this->get_remote_release(true);
        if (is_wp_error($release)) {
            wp_send_json_error(['message' => $release->get_error_message()]);
        }

        $current    = $this->get_current_version();
        $has_update = version_compare($release['version'], $current, '>');

        // Đồng bộ ngay vào transient update_plugins của WP
        $transient = get_site_transient('update_plugins');
        $transient = $this->apply_release_to_transient(is_object($transient) ? $transient : new stdClass(), $release);
        set_site_transient('update_plugins', $transient);

        wp_send_json_success([
            'current_version' => $current,
            'remote_version'  => $release['version'],
            'has_update'      => $has_update,
            'last_updated'    => $release['last_updated'],
            'changelog_html'  => $release['changelog_html'],
            'homepage'        => $release['homepage'],
            'message'         => $has_update
                ? sprintf(__('Phát hiện phiên bản mới v%s! Bạn có thể bấm cập nhật ngay.', 'lx-landing'), $release['version'])
                : sprintf(__('Bạn đang sử dụng phiên bản mới nhất (v%s).', 'lx-landing'), $current),
        ]);
    }

    /**
     * AJAX: Chạy cập nhật trực tiếp ngay lập tức.
     */
    public function ajax_run_update()
    {
        check_ajax_referer('lx_kit_pro_updater_ajax', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Bạn không có quyền cập nhật plugin.', 'lx-landing')], 403);
        }

        $result = $this->execute_self_upgrade(true);
        if (empty($result['success'])) {
            wp_send_json_error($result);
        }

        wp_send_json_success($result);
    }

    /**
     * Giao diện trang quản lý Cập nhật Plugin.
     */
    public function render_admin_page()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $config          = $this->get_config();
        $status          = get_option(self::OPTION_STATUS, []);
        $status          = is_array($status) ? $status : [];
        $current_version = $this->get_current_version();
        $cached_release  = $this->get_cached_release_only();
        $remote_version  = $cached_release['version'] ?? ($status['latest_version'] ?? '');
        $has_update      = ($remote_version !== '' && version_compare($remote_version, $current_version, '>'));
        $next_cron       = wp_next_scheduled(self::CRON_HOOK);
        $ajax_nonce      = wp_create_nonce('lx_kit_pro_updater_ajax');
        $has_saved_token = !empty($config['github_token']);
        ?>
        <div class="wrap" style="max-width: 980px;">
            <h1 style="display:flex;align-items:center;gap:10px;margin-bottom:18px;">
                <span class="dashicons dashicons-update" style="font-size:28px;width:28px;height:28px;color:#2563eb;"></span>
                <?php echo esc_html__('Cập nhật tự động LX Kit Pro', 'lx-landing'); ?>
            </h1>

            <?php if (!empty($_GET['updated'])) : ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html__('Đã lưu cấu hình cập nhật và làm mới bộ nhớ đệm.', 'lx-landing'); ?></p></div>
            <?php endif; ?>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:18px;margin-bottom:20px;">
                <!-- Card Trạng thái phiên bản -->
                <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:20px;box-shadow:0 1px 3px rgba(0,0,0,.04);">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
                        <h2 style="margin:0;font-size:16px;color:#0f172a;"><?php echo esc_html__('Trạng thái Phiên bản', 'lx-landing'); ?></h2>
                        <span id="lx-updater-badge" style="padding:4px 10px;border-radius:999px;font-size:12px;font-weight:600;<?php echo $has_update ? 'background:#fef3c7;color:#b45309;' : 'background:#dcfce7;color:#15803d;'; ?>">
                            <?php echo $has_update ? esc_html__('Có bản mới', 'lx-landing') : esc_html__('Đang mới nhất', 'lx-landing'); ?>
                        </span>
                    </div>

                    <p style="margin:6px 0;color:#334155;">
                        <?php echo esc_html__('Phiên bản hiện tại:', 'lx-landing'); ?>
                        <strong id="lx-current-version">v<?php echo esc_html($current_version); ?></strong>
                    </p>
                    <p style="margin:6px 0;color:#334155;">
                        <?php echo esc_html__('Phiên bản trên Server:', 'lx-landing'); ?>
                        <strong id="lx-remote-version"><?php echo $remote_version !== '' ? 'v' . esc_html($remote_version) : esc_html__('Chưa kiểm tra', 'lx-landing'); ?></strong>
                    </p>
                    <p style="margin:6px 0;color:#64748b;font-size:12.5px;">
                        <?php echo esc_html__('Kiểm tra gần nhất:', 'lx-landing'); ?>
                        <span><?php echo !empty($status['last_checked_at']) ? esc_html($status['last_checked_at']) : '—'; ?></span>
                    </p>
                    <p style="margin:6px 0;color:#64748b;font-size:12.5px;">
                        <?php echo esc_html__('Lịch chạy tự động tiếp theo:', 'lx-landing'); ?>
                        <span><?php echo $next_cron ? esc_html(wp_date('Y-m-d H:i:s', $next_cron)) : esc_html__('Đang tắt', 'lx-landing'); ?></span>
                    </p>
                    <?php if (!empty($status['last_updated_at'])) : ?>
                        <p style="margin:6px 0;color:#15803d;font-size:12.5px;">
                            <?php echo sprintf(esc_html__('Cập nhật tự động gần nhất: v%1$s lúc %2$s', 'lx-landing'), esc_html($status['last_updated_version'] ?? ''), esc_html($status['last_updated_at'])); ?>
                        </p>
                    <?php endif; ?>
                    <?php if (!empty($status['last_update_error'])) : ?>
                        <p style="margin:8px 0 0;color:#dc2626;font-size:12.5px;">
                            <strong><?php echo esc_html__('Lỗi cập nhật gần nhất:', 'lx-landing'); ?></strong>
                            <?php echo esc_html($status['last_update_error']); ?>
                        </p>
                    <?php endif; ?>

                    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:16px;">
                        <button type="button" id="lx-btn-check-update" class="button button-secondary">
                            <?php echo esc_html__('Kiểm tra cập nhật ngay', 'lx-landing'); ?>
                        </button>
                        <button type="button" id="lx-btn-run-update" class="button button-primary" style="<?php echo $has_update ? '' : 'display:none;'; ?>">
                            <?php echo sprintf(esc_html__('Cập nhật lên v%s', 'lx-landing'), esc_html($remote_version)); ?>
                        </button>
                        <span id="lx-updater-spinner" class="spinner" style="float:none;margin:4px 0;"></span>
                    </div>
                    <div id="lx-updater-feedback" style="margin-top:10px;font-size:13px;"></div>
                </div>

                <!-- Card Changelog -->
                <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:20px;box-shadow:0 1px 3px rgba(0,0,0,.04);">
                    <h2 style="margin:0 0 12px;font-size:16px;color:#0f172a;"><?php echo esc_html__('Chi tiết bản phát hành (Changelog)', 'lx-landing'); ?></h2>
                    <div id="lx-updater-changelog" style="font-size:13px;color:#334155;max-height:220px;overflow-y:auto;line-height:1.6;">
                        <?php
                        if (!empty($cached_release['changelog_html'])) {
                            echo wp_kses_post($cached_release['changelog_html']);
                        } else {
                            echo '<p style="color:#64748b;">' . esc_html__('Bấm "Kiểm tra cập nhật ngay" để tải ghi chú phát hành mới nhất từ server.', 'lx-landing') . '</p>';
                        }
                        ?>
                    </div>
                </div>
            </div>

            <!-- Form Cấu hình Nguồn Cập Nhật -->
            <form method="post" action="" style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:22px;box-shadow:0 1px 3px rgba(0,0,0,.04);">
                <?php wp_nonce_field('lx_kit_pro_updater_settings_nonce', '_lx_updater_nonce'); ?>
                <input type="hidden" name="lx_kit_pro_save_updater_settings" value="1" />

                <h2 style="margin-top:0;font-size:16px;color:#0f172a;"><?php echo esc_html__('Cấu hình Auto-Update cho hệ thống khách hàng', 'lx-landing'); ?></h2>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php echo esc_html__('Tự động cập nhật ngầm', 'lx-landing'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="auto_update" value="1" <?php checked($config['auto_update'], '1'); ?> />
                                <?php echo esc_html__('Tự động tải và cài đặt bản mới qua WP-Cron (mỗi 12 giờ)', 'lx-landing'); ?>
                            </label>
                            <p class="description"><?php echo esc_html__('Hoạt động cả khi bật chế độ khóa file DISALLOW_FILE_MODS trong LX Security.', 'lx-landing'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Nguồn phân phối code', 'lx-landing'); ?></th>
                        <td>
                            <select name="source_mode" id="lx-updater-source-mode">
                                <option value="github_release" <?php selected($config['source_mode'], 'github_release'); ?>><?php echo esc_html__('GitHub Releases (Khuyên dùng)', 'lx-landing'); ?></option>
                                <option value="json_manifest" <?php selected($config['source_mode'], 'json_manifest'); ?>><?php echo esc_html__('JSON Manifest URL (update.json trên server riêng / CDN)', 'lx-landing'); ?></option>
                            </select>
                        </td>
                    </tr>
                    <tr class="lx-row-github">
                        <th scope="row"><label for="lx-github-repo"><?php echo esc_html__('GitHub Repository', 'lx-landing'); ?></label></th>
                        <td>
                            <input type="text" id="lx-github-repo" name="github_repo" class="regular-text" value="<?php echo esc_attr($config['github_repo']); ?>" placeholder="longnd2000/lx-kit-pro" />
                            <p class="description"><?php echo esc_html__('Định dạng owner/repo. Khi bạn tạo Release mới trên GitHub, toàn bộ site khách hàng sẽ tự nhận bản cập nhật.', 'lx-landing'); ?></p>
                        </td>
                    </tr>
                    <tr class="lx-row-github">
                        <th scope="row"><label for="lx-github-token"><?php echo esc_html__('GitHub Token (Nếu repo Private)', 'lx-landing'); ?></label></th>
                        <td>
                            <?php if (!empty($config['token_from_constant'])) : ?>
                                <p><code>LX_KIT_PRO_GITHUB_TOKEN</code> <?php echo esc_html__('đang được khai báo trong wp-config.php.', 'lx-landing'); ?></p>
                            <?php else : ?>
                                <input type="password" id="lx-github-token" name="github_token" class="regular-text" value="" autocomplete="new-password" placeholder="<?php echo $has_saved_token ? esc_attr__('•••••••• (Đã lưu — để trống nếu giữ nguyên)', 'lx-landing') : esc_attr__('Để trống nếu repo Public', 'lx-landing'); ?>" />
                                <?php if ($has_saved_token) : ?>
                                    <label style="display:block;margin-top:6px;">
                                        <input type="checkbox" name="clear_github_token" value="1" />
                                        <?php echo esc_html__('Xóa token đã lưu', 'lx-landing'); ?>
                                    </label>
                                <?php endif; ?>
                                <p class="description"><?php echo esc_html__('Khuyến nghị: Dùng repo phân phối Public (hoặc JSON Manifest server riêng) thay vì gắn Personal Access Token lên site khách hàng.', 'lx-landing'); ?></p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr class="lx-row-manifest">
                        <th scope="row"><label for="lx-manifest-url"><?php echo esc_html__('URL file update.json', 'lx-landing'); ?></label></th>
                        <td>
                            <input type="url" id="lx-manifest-url" name="manifest_url" class="large-text" value="<?php echo esc_attr($config['manifest_url']); ?>" placeholder="https://domain-cua-ban.com/updates/lx-kit-pro.json" />
                            <p class="description"><?php echo esc_html__('File JSON trả về version, download_url, changelog. Phù hợp khi muốn tự host file ZIP không giới hạn lượt tải.', 'lx-landing'); ?></p>
                        </td>
                    </tr>
                </table>

                <p class="submit">
                    <button type="submit" class="button button-primary"><?php echo esc_html__('Lưu cấu hình', 'lx-landing'); ?></button>
                </p>
            </form>
        </div>

        <script>
        jQuery(function($) {
            function toggleSourceRows() {
                var mode = $('#lx-updater-source-mode').val();
                if (mode === 'json_manifest') {
                    $('.lx-row-manifest').show();
                    $('.lx-row-github').hide();
                } else {
                    $('.lx-row-manifest').hide();
                    $('.lx-row-github').show();
                }
            }
            toggleSourceRows();
            $('#lx-updater-source-mode').on('change', toggleSourceRows);

            var $checkBtn = $('#lx-btn-check-update');
            var $runBtn   = $('#lx-btn-run-update');
            var $spinner  = $('#lx-updater-spinner');
            var $feedback = $('#lx-updater-feedback');

            $checkBtn.on('click', function() {
                $checkBtn.prop('disabled', true);
                $spinner.addClass('is-active');
                $feedback.css('color', '#475569').text('<?php echo esc_js(__('Đang kiểm tra phiên bản mới từ server...', 'lx-landing')); ?>');

                $.post(ajaxurl, {
                    action: 'lx_kit_pro_check_update',
                    nonce: '<?php echo esc_js($ajax_nonce); ?>'
                }, function(res) {
                    $spinner.removeClass('is-active');
                    $checkBtn.prop('disabled', false);
                    if (res && res.success && res.data) {
                        $('#lx-current-version').text('v' + res.data.current_version);
                        $('#lx-remote-version').text('v' + res.data.remote_version);
                        if (res.data.changelog_html) {
                            $('#lx-updater-changelog').html(res.data.changelog_html);
                        }
                        if (res.data.has_update) {
                            $('#lx-updater-badge').css({background: '#fef3c7', color: '#b45309'}).text('<?php echo esc_js(__('Có bản mới', 'lx-landing')); ?>');
                            $runBtn.text('<?php echo esc_js(__('Cập nhật lên', 'lx-landing')); ?> v' + res.data.remote_version).show();
                            $feedback.css('color', '#b45309').text(res.data.message);
                        } else {
                            $('#lx-updater-badge').css({background: '#dcfce7', color: '#15803d'}).text('<?php echo esc_js(__('Đang mới nhất', 'lx-landing')); ?>');
                            $runBtn.hide();
                            $feedback.css('color', '#15803d').text(res.data.message);
                        }
                    } else {
                        var msg = (res && res.data && res.data.message) ? res.data.message : '<?php echo esc_js(__('Kiểm tra cập nhật thất bại.', 'lx-landing')); ?>';
                        $feedback.css('color', '#dc2626').text(msg);
                    }
                }).fail(function() {
                    $spinner.removeClass('is-active');
                    $checkBtn.prop('disabled', false);
                    $feedback.css('color', '#dc2626').text('<?php echo esc_js(__('Lỗi kết nối tới server WordPress.', 'lx-landing')); ?>');
                });
            });

            $runBtn.on('click', function() {
                if (!confirm('<?php echo esc_js(__('Cập nhật LX Kit Pro lên phiên bản mới ngay bây giờ?', 'lx-landing')); ?>')) {
                    return;
                }
                $runBtn.prop('disabled', true);
                $checkBtn.prop('disabled', true);
                $spinner.addClass('is-active');
                $feedback.css('color', '#2563eb').text('<?php echo esc_js(__('Đang tải gói ZIP và nâng cấp plugin, vui lòng không đóng trang...', 'lx-landing')); ?>');

                $.post(ajaxurl, {
                    action: 'lx_kit_pro_run_update',
                    nonce: '<?php echo esc_js($ajax_nonce); ?>'
                }, function(res) {
                    $spinner.removeClass('is-active');
                    $checkBtn.prop('disabled', false);
                    $runBtn.prop('disabled', false);
                    if (res && res.success && res.data) {
                        $feedback.css('color', '#15803d').text(res.data.message);
                        if (res.data.updated) {
                            $('#lx-current-version').text('v' + res.data.to);
                            $('#lx-updater-badge').css({background: '#dcfce7', color: '#15803d'}).text('<?php echo esc_js(__('Đang mới nhất', 'lx-landing')); ?>');
                            $runBtn.hide();
                        }
                    } else {
                        var msg = (res && res.data && res.data.message) ? res.data.message : '<?php echo esc_js(__('Cập nhật thất bại.', 'lx-landing')); ?>';
                        $feedback.css('color', '#dc2626').text(msg);
                    }
                }).fail(function() {
                    $spinner.removeClass('is-active');
                    $checkBtn.prop('disabled', false);
                    $runBtn.prop('disabled', false);
                    $feedback.css('color', '#dc2626').text('<?php echo esc_js(__('Quá thời gian chờ hoặc lỗi kết nối khi cập nhật.', 'lx-landing')); ?>');
                });
            });
        });
        </script>
        <?php
    }
}

LX_Kit_Pro_Updater::get_instance();
