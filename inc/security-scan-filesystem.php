<?php
/**
 * Security Scanner — Module Giám sát Thư mục, File lạ & Toàn vẹn Baseline (FIM)
 *
 * Thiết kế chuyên sâu cho kiến trúc gọn sạch ACF Pro + WooCommerce + LX Theme:
 *  - Quét ngược Root / wp-admin / wp-includes đối chiếu Checksums WP.org tìm file & thư mục lạ.
 *  - Kiểm soát chặt cấu trúc wp-content/, themes/, plugins/, mu-plugins/ & phát hiện file nén/backup công khai.
 *  - Kiểm tra bảo mật Uploads (.htaccess chặn PHP, file 2 đuôi, file ẩn, polyglot ảnh nhúng PHP, SVG XSS).
 *  - Quét chỉ thị độc hại trong .htaccess / .user.ini / php.ini.
 *  - Chụp mốc an toàn (Baseline Snapshot) & cảnh báo file mới sinh ra / bị chỉnh sửa ngoài ý muốn.
 *
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Lấy danh sách Checksums chính thức của WordPress Core (dùng cache transient 12 giờ).
 *
 * @param array $logs Tham chiếu mảng log để ghi tiến trình.
 * @return array<string, string>
 */
function lx_security_scan_get_core_checksums(&$logs = [])
{
    global $wp_version;
    $locale = get_locale();

    $transient_key = 'lx_core_checksums_' . md5($wp_version . '_' . $locale);
    $checksums     = get_transient($transient_key);

    if (empty($checksums) || !is_array($checksums)) {
        $api_url  = 'https://api.wordpress.org/core/checksums/1.0/?version=' . rawurlencode((string) $wp_version) . '&locale=' . rawurlencode((string) $locale);
        $response = wp_remote_get($api_url, ['timeout' => 15]);

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            $api_url  = 'https://api.wordpress.org/core/checksums/1.0/?version=' . rawurlencode((string) $wp_version) . '&locale=en_US';
            $response = wp_remote_get($api_url, ['timeout' => 15]);
        }

        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
            $body = json_decode(wp_remote_retrieve_body($response), true);
            if (isset($body['checksums']) && is_array($body['checksums'])) {
                $checksums = $body['checksums'];
                set_transient($transient_key, $checksums, 12 * HOUR_IN_SECONDS);
            }
        }
    }

    if (empty($checksums) || !is_array($checksums)) {
        $logs[] = ['msg' => 'Không lấy được Checksums từ WordPress.org — tạm bỏ qua đối chiếu ngược wp-admin/wp-includes.', 'type' => 'warn'];
        return [];
    }

    return $checksums;
}

/**
 * Đọc trích đoạn an toàn đầu tệp để hiển thị nhanh trên thẻ cảnh báo.
 *
 * @param string $path
 * @param int    $max_bytes
 * @return string
 */
function lx_security_scan_fs_read_snippet($path, $max_bytes = 380)
{
    if (!is_file($path) || !is_readable($path)) {
        return '';
    }
    $fp = @fopen($path, 'rb');
    if (!$fp) {
        return '';
    }
    $chunk = (string) @fread($fp, $max_bytes);
    @fclose($fp);

    // Bỏ qua nếu là tệp nhị phân thuần (ZIP, ảnh...)
    if (strpos($chunk, "\0") !== false) {
        return '';
    }
    return trim($chunk);
}

/**
 * Đếm nhanh tổng số tệp và số tệp PHP/thực thi bên trong 1 thư mục.
 *
 * @param string $dir
 * @param int    $max_scan
 * @return array{total: int, php_count: int, sample_files: array<int, string>}
 */
function lx_security_scan_fs_inspect_dir_summary($dir, $max_scan = 200)
{
    $total        = 0;
    $php_count    = 0;
    $sample_files = [];
    $exec_exts    = ['php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phps', 'phar', 'pht', 'shtml', 'cgi', 'sh'];

    if (!is_dir($dir) || !is_readable($dir)) {
        return ['total' => 0, 'php_count' => 0, 'sample_files' => []];
    }

    try {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $entry) {
            if (!$entry->isFile()) {
                continue;
            }
            $total++;
            $ext = strtolower((string) $entry->getExtension());
            $rel = lx_security_scan_relative_path($entry->getPathname());
            if (in_array($ext, $exec_exts, true)) {
                $php_count++;
                if (count($sample_files) < 15) {
                    $sample_files[] = $rel . ' [THỰC THI]';
                }
            } elseif (count($sample_files) < 10) {
                $sample_files[] = $rel;
            }
            if ($total >= $max_scan) {
                break;
            }
        }
    } catch (Exception $e) {
        // Bỏ qua thư mục không đủ quyền đọc
    }

    return [
        'total'        => $total,
        'php_count'    => $php_count,
        'sample_files' => $sample_files,
    ];
}

/**
 * Kiểm tra xem 1 thư mục plugin có chứa tệp định danh WordPress Plugin (header "Plugin Name:") hay không.
 *
 * @param string $plugin_dir
 * @return bool
 */
function lx_security_scan_fs_is_valid_plugin_dir($plugin_dir)
{
    $entries = @scandir($plugin_dir);
    if (!is_array($entries)) {
        return true; // Không đọc được thì không báo nhầm
    }
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $full = $plugin_dir . DIRECTORY_SEPARATOR . $entry;
        if (!is_file($full) || strtolower(pathinfo($entry, PATHINFO_EXTENSION)) !== 'php') {
            continue;
        }
        $head = lx_security_scan_fs_read_snippet($full, 8192);
        if ($head !== '' && stripos($head, 'Plugin Name:') !== false) {
            return true;
        }
    }
    return false;
}

/**
 * Kiểm tra tệp index.php rỗng vô hại (Silence is golden).
 *
 * @param string $file_path
 * @return bool
 */
function lx_security_scan_fs_is_dummy_index($file_path)
{
    $base = basename($file_path);
    if ($base !== 'index.php' && $base !== 'index.html') {
        return false;
    }
    if (!is_file($file_path) || !is_readable($file_path) || filesize($file_path) >= 200) {
        return false;
    }
    $raw      = (string) @file_get_contents($file_path);
    $stripped = trim(strip_tags((string) preg_replace('/\/\*.*?\*\/|\/\/.*?(\n|\r)/s', '', $raw)));
    return $stripped === '';
}

/**
 * Dựng Snapshot hiện tại cho hệ thống Baseline FIM (Root + wp-content cấp 1 + LX Theme + mu-plugins + danh sách plugin).
 *
 * @return array{version: int, created_at: int, theme_slug: string, dirs: array<int, string>, files: array<string, array{hash: string, size: int, mtime: int}>}
 */
function lx_security_scan_build_baseline_snapshot()
{
    $dirs  = [];
    $files = [];

    $record_file = function ($abs_path) use (&$files) {
        if (!is_file($abs_path) || !is_readable($abs_path)) {
            return;
        }
        $rel = lx_security_scan_relative_path($abs_path);
        if ($rel === '' || $rel === 'wp-content/debug.log') {
            return;
        }
        $hash = @md5_file($abs_path);
        if (!$hash) {
            return;
        }
        $files[$rel] = [
            'hash'  => $hash,
            'size'  => (int) @filesize($abs_path),
            'mtime' => (int) @filemtime($abs_path),
        ];
    };

    $scan_shallow = function ($dir_path) use (&$dirs, $record_file) {
        if (!is_dir($dir_path) || !is_readable($dir_path)) {
            return;
        }
        $entries = @scandir($dir_path);
        if (!is_array($entries)) {
            return;
        }
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $full = rtrim($dir_path, '/\\') . DIRECTORY_SEPARATOR . $entry;
            if (is_dir($full)) {
                $dirs[] = lx_security_scan_relative_path($full);
            } elseif (is_file($full)) {
                $record_file($full);
            }
        }
    };

    // 1. Cấp 1 của ABSPATH, wp-content, wp-content/themes, wp-content/plugins
    $scan_shallow(ABSPATH);
    $scan_shallow(WP_CONTENT_DIR);
    $scan_shallow(WP_CONTENT_DIR . '/themes');
    $scan_shallow(WP_PLUGIN_DIR);

    // 2. Toàn bộ tệp mã nguồn trong Theme hiện tại (lx-landing)
    $theme_dir  = get_stylesheet_directory();
    $theme_exts = ['php', 'phtml', 'phar', 'js', 'json', 'ini', 'htaccess'];
    $skip_dirs  = ['.git', '.agent', 'node_modules', 'scss', 'vendor'];
    if (is_dir($theme_dir) && is_readable($theme_dir)) {
        try {
            $dir_it = new RecursiveDirectoryIterator($theme_dir, RecursiveDirectoryIterator::SKIP_DOTS);
            $filter = new RecursiveCallbackFilterIterator($dir_it, function ($current) use ($skip_dirs) {
                if ($current->isDir()) {
                    return !in_array($current->getFilename(), $skip_dirs, true);
                }
                return true;
            });
            $it = new RecursiveIteratorIterator($filter, RecursiveIteratorIterator::SELF_FIRST);
            foreach ($it as $entry) {
                if ($entry->isDir()) {
                    continue;
                }
                $fname = $entry->getFilename();
                $ext   = strtolower((string) $entry->getExtension());
                if (in_array($ext, $theme_exts, true) || $fname === '.htaccess' || $fname === '.user.ini') {
                    $record_file($entry->getPathname());
                }
            }
        } catch (Exception $e) {
            // Bỏ qua lỗi đọc
        }
    }

    // 3. Toàn bộ tệp trong mu-plugins (nếu có)
    if (defined('WPMU_PLUGIN_DIR') && is_dir(WPMU_PLUGIN_DIR) && is_readable(WPMU_PLUGIN_DIR)) {
        try {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator(WPMU_PLUGIN_DIR, RecursiveDirectoryIterator::SKIP_DOTS)
            );
            foreach ($it as $entry) {
                if ($entry->isFile()) {
                    $record_file($entry->getPathname());
                }
            }
        } catch (Exception $e) {
            // Bỏ qua
        }
    }

    $dirs = array_values(array_unique($dirs));
    sort($dirs);
    ksort($files);

    return [
        'version'    => 1,
        'created_at' => current_time('timestamp'),
        'theme_slug' => (string) get_stylesheet(),
        'dirs'       => $dirs,
        'files'      => $files,
    ];
}

