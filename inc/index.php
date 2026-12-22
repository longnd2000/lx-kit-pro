<?php
/**
 * LX Kit Pro — Extension Modules Loader (License-Gated)
 *
 * Ban đầu ẩn 100% các module chức năng — chỉ nạp lõi License & Self Auto-Updater.
 * Các module chỉ được nạp và hiển thị khi có trong danh sách được cấp phép của License Key.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

// ── 0. Core Infrastructure (Helpers, License Gate, Menu Shell & Updater) ──
$infra_modules = [
    'kit-helpers.php',
    'license-manager.php',
    'kit-options.php',
    'plugin-updater.php',
];

foreach ($infra_modules as $infra_file) {
    $infra_path = __DIR__ . '/' . $infra_file;
    if (file_exists($infra_path)) {
        require_once $infra_path;
    }
}

$is_admin = is_admin();
$is_ajax  = wp_doing_ajax();
$is_cron  = wp_doing_cron();
$is_cli   = (php_sapi_name() === 'cli');
$is_back  = ($is_admin || $is_ajax || $is_cron || $is_cli);

$request_path = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';

// Kiểm tra quyền từng module theo License Key hiện tại
$has_admin_opt    = lx_kit_is_module_enabled('admin_optimizer');
$has_admin_ui     = lx_kit_is_module_enabled('admin_menu_ui');
$has_cf7_tr       = lx_kit_is_module_enabled('cf7_auto_translate');
$has_cf7_ai       = lx_kit_is_module_enabled('cf7_ai_mail');
$has_disk_quota   = lx_kit_is_module_enabled('disk_quota');
$has_img_limit    = lx_kit_is_module_enabled('upload_image_limit');
$has_media_opt    = lx_kit_is_module_enabled('media_optimizer');
$has_custom_ls    = lx_kit_is_module_enabled('custom_code_litespeed');
$has_dev_tools    = lx_kit_is_module_enabled('dev_maintenance_tools');
$has_wp_reset     = lx_kit_is_module_enabled('wp_reset');
$has_sec_cerber   = lx_kit_is_module_enabled('security_cerber');
$has_pin_lock     = lx_kit_is_module_enabled('general_pin_lock');
$has_sec_scan     = lx_kit_is_module_enabled('security_scanner');
$has_global_ai    = lx_kit_is_module_enabled('global_ai');
$has_seo_tools    = lx_kit_is_module_enabled('seo_tools');
$has_translate    = lx_kit_is_module_enabled('smart_translate');
$has_post_demo    = lx_kit_is_module_enabled('post_demo');
$has_form_lead    = lx_kit_is_module_enabled('form_lead_inbox');
$has_chatbot      = lx_kit_is_module_enabled('chatbot_conversion');

// ── 1. Settings Schema (chỉ nạp khi có module dùng trang Cài đặt chung) ──
$modules_to_load = [];
if ($is_back && lx_kit_has_general_settings()) {
    $modules_to_load['kit-settings-schema.php'] = true;
}

// ── 2. Core Extension Modules (theo từng module đã mở khóa) ─────────────
$modules_to_load = array_merge($modules_to_load, [
    'fa-icon-picker.php'     => ($has_form_lead || $has_chatbot),
    'security.php'           => $has_sec_cerber,
    'lx-cerber.php'          => $has_sec_cerber,
    'custom-code.php'        => $has_custom_ls,
    'unfiltered-html.php'    => $has_custom_ls,
    'litespeed-compat.php'   => $has_custom_ls,
    'no-category-base.php'   => $has_seo_tools,
    'disk-quota.php'         => $has_disk_quota,
    'upload-image-limit.php' => $has_img_limit,
    'image-optimizer.php'    => $has_media_opt,
    'smart-translate.php'    => $has_translate,
    'conversion-widgets.php' => $has_chatbot,
    'chatbot-ajax.php'       => $has_chatbot,
    'chatbot-lead.php'       => $has_chatbot,
    'form-builder.php'       => $has_form_lead,
    'lead-inbox.php'         => $has_form_lead,
]);

// Frontend-only developer card
if (!$is_admin && !$is_ajax && !$is_cron) {
    $modules_to_load['developer-console.php'] = $has_dev_tools;
}

// ── 3. Admin / Security / Tooling Modules ───────────────────────────────
if ($is_back) {
    $modules_to_load = array_merge($modules_to_load, [
        'admin-optimizer.php'          => $has_admin_opt,
        'admin.php'                    => $has_admin_ui,
        'post-editor-defaults.php'     => $has_admin_ui,
        'cf7-auto-translate.php'       => $has_cf7_tr,
        'cf7-ai-mail.php'              => $has_cf7_ai,
        'global-ai-scanner.php'        => $has_global_ai,
        'general-pin-lock.php'         => $has_pin_lock,
        'activity-log.php'             => $has_sec_cerber,
        'cerber-whitelabel.php'        => $has_sec_cerber,
        'security-scan.php'            => $has_sec_scan,
        'security-scan-filesystem.php' => $has_sec_scan,
        'media-cleaner.php'            => $has_media_opt,
        'litespeed-importer.php'       => $has_custom_ls,
        'plugins.php'                  => $has_dev_tools,
        'theme-zipper.php'             => $has_dev_tools,
        'auto-update-plugins.php'      => $has_dev_tools,
        'maintenance-upsell.php'       => $has_dev_tools,
        'wp-reset.php'                 => $has_wp_reset,
        'post-demo.php'                => $has_post_demo,
        'yoast-ai.php'                 => $has_seo_tools,
        'admin-seo-check.php'          => $has_seo_tools,
    ]);
}

// ── 4. Emergency Access ─────────────────────────────────────────────────
if ($is_admin || strpos($request_path, 'reset-admin') !== false) {
    $modules_to_load['emergency-access.php'] = $has_sec_cerber;
}

foreach ($modules_to_load as $file => $should_load) {
    if (!$should_load) {
        continue;
    }

    $file_path = __DIR__ . '/' . $file;
    if (file_exists($file_path)) {
        require_once $file_path;
    }
}

// ── 5. Theme-Shared Form Modules (trì hoãn sau after_setup_theme để tránh đụng hàm với theme LX Landing) ──
if ($has_form_lead) {
    add_action('after_setup_theme', function () use ($is_back) {
        if (!function_exists('lx_translate_text_gtx')) {
            $path = __DIR__ . '/form-handler.php';
            if (file_exists($path)) {
                require_once $path;
            }
        } elseif (class_exists('WPCF7')) {
            if (function_exists('lx_sync_to_cf7_acf_hook') && !has_action('lx_kit/save_post', 'lx_sync_to_cf7_acf_hook')) {
                add_action('lx_kit/save_post', 'lx_sync_to_cf7_acf_hook', 20);
            }
            if (function_exists('lx_auto_translate_lx_form_on_save') && !has_action('lx_kit/save_post', 'lx_auto_translate_lx_form_on_save')) {
                add_action('lx_kit/save_post', 'lx_auto_translate_lx_form_on_save', 99);
            }
        }

        if (!function_exists('lx_handle_homepage_contact_submission')) {
            $path = __DIR__ . '/contact-form.php';
            if (file_exists($path)) {
                require_once $path;
            }
        }

        if ($is_back && !class_exists('LX_Form_Tools')) {
            $path = __DIR__ . '/form-tools.php';
            if (file_exists($path)) {
                require_once $path;
            }
        }
    }, 20);
}
