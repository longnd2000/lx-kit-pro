<?php
/**
 * Theme Zipper Utility
 *
 * Zips the active theme while excluding unnecessary/agent folders.
 *
 * @package lx-landing
 */

if (!defined('ABSPATH')) {
    exit;
}

function lx_pclzip_filter_callback($p_event, &$p_header) {
    $stored_filename = str_replace('\\', '/', $p_header['stored_filename']);

    if (
        strpos($stored_filename, 'lx-landing/.git/') === 0 || $stored_filename === 'lx-landing/.git' ||
        strpos($stored_filename, 'lx-landing/.agent/') === 0 || $stored_filename === 'lx-landing/.agent' ||
        strpos($stored_filename, 'lx-landing/.agents/') === 0 || $stored_filename === 'lx-landing/.agents' ||
        strpos($stored_filename, 'lx-landing/graphify-out/') === 0 || $stored_filename === 'lx-landing/graphify-out' ||
        strpos($stored_filename, 'lx-landing/assets/scss/') === 0 || $stored_filename === 'lx-landing/assets/scss' ||
        strpos($stored_filename, 'lx-landing/importer/') === 0 || $stored_filename === 'lx-landing/importer'
    ) {
        return 0;
    }

    $filename = basename($p_header['filename']);
    if (in_array($filename, ['check_zip.php', 'run_zip.php', 'zip_debug.txt', 'php_error.log', 'README.md'], true)) {
        return 0;
    }

    if (in_array(strtolower(pathinfo($filename, PATHINFO_EXTENSION)), ['zip', 'map'], true)) {
        return 0;
    }

    return 1;
}

/**
 * Zip the active theme.
 * Excludes .agent directory and assets/scss directory.
 *
 * @return string|WP_Error Path to the generated ZIP file.
 */
function lx_zip_theme()
{
    $theme_dir = get_stylesheet_directory();
    $theme_slug = 'lx-landing';

    $upload_dir = wp_upload_dir();
    $temp_dir = trailingslashit($upload_dir['basedir']);
    
    // Ensure the temp directory exists to prevent creation errors
    if (!file_exists($temp_dir)) {
        wp_mkdir_p($temp_dir);
    }

    // Clear any old zip files to free up space before creating a new one
    $old_zips = glob($temp_dir . 'lx-theme-*.zip');
    if (is_array($old_zips)) {
        foreach ($old_zips as $old_zip) {
            if (file_exists($old_zip)) {
                @unlink($old_zip);
            }
        }
    }
    $old_landing_zips = glob($temp_dir . 'lx-landing-*.zip');
    if (is_array($old_landing_zips)) {
        foreach ($old_landing_zips as $old_zip) {
            if (file_exists($old_zip)) {
                @unlink($old_zip);
            }
        }
    }

    // Use a unique filename to prevent file lock issues
    $zip_file = wp_normalize_path($temp_dir . 'lx-theme-' . date('YmdHis') . '.zip');

    if (file_exists($zip_file)) {
        @unlink($zip_file);
    }

    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($zip_file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return new WP_Error('zip_open_failed', __('Không thể tạo hoặc ghi đè file ZIP.', 'lx-landing'));
        }

        try {
            $directory = new RecursiveDirectoryIterator($theme_dir, RecursiveDirectoryIterator::SKIP_DOTS);
            $filter = new RecursiveCallbackFilterIterator($directory, function ($current, $key, $iterator) use ($theme_dir) {
                $file_path = $current->getRealPath();
                if (!$file_path) {
                    return false;
                }
                $relative_path = substr($file_path, strlen($theme_dir) + 1);
                $relative_path = str_replace('\\', '/', $relative_path);

                if ($current->isDir()) {
                    $excluded_dirs = ['.git', '.agent', '.agents', 'graphify-out', 'assets/scss', 'importer'];
                    foreach ($excluded_dirs as $ex_dir) {
                        if ($relative_path === $ex_dir || strpos($relative_path, $ex_dir . '/') === 0) {
                            return false;
                        }
                    }
                } else {
                    $filename = $current->getFilename();
                    if (in_array($filename, ['check_zip.php', 'run_zip.php', 'zip_debug.txt', 'php_error.log', 'README.md'], true)) {
                        return false;
                    }
                    if (in_array(strtolower(pathinfo($filename, PATHINFO_EXTENSION)), ['zip', 'map'], true)) {
                        return false;
                    }
                }
                return true;
            });

            $files = new RecursiveIteratorIterator($filter, RecursiveIteratorIterator::LEAVES_ONLY);

            foreach ($files as $name => $file) {
                $file_path = $file->getRealPath();
                if (!$file_path) {
                    continue;
                }

                $relative_path = substr($file_path, strlen($theme_dir) + 1);
                $relative_path = str_replace('\\', '/', $relative_path);

                $zip_path = $theme_slug . '/' . $relative_path;
                
                if (!$zip->addFile($file_path, $zip_path)) {
                    return new WP_Error('zip_add_failed', sprintf(__('Không thể thêm file %s vào file ZIP.', 'lx-landing'), $relative_path));
                }
            }

            if (!$zip->close()) {
                return new WP_Error('zip_close_failed', __('Không thể hoàn tất và lưu file ZIP.', 'lx-landing'));
            }

        } catch (Exception $e) {
            return new WP_Error('zip_exception', sprintf(__('Lỗi ngoại lệ: %s', 'lx-landing'), $e->getMessage()));
        }

        return $zip_file;
    } else {
        if (!class_exists('PclZip')) {
            require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
        }

        if (!class_exists('PclZip')) {
            return new WP_Error('zip_missing', __('Cả thư viện ZipArchive và PclZip đều không khả dụng trên server này.', 'lx-landing'));
        }

        $zip = new PclZip($zip_file);

        $v_list = $zip->create(
            $theme_dir,
            PCLZIP_OPT_REMOVE_PATH, $theme_dir,
            PCLZIP_OPT_ADD_PATH, $theme_slug,
            PCLZIP_CB_PRE_ADD, 'lx_pclzip_filter_callback'
        );

        if ($v_list == 0) {
            return new WP_Error('zip_create_failed', sprintf(__('Lỗi khi tạo file ZIP bằng PclZip: %s', 'lx-landing'), $zip->errorInfo(true)));
        }

        return $zip_file;
    }
}

/**
 * Clean up theme zip files older than 5 minutes on admin init.
 */
function lx_cleanup_old_theme_zips() {
    if (!is_admin() || !function_exists('lx_is_local') || !lx_is_local()) {
        return;
    }

    // Clean up when visiting the plugins page to keep things tidy
    if (isset($_GET['page']) && in_array($_GET['page'], ['lx-kit-pro-plugins', 'lx-landing-plugins'], true)) {
        $upload_dir = wp_upload_dir();
        $temp_dir = trailingslashit($upload_dir['basedir']);
        
        $patterns = ['lx-theme-*.zip', 'lx-landing-*.zip'];
        $now = time();
        
        foreach ($patterns as $pattern) {
            $files = glob($temp_dir . $pattern);
            if (is_array($files)) {
                foreach ($files as $file) {
                    if (file_exists($file)) {
                        // Delete if older than 5 minutes (300 seconds)
                        if ($now - filemtime($file) > 300) {
                            @unlink($file);
                        }
                    }
                }
            }
        }
    }
}
add_action('admin_init', 'lx_cleanup_old_theme_zips');