/**
 * Lấy Baseline Snapshot đã lưu trong wp_options (autoload = no).
 *
 * @return array|null
 */
function lx_security_scan_get_baseline()
{
    $baseline = get_option('lx_security_scan_baseline', null);
    if (!is_array($baseline) || empty($baseline['files']) || !is_array($baseline['files'])) {
        return null;
    }
    return $baseline;
}

/**
 * Lưu Baseline Snapshot mới vào wp_options với autoload = 'no'.
 *
 * @return array
 */
function lx_security_scan_save_baseline()
{
    $snapshot = lx_security_scan_build_baseline_snapshot();
    delete_option('lx_security_scan_baseline');
    add_option('lx_security_scan_baseline', $snapshot, '', 'no');
    return $snapshot;
}

/**
 * Quét chuyên sâu tệp .htaccess, .user.ini và php.ini tìm chỉ thị độc hại.
 *
 * @param array $issues
 * @param array $logs
 */
function lx_security_scan_fs_audit_server_configs(&$issues, &$logs)
{
    $uploads    = wp_upload_dir();
    $upload_dir = isset($uploads['basedir']) ? $uploads['basedir'] : (WP_CONTENT_DIR . '/uploads');

    // 1. Kiểm tra wp-content/uploads/.htaccess chặn thực thi PHP
    $uploads_htaccess = rtrim($upload_dir, '/\\') . '/.htaccess';
    $has_php_block    = false;
    if (is_file($uploads_htaccess) && is_readable($uploads_htaccess)) {
        $u_ht = (string) @file_get_contents($uploads_htaccess);
        if (preg_match('/(?:FilesMatch|Files\s+\*\.php).*(?:Deny\s+from\s+all|Require\s+all\s+denied|php_flag\s+engine\s+off)/is', $u_ht)) {
            $has_php_block = true;
        }
    }

    if (!$has_php_block) {
        $issues[] = [
            'id'              => 'fs_uploads_htaccess_missing',
            'severity'        => 'warning',
            'category'        => 'Bảo vệ thư mục',
            'scan_stage'      => 'filesystem',
            'title'           => __('Thư mục Uploads chưa có tệp .htaccess chặn thực thi mã PHP', 'lx-landing'),
            'location'        => lx_security_scan_relative_path($uploads_htaccess),
            'desc'            => __('Nếu tin tặc khai thác lỗ hổng tải tệp lên wp-content/uploads, quy tắc .htaccess chặn thực thi PHP sẽ ngăn không cho webshell chạy trực tiếp trên Apache/LiteSpeed.', 'lx-landing'),
            'solution'        => __('Nhấn "Tạo .htaccess bảo vệ Uploads" để tự động chặn chạy .php/.phtml/.phar trong thư mục uploads.', 'lx-landing'),
            'quick_fix'       => 'protect_uploads',
            'quick_fix_label' => __('Tạo .htaccess bảo vệ Uploads', 'lx-landing'),
        ];
        $logs[] = ['msg' => 'Cảnh báo: wp-content/uploads/.htaccess chưa chặn thực thi PHP.', 'type' => 'warn'];
    } else {
        $logs[] = ['msg' => 'Thư mục uploads đã có quy tắc .htaccess chặn thực thi PHP.', 'type' => 'ok'];
    }

    // 2. Quét nội dung các tệp .htaccess, .user.ini, php.ini tìm quy tắc độc hại
    $config_candidates = [
        ABSPATH . '.htaccess',
        ABSPATH . '.user.ini',
        ABSPATH . 'php.ini',
        ABSPATH . 'wp-admin/.htaccess',
        ABSPATH . 'wp-admin/.user.ini',
        ABSPATH . 'wp-includes/.htaccess',
        WP_CONTENT_DIR . '/.htaccess',
        WP_CONTENT_DIR . '/.user.ini',
        $uploads_htaccess,
        get_stylesheet_directory() . '/.htaccess',
    ];

    $malicious_cfg_patterns = [
        'auto_prepend_append' => [
            'pattern' => '/(?:auto_prepend_file|auto_append_file)\s*[=\s]/i',
            'desc'    => __('Chỉ thị auto_prepend_file / auto_append_file có thể tự động chèn mã độc PHP vào mọi request.', 'lx-landing'),
        ],
        'php_handler_on_media' => [
            'pattern' => '/(?:AddHandler|AddType|SetHandler)[^\r\n]*(?:php|cgi-script)[^\r\n]*\.(?:jpg|jpeg|png|gif|ico|webp|txt|html)/i',
            'desc'    => __('Cấu hình ép máy chủ chạy tệp ảnh/tệp tĩnh như mã PHP — kỹ thuật giấu webshell cực kỳ nguy hiểm.', 'lx-landing'),
        ],
        'htaccess_php_eval' => [
            'pattern' => '/<\?php|base64_decode|eval\s*\(/i',
            'desc'    => __('Tệp cấu hình máy chủ chứa đoạn mã PHP hoặc chuỗi giải mã nghi vấn.', 'lx-landing'),
        ],
    ];

    $site_host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    $found_cfg = 0;

    foreach (array_unique($config_candidates) as $cfg_file) {
        if (!is_file($cfg_file) || !is_readable($cfg_file)) {
            continue;
        }
        $rel = lx_security_scan_relative_path($cfg_file);
        $raw = (string) @file_get_contents($cfg_file);

        // wp-includes không nên có .htaccess lạ
        if ($rel === 'wp-includes/.htaccess' && stripos($raw, 'Deny from all') === false) {
            $found_cfg++;
            $issues[] = [
                'id'               => 'fs_cfg_unexpected_' . md5($rel),
                'severity'         => 'critical',
                'category'         => 'Cấu hình máy chủ',
                'scan_stage'       => 'filesystem',
                'title'            => __('Phát hiện tệp .htaccess bất thường trong wp-includes/', 'lx-landing'),
                'location'         => $rel,
                'desc'             => __('WordPress mặc định không tạo .htaccess trong wp-includes. Tin tặc thường đặt tệp này để chặn truy cập hoặc cho phép chạy webshell ẩn.', 'lx-landing'),
                'solution'         => __('Xem nội dung tệp và xóa ngay nếu không phải do bạn cấu hình.', 'lx-landing'),
                'snippet'          => lx_security_scan_fs_read_snippet($cfg_file),
                'file_path'        => $cfg_file,
                'relative_path'    => $rel,
                'can_inspect_file' => true,
                'can_delete_file'  => true,
            ];
        }

        foreach ($malicious_cfg_patterns as $key => $pat) {
            if (preg_match($pat['pattern'], $raw, $m, PREG_OFFSET_CAPTURE)) {
                $found_cfg++;
                $offset  = (int) $m[0][1];
                $snippet = substr($raw, max(0, $offset - 80), 320);
                $issues[] = [
                    'id'               => 'fs_cfg_mal_' . md5($rel . '_' . $key),
                    'severity'         => 'critical',
                    'category'         => 'Cấu hình máy chủ',
                    'scan_stage'       => 'filesystem',
                    'title'            => __('Phát hiện chỉ thị nguy hiểm trong ' . basename($cfg_file), 'lx-landing'),
                    'location'         => $rel,
                    'desc'             => $pat['desc'],
                    'solution'         => __('Kiểm tra ngay nội dung tệp cấu hình và loại bỏ các dòng chèn trái phép.', 'lx-landing'),
                    'snippet'          => $snippet,
                    'file_path'        => $cfg_file,
                    'relative_path'    => $rel,
                    'can_inspect_file' => true,
                    'can_delete_file'  => ($rel !== '.htaccess'),
                ];
                $logs[] = ['msg' => 'NGUY HIỂM: Phát hiện chỉ thị bất thường (' . $key . ') trong ' . $rel, 'type' => 'crit'];
            }
        }

        // Kiểm tra RewriteRule chuyển hướng sang tên miền bên ngoài
        if (basename($cfg_file) === '.htaccess' && preg_match_all('/RewriteRule\s+[^\r\n]+(https?:\/\/[^\s\]"\']+)/i', $raw, $rm)) {
            foreach ($rm[1] as $redir_url) {
                $redir_host = (string) wp_parse_url($redir_url, PHP_URL_HOST);
                if ($redir_host !== '' && $site_host !== '' && stripos($redir_host, $site_host) === false && stripos($site_host, $redir_host) === false) {
                    $found_cfg++;
                    $issues[] = [
                        'id'               => 'fs_cfg_redir_' . md5($rel . '_' . $redir_url),
                        'severity'         => 'warning',
                        'category'         => 'Cấu hình máy chủ',
                        'scan_stage'       => 'filesystem',
                        'title'            => __('Phát hiện quy tắc chuyển hướng ra tên miền ngoài trong ' . $rel, 'lx-landing'),
                        'location'         => $rel . ' -> ' . $redir_host,
                        'desc'             => __('Tệp .htaccess chứa RewriteRule chuyển hướng tới máy chủ ngoài (' . $redir_host . '). Hãy xác minh đây là chuyển hướng chủ đích chứ không phải mã spam redirect.', 'lx-landing'),
                        'solution'         => __('Mở xem chi tiết tệp .htaccess và gỡ quy tắc nếu không do quản trị viên thêm.', 'lx-landing'),
                        'snippet'          => lx_security_scan_fs_read_snippet($cfg_file),
                        'file_path'        => $cfg_file,
                        'relative_path'    => $rel,
                        'can_inspect_file' => true,
                        'can_delete_file'  => false,
                    ];
                }
            }
        }
    }

    if ($found_cfg === 0) {
        $logs[] = ['msg' => 'Các tệp cấu hình .htaccess / .user.ini sạch, không phát hiện chỉ thị chèn mã độc.', 'type' => 'ok'];
    }
}

