<?php
/**
 * Contact Consultation Form Handler
 *
 * @package LXLanding
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handle contact form submission from homepage
 */
function lx_handle_homepage_contact_submission()
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        wp_safe_redirect(home_url('/'));
        exit;
    }

    if (!isset($_POST['lx_contact_nonce']) || !wp_verify_nonce($_POST['lx_contact_nonce'], 'lx_contact_form_action')) {
        wp_die(__('Yêu cầu không hợp lệ. Vui lòng thử lại.', 'lx-landing'));
    }

    $name     = isset($_POST['lx_name']) ? sanitize_text_field(wp_unslash($_POST['lx_name'])) : '';
    $phone    = isset($_POST['lx_phone']) ? sanitize_text_field(wp_unslash($_POST['lx_phone'])) : '';
    $website  = isset($_POST['lx_website']) ? sanitize_text_field(wp_unslash($_POST['lx_website'])) : '';
    $notes    = isset($_POST['lx_notes']) ? sanitize_textarea_field(wp_unslash($_POST['lx_notes'])) : '';
    $industry = isset($_POST['lx_industry']) ? sanitize_text_field(wp_unslash($_POST['lx_industry'])) : '';
    $package  = isset($_POST['lx_package']) ? sanitize_text_field(wp_unslash($_POST['lx_package'])) : '';

    if (empty($name) || empty($phone)) {
        wp_safe_redirect(add_query_arg('contact_error', '1', wp_get_referer() ?: home_url('/#lien-he')));
        exit;
    }

    // Recipient email from theme options or default
    $to_email = function_exists('lx_get_field') ? lx_get_field('lx_footer_company_email', 'option') : get_field('lx_footer_company_email', 'option');
    if (empty($to_email) || !is_email($to_email)) {
        $to_email = 'long05062000@gmail.com';
    }

    $subject = sprintf('[Long Xemer] Yêu cầu tư vấn website mới từ %s (%s)', $name, $phone);
    $body    = sprintf(
        "Chào Long Xemer, bạn vừa nhận được yêu cầu tư vấn website trọn gói mới:\n\n" .
        "--------------------------------------------------\n" .
        "- Họ và tên: %s\n" .
        "- Số điện thoại / Zalo: %s\n" .
        "- Website hiện tại / tham khảo: %s\n" .
        "- Ngành hàng / Gói quan tâm: %s %s\n" .
        "- Mô tả nhu cầu: %s\n" .
        "- Thời gian gửi: %s\n" .
        "--------------------------------------------------\n\n" .
        "Vui lòng mở Zalo hoặc gọi lại hỗ trợ khách hàng ngay trong vòng 15 phút.",
        $name,
        $phone,
        $website ?: 'Chưa có',
        $industry,
        $package ? "($package)" : '',
        $notes ?: 'Tư vấn theo thông tin liên hệ',
        current_time('d/m/Y H:i:s')
    );

    $headers = ['Content-Type: text/plain; charset=UTF-8'];
    @wp_mail($to_email, $subject, $body, $headers);

    $redirect_url = wp_get_referer() ?: home_url('/');
    $redirect_url = add_query_arg('contact_sent', '1', $redirect_url);
    if (strpos($redirect_url, '#lien-he') === false) {
        $redirect_url .= '#lien-he';
    }

    wp_safe_redirect($redirect_url);
    exit;
}
add_action('admin_post_nopriv_lx_submit_contact_form', 'lx_handle_homepage_contact_submission');
add_action('admin_post_lx_submit_contact_form', 'lx_handle_homepage_contact_submission');

/**
 * Lấy hoặc tự động tạo form từ Custom Post Type lx_form,
 * đồng bộ sang Contact Form 7 và trả về mã nhúng shortcode [contact-form-7 id="..."].
 *
 * @param string $slug Slug định danh duy nhất của form.
 * @param array $default_config Cấu hình form dự phòng (theo LX_FORM_SCHEMA).
 * @return string Mã nhúng shortcode [contact-form-7 id="..."] hoặc chuỗi rỗng.
 */
