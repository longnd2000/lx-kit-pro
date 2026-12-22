<?php
/**
 * LX Kit Pro — Extension Modules Loader
 *
 * Chỉ nạp các công cụ hỗ trợ & mở rộng không làm thay đổi giao diện UI của theme.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

$is_admin = is_admin();
$is_ajax  = wp_doing_ajax();
$is_cron  = wp_doing_cron();
$is_cli   = (php_sapi_name() === 'cli');

// ── 1. Core Extension Modules ───────────────────────────────────
$core_modules = [
    'kit-helpers.php'        => true,
    'kit-options.php'        => true,
    'kit-settings-schema.php'=> true,
    'fa-icon-picker.php'     => true,
    'security.php'           => true,
    'custom-code.php'        => true,
    'unfiltered-html.php'    => true,
    'no-category-base.php'   => true,
    'disk-quota.php'         => true,
    'upload-image-limit.php' => true,
    'image-optimizer.php'    => true,
    'litespeed-compat.php'   => true,
    'smart-translate.php'    => true,
    'conversion-widgets.php' => true,
    'chatbot-ajax.php'       => true,
    'chatbot-lead.php'       => true,
    'form-builder.php'       => true,
    'form-handler.php'       => true,
    'contact-form.php'       => true,
    'lead-inbox.php'         => true,
    'lx-cerber.php'          => true,
    'plugin-updater.php'     => true,
];

// Frontend-only developer card
$frontend_modules = [];
if (!$is_admin && !$is_ajax && !$is_cron) {
    $frontend_modules = [
        'developer-console.php' => true,
    ];
}

// ── 2. Admin / Security / Tooling Modules ───────────────────────
$admin_modules = [];
if ($is_admin || $is_ajax || $is_cron || $is_cli) {
    $admin_modules = [
        'admin-optimizer.php'          => true,
        'admin.php'                    => true,
        'global-ai-scanner.php'        => true,
        'general-pin-lock.php'         => true,
        'plugins.php'                  => true,
        'theme-zipper.php'             => true,
        'media-cleaner.php'            => true,
        'auto-update-plugins.php'      => true,
        'post-demo.php'                => true,
        'form-tools.php'               => true,
        'cf7-ai-mail.php'              => true,
        'post-editor-defaults.php'     => true,
        'yoast-ai.php'                 => true,
        'admin-seo-check.php'          => true,
        'activity-log.php'             => true,
        'cerber-whitelabel.php'        => true,
        'security-scan.php'            => true,
        'security-scan-filesystem.php' => true,
        'maintenance-upsell.php'       => true,
        'litespeed-importer.php'       => true,
        'wp-reset.php'                 => true,
    ];
}

// ── 3. Emergency Access ─────────────────────────────────────────
$request_path = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
if ($is_admin || strpos($request_path, 'reset-admin') !== false) {
    $admin_modules['emergency-access.php'] = true;
}

$all_modules_to_load = array_merge($core_modules, $frontend_modules, $admin_modules);

foreach ($all_modules_to_load as $file => $should_load) {
    if (!$should_load) {
        continue;
    }

    $file_path = __DIR__ . '/' . $file;
    if (file_exists($file_path)) {
        require_once $file_path;
    }
}
