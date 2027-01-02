<?php
/**
 * LX Page Builder — Standalone Header Template (10 Styles: style-1 .. style-10)
 *
 * Biến đầu vào: $hf_settings (từ LX_PB_Header_Footer::render_header()).
 * Độc lập hoàn toàn — không phụ thuộc Bootstrap, ACF Pro hay theme lx-landing.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

$s            = isset($hf_settings) && is_array($hf_settings) ? $hf_settings : LX_PB_Header_Footer::get_settings();
$header_style = (string) ($s['header_style'] ?? 'style-1');
$is_sticky    = !empty($s['header_sticky']);
$company_name = (string) (($s['footer_company_name'] ?? '') !== '' ? $s['footer_company_name'] : get_bloginfo('name'));

$logo_url    = (string) ($s['header_logo_url'] ?? '');
$logo_height = max(24, min(96, (int) ($s['header_logo_height'] ?? 44)));

$hotline       = (string) ($s['header_hotline'] ?? '');
$hotline_label = (string) ($s['header_hotline_label'] ?? '');
if ($hotline_label === '' && $hotline !== '') {
    $hotline_label = __('Hotline tư vấn', 'lx-landing');
}
$clean_phone   = $hotline !== '' ? preg_replace('/[^0-9+]/', '', $hotline) : '';
$company_email = (string) ($s['footer_email'] ?? '');
$company_hours = (string) ($s['footer_hours'] ?? '');

$cta_text   = (string) ($s['header_cta_text'] ?? '');
$cta_link   = (string) ($s['header_cta_url'] ?? '');
$cta_target = (string) ($s['header_cta_target'] ?? '');
if ($cta_text === '' && $hotline !== '') {
    $cta_text   = $hotline;
    $cta_link   = 'tel:' . $clean_phone;
    $cta_target = '';
} elseif ($cta_text !== '' && $cta_link === '') {
    $cta_link = '#contact';
}

// Prefix bare #section anchors with home_url('/') on inner pages so header links still navigate back to homepage sections.
$is_front_ctx = function_exists('is_front_page') && is_front_page();
if (!$is_front_ctx && function_exists('home_url') && strpos($cta_link, '#') === 0 && strlen($cta_link) > 1) {
    $cta_link = home_url('/') . $cta_link;
}

$has_woo   = !empty($s['header_show_woo']) && class_exists('WooCommerce');
$site_mode = '';
if ($has_woo) {
    $site_mode = (function_exists('lx_woo_is_cf7_sales_mode') && lx_woo_is_cf7_sales_mode())
        ? 'cf7'
        : (function_exists('lx_kit_get_field') ? (string) lx_kit_get_field('lx_woo_site_mode', 'option') : '');
}

$resolved_menu_id = (int) ($s['header_menu_id'] ?? 0);
if ($resolved_menu_id > 0 && function_exists('wp_get_nav_menu_object')) {
    $m_obj = wp_get_nav_menu_object($resolved_menu_id);
    if (!$m_obj || is_wp_error($m_obj)) {
        $resolved_menu_id = 0;
    }
}
if ($resolved_menu_id === 0 && function_exists('get_nav_menu_locations')) {
    $locs = get_nav_menu_locations();
    if (!empty($locs['primary'])) {
        $resolved_menu_id = (int) $locs['primary'];
    } elseif (function_exists('wp_get_nav_menus')) {
        $all_menus = wp_get_nav_menus(['orderby' => 'term_id', 'order' => 'ASC']);
        if (!empty($all_menus) && !is_wp_error($all_menus)) {
            $resolved_menu_id = (int) $all_menus[0]->term_id;
        }
    }
}

$render_menu_list = function () use ($resolved_menu_id, $is_front_ctx) {
    if (!function_exists('wp_nav_menu')) {
        return;
    }
    $prefix_anchor_filter = null;
    if (!$is_front_ctx && function_exists('home_url')) {
        $home_base = home_url('/');
        $prefix_anchor_filter = static function ($atts) use ($home_base) {
            if (!empty($atts['href']) && is_string($atts['href']) && strpos($atts['href'], '#') === 0 && strlen($atts['href']) > 1) {
                $atts['href'] = $home_base . $atts['href'];
            }
            return $atts;
        };
        add_filter('nav_menu_link_attributes', $prefix_anchor_filter, 20);
    }
    if ($resolved_menu_id > 0) {
        wp_nav_menu([
            'menu'           => $resolved_menu_id,
            'theme_location' => '',
            'container'      => false,
            'menu_class'     => 'lx_menu_list',
            'fallback_cb'    => false,
        ]);
    } elseif (function_exists('has_nav_menu') && has_nav_menu('primary')) {
        wp_nav_menu([
            'theme_location' => 'primary',
            'container'      => false,
            'menu_class'     => 'lx_menu_list',
            'fallback_cb'    => false,
        ]);
    }
    if ($prefix_anchor_filter !== null) {
        remove_filter('nav_menu_link_attributes', $prefix_anchor_filter, 20);
    }
};

$render_search_markup = function ($inline_mode = false) use ($has_woo) {
    $voice_btn = function_exists('lx_get_voice_search_button_html') ? (string) lx_get_voice_search_button_html('lx_voice_search_btn--header') : '';
    if ($has_woo && function_exists('get_product_search_form')) {
        $search_form = (string) get_product_search_form(false);
        if ($search_form !== '') {
            $placeholder = $inline_mode ? __('Tìm sản phẩm, danh mục...', 'lx-landing') : __('Tìm sản phẩm...', 'lx-landing');
            $search_form = (string) preg_replace('/placeholder=(["\'])[^"\']*\1/', '', $search_form);
            if (strpos($search_form, 'lx_live_search_input') === false) {
                $search_form = (string) preg_replace(
                    '/class=(["\'])([^"\']*\bsearch-field\b[^"\']*)\1/',
                    'class="$2 lx_live_search_input" autocomplete="off" placeholder="' . esc_attr($placeholder) . '"',
                    $search_form,
                    1
                );
            }
            $search_form = (string) preg_replace(
                '/(<button\b[^>]*type=["\']submit["\'][^>]*>).*?(<\/button>)/is',
                $voice_btn . '$1<i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>$2',
                $search_form,
                1
            );
            echo $search_form; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo '<div class="lx_search_results_container"></div>';
            return;
        }
    }
    ?>
    <form role="search" method="get" class="lx_wp_search_form" action="<?php echo esc_url(home_url('/')); ?>">
        <input type="search" class="search-field" name="s" value="<?php echo esc_attr(function_exists('get_search_query') ? get_search_query() : ''); ?>" placeholder="<?php echo esc_attr__('Tìm kiếm nội dung...', 'lx-landing'); ?>" aria-label="<?php echo esc_attr__('Tìm kiếm', 'lx-landing'); ?>">
        <?php echo $voice_btn; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        <button type="submit" aria-label="<?php echo esc_attr__('Tìm kiếm', 'lx-landing'); ?>">
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
        </button>
    </form>
    <?php
};

$render_logo = function () use ($logo_url, $logo_height, $company_name) {
    ?>
    <div class="lx_header_logo">
        <a href="<?php echo esc_url(home_url('/')); ?>" class="lx_header_logo_link">
            <?php if ($logo_url !== '') : ?>
                <img src="<?php echo esc_url($logo_url); ?>" alt="<?php echo esc_attr($company_name); ?>" style="height:<?php echo (int) $logo_height; ?>px;width:auto;object-fit:contain;">
            <?php elseif (function_exists('has_custom_logo') && has_custom_logo()) : ?>
                <?php the_custom_logo(); ?>
            <?php else : ?>
                <span class="lx_logo_text"><?php echo esc_html($company_name); ?></span>
            <?php endif; ?>
        </a>
    </div>
    <?php
};

$render_offcanvas = function () use ($render_menu_list, $cta_text, $cta_link, $cta_target, $logo_url, $company_name, $has_woo, $site_mode) {
    ?>
    <div class="lx_menu_offcanvas" aria-hidden="true">
        <div class="lx_menu_offcanvas_header">
            <div class="lx_menu_offcanvas_lang">
                <?php if (function_exists('lx_render_language_switcher')) : ?>
                    <?php echo lx_render_language_switcher(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php endif; ?>
                <?php if (function_exists('shortcode_exists') && shortcode_exists('gtranslate')) : ?>
                    <div class="lx_gtranslate_custom"><?php echo do_shortcode('[gtranslate]'); ?></div>
                <?php endif; ?>
            </div>
            <?php if ($logo_url !== '') : ?>
                <div class="lx_menu_offcanvas_logo">
                    <img src="<?php echo esc_url($logo_url); ?>" alt="<?php echo esc_attr($company_name); ?>">
                </div>
            <?php endif; ?>
            <button type="button" class="lx_menu_close" aria-label="<?php echo esc_attr__('Đóng menu', 'lx-landing'); ?>">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </div>

        <nav class="lx_menu_nav" aria-label="<?php echo esc_attr__('Menu di động', 'lx-landing'); ?>">
            <?php $render_menu_list(); ?>
        </nav>

        <?php if ($has_woo && !in_array($site_mode, ['cf7', 'b2b', 'not_declared_bct'], true)) :
            $my_account_id    = (int) get_option('woocommerce_myaccount_page_id');
            $my_account_url   = ($my_account_id && function_exists('get_permalink')) ? (string) get_permalink($my_account_id) : home_url('/my-account/');
            $mobile_tk_unread = (function_exists('is_user_logged_in') && is_user_logged_in() && class_exists('LX_Support_Tickets')) ? (int) LX_Support_Tickets::get_unread_count_for_user(get_current_user_id()) : 0;
            ?>
            <div class="lx_menu_woo_mobile_links">
                <a href="<?php echo esc_url($my_account_url); ?>" class="lx_mobile_woo_link">
                    <i class="fa-solid fa-user" aria-hidden="true"></i>
                    <span><?php echo (function_exists('is_user_logged_in') && is_user_logged_in()) ? esc_html__('Tài khoản', 'lx-landing') : esc_html__('Đăng nhập', 'lx-landing'); ?></span>
                    <?php if (function_exists('is_user_logged_in') && is_user_logged_in() && $mobile_tk_unread > 0) : ?>
                        <span class="lx-account-ticket-badge has-unread"><?php echo ($mobile_tk_unread > 99) ? '99+' : (int) $mobile_tk_unread; ?></span>
                    <?php endif; ?>
                </a>
                <?php if (function_exists('wc_get_cart_url')) :
                    $mobile_cart_disabled = function_exists('lx_woo_is_cart_page_disabled') && lx_woo_is_cart_page_disabled();
                    $mobile_side_cart     = function_exists('lx_woo_is_side_cart_enabled') && lx_woo_is_side_cart_enabled();
                    ?>
                    <a href="<?php echo esc_url(wc_get_cart_url()); ?>" class="lx_mobile_woo_link">
                        <i class="fa-solid fa-bag-shopping" aria-hidden="true"></i>
                        <span><?php echo ($mobile_cart_disabled && !$mobile_side_cart) ? esc_html__('Thanh toán', 'lx-landing') : esc_html__('Giỏ hàng', 'lx-landing'); ?></span>
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($cta_text !== '') : ?>
            <div class="lx_menu_action_mobile">
                <a href="<?php echo esc_url($cta_link ?: '#contact'); ?>"<?php echo $cta_target === '_blank' ? ' target="_blank" rel="noopener noreferrer"' : ''; ?> class="lx_hf_btn lx_hf_btn_primary">
                    <span><?php echo esc_html($cta_text); ?></span>
                </a>
            </div>
        <?php endif; ?>
    </div>
    <?php
};

$render_actions = function ($with_search_toggle = true) use (
    $has_woo,
    $site_mode,
    $header_style,
    $hotline,
    $hotline_label,
    $clean_phone,
    $cta_text,
    $cta_link,
    $cta_target,
    $render_search_markup
) {
    ?>
    <div class="lx_woo_actions">
        <?php if (function_exists('lx_render_language_switcher')) : ?>
            <?php echo lx_render_language_switcher(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        <?php endif; ?>
        <?php if (function_exists('shortcode_exists') && shortcode_exists('gtranslate')) : ?>
            <div class="lx_gtranslate_custom"><?php echo do_shortcode('[gtranslate]'); ?></div>
        <?php endif; ?>

        <?php if ($header_style === 'style-10' && $hotline !== '') : ?>
            <a href="tel:<?php echo esc_attr($clean_phone); ?>" class="lx_header_hotline_pill lx_hf_show_xl">
                <span class="lx_hotline_icon"><i class="fa-solid fa-phone-volume" aria-hidden="true"></i></span>
                <span class="lx_hotline_meta">
                    <small><?php echo esc_html($hotline_label); ?></small>
                    <strong><?php echo esc_html($hotline); ?></strong>
                </span>
            </a>
        <?php endif; ?>

        <?php if ($has_woo && $site_mode !== 'cf7') : ?>
            <?php if ($with_search_toggle) : ?>
                <div class="lx_woo_action_item lx_woo_search_wrap">
                    <button type="button" class="lx_woo_action_btn lx_search_toggle" aria-label="<?php echo esc_attr__('Tìm kiếm', 'lx-landing'); ?>" aria-expanded="false">
                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    </button>
                    <div class="lx_search_dropdown">
                        <?php $render_search_markup(false); ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!in_array($site_mode, ['b2b', 'not_declared_bct'], true)) :
                $is_logged_in   = function_exists('is_user_logged_in') && is_user_logged_in();
                $ticket_unread  = ($is_logged_in && class_exists('LX_Support_Tickets')) ? (int) LX_Support_Tickets::get_unread_count_for_user(get_current_user_id()) : 0;
                $account_title  = $is_logged_in ? __('Tài khoản của tôi', 'lx-landing') : __('Đăng nhập / Đăng ký', 'lx-landing');
                $my_account_id  = (int) get_option('woocommerce_myaccount_page_id');
                $my_account_url = ($my_account_id && function_exists('get_permalink')) ? (string) get_permalink($my_account_id) : home_url('/my-account/');
                $cart_url       = function_exists('wc_get_cart_url') ? (string) wc_get_cart_url() : '#';
                $cart_count     = (function_exists('WC') && WC() && WC()->cart) ? (int) WC()->cart->get_cart_contents_count() : 0;
                ?>
                <div class="lx_woo_action_item lx_woo_account_wrap lx_hf_show_md<?php echo $is_logged_in ? ' has-logged-in' : ''; ?>">
                    <a href="<?php echo esc_url($my_account_url); ?>" class="lx_woo_action_btn" title="<?php echo esc_attr($account_title); ?>" aria-label="<?php echo esc_attr($account_title); ?>">
                        <i class="fa-solid fa-user" aria-hidden="true"></i>
                        <?php if ($is_logged_in) : ?>
                            <span class="lx_user_status_badge"></span>
                            <?php if ($ticket_unread > 0) : ?>
                                <span class="lx-account-ticket-badge has-unread"><?php echo ($ticket_unread > 99) ? '99+' : (int) $ticket_unread; ?></span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </a>
                </div>
                <div class="lx_woo_action_item lx_woo_cart_wrap">
                    <a href="<?php echo esc_url($cart_url); ?>" class="lx_woo_action_btn" title="<?php echo esc_attr__('Giỏ hàng', 'lx-landing'); ?>" aria-label="<?php echo esc_attr__('Giỏ hàng', 'lx-landing'); ?>">
                        <i class="fa-solid fa-bag-shopping" aria-hidden="true"></i>
                        <span class="lx-cart-count<?php echo $cart_count > 0 ? ' has-items' : ''; ?>"><?php echo (int) $cart_count; ?></span>
                    </a>
                    <?php
                    $side_cart_active = function_exists('lx_woo_is_side_cart_enabled') && lx_woo_is_side_cart_enabled();
                    if (!$side_cart_active && function_exists('is_cart') && !is_cart() && function_exists('is_checkout') && !is_checkout() && function_exists('lx_woo_render_mini_cart_dropdown')) {
                        lx_woo_render_mini_cart_dropdown();
                    }
                    ?>
                </div>
            <?php endif; ?>
        <?php elseif (!$has_woo && $with_search_toggle && in_array($header_style, ['style-3', 'style-9'], true)) : ?>
            <div class="lx_woo_action_item lx_woo_search_wrap">
                <button type="button" class="lx_woo_action_btn lx_search_toggle" aria-label="<?php echo esc_attr__('Tìm kiếm', 'lx-landing'); ?>" aria-expanded="false">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                </button>
                <div class="lx_search_dropdown">
                    <?php $render_search_markup(false); ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($cta_text !== '') : ?>
            <a href="<?php echo esc_url($cta_link ?: '#contact'); ?>"<?php echo $cta_target === '_blank' ? ' target="_blank" rel="noopener noreferrer"' : ''; ?> class="lx_hf_btn lx_hf_btn_primary lx_header_btn lx_hf_show_xl">
                <span><?php echo esc_html($cta_text); ?></span>
            </a>
        <?php endif; ?>
    </div>
    <?php
};

$render_mobile_toggler = function () use ($render_offcanvas) {
    ?>
    <div class="lx_menu_container lx_woo_mobile_nav">
        <button type="button" class="lx_menu_toggler" aria-label="<?php echo esc_attr__('Mở menu', 'lx-landing'); ?>" aria-expanded="false">
            <i class="fa-solid fa-bars" aria-hidden="true"></i>
        </button>
        <?php $render_offcanvas(); ?>
        <div class="lx_menu_backdrop"></div>
    </div>
    <?php
};

$socials_map = [
    ['url' => (string) ($s['footer_facebook'] ?? ''), 'label' => 'Facebook', 'icon' => 'fa-brands fa-facebook-f'],
    ['url' => (string) ($s['footer_youtube'] ?? ''),  'label' => 'YouTube',  'icon' => 'fa-brands fa-youtube'],
    ['url' => (string) ($s['footer_tiktok'] ?? ''),   'label' => 'TikTok',   'icon' => 'fa-brands fa-tiktok'],
];
?>
<header class="lx_site_header lx_header_<?php echo esc_attr($header_style); ?><?php echo $is_sticky ? ' lx_sticky_header' : ''; ?>" role="banner">
    <?php if ($header_style === 'style-3') : ?>
        <div class="lx_header_topbar lx_hf_show_md_block">
            <div class="lx_hf_container">
                <div class="lx_topbar_inner">
                    <div class="lx_topbar_left">
                        <?php if ($hotline !== '') : ?>
                            <a href="tel:<?php echo esc_attr($clean_phone); ?>">
                                <i class="fa-solid fa-phone" aria-hidden="true"></i>
                                <span><?php echo esc_html($hotline); ?></span>
                            </a>
                        <?php endif; ?>
                        <?php if ($company_email !== '') : ?>
                            <a href="mailto:<?php echo esc_attr($company_email); ?>">
                                <i class="fa-solid fa-envelope" aria-hidden="true"></i>
                                <span><?php echo esc_html($company_email); ?></span>
                            </a>
                        <?php endif; ?>
                        <?php if ($company_hours !== '') : ?>
                            <span class="lx_topbar_hours">
                                <i class="fa-regular fa-clock" aria-hidden="true"></i>
                                <span><?php echo esc_html($company_hours); ?></span>
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="lx_topbar_right">
                        <?php foreach ($socials_map as $sm) :
                            if ($sm['url'] === '') {
                                continue;
                            }
                            ?>
                            <a href="<?php echo esc_url($sm['url']); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr($sm['label']); ?>">
                                <i class="<?php echo esc_attr($sm['icon']); ?>" aria-hidden="true"></i>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="lx_woo_header_v1 lx_header_unified lx_header_st_<?php echo esc_attr($header_style); ?>">
        <div class="lx_hf_container">
            <?php if ($header_style === 'style-5') : ?>
                <div class="lx_woo_header_inner lx_header_top_search_row">
                    <div class="lx_header_left"><?php $render_logo(); ?></div>
                    <div class="lx_header_inline_search lx_hf_show_md_block">
                        <div class="lx_search_box lx_woo_search_wrap">
                            <?php $render_search_markup(true); ?>
                        </div>
                    </div>
                    <div class="lx_header_right">
                        <?php $render_actions(false); ?>
                        <?php $render_mobile_toggler(); ?>
                    </div>
                </div>
                <div class="lx_header_bottom_nav_row lx_hf_show_xl_flex">
                    <div class="lx_menu_container">
                        <nav class="lx_menu_nav" aria-label="<?php echo esc_attr__('Menu chính', 'lx-landing'); ?>">
                            <?php $render_menu_list(); ?>
                        </nav>
                    </div>
                    <?php if ($hotline !== '') : ?>
                        <a href="tel:<?php echo esc_attr($clean_phone); ?>" class="lx_header_sub_hotline">
                            <i class="fa-solid fa-headset" aria-hidden="true"></i>
                            <span><?php echo esc_html($hotline); ?></span>
                        </a>
                    <?php endif; ?>
                </div>
            <?php else : ?>
                <div class="lx_woo_header_inner">
                    <div class="lx_header_left"><?php $render_logo(); ?></div>
                    <div class="lx_header_center">
                        <div class="lx_menu_container">
                            <nav class="lx_menu_nav" aria-label="<?php echo esc_attr__('Menu chính', 'lx-landing'); ?>">
                                <?php $render_menu_list(); ?>
                            </nav>
                        </div>
                    </div>
                    <div class="lx_header_right">
                        <?php $render_actions(true); ?>
                        <?php $render_mobile_toggler(); ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</header>