function lx_get_or_create_form_shortcode($slug, $default_config = [])
{
    if (!class_exists('WPCF7')) {
        return '';
    }

    $slug = sanitize_title($slug);
    if (empty($slug)) {
        return '';
    }

    // 1. Kiểm tra xem form lx_form với slug này đã tồn tại chưa
    $existing = get_posts([
        'post_type'      => 'lx_form',
        'name'           => $slug,
        'posts_per_page' => 1,
        'post_status'    => 'publish',
        'fields'         => 'ids',
    ]);

    $post_id = !empty($existing) ? $existing[0] : 0;

    // 2. Nếu chưa có và có cấu hình mặc định, tự động khởi tạo lx_form
    if (!$post_id && !empty($default_config) && is_array($default_config)) {
        $title = !empty($default_config['title']) ? sanitize_text_field($default_config['title']) : 'Form ' . $slug;
        $post_id = wp_insert_post([
            'post_title'  => $title,
            'post_name'   => $slug,
            'post_type'   => 'lx_form',
            'post_status' => 'publish',
        ]);

        if ($post_id && !is_wp_error($post_id)) {
            // Cập nhật các trường ACF
            if (function_exists('update_field')) {
                update_field('lx_form_custom_title', isset($default_config['custom_title']) ? $default_config['custom_title'] : '', $post_id);
                update_field('lx_form_description', isset($default_config['description']) ? $default_config['description'] : '', $post_id);
                update_field('lx_form_style', !empty($default_config['style']) ? $default_config['style'] : 'v2', $post_id);
                update_field('lx_form_submit_text', !empty($default_config['submit_text']) ? $default_config['submit_text'] : 'Gửi Yêu Cầu', $post_id);
                update_field('lx_form_enable_countdown', !empty($default_config['enable_countdown']) ? 1 : 0, $post_id);
                update_field('lx_form_skip_mail', !empty($default_config['skip_mail']) ? 1 : 0, $post_id);

                // Fields repeater
                if (!empty($default_config['fields']) && is_array($default_config['fields'])) {
                    $fields_data = [];
                    foreach ($default_config['fields'] as $f) {
                        $fields_data[] = [
                            'label'       => isset($f['label']) ? $f['label'] : 'Trường',
                            'type'        => isset($f['type']) ? $f['type'] : 'text',
                            'placeholder' => isset($f['placeholder']) ? $f['placeholder'] : '',
                            'required'    => !empty($f['required']) ? 1 : 0,
                            'width'       => isset($f['width']) ? strval($f['width']) : '12',
                            'icon'        => isset($f['icon']) ? $f['icon'] : 'fas fa-user',
                            'options'     => isset($f['options']) ? $f['options'] : '',
                        ];
                    }
                    update_field('lx_form_fields', $fields_data, $post_id);
                }
            }

            // Kích hoạt đồng bộ sang Contact Form 7
            if (function_exists('lx_sync_to_cf7')) {
                lx_sync_to_cf7($post_id);
            }
        }
    }

    if (!$post_id) {
        return '';
    }

    // 3. Lấy CF7 ID đã liên kết
    $cf7_id = get_post_meta($post_id, 'lx_linked_cf7_id', true);
    if (!$cf7_id && function_exists('lx_sync_to_cf7')) {
        lx_sync_to_cf7($post_id);
        $cf7_id = get_post_meta($post_id, 'lx_linked_cf7_id', true);
    }

    if ($cf7_id) {
        return '[contact-form-7 id="' . intval($cf7_id) . '"]';
    }

    return '';
}

/**
 * Lấy danh sách lựa chọn Contact Form 7 dạng [contact-form-7 id="..."] => Tên Form (#ID)
 * để nạp vào các trường ACF Select (tránh phải nhớ/copy shortcode thủ công).
 *
 * @return array
 */
function lx_get_cf7_shortcode_choices()
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $cached = [];
    if (!post_type_exists('wpcf7_contact_form')) {
        return $cached;
    }

    $q_args = [
        'post_type'      => 'wpcf7_contact_form',
        'post_status'    => 'publish',
        'posts_per_page' => 200,
        'orderby'        => 'ID',
        'order'          => 'DESC',
    ];

    if (
        function_exists('pll_current_language')
        && function_exists('pll_is_translated_post_type')
        && pll_is_translated_post_type('wpcf7_contact_form')
    ) {
        $curr_lang = pll_current_language();
        if (!empty($curr_lang)) {
            $q_args['lang'] = $curr_lang;
        }
    }

    $forms = get_posts($q_args);
    if (!is_array($forms)) {
        return $cached;
    }

    foreach ($forms as $form) {
        $fid       = (int) $form->ID;
        $shortcode = '[contact-form-7 id="' . $fid . '"]';
        $title     = trim((string) get_the_title($fid));
        $cached[$shortcode] = ($title !== '' ? $title : __('Form không tên', 'lx-landing')) . ' (#' . $fid . ')';
    }

    return $cached;
}

/**
 * Nạp danh sách Contact Form 7 vào các trường ACF Select chọn Form.
 *
 * @param array $field
 * @return array
 */
function lx_populate_cf7_select_field($field)
{
    if (!is_admin() && !wp_doing_ajax()) {
        return $field;
    }

    $choices = lx_get_cf7_shortcode_choices();
    $val     = isset($field['value']) ? trim((string) $field['value']) : '';

    if ($val !== '' && !isset($choices[$val])) {
        if (preg_match('/id=["\']?(\d+)/i', $val, $m)) {
            $norm = '[contact-form-7 id="' . intval($m[1]) . '"]';
            if (isset($choices[$norm])) {
                $field['value'] = $norm;
            } else {
                $choices[$val] = $val;
            }
        } else {
            $choices[$val] = $val;
        }
    }

    $field['choices'] = $choices;
    return $field;
}
add_filter('acf/load_field/key=field_fm_cta_contact_form_shortcode', 'lx_populate_cf7_select_field');
add_filter('acf/load_field/key=field_fm_contact_map_form', 'lx_populate_cf7_select_field');
