<?php
/**
 * LX Kit Pro — Chatbot AI Tư vấn & Nút liên hệ nổi (Zero ACF Dependency)
 *
 * Đăng ký submenu dưới LX Kit Pro:
 * - Chatbot AI Tư vấn (menu_slug: lx-kit-chatbot)
 * - Nút liên hệ nổi (menu_slug: lx-kit-floating-contacts)
 *
 * Hiển thị ngoài frontend độc lập với mọi theme (Flatsome, Elementor, LX Landing)
 * bằng CSS thuần + jQuery WP Core.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

// ── 1. Đăng ký Submenu & Schema LX_Kit_UI ─────────────────────────────────
add_action('lx_kit/init', 'lx_kit_register_conversion_admin_pages', 15);
function lx_kit_register_conversion_admin_pages()
{
    if (!function_exists('lx_kit_register_options_sub_page') || !function_exists('lx_kit_register_field_group')) {
        return;
    }

    lx_kit_register_options_sub_page([
        'page_title'  => __('Chatbot AI Tư vấn', 'lx-landing'),
        'menu_title'  => __('Chatbot AI Tư vấn', 'lx-landing'),
        'parent_slug' => 'lx-kit-pro',
        'menu_slug'   => 'lx-kit-chatbot',
        'capability'  => 'manage_options',
        'position'    => 5,
    ]);

    lx_kit_register_options_sub_page([
        'page_title'  => __('Nút liên hệ nổi', 'lx-landing'),
        'menu_title'  => __('Nút liên hệ nổi', 'lx-landing'),
        'parent_slug' => 'lx-kit-pro',
        'menu_slug'   => 'lx-kit-floating-contacts',
        'capability'  => 'manage_options',
        'position'    => 6,
    ]);

    // Field Group: Chatbot AI Tư vấn
    lx_kit_register_field_group([
        'key'        => 'group_lx_kit_conversion_chatbot',
        'title'      => __('Cấu hình Chatbot AI Tư vấn 24/7', 'lx-landing'),
        'menu_order' => 0,
        'location'   => [
            [
                [
                    'param'    => 'options_page',
                    'operator' => '==',
                    'value'    => 'lx-kit-chatbot',
                ],
            ],
        ],
        'fields'     => [
            [
                'key'           => 'field_lx_chatbot_enabled',
                'label'         => __('Bật Chatbot AI Tư vấn 24/7', 'lx-landing'),
                'name'          => 'lx_chatbot_enabled',
                'type'          => 'true_false',
                'instructions'  => __('Sử dụng Gemini API Keys và Kiến thức nền tại LX Kit Pro > Cài đặt chung. Ảnh đại diện & tên trợ lý tự đồng bộ theo Website.', 'lx-landing'),
                'default_value' => 0,
                'ui'            => 1,
                'ui_on_text'    => __('Bật', 'lx-landing'),
                'ui_off_text'   => __('Tắt', 'lx-landing'),
            ],
            [
                'key'           => 'field_lx_chatbot_welcome_msg',
                'label'         => __('Lời chào mặc định', 'lx-landing'),
                'name'          => 'lx_chatbot_welcome_msg',
                'type'          => 'textarea',
                'rows'          => 3,
                'default_value' => __('Xin chào! Tôi là Trợ lý AI. Bạn cần tư vấn giải pháp, báo giá dịch vụ hay hỗ trợ thông tin gì ạ?', 'lx-landing'),
            ],
            [
                'key'           => 'field_lx_chatbot_quick_prompts',
                'label'         => __('Gợi ý câu hỏi nhanh', 'lx-landing'),
                'name'          => 'lx_chatbot_quick_prompts',
                'type'          => 'textarea',
                'rows'          => 3,
                'instructions'  => __('Mỗi dòng 1 câu gợi ý hiển thị trên khung chat.', 'lx-landing'),
                'default_value' => __("Tư vấn giải pháp phù hợp\nXem bảng giá & quy trình\nĐăng ký tư vấn ngay", 'lx-landing'),
            ],
            [
                'key'               => 'field_lx_chatbot_enable_lead_popup',
                'label'             => __('Chủ động mở Popup Form thu Lead giữa màn hình', 'lx-landing'),
                'name'              => 'lx_chatbot_enable_lead_popup',
                'type'              => 'true_false',
                'default_value'     => 1,
                'ui'                => 1,
                'ui_on_text'        => __('Bật', 'lx-landing'),
                'ui_off_text'       => __('Tắt', 'lx-landing'),
                'conditional_logic' => [
                    [
                        [
                            'field'    => 'field_lx_chatbot_enabled',
                            'operator' => '==',
                            'value'    => '1',
                        ],
                    ],
                ],
            ],
            [
                'key'               => 'field_lx_chatbot_contact_form',
                'label'             => __('Form Contact nhận thông tin Lead (CF7)', 'lx-landing'),
                'name'              => 'lx_chatbot_contact_form',
                'type'              => 'select',
                'choices'           => [],
                'allow_null'        => 1,
                'ui'                => 1,
                'return_format'     => 'value',
                'placeholder'       => __('Tự động dùng / tạo Form Thu Lead AI Chatbot', 'lx-landing'),
                'conditional_logic' => [
                    [
                        [
                            'field'    => 'field_lx_chatbot_enabled',
                            'operator' => '==',
                            'value'    => '1',
                        ],
                        [
                            'field'    => 'field_lx_chatbot_enable_lead_popup',
                            'operator' => '==',
                            'value'    => '1',
                        ],
                    ],
                ],
            ],
        ],
    ]);

    // Field Group: Nút liên hệ nổi
    lx_kit_register_field_group([
        'key'        => 'group_lx_kit_conversion_floating',
        'title'      => __('Cấu hình Nút liên hệ nổi & Back to Top', 'lx-landing'),
        'menu_order' => 0,
        'location'   => [
            [
                [
                    'param'    => 'options_page',
                    'operator' => '==',
                    'value'    => 'lx-kit-floating-contacts',
                ],
            ],
        ],
        'fields'     => [
            [
                'key'           => 'field_lx_fb_back_top_enabled',
                'label'         => __('Bật nút Về đầu trang (Back to Top)', 'lx-landing'),
                'name'          => 'lx_fb_back_top_enabled',
                'type'          => 'true_false',
                'default_value' => 1,
                'ui'            => 1,
                'ui_on_text'    => __('Bật', 'lx-landing'),
                'ui_off_text'   => __('Tắt', 'lx-landing'),
            ],
            [
                'key'           => 'field_lx_fb_back_top_hide_mobile',
                'label'         => __('Ẩn Back to Top trên Mobile', 'lx-landing'),
                'name'          => 'lx_fb_back_top_hide_mobile',
                'type'          => 'true_false',
                'default_value' => 0,
                'ui'            => 1,
                'ui_on_text'    => __('Ẩn', 'lx-landing'),
                'ui_off_text'   => __('Hiện', 'lx-landing'),
            ],
            [
                'key'           => 'field_lx_fb_contacts_enabled',
                'label'         => __('Bật cụm nút Liên hệ nổi', 'lx-landing'),
                'name'          => 'lx_fb_contacts_enabled',
                'type'          => 'true_false',
                'default_value' => 1,
                'ui'            => 1,
                'ui_on_text'    => __('Bật', 'lx-landing'),
                'ui_off_text'   => __('Tắt', 'lx-landing'),
            ],
            [
                'key'           => 'field_lx_fb_contacts_style',
                'label'         => __('Kiểu hiển thị', 'lx-landing'),
                'name'          => 'lx_fb_contacts_style',
                'type'          => 'select',
                'choices'       => [
                    'corner_right' => __('Góc phải dưới (Nút tròn bung menu)', 'lx-landing'),
                    'side_right'   => __('Dọc mép phải màn hình', 'lx-landing'),
                    'side_left'    => __('Dọc mép trái màn hình', 'lx-landing'),
                    'bar_bottom'   => __('Thanh ngang góc dưới', 'lx-landing'),
                ],
                'default_value' => 'corner_right',
            ],
            [
                'key'           => 'field_lx_fb_contacts_always_show',
                'label'         => __('Luôn bung sẵn danh sách (không cần bấm mở)', 'lx-landing'),
                'name'          => 'lx_fb_contacts_always_show',
                'type'          => 'true_false',
                'default_value' => 0,
                'ui'            => 1,
                'ui_on_text'    => __('Bật', 'lx-landing'),
                'ui_off_text'   => __('Tắt', 'lx-landing'),
            ],
            [
                'key'           => 'field_lx_fb_contacts_hide_mobile',
                'label'         => __('Ẩn cụm nút liên hệ nổi trên Mobile', 'lx-landing'),
                'name'          => 'lx_fb_contacts_hide_mobile',
                'type'          => 'true_false',
                'default_value' => 0,
                'ui'            => 1,
                'ui_on_text'    => __('Ẩn', 'lx-landing'),
                'ui_off_text'   => __('Hiện', 'lx-landing'),
            ],
            [
                'key'           => 'field_lx_fb_contacts_label',
                'label'         => __('Nhãn nút mở nhanh', 'lx-landing'),
                'name'          => 'lx_fb_contacts_label',
                'type'          => 'text',
                'default_value' => __('Liên hệ ngay', 'lx-landing'),
            ],
            [
                'key'          => 'field_lx_fb_contacts_list',
                'label'        => __('Danh sách kênh liên hệ', 'lx-landing'),
                'name'         => 'lx_fb_contacts_list',
                'type'         => 'repeater',
                'layout'       => 'row',
                'button_label' => __('+ Thêm kênh liên hệ', 'lx-landing'),
                'sub_fields'   => [
                    [
                        'key'         => 'field_lx_fb_item_name',
                        'label'       => __('Tên hiển thị', 'lx-landing'),
                        'name'        => 'name',
                        'type'        => 'text',
                        'placeholder' => 'Hotline / Zalo / Messenger',
                    ],
                    [
                        'key'           => 'field_lx_fb_item_icon',
                        'label'         => __('Icon FontAwesome', 'lx-landing'),
                        'name'          => 'icon',
                        'type'          => 'lx_fa_icon',
                        'default_value' => 'fa-solid fa-phone',
                    ],
                    [
                        'key'   => 'field_lx_fb_item_link',
                        'label' => __('Đường dẫn (tel:, https://zalo.me/...)', 'lx-landing'),
                        'name'  => 'link',
                        'type'  => 'text',
                    ],
                    [
                        'key'           => 'field_lx_fb_item_color',
                        'label'         => __('Màu nền icon (Hex)', 'lx-landing'),
                        'name'          => 'color',
                        'type'          => 'color_picker',
                        'default_value' => '#1D3F78',
                    ],
                    [
                        'key'           => 'field_lx_fb_item_tab',
                        'label'         => __('Mở tab mới', 'lx-landing'),
                        'name'          => 'open_new_tab',
                        'type'          => 'true_false',
                        'default_value' => 0,
                        'ui'            => 1,
                    ],
                ],
            ],
        ],
    ]);
}

// Nạp danh sách Contact Form 7 cho trường chọn Form Lead của Chatbot
add_filter('lx_kit/load_field/key=field_lx_chatbot_contact_form', 'lx_kit_populate_chatbot_cf7_select', 10, 1);
function lx_kit_populate_chatbot_cf7_select($field)
{
    if (!is_admin()) {
        return $field;
    }

    $choices = [];
    if (post_type_exists('wpcf7_contact_form')) {
        $args = [
            'post_type'      => 'wpcf7_contact_form',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
        ];
        $forms = get_posts($args);
        if (!empty($forms) && is_array($forms)) {
            foreach ($forms as $form) {
                $sc            = '[contact-form-7 id="' . (int) $form->ID . '" title="' . htmlspecialchars((string) $form->post_title, ENT_QUOTES, 'UTF-8') . '"]';
                $choices[$sc] = (string) $form->post_title . ' (#' . (int) $form->ID . ')';
            }
        }
    }

    $field['choices'] = $choices;
    return $field;
}

// ── 2. Helpers Đọc Option (Zero ACF Pro) ──────────────────────────────────
if (!function_exists('lx_conv_get_opt')) {
    function lx_conv_get_opt($field_name, $default = null)
    {
        if (function_exists('lx_kit_get_field')) {
            $val = lx_kit_get_field($field_name, 'option', true);
            if ($val !== null && $val !== '' && $val !== []) {
                return $val;
            }
            if ($val === false || $val === 0 || $val === '0') {
                return false;
            }
        }
        return $default;
    }
}

if (!function_exists('lx_conv_is_hidden_context')) {
    function lx_conv_is_hidden_context()
    {
        return is_admin();
    }
}

if (!function_exists('lx_conv_should_render_side_cart_in_cta')) {
    function lx_conv_should_render_side_cart_in_cta()
    {
        if (lx_conv_is_hidden_context()) {
            return false;
        }
        if (function_exists('is_checkout') && is_checkout()) {
            return false;
        }
        $contacts_enabled = (bool) lx_conv_get_opt('lx_fb_contacts_enabled', true);
        if (!$contacts_enabled) {
            return false;
        }
        if (!function_exists('lx_woo_is_side_cart_enabled') || !lx_woo_is_side_cart_enabled()) {
            return false;
        }
        if (!function_exists('lx_woo_is_side_cart_fab_enabled') || !lx_woo_is_side_cart_fab_enabled()) {
            return false;
        }
        return true;
    }
}

// ── 3. Enqueue Standalone Frontend CSS & JS ───────────────────────────────
if (!function_exists('lx_kit_pro_enqueue_frontend_css')) {
    function lx_kit_pro_enqueue_frontend_css()
    {
        if (is_admin()) {
            return;
        }

        // FontAwesome Free 6.4.2 chỉ nạp thêm nếu theme hiện tại (Flatsome/Elementor) chưa nạp
        if (!wp_style_is('font-awesome-free', 'enqueued') && !wp_style_is('font-awesome', 'enqueued') && !wp_style_is('fontawesome', 'enqueued')) {
            wp_enqueue_style(
                'lx-kit-fontawesome',
                'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css',
                [],
                '6.4.2'
            );
        }

        $css_path = LX_KIT_PRO_PATH . 'assets/css/lx-kit-frontend.css';
        $css_ver  = file_exists($css_path) ? (string) filemtime($css_path) : LX_KIT_PRO_VERSION;

        wp_enqueue_style(
            'lx-kit-pro-frontend',
            LX_KIT_PRO_URL . 'assets/css/lx-kit-frontend.css',
            [],
            $css_ver
        );
    }
}

add_action('wp_enqueue_scripts', 'lx_conv_enqueue_enabled_scripts', 25);
function lx_conv_enqueue_enabled_scripts()
{
    if (lx_conv_is_hidden_context()) {
        return;
    }

    $back_top_enabled = (bool) lx_conv_get_opt('lx_fb_back_top_enabled', true);
    $contacts_enabled = (bool) lx_conv_get_opt('lx_fb_contacts_enabled', true);
    $chatbot_enabled  = (bool) lx_conv_get_opt('lx_chatbot_enabled', false);

    if ($back_top_enabled || $contacts_enabled || $chatbot_enabled) {
        lx_kit_pro_enqueue_frontend_css();
    }

    if ($back_top_enabled || $contacts_enabled) {
        $fb_js  = LX_KIT_PRO_PATH . 'assets/js/widgets/lx_floating_button_v1.js';
        $fb_ver = file_exists($fb_js) ? (string) filemtime($fb_js) : LX_KIT_PRO_VERSION;
        wp_enqueue_script(
            'lx-kit-floating-button',
            LX_KIT_PRO_URL . 'assets/js/widgets/lx_floating_button_v1.js',
            ['jquery'],
            $fb_ver,
            true
        );
    }

    if ($chatbot_enabled) {
        $lead_popup_enabled = function_exists('lx_chatbot_is_lead_popup_enabled') && lx_chatbot_is_lead_popup_enabled();
        $cf7_shortcode      = ($lead_popup_enabled && function_exists('lx_chatbot_resolve_contact_form_shortcode'))
            ? lx_chatbot_resolve_contact_form_shortcode()
            : '';

        $bot_js  = LX_KIT_PRO_PATH . 'assets/js/widgets/lx_chatbot_v1.js';
        $bot_ver = file_exists($bot_js) ? (string) filemtime($bot_js) : LX_KIT_PRO_VERSION;
        wp_enqueue_script(
            'lx-kit-chatbot',
            LX_KIT_PRO_URL . 'assets/js/widgets/lx_chatbot_v1.js',
            ['jquery'],
            $bot_ver,
            true
        );
        wp_localize_script('lx-kit-chatbot', 'lx_chatbot_ajax', [
            'url'              => admin_url('admin-ajax.php'),
            'nonce'            => wp_create_nonce('lx-chatbot-nonce'),
            'leadPopupEnabled' => ($lead_popup_enabled && $cf7_shortcode !== ''),
            'prefillUser'      => function_exists('lx_chatbot_get_prefill_user_data') ? lx_chatbot_get_prefill_user_data() : [],
            'pageId'           => (int) get_queried_object_id(),
            'pageTitle'        => trim((string) wp_get_document_title()),
        ]);
    }
}

add_action('wp_footer', 'lx_conv_render_all_widgets', 30);
function lx_conv_render_all_widgets()
{
    if (lx_conv_is_hidden_context()) {
        return;
    }

    lx_conv_render_floating_buttons();
    lx_conv_render_chatbot();
}

function lx_conv_render_floating_buttons()
{
    $back_top_enabled     = (bool) lx_conv_get_opt('lx_fb_back_top_enabled', true);
    $back_top_hide_mobile = (bool) lx_conv_get_opt('lx_fb_back_top_hide_mobile', false);
    $contacts_enabled     = (bool) lx_conv_get_opt('lx_fb_contacts_enabled', true);
    $contacts_hide_mobile = (bool) lx_conv_get_opt('lx_fb_contacts_hide_mobile', false);
    $contacts_always_show = (bool) lx_conv_get_opt('lx_fb_contacts_always_show', false);
    $contacts_label       = lx_conv_get_opt('lx_fb_contacts_label', __('Liên hệ ngay', 'lx-landing'));
    $contacts_style       = lx_conv_get_opt('lx_fb_contacts_style', 'corner_right');
    $contacts_list        = lx_conv_get_opt('lx_fb_contacts_list', []);

    if (empty($contacts_list) || !is_array($contacts_list)) {
        $hotline       = function_exists('lx_kit_get_field') ? (string) lx_kit_get_field('lx_company_hotline', 'option') : '';
        $clean_phone   = $hotline !== '' ? preg_replace('/[^0-9+]/', '', $hotline) : '0901234567';
        $zalo_raw      = function_exists('lx_kit_get_field') ? (string) lx_kit_get_field('lx_company_zalo', 'option') : '';
        $zalo_link     = ($zalo_raw !== '' && function_exists('lx_format_zalo_url')) ? lx_format_zalo_url($zalo_raw) : ('https://zalo.me/' . ltrim($clean_phone, '+'));
        $contacts_list = [
            [
                'name'         => __('Gọi Hotline', 'lx-landing'),
                'icon'         => 'fa-solid fa-phone',
                'link'         => 'tel:' . $clean_phone,
                'color'        => '#0ea5e9',
                'open_new_tab' => false,
            ],
            [
                'name'         => __('Chat Zalo', 'lx-landing'),
                'icon'         => 'fa-solid fa-comment-dots',
                'link'         => $zalo_link,
                'color'        => '#0068ff',
                'open_new_tab' => true,
            ],
        ];
    }

    if (!$back_top_enabled && !$contacts_enabled) {
        return;
    }

    ob_start();
    if ($back_top_enabled) : ?>
        <button class="lx_back_to_top<?php echo $back_top_hide_mobile ? ' lx_fb_hide_mobile' : ''; ?>"
                id="lx_back_to_top"
                aria-label="<?php echo htmlspecialchars(__('Về đầu trang', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>"
                title="<?php echo htmlspecialchars(__('Về đầu trang', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>">
            <i class="fa-solid fa-chevron-up" aria-hidden="true"></i>
        </button>
    <?php endif;
    $back_top_html = ob_get_clean();

    $render_side_cart_cta = lx_conv_should_render_side_cart_in_cta();

    ob_start();
    if ($contacts_enabled && (!empty($contacts_list) || $render_side_cart_cta)) :
        $is_persistent = in_array($contacts_style, ['side_right', 'side_left', 'bar_bottom'], true) || $contacts_always_show;
        ?>
        <div class="lx_floating_contacts lx_fc_style_<?php echo sanitize_html_class($contacts_style); ?><?php echo $contacts_hide_mobile ? ' lx_fb_hide_mobile' : ''; ?>" id="lx_floating_contacts">
            <?php if (!$is_persistent) : ?>
                <button class="lx_fc_toggle" id="lx_fc_toggle" aria-expanded="false" aria-controls="lx_fc_list" aria-label="<?php echo htmlspecialchars((string) $contacts_label, ENT_QUOTES, 'UTF-8'); ?>">
                    <span class="lx_fc_toggle_icon"><i class="fa-solid fa-headset"></i></span>
                    <span class="lx_fc_toggle_close"><i class="fa-solid fa-xmark"></i></span>
                    <span class="lx_fc_toggle_label"><?php echo htmlspecialchars((string) $contacts_label, ENT_QUOTES, 'UTF-8'); ?></span>
                </button>
            <?php endif; ?>

            <div class="lx_fc_list<?php echo $is_persistent ? ' is-open' : ''; ?>" id="lx_fc_list" aria-hidden="<?php echo $is_persistent ? 'false' : 'true'; ?>">
                <?php if ($render_side_cart_cta) :
                    $cta_cart_count = (function_exists('WC') && WC()->cart) ? (int) WC()->cart->get_cart_contents_count() : 0;
                    ?>
                    <button type="button"
                            class="lx_fc_item lx_fc_item_cart"
                            tabindex="<?php echo $is_persistent ? '0' : '-1'; ?>"
                            aria-label="<?php echo htmlspecialchars(__('Mở giỏ hàng', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>">
                        <span class="lx_fc_icon lx_fc_icon_cart">
                            <i class="fa-solid fa-bag-shopping" aria-hidden="true"></i>
                            <span class="lx-cart-count <?php echo ($cta_cart_count > 0) ? 'has-items' : ''; ?>"><?php echo $cta_cart_count; ?></span>
                        </span>
                        <span class="lx_fc_label"><?php echo htmlspecialchars(__('Giỏ hàng', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
                    </button>
                <?php endif; ?>
                <?php foreach ($contacts_list as $item) :
                    $target = !empty($item['open_new_tab']) ? '_blank' : '_self';
                    $color  = !empty($item['color']) ? (string) $item['color'] : '#1D3F78';
                    $icon   = !empty($item['icon']) ? (string) $item['icon'] : 'fa-solid fa-phone';
                    $link   = !empty($item['link']) ? (string) $item['link'] : '#contact';
                    ?>
                    <a href="<?php echo htmlspecialchars($link, ENT_QUOTES, 'UTF-8'); ?>" target="<?php echo $target; ?>" <?php echo $target === '_blank' ? 'rel="noopener noreferrer"' : ''; ?> class="lx_fc_item" tabindex="<?php echo $is_persistent ? '0' : '-1'; ?>">
                        <span class="lx_fc_icon" style="background-color:<?php echo htmlspecialchars($color, ENT_QUOTES, 'UTF-8'); ?>;">
                            <i class="<?php echo htmlspecialchars($icon, ENT_QUOTES, 'UTF-8'); ?>" aria-hidden="true"></i>
                        </span>
                        <span class="lx_fc_label"><?php echo htmlspecialchars((string) ($item['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif;
    $contacts_html = ob_get_clean();

    if ($contacts_style === 'corner_right' && $contacts_enabled) {
        echo '<div class="lx_floating_wrapper corner_right_group">';
        echo $back_top_html;
        echo $contacts_html;
        echo '</div>';
    } else {
        if ($back_top_enabled) {
            echo '<div class="lx_floating_wrapper">' . $back_top_html . '</div>';
        }
        echo $contacts_html;
    }
}

function lx_conv_render_chatbot()
{
    if (!(bool) lx_conv_get_opt('lx_chatbot_enabled', false)) {
        return;
    }

    $site_name   = trim((string) get_bloginfo('name'));
    $bot_name    = $site_name !== '' ? (__('Trợ lý AI ', 'lx-landing') . $site_name) : __('Trợ lý AI', 'lx-landing');
    $welcome_msg = (string) lx_conv_get_opt('lx_chatbot_welcome_msg', __('Xin chào! Tôi là trợ lý AI. Bạn cần tư vấn sản phẩm hoặc dịch vụ nào ạ?', 'lx-landing'));

    $bot_avatar  = '';
    $header_logo = function_exists('lx_kit_get_field') ? lx_kit_get_field('lx_header_logo', 'option') : null;
    if (is_array($header_logo) && !empty($header_logo['url'])) {
        $bot_avatar = (string) $header_logo['url'];
    } elseif (function_exists('lx_get_company_info')) {
        $company = lx_get_company_info();
        if (!empty($company['logo_url'])) {
            $bot_avatar = (string) $company['logo_url'];
        }
    }
    if ($bot_avatar === '' && has_custom_logo()) {
        $custom_logo_id = (int) get_theme_mod('custom_logo');
        if ($custom_logo_id > 0) {
            $logo_src = wp_get_attachment_image_url($custom_logo_id, 'thumbnail');
            if ($logo_src) {
                $bot_avatar = (string) $logo_src;
            }
        }
    }
    if ($bot_avatar === '') {
        $bot_avatar = LX_KIT_PRO_URL . 'assets/images/logo.svg';
    }

    $lead_popup_enabled = function_exists('lx_chatbot_is_lead_popup_enabled') ? lx_chatbot_is_lead_popup_enabled() : false;
    $cf7_shortcode      = ($lead_popup_enabled && function_exists('lx_chatbot_resolve_contact_form_shortcode'))
        ? lx_chatbot_resolve_contact_form_shortcode()
        : '';
    $has_lead_popup = ($lead_popup_enabled && $cf7_shortcode !== '');
    $quick_prompts  = function_exists('lx_chatbot_get_quick_prompts') ? lx_chatbot_get_quick_prompts() : [];
    $status_label   = $has_lead_popup
        ? __('Tư vấn & Hỗ trợ 24/7', 'lx-landing')
        : __('Đang trực tuyến', 'lx-landing');
    ?>
    <div class="lx-chatbot-container-wrapper<?php echo $has_lead_popup ? ' has-lead-popup' : ''; ?>"
         data-bot-name="<?php echo htmlspecialchars($bot_name, ENT_QUOTES, 'UTF-8'); ?>"
         data-welcome="<?php echo htmlspecialchars($welcome_msg, ENT_QUOTES, 'UTF-8'); ?>"
         data-avatar="<?php echo htmlspecialchars($bot_avatar, ENT_QUOTES, 'UTF-8'); ?>">

        <button type="button" class="lx-chatbot-toggle">
            <div class="lx-chatbot-toggle-inner">
                <i class="fa-solid fa-comments"></i>
                <span class="lx-chatbot-toggle-text"><?php echo htmlspecialchars($bot_name, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        </button>

        <div class="lx-chatbot-window">
            <div class="lx-chatbot-header">
                <div class="lx-chatbot-header-info">
                    <img src="<?php echo htmlspecialchars($bot_avatar, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($bot_name, ENT_QUOTES, 'UTF-8'); ?>" class="lx-chatbot-avatar">
                    <div>
                        <h4 class="lx-chatbot-name"><?php echo htmlspecialchars($bot_name, ENT_QUOTES, 'UTF-8'); ?></h4>
                        <span class="lx-chatbot-status"><?php echo htmlspecialchars($status_label, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                </div>
                <div class="lx-chatbot-header-actions">
                    <?php if ($has_lead_popup) : ?>
                        <button type="button" class="lx-chatbot-lead-trigger" title="<?php echo htmlspecialchars(__('Mở form đăng ký tư vấn', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>">
                            <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                            <span><?php echo htmlspecialchars(__('Tư vấn ngay', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></span>
                        </button>
                    <?php endif; ?>
                    <button type="button" class="lx-chatbot-close" aria-label="<?php echo htmlspecialchars(__('Đóng', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>"><i class="fa-solid fa-xmark"></i></button>
                </div>
            </div>

            <div class="lx-chatbot-messages">
                <div class="lx-chatbot-msg bot">
                    <div class="lx-chatbot-msg-content">
                        <?php echo nl2br(htmlspecialchars($welcome_msg, ENT_QUOTES, 'UTF-8')); ?>
                    </div>
                </div>
            </div>

            <?php if (!empty($quick_prompts)) : ?>
                <div class="lx-suggestions-container">
                    <div class="lx-chatbot-suggestions">
                        <?php foreach ($quick_prompts as $prompt_text) : ?>
                            <button type="button" class="lx-suggestion-chip" data-prompt="<?php echo htmlspecialchars($prompt_text, ENT_QUOTES, 'UTF-8'); ?>">
                                <?php echo htmlspecialchars($prompt_text, ENT_QUOTES, 'UTF-8'); ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="lx-chatbot-footer">
                <form class="lx-chatbot-form">
                    <div class="lx-chatbot-input-wrap">
                        <input type="text" class="lx-chatbot-input" placeholder="<?php echo htmlspecialchars(__('Nhập tin nhắn...', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>" autocomplete="off" required>
                        <?php if (function_exists('lx_get_voice_search_button_html')) : ?>
                            <?php echo lx_get_voice_search_button_html('lx_voice_search_btn--chatbot'); ?>
                        <?php endif; ?>
                        <button type="submit" class="lx-chatbot-send"><i class="fa-solid fa-paper-plane"></i></button>
                    </div>
                </form>
            </div>
        </div>

        <?php if ($has_lead_popup) : ?>
            <div class="lx-chatbot-lead-modal" id="lxChatbotLeadModal" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="lxChatbotLeadModalTitle">
                <div class="lx-chatbot-lead-overlay"></div>
                <div class="lx-chatbot-lead-dialog">
                    <div class="lx-chatbot-lead-head">
                        <div class="lx-chatbot-lead-head-info">
                            <img src="<?php echo htmlspecialchars($bot_avatar, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($bot_name, ENT_QUOTES, 'UTF-8'); ?>" class="lx-chatbot-lead-avatar">
                            <div>
                                <h4 id="lxChatbotLeadModalTitle" class="lx-chatbot-lead-title"><?php echo htmlspecialchars(__('Đăng ký nhận tư vấn & báo giá', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></h4>
                                <p class="lx-chatbot-lead-subtitle"><?php echo htmlspecialchars(__('Chuyên viên sẽ liên hệ hỗ trợ bạn nhanh chóng theo thông tin bên dưới', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?></p>
                            </div>
                        </div>
                        <button type="button" class="lx-chatbot-lead-close" aria-label="<?php echo htmlspecialchars(__('Đóng popup', 'lx-landing'), ENT_QUOTES, 'UTF-8'); ?>">
                            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                        </button>
                    </div>
                    <div class="lx-chatbot-lead-body">
                        <div class="lx_form_wrap lx-chatbot-cf7-wrap">
                            <?php echo do_shortcode($cf7_shortcode); ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <?php
}