/**
 * Quét chuyên sâu thư mục Uploads: file thực thi mở rộng, 2 đuôi, file ẩn, ảnh Polyglot & SVG XSS.
 *
 * @param string $scan_type
 * @param array  $issues
 * @param array  $logs
 */
function lx_security_scan_fs_audit_uploads($scan_type, &$issues, &$logs)
{
    $uploads    = wp_upload_dir();
    $upload_dir = isset($uploads['basedir']) ? $uploads['basedir'] : (WP_CONTENT_DIR . '/uploads');

    if (!is_dir($upload_dir) || !is_readable($upload_dir)) {
        return;
    }

    $logs[] = ['msg' => 'Kiểm tra sâu thư mục Uploads (file 2 đuôi, file ẩn, ảnh nhúng mã PHP & SVG XSS)...', 'type' => 'info'];

    $exec_exts = [
        'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phps', 'phar', 'pht',
        'shtml', 'cgi', 'pl', 'py', 'sh', 'asp', 'aspx', 'jsp', 'exe', 'suspected',
    ];
    $img_exts  = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    $max_imgs  = ($scan_type === 'high') ? 2000 : (($scan_type === 'quick') ? 200 : 600);
    $img_count = 0;
    $found_bad = 0;

    $allowed_upload_htaccess = [
        wp_normalize_path(rtrim($upload_dir, '/\\') . '/.htaccess'),
        wp_normalize_path(rtrim($upload_dir, '/\\') . '/wpcf7_uploads/.htaccess'),
        wp_normalize_path(rtrim($upload_dir, '/\\') . '/cfdb7_uploads/.htaccess'),
        wp_normalize_path(rtrim($upload_dir, '/\\') . '/woocommerce_uploads/.htaccess'),
    ];

    try {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($upload_dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($it as $entry) {
            if (!$entry->isFile()) {
                continue;
            }
            $full = $entry->getPathname();
            $norm = wp_normalize_path($full);
            $name = $entry->getFilename();
            $ext  = strtolower((string) $entry->getExtension());
            $rel  = lx_security_scan_relative_path($full);

            // 1. Tệp ẩn bắt đầu bằng dấu chấm (trừ .htaccess hợp lệ ở các thư mục chuẩn)
            if (strpos($name, '.') === 0) {
                if (in_array($norm, $allowed_upload_htaccess, true)) {
                    continue;
                }
                $found_bad++;
                $issues[] = [
                    'id'               => 'fs_upload_hidden_' . md5($rel),
                    'severity'         => 'critical',
                    'category'         => 'File lạ Uploads',
                    'scan_stage'       => 'filesystem',
                    'title'            => __('Phát hiện tệp ẩn bất thường trong Uploads: ' . $name, 'lx-landing'),
                    'location'         => $rel,
                    'desc'             => __('Tệp ẩn (bắt đầu bằng dấu chấm) xuất hiện trong thư mục lưu trữ media thường là tệp cấu hình độc hại hoặc webshell ẩn.', 'lx-landing'),
                    'solution'         => __('Xem nội dung tệp và xóa ngay nếu không rõ nguồn gốc.', 'lx-landing'),
                    'snippet'          => lx_security_scan_fs_read_snippet($full),
                    'file_path'        => $full,
                    'relative_path'    => $rel,
                    'can_inspect_file' => true,
                    'can_delete_file'  => true,
                ];
                $logs[] = ['msg' => 'PHÁT HIỆN TỆP ẨN TRONG UPLOADS: ' . $rel, 'type' => 'crit'];
                continue;
            }

            // 2. Tệp có đuôi thực thi mở rộng (php7, php8, shtml, cgi, sh, py, aspx...)
            if (in_array($ext, $exec_exts, true)) {
                if (lx_security_scan_fs_is_dummy_index($full)) {
                    continue;
                }
                // Đã được báo nếu là đuôi cơ bản ở stage malware, vẫn đảm bảo không sót đuôi mới (php7/php8/pht/shtml/cgi/sh)
                if (!in_array($ext, ['php', 'phtml', 'php3', 'php4', 'php5', 'phps', 'phar', 'suspected'], true)) {
                    $found_bad++;
                    $issues[] = [
                        'id'               => 'fs_upload_exec_' . md5($rel),
                        'severity'         => 'critical',
                        'category'         => 'File lạ Uploads',
                        'scan_stage'       => 'filesystem',
                        'title'            => __('Phát hiện tệp kịch bản thực thi trái phép trong Uploads: ' . $name, 'lx-landing'),
                        'location'         => $rel,
                        'desc'             => __('Tệp mang phần mở rộng thực thi (.' . $ext . ') không được phép tồn tại trong thư mục Uploads.', 'lx-landing'),
                        'solution'         => __('Xóa tệp ngay để loại bỏ nguy cơ thực thi mã từ xa.', 'lx-landing'),
                        'snippet'          => lx_security_scan_fs_read_snippet($full),
                        'file_path'        => $full,
                        'relative_path'    => $rel,
                        'can_inspect_file' => true,
                        'can_delete_file'  => true,
                    ];
                    $logs[] = ['msg' => 'PHÁT HIỆN TỆP THỰC THI TRONG UPLOADS: ' . $rel, 'type' => 'crit'];
                }
                continue;
            }

            // 3. Tệp 2 đuôi nguy hiểm (vd: avatar.php.jpg, shell.phtml.png)
            if (preg_match('/\.(?:php[3-8]?|phtml|phar|pht|shtml|cgi)\.[a-z0-9]{2,5}$/i', $name)) {
                $found_bad++;
                $issues[] = [
                    'id'               => 'fs_upload_double_ext_' . md5($rel),
                    'severity'         => 'critical',
                    'category'         => 'File lạ Uploads',
                    'scan_stage'       => 'filesystem',
                    'title'            => __('Phát hiện tệp hai đuôi (Double Extension) nghi vấn: ' . $name, 'lx-landing'),
                    'location'         => $rel,
                    'desc'             => __('Tệp sử dụng kỹ thuật đặt hai phần mở rộng (như .php.jpg) nhằm vượt qua bộ lọc upload và khai thác lỗ hổng cấu hình Apache/Nginx.', 'lx-landing'),
                    'solution'         => __('Kiểm tra và xóa ngay tệp tin này khỏi thư mục uploads.', 'lx-landing'),
                    'snippet'          => lx_security_scan_fs_read_snippet($full),
                    'file_path'        => $full,
                    'relative_path'    => $rel,
                    'can_inspect_file' => true,
                    'can_delete_file'  => true,
                ];
                $logs[] = ['msg' => 'PHÁT HIỆN FILE 2 ĐUÔI TRONG UPLOADS: ' . $rel, 'type' => 'crit'];
                continue;
            }

            // 4. SVG chứa mã kịch bản XSS (<script>, onload=, onerror=)
            if ($ext === 'svg' && is_readable($full) && filesize($full) < 512000) {
                $svg_raw = (string) @file_get_contents($full);
                if (preg_match('/<\s*script\b|javascript\s*:|\bon(?:load|error|click|mouseover)\s*=/i', $svg_raw)) {
                    $found_bad++;
                    $issues[] = [
                        'id'               => 'fs_upload_svg_xss_' . md5($rel),
                        'severity'         => 'warning',
                        'category'         => 'File lạ Uploads',
                        'scan_stage'       => 'filesystem',
                        'title'            => __('Phát hiện tệp SVG chứa mã JavaScript / XSS: ' . $name, 'lx-landing'),
                        'location'         => $rel,
                        'desc'             => __('Tệp SVG có nhúng thẻ <script> hoặc sự kiện onload/onerror có thể chạy mã độc trong trình duyệt quản trị viên.', 'lx-landing'),
                        'solution'         => __('Làm sạch tệp SVG (loại bỏ script) hoặc xóa khỏi thư viện Media.', 'lx-landing'),
                        'snippet'          => lx_security_scan_fs_read_snippet($full),
                        'file_path'        => $full,
                        'relative_path'    => $rel,
                        'can_inspect_file' => true,
                        'can_delete_file'  => true,
                    ];
                    $logs[] = ['msg' => 'Cảnh báo: Phát hiện SVG chứa script trong ' . $rel, 'type' => 'warn'];
                }
                continue;
            }

            // 5. Polyglot Image Shell: tệp ảnh nhúng mã <?php kèm hàm thực thi nguy hiểm
            if (in_array($ext, $img_exts, true) && $img_count < $max_imgs && is_readable($full)) {
                $img_count++;
                $fsize = (int) @filesize($full);
                if ($fsize > 0 && $fsize < 10485760) {
                    $fp = @fopen($full, 'rb');
                    if ($fp) {
                        $head = (string) @fread($fp, 2048);
                        $tail = '';
                        if ($fsize > 2048) {
                            @fseek($fp, max(0, $fsize - 2048));
                            $tail = (string) @fread($fp, 2048);
                        }
                        @fclose($fp);
                        $probe = $head . "\n" . $tail;
                        if (preg_match('/<\?(?:php|=)\b[^?]{0,260}\b(?:eval|system|exec|shell_exec|passthru|base64_decode|gzinflate|assert|preg_replace|file_put_contents|\$_(?:POST|GET|REQUEST|COOKIE))\b/i', $probe, $pm)) {
                            $found_bad++;
                            $issues[] = [
                                'id'               => 'fs_upload_polyglot_' . md5($rel),
                                'severity'         => 'critical',
                                'category'         => 'Mã độc Webshell',
                                'scan_stage'       => 'filesystem',
                                'title'            => __('Phát hiện ảnh giả mạo nhúng mã PHP (Polyglot Shell): ' . $name, 'lx-landing'),
                                'location'         => $rel,
                                'desc'             => __('Tệp hình ảnh chứa mã thực thi PHP ẩn trong phần đầu hoặc phần đuôi tệp. Đây là kỹ thuật vượt tường lửa upload phổ biến.', 'lx-landing'),
                                'solution'         => __('Xóa tệp hình ảnh nhiễm mã độc này ngay lập tức.', 'lx-landing'),
                                'snippet'          => substr($pm[0], 0, 350),
                                'file_path'        => $full,
                                'relative_path'    => $rel,
                                'can_inspect_file' => true,
                                'can_delete_file'  => true,
                            ];
                            $logs[] = ['msg' => 'BÁO ĐỘNG: Ảnh nhúng mã PHP (Polyglot) tại ' . $rel, 'type' => 'crit'];
                        }
                    }
                }
            }
        }
    } catch (Exception $e) {
        // Bỏ qua lỗi permission
    }

    if ($found_bad === 0) {
        $logs[] = ['msg' => 'Uploads sạch: Đã kiểm tra file ẩn, 2 đuôi, SVG XSS và ' . $img_count . ' ảnh Polyglot — không phát hiện bất thường.', 'type' => 'ok'];
    }
}

/**
 * Stage mới: Giám sát Thư mục, File lạ & Biến động Baseline (Directory & Unknown File Guard).
 *
 * @param string $scan_type
 * @return array{issues: array, logs: array}
 */
function lx_security_scan_stage_filesystem($scan_type = 'standard')
{
    $issues = [];
    $logs   = [];

    $exec_exts = [
        'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phps', 'phar', 'pht',
        'shtml', 'cgi', 'pl', 'py', 'sh', 'asp', 'aspx', 'jsp', 'suspected',
    ];
    $archive_or_bak_exts = ['zip', 'tar', 'gz', 'tgz', 'rar', '7z', 'sql', 'bk', 'bak', 'old', 'orig', 'save', 'swp'];

    $logs[] = ['msg' => 'Bắt đầu kiểm tra cấu trúc thư mục, tệp lạ ngoài chuẩn WP Core + ACF + Woo + LX Theme...', 'type' => 'info'];

    // Lấy Checksums WP.org cho đối chiếu ngược Root / wp-admin / wp-includes
    $checksums = lx_security_scan_get_core_checksums($logs);

    // ── 1. RÀ SOÁT THƯ MỤC GỐC (ABSPATH) ────────────────────────────────────
    $allowed_root_dirs = ['wp-admin', 'wp-content', 'wp-includes', '.well-known', 'cgi-bin'];
    $allowed_root_files = [
        'wp-config.php', 'wp-config-sample.php', '.htaccess', 'robots.txt', 'sitemap.xml',
        'sitemap_index.xml', 'ads.txt', 'app-ads.txt', 'favicon.ico', 'BingSiteAuth.xml',
        '.user.ini', 'php.ini', 'error_log', 'xmlrpc.php', 'index.php',
        'wp-activate.php', 'wp-blog-header.php', 'wp-comments-post.php', 'wp-cron.php',
        'wp-links-opml.php', 'wp-load.php', 'wp-login.php', 'wp-mail.php',
        'wp-settings.php', 'wp-signup.php', 'wp-trackback.php', 'license.txt', 'readme.html',
    ];

    $root_entries = @scandir(ABSPATH);
    $root_anomalies = 0;
    if (is_array($root_entries)) {
        foreach ($root_entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $full = rtrim(ABSPATH, '/\\') . DIRECTORY_SEPARATOR . $entry;
            $rel  = lx_security_scan_relative_path($full);

            if (is_dir($full)) {
                if (!in_array($entry, $allowed_root_dirs, true)) {
                    $root_anomalies++;
                    $sum = lx_security_scan_fs_inspect_dir_summary($full);
                    $has_php = $sum['php_count'] > 0;
                    $issues[] = [
                        'id'         => 'fs_root_dir_' . md5($entry),
                        'severity'   => $has_php ? 'critical' : 'warning',
                        'category'   => 'Thư mục lạ',
                        'scan_stage' => 'filesystem',
                        'title'      => __('Phát hiện thư mục lạ ngoài chuẩn WordPress tại gốc website: ' . $entry . '/', 'lx-landing'),
                        'location'   => $rel . '/',
                        'desc'       => __('Thư mục này không thuộc cấu trúc WordPress chuẩn (hiện chứa ' . $sum['total'] . ' tệp, trong đó ' . $sum['php_count'] . ' tệp thực thi PHP). Tin tặc hoặc công cụ tạm thường tạo thư mục riêng ở gốc web để giấu tệp.', 'lx-landing'),
                        'solution'   => __('Kiểm tra danh sách tệp bên dưới; nếu không phải thư mục chủ đích của bạn, hãy xóa thư mục này qua File Manager/FTP.', 'lx-landing'),
                        'file_list'  => $sum['sample_files'],
                    ];
                    $logs[] = ['msg' => 'Phát hiện thư mục lạ ở Root: ' . $entry . '/ (' . $sum['total'] . ' tệp, ' . $sum['php_count'] . ' PHP)', 'type' => $has_php ? 'crit' : 'warn'];
                }
                continue;
            }

            // Bỏ qua file chuẩn WP Core hoặc file xác minh Google/Yandex
            if (in_array($entry, $allowed_root_files, true) || isset($checksums[$entry])) {
                continue;
            }
            if (preg_match('/^(?:google[0-9a-f]+|yandex_[0-9a-f]+|facebook[a-z0-9]+)\.html$/i', $entry)) {
                continue;
            }

            $ext = strtolower((string) pathinfo($entry, PATHINFO_EXTENSION));
            $is_exec = in_array($ext, $exec_exts, true);
            $is_bak  = in_array($ext, $archive_or_bak_exts, true) || preg_match('/\.(?:bk|bak|old|orig|save|tmp|~)$/i', $entry);

            if ($is_exec) {
                $root_anomalies++;
                $issues[] = [
                    'id'               => 'fs_root_php_' . md5($entry),
                    'severity'         => 'critical',
                    'category'         => 'File lạ Root',
                    'scan_stage'       => 'filesystem',
                    'title'            => __('Phát hiện tệp thực thi PHP lạ tại thư mục gốc: ' . $entry, 'lx-landing'),
                    'location'         => $rel,
                    'desc'             => __('Tệp này không thuộc WordPress Core và có thể được gọi trực tiếp qua trình duyệt. Rất nhiều webshell và backdoor được thả trực tiếp ở thư mục gốc.', 'lx-landing'),
                    'solution'         => __('Nhấn "Xem mã chi tiết" để kiểm tra; nếu không phải tệp của bạn, hãy nhấn "Xóa tệp ngay".', 'lx-landing'),
                    'snippet'          => lx_security_scan_fs_read_snippet($full),
                    'file_path'        => $full,
                    'relative_path'    => $rel,
                    'can_inspect_file' => true,
                    'can_delete_file'  => true,
                ];
                $logs[] = ['msg' => 'NGUY HIỂM: Phát hiện tệp thực thi lạ tại Root: ' . $entry, 'type' => 'crit'];
            } elseif ($is_bak) {
                $root_anomalies++;
                $issues[] = [
                    'id'               => 'fs_root_bak_' . md5($entry),
                    'severity'         => 'warning',
                    'category'         => 'File lạ Root',
                    'scan_stage'       => 'filesystem',
                    'title'            => __('Phát hiện tệp sao lưu / tệp nén lạ tại thư mục gốc: ' . $entry, 'lx-landing'),
                    'location'         => $rel,
                    'desc'             => __('Các tệp sao lưu cấu hình (như .htaccess.bk, .bak, .zip, .sql) ở thư mục gốc có thể bị tải trực tiếp và làm lộ cấu hình máy chủ.', 'lx-landing'),
                    'solution'         => __('Xóa tệp sao lưu này ngay nếu không còn cần thiết.', 'lx-landing'),
                    'snippet'          => lx_security_scan_fs_read_snippet($full),
                    'file_path'        => $full,
                    'relative_path'    => $rel,
                    'can_inspect_file' => true,
                    'can_delete_file'  => true,
                ];
                $logs[] = ['msg' => 'Cảnh báo: Tệp sao lưu/nén lạ ở Root: ' . $entry, 'type' => 'warn'];
            } else {
                $root_anomalies++;
                $issues[] = [
                    'id'               => 'fs_root_unknown_' . md5($entry),
                    'severity'         => 'notice',
                    'category'         => 'File lạ Root',
                    'scan_stage'       => 'filesystem',
                    'title'            => __('Phát hiện tệp lạ ngoài chuẩn WordPress tại gốc website: ' . $entry, 'lx-landing'),
                    'location'         => $rel,
                    'desc'             => __('Tệp này không nằm trong danh sách chuẩn của WordPress Core. Hãy xác minh nguồn gốc để tránh lộ thông tin hệ thống.', 'lx-landing'),
                    'solution'         => __('Kiểm tra nội dung tệp; xóa nếu là tệp rác hoặc không rõ nguồn gốc.', 'lx-landing'),
                    'snippet'          => lx_security_scan_fs_read_snippet($full),
                    'file_path'        => $full,
                    'relative_path'    => $rel,
                    'can_inspect_file' => true,
                    'can_delete_file'  => true,
                ];
                $logs[] = ['msg' => 'Lưu ý: Tệp lạ ngoài chuẩn ở Root: ' . $entry, 'type' => 'warn'];
            }
        }
    }

    if ($root_anomalies === 0) {
        $logs[] = ['msg' => 'Thư mục gốc website sạch sẽ, không phát hiện file hoặc thư mục lạ.', 'type' => 'ok'];
    }

    // ── 2. QUÉT NGƯỢC wp-admin/ & wp-includes/ TÌM FILE LẠ NGOÀI CHECKSUMS ───
    if (!empty($checksums)) {
        $logs[] = ['msg' => 'Quét ngược wp-admin/ và wp-includes/ đối chiếu Checksums tìm file PHP lạ chèn thêm...', 'type' => 'info'];
        $unknown_core_count = 0;

        foreach (['wp-admin', 'wp-includes'] as $core_sub) {
            $core_dir = rtrim(ABSPATH, '/\\') . DIRECTORY_SEPARATOR . $core_sub;
            if (!is_dir($core_dir) || !is_readable($core_dir)) {
                continue;
            }
            try {
                $it = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($core_dir, RecursiveDirectoryIterator::SKIP_DOTS)
                );
                foreach ($it as $entry) {
                    if (!$entry->isFile()) {
                        continue;
                    }
                    $full = $entry->getPathname();
                    $rel  = lx_security_scan_relative_path($full);
                    if (isset($checksums[$rel])) {
                        continue;
                    }

                    $name = $entry->getFilename();
                    $ext  = strtolower((string) $entry->getExtension());
                    // Bỏ qua error_log và dummy index.php nếu chính admin tạo từ công cụ này
                    if ($name === 'error_log' || ($rel === 'wp-includes/index.php' && lx_security_scan_fs_is_dummy_index($full))) {
                        continue;
                    }

                    $is_suspicious = in_array($ext, $exec_exts, true)
                        || strpos($name, '.') === 0
                        || in_array($ext, ['zip', 'rar', 'sql', 'bak', 'bk'], true);

                    if ($is_suspicious) {
                        $unknown_core_count++;
                        $issues[] = [
                            'id'               => 'fs_core_unknown_' . md5($rel),
                            'severity'         => 'critical',
                            'category'         => 'File lạ Core',
                            'scan_stage'       => 'filesystem',
                            'title'            => __('Phát hiện tệp lạ nằm trong thư mục hệ thống ' . $core_sub . '/: ' . $name, 'lx-landing'),
                            'location'         => $rel,
                            'desc'             => __('Tệp này KHÔNG tồn tại trong danh sách mã băm chính thức của WordPress Core. Đây là vị trí phổ biến nhất mà tin tặc dùng để giấu backdoor/webshell.', 'lx-landing'),
                            'solution'         => __('Nhấn "Xem mã chi tiết" để đối chiếu và nhấn "Xóa tệp ngay" nếu đây là tệp chèn trái phép.', 'lx-landing'),
                            'snippet'          => lx_security_scan_fs_read_snippet($full),
                            'file_path'        => $full,
                            'relative_path'    => $rel,
                            'can_inspect_file' => true,
                            'can_delete_file'  => true,
                        ];
                        $logs[] = ['msg' => 'BÁO ĐỘNG: Tệp lạ ngoài WP Core tại ' . $rel, 'type' => 'crit'];
                        if ($unknown_core_count >= 40) {
                            break 2;
                        }
                    }
                }
            } catch (Exception $e) {
                // Bỏ qua
            }
        }

        if ($unknown_core_count === 0) {
            $logs[] = ['msg' => 'Không phát hiện tệp PHP/ẩn lạ nào chèn thêm vào wp-admin/ và wp-includes/.', 'type' => 'ok'];
        }
    } else {
        // Fallback khi không tải được Checksums WP.org: vẫn quét file ẩn (.*), file nén/SQL và tên webshell phổ biến trong wp-admin/ & wp-includes/
        $fallback_bad = 0;
        foreach (['wp-admin', 'wp-includes'] as $core_sub) {
            $core_dir = rtrim(ABSPATH, '/\\') . DIRECTORY_SEPARATOR . $core_sub;
            if (!is_dir($core_dir) || !is_readable($core_dir)) {
                continue;
            }
            try {
                $it = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($core_dir, RecursiveDirectoryIterator::SKIP_DOTS)
                );
                foreach ($it as $entry) {
                    if (!$entry->isFile()) {
                        continue;
                    }
                    $name = $entry->getFilename();
                    $ext  = strtolower((string) $entry->getExtension());
                    $full = $entry->getPathname();
                    $rel  = lx_security_scan_relative_path($full);
                    $is_dot_php = (strpos($name, '.') === 0 && $name !== '.htaccess');
                    $is_leak    = in_array($ext, ['zip', 'rar', '7z', 'sql', 'bak', 'bk', 'phtml', 'phar', 'suspected'], true);
                    if ($is_dot_php || $is_leak) {
                        $fallback_bad++;
                        $issues[] = [
                            'id'               => 'fs_core_fallback_' . md5($rel),
                            'severity'         => 'critical',
                            'category'         => 'File lạ Core',
                            'scan_stage'       => 'filesystem',
                            'title'            => __('Phát hiện tệp bất thường trong ' . $core_sub . '/: ' . $name, 'lx-landing'),
                            'location'         => $rel,
                            'desc'             => __('Tệp ẩn hoặc tệp nén/thực thi lạ nằm trong thư mục lõi WordPress là dấu hiệu bất thường cần kiểm tra ngay.', 'lx-landing'),
                            'solution'         => __('Nhấn "Xem mã chi tiết" để kiểm tra và xóa ngay nếu không phải tệp hợp lệ.', 'lx-landing'),
                            'snippet'          => lx_security_scan_fs_read_snippet($full),
                            'file_path'        => $full,
                            'relative_path'    => $rel,
                            'can_inspect_file' => true,
                            'can_delete_file'  => true,
                        ];
                        if ($fallback_bad >= 30) {
                            break 2;
                        }
                    }
                }
            } catch (Exception $e) {
                // Bỏ qua
            }
        }
        if ($fallback_bad === 0) {
            $logs[] = ['msg' => 'Quét dự phòng wp-admin/ & wp-includes/: Không phát hiện tệp ẩn, .phtml/.phar hay tệp nén lạ.', 'type' => 'ok'];
        }
    }

    // ── 3. KIỂM SOÁT CHẶT CẤU TRÚC wp-content/ ───────────────────────────────
    $allowed_content_dirs = [
        'themes', 'plugins', 'uploads', 'languages', 'upgrade', 'upgrade-temp-backup',
        'mu-plugins', 'ai1wm-backups', 'litespeed', 'cache', 'wflogs', 'wc-logs',
        'backup-migration', 'backups-dup-lite', 'backups-dup-pro', 'updraft', 'w3tc-config',
    ];
    $known_dropins = [
        'advanced-cache.php', 'object-cache.php', 'db.php', 'db-error.php',
        'maintenance.php', 'fatal-error-handler.php', 'sunrise.php',
    ];

    $content_entries = @scandir(WP_CONTENT_DIR);
    if (is_array($content_entries)) {
        foreach ($content_entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $full = rtrim(WP_CONTENT_DIR, '/\\') . DIRECTORY_SEPARATOR . $entry;
            $rel  = lx_security_scan_relative_path($full);

            if (is_dir($full)) {
                if (!in_array($entry, $allowed_content_dirs, true)) {
                    $sum     = lx_security_scan_fs_inspect_dir_summary($full);
                    $has_php = $sum['php_count'] > 0;
                    $issues[] = [
                        'id'         => 'fs_content_dir_' . md5($entry),
                        'severity'   => $has_php ? 'critical' : 'warning',
                        'category'   => 'Thư mục lạ',
                        'scan_stage' => 'filesystem',
                        'title'      => __('Phát hiện thư mục lạ trong wp-content/: ' . $entry . '/', 'lx-landing'),
                        'location'   => $rel . '/',
                        'desc'       => __('Hệ thống ACF + WooCommerce + LX Theme không tạo thư mục này (chứa ' . $sum['total'] . ' tệp, ' . $sum['php_count'] . ' tệp PHP).', 'lx-landing'),
                        'solution'   => __('Kiểm tra nguồn gốc thư mục; xóa nếu là thư mục dư thừa từ plugin cũ hoặc do xâm nhập tạo ra.', 'lx-landing'),
                        'file_list'  => $sum['sample_files'],
                    ];
                    $logs[] = ['msg' => 'Phát hiện thư mục lạ trong wp-content/: ' . $entry . '/', 'type' => $has_php ? 'crit' : 'warn'];
                }
                continue;
            }

            if ($entry === 'index.php' || $entry === 'debug.log' || $entry === '.htaccess') {
                continue;
            }

            $ext = strtolower((string) pathinfo($entry, PATHINFO_EXTENSION));
            if (in_array($entry, $known_dropins, true)) {
                $issues[] = [
                    'id'               => 'fs_content_dropin_' . md5($entry),
                    'severity'         => 'notice',
                    'category'         => 'WP Drop-in',
                    'scan_stage'       => 'filesystem',
                    'title'            => __('Phát hiện tệp WordPress Drop-in đang hoạt động: ' . $entry, 'lx-landing'),
                    'location'         => $rel,
                    'desc'             => __('Drop-in tự động nạp ở tầng lõi trước plugin (thường do plugin cache tạo ra, nhưng đôi khi tin tặc lợi dụng để cài cửa sau).', 'lx-landing'),
                    'solution'         => __('Nhấn "Xem mã chi tiết" để xác nhận đây là tệp hợp lệ từ plugin cache của bạn.', 'lx-landing'),
                    'snippet'          => lx_security_scan_fs_read_snippet($full),
                    'file_path'        => $full,
                    'relative_path'    => $rel,
                    'can_inspect_file' => true,
                    'can_delete_file'  => false,
                ];
            } elseif (in_array($ext, $exec_exts, true)) {
                $issues[] = [
                    'id'               => 'fs_content_php_' . md5($entry),
                    'severity'         => 'critical',
                    'category'         => 'File lạ wp-content',
                    'scan_stage'       => 'filesystem',
                    'title'            => __('Phát hiện tệp thực thi PHP lạ trực tiếp trong wp-content/: ' . $entry, 'lx-landing'),
                    'location'         => $rel,
                    'desc'             => __('Ngoài index.php và các drop-in hợp lệ, không nên có bất kỳ tệp PHP nào nằm trực tiếp ở cấp 1 thư mục wp-content/.', 'lx-landing'),
                    'solution'         => __('Xem mã chi tiết và xóa tệp ngay nếu không phải của hệ thống.', 'lx-landing'),
                    'snippet'          => lx_security_scan_fs_read_snippet($full),
                    'file_path'        => $full,
                    'relative_path'    => $rel,
                    'can_inspect_file' => true,
                    'can_delete_file'  => true,
                ];
                $logs[] = ['msg' => 'NGUY HIỂM: Tệp PHP lạ trong wp-content/: ' . $entry, 'type' => 'crit'];
            } elseif (in_array($ext, $archive_or_bak_exts, true)) {
                $issues[] = [
                    'id'               => 'fs_content_bak_' . md5($entry),
                    'severity'         => 'warning',
                    'category'         => 'Lộ lọt tệp tin',
                    'scan_stage'       => 'filesystem',
                    'title'            => __('Phát hiện tệp nén / sao lưu công khai trong wp-content/: ' . $entry, 'lx-landing'),
                    'location'         => $rel,
                    'desc'             => __('Tệp nén nằm trong wp-content/ có thể bị tải trực tiếp qua trình duyệt và làm lộ toàn bộ mã nguồn hoặc cơ sở dữ liệu.', 'lx-landing'),
                    'solution'         => __('Nhấn "Xóa tệp ngay" để tránh rò rỉ dữ liệu.', 'lx-landing'),
                    'file_path'        => $full,
                    'relative_path'    => $rel,
                    'can_delete_file'  => true,
                ];
            }
        }
    }

    // ── 4. KIỂM TRA wp-content/themes/ & wp-content/plugins/ & mu-plugins/ ──
    $themes_dir = WP_CONTENT_DIR . '/themes';
    $active_stylesheet = (string) get_stylesheet();
    $active_template   = (string) get_template();
    $unused_themes     = [];

    $theme_entries = is_dir($themes_dir) ? @scandir($themes_dir) : false;
    if (is_array($theme_entries)) {
        foreach ($theme_entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === 'index.php') {
                continue;
            }
            $full = rtrim($themes_dir, '/\\') . DIRECTORY_SEPARATOR . $entry;
            $rel  = lx_security_scan_relative_path($full);

            if (is_dir($full)) {
                if ($entry !== $active_stylesheet && $entry !== $active_template) {
                    $unused_themes[] = $rel . '/';
                }
                continue;
            }

            $ext = strtolower((string) pathinfo($entry, PATHINFO_EXTENSION));
            if (in_array($ext, $archive_or_bak_exts, true)) {
                $size_mb = round(((int) @filesize($full)) / 1048576, 2);
                $issues[] = [
                    'id'              => 'fs_themes_archive_' . md5($entry),
                    'severity'        => 'critical',
                    'category'        => 'Lộ lọt mã nguồn',
                    'scan_stage'      => 'filesystem',
                    'title'           => __('Phát hiện tệp nén giao diện công khai trong wp-content/themes/: ' . $entry . ' (' . $size_mb . ' MB)', 'lx-landing'),
                    'location'        => $rel,
                    'desc'            => __('Bất kỳ ai cũng có thể gõ trực tiếp URL để tải trọn bộ mã nguồn giao diện từ tệp nén này.', 'lx-landing'),
                    'solution'        => __('Nhấn "Xóa tệp ngay" để ngăn lộ mã nguồn theme.', 'lx-landing'),
                    'file_path'       => $full,
                    'relative_path'   => $rel,
                    'can_delete_file' => true,
                ];
                $logs[] = ['msg' => 'NGUY HIỂM: Tệp nén theme công khai tại ' . $rel, 'type' => 'crit'];
            } elseif (in_array($ext, $exec_exts, true)) {
                $issues[] = [
                    'id'               => 'fs_themes_php_' . md5($entry),
                    'severity'         => 'critical',
                    'category'         => 'File lạ Themes',
                    'scan_stage'       => 'filesystem',
                    'title'            => __('Phát hiện tệp PHP lạ nằm trực tiếp trong wp-content/themes/: ' . $entry, 'lx-landing'),
                    'location'         => $rel,
                    'desc'             => __('Thư mục wp-content/themes/ chỉ chứa thư mục theme và tệp index.php bảo vệ. Tệp PHP lẻ ở đây là dấu hiệu bất thường nghiêm trọng.', 'lx-landing'),
                    'solution'         => __('Xem nội dung và nhấn "Xóa tệp ngay".', 'lx-landing'),
                    'snippet'          => lx_security_scan_fs_read_snippet($full),
                    'file_path'        => $full,
                    'relative_path'    => $rel,
                    'can_inspect_file' => true,
                    'can_delete_file'  => true,
                ];
            }
        }
    }

    if (!empty($unused_themes)) {
        $issues[] = [
            'id'         => 'fs_unused_themes',
            'severity'   => 'notice',
            'category'   => 'Giao diện thừa',
            'scan_stage' => 'filesystem',
            'title'      => __('Phát hiện ' . count($unused_themes) . ' giao diện không kích hoạt trong wp-content/themes/', 'lx-landing'),
            'location'   => count($unused_themes) . ' thư mục',
            'desc'       => __('Các giao diện cũ không sử dụng làm tăng bề mặt tấn công nếu chứa lỗ hổng bảo mật chưa cập nhật.', 'lx-landing'),
            'solution'   => __('Gỡ bỏ các giao diện không dùng tại Giao diện -> Giao diện (chỉ giữ lại LX Theme đang chạy).', 'lx-landing'),
            'file_list'  => $unused_themes,
        ];
    }

    // Kiểm tra wp-content/plugins/
    $plugin_entries = is_dir(WP_PLUGIN_DIR) ? @scandir(WP_PLUGIN_DIR) : false;
    if (is_array($plugin_entries)) {
        foreach ($plugin_entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === 'index.php' || $entry === 'hello.php') {
                continue;
            }
            $full = rtrim(WP_PLUGIN_DIR, '/\\') . DIRECTORY_SEPARATOR . $entry;
            $rel  = lx_security_scan_relative_path($full);

            if (is_dir($full)) {
                if (!lx_security_scan_fs_is_valid_plugin_dir($full)) {
                    $sum = lx_security_scan_fs_inspect_dir_summary($full);
                    $issues[] = [
                        'id'         => 'fs_plugin_rogue_dir_' . md5($entry),
                        'severity'   => $sum['php_count'] > 0 ? 'critical' : 'warning',
                        'category'   => 'Thư mục lạ Plugins',
                        'scan_stage' => 'filesystem',
                        'title'      => __('Phát hiện thư mục không có định danh Plugin trong wp-content/plugins/: ' . $entry . '/', 'lx-landing'),
                        'location'   => $rel . '/',
                        'desc'       => __('Thư mục này nằm trong wp-content/plugins/ nhưng không có header "Plugin Name:" hợp lệ của WordPress (chứa ' . $sum['total'] . ' tệp, ' . $sum['php_count'] . ' tệp PHP). Tin tặc hay tạo thư mục giả danh plugin để ẩn mình khỏi danh sách Plugins trong WP Admin.', 'lx-landing'),
                        'solution'   => __('Kiểm tra kỹ danh sách tệp bên dưới và xóa thư mục này nếu không thuộc hệ thống.', 'lx-landing'),
                        'file_list'  => $sum['sample_files'],
                    ];
                    $logs[] = ['msg' => 'NGHI VẤN: Thư mục giả danh plugin trong wp-content/plugins/: ' . $entry . '/', 'type' => 'crit'];
                }
                continue;
            }

            $ext = strtolower((string) pathinfo($entry, PATHINFO_EXTENSION));
            if (in_array($ext, $archive_or_bak_exts, true)) {
                $size_mb = round(((int) @filesize($full)) / 1048576, 2);
                $issues[] = [
                    'id'              => 'fs_plugins_archive_' . md5($entry),
                    'severity'        => 'warning',
                    'category'        => 'Lộ lọt mã nguồn',
                    'scan_stage'      => 'filesystem',
                    'title'           => __('Phát hiện tệp nén plugin công khai trong wp-content/plugins/: ' . $entry . ' (' . $size_mb . ' MB)', 'lx-landing'),
                    'location'        => $rel,
                    'desc'            => __('Tệp nén cài đặt plugin còn sót lại trên máy chủ có thể bị tải trực tiếp qua trình duyệt và làm lộ thông tin bản quyền/phiên bản.', 'lx-landing'),
                    'solution'        => __('Nhấn "Xóa tệp ngay" để dọn sạch tệp nén thừa.', 'lx-landing'),
                    'file_path'       => $full,
                    'relative_path'   => $rel,
                    'can_delete_file' => true,
                ];
                $logs[] = ['msg' => 'Cảnh báo: Tệp nén plugin còn sót tại ' . $rel, 'type' => 'warn'];
            } elseif (in_array($ext, $exec_exts, true)) {
                $head = lx_security_scan_fs_read_snippet($full, 4096);
                if (stripos($head, 'Plugin Name:') === false) {
                    $issues[] = [
                        'id'               => 'fs_plugins_rogue_php_' . md5($entry),
                        'severity'         => 'critical',
                        'category'         => 'File lạ Plugins',
                        'scan_stage'       => 'filesystem',
                        'title'            => __('Phát hiện tệp PHP lạ (không phải plugin) trong wp-content/plugins/: ' . $entry, 'lx-landing'),
                        'location'         => $rel,
                        'desc'             => __('Tệp PHP nằm trực tiếp trong wp-content/plugins/ nhưng không có khai báo WordPress Plugin hợp lệ — dấu hiệu thường gặp của backdoor ẩn.', 'lx-landing'),
                        'solution'         => __('Xem nội dung tệp và nhấn "Xóa tệp ngay" nếu không rõ nguồn gốc.', 'lx-landing'),
                        'snippet'          => lx_security_scan_fs_read_snippet($full),
                        'file_path'        => $full,
                        'relative_path'    => $rel,
                        'can_inspect_file' => true,
                        'can_delete_file'  => true,
                    ];
                }
            }
        }
    }

    // Kiểm tra wp-content/mu-plugins/
    if (defined('WPMU_PLUGIN_DIR') && is_dir(WPMU_PLUGIN_DIR) && is_readable(WPMU_PLUGIN_DIR)) {
        $mu_files = lx_security_scan_find_files_by_extensions(WPMU_PLUGIN_DIR, $exec_exts, 100);
        foreach ($mu_files as $mu_file) {
            if (lx_security_scan_fs_is_dummy_index($mu_file)) {
                continue;
            }
            $rel = lx_security_scan_relative_path($mu_file);
            $issues[] = [
                'id'               => 'fs_mu_plugin_' . md5($rel),
                'severity'         => 'warning',
                'category'         => 'MU-Plugin',
                'scan_stage'       => 'filesystem',
                'title'            => __('Phát hiện tệp tự chạy trong mu-plugins/: ' . basename($mu_file), 'lx-landing'),
                'location'         => $rel,
                'desc'             => __('Tệp trong mu-plugins/ luôn tự động chạy trên mọi trang mà không cần kích hoạt. Hệ thống ACF + Woo + LX Theme mặc định không yêu cầu mu-plugin ẩn.', 'lx-landing'),
                'solution'         => __('Nhấn "Xem mã chi tiết" để xác minh đây là tệp của hosting/quản trị viên; nếu lạ hãy xóa ngay.', 'lx-landing'),
                'snippet'          => lx_security_scan_fs_read_snippet($mu_file),
                'file_path'        => $mu_file,
                'relative_path'    => $rel,
                'can_inspect_file' => true,
                'can_delete_file'  => true,
            ];
            $logs[] = ['msg' => 'Phát hiện tệp trong mu-plugins/: ' . $rel, 'type' => 'warn'];
        }
    }

    // ── 5. KIỂM TRA .htaccess / .user.ini & UPLOADS CHUYÊN SÂU ──────────────
    lx_security_scan_fs_audit_server_configs($issues, $logs);
    lx_security_scan_fs_audit_uploads($scan_type, $issues, $logs);

    // ── 6. ĐỐI CHIẾU BASELINE SNAPSHOT (FILE INTEGRITY MONITOR) ─────────────
    $baseline = lx_security_scan_get_baseline();
    if (!$baseline) {
        $issues[] = [
            'id'              => 'fs_baseline_missing',
            'severity'        => 'notice',
            'category'        => 'Giám sát Baseline',
            'scan_stage'      => 'filesystem',
            'title'           => __('Chưa thiết lập mốc an toàn (Baseline Snapshot) cho LX Theme & thư mục gốc', 'lx-landing'),
            'location'        => 'Baseline FIM (ACF + Woo + LX Theme)',
            'desc'            => __('Khi chốt mốc an toàn sau khi triển khai website, mọi tệp mới sinh ra hoặc tệp trong LX Theme / wp-config.php / .htaccess bị chỉnh sửa trái phép sẽ bị phát hiện ngay lập tức ở các lần quét sau.', 'lx-landing'),
            'solution'        => __('Xử lý xong các tệp lạ (nếu có), sau đó nhấn "Chốt mốc an toàn ngay" để kích hoạt giám sát biến động tệp.', 'lx-landing'),
            'quick_fix'       => 'create_baseline_snapshot',
            'quick_fix_label' => __('Chốt mốc an toàn ngay', 'lx-landing'),
        ];
        $logs[] = ['msg' => 'Chưa có Baseline Snapshot — khuyên dùng nút "Chốt mốc an toàn" để bật giám sát biến động tệp.', 'type' => 'info'];
    } else {
        $logs[]  = ['msg' => 'Đối chiếu trạng thái hiện tại với Baseline Snapshot (' . count($baseline['files']) . ' tệp được giám sát)...', 'type' => 'info'];
        $current = lx_security_scan_build_baseline_snapshot();

        $old_files = isset($baseline['files']) && is_array($baseline['files']) ? $baseline['files'] : [];
        $old_dirs  = isset($baseline['dirs']) && is_array($baseline['dirs']) ? array_flip($baseline['dirs']) : [];

        $added_files    = [];
        $modified_files = [];
        $added_dirs     = [];

        foreach ($current['dirs'] as $d) {
            if (!isset($old_dirs[$d])) {
                $added_dirs[] = $d;
            }
        }

        foreach ($current['files'] as $rel => $meta) {
            if (!isset($old_files[$rel])) {
                $added_files[$rel] = $meta;
            } elseif (($old_files[$rel]['hash'] ?? '') !== $meta['hash']) {
                $modified_files[$rel] = [
                    'old' => $old_files[$rel],
                    'new' => $meta,
                ];
            }
        }

        // Báo thư mục mới sinh ra sau mốc Baseline
        foreach (array_slice($added_dirs, 0, 15) as $new_dir) {
            $abs_dir = rtrim(ABSPATH, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $new_dir);
            $sum     = lx_security_scan_fs_inspect_dir_summary($abs_dir);
            $issues[] = [
                'id'         => 'fs_fim_dir_' . md5($new_dir),
                'severity'   => $sum['php_count'] > 0 ? 'critical' : 'warning',
                'category'   => 'Biến động Baseline',
                'scan_stage' => 'filesystem',
                'title'      => __('Thư mục mới sinh ra sau mốc an toàn: ' . $new_dir . '/', 'lx-landing'),
                'location'   => $new_dir . '/',
                'desc'       => __('Thư mục này chưa tồn tại khi bạn chốt mốc Baseline gần nhất (hiện có ' . $sum['total'] . ' tệp, ' . $sum['php_count'] . ' tệp PHP).', 'lx-landing'),
                'solution'   => __('Nếu là plugin/thư mục bạn mới cài đặt hợp lệ, hãy bấm "Chốt mốc an toàn (Baseline)" trên đầu trang để cập nhật.', 'lx-landing'),
                'file_list'  => $sum['sample_files'],
            ];
            $logs[] = ['msg' => 'FIM: Thư mục mới sinh ra: ' . $new_dir . '/', 'type' => $sum['php_count'] > 0 ? 'crit' : 'warn'];
        }

        // Báo file mới sinh ra sau mốc Baseline (tối đa 25 thẻ chi tiết, vượt quá sẽ gộp tóm tắt)
        $added_shown = 0;
        $added_overflow = [];
        foreach ($added_files as $rel => $meta) {
            $abs = rtrim(ABSPATH, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
            $ext = strtolower((string) pathinfo($rel, PATHINFO_EXTENSION));
            $is_critical = in_array($ext, $exec_exts, true) || basename($rel) === '.htaccess' || basename($rel) === '.user.ini';

            if ($added_shown < 25) {
                $added_shown++;
                $issues[] = [
                    'id'                 => 'fs_fim_added_' . md5($rel),
                    'severity'           => $is_critical ? 'critical' : 'warning',
                    'category'           => 'File mới (Baseline)',
                    'scan_stage'         => 'filesystem',
                    'title'              => __('Tệp mới sinh ra ngoài mốc an toàn: ' . basename($rel), 'lx-landing'),
                    'location'           => $rel,
                    'desc'               => __('Tệp này xuất hiện mới từ ' . date_i18n('d/m/Y H:i', $meta['mtime']) . ' (' . number_format($meta['size']) . ' bytes) sau lần chốt mốc an toàn gần nhất.', 'lx-landing'),
                    'solution'           => __('Nhấn "Xem mã chi tiết" để kiểm tra. Nếu do bạn tự thêm, bấm "Tin cậy (Cập nhật mốc)"; nếu tệp lạ, bấm "Xóa tệp ngay".', 'lx-landing'),
                    'snippet'            => lx_security_scan_fs_read_snippet($abs),
                    'file_path'          => $abs,
                    'relative_path'      => $rel,
                    'can_inspect_file'   => true,
                    'can_delete_file'    => true,
                    'can_trust_baseline' => true,
                ];
            } else {
                $added_overflow[] = $rel;
            }
        }
        if (!empty($added_overflow)) {
            $issues[] = [
                'id'         => 'fs_fim_added_overflow',
                'severity'   => 'warning',
                'category'   => 'File mới (Baseline)',
                'scan_stage' => 'filesystem',
                'title'      => __('Còn thêm ' . count($added_overflow) . ' tệp mới sinh ra ngoài mốc Baseline', 'lx-landing'),
                'location'   => count($added_overflow) . ' tệp',
                'desc'       => __('Có nhiều tệp mới được thêm sau lần chốt Baseline (thường xảy ra sau khi nâng cấp theme/plugin).', 'lx-landing'),
                'solution'   => __('Kiểm tra danh sách bên dưới; nếu là bản cập nhật hợp lệ của bạn, nhấn "Chốt mốc an toàn (Baseline)" trên đầu trang.', 'lx-landing'),
                'file_list'  => $added_overflow,
            ];
        }

        // Báo file bị thay đổi nội dung so với Baseline
        $mod_shown = 0;
        $mod_overflow = [];
        foreach ($modified_files as $rel => $pair) {
            $abs = rtrim(ABSPATH, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
            $is_sensitive = in_array($rel, ['wp-config.php', '.htaccess', 'index.php'], true)
                || strpos($rel, '/functions.php') !== false
                || strpos($rel, '/inc/') !== false
                || strpos($rel, '/inc-woo/') !== false
                || strpos($rel, 'wp-content/mu-plugins/') === 0;

            if ($mod_shown < 25) {
                $mod_shown++;
                $issues[] = [
                    'id'                 => 'fs_fim_mod_' . md5($rel),
                    'severity'           => $is_sensitive ? 'critical' : 'warning',
                    'category'           => 'File sửa đổi (Baseline)',
                    'scan_stage'         => 'filesystem',
                    'title'              => __('Tệp bị thay đổi nội dung so với mốc an toàn: ' . basename($rel), 'lx-landing'),
                    'location'           => $rel,
                    'desc'               => __('Mã băm MD5 của tệp đã thay đổi vào lúc ' . date_i18n('d/m/Y H:i', $pair['new']['mtime']) . ' (kích thước: ' . number_format((int) $pair['old']['size']) . ' -> ' . number_format((int) $pair['new']['size']) . ' bytes).', 'lx-landing'),
                    'solution'           => __('Nếu bạn vừa chỉnh sửa mã nguồn hợp lệ, bấm "Tin cậy (Cập nhật mốc)". Nếu không chỉnh sửa, hãy xem mã chi tiết ngay để kiểm tra backdoor.', 'lx-landing'),
                    'snippet'            => lx_security_scan_fs_read_snippet($abs),
                    'file_path'          => $abs,
                    'relative_path'      => $rel,
                    'can_inspect_file'   => true,
                    'can_delete_file'    => false,
                    'can_trust_baseline' => true,
                ];
            } else {
                $mod_overflow[] = $rel;
            }
        }
        if (!empty($mod_overflow)) {
            $issues[] = [
                'id'         => 'fs_fim_mod_overflow',
                'severity'   => 'warning',
                'category'   => 'File sửa đổi (Baseline)',
                'scan_stage' => 'filesystem',
                'title'      => __('Còn thêm ' . count($mod_overflow) . ' tệp đã thay đổi so với Baseline', 'lx-landing'),
                'location'   => count($mod_overflow) . ' tệp',
                'desc'       => __('Các tệp dưới đây có mã băm MD5 khác với thời điểm chốt mốc an toàn.', 'lx-landing'),
                'solution'   => __('Nếu đây là bản cập nhật code chủ đích của bạn, bấm "Chốt mốc an toàn (Baseline)" để cập nhật mốc mới.', 'lx-landing'),
                'file_list'  => $mod_overflow,
            ];
        }

        if (empty($added_dirs) && empty($added_files) && empty($modified_files)) {
            $logs[] = ['msg' => 'Baseline FIM an toàn 100%: Không có tệp mới hay chỉnh sửa bất thường nào kể từ lần chốt mốc.', 'type' => 'ok'];
        } else {
            $logs[] = [
                'msg'  => 'FIM phát hiện biến động so với Baseline: ' . count($added_dirs) . ' thư mục mới, ' . count($added_files) . ' tệp mới, ' . count($modified_files) . ' tệp thay đổi.',
                'type' => 'crit',
            ];
        }
    }

    return ['issues' => $issues, 'logs' => $logs];
}

/**
 * AJAX: Chụp và lưu mốc an toàn Baseline Snapshot mới.
 */
function lx_security_scan_ajax_save_baseline()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['msg' => __('Không đủ quyền hạn.', 'lx-landing')]);
    }
    check_ajax_referer('lx_security_scan_nonce', 'nonce');

    $snapshot = lx_security_scan_save_baseline();
    lx_security_scan_remove_issue_from_stored('fs_baseline_missing');

    wp_send_json_success([
        'msg'        => __('Đã chốt mốc an toàn (Baseline) thành công cho ', 'lx-landing') . count($snapshot['files']) . __(' tệp và ', 'lx-landing') . count($snapshot['dirs']) . __(' thư mục!', 'lx-landing'),
        'file_count' => count($snapshot['files']),
        'dir_count'  => count($snapshot['dirs']),
        'time_text'  => date_i18n('d/m/Y H:i', $snapshot['created_at']),
    ]);
}
add_action('wp_ajax_lx_security_scan_save_baseline', 'lx_security_scan_ajax_save_baseline');

