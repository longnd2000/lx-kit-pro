<?php
/**
 * FontAwesome 6.4.2 Free Icon Catalog Helper (Standalone, Zero ACF Dependency)
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('lx_kit_get_fontawesome_icons_catalog')) {
    /**
     * Đọc danh sách đầy đủ icon FontAwesome từ assets/data/fontawesome-icons.json (static cache).
     *
     * @return array<int, array{c: string, l: string, s: string, k: string}>
     */
    function lx_kit_get_fontawesome_icons_catalog()
    {
        static $catalog = null;
        if ($catalog !== null) {
            return $catalog;
        }

        $json_file = LX_KIT_PRO_PATH . 'assets/data/fontawesome-icons.json';
        if (!file_exists($json_file)) {
            $catalog = [];
            return $catalog;
        }

        $raw     = file_get_contents($json_file);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $catalog = is_array($decoded) ? $decoded : [];

        return $catalog;
    }
}

add_action('after_setup_theme', function () {
    if (!function_exists('lx_get_fontawesome_icons_catalog')) {
        function lx_get_fontawesome_icons_catalog()
        {
            return lx_kit_get_fontawesome_icons_catalog();
        }
    }
}, 5);
