<?php
/**
 * LX Page Builder — Standalone Footer Template (10 Styles: style-1 .. style-10)
 *
 * Biến đầu vào: $hf_settings (từ LX_PB_Header_Footer::render_footer()).
 * Độc lập hoàn toàn — không phụ thuộc Bootstrap, ACF Pro hay theme lx-landing.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

$s            = isset($hf_settings) && is_array($hf_settings) ? $hf_settings : LX_PB_Header_Footer::get_settings();
$footer_style = (string) ($s['footer_style'] ?? 'style-1');
$show_map     = !empty($s['footer_show_map']);

$company_name    = (string) (($s['footer_company_name'] ?? '') !== '' ? $s['footer_company_name'] : get_bloginfo('name'));
$legal_name      = (string) (($s['footer_legal_name'] ?? '') !== '' ? $s['footer_legal_name'] : $company_name);
$footer_logo_url = (string) ($s['footer_logo_url'] ?? '');
$about_desc      = (string) ($s['footer_about_desc'] ?? '');
$headline        = trim((string) ($s['footer_headline'] ?? ''));

$address         = (string) ($s['footer_address'] ?? '');
$phone           = (string) ($s['footer_phone'] ?? '');
$phone_secondary = (string) ($s['footer_phone_secondary'] ?? '');
$email           = (string) ($s['footer_email'] ?? '');
$hours           = (string) ($s['footer_hours'] ?? '');
$tax_id          = (string) ($s['footer_tax_id'] ?? '');
$maps_url        = (string) ($s['footer_maps_url'] ?? '');
$maps_embed_src  = (string) ($s['footer_maps_embed'] ?? '');
$bct_url         = (string) ($s['footer_bct_url'] ?? '');
$bct_badge_url   = (string) ($s['footer_bct_badge_url'] ?? '');
$branches        = !empty($s['footer_branches']) && is_array($s['footer_branches']) ? $s['footer_branches'] : [];

$map_src = $maps_embed_src !== '' ? LX_PB_Header_Footer::extract_iframe_src($maps_embed_src) : '';
if ($map_src === '' && $address !== '') {
    $map_src = 'https://maps.google.com/maps?q=' . rawurlencode($address) . '&t=&z=15&ie=UTF8&iwloc=&output=embed';
}
$map_open_url    = $maps_url !== '' ? $maps_url : ($address !== '' ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($address) : '');
$should_show_map = ($footer_style === 'style-6' || $show_map) && $map_src !== '';

$bank_name           = (string) ($s['footer_bank_name'] ?? '');
$bank_account        = (string) ($s['footer_bank_account'] ?? '');
$bank_owner          = (string) ($s['footer_bank_owner'] ?? '');
$bank_qr             = (string) ($s['footer_bank_qr_url'] ?? '');
$is_not_declared_bct = function_exists('lx_woo_is_not_declared_bct_mode') && lx_woo_is_not_declared_bct_mode();
if ($is_not_declared_bct) {
    $bank_qr = '';
}

$cta_text   = (string) ($s['footer_cta_text'] ?? '');
$cta_link   = (string) ($s['footer_cta_url'] ?? '');
$cta_target = (string) ($s['footer_cta_target'] ?? '');

$copyright = (string) ($s['footer_copyright'] ?? '');
if ($copyright === '') {
    $copyright = '&copy; ' . date('Y') . ' ' . esc_html($company_name) . '. All rights reserved.';
}

$link_cols = !empty($s['footer_columns']) && is_array($s['footer_columns']) ? array_slice($s['footer_columns'], 0, 2) : [];

$clean_phone     = $phone !== '' ? preg_replace('/[^0-9+]/', '', $phone) : '';
$clean_phone_sec = $phone_secondary !== '' ? preg_replace('/[^0-9+]/', '', $phone_secondary) : '';

$social_items = [
    ['url' => (string) ($s['footer_facebook'] ?? ''),  'label' => 'Facebook',  'icon' => 'fa-brands fa-facebook-f'],
    ['url' => LX_PB_Header_Footer::format_zalo_url((string) ($s['footer_zalo'] ?? '')), 'label' => 'Zalo', 'icon' => 'fa-solid fa-comment-dots'],
    ['url' => (string) ($s['footer_messenger'] ?? ''), 'label' => 'Messenger', 'icon' => 'fa-brands fa-facebook-messenger'],
    ['url' => (string) ($s['footer_youtube'] ?? ''),   'label' => 'YouTube',   'icon' => 'fa-brands fa-youtube'],
    ['url' => (string) ($s['footer_tiktok'] ?? ''),    'label' => 'TikTok',    'icon' => 'fa-brands fa-tiktok'],
    ['url' => (string) ($s['footer_instagram'] ?? ''), 'label' => 'Instagram', 'icon' => 'fa-brands fa-instagram'],
    ['url' => (string) ($s['footer_linkedin'] ?? ''),  'label' => 'LinkedIn',  'icon' => 'fa-brands fa-linkedin-in'],
    ['url' => (string) ($s['footer_telegram'] ?? ''),  'label' => 'Telegram',  'icon' => 'fa-brands fa-telegram'],
    ['url' => (string) ($s['footer_threads'] ?? ''),   'label' => 'Threads',   'icon' => 'fa-brands fa-threads'],
];
$active_socials = array_values(array_filter($social_items, function ($item) {
    return !empty($item['url']);
}));

$render_logo = function ($light_surface = false) use ($footer_logo_url, $company_name) {
    ?>
    <div class="lx_footer_logo">
        <a href="<?php echo esc_url(home_url('/')); ?>" class="lx_footer_logo_link">
            <?php if ($footer_logo_url !== '') : ?>
                <img src="<?php echo esc_url($footer_logo_url); ?>" alt="<?php echo esc_attr($company_name); ?>">
            <?php else : ?>
                <span class="lx_footer_brand_text<?php echo $light_surface ? ' is-dark-text' : ''; ?>"><?php echo esc_html($company_name); ?></span>
            <?php endif; ?>
        </a>
    </div>
    <?php
};

$render_bct = function () use ($bct_badge_url, $bct_url, $is_not_declared_bct) {
    if ($is_not_declared_bct || $bct_badge_url === '') {
        return;
    }
    ?>
    <div class="lx_footer_bct">
        <?php if ($bct_url !== '') : ?>
            <a href="<?php echo esc_url($bct_url); ?>" target="_blank" rel="noopener noreferrer">
                <img src="<?php echo esc_url($bct_badge_url); ?>" alt="<?php echo esc_attr__('Đã thông báo Bộ Công Thương', 'lx-landing'); ?>" width="128" height="48">
            </a>
        <?php else : ?>
            <img src="<?php echo esc_url($bct_badge_url); ?>" alt="<?php echo esc_attr__('Đã thông báo Bộ Công Thương', 'lx-landing'); ?>" width="128" height="48">
        <?php endif; ?>
    </div>
    <?php
};

$render_link_cols = function ($col_class = 'lx_hf_col_link') use ($link_cols) {
    foreach ($link_cols as $col) {
        $col_title = (string) ($col['title'] ?? '');
        $col_links = !empty($col['links']) && is_array($col['links']) ? $col['links'] : [];
        if ($col_title === '' && empty($col_links)) {
            continue;
        }
        ?>
        <div class="<?php echo esc_attr($col_class); ?>">
            <?php if ($col_title !== '') : ?>
                <h4 class="lx_footer_title"><?php echo esc_html($col_title); ?></h4>
            <?php endif; ?>
            <?php if (!empty($col_links)) : ?>
                <ul class="lx_footer_list">
                    <?php foreach ($col_links as $lnk) :
                        $lt  = (string) ($lnk['title'] ?? '');
                        $lu  = (string) ($lnk['url'] ?? '#');
                        $ltg = ($lnk['target'] ?? '') === '_blank' ? '_blank' : '_self';
                        if ($lt === '') {
                            continue;
                        }
                        ?>
                        <li>
                            <a href="<?php echo esc_url($lu); ?>" target="<?php echo esc_attr($ltg); ?>"<?php echo $ltg === '_blank' ? ' rel="noopener noreferrer"' : ''; ?>>
                                <?php echo esc_html($lt); ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
        <?php
    }
};

$render_contact_list = function ($show_title = true, $show_legal = true) use ($legal_name, $company_name, $phone, $clean_phone, $phone_secondary, $clean_phone_sec, $email, $address, $hours, $tax_id) {
    if ($phone === '' && $email === '' && $address === '' && $hours === '' && $tax_id === '') {
        return;
    }
    if ($show_title) : ?>
        <h4 class="lx_footer_title"><?php echo esc_html__('Thông tin liên hệ', 'lx-landing'); ?></h4>
    <?php endif; ?>
    <?php if ($show_legal && $legal_name !== '' && $legal_name !== $company_name) : ?>
        <div class="lx_footer_legal_heading"><?php echo esc_html($legal_name); ?></div>
    <?php endif; ?>
    <ul class="lx_footer_contact_info">
        <?php if ($phone !== '') : ?>
            <li>
                <i class="fa-solid fa-phone" aria-hidden="true"></i>
                <span>
                    <a href="tel:<?php echo esc_attr($clean_phone); ?>"><?php echo esc_html($phone); ?></a>
                    <?php if ($phone_secondary !== '') : ?>
                        <span> - </span>
                        <a href="tel:<?php echo esc_attr($clean_phone_sec); ?>"><?php echo esc_html($phone_secondary); ?></a>
                    <?php endif; ?>
                </span>
            </li>
        <?php endif; ?>
        <?php if ($email !== '') : ?>
            <li>
                <i class="fa-solid fa-envelope" aria-hidden="true"></i>
                <a href="mailto:<?php echo esc_attr($email); ?>"><?php echo esc_html($email); ?></a>
            </li>
        <?php endif; ?>
        <?php if ($address !== '') : ?>
            <li>
                <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                <span><?php echo esc_html($address); ?></span>
            </li>
        <?php endif; ?>
        <?php if ($hours !== '') : ?>
            <li>
                <i class="fa-regular fa-clock" aria-hidden="true"></i>
                <span><?php echo esc_html($hours); ?></span>
            </li>
        <?php endif; ?>
        <?php if ($tax_id !== '') : ?>
            <li>
                <i class="fa-solid fa-building" aria-hidden="true"></i>
                <span><?php echo esc_html(__('MST', 'lx-landing') . ': ' . $tax_id); ?></span>
            </li>
        <?php endif; ?>
    </ul>
    <?php
};

$render_map_card = function ($extra_class = '') use ($map_src, $map_open_url, $company_name) {
    if ($map_src === '') {
        return;
    }
    ?>
    <div class="lx_footer_map_card <?php echo esc_attr($extra_class); ?>">
        <div class="lx_footer_map_frame">
            <iframe src="<?php echo esc_url($map_src); ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen title="<?php echo esc_attr(__('Bản đồ', 'lx-landing') . ' ' . $company_name); ?>"></iframe>
        </div>
        <?php if ($map_open_url !== '') : ?>
            <div class="lx_footer_map_bar">
                <span class="lx_map_bar_label"><i class="fa-solid fa-map-location-dot" aria-hidden="true"></i> <?php echo esc_html__('Bản đồ vị trí', 'lx-landing'); ?></span>
                <a href="<?php echo esc_url($map_open_url); ?>" target="_blank" rel="noopener noreferrer" class="lx_footer_map_link">
                    <span><?php echo esc_html__('Mở Google Maps', 'lx-landing'); ?></span>
                    <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                </a>
            </div>
        <?php endif; ?>
    </div>
    <?php
};

$render_socials = function ($extra_class = '') use ($active_socials) {
    if (empty($active_socials)) {
        return;
    }
    ?>
    <div class="lx_footer_socials <?php echo esc_attr($extra_class); ?>">
        <?php foreach ($active_socials as $sc) : ?>
            <a href="<?php echo esc_url($sc['url']); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr($sc['label']); ?>">
                <i class="<?php echo esc_attr($sc['icon']); ?>" aria-hidden="true"></i>
            </a>
        <?php endforeach; ?>
    </div>
    <?php
};

$render_cta_btn = function ($btn_class = 'lx_hf_btn lx_hf_btn_primary lx_footer_cta_btn', $fallback_to_phone = false) use ($cta_text, $cta_link, $cta_target, $phone, $clean_phone) {
    $txt = $cta_text;
    $lnk = $cta_link !== '' ? $cta_link : '#contact';
    $tgt = $cta_target;
    if ($txt === '' && $fallback_to_phone && $phone !== '') {
        $txt = $phone;
        $lnk = 'tel:' . $clean_phone;
        $tgt = '';
    }
    if ($txt === '') {
        return;
    }
    ?>
    <a href="<?php echo esc_url($lnk); ?>"<?php echo $tgt === '_blank' ? ' target="_blank" rel="noopener noreferrer"' : ''; ?> class="<?php echo esc_attr($btn_class); ?>">
        <span><?php echo esc_html($txt); ?></span>
    </a>
    <?php
};
?>
<footer class="lx_footer lx_footer_<?php echo esc_attr($footer_style); ?>" role="contentinfo">
    <?php if ($footer_style === 'style-2') : ?>
        <div class="lx_footer_overlap_wrap">
            <div class="lx_hf_container">
                <div class="lx_footer_cta_banner">
                    <div class="lx_footer_cta_copy">
                        <h3 class="lx_footer_cta_heading"><?php echo esc_html($headline !== '' ? $headline : $company_name); ?></h3>
                        <?php if ($about_desc !== '') : ?>
                            <p class="lx_footer_cta_sub"><?php echo esc_html(wp_strip_all_tags($about_desc)); ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="lx_footer_cta_actions">
                        <?php $render_cta_btn('lx_footer_btn_white', false); ?>
                        <?php if ($phone !== '') : ?>
                            <a href="tel:<?php echo esc_attr($clean_phone); ?>" class="lx_footer_btn_outline_white">
                                <i class="fa-solid fa-phone" aria-hidden="true"></i>
                                <span><?php echo esc_html($phone); ?></span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="lx_hf_container lx_footer_body">
            <div class="lx_hf_grid_classic">
                <div>
                    <?php $render_logo(false); ?>
                    <?php $render_bct(); ?>
                    <?php $render_socials(); ?>
                </div>
                <?php $render_link_cols('lx_hf_col_link'); ?>
                <div>
                    <?php $render_contact_list(true); ?>
                    <?php if ($should_show_map) { $render_map_card('lx_hf_mt3'); } ?>
                </div>
            </div>
            <?php if ($copyright !== '') : ?>
                <div class="lx_footer_bottom"><div class="lx_footer_copyright"><?php echo wp_kses_post($copyright); ?></div></div>
            <?php endif; ?>
        </div>

    <?php elseif ($footer_style === 'style-3') : ?>
        <div class="lx_footer_trust_bar">
            <div class="lx_hf_container">
                <div class="lx_hf_grid_4">
                    <div class="lx_footer_trust_item">
                        <span class="lx_trust_icon"><i class="fa-solid <?php echo $is_not_declared_bct ? 'fa-comments' : 'fa-truck-fast'; ?>" aria-hidden="true"></i></span>
                        <div class="lx_trust_meta">
                            <strong><?php echo esc_html($is_not_declared_bct ? __('Tư vấn chuyên sâu', 'lx-landing') : __('Giao hàng toàn quốc', 'lx-landing')); ?></strong>
                            <span><?php echo esc_html($is_not_declared_bct ? __('Giải pháp phù hợp nhu cầu', 'lx-landing') : __('Đóng gói cẩn thận', 'lx-landing')); ?></span>
                        </div>
                    </div>
                    <div class="lx_footer_trust_item">
                        <span class="lx_trust_icon"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i></span>
                        <div class="lx_trust_meta">
                            <strong><?php echo esc_html__('Cam kết chính hãng', 'lx-landing'); ?></strong>
                            <span><?php echo esc_html__('Bảo hành minh bạch', 'lx-landing'); ?></span>
                        </div>
                    </div>
                    <div class="lx_footer_trust_item">
                        <span class="lx_trust_icon"><i class="fa-solid fa-headset" aria-hidden="true"></i></span>
                        <div class="lx_trust_meta">
                            <strong><?php echo esc_html__('Hỗ trợ tận tâm', 'lx-landing'); ?></strong>
                            <span><?php echo esc_html($hours !== '' ? $hours : __('Tư vấn nhanh chóng', 'lx-landing')); ?></span>
                        </div>
                    </div>
                    <div class="lx_footer_trust_item">
                        <span class="lx_trust_icon"><i class="fa-solid <?php echo $is_not_declared_bct ? 'fa-file-invoice-dollar' : 'fa-qrcode'; ?>" aria-hidden="true"></i></span>
                        <div class="lx_trust_meta">
                            <strong><?php echo esc_html($is_not_declared_bct ? __('Báo giá minh bạch', 'lx-landing') : __('Thanh toán linh hoạt', 'lx-landing')); ?></strong>
                            <span><?php echo esc_html($is_not_declared_bct ? __('Chi tiết & nhanh chóng', 'lx-landing') : __('COD & Chuyển khoản', 'lx-landing')); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="lx_hf_container lx_footer_body">
            <div class="lx_hf_grid_classic">
                <div>
                    <?php $render_logo(false); ?>
                    <?php if ($about_desc !== '') : ?>
                        <div class="lx_footer_intro"><?php echo wp_kses_post(nl2br($about_desc)); ?></div>
                    <?php endif; ?>
                    <div class="lx_hf_mt3"><?php $render_bct(); ?></div>
                    <?php $render_socials(); ?>
                </div>
                <?php $render_link_cols('lx_hf_col_link'); ?>
                <div>
                    <?php if ($bank_qr !== '' && $bank_account !== '') : ?>
                        <div class="lx_footer_payment_card">
                            <div class="lx_payment_card_head">
                                <span><?php echo esc_html__('Chuyển khoản nhanh', 'lx-landing'); ?></span>
                                <span class="lx_payment_badge">VietQR</span>
                            </div>
                            <div class="lx_payment_card_body">
                                <div class="lx_payment_qr_img">
                                    <img src="<?php echo esc_url($bank_qr); ?>" alt="<?php echo esc_attr__('Mã QR thanh toán VietQR', 'lx-landing'); ?>" width="80" height="80">
                                </div>
                                <div class="lx_payment_bank_meta">
                                    <?php if ($bank_name !== '') : ?><strong><?php echo esc_html($bank_name); ?></strong><?php endif; ?>
                                    <span><?php echo esc_html(__('STK', 'lx-landing') . ': ' . $bank_account); ?></span>
                                    <?php if ($bank_owner !== '') : ?><span><?php echo esc_html($bank_owner); ?></span><?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                    <div class="<?php echo ($bank_qr !== '' && $bank_account !== '') ? 'lx_hf_mt4' : ''; ?>">
                        <?php $render_contact_list($bank_qr === '' || $bank_account === ''); ?>
                    </div>
                    <?php if ($should_show_map) { $render_map_card('lx_hf_mt3'); } ?>
                </div>
            </div>
            <?php if ($copyright !== '') : ?>
                <div class="lx_footer_bottom"><div class="lx_footer_copyright"><?php echo wp_kses_post($copyright); ?></div></div>
            <?php endif; ?>
        </div>

    <?php elseif ($footer_style === 'style-4') : ?>
        <div class="lx_hf_container lx_footer_body">
            <div class="lx_hf_grid_classic">
                <div>
                    <?php $render_logo(true); ?>
                    <?php if ($about_desc !== '') : ?>
                        <div class="lx_footer_intro"><?php echo wp_kses_post(nl2br($about_desc)); ?></div>
                    <?php endif; ?>
                    <?php $render_socials('lx_socials_light'); ?>
                    <div class="lx_hf_mt3"><?php $render_bct(); ?></div>
                </div>
                <?php $render_link_cols('lx_hf_col_link'); ?>
                <div>
                    <div class="lx_footer_light_card">
                        <?php $render_contact_list(true); ?>
                        <?php if ($cta_text !== '') : ?>
                            <div class="lx_hf_mt3"><?php $render_cta_btn('lx_hf_btn lx_hf_btn_primary lx_footer_cta_btn lx_hf_w100', false); ?></div>
                        <?php endif; ?>
                    </div>
                    <?php if ($should_show_map) { $render_map_card('lx_hf_mt3 lx_map_card_light'); } ?>
                </div>
            </div>
            <div class="lx_footer_bottom lx_footer_bottom_split">
                <div class="lx_footer_copyright"><?php echo wp_kses_post($copyright); ?></div>
                <button type="button" class="lx_footer_back_to_top" aria-label="<?php echo esc_attr__('Lên đầu trang', 'lx-landing'); ?>">
                    <span><?php echo esc_html__('Lên đầu trang', 'lx-landing'); ?></span>
                    <i class="fa-solid fa-arrow-up" aria-hidden="true"></i>
                </button>
            </div>
        </div>

    <?php elseif ($footer_style === 'style-5') : ?>
        <div class="lx_hf_container lx_footer_body">
            <div class="lx_footer_brand_hero">
                <div class="lx_footer_brand_hero_left">
                    <?php $render_logo(false); ?>
                    <?php if ($headline !== '') : ?>
                        <p class="lx_footer_bold_headline"><?php echo esc_html($headline); ?></p>
                    <?php endif; ?>
                </div>
                <div class="lx_footer_brand_hero_right">
                    <?php $render_cta_btn('lx_footer_btn_white', true); ?>
                </div>
            </div>
            <div class="lx_hf_grid_classic">
                <div>
                    <?php if ($about_desc !== '') : ?>
                        <div class="lx_footer_intro"><?php echo wp_kses_post(nl2br($about_desc)); ?></div>
                    <?php endif; ?>
                    <div class="lx_hf_mt3"><?php $render_bct(); ?></div>
                </div>
                <?php $render_link_cols('lx_hf_col_link'); ?>
                <div>
                    <?php $render_contact_list(true); ?>
                    <?php if ($should_show_map) { $render_map_card('lx_hf_mt3'); } ?>
                </div>
            </div>
            <div class="lx_footer_bottom lx_footer_bottom_split">
                <div class="lx_footer_copyright"><?php echo wp_kses_post($copyright); ?></div>
                <?php $render_socials('lx_socials_compact'); ?>
            </div>
        </div>

    <?php elseif ($footer_style === 'style-6') : ?>
        <div class="lx_hf_container lx_footer_body">
            <div class="lx_hf_grid_vn">
                <div>
                    <?php $render_logo(false); ?>
                    <?php if ($legal_name !== '') : ?>
                        <div class="lx_footer_legal_heading"><?php echo esc_html($legal_name); ?></div>
                    <?php endif; ?>
                    <?php if ($about_desc !== '') : ?>
                        <div class="lx_footer_intro lx_hf_mb3"><?php echo wp_kses_post(nl2br($about_desc)); ?></div>
                    <?php endif; ?>
                    <?php $render_contact_list(false, false); ?>
                    <div class="lx_hf_mt3"><?php $render_bct(); ?></div>
                    <?php $render_socials(); ?>
                </div>
                <div>
                    <?php if ($should_show_map) { $render_map_card('lx_map_card_large lx_hf_mb4'); } ?>
                    <div class="lx_hf_grid_2"><?php $render_link_cols('lx_hf_col_link'); ?></div>
                </div>
            </div>
            <?php if (!empty($branches)) : ?>
                <div class="lx_footer_branches_wrap">
                    <h4 class="lx_footer_title"><?php echo esc_html__('Hệ thống chi nhánh & Văn phòng', 'lx-landing'); ?></h4>
                    <div class="lx_hf_grid_3">
                        <?php foreach ($branches as $br) :
                            $b_name      = !empty($br['branch_name']) ? (string) $br['branch_name'] : $company_name;
                            $b_addr      = (string) ($br['branch_address'] ?? '');
                            $b_tel       = (string) ($br['branch_phone'] ?? '');
                            $b_map       = (string) ($br['branch_map_url'] ?? '');
                            $b_tel_clean = $b_tel !== '' ? preg_replace('/[^0-9+]/', '', $b_tel) : '';
                            ?>
                            <div class="lx_footer_branch_card">
                                <h5 class="lx_branch_name"><?php echo esc_html($b_name); ?></h5>
                                <?php if ($b_addr !== '') : ?>
                                    <p class="lx_branch_addr"><i class="fa-solid fa-location-dot" aria-hidden="true"></i><span><?php echo esc_html($b_addr); ?></span></p>
                                <?php endif; ?>
                                <?php if ($b_tel !== '' || $b_map !== '') : ?>
                                    <div class="lx_branch_actions">
                                        <?php if ($b_tel !== '') : ?>
                                            <a href="tel:<?php echo esc_attr($b_tel_clean); ?>" class="lx_branch_tel_btn"><i class="fa-solid fa-phone" aria-hidden="true"></i><span><?php echo esc_html($b_tel); ?></span></a>
                                        <?php endif; ?>
                                        <?php if ($b_map !== '') : ?>
                                            <a href="<?php echo esc_url($b_map); ?>" target="_blank" rel="noopener noreferrer" class="lx_branch_map_btn"><i class="fa-solid fa-diamond-turn-right" aria-hidden="true"></i><span><?php echo esc_html__('Chỉ đường', 'lx-landing'); ?></span></a>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
            <?php if ($copyright !== '') : ?>
                <div class="lx_footer_bottom"><div class="lx_footer_copyright"><?php echo wp_kses_post($copyright); ?></div></div>
            <?php endif; ?>
        </div>

    <?php elseif ($footer_style === 'style-7') : ?>
        <div class="lx_hf_container lx_footer_body">
            <div class="lx_hf_grid_vn">
                <div class="lx_footer_split_left">
                    <div>
                        <?php $render_logo(false); ?>
                        <?php if ($legal_name !== '' && $legal_name !== $company_name) : ?>
                            <div class="lx_footer_legal_name"><?php echo esc_html($legal_name); ?></div>
                        <?php endif; ?>
                        <?php if ($about_desc !== '') : ?>
                            <div class="lx_footer_intro"><?php echo wp_kses_post(nl2br($about_desc)); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="lx_footer_split_contact">
                        <?php if ($phone !== '') : ?>
                            <div class="lx_split_hotline_box">
                                <span><?php echo esc_html__('Hotline tư vấn trực tiếp', 'lx-landing'); ?></span>
                                <a href="tel:<?php echo esc_attr($clean_phone); ?>" class="lx_split_hotline_num"><?php echo esc_html($phone); ?></a>
                            </div>
                        <?php endif; ?>
                        <?php $render_contact_list(false, false); ?>
                        <?php $render_socials(); ?>
                    </div>
                </div>
                <div class="lx_hf_split_right">
                    <div class="lx_footer_split_cta_box">
                        <div>
                            <h4 class="lx_split_cta_title"><?php echo esc_html($headline !== '' ? $headline : __('Cần tư vấn giải pháp phù hợp?', 'lx-landing')); ?></h4>
                            <?php if ($hours !== '') : ?><p class="lx_split_cta_sub"><?php echo esc_html($hours); ?></p><?php endif; ?>
                        </div>
                        <?php $render_cta_btn('lx_hf_btn lx_hf_btn_primary lx_footer_cta_btn', true); ?>
                    </div>
                    <?php if ($should_show_map) { $render_map_card('lx_hf_mt4'); } ?>
                    <div class="lx_hf_grid_2 lx_hf_mt4"><?php $render_link_cols('lx_hf_col_link'); ?></div>
                    <div class="lx_footer_bottom lx_footer_bottom_split lx_hf_mt4">
                        <div class="lx_footer_copyright"><?php echo wp_kses_post($copyright); ?></div>
                        <?php $render_bct(); ?>
                    </div>
                </div>
            </div>
        </div>

    <?php elseif ($footer_style === 'style-8') : ?>
        <div class="lx_hf_container lx_footer_body">
            <div class="lx_footer_minimal_top">
                <div class="lx_minimal_brand"><?php $render_logo(true); ?></div>
                <nav class="lx_minimal_nav" aria-label="<?php echo esc_attr__('Liên kết chân trang', 'lx-landing'); ?>">
                    <?php
                    $flat_links = [];
                    foreach ($link_cols as $col) {
                        if (!empty($col['links']) && is_array($col['links'])) {
                            foreach ($col['links'] as $lnk) {
                                if (!empty($lnk['title'])) {
                                    $flat_links[] = $lnk;
                                }
                            }
                        }
                    }
                    foreach (array_slice($flat_links, 0, 6) as $fl) :
                        $f_tgt = ($fl['target'] ?? '') === '_blank' ? '_blank' : '_self';
                        ?>
                        <a href="<?php echo esc_url((string) ($fl['url'] ?? '#')); ?>" target="<?php echo esc_attr($f_tgt); ?>"<?php echo $f_tgt === '_blank' ? ' rel="noopener noreferrer"' : ''; ?>><?php echo esc_html((string) $fl['title']); ?></a>
                    <?php endforeach; ?>
                </nav>
                <div class="lx_minimal_actions"><?php $render_socials('lx_socials_light lx_socials_compact'); ?></div>
            </div>
            <?php if ($should_show_map) { $render_map_card('lx_hf_mt4 lx_map_card_light'); } ?>
            <div class="lx_footer_bottom lx_footer_bottom_split">
                <div class="lx_footer_copyright"><?php echo wp_kses_post($copyright); ?></div>
                <div class="lx_minimal_meta">
                    <?php if ($phone !== '') : ?><a href="tel:<?php echo esc_attr($clean_phone); ?>"><?php echo esc_html($phone); ?></a><?php endif; ?>
                    <?php if ($email !== '') : ?><a href="mailto:<?php echo esc_attr($email); ?>"><?php echo esc_html($email); ?></a><?php endif; ?>
                    <?php if ($tax_id !== '') : ?><span><?php echo esc_html(__('MST', 'lx-landing') . ': ' . $tax_id); ?></span><?php endif; ?>
                </div>
            </div>
        </div>

    <?php elseif ($footer_style === 'style-9') : ?>
        <div class="lx_hf_container lx_footer_body">
            <div class="lx_footer_editorial_top">
                <div class="lx_editorial_statement">
                    <?php $render_logo(false); ?>
                    <?php if ($headline !== '' || $about_desc !== '') : ?>
                        <h3 class="lx_editorial_headline"><?php echo esc_html($headline !== '' ? $headline : wp_strip_all_tags($about_desc)); ?></h3>
                    <?php endif; ?>
                </div>
                <div class="lx_editorial_cta"><?php $render_cta_btn('lx_footer_btn_pill_outline', true); ?></div>
            </div>
            <div class="lx_hf_grid_editorial">
                <div>
                    <?php $render_contact_list(true); ?>
                    <?php if ($should_show_map) { $render_map_card('lx_hf_mt3'); } ?>
                </div>
                <?php $render_link_cols('lx_hf_col_link'); ?>
                <div>
                    <?php if (!empty($active_socials)) : ?>
                        <h4 class="lx_footer_title"><?php echo esc_html__('Kết nối', 'lx-landing'); ?></h4>
                        <ul class="lx_footer_list lx_editorial_social_list">
                            <?php foreach ($active_socials as $sc) : ?>
                                <li>
                                    <a href="<?php echo esc_url($sc['url']); ?>" target="_blank" rel="noopener noreferrer">
                                        <span><?php echo esc_html($sc['label']); ?></span>
                                        <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
            <div class="lx_footer_bottom lx_footer_bottom_split">
                <div class="lx_footer_copyright"><?php echo wp_kses_post($copyright); ?></div>
                <?php $render_bct(); ?>
            </div>
        </div>

    <?php elseif ($footer_style === 'style-10') : ?>
        <div class="lx_hf_container lx_footer_body">
            <div class="lx_hf_grid_3">
                <div class="lx_bento_card">
                    <div>
                        <?php $render_logo(true); ?>
                        <?php if ($about_desc !== '') : ?>
                            <div class="lx_footer_intro"><?php echo wp_kses_post(nl2br($about_desc)); ?></div>
                        <?php endif; ?>
                    </div>
                    <div>
                        <?php $render_socials('lx_socials_light'); ?>
                        <div class="lx_hf_mt3"><?php $render_bct(); ?></div>
                    </div>
                </div>
                <div class="lx_bento_card">
                    <div class="lx_hf_grid_2"><?php $render_link_cols('lx_hf_col_link'); ?></div>
                    <?php if ($should_show_map) { $render_map_card('lx_hf_mt3 lx_map_card_light'); } ?>
                </div>
                <div class="lx_bento_card lx_bento_card_accent">
                    <div>
                        <h4 class="lx_footer_title"><?php echo esc_html__('Hỗ trợ & Tư vấn nhanh', 'lx-landing'); ?></h4>
                        <?php $render_contact_list(false); ?>
                    </div>
                    <?php if ($cta_text !== '' || $phone !== '') : ?>
                        <div class="lx_hf_mt3"><?php $render_cta_btn('lx_hf_btn lx_hf_btn_primary lx_footer_cta_btn lx_hf_w100', true); ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="lx_bento_bottom_bar">
                <div class="lx_footer_copyright"><?php echo wp_kses_post($copyright); ?></div>
                <button type="button" class="lx_footer_back_to_top" aria-label="<?php echo esc_attr__('Lên đầu trang', 'lx-landing'); ?>">
                    <span><?php echo esc_html__('Lên đầu trang', 'lx-landing'); ?></span>
                    <i class="fa-solid fa-arrow-up" aria-hidden="true"></i>
                </button>
            </div>
        </div>

    <?php else : ?>
        <div class="lx_hf_container lx_footer_body">
            <div class="lx_hf_grid_classic">
                <div>
                    <?php $render_logo(false); ?>
                    <?php if ($about_desc !== '') : ?>
                        <div class="lx_footer_intro"><?php echo wp_kses_post(nl2br($about_desc)); ?></div>
                    <?php endif; ?>
                    <div class="lx_hf_mt3"><?php $render_bct(); ?></div>
                    <?php if ($should_show_map) { $render_map_card('lx_hf_mt3'); } ?>
                </div>
                <?php $render_link_cols('lx_hf_col_link'); ?>
                <div>
                    <?php $render_contact_list(true); ?>
                    <?php $render_socials(); ?>
                    <?php if ($cta_text !== '') : ?>
                        <div class="lx_hf_mt3"><?php $render_cta_btn('lx_footer_btn_white', false); ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($copyright !== '') : ?>
                <div class="lx_footer_bottom"><div class="lx_footer_copyright"><?php echo wp_kses_post($copyright); ?></div></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</footer>