/**
 * AJAX: Tin cậy 1 tệp cụ thể (cập nhật hash của tệp đó vào Baseline và gỡ cảnh báo).
 */
function lx_security_scan_ajax_trust_file()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['msg' => __('Không đủ quyền hạn.', 'lx-landing')]);
    }
    check_ajax_referer('lx_security_scan_nonce', 'nonce');

    $rel_path = isset($_POST['rel_path']) ? ltrim(wp_normalize_path(sanitize_text_field(wp_unslash($_POST['rel_path']))), '/') : '';
    $issue_id = isset($_POST['issue_id']) ? sanitize_text_field(wp_unslash($_POST['issue_id'])) : '';

    if ($rel_path === '' || strpos($rel_path, '..') !== false) {
        wp_send_json_error(['msg' => __('Đường dẫn tệp không hợp lệ.', 'lx-landing')]);
    }

    $abs_path  = realpath(rtrim(ABSPATH, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel_path));
    $real_root = realpath(ABSPATH);
    if (!$abs_path || !$real_root || strpos(wp_normalize_path($abs_path), wp_normalize_path($real_root) . '/') !== 0 || !is_file($abs_path)) {
        wp_send_json_error(['msg' => __('Tệp không tồn tại trong phạm vi WordPress.', 'lx-landing')]);
    }

    $baseline = lx_security_scan_get_baseline();
    if (!$baseline) {
        $baseline = lx_security_scan_build_baseline_snapshot();
    }

    $hash = @md5_file($abs_path);
    if (!$hash) {
        wp_send_json_error(['msg' => __('Không thể đọc mã băm tệp tin.', 'lx-landing')]);
    }

    $baseline['files'][$rel_path] = [
        'hash'  => $hash,
        'size'  => (int) @filesize($abs_path),
        'mtime' => (int) @filemtime($abs_path),
    ];

    update_option('lx_security_scan_baseline', $baseline, false);
    if ($issue_id !== '') {
        lx_security_scan_remove_issue_from_stored($issue_id);
    }

    wp_send_json_success(['msg' => __('Đã đánh dấu tin cậy và cập nhật tệp vào mốc Baseline.', 'lx-landing')]);
}
add_action('wp_ajax_lx_security_scan_trust_file', 'lx_security_scan_ajax_trust_file');

