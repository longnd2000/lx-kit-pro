<?php
/**
 * Frontend developer signature shown in the browser console.
 *
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Print the theme author's contact card on public frontend pages only.
 */
function lx_print_developer_console_card()
{
    if (is_admin() || wp_doing_ajax() || wp_doing_cron()) {
        return;
    }

    $profile = apply_filters('lx_developer_console_profile', [
        'brand'   => 'Long Xemer',
        'service' => 'WordPress Development • Landing Page • WooCommerce',
        'cta'     => 'Bạn cần xây dựng hoặc tối ưu website WordPress? Hãy kết nối với tôi!',
        'website' => 'Website: https://longxemer.com',
        'zalo'    => 'Zalo: 081 5483 669 • https://zalo.me/0815483669',
        'github'  => 'GitHub: https://github.com/longnd2000',
    ]);

    if (!is_array($profile)) {
        return;
    }

    $brand   = wp_json_encode((string) ($profile['brand'] ?? ''));
    $service = wp_json_encode((string) ($profile['service'] ?? ''));
    $cta     = wp_json_encode((string) ($profile['cta'] ?? ''));
    $website = wp_json_encode((string) ($profile['website'] ?? ''));
    $zalo    = wp_json_encode((string) ($profile['zalo'] ?? ''));
    $github  = wp_json_encode((string) ($profile['github'] ?? ''));
    ?>
    <script id="lx-developer-console-card">
    (function () {
        if (!window.console || window.__lxDeveloperCardShown) return;
        window.__lxDeveloperCardShown = true;

        console.log(
            '%c  ✦  ' + <?php echo $brand; ?> + '  ✦  %c\n\n' +
            '%c' + <?php echo $service; ?> + '%c\n' +
            '%c' + <?php echo $cta; ?> + '%c\n\n' +
            '%c  🌐  ' + <?php echo $website; ?> + '  %c\n' +
            '%c  💬  ' + <?php echo $zalo; ?> + '  %c\n' +
            '%c  ◈  ' + <?php echo $github; ?> + '  %c\n ',
            'background:#2563eb;color:#fff;font-size:20px;font-weight:800;padding:10px 14px;border-radius:8px 8px 0 0;letter-spacing:.5px;',
            'background:#eff6ff;color:#2563eb;padding:10px 0;',
            'background:#eff6ff;color:#0f172a;font-size:13px;font-weight:700;padding:4px 14px;',
            'background:#eff6ff;color:#0f172a;padding:4px 0;',
            'background:#eff6ff;color:#059669;font-size:13px;font-weight:700;padding:5px 14px;',
            'background:#eff6ff;color:#0f172a;padding:5px 0;',
            'background:#eff6ff;color:#1d4ed8;font-size:13px;font-weight:700;padding:4px 14px;',
            'background:#eff6ff;color:#0f172a;padding:4px 0;',
            'background:#eff6ff;color:#0284c7;font-size:13px;font-weight:700;padding:4px 14px;',
            'background:#eff6ff;color:#0f172a;padding:4px 0;',
            'background:#eff6ff;color:#475569;font-size:12px;padding:4px 14px 10px;border-radius:0 0 8px 8px;',
            'background:#eff6ff;color:#0f172a;padding:4px 0 10px;'
        );
    }());
    </script>
    <?php
}
add_action('wp_footer', 'lx_print_developer_console_card', 100);