/**
 * AJAX: Xem trước toàn bộ nội dung tệp nghi vấn (tối đa 16KB, an toàn UTF-8, chặn đọc wp-config.php).
 */
function lx_security_scan_ajax_inspect_file()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['msg' => __('Không đủ quyền hạn.', 'lx-landing')]);
    }
    check_ajax_referer('lx_security_scan_nonce', 'nonce');

    $rel_path = isset($_POST['rel_path']) ? ltrim(wp_normalize_path(sanitize_text_field(wp_unslash($_POST['rel_path']))), '/') : '';
    if ($rel_path === '' || strpos($rel_path, '..') !== false) {
        wp_send_json_error(['msg' => __('Đường dẫn tệp không hợp lệ.', 'lx-landing')]);
    }

    if (basename($rel_path) === 'wp-config.php') {
        wp_send_json_error(['msg' => __('Vì lý do bảo mật, không hiển thị nội dung wp-config.php trực tiếp qua trình duyệt.', 'lx-landing')]);
    }

    $abs_path  = realpath(rtrim(ABSPATH, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel_path));
    $real_root = realpath(ABSPATH);
    if (!$abs_path || !$real_root || strpos(wp_normalize_path($abs_path), wp_normalize_path($real_root) . '/') !== 0 || !is_file($abs_path) || !is_readable($abs_path)) {
        wp_send_json_error(['msg' => __('Không tìm thấy hoặc không có quyền đọc tệp.', 'lx-landing')]);
    }

    $fsize   = (int) @filesize($abs_path);
    $mtime   = (int) @filemtime($abs_path);
    $max_len = 16384;
    $fp      = @fopen($abs_path, 'rb');
    $content = $fp ? (string) @fread($fp, $max_len) : '';
    if ($fp) {
        @fclose($fp);
    }

    if (strpos($content, "\0") !== false) {
        $content = __('[Tệp nhị phân — không thể hiển thị dạng văn bản thuần. Kích thước: ', 'lx-landing') . number_format($fsize) . ' bytes]';
    } elseif ($fsize > $max_len) {
        $content .= "\n\n... [" . __('Đã cắt bớt ở 16 KB đầu tiên / tổng ', 'lx-landing') . number_format($fsize) . ' bytes]';
    }

    wp_send_json_success([
        'rel_path' => $rel_path,
        'size'     => number_format($fsize) . ' bytes',
        'mtime'    => date_i18n('d/m/Y H:i:s', $mtime),
        'content'  => $content,
    ]);
}
add_action('wp_ajax_lx_security_scan_inspect_file', 'lx_security_scan_ajax_inspect_file');
